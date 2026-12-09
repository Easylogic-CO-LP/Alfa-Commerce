<?php

/**
 * A run offers only payment and shipping methods of its own, in its own process.
 *
 * WHY THIS EXISTS. A record that places or prices a cart through "the first
 * published method" depends on the shop's methods: a method the merchant
 * publishes, unpublishes or edits moves the record although nothing in the code
 * changed, and a gateway's sandbox is not the record's to call. Writing the
 * shop's method rows to suit the run would change every visitor's checkout while
 * it runs.
 *
 * WHAT IT DOES. It holds the method tables, their names and their scope pivots in
 * this process's own copies (tests/harness/ProcessSeam.php): every shop method is
 * unpublished there, and one payment method and one shipping method of the
 * run's own are written there, open to every category, manufacturer, place,
 * group and user, each named in every language table; the shipping method's
 * Shipping tax is Fixed (its own rules, none here). The product's own queries
 * read the copies, so the run's carts and orders are offered exactly these two;
 * every other process, the shop's visitors included, reads the real tables,
 * which are never written. The copies go when the connection closes.
 *
 * WHO CALLS IT. A golden master, once its container exists and before its first
 * fixture, outside a transaction:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnMethods.php';
 *   [$payment, $shipment] = OwnMethods::engage($db,
 *       payment: ['type' => 'standard', 'name' => 'Standard', 'params' => [...]],
 *       shipment: ['type' => 'standard', 'name' => '...', 'params' => [...]]);
 *   $another = OwnMethods::shipment(['type' => 'standard', 'name' => '...', 'params' => [...], 'ordering' => 1]);
 *   $other = OwnMethods::payment(['type' => 'standard', 'name' => '...', 'params' => [], 'state' => 0]);
 *   ...
 *
 * A run that needs more than one shipping method (one that charges carriage and
 * one that does not) adds each further one with shipment(), right after
 * engage() and before its first cart is priced: the published methods are read
 * once per process (ProcessSeam.php). A further payment method (one an order is
 * moved to, published or not) comes from payment() the same way.
 *   ProcessSeam::untouched();   // [] when no shop row was changed
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/ProcessSeam.php';

use Joomla\Database\DatabaseInterface;

final class OwnMethods
{
    /** Per kind: the scope pivots the storefront reads, table suffix => column. */
    private const PIVOTS = [
        'payment'  => ['categories' => 'category_id', 'manufacturers' => 'manufacturer_id', 'users' => 'user_id',
            'usergroups' => 'usergroup_id', 'places' => 'place_id', 'shipments' => 'shipment_id'],
        'shipment' => ['categories' => 'category_id', 'manufacturers' => 'manufacturer_id', 'users' => 'user_id',
            'usergroups' => 'usergroup_id', 'places' => 'place_id'],
    ];

    /**
     * Per kind, the per-language name tables engage() found, with their columns: empty until it ran.
     *
     * @var array<string, array<string, string[]>>
     */
    private static array $names = [];

    /**
     * Hold the method tables in this process's copies and offer one method of each kind of the run's own.
     *
     * @param DatabaseInterface $db       The process's driver.
     * @param array             $payment  'type' (the plugin), 'name', 'params' (decoded settings).
     * @param array             $shipment 'type' (the plugin), 'name', 'params' (decoded settings).
     *
     * @return int[] The payment method's id and the shipping method's id, both of this run's range.
     *
     * @since  1.14.0
     */
    public static function engage(DatabaseInterface $db, array $payment, array $shipment): array
    {
        $names = [];
        $tables = [];

        // The name tables are listed before any copy exists: a listing never shows a copy.
        foreach (['payment', 'shipment'] as $kind) {
            $tables[] = 'alfa_' . $kind . 's';
            $names[$kind] = ProcessSeam::languageTables($db, 'alfa_' . $kind . 's');
            array_push($tables, ...array_keys($names[$kind]));

            foreach (array_keys(self::PIVOTS[$kind]) as $pivot) {
                $tables[] = 'alfa_' . $kind . '_' . $pivot;
            }
        }

        ProcessSeam::engage($db, ...$tables);
        self::$names = $names;
        $ids = [];

        foreach (['payment' => $payment, 'shipment' => $shipment] as $kind => $method) {
            // Every shop method is unpublished in this process's copy, and only there.
            ProcessSeam::update('alfa_' . $kind . 's', ['state' => 0], []);
            $ids[] = self::make(kind: $kind, method: $method);
        }

        return $ids;
    }

    /**
     * One more shipping method of the run's own, in this process's copies, open to everybody as engage()'s is.
     *
     * @param array $method 'type' (the plugin), 'name', 'params' (decoded settings), and 'ordering' (0 when not
     *                      given): the storefront offers the methods by their ordering, then by id.
     *
     * @return int Its id, of this run's range.
     *
     * @throws \LogicException When engage() has not run in this process.
     *
     * @since  2.3.0
     */
    public static function shipment(array $method): int
    {
        if (!isset(self::$names['shipment'])) {
            throw new \LogicException('OwnMethods::shipment() adds to the methods engage() holds; engage() has not run');
        }

        return self::make(kind: 'shipment', method: $method);
    }

    /**
     * One more payment method of the run's own, in this process's copies, open to everybody as engage()'s is.
     *
     * @param array $method 'type' (the plugin), 'name', 'params' (decoded settings), and optionally 'ordering' (0) and
     *                      'state' (1, published; 0 writes a method the checkout does not offer, which an order may
     *                      still name).
     *
     * @return int Its id, of this run's range.
     *
     * @throws \LogicException When engage() has not run in this process.
     *
     * @since  2.3.0
     */
    public static function payment(array $method): int
    {
        if (!isset(self::$names['payment'])) {
            throw new \LogicException('OwnMethods::payment() adds to the methods engage() holds; engage() has not run');
        }

        return self::make(kind: 'payment', method: $method);
    }

    /**
     * Write one method of the run's own in this process's copies: its row, its name in every language table and the
     * 0 row of every scope.
     *
     * @param string $kind   'payment' or 'shipment'.
     * @param array  $method 'type', 'name', 'params', and optionally 'ordering' and 'state' (1 when not given).
     *
     * @return int Its id.
     *
     * @since  2.3.0
     */
    private static function make(string $kind, array $method): int
    {
        if (trim((string) ($method['type'] ?? '')) === '' || trim((string) ($method['name'] ?? '')) === '') {
            throw new \InvalidArgumentException('a method of the run\'s own needs a type and a name');
        }

        $methodRow = [
            'type'            => (string) $method['type'],
            'color'           => '',
            'bg_color'        => '',
            'params'          => json_encode($method['params'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'show_on_product' => 0,
            'ordering'        => (int) ($method['ordering'] ?? 0),
            'created_by'      => 0,
            'modified_by'     => 0,
            'state'           => (int) ($method['state'] ?? 1),
        ];

        // The shipping method taxes its charge by its own rules (Fixed), so a record prices shipping as it always
        // has, whatever tax its goods carry.
        if ($kind === 'shipment') {
            $methodRow['shipping_tax_mode'] = 'fixed';
        }

        $id = ProcessSeam::insert('alfa_' . $kind . 's', $methodRow);

        foreach (self::$names[$kind] as $table => $columns) {
            $row = ['id_' . $kind => $id, 'name' => (string) $method['name']];

            if (\in_array('description', $columns, true)) {
                $row['description'] = '';
            }

            ProcessSeam::link($table, $row);
        }

        // Open to everybody: the 0 row of every scope.
        foreach (self::PIVOTS[$kind] as $pivot => $column) {
            ProcessSeam::link('alfa_' . $kind . '_' . $pivot, [$kind . '_id' => $id, $column => 0]);
        }

        return $id;
    }
}
