<?php

/**
 * JOOMLA'S PRIVACY REQUESTS AND THE SHOP: A CUSTOMER IS GIVEN WHAT THE SHOP KEEPS ABOUT THEM, NOTHING OF ANOTHER
 * PERSON'S AND NOTHING THAT IS NOT THEIRS TO HAVE, AND A REMOVAL TAKES THE PATH OF A DELETED ACCOUNT.
 *
 *   [PV1] ★ an export gives the customer's record and store credit, saved addresses, orders with their details and
 *         total, lines with the choices made, payments, shipments, documents and downloads, the payment credentials
 *         stored by their name and dates, carts with their lines, and back-in-stock requests with the place their page
 *         was priced for: those of the account, and what was made with the same address without an account.
 *         A line's choices are read as the customer's own order page reads them: a field of an extension by its name
 *         and what its price parts are for; the text typed in it is in the extension's keeping, and the page shows
 *         none of it either. A cart left at a guest's checkout is given by the address typed in it: the cart, its
 *         lines, the delivery and the invoice details.
 *   [PV2] ★ nothing of another's: not an order or a request of another account that carries the address, not those of
 *         a guest whose address the database takes for the same (an accented letter), his cart and details too.
 *   [PV3] ★ never in the file: each column kept out holds a mark here (the staff's notes and reasons, keys, tokens and
 *         hashes, a provider's reference and answer, a plugin's own data), and no mark is in Joomla's file.
 *   [PV4] with no account, the address alone; with neither, nothing; a control character in a customer's note leaves
 *         the file whole.
 *   [PV5] ★ a removal runs the deleted account's one path before Joomla's own plugin empties the account: the record,
 *         the address no order names, the stored payment credentials, the cart and the requests go, the order keeps the
 *         customer it recorded and loses its link; run again, it changes nothing; with no account, what the address left
 *         goes, its requests, its cart and the details of its checkout, and no one else's.
 *   [PV6] ★ the capabilities Joomla shows administrators say what is kept, given, deleted and what stays, with the
 *         shop's own days; the plugin's words hold no dash and no ano teleia.
 *   [PV7] ★ Joomla exports and removes on a confirmed request alone, and confirms one by the token it mailed to the
 *         address: the code of the docroot's com_privacy, on which the match by address stands.
 *   [PV8] the package ships the plugin, which the installation enables with the others.
 *
 * The run is on tables of its own (harness IsolatedRun): SQLite in memory in the repository, the site's MySQL under a
 * prefix of its own on an installed copy; the component's tables from its install SQL, dropped at its end.
 *
 *   php tests/plugins/privacy-plugin-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/plugins/privacy-plugin-suite.php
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
$plugin = $installed ? $docroot . '/plugins/privacy/alfa' : $component . '/plugins/privacy/alfa';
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

echo "Joomla's privacy requests and the shop\n" . str_repeat('=', 70) . "\n";

$settings = ['secret' => 'privacy-plugin-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none',
    'lifetime' => 15, 'offset' => 'UTC', 'caching' => 0, 'cache_handler' => 'file', 'error_reporting' => 'default',
    'sitename' => 'Shop', 'access' => 1, 'session_metadata' => false, 'mailfrom' => 'test@easylogic.gr', 'fromname' => 'Shop'];

$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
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
\JLoader::registerNamespace('Alfa\\Plugin\\Privacy\\Alfa', $plugin . '/src');
\JLoader::registerNamespace('Joomla\\Component\\Privacy\\Administrator', JPATH_ADMINISTRATOR . '/components/com_privacy/src');
\JLoader::registerNamespace('Joomla\\Plugin\\Privacy\\User', $docroot . '/plugins/privacy/user/src');
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';

use Alfa\Component\Alfa\Administrator\Helper\OrderHelper;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartRetention;
use Alfa\Component\Alfa\Administrator\Service\Customer\AccountDeletion;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Alfa\Component\Alfa\Site\Service\Cart\RecognizeKey;
use Alfa\Component\Alfa\Site\Service\Checkout\PlacementCommand;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Plugin\Privacy\Alfa\Extension\Alfa;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Event\Privacy\CollectCapabilitiesEvent;
use Joomla\CMS\Event\Privacy\ExportRequestEvent;
use Joomla\CMS\Event\Privacy\RemoveDataEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\User\User;
use Joomla\Component\Privacy\Administrator\Export\Domain;
use Joomla\Component\Privacy\Administrator\Helper\PrivacyHelper;
use Joomla\Component\Privacy\Administrator\Table\RequestTable;
use Joomla\Plugin\Privacy\User\Extension\UserPlugin;

$run = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zprivacy', settings: $settings);
$run->componentTables(installSql: $admin . '/sql/install.mysql.utf8.sql', tables: [
    'alfa_maintenance', 'alfa_currencies', 'alfa_places', 'alfa_form_fields', 'alfa_users', 'alfa_user_info', 'alfa_items', 'alfa_item_combinations',
    'alfa_item_combination_values', 'alfa_orders', 'alfa_orders_statuses', 'alfa_order_items', 'alfa_order_item_fields', 'alfa_order_payments', 'alfa_order_shipments',
    'alfa_order_downloads', 'alfa_order_cart_rule', 'alfa_order_contributions', 'alfa_documents', 'alfa_customer_credit_accounts',
    'alfa_customer_credit_transactions', 'alfa_cart', 'alfa_cart_items', 'alfa_cart_item_fields', 'alfa_cart_coupons', 'alfa_stock_alerts',
    'alfa_orderstatus_recipients', 'alfa_action_once', 'alfa_payment_references', 'alfa_api_keys',
    // The records an account may hold open for editing, which a removal releases.
    'alfa_cart_rules', 'alfa_categories', 'alfa_discounts', 'alfa_document_series', 'alfa_form_field_groups', 'alfa_item_fields', 'alfa_labels',
    'alfa_manufacturers', 'alfa_page_sections', 'alfa_payments', 'alfa_shipments', 'alfa_taxes',
]);
$db = $run->db;

if (!$db instanceof \Joomla\Database\DatabaseDriver) {
    fwrite(STDERR, "The run's database is not one of Joomla's drivers.\n");
    exit(2);
}

if (!$run->onSite) {
    // In memory there is no site: the shop's languages, which a text of the catalogue is read by.
    $db->setQuery('CREATE TABLE `#__languages` (`lang_id` INTEGER PRIMARY KEY, `asset_id` INTEGER, `lang_code` VARCHAR(7), `title` VARCHAR(50), `title_native` VARCHAR(50), `sef` VARCHAR(50), `image` VARCHAR(50), `description` VARCHAR(512), `metakey` TEXT, `metadesc` TEXT, `sitename` VARCHAR(1024), `published` INTEGER, `access` INTEGER, `ordering` INTEGER)')->execute();
}

$run->siteTables();
$db->setQuery('INSERT INTO `#__languages` (`lang_id`, `asset_id`, `lang_code`, `title`, `title_native`, `sef`, `image`, `description`, `metakey`, `metadesc`, `sitename`, `published`, `access`, `ordering`)'
    . " VALUES (1, 0, 'en-GB', 'English', 'English', 'en', 'en_gb', '', '', '', '', 1, 1, 1)")->execute();

foreach (['alfa_items' => 'id_item', 'alfa_orders_statuses' => 'id_orderstatus', 'alfa_places' => 'id_place'] as $table => $key) {
    $db->setQuery("CREATE TABLE `#__{$table}_en_gb` (`{$key}` INTEGER PRIMARY KEY, `name` TEXT)" . $run->options)->execute();
}

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
// A docroot of Joomla's sources alone may hold no metadata of its language: English, as the run's one language is.
$metadata = new ReflectionProperty(\Joomla\Language\Language::class, 'metadata');

if ($metadata->getValue($app->getLanguage()) === null) {
    $metadata->setValue($app->getLanguage(), ['name' => 'English', 'nativeName' => 'English', 'tag' => 'en-GB', 'rtl' => 0, 'locale' => 'en_GB', 'firstDay' => 0, 'weekEnd' => '0,6']);
}

$words = parse_ini_file($pluginLanguage . '/plg_privacy_alfa.ini', false, INI_SCANNER_RAW) ?: [];
$strings = new ReflectionProperty(Language::class, 'strings');
$strings->setValue($app->getLanguage(), $words + $strings->getValue($app->getLanguage()));
IsolatedRun::components(['com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{"stock_alert_keep_days": 12}'])]);

// The customer, account 42, and what must never be given of what the shop keeps: each column kept out holds the mark.
const MARK = 'MARK-never-given';
$email = 'test+eleni@easylogic.gr';
$add = static function (string $table, array $row) use ($db): int {
    $object = (object) $row;
    $db->insertObject('#__' . $table, $object, 'id');

    return (int) $object->id;
};
$count = static fn (string $table, string $where): int => (int) $db->setQuery("SELECT COUNT(*) FROM `#__{$table}` WHERE {$where}")->loadResult();
$add('alfa_currencies', ['id' => 1, 'name' => 'Euro', 'code' => 'EUR', 'number' => 978, 'symbol' => 'EUR', 'decimal_place' => 2, 'decimal_separator' => ',', 'thousand_separator' => '.', 'state' => 1]);
$add('alfa_places', ['id' => 85, 'code2' => 'GR', 'code3' => 'GRC', 'state' => 1]);
$db->setQuery("INSERT INTO `#__alfa_places_en_gb` VALUES (85, 'Greece')")->execute();
$add('alfa_form_fields', ['id' => 1, 'field_name' => 'country', 'type' => 'country', 'created_by' => 0, 'state' => 1]);
$add('alfa_form_fields', ['id' => 2, 'field_name' => 'email', 'type' => 'text', 'role' => 'email', 'created_by' => 0, 'state' => 1]);
$add('alfa_orders_statuses', ['id' => 3, 'modified' => '2026-01-01 00:00:00']);
$db->setQuery("INSERT INTO `#__alfa_orders_statuses_en_gb` VALUES (3, 'Shipped')")->execute();

foreach ([7 => 'Coat', 8 => 'Boot'] as $id => $name) {
    $db->setQuery("INSERT INTO `#__alfa_items_en_gb` VALUES ({$id}, '{$name}')")->execute();
}

$add('alfa_users', ['id' => 5, 'id_user' => 42, 'note' => MARK]);
$add('alfa_customer_credit_accounts', ['id' => 1, 'id_user' => 42, 'balance' => '20.00', 'created' => '2026-03-01 00:00:00']);
$add('alfa_customer_credit_transactions', ['id' => 1, 'id_user' => 42, 'entry_type' => 'credit', 'amount' => '20.00', 'source_type' => 'manual', 'note' => MARK, 'created' => '2026-03-01 00:00:00']);
$home = $add('alfa_user_info', ['id' => 11, 'id_user' => 42, 'name' => 'Eleni Home', 'email' => $email, 'phone' => '2100000001', 'country' => 85, 'address' => 'Home street 1', 'city' => 'Larisa', 'postcode' => '41000']);
$delivered = $add('alfa_user_info', ['id' => 12, 'id_user' => 42, 'name' => 'Eleni Delivered', 'email' => $email, 'country' => 85, 'address' => 'Delivery street 2']);
$other = $add('alfa_user_info', ['id' => 13, 'id_user' => 43, 'name' => 'Nikos', 'address' => 'Another street 3']);
$order = static fn (int $id, array $more): int => $add('alfa_orders', $more + [
    'id' => $id, 'reference' => 'R' . $id, 'id_currency' => 1, 'currency_scale' => 2, 'id_order_status' => 3, 'secure_key' => MARK, 'note' => MARK,
    'payment_method_name' => 'Card', 'shipment_method_name' => 'Courier', 'created' => '2026-05-0' . ($id % 10) . ' 10:00:00', 'modified' => '2026-05-01 10:00:00',
]);
// Her order; one she placed as a guest; one of another account that carries her address; one of a guest whose address
// differs by an accent alone.
$order(101, ['id_user' => 42, 'customer_name' => 'Eleni', 'customer_email' => $email, 'ip_address' => '203.0.113.7', 'customer_note' => "Ring twice\x0B", 'id_address_delivery' => $delivered, 'id_address_invoice' => $delivered]);
$order(102, ['id_user' => null, 'customer_is_guest' => 1, 'customer_name' => 'Eleni guest', 'customer_email' => $email]);
$order(103, ['id_user' => 43, 'customer_name' => 'Nikos', 'customer_email' => $email, 'customer_note' => 'of Nikos', 'id_address_delivery' => $other]);
// One staff placed for her over the phone and a renewal a job made, each with the address of the request that made it.
$order(105, ['id_user' => 42, 'customer_name' => 'Eleni', 'customer_email' => $email, 'source' => 'admin', 'ip_address' => '198.51.100.9']);
$order(106, ['id_user' => 42, 'customer_name' => 'Eleni', 'customer_email' => $email, 'source' => 'renewal', 'ip_address' => '198.51.100.10']);
$order(104, ['id_user' => null, 'customer_is_guest' => 1, 'customer_name' => 'Someone else', 'customer_email' => 'test+élèni@easylogic.gr']);
$line = $add('alfa_order_items', ['id' => 201, 'id_item' => 7, 'id_order' => 101, 'id_shipment_method' => 1, 'name' => '{"en_gb":"Coat of the order"}', 'sku' => 'C-7', 'quantity' => 2, 'unit_price_tax_incl' => '12.40', 'total_price_tax_excl' => '20.00', 'total_price_tax_incl' => '24.80', 'tax_name' => 'VAT', 'tax_rate' => '24.000']);
$add('alfa_order_item_fields', ['id' => 1, 'id_order_item' => $line, 'id_order' => 101, 'field_label' => '{"en_gb":"Size"}', 'value_text' => '{"en_gb":"M"}']);
$add('alfa_order_item_fields', ['id' => 2, 'id_order_item' => $line, 'id_order' => 101, 'field_label' => '{"en_gb":"Engraving"}', 'payload' => MARK, 'breakdown' => '[{"label":"Two letters"}]']);
$add('alfa_order_payments', ['id' => 301, 'id_order' => 101, 'id_currency' => 1, 'amount' => '24.80', 'id_payment_method' => 1, 'payment_method' => 'Card', 'transaction_status' => 'completed', 'transaction_id' => MARK, 'plugin_data' => MARK, 'gateway_response' => MARK, 'refund_reason' => MARK, 'note' => MARK, 'added' => '2026-05-01 10:01:00']);
$add('alfa_order_shipments', ['id' => 401, 'id_order' => 101, 'id_shipment_method' => 1, 'id_currency' => 1, 'shipment_method_name' => 'Courier', 'tracking_number' => 'TR-1', 'carrier_name' => 'Fast', 'status' => 'shipped', 'plugin_data' => MARK, 'added' => '2026-05-02 10:00:00']);
// Credentials a gateway stored: hers, a revoked one of hers, one with her guest order; another account's, and one with
// the order of the address that differs by an accent.
$credential = static fn (int $id, int $userId, int $orderId, string $label, int $state = 1): int => $add('alfa_payment_references', [
    'id' => $id, 'id_user' => $userId, 'id_payment_method' => 1, 'gateway' => MARK, 'id_origin_order' => $orderId, 'reference' => '{"token":"' . MARK . '"}', 'label' => $label,
    'expires_at' => '2028-01-31 00:00:00', 'state' => $state, 'created' => '2026-05-01 10:00:00', 'created_by' => $userId,
]);
$credential(901, 42, 101, 'card **** 4242');
$credential(902, 42, 101, 'card **** 1881', 0);
$credential(903, 0, 102, 'card **** 0005');
$credential(904, 43, 103, 'card **** 0009');
$credential(905, 0, 104, 'card **** 0007');
$add('alfa_order_downloads', ['id' => 501, 'id_order' => 101, 'id_order_item' => $line, 'token_prefix' => 'MARK-nev', 'token_hash' => MARK, 'storage_key' => MARK, 'display_filename' => 'guide.pdf', 'last_ip' => '203.0.113.8', 'last_user_agent' => 'Browser', 'granted_at' => '2026-05-02 10:00:00']);
$add('alfa_documents', ['id' => 601, 'doc_type' => 'invoice', 'status' => 1, 'id_order' => 101, 'id_currency' => 1, 'number_formatted' => 'INV-1', 'issue_date' => '2026-05-02 10:00:00', 'total_tax_excl' => '20.00', 'total_tax' => '4.80', 'total_tax_incl' => '24.80', 'void_reason' => MARK, 'note' => MARK, 'provider_signature' => MARK, 'authority_authcode' => MARK, 'seller_extra' => MARK]);
$cart = $add('alfa_cart', ['id' => 701, 'id_user_info_delivery' => $home, 'id_user_info_invoice' => $home, 'id_currency' => 1, 'id_customer' => 42, 'added' => '2026-06-01 10:00:00', 'updated' => '2026-06-01 10:00:00', 'recognize_key' => MARK]);
$add('alfa_cart_items', ['id' => 711, 'id_cart' => $cart, 'id_item' => 8, 'quantity' => 3]);
// Carts left at a guest's checkout: hers, with other invoice details, and one of the address that differs by an accent.
$left = [
    'delivery' => $add('alfa_user_info', ['id' => 14, 'id_user' => 0, 'name' => 'Eleni at a checkout', 'email' => $email, 'country' => 85, 'address' => 'Checkout street 4']),
    'invoice' => $add('alfa_user_info', ['id' => 15, 'id_user' => 0, 'name' => 'Eleni Ltd', 'address' => 'Invoice street 5']),
    'other' => $add('alfa_user_info', ['id' => 16, 'id_user' => 0, 'name' => 'Someone at a checkout', 'email' => 'test+élèni@easylogic.gr']),
];
$guestCart = static fn (int $id, int $delivery, int $invoice): int => $add('alfa_cart', ['id' => $id, 'id_user_info_delivery' => $delivery, 'id_user_info_invoice' => $invoice, 'id_currency' => 1, 'id_customer' => 0, 'added' => '2026-06-02 10:00:00', 'updated' => '2026-06-02 10:00:00', 'recognize_key' => MARK]);
$guestCart(702, $left['delivery'], $left['invoice']);
$guestCart(703, $left['other'], $left['other']);
$add('alfa_cart_items', ['id' => 712, 'id_cart' => 702, 'id_item' => 7, 'quantity' => 1]);
$add('alfa_cart_items', ['id' => 713, 'id_cart' => 703, 'id_item' => 7, 'quantity' => 9]);
$db->setQuery("INSERT INTO `#__alfa_action_once` (`id_user`, `key_hash`, `claimed`) VALUES (42, '" . MARK . "', '2026-06-01 10:00:00')")->execute();
$alert = static fn (int $id, int $userId, string $address): int => $add('alfa_stock_alerts', ['id' => $id, 'id_item' => 8, 'id_combination' => 0, 'email' => $address, 'id_user' => $userId, 'id_place' => 85, 'language' => 'en-GB', 'ip_hash' => MARK, 'token' => MARK . $id, 'created' => '2026-07-01 10:00:00']);
$alert(801, 42, 'test+work@easylogic.gr');
$alert(802, 0, $email);
$alert(803, 43, 'test+nikos@easylogic.gr');

$privacy = new Alfa(['name' => 'alfa', 'type' => 'privacy', 'params' => '{}']);
$privacy->setApplication($app);
// In memory the plugin works on the run's SQLite said once more in SQLite's words for what a removal writes: the
// moment, and a cart's choices, deleted through their lines in one statement of MySQL's.
$shop = $db;

if (!$run->onSite) {
    $shop = new class (['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => $db->getPrefix()]) extends \Joomla\Database\Sqlite\SqliteDriver {
        public function replacePrefix($sql, $prefix = '#__')
        {
            return (string) preg_replace(
                ['/^DELETE f FROM (\S+) AS `f` INNER JOIN (\S+) AS `ci` ON `ci`.`id` = `f`.`id_cart_item` WHERE `ci`.`id_cart` = (\d+)$/', '/\bUTC_TIMESTAMP\b\(\)/'],
                ['DELETE FROM $1 WHERE `id_cart_item` IN (SELECT `id` FROM $2 WHERE `id_cart` = $3)', "datetime('now')"],
                trim((string) parent::replacePrefix($sql, $prefix)),
            );
        }
    };
    (new ReflectionProperty(\Joomla\Database\DatabaseDriver::class, 'connection'))->setValue($shop, $db->getConnection());
}

$privacy->setDatabase($shop);
// A confirmed request of an address, as Joomla hands it to the plugins, with the account of that address or none.
$asked = static function (string $address): RequestTable {
    $request = (new ReflectionClass(RequestTable::class))->newInstanceWithoutConstructor();
    $request->email = $address;

    return $request;
};
$customer = static function (): User {
    $user = new User();
    $user->id = 42;
    $user->name = 'Eleni';
    $user->email = 'test+eleni@easylogic.gr';

    return $user;
};
$export = static function (?User $user, string $address) use ($privacy, $asked): array {
    $event = new ExportRequestEvent('onPrivacyExportRequest', ['subject' => $asked($address), 'user' => $user]);
    $privacy->onPrivacyExportRequest($event);

    return array_merge(...$event->getArgument('result', []));
};
// The domains by name, each record its fields by name.
$records = static function (array $domains): array {
    $named = [];

    foreach ($domains as $domain) {
        foreach ($domain->getItems() as $item) {
            $named[$domain->name][] = array_column(array_map(static fn (object $field): array => [$field->name, $field->value], $item->getFields()), 1, 0);
        }
    }

    return $named;
};
$only = static fn (array $record, string ...$names): array => array_map(static fn (string $name): ?string => $record[$name] ?? null, $names);

// ── PV1 ─────────────────────────────────────────────────────────────────────
echo "PV1 what a customer is given\n";
$domains = $export($customer(), $email);
$given = $records($domains);
$check('[PV1] ★ a domain for each kind of record, in Joomla\'s own form', [array_keys($given), array_unique(array_map(static fn (object $domain): string => $domain::class, $domains))], [
    ['alfa_customer', 'alfa_addresses', 'alfa_orders', 'alfa_order_lines', 'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_documents', 'alfa_order_downloads', 'alfa_stored_payments', 'alfa_store_credit', 'alfa_carts', 'alfa_cart_lines', 'alfa_stock_alerts'],
    [Domain::class],
]);
$check('[PV1] ★ the record and its store credit, the saved addresses with the country\'s name', [
    $given['alfa_customer'][0], $only($given['alfa_store_credit'][0], 'entry_type', 'amount', 'currency'),
    array_map(static fn (array $row): array => $only($row, 'name', 'phone', 'country', 'address', 'city', 'postcode'), $given['alfa_addresses']),
], [
    ['id' => '5', 'store_credit' => '20.00', 'currency' => 'EUR'], ['credit', '20.00', 'EUR'],
    [
        ['Eleni Home', '2100000001', 'Greece', 'Home street 1', 'Larisa', '41000'], ['Eleni Delivered', '', 'Greece', 'Delivery street 2', '', ''],
        ['Eleni at a checkout', '', 'Greece', 'Checkout street 4', '', ''], ['Eleni Ltd', '', '', 'Invoice street 5', '', ''],
    ],
]);
$check('[PV1] ★ her orders, the account\'s and the one she placed as a guest: status, total, methods, note, network address, delivery details', array_map(
    static fn (array $row): array => $only($row, 'id', 'reference', 'status', 'total_tax_incl', 'currency', 'customer_name', 'payment_method', 'customer_note', 'ip_address', 'delivery_name', 'delivery_country'),
    $given['alfa_orders'],
), [
    ['101', 'R101', 'Shipped', '24.80', 'EUR', 'Eleni', 'Card', 'Ring twice ', '203.0.113.7', 'Eleni Delivered', 'Greece'],
    ['105', 'R105', 'Shipped', '0.00', 'EUR', 'Eleni', 'Card', '', '', null, null], ['106', 'R106', 'Shipped', '0.00', 'EUR', 'Eleni', 'Card', '', '', null, null],
    ['102', 'R102', 'Shipped', '0.00', 'EUR', 'Eleni guest', 'Card', '', '', null, null],
]);
$check('[PV1] ★ the network address of an order staff placed for her, or a job made, is nobody\'s of hers: it is not given', [
    str_contains(json_encode($given) ?: '', '198.51.100'), array_column($given['alfa_orders'], 'source', 'id'),
], [false, ['101' => 'storefront', '105' => 'admin', '106' => 'renewal', '102' => 'storefront']]);
// What an order keeps of the request that made it: the creator's own row, and what the checkout hands it.
$_SERVER['REMOTE_ADDR'] = '198.51.100.11';
$insert = new ReflectionMethod(OrderCreator::class, 'insertOrder');
$keeps = static function (array $draft) use ($insert, $db): ?string {
    $id = $insert->invoke(null, $db, $draft + ['customer_name' => 'Someone', 'customer_email' => 'test+someone@easylogic.gr', 'created_by' => 0], 3, Currency::loadById(1));
    $kept = $db->setQuery('SELECT ip_address FROM `#__alfa_orders` WHERE id = ' . (int) $id)->loadResult();
    $db->setQuery('DELETE FROM `#__alfa_orders` WHERE id = ' . (int) $id)->execute();

    return $kept === null ? null : (string) $kept;
};
$command = static fn (string $source, ?string $address = null): ?string => (new PlacementCommand(delivery: [], ipAddress: $address, source: $source))->customerAddress();
$check('[PV1] ★ an order a job, staff or a client makes keeps no network address, never the server\'s or another visitor\'s; the customer\'s own checkout keeps theirs', [
    $keeps(['source' => 'renewal']), $keeps(['source' => 'api']), $keeps(['source' => 'storefront', 'ip_address' => $command('storefront')]),
    $command('admin'), $command('renewal'), $command('api'), $command('admin', '203.0.113.9'),
], [null, null, '198.51.100.11', null, null, null, '203.0.113.9']);
$check('[PV1] ★ the order\'s line with its choices, payment, shipment, document and download', [
    $only($given['alfa_order_lines'][0], 'name', 'sku', 'quantity', 'unit_price_tax_incl', 'total_price_tax_incl', 'tax_rate', 'choices', 'currency'),
    $only($given['alfa_order_payments'][0], 'id_order', 'payment_type', 'transaction_status', 'payment_method', 'amount', 'currency'),
    $only($given['alfa_order_shipments'][0], 'shipment_method_name', 'status', 'carrier_name', 'tracking_number'),
    $only($given['alfa_order_documents'][0], 'doc_type', 'number_formatted', 'total_tax_incl', 'currency'),
    $only($given['alfa_order_downloads'][0], 'display_filename', 'last_ip', 'last_user_agent'),
], [
    ['Coat of the order', 'C-7', '2', '12.40', '24.80', '24', 'Size: M, Engraving: Two letters', 'EUR'],
    ['101', 'payment', 'completed', 'Card', '24.80', 'EUR'], ['Courier', 'shipped', 'Fast', 'TR-1'],
    ['invoice', 'INV-1', '24.80', 'EUR'], ['guide.pdf', '203.0.113.8', 'Browser'],
]);
$check('[PV1] ★ her stored payment credentials, the account\'s and the one stored with her guest order, by their name and dates, the revoked one as such; no other column', $given['alfa_stored_payments'], array_map(
    static fn (array $row): array => array_combine(['id', 'label', 'state', 'created', 'expires_at', 'last_used_at'], [...$row, '2026-05-01 10:00:00', '2028-01-31 00:00:00', '']),
    [['901', 'card **** 4242', 'active'], ['902', 'card **** 1881', 'revoked'], ['903', 'card **** 0005', 'active']],
));
$page = [(object) ['id' => $line]];
OrderHelper::attachOrderItemFields($page);
$check('[PV1] ★ the choices are the order page\'s own: it names the extension\'s field and shows no text of it', array_map(
    static fn (object $field): array => [$field->label, $field->value],
    $page[0]->fields,
), [['Size', 'M'], ['Engraving', '']]);
$check('[PV1] ★ her carts and their lines, the account\'s and the one left at a guest\'s checkout, her back-in-stock requests, the account\'s and the address\'s, with the place', [
    array_column($given['alfa_carts'], 'id'), array_map(static fn (array $row): array => $only($row, 'id_cart', 'product', 'quantity'), $given['alfa_cart_lines']),
    array_map(static fn (array $row): array => $only($row, 'id', 'product', 'email', 'place', 'sent'), $given['alfa_stock_alerts']),
], [['701', '702'], [['701', 'Boot', '3'], ['702', 'Coat', '1']], [['801', 'Boot', 'test+work@easylogic.gr', 'Greece', ''], ['802', 'Boot', $email, 'Greece', '']]]);

// ── PV2, PV3 ────────────────────────────────────────────────────────────────
echo "PV2 nothing of another's; PV3 nothing kept out\n";
$file = PrivacyHelper::renderDataAsXml($domains);
$check('[PV2] ★ not another account\'s order or request that carries the address, not a guest\'s whose address differs by an accent', [
    array_column($given['alfa_orders'], 'id'), array_column($given['alfa_stock_alerts'], 'id'),
    str_contains($file, 'Nikos'), str_contains($file, 'Another street'), str_contains($file, 'Someone else'), str_contains($file, 'Someone at a checkout'),
], [['101', '105', '106', '102'], ['801', '802'], false, false, false, false]);
$check('[PV3] ★ no note of the staff, key, token, hash, provider\'s reference or plugin\'s own data in Joomla\'s file, which is whole', [
    substr_count($file, 'MARK'), str_contains($file, 'Coat of the order'), simplexml_load_string($file) !== false,
], [0, true, true]);

// ── PV4 ─────────────────────────────────────────────────────────────────────
echo "PV4 with no account\n";
$guest = $records($export(null, strtoupper($email)));
$check('[PV4] ★ with no account: the orders, the requests, the cart and the details of the address, in whatever case it was written, and nothing of an account', [
    array_keys($guest), array_column($guest['alfa_orders'], 'id'), array_column($guest['alfa_stock_alerts'], 'id'),
    array_column($guest['alfa_addresses'], 'id'), array_column($guest['alfa_carts'], 'id'),
], [['alfa_addresses', 'alfa_orders', 'alfa_stored_payments', 'alfa_carts', 'alfa_cart_lines', 'alfa_stock_alerts'], ['102'], ['802'], ['14', '15'], ['702']]);
$check('[PV4] an address the shop has not seen: nothing', $export(null, 'test+nobody@easylogic.gr'), []);

// ── PV5 ─────────────────────────────────────────────────────────────────────
echo "PV5 a removal\n";
$remove = static function (?User $user, string $address) use ($privacy, $asked): void {
    $privacy->onPrivacyRemoveData(new RemoveDataEvent('onPrivacyRemoveData', ['subject' => $asked($address), 'user' => $user]));
};
$kept = static fn (): array => [
    $count('alfa_users', 'id_user = 42'), $count('alfa_user_info', "id = {$home}"), $count('alfa_user_info', "id = {$delivered} AND id_user = 0"),
    array_map('intval', $db->setQuery('SELECT id FROM `#__alfa_cart` ORDER BY id')->loadColumn()), array_map('intval', $db->setQuery('SELECT id FROM `#__alfa_cart_items` ORDER BY id')->loadColumn()),
    array_map('intval', $db->setQuery('SELECT id FROM `#__alfa_user_info` WHERE id > 13 ORDER BY id')->loadColumn()), $count('alfa_action_once', 'id_user = 42'),
    array_map('intval', $db->setQuery('SELECT id FROM `#__alfa_stock_alerts` ORDER BY id')->loadColumn()),
    (array) $db->setQuery('SELECT id_user, customer_name, customer_email FROM `#__alfa_orders` WHERE id = 101')->loadAssoc(),
    (array) $db->setQuery('SELECT customer_name, customer_email FROM `#__alfa_customer_credit_accounts` WHERE id_user = 42 AND holder_deleted IS NOT NULL')->loadAssoc(),
    $count('alfa_customer_credit_transactions', 'id_user = 42'),
    array_map('intval', $db->setQuery('SELECT id FROM `#__alfa_payment_references` ORDER BY id')->loadColumn()),
];

// An order placed at the moment an address is deleted, after the shop looked for the orders that name it.
$meanwhile = static function (int $address, int $orderId, Closure $act) use ($shop, $order): void {
    $monitor = new class () implements \Joomla\Database\QueryMonitorInterface {
        public ?Closure $place = null;

        public function startQuery(string $sql, ?array $boundParams = null): void
        {
            if ($this->place !== null && preg_match('/^\s*DELETE FROM \S*alfa_user_info\b/', $sql) === 1) {
                [$place, $this->place] = [$this->place, null];
                $place();
            }
        }

        public function stopQuery(): void
        {
        }
    };
    // On a site the order is written on the same connection, whose waiting statement is put back.
    $statement = new ReflectionProperty(\Joomla\Database\DatabaseDriver::class, 'statement');
    $monitor->place = static function () use ($shop, $order, $statement, $address, $orderId): void {
        $waiting = $statement->getValue($shop);
        $order($orderId, ['id_user' => null, 'customer_name' => 'Meanwhile', 'customer_email' => 'test+meanwhile@easylogic.gr', 'id_address_delivery' => $address, 'id_address_invoice' => $address]);
        $statement->setValue($shop, $waiting);
    };
    $shop->setMonitor($monitor);

    try {
        $act();
    } finally {
        $shop->setMonitor(null);
    }
};
$address = static fn (int $id): ?array => $db->setQuery('SELECT name, id_user FROM `#__alfa_user_info` WHERE id = ' . $id)->loadRow();
$wanted = 'test+wanted@easylogic.gr';
$add('alfa_user_info', ['id' => 8, 'id_user' => 44, 'name' => 'Of an account', 'email' => $wanted]);
$add('alfa_user_info', ['id' => 9, 'id_user' => 0, 'name' => 'Of a guest', 'email' => $wanted]);
$meanwhile(8, 108, static fn (): array => AccountDeletion::forget(userId: 44, name: 'Wanted', email: 'test+none@easylogic.gr', db: $shop));
$meanwhile(9, 109, static fn (): array => AccountDeletion::forget(userId: 0, name: '', email: $wanted, db: $shop));
$check('[PV5] ★ an address an order takes at the moment of its deletion stays, as that order\'s record: an account\'s, no longer the account\'s, and a guest\'s', [
    array_map('strval', $address(8) ?? []), array_map('strval', $address(9) ?? []), $count('alfa_orders', 'id IN (108, 109)'),
], [['Of an account', '0'], ['Of a guest', '0'], 2]);
$db->setQuery('DELETE FROM `#__alfa_orders` WHERE id IN (108, 109)')->execute();
$db->setQuery('DELETE FROM `#__alfa_user_info` WHERE id IN (8, 9)')->execute();

$after = [0, 0, 1, [703], [713], [16], 0, [803], ['id_user' => null, 'customer_name' => 'Eleni', 'customer_email' => $email], ['customer_name' => 'Eleni', 'customer_email' => $email], 1, [904, 905]];
$remove($customer(), $email);
$first = $kept();
// As Joomla's plugin leaves the account, removed a second time.
$emptied = $customer();
$emptied->name = 'User ID 42';
$emptied->email = 'UserID42removed@email.invalid';
$remove($emptied, $email);
$check('[PV5] ★ the record, the address no order names, the carts, the checkout\'s details, the key, the requests and the stored payment credentials go, no one else\'s; the order and the store credit keep who she was, unlinked; again, nothing changes', [$first, $kept()], [$after, $after]);
$alert(804, 0, $email);
$alert(805, 0, 'test+other@easylogic.gr');
$add('alfa_user_info', ['id' => 17, 'id_user' => 0, 'name' => 'Eleni again', 'email' => $email]);
$guestCart(704, 17, 17);
$add('alfa_cart_items', ['id' => 714, 'id_cart' => 704, 'id_item' => 7, 'quantity' => 1]);
$credential(906, 0, 102, 'card **** 0006');
$remove(null, $email);
$now = $kept();
$check('[PV5] ★ with no account: the requests, the cart, the checkout\'s details and the stored payment credential of the address go, no one else\'s; the books are as they were', [
    $now[3], $now[4], $now[5], $now[7], $now[8], $now[9], $now[10], $now[11],
], [[703], [713], [16], [803, 805], $after[8], $after[9], 1, [904, 905]]);
$priority = static fn (array $events): int => \is_array($events['onPrivacyRemoveData']) ? (int) $events['onPrivacyRemoveData'][1] : 0;
$check('[PV5] ★ it runs before Joomla\'s own plugin, which replaces the account\'s name and address', $priority(Alfa::getSubscribedEvents()) > $priority(UserPlugin::getSubscribedEvents()), true);

// ── PV6 ─────────────────────────────────────────────────────────────────────
echo "PV6 the capabilities\n";
$event = new CollectCapabilitiesEvent('onPrivacyCollectAdminCapabilities');
$privacy->onPrivacyCollectAdminCapabilities($event);
$said = (array) ($event->getArgument('result', [])[0] ?? []);
$lines = (array) ($said['Alfa Commerce'] ?? []);
$all = implode("\n", $lines);
$check('[PV6] ★ under Alfa Commerce: what is kept, the shop\'s own days, the cart\'s cookie, what an export gives, what a removal deletes, what stays and why', [
    array_keys($said), \count($lines), str_contains($all, 'PLG_'), str_contains($all, 'deleted 12 days after its e-mail'),
    str_contains($all, 'cookie ' . RecognizeKey::COOKIE), str_contains($all, 'after ' . CartRetention::LINES_RETENTION_DAYS . ' days, an empty one after ' . CartRetention::EMPTY_RETENTION_DAYS),
    str_contains($all, 'What stays after a removal, because the shop must keep its books'),
], [['Alfa Commerce'], 8, false, true, true, true, true]);
$sys = parse_ini_file($pluginLanguage . '/plg_privacy_alfa.sys.ini', false, INI_SCANNER_RAW) ?: [];
$check('[PV6] the plugin\'s words: no dash, no ano teleia', preg_match('/\x{2014}|\x{2013}|\x{00B7}|\x{0387}| -{2} /u', implode("\n", [...$words, ...$sys])), 0);

// ── PV7, PV8 ────────────────────────────────────────────────────────────────
echo "PV7 Joomla's confirmed request; PV8 shipped\n";
$privacyCode = static fn (string $file): string => (string) file_get_contents($docroot . $file);
$gate = static function (string $code, string $event): bool {
    $stop = strpos($code, '$table->status != 1');
    $ask = strpos($code, $event);

    return $stop !== false && $ask !== false && $stop < $ask && str_contains(substr($code, $stop, 200), 'return false;');
};
$confirm = $privacyCode('/components/com_privacy/src/Model/ConfirmModel.php');
$written = [];

foreach (['/administrator/components/com_privacy/src', '/components/com_privacy/src'] as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($docroot . $folder, FilesystemIterator::SKIP_DOTS)) as $source) {
        if (preg_match('/[\'"]status[\'"]\s*(?:=>|\]\s*=)\s*[\'"]?1\b/', (string) file_get_contents($source->getPathname())) === 1) {
            $written[] = basename($source->getPathname());
        }
    }
}

$check('[PV7] ★ an export and a removal stop before the plugins on a request not confirmed; one place confirms, after the token mailed to the address of the person signed in is verified', [
    $gate($privacyCode('/administrator/components/com_privacy/src/Model/ExportModel.php'), 'onPrivacyExportRequest'),
    $gate($privacyCode('/administrator/components/com_privacy/src/Model/RemoveModel.php'), 'onPrivacyRemoveData'),
    $written, str_contains($confirm, "'email' => \$email, 'status' => 0"), strpos($confirm, 'verifyPassword($data[\'confirm_token\']') < strpos($confirm, "'status'        => 1"),
], [true, true, ['ConfirmModel.php'], true, true]);
$package = simplexml_load_file($component . '/alfa.xml');
$manifest = simplexml_load_file($plugin . '/alfa.xml');
$check('[PV8] the package ships it, and its own manifest names its group, its namespace and its language files', [
    \count($package->xpath('//plugins/plugin[@group="privacy"][@plugin="alfa"]') ?: []), (string) $manifest['group'], (string) $manifest->namespace,
    array_map(static fn (SimpleXMLElement $file): bool => is_file($pluginLanguage . '/' . basename((string) $file)), $manifest->xpath('//languages/language') ?: []),
], [1, 'privacy', 'Alfa\\Plugin\\Privacy\\Alfa', [true, true]]);

echo str_repeat('-', 70) . "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
