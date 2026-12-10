<?php

/**
 * A run's categories and manufacturers are its own, in its own process.
 *
 * WHY THIS EXISTS. A suite whose products live in a category, or come from a manufacturer, took the shop's first
 * published ones. On a shop with none it stopped ("The shop needs a published category for the fixtures"), and on a
 * shop with some it put its products under records the merchant may change while it ran. Each suite read them its own
 * way.
 *
 * WHAT IT DOES. It writes a category or a manufacturer of the run's own in this process's own copy of its table
 * (tests/harness/ProcessSeam.php), or on a run of its own tables (harness IsolatedRun) in the run's table, nothing
 * held there (harness OwnRows, the one rule of the kits), published unless asked otherwise, named in every
 * per-language table the shop has, with an alias made from its name where the table keeps one. A category sits at
 * the top level unless it names its parent. When the process holds no copy of the table yet, it makes one of the
 * table and its name tables first, so it is then called before the seal; after HeldCatalogue::engage() the copies
 * are there and it may be called at any time. The product's own queries read the copies; every other process reads
 * the real tables, which are never written. The copies go when the connection closes.
 *
 * WHO CALLS IT. A suite, once its container exists, outside a transaction:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnCatalogue.php';
 *   HeldCatalogue::engage($db);
 *   ProcessSeam::seal();
 *   $shelf = OwnCatalogue::category($db, name: 'price-audit shelf ' . $run);
 *   $inner = OwnCatalogue::category($db, name: 'price-audit inner ' . $run, parent: $shelf);
 *   $maker = OwnCatalogue::manufacturer($db, name: 'price-audit maker ' . $run);
 *   ...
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

final class OwnCatalogue
{
    /** Per record table, without the prefix: the column its name tables key it by. */
    private const KEYS = ['alfa_categories' => 'id_category', 'alfa_manufacturers' => 'id_manufacturer'];

    /**
     * Per record table, its name tables with their columns, once read.
     *
     * @var array<string, array<string, string[]>>
     */
    private static array $names = [];

    /**
     * A category of the run's own, in this process's copy.
     *
     * @param DatabaseInterface $db        The process's driver.
     * @param string            $name      Its name in every language, the run's tag in it.
     * @param int               $parent    The category it sits in; 0 for the top level.
     * @param bool              $published Whether the shop shows it.
     *
     * @return int Its id, of this run's range.
     *
     * @throws \InvalidArgumentException When the name is empty.
     *
     * @since  2.3.0
     */
    public static function category(DatabaseInterface $db, string $name, int $parent = 0, bool $published = true): int
    {
        return self::make(db: $db, table: 'alfa_categories', name: $name, row: ['parent_id' => $parent, 'state' => $published ? 1 : 0]);
    }

    /**
     * A manufacturer of the run's own, in this process's copy.
     *
     * @param DatabaseInterface $db        The process's driver.
     * @param string            $name      Its name in every language, the run's tag in it.
     * @param bool              $published Whether the shop shows it.
     *
     * @return int Its id, of this run's range.
     *
     * @throws \InvalidArgumentException When the name is empty.
     *
     * @since  2.3.0
     */
    public static function manufacturer(DatabaseInterface $db, string $name, bool $published = true): int
    {
        return self::make(db: $db, table: 'alfa_manufacturers', name: $name, row: ['state' => $published ? 1 : 0]);
    }

    /**
     * The record and its names in the copies, the copies made first when the process holds none.
     *
     * @param DatabaseInterface $db    The process's driver.
     * @param string            $table The record table, without the prefix.
     * @param string            $name  Its name.
     * @param array             $row   Its columns besides the time it was changed.
     *
     * @return int Its id, of this run's range.
     *
     * @throws \InvalidArgumentException When the name is empty.
     *
     * @since  2.3.0
     */
    private static function make(DatabaseInterface $db, string $table, string $name, array $row): int
    {
        if (trim($name) === '') {
            throw new \InvalidArgumentException('a record of the run\'s own needs a name');
        }

        // The name tables are listed before their copies are made, the first time; a listing shows the shop's tables.
        self::$names[$table] ??= ProcessSeam::languageTables($db, $table);

        if (!ProcessSeam::holds($table)) {
            OwnRows::hold($db, $table, ...array_keys(self::$names[$table]));
        }

        $id = OwnRows::insert($db, $table, $row + ['modified' => gmdate('Y-m-d H:i:s')]);
        $alias = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-') ?: 'own-' . $id;

        foreach (self::$names[$table] as $nameTable => $columns) {
            $names = [self::KEYS[$table] => $id, 'name' => $name];

            if (\in_array('alias', $columns, true)) {
                $names['alias'] = $alias;
            }

            OwnRows::link($db, $nameTable, $names);
        }

        return $id;
    }
}
