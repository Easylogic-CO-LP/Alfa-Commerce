<?php

/**
 * EVERY RECORD PICKER OF THE PRODUCT FORM FOLLOWS ONE RULE (RecordPickerPolicy).
 *
 * A published record is listed plainly. An unpublished one, or one before its start or after its end, is listed and
 * marked, and may be chosen. An archived or trashed one is listed only while the product holds it, marked; a save keeps
 * it, and no save chooses it anew. A page section that does not apply to the product's categories as saved is listed,
 * marked, chosen only while a row holds it. The words of each mark are one sentence of the language file, the same in
 * every picker: the labels, the Replaces picker of the Sections tab, the categories, the manufacturers, the shipping
 * methods and the related products.
 *
 *   [PS1] ★ the rule by state and dates: listed, offered as a new choice, chosen while held; a section that does not apply.
 *   [PS2] ★ the same words everywhere: each reason's sentence after the record's name, none for a published record.
 *   [PS3] ★ the Labels tab: every label it may tick, marked by state or dates; an archived or trashed one only where ticked.
 *   [PS4] ★ the Labels tab saved as drawn keeps an archived and a trashed label; unticked, one goes.
 *   [PS5] ★ a label archived is never a new tick; an unpublished one or one before its start is.
 *   [PS6] ★ the products list's batch: a label or a manufacturer archived is refused as a new choice; setting a
 *         manufacturer or a category keeps an archived one the product holds.
 *   [PS7] ★ the manufacturers: listed, marked, kept on a save as drawn, refused as a new choice, dropped when left out.
 *   [PS8] ★ the categories: the same.
 *   [PS9] ★ the shipping methods: the same, the form's save refusing a method it does not offer.
 *   [PS10] ★ the storefront: a page section that does not apply to the product is drawn nowhere, a row of the product
 *          in its place included, and that row hiding it changes nothing; a row in the place of one that applies hides it.
 *   [PS11] ★ the Replaces picker: the page sections marked, the one that does not apply marked and disabled where no row
 *          holds it, an archived one listed only in the row that holds it, a trashed one not at all.
 *   [PS12] ★ a section's row: a new row in the place of a section that does not apply or is archived is refused with
 *          the reason; an unpublished one is taken, and one whose section the categories saved with it reach; the rows
 *          a product holds are kept; one removed cannot come back.
 *   [PS13] ★ the marks follow the categories saved, as the field's description says; a product saved into the categories
 *          a kept row's section reaches has that row drawn again by itself.
 *   [PS14] ★ Try names a product's row in the place of a section that does not apply, and never says it hides it.
 *   [PS15] ★ the related products: a product in the trash named marked, a link to it kept, never linked anew.
 *
 * Joomla's administrator application, with a database that answers one language and nothing else: on a site whose
 * database is MySQL (an installed copy), the site's own database server under a table prefix of the run's own (zpicker,
 * six letters and digits, and _), the tables dropped when it ends; in this repository, SQLite in memory. Both are the run
 * kept apart of tests/harness/IsolatedRun.php. The products and every record they pick are the run's own; nothing is
 * written to a shop.
 *
 * The product form, the forms that name the language tables (SyncHelper), the pickers' layouts and their scripts and
 * styles are the component's files, which Joomla reads from the docroot. Run from this repository, the docroot's
 * administrator/components/com_alfa and media/com_alfa must be this copy's (links to its administrator and media
 * folders): another install's files would test this copy's code against them. A docroot that is not this copy's is
 * refused before anything runs.
 *
 *   php tests/admin/picker-states-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/picker-states-suite.php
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
$installSql = $installed ? $component . '/sql/install.mysql.utf8.sql' : $component . '/administrator/sql/install.mysql.utf8.sql';
$adminLanguage = $installed ? $docroot . '/administrator/language/en-GB/com_alfa.ini' : $component . '/administrator/languages/en-GB/com_alfa.ini';
$siteLanguage = $installed ? $docroot . '/language/en-GB/com_alfa.ini' : $component . '/site/languages/en-GB/com_alfa.ini';

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

if (!$installed && (realpath($docroot . '/administrator/components/com_alfa') !== realpath($component . '/administrator')
    || realpath($docroot . '/media/com_alfa') !== realpath($component . '/media'))) {
    fwrite(STDERR, "The docroot's administrator/components/com_alfa and media/com_alfa are not this copy's: Joomla would read their forms, layouts, scripts and styles, not these. Link them to this copy's administrator and media folders, or run the installed copy.\n");
    exit(2);
}

$settings = ['secret' => 'picker-states-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none', 'lifetime' => 15,
    'offset' => 'UTC', 'caching' => 0, 'cache_handler' => 'file', 'error_reporting' => 'default', 'sitename' => 'Shop', 'access' => 1,
    'session_metadata' => false, 'editor' => 'none'];

$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa&view=item&layout=edit&id=1';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

define('_JEXEC', 1);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';
require_once \dirname(__DIR__) . '/harness/SiteTemplate.php';

use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;

$run = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zpicker', settings: $settings);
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
    // The template styles: the trial reads the site's for the overrides it notes, and the run has none; the
    // administrator's default, Joomla's own (Atum), is the one its layouts draw with (harness SiteTemplate).
    'CREATE TABLE `#__template_styles` (`id` INTEGER PRIMARY KEY, `template` VARCHAR(50), `client_id` INTEGER, `home` CHAR(7), `title` VARCHAR(255), `inheritable` INTEGER, `parent` VARCHAR(50), `params` TEXT)' . $own,
    "INSERT INTO `#__template_styles` VALUES (1, 'atum', 1, '1', 'Atum - Default', 1, '', '{}')",
    // Joomla's batch reads the content type of what it changes; the run's products have none.
    'CREATE TABLE `#__content_types` (`type_id` INTEGER PRIMARY KEY, `type_title` VARCHAR(255), `type_alias` VARCHAR(400), `table` VARCHAR(2048), `rules` TEXT, `field_mappings` TEXT, `router` VARCHAR(255), `content_history_options` VARCHAR(5120))' . $own,
    'INSERT INTO `#__assets` VALUES (1, 0, 0, 3, 0, \'root.1\', \'Root Asset\', \'{"core.admin":{"8":1}}\'), (2, 1, 1, 2, 1, \'com_alfa\', \'com_alfa\', \'{}\')',
    "INSERT INTO `#__languages` VALUES (1, 0, 'en-GB', 'English', 'English', 'en', 'en_gb', '', '', '', '', 1, 1, 1)",
    "INSERT INTO `#__usergroups` VALUES (1, 0, 1, 8, 'Public'), (9, 1, 2, 3, 'Guest'), (2, 1, 4, 5, 'Registered'), (8, 1, 6, 7, 'Super Users')",
    "INSERT INTO `#__users` VALUES (42, 'Staff', 'staff', 'staff@shop.example', 0, '{}')",
    'INSERT INTO `#__user_usergroup_map` VALUES (42, 8)',
    "INSERT INTO `#__viewlevels` VALUES (1, 'Public', 0, '[1]'), (2, 'Registered', 2, '[2]'), (5, 'Guest', 1, '[9]')",
    // The plain editor, Joomla's own, for the section rows' bodies.
    "INSERT INTO `#__extensions` (`extension_id`, `name`, `type`, `element`, `folder`, `client_id`, `enabled`, `access`, `params`, `ordering`, `state`) VALUES (901, 'plg_editors_none', 'plugin', 'none', 'editors', 0, 1, 1, '{}', 0, 0)",
] as $statement) {
    $db->setQuery($statement)->execute();
}

// Every other table of the site (Joomla's own, what its code reads during a request), the run's own and empty.
$run->siteTables();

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
$strings->setValue($language, $readIni($adminLanguage) + (is_file($siteLanguage) ? $readIni($siteLanguage) : []) + $strings->getValue($language));
$app->loadDocument();
// The template the layouts draw with (harness SiteTemplate).
SiteTemplate::pin($app);
// Joomla's components, as a suite of a run sets them: the component's settings take the run's folders too.
IsolatedRun::components([
    'com_alfa' => new \Joomla\CMS\Component\ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}']),
    'com_media' => new \Joomla\CMS\Component\ComponentRecord(['id' => 2, 'option' => 'com_media', 'enabled' => 1, 'params' => '{"image_extensions":"jpg,png,webp","restrict_uploads_extensions":"jpg,png,webp"}']),
    'com_languages' => new \Joomla\CMS\Component\ComponentRecord(['id' => 3, 'option' => 'com_languages', 'enabled' => 1, 'params' => json_encode(['site' => 'en-GB', 'administrator' => 'en-GB'])]),
]);

$schema = \Alfa\Component\Alfa\Administrator\Helper\SyncHelper::languageSchema();

foreach ($schema as $table => $definition) {
    \Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper::ensureLangSchema(tableName: $table, primaryColumnName: $definition['pk'], fields: $definition['fields']);
}


// The plain editor's classes, which Joomla's autoload of installed extensions would name.
\JLoader::registerNamespace('Joomla\\Plugin\\Editors\\None', JPATH_PLUGINS . '/editors/none/src');
$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$app->set('offset', 'UTC');

// The reason a save stopped, as the component logs it: a refused save says why in the model's error, a save that
// stopped in its transaction only in the log.
$logged = [];
\Joomla\CMS\Log\Log::addLogger(['logger' => 'callback', 'callback' => static function (\Joomla\CMS\Log\LogEntry $entry) use (&$logged): void {
    if ($entry->priority <= \Joomla\CMS\Log\Log::ERROR) {
        $logged[] = $entry->message;
    }
}], \Joomla\CMS\Log\Log::ALL, ['com_alfa']);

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
// An arm that stops counts as failed, with what stopped it, and the next arm runs.
$stopped = static function (string $arm, \Throwable $e) use (&$fail): void {
    $fail++;
    echo "  FAIL  [{$arm}] stopped: " . \get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
};

echo "One rule for every record picker of the product form\n" . str_repeat('=', 70) . "\n";

$now = \Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition::now();
$day = static fn (int $days): string => gmdate('Y-m-d H:i:s', strtotime($now . ' UTC') + $days * 86400);
$stamp = '2026-01-01 00:00:00';
$text = static fn (string $key): string => \Joomla\CMS\Language\Text::_($key);
// The words of each reason, as the language file says them.
$mark = static fn (string $reason): string => $text('COM_ALFA_PICKER_MARK_' . $reason);
$marked = static fn (string $name, string $reason): string => $name . ' (' . $mark($reason) . ')';

// THE RUN'S RECORDS, each with its number: the categories Shirts, Hats, Old shirts (archived once the products hold it),
// Bin (in the trash) and Draft (unpublished); the manufacturers Acme, Draft maker, Old maker (archived once held) and
// Bin maker; the labels Plain, Draft, Soon (before its start), Over (after its end), Old and Bin (archived and trashed
// once held); the page sections Delivery (every product), Care (Shirts), Sizing (Hats), Draft, Old (archived once held),
// Bin and Soon; the shipping methods Courier, Draft courier, Old courier (archived once held) and Bin courier.
$named = static function (string $table, string $langPk, int $id, array $row, array $texts) use ($db): void {
    $record = (object) (['id' => $id] + $row);
    $db->insertObject($table, $record);
    $words = (object) ([$langPk => $id] + $texts);
    $db->insertObject($table . '_en_gb', $words);
};

foreach ([[10, 'Shirts', 1], [11, 'Hats', 1], [12, 'Old shirts', 1], [13, 'Bin', -2], [14, 'Draft', 0]] as [$id, $name, $state]) {
    $named('#__alfa_categories', 'id_category', $id, ['parent_id' => 0, 'state' => $state, 'modified' => $stamp, 'meta_data' => '{}', 'layouts' => '{}', 'list_options' => '{}'], ['name' => $name, 'alias' => strtolower(str_replace(' ', '-', $name))]);
}

foreach ([[20, 'Acme', 1], [21, 'Draft maker', 0], [22, 'Old maker', 1], [23, 'Bin maker', -2]] as [$id, $name, $state]) {
    $named('#__alfa_manufacturers', 'id_manufacturer', $id, ['meta_data' => '{}', 'state' => $state, 'modified' => $stamp, 'ordering' => $id], ['name' => $name, 'alias' => strtolower(str_replace(' ', '-', $name))]);
}

foreach ([[30, 'Plain', 1, null, null], [31, 'Draft', 0, null, null], [32, 'Soon', 1, $day(10), null], [33, 'Over', 1, null, $day(-10)], [34, 'Old', 1, null, null], [35, 'Bin', 1, null, null]] as [$id, $name, $state, $up, $down]) {
    $named('#__alfa_labels', 'id_label', $id, ['state' => $state, 'publish_up' => $up, 'publish_down' => $down, 'modified' => $stamp, 'ordering' => $id], ['name' => $name]);
}

foreach ([[40, 'delivery', 'Delivery', 1, null, []], [41, 'care', 'Care', 1, null, [10]], [42, 'sizing', 'Sizing', 1, null, [11]], [43, 'draft', 'Draft', 0, null, []],
    [44, 'old', 'Old', 1, null, []], [45, 'bin', 'Bin', -2, null, [11]], [46, 'soon', 'Soon', 1, $day(10), []]] as [$id, $key, $title, $state, $up, $categories]) {
    $named('#__alfa_page_sections', 'id_page_section', $id, ['section_key' => $key, 'placement' => 'sections', 'state' => $state, 'publish_up' => $up, 'access' => 1, 'with_subcategories' => 1, 'modified' => $stamp, 'ordering' => $id], ['title' => $title, 'body' => '<p>The shop\'s ' . strtolower($title) . '.</p>']);

    foreach ($categories as $category) {
        $link = (object) ['page_section_id' => $id, 'category_id' => $category];
        $db->insertObject('#__alfa_page_section_categories', $link);
    }
}

foreach ([[50, 'Courier', 1], [51, 'Draft courier', 0], [52, 'Old courier', 1], [53, 'Bin courier', -2]] as [$id, $name, $state]) {
    $named('#__alfa_shipments', 'id_shipment', $id, ['type' => 'standard', 'params' => '{}', 'state' => $state, 'ordering' => $id], ['name' => $name, 'description' => '']);
}

/** A save as the product form's controller makes it: the post validated by the model's form, then saved. */
$saveItem = static function (array $data) use ($app, $factory, &$logged): array {
    $logged = [];
    $app->setUserState('com_alfa.edit.item.data', null);
    $model = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $controller = $factory->createController('Item', 'Administrator', [], $app, $app->getInput());
    $app->getInput()->post->set('jform', $data);
    $form = $model->getForm($data, false);
    $valid = $form ? $model->validate($form, $data) : false;

    if ($valid === false) {
        return ['saved' => false, 'error' => implode(' ', array_map(static fn (mixed $e): string => $e instanceof \Throwable ? $e->getMessage() : (string) $e, $model->getErrors()))];
    }

    $valid = (new \ReflectionMethod($controller, 'preSaveHook'))->invoke($controller, $model, $valid);
    $saved = $model->save($valid);
    $app->setUserState('com_alfa.edit.item.data', null);
    $error = $model->getError();

    return ['saved' => $saved, 'error' => $saved ? '' : trim(($error instanceof \Throwable ? $error->getMessage() : (string) $error) . ' ' . implode(' ', $logged)), 'id' => (int) $model->getState('item.id')];
};
$product = static function (string $sku, string $name, array $categories, array $more = []) use ($saveItem): int {
    $result = $saveItem($more + ['id' => 0, 'state' => 1, 'sku' => $sku, 'id_category_default' => $categories[0], 'categories' => $categories,
        'manufacturers' => [], 'name_en_gb' => $name, 'alias_en_gb' => strtolower(str_replace(' ', '-', $name))]);

    if (!$result['saved']) {
        throw new \RuntimeException('The product ' . $name . ' was not made: ' . $result['error']);
    }

    return $result['id'];
};
$column = static fn (string $sql): array => array_map('intval', $db->setQuery($sql)->loadColumn() ?: []);
$labelsOf = static fn (int $id): array => $column('SELECT label_id FROM #__alfa_item_labels WHERE item_id = ' . $id . ' ORDER BY label_id');
$makersOf = static fn (int $id): array => $column('SELECT manufacturer_id FROM #__alfa_items_manufacturers WHERE item_id = ' . $id . ' ORDER BY manufacturer_id');
$categoriesOf = static fn (int $id): array => $column('SELECT category_id FROM #__alfa_items_categories WHERE item_id = ' . $id . ' ORDER BY category_id');
$methodsOf = static fn (int $id): array => $column('SELECT shipment_id FROM #__alfa_items_shipments WHERE item_id = ' . $id . ' AND combination_id = 0 ORDER BY shipment_id');
$replacedOf = static fn (int $id): array => $column('SELECT page_section_id FROM #__alfa_item_sections WHERE item_id = ' . $id . ' ORDER BY ordering, id');
$linksOf = static fn (int $id): array => $column('SELECT linked_item_id FROM #__alfa_items_links WHERE item_id = ' . $id . ' ORDER BY ordering');
$setState = static function (string $table, int $id, int $state) use ($db): void {
    $db->setQuery('UPDATE ' . $db->quoteName($table) . ' SET state = ' . $state . ' WHERE id = ' . $id)->execute();
};

