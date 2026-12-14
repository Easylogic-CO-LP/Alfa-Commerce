<?php

/**
 * A FIELD'S "NEW VALUE", WHERE A PRODUCT PICKS THE FIELD'S VALUES: THE FIELD'S OWN FORM IN A WINDOW, ITS VALUES DRAWN
 * AGAIN IN PLACE.
 *
 * In the product's Generate, Options and Specifications popups each field has a "New value" button (the layout
 * itemfield.newvalue). It opens the field's own form in Joomla's dialog, on the field's modal layout, straight on its
 * values, as Joomla opens a record in a modal; Save, Close, X and Esc close it, the field checked in; the popup asks
 * for that field's values again (item.fieldsPopup with field_id) and draws them in place, the values ticked before still
 * ticked and the new ones ticked (media/js/admin/field-new-value.js). The field is the shop's: the window says so.
 *
 *   [NV1] ★ the button: one Joomla dialog button per field, an iframe on the field's edit task in the modal layout with
 *         the form token, the header and the accessible name naming the field (its name as text, never as markup), the
 *         check-in and refresh addresses; nothing for a user who may not edit item fields, or for no field.
 *   [NV2] ★ the three popups: each field's place marked data-value-field, the one button in it after the values, from
 *         the one layout; none on a field locked out of Generate or on a retired field (one that shows only the values
 *         the product uses); the script loaded on the combinations tab under the same permission.
 *   [NV3] ★ the refresh: item.fieldsPopup with field_id draws exactly that field's place, the same as the whole popup
 *         draws it, for each popup; a field that has left the popup is not in it; refused without the token and
 *         without the products' edit permission.
 *   [NV4] ★ the controller in the window: the edit task refused without the address's token or without the item
 *         fields' edit permission, to the window's end page (refused), the field not checked out; with both, checked
 *         out to the person, held, and the form opened in the window (layout and tmpl kept); a field someone else holds
 *         refused to the end page; Apply stays in the window; Save with two new values saves both at once, after the
 *         field's own, touches no variant, and ends on the end page (save), the field checked in; the refresh then
 *         draws the field's place with the new values in the shop's order; Close ends on the end page (cancel), the
 *         field checked in. The field's own screen is as it was: no token asked, the edit layout, its general tab
 *         recalled, Save & New, no sentence, Close to the fields list.
 *   [NV5] ★ the window's pages: the form refused for an id the edit task did not hold, to the end page; the screen's
 *         permission (Joomla's dispatcher) for the modal and its end page; held, the form drawn in the window on its
 *         values (no recall), its toolbar Save, Save & Close and Close (no Save & New, for a person who may create),
 *         the sentence that the field is the shop's, the form's address keeping the window; the end page tells the
 *         opener when saved or closed and tells nothing when refused.
 *   [NV6] ★ the check-in the script sends after X or Esc: released for the holder with the token in the header;
 *         refused without the item fields' edit permission; a lock someone else holds is not released.
 *   [NV7] ★ Generate after the window's new values, as the popup posts it: every existing variant, its value links,
 *         prices, SKUs and stock rows exactly as they were, only the new value pairs created; a second Generate
 *         creates nothing.
 *   [NV8] the words and the script: the keys of the button, its name, the header and the sentence, with no long dash
 *         and no example; the asset and its dependencies; the script's rule of the values (Alfa.fieldValues.merge, run
 *         by node in tests/item/field-new-value-browser.js; skipped when node is not installed). How the script draws
 *         the place in a page (the button kept, the change event) is the browser's, seen on a shop.
 *
 * Joomla's administrator application, on a database of the run's own (tests/harness/IsolatedRun.php): on a site whose
 * database is MySQL (an installed copy), the site's own database server under a table prefix of the run's own
 * (znewval, six letters and digits, and _), every table of the component's install SQL made and dropped when the run
 * ends; in this repository, SQLite in memory. No table of the shop is read or written and no stock moves. The
 * controllers, views and layouts are the component's own, run as Joomla runs them for a request: three people, each
 * with a session of their own (Maria and Eleni may edit item fields, Nikos may edit products only), and a product with
 * two variants, its options and specifications.
 *
 *   php tests/item/field-new-value-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/field-new-value-suite.php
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
$admin = $installed ? $component : $component . '/administrator';
$adminSrc = $admin . '/src';
$siteSrc = $installed ? $docroot . '/components/com_alfa/src' : $component . '/site/src';
$media = $installed ? $docroot . '/media/com_alfa' : $component . '/media';
$installSql = $admin . '/sql/install.mysql.utf8.sql';
// Joomla installs the component's language in the administrator's language folder, not in the component's own.
$adminLanguage = $installed ? $docroot . '/administrator/language/en-GB/com_alfa.ini' : $component . '/administrator/languages/en-GB/com_alfa.ini';

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

require_once \dirname(__DIR__) . '/harness/ThisCopy.php';
ThisCopy::orRefuse(docroot: $docroot, parts: ['component', 'media']);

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

echo "A field's New value, where a product picks its values\n" . str_repeat('=', 70) . "\n";

$settings = ['secret' => 'field-new-value-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none', 'lifetime' => 15,
    'offset' => 'UTC', 'caching' => 0, 'cache_handler' => 'file', 'error_reporting' => 'default', 'sitename' => 'Shop', 'access' => 1,
    'session_metadata' => false];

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

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Input\Input;

/** The end of a request: Joomla's application closing it, or redirecting, as the dispatcher's request ends there. */
final class RequestEnded extends RuntimeException
{
}

/**
 * Joomla's administrator application, as the container makes it, whose close() and redirect() end the request the
 * suite plays instead of the process.
 */
final class SuiteApplication extends AdministratorApplication
{
    public function close($code = 0): void
    {
        throw new RequestEnded('closed');
    }

    public function redirect($url, $status = 303): void
    {
        throw new RequestEnded('redirect ' . $url);
    }
}

// The run's database and configuration, the run's values over the site's.
$run = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'znewval', settings: $settings);
$db = $run->db;
$container = Factory::getContainer();

// The component's own tables, every one its install SQL makes (on SQLite every one it can say), under the run's prefix.
$run->componentTables(installSql: $installSql);

// Joomla's own tables, as far as the requests read them: one content language, the groups a shop has with two of its
// own (Shop staff may edit item fields, Product editors may not), three people, and the component's permissions.
$own = $run->options;
$rules = json_encode([
    'core.manage' => ['10' => 1, '11' => 1],
    'alfa.items.view' => ['10' => 1, '11' => 1], 'alfa.items.edit' => ['10' => 1, '11' => 1],
    'alfa.itemfields.view' => ['10' => 1], 'alfa.itemfields.edit' => ['10' => 1], 'alfa.itemfields.create' => ['10' => 1],
]);

