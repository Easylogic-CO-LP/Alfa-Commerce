<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Pricing;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RelatedItems;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use LogicException;
use RuntimeException;

/**
 * The entries of a discount rule's Products and Except: products lists. An entry is a unit: a product whole
 * (combination_id null) or one of its variants (a combination of the product). A rule naming a product whole reaches
 * every unit of it; naming a variant, that variant alone. An exception naming a product whole leaves every unit of it
 * out; naming a variant, that variant alone, and the product and its other variants stay. An exception always wins.
 *
 * The one reader and writer of the two lists (#__alfa_discount_items, #__alfa_discount_excluded_items): what the form
 * and the REST API post (parse()), what the rule's save writes (write()) and its form reads back (read()), what the
 * pricing engine's loader learns about each rule and product (restrictions()), the entries one list names that the
 * other covers (covered()), their names for staff (names()), the variants a rule names of each product its Reach list
 * shows (variantsOf()), and what a removed variant leaves behind (forgetCombinations()). The product side of the reach
 * reads the same rows in SQL (RuleReach). A variant either list names is priced apart from its product, so it has a
 * row of its own in the price index (PriceIndexSyncService::ownPriceSql()), and a save or a delete of the rule rewrites
 * its product (productsByVariant()).
 *
 * @since  3.0.0
 */
final class DiscountUnits
{
    /**
     * The products a rule names.
     *
     * @since  3.0.0
     */
    public const ITEMS = '#__alfa_discount_items';

    /**
     * The products a rule never reaches.
     *
     * @since  3.0.0
     */
    public const EXCLUDED = '#__alfa_discount_excluded_items';

    /**
     * The units a value names: a product id names the product whole; a row {item_id, combination_id} names the product
     * whole (combination_id empty, 0 or null) or that variant of it. Rows as the form posts them, ids and objects as
     * the REST API gives them, or a JSON text of either. Each unit once, in the order given; a row naming no product is
     * dropped.
     *
     * @param mixed $value The value.
     *
     * @return list<array{item_id: int, combination_id: int|null}>
     *
     * @since  3.0.0
     */
    public static function parse(mixed $value): array
    {
        if (\is_string($value)) {
            $value = $value === '' ? [] : json_decode($value, true);
        }

        // The form's filter hands the post through a Registry, which turns every keyed array into an object.
        if (\is_object($value)) {
            $value = get_object_vars($value);
        }

        $units = [];

        foreach (\is_array($value) ? $value : [] as $row) {
            if (\is_object($row)) {
                $row = get_object_vars($row);
            }

            $item = \is_array($row) ? ($row['item_id'] ?? 0) : $row;
            $combination = \is_array($row) ? ($row['combination_id'] ?? null) : null;

            if (!is_numeric($item) || (int) $item <= 0) {
                continue;
            }

            $combination = is_numeric($combination) && (int) $combination > 0 ? (int) $combination : null;
            $units[(int) $item . ':' . (int) $combination] = ['item_id' => (int) $item, 'combination_id' => $combination];
        }

        return array_values($units);
    }

