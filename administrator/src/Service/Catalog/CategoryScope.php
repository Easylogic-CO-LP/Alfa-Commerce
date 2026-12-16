<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Joomla\Database\DatabaseInterface;

/**
 * THE CATEGORIES A RECORD REACHES PRODUCTS BY, one rule for the page sections and the labels ({@see self::sections()},
 * {@see self::labels()}): the categories it names (a link table, none for no category), whether they reach the
 * categories below them (the record's with_subcategories column), the categories it is not shown in, with those below
 * them (a second link table), and the product's own row that turns the record off for that product alone (a hidden
 * flag on the product's row of the record: a section's row with Hide this section on this product, a label's row with
 * Hide on this product).
 *
 *   a section that names no category  -> every product
 *   a label that names no category    -> no product by its categories: only the products given it one by one
 *
 * Clothes, with the subcategories: a jumper in Clothes > Knitwear is reached. Without them: only the products of
 * Clothes itself. Except Gift cards: a product of Gift cards, or of Gift cards > Digital, is not reached, whatever its
 * other categories.
 *
 * The one judge in PHP is {@see self::refusalOf()}; {@see self::reachSql()} states the same rule as a condition over a
 * product's id, for the lists that filter by it and the Reach. The categories' tree is read once per request
 * (RecordPickerPolicy::categoryTree()), and only when a record needs it.
 *
 * @since  3.0.0
 */
final class CategoryScope
{
    /**
     * The record's column: whether its categories reach the categories below them.
     *
     * @since  3.0.0
     */
    public const SUBCATEGORIES = 'with_subcategories';

    /**
     * The form's and the REST API's field of the categories a record names.
     *
     * @since  3.0.0
     */
    public const FIELD_CATEGORIES = 'categories';

    /**
     * The form's and the REST API's field of the categories a record is not shown in.
     *
     * @since  3.0.0
     */
    public const FIELD_EXCLUDED = 'excluded_categories';

    /**
     * Every category's parent, read once per request; null until a record needs it.
     *
     * @var array<int, int>|null
     * @since  3.0.0
     */
    private static ?array $parents = null;

    /**
     * The scopes made so far, by kind.
     *
     * @var array<string, self>
     * @since  3.0.0
     */
    private static array $made = [];

    /**
     * @param string $table The records' table.
     * @param string $categories The link table of the categories a record names.
     * @param string $excluded The link table of the categories a record is not shown in.
     * @param string $column The record's column in both link tables and in the products' rows.
     * @param bool $everyWhenNone Whether a record that names no category reaches every product.
     * @param string $productRows The table of the products' rows of a record (item_id, the record's column, hidden).
     * @param string $hidden The column of a product's row that turns the record off for that product.
     *
     * @since  3.0.0
     */
    private function __construct(
        public readonly string $table,
        public readonly string $categories,
        public readonly string $excluded,
        public readonly string $column,
        public readonly bool $everyWhenNone,
        public readonly string $productRows,
        public readonly string $hidden,
    ) {
    }

    /**
     * The page sections' categories: a section that names none is on every product, and a product hides one on its
     * Sections tab.
     *
     * @since  3.0.0
     */
    public static function sections(): self
    {
        return self::$made['sections'] ??= new self(
            table: PageSectionRecords::TABLE,
            categories: PageSectionRecords::CATEGORIES,
            excluded: PageSectionRecords::EXCLUDED,
            column: ItemSections::REPLACES,
            everyWhenNone: true,
            productRows: ItemSections::TABLE,
            hidden: ItemSections::HIDDEN,
        );
    }

    /**
     * The labels' categories: a label that names none shows only on the products given it one by one, and a product
     * hides one it gets from its categories on its Labels tab.
     *
     * @since  3.0.0
     */
    public static function labels(): self
    {
        return self::$made['labels'] ??= new self(
            table: '#__alfa_labels',
            categories: '#__alfa_label_categories',
            excluded: '#__alfa_label_excluded_categories',
            column: 'label_id',
            everyWhenNone: false,
            productRows: ItemLabels::TABLE,
            hidden: ItemLabels::HIDDEN,
        );
    }

