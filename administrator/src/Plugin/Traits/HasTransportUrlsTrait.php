<?php

/**
 * Alfa Commerce
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Plugin\Traits;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\SiteAddress;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderLanguage;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentEnvironment;
use Alfa\Component\Alfa\Site\Service\Order\Order;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The two component-level endpoints a third party can come back to.
 *
 * A Joomla plugin has no router and no controller of its own, so a gateway or
 * a carrier cannot be pointed at one. The component provides the entry points
 * and addresses the plugin by name (`&method=<element>`), which is why both
 * URLs are built here rather than hand-written in each plugin.
 *
 * Shared by payments and shipments: the shapes are identical and only the task
 * noun differs, so {@see self::transportTask()} is the single thing a family
 * has to answer.
 *
 * @since  2.0.0
 */
trait HasTransportUrlsTrait
{
    /**
     * The controller noun this family's endpoints live under: 'payment' or
     * 'shipment'. Implemented by the family base, never by a leaf plugin:
     * a plugin choosing its own transport would be a plugin able to receive
     * another family's callbacks. Static: it is the family's, not one
     * plugin's, so the address of any plugin of the family is built from it.
     *
     *
     * @since  2.0.0
     */
    abstract protected static function transportTask(): string;

    /**
     * Where a third party sends the BUYER back to, through their browser.
     *
     * Payments: the bank's redirect after the card form. Shipments: a parcel
     * locker or pickup-point picker the buyer was sent out to choose from.
     *
     * Carries only `&method=`, deliberately. EVERYTHING ELSE IS THE PLUGIN'S
     * CHOICE: one whose return message identifies the order by itself (a
     * signed reference, its own code) needs nothing more and should send
     * nothing more. One that does not builds what it needs and passes $extra.
     *
     * The page opens in the language the order was placed in
     * ({@see OrderLanguage}), and the address is the same wherever it is built:
     * at the checkout, from the order screen (Send payment link), over REST or
     * from the command line ({@see self::returnUrlFor()}).
     *
     * Usage:
     *   $this->returnUrl($order);
     *   $this->returnUrl($order, ['statusId' => 'X']);
     *
     * @api READ ONLY: the absolute return address, TLS forced.
     *
     * @param object $order Order being paid for or shipped: the Order reader, or the order's row (its id_language).
     * @param array $extra Query params this plugin wants appended.
     *
     * @return string Absolute, TLS-forced.
     *
     * @since  2.0.0
     */
    protected function returnUrl(object $order, array $extra = []): string
    {
        $languageId = $order instanceof Order ? $order->languageId() : (int) ($order->id_language ?? 0);

        return static::returnUrlFor(element: $this->_name, extra: $extra, language: OrderLanguage::tagOf(idLanguage: $languageId));
    }

    /**
     * The address a buyer's browser comes back to for the plugin $element of
     * this family: absolute, on https, and the same string from the
     * storefront, the administrator, the REST API and the command line for
     * the same plugin, parameters and language.
     *
     * The component's own route, written here rather than asked of Joomla's
     * router, whose answer depends on where it runs: in the storefront it
     * takes the menu item of the page the visitor is on, and on the command
     * line the language filter adds no language. With search engine friendly
     * URLs it is the site root, index.php/ unless URL rewriting is on, the
     * language's prefix where the language filter writes one, and
     * component/alfa with the query:
     *
     *   https://shop.example/en/component/alfa?task=payment.response&method=standard&ref=4242
     *
     * a page the buyer's browser reaches without a redirect (the plain
     * index.php form is redirected to the language's address on a
     * multilingual site, and that address answers 404). Without them it is
     * the plain form, its language named by lang while the language filter
     * is on.
     *
     * The root is the site's ({@see SiteAddress::root()}): on the command line
     * the Website URL of the Global Configuration (live_site) or the
     * --live-site option, never the path of the script that runs.
     *
     * @param string $element The plugin element the address names.
     * @param array $extra Query params appended in their order, each encoded; one whose value is '' is left out.
     * @param string|null $language The language tag the page opens in ('en-GB'); null, or a language the site does
     *                              not publish, for the site's default.
     *
     * @return string Absolute, TLS-forced.
     *
     * @since  2.3.0
     */
    public static function returnUrlFor(string $element, array $extra = [], ?string $language = null): string
    {
        $app = Factory::getApplication();
        $url = (string) preg_replace('#^http://#i', 'https://', SiteAddress::root());
        $named = self::languageOfAddress(language: $language);

        if ((bool) $app->get('sef', true)) {
            $url .= ((bool) $app->get('sef_rewrite', false) ? '' : 'index.php/')
                . ($named !== null && $named['prefixed'] ? $named['code'] . '/' : '') . 'component/alfa?';
        } else {
            $url .= 'index.php?option=com_alfa&' . ($named === null ? '' : 'lang=' . rawurlencode($named['code']) . '&');
        }

        $url .= 'task=' . static::transportTask() . '.response&method=' . rawurlencode($element);

        foreach ($extra as $key => $value) {
            if ((string) $value !== '') {
                $url .= '&' . rawurlencode((string) $key) . '=' . rawurlencode((string) $value);
            }
        }

        return $url;
    }

