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
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceImport;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceOrder;
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;

/**
 * Methods supporting a list of Places records.
 *
 * @since  1.0.0
 */
class PlacesModel extends AlfaListModel
{
    /**
     * @var string The entity a plugin targets with $context->targets('place').
     * @since  2.0.0
     */
    protected string $alfaEntity = 'place';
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
                'id', 'a.id',
                'ordering', 'a.ordering',
                'created_by', 'a.created_by',
                'modified_by', 'a.modified_by',
                'name',
                'state', 'a.state',
                'currency_id', 'a.currency_id',
                'parent_id', 'a.parent_id',
                'code2', 'a.code2',
                'code3', 'a.code3',
                'source',
                'country',
                'tree',
            ];
        }

        parent::__construct($config, $factory);
    }

    /**
     * Method to auto-populate the model state.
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
    protected function populateState($ordering = 'tree', $direction = 'ASC')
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
     * Build an SQL query to load the list data: the places with their name in the language of the request (the
     * places' language tables), joined to what a filter, the search or the order reads and to nothing else. The names
     * a row shows beside its own (its currency's, its editor's) are read for the page's rows once the page is chosen
     * ({@see self::getItems()}): joined here, a table of a few rows becomes a hash join on MySQL 8, which loses the
     * tree index's order, so the page was chosen by reading and sorting every place of the list. The text the list
     * keeps of what the countries and regions list gave a place (source_record) is not read.
     *
     * @return \Joomla\Database\QueryInterface
     *
     * @since  1.0.0
     */
    protected function getListQuery()
    {
        // Create a new query object.
        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        // Select the required fields from the table.
        $query->select(
            $this->getState(
                'list.select',
                'a.id, a.code2, a.code3, a.subdivision_code, a.currency_id, a.parent_id, a.state, a.ordering, a.checked_out,'
                . ' a.checked_out_time, a.created_by, a.modified_by, a.source_key, a.source_retired',
            ),
        );
        $query->from('`#__alfa_places` AS a');

        // MULTILINGUAL: the name in the language of the request, else the default language's.
        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     PlaceImport::TABLE,
            langPrimaryColumn: PlaceImport::LANG_PK,
            fields:            ['name'],
        );

        // Filter by published state
        $published = $this->getState('filter.state');

        if (is_numeric($published)) {
            $query->where('a.state = ' . (int) $published);
        } elseif (empty($published)) {
            $query->where('(a.state IN (0, 1))');
        }

        // Where a place comes from: the countries and regions list, the shop itself, or the list no longer has it.
        $source = (string) $this->getState('filter.source');

        if ($source === 'list') {
            $query->where($db->quoteName('a.source_key') . ' IS NOT NULL');
        } elseif ($source === 'own') {
            $query->where($db->quoteName('a.source_key') . ' IS NULL');
        } elseif ($source === 'retired') {
            $query->where($db->quoteName('a.source_retired') . ' IS NOT NULL');
        }

        // The tree order: each country by its name in the language of the request, followed by the places inside it,
        // at every depth (PlaceOrder). The page is read through the index on language and path, never the whole table;
        // until the language's order is built, the places come in the order of their ids, as they do for the REST API
        // unless a client asks for another.
        $suffix = MultilingualHelper::getCurrentLanguageTag();
        $defaultOrder = Factory::getApplication()->isClient('api') ? 'id' : 'tree';
        $order = new PlaceOrder(db: Factory::getContainer()->get('DatabaseDriver'));
        $tree = (string) $this->state->get('list.ordering', $defaultOrder) === 'tree' && $order->built(suffix: $suffix);

        if ($tree) {
            $query->join('INNER', $db->quoteName(PlaceOrder::TABLE, 'tree') . ' ON ' . $db->quoteName('tree.id_place') . ' = ' . $db->quoteName('a.id')
                . ' AND ' . $db->quoteName('tree.language') . ' = ' . $db->quote($suffix));
            $query->select($db->quoteName('tree.depth', 'tree_depth'));
        }

        // The places inside one country, at every level: what a country row's count of regions opens. In the tree
        // order they are one range of its index: the paths between the country's own and the country's own and a 1.
        $country = (int) $this->getState('filter.country');
        $countryPath = $tree && $country > 0 ? $order->pathOf(placeId: $country, suffix: $suffix) : null;

        if ($countryPath !== null) {
            $query->where($db->quoteName('tree.path') . ' >= 0x' . bin2hex($countryPath . "\x00"))
                ->where($db->quoteName('tree.path') . ' < 0x' . bin2hex($countryPath . "\x01"));
        } elseif ($country > 0) {
            $query->whereIn($db->quoteName('a.id'), PlaceTree::inside(placeId: $country) ?: [0]);
        }

        // Search: id:<number>, a country's two or three letters, a region's ISO 3166-2 code or its beginning (its
        // country's two letters and the hyphen, and more), or a part of the name in the language of the request, at
        // any depth.
        $search = trim((string) $this->getState('filter.search'));

        if ($search !== '') {
            if (stripos($search, 'id:') === 0) {
                $query->where('a.id = ' . (int) substr($search, 3));
            } else {
                $upper = strtoupper($search);
                $code = $db->quote($upper);
                $like = $db->quote('%' . $db->escape($search, true) . '%');
                $prefix = preg_match('/^[A-Z]{2}-[A-Z0-9]{0,3}$/', $upper) === 1
                    ? ' OR ' . $db->quoteName('subdivision_code') . ' LIKE ' . $db->quote($db->escape($upper, true) . '%')
                    : '';
                // HAVING: `name` is the COALESCE alias from the language join, not a column at WHERE time.
                $query->having('(' . $db->quoteName('name') . ' LIKE ' . $like . ' OR ' . $db->quoteName('code2') . ' = ' . $code
                    . ' OR ' . $db->quoteName('code3') . ' = ' . $code . ' OR ' . $db->quoteName('subdivision_code') . ' = ' . $code . $prefix . ')');
            }
        }

        // Add the list ordering clause: the tree's own, or the column chosen after the places' parents.
        $orderCol = (string) $this->state->get('list.ordering', $defaultOrder);
        $orderDirn = strtoupper((string) $this->state->get('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';

        if ($tree) {
            $query->order($db->quoteName('tree.path') . ' ' . $orderDirn);
        } elseif ($orderCol === 'tree' || $orderCol === '') {
            $query->order('a.parent_id ASC')->order($db->quoteName('a.id') . ' ASC');
        } else {
            $query->order('a.parent_id ASC')->order($db->quoteName($orderCol) . ' ' . $orderDirn);
            $this->orderByKeyLast($query, $orderCol, $orderDirn);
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
        $items = parent::getItems();

        if (empty($items)) {
            return $items;
        }

        $db = $this->getDatabase();
        $api = Factory::getApplication()->isClient('api');
        $inherited = [];
        $chains = [];
        $names = [];

        // Depth for the grid's indent, the tree's own in its order, and the trail of the places above each row (its
        // country first) for a search or a filter, from each row's own chain, read for the page's rows only: a row's
        // parents sit on other pages as often as not. The API returns the rows as they are.
        if (!$api) {
            $ids = array_map(static fn (object $item): int => (int) $item->id, $items);
            PlaceTree::prime(placeIds: $ids);

            foreach ($ids as $id) {
                $chains[$id] = array_reverse(PlaceTree::placesFor(placeId: $id));
            }

            $names = PlaceTree::names(placeIds: $chains === [] ? [] : array_merge(...array_values($chains)));

            // A place without a currency of its own shows the one of the nearest place above it that has one.
            foreach ($items as $item) {
                if ((int) $item->currency_id === 0 && (int) $item->parent_id > 0 && ($currency = PlaceTree::currencyOf(placeId: (int) $item->id)) > 0) {
                    $inherited[(int) $item->id] = $currency;
                }
            }
        }

        // The names the page shows beside its rows' own, for the page's rows only: each row's currency (its own, and
        // on the screen the one it takes from above) and, on the screen, the name of whoever has a row open.
        $currencyIds = array_values(array_unique(array_filter([
            ...array_map(static fn (object $item): int => (int) $item->currency_id, $items),
            ...array_values($inherited),
        ])));
        $currencyNames = $currencyIds === [] ? [] : KeyedColumn::read(
            db: $db,
            query: $db->getQuery(true)
                ->select($db->quoteName(['id', 'name']))
                ->from($db->quoteName('#__alfa_currencies'))
                ->whereIn($db->quoteName('id'), $currencyIds),
            key: 'id',
            column: 'name',
        );
        $editorIds = $api ? [] : array_values(array_unique(array_filter(array_map(static fn (object $item): int => (int) $item->checked_out, $items))));
        $editors = $editorIds === [] ? [] : KeyedColumn::read(
            db: $db,
            query: $db->getQuery(true)
                ->select($db->quoteName(['id', 'name']))
                ->from($db->quoteName('#__users'))
                ->whereIn($db->quoteName('id'), $editorIds),
            key: 'id',
            column: 'name',
        );

        foreach ($items as $item) {
            $item->currency_name = $currencyNames[(int) $item->currency_id] ?? null;

            if ($api) {
                continue;
            }

            $item->uEditor = $editors[(int) $item->checked_out] ?? null;
            $item->currency_inherited = (string) ($currencyNames[$inherited[(int) $item->id] ?? 0] ?? '');
            $chain = $chains[(int) $item->id] ?? [(int) $item->id];
            $item->depth = isset($item->tree_depth) ? (int) $item->tree_depth : max(0, \count($chain) - 1);
            $item->path = implode(' / ', array_map(static fn (int $place): string => $names[$place] ?? '', $chain));
            $item->trail = implode(', ', array_map(static fn (int $place): string => $names[$place] ?? '', \array_slice($chain, 0, -1)));
        }

        return $items;
    }
}
