<?php

/**
 * WHO OF THE STAFF DID WHAT IN THE SHOP, IN JOOMLA'S USER ACTIONS LOG: ONE ENTRY FOR AN ACT, NAMING THE RECORD AND
 * NEVER A CUSTOMER, AND NONE FOR WHAT NO MEMBER OF THE STAFF DID.
 *
 *   [AL1] ★ the records' own models: a currency added, saved, unpublished, published and deleted, a tax unpublished
 *         and deleted, each leaves its entry, in order, with the record's name, read before a delete takes it.
 *   [AL2] ★ every kind of record followed: saved, published, unpublished, trashed and archived, each named in the
 *         site's default language and linked to its form, its kind and the act in words.
 *   [AL3] ★ a product: a save that changed a price row of its own or of a variant says so, one that did not does not;
 *         a variant saved on its own is the product saved; one entry a request however many writes; the quick edit, the
 *         batch, the star and the units batch tell it, after the commit, and nothing of a write rolled back.
 *   [AL4] ★ an order, from its timeline: created, edited once a request, moved from one status to another, named by its
 *         number alone; not an order placed from a cart taken over, whose entry the takeover writes, not a refund or a
 *         payment, not a move a payment plugin made.
 *   [AL5] ★ nothing by a shopper on the storefront, nobody (the background work), the console, the installer, or an act
 *         on the timeline by another than the one signed in.
 *   [AL6] ★ no customer's name, address or e-mail in an entry: an order's facts are its number, the link and the
 *         statuses.
 *   [AL7] ★ the one place: every model followed saves, deletes and changes state through the base model, whose batch
 *         and star tell the change; every quick edit answers through the trait that tells it.
 *   [AL8] Joomla records the saving of the Options itself; the package ships the plugin; its words hold no dash and no
 *         ano teleia.
 *
 * The run is on tables of its own (harness IsolatedRun): SQLite in memory in the repository, the site's MySQL under a
 * prefix of its own on an installed copy; the component's tables from its install SQL, dropped at its end.
 *
 *   php tests/plugins/action-log-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/plugins/action-log-suite.php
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
$siteSrc = $installed ? $docroot . '/components/com_alfa/src' : $component . '/site/src';
$plugin = $installed ? $docroot . '/plugins/actionlog/alfa' : $component . '/plugins/actionlog/alfa';
$pluginLanguage = $installed ? $docroot . '/administrator/language/en-GB' : $plugin . '/language/en-GB';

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

echo "The staff's acts in Joomla's User Actions Log\n" . str_repeat('=', 70) . "\n";

$settings = ['secret' => 'action-log-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none', 'lifetime' => 15,
    'offset' => 'UTC', 'caching' => 0, 'cache_handler' => 'file', 'error_reporting' => 'default', 'sitename' => 'Shop', 'access' => 1,
    'session_metadata' => false];

$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

define('_JEXEC', 1);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $admin . '/src');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);
\JLoader::registerNamespace('Alfa\\Plugin\\Actionlog\\Alfa', $plugin . '/src');
\JLoader::registerNamespace('Joomla\\Component\\Actionlogs\\Administrator', JPATH_ADMINISTRATOR . '/components/com_actionlogs/src');
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';
require_once \dirname(__DIR__) . '/harness/SiteTemplate.php';

use Alfa\Component\Alfa\Administrator\Event\Catalog\CombinationsChangedEvent;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Model\AlfaAdminModel;
use Alfa\Component\Alfa\Administrator\Model\CurrencyModel;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Model\TaxModel;
use Alfa\Component\Alfa\Administrator\Service\RecordChange;
use Alfa\Plugin\Actionlog\Alfa\Extension\Alfa;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Event\Model\AfterChangeStateEvent;
use Joomla\CMS\Event\Model\AfterSaveEvent;
use Joomla\CMS\Event\Model\BeforeSaveEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\Language\Language;
use Joomla\CMS\MVC\Factory\MVCFactory;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Component\Actionlogs\Administrator\Helper\ActionlogsHelper;

$run = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zactionlog', settings: $settings);
$db = $run->db;

if (!$db instanceof \Joomla\Database\DatabaseDriver) {
    fwrite(STDERR, "The run's database is not one of Joomla's drivers.\n");
    exit(2);
}

$container = Factory::getContainer();
$run->componentTables(installSql: $admin . '/sql/install.mysql.utf8.sql');
$own = $run->options;

foreach ([
    'CREATE TABLE `#__languages` (`lang_id` INTEGER PRIMARY KEY, `asset_id` INTEGER, `lang_code` VARCHAR(7), `title` VARCHAR(50), `title_native` VARCHAR(50), `sef` VARCHAR(50), `image` VARCHAR(50), `description` VARCHAR(512), `metakey` TEXT, `metadesc` TEXT, `sitename` VARCHAR(1024), `published` INTEGER, `access` INTEGER, `ordering` INTEGER)' . $own,
    'CREATE TABLE `#__extensions` (`extension_id` INTEGER PRIMARY KEY, `package_id` INTEGER, `name` VARCHAR(100), `type` VARCHAR(20), `element` VARCHAR(100), `changelogurl` TEXT, `folder` VARCHAR(100), `client_id` INTEGER, `enabled` INTEGER, `access` INTEGER, `protected` INTEGER, `locked` INTEGER, `manifest_cache` TEXT, `params` TEXT, `custom_data` TEXT, `checked_out` INTEGER, `checked_out_time` DATETIME, `ordering` INTEGER, `state` INTEGER, `note` VARCHAR(255))' . $own,
    'CREATE TABLE `#__usergroups` (`id` INTEGER PRIMARY KEY, `parent_id` INTEGER, `lft` INTEGER, `rgt` INTEGER, `title` VARCHAR(100))' . $own,
    'CREATE TABLE `#__viewlevels` (`id` INTEGER PRIMARY KEY, `title` VARCHAR(100), `ordering` INTEGER, `rules` VARCHAR(5120))' . $own,
    'CREATE TABLE `#__user_usergroup_map` (`user_id` INTEGER, `group_id` INTEGER)' . $own,
    'CREATE TABLE `#__users` (`id` INTEGER PRIMARY KEY, `name` VARCHAR(400), `username` VARCHAR(150), `email` VARCHAR(100), `block` INTEGER, `params` TEXT)' . $own,
    'CREATE TABLE `#__assets` (`id` INTEGER PRIMARY KEY, `parent_id` INTEGER, `lft` INTEGER, `rgt` INTEGER, `level` INTEGER, `name` VARCHAR(50), `title` VARCHAR(100), `rules` VARCHAR(5120))' . $own,
    'CREATE TABLE `#__action_logs` (`id` INTEGER PRIMARY KEY ' . ($run->onSite ? 'AUTO_INCREMENT' : 'AUTOINCREMENT') . ', `message_language_key` VARCHAR(255), `message` TEXT, `log_date` DATETIME, `extension` VARCHAR(50), `user_id` INTEGER, `item_id` INTEGER, `ip_address` VARCHAR(40))' . $own,
    'INSERT INTO `#__assets` VALUES (1, 0, 0, 3, 0, \'root.1\', \'Root Asset\', \'{"core.admin":{"8":1}}\'), (2, 1, 1, 2, 1, \'com_alfa\', \'com_alfa\', \'{}\')',
    "INSERT INTO `#__languages` VALUES (1, 0, 'en-GB', 'English', 'English', 'en', 'en_gb', '', '', '', '', 1, 1, 1), (2, 0, 'el-GR', 'Greek', 'Ελληνικά', 'el', 'el_gr', '', '', '', '', 1, 1, 2)",
    "INSERT INTO `#__usergroups` VALUES (1, 0, 1, 8, 'Public'), (9, 1, 2, 3, 'Guest'), (2, 1, 4, 5, 'Wholesale'), (8, 1, 6, 7, 'Super Users')",
    "INSERT INTO `#__users` VALUES (42, 'Staff', 'staff', 'staff@shop.example', 0, '{}'), (43, 'Other', 'other', 'other@shop.example', 0, '{}')",
    'INSERT INTO `#__user_usergroup_map` VALUES (42, 8)',
    "INSERT INTO `#__viewlevels` VALUES (1, 'Public', 0, '[1]'), (2, 'Registered', 2, '[2]'), (5, 'Guest', 1, '[9]')",
] as $statement) {
    $db->setQuery($statement)->execute();
}

$run->siteTables();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$staff = new User(42);
$app->loadIdentity($staff);
$app->loadLanguage();
// A docroot of Joomla's sources alone may hold no metadata of its language: English, as the run's one language is.
$metadata = new ReflectionProperty(\Joomla\Language\Language::class, 'metadata');

if ($metadata->getValue($app->getLanguage()) === null) {
    $metadata->setValue($app->getLanguage(), ['name' => 'English', 'nativeName' => 'English', 'tag' => 'en-GB', 'rtl' => 0, 'locale' => 'en_GB', 'firstDay' => 0, 'weekEnd' => '0,6']);
}

$words = array_map(static fn (string $text): string => str_replace('\\"', '"', $text), parse_ini_file($pluginLanguage . '/plg_actionlog_alfa.ini', false, INI_SCANNER_RAW) ?: []);
$strings = new ReflectionProperty(Language::class, 'strings');
$strings->setValue($app->getLanguage(), $words + $strings->getValue($app->getLanguage()));
$app->loadDocument();
SiteTemplate::pin($app);
IsolatedRun::components([
    'com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}']),
    'com_languages' => new ComponentRecord(['id' => 3, 'option' => 'com_languages', 'enabled' => 1, 'params' => json_encode(['site' => 'en-GB', 'administrator' => 'en-GB'])]),
    'com_actionlogs' => new ComponentRecord(['id' => 4, 'option' => 'com_actionlogs', 'enabled' => 1, 'params' => '{}']),
]);

// The records' names in both languages: English is the site's default, and each record is named in it.
$records = (new ReflectionClassConstant(Alfa::class, 'RECORDS'))->getValue();
$insert = static function (string $table, array $row) use ($db): void {
    $db->setQuery(
        'INSERT INTO ' . $db->quoteName($table) . ' (' . implode(', ', array_map([$db, 'quoteName'], array_keys($row))) . ') VALUES ('
        . implode(', ', array_map(static fn (mixed $value): string => \is_int($value) ? (string) $value : $db->quote((string) $value), $row)) . ')',
    )->execute();
};

foreach ($records as $entity => [$table, $key, $column]) {
    if ($key === '') {
        continue;
    }

    foreach (['en_gb' => ucfirst($entity), 'el_gr' => 'ελληνικά ' . $entity] as $tag => $name) {
        $db->setQuery('CREATE TABLE ' . $db->quoteName($table . '_' . $tag) . " (`{$key}` INTEGER PRIMARY KEY, `{$column}` VARCHAR(255), `desc` TEXT, `alias` VARCHAR(255))" . $own)->execute();
        $insert($table . '_' . $tag, [$key => 7, $column => $name]);
    }
}

$insert('#__alfa_currencies', ['id' => 7, 'name' => 'Currency', 'code' => 'EUR', 'number' => 978, 'decimal_separator' => ',', 'thousand_separator' => '.', 'state' => 1]);
$insert('#__alfa_inventory_locations', ['id' => 7, 'title' => 'Location', 'state' => 1]);
$insert('#__alfa_usergroups', ['id' => 7, 'usergroup_id' => 2, 'prices_display' => '{}']);
// The install SQL makes the statuses' English names table itself.
$db->setQuery('DELETE FROM `#__alfa_orders_statuses_en_gb`')->execute();
$db->setQuery("INSERT INTO `#__alfa_orders_statuses_en_gb` (`id_orderstatus`, `name`) VALUES (1, 'Pending'), (2, 'Shipped')")->execute();

$dispatcher = $app->getDispatcher();
// The component's own models on any docroot, whatever copy of the component it holds or none.
$models = new MVCFactory('Alfa\\Component\\Alfa');
$models->setDatabase($db);
$models->setDispatcher($dispatcher);
$models->setFormFactory($container->get(FormFactoryInterface::class));
$models->setUserFactory($container->get(UserFactoryInterface::class));
$models->setCacheControllerFactory($container->get(CacheControllerFactoryInterface::class));
$heard = null;
// Each arm is a request of its own: a new plugin, hearing what the shop says from here on, and the log emptied.
$request = static function () use ($app, $db, $dispatcher, $staff, &$heard): void {
    if ($heard !== null) {
        $dispatcher->removeSubscriber($heard);
    }

    $heard = new Alfa(['name' => 'alfa', 'type' => 'actionlog', 'params' => '{}']);
    $heard->setApplication($app);
    $heard->setDatabase($db);
    $dispatcher->addSubscriber($heard);
    $app->loadIdentity($staff);
    $app->getInput()->set('option', 'com_alfa');
    $db->setQuery('DELETE FROM `#__action_logs`')->execute();
};
// The entries as Joomla's screen says them, without the links, oldest first.
$said = static fn (): array => array_map(
    static fn (object $row): string => ActionlogsHelper::getHumanReadableLogMessage($row, false),
    $db->setQuery('SELECT * FROM `#__action_logs` ORDER BY `id`')->loadObjectList() ?: [],
);
$facts = static fn (): array => array_map(
    static fn (object $row): array => (array) json_decode((string) $row->message, true) + ['extension' => $row->extension, 'item' => (int) $row->item_id, 'by' => (int) $row->user_id],
    $db->setQuery('SELECT * FROM `#__action_logs` ORDER BY `id`')->loadObjectList() ?: [],
);
$stopped = static function (string $arm, Throwable $e) use (&$fail): void {
    $fail++;
    echo "  FAIL  [{$arm}] stopped: " . $e::class . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
};

// ── AL1 ─────────────────────────────────────────────────────────────────────
echo "AL1 the records' own models\n";

try {
    $request();
    $currency = static fn () => Models::create(CurrencyModel::class, ['ignore_request' => true], $models);
    $yen = ['id' => 0, 'name' => 'Yen', 'code' => 'JPY', 'number' => 392, 'symbol' => 'Y', 'decimal_place' => 0, 'decimal_separator' => ',', 'thousand_separator' => '.', 'format_pattern' => '{number}{symbol}', 'state' => 1];
    $model = $currency();
    $saved = [$model->save($yen)];
    $yenId = (int) $model->getState($model->getName() . '.id');
    $saidNew = $said();
    $request();
    $saved[] = $currency()->save(['id' => $yenId, 'name' => 'Japanese yen'] + $yen);
    $pks = [$yenId];
    $saved[] = $currency()->publish($pks, 0);
    $saved[] = $currency()->publish($pks, 1);
    $saved[] = $currency()->delete($pks);
    $check('[AL1] ★ a currency added, then in another request saved, unpublished, published and deleted', [$saved, $saidNew, $said()], [
        [true, true, true, true, true],
        ['User staff added the currency Yen'],
        ['User staff saved the currency Japanese yen', 'User staff unpublished the currency Japanese yen', 'User staff published the currency Japanese yen', 'User staff deleted the currency Japanese yen'],
    ]);
    $request();
    $insert('#__alfa_taxes', ['id' => 8, 'value' => '24.000', 'behavior' => 0, 'state' => 1, 'modified' => '2026-12-14 10:00:00']);
    $insert('#__alfa_taxes_en_gb', ['id_tax' => 8, 'name' => 'VAT 24%']);
    $insert('#__alfa_taxes_el_gr', ['id_tax' => 8, 'name' => 'ΦΠΑ 24%']);
    $tax = static fn () => Models::create(TaxModel::class, ['ignore_request' => true], $models);
    $pks = [8];
    $done = [$tax()->publish($pks, 0), $tax()->delete($pks)];
    $check('[AL1] ★ a tax unpublished, then deleted: its name as it was before the delete took it', [$done, $said()], [
        [true, true], ['User staff unpublished the tax VAT 24%', 'User staff deleted the tax VAT 24%'],
    ]);
} catch (Throwable $e) {
    $stopped('AL1', $e);
}

// ── AL2 ─────────────────────────────────────────────────────────────────────
echo "AL2 every kind of record\n";
// The events as Joomla's models raise them.
$save = static function (string $entity, int $id, bool $isNew = false, array $data = []) use ($dispatcher): void {
    $record = (object) ['id' => $id];
    $dispatcher->dispatch('onContentBeforeSave', new BeforeSaveEvent('onContentBeforeSave', ['context' => 'com_alfa.' . $entity, 'subject' => $record, 'isNew' => $isNew, 'data' => $data]));
    $dispatcher->dispatch('onContentAfterSave', new AfterSaveEvent('onContentAfterSave', ['context' => 'com_alfa.' . $entity, 'subject' => $record, 'isNew' => $isNew, 'data' => $data]));
};
$state = static function (string $entity, array $ids, int $value) use ($dispatcher): void {
    $dispatcher->dispatch('onContentChangeState', new AfterChangeStateEvent('onContentChangeState', ['context' => 'com_alfa.' . $entity, 'subject' => $ids, 'value' => $value]));
};
$kinds = ['item' => 'product', 'category' => 'category', 'manufacturer' => 'manufacturer', 'label' => 'label', 'pagesection' => 'section', 'itemfield' => 'product field',
    'discount' => 'discount', 'cartrule' => 'cart rule', 'tax' => 'tax', 'payment' => 'payment method', 'shipment' => 'shipping method', 'usergroup' => 'customer group',
    'place' => 'place', 'currency' => 'currency', 'location' => 'stock location'];
$check('[AL2] ★ the kinds followed are the fifteen asked for', array_keys($records), array_keys($kinds));
$request();

foreach (array_keys($kinds) as $entity) {
    $save($entity, 7);
}

$check('[AL2] ★ each saved: its kind, its name in the site\'s default language, and the link to its form', [$said(), array_map(static fn (array $fact): array => [$fact['itemlink'], $fact['extension'], $fact['item'], $fact['by']], $facts())], [
    array_map(static fn (string $entity, string $kind): string => 'User staff saved the ' . $kind . ' ' . ($entity === 'usergroup' ? 'Wholesale' : ucfirst($entity)), array_keys($kinds), $kinds),
    array_map(static fn (string $entity): array => ['index.php?option=com_alfa&task=' . $entity . '.edit&id=7', 'com_alfa.' . $entity, 7, 42], array_keys($kinds)),
]);
$request();

foreach ([1, 0, 2, -2] as $value) {
    $state('label', [7], $value);
}

$state('category', [7, 99], 0);
$save('webhook', 7);
$check('[AL2] ★ published, unpublished, archived, trashed, one entry a record, one with no name by its number; a record not followed leaves none', $said(), [
    'User staff published the label Label', 'User staff unpublished the label Label', 'User staff archived the label Label', 'User staff moved the label Label to the trash',
    'User staff unpublished the category Category', 'User staff unpublished the category #99',
]);
$request();
$save('item', 7, data: ['name_en_gb' => 'A new name', 'name_el_gr' => 'Νέο όνομα']);
$check('[AL2] a save that renames the record: by the name it was saved with', $said(), ['User staff saved the product A new name']);

// ── AL3 ─────────────────────────────────────────────────────────────────────
echo "AL3 a product\n";
$insert('#__alfa_item_combinations', ['id' => 71, 'item_id' => 7, 'signature' => '1', 'state' => 1]);
$insert('#__alfa_items_prices', ['id' => 1, 'item_id' => 7, 'value' => '10']);
$db->setQuery("INSERT INTO `#__alfa_items_prices` (`id`, `item_id`, `combination_id`, `value`) VALUES (2, 7, 71, '12')")->execute();
$saveWith = static function (?int $priceRow) use ($dispatcher, $db): void {
    $record = (object) ['id' => 7];
    $dispatcher->dispatch('onContentBeforeSave', new BeforeSaveEvent('onContentBeforeSave', ['context' => 'com_alfa.item', 'subject' => $record, 'isNew' => false, 'data' => []]));

    if ($priceRow !== null) {
        $db->setQuery('UPDATE `#__alfa_items_prices` SET `value` = `value` + 1 WHERE `id` = ' . $priceRow)->execute();
    }

    $dispatcher->dispatch('onContentAfterSave', new AfterSaveEvent('onContentAfterSave', ['context' => 'com_alfa.item', 'subject' => $record, 'isNew' => false, 'data' => []]));
};
$each = [];

foreach ([null, 1, 2] as $priceRow) {
    $request();
    $saveWith($priceRow);
    $each[] = $said();
}

$check('[AL3] ★ a save with the prices as they were, one that changed its own, one that changed a variant\'s', $each, [
    ['User staff saved the product Item'], ['User staff saved the product Item and changed its prices'], ['User staff saved the product Item and changed its prices'],
]);
$variant = static fn (bool $prices): mixed => $dispatcher->dispatch(CombinationsChangedEvent::NAME, new CombinationsChangedEvent(CombinationsChangedEvent::NAME, ['itemId' => 7, 'created' => [], 'changed' => [71], 'archived' => [], 'removed' => [], 'origin' => 'admin', 'prices' => $prices]));
$request();
$save('item', 7);
$variant(false);
RecordChange::tell(entity: 'item', ids: [7]);
$once = $said();
$variant(true);
$again = $said();
$request();
$variant(true);
$variant(true);
$check('[AL3] ★ a save with its variants\' is one entry, a later write of the request that changed the prices one more; a variant saved on its own is the product saved', [$once, $again, $said()], [
    ['User staff saved the product Item'], ['User staff saved the product Item', 'User staff saved the product Item and changed its prices'], ['User staff saved the product Item and changed its prices'],
]);
$driver = TransactionState::driver(db: $db);
$request();
$driver->transactionStart(true);
RecordChange::tell(entity: 'manufacturer', ids: [7, '7', 0]);
$state('label', [7], 0);
$open = $said();
TransactionState::commitLevel(db: $driver);
$committed = $said();
$request();
$driver->transactionStart(true);
RecordChange::tell(entity: 'item', ids: [7], prices: true);
$state('label', [7], 1);
TransactionState::rollBackLevel(db: $driver);
$check('[AL3] ★ told once the write commits, once a record; nothing of a write rolled back', [$open, $committed, $said()], [
    [], ['User staff saved the manufacturer Manufacturer', 'User staff unpublished the label Label'], [],
]);

// ── AL4 ─────────────────────────────────────────────────────────────────────
echo "AL4 an order\n";
$insert('#__alfa_orders', ['id' => 900, 'id_currency' => 7, 'id_order_status' => 1, 'customer_name' => 'Eleni Customer', 'customer_email' => 'eleni@shop.example', 'created' => '2026-12-14 10:00:00', 'modified' => '2026-12-14 10:00:00']);
$act = static function (string $event, array $context = [], ?int $actor = null): void {
    OrderModel::logOrderActivityStrict(orderId: 900, event: $event, summary: 'Eleni Customer, Home street 1', context: $context, actorId: $actor);
};
$request();
$act('order.created', ['source' => 'admin', 'initial_status' => 1, 'actor_name' => 'Eleni Customer', 'taken_over' => false]);
$act('shipment.added', ['address' => 'Home street 1']);
$created = $said();
$request();
$act('order.edited', ['customer_note' => ['old' => '', 'new' => 'Ring twice']]);
$act('item.added', ['name' => 'Coat']);
$act('order.customer_changed', ['email' => ['old' => 'a@shop.example', 'new' => 'eleni@shop.example']]);
$act('order.status_changed', ['old_status' => 1, 'new_status' => 2, 'actor' => 'user:42', 'note' => 'Eleni Customer called']);
$act('order.status_changed', ['old_status' => 2, 'new_status' => 3, 'actor' => 'user:42', 'note' => '']);
$edited = $said();
$orderFacts = $facts();
$check('[AL4] ★ created by staff, with what was written with it; then in another request edited, once, and each move from one status to another, a status gone by its number', [$created, $edited], [
    ['User staff added the order #900'],
    ['User staff saved the order #900', 'User staff changed the status of the order #900 from Pending to Shipped', 'User staff changed the status of the order #900 from Shipped to #3'],
]);
$request();
$act('order.created', ['source' => 'admin', 'taken_over' => true]);
$act('payment.added', ['amount' => 5]);
$act('payment.refunded', ['amount' => 5]);
$act('order.email_sent', ['to' => 'eleni@shop.example']);
$act('order.status_changed', ['old_status' => 1, 'new_status' => 2, 'actor' => 'plugin:standard']);
$save('order', 900);
$state('order', [900], -2);
$state('order', [900], 1);
$check('[AL4] ★ none for an order of a cart taken over, a payment, a refund, an e-mail, a plugin\'s move; the trash and back', $said(), [
    'User staff moved the order #900 to the trash', 'User staff took the order #900 out of the trash',
]);

// ── AL5 ─────────────────────────────────────────────────────────────────────
echo "AL5 who writes nothing\n";
$everything = static function () use ($save, $state, $variant, $act): void {
    $save('item', 7);
    $save('item', 7, isNew: true);
    $state('tax', [7], 0);
    $variant(true);
    RecordChange::tell(entity: 'category', ids: [7]);
    $act('order.edited');
};
$client = new ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'name');
$quiet = [];

foreach (['site', 'cli'] as $name) {
    $request();
    $client->setValue($app, $name);
    $everything();
    $client->setValue($app, 'administrator');
    $quiet[$name] = $said();
}

$request();
$app->loadIdentity(new User());
$everything();
$quiet['nobody'] = $said();
$request();
$app->getInput()->set('option', 'com_installer');
$everything();
$quiet['installer'] = $said();
$request();
$act('order.edited', [], 43);
$quiet['another'] = $said();
$check('[AL5] ★ a shopper, the console, the background work, the installer, and an act on the timeline by another', $quiet, ['site' => [], 'cli' => [], 'nobody' => [], 'installer' => [], 'another' => []]);
$request();
$client->setValue($app, 'api');
$everything();
$client->setValue($app, 'administrator');
$check('[AL5] ★ the REST API writes what the screens write', \count($said()) > 0, true);

// ── AL6 ─────────────────────────────────────────────────────────────────────
echo "AL6 no customer\n";
$check('[AL6] ★ an order\'s facts: who acted, the order\'s number and link, the statuses; nothing of its customer', [
    array_values(array_unique(array_merge(...array_map('array_keys', $orderFacts)))),
    preg_match('/Eleni|eleni|Home street|shop\.example|Ring/', (string) json_encode($orderFacts)),
], [['action', 'type', 'id', 'title', 'itemlink', 'userid', 'username', 'accountlink', 'extension', 'item', 'by', 'from', 'to'], 0]);

// ── AL7 ─────────────────────────────────────────────────────────────────────
echo "AL7 the one place\n";
$aside = [];

foreach ([...array_keys($records), 'order'] as $entity) {
    $class = 'Alfa\\Component\\Alfa\\Administrator\\Model\\' . ucfirst($entity) . 'Model';

    if (!is_subclass_of($class, AlfaAdminModel::class) || (new ReflectionProperty($class, 'alfaEntity'))->getDefaultValue() !== $entity) {
        $aside[] = $entity . ' is not of the base model';
    }

    foreach (['save', 'delete', 'publish'] as $verb) {
        // A method of its own that never reaches the base's would save where nothing hears it.
        $method = new ReflectionMethod($class, $verb);

        if ($method->getDeclaringClass()->getName() === $class && !str_contains((string) file_get_contents((string) $method->getFileName()), 'parent::' . $verb . '(')) {
            $aside[] = $entity . ' ' . $verb;
        }
    }
}

$inline = [];

foreach (glob($admin . '/src/Controller/*.php') ?: [] as $file) {
    if (preg_match('/sendInlineJson\(\s*true,\s*Text::_\(\'COM_ALFA_INLINE_SAVED\'/', (string) file_get_contents($file)) === 1) {
        $inline[] = basename($file);
    }
}

$holds = static fn (string $file, string $needle): bool => str_contains((string) file_get_contents($admin . '/src/' . $file), $needle);
$check('[AL7] ★ every model followed saves, deletes and changes state through the base; no quick edit answers without telling; the batch, the star, the units batch, a product\'s options and a field\'s values tell', [
    $aside, $inline, $holds('Controller/Traits/HasInlineEditTrait.php', 'RecordChange::tell('), $holds('Model/AlfaAdminModel.php', 'RecordChange::tell(entity: $this->alfaEntity, ids: $records'),
    $holds('Model/Traits/HasFeaturedTrait.php', 'RecordChange::tell(entity: $this->alfaEntity, ids: $changing'), $holds('Service/Catalog/UnitBatch.php', 'RecordChange::tell('),
    $holds('Service/Catalog/ItemOptionService.php', "RecordChange::tell(entity: 'item'"), $holds('Service/Catalog/ItemFieldValueService.php', "RecordChange::tell(entity: 'itemfield'"),
], [[], [], true, true, true, true, true, true]);

// ── AL8 ─────────────────────────────────────────────────────────────────────
echo "AL8 the Options, the package, the words\n";
$options = (string) file_get_contents($docroot . '/administrator/components/com_config/src/Model/ComponentModel.php');
$joomla = (string) file_get_contents($docroot . '/plugins/actionlog/joomla/src/Extension/Joomla.php');
$check('[AL8] Joomla tells and hears the saving of an extension\'s Options', [str_contains($options, "'onExtensionAfterSave'"), str_contains($joomla, 'function onExtensionAfterSave')], [true, true]);
$package = simplexml_load_file($component . '/alfa.xml');
$manifest = simplexml_load_file($plugin . '/alfa.xml');
$sys = parse_ini_file($pluginLanguage . '/plg_actionlog_alfa.sys.ini', false, INI_SCANNER_RAW) ?: [];
$check('[AL8] the package ships it; its group and namespace; every act and kind has its words, with no dash and no ano teleia', [
    \count($package->xpath('//plugins/plugin[@group="actionlog"][@plugin="alfa"]') ?: []), (string) $manifest['group'], (string) $manifest->namespace,
    array_values(array_filter([...array_keys($records), 'order'], static fn (string $entity): bool => !isset($words['PLG_ACTIONLOG_ALFA_TYPE_' . strtoupper($entity)]))),
    preg_match('/\x{2014}|\x{2013}|\x{00B7}|\x{0387}| -{2} /u', implode("\n", [...$words, ...$sys])),
], [1, 'actionlog', 'Alfa\\Plugin\\Actionlog\\Alfa', [], 0]);

echo str_repeat('-', 70) . "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
