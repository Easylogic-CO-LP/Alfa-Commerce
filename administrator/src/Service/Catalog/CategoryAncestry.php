<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * A category's place in the tree, as the REST API publishes it: its ancestors from the root down and its level.
 *
 * Categories are an adjacency list (parent_id, no nested set and no path column), so the chains are walked in PHP
 * from one read of every category per request and language, kept for the request: a page of fifty categories, or a
 * product in ten of them, costs one statement, never one per row.
 *
 * ancestors  the categories above it, from the top-level one down to its parent, each {id, name, alias, state} with
 *            the name and alias in the request's content language. Every ancestor is listed whatever its state
 *            (1 published, 0 unpublished, 2 archived, -2 trashed), so the chain is honest and a client can tell a
 *            category under an unpublished parent. A chain that reaches a parent that no longer exists, or loops,
 *            stops there.
 * level      1 for a top-level category (parent_id 0), its children 2, and so on: the number of its ancestors plus one.
 *
 * For the storefront catalogue an ancestor the visitor may not see is listed by its id and state only, its name and
 * alias null: a restricted category is never named to someone it is restricted from (CatalogAccessPolicy).
 *
 * The storefront's own reads come from the same two reads: the categories a page shows the visitor, each with the
 * categories above it ({@see self::shown()}), the ones shown inside a category, in the tree's order
 * ({@see self::shownChildren()}), whether a category's own page opens ({@see self::pageOpens()}), by the one rule
 * the cards are shown by, which categories open and which do not, for the products they hide
 * ({@see self::reach()}, read by CatalogAccessPolicy), and the category a product's link goes through
 * ({@see self::linkCategory()}).
 *
 * @since  2.3.0
 */
final class CategoryAncestry
{
    /**
     * Every category of this request, by language: id => [parent_id, state, name, alias, ordering].
     *
     * @var array<string, array<int, array{0: int, 1: int, 2: string, 3: string, 4: int}>>
     *
     * @since  2.3.0
     */
    private static array $categories = [];

    /**
     * The categories the storefront's visitor may see, by language and visitor: id => true.
     *
     * @var array<string, array<int, true>>
     *
     * @since  2.3.0
     */
    private static array $visible = [];

    /**
     * Which categories open and which do not, by the principals asked (or none, '*') and the states that count:
     * ['open' => id => true, 'closed' => id => true].
     *
     * @var array<string, array{open: array<int, true>, closed: array<int, true>}>
     *
     * @since  2.3.0
     */
    private static array $reach = [];

    /**
     * The ancestors of a category, from the top-level one down to its parent.
     *
     * @param int $categoryId The category.
     * @param bool $storefront Whether the chain is for the storefront catalogue: an ancestor the visitor may not see
     *                         is listed without its name and alias.
     *
     * @return list<array{id: int, name: string|null, alias: string|null, state: int}>
     *
     * @since  2.3.0
     */
    public static function ancestors(int $categoryId, bool $storefront = false): array
    {
        $all = self::all();
        $visible = $storefront ? self::visible() : null;
        $chain = [];
        $seen = [$categoryId => true];
        $parentId = (int) ($all[$categoryId][0] ?? 0);

        while ($parentId > 0 && isset($all[$parentId]) && !isset($seen[$parentId])) {
            $seen[$parentId] = true;
            [$grandParent, $state, $name, $alias] = $all[$parentId];
            $named = $visible === null || isset($visible[$parentId]);
            array_unshift($chain, [
                'id' => $parentId,
                'name' => $named ? $name : null,
                'alias' => $named ? $alias : null,
                'state' => $state,
            ]);
            $parentId = $grandParent;
        }

        return $chain;
    }

