<?php

/**
 * WHEN A TRANSLATION IS MISSING IN A TEXT: THE DEFAULT LANGUAGE'S TEXT, OR NOTHING.
 *
 * Options > General > Languages, "When a translation is missing in a text" (missing_text_translation): with "Show the
 * default language's text" (the default) a storefront page in a language a text was not translated into shows the text
 * of the shop's default language, as before; with "Leave it empty" it shows nothing there. It applies to the content
 * texts (MultilingualHelper::CONTENT_TEXTS: the descriptions and meta descriptions of products, of their variants, of
 * categories and of manufacturers, the bodies of a product's own page sections) and to a product's own labels, in the
 * read path: the storefront's models, the listing and the modules read through it. Names and titles always fall back.
 * The administrator and the REST API read each text as before, whatever the Option says.
 *
 *   [MT1] ★ "Show the default language's text": in the other language, the product's description, short description
 *         and meta description (product page and listing), its own section on the product page (title and body, as
 *         PageSections draws it) and the category's description show the default language's text; a text translated
 *         into the other language shows its own.
 *   [MT2] ★ "Leave it empty": the same reads show nothing where the other language has no text, and still show a text
 *         translated into it; the product's name and the category's name still show the default language's; its own
 *         section, whose body the other language lacks, is not on the page (a title over nothing is not drawn); the
 *         default language's own page is unchanged; a product's own label without a text in the other
 *         language shows nothing, a shop's label with the same name map still shows the default language's; the
 *         batch read (getRecordsByIds) and the single read (getTranslatedValue) follow it too.
 *   [MT3] ★ not the storefront: under the administrator application, and under the REST API's when it can be built
 *         here, a missing translation still reads the default language's text with "Leave it empty".
 *   [MT4] the Option: config.xml declares it with its two values and the default, and an installation writes the
 *         default (ComponentOptions::defaults(), read from the form).
 *   [MT6] ★ the administrator's boxes: a box left empty in the other language shows faintly (its placeholder) what a
 *         visitor of that language reads, the default language's text: the product's name always; its meta
 *         description, a content text, with "Show the default language's text" and not with "Leave it empty"; a
 *         product's own label (a content text kept as a {language: text} map) the same; the default language's box
 *         and a box that holds a text show none, and the boxes hold only what is stored.
 *   [MT7] ★ a save never writes the fallback: the product's texts saved through the one writer every form uses
 *         (MultilingualHelper::saveMultilingualData()), the other language posted empty, keep it empty there and
 *         change the default language's alone; the storefront then reads the new default text in the other language.
 *   [MT5] ★ the stored guest pages: a write of the Options that changes the Option drops the pages Joomla's page cache
 *         stored (ComponentOptions::followStoredPages(), the rule every write of the Options asks), as a change of
 *         Online sales does; a write that leaves it as it was, or writes the default where none was stored, keeps
 *         them. The arm stores a page of its own in the page cache and reads whether it is still there; a change drops
 *         the site's stored guest pages too, which are stored again on the next visits.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables); the sealed work ended clean: no row of the shop's
 *         changed and nothing was written outside this process's copies (InventoryFixtures::end()).
 *
 * Fixtures: one published category and one published product with a price, its texts written in the default language
 * and partly in a second content language, and one page section of its own; all written in this process's copies, the
 * work sealed (InventoryFixtures, ProcessSeam::seal()): a statement that would reach a table no copy holds is refused
 * and named. The Option is set on the component's parameters in this process only and put back. The site needs two
 * published content languages; with one it says so and stops.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/content/missing-translation-suite.php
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
use Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions;
use Alfa\Component\Alfa\Site\Helper\PageProduct;
use Alfa\Component\Alfa\Site\Helper\PageSections;
use Alfa\Component\Alfa\Site\Service\Catalog\Label;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Application\ApiApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->createExtensionNamespaceMap();
$app->loadDocument();
$app->getLanguage()->load('com_alfa', JPATH_SITE);

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$oracle = BackgroundTables::second();

// The default content language and a second one with the language tables the arms write.
$default = MultilingualHelper::getDefaultLanguageTag();
$other = '';

foreach (array_keys(LanguageHelper::getLanguages('lang_code') ?: []) as $code) {
    $tag = MultilingualHelper::normaliseTag(tag: (string) $code);

    if ($tag !== $default
        && MultilingualHelper::hasLanguageTable(tableName: '#__alfa_items', langTag: $tag)
        && MultilingualHelper::hasLanguageTable(tableName: '#__alfa_categories', langTag: $tag)) {
        $other = $tag;

        break;
    }
}

if ($other === '') {
    fwrite(STDERR, "This site has one content language with Alfa Commerce's language tables; the suite needs two.\n");
    exit(2);
}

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

echo "When a translation is missing in a text ({$default} is the default language, {$other} the other)\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection (BackgroundTables). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

/** Write one record's texts in one language table. */
$writeTexts = static function (string $base, string $key, int $id, string $tag, array $texts) use ($db): void {
    $sets = [];

    foreach ($texts as $column => $value) {
        $sets[] = $db->quoteName($column) . ' = ' . $db->quote($value);
    }

    $db->setQuery(
        'UPDATE ' . $db->quoteName($base . '_' . $tag) . ' SET ' . implode(', ', $sets)
        . ' WHERE ' . $db->quoteName($key) . ' = ' . $id,
    )->execute();
};

