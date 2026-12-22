<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Maintenance\MaintenanceState;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\Router\RouterView;
use Joomla\CMS\Component\Router\RouterViewConfiguration;
use Joomla\CMS\Component\Router\Rules\MenuRules;
use Joomla\CMS\Component\Router\Rules\NomenuRules;
use Joomla\CMS\Component\Router\Rules\StandardRules;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;
use RuntimeException;

/**
 * Alfa Component Router
 *
 * Handles SEF URL routing for the Alfa component with caching optimization
 *
 * @since  1.0.0
 */
class Router extends RouterView
{
    /**
     * Database object
     *
     * @var DatabaseInterface
     * @since  1.0.0
     */
    private $db;

    /**
     * Cache for item aliases
     *
     * @var array
     * @since  1.0.0
     */
    private static $itemAliasCache = [];

    /**
     * Cache for manufacturer aliases
     *
     * @var array
     * @since  1.0.0
     */
    private static $manufacturerAliasCache = [];

    /**
     * The category whose path the parsed address names its product on, 0 for none ({@see self::parse()}).
     *
     * @since  3.0.1
     */
    private int $categoryOfPath = 0;

    /**
     * Router constructor
     *
     * @param SiteApplication $app Application object
     * @param AbstractMenu $menu Menu object
     *
     * @since  1.0.0
     */
    public function __construct(SiteApplication $app, AbstractMenu $menu)
    {
        // Initialize database object
        $this->db = Factory::getContainer()->get(DatabaseInterface::class);

        // Register manufacturers view
        $manufacturers = new RouterViewConfiguration('manufacturers');
        $this->registerView($manufacturers);

        // Register manufacturer view (child of manufacturers)
        $manufacturer = new RouterViewConfiguration('manufacturer');
        $manufacturer->setKey('id')->setParent($manufacturers);
        $this->registerView($manufacturer);

        // Register items view (nestable by category)
        $items = new RouterViewConfiguration('items');
        $items->setKey('category_id')->setNestable();
        $this->registerView($items);

        // Register item view (child of items)
        $item = new RouterViewConfiguration('item');
        $item->setKey('id')->setParent($items, 'category_id');
        $this->registerView($item);

        // Register cart view
        $cart = new RouterViewConfiguration('cart');
        $this->registerView($cart);

        // Register registration view
        $registration = new RouterViewConfiguration('registration');
        $this->registerView($registration);

        // Register user info view
        $userinfo = new RouterViewConfiguration('userinfo');
        $this->registerView($userinfo);

        // The customer's orders, and one order of theirs below them (/my-orders/123)
        $orders = new RouterViewConfiguration('orders');
        $this->registerView($orders);

        $order = new RouterViewConfiguration('order');
        $order->setKey('id')->setParent($orders);
        $this->registerView($order);

        // Register blank view
        $blank = new RouterViewConfiguration('blank');
        $this->registerView($blank);

        parent::__construct($app, $menu);

        // Maintenance (Clear everything): the rules look items, categories and manufacturers up
        // in the Alfa tables, so none is attached; links are built as plain query strings and
        // the dispatcher answers them.
        if (MaintenanceState::active()) {
            return;
        }

        // Attach routing rules
        $this->attachRule(new MenuRules($this));
        $this->attachRule(new StandardRules($this));
        $this->attachRule(new NomenuRules($this));
    }

    /**
     * Parse the SEF segments of a storefront URL. In maintenance (Clear everything) no rule is
     * attached, and the segments left over would make Joomla answer "not found" before the dispatcher
     * could answer: the shop is answered as being maintained here, with the dispatcher's 503.
     *
     * A product's address keeps the category of its path among its values. Joomla's rules hand a child view its
     * parent's key and then drop the parent's own; here both are category_id, so the category was dropped, and the link
     * Joomla makes from these values to the page itself (the language filter's hreflang) had no category in it.
     *
     * @param array<mixed> $segments The URL's segments.
     *
     * @return array<string, mixed> The query values.
     *
     * @throws RuntimeException 503 while Alfa is in maintenance.
     *
     * @since  2.1.0
     */
    public function parse(&$segments)
    {
        if (MaintenanceState::active()) {
            Factory::getApplication()->getLanguage()->load('com_alfa', JPATH_SITE);

            throw new RuntimeException(Text::_('COM_ALFA_MAINTENANCE_STOREFRONT'), 503);
        }

        $this->categoryOfPath = 0;

        return $this->withCategoryOfPath(vars: parent::parse($segments));
    }

