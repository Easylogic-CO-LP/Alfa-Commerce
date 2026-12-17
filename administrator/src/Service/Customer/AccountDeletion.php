<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Customer;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Api\IdempotencyKeys;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartRepository;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentReferenceVault;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * What Alfa Commerce does when a customer is to be forgotten, the one path, with two callers: the deletion of their
 * Joomla account, by anybody (Users, the REST API), which the system plugin hears (plg_system_alfasync,
 * onUserAfterDelete), and a removal request of Joomla's privacy tools, which the privacy plugin hears
 * (plg_privacy_alfa, onPrivacyRemoveData). The request does not delete the account: Joomla keeps it without its name
 * and address. An account deleted after its removal has nothing left to forget. What the customer may be given before
 * that is read in {@see CustomerData}.
 *
 * The customer's own data goes: the customer profile, the saved addresses, the carts with their lines, the one-time
 * action keys, the order statuses' staff recipient memberships and the back-in-stock requests, those made with the
 * customer's address included, and the cart and the details the address left at a guest's checkout
 * ({@see GuestDetails}). The payment credentials stored for the customer go too, active and revoked, so nothing can
 * charge them any more ({@see PaymentReferenceVault::forgetCustomer()}); with the customer's address, those stored with
 * a guest's order. With no account, what the address left is all there is. What the account held as staff goes as well:
 * the records it had open for editing are released, else nobody without Joomla's Check-in permission could edit them,
 * and the keys its REST API writes were made with are deleted. What the books keep stays:
 *
 * - the orders keep their customer as they recorded it (name and e-mail address), their account link cleared, so they
 *   read as a deleted account's ({@see \Alfa\Component\Alfa\Administrator\Service\Order\OrderIdentity});
 * - an address an order names stays as that order's record, no longer the customer's;
 * - the credit account and its entries stay as they are, under the same number, and the account keeps the holder's
 *   name and e-mail address and when the account was deleted, so it reads as a deleted account's
 *   ({@see \Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger::holder()}). The ledger is kept by
 *   that number and takes no new entry on the account.
 *
 * Rules, methods and price rows that name the customer stay as staff set them; the plugin tells staff about them. So
 * does the number of who made or last changed a record, issued or voided a document, took a payment or moved stock: it
 * says who acted in the shop's own records, and reads as a number once the account is gone. What each column of the
 * schema does is stated, column by column, in the account deletion suite.
 *
 * @since  3.0.0
 */
final class AccountDeletion
{
    /**
     * The tables whose records an edit form locks for the one who has it open (checked_out).
     *
     * @var list<string>
     *
     * @since  3.0.0
     */
    private const LOCKED = [
        '#__alfa_cart_rules', '#__alfa_categories', '#__alfa_currencies', '#__alfa_discounts', '#__alfa_document_series',
        '#__alfa_form_field_groups', '#__alfa_form_fields', '#__alfa_item_fields', '#__alfa_items', '#__alfa_labels',
        '#__alfa_manufacturers', '#__alfa_orders', '#__alfa_orders_statuses', '#__alfa_page_sections', '#__alfa_payments',
        '#__alfa_places', '#__alfa_shipments', '#__alfa_taxes',
    ];

