<?php

/**
 * AN ITEM FIELD'S SAVE WRITES ONLY WHAT CHANGED AND REACHES ONLY THE PRODUCTS IT CHANGES.
 *
 * The field's screen posts its Values tab whole. Its save writes of each value only what differs from what the value
 * holds, and a value with nothing different is not written. A product is owed a rebuild of its catalogue rows (marked
 * for the catalogue job, or rebuilt at once by the work policy) only when what those rows are made of changes:
 *
 *   - its filter rows hold the published values it carries (a variant's value, an option, a specification), whatever
 *     the product's own state: a value published or unpublished reaches every product that carries it;
 *   - its search words hold, for a field that is searchable and published, the field's name and the names of its
 *     published values in each language: a value renamed reaches the products that carry it while the field is in the
 *     search and the value is published; the field renamed, made searchable or not, published or not, reaches every
 *     product with a published value of it;
 *   - a value's code, its place in the list and the type's settings (a swatch) are in no product's rows: the storefront
 *     reads them as they are, and the catalogue's revision moves, so the filters' stored counts are made again;
 *   - a value removed takes its cart selections and the related links that preselect it, which are in no product's
 *     rows; a value a product uses cannot be removed;
 *   - a value created is carried by no product.
 *
 *   [VS1] ★ nothing changed: the screen saved as drawn reaches no product and writes no value (a name's own address,
 *         the places and the stored settings stay as they were); the service given the same fields writes nothing and
 *         moves no revision.
 *   [VS2] ★ a value renamed in one language, the field searchable and published: the products that carry it, by a
 *         variant, an option and a specification, an unpublished product too, and their words; no other product.
 *   [VS3] ★ a value renamed, the field not searchable: no product.
 *   [VS4] ★ an unpublished value renamed, the field searchable: no product.
 *   [VS5] ★ a code changed: no product; the revision moves.
 *   [VS6] ★ the type's settings of a value changed: no product; the revision moves.
 *   [VS7] ★ the order: rows moved reach no product and write only the places; a new row at the end writes no place of
 *         the others and goes last.
 *   [VS8] ★ published and unpublished: the products that carry the value, in the three ways, and their words when the
 *         field is in the search, then their filter rows made again without it or with it; a value of a field not in
 *         the search reaches its products' filter rows and not their words.
 *   [VS9] ★ a value removed that no product uses: no product; its cart selection and the related link that preselects
 *         it go.
 *   [VS10] ★ a value created: no product.
 *   [VS11] ★ the field itself: renamed while searchable, the products with a published value of it; renamed while not
 *         searchable, no product; made a filter, no product; made searchable, its products; unpublished from the list,
 *         its products when searchable and none when not.
 *   [VS12] ★ one save of several changes: the union of what each reaches, and nothing more.
 *
 * Joomla's administrator application, with a database that answers two languages and nothing else: on a site whose
 * database is MySQL (an installed copy), the site's own database server under a table prefix of the run's own (zreach,
 * six letters and digits, and _), the tables dropped when it ends; in this repository, SQLite in memory. Both are the run
 * kept apart of tests/harness/IsolatedRun.php. The products, values and links are the run's own; nothing is written to
 * a shop.
 *
 *   php tests/admin/field-values-save-reach-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/field-values-save-reach-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$adminSrc = $installed ? $component . '/src' : $component . '/administrator/src';
$siteSrc = $installed ? $docroot . '/components/com_alfa/src' : $component . '/site/src';
$choice = $installed ? $docroot . '/plugins/alfa-item-fields/choice' : $component . '/plugins/alfa-item-fields/choice';
$installSql = $installed ? $component . '/sql/install.mysql.utf8.sql' : $component . '/administrator/sql/install.mysql.utf8.sql';
// Joomla installs the component's language in the administrator's language folder, not in the component's own.
$adminLanguage = $installed ? $docroot . '/administrator/language/en-GB/com_alfa.ini' : $component . '/administrator/languages/en-GB/com_alfa.ini';
$choiceLanguage = $installed ? $docroot . '/administrator/language/en-GB/plg_alfa-item-fields_choice.ini' : $choice . '/language/en-GB/plg_alfa-item-fields_choice.ini';

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

if (!is_file($adminLanguage) || !is_file($choiceLanguage) || !is_file($choice . '/params/value.xml')) {
    fwrite(STDERR, "The administrator's language files or the choice type's value settings are not where this copy keeps them.\n");
    exit(2);
}

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "An item field's save writes only what changed and reaches only the products it changes\n" . str_repeat('=', 70) . "\n";

$settings = ['secret' => 'field-values-reach-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none', 'lifetime' => 15,
    'offset' => 'UTC', 'caching' => 0, 'cache_handler' => 'file', 'error_reporting' => 'default', 'sitename' => 'Shop', 'access' => 1,
    'session_metadata' => false];

$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa&view=itemfield&layout=edit&id=3';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);
require \dirname(__DIR__) . '/harness/IsolatedRun.php';

use Alfa\Component\Alfa\Administrator\Event\Catalog\CollectCatalogProjectionsEvent;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogueRevision;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemFieldValueService;
use Alfa\Component\Alfa\Administrator\Service\Projection\ItemFieldValueProjection;
use Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionInterface;

$run = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zreach', settings: $settings);
$db = $run->db;
$container = \Joomla\CMS\Factory::getContainer();
$run->componentTables(installSql: $installSql);
$own = $run->options;

foreach ([
    'CREATE TABLE `#__languages` (`lang_id` INTEGER PRIMARY KEY, `asset_id` INTEGER, `lang_code` VARCHAR(7), `title` VARCHAR(50), `title_native` VARCHAR(50), `sef` VARCHAR(50), `image` VARCHAR(50), `description` VARCHAR(512), `metakey` TEXT, `metadesc` TEXT, `sitename` VARCHAR(1024), `published` INTEGER, `access` INTEGER, `ordering` INTEGER)' . $own,
    'CREATE TABLE `#__extensions` (`extension_id` INTEGER PRIMARY KEY, `package_id` INTEGER, `name` VARCHAR(100), `type` VARCHAR(20), `element` VARCHAR(100), `changelogurl` TEXT, `folder` VARCHAR(100), `client_id` INTEGER, `enabled` INTEGER, `access` INTEGER, `protected` INTEGER, `locked` INTEGER, `manifest_cache` TEXT, `params` TEXT, `custom_data` TEXT, `checked_out` INTEGER, `checked_out_time` DATETIME, `ordering` INTEGER, `state` INTEGER, `note` VARCHAR(255))' . $own,
    'CREATE TABLE `#__usergroups` (`id` INTEGER PRIMARY KEY, `parent_id` INTEGER, `lft` INTEGER, `rgt` INTEGER, `title` VARCHAR(100))' . $own,
    'CREATE TABLE `#__viewlevels` (`id` INTEGER PRIMARY KEY, `title` VARCHAR(100), `ordering` INTEGER, `rules` VARCHAR(5120))' . $own,
    'CREATE TABLE `#__user_usergroup_map` (`user_id` INTEGER, `group_id` INTEGER)' . $own,
    'CREATE TABLE `#__users` (`id` INTEGER PRIMARY KEY, `name` VARCHAR(400), `username` VARCHAR(150), `email` VARCHAR(100), `block` INTEGER, `params` TEXT)' . $own,
    'CREATE TABLE `#__assets` (`id` INTEGER PRIMARY KEY, `parent_id` INTEGER, `lft` INTEGER, `rgt` INTEGER, `level` INTEGER, `name` VARCHAR(50), `title` VARCHAR(100), `rules` VARCHAR(5120))' . $own,
    'INSERT INTO `#__assets` VALUES (1, 0, 0, 3, 0, \'root.1\', \'Root Asset\', \'{"core.admin":{"8":1}}\'), (2, 1, 1, 2, 1, \'com_alfa\', \'com_alfa\', \'{}\')',
    "INSERT INTO `#__languages` VALUES (1, 0, 'en-GB', 'English', 'English', 'en', 'en_gb', '', '', '', '', 1, 1, 1), (2, 0, 'el-GR', 'Greek', 'Ελληνικά', 'el', 'el_gr', '', '', '', '', 1, 1, 2)",
    "INSERT INTO `#__usergroups` VALUES (1, 0, 1, 8, 'Public'), (9, 1, 2, 3, 'Guest'), (2, 1, 4, 5, 'Registered'), (8, 1, 6, 7, 'Super Users')",
    // The run's staff member, a Super User: the list's Publish and Unpublish change only what its user may change.
    "INSERT INTO `#__users` VALUES (42, 'Staff', 'staff', 'staff@shop.example', 0, '{}')",
    'INSERT INTO `#__user_usergroup_map` VALUES (42, 8)',
    "INSERT INTO `#__viewlevels` VALUES (1, 'Public', 0, '[1]'), (2, 'Registered', 2, '[2]'), (5, 'Guest', 1, '[9]')",
    // The choice type's plugin, installed and enabled as on a shop: a field's save refuses a type no plugin answers for.
    "INSERT INTO `#__extensions` (`extension_id`, `name`, `type`, `element`, `folder`, `client_id`, `enabled`, `access`, `params`) VALUES (900, 'plg_alfa-item-fields_choice', 'plugin', 'choice', 'alfa-item-fields', 0, 1, 1, '{}')",
] as $statement) {
    $db->setQuery($statement)->execute();
}

$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
\Joomla\CMS\Factory::$application = $app;
$app->loadIdentity(new \Joomla\CMS\User\User(42));
$app->loadLanguage();
(new ReflectionMethod(\Joomla\CMS\Application\CMSApplication::class, 'loadLibraryLanguage'))->invoke($app);
$language = $app->getLanguage();
$readIni = static fn (string $file): array => array_map(static fn (string $text): string => str_replace('\\"', '"', $text), parse_ini_file($file, false, INI_SCANNER_RAW) ?: []);
$strings = new ReflectionProperty(\Joomla\CMS\Language\Language::class, 'strings');
$strings->setValue($language, $readIni($adminLanguage) + $readIni($choiceLanguage) + $strings->getValue($language));
$app->loadDocument();
(new ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
    ->setValue($app, (object) ['template' => 'atum', 'params' => new \Joomla\Registry\Registry(), 'parent' => '', 'inheritable' => 0]);
$app->set('themeInherits', '');
(new ReflectionProperty(\Joomla\CMS\Component\ComponentHelper::class, 'components'))->setValue(null, [
    'com_alfa' => new \Joomla\CMS\Component\ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}']),
    'com_media' => new \Joomla\CMS\Component\ComponentRecord(['id' => 2, 'option' => 'com_media', 'enabled' => 1, 'params' => '{"image_extensions":"jpg,png,webp","restrict_uploads_extensions":"jpg,png,webp"}']),
    'com_languages' => new \Joomla\CMS\Component\ComponentRecord(['id' => 3, 'option' => 'com_languages', 'enabled' => 1, 'params' => json_encode(['site' => 'en-GB', 'administrator' => 'en-GB'])]),
]);

$schema = \Alfa\Component\Alfa\Administrator\Helper\SyncHelper::languageSchema();

foreach (['#__alfa_categories', '#__alfa_item_fields', '#__alfa_item_field_values'] as $table) {
    \Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper::ensureLangSchema(tableName: $table, primaryColumnName: $schema[$table]['pk'], fields: $schema[$table]['fields']);
}

// Every product whose rows a save asks to be made again now: an index of the run's own, registered on the seam the
// shop's extensions use, hears the same products the shop's own indexes are asked for.
$recorder = new class () implements ProjectionInterface {
    /** @var list<int> */
    public array $rebuilt = [];

    public function syncItem(int $itemId): void
    {
        $this->rebuilt[] = $itemId;
    }

    public function syncItems(array $itemIds): void
    {
        array_push($this->rebuilt, ...array_map('intval', $itemIds));
    }

    public function deleteForItem(int $itemId): void
    {
    }

    public function syncItemsOrFail(array $itemIds): void
    {
        $this->syncItems($itemIds);
    }

    public function deleteForItems(array $itemIds): void
    {
    }
};
$app->getDispatcher()->addListener('onCollectCatalogProjections', static function (CollectCatalogProjectionsEvent $event) use ($recorder): void {
    $event->addProjection('suite.recorder', $recorder);
});

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$stateKey = 'com_alfa.edit.itemfield.data';

