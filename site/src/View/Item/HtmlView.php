<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\View\Item;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceMap;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\Surfaces;
use Alfa\Component\Alfa\Administrator\Event\Payments\ItemViewEvent as PaymentsItemViewEvent;
use Alfa\Component\Alfa\Administrator\Event\Shipments\ItemViewEvent as ShipmentsItemViewEvent;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\Views;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Plugin\PluginUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryAncestry;
use Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Helper\ContentPrepare;
use Alfa\Component\Alfa\Site\Helper\PageCache;
use Alfa\Component\Alfa\Site\Helper\PageParams;
use Alfa\Component\Alfa\Site\Helper\PageProduct;
use Alfa\Component\Alfa\Site\Helper\PageSections;
use Alfa\Component\Alfa\Site\Helper\PriceSettings;
use Alfa\Component\Alfa\Site\Helper\RecentlyViewed;
use Alfa\Component\Alfa\Site\Helper\SlotResolver;
use Alfa\Component\Alfa\Site\Model\ItemModel;
use Alfa\Component\Alfa\Site\Service\Catalog\RelatedProducts;
use Alfa\Component\Alfa\Site\View\HtmlView as BaseHtmlView;
use Alfa\Component\Alfa\Site\View\Items\HtmlView as ItemsView;
use Exception;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Throwable;

/**
 * View class for a list of Alfa.
 *
 * @since  1.0.0
 */
class HtmlView extends BaseHtmlView
{
    protected $state;

    protected $item;

    protected $form;

    protected $params;

    protected $payment_methods;

    protected $category_id;

    /** @var string Resolved sub-template for the "images" slot */
    protected $imagesTpl = 'images';

    /**
     * @var int How many columns the images grid (default_images-grid.php) has on a wide screen, 2 to 4: the
     *          item's, else its default category's, else the menu item's or the Options'
     */
    protected int $imagesGridColumns = 2;

    /** @var string Resolved sub-template for the "manufacturers" slot */
    protected $manufacturersTpl = 'manufacturers';

    /** @var string Resolved sub-template for the "categories" slot */
    protected $categoriesTpl = 'categories';

    /** @var string Resolved sub-template for the "related" slot: the product's related products */
    protected string $relatedTpl = 'related';

    /**
     * @var array<int, string> The related products' cards, the listing's own, in the order staff set and by
     *                         product id: every one the listing shows the visitor; empty for none
     */
    protected array $relatedCards = [];

    /**
     * @var string How the page sections under the two columns are drawn: stacked, tabs or accordion (the product's
     *             choice, else its default category's, the menu item's, the Options'); '' on the buy-form reload,
     *             which draws none. A section placed elsewhere on the page is a block at its place whatever is chosen
     */
    protected string $sectionsMode = 'stacked';

    /**
     * @var bool Whether the buy box draws the payment and shipping methods, in their frame (the menu item's choice,
     *           else the Options'); a page section of {apayment} or {ashipping} draws its own block either way
     */
    protected bool $methodsShown = true;

    /**
     * The shop's price display settings, resolved once for every price the page draws (PriceSettings::get()).
     *
     * @var array<string, mixed>
     *
     * @since  2.3.0
     */
    public array $priceSettings = [];