/** The product's edit form, filled as the screen fills it. */
$formOf = static function (int $id) use ($factory, $app): \Joomla\CMS\Form\Form {
    $app->setUserState('com_alfa.edit.item.data', null);
    $model = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $model->setState('item.id', $id);

    return $model->getForm([], true);
};
/**
 * The markup's elements matching an XPath query, a node that is no element passed over.
 *
 * @return list<\DOMElement>
 */
$dom = static function (string $html, string $query): array {
    $document = new \DOMDocument();
    libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');
    libxml_clear_errors();
    $elements = [];

    foreach ((new \DOMXPath($document))->query($query) ?: [] as $node) {
        if ($node instanceof \DOMElement) {
            $elements[] = $node;
        }
    }

    return $elements;
};
/** A drawn list: each option's value, text, and whether it is disabled and selected, in their order. */
$optionsIn = static function (string $html) use ($dom): array {
    return array_map(static fn (\DOMElement $option): array => [
        'value' => $option->getAttribute('value'),
        'text' => trim($option->textContent),
        'disabled' => $option->hasAttribute('disabled'),
        'selected' => $option->hasAttribute('selected'),
    ], $dom($html, '//option'));
};
/** What a browser posts of a drawn list: the selected options that are not disabled. */
$postedOf = static fn (array $options): array => array_values(array_map(static fn (array $option): string => $option['value'], array_filter($options, static fn (array $option): bool => $option['selected'] && !$option['disabled'])));
/** The options of the run's records in a drawn list, as "text" with ", disabled" when it cannot be chosen. */
$listed = static fn (array $options, array $values): array => array_values(array_map(
    static fn (array $option): string => $option['text'] . ($option['disabled'] ? ', disabled' : ''),
    array_filter($options, static fn (array $option): bool => \in_array((int) $option['value'], $values, true)),
));

