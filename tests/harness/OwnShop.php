<?php

/**
 * A suite acts as a Super User of its own, never as a person of the shop.
 *
 * WHY THIS EXISTS. The suites acted as the shop's first active Super User: on the demo the owner's own account, on a
 * site laid fresh the installer's. Every record a run made or changed carried that person's name (created_by,
 * modified_by, the API's token on his account), a census could not tell the run's change from his own work in the
 * admin, and a site whose first Super User was blocked, or had switched his API token off, could not run the suites.
 *
 * WHAT IT DOES. superUser() makes a user of the run's own in the group the site's root grants core.admin (Joomla's
 * Super Users), and answers its id. Nobody can sign in as it with a password: its password is the hash of random bytes
 * that are never kept. It receives no system email and its address is of a reserved domain. It is not blocked, needs no
 * activation and is asked for no password reset, as Joomla's API token sign-in requires
 * (plugins/api-authentication/token, Token.php refuses a user with any of the three): the run's REST requests sign in
 * with its token (ApiCall). Build 74: with a reset asked, every REST suite was answered 401. The id is
 * recorded on the run's "fixture ids:" line (users=...) and given to ShopChanges as a user the run acted as and made,
 * so no change of it is ever taken for a person's. remove() takes one away again; cleanup() takes every one this run
 * made, with its group links, its profile rows (an API token) and the action log rows it wrote, and answers what is
 * still there. cleanup() is kept for the end of the process that made the first one (harness ProcessEnd), after
 * every shutdown function the suite registers, however the process ends but by SIGKILL, so a run that stops early or is
 * stopped leaves none behind; a run that is killed prints their ids. On a run of
 * its own tables (onRun(): harness IsolatedRun) nothing is queued: the run's drop takes the users and the groups with
 * every other table of the run, the one end there is (queuesOwnEnd()).
 *
 * WHERE ITS ROWS ARE. A maker never writes the shop's own tables. On a run of its own tables (onRun(): harness
 * IsolatedRun) its rows are the run's, made as on any site and dropped with the run. Off a run, while this process
 * is sealed (harness ProcessSeam::sealed()), they are made in this process's copies: the user, its group links
 * and its profile rows in copies of users, user_usergroup_map and user_profiles, a group by ProcessSeam::group() in
 * the copy of the tree, the maker engaging the copies it needs; they go with the connection. On a site laid fresh for
 * the run (harness DisposableSite) they are real rows, taken away as below. Anywhere else every maker refuses before
 * it writes, naming the suite: a suite that makes a user is on a run or under the seal, so a maker a grep never sees
 * can never leave a row in the shop's tables. A user of the copies is never seen by a process the suite starts (an
 * API request, a page): a suite that needs that is on a run.
 *
 * A CUSTOMER. customer() makes a user of the run's own as superUser() does, in the group com_users puts a user who
 * registers in (registeredGroup()): the account a suite gives its own order, and signs in as by its id, where the
 * suites read the site's first active user. It is listed with the run's users (users()), counted out of a census and
 * taken away with them, and never among its Super Users (superUsers()), so nothing that needs a Super User of the run
 * accepts it.
 *
 * AN ACCOUNT. account() makes a user of the run's own as superUser() does, in the groups a suite names (a group of the
 * site's, read as below, or one of the run's own), blocked when asked: a staff account, a blocked one, one whose other
 * group denies what the first allows. It is listed with the run's users and never among its Super Users.
 *
 * GROUPS. group() makes a group of the run's own in the shop's own group table, so real users of the run's can be
 * mapped to it: a child of the root group by its parent, numbered after the last rgt of the tree, with no rebuild.
 * Joomla keeps the groups as a nested set, and storing a group through its Table rebuilds the whole set, rewriting lft
 * and rgt of every group of the shop's; this one is written by SQL and moves none of them. Placed after the root's own
 * range, it inherits nothing by lft and rgt (Access::getGroupsByUser(), the price contexts' lineage), while its path by
 * parent (UserGroupsHelper) runs through the root. A suite whose arm depends on what a group inherits (view levels, a
 * group price's lineage) maps its run's accounts to the shop's real groups, read and never changed, as scope-guard's
 * [SG13] does, and never to a group of the run's. A group a suite needs placed inside the tree is made by
 * ProcessSeam::group(), in this process's copy of the tree. A group of the site's own is read, never named by its
 * number: superUsersGroup() the one the root grants core.admin, registeredGroup() the one com_users puts a user who
 * registers in, a customer's. cleanup() takes the run's groups with its users, and their links (WHERE ITS ROWS ARE: a
 * real row is the disposable site's only; the copies and the run's tables have no cleanup of their own).
 *
 * WHO CALLS IT. A suite that acts as a Super User, and ApiCall, whose token is this user's:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
 *   $superId = OwnShop::superUser($db, $runTag);
 *   $app->loadIdentity($container->get(UserFactoryInterface::class)->loadUserById($superId));
 *   ...
 *   check('...', OwnShop::cleanup($db), []);       // in the teardown, or left to the end of the run
 *
 * A census of the site's tables (BackgroundTables::census() and ::rows()) does not count the rows of the users this run
 * made and has not removed, in the tables of TABLES, nor those of its groups, in the tables of GROUP_TABLES (notOwn()):
 * they are the run's own by construction, and this class takes them away at the end of the process. So a suite makes its user wherever it needs it, before its first count or after it,
 * and a row of a user it removed, still there, is counted as any other leak (build 74: checkout-field-delete made its
 * user after its first count and found #__users and #__user_usergroup_map one row up).
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/ProcessEnd.php';
require_once __DIR__ . '/FixtureIds.php';
require_once __DIR__ . '/ShopChanges.php';
require_once __DIR__ . '/BackgroundTables.php';
require_once __DIR__ . '/DisposableSite.php';

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

final class OwnShop
{
    /** The domain of the run's users' addresses: reserved, so no mail can reach one (RFC 2606). */
    public const DOMAIN = 'alfa-test-run.invalid';

    /**
     * The tables a user of the run's has rows in, without the prefix, by the column that names the user: what remove()
     * takes away, and what a census does not count of the run's users. The shop's queue names by created_by who queued
     * a single or a job: what a request or a write as the run's user owed the background is the run's, in any state.
     * remove() also takes the tasks about a record the run made, whoever queued them (BackgroundTables::aboutRun()).
     *
     * @var array<string, string>
     */
    public const TABLES = ['user_usergroup_map' => 'user_id', 'user_profiles' => 'user_id', 'action_logs' => 'user_id', self::QUEUE => 'created_by', 'users' => 'id'];

    /**
     * The tables a group of the run's has rows in, without the prefix, by the column that names the group: what
     * cleanup() takes away with it, and what a census does not count of the run's groups.
     *
     * @var array<string, string>
     */
    public const GROUP_TABLES = ['user_usergroup_map' => 'group_id', 'usergroups' => 'id'];

    /** The shop's queue, without the site's prefix. */
    private const QUEUE = 'alfa_tasks';

    /** @var array<int, string> The users this run made and has not removed, each 'super', 'customer' or 'account'. */
    private static array $users = [];

    /** @var array<int, true> The groups this run made and has not removed. */
    private static array $groups = [];

    /** @var int|null The process that queued the cleanup. */
    private static ?int $owner = null;

    /** @var array<int, true> The users and groups made in this process's copies (WHERE ITS ROWS ARE), by id. */
    private static array $copied = [];

    /** The user tables a user of the copies has rows in, without the prefix. */
    private const USER_COPIES = ['users', 'user_usergroup_map', 'user_profiles'];

    /**
     * A Super User of this run's own.
     *
     * @param DatabaseInterface $db The suite's driver.
     * @param string $tag The run's tag, carried in the user's name and username.
     *
     * @return int The user's id.
     *
     * @throws RuntimeException When the site's root grants core.admin to no group, or this process holds a copy of the
     *                          users or of their groups.
     */
    public static function superUser(DatabaseInterface $db, string $tag): int
    {
        return self::make(db: $db, tag: $tag, kind: 'super');
    }

    /**
     * A customer of this run's own: a registered user, in the group com_users puts a user who registers in.
     *
     * @param DatabaseInterface $db The suite's driver.
     * @param string $tag The run's tag, carried in the user's name and username.
     *
     * @return int The user's id.
     *
     * @throws RuntimeException When com_users names no group for a user who registers, or this process holds a copy of
     *                          the users or of their groups.
     */
    public static function customer(DatabaseInterface $db, string $tag): int
    {
        return self::make(db: $db, tag: $tag, kind: 'customer');
    }

    /**
     * An account of this run's own in the groups given, blocked when asked.
     *
     * @param DatabaseInterface $db      The suite's driver.
     * @param string            $tag     The run's tag, carried in the user's name and username.
     * @param list<int>         $groups  The groups it is in: the site's (read, never named by number) or the run's own.
     * @param bool              $blocked Whether it is blocked.
     *
     * @return int The user's id.
     *
     * @throws InvalidArgumentException When no group is given, or one is not an id.
     * @throws RuntimeException         When this process holds a copy of the users or of their groups.
     */
    public static function account(DatabaseInterface $db, string $tag, array $groups, bool $blocked = false): int
    {
        if ($groups === [] || array_filter($groups, static fn ($group): bool => !\is_int($group) || $group <= 0) !== []) {
            throw new InvalidArgumentException('OwnShop: an account is in one group or more, each by its id');
        }

        return self::make(db: $db, tag: $tag, kind: 'account', groups: array_values(array_unique($groups)), block: $blocked ? 1 : 0);
    }

    /**
     * A group of this run's own in the shop's own group table: a child of the root group, numbered after the last rgt of
     * the tree, the tree not rebuilt (the header, GROUPS).
     *
     * @param DatabaseInterface $db  The suite's driver.
     * @param string            $tag The run's tag, carried in the group's title.
     *
     * @return int The group's id.
     *
     * @throws RuntimeException When this process holds a copy of the groups, or the site has no root group.
     */
    public static function group(DatabaseInterface $db, string $tag): int
    {
        $where = self::where(db: $db, what: 'a group');
        $groups = $db->quoteName('#__usergroups');
        $root = (int) $db->setQuery('SELECT ' . $db->quoteName('id') . ' FROM ' . $groups . ' WHERE ' . $db->quoteName('parent_id') . ' = 0 ORDER BY ' . $db->quoteName('lft'), 0, 1)->loadResult();

        if ($root <= 0) {
            throw new RuntimeException('OwnShop: the site has no root group');
        }

        $name = preg_replace('/[^a-z0-9-]/', '', strtolower($tag)) ?: 'run';
        $title = 'Alfa test run ' . $name . '-' . bin2hex(random_bytes(4));

        if ($where === 'copies') {
            ProcessSeam::engage($db, 'usergroups', 'user_usergroup_map');
            $id = ProcessSeam::group($title, $root);
            self::$groups[$id] = true;
            self::$copied[$id] = true;

            return $id;
        }

        $last = (int) $db->setQuery('SELECT MAX(' . $db->quoteName('rgt') . ') FROM ' . $groups)->loadResult();
        $row = (object) ['parent_id' => $root, 'lft' => $last + 1, 'rgt' => $last + 2, 'title' => $title];
        $db->insertObject('#__usergroups', $row, 'id');
        $id = (int) $row->id;

        if ($id <= 0) {
            throw new RuntimeException('OwnShop: the group was not made');
        }

        self::$groups[$id] = true;
        FixtureIds::id('usergroups', $id);
        self::queue();

        return $id;
    }

    /**
     * A user of this run's own: a Super User, a customer, or an account in the groups given.
     *
     * @param DatabaseInterface $db     The suite's driver.
     * @param string            $tag    The run's tag, carried in the user's name and username.
     * @param string            $kind   'super', 'customer' or 'account'.
     * @param list<int>         $groups An account's groups; a Super User's and a customer's are read.
     * @param int               $block  1 for a blocked account.
     *
     * @return int The user's id.
     */
    private static function make(DatabaseInterface $db, string $tag, string $kind, array $groups = [], int $block = 0): int
    {
        $who = ['super' => 'the Super User', 'customer' => 'the customer', 'account' => 'the account'][$kind];
        $where = self::where(db: $db, what: $who);

        $groups = match ($kind) {
            'super' => [self::superUsersGroup(db: $db)],
            'customer' => [self::registeredGroup()],
            default => $groups,
        };
        $name = preg_replace('/[^a-z0-9-]/', '', strtolower($tag)) ?: 'run';
        $unique = $name . '-' . bin2hex(random_bytes(4));
        $user = (object) [
            'name' => 'Alfa test run ' . $unique,
            'username' => 'alfa-run-' . $unique,
            'email' => 'alfa-run-' . $unique . '@' . self::DOMAIN,
            'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
            'block' => $block,
            'sendEmail' => 0,
            'registerDate' => gmdate('Y-m-d H:i:s'),
            'activation' => '',
            'params' => '{}',
            'requireReset' => 0,
            'otpKey' => '',
            'otep' => '',
        ];
        if ($where === 'copies') {
            ProcessSeam::engage($db, ...self::USER_COPIES);
            $id = ProcessSeam::insert('users', (array) $user);

            foreach ($groups as $group) {
                ProcessSeam::link('user_usergroup_map', ['user_id' => $id, 'group_id' => $group]);
            }

            self::$users[$id] = $kind;
            self::$copied[$id] = true;
            ShopChanges::actedAs($id);

            return $id;
        }

        $db->insertObject('#__users', $user, 'id');
        $id = (int) $user->id;

        if ($id <= 0) {
            throw new RuntimeException('OwnShop: ' . $who . ' was not made');
        }

        self::$users[$id] = $kind;
        FixtureIds::id('users', $id);
        ShopChanges::actedAs($id);
        self::queue();

        foreach ($groups as $group) {
            $db->setQuery('INSERT INTO ' . $db->quoteName('#__user_usergroup_map') . ' (' . $db->quoteName('user_id') . ', ' . $db->quoteName('group_id') . ') VALUES (' . $id . ', ' . (int) $group . ')')->execute();
        }

        return $id;
    }

    /**
     * The group the site's root grants core.admin: Joomla's Super Users.
     *
     * @param DatabaseInterface $db The suite's driver.
     *
     * @throws RuntimeException When the root grants it to no group.
     */
    public static function superUsersGroup(DatabaseInterface $db): int
    {
        $rules = json_decode((string) $db->setQuery(
            'SELECT ' . $db->quoteName('rules') . ' FROM ' . $db->quoteName('#__assets') . ' WHERE ' . $db->quoteName('parent_id') . ' = 0 ORDER BY ' . $db->quoteName('id'),
            0,
            1,
        )->loadResult(), true);
        $groups = array_keys(array_filter((array) ($rules['core.admin'] ?? []), static fn ($allowed): bool => (int) $allowed === 1));
        sort($groups);

        if ($groups === [] || (int) $groups[0] <= 0) {
            throw new RuntimeException('OwnShop: the site\'s root grants core.admin to no group');
        }

        return (int) $groups[0];
    }

    /**
     * The group Joomla puts a user who registers in: com_users' New User Registration Group (new_usertype), as the
     * site sets it. A suite that makes a customer of its own puts it there, never in a group named by its number.
     *
     * @throws RuntimeException When com_users names no such group.
     */
    public static function registeredGroup(): int
    {
        $group = (int) ComponentHelper::getParams('com_users')->get('new_usertype');

        if ($group <= 0) {
            throw new RuntimeException('OwnShop: com_users names no group for a user who registers (new_usertype)');
        }

        return $group;
    }

    /**
     * Remove one user this run made, with its group links, its profile rows, the action log rows it wrote and the
     * singles and jobs it queued, in any state (the shop's runner may have run them on the run's rows; the rows they
     * leave are the run's), and the singles and jobs about a record the run made, whoever queued them: a task the
     * shop's work queued about the run's order with no user names the run by its subject alone
     * (BackgroundTables::aboutRun(), read as ShopChanges::namesRun() reads a task).
     *
     * A user the run did not make is never touched.
     *
     * @param DatabaseInterface $db The suite's driver.
     * @param int $userId The user.
     *
     * @return void
     */
    public static function remove(DatabaseInterface $db, int $userId): void
    {
        if (!isset(self::$users[$userId])) {
            return;
        }

        // A user of the copies goes with the connection: no real row names it.
        if (isset(self::$copied[$userId])) {
            unset(self::$users[$userId], self::$copied[$userId]);

            return;
        }

        foreach (self::TABLES as $table => $column) {
            $db->setQuery('DELETE FROM ' . $db->quoteName('#__' . $table) . ' WHERE ' . $db->quoteName($column) . ' = ' . $userId)->execute();
        }

        $about = BackgroundTables::aboutRun(db: $db);

        if ($about !== '') {
            $db->setQuery('DELETE FROM ' . $db->quoteName('#__' . self::QUEUE) . ' WHERE ' . $about)->execute();
        }

        unset(self::$users[$userId]);
    }

    /**
     * Remove every user and every group this run made and has not removed, and say what of them is still there, the
     * tasks about a record the run made counted with the queue's.
     *
     * @param DatabaseInterface $db The suite's driver.
     *
     * @return array<string, int> Per table, the rows of the run's users and groups still there (empty when clean).
     */
    public static function cleanup(DatabaseInterface $db): array
    {
        // The real rows alone: a user or a group of the copies has none (remove() takes the users of the copies too).
        $ids = array_keys(array_diff_key(self::$users, self::$copied));

        foreach (array_keys(self::$users) as $id) {
            self::remove(db: $db, userId: $id);
        }

        $groups = array_keys(array_diff_key(self::$groups, self::$copied));
        self::$groups = [];
        self::$copied = [];

        // The run's groups after its users: their links first, then the groups. No other group's row is written.
        foreach ($groups === [] ? [] : self::GROUP_TABLES as $table => $column) {
            $db->setQuery('DELETE FROM ' . $db->quoteName('#__' . $table) . ' WHERE ' . $db->quoteName($column) . ' IN (' . implode(',', $groups) . ')')->execute();
        }

        $left = [];
        $about = BackgroundTables::aboutRun(db: $db);

        foreach ($ids === [] ? [] : self::TABLES as $table => $column) {
            $where = $db->quoteName($column) . ' IN (' . implode(',', $ids) . ')' . ($table === self::QUEUE && $about !== '' ? ' OR ' . $about : '');
            $count = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__' . $table) . ' WHERE ' . $where)->loadResult();

            if ($count > 0) {
                $left['#__' . $table] = $count;
            }
        }

        foreach ($groups === [] ? [] : self::GROUP_TABLES as $table => $column) {
            $count = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__' . $table) . ' WHERE ' . $db->quoteName($column) . ' IN (' . implode(',', $groups) . ')')->loadResult();

            if ($count > 0) {
                $left['#__' . $table] = ($left['#__' . $table] ?? 0) + $count;
            }
        }

        return $left;
    }

    /**
     * What leaves the rows of the run's own users and groups out of a count of a table (BackgroundTables::rows()): a
     * condition on the column that names them, or '' when the table holds none of theirs.
     *
     * @param DatabaseInterface $db    The connection the count runs on.
     * @param string            $table The table, without the prefix.
     *
     * @return string
     */
    public static function notOwn(DatabaseInterface $db, string $table): string
    {
        $not = [];

        foreach ([[self::TABLES, array_keys(array_diff_key(self::$users, self::$copied))], [self::GROUP_TABLES, array_keys(array_diff_key(self::$groups, self::$copied))]] as [$tables, $ids]) {
            if ($ids !== [] && isset($tables[$table])) {
                $not[] = $db->quoteName($tables[$table]) . ' NOT IN (' . implode(',', $ids) . ')';
            }
        }

        return implode(' AND ', $not);
    }

    /**
     * The groups this run made and has not removed.
     *
     * @return list<int>
     */
    public static function groups(): array
    {
        return array_keys(self::$groups);
    }

    /**
     * The users this run made and has not removed.
     *
     * @return list<int>
     */
    public static function users(): array
    {
        return array_keys(self::$users);
    }

    /**
     * The Super Users this run made and has not removed (superUser()), without its customers.
     *
     * @return list<int>
     */
    public static function superUsers(): array
    {
        return array_keys(array_filter(self::$users, static fn (string $kind): bool => $kind === 'super'));
    }

    /**
     * Whether this process is on a run of its own tables (harness IsolatedRun, on a site): the run's end drops them
     * whole, the rows of the run's helpers with them, so no helper queues an end of its own there.
     *
     * @return bool True on a run.
     *
     * @since  2.3.0
     */
    public static function onRun(): bool
    {
        return class_exists('IsolatedRun', false) && IsolatedRun::site() !== null;
    }

    /**
     * Where a maker writes (the header, WHERE ITS ROWS ARE): 'run' on a run of its own tables, 'copies' while this
     * process is sealed, 'site' on a site laid fresh for the run; anywhere else it refuses.
     *
     * @param DatabaseInterface $db   The suite's driver.
     * @param string            $what What the maker makes, as the refusal names it.
     *
     * @return 'run'|'copies'|'site'
     *
     * @throws RuntimeException When the process is on no run, is not sealed and the site is not one laid fresh for the
     *                          run: the refusal names the suite.
     */
    private static function where(DatabaseInterface $db, string $what): string
    {
        if (self::onRun()) {
            return 'run';
        }

        if (class_exists('ProcessSeam', false) && ProcessSeam::sealed()) {
            return 'copies';
        }

        // The site's database as its configuration names it; with no configuration loaded there is no site to lay.
        $database = class_exists('JConfig', false) ? (string) (new \JConfig())->db : '';

        if ($database !== '' && DisposableSite::refusal(root: JPATH_ROOT, database: $database, prefix: $db->getPrefix()) === null) {
            return 'site';
        }

        $suite = basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? $_SERVER['argv'][0] ?? 'the suite'));

        throw new RuntimeException('OwnShop: ' . $suite . ' would make ' . $what . ' in the shop\'s own tables. A suite makes'
            . ' its users and groups on a run of its own tables (IsolatedRun) or under the seal, in its copies (ProcessSeam),'
            . ' never in the shop\'s');
    }

    /**
     * Whether this process queued cleanup() for its end: once it made a user or a group, and never on a run (onRun()).
     *
     * @return bool True when it is queued.
     *
     * @since  2.3.0
     */
    public static function queuesOwnEnd(): bool
    {
        return self::$owner !== null;
    }

    /**
     * Keep the cleanup for the end of the process that made the first user, once: after every shutdown function the
     * suite registers, however the process ends but by SIGKILL, and only in that process (harness ProcessEnd).
     */
    private static function queue(): void
    {
        if (self::$owner !== null || self::onRun()) {
            return;
        }

        self::$owner = getmypid();
        ProcessEnd::last(what: 'the users and groups OwnShop made', work: static function (): void {
            if (self::$users !== [] || self::$groups !== []) {
                self::cleanup(Factory::getContainer()->get('DatabaseDriver'));
            }
        });
    }
}