    /**
     * How many products each category holds, its own and with its sub-categories': for each category asked,
     * own (the products assigned to the category itself, as the categories list's item_count counts them) and
     * descendants (the products assigned to it or to any category below it, at any depth, each product once however
     * many of them it is in). The products counted are those the back office lists by default, published and
     * unpublished; trashed and archived ones are not. One statement for every category asked, never one per category:
     * the sub-trees are walked in PHP from the request's one read of the categories ({@see self::all()}).
     *
     * @param int[] $categoryIds The categories.
     *
     * @return array<int, array{own: int, descendants: int}> By category id; a category that does not exist counts 0.
     *
     * @since  2.3.0
     */
    public static function productCounts(array $categoryIds): array
    {
        $categoryIds = array_values(array_unique(array_filter(array_map('intval', $categoryIds), static fn (int $id): bool => $id > 0)));

        if ($categoryIds === []) {
            return [];
        }

        $children = [];

        foreach (self::all() as $id => [$parentId]) {
            $children[$parentId][] = $id;
        }

        // Each category's sub-tree: itself and every category below it, each once even where the tree loops.
        $trees = [];

        foreach ($categoryIds as $root) {
            $tree = [$root => true];
            $queue = [$root];

            while ($queue !== []) {
                foreach ($children[array_shift($queue)] ?? [] as $child) {
                    if (!isset($tree[$child])) {
                        $tree[$child] = true;
                        $queue[] = $child;
                    }
                }
            }

            $trees[$root] = array_keys($tree);
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->from($db->quoteName('#__alfa_items_categories', 'ic'))
            ->join('INNER', $db->quoteName('#__alfa_items', 'ci'), $db->quoteName('ci.id') . ' = ' . $db->quoteName('ic.item_id'))
            ->whereIn($db->quoteName('ic.category_id'), array_values(array_unique(array_merge(...array_values($trees)))))
            ->whereIn($db->quoteName('ci.state'), [0, 1]);

        // COUNT(DISTINCT): a product assigned to a category and to one below it is one product of the sub-tree.
        foreach ($trees as $root => $tree) {
            $query->select('COUNT(DISTINCT CASE WHEN ' . $db->quoteName('ic.category_id') . ' = ' . $root . ' THEN '
                . $db->quoteName('ic.item_id') . ' END) AS ' . $db->quoteName('own_' . $root));
            $query->select('COUNT(DISTINCT CASE WHEN ' . $db->quoteName('ic.category_id') . ' IN (' . implode(',', $tree) . ') THEN '
                . $db->quoteName('ic.item_id') . ' END) AS ' . $db->quoteName('all_' . $root));
        }

        $row = $db->setQuery($query)->loadAssoc() ?: [];
        $counts = [];

        foreach ($categoryIds as $root) {
            $counts[$root] = ['own' => (int) ($row['own_' . $root] ?? 0), 'descendants' => (int) ($row['all_' . $root] ?? 0)];
        }

        return $counts;
    }

    /**
     * The categories the storefront shows the visitor, of these: each with its name in the request's language and the
     * categories above it, from the top-level one down to its parent. A category is shown when it and every category
     * above it are published and the visitor may see them (CatalogAccessPolicy), as its page needs; one that is not,
     * that does not exist, or whose chain loops or reaches a parent that no longer exists, is absent. Category 31
     * under 30 under 1 answers 31 => [name, path [1, 30]] when all three are published and allowed to the visitor, and
     * nothing when 30 is unpublished.
     *
     * Read from the request's one read of the categories and its one read of what the visitor may see, whatever the
     * number asked.
     *
     * @param int[] $categoryIds The categories.
     *
     * @return array<int, array{name: string, path: list<array{id: int, name: string}>}> By category id, in the order
     *                                                                                    asked, each once.
     *
     * @since  2.3.0
     */
    public static function shown(array $categoryIds): array
    {
        $all = self::all();
        $visible = self::visible();
        $shown = [];

        foreach (array_map('intval', $categoryIds) as $categoryId) {
            if (isset($shown[$categoryId])) {
                continue;
            }

            $chain = self::chain(categoryId: $categoryId, all: $all, visible: $visible, states: [1]);

            if ($chain !== null) {
                $self = array_pop($chain);
                $shown[$categoryId] = ['name' => $self['name'], 'path' => $chain];
            }
        }

        return $shown;
    }

    /**
     * The categories shown directly inside each of these ({@see self::shown()}), in the order of the Categories list:
     * its ordering, then its number. A parent that is not shown has none shown inside it.
     *
     * @param int[] $parentIds The parents.
     *
     * @return array<int, list<int>> By parent id; a parent with none shown inside it is absent.
     *
     * @since  2.3.0
     */
    public static function shownChildren(array $parentIds): array
    {
        $parents = self::shown(categoryIds: $parentIds);

        if ($parents === []) {
            return [];
        }

        $visible = self::visible();
        $rows = [];

        foreach (self::all() as $id => [$parentId, $state, , , $ordering]) {
            if (isset($parents[$parentId]) && $state === 1 && isset($visible[$id])) {
                $rows[$parentId][] = [$ordering, $id];
            }
        }

        $children = [];

        foreach ($rows as $parentId => $list) {
            sort($list);
            $children[$parentId] = array_column($list, 1);
        }

        return $children;
    }

    /**
     * Whether a category's own page opens to the visitor: when it is shown ({@see self::shown()}), it and every
     * category above it published and allowed to the visitor, as its cards are; never for a category that does not
     * exist. With $unpublished, a category or one above it that is unpublished counts too, for whoever may edit
     * categories, as a product's page shows them a product that is not published; an archived or trashed one does
     * not, and the visitor's access still decides. Category 31 under 30: with 30 unpublished, its page opens only with
     * $unpublished.
     *
     * Read from the request's one read of the categories and its one read of what the visitor may see.
     *
     * @param int $categoryId The category.
     * @param bool $unpublished Whether an unpublished category, or one under an unpublished one, opens too.
     *
     * @since  2.3.0
     */
    public static function pageOpens(int $categoryId, bool $unpublished = false): bool
    {
        return self::chain(categoryId: $categoryId, all: self::all(), visible: self::visible(), states: $unpublished ? [0, 1] : [1]) !== null;
    }

    /**
     * Which categories open and which do not, every category of the shop in one of the two: a category opens when it
     * and every category above it are published and the principals may see them (CatalogAccessPolicy), as its own page
     * opens ({@see self::pageOpens()}); with $anyState their states are not asked, only who may see them; with no
     * policy, who may see them is not asked, only their states. A category whose chain loops or reaches a parent that
     * no longer exists does not open. Category 31 under 30 under 1, all three published: all three open; with 30
     * unpublished, 30 and 31 do not, and 1 still does.
     *
     * Read from the request's one read of the categories and its one read of what the principals may see, whatever the
     * number of questions; CatalogAccessPolicy::applyToItems() hides by it the products none of whose categories opens.
     *
     * @param CatalogAccessPolicy|null $policy Whose access is asked; null for none.
     * @param bool $anyState Whether a category opens whatever its state and the states above it.
     *
     * @return array{open: array<int, true>, closed: array<int, true>}
     *
     * @since  2.3.0
     */
    public static function reach(?CatalogAccessPolicy $policy, bool $anyState = false): array
    {
        $key = ($policy === null ? '*' : self::principalsKey(policy: $policy)) . ($anyState ? '|any' : '|published');

        if (isset(self::$reach[$key])) {
            return self::$reach[$key];
        }

        $all = self::all();
        $visible = $policy === null ? null : self::visibleTo(policy: $policy);
        $opens = [];

        // Each category decided once, from its parent's answer: a chain that loops answers no where it meets itself.
        $decide = static function (int $id) use (&$decide, &$opens, $all, $visible, $anyState): bool {
            if (isset($opens[$id])) {
                return $opens[$id];
            }

            $opens[$id] = false;

            if (!isset($all[$id]) || (!$anyState && $all[$id][1] !== 1) || ($visible !== null && !isset($visible[$id]))) {
                return false;
            }

            $parentId = $all[$id][0];

            return $opens[$id] = $parentId === 0 || $decide($parentId);
        };

        $reach = ['open' => [], 'closed' => []];

        foreach (array_keys($all) as $id) {
            $reach[$decide($id) ? 'open' : 'closed'][$id] = true;
        }

        return self::$reach[$key] = $reach;
    }

    /**
     * The category a product's link and its page's breadcrumb go through, for the visitor: the category asked (the
     * listing the product is drawn in, the address its page was opened at) when its page opens, else the product's main
     * category when its page opens, else the first of its categories whose page opens, in the order of their numbers;
     * 0, no category, when none opens. So a link never leads through a category page the visitor is refused. A mug in
     * Christmas 2025 (its main category, unpublished) and in Mugs links through Mugs.
     *
     * @param int $default The product's main category.
     * @param int[] $categoryIds The product's categories.
     * @param int $asked The category asked, 0 for none.
     *
     * @since  2.3.0
     */
    public static function linkCategory(int $default, array $categoryIds, int $asked = 0): int
    {
        $open = self::reach(policy: new CatalogAccessPolicy())['open'];

        foreach ([$asked, $default] as $categoryId) {
            if ($categoryId > 0 && isset($open[$categoryId])) {
                return $categoryId;
            }
        }

        $categoryIds = array_map('intval', $categoryIds);
        sort($categoryIds);

        foreach ($categoryIds as $categoryId) {
            if (isset($open[$categoryId])) {
                return $categoryId;
            }
        }

        return 0;
    }

    /**
     * These categories and every category below them, at any depth, each once even where the tree loops; a category
     * that does not exist is kept as asked. Category 30 with 31 inside it: [30, 31].
     *
     * @param int[] $categoryIds The categories.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    public static function withDescendants(array $categoryIds): array
    {
        $children = [];

        foreach (self::all() as $id => [$parentId]) {
            $children[$parentId][] = $id;
        }

        $tree = [];
        $queue = array_values(array_filter(array_map('intval', $categoryIds), static fn (int $id): bool => $id > 0));

        while ($queue !== []) {
            $id = array_shift($queue);

            if (isset($tree[$id])) {
                continue;
            }

            $tree[$id] = true;

            foreach ($children[$id] ?? [] as $child) {
                $queue[] = $child;
            }
        }

        return array_keys($tree);
    }

    /**
     * Forget what this request read: the next question reads the categories again. For a run that changes the
     * categories and reads them again in the same request.
     *
     * @since  2.3.0
     */
    public static function forget(): void
    {
        self::$categories = [];
        self::$visible = [];
        self::$reach = [];
    }

    /**
     * A category and every category above it, from the top-level one down to itself, each {id, name}, when each of
     * them exists, is in one of these states and is one the visitor may see; null when one is not, when the chain
     * loops, or for no category at all (0). The one walk {@see self::shown()} and {@see self::pageOpens()} make.
     *
     * @param int $categoryId The category.
     * @param array<int, array{0: int, 1: int, 2: string, 3: string, 4: int}> $all Every category ({@see self::all()}).
     * @param array<int, true> $visible The categories the visitor may see ({@see self::visible()}).
     * @param list<int> $states The states that count: [1] published, [0, 1] unpublished too.
     *
     * @return list<array{id: int, name: string}>|null
     *
     * @since  2.3.0
     */
    private static function chain(int $categoryId, array $all, array $visible, array $states): ?array
    {
        $chain = [];
        $seen = [];

        for ($id = $categoryId; $id !== 0; $id = $all[$id][0]) {
            if (!isset($all[$id]) || isset($seen[$id]) || !\in_array($all[$id][1], $states, true) || !isset($visible[$id])) {
                return null;
            }

            $seen[$id] = true;
            array_unshift($chain, ['id' => $id, 'name' => $all[$id][2]]);
        }

        return $chain === [] ? null : $chain;
    }

    /**
     * Every category, read once per request and language.
     *
     * @return array<int, array{0: int, 1: int, 2: string, 3: string, 4: int}>
     *
     * @since  2.3.0
     */
    private static function all(): array
    {
        $language = MultilingualHelper::getCurrentLanguageTag();

        if (isset(self::$categories[$language])) {
            return self::$categories[$language];
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['a.id', 'a.parent_id', 'a.state', 'a.ordering']))
            ->from($db->quoteName('#__alfa_categories', 'a'));

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_categories',
            langPrimaryColumn: 'id_category',
            fields:            ['name', 'alias'],
        );

