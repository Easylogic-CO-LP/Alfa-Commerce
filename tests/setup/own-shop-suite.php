<?php

/**
 * A SUITE ACTS AS A SUPER USER OF ITS OWN, AND TAKES IT AWAY AGAIN.
 *
 * tests/harness/OwnShop.php makes a Super User of the run's own, which the suites and the REST requests (ApiCall) act
 * as, in place of the shop's first Super User (on the demo the owner's account).
 *
 *   [OS1] ★ the user: in the group the site's root grants core.admin, not blocked, no system email, no activation and
 *         no password reset asked, a password no word given verifies, an address of a reserved domain, its name and
 *         username the run's; recorded on the run's fixture line and known to ShopChanges as a user the run acted as
 *   [OS2] ★ remove(): the user, its group links, its profile rows, its action log rows and the singles and jobs it
 *         queued, in any state, go; a person's rows stay; a user the run did not make is never touched
 *   [OS3] cleanup(): every user the run made and has not removed goes, and nothing of them is left
 *   [OS4] ★ refused while the process holds a copy of the users or their groups (ProcessSeam), and on a site whose
 *         root grants core.admin to no group; nothing is written
 *   [OS5] ★ ApiCall acts as the run's own Super User: open() makes it with an enabled token of its own, the token the
 *         one the site's secret signs; close() removes the user and its token; no other user's row is read or written
 *   [OS7] ★ the run's user signs in with ApiCall's token as Joomla's API token sign-in decides (Token.php, its
 *         conditions read from the docroot's own file): a token seed and the token enabled, an allowed algorithm, the
 *         signature the site's secret makes, in the plugin's allowed group (Super Users by default), and not refused for
 *         a block, an activation or a password reset; the same user with any of the three is refused (build 74: every
 *         REST suite answered 401, the run's user asked for a reset)
 *   [OS6] ★ a census does not count the run's own users (BackgroundTables::rows()): one made between two counts, with
 *         its group link, a token and an action log row, leaves every count as it was, and so does its removal; a
 *         person's new row is counted; a row of a user the run removed, still there, is counted as a leak (build 74:
 *         checkout-field-delete made its user after its first count, and #__users and its groups were one row up)
 *   [OS8] ★ the fixtures (InventoryFixtures) act as the run's own Super User: a person of the shop, a Super User, and
 *         an id the run never made are refused as their operator; the run's own is the operator of their kernel
 *         commands, and their Super Users group is the one OwnShop puts it in
 *   [OS9] ★ registeredGroup(): the group com_users puts a user who registers in (new_usertype), as the site sets it;
 *         a site whose com_users names none is refused, never answered with the guest group or a number of a stock
 *         Joomla
 *   [OS10] ★ a request whose process did not complete it is no answer (ApiCall): one that threw before its
 *          application ran is refused once, naming what it threw (build 78: such requests were read as a 200 with
 *          nothing, and 43 checks of one suite failed far from their cause); a worker (SuiteWorker) that throws before
 *          its ready line does not start, and one that ends in the middle of a command gives no answer, each naming
 *          what it threw
 *   [OS11] ★ customer(): a user of the run's own in the group com_users puts a user who registers in, made as the
 *          Super User is (not blocked, no system email, no activation, no reset asked, a reserved address, a password
 *          no word verifies, on the fixture line); listed with the run's users and never with its Super Users, so the
 *          fixtures refuse it as their operator; refused while the process holds a copy of the users and where com_users
 *          names no group, nothing written; taken away by cleanup(), the owner's rows kept
 *   [OS12] ★ remove() also takes the tasks about a record the run made, whoever queued them (the shop's work with no
 *          user, a person): a task names it by subject_type and subject_id, read as ShopChanges::namesRun() reads it
 *          (BackgroundTables::aboutRun()); a task about another order, or about a record of another kind with the run's
 *          order's id, stays, and so does every one when the user is not the run's; cleanup() takes such a task too
 *   [OS13] ★ group(): a group of the run's own in the shop's group table, a child of the root group numbered after the
 *          last rgt, every shop group's lft and rgt as they were (no rebuild of the nested set), on the fixture line;
 *          account(): a user of the run's own in the groups given (the run's group and a site's), blocked when asked,
 *          made as the Super User is, listed with the run's users and never with its Super Users; a census counts
 *          neither the group nor the account nor their links; cleanup() takes the account, the group and every link to
 *          it, the shop's groups and the owner's rows as they were; refused while the process holds a copy of the
 *          groups or the users, an account without a group or with one that is not an id, nothing written
 *   [OS14] ★ on a run of its own tables (harness IsolatedRun on a site: OwnShop::onRun()) neither OwnShop nor the
 *          fixtures (InventoryFixtures) queue an end of their own: the run's drop takes their rows with its tables, the
 *          one end there is, and the run's user is left to it; on no run both queue their end as before, and the run's
 *          user is gone when the process ends. Each in a process of its own, read after every end it has.
 *   [OS15] ★ on a run, ApiCall::close() issues no statement: the run's drop takes the run's Super User and its token;
 *          on no run it removes them as before. Each in a process of its own.
 *
 * A database of its own: SQLite in memory, with the tables Joomla makes for its users.
 *
 *   php tests/setup/own-shop-suite.php joomla=<docroot>     (from the repository)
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

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

if (!is_file($docroot . '/administrator/includes/defines.php') || !\extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "Run with joomla=<docroot> and PHP's pdo_sqlite: the suite's database is SQLite in memory.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require_once \dirname(__DIR__) . '/harness/ProcessSeam.php';
require_once \dirname(__DIR__) . '/harness/OwnShop.php';
require_once \dirname(__DIR__) . '/harness/ApiCall.php';
require_once \dirname(__DIR__) . '/harness/BackgroundTables.php';
require_once \dirname(__DIR__) . '/harness/InventoryFixtures.php';
require_once \dirname(__DIR__) . '/harness/SuiteWorker.php';

// The component's classes, from the repository or from an installed component.
$component = \dirname(__DIR__, 2);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', is_dir($component . '/administrator/src') ? $component . '/administrator/src' : $component . '/src');

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Sqlite\SqliteDriver;
use Joomla\DI\Container;
use Joomla\DI\ContainerResource;

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

if (!isset($options['child'])) {
    echo "A Super User of the run's own\n" . str_repeat('=', 70) . "\n";
}

/** A site's user tables in memory, with one person: user 7, a Super User, with a token, a profile and an action log. */
$site = static function (string $rules = '{"core.login.site":{"6":1,"2":1},"core.admin":{"5":0,"12":1,"8":1}}'): SqliteDriver {
    $db = new SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'os_']);
    $db->connect();

    foreach ([
        'CREATE TABLE `#__users` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `name` TEXT NOT NULL DEFAULT \'\', `username` TEXT NOT NULL UNIQUE, `email` TEXT NOT NULL DEFAULT \'\','
        . ' `password` TEXT NOT NULL DEFAULT \'\', `block` INTEGER NOT NULL DEFAULT 0, `sendEmail` INTEGER DEFAULT 0, `registerDate` TEXT NOT NULL, `lastvisitDate` TEXT,'
        . ' `activation` TEXT NOT NULL DEFAULT \'\', `params` TEXT NOT NULL, `lastResetTime` TEXT, `resetCount` INTEGER NOT NULL DEFAULT 0, `otpKey` TEXT NOT NULL DEFAULT \'\','
        . ' `otep` TEXT NOT NULL DEFAULT \'\', `requireReset` INTEGER NOT NULL DEFAULT 0, `authProvider` TEXT NOT NULL DEFAULT \'\')',
        'CREATE TABLE `#__user_usergroup_map` (`user_id` INTEGER NOT NULL, `group_id` INTEGER NOT NULL, PRIMARY KEY (`user_id`, `group_id`))',
        'CREATE TABLE `#__user_profiles` (`user_id` INTEGER NOT NULL, `profile_key` TEXT NOT NULL, `profile_value` TEXT NOT NULL, `ordering` INTEGER NOT NULL DEFAULT 0)',
        'CREATE TABLE `#__action_logs` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `user_id` INTEGER NOT NULL, `message` TEXT NOT NULL)',
        'CREATE TABLE `#__alfa_tasks` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `handler` TEXT NOT NULL, `state` TEXT NOT NULL, `created_by` INTEGER NOT NULL DEFAULT 0,'
        . ' `subject_type` TEXT NOT NULL DEFAULT \'\', `subject_id` INTEGER NOT NULL DEFAULT 0)',
        'CREATE TABLE `#__assets` (`id` INTEGER PRIMARY KEY, `parent_id` INTEGER NOT NULL, `rules` TEXT NOT NULL)',
        'CREATE TABLE `#__usergroups` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `parent_id` INTEGER NOT NULL DEFAULT 0, `lft` INTEGER NOT NULL DEFAULT 0,'
        . ' `rgt` INTEGER NOT NULL DEFAULT 0, `title` TEXT NOT NULL DEFAULT \'\', UNIQUE (`parent_id`, `title`))',
        "INSERT INTO `#__usergroups` VALUES (1, 0, 1, 10, 'Public'), (2, 1, 2, 7, 'Registered'), (3, 2, 3, 6, 'Author'), (4, 3, 4, 5, 'Editor'), (8, 1, 8, 9, 'Super Users')",
        "INSERT INTO `#__users` (`id`, `name`, `username`, `email`, `password`, `registerDate`, `params`) VALUES (7, 'The owner', 'owner', 'owner@shop.example', 'x', '2024-01-01 00:00:00', '{}')",
        'INSERT INTO `#__user_usergroup_map` VALUES (7, 8)',
        "INSERT INTO `#__user_profiles` VALUES (7, 'joomlatoken.token', 'his own', 1), (7, 'joomlatoken.enabled', '1', 2)",
        "INSERT INTO `#__action_logs` (`user_id`, `message`) VALUES (7, 'his work')",
        "INSERT INTO `#__alfa_tasks` (`handler`, `state`, `created_by`) VALUES ('setup.checklist', 'pending', 7)",
        'INSERT INTO `#__assets` VALUES (1, 0, ' . $db->quote($rules) . '), (2, 1, ' . $db->quote('{"core.admin":{"3":1}}') . ')',
    ] as $statement) {
        $db->setQuery($statement)->execute();
    }

    return $db;
};
$rows = static fn (SqliteDriver $db, string $table, string $where = '1 = 1'): array => $db->setQuery('SELECT * FROM ' . $db->quoteName($table) . ' WHERE ' . $where)->loadAssocList();
$theOwner = static fn (SqliteDriver $db): array => [
    $rows($db, '#__users', 'id = 7'), $rows($db, '#__user_usergroup_map', 'user_id = 7'), $rows($db, '#__user_profiles', 'user_id = 7'), $rows($db, '#__action_logs', 'user_id = 7'),
    $rows($db, '#__alfa_tasks', 'created_by = 7'),
];

