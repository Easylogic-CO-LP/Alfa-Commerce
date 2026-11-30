<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy;
use Alfa\Component\Alfa\Administrator\Service\Maintenance\MaintenanceState;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * The specification values products carry, by the machine name of the field: what a text that names a field shows
 * ({alfafield colour}, written by the shop in a product's description or in an article). Only a field shown as a
 * specification (informational) answers; each value is its name in the page's language, in the order the product
 * lists its specification values.
 *
 * The product whose page is drawn answers from what its page already read (ItemFieldsHelper's request cache), so its
 * values cost nothing and read exactly as its specifications do. Every other product is read with the others a text
 * names: one statement for all the products and field names this request has not answered yet, never one per product
 * or per field. It answers only for a product the visitor may open: published, inside its publish window and allowed
 * by {@see CatalogAccessPolicy}, as the product page decides it. A value's name is its name in the page's language,
 * else in the shop's default language, as every name is read ({@see MultilingualHelper::addMultilingualJoinToQuery()}),
 * else its number.
 *
 * The caller bounds how many products it asks for at once: the content plugin asks for the products of one text.
 *
 * @since  2.3.0
 */
final class SpecificationValues
{
    /**
     * The answers of this request, by "product id|field name" (the name in lower case): the value names, [] when the
     * product carries none for the field or may not be opened.
     *
     * @var array<string, list<string>>
     *
     * @since  2.3.0
     */
    private static array $answered = [];

    /**
     * The value names of the fields named, for each product asked: product id => field name (lower case) => the
     * names, in the product's order. A product, or a field of a product, with nothing to show is absent: a product the
     * visitor may not open, a product that does not exist, a field no product carries, a field that is not a
     * specification.
     *
     * @param int[] $itemIds The products.
     * @param string[] $fieldNames The fields' machine names, compared without regard to letter case.
     * @param int $pageItemId The product whose page is drawn, answered from its page's own read; 0 when there is none.
     *
     * @return array<int, array<string, list<string>>>
     *
     * @since  2.3.0
     */
    public static function of(array $itemIds, array $fieldNames, int $pageItemId = 0): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));
        $fieldNames = array_values(array_unique(array_filter(
            array_map(static fn (mixed $name): string => mb_strtolower(trim((string) $name)), $fieldNames),
            static fn (string $name): bool => $name !== '',
        )));

        if ($itemIds === [] || $fieldNames === [] || MaintenanceState::active()) {
            return [];
        }

        if ($pageItemId > 0 && \in_array($pageItemId, $itemIds, true)) {
            self::answerPage(itemId: $pageItemId, fieldNames: $fieldNames);
        }

        $pending = [];

        foreach ($itemIds as $itemId) {
            foreach ($fieldNames as $name) {
                if (!isset(self::$answered[$itemId . '|' . $name])) {
                    $pending[$itemId][$name] = true;
                }
            }
        }

        if ($pending !== []) {
            self::read(pending: $pending);
        }

        $out = [];

        foreach ($itemIds as $itemId) {
            foreach ($fieldNames as $name) {
                $names = self::$answered[$itemId . '|' . $name] ?? [];

                if ($names !== []) {
                    $out[$itemId][$name] = $names;
                }
            }
        }

        return $out;
    }

    /**
     * Forget what this request answered: after a product's specifications changed in the same request, and between the
     * runs of a test.
     *
     * @since  2.3.0
     */
    public static function forget(): void
    {
        self::$answered = [];
    }

    /**
     * Answer the fields named for the product whose page is drawn, from what its page read: its fields and the
     * specification values it carries, with their names, in its order.
     *
     * @param int $itemId The product.
     * @param list<string> $fieldNames The names, lower case.
     *
     * @since  2.3.0
     */
    private static function answerPage(int $itemId, array $fieldNames): void
    {
        $data = ItemFieldsHelper::getDataForItem(itemId: $itemId);
        $byName = [];

        foreach ((array) ($data->fields ?? []) as $field) {
            if (!empty($field->informational)) {
                $byName[mb_strtolower((string) ($field->field_name ?? ''))] = (int) $field->id;
            }
        }

        foreach ($fieldNames as $name) {
            $fieldId = $byName[$name] ?? 0;
            $names = [];

            foreach ((array) ($data->informational ?? []) as $value) {
                if ($fieldId > 0 && (int) ($value->item_field_id ?? 0) === $fieldId) {
                    $names[] = (string) ($value->display_name ?? '');
                }
            }

            self::$answered[$itemId . '|' . $name] = $names;
        }
    }

    /**
     * Read the pairs not answered yet, in one statement: every product and every field name asked, for the products
     * the visitor may open. Every pair asked is answered afterwards, [] where nothing came back, so it is never read
     * again in this request.
     *
     * @param array<int, array<string, true>> $pending Product id => field name (lower case) => true.
     *
     * @since  2.3.0
     */
    private static function read(array $pending): void
    {
        $itemIds = array_keys($pending);
        $names = [];

        foreach ($pending as $byName) {
            $names += $byName;
        }

        /** @var DatabaseInterface $db */
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $now = $db->quote(ActiveDateCondition::now());

        $query = $db->getQuery(true)
            ->select([$db->quoteName('iv.item_id'), $db->quoteName('iv.value_id'), $db->quoteName('f.field_name')])
            ->from($db->quoteName('#__alfa_item_info_values', 'iv'))
            ->join('INNER', $db->quoteName('#__alfa_item_field_values', 'v'), $db->quoteName('v.id') . ' = ' . $db->quoteName('iv.value_id'))
            ->join('INNER', $db->quoteName('#__alfa_item_fields', 'f'), $db->quoteName('f.id') . ' = ' . $db->quoteName('v.item_field_id'))
            ->join('INNER', $db->quoteName('#__alfa_items', 'a'), $db->quoteName('a.id') . ' = ' . $db->quoteName('iv.item_id'))
            ->whereIn($db->quoteName('iv.item_id'), $itemIds)
            ->whereIn($db->quoteName('f.field_name'), array_map('strval', array_keys($names)), ParameterType::STRING)
            ->where($db->quoteName('f.informational') . ' = 1')
            // The product page's own rule: published and inside its publish window, by the shared UTC clock.
            ->where($db->quoteName('a.state') . ' = 1')
            ->where('(' . $db->quoteName('a.publish_up') . ' IS NULL OR ' . $db->quoteName('a.publish_up') . ' <= ' . $now . ')')
            ->where('(' . $db->quoteName('a.publish_down') . ' IS NULL OR ' . $db->quoteName('a.publish_down') . ' >= ' . $now . ')')
            ->order($db->quoteName('iv.item_id') . ' ASC, ' . $db->quoteName('iv.ordering') . ' ASC, ' . $db->quoteName('iv.value_id') . ' ASC');

        (new CatalogAccessPolicy())->applyToItems(query: $query, alias: 'a');

        // The value's name in the page's language, else in the default language, in the same statement.
        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'v',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_item_field_values',
            langPrimaryColumn: 'id_item_field_value',
            fields:            ['name'],
        );

        $found = [];

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $name = mb_strtolower((string) $row->field_name);
            $text = trim((string) ($row->name ?? ''));
            $found[(int) $row->item_id][$name][] = $text !== '' ? $text : '#' . (int) $row->value_id;
        }

        foreach ($pending as $itemId => $byName) {
            foreach (array_keys($byName) as $name) {
                self::$answered[$itemId . '|' . $name] = $found[$itemId][$name] ?? [];
            }
        }
    }
}
