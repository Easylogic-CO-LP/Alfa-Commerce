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
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionType;
use Joomla\CMS\Language\Text;

defined('_JEXEC') or die;

/**
 * The sections of a product page, under the gallery and the buy box: one collection, built once per page and drawn
 * by layouts/common/sections.php in the presentation the menu item chose (stacked, tabs, accordion).
 *
 * In order: the description (the full description with the FullDescription surface), the specifications (the
 * SpecificationsSection surface as a label and value table), then the page sections placed with the sections under the
 * product that the visitor is shown on it now, in the order of the Page sections list (the item's pageSections,
 * PageSectionRecords::forItem(): the product's categories, the visitor's access levels, the sections' publishing
 * dates), then the product's own sections of their own in the order of its Sections tab, then the sections plugins
 * contribute (the Sections surface) in contribution order. A product's section that replaces a page section stands in
 * its place, with its own title and body where they are written and the page section's own where they are empty, so a
 * body not translated into the page's language shows the page section's; the row's switch alone hides the page section
 * on the product's page. A section with nothing inside, or without a title, is not in the collection.
 *
 * A page section placed elsewhere on the page ({@see PageSectionPlacement}: under the title, the price or the short
 * description, in the description, beside add to cart, in the buy box) is not in the collection: it is a small block of
 * its title and its content (the layout item.section_block) contributed to the slot of its place
 * ({@see self::contribute()}), in the order of the list among the sections placed there, after what the fields and the
 * plugins contributed to it. A product's section that replaces it is drawn there in its stead, by the same rules; it is
 * shown while the section it replaces is, so outside that section's dates, or to a visitor its access level does not
 * admit, neither is. The presentations, tabs and accordion, are those of the sections under the product only.
 *
 * What a page section shows is its type's ({@see PageSectionType}): a text section its title and body; a payment or
 * shipment methods section that block, framed as in the buy form (the layout item.methods), and the buy form then draws
 * no such block ({@see self::holds()}); a field section the values the product carries for its informational field
 * (the layout item.section_field), titled with the field's name when it has no title of its own.
 *
 * The texts the shop writes, the description and the bodies of the text sections and of the product's own, run
 * Joomla's content plugins as an article's text does ({@see ContentPrepare}): once per text in a request, and never
 * the text of a page section a product's section replaces with a body of its own. What a block, a field or a plugin
 * draws in a section is markup already and is left as it is.
 *
 * Every section has a stable key, from which the page derives its element ids (section-<key>): the page section's
 * number (section-12), description, specifications, own-<id> for a product's section of its own, field-<id> for a
 * field's section, the plugin's key or name for a plugin's. Never a key the shop may change, never the translated title.
 *
 * @since  2.3.0
 */
final class PageSections
{
    /**
     * The description section's key.
     *
     * @since  2.3.0
     */
    public const DESCRIPTION = 'description';

    /**
     * The specifications section's key.
     *
     * @since  2.3.0
     */
    public const SPECIFICATIONS = 'specifications';