// [OS14]'s processes: one on a run of its own tables, as a site's run records itself (IsolatedRun), one on none, each
// with a database of its own that the container serves. Each makes a Super User and the fixtures, says whether the
// helpers queued an end of their own, and, after every end it has, whether the user is still there.
if (isset($options['child'])) {
    $db = $site();
    $resources = new ReflectionProperty(Container::class, 'resources');
    $container = Factory::getContainer();
    $resources->setValue($container, [DatabaseInterface::class => new ContainerResource($container, $db, ContainerResource::SHARE | ContainerResource::PROTECT)]
        + $resources->getValue($container));

    if (\in_array($options['child'], ['run', 'apirun'], true)) {
        require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';
        (new ReflectionProperty(IsolatedRun::class, 'run'))->setValue(null, ['prefix' => 'zownshop000000_', 'site' => 'os_', 'log' => sys_get_temp_dir()]);
    }

    // [OS15]: ApiCall's close, its statements counted, and the run's user and token after it.
    if (str_starts_with($options['child'], 'api')) {
        $api = ApiCall::open($db, 'os15-secret');
        $counted = new class () implements \Joomla\Database\QueryMonitorInterface {
            public int $statements = 0;

            /**
             * @param string     $sql         The statement.
             * @param array|null $boundParams Its bound values.
             */
            public function startQuery(string $sql, ?array $boundParams = null): void
            {
                $this->statements++;
            }

            /**
             * The statement ran.
             */
            public function stopQuery(): void
            {
            }
        };
        $db->setMonitor($counted);
        $api->close();
        $db->setMonitor(null);
        echo 'OS15 ', json_encode([
            'statements' => $counted->statements,
            'user' => (int) $db->setQuery('SELECT COUNT(*) FROM `#__users` WHERE `id` = ' . $api->userId)->loadResult(),
            'token' => (int) $db->setQuery('SELECT COUNT(*) FROM `#__user_profiles` WHERE `user_id` = ' . $api->userId)->loadResult(),
        ]), "\n";
        exit(0);
    }

    $id = OwnShop::superUser($db, 'end');
    $fx = new InventoryFixtures(db: $db, token: 'OwnShopEnd', superUserId: $id);
    // It wrote nothing, and this database holds none of the shop's tables: its teardown, where queued, has nothing to do.
    (new ReflectionProperty(InventoryFixtures::class, 'torn'))->setValue($fx, true);
    echo 'OS14 ', json_encode(['run' => OwnShop::onRun(), 'shop' => OwnShop::queuesOwnEnd(), 'fixtures' => $fx->queuesOwnEnd()]), "\n";
    $left = static function () use ($db, $id): void {
        echo 'OS14 ', json_encode(['left' => (int) $db->setQuery('SELECT COUNT(*) FROM `#__users` WHERE `id` = ' . $id)->loadResult()]), "\n";
    };
    // Deeper than any end the process has: OwnShop's and the fixtures' one level deep, a run's two.
    register_shutdown_function(static fn () => register_shutdown_function(static fn () => register_shutdown_function(static fn () => register_shutdown_function($left))));

    exit(0);
}

