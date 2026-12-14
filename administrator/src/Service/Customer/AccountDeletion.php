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
use Alfa\Component\Alfa\Administrator\Helper\UserInfoHelper;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartRepository;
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
 * ({@see GuestDetails}). With no account, what the address left is all there is. What the books keep stays:
 *
 * - the orders keep their customer as they recorded it (name and e-mail address), their account link cleared, so they
 *   read as a deleted account's ({@see \Alfa\Component\Alfa\Administrator\Service\Order\OrderIdentity});
 * - an address an order names stays as that order's record, no longer the customer's;
 * - the credit account and its entries stay as they are, under the same number, and the account keeps the holder's
 *   name and e-mail address and when the account was deleted, so it reads as a deleted account's
 *   ({@see \Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger::holder()}). The ledger is kept by
 *   that number and takes no new entry on the account.
 *
 * Rules, methods and price rows that name the customer stay as staff set them; the plugin tells staff about them.
 *
 * @since  2.3.0
 */
final class AccountDeletion
{
    /**
     * Forget a customer's data and keep what the books need, in one transaction.
     *
     * @param int $userId The customer's Joomla account, 0 for none.
     * @param string $name Its name, as the account holds or held it.
     * @param string $email The customer's e-mail address: the deleted account's, or the one a removal request proved.
     * @param DatabaseInterface|null $db The connection; the container's when null.
     *
     * @return array<string, int> Per kind of row, how many went or changed: carts, addresses, addresses_kept,
     *                            profiles, recipients, keys, stock_alerts, orders, credit_accounts.
     *
     * @throws Throwable When a statement fails: nothing is changed then.
     *
     * @since  2.3.0
     */
    public static function forget(int $userId, string $name, string $email, ?DatabaseInterface $db = null): array
    {
        $done = ['carts' => 0, 'addresses' => 0, 'addresses_kept' => 0, 'profiles' => 0, 'recipients' => 0, 'keys' => 0, 'stock_alerts' => 0, 'orders' => 0, 'credit_accounts' => 0];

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
            $cartIds = $account ? array_map('intval', $db->setQuery('SELECT ' . $db->quoteName('id') . ' ' . $byUser('#__alfa_cart', 'id_customer'))->loadColumn() ?: []) : [];

            // The details of a guest's checkout, which no order names: the person's whatever cart still names them.
            foreach ($guest->records as $record) {
                $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_user_info') . ' WHERE ' . $db->quoteName('id') . ' = ' . (int) $record['id'])->execute();
                $done['addresses'] += $db->getAffectedRows();
            }

            foreach ([...$cartIds, ...$guest->cartIds] as $cartId) {
                $carts->emptyCart($cartId);
                $carts->deleteCart($cartId);
                $done['carts']++;
            }

            $done['stock_alerts'] = (new StockAlerts($db))->forgetCustomer(userId: $userId, email: $email);

            if (!$account) {
                TransactionState::commitLevel(db: $db);

                return $done;
            }

            // An address an order names is that order's record: it stays, no longer the customer's.
            foreach (array_map('intval', $db->setQuery('SELECT ' . $db->quoteName('id') . ' ' . $byUser('#__alfa_user_info', 'id_user'))->loadColumn() ?: []) as $addressId) {
                if (UserInfoHelper::isUsedInOrders(id: $addressId)) {
                    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_user_info') . ' SET ' . $db->quoteName('id_user') . ' = 0 WHERE ' . $db->quoteName('id') . ' = ' . $addressId)->execute();
                    $done['addresses_kept']++;

                    continue;
                }

                $db->setQuery('DELETE ' . $byUser('#__alfa_user_info', 'id_user') . ' AND ' . $db->quoteName('id') . ' = ' . $addressId)->execute();
                $done['addresses'] += $db->getAffectedRows();
            }

            foreach (['profiles' => ['#__alfa_users', 'id_user'], 'recipients' => ['#__alfa_orderstatus_recipients', 'id_user'], 'keys' => ['#__alfa_action_once', 'id_user']] as $kind => [$table, $column]) {
                $db->setQuery('DELETE ' . $byUser($table, $column))->execute();
                $done[$kind] = $db->getAffectedRows();
            }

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
}