    /**
     * Forget a customer's data and keep what the books need, in one transaction.
     *
     * @param int $userId The customer's Joomla account, 0 for none.
     * @param string $name Its name, as the account holds or held it.
     * @param string $email The customer's e-mail address: the deleted account's, or the one a removal request proved.
     * @param DatabaseInterface|null $db The connection; the container's when null.
     *
     * @return array<string, int> Per kind of row, how many went or changed: carts, addresses, addresses_kept,
     *                            profiles, recipients, keys, api_keys, stock_alerts, payment_references, locks,
     *                            orders, credit_accounts.
     *
     * @throws Throwable When a statement fails: nothing is changed then.
     *
     * @since  3.0.0
     */
    public static function forget(int $userId, string $name, string $email, ?DatabaseInterface $db = null): array
    {
        $done = [
            'carts' => 0, 'addresses' => 0, 'addresses_kept' => 0, 'profiles' => 0, 'recipients' => 0, 'keys' => 0, 'api_keys' => 0,
            'stock_alerts' => 0, 'payment_references' => 0, 'locks' => 0, 'orders' => 0, 'credit_accounts' => 0,
        ];

        if ($userId <= 0 && GuestDetails::plain(email: $email) === '') {
            return $done;
        }

        // 0 is what every guest's record holds: it names nobody, and nothing is read or written by it below.
        $account = $userId > 0;
        $db = TransactionState::driver(db: $db ?? Factory::getContainer()->get(DatabaseInterface::class));
        $byUser = static fn (string $table, string $column): string => 'FROM ' . $db->quoteName($table) . ' WHERE ' . $db->quoteName($column) . ' = ' . $userId;
        $db->transactionStart(true);

        try {
            // The carts before the saved addresses: they name them. What the e-mail address left at a guest's checkout
            // is found before any of it goes.
            $guest = new GuestDetails(db: $db, email: $email);
            $carts = new CartRepository(db: $db);
            $details = new UnusedGuestDetails(db: $db);
            $cartIds = $account ? array_map('intval', $db->setQuery('SELECT ' . $db->quoteName('id') . ' ' . $byUser('#__alfa_cart', 'id_customer'))->loadColumn() ?: []) : [];

            // The details of a guest's checkout, which no order names: the person's whatever cart still names them.
            $done['addresses'] = $details->delete(ids: array_column($guest->records, 'id'), besideCarts: true);

            foreach ([...$cartIds, ...$guest->cartIds] as $cartId) {
                $carts->emptyCart($cartId);
                $carts->deleteCart($cartId);
                $done['carts']++;
            }

            $done['stock_alerts'] = (new StockAlerts($db))->forgetCustomer(userId: $userId, email: $email);
            $done['payment_references'] = PaymentReferenceVault::forgetCustomer(userId: $userId, email: $email, db: $db);

            if (!$account) {
                TransactionState::commitLevel(db: $db);

                return $done;
            }

            // The addresses are no longer the customer's. One an order names is that order's record and stays.
            $addresses = $db->setQuery('SELECT ' . $db->quoteName('id') . ' ' . $byUser('#__alfa_user_info', 'id_user'))->loadColumn() ?: [];
            $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_user_info') . ' SET ' . $db->quoteName('id_user') . ' = 0 WHERE ' . $db->quoteName('id_user') . ' = ' . $userId)->execute();
            $deleted = $details->delete(ids: $addresses, besideCarts: true);
            $done['addresses'] += $deleted;
            $done['addresses_kept'] = \count($addresses) - $deleted;

            foreach ([
                'profiles' => ['#__alfa_users', 'id_user'],
                'recipients' => ['#__alfa_orderstatus_recipients', 'id_user'],
                'keys' => ['#__alfa_action_once', 'id_user'],
                'api_keys' => [IdempotencyKeys::TABLE, 'created_by'],
            ] as $kind => [$table, $column]) {
                $db->setQuery('DELETE ' . $byUser($table, $column))->execute();
                $done[$kind] = $db->getAffectedRows();
            }

            $done['locks'] = self::releaseLocks(db: $db, userId: $userId);

            // The orders keep the customer they recorded; the cleared link is what tells every reader the account was
            // deleted, and it can never point at another account.
            $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_orders') . ' SET ' . $db->quoteName('id_user') . ' = NULL WHERE ' . $db->quoteName('id_user') . ' = ' . $userId)->execute();
            $done['orders'] = $db->getAffectedRows();

            // The credit account keeps who its holder was, and when the account was deleted; its entries are untouched.
            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->quoteName('#__alfa_customer_credit_accounts'))
                    ->set($db->quoteName('customer_name') . ' = :name')
                    ->set($db->quoteName('customer_email') . ' = :email')
                    ->set($db->quoteName('holder_deleted') . ' = UTC_TIMESTAMP()')
                    ->where($db->quoteName('id_user') . ' = :userId')
                    ->where($db->quoteName('holder_deleted') . ' IS NULL')
                    ->bind(':name', $name)
                    ->bind(':email', $email)
                    ->bind(':userId', $userId, ParameterType::INTEGER),
            )->execute();
            $done['credit_accounts'] = $db->getAffectedRows();

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        return $done;
    }

    /**
     * Release the records the account had open for editing, as a check-in does. They are found by one read that locks
     * nothing, then each is written by its key, so no list is held while the account goes.
     *
     * @param DatabaseInterface $db The connection.
     * @param int $userId The account.
     *
     * @return int The records released.
     *
     * @since  3.0.0
     */
    private static function releaseLocks(DatabaseInterface $db, int $userId): int
    {
        $held = [];

        foreach ($db->setQuery(implode(' UNION ALL ', array_map(
            static fn (int $at, string $table): string => 'SELECT ' . $at . ' AS ' . $db->quoteName('at') . ', ' . $db->quoteName('id') . ' FROM ' . $db->quoteName($table)
                . ' WHERE ' . $db->quoteName('checked_out') . ' = ' . $userId,
            array_keys(self::LOCKED),
            self::LOCKED,
        )))->loadAssocList() ?: [] as $row) {
            $held[self::LOCKED[(int) $row['at']]][] = (int) $row['id'];
        }

        $released = 0;

        foreach ($held as $table => $ids) {
            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->quoteName($table))
                    ->set($db->quoteName('checked_out') . ' = NULL')
                    ->set($db->quoteName('checked_out_time') . ' = NULL')
                    ->whereIn($db->quoteName('id'), $ids)
                    ->where($db->quoteName('checked_out') . ' = ' . $userId),
            )->execute();
            $released += (int) $db->getAffectedRows();
        }

        return $released;
    }
}
