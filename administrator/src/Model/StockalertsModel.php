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
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * The Stock alerts list: the requests customers made to be told by e-mail when a product, or a variant of it, can be
 * bought again ({@see \Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts}).
 *
 * Read and deleted, never edited: a request is the customer's, made on the storefront. Opening the list is the stock
 * screens' view permission (the section of Stock movements, {@see AlfaHelper::PERMISSION_SECTIONS}); deleting is the
 * Stock group's delete permission, the one of Stock locations ({@see self::mayDelete()}).
 *
 * @since  3.0.0
 */
class StockalertsModel extends AlfaListModel
{
    /**
     * @var string The entity a plugin targets with $context->targets('stockalert').
     * @since  3.0.0
     */
    protected string $alfaEntity = 'stockalert';

    /**
     * Constructor: the columns the list sorts and filters by.
     *
     * @param array $config Configuration array.
     *
     * @since  3.0.0
     */
    public function __construct($config = [])
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id', 'a.id',
                'created', 'a.created',
                'notified', 'a.notified',
                'language', 'a.language',
                'name',
                'item_id', 'state',
            ];
        }

        parent::__construct($config);
    }

    /**
     * May the user delete requests: the permission the task stockalerts.delete needs
     * ({@see AlfaHelper::TASK_PERMISSIONS}, the delete of the Stock group's records, Stock locations).
     *
     * @param User|null $user The user, or null for the current identity.
     *
     * @since  3.0.0
     */
    public static function mayDelete(?User $user = null): bool
    {
        [$section, $action] = AlfaHelper::TASK_PERMISSIONS['stockalerts.delete'];

        return AlfaHelper::can(section: $section, action: $action, user: $user);
    }

    /**
     * Populate the list's state: the newest request first.
     *
     * @param string $ordering Default ordering column.
     * @param string $direction Default direction.
     *
     * @since  3.0.0
     */
    protected function populateState($ordering = 'a.id', $direction = 'DESC')
    {
        parent::populateState($ordering, $direction);
    }

    /**
     * Build the list query: each request with its product's name and code, the account it was made with, and the
     * name of its language.
     *
     * @return \Joomla\Database\QueryInterface
     *
     * @since  3.0.0
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();

        // The account and the customer's record are read beside the request, never joined: an account's customer
        // records may be more than one, and a join would draw the request once for each.
        $account = $db->quoteName('a.id_user');
        $query = $db->getQuery(true)
            ->select('a.*')
            ->select($db->quoteName('i.sku', 'item_sku'))
            ->select($db->quoteName('l.title_native', 'language_title'))
            ->select('(SELECT ' . $db->quoteName('u.name') . ' FROM ' . $db->quoteName('#__users', 'u')
                . ' WHERE ' . $db->quoteName('u.id') . ' = ' . $account . ') AS ' . $db->quoteName('user_name'))
            ->select('(SELECT MIN(' . $db->quoteName('c.id') . ') FROM ' . $db->quoteName('#__alfa_users', 'c')
                . ' WHERE ' . $db->quoteName('c.id_user') . ' = ' . $account . ' AND ' . $account . ' > 0) AS ' . $db->quoteName('customer_id'))
            ->from($db->quoteName('#__alfa_stock_alerts', 'a'))
            ->join('LEFT', $db->quoteName('#__alfa_items', 'i') . ' ON i.id = a.id_item')
            ->join('LEFT', $db->quoteName('#__languages', 'l') . ' ON l.lang_code = a.language');

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'i',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_items',
            langPrimaryColumn: 'id_item',
            fields:            ['name'],
        );

        $itemId = (int) $this->getState('filter.item_id');

        if ($itemId > 0) {
            $query->where($db->quoteName('a.id_item') . ' = :itemId')
                ->bind(':itemId', $itemId, ParameterType::INTEGER);
        }

        $state = (string) $this->getState('filter.state', '');

        if ($state === 'waiting') {
            $query->where($db->quoteName('a.waiting') . ' = 1');
        } elseif ($state === 'sent') {
            $query->where($db->quoteName('a.notified') . ' IS NOT NULL');
        } elseif ($state === 'not_sent') {
            $query->where($db->quoteName('a.waiting') . ' IS NULL')->where($db->quoteName('a.notified') . ' IS NULL');
        }

        $search = trim((string) $this->getState('filter.search', ''));

        if ($search !== '') {
            $like = $db->quote('%' . $db->escape($search, true) . '%');
            // The products asked about whose name, in the languages the list shows it in, holds the text.
            $names = $db->getQuery(true)
                ->select($db->quoteName('p.id'))
                ->from($db->quoteName('#__alfa_items', 'p'))
                ->where($db->quoteName('p.id') . ' IN (SELECT ' . $db->quoteName('id_item') . ' FROM ' . $db->quoteName('#__alfa_stock_alerts') . ')');

            MultilingualHelper::addMultilingualJoinToQuery(
                query:             $names,
                mainAlias:         'p',
                mainPrimaryColumn: 'id',
                langTableBase:     '#__alfa_items',
                langPrimaryColumn: 'id_item',
                fields:            ['name'],
            );

            $query->where('(' . implode(' OR ', [
                // Kept in lower case and compared letter by letter.
                $db->quoteName('a.email') . ' LIKE ' . $db->quote('%' . $db->escape(StockAlerts::normalEmail($search), true) . '%'),
                $db->quoteName('i.sku') . ' LIKE ' . $like,
                $db->quoteName('a.id_item') . ' IN (SELECT ' . $db->quoteName('n.id') . ' FROM (' . $names . ') AS ' . $db->quoteName('n')
                    . ' WHERE ' . $db->quoteName('n.name') . ' LIKE ' . $like . ')',
            ]) . ')');
        }

        $ordering = (string) $this->getState('list.ordering', 'a.id');
        $direction = strtoupper((string) $this->getState('list.direction', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        $query->order($db->quoteName($ordering) . ' ' . $direction);
        $this->orderByKeyLast($query, $ordering, $direction);

        return $query;
    }

    /**
     * The page's requests, each a variant's request with the variant's name: its values joined by " / ", in the
     * product's order of its fields, in the language the screen is in. One read for the whole page.
     *
     * @return array<int, object>|false
     *
     * @since  3.0.0
     */
    public function getItems()
    {
        $items = parent::getItems();

        if (!\is_array($items) || $items === []) {
            return $items;
        }

        $combinations = array_values(array_unique(array_filter(array_map(
            static fn (object $item): int => (int) $item->id_combination,
            $items,
        ))));
        $labels = $this->variantLabels(combinationIds: $combinations);

        foreach ($items as $item) {
            $item->variant = (int) $item->id_combination > 0 ? ($labels[(int) $item->id_combination] ?? '') : '';
        }

        return $items;
    }

    /**
     * The names of variants: their values' names joined by " / ", in the product's order of its fields.
     *
     * @param list<int> $combinationIds The variants.
     *
     * @return array<int, string> The name of each variant that links a value, by its id.
     *
     * @since  3.0.0
     */
    private function variantLabels(array $combinationIds): array
    {
        if ($combinationIds === []) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName(['cv.combination_id', 'v.id']))
            ->from($db->quoteName('#__alfa_item_combination_values', 'cv'))
            ->join('INNER', $db->quoteName('#__alfa_item_combinations', 'c') . ' ON c.id = cv.combination_id')
            ->join('INNER', $db->quoteName('#__alfa_item_field_values', 'v') . ' ON v.id = cv.value_id')
            ->join('INNER', $db->quoteName('#__alfa_item_fields', 'f') . ' ON f.id = v.item_field_id')
            ->join('LEFT', $db->quoteName('#__alfa_item_field_overrides', 'ovr') . ' ON ovr.field_id = f.id AND ovr.item_id = c.item_id')
            ->whereIn($db->quoteName('cv.combination_id'), $combinationIds)
            ->order('cv.combination_id ASC, COALESCE(ovr.ordering, f.ordering) ASC, f.ordering ASC, f.id ASC, v.ordering ASC, v.id ASC');

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'v',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_item_field_values',
            langPrimaryColumn: 'id_item_field_value',
            fields:            ['name'],
        );

        $names = [];

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $names[(int) $row->combination_id][] = (string) $row->name !== '' ? (string) $row->name : '#' . (int) $row->id;
        }

        return array_map(static fn (array $values): string => implode(' / ', $values), $names);
    }
}
