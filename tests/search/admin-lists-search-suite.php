<?php

/**
 * THE ADMIN LISTS SEARCH BY KEYS: NO LIST OF A TABLE THAT GROWS SCANS EVERY ROW WITH A LEADING WILDCARD.
 *
 *   AL1  ★ products: found by a word of the name anywhere in it, by the beginning of a word, by the SKU's beginning and
 *        by a variant's SKU, through the shop's search index; an unpublished product too; id:N by its key; the list's
 *        query holds no leading wildcard;
 *   AL2  ★ orders: found by the number (123 and #123), the beginning of the reference, of the customer's e-mail, of the
 *        customer's name and of a later word of it (a surname written second), and by the account's name, username or
 *        e-mail; the list's query holds no leading wildcard; the columns it reads are keyed;
 *   AL3  ★ customers: found by the beginning of the account's name, username or e-mail; no leading wildcard;
 *   AL4  ★ documents: found by the number as counted, the beginning of the printed number, of the buyer's VAT number and
 *        of the buyer's name; no leading wildcard; the columns it reads are keyed;
 *   AL5  ★ stock movements: found by the beginning of the product's SKU (the search index's code words), a variant's SKU
 *        and the source type; no leading wildcard;
 *   AL6  ★ the order's Table writes an order whose name the database splits (customer_name_rest): the save succeeds and
 *        the later words follow the name;
 *   AL7    every table holds exactly the rows it held, read on a second connection, but those the shop writes on
 *        its own meanwhile (harness BackgroundTables), and no table of the run is left; no row of the shop's changed
 *        and nothing was written outside this process's copies (ProcessSeam::untouched()).
 *
 * The account is a customer of the run's own (harness OwnShop), with its customer record: real rows, made before the
 * seal and removed after it, as the run's addresses are. Everything else is written in this process's copies of the
 * orders, the documents and the catalogue (harness HeldOrders), the work sealed (ProcessSeam::seal()): a statement that
 * would reach a table no copy holds is refused and named. Nothing is rolled back.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/search/admin-lists-search-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', \dirname(__DIR__, 5));

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Search\LanguageTag;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndexProjection;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadIdentity(new User(0));

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldOrders.php';
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n";
};

echo "The admin lists search by keys\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
$languages = WordIndex::languages();
$default = LanguageTag::normalize(MultilingualHelper::getDefaultLanguageTag());

/**
 * The ids a list finds for a search: the model's own list query (its search included), read for its ids, and whether
 * that query holds a leading wildcard.
 *
 * @return array{ids: int[], wildcard: bool}
 */
$listed = static function (string $model, string $search) use ($factory, $db): array {
    $list = $factory->createModel($model, 'Administrator', ['ignore_request' => true]);
    $list->getState('list.ordering');
    $list->setState('filter.search', $search);
    $method = new \ReflectionMethod($list, 'getListQuery');
    $query = $method->invoke($list);
    $sql = (string) $query;
    $query->clear('select')->clear('order')->select('DISTINCT ' . $db->quoteName('a.id'));
    $ids = array_map('intval', $db->setQuery($query)->loadColumn() ?: []);
    sort($ids);

    return ['ids' => $ids, 'wildcard' => (bool) preg_match("/LIKE\\s+'%/i", $sql)];
};

/** Whether a table has a key whose first column is the one named. */
$keyed = static function (string $table, string $column) use ($db, $p): bool {
    foreach ($db->setQuery("SHOW KEYS FROM `{$p}{$table}`")->loadAssocList() ?: [] as $key) {
        if ((int) $key['Seq_in_index'] === 1 && $key['Column_name'] === $column) {
            return true;
        }
    }

    return false;
};

// The account, a customer of the run's own, and its customer record: real rows, made before the seal.
$account = OwnShop::customer($db, 'qu' . $run);
$accountRow = $db->setQuery("SELECT name, username, email FROM `{$p}users` WHERE id = {$account}")->loadAssoc();
$customerRow = (object) ['id_user' => $account, 'note' => ''];
$db->insertObject('#__alfa_users', $customerRow, 'id');
$customer = (int) $customerRow->id;

// The orders, the documents and the catalogue in this process's copies; then the seal.
HeldOrders::engage($db);
ProcessSeam::seal();

