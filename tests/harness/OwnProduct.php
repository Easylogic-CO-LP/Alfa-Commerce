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
 * WHAT IT DOES. copyOf() makes a product of this run's own that the catalogue
 * treats exactly as a given shop product: the same columns, the same names in
 * every language, the same public price, the same categories, manufacturers and
 * audience, so taxes, discounts and methods scoped to them reach it the same
 * way, and the same field options with their settings (a subscription option's
 * plan, say), and on request its published variants. It is never the shop
 * product: its sku and aliases carry the run's tag, and it does not manage stock
 * unless the suite asks for stock. Asked for stock, it manages stock at a
 * location of its own, filled through the inventory kernel's own adjust(), for
 * the product or for each of its variants. Every row is recorded and printed on
 * the run's "fixture ids:" line; cleanup() removes them by the
 * recorded ids (the product's prices, links, names, variants, index rows, its
 * whole stock ledger and its location; first its projections, last the search
 * dictionary terms its tag left that no posting names), and asFound() compares every inventory
 * table, read on a connection of its own, with what it held before the first
 * product was made.
 *
 * WHO CALLS IT. A suite that places an order or moves stock:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
 *   $item = OwnProduct::copyOf($db, $shopItem, $runTag);                 // sells, moves no stock
 *   $item = OwnProduct::copyOf($db, $shopItem, $runTag, stock: 50.0);    // manages stock of its own
 *   $location = OwnProduct::location($db, $runTag);                      // a shelf of its own for a product it made itself
 *   ...
 *   OwnProduct::cleanup($db);        // in the teardown, after the suite's own orders are gone
 *   check('...', OwnProduct::asFound(), []);
 *
 * cleanup() is also queued to run after every other shutdown function the first
 * time a product or a location is made, so a run that ends early still removes what was
 * recorded, after its own teardown has given the stock back. A suite that
 * compares its product's stock after its teardown calls cleanup() after that
 * comparison.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/FixtureIds.php';

