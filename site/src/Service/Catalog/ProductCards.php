<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy;
use Alfa\Component\Alfa\Administrator\Service\Maintenance\MaintenanceState;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Model\ItemsModel;
use Alfa\Component\Alfa\Site\View\Items\HtmlView as ItemsView;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * The shop's cards of the products and the categories a text names ({alfaitem 12}, {alfaitem sku=AB-12},
 * {alfacategory 5}, written in an article or in any text that runs the content plugins): each product's card as the
 * shop's lists draw it, the listing's own card (html/com_alfa/items/default_item.php when the template overrides it)
 * with its price, its stock line and its add to cart, and each category's first products in the category's own order,
 * with its name and its link.
 *
 * Visibility is the shop's: a product shows only when the listing would list it to the visitor (published, inside its
 * publish window, allowed to the visitor, in stock when the shop hides what is not), and a category only when its page
 * would open (published, allowed to the visitor, under published categories), with the products its page lists first.
 *
 * Bounded by kind, whatever the number of tokens: one read for the SKUs, one for the categories, one statement for the
 * categories' first products ({@see ItemsModel::firstOfCategories()}) and one read of the listing for every card
 * ({@see ItemsModel::getItems()}, with its own batched reads of prices, media and fields and the catalogue's caches);
 * a product, a SKU or a category read once is not read again in the request. The caller bounds how many it names.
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
     * The cards drawn in this request, by product id: '' for a product read and not shown to the visitor.
     *
     * @var array<int, string>
     *
     * @since  2.3.0
     */
    private static array $cards = [];

    /**
     * The products of each SKU read in this request, by the SKU in lower case, lowest id first.
     *
     * @var array<string, list<int>>
     *
     * @since  2.3.0
     */
    private static array $skus = [];

    /**
     * The categories read in this request, by id: name, link (not escaped) and listing options, or null for one not
     * shown.
     *
     * @var array<int, array{name: string, link: string, options: array<string, mixed>}|null>
     *
     * @since  2.3.0
     */
    private static array $categories = [];

    /**
     * Each category's first products read in this request, by "category id|count".
     *
     * @var array<string, list<int>>
     *
     * @since  2.3.0
     */
    private static array $first = [];

    /**
     * The cards of the products and categories a text names.
     *
     * @param int[] $itemIds The products named by their id.
     * @param string[] $skus The products named by their SKU.
     * @param int[] $categoryIds The categories.
     * @param int $perCategory How many of a category's first products its grid shows.
     *
     * @return array{
     *     items: array<int, string>,
     *     skus: array<string, int>,
     *     categories: array<int, array{name: string, link: string, cards: list<string>}>
     * } The cards of the products named, by id, a SKU's product's among them; each SKU's product, the first of its
     *   products shown, by the SKU in lower case; each category's name, link and cards. What is not shown to the
     *   visitor is absent.
     *
     * @since  2.3.0
     */
    public static function of(array $itemIds, array $skus, array $categoryIds, int $perCategory): array
    {
        $none = ['items' => [], 'skus' => [], 'categories' => []];
        $itemIds = self::ids(values: $itemIds);
        $categoryIds = self::ids(values: $categoryIds);
        $skus = array_values(array_unique(array_filter(array_map(static fn (mixed $sku): string => mb_strtolower(trim((string) $sku)), $skus), static fn (string $sku): bool => $sku !== '')));
        $perCategory = max(1, $perCategory);

        if (($itemIds === [] && $skus === [] && $categoryIds === []) || MaintenanceState::active()) {
            return $none;
        }

        self::readSkus(skus: $skus);
        self::readCategories(categoryIds: $categoryIds);
        self::readFirst(categoryIds: $categoryIds, count: $perCategory);

        // Every product the text names, of all three kinds, in one read of the listing.
        $wanted = $itemIds;

        foreach ($skus as $sku) {
            $wanted = array_merge($wanted, self::$skus[$sku] ?? []);
        }

        foreach ($categoryIds as $categoryId) {
            $wanted = array_merge($wanted, self::$first[$categoryId . '|' . $perCategory] ?? []);
        }

        self::draw(itemIds: array_values(array_unique($wanted)));

        $out = $none;

        foreach ($itemIds as $itemId) {
            if ((self::$cards[$itemId] ?? '') !== '') {
                $out['items'][$itemId] = self::$cards[$itemId];
            }
        }

        foreach ($skus as $sku) {
            foreach (self::$skus[$sku] ?? [] as $itemId) {
                if ((self::$cards[$itemId] ?? '') !== '') {
                    $out['skus'][$sku] = $itemId;
                    $out['items'][$itemId] = self::$cards[$itemId];

                    break;
                }
            }
        }

        foreach ($categoryIds as $categoryId) {
            $category = self::$categories[$categoryId] ?? null;
            $cards = array_values(array_filter(array_map(
                static fn (int $itemId): string => self::$cards[$itemId] ?? '',
                self::$first[$categoryId . '|' . $perCategory] ?? [],
            ), static fn (string $card): bool => $card !== ''));

            if ($category !== null && $cards !== []) {
                $out['categories'][$categoryId] = ['name' => $category['name'], 'link' => $category['link'], 'cards' => $cards];
            }
        }

        return $out;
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
     * The products of the SKUs not read yet, in one read: any product whose SKU is one of them, compared as the
     * column compares (letter case does not count), lowest id first. Visibility is the card read's.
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

        $db = self::db();
        $query = $db->getQuery(true)
            ->select([$db->quoteName('a.id'), $db->quoteName('a.sku')])
            ->from($db->quoteName('#__alfa_items', 'a'))
            ->whereIn($db->quoteName('a.sku'), $pending, ParameterType::STRING)
            ->order($db->quoteName('a.id') . ' ASC');

        foreach ($pending as $sku) {
            self::$skus[$sku] = [];
        }

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $sku = mb_strtolower(trim((string) $row->sku));

            if (isset(self::$skus[$sku])) {
                self::$skus[$sku][] = (int) $row->id;
            }
        }
    }

    /**
     * The categories not read yet, in one read: those the visitor may open (published and allowed to the visitor),
     * with their name in the page's language and their listing options; then each is kept only when every category
     * above it is one too, as the shop's navigation and the category's address need ({@see CategoryHelper::getCategoryPath()},
     * the router's own cached read), and given its link.
     *
     * @param list<int> $categoryIds The categories.
     *
     * @since  2.3.0
     */
    private static function readCategories(array $categoryIds): void
    {
        $pending = array_values(array_filter($categoryIds, static fn (int $id): bool => !\array_key_exists($id, self::$categories)));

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
                'link' => Route::_('index.php?option=com_alfa&view=items&category_id=' . $categoryId, false),
                'options' => (array) (json_decode((string) ($row->list_options ?? ''), true) ?: []),
            ];
        }
    }

    /**
     * The first products of the categories shown and not ranked yet for this count, in one statement
     * ({@see ItemsModel::firstOfCategories()}).
     *
     * @param list<int> $categoryIds The categories.
     * @param int $count How many of each.
     *
     * @since  2.3.0
     */
    private static function readFirst(array $categoryIds, int $count): void
    {
        $options = [];

        foreach ($categoryIds as $categoryId) {
            if (!isset(self::$first[$categoryId . '|' . $count])) {
                self::$first[$categoryId . '|' . $count] = [];

                if (self::$categories[$categoryId] !== null) {
                    $options[$categoryId] = self::$categories[$categoryId]['options'];
                }
            }
        }

        if ($options === []) {
            return;
        }

        foreach (self::model()->firstOfCategories(listOptions: $options, count: $count) as $categoryId => $itemIds) {
            self::$first[$categoryId . '|' . $count] = $itemIds;
        }
    }

    /**
     * Draw the cards of the products not drawn yet, read in one read of the listing: the products the listing lists to
     * the visitor come back and are drawn; any other is remembered as not shown. The page gets the cards' assets when
     * one is drawn.
     *
     * @param list<int> $itemIds The products.
     *
     * @since  2.3.0
     */
    private static function draw(array $itemIds): void
    {
        $pending = array_values(array_filter($itemIds, static fn (int $id): bool => !isset(self::$cards[$id])));

        if ($pending === []) {
            return;
        }

        foreach ($pending as $itemId) {
            self::$cards[$itemId] = '';
        }

        $app = Factory::getApplication();
        $document = $app->getDocument();

        if (!$document instanceof HtmlDocument) {
            return;
        }

        $model = self::model();
        $model->setState('filter.id', $pending);
        $model->setState('list.limit', 0);
        $model->setState('list.start', 0);
        $model->setState('list.ordering', 'a.id');
        $model->setState('list.direction', 'ASC');
        $model->setState('list.fullordering', 'a.id ASC');
        // Drawn outside a listing, as a related product's card: drawn again from the same levels on a variant change.
        $model->setState('card.context', ItemsView::CONTEXT_RELATED);
        $rows = array_values(array_filter((array) $model->getItems(), 'is_object'));

        if ($rows === []) {
            return;
        }

        // The card's words are the component's, wherever the text is.
        $app->getLanguage()->load('com_alfa', JPATH_SITE);

        $assets = $document->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_alfa');

        /** @var ItemsView $view */
        $view = $app->bootComponent('com_alfa')->getMVCFactory()->createView(
            'Items',
            'Site',
            'Html',
            ['base_path' => JPATH_SITE . '/components/com_alfa', 'option' => 'com_alfa'],
        );
        $view->setDocument($document);

        foreach ($view->cardsFor(items: $rows) as $itemId => $card) {
            self::$cards[(int) $itemId] = $card;
        }

        // The listing's looks, and while the cards sell the buy form's scripts and the token they post with.
        $assets->useStyle('com_alfa.list')->useStyle('com_alfa.item');

        if ((bool) ($rows[0]->sellsOnline ?? ShopMode::sellsOnline())) {
            $assets->useScript('com_alfa.item.recalculate')
                ->usePreset('com_alfa.item.addtocart')
                ->useScript('com_alfa.item.variant')
                ->useScript('com_alfa.showon.engine');
            $document->addScriptOptions('csrf.token', Session::getFormToken());
        }
    }

    /**
     * A fresh listing model that reads nothing from the request: no category of the page's, so each card is drawn
     * from its own levels and its default category's.
     *
     * @since  2.3.0
     */
    private static function model(): ItemsModel
    {
        /** @var ItemsModel $model */
        $model = Factory::getApplication()->bootComponent('com_alfa')->getMVCFactory()->createModel('Items', 'Site', ['ignore_request' => true]);
        $model->setCategoryContext(categoryId: 0);

        return $model;
    }

    /**
     * Whole positive numbers, each once, in their order.
     *
     * @param array<mixed> $values The values.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    private static function ids(array $values): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $values), static fn (int $id): bool => $id > 0)));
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