    /**
     * Whether a record's categories reach a product of these categories ({@see self::refusalOf()}).
     *
     * @param array $record The record (categories, with_subcategories, excluded).
     * @param list<int> $categoryIds The product's categories.
     * @param array<int, int>|null $parents The categories' parents (id => parent id); read when the record needs them
     *                                      and none are given.
     *
     * @since  3.0.0
     */
    public function reaches(array $record, array $categoryIds, ?array $parents = null): bool
    {
        return $this->refusalOf(record: $record, categoryIds: $categoryIds, parents: $parents) === null;
    }

    /**
     * Why a record's categories do not reach a product of these categories, the one judge of {@see self::reaches()}:
     * the categories it is not shown in that hold the product (one of its categories, or one above them), which win
     * whatever it names; else, when it names categories and the product is in none of them (with the subcategories: in
     * none of them nor below one), the categories it names; else, for a kind whose records reach no product without a
     * category, a record that names none: nothing named. Null when the record reaches the product. A section's Try on
     * a product names them.
     *
     * @param array $record The record (categories, with_subcategories, excluded).
     * @param list<int> $categoryIds The product's categories.
     * @param array<int, int>|null $parents The categories' parents (id => parent id); read when the record needs them
     *                                      and none are given.
     *
     * @return array{excluded: list<int>, named: list<int>}|null
     *
     * @since  3.0.0
     */
    public function refusalOf(array $record, array $categoryIds, ?array $parents = null): ?array
    {
        $categoryIds = array_values(array_unique(array_map('intval', $categoryIds)));
        $named = array_values(array_map('intval', (array) ($record['categories'] ?? [])));
        $excluded = array_values(array_map('intval', (array) ($record['excluded'] ?? [])));
        $withSubcategories = !empty($record[self::SUBCATEGORIES]);

        if ($named === [] && !$this->everyWhenNone) {
            return ['excluded' => [], 'named' => []];
        }

        $lineage = [];

        if ($excluded !== [] || ($named !== [] && $withSubcategories)) {
            $lineage = self::withAncestors(categoryIds: $categoryIds, parents: $parents ?? self::parents());
        }

        $holding = array_values(array_intersect($excluded, $lineage));

        if ($holding !== []) {
            return ['excluded' => $holding, 'named' => []];
        }

        if ($named === [] || array_intersect($named, $withSubcategories ? $lineage : $categoryIds) !== []) {
            return null;
        }

        return ['excluded' => [], 'named' => $named];
    }

    /**
     * The condition a product meets when a record of these categories reaches it ({@see self::reaches()}) and the
     * product does not turn it off with its own row, over the product's id: the lists that filter by the record and
     * its Reach. A product's row that keeps the record on (a section's row that replaces it with its own text) keeps
     * the product.
     *
     * @param DatabaseInterface $db The database.
     * @param int $id The record, 0 while it is new (no product can turn it off yet).
     * @param list<int> $categories The categories it names.
     * @param bool $withSubcategories Whether they reach the categories below them.
     * @param list<int> $excluded The categories it is not shown in.
     * @param string $itemId The product's id, quoted (a.id).
     * @param string|null $within A statement that selects the category ids a product's categories are counted among
     *                            (the storefront's: those the visitor sees), or null for every category.
     *
     * @since  3.0.0
     */
    public function reachSql(DatabaseInterface $db, int $id, array $categories, bool $withSubcategories, array $excluded, string $itemId, ?string $within = null): string
    {
        $categories = self::ids($categories);

        if ($categories !== []) {
            return $itemId . ' IN (' . $this->productsSql(db: $db, id: $id, categories: $categories, withSubcategories: $withSubcategories, excluded: $excluded, within: $within) . ')';
        }

        if (!$this->everyWhenNone) {
            return '1 = 0';
        }

        // No category: every product, less those of the categories it is not shown in and those that turn it off.
        $where = [];
        $excluded = self::ids($excluded);

        if ($excluded !== []) {
            $where[] = $itemId . ' NOT IN (' . $this->inCategories(db: $db, alias: 'scope_out', categoryIds: self::withDescendants(categoryIds: $excluded, children: self::children()), within: $within) . ')';
        }

        if ($id > 0) {
            $where[] = $this->notTurnedOff(db: $db, id: $id, itemId: $itemId);
        }

        return $where === [] ? '1 = 1' : '(' . implode(' AND ', $where) . ')';
    }