// ── OS1 ─────────────────────────────────────────────────────────────────────
echo "OS1 the user\n";
$db = $site();
$owner = $theOwner($db);
$id = OwnShop::superUser($db, 'Run 1');
$user = $rows($db, '#__users', 'id = ' . $id)[0] ?? [];
$check('[OS1] ★ in the group the root grants core.admin; not blocked, no system email, no activation, no reset asked, an address of a reserved domain, the run\'s name', [
    $rows($db, '#__user_usergroup_map', 'user_id = ' . $id),
    (int) $user['block'], (int) $user['sendEmail'], trim((string) $user['activation']) . (int) $user['requireReset'],
    (bool) preg_match('/^alfa-run-run1-[0-9a-f]{8}@alfa-test-run\.invalid$/', (string) $user['email']),
    (bool) preg_match('/^alfa-run-run1-[0-9a-f]{8}$/', (string) $user['username']),
    str_starts_with((string) $user['name'], 'Alfa test run run1-'),
], [[['user_id' => $id, 'group_id' => 8]], 0, 0, '0', true, true, true]);
$check('[OS1] ★ a password no word given verifies: a hash, not of an empty word nor of its own name', [
    password_get_info((string) $user['password'])['algo'] !== null, password_verify('', (string) $user['password']), password_verify((string) $user['username'], (string) $user['password']),
], [true, false, false]);
$actors = (new ReflectionProperty(ShopChanges::class, 'actors'))->getValue();
$check('[OS1] recorded on the run\'s fixture line and known to ShopChanges as a user the run acted as', [\in_array((string) $id, FixtureIds::of('users'), true), isset($actors[$id])], [true, true]);

// ── OS2 ─────────────────────────────────────────────────────────────────────
echo "OS2 remove()\n";
$db->setQuery("INSERT INTO `#__user_profiles` VALUES ({$id}, 'joomlatoken.token', 'run', 1)")->execute();
$db->setQuery("INSERT INTO `#__action_logs` (`user_id`, `message`) VALUES ({$id}, 'the run''s work')")->execute();
$db->setQuery("INSERT INTO `#__alfa_tasks` (`handler`, `state`, `created_by`) VALUES ('notice', 'done', {$id}), ('discount.reach', 'running', {$id}), ('setup.checklist', 'pending', {$id})")->execute();
OwnShop::remove($db, $id);
OwnShop::remove($db, 7);
$check('[OS2] ★ the user, its group links, its profile rows, its action log rows and the jobs it queued in any state go; the owner\'s rows stay, though asked to remove him', [
    $rows($db, '#__users', 'id = ' . $id), $rows($db, '#__user_usergroup_map', 'user_id = ' . $id), $rows($db, '#__user_profiles', 'user_id = ' . $id), $rows($db, '#__action_logs', 'user_id = ' . $id),
    $rows($db, '#__alfa_tasks', 'created_by = ' . $id), $theOwner($db),
], [[], [], [], [], [], $owner]);

