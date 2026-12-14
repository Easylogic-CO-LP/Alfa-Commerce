<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Helper;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceMap;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextToken;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Alfa\Component\Alfa\Site\Service\Catalog\FieldValues;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductMethods;
use Closure;
use Joomla\CMS\Language\Text;
use WeakMap;

defined('_JEXEC') or die;

/**
 * The sections of a product page, under the gallery and the buy box: one collection, built once per page and drawn
 * by layouts/common/sections.php in the presentation the menu item chose (stacked, tabs, accordion).
 *
 * In order: the description (the full description with the FullDescription surface), the specifications (the
 * SpecificationsSection surface as a label and value table), then the page sections placed with the sections under the
 * product that the visitor is shown on it now, in the order of the Page sections list (the item's pageSections,
 * PageSectionRecords::forItem(): the product's categories, the visitor's access levels, the sections' publishing
 * dates), then the product's own sections of their own placed there in the order of its Sections tab, then the sections plugins
 * contribute (the Sections surface) in contribution order. A product's section that replaces a page section stands in
 * its place; the row's switch alone hides the page section on the product's page.
 *
 * Which title and which body a page section shows, the product's or its own, in the page's language or in the shop's
 * default one, is weighed in this order: the product's in the page's language, the page section's in the page's
 * language, the product's in the default language, the page section's in the default language. A Greek title a
 * product writes for a section therefore never hides the English title of the page section on an English page. A body
 * in the default language stands only where the shop's Options show the default language for a missing translation.
 *
 * A page section's body is a text with variables ({afield 3}, {aproduct weight}, {ashipping}), drawn through Joomla's
 * content plugins as an article's text is ({@see ContentPrepare}), where Alfa Commerce fills each variable with the
 * product's own (TextVariables): a variable with nothing to show prints nothing, a line it leaves empty goes, and a
 * section whose body shows nothing then is not shown, its title included. A section without a title whose body is one
 * variable is titled with the variable's name, in the page's language: Shipping methods for {ashipping}, the field's
 * name for {afield 3}. A section whose text holds the whole block of payment or shipping methods ({apayment},
 * {ashipping}, without a method's number or show=) takes that block out of the buy form ({@see self::holds()}).
 *
 * A page section placed elsewhere on the page ({@see PageSectionPlacement}: under the title, the price or the short
 * description, in the description, beside add to cart, in the buy box) is not in the collection: it is a small block of
 * its title and its content (the layout item.section_block) contributed to the slot of its place
 * ({@see self::contribute()}), in the order of the list among the sections placed there, after what the fields and the
 * plugins contributed to it. A product's section that replaces it is drawn there in its stead, by the same rules; it is
 * shown while the section it replaces is, so outside that section's dates, or to a visitor its access level does not
 * admit, neither is. A product's section of its own placed elsewhere (its Place on the page) is drawn the same way at
 * its place, after the page sections placed there, in the order of the product's Sections tab: an own Gift wrapping
 * placed Under the price is a small block under the price. The presentations, tabs and accordion, are those of the
 * sections under the product only.
 *
 * A product's text prints any section where it writes its code, whatever the section's placement: {asection 164}, or
 * {asection delivery} by its key, or {asection own-5} for the product's own section 5 ({@see self::forCode()}), and a
 * template override prints any section where it wants ({@see self::one()}). A section placed Not shown automatically
 * (manual) is drawn nowhere by itself, neither under the product nor at a place: only where its code or an override
 * prints it. A section placed elsewhere is drawn at its place and also where a text writes its code, the shop's
 * choice. A section printed by its code prints no other section's code: those codes are taken out of its text before
 * it is drawn, so a code never leads back to itself.
 *
 * The texts the shop writes, the description and the bodies of the sections, run Joomla's content plugins once per text
 * in a request. What a field or a plugin draws in a section is markup already and is left as it is.
 *
 * Every section has a stable key, from which the page derives its element ids (section-<key>): the page section's
 * number (section-12), description, specifications, own-<id> for a product's section of its own, field-<id> for a
 * field's section, the plugin's key or name for a plugin's. Never a key the shop may change, never the translated title.
 *
 * @since  3.0.0
 */
final class PageSections
{
    /**
     * A mark of the methods blocks in the component's output, an empty hidden element: harmless where it would stay
     * ({@see self::settle()}).
     *
     * @since  3.0.0
     */
    private const BLOCK_MARK = '<span hidden data-alfa-methods="%s"></span>';

    /**
     * The description section's key.
     *
     * @since  3.0.0
     */
    public const DESCRIPTION = 'description';

