<?php

/**
 * A FIELD IS SHOWN WHERE ITS PLACEMENT SAYS, AND A TEMPLATE CAN PRINT IT ANYWHERE.
 *
 * An informational item field names where the product page shows it (#__alfa_item_fields.placement, FieldPlacement),
 * one of the product page places of ItemSurface where a field's values read well: under the title, the price or the
 * short description, in the description after its text, beside add to cart, in the buy box as a specification (the
 * default), in the Specifications section, or nowhere by itself. The field's plugin asks the item view event for the
 * slot the placement names ($event->placement()); the product's fields reach the template by number
 * ($item->fields, ItemField), each with its label, the values the item carries and render(); the page sections
 * (PageSections) carry the Specifications table, and a field is a section of its own through a page section of its
 * variable alone, {afield 12}.
 * A field the customer chooses has no placement, whatever its definition stores: it is drawn in the buy form while
 * the shop sells online, and in catalogue-only mode its values are a read-only row of the Specifications section
 * (ReadOnlyFields). The item field form offers the setting for an informational field only, and shows a note on the
 * form of a field the customer chooses.
 *
 *   [FP1] ★ the item's fields are keyed by number; each answers its label, its value and its placement.
 *   [FP2] ★ each informational field's surface lands in the slot its placement names, and in no other.
 *   [FP3] ★ render() draws the value's name as the placement would: a table row for the Specifications section, label
 *         and values elsewhere; a field not shown automatically still renders for an override.
 *   [FP4] ★ the page sections carry the Specifications table and a page section of {afield N} alone with no title,
 *         showing the field's values and titled with the field's name.
 *   [FP5] ★ a field the customer chooses draws its selector in the buy form while the shop sells online, and nowhere
 *         else, whatever place its definition stores; it answers no placement, FieldPlacement::of() reads none for
 *         it, and the item view event's placement() is its buy form.
 *   [FP6] ★ in catalogue-only mode its read-only list is a row of the Specifications section, whatever place its
 *         definition stores, and the buy form holds none of it; the page's Specifications section shows the row with
 *         the field's values, which it does not list while the shop sells; the same field marked informational, a
 *         variation still drawn to be chosen, is listed read only on the page and on the card (shown on listings, as
 *         a card draws only those), no selector left in either buy form; an informational field beside add to
 *         cart, or not shown automatically, keeps what its plugin drew there.
 *   [FP7] ★ the placements are the product page places in the form's order, each an ItemSurface slot; a save refuses a
 *         placement that is none of them (the section placement of an earlier build included), and an empty one is
 *         the default.
 *   [FP8] ★ the item field form offers the placement only while the field is informational, and on the form of a field
 *         the customer chooses shows a note instead, saying where it is shown and how values are shown anywhere
 *         else; both carry their rule on the Informational only switch, so a change of the switch shows or hides
 *         them at once.
 *   [FP9] the Options switch back to selling online says nothing about the fields, though a published field the
 *         customer chooses stores a place outside the buy form: that place is not read.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables); the sealed work ended clean: no row of the shop's
 *         changed and nothing was written outside this process's copies (InventoryFixtures::end()).
 *
 * Fixtures: two categories; one published product of this run's own with a price and eight informational choice fields,
 * one per placement, each with one value the product carries as a specification, and a published page section of
 * {afield N} alone showing the field not shown automatically the customer chooses, whose definition stores each place
 * in turn, under the title between the arms. All written in this process's copies, the work sealed (InventoryFixtures,
 * ProcessSeam::seal()): a statement that would reach a table no copy holds is refused and named: nothing survives the
 * run and no shop stock is read or moved. The fields and their values are made before a product is read, and the
 * catalogue's memo of what a product carries is cleared before each read that follows a change of the size field.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/field-placement-suite.php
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

use Alfa\Component\Alfa\Administrator\Event\ItemFields\FieldPlacement;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemListSurface;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemViewEvent;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions;
use Alfa\Component\Alfa\Site\Helper\ItemField;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Helper\PageProduct;
use Alfa\Component\Alfa\Site\Helper\PageSections;
use Alfa\Component\Alfa\Site\Helper\ReadOnlyFields;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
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

// render() draws through the field plugins' layouts, which ask an administrator application for its template; a
// suite runs from the site docroot, where the admin's template is out of reach, so an installed template is pinned,
// as the suites that compose e-mails do.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

$app->loadDocument();

if (!PluginHelper::isEnabled('system', 'alfasync')) {
    fwrite(STDERR, "System - Alfa Commerce (plg_system_alfasync) is not installed and enabled on this site.\n");
    exit(2);
}

// The system plugin draws a section's variables on onContentPrepare: subscribed as a web request subscribes it.
PluginHelper::importPlugin('system', 'alfasync');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$oracle = BackgroundTables::second();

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

echo "A field is shown where its placement says, and a template can print it anywhere\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

// The run's own Super User (OwnShop), made before the first count: the fixtures act as it, never as a person of the shop.
$runSuperUser = OwnShop::superUser($db, 'field-placement');
$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'FP' . $run, superUserId: $runSuperUser);

// The page sections' language tables, made before the seal: it refuses a table made under it.
MultilingualHelper::ensureLangSchema(tableName: PageSectionRecords::TABLE, primaryColumnName: PageSectionRecords::LANG_PK, fields: PageSectionRecords::TEXTS);
// What the sealed work's end finds outside this process's copies (InventoryFixtures::end()), said by [T1].
$endRefused = '';
$fx->begin();

try {
    $category = $fx->category(state: 1);
    $itemId = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);
    $fx->price(itemId: $itemId, combinationId: null, value: 10.0);

    // One informational field per placement, each with one value the product carries as a specification.
    $fields = [];

    foreach (FieldPlacement::cases() as $placement) {
        $made = $fx->choiceField(values: ['Value ' . $placement->value], categoryId: $category);
        $fieldId = (int) $made['field_id'];
        $valueId = (int) reset($made['values']);

        $db->setQuery(
            'UPDATE ' . $db->quoteName('#__alfa_item_fields')
            . ' SET ' . $db->quoteName('informational') . ' = 1, ' . $db->quoteName('placement') . ' = ' . $db->quote($placement->value)
            . ' WHERE ' . $db->quoteName('id') . ' = ' . $fieldId,
        )->execute();
        $db->setQuery(
            'INSERT INTO ' . $db->quoteName('#__alfa_item_info_values') . ' (' . implode(', ', $db->quoteName(['item_id', 'value_id', 'ordering'])) . ')'
            . ' VALUES (' . $itemId . ', ' . $valueId . ', 0)',
        )->execute();

        $fields[$placement->value] = ['id' => $fieldId, 'value' => $valueId];
    }

    check('fixture: eight fields of this run were made, one per placement', \count($fields), \count(FieldPlacement::cases()));

    // A published page section of the field not shown automatically alone, with no title of its own: the product page
    // titles it with the field's name. Saved as the screen saves it.
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $sectionModel = $factory->createModel('Pagesection', 'Administrator', ['ignore_request' => true]);
    $defaultTag = MultilingualHelper::normaliseTag(tag: MultilingualHelper::getDefaultLanguageTag());
    $sectionSaved = $sectionModel->save([
        'id' => 0, 'state' => 1, 'categories' => [$category],
        'body_' . $defaultTag => '<p>{afield ' . $fields[FieldPlacement::Manual->value]['id'] . '}</p>',
    ]);
    check('fixture: the page section of {afield N} alone saves without a title', [(bool) $sectionSaved, (string) $sectionModel->getError()], [true, '']);
    $sectionKey = (string) (int) $sectionModel->getState('pagesection.id');
    PageSectionRecords::forget();

    // A field the customer chooses, placed under the title, on a product of its own with a combination per value.
    $variantCategory = $fx->category(state: 1);
    $size = $fx->choiceField(values: ['Size S ' . $run, 'Size M ' . $run], categoryId: $variantCategory);
    $sizeId = (int) $size['field_id'];
    $db->setQuery(
        'UPDATE ' . $db->quoteName('#__alfa_item_fields')
        . ' SET ' . $db->quoteName('placement') . ' = ' . $db->quote(FieldPlacement::Title->value)
        . ' WHERE ' . $db->quoteName('id') . ' = ' . $sizeId,
    )->execute();
    $variantItemId = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $variantCategory]);
    $fx->price(itemId: $variantItemId, combinationId: null, value: 12.0);
    $small = $fx->combination(itemId: $variantItemId, columns: ['state' => 1, 'default_on' => 1]);
    $fx->linkValues(combinationId: $small, valueIds: [(int) $size['values']['Size S ' . $run]]);
    $medium = $fx->combination(itemId: $variantItemId, columns: ['state' => 1]);
    $fx->linkValues(combinationId: $medium, valueIds: [(int) $size['values']['Size M ' . $run]]);

    $item = $factory->createModel('Item', 'Site', ['ignore_request' => true])->getItem($itemId);

    /** The slots a field drew a surface in, and the layouts it drew there. */
    $slotsOf = static function (object $product, int $fieldId): array {
        $out = [];

        foreach ($product->surfaces as $slot => $descriptors) {
            foreach ($descriptors as $descriptor) {
                if ((int) ($descriptor['fieldId'] ?? 0) === $fieldId) {
                    $out[] = $slot . ':' . (string) ($descriptor['layout'] ?? '');
                }
            }
        }

        return $out;
    };

    // [FP1] the fields by number, each with its label, value and placement.
    $keyed = true;
    $labelled = true;
    $valued = true;
    $placed = [];

    foreach ($fields as $placement => $field) {
        $entry = $item->fields[$field['id']] ?? null;
        $keyed = $keyed && $entry instanceof ItemField && (int) $entry->id === $field['id'];
        $labelled = $labelled && $entry !== null && $entry->label !== '' && $entry->label === (string) ($entry->display_name ?? '');
        $valued = $valued && $entry !== null && array_map(static fn (object $value): int => (int) $value->id, $entry->value) === [$field['value']];
        $placed[$placement] = $entry?->placement;
    }

    check('[FP1] ★ the item\'s fields are keyed by number, each the field itself', $keyed, true);
    check('[FP1] ★ each answers its label, the field\'s name in the page\'s language', $labelled, true);
    check('[FP1] ★ each answers its value, the specification value the product carries', $valued, true);
    check('[FP1] ★ each answers the placement its definition stores', $placed, array_combine(array_keys($fields), array_keys($fields)));

    // [FP2] each surface in the slot its placement names, and in no other.
    $landed = [];

    foreach ($fields as $placement => $field) {
        $slots = [];

        foreach ($item->surfaces as $slot => $descriptors) {
            foreach ($descriptors as $descriptor) {
                if ((int) ($descriptor['fieldId'] ?? 0) === $field['id']) {
                    $slots[] = $slot;
                }
            }
        }

        $landed[$placement] = $slots;
    }

    $expected = [];

    foreach (FieldPlacement::cases() as $placement) {
        $expected[$placement->value] = [$placement->surface()->value];
    }

    check('[FP2] ★ each informational field\'s surface lands in the slot its placement names, and in no other', $landed, $expected);
    check('[FP2] the manual slot is one no template prints, and the field is there for an override', isset($item->surfaces[ItemSurface::Manual->value][0]['fieldId']), true);

    // [FP3] render() draws the value's name as the placement would.
    $drawn = [];

    foreach ($fields as $placement => $field) {
        $html = $item->fields[$field['id']]->render();
        $drawn[$placement] = [
            'value' => str_contains($html, 'Value ' . $placement),
            'row' => str_contains($html, '<th scope="row"'),
            'label' => str_contains($html, 'spec-field-label'),
        ];
    }

    check('[FP3] ★ every field renders its value\'s name, the field not shown automatically included', array_column($drawn, 'value'), array_fill(0, \count($fields), true));
    check('[FP3] ★ the Specifications section draws a table row, no other placement does', array_column($drawn, 'row'), array_map(static fn (string $placement): bool => $placement === FieldPlacement::SpecificationsSection->value, array_keys($drawn)));
    check('[FP3] ★ every placement draws the field\'s label with its values', array_column($drawn, 'label'), array_fill(0, \count($drawn), true));

    /** A product's page sections as its page draws them: the page names the product its texts speak of first. */
    $drawn = static function (object $product): array {
        PageProduct::set($product);

        try {
            return PageSections::collect($product);
        } finally {
            PageProduct::set(null);
        }
    };

    // [FP4] the page sections.
    $sections = $drawn($item);
    $byKey = array_column($sections, null, 'key');
    $manual = $item->fields[$fields[FieldPlacement::Manual->value]['id']];

    check('[FP4] ★ the page sections carry the Specifications table', str_contains((string) ($byKey[PageSections::SPECIFICATIONS]['body'] ?? ''), '<table class="spec-table">'), true);
    check('[FP4] ★ and the Field page section, titled with its field\'s name and showing its value', [
        isset($byKey[$sectionKey]),
        $byKey[$sectionKey]['title'] ?? null,
        str_contains((string) ($byKey[$sectionKey]['body'] ?? ''), 'Value ' . FieldPlacement::Manual->value),
    ], [true, $manual->label, true]);
    // The keys as text: PHP turns a page section's key, its number, into an integer array key.
    $order = array_map('strval', array_keys($byKey));
    check('[FP4] the specifications come right after the description, the page section after them', [array_search(PageSections::DESCRIPTION, $order, true), array_search(PageSections::SPECIFICATIONS, $order, true), array_search($sectionKey, $order, true) > array_search(PageSections::SPECIFICATIONS, $order, true)], [0, 1, true]);

    // [FP5] while the shop sells online, whatever place the size field's definition stores.
    $stored = array_map(static fn (FieldPlacement $placement): string => $placement->value, FieldPlacement::cases());

    /** The size field's product as its page draws it, the field's definition storing the place given, in catalogue-only mode or not. */
    $sized = static function (string $place, bool $catalogue) use ($db, $factory, $sizeId, $variantItemId): object {
        $db->setQuery(
            'UPDATE ' . $db->quoteName('#__alfa_item_fields')
            . ' SET ' . $db->quoteName('placement') . ' = ' . $db->quote($place)
            . ' WHERE ' . $db->quoteName('id') . ' = ' . $sizeId,
        )->execute();

        $params = ComponentHelper::getParams('com_alfa');
        $was = $params->get('catalogue_only', 0);
        $params->set('catalogue_only', $catalogue ? 1 : 0);

        try {
            ItemFieldsHelper::clearCache();

            return $factory->createModel('Item', 'Site', ['ignore_request' => true])->getItem($variantItemId);
        } finally {
            $params->set('catalogue_only', $was);
        }
    };

    $inBuyForm = [];

    foreach ($stored as $place) {
        $drew = $slotsOf($sized($place, false), $sizeId);
        $inBuyForm[$place] = \count($drew) === 1 && str_starts_with((string) $drew[0], ItemSurface::BuyForm->value . ':item-');
    }

    $selling = $sized(FieldPlacement::Title->value, false);
    $sizeEntry = $selling->fields[$sizeId] ?? null;

    check('[FP5] fixture: the shop sells online and the size field is a variation of the product', [(bool) ($selling->sellsOnline ?? false), \in_array($sizeId, $selling->variant?->variantFieldIds ?? [], true)], [true, true]);
    check('[FP5] ★ a field the customer chooses draws its selector in the buy form and nowhere else, whatever place its definition stores', $inBuyForm, array_fill_keys($stored, true));
    check('[FP5] ★ its entry answers no placement, though its definition stores one under the title', [$sizeEntry instanceof ItemField, $sizeEntry?->placement], [true, null]);
    check('[FP5] ★ FieldPlacement::of() reads none for a field the customer chooses, whatever it stores, and an informational field\'s as stored', [
        array_map(static fn (string $place): ?FieldPlacement => FieldPlacement::of((object) ['informational' => 0, 'placement' => $place]), $stored),
        array_map(static fn (string $place): ?FieldPlacement => FieldPlacement::of((object) ['informational' => 1, 'placement' => $place]), $stored),
    ], [array_fill(0, \count($stored), null), FieldPlacement::cases()]);

    /** The slots a plugin's placement() builder draws in, for the field definition given. */
    $builderSlots = static function (object $definition) use ($selling): array {
        $event = new ItemViewEvent('onItemView', ['subject' => $selling, 'method' => $definition, 'currentValue' => null, 'selections' => []]);
        $event->placement()->setLayout('probe');

        return array_keys($event->getSurfaces());
    };

    check('[FP5] ★ the item view event\'s placement() is the buy form for such a field, the slot of its placement for an informational one', [
        $builderSlots((object) ['id' => $sizeId, 'informational' => 0, 'placement' => FieldPlacement::Title->value]),
        $builderSlots((object) ['id' => $sizeId, 'informational' => 1, 'placement' => FieldPlacement::Title->value]),
    ], [[ItemSurface::BuyForm->value], [ItemSurface::Title->value]]);

    // [FP6] in catalogue-only mode, whatever place the size field's definition stores.
    $listedAt = [];
    $buyForms = [];

    foreach ($stored as $place) {
        $read = $sized($place, true);
        $listedAt[$place] = $slotsOf($read, $sizeId);
        $buyForms[$place] = $read->surfaces[ItemSurface::BuyForm->value] ?? [];
    }

    $catalogue = $sized(FieldPlacement::Title->value, true);
    $catalogueSections = array_column($drawn($catalogue), null, 'key');
    $sellingSections = array_column($drawn($selling), null, 'key');
    $specifications = (string) ($catalogueSections[PageSections::SPECIFICATIONS]['body'] ?? '');

    check('[FP6] fixture: the shop shows its catalogue only', (bool) ($catalogue->sellsOnline ?? true), false);
    check('[FP6] ★ the size field\'s read-only list is a row of the Specifications section, whatever place its definition stores', $listedAt, array_fill_keys($stored, [ItemSurface::SpecificationsSection->value . ':' . ReadOnlyFields::LAYOUT]));
    check('[FP6] ★ and the buy form holds none of it', $buyForms, array_fill_keys($stored, []));
    check('[FP6] ★ the page\'s Specifications section shows the row, the field\'s name as its header and its values beside it', [
        str_contains($specifications, '<table class="spec-table">'),
        str_contains($specifications, '<th scope="row" class="spec-field-label item-field-readonly-name">'),
        str_contains($specifications, 'Size S ' . $run) && str_contains($specifications, 'Size M ' . $run),
    ], [true, true, true]);
    check('[FP6] while the shop sells, the page\'s Specifications section does not list the field: its selector is in the buy form', str_contains((string) ($sellingSections[PageSections::SPECIFICATIONS]['body'] ?? ''), 'Size M ' . $run), false);
    check('[FP6] the list names the field\'s values', str_contains($catalogue->fields[$sizeId]->render(), 'Size M ' . $run), true);

    $params = ComponentHelper::getParams('com_alfa');
    $wasCatalogue = $params->get('catalogue_only', 0);
    $params->set('catalogue_only', 1);

    try {
        ItemFieldsHelper::clearCache();
        $catalogueSpecs = $factory->createModel('Item', 'Site', ['ignore_request' => true])->getItem($itemId);
    } finally {
        $params->set('catalogue_only', $wasCatalogue);
    }

    check('[FP6] ★ an informational field beside add to cart, or not shown automatically, keeps what its plugin drew there', [
        $slotsOf($catalogueSpecs, $fields[FieldPlacement::NearAddToCart->value]['id']),
        $slotsOf($catalogueSpecs, $fields[FieldPlacement::Manual->value]['id']),
    ], [
        [ItemSurface::NearAddToCart->value . ':spec-default'],
        [ItemSurface::Manual->value . ':spec-default'],
    ]);

    // [FP6] the size field, a variation of the product, marked informational: its plugin still draws it to be chosen
    // (the product's variants are made of it), so in catalogue-only mode it is listed read only like any field the
    // customer chooses, on the page and on the card, and no selector is left in the buy form. A card draws only the
    // fields its product shows on listings, so for this part the field is one of them (the fixture's choice field is
    // not): while selling, the card draws its selector, which catalogue-only mode replaces with the list.
    $sizeFlags = static fn (int $on) => $db->setQuery(
        'UPDATE ' . $db->quoteName('#__alfa_item_fields')
        . ' SET ' . $db->quoteName('informational') . ' = ' . $on . ', ' . $db->quoteName('show_on_listing') . ' = ' . $on
        . ' WHERE ' . $db->quoteName('id') . ' = ' . $sizeId,
    )->execute();
    $sizeFlags(1);
    $params = ComponentHelper::getParams('com_alfa');
    $wasCatalogue = $params->get('catalogue_only', 0);

    try {
        $infoSelling = $sized(FieldPlacement::Title->value, false);
        $infoPage = $sized(FieldPlacement::Title->value, true);
        ItemFieldsHelper::clearCache();
        $infoCardSelling = $factory->createModel('Items', 'Site', ['ignore_request' => true])->getItem($variantItemId);
        $params->set('catalogue_only', 1);
        ItemFieldsHelper::clearCache();
        $infoCard = $factory->createModel('Items', 'Site', ['ignore_request' => true])->getItem($variantItemId);
    } finally {
        $params->set('catalogue_only', $wasCatalogue);
        $sizeFlags(0);
        ItemFieldsHelper::clearCache();
    }

    /** Whether a slot of a drawn product holds a selector (a sel[] or opt[] input) of the size field. */
    $selects = static function (?object $drawn, string $slot) use ($sizeId): bool {
        foreach ((array) ($drawn?->surfaces[$slot] ?? []) as $descriptor) {
            if ((int) ($descriptor['fieldId'] ?? 0) === $sizeId && isset(((array) ($descriptor['layoutData'] ?? []))['inputName'])) {
                return true;
            }
        }

        return false;
    };

    check('[FP6] fixture: the size field, marked informational, is still a variation the page draws to be chosen while selling', [\in_array($sizeId, $infoSelling->variant?->variantFieldIds ?? [], true), $selects($infoSelling, ItemSurface::BuyForm->value)], [true, true]);
    check('[FP6] ★ in catalogue-only mode the page\'s buy form holds no selector of it', $selects($infoPage, ItemSurface::BuyForm->value), false);
    check('[FP6] ★ its read-only list is a row of the Specifications section', $slotsOf($infoPage, $sizeId), [ItemSurface::SpecificationsSection->value . ':' . ReadOnlyFields::LAYOUT]);
    check('[FP6] fixture: shown on listings, the card draws its selector in the buy slot while selling', [$infoCardSelling !== null, (bool) ($infoCardSelling->sellsOnline ?? false), $selects($infoCardSelling, ItemListSurface::BuyForm->value)], [true, true, true]);
    check('[FP6] ★ on the card the buy slot holds no selector of it, its read-only list instead', [
        $infoCard !== null,
        $selects($infoCard, ItemListSurface::BuyForm->value),
        array_values(array_map(static fn (array $descriptor): string => (string) $descriptor['layout'], array_filter((array) ($infoCard?->surfaces[ItemListSurface::BuyForm->value] ?? []), static fn (array $descriptor): bool => (int) ($descriptor['fieldId'] ?? 0) === $sizeId))),
    ], [true, false, [ReadOnlyFields::LAYOUT]]);

    // [FP7] the placements a save takes.
    check('[FP7] ★ the placements are the product page places, in the order the form offers them', array_map(static fn (FieldPlacement $placement): string => $placement->value, FieldPlacement::cases()), [
        'title', 'price', 'short-description', 'full-description', 'near-add-to-cart', 'specifications', 'specifications-section', 'manual',
    ]);
    check('[FP7] each is the slot of the same name', array_map(static fn (FieldPlacement $placement): string => $placement->surface()->value, FieldPlacement::cases()), array_map(static fn (FieldPlacement $placement): string => $placement->value, FieldPlacement::cases()));

    $table = $factory->createTable('Itemfield', 'Administrator');
    $refused = [];

    foreach (['section', 'sideways', 'buy-form', 'sections'] as $unknown) {
        $table->load($sizeId);
        $table->placement = $unknown;
        $refused[$unknown] = $table->check() ? 'taken' : 'refused';
    }

    check('[FP7] ★ a save refuses a placement that is no product page place, the section placement of an earlier build included', $refused, ['section' => 'refused', 'sideways' => 'refused', 'buy-form' => 'refused', 'sections' => 'refused']);

    $table->load($sizeId);
    $table->placement = '';
    check('[FP7] an empty placement is the default', [$table->check(), $table->placement], [true, FieldPlacement::Specifications->value]);

    $table->load($sizeId);
    $table->placement = FieldPlacement::FullDescription->value;
    check('[FP7] a product page place is taken', $table->check(), true);

    // [FP8] the item field form.
    $form = $factory->createModel('Itemfield', 'Administrator', ['ignore_request' => true])->getForm([], false);
    $settingHtml = $form instanceof \Joomla\CMS\Form\Form ? $form->renderField('placement') : '';
    $noteHtml = $form instanceof \Joomla\CMS\Form\Form ? $form->renderField('placement_note') : '';
    $note = Text::_('COM_ALFA_FORM_NOTE_ITEMFIELD_PLACEMENT_CHOICE');

    check('[FP8] fixture: the item field form loads', $form instanceof \Joomla\CMS\Form\Form, true);
    check('[FP8] ★ the placement is offered while Informational only is Yes, and a note in its place while it is No', $form instanceof \Joomla\CMS\Form\Form ? [
        $form->getFieldAttribute('placement', 'showon'),
        $form->getFieldAttribute('placement_note', 'type'),
        $form->getFieldAttribute('placement_note', 'showon'),
        $form->getFieldAttribute('placement_note', 'description'),
    ] : null, ['informational:1', 'note', 'informational:0', 'COM_ALFA_FORM_NOTE_ITEMFIELD_PLACEMENT_CHOICE']);
    check('[FP8] ★ both are drawn with their rule on the switch, so a change of the switch shows or hides them at once', [
        str_contains($settingHtml, '"field":"jform[informational]","values":["1"]'),
        str_contains($noteHtml, '"field":"jform[informational]","values":["0"]'),
    ], [true, true]);
    check('[FP8] the note is drawn in words', [$note !== 'COM_ALFA_FORM_NOTE_ITEMFIELD_PLACEMENT_CHOICE', str_contains($noteHtml, $note)], [true, true]);

    // [FP9] the Options switched back to selling online, the size field published and storing a place outside the buy
    // form.
    $db->setQuery(
        'UPDATE ' . $db->quoteName('#__alfa_item_fields')
        . ' SET ' . $db->quoteName('state') . ' = 1, ' . $db->quoteName('placement') . ' = ' . $db->quote(FieldPlacement::Title->value)
        . ' WHERE ' . $db->quoteName('id') . ' = ' . $sizeId,
    )->execute();
    $queued = \count($app->getMessageQueue());
    ComponentOptions::followStoredPages(before: ['catalogue_only' => 1], after: ['catalogue_only' => 0]);
    $said = \array_slice($app->getMessageQueue(true), $queued);

    check('[FP9] the switch back to selling online says nothing about the fields, the size field among them', $said, []);
} finally {
    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $endRefused = $e->getMessage();
    }
}

check('[T1] the sealed work ended clean: no row of the shop\'s changed and nothing was written outside this process\'s copies', $endRefused, '');

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\nfield placement: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