    /**
     * The values of a parsed address, a product's with the category of its path among them ({@see self::parse()}).
     * Joomla's rules ask {@see self::getItemId()} while they parse, which is where that category is learnt.
     *
     * @param array<string, mixed> $vars What Joomla's rules read in the address.
     *
     * @return array<string, mixed>
     *
     * @since  3.0.1
     */
    private function withCategoryOfPath(array $vars): array
    {
        if ($this->categoryOfPath > 0 && ($vars['view'] ?? '') === 'item') {
            $vars['category_id'] ??= $this->categoryOfPath;
        }

        return $vars;
    }

    // URL PREPROCESSING - Clean SEO URLs

    /**
     * Preprocess the query before building the URL
     *
     * Removes default and empty values for clean SEO-friendly URLs
     *
     * @param array $query Query parameters
     *
     * @return array The cleaned query parameters
     *
     * @since  1.0.0
     */
    public function preprocess($query): array
    {
        // Remove category_id=0 (default)
        if (isset($query['view']) && $query['view'] === 'items' && !isset($query['category_id'])) {
            $query['category_id'] = 0;
        }

        // Call parent to run rules
        $query = parent::preprocess($query);

        // Remove pagination defaults (start=0, limitstart=0)
        foreach (['start', 'limitstart'] as $param) {
            if (isset($query[$param]) && (int) $query[$param] === 0) {
                unset($query[$param]);
            }
        }

        // Clean empty filter values
        if (isset($query['filter']) && is_array($query['filter'])) {
            $query['filter'] = $this->cleanEmptyValues($query['filter']);
            if (empty($query['filter'])) {
                unset($query['filter']);
            }
        }

        // Clean empty list values
        if (isset($query['list']) && is_array($query['list'])) {
            $query['list'] = $this->cleanEmptyValues($query['list']);
            if (empty($query['list'])) {
                unset($query['list']);
            }
        }

        // Remove top-level empty values
        foreach ($query as $key => $value) {
            if ($value === '' || $value === null) {
                unset($query[$key]);
            }
        }

        return $query;
    }

    /**
     * Recursively remove empty values from array
     *
     * @param array $array Input array
     *
     * @return array Cleaned array
     *
     * @since  1.0.0
     */
    protected function cleanEmptyValues(array $array): array
    {
        foreach ($array as $key => $value) {
            if (is_array($value)) {
                $array[$key] = $this->cleanEmptyValues($value);
                if (empty($array[$key])) {
                    unset($array[$key]);
                }
            } elseif ($value === '' || $value === null) {
                unset($array[$key]);
            }
        }

        return $array;
    }
    /**
     * Get the segment(s) for the items view
     *
     * Builds URL segments for the items list view, supporting both categorized and uncategorized listings.
     * This method handles two scenarios:
     *
     * 1. Items within a category: Builds the complete category path hierarchy from parent to child
     *    Example: /categories/electronics/phones
     *
     * 2. All items or search results: Returns only the root segment for menu matching
     *    Example: /items or /all-items
     *
     * The '0:root' segment is always appended to ensure proper menu item activation and SEF routing.
     * This virtual segment acts as an anchor point for Joomla's menu matching system.
     *
     * A link may name the category with an alias of its own (id:alias), as a product's link may
     * ({@see self::getItemSegment()}): the category's own part of the path takes that alias, its parents' parts
     * their own. The SEO preview names a category so, with the alias its save is to give it.
     *
     * @param int|string|null $id Category ID (null or 0 for uncategorized items view), or the ID and an alias (id:alias)
     * @param array $query An associative array of URL arguments
     *
     * @return array Array of URL segments indexed by category ID, always includes '0:root'
     *
     * @since  1.0.0
     */
    public function getItemsSegment($id, $query): array
    {
        $aliasPath = [];
        [$categoryId, $ownAlias] = array_pad(explode(':', (string) $id, 2), 2, '');
        $categoryId = (int) $categoryId;

        // Build category path hierarchy only when a specific category is requested.
        // Pass the target language when building a language-switch URL (&lang) so
        // the whole breadcrumb is resolved in that language; CategoryHelper owns
        // the per-language resolution + caching.
        if ($categoryId > 0) {
            $pathData = array_reverse(
                CategoryHelper::getCategoryPath($categoryId, $query['lang'] ?? null),
            );

            foreach ($pathData as $category) {
                // Its id where it has no alias, as a product's and a manufacturer's: with nothing in its place the
                // address would be its parent's.
                $aliasPath[$category['id']] = (string) ($category['alias'] ?: $category['id']);
            }

            if ($ownAlias !== '' && isset($aliasPath[$categoryId])) {
                $aliasPath[$categoryId] = $ownAlias;
            }
        }

        // Add virtual root segment for consistent menu item matching
        // This ensures the router can match both categorized and uncategorized items views
        $aliasPath[0] = '0:root';

        return $aliasPath;
    }

