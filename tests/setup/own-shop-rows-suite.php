<?php

/**
 * A MAKER OF THE RUN'S USERS AND GROUPS NEVER WRITES THE SHOP'S OWN TABLES.
 *
 * OwnShop's makers (superUser(), customer(), account(), group()) write on a run of the suite's own tables (harness
 * IsolatedRun) or in this process's copies while it is sealed (harness ProcessSeam::sealed()). Anywhere else, a site
 * laid fresh for the run too, they refuse before they write, naming the suite (OwnShop, WHERE ITS ROWS ARE), so a
 * suite that makes a user where no grep looks still leaves no row in any site's tables.
 *
 *   [OR1] ★ with no run and no seal every maker refuses, the refusal naming the suite and the shop's own tables; a site
 *         laid fresh for the run is no third place (OwnShop reads no DisposableSite)
 *   [OR2] ★ a refused maker sends no statement at all
 *   [OR3] ★ (site only) holding copies but not sealed, a maker still refuses; under the seal the Super User, a group
 *         and an account in it are made in this process's copies, numbered from the run's range; the shop's users,
 *         groups and group links hold the rows they held, read on a connection of the census's own; the seal refused
 *         nothing
 *   [OR4] ★ on a run (site only, in a process of its own): the Super User is a row of the run's users table, and the
 *         shop's users table holds the rows it held
 *
 * [OR1] and [OR2] run anywhere, on a driver of the suite's own that never connects, under a prefix no site has.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/own-shop-rows-suite.php
 *   php tests/setup/own-shop-rows-suite.php joomla=<docroot>     (from the repository: [OR1] and [OR2] alone)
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
    $options[$name] = $value;
}

// On a site, run from its root; from the repository, joomla=<docroot> names the Joomla the classes are read from.
$onSite = !isset($options['joomla']) && is_file(getcwd() . '/configuration.php');
$docroot = $onSite ? getcwd() : rtrim((string) ($options['joomla'] ?? ''), '/');

if (!is_file($docroot . '/administrator/includes/defines.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

\define('_JEXEC', 1);

if ($onSite) {
    \define('JPATH_BASE', $docroot);
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['REQUEST_URI'] = '/administrator/index.php';
    $_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    require JPATH_BASE . '/includes/defines.php';
    require JPATH_BASE . '/includes/framework.php';
} else {
    \define('JPATH_BASE', $docroot . '/administrator');
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
}

$harness = \dirname(__DIR__) . '/harness';
require_once $harness . '/OwnShop.php';

use Joomla\CMS\Factory;
use Joomla\Database\Mysqli\MysqliDriver;

/** A driver of the suite's own that never connects: every statement it is given is recorded, and none runs. */
final class OwnShopRowsDriver extends MysqliDriver
{
    /** @var list<string> */
    public array $sent = [];

    public function connect()
    {
        throw new \RuntimeException('own-shop-rows: the suite\'s driver never connects');
    }

    public function setQuery($query, $offset = 0, $limit = 0)
    {
        $this->sent[] = (string) $query;

        throw new \RuntimeException('own-shop-rows: the suite\'s driver runs no statement');
    }
}

$pass = 0;
$fail = 0;
$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_SLASHES), "\n";
};

// ── a process of its own, on a run: [OR4]'s maker ───────────────────────────
if (($options['mode'] ?? '') === 'run') {
    require_once $harness . '/IsolatedRun.php';
    require_once $harness . '/BackgroundTables.php';
    $isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zownrows', settings: []);
    $isolated->heldOrders();
    $isolated->siteTables();
    $db = Factory::getContainer()->get('DatabaseDriver');
    $run = $db->getPrefix();
    $made = OwnShop::superUser($db, 'own-shop-rows');
    $second = BackgroundTables::second();
    echo json_encode([
        'made' => $made,
        'run' => $run !== (string) IsolatedRun::site(),
        'inRun' => (int) $second->setQuery('SELECT COUNT(*) FROM ' . $second->quoteName($run . 'users') . ' WHERE id = ' . $made)->loadResult(),
        'refused' => IsolatedRun::refused(),
    ]), "\n";
    exit(0);
}

echo "A maker of the run's users and groups never writes the shop's own tables\n", str_repeat('=', 70), "\n";