    /**
     * Display the view
     *
     * @param string $tpl Template name
     *
     * @return void
     *
     * @throws Exception
     * @since  1.0.0
     */
    public function display($tpl = null)
    {
        $app = WebApp::of(Factory::getApplication());
        $input = $app->getInput();
        $user = $app->getIdentity();
        $model = Models::of($this->getModel(), ItemModel::class);

        // A PRODUCT PAGE OPENED TO CHANGE A CART LINE (edit_line, linked from every line of the cart) draws that line's
        // choices and the visitor's Update form at an address every visitor can ask: never stored in Joomla's page cache,
        // whatever plugin is enabled. Any edit_line, the visitor's own or not: a plain copy stored at that
        // address would be served to the line's owner, before this view runs, in place of the edit form.
        if (RequestScalar::int($input, 'edit_line', 0) > 0) {
            PageCache::excludeResponse();
        }

        $this->params = PageParams::of($app);

        $this->category_id = RequestScalar::int($input, 'category_id', 0);

        $this->state = $model->getState();

        $this->item = $model->getItem();

        // A section of this page that begins or ends while a copy of the page stored now would still be served: the
        // response is not stored in Joomla's page cache, which serves a stored page to the next visitors as it was
        // drawn, so no visitor is shown a section after its end or misses one after its start.
        if (PageCache::wouldServeAt(moment: $this->item->pageSectionsChangeAt ?? null)) {
            PageCache::excludeResponse();
        }

        // A document request is a product view; the buy-form reload (tmpl=component)
        // re-renders the same page and must not count again.
        if (RequestScalar::cmd($input, 'tmpl', '') === '' && !empty($this->item->id)) {
            RecentlyViewed::record(itemId: (int) $this->item->id);
        }

        // THE PAGE'S LAYOUTS: every choice goes through one chain on already-loaded data (chosen()): the product's
        // own, its DEFAULT category's (never the category the visitor came through), then the page's options, where
        // Joomla has put the ACTIVE MENU ITEM's over the Options'. The menu level does depend on the way in: a
        // product's link goes through the category of the listing it was clicked in
        // (CategoryAncestry::linkCategory()), and its address takes the menu item Joomla finds for it, the product's
        // own menu item, else a list menu item of that category or one above it, else the shop's menu item the link
        // was drawn under, else the home page's. So one product opened from two list menu items set differently can
        // look different; one address always looks the same. An explicit menu/request layout always wins the main
        // slot.
        if ($this->getLayout() === 'default' && ($layout = $this->chosen(key: 'layout', param: 'item_layout', categoryKey: 'item')) !== '') {
            $this->setLayout($layout);
        }

        $this->imagesTpl = SlotResolver::resolve(
            value: $this->chosen(key: 'images', param: 'item_images_layout'),
            view: 'item',
            slot: 'images',
            layout: $this->getLayout(),
        );
        // The grid's columns, through the same chain; the grid draws them as a class, 2 to 4.
        $this->imagesGridColumns = min(4, max(2, (int) $this->chosen(key: 'images_grid_columns', param: 'item_images_grid_columns')));
        $this->manufacturersTpl = SlotResolver::resolve(
            value: $this->chosen(key: 'manufacturers', param: 'item_manufacturers_layout'),
            view: 'item',
            slot: 'manufacturers',
            layout: $this->getLayout(),
        );
        $this->categoriesTpl = SlotResolver::resolve(
            value: $this->chosen(key: 'categories', param: 'item_categories_layout'),
            view: 'item',
            slot: 'categories',
            layout: $this->getLayout(),
        );

        // THE RELATED PRODUCTS: the part, through the page's chain (the product, its default category, the menu item,
        // the Options), and every related product the listing shows the visitor. Not on the buy-form reload
        // (tmpl=component): the part sits after the product's container, which is all a variant change replaces.
        $this->relatedTpl = SlotResolver::resolve(
            value: $this->chosen(key: 'related', param: 'item_related_layout'),
            view: 'item',
            slot: 'related',
            layout: $this->getLayout(),
        );
        if (RequestScalar::cmd($input, 'tmpl', '') === '' && !empty($this->item->id)) {
            $this->relatedCards = $this->relatedCards(itemId: (int) $this->item->id);
        }

        // THE PAGE SECTIONS under the two columns: how they are drawn, one of three presentations of the same
        // collection, through the page's chain. Not on the buy-form reload: like the related products, they sit
        // after the product's container, which is all a variant change replaces.
        $sectionsMode = $this->chosen(key: 'sections', param: 'item_sections');

        if (RequestScalar::cmd($input, 'tmpl', '') !== '') {
            $this->sectionsMode = '';
        } elseif (\in_array($sectionsMode, ['stacked', 'tabs', 'accordion'], true)) {
            $this->sectionsMode = $sectionsMode;
        }

        // THE PAYMENT AND SHIPPING METHODS in the buy box: in their frame, or not at all, the menu item's choice (else
        // the Options'). The buy-form reload draws the buy box again, so the same choice holds there.
        $this->methodsShown = (string) $this->params->get('item_methods', 'frame') !== 'none';

        // Resolve price settings once for all items
        $this->priceSettings = PriceSettings::get();

        /*
         *  Setting up alfa-payments onProductView event call to be used on tmpl.
         */
        $onItemViewEventName = 'onItemView';

        // The product page is the one place where payment/shipment plugins may run
        // (their hooks can issue a redirect, so they stay in the view layer). What
        // they produce is aggregated into the SAME $item->surfaces container as the
        // item fields: one source-agnostic render model, insertion order preserved.
        // Collected here and handed to the item as a read-only map after each method,
        // as the model hands the fields' surfaces.
        $slots = (array) ($this->item->surfaces ?? []);

        // One row per method, in the order every method keeps: the part its plugin draws for the methods block when
        // it draws one, else core's drawing of the method (its image when the shop set one, its title, its
        // description: the layout methods.item). The images of the methods shown are read in one call per kind.
        $images = [
            'payment' => $this->methodImages(kind: 'payment', methods: (array) $this->item->payment_methods),
            'shipment' => $this->methodImages(kind: 'shipment', methods: (array) $this->item->shipment_methods),
        ];

        foreach ($this->item->payment_methods as &$payment_method) {
            if (!$payment_method->show_on_product) {
                unset($this->item->payment_methods[$payment_method->id]);
                continue;
            }

            $paymentEvent = new PaymentsItemViewEvent($onItemViewEventName, [
                'subject' => $this->item,
                'method' => $payment_method,
            ]);

            // A configured method whose plugin is unavailable, or that fails, must not fatal the whole product page.
            $this->askMethodPlugin(group: 'alfa-payments', type: (string) $payment_method->type, event: $paymentEvent);

            if ($paymentEvent->hasRedirect()) {
                $app->redirect(
                    $paymentEvent->getRedirectUrl(),
                    $paymentEvent->getRedirectCode() ?? 303,
                );

                return;
            }

            if (!isset($paymentEvent->getSurfaces()[ItemSurface::PaymentMethods->value])) {
                $slots[ItemSurface::PaymentMethods->value][] = $this->methodDescriptor(method: $payment_method, image: $images['payment'][(int) $payment_method->id] ?? null);
            }

            $this->appendMethodSurfaces(slots: $slots, event: $paymentEvent, group: 'alfa-payments', type: (string) $payment_method->type);
            $this->item->surfaces = new SurfaceMap($slots);
        }

        foreach ($this->item->shipment_methods as &$shipment_method) {
            if (!$shipment_method->show_on_product) {
                unset($this->item->shipment_methods[$shipment_method->id]);
                continue;
            }

            $shipment_event = new ShipmentsItemViewEvent($onItemViewEventName, [
                'subject' => $this->item,
                'method' => $shipment_method,
            ]);

            $this->askMethodPlugin(group: 'alfa-shipments', type: (string) $shipment_method->type, event: $shipment_event);

            if ($shipment_event->hasRedirect()) {
                $app->redirect(
                    $shipment_event->getRedirectUrl(),
                    $shipment_event->getRedirectCode() ?? 303,
                );

                return;
            }

            if (!isset($shipment_event->getSurfaces()[ItemSurface::ShipmentMethods->value])) {
                $slots[ItemSurface::ShipmentMethods->value][] = $this->methodDescriptor(method: $shipment_method, image: $images['shipment'][(int) $shipment_method->id] ?? null);
            }

            $this->appendMethodSurfaces(slots: $slots, event: $shipment_event, group: 'alfa-shipments', type: (string) $shipment_method->type);
            $this->item->surfaces = new SurfaceMap($slots);
        }

        // ITEM FIELDS selectors + cart slot are harvested by the model
        // (ItemModel::dispatchFieldSurfaces, gated by the 'plugin.layouts' state),
        // so $this->item->fields[*]->view + ->cart / ->cartChildren are ready.

        // The product of the page's texts: the variables of its descriptions and its sections name it when they name
        // no other product ({afield 3}, {apayment}), now that its fields and its methods' parts are complete.
        PageProduct::set($this->item);

        // THE SECTIONS PLACED ELSEWHERE than under the product, each a small block at its place, once the slots are
        // complete: a section of {apayment} or {ashipping} draws the methods' block, collected just above.
        PageSections::contribute($this->item);

        $this->declareGalleryAssets();

        $this->_prepareDocument();

        // The short description under the title runs the site's content plugins, as an article's intro text does;
        // the page's meta description was taken from the text as written, above.
        $this->item->short_desc = ContentPrepare::text((string) ($this->item->short_desc ?? ''));

        parent::display($tpl);
    }

