<?php

/**
 * A PRODUCT'S PAGE DRAWS EACH METHODS BLOCK EXACTLY ONCE, WHEREVER A TEXT HOLDS IT.
 *
 * The product page is drawn through its own view, as a visitor's request draws it: the site's product view and its
 * template, the layouts, the content plugins and the codes. The methods blocks are counted where they stand, as the
 * frames of the layout item.methods (item-payment-methods, item-shipment-methods). A text that holds the whole block,
 * {apayment}, keeps it in its place and the buy box draws it nowhere; with none, the buy box draws it (the owner's
 * decision 1, the ruling Never twice, and its F1 and F2 of the display's review).
 *
 *   [MO1] ★ each holder of {apayment}, on the page: exactly one payment frame, standing in it: none (the buy box), the
 *         description, the short description, a section of the product's own under the product, and one of its own
 *         placed under the price; the shipping frame, which no text holds, exactly once, in the buy box, on every page.
 *   [MO2] ★ the buy form's reload of each page holds the payment frame in the product's container exactly when the page
 *         holds it there (none, the short description, under the price: one; the description, the section under the
 *         product: none), so a variant change never adds a second block, nor takes the only one away.
 *   [MO3] ★ a description whose {apayment} stands inside an HTML comment: the comment keeps the code as typed and the
 *         buy box draws the block, once.
 *   [MO4] no mark of the blocks is left in a page or a reload.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables); the sealed work ended clean: no row of the shop's
 *         changed and nothing was written outside this process's copies (InventoryFixtures::end()).
 *
 * The arms go red when the buy box's place is dropped from the template (no block for none), when the view stops
 * settling the page or its reload stops drawing the sections that hold a block (two blocks across a variant change),
 * and when a text is prepared after the template is drawn (the block in the buy box, not in its text). The codes are
 * drawn by the shop's system plugin, subscribed as a visitor's request subscribes it; without it every block is the
 * buy box's (build 98).
 *
 * Fixtures: a published category, published products of it that do not track stock, priced, their texts in every
 * content language, the product's own sections (ItemSections), a payment and a shipping method of this run, both set
 * to show on the product page and admitted to everyone (OwnMethods: the shop's methods unpublished in the copies, the
 * kit's own two not on the page), no page section (the copies of the page sections emptied of the shop's, so none of
 * its sections can print a block on the page), all written in this process's copies, the work sealed
 * (InventoryFixtures, ProcessSeam::seal()): a statement that would reach a table no copy holds is refused and named.
 * The page draws with a child template of the run's own (SiteTemplate::child()) that holds the component's own product
 * page and methods layouts, so no override of the site's template changes what is counted; its style is the default
 * in this process's copy of the template styles alone, and it is removed when the process ends. Nothing survives the
 * run and no shop stock is read or moved.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/methods-once-page-suite.php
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
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Site\Helper\ContentPrepare;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnMethods.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SiteTemplate.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->createExtensionNamespaceMap();
$app->getLanguage()->load('com_alfa', JPATH_SITE);
MailOff::engage();

// The codes of a text ({apayment}) are drawn by the shop's system plugin on onContentPrepare, which a visitor's request
// subscribes when its application starts (CMSApplication::execute() imports the system plugins): subscribed so here,
// before the work is sealed. Without it no text draws its block and the buy box rightly takes it on every page.
PluginHelper::importPlugin('system', 'alfasync');

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

// The site's default template style, which the layouts draw with (harness SiteTemplate); the run's own child template
// is pinned over it once the work is sealed.
SiteTemplate::pin($app);

$app->loadDocument();
$app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');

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
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
};

echo "A product's page draws each methods block exactly once\n", str_repeat('=', 70), "\n";
$check('fixture: the shop\'s system plugin, which draws the codes of a text, listens as on a visitor\'s request', PluginHelper::isEnabled('system', 'alfasync'), true);

/** Every table's row count, on the second connection (BackgroundTables). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

/**
 * Where each frame of one kind of methods stands in a page, in the page's order: the buy box (buy), the short
 * description (short), the description (description), a section of the product's own (own), else elsewhere; each with
 * whether the product's container holds it (the part a variant change replaces).
 *
 * @return list<string>
 */
