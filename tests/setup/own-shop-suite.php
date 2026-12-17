<?php

/**
 * A SUITE ACTS AS A SUPER USER OF ITS OWN, ON A RUN OR IN ITS COPIES, AND NOTHING OF IT IS TAKEN AWAY BY HAND.
 *
 * tests/harness/OwnShop.php makes a Super User of the run's own, which the suites and the REST requests (ApiCall) act
 * as, in place of the shop's first Super User (on the demo the owner's account). Its rows are a run's (harness
 * IsolatedRun) or this process's copies' (harness ProcessSeam, under the seal), and go with them: no helper removes a
 * user, and no census leaves one out. This suite is on a run: its database is SQLite in memory, the run's tables, and
 * IsolatedRun says so (its run set as a site's run records itself); off a run and outside the seal every maker refuses
 * (own-shop-rows-suite).
 *
 *   [OS1] ★ the user: in the group the site's root grants core.admin, not blocked, no system email, no activation and
 *         no password reset asked, a password no word given verifies, an address of a reserved domain, its name and
 *         username the run's; recorded on the run's fixture line and known to ShopChanges as a user the run acted as;
 *         with Alfa's customer record, one, as Alfa's sync writes it for a saved user (build 87: a suite's own record
 *         was refused under the seal)
 *   [OS4] ★ refused where the site's root grants core.admin to no group, and off a run and outside the seal, naming the
 *         suite; nothing written
 *   [OS5] ★ ApiCall acts as the run's own Super User: open() makes it with an enabled token of its own, the token the
 *         one the site's secret signs; no other user's row is read or written
 *   [OS6] ★ nothing of the run's users is taken away by a helper: OwnShop deletes nothing and keeps no end of its own,
 *         ApiCall has no close(); the census counts every row (table-census-suite TC5)
 *   [OS7] ★ the run's user signs in with ApiCall's token as Joomla's API token sign-in decides (Token.php, its
 *         conditions read from the docroot's own file): a token seed and the token enabled, an allowed algorithm, the
 *         signature the site's secret makes, in the plugin's allowed group (Super Users by default), and not refused for
 *         a block, an activation or a password reset; the same user with any of the three is refused (build 74: every
 *         REST suite answered 401, the run's user asked for a reset)
 *   [OS8] ★ the fixtures (InventoryFixtures) act as the run's own Super User: a person of the shop, a Super User, and
 *         an id the run never made are refused as their operator; the run's own is the operator of their kernel
 *         commands, and their Super Users group is the one OwnShop puts it in; on a run the fixtures hold no copy and
 *         seal nothing, the run's tables being the process's own, and begin() makes their operator in the run's users
 *         (build 88: begin() held the copies on the run's driver, which hid the run's rows from its workers and left
 *         the run's tables behind its drop); OwnShop engages no copy on a run, sealed or not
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
 *          no word verifies, on the fixture line); never among the run's Super Users, so the fixtures refuse it as
 *          their operator; refused where com_users names no group, nothing written
 *   [OS13] ★ group(): a group of the run's own, a child of the root group numbered after the last rgt, every other
 *          group's lft and rgt as they were (no rebuild of the nested set), on the fixture line, with Alfa's settings
 *          of it, one row, its prices not its own, as Alfa's sync writes them for a saved group; account(): a user of
 *          the run's own in the groups given (the run's group and a site's), blocked when asked, made as the Super User
 *          is, never among the run's Super Users; an account without a group or with one that is not an id is refused,
 *          nothing written
 *
 * [OS2], [OS3], [OS12], [OS14] and [OS15] went with remove(), cleanup(), the helpers' queued ends and ApiCall's
 * close(): a user of the run's is never a real row of the shop's, so nothing is taken away by hand.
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
require_once \dirname(__DIR__) . '/harness/InventoryFixtures.php';
require_once \dirname(__DIR__) . '/harness/SuiteWorker.php';
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';
require_once \dirname(__DIR__) . '/harness/Components.php';

// The component's classes, from the repository or from an installed component.
$component = \dirname(__DIR__, 2);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', is_dir($component . '/administrator/src') ? $component . '/administrator/src' : $component . '/src');

use Joomla\CMS\Component\ComponentRecord;
use Joomla\Database\Sqlite\SqliteDriver;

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

echo "A Super User of the run's own\n" . str_repeat('=', 70) . "\n";

/** The run this process is on, as IsolatedRun keeps it (a site's run records itself so): set, or none. */
$run = ['prefix' => 'zownshop000000_', 'site' => 'os_', 'log' => sys_get_temp_dir()];
$onRun = static function (?array $state): void {
    (new ReflectionProperty(IsolatedRun::class, 'run'))->setValue(null, $state);
};
$onRun($run);

