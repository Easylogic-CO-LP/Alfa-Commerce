<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Maintenance\MaintenanceState;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;

/**
 * The values products carry for fields, by the field's number: what a text that names a field shows ({afield 3}, written
 * by the shop in a product's description, a page section or an article), and the field's name in the page's language.
 *
 * A field shown as a specification (informational) answers with the product's specification values, in the order the
 * product lists them. A field the customer chooses (a variant's colour, an option) answers with the values the product
 * offers: those of its published variants and of its options, in the product's order, each once. Each value is its name
 * in the page's language, named by the reader the product page names its values with ({@see ItemFieldsHelper}), so a
 * value reads the same in a text and on the page.
 *
 * The product whose page is drawn answers from what its page already read (ItemFieldsHelper's request cache). Every
 * other product is read with the others a text names: one statement for which of them the visitor may open
 * ({@see VisibleProducts}, as the product page decides it), then their
 * fields in one batch ({@see ItemFieldsHelper::getDataForItems()}), never one read per product or per token. The caller
 * bounds how many products it asks for at once: the content plugin asks for the products of one text.
 *
 * @since  2.3.0
 */
final class FieldValues
{
    /**
     * The value names of the fields named, for each product asked: product id => field id => the names, in the
     * product's order. A product, or a field of a product, with nothing to show is absent: a product the visitor may not
     * open, a product that does not exist, a field the product does not carry.
     *
     * @param int[] $itemIds The products.
     * @param int[] $fieldIds The fields.
     * @param int $pageItemId The product whose page is drawn, answered from its page's own read; 0 when there is none.
     *
     * @return array<int, array<int, list<string>>>
     *
     * @since  2.3.0
     */
    public static function of(array $itemIds, array $fieldIds, int $pageItemId = 0): array
    {
        $itemIds = self::ids(values: $itemIds);
        $fieldIds = self::ids(values: $fieldIds);

        if ($itemIds === [] || $fieldIds === [] || MaintenanceState::active()) {
            return [];
        }

        $others = array_values(array_filter($itemIds, static fn (int $itemId): bool => $itemId !== $pageItemId));
        $visible = $others === [] ? [] : VisibleProducts::of(itemIds: $others);
        $shown = array_values(array_filter(
            $itemIds,
            static fn (int $itemId): bool => $itemId === $pageItemId || ($visible[$itemId] ?? false),
        ));

        if ($shown === []) {
            return [];
        }

        $wanted = array_fill_keys($fieldIds, true);
        $out = [];

        foreach (ItemFieldsHelper::getDataForItems(itemIds: $shown) as $itemId => $data) {
            foreach ((array) ($data->fields ?? []) as $field) {
                $fieldId = (int) ($field->id ?? 0);

                if (!isset($wanted[$fieldId])) {
                    continue;
                }

                $names = self::names(field: $field, data: $data);

                if ($names !== []) {
                    $out[(int) $itemId][$fieldId] = $names;
                }
            }
        }

        return $out;
    }

    /**
     * The fields' names in the page's language, by field id; a field that does not exist is absent.
     *
     * @param int[] $fieldIds The fields.
     *
     * @return array<int, string>
     *
     * @since  2.3.0
     */
    public static function labels(array $fieldIds): array
    {
        $labels = [];

        foreach (ItemFieldsHelper::getFields(fieldIds: self::ids(values: $fieldIds)) as $fieldId => $field) {
            $labels[(int) $fieldId] = trim((string) ($field->display_name ?? $field->field_name ?? ''));
        }

        return $labels;
    }

    /**
     * Forget what this request answered: after a product changed in the same request, and between the runs of a test.
     *
     * @since  2.3.0
     */
    public static function forget(): void
    {
        VisibleProducts::forget();
        ItemFieldsHelper::clearCache();
    }

    /**
     * The names of one field's values on one product: its specification values for an informational field, else the
     * values it offers, each once, in the product's order.
     *
     * @param object $field The product's field (the definition with the values the product offers).
     * @param object $data The product's field data.
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    private static function names(object $field, object $data): array
    {
        $fieldId = (int) ($field->id ?? 0);
        $values = [];

        if (!empty($field->informational)) {
            $values = (array) ($data->informational ?? []);
        } else {
            // The values its published variants carry, in the variants' order, then its options', in theirs.
            foreach ((array) ($data->combinations ?? []) as $combination) {
                foreach ((array) ($combination->values ?? []) as $value) {
                    $values[] = $value;
                }
            }

            foreach ((array) ($data->options ?? []) as $option) {
                $values[] = $option->value ?? null;
            }
        }

        $names = [];

        foreach ($values as $value) {
            if (\is_object($value) && (int) ($value->item_field_id ?? 0) === $fieldId) {
                $names[(int) ($value->id ?? 0)] ??= trim((string) ($value->display_name ?? ''));
            }
        }

        return array_values(array_filter($names, static fn (string $name): bool => $name !== ''));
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
}