/**
 * The Labels tab as drawn: each row's label id, name and mark, and the post a browser sends of it (a ticked row's
 * tick, and the row's three selects, ticked or not).
 */
$labelsTab = static function (int $id) use ($formOf, $dom): array {
    $html = (string) $formOf($id)->getField('labels')->input;
    $rows = [];
    $post = [];

    foreach ($dom($html, '//tbody/tr') as $tr) {
        $box = $dom($tr->ownerDocument->saveHTML($tr), '//input[@type="checkbox"]')[0] ?? null;

        if (!$box instanceof \DOMElement || preg_match('/\[(\d+)\]\[on\]$/', $box->getAttribute('name'), $m) !== 1) {
            continue;
        }

        $labelId = (int) $m[1];
        $cell = $tr->getElementsByTagName('td')->item(0);
        $spans = $cell instanceof \DOMElement ? $cell->getElementsByTagName('span') : null;
        $rows[$labelId] = trim((string) $spans?->item(0)?->textContent) . ((string) $spans?->item(1)?->textContent !== '' ? ' (' . trim((string) $spans?->item(1)?->textContent) . ')' : '');
        $post[$labelId] = $box->hasAttribute('checked') ? ['on' => '1'] : [];

        foreach ($dom($tr->ownerDocument->saveHTML($tr), '//select') as $select) {
            if (preg_match('/\[(\w+)\]$/', $select->getAttribute('name'), $k) === 1) {
                $chosen = $dom($select->ownerDocument->saveHTML($select), '//option[@selected]')[0] ?? null;
                $post[$labelId][$k[1]] = $chosen instanceof \DOMElement ? $chosen->getAttribute('value') : '';
            }
        }
    }

    return ['rows' => $rows, 'post' => $post];
};

