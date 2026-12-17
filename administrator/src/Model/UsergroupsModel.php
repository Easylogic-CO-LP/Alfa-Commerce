<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\MVC\Factory\MVCFactoryInterface;

class UsergroupsModel extends AlfaListModel
{
    /**
     * @var string The entity a plugin targets with $context->targets('usergroup').
     * @since  2.0.0
     */
    protected string $alfaEntity = 'usergroup';

    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id', 'a.id',
                'usergroup_id', 'a.usergroup_id',
                'prices_enable', 'a.prices_enable',
                'core_title', 'ug.title',
            ];
        }

        parent::__construct($config, $factory);
    }

    /**
     * Populate the model state, defaulting the ordering to the one its list's sort field shows first: newest first.
     *
     * @param string $ordering The default ordering column.
     * @param string $direction The default ordering direction.
     *
     * @return void
     * @since  1.0.0
     */
    protected function populateState($ordering = 'a.id', $direction = 'DESC')
    {
        parent::populateState($ordering, $direction);
    }

    /**
     * Build the list query, joining the Alfa usergroup settings rows to the core
     * #__usergroups table (on usergroup_id) and applying the id: / title LIKE search filter.
     *
     * @return \Joomla\Database\QueryInterface The query to list the usergroup settings.
     * @since  1.0.0
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        // Select the Alfa settings columns plus the core usergroup title.
        $query->select(
            $this->getState(
                'list.select',
                'DISTINCT a.id, a.usergroup_id, a.prices_display, a.prices_enable, ug.title AS core_title',
            ),
        );
        $query->from($db->quoteName('#__alfa_usergroups', 'a'));

        // Join the core usergroups on usergroup_id (not a.id) for the title.
        $query->join('INNER', $db->quoteName('#__usergroups', 'ug') . ' ON ug.id = a.usergroup_id');

        // Search filter: id:<n> matches the row id, otherwise LIKE on the title.
        $search = $this->getState('filter.search');
        if (!empty($search)) {
            if (stripos($search, 'id:') === 0) {
                $query->where('a.id = ' . (int) substr($search, 3));
            } else {
                $search = $db->Quote('%' . $db->escape($search, true) . '%');
                $query->where($db->quoteName('ug.title') . ' LIKE ' . $search);
            }
        }

        // Ordering.
        $orderCol = $this->state->get('list.ordering', 'ug.title');
        $orderDirn = $this->state->get('list.direction', 'ASC');

        $query->order($db->quoteName($orderCol) . ' ' . (strtoupper((string) $orderDirn) === 'DESC' ? 'DESC' : 'ASC'));

        $this->orderByKeyLast($query, (string) $orderCol, (string) $orderDirn);

        return $query;
    }
}