/** Joomla's com_users with the settings given, in memory (harness Components). */
$usersParams = static function (array $params): void {
    Components::set(['com_users' => new ComponentRecord(['id' => 4, 'option' => 'com_users', 'enabled' => 1, 'params' => json_encode($params)])]);
};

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
        'CREATE TABLE `#__alfa_users` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `id_user` INTEGER NOT NULL, `note` TEXT NOT NULL DEFAULT \'\')',
        'CREATE TABLE `#__alfa_usergroups` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `usergroup_id` INTEGER NOT NULL, `prices_enable` INTEGER NOT NULL DEFAULT 0,'
        . ' `prices_display` TEXT NOT NULL)',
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
$check('[OS1] ★ with Alfa\'s customer record, one, as Alfa\'s sync writes it for a saved user', array_map(
    static fn (array $row): array => [(int) $row['id_user'], (string) $row['note']],
    $rows($db, '#__alfa_users', 'id_user = ' . $id),
), [[$id, '']]);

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
$counted = static fn (SqliteDriver $db): array => [\count($rows($db, '#__users')), \count($rows($db, '#__user_usergroup_map'))];
$before = $counted($db);
$bare = $site('{"core.login.site":{"6":1},"core.admin":{"8":0}}');
$onRun(null);
$offRun = $whyRefused(static fn () => OwnShop::superUser($db, 'off'));
$onRun($run);
$check('[OS4] ★ refused where no group is granted core.admin, and off a run and outside the seal, naming the suite; nothing written', [
    $whyRefused(static fn () => OwnShop::superUser($bare, 'bare')), $offRun[0], str_contains((string) ($offRun[1] ?? ''), 'own-shop-suite.php would make the Super User in the shop\'s own tables'),
    $counted($db), $counted($bare),
], [[true, 'OwnShop: the site\'s root grants core.admin to no group'], true, true, $before, [1, 1]]);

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

// ── OS6 ─────────────────────────────────────────────────────────────────────
echo "OS6 nothing taken away by hand\n";
$harnessSource = static fn (string $file): string => (string) file_get_contents(\dirname(__DIR__) . '/harness/' . $file);
$check('[OS6] ★ OwnShop deletes nothing and keeps no end of its own; ApiCall has no close()', [
    str_contains($harnessSource('OwnShop.php'), 'DELETE'), str_contains($harnessSource('OwnShop.php'), 'ProcessEnd'),
    str_contains($harnessSource('OwnShop.php'), 'register_shutdown_function'), str_contains($harnessSource('ApiCall.php'), 'function close('),
], [false, false, false, false]);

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

// ── OS8 ─────────────────────────────────────────────────────────────────────
echo "OS8 the fixtures act as it\n";
$db = $site();
$fixturesFor = static function (int $userId) use ($db): array {
    try {
        $fx = new InventoryFixtures(db: $db, token: 'OwnShopEight', superUserId: $userId);
    } catch (InvalidArgumentException $e) {
        return [false, $e->getMessage()];
    }

    return [true, $fx->operatorContext()->userId, $fx->superUserGroupId()];
};
$made = OwnShop::superUser($db, 'fixtures');
$refused = [false, 'InventoryFixtures: the operator must be the run\'s own Super User (OwnShop::superUser()), never a person of the shop.'];
$check('[OS8] ★ the fixtures act as the run\'s own Super User: the owner, a Super User of the shop, and an id the run never made are refused; the run\'s own is their operator, in the group OwnShop puts it in', [
    $fixturesFor(7), $fixturesFor($made + 1000), $fixturesFor($made),
], [$refused, $refused, [true, $made, 8]]);

