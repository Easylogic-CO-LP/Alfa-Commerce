<?php

/**
 * A SUITE ACTS AS A SUPER USER OF ITS OWN, AND TAKES IT AWAY AGAIN.
 *
 * tests/harness/OwnShop.php makes a Super User of the run's own, which the suites and the REST requests (ApiCall) act
 * as, in place of the shop's first Super User (on the demo the owner's account).
 *
 *   [OS1] ★ the user: in the group the site's root grants core.admin, not blocked, no system email, a password reset
 *         required, a password no word given verifies, an address of a reserved domain, its name and username the
 *         run's; recorded on the run's fixture line and known to ShopChanges as a user the run acted as
 *   [OS2] ★ remove(): the user, its group links, its profile rows and its action log rows go; a person's rows stay;
 *         a user the run did not make is never touched
 *   [OS3] cleanup(): every user the run made and has not removed goes, and nothing of them is left
 *   [OS4] ★ refused while the process holds a copy of the users or their groups (ProcessSeam), and on a site whose
 *         root grants core.admin to no group; nothing is written
 *   [OS5] ★ ApiCall acts as the run's own Super User: open() makes it with an enabled token of its own, the token the
 *         one the site's secret signs; close() removes the user and its token; no other user's row is read or written
 *   [OS6] ★ a census does not count the run's own users (BackgroundTables::rows()): one made between two counts, with
 *         its group link, a token and an action log row, leaves every count as it was, and so does its removal; a
 *         person's new row is counted; a row of a user the run removed, still there, is counted as a leak (build 74:
 *         checkout-field-delete made its user after its first count, and #__users and its groups were one row up)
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
require \dirname(__DIR__) . '/harness/ProcessSeam.php';
require \dirname(__DIR__) . '/harness/OwnShop.php';
require \dirname(__DIR__) . '/harness/ApiCall.php';
require \dirname(__DIR__) . '/harness/BackgroundTables.php';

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
        'CREATE TABLE `#__assets` (`id` INTEGER PRIMARY KEY, `parent_id` INTEGER NOT NULL, `rules` TEXT NOT NULL)',
        "INSERT INTO `#__users` (`id`, `name`, `username`, `email`, `password`, `registerDate`, `params`) VALUES (7, 'The owner', 'owner', 'owner@shop.example', 'x', '2024-01-01 00:00:00', '{}')",
        'INSERT INTO `#__user_usergroup_map` VALUES (7, 8)',
        "INSERT INTO `#__user_profiles` VALUES (7, 'joomlatoken.token', 'his own', 1), (7, 'joomlatoken.enabled', '1', 2)",
        "INSERT INTO `#__action_logs` (`user_id`, `message`) VALUES (7, 'his work')",
        'INSERT INTO `#__assets` VALUES (1, 0, ' . $db->quote($rules) . '), (2, 1, ' . $db->quote('{"core.admin":{"3":1}}') . ')',
    ] as $statement) {
        $db->setQuery($statement)->execute();
    }

    return $db;
};
$rows = static fn (SqliteDriver $db, string $table, string $where = '1 = 1'): array => $db->setQuery('SELECT * FROM ' . $db->quoteName($table) . ' WHERE ' . $where)->loadAssocList();
$theOwner = static fn (SqliteDriver $db): array => [
    $rows($db, '#__users', 'id = 7'), $rows($db, '#__user_usergroup_map', 'user_id = 7'), $rows($db, '#__user_profiles', 'user_id = 7'), $rows($db, '#__action_logs', 'user_id = 7'),
];

// ── OS1 ─────────────────────────────────────────────────────────────────────
echo "OS1 the user\n";
$db = $site();
$owner = $theOwner($db);
$id = OwnShop::superUser($db, 'Run 1');
$user = $rows($db, '#__users', 'id = ' . $id)[0] ?? [];
$check('[OS1] ★ in the group the root grants core.admin; not blocked, no system email, a reset required, an address of a reserved domain, the run\'s name', [
    $rows($db, '#__user_usergroup_map', 'user_id = ' . $id),
    (int) $user['block'], (int) $user['sendEmail'], (int) $user['requireReset'],
    (bool) preg_match('/^alfa-run-run1-[0-9a-f]{8}@alfa-test-run\.invalid$/', (string) $user['email']),
    (bool) preg_match('/^alfa-run-run1-[0-9a-f]{8}$/', (string) $user['username']),
    str_starts_with((string) $user['name'], 'Alfa test run run1-'),
], [[['user_id' => $id, 'group_id' => 8]], 0, 0, 1, true, true, true]);
$check('[OS1] ★ a password no word given verifies: a hash, not of an empty word nor of its own name', [
    password_get_info((string) $user['password'])['algo'] !== null, password_verify('', (string) $user['password']), password_verify((string) $user['username'], (string) $user['password']),
], [true, false, false]);
$actors = (new ReflectionProperty(ShopChanges::class, 'actors'))->getValue();
$check('[OS1] recorded on the run\'s fixture line and known to ShopChanges as a user the run acted as', [\in_array((string) $id, FixtureIds::of('users'), true), isset($actors[$id])], [true, true]);

// ── OS2 ─────────────────────────────────────────────────────────────────────
echo "OS2 remove()\n";
$db->setQuery("INSERT INTO `#__user_profiles` VALUES ({$id}, 'joomlatoken.token', 'run', 1)")->execute();
$db->setQuery("INSERT INTO `#__action_logs` (`user_id`, `message`) VALUES ({$id}, 'the run''s work')")->execute();
OwnShop::remove($db, $id);
OwnShop::remove($db, 7);
$check('[OS2] ★ the user, its group links, its profile rows and its action log rows go; the owner\'s rows stay, though asked to remove him', [
    $rows($db, '#__users', 'id = ' . $id), $rows($db, '#__user_usergroup_map', 'user_id = ' . $id), $rows($db, '#__user_profiles', 'user_id = ' . $id), $rows($db, '#__action_logs', 'user_id = ' . $id), $theOwner($db),
], [[], [], [], [], $owner]);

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
$refused = static function (callable $make): array {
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
$heldUsers = $refused(static fn () => OwnShop::superUser($db, 'seam'));
$seamTables->setValue(null, ['user_usergroup_map' => true]);
$heldMap = $refused(static fn () => OwnShop::superUser($db, 'seam'));
$seamTables->setValue(null, []);
$bare = $site('{"core.login.site":{"6":1},"core.admin":{"8":0}}');
$check('[OS4] ★ refused while the process holds a copy of the users or of their groups, and where no group is granted core.admin; nothing written', [
    $heldUsers, $heldMap, $refused(static fn () => OwnShop::superUser($bare, 'bare')), $counted($db), $counted($bare),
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

echo "\nown shop: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