// THE RUN'S PRODUCTS. Shirt holds a record of each kind the shop takes out of its pickers next: the category Old
// shirts, the manufacturer Old maker, the labels Old and Bin, the shipping method Old courier, the page section Old (a
// row of its own text in its place), the related product Spare, and a row in the place of Sizing, saved while Shirt
// was a hat too. Tee holds none of them. Spare is the product Shirt relates to.
$tee = $spare = $shirt = 0;

try {
    $spare = $product('PS-SPARE', 'Spare', [10]);
    $tee = $product('PS-TEE', 'Tee', [10]);
    $shirt = $product('PS-SHIRT', 'Shirt', [10, 11, 12], [
        'manufacturers' => [20, 22],
        'labels' => [30 => ['on' => '1'], 34 => ['on' => '1'], 35 => ['on' => '1']],
        'shipments_scope' => 'only',
        'shipments' => [50, 52],
        'related' => [['item_id' => $spare, 'combination_id' => 0, 'values' => []]],
        'sections' => [
            'sections0' => ['id' => 0, 'page_section_id' => 41, 'hidden' => 0, 'title' => ['en_gb' => 'Shirt care'], 'body' => ['en_gb' => '<p>Cold wash.</p>']],
            'sections1' => ['id' => 0, 'page_section_id' => 42, 'hidden' => 0, 'title' => ['en_gb' => 'Shirt sizes'], 'body' => ['en_gb' => '<p>Runs small.</p>']],
            'sections2' => ['id' => 0, 'page_section_id' => 44, 'hidden' => 0, 'title' => ['en_gb' => 'Old shirt words'], 'body' => ['en_gb' => '<p>Kept.</p>']],
        ],
    ]);
} catch (\Throwable $e) {
    $stopped('products', $e);
}

$check('the run\'s products, Shirt holding a record of each kind', [
    $categoriesOf($shirt), $makersOf($shirt), $labelsOf($shirt), $methodsOf($shirt), $replacedOf($shirt), $linksOf($shirt),
], [[10, 11, 12], [20, 22], [30, 34, 35], [50, 52], [41, 42, 44], [$spare]]);

/**
 * A product as its screen posts it unchanged: its categories, manufacturers, ticked labels, shipping list, related
 * links and section rows as stored; an arm changes what it asks about.
 */
$stored = static function (int $id) use ($db, $categoriesOf, $makersOf, $labelsOf, $methodsOf): array {
    $row = $db->setQuery('SELECT ' . implode(', ', $db->quoteName(['id', 'state', 'sku', 'id_category_default'])) . ' FROM ' . $db->quoteName('#__alfa_items') . ' WHERE id = ' . $id)->loadAssoc();
    $name = (string) $db->setQuery('SELECT name FROM ' . $db->quoteName('#__alfa_items_en_gb') . ' WHERE id_item = ' . $id)->loadResult();
    $sections = [];

    foreach (\Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections::rows(db: $db, itemId: $id) as $n => $section) {
        $sections['sections' . $n] = $section;
    }

    return [
        'id' => $id, 'state' => (int) $row['state'], 'sku' => (string) $row['sku'], 'name_en_gb' => $name, 'alias_en_gb' => strtolower($name),
        'id_category_default' => (int) $row['id_category_default'], 'categories' => $categoriesOf($id), 'manufacturers' => $makersOf($id),
        'labels' => array_fill_keys($labelsOf($id), ['on' => '1']) + [],
        'shipments_scope' => $methodsOf($id) === [] ? 'all' : 'only', 'shipments' => $methodsOf($id),
        'related' => \Alfa\Component\Alfa\Administrator\Service\Catalog\RelatedItems::rows(db: $db, itemId: $id),
        'sections' => $sections,
    ];
};

// Shirt is no hat any more: Sizing (Hats) applies to it no longer, its row in Sizing's place stays.
$moved = $saveItem(['id_category_default' => 10, 'categories' => [10, 12]] + $stored($shirt));
$check('Shirt saved without Hats keeps its row in Sizing\'s place', [$moved['saved'], $moved['error'], $categoriesOf($shirt), $replacedOf($shirt)], [true, '', [10, 12], [41, 42, 44]]);

// Then the shop takes a record of each kind out of its pickers: archived or in the trash.
$setState('#__alfa_categories', 12, 2);
$setState('#__alfa_manufacturers', 22, 2);
$setState('#__alfa_labels', 34, 2);
$setState('#__alfa_labels', 35, -2);
$setState('#__alfa_page_sections', 44, 2);
$setState('#__alfa_shipments', 52, 2);
$setState('#__alfa_items', $spare, -2);

// [PS1]
echo "PS1 the one rule\n";

try {
    $rule = static fn (int $state, ?string $up = null, ?string $down = null): array => [
        RecordPickerPolicy::stateReason(state: $state, publishUp: $up, publishDown: $down, now: $now),
        RecordPickerPolicy::offered(RecordPickerPolicy::stateReason(state: $state, publishUp: $up, publishDown: $down, now: $now)),
        RecordPickerPolicy::lists(RecordPickerPolicy::stateReason(state: $state, publishUp: $up, publishDown: $down, now: $now), held: false),
        RecordPickerPolicy::lists(RecordPickerPolicy::stateReason(state: $state, publishUp: $up, publishDown: $down, now: $now), held: true),
        RecordPickerPolicy::choosable(RecordPickerPolicy::stateReason(state: $state, publishUp: $up, publishDown: $down, now: $now), held: false),
    ];
    $check('[PS1] ★ by state and dates: [reason, offered new, listed not held, listed held, choosable not held]', [
        'published' => $rule(1), 'unpublished' => $rule(0), 'before its start' => $rule(1, $day(1)), 'after its end' => $rule(1, null, $day(-1)),
        'archived' => $rule(2), 'trashed' => $rule(-2), 'archived, its dates over' => $rule(2, null, $day(-1)),
    ], [
        'published' => [null, true, true, true, true],
        'unpublished' => ['unpublished', true, true, true, true],
        'before its start' => ['not_started', true, true, true, true],
        'after its end' => ['ended', true, true, true, true],
        'archived' => ['archived', false, false, true, false],
        'trashed' => ['trashed', false, false, true, false],
        'archived, its dates over' => ['archived', false, false, true, false],
    ]);
    $check('[PS1] ★ a page section that does not apply: listed, chosen only while held', [
        RecordPickerPolicy::offered(RecordPickerPolicy::NOT_APPLYING), RecordPickerPolicy::lists(RecordPickerPolicy::NOT_APPLYING, held: false), RecordPickerPolicy::choosable(RecordPickerPolicy::NOT_APPLYING, held: false), RecordPickerPolicy::choosable(RecordPickerPolicy::NOT_APPLYING, held: true),
    ], [false, true, false, true]);
} catch (\Throwable $e) {
    $stopped('PS1', $e);
}