// On a run the run's tables are the process's own: the fixtures hold no copy and seal nothing, and the operator begin()
// makes is a row of the run's users. OwnShop, asked under a seal while on the run, still writes the run's table.
$onTheRun = static function () use ($db): array|string {
    $fx = new InventoryFixtures(db: $db, token: 'OwnShopOnRun');

    try {
        $fx->begin();
        $operator = $fx->operator();

        return [
            $fx->begun(), ProcessSeam::holds('alfa_orders'), ProcessSeam::holds('users'), ProcessSeam::sealed(),
            \in_array($operator, OwnShop::superUsers(), true),
            (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__users') . ' WHERE ' . $db->quoteName('id') . ' = ' . $operator)->loadResult(),
        ];
    } catch (Throwable $e) {
        return 'threw ' . $e::class . ': ' . $e->getMessage();
    } finally {
        $fx->teardown();
    }
};
$sealedFlag = new ReflectionProperty(ProcessSeam::class, 'sealed');
$underSeal = static function () use ($db, $sealedFlag): array|string {
    $sealedFlag->setValue(null, true);

    try {
        $super = OwnShop::superUser($db, 'sealed-on-run');

        return [ProcessSeam::holds('users'), (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__users') . ' WHERE ' . $db->quoteName('id') . ' = ' . $super)->loadResult()];
    } catch (Throwable $e) {
        return 'threw ' . $e::class . ': ' . $e->getMessage();
    } finally {
        $sealedFlag->setValue(null, false);
    }
};
$check('[OS8] ★ on a run the fixtures hold no copy and seal nothing: begin() makes their operator in the run\'s users; OwnShop under a seal on the run engages no copy', [
    $onTheRun(), $underSeal(),
], [[true, false, false, false, true, 1], [false, 1]]);

// ── OS9 ─────────────────────────────────────────────────────────────────────
echo "OS9 the group of a user who registers\n";
$registered = static function (array $params) use ($usersParams): int|string {
    $usersParams($params);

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
    // The request's own process is on no run here: what is proven is ApiCall's reading of a process that threw.
    $onRun(null);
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
    $check('[OS10] ★ a request whose process threw before its application ran is no answer: one refusal, naming what it threw', substr($said, 0, \strlen($refusal)), $refusal);
    $onRun($run);
}

// A worker that does not start, and one that ends in the middle of a command (SuiteWorker): never read as an answer.
// The workers are on no run here: what is proven is SuiteWorker's reading of a process that threw.
$onRun(null);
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
$onRun($run);
$check('[OS10] ★ a worker that throws before its ready line does not start, naming what it threw; one that ends in the middle of a command gives no answer, naming what it threw', [
    str_starts_with($notReady, 'SuiteWorker: ' . basename($script) . ' did not start: '),
    str_contains($notReady, 'Uncaught RuntimeException: the worker stops before it is ready'),
    str_starts_with($midway, basename($script) . ' ended without its answer; it said: '),
    str_contains($midway, 'Uncaught RuntimeException: the worker stops in the middle of its command'),
], [true, true, true, true]);

// ── OS11 ────────────────────────────────────────────────────────────────────
echo "OS11 a customer of the run's own\n";
$usersParams(['new_usertype' => 12]);
$db = $site();
$buyer = OwnShop::customer($db, 'Buyer');
$user = $rows($db, '#__users', 'id = ' . $buyer)[0] ?? [];
$actors = (new ReflectionProperty(ShopChanges::class, 'actors'))->getValue();
$check('[OS11] ★ in the group com_users puts a user who registers in; not blocked, no system email, no activation, no reset asked, an address of a reserved domain, the run\'s name, a password no word verifies, on the fixture line, known to ShopChanges', [
    $rows($db, '#__user_usergroup_map', 'user_id = ' . $buyer),
    (int) $user['block'], (int) $user['sendEmail'], trim((string) $user['activation']) . (int) $user['requireReset'],
    (bool) preg_match('/^alfa-run-buyer-[0-9a-f]{8}@alfa-test-run\.invalid$/', (string) $user['email']),
    str_starts_with((string) $user['name'], 'Alfa test run buyer-'),
    password_verify('', (string) $user['password']) || password_verify((string) $user['username'], (string) $user['password']),
    \in_array((string) $buyer, FixtureIds::of('users'), true), isset($actors[$buyer]),
], [[['user_id' => $buyer, 'group_id' => 12]], 0, 0, '0', true, true, false, true, true]);
$super = OwnShop::superUser($db, 'beside');
$check('[OS11] ★ never among the run\'s Super Users: the fixtures refuse it as their operator', [
    \in_array($super, OwnShop::superUsers(), true), \in_array($buyer, OwnShop::superUsers(), true), $fixturesFor($buyer),
], [true, false, $refused]);
$before = $counted($db);
$usersParams([]);
$noGroup = $whyRefused(static fn () => OwnShop::customer($db, 'nogroup'));
$usersParams(['new_usertype' => 12]);
$check('[OS11] ★ refused where com_users names no group; nothing written', [$noGroup, $counted($db)], [
    [true, 'OwnShop: com_users names no group for a user who registers (new_usertype)'], $before,
]);

// ── OS13 ────────────────────────────────────────────────────────────────────
echo "OS13 a group and an account of the run's own\n";
$db = $site();
$tree = static fn (SqliteDriver $db): array => $rows($db, '#__usergroups', 'id <= 8');
$shopTree = $tree($db);
$runGroup = OwnShop::group($db, 'Staff 13');
$made = $rows($db, '#__usergroups', 'id = ' . $runGroup)[0] ?? [];
$staff = OwnShop::account($db, 'Staff 13', [$runGroup, 2], blocked: true);
$open = OwnShop::account($db, 'Open 13', [2]);
$staffRow = $rows($db, '#__users', 'id = ' . $staff)[0] ?? [];
$check('[OS13] ★ the group: a child of the root, numbered after the last rgt, the run\'s title, on the fixture line; every shop group\'s lft and rgt as they were', [
    (int) $made['parent_id'], (int) $made['lft'], (int) $made['rgt'], (bool) preg_match('/^Alfa test run staff13-[0-9a-f]{8}$/', (string) $made['title']),
    \in_array((string) $runGroup, FixtureIds::of('usergroups'), true), $tree($db) === $shopTree,
], [1, 11, 12, true, true, true]);
$check('[OS13] ★ with Alfa\'s settings of the group, one row, its prices not its own, as Alfa\'s sync writes them for a saved group', array_map(
    static fn (array $row): array => [(int) $row['usergroup_id'], (int) $row['prices_enable'], \is_array(json_decode((string) $row['prices_display'], true))],
    $rows($db, '#__alfa_usergroups', 'usergroup_id = ' . $runGroup),
), [[$runGroup, 0, true]]);
$check('[OS13] ★ the account: in the groups given, blocked when asked and only then, made as the Super User is, never among the run\'s Super Users', [
    array_map('intval', array_column($rows($db, '#__user_usergroup_map', 'user_id = ' . $staff . ' ORDER BY group_id'), 'group_id')),
    (int) $staffRow['block'], (int) ($rows($db, '#__users', 'id = ' . $open)[0]['block'] ?? -1),
    (int) $staffRow['sendEmail'], trim((string) $staffRow['activation']) . (int) $staffRow['requireReset'],
    (bool) preg_match('/^alfa-run-staff13-[0-9a-f]{8}@alfa-test-run\.invalid$/', (string) $staffRow['email']),
    password_verify('', (string) $staffRow['password']), array_values(array_intersect(OwnShop::superUsers(), [$staff, $open])),
], [[2, $runGroup], 1, 0, 0, '0', true, false, []]);
$noGroup = static function (array $groups) use ($db): string {
    try {
        OwnShop::account($db, 'nogroup', $groups);

        return 'made';
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }
};
$before = $counted($db);
$check('[OS13] ★ an account without a group, or with one that is not an id, is refused; nothing written', [
    $noGroup([]), $noGroup(['2']), $noGroup([0]), $counted($db),
], ['OwnShop: an account is in one group or more, each by its id', 'OwnShop: an account is in one group or more, each by its id',
    'OwnShop: an account is in one group or more, each by its id', $before]);
$onRun(null);

echo "\nown shop: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
