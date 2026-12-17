<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\Payments\PaymentCheckupEvent;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Plugin\PluginUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentEnvironment;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Throwable;

/**
 * Draws the checkup card of a payment method: loads the saved method, asks its
 * gateway plugin for the steps (onPaymentCheckup), and renders them.
 *
 * Shared by the settings field, which draws the card on page load, and the
 * "Check connection" endpoint, which draws it again after the plugin has
 * asked its provider, so both produce the same markup from the same path.
 *
 * @since  2.0.0
 */
final class PaymentCheckupHelper
{
    /**
     * The card's HTML: its steps and notice from {@see self::card()}, with the button's request when the plugin offers
     * a check.
     *
     * @param int $methodId The payment method (#__alfa_payments.id); 0 while unsaved.
     * @param string $variant 'sandbox' or 'live' (a credential set's card), or 'general'.
     * @param bool $check True when the operator pressed "Check connection".
     * @param string $domId DOM id for the card, so the button can swap it in place.
     * @param string $title Translated card title.
     *
     * @return string The card's HTML.
     *
     * @since  2.0.0
     */
    public static function render(int $methodId, string $variant, bool $check, string $domId, string $title): string
    {
        $card = self::card(methodId: $methodId, variant: $variant, check: $check);

        return self::draw([
            'id' => $domId,
            'title' => $title,
            'steps' => $card['steps'],
            'notice' => $card['notice'],
            'check' => $card['offered'] ? [
                'url' => Route::_('index.php?option=com_alfa&task=paymentcheckup.check', false),
                'token' => Session::getFormToken(),
                'method' => $methodId,
                'variant' => $variant,
                'checked' => $card['checked'],
            ] : null,
            'webhook' => $card['webhook'],
            'return' => $card['return'],
            // A pressed "Check connection" answers with the card open, so the result is on screen instead of behind a
            // collapsed header.
            'open' => $check,
            'active' => $card['active'],
        ]);
    }

    /**
     * What a payment method's checkup says, for its card and the REST API: the saved method's gateway plugin asked for
     * its steps (onPaymentCheckup), and with $check asked to contact its provider with the saved settings first. A
     * method not saved, a plugin that is off, one that offers no checkup or fails while it answers gives a notice and
     * no step.
     *
     * @param int $methodId The payment method (#__alfa_payments.id); 0 while unsaved.
     * @param string $variant 'sandbox' or 'live' (a credential set's card), or 'general'.
     * @param bool $check True when the operator pressed "Check connection".
     *
     * @return array{steps: array<int, array{title: string, status: string, help: string, detail: string}>, notice: string, offered: bool, checked: string, webhook: string, return: string, active: bool|null}
     *                                                                                                                                                                                                          The steps, the notice, whether the plugin offers Check connection and when it last checked, the
     *                                                                                                                                                                                                          addresses the provider must know, and whether this card's credential set is the one new payments use.
     *
     * @since  3.0.0
     */
    public static function card(int $methodId, string $variant, bool $check): array
    {
        $card = ['steps' => [], 'notice' => '', 'offered' => false, 'checked' => '', 'webhook' => '', 'return' => '', 'active' => null];
        $method = $methodId > 0 ? self::loadMethod($methodId) : null;

        if ($method === null) {
            $card['notice'] = Text::_('COM_ALFA_CHECKUP_SAVE_FIRST');

            return $card;
        }

        // Whether this card's set is the one new payments use, as saved; set
        // before the notices below, so they carry the badge too.
        if ($variant !== 'general') {
            try {
                $card['active'] = PaymentEnvironment::active(params: (string) $method->params) === $variant;
            } catch (Throwable $e) {
                // Unreadable saved settings: no badge; the detail goes to the log.
                Log::add('Payment checkup of method #' . $methodId . ': its saved settings cannot be read: ' . ErrorText::of($e), Log::ERROR, 'com_alfa.payments');
            }
        }

        $type = (string) $method->type;

        // The method's plugin, through the plugin helper (targeted): disabled, missing or unloadable, a notice.
        $plugins = AlfaPluginHelper::get();

        try {
            $plugin = $plugins->bootSingle(PluginId::from('alfa-payments', $type));
        } catch (PluginUnavailable|InvalidArgumentException) {
            $card['notice'] = Text::_('COM_ALFA_CHECKUP_PLUGIN_DISABLED');

            return $card;
        }

        // The button's request has no settings form around it, so the plugin's
        // own strings are not loaded yet.
        Factory::getApplication()->getLanguage()->load('plg_alfa-payments_' . $type, JPATH_ADMINISTRATOR);

        $event = new PaymentCheckupEvent('onPaymentCheckup', ['subject' => $method, 'variant' => $variant, 'check' => $check]);

        if (!$plugins->declares($plugin, 'onPaymentCheckup')) {
            $card['notice'] = Text::_('COM_ALFA_CHECKUP_NOT_OFFERED');

            return $card;
        }

        try {
            $plugins->dispatchTo($plugin, $event);
        } catch (Throwable $e) {
            // A gateway that fails while describing itself must not take the
            // settings page with it; the operator sees one line, the log the rest.
            Log::add('Payment checkup of method #' . $methodId . ' (' . $type . ') failed: ' . ErrorText::of($e), Log::ERROR, 'com_alfa.payments');
            $card['notice'] = Text::_('COM_ALFA_CHECKUP_ERROR');

            return $card;
        }

        $card['steps'] = $event->getSteps();
        $card['webhook'] = $event->webhookUrl();
        $card['return'] = $event->returnUrl();
        $card['offered'] = $event->isCheckOffered();
        $card['checked'] = $event->isCheckOffered() ? $event->getLastChecked() : '';

        return $card;
    }

    /**
     * The SAVED method row; the checkup never judges a half-edited form.
     *
     * @param int $methodId The method id.
     *
     * @return object|null id, type, state, params.
     *
     * @since  2.0.0
     */
    private static function loadMethod(int $methodId): ?object
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'type', 'state', 'params']))
            ->from($db->quoteName('#__alfa_payments'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $methodId, \Joomla\Database\ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject() ?: null;
    }

    /**
     * @param array $data Layout data.
     *
     *
     * @since  2.0.0
     */
    private static function draw(array $data): string
    {
        return LayoutHelper::render('payments.checkup', $data, null, ['component' => 'com_alfa', 'client' => 1]);
    }
}
