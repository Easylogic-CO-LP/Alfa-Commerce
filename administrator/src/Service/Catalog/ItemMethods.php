<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use RuntimeException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The shipping and payment methods a product, or one of its combinations, is shipped and paid with.
 *
 * THE ONE READER OF A UNIT'S OWN METHOD LISTS, one base for both kinds ({@see MethodKind}): #__alfa_items_shipments and
 * #__alfa_items_payments, the same key, the same rows and the same meaning of 0. A product with no row of a kind takes
 * every method of it the shop offers; one with rows takes those only. A combination with no row takes its product's;
 * one with the wildcard row (method 0) takes every method, whatever its product says; one with method rows takes those
 * only. The method lists (AlfaHelper::getFilteredMethods()) and the reasons the checkout and the order builder show
 * (CartMethods) ask this, so a method is never offered by one and refused by another.
 *
 * A cart is offered the methods every line allows: a line's list is its variant's own when the variant has one, else
 * its product's, and a line with no list allows every method.
 *
 * @since  2.3.0
 */
final class ItemMethods
{
    /**
     * The form's choices: every method, the chosen methods only, and (a combination) as the product.
     *
     * @since  2.3.0
     */
    public const ALL = 'all';
    public const ONLY = 'only';
    public const AS_PRODUCT = 'inherit';

    /**
     * The wildcard row of a combination: every method, whatever the product says.
     *
     * @since  2.3.0
     */
    public const EVERY_METHOD = 0;

    /**
     * The kinds of list the product list filters by, and the counts are made of: a list that names some of the
     * methods asked about; one that names some of them and no other; one that holds no published method; one that
     * names some of them and holds no published method besides them, so it would hold none once they are unpublished
     * (what a change of their state is warned of before it is made).
     *
     * The third is not the absence of a list. A product with no row has no restriction and takes every method; a
     * product whose rows name nothing usable has a restriction and takes none until one of its methods is published or
     * it is given another. Nothing here, and no reader, reads the second as the first.
     *
     * @since  2.3.0
     */
    public const LIST_ANY = '';
    public const LIST_ONLY = 'only';
    public const LIST_NONE = 'none';
    public const LIST_LEAVING = 'leaving';

