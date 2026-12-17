<?php

/**
 * BACK-IN-STOCK ALERTS IN THE ADMINISTRATOR: THE STOCK ALERTS LIST, ITS DELETE, ITS PLACE IN THE MENU AND ITS TOUR, AND
 * THE COUNT ON A PRODUCT'S STOCK TAB.
 *
 *   [AD1] ★ the list (StockalertsModel): each request with its product's name and code, the variant's name (its values
 *         in the product's order of its fields), the address, the account it was made with (a customer's record when
 *         there is one), the name of its language; the newest first; filtered by product and by status (waiting, sent);
 *         searched by address, product name or code; sorted by Joomla's own keys (name, date, language, status, id).
 *   [AD2] ★ the filter form: the search, the product (only the products somebody asked about, by name) and the status;
 *         its sort and page size fields are Joomla's own (their words in Joomla's language file), the sort opening in
 *         the order the model opens the list in.
 *   [AD3] ★ delete: refused (403) to a user without the Stock group's delete, even with the stock screens' view; with
 *         it, the chosen requests go, one or many, the others stay, and the message counts them; nothing chosen,
 *         nothing goes.
 *   [AD4] ★ its place: the menu's entry in the Inventory group, shown with the stock screens' view permission; the
 *         screen opens with that permission and not without; the delete task needs the Stock group's delete; its tour
 *         is the screen's Help, and every step's words are in the tours' language file.
 *   [AD5] ★ the product's Stock tab: the count of the requests waiting for the product, any variant, linked to the list
 *         filtered to the product and its waiting requests; no button when nobody waits.
 *   [AD6] ★ the list as drawn: the columns in their order, a guest named so, a customer's name a link to the customer
 *         only for a user who may edit customers, the status as words, the date sent only once sent; the boxes to
 *         choose rows only for a user who may delete and never in the product's window, whose form keeps to the
 *         window.
 *
 * The run is on tables of its own (harness IsolatedRun): SQLite in memory in the repository, the site's MySQL under a
 * prefix of its own on an installed copy; the component's tables from its install SQL, dropped at its end.
 *
 *   php tests/inventory/stock-alerts-admin-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/inventory/stock-alerts-admin-suite.php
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
$installSql = $admin . '/sql/install.mysql.utf8.sql';
$languages = $installed ? $docroot . '/administrator/language/en-GB' : $admin . '/languages/en-GB';
$media = $installed ? $docroot . '/media/com_alfa' : $component . '/media';

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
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
$try = static function (callable $arm): mixed {
    try {
        return $arm();
    } catch (Throwable $e) {
        return 'threw ' . $e::class . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
    }
};

echo "Back-in-stock alerts in the administrator\n" . str_repeat('=', 70) . "\n";

$settings = ['secret' => 'stock-alerts-admin-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none',
    'lifetime' => 15, 'offset' => 'UTC', 'caching' => 0, 'cache_handler' => 'file', 'error_reporting' => 'default',
    'sitename' => 'Shop', 'access' => 1, 'session_metadata' => false, 'mailfrom' => 'test@easylogic.gr', 'fromname' => 'Shop'];

$_SERVER['HTTP_HOST'] = 'shop.example';
// The administrator's own address: on the command line Joomla 6 takes the site's folder from it as it stands, and an
// index.php in it would count as a folder; earlier Joomla takes it from the script's name.
$_SERVER['REQUEST_URI'] = '/administrator/';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';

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

use Alfa\Component\Alfa\Administrator\Controller\StockalertsController;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\TourHelper;
use Alfa\Component\Alfa\Administrator\Model\StockalertsModel;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Alfa\Component\Alfa\Administrator\View\Item\HtmlView as ItemView;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\CMS\WebAsset\WebAssetItem;
use Joomla\CMS\WebAsset\WebAssetItemInterface;
use Joomla\CMS\WebAsset\WebAssetManager;
use Joomla\CMS\WebAsset\WebAssetRegistry;

$run = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zstockadmin', settings: $settings);
// The component's tables the list reads: the requests, the products and their variants' values, the customers.
$run->componentTables(installSql: $installSql, tables: [
    'alfa_stock_alerts', 'alfa_items', 'alfa_item_combinations', 'alfa_item_combination_values', 'alfa_item_field_values',
    'alfa_item_fields', 'alfa_item_field_overrides', 'alfa_users',
]);
$db = $run->db;

if (!$db instanceof \Joomla\Database\DatabaseDriver) {
    fwrite(STDERR, "The run's database is not one of Joomla's drivers.\n");
    exit(2);
}

if (!$run->onSite) {
    // In memory there is no site: Joomla's two tables the list joins, the languages and the accounts, made with what
    // the list reads of them.
    $db->setQuery('CREATE TABLE `#__languages` (`lang_id` INTEGER PRIMARY KEY, `asset_id` INTEGER, `lang_code` VARCHAR(7), `title` VARCHAR(50), `title_native` VARCHAR(50), `sef` VARCHAR(50), `image` VARCHAR(50), `description` VARCHAR(512), `metakey` TEXT, `metadesc` TEXT, `sitename` VARCHAR(1024), `published` INTEGER, `access` INTEGER, `ordering` INTEGER)' . $run->options)->execute();
    $db->setQuery('CREATE TABLE `#__users` (`id` INTEGER PRIMARY KEY, `name` VARCHAR(400), `username` VARCHAR(150), `email` VARCHAR(100), `password` VARCHAR(100), `block` INTEGER, `sendEmail` INTEGER, `registerDate` DATETIME, `lastvisitDate` DATETIME, `activation` VARCHAR(100), `params` TEXT, `lastResetTime` DATETIME, `resetCount` INTEGER, `otpKey` VARCHAR(1000), `otep` VARCHAR(1000), `requireReset` INTEGER, `authProvider` VARCHAR(100))' . $run->options)->execute();
}

$run->siteTables();
$db->setQuery('INSERT INTO `#__languages` (`lang_id`, `asset_id`, `lang_code`, `title`, `title_native`, `sef`, `image`, `description`, `metakey`, `metadesc`, `sitename`, `published`, `access`, `ordering`)'
    . " VALUES (1, 0, 'en-GB', 'English (en-GB)', 'English', 'en', 'en_gb', '', '', '', '', 1, 1, 1), (2, 0, 'el-GR', 'Greek', 'Ελληνικά', 'el', 'el_gr', '', '', '', '', 1, 1, 2)")->execute();
$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
// A docroot of Joomla's sources alone may hold no metadata of its language: English, as the administrator's is here.
$metadata = new ReflectionProperty(\Joomla\Language\Language::class, 'metadata');

if ($metadata->getValue($app->getLanguage()) === null) {
    $metadata->setValue($app->getLanguage(), ['name' => 'English', 'nativeName' => 'English', 'tag' => 'en-GB', 'rtl' => 0, 'locale' => 'en_GB', 'firstDay' => 0, 'weekEnd' => '0,6']);
}

$strings = new ReflectionProperty(Language::class, 'strings');
$strings->setValue($app->getLanguage(), array_map(
    static fn (string $text): string => str_replace('\\"', '"', $text),
    (parse_ini_file($languages . '/com_alfa.ini', false, INI_SCANNER_RAW) ?: []) + (parse_ini_file($docroot . '/administrator/language/en-GB/joomla.ini', false, INI_SCANNER_RAW) ?: []),
) + $strings->getValue($app->getLanguage()));
// The forms are this copy's: its filter form, before any the docroot holds.
Form::addFormPath($admin . '/forms');
// No plugin takes part (none is laid in memory), and the administrator's template is the one its layouts draw with.
(new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, []);
SiteTemplate::pin(app: $app, db: $db);
$app->loadDocument();
// The layouts' scripts and styles are named, never read: the arms read the markup, and a docroot of Joomla's sources
// has no media folder.
$app->getDocument()->setWebAssetManager(new WebAssetManager(new class () extends WebAssetRegistry {
    public function exists(string $type, string $name): bool
    {
        return true;
    }

    public function get(string $type, string $name): WebAssetItemInterface
    {
        return new WebAssetItem($name);
    }
}));

// A user who holds the permissions given, by name, and no other.
$userWith = static function (array $permissions): User {
    $user = new class () extends User {
        /** @var list<string> */
        public array $held = [];

        public function authorise($action, $assetname = null)
        {
            return \in_array($action, $this->held, true);
        }
    };
    $user->id = 900;
    $user->held = $permissions;

    return $user;
};

