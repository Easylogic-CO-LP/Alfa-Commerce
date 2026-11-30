<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\UserGroupsHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/**
 * The accounts an account picker offers: a price row's User and every users scope field (the accounts a product, a
 * category, a discount, a tax, a cart rule, a payment or a shipping method, a checkout field is for) pick among every
 * account; an order status's administrator recipients among the staff. Never every account of the site, which grows
 * with the shop's customers: the accounts the record holds, named with one query, and the accounts a search finds as
 * typed, a page at a time, through UsersController::search() (Joomla's fancy select with remote search).
 *
 * @since  2.3.0
 */
final class AccountSearch
{
    /**
     * Page size: the most accounts one search answers, the REST lists' page size. A search that finds more is narrowed by
     * typing more of the name.
     *
     * @since  2.3.0
     */
    public const PAGE = 100;

    /**
     * The shortest term searched.
     *
     * @since  2.3.0
     */
    public const MIN_TERM = 2;

    /**
     * Every account of the site.
     *
     * @since  2.3.0
     */
    public const ALL = 'all';

    /**
     * The staff: the accounts not blocked that can log in to the administrator, as Joomla decides it (a Super User, or
     * an account whose groups allow the administrator login and none denies it).
     *
     * @since  2.3.0
     */
    public const STAFF = 'staff';

    /**
     * The sections whose forms pick accounts, by the accounts they pick. Who may create or edit in one of a kind's
     * sections may search that kind.
     *
     * @since  2.3.0
     */
    public const SECTIONS = [
        self::ALL => ['items', 'categories', 'discounts', 'taxes', 'cartrules', 'payments', 'shipments', 'formfields'],
        self::STAFF => ['orderstatuses'],
    ];

