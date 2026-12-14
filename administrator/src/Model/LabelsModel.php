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
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryScope;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemLabels;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;

/**
 * The list of the shop's labels: in their order, each with its categories and how many products show it.
 *
 * @since  3.0.0
 */
class LabelsModel extends AlfaListModel
{
    /**
     * The page's rows once their categories and counts are read; null until then.
     *
     * @var list<object>|null
     * @since  3.0.0
     */
    private ?array $enriched = null;

    /**
     * @var string The entity a plugin targets with $context->targets('label').
     * @since  3.0.0
     */
    protected string $alfaEntity = 'label';

    /**
     * Constructor.
     *
     * @param array $config An optional associative array of configuration settings.
     * @param MVCFactoryInterface|null $factory The factory.
     *
     * @since  3.0.0
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'ordering', 'a.ordering',
                'id', 'a.id',
                'state', 'a.state',
                'filterable', 'a.filterable',
                'created_by', 'a.created_by',
                'modified_by', 'a.modified_by',
                // Translatable: resolved via the lang-table COALESCE alias.
                'name',
            ];
        }

        parent::__construct($config, $factory);
    }

    /**
     * The rows of the page, each with the categories whose products show it and those it is not shown in ({id, name};
     * none for a label that shows only on the products given it), and how many products show it (item_count): the
     * products, unpublished ones too, given it one by one or reached by its categories and not turning it off, as the
     * products list its count links to, filtered by the label, lists them. One query counts the whole page.
     *
     * @return mixed Array of data items on success, false on failure.
     *
     * @since  3.0.0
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
        $related = static fn (string $idsProperty): array => MultilingualHelper::fetchRelated(
            db:                $db,
            items:             $items,
            idsProperty:       $idsProperty,
            table:             '#__alfa_categories',
            langTableBase:     '#__alfa_categories',
            langPrimaryColumn: 'id_category',
            langFields:        ['name'],
        );
        $categories = $related('category_ids');
        $excluded = $related('excluded_ids');
        $scopes = [];

        foreach ($items as $item) {
            $ids = array_values(array_filter(array_map('intval', explode(',', (string) ($item->category_ids ?? '')))));

            if ($ids !== []) {
                $scopes[(int) $item->id] = [
                    'categories' => $ids,
                    CategoryScope::SUBCATEGORIES => (int) ($item->{CategoryScope::SUBCATEGORIES} ?? 1) === 1,
                    'excluded' => array_values(array_filter(array_map('intval', explode(',', (string) ($item->excluded_ids ?? ''))))),
                ];
            }
        }

        $counts = KeyedColumn::read(
            db: $db,
            query: $db->getQuery(true)
                ->select($db->quoteName('lf.label_id') . ', COUNT(DISTINCT ' . $db->quoteName('li.id') . ') AS ' . $db->quoteName('cnt'))
                ->from($db->quoteName('#__alfa_items', 'li'))
                ->join('INNER', '(' . ItemLabels::pairsSql(db: $db, labelIds: array_map(static fn (object $item): int => (int) $item->id, $items), scopes: $scopes) . ') AS '
                    . $db->quoteName('lf') . ' ON ' . $db->quoteName('lf.item_id') . ' = ' . $db->quoteName('li.id'))
                ->where($db->quoteName('li.state') . ' IN (0, 1)')
                ->group($db->quoteName('lf.label_id')),
            key: 'label_id',
            column: 'cnt',
        );

        foreach ($items as $item) {
            MultilingualHelper::bindRelated($item, 'categories', $categories);
            MultilingualHelper::bindRelated($item, 'excluded_categories', $excluded);
            $item->item_count = (int) ($counts[(int) $item->id] ?? 0);
        }

        return $this->enriched = $items;
    }

    /**
     * Method to auto-populate the model state: the labels in their order, as they stand on a product.
     *
     * @param string $ordering Elements order
     * @param string $direction Order direction
     *
     * @return void
     *
     * @since  3.0.0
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
     * @since  3.0.0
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
     * @since  3.0.0
     */
    protected function getListQuery()
    {
        $db = $this->getDbo();
        $query = $db->getQuery(true);

        $query->select($this->getState('list.select', 'DISTINCT a.*'));
        $query->from('`#__alfa_labels` AS a');

        // Join over the users for the checked out user
        $query->select('uc.name AS uEditor');
        $query->join('LEFT', '#__users AS uc ON uc.id=a.checked_out');

        // Join over the user field 'created_by'
        $query->select('`created_by`.name AS `created_by`');
        $query->join('LEFT', '#__users AS `created_by` ON `created_by`.id = a.`created_by`');

        // Join over the user field 'modified_by'
        $query->select('`modified_by`.name AS `modified_by`');
        $query->join('LEFT', '#__users AS `modified_by` ON `modified_by`.id = a.`modified_by`');

        // MULTILINGUAL: resolve the name in the active language from the per-language tables (LEFT JOIN + COALESCE
        // keeps untranslated rows).
        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_labels',
            langPrimaryColumn: 'id_label',
            fields:            ['name'],
        );

        // The categories of both lists as correlated subqueries (no join, so the page's count stays right); their
        // names, and how many products show each label, are read for the page in getItems().
        foreach (['category_ids' => CategoryScope::labels()->categories, 'excluded_ids' => CategoryScope::labels()->excluded] as $alias => $table) {
            MultilingualHelper::addRelatedIdsToQuery(
                query:         $query,
                mainAlias:     'a',
                mainPk:        'id',
                junctionTable: $table,
                junctionFk:    CategoryScope::labels()->column,
                junctionValue: 'category_id',
                selectAlias:   $alias,
            );
        }

        // Filter by published state
        $published = $this->getState('filter.state');

        if (is_numeric($published)) {
            $query->where('a.state = ' . (int) $published);
        } elseif (empty($published)) {
            $query->where('(a.state IN (0, 1))');
        }

        // Filter by whether the storefront filters offer the label
        $filterable = $this->getState('filter.filterable');

        if (is_numeric($filterable)) {
            $query->where('a.filterable = ' . (int) $filterable);
        }

        // Filter by search in name
        $search = $this->getState('filter.search');

        if (!empty($search)) {
            if (stripos($search, 'id:') === 0) {
                $query->where('a.id = ' . (int) substr($search, 3));
            } else {
                $search = $db->quote('%' . $db->escape($search, true) . '%');
                // HAVING: `name` is the COALESCE alias from the lang join, not a real column at WHERE time.
                $query->having('( ' . $db->quoteName('name') . ' LIKE ' . $search . ' )');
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
