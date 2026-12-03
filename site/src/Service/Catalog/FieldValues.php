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
 * A field the product's variants are made of answers with the values of its published variants, in the variants'
 * order, whatever the field's kind: the product page draws it as the variants' choice, so a colour marked as a
 * specification but used to build Black / S and White / M answers Black, White. Otherwise a field shown as a
 * specification (informational) answers with the product's specification values, in the order the product lists them,
 * and a field the customer chooses with the values of its options. Each value once. Each value is its name
 * in the page's language, named by the reader the product page names its values with ({@see ItemFieldsHelper}), so a
 * value reads the same in a text and on the page.
 *
 * The product whose page is drawn answers from what its page already read (ItemFieldsHelper's request cache). Every
 * other product is read with the others a text names: one statement for which of them the visitor may open
 * ({@see VisibleProducts}, as the product page decides it), then their
 * fields in one batch ({@see ItemFieldsHelper::getDataForItems()}), never one read per product or per token. The caller
 * bounds how many products it asks for at once: the content plugin asks for the products of one text.
 *
 * An extension that lists a product's values (an editor's window, for example) reads them with the same reader
 * ({@see self::carried()}), so the values it lists beside a field are the values the code prints.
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

        return $shown === [] ? [] : self::carried(itemIds: $shown, fieldIds: $fieldIds);
    }

    /**
     * The value names of the fields named that these products carry, whoever may open them: what {@see self::of()}
     * answers for a product the visitor may open, and what an extension lists beside each field for a product it
     * names. For example a product made of variants Black / S, White / M and Navy / S answers its colour
     * field with Black, White, Navy and its size field with S, M.
     *
     * @param int[] $itemIds The products.
     * @param int[] $fieldIds The fields.
     *
     * @return array<int, array<int, list<string>>> Product id => field id => the names, in the product's order; a
     *                                              product or a field with nothing to show is absent.
     *
     * @since  2.3.0
     */
    public static function carried(array $itemIds, array $fieldIds): array
    {
        $itemIds = self::ids(values: $itemIds);
        $fieldIds = self::ids(values: $fieldIds);

        if ($itemIds === [] || $fieldIds === []) {
            return [];
        }

        $wanted = array_fill_keys($fieldIds, true);
        $out = [];

        foreach (ItemFieldsHelper::getDataForItems(itemIds: $itemIds) as $itemId => $data) {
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
            $labels[(int) $fieldId] = trim((string) ($field->display_name ?? ('#' . (int) $fieldId)));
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
     * The names of one field's values on one product, as its page shows them: a field its variants are made of shows
     * the values of its published variants, whatever the field's kind (the page draws it as the variants' choice, a
     * field marked as a specification included); else a specification shows its specification values, and a field the
     * customer chooses its options' values. Each once, in the product's order. For example variants Black / S,
     * White / M and Navy / S give the colour Black, White, Navy, and a product of no variants listing Wool as its
     * material gives Wool.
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
        $variants = [];

        foreach ((array) ($data->combinations ?? []) as $combination) {
            foreach ((array) ($combination->values ?? []) as $value) {
                $variants[] = $value;
            }
        }

        $names = self::named(values: $variants, fieldId: $fieldId);

        if ($names !== []) {
            return $names;
        }

        $values = !empty($field->informational)
            ? (array) ($data->informational ?? [])
            : array_map(static fn (object $option): mixed => $option->value ?? null, array_filter((array) ($data->options ?? []), 'is_object'));

        return self::named(values: $values, fieldId: $fieldId);
    }

    /**
     * The names of the values of one field among these, each once, in their order; a value with no name is left out.
     *
     * @param array<mixed> $values The value objects (->id, ->item_field_id, ->display_name).
     * @param int $fieldId The field.
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    private static function named(array $values, int $fieldId): array
    {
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