/** A save as the field's controller makes it: the post validated by the model's form, then saved. */
$save = static function (array $post) use ($factory, $app, $stateKey): array {
    $app->getInput()->post->set('jform', $post);
    $model = $factory->createModel('Itemfield', 'Administrator', ['ignore_request' => true]);
    $model->setState('itemfield.id', (int) ($post['id'] ?? 0));
    $valid = $model->validate($model->getForm($post, false), $post);

    if ($valid === false) {
        return ['saved' => false, 'id' => 0, 'error' => implode(' ', array_map(static fn (mixed $error): string => $error instanceof \Throwable ? $error->getMessage() : (string) $error, $model->getErrors()))];
    }

    $saved = $model->save($valid);
    $app->setUserState($stateKey, null);

    return ['saved' => $saved, 'id' => (int) $model->getState('itemfield.id'), 'error' => $saved ? '' : (string) $model->getError()];
};

/**
 * The field's screen as the edit form draws it: its own fields, its name in each language (which its name field reads
 * from the field's texts) and the rows of its Values tab.
 */
$screen = static function (int $id) use ($factory, $db): array {
    $model = $factory->createModel('Itemfield', 'Administrator', ['ignore_request' => true]);
    $model->setState('itemfield.id', $id);
    $form = $model->getForm([], true);
    $rows = array_values(array_map(static fn (mixed $row): array => (array) $row, (array) $form->getValue('values')));
    $post = [];

    foreach (['id', 'type', 'searchable', 'state', 'filterable', 'informational'] as $name) {
        $post[$name] = $form->getValue($name);
    }

    foreach (['en_gb', 'el_gr'] as $language) {
        $post['name_' . $language] = (string) $db->setQuery('SELECT ' . $db->quoteName('name') . ' FROM ' . $db->quoteName('#__alfa_item_fields_' . $language)
            . ' WHERE ' . $db->quoteName('id_item_field') . ' = ' . $id)->loadResult();
    }

    $post['name'] = $post['name_en_gb'];
    $post['values'] = array_combine(array_map(static fn (int $n): string => 'values' . $n, array_keys($rows)), $rows);

    return $post;
};

