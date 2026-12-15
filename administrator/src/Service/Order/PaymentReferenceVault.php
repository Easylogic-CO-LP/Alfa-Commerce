<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Customer\GuestDetails;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use stdClass;

/**
 * PaymentReferenceVault: the payment credential VAULT.
 *
 * Owns `#__alfa_payment_references`, the credential vault: stored
 * credentials for merchant-initiated charges are a first-class PAYMENTS
 * entity, reusable across consumers (subscriptions today, saved-cards
 * checkout tomorrow), revocable, with expiry visibility for pre-dunning.
 *
 * The `reference` payload is OPAQUE gateway-owned JSON: written from a
 * StoreReferenceEvent result, handed back verbatim to ChargeReferenceEvent.
 * Core never interprets it. Consumers store only the vault row id.
 *
 * Revocation keeps the row (state 0): audit stays intact and consumers
 * discover the credential is gone through findActive() returning null.
 * A customer whose account is deleted takes the row with it
 * ({@see self::forgetCustomer()}): findActive() answers null for it too.
 *
 * @since  2.0.0
 */
class PaymentReferenceVault
{
    /**
     * Persist a reference produced by a StoreReferenceEvent.
     *
     * @api DURABLE: writes the reference and answers its row's id.
     *
     * @param int $userId Owning customer (0 = guest).
     * @param int $paymentMethodId `#__alfa_payments` row that can charge it.
     * @param string $gateway Payment plugin element (denormalized guard).
     * @param int $originOrderId Order whose customer-present payment made the mandate.
     * @param array $reference Opaque gateway payload.
     * @param string $label Customer-facing display ('' ok).
     * @param string|null $expiresAt Credential expiry (UTC SQL) or null.
     *
     * @return int New vault row id.
     *
     * @since  2.0.0
     */
    public static function store(
        int $userId,
        int $paymentMethodId,
        string $gateway,
        int $originOrderId,
        array $reference,
        string $label = '',
        ?string $expiresAt = null,
    ): int {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $row = new stdClass();
        $row->id_user = $userId;
        $row->id_payment_method = $paymentMethodId;
        $row->gateway = $gateway;
        $row->id_origin_order = $originOrderId;
        $row->reference = json_encode($reference, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $row->label = substr($label, 0, 100);
        $row->expires_at = $expiresAt;
        $row->state = 1;
        $row->created = Factory::getDate('now', 'UTC')->toSql();
        $row->created_by = $userId;

        $db->insertObject('#__alfa_payment_references', $row, 'id');

        return (int) $row->id;
    }

    /**
     * Load an ACTIVE reference row, payload decoded onto ->reference.
     *
     * @api READ ONLY: an active reference by its id, or null when it is not active.
     *
     * Null for one revoked, one gone with its customer (the delete of an account, or a removal request, deletes the
     * references), one of another gateway and one that could not be read: the same answer for each, so a consumer
     * treats them alike, as a credential that is gone, and falls back to manual payment.
     *
     * @param int $id Vault row id.
     * @param string|null $gateway When given, the row must belong to this
     *                             gateway (guards against method retyping).
     *
     * @since  2.0.0
     */
    public static function findActive(int $id, ?string $gateway = null): ?object
    {
        if ($id <= 0) {
            return null;
        }

        try {
            $db = Factory::getContainer()->get('DatabaseDriver');

            $query = $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_payment_references'))
                ->where($db->quoteName('id') . ' = :id')
                ->where($db->quoteName('state') . ' = 1')
                ->bind(':id', $id);

            $db->setQuery(query: $query);
            $row = $db->loadObject();

            if ($row === null || ($gateway !== null && $row->gateway !== $gateway)) {
                return null;
            }

            $row->reference = json_decode((string) $row->reference, true) ?: [];

            return $row;
        } catch (Exception $e) {
            Log::add(
                entry:    'PaymentReferenceVault::findActive failed for #' . $id . ': ' . ErrorText::of($e),
                priority: Log::ERROR,
                category: 'com_alfa.orders',
            );

            return null;
        }
    }

    /**
     * Active references of a customer, for a saved-cards gateway's choice of a stored card.
     *
     * @api READ ONLY: a customer's active references, newest first.
     *
     * @param int $userId Customer id.
     *
     * @return object[] Rows with decoded ->reference, newest first.
     *
     * @since  2.0.0
     */
    public static function findForUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__alfa_payment_references'))
            ->where($db->quoteName('id_user') . ' = :userId')
            ->where($db->quoteName('state') . ' = 1')
            ->order($db->quoteName('id') . ' DESC')
            ->bind(':userId', $userId);

        $db->setQuery(query: $query);
        $rows = $db->loadObjectList() ?: [];

        foreach ($rows as $row) {
            $row->reference = json_decode((string) $row->reference, true) ?: [];
        }

        return $rows;
    }

