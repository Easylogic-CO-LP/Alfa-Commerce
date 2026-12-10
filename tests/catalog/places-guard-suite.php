<?php

/**
 * A PLACE AN ORDER OR A CUSTOMER'S ADDRESS USES IS NOT DELETED, AND THE PLACE FORM OFFERS ONLY WHAT IT KEEPS.
 *
 * An address (#__alfa_user_info) holds a place in the column of each checkout field of the place type; an order holds
 * one only through its delivery and invoice addresses, a cart only through its own (AddressPlaces). The places' delete
 * refuses a set while an address holds a place of it, naming each such place with how many orders and customer
 * addresses use it and saying to unpublish it instead; it reads the addresses on the place columns' keys and the orders
 * on their address keys, inside its transaction. The place form keeps no description and no modified date: the places
 * table has neither column.
 *
 *   [PG1] ★ the counts: a place two orders use through two addresses (one order's delivery and invoice both there,
 *         the other's twice the same address) is used by 2 orders and 2 customer addresses; a place only a saved
 *         address uses, by no order and 1 address; an unused place by nothing. Each is read in a transaction of the
 *         arm's own over the run's tables, committed, as the guard reads inside the delete's (it refuses a read
 *         outside one).
 *   [PG2] ★ a place orders use is not deleted: the refusal names it with its orders and addresses and says to
 *         unpublish it instead; the place, its addresses and the orders stay as they were.
 *   [PG3] ★ a place only a customer's saved address uses is not deleted: the refusal counts its address and says
 *         nothing of orders.
 *   [PG4] ★ an unused place is deleted.
 *   [PG5] ★ a selection of a used place and an unused one deletes neither; the refusal names the used one only.
 *   [PG6] a user who may not delete places is told so, never the counts.
 *   [PG7] ★ every read is on a key: each place column of the addresses has a key that starts with it, and every
 *         statement the guard runs on the addresses and the orders can use a key of the column it narrows by (EXPLAIN);
 *         the decision is one probe a column, locked.
 *   [PG8] ★ the place form saves only columns of the places table, and its name per language in the language tables:
 *         no description, no modified date; the edit screen draws the place's fields and neither of those.
 *   [PG9] a place field's new column gets its key when the field is saved, the installation keys every place column
 *         that has none, and a new shop's country column has its key from the install SQL (the code that does it,
 *         read).
 *   [PG10] ★ a place that is the last one of a shipping method is not deleted: no address holds it, and the refusal
 *         names the method, which keeps its place (scope-guard's [SG5] until it could run here).
 *   [T1]  every table of the shop holds exactly the rows it held, read on a second connection under the site's prefix,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables); no statement of the run named a
 *         table outside its prefix (IsolatedRun::refused()).
 *
 * THE RUN. The delete's guard reads the addresses under a lock (AddressPlaces::holdersOf()), as the shop runs it, so
 * the suite runs whole on tables of its own (harness IsolatedRun): every table an order reaches under the run's
 * prefix, the configuration with the shop's rows (the places, the checkout form's fields, the currencies, the
 * permissions), the accounts, the addresses, the orders and the payment and shipping methods empty; Joomla's other
 * tables empty. A statement that names a table outside the run's prefix is refused and counted. The tables are dropped
 * when the run ends.
 *
 * Fixtures, all the run's own, in the run's tables: trashed places; customer addresses holding them in the first place
 * column of the addresses; trashed orders pointing at those addresses; a shipping method whose only place is one of
 * them ([PG10]); the Super User the deletes act as (OwnShop). The run's drop takes them all with its tables, the one
 * end there is: on a run OwnShop queues no end of its own.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/places-guard-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/DebugMonitorOff.php';
\DebugMonitorOff::apply();

use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ScopeDeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Place\AddressPlaces;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\QueryMonitorInterface;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database: every table an order reaches under a prefix of its own, the
// configuration with the shop's rows and people's and orders' data empty, Joomla's other tables empty (harness
// IsolatedRun). The session's row, if any, is the run's own, dropped with its tables. The shop's tables are read once
// more, on a connection of their own under the site's prefix, for [T1].
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zpgd', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$app->loadDocument();

// The place's edit screen renders here as a page draws it, asking the application for its template; a suite runs from
// the site docroot, where the administrator's template is not among the installed templates, so an installed one is
// pinned, as the suites that draw the administrator's layouts do.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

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
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
}

/** Every statement a block of code sends, as the server receives it. */
final class PlacesGuardStatements implements QueryMonitorInterface
{
    /** @var string[] */
    public array $sent = [];

    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        $this->sent[] = $sql;
    }

    public function stopQuery(): void
    {
    }
}

