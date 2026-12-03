<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Input\Input;

/**
 * The window of the Alfa Commerce editor button ({@see EditorButtons}), the one place that knows its addresses. The
 * window has a tab per kind of thing a text can hold, each a screen of the component in tmpl=component with its own
 * search, filters and pages, kept apart from the full screen's (modal=1):
 *
 *   Products     the products and their variants: a link to a product, its card {aitem 12} or its parts
 *                (items, layout modal);
 *   Categories   the categories and All products: their cards {acategory 31,32}, subcategories, products, path,
 *                or a link to one, the products and the link filtered on a Filters page (categories, layout modal,
 *                filters=31 or filters=all);
 *   Manufacturers  the manufacturers: their cards {amanufacturer 3,5}, the products of one, filtered on a Filters
 *                page, or a link to one's page (manufacturers, layout modal, filters=3);
 *   Fields       the shop's fields {afield 3}, offered only where a field variable means something (FIELD_SCREENS):
 *                on a product's own texts that product's fields, in a page section the fields of each page's product
 *                or of one product chosen, elsewhere the products first, to choose whose fields (itemfields, layout
 *                modal, and items with fields=1 for the choice).
 *
 * Every address carries the editor, the screen the editor writes on (context) and, on a product's own screen, the
 * product being edited (item), so a search, a page of a list or another tab stays in the same window for the same
 * editor. Each address is relative (index.php?...), as Joomla's editor script and Route::_() take it.
 *
 * @since  2.3.0
 */
final class EditorWindow
{
    /**
     * The screen of a product's own texts (option.view): a field variable there names the page's product, with no item=.
     *
     * @since  2.3.0
     */
    public const PRODUCT_SCREEN = 'com_alfa.item';

    /**
     * The screen of a page section's body: a field variable there names the product of the page the section is drawn
     * on, unless it names one product with item=.
     *
     * @since  2.3.0
     */
    public const SECTION_SCREEN = 'com_alfa.pagesection';

    /**
     * The screens, as option.view, where the Fields tab is offered: the records of Alfa Commerce whose texts run the
     * content plugins (a product, a page section, a category, a manufacturer), and a Joomla article.
     *
     * @var list<string>
     *
     * @since  2.3.0
     */
    public const FIELD_SCREENS = [
        self::PRODUCT_SCREEN,
        self::SECTION_SCREEN,
        'com_alfa.category',
        'com_alfa.manufacturer',
        'com_content.article',
    ];

    /** The Products tab. */
    public const TAB_PRODUCTS = 'products';

    /** The Categories tab. */
    public const TAB_CATEGORIES = 'categories';

    /** The Fields tab. */
    public const TAB_FIELDS = 'fields';

    /** The Manufacturers tab. */
    public const TAB_MANUFACTURERS = 'manufacturers';

    /**
     * @param string $screen The screen the editor writes on, as option.view.
     * @param string $editor The editor's id.
     * @param int $ownItem On a product's own screen the product being edited (0 while it is new), elsewhere 0.
     *
     * @since  2.3.0
     */
    public function __construct(
        public readonly string $screen,
        public readonly string $editor,
        public readonly int $ownItem = 0,
    ) {
    }

    /**
     * The window a page of it was opened for, from the page's address: '' as the editor when it was not opened by the
     * editor button (the product field of a form opens the same products list).
     *
     * @param Input $input The request.
     *
     * @since  2.3.0
     */
    public static function fromRequest(Input $input): self
    {
        $screen = RequestScalar::cmd(input: $input, name: 'context');

        return new self(
            screen: $screen,
            editor: RequestScalar::cmd(input: $input, name: 'editor'),
            ownItem: $screen === self::PRODUCT_SCREEN ? max(0, RequestScalar::int(input: $input, name: 'item')) : 0,
        );
    }

    /**
     * Whether the screen's texts take a field variable, so the window has a Fields tab.
     *
     * @since  2.3.0
     */
    public function takesFields(): bool
    {
        return \in_array($this->screen, self::FIELD_SCREENS, true);
    }