// [PS2]
echo "PS2 the same words everywhere\n";
$ini = $readIni($adminLanguage);

try {
    $check('[PS2] ★ one sentence per reason, in the language file\'s words, after the record\'s name', array_map(static fn (string $reason): string => RecordPickerPolicy::label('Name', $reason), [
        RecordPickerPolicy::UNPUBLISHED, RecordPickerPolicy::NOT_STARTED, RecordPickerPolicy::ENDED, RecordPickerPolicy::ARCHIVED, RecordPickerPolicy::TRASHED, RecordPickerPolicy::NOT_APPLYING, RecordPickerPolicy::MISSING,
    ]), array_map(static fn (string $key): string => 'Name (' . $ini['COM_ALFA_PICKER_MARK_' . $key] . ')', ['UNPUBLISHED', 'NOT_STARTED', 'ENDED', 'ARCHIVED', 'TRASHED', 'NOT_APPLYING', 'MISSING']));
    $check('[PS2] a record published within its dates is not marked', RecordPickerPolicy::label('Name', null), 'Name');
} catch (\Throwable $e) {
    $stopped('PS2', $e);
}

/** The sentence refusing a new choice, with the records it names as one text. */
$named = static fn (string $field, string $names): string => \Joomla\CMS\Language\Text::sprintf('COM_ALFA_PICKER_NEW_REFUSED', $text($field), $names);

// [PS3]
echo "PS3 labels: listed and marked\n";

try {
    $shirtTab = $labelsTab($shirt);
    $teeTab = $labelsTab($tee);
    $check('[PS3] ★ Shirt\'s tab: every label it may tick, each marked by its state or dates, and the archived and trashed ones it ticks, marked', $shirtTab['rows'], [
        30 => 'Plain', 31 => $marked('Draft', 'UNPUBLISHED'), 32 => $marked('Soon', 'NOT_STARTED'), 33 => $marked('Over', 'ENDED'), 34 => $marked('Old', 'ARCHIVED'), 35 => $marked('Bin', 'TRASHED'),
    ]);
    $check('[PS3] ★ Tee\'s tab: not the archived or trashed ones, which it does not tick', $teeTab['rows'], [30 => 'Plain', 31 => $marked('Draft', 'UNPUBLISHED'), 32 => $marked('Soon', 'NOT_STARTED'), 33 => $marked('Over', 'ENDED')]);
    $check('[PS3] Shirt\'s ticks as drawn', array_keys(array_filter($shirtTab['post'], static fn (array $row): bool => isset($row['on']))), [30, 34, 35]);
} catch (\Throwable $e) {
    $stopped('PS3', $e);
}

// [PS4]
echo "PS4 labels: a save keeps what is ticked\n";

try {
    $asDrawn = $saveItem(['labels' => $labelsTab($shirt)['post']] + $stored($shirt));
    $check('[PS4] ★ Shirt saved with its tab as drawn: Old (archived) and Bin (trashed) stay ticked', [$asDrawn['saved'], $asDrawn['error'], $labelsOf($shirt)], [true, '', [30, 34, 35]]);
    $post = $labelsTab($shirt)['post'];
    unset($post[35]['on']);
    $untick = $saveItem(['labels' => $post] + $stored($shirt));
    $check('[PS4] ★ Bin unticked: it goes, and leaves Shirt\'s tab', [$untick['saved'], $labelsOf($shirt), isset($labelsTab($shirt)['rows'][35])], [true, [30, 34], false]);
} catch (\Throwable $e) {
    $stopped('PS4', $e);
}

// [PS5]
echo "PS5 labels: never a new choice\n";

try {
    $newOld = $saveItem(['labels' => [34 => ['on' => '1']]] + $stored($tee));
    $check('[PS5] ★ Tee given Old, archived: refused, named with its state; Tee keeps none', [$newOld['saved'], $newOld['error'], $labelsOf($tee)], [
        false, $named('COM_ALFA_FORM_LBL_ITEM_LABELS', $marked('Old', 'ARCHIVED')), [],
    ]);
    $newDraft = $saveItem(['labels' => [31 => ['on' => '1'], 32 => ['on' => '1']]] + $stored($tee));
    $check('[PS5] ★ Tee given Draft (unpublished) and Soon (before its start): saved', [$newDraft['saved'], $labelsOf($tee)], [true, [31, 32]]);
} catch (\Throwable $e) {
    $stopped('PS5', $e);
}

// [PS6]
echo "PS6 the products list's batch\n";

/** A batch of the products list on these products: whether it ran, its refusal. */
$batch = static function (array $commands, array $ids) use ($factory): array {
    $model = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $done = (bool) $model->batch($commands, $ids, []);
    $error = $model->getError();

    return ['done' => $done, 'error' => $error instanceof \Throwable ? $error->getMessage() : (string) $error];
};

try {
    $addOld = $batch(['label_add' => [34]], [$tee]);
    $check('[PS6] ★ adding Old (archived) to Tee: refused, Tee keeps its labels', [$addOld['done'], str_contains($addOld['error'], $marked('Old', 'ARCHIVED')), $labelsOf($tee)], [false, true, [31, 32]]);
    $setAcme = $batch(['manufacturer_action' => 'replace', 'manufacturer_id' => [20]], [$shirt]);
    $check('[PS6] ★ putting the manufacturer Acme in place of Shirt\'s (replace): Old maker (archived), which Shirt holds, is kept', [$setAcme['done'], $setAcme['error'], $makersOf($shirt)], [true, '', [20, 22]]);
    $setOld = $batch(['manufacturer_action' => 'replace', 'manufacturer_id' => [22]], [$tee]);
    $check('[PS6] ★ setting Old maker on Tee: refused, Tee keeps none', [$setOld['done'], str_contains($setOld['error'], $marked('Old maker', 'ARCHIVED')), $makersOf($tee)], [false, true, []]);
    $setDraft = $batch(['manufacturer_action' => 'replace', 'manufacturer_id' => [21]], [$tee]);
    $setAcmeOnTee = $batch(['manufacturer_action' => 'replace', 'manufacturer_id' => [20]], [$tee]);
    $check('[PS6] ★ setting Acme on Tee, which holds Draft maker (unpublished, offered): Draft maker replaced, as any set replaces', [$setDraft['done'], $setAcmeOnTee['done'], $makersOf($tee)], [true, true, [20]]);
    $saveItem(['manufacturers' => []] + $stored($tee));
    $setShirts = $batch(['category_id' => [10], 'category_action' => 'replace'], [$shirt]);
    $check('[PS6] ★ putting the category Shirts in place of Shirt\'s (replace): Old shirts (archived), which Shirt holds, is kept', [$setShirts['done'], $setShirts['error'], $categoriesOf($shirt)], [true, '', [10, 12]]);
} catch (\Throwable $e) {
    $stopped('PS6', $e);
}