// The product page section's language tables exist before the seal: it refuses a table made under it.
ItemSections::ensureSchema();

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'MT' . $run);
// What the sealed work's end finds outside this process's copies (InventoryFixtures::end()), said by [T1].
$endRefused = '';
$fx->begin();
// The run's own Super User, made by begin() in this process's copies now that the work is sealed.
$runSuperUser = $fx->operator();

// The Options the run sets in memory are set on the component's record as the copies left it: making them reads the
// component's settings anew from the copy of the extensions (ProcessSeam), and a record taken before is no longer the
// one the product reads (build 88).
$params = ComponentHelper::getParams('com_alfa');
$stored = $params->get(MultilingualHelper::MISSING_TEXT_OPTION);
$setOption = static function (string $value) use ($params): void {
    $params->set(MultilingualHelper::MISSING_TEXT_OPTION, $value);
};

try {
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $category = $fx->category(state: 1);
    $itemId = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);
    $fx->price(itemId: $itemId, combinationId: null, value: 10.0);

    $mainName = (string) $db->setQuery(
        'SELECT ' . $db->quoteName('name') . ' FROM ' . $db->quoteName('#__alfa_items_' . $default) . ' WHERE ' . $db->quoteName('id_item') . ' = ' . $itemId,
    )->loadResult();
    $categoryName = (string) $db->setQuery(
        'SELECT ' . $db->quoteName('name') . ' FROM ' . $db->quoteName('#__alfa_categories_' . $default) . ' WHERE ' . $db->quoteName('id_category') . ' = ' . $category,
    )->loadResult();

    // The default language has every text; the other has its short description only, and no name.
    $writeTexts('#__alfa_items', 'id_item', $itemId, $default, ['short_desc' => '<p>Main short</p>', 'full_desc' => '<p>Main full</p>', 'meta_desc' => 'Main meta']);
    $writeTexts('#__alfa_items', 'id_item', $itemId, $other, ['name' => '', 'short_desc' => '<p>Other short</p>', 'full_desc' => '', 'meta_desc' => '']);
    $writeTexts('#__alfa_categories', 'id_category', $category, $default, ['desc' => '<p>Main category</p>', 'meta_desc' => 'Main category meta']);
    $writeTexts('#__alfa_categories', 'id_category', $category, $other, ['name' => '', 'desc' => '', 'meta_desc' => '']);

    // One page section of the product's own, through the product save's own writer: a title and a body in the default
    // language, nothing in the other.
    ItemSections::replace($db, $itemId, [[
        'id' => 0,
        ItemSections::REPLACES => 0,
        ItemSections::HIDDEN => 0,
        // A section of its own, in the place a section takes with no place given: under the product.
        ItemSections::PLACEMENT => PageSectionPlacement::Sections->value,
        'ordering' => 5,
        'title' => [$default => 'Main title', $other => ''],
        'body' => [$default => '<p>Main body</p>', $other => ''],
    ]]);

    /** Everything the storefront reads, in the other language. */
    $read = static function (string $tag) use ($factory, $itemId, $category): array {
        MultilingualHelper::setContentLanguage($tag);

        try {
            $page = $factory->createModel('Item', 'Site', ['ignore_request' => true])->getItem($itemId);

            $listing = $factory->createModel('Items', 'Site', ['ignore_request' => true]);
            $listing->setState('filter.id', [$itemId]);
            $listing->setState('plugin.layouts', false);
            $listing->setState('list.media', false);
            $listing->setState('list.price', false);
            $listing->setState('list.limit', 0);
            $listing->setState('list.start', 0);
            $card = ($listing->getItems() ?: [null])[0];

            $categoryRow = $factory->createModel('Category', 'Site', ['ignore_request' => true])->getItem($category);

            // The product's own section as its page draws it: the page names the product its texts speak of first.
            PageProduct::set($page);

            try {
                $own = array_values(array_filter(PageSections::collect($page), static fn (array $drawn): bool => $drawn['source'] === 'product'));
            } finally {
                PageProduct::set(null);
            }

            return [
                'name' => (string) ($page->name ?? ''),
                'short' => (string) ($page->short_desc ?? ''),
                'full' => (string) ($page->full_desc ?? ''),
                'meta' => (string) ($page->meta_desc ?? ''),
                'card' => \is_object($card) ? (string) ($card->short_desc ?? '') : null,
                'section_title' => (string) ($own[0]['title'] ?? ''),
                'section_body' => (string) ($own[0]['body'] ?? ''),
                'category_name' => \is_object($categoryRow) ? (string) ($categoryRow->name ?? '') : null,
                'category_desc' => \is_object($categoryRow) ? (string) ($categoryRow->desc ?? '') : null,
                'category_meta' => \is_object($categoryRow) ? (string) ($categoryRow->meta_desc ?? '') : null,
            ];
        } finally {
            MultilingualHelper::setContentLanguage(null);
        }
    };

    // [MT1] The default: the default language's text.
    $setOption(MultilingualHelper::MISSING_TEXT_DEFAULT);
    $check('[MT1] ★ with "Show the default language\'s text", the other language shows the default language\'s texts, and its own where it has one', $read($other), [
        'name' => $mainName,
        'short' => '<p>Other short</p>',
        'full' => '<p>Main full</p>',
        'meta' => 'Main meta',
        'card' => '<p>Other short</p>',
        'section_title' => 'Main title',
        'section_body' => '<p>Main body</p>',
        'category_name' => $categoryName,
        'category_desc' => '<p>Main category</p>',
        'category_meta' => 'Main category meta',
    ]);

    // [MT2] Leave it empty.
    $setOption(MultilingualHelper::MISSING_TEXT_EMPTY);
    $check('[MT2] ★ with "Leave it empty", a text the other language lacks shows nothing; names still fall back; its own text shows; the section with no body there is not on the page', $read($other), [
        'name' => $mainName,
        'short' => '<p>Other short</p>',
        'full' => '',
        'meta' => '',
        'card' => '<p>Other short</p>',
        'section_title' => '',
        'section_body' => '',
        'category_name' => $categoryName,
        'category_desc' => '',
        'category_meta' => '',
    ]);
    $check('[MT2] the default language\'s own page is unchanged', $read($default), [
        'name' => $mainName,
        'short' => '<p>Main short</p>',
        'full' => '<p>Main full</p>',
        'meta' => 'Main meta',
        'card' => '<p>Main short</p>',
        'section_title' => 'Main title',
        'section_body' => '<p>Main body</p>',
        'category_name' => $categoryName,
        'category_desc' => '<p>Main category</p>',
        'category_meta' => 'Main category meta',
    ]);

    MultilingualHelper::setContentLanguage($other);

    try {
        $names = [$default => 'Main label', $other => ''];
        $own = Label::fromSettings(key: 'custom-1', kind: Label::KIND_CUSTOM, settings: ['name' => $names]);
        $shop = Label::fromSettings(key: '1', kind: Label::KIND_PREDEFINED, settings: ['name' => $names]);
        $check('[MT2] ★ a product\'s own label without a text in the other language shows nothing; a shop\'s label falls back', [$own->name, $own->shownOn(true), $shop->name], ['', false, 'Main label']);
        $check('[MT2] a product\'s own label given as one text, not by language, shows it in every language', Label::fromSettings(key: 'custom-2', kind: Label::KIND_CUSTOM, settings: ['name' => 'One text'])->name, 'One text');

        $batch = MultilingualHelper::getRecordsByIds(
            db: $db,
            ids: [$category],
            table: '#__alfa_categories',
            langTableBase: '#__alfa_categories',
            langPrimaryColumn: 'id_category',
            langFields: ['name', 'desc'],
        )[$category] ?? [];
        $check('[MT2] the batch read follows it: the description nothing, the name the default language\'s', [(string) ($batch['name'] ?? ''), (string) ($batch['desc'] ?? '')], [$categoryName, '']);

        $single = static fn (string $field): string => MultilingualHelper::getTranslatedValue(id: $itemId, tableName: '#__alfa_items', primaryColumnName: 'id_item', field: $field);
        $check('[MT2] the single read follows it: the description nothing, the name the default language\'s', [$single('name'), $single('full_desc')], [$mainName, '']);

        // [MT3] Not the storefront.
        $elsewhere = [];

        foreach (['administrator' => AdministratorApplication::class, 'api' => ApiApplication::class] as $client => $class) {
            try {
                $built = $container->get($class);
            } catch (\Throwable $e) {
                echo "  note the {$client} application cannot be built here (" . $e->getMessage() . "); its arm is not run\n";

                continue;
            }

            Factory::$application = $built;

            try {
                $elsewhere[$client] = [MultilingualHelper::contentTextFallsBack(), $single('full_desc')];
            } finally {
                Factory::$application = $app;
            }
        }

        $check('[MT3] ★ under the administrator application a missing translation reads the default language\'s text', $elsewhere['administrator'] ?? null, [true, '<p>Main full</p>']);

        if (isset($elsewhere['api'])) {
            $check('[MT3] ★ under the REST API\'s application too', $elsewhere['api'], [true, '<p>Main full</p>']);
        }

        $check('[MT3] back on the storefront, the Option applies again', MultilingualHelper::contentTextFallsBack(), false);
    } finally {
        MultilingualHelper::setContentLanguage(null);
    }

    // [MT6] The administrator's boxes, rendered by the field the forms use: the stored product's name and meta
    // description by their own names, and a product's own label from its {language: text} map. Each language's
    // input: what it holds, its placeholder, and whether it is the default's box or one that shows the default's text.
    $boxes = static function (string $field, string $xml, array $data) use ($default, $other): array {
        $form = new Form('mt6.' . bin2hex(random_bytes(4)));
        $form->load('<form addfieldprefix="Alfa\\Component\\Alfa\\Administrator\\Field"><field name="id" type="hidden"/>' . $xml . '</form>');
        $form->bind($data);
        $html = (string) $form->getInput($field);
        $out = [];

        foreach ([$default, $other] as $tag) {
            if (!preg_match('~<input([^>]*id="[^"]*_' . preg_quote($tag, '~') . '"[^>]*)/?>~', $html, $input)) {
                $out[$tag] = ['missing' => true];

                continue;
            }

            preg_match('~\\svalue="([^"]*)"~', $input[1], $value);
            preg_match('~\\splaceholder="([^"]*)"~', $input[1], $placeholder);
            $out[$tag] = [
                'value' => html_entity_decode($value[1] ?? '', ENT_QUOTES, 'UTF-8'),
                'placeholder' => isset($placeholder[1]) ? html_entity_decode($placeholder[1], ENT_QUOTES, 'UTF-8') : null,
                'marked' => str_contains($input[1], 'data-ml-default') ? 'default' : (str_contains($input[1], 'data-ml-fallback') ? 'fallback' : ''),
            ];
        }

        return $out;
    };
    $renderField = static fn (string $field): array => $boxes(
        $field,
        '<field name="' . $field . '" type="MultilingualText" multilingual_table="#__alfa_items" multilingual_pk="id_item"/>',
        ['id' => $itemId],
    );
    $labelBoxes = static fn (): array => $boxes('own_label', '<field name="own_label" type="MultilingualText" content_text="true"/>', ['own_label' => [$default => 'Main label', $other => '']]);

    $setOption(MultilingualHelper::MISSING_TEXT_DEFAULT);
    $shown = ['name' => $renderField('name'), 'meta' => $renderField('meta_desc'), 'label' => $labelBoxes()];
    $setOption(MultilingualHelper::MISSING_TEXT_EMPTY);
    $empty = ['name' => $renderField('name'), 'meta' => $renderField('meta_desc'), 'label' => $labelBoxes()];
    $own = static fn (string $value, ?string $placeholder, string $marked): array => ['value' => $value, 'placeholder' => $placeholder, 'marked' => $marked];

    $check('[MT6] ★ with "Show the default language\'s text", the other language\'s empty boxes show the default language\'s text faintly: the name, the meta description, a product\'s own label', $shown, [
        'name' => [$default => $own($mainName, null, 'default'), $other => $own('', $mainName, 'fallback')],
        'meta' => [$default => $own('Main meta', null, 'default'), $other => $own('', 'Main meta', 'fallback')],
        'label' => [$default => $own('Main label', null, 'default'), $other => $own('', 'Main label', 'fallback')],
    ]);
    $check('[MT6] ★ with "Leave it empty", the name still shows it, the meta description and the own label show none', $empty, [
        'name' => [$default => $own($mainName, null, 'default'), $other => $own('', $mainName, 'fallback')],
        'meta' => [$default => $own('Main meta', null, 'default'), $other => $own('', null, '')],
        'label' => [$default => $own('Main label', null, 'default'), $other => $own('', null, '')],
    ]);
    $setOption(MultilingualHelper::MISSING_TEXT_DEFAULT);

    // [MT7] A save never writes the fallback.
    $storedText = static fn (string $tag, string $column): ?string => ($text = $db->setQuery(
        'SELECT ' . $db->quoteName($column) . ' FROM ' . $db->quoteName('#__alfa_items_' . $tag) . ' WHERE ' . $db->quoteName('id_item') . ' = ' . $itemId,
    )->loadResult()) === null ? null : (string) $text;
    MultilingualHelper::saveMultilingualData(
        currentId: $itemId,
        primaryColumnName: 'id_item',
        tableName: '#__alfa_items',
        data: [
            'name_' . $default => $mainName . ' renamed', 'name_' . $other => '',
            'meta_desc_' . $default => 'Main meta renamed', 'meta_desc_' . $other => '',
        ],
        aliasFields: [],
    );
    MultilingualHelper::forget(tableName: '#__alfa_items', id: $itemId);
    $check('[MT7] ★ a save with the other language left empty keeps it empty there and changes the default language\'s alone',
        [$storedText($other, 'name'), $storedText($other, 'meta_desc'), $storedText($default, 'name'), $storedText($default, 'meta_desc')],
        ['', '', $mainName . ' renamed', 'Main meta renamed']);
    $after7 = $read($other);
    $check('[MT7] ★ and the other language then reads the new default text, never a copy of the old one', [$after7['name'], $after7['meta']], [$mainName . ' renamed', 'Main meta renamed']);
} finally {
    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $endRefused = $e->getMessage();
    }

    if ($stored === null) {
        $params->remove(MultilingualHelper::MISSING_TEXT_OPTION);
    } else {
        $params->set(MultilingualHelper::MISSING_TEXT_OPTION, $stored);
    }
}

