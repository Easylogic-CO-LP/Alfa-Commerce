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
 * WHAT IT DOES. Off a run it holds the method tables, their names and their scope
 * pivots in this process's own copies (tests/harness/ProcessSeam.php), with the taxes a
 * shipping method's charge carries (alfa_shipment_taxes), the categories a
 * shipping method does not deliver (alfa_shipment_excluded_categories) and the
 * taxes a payment method's fee carries (alfa_payment_fee_taxes): every table
 * the method's model writes on a save (tables(), read against the models'
 * code by tests/setup/own-methods-suite.php [OM6]). On a run of its own tables
 * (harness IsolatedRun) those tables are already the process's own and nothing
 * is held: the rows are written in the run's tables (harness OwnRows, the one
 * rule of the kits). Every shop method is
 * unpublished there, and one payment method and one shipping method of the
 * run's own are written there, open to every category (unless it names its
 * own), manufacturer, place, group and user, each named in every language
 * table; the shipping method's
 * Shipping tax is Fixed (its own rules: the taxes it names, none unless it names
 * some). A method of the run's own delivers every category it serves and
 * carries no fee tax; a suite that needs either writes the rows in the copies.
 * The product's own queries read the copies, or the run's tables, so the run's
 * carts and orders are offered exactly these two; off a run every other process,
 * the shop's visitors included, reads the real tables, which are never written.
 * The copies go when the connection closes, a run's tables with the run.
 *
 * A METHOD OF THE RUN'S OWN is given as an array:
 *   - 'type'       the plugin; 'name' its name in every language; 'params' its
 *                  settings, decoded;
 *   - 'ordering'   0 when not given: the storefront offers the methods by their
 *                  ordering, then by id;
 *   - 'state'      1 (published) when not given; 0 writes a method the checkout
 *                  does not offer, which an order may still name;
 *   - 'show_on_product' 1 to name it on the product page; 0 when not given;
 *   - 'categories' the categories it serves: every one when not given; a list of
 *                  categories serves those and the ones below them; an empty list
 *                  serves none (scoped to categories, none given), so every line
 *                  is refused;
 *   - 'manufacturers', 'users', 'usergroups', 'places' (and a payment method's
 *                  'shipments') the others it is open to, each a scope as the
 *                  method's screen keeps it: every one when not given (its 0
 *                  row); a list of ids opens it to those alone; an empty list to
 *                  none;
 *   - 'taxes'      a shipping method only: the taxes its charge carries (Fixed),
 *                  by id; none when not given, an untaxed charge.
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
 * A shipping method that charges carriage takes its settings from charging():
 *   shipment: ['type' => 'standard', 'name' => '...', 'params' => OwnMethods::charging('5.00')]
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
require_once __DIR__ . '/OwnRows.php';

use Joomla\Database\DatabaseInterface;

final class OwnMethods
{
    /** Per kind: the scope pivots the storefront reads, table suffix => column. Each holds the 0 row (everybody) unless a method names its own. */
    private const PIVOTS = [
        'payment'  => ['categories' => 'category_id', 'manufacturers' => 'manufacturer_id', 'users' => 'user_id',
            'usergroups' => 'usergroup_id', 'places' => 'place_id', 'shipments' => 'shipment_id'],
        'shipment' => ['categories' => 'category_id', 'manufacturers' => 'manufacturer_id', 'users' => 'user_id',
            'usergroups' => 'usergroup_id', 'places' => 'place_id'],
    ];

    /** Per kind: the tables of a method's own rules, table suffix => column, a row for each the method names and none else. */
    private const RULES = [
        'payment'  => [],
        'shipment' => ['taxes' => 'tax_id'],
    ];

    /** Per kind: the tables of a method's own lists the model writes and a method of the run's own holds no row of, table suffix. */
    private const LISTS = [
        'payment'  => ['fee_taxes'],
        'shipment' => ['excluded_categories'],
    ];

    /**
     * Per kind, the per-language name tables engage() found, with their columns: empty until it ran.
     *
     * @var array<string, array<string, string[]>>
     */
    private static array $names = [];

    /** @var DatabaseInterface|null The driver engage() wrote with: the methods added after it are written with it. */
    private static ?DatabaseInterface $db = null;

    /**
     * Hold the method tables in this process's copies (on a run, nothing: OwnRows) and offer one method of each kind of
     * the run's own.
     *
     * @param DatabaseInterface $db       The process's driver.
     * @param array             $payment  The payment method, as the header describes a method of the run's own.
     * @param array             $shipment The shipping method, as the header describes a method of the run's own.
     *
     * @return int[] The payment method's id and the shipping method's id, both of this run's range.
     *
     * @since  1.14.0
     */
    public static function engage(DatabaseInterface $db, array $payment, array $shipment): array
    {
        $names = [];
        $tables = self::tables();

        // The name tables are listed before any copy exists: a listing never shows a copy.
        foreach (['payment', 'shipment'] as $kind) {
            $names[$kind] = ProcessSeam::languageTables($db, 'alfa_' . $kind . 's');
            array_push($tables, ...array_keys($names[$kind]));
        }

        OwnRows::hold($db, ...$tables);
        self::$names = $names;
        self::$db = $db;
        $ids = [];

        foreach (['payment' => $payment, 'shipment' => $shipment] as $kind => $method) {
            // Every shop method is unpublished in this process's copy or the run's table, and only there.
            OwnRows::update($db, 'alfa_' . $kind . 's', ['state' => 0], []);
            $ids[] = self::make(db: $db, kind: $kind, method: $method);
        }

        return $ids;
    }

