<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Model;

// No direct access.
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;

/**
 * List model for com_alfa users.
 *
 * Joins #__alfa_users with #__users to expose Joomla account fields
 * (username, email, lastvisitDate) alongside the component-specific columns.
 *
 * @since  1.0.0
 */
class UsersModel extends AlfaListModel
{
    /**
     * The Joomla account's state, as Joomla 6 reads it at sign-in, which checks the block only: 0 enabled (the account
     * can sign in, even with an activation code still set, as after an unblock from Joomla's users list), 1 blocked,
     * 2 awaiting activation (blocked with a pending activation code, which Joomla's list reads as longer than one
     * character). Selected and filtered through this one expression; the code itself never leaves the query.
     *
     * @since  2.3.0
     */
    public const ACCOUNT_STATE = 'CASE WHEN u.block = 1 AND CHAR_LENGTH(u.activation) > 1 THEN 2 WHEN u.block = 1 THEN 1 ELSE 0 END';

    /**
     * The account states, by their code in {@see self::ACCOUNT_STATE}.
     *
     * @since  2.3.0
     */
    public const ACCOUNT_ENABLED = 0;
    public const ACCOUNT_BLOCKED = 1;
    public const ACCOUNT_AWAITING_ACTIVATION = 2;

    /**
     * The admin-contract entity this list serves.
     *
     *
     * @since  2.0.0
     */
    protected string $alfaEntity = 'user';

    /**
     * Constructor.
     *
     * @param array $config Optional configuration array.
     * @param MVCFactoryInterface|null $factory MVC factory.
     *
     * @since  1.0.0
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id',          'a.id',
                'note',        'a.note',
                // No ordering/created_by/modified_by here: #__alfa_users has
                // no such columns; whitelisting them lets list.ordering
                // produce broken SQL (the API validates against this list).
                'username',    'u.username',
                'email',       'u.email',
                'lastvisitDate', 'u.lastvisitDate',
                'account_state',
            ];
        }

        parent::__construct($config, $factory);
    }

    /**
     * Auto-populate the model state.
     *
     * Note: calling getState() inside this method will cause recursion.
     *
     * @param string $ordering Default ordering column.
     * @param string $direction Default ordering direction.
     *
     * @return void
     *
     * @since  1.0.0
     */
    protected function populateState($ordering = 'a.id', $direction = 'DESC')
    {
        parent::populateState($ordering, $direction);
    }

    /**
     * Returns a store ID based on the current model state.
     *
     * Ensures different filter/search combinations each get their own cache
     * entry so paginated lists stay consistent.
     *
     * @param string $id A prefix for the store ID.
     *
     * @return string
     *
     * @since  1.0.0
     */
    protected function getStoreId($id = '')
    {
        // Every filter of the state goes into the identity, nested ones as JSON.
        return parent::getStoreId(AlfaHelper::listStoreId($id, $this->getState()->toArray()));
    }

    /**
     * Builds the SQL query for the list.
     *
     * Selects all component columns (a.*) plus the Joomla user fields we need
     * for display (username, email, lastvisitDate). The INNER JOIN ensures
     * rows whose linked Joomla user has been hard-deleted are excluded.
     *
     * @return \Joomla\Database\QueryInterface
     *
     * @since  1.0.0
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        $query->select(
            $this->getState(
                'list.select',
                'a.*, u.name AS joomla_name, u.username, u.email, u.lastvisitDate, '
                . self::ACCOUNT_STATE . ' AS account_state',  // no DISTINCT
            ),
        );

        $query->from($db->quoteName('#__alfa_users', 'a'));

        $query->join(
            'INNER',
            $db->quoteName('#__users', 'u') . ' ON u.id = a.id_user',
        );

        $search = $this->getState('filter.search');

        if (!empty($search)) {
            if (stripos($search, 'id:') === 0) {
                $query->where('a.id = ' . (int) substr($search, 3));
            } else {
                // By Joomla's keys on the accounts, never a scan of every customer: the beginning of the account's name,
                // username or e-mail, each read on its own key, their union naming the customers.
                $begins = $db->quote($db->escape(trim((string) $search), true) . '%');
                $parts = [];

                foreach (['name', 'username', 'email'] as $column) {
                    $parts[] = 'SELECT ' . $db->quoteName('c.id') . ' FROM ' . $db->quoteName('#__users', 'su')
                        . ' INNER JOIN ' . $db->quoteName('#__alfa_users', 'c') . ' ON ' . $db->quoteName('c.id_user') . ' = ' . $db->quoteName('su.id')
                        . ' WHERE ' . $db->quoteName('su.' . $column) . ' LIKE ' . $begins;
                }

                $query->where($db->quoteName('a.id') . ' IN (SELECT ' . $db->quoteName('found.id') . ' FROM (' . implode(' UNION ', $parts) . ') AS ' . $db->quoteName('found') . ')');
            }
        }

        // The Joomla account's state: enabled, blocked or awaiting activation.
        $accountState = $this->getState('filter.account_state');

        if (is_numeric($accountState)) {
            $query->where('(' . self::ACCOUNT_STATE . ') = ' . (int) $accountState);
        }

        $orderCol = $this->getState('list.ordering', 'a.id');
        $orderDirn = $this->getState('list.direction', 'ASC');
        $query->order($db->quoteName($orderCol) . ' ' . (strtoupper((string) $orderDirn) === 'DESC' ? 'DESC' : 'ASC'));
        $this->orderByKeyLast($query, (string) $orderCol, (string) $orderDirn);

        return $query;
    }

    /**
     * Returns the list of items, with any post-processing applied.
     *
     * @return array|false
     *
     * @since  1.0.0
     */
    public function getItems()
    {
        $items = parent::getItems();

        if (!\is_array($items) || $items === []) {
            return $items;
        }

        // Each account's user groups, in one read for the page (never a query per row): their titles, in the
        // groups' tree order.
        $db = $this->getDatabase();
        $userIds = array_values(array_unique(array_map(static fn (object $item): int => (int) $item->id_user, $items)));
        $query = $db->getQuery(true)
            ->select([$db->quoteName('m.user_id'), $db->quoteName('g.title')])
            ->from($db->quoteName('#__user_usergroup_map', 'm'))
            ->join('INNER', $db->quoteName('#__usergroups', 'g') . ' ON ' . $db->quoteName('g.id') . ' = ' . $db->quoteName('m.group_id'))
            ->whereIn($db->quoteName('m.user_id'), $userIds)
            ->order([$db->quoteName('m.user_id'), $db->quoteName('g.lft')]);
        $titles = [];

        foreach ($db->setQuery($query)->loadObjectList() as $row) {
            $titles[(int) $row->user_id][] = (string) $row->title;
        }

        foreach ($items as $item) {
            $item->group_titles = $titles[(int) $item->id_user] ?? [];
            $item->account_state = (int) ($item->account_state ?? self::ACCOUNT_ENABLED);
        }

        return $items;
    }
}
