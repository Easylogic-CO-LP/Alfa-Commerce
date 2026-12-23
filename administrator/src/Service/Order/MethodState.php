<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use UnexpectedValueException;

\defined('_JEXEC') or die;

/**
 * A payment or shipping method's state, as the methods' lists store it (Joomla's published, unpublished, archived and
 * trashed), or MISSING when no method has the id.
 *
 * For any caller that must know whether a method is in service before it acts on it (a subscriptions extension before
 * a renewal attempt, an extension's own checks), without reading the methods' tables itself:
 *
 *   if (MethodState::of(MethodState::PAYMENT, $methodId)->isPublished()) { ... }
 *
 * @since  3.0.0
 */
enum MethodState
{
    /**
     * The kind of a payment method (#__alfa_payments).
     *
     * @since  3.0.0
     */
    public const PAYMENT = 'payment';

    /**
     * The kind of a shipping method (#__alfa_shipments).
     *
     * @since  3.0.0
     */
    public const SHIPMENT = 'shipment';

    /** In service: offered and usable. */
    case PUBLISHED;

    /** Out of service, kept. */
    case UNPUBLISHED;

    /** Out of service, archived. */
    case ARCHIVED;

    /** In the trash. */
    case TRASHED;

    /** No method of the kind has the id. */
    case MISSING;

    /**
     * The state of one method, read from its list now (no memo: a state changed earlier in the request is read as it
     * is).
     *
     * @api READ ONLY: one row's state; writes nothing.
     *
     * @param string $kind self::PAYMENT or self::SHIPMENT.
     * @param int $methodId The method's id; an id under 1 is MISSING.
     *
     * @throws InvalidArgumentException When the kind is neither.
     * @throws UnexpectedValueException When the stored state is none of Joomla's four (a damaged row).
     *
     * @since  3.0.0
     */
    public static function of(string $kind, int $methodId): self
    {
        $table = match ($kind) {
            self::PAYMENT => '#__alfa_payments',
            self::SHIPMENT => '#__alfa_shipments',
            default => throw new InvalidArgumentException('MethodState::of(): the kind is "' . self::PAYMENT . '" or "' . self::SHIPMENT . '"; got "' . $kind . '".'),
        };

        if ($methodId < 1) {
            return self::MISSING;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $state = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('state'))
                ->from($db->quoteName($table))
                ->where($db->quoteName('id') . ' = ' . $methodId),
        )->loadResult();

        if ($state === null) {
            return self::MISSING;
        }

        return match ((int) $state) {
            1 => self::PUBLISHED,
            0 => self::UNPUBLISHED,
            2 => self::ARCHIVED,
            -2 => self::TRASHED,
            default => throw new UnexpectedValueException('MethodState::of(): the ' . $kind . ' method #' . $methodId . ' stores the state ' . $state . ', none of Joomla\'s four.'),
        };
    }

    /**
     * Whether the method is in service.
     *
     * @since  3.0.0
     */
    public function isPublished(): bool
    {
        return $this === self::PUBLISHED;
    }

    /**
     * The state as the record pickers name it ({@see RecordPickerPolicy}'s reasons): null for a method in service.
     *
     * @since  3.0.1
     */
    public function pickerReason(): ?string
    {
        return match ($this) {
            self::PUBLISHED => null,
            self::UNPUBLISHED => RecordPickerPolicy::UNPUBLISHED,
            self::ARCHIVED => RecordPickerPolicy::ARCHIVED,
            self::TRASHED => RecordPickerPolicy::TRASHED,
            self::MISSING => RecordPickerPolicy::MISSING,
        };
    }

    /**
     * The state that keeps a payment or a shipment recorded by hand from naming a method, or null when it may name it.
     * A method that does not exist is never named. An archived method, or one in the trash, is named only where it is
     * in use already: by the row that is on it, and by a new row of an order that is on it itself. The one rule of the
     * record pickers ({@see RecordPickerPolicy::offered()}), by which the order screen's two forms list the methods; a
     * write that names an id itself (the REST API's, a post made by hand) is held to the same choice.
     *
     * @param string $kind self::PAYMENT or self::SHIPMENT.
     * @param int $methodId The method the write names.
     * @param int $rowId The payment's or the shipment's id, 0 for a new one.
     * @param int $orderId The order a new row is recorded on; not read for a row that exists.
     *
     * @return self|null MISSING, ARCHIVED or TRASHED, the state that refuses it; null when the write may name it.
     *
     * @throws InvalidArgumentException When the kind is neither.
     * @throws UnexpectedValueException When the stored state is none of Joomla's four (a damaged row).
     *
     * @since  3.0.1
     */
    public static function refusing(string $kind, int $methodId, int $rowId = 0, int $orderId = 0): ?self
    {
        $state = self::of(kind: $kind, methodId: $methodId);

        if ($state === self::MISSING) {
            return $state;
        }

        if (RecordPickerPolicy::offered($state->pickerReason())) {
            return null;
        }

        [$table, $id] = $rowId > 0 ? ['#__alfa_order_' . $kind . 's', $rowId] : ['#__alfa_orders', $orderId];

        if ($id < 1) {
            return $state;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $held = (int) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id_' . $kind . '_method'))
                ->from($db->quoteName($table))
                ->where($db->quoteName('id') . ' = ' . $id),
        )->loadResult();

        return $held === $methodId ? null : $state;
    }
}
