<?php

/**
 * A SAVE REBUILDS THE PRODUCTS' CATALOGUE DATA ONLY WHEN IT CHANGED WHAT THEY HOLD OF THE RECORD.
 *
 * Saving only a manufacturer's description (Aeon) queued its products' catalogue rebuild, and saving only a discount
 * rule's badge places (aaa) queued the price rebuild of its 2516 products: the saves rebuilt whatever changed. The same
 * change on a category gave no message only because its own products were few enough to rebuild in the request. The
 * saves now read what the catalogue data hold of the record before and after (CatalogueFacts) and rebuild only when it
 * changed.
 *
 *   [F1] what counts, for a category and a manufacturer: its state, and its name and alias in each language; its
 *        description, meta texts and the rest do not.
 *   [F2] what counts, for a discount rule: its row but the badge (places, colours, class, corner), the filter switch,
 *        the legacy text and the housekeeping, and its eight scopes; its names do not.
 *   [F3] ★ on the shop's own records, in this process's own copies of their tables: a description or a badge changed
 *        leaves the facts equal (no rebuild); a name, an alias, a state, a value or a scope row changed makes them
 *        differ (a rebuild).
 *   [F4] the manufacturer, category and discount rule saves rebuild only when the facts differ (or the category owes
 *        its products their new days); a new record is rebuilt as before. The lists' quick renames of a manufacturer
 *        or a category rebuild only when the name changed.
 *   [T1] every record touched is as it was, read on a second connection; every table holds exactly the rows it held,
 *        but those the shop writes on its own meanwhile (harness BackgroundTables), and no table of the run is left;
 *        no row of the shop's changed (ProcessSeam::untouched()).
 *
 * Writes nothing of the shop's. The manufacturer and category tables with their name tables, and the discount rule
 * tables with the price contexts and the index the shop derives from them (harness HeldRules), are this process's own
 * copies (harness ProcessSeam) from F3 on: F3 changes the shop's records there alone, and the copies go when the
 * connection closes.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/catalogue-facts-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldRules.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogueFacts;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->createExtensionNamespaceMap();
$app->loadIdentity(new User(0));

$db = $container->get('DatabaseDriver');
$config = $app->getConfig();
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;
$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

/** A section that stops is one failure; the next section still runs. */
$stopped = static function (string $name, Throwable $e) use (&$fail): void {
    $fail++;
    echo "  FAIL  [{$name}] stopped: " . $e::class . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
};

echo "A save rebuilds the products' catalogue data only when it changed what they hold\n", str_repeat('=', 70), "\n";

// ── F1, F2 ──────────────────────────────────────────────────────────────────
echo "F1, F2 what counts\n";
$check('[F1] a category or manufacturer: its state', CatalogueFacts::LINKED_COLUMNS, ['state']);
$check('[F1] and its name and alias in each language', CatalogueFacts::LINKED_LANGUAGE_COLUMNS, ['name', 'alias']);
$check('[F2] a rule: every column but the badge, the filter switch, the legacy text and the housekeeping', CatalogueFacts::NOT_PRICED, ['desc', 'checked_out', 'checked_out_time', 'created_by', 'modified', 'modified_by', 'filterable', 'tag_list_slot', 'tag_item_slot', 'tag_bg', 'tag_color', 'tag_class', 'tag_corner']);
$check('[F2] and its eight scopes', array_keys(CatalogueFacts::DISCOUNT_SCOPES), ['#__alfa_discount_categories', '#__alfa_discount_manufacturers', '#__alfa_discount_places', '#__alfa_discount_usergroups', '#__alfa_discount_users', '#__alfa_discount_items', '#__alfa_discount_excluded_items', '#__alfa_discount_excluded_categories']);

// The price engine reads every one of the priced columns (PriceDataLoader), and none of the badge's into the index.
$columns = array_keys($db->getTableColumns('#__alfa_discounts'));
$priced = array_values(array_diff($columns, CatalogueFacts::NOT_PRICED));
$check('[F2] the columns that count are the rule\'s price, order, state, dates and new-products rule', $priced, ['id', 'value', 'is_amount', 'behavior', 'state', 'publish_up', 'publish_down', 'ordering', 'apply_before_tax', 'new_products', 'new_days']);