$check('[T1] the sealed work ended clean: no row of the shop\'s changed and nothing was written outside this process\'s copies', $endRefused, '');

// [MT4] The Option.
$config = simplexml_load_file(JPATH_ADMINISTRATOR . '/components/com_alfa/config.xml');
$field = $config ? ($config->xpath('//field[@name="' . MultilingualHelper::MISSING_TEXT_OPTION . '"]')[0] ?? null) : null;
$check('[MT4] config.xml declares the Option with its two values, the default language\'s text by default', $field === null ? null : [
    (string) $field['default'],
    array_map(static fn ($option): string => (string) $option['value'], iterator_to_array($field->option, false)),
], [MultilingualHelper::MISSING_TEXT_DEFAULT, [MultilingualHelper::MISSING_TEXT_DEFAULT, MultilingualHelper::MISSING_TEXT_EMPTY]]);
$check('[MT4] an installation writes the default', ComponentOptions::defaults()[MultilingualHelper::MISSING_TEXT_OPTION] ?? null, MultilingualHelper::MISSING_TEXT_DEFAULT);

// [MT5] The stored guest pages: a page of this run's own in the page cache's group, where System - Page Cache stores
// the site's.
$pages = $container->get(CacheControllerFactoryInterface::class)->createCacheController('output', ['defaultgroup' => 'page', 'caching' => true]);
$probe = 'missing-translation-' . $run;
$store = static fn (): bool => (bool) $pages->store('a stored page', $probe);
$stays = static fn (): bool => $pages->get($probe) !== false;
$option = MultilingualHelper::MISSING_TEXT_OPTION;
$asDefault = [$option => MultilingualHelper::MISSING_TEXT_DEFAULT, 'catalogue_only' => 0];
$asEmpty = [$option => MultilingualHelper::MISSING_TEXT_EMPTY, 'catalogue_only' => 0];