    /**
     * One choice of the page's Layouts through its chain, the first level that sets it: the product's own (its
     * Layouts tab), its default category's (the category's Layouts tab), then the page's options, where Joomla has
     * already put the menu item's over the Options' (an empty "Use Global" there passes to the Options). An empty
     * value at a level inherits; 0 is a value. The category level is the default category, never the category the
     * visitor came through; the menu level is the active menu item, which follows the address the page was opened at
     * (see display()).
     *
     * @param string $key The key in the product's and the category's Layouts.
     * @param string $param The page option that holds the menu item's and the Options' choice; where neither sets it,
     *                      the Options form's default.
     * @param string $categoryKey The key in the category's Layouts, where it differs from the product's.
     *
     * @since  2.3.0
     */
    private function chosen(string $key, string $param, string $categoryKey = ''): string
    {
        $category = (int) ($this->item->id_category_default ?? 0);

        foreach ([
            ((array) ($this->item->layouts ?? []))[$key] ?? null,
            ((array) ($this->item->categories[$category]['layouts'] ?? []))[$categoryKey ?: $key] ?? null,
            $this->params->get($param, ComponentOptions::defaults()[$param] ?? null),
        ] as $value) {
            if ($value !== null && $value !== '') {
                return (string) $value;
            }
        }

        return '';
    }