foreach ([
    'CREATE TABLE `#__languages` (`lang_id` INTEGER PRIMARY KEY, `asset_id` INTEGER, `lang_code` VARCHAR(7), `title` VARCHAR(50), `title_native` VARCHAR(50), `sef` VARCHAR(50), `image` VARCHAR(50), `description` VARCHAR(512), `metakey` TEXT, `metadesc` TEXT, `sitename` VARCHAR(1024), `published` INTEGER, `access` INTEGER, `ordering` INTEGER)' . $own,
    'CREATE TABLE `#__extensions` (`extension_id` INTEGER PRIMARY KEY, `package_id` INTEGER, `name` VARCHAR(100), `type` VARCHAR(20), `element` VARCHAR(100), `changelogurl` TEXT, `folder` VARCHAR(100), `client_id` INTEGER, `enabled` INTEGER, `access` INTEGER, `protected` INTEGER, `locked` INTEGER, `manifest_cache` TEXT, `params` TEXT, `custom_data` TEXT, `checked_out` INTEGER, `checked_out_time` DATETIME, `ordering` INTEGER, `state` INTEGER, `note` VARCHAR(255))' . $own,
    'CREATE TABLE `#__usergroups` (`id` INTEGER PRIMARY KEY, `parent_id` INTEGER, `lft` INTEGER, `rgt` INTEGER, `title` VARCHAR(100))' . $own,
    'CREATE TABLE `#__viewlevels` (`id` INTEGER PRIMARY KEY, `title` VARCHAR(100), `ordering` INTEGER, `rules` VARCHAR(5120))' . $own,
    'CREATE TABLE `#__user_usergroup_map` (`user_id` INTEGER, `group_id` INTEGER)' . $own,
    'CREATE TABLE `#__users` (`id` INTEGER PRIMARY KEY, `name` VARCHAR(400), `username` VARCHAR(150), `email` VARCHAR(100), `block` INTEGER, `params` TEXT)' . $own,
    'CREATE TABLE `#__assets` (`id` INTEGER PRIMARY KEY, `parent_id` INTEGER, `lft` INTEGER, `rgt` INTEGER, `level` INTEGER, `name` VARCHAR(50), `title` VARCHAR(100), `rules` VARCHAR(5120))' . $own,
    "INSERT INTO `#__assets` VALUES (1, 0, 0, 3, 0, 'root.1', 'Root Asset', '{\"core.admin\":{\"8\":1}}'), (2, 1, 1, 2, 1, 'com_alfa', 'com_alfa', " . $db->quote($rules) . ')',
    "INSERT INTO `#__languages` VALUES (1, 0, 'en-GB', 'English', 'English', 'en', 'en_gb', '', '', '', '', 1, 1, 1)",
    "INSERT INTO `#__usergroups` VALUES (1, 0, 1, 14, 'Public'), (9, 1, 2, 3, 'Guest'), (2, 1, 4, 11, 'Registered'), (10, 2, 5, 6, 'Shop staff'), (11, 2, 7, 8, 'Product editors'), (8, 1, 12, 13, 'Super Users')",
    "INSERT INTO `#__viewlevels` VALUES (1, 'Public', 0, '[1]'), (2, 'Registered', 2, '[2,8]'), (5, 'Guest', 1, '[9]')",
    "INSERT INTO `#__users` VALUES (101, 'Maria', 'maria', 'maria@shop.example', 0, '{}'), (102, 'Nikos', 'nikos', 'nikos@shop.example', 0, '{}'), (103, 'Eleni', 'eleni', 'eleni@shop.example', 0, '{}')",
    'INSERT INTO `#__user_usergroup_map` VALUES (101, 2), (101, 10), (102, 2), (102, 11), (103, 2), (103, 10)',
    // The choice type's plugin, installed and enabled as on a shop: a field's save refuses a type no plugin answers for.
    "INSERT INTO `#__extensions` (`extension_id`, `name`, `type`, `element`, `folder`, `client_id`, `enabled`, `access`, `params`) VALUES (900, 'plg_alfa-item-fields_choice', 'plugin', 'choice', 'alfa-item-fields', 0, 1, 1, '{}')",
] as $statement) {
    $db->setQuery($statement)->execute();
}

// In memory no site lays Joomla's template styles and menu: the run makes what the field's Display tab reads of them
// (PluginlayoutField: the storefront's styles, and the ones its published menu items draw with) and what the
// administrator draws with (harness SiteTemplate: its default style, Joomla's own Atum). On a site, siteTables() lays
// the shop's styles and an empty copy of its menu.
if (!$run->onSite) {
    foreach ([
        'CREATE TABLE `#__template_styles` (`id` INTEGER PRIMARY KEY, `template` VARCHAR(50), `client_id` INTEGER, `home` CHAR(7), `parent` VARCHAR(50), `inheritable` INTEGER, `params` TEXT)' . $own,
        "INSERT INTO `#__template_styles` VALUES (1, 'atum', 1, '1', '', 1, '{}')",
        'CREATE TABLE `#__menu` (`id` INTEGER PRIMARY KEY, `client_id` INTEGER, `published` INTEGER, `template_style_id` INTEGER)' . $own,
    ] as $statement) {
        $db->setQuery($statement)->execute();
    }
}

// Every other table of the site (Joomla's own, what its code reads during a request), the run's own and empty.
$run->siteTables();

// Joomla on that database, as the container makes the administrator, with its library's words and the component's.
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = new SuiteApplication($container->get(Input::class), $container->get('config'), null, $container);
$app->setDispatcher($container->get(\Joomla\Event\DispatcherInterface::class));
$app->setLogger($container->get(\Psr\Log\LoggerInterface::class));
$app->setSession($container->get(\Joomla\Session\SessionInterface::class));
$app->setUserFactory($container->get(\Joomla\CMS\User\UserFactoryInterface::class));
$app->setMenuFactory($container->get(\Joomla\CMS\Menu\MenuFactoryInterface::class));
Factory::$application = $app;
$app->loadLanguage();
(new ReflectionMethod(\Joomla\CMS\Application\CMSApplication::class, 'loadLibraryLanguage'))->invoke($app);
$language = $app->getLanguage();
$english = array_map(static fn (string $text): string => str_replace('\\"', '"', $text), parse_ini_file($adminLanguage, false, INI_SCANNER_RAW) ?: []);
$strings = new ReflectionProperty(\Joomla\CMS\Language\Language::class, 'strings');
$strings->setValue($language, $english + $strings->getValue($language));
// A page of its own for each request, the component's assets known, as the administrator's dispatch makes it.
$freshPage = static function () use ($app, $container): void {
    $app->loadDocument($container->get(\Joomla\CMS\Document\FactoryInterface::class)->createDocument('html', ['charset' => 'utf-8', 'language' => 'en-GB']));
    $app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');
};
$freshPage();
// The template the layouts draw with (harness SiteTemplate).
SiteTemplate::pin($app);
// Joomla's components, as a suite of a run sets them: the component's settings take the run's folders too.
IsolatedRun::components([
    'com_alfa' => new \Joomla\CMS\Component\ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}']),
    'com_media' => new \Joomla\CMS\Component\ComponentRecord(['id' => 2, 'option' => 'com_media', 'enabled' => 1, 'params' => '{"image_extensions":"jpg,png,webp","restrict_uploads_extensions":"jpg,png,webp"}']),
    'com_languages' => new \Joomla\CMS\Component\ComponentRecord(['id' => 3, 'option' => 'com_languages', 'enabled' => 1, 'params' => json_encode(['site' => 'en-GB', 'administrator' => 'en-GB'])]),
    'com_users' => new \Joomla\CMS\Component\ComponentRecord(['id' => 4, 'option' => 'com_users', 'enabled' => 1, 'params' => json_encode(['guest_usergroup' => 9, 'new_usertype' => 2])]),
]);
$mvc = $app->bootComponent('com_alfa')->getMVCFactory();