    /**
     * The tables engage() holds beside the methods' name tables, without the prefix: each kind's method table, its scope
     * pivots, its own rules and its own lists.
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    public static function tables(): array
    {
        $tables = [];

        foreach (['payment', 'shipment'] as $kind) {
            $tables[] = 'alfa_' . $kind . 's';

            foreach ([...array_keys(self::PIVOTS[$kind]), ...array_keys(self::RULES[$kind]), ...self::LISTS[$kind]] as $suffix) {
                $tables[] = 'alfa_' . $kind . '_' . $suffix;
            }
        }

        return $tables;
    }

    /**
     * The settings of a standard shipping method that charges the given cost on every order, wherever it delivers:
     * one zone of every postcode, weight, size and order amount.
     *
     * @param string $cost The carriage, as the method's settings store it ('5.00'; '0' charges none).
     *
     * @return array The method's 'params'.
     *
     * @since  2.3.0
     */
    public static function charging(string $cost): array
    {
        return ['cost-per-place' => ['cost-per-place0' => ['costs' => ['costs0' => [
            'zip-start' => '0', 'zip-end' => '999999', 'weight-max' => '100000', 'width-max' => '100000', 'height-max' => '100000',
            'depth-max' => '100000', 'amount-start' => '0', 'amount-end' => '0', 'cost' => $cost,
        ]]]]];
    }

    /**
     * One more shipping method of the run's own, in this process's copies or the run's tables.
     *
     * @param array $method The method, as the header describes a method of the run's own.
     *
     * @return int Its id, of this run's range.
     *
     * @throws \LogicException When engage() has not run in this process.
     *
     * @since  2.3.0
     */
    public static function shipment(array $method): int
    {
        $db = self::$db;

        if ($db === null || !isset(self::$names['shipment'])) {
            throw new \LogicException('OwnMethods::shipment() adds to the methods engage() holds; engage() has not run');
        }

        return self::make(db: $db, kind: 'shipment', method: $method);
    }

    /**
     * One more payment method of the run's own, in this process's copies or the run's tables.
     *
     * @param array $method The method, as the header describes a method of the run's own.
     *
     * @return int Its id, of this run's range.
     *
     * @throws \LogicException When engage() has not run in this process.
     *
     * @since  2.3.0
     */
    public static function payment(array $method): int
    {
        $db = self::$db;

        if ($db === null || !isset(self::$names['payment'])) {
            throw new \LogicException('OwnMethods::payment() adds to the methods engage() holds; engage() has not run');
        }

        return self::make(db: $db, kind: 'payment', method: $method);
    }

    /**
     * Write one method of the run's own in this process's copies or the run's tables (OwnRows): its row, its name in
     * every language table, the 0 row of every scope but the categories it names, and a row of each rule it names.
     *
     * @param DatabaseInterface $db     The driver engage() wrote with.
     * @param string            $kind   'payment' or 'shipment'.
     * @param array             $method The method, as the header describes a method of the run's own.
     *
     * @return int Its id.
     *
     * @since  2.3.0
     */
    private static function make(DatabaseInterface $db, string $kind, array $method): int
    {
        if (trim((string) ($method['type'] ?? '')) === '' || trim((string) ($method['name'] ?? '')) === '') {
            throw new \InvalidArgumentException('a method of the run\'s own needs a type and a name');
        }

        $scopes = array_keys(self::PIVOTS[$kind]);
        $unknown = array_keys(array_diff_key($method, array_flip(['type', 'name', 'params', 'ordering', 'state', 'show_on_product', ...$scopes, ...array_keys(self::RULES[$kind])])));

        if ($unknown !== []) {
            throw new \InvalidArgumentException('a ' . $kind . ' method of the run\'s own takes no ' . implode(', ', $unknown));
        }

        // The scopes and the rules it names, read before anything is written.
        $named = [];

        foreach ([...$scopes, ...array_keys(self::RULES[$kind])] as $key) {
            $list = $method[$key] ?? [];

            if (!\is_array($list) || array_filter($list, static fn ($id): bool => !\is_int($id) || $id <= 0) !== []) {
                throw new \InvalidArgumentException('the ' . $key . ' of a method of the run\'s own are a list of ids');
            }

            $named[$key] = array_values(array_unique($list));
        }

        $methodRow = [
            'type'            => (string) $method['type'],
            'color'           => '',
            'bg_color'        => '',
            'params'          => json_encode($method['params'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'show_on_product' => (int) ($method['show_on_product'] ?? 0),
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

        $id = OwnRows::insert($db, 'alfa_' . $kind . 's', $methodRow);

        foreach (self::$names[$kind] as $table => $columns) {
            $row = ['id_' . $kind => $id, 'name' => (string) $method['name']];

            if (\in_array('description', $columns, true)) {
                $row['description'] = '';
            }

            OwnRows::link($db, $table, $row);
        }

        // Open to everybody: the 0 row of every scope it does not name; a scope it names holds the ids it names (none,
        // when it names an empty list).
        foreach (self::PIVOTS[$kind] as $pivot => $column) {
            foreach (\array_key_exists($pivot, $method) ? $named[$pivot] : [0] as $value) {
                OwnRows::link($db, 'alfa_' . $kind . '_' . $pivot, [$kind . '_id' => $id, $column => $value]);
            }
        }

        // Its own rules: a row of each it names.
        foreach (self::RULES[$kind] as $rule => $column) {
            foreach ($named[$rule] as $value) {
                OwnRows::link($db, 'alfa_' . $kind . '_' . $rule, [$kind . '_id' => $id, $column => $value]);
            }
        }

        return $id;
    }
}
