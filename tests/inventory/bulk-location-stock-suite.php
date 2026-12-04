<?php

/**
 * THE VARIANTS TABLE'S BULK SET STOCK SETS A FIGURE AT EACH STOCK LOCATION FOR EVERY SELECTED VARIANT, THROUGH THE STOCK
 * LEDGER.
 *
 * Bulk actions > Set stock asked for one number and wrote it into a box each row no longer has (the product form's
 * variants table shows each variant's stock as a card, changed in its Edit window), so it did nothing and said
 * nothing. It now asks for one figure per enabled stock location, named (one box, labelled plainly, on a shop with
 * one), an empty box leaving that location as it is, and sets them for the selected variants that keep stock at once,
 * through the writer the variant's Edit window uses (ItemFieldsAdminHelper::bulkLocationStock(): judged by
 * locationStockRefusals(), written by saveLocationStockCells(), an adjustment through the ledger under the product's
 * stock lock, all or nothing). It says what changed, or why nothing did.
 *
 *   [BS1] ★ 2 variants x 2 locations: each variant converged to each figure, one adjustment line per changed figure
 *         (catalog_edit, the product), the stock records holding the figures and the totals their sum; reserved
 *         quantities and the variants' rows as they were. A variant that keeps no stock is passed over and named.
 *   [BS2] the same figures again: nothing moves, and the answer says no variant changed.
 *   [BS3] ★ a box left empty leaves its location as it is: only the other location moves.
 *   [BS4] no figure typed: nothing moves, and the answer says no figure was typed.
 *   [BS5] ★ refused whole, nothing written: a figure that is not a number, and a location that is not enabled.
 *   [BS6] a variant of another product among the ids is not touched.
 *   [BS8] ★ the writer, under the product's stock lock, returns a variant that keeps no stock there (one that stopped
 *         while the save waited for the lock) by its number with its sentence, writes nothing for it, and sets the
 *         others; the bulk Set stock's answer carries those sentences (notApplied, empty when every variant was set).
 *   [BS7] the controller's task and the script: item.bulkStock answers the counts and the words; the window has a box
 *         per enabled location, the rows that keep stock are marked, and nothing is passed over unsaid.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection.
 *
 * Two enabled stock locations are needed: the run sets them up in this process's copy of the locations table (harness
 * ProcessSeam), the shop's own enabled there, or one of the run's own beside the shop's one. No shop row is written,
 * and [T1] proves it.
 *
 * Fixtures: products and variants (InventoryFixtures), their stock received through the inventory kernel, all written
 * inside the fixture transaction and rolled back.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/inventory/bulk-location-stock-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Service\Inventory\LocationPolicy;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
MailOff::engage();

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($conf->get('dbtype'), [
    'host' => $conf->get('host'), 'user' => $conf->get('user'), 'password' => $conf->get('password'),
    'database' => $conf->get('db'), 'prefix' => $p,
]);

$pass = 0;
$fail = 0;

function check(string $what, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n";
}

echo "The variants table's bulk Set stock sets each location through the stock ledger\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection. */
$census = static function () use ($oracle, $p): array {
    $out = [];

    foreach ($oracle->setQuery("SHOW TABLES LIKE '" . str_replace('_', '\\_', $p) . "%'")->loadColumn() as $table) {
        if (str_contains($table, 'session')) {
            continue;
        }

        $out[$table] = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$table}`")->loadResult();
    }

    return $out;
};

$before = $census();
$run = bin2hex(random_bytes(3));

// Two enabled locations, in this process's copy of the table: the shop's own, or one of the run's own beside its one;
// a disabled one of the run's own for BS5.
ProcessSeam::engage($db, 'alfa_inventory_locations');
$location = static fn (string $title, int $state): int => ProcessSeam::insert('alfa_inventory_locations', [
    'title' => $title . ' ' . $run, 'location_type' => 'physical', 'capabilities' => 'storage,fulfillment', 'kind' => '',
    'is_default' => 0, 'state' => $state, 'ordering' => 0, 'created' => gmdate('Y-m-d H:i:s'),
]);
$shopEnabled = array_map('intval', LocationPolicy::enabledIds(db: $db));

while (\count($shopEnabled) < 2) {
    $shopEnabled[] = $location('BS ' . \count($shopEnabled), 1);
}

$off = $location('BS off', 0);
[$locA, $locB] = [$shopEnabled[0], $shopEnabled[1]];

$fx = new InventoryFixtures(db: $db, token: 'BS' . $run);
$fx->begin();

$num = static fn ($value): float => round((float) $value, 4);
$lastMove = static fn (int $item): int => (int) $db->setQuery(
    "SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_inventory_movements` WHERE item_id = {$item}",
)->loadResult();
$movesAt = static fn (int $item, int $after): array => array_map(
    static fn (object $m): array => [(int) $m->combination_id, (int) $m->location_id, $num($m->qty_change), (string) $m->movement_type, (string) $m->source_type, (int) $m->source_id],
    $db->setQuery(
        "SELECT combination_id, location_id, qty_change, movement_type, source_type, source_id FROM `{$p}alfa_inventory_movements`"
        . " WHERE item_id = {$item} AND id > {$after} ORDER BY combination_id, location_id",
    )->loadObjectList() ?: [],
);
$atLocation = static fn (int $item, int $combination, int $location): float => $num($db->setQuery(
    "SELECT COALESCE(SUM(quantity), 0) FROM `{$p}alfa_inventory_stock` WHERE item_id = {$item} AND combination_id = {$combination} AND location_id = {$location}",
)->loadResult());
$total = static fn (int $item, int $combination): float => $num($db->setQuery(
    "SELECT COALESCE(SUM(quantity), 0) FROM `{$p}alfa_inventory_stock` WHERE item_id = {$item} AND combination_id = {$combination}",
)->loadResult());
$reservedOf = static fn (int $item): array => array_map($num, $db->setQuery(
    "SELECT reserved_quantity FROM `{$p}alfa_inventory_stock` WHERE item_id = {$item} ORDER BY id",
)->loadColumn() ?: []);
$variantRows = static fn (int $item): array => $db->setQuery(
    "SELECT id, sku, state, default_on, ordering, manage_stock FROM `{$p}alfa_item_combinations` WHERE item_id = {$item} ORDER BY id",
)->loadAssocList() ?: [];
// A variant as the answers name it: the variants grid's label, made of its values' names (a variant holds no label
// column), else its number (ItemFieldsAdminHelper::combinationLabels(), which every message naming a variant reads).
$label = static fn (int $item, int $combination): string => (string) ((new ReflectionMethod(ItemFieldsAdminHelper::class, 'combinationLabels'))->invoke(null, $item)[$combination] ?? '#' . $combination);