    /**
     * The window's tabs a user may open, in their order, each with the address it opens: Products to a user who may
     * view the products, Categories to one who may view the categories, Manufacturers to one who may view the
     * manufacturers (the permission of the Manufacturers list), Fields on a screen that takes them to one who may view
     * the item fields (and the products too where a product has to be chosen first).
     *
     * @param User $user The user.
     *
     * @return array<string, string> The tab (TAB_) => its address.
     *
     * @since  2.3.0
     */
    public function tabs(User $user): array
    {
        $mayProducts = AlfaHelper::mayOpenScreen(view: 'items', layout: 'modal', user: $user);
        $tabs = [];

        if ($mayProducts) {
            $tabs[self::TAB_PRODUCTS] = $this->products();
        }

        if (AlfaHelper::mayOpenScreen(view: 'categories', layout: 'modal', user: $user)) {
            $tabs[self::TAB_CATEGORIES] = $this->categories();
        }

        if (AlfaHelper::mayOpenScreen(view: 'manufacturers', layout: 'modal', user: $user)) {
            $tabs[self::TAB_MANUFACTURERS] = $this->manufacturers();
        }

        $choosesFirst = !\in_array($this->screen, [self::PRODUCT_SCREEN, self::SECTION_SCREEN], true);

        if ($this->takesFields() && AlfaHelper::mayOpenScreen(view: 'itemfields', layout: 'modal', user: $user) && (!$choosesFirst || $mayProducts)) {
            $tabs[self::TAB_FIELDS] = $this->fieldsStart();
        }

        return $tabs;
    }

    /**
     * The Products tab: a product's Link, Card and Parts, and its variants' cards.
     *
     * @since  2.3.0
     */
    public function products(): string
    {
        return $this->address(view: 'items', query: []);
    }

    /**
     * The Categories tab.
     *
     * @since  2.3.0
     */
    public function categories(): string
    {
        return $this->address(view: 'categories', query: []);
    }

    /**
     * The Categories tab's Filters page: the choices a shopper has on a category's page, or on the page of all the
     * products, for a link to it or for its products in the text.
     *
     * @param int $categoryId The category, 0 for all the products.
     *
     * @since  2.3.0
     */
    public function categoryFilters(int $categoryId): string
    {
        return $this->address(view: 'categories', query: ['filters' => $categoryId > 0 ? (string) $categoryId : 'all']);
    }

    /**
     * The Manufacturers tab: their cards, one's products, a link to one's page.
     *
     * @since  2.3.0
     */
    public function manufacturers(): string
    {
        return $this->address(view: 'manufacturers', query: []);
    }

    /**
     * The Manufacturers tab's Filters page: the choices a shopper has on the list of a manufacturer's products, for its
     * products in the text.
     *
     * @param int $manufacturerId The manufacturer.
     *
     * @since  2.3.0
     */
    public function manufacturerFilters(int $manufacturerId): string
    {
        return $this->address(view: 'manufacturers', query: ['filters' => (string) max(0, $manufacturerId)]);
    }

    /**
     * The Fields tab's first page on this screen: a product's own fields on its screen, the fields of each page's
     * product in a page section, elsewhere the products to choose whose fields.
     *
     * @since  2.3.0
     */
    public function fieldsStart(): string
    {
        return match ($this->screen) {
            self::PRODUCT_SCREEN => $this->fields(itemId: $this->ownItem),
            self::SECTION_SCREEN => $this->fields(itemId: 0),
            default => $this->productsForFields(),
        };
    }

    /**
     * The fields of a product.
     *
     * @param int $itemId The product: on a product's screen the product being edited, elsewhere the product chosen for
     *                    item=, 0 for none.
     *
     * @since  2.3.0
     */
    public function fields(int $itemId): string
    {
        return $this->address(view: 'itemfields', query: ['item' => max(0, $itemId)]);
    }

    /**
     * The products of the Fields tab, to choose whose fields a text of no product shows (fields=1).
     *
     * @since  2.3.0
     */
    public function productsForFields(): string
    {
        return $this->address(view: 'items', query: ['fields' => 1]);
    }

    /**
     * A page's address: the view's modal layout in tmpl=component, kept apart from its screen (modal=1), with the
     * screen, the product being edited on its own screen, what the page carries, the editor and the form token.
     *
     * @param string $view The list view.
     * @param array<string, int|string> $query What the page carries.
     *
     * @since  2.3.0
     */
    private function address(string $view, array $query): string
    {
        $query = ['option' => 'com_alfa', 'view' => $view, 'layout' => 'modal', 'tmpl' => 'component', 'modal' => 1, 'context' => $this->screen]
            + $query
            + ($this->ownItem > 0 ? ['item' => $this->ownItem] : [])
            + ['editor' => $this->editor, Session::getFormToken() => 1];

        return 'index.php?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
