<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Model;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Model\Traits\HasDateRangeFilterTrait;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Joomla\Database\DatabaseQuery;

/**
 * Inventory movements list model: the append-only ledger, read-only by
 * definition: corrections are opposite entries written by the service,
 * never edits here.
 *
 * @since  2.0.0
 */
class InventorymovementsModel extends AlfaListModel
{
    use HasDateRangeFilterTrait;

    /**
     * @var string The entity a plugin targets with $context->targets('inventorymovement').
     * @since  2.0.0
     */
    protected string $alfaEntity = 'inventorymovement';

    /**
     * Constructor: sortable columns.
     *
     * @param array $config Configuration array.
     *
     * @since  2.0.0
     */
    public function __construct($config = [])
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id', 'a.id',
                'created', 'a.created',
                'movement_type', 'a.movement_type',
                'location_id', 'a.location_id',
                'item_id', 'a.item_id',
            ];
        }

        parent::__construct($config);
    }

    /**
     * Populate list state (newest first).
     *
     * @param string $ordering Default ordering column.
     * @param string $direction Default direction.
     *
     * @since  2.0.0
     */
    protected function populateState($ordering = 'a.id', $direction = 'DESC')
    {
        parent::populateState($ordering, $direction);

        // Date window against a.created (UTC). Must run AFTER the parent: the
        // trait reads the registry the parent fills.
        $this->resolveDateRangeFilter();
    }

    /**
     * Build the list query.
     *
     * @return \Joomla\Database\QueryInterface
     *
     * @since  2.0.0
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();

        $query = $db->getQuery(true)
            ->select('a.*')
            ->select($db->quoteName('l.title', 'location_title'))
            ->select($db->quoteName('i.sku', 'item_sku'))
            ->from($db->quoteName('#__alfa_inventory_movements', 'a'))
            ->join('LEFT', $db->quoteName('#__alfa_inventory_locations', 'l') . ' ON l.id = a.location_id')
            ->join('LEFT', $db->quoteName('#__alfa_items', 'i') . ' ON i.id = a.item_id');

        // Item name in the active admin language.
        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'i',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_items',
            langPrimaryColumn: 'id_item',
            fields:            ['name'],
        );

        // Date window. State holds SHOP-LOCAL bounds (what the calendars show);
        // `created` is written by InventoryService as UTC, verified empirically
        // against the orders table, which shares the clock. The column's
        // current_timestamp() default would be server-local, but nothing ever hits
        // it: every writer passes an explicit UTC value.
        AlfaHelper::applyDateRange(
            query:      $query,
            column:     'a.created',
            localStart: (string) $this->getState('filter.date_start', ''),
            localEnd:   (string) $this->getState('filter.date_end', ''),
            // UTC bounds from the REST API; the screen's are the shop's.
            zone:       AlfaHelper::boundsZone(stated: $this->getState('filter.date_zone')),
        );

        $search = trim((string) $this->getState('filter.search', ''));

        if ($search !== '') {
            if (str_starts_with($search, 'id:')) {
                $query->where($db->quoteName('a.item_id') . ' = ' . (int) substr($search, 3));
            } elseif (str_starts_with($search, 'op:')) {
                $query->where($db->quoteName('a.operation_id') . ' = ' . $db->quote(substr($search, 3)));
            } else {
                // By keys, never a scan of the ledger: the movements of the products whose SKU, GTIN or MPN begins with
                // it (the shop's search index, its code words), of the variants whose SKU does (their key), and of a
                // source type beginning with it (its key); their union names the movements. Every filter stays on the
                // ledger, which is what lets the count leave the joins out (_getListCount()). A plain where():
                // extendWhere() needs a WHERE already there and failed (HTTP 500) on a search with no date filter.
                $term = trim($search);
                $begins = $db->quote($db->escape($term, true) . '%');
                $movements = $db->quoteName('#__alfa_inventory_movements');
                $parts = [
                    'SELECT ' . $db->quoteName('id') . ' FROM ' . $movements . ' WHERE ' . $db->quoteName('source_type') . ' LIKE ' . $begins,
                    'SELECT ' . $db->quoteName('m.id') . ' FROM ' . $db->quoteName('#__alfa_item_combinations', 'c')
                        . ' INNER JOIN ' . $movements . ' AS ' . $db->quoteName('m') . ' ON ' . $db->quoteName('m.combination_id') . ' = ' . $db->quoteName('c.id')
                        . ' WHERE ' . $db->quoteName('c.sku') . ' LIKE ' . $begins,
                ];
                $codes = WordIndex::codeWordsSql(db: $db, search: $term);

                if ($codes !== null) {
                    $parts[] = 'SELECT ' . $db->quoteName('m.id') . ' FROM (' . $codes . ') AS ' . $db->quoteName('coded')
                        . ' INNER JOIN ' . $movements . ' AS ' . $db->quoteName('m') . ' ON ' . $db->quoteName('m.item_id') . ' = ' . $db->quoteName('coded.item_id');
                }

                $query->where($db->quoteName('a.id') . ' IN (SELECT ' . $db->quoteName('found.id') . ' FROM (' . implode(' UNION ', $parts) . ') AS ' . $db->quoteName('found') . ')');
            }
        }

        $type = (string) $this->getState('filter.movement_type', '');

        if ($type !== '') {
            $query->where($db->quoteName('a.movement_type') . ' = ' . $db->quote($type));
        }

        $location = (int) $this->getState('filter.location_id', 0);

        if ($location > 0) {
            $query->where($db->quoteName('a.location_id') . ' = ' . $location);
        }

        // The movements of one product, read straight off the state: set by the REST API's filter[item_id] (the
        // search's id: form asks the same of the screen). On the ledger, through idx_item_id.
        $itemId = (int) $this->getState('filter.item_id', 0);

        if ($itemId > 0) {
            $query->where($db->quoteName('a.item_id') . ' = ' . $itemId);
        }

        // The movements of one combination (0 the product's own), of one operation, or from one source, read straight
        // off the state: set by the REST API's filter[combination_id], filter[operation_id] and filter[source_type].
        $combinationId = $this->getState('filter.combination_id');

        if ($combinationId !== null && $combinationId !== '') {
            $query->where($db->quoteName('a.combination_id') . ' = ' . max(0, (int) $combinationId));
        }

        $operationId = (string) $this->getState('filter.operation_id', '');

        if ($operationId !== '') {
            $query->where($db->quoteName('a.operation_id') . ' = ' . $db->quote($operationId));
        }

        $sourceType = (string) $this->getState('filter.source_type', '');

        if ($sourceType !== '') {
            $query->where($db->quoteName('a.source_type') . ' = ' . $db->quote($sourceType));
        }

        $query->order(
            $db->escape($this->getState('list.ordering', 'a.id')) . ' '
            . $db->escape($this->getState('list.direction', 'DESC')),
        );

        $this->orderByKeyLast($query, (string) $this->getState('list.ordering', 'a.id'), (string) $this->getState('list.direction', 'DESC'));

        return $query;
    }

    /**
     * How many movements the filters match, counted on the ledger alone.
     *
     * The location, the product and its name are joined for display only, each to one
     * row by its primary key, so they cannot change the count; the database still reads
     * them for every movement (57 ms at 129,000 movements, against 8 ms for the ledger
     * alone). Every filter is on the ledger (the search reads the SKU through EXISTS, a
     * plugin filter is an EXISTS by the admin contract), so the count drops the joins.
     *
     * @param DatabaseQuery|string $query The finished list query.
     *
     * @return int
     *
     * @since  2.1.0
     */
    protected function _getListCount($query)
    {
        if ($query instanceof DatabaseQuery) {
            $query = clone $query;
            $query->clear('join');
        }

        return parent::_getListCount($query);
    }
}
