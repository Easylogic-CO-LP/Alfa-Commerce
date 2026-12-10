<?php

/**
 * A suite sells, reserves and moves stock only on a product of its own.
 *
 * WHY THIS EXISTS. A suite that places an order on a shop product takes that
 * product's real stock: the placement reserves and deducts it, and a teardown
 * that deletes the order leaves the deduction behind. Run after run, a shop
 * product's stock drained away under the suites. The rule: automated tests never
 * consume stock from persistent shop products; each test that affects inventory
 * makes its own product, variant, location and stock, and its cleanup leaves the
 * inventory exactly as it found it.
 *
 * A suite never needs a product of the shop's either: a product it copied
 * leaned on the shop's catalogue (a shop with no such product could not run the
 * suite, an empty one least of all) and carried what the shop product held into
 * the run (a rebuild owed, a dated price period).
 *
 * WHAT IT DOES. make() makes a product of this run's own from nothing the shop
 * holds: published, shipped, with no category, manufacturer, audience, option
 * or variant, so it is for everyone and only the rules that name no category
 * reach it; a name and an alias in every language the shop keeps, carrying the
 * run's tag, as its sku does; one public price, for every currency, group, user
 * and place, from the first unit. Nothing is owed for it: no rebuild of its
 * projections, and its search words count as written in the shop's current
 * build, so the shop's word job leaves it alone. It does not manage stock unless
 * the suite asks for stock. Asked for stock, it manages stock at a location of
 * its own, filled through the inventory kernel's own adjust(). A suite sets any
 * other column it needs through columns. Every row is recorded and printed on
 * the run's "fixture ids:" line; cleanup() removes them by the
 * recorded ids (the product's prices, links, names, index rows, its
 * whole stock ledger and its location; first its projections, last the search
 * dictionary terms its tag left that no posting names), and asFound() compares every inventory
 * table and the catalogue's stock, read row by row on a connection of its own
 * (ShopChanges), with what they held before the first product was made: a
 * change a real user made in the admin while the run ran is printed as an ENV
 * line naming the product, the user and the time; every other change counts.
 *
 * WHERE IT MAKES THEM. Never in the shop's tables: on a run of the suite's own
 * tables (harness IsolatedRun) in the run's, under the seal (ProcessSeam::seal(),
 * the catalogue held by HeldCatalogue or HeldOrders) in this process's copies,
 * which the suite asks for after the seal, and on a site laid fresh for the run
 * (harness DisposableSite) in its tables. Anywhere else make() and location()
 * refuse before they write a row (refusal()).
 *
 * WHO CALLS IT. A suite that places an order or moves stock:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
 *   $item = OwnProduct::make($db, $runTag);                              // sells, moves no stock
 *   $item = OwnProduct::make($db, $runTag, stock: 50.0);                 // manages stock of its own
 *   $location = OwnProduct::location($db, $runTag);                      // a shelf of its own for a product it made itself
 *   ...
 *   OwnProduct::cleanup($db);        // in the teardown, after the suite's own orders are gone
 *   check('...', OwnProduct::asFound(), []);
 *
 * cleanup() is also queued to run after every other shutdown function the first
 * time a product or a location is made, so a run that ends early still removes what was
 * recorded, after its own teardown has given the stock back. A suite that
 * compares its product's stock after its teardown calls cleanup() after that
 * comparison. On a run of its own tables (harness IsolatedRun, OwnShop::onRun())
 * nothing is queued: the run's drop takes the products and locations with its
 * tables, the one end there is.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/FixtureIds.php';
require_once __DIR__ . '/OwnShop.php';
require_once __DIR__ . '/ShopChanges.php';
require_once __DIR__ . '/ProcessSeam.php';
require_once __DIR__ . '/DisposableSite.php';

use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryService;
use Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionManager;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

final class OwnProduct
{
    /** The inventory tables whose state a run must leave exactly as it found it. */
    public const INVENTORY = [
        'alfa_inventory_stock', 'alfa_inventory_movements', 'alfa_inventory_reservations', 'alfa_inventory_operations',
        'alfa_inventory_effect_outbox', 'alfa_inventory_locations', 'alfa_inventory_transfers',
        'alfa_inventory_line_provenance', 'alfa_inventory_line_resolutions', 'alfa_inventory_integrity_holds',
    ];

    /** @var int[] The products this run made. */
    private static array $items = [];

    /** @var int[] The locations this run made. */
    private static array $locations = [];

    /** @var ShopChanges|null The inventory tables and the catalogue's stock, read before the first product was made. */
    private static ?ShopChanges $before = null;

    /** @var bool Whether the shutdown cleanup is queued. */
    private static bool $queued = false;

    /** @var string[] The run tags the products carry (sku and aliases): the search dictionary learns them. */
    private static array $tags = [];

    /**
     * A product of this run's own, made from nothing the shop holds (the header).
     *
     * @param DatabaseInterface $db      The suite's driver.
     * @param string            $tag     The run's tag, carried in the sku, the names and the aliases.
     * @param float|null        $stock   Null: the product manages no stock. A quantity: it manages
     *                                   stock, received at a location of its own.
     * @param array             $columns Item columns to set otherwise (unpublished, say).
     * @param string            $price   Its public price.
     *
     * @return int The product's id.
     *
     * @since  2.3.0
     */
    public static function make(DatabaseInterface $db, string $tag, ?float $stock = null, array $columns = [], string $price = '10.00'): int
    {
        if (!preg_match('/^[A-Za-z0-9]+$/', $tag) || !is_numeric($price)) {
            throw new \InvalidArgumentException('a product of the run\'s own needs a run tag and a price');
        }

        if ($stock !== null && $stock <= 0) {
            throw new \InvalidArgumentException('stock of the run\'s own is a positive quantity');
        }

        self::refuseRealRows(db: $db, what: 'a product');
        self::$before ??= self::start();
        self::queue();
        self::$tags[strtolower($tag)] = true;

        $number = \count(self::$items) + 1;
        $now = gmdate('Y-m-d H:i:s');
        $item = (object) array_merge([
            'id_category_default' => 0,
            'sku'                 => 'OWNP-' . $tag . '-' . $number,
            'stock'               => 0,
            'available_quantity'  => 0,
            'manage_stock'        => $stock === null ? 0 : 1,
            'is_virtual'          => 0,
            'state'               => 1,
            'meta_data'           => '{}',
            'layouts'             => '{}',
            'created'             => $now,
            'modified'            => $now,
            'search_build'        => WordIndex::state()['build'],
        ], $columns);
        $db->insertObject('#__alfa_items', $item, 'id');
        $itemId = (int) ($item->id ?? 0);

        if ($itemId <= 0) {
            throw new \RuntimeException('the product of the run\'s own was not written');
        }

        self::$items[] = FixtureIds::id('alfa_items', $itemId);

        foreach (self::nameTables($db) as $table) {
            $name = (object) ['id_item' => $itemId, 'name' => $tag . ' product ' . $number, 'alias' => 'ownp-' . strtolower($tag) . '-' . $number];
            $db->insertObject($table, $name);
        }

        $row = (object) [
            'value' => $price, 'item_id' => $itemId, 'combination_id' => null, 'mode' => 'price', 'currency_id' => 0,
            'usergroup_id' => 0, 'user_id' => 0, 'country_id' => 0, 'state' => 1,
        ];
        $db->insertObject('#__alfa_items_prices', $row, 'id');
        FixtureIds::id('alfa_items_prices', (int) ($row->id ?? 0));

        if ($stock !== null) {
            $locationId = self::makeLocation($db, 'OWNP-' . $tag . '-' . $number);

            // Received through the inventory kernel's own adjust(), which throws when it cannot receive it.
            (new InventoryService())->adjust(itemId: $itemId, combinationId: null, quantityDelta: $stock, locationId: $locationId, sourceType: 'test_fixture', sourceId: $itemId);
        }

        return $itemId;
    }

    /**
     * A location of this run's own, for the stock of a product the suite made itself.
     *
     * Recorded and printed like every row the helper makes; cleanup() removes it
     * with the stock held there, and asFound() compares the inventory with what it
     * held before the first product or location was made.
     *
     * @param DatabaseInterface $db  The suite's driver.
     * @param string            $tag The run's tag, carried in the location's title.
     *
     * @return int The location's id.
     *
     * @since  1.14.0
     */
    public static function location(DatabaseInterface $db, string $tag): int
    {
        if (!preg_match('/^[A-Za-z0-9]+$/', $tag)) {
            throw new \InvalidArgumentException('a location of the run\'s own needs a run tag');
        }

        self::refuseRealRows(db: $db, what: 'a location');
        self::$before ??= self::start();
        self::queue();

        return self::makeLocation($db, 'OWNP-' . $tag . '-L' . (\count(self::$locations) + 1));
    }

    /**
     * The location of the run's own a product was given, for a suite that names it.
     *
     * @return int[]
     *
     * @since  1.14.0
     */
    public static function locations(): array
    {
        return self::$locations;
    }

    /**
     * Remove every row of the products and locations this run made, by their recorded ids.
     *
     * Run after the suite's own orders are removed: what is left of the
     * products' stock ledger then belongs to them alone.
     *
     * @param DatabaseInterface $db The suite's driver.
     *
     * @return array<string, int> Per table, the rows of these products still there afterwards (all 0 when clean).
     *
     * @since  1.14.0
     */
    public static function cleanup(DatabaseInterface $db): array
    {
        $items = self::ids(self::$items);
        $locations = self::ids(self::$locations);
        $left = [];

        if ($items !== []) {
            $in = implode(',', $items);
            $operations = array_values(array_unique(array_merge(
                $db->setQuery('SELECT DISTINCT operation_id FROM ' . $db->quoteName('#__alfa_inventory_movements') . " WHERE item_id IN ({$in}) AND operation_id <> ''")->loadColumn() ?: [],
                $db->setQuery('SELECT DISTINCT operation_id FROM ' . $db->quoteName('#__alfa_inventory_reservations') . " WHERE item_id IN ({$in}) AND operation_id <> ''")->loadColumn() ?: [],
            )));

            foreach (['alfa_inventory_movements', 'alfa_inventory_reservations', 'alfa_inventory_stock', 'alfa_items_price_index',
                'alfa_items_prices', 'alfa_items_categories', 'alfa_items_manufacturers', 'alfa_items_usergroups', 'alfa_items_users',
                'alfa_item_combinations', 'alfa_item_combination_field_params', 'alfa_item_option_values', 'alfa_item_field_value_index',
                'alfa_item_info_values', 'alfa_item_field_overrides'] as $table) {
                $db->setQuery('DELETE FROM ' . $db->quoteName('#__' . $table) . " WHERE item_id IN ({$in})")->execute();
                $left[$table] = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__' . $table) . " WHERE item_id IN ({$in})")->loadResult();
            }

            if ($operations !== []) {
                $quoted = implode(',', array_map(static fn ($id): string => $db->quote((string) $id), $operations));
                $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_inventory_operations') . " WHERE operation_id IN ({$quoted})")->execute();
                $left['alfa_inventory_operations'] = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_inventory_operations') . " WHERE operation_id IN ({$quoted})")->loadResult();
            }

            foreach (self::nameTables($db) as $table) {
                $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_item IN ({$in})")->execute();
            }

            $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_items') . " WHERE id IN ({$in})")->execute();
            $left['alfa_items'] = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_items') . " WHERE id IN ({$in})")->loadResult();

            // 2026-10-08 (SCOPE-DELETE fix pass, review F4): a product a suite had projected (a save, a
            // re-index) keeps its search postings and documents unless the projections let it go.
            // 2026-12-03 (build 53, items-units-rest IU10): after the product rows are gone, as the item
            // model's delete asks it. The word index removes only the words of a product no longer in the
            // shop (a product still there, unpublished, trashed or archived, keeps them), so asked while
            // the rows were there it kept every word the run's products had.
            try {
                (new ProjectionManager())->deleteForItems($items);
            } catch (\Throwable $e) {
                $left['projections'] = 1;
                echo '  note OwnProduct: the projections of the run\'s products were not removed: ', $e->getMessage(), "\n";
            }
        }

        if ($locations !== []) {
            $in = implode(',', $locations);
            $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_inventory_stock') . " WHERE location_id IN ({$in})")->execute();
            $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_inventory_locations') . " WHERE id IN ({$in})")->execute();
            $left['alfa_inventory_locations'] = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_inventory_locations') . " WHERE id IN ({$in})")->loadResult();
        }

        // The search dictionary keeps every term it ever learned: the run's sku and aliases
        // ("ownp-<tag>-<n>", "<alias>-ownp-<tag>-<n>", "<tag>"). Only terms no posting names go.
        $terms = $db->replacePrefix('#__plg_alfa_search_enterprise_terms');
        $postings = $db->replacePrefix('#__plg_alfa_search_enterprise_postings');

        if (self::$tags !== []
            && $db->setQuery('SHOW TABLES LIKE ' . $db->quote($terms))->loadResult() !== null
            && $db->setQuery('SHOW TABLES LIKE ' . $db->quote($postings))->loadResult() !== null) {
            $match = static fn (string $tag): string => '(t.term LIKE ' . $db->quote('%ownp-' . $tag . '-%') . ' OR t.term = ' . $db->quote($tag) . ')';
            $named = implode(' OR ', array_map($match, array_keys(self::$tags)));
            $orphans = 'FROM ' . $db->quoteName($terms) . ' t WHERE (' . $named . ')'
                . ' AND NOT EXISTS (SELECT 1 FROM ' . $db->quoteName($postings) . ' p WHERE p.term_id = t.id)';
            $ids = array_map('intval', $db->setQuery('SELECT t.id ' . $orphans)->loadColumn() ?: []);

            if ($ids !== []) {
                $db->setQuery('DELETE FROM ' . $db->quoteName($terms) . ' WHERE id IN (' . implode(',', $ids) . ')')->execute();
            }

            $left['plg_alfa_search_enterprise_terms'] = (int) $db->setQuery('SELECT COUNT(*) ' . $orphans)->loadResult();
        }

        self::$items = [];
        self::$locations = [];

        return array_filter($left);
    }

    /**
     * Why this process may not make a product or a location here, or null when it may (the header, WHERE IT MAKES
     * THEM): on a run of its own tables, under the seal, or on a site laid fresh for the run it may; anywhere else a
     * row it made would be a real row of the shop's.
     *
     * @param DatabaseInterface $db The suite's driver.
     *
     * @return string|null
     *
     * @since  2.3.0
     */
    public static function refusal(DatabaseInterface $db): ?string
    {
        if (OwnShop::onRun() || ProcessSeam::sealed()) {
            return null;
        }

        $fresh = DisposableSite::refusal(root: JPATH_ROOT, database: (string) Factory::getContainer()->get('config')->get('db'), prefix: $db->getPrefix());

        return $fresh === null ? null : 'OwnProduct makes nothing in the shop\'s tables: start a run of the suite\'s own (IsolatedRun) or seal the process first (ProcessSeam::seal()), so what it makes is in the run\'s tables or in this process\'s copies';
    }

    /**
     * Refuse, before any row is written, to make a product or a location where it would be a real row of the shop's
     * (refusal()).
     *
     * @param DatabaseInterface $db   The suite's driver.
     * @param string            $what What was asked for, as the refusal names it.
     *
     * @throws \LogicException When this process may not make it here.
     */
    private static function refuseRealRows(DatabaseInterface $db, string $what): void
    {
        $refusal = self::refusal(db: $db);

        if ($refusal !== null) {
            throw new \LogicException($what . ' of the run\'s own was refused: ' . $refusal);
        }
    }

    /**
     * What differs in the inventory tables and the catalogue's stock from what they held before this run's first product.
     *
     * Read row by row on a connection of the helper's own (ShopChanges): a change another person made in the admin
     * while the run ran (a product's stock edited by a real user the run never acted as, inside the run's window, on
     * no record of the run) is printed as an ENV line naming the product, the user and the time, and is not counted;
     * every other change is, the run's own leak first among them.
     *
     * @return string[] One line per product or row that differs by the run; empty when the inventory is as found.
     *
     * @since  1.14.0
     */
    public static function asFound(): array
    {
        return self::$before?->failures() ?? [];
    }

    /**
     * The products or locations this run made, by FixtureIds' table name ('alfa_items', 'alfa_inventory_locations').
     *
     * @return int[]
     *
     * @since  2.3.0
     */
    public static function made(string $table): array
    {
        return match ($table) {
            'alfa_items' => self::$items,
            'alfa_inventory_locations' => self::$locations,
            default => [],
        };
    }

    /**
     * Read every inventory table and the catalogue's stock columns, before the first product or location is made.
     *
     * @since  2.3.0
     */
    private static function start(): ShopChanges
    {
        return ShopChanges::start(array_merge(self::INVENTORY, [
            'alfa_items' => ['stock', 'available_quantity'],
            'alfa_item_combinations' => ['stock', 'available_quantity'],
        ]));
    }

    /**
     * One location of the run's own, enabled for storage and fulfilment, never the default.
     *
     * @since  1.14.0
     */
    private static function makeLocation(DatabaseInterface $db, string $title): int
    {
        $location = (object) [
            'title' => $title, 'location_type' => 'physical', 'capabilities' => 'storage,fulfillment',
            'kind' => 'warehouse', 'is_default' => 0, 'state' => 1, 'ordering' => 999,
            'created' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'modified_by' => 0,
        ];
        $db->insertObject('#__alfa_inventory_locations', $location, 'id');
        $locationId = (int) ($location->id ?? 0);

        if ($locationId <= 0) {
            throw new \RuntimeException('the location of the run\'s own was not written');
        }

        self::$locations[] = FixtureIds::id('alfa_inventory_locations', $locationId);

        return $locationId;
    }

    /**
     * The per-language name tables of products.
     *
     * @since  1.14.0
     */
    private static function nameTables(DatabaseInterface $db): array
    {
        $tables = [];

        foreach ($db->setQuery('SHOW TABLES LIKE ' . $db->quote(str_replace('_', '\\_', $db->getPrefix() . 'alfa_items_') . '%'))->loadColumn() ?: [] as $table) {
            if (preg_match('/_items_[a-z]{2,3}_[a-z]{2,3}$/', (string) $table)) {
                $tables[] = (string) $table;
            }
        }

        return $tables;
    }

    /**
     * Positive integer ids only.
     *
     * @since  1.14.0
     */
    private static function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    }

    /**
     * Whether this process queued cleanup() for its end: once it made a product or a location, and never on a run
     * (OwnShop::onRun()).
     *
     * @return bool True when it is queued.
     *
     * @since  2.3.0
     */
    public static function queuesOwnEnd(): bool
    {
        return self::$queued;
    }

    /**
     * Queue the cleanup on shutdown, once, and never on a run of its own tables: the run's drop takes what it made.
     *
     * @since  1.14.0
     */
    private static function queue(): void
    {
        if (self::$queued || OwnShop::onRun()) {
            return;
        }

        self::$queued = true;
        $pid = getmypid();

        // Queued from inside a shutdown function, so it runs after every shutdown
        // function the suite registers (its teardown gives the stock back first),
        // and only in the process that made the products: a child forked after
        // this point ends with the same shutdown functions.
        register_shutdown_function(static function () use ($pid): void {
            register_shutdown_function(static function () use ($pid): void {
                if (getmypid() === $pid && (self::$items !== [] || self::$locations !== [])) {
                    self::cleanup(Factory::getContainer()->get('DatabaseDriver'));
                }
            });
        });
    }
}
