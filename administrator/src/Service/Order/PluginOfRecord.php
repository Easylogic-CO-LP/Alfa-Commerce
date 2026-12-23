<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\Payments\AdminOrderDeleteEvent as PaymentBeforeDeleteEvent;
use Alfa\Component\Alfa\Administrator\Event\Shipments\AdminOrderDeleteEvent as ShipmentBeforeDeleteEvent;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Plugin\PluginUnavailable;
use InvalidArgumentException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Throwable;

/**
 * The plugin a payment or a shipment records, asked before staff undo what it did: before its order is deleted
 * (onAdminOrderDelete), before its shipment is deleted, cancelled or moved to another shipping method
 * (onAdminShipmentCancel), and before its payment is deleted, set to cancelled or failed, or moved to another payment
 * method (onAdminPaymentCancel).
 *
 * One way of asking for all of them, so that a plugin that refuses, one that has no handler and one that cannot be
 * asked are told to staff the same way everywhere.
 *
 * @since  3.0.1
 */
final class PluginOfRecord
{
    /**
     * Ask a row's plugin of record (targeted): its declared handler of the event decides; a plugin that declares none
     * has no objection. While the plugin is disabled, missing or cannot be loaded its veto cannot be asked, which is a
     * refusal too, and told apart in $unasked.
     *
     * @param string $group The plugin group.
     * @param string $type The row's own method type.
     * @param PaymentBeforeDeleteEvent|ShipmentBeforeDeleteEvent $event The veto event.
     * @param int $id The order, the shipment or the payment, as the sentences name it.
     * @param array{unavailable: string, notLoaded: string, refused: string, noReason: string} $words The language keys.
     * @param string|null $unasked The sentence, when the plugin is disabled, missing or unloadable; else null.
     *
     * @return string|null Why it is refused, plain text: the row, the plugin, and its reason or what to restore. Null
     *                     when the plugin has no objection.
     *
     * @throws Throwable What the plugin threw: its own failure, which the caller hears.
     *
     * @since  3.0.1
     */
    public static function ask(string $group, string $type, PaymentBeforeDeleteEvent|ShipmentBeforeDeleteEvent $event, int $id, array $words, ?string &$unasked = null): ?string
    {
        $plugins = AlfaPluginHelper::get();
        $unasked = null;

        try {
            $plugin = $plugins->bootSingle(PluginId::from($group, $type));
        } catch (PluginUnavailable|InvalidArgumentException $e) {
            Log::add($event->getName() . ' of #' . $id . ': the plugin of record cannot be asked (' . ErrorText::of($e) . ').', Log::WARNING, 'com_alfa.orders');
            // The plugin by the name Extensions: Plugins shows, and why it cannot be asked.
            $name = $plugins->storedName($group, $type);

            if ($e instanceof PluginUnavailable && $e->reason === PluginUnavailable::NOT_LOADED) {
                return Text::sprintf($words['notLoaded'], $id, $name);
            }

            $unasked = Text::sprintf($words['unavailable'], $id, $name, AlfaPluginHelper::statePhrase($e instanceof PluginUnavailable ? $e->reason : PluginUnavailable::UNLOADABLE));

            return $unasked;
        }

        // A plugin with no veto handler has no objection.
        if (!$plugins->declares($plugin, $event->getName())) {
            return null;
        }

        $plugins->dispatchTo($plugin, $event);

        if ($event->getResult()) {
            return null;
        }

        $name = $plugins->storedName($group, $type);
        $reason = ErrorText::of($event->getError());

        return $reason !== ''
            ? Text::sprintf($words['refused'], $id, $name, $reason)
            : Text::sprintf($words['noReason'], $id, $name);
    }
}
