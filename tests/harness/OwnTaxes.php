<?php

/**
 * A run's taxes are its own, in its own process.
 *
 * WHY THIS EXISTS. A record whose prices or shipping charges carry a tax depended on the shop's taxes: a tax the
 * merchant adds, changes or unpublishes moves the record although nothing in the code changed. A suite that wrote a
 * tax of its own to the shop's tables changed every visitor's prices while it ran, and left its rows behind when it
 * stopped before its teardown.
 *
 * WHAT IT DOES. It holds the tax table, its per-language name tables and the scope tables it writes in this process's
 * own copies (tests/harness/ProcessSeam.php) and writes a tax of the run's own there: its value, its behavior (0 this
 * tax alone, 1 added to the others, 2 one after another) and its state, its name in every language table, and its
 * scope: the categories it names, or every category (the 0 row, as the tax form writes it when none is chosen), and
 * every manufacturer, place, customer group and customer (the 0 row of each). It names no product, so it reaches every
 * product the other parts take in. The product's own queries read the copies, and the price, discount and tax rows the
 * pricing loaded before are forgotten (PriceDataLoader::forgetLoaded()); every other process reads the real tables,
 * which are never written. The copies go when the connection closes. On a run of its own tables (harness IsolatedRun)
 * those tables are already the process's own: nothing is held there, and the tax is written in the run's tables
 * (harness OwnRows, the one rule of the kits).
 *
 * Holding the tax tables holds what the shop derives from them too (ProcessSeam::DERIVATIONS): the price contexts and
 * the price index, whole, in the same copies.
 *
 * WHO CALLS IT. A suite, once its container exists and before its first fixture, outside a transaction:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnTaxes.php';
 *   $tax = OwnTaxes::make($db, name: 'refund-block 24', value: 24.0, behavior: 1);
 *   $scoped = OwnTaxes::make($db, name: 'refund-block 13', value: 13.0, behavior: 1, categories: [$category]);
 *   $off = OwnTaxes::make($db, name: 'refund-block off', value: 6.0, behavior: 1, state: 0);
 *   ...
 *   ProcessSeam::untouched();   // [] when no shop row was changed
 *
 * A process the suite starts sees the taxes only if it adopts the seam (ProcessSeam::adopt()); a REST request does.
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

final class OwnTaxes
{
    /** The tax table, without the prefix. */
    private const TABLE = 'alfa_taxes';

    /** The scope tables a tax of the run's own has rows in, table => column. Each holds the 0 row (every one) but the categories a tax names. */
    private const SCOPES = [
        'alfa_tax_categories' => 'category_id', 'alfa_tax_manufacturers' => 'manufacturer_id', 'alfa_tax_places' => 'place_id',
        'alfa_tax_usergroups' => 'usergroup_id', 'alfa_tax_users' => 'user_id',
    ];

    /** @var array<string, string[]>|null The per-language name tables, with their columns, once engaged. */
    private static ?array $names = null;

    /**
     * A tax of the run's own, in this process's copies.
     *
     * @param DatabaseInterface $db         The process's driver.
     * @param string            $name       Its name in every language, the run's tag in it.
     * @param float             $value      Its rate, in percent.
     * @param int               $behavior   0 this tax alone, 1 added to the others, 2 one after another.
     * @param int[]|null        $categories The categories it reaches; every category when null.
     * @param int               $state      1 published, 0 a tax the pricing does not read.
     *
     * @return int Its id, of this run's range.
     *
     * @throws \InvalidArgumentException When the name is empty, or the categories are not a list of ids (an empty list
     *                                   is refused: a tax with no category row reaches every category, so a tax that
     *                                   reaches none names a category no product is in).
     */
    public static function make(DatabaseInterface $db, string $name, float $value, int $behavior, ?array $categories = null, int $state = 1): int
    {
        if (trim($name) === '') {
            throw new \InvalidArgumentException('a tax of the run\'s own needs a name');
        }

        if ($categories !== null && ($categories === [] || array_filter($categories, static fn ($id): bool => !\is_int($id) || $id <= 0) !== [])) {
            throw new \InvalidArgumentException('the categories of a tax of the run\'s own are a list of ids, or null for every category');
        }

        self::engage($db);
        $id = OwnRows::insert($db, self::TABLE, [
            'value' => number_format($value, 3, '.', ''), 'behavior' => $behavior, 'state' => $state, 'created_by' => 0,
            'modified' => gmdate('Y-m-d H:i:s'), 'modified_by' => 0, 'ordering' => 0,
        ]);

        foreach (array_keys(self::$names) as $table) {
            OwnRows::link($db, $table, ['id_tax' => $id, 'name' => $name]);
        }

        foreach (self::SCOPES as $table => $column) {
            foreach ($table === 'alfa_tax_categories' && $categories !== null ? array_values(array_unique($categories)) : [0] as $scope) {
                OwnRows::link($db, $table, ['tax_id' => $id, $column => $scope]);
            }
        }

        // The pricing's loaded rows are read again on its next load, so a price asked after this sees the tax.
        \Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader::forgetLoaded();

        return $id;
    }

    /**
     * Hold the tax table, its name tables and its scope tables in this process's copies, once (on a run, nothing:
     * OwnRows).
     *
     * @param DatabaseInterface $db The process's driver.
     *
     * @return void
     */
    private static function engage(DatabaseInterface $db): void
    {
        if (self::$names !== null) {
            return;
        }

        // The name tables are listed before any copy exists: a listing never shows a copy.
        $names = ProcessSeam::languageTables($db, self::TABLE);
        OwnRows::hold($db, self::TABLE, ...array_keys($names), ...array_keys(self::SCOPES));
        self::$names = $names;
    }
}