$row = static fn (string $en, string $el, string $code, int $state): array => ['id' => 0, 'name' => ['en_gb' => $en, 'el_gr' => $el], 'code' => $code, 'state' => $state];

// The run's two fields: Colour, searchable, with Navy, White (no Greek name), Grey (not published) and Red; Material,
// not searchable, with Cotton and Wool (no code).
$colour = $save(['name' => 'Colour', 'name_en_gb' => 'Colour', 'name_el_gr' => 'Χρώμα', 'type' => 'choice', 'searchable' => 1, 'state' => 1, 'id' => 0,
    'values' => ['values0' => $row('Navy', 'Μπλε', 'navy', 1), 'values1' => $row('White', '', 'white', 1), 'values2' => $row('Grey', 'Γκρι', 'grey', 0), 'values3' => $row('Red', 'Κόκκινο', 'red', 1)]]);
$material = $save(['name' => 'Material', 'name_en_gb' => 'Material', 'name_el_gr' => 'Υλικό', 'type' => 'choice', 'searchable' => 0, 'state' => 1, 'id' => 0,
    'values' => ['values0' => $row('Cotton', 'Βαμβάκι', 'cotton', 1), 'values1' => $row('Wool', 'Μαλλί', '', 1)]]);
$colourId = $colour['id'];
$materialId = $material['id'];
$idOf = static fn (int $fieldId, string $code): int => (int) ItemFieldValueService::byCode(fieldId: $fieldId, code: $code);
[$navy, $white, $grey, $red] = array_map(static fn (string $code): int => $idOf($colourId, $code), ['navy', 'white', 'grey', 'red']);
$cotton = $idOf($materialId, 'cotton');
$wool = (int) (array_column(ItemFieldValueService::read(fieldId: $materialId), 'id')[1] ?? 0);