    /**
     * A product's related products as the listing's cards: every one the listing shows the visitor
     * ({@see RelatedProducts::visible()}), drawn by the listing's own view
     * ({@see \Alfa\Component\Alfa\Site\View\Items\HtmlView::cardsFor()}).
     *
     * @param int $itemId The product.
     *
     * @return array<int, string> The cards by product id, in their order.
     *
     * @since  2.3.0
     */
    private function relatedCards(int $itemId): array
    {
        $shown = RelatedProducts::visible(itemId: $itemId);

        if ($shown === []) {
            return [];
        }

        $listing = Views::create(ItemsView::class, ['base_path' => JPATH_SITE . '/components/com_alfa']);
        $listing->setDocument($this->getDocument());

        return $listing->cardsFor(items: $shown);
    }

    /**
     * The images of the methods shown on the product page, by method id: the first media row of each, read in one call.
     *
     * @param string $kind 'payment' or 'shipment'.
     * @param array<object> $methods The methods of that kind.
     *
     * @return array<int, object>
     *
     * @since  2.3.0
     */
    private function methodImages(string $kind, array $methods): array
    {
        $ids = [];

        foreach ($methods as $method) {
            if (!empty($method->show_on_product)) {
                $ids[] = (int) $method->id;
            }
        }

        $images = [];

        foreach ($ids === [] ? [] : (array) MediaHelper::getMediaData(origin: $kind, itemIDs: $ids) as $id => $rows) {
            if (\is_array($rows) && isset($rows[0]) && \is_object($rows[0])) {
                $images[(int) $id] = $rows[0];
            }
        }

        return $images;
    }

    /**
     * A method plugin's parts for the product page, added to the page's slots: each part in the place the plugin
     * asked its event for. When the shop sells nothing online (catalogue-only mode) none of them lands in the buy
     * area: there is no add to cart for them to stand beside, and the model has left that area to plain read-only
     * lists of the product's fields.
     *
     * @param array $slots The page's slots, added to.
     * @param object $event The method's onItemView event, asked.
     * @param string $group The plugin's group.
     * @param string $type The method's plugin.
     *
     * @since  2.3.0
     */
    private function appendMethodSurfaces(array &$slots, object $event, string $group, string $type): void
    {
        $own = [];
        Surfaces::appendTo(target: $own, event: $event, ownerGroup: $group, ownerName: $type);
        $buyArea = [ItemSurface::BuyForm->value, ItemSurface::NearAddToCart->value];

        foreach ($own as $slot => $descriptors) {
            if (!($this->item->sellsOnline ?? true) && \in_array($slot, $buyArea, true)) {
                continue;
            }

            foreach ($descriptors as $descriptor) {
                $slots[$slot][] = $descriptor;
            }
        }
    }

