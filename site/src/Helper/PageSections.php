<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Helper;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionType;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

defined('_JEXEC') or die;

/**
 * The sections of a product page, under the gallery and the buy box: one collection, built once per page and drawn
 * by layouts/common/sections.php in the presentation the menu item chose (stacked, tabs, accordion).
 *
 * In order: the description (the full description with the FullDescription surface), the specifications (the
 * SpecificationsSection surface as a label and value table), then the page sections that apply to the product in the
 * order of the Page sections list (the item's pageSections, PageSectionRecords::forItem()), then the product's own
 * sections of their own in the order of its Sections tab, then the sections plugins contribute (the Sections surface) in
 * contribution order. A product's section that replaces a page section stands in its place, with its own body and its
 * own title (the page section's when it gives none); an empty body removes that section from the product's page. A
 * section with nothing inside, or without a title, is not in the collection.
 *
 * What a page section shows is its type's ({@see PageSectionType}): a text section its title and body; a payment or
 * shipment methods section that block, framed as in the buy form (the layout item.methods), and the buy form then draws
 * no such block ({@see self::holds()}); a field section the values the product carries for its informational field
 * (the layout item.section_field), titled with the field's name when it has no title of its own.
 *
 * The texts the shop writes, the description and the bodies of the text sections and of the product's own, run
 * Joomla's content plugins as an article's text does ({loadmodule}, {loadmoduleid}, email cloaking and the rest), in
 * the context com_alfa.item: once per text in a request, and never the text of a page section a product's section
 * replaces. What a block, a field or a plugin draws in a section is markup already and is left as it is.
 *
 * Every section has a stable key, from which the page derives its element ids: the page section's key, description,
 * specifications, own-<id> for a product's section of its own, the plugin's key or name for a plugin's. Never the
 * translated title.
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
     * The context the content plugins are told the texts come from.
     *
     * @since  2.3.0
     */
    public const CONTEXT = 'com_alfa.item';

    /**
     * The texts prepared in this request, by the text as the shop wrote it: each is prepared once, however often the
     * sections are collected.
     *
     * @var array<string, string>
     *
     * @since  2.3.0
     */
    private static array $prepared = [];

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
        $body = ($text !== '' ? self::prepare(nl2br($text)) : '') . Surface::render($item, ItemSurface::FullDescription);
        self::put($sections, self::DESCRIPTION, Text::_('COM_ALFA_ITEM_DESCRIPTION'), $body, 'core');

        // The specifications: the fields placed there, one table row each.
        if (Surface::has($item, ItemSurface::SpecificationsSection)) {
            $body = '<table class="spec-table"><tbody>'
                . Surface::render($item, ItemSurface::SpecificationsSection, tag: 'tr')
                . '</tbody></table>';
            self::put($sections, self::SPECIFICATIONS, Text::_('COM_ALFA_ITEM_SPECIFICATIONS'), $body, 'core');
        }

        [$replacing, $own] = self::productRows($item);

        // The page sections in the list's order; a product's section takes the place of the one it replaces.
        foreach ((array) ($item->pageSections ?? []) as $general) {
            $general = (array) $general;
            $key = PageSectionRecords::key((string) ($general['key'] ?? ''));

            if ($key === '') {
                continue;
            }

            $row = $replacing[(int) ($general['id'] ?? 0)] ?? null;

            if ($row !== null) {
                $title = trim((string) ($row->title ?? ''));
                self::put($sections, $key, $title !== '' ? $title : self::title($item, $general), self::prepare((string) ($row->body ?? '')), 'product');

                continue;
            }

            self::put($sections, $key, self::title($item, $general), self::body($item, $general), 'general');
        }

        // The product's sections of their own, in the order of its tab.
        foreach ($own as $row) {
            self::put($sections, 'own-' . (int) ($row->id ?? 0), trim((string) ($row->title ?? '')), self::prepare((string) ($row->body ?? '')), 'product');
        }

        // The Sections surface: what plugins contribute, in contribution order.
        $count = 0;

        foreach ($item->surfaces[ItemSurface::Sections->value] ?? [] as $descriptor) {
            $data = (array) ($descriptor['layoutData'] ?? []);
            $fieldName = (string) ($descriptor['fieldName'] ?? '');
            $isField = ($descriptor['fieldId'] ?? null) !== null;
            $field = $isField ? ($item->fields[$fieldName] ?? ItemFieldsHelper::find($item, (int) $descriptor['fieldId'])) : null;
            $key = $isField
                ? (PageSectionRecords::key($fieldName) ?: 'field-' . (int) $descriptor['fieldId'])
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
     * Whether a page section of this type stands on the product's page: one that applies to the product (the item's
     * pageSections) and that no section of the product replaces. The buy form draws the payment or the shipment methods
     * block only while no section holds it.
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

            if ((string) ($general['type'] ?? '') === $type->value && !isset($replacing[(int) ($general['id'] ?? 0)])) {
                return true;
            }
        }

        return false;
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

        return self::prepare((string) ($general['body'] ?? ''));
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
     * A text the shop wrote as Joomla's content plugins leave it, as an article's text: once per text in a request. A
     * text with nothing in it is left as it is.
     *
     * @param string $text The text, HTML.
     *
     * @since  2.3.0
     */
    private static function prepare(string $text): string
    {
        if (trim($text) === '') {
            return $text;
        }

        return self::$prepared[$text] ??= (string) HTMLHelper::_('content.prepare', $text, '', self::CONTEXT);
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