// ── OS3 ─────────────────────────────────────────────────────────────────────
echo "OS3 cleanup()\n";
$a = OwnShop::superUser($db, 'a');
$b = OwnShop::superUser($db, 'b');
OwnShop::remove($db, $a);
$check('[OS3] every user the run made and has not removed goes, nothing of them is left, the owner\'s rows stay', [
    OwnShop::cleanup($db), $rows($db, '#__users', "id IN ({$a}, {$b})"), $rows($db, '#__user_usergroup_map', "user_id IN ({$a}, {$b})"), $theOwner($db), OwnShop::cleanup($db),
], [[], [], [], $owner, []]);

// ── OS4 ─────────────────────────────────────────────────────────────────────
echo "OS4 refused\n";
$whyRefused = static function (callable $make): array {
    try {
        $make();

        return ['made'];
    } catch (RuntimeException $e) {
        return [str_contains($e->getMessage(), 'OwnShop: '), $e->getMessage()];
    }
};
$seamTables = new ReflectionProperty(ProcessSeam::class, 'tables');
$counted = static fn (SqliteDriver $db): array => [\count($rows($db, '#__users')), \count($rows($db, '#__user_usergroup_map'))];
$before = $counted($db);
$seamTables->setValue(null, ['users' => true]);
$heldUsers = $whyRefused(static fn () => OwnShop::superUser($db, 'seam'));
$seamTables->setValue(null, ['user_usergroup_map' => true]);
$heldMap = $whyRefused(static fn () => OwnShop::superUser($db, 'seam'));
$seamTables->setValue(null, []);
$bare = $site('{"core.login.site":{"6":1},"core.admin":{"8":0}}');
$check('[OS4] ★ refused while the process holds a copy of the users or of their groups, and where no group is granted core.admin; nothing written', [
    $heldUsers, $heldMap, $whyRefused(static fn () => OwnShop::superUser($bare, 'bare')), $counted($db), $counted($bare),
], [
    [true, 'OwnShop: this process holds a copy of the users or their groups; make the Super User before ProcessSeam::engage()'],
    [true, 'OwnShop: this process holds a copy of the users or their groups; make the Super User before ProcessSeam::engage()'],
    [true, 'OwnShop: the site\'s root grants core.admin to no group'],
    $before,
    [1, 1],
]);

// ── OS5 ─────────────────────────────────────────────────────────────────────
echo "OS5 ApiCall\n";
$db = $site();
$owner = $theOwner($db);
$api = ApiCall::open($db, 'the site secret');
$profile = $db->setQuery('SELECT `profile_key`, `profile_value` FROM `#__user_profiles` WHERE `user_id` = ' . $api->userId . ' ORDER BY `ordering`')->loadAssocList('profile_key', 'profile_value');
$token = (string) (new ReflectionProperty(ApiCall::class, 'token'))->getValue($api);
$check('[OS5] ★ the requests act as the run\'s own Super User, with an enabled token of its own that the site\'s secret signs; the owner\'s rows as they were', [
    $api->userId !== 7, $rows($db, '#__user_usergroup_map', 'user_id = ' . $api->userId), $profile['joomlatoken.enabled'] ?? null,
    $token === base64_encode('sha256:' . $api->userId . ':' . hash_hmac('sha256', base64_decode((string) ($profile['joomlatoken.token'] ?? '')), 'the site secret')),
    $theOwner($db),
], [true, [['user_id' => $api->userId, 'group_id' => 8]], '1', true, $owner]);
$api->close();
$api->close();
$check('[OS5] ★ close() removes the user and its token, once; the owner\'s rows as they were', [
    $rows($db, '#__users', 'id = ' . $api->userId), $rows($db, '#__user_profiles', 'user_id = ' . $api->userId), $rows($db, '#__user_usergroup_map', 'user_id = ' . $api->userId), $theOwner($db), OwnShop::cleanup($db),
], [[], [], [], $owner, []]);

