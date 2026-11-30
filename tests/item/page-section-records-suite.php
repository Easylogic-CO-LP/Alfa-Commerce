<?php

/**
 * A PAGE SECTION IS A RECORD: ITS KEY IS MADE FROM ITS TITLE AND NEVER TAKES ANOTHER'S, AND THE LIST'S ORDER IS THE PAGE'S.
 *
 * The Page sections screen saves a section through PagesectionModel and PagesectionTable; the storefront reads the
 * published ones through PageSectionRecords. This suite saves sections as the screen and the REST API do and reads
 * them back.
 *
 *   [PR1] ★ a section saved without a key gets one made from its title in the shop's default language, in lower-case
 *         letters, digits and hyphens.
 *   [PR2] ★ a key another section holds is never taken: the second section of the same title gets -2; a key typed
 *         that another holds is saved with the next free number and the save says so; a key the page gives its own
 *         sections (description) is saved as description-2.
 *   [PR3] a text section without a title in the default language is refused, and so are a field section without an
 *         informational field and an unknown type; nothing is saved by a refusal.
 *   [PR4] a field section names an informational field; with no title its key is the field's machine name.
 *   [PR5] ★ the list's order is the page's: the published sections are read in their ordering, a section moved in
 *         the list moves on the page, an unpublished one is not read, and a section limited to categories applies to
 *         the products of those only.
 *   [PR6] ★ deleting a section deletes the products' sections written in its place, and its categories.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables).
 *
 * Fixtures: two categories, an informational choice field and one the customer chooses, a product's section row, and
 * the sections this run saves; all written inside the fixture transaction and rolled back. The language tables of the
 * page sections and of the products' sections are made before it opens (a table made inside it would commit it).
 * Nothing survives the run and no shop stock is read or moved.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/page-section-records-suite.php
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
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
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
$app->loadDocument();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($conf->get('dbtype'), [
    'host' => $conf->get('host'), 'user' => $conf->get('user'), 'password' => $conf->get('password'),
    'database' => $conf->get('db'), 'prefix' => $p,
]);

// An identity, as an administrator page has one: the first Super User (the delete asks the section's permission).
$app->loadIdentity($container->get(UserFactoryInterface::class)->loadUserById((int) $db->setQuery(
    "SELECT m.user_id FROM `{$p}user_usergroup_map` m INNER JOIN `{$p}users` u ON u.id = m.user_id"
    . ' WHERE m.group_id = 8 AND u.block = 0 ORDER BY m.user_id LIMIT 1',
)->loadResult()));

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
    echo "  FAIL {$what}\n    got  ", json_encode($got), "\n    want ", json_encode($want), "\n";
}

echo "A page section is a record: its key, its order, its refusals\n", str_repeat('=', 70), "\n";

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

// The language tables first: a table made inside the fixture transaction would commit it.
MultilingualHelper::ensureLangSchema(tableName: PageSectionRecords::TABLE, primaryColumnName: PageSectionRecords::LANG_PK, fields: PageSectionRecords::TEXTS);
ItemSections::ensureSchema();

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'PR' . $run);
$default = MultilingualHelper::getDefaultLanguageTag();
$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$fx->begin();

/** Save a section as the screen does; the id saved and the messages the save said, or the refusal. */
$save = static function (array $data) use ($factory, $app): array {
    $model = $factory->createModel('Pagesection', 'Administrator', ['ignore_request' => true]);
    $queued = \count($app->getMessageQueue());
    $saved = $model->save($data + ['id' => 0, 'state' => 1, 'categories' => []]);
    $said = array_column(\array_slice($app->getMessageQueue(true), $queued), 'message');

    return [
        'saved' => (bool) $saved,
        'id' => $saved ? (int) $model->getState('pagesection.id') : 0,
        'error' => $saved ? '' : (string) $model->getError(),
        'said' => $said,
    ];
};

/** A section's key as stored. */
$keyOf = static fn (int $id): string => (string) $db->setQuery(
    'SELECT ' . $db->quoteName('section_key') . ' FROM ' . $db->quoteName(PageSectionRecords::TABLE) . ' WHERE ' . $db->quoteName('id') . ' = ' . $id,
)->loadResult();

