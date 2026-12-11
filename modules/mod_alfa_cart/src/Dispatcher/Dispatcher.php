<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Module\AlfaCart\Site\Dispatcher;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartResolution;
use Alfa\Component\Alfa\Site\Helper\PageCache;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Service\Cart\CartService;
use Alfa\Module\AlfaCart\Site\Helper\AlfaCartHelper;
use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Session\Session;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Dispatcher class for mod_alfa-cart
 *
 * @since  1.0.0
 */
class Dispatcher extends AbstractModuleDispatcher
{
    /**
     * Draw the cart, unless the shop shows its catalogue only: then the module draws nothing, reads no cart and
     * loads nothing.
     *
     * @since  2.3.0
     */
    public function dispatch(): void
    {
        // The module's title in the page's language, when its Title per language has one there and the site publishes
        // more than one content language: Joomla's chrome prints the title once the module is drawn, and a language left
        // empty, or a site of one language, keeps Joomla's own title.
        $this->module->title = MultilingualHelper::textOrFallback(map: (new Registry($this->module->params))->get('title_i18n'), fallback: (string) $this->module->title);

        if (!ShopMode::sellsOnline()) {
            return;
        }

        parent::dispatch();
    }

    /**
     * Returns the layout data.
     *
     * @return array
     *
     * @since  1.0.0
     */
    protected function getLayoutData()
    {
        $data = parent::getLayoutData();
        $app = $data['app'];
        $input = $data['input'];
        $params = $data['params'];

        // The core layouts this module renders speak com_alfa's language: loaded before anything is read or drawn,
        // unless com_alfa's own page has loaded it.
        if ($input->getCmd('option') !== 'com_alfa') {
            $app->getLanguage()->load('com_alfa');
        }

        // The module reads; it hands the layout a reading, not the cart: the plain one, lines and totals, no offers
        // (the drawer shows no method, so no carrier is asked to quote for a list on every page). A visitor who cannot have a cart yet (no
        // account and no key of this browser) is handed none, and the layout draws the empty drawer: nothing is read
        // for them, no query on any page.
        $data['snapshot'] = CartService::ambient()->canHaveCart() ? CartService::ambient()->summary(CartResolution::Current) : null;

        // A cart that holds products is this visitor's own, on a page every visitor shares: that page is never stored
        // in Joomla's page cache, whatever plugin is enabled. An empty cart shows nothing of the visitor, and
        // the page stays cacheable.
        if ($data['snapshot'] !== null && !$data['snapshot']->isEmpty()) {
            PageCache::excludeResponse();
        }

        $wa = WebApp::of($this->app)->getDocument()->getWebAssetManager();
        $wa->getRegistry()->addExtensionRegistryFile('com_alfa');
        $wa->getRegistry()->addExtensionRegistryFile('mod_alfa_cart');
        // The shop's shared pieces the panel draws: the quantity stepper, and the look of a line's chosen
        // configuration, loaded here as well as by its layout because the panel's lines can arrive later, re-read
        // after an add, on a page that drew none.
        $wa->useStyle('com_alfa.tokens')
            ->useStyle('com_alfa.stepper')
            ->useStyle('com_alfa.cart-field')
            ->useStyle('mod_alfa_cart.cart')
            ->useScript('mod_alfa_cart.cart');

        // The mini-cart's quantity/remove AJAX is CSRF-protected; publish the token
        // so its script can send it (the module renders on any page, so it can't
        // rely on another extension having registered it).
        WebApp::of($this->app)->getDocument()->addScriptOptions('csrf.token', Session::getFormToken());

        // for quantity and recalculate css and js funcitonallity
        // $wa->useStyle('com_alfa.item')
        // ->useScript('com_alfa.item.recalculate');

        $togglerCounterValue = $params->get('togglerCounterValue', 0);

        // Only what the merchant actually chose. A variable written here ALWAYS wins
        // over the stylesheet's own value, so writing one unconditionally makes that
        // value dead, which is how the cart icon ended up painted white on a white
        // header. Left unset, each token keeps the module's own colour for the mode
        // the page is in, and the storefront palette wherever that is loaded.
        $px = static fn (string $v): string => trim($v) === '' ? '' : max(0, min(80, (int) $v)) . 'px';

        // Which module token each setting drives. The same list is read twice: once
        // for the light value, once for the `_dark` twin.
        $tokens = [
            '--mod-alfa-cart-counter-color' => 'togglerCounterColor',
            '--mod-alfa-cart-toggler-color' => 'togglerColor',
            '--mod-alfa-cart-checkout-color' => 'checkoutColor',
            '--mod-alfa-cart-checkout-text-color' => 'checkoutTextColor',
            '--alfa-cart-surface' => 'style_surface',
            '--alfa-cart-surface-color' => 'style_text',
            '--alfa-cart-muted' => 'style_muted',
            '--alfa-cart-hairline' => 'style_hairline',
        ];

        $declarations = function (string $suffix) use ($params, $tokens): string {
            $css = '';

            foreach ($tokens as $token => $param) {
                $value = trim((string) $params->get($param . $suffix, ''));

                if ($value !== '') {
                    $css .= $token . ':' . $value . ';';
                }
            }

            return $css;
        };

        // Rounding is a shape, not a colour: one value serves both modes. One radius for the whole cart, the panel
        // included (the controls take it through the module's base); empty, the buttons keep the storefront's
        // button radius and the panel its panel radius.
        $light = $declarations('') . (static function () use ($px, $params): string {
            $radius = $px((string) $params->get('style_radius', ''));

            return $radius === '' ? '' : '--alfa-cart-radius:' . $radius . ';--alfa-cart-radius-panel:' . $radius . ';';
        })();
        $dark = $declarations('_dark');

        $scope = '.mod-alfa-cart-' . (int) $data['module']->id;
        $cartCss = '';

        if ($light !== '') {
            // Scoped to THIS instance, not :root. A token written at :root is further
            // from the element than the stylesheet's own `.mod-alfa-cart` declaration,
            // so it would lose to it, and two carts on a page could not differ.
            $cartCss .= $scope . '{' . $light . '}';
        }

        if ($dark !== '') {
            // The same two selectors the module's own dark values use, so the merchant's
            // choice sits exactly where the default it replaces sat. Keyed on what the
            // PAGE declares: a visitor who picks light on a dark device must get light.
            $cartCss .= ':is(:root[data-theme="dark"],:root[data-theme-default="dark"]:not([data-theme])) '
                . $scope . '{' . $dark . '}'
                . '@media (prefers-color-scheme:dark){'
                . ':is(:root[data-theme="auto"],:root[data-theme-default="auto"]:not([data-theme])) '
                . $scope . '{' . $dark . '}}';
        }

        if ($cartCss !== '') {
            $wa->addInlineStyle($cartCss);
        }

        // What the counter counts: the lines (items) or the units (quantity). The layout
        // prints it on the toggler, where the module's script reads it after a re-read.
        $data['togglerCounterMode'] = (int) $togglerCounterValue === 1 ? 'items' : 'quantity';

        // The counter as the page loads: 0 for a visitor with no cart.
        $data['togglerCounter'] = $data['snapshot'] === null ? 0 : ($data['togglerCounterMode'] === 'items'
            ? $data['snapshot']->itemCount
            : $data['snapshot']->quantity);

        $data['priceSettings'] = AlfaCartHelper::buildPriceSettings($params);

        return $data;
    }
}