// Two products: 7, a coat, with no variants, and 8, a boot, whose variant 81 is size M in red (size the first of its
// fields). Their names, and the values', in English, the screen's language.
$db->setQuery('CREATE TABLE `#__alfa_items_en_gb` (`id_item` INTEGER PRIMARY KEY, `name` TEXT)' . $run->options)->execute();
$db->setQuery('CREATE TABLE `#__alfa_item_field_values_en_gb` (`id_item_field_value` INTEGER PRIMARY KEY, `name` TEXT)' . $run->options)->execute();

foreach ([7 => ['Coat', 'C-7'], 8 => ['Boot', 'B-8'], 9 => ['Hat', 'H-9']] as $itemId => [$name, $sku]) {
    $db->setQuery('INSERT INTO `#__alfa_items` (`id`, `state`, `sku`, `manage_stock`, `stock`, `available_quantity`, `id_category_default`, `created`, `modified`)'
        . " VALUES ({$itemId}, 1, '{$sku}', 1, 0, 0, 0, '2026-12-01 00:00:00', '2026-12-01 00:00:00')")->execute();
    $db->setQuery("INSERT INTO `#__alfa_items_en_gb` (`id_item`, `name`) VALUES ({$itemId}, '{$name}')")->execute();
}

$db->setQuery("INSERT INTO `#__alfa_item_fields` (`id`, `type`, `ordering`, `state`) VALUES (2, 'choice', 2, 1), (1, 'choice', 1, 1)")->execute();
$db->setQuery("INSERT INTO `#__alfa_item_field_values` (`id`, `item_field_id`, `ordering`) VALUES (11, 1, 1), (21, 2, 1)")->execute();
$db->setQuery("INSERT INTO `#__alfa_item_field_values_en_gb` (`id_item_field_value`, `name`) VALUES (11, 'M'), (21, 'Red')")->execute();
$db->setQuery("INSERT INTO `#__alfa_item_combinations` (`id`, `item_id`, `signature`, `state`) VALUES (81, 8, '11-21', 1)")->execute();
$db->setQuery('INSERT INTO `#__alfa_item_combination_values` (`combination_id`, `value_id`) VALUES (81, 21), (81, 11)')->execute();
// Two accounts: 42 is a customer of the shop (its record 5), 43 an account with no customer record.
$db->setQuery("INSERT INTO `#__users` (`id`, `name`, `username`, `email`, `password`, `block`, `sendEmail`, `registerDate`, `params`) VALUES (42, 'Eleni', 'eleni', 'test+eleni@easylogic.gr', '', 0, 0, '2026-01-01 00:00:00', '{}'), (43, 'Nikos', 'nikos', 'test+nikos@easylogic.gr', '', 0, 0, '2026-01-01 00:00:00', '{}')")->execute();
$db->setQuery("INSERT INTO `#__alfa_users` (`id`, `id_user`, `note`) VALUES (5, 42, '')")->execute();