// The fields' and values' language tables, made by the language sync's own step and definitions, as the installer does.
$schema = \Alfa\Component\Alfa\Administrator\Helper\SyncHelper::languageSchema();

foreach (['#__alfa_item_fields', '#__alfa_item_field_values'] as $table) {
    \Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper::ensureLangSchema(tableName: $table, primaryColumnName: $schema[$table]['pk'], fields: $schema[$table]['fields']);
}

// The people: Maria and Eleni of Shop staff, Nikos of Product editors.
$person = static function (int $id, string $name): User {
    $user = new User();
    $user->id = $id;
    $user->name = $name;
    $user->username = strtolower($name);
    $user->guest = 0;

    return $user;
};
// Each person signed in with a session of their own, past its first request (Joomla sends a new session's form to its
// login page), with the registry Joomla gives a session when it starts (what the edit task holds a record in).
$sessions = [];
$signIn = static function (User $user) use ($app, &$sessions): void {
    if (!isset($sessions[$user->id])) {
        $session = new Session(new \Joomla\Session\Storage\RuntimeStorage());
        $session->start();
        $session->set('session.counter', 2);
        $session->set('registry', new \Joomla\Registry\Registry());
        $sessions[$user->id] = $session;
    }

    $app->setSession($sessions[$user->id]);
    $app->loadIdentity($user);
};
$maria = $person(101, 'Maria');
$nikos = $person(102, 'Nikos');
$eleni = $person(103, 'Eleni');

// The catalogue. Product 1, a T-shirt in category 1, with two variants on Colour and Size (Red S, Red M), each with a
// price, a SKU and a stock row; Gift wrap and Finish offered as its options, Material as its specification.
//   3 Colour     31 Red, 32 Blue          a variant dimension
//   4 Size       41 S, 42 M               a variant dimension
//   5 Material   51 Cotton, 52 Wool       informational, 51 the product's
//   6 Finish     61 Matte, 62 Gloss       unpublished, 61 offered: retired, only 61 shown
//   7 Gift wrap  71 Yes, 72 No            71 offered: an options field
//   8 Pattern    81 Plain                 a choice field outside the variants' set: locked out of Generate
//   9 Care       91 Hand wash, 92 Dry     informational, unpublished, 91 the product's: retired, only 91 shown
$fields = [3 => ['Colour', 0, 1], 4 => ['Size', 0, 1], 5 => ['Material', 1, 1], 6 => ['Finish', 0, 0], 7 => ['Gift wrap', 0, 1], 8 => ['Pattern', 0, 1], 9 => ['Care', 1, 0]];
$values = [31 => [3, 'Red'], 32 => [3, 'Blue'], 41 => [4, 'S'], 42 => [4, 'M'], 51 => [5, 'Cotton'], 52 => [5, 'Wool'], 61 => [6, 'Matte'], 62 => [6, 'Gloss'],
    71 => [7, 'Yes'], 72 => [7, 'No'], 81 => [8, 'Plain'], 91 => [9, 'Hand wash'], 92 => [9, 'Dry clean']];
$now = gmdate('Y-m-d H:i:s');

foreach ($fields as $id => [$name, $informational, $state]) {
    $db->setQuery("INSERT INTO `#__alfa_item_fields` (`id`, `type`, `informational`, `required`, `filterable`, `searchable`, `show_on_listing`, `placement`, `params`, `state`, `ordering`, `checked_out`, `created_by`, `modified_by`) VALUES ({$id}, 'choice', {$informational}, 0, 0, 0, 0, '', '{}', {$state}, {$id}, 0, 0, 0)")->execute();
    $db->setQuery('INSERT INTO `#__alfa_item_fields_en_gb` (`id_item_field`, `name`) VALUES (' . $id . ', ' . $db->quote($name) . ')')->execute();
}

foreach ($values as $id => [$field, $name]) {
    $db->setQuery("INSERT INTO `#__alfa_item_field_values` (`id`, `item_field_id`, `code`, `params`, `state`, `ordering`, `created_by`, `modified_by`) VALUES ({$id}, {$field}, NULL, '{}', 1, {$id}, 0, 0)")->execute();
    $db->setQuery('INSERT INTO `#__alfa_item_field_values_en_gb` (`id_item_field_value`, `name`, `alias`) VALUES (' . $id . ', ' . $db->quote($name) . ', ' . $db->quote(strtolower($name)) . ')')->execute();
}

$db->setQuery("INSERT INTO `#__alfa_items` (`id`, `id_category_default`, `sku`, `manage_stock`, `discount_rules`, `meta_data`, `layouts`, `state`, `created`, `modified`, `checked_out`, `created_by`, `modified_by`) VALUES (1, 1, 'TEE', 0, 1, '{}', '{}', 1, '{$now}', '{$now}', 0, 0, 0)")->execute();
$db->setQuery('INSERT INTO `#__alfa_items_categories` (`item_id`, `category_id`) VALUES (1, 1)')->execute();

foreach ([901 => [31, 41, 'TEE-RED-S', '12.50'], 902 => [31, 42, 'TEE-RED-M', '13.00']] as $id => [$colour, $size, $sku, $price]) {
    $db->setQuery("INSERT INTO `#__alfa_item_combinations` (`id`, `item_id`, `signature`, `sku`, `gtin`, `mpn`, `default_on`, `state`, `ordering`, `created_by`, `modified_by`) VALUES ({$id}, 1, '{$colour}-{$size}', '{$sku}', '', '', " . ($id === 901 ? 1 : 0) . ', 1, ' . ($id - 901) . ', 0, 0)')->execute();
    $db->setQuery("INSERT INTO `#__alfa_item_combination_values` (`combination_id`, `value_id`) VALUES ({$id}, {$colour}), ({$id}, {$size})")->execute();
    $db->setQuery("INSERT INTO `#__alfa_items_prices` (`value`, `item_id`, `combination_id`, `mode`, `currency_id`, `usergroup_id`, `user_id`, `country_id`, `state`) VALUES ({$price}, 1, {$id}, 'price', 0, 0, 0, 0, 1)")->execute();
    $db->setQuery("INSERT INTO `#__alfa_skus` (`sku`, `item_id`, `combination_id`) VALUES ('{$sku}', 1, {$id})")->execute();
    $db->setQuery("INSERT INTO `#__alfa_inventory_stock` (`item_id`, `combination_id`, `location_id`, `quantity`, `reserved_quantity`, `created`, `modified`) VALUES (1, {$id}, 1, 0, 0, '{$now}', '{$now}')")->execute();
}