    /**
     * The category a segment names in the category the path has reached: by its alias, else by its number, as the link
     * of one with no alias has it.
     *
     * A number is no category where a product's link has it: by the product's alias there, and, where no category is
     * found here, by the number of a product with no alias or by any product's alias. Else it is the category of that
     * number, as an address from before the category had an alias has it. Where a category with no alias here and a
     * product with none have the same number, the address is the category's; the product opens with its number on the
     * path of any other category.
     *
     * @param string $segment The alias of the category, or its number.
     * @param array $query An associative array of URL arguments; category_id is the category the path has reached.
     *
     * @return int|false Category ID, or false if not found (the router rules stop on a false segment)
     *
     * @since  1.0.0
     */
    public function getItemsId($segment, $query)
    {
        $parentId = (int) ($query['category_id'] ?? 0);
        $dbquery = $this->db->getQuery(true)
            ->select($this->db->quoteName(['a.id', 'a.parent_id']))
            ->from($this->db->quoteName('#__alfa_categories', 'a'));

        if ($parentId > 0) {
            // Verify this segment is actually a child of the parent to prevent infinite nesting
            $dbquery->where($this->db->quoteName('a.parent_id') . ' = ' . $parentId);
        } else {
            // At the top a category of any level is found, one of the top level first: an alias is unique in its
            // parent alone.
            $dbquery->order($this->db->quoteName('a.parent_id') . ' ASC');
        }

        $this->whereNamed(query: $dbquery, table: '#__alfa_categories', key: 'id_category', segment: $segment);
        $category = $this->db->setQuery($dbquery)->loadObject();

        if (!is_numeric($segment)) {
            // False when no matching child category is found, as Joomla's own category lookup answers
            return $category === null ? false : (int) $category->id;
        }

        $here = $category !== null && (int) $category->parent_id === $parentId;

        if ($here && $category->alias !== '') {
            return (int) $category->id;
        }

        $product = $this->itemNamed(segment: $segment, categoryId: $here ? $parentId : 0);

        if ($here) {
            return $product === null || $product->alias === '' ? (int) $category->id : false;
        }

        return $product === null
            ? ($this->idByNumber(table: '#__alfa_categories', segment: $segment) ?: (int) $category?->id ?: false)
            : false;
    }

    /**
     * Get the segment(s) for an item
     *
     * Converts item ID to URL-friendly segment with caching
     *
     * @param string $id ID of the item to retrieve the segments for
     * @param array $query The request that is built right now
     *
     * @return array The segments of this item
     *
     * @since  1.0.0
     */
    public function getItemSegment($id, $query): array
    {
        // If ID doesn't contain alias yet, fetch it
        if (strpos($id, ':') === false) {
            // Resolve in the TARGET language when building a language-switch URL
            // (&lang in the query); otherwise the current request language. The
            // cache is keyed by language so one request can build URLs for many.
            $langTag = (string) ($query['lang'] ?? '');
            $cacheKey = $id . '|' . ($langTag !== '' ? $langTag : MultilingualHelper::getCurrentLanguageTag());

            if (isset(self::$itemAliasCache[$cacheKey])) {
                $alias = self::$itemAliasCache[$cacheKey];
            } else {
                $alias = MultilingualHelper::getTranslatedValue(
                    id:                (int) $id,
                    tableName:         '#__alfa_items',
                    primaryColumnName: 'id_item',
                    field:             'alias',
                    langTag:           $langTag,
                );

                self::$itemAliasCache[$cacheKey] = $alias;
            }

            // Fall back to the ID as slug if no translation exists yet.
            $id .= ':' . ($alias ?: $id);
        }

        // Return only the alias for clean SEF URLs
        [$void, $segment] = explode(':', $id, 2);

        return [$void => $segment];
    }