$first = static fn (string $sql): int => (int) $db->setQuery($sql)->loadResult();
$tag = MultilingualHelper::getDefaultLanguageTag();
$p = $db->getPrefix();
$manufacturer = $first("SELECT m.id FROM {$p}alfa_manufacturers m JOIN {$p}alfa_manufacturers_{$tag} l ON l.id_manufacturer = m.id ORDER BY m.id LIMIT 1");
$category = $first("SELECT c.id FROM {$p}alfa_categories c JOIN {$p}alfa_categories_{$tag} l ON l.id_category = c.id ORDER BY c.id LIMIT 1");
$discount = $first("SELECT id FROM {$p}alfa_discounts ORDER BY id LIMIT 1");

$snapshot = static fn ($connection): array => [
    'manufacturer' => $connection->setQuery("SELECT * FROM {$p}alfa_manufacturers_{$tag} WHERE id_manufacturer = {$manufacturer}")->loadAssoc(),
    'category' => $connection->setQuery("SELECT * FROM {$p}alfa_categories_{$tag} WHERE id_category = {$category}")->loadAssoc(),
    'discount' => $connection->setQuery("SELECT * FROM {$p}alfa_discounts WHERE id = {$discount}")->loadAssoc(),
    'scope' => $connection->setQuery("SELECT category_id FROM {$p}alfa_discount_categories WHERE discount_id = {$discount} ORDER BY category_id")->loadColumn(),
];
$before = $snapshot($oracle);
// Every table's row count but those the shop writes on its own meanwhile (BackgroundTables), before the first write.
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$counts = $census();

// ── F3 ──────────────────────────────────────────────────────────────────────
echo "F3 the shop's own records\n";

try {
    // The records' tables, this process's copies: every change below reaches them alone. The name tables are listed
    // before any copy exists: a listing never shows a copy.
    $named = [...array_keys(ProcessSeam::languageTables($db, 'alfa_manufacturers')), ...array_keys(ProcessSeam::languageTables($db, 'alfa_categories'))];
    ProcessSeam::engage($db, 'alfa_manufacturers', 'alfa_categories', ...$named);
    HeldRules::engage($db, 'discount');

    $run = static function (string $sql) use ($db): void {
        $db->setQuery($sql)->execute();
    };

    foreach (['manufacturer' => [$manufacturer, '#__alfa_manufacturers', 'id_manufacturer'], 'category' => [$category, '#__alfa_categories', 'id_category']] as $kind => [$id, $table, $key]) {
        if ($id <= 0) {
            echo "  skip  {$kind}: the shop has none with a {$tag} row\n";

            continue;
        }

        $lang = $p . substr($table, 3) . '_' . $tag;
        $facts = static fn (): array => CatalogueFacts::linked(db: $db, table: $table, languageKey: $key, id: $id);
        $was = $facts();
        $run("UPDATE {$lang} SET `desc` = CONCAT(COALESCE(`desc`, ''), ' f3') WHERE {$key} = {$id}");
        $check("[F3] ★ a {$kind}'s description changed: the same facts, nothing rebuilt", $facts() === $was, true);
        $run("UPDATE {$lang} SET `name` = CONCAT(`name`, ' f3') WHERE {$key} = {$id}");
        $check("[F3] its name changed: other facts, its products rebuilt", $facts() === $was, false);
        $renamed = $facts();
        $run("UPDATE {$lang} SET `alias` = CONCAT(`alias`, '-f3') WHERE {$key} = {$id}");
        $check("[F3] its alias changed: other facts", $facts() === $renamed, false);
        $aliased = $facts();
        $run("UPDATE {$p}" . substr($table, 3) . " SET `state` = IF(`state` = 1, 0, 1) WHERE id = {$id}");
        $check("[F3] its state changed: other facts", $facts() === $aliased, false);
    }

    if ($discount <= 0) {
        echo "  skip  the rule: the shop has none\n";
    } else {
        $facts = static fn (): array => CatalogueFacts::discount(db: $db, id: $discount);
        $was = $facts();
        $run("UPDATE {$p}alfa_discounts SET tag_list_slot = CONCAT(tag_list_slot, 'x'), tag_item_slot = CONCAT(tag_item_slot, 'x'), tag_corner = IF(tag_corner = 'top-left', 'top-right', 'top-left'), tag_bg = '#123456', tag_color = '#654321', tag_class = 'f3', filterable = 1 - filterable, modified = NOW() WHERE id = {$discount}");
        $run("UPDATE {$p}alfa_discounts_{$tag} SET name = CONCAT(name, ' f3') WHERE id_discount = {$discount}");
        $check('[F3] ★ a rule\'s badge places, colours, class, corner, filter switch and name changed: the same facts, no price rebuilt', $facts() === $was, true);
        $run("UPDATE {$p}alfa_discounts SET value = value + 1 WHERE id = {$discount}");
        $check('[F3] its value changed: other facts, its prices rebuilt', $facts() === $was, false);
        $valued = $facts();
        $run("INSERT INTO {$p}alfa_discount_categories (discount_id, category_id) VALUES ({$discount}, 2147483646)");
        $check('[F3] a category added to its scope: other facts', $facts() === $valued, false);
    }
} catch (Throwable $e) {
    $stopped('F3', $e);
}