try {
    $super = (int) $db->setQuery(
        "SELECT m.user_id FROM `{$p}user_usergroup_map` m INNER JOIN `{$p}users` u ON u.id = m.user_id AND u.block = 0 WHERE m.group_id = 8 ORDER BY m.user_id LIMIT 1",
    )->loadResult();
    check('fixture: a Super User acts', $super > 0, true);
    $app->loadIdentity(new User($super));
    check('fixture: two enabled stock locations or more', \count(LocationPolicy::enabledIds(db: $db)) >= 2, true);

    // A product with three variants: A 10 and 3, B 4 and nothing at the two locations; U keeps no stock.
    $item = $fx->item(columns: []);
    $vA = $fx->combination(itemId: $item, columns: ['default_on' => 1]);
    $vB = $fx->combination(itemId: $item, columns: []);
    $vU = $fx->combination(itemId: $item, columns: ['manage_stock' => 0]);
    $fx->receive(itemId: $item, combinationId: $vA, quantity: 10.0, locationId: $locA);
    $fx->receive(itemId: $item, combinationId: $vA, quantity: 3.0, locationId: $locB);
    $fx->receive(itemId: $item, combinationId: $vB, quantity: 4.0, locationId: $locA);

    // Another product's variant, for BS6.
    $other = $fx->item(columns: []);
    $vX = $fx->combination(itemId: $other, columns: ['default_on' => 1]);
    $fx->receive(itemId: $other, combinationId: $vX, quantity: 9.0, locationId: $locA);

    $rowsBefore = $variantRows($item);
    $reservedBefore = $reservedOf($item);

    // [BS1] 8 at the first location, 6 at the second, for A, B and U.
    $mark = $lastMove($item);
    $first = ItemFieldsAdminHelper::bulkLocationStock(itemId: $item, combinationIds: [$vA, $vB, $vU], figures: [$locA => '8', $locB => '6']);
    check('[BS1] ★ 2 variants at 2 locations; U passed over and named', $first, ['variants' => 2, 'locations' => 2, 'notApplied' => [], 'figures' => 2, 'untracked' => [$label($item, $vU)]]);
    check('[BS1] ★ one adjustment line per changed figure, by the product (catalog_edit)', $movesAt($item, $mark), [
        [$vA, $locA, -2.0, 'adjust', 'catalog_edit', $item], [$vA, $locB, 3.0, 'adjust', 'catalog_edit', $item],
        [$vB, $locA, 4.0, 'adjust', 'catalog_edit', $item], [$vB, $locB, 6.0, 'adjust', 'catalog_edit', $item],
    ]);
    check('[BS1] ★ the records hold the figures, the totals their sum', [
        $atLocation($item, $vA, $locA), $atLocation($item, $vA, $locB), $atLocation($item, $vB, $locA), $atLocation($item, $vB, $locB),
        $total($item, $vA), $total($item, $vB), $total($item, $vU),
    ], [8.0, 6.0, 8.0, 6.0, 14.0, 14.0, 0.0]);
    check('[BS1] the reserved quantities and the variants\' rows are as they were', [$variantRows($item), array_sum($reservedOf($item))], [$rowsBefore, array_sum($reservedBefore)]);

    // [BS2] the same again.
    $mark = $lastMove($item);
    $again = ItemFieldsAdminHelper::bulkLocationStock(itemId: $item, combinationIds: [$vA, $vB], figures: [$locA => '8', $locB => '6']);
    check('[BS2] the same figures again: nothing moves, no variant changed', [$again['variants'], $movesAt($item, $mark)], [0, []]);

    // [BS3] the first box empty, 1 at the second.
    $mark = $lastMove($item);
    $one = ItemFieldsAdminHelper::bulkLocationStock(itemId: $item, combinationIds: [$vA, $vB], figures: [$locA => '', $locB => '1']);
    check('[BS3] ★ an empty box leaves its location: 2 variants at 1 location', [$one['variants'], $one['locations'], $one['figures']], [2, 1, 1]);
    check('[BS3] ★ only the second location moves', [$movesAt($item, $mark), $atLocation($item, $vA, $locA), $atLocation($item, $vB, $locA)], [[
        [$vA, $locB, -5.0, 'adjust', 'catalog_edit', $item], [$vB, $locB, -5.0, 'adjust', 'catalog_edit', $item],
    ], 8.0, 8.0]);

    // [BS4] nothing typed.
    $mark = $lastMove($item);
    $none = ItemFieldsAdminHelper::bulkLocationStock(itemId: $item, combinationIds: [$vA, $vB], figures: [$locA => '', $locB => ' ']);
    check('[BS4] no figure typed: nothing moves', [$none['figures'], $none['variants'], $movesAt($item, $mark)], [0, 0, []]);

    // [BS5] refused whole.
    foreach ([['not a number', [$locA => '5', $locB => 'x']], ['a location not enabled', [$locA => '5', $off => '2']]] as [$what, $figures]) {
        $mark = $lastMove($item);
        $said = '';

        try {
            ItemFieldsAdminHelper::bulkLocationStock(itemId: $item, combinationIds: [$vA, $vB], figures: $figures);
        } catch (\RuntimeException $refusal) {
            $said = $refusal->getMessage();
        }

        check("[BS5] ★ {$what}: refused in words, nothing written", [$said, $movesAt($item, $mark), $atLocation($item, $vA, $locA)], [Text::_('COM_ALFA_INLINE_STOCK_INVALID'), [], 8.0]);
    }

    // [BS6] another product's variant among the ids.
    $mark = $lastMove($other);
    ItemFieldsAdminHelper::bulkLocationStock(itemId: $item, combinationIds: [$vA, $vX], figures: [$locA => '3']);
    check('[BS6] another product\'s variant is not touched', [$movesAt($other, $mark), $total($other, $vX), $atLocation($item, $vA, $locA)], [[], 9.0, 3.0]);

    // [BS8] the writer handed a variant that keeps no stock, as a variant that stopped keeping it while the save waited
    // for the product's stock lock reaches it.
    $app->getMessageQueue(true);
    $mark = $lastMove($item);
    $notApplied = ItemFieldsAdminHelper::saveLocationStockCells(itemId: $item, cells: [
        $vA => ['stock' => [$locA => '7'], 'stock_baseline' => [$locA => '3']],
        $vU => ['stock' => [$locA => '7'], 'stock_baseline' => [$locA => '0']],
    ]);
    check('[BS8] ★ the writer returns the variant it did not apply, by its number, with its sentence', $notApplied, [
        $vU => Text::sprintf('COM_ALFA_COMBI_STOCK_NOT_APPLIED', htmlspecialchars($label($item, $vU), ENT_QUOTES, 'UTF-8'), Text::_('COM_ALFA_COMBI_STOCK_REASON_UNTRACKED')),
    ]);
    check('[BS8] ★ and sets the other alone', [$movesAt($item, $mark), $atLocation($item, $vA, $locA), $total($item, $vU)], [[[$vA, $locA, 4.0, 'adjust', 'catalog_edit', $item]], 7.0, 0.0]);
    check('[BS8] nothing of it is left for another screen to say', $app->getMessageQueue(true), []);
} catch (\Throwable $e) {
    check('no unexpected failure', \get_class($e) . ': ' . $e->getMessage(), '');
} finally {
    $app->getMessageQueue(true);
    $app->loadIdentity(new User(0));
    $fx->rollback();
}