echo "A place an order or a customer's address uses is not deleted\n", str_repeat('=', 70), "\n";

/** Every table of the shop's, counted on the second connection under the site's prefix. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);

$before = $census();
// The Super User the deletes act as, in the run's tables.
$runSuperUser = OwnShop::superUser($db, 'places-guard');
$run = bin2hex(random_bytes(3));
$columns = AddressPlaces::columns(db: $db);
$column = (string) ($columns[0] ?? 'country');

/** A trashed country of this run's own, named in the language the refusal is read in: the list deletes from the trash. */
$place = static function (string $label) use ($db, $run): array {
    $name = 'ALFA PG place ' . $label . ' ' . $run;
    $row = (object) ['code2' => 'ZZ', 'code3' => 'ZZZ', 'parent_id' => 0, 'state' => -2, 'currency_id' => 0, 'ordering' => 0];
    $db->insertObject('#__alfa_places', $row, 'id');
    $named = (object) ['id_place' => (int) $row->id, 'name' => $name];
    $db->insertObject('#__alfa_places_' . \Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper::getCurrentLanguageTag(), $named);

    return [(int) $row->id, '#' . (int) $row->id . ' ' . $name];
};

/** A customer's address of this run's own holding a place. */
$address = static function (int $placeId) use ($db, $run, $column): int {
    $row = (object) ['id_user' => 0, 'name' => 'ALFA PG customer ' . $run, $column => $placeId];
    $db->insertObject('#__alfa_user_info', $row, 'id');

    return (int) $row->id;
};

// [PG1]'s places, and the addresses that hold them.
[$ordered, $orderedLabel] = $place('ordered');
$delivery = $address($ordered);
$invoice = $address($ordered);
[$saved, $savedLabel] = $place('saved address');
$savedAddress = $address($saved);
[$free, ] = $place('free');

