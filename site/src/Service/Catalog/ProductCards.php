<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\Views;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RelatedLink;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Alfa\Component\Alfa\Administrator\Service\Maintenance\MaintenanceState;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Model\ItemsModel;
use Alfa\Component\Alfa\Site\View\Items\HtmlView as ItemsView;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * The shop's cards of the products and the categories a text names ({aitem 2531}, {aitem 2531 variant=17},
 * {aitem sku=AB-12}, {acategory 5 show=products count=4 order=price on_sale=1}): each product's card as the shop's
 * lists draw it, the listing's own card (html/com_alfa/items/default_item.php when the template overrides it) with its
 * price, its stock line and its add to cart, opening on the variant named; and each category's first products in the
 * order asked, after the filters of its page asked, with its name and a link to its page with those filters and that
 * order, the list the grid shows the start of. The whole shop ({acategory all show=products}) is category 0: its
 * first products, of every category, linked to the shop's products page the same way.
 *
 * A product or a variant is named by its number or by its SKU: the shop's SKU registry (#__alfa_skus) holds every SKU
 * once, a product's own or a variant's, so a SKU names one product, and its card opens on the variant when the SKU is a
 * variant's. A card opens on a variant as a related product's card does ({@see RelatedProducts::selectionOf()}): on that
 * variant's values, with its picture, price and stock, and its link and its add to cart carry them.
 *
 * Visibility is the shop's: a product shows only when the listing would list it to the visitor (published, inside its
 * publish window, allowed to the visitor, in stock when the shop hides what is not), a variant only when it is published
 * and the card opens on it (in stock when the shop hides what is not), and a category only when its page would open
 * (published, allowed to the visitor, under published categories).
 *
 * Bounded by kind, whatever the number of tokens: one read for the SKUs, one for the categories, one statement for the
 * categories' first products ({@see ItemsModel::firstOfCategories()}) for each way of asking (a count, the filters;
 * a category filtered by a field's values, and the whole shop, in a statement of their own),
 * and one read of the listing for every card, a product named twice on different variants in a further read for each.
 * A unit, a SKU or a category read once is not read again in the request. The caller bounds how many it names.
 *
 * The cards are drawn by the listing's view as a related product's are ({@see ItemsView::cardsFor()}): from each
 * product's own levels, its default category's and the Options, never a menu item's, and drawn again from the same
 * levels when a shopper changes a variant on one (their reload carries the related context). The page they are drawn
 * on gets the cards' styles and, while the shop sells online, the scripts of the buy form.
 *
 * @since  2.3.0
 */
final class ProductCards
{
    /**
     * How many of a category's first products its grid shows when the variable does not say: a display limit.
     *
     * @since  2.3.0
     */
    public const CATEGORY_COUNT = 8;

    /**
     * The most products a category's grid shows, whatever the variable says: a display limit.
     *
     * @since  2.3.0
     */
    public const CATEGORY_COUNT_MAX = 24;

    /**
     * The cards drawn in this request, by "product id|variant id" (0 for none): '' for one read and not shown.
     *
     * @var array<string, string>
     *
     * @since  2.3.0
     */
    private static array $cards = [];

    /**
     * The unit of each SKU read in this request, by the SKU in lower case: "product id|variant id", '' for none.
     *
     * @var array<string, string>
     *
     * @since  2.3.0
     */
    private static array $skus = [];

    /**
     * The categories read in this request, by id: name and listing options, or null for one not shown.
     *
     * @var array<int, array{name: string, options: array<string, mixed>}|null>
     *
     * @since  2.3.0
     */
    private static array $categories = [];

    /**
     * Each category's first products read in this request, by the way it was asked ({@see self::categoryKey()}).
     *
     * @var array<string, list<int>>
     *
     * @since  2.3.0
     */
    private static array $first = [];