// [BS7] the task and the script.
$controller = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Controller/ItemController.php');
$grid = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/item/edit_combinations.php');
$script = SourceFile::read(JPATH_ROOT . '/media/com_alfa/js/admin/combinations.js');
check('[BS7] item.bulkStock: the form token, the right to edit products, the helper, the counts and the words', [
    str_contains($controller, 'public function bulkStock(): void'),
    str_contains($controller, '$result = ItemFieldsAdminHelper::bulkLocationStock(itemId: $itemId, combinationIds: $ids, figures: $figures);'),
    str_contains($controller, "Text::plural('COM_ALFA_COMBI_BULK_STOCK_DONE', \$result['variants'], Text::plural('COM_ALFA_COMBI_BULK_STOCK_AT', \$result['locations']))"),
], [true, true, true]);
check('[BS7] the window: a box per enabled location, the rows that keep stock marked, nothing passed over unsaid', [
    str_contains($grid, 'data-bulk-stock-locations='), str_contains($grid, "' data-keeps-stock'"),
    str_contains($script, "Joomla.Text._('COM_ALFA_COMBI_BULK_STOCK_NO_LOCATION')"), str_contains($script, "Joomla.Text._('COM_ALFA_COMBI_BULK_STOCK_NONE_TRACKED')"),
    str_contains($script, "Joomla.Text._('COM_ALFA_COMBI_BULK_STOCK_EMPTY')"), str_contains($script, "task=item.bulkStock&format=json"),
    str_contains($script, 'input[name$="[stock]"]'),
], [true, true, true, true, true, true, false]);

$after = $census();
$moved = [];

foreach ($before as $key => $count) {
    if (($after[$key] ?? null) !== $count && !BackgroundTables::owns(table: $key, prefix: $p)) {
        $moved[$key] = [$count, $after[$key] ?? null];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [T1] {$busy}\n";
}

check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);
check('[T1] no shop row changed: the locations lived in this process only', ProcessSeam::untouched(), []);

echo "\nbulk location stock: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
