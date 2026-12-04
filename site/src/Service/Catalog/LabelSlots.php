<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemListSurface;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;

/**
 * Where a label may sit: the slots of a catalogue card (ItemListSurface) or of the product page (ItemSurface) that
 * have room for a badge, each with the language key of its name. The one list wherever a label, a product's choice for
 * one or a discount's sale tag is set up; the slots of a payment or shipment method's part are not among them. A label
 * kept with no slot for a context ('') is not shown automatically there: drawn nowhere by itself, and still among the
 * product's labels for a template override ({@see Labels::carried()}).
 *
 * @since  2.3.0
 */
final class LabelSlots
{
    /**
     * The image slot: the only one where a label's corner counts.
     *
     * @since  2.3.0
     */
    public const IMAGE = 'image';

    /**
     * The language key of each slot's name, by slot value, in the order the forms offer them.
     *
     * @since  2.3.0
     */
    private const TEXTS = [
        'image' => 'COM_ALFA_DISCOUNT_TAG_SLOT_IMAGE',
        'title' => 'COM_ALFA_DISCOUNT_TAG_SLOT_TITLE',
        'buy-form' => 'COM_ALFA_DISCOUNT_TAG_SLOT_BUY_FORM',
        'short-description' => 'COM_ALFA_DISCOUNT_TAG_SLOT_SHORT_DESC',
        'full-description' => 'COM_ALFA_DISCOUNT_TAG_SLOT_FULL_DESC',
        'near-add-to-cart' => 'COM_ALFA_DISCOUNT_TAG_SLOT_NEAR_CART',
        'specifications' => 'COM_ALFA_DISCOUNT_TAG_SLOT_SPECS',
    ];

    /**
     * The slots a label may take in a context, by value, each with the language key of its name, the image first.
     *
     * @param bool $isListing True for a catalogue card, false for the product page.
     *
     * @return array<string, string>
     *
     * @since  2.3.0
     */
    public static function of(bool $isListing): array
    {
        $cases = $isListing ? ItemListSurface::cases() : ItemSurface::cases();
        $values = array_map(static fn (ItemSurface|ItemListSurface $case): string => $case->value, $cases);

        return array_filter(self::TEXTS, static fn (string $slot): bool => \in_array($slot, $values, true), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Whether a label may take a slot in a context.
     *
     * @param string $slot The slot's value.
     * @param bool $isListing True for a catalogue card, false for the product page.
     *
     * @since  2.3.0
     */
    public static function takes(string $slot, bool $isListing): bool
    {
        return isset(self::of($isListing)[$slot]);
    }

    /**
     * A slot as a label keeps it for a context: one the context has for a label, else '' (not shown there).
     *
     * @param mixed $slot The slot, as posted or stored.
     * @param bool $isListing True for a catalogue card, false for the product page.
     *
     * @since  2.3.0
     */
    public static function kept(mixed $slot, bool $isListing): string
    {
        $slot = \is_scalar($slot) ? trim((string) $slot) : '';

        return $slot !== '' && self::takes(slot: $slot, isListing: $isListing) ? $slot : '';
    }

    /**
     * The language key of a slot's name; '' for a slot no label takes.
     *
     * @param string $slot The slot's value.
     *
     * @since  2.3.0
     */
    public static function text(string $slot): string
    {
        return self::TEXTS[$slot] ?? '';
    }
}