    /**
     * The specifications section's key.
     *
     * @since  3.0.0
     */
    public const SPECIFICATIONS = 'specifications';

    /**
     * The product page's sections, in display order.
     *
     * @param object $item The product (full_desc, pageSections, sections, fields, surfaces).
     *
     * @return list<array{key: string, title: string, body: string, source: string}>
     *
     * @since  3.0.0
     */
    public static function collect(object $item): array
    {
        $sections = [];

        // The description: the product's text, through the content plugins, and whatever a plugin adds under it. Its line
        // breaks are the product's own, so they are drawn before a content plugin puts its markup in.
        $text = trim((string) ($item->full_desc ?? ''));
        $body = ($text !== '' ? ContentPrepare::text(nl2br($text)) : '') . Surface::render($item, ItemSurface::FullDescription);
        self::put($sections, self::DESCRIPTION, Text::_('COM_ALFA_ITEM_DESCRIPTION'), $body, 'core');

        // The specifications: the fields placed there, one table row each.
        if (Surface::has($item, ItemSurface::SpecificationsSection)) {
            $body = '<table class="spec-table"><tbody>'
                . Surface::render($item, ItemSurface::SpecificationsSection, tag: 'tr')
                . '</tbody></table>';
            self::put($sections, self::SPECIFICATIONS, Text::_('COM_ALFA_ITEM_SPECIFICATIONS'), $body, 'core');
        }

        [$replacing, $own] = self::productRows($item);

        // The page sections placed here, in the list's order; a product's section takes the place of the one it
        // replaces. One placed elsewhere is drawn at its place (contribute()), one placed nowhere by itself where its
        // code or an override prints it.
        foreach ((array) ($item->pageSections ?? []) as $general) {
            $general = (array) $general;

            if (!self::underProduct(placement: (string) ($general['placement'] ?? ''))) {
                continue;
            }

            $section = self::shown($item, $general, $replacing);

            if ($section !== null) {
                $sections[$section['key']] = $section;
            }
        }

        // The product's sections of their own placed here, in the order of its tab; one placed elsewhere is drawn at its
        // place (contribute()), one placed nowhere by itself where its code or an override prints it.
        foreach ($own as $row) {
            if (self::underProduct(placement: (string) ($row->{ItemSections::PLACEMENT} ?? ''))) {
                $section = self::ownSection(row: $row);
                $sections[$section['key']] = $section;
            }
        }

        // The Sections surface: what plugins contribute, in contribution order.
        $count = 0;

        foreach ($item->surfaces[ItemSurface::Sections->value] ?? [] as $descriptor) {
            $data = (array) ($descriptor['layoutData'] ?? []);
            $isField = ($descriptor['fieldId'] ?? null) !== null;
            $field = $isField ? ItemFieldsHelper::find($item, (int) $descriptor['fieldId']) : null;
            $key = $isField
                ? 'field-' . (int) $descriptor['fieldId']
                : (PageSectionRecords::key((string) ($data['key'] ?? '')) ?: PageSectionRecords::key((string) ($descriptor['layoutPluginName'] ?? 'plugin') . '-' . ++$count));
            $title = (string) ($data['title'] ?? ($field->display_name ?? ''));
            $body = Layout::render('item.surfaces', ['surfaces' => [$descriptor], 'slot' => ItemSurface::Sections->value, 'item' => $item]);
            self::put($sections, $key, $title, $body, $isField ? 'field' : 'plugin');
        }

        return array_values(array_filter($sections, static fn (array $section): bool => self::shows($section['title'], $section['body'])));
    }

    /**
     * The kinds of methods whose whole block the page drew, by product ({@see self::drawsBlock()}).
     *
     * @var WeakMap<object, array<string, true>>|null
     *
     * @since  3.0.0
     */
    private static ?WeakMap $drawnBlocks = null;

    /**
     * The products whose page's buy box blocks are settled ({@see self::settle()}).
     *
     * @var WeakMap<object, true>|null
     *
     * @since  3.0.0
     */
    private static ?WeakMap $settled = null;

    /**
     * The random word of this request in the marks of the methods blocks ({@see self::blockMark()}).
     *
     * @since  3.0.0
     */
    private static ?string $blockWord = null;