$db->setQuery("INSERT INTO `#__alfa_item_option_values` (`id`, `item_id`, `value_id`, `operation`, `amount`, `apply_on`, `ordering`) VALUES (1, 1, 71, '+', 0, 'start', 0), (2, 1, 61, '+', 0, 'start', 1)")->execute();
$db->setQuery('INSERT INTO `#__alfa_item_info_values` (`item_id`, `value_id`, `ordering`) VALUES (1, 51, 0), (1, 91, 1)')->execute();

/**
 * One request, as Joomla's dispatcher runs it: the query and the posted fields, the token in the header if given, the
 * person signed in, the controller's task run. What it ended with: the redirect the task set (and its message), the
 * page or JSON it wrote, the status it sent.
 *
 * @return array{result: mixed, redirect: string, message: string, output: string, status: string, ended: string}
 */
$request = static function (User $user, string $task, array $query, array $post = [], bool $headerToken = false) use ($app, $mvc, $freshPage, $signIn): array {
    $signIn($user);
    // The person's form token where the request names TOKEN, in the address or the posted fields.
    $token = static function (array $fields): array {
        if (\array_key_exists('TOKEN', $fields)) {
            $fields[Session::getFormToken()] = $fields['TOKEN'];
            unset($fields['TOKEN']);
        }

        return $fields;
    };
    $query = $token($query);
    $post = $token($post);
    $_GET = $query;
    $_POST = $post;
    $_REQUEST = $query + $post;
    $_SERVER['REQUEST_METHOD'] = $post === [] && !$headerToken ? 'GET' : 'POST';
    unset($_SERVER['HTTP_X_CSRF_TOKEN']);

    if ($headerToken) {
        $_SERVER['HTTP_X_CSRF_TOKEN'] = Session::getFormToken();
    }

    $input = new Input();
    (new ReflectionProperty($app, 'input'))->setValue($app, $input);
    $freshPage();
    // A view of the request's own: Joomla keeps the views a controller made for the rest of the request (one per process).
    (new ReflectionProperty(\Joomla\CMS\MVC\Controller\BaseController::class, 'views'))->setValue(null, null);
    // The popups' fields, which the component keeps for the rest of a request: a request starts without them.
    (new ReflectionProperty(ItemFieldsAdminHelper::class, 'fieldsPopupCache'))->setValue(null, []);
    $app->setHeader('status', '200', true);
    [$name, $method] = explode('.', $task) + [1 => 'display'];
    $controller = $mvc->createController($name, 'Administrator', ['option' => 'com_alfa'], $app, $input);
    $ended = '';
    ob_start();

    try {
        $result = $controller->execute($method);
    } catch (RequestEnded $end) {
        $result = null;
        $ended = $end->getMessage();
    }

    $output = (string) ob_get_clean();
    [$redirect, $message] = (fn (): array => [(string) $this->redirect, (string) $this->message])->call($controller);
    $status = '200';

    foreach ($app->getHeaders() as $header) {
        if (strtolower((string) $header['name']) === 'status') {
            $status = (string) $header['value'];
        }
    }

    $app->clearHeaders();

    return ['result' => $result, 'redirect' => $redirect, 'message' => $message, 'output' => $output, 'status' => $status, 'ended' => $ended];
};

// A field's lock: who holds it.
$holder = static fn (int $fieldId): int => (int) $db->setQuery('SELECT `checked_out` FROM `#__alfa_item_fields` WHERE `id` = ' . $fieldId)->loadResult();
// Whether the person's session holds the field for its form (the edit task's holdEditId()).
$held = static fn (int $fieldId): bool => \in_array($fieldId, (array) $app->getUserState('com_alfa.edit.itemfield.id'), true);
// An address as the routed form Joomla gives it: the query of index.php.
$query = static function (string $address): array {
    parse_str((string) parse_url(html_entity_decode($address), PHP_URL_QUERY), $parts);

    return $parts;
};
$endPage = static fn (int $id, string $fromTask): array => ['option' => 'com_alfa', 'view' => 'itemfield', 'layout' => 'modalreturn', 'tmpl' => 'component', 'id' => (string) $id, 'from-task' => $fromTask];
$html = static function (string $markup): DOMXPath {
    $page = new DOMDocument();
    libxml_use_internal_errors(true);
    $page->loadHTML('<?xml encoding="utf-8"?><div id="root">' . $markup . '</div>', LIBXML_NOERROR);
    libxml_clear_errors();

    return new DOMXPath($page);
};
/** The first element a path finds on a page, or none: an attribute is read of an element only. */
$elementAt = static function (DOMXPath $page, string $path): ?DOMElement {
    $node = $page->query($path)->item(0);

    return $node instanceof DOMElement ? $node : null;
};
$render = static fn (array $data): string => LayoutHelper::render('itemfield.newvalue', $data, null, ['component' => 'com_alfa', 'client' => 1]);
$refreshOf = static fn (string $type, int $fieldId): string => 'index.php?option=com_alfa&task=item.fieldsPopup&format=json&type=' . $type . '&id=1&field_id=' . $fieldId;