$check('the run\'s fields and values are saved', [$colour['saved'], $colour['error'], $material['saved'], \count(array_filter([$navy, $white, $grey, $red, $cotton, $wool]))], [true, '', true, 6]);

// The run's products: 701 carries Navy as a variant's value, 702 as an option, 703 as a specification and is not
// published; 704 offers White, 705 Grey, 706 Cotton; 707 carries nothing.
foreach ([701 => 1, 702 => 1, 703 => 0, 704 => 1, 705 => 1, 706 => 1, 707 => 1] as $itemId => $state) {
    $db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_items') . ' (' . implode(', ', $db->quoteName(['id', 'id_category_default', 'modified', 'state'])) . ') VALUES ('
        . $itemId . ", 0, '2026-12-01 00:00:00', " . $state . ')')->execute();
}

$db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_item_combinations') . ' (' . implode(', ', $db->quoteName(['id', 'item_id', 'signature', 'state'])) . ") VALUES (801, 701, 'navy', 1)")->execute();
$db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_item_combination_values') . ' (' . implode(', ', $db->quoteName(['combination_id', 'value_id'])) . ') VALUES (801, ' . $navy . ')')->execute();

foreach ([[702, $navy], [704, $white], [705, $grey], [706, $cotton]] as [$itemId, $valueId]) {
    $db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_item_option_values') . ' (' . implode(', ', $db->quoteName(['item_id', 'value_id'])) . ') VALUES (' . $itemId . ', ' . $valueId . ')')->execute();
}

$db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_item_info_values') . ' (' . implode(', ', $db->quoteName(['item_id', 'value_id'])) . ') VALUES (703, ' . $navy . ')')->execute();

/** The filter rows of the run's products made again, as the catalogue job makes them: value ids by product. */
$filterRows = static function (array $itemIds) use ($db): array {
    (new ItemFieldValueProjection())->syncItems($itemIds);
    $out = [];

    foreach ($itemIds as $itemId) {
        $out[$itemId] = array_map('intval', $db->setQuery('SELECT ' . $db->quoteName('value_id') . ' FROM ' . $db->quoteName('#__alfa_item_field_value_index')
            . ' WHERE ' . $db->quoteName('item_id') . ' = ' . (int) $itemId . ' ORDER BY ' . $db->quoteName('value_id'))->loadColumn() ?: []);
    }

    return $out;
};

$check('the filter rows hold each product\'s published values; 705 offers only Grey, not published, and has none', $filterRows([701, 702, 703, 704, 705, 706, 707]), [
    701 => [$navy], 702 => [$navy], 703 => [$navy], 704 => [$white], 705 => [], 706 => [$cotton], 707 => [],
]);

/** Every product's marks cleared and its words written, the run's index emptied: what follows is the next save's. */
$fresh = static function () use ($db, $recorder): void {
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_items') . ' SET ' . $db->quoteName('projection_dirty_at') . ' = NULL, ' . $db->quoteName('search_build') . ' = 1')->execute();
    $recorder->rebuilt = [];
};

/** What the last save reached: the products marked owed or rebuilt at once, and the products whose words are owed. */
$reached = static function () use ($db, $recorder): array {
    $marked = array_map('intval', $db->setQuery('SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__alfa_items') . ' WHERE ' . $db->quoteName('projection_dirty_at') . ' IS NOT NULL')->loadColumn() ?: []);
    $products = array_values(array_unique(array_merge($marked, $recorder->rebuilt)));
    sort($products);
    $words = array_map('intval', $db->setQuery('SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__alfa_items') . ' WHERE ' . $db->quoteName('search_build') . ' = 0 ORDER BY ' . $db->quoteName('id'))->loadColumn() ?: []);

    return ['products' => $products, 'words' => $words];
};