// ── OS7 ─────────────────────────────────────────────────────────────────────
echo "OS7 Joomla's API token sign-in\n";
// The conditions are Joomla's own, read from the docroot's token plugin: the allowed groups by default and the refusal
// of a user after the token matched. A Joomla that changes them turns this arm red, not the REST suites.
$tokenPlugin = (string) @file_get_contents(JPATH_PLUGINS . '/api-authentication/token/src/Extension/Token.php');
$check('[OS7] the conditions judged are Joomla\'s: Super Users the allowed group by default, a block, an activation or a reset refused', [
    str_contains($tokenPlugin, "getPluginParameter('user', 'token', 'allowedUserGroups', [8])"),
    str_contains($tokenPlugin, 'if ($user->block || !empty(trim($user->activation)) || $user->requireReset) {'),
], [true, true]);
$db = $site();
$api = ApiCall::open($db, 'the site secret');
$token = (string) (new ReflectionProperty(ApiCall::class, 'token'))->getValue($api);
/** Token.php's onUserAuthenticate on these tables, condition by condition, for the token a request carries. */
$signsIn = static function (string $token, string $secret) use ($db): array {
    [$algo, $userId, $signature] = explode(':', (string) base64_decode($token), 3) + ['', '0', ''];
    $profile = static fn (string $key): string => (string) $db->setQuery('SELECT `profile_value` FROM `#__user_profiles` WHERE `user_id` = ' . (int) $userId . ' AND `profile_key` = ' . $db->quote('joomlatoken.' . $key))->loadResult();
    $seed = (string) base64_decode($profile('token'));
    $user = $db->setQuery('SELECT `block`, `activation`, `requireReset` FROM `#__users` WHERE `id` = ' . (int) $userId)->loadAssoc() ?: [];
    $algoAllowed = \in_array($algo, ['sha256', 'sha512'], true);

    return [
        'seed' => $seed !== '',
        'enabled' => $profile('enabled') === '1',
        'algorithm' => $algoAllowed,
        'signature' => $algoAllowed && hash_equals(hash_hmac($algo, $seed, $secret), $signature),
        'group' => \in_array(8, array_map('intval', $db->setQuery('SELECT `group_id` FROM `#__user_usergroup_map` WHERE `user_id` = ' . (int) $userId)->loadColumn() ?: []), true),
        'not refused' => $user !== [] && !((int) $user['block'] || trim((string) $user['activation']) !== '' || (int) $user['requireReset']),
    ];
};
$all = ['seed' => true, 'enabled' => true, 'algorithm' => true, 'signature' => true, 'group' => true, 'not refused' => true];
$signedIn = $signsIn($token, 'the site secret');
$refused = [];

foreach (['block' => '1', 'activation' => "'a1b2'", 'requireReset' => '1'] as $column => $value) {
    $db->setQuery('UPDATE `#__users` SET `' . $column . '` = ' . $value . ' WHERE `id` = ' . $api->userId)->execute();
    $refused[$column] = $signsIn($token, 'the site secret')['not refused'];
    $db->setQuery('UPDATE `#__users` SET `' . $column . '` = ' . ($column === 'activation' ? "''" : '0') . ' WHERE `id` = ' . $api->userId)->execute();
}

$check('[OS7] ★ the run\'s user signs in with its token on every condition; the same user blocked, awaiting activation or asked for a reset is refused; another secret signs nothing', [
    $signedIn, $refused, $signsIn($token, 'another secret')['signature'],
], [$all, ['block' => false, 'activation' => false, 'requireReset' => false], false]);
$api->close();
$check('[OS7] nothing of the run\'s user is left', OwnShop::cleanup($db), []);

// ── OS6 ─────────────────────────────────────────────────────────────────────
echo "OS6 the census\n";
$db = $site();
$census = static function () use ($db): array {
    $counts = [];

    foreach (array_keys(OwnShop::TABLES) as $table) {
        $counts[$table] = BackgroundTables::rows(db: $db, table: 'os_' . $table, prefix: 'os_');
    }

    return $counts;
};
$first = $census();
$made = OwnShop::superUser($db, 'census');
$db->setQuery("INSERT INTO `#__user_profiles` VALUES ({$made}, 'joomlatoken.token', 'run', 1)")->execute();
$db->setQuery("INSERT INTO `#__action_logs` (`user_id`, `message`) VALUES ({$made}, 'the run''s work')")->execute();
$whileMade = $census();
$db->setQuery("INSERT INTO `#__user_profiles` VALUES (7, 'profile.city', 'his', 3)")->execute();
$personsRow = $census();
$db->setQuery("DELETE FROM `#__user_profiles` WHERE `user_id` = 7 AND `profile_key` = 'profile.city'")->execute();
OwnShop::remove($db, $made);
$removed = $census();
$db->setQuery("INSERT INTO `#__user_usergroup_map` VALUES ({$made}, 8)")->execute();
$check('[OS6] ★ the run\'s own user, made between two counts with its group link, token and action log row, and its removal leave every count; a person\'s new row and a leftover of a removed user count', [
    $whileMade === $first, $personsRow['user_profiles'] - $first['user_profiles'], $removed === $first, $census()['user_usergroup_map'] - $first['user_usergroup_map'],
], [true, 1, true, 1]);
$db->setQuery("DELETE FROM `#__user_usergroup_map` WHERE `user_id` = {$made}")->execute();
$check('[OS6] nothing of the run\'s users is left', OwnShop::cleanup($db), []);

// ── OS8 ─────────────────────────────────────────────────────────────────────
echo "OS8 the fixtures act as it\n";
$db = $site();
$fixturesFor = static function (int $userId) use ($db): array {
    try {
        $fx = new InventoryFixtures(db: $db, token: 'OwnShopEight', superUserId: $userId);
    } catch (InvalidArgumentException $e) {
        return [false, $e->getMessage()];
    }

    // They wrote nothing: their teardown has nothing to remove, and this database holds none of the shop's tables.
    (new ReflectionProperty(InventoryFixtures::class, 'torn'))->setValue($fx, true);

    return [true, $fx->operatorContext()->userId, $fx->superUserGroupId()];
};
$made = OwnShop::superUser($db, 'fixtures');
$refused = [false, 'InventoryFixtures: the operator must be the run\'s own Super User (OwnShop::superUser()), never a person of the shop.'];
$check('[OS8] ★ the fixtures act as the run\'s own Super User: the owner, a Super User of the shop, and an id the run never made are refused; the run\'s own is their operator, in the group OwnShop puts it in', [
    $fixturesFor(7), $fixturesFor($made + 1000), $fixturesFor($made),
], [$refused, $refused, [true, $made, 8]]);
$check('[OS8] nothing of the run\'s user is left', OwnShop::cleanup($db), []);

