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

use Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceMap;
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
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Helper\ContentPrepare;
use Alfa\Component\Alfa\Site\Helper\Layout;
use Alfa\Component\Alfa\Site\Helper\PageCache;
use Alfa\Component\Alfa\Site\Helper\PageParams;
use Alfa\Component\Alfa\Site\Helper\PageProduct;
use Alfa\Component\Alfa\Site\Helper\PageSections;
use Alfa\Component\Alfa\Site\Helper\PriceSettings;
use Alfa\Component\Alfa\Site\Helper\RecentlyViewed;
use Alfa\Component\Alfa\Site\Helper\SlotResolver;
use Alfa\Component\Alfa\Site\Model\ItemModel;
use Alfa\Component\Alfa\Site\Service\Catalog\MethodSurfaces;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductMethods;
use Alfa\Component\Alfa\Site\Service\Catalog\RelatedProducts;
use Alfa\Component\Alfa\Site\Service\Head\PageHead;
use Alfa\Component\Alfa\Site\View\HtmlView as BaseHtmlView;
use Alfa\Component\Alfa\Site\View\Items\HtmlView as ItemsView;
use Exception;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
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
     * The shop's price display settings, resolved once for every price the page draws (PriceSettings::get()).
     *
     * @var array<string, mixed>
     *
     * @since  3.0.0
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
        // collection, through the page's chain. On the buy-form reload they sit after the product's container, which is
        // all a variant change replaces, so they are drawn only when a text of theirs may hold a methods block: the
        // reload then prints what the page printed, and places the buy box's blocks as the page did
        // (PageSections::settle()).
        $sectionsMode = $this->chosen(key: 'sections', param: 'item_sections');

        if (RequestScalar::cmd($input, 'tmpl', '') !== ''
            && !PageSections::holds($this->item, TextTokens::PAYMENT) && !PageSections::holds($this->item, TextTokens::SHIPPING)) {
            $this->sectionsMode = '';
        } elseif (\in_array($sectionsMode, ['stacked', 'tabs', 'accordion'], true)) {
            $this->sectionsMode = $sectionsMode;
        }

        // Resolve price settings once for all items
        $this->priceSettings = PriceSettings::get();

        // THE PAYMENT AND SHIPPING METHODS of the page (MethodSurfaces): each block's rows, core's drawing of each
        // method (its image, its title, its description: the layout methods.item) then what its plugin adds below it,
        // and the other places a method's plugin asks for. The product page is where payment and shipping plugins draw
        // (their hooks can issue a redirect, so they are asked from the view layer); what they draw joins the SAME
        // $item->surfaces container as the item fields: one source-agnostic render model, insertion order preserved,
        // handed to the item as a read-only map after each method. The images of a block's methods are read in one call
        // per kind.
        //
        // The item's lists of methods hold the block's, as they did before 3.0.0: those the shop set to show on the
        // product page by their own switch, keyed by number, for a template that lists them itself. The model read
        // every method that applies (ProductMethods::judge()); a code of the page's texts chooses among those
        // (ProductMethods::of()), never from these lists.
        $images = [];

        foreach (['payment', 'shipment'] as $kind) {
            $this->item->{$kind . '_methods'} = ProductMethods::inBlock((array) ($this->item->{$kind . '_methods'} ?? []));
            $images[$kind] = $this->methodImages(kind: $kind, methods: $this->item->{$kind . '_methods'});
        }

        $methods = MethodSurfaces::collect(
            item:        $this->item,
            slots:       (array) ($this->item->surfaces ?? []),
            images:      $images,
            ask:         fn (string $group, string $type, PaymentsItemViewEvent|ShipmentsItemViewEvent $event) => $this->askMethodPlugin(group: $group, type: $type, event: $event),
            sellsOnline: (bool) ($this->item->sellsOnline ?? true),
        );

        if ($methods['redirect'] !== null) {
            $app->redirect($methods['redirect']->getRedirectUrl(), $methods['redirect']->getRedirectCode() ?? 303);

            return;
        }

        $this->item->surfaces = new SurfaceMap($methods['slots']);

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

        // THE BUY BOX'S METHODS BLOCKS are placed once the page is drawn: each where the buy box marks its place,
        // unless a text the page printed drew it (PageSections::settle()). So a block is drawn exactly once on a page,
        // whatever an override prints of the texts and whichever plugins draw their codes.
        ob_start();

        try {
            parent::display($tpl);
        } finally {
            $output = (string) ob_get_clean();
        }

        $item = $this->item;
        echo PageSections::settle(
            output: $output,
            item:   $item,
            block:  static fn (string $variable): string => Layout::render('item.methods', [
                'item' => $item,
                'kind' => $variable === TextTokens::SHIPPING ? 'shipment' : 'payment',
                'heading' => true,
            ]),
        );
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
     * @since  3.0.0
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
     * @since  3.0.0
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
     * The images of a block's methods, by method id: the first media row of each, read in one call.
     *
     * @param string $kind 'payment' or 'shipment'.
     * @param array<object> $methods The methods of the block ({@see ProductMethods::inBlock()}).
     *
     * @return array<int, object>
     *
     * @since  3.0.0
     */
    private function methodImages(string $kind, array $methods): array
    {
        $ids = array_map(static fn (object $method): int => (int) $method->id, $methods);

        $images = [];

        foreach ($ids === [] ? [] : (array) MediaHelper::getMediaData(origin: $kind, itemIDs: $ids) as $id => $rows) {
            if (\is_array($rows) && isset($rows[0]) && \is_object($rows[0])) {
                $images[(int) $id] = $rows[0];
            }
        }

        return $images;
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

        // Asked only of a plugin whose own class implements the event: the places it draws in are the ones it names.
        if (!$plugins->draws($plugin, $event->getName())) {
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
     * get them. The player of a link to a video is named, not loaded: the
     * lightbox loads it for such a link (item.js).
     *
     * @since  2.2.0
     */
    private function declareGalleryAssets(): void
    {
        $counts = [\count(MediaHelper::getMediaData(origin: 'item', itemIDs: (int) $this->item->id))];
        $combinationIds = array_values(array_map(static fn (object $combination): int => (int) $combination->id, (array) ($this->item->combinations ?? [])));

        if ($combinationIds !== []) {
            foreach (MediaHelper::getMediaData(origin: 'combination', itemIDs: $combinationIds) as $media) {
                $counts[] = \count((array) $media);
            }
        }

        $wa = $this->getDocument()->getWebAssetManager();

        if (max($counts) >= 1) {
            $wa->useStyle('com_alfa.glightbox')->useScript('com_alfa.glightbox');
            $this->getDocument()->addScriptOptions('com_alfa.player', $this->playerFiles());
        }

        if (max($counts) >= 2) {
            $wa->useStyle('com_alfa.keen-slider')->useScript('com_alfa.keen-slider');
        }
    }

    /**
     * The addresses of the player's files on this site (Plyr: its script, its
     * style, the icons of its buttons and the empty film it ends a video's
     * download with), each with the version Joomla gives a page's scripts and
     * styles. The template's own copies win, as for any asset.
     *
     * @return array{js: string, css: string, icons: string, blank: string}
     *
     * @since  3.0.0
     */
    private function playerFiles(): array
    {
        $document = $this->getDocument();
        $assets = $document->getWebAssetManager()->getRegistry();

        return array_map(static fn (string $file): string => $file . '?' . $document->getMediaVersion(), [
            'js' => $assets->get('script', 'com_alfa.plyr')->getUri(),
            'css' => $assets->get('style', 'com_alfa.plyr')->getUri(),
            'icons' => (string) HTMLHelper::_('image', 'com_alfa/libraries/plyr.svg', '', null, true, 1),
            'blank' => (string) HTMLHelper::_('image', 'com_alfa/libraries/plyr-blank.mp4', '', null, true, 1),
        ]);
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
     * @since  3.0.0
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

        // The breadcrumb trail. On the product's own menu item Joomla's trail ends with this page already. Anywhere
        // else: the categories below the menu item, down to the one the product's link goes through (never one whose
        // page the visitor is refused), then the product.
        $menu = $app->getMenu()->getActive();

        if (!self::menuShows(menu: $menu, view: 'item', id: (int) $this->item->id)) {
            $pathway = $app->getPathway();
            self::addToTrail(pathway: $pathway, categories: self::breadcrumbCategories(item: $this->item, asked: (int) $this->category_id), menu: $menu);
            $pathway->addItem((string) $this->item->name);
        }

        // META TAGS
        // Meta Title
        $metaTitle = $this->params->get('page_title', '');

        if (!empty($this->item->meta_title)) {
            $metaTitle = $this->item->meta_title;
        } elseif (!empty($this->item->name)) {
            $metaTitle = $this->item->name;
        }

        $ownTitle = (string) $metaTitle;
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
        $canonical = Uri::getInstance()->toString(['scheme', 'host', 'port']) . $canonicalRoute;
        $this->htmlDocument()->addCustomTag('<link href="' . htmlspecialchars($canonical) . '" rel="canonical">');

        // What the page says to search engines and to the services that show a shared link; not on the buy form's
        // reload, which has no head.
        if (RequestScalar::cmd($app->getInput(), 'tmpl', '') === '') {
            PageHead::ofProduct(
                app: $app,
                item: $this->item,
                settings: $this->priceSettings,
                title: $ownTitle,
                description: (string) $metaDescription,
                address: $canonical,
            );
        }
    }
}