// ── [OR1] [OR2] ──────────────────────────────────────────────────────────────
$stand = new OwnShopRowsDriver(['prefix' => 'zq9_', 'database' => 'none']);
$suite = basename(__FILE__);
$refusal = static function (callable $make) use ($suite): string {
    try {
        $make();

        return 'made';
    } catch (\Throwable $e) {
        return $e instanceof \RuntimeException && str_contains($e->getMessage(), $suite) && str_contains($e->getMessage(), 'shop\'s own tables')
            ? 'refused, naming the suite' : \get_class($e) . ': ' . $e->getMessage();
    }
};
$check('[OR1] ★ with no run and no seal, every maker refuses, naming the suite and the shop\'s own tables', [
    $refusal(static fn () => OwnShop::superUser($stand, 'own-shop-rows')),
    $refusal(static fn () => OwnShop::customer($stand, 'own-shop-rows')),
    $refusal(static fn () => OwnShop::account($stand, 'own-shop-rows', [2])),
    $refusal(static fn () => OwnShop::group($stand, 'own-shop-rows')),
], array_fill(0, 4, 'refused, naming the suite'));
$check('[OR1] ★ a site laid fresh for the run is no third place: OwnShop reads no DisposableSite, so none of its rows is real',
    str_contains((string) file_get_contents($harness . '/OwnShop.php'), 'DisposableSite'), false);
$check('[OR2] ★ a refused maker sends no statement at all', $stand->sent, []);

if (!$onSite) {
    echo "  note [OR3] [OR4] run on a site only\n";
    echo "\nown shop rows: {$pass} passed, {$fail} failed\n";
    exit($fail === 0 ? 0 : 1);
}

// ── [OR3] under the seal ────────────────────────────────────────────────────
require_once $harness . '/ProcessSeam.php';
require_once $harness . '/BackgroundTables.php';
$container = Factory::getContainer();
// The command line's session, as every suite that makes Joomla's application boots it (build 87: the application asked
// for a session the container did not have).
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$oracle = BackgroundTables::second();
$shop = static fn (): array => array_map(
    static fn (string $table): int => (int) $oracle->setQuery('SELECT COUNT(*) FROM ' . $oracle->quoteName($p . $table))->loadResult(),
    ['users' => 'users', 'usergroups' => 'usergroups', 'user_usergroup_map' => 'user_usergroup_map'],
);
$before = $shop();

try {
    // The process holds a copy: not sealed yet, a maker refuses; sealed, whatever a maker writes lands in the copies.
    ProcessSeam::engage($db, 'alfa_meta');
    $check('[OR3] ★ holding copies but not sealed, a maker refuses, naming the suite', $refusal(static fn () => OwnShop::superUser($db, 'own-shop-rows')), 'refused, naming the suite');
    ProcessSeam::seal();
    $super = OwnShop::superUser($db, 'own-shop-rows');
    $group = OwnShop::group($db, 'own-shop-rows');
    $account = OwnShop::account($db, 'own-shop-rows', [$group]);
    $copy = static fn (string $sql): int => (int) $db->setQuery($sql)->loadResult();
    $check('[OR3] ★ under the seal the Super User, a group and an account in it are made in this process\'s copies, numbered from the run\'s range', [
        $copy("SELECT COUNT(*) FROM `{$p}users` WHERE id IN ({$super}, {$account})"),
        $copy("SELECT COUNT(*) FROM `{$p}user_usergroup_map` WHERE user_id = {$account} AND group_id = {$group}"),
        $copy("SELECT COUNT(*) FROM `{$p}usergroups` WHERE id = {$group}"),
        min($super, $group, $account) > ProcessSeam::base(), \in_array($super, OwnShop::superUsers(), true),
    ], [2, 1, 1, true, true]);
    ProcessSeam::unseal();
} catch (\Throwable $e) {
    $check('[OR3] the makers under the seal', \get_class($e) . ': ' . $e->getMessage(), 'no Throwable');
}

$check('[OR3] ★ the shop\'s users, groups and group links hold the rows they held, read on a connection of the census\'s own; the seal refused nothing', [$shop(), ProcessSeam::untouched()], [$before, []]);

// ── [OR4] on a run ──────────────────────────────────────────────────────────
$answer = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' mode=run 2>&1');
$lines = array_values(array_filter(explode("\n", $answer), static fn (string $line): bool => str_starts_with($line, '{')));
$child = (array) (json_decode((string) end($lines), true) ?: []);
$check('[OR4] ★ on a run the Super User is a row of the run\'s users table, and the run named no table outside its prefix', [
    ($child['made'] ?? 0) > 0, $child['run'] ?? null, $child['inRun'] ?? null, $child['refused'] ?? null,
], [true, true, 1, []]);
$check('[OR4] ★ and the shop\'s users table holds the rows it held', $shop()['users'], $before['users']);

echo "\nown shop rows: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