$count = static fn (): int => (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName(PageSectionRecords::TABLE))->loadResult();

try {
    $title = 'Warranty & Returns ' . $run;
    $text = ['type' => 'text', 'title_' . $default => $title, 'body_' . $default => '<p>Two years.</p>'];

    // [PR1] a key made from the title.
    $first = $save($text);
    check('[PR1] fixture: the section was saved', [$first['saved'], $first['error']], [true, '']);
    check('[PR1] ★ its key is made from its title in the default language', $keyOf($first['id']), 'warranty-returns-' . $run);

    // [PR2] a key another section holds.
    $second = $save($text);
    check('[PR2] ★ a second section of the same title gets -2', [$second['saved'], $keyOf($second['id'])], [true, 'warranty-returns-' . $run . '-2']);

    $typed = $save($text + ['section_key' => 'warranty-returns-' . $run]);
    check('[PR2] ★ a key typed that another section holds is saved with the next free number', [$typed['saved'], $keyOf($typed['id'])], [true, 'warranty-returns-' . $run . '-3']);
    check('[PR2] and the save says so, naming the key it was saved with', \count(array_filter($typed['said'], static fn (string $message): bool => str_contains($message, 'warranty-returns-' . $run . '-3'))), 1);
    check('[PR2] the first two keep theirs', [$keyOf($first['id']), $keyOf($second['id'])], ['warranty-returns-' . $run, 'warranty-returns-' . $run . '-2']);

    $own = $save($text + ['section_key' => 'description']);
    check('[PR2] a key the page gives its own sections is saved with a number', [$own['saved'], $keyOf($own['id']) !== 'description', str_starts_with($keyOf($own['id']), 'description-')], [true, true, true]);

    // [PR3] refusals.
    $sections = $count();
    $untitled = $save(['type' => 'text', 'body_' . $default => '<p>No title.</p>', 'section_key' => 'untitled-' . $run]);
    check('[PR3] ★ a text section without a title in the default language is refused', [$untitled['saved'], $untitled['error'] !== ''], [false, true]);

    $category = $fx->category(state: 1);
    $chosen = $fx->choiceField(values: ['Red ' . $run], categoryId: $category);
    $info = $fx->choiceField(values: ['Wool ' . $run], categoryId: $category);
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_item_fields') . ' SET ' . $db->quoteName('informational') . ' = 1 WHERE ' . $db->quoteName('id') . ' = ' . (int) $info['field_id'])->execute();

    $notInformational = $save(['type' => 'field', 'field_id' => (int) $chosen['field_id']]);
    check('[PR3] a field section showing a field the customer chooses is refused', [$notInformational['saved'], $notInformational['error'] !== ''], [false, true]);

    $unknown = $save(['type' => 'sideways', 'title_' . $default => 'Sideways ' . $run]);
    check('[PR3] an unknown type is refused', [$unknown['saved'], $unknown['error'] !== ''], [false, true]);
    check('[PR3] nothing was saved by a refusal', $count(), $sections);

    // [PR4] a field section.
    $infoName = (string) $db->setQuery('SELECT ' . $db->quoteName('field_name') . ' FROM ' . $db->quoteName('#__alfa_item_fields') . ' WHERE ' . $db->quoteName('id') . ' = ' . (int) $info['field_id'])->loadResult();
    $fieldSection = $save(['type' => 'field', 'field_id' => (int) $info['field_id']]);
    check('[PR4] a field section names an informational field', [$fieldSection['saved'], $fieldSection['error']], [true, '']);
    check('[PR4] with no title, its key is the field\'s machine name', $keyOf($fieldSection['id']), PageSectionRecords::key($infoName));

    // [PR5] the order.
    $ordered = [$fieldSection['id'], $first['id'], $second['id']];

    foreach ($ordered as $place => $id) {
        $db->setQuery('UPDATE ' . $db->quoteName(PageSectionRecords::TABLE) . ' SET ' . $db->quoteName('ordering') . ' = ' . (900000 + $place) . ' WHERE ' . $db->quoteName('id') . ' = ' . $id)->execute();
    }

    $db->setQuery('UPDATE ' . $db->quoteName(PageSectionRecords::TABLE) . ' SET ' . $db->quoteName('state') . ' = 0 WHERE ' . $db->quoteName('id') . ' = ' . $typed['id'])->execute();
    PageSectionRecords::forget();
    $mine = static fn (array $read): array => array_values(array_filter(array_column($read, 'id'), static fn (int $id): bool => \in_array($id, [$first['id'], $second['id'], $typed['id'], $own['id'], $fieldSection['id']], true)));

    check('[PR5] ★ the published sections are read in their ordering; an unpublished one is not read', \array_slice($mine(PageSectionRecords::published(db: $db)), -3), $ordered);

    $db->setQuery('UPDATE ' . $db->quoteName(PageSectionRecords::TABLE) . ' SET ' . $db->quoteName('ordering') . ' = 899999 WHERE ' . $db->quoteName('id') . ' = ' . $second['id'])->execute();
    PageSectionRecords::forget();
    check('[PR5] ★ a section moved up in the list is read earlier', \array_slice($mine(PageSectionRecords::published(db: $db)), -3), [$second['id'], $fieldSection['id'], $first['id']]);

    $elsewhere = $fx->category(state: 1);
    $db->setQuery('INSERT INTO ' . $db->quoteName(PageSectionRecords::CATEGORIES) . ' (' . implode(', ', $db->quoteName(['page_section_id', 'category_id'])) . ') VALUES (' . $first['id'] . ', ' . $elsewhere . ')')->execute();
    PageSectionRecords::forget();
    // Read for a visitor holding every access level: the categories alone decide here (the sections have no dates).
    $everyLevel = array_map('intval', $db->setQuery('SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__viewlevels'))->loadColumn() ?: []);
    check('[PR5] a section limited to a category applies to its products only', [
        \in_array($first['id'], array_column(PageSectionRecords::forItem(db: $db, categoryIds: [$category], levels: $everyLevel), 'id'), true),
        \in_array($first['id'], array_column(PageSectionRecords::forItem(db: $db, categoryIds: [$elsewhere], levels: $everyLevel), 'id'), true),
        \in_array($second['id'], array_column(PageSectionRecords::forItem(db: $db, categoryIds: [$category], levels: $everyLevel), 'id'), true),
    ], [false, true, true]);

    // [PR6] the delete.
    $itemId = $fx->item(columns: ['state' => 0, 'manage_stock' => 0, 'id_category_default' => $category]);
    $db->setQuery(
        'INSERT INTO ' . $db->quoteName(ItemSections::TABLE) . ' (' . implode(', ', $db->quoteName(['item_id', 'page_section_id', 'ordering'])) . ')'
        . ' VALUES (' . $itemId . ', ' . $first['id'] . ', 0), (' . $itemId . ', 0, 1)',
    )->execute();
    $db->setQuery('UPDATE ' . $db->quoteName(PageSectionRecords::TABLE) . ' SET ' . $db->quoteName('state') . ' = -2 WHERE ' . $db->quoteName('id') . ' = ' . $first['id'])->execute();

    $pks = [$first['id']];
    $deleted = $factory->createModel('Pagesection', 'Administrator', ['ignore_request' => true])->delete($pks);
    $left = static fn (string $table, string $column, int $value): int => (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($table) . ' WHERE ' . $db->quoteName($column) . ' = ' . $value)->loadResult();

    check('[PR6] fixture: the section was deleted', [$deleted, $left(PageSectionRecords::TABLE, 'id', $first['id'])], [true, 0]);
    check('[PR6] ★ the product\'s section written in its place went with it; its section of its own stayed', [$left(ItemSections::TABLE, 'page_section_id', $first['id']), $left(ItemSections::TABLE, 'item_id', $itemId)], [0, 1]);
    check('[PR6] and its categories', $left(PageSectionRecords::CATEGORIES, 'page_section_id', $first['id']), 0);
} finally {
    $fx->rollback();
    PageSectionRecords::forget();
}

$after = $census();
$moved = [];

foreach ($before as $key => $rows) {
    if (($after[$key] ?? null) !== $rows && !BackgroundTables::owns(table: $key, prefix: $p)) {
        $moved[$key] = [$rows, $after[$key] ?? null];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [T1] {$busy}\n";
}

check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);

echo "\npage section records: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