$frames = static function (string $html, string $kind): array {
    $dom = new DOMDocument();
    $errors = libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
    libxml_clear_errors();
    libxml_use_internal_errors($errors);
    $xpath = new DOMXPath($dom);
    $where = [];

    foreach ($xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' item-" . $kind . "-methods ')]") ?: [] as $frame) {
        $within = static function (string $ancestor) use ($xpath, $frame): bool {
            $found = $xpath->query('ancestor::' . $ancestor, $frame);

            return $found !== false && $found->length > 0;
        };
        $place = match (true) {
            $within("form[contains(concat(' ', normalize-space(@class), ' '), ' item-buy-form ')]"),
            $within("div[contains(concat(' ', normalize-space(@class), ' '), ' item-catalogue ')]") => 'buy',
            $within("*[contains(concat(' ', normalize-space(@class), ' '), ' item-short-description ')]") => 'short',
            $within("*[@id='section-description']") => 'description',
            $within("*[starts-with(@id, 'section-own-')]") => 'own',
            default => 'elsewhere',
        };
        $where[] = $place . ($within('*[@data-item-id]') ? ' in the container' : '');
    }

    return $where;
};

$before = $census();
$run = bin2hex(random_bytes(3));

// The product page sections' language tables exist before the seal: it refuses a table made under it.
ItemSections::ensureSchema();

// The methods' tables in this process's copies, the shop's methods unpublished there, with a payment and a shipping
// method of the kit's own, which are not on the product page (OwnMethods). Then the fixtures' copies and the seal.
OwnMethods::engage($db,
    payment: ['type' => 'standard', 'name' => 'MO kit payment', 'params' => []],
    shipment: ['type' => 'standard', 'name' => 'MO kit shipment', 'params' => []]);
$fx = new InventoryFixtures(db: $db, token: 'MO' . $run);
// What the sealed work's end finds outside this process's copies (InventoryFixtures::end()), said by [T1].
$endRefused = '';
$fx->begin();