    /**
     * The product a segment names: by its alias, else by its number, as the link of one with no alias has it.
     *
     * @param string $segment Segment of the item to retrieve the ID for
     * @param array $query The request that is parsed right now
     *
     * @return int The id of this item, or 0 if not found
     *
     * @since  1.0.0
     */
    public function getItemId($segment, $query)
    {
        $categoryId = (int) ($query['category_id'] ?? 0);

        if ($categoryId > 0) {
            // The path's own, whatever category_id the address asks for after it.
            $this->app->getInput()->set('category_id', $query['category_id']);
            $this->categoryOfPath = $categoryId;

            $product = $this->itemNamed(segment: $segment, categoryId: $categoryId);

            if ($product !== null) {
                return (int) $product->id;
            }

            // Fall through: a valid item alias must never 404 just because the URL
            // used an unrelated category path.
        }

        return (int) $this->itemNamed(segment: $segment)?->id ?: $this->idByNumber(table: '#__alfa_items', segment: $segment);
    }

    /**
     * The product a segment names as the links do ({@see self::whereNamed()}), in a category's SUBTREE or in the whole
     * shop.
     *
     * The subtree, the category OR any descendant: a subcategory item is routinely listed on a parent category's page
     * (include_subcategories), so its URL can carry the parent's path (e.g. /test/test2 for an item that lives in
     * /test/testsub). Matching only the DIRECT category 404s such links.
     *
     * @param string $segment The segment.
     * @param int $categoryId The category, 0 for the whole shop.
     *
     * @return object|null Its id and its alias, '' for one with none.
     *
     * @since  3.0.0
     */
    private function itemNamed(string $segment, int $categoryId = 0): ?object
    {
        $dbquery = $this->db->getQuery(true)
            ->select($this->db->quoteName('i.id'))
            ->from($this->db->quoteName('#__alfa_items', 'i'));

        if ($categoryId > 0) {
            $dbquery->join('INNER', $this->db->quoteName('#__alfa_items_categories', 'ic') . ' ON ic.item_id = i.id')
                ->whereIn('ic.category_id', array_map('intval', array_merge([$categoryId], CategoryHelper::getDescendantIds($categoryId))));
        }

        $this->whereNamed(query: $dbquery, table: '#__alfa_items', key: 'id_item', segment: $segment, mainAlias: 'i');

        return $this->db->setQuery($dbquery)->loadObject();
    }

    /**
     * Get the segment(s) for a manufacturer
     *
     * Converts manufacturer ID to URL-friendly segment with caching
     *
     * @param string $id ID of the manufacturer to retrieve the segments for
     * @param array $query The request that is built right now
     *
     * @return array The segments of this manufacturer
     *
     * @since  1.0.0
     */
    public function getManufacturerSegment($id, $query): array
    {
        // If ID doesn't contain alias yet, fetch it
        if (strpos($id, ':') === false) {
            // Target language for a language-switch URL (&lang), else current.
            // Cache keyed by language so multi-language builds don't collide.
            $langTag = (string) ($query['lang'] ?? '');
            $cacheKey = $id . '|' . ($langTag !== '' ? $langTag : MultilingualHelper::getCurrentLanguageTag());

            if (isset(self::$manufacturerAliasCache[$cacheKey])) {
                $alias = self::$manufacturerAliasCache[$cacheKey];
            } else {
                $alias = MultilingualHelper::getTranslatedValue(
                    id:                (int) $id,
                    tableName:         '#__alfa_manufacturers',
                    primaryColumnName: 'id_manufacturer',
                    field:             'alias',
                    langTag:           $langTag,
                );

                self::$manufacturerAliasCache[$cacheKey] = $alias;
            }

            // Fall back to the ID as slug if no translation exists yet.
            $id .= ':' . ($alias ?: $id);
        }

        // Return only the alias for clean SEF URLs
        [$void, $segment] = explode(':', $id, 2);

        return [$void => $segment];
    }

