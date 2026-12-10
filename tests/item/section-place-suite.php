<?php

/**
 * A SECTION IS SHOWN AT ITS PLACE, WITHIN ITS DATES, TO THE VISITORS ITS ACCESS LEVEL ADMITS.
 *
 * A section of Product data > Sections names where the product page shows it (#__alfa_page_sections.placement,
 * PageSectionPlacement): with the sections under the product, the default, or one of the places of an informational
 * field, where it is a small block of its title and its content (the layout item.section_block, in that place's slot);
 * its publishing dates (publish_up, publish_down) and the Joomla viewing access level a visitor needs (access). The
 * product page reads the published sections once for a request whatever their dates and levels and picks, for the
 * visitor and the moment, those it shows (PageSectionRecords::forItem()), and names the next moment one of them begins
 * or ends (PageSectionRecords::nextChange()); a page that changes before a copy stored now would expire is kept out of
 * Joomla's page cache (PageCache::wouldServeAt()), and a write of the sections drops the stored pages once it commits.
 * Joomla's page cache stores and serves the pages of visitors who are not logged in only, so a stored page is always a
 * guest's, drawn with a guest's levels.
 *
 *   [SP1] ★ a section saved with a placement keeps it, one saved with none is with the sections under the product; a
 *         new section takes the Global Configuration's default access level; a save is refused, and nothing saved,
 *         for a placement that names no place, an access level the site does not have, or a publishing that finishes
 *         before it starts; a save leaves the drop of the stored pages waiting for its commit, and a rollback
 *         discards it.
 *   [SP2] ★ each placement draws there: the section's block, its title and its content, is in its place's slot and in
 *         no other, the one in the description inside the description section; one with the sections under the
 *         product is among them and in no slot; one placed Not shown automatically is nowhere by itself. The code of
 *         the section placed under the price prints it where a product's text writes it, and it stays under the
 *         price: a section shows by its code whatever its placement.
 *   [SP3] ★ a product's section that replaces a placed section is drawn at that place with its own title and content;
 *         one that hides a placed section leaves its place empty; one of its own is with the sections under the
 *         product; one of its own placed under the price is drawn there, after the page section's place, and is not
 *         among the sections under the product.
 *   [SP4] ★ the dates: a section is shown within them only; the request's read, asked again at a later moment, shows
 *         a section once it has begun and not after it has ended; the page names the next moment a section begins or
 *         ends, and a copy of it stored now is not kept when the page cache would serve it past that moment (a cache
 *         time of 15 minutes and a start in 10), while a moment beyond the cache time is stored as usual.
 *   [SP5] ★ the access level: a section of a level guests do not hold is not on a guest's page, in no slot, and is on
 *         the page of a visitor who holds it, from the same read of the request.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables); the sealed work ended clean: no row of the shop's
 *         changed and nothing was written outside this process's copies (InventoryFixtures::end()).
 *
 * Fixtures: a category, a published product of it with a price, the sections this run saves (each limited to the
 * category) and the product's own section rows; all written in this process's copies, the work sealed
 * (InventoryFixtures, ProcessSeam::seal()): a statement that would reach a table no copy holds is refused and named. A
 * save commits there, and the drop of the stored pages it leaves waiting runs then, as the shop's own save runs it;
 * [SP1] proves the wait inside a transaction of its own over the copies, rolled back with the drop. The language tables
 * of the sections and of the products' sections are made before the seal, which refuses a table made under it. Nothing
 * survives the run and no shop stock is read or moved.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/section-place-suite.php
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

use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Alfa\Component\Alfa\Site\Helper\PageCache;
use Alfa\Component\Alfa\Site\Helper\PageProduct;
use Alfa\Component\Alfa\Site\Helper\PageSections;
use Alfa\Component\Alfa\Site\Helper\Surface;
use Alfa\Component\Alfa\Site\Service\Content\TextVariables;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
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
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

// The product page's layouts ask an administrator application for its template; a suite runs from the site docroot,
// where the admin's template is out of reach, so an installed template is pinned, as the field placement suite does.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

$app->loadDocument();

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$oracle = BackgroundTables::second();

// An identity, as an administrator page has one: a Super User of the run's own, who saves the sections.
$runSuperUser = OwnShop::superUser($db, 'section-place');
$app->loadIdentity($container->get(UserFactoryInterface::class)->loadUserById($runSuperUser));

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

echo "A section is shown at its place, within its dates, to the visitors its access level admits\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

// The language tables first, before the seal: it refuses a table made under it.
MultilingualHelper::ensureLangSchema(tableName: PageSectionRecords::TABLE, primaryColumnName: PageSectionRecords::LANG_PK, fields: PageSectionRecords::TEXTS);
ItemSections::ensureSchema();

// The page cache's time, as the Global Configuration of the run says it, for this request only.
$app->set('cachetime', 15);

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'SP' . $run, superUserId: $runSuperUser);
// Every content language gets the texts, so the page shows them in whichever the request reads, whatever the shop's
// choice for a text that is not translated.
$tags = MultilingualHelper::getLanguageTags();
$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$view = (string) file_get_contents(JPATH_SITE . '/components/com_alfa/src/View/Item/HtmlView.php');

// The visitors: a guest, with the levels Joomla gives a visitor who is not logged in, and a member, who holds besides
// them a level guests do not hold.
$guestLevels = array_values(array_map('intval', Access::getAuthorisedViewLevels(0)));
$restricted = (int) $db->setQuery(
    'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__viewlevels')
    . ' WHERE ' . $db->quoteName('id') . ' NOT IN (' . implode(', ', $guestLevels ?: [0]) . ') ORDER BY ' . $db->quoteName('id'),
    0,
    1,
)->loadResult();
$memberLevels = [...$guestLevels, $restricted];

/** A visitor holding these access levels. */
$visitor = static function (array $levels): User {
    $user = new User();
    (new \ReflectionProperty(User::class, '_authLevels'))->setValue($user, $levels);

    return $user;
};