$alerts = new StockAlerts($db);
$alert = static function (int $itemId, int $combinationId, string $email, int $userId, string $language, string $created) use ($db): int {
    $row = (object) [
        'id_item' => $itemId, 'id_combination' => $combinationId, 'email' => $email, 'id_user' => $userId, 'language' => $language,
        'ip_hash' => str_repeat('a', 64), 'created' => $created, 'waiting' => 1,
    ];
    $db->insertObject('#__alfa_stock_alerts', $row, 'id');

    return (int) $row->id;
};
// A guest's request for the coat, the oldest; the customer's for the boot's variant, sent since; an account's with no
// customer record for the coat, in Greek, the newest.
$guest = $alert(7, 0, 'test@easylogic.gr', 0, 'en-GB', '2026-12-10 09:00:00');
$customer = $alert(8, 81, 'test+eleni@easylogic.gr', 42, 'en-GB', '2026-12-11 09:00:00');
$account = $alert(7, 0, 'test+nikos@easylogic.gr', 43, 'el-GR', '2026-12-12 09:00:00');
$alerts->markSent(id: $customer, now: '2026-12-13 10:00:00');

// The list as the screen asks for it: the request's filters and sort set on the input, a fresh model reading them.
$input = $app->getInput();
$list = static function (array $filter = [], array $listState = []) use ($input, $app, $db): StockalertsModel {
    $app->setUserState('com_alfa.stockalerts', null);
    $input->set('filter', $filter + ['search' => '', 'item_id' => '', 'state' => '']);
    $input->set('list', $listState + ['fullordering' => 'a.id DESC', 'limit' => '20']);

    return new StockalertsModel(['dbo' => $db]);
};
$ids = static function (StockalertsModel $model): array {
    $rows = $model->getItems();

    // A list that cannot be read answers false, its reason kept on the model: the arm shows it.
    return $rows === false ? array_map('strval', $model->getErrors()) : array_map(static fn (object $row): int => (int) $row->id, $rows);
};