if (!$store()) {
    echo "  note this site's cache stores nothing (no cache handler): [MT5] is not run\n";
} else {
    try {
        $kept = [];
        ComponentOptions::followStoredPages(before: $asDefault, after: $asDefault);
        $kept['unchanged'] = $stays();
        ComponentOptions::followStoredPages(before: ['catalogue_only' => 0], after: $asDefault);
        $kept['the default written where none was stored'] = $stays();
        ComponentOptions::followStoredPages(before: $asDefault, after: $asEmpty);
        $kept['default to empty'] = $stays();
        $store();
        ComponentOptions::followStoredPages(before: $asEmpty, after: $asDefault);
        $kept['empty to default'] = $stays();
        $store();
        ComponentOptions::followStoredPages(before: $asDefault, after: [$option => MultilingualHelper::MISSING_TEXT_DEFAULT, 'catalogue_only' => 1]);
        $kept['Online sales switched'] = $stays();

        $check('[MT5] ★ a change of the Option drops the stored guest pages, as a change of Online sales does; no change keeps them', $kept, [
            'unchanged' => true,
            'the default written where none was stored' => true,
            'default to empty' => false,
            'empty to default' => false,
            'Online sales switched' => false,
        ]);

        $sync = (string) @file_get_contents(JPATH_PLUGINS . '/system/alfasync/src/Extension/Alfasync.php');
        $check('[MT5] a shop\'s own Options save asks the same rule (System - Alfa Commerce Sync)', str_contains($sync, 'ComponentOptions::followStoredPages('), true);
    } finally {
        $pages->remove($probe);
    }
}

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\nmissing translations: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
