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
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;

/**
 * Methods supporting the list of product item-field definitions.
 *
 * @since  2.0.0
 */
class ItemfieldsModel extends AlfaListModel
{
    /**
     * The admin-contract entity this list serves.
     *
     *
     * @since  2.0.0
     */
    protected string $alfaEntity = 'itemfield';

    /**
     * Constructor.
     *
     * @param array $config An optional associative array of configuration settings.
     * @param MVCFactoryInterface|null $factory The MVC factory.
     *
     * @since  2.0.0
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id', 'a.id',
                'ordering', 'a.ordering',
                'state', 'a.state',
                'type', 'a.type',
                'informational', 'a.informational',
                // Translatable: resolved via the lang-table COALESCE alias.
                'name',
            ];
        }

        parent::__construct($config, $factory);
    }

    /**
     * A product's values of these fields, as staff read them: for a field shown as a specification the values the
     * product carries, for a field the customer chooses the values the product offers (its published variants', then
     * its options'), each value once, named in the administrator's language, else in the shop's default language, else
     * by its number, in the product's order. One read per kind for the fields of a page of the modal, saved values only.
     *
     * @param int $itemId The product.
     * @param int[] $fieldIds The fields.
     *
     * @return array<int, list<string>> Field id => the names; a field the product has no value of is absent.
     *
     * @since  2.3.0
     */
    public function productValues(int $itemId, array $fieldIds): array
    {
        $fieldIds = array_values(array_unique(array_filter(array_map('intval', $fieldIds), static fn (int $id): bool => $id > 0)));

        if ($itemId <= 0 || $fieldIds === []) {
            return [];
        }

        $db = $this->getDatabase();
        $valueId = $db->quoteName('v.id');
        $sources = [
            // The specification values, in the product's order.
            $db->getQuery(true)
                ->select([$db->quoteName('s.value_id'), $db->quoteName('v.item_field_id')])
                ->from($db->quoteName('#__alfa_item_info_values', 's'))
                ->join('INNER', $db->quoteName('#__alfa_item_field_values', 'v'), $valueId . ' = ' . $db->quoteName('s.value_id'))
                ->where($db->quoteName('s.item_id') . ' = ' . $itemId)
                ->order($db->quoteName('s.ordering') . ' ASC, ' . $db->quoteName('s.value_id') . ' ASC'),
            // The values of its published variants, in the variants' order.
            $db->getQuery(true)
                ->select([$db->quoteName('cv.value_id'), $db->quoteName('v.item_field_id')])
                ->from($db->quoteName('#__alfa_item_combination_values', 'cv'))
                ->join('INNER', $db->quoteName('#__alfa_item_combinations', 'c'), $db->quoteName('c.id') . ' = ' . $db->quoteName('cv.combination_id'))
                ->join('INNER', $db->quoteName('#__alfa_item_field_values', 'v'), $valueId . ' = ' . $db->quoteName('cv.value_id'))
                ->where($db->quoteName('c.item_id') . ' = ' . $itemId)
                ->where($db->quoteName('c.state') . ' = 1')
                ->order($db->quoteName('c.ordering') . ' ASC, ' . $db->quoteName('c.id') . ' ASC'),
            // The values of its options, in their order.
            $db->getQuery(true)
                ->select([$db->quoteName('o.value_id'), $db->quoteName('v.item_field_id')])
                ->from($db->quoteName('#__alfa_item_option_values', 'o'))
                ->join('INNER', $db->quoteName('#__alfa_item_field_values', 'v'), $valueId . ' = ' . $db->quoteName('o.value_id'))
                ->where($db->quoteName('o.item_id') . ' = ' . $itemId)
                ->order($db->quoteName('o.ordering') . ' ASC, ' . $db->quoteName('o.id') . ' ASC'),
        ];

        $values = [];

        foreach ($sources as $query) {
            $query->where($db->quoteName('v.item_field_id') . ' IN (' . implode(', ', $fieldIds) . ')');

            MultilingualHelper::addMultilingualJoinToQuery(
                query:             $query,
                mainAlias:         'v',
                mainPrimaryColumn: 'id',
                langTableBase:     '#__alfa_item_field_values',
                langPrimaryColumn: 'id_item_field_value',
                fields:            ['name'],
            );

            foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
                $name = trim((string) ($row->name ?? ''));
                $values[(int) $row->item_field_id][(int) $row->value_id] ??= $name !== '' ? $name : '#' . (int) $row->value_id;
            }
        }

        return array_map('array_values', $values);
    }

    /**
     * Method to get a store id based on model configuration state.
     *
     * @param string $id A prefix for the store id.
     *
     * @return string A store id.
     *
     * @since  2.0.0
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
     * @since  2.0.0
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        $query->select(
            $this->getState(
                'list.select',
                'DISTINCT a.*',
            ),
        );

        $query->from($db->quoteName('#__alfa_item_fields', 'a'));

        // The name of the user holding the record's edit lock, for the list's padlock.
        $query->select($db->quoteName('uc.name', 'uEditor'))
            ->join('LEFT', $db->quoteName('#__users', 'uc'), $db->quoteName('uc.id') . ' = ' . $db->quoteName('a.checked_out'));

        // MULTILINGUAL: resolve the field name in the active language from the
        // per-language tables (LEFT JOIN + COALESCE keeps untranslated rows).
        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_item_fields',
            langPrimaryColumn: 'id_item_field',
            fields:            ['name'],
        );

        // Filter by published state
        $published = $this->getState('filter.state');

        if (is_numeric($published)) {
            $query->where('a.state = ' . (int) $published);
        } elseif (empty($published)) {
            $query->where('(a.state IN (0, 1))');
        }

        // Filter by plugin type (choice, color, ...).
        $type = $this->getState('filter.type');
        if ($type !== null && $type !== '') {
            $query->where('a.type = ' . $db->quote($type));
        }

        // Filter by informational flag.
        $informational = $this->getState('filter.informational');
        if ($informational !== null && $informational !== '') {
            $query->where('a.informational = ' . (int) $informational);
        }

        // Filter by search in the name.
        $search = $this->getState('filter.search');

        if (!empty($search)) {
            if (stripos($search, 'id:') === 0) {
                $query->where('a.id = ' . (int) substr($search, 3));
            } else {
                $search = $db->quote('%' . $db->escape($search, true) . '%');
                // HAVING: `name` is the COALESCE alias from the lang join.
                $query->having($db->quoteName('name') . ' LIKE ' . $search);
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