/** A value as stored: its row and its English text, alias included, as the bytes the table holds. */
$bytes = static fn (int $valueId): array => [
    $db->setQuery('SELECT ' . implode(', ', $db->quoteName(['code', 'params', 'state', 'ordering'])) . ' FROM ' . $db->quoteName('#__alfa_item_field_values') . ' WHERE ' . $db->quoteName('id') . ' = ' . $valueId)->loadAssoc(),
    $db->setQuery('SELECT ' . implode(', ', $db->quoteName(['name', 'alias'])) . ' FROM ' . $db->quoteName('#__alfa_item_field_values_en_gb') . ' WHERE ' . $db->quoteName('id_item_field_value') . ' = ' . $valueId)->loadAssoc(),
];

/** The rows of a screen with one value's row changed. */
$withRow = static function (array $post, int $valueId, callable $change): array {
    foreach ($post['values'] as $key => $value) {
        if ((int) $value['id'] === $valueId) {
            $post['values'][$key] = $change($value);
        }
    }

    return $post;
};

// [VS1]
echo "VS1 nothing changed\n";

// Navy's address made by hand once, the places set apart and Red's settings stored as another writer stored them: a
// value written again would come back with the address made from its name, the places counted from 0 and the settings
// written the save's way.
$db->setQuery('UPDATE ' . $db->quoteName('#__alfa_item_field_values_en_gb') . ' SET ' . $db->quoteName('alias') . " = 'navy-by-hand' WHERE " . $db->quoteName('id_item_field_value') . ' = ' . $navy)->execute();

foreach ([$navy => 10, $white => 20, $grey => 30, $red => 40] as $valueId => $place) {
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_item_field_values') . ' SET ' . $db->quoteName('ordering') . ' = ' . $place . ' WHERE ' . $db->quoteName('id') . ' = ' . $valueId)->execute();
}