// ── OS9 ─────────────────────────────────────────────────────────────────────
echo "OS9 the group of a user who registers\n";
$registered = static function (array $params): int|string {
    (new ReflectionProperty(\Joomla\CMS\Component\ComponentHelper::class, 'components'))->setValue(null, [
        'com_users' => new \Joomla\CMS\Component\ComponentRecord(['id' => 4, 'option' => 'com_users', 'enabled' => 1, 'params' => json_encode($params)]),
    ]);

    try {
        return OwnShop::registeredGroup();
    } catch (RuntimeException $e) {
        return $e->getMessage();
    }
};
$check('[OS9] ★ the site\'s own group for a user who registers; none named is refused, never the guest group or a number', [
    $registered(['new_usertype' => 12, 'guest_usergroup' => 9]), $registered(['new_usertype' => '2']), $registered(['guest_usergroup' => 9]), $registered([]),
], [12, 2, 'OwnShop: com_users names no group for a user who registers (new_usertype)', 'OwnShop: com_users names no group for a user who registers (new_usertype)']);

// ── OS10 ────────────────────────────────────────────────────────────────────
echo "OS10 a request that did not complete is no answer\n";

// A docroot holding Joomla's installation folder: its API answers that Joomla is not installed, before any request.
if (is_file(JPATH_INSTALLATION . '/index.php')) {
    echo "  SKIP [OS10] the docroot holds Joomla's installation folder: its API runs no request\n";
} else {
    $db = $site();
    $api = ApiCall::open($db, 'the site secret');
    $handedDown = getenv(ProcessSeam::ENV);
    $refusal = 'ApiCall: the request GET v1/alfa/notifications did not complete, it threw before its application answered: '
        . 'RuntimeException: the seam handed down by the parent cannot be read';

    // A seam its process cannot read: the request throws where it adopts the seam, before its application runs.
    putenv(ProcessSeam::ENV . '=' . json_encode(['base' => 0, 'writes' => []]));

    try {
        $answer = $api->request('GET', 'v1/alfa/notifications');
        $said = 'read as an answer: ' . $answer['status'] . ' ' . json_encode($answer['headers']);
    } catch (RuntimeException $e) {
        $said = $e->getMessage();
    } finally {
        putenv($handedDown === false ? ProcessSeam::ENV : ProcessSeam::ENV . '=' . $handedDown);
    }

    $api->close();
    $check('[OS10] ★ a request whose process threw before its application ran is no answer: one refusal, naming what it threw', substr($said, 0, \strlen($refusal)), $refusal);
    $check('[OS10] nothing of the run\'s user is left', OwnShop::cleanup($db), []);
}

// A worker that does not start, and one that ends in the middle of a command (SuiteWorker): never read as an answer.
$script = (string) tempnam(sys_get_temp_dir(), 'alfa-own-shop-worker-');
file_put_contents($script, "<?php\nthrow new RuntimeException('the worker stops before it is ready');\n");

try {
    SuiteWorker::start($script);
    $notReady = 'started';
} catch (RuntimeException $e) {
    $notReady = $e->getMessage();
}

file_put_contents($script, "<?php\necho json_encode(['ready' => true]), \"\\n\";\nfgets(STDIN);\nthrow new RuntimeException('the worker stops in the middle of its command');\n");
$worker = SuiteWorker::start($script);
$worker->send(['op' => 'anything']);
$midway = (string) ($worker->read(10.0)['error'] ?? 'read as an answer');
$worker->stop();
unlink($script);
$check('[OS10] ★ a worker that throws before its ready line does not start, naming what it threw; one that ends in the middle of a command gives no answer, naming what it threw', [
    str_starts_with($notReady, 'SuiteWorker: ' . basename($script) . ' did not start: '),
    str_contains($notReady, 'Uncaught RuntimeException: the worker stops before it is ready'),
    str_starts_with($midway, basename($script) . ' ended without its answer; it said: '),
    str_contains($midway, 'Uncaught RuntimeException: the worker stops in the middle of its command'),
], [true, true, true, true]);

