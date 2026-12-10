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
 *         sections (description) is saved as description-2. The title ends in a number of its own (a year), which
 *         stays as it is: the counter is put after it, never counted on from it.
 *   [PR3] a section without a title in the default language is refused unless its text there is one variable alone;
 *         nothing is saved by a refusal.
 *   [PR4] ★ a section of {afield N} alone saves without a title, its key made from the field's name; a section that
 *         names a variable the shop does not have, {afeild 3}, is saved and the save warns, naming what was meant.
 *   [PR5] ★ the list's order is the page's: the published sections are read in their ordering, a section moved in
 *         the list moves on the page, an unpublished one is not read, and a section limited to categories applies to
 *         the products of those only.
 *   [PR6] ★ deleting a section deletes the products' sections written in its place, its categories and those it was
 *         not shown in.
 *   [PR7] ★ the reach: a section saved with no word reaches the subcategories; Except in is stored; a section of a
 *         category with its subcategories reaches a product only in a subcategory, without them it does not; a
 *         product of an excluded category's subcategory is kept out whatever its other categories; the count the
 *         form shows and the products list's filter Shown with page section are the same products.
 *   [PR8] ★ the one rule behind every free name (FreeName::after: section keys, aliases, checkout field columns,
 *         uploaded files) answers within its limit, counted in characters, never cutting inside one: a free name of
 *         300 Greek letters is cut to 255, a taken one to 253 with -2; a name of 255 letters of two bytes each is
 *         kept whole; a cut that ends at a dash leaves none; a number the name ends in is never the counter; a tail (a
 *         thumbnail's -thumb) is kept whole, the name cut before it and the counter after it.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables); the sealed work ended clean: no row of the shop's
 *         changed and nothing was written outside this process's copies (InventoryFixtures::end()).
 *
 * Fixtures: categories, one below another, an informational choice field, published products of them, a product's
 * section row, and the sections this run saves; all written in this process's copies, the work sealed
 * (InventoryFixtures, ProcessSeam::seal()): a statement that would reach a table no copy holds is refused and named.
 * The language tables of the page sections and of the products' sections are made before the seal, which refuses a
 * table made under it. Nothing survives the run and no shop stock is read or moved.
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

use Alfa\Component\Alfa\Administrator\Helper\FreeName;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionVariables;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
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
$oracle = BackgroundTables::second();

// The seam's copies first (ProcessSeam), the queue empty: the run's users are made in them, never in the
// shop's tables (OwnShop), and the fixture's begin() adds the orders' copies and seals.
ProcessSeam::engage($db);

// An identity, as an administrator page has one: a Super User of the run's own (the delete asks the section's permission).
$runSuperUser = OwnShop::superUser($db, 'page-section-records');
$app->loadIdentity($container->get(UserFactoryInterface::class)->loadUserById($runSuperUser));

$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got), "\n    want ", json_encode($want), "\n";
};

echo "A page section is a record: its key, its order, its refusals\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