    /**
     * Revoke a reference (audit-preserving soft delete).
     *
     * @param int $id Vault row id.
     *
     * @return bool True when a row was revoked.
     *
     * @since  2.0.0
     */
    public static function revoke(int $id): bool
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->update($db->quoteName('#__alfa_payment_references'))
            ->set($db->quoteName('state') . ' = 0')
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('state') . ' = 1')
            ->bind(':id', $id);

        $db->setQuery(query: $query);
        $db->execute();

        return (int) $db->getAffectedRows() === 1;
    }

    /**
     * Delete every credential stored for a customer, active and revoked, payload and label with it: the account's, and
     * a guest's, stored with an order placed at the customer's address. Nothing keeps it for the books: the order it
     * was stored with holds the payment it was made by, and whoever holds its id learns from findActive() that it is
     * gone, as for a revoked one.
     *
     * Runs on the caller's connection, inside its transaction
     * ({@see \Alfa\Component\Alfa\Administrator\Service\Customer\AccountDeletion}). The provider is not told.
     *
     * @param int $userId The customer's account, 0 for none.
     * @param string $email The customer's proven e-mail address, '' for none.
     * @param DatabaseInterface $db The connection.
     *
     * @return int The credentials deleted.
     *
     * @since  3.0.0
     */
    public static function forgetCustomer(int $userId, string $email, DatabaseInterface $db): int
    {
        $table = $db->quoteName('#__alfa_payment_references');
        $address = GuestDetails::plain(email: $email);
        $ids = $userId > 0 ? ($db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($table)
                ->where($db->quoteName('id_user') . ' = :userId')
                ->bind(':userId', $userId, ParameterType::INTEGER),
        )->loadColumn() ?: []) : [];

        if ($address !== '') {
            $placed = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['v.id', 'o.customer_email']))
                    ->from($db->quoteName('#__alfa_payment_references', 'v'))
                    ->join('INNER', $db->quoteName('#__alfa_orders', 'o'), $db->quoteName('o.id') . ' = ' . $db->quoteName('v.id_origin_order'))
                    ->where($db->quoteName('v.id_user') . ' = 0')
                    ->where($db->quoteName('o.customer_email') . ' = :address')
                    ->bind(':address', $address),
            )->loadAssocList() ?: [];

            // Letter by letter: the database's own comparison takes an accented letter for its plain one.
            foreach ($placed as $row) {
                if (GuestDetails::plain(email: (string) $row['customer_email']) === $address) {
                    $ids[] = $row['id'];
                }
            }
        }

        if ($ids === []) {
            return 0;
        }

        $db->setQuery($db->getQuery(true)->delete($table)->whereIn($db->quoteName('id'), array_map('intval', $ids)))->execute();

        return (int) $db->getAffectedRows();
    }

    /**
     * Stamp a successful charge (dunning/expiry reporting reads this).
     *
     * @param int $id Vault row id.
     *
     * @since  2.0.0
     */
    public static function markUsed(int $id): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $now = Factory::getDate('now', 'UTC')->toSql();

        $query = $db->getQuery(true)
            ->update($db->quoteName('#__alfa_payment_references'))
            ->set($db->quoteName('last_used_at') . ' = :now')
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':now', $now)
            ->bind(':id', $id);

        $db->setQuery(query: $query);
        $db->execute();
    }
}