// ── AD1 ─────────────────────────────────────────────────────────────────────
echo "AD1 the list\n";
$rows = $try(static function () use ($list): array {
    $rows = [];

    foreach ($list()->getItems() ?: [] as $row) {
        $rows[] = [(int) $row->id, (string) $row->name, (string) $row->variant, (string) $row->item_sku, (string) $row->email,
            (int) $row->id_user, (string) ($row->user_name ?? ''), (int) ($row->customer_id ?? 0), (string) ($row->language_title ?? ''),
            $row->notified === null ? null : substr((string) $row->notified, 0, 16)];
    }

    return $rows;
});
$check('[AD1] ★ each request with its product, its variant by its values in the order of its fields, the address, the account and the customer\'s record, its language, the newest first', $rows, [
    [$account, 'Coat', '', 'C-7', 'test+nikos@easylogic.gr', 43, 'Nikos', 0, 'Ελληνικά', null],
    [$customer, 'Boot', 'M / Red', 'B-8', 'test+eleni@easylogic.gr', 42, 'Eleni', 5, 'English', '2026-12-13 10:00'],
    [$guest, 'Coat', '', 'C-7', 'test@easylogic.gr', 0, '', 0, 'English', null],
]);
$check('[AD1] ★ filtered by product, by status, and both', $try(static fn (): array => [
    $ids($list(['item_id' => '7'])), $ids($list(['item_id' => '8'])), $ids($list(['state' => 'waiting'])), $ids($list(['state' => 'sent'])),
    $ids($list(['item_id' => '7', 'state' => 'sent'])),
]), [[$account, $guest], [$customer], [$account, $guest], [$customer], []]);
$check('[AD1] ★ searched by address, by product name, by product code', $try(static fn (): array => [
    $ids($list(['search' => 'ELENI'])), $ids($list(['search' => 'coat'])), $ids($list(['search' => 'B-8'])), $ids($list(['search' => 'nobody'])),
]), [[$customer], [$account, $guest], [$customer], []]);
$check('[AD1] ★ sorted by Joomla\'s keys: name, date, language, status (waiting first), id', $try(static fn (): array => [
    $ids($list([], ['fullordering' => 'name ASC'])), $ids($list([], ['fullordering' => 'a.created ASC'])),
    $ids($list([], ['fullordering' => 'a.language DESC'])), $ids($list([], ['fullordering' => 'a.notified ASC'])),
    $ids($list([], ['fullordering' => 'a.id ASC'])),
]), [
    [$customer, $guest, $account], [$guest, $customer, $account], [$customer, $guest, $account], [$guest, $account, $customer],
    [$guest, $customer, $account],
]);
$check('[AD1] a page of one: the newest first, three in all', $try(static function () use ($list, $ids): array {
    $model = $list([], ['limit' => '1']);

    return [$ids($model), (int) $model->getTotal()];
}), [[$account], 3]);