try {
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $now = gmdate('Y-m-d H:i:s');
    $operatorId = $runSuperUser;
    check('fixture: an operator to delete as', $operatorId > 0, true);
    $app->loadIdentity(new User($operatorId));

    check('fixture: the addresses have a place column (the country field\'s, or another place field\'s)', $columns !== [], true);
    $currencyId = (int) $db->setQuery("SELECT MIN(id) FROM `{$p}alfa_currencies`")->loadResult();

    /** A trashed order of this run's own with its delivery and invoice addresses. */
    $order = static function (int $delivery, int $invoice) use ($db, $now, $currencyId, $run): int {
        $row = (object) [
            'customer_name' => 'ALFA PG order ' . $run, 'customer_is_guest' => 1, 'source' => 'admin', 'state' => -2,
            'id_currency' => $currencyId, 'id_address_delivery' => $delivery, 'id_address_invoice' => $invoice, 'created' => $now, 'modified' => $now,
        ];
        $db->insertObject('#__alfa_orders', $row, 'id');

        return (int) $row->id;
    };

    $exists = static fn (string $table, int $id): bool => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}{$table}` WHERE id = {$id}")->loadResult() === 1;

    /** A delete through the places' model: whether it was done, and the refusal as text (the REST answer) and as HTML. */
    $delete = static function (array $ids) use ($app, $factory): array {
        $model = $factory->createModel('Place', 'Administrator', ['ignore_request' => true]);
        $pks = $ids;
        $done = (bool) $model->delete($pks);
        $error = $model->getError(null, false);
        $app->getMessageQueue(true);

        return [
            'done' => $done,
            'refused' => $error instanceof DeleteRefusedException,
            'scope' => $error instanceof ScopeDeleteRefusedException,
            'plain' => $error instanceof DeleteRefusedException ? $error->plain : (\is_string($error) ? $error : ''),
            'html' => $error instanceof DeleteRefusedException ? $error->getMessage() : '',
        ];
    };

    /** The refusal the places' delete owes: per place [label, orders, addresses]. */
    $refusal = static function (array $used): string {
        $sentences = [];

        foreach ($used as [$label, $orders, $addresses]) {
            $addressWords = Text::plural('COM_ALFA_PLACE_USED_ADDRESSES', $addresses);
            $sentences[] = $orders > 0
                ? Text::sprintf('COM_ALFA_PLACE_DELETE_USED_ORDERS', $label, Text::plural('COM_ALFA_PLACE_USED_ORDERS', $orders), $addressWords)
                : Text::sprintf('COM_ALFA_PLACE_DELETE_USED_ADDRESSES', $label, $addressWords);
        }

        return Text::sprintf('COM_ALFA_PLACE_DELETE_IN_USE', implode(' ', $sentences));
    };

    $language = $app->getLanguage();
    check('the refusal\'s language keys are there',
        array_values(array_filter(
            ['COM_ALFA_PLACE_DELETE_IN_USE', 'COM_ALFA_PLACE_DELETE_USED_ORDERS', 'COM_ALFA_PLACE_DELETE_USED_ADDRESSES', 'COM_ALFA_PLACE_USED_ORDERS_1',
                'COM_ALFA_PLACE_USED_ORDERS_MORE', 'COM_ALFA_PLACE_USED_ADDRESSES_1', 'COM_ALFA_PLACE_USED_ADDRESSES_MORE'],
            static fn (string $key): bool => !$language->hasKey($key),
        )),
        []);

    // [PG8] the place form.
    $xml = simplexml_load_string(SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/forms/place.xml'));
    $placeColumns = array_change_key_case($db->getTableColumns('#__alfa_places'));
    $notColumns = [];

    foreach ($xml->xpath('//field') ?: [] as $field) {
        // A note draws text, an unset field is never saved, and a translated field (the name) lives in the language tables.
        if (\in_array(strtolower((string) $field['type']), ['note', 'spacer'], true) || (string) $field['filter'] === 'unset' || (string) $field['multilingual_table'] !== '') {
            continue;
        }

        if (!isset($placeColumns[strtolower((string) $field['name'])])) {
            $notColumns[] = (string) $field['name'];
        }
    }

    check('[PG8] ★ every field the place form saves is a column of the places table (no description, no modified date)', $notColumns, []);

    $model = $factory->createModel('Place', 'Administrator', ['ignore_request' => true]);
    $form = $model->getForm([], false);
    check('[PG8] the loaded form has neither field', [$form->getField('desc'), $form->getField('modified')], [false, false]);

    [$shown, ] = $place('shown');
    $input = $app->getInput();
    $input->set('id', $shown);
    $input->set('layout', 'edit');
    $html = '';

    try {
        $app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');
        $view = $factory->createView('Place', 'Administrator', 'Html', ['base_path' => JPATH_COMPONENT_ADMINISTRATOR]);
        $view->setModel($factory->createModel('Place', 'Administrator', ['ignore_request' => false]), true);
        $view->setDocument($app->getDocument());
        $view->setLayout('edit');
        $html = (string) (function (): string {
            $this->initializeView();

            return (string) $this->loadTemplate();
        })->call($view);
    } catch (\Throwable $e) {
        $html = \get_class($e) . ': ' . $e->getMessage();
    } finally {
        $input->set('id', null);
        $input->set('layout', null);
    }

    check('[PG8] ★ the edit screen draws the place\'s fields, and no description editor and no modified date',
        [
            str_contains($html, 'id="jform_name_'), str_contains($html, 'id="jform_parent_id"'), str_contains($html, 'id="jform_code2"'),
            str_contains($html, 'id="jform_currency_id"'), str_contains($html, 'id="jform_state"'),
            (bool) preg_match('/name="jform\[desc\]"|id="jform_desc"/', $html), (bool) preg_match('/name="jform\[modified\]"|id="jform_modified"/', $html),
        ],
        [true, true, true, true, true, false, false]);

    if (!str_contains($html, 'id="jform_name_')) {
        echo '    the screen answered: ', substr(trim(strip_tags($html)), 0, 300), "\n";
    }

    // [PG6] no permission.
    $app->loadIdentity(new User(0));
    $guest = $delete([$saved]);
    $app->loadIdentity(new User($operatorId));
    check('[PG6] a user who may not delete places is told so, never the counts',
        [$guest['done'], $guest['plain'], $exists('alfa_places', $saved)], [false, Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'), true]);

    // [PG1] the counts: the run's orders on its addresses.
    $firstOrder = $order($delivery, $invoice);
    $secondOrder = $order($delivery, $delivery);

    // The guard reads the addresses inside the transaction that deletes the places, and refuses a read outside one: the
    // arm reads it in a transaction of its own over the run's tables, committed (it writes nothing).
    $inTransaction = static function (callable $read) use ($db): array {
        $db->transactionStart();

        try {
            return $read();
        } finally {
            $db->transactionCommit();
        }
    };
    $statements = new PlacesGuardStatements();
    $held = $inTransaction(static fn (): array => ProcessSeam::monitored($db, $statements, static fn (): array => AddressPlaces::holdersOf(db: $db, placeIds: [$free, $saved, $ordered])));

    check('[PG1] ★ the counts: 2 orders and 2 addresses for the ordered place, no order and 1 address for the saved one, nothing for the free one',
        $held,
        [$ordered => ['addresses' => 2, 'orders' => 2], $saved => ['addresses' => 1, 'orders' => 0]]);
    $freeStatements = new PlacesGuardStatements();
    $none = $inTransaction(static fn (): array => ProcessSeam::monitored($db, $freeStatements, static fn (): array => AddressPlaces::holdersOf(db: $db, placeIds: [$free])));

    $reads = static fn (array $sent): array => array_values(array_filter($sent, static fn (string $sql): bool => (bool) preg_match('/^\s*SELECT\b/i', $sql) && str_contains($sql, $p . 'alfa_user_info')));
    $probes = $reads($freeStatements->sent);
    check('[PG1] ★ an unused place: nothing, decided by one locked probe a place column and no count',
        [$none, \count($probes), \count(array_filter($probes, static fn (string $sql): bool => (bool) preg_match('/LIMIT 1 FOR UPDATE$/', trim($sql)))),
            \count(array_filter($freeStatements->sent, static fn (string $sql): bool => stripos($sql, 'COUNT(') !== false))],
        [[], \count($columns), \count($columns), 0]);

    // [PG2] a place orders use.
    $one = $delete([$ordered]);
    check('[PG2] ★ a place orders use is not deleted', [$one['done'], $one['refused'], $exists('alfa_places', $ordered)], [false, true, true]);
    check('[PG2] ★ the refusal names it with 2 orders and 2 customer addresses and says to unpublish it instead',
        $one['plain'], $refusal([[$orderedLabel, 2, 2]]));
    check('[PG2] the back office reads the same sentence, the place\'s name escaped', $one['html'], $refusal([[htmlspecialchars($orderedLabel, ENT_QUOTES, 'UTF-8'), 2, 2]]));
    check('[PG2] its addresses and orders stay as they were',
        [$exists('alfa_user_info', $delivery), $exists('alfa_user_info', $invoice), $exists('alfa_orders', $firstOrder), $exists('alfa_orders', $secondOrder),
            (int) $db->setQuery('SELECT ' . $db->quoteName($column) . " FROM `{$p}alfa_user_info` WHERE id = {$delivery}")->loadResult()],
        [true, true, true, true, $ordered]);

    // [PG3] a place only a saved address uses.
    $only = $delete([$saved]);
    check('[PG3] ★ a place only a customer\'s saved address uses is not deleted, and the refusal counts that address alone',
        [$only['done'], $only['refused'], $exists('alfa_places', $saved), $exists('alfa_user_info', $savedAddress), $only['plain']],
        [false, true, true, true, $refusal([[$savedLabel, 0, 1]])]);

    // [PG5] a used place and an unused one, together.
    [$spare, ] = $place('spare');
    $together = $delete([$spare, $saved]);
    check('[PG5] ★ a selection of a used place and an unused one deletes neither, and names the used one only',
        [$together['done'], $exists('alfa_places', $spare), $exists('alfa_places', $saved), $together['plain']],
        [false, true, true, $refusal([[$savedLabel, 0, 1]])]);

    // [PG4] an unused place.
    $gone = $delete([$free]);
    check('[PG4] ★ an unused place is deleted', [$gone['done'], $gone['refused'], $exists('alfa_places', $free)], [true, false, false]);

    // [PG7] the reads are on keys.
    $keys = [];

    foreach (['alfa_user_info', 'alfa_orders'] as $table) {
        foreach ($db->setQuery("SHOW KEYS FROM `{$p}{$table}`")->loadAssocList() ?: [] as $key) {
            if ((int) $key['Seq_in_index'] === 1) {
                $keys[$table][strtolower((string) $key['Column_name'])][] = (string) $key['Key_name'];
            }
        }
    }

    check('[PG7] ★ each place column of the addresses has a key that starts with it',
        array_values(array_filter($columns, static fn (string $name): bool => !isset($keys['alfa_user_info'][strtolower($name)]))), []);
    check('[PG7] the orders\' delivery and invoice address columns have theirs',
        [isset($keys['alfa_orders']['id_address_delivery']), isset($keys['alfa_orders']['id_address_invoice'])], [true, true]);

    // Each statement the guard sent: every access to the addresses or the orders may use a key of the column it narrows by.
    $unkeyed = [];
    $explained = 0;

    foreach ($reads($statements->sent) as $sql) {
        $explained++;

        foreach ($db->setQuery('EXPLAIN ' . preg_replace('/\s+FOR UPDATE\s*$/', '', trim($sql)))->loadAssocList() ?: [] as $step) {
            $table = (string) ($step['table'] ?? '');

            if ($table === '' || $table[0] === '<') {
                continue;
            }

            $usable = array_filter(explode(',', (string) ($step['possible_keys'] ?? '')));
            $wanted = $table === 'o' ? array_merge($keys['alfa_orders']['id_address_delivery'] ?? [], $keys['alfa_orders']['id_address_invoice'] ?? [])
                : array_merge(...array_map(static fn (string $name): array => $keys['alfa_user_info'][strtolower($name)] ?? [], $columns));

            if (array_intersect($usable, $wanted) === []) {
                $unkeyed[] = $table . ': ' . substr(trim($sql), 0, 120);
            }
        }
    }

    check('[PG7] ★ every statement the guard sent on the addresses and the orders can use a key (' . $explained . ' explained)', [$explained > 0, $unkeyed], [true, []]);

    // [PG10] the last place of a shipping method: a method of the run's own, named in every language table of the
    // methods, every other part of its scope the "every one" row.
    [$last, ] = $place('last');
    $method = (object) ['type' => 'standard', 'color' => '', 'bg_color' => '', 'params' => '{}', 'show_on_product' => 1, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0, 'state' => 1];
    $db->insertObject('#__alfa_shipments', $method, 'id');
    $shipment = (int) $method->id;
    $methodName = 'ALFA PG shipment one place ' . $run;

    foreach (['categories' => 'category_id', 'manufacturers' => 'manufacturer_id', 'places' => 'place_id', 'usergroups' => 'usergroup_id', 'users' => 'user_id'] as $part => $key) {
        $db->setQuery("INSERT INTO `{$p}alfa_shipment_{$part}` (shipment_id, {$key}) VALUES ({$shipment}, " . ($part === 'places' ? $last : 0) . ')')->execute();
    }

    foreach ($db->getTableList() as $table) {
        if (preg_match('/^' . preg_quote($p . 'alfa_shipments', '/') . '_[a-z]{2,3}_[a-z]{2,3}$/', (string) $table) === 1) {
            $named = (object) ['id_shipment' => $shipment, 'name' => $methodName];
            $db->insertObject((string) $table, $named);
        }
    }

    $lastOne = $delete([$last]);
    check('[PG10] ★ the last place of a shipping method is not deleted, and the refusal names the method, which keeps its place',
        [$lastOne['done'], $lastOne['scope'], str_contains($lastOne['plain'], $methodName), $exists('alfa_places', $last),
            array_map('intval', $db->setQuery("SELECT place_id FROM `{$p}alfa_shipment_places` WHERE shipment_id = {$shipment}")->loadColumn() ?: [])],
        [false, true, true, true, [$last]]);
} catch (\Throwable $e) {
    check('the fixtures and the readings', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(), 'readings');
} finally {
    $app->getMessageQueue(true);
    $app->loadIdentity(new User(0));
}

// [PG9] the keys of the place columns, where they are made.
$formfield = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Model/FormfieldModel.php');
$save = (string) strstr((string) strstr($formfield, '    public function save($data)'), '    private function takeColumnChange(): array', true);
$madeAt = strpos($save, '$change();');
$committedAt = strpos($save, 'TransactionState::commitLevel(db: $db);', (int) $madeAt);
$keyedAt = strpos($save, 'AddressPlaces::ensureKeys(db: $keys, table: $this->orderUserInfoTableName)', (int) $committedAt);
check('[PG9] a checkout field\'s save keys the place columns once the column it made or renamed is committed',
    [$madeAt !== false, $committedAt !== false, $keyedAt !== false], [true, true, true]);

$installer = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/script.php');
$keysAt = strpos($installer, '$this->addMissingKeys();' . "\n" . '        $this->keyPlaceColumns();');
$step = (string) strstr($installer, 'private function keyPlaceColumns(): void');
preg_match('/CREATE TABLE IF NOT EXISTS `#__alfa_user_info` \((.*?)\n\) ENGINE/s', SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/sql/install.mysql.utf8.sql'), $create);
check('[PG9] the installation keys every place column without a key, after the keys it adds; a new shop\'s country column has its key',
    [$keysAt !== false, str_contains($step, 'AddressPlaces::ensureKeys('), str_contains($create[1] ?? '', 'KEY `idx_country` (`country`)')], [true, true, true]);

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'T1');
check('[T1] every table of the shop holds exactly the rows it held (' . \count($before) . ' read on a second connection under the site\'s prefix), and none was made' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
check('[T1] no statement of the run named a table outside its prefix', IsolatedRun::refused(), []);

echo "\nplaces guard: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