// [PS7]
echo "PS7 manufacturers\n";

try {
    $makers = $optionsIn((string) $formOf($shirt)->getField('manufacturers')->input);
    $check('[PS7] ★ Shirt\'s list: Acme, Draft maker marked, Old maker (archived) marked because Shirt holds it; Bin maker not listed', $listed($makers, [20, 21, 22, 23]), ['Acme', $marked('Draft maker', 'UNPUBLISHED'), $marked('Old maker', 'ARCHIVED')]);
    $check('[PS7] ★ Tee\'s list: no Old maker', $listed($optionsIn((string) $formOf($tee)->getField('manufacturers')->input), [20, 21, 22, 23]), ['Acme', $marked('Draft maker', 'UNPUBLISHED')]);
    $kept = $saveItem(['manufacturers' => $postedOf($makers)] + $stored($shirt));
    $check('[PS7] ★ Shirt saved as drawn keeps Old maker', [$kept['saved'], $makersOf($shirt)], [true, [20, 22]]);
    $newOldMaker = $saveItem(['manufacturers' => [22]] + $stored($tee));
    $check('[PS7] ★ Tee given Old maker: refused, named with its state', [$newOldMaker['saved'], $newOldMaker['error'], $makersOf($tee)], [false, $named('COM_ALFA_FORM_LBL_MANUFACTURERS', $marked('Old maker', 'ARCHIVED')), []]);
    $dropped = $saveItem(['manufacturers' => [20]] + $stored($shirt));
    $check('[PS7] ★ Shirt saved without Old maker: it goes, and leaves Shirt\'s list', [$dropped['saved'], $makersOf($shirt), $listed($optionsIn((string) $formOf($shirt)->getField('manufacturers')->input), [22])], [true, [20], []]);
} catch (\Throwable $e) {
    $stopped('PS7', $e);
}

// [PS8]
echo "PS8 categories\n";

try {
    $categories = $optionsIn((string) $formOf($shirt)->getField('categories')->input);
    $check('[PS8] ★ Shirt\'s categories, by name: Draft marked, Old shirts (archived) marked because Shirt holds it; Bin not listed', $listed($categories, [10, 11, 12, 13, 14]), [
        $marked('Draft', 'UNPUBLISHED'), 'Hats', $marked('Old shirts', 'ARCHIVED'), 'Shirts',
    ]);
    $check('[PS8] ★ Tee\'s categories: no Old shirts', $listed($optionsIn((string) $formOf($tee)->getField('categories')->input), [10, 11, 12, 13, 14]), [$marked('Draft', 'UNPUBLISHED'), 'Hats', 'Shirts']);
    $kept = $saveItem(['categories' => $postedOf($categories)] + $stored($shirt));
    $check('[PS8] ★ Shirt saved as drawn keeps Old shirts', [$kept['saved'], $kept['error'], $categoriesOf($shirt)], [true, '', [10, 12]]);
    $newOldCategory = $saveItem(['categories' => [10, 12]] + $stored($tee));
    $check('[PS8] ★ Tee given Old shirts: refused, named with its state, in the words of every picker; Tee keeps Shirts', [$newOldCategory['saved'], $newOldCategory['error'], $categoriesOf($tee)], [
        false, $named('COM_ALFA_FORM_LBL_CATEGORIES', $marked('Old shirts', 'ARCHIVED')), [10],
    ]);
} catch (\Throwable $e) {
    $stopped('PS8', $e);
}

// [PS9]
echo "PS9 shipping methods\n";

try {
    $methods = $optionsIn((string) $formOf($shirt)->getField('shipments')->input);
    $check('[PS9] ★ Shirt\'s methods: Courier, Draft courier marked, Old courier (archived) marked because Shirt allows it; Bin courier not listed', $listed($methods, [50, 51, 52, 53]), [
        'Courier', $marked('Draft courier', 'UNPUBLISHED'), $marked('Old courier', 'ARCHIVED'),
    ]);
    $check('[PS9] ★ Tee\'s methods: no Old courier', $listed($optionsIn((string) $formOf($tee)->getField('shipments')->input), [50, 51, 52, 53]), ['Courier', $marked('Draft courier', 'UNPUBLISHED')]);
    $kept = $saveItem(['shipments_scope' => 'only', 'shipments' => $postedOf($methods)] + $stored($shirt));
    $check('[PS9] ★ Shirt saved as drawn keeps Old courier', [$kept['saved'], $kept['error'], $methodsOf($shirt)], [true, '', [50, 52]]);
    $newOldCourier = $saveItem(['shipments_scope' => 'only', 'shipments' => [50, 52]] + $stored($tee));
    $check('[PS9] ★ Tee given Old courier: refused, named with its state; Tee keeps every method', [$newOldCourier['saved'], $newOldCourier['error'], $methodsOf($tee)], [
        false, $named('COM_ALFA_FORM_LBL_ITEM_SHIPMENTS_ONLY', $marked('Old courier', 'ARCHIVED')), [],
    ]);
    try {
        \Alfa\Component\Alfa\Administrator\Service\Catalog\ItemMethods::posted(kind: \Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind::Shipment, choice: 'only', ids: [], combination: false);
        $thrown = '';
    } catch (\RuntimeException $e) {
        $thrown = $e->getMessage();
    }

    $check('[PS9] the chosen methods only with none chosen: refused in the form\'s words, nothing to store', $thrown, $text('COM_ALFA_ITEM_SHIPMENTS_ONLY_NEEDS_METHOD'));
    $newDraftCourier = $saveItem(['shipments_scope' => 'only', 'shipments' => [51]] + $stored($tee));
    $check('[PS9] ★ Tee given Draft courier (unpublished): saved', [$newDraftCourier['saved'], $methodsOf($tee)], [true, [51]]);
} catch (\Throwable $e) {
    $stopped('PS9', $e);
}