    /**
     * Core's own row for one method in the methods block of the product page: the layout methods.item (its image,
     * its name, the description the shop wrote), drawn when the method's plugin draws no part of its own there.
     *
     * @param object $method The method.
     * @param object|null $image Its image, or null.
     *
     * @return array The surface descriptor.
     *
     * @since  2.3.0
     */
    private function methodDescriptor(object $method, ?object $image): array
    {
        return [
            'layout' => 'methods.item',
            'layoutData' => ['method' => $method, 'image' => $image],
            'layoutPluginType' => '',
            'layoutPluginName' => '',
            'showon' => '',
            'fieldId' => null,
            'fieldType' => null,
        ];
    }

    /**
     * Ask one method's plugin for its product page surface (targeted): booted through the plugin helper, its
     * ambient subscriptions engaged through Joomla's own import, the event delivered to its declared handler. A plugin
     * unavailable, without the handler or failing contributes nothing (logged) and the page renders.
     *
     * @param string $group The plugin group.
     * @param string $type The method's plugin element.
     * @param PaymentsItemViewEvent|ShipmentsItemViewEvent $event The event.
     *
     * @since  2.2.0
     */
    private function askMethodPlugin(string $group, string $type, PaymentsItemViewEvent|ShipmentsItemViewEvent $event): void
    {
        $plugins = AlfaPluginHelper::get();

        try {
            $id = PluginId::from($group, $type);
            $plugin = $plugins->bootSingle($id);
        } catch (PluginUnavailable|InvalidArgumentException) {
            return;
        }

        $plugins->importSingle($id);

        if (!$plugins->declares($plugin, $event->getName())) {
            return;
        }

        try {
            $plugins->dispatchTo($plugin, $event);
        } catch (Throwable $e) {
            Log::add('Product page: ' . $id . ' failed in onItemView (' . $e::class . ': ' . ErrorText::of($e) . '); the page renders without it.', Log::ERROR, 'com_alfa');
        }
    }

    /**
     * THE GALLERIES THE PAGE CAN SHOW. A variant can swap its own gallery in
     * (VariantHelper::overlay()), and variant.js re-initialises the swapped
     * container without loading any asset, so the gallery assets are decided
     * once for every gallery the page can show: the item's own and each
     * published combination's own, the combinations' counted in one grouped
     * read. Keen Slider when one of them has two or more images (a thumbnail
     * strip), GLightbox when one has at least one; a page whose galleries all
     * hold one image loads no slider, and a page with no image none of them.
     * Declared here, not in a layout, so every item layout and its overrides
     * get them.
     *
     * @since  2.2.0
     */
    private function declareGalleryAssets(): void
    {
        $counts = [\count(MediaHelper::getMediaData(origin: 'item', itemIDs: (int) $this->item->id))];
        $combinationIds = array_map('intval', array_keys((array) ($this->item->combinations ?? [])));

        if ($combinationIds !== []) {
            foreach (MediaHelper::getMediaData(origin: 'combination', itemIDs: $combinationIds) as $media) {
                $counts[] = \count((array) $media);
            }
        }

        $wa = $this->getDocument()->getWebAssetManager();

        if (max($counts) >= 1) {
            $wa->useStyle('com_alfa.glightbox')->useScript('com_alfa.glightbox');
        }

        if (max($counts) >= 2) {
            $wa->useStyle('com_alfa.keen-slider')->useScript('com_alfa.keen-slider');
        }
    }

    /**
     * The categories the product page's breadcrumb shows before the product's name: from the top down to the category
     * its link goes through ({@see CategoryAncestry::linkCategory()}), the category of the address it was opened at
     * when that one's page opens, else its main category when that one's page opens, else the first of its categories
     * whose page opens; none when no category of it opens. So no part of the breadcrumb is an unpublished category, or
     * one under an unpublished category. A mug in Christmas 2025 (unpublished, its main category) and in Mugs: Mugs.
     *
     * @param object $item The product, as the product's model reads it (its main category, its categories by id).
     * @param int $asked The category of the address the page was opened at, 0 for none.
     *
     * @return array<int, array<string, mixed>> Each as {@see CategoryHelper::getCategoryPath()} gives it, from the top.
     *
     * @since  2.3.0
     */
    public static function breadcrumbCategories(object $item, int $asked): array
    {
        return CategoryHelper::getCategoryPath(CategoryAncestry::linkCategory(
            default:     (int) ($item->id_category_default ?? 0),
            categoryIds: array_map('intval', array_keys((array) ($item->categories ?? []))),
            asked:       $asked,
        ));
    }

