<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Module\AlfaCart\Site\Helper;

use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartResolution;
use Alfa\Component\Alfa\Site\Helper\PriceSettings;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Service\Cart\CartService;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Session\Session;
use Joomla\Input\Input;
use Joomla\Registry\Registry;

defined('_JEXEC') or die;

class AlfaCartHelper
{
    /**
     * @throws Exception
     * @since  1.0.0
     */

    public static function reloadAjax()
    {
        if (!$module = ModuleHelper::getModule('mod_alfa_cart')) {
            return;
        }

        self::refuseInCatalogueOnly();

        $app = Factory::getApplication();
        $params = new Registry($module->params);

        $priceSettings = self::buildPriceSettings($params);

        $lang = $app->getLanguage();
        $lang->load('mod_alfa_cart');
        $lang->load('com_alfa');

        $snapshot = CartService::ambient()->summary(CartResolution::Current);

        $displayData = [
            'snapshot' => $snapshot,
            'priceSettings' => $priceSettings,
        ];

        $result = self::renderItems($displayData);
        $response_data = [
            'tmpl' => $result,
            'total_quantity' => $snapshot->quantity,
            'total_items' => $snapshot->itemCount,
            'priceSettings' => $priceSettings,
            // 'isEmpty' => $isEmpty
        ];

        // Send the response as JSON
        header('Content-Type: application/json');
        $response = new JsonResponse($response_data, 'Module cart layout loaded!', false);
        echo $response;

        $app->close();
    }
    /**
     * AJAX endpoint: add the requested item/quantity to the cart, then return the re-rendered cart-items
     * layout plus totals as JSON. Closes the application after responding.
     *
     * @return void
     *
     * @throws Exception
     * @since  1.0.0
     */
    public static function setQuantityAjax()
    {
        if (!$module = ModuleHelper::getModule('mod_alfa_cart')) {
            return;
        }

        self::refuseInCatalogueOnly();

        $app = WebApp::of(Factory::getApplication());
        $input = $app->getInput();

        // CSRF: this mutates the cart, so a forged cross-site request must be rejected.
        if (!Session::checkToken('post')) {
            header('Content-Type: application/json');
            echo new JsonResponse(null, Text::_('JINVALID_TOKEN_NOTICE'), true);
            $app->close();
        }

        $params = new Registry($module->params);

        $lang = $app->getLanguage();
        $lang->load('mod_alfa_cart');
        $lang->load('com_alfa');

        $app->getSession()->set('application.queue', $app->getMessageQueue());

        $lineId = self::requestValue(input: $input, name: 'id_line', filter: 'int', default: 0);
        $quantity = self::requestValue(input: $input, name: 'quantity', filter: 'int', default: 1);

        if ($lineId === null || $quantity === null) {
            self::refuseRequestValue();

            return;
        }

        $priceSettings = self::buildPriceSettings($params);

        // Line-based SET (not add): the quantity is clamped to stock and the
        // line removed when it reaches 0, and ownership is scoped to this cart.
        // What comes back is the verdict and a reading of the cart the change
        // left behind, never the thing that made it.
        $outcome = CartService::ambient()->setLineQuantity((int) $lineId, (int) $quantity);
        $errorOccurred = !$outcome->succeeded;
        $snapshot = $outcome->snapshot;

        // The drawer answers every change, a refused one included, with the
        // cart as it stands and what the cart said about the change inside it,
        // taken off the queue so it is said once.
        $displayData = [
            'snapshot' => $snapshot,
            'priceSettings' => $priceSettings,
            'messages' => WebApp::of($app)->getMessageQueue(true),
        ];

        $result = self::renderItems($displayData);

        $response_data = [
            'tmpl' => $result,
            'total_quantity' => $snapshot->quantity,
            'total_items' => $snapshot->itemCount,
        ];

        header('Content-Type: application/json');
        $response = new JsonResponse(
            $response_data,
            $errorOccurred ? Text::_('MOD_ALFA_CART_UPDATE_FAILED') : Text::_('MOD_ALFA_CART_UPDATE_SUCCESS'),
            $errorOccurred,
        );
        echo $response;

        $app->close();
    }

