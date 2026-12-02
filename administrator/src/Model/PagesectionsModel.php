<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Model;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionType;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;

/**
 * The list of the shop's page sections: in their order, the order the product page shows them in at each place, each
 * with the categories it applies to, the field a field section shows and the name of its access level.
 *
 * @since  2.3.0
 */
class PagesectionsModel extends AlfaListModel
{
    /**
     * @var string The entity a plugin targets with $context->targets('pagesection').
     * @since  2.3.0
     */
    protected string $alfaEntity = 'pagesection';

    /**
     * The page's rows with their categories and fields, once read.
     *
     * @var array|null
     * @since  2.3.0
     */
    private ?array $enriched = null;

    /**
     * Constructor.
     *
     * @param array $config An optional associative array of configuration settings.
     * @param MVCFactoryInterface|null $factory The factory.
     *
     * @since  2.3.0
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'ordering', 'a.ordering',
                'id', 'a.id',
                'state', 'a.state',
                'type', 'a.type',
                'created_by', 'a.created_by',
                'modified_by', 'a.modified_by',
                // Translatable: resolved via the lang-table COALESCE alias.
                'title',
            ];
        }

        parent::__construct($config, $factory);
    }

    /**
     * The rows of the page, each with the categories it applies to ({id, name}, none for every product) and, for a
     * field section, the field's name.
     *
     * @return mixed Array of data items on success, false on failure.
     *
     * @since  2.3.0
     */
    public function getItems()
    {
        if ($this->enriched !== null) {
            return $this->enriched;
        }

        $items = parent::getItems();

        if (empty($items)) {
            return $items;
        }

        $db = $this->getDatabase();
        $categories = MultilingualHelper::fetchRelated(
            db:                $db,
            items:             $items,
            idsProperty:       'category_ids',
            table:             '#__alfa_categories',
            langTableBase:     '#__alfa_categories',
            langPrimaryColumn: 'id_category',
            langFields:        ['name'],
        );
        $fields = MultilingualHelper::fetchRelated(
            db:                $db,
            items:             $items,
            idsProperty:       'field_id',
            table:             '#__alfa_item_fields',
            langTableBase:     '#__alfa_item_fields',
            langPrimaryColumn: 'id_item_field',
            langFields:        ['name'],
        );

        foreach ($items as $item) {
            MultilingualHelper::bindRelated($item, 'categories', $categories);
            $item->field_name = (string) ($fields[(int) $item->id][(int) $item->field_id]['name'] ?? '');
        }

        return $this->enriched = $items;
    }

    /**
     * Method to auto-populate the model state: the sections in their order, as the product page shows them.
     *
     * @param string $ordering Elements order
     * @param string $direction Order direction
     *
     * @return void
     *
     * @since  2.3.0
     */
    protected function populateState($ordering = 'a.ordering', $direction = 'ASC')
    {
        parent::populateState($ordering, $direction);
    }

    /**
     * Method to get a store id based on model configuration state.
     *
     * @param string $id A prefix for the store id.
     *
     * @return string A store id.
     *
     * @since  2.3.0
     */
    protected function getStoreId($id = '')
    {
        // Every filter of the state goes into the identity, nested ones as JSON.
        return parent::getStoreId(AlfaHelper::listStoreId($id, $this->getState()->toArray()));
    }

    /**
     * Build an SQL query to load the list data.
     *
     * @return \Joomla\Database\QueryInterface
     *
     * @since  2.3.0
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        $query->select($this->getState('list.select', 'DISTINCT a.*'));
        $query->from($db->quoteName(PageSectionRecords::TABLE, 'a'));

        // Join over the users for the checked out user
        $query->select('uc.name AS uEditor');
        $query->join('LEFT', '#__users AS uc ON uc.id=a.checked_out');

        // Join over the user field 'created_by'
        $query->select('`created_by`.name AS `created_by`');
        $query->join('LEFT', '#__users AS `created_by` ON `created_by`.id = a.`created_by`');

        // Join over the user field 'modified_by'
        $query->select('`modified_by`.name AS `modified_by`');
        $query->join('LEFT', '#__users AS `modified_by` ON `modified_by`.id = a.`modified_by`');

        // The name of the access level (Users > Access Levels), for the rows that restrict who sees the section.
        $query->select($db->quoteName('ag.title', 'access_level'));
        $query->join('LEFT', $db->quoteName('#__viewlevels', 'ag'), $db->quoteName('ag.id') . ' = ' . $db->quoteName('a.access'));

        // MULTILINGUAL: resolve the title in the active language from the per-language tables (LEFT JOIN + COALESCE
        // keeps untranslated rows).
        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     PageSectionRecords::TABLE,
            langPrimaryColumn: PageSectionRecords::LANG_PK,
            fields:            ['title'],
        );

        // The categories as a correlated subquery (no join, no GROUP BY, so the page's count stays right); their names
        // are read for the page in getItems().
        MultilingualHelper::addRelatedIdsToQuery(
            query:         $query,
            mainAlias:     'a',
            mainPk:        'id',
            junctionTable: PageSectionRecords::CATEGORIES,
            junctionFk:    'page_section_id',
            junctionValue: 'category_id',
            selectAlias:   'category_ids',
        );

        // Filter by published state
        $published = $this->getState('filter.state');

        if (is_numeric($published)) {
            $query->where('a.state = ' . (int) $published);
        } elseif (empty($published)) {
            $query->where('(a.state IN (0, 1))');
        }

        // Filter by type
        $type = PageSectionType::tryOf((string) $this->getState('filter.type'));

        if ($type !== null) {
            $query->where($db->quoteName('a.type') . ' = ' . $db->quote($type->value));
        }

        // Filter by search in the title or the key
        $search = $this->getState('filter.search');

        if (!empty($search)) {
            if (stripos($search, 'id:') === 0) {
                $query->where('a.id = ' . (int) substr($search, 3));
            } else {
                $search = $db->quote('%' . $db->escape($search, true) . '%');
                // HAVING: `title` is the COALESCE alias from the lang join, not a real column at WHERE time.
                $query->having('( ' . $db->quoteName('title') . ' LIKE ' . $search . ' OR ' . $db->quoteName('section_key') . ' LIKE ' . $search . ' )');
            }
        }

        // Add the list ordering clause.
        $orderCol = $this->state->get('list.ordering', 'a.ordering');
        $orderDirn = $this->state->get('list.direction', 'ASC');

        if ($orderCol && $orderDirn) {
            $query->order($db->quoteName($orderCol) . ' ' . (strtoupper((string) $orderDirn) === 'DESC' ? 'DESC' : 'ASC'));
            $this->orderByKeyLast($query, (string) $orderCol, (string) $orderDirn);
        }

        return $query;
    }
}