// [NV1]
echo "NV1 the button\n";
$signIn($maria);
$button = $html($render(['field' => (object) ['id' => 3, 'display_name' => 'Colour'], 'refresh' => $refreshOf('generator', 3)]));
$element = $elementAt($button, '//button');
$dialog = json_decode((string) $element?->getAttribute('data-joomla-dialog'), true);
$check('[NV1] ★ one button, type button, marked as the field\'s New value, its words and its accessible name naming the field', [
    $button->query('//*[@id="root"]/*')->length, $element?->getAttribute('type'), $element?->hasAttribute('data-field-new-value'),
    trim((string) $element?->textContent), $element?->getAttribute('aria-label'), $button->query('//button/span[@aria-hidden="true"][contains(@class, "icon-plus")]')->length,
], [1, 'button', true, 'New value', 'New value for Colour', 1]);
$check('[NV1] ★ Joomla\'s dialog: an iframe on the field\'s edit task in the modal layout and the window\'s page, with the form token; the header names the field; the class the script listens for', [
    $dialog['popupType'] ?? null, $query((string) ($dialog['src'] ?? '')), $dialog['textHeader'] ?? null, $dialog['className'] ?? null,
], ['iframe', ['option' => 'com_alfa', 'task' => 'itemfield.edit', 'layout' => 'modal', 'tmpl' => 'component', 'id' => '3', Session::getFormToken() => '1'], 'Field: Colour', 'alfa-dialog-field-values']);
$check('[NV1] ★ the check-in address (the fields\' check-in task, this field) and the refresh address as given', [
    $query((string) $element?->getAttribute('data-value-checkin')), $query((string) $element?->getAttribute('data-value-refresh')),
], [['option' => 'com_alfa', 'task' => 'itemfields.checkin', 'cid' => ['3']], $query($refreshOf('generator', 3))]);
$marked = $html($render(['field' => (object) ['id' => 9, 'display_name' => '<b>Bold</b> & "co"'], 'refresh' => $refreshOf('options', 9)]));
$check('[NV1] ★ a name with markup: the dialog\'s header (drawn as HTML by Joomla\'s dialog) holds it as text, the accessible name as it is', [
    json_decode((string) $elementAt($marked, '//button')?->getAttribute('data-joomla-dialog'), true)['textHeader'] ?? null,
    $elementAt($marked, '//button')?->getAttribute('aria-label'), $marked->query('//b')->length,
], ['Field: &lt;b&gt;Bold&lt;/b&gt; &amp; &quot;co&quot;', 'New value for <b>Bold</b> & "co"', 0]);
$signIn($nikos);
$check('[NV1] ★ nothing for a person who may not edit item fields; nothing for no field', [
    trim($render(['field' => (object) ['id' => 3, 'display_name' => 'Colour'], 'refresh' => $refreshOf('generator', 3)])),
    (function () use ($signIn, $maria, $render, $refreshOf): string {
        $signIn($maria);

        return trim($render(['field' => (object) ['id' => 0, 'display_name' => 'New'], 'refresh' => $refreshOf('generator', 0)]));
    })(),
], ['', '']);

// [NV2] and [NV3]
echo "NV2 the three popups, NV3 the refresh\n";
$popup = static function (User $user, string $type, int $fieldId = 0, bool $token = true) use ($request): array {
    $answer = $request($user, 'item.fieldsPopup', ['option' => 'com_alfa', 'task' => 'item.fieldsPopup', 'format' => 'json', 'type' => $type, 'id' => '1'] + ($fieldId > 0 ? ['field_id' => (string) $fieldId] : []), [], $token);
    $json = json_decode($answer['output'], true);

    return ['status' => $answer['status'], 'success' => $json['success'] ?? null, 'message' => $json['message'] ?? null, 'html' => (string) ($json['data']['html'] ?? '')];
};
$places = static function (string $markup) use ($html): array {
    $page = $html($markup);
    $found = [];

    foreach ($page->query('//*[@data-value-field]') as $place) {
        if (!$place instanceof DOMElement) {
            continue;
        }

        $buttons = $page->query('.//button[@data-field-new-value]', $place);
        $children = array_values(array_filter(iterator_to_array($place->childNodes), static fn (DOMNode $node): bool => $node instanceof DOMElement));
        $found[$place->getAttribute('data-value-field')] = [
            'button' => $buttons->length,
            'last' => $buttons->length === 1 && end($children) === $buttons->item(0),
            // Each value a pill of the place's own, its box inside, as the script moves them.
            'values' => array_map(static fn (DOMElement $box): string => $box->getAttribute('value'), iterator_to_array($page->query('./span[contains(concat(" ", @class, " "), " value-pill ")]//input[@type="checkbox"]', $place))),
        ];
    }

    ksort($found);

    return $found;
};
$markupOf = static function (string $markup, string $fieldId) use ($html): string {
    $page = $html($markup);
    $place = $page->query('//*[@data-value-field="' . $fieldId . '"]')->item(0);

    return $place === null ? '' : (string) $place->ownerDocument->saveHTML($place);
};
$generator = $popup($maria, 'generator');
$optionsPopup = $popup($maria, 'options');
$infoPopup = $popup($maria, 'info');
$check('[NV2] ★ Generate: Colour and Size, the variants\' set, each with its button last; Pattern, locked out of the set, without one; no options field', [
    $generator['success'], $places($generator['html']),
], [true, [
    '3' => ['button' => 1, 'last' => true, 'values' => ['31', '32']],
    '4' => ['button' => 1, 'last' => true, 'values' => ['41', '42']],
    '8' => ['button' => 0, 'last' => false, 'values' => ['81']],
]]);
$check('[NV2] ★ Options: Gift wrap with its button; Finish, retired (only the value the product offers), without one; Pattern with its button', [
    $optionsPopup['success'], $places($optionsPopup['html']),
], [true, [
    '6' => ['button' => 0, 'last' => false, 'values' => ['61']],
    '7' => ['button' => 1, 'last' => true, 'values' => ['71', '72']],
    '8' => ['button' => 1, 'last' => true, 'values' => ['81']],
]]);
$check('[NV2] ★ Specifications: Material with its button; Care, retired (only the value the product shows), without one', [$infoPopup['success'], $places($infoPopup['html'])], [true, [
    '5' => ['button' => 1, 'last' => true, 'values' => ['51', '52']],
    '9' => ['button' => 0, 'last' => false, 'values' => ['91']],
]]);
$refreshAddresses = array_map(static fn (DOMElement $button): array => $query($button->getAttribute('data-value-refresh')), iterator_to_array($html($generator['html'] . $optionsPopup['html'] . $infoPopup['html'])->query('//button[@data-field-new-value]')));
$check('[NV2] ★ each button asks for its own field\'s place in its own popup', $refreshAddresses, array_map($query, [
    $refreshOf('generator', 3), $refreshOf('generator', 4), $refreshOf('options', 7), $refreshOf('options', 8), $refreshOf('info', 5),
]));
$layouts = array_map(static fn (string $file): string => (string) file_get_contents($admin . '/layouts/combinations/' . $file . '.php'), ['generator' => 'generator', 'options' => 'options_editor', 'info' => 'info_editor']);
$tab = (string) file_get_contents($admin . '/tmpl/item/edit_combinations.php');
$check('[NV2] the three popups draw the button only through the one layout, and the combinations tab loads the script under the item fields\' edit permission', [
    array_map(static fn (string $code): array => [substr_count($code, "LayoutHelper::render('itemfield.newvalue'"), substr_count($code, 'data-joomla-dialog'), substr_count($code, 'data-value-field=')], $layouts),
    preg_match("/if \\(AlfaHelper::can\\(section: 'itemfields', action: 'edit'\\)\\) \\{\\s*\\\$wa->useScript\\('com_alfa\\.field-new-value'\\);\\s*\\}/", $tab),
], [['generator' => [1, 0, 1], 'options' => [1, 0, 1], 'info' => [1, 0, 1]], 1]);