// [PS10]
echo "PS10 the storefront: a section that does not apply to the product\n";

/** Shirt's page as the storefront reads it: the page sections its categories are shown, and its own rows. */
$page = static function (int $id) use ($db, $categoriesOf, $now): object {
    return (object) [
        'id' => $id,
        'full_desc' => '',
        'pageSections' => \Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords::forItem(db: $db, categoryIds: $categoriesOf($id), levels: [1], now: $now),
        'sections' => \Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections::forDisplay(db: $db, itemId: $id),
    ];
};
/** A page section as Shirt's page draws it: its title, or null when the page shows it nowhere. */
$drawn = static fn (int $id, int $section): ?string => \Alfa\Component\Alfa\Site\Helper\PageSections::one($page($id), $section)['title'] ?? null;
$hide = static function (int $id, int $section, int $hidden) use ($db): void {
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_item_sections') . ' SET hidden = ' . $hidden . ' WHERE item_id = ' . $id . ' AND page_section_id = ' . $section)->execute();
};

try {
    $check('[PS10] ★ Shirt, not a hat: Care (Shirts) drawn with Shirt\'s own title; Sizing (Hats) drawn nowhere, Shirt\'s row in its place included', [$drawn($shirt, 41), $drawn($shirt, 42)], ['Shirt care', null]);
    $hide($shirt, 42, 1);
    $check('[PS10] ★ Shirt\'s row in Sizing\'s place hiding it changes nothing: Sizing is drawn nowhere either way', $drawn($shirt, 42), null);
    $hide($shirt, 42, 0);
    $hide($shirt, 41, 1);
    $check('[PS10] Shirt\'s row in Care\'s place, which applies, hides it', $drawn($shirt, 41), null);
    $hide($shirt, 41, 0);
} catch (\Throwable $e) {
    $stopped('PS10', $e);
}

// [PS11]
echo "PS11 the Replaces picker\n";

/** The Replaces list of each row of a product's Sections tab as drawn: by row, its options and the one selected. */
$replacesLists = static function (int $id) use ($formOf, $dom, $optionsIn): array {
    $html = (string) $formOf($id)->getField('sections')->input;
    $lists = [];

    // The rows drawn, not the blank row the Add button copies (in a template).
    foreach ($dom($html, '//select[contains(@name, "[page_section_id]") and not(ancestor::template)]') as $select) {
        $options = $optionsIn($select->ownerDocument->saveHTML($select));
        $lists[] = ['options' => $options, 'selected' => array_values(array_column(array_filter($options, static fn (array $option): bool => $option['selected']), 'value'))];
    }

    return $lists;
};
$sectionName = static fn (string $title, string $key): string => $title . ' (' . $key . ')';

try {
    $lists = $replacesLists($shirt);
    $check('[PS11] Shirt\'s tab draws its three rows, each in its place', array_map(static fn (array $list): array => $list['selected'], $lists), [['41'], ['42'], ['44']]);
    $check('[PS11] ★ Sizing\'s row: the page sections in their order, each marked; Sizing marked as not applying to Shirt\'s categories and chosen, the row holds it; Old (archived) not offered in another row\'s list; Bin not listed', $listed($lists[1]['options'], [40, 41, 42, 43, 44, 45, 46]), [
        $sectionName('Delivery', 'delivery'), $sectionName('Care', 'care'), $marked($sectionName('Sizing', 'sizing'), 'NOT_APPLYING'), $marked($sectionName('Draft', 'draft'), 'UNPUBLISHED'), $marked($sectionName('Soon', 'soon'), 'NOT_STARTED'),
    ]);
    $check('[PS11] ★ Old\'s row: Old (archived) listed and chosen there; Sizing marked and drawn disabled, not this row\'s', $listed($lists[2]['options'], [42, 44]), [
        $marked($sectionName('Sizing', 'sizing'), 'NOT_APPLYING') . ', disabled', $marked($sectionName('Old', 'old'), 'ARCHIVED'),
    ]);
} catch (\Throwable $e) {
    $stopped('PS11', $e);
}

// [PS12]
echo "PS12 a section's row: never a new choice it may not take, kept while held\n";
$row = static fn (int $section, string $title): array => ['id' => 0, 'page_section_id' => $section, 'hidden' => 0, 'title' => ['en_gb' => $title], 'body' => ['en_gb' => '<p>' . $title . '.</p>']];

try {
    $notApplying = $saveItem(['sections' => ['sections0' => $row(42, 'Tee sizes')]] + $stored($tee));
    $check('[PS12] ★ Tee given a row in Sizing\'s place, which does not apply to its categories: refused, named with the reason; Tee keeps no row', [$notApplying['saved'], $notApplying['error'], $replacedOf($tee)], [
        false, $named('COM_ALFA_FORM_LBL_ITEM_SECTIONS', $marked($sectionName('Sizing', 'sizing'), 'NOT_APPLYING')), [],
    ]);
    $archived = $saveItem(['sections' => ['sections0' => $row(44, 'Tee words')]] + $stored($tee));
    $check('[PS12] ★ Tee given a row in Old\'s place, archived: refused, named with its state', [$archived['saved'], $archived['error'], $replacedOf($tee)], [
        false, $named('COM_ALFA_FORM_LBL_ITEM_SECTIONS', $marked($sectionName('Old', 'old'), 'ARCHIVED')), [],
    ]);
    $draft = $saveItem(['sections' => ['sections0' => $row(43, 'Tee draft')]] + $stored($tee));
    $check('[PS12] ★ Tee given a row in Draft\'s place, unpublished: saved', [$draft['saved'], $replacedOf($tee)], [true, [43]]);
    $intoHats = $saveItem(['id_category_default' => 10, 'categories' => [10, 11], 'sections' => $stored($tee)['sections'] + ['sections9' => $row(42, 'Tee sizes')]] + $stored($tee));
    $check('[PS12] ★ Tee put in Hats and given a row in Sizing\'s place in the same save: judged by the categories it saves, taken', [$intoHats['saved'], $intoHats['error'], $replacedOf($tee)], [true, '', [43, 42]]);
    $post = ['id_category_default' => 10, 'categories' => [10]] + $stored($tee);
    $post['sections'] = array_filter($post['sections'], static fn (array $section): bool => (int) $section['page_section_id'] !== 42);
    $back = $saveItem($post);
    $check('[PS12] Tee out of Hats again, its row in Sizing\'s place removed', [$back['saved'], $categoriesOf($tee), $replacedOf($tee)], [true, [10], [43]]);
    $kept = $saveItem($stored($shirt));
    $check('[PS12] ★ Shirt saved as its tab holds it: its rows in the places of Sizing (not applying) and Old (archived) kept', [$kept['saved'], $kept['error'], $replacedOf($shirt)], [true, '', [41, 42, 44]]);
    $beside = $saveItem(['sections' => $stored($shirt)['sections'] + ['sections9' => $row(43, 'Shirt draft')]] + $stored($shirt));
    $check('[PS12] ★ Shirt given a new row in Draft\'s place beside its rows in the places of Sizing (not applying) and Old (archived): saved, every row kept', [$beside['saved'], $beside['error'], $replacedOf($shirt)], [true, '', [41, 42, 44, 43]]);
    $post = $stored($shirt);
    $post['sections'] = array_filter($post['sections'], static fn (array $section): bool => (int) $section['page_section_id'] !== 43);
    $saveItem($post);
    $post = $stored($shirt);
    $post['sections'] = array_filter($post['sections'], static fn (array $section): bool => (int) $section['page_section_id'] !== 44);
    $dropped = $saveItem($post);
    $back = $saveItem(['sections' => $stored($shirt)['sections'] + ['sections9' => $row(44, 'Old shirt words')]] + $stored($shirt));
    $check('[PS12] ★ Shirt\'s row in Old\'s place removed: it goes, and cannot come back', [$dropped['saved'], $back['saved'], $replacedOf($shirt)], [true, false, [41, 42]]);
} catch (\Throwable $e) {
    $stopped('PS12', $e);
}