$db->setQuery('UPDATE ' . $db->quoteName('#__alfa_item_field_values') . ' SET ' . $db->quoteName('params') . ' = ' . $db->quote('{"swatch_image": "images/red.png"}') . ' WHERE ' . $db->quoteName('id') . ' = ' . $red)->execute();
$before = array_map($bytes, [$navy, $white, $grey, $red]);
$fresh();
$same = $save($screen($colourId));
$check('[VS1] ★ the screen saved as drawn: saved, no product reached, no word owed', [$same['saved'], $same['error'], $reached()], [true, '', ['products' => [], 'words' => []]]);
$check('[VS1] ★ no value written: Navy\'s address by hand, the places 10 to 40 and Red\'s stored settings as they were', array_map($bytes, [$navy, $white, $grey, $red]), $before);
$revision = CatalogueRevision::current();
$fresh();
$service = ItemFieldValueService::of(fieldId: $colourId)->change(valueId: $navy, fields: ['name_en_gb' => 'Navy', 'name_el_gr' => 'Μπλε', 'code' => 'navy', 'state' => 1, 'ordering' => 10])->save();
$noGreek = ItemFieldValueService::of(fieldId: $colourId)->change(valueId: $white, fields: ['name_el_gr' => ''])->save();
$noCode = ItemFieldValueService::of(fieldId: $materialId)->change(valueId: $wool, fields: ['code' => ''])->save();
$sameSettings = ItemFieldValueService::of(fieldId: $colourId)->change(valueId: $red, fields: ['valueparams' => ['swatch_image' => 'images/red.png']])->save();
$check('[VS1] ★ the service given the fields the value holds: saved, nothing changed, no product, the revision where it was; an empty name where it has none, an empty code where it has none, the settings it holds as another writer stored them, nothing changed', [
    $service->saved, $service->changed, $noGreek->changed, $noCode->changed, $sameSettings->changed, $bytes($red)[0]['params'], $reached(), CatalogueRevision::current() === $revision,
], [true, [], [], [], [], '{"swatch_image": "images/red.png"}', ['products' => [], 'words' => []], true]);

// [VS2]
echo "VS2 a value renamed, the field in the search\n";
$fresh();
$renamed = $save($withRow($screen($colourId), $navy, static fn (array $value): array => ['name' => ['en_gb' => 'Navy blue'] + $value['name']] + $value));
$check('[VS2] ★ Navy renamed in English: the products that carry it as a variant\'s value, an option and a specification (703 not published), and their words; no other', [
    $renamed['saved'], $reached(), $bytes($navy)[1],
], [true, ['products' => [701, 702, 703], 'words' => [701, 702, 703]], ['name' => 'Navy blue', 'alias' => 'navy-blue']]);
$fresh();
$save($withRow($screen($colourId), $navy, static fn (array $value): array => ['name' => ['el_gr' => 'Σκούρο μπλε'] + $value['name']] + $value));
$check('[VS2] ★ renamed in Greek only: the same products and words', $reached(), ['products' => [701, 702, 703], 'words' => [701, 702, 703]]);

$fresh();
$twice = ItemFieldValueService::of(fieldId: $colourId)->change(valueId: $navy, fields: ['name_en_gb' => 'Ink'])->change(valueId: $navy, fields: ['name_en_gb' => 'Navy blue'])->save();
$check('[VS2] ★ two changes of one value in one save, the second compared with what the first wrote: the name the second gives, Navy\'s products', [
    $twice->changed, $bytes($navy)[1]['name'], $reached(),
], [[$navy], 'Navy blue', ['products' => [701, 702, 703], 'words' => [701, 702, 703]]]);

// [VS3]
echo "VS3 a value renamed, the field not in the search\n";
$fresh();
$save($withRow($screen($materialId), $cotton, static fn (array $value): array => ['name' => ['en_gb' => 'Organic cotton'] + $value['name']] + $value));
$check('[VS3] ★ Cotton renamed: no product, no word; the name written', [$reached(), $bytes($cotton)[1]['name']], [['products' => [], 'words' => []], 'Organic cotton']);

// [VS4]
echo "VS4 an unpublished value renamed\n";
$fresh();
$save($withRow($screen($colourId), $grey, static fn (array $value): array => ['name' => ['en_gb' => 'Slate'] + $value['name']] + $value));
$check('[VS4] ★ Grey, not published, renamed: no product, no word; the name written', [$reached(), $bytes($grey)[1]['name']], [['products' => [], 'words' => []], 'Slate']);

// [VS5]
echo "VS5 a code changed\n";
$fresh();
$revision = CatalogueRevision::current();
$save($withRow($screen($colourId), $navy, static fn (array $value): array => ['code' => 'navy-blue'] + $value));
$check('[VS5] ★ Navy\'s code changed: no product, no word; the code written, the revision moved', [$reached(), $bytes($navy)[0]['code'], CatalogueRevision::current() > $revision], [['products' => [], 'words' => []], 'navy-blue', true]);