try {
    $state = WordIndex::advance();
    $build = $state['build'];

    // AL1
    echo "AL1 products\n";
    $item = static function (string $name, string $sku, int $state) use ($db, $p, $languages): int {
        $db->setQuery("INSERT INTO `{$p}alfa_items` (id_category_default, sku, gtin, mpn, state, modified, search_build) VALUES (0, " . $db->quote($sku) . ", '', '', {$state}, UTC_TIMESTAMP(), 0)")->execute();
        $id = (int) $db->insertid();

        foreach ($languages as $language) {
            $db->setQuery("INSERT INTO `{$p}alfa_items_{$language}` (id_item, name, alias) VALUES ({$id}, " . $db->quote($name) . ', ' . $db->quote(strtolower(str_replace(' ', '-', $name))) . ')')->execute();
        }

        return $id;
    };
    // The shirt's SKU begins with letters neither name holds: both names carry the word qs<run>, which a search for the
    // SKU's beginning would otherwise find in the draft's name too.
    $shirt = $item('Cotton Qs' . $run . ' Shirt', 'QC' . strtoupper($run) . '-1', 1);
    $draft = $item('Draft Qs' . $run, 'QD' . strtoupper($run), 0);
    $db->setQuery("INSERT INTO `{$p}alfa_item_combinations` (item_id, signature, sku, state) VALUES ({$shirt}, " . $db->quote('qs' . $run) . ', ' . $db->quote('QV' . strtoupper($run) . '-RED') . ', 1)')->execute();
    (new WordIndexProjection())->syncItems([$shirt, $draft]);
    WordIndex::forget();

    $found = $listed('Items', 'shirt qs' . $run);
    $check('AL1 ★ a word anywhere in the name, with another', $found['ids'], [$shirt]);
    $check('AL1 ★ the beginning of a word', \in_array($shirt, $listed('Items', substr('qs' . $run, 0, 7))['ids'], true), true);
    $check('AL1 ★ the SKU\'s beginning', $listed('Items', 'QC' . strtoupper($run))['ids'], [$shirt]);
    $check('AL1 ★ a variant\'s SKU', $listed('Items', 'qv' . $run . '-red')['ids'], [$shirt]);
    $check('AL1 ★ an unpublished product', $listed('Items', 'draft qs' . $run)['ids'], [$draft]);
    $check('AL1 ★ id:N', $listed('Items', 'id:' . $shirt)['ids'], [$shirt]);
    $check('AL1 ★ the list\'s query holds no leading wildcard', $found['wildcard'], false);

    // AL2
    echo "AL2 orders\n";
    $currency = (int) $db->setQuery("SELECT id FROM `{$p}alfa_currencies` ORDER BY id", 0, 1)->loadResult();
    // The account's name, username and e-mail begin with the run's word (OwnShop): their beginnings name it alone.
    $nameBegins = substr((string) $accountRow['name'], 0, (int) strpos((string) $accountRow['name'], 'qu' . $run) + 2 + \strlen($run));
    $usernameBegins = substr((string) $accountRow['username'], 0, (int) strpos((string) $accountRow['username'], 'qu' . $run) + 2 + \strlen($run));
    $emailBegins = substr((string) $accountRow['email'], 0, (int) strpos((string) $accountRow['email'], '@') + 3);
    $order = static function (string $reference, ?int $userId, string $name, string $email) use ($db, $p, $currency): int {
        $db->setQuery(
            "INSERT INTO `{$p}alfa_orders` (reference, id_user, customer_name, customer_email, id_currency, created, modified) VALUES ("
            . $db->quote($reference) . ', ' . ($userId === null ? 'NULL' : $userId) . ', ' . $db->quote($name) . ', ' . $db->quote($email) . ", {$currency}, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
        )->execute();

        return (int) $db->insertid();
    };
    $guest = $order('QR' . strtoupper($run), null, 'Γιώργος Qp' . $run . 'πούλος', 'qg' . $run . '@example.test');
    $member = $order('QM' . strtoupper($run), $account, 'Snapshot Name', 'snapshot' . $run . '@example.test');

    $check('AL2 ★ the number', $listed('Orders', (string) $guest)['ids'], [$guest]);
    $check('AL2 ★ the number with #', $listed('Orders', '#' . $guest)['ids'], [$guest]);
    $check('AL2 ★ the beginning of the reference', $listed('Orders', 'QR' . strtoupper($run))['ids'], [$guest]);
    $check('AL2 ★ the beginning of the customer\'s e-mail', $listed('Orders', 'qg' . $run)['ids'], [$guest]);
    $check('AL2 ★ the beginning of the customer\'s name', \in_array($guest, $listed('Orders', 'Γιώργος Qp' . $run)['ids'], true), true);
    $check('AL2 ★ a later word of the name: the surname, typed without its accent', $listed('Orders', 'qp' . $run . 'πουλ')['ids'], [$guest]);
    $check('AL2 ★ the account\'s name', $listed('Orders', $nameBegins)['ids'], [$member]);
    $check('AL2 ★ the account\'s username', $listed('Orders', $usernameBegins)['ids'], [$member]);
    $check('AL2 ★ the account\'s e-mail', $listed('Orders', $emailBegins)['ids'], [$member]);
    $check('AL2 ★ the list\'s query holds no leading wildcard', $listed('Orders', 'qp' . $run)['wildcard'], false);
    $check('AL2 ★ every column it reads is keyed', [
        $keyed('alfa_orders', 'reference'), $keyed('alfa_orders', 'customer_email'), $keyed('alfa_orders', 'customer_name'),
        $keyed('alfa_orders', 'customer_name_rest'), $keyed('alfa_orders', 'id_user'), $keyed('users', 'name'),
        $keyed('users', 'username'), $keyed('users', 'email'),
    ], array_fill(0, 8, true));

    // AL3
    echo "AL3 customers\n";
    $check('AL3 ★ the beginning of the account\'s name', $listed('Users', $nameBegins)['ids'], [$customer]);
    $check('AL3 ★ the beginning of the username', $listed('Users', $usernameBegins)['ids'], [$customer]);
    $check('AL3 ★ the beginning of the e-mail', $listed('Users', $emailBegins)['ids'], [$customer]);
    $check('AL3 ★ no leading wildcard', $listed('Users', $usernameBegins)['wildcard'], false);

    // AL4
    echo "AL4 documents\n";
    $number = 900000000 + (int) hexdec(substr($run, 0, 6)) % 90000000;
    $db->setQuery(
        "INSERT INTO `{$p}alfa_documents` (doc_type, status, id_order, id_currency, `number`, number_formatted, buyer_name, buyer_vat_number) VALUES ('invoice', 1, {$guest}, {$currency}, {$number}, "
        . $db->quote('QF-' . strtoupper($run) . '-' . $number) . ', ' . $db->quote('Qb' . $run . ' Buyer') . ', ' . $db->quote('EL' . $number) . ')',
    )->execute();
    $document = (int) $db->insertid();
    $check('AL4 ★ the number as counted', $listed('Documents', (string) $number)['ids'], [$document]);
    $check('AL4 ★ the beginning of the printed number', $listed('Documents', 'QF-' . strtoupper($run))['ids'], [$document]);
    $check('AL4 ★ the beginning of the buyer\'s VAT number', $listed('Documents', 'EL' . $number)['ids'], [$document]);
    $check('AL4 ★ the beginning of the buyer\'s name', $listed('Documents', 'Qb' . $run)['ids'], [$document]);
    $check('AL4 ★ no leading wildcard', $listed('Documents', 'Qb' . $run)['wildcard'], false);
    $check('AL4 ★ every column it reads is keyed', [
        $keyed('alfa_documents', 'number'), $keyed('alfa_documents', 'number_formatted'),
        $keyed('alfa_documents', 'buyer_vat_number'), $keyed('alfa_documents', 'buyer_name'),
    ], array_fill(0, 4, true));

    // AL5
    echo "AL5 stock movements\n";
    $combination = (int) $db->setQuery("SELECT id FROM `{$p}alfa_item_combinations` WHERE item_id = {$shirt}")->loadResult();
    // The product's own unit is combination 0, as the stock ledger writes it: the column is never NULL.
    $db->setQuery("INSERT INTO `{$p}alfa_inventory_movements` (item_id, combination_id, qty_change, source_type, source_id) VALUES ({$shirt}, 0, 1, " . $db->quote('qk' . $run) . ', 1)')->execute();
    $productMove = (int) $db->insertid();
    $db->setQuery("INSERT INTO `{$p}alfa_inventory_movements` (item_id, combination_id, qty_change, source_type, source_id) VALUES ({$shirt}, {$combination}, 1, 'adjustment', 1)")->execute();
    $variantMove = (int) $db->insertid();
    $check('AL5 ★ the product\'s SKU through the search index', $listed('Inventorymovements', 'QC' . strtoupper($run) . '-1')['ids'], [$productMove, $variantMove]);
    $check('AL5 ★ a variant\'s SKU', $listed('Inventorymovements', 'QV' . strtoupper($run))['ids'], [$variantMove]);
    $check('AL5 ★ the source type', $listed('Inventorymovements', 'qk' . $run)['ids'], [$productMove]);
    $check('AL5 ★ no leading wildcard', $listed('Inventorymovements', 'qk' . $run)['wildcard'], false);

    // AL6
    echo "AL6 the order's Table\n";
    $table = $factory->createTable('Order', 'Administrator');
    $table->load($guest);
    $table->customer_name = 'Νίκος Qz' . $run . 'ου';
    $stored = $table->store();
    $check('AL6 ★ the save succeeds with the column the database keeps', $stored, true);
    $check('AL6 ★ the later words follow the name', (string) $db->setQuery("SELECT customer_name_rest FROM `{$p}alfa_orders` WHERE id = {$guest}")->loadResult(), 'Qz' . $run . 'ου');
} catch (\Throwable $e) {
    $fail++;
    echo '  FAIL  the run stopped: ' . $e::class . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() . "\n";
} finally {
    ProcessSeam::unseal();
    WordIndex::forget();
    // The customer record goes before the census; the account goes with the run's users (OwnShop).
    $db->setQuery("DELETE FROM `{$p}alfa_users` WHERE id = {$customer}")->execute();
}

echo "AL7 the tables\n";
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'AL7');
$check('AL7 every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('AL7 no row of the shop\'s changed and nothing was written outside this process\'s copies', ProcessSeam::untouched(), []);

echo "\nadmin lists search: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