// ── AD2 ─────────────────────────────────────────────────────────────────────
echo "AD2 the filter form\n";
$form = $try(static function () use ($list, $docroot): array {
    $form = $list()->getFilterForm();

    if (!$form instanceof Form) {
        return ['no form'];
    }

    $optionsOf = static function (Form $form, string $name, string $group): array {
        $field = $form->getField($name, $group);
        $options = (new ReflectionMethod($field, 'getOptions'))->invoke($field);

        return array_map(static fn (object $option): array => [(string) $option->value, (string) $option->text], $options);
    };
    $joomla = parse_ini_file($docroot . '/administrator/language/en-GB/joomla.ini', false, INI_SCANNER_RAW) ?: [];
    $sorts = $form->getXml()->xpath('//fields[@name="list"]/field[@name="fullordering"]/option') ?: [];
    $sortKeys = array_values(array_filter(array_map(static fn (SimpleXMLElement $option): string => (string) $option, $sorts)));

    return [
        'fields' => array_keys($form->getGroup('filter')),
        'products' => $optionsOf($form, 'item_id', 'filter'),
        'states' => array_map(static fn (array $option): string => $option[0], $optionsOf($form, 'state', 'filter')),
        'sorts' => array_values(array_filter(array_map(static fn (SimpleXMLElement $option): string => (string) $option['value'], $sorts))),
        'joomla' => array_values(array_filter($sortKeys, static fn (string $key): bool => !isset($joomla[$key]))),
        'default' => (string) $form->getFieldAttribute('fullordering', 'default', '', 'list'),
        'limit' => [(string) $form->getFieldAttribute('limit', 'type', '', 'list'), (string) $form->getFieldAttribute('limit', 'label', '', 'list')],
    ];
});
$check('[AD2] ★ search, product (only those somebody asked about, by name) and status; Joomla\'s own sort keys, opening newest first; Joomla\'s page size', $form, [
    'fields' => ['filter_search', 'filter_item_id', 'filter_state'],
    'products' => [['', '- Product -'], ['8', 'Boot'], ['7', 'Coat']],
    'states' => ['', 'waiting', 'sent', 'not_sent'],
    'sorts' => ['a.id ASC', 'a.id DESC', 'a.created ASC', 'a.created DESC', 'name ASC', 'name DESC', 'a.language ASC', 'a.language DESC', 'a.notified ASC', 'a.notified DESC'],
    'joomla' => [],
    'default' => 'a.id DESC',
    'limit' => ['limitbox', 'JGLOBAL_LIST_LIMIT'],
]);

// ── AD3 ─────────────────────────────────────────────────────────────────────
echo "AD3 delete\n";
$delete = static function (array $chosen, User $user) use ($app, $input): array {
    $app->loadIdentity($user);
    $input->post->set('cid', $chosen);
    $input->post->set(Session::getFormToken(), '1');
    $input->set(Session::getFormToken(), '1');
    $controller = new StockalertsController([], null, $app, $input);

    try {
        $controller->delete();
    } catch (NotAllowed $e) {
        return ['refused' => $e->getCode()];
    }

    return [
        'message' => (string) (new ReflectionProperty($controller, 'message'))->getValue($controller),
        'type' => (string) (new ReflectionProperty($controller, 'messageType'))->getValue($controller),
    ];
};
$left = static fn (): array => array_map('intval', $db->setQuery('SELECT id FROM `#__alfa_stock_alerts` ORDER BY id')->loadColumn());
$viewer = $userWith(['alfa.inventorymovements.view']);
$deleter = $userWith(['alfa.inventorymovements.view', 'alfa.locations.delete']);
$check('[AD3] ★ refused to a user with the stock screens\' view and not the Stock group\'s delete: nothing goes', $try(static fn (): array => [$delete([$guest], $viewer), $left()]), [
    ['refused' => 403], [$guest, $customer, $account],
]);
$check('[AD3] ★ with it: nothing chosen, nothing goes; two chosen, both go and the third stays; the message counts them', $try(static fn (): array => [
    $delete([], $deleter), $left(), $delete([$guest, $account], $deleter), $left(),
]), [
    ['message' => Text::_('JGLOBAL_NO_ITEM_SELECTED'), 'type' => 'warning'],
    [$guest, $customer, $account],
    ['message' => '2 requests deleted.', 'type' => 'message'],
    [$customer],
]);
$check('[AD3] one chosen: one goes, said so', $try(static fn (): array => [$delete([$customer], $deleter), $left()]), [['message' => '1 request deleted.', 'type' => 'message'], []]);