try {
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $tags = MultilingualHelper::getLanguageTags();

    // The page sections the page reads are the suite's alone: the copies of the page sections hold none of the shop's,
    // and the suite makes none (a product's own sections are its own, ItemSections). A section of the shop's that
    // prints {ashipping} on every product stood in for the buy box's block on the demo (build 99).
    $shopSections = \count(PageSectionRecords::published(db: $db));

    foreach ([PageSectionRecords::TABLE, PageSectionRecords::CATEGORIES, PageSectionRecords::EXCLUDED] as $table) {
        $db->setQuery('DELETE FROM ' . $db->quoteName($table))->execute();
    }

    foreach ($tags as $tag) {
        if (MultilingualHelper::hasLanguageTable(tableName: PageSectionRecords::TABLE, langTag: $tag)) {
            $db->setQuery('DELETE FROM ' . $db->quoteName(PageSectionRecords::TABLE . '_' . MultilingualHelper::normaliseTag(tag: $tag)))->execute();
        }
    }

    PageSectionRecords::forget();
    $check('fixture: no page section of the shop\'s can stand on the page, whatever the shop holds (' . $shopSections . ' published there): the page reads none', PageSectionRecords::published(db: $db), []);

    // The page draws with the component's own product page and methods layouts, whatever the site's template overrides:
    // a child template of the run's own holding them (harness SiteTemplate), pinned on the application.
    $own = [
        'html/com_alfa/item/default.php' => 'tmpl/item/default.php',
        'html/layouts/com_alfa/item/methods.php' => 'layouts/item/methods.php',
        'html/layouts/com_alfa/item/sections.php' => 'layouts/item/sections.php',
        'html/layouts/com_alfa/item/section_block.php' => 'layouts/item/section_block.php',
        'html/layouts/com_alfa/common/sections.php' => 'layouts/common/sections.php',
        'html/layouts/com_alfa/common/tabs.php' => 'layouts/common/tabs.php',
        'html/layouts/com_alfa/common/accordion.php' => 'layouts/common/accordion.php',
        'html/layouts/com_alfa/tokens/methods.php' => 'layouts/tokens/methods.php',
        'html/layouts/com_alfa/methods/item.php' => 'layouts/methods/item.php',
    ];
    $files = array_map(static fn (string $file): string => (string) file_get_contents(JPATH_SITE . '/components/com_alfa/' . $file), $own);
    $check('fixture: the component\'s own product page and methods layouts are read', array_keys(array_filter($files, static fn (string $text): bool => $text === '')), []);
    SiteTemplate::child(db: $db, word: 'zmethodsonce', files: $files);
    SiteTemplate::pin($app);

    // A payment and a shipping method of this run, on the product page, admitted to everyone.
    $payment = OwnMethods::payment(['type' => 'standard', 'name' => 'MO payment ' . $run, 'params' => [], 'show_on_product' => 1]);
    $shipment = OwnMethods::shipment(['type' => 'standard', 'name' => 'MO shipping ' . $run, 'params' => [], 'show_on_product' => 1]);
    $check('fixture: a payment and a shipping method of this run were made', $payment > 0 && $shipment > 0, true);

    $category = $fx->category(state: 1);

    /** A published, priced product of the run's category, its texts in every content language. */
    $product = static function (string $short, string $full) use ($fx, $db, $tags, $category): int {
        $itemId = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);
        $fx->price(itemId: $itemId, combinationId: null, value: 10.0);

        foreach ($tags as $tag) {
            $db->setQuery(
                'UPDATE ' . $db->quoteName('#__alfa_items_' . $tag)
                . ' SET ' . $db->quoteName('short_desc') . ' = ' . $db->quote($short) . ', ' . $db->quoteName('full_desc') . ' = ' . $db->quote($full)
                . ' WHERE ' . $db->quoteName('id_item') . ' = ' . $itemId,
            )->execute();
        }

        return $itemId;
    };

    /** A section of the product's own, at a place, its title and its text in every content language. */
    $ownSection = static function (int $itemId, PageSectionPlacement $placement, string $body) use ($db, $tags): void {
        ItemSections::replace($db, $itemId, [[
            'id' => 0,
            ItemSections::REPLACES => 0,
            ItemSections::HIDDEN => 0,
            ItemSections::PLACEMENT => $placement->value,
            'ordering' => 1,
            'title' => array_fill_keys($tags, 'How you pay'),
            'body' => array_fill_keys($tags, $body),
        ]]);
    };

    $holders = [
        'none' => $product('<p>Soft wool.</p>', '<p>Knitted by hand.</p>'),
        'description' => $product('<p>Soft wool.</p>', '<p>Knitted by hand.</p><p>{apayment}</p>'),
        'short description' => $product('<p>Soft wool.</p><p>{apayment}</p>', '<p>Knitted by hand.</p>'),
        'own section' => $product('<p>Soft wool.</p>', '<p>Knitted by hand.</p>'),
        'under the price' => $product('<p>Soft wool.</p>', '<p>Knitted by hand.</p>'),
    ];
    $ownSection($holders['own section'], PageSectionPlacement::Sections, '<p>{apayment}</p>');
    $ownSection($holders['under the price'], PageSectionPlacement::Price, '<p>{apayment}</p>');
    $commented = $product('<p>Soft wool.</p>', '<p>Knitted by hand.</p><!-- <p>{apayment}</p> -->');

    // The visitor: a guest.
    $app->loadIdentity(new User());

    /**
     * The product's page as a visitor's request draws it, or its buy form's reload (tmpl=component): the site's product
     * view, its template and its layouts, in a request of its own (a text is prepared once in a request).
     */
    $draw = static function (int $itemId, bool $reload) use ($app, $factory): string {
        (new ReflectionProperty(ContentPrepare::class, 'prepared'))->setValue(null, []);
        PageSectionRecords::forget();
        $input = $app->getInput();
        $input->set('option', 'com_alfa');
        $input->set('view', 'item');
        $input->set('id', $itemId);
        $input->set('tmpl', $reload ? 'component' : '');
        $model = $factory->createModel('Item', 'Site', ['ignore_request' => true]);
        $model->setState('item.id', $itemId);
        $view = $factory->createView('Item', 'Site', 'Html', ['base_path' => JPATH_SITE . '/components/com_alfa']);
        $view->setModel($model, true);
        $view->setDocument($app->getDocument());
        ob_start();

        try {
            $view->display();
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    };

    $pages = [];
    $reloads = [];

    foreach ($holders + ['commented' => $commented] as $holder => $itemId) {
        try {
            $pages[$holder] = $draw($itemId, false);
            $reloads[$holder] = $draw($itemId, true);
        } catch (\Throwable $e) {
            $pages[$holder] = $reloads[$holder] = '';
            $check('[MO1] the page of ' . $holder . ' is drawn', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
        }
    }

    // [MO1] each holder, on the page.
    $check('[MO1] ★ each holder of {apayment}: exactly one payment frame on the page, standing in it', array_map(
        static fn (string $html): array => $frames($html, 'payment'),
        array_intersect_key($pages, $holders),
    ), [
        'none' => ['buy in the container'],
        'description' => ['description'],
        'short description' => ['short in the container'],
        'own section' => ['own'],
        'under the price' => ['own in the container'],
    ]);
    $check('[MO1] ★ the shipping frame, which no text holds, exactly once, in the buy box, on every page', array_map(
        static fn (string $html): array => $frames($html, 'shipment'),
        array_intersect_key($pages, $holders),
    ), array_fill_keys(array_keys($holders), ['buy in the container']));

    // [MO2] the buy form's reload.
    $inContainer = static fn (string $html): int => \count(array_filter($frames($html, 'payment'), static fn (string $where): bool => str_ends_with($where, ' in the container')));
    $check('[MO2] ★ the reload\'s container holds the payment frame exactly when the page\'s does, so a variant change keeps one block', [
        array_map($inContainer, array_intersect_key($pages, $holders)),
        array_map($inContainer, array_intersect_key($reloads, $holders)),
    ], [
        ['none' => 1, 'description' => 0, 'short description' => 1, 'own section' => 0, 'under the price' => 1],
        ['none' => 1, 'description' => 0, 'short description' => 1, 'own section' => 0, 'under the price' => 1],
    ]);

    // [MO3] a code inside an HTML comment.
    $check('[MO3] ★ a description whose {apayment} stands inside an HTML comment: the comment keeps it as typed, the buy box draws the block, once', [
        $frames($pages['commented'], 'payment'),
        str_contains($pages['commented'], '<!-- <p>{apayment}</p> -->'),
    ], [['buy in the container'], true]);

    // [MO4] no mark is left.
    $check('[MO4] no mark of the blocks is left in a page or a reload', array_keys(array_filter(
        array_merge(array_combine(array_map(static fn (string $holder): string => 'page: ' . $holder, array_keys($pages)), $pages), array_combine(array_map(static fn (string $holder): string => 'reload: ' . $holder, array_keys($reloads)), $reloads)),
        static fn (string $html): bool => str_contains($html, 'data-alfa-methods='),
    )), []);
} catch (\Throwable $e) {
    $check('the run reached its arms', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
} finally {
    $app->loadIdentity(new User());

    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $endRefused = $e->getMessage();
    }
}

$check('[T1] the sealed work ended clean: no row of the shop\'s changed and nothing was written outside this process\'s copies', $endRefused, '');

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\nmethods once on a page: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