// The language tables first, before the seal: it refuses a table made under it.
MultilingualHelper::ensureLangSchema(tableName: PageSectionRecords::TABLE, primaryColumnName: PageSectionRecords::LANG_PK, fields: PageSectionRecords::TEXTS);
ItemSections::ensureSchema();

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'PR' . $run, superUserId: $runSuperUser);
$default = MultilingualHelper::getDefaultLanguageTag();
$factory = $app->bootComponent('com_alfa')->getMVCFactory();
// What the sealed work's end finds outside this process's copies (InventoryFixtures::end()), said by [T1].
$endRefused = '';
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
    // The title ends in a number of its own, as a year: its key keeps it and a counter goes after it.
    $title = 'Warranty & Returns ' . $run . ' 2026';
    $titleKey = 'warranty-returns-' . $run . '-2026';
    $text = ['title_' . $default => $title, 'body_' . $default => '<p>Two years.</p>'];

    // [PR1] a key made from the title.
    $first = $save($text);
    $check('[PR1] fixture: the section was saved', [$first['saved'], $first['error']], [true, '']);
    $check('[PR1] ★ its key is made from its title in the default language', $keyOf($first['id']), $titleKey);

    // [PR2] a key another section holds.
    $second = $save($text);
    $check('[PR2] ★ a second section of the same title gets -2', [$second['saved'], $keyOf($second['id'])], [true, $titleKey . '-2']);

    $typed = $save($text + ['section_key' => $titleKey]);
    $check('[PR2] ★ a key typed that another section holds is saved with the next free number', [$typed['saved'], $keyOf($typed['id'])], [true, $titleKey . '-3']);
    $check('[PR2] and the save says so, naming the key it was saved with', \count(array_filter($typed['said'], static fn (string $message): bool => str_contains($message, $titleKey . '-3'))), 1);
    $check('[PR2] the first two keep theirs', [$keyOf($first['id']), $keyOf($second['id'])], [$titleKey, $titleKey . '-2']);

    $own = $save($text + ['section_key' => 'description']);
    $check('[PR2] a key the page gives its own sections is saved with a number', [$own['saved'], $keyOf($own['id']) !== 'description', str_starts_with($keyOf($own['id']), 'description-')], [true, true, true]);

    // [PR3] refusals.
    $sections = $count();
    $untitled = $save(['body_' . $default => '<p>No title.</p>', 'section_key' => 'untitled-' . $run]);
    $check('[PR3] ★ a section without a title in the default language is refused', [$untitled['saved'], $untitled['error'] !== ''], [false, true]);

    $category = $fx->category(state: 1);
    $info = $fx->choiceField(values: ['Wool ' . $run], categoryId: $category);
    $infoId = (int) $info['field_id'];
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_item_fields') . ' SET ' . $db->quoteName('informational') . ' = 1 WHERE ' . $db->quoteName('id') . ' = ' . $infoId)->execute();

    $wordsAndVariable = $save(['body_' . $default => '<p>Made of {afield ' . $infoId . '}.</p>']);
    $check('[PR3] so is one whose text is a variable with words around it', [$wordsAndVariable['saved'], $wordsAndVariable['error'] !== ''], [false, true]);
    $check('[PR3] nothing was saved by a refusal', $count(), $sections);

    // [PR4] one variable alone, and a variable the shop does not have.
    $fieldSection = $save(['body_' . $default => '<p>{afield ' . $infoId . '}</p>']);
    $check('[PR4] ★ a section of {afield N} alone saves without a title', [$fieldSection['saved'], $fieldSection['error']], [true, '']);
    $fieldName = SectionVariables::untitled(db: $db, body: '<p>{afield ' . $infoId . '}</p>');
    $check('[PR4] its key is made from the field\'s name', [$fieldName !== '', $keyOf($fieldSection['id'])], [true, PageSectionRecords::key(OutputFilter::stringURLSafe($fieldName))]);

    $typo = $save(['title_' . $default => 'Typo ' . $run, 'body_' . $default => '<p>Made of {afeild ' . $infoId . '}.</p>']);
    $check('[PR4] ★ a section naming a variable the shop does not have is saved, and the save warns naming what was meant', [
        $typo['saved'],
        \count(array_filter($typo['said'], static fn (string $message): bool => str_contains($message, '{afeild ' . $infoId . '}') && str_contains($message, '{afield ' . $infoId . '}'))),
    ], [true, 1]);

    // [PR5] the order.
    $ordered = [$fieldSection['id'], $first['id'], $second['id']];

    foreach ($ordered as $place => $id) {
        $db->setQuery('UPDATE ' . $db->quoteName(PageSectionRecords::TABLE) . ' SET ' . $db->quoteName('ordering') . ' = ' . (900000 + $place) . ' WHERE ' . $db->quoteName('id') . ' = ' . $id)->execute();
    }

    $db->setQuery('UPDATE ' . $db->quoteName(PageSectionRecords::TABLE) . ' SET ' . $db->quoteName('state') . ' = 0 WHERE ' . $db->quoteName('id') . ' IN (' . $typed['id'] . ', ' . $typo['id'] . ')')->execute();
    PageSectionRecords::forget();
    $mine = static fn (array $read): array => array_values(array_filter(array_column($read, 'id'), static fn (int $id): bool => \in_array($id, [$first['id'], $second['id'], $typed['id'], $own['id'], $fieldSection['id'], $typo['id']], true)));

    $check('[PR5] ★ the published sections are read in their ordering; an unpublished one is not read', \array_slice($mine(PageSectionRecords::published(db: $db)), -3), $ordered);

    $db->setQuery('UPDATE ' . $db->quoteName(PageSectionRecords::TABLE) . ' SET ' . $db->quoteName('ordering') . ' = 899999 WHERE ' . $db->quoteName('id') . ' = ' . $second['id'])->execute();
    PageSectionRecords::forget();
    $check('[PR5] ★ a section moved up in the list is read earlier', \array_slice($mine(PageSectionRecords::published(db: $db)), -3), [$second['id'], $fieldSection['id'], $first['id']]);

    $elsewhere = $fx->category(state: 1);
    $db->setQuery('INSERT INTO ' . $db->quoteName(PageSectionRecords::CATEGORIES) . ' (' . implode(', ', $db->quoteName(['page_section_id', 'category_id'])) . ') VALUES (' . $first['id'] . ', ' . $elsewhere . ')')->execute();
    PageSectionRecords::forget();
    // Read for a visitor holding every access level: the categories alone decide here (the sections have no dates).
    $everyLevel = array_map('intval', $db->setQuery('SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__viewlevels'))->loadColumn() ?: []);
    $check('[PR5] a section limited to a category applies to its products only', [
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

    $check('[PR6] fixture: the section was deleted', [$deleted, $left(PageSectionRecords::TABLE, 'id', $first['id'])], [true, 0]);
    $check('[PR6] ★ the product\'s section written in its place went with it; its section of its own stayed', [$left(ItemSections::TABLE, 'page_section_id', $first['id']), $left(ItemSections::TABLE, 'item_id', $itemId)], [0, 1]);
    $check('[PR6] and its categories, and those it was not shown in', [$left(PageSectionRecords::CATEGORIES, 'page_section_id', $first['id']), $left(PageSectionRecords::EXCLUDED, 'page_section_id', $first['id'])], [0, 0]);

    // [PR7] the reach: Clothes > Knitwear, Gift cards > Digital, each with a published product of its own.
    $clothes = $fx->category(state: 1);
    $knitwear = $fx->category(state: 1);
    $gifts = $fx->category(state: 1);
    $digital = $fx->category(state: 1);

    foreach ([$knitwear => $clothes, $digital => $gifts] as $child => $parent) {
        $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_categories') . ' SET ' . $db->quoteName('parent_id') . ' = ' . $parent . ' WHERE ' . $db->quoteName('id') . ' = ' . $child)->execute();
    }

    PageSectionRecords::forget();
    $products = [];

    foreach (['clothes' => $clothes, 'knitwear' => $knitwear, 'digital' => $digital] as $name => $in) {
        $products[$name] = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $in]);
    }

    // A jumper that is also a gift: in Knitwear and in Gift cards > Digital.
    $db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_items_categories') . ' (' . implode(', ', $db->quoteName(['item_id', 'category_id'])) . ') VALUES (' . $products['knitwear'] . ', ' . $digital . ')')->execute();

    $sized = $save(['title_' . $default => 'Sizes ' . $run, 'body_' . $default => '<p>Sizes.</p>', 'categories' => [$clothes]]);
    $clothesOnly = $save(['title_' . $default => 'Clothes only ' . $run, 'body_' . $default => '<p>Clothes.</p>', 'categories' => [$clothes], 'with_subcategories' => 0]);
    $notGifts = $save(['title_' . $default => 'Not gifts ' . $run, 'body_' . $default => '<p>Delivery.</p>', 'categories' => [$clothes], 'excluded_categories' => [$gifts]]);
    $check('[PR7] fixture: the three sections were saved', [$sized['error'], $clothesOnly['error'], $notGifts['error']], ['', '', '']);

    $stored = PageSectionRecords::storedReach(db: $db, id: $notGifts['id']);
    $check('[PR7] ★ a section saved with no word reaches the subcategories, one saved with No does not; Except in is stored', [
        PageSectionRecords::storedReach(db: $db, id: $sized['id'])['with_subcategories'],
        PageSectionRecords::storedReach(db: $db, id: $clothesOnly['id'])['with_subcategories'],
        $stored['categories'],
        $stored['excluded'],
    ], [true, false, [$clothes], [$gifts]]);

    $reached = static function (int $id) use ($db): array {
        $reach = PageSectionRecords::storedReach(db: $db, id: $id);
        $query = $db->getQuery(true)
            ->select($db->quoteName('a.id'))
            ->from($db->quoteName('#__alfa_items', 'a'))
            ->where($db->quoteName('a.state') . ' = 1')
            ->where(PageSectionRecords::reachSql(db: $db, sectionId: $id, categories: $reach['categories'], withSubcategories: $reach['with_subcategories'], excluded: $reach['excluded'], itemId: $db->quoteName('a.id')));

        return array_map('intval', $db->setQuery($query)->loadColumn() ?: []);
    };
    $ofRun = static fn (array $ids): array => array_values(array_intersect(array_values($products), $ids));
    $check('[PR7] ★ with the subcategories it reaches the product only in Knitwear; without them, only the product of Clothes itself', [
        $ofRun($reached($sized['id'])),
        $ofRun($reached($clothesOnly['id'])),
    ], [[$products['clothes'], $products['knitwear']], [$products['clothes']]]);
    $check('[PR7] ★ Except Gift cards keeps out the jumper that is also in Gift cards > Digital', $ofRun($reached($notGifts['id'])), [$products['clothes']]);

    $listed = static function (int $id) use ($factory): array {
        $list = $factory->createModel('Items', 'Administrator', ['ignore_request' => true]);
        $list->setState('filter.page_section', $id);
        $list->setState('filter.state', '1');
        $list->setState('list.limit', 0);
        $list->setState('list.start', 0);

        return array_map(static fn (object $row): int => (int) $row->id, $list->getItems() ?: []);
    };
    $check('[PR7] ★ the count the form shows and the products list\'s filter are the same products', [
        PageSectionRecords::reachCount(db: $db, sectionId: $notGifts['id'], categories: [$clothes], withSubcategories: true, excluded: [$gifts]) === \count($reached($notGifts['id'])),
        $ofRun($listed($notGifts['id'])),
    ], [true, [$products['clothes']]]);

    // [PR8] the rule itself, with names only: whether a name is taken is a list here.
    $freeAmong = static fn (array $held, string $name, int $limit): string => FreeName::after(
        name: $name,
        taken: static fn (string $candidate): bool => \in_array($candidate, $held, true),
        limit: $limit,
    );
    $greek = str_repeat('α', 300);
    $cut = $freeAmong([], $greek, 255);
    $numbered = $freeAmong([$cut], $greek, 255);
    $wide = str_repeat('ψ', 255);
    $check('[PR8] ★ a free name over the limit is cut to it by characters (300 Greek letters to 255), whole letters only', [
        mb_strlen($cut, 'UTF-8'), mb_check_encoding($cut, 'UTF-8'), $cut === str_repeat('α', 255),
    ], [255, true, true]);
    $check('[PR8] ★ taken at the limit, it is cut to 253 letters to make room for -2', [mb_strlen($numbered, 'UTF-8'), $numbered === str_repeat('α', 253) . '-2'], [255, true]);
    $check('[PR8] a name of 255 letters of two bytes each (510 bytes) is within a limit of 255 and kept whole', $freeAmong([], $wide, 255) === $wide, true);
    $check('[PR8] a cut that ends at a dash leaves none; a number the name ends in is never the counter', [
        $freeAmong([], 'abc-defgh', 4), $freeAmong(['abc-2026'], 'abc-2026', 64), $freeAmong(['abc-2026', 'abc-2026-2'], 'abc-2026', 64),
    ], ['abc', 'abc-2026-2', 'abc-2026-3']);
    $longStem = str_repeat('a', 250);
    $withTail = static fn (array $held, string $name, int $limit): string => FreeName::after(
        name: $name,
        taken: static fn (string $candidate): bool => \in_array($candidate, $held, true),
        limit: $limit,
        inBytes: true,
        tail: '-thumb',
    );
    $check('[PR8] ★ a tail is kept whole: a thumbnail of a 250-character name is its first 244 and -thumb, never the name\'s next free one; taken, the counter goes after the tail', [
        $withTail([$longStem], $longStem, 250), $withTail(['photo-thumb'], 'photo', 250), $withTail([str_repeat('a', 244) . '-thumb'], $longStem, 250),
    ], [str_repeat('a', 244) . '-thumb', 'photo-thumb-2', str_repeat('a', 242) . '-thumb-2']);
} finally {
    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $endRefused = $e->getMessage();
    }

    PageSectionRecords::forget();
}

$check('[T1] the sealed work ended clean: no row of the shop\'s changed and nothing was written outside this process\'s copies', $endRefused, '');

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\npage section records: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
