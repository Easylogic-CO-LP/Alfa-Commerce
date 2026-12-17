<?php

/**
 * The shop's places, held in this process's own copies: every table a save, an import or a delete of a place writes or
 * locks, but the addresses.
 *
 * WHY THIS EXISTS. Suites that make, load, order or delete countries and regions wrote them inside a transaction they
 * rolled back after, and the shop's own tables held the run's places and their locks while the run went on. A suite
 * never writes a row of the shop's, not for a moment, and the places are the same set of tables for each of them.
 *
 * WHAT IT DOES. engage() holds, in this process's copies (tests/harness/ProcessSeam.php), every table of the places
 * the site lists (on a run of its own tables, harness IsolatedRun, nothing: those tables are already the process's
 * own, harness OwnRows, the one rule of the kits), by family (FAMILIES): the places, their names in each content
 * language and their order in each (PlaceOrder's tree); beside them (BESIDE) Joomla's action log, which a model's
 * save and delete write, and the place scopes of the discounts, the taxes and the payment and shipping methods,
 * which a delete reads under a lock and empties (RuleScopeGuard, PlaceModel::delete()). Holding the places holds
 * what the shop derives from them too (ProcessSeam::DERIVATIONS): the group sets, the price contexts and the index,
 * whole. A suite seals its work after it (ProcessSeam::seal()), so a table a place's write reaches that the kit does
 * not hold is refused and named the first time it is reached.
 *
 * WHAT IT LEAVES TO THE SHOP (LEFT). What the places' code reads and never writes, and the customers' addresses: a
 * delete of a place first reads, under a lock, whether an address holds it (AddressPlaces), and no copy can hold the
 * addresses (ProcessSeam::OWN_CONNECTIONS), so under the seal a delete of a place through the model is refused.
 *
 * WHO CALLS IT. A suite, once its container exists and its run's Super User is made, before its first place, outside a
 * transaction; with the other kits in either order:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldPlaces.php';
 *   HeldPlaces::engage($db);
 *   ProcessSeam::seal();
 *   try { ... the places ... } finally { ProcessSeam::unseal(); }
 *   ProcessSeam::untouched();               // [] when no shop row was changed and nothing written outside the copies
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/ProcessSeam.php';
require_once __DIR__ . '/OwnRows.php';

use Joomla\Database\DatabaseInterface;

final class HeldPlaces
{
    /**
     * The places' tables by family, without the prefix: a name stands for that table and every table named after it
     * (alfa_places: alfa_places, alfa_places_en_gb, alfa_places_tree).
     *
     * @var list<string>
     */
    public const FAMILIES = ['alfa_places'];

    /**
     * What a place's save or delete writes or locks beside the places, without the prefix: Joomla's action log and the
     * place scopes of the rules and the methods.
     *
     * @var list<string>
     */
    public const BESIDE = ['action_logs', 'alfa_discount_places', 'alfa_tax_places', 'alfa_payment_places', 'alfa_shipment_places'];

    /**
     * What the places' code names and the kit leaves to the shop, without the prefix, with the reason.
     *
     * @var array<string, string>
     */
    public const LEFT = [
        'alfa_user_info' => 'an address that holds a place, read under a lock by a delete (AddressPlaces); no copy can hold it',
        'alfa_orders' => 'read, with the addresses an order names; HeldOrders holds it',
        'alfa_form_fields' => 'read: which checkout fields hold a place',
        'alfa_currencies' => 'read',
        'alfa_items_prices' => 'read by a delete; HeldCatalogue holds it',
        'alfa_meta' => 'the runner\'s own rows, held by every process that engages the seam',
        'users' => 'read',
    ];

    /**
     * Hold every table of the places the site lists, and what a place's save or delete writes beside them, in this
     * process's copies; on a run, nothing (OwnRows).
     *
     * @param DatabaseInterface $db The process's driver, outside a transaction.
     *
     * @return list<string> The tables of the places, without the prefix: held in the copies off a run, the run's own on
     *                      one.
     */
    public static function engage(DatabaseInterface $db): array
    {
        $prefix = $db->getPrefix();
        // Listed before any copy exists of them: a listing never shows a copy.
        $listed = $db->setQuery('SHOW TABLES LIKE ' . $db->quote(str_replace('_', '\\_', $prefix) . '%'))->loadColumn() ?: [];
        $tables = self::tables(listed: array_map('strval', $listed), prefix: $prefix);
        OwnRows::hold($db, ...$tables);

        return $tables;
    }

    /**
     * The tables engage() holds, from the site's listing: those of a family and those beside it, without the prefix.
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
            $ofFamily = array_filter(self::FAMILIES, static fn (string $family): bool => $name === $family || str_starts_with($name, $family . '_'));

            if ($ofFamily !== [] || \in_array($name, self::BESIDE, true)) {
                $held[] = $name;
            }
        }

        sort($held);

        return $held;
    }
}