use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryService;
use Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionManager;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseFactory;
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

    /** @var int[] The variants this run made. */
    private static array $combinations = [];

    /** @var int[] The locations this run made. */
    private static array $locations = [];

    /** @var array<string, string>|null Every inventory table's checksum before the first product was made. */
    private static ?array $before = null;

    /** @var bool Whether the shutdown cleanup is queued. */
    private static bool $queued = false;

    /** @var string[] The run tags the products carry (sku and aliases): the search dictionary learns them. */
    private static array $tags = [];

    /**
     * A product of this run's own, copied from a shop product's catalogue presence.
     *
     * @param DatabaseInterface $db         The suite's driver.
     * @param int               $shopItemId The shop product to copy (read only).
     * @param string            $tag        The run's tag, carried in the sku and the aliases.
     * @param float|null        $stock      Null: the product manages no stock. A quantity: it manages
     *                                      stock, received at a location of its own.
     * @param array             $columns    Item columns to set otherwise than the shop product.
     * @param bool              $variants   Also copy its published variants (their values and public
     *                                      prices), each managing stock exactly as the product does.
     *
     * @return int The product's id.
     *
     * @since  1.14.0
     */
    public static function copyOf(DatabaseInterface $db, int $shopItemId, string $tag, ?float $stock = null, array $columns = [], bool $variants = false): int
    {
        if ($shopItemId <= 0 || !preg_match('/^[A-Za-z0-9]+$/', $tag)) {
            throw new \InvalidArgumentException('a product of the run\'s own needs a shop product to copy and a run tag');
        }

        self::$before ??= self::checksums();
        self::queue();
        self::$tags[strtolower($tag)] = true;

        $source = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__alfa_items') . ' WHERE id = ' . $shopItemId)->loadAssoc();

        if (!$source) {
            throw new \RuntimeException('the shop product #' . $shopItemId . ' to copy does not exist');
        }

        $number = \count(self::$items) + 1;
        $row = array_merge($source, [
            'sku'                => 'OWNP-' . $tag . '-' . $number,
            'stock'              => 0,
            'available_quantity' => 0,
            'manage_stock'       => $stock === null ? 0 : 1,
            'state'              => 1,
            'checked_out'        => null,
            'checked_out_time'   => null,
            'modified'           => gmdate('Y-m-d H:i:s'),
        ], $columns);
        unset($row['id']);
        $item = (object) $row;
        $db->insertObject('#__alfa_items', $item, 'id');
        $itemId = (int) ($item->id ?? 0);

        if ($itemId <= 0) {
            throw new \RuntimeException('the product of the run\'s own was not written');
        }

        self::$items[] = FixtureIds::id('alfa_items', $itemId);

        // Its names, in every language the shop keeps; an alias of its own in each.
        foreach (self::nameTables($db) as $table) {
            foreach ($db->setQuery('SELECT * FROM ' . $db->quoteName($table) . ' WHERE id_item = ' . $shopItemId)->loadAssocList() ?: [] as $name) {
                $name['id_item'] = $itemId;
                $name['alias'] = trim((string) ($name['alias'] ?? 'product'), '-') . '-ownp-' . strtolower($tag) . '-' . $number;
                $copy = (object) $name;
                $db->insertObject($table, $copy);
            }
        }

        // Its public price, and the catalogue scopes taxes, discounts and methods are written against.
        foreach ($db->setQuery(
            'SELECT * FROM ' . $db->quoteName('#__alfa_items_prices') . ' WHERE item_id = ' . $shopItemId
            . ' AND combination_id IS NULL AND usergroup_id = 0 AND user_id = 0',
        )->loadAssocList() ?: [] as $price) {
            unset($price['id']);
            $price['item_id'] = $itemId;
            $copy = (object) $price;
            $db->insertObject('#__alfa_items_prices', $copy, 'id');
            FixtureIds::id('alfa_items_prices', (int) ($copy->id ?? 0));
        }

        foreach (['alfa_items_categories', 'alfa_items_manufacturers', 'alfa_items_usergroups', 'alfa_items_users'] as $table) {
            foreach ($db->setQuery('SELECT * FROM ' . $db->quoteName('#__' . $table) . ' WHERE item_id = ' . $shopItemId)->loadAssocList() ?: [] as $link) {
                $link['item_id'] = $itemId;
                $copy = (object) $link;
                $db->insertObject('#__' . $table, $copy);
            }
        }

        // Its field configuration: the options it offers (with their own settings, such as a
        // subscription option's plan), the values it is indexed under and its overrides.
        $options = [];

        foreach ($db->setQuery('SELECT * FROM ' . $db->quoteName('#__alfa_item_option_values') . ' WHERE item_id = ' . $shopItemId)->loadAssocList() ?: [] as $option) {
            $was = (int) $option['id'];
            unset($option['id']);
            $option['item_id'] = $itemId;
            $copy = (object) $option;
            $db->insertObject('#__alfa_item_option_values', $copy, 'id');
            $options[$was] = FixtureIds::id('alfa_item_option_values', (int) ($copy->id ?? 0));
        }

        foreach ($db->setQuery('SELECT * FROM ' . $db->quoteName('#__alfa_item_combination_field_params') . ' WHERE item_id = ' . $shopItemId . " AND scope = 'option'")->loadAssocList() ?: [] as $param) {
            if (($options[(int) $param['scope_id']] ?? 0) <= 0) {
                continue;
            }

            $param['scope_id'] = $options[(int) $param['scope_id']];
            $param['item_id'] = $itemId;
            $copy = (object) $param;
            $db->insertObject('#__alfa_item_combination_field_params', $copy);
        }

        foreach (['alfa_item_field_value_index', 'alfa_item_info_values', 'alfa_item_field_overrides'] as $table) {
            foreach ($db->setQuery('SELECT * FROM ' . $db->quoteName('#__' . $table) . ' WHERE item_id = ' . $shopItemId)->loadAssocList() ?: [] as $link) {
                $link['item_id'] = $itemId;
                $copy = (object) $link;
                $db->insertObject('#__' . $table, $copy);
            }
        }

        // Its variants, when the suite sells one: the same signature (the values that name it), a sku of
        // the run's own, and the public prices written against it.
        $combinations = [];

        if ($variants) {
            foreach ($db->setQuery('SELECT * FROM ' . $db->quoteName('#__alfa_item_combinations') . ' WHERE item_id = ' . $shopItemId . ' AND state = 1 ORDER BY id')->loadAssocList() ?: [] as $combination) {
                $was = (int) $combination['id'];
                unset($combination['id']);
                $combination = array_merge($combination, [
                    'item_id' => $itemId, 'sku' => 'OWNP-' . $tag . '-' . $number . '-' . $was, 'stock' => 0, 'available_quantity' => 0,
                    'manage_stock' => $stock === null ? 0 : $combination['manage_stock'],
                ]);
                $copy = (object) $combination;
                $db->insertObject('#__alfa_item_combinations', $copy, 'id');
                $combinations[$was] = FixtureIds::id('alfa_item_combinations', (int) ($copy->id ?? 0));

                if ($combinations[$was] <= 0) {
                    throw new \RuntimeException('a variant of the run\'s own was not written');
                }

                foreach ($db->setQuery('SELECT value_id FROM ' . $db->quoteName('#__alfa_item_combination_values') . ' WHERE combination_id = ' . $was)->loadColumn() ?: [] as $valueId) {
                    $value = (object) ['combination_id' => $combinations[$was], 'value_id' => (int) $valueId];
                    $db->insertObject('#__alfa_item_combination_values', $value);
                }

                foreach ($db->setQuery(
                    'SELECT * FROM ' . $db->quoteName('#__alfa_items_prices') . ' WHERE item_id = ' . $shopItemId
                    . ' AND combination_id = ' . $was . ' AND usergroup_id = 0 AND user_id = 0',
                )->loadAssocList() ?: [] as $price) {
                    unset($price['id']);
                    $price['item_id'] = $itemId;
                    $price['combination_id'] = $combinations[$was];
                    $copy = (object) $price;
                    $db->insertObject('#__alfa_items_prices', $copy, 'id');
                    FixtureIds::id('alfa_items_prices', (int) ($copy->id ?? 0));
                }
            }

            self::$combinations = array_merge(self::$combinations, array_values($combinations));
        }

        if ($stock !== null) {
            if ($stock <= 0) {
                throw new \InvalidArgumentException('stock of the run\'s own is a positive quantity');
            }

            $locationId = self::makeLocation($db, 'OWNP-' . $tag . '-' . $number);

            foreach ($combinations === [] ? [null] : array_values($combinations) as $combinationId) {
                if ((new InventoryService())->adjust(itemId: $itemId, combinationId: $combinationId, quantityDelta: $stock, locationId: $locationId, sourceType: 'test_fixture', sourceId: $itemId) === null) {
                    throw new \RuntimeException('the stock of the run\'s own was not received');
                }
            }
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

        self::$before ??= self::checksums();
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

        $combinations = self::ids(self::$combinations);

        if ($combinations !== []) {
            $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_item_combination_values') . ' WHERE combination_id IN (' . implode(',', $combinations) . ')')->execute();
        }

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
        self::$combinations = [];
        self::$locations = [];

        return array_filter($left);
    }

    /**
     * What differs in the inventory tables from what they held before this run's first product.
     *
     * Read on a connection of the helper's own, by the server's checksum of each
     * whole table; meaningful on a quiet site, where no other process moves stock.
     *
     * @return string[] One line per table that differs; empty when the inventory is exactly as found.
     *
     * @since  1.14.0
     */
    public static function asFound(): array
    {
        if (self::$before === null) {
            return [];
        }

        $differences = [];

        foreach (self::checksums() as $table => $checksum) {
            if ((self::$before[$table] ?? null) !== $checksum) {
                $differences[] = $table . ': checksum ' . (self::$before[$table] ?? 'none') . ' before, ' . $checksum . ' now';
            }
        }

        return $differences;
    }

    /**
     * The server's checksum of every inventory table and of the catalogue's stock columns, on the helper's connection.
     *
     * @since  1.14.0
     */
    private static function checksums(): array
    {
        // A connection opened for this reading and closed after it: a long-lived one would be
        // shared with any process the suite forks, and closed under the run when that one ends.
        $config = Factory::getContainer()->get('config');
        $db = (new DatabaseFactory())->getDriver((string) $config->get('dbtype', 'mysqli'), [
            'host'     => (string) $config->get('host'),
            'user'     => (string) $config->get('user'),
            'password' => (string) $config->get('password'),
            'database' => (string) $config->get('db'),
            'prefix'   => (string) $config->get('dbprefix'),
        ]);
        $out = [];

        foreach (self::INVENTORY as $table) {
            $name = $db->replacePrefix('#__' . $table);

            if ($db->setQuery('SHOW TABLES LIKE ' . $db->quote($name))->loadResult() === null) {
                continue;
            }

            $out[$table] = (string) ($db->setQuery('CHECKSUM TABLE ' . $db->quoteName($name))->loadRow()[1] ?? '');
        }

        // The stock projections the kernel keeps on the catalogue rows.
        $out['alfa_items.stock'] = (string) $db->setQuery(
            'SELECT CONCAT(COUNT(*), ":", COALESCE(SUM(CRC32(CONCAT_WS(",", id, stock, available_quantity))), 0)) FROM ' . $db->quoteName('#__alfa_items'),
        )->loadResult();
        $out['alfa_item_combinations.stock'] = (string) $db->setQuery(
            'SELECT CONCAT(COUNT(*), ":", COALESCE(SUM(CRC32(CONCAT_WS(",", id, stock, available_quantity))), 0)) FROM ' . $db->quoteName('#__alfa_item_combinations'),
        )->loadResult();
        $db->disconnect();

        return $out;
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
     * Queue the cleanup on shutdown, once.
     *
     * @since  1.14.0
     */
    private static function queue(): void
    {
        if (self::$queued) {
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