$check('[NV3] ★ with field_id, the place of that field only, the same as the whole popup draws it, in each popup', [
    array_keys($places($popup($maria, 'generator', 3)['html'])), $markupOf($popup($maria, 'generator', 3)['html'], '3') === $markupOf($generator['html'], '3'),
    array_keys($places($popup($maria, 'options', 7)['html'])), $markupOf($popup($maria, 'options', 7)['html'], '7') === $markupOf($optionsPopup['html'], '7'),
    array_keys($places($popup($maria, 'info', 5)['html'])), $markupOf($popup($maria, 'info', 5)['html'], '5') === $markupOf($infoPopup['html'], '5'),
], [[3], true, [7], true, [5], true]);
$check('[NV3] ★ a field that is not in that popup is not in the answer: Material in Generate, Colour (a variant dimension) in Options', [
    $places($popup($maria, 'generator', 5)['html']), $places($popup($maria, 'options', 3)['html']),
], [[], []]);
$refusedToken = $popup($maria, 'generator', 3, false);
$refusedRight = $popup($person(104, 'Guest'), 'generator', 3);
$check('[NV3] ★ refused without the token, and without the products\' edit permission: status 403, nothing drawn', [
    [$refusedToken['status'], $refusedToken['success'], $refusedToken['html']], [$refusedRight['status'], $refusedRight['success'], $refusedRight['html']],
], [['403', false, ''], ['403', false, '']]);

// [NV4]
echo "NV4 the controller in the window\n";
$modal = static fn (int $id, bool $token = true): array => ['option' => 'com_alfa', 'task' => 'itemfield.edit', 'layout' => 'modal', 'tmpl' => 'component', 'id' => (string) $id]
    + ($token ? ['TOKEN' => '1'] : []);
$noToken = $request($maria, 'itemfield.edit', $modal(3, false));
$check('[NV4] ★ the edit task without the address\'s token: refused to the end page, the field not checked out nor held', [
    $noToken['result'], $query($noToken['redirect']), $noToken['message'], $holder(3), $held(3),
], [false, $endPage(3, 'refused'), \Joomla\CMS\Language\Text::_('JINVALID_TOKEN_NOTICE'), 0, false]);
$noRight = $request($nikos, 'itemfield.edit', $modal(3));
$check('[NV4] ★ the edit task for a person who may not edit item fields: refused to the end page, the field not checked out', [
    $noRight['result'], $query($noRight['redirect']), $holder(3),
], [false, $endPage(3, 'refused'), 0]);
$opened = $request($maria, 'itemfield.edit', $modal(3));
$check('[NV4] ★ with both: the field checked out to the person and held for the form, the form opened in the window', [
    $opened['result'], $holder(3), $held(3), $query($opened['redirect']),
], [true, 101, true, ['option' => 'com_alfa', 'view' => 'itemfield', 'tmpl' => 'component', 'layout' => 'modal', 'id' => '3']]);
$taken = $request($eleni, 'itemfield.edit', $modal(3));
$takenPage = $request($eleni, 'display', $query($taken['redirect']));
$check('[NV4] ★ a field someone else holds: refused, never the form; the window lands on its end page with Joomla\'s reason, the lock still Maria\'s', [
    $taken['result'], $query($takenPage['redirect']), str_starts_with($taken['message'], 'Check-out failed with the following error'), $holder(3),
], [false, $endPage(3, 'refused'), true, 101]);
// The variants as they are before the field's window saves anything: their rows, value links, prices, SKUs and stock.
$combinationTables = ['alfa_item_combinations' => 'id', 'alfa_item_combination_values' => 'combination_id', 'alfa_items_prices' => 'combination_id', 'alfa_skus' => 'combination_id', 'alfa_inventory_stock' => 'combination_id'];
$snapshot = static function (array $ids) use ($db, $combinationTables): array {
    $rows = [];

    foreach ($combinationTables as $table => $key) {
        $rows[$table] = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__' . $table) . ' WHERE ' . $db->quoteName($key) . ' IN (' . implode(',', $ids) . ')')->loadAssocList();
        // In one order whatever order the database reads them in.
        usort($rows[$table], static fn (array $a, array $b): int => strcmp((string) json_encode($a), (string) json_encode($b)));
    }

    return $rows;
};
$before = $snapshot([901, 902]);
// The field's form as the window posts it: its name, type and state, its values as the subform's rows (an id for a
// value the field has, none for a new one).
$form = static fn (int $id, string $task): array => ['option' => 'com_alfa', 'layout' => 'modal', 'tmpl' => 'component', 'id' => (string) $id, 'task' => $task];
$fieldPost = static function (array $rows): array {
    $values = [];

    foreach (array_values($rows) as $i => [$id, $name]) {
        $values['values' . $i] = ['id' => $id, 'name' => ['en_gb' => $name], 'code' => '', 'state' => 1];
    }

    return ['jform' => ['id' => 3, 'name_en_gb' => 'Colour', 'type' => 'choice', 'state' => 1, 'values' => $values], 'TOKEN' => '1'];
};
$colours = static fn (): array => array_map(
    static fn (array $row): array => [(int) $row['id'], $row['name']],
    $db->setQuery('SELECT v.`id`, l.`name` FROM `#__alfa_item_field_values` v JOIN `#__alfa_item_field_values_en_gb` l ON l.`id_item_field_value` = v.`id` WHERE v.`item_field_id` = 3 ORDER BY v.`ordering`, v.`id`')->loadAssocList(),
);
$apply = $request($maria, 'itemfield.apply', $form(3, 'itemfield.apply'), $fieldPost([[31, 'Red'], [32, 'Blue']]));
$check('[NV4] ★ Apply stays in the window, on the form, the field still the person\'s', [
    $query($apply['redirect']), $holder(3), $held(3),
], [['option' => 'com_alfa', 'view' => 'itemfield', 'tmpl' => 'component', 'layout' => 'modal', 'id' => '3'], 101, true]);
$save = $request($maria, 'itemfield.save', $form(3, 'itemfield.save'), $fieldPost([[31, 'Red'], [32, 'Blue'], [0, 'Green'], [0, 'Black']]));
$check('[NV4] ★ Save & Close with two new values ends on the end page (save), the field checked in and no longer held', [
    $query($save['redirect']), $save['message'], $holder(3), $held(3),
], [$endPage(3, 'save'), 'Item saved.', 0, false]);
$made = $colours();
[$green, $black] = [(int) ($made[2][0] ?? 0), (int) ($made[3][0] ?? 0)];
$check('[NV4] ★ both new values saved at once, after the field\'s own, and the variants untouched by the save', [
    array_column($made, 1), $green > 0 && $black > 0, $snapshot([901, 902]) === $before,
], [['Red', 'Blue', 'Green', 'Black'], true, true]);
$refreshed = $places($popup($maria, 'generator', 3)['html']);
$check('[NV4] ★ the refresh after the save: the field\'s place with its new values, in the shop\'s order, ready to tick, the button still last', $refreshed, [
    '3' => ['button' => 1, 'last' => true, 'values' => ['31', '32', (string) $green, (string) $black]],
]);
$request($maria, 'itemfield.edit', $modal(3));
$cancel = $request($maria, 'itemfield.cancel', $form(3, 'itemfield.cancel'), ['TOKEN' => '1']);
$check('[NV4] ★ Close ends on the end page (cancel), the field checked in and no longer held', [
    $query($cancel['redirect']), $holder(3), $held(3),
], [$endPage(3, 'cancel'), 0, false]);
$outside = $request($maria, 'itemfield.edit', ['option' => 'com_alfa', 'task' => 'itemfield.edit', 'id' => '3']);
$outsidePage = $html($request($maria, 'display', ['option' => 'com_alfa', 'view' => 'itemfield', 'layout' => 'edit', 'id' => '3'])['output']);
// The screen's toolbar, which the administrator's template draws above the page.
$outsideBar = $html($app->getDocument()->getToolbar('toolbar')->render());
$outsideClose = $request($maria, 'itemfield.cancel', ['option' => 'com_alfa', 'task' => 'itemfield.cancel', 'id' => '3'], ['TOKEN' => '1']);
$check('[NV4] the field\'s own screen is as it was: its edit task asks no token and opens the edit layout, on its general tab with recall, Save & New for a person who may create, no sentence; Close goes to the fields list', [
    $outside['result'], $query($outside['redirect']),
    array_map(static fn (DOMElement $tab): string => $tab->getAttribute('id'), iterator_to_array($outsidePage->query('//joomla-tab[@id="myTab"]//joomla-tab-element[@active]'))),
    $outsidePage->query('//joomla-tab[@id="myTab"][@recall]')->length, $outsideBar->query('//joomla-toolbar-button[@task="itemfield.save2new"]')->length,
    $outsidePage->query('//div[contains(@class, "alert-info")][contains(., "The field belongs to the shop")]')->length,
    $query($outsideClose['redirect']), $holder(3),
], [true, ['option' => 'com_alfa', 'view' => 'itemfield', 'layout' => 'edit', 'id' => '3'], ['general'], 1, 1, 0, ['option' => 'com_alfa', 'view' => 'itemfields'], 0]);

