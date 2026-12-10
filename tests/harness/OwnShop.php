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
 * recorded on the run's "fixture ids:" line (users=...) on a run and given to ShopChanges as a user the run acted as
 * and made, so no change of it is ever taken for a person's. Nothing of it is taken away by this class: its rows are
 * the run's or the copies', and go with them (WHERE ITS ROWS ARE).
 *
 * WHERE ITS ROWS ARE. A maker never writes the shop's own tables. On a run of its own tables (onRun(): harness
 * IsolatedRun) its rows are the run's, made as on any site and dropped with the run. Off a run, while this process
 * is sealed (harness ProcessSeam::sealed()), they are made in this process's copies of every table a save writes
 * (USER_TABLES, GROUP_TABLES), the maker engaging them: the user, its group links and its profile rows, a group by
 * ProcessSeam::group() in the copy of the tree; they go with the connection. Either way a user has Alfa's customer
 * record and a group Alfa's settings of it, written by Alfa's own sync (SyncHelper), as a save in the admin leaves
 * them (build 87: a suite's own customer record was refused under the seal). Anywhere else, a site
 * laid fresh for the run too, every maker refuses before it writes, naming the suite: a suite that makes a user is on
 * a run or under the seal, so a maker a grep never sees can never leave a row in any site's tables, and no census has
 * a user of the run's to leave out. A user of the copies is never seen by a process the suite starts (an
 * API request, a page): a suite that needs that is on a run.
 *
 * A CUSTOMER. customer() makes a user of the run's own as superUser() does, in the group com_users puts a user who
 * registers in (registeredGroup()): the account a suite gives its own order, and signs in as by its id, where the
 * suites read the site's first active user. It is never among the run's Super Users (superUsers()), so nothing that
 * needs a Super User of the run accepts it.
 *
 * AN ACCOUNT. account() makes a user of the run's own as superUser() does, in the groups a suite names (a group of the
 * site's, read as below, or one of the run's own), blocked when asked: a staff account, a blocked one, one whose other
 * group denies what the first allows. It is never among the run's Super Users.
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
 * registers in, a customer's.
 *
 * WHO CALLS IT. A suite that acts as a Super User, and ApiCall, whose token is this user's:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
 *   $superId = OwnShop::superUser($db, $runTag);
 *   $app->loadIdentity($container->get(UserFactoryInterface::class)->loadUserById($superId));
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/FixtureIds.php';
require_once __DIR__ . '/ShopChanges.php';

use Alfa\Component\Alfa\Administrator\Helper\SyncHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

final class OwnShop
{
    /** The domain of the run's users' addresses: reserved, so no mail can reach one (RFC 2606). */
    public const DOMAIN = 'alfa-test-run.invalid';

    /** @var array<int, string> The users this run made, each 'super', 'customer' or 'account'. */
    private static array $users = [];

    /**
     * The tables a user's save writes, without the prefix: Joomla's account, its group links and profile rows, and
     * Alfa's customer record, which Alfa's sync writes for every saved user (SyncHelper::insertAlfaUser(), from
     * onUserAfterSave). A user of the copies is made in copies of them all; a user of the run's has a row in each its
     * kind needs, as a save leaves it.
     *
     * @var list<string>
     */
    public const USER_TABLES = ['users', 'user_usergroup_map', 'user_profiles', 'alfa_users'];

    /**
     * The tables a group's save writes, without the prefix: Joomla's tree, the links to it, and Alfa's settings of the
     * group, which Alfa's sync writes for every saved group (SyncHelper::insertAlfaUsergroup(), from
     * onUserAfterSaveGroup).
     *
     * @var list<string>
     */
    public const GROUP_TABLES = ['usergroups', 'user_usergroup_map', 'alfa_usergroups'];