// [PS13]
echo "PS13 the marks follow the saved categories; a kept row applies again by itself\n";

try {
        $notSaved = ['id_category_default' => 10, 'categories' => [10, 11, 12]] + $stored($shirt);
        $app->setUserState('com_alfa.edit.item.data', $notSaved);
        $model = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
        $model->setState('item.id', $shirt);
        $html = (string) $model->getForm([], true)->getField('sections')->input;
        $app->setUserState('com_alfa.edit.item.data', null);
        $sizing = array_values(array_filter($optionsIn($html), static fn (array $option): bool => $option['value'] === '42'))[0]['text'] ?? '';
        $check('[PS13] ★ Shirt\'s form drawn again with Hats posted, not saved: Sizing still marked, by the categories saved', $sizing, $marked($sectionName('Sizing', 'sizing'), 'NOT_APPLYING'));
        $check('[PS13] the Replaces field says so in its description', str_contains($text('COM_ALFA_FORM_DESC_ITEM_SECTION_REPLACES'), 'as saved'), true);
        $hat = $saveItem($notSaved);
        $check('[PS13] ★ Shirt saved a hat again: its row in Sizing\'s place is drawn on its page, with no change to the row, and Sizing is no longer marked', [
            $hat['saved'], $drawn($shirt, 42), $listed($replacesLists($shirt)[1]['options'], [42]),
        ], [true, 'Shirt sizes', [$sectionName('Sizing', 'sizing')]]);
        $notHat = $saveItem(['id_category_default' => 10, 'categories' => [10, 12]] + $stored($shirt));
        $check('[PS13] Shirt no hat again, Old shirts kept: Sizing drawn nowhere again', [$notHat['saved'], $categoriesOf($shirt), $drawn($shirt, 42)], [true, [10, 12], null]);
} catch (\Throwable $e) {
    $stopped('PS13', $e);
}

// [PS14]
echo "PS14 Try names it\n";

// The trial's judgment of a page section on a product as its page reads it (categories, its own rows); the page drawn
// around it is the storefront's and is not this suite's question.
$judged = static function (array $data, int $id) use ($db, $categoriesOf): array {
    $judge = new \ReflectionMethod(\Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTrial::class, 'judge');

    return $judge->invoke(
        null,
        $db,
        \Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTrial::sectionOf(data: $data, language: 'en_gb'),
        (object) ['id' => $id, 'categories' => array_fill_keys($categoriesOf($id), true), 'sections' => \Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections::forDisplay(db: $db, itemId: $id)],
        new \Joomla\CMS\User\User(),
        [9],
        'en_gb',
        ['shown' => false, 'reasons' => [], 'title' => '', 'body' => '', 'methods' => [], 'notes' => []],
    );
};
$sizingData = ['id' => 42, 'section_key' => 'sizing', 'placement' => 'sections', 'state' => 1, 'access' => 1, 'categories' => [11], 'title_en_gb' => 'Sizing', 'body_en_gb' => '<p>The shop\'s sizing.</p>'];

try {
    $trial = $judged($sizingData, $shirt);
    $check('[PS14] ★ Sizing tried on Shirt, not a hat: not shown; the reasons name Shirt\'s own row in its place as not applying either, and never say it hides the section', [
        $trial['shown'],
        \in_array($text('COM_ALFA_PAGESECTION_TRIAL_REPLACEMENT_NOT_APPLYING'), $trial['reasons'], true),
        \in_array($text('COM_ALFA_PAGESECTION_TRIAL_HIDDEN'), $trial['reasons'], true),
    ], [false, true, false]);
    $hide($shirt, 42, 1);
    $hidden = $judged($sizingData, $shirt);
    $hide($shirt, 42, 0);
    $check('[PS14] ★ Shirt\'s row there set to hide it: the answer is the same, the row not applying hides nothing', [
        $hidden['shown'],
        \in_array($text('COM_ALFA_PAGESECTION_TRIAL_REPLACEMENT_NOT_APPLYING'), $hidden['reasons'], true),
        \in_array($text('COM_ALFA_PAGESECTION_TRIAL_HIDDEN'), $hidden['reasons'], true),
    ], [false, true, false]);
    $check('[PS14] a product with no row of its own there hears nothing of one', \in_array($text('COM_ALFA_PAGESECTION_TRIAL_REPLACEMENT_NOT_APPLYING'), $judged($sizingData, $tee)['reasons'], true), false);
} catch (\Throwable $e) {
    $stopped('PS14', $e);
}

// [PS15]
echo "PS15 related products\n";

try {
        $related = (string) $formOf($shirt)->getField('related')->input;
        $check('[PS15] ★ Shirt\'s Related tab names Spare, in the trash, marked', str_contains($related, htmlspecialchars($marked('Spare', 'TRASHED'), ENT_QUOTES)), true);
        $kept = $saveItem($stored($shirt));
        $check('[PS15] ★ Shirt saved as it holds: the link to Spare kept', [$kept['saved'], $linksOf($shirt)], [true, [$spare]]);
        $new = $saveItem(['related' => [['item_id' => $spare, 'combination_id' => 0, 'values' => []]]] + $stored($tee));
        $check('[PS15] ★ Tee linked to Spare, in the trash: refused, named with its state; Tee links nothing', [$new['saved'], str_contains($new['error'], $marked('Spare', 'TRASHED')), $linksOf($tee)], [false, true, []]);
} catch (\Throwable $e) {
    $stopped('PS15', $e);
}

echo "\npicker states: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
