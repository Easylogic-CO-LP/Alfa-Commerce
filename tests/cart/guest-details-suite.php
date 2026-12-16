<?php

/**
 * THE DETAILS A VISITOR WITHOUT AN ACCOUNT TYPED GO WITH THE CART, UNLESS AN ORDER, ANOTHER CART OR AN ACCOUNT USES
 * THEM.
 *
 *   [GD1] ★ a cart past its retention takes the details typed for it, in its own transaction: an order's stay, an
 *         account's stay, a second cart's stay until that cart goes; the invoice details as the delivery ones; a cart
 *         touched meanwhile keeps them, and a deletion rolled back gives them back.
 *   [GD2] ★ every other way a cart ends follows the same rule: its row deleted by hand or at placement, and a visitor's
 *         cart joined to the customer's own.
 *   [GD3] ★ the daily cleanup takes the details left behind before: none on its first run, which only writes down the
 *         newest record there is; a run a day later, in bites, those and none younger than a day; a second run nothing.
 *   [GD4] ★ an order deleted takes a guest's details with it, but not those another order names.
 *   [GD5] the cart's two keys for it are the same on a new shop, an updated one and one already on this release.
 *
 * The run is on tables of its own (harness IsolatedRun): SQLite in memory in the repository, the site's MySQL under a
 * prefix of its own on an installed copy; the component's tables from its install SQL, dropped at its end.
 *
 *   php tests/cart/guest-details-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/cart/guest-details-suite.php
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
$site = $installed ? $docroot . '/components/com_alfa' : $component . '/site';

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

echo "The details a visitor typed\n" . str_repeat('=', 70) . "\n";

$settings = ['secret' => 'guest-details-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none', 'lifetime' => 15,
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
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $site . '/src');
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';

use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartRepository;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\CartRetentionJob;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Sqlite\SqliteDriver;
use Joomla\DI\Container;
use Joomla\DI\ContainerResource;

$run = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zguest', settings: $settings);
$run->componentTables(installSql: $admin . '/sql/install.mysql.utf8.sql');
$db = $run->db;

if (!$db instanceof DatabaseDriver) {
    fwrite(STDERR, "The run's database is not one of Joomla's drivers.\n");
    exit(2);
}

$run->siteTables();

// In memory the shop works on the run's SQLite said once more in SQLite's words for what a cart's end writes: its
// choices, deleted through their lines in one statement of MySQL's, and the locks, which one connection needs none of.
if (!$run->onSite) {
    $shop = new class (['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => $db->getPrefix()]) extends SqliteDriver {
        public function replacePrefix($sql, $prefix = '#__')
        {
            return (string) preg_replace(
                ['/^DELETE f FROM (\S+) AS `f` INNER JOIN (\S+) AS `ci` ON `ci`.`id` = `f`.`id_cart_item` WHERE `ci`.`id_cart` = (\d+)$/', '/^UPDATE IGNORE /', '/\s+(FOR UPDATE|LOCK IN SHARE MODE)$/'],
                ['DELETE FROM $1 WHERE `id_cart_item` IN (SELECT `id` FROM $2 WHERE `id_cart` = $3)', 'UPDATE OR IGNORE ', ''],
                trim((string) parent::replacePrefix($sql, $prefix)),
            );
        }
    };
    (new ReflectionProperty(DatabaseDriver::class, 'connection'))->setValue($shop, $db->getConnection());
    $db = $shop;
    $container = Factory::getContainer();
    $resources = new ReflectionProperty(Container::class, 'resources');
    $resources->setValue($container, [DatabaseInterface::class => new ContainerResource($container, $db, ContainerResource::SHARE | ContainerResource::PROTECT)] + $resources->getValue($container));
}

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
Factory::$application = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);

$at = static fn (int $days): string => gmdate('Y-m-d H:i:s', time() - $days * 86400);
$insert = static function (string $table, array $row) use ($db): int {
    $object = (object) $row;
    $db->insertObject('#__' . $table, $object, 'id');

    return (int) $object->id;
};
$details = static fn (string $name, int $userId = 0): int => $insert('alfa_user_info', ['id_user' => $userId, 'name' => $name]);
$cart = static function (int $delivery, int $invoice, int $daysQuiet, int $customer = 0) use ($insert, $at): int {
    $id = $insert('alfa_cart', ['id_user_info_delivery' => $delivery, 'id_user_info_invoice' => $invoice, 'id_currency' => 1, 'id_customer' => $customer, 'added' => $at($daysQuiet), 'updated' => $at($daysQuiet), 'recognize_key' => hash('sha256', 'guest-details-suite-' . $delivery . '-' . $daysQuiet . '-' . random_int(1, PHP_INT_MAX))]);
    $line = $insert('alfa_cart_items', ['id_cart' => $id, 'id_item' => 7, 'quantity' => 1]);
    $insert('alfa_cart_item_fields', ['id_cart_item' => $line, 'id_item_field' => 1, 'payload' => '{}']);

    return $id;
};
$order = static fn (int $delivery, int $invoice): int => $insert('alfa_orders', ['id_currency' => 1, 'currency_scale' => 2, 'id_order_status' => 1, 'id_address_delivery' => $delivery, 'id_address_invoice' => $invoice, 'created' => $at(200), 'modified' => $at(200)]);
// Who is still there, by name.
$left = static fn (): array => $db->setQuery('SELECT `name` FROM `#__alfa_user_info` ORDER BY `id`')->loadColumn() ?: [];
$clean = static function () use ($db): void {
    foreach (['alfa_user_info', 'alfa_cart', 'alfa_cart_items', 'alfa_cart_item_fields', 'alfa_orders', 'alfa_tasks'] as $table) {
        $db->setQuery('DELETE FROM `#__' . $table . '`')->execute();
    }
};
$repository = new CartRepository($db);
$stopped = static function (string $arm, Throwable $e) use (&$fail): void {
    $fail++;
    echo "  FAIL  [{$arm}] stopped: " . $e::class . ': ' . $e->getMessage() . ($e->getPrevious() !== null ? ' / ' . $e->getPrevious()->getMessage() : '') . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
};

// ── GD1 ─────────────────────────────────────────────────────────────
echo "GD1 a cart past its retention\n";

try {
    $clean();
    $typed = [$details('typed'), $details('typed invoice')];
    $ordered = [$details('ordered'), $details('ordered invoice')];
    $account = $details('account', 42);
    $shared = $details('shared');
    $order(delivery: $ordered[0], invoice: 0);
    $order(delivery: 0, invoice: $ordered[1]);
    $gone = $cart($typed[0], $typed[1], 100);
    $withOrder = $cart($ordered[0], $ordered[1], 100);
    $withAccount = $cart($account, $account, 100);
    $first = $cart($shared, $shared, 100);
    $second = $cart($details('second'), $shared, 100);
    $since = $at(90);

    $db->transactionStart(true);
    $taken = $repository->purgeCart($gone, $since);
    $inside = $left();
    TransactionState::rollBackLevel(db: $db);
    $check('[GD1] ★ in the cart\'s own transaction: gone with it, and back with it when it is rolled back', [$taken, \in_array('typed', $inside, true), \in_array('typed', $left(), true)], [true, false, true]);

    $check('[GD1] ★ the details typed for the cart go, for the delivery and for the invoice', [$repository->purgeCart($gone, $since), $left()], [true, ['ordered', 'ordered invoice', 'account', 'shared', 'second']]);
    $check('[GD1] ★ details an order names stay, and so do an account\'s', [$repository->purgeCart($withOrder, $since), $repository->purgeCart($withAccount, $since), $left()], [true, true, ['ordered', 'ordered invoice', 'account', 'shared', 'second']]);
    $afterFirst = [$repository->purgeCart($first, $since), $left()];
    $check('[GD1] ★ details a second cart uses stay until that cart goes', [$afterFirst, $repository->purgeCart($second, $since), $left()], [
        [true, ['ordered', 'ordered invoice', 'account', 'shared', 'second']], true, ['ordered', 'ordered invoice', 'account'],
    ]);
    $busy = $cart($details('busy'), 0, 10);
    $check('[GD1] ★ a cart touched since keeps its details; asked again for a cart that is gone, nothing more goes', [$repository->purgeCart($busy, $since), $repository->purgeCart($gone, $since), \in_array('busy', $left(), true)], [false, false, true]);
} catch (Throwable $e) {
    $stopped('GD1', $e);
}

// ── GD2 ─────────────────────────────────────────────────────────────
echo "GD2 the other ends of a cart\n";

try {
    $clean();
    $placed = $details('placed');
    $order(delivery: $placed, invoice: $placed);
    $deleted = $cart($details('deleted'), $placed, 0);
    $joined = $cart($details('joined'), 0, 0);
    $mine = $cart($details('mine', 42), 0, 0, 42);
    $repository->deleteCart($deleted);
    $afterDelete = $left();
    $repository->mergeCartInto($joined, $mine);
    $check('[GD2] ★ deleted by itself, and joined to the customer\'s own cart: what was typed for it goes, the order\'s and the customer\'s stay', [$afterDelete, $left()], [['placed', 'joined', 'mine'], ['placed', 'mine']]);
} catch (Throwable $e) {
    $stopped('GD2', $e);
}

// ── GD3 ─────────────────────────────────────────────────────────────
echo "GD3 the daily cleanup\n";

try {
    $clean();
    $job = new CartRetentionJob();
    // One run to its end in bites of two; its result is kept in the queue's table, as a finished run's is, so long ago.
    $cleanup = static function (int $hoursAgo = 0) use ($job, $db, $at): array {
        $run = new JobRun(id: 0, handler: CartRetentionJob::NAME, scopeKey: CartRetentionJob::NAME, payload: [], checkpoint: null, doneUnits: 0, totalUnits: 0, trigger: 'suite');
        $bites = 0;

        do {
            $total = $job->total($run);
            $chunk = $job->chunk($run, 2);
            $run = $run->at(checkpoint: $chunk->checkpoint, doneUnits: $run->doneUnits + $chunk->units, totalUnits: $total);
            $bites++;
        } while (!$chunk->finished && $bites < 100);

        $result = json_decode((string) $chunk->result, true);

        // Written down as that run would have: a run of earlier says it wrote its note then.
        if ($hoursAgo > 0 && $result['seen']['at'] > gmdate('Y-m-d H:i:s', time() - 60)) {
            $result['seen']['at'] = gmdate('Y-m-d H:i:s', time() - $hoursAgo * 3600);
        }

        $row = (object) ['type' => 'job', 'payload' => '{}', 'run_after' => $at(0), 'created_at' => $at(0), 'updated_at' => $at(0), 'handler' => CartRetentionJob::NAME, 'state' => 'done', 'scope_key' => CartRetentionJob::NAME, 'result' => json_encode($result)];
        $db->insertObject('#__alfa_tasks', $row, 'id');

        return [(int) $result['purged'], (int) $result['details'], $bites, $run->totalUnits];
    };
    $kept = $details('ordered');
    $order(delivery: $kept, invoice: $kept);
    $inCart = $details('in a cart');
    $cart($inCart, 0, 1);

    foreach (range(1, 5) as $n) {
        $details('left ' . $n);
    }

    $details('account', 42);
    $firstRun = $cleanup(hoursAgo: 23);
    $tooSoon = $cleanup();
    $check('[GD3] ★ the first run deletes none and writes down the newest; a run 23 hours later neither', [$firstRun[1], $tooSoon[1], \count($left())], [0, 0, 8]);

    // The note an hour older, as a day's run finds it, and details typed since.
    $db->setQuery('DELETE FROM `#__alfa_tasks`')->execute();
    $cleanup(hoursAgo: 25);
    $details('typed today');
    $daily = $cleanup();
    $check('[GD3] ★ a day later, in bites: the ones left behind, none typed since, none used', [$daily[1], $daily[2] > 2, $daily[3], $left()], [5, true, 5, ['ordered', 'in a cart', 'account', 'typed today']]);
    $again = $cleanup();
    $check('[GD3] ★ a second run deletes nothing', [$again[1], $left()], [0, ['ordered', 'in a cart', 'account', 'typed today']]);

    // The next day the ones typed since are a day old, and the cart of the first one is long past its window.
    $db->setQuery('DELETE FROM `#__alfa_tasks`')->execute();
    $cleanup(hoursAgo: 25);
    $db->setQuery('UPDATE `#__alfa_cart` SET `updated` = ' . $db->quote($at(100)))->execute();
    $check('[GD3] ★ and the day after, those with no cart or order since; a cart past its window takes its own', [$cleanup(), $left()], [[1, 1, 2, 2], ['ordered', 'account']]);
} catch (Throwable $e) {
    $stopped('GD3', $e);
}

// ── GD4 ─────────────────────────────────────────────────────────────
echo "GD4 an order deleted\n";

try {
    $clean();
    $renewed = $details('renewed');
    $own = $details('own');
    $origin = $order(delivery: $renewed, invoice: $own);
    $order(delivery: $renewed, invoice: 0);
    $model = (new ReflectionClass(OrderModel::class))->newInstanceWithoutConstructor();
    $model->setDatabase($db);
    (new ReflectionMethod(OrderModel::class, 'deleteRelatedData'))->invoke($model, [$origin]);
    $check('[GD4] ★ the details only it names go; those its renewal names stay', $left(), ['renewed']);
} catch (Throwable $e) {
    $stopped('GD4', $e);
}

// ── GD5 ─────────────────────────────────────────────────────────────
echo "GD5 the keys\n";

if (!class_exists('com_alfaInstallerScript', false)) {
    require_once $installed ? $admin . '/script.php' : $component . '/script.php';
}

preg_match('/CREATE TABLE IF NOT EXISTS `#__alfa_cart` \((.*?)\n\) ENGINE/s', (string) file_get_contents($admin . '/sql/install.mysql.utf8.sql'), $create);
$updates = implode("\n", array_map(static fn (string $file): string => (string) file_get_contents($file), glob($admin . '/sql/updates/mysql/*.sql') ?: []));
$keys = (new ReflectionClassConstant('com_alfaInstallerScript', 'NEW_KEYS'))->getValue()['#__alfa_cart'] ?? [];
$check('[GD5] the install SQL, the update and the installer state the same two keys', [
    array_keys($keys), array_map(static fn (string $key): bool => str_contains($create[1] ?? '', '  ' . $key), array_values($keys)),
    array_map(static fn (string $key): bool => str_contains($updates, 'ALTER TABLE `#__alfa_cart` ADD ' . $key . ' /** CAN FAIL **/;'), array_values($keys)),
], [['idx_user_info_delivery', 'idx_user_info_invoice'], [true, true], [true, true]]);

echo str_repeat('-', 70) . "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