// ── AD4 ─────────────────────────────────────────────────────────────────────
echo "AD4 its place\n";
$menu = simplexml_load_file($admin . '/menu.xml');
$entry = $menu !== false ? ($menu->xpath('//item[@id="stockalerts"]')[0] ?? null) : null;
$sys = parse_ini_file($languages . '/com_alfa.sys.ini', false, INI_SCANNER_RAW) ?: [];
$main = parse_ini_file($languages . '/com_alfa.ini', false, INI_SCANNER_RAW) ?: [];
$check('[AD4] ★ the menu\'s entry: in the Inventory group after Stock movements, shown with the stock screens\' view, its title in both language files, its icon', $entry === null ? null : [
    (string) $entry['section'], (string) $entry['view'], (int) $entry['ordering'] > (int) ($menu->xpath('//item[@id="inventorymovements"]')[0]['ordering'] ?? 0),
    (string) $entry['access'], $sys[(string) $entry['title']] ?? null, $main[(string) $entry['title']] ?? null,
    is_file($media . '/images/admin/menu/' . basename((string) $entry['icon'])),
], ['COM_ALFA_MENU_INVENTORY', 'stockalerts', true, 'alfa.inventorymovements.view', 'Stock Alerts', 'Stock Alerts', true]);
$check('[AD4] ★ the screen opens with the stock screens\' view and not without; its delete needs the Stock group\'s delete', [
    AlfaHelper::mayOpenScreen(view: 'stockalerts', user: $viewer), AlfaHelper::mayOpenScreen(view: 'stockalerts', user: $userWith([])),
    AlfaHelper::mayOpenScreen(view: 'stockalerts', user: $userWith(['alfa.locations.delete'])),
    AlfaHelper::taskPermission('stockalerts.delete'), StockalertsModel::mayDelete(user: $viewer), StockalertsModel::mayDelete(user: $deleter),
], [true, false, false, ['section' => 'locations', 'action' => 'delete'], false, true]);
$tour = json_decode((string) file_get_contents($admin . '/tours/stock-alerts.json'), true);
$tours = parse_ini_file($languages . '/com_alfa.tours.ini', false, INI_SCANNER_RAW) ?: [];
$words = \is_array($tour) ? array_merge([$tour['title'], $tour['description']], ...array_map(static fn (array $step): array => [$step['title'], $step['description']], $tour['steps'])) : [];
$check('[AD4] ★ the tour is the screen\'s Help: its uid, the list\'s address, every step\'s words in the tours\' language file, no dash and no ano teleia', [
    TourHelper::VIEW_TOURS['stockalerts'], $tour['uid'] ?? null, $tour['url'] ?? null,
    array_values(array_filter($words, static fn (string $key): bool => !isset($tours[$key]))),
    (bool) preg_match('/\x{2014}|\x{2013}|\x{00B7}|\x{0387}| -{2} /u', implode("\n", array_map(static fn (string $key): string => (string) ($tours[$key] ?? ''), $words))),
], ['com_alfa.stock-alerts', 'com_alfa.stock-alerts', 'administrator/index.php?option=com_alfa&view=stockalerts', [], false]);