// [VS6]
echo "VS6 the type's settings of a value\n";
$fresh();
$revision = CatalogueRevision::current();
$swatch = ItemFieldValueService::of(fieldId: $colourId)->change(valueId: $white, fields: ['valueparams' => ['swatch_image' => 'images/white.png']])->save();
$check('[VS6] ★ White\'s swatch changed: no product, no word; the settings written, the revision moved', [
    $swatch->changed, $reached(), json_decode((string) $bytes($white)[0]['params'], true), CatalogueRevision::current() > $revision,
], [[$white], ['products' => [], 'words' => []], ['swatch_image' => 'images/white.png'], true]);

// [VS7]
echo "VS7 the order\n";
$fresh();
$revision = CatalogueRevision::current();
$moved = $screen($colourId);
$rows = array_values($moved['values']);
$moved['values'] = ['values0' => $rows[3], 'values1' => $rows[0], 'values2' => $rows[1], 'values3' => $rows[2]];
$navyText = $bytes($navy)[1];
$save($moved);
$check('[VS7] ★ Red moved first: no product, no word; the places written in the new order, the names and addresses as they were; the revision moved', [
    $reached(),
    array_column(ItemFieldValueService::read(fieldId: $colourId), 'id'),
    $bytes($navy)[1] === $navyText,
    CatalogueRevision::current() > $revision,
], [['products' => [], 'words' => []], [$red, $navy, $white, $grey], true, true]);

// [VS10]
echo "VS10 a value created\n";

// The places set apart again, then a new row added at the end of the list as it stands.
foreach ([$red => 10, $navy => 20, $white => 30, $grey => 40] as $valueId => $place) {
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_item_field_values') . ' SET ' . $db->quoteName('ordering') . ' = ' . $place . ' WHERE ' . $db->quoteName('id') . ' = ' . $valueId)->execute();
}

$fresh();
$added = $screen($colourId);
$added['values']['values' . \count($added['values'])] = $row('Black', 'Μαύρο', 'black', 1);
$save($added);
$black = $idOf($colourId, 'black');
$check('[VS10] ★ a value added at the end: no product, no word; the others keep their places, the new one goes last', [
    $reached(),
    array_map(static fn (array $value): array => [$value['id'], $value['ordering']], ItemFieldValueService::read(fieldId: $colourId)),
], [['products' => [], 'words' => []], [[$red, 10], [$navy, 20], [$white, 30], [$grey, 40], [$black, 41]]]);
$fresh();
$first = $screen($colourId);
$first['values'] = ['values9' => $row('Green', 'Πράσινο', 'green', 1)] + $first['values'];
$save($first);
$green = $idOf($colourId, 'green');
$check('[VS10] ★ a value added first: no product, no word; the new one first and the others after it in their order', [
    $reached(), array_column(ItemFieldValueService::read(fieldId: $colourId), 'id'),
], [['products' => [], 'words' => []], [$green, $red, $navy, $white, $grey, $black]]);

// [VS8]
echo "VS8 published and unpublished\n";
$fresh();
$save($withRow($screen($colourId), $navy, static fn (array $value): array => ['state' => 0] + $value));
$check('[VS8] ★ Navy unpublished: the products that carry it in the three ways, 703 not published too, and their words; no other', $reached(), ['products' => [701, 702, 703], 'words' => [701, 702, 703]]);
$check('[VS8] ★ their filter rows made again: Navy gone from each', $filterRows([701, 702, 703]), [701 => [], 702 => [], 703 => []]);
$fresh();
$save($withRow($screen($colourId), $navy, static fn (array $value): array => ['state' => 1] + $value));
$check('[VS8] ★ published again: the same products and words, and their filter rows hold it again', [$reached(), $filterRows([701, 702, 703])], [
    ['products' => [701, 702, 703], 'words' => [701, 702, 703]], [701 => [$navy], 702 => [$navy], 703 => [$navy]],
]);
$fresh();
$save($withRow($screen($colourId), $grey, static fn (array $value): array => ['state' => 1] + $value));
$check('[VS8] ★ Grey published: 705 alone, and its words; its filter rows then hold Grey', [$reached(), $filterRows([705])], [['products' => [705], 'words' => [705]], [705 => [$grey]]]);
$fresh();
$save($withRow($screen($materialId), $cotton, static fn (array $value): array => ['state' => 0] + $value));
$check('[VS8] ★ Cotton unpublished, its field not in the search: 706\'s filter rows, not its words', [$reached(), $filterRows([706])], [['products' => [706], 'words' => []], [706 => []]]);

// [VS9]
echo "VS9 a value removed\n";