    /**
     * How the language filter names a language in a site address: its URL
     * code, and whether a search engine friendly address carries it as a
     * prefix (every language but the default, and the default too unless the
     * filter removes its prefix). Read from the filter's own row, so the
     * answer does not depend on who asks.
     *
     * @param string|null $language A language tag; null, or a language the site does not publish, for the default.
     *
     * @return array{code: string, prefixed: bool}|null Null while the language filter is off.
     *
     * @since  2.3.0
     */
    private static function languageOfAddress(?string $language): ?array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $filter = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['enabled', 'params']))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('languagefilter')),
        )->loadObject();

        if ($filter === null || (int) $filter->enabled !== 1) {
            return null;
        }

        $published = LanguageHelper::getLanguages('lang_code');
        $default = MultilingualHelper::getDefaultLanguageCode();
        $tag = $language !== null && isset($published[$language]) ? $language : $default;
        $code = (string) ($published[$tag]->sef ?? '');

        if ($code === '') {
            return null;
        }

        return [
            'code' => $code,
            'prefixed' => $tag !== $default || (int) (new Registry((string) $filter->params))->get('remove_default_prefix', 0) !== 1,
        ];
    }

    /**
     * The task a provider's server calls this family's plugins on:
     * payment.webhook or shipment.webhook. System - Alfa Commerce Sync reads
     * it to recognise such a request before Joomla routes it.
     *
     *
     * @since  2.2.1
     */
    public static function webhookTask(): string
    {
        return static::transportTask() . '.webhook';
    }

    /**
     * The static server-to-server address of the plugin $element of this
     * family, in its plain form: the site root, TLS forced, and
     * index.php?option=com_alfa&task=<family>.webhook&method=<element>, with
     * &environment=<set> for a payment gateway's credential set.
     *
     * Never routed: the address a provider holds names no language and
     * no SEF path, so it is the same whoever reads it and whatever languages
     * the site has. While System - Alfa Commerce Sync is enabled with Access
     * Public, a GET to it is answered by the controller, not redirected: the
     * plugin marks the request before Joomla routes it. A POST always reaches
     * the controller. An address registered in the routed form
     * still reaches the same controller.
     *
     * Carries NO per-order parameters by design: a gateway or carrier is
     * configured with ONE URL in its portal and posts every notification to
     * it, so anything order-specific here would be a URL that only works once.
     *
     * A payment gateway names the credential set the notification belongs to
     * (PaymentEnvironment::ADDRESS_PARAM): one address per set, so the handler
     * checks it with that set's secret and no other.
     *
     * @param string $element The plugin element the address names: a plugin element, written as given.
     * @param string|null $environment PaymentEnvironment::SANDBOX or ::LIVE; null for an address without a set.
     *
     * @return string Absolute, TLS-forced.
     *
     * @throws InvalidArgumentException On an environment other than sandbox or live.
     *
     * @since  2.2.1
     */
    public static function webhookUrlFor(string $element, ?string $environment = null): string
    {
        $query = ['option' => 'com_alfa', 'task' => static::webhookTask(), 'method' => $element];

        if ($environment !== null) {
            $query[PaymentEnvironment::ADDRESS_PARAM] = PaymentEnvironment::assert(environment: $environment);
        }

        $url = new Uri(SiteAddress::root() . 'index.php');
        $url->setScheme('https');
        $url->setQuery($query);

        return $url->toString();
    }

    /**
     * The static server-to-server endpoint for this plugin, in the plain form
     * of {@see self::webhookUrlFor()}.
     *
     * @api READ ONLY: the absolute notification address, TLS forced.
     *
     * @param string|null $environment PaymentEnvironment::SANDBOX or ::LIVE; null for an address without a set.
     *
     * @return string Absolute, TLS-forced.
     *
     * @throws InvalidArgumentException On an environment other than sandbox or live.
     *
     * @since  2.0.0
     */
    protected function webhookUrl(?string $environment = null): string
    {
        return static::webhookUrlFor($this->_name, $environment);
    }
}