// ── OS11 ────────────────────────────────────────────────────────────────────
echo "OS11 a customer of the run's own\n";
$usersParams = static function (array $params): void {
    (new ReflectionProperty(\Joomla\CMS\Component\ComponentHelper::class, 'components'))->setValue(null, [
        'com_users' => new \Joomla\CMS\Component\ComponentRecord(['id' => 4, 'option' => 'com_users', 'enabled' => 1, 'params' => json_encode($params)]),
    ]);
};
$usersParams(['new_usertype' => 12]);
$db = $site();
$owner = $theOwner($db);
$buyer = OwnShop::customer($db, 'Buyer');
$user = $rows($db, '#__users', 'id = ' . $buyer)[0] ?? [];
$actors = (new ReflectionProperty(ShopChanges::class, 'actors'))->getValue();
$check('[OS11] ★ in the group com_users puts a user who registers in; not blocked, no system email, no activation, no reset asked, an address of a reserved domain, the run\'s name, a password no word verifies, on the fixture line', [
    $rows($db, '#__user_usergroup_map', 'user_id = ' . $buyer),
    (int) $user['block'], (int) $user['sendEmail'], trim((string) $user['activation']) . (int) $user['requireReset'],
    (bool) preg_match('/^alfa-run-buyer-[0-9a-f]{8}@alfa-test-run\.invalid$/', (string) $user['email']),
    str_starts_with((string) $user['name'], 'Alfa test run buyer-'),
    password_verify('', (string) $user['password']) || password_verify((string) $user['username'], (string) $user['password']),
    \in_array((string) $buyer, FixtureIds::of('users'), true), isset($actors[$buyer]),
], [[['user_id' => $buyer, 'group_id' => 12]], 0, 0, '0', true, true, false, true, true]);
$super = OwnShop::superUser($db, 'beside');
$check('[OS11] ★ listed with the run\'s users, never with its Super Users: the fixtures refuse it as their operator', [
    \in_array($buyer, OwnShop::users(), true), OwnShop::superUsers(), $fixturesFor($buyer),
], [true, [$super], [false, 'InventoryFixtures: the operator must be the run\'s own Super User (OwnShop::superUser()), never a person of the shop.']]);
$before = $counted($db);
$seamTables->setValue(null, ['users' => true]);
$heldUsers = $whyRefused(static fn () => OwnShop::customer($db, 'seam'));
$seamTables->setValue(null, []);
$usersParams([]);
$noGroup = $whyRefused(static fn () => OwnShop::customer($db, 'nogroup'));
$usersParams(['new_usertype' => 12]);
$check('[OS11] ★ refused while the process holds a copy of the users, and where com_users names no group; nothing written', [
    $heldUsers, $noGroup, $counted($db),
], [
    [true, 'OwnShop: this process holds a copy of the users or their groups; make the customer before ProcessSeam::engage()'],
    [true, 'OwnShop: com_users names no group for a user who registers (new_usertype)'],
    $before,
]);
$check('[OS11] cleanup() takes the customer away with the Super User, nothing of them is left, the owner\'s rows stay', [
    OwnShop::cleanup($db), $rows($db, '#__users', "id IN ({$buyer}, {$super})"), $rows($db, '#__user_usergroup_map', "user_id IN ({$buyer}, {$super})"), $theOwner($db), OwnShop::users(),
], [[], [], [], $owner, []]);

// ── OS12 ────────────────────────────────────────────────────────────────────
echo "OS12 the tasks about a record of the run\n";
$db = $site();
$owner = $theOwner($db);
$made = OwnShop::superUser($db, 'Run 12');
// The run made order 9001. The shop's work queued a single about it with no user, a person (7) one about it too; one
// about order 9002 and one about a document whose id is 9001 are not the run's.
FixtureIds::record('alfa_orders', 9001);
$aboutRows = "subject_type IN ('order', 'document')";
$db->setQuery("INSERT INTO `#__alfa_tasks` (`handler`, `state`, `created_by`, `subject_type`, `subject_id`) VALUES ('order.status_email', 'done', 0, 'order', 9001),"
    . " ('order.status_email', 'pending', 7, 'order', 9001), ('order.status_email', 'pending', 0, 'order', 9002), ('notice', 'pending', 0, 'document', 9001)")->execute();
$all = $rows($db, '#__alfa_tasks', $aboutRows);
OwnShop::remove($db, 7);
$notRun = $rows($db, '#__alfa_tasks', $aboutRows);
OwnShop::remove($db, $made);
$kept = array_map(static fn (array $row): string => $row['subject_type'] . ' ' . $row['subject_id'], $rows($db, '#__alfa_tasks', $aboutRows));
$second = OwnShop::superUser($db, 'Run 12b');
$db->setQuery("INSERT INTO `#__alfa_tasks` (`handler`, `state`, `created_by`, `subject_type`, `subject_id`) VALUES ('notice', 'done', 0, 'order', 9001)")->execute();
$check('[OS12] ★ remove() takes the tasks about the run\'s order 9001, the one of no user and the person\'s, and keeps those about order 9002 and about document 9001; asked for a user the run did not make it takes none; cleanup() leaves none and the owner\'s rows stay', [
    \count($all), $notRun === $all, $kept, OwnShop::cleanup($db), $rows($db, '#__alfa_tasks', "subject_type = 'order' AND subject_id = 9001"), $theOwner($db),
], [4, true, ['order 9002', 'document 9001'], [], [], $owner]);