// Red, which no product uses, chosen in a cart line and preselected by the related link of 707 to 704 (a value 704
// offered once).
$db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_cart_item_fields') . ' (' . implode(', ', $db->quoteName(['id_cart_item', 'id_item_field', 'id_item_field_value'])) . ') VALUES (1, ' . $colourId . ', ' . $red . ')')->execute();
$db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_items_links') . ' (' . implode(', ', $db->quoteName(['item_id', 'linked_item_id', 'link_type', 'linked_combination_id', 'ordering'])) . ") VALUES (707, 704, 'related', 0, 0)")->execute();
$db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_items_link_values') . ' (' . implode(', ', $db->quoteName(['item_id', 'linked_item_id', 'link_type', 'field_id', 'value_id'])) . ") VALUES (707, 704, 'related', " . $colourId . ', ' . $red . ')')->execute();
$fresh();
$withoutRed = $screen($colourId);
$withoutRed['values'] = array_filter($withoutRed['values'], static fn (array $value): bool => (int) $value['id'] !== $red);
$gone = $save($withoutRed);
$count = static fn (string $table, string $column, int $valueId): int => (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($table) . ' WHERE ' . $db->quoteName($column) . ' = ' . $valueId)->loadResult();
$check('[VS9] ★ Red removed: no product, no word; the value, its cart selection and the related link\'s preselection gone', [
    $gone['saved'], $reached(), $bytes($red)[0], $count('#__alfa_cart_item_fields', 'id_item_field_value', $red), $count('#__alfa_items_link_values', 'value_id', $red),
], [true, ['products' => [], 'words' => []], null, 0, 0]);

// [VS11]
echo "VS11 the field itself\n";
$fresh();
$save(['name' => 'Color', 'name_en_gb' => 'Color'] + $screen($colourId));
$check('[VS11] ★ Colour renamed while searchable: the products with a published value of it (705 now holds Grey), and their words', $reached(), ['products' => [701, 702, 703, 704, 705], 'words' => [701, 702, 703, 704, 705]]);
$fresh();
$save(['name' => 'Fabric', 'name_en_gb' => 'Fabric'] + $screen($materialId));
$check('[VS11] ★ Material renamed, not searchable: no product', $reached(), ['products' => [], 'words' => []]);
$fresh();
$save(['filterable' => 1] + $screen($colourId));
$check('[VS11] ★ Colour made a filter, a setting the storefront reads as it is: no product', [(int) $screen($colourId)['filterable'], $reached()], [1, ['products' => [], 'words' => []]]);
$save($withRow($screen($materialId), $cotton, static fn (array $value): array => ['state' => 1] + $value));
$filterRows([706]);
$fresh();
$save(['searchable' => 1] + $screen($materialId));
$check('[VS11] ★ Material made searchable: 706, which holds Cotton, and its words', $reached(), ['products' => [706], 'words' => [706]]);
$save(['searchable' => 0] + $screen($materialId));
$fieldModel = static fn () => $factory->createModel('Itemfield', 'Administrator', ['ignore_request' => true]);
$fresh();
$ids = [$materialId];
$fieldModel()->publish($ids, 0);
$check('[VS11] ★ Material unpublished from the list, not searchable: no product', $reached(), ['products' => [], 'words' => []]);
$ids = [$materialId];
$fieldModel()->publish($ids, 1);
$fresh();
$ids = [$colourId];
$fieldModel()->publish($ids, 0);
$check('[VS11] ★ Colour unpublished from the list, searchable: its products and their words', $reached(), ['products' => [701, 702, 703, 704, 705], 'words' => [701, 702, 703, 704, 705]]);
$ids = [$colourId];
$fieldModel()->publish($ids, 1);

// [VS12]
echo "VS12 one save of several changes\n";
$fresh();
$several = $withRow($screen($colourId), $navy, static fn (array $value): array => ['name' => ['en_gb' => 'Midnight'] + $value['name']] + $value);
$several = $withRow($several, $grey, static fn (array $value): array => ['state' => 0] + $value);
$several = $withRow($several, $white, static fn (array $value): array => ['code' => 'snow'] + $value);
$rows = array_values($several['values']);
$several['values'] = array_combine(array_map(static fn (int $n): string => 'values' . $n, array_keys($rows)), array_reverse($rows));
$save($several);
$check('[VS12] ★ Navy renamed, Grey unpublished, White\'s code changed, the list reversed: Navy\'s products and Grey\'s, and their words; not White\'s', $reached(), [
    'products' => [701, 702, 703, 705], 'words' => [701, 702, 703, 705],
]);

echo "\nfield values save reach: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