    /**
     * The statement that selects the products a record that names categories reaches and that do not turn it off, each
     * once: the products of its categories (with the subcategories, of those below them too), less those of the
     * categories it is not shown in. With a tag, each row also carries it as the record's column: the pairs of product
     * and record a list of several records is made of.
     *
     * @param DatabaseInterface $db The database.
     * @param int $id The record, 0 while it is new.
     * @param list<int> $categories The categories it names, at least one.
     * @param bool $withSubcategories Whether they reach the categories below them.
     * @param list<int> $excluded The categories it is not shown in.
     * @param string|null $within A statement that selects the category ids a product's categories are counted among,
     *                            or null for every category.
     * @param int|null $tag The record's id to carry on each row, or null for the products' ids alone.
     *
     * @since  3.0.0
     */
    public function productsSql(DatabaseInterface $db, int $id, array $categories, bool $withSubcategories, array $excluded, ?string $within = null, ?int $tag = null): string
    {
        $categories = self::ids($categories);
        $excluded = self::ids($excluded);
        $children = ($excluded !== [] || $withSubcategories) ? self::children() : [];
        $item = $db->quoteName('scope_in.item_id');
        $sql = $this->inCategories(
            db: $db,
            alias: 'scope_in',
            categoryIds: $withSubcategories ? self::withDescendants(categoryIds: $categories, children: $children) : $categories,
            within: $within,
            tag: $tag,
        );

        if ($excluded !== []) {
            $sql .= ' AND ' . $item . ' NOT IN (' . $this->inCategories(db: $db, alias: 'scope_out', categoryIds: self::withDescendants(categoryIds: $excluded, children: $children), within: $within) . ')';
        }

        if ($id > 0) {
            $sql .= ' AND ' . $this->notTurnedOff(db: $db, id: $id, itemId: $item);
        }

        return $sql;
    }

    /**
     * The products of these categories, each once, under an alias of their own.
     *
     * @param DatabaseInterface $db The database.
     * @param string $alias The alias of the products' categories.
     * @param list<int> $categoryIds The categories, at least one.
     * @param string|null $within The category ids counted, or null for every one.
     * @param int|null $tag The record's id to carry on each row, or null.
     *
     * @since  3.0.0
     */
    private function inCategories(DatabaseInterface $db, string $alias, array $categoryIds, ?string $within, ?int $tag = null): string
    {
        return 'SELECT DISTINCT ' . $db->quoteName($alias . '.item_id')
            . ($tag === null ? '' : ' AS ' . $db->quoteName('item_id') . ', ' . $tag . ' AS ' . $db->quoteName($this->column))
            . ' FROM ' . $db->quoteName('#__alfa_items_categories', $alias)
            . ' WHERE ' . $db->quoteName($alias . '.category_id') . ' IN (' . implode(',', $categoryIds) . ')'
            . ($within === null ? '' : ' AND ' . $db->quoteName($alias . '.category_id') . ' IN (' . $within . ')');
    }

    /**
     * The condition a product meets while its own row does not turn the record off.
     *
     * @param DatabaseInterface $db The database.
     * @param int $id The record.
     * @param string $itemId The product's id, quoted.
     *
     * @since  3.0.0
     */
    private function notTurnedOff(DatabaseInterface $db, int $id, string $itemId): string
    {
        return 'NOT EXISTS (SELECT 1 FROM ' . $db->quoteName($this->productRows, 'scope_off')
            . ' WHERE ' . $db->quoteName('scope_off.item_id') . ' = ' . $itemId
            . ' AND ' . $db->quoteName('scope_off.' . $this->column) . ' = ' . $id
            . ' AND ' . $db->quoteName('scope_off.' . $this->hidden) . ' = 1)';
    }