// ── F4 ──────────────────────────────────────────────────────────────────────
echo "F4 the saves\n";
$source = static fn (string $file): string => (string) preg_replace('/\s+/', ' ', (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Model/' . $file));
$manufacturerSave = $source('ManufacturerModel.php');
$categorySave = $source('CategoryModel.php');
$discountSave = $source('DiscountModel.php');
$check('[F4] the manufacturer save reads the facts before it writes', str_contains($manufacturerSave, "\$factsBefore = \$isNew ? null : CatalogueFacts::linked(db: \$this->getDatabase(), table: '#__alfa_manufacturers', languageKey: 'id_manufacturer', id: (int) \$pk); if (!parent::save(\$data))"), true);
$check('[F4] and rebuilds only when they differ', str_contains($manufacturerSave, "if (\$factsBefore === null || \$factsBefore !== CatalogueFacts::linked(db: \$this->getDatabase(), table: '#__alfa_manufacturers', languageKey: 'id_manufacturer', id: (int) \$currentId)) { \$this->resyncLinkedItems(\$currentId); }"), true);
$check('[F4] the category save reads the facts before it writes', str_contains($categorySave, "\$factsBefore = \$isNew ? null : CatalogueFacts::linked(db: \$this->getDatabase(), table: '#__alfa_categories', languageKey: 'id_category', id: \$pk); if (!parent::save(\$data))"), true);
$check('[F4] and rebuilds only when they differ or it owes the new days', str_contains($categorySave, "\$assignedNow = \$factsBefore === null || \$newDaysOwed || \$factsBefore !== CatalogueFacts::linked(db: \$this->getDatabase(), table: '#__alfa_categories', languageKey: 'id_category', id: \$currentId) ? \$this->resyncAssignedItems(\$currentId) : true;"), true);
$check('[F4] the rule save reads the facts before it writes', str_contains($discountSave, "\$factsBefore = (int) (\$data['id'] ?? 0) > 0 ? CatalogueFacts::discount(db: \$this->getDatabase(), id: (int) \$data['id']) : null;"), true);
$check('[F4] and works no price out again when they are equal', str_contains($discountSave, "if (\$factsBefore !== null && \$factsBefore === CatalogueFacts::discount(db: \$this->getDatabase(), id: (int) \$currentId)) { \$this->sayScopeClash(data: \$data); return true; } // Step 3"), true);

$controller = static fn (string $file): string => (string) preg_replace('/\s+/', ' ', (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Controller/' . $file));
$check('[F4] the manufacturers list\'s quick rename rebuilds only when the name changed', str_contains($controller('ManufacturerController.php'), "\$done = \$factsBefore === CatalogueFacts::linked(db: \$db, table: self::INLINE_TABLE, languageKey: self::INLINE_PRIMARY_COLUMN, id: \$id) || \$this->resyncLinkedItems(manufacturerId: \$id);"), true);
$check('[F4] the categories list\'s quick rename too', str_contains($controller('CategoryController.php'), "if (\$model instanceof CategoryModel && \$factsBefore !== CatalogueFacts::linked(db: \$db, table: self::INLINE_TABLE, languageKey: self::INLINE_PRIMARY_COLUMN, id: \$id)) { \$model->applyRenameSideEffects(categoryId: \$id); }"), true);

echo "census\n";
$check('[T1] every record touched is as it was (second connection)', $snapshot($oracle), $before);
$counted = BackgroundTables::judge(before: $counts, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($counts) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no shop row was changed: the records were this process\'s copies alone', ProcessSeam::untouched(), []);

echo "\ncatalogue facts: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