        $map = [];

        foreach ($db->setQuery($query)->loadAssocList() ?: [] as $row) {
            $map[(int) $row['id']] = [(int) $row['parent_id'], (int) $row['state'], (string) ($row['name'] ?? ''), (string) ($row['alias'] ?? ''), (int) $row['ordering']];
        }

        return self::$categories[$language] = $map;
    }

    /**
     * The categories the storefront's visitor may see, read once per request.
     *
     * @return array<int, true>
     *
     * @since  2.3.0
     */
    private static function visible(): array
    {
        return self::visibleTo(policy: new CatalogAccessPolicy());
    }

    /**
     * The categories these principals may see (CatalogAccessPolicy::applyToCategories()), read once per request and
     * principals: the visitor's own read serves the products' rule too.
     *
     * @param CatalogAccessPolicy $policy Whose access is asked.
     *
     * @return array<int, true>
     *
     * @since  2.3.0
     */
    private static function visibleTo(CatalogAccessPolicy $policy): array
    {
        $key = self::principalsKey(policy: $policy);

        if (isset(self::$visible[$key])) {
            return self::$visible[$key];
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('a.id'))
            ->from($db->quoteName('#__alfa_categories', 'a'));
        $policy->applyToCategories($query, 'a');

        return self::$visible[$key] = array_fill_keys(array_map('intval', $db->setQuery($query)->loadColumn() ?: []), true);
    }

    /**
     * The key of a policy's principals: its user and its groups.
     *
     * @param CatalogAccessPolicy $policy The policy.
     *
     * @since  2.3.0
     */
    private static function principalsKey(CatalogAccessPolicy $policy): string
    {
        $principals = $policy->principals();

        return $principals['userId'] . ':' . implode(',', $principals['groups']);
    }
}