    /**
     * The product page's sections, in display order.
     *
     * @param object $item The product (full_desc, pageSections, sections, fields, surfaces).
     *
     * @return list<array{key: string, title: string, body: string, source: string}>
     *
     * @since  2.3.0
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
        // replaces. One placed elsewhere is drawn at its place (contribute()).
        foreach ((array) ($item->pageSections ?? []) as $general) {
            $general = (array) $general;

            if (PageSectionPlacement::of((string) ($general['placement'] ?? ''))->surface() !== null) {
                continue;
            }

            $section = self::shown($item, $general, $replacing);

            if ($section !== null) {
                $sections[$section['key']] = $section;
            }
        }

        // The product's sections of their own, in the order of its tab.
        foreach ($own as $row) {
            self::put($sections, 'own-' . (int) ($row->id ?? 0), trim((string) ($row->title ?? '')), ContentPrepare::text((string) ($row->body ?? '')), 'product');
        }

        // The Sections surface: what plugins contribute, in contribution order.
        $count = 0;

        foreach ($item->surfaces[ItemSurface::Sections->value] ?? [] as $descriptor) {
            $data = (array) ($descriptor['layoutData'] ?? []);
            $fieldName = (string) ($descriptor['fieldName'] ?? '');
            $isField = ($descriptor['fieldId'] ?? null) !== null;
            $field = $isField ? ($item->fields[$fieldName] ?? ItemFieldsHelper::find($item, (int) $descriptor['fieldId'])) : null;
            $key = $isField
                ? 'field-' . (int) $descriptor['fieldId']
                : (PageSectionRecords::key((string) ($data['key'] ?? '')) ?: PageSectionRecords::key((string) ($descriptor['layoutPluginName'] ?? 'plugin') . '-' . ++$count));
            $title = (string) ($data['title'] ?? ($field->display_name ?? ''));
            $body = Layout::render('item.surfaces', ['surfaces' => [$descriptor], 'slot' => ItemSurface::Sections->value, 'item' => $item]);
            self::put($sections, $key, $title, $body, $isField ? 'field' : 'plugin');
        }

        return array_values(array_filter(
            $sections,
            static fn (array $section): bool => trim($section['body']) !== '' && $section['title'] !== '',
        ));
    }

    /**
     * Whether a page section of this type draws its block on the product's page, wherever it is placed: one the visitor
     * is shown on it (the item's pageSections) that the product neither hides nor replaces with a body of its own. The
     * buy form draws the payment or the shipment methods block only while no section holds it.
     *
     * @param object $item The product (pageSections, sections).
     * @param PageSectionType $type The type, PaymentMethods or ShipmentMethods.
     *
     * @since  2.3.0
     */
    public static function holds(object $item, PageSectionType $type): bool
    {
        [$replacing] = self::productRows($item);

        foreach ((array) ($item->pageSections ?? []) as $general) {
            $general = (array) $general;

            if ((string) ($general['type'] ?? '') !== $type->value) {
                continue;
            }

            $row = $replacing[(int) ($general['id'] ?? 0)] ?? null;

            if ($row === null || (empty($row->{ItemSections::HIDDEN}) && !self::hasOwnBody($row))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The page sections placed elsewhere than under the product, by the slot of their place, each in the list's order
     * among those placed there: what {@see self::contribute()} draws. A section the product hides, or one with nothing
     * inside or without a title, is not among them.
     *
     * @param object $item The product (pageSections, sections, fields, surfaces).
     *
     * @return array<string, list<array{key: string, title: string, body: string, source: string}>>
     *
     * @since  2.3.0
     */
    public static function placed(object $item): array
    {
        [$replacing] = self::productRows($item);
        $placed = [];

        foreach ((array) ($item->pageSections ?? []) as $general) {
            $general = (array) $general;
            $surface = PageSectionPlacement::of((string) ($general['placement'] ?? ''))->surface();

            if ($surface === null) {
                continue;
            }

            $section = self::shown($item, $general, $replacing);

            if ($section !== null && trim($section['body']) !== '' && $section['title'] !== '') {
                $placed[$surface->value][] = $section;
            }
        }

        return $placed;
    }

    /**
     * Draw the page sections placed elsewhere than under the product at their places: each a small block of its
     * title and its content (the layout item.section_block, overridable in a template's html/layouts/com_alfa/item/),
     * added to the slot of its place after what the slot holds. The product view calls it once the surfaces are
     * complete, the payment and shipment methods' among them, whose block a methods section draws.
     *
     * @param object $item The product (pageSections, sections, fields, surfaces).
     *
     * @since  2.3.0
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
     * A section key as the page uses it ({@see PageSectionRecords::key()}).
     *
     * @param string $key The key as stored.
     *
     * @since  2.3.0
     */
    public static function key(string $key): string
    {
        return PageSectionRecords::key($key);
    }

    /**
     * A page section as the product's page shows it: its key, its title and its body, the product's section that
     * replaces it standing in its stead (its title and body where it wrote them, the page section's own where it did
     * not), keyed by its number. Null for a section the product hides.
     *
     * @param object $item The product.
     * @param array $general The page section.
     * @param array<int, object> $replacing The product's sections that replace a page section, by its id.
     *
     * @return array{key: string, title: string, body: string, source: string}|null
     *
     * @since  2.3.0
     */
    private static function shown(object $item, array $general, array $replacing): ?array
    {
        $id = (int) ($general['id'] ?? 0);

        if ($id <= 0) {
            return null;
        }

        $key = (string) $id;

        $row = $replacing[(int) ($general['id'] ?? 0)] ?? null;

        // The product hides this page section on its page.
        if ($row !== null && !empty($row->{ItemSections::HIDDEN})) {
            return null;
        }

        // The product's title and body where it wrote them, the page section's own where it did not.
        $title = trim((string) ($row->title ?? ''));
        $title = $title !== '' ? $title : self::title($item, $general);

        if ($row !== null && self::hasOwnBody($row)) {
            return ['key' => $key, 'title' => $title, 'body' => ContentPrepare::text((string) $row->body), 'source' => 'product'];
        }

        return ['key' => $key, 'title' => $title, 'body' => self::body($item, $general), 'source' => 'general'];
    }

    /**
     * The product's own sections: those that replace a page section, by its id (the first row naming one), and those of
     * their own, in order.
     *
     * @param object $item The product (sections).
     *
     * @return array{0: array<int, object>, 1: list<object>}
     *
     * @since  2.3.0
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
     * Whether a product's section that replaces a page section has a body of its own in the page's language: text, or
     * an element that shows without text. An empty body, an editor's empty paragraphs or a body not translated into the
     * page's language shows the page section's own.
     *
     * @param object $row The product's section (body).
     *
     * @since  2.3.0
     */
    private static function hasOwnBody(object $row): bool
    {
        return ItemSections::hasContent([(string) ($row->body ?? '')]);
    }

    /**
     * A page section's title: its own, else its field's name for a field section, else its block's heading for a
     * payment or shipment methods section.
     *
     * @param object $item The product.
     * @param array $general The page section.
     *
     * @since  2.3.0
     */
    private static function title(object $item, array $general): string
    {
        $title = trim((string) ($general['title'] ?? ''));

        if ($title !== '') {
            return $title;
        }

        return match (PageSectionType::tryOf((string) ($general['type'] ?? ''))) {
            PageSectionType::Field => (string) (self::field($item, (int) ($general['field_id'] ?? 0))->label ?? ''),
            PageSectionType::PaymentMethods => Text::_('COM_ALFA_ITEM_PAYMENT_METHODS'),
            PageSectionType::ShipmentMethods => Text::_('COM_ALFA_ITEM_SHIPMENT_METHODS'),
            default => '',
        };
    }

    /**
     * A page section's body on this product's page, by its type.
     *
     * @param object $item The product.
     * @param array $general The page section.
     *
     * @since  2.3.0
     */
    private static function body(object $item, array $general): string
    {
        $type = PageSectionType::tryOf((string) ($general['type'] ?? ''));

        if ($type === PageSectionType::PaymentMethods || $type === PageSectionType::ShipmentMethods) {
            return Layout::render('item.methods', [
                'item' => $item,
                'kind' => $type === PageSectionType::PaymentMethods ? 'payment' : 'shipment',
                'heading' => false,
            ]);
        }

        if ($type === PageSectionType::Field) {
            $field = self::field($item, (int) ($general['field_id'] ?? 0));

            if ($field === null || empty($field->informational) || ($field->value ?? []) === []) {
                return '';
            }

            return Layout::render('item.section_field', ['field' => $field, 'values' => $field->value, 'item' => $item]);
        }

        return ContentPrepare::text((string) ($general['body'] ?? ''));
    }

    /**
     * One of the product's fields, by id: the entry the page reads ($item->fields), or null when the product does not
     * carry the field.
     *
     * @param object $item The product.
     * @param int $fieldId The field.
     *
     * @since  2.3.0
     */
    private static function field(object $item, int $fieldId): ?object
    {
        return $fieldId > 0 ? ItemFieldsHelper::find($item, $fieldId) : null;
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
     * @since  2.3.0
     */
    private static function put(array &$sections, string $key, string $title, string $body, string $source): void
    {
        $sections[$key] = ['key' => $key, 'title' => $title, 'body' => $body, 'source' => $source];
    }
}