    /**
     * A Super User of this run's own.
     *
     * @param DatabaseInterface $db The suite's driver.
     * @param string $tag The run's tag, carried in the user's name and username.
     *
     * @return int The user's id.
     *
     * @throws RuntimeException When the site's root grants core.admin to no group, or the process is on no run and is
     *                          not sealed (the header, WHERE ITS ROWS ARE).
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
     * @throws RuntimeException When com_users names no group for a user who registers, or the process is on no run and
     *                          is not sealed (the header, WHERE ITS ROWS ARE).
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
     * @throws RuntimeException         When the process is on no run and is not sealed (WHERE ITS ROWS ARE).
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
     * @throws RuntimeException When the process is on no run and is not sealed, or the site has no root group.
     */
    public static function group(DatabaseInterface $db, string $tag): int
    {
        $where = self::where(what: 'a group');
        $groups = $db->quoteName('#__usergroups');
        $root = (int) $db->setQuery('SELECT ' . $db->quoteName('id') . ' FROM ' . $groups . ' WHERE ' . $db->quoteName('parent_id') . ' = 0 ORDER BY ' . $db->quoteName('lft'), 0, 1)->loadResult();

        if ($root <= 0) {
            throw new RuntimeException('OwnShop: the site has no root group');
        }

        $name = preg_replace('/[^a-z0-9-]/', '', strtolower($tag)) ?: 'run';
        $title = 'Alfa test run ' . $name . '-' . bin2hex(random_bytes(4));

        if ($where === 'copies') {
            ProcessSeam::engage($db, ...self::GROUP_TABLES);
            $id = ProcessSeam::group($title, $root);
            SyncHelper::insertAlfaUsergroup(db: $db, groupId: $id);

            return $id;
        }

        $last = (int) $db->setQuery('SELECT MAX(' . $db->quoteName('rgt') . ') FROM ' . $groups)->loadResult();
        $row = (object) ['parent_id' => $root, 'lft' => $last + 1, 'rgt' => $last + 2, 'title' => $title];
        $db->insertObject('#__usergroups', $row, 'id');
        $id = (int) $row->id;

        if ($id <= 0) {
            throw new RuntimeException('OwnShop: the group was not made');
        }

        FixtureIds::id('usergroups', $id);
        SyncHelper::insertAlfaUsergroup(db: $db, groupId: $id);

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
        $where = self::where(what: $who);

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
            ProcessSeam::engage($db, ...self::USER_TABLES);
            $id = ProcessSeam::insert('users', (array) $user);

            foreach ($groups as $group) {
                ProcessSeam::link('user_usergroup_map', ['user_id' => $id, 'group_id' => $group]);
            }

            SyncHelper::insertAlfaUser(db: $db, userId: $id);
            self::$users[$id] = $kind;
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

        foreach ($groups as $group) {
            $db->setQuery('INSERT INTO ' . $db->quoteName('#__user_usergroup_map') . ' (' . $db->quoteName('user_id') . ', ' . $db->quoteName('group_id') . ') VALUES (' . $id . ', ' . (int) $group . ')')->execute();
        }

        SyncHelper::insertAlfaUser(db: $db, userId: $id);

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
     * The Super Users this run made (superUser()), without its customers and its accounts.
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
     * process is sealed; anywhere else it refuses.
     *
     * @param string $what What the maker makes, as the refusal names it.
     *
     * @return 'run'|'copies'
     *
     * @throws RuntimeException When the process is on no run and is not sealed: the refusal names the suite.
     */
    private static function where(string $what): string
    {
        if (self::onRun()) {
            return 'run';
        }

        if (class_exists('ProcessSeam', false) && ProcessSeam::sealed()) {
            return 'copies';
        }

        $suite = basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? $_SERVER['argv'][0] ?? 'the suite'));

        throw new RuntimeException('OwnShop: ' . $suite . ' would make ' . $what . ' in the shop\'s own tables. A suite makes'
            . ' its users and groups on a run of its own tables (IsolatedRun) or under the seal, in its copies (ProcessSeam),'
            . ' never in the shop\'s');
    }

}
