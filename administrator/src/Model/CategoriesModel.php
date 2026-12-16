<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Model;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\AudienceTags;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\QueryInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Methods supporting a list of Categories records.
 *
 * @since  1.0.0
 */
class CategoriesModel extends AlfaListModel
{
    /**
     * The admin-contract entity this list serves.
     *
     *
     * @since  2.0.0
     */
    protected string $alfaEntity = 'category';

    /**
     * The enriched page of the last getItems() run: the contract's list phases
     * re-ask getItems(), and without the memo the hierarchy resolution would run
     * twice per request.
     *
     *
     * @since  2.0.0
     */
    private ?array $alfaEnriched = null;

    /**
    * Constructor.
    *
     * @param array $config An optional associative array of configuration settings.
    *
    * @see        JController
    * @since  1.0.0
    */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'ordering', 'a.ordering',
                'created_by', 'a.created_by',
                'modified_by', 'a.modified_by',
                'parent_id', 'a.parent_id',
                'id', 'a.id',
                'state', 'a.state',
                'featured', 'a.featured',
                // Translatable: resolved via the lang-table COALESCE alias in the query.
                'name',
                'alias',
            ];
        }

        parent::__construct($config, $factory);
    }

    /**
     * Method to autopopulate the model state.
     *
     * Note. Calling getState in this method will result in recursion.
     *
     * @param string $ordering Elements order
     * @param string $direction Order direction
     *
     * @return void
     *
     * @throws Exception
     * @since  1.0.0
     */
    protected function populateState($ordering = 'a.id', $direction = 'DESC')
    {
        parent::populateState($ordering, $direction);
    }

    /**
     * Method to get a store id based on model configuration state.
     *
     * This is necessary because the model is used by the component and
     * different modules that might need different sets of data or different
     * ordering requirements.
     *
     * @param string $id A prefix for the store id.
     *
     * @return string A store id.
     *
     * @since  1.0.0
     */
    protected function getStoreId($id = '')
    {
        // Every filter of the state goes into the identity, nested ones as JSON.
        return parent::getStoreId(AlfaHelper::listStoreId($id, $this->getState()->toArray()));
    }

    /**
     * Build an SQL query to load the list data.
     *
     * @return QueryInterface
     *
     * @since  1.0.0
     */
    protected function getListQuery()
    {
        // Create a new query object.
        $db = $this->getDatabase();
        $query = $db->createQuery();

        // Select the required fields from the table.
        $query->select(
            $this->getState(
                'list.select',
                'DISTINCT a.*',
            ),
        );
        $query->select('uc.name AS uEditor');
        $query->select('`created_by`.name AS `created_by`');
        $query->select('`modified_by`.name AS `modified_by`');

        $query->from('`#__alfa_categories` AS a');

        $query->join('LEFT', '#__users AS uc ON uc.id=a.checked_out');
        $query->join('LEFT', '#__users AS `created_by` ON `created_by`.id = a.`created_by`');
        $query->join('LEFT', '#__users AS `modified_by` ON `modified_by`.id = a.`modified_by`');

        // MULTILINGUAL: join the current-language table so name / alias are
        // resolved in the active language (LEFT JOIN + COALESCE keeps untranslated
        // rows visible).
        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_categories',
            langPrimaryColumn: 'id_category',
            fields:            ['name', 'alias'],
        );

        // Directly-assigned item count. A CORRELATED SUBQUERY, not a JOIN: this
        // query selects DISTINCT a.* and searches through a bare HAVING (no GROUP
        // BY), so a junction join would multiply rows and corrupt the total.
        // COUNT(DISTINCT) because the junction table has no unique key.
        // The item states mirror the Items list default (a.state IN (0, 1)), so the
        // badge cannot promise rows the linked list will not show.
        $query->select(
            '(SELECT COUNT(DISTINCT ' . $db->quoteName('ic.item_id') . ')'
            . ' FROM ' . $db->quoteName('#__alfa_items_categories', 'ic')
            . ' INNER JOIN ' . $db->quoteName('#__alfa_items', 'ci')
            . ' ON ' . $db->quoteName('ci.id') . ' = ' . $db->quoteName('ic.item_id')
            . ' WHERE ' . $db->quoteName('ic.category_id') . ' = ' . $db->quoteName('a.id')
            . ' AND ' . $db->quoteName('ci.state') . ' IN (0, 1)'
            . ') AS ' . $db->quoteName('item_count'),
        );

        // Filter by published state
        $published = $this->getState('filter.state');

        if (is_numeric($published)) {
            $query->where('a.state = ' . (int) $published);
        } elseif (empty($published)) {
            $query->where('(a.state IN (0, 1))');
        }

        // Featured or not: the star of the list (the REST API's filter[featured]).
        $featured = $this->getState('filter.featured');

        if (is_numeric($featured)) {
            $query->where($db->quoteName('a.featured') . ' = ' . ((int) $featured === 1 ? 1 : 0));
        }

        // Who sees it: everyone, only some, or one user group, by the category's own lists (a category follows none of
        // its parent's), so the list gives exactly the categories its tags name.
        $audience = CatalogAccessPolicy::audienceCondition(
            db:     $db,
            record: CatalogAccessPolicy::RECORD_CATEGORY,
            alias:  'a',
            value:  (string) $this->getState('filter.audience', ''),
        );

        if ($audience !== null) {
            $query->where($audience);
        }

        // Filter by search in title
        $search = $this->getState('filter.search');

        if (!empty($search)) {
            if (stripos($search, 'id:') === 0) {
                $query->where('a.id = ' . (int) substr($search, 3));
            } else {
                $search = $db->Quote('%' . $db->escape($search, true) . '%');
                // HAVING (not WHERE) because `name` is the COALESCE alias from the
                // lang join, not a real column at WHERE time, and unambiguous as
                // an output alias once main-table translatable columns are dropped.
                $query->having('( ' . $db->quoteName('name') . ' LIKE ' . $search . ' )');
            }
        }

        // Add the list ordering clause.
        $orderCol = $this->state->get('list.ordering', 'id');
        $orderDirn = $this->state->get('list.direction', 'ASC');

        $query->order('a.parent_id ASC');

        if ($orderCol && $orderDirn) {
            $query->order($db->quoteName($orderCol) . ' ' . (strtoupper((string) $orderDirn) === 'DESC' ? 'DESC' : 'ASC'));
            $this->orderByKeyLast($query, (string) $orderCol, (string) $orderDirn);
        }

        return $query;
    }

    /**
     * Get an array of data items
     *
     * @return mixed Array of data items on success, false on failure.
     * @since  1.0.0
     */
    public function getItems()
    {
        if ($this->alfaEnriched !== null) {
            return $this->alfaEnriched;
        }

        $items = parent::getItems();

        if (empty($items)) {
            return $items;
        }

        // Depth and path for the grid's indent come from the whole tree, so every
        // row of the page shows whatever page its ancestors sit on. The API returns
        // the rows as they are.
        if (!Factory::getApplication()->isClient('api')) {
            $items = AlfaHelper::stampTreeRows($items, '#__alfa_categories', 'name', '#__alfa_categories', 'id_category');

            // Who sees each category, for the tag under its name when not everyone does: read for the page at once.
            $audiences = AudienceTags::read(db: $this->getDatabase(), record: CatalogAccessPolicy::RECORD_CATEGORY, ids: array_column($items, 'id'));

            foreach ($items as $item) {
                $item->audience = $audiences[(int) $item->id] ?? null;
            }
        }

        return $this->alfaEnriched = $items;
    }
}