// ── AD5 ─────────────────────────────────────────────────────────────────────
echo "AD5 the product's Stock tab\n";
$alert(7, 0, 'test+one@easylogic.gr', 0, 'en-GB', '2026-12-14 09:00:00');
$alert(8, 81, 'test+two@easylogic.gr', 0, 'en-GB', '2026-12-14 09:00:00');
$alerts->markSent(id: $alert(8, 0, 'test+three@easylogic.gr', 0, 'en-GB', '2026-12-14 09:00:00'), now: '2026-12-14 10:00:00');
$alert(8, 0, 'test+four@easylogic.gr', 0, 'en-GB', '2026-12-14 09:00:00');
$panel = static function (int $itemId) use ($alerts): array {
    $panels = ItemView::logisticsPanels(itemId: $itemId, waiting: $alerts->waitingForProduct(itemId: $itemId));
    $last = end($panels);

    return [\count($panels), $last['id'] === 'alfaItemStockAlertsModal' ? [$last['text'], $last['url'], $last['icon']] : null];
};
$check('[AD5] ★ the count of the requests waiting for the product, any variant, not those sent; linked to the list of the product\'s waiting requests; no button when nobody waits', $try(static fn (): array => [
    $panel(8), $panel(7), $panel(9),
]), [
    [3, ['Waiting: 2 requests', 'index.php?option=com_alfa&view=stockalerts&tmpl=component&modal=1&filter[item_id]=8&filter[state]=waiting', 'stockalerts.svg']],
    [3, ['Waiting: 1 request', 'index.php?option=com_alfa&view=stockalerts&tmpl=component&modal=1&filter[item_id]=7&filter[state]=waiting', 'stockalerts.svg']],
    [2, null],
]);