// [NV5]
echo "NV5 the window's pages\n";
$unheld = $request($maria, 'display', ['option' => 'com_alfa', 'view' => 'itemfield', 'layout' => 'modal', 'tmpl' => 'component', 'id' => '4']);
$check('[NV5] ★ the form in the window for an id the edit task did not hold: refused to the end page with Joomla\'s reason, nothing drawn', [
    $unheld['result'], $query($unheld['redirect']), $unheld['message'], $unheld['output'],
], [false, $endPage(4, 'refused'), 'You are not permitted to use that link to directly access that page (#4).', '']);
$check('[NV5] ★ the screen\'s permission for the window and its end page: item fields\' edit (Maria yes, Nikos no); the form\'s own screen as before', [
    AlfaHelper::mayOpenScreen(view: 'itemfield', layout: 'modal', id: 3, user: $maria), AlfaHelper::mayOpenScreen(view: 'itemfield', layout: 'modal', id: 3, user: $nikos),
    AlfaHelper::mayOpenScreen(view: 'itemfield', layout: 'modalreturn', id: 3, user: $maria), AlfaHelper::mayOpenScreen(view: 'itemfield', layout: 'modalreturn', id: 3, user: $nikos),
    AlfaHelper::isRecordForm(view: 'itemfield', layout: 'modal'), AlfaHelper::isRecordForm(view: 'itemfield', layout: 'modalreturn'), AlfaHelper::isRecordForm(view: 'itemfield', layout: 'edit'),
], [true, false, true, false, true, false, true]);
$request($maria, 'itemfield.edit', $modal(3));
$drawn = $request($maria, 'display', ['option' => 'com_alfa', 'view' => 'itemfield', 'layout' => 'modal', 'tmpl' => 'component', 'id' => '3']);
$page = $html($drawn['output']);
$tabs = $elementAt($page, '//joomla-tab[@id="myTab"]');
$active = array_map(static fn (DOMElement $tab): string => $tab->getAttribute('id'), iterator_to_array($page->query('//joomla-tab[@id="myTab"]//joomla-tab-element[@active]')));
$formAddress = $elementAt($page, '//form[@id="itemfield-form"]')?->getAttribute('action');
$check('[NV5] ★ held: the form drawn in the window, opening on its values every time (no recall), its address keeping the window', [
    $drawn['redirect'], $page->query('//form[@id="itemfield-form"]')->length, $active, $tabs?->hasAttribute('recall'),
    $query((string) $formAddress),
], ['', 1, ['values'], false, ['option' => 'com_alfa', 'layout' => 'modal', 'tmpl' => 'component', 'id' => '3']]);
$toolbar = array_map(static fn (DOMElement $button): string => trim($button->textContent), iterator_to_array($page->query('//div[contains(@class, "subhead")]//joomla-toolbar-button//button')));
$check('[NV5] ★ the toolbar above the form: Save, Save & Close and Close, no Save & New (the person may create); the sentence that the field is the shop\'s, once', [
    $toolbar, $page->query('//div[contains(@class, "alert-info")][contains(., "The field belongs to the shop: its values apply to every product that uses it.")]')->length,
], [['Save', 'Save & Close', 'Close'], 1]);
// What the request's page asks of the browser: Joomla's modal-content-select, and what it is told.
$script = static fn (): array => [
    'asset' => $app->getDocument()->getWebAssetManager()->isAssetActive('script', 'modal-content-select'),
    'options' => $app->getDocument()->getScriptOptions('content-select-on-load'),
];
$saved = $request($maria, 'display', $endPage(3, 'save'));
$savedScript = $script();
$closed = $request($maria, 'display', $endPage(3, 'cancel'));
$closedScript = $script();
$check('[NV5] ★ the end page after Save and after Close tells the opener: Joomla\'s modal-content-select with the field', [
    $saved['redirect'], $savedScript, $closed['redirect'], $closedScript,
], ['', ['asset' => true, 'options' => ['contentType' => 'com_alfa.itemfield', 'id' => 3]], '', ['asset' => true, 'options' => ['contentType' => 'com_alfa.itemfield', 'id' => 3]]]);
$refusedPage = $request($maria, 'display', $endPage(3, 'refused'));
$check('[NV5] ★ the end page when refused tells nothing: no script, no options', [$refusedPage['redirect'], $script()], ['', ['asset' => false, 'options' => []]]);
$request($maria, 'itemfield.cancel', $form(3, 'itemfield.cancel'), ['TOKEN' => '1']);