    /**
     * The lists of one kind of a set of products, read in one query, by product id: the product's own method ids ([]
     * for every method) and, by combination id, each combination's own rows (absent for a combination with none).
     *
     * @param DatabaseInterface $db The database.
     * @param MethodKind $kind The kind of method.
     * @param int[] $itemIds The products.
     *
     * @return array<int, object{item: int[], combinations: array<int, int[]>}>
     *
     * @since  2.3.0
     */
    public static function forItems(DatabaseInterface $db, MethodKind $kind, array $itemIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['item_id', 'combination_id', $kind->listColumn()], ['item_id', 'combination_id', 'method_id']))
                ->from($db->quoteName($kind->listTable()))
                ->whereIn($db->quoteName('item_id'), $ids)
                ->order($db->quoteName(['item_id', 'combination_id', $kind->listColumn()])),
        )->loadObjectList() ?: [];

        $scopes = [];

        foreach ($rows as $row) {
            $itemId = (int) $row->item_id;
            $scopes[$itemId] ??= (object) ['item' => [], 'combinations' => []];

            if ((int) $row->combination_id === 0) {
                $scopes[$itemId]->item[] = (int) $row->method_id;
            } else {
                $scopes[$itemId]->combinations[(int) $row->combination_id][] = (int) $row->method_id;
            }
        }

        return $scopes;
    }

    /**
     * The lists of one kind of an order's lines, by line id, for what names them (a parcel): each line's unit's method
     * ids, under the kind's list name (its variant's own list before its product's, [] for every method), and its name
     * in this request's language, so the order is judged as the cart was ({@see self::refused()}). For shipping, the
     * lines of products that are shipped only (a virtual product's line is never in a parcel's judgement). Lines of
     * another order are none.
     *
     * @param DatabaseInterface $db The database.
     * @param MethodKind $kind The kind of method.
     * @param int $orderId The order.
     * @param int[] $orderLineIds The order's lines (#__alfa_order_items.id).
     *
     * @return array<int, array<string, int[]|string>>
     *
     * @since  2.3.0
     */
    public static function ofOrderLines(DatabaseInterface $db, MethodKind $kind, int $orderId, array $orderLineIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $orderLineIds), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['oi.id', 'oi.id_item', 'oi.id_combination', 'oi.name']))
                ->from($db->quoteName('#__alfa_order_items', 'oi'))
                ->join('INNER', $db->quoteName('#__alfa_items', 'i') . ' ON i.id = oi.id_item' . ($kind === MethodKind::Shipment ? ' AND i.is_virtual = 0' : ''))
                ->whereIn($db->quoteName('oi.id'), $ids)
                ->where($db->quoteName('oi.id_order') . ' = :orderId')
                ->bind(':orderId', $orderId, ParameterType::INTEGER)
                ->order($db->quoteName('oi.id')),
        )->loadObjectList() ?: [];
        $scopes = self::forItems($db, $kind, array_map(static fn (object $row): int => (int) $row->id_item, $rows));
        $lines = [];

        foreach ($rows as $row) {
            $combinationId = $row->id_combination === null ? null : (int) $row->id_combination;
            $lines[(int) $row->id] = [
                $kind->listName() => self::allowed($scopes[(int) $row->id_item] ?? null, $combinationId),
                // The order froze its line's name as a map of languages: read in this request's language.
                'name' => MultilingualHelper::resolveLangMap((string) $row->name),
            ];
        }

        return $lines;
    }

    /**
     * The methods a unit takes: the combination's own list when it has one (its wildcard row means every method), else
     * the product's. [] means every method.
     *
     * @param object|null $scope The product's lists of a kind ({@see self::forItems()}), null for a product with none.
     * @param int|null $combinationId The combination the unit is, null or 0 for the product itself.
     *
     * @return int[]
     *
     * @since  2.3.0
     */
    public static function allowed(?object $scope, ?int $combinationId): array
    {
        if ($scope === null) {
            return [];
        }

        if ($combinationId !== null && $combinationId > 0 && isset($scope->combinations[$combinationId])) {
            $own = array_map('intval', (array) $scope->combinations[$combinationId]);

            return \in_array(self::EVERY_METHOD, $own, true) ? [] : $own;
        }

        return array_map('intval', (array) ($scope->item ?? []));
    }

    /**
     * The lines a method of a kind is not for: those whose list of the kind leaves it out. A line with no list allows
     * every method.
     *
     * @param MethodKind $kind The kind of method.
     * @param int $methodId The method.
     * @param array<int|string, array> $lines The lines, each with its unit's allowed method ids under the kind's list
     *                                        name (shipments, payments) and whatever else the caller keeps on it.
     *
     * @return array<int|string, array> The refused lines, their keys kept.
     *
     * @since  2.3.0
     */
    public static function refused(MethodKind $kind, int $methodId, array $lines): array
    {
        $refused = [];

        foreach ($lines as $key => $line) {
            $allowed = array_map('intval', (array) ($line[$kind->listName()] ?? []));

            if ($allowed !== [] && !\in_array($methodId, $allowed, true)) {
                $refused[$key] = $line;
            }
        }

        return $refused;
    }

    /**
     * The lines that restrict their methods of a kind at all, their keys kept.
     *
     * @param MethodKind $kind The kind of method.
     * @param array<int|string, array> $lines The lines.
     *
     * @return array<int|string, array>
     *
     * @since  2.3.0
     */
    public static function restricting(MethodKind $kind, array $lines): array
    {
        return array_filter($lines, static fn (array $line): bool => (array) ($line[$kind->listName()] ?? []) !== []);
    }

    /**
     * The choice a product's stored list answers on its form.
     *
     * @param int[] $stored The product's method ids, [] for every method.
     *
     * @since  2.3.0
     */
    public static function productChoice(array $stored): string
    {
        return $stored === [] ? self::ALL : self::ONLY;
    }

    /**
     * The choice a combination's stored rows answer in the variant window.
     *
     * @param int[]|null $stored The combination's rows, null for none.
     *
     * @since  2.3.0
     */
    public static function combinationChoice(?array $stored): string
    {
        if ($stored === null || $stored === []) {
            return self::AS_PRODUCT;
        }

        return \in_array(self::EVERY_METHOD, array_map('intval', $stored), true) ? self::ALL : self::ONLY;
    }

    /**
     * Why a posted choice is not saved, or null when it is: the chosen methods only, with no method chosen, or with a
     * method the form does not offer ({@see self::notOffered()}). Limiting a product to nothing is not a way to say
     * every method, which has its own choice, so the save is refused and says which of the two to choose; a method the
     * form does not offer is named with its state.
     *
     * @param DatabaseInterface $db The database.
     * @param MethodKind $kind The kind of method.
     * @param string $choice ALL, ONLY or AS_PRODUCT.
     * @param mixed $ids The chosen method ids, as posted.
     * @param int[] $held The methods the unit's list holds now, [] for none.
     *
     * @since  2.3.0
     */
    public static function choiceRefusal(DatabaseInterface $db, MethodKind $kind, string $choice, mixed $ids, array $held): ?string
    {
        if ($choice !== self::ONLY) {
            return null;
        }

        $chosen = self::methodIds(\is_array($ids) ? $ids : []);

        if ($chosen === []) {
            return Text::_($kind->textKey('COM_ALFA_ITEM_{KINDS}_ONLY_NEEDS_METHOD'));
        }

        $refused = self::notOffered(db: $db, kind: $kind, methodIds: $chosen, held: $held);

        return $refused === [] ? null : RecordPickerPolicy::refusalOf(
            field: Text::_($kind->textKey('COM_ALFA_FORM_LBL_ITEM_{KINDS}_ONLY')),
            refused: $refused,
            names: array_map(static fn (object $method): string => $method->name, self::methods(db: $db, kind: $kind)),
        );
    }

    /**
     * The methods of a kind a unit's form lists, by the one rule of the record pickers ({@see RecordPickerPolicy}): the
     * published and unpublished methods, and the archived or trashed ones the unit's list holds, by id in the order of
     * their names, each with its name followed by its state in words when it is not published, and its state. A save
     * keeps what the list holds; the operator sees it and may take it off. One statement.
     *
     * @param DatabaseInterface $db The database.
     * @param MethodKind $kind The kind of method.
     * @param int[] $methodIds The methods the list holds.
     *
     * @return array<int, object{id: int, name: string, state: int}>
     *
     * @since  2.3.0
     */
    public static function listed(DatabaseInterface $db, MethodKind $kind, array $methodIds): array
    {
        $held = array_fill_keys(self::methodIds($methodIds), true);
        $listed = [];

        foreach (self::methods(db: $db, kind: $kind) as $id => $method) {
            $reason = RecordPickerPolicy::stateReason(state: $method->state);

            if (RecordPickerPolicy::lists(reason: $reason, held: isset($held[$id]))) {
                $listed[$id] = (object) ['id' => $id, 'name' => RecordPickerPolicy::label(text: $method->name, reason: $reason), 'state' => $method->state];
            }
        }

        return $listed;
    }

    /**
     * Every method of a kind, whatever its state, by id in the order of their names, with its name in the request's
     * language ('#' and its number for one without) and its state. One statement.
     *
     * @param DatabaseInterface $db The database.
     * @param MethodKind $kind The kind of method.
     *
     * @return array<int, object{name: string, state: int}>
     *
     * @since  2.3.0
     */
    private static function methods(DatabaseInterface $db, MethodKind $kind): array
    {
        $query = $db->getQuery(true)
            ->select($db->quoteName(['a.id', 'a.state']))
            ->from($db->quoteName($kind->methodTable(), 'a'))
            ->order($db->quoteName('name') . ' ASC');

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     $kind->methodTable(),
            langPrimaryColumn: $kind->languageKey(),
            fields:            ['name'],
        );

        $methods = [];

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $methods[(int) $row->id] = (object) ['name' => (string) ($row->name ?? '') !== '' ? (string) $row->name : '#' . (int) $row->id, 'state' => (int) $row->state];
        }

        return $methods;
    }

    /**
     * The methods of a list a write names that its form would not offer: an id that is no method of the kind, or an
     * archived or trashed method the unit's list does not hold already ({@see RecordPickerPolicy::offered()}). The
     * forms list the same ({@see self::listed()}); a write that names ids itself, the REST API's, is held to the same
     * choice. One statement; none for an empty list.
     *
     * @param DatabaseInterface $db The database.
     * @param MethodKind $kind The kind of method.
     * @param int[] $methodIds The methods the write names.
     * @param int[] $held The methods the unit's list holds now, [] for none.
     *
     * @return array<int, string> The ids it cannot take, each once, in the order given, with the reason
     *                             (RecordPickerPolicy::MISSING for an id that is no method of the kind).
     *
     * @since  2.3.0
     */
    public static function notOffered(DatabaseInterface $db, MethodKind $kind, array $methodIds, array $held): array
    {
        $ids = self::methodIds($methodIds);

        if ($ids === []) {
            return [];
        }

        $reasons = RecordPickerPolicy::reasonsOf(db: $db, table: $kind->methodTable(), ids: $ids);

        return RecordPickerPolicy::refusedNew(
            posted: $ids,
            stored: self::methodIds($held),
            reasonOf: static fn (int $id): ?string => \array_key_exists($id, $reasons) ? $reasons[$id] : RecordPickerPolicy::MISSING,
        );
    }

    /**
     * The rows a posted choice stores for a unit, or null for none: every method is no row for a product and the
     * wildcard row for a combination; the chosen methods are their rows; as the product is no row. The chosen
     * methods only with none chosen is refused ({@see self::choiceRefusal()}).
     *
     * @param MethodKind $kind The kind of method.
     * @param string $choice ALL, ONLY or AS_PRODUCT.
     * @param mixed $ids The chosen method ids, as posted.
     * @param bool $combination Whether the unit is a combination.
     *
     * @return int[]|null
     *
     * @throws RuntimeException For the chosen methods only with none chosen; nothing is stored.
     *
     * @since  2.3.0
     */
    public static function posted(MethodKind $kind, string $choice, mixed $ids, bool $combination): ?array
    {
        if ($choice === self::ONLY) {
            $chosen = array_values(array_unique(array_filter(
                array_map('intval', \is_array($ids) ? $ids : []),
                static fn (int $id): bool => $id > 0,
            )));

            if ($chosen !== []) {
                return $chosen;
            }

            // "The chosen methods only" with none chosen is not "every method": a restriction that names nothing
            // is never stored as no restriction. The forms ask first (choiceRefusal()); nothing is saved.
            throw new RuntimeException(Text::_($kind->textKey('COM_ALFA_ITEM_{KINDS}_ONLY_NEEDS_METHOD')));
        }

        if ($choice === self::ALL) {
            return $combination ? [self::EVERY_METHOD] : null;
        }

        return null;
    }

    /**
     * Replace the rows of one kind of one unit: the product's (combination 0) or one combination's.
     *
     * @param DatabaseInterface $db The database.
     * @param MethodKind $kind The kind of method.
     * @param int $itemId The product.
     * @param int $combinationId The combination, 0 for the product itself.
     * @param int[]|null $methodIds The rows to hold, null or [] for none.
     *
     * @throws RuntimeException When a method the rows name does not exist; nothing is written.
     *
     * @since  2.3.0
     */
    public static function replace(DatabaseInterface $db, MethodKind $kind, int $itemId, int $combinationId, ?array $methodIds): void
    {
        if ($itemId <= 0) {
            return;
        }

        $rows = array_values(array_unique(array_map('intval', $methodIds ?? [])));
        $methods = self::methodIds($rows);

        // The methods the list will name must exist, read under a shared lock held to the end of the save's
        // transaction, before any row of the list is touched: a delete of one of them locks its row first, so the
        // two never pass each other. A list is never written naming a method that is gone, and never emptied
        // because one went: nothing is saved.
        if ($methods !== []) {
            $existing = array_map('intval', $db->setQuery(
                'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName($kind->methodTable())
                . ' WHERE ' . $db->quoteName('id') . ' IN (' . implode(',', $methods) . ') LOCK IN SHARE MODE',
            )->loadColumn() ?: []);
            $gone = array_values(array_diff($methods, $existing));

            if ($gone !== []) {
                throw new RuntimeException(Text::sprintf($kind->textKey('COM_ALFA_ITEM_{KINDS}_METHOD_GONE'), implode(', ', $gone)));
            }
        }

        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName($kind->listTable()))
                ->where($db->quoteName('item_id') . ' = :itemId')
                ->where($db->quoteName('combination_id') . ' = :combinationId')
                ->bind(':itemId', $itemId, ParameterType::INTEGER)
                ->bind(':combinationId', $combinationId, ParameterType::INTEGER),
        )->execute();

        if ($rows === []) {
            return;
        }

        $query = $db->getQuery(true)
            ->insert($db->quoteName($kind->listTable()))
            ->columns($db->quoteName(['item_id', 'combination_id', $kind->listColumn()]));

        foreach ($rows as $methodId) {
            $query->values(implode(',', [$itemId, $combinationId, $methodId]));
        }

        $db->setQuery($query)->execute();
    }

    /**
     * Remove the rows of deleted products, of every kind, their combinations' included.
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $itemIds The products.
     *
     * @since  2.3.0
     */
    public static function deleteFor(DatabaseInterface $db, array $itemIds): void
    {
        $ids = array_values(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0));

        if ($ids === []) {
            return;
        }

        foreach (MethodKind::cases() as $kind) {
            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->quoteName($kind->listTable()))
                    ->whereIn($db->quoteName('item_id'), $ids),
            )->execute();
        }
    }

    /**
     * Remove the rows of deleted combinations, of every kind.
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $combinationIds The combinations.
     *
     * @since  2.3.0
     */
    public static function forgetCombinations(DatabaseInterface $db, array $combinationIds): void
    {
        $ids = array_values(array_filter(array_map('intval', $combinationIds), static fn (int $id): bool => $id > 0));

        if ($ids === []) {
            return;
        }

        foreach (MethodKind::cases() as $kind) {
            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->quoteName($kind->listTable()))
                    ->whereIn($db->quoteName('combination_id'), $ids),
            )->execute();
        }
    }

    /**
     * The products that name one of some methods of a kind on a list of theirs, the product's own or a variant's.
     *
     * One statement on the list table's method index, whatever the catalogue's size. Read with the rows locked when
     * asked, inside the transaction that then deletes the methods: the rows that name the methods, and the gaps a new
     * one would go in, stay locked until it ends, so a product save that adds or takes away one of the methods waits
     * for the delete, or the delete waits for the save and judges what it committed.
     *
     * @param DatabaseInterface $db The database.
     * @param MethodKind $kind The kind of method.
     * @param int[] $methodIds The methods, taken together.
     * @param bool $lock Whether the rows read are locked for the transaction.
     *
     * @since  2.3.0
     */
    public static function countNaming(DatabaseInterface $db, MethodKind $kind, array $methodIds, bool $lock = false): int
    {
        $ids = self::methodIds($methodIds);

        if ($ids === []) {
            return 0;
        }

        return (int) $db->setQuery(
            'SELECT COUNT(DISTINCT ' . $db->quoteName('d.item_id') . ') FROM ' . $db->quoteName($kind->listTable(), 'd')
            . ' WHERE ' . self::unitSql(db: $db, kind: $kind, methodIds: $ids, list: self::LIST_ANY) . ($lock ? ' FOR UPDATE' : ''),
        )->loadResult();
    }

    /**
     * The products with a list of a kind, the product's own or a variant's, that names some of these methods and no
     * method outside them: the methods are, together, the only ones the list allows. Judged on the whole set at once,
     * so two methods that are each other's only alternative count when both are in it.
     *
     * One statement: the method index finds the rows of the methods, the primary key (item, combination, method)
     * answers whether the same unit holds a row outside them.
     *
     * @param DatabaseInterface $db The database.
     * @param MethodKind $kind The kind of method.
     * @param int[] $methodIds The methods, taken together.
     *
     * @since  2.3.0
     */
    public static function countLimitedTo(DatabaseInterface $db, MethodKind $kind, array $methodIds): int
    {
        $ids = self::methodIds($methodIds);

        if ($ids === []) {
            return 0;
        }

        return (int) $db->setQuery(
            'SELECT COUNT(DISTINCT ' . $db->quoteName('d.item_id') . ') FROM ' . $db->quoteName($kind->listTable(), 'd')
            . ' WHERE ' . self::unitSql(db: $db, kind: $kind, methodIds: $ids, list: self::LIST_ONLY),
        )->loadResult();
    }

    /**
     * The products with a list of a kind that names some of these methods and would hold no published method once they
     * are gone or unpublished (LIST_LEAVING): a restriction that stands with nothing usable on it, so the product
     * cannot be shipped, or paid for, until one of its methods is published or it is given another. Judged on the whole
     * set at once.
     *
     * One statement: the method index finds the rows, the primary keys of the list and of the methods answer the rest.
     *
     * @param DatabaseInterface $db The database.
     * @param MethodKind $kind The kind of method.
     * @param int[] $methodIds The methods leaving, taken together.
     *
     * @since  2.3.0
     */
    public static function countLeftWithoutPublished(DatabaseInterface $db, MethodKind $kind, array $methodIds): int
    {
        $ids = self::methodIds($methodIds);

        if ($ids === []) {
            return 0;
        }

        return (int) $db->setQuery(
            'SELECT COUNT(DISTINCT ' . $db->quoteName('d.item_id') . ') FROM ' . $db->quoteName($kind->listTable(), 'd')
            . ' WHERE ' . self::unitSql(db: $db, kind: $kind, methodIds: $ids, list: self::LIST_NONE, leaving: $ids),
        )->loadResult();
    }

    /**
     * The condition that a product has a list of a kind, its own or a variant's, of one of the kinds the product list
     * filters by: one that names some of the methods given (LIST_ANY), one that names some of them and no other
     * (LIST_ONLY), one that holds no published method (LIST_NONE, among the lists naming the methods when some are
     * given), or one that names some of them and holds no published method besides them (LIST_LEAVING; with no method
     * given, as LIST_NONE). The words the counts above are made of, so a count and the list it links to are the same
     * products.
     *
     * @param DatabaseInterface $db The database.
     * @param MethodKind $kind The kind of method.
     * @param string $itemId The product's id as SQL: a quoted column (a.id).
     * @param int[] $methodIds The methods; none for LIST_NONE alone.
     * @param string $list LIST_ANY, LIST_ONLY, LIST_NONE or LIST_LEAVING.
     *
     * @return string|null A condition, or null when the choice narrows nothing (no method given, and not LIST_NONE
     *                     or LIST_LEAVING).
     *
     * @since  2.3.0
     */
    public static function productSql(DatabaseInterface $db, MethodKind $kind, string $itemId, array $methodIds, string $list): ?string
    {
        $ids = self::methodIds($methodIds);
        $leaving = $list === self::LIST_LEAVING ? $ids : [];
        $list = \in_array($list, [self::LIST_ONLY, self::LIST_NONE], true) ? $list : ($list === self::LIST_LEAVING ? self::LIST_NONE : self::LIST_ANY);

        if ($ids === [] && $list !== self::LIST_NONE) {
            return null;
        }

        return 'EXISTS (SELECT 1 FROM ' . $db->quoteName($kind->listTable(), 'd')
            . ' WHERE ' . $db->quoteName('d.item_id') . ' = ' . $itemId
            . ' AND ' . self::unitSql(db: $db, kind: $kind, methodIds: $ids, list: $list, leaving: $leaving) . ')';
    }

    /**
     * Remove deleted methods of a kind from every product's and combination's list. Called inside the method delete's
     * transaction, after it judged that no list names these methods alone ({@see self::countLimitedTo()}): a list that
     * loses a method here keeps another, so no restricted unit becomes an unrestricted one.
     *
     * @param DatabaseInterface $db The database.
     * @param MethodKind $kind The kind of method.
     * @param int[] $methodIds The deleted methods.
     *
     * @since  2.3.0
     */
    public static function forgetMethods(DatabaseInterface $db, MethodKind $kind, array $methodIds): void
    {
        $ids = self::methodIds($methodIds);

        if ($ids === []) {
            return;
        }

        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName($kind->listTable()))
                ->whereIn($db->quoteName($kind->listColumn()), $ids),
        )->execute();
    }

    /**
     * The condition on one row (alias d) of a kind's list table that its unit's list is of a kind: it names one of the
     * methods; it names one of them and the unit holds no row outside them; or the unit holds no row that is usable
     * now, neither the "every method" row of a combination nor a published method (one of the methods leaving counts
     * as not published).
     *
     * @param DatabaseInterface $db The database.
     * @param MethodKind $kind The kind of method.
     * @param int[] $methodIds The methods, cleaned; none for LIST_NONE alone.
     * @param string $list LIST_ANY, LIST_ONLY or LIST_NONE.
     * @param int[] $leaving For LIST_NONE: published methods about to leave, read as not published.
     *
     * @since  2.3.0
     */
    private static function unitSql(DatabaseInterface $db, MethodKind $kind, array $methodIds, string $list, array $leaving = []): string
    {
        $in = implode(',', $methodIds);
        $method = static fn (string $alias): string => $db->quoteName($alias . '.' . $kind->listColumn());
        $names = $methodIds === [] ? '' : $method('d') . ' IN (' . $in . ')';
        $sameUnit = $db->quoteName('k.item_id') . ' = ' . $db->quoteName('d.item_id')
            . ' AND ' . $db->quoteName('k.combination_id') . ' = ' . $db->quoteName('d.combination_id');
        $rows = $db->quoteName($kind->listTable(), 'k');

        if ($list === self::LIST_ONLY) {
            return $names . ' AND NOT EXISTS (SELECT 1 FROM ' . $rows . ' WHERE ' . $sameUnit
                . ' AND ' . $method('k') . ' NOT IN (' . $in . '))';
        }

        if ($list === self::LIST_NONE) {
            $published = $db->quoteName('m.state') . ' = 1'
                . ($leaving === [] ? '' : ' AND ' . $method('k') . ' NOT IN (' . implode(',', $leaving) . ')');

            return ($names === '' ? '' : $names . ' AND ') . 'NOT EXISTS (SELECT 1 FROM ' . $rows
                . ' LEFT JOIN ' . $db->quoteName($kind->methodTable(), 'm') . ' ON ' . $db->quoteName('m.id') . ' = ' . $method('k')
                . ' WHERE ' . $sameUnit
                . ' AND (' . $method('k') . ' = ' . self::EVERY_METHOD . ' OR (' . $published . ')))';
        }

        return $names;
    }

    /**
     * Method ids as given, cleaned: whole numbers above zero, each once.
     *
     * @param array $methodIds The ids as given.
     *
     * @return int[]
     *
     * @since  2.3.0
     */
    private static function methodIds(array $methodIds): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $methodIds), static fn (int $id): bool => $id > 0)));
    }
}
