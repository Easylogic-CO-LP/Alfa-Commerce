<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Model;

// No direct access.
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper as AdminAlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Site\Helper\PageParams;
use Joomla\CMS\Router\Route;
use Joomla\Registry\Registry;

/**
 * Methods supporting a list of Alfa records.
 *
 * @since  1.0.0
 */
class ManufacturersModel extends UrlListModel
{
    /**
     * The Manufacturers menu item's option that shows the featured manufacturers alone.
     *
     * @since  2.3.0
     */
    public const FEATURED_PARAM = 'manufacturers_featured';

    /**
     * Constructor.
     *
     * @param array $config An optional associative array of configuration settings.
     *
     * @see    JController
     * @since  1.0.0
     */
    public function __construct($config = [])
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'ordering', 'a.ordering',
                'created_by', 'a.created_by',
                'modified_by', 'a.modified_by',
                'id', 'a.id',
                'state', 'a.state',
                'website', 'a.website',
                // Translatable: resolved via the lang-table COALESCE alias.
                'name',
                'alias',
            ];
        }

        parent::__construct($config);
    }

    /**
     * The state from the request, then the page's own options: the menu item's Only featured narrows the page to the
     * featured manufacturers (filter.featured, which no address sets). A read that declares its own state
     * (ignore_request: a module that lists them, the search) never runs this.
     *
     * @param string|null $ordering Unused.
     * @param string|null $direction Unused.
     *
     * @return void
     *
     * @since  2.3.0
     */
    protected function populateState($ordering = null, $direction = null): void
    {
        parent::populateState($ordering, $direction);

        // The active menu item's options over the component's; the option is a menu item's alone, so off the site it is never set.
        if (self::menuFeaturedOnly(params: PageParams::of($this->app))) {
            $this->setState('filter.featured', 1);
        }
    }

    /**
     * Whether the page's options ask for the featured manufacturers alone: the menu item's Only featured.
     *
     * @param Registry $params The page's options (the active menu item's over the component's).
     *
     * @return bool
     *
     * @since  2.3.0
     */
    public static function menuFeaturedOnly(Registry $params): bool
    {
        return (int) $params->get(self::FEATURED_PARAM, 0) === 1;
    }

    /**
     * Build an SQL query to load the list data.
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
                'DISTINCT a.*',
            ),
        );

        $query->from('`#__alfa_manufacturers` AS a');

        // Join over the users for the checked out user.
        $query->select('uc.name AS uEditor');
        $query->join('LEFT', '#__users AS uc ON uc.id=a.checked_out');

        // Join over the created by field 'created_by'
        $query->join('LEFT', '#__users AS created_by ON created_by.id = a.created_by');

        // Join over the created by field 'modified_by'
        $query->join('LEFT', '#__users AS modified_by ON modified_by.id = a.modified_by');

        // MULTILINGUAL: resolve name / alias in the active language from the
        // per-language tables (LEFT JOIN + COALESCE keeps untranslated rows).
        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_manufacturers',
            langPrimaryColumn: 'id_manufacturer',
            fields:            ['name', 'alias', 'desc'],
        );

        // Whoever may edit manufacturers also sees the unpublished ones on the shop;
        // everyone else, published only.
        if (!AdminAlfaHelper::can(section: 'manufacturers', action: 'edit')) {
            $query->where('a.state = 1');
        } else {
            $query->where('(a.state IN (0, 1))');
        }

        // The featured manufacturers only: the menu item's Only featured or a catalogue module's tab (state only, no
        // request sets it).
        if ((bool) $this->getState('filter.featured')) {
            $query->where($db->quoteName('a.featured') . ' = 1');
        }

        // FILTER BY MANUFACTURER ID LIST: the hydration constraint the engine-typed
        // search path sets (mirrors CategoriesModel's filter.categories): the engine
        // returns ranked candidate ids and this model re-reads them under its own
        // state/ACL rules, so visibility never leaves the catalogue.
        $manufacturersFilter = $this->getState('filter.manufacturers');

        if ($manufacturersFilter !== null) {
            if (!is_array($manufacturersFilter)) {
                $manufacturersFilter = is_numeric($manufacturersFilter) ? [(int) $manufacturersFilter] : null;
            }

            if ($manufacturersFilter !== null) {
                $manufacturersFilter = array_filter(array_map('intval', $manufacturersFilter), static fn (int $id): bool => $id > 0);

                if (!empty($manufacturersFilter)) {
                    $query->whereIn('a.id', $manufacturersFilter);
                }
            }
        }

        // Filter by search in title
        $search = $this->getState('filter.search');

        if (!empty($search)) {
            if (stripos($search, 'id:') === 0) {
                $query->where('a.id = ' . (int) substr($search, 3));
            } else {
                $search = $db->Quote('%' . $db->escape($search, true) . '%');
                // HAVING: `name` is the COALESCE alias from the lang join.
                $query->having('( ' . $db->quoteName('name') . ' LIKE ' . $search . ' )');
            }
        }

        // Add the list ordering clause. `name` is the translated COALESCE alias.
        $orderCol = $this->state->get('list.ordering', 'name');
        $orderDirn = $this->state->get('list.direction', 'ASC');

        if ($orderCol && $orderDirn) {
            $query->order($db->quoteName($orderCol) . ' ' . (strtoupper((string) $orderDirn) === 'DESC' ? 'DESC' : 'ASC'));
        }

        return $query;
    }

    /**
     * Method to get an array of data items
     *
     * @return mixed An array of data on success, false on failure.
     * @since  1.0.0
     */
    public function getItems()
    {
        $items = parent::getItems();

        if (!empty($items)) {
            // Batch media (one query for ALL manufacturers, grouped by id; avoids N+1).
            $mediaByManufacturer = MediaHelper::getMediaData(
                origin:         'manufacturer',
                itemIDs:        array_map(static fn ($m) => (int) $m->id, $items),
                usePlaceHolder: $this->usePlaceholder('media_placeholder_manufacturers'),
            );

            foreach ($items as $manufacturer) {
                $manufacturer->medias = $mediaByManufacturer[$manufacturer->id] ?? [];

                // Generate links for manufacturers
                $manufacturer->details_link = Route::_('index.php?option=com_alfa&view=manufacturer&id=' . (int) $manufacturer->id);
                $manufacturer->link = Route::_('index.php?option=com_alfa&view=items&filter[manufacturer]=' . (int) $manufacturer->id);
            }
        }

        return $items;
    }
}