    /**
     * The manufacturer a segment names: by its alias, else by its number, as the link of one with no alias has it.
     *
     * @param string $segment Segment of the manufacturer to retrieve the ID for
     * @param array $query The request that is parsed right now
     *
     * @return int The id of this manufacturer, or 0 if not found
     *
     * @since  1.0.0
     */
    public function getManufacturerId($segment, $query)
    {
        $dbquery = $this->db->getQuery(true)
            ->select($this->db->quoteName('a.id'))
            ->from($this->db->quoteName('#__alfa_manufacturers', 'a'));

        $this->whereNamed(query: $dbquery, table: '#__alfa_manufacturers', key: 'id_manufacturer', segment: $segment);

        return (int) $this->db->setQuery($dbquery)->loadResult() ?: $this->idByNumber(table: '#__alfa_manufacturers', segment: $segment);
    }

    /**
     * Keep the records a segment names as their own links do: by the alias in the page's language, else the default
     * one's, or by the number of a record with none. An alias may be a number too: the record whose alias it is goes
     * before the one whose number it is.
     *
     * @param QueryInterface $query The query, with the records' table in it; the alias is added to what it selects.
     * @param string $table The records' table.
     * @param string $key The records' column in their language tables.
     * @param string $segment The segment.
     * @param string $mainAlias The records' table's name in the query.
     *
     * @since  3.0.0
     */
    private function whereNamed(QueryInterface $query, string $table, string $key, string $segment, string $mainAlias = 'a'): void
    {
        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         $mainAlias,
            mainPrimaryColumn: 'id',
            langTableBase:     $table,
            langPrimaryColumn: $key,
            fields:            ['alias'],
        );

        // The alias is an expression, so it is compared in HAVING.
        $alias = $this->db->quoteName('alias');
        $named = $alias . ' = ' . $this->db->quote($segment);

        if (!is_numeric($segment)) {
            $query->having($named);

            return;
        }

        // The alias found goes before the empty one.
        $query->having('(' . $named . ' OR (' . $alias . " = '' AND " . $this->db->quoteName($mainAlias . '.id') . ' = ' . (int) $segment . '))')
            ->order($alias . ' DESC');
    }

    /**
     * The record whose number a segment is, whatever its alias: an address kept from when it had none, or written by
     * hand. Asked once no record is named by the segment.
     *
     * @param string $table The records' table.
     * @param string $segment The segment.
     *
     * @return int Its id, 0 when the segment is no number or no record has it.
     *
     * @since  3.0.0
     */
    private function idByNumber(string $table, string $segment): int
    {
        if (!is_numeric($segment)) {
            return 0;
        }

        return (int) $this->db->setQuery(
            $this->db->getQuery(true)
                ->select($this->db->quoteName('id'))
                ->from($this->db->quoteName($table))
                ->where($this->db->quoteName('id') . ' = ' . (int) $segment),
        )->loadResult();
    }

    /**
     * The segment of one of the customer's orders: its id. The order belongs to the customer logged in, so the
     * address names no more than the number the customer knows it by.
     *
     * @param string $id The order's id.
     * @param array $query The request that is built right now.
     *
     * @return array<int, string>
     *
     * @since  3.0.0
     */
    public function getOrderSegment($id, $query): array
    {
        $id = (int) $id;

        return [$id => (string) $id];
    }

    /**
     * The order a segment names: a positive whole number, else none. Whose order it is, the order view asks.
     *
     * @param string $segment The segment.
     * @param array $query The request that is parsed right now.
     *
     * @return int|false
     *
     * @since  3.0.0
     */
    public function getOrderId($segment, $query)
    {
        return preg_match('/^[1-9][0-9]{0,9}$/', (string) $segment) === 1 ? (int) $segment : false;
    }
}