    /**
     * The drawer's items, drawn by the file the module's page draws them with: the template's override of default_items
     * (html/mod_alfa_cart) first, else the module's own, as ModuleHelper::getLayoutPath() finds it.
     *
     * @param array $displayData What the layout reads.
     *
     * @return string The items' markup.
     *
     * @since  2.3.0
     */
    private static function renderItems(array $displayData): string
    {
        $path = ModuleHelper::getLayoutPath('mod_alfa_cart', 'default_items');

        return (new FileLayout(basename($path, '.php'), \dirname($path)))->render($displayData);
    }

    /**
     * Build the price-display settings array from the module parameters, toggling each price component
     * (and its label) according to the corresponding _show / _show_label params.
     *
     * @param Registry $params The module parameters.
     *
     * @return array The resolved price settings for the cart layout.
     * @since  1.0.0
     */
    public static function buildPriceSettings(Registry $params): array
    {
        $builder = PriceSettings::make();

        if ($params->get('base_price_show', 0)) {
            $builder->show(
                'base_price',
                (bool) $params->get('base_price_show_label', 1),
            );
        }

        if ($params->get('discount_amount_show', 0)) {
            $builder->show(
                'discount_amount',
                (bool) $params->get('discount_amount_show_label', 1),
            );
        }

        if ($params->get('base_price_with_discounts_show', 0)) {
            $builder->show(
                'base_price_with_discounts',
                (bool) $params->get('base_price_with_discounts_show_label', 1),
            );
        }

        if ($params->get('tax_amount_show', 0)) {
            $builder->show(
                'tax_amount',
                (bool) $params->get('tax_amount_show_label', 1),
            );
        }

        if ($params->get('base_price_with_tax_show', 0)) {
            $builder->show(
                'base_price_with_tax',
                (bool) $params->get('base_price_with_tax_show_label', 1),
            );
        }

        if ($params->get('final_price_show', 1)) {
            $builder->show(
                'final_price',
                (bool) $params->get('final_price_show_label', 0),
            );
        }

        if ($params->get('price_breakdown_show', 0)) {
            $builder->show('price_breakdown');
        }

        return $builder->get();
    }

    /**
     * One value of the request, through Joomla's filter, or null when the request sends a list in its place: a
     * list handed on to a typed parameter fails with an error page that names a file of the site, so it is refused
     * before any use.
     *
     * @param Input $input The request.
     * @param string $name The value's name.
     * @param string $filter Joomla's filter: int, cmd or string.
     * @param int|string $default The value when the request carries none.
     *
     * @since  2.2.1
     */
    private static function requestValue(Input $input, string $name, string $filter, int|string $default): mixed
    {
        if (\is_array($input->get($name, null, 'raw'))) {
            return null;
        }

        return $input->get($name, $default, $filter);
    }

    /**
     * Answer 403 with the catalogue-only sentence when the shop shows its catalogue only: the drawer is not
     * drawn, so neither its reading nor its quantity change is served.
     *
     * @since  2.3.0
     */
    private static function refuseInCatalogueOnly(): void
    {
        if (ShopMode::sellsOnline()) {
            return;
        }

        // A com_ajax request runs no module dispatcher, and the entry points load this module's language only after this
        // refusal: its sentence is loaded here.
        Factory::getApplication()->getLanguage()->load('mod_alfa_cart');
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo new JsonResponse(null, Text::_('MOD_ALFA_CART_CATALOGUE_ONLY_NOTICE'), true);
        Factory::getApplication()->close();
    }

    /**
     * Answer a request that sent a list where one value is expected: 400, with this module's sentence and no file of the
     * site named.
     *
     * @since  2.2.1
     */
    private static function refuseRequestValue(): void
    {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo new JsonResponse(null, Text::_('MOD_ALFA_CART_ERROR_REQUEST_VALUE'), true);
        Factory::getApplication()->close();
    }
}