// What the sealed work's end finds outside this process's copies (InventoryFixtures::end()), said by [T1].
$endRefused = '';
$fx->begin();

try {
    $category = $fx->category(state: 1);
    $itemId = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);
    $fx->price(itemId: $itemId, combinationId: null, value: 10.0);

    /** Save a section as the screen does, limited to the run's category; the id saved, or the refusal. */
    $save = static function (array $data) use ($factory, $category): array {
        $model = $factory->createModel('Pagesection', 'Administrator', ['ignore_request' => true]);
        $saved = $model->save($data + ['id' => 0, 'state' => 1, 'categories' => [$category]]);

        return ['saved' => (bool) $saved, 'id' => $saved ? (int) $model->getState('pagesection.id') : 0, 'error' => $saved ? '' : (string) $model->getError()];
    };

    /** A text section of this run, Public unless said, its key and its title and body in every content language made from the name. */
    $text = static function (string $name, array $more = []) use ($tags, $run): array {
        $data = $more + ['section_key' => 'sp-' . $name . '-' . $run, 'access' => 1];

        foreach ($tags as $tag) {
            $data['title_' . $tag] = 'SP ' . $name . ' ' . $run;
            $data['body_' . $tag] = '<p>Body ' . $name . ' ' . $run . '</p>';
        }

        return $data;
    };

    /** A stored column of a section. */
    $column = static fn (int $id, string $name): mixed => $db->setQuery(
        'SELECT ' . $db->quoteName($name) . ' FROM ' . $db->quoteName(PageSectionRecords::TABLE) . ' WHERE ' . $db->quoteName('id') . ' = ' . $id,
    )->loadResult();

    $count = static fn (): int => (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName(PageSectionRecords::TABLE))->loadResult();

    /** The product's page as the visitor is shown it: the item read for the visitor, the blocks added as the view adds them. */
    $page = static function (User $who) use ($factory, $itemId): object {
        PageSectionRecords::forget();
        $model = $factory->createModel('Item', 'Site', ['ignore_request' => true]);
        $model->setCurrentUser($who);
        $item = $model->getItem($itemId);
        PageSections::contribute($item);

        return $item;
    };

    /** The places of a page a section's element (section-<its number>) is drawn at: the slots that hold it, and sections for the sections under the product. */
    $whereIs = static function (object $item, string $key): array {
        $at = [];

        foreach (PageSectionPlacement::cases() as $placement) {
            $surface = $placement->surface();

            if ($surface !== null && str_contains(Surface::render($item, $surface), 'id="section-' . $key . '"')) {
                $at[] = $surface->value;
            }
        }

        if (\in_array($key, array_column(PageSections::collect($item), 'key'), true)) {
            $at[] = PageSectionPlacement::Sections->value;
        }

        return $at;
    };

    // [SP1] the record.
    check('[SP1] fixture: no drop of the stored pages waits before a section is saved', PostCommit::waiting(db: $db, label: PageSectionRecords::STORED_PAGES_DROPPED), false);

    $placed = [];

    foreach (PageSectionPlacement::cases() as $placement) {
        $placed[$placement->value] = $save($text($placement->value, ['placement' => $placement->value]));
    }

    $unplaced = $save($text('unplaced'));
    $unleveled = $save(array_diff_key($text('unleveled'), ['access' => true]));
    check('[SP1] fixture: a section of each placement was saved, and two with none and with no access level given', array_map(
        static fn (array $saved): string => $saved['error'],
        $placed + ['unplaced' => $unplaced, 'unleveled' => $unleveled],
    ), array_fill_keys([...array_keys($placed), 'unplaced', 'unleveled'], ''));
    check('[SP1] ★ each keeps its placement; one saved with none is with the sections under the product', [
        array_map(static fn (array $saved): string => (string) $column($saved['id'], 'placement'), $placed),
        (string) $column($unplaced['id'], 'placement'),
    ], [array_combine(array_keys($placed), array_keys($placed)), 'sections']);
    check('[SP1] ★ a new section saved with no access level takes the Global Configuration\'s default level, and has no dates', [
        (int) $column($unleveled['id'], 'access'),
        $column($unleveled['id'], 'publish_up'),
        $column($unleveled['id'], 'publish_down'),
    ], [(int) $app->get('access'), null, null]);

    // The drop waits for the commit of the transaction a save is part of. The saves above, with none open, committed at
    // once in the copies, and their drop ran then, as the shop's own save runs it. One more section is saved inside a
    // transaction of this arm's own over the copies, closed as the product closes a level
    // (TransactionState::rollBackLevel()): rolled back with the drop it left waiting, which is what is proven.
    $db->transactionStart(true);

    try {
        $waited = $save($text('waiting'));
        $dropWaits = PostCommit::waiting(db: $db, label: PageSectionRecords::STORED_PAGES_DROPPED);
    } finally {
        TransactionState::rollBackLevel($db);
        PageSectionRecords::forget();
    }

    check('[SP1] ★ a save leaves the drop of the stored pages waiting for its commit, and a rollback discards it', [
        $waited['saved'], $dropWaits, PostCommit::waiting(db: $db, label: PageSectionRecords::STORED_PAGES_DROPPED),
    ], [true, true, false]);

    $sections = $count();
    $noLevel = 1 + (int) $db->setQuery('SELECT MAX(' . $db->quoteName('id') . ') FROM ' . $db->quoteName('#__viewlevels'))->loadResult();
    $refused = [
        'placement' => $save($text('sideways', ['placement' => 'sideways'])),
        'access' => $save($text('nolevel', ['access' => $noLevel])),
        'period' => $save($text('backwards', ['publish_up' => gmdate('Y-m-d H:i:s', time() + 7200), 'publish_down' => gmdate('Y-m-d H:i:s', time() + 3600)])),
    ];
    check('[SP1] ★ a placement that names no place, an access level the site does not have and a publishing that finishes before it starts are refused', array_map(
        static fn (array $saved): array => [$saved['saved'], $saved['error'] !== ''],
        $refused,
    ), ['placement' => [false, true], 'access' => [false, true], 'period' => [false, true]]);
    check('[SP1] nothing was saved by a refusal', $count(), $sections);

    // [SP2] each placement draws there.
    $guest = $visitor($guestLevels);
    $item = $page($guest);
    $expected = [];
    $drawn = [];

    foreach ($placed as $value => $saved) {
        // Placed Not shown automatically: nowhere by itself, only where a text writes its code.
        $expected[$value] = PageSectionPlacement::from($value)->drawnByItself() ? [$value] : [];
        $drawn[$value] = $whereIs($item, (string) $saved['id']);
    }

    $expected['unplaced'] = ['sections'];
    $drawn['unplaced'] = $whereIs($item, (string) $unplaced['id']);
    check('[SP2] ★ each section is drawn at its place and at no other; with the sections under the product, among them and in no slot; placed Not shown automatically, nowhere', $drawn, $expected);

    $price = Surface::render($item, ItemSurface::Price);
    check('[SP2] ★ under the price, the block holds the section\'s title and its content', [
        str_contains($price, '<section class="section-block" id="section-' . $placed['price']['id'] . '"'),
        str_contains($price, 'SP price ' . $run),
        str_contains($price, 'Body price ' . $run),
    ], [true, true, true]);

    $byKey = array_column(PageSections::collect($item), null, 'key');
    check('[SP2] the section placed in the description is drawn inside the description section', str_contains((string) ($byKey[PageSections::DESCRIPTION]['body'] ?? ''), 'id="section-' . $placed['full-description']['id'] . '"'), true);

    // A section placed under the price, written by its code in a product's text: shown there too.
    $priceCode = TextTokens::sectionCode(section: (int) $placed['price']['id']);
    $pageProduct = PageProduct::get();
    PageProduct::set($item);

    try {
        $coded = TextVariables::prepare(text: '<p>' . $priceCode . '</p>', context: 'com_alfa.item');
    } finally {
        PageProduct::set($pageProduct);
    }

    check('[SP2] ★ the code of the section placed under the price prints it where a text writes it, and it stays under the price', [
        ($priceToken = TextTokens::of(text: $priceCode, names: [TextTokens::SECTION])[0] ?? null) !== null && PageSections::forCode(item: $item, token: $priceToken) !== null,
        str_contains($coded, 'id="section-' . $placed['price']['id'] . '"') && str_contains($coded, 'Body price ' . $run),
        str_contains(Surface::render($item, ItemSurface::Price), 'id="section-' . $placed['price']['id'] . '"'),
    ], [true, true, true]);

    // [SP3] the product's own sections.
    ItemSections::replace(db: $db, itemId: $itemId, rows: ItemSections::posted([
        ['id' => 0, 'page_section_id' => $placed['price']['id'], 'title' => array_fill_keys($tags, 'SP our note ' . $run), 'body' => array_fill_keys($tags, '<p>SP our body ' . $run . '</p>')],
        ['id' => 0, 'page_section_id' => $placed['title']['id'], 'hidden' => 1],
        ['id' => 0, 'page_section_id' => 0, 'title' => array_fill_keys($tags, 'SP story ' . $run), 'body' => array_fill_keys($tags, '<p>SP made here ' . $run . '</p>')],
        ['id' => 0, 'page_section_id' => 0, 'placement' => 'price', 'title' => array_fill_keys($tags, 'SP gift wrapping ' . $run), 'body' => array_fill_keys($tags, '<p>SP wrapped for free ' . $run . '</p>')],
    ]));
    $giftId = (int) $db->setQuery(
        $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName(ItemSections::TABLE))
            ->where($db->quoteName('item_id') . ' = ' . (int) $itemId)
            ->where($db->quoteName(ItemSections::PLACEMENT) . ' = ' . $db->quote('price')),
    )->loadResult();
    $item = $page($guest);
    $price = Surface::render($item, ItemSurface::Price);
    $collected = PageSections::collect($item);
    check('[SP3] ★ a product\'s section that replaces the section under the price is drawn there, with its own title and content', [
        str_contains($price, 'id="section-' . $placed['price']['id'] . '"'),
        str_contains($price, 'SP our note ' . $run),
        str_contains($price, 'SP our body ' . $run),
        str_contains($price, 'Body price ' . $run),
    ], [true, true, true, false]);
    check('[SP3] ★ one that hides the section under the title leaves that place empty of it', $whereIs($item, (string) $placed['title']['id']), []);
    $ownTitles = array_column(array_filter($collected, static fn (array $section): bool => str_starts_with($section['key'], 'own-')), 'title');
    check('[SP3] one of its own is with the sections under the product', \in_array('SP story ' . $run, $ownTitles, true), true);
    $giftAt = strpos($price, 'id="section-own-' . $giftId . '"');
    $replacedAt = strpos($price, 'id="section-' . $placed['price']['id'] . '"');
    check('[SP3] ★ one of its own placed under the price is drawn there, after the page section\'s place, its title and content, and not under the product', [
        $giftId > 0,
        $giftAt !== false && $replacedAt !== false && $giftAt > $replacedAt,
        str_contains($price, 'SP gift wrapping ' . $run),
        str_contains($price, 'SP wrapped for free ' . $run),
        $whereIs($item, 'own-' . $giftId),
    ], [true, true, true, true, ['price']]);
    ItemSections::replace(db: $db, itemId: $itemId, rows: []);

    // [SP4] the dates.
    $at = static fn (int $seconds): string => gmdate('Y-m-d H:i:s', time() + $seconds);
    $later = $save($text('later', ['publish_up' => $at(600)]));
    $ended = $save($text('ended', ['publish_down' => $at(-3600)]));
    $window = $save($text('window', ['publish_up' => $at(-3600), 'publish_down' => $at(1200)]));
    check('[SP4] fixture: three dated sections were saved', [$later['error'], $ended['error'], $window['error']], ['', '', '']);

    $mine = static fn (array $sections): array => array_values(array_intersect(
        array_column($sections, 'key'),
        ['sp-later-' . $run, 'sp-ended-' . $run, 'sp-window-' . $run],
    ));
    $item = $page($guest);
    check('[SP4] ★ within its dates a section is on the page; before its start or after its end it is not', $mine((array) $item->pageSections), ['sp-window-' . $run]);
    check('[SP4] ★ the request\'s read, asked again after a start, shows that section; after an end, leaves that one out', [
        $mine(PageSectionRecords::forItem(db: $db, categoryIds: [$category], levels: $guestLevels, now: $at(700))),
        $mine(PageSectionRecords::forItem(db: $db, categoryIds: [$category], levels: $guestLevels, now: $at(1300))),
    ], [['sp-later-' . $run, 'sp-window-' . $run], ['sp-later-' . $run]]);

    $ours = array_values(array_filter(PageSectionRecords::published(db: $db), static fn (array $section): bool => $mine([$section]) !== []));
    $start = (string) $column($later['id'], 'publish_up');
    check('[SP4] ★ the page names the next moment a section of it begins or ends: the start in 10 minutes, the earliest of the run\'s', [
        PageSectionRecords::nextChangeOf(sections: $ours, categoryIds: [$category], levels: $guestLevels, now: $at(0)),
        $item->pageSectionsChangeAt !== null && $item->pageSectionsChangeAt <= $start,
    ], [$start, true]);
    check('[SP4] ★ a copy of the page stored now is not kept: with a cache time of 15 minutes the page cache would serve it after the start', PageCache::wouldServeAt(moment: $item->pageSectionsChangeAt), true);
    check('[SP4] ★ the product view keeps such a page out of the page cache', (bool) preg_match(
        '/if \(PageCache::wouldServeAt\(moment: \$this->item->pageSectionsChangeAt \?\? null\)\) \{\s*PageCache::excludeResponse\(\);/',
        $view,
    ), true);
    check('[SP4] a moment beyond the cache time, or none, stores the page as usual', [PageCache::wouldServeAt(moment: $at(2 * 86400)), PageCache::wouldServeAt(moment: null)], [false, false]);
    $app->set('cachetime', 5);
    check('[SP4] the cache time is the Global Configuration\'s: with 5 minutes a copy stored now expires before the start in 10', PageCache::wouldServeAt(moment: $start), false);
    $app->set('cachetime', 15);

    // [SP5] the access level.
    check('[SP5] fixture: the site has a level guests do not hold', $restricted > 0, true);
    $members = $save($text('members', ['placement' => PageSectionPlacement::Title->value, 'access' => $restricted]));
    check('[SP5] fixture: a section of that level, under the title, was saved', $members['error'], '');

    $guestPage = $page($guest);
    $memberPage = $page($visitor($memberLevels));
    check('[SP5] ★ a guest is not shown it, in no place; a visitor who holds the level is shown it under the title', [
        \in_array('sp-members-' . $run, array_column((array) $guestPage->pageSections, 'key'), true),
        $whereIs($guestPage, (string) $members['id']),
        \in_array('sp-members-' . $run, array_column((array) $memberPage->pageSections, 'key'), true),
        $whereIs($memberPage, (string) $members['id']),
    ], [false, [], true, [ItemSurface::Title->value]]);
    check('[SP5] ★ the request\'s read holds it for every visitor; what it gives a guest leaves it out', [
        \in_array('sp-members-' . $run, array_column(PageSectionRecords::published(db: $db), 'key'), true),
        \in_array('sp-members-' . $run, array_column(PageSectionRecords::forItem(db: $db, categoryIds: [$category], levels: $guestLevels), 'key'), true),
    ], [true, false]);
} finally {
    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $endRefused = $e->getMessage();
    }

    PageSectionRecords::forget();
}

check('[T1] the sealed work ended clean: no row of the shop\'s changed and nothing was written outside this process\'s copies', $endRefused, '');

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\nsection place: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
