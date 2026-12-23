<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Model\PaymentModel;
use Alfa\Component\Alfa\Administrator\Model\ShipmentModel;
use InvalidArgumentException;
use Joomla\CMS\Log\Log;
use Throwable;

\defined('_JEXEC') or die;

/**
 * The record of the payment or shipping method a payment, a parcel or an order names, as the method's own model reads
 * it: what a row carries on ->params, and an order on ->selected_payment and ->selected_shipment. One answer for every
 * reader of both kinds.
 *
 * The method's record, or null when no method is named, when the method's row is gone, and when it cannot be read; the
 * failed read is written to the orders log. Never Joomla's blank new record for id 0 and never the model's false, so a
 * reader tests one thing. Null is no proof that the method is gone: {@see MethodState::of()} answers MISSING for that,
 * and throws when it cannot read.
 *
 * Before, a payment's ->params was false for a method that was gone, a blank record for a payment that names none and
 * null for a failed read, which nothing logged; a parcel read through the shipments ledger followed this rule already.
 *
 * @since  3.0.1
 */
final class MethodRecord
{
    /**
     * The method models this reader has asked, one per kind: each keeps the record it read last, so a method that
     * several rows of one order name one after the other is read once.
     *
     * @var array<string, PaymentModel|ShipmentModel>
     *
     * @since  3.0.1
     */
    private array $models = [];

    /**
     * The record of one method, read now.
     *
     * @param string $kind MethodState::PAYMENT or MethodState::SHIPMENT.
     * @param int $methodId The method named; an id under 1 names none.
     * @param string $for Whose method it is, for the log ("Payment #12").
     *
     * @throws InvalidArgumentException When the kind is neither.
     *
     * @since  3.0.1
     */
    public static function of(string $kind, int $methodId, string $for): ?object
    {
        return (new self())->read(kind: $kind, methodId: $methodId, for: $for);
    }

    /**
     * The record of one method, for a caller that reads several in a row (an order with its payments and parcels).
     *
     * @param string $kind MethodState::PAYMENT or MethodState::SHIPMENT.
     * @param int $methodId The method named; an id under 1 names none.
     * @param string $for Whose method it is, for the log ("Payment #12").
     *
     * @throws InvalidArgumentException When the kind is neither.
     *
     * @since  3.0.1
     */
    public function read(string $kind, int $methodId, string $for): ?object
    {
        $class = match ($kind) {
            MethodState::PAYMENT => PaymentModel::class,
            MethodState::SHIPMENT => ShipmentModel::class,
            default => throw new InvalidArgumentException('MethodRecord: the kind is "' . MethodState::PAYMENT . '" or "' . MethodState::SHIPMENT . '"; got "' . $kind . '".'),
        };

        if ($methodId < 1) {
            return null;
        }

        try {
            $this->models[$kind] ??= Models::create($class, ['ignore_request' => true]);
            $method = $this->models[$kind]->getItem($methodId);
        } catch (Throwable $e) {
            // A model that failed half way keeps the record it had begun to fill: the next read asks a new one.
            unset($this->models[$kind]);

            Log::add(
                entry:    $for . ': its ' . $kind . ' method #' . $methodId . ' could not be read: ' . ErrorText::of($e),
                priority: Log::WARNING,
                category: 'com_alfa.orders',
            );

            return null;
        }

        return \is_object($method) && (int) ($method->id ?? 0) === $methodId ? $method : null;
    }
}