// ── OS13 ────────────────────────────────────────────────────────────────────
echo "OS13 a group and an account of the run's own\n";
$db = $site();
$owner = $theOwner($db);
$tree = static fn (SqliteDriver $db): array => $rows($db, '#__usergroups', 'id <= 8');
$shopTree = $tree($db);
$counts = static function () use ($db): array {
    $counted = [];

    foreach (['users', 'user_usergroup_map', 'usergroups'] as $table) {
        $counted[$table] = BackgroundTables::rows(db: $db, table: 'os_' . $table, prefix: 'os_');
    }

    return $counted;
};
$first = $counts();
$runGroup = OwnShop::group($db, 'Staff 13');
$made = $rows($db, '#__usergroups', 'id = ' . $runGroup)[0] ?? [];
$staff = OwnShop::account($db, 'Staff 13', [$runGroup, 2], blocked: true);
$open = OwnShop::account($db, 'Open 13', [2]);
$staffRow = $rows($db, '#__users', 'id = ' . $staff)[0] ?? [];
$check('[OS13] ★ the group: a child of the root, numbered after the last rgt, the run\'s title, on the fixture line; every shop group\'s lft and rgt as they were', [
    (int) $made['parent_id'], (int) $made['lft'], (int) $made['rgt'], (bool) preg_match('/^Alfa test run staff13-[0-9a-f]{8}$/', (string) $made['title']),
    \in_array((string) $runGroup, FixtureIds::of('usergroups'), true), OwnShop::groups(), $tree($db) === $shopTree,
], [1, 11, 12, true, true, [$runGroup], true]);
$check('[OS13] ★ the account: in the groups given, blocked when asked and only then, made as the Super User is, listed with the run\'s users and never with its Super Users', [
    array_map('intval', array_column($rows($db, '#__user_usergroup_map', 'user_id = ' . $staff . ' ORDER BY group_id'), 'group_id')),
    (int) $staffRow['block'], (int) ($rows($db, '#__users', 'id = ' . $open)[0]['block'] ?? -1),
    (int) $staffRow['sendEmail'], trim((string) $staffRow['activation']) . (int) $staffRow['requireReset'],
    (bool) preg_match('/^alfa-run-staff13-[0-9a-f]{8}@alfa-test-run\.invalid$/', (string) $staffRow['email']),
    password_verify('', (string) $staffRow['password']), array_values(array_diff(OwnShop::users(), [$staff, $open])), OwnShop::superUsers(),
], [[2, $runGroup], 1, 0, 0, '0', true, false, [], []]);
$check('[OS13] ★ a census counts neither the group nor the accounts nor their links', $counts(), $first);
$before = [$counted($db), \count($rows($db, '#__usergroups'))];
$seamTables->setValue(null, ['usergroups' => true]);
$heldGroups = $whyRefused(static fn () => OwnShop::group($db, 'seam'));
$seamTables->setValue(null, ['user_usergroup_map' => true]);
$heldLinks = $whyRefused(static fn () => OwnShop::group($db, 'seam'));
$seamTables->setValue(null, ['users' => true]);
$heldUsers = $whyRefused(static fn () => OwnShop::account($db, 'seam', [2]));
$seamTables->setValue(null, []);
$noGroup = static function (array $groups) use ($db): string {
    try {
        OwnShop::account($db, 'nogroup', $groups);

        return 'made';
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }
};
$check('[OS13] ★ refused while the process holds a copy of the groups or the users, and an account without a group or with one that is not an id; nothing written', [
    $heldGroups, $heldLinks, $heldUsers, $noGroup([]), $noGroup(['2']), $noGroup([0]), [$counted($db), \count($rows($db, '#__usergroups'))],
], [
    [true, 'OwnShop: this process holds a copy of the groups; make the group before ProcessSeam::engage()'],
    [true, 'OwnShop: this process holds a copy of the groups; make the group before ProcessSeam::engage()'],
    [true, 'OwnShop: this process holds a copy of the users or their groups; make the account before ProcessSeam::engage()'],
    'OwnShop: an account is in one group or more, each by its id', 'OwnShop: an account is in one group or more, each by its id',
    'OwnShop: an account is in one group or more, each by its id', $before,
]);
// A link of a person's to the run's group: the group goes, and every link to it with it.
$db->setQuery("INSERT INTO `#__user_usergroup_map` VALUES (7, {$runGroup})")->execute();
$check('[OS13] ★ cleanup() takes the accounts, the group and every link to it; the shop\'s groups and the owner\'s rows as they were; a census as before', [
    OwnShop::cleanup($db), $rows($db, '#__usergroups', 'id = ' . $runGroup), $rows($db, '#__user_usergroup_map', 'group_id = ' . $runGroup), OwnShop::groups(), OwnShop::users(),
    $tree($db) === $shopTree, $theOwner($db), $counts(),
], [[], [], [], [], [], true, $owner, $first]);

// ── OS14 ────────────────────────────────────────────────────────────────────
echo "OS14 the end of a helper on a run\n";
$child = static function (string $mode) use ($docroot): array {
    $out = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg('joomla=' . $docroot) . ' child=' . $mode . ' 2>&1', $out, $code);
    $said = [];

    foreach ($out as $line) {
        if (str_starts_with($line, 'OS14 ')) {
            $said += (array) json_decode(substr($line, 5), true);
        } elseif (!str_starts_with($line, 'fixture ids:')) {
            $said['other'][] = $line;
        }
    }

    return [$code, $said];
};
$check('[OS14] ★ on a run neither OwnShop nor the fixtures queue an end of their own, and the run\'s user is left to the run\'s drop',
    $child('run'), [0, ['run' => true, 'shop' => false, 'fixtures' => false, 'left' => 1]]);
$check('[OS14] on no run both queue their end as before, and the run\'s user is gone when the process ends',
    $child('alone'), [0, ['run' => false, 'shop' => true, 'fixtures' => true, 'left' => 0]]);

// ── OS15 ────────────────────────────────────────────────────────────────────
echo "OS15 ApiCall's close on a run\n";
$closed = static function (string $mode) use ($docroot): array {
    $out = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg('joomla=' . $docroot) . ' child=' . $mode . ' 2>&1', $out, $code);

    foreach ($out as $line) {
        if (str_starts_with($line, 'OS15 ')) {
            return [$code, (array) json_decode(substr($line, 5), true)];
        }
    }

    return [$code, $out];
};
$onRun = $closed('apirun');
$alone = $closed('apialone');
$check('[OS15] ★ on a run close() issues no statement, and the run\'s user and its token are left to the run\'s drop', $onRun, [0, ['statements' => 0, 'user' => 1, 'token' => 2]]);
$check('[OS15] on no run close() removes them as before', [$alone[0], ($alone[1]['statements'] ?? 0) > 0, $alone[1]['user'] ?? null, $alone[1]['token'] ?? null], [0, true, 0, 0]);

echo "\nown shop: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