    /**
     * The categories a record is stored with: those it names and those it is not shown in, and whether the first reach
     * their subcategories. A record that does not exist names none, with the subcategories.
     *
     * @param DatabaseInterface $db The database.
     * @param int $id The record.
     *
     * @return array{categories: list<int>, with_subcategories: bool, excluded: list<int>}
     *
     * @since  3.0.0
     */
    public function storedOne(DatabaseInterface $db, int $id): array
    {
        return $this->stored(db: $db, ids: [$id])[$id] ?? ['categories' => [], self::SUBCATEGORIES => true, 'excluded' => []];
    }

    /**
     * The categories these records are stored with, by id ({@see self::storedOne()}). A record that does not exist is
     * left out. Three statements.
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $ids The records.
     *
     * @return array<int, array{categories: list<int>, with_subcategories: bool, excluded: list<int>}>
     *
     * @since  3.0.0
     */
    public function stored(DatabaseInterface $db, array $ids): array
    {
        $ids = self::ids($ids);

        if ($ids === []) {
            return [];
        }

        $with = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', self::SUBCATEGORIES]))
                ->from($db->quoteName($this->table))
                ->whereIn($db->quoteName('id'), $ids),
        )->loadObjectList() ?: [];
        $links = $this->links(db: $db, ids: $ids);
        $out = [];

        foreach ($with as $row) {
            $id = (int) $row->id;
            $out[$id] = [
                'categories' => $links['categories'][$id] ?? [],
                self::SUBCATEGORIES => (int) $row->{self::SUBCATEGORIES} === 1,
                'excluded' => $links['excluded'][$id] ?? [],
            ];
        }

