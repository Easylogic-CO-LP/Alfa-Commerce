<?php

/**
 * A FIELD IS SHOWN WHERE ITS PLACEMENT SAYS, AND A TEMPLATE CAN PRINT IT ANYWHERE.
 *
 * An item field definition names where the product page shows it (#__alfa_item_fields.placement, FieldPlacement), one
 * of the product page places of ItemSurface where a field's values read well: under the title, the price or the short
 * description, in the description after its text, beside add to cart, in the buy box as a specification (the
 * default), in the Specifications section, or nowhere by itself. The field's plugin asks the item view event for the
 * slot the placement names ($event->placement()); the product's fields reach the template by machine name
 * ($item->fields, ItemField), each with its label, the values the item carries and render(); the page sections
 * (PageSections) carry the Specifications table, and a field is a section of its own through a Field page section.
 * A field the customer chooses is in the buy form while the shop sells online, whatever its placement; in
 * catalogue-only mode its read-only list of values is drawn where its placement says (ReadOnlyFields).
 *
 *   [FP1] ★ the item's fields are keyed by machine name; each answers its label, its value and its placement.
 *   [FP2] ★ each informational field's surface lands in the slot its placement names, and in no other.
 *   [FP3] ★ render() draws the value's name as the placement would: a table row for the Specifications section, label
 *         and values elsewhere; a field not shown automatically still renders for an override.
 *   [FP4] ★ the page sections carry the Specifications table and a Field page section with its field's values, titled
 *         with the field's name.
 *   [FP5] ★ a field the customer chooses, placed under the title, draws its selector in the buy form while the shop
 *         sells online, and nowhere else.
 *   [FP6] ★ in catalogue-only mode its read-only list is drawn under the title and the buy form holds none of it;
 *         an informational field beside add to cart, or not shown automatically, keeps what its plugin drew.
 *   [FP7] ★ the placements are the product page places in the form's order, each an ItemSurface slot; a save refuses a
 *         placement that is none of them (the section placement of an earlier build included), and an empty one is
 *         the default.
 *   [FP8] the Options switch back to selling online names how many published fields the customer chooses have a
 *         place outside the buy form, and links to them.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables).
 *
 * Fixtures: two categories; one published product of this run's own with a price and eight informational choice
 * fields, one per placement, each with one value the product carries as a specification, and a published Field page
 * section showing the field not shown automatically; another published product with two combinations of a size field
 * the customer chooses, placed under the title. All written inside the fixture transaction and rolled back: nothing
 * survives the run and no shop stock is read or moved. The fields and their values are made before a product is read:
 * the catalogue memoises what a product carries per request.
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
use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions;
use Alfa\Component\Alfa\Site\Helper\ItemField;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Helper\PageSections;
use Alfa\Component\Alfa\Site\Helper\ReadOnlyFields;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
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
    echo "  FAIL {$what}\n    got  ", json_encode($got), "\n    want ", json_encode($want), "\n";
}

echo "A field is shown where its placement says, and a template can print it anywhere\n", str_repeat('=', 70), "\n";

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
$fx = new InventoryFixtures(db: $db, token: 'FP' . $run);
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

        $name = (string) $db->setQuery('SELECT ' . $db->quoteName('field_name') . ' FROM ' . $db->quoteName('#__alfa_item_fields') . ' WHERE ' . $db->quoteName('id') . ' = ' . $fieldId)->loadResult();
        $fields[$placement->value] = ['id' => $fieldId, 'name' => $name, 'value' => $valueId];
    }

    check('fixture: eight fields of this run were made, one per placement', \count($fields), \count(FieldPlacement::cases()));

    // A published Field page section showing the field not shown automatically, with no title of its own.
    $sectionKey = 'fp-' . $run;
    $db->setQuery(
        'INSERT INTO ' . $db->quoteName(PageSectionRecords::TABLE)
        . ' (' . implode(', ', $db->quoteName(['section_key', 'type', 'field_id', 'state', 'modified', 'ordering'])) . ')'
        . ' VALUES (' . $db->quote($sectionKey) . ', ' . $db->quote('field') . ', ' . $fields[FieldPlacement::Manual->value]['id'] . ', 1, '
        . $db->quote(Factory::getDate()->toSql()) . ', 1000000)',
    )->execute();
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

    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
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

    // [FP1] the fields by machine name, each with its label, value and placement.
    $keyed = true;
    $labelled = true;
    $valued = true;
    $placed = [];

    foreach ($fields as $placement => $field) {
        $entry = $item->fields[$field['name']] ?? null;
        $keyed = $keyed && $entry instanceof ItemField && (int) $entry->id === $field['id'];
        $labelled = $labelled && $entry !== null && $entry->label !== '' && $entry->label === (string) ($entry->display_name ?? '');
        $valued = $valued && $entry !== null && array_map(static fn (object $value): int => (int) $value->id, $entry->value) === [$field['value']];
        $placed[$placement] = $entry?->placement;
    }

    check('[FP1] ★ the item\'s fields are keyed by machine name, each the field itself', $keyed, true);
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
        $html = $item->fields[$field['name']]->render();
        $drawn[$placement] = [
            'value' => str_contains($html, 'Value ' . $placement),
            'row' => str_contains($html, '<th scope="row"'),
            'label' => str_contains($html, 'spec-field-label'),
        ];
    }

    check('[FP3] ★ every field renders its value\'s name, the field not shown automatically included', array_column($drawn, 'value'), array_fill(0, \count($fields), true));
    check('[FP3] ★ the Specifications section draws a table row, no other placement does', array_column($drawn, 'row'), array_map(static fn (string $placement): bool => $placement === FieldPlacement::SpecificationsSection->value, array_keys($drawn)));
    check('[FP3] ★ every placement draws the field\'s label with its values', array_column($drawn, 'label'), array_fill(0, \count($drawn), true));

    // [FP4] the page sections.
    $sections = PageSections::collect($item);
    $byKey = array_column($sections, null, 'key');
    $manual = $item->fields[$fields[FieldPlacement::Manual->value]['name']];

    check('[FP4] ★ the page sections carry the Specifications table', str_contains((string) ($byKey[PageSections::SPECIFICATIONS]['body'] ?? ''), '<table class="spec-table">'), true);
    check('[FP4] ★ and the Field page section, titled with its field\'s name and showing its value', [
        isset($byKey[$sectionKey]),
        $byKey[$sectionKey]['title'] ?? null,
        str_contains((string) ($byKey[$sectionKey]['body'] ?? ''), 'Value ' . FieldPlacement::Manual->value),
    ], [true, $manual->label, true]);
    check('[FP4] the specifications come right after the description, the page section after them', array_search(PageSections::SPECIFICATIONS, array_keys($byKey), true) < array_search($sectionKey, array_keys($byKey), true), true);

    // [FP5] while the shop sells online.
    $selling = $factory->createModel('Item', 'Site', ['ignore_request' => true])->getItem($variantItemId);
    check('[FP5] fixture: the shop sells online and the size field is a variation of the product', [(bool) ($selling->sellsOnline ?? false), \in_array($sizeId, $selling->variant?->variantFieldIds ?? [], true)], [true, true]);
    $drew = $slotsOf($selling, $sizeId);
    check('[FP5] ★ a field the customer chooses, placed under the title, draws its selector in the buy form and nowhere else', [
        \count($drew) === 1,
        str_starts_with((string) ($drew[0] ?? ''), ItemSurface::BuyForm->value . ':item-'),
    ], [true, true]);

    // [FP6] in catalogue-only mode.
    $params = ComponentHelper::getParams('com_alfa');
    $wasCatalogue = $params->get('catalogue_only', 0);
    $params->set('catalogue_only', 1);

    try {
        ItemFieldsHelper::clearCache();
        $catalogue = $factory->createModel('Item', 'Site', ['ignore_request' => true])->getItem($variantItemId);
        ItemFieldsHelper::clearCache();
        $catalogueSpecs = $factory->createModel('Item', 'Site', ['ignore_request' => true])->getItem($itemId);
    } finally {
        $params->set('catalogue_only', $wasCatalogue);
    }

    check('[FP6] fixture: the shop shows its catalogue only', (bool) ($catalogue->sellsOnline ?? true), false);
    check('[FP6] ★ the size field\'s read-only list is drawn under the title, and the buy form holds none of it', [
        $slotsOf($catalogue, $sizeId),
        $catalogue->surfaces[ItemSurface::BuyForm->value] ?? [],
    ], [[ItemSurface::Title->value . ':' . ReadOnlyFields::LAYOUT], []]);
    check('[FP6] the list names the field\'s values', str_contains($catalogue->fields[(string) $db->setQuery('SELECT ' . $db->quoteName('field_name') . ' FROM ' . $db->quoteName('#__alfa_item_fields') . ' WHERE ' . $db->quoteName('id') . ' = ' . $sizeId)->loadResult()]->render(), 'Size M ' . $run), true);
    check('[FP6] ★ an informational field beside add to cart, or not shown automatically, keeps what its plugin drew there', [
        $slotsOf($catalogueSpecs, $fields[FieldPlacement::NearAddToCart->value]['id']),
        $slotsOf($catalogueSpecs, $fields[FieldPlacement::Manual->value]['id']),
    ], [
        [ItemSurface::NearAddToCart->value . ':spec-default'],
        [ItemSurface::Manual->value . ':spec-default'],
    ]);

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

    // [FP8] the Options switched back to selling online.
    $outside = array_values(array_map(static fn (FieldPlacement $placement): string => $placement->value, array_filter(FieldPlacement::cases(), static fn (FieldPlacement $placement): bool => !$placement->inBuyForm())));
    $count = (int) $db->setQuery(
        'SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_item_fields')
        . ' WHERE ' . $db->quoteName('informational') . ' = 0 AND ' . $db->quoteName('state') . ' = 1'
        . ' AND ' . $db->quoteName('placement') . ' IN (' . implode(', ', array_map([$db, 'quote'], $outside)) . ')',
    )->loadResult();
    $queued = \count($app->getMessageQueue());
    (new \ReflectionMethod(ComponentOptions::class, 'sayFieldsBackInBuyForm'))->invoke(null);
    $said = \array_slice($app->getMessageQueue(true), $queued);
    $text = (string) ($said[0]['message'] ?? '');

    check('[FP8] fixture: the size field is among the published fields the customer chooses placed outside the buy form', $count >= 1, true);
    check('[FP8] ★ the switch says how many (a number from two on), once, and links to the fields the customer chooses', [
        \count($said),
        $count === 1 || str_contains($text, (string) $count),
        str_contains($text, 'view=itemfields') && str_contains($text, 'informational'),
    ], [1, true, true]);
} finally {
    $fx->rollback();
}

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

echo "\nfield placement: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
