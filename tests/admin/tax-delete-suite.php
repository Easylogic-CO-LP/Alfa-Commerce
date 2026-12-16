<?php

/**
 * A TAX DELETED TAKES EVERY ROW THAT NAMES IT, IN ONE TRANSACTION, AND NO ORDER LOSES ANYTHING.
 *
 * A tax rule is its row, its name and description in each language, its scope (the categories, products,
 * manufacturers, places, user groups and users it applies to) and the shipping methods and payment fees it taxes.
 * Deleting it deletes all of them together: a delete that fails at any step leaves every row where it was, so a shop
 * never keeps a tax without its scope (a tax without scope applies to every product) or a scope without its tax.
 * An order, its shipments, its contributions and its documents name no tax by its id: each keeps its own copy of the
 * rate and the name it was taxed with, which a delete leaves as it is.
 *
 *   [TD1] ★ the tax deleted: no row of it is left in any table whose columns name a tax (every column called tax_id
 *         or id_tax in the install SQL, read there, so a table added later is held to the same rule), nor in any
 *         language's table of names, a language no longer published among them; the other tax keeps every row of its
 *         own
 *   [TD2] ★ the orders keep what they were taxed with: the order line's tax name and rate, the shipment's rate, its
 *         chain and its parts with the tax's name, the contribution's rate, the document's line and its rate summary,
 *         as they were, byte for byte
 *   [TD3] ★ one transaction: a delete that fails at its last step (the payment fees' links out of reach) is refused
 *         and leaves the tax, its names, its scope and its links where they were; reached again, the same delete goes
 *   [TD4] nothing else names a tax: the only form fields that pick taxes are the shipping method's and the payment
 *         fee's, whose models write the two link tables the delete clears; no other column of the install SQL names a
 *         tax's id (the document type's requires_buyer_tax_id is a yes or no about the buyer's VAT number)
 *
 * Joomla's administrator application, with a database of the run's own: on a site whose database is MySQL (an
 * installed copy), the site's own database server under a table prefix of the run's own (ztaxdl, six letters and
 * digits, and _), the tables dropped when it ends; in this repository, SQLite in memory. Both are the run kept apart
 * of tests/harness/IsolatedRun.php. The taxes, orders and documents are the run's own; nothing is written to a shop.
 *
 *   php tests/admin/tax-delete-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/tax-delete-suite.php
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
$adminRoot = $installed ? $component : $component . '/administrator';
$adminSrc = $adminRoot . '/src';
$siteSrc = $installed ? $docroot . '/components/com_alfa/src' : $component . '/site/src';
$installSql = $adminRoot . '/sql/install.mysql.utf8.sql';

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

echo "A tax deleted takes every row that names it, in one transaction, and no order loses anything\n" . str_repeat('=', 70) . "\n";

// [TD4] first: it reads files only. Every column that names a tax's id, by its table, as the install SQL declares it.
$schema = (string) file_get_contents($installSql);
$taxColumns = [];
$table = '';

foreach (preg_split('/\R/', $schema) ?: [] as $line) {
    if (preg_match('/^CREATE TABLE IF NOT EXISTS `(#__[a-z0-9_]+)`/', $line, $match) === 1) {
        $table = $match[1];
    } elseif (preg_match('/^\s+`([a-z0-9_]*tax_id|id_tax)`\s/', $line, $match) === 1 && $table !== '') {
        $taxColumns[$table . ' ' . $match[1]] = [$table, $match[1]];
    }
}

ksort($taxColumns);
$check('[TD4] the columns of the install SQL that name a tax: the six scope tables, the two link tables and the document type\'s yes or no', array_keys($taxColumns), [
    '#__alfa_document_types requires_buyer_tax_id',
    '#__alfa_payment_fee_taxes tax_id',
    '#__alfa_shipment_taxes tax_id',
    '#__alfa_tax_categories tax_id',
    '#__alfa_tax_items tax_id',
    '#__alfa_tax_manufacturers tax_id',
    '#__alfa_tax_places tax_id',
    '#__alfa_tax_usergroups tax_id',
    '#__alfa_tax_users tax_id',
]);
// The yes or no names no tax; every other column is held to [TD1].
unset($taxColumns['#__alfa_document_types requires_buyer_tax_id']);

// Every form field of the package that picks taxes, and the table its model writes them to: the component's forms, and
// those of the modules and plugins its manifest lists, not another one the site has.
define('_JEXEC', 1);
require_once \dirname(__DIR__) . '/harness/InstallCompare.php';
$pickers = [];
$packageRoot = $installed ? $docroot : $component;
$formFolders = [
    $adminRoot . '/forms', $installed ? $docroot . '/components/com_alfa/forms' : $component . '/site/forms',
    ...InstallCompare::ownFolders(root: $packageRoot, repository: !$installed),
];

foreach ($formFolders as $folder) {
    if (!is_dir($folder)) {
        continue;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'xml') {
            continue;
        }

        $xml = (string) file_get_contents($file->getPathname());

        if (preg_match_all('/<field\b[^>]*>/s', $xml, $fields) < 1) {
            continue;
        }

        foreach ($fields[0] as $field) {
            if (preg_match('/\bmodel="taxes"/i', $field) === 1 && preg_match('/\bname="([^"]+)"/', $field, $name) === 1) {
                $pickers[] = substr($file->getPathname(), \strlen($packageRoot) + 1) . ' ' . $name[1];
            }
        }
    }
}

sort($pickers);
$formsPrefix = $installed ? 'administrator/components/com_alfa/forms/' : 'administrator/forms/';
$check('[TD4] the form fields that pick taxes: the payment fee\'s and the shipping method\'s, and no other', $pickers, [
    $formsPrefix . 'payment.xml fee_taxes',
    $formsPrefix . 'shipment.xml taxes',
]);
$writes = static fn (string $model, string $table): bool => str_contains((string) file_get_contents($adminSrc . '/Model/' . $model . '.php'), "'" . $table . "'");
$check('[TD4] their models write them to the two link tables the delete clears', [
    $writes('PaymentModel', '#__alfa_payment_fee_taxes'), $writes('ShipmentModel', '#__alfa_shipment_taxes'),
], [true, true]);

$settings = ['secret' => 'tax-delete-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none', 'lifetime' => 15,
    'offset' => 'UTC', 'caching' => 0, 'cache_handler' => 'file', 'error_reporting' => 'default', 'sitename' => 'Shop', 'access' => 1,
    'session_metadata' => false];

$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa&view=taxes';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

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

$run = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'ztaxdl', settings: $settings);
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
    "INSERT INTO `#__languages` VALUES (1, 0, 'en-GB', 'English', 'English', 'en', 'en_gb', '', '', '', '', 1, 1, 1), (2, 0, 'el-GR', 'Greek', 'Ελληνικά', 'el', 'el_gr', '', '', '', '', 1, 1, 2),"
        . " (3, 0, 'fr-FR', 'French', 'Français', 'fr', 'fr_fr', '', '', '', '', 0, 1, 3)",
    "INSERT INTO `#__usergroups` VALUES (1, 0, 1, 8, 'Public'), (9, 1, 2, 3, 'Guest'), (2, 1, 4, 5, 'Registered'), (8, 1, 6, 7, 'Super Users')",
    // The run's staff member, a Super User: may delete taxes.
    "INSERT INTO `#__users` VALUES (42, 'Staff', 'staff', 'staff@shop.example', 0, '{}')",
    'INSERT INTO `#__user_usergroup_map` VALUES (42, 8)',
    "INSERT INTO `#__viewlevels` VALUES (1, 'Public', 0, '[1]'), (2, 'Registered', 2, '[2]'), (5, 'Guest', 1, '[9]')",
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
$app->loadDocument();
SiteTemplate::pin($app);
IsolatedRun::components([
    'com_alfa' => new \Joomla\CMS\Component\ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}']),
    'com_languages' => new \Joomla\CMS\Component\ComponentRecord(['id' => 3, 'option' => 'com_languages', 'enabled' => 1, 'params' => json_encode(['site' => 'en-GB', 'administrator' => 'en-GB'])]),
]);

// The taxes' names in each language, the run's own tables: made here, not from the forms that name them, which Joomla
// reads from the docroot's copy of the component (SyncHelper), so the suite runs on any docroot.
$taxNameTables = ['#__alfa_taxes_en_gb', '#__alfa_taxes_el_gr', '#__alfa_taxes_fr_fr'];

foreach ($taxNameTables as $nameTable) {
    $db->setQuery('CREATE TABLE ' . $db->quoteName($nameTable) . ' (`id_tax` INTEGER PRIMARY KEY, `name` VARCHAR(255), `desc` TEXT)' . $own)->execute();
}

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$insert = static function (string $table, array $row) use ($db): void {
    $db->setQuery(
        'INSERT INTO ' . $db->quoteName($table) . ' (' . implode(', ', array_map([$db, 'quoteName'], array_keys($row))) . ') VALUES ('
        . implode(', ', array_map(static fn (mixed $value): string => \is_int($value) ? (string) $value : $db->quote((string) $value), $row)) . ')',
    )->execute();
};

// Two taxes of the run, each with a name in both languages, a row in each scope table and a link from a shipping
// method and a payment fee: 801 is deleted, 802 stays.
$scopeColumns = [
    '#__alfa_tax_categories' => 'category_id', '#__alfa_tax_items' => 'item_id', '#__alfa_tax_manufacturers' => 'manufacturer_id',
    '#__alfa_tax_places' => 'place_id', '#__alfa_tax_usergroups' => 'usergroup_id', '#__alfa_tax_users' => 'user_id',
    '#__alfa_shipment_taxes' => 'shipment_id', '#__alfa_payment_fee_taxes' => 'payment_id',
];
$taxes = [801 => ['24.000', 'VAT 24%', 'ΦΠΑ 24%'], 802 => ['13.000', 'VAT 13%', 'ΦΠΑ 13%']];

foreach ($taxes as $id => [$rate, $english, $greek]) {
    $insert('#__alfa_taxes', ['id' => $id, 'value' => $rate, 'behavior' => 0, 'state' => 1, 'modified' => '2026-12-14 10:00:00']);
    $insert('#__alfa_taxes_en_gb', ['id_tax' => $id, 'name' => $english]);
    $insert('#__alfa_taxes_el_gr', ['id_tax' => $id, 'name' => $greek]);
    // French was published once, and its names were written then.
    $insert('#__alfa_taxes_fr_fr', ['id_tax' => $id, 'name' => 'TVA ' . $rate]);

    foreach ($scopeColumns as $scopeTable => $column) {
        $insert($scopeTable, ['tax_id' => $id, $column => 5]);
    }
}

// An order taxed by 801 at its time: the line, the shipment, a contribution, the invoice's line and its rate summary.
$insert('#__alfa_order_items', ['id' => 901, 'id_order' => 900, 'id_item' => 5, 'id_shipment_method' => 1, 'name' => 'Lamp',
    'tax_name' => 'VAT 24%', 'tax_rate' => '24.000']);
$insert('#__alfa_order_shipments', ['id' => 902, 'id_order' => 900, 'id_shipment_method' => 1, 'id_currency' => 1, 'added' => '2026-12-14 10:00:00',
    'shipping_tax_rate' => '24.000', 'shipping_tax_chain' => '[{"rate":"24","name":"VAT 24%"}]', 'shipping_tax_parts' => '[]']);
$insert('#__alfa_order_contributions', ['id' => 903, 'id_order' => 900, 'code' => 'signup_fee', 'name' => 'Sign-up fee',
    'tax_rate' => '24.000', 'tax_amount' => '1.20000000', 'created' => '2026-12-14 10:00:00']);
$insert('#__alfa_documents', ['id' => 904, 'doc_type' => 'core.invoice', 'status' => 1, 'id_order' => 900, 'id_currency' => 1]);
$insert('#__alfa_document_items', ['id' => 905, 'id_document' => 904, 'name' => 'Lamp', 'tax_name' => 'VAT 24%', 'tax_rate' => '24.000']);
$insert('#__alfa_document_taxes', ['id' => 906, 'id_document' => 904, 'tax_rate' => '24.000', 'base_tax_excl' => '10.00000000', 'tax_amount' => '2.40000000']);

$rows = static fn (string $table, string $column, int $id): array => $db->setQuery(
    'SELECT * FROM ' . $db->quoteName($table) . ' WHERE ' . $db->quoteName($column) . ' = ' . $id,
)->loadAssocList() ?: [];

/** What names the tax, table by table: the tax's row, its names, and every column that names a tax's id. */
$namesOf = static function (int $id) use ($rows, $taxColumns, $taxNameTables): array {
    $held = ['#__alfa_taxes' => \count($rows('#__alfa_taxes', 'id', $id))];

    foreach ($taxNameTables as $nameTable) {
        $held[$nameTable] = \count($rows($nameTable, 'id_tax', $id));
    }

    foreach ($taxColumns as [$table, $column]) {
        $held[$table] = \count($rows($table, $column, $id));
    }

    return $held;
};

