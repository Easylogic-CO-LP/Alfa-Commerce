<?php

/**
 * The shop's orders, held in this process's own copies: every table an order, its lines, a cart and what follows an
 * order (its payments, documents, credit, stock) write, with the catalogue they reach.
 *
 * WHY THIS EXISTS. Suites that place, change, pay, refund or document orders made them inside a transaction they
 * rolled back after, or as real rows they removed after. Either way, while the run went on the shop's own tables held
 * the run's rows and their locks, which other processes waited on or read around. A suite never writes a row of the
 * shop's, not for a moment, and the sets of tables these suites write are the same: one kit, not lines per suite.
 *
 * WHAT IT DOES. engage() holds the catalogue first (HeldCatalogue: an order's stock reaches the products, their
 * variants and the inventory's tables), then, in this process's copies (tests/harness/ProcessSeam.php), every table of
 * the orders the site lists, by family (FAMILIES): the orders with their statuses, every table of an order (its lines
 * and their fields and rule shares, its shipments and their lines, its payments, its rules, its contributions, its
 * downloads, its disputes, its activity log), the carts with their lines, fields and coupons and the cart rules with
 * theirs, the documents with their lines and taxes, their types and their numbering series, and the customers' credit
 * accounts and transactions; beside them (BESIDE) the payment references, the refund reports' outcomes and the claims
 * of actions done once; and every log a payment or shipping method's plugin keeps (LOGS). The runner's tables, among
 * them the inventory's effect outbox and the outbound deliveries, are held by every process that engages the seam.
 * A suite seals its work after it (ProcessSeam::seal()), so a table an order's write reaches that the kit does not hold
 * is refused and named the first time it is reached. On a run of its own tables (harness IsolatedRun) the run's tables
 * are already the process's own: nothing is held there (OwnRows::hold()), and the suite's work writes the run's tables.
 *
 * WHAT IT LEAVES TO THE SHOP (LEFT). What the order's code reads and never writes (the currencies, the form's fields,
 * the languages, ...), the shipping methods' scopes (OwnMethods holds them for methods of the run's own), and the
 * customers: an account (Joomla's users) and an address (alfa_user_info) are real rows of the run's own, made before
 * the seal and removed after it. The seam cannot hold the addresses (ProcessSeam::OWN_CONNECTIONS), so a save that
 * writes an address (an order's edit that adds one) is refused under the seal: a suite makes its addresses before, and
 * names them in the order (id_address_delivery, id_address_invoice). A table held is never left: the payment and
 * shipping methods are held with the catalogue (HeldCatalogue::BESIDE), who listens to the outbound feed and Joomla's
 * extensions by every process of the seam (ProcessSeam::copies()).
 *
 * WHO CALLS IT. A suite, once its container exists and its run's Super User, customers and addresses are made, before
 * its first record, outside a transaction; OwnStatuses, OwnMethods and OwnProduct come after it or before it alike:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldOrders.php';
 *   HeldOrders::engage($db);
 *   ProcessSeam::seal();
 *   try { ... the orders, carts, payments, documents ... } finally { ProcessSeam::unseal(); }
 *   ProcessSeam::untouched();               // [] when no shop row was changed and nothing written outside the copies
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/HeldCatalogue.php';
require_once __DIR__ . '/OwnRows.php';

use Joomla\Database\DatabaseInterface;

final class HeldOrders
{
    /**
     * The orders' tables by family, without the prefix: a name stands for that table and every table named after it
     * (alfa_cart: alfa_cart, alfa_cart_items, alfa_cart_rules ...); a name ending in _ for every table it begins.
     *
     * @var list<string>
     */
    public const FAMILIES = ['alfa_orders', 'alfa_order_', 'alfa_cart', 'alfa_documents', 'alfa_document_', 'alfa_customer_credit_'];

    /**
     * What an order's follow-ons write beside its families, without the prefix: the payment references, the refund
     * reports' outcomes and the claims of actions done once.
     *
     * @var list<string>
     */
    public const BESIDE = ['alfa_payment_references', 'alfa_refund_report_outcomes', 'alfa_action_once'];

    /** The logs a payment or shipping method's plugin keeps, by name without the prefix (alfa_payments_standard_logs). */
    public const LOGS = '/^alfa_(payments|shipments)_[a-z0-9_]+_logs$/';

    /**
     * What the order's code names and the kit leaves to the shop, without the prefix, with the reason: none of them
     * held, with the catalogue or by every process (held-orders HO2).
     *
     * @var array<string, string>
     */
    public const LEFT = [
        'alfa_currencies' => 'read',
        'alfa_form_fields' => 'read',
        'alfa_orderstatus_recipients' => 'the administrators a status e-mails, read; OwnStatuses holds it for statuses of the run\'s own',
        'alfa_users' => 'read',
        'languages' => 'read',
        'alfa_shipment_categories' => 'a method\'s scope, read; OwnMethods holds it for methods of the run\'s own',
        'alfa_shipment_excluded_categories' => 'the categories a shipping method does not deliver, read; OwnMethods holds it for methods of the run\'s own',
        'users' => 'a customer\'s account: a real row of the run\'s own, made before the seal',
        'alfa_user_info' => 'a customer\'s address: a real row of the run\'s own, made before the seal; the seam cannot hold it',
    ];

    /**
     * Hold the catalogue, then every table of the orders the site lists and what an order writes beside them, in this
     * process's copies; on a run nothing, the run's tables being the process's own (OwnRows::hold()).
     *
     * @param DatabaseInterface $db The process's driver, outside a transaction.
     *
     * @return list<string> Every table of the orders and the catalogue, without the prefix, sorted: held in copies off
     *                      a run, the run's own on one.
     */
    public static function engage(DatabaseInterface $db): array
    {
        $prefix = $db->getPrefix();
        // Listed before any copy exists of them: a listing never shows a copy.
        $listed = $db->setQuery('SHOW TABLES LIKE ' . $db->quote(str_replace('_', '\\_', $prefix) . '%'))->loadColumn() ?: [];
        $catalogue = HeldCatalogue::engage($db);
        $tables = self::tables(listed: array_map('strval', $listed), prefix: $prefix);
        OwnRows::hold($db, ...$tables);
        $held = array_values(array_unique([...$catalogue, ...$tables]));
        sort($held);

        return $held;
    }

    /**
     * The orders' tables engage() holds beside the catalogue, from the site's listing: those of a family, those beside
     * it and the methods' logs, without the prefix.
     *
     * @param list<string> $listed The site's tables, each with the prefix.
     * @param string       $prefix The site's table prefix.
     *
     * @return list<string>
     */
    public static function tables(array $listed, string $prefix): array
    {
        $held = [];

        foreach ($listed as $table) {
            if (!str_starts_with($table, $prefix)) {
                continue;
            }

            $name = substr($table, \strlen($prefix));
            $ofFamily = array_filter(self::FAMILIES, static fn (string $family): bool => str_ends_with($family, '_')
                ? str_starts_with($name, $family)
                : $name === $family || str_starts_with($name, $family . '_'));

            if ($ofFamily !== [] || \in_array($name, self::BESIDE, true) || preg_match(self::LOGS, $name)) {
                $held[] = $name;
            }
        }

        sort($held);

        return $held;
    }
}
