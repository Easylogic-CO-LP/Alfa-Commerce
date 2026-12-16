<?php

/**
 * BACKFILL EMPTY TRANSLATIONS FILLS A PRODUCT'S SECTIONS, ITS VARIANTS' TEXTS AND THE FIELD VALUES FROM THE DEFAULT
 * LANGUAGE, AND OVERWRITES NOTHING.
 *
 * Tools > Backfill empty translations walks SyncHelper::backfillSchema(): the tables the forms translate, each filled
 * from the first language that has a text (the default first), and the tables translated outside any form, a
 * product's own sections, its variants' texts and the item fields' values, each filled from the default language
 * alone. A text written in another language only stays there: a variant's override in that language is not copied
 * into the default language, where the variant keeps showing its product's text. Nothing is copied on a save.
 *
 *   [TB1] ★ the backfill's tables are the forms' tables, filled from the first language with a text, and the three
 *         tables translated outside any form, filled from the default language alone.
 *   [TB2] ★ a product section titled and written in the default language only gets the same title and body in the
 *         other language; a section written in both keeps both as they were.
 *   [TB3] ★ a variant's name in the default language only is copied to the other language; a variant named in the
 *         other language only keeps that name there and stays without one in the default language.
 *   [TB4] ★ a field value named in the default language only gets the name and the alias in the other language.
 *   [TB5] ★ the update's missing web addresses (Service\Setup\MissingAddressesUpdate): a category and a manufacturer
 *         with a name and no address get one made from the name; a category's stored address is unchanged; a
 *         category whose name gives the stored one's address gets it with -2; a category without a name stays
 *         without; a second run gives none and changes nothing.
 *   [T1]  ★ every table of the shop holds exactly the rows it held, read on a second connection under the site's
 *         prefix, but those the shop writes on its own meanwhile (harness BackgroundTables), and none was made; no
 *         statement of the run named a table outside its prefix (IsolatedRun::refused()).
 *
 * The suite runs whole on tables of its own (harness IsolatedRun): the catalogue and the configuration under the run's
 * prefix with the shop's rows, people's and orders' data empty. Its second content language is its own, whatever the
 * shop has: a published language of the run's #__languages that the shop does not have, whose tables the component's
 * own Resync languages makes (SyncHelper::syncLanguageSchema()) under the run's prefix. Fixtures: a product
 * (OwnProduct::make()) and an item field of this run's own, the product's two sections, two variants and a field value
 * of the field, with their language rows, and four categories and a manufacturer of the run's own in the default
 * language; the backfill is run over exactly those rows (its offset and limit over each table, as the Tools runner
 * chunks it), the update's addresses over the whole catalogue, in the run's tables. The run's drop is its one end.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/translation-backfill-suite.php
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
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\SyncHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections;
use Alfa\Component\Alfa\Administrator\Service\Setup\MissingAddressesUpdate;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database: the catalogue and the configuration under a prefix of its own with the
// shop's rows, people's and orders' data empty, Joomla's other tables empty (harness IsolatedRun). The shop's tables are
// read once more, on a connection of their own under the site's prefix, for [T1].
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'ztbf', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

// The run's own second content language, published, before anything reads the languages: one the shop does not have,
// so the run's language tables of it are the run's alone, whatever languages the shop keeps.
$runDb = $container->get('DatabaseDriver');
$languages = array_map('strval', $runDb->setQuery('SELECT lang_code FROM #__languages')->loadColumn() ?: []);
$other = (string) (array_values(array_diff(['cy-GB', 'eu-ES', 'zu-ZA', 'ga-IE'], $languages))[0] ?? '');

if ($other !== '') {
    $runDb->setQuery(
        'INSERT INTO #__languages (asset_id, lang_code, title, title_native, sef, image, description, metakey, metadesc, sitename, published, access, ordering)'
        . ' SELECT 0, ' . $runDb->quote($other) . ', ' . $runDb->quote('Backfill ' . $other) . ', ' . $runDb->quote('Backfill ' . $other) . ', '
        . $runDb->quote('tb' . bin2hex(random_bytes(3))) . ", '', '', '', '', '', 1, 1, COALESCE(MAX(ordering), 0) + 1 FROM #__languages",
    )->execute();
}

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$english = Language::getInstance('en-GB');
Factory::$language = $english;
$app->loadLanguage($english);
$english->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n";
};

echo "Backfill empty translations fills sections, variants and field values from the default language\n", str_repeat('=', 70), "\n";

/** Every table of the shop's, counted on the second connection under the site's prefix. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);

$before = $census();

// [TB1] the backfill's tables.
echo "\nthe tables the backfill fills\n";
$schema = SyncHelper::backfillSchema();
$outside = [ItemSections::TABLE, '#__alfa_item_combinations', '#__alfa_item_field_values'];
$check('[TB1] ★ the three tables translated outside any form are filled, from the default language alone',
    array_map(static fn (string $table): ?bool => $schema[$table]['defaultOnly'] ?? null, $outside), [true, true, true]);
$check('[TB1] ★ the forms\' tables are filled from the first language with a text, the default first',
    [$schema['#__alfa_items']['defaultOnly'] ?? null, $schema['#__alfa_categories']['defaultOnly'] ?? null], [false, false]);
$check('[TB1] a field value\'s alias is copied as an alias, unique within its field', [$schema['#__alfa_item_field_values']['aliasFields'] ?? null, $schema['#__alfa_item_field_values']['aliasScope'] ?? null], [['alias'], ['item_field_id']]);

// The two languages: the default and the run's own, whose tables the component's Resync languages makes in the run.
$default = MultilingualHelper::normaliseTag(tag: MultilingualHelper::getDefaultLanguageTag());
$synced = $other !== '' ? SyncHelper::syncLanguageSchema() : ['errors' => ['languages' => 'the run found no language of its own to add: the shop has every one it tries']];
$other = MultilingualHelper::normaliseTag(tag: $other);
$tables = array_map(
    static fn (string $table): array => [MultilingualHelper::hasLanguageTable(tableName: $table, langTag: $default), MultilingualHelper::hasLanguageTable(tableName: $table, langTag: $other)],
    $outside,
);
$check('fixture: the run\'s own second content language, published, its tables made by Resync languages beside the default language\'s',
    [$synced['errors'], $tables], [[], [[true, true], [true, true], [true, true]]]);

if ($synced['errors'] !== [] || $tables !== [[true, true], [true, true], [true, true]]) {
    echo "\ntranslation backfill: {$pass} passed, {$fail} failed\n";
    exit(1);
}

$run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));

/** Run the backfill over the rows of a table from the first id given on, as one chunk of the Tools runner runs it. */
$backfill = static function (string $table, int $fromId) use ($db, $schema): array {
    $definition = $schema[$table];
    $base = $db->replacePrefix($table);
    $offset = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($base) . ' WHERE id < ' . $fromId)->loadResult();
    $limit = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($base) . ' WHERE id >= ' . $fromId)->loadResult();

    return MultilingualHelper::backfillEmptyTranslations(
        tableName:         $table,
        primaryColumnName: $definition['pk'],
        fields:            $definition['fields'],
        aliasFields:       $definition['aliasFields'],
        aliasUniqueScope:  $definition['aliasScope'],
        offset:            $offset,
        limit:             $limit,
        defaultOnly:       $definition['defaultOnly'],
    );
};