// ── AD6 ─────────────────────────────────────────────────────────────────────
echo "AD6 the list as drawn\n";
// The layout drawn for a view of the suite's own: the rows as the model gives them, the screen's state and form, the
// document's assets and the plugins' slots answered with nothing.
$drawn = static function (bool $canDelete, bool $canEditCustomers, bool $isModal) use ($list, $admin): array {
    $model = $list();
    $view = new class () {
        public array $items = [];

        public object $state;

        public object $pagination;

        public ?Form $filterForm = null;

        public array $activeFilters = [];

        public bool $canDelete = false;

        public bool $canEditCustomers = false;

        public bool $isModal = false;

        public function getDocument(): object
        {
            return new class () {
                public function getWebAssetManager(): object
                {
                    return new class () {
                        public function __call(string $name, array $arguments): object
                        {
                            return $this;
                        }
                    };
                }
            };
        }

        public function renderSlot(string $slot): string
        {
            return '';
        }

        public function escape(mixed $value): string
        {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        }

        public function draw(string $file): string
        {
            ob_start();

            try {
                include $file;
            } finally {
                $html = (string) ob_get_clean();
            }

            return $html;
        }
    };
    $view->items = $model->getItems() ?: [];
    $view->state = $model->getState();
    $view->pagination = new class () {
        public function getListFooter(): string
        {
            return '';
        }
    };
    $view->filterForm = $model->getFilterForm();
    $view->canDelete = $canDelete;
    $view->canEditCustomers = $canEditCustomers;
    $view->isModal = $isModal;
    $html = $view->draw($admin . '/tmpl/stockalerts/default.php');
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    $xpath = new DOMXPath($dom);
    // What a screen reader alone is told (a sort link's, a box's) stays out of the words read here.
    foreach (iterator_to_array($xpath->query('//*[contains(concat(" ", @class, " "), " visually-hidden ")][not(self::caption)]')) as $hidden) {
        $hidden->parentNode->removeChild($hidden);
    }

    $text = static fn (DOMNode $node): string => trim((string) preg_replace('/\s+/u', ' ', $node->textContent));

    return [
        'action' => (string) $xpath->evaluate('string(//form[@id="adminForm"]/@action)'),
        'heads' => array_map($text, iterator_to_array($xpath->query('//table[@id="stockalertsList"]/thead/tr/*[self::th or self::td]'))),
        'rows' => array_map(static fn (DOMElement $row): array => array_map($text, iterator_to_array($xpath->query('./*', $row))), iterator_to_array($xpath->query('//table[@id="stockalertsList"]/tbody/tr'))),
        'links' => array_map(static fn (DOMElement $a): array => [$text($a), $a->getAttribute('href')], iterator_to_array($xpath->query('//table[@id="stockalertsList"]/tbody//a'))),
        'boxes' => $xpath->query('//table[@id="stockalertsList"]//input[@type="checkbox"]')->length,
    ];
};
// Two requests: one waiting from a guest, one sent to the customer, for the boot's variant.
$db->setQuery('DELETE FROM `#__alfa_stock_alerts`')->execute();
$waitingGuest = $alert(7, 0, 'test@easylogic.gr', 0, 'el-GR', '2026-12-10 09:00:00');
$sentCustomer = $alert(8, 81, 'test+eleni@easylogic.gr', 42, 'en-GB', '2026-12-11 09:00:00');
$alerts->markSent(id: $sentCustomer, now: '2026-12-13 10:00:00');
$full = $try(static fn (): array => $drawn(true, true, false));
$check('[AD6] ★ the columns in order: choose, product, e-mail, customer, language, asked on, status, sent on, id', $full['heads'] ?? $full, [
    '', 'Product', 'E-mail', 'Customer', 'Language', 'Asked on', 'Status', 'Sent on', 'ID',
]);
$check('[AD6] ★ a sent request of a customer for a variant, and a guest\'s waiting one: names, words, dates', $full['rows'] ?? $full, [
    ['', 'Boot M / Red B-8', 'test+eleni@easylogic.gr', 'Eleni', 'English', '2026-12-11 09:00', 'Sent', '2026-12-13 10:00', (string) $sentCustomer],
    ['', 'Coat C-7', 'test@easylogic.gr', 'Guest', 'Ελληνικά', '2026-12-10 09:00', 'Waiting', '', (string) $waitingGuest],
]);
$alerts->written(ids: [$waitingGuest]);
$stuck = $try(static fn (): array => $drawn(true, true, false));
$check('[AD6] ★ a request whose e-mail was written and has not gone: Not sent, no date, found by its status, not among the waiting nor the sent', [
    $stuck['rows'][1] ?? $stuck, $ids($list(['state' => 'not_sent'])), $ids($list(['state' => 'waiting'])), $ids($list(['state' => 'sent'])),
], [['', 'Coat C-7', 'test@easylogic.gr', 'Guest', 'Ελληνικά', '2026-12-10 09:00', 'Not sent', '', (string) $waitingGuest], [$waitingGuest], [], [$sentCustomer]]);
$check('[AD6] ★ the customer\'s name a link to the customer\'s record, for a user who may edit customers; two boxes and the one that chooses all', [
    $full['links'] ?? $full, $full['boxes'] ?? null, $full['action'] ?? null,
], [[['Eleni', '/administrator/index.php?option=com_alfa&task=user.edit&id=5']], 3, '/administrator/index.php?option=com_alfa&view=stockalerts']);
$plain = $try(static fn (): array => $drawn(false, false, false));
$window = $try(static fn (): array => $drawn(true, true, true));
$check('[AD6] ★ no link for a user who may not edit customers, no boxes for one who may not delete, none in the product\'s window, whose form keeps to the window', [
    $plain['links'] ?? $plain, $plain['boxes'] ?? null, $plain['heads'][0] ?? null, $window['boxes'] ?? $window, $window['action'] ?? null,
], [[], 0, 'Product', 0, '/administrator/index.php?option=com_alfa&view=stockalerts&tmpl=component&modal=1']);

echo str_repeat('-', 70) . "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