$orderRows = static fn (): string => json_encode([
    $rows('#__alfa_order_items', 'id_order', 900), $rows('#__alfa_order_shipments', 'id_order', 900),
    $rows('#__alfa_order_contributions', 'id_order', 900), $rows('#__alfa_documents', 'id_order', 900),
    $rows('#__alfa_document_items', 'id_document', 904), $rows('#__alfa_document_taxes', 'id_document', 904),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$every = static fn (int $count): array => array_fill_keys(array_keys($namesOf(801)), $count);
$check('the run\'s two taxes before: each has its row, its two names and a row in each table that names a tax', [$namesOf(801), $namesOf(802)], [$every(1), $every(1)]);
$ordersBefore = $orderRows();

$taxModel = static fn () => $factory->createModel('Tax', 'Administrator', ['ignore_request' => true]);

// [TD3] The payment fees' links out of reach: the delete's last step fails.
$away = static fn (string $from, string $to) => $db->setQuery('ALTER TABLE ' . $db->quoteName($from) . ' RENAME TO ' . $db->quoteName($to))->execute();
$away('#__alfa_payment_fee_taxes', '#__alfa_payment_fee_taxes_away');
$refused = '';

try {
    $pks = [801];
    $deleted = $taxModel()->delete($pks);
    $refused = $deleted ? 'deleted' : 'refused without an exception';
} catch (\Throwable $failure) {
    $refused = 'refused';
}

$away('#__alfa_payment_fee_taxes_away', '#__alfa_payment_fee_taxes');
$check('[TD3] ★ a delete that fails at its last step is refused', $refused, 'refused');
$check('[TD3] ★ and leaves every row where it was: the tax, its two names, its scope and its links', $namesOf(801), $every(1));
$check('[TD3] no transaction is left open', \Alfa\Component\Alfa\Administrator\Helper\TransactionState::isOpen(db: \Alfa\Component\Alfa\Administrator\Helper\TransactionState::driver($db)), false);

// [TD1] The same delete, every table reached.
$pks = [801];
$deleted = $taxModel()->delete($pks);
$check('[TD1] ★ reached again, the same delete goes', $deleted, true);
$check('[TD1] ★ no row of the tax is left in any table that names a tax', $namesOf(801), $every(0));
$check('[TD1] ★ the other tax keeps every row of its own', $namesOf(802), $every(1));

// [TD2] The order taxed by the deleted tax keeps what it was taxed with.
$check('[TD2] ★ the order\'s line, shipment, contribution and invoice, as they were, byte for byte', $orderRows(), $ordersBefore);
$check('[TD2] ★ the line and the invoice line still say VAT 24% at 24.000, the shipment\'s chain names it', [
    (string) $rows('#__alfa_order_items', 'id', 901)[0]['tax_name'], (float) $rows('#__alfa_order_items', 'id', 901)[0]['tax_rate'],
    (string) $rows('#__alfa_document_items', 'id', 905)[0]['tax_name'],
    json_decode((string) $rows('#__alfa_order_shipments', 'id', 902)[0]['shipping_tax_chain'], true),
], ['VAT 24%', 24.0, 'VAT 24%', [['rate' => '24', 'name' => 'VAT 24%']]]);

echo "\ntax delete: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