    /**
     * Whether a text the product's page draws by itself may hold the whole block of one kind of methods, read from the
     * texts as the shop wrote them. A text holds the block when it holds {apayment} or {ashipping} without a method's
     * number or show= outside an HTML comment ({@see TextTokens::holdsBlock()}):
     * - a page section the visitor is shown on it (the item's pageSections) that the product does not hide, whose text
     *   standing on the page, the page section's or the product's own in its place, holds it;
     * - a section of the product's own the page draws by itself whose text holds it;
     * - the product's description, as the shop wrote it;
     * - or a text the page drew already drew it ({@see self::drawsBlock()}).
     * A text that names only the methods' names, {ashipping show=label}, or one method, {ashipping 2}, holds no block;
     * nor does a section placed Not shown automatically, which the page shows only where a text or an override prints
     * it. The buy box's block is not placed by this answer but by what the page printed ({@see self::settle()}); the
     * buy form's reload asks it, to draw the sections under the product too when one of them may hold a block, so the
     * reload settles its buy box as the page did.
     *
     * @param object $item The product (pageSections, sections, full_desc).
     * @param string $variable {@see TextTokens::PAYMENT} or {@see TextTokens::SHIPPING}.
     *
     * @since  3.0.0
     */
    public static function holds(object $item, string $variable): bool
    {
        $drawn = self::$drawnBlocks !== null ? (self::$drawnBlocks[$item] ?? []) : [];

        if (isset($drawn[$variable]) || TextTokens::holdsBlock(text: (string) ($item->full_desc ?? ''), name: $variable)) {
            return true;
        }

        [$replacing, $own] = self::productRows($item);

        foreach ($own as $row) {
            if (!PageSectionPlacement::of((string) ($row->{ItemSections::PLACEMENT} ?? ''))->drawnByItself()) {
                continue;
            }

            $body = self::firstBody(MultilingualHelper::contentTextFallsBack()
                ? [(string) ($row->body ?? ''), (string) ($row->default_body ?? '')]
                : [(string) ($row->body ?? '')]);

            // Shown as the page shows a section of the product's own: with its title (ownSection(), shows()).
            if ($body !== null && TextTokens::holdsBlock(text: $body, name: $variable) && self::firstText([(string) ($row->title ?? ''), (string) ($row->default_title ?? '')]) !== '') {
                return true;
            }
        }

        foreach ((array) ($item->pageSections ?? []) as $general) {
            if (!PageSectionPlacement::of((string) (((array) $general)['placement'] ?? ''))->drawnByItself()) {
                continue;
            }

            $chosen = self::chosen(general: (array) $general, replacing: $replacing);

            if ($chosen !== null && TextTokens::holdsBlock(text: $chosen['raw'], name: $variable) && self::titleOf(item: $item, chosen: $chosen) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the page draws the whole block of one kind of methods now, for this product: yes the first time, and the
     * block is then the page's; no after. The layout item.methods asks it before it draws, so a text draws the block
     * once on a page, the first that prints it; the buy box's block is placed after, by what the page printed
     * ({@see self::settle()}). A block with no method to show asks nothing: the layout draws nothing for it before it
     * asks.
     *
     * @param object $item The page's product.
     * @param string $variable {@see TextTokens::PAYMENT} or {@see TextTokens::SHIPPING}.
     *
     * @since  3.0.0
     */
    public static function drawsBlock(object $item, string $variable): bool
    {
        self::$drawnBlocks ??= new WeakMap();
        $drawn = self::$drawnBlocks[$item] ?? [];

        if (isset($drawn[$variable])) {
            return false;
        }

        $drawn[$variable] = true;
        self::$drawnBlocks[$item] = $drawn;

        return true;
    }

    /**
     * The buy box's place of the whole block of one kind of methods: a mark the product view replaces once the page is
     * drawn ({@see self::settle()}), with the block, or with nothing when a text the page printed drew it.
     *
     * @param string $variable {@see TextTokens::PAYMENT} or {@see TextTokens::SHIPPING}.
     *
     * @since  3.0.0
     */
    public static function boxPlace(string $variable): string
    {
        return self::blockMark(where: 'box', variable: $variable);
    }

    /**
     * A text's print of the whole block of one kind of methods, signed, so the page knows that a text it printed drew
     * it ({@see self::settle()}); as it is once the page is settled, and nothing for nothing.
     *
     * @param object $item The page's product.
     * @param string $variable {@see TextTokens::PAYMENT} or {@see TextTokens::SHIPPING}.
     * @param string $block The block, HTML.
     *
     * @since  3.0.0
     */
    public static function signed(object $item, string $variable, string $block): string
    {
        if ($block === '' || (self::$settled !== null && isset(self::$settled[$item]))) {
            return $block;
        }

        return self::blockMark(where: 'text', variable: $variable) . $block;
    }

    /**
     * The component's output with the buy box's blocks placed: the block is drawn exactly once on a page (the owner's
     * decision 1, the ruling Never twice), whatever an override prints of the texts and whichever plugins draw their
     * codes. For each kind, when a text the output holds drew the block (its sign stands outside an HTML comment),
     * every place of the buy box takes nothing; when none did, the first place outside a comment takes the block,
     * drawn now, and the others nothing: a text that drew it and was not printed (an override that prints the
     * description as written, a section left without a title) gives it back. The signs go. Once settled, a text drawn
     * after (a module) prints the block only when the page has none.
     *
     *   description printed with {apayment} drawn: its block stays, the buy box's place empty
     *   description printed as written, the code as typed: the buy box's place takes the block
     *
     * @param string $output The component's output.
     * @param object $item The page's product.
     * @param Closure(string): string $block Draws the buy box's block of a kind, by its variable.
     *
     * @since  3.0.0
     */
    public static function settle(string $output, object $item, Closure $block): string
    {
        // Every mark of this request: where it stands and its kind.
        $pattern = '/' . str_replace('%s', self::blockWord() . ' (box|text) (' . TextTokens::PAYMENT . '|' . TextTokens::SHIPPING . ')', preg_quote(self::BLOCK_MARK, '/')) . '/';
        // The output's HTML comments, each from its start to its end (one left open runs to the end).
        $comments = [];
        $from = 0;

        while (($at = strpos($output, '<!--', $from)) !== false) {
            $close = strpos($output, '-->', $at + 4);
            $from = $close === false ? \strlen($output) : $close + 3;
            $comments[] = [$at, $from];
        }

        $commented = static function (int $at) use ($comments): bool {
            foreach ($comments as [$start, $end]) {
                if ($at >= $start && $at < $end) {
                    return true;
                }
            }

            return false;
        };

        preg_match_all($pattern, $output, $marks, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $printed = [];
        $place = [];

        foreach ($marks as $mark) {
            [$where, $variable, $at] = [$mark[1][0], $mark[2][0], (int) $mark[0][1]];

            if ($commented($at)) {
                continue;
            }

            if ($where === 'text') {
                $printed[$variable] = true;
            } else {
                $place[$variable] ??= $at;
            }
        }

        $blocks = [];

        foreach ($place as $variable => $at) {
            if (!isset($printed[$variable])) {
                self::forgetDrawn(item: $item, variable: $variable);
                $blocks[$variable] = $block($variable);
            }
        }

        self::$settled ??= new WeakMap();
        self::$settled[$item] = true;

        return (string) preg_replace_callback(
            $pattern,
            static fn (array $mark): string => $mark[1][0] === 'box' && ($place[$mark[2][0]] ?? null) === (int) $mark[0][1]
                ? ($blocks[$mark[2][0]] ?? '')
                : '',
            $output,
            -1,
            $count,
            PREG_OFFSET_CAPTURE,
        );
    }

    /**
     * A mark of the methods blocks in the component's output ({@see self::BLOCK_MARK}): the request's random word,
     * where it stands (the buy box's place, box, or a text's print, text) and the kind.
     *
     * @param string $where box or text.
     * @param string $variable {@see TextTokens::PAYMENT} or {@see TextTokens::SHIPPING}.
     *
     * @since  3.0.0
     */
    private static function blockMark(string $where, string $variable): string
    {
        return sprintf(self::BLOCK_MARK, self::blockWord() . ' ' . $where . ' ' . $variable);
    }

    /**
     * The random word of this request in the marks of the methods blocks, so no text the shop writes makes one.
     *
     * @since  3.0.0
     */
    private static function blockWord(): string
    {
        return self::$blockWord ??= bin2hex(random_bytes(8));
    }

    /**
     * Forget that a text drew the block of one kind, for the buy box to draw it: the text was not printed.
     *
     * @param object $item The page's product.
     * @param string $variable {@see TextTokens::PAYMENT} or {@see TextTokens::SHIPPING}.
     *
     * @since  3.0.0
     */
    private static function forgetDrawn(object $item, string $variable): void
    {
        if (self::$drawnBlocks === null || !isset(self::$drawnBlocks[$item])) {
            return;
        }

        $drawn = self::$drawnBlocks[$item];
        unset($drawn[$variable]);
        self::$drawnBlocks[$item] = $drawn;
    }

    /**
     * The page sections placed elsewhere than under the product, by the slot of their place, each in the list's order
     * among those placed there, then the product's sections of their own placed there, in the order of its Sections
     * tab: what {@see self::contribute()} draws. A section the product hides, or one with nothing inside or without a
     * title, is not among them.
     *
     *   page section Delivery under the price, own Gift wrapping under the price  -> price: Delivery, Gift wrapping
     *
     * @param object $item The product (pageSections, sections, fields, surfaces).
     *
     * @return array<string, list<array{key: string, title: string, body: string, source: string}>>
     *
     * @since  3.0.0
     */
    public static function placed(object $item): array
    {
        [$replacing, $own] = self::productRows($item);
        $placed = [];

        foreach ((array) ($item->pageSections ?? []) as $general) {
            $general = (array) $general;
            $surface = PageSectionPlacement::of((string) ($general['placement'] ?? ''))->surface();

            if ($surface === null) {
                continue;
            }

            $section = self::shown($item, $general, $replacing);

            if ($section !== null && self::shows($section['title'], $section['body'])) {
                $placed[$surface->value][] = $section;
            }
        }

        foreach ($own as $row) {
            $surface = PageSectionPlacement::of((string) ($row->{ItemSections::PLACEMENT} ?? ''))->surface();

            if ($surface === null) {
                continue;
            }

            $section = self::ownSection(row: $row);

            if (self::shows($section['title'], $section['body'])) {
                $placed[$surface->value][] = $section;
            }
        }

        return $placed;
    }

    /**
     * Draw the page sections placed elsewhere than under the product at their places: each a small block of its
     * title and its content (the layout item.section_block, overridable in a template's html/layouts/com_alfa/item/),
     * added to the slot of its place after what the slot holds. The product view calls it once the surfaces are
     * complete, the payment and shipment methods' among them, whose block {apayment} or {ashipping} draws.
     *
     * @param object $item The product (pageSections, sections, fields, surfaces).
     *
     * @since  3.0.0
     */
    public static function contribute(object $item): void
    {
        $placed = self::placed($item);

        if ($placed === []) {
            return;
        }

        $slots = $item->surfaces instanceof SurfaceMap ? $item->surfaces->toArray() : (array) ($item->surfaces ?? []);

        foreach ($placed as $slot => $sections) {
            foreach ($sections as $section) {
                $slots[$slot][] = [
                    'layout' => 'item.section_block',
                    'layoutData' => ['section' => $section, 'slot' => $slot],
                    'layoutPluginType' => '',
                    'layoutPluginName' => '',
                    'showon' => '',
                ];
            }
        }

        $item->surfaces = new SurfaceMap($slots);
    }

    /**
     * One section ready for a template override to print where it wants, whatever its placement: its key, its title and
     * its body drawn as the page draws them. Named by its number or its key (the Sections list shows both), or own-<id>
     * for the product's own section of that number. Null when it does not apply to this product and this visitor (its
     * categories, the categories it is not shown in, its dates, its access level), the product hides it, or it has
     * nothing to show in the page's language. In an override of the product page (html/com_alfa/item/default.php):
     *
     *   <?php $section = PageSections::one($this->item, 164); ?>
     *   <?php if ($section !== null) : ?>
     *       <h3><?php echo $this->escape($section['title']); ?></h3>
     *       <?php echo $section['body']; ?>
     *   <?php endif; ?>
     *
     * PageSections::one($this->item, 'delivery') finds the same section by its key; a key may change, its number never
     * does. A section the page also draws by its placement is then on the page twice, the override's choice: one placed
     * Not shown automatically is drawn only where the override prints it.
     *
     * @param object $item The product as its page read it (pageSections, sections).
     * @param int|string $section The section's number, its key, or own-<id>.
     *
     * @return array{key: string, title: string, body: string, source: string}|null
     *
     * @since  3.0.0
     */
    public static function one(object $item, int|string $section): ?array
    {
        $found = self::find(item: $item, section: $section);

        return $found === null ? null : self::drawn(item: $item, found: $found, printsSections: true);
    }

    /**
     * What a section's code in a product's text prints, {asection 164}, {asection delivery} or {asection own-5}: the
     * section as {@see self::one()} gives it, whatever its placement, with the section codes of its text taken out
     * before it is drawn, so a code never leads back to itself; null for one that does not apply, the product hides or
     * has nothing to show. A section placed elsewhere is then drawn at its place and where the code stands.
     *
     * @param object $item The product as its page read it (pageSections, sections).
     * @param TextToken $token The code, {@see TextTokens::SECTION}.
     *
     * @return array{key: string, title: string, body: string, source: string}|null
     *
     * @since  3.0.0
     */
    public static function forCode(object $item, TextToken $token): ?array
    {
        $named = $token->id > 0 ? $token->id : $token->detail;
        $found = self::find(item: $item, section: $named);

        return $found === null ? null : self::drawn(item: $item, found: $found, printsSections: false);
    }

    /**
     * A section found by {@see self::find()} drawn as the page draws it, null when it shows nothing: the product hides
     * it, or it has no title or no text in the page's language.
     *
     * @param object $item The product.
     * @param array{placement: string, general: array<string, mixed>|null, own: object|null} $found The section.
     * @param bool $printsSections Whether the section codes of its text print; false for a section printed by its code.
     *
     * @return array{key: string, title: string, body: string, source: string}|null
     *
     * @since  3.0.0
     */
    private static function drawn(object $item, array $found, bool $printsSections): ?array
    {
        $drawn = $found['own'] !== null
            ? self::ownSection(row: $found['own'], printsSections: $printsSections)
            : self::shown(item: $item, general: (array) $found['general'], replacing: self::productRows($item)[0], printsSections: $printsSections);

        return $drawn !== null && self::shows($drawn['title'], $drawn['body']) ? $drawn : null;
    }

    /**
     * The section a number, a key or own-<id> names among those of the product's page: a page section the page shows
     * this visitor (the item's pageSections, whatever their placement), or the product's own section of its own. Null
     * when it names none of them.
     *
     *   164        the page section 164
     *   delivery   the page section whose key is delivery
     *   own-5      the product's own section 5
     *
     * @param object $item The product.
     * @param int|string $section The number, the key, or own-<id>.
     *
     * @return array{placement: string, general: array<string, mixed>|null, own: object|null}|null
     *
     * @since  3.0.0
     */
    private static function find(object $item, int|string $section): ?array
    {
        $named = strtolower(trim((string) $section));

        if ($named === '') {
            return null;
        }

        if (preg_match('/^own-(\d+)$/', $named, $own) === 1) {
            foreach (self::productRows($item)[1] as $row) {
                if ((int) ($row->id ?? 0) === (int) $own[1]) {
                    return ['placement' => (string) ($row->{ItemSections::PLACEMENT} ?? ''), 'general' => null, 'own' => $row];
                }
            }

            return null;
        }

        $byNumber = preg_match('/^\d+$/', $named) === 1;

        foreach ((array) ($item->pageSections ?? []) as $general) {
            $general = (array) $general;

            if ($byNumber ? (int) ($general['id'] ?? 0) === (int) $named : (string) ($general['key'] ?? '') === $named) {
                return ['placement' => (string) ($general['placement'] ?? ''), 'general' => $general, 'own' => null];
            }
        }

        return null;
    }

    /**
     * Whether a section of this placement is drawn among the sections under the product: placed there, not at another
     * place, and not Not shown automatically.
     *
     * @param string $placement The placement, as stored.
     *
     * @since  3.0.0
     */
    private static function underProduct(string $placement): bool
    {
        $placement = PageSectionPlacement::of($placement);

        return $placement->surface() === null && $placement->drawnByItself();
    }

    /**
     * One page section as the product's page stands it, saved or not (a section's Try on a product gives its form's
     * data), before its body is drawn: its title as the page names it and the body it is drawn from, the product's own
     * section in its place ({@see self::chosen()}). Null for a section the product hides. Whether its categories, its
     * dates and its access level admit the product and the visitor is the caller's to ask
     * ({@see PageSectionRecords::shownOf()}), and whether the page shows it once drawn is {@see self::shows()}.
     *
     * @param object $item The product (sections, fields, surfaces).
     * @param array $general The section, as {@see PageSectionRecords::published()} reads one; id 0 for one not saved.
     *
     * @return array{id: int, title: string, raw: string, source: string}|null
     *
     * @since  3.0.0
     */
    public static function section(object $item, array $general): ?array
    {
        [$replacing] = self::productRows($item);
        $chosen = self::chosen(general: $general, replacing: $replacing);

        return $chosen === null ? null : ['title' => self::titleOf(item: $item, chosen: $chosen)] + $chosen;
    }

    /**
     * Whether the page shows a section: it has a title, and its body, once drawn, holds more than an emptied editor
     * leaves (empty paragraphs, line breaks, spaces). A body its variables left with nothing is not shown; one a plugin
     * filled with markup that shows without words, a module's box, is.
     *
     * @param string $title The section's title.
     * @param string $body Its body, drawn.
     *
     * @since  3.0.0
     */
    public static function shows(string $title, string $body): bool
    {
        return $title !== ''
            && trim((string) preg_replace('#</?p\b[^>]*>|<br\s*/?>|&nbsp;|\x{00A0}#iu', '', $body)) !== '';
    }

    /**
     * A section key as the page uses it ({@see PageSectionRecords::key()}).
     *
     * @param string $key The key as stored.
     *
     * @since  3.0.0
     */
    public static function key(string $key): string
    {
        return PageSectionRecords::key($key);
    }

    /**
     * A page section as the product's page shows it: its key (its number), its title and its body drawn
     * ({@see self::chosen()}). Null for a section the product hides.
     *
     * @param object $item The product.
     * @param array $general The page section.
     * @param array<int, object> $replacing The product's sections that replace a page section, by its id.
     * @param bool $printsSections Whether the section codes of its text print; false for a section printed by its code
     *                             ({@see self::prepared()}).
     *
     * @return array{key: string, title: string, body: string, source: string}|null
     *
     * @since  3.0.0
     */
    private static function shown(object $item, array $general, array $replacing, bool $printsSections = true): ?array
    {
        $chosen = self::chosen(general: $general, replacing: $replacing);

        if ($chosen === null) {
            return null;
        }

        return [
            'key' => (string) $chosen['id'],
            'title' => self::titleOf(item: $item, chosen: $chosen),
            'body' => self::prepared(raw: $chosen['raw'], printsSections: $printsSections),
            'source' => $chosen['source'],
        ];
    }

    /**
     * The title and the text a page section stands with on the product's page, before its variables are drawn: of the
     * product's section that replaces it and its own, each weighed in the page's language first, then in the default
     * language: the product's in the page's language, the page section's in the page's language, the product's in the
     * default language, the page section's in the default language. A body counts where it shows something (an editor's
     * empty paragraphs do not); one in the default language only where the Options show the default language for a
     * missing translation. Null for a section the product hides.
     *
     * @param array $general The page section ({@see PageSectionRecords::published()}); id 0 for one not saved, which
     *                       no product's section replaces.
     * @param array<int, object> $replacing The product's sections that replace a page section, by its id.
     *
     * @return array{id: int, title: string, raw: string, source: string}|null
     *
     * @since  3.0.0
     */
    private static function chosen(array $general, array $replacing): ?array
    {
        $id = (int) ($general['id'] ?? 0);
        $row = $replacing[$id] ?? null;

        // The product hides this page section on its page.
        if ($row !== null && !empty($row->{ItemSections::HIDDEN})) {
            return null;
        }

        $title = self::firstText([
            (string) ($row->title ?? ''),
            (string) ($general['title'] ?? ''),
            (string) ($row->default_title ?? ''),
            (string) ($general['default_title'] ?? ''),
        ]);

        $bodies = [
            ['product', (string) ($row->body ?? '')],
            ['general', (string) ($general['body'] ?? '')],
        ];

        if (MultilingualHelper::contentTextFallsBack()) {
            $bodies[] = ['product', (string) ($row->default_body ?? '')];
            $bodies[] = ['general', (string) ($general['default_body'] ?? '')];
        }

        foreach ($bodies as [$source, $body]) {
            if (ItemSections::hasContent([$body])) {
                return ['id' => $id, 'title' => $title, 'raw' => $body, 'source' => $source];
            }
        }

        return ['id' => $id, 'title' => $title, 'raw' => '', 'source' => 'general'];
    }

    /**
     * A chosen section's title: its own, else, for a body that is one variable, the variable's name in the page's
     * language ({@see self::variableTitle()}).
     *
     * @param object $item The product.
     * @param array{id: int, title: string, raw: string, source: string} $chosen The section as chosen.
     *
     * @since  3.0.0
     */
    private static function titleOf(object $item, array $chosen): string
    {
        if ($chosen['title'] !== '') {
            return $chosen['title'];
        }

        $token = TextTokens::single($chosen['raw']);

        return $token === null ? '' : self::variableTitle(item: $item, token: $token);
    }

    /**
     * The name of a variable, as a section of that variable alone is titled: a field's name for {afield 3}, the
     * detail's for {aproduct weight}, Payment methods or Shipping methods for {apayment} and {ashipping}, a method's
     * own name for {ashipping 2}. '' for a card or a category, which a section names with a title of its own.
     *
     * @param object $item The product.
     * @param TextToken $token The variable.
     *
     * @since  3.0.0
     */
    private static function variableTitle(object $item, TextToken $token): string
    {
        return match ($token->name) {
            TextTokens::FIELD => (string) (FieldValues::labels(fieldIds: [$token->id])[$token->id] ?? ''),
            TextTokens::PRODUCT => Text::_('COM_ALFA_VARIABLE_DETAIL_' . strtoupper($token->detail)),
            TextTokens::PAYMENT => self::methodTitle(item: $item, kind: ProductMethods::PAYMENT, id: $token->id, heading: 'COM_ALFA_ITEM_PAYMENT_METHODS'),
            TextTokens::SHIPPING => self::methodTitle(item: $item, kind: ProductMethods::SHIPMENT, id: $token->id, heading: 'COM_ALFA_ITEM_SHIPMENT_METHODS'),
            default => '',
        };
    }

    /**
     * The title of a section of methods alone: the block's heading for all of them, the method's name for one.
     *
     * @param object $item The product.
     * @param string $kind {@see ProductMethods::PAYMENT} or {@see ProductMethods::SHIPMENT}.
     * @param int $id The method, 0 for all.
     * @param string $heading The block's heading, a language key.
     *
     * @since  3.0.0
     */
    private static function methodTitle(object $item, string $kind, int $id, string $heading): string
    {
        if ($id === 0) {
            return Text::_($heading);
        }

        foreach (ProductMethods::of(kind: $kind, item: $item) as $method) {
            if ((int) $method->id === $id) {
                return trim((string) ($method->name ?? ''));
            }
        }

        return '';
    }

    /**
     * A product's section of its own as the page draws it, under the product or at its place: its title in the page's
     * language, else in the default language, and its body likewise as the Options say for a missing translation,
     * through the content plugins; keyed own-<id>.
     *
     * @param object $row The section (ItemSections::forDisplay()).
     * @param bool $printsSections Whether the section codes of its text print; false for a section printed by its code
     *                             ({@see self::prepared()}).
     *
     * @return array{key: string, title: string, body: string, source: string}
     *
     * @since  3.0.0
     */
    private static function ownSection(object $row, bool $printsSections = true): array
    {
        $title = self::firstText([(string) ($row->title ?? ''), (string) ($row->default_title ?? '')]);
        $body = self::firstBody(MultilingualHelper::contentTextFallsBack()
            ? [(string) ($row->body ?? ''), (string) ($row->default_body ?? '')]
            : [(string) ($row->body ?? '')]);

        return ['key' => 'own-' . (int) ($row->id ?? 0), 'title' => $title, 'body' => $body === null ? '' : self::prepared(raw: $body, printsSections: $printsSections), 'source' => 'product'];
    }

    /**
     * A section's text through the content plugins, '' for none. A section printed by its code prints no other
     * section's code: its section codes, {asection 7}, are taken out first, with a line they leave empty, so a code
     * never leads back to itself and the same text drawn elsewhere keeps its own.
     *
     *   <p>See also:</p><p>{asection 7}</p>, printed by its code -> <p>See also:</p>
     *
     * @param string $raw The text as the shop wrote it.
     * @param bool $printsSections Whether its section codes print.
     *
     * @since  3.0.0
     */
    private static function prepared(string $raw, bool $printsSections): string
    {
        $raw = $printsSections ? $raw : TextTokens::strip(text: $raw, names: [TextTokens::SECTION]);

        return $raw === '' ? '' : ContentPrepare::text($raw);
    }

    /**
     * The product's own sections: those that replace a page section, by its id (the first row naming one), and those of
     * their own, in order.
     *
     * @param object $item The product (sections).
     *
     * @return array{0: array<int, object>, 1: list<object>}
     *
     * @since  3.0.0
     */
    private static function productRows(object $item): array
    {
        $replacing = [];
        $own = [];

        foreach ((array) ($item->sections ?? []) as $row) {
            $row = (object) $row;
            $replaces = (int) ($row->{ItemSections::REPLACES} ?? 0);

            if ($replaces > 0) {
                $replacing[$replaces] ??= $row;
            } else {
                $own[] = $row;
            }
        }

        return [$replacing, $own];
    }

    /**
     * The first of these texts that is not empty, trimmed; '' when none is.
     *
     * @param list<string> $texts The texts, in the order they are weighed.
     *
     * @since  3.0.0
     */
    private static function firstText(array $texts): string
    {
        foreach ($texts as $text) {
            $text = trim($text);

            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    /**
     * The first of these bodies that shows something; null when none does.
     *
     * @param list<string> $bodies The bodies, in the order they are weighed.
     *
     * @since  3.0.0
     */
    private static function firstBody(array $bodies): ?string
    {
        foreach ($bodies as $body) {
            if (ItemSections::hasContent([$body])) {
                return $body;
            }
        }

        return null;
    }

    /**
     * Add a section, replacing the one with the same key in its place.
     *
     * @param array<string, array> $sections The collection, by key.
     * @param string $key The section's key.
     * @param string $title Its title.
     * @param string $body Its body, HTML.
     * @param string $source Where it comes from: core, general, product, field, plugin.
     *
     * @since  3.0.0
     */
    private static function put(array &$sections, string $key, string $title, string $body, string $source): void
    {
        $sections[$key] = ['key' => $key, 'title' => $title, 'body' => $body, 'source' => $source];
    }
}