// [NV6]
echo "NV6 the check-in after X or Esc\n";
$request($maria, 'itemfield.edit', $modal(4));
$checkin = static fn (User $user, int $id): array => $request($user, 'itemfields.checkin', ['option' => 'com_alfa', 'task' => 'itemfields.checkin', 'cid' => [(string) $id]], [], true);
$byNikos = $checkin($nikos, 4);
$check('[NV6] ★ refused for a person who may not edit item fields, the token in the header: the lock stays', [$byNikos['result'], $holder(4)], [false, 101]);
$byEleni = $checkin($eleni, 4);
$check('[NV6] ★ a lock someone else holds is not released by a person without Global Check-in', [$byEleni['result'], $holder(4)], [false, 101]);
$byMaria = $checkin($maria, 4);
$check('[NV6] ★ released for the holder, the token in the header', [$byMaria['result'], $holder(4)], [true, 0]);
$noHeader = $request($maria, 'itemfields.checkin', ['option' => 'com_alfa', 'task' => 'itemfields.checkin', 'cid' => ['4']], ['nothing' => '1']);
$check('[NV6] without the token the check-in is refused before anything (Joomla\'s form token)', [$noHeader['result'] !== true, $noHeader['ended'] !== '' || $noHeader['redirect'] !== ''], [true, true]);

// [NV7]
echo "NV7 Generate after new values\n";
// Generate as the popup posts it, with Red and the two values the window saved (Green, Black) by S and M.
$generate = static fn (): array => $request($maria, 'item.generateCombinations', ['option' => 'com_alfa', 'task' => 'item.generateCombinations', 'format' => 'json', 'id' => '1'], [
    'values' => [3 => ['31', (string) $green, (string) $black], 4 => ['41', '42']], 'TOKEN' => '1',
]);
// Each variant of the product as the values it links, in the order made.
$tuples = static function () use ($db): array {
    $tuples = [];

    foreach ($db->setQuery('SELECT `combination_id`, `value_id` FROM `#__alfa_item_combination_values` WHERE `combination_id` IN (SELECT `id` FROM `#__alfa_item_combinations` WHERE `item_id` = 1) ORDER BY `combination_id`, `value_id`')->loadAssocList() as $link) {
        $tuples[(int) $link['combination_id']][] = (int) $link['value_id'];
    }

    return array_values($tuples);
};
$generated = json_decode($generate()['output'], true);
$check('[NV7] ★ Generate with Red, Green and Black by S and M: the four new pairs only, after the two there were', [$generated['success'] ?? null, $generated['data']['created'] ?? null, $tuples()], [
    true, 4, [[31, 41], [31, 42], [41, $green], [42, $green], [41, $black], [42, $black]],
]);
$check('[NV7] ★ the two variants that were there: every column of their rows, value links, prices, SKUs and stock rows as they were', $snapshot([901, 902]), $before);
$again = json_decode($generate()['output'], true);
$check('[NV7] ★ a second Generate of the same values creates nothing', [$again['data']['created'] ?? null, \count($tuples())], [0, 6]);

// [NV8]
echo "NV8 the words and the script\n";
$keys = ['COM_ALFA_ITEMFIELD_NEW_VALUE', 'COM_ALFA_ITEMFIELD_NEW_VALUE_FOR', 'COM_ALFA_ITEMFIELD_NEW_VALUE_WINDOW', 'COM_ALFA_ITEMFIELD_NEW_VALUE_SHARED'];
$words = array_intersect_key($english, array_flip($keys));
$check('[NV8] the words: the button, its name, the header and the sentence, with no long dash and no example', [
    $words, array_filter($words, static fn (string $text): bool => preg_match('/\x{2014}|\x{2013}|--|e\.g\.|for example|such as/iu', $text) === 1),
], [[
    'COM_ALFA_ITEMFIELD_NEW_VALUE' => 'New value', 'COM_ALFA_ITEMFIELD_NEW_VALUE_FOR' => 'New value for %s', 'COM_ALFA_ITEMFIELD_NEW_VALUE_WINDOW' => 'Field: %s',
    'COM_ALFA_ITEMFIELD_NEW_VALUE_SHARED' => 'The field belongs to the shop: its values apply to every product that uses it.',
], []]);
$assets = json_decode((string) file_get_contents($media . '/joomla.asset.json'), true);
$asset = array_values(array_filter($assets['assets'] ?? [], static fn (array $one): bool => $one['name'] === 'com_alfa.field-new-value'));
$check('[NV8] the script\'s asset: its .min, after Joomla\'s dialog-autocreate and the refusal\'s script', [
    \count($asset), $asset[0]['type'] ?? null, $asset[0]['uri'] ?? null, $asset[0]['dependencies'] ?? null,
], [1, 'script', 'com_alfa/admin/field-new-value.min.js', ['core', 'joomla.dialog-autocreate', 'com_alfa.admin.refusal']]);

// The browser's half: the script's rule of the values, run by node on the cases below.
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
$cases = [
    'untouched' => [['order' => ['31', '32'], 'ticked' => ['31'], 'moved' => false], ['order' => ['31', '33', '32'], 'enabled' => ['31', '33', '32']]],
    'dragged' => [['order' => ['32', '31'], 'ticked' => ['32'], 'moved' => true], ['order' => ['31', '32', '33', '34'], 'enabled' => ['31', '32', '33', '34']]],
    'removed' => [['order' => ['31', '32', '35'], 'ticked' => ['32', '35'], 'moved' => true], ['order' => ['31', '32'], 'enabled' => ['31', '32']]],
    'offered' => [['order' => ['71', '72'], 'ticked' => [], 'moved' => false], ['order' => ['71', '72', '73'], 'enabled' => ['72', '73']]],
    'unticked' => [['order' => ['31', '32'], 'ticked' => [], 'moved' => false], ['order' => ['31', '32'], 'enabled' => ['31', '32']]],
    'fixed' => [['order' => ['71'], 'ticked' => [], 'moved' => false], ['order' => ['71', '72', '73'], 'enabled' => ['73']]],
];
$want = [
    'untouched' => ['order' => ['31', '33', '32'], 'ticked' => ['31', '33']],
    'dragged' => ['order' => ['32', '31', '33', '34'], 'ticked' => ['32', '33', '34']],
    'removed' => ['order' => ['31', '32'], 'ticked' => ['32']],
    'offered' => ['order' => ['71', '72', '73'], 'ticked' => ['73']],
    'unticked' => ['order' => ['31', '32'], 'ticked' => []],
    'fixed' => ['order' => ['71', '72', '73'], 'ticked' => ['73']],
];

if ($node === '') {
    echo "  skip  [NV8] the script's rule of the values: node is not installed here\n";
} else {
    $process = proc_open([$node, __DIR__ . '/field-new-value-browser.js'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fwrite($pipes[0], (string) json_encode(['script' => $media . '/js/admin/field-new-value.js', 'cases' => $cases]));
    fclose($pipes[0]);
    $answer = json_decode((string) stream_get_contents($pipes[1]), true);
    $errors = (string) stream_get_contents($pipes[2]);
    proc_close($process);
    $check('[NV8] ★ the script\'s rule: ticks kept, new values ticked, a removed value gone, a value that cannot be changed left as drawn, new or not, the shop\'s order unless dragged, then new values after', [$answer, $errors], [$want, '']);
}

echo str_repeat('=', 70) . "\nfield new value: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