    /**
     * Prepares the document
     *
     * @return void
     *
     * @throws Exception
     * @since  1.0.0
     */
    protected function _prepareDocument()
    {
        $app = WebApp::of(Factory::getApplication());

        // Add Breadcrumbs
        $pathway = $app->getPathway();

        // The categories down to the one the product's link goes through: never one whose page the visitor is refused.
        foreach (self::breadcrumbCategories(item: $this->item, asked: (int) $this->category_id) as $category) {
            $link = Route::_('index.php?option=com_alfa&view=items&category_id=' . $category['id']);
            if (!in_array($category['name'], $pathway->getPathwayNames())) {
                $pathway->addItem($category['name'], $link);
            }
        }

        $breadcrumbTitle = $this->item->name;

        if (!in_array($breadcrumbTitle, $pathway->getPathwayNames())) {
            $pathway->addItem($breadcrumbTitle);
        }

        // META TAGS
        // Meta Title
        $metaTitle = $this->params->get('page_title', '');

        if (!empty($this->item->meta_title)) {
            $metaTitle = $this->item->meta_title;
        } elseif (!empty($this->item->name)) {
            $metaTitle = $this->item->name;
        }

        $siteNameOnpageTitle = $app->get('sitename_pagetitles', 0);
        $siteName = $app->get('sitename');
        if (!empty($siteNameOnpageTitle)) {
            if ($siteNameOnpageTitle == 1) { // Before
                $metaTitle = $siteName . ' - ' . $metaTitle;
            } else { // After
                $metaTitle = $metaTitle . ' - ' . $siteName;
            }
        }

        // Meta Description: the product's own, else made from its short description as written, before the content
        // plugins run on it (display() prepares it after this), with the plugins' tokens taken out, so neither a token
        // nor a plugin's output reaches it; else the menu item's.
        $metaDescription = $this->params->get('menu-meta_description', '');
        $fromText = AlfaHelper::metaDescription(text: (string) ($this->item->short_desc ?? ''));

        if (!empty($this->item->meta_desc)) {
            $metaDescription = $this->item->meta_desc;
        } elseif ($fromText !== '') {
            $metaDescription = $fromText;
        }

        $otherMetaData = [];

        if (!empty($this->item->meta_data)) {
            $otherMetaData = json_decode($this->item->meta_data, true) ?: [];
        }

        if ($this->params->get('robots')) {
            $metaRobots = $this->params->get('robots');
        }

        if (!empty($otherMetaData['robots'])) {
            $metaRobots = $otherMetaData['robots'];
        }

        // Set all tags
        $this->getDocument()->setTitle($metaTitle);
        $this->getDocument()->setDescription($metaDescription);

        if (!empty($metaRobots)) {
            $this->getDocument()->setMetadata('robots', $metaRobots);
        }

        // Canonical: the router resolves this product under ANY category path, so
        // every path variant points at the single URL built from its default
        // category, preventing duplicate-content across those variants; from the
        // first of its categories whose page opens when its default one does not
        // (CategoryAncestry::linkCategory()), as its links in the listings are.
        $canonicalRoute = Route::_(
            'index.php?option=com_alfa&view=item&id=' . (int) $this->item->id
                . '&category_id=' . CategoryAncestry::linkCategory(
                    default:     (int) ($this->item->id_category_default ?? 0),
                    categoryIds: array_map('intval', array_keys((array) ($this->item->categories ?? []))),
                ),
            false,
        );

        // NOT addHeadLink(): head links are keyed by HREF and the languagefilter's
        // SELF hreflang alternate carries the identical href; last write wins and
        // the canonical vanishes. A custom tag coexists with the alternate.
        $this->htmlDocument()->addCustomTag(
            '<link href="' . htmlspecialchars(Uri::getInstance()->toString(['scheme', 'host', 'port']) . $canonicalRoute) . '" rel="canonical">',
        );
    }
}