    /**
     * Whether the user may search these accounts: one who may create or edit in a section whose forms pick them. Nobody
     * may search a kind no form picks.
     *
     * @param string $audience self::ALL or self::STAFF.
     * @param User|null $user The user, or null for the current identity.
     *
     * @since  2.3.0
     */
    public static function permitted(string $audience, ?User $user = null): bool
    {
        foreach (self::SECTIONS[$audience] ?? [] as $section) {
            if (AlfaHelper::can(section: $section, action: 'edit', user: $user) || AlfaHelper::can(section: $section, action: 'create', user: $user)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The search's address as an account picker takes it (Joomla's fancy select adds the typed text as like), with the
     * form's token the search asks.
     *
     * @param string $audience self::ALL or self::STAFF.
     *
     * @since  2.3.0
     */
    public static function url(string $audience = self::ALL): string
    {
        return 'index.php?option=com_alfa&task=users.search' . ($audience === self::ALL ? '' : '&audience=' . rawurlencode($audience))
            . '&format=json&' . Session::getFormToken() . '=1';
    }

    /**
     * The name each account is shown by in a picker: its name, then its username; for the staff its e-mail too, where
     * their mail goes, and an account marked that is blocked or can no longer log in to the administrator, since nothing
     * is sent to it. An account that no longer exists is not answered.
     *
     * @param int[] $userIds The accounts.
     * @param string $audience self::ALL or self::STAFF: the picker's.
     *
     * @return array<int, string> By account id.
     *
     * @since  2.3.0
     */
    public static function labels(array $userIds, string $audience = self::ALL): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn (int $id): bool => $id > 0)));

        if ($userIds === []) {
            return [];
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $labels = [];

        $query = $db->getQuery(true)
            ->select($db->quoteName(['u.id', 'u.name', 'u.username', 'u.email', 'u.block']))
            ->from($db->quoteName('#__users', 'u'))
            ->whereIn($db->quoteName('u.id'), $userIds);

        if ($audience === self::STAFF) {
            $query->select(self::staffCondition(db: $db, accountColumn: 'u.id') . ' AS ' . $db->quoteName('staff'));
        }

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $user) {
            $label = self::label(user: $user, audience: $audience);
            $labels[(int) $user->id] = match (true) {
                $audience !== self::STAFF => $label,
                (int) $user->block !== 0 => Text::sprintf('COM_ALFA_STAFF_USERS_BLOCKED', $label),
                (int) $user->staff !== 1 => Text::sprintf('COM_ALFA_STAFF_USERS_NO_ADMIN', $label),
                default => $label,
            };
        }

        return $labels;
    }

    /**
     * The accounts whose name, username or e-mail begins with the term, by name, at most a page of them; none for a term
     * shorter than MIN_TERM, none of a kind no form picks. Each column is read on Joomla's own key of it, never a scan of
     * every account: the first page of each among the audience's accounts (the staff test inside each read, so a page of
     * the staff search holds staff alone), their union by name.
     *
     * @param string $term What was typed.
     * @param string $audience self::ALL or self::STAFF.
     *
     * @return list<array{value: string, text: string}> As Joomla's fancy select takes its remote choices.
     *
     * @since  2.3.0
     */
    public static function search(string $term, string $audience = self::ALL): array
    {
        $term = trim($term);

        if (mb_strlen($term) < self::MIN_TERM || !isset(self::SECTIONS[$audience])) {
            return [];
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $begins = $db->quote($db->escape($term, true) . '%');
        $among = $audience === self::STAFF
            ? ' AND ' . $db->quoteName('u.block') . ' = 0 AND ' . self::staffCondition(db: $db, accountColumn: 'u.id')
            : '';
        $selected = implode(', ', $db->quoteName(['u.id', 'u.name', 'u.username', 'u.email']));
        $page = ' ORDER BY ' . $db->quoteName('name') . ' ASC, ' . $db->quoteName('id') . ' ASC LIMIT ' . self::PAGE;
        $reads = array_map(
            static fn (string $column): string => '(SELECT ' . $selected . ' FROM ' . $db->quoteName('#__users', 'u')
                . ' WHERE ' . $db->quoteName('u.' . $column) . ' LIKE ' . $begins . $among . $page . ')',
            ['name', 'username', 'email'],
        );
        $found = [];

        foreach ($db->setQuery(
            'SELECT ' . implode(', ', $db->quoteName(['id', 'name', 'username', 'email'])) . ' FROM (' . implode(' UNION ', $reads) . ') AS '
            . $db->quoteName('found') . $page,
        )->loadObjectList() ?: [] as $user) {
            $found[] = ['value' => (string) (int) $user->id, 'text' => self::label(user: $user, audience: $audience)];
        }

        return $found;
    }

    /**
     * Whether the account whose id a query's column holds can log in to the administrator, as an SQL condition: Joomla's
     * own reading of the root's core.admin (a Super User) and core.login.admin, where one of an account's groups (with
     * the groups above it) that allows an action lets it in, unless one of them denies it (Rule::allow(), as
     * Access::check() and User::authorise() read them). The one staff test: the staff search, the recipients a picker
     * holds, and who an order status's e-mail is sent to. Each group is read once, by Joomla's cached rules: the work is
     * the site's groups, and the query's own rows, never the site's accounts.
     *
     * @param DatabaseInterface $db The database.
     * @param string $accountColumn The account id column of the query it goes into, e.g. 'u.id'.
     *
     * @since  2.3.0
     */
    public static function staffCondition(DatabaseInterface $db, string $accountColumn): string
    {
        $member = static fn (string $alias, array $groups): string => 'EXISTS (SELECT 1 FROM ' . $db->quoteName('#__user_usergroup_map', $alias)
            . ' WHERE ' . $db->quoteName($alias . '.user_id') . ' = ' . $db->quoteName($accountColumn)
            . ' AND ' . $db->quoteName($alias . '.group_id') . ' IN (' . implode(',', $groups) . '))';
        $rules = Access::getAssetRules(1);
        $groups = UserGroupsHelper::getInstance()->getAll();
        $either = [];

        foreach (['core.admin', 'core.login.admin'] as $action) {
            $allow = [];
            $deny = [];

            foreach ($groups as $groupId => $group) {
                // The group with the groups above it (its path), as Joomla reads a group: true allowed; false denied,
                // whatever the account's other groups allow; null neither.
                $verdict = $rules->allow($action, (array) ($group->path ?? [$groupId]));

                if ($verdict === true) {
                    $allow[] = (int) $groupId;
                } elseif ($verdict === false) {
                    $deny[] = (int) $groupId;
                }
            }

            if ($allow === []) {
                continue;
            }

            $either[] = '(' . $member('ga', $allow) . ($deny !== [] ? ' AND NOT ' . $member('gd', $deny) : '') . ')';
        }

        return $either === [] ? '0 = 1' : '(' . implode(' OR ', $either) . ')';
    }

    /**
     * An account as a picker names it, and as an order status's e-mail names a recipient it did not send to.
     *
     * @param object $user The account's name, username and e-mail.
     * @param string $audience The picker's: self::ALL or self::STAFF.
     *
     * @since  2.3.0
     */
    public static function label(object $user, string $audience): string
    {
        $name = (string) $user->name;
        $username = (string) $user->username;
        $label = $username === '' || $username === $name ? $name : $name . ' (' . $username . ')';

        return $audience === self::STAFF && (string) $user->email !== '' ? $label . ', ' . $user->email : $label;
    }
}
