<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Helper;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\FieldPlacement;

defined('_JEXEC') or die;

/**
 * The product fields as plain read-only lists, in place of the buy form, in catalogue-only mode.
 *
 * The models call it as core's last word, after every pass that can change the buy area (the field events, the page's
 * feature plugins, a listing's whole-page pass): every surface in the buy form's slots is dropped, whatever it declares
 * and whoever contributed it (a field's selector, a configurator's own inputs, a feature plugin's control:
 * nothing selectable or clickable), and one core descriptor per listed field that offers values takes their place,
 * drawn by the layout `item.fields_readonly` (overridable in a template's html/layouts/com_alfa/item/). On the product
 * page each list is drawn where its field's placement says ({@see FieldPlacement}): the placement of a field the
 * customer chooses applies in this mode only. On a card, which knows no placement, the lists go into the first buy
 * slot. Nothing is chosen, so the descriptors carry no showon rule and no plugin owner. A field with no values to list
 * draws nothing. It may be called again on its own result: the lists are dropped and drawn again. What an
 * informational field draws is left where its plugin drew it, as are the display slots (the badges, the descriptions,
 * the specifications).
 *
 * @since  2.3.0
 */
final class ReadOnlyFields
{
    /**
     * The layout that draws one field's values as text.
     *
     * @since  2.3.0
     */
    public const LAYOUT = 'item.fields_readonly';

    /**
     * Core's cart main slot in catalogue-only mode: no layout, which the cart wrapper renders as nothing. The child
     * slot (a wish list and the like) stays as the plugins set it.
     *
     * @since  2.3.0
     */
    public const NO_CART = [
        'layout' => '',
        'layoutData' => [],
        'layoutPluginType' => '',
        'layoutPluginName' => '',
    ];

    /**
     * The slot map with the buy form's field surfaces replaced by the read-only lists.
     *
     * @param array<string, list<array<string, mixed>>> $slots The surfaces by slot, as the field events left them.
     * @param object[] $fields The item's per-item fields (->id, ->display_name, ->values, ->informational, ->placement),
     *                         in display order.
     * @param string[] $buySlots The buy form's slots; without placement the lists go into the first.
     * @param int[]|null $listed The fields to list; null lists the fields the customer chooses that drew a surface in
     *                           the buy form's slots.
     * @param bool $placed Whether each list goes to the slot its field's placement names (the product page), or into
     *                     the first buy slot (a card).
     *
     * @return array<string, list<array<string, mixed>>> The slots: the buy slots hold only the lists (and what
     *                                                   informational fields drew there), each list in its slot.
     *
     * @since  2.3.0
     */
    public static function replace(array $slots, array $fields, array $buySlots, ?array $listed = null, bool $placed = false): array
    {
        $informational = [];

        foreach ($fields as $field) {
            if (!empty($field->informational)) {
                $informational[(int) $field->id] = true;
            }
        }

        $drew = [];

        // The lists an earlier call drew, wherever they went, are drawn again below.
        foreach ($slots as $slot => $descriptors) {
            $own = array_values(array_filter(
                (array) $descriptors,
                static fn (array $descriptor): bool => ($descriptor['layout'] ?? '') !== self::LAYOUT || ($descriptor['layoutPluginName'] ?? '') !== '',
            ));

            foreach ((array) $descriptors as $descriptor) {
                if (($descriptor['layout'] ?? '') === self::LAYOUT && ($descriptor['layoutPluginName'] ?? '') === '' && ($descriptor['fieldId'] ?? null) !== null) {
                    $drew[(int) $descriptor['fieldId']] = true;
                }
            }

            if ($own === []) {
                unset($slots[$slot]);
            } else {
                $slots[$slot] = $own;
            }
        }

        foreach ($buySlots as $slot) {
            if (!isset($slots[$slot])) {
                continue;
            }

            $kept = [];

            foreach ($slots[$slot] as $descriptor) {
                $fieldId = $descriptor['fieldId'] ?? null;

                // An informational field shows its values where its placement put them: nothing to choose there.
                if ($fieldId !== null && isset($informational[(int) $fieldId])) {
                    $kept[] = $descriptor;

                    continue;
                }

                if ($fieldId !== null) {
                    $drew[(int) $fieldId] = true;
                }
            }

            if ($kept === []) {
                unset($slots[$slot]);
            } else {
                $slots[$slot] = $kept;
            }
        }

        $wanted = $listed === null ? $drew : array_flip(array_map('intval', $listed));

        foreach ($fields as $field) {
            $values = array_values(array_filter((array) ($field->values ?? []), 'is_object'));

            if (!isset($wanted[(int) $field->id]) || isset($informational[(int) $field->id]) || $values === []) {
                continue;
            }

            $slot = $placed ? FieldPlacement::of($field)->surface()->value : (string) ($buySlots[0] ?? '');

            if ($slot === '') {
                continue;
            }

            $slots[$slot][] = [
                'layout' => self::LAYOUT,
                'layoutData' => ['field' => $field, 'values' => $values, 'slot' => $slot],
                'layoutPluginType' => '',
                'layoutPluginName' => '',
                'showon' => '',
                'fieldId' => (int) $field->id,
                'fieldName' => (string) ($field->field_name ?? ''),
                'fieldType' => (string) ($field->type ?? ''),
            ];
        }

        return $slots;
    }
}
