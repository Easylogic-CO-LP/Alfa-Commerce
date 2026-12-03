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
use Alfa\Component\Alfa\Site\Service\Catalog\FieldValues;
use Alfa\Component\Alfa\Site\Service\Catalog\VisibleProducts;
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
     * A product's values of these fields, as the variable {afield 3 item=12} prints them: read by the variable's own
     * reader ({@see FieldValues::carried()}), so the editor's window lists exactly what the text will show. For example
     * a product made of variants Black / S, White / M and Navy / S answers its colour field with Black, White, Navy;
     * a specification answers with the values the product lists for it. Named in the administrator's language, else in
     * the shop's default language. Whether the product is out for visitors at all is {@see VisibleProducts::out()}.
     *
     * @param int $itemId The product.
     * @param int[] $fieldIds The fields.
     *
     * @return array<int, list<string>> Field id => the names, in the product's order; a field the product has no value
     *                                  of is absent.
     *
     * @since  2.3.0
     */
    public function productValues(int $itemId, array $fieldIds): array
    {
        return $itemId > 0 ? (FieldValues::carried(itemIds: [$itemId], fieldIds: $fieldIds)[$itemId] ?? []) : [];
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