        return $out;
    }

    /**
     * The rows of both link tables of these records, by record: the categories each names and those it is not shown
     * in. Two statements.
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $ids The records.
     *
     * @return array{categories: array<int, list<int>>, excluded: array<int, list<int>>}
     *
     * @since  3.0.0
     */
    public function links(DatabaseInterface $db, array $ids): array
    {
        $ids = self::ids($ids);
        $out = ['categories' => [], 'excluded' => []];

        if ($ids === []) {
            return $out;
        }

        foreach (['categories' => $this->categories, 'excluded' => $this->excluded] as $list => $table) {
            foreach ($db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName([$this->column, 'category_id']))
                    ->from($db->quoteName($table))
                    ->whereIn($db->quoteName($this->column), $ids),
            )->loadObjectList() ?: [] as $link) {
                $out[$list][(int) $link->{$this->column}][] = (int) $link->category_id;
            }
        }

        return $out;
    }

    /**
     * The categories of both lists a record's form shows: those it names and those it is not shown in.
     *
     * @param int $id The record.
     *
     * @return array{categories: list<int>, excluded_categories: list<int>}
     *
     * @since  3.0.0
     */
    public function formValue(int $id): array
    {
        $out = [];

        foreach ([self::FIELD_CATEGORIES => $this->categories, self::FIELD_EXCLUDED => $this->excluded] as $field => $table) {
            $out[$field] = array_values(array_map('intval', AlfaHelper::getAssocsFromDb($id, $table, $this->column, 'category_id')));
        }

        return $out;
    }

    /**
     * What refuses a save's categories, before anything is written: a NEW category of either list that is not
     * available (archived or trashed, or inside an archived or trashed category); one the record already names is
     * kept.
     *
     * @param int $id The record, 0 for a new one.
     * @param array $data The save's data.
     *
     * @return array{0: string, 1: string}|null The field refused and the sentence, or null.
     *
     * @since  3.0.0
     */
    public function refusalForSave(int $id, array $data): ?array
    {
        foreach ([self::FIELD_CATEGORIES => $this->categories, self::FIELD_EXCLUDED => $this->excluded] as $field => $table) {
            $refusal = RecordPickerPolicy::categoryRefusalForSave(
                recordId:     $id,
                posted:       (array) ($data[$field] ?? []),
                table:        $table,
                recordColumn: $this->column,
            );

            if ($refusal !== null) {
                return [$field, $refusal];
            }
        }

        return null;
    }

    /**
     * Write a record's categories of both lists inside its save's transaction: no row is no category, so an empty
     * choice writes none. A form that chose none posts none; a REST PATCH that leaves a list out is given the stored
     * one.
     *
     * @param int $id The record.
     * @param array $data The save's data.
     *
     * @since  3.0.0
     */
    public function write(int $id, array $data): void
    {
        foreach ([self::FIELD_CATEGORIES => $this->categories, self::FIELD_EXCLUDED => $this->excluded] as $field => $table) {
            AlfaHelper::setAssocsToDb($id, $data[$field] ?? [], $table, $this->column, 'category_id', false);
        }
    }

    /**
     * Delete the categories of both lists of these records, inside their delete's transaction.
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $ids The records.
     *
     * @since  3.0.0
     */
    public function drop(DatabaseInterface $db, array $ids): void
    {
        $ids = self::ids($ids);

        if ($ids === []) {
            return;
        }

        foreach ([$this->categories, $this->excluded] as $table) {
            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->quoteName($table))
                    ->whereIn($db->quoteName($this->column), $ids),
            )->execute();
        }
    }

    /**
     * These categories with every category above them and, with the subcategories, every category below them: the
     * categories whose products, or whose fields, a record of these categories may meet.
     *
     * @param list<int> $categoryIds The categories.
     * @param bool $withSubcategories Whether the categories below them count.
     *
     * @return list<int>
     *
     * @since  3.0.0
     */
    public static function lineage(array $categoryIds, bool $withSubcategories): array
    {
        $categoryIds = self::ids($categoryIds);
        $out = self::withAncestors(categoryIds: $categoryIds, parents: self::parents());

        if ($withSubcategories) {
            $out = array_values(array_unique(array_merge($out, self::withDescendants(categoryIds: $categoryIds, children: self::children()))));
        }

        return $out;
    }

    /**
     * Forget the categories' tree, for a process that changes the categories and reads again.
     *
     * @since  3.0.0
     */
    public static function forget(): void
    {
        self::$parents = null;
    }

    /**
     * Positive ids, each once, in their order.
     *
     * @param array $ids The ids.
     *
     * @return list<int>
     *
     * @since  3.0.0
     */
    private static function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    }

    /**
     * Every category's parent, read once per request ({@see RecordPickerPolicy::categoryTree()}).
     *
     * @return array<int, int>
     *
     * @since  3.0.0
     */
    private static function parents(): array
    {
        return self::$parents ??= array_map(static fn (array $node): int => $node['parent'], RecordPickerPolicy::categoryTree());
    }

    /**
     * Every category's children, from the parents.
     *
     * @return array<int, list<int>>
     *
     * @since  3.0.0
     */
    private static function children(): array
    {
        $children = [];

        foreach (self::parents() as $id => $parent) {
            $children[$parent][] = $id;
        }

        return $children;
    }

    /**
     * These categories and every category above them, each once, a chain that loops ending where it loops.
     *
     * @param list<int> $categoryIds The categories.
     * @param array<int, int> $parents The categories' parents.
     *
     * @return list<int>
     *
     * @since  3.0.0
     */
    private static function withAncestors(array $categoryIds, array $parents): array
    {
        $seen = [];

        foreach ($categoryIds as $id) {
            while ($id > 0 && !isset($seen[$id])) {
                $seen[$id] = true;
                $id = (int) ($parents[$id] ?? 0);
            }
        }

        return array_keys($seen);
    }

    /**
     * These categories and every category below them, each once.
     *
     * @param list<int> $categoryIds The categories.
     * @param array<int, list<int>> $children The categories' children.
     *
     * @return list<int>
     *
     * @since  3.0.0
     */
    private static function withDescendants(array $categoryIds, array $children): array
    {
        $seen = array_fill_keys($categoryIds, true);
        $queue = $categoryIds;

        while ($queue !== []) {
            foreach ($children[array_shift($queue)] ?? [] as $child) {
                if (!isset($seen[$child])) {
                    $seen[$child] = true;
                    $queue[] = $child;
                }
            }
        }

        return array_keys($seen);
    }
}