    /**
     * A rule's units of one list, in the order they were written.
     *
     * @param DatabaseInterface $db The database.
     * @param string $table ITEMS or EXCLUDED.
     * @param int $discountId The rule.
     *
     * @return list<array{item_id: int, combination_id: int|null}>
     *
     * @since  3.0.0
     */
    public static function read(DatabaseInterface $db, string $table, int $discountId): array
    {
        if ($discountId <= 0) {
            return [];
        }

        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['item_id', 'combination_id']))
                ->from($db->quoteName(self::table(table: $table)))
                ->where($db->quoteName('discount_id') . ' = ' . $discountId)
                ->where($db->quoteName('item_id') . ' > 0')
                ->order($db->quoteName('id') . ' ASC'),
        )->loadAssocList() ?: [];

        return self::parse(value: $rows);
    }

    /**
     * Write a rule's units of one list: the rows it had go, the units given are written, each once.
     *
     * @param DatabaseInterface $db The database.
     * @param string $table ITEMS or EXCLUDED.
     * @param int $discountId The rule.
     * @param list<array{item_id: int, combination_id: int|null}> $units The units.
     *
     * @since  3.0.0
     */
    public static function write(DatabaseInterface $db, string $table, int $discountId, array $units): void
    {
        $table = self::table(table: $table);

        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName($table))
                ->where($db->quoteName('discount_id') . ' = ' . $discountId),
        )->execute();

        $units = self::parse(value: $units);

        if ($units === []) {
            return;
        }

        $values = array_map(
            static fn (array $unit): string => $discountId . ', ' . $unit['item_id'] . ', ' . ($unit['combination_id'] ?? 'NULL'),
            $units,
        );

        $db->setQuery(
            'INSERT INTO ' . $db->quoteName($table) . ' (' . implode(', ', $db->quoteName(['discount_id', 'item_id', 'combination_id'])) . ')'
            . ' VALUES (' . implode('), (', $values) . ')',
        )->execute();
    }

    /**
     * The variant units that are not a current combination of their product: a combination of another product, an
     * archived one, or one that does not exist.
     *
     * @param DatabaseInterface $db The database.
     * @param list<array{item_id: int, combination_id: int|null}> $units The units.
     *
     * @return list<array{item_id: int, combination_id: int}>
     *
     * @since  3.0.0
     */
    public static function strangers(DatabaseInterface $db, array $units): array
    {
        $variants = array_values(array_filter(self::parse(value: $units), static fn (array $unit): bool => $unit['combination_id'] !== null));

        if ($variants === []) {
            return [];
        }

        $current = [];

        foreach ($db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'item_id']))
                ->from($db->quoteName('#__alfa_item_combinations'))
                ->whereIn($db->quoteName('id'), array_map(static fn (array $unit): int => (int) $unit['combination_id'], $variants))
                ->where(CombinationState::currentSql(column: $db->quoteName('state'))),
        )->loadObjectList() ?: [] as $row) {
            $current[(int) $row->id] = (int) $row->item_id;
        }

        return array_values(array_filter($variants, static fn (array $unit): bool => ($current[(int) $unit['combination_id']] ?? 0) !== $unit['item_id']));
    }

    /**
     * What each rule names of each product, for the pricing engine's loader: the variants it alone reaches (null when it
     * names the product whole, names no product, or names every product), and the variants it leaves out.
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $ruleIds The rules.
     * @param int[] $itemIds The products.
     *
     * @return array<int, array<int, array{only: list<int>|null, except: list<int>}>> By rule, then by product; a pair
     *                                                                                not given names no variant.
     *
     * @since  3.0.0
     */
    public static function restrictions(DatabaseInterface $db, array $ruleIds, array $itemIds): array
    {
        $ruleIds = array_values(array_unique(array_filter(array_map('intval', $ruleIds), static fn (int $id): bool => $id > 0)));
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));

        if ($ruleIds === [] || $itemIds === []) {
            return [];
        }

        $rowsOf = static fn (string $table, bool $variantsOnly): array => $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['discount_id', 'item_id', 'combination_id']))
                ->from($db->quoteName($table))
                ->whereIn($db->quoteName('discount_id'), $ruleIds)
                ->whereIn($db->quoteName('item_id'), $itemIds)
                ->where($variantsOnly ? $db->quoteName('combination_id') . ' IS NOT NULL' : '1 = 1'),
        )->loadObjectList() ?: [];

        $whole = [];
        $only = [];
        $except = [];

        foreach ($rowsOf(self::ITEMS, false) as $row) {
            if ($row->combination_id === null) {
                $whole[(int) $row->discount_id][(int) $row->item_id] = true;
            } else {
                $only[(int) $row->discount_id][(int) $row->item_id][] = (int) $row->combination_id;
            }
        }

        foreach ($rowsOf(self::EXCLUDED, true) as $row) {
            $except[(int) $row->discount_id][(int) $row->item_id][] = (int) $row->combination_id;
        }

        $out = [];

        foreach ([$only, $except] as $map) {
            foreach ($map as $ruleId => $items) {
                foreach (array_keys($items) as $itemId) {
                    $out[$ruleId][$itemId] = [
                        'only' => isset($whole[$ruleId][$itemId]) ? null : ($only[$ruleId][$itemId] ?? null),
                        'except' => $except[$ruleId][$itemId] ?? [],
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * The products a rule's lists name by one of their variants, each once: their units in the price index follow the
     * lists, so a save or a delete of the rule rewrites them, whether the rule reaches them or not.
     *
     * @param DatabaseInterface $db The database.
     * @param int $discountId The rule.
     *
     * @return list<int>
     *
     * @since  3.0.0
     */
    public static function productsByVariant(DatabaseInterface $db, int $discountId): array
    {
        if ($discountId <= 0) {
            return [];
        }

        $ids = [];

        foreach ([self::ITEMS, self::EXCLUDED] as $table) {
            $ids = array_merge($ids, array_map('intval', $db->setQuery(
                $db->getQuery(true)
                    ->select('DISTINCT ' . $db->quoteName('item_id'))
                    ->from($db->quoteName($table))
                    ->where($db->quoteName('discount_id') . ' = ' . $discountId)
                    ->where($db->quoteName('combination_id') . ' IS NOT NULL'),
            )->loadColumn() ?: []));
        }

        return array_values(array_unique($ids));
    }

    /**
     * The rules that name each of some variants, under Products and under Except: products: beside its own price rows
     * and its switch, what prices a variant apart from its product (PriceIndexSyncService::ownPriceSql()).
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $combinationIds The variants.
     *
     * @return array<int, array{items: list<int>, excluded: list<int>}> By variant id, the rules in id order; a variant
     *                                                                  no rule names has no entry.
     *
     * @since  3.0.0
     */
    public static function rulesNaming(DatabaseInterface $db, array $combinationIds): array
    {
        $combinationIds = array_values(array_unique(array_filter(array_map('intval', $combinationIds), static fn (int $id): bool => $id > 0)));
        $out = [];

        if ($combinationIds === []) {
            return $out;
        }

        foreach (['items' => self::ITEMS, 'excluded' => self::EXCLUDED] as $list => $table) {
            foreach ($db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['combination_id', 'discount_id']))
                    ->from($db->quoteName($table))
                    ->whereIn($db->quoteName('combination_id'), $combinationIds)
                    ->order($db->quoteName('combination_id') . ' ASC, ' . $db->quoteName('discount_id') . ' ASC'),
            )->loadObjectList() ?: [] as $row) {
                $out[(int) $row->combination_id] ??= ['items' => [], 'excluded' => []];
                $out[(int) $row->combination_id][$list][] = (int) $row->discount_id;
            }
        }

        return $out;
    }

    /**
     * Whether a rule's entry for a product takes in one of its units: a rule row of the pricing engine carries the
     * entry as unit_only (null: every unit) and unit_except.
     *
     * @param object $rule A rule row as the loader returns it.
     * @param int $combinationId The unit: a combination, or 0 for the product itself.
     *
     * @since  3.0.0
     */
    public static function reaches(object $rule, int $combinationId): bool
    {
        $only = $rule->unit_only ?? null;

        if (\is_array($only) && !\in_array($combinationId, $only, true)) {
            return false;
        }

        return !\in_array($combinationId, (array) ($rule->unit_except ?? []), true);
    }

    /**
     * The units of one list that the other covers, the exception winning: a unit both lists name, and a variant of a
     * product the exceptions name whole. A product named whole beside an exception of one of its variants is not
     * covered: the exception leaves that variant out and the rule keeps the rest.
     *
     * @param list<array{item_id: int, combination_id: int|null}> $included The rule's products.
     * @param list<array{item_id: int, combination_id: int|null}> $excluded Its exceptions.
     *
     * @return list<array{item_id: int, combination_id: int|null}>
     *
     * @since  3.0.0
     */
    public static function covered(array $included, array $excluded): array
    {
        $out = [];
        $keys = [];

        foreach (self::parse(value: $excluded) as $unit) {
            $keys[$unit['item_id'] . ':' . (int) $unit['combination_id']] = true;
        }

        foreach (self::parse(value: $included) as $unit) {
            if (isset($keys[$unit['item_id'] . ':' . (int) $unit['combination_id']]) || isset($keys[$unit['item_id'] . ':0'])) {
                $out[] = $unit;
            }
        }

        return $out;
    }

    /**
     * The units' names for staff, escaped for markup: the product's name in the administrator's language, else the
     * shop's default language, else its id; a variant follows its product's name with its label (its values' names).
     *
     * @param DatabaseInterface $db The database.
     * @param list<array{item_id: int, combination_id: int|null}> $units The units.
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    public static function names(DatabaseInterface $db, array $units): array
    {
        $units = self::parse(value: $units);

        if ($units === []) {
            return [];
        }

        $itemIds = array_values(array_unique(array_map(static fn (array $unit): int => $unit['item_id'], $units)));
        $query = $db->getQuery(true)
            ->select($db->quoteName('a.id'))
            ->from($db->quoteName('#__alfa_items', 'a'))
            ->whereIn($db->quoteName('a.id'), $itemIds);
        MultilingualHelper::addMultilingualJoinToQuery(query: $query, mainAlias: 'a', mainPrimaryColumn: 'id', langTableBase: '#__alfa_items', langPrimaryColumn: 'id_item', fields: ['name']);
        $products = KeyedColumn::read(db: $db, query: $query, key: 'id', column: 'name');

        return array_map(static function (array $unit) use ($db, $products): string {
            $name = trim((string) ($products[$unit['item_id']] ?? '')) !== '' ? (string) $products[$unit['item_id']] : '#' . $unit['item_id'];

            if ($unit['combination_id'] !== null) {
                $name = Text::sprintf('COM_ALFA_DISCOUNT_UNIT_VARIANT', $name, self::label(db: $db, itemId: $unit['item_id'], combinationId: $unit['combination_id']));
            }

            return htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        }, $units);
    }

    /**
     * The variants a rule names of each of some products, by their labels: the ones it alone reaches, and the ones it
     * leaves out. A product the rule names whole, or names no variant of, has no entry.
     *
     * @param DatabaseInterface $db The database.
     * @param int $discountId The rule.
     * @param int[] $itemIds The products.
     *
     * @return array<int, array{only: list<string>, except: list<string>}>
     *
     * @since  3.0.0
     */
    public static function variantsOf(DatabaseInterface $db, int $discountId, array $itemIds): array
    {
        $out = [];

        foreach (self::restrictions(db: $db, ruleIds: [$discountId], itemIds: $itemIds)[$discountId] ?? [] as $itemId => $entry) {
            $labels = static fn (array $ids): array => array_map(static fn (int $id): string => self::label(db: $db, itemId: (int) $itemId, combinationId: $id), $ids);
            $out[(int) $itemId] = ['only' => $labels($entry['only'] ?? []), 'except' => $labels($entry['except'])];
        }

        return $out;
    }

    /**
     * The rows that name combinations a product no longer has (deleted, or archived for their order history) go with
     * them, from both lists. A rule whose Products list would be left with nothing would reach every product its other
     * parts take in: such a removal is refused, naming the rules. Run inside the transaction that removes the
     * combinations, before it commits; the rows read stay locked until it ends.
     *
     * @param DatabaseDriver $db The connection the removal runs on.
     * @param int[] $combinationIds The combinations removed.
     *
     * @throws RuntimeException When a rule would be left naming no product; nothing is written.
     * @throws LogicException When no transaction is open.
     *
     * @since  3.0.0
     */
    public static function forgetCombinations(DatabaseDriver $db, array $combinationIds): void
    {
        $combinationIds = array_values(array_unique(array_filter(array_map('intval', $combinationIds), static fn (int $id): bool => $id > 0)));

        if ($combinationIds === []) {
            return;
        }

        if (!TransactionState::isOpen($db)) {
            throw new LogicException('The rows of removed combinations must be read inside the transaction that removes them.');
        }

        $list = implode(',', $combinationIds);
        $ruleIds = array_values(array_unique(array_map('intval', $db->setQuery(
            'SELECT ' . $db->quoteName('discount_id') . ' FROM ' . $db->quoteName(self::ITEMS)
            . ' WHERE ' . $db->quoteName('combination_id') . ' IN (' . $list . ') FOR UPDATE',
        )->loadColumn() ?: [])));

        if ($ruleIds !== []) {
            // A rule keeps its products while one of its rows names something else: a whole product, another
            // variant, or the every-product row 0.
            $kept = array_flip(array_map('intval', $db->setQuery(
                'SELECT ' . $db->quoteName('discount_id') . ' FROM ' . $db->quoteName(self::ITEMS)
                . ' WHERE ' . $db->quoteName('discount_id') . ' IN (' . implode(',', $ruleIds) . ')'
                . ' AND (' . $db->quoteName('combination_id') . ' IS NULL OR ' . $db->quoteName('combination_id') . ' NOT IN (' . $list . ')) FOR UPDATE',
            )->loadColumn() ?: []));
            $emptied = array_values(array_filter($ruleIds, static fn (int $id): bool => !isset($kept[$id])));

            if ($emptied !== []) {
                throw new RuntimeException(Text::sprintf('COM_ALFA_DISCOUNT_UNIT_LAST_VARIANT', StaffWords::few(self::ruleNames(db: $db, ruleIds: $emptied))));
            }
        }

        foreach ([self::ITEMS, self::EXCLUDED] as $table) {
            $db->setQuery(
                'DELETE FROM ' . $db->quoteName($table) . ' WHERE ' . $db->quoteName('combination_id') . ' IN (' . $list . ')',
            )->execute();
        }
    }

    /**
     * A variant's label: the names of its values as its product's variants grid shows them, else its id.
     *
     * @param DatabaseInterface $db The database.
     * @param int $itemId The product.
     * @param int $combinationId The variant.
     *
     * @since  3.0.0
     */
    public static function label(DatabaseInterface $db, int $itemId, int $combinationId): string
    {
        foreach (RelatedItems::choices(db: $db, itemId: $itemId)['combinations'] as $combination) {
            if ((int) $combination['id'] === $combinationId && (string) $combination['label'] !== '') {
                return (string) $combination['label'];
            }
        }

        return '#' . $combinationId;
    }

    /**
     * Rules' names in the administrator's language, else the shop's default language, else their ids, escaped.
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $ruleIds The rules.
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    private static function ruleNames(DatabaseInterface $db, array $ruleIds): array
    {
        $query = $db->getQuery(true)
            ->select($db->quoteName('d.id'))
            ->from($db->quoteName('#__alfa_discounts', 'd'))
            ->whereIn($db->quoteName('d.id'), $ruleIds);
        MultilingualHelper::addMultilingualJoinToQuery(query: $query, mainAlias: 'd', mainPrimaryColumn: 'id', langTableBase: '#__alfa_discounts', langPrimaryColumn: 'id_discount', fields: ['name']);
        $names = KeyedColumn::read(db: $db, query: $query, key: 'id', column: 'name');

        return array_map(
            static fn (int $id): string => htmlspecialchars(trim((string) ($names[$id] ?? '')) !== '' ? (string) $names[$id] : '#' . $id, ENT_QUOTES, 'UTF-8'),
            $ruleIds,
        );
    }

    /**
     * One of the two tables; anything else is refused.
     *
     * @param string $table ITEMS or EXCLUDED.
     *
     * @throws LogicException For another table.
     *
     * @since  3.0.0
     */
    private static function table(string $table): string
    {
        return \in_array($table, [self::ITEMS, self::EXCLUDED], true) ? $table : throw new LogicException('Not a list of discount units: ' . $table);
    }
}