/** One language row of a record, or null when it has none. */
$row = static function (string $table, string $pk, string $tag, int $id) use ($db): ?array {
    $found = $db->setQuery('SELECT * FROM ' . $db->quoteName($db->replacePrefix($table . '_' . $tag)) . ' WHERE ' . $db->quoteName($pk) . ' = ' . $id)->loadAssoc();

    return \is_array($found) ? $found : null;
};

echo "fixture languages: default {$default}, other {$other}; run {$run}\n";

$result = ['error' => 'not run'];

// The run's rows, written in the run's tables alone, the update's addresses too.
try {
    // The product and the item field the sections, the variants and the value belong to, of the run's own.
    $itemId = OwnProduct::make($db, 'tb' . $run);
    $db->setQuery("INSERT INTO `{$p}alfa_item_fields` (type, state) VALUES ('choice', 1)")->execute();
    $fieldId = (int) $db->insertid();

    // The sections: one in the default language only, one in both.
    // Two sections of the product's own (they replace no page section), as the product's Sections tab writes them.
    $sectionsTable = $db->replacePrefix(ItemSections::TABLE);
    $sectionRowOf = 'INSERT INTO ' . $db->quoteName($sectionsTable) . ' (' . implode(', ', $db->quoteName(['item_id', ItemSections::REPLACES, 'ordering'])) . ')'
        . " VALUES ({$itemId}, 0, 0)";
    $db->setQuery($sectionRowOf)->execute();
    $sOnly = (int) $db->insertid();
    $db->setQuery($sectionRowOf)->execute();
    $sBoth = (int) $db->insertid();
    $sectionRow = static fn (string $tag, int $id, string $title, string $body): string => 'INSERT INTO ' . $db->quoteName($db->replacePrefix(ItemSections::TABLE . '_' . $tag))
        . ' (' . ItemSections::LANG_PK . ', title, body) VALUES (' . $id . ', ' . $db->quote($title) . ', ' . $db->quote($body) . ')';
    $db->setQuery($sectionRow($default, $sOnly, 'TB title ' . $run, '<p>TB body ' . $run . '</p>'))->execute();
    $db->setQuery($sectionRow($default, $sBoth, 'TB default title ' . $run, '<p>TB default body</p>'))->execute();
    $db->setQuery($sectionRow($other, $sBoth, 'TB other title ' . $run, '<p>TB other body</p>'))->execute();

    // The variants: one named in the default language only, one in the other language only.
    $db->setQuery("INSERT INTO `{$p}alfa_item_combinations` (item_id, signature, sku, state) VALUES ({$itemId}, 'tb-{$run}-a', 'TB-{$run}-A', 1), ({$itemId}, 'tb-{$run}-b', 'TB-{$run}-B', 1)")->execute();
    [$vDefault, $vOther] = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_item_combinations` WHERE signature IN ('tb-{$run}-a', 'tb-{$run}-b') ORDER BY signature")->loadColumn());
    $db->setQuery('INSERT INTO ' . $db->quoteName($db->replacePrefix('#__alfa_item_combinations_' . $default)) . " (id_item_combination, name) VALUES ({$vDefault}, " . $db->quote('TB variant ' . $run) . ')')->execute();
    $db->setQuery('INSERT INTO ' . $db->quoteName($db->replacePrefix('#__alfa_item_combinations_' . $other)) . " (id_item_combination, name) VALUES ({$vOther}, " . $db->quote('TB other variant ' . $run) . ')')->execute();

    // The field value, named in the default language only.
    $db->setQuery("INSERT INTO `{$p}alfa_item_field_values` (item_field_id, state) VALUES ({$fieldId}, 1)")->execute();
    $fValue = (int) $db->insertid();
    $db->setQuery('INSERT INTO ' . $db->quoteName($db->replacePrefix('#__alfa_item_field_values_' . $default)) . " (id_item_field_value, name, alias) VALUES ({$fValue}, " . $db->quote('TB value ' . $run) . ', ' . $db->quote('tb-value-' . $run) . ')')->execute();

    echo "fixture ids: field={$fieldId} sections={$sOnly},{$sBoth} variants={$vDefault},{$vOther} value={$fValue} (in this process's copies)\n";

    $ran = [
        'sections' => $backfill(ItemSections::TABLE, $sOnly),
        'variants' => $backfill('#__alfa_item_combinations', min($vDefault, $vOther)),
        'values' => $backfill('#__alfa_item_field_values', $fValue),
    ];

    $result = [
        'ran' => array_map(static fn (array $r): int => (int) $r['processed'], $ran),
        'sectionOnly' => $row(ItemSections::TABLE, ItemSections::LANG_PK, $other, $sOnly),
        'sectionBoth' => [$row(ItemSections::TABLE, ItemSections::LANG_PK, $default, $sBoth), $row(ItemSections::TABLE, ItemSections::LANG_PK, $other, $sBoth)],
        'variantDefault' => $row('#__alfa_item_combinations', 'id_item_combination', $other, $vDefault),
        'variantOther' => [$row('#__alfa_item_combinations', 'id_item_combination', $default, $vOther), $row('#__alfa_item_combinations', 'id_item_combination', $other, $vOther)],
        'value' => $row('#__alfa_item_field_values', 'id_item_field_value', $other, $fValue),
    ];

    // [TB5] Categories and a manufacturer of the run's own at the top, named in the default language.
    $now = $db->quote(Factory::getDate()->toSql());
    $record = static function (string $table, string $pk, string $name, string $alias) use ($db, $default, $now): int {
        $db->setQuery('INSERT INTO ' . $db->quoteName($db->replacePrefix($table)) . ' (' . ($table === '#__alfa_categories' ? 'parent_id, ' : '') . 'state, modified) VALUES ('
            . ($table === '#__alfa_categories' ? '0, ' : '') . '0, ' . $now . ')')->execute();
        $id = (int) $db->insertid();
        $db->setQuery('INSERT INTO ' . $db->quoteName($db->replacePrefix($table . '_' . $default)) . ' (' . $db->quoteName($pk) . ', name, alias) VALUES ('
            . $id . ', ' . $db->quote($name) . ', ' . $db->quote($alias) . ')')->execute();

        return $id;
    };
    $kept = $record('#__alfa_categories', 'id_category', 'TB Kept ' . $run, 'tb-offers-' . $run);
    $clash = $record('#__alfa_categories', 'id_category', 'TB Offers ' . $run, '');
    $plain = $record('#__alfa_categories', 'id_category', 'TB Plain ' . $run, '');
    $nameless = $record('#__alfa_categories', 'id_category', '', '');
    $maker = $record('#__alfa_manufacturers', 'id_manufacturer', 'TB Maker ' . $run, '');
    $addresses = static fn (): array => [
        'kept' => (string) ($row('#__alfa_categories', 'id_category', $default, $kept)['alias'] ?? 'absent'),
        'clash' => (string) ($row('#__alfa_categories', 'id_category', $default, $clash)['alias'] ?? 'absent'),
        'plain' => (string) ($row('#__alfa_categories', 'id_category', $default, $plain)['alias'] ?? 'absent'),
        'nameless' => (string) ($row('#__alfa_categories', 'id_category', $default, $nameless)['alias'] ?? 'absent'),
        'maker' => (string) ($row('#__alfa_manufacturers', 'id_manufacturer', $default, $maker)['alias'] ?? 'absent'),
    ];
    $firstFill = MissingAddressesUpdate::fill(db: $db);
    $afterFirst = $addresses();
    $secondFill = MissingAddressesUpdate::fill(db: $db);
    $result['addresses'] = ['first' => $firstFill, 'afterFirst' => $afterFirst, 'second' => $secondFill, 'afterSecond' => $addresses()];
} catch (\Throwable $e) {
    $result = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()];
}

if (isset($result['error'])) {
    $check('the fixtures and the backfill', $result, 'a backfill');
} else {
    echo "\nwhat the backfill filled\n";
    $check('[TB2] the backfill ran over the run\'s rows of each table', [$result['ran']['sections'] >= 2, $result['ran']['variants'] >= 2, $result['ran']['values'] >= 1], [true, true, true]);
    $check('[TB2] ★ a section written in the default language only gets its title and body in the other language',
        [$result['sectionOnly']['title'] ?? null, $result['sectionOnly']['body'] ?? null], ['TB title ' . $run, '<p>TB body ' . $run . '</p>']);
    $check('[TB2] ★ a section written in both languages keeps both as they were',
        [$result['sectionBoth'][0]['title'] ?? null, $result['sectionBoth'][1]['title'] ?? null, $result['sectionBoth'][1]['body'] ?? null],
        ['TB default title ' . $run, 'TB other title ' . $run, '<p>TB other body</p>']);
    $check('[TB3] ★ a variant named in the default language only gets the name in the other language', $result['variantDefault']['name'] ?? null, 'TB variant ' . $run);
    $check('[TB3] ★ a variant named in the other language only keeps it there and stays without a name in the default language',
        [(string) ($result['variantOther'][0]['name'] ?? ''), $result['variantOther'][1]['name'] ?? null], ['', 'TB other variant ' . $run]);
    $check('[TB4] ★ a field value named in the default language only gets the name and the alias in the other language',
        [$result['value']['name'] ?? null, $result['value']['alias'] ?? null], ['TB value ' . $run, 'tb-value-' . $run]);

    echo "\nthe update's missing web addresses\n";
    $addressed = $result['addresses'];
    $check('[TB5] ★ a category and a manufacturer with a name and no address get one made from the name, counted', [
        $addressed['afterFirst']['plain'], $addressed['afterFirst']['maker'],
        ($addressed['first']['#__alfa_categories'] ?? 0) >= 2, ($addressed['first']['#__alfa_manufacturers'] ?? 0) >= 1,
    ], ['tb-plain-' . $run, 'tb-maker-' . $run, true, true]);
    $check('[TB5] ★ a stored address is unchanged; a name that gives it gets it with -2; a category without a name stays without', [
        $addressed['afterFirst']['kept'], $addressed['afterFirst']['clash'], $addressed['afterFirst']['nameless'],
    ], ['tb-offers-' . $run, 'tb-offers-' . $run . '-2', '']);
    $check('[TB5] ★ a second run gives no address and changes nothing', [$addressed['second'], $addressed['afterSecond']], [
        array_fill_keys(array_keys(MissingAddressesUpdate::TABLES), 0), $addressed['afterFirst'],
    ]);
}

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] ★ every table of the shop holds exactly the rows it held (' . \count($before) . ' read on a second connection under the site\'s prefix), and none was made' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] ★ no statement of the run named a table outside its prefix', IsolatedRun::refused(), []);

echo "\ntranslation backfill: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