    /**
     * The cards of the products and categories a text names.
     *
     * @param list<array{0: int, 1: int}> $units The products named by their number: [product id, variant id], 0 for
     *                                           no variant.
     * @param list<string> $skus The products named by their SKU.
     * @param list<array{id: int, count: int, order: string, filters: array<string, mixed>}> $categories The categories,
     *        each with how many of its products, in which of the shop's orders ('' for the category's own) and after
     *        which filters of its page, as its address gives them (filter[...], {@see ItemsModel::filterAs()}); id 0 is
     *        the whole shop.
     *
     * @return array{
     *     units: array<string, string>,
     *     skus: array<string, string>,
     *     categories: array<string, array{name: string, link: string, cards: list<string>}>
     * } The cards of the units named and of the SKUs' units, by "product id|variant id"; each SKU's unit, by the SKU in
     *   lower case; each category's name, link and cards, by {@see self::categoryKey()}. What is not shown is absent.
     *
     * @since  2.3.0
     */
    public static function of(array $units, array $skus, array $categories): array
    {
        $none = ['units' => [], 'skus' => [], 'categories' => []];
        $units = array_values(array_unique(array_map(
            static fn (array $unit): string => max(0, (int) $unit[0]) . '|' . max(0, (int) $unit[1]),
            array_filter($units, static fn (array $unit): bool => (int) $unit[0] > 0),
        )));
        $skus = array_values(array_unique(array_filter(array_map(static fn (mixed $sku): string => mb_strtolower(trim((string) $sku)), $skus), static fn (string $sku): bool => $sku !== '')));
        $categories = array_values(array_filter($categories, static fn (array $category): bool => (int) $category['id'] >= 0));

        if (($units === [] && $skus === [] && $categories === []) || MaintenanceState::active()) {
            return $none;
        }

        self::readSkus(skus: $skus);
        self::readCategories(categoryIds: array_values(array_unique(array_map(static fn (array $category): int => (int) $category['id'], $categories))));
        self::readFirst(categories: $categories);

        // Every unit the text names, of all three kinds, drawn together.
        $wanted = $units;

        foreach ($skus as $sku) {
            if ((self::$skus[$sku] ?? '') !== '') {
                $wanted[] = self::$skus[$sku];
            }
        }

        foreach ($categories as $category) {
            foreach (self::$first[self::categoryKey(category: $category)] ?? [] as $itemId) {
                $wanted[] = $itemId . '|0';
            }
        }

        self::draw(units: array_values(array_unique($wanted)));

        $out = $none;

        foreach ($units as $unit) {
            if ((self::$cards[$unit] ?? '') !== '') {
                $out['units'][$unit] = self::$cards[$unit];
            }
        }

        foreach ($skus as $sku) {
            $unit = self::$skus[$sku] ?? '';

            if ($unit !== '' && (self::$cards[$unit] ?? '') !== '') {
                $out['skus'][$sku] = $unit;
                $out['units'][$unit] = self::$cards[$unit];
            }
        }

        foreach ($categories as $category) {
            $key = self::categoryKey(category: $category);
            $read = self::$categories[(int) $category['id']] ?? null;
            $cards = array_values(array_filter(array_map(
                static fn (int $itemId): string => self::$cards[$itemId . '|0'] ?? '',
                self::$first[$key] ?? [],
            ), static fn (string $card): bool => $card !== ''));

            if ($read !== null && $cards !== []) {
                $out['categories'][$key] = ['name' => $read['name'], 'link' => self::link(category: $category), 'cards' => $cards];
            }
        }

        return $out;
    }

    /**
     * The key of a category as a text asks for it: its number (0 for the whole shop), how many, the order and the
     * filters, the same filters in the same order being the same key.
     *
     * @param array{id: int, count: int, order: string, filters: array<string, mixed>} $category The category asked.
     *
     * @since  2.3.0
     */
    public static function categoryKey(array $category): string
    {
        return (int) $category['id'] . '|' . self::count(count: (int) $category['count']) . '|' . $category['order'] . '|' . json_encode($category['filters']);
    }

    /**
     * How many products a category's grid shows: the count asked within the display limit, the default when none.
     *
     * @param int $count The count asked, 0 for none.
     *
     * @since  2.3.0
     */
    public static function count(int $count): int
    {
        return $count > 0 ? min(self::CATEGORY_COUNT_MAX, $count) : self::CATEGORY_COUNT;
    }

    /**
     * Forget what this request read and drew: after the catalogue changed in the same request, and between the runs
     * of a test.
     *
     * @since  2.3.0
     */
    public static function forget(): void
    {
        self::$cards = [];
        self::$skus = [];
        self::$categories = [];
        self::$first = [];
    }

    /**
     * The address a category's grid links to: the category's page (the page of all the products for category 0) with
     * the filters and the sort the grid was read with, as the page writes them in its address ({@see TextTokens::address()}),
     * routed. The page reads them as the grid read them, so the link opens the list the grid shows the start of; a
     * grid of no filter and its category's own order links to the plain page.
     *
     * @param array{id: int, count: int, order: string, filters: array<string, mixed>} $category The category asked.
     *
     * @since  2.3.0
     */
    private static function link(array $category): string
    {
        return Route::_(TextTokens::address(categoryId: (int) $category['id'], filters: (array) $category['filters'], ordering: (string) $category['order']), false);
    }

    /**
     * The unit of each SKU not read yet, in one read of the SKU registry: the product, and the variant when the SKU is
     * a variant's. The registry compares a SKU as its column does (letter case does not count). Visibility is the card
     * read's.
     *
     * @param list<string> $skus The SKUs, lower case.
     *
     * @since  2.3.0
     */
    private static function readSkus(array $skus): void
    {
        $pending = array_values(array_filter($skus, static fn (string $sku): bool => !isset(self::$skus[$sku])));

        if ($pending === []) {
            return;
        }

        foreach ($pending as $sku) {
            self::$skus[$sku] = '';
        }

        $db = self::db();
        $query = $db->getQuery(true)
            ->select($db->quoteName(['s.sku', 's.item_id', 's.combination_id']))
            ->from($db->quoteName('#__alfa_skus', 's'))
            ->whereIn($db->quoteName('s.sku'), $pending, ParameterType::STRING);

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $sku = mb_strtolower(trim((string) $row->sku));

            if (isset(self::$skus[$sku])) {
                self::$skus[$sku] = (int) $row->item_id . '|' . (int) $row->combination_id;
            }
        }
    }

    /**
     * The categories not read yet, in one read: those the visitor may open (published and allowed to the visitor),
     * with their name in the page's language and their listing options; then each is kept only when every category
     * above it is one too, as the shop's navigation and the category's address need ({@see CategoryHelper::getCategoryPath()},
     * the router's own cached read). Category 0, the whole shop, is read from nothing: no name, the Options' order.
     *
     * @param list<int> $categoryIds The categories, 0 for the whole shop.
     *
     * @since  2.3.0
     */
    private static function readCategories(array $categoryIds): void
    {
        $pending = array_values(array_filter($categoryIds, static fn (int $id): bool => !\array_key_exists($id, self::$categories)));

        // The whole shop: no name, the Options' order.
        if (\in_array(0, $pending, true)) {
            self::$categories[0] = ['name' => '', 'options' => []];
            $pending = array_values(array_diff($pending, [0]));
        }

        if ($pending === []) {
            return;
        }

        $db = self::db();
        $query = $db->getQuery(true)
            ->select([$db->quoteName('a.id'), $db->quoteName('a.list_options')])
            ->from($db->quoteName('#__alfa_categories', 'a'))
            ->whereIn($db->quoteName('a.id'), $pending)
            ->where($db->quoteName('a.state') . ' = 1');

        (new CatalogAccessPolicy())->applyToCategories($query, 'a');

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_categories',
            langPrimaryColumn: 'id_category',
            fields:            ['name'],
        );

        foreach ($pending as $categoryId) {
            self::$categories[$categoryId] = null;
        }

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $categoryId = (int) $row->id;
            $path = CategoryHelper::getCategoryPath($categoryId);
            $top = $path === [] ? null : reset($path);
            $self = $path === [] ? null : end($path);

            if ($top === false || $top === null || $self === false || (int) ($self['id'] ?? 0) !== $categoryId || (int) ($top['parent_id'] ?? -1) !== 0) {
                continue;
            }

            self::$categories[$categoryId] = [
                'name' => trim((string) ($row->name ?? '')),
                'options' => (array) (json_decode((string) ($row->list_options ?? ''), true) ?: []),
            ];
        }
    }

    /**
     * The first products of the categories shown and not ranked yet for the way they are asked: one statement
     * ({@see ItemsModel::firstOfCategories()}) for the categories asked with the same count and the same filters, each
     * category once in it, in the order asked (the category's own when none). The filters are handed to the listing as
     * its page's address gives them ({@see ItemsModel::filterAs()}), so it reads them as the page reads them. A category
     * filtered by a field's values is ranked in a statement of its own, since the page decides which fields' filters
     * apply from the facets of that category's products (a field's ShowOn rule); so is the whole shop, which is no
     * category's.
     *
     * @param list<array{id: int, count: int, order: string, filters: array<string, mixed>}> $categories The categories
     *        asked.
     *
     * @since  2.3.0
     */
    private static function readFirst(array $categories): void
    {
        // Each statement: how many, the filters, and the categories it ranks; $shared holds, by count and filters, the
        // statements other categories asked the same way may join.
        $rounds = [];
        $shared = [];

        foreach ($categories as $category) {
            $key = self::categoryKey(category: $category);
            $categoryId = (int) $category['id'];

            if (isset(self::$first[$key])) {
                continue;
            }

            self::$first[$key] = [];

            if (self::$categories[$categoryId] === null) {
                continue;
            }

            $options = self::$categories[$categoryId]['options'];

            if ($category['order'] !== '') {
                $options['items_ordering'] = $category['order'];
            }

            // A category asked twice the same way is ranked once; asked in two orders, in two statements.
            $count = self::count(count: (int) $category['count']);
            $filters = (array) $category['filters'];
            $alone = $categoryId === 0 || isset($filters['fields']);
            $way = $count . '|' . json_encode($filters);
            $round = null;

            foreach ($alone ? [] : ($shared[$way] ?? []) as $index) {
                if (!isset($rounds[$index]['asked'][$categoryId])) {
                    $round = $index;

                    break;
                }
            }

            if ($round === null) {
                $round = \count($rounds);
                $rounds[] = ['count' => $count, 'filters' => $filters, 'asked' => []];

                if (!$alone) {
                    $shared[$way][] = $round;
                }
            }

            $rounds[$round]['asked'][$categoryId] = ['key' => $key, 'options' => $options];
        }

        foreach ($rounds as $round) {
            $first = self::model()->filterAs(filters: $round['filters'])->firstOfCategories(
                listOptions: array_map(static fn (array $one): array => $one['options'], $round['asked']),
                count: $round['count'],
            );

            foreach ($round['asked'] as $categoryId => $one) {
                self::$first[$one['key']] = array_map('intval', $first[$categoryId] ?? []);
            }
        }
    }

    /**
     * Draw the cards of the units not drawn yet: the products named without a variant in one read of the listing, and
     * the ones opening on a variant in a further read for each variant of a product named twice. The listing lists
     * back the products it shows the visitor; a card opens on its variant when the product offers it and the card stands
     * on it; any other unit is remembered as not shown. The page gets the cards' assets when one is drawn.
     *
     * @param list<string> $units The units, "product id|variant id".
     *
     * @since  2.3.0
     */
    private static function draw(array $units): void
    {
        $pending = array_values(array_filter($units, static fn (string $unit): bool => !isset(self::$cards[$unit])));

        if ($pending === []) {
            return;
        }

        foreach ($pending as $unit) {
            self::$cards[$unit] = '';
        }

        $app = Factory::getApplication();
        $document = $app instanceof CMSWebApplicationInterface ? $app->getDocument() : null;

        if (!$document instanceof HtmlDocument) {
            return;
        }

        // Each product once in a read: a product named on two variants is read again for the second.
        $rounds = [];

        foreach ($pending as $unit) {
            [$itemId, $combinationId] = array_map('intval', explode('|', $unit));
            $round = 0;

            while (isset($rounds[$round][$itemId])) {
                $round++;
            }

            $rounds[$round][$itemId] = $combinationId;
        }

        $drawn = false;
        $sellsOnline = ShopMode::sellsOnline();

        foreach ($rounds as $round) {
            $links = [];
            $selections = [];
            $variants = array_filter($round, static fn (int $combinationId): bool => $combinationId > 0);
            $data = $variants === [] ? [] : ItemFieldsHelper::getDataForItems(itemIds: array_keys($variants));

            foreach ($round as $itemId => $combinationId) {
                if ($combinationId === 0) {
                    $links[$itemId] = RelatedLink::to($itemId);

                    continue;
                }

                $link = RelatedLink::to($itemId)->onCombination($combinationId);
                $selection = isset($data[$itemId]) ? RelatedProducts::selectionOf(data: $data[$itemId], link: $link) : null;

                if ($selection !== null) {
                    $links[$itemId] = $link;
                    $selections[$itemId] = $selection;
                }
            }

            if ($links === []) {
                continue;
            }

            $model = self::model();
            $model->setState('filter.id', array_keys($links));
            $model->setState('list.limit', 0);
            $model->setState('list.start', 0);
            $model->setState('list.ordering', 'a.id');
            $model->setState('list.direction', 'ASC');
            $model->setState('list.fullordering', 'a.id ASC');
            // Drawn outside a listing, as a related product's card: drawn again from the same levels on a variant change.
            $model->setState('card.context', ItemsView::CONTEXT_RELATED);
            $model->setState('card.selections', $selections);
            $rows = array_values(array_filter(
                array_filter((array) $model->getItems(), 'is_object'),
                static fn (object $row): bool => isset($links[(int) $row->id]) && RelatedProducts::stands(row: $row, link: $links[(int) $row->id]),
            ));

            if ($rows === []) {
                continue;
            }

            $sellsOnline = (bool) ($rows[0]->sellsOnline ?? $sellsOnline);

            foreach (self::view(document: $document)->cardsFor(items: $rows) as $itemId => $card) {
                self::$cards[(int) $itemId . '|' . (int) $round[(int) $itemId]] = $card;
                $drawn = true;
            }
        }

        if (!$drawn) {
            return;
        }

        // The listing's looks, and while the cards sell the buy form's scripts and the token they post with.
        $assets = $document->getWebAssetManager();
        $assets->useStyle('com_alfa.list')->useStyle('com_alfa.item');

        if ($sellsOnline) {
            $assets->useScript('com_alfa.item.recalculate')
                ->usePreset('com_alfa.item.addtocart')
                ->useScript('com_alfa.item.variant')
                ->useScript('com_alfa.showon.engine');
            $document->addScriptOptions('csrf.token', Session::getFormToken());
        }
    }

    /**
     * The listing's view, to draw the cards with: the component's words loaded wherever the text is, and its assets
     * registered.
     *
     * @param HtmlDocument $document The page.
     *
     * @since  2.3.0
     */
    private static function view(HtmlDocument $document): ItemsView
    {
        $app = Factory::getApplication();
        $app->getLanguage()->load('com_alfa', JPATH_SITE);
        $document->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');

        $view = Views::create(ItemsView::class, ['base_path' => JPATH_SITE . '/components/com_alfa', 'option' => 'com_alfa']);
        $view->setDocument($document);

        return $view;
    }

    /**
     * A fresh listing model that reads nothing from the request: no category of the page's, so each card is drawn
     * from its own levels and its default category's.
     *
     * @since  2.3.0
     */
    private static function model(): ItemsModel
    {
        $model = Models::create(ItemsModel::class, ['ignore_request' => true]);
        $model->setCategoryContext(categoryId: 0);

        return $model;
    }

    /**
     * The database.
     *
     * @since  2.3.0
     */
    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}
