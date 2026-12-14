<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 *
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;
use Throwable;

/**
 * Who may see which products and categories: the ONE definition, for every reader.
 *
 * INVARIANT PROTECTED: the catalogue can never disagree with itself about what a
 * visitor is allowed to see. A category page, a search, a facet count, a feed and an
 * API response must all resolve the same set of products; the moment each builds its
 * own predicate they drift, and the drift shows up as a product that is hidden in the
 * listing but reachable from search, or a count that does not match the rows below
 * it.
 *
 * This is a CATALOGUE policy, deliberately not a search concern. Search consumes it;
 * it does not own it. An engine may later apply the same policy its own way (a SQL
 * predicate, an engine-side filter, an ACL filter) but the rule itself lives here, so
 * adding an engine never means re-deciding who can see what.
 *
 * ## The rule
 *
 * An allowlist, in two independent dimensions, AND-combined:
 *
 *     user dimension:  listed for this user      OR no real users are listed
 *     group dimension: listed for one of my groups OR no real groups are listed
 *
 * So an unrestricted record is visible to everyone, and a restricted one is visible
 * only to who it names. Restricting by group and by user at once means the visitor
 * must satisfy BOTH: narrowing, never widening.
 *
 * The `> 0` guards are essential, not defensive. `AlfaHelper::setAssocsToDb()` writes
 * a SENTINEL row with id 0 when the merchant leaves a list empty, so "has no rows"
 * is never true in practice; only rows with a real id count as a restriction. This
 * mirrors {@see \Alfa\Component\Alfa\Administrator\Helper\FieldsHelper}, which has
 * shipped the same semantic for form fields; the rule is reused, not reinvented.
 *
 * ## How a product inherits from its categories
 *
 * A product can sit in several categories with different allowlists, so its audience
 * is DERIVED, not looked up. The rule, applied PER DIMENSION:
 *
 *     the product's own list wins on a dimension whenever it has one
 *     otherwise that dimension is inherited from its DEFAULT category
 *
 * Per dimension because setting allowed USERS on a product must not silently drop
 * the group restriction it was inheriting. Implicit (an empty list simply means
 * "follow my category"), because an explicit per-product mode column would buy
 * exactly one extra case ("public despite a restricted category") that is already
 * expressible: inheritance comes only from the DEFAULT category, so filing the
 * product under a public default and keeping the restricted one as a secondary
 * category says it without any new concept.
 *
 * Neither the UNION nor the INTERSECTION of a product's categories is used, and
 * both were considered:
 *
 *   union        - visible if ANY category admits you. A product filed under both a
 *                  public and a wholesale category becomes public, so the wholesale
 *                  restriction silently evaporates. Restrictions must never be
 *                  weakened by adding a category.
 *   intersection - visible only if EVERY category admits you. Defensible, but
 *                  unpredictable: adding a navigational category can hide a product
 *                  from the people it was meant for.
 *
 * The other categories a product is filed under never affect visibility; they are
 * navigation. A restricted category hides itself from listings and from the tree, and
 * (through this rule) lends its allowlist to the products whose primary category
 * it is.
 *
 * Categories themselves do NOT inherit from their parents. A visible child of a
 * restricted parent stays visible, because the alternative is a rule the merchant
 * cannot see the consequences of when reorganising a tree.
 *
 * ## Products of an unpublished category
 *
 * Asked on top of the audience, by the Options' "Products of an unpublished category"
 * (General > Catalog, {@see self::CATEGORY_RULE_OPTION}). Hidden, the default, also
 * when the Options were never saved: a product shows only when at least one of its
 * categories opens to the visitor, published, under published ones and his to see
 * ({@see CategoryAncestry::reach()}); a product filed under no category is not asked.
 * Shown: a category's state decides its own page, the menus and the breadcrumb only,
 * and a product shows by its own state. A mug only in the unpublished "Christmas 2025"
 * is hidden everywhere with Hidden; a mug also in "Mugs" shows either way.
 *
 * Whoever may edit products previews such a product on its page, as he previews a
 * draft: the categories' states are not asked for him, who may see them still is
 * ({@see self::CATEGORIES_ANY_STATE}). A cart line naming a product that left the
 * catalogue is not asked either ({@see self::CATEGORIES_NOT_ASKED}), so it stays in
 * the cart as unavailable, as the line of an unpublished product does.
 *
 * ## Why a predicate and not a post-filter
 *
 * Filtering rows after the query would corrupt pagination and every count: page 2
 * would be computed from a total that includes rows the visitor cannot see, and pages
 * would come back short. The rule has to be inside the query.
 *
 * ## THE CACHING RULE: read this before caching anything derived from a query
 *
 * The moment a cached value depends on this policy it stops being shared data. Any
 * cache whose VALUE can differ between visitors MUST include {@see self::cacheKey()}
 * in its KEY, and MUST be invalidated when an allowlist changes. Both halves are
 * required and each has already been the cause of a real defect here:
 *
 *   1. A key without the visitor is a cross-visitor DISCLOSURE. The category tree
 *      and the category path/name caches were keyed by id and language only, on the
 *      documented assumption that "category structure is the same for all users".
 *      Adding this policy silently falsified that assumption, and those caches have
 *      a one-year lifetime: a privileged visitor's answer would have been served to
 *      guests until it expired. Applying the policy to a loader WITHOUT fixing its
 *      key is strictly worse than not applying it at all.
 *
 *   2. Missing invalidation makes a correct filter look broken. Editing only the
 *      allowlist changes neither the record's parent nor its newness, so any cache
 *      cleared on "changed or new" alone keeps serving the pre-restriction answer.
 *
 * Deciding not to key a cache by the visitor is legitimate, but it is a decision to
 * make deliberately and to write down, not one to inherit by omission. The test is
 * simply: can two visitors get different values here?
 *
 * @since  2.0.0
 */
final class CatalogAccessPolicy
{
    /**
     * The Option that says whether the products of categories that do not open are hidden: absent (a shop that never
     * saved its Options) or any value but {@see self::CATEGORY_RULE_SHOWN} means hidden.
     *
     * @since  3.0.0
     */
    public const CATEGORY_RULE_OPTION = 'unpublished_category_products';

    /**
     * Hidden: a product shows only when at least one of its categories opens to the visitor.
     *
     * @since  3.0.0
     */
    public const CATEGORY_RULE_HIDDEN = 'hidden';

    /**
     * Shown: a product shows by its own state, whatever its categories' states.
     *
     * @since  3.0.0
     */
    public const CATEGORY_RULE_SHOWN = 'shown';

    /**
     * The categories' states asked of a product: published, under published ones, as a visitor sees the catalogue.
     *
     * @since  3.0.0
     */
    public const CATEGORIES_PUBLISHED = 'published';

    /**
     * Any state: whoever may edit products previews a product whose categories are not published, as he previews a
     * draft. Who may see the categories is still asked.
     *
     * @since  3.0.0
     */
    public const CATEGORIES_ANY_STATE = 'any';

    /**
     * Not asked: a cart line names a product that left the catalogue, whatever made it leave.
     *
     * @since  3.0.0
     */
    public const CATEGORIES_NOT_ASKED = 'none';

    /**
     * A product, whose audience is its own list on each dimension, else its main category's
     * ({@see self::audiences()}).
     *
     * @since  3.0.0
     */
    public const RECORD_ITEM = 'item';

    /**
     * A category, whose audience is its own lists only: categories do not inherit from their parents.
     *
     * @since  3.0.0
     */
    public const RECORD_CATEGORY = 'category';

    /**
     * The administrator lists' filter Who sees it: the records whose audience is everyone.
     *
     * @since  3.0.0
     */
    public const AUDIENCE_EVERYONE = 'everyone';

    /**
     * The administrator lists' filter Who sees it: the records only some customers or user groups see.
     *
     * @since  3.0.0
     */
    public const AUDIENCE_RESTRICTED = 'restricted';

    /**
     * The access lists of each kind of record, per dimension: the table, the column naming the record and the column
     * naming whom it holds. A list names someone when it holds a row above 0 (an empty list keeps a sentinel row 0,
     * `AlfaHelper::setAssocsToDb()`).
     *
     * @var array<string, array<string, array{0: string, 1: string, 2: string}>>
     *
     * @since  3.0.0
     */
    private const LISTS = [
        self::RECORD_ITEM => [
            'users' => ['#__alfa_items_users', 'item_id', 'user_id'],
            'groups' => ['#__alfa_items_usergroups', 'item_id', 'usergroup_id'],
        ],
        self::RECORD_CATEGORY => [
            'users' => ['#__alfa_categories_users', 'category_id', 'user_id'],
            'groups' => ['#__alfa_categories_usergroups', 'category_id', 'usergroup_id'],
        ],
    ];

    /**
     * @since  2.0.0
     */
    private readonly DatabaseInterface $db;

    /**
     * Current user id; 0 for a guest.
     *
     * @since  2.0.0
     */
    private readonly int $userId;

    /**
     * Authorised usergroup ids, already sanitised.
     *
     * @var int[]
     * @since  2.0.0
     */
    private readonly array $groups;

    /**
     * @param int|null $userId Explicit user id; null resolves the current identity.
     *                         Pass explicitly from CLI and from tests, where there
     *                         is no application to ask.
     * @param int[]|null $groups Explicit usergroup ids; null resolves them from the user.
     * @param DatabaseInterface|null $db Injected for testing; defaults to the container driver.
     *
     * @since  2.0.0
     */
    public function __construct(
        ?int $userId = null,
        ?array $groups = null,
        ?DatabaseInterface $db = null,
    ) {
        $this->db = $db ?? Factory::getContainer()->get('DatabaseDriver');

        $identity = null;

        if ($userId === null || $groups === null) {
            try {
                $identity = Factory::getApplication()->getIdentity();
            } catch (Throwable) {
                // No application (CLI, cron): fall through to guest, which is the
                // most restrictive answer and therefore the safe default.
                $identity = null;
            }
        }

        $this->userId = $userId ?? (int) ($identity->id ?? 0);

        $this->groups = array_values(array_filter(array_map(
            'intval',
            $groups ?? (array) ($identity?->getAuthorisedGroups() ?? []),
        )));
    }

    /**
     * Restrict a query over `#__alfa_items` to what this visitor may see.
     *
     * Deliberately more than the item's own allowlist: it resolves the same
     * item-then-default-category inheritance the edit screens present, so what a
     * visitor can browse, filter and search is decided in exactly one place. A second
     * implementation of this rule anywhere means a product is eventually listed but
     * unsearchable, or worse, findable but not listed.
     *
     * With the Options' Hidden ({@see self::categoriesHideProducts()}), a product shows
     * only when at least one of its categories opens to this visitor, or when it is
     * filed under none ({@see self::categoryCondition()}).
     *
     * @param QueryInterface $query The query being built.
     * @param string $alias The alias `#__alfa_items` is joined under.
     * @param string $categories The categories' states asked: {@see self::CATEGORIES_PUBLISHED},
     *                           {@see self::CATEGORIES_ANY_STATE} or {@see self::CATEGORIES_NOT_ASKED}.
     *
     *
     * @since  2.0.0
     */
    public function applyToItems(QueryInterface $query, string $alias = 'a', string $categories = self::CATEGORIES_PUBLISHED): void
    {
        $id = $this->db->quoteName($alias . '.id');

        foreach ($this->itemDimensions(alias: $alias) as $condition) {
            $query->where($condition);
        }

        if ($categories === self::CATEGORIES_NOT_ASKED || !self::categoriesHideProducts()) {
            return;
        }

        $condition = self::categoryCondition(
            db:    $this->db,
            key:   $id,
            reach: CategoryAncestry::reach(policy: $this, anyState: $categories === self::CATEGORIES_ANY_STATE),
        );

        if ($condition !== null) {
            $query->where($condition);
        }
    }

    /**
     * The two dimensions of the rule for a product, each a condition on `#__alfa_items` under the alias: the users it is
     * for, then the user groups, each the product's own list where it names anyone, else its default category's
     * ({@see self::dimension()}). The one place they are built: the queries ask them ({@see self::applyToItems()}), and
     * {@see self::itemAudience()} reads them for one product.
     *
     * @param string $alias The alias `#__alfa_items` is joined under.
     *
     * @return array{users: string, groups: string}
     *
     * @since  3.0.0
     */
    private function itemDimensions(string $alias): array
    {
        $id = $this->db->quoteName($alias . '.id');
        $default = $this->db->quoteName($alias . '.id_category_default');

        return [
            'users' => $this->dimension(
                ownKey:     $id,
                inheritKey: $default,
                ownTable:   '#__alfa_items_users',
                ownFk:      'item_id',
                catTable:   '#__alfa_categories_users',
                catFk:      'category_id',
                column:     'user_id',
                permitted:  $this->userId > 0 ? [$this->userId] : [],
            ),
            'groups' => $this->dimension(
                ownKey:     $id,
                inheritKey: $default,
                ownTable:   '#__alfa_items_usergroups',
                ownFk:      'item_id',
                catTable:   '#__alfa_categories_usergroups',
                catFk:      'category_id',
                column:     'usergroup_id',
                permitted:  $this->groups,
            ),
        ];
    }

    /**
     * Who may see one product, as the rule decides it for this visitor, per dimension: the list that holds on it (the
     * product's own where it names anyone, else its default category's, {@see self::audiences()}), where that list
     * comes from, and whether it admits the visitor, read with the very conditions the catalogue's queries ask
     * ({@see self::itemDimensions()}). What a refusal is explained with (a page section's Try on a product), so the
     * words never tell another rule than the one applied. The categories' states are not asked here
     * ({@see self::canSeeItem()} asks them).
     *
     *   own user groups Super Users, a guest     -> groups: own, [8], admits no; users: none, [], admits yes
     *   no lists of its own, its default
     *   category Wholesale for the group Trade   -> groups: category, [Trade], admits as the visitor holds Trade
     *
     * @param int $itemId The product.
     *
     * @return array{category: int, users: array{from: string, ids: list<int>, admits: bool}, groups: array{from: string, ids: list<int>, admits: bool}}|null
     *                                                                                                                                                        from is own, category or none; category is the default category, 0 for none. Null for a product that
     *                                                                                                                                                        does not exist.
     *
     * @since  3.0.0
     */
    public function itemAudience(int $itemId): ?array
    {
        if ($itemId <= 0) {
            return null;
        }

        $dimensions = $this->itemDimensions(alias: 'a');
        $row = $this->db->setQuery(
            $this->db->getQuery(true)
                ->select([
                    $this->db->quoteName('a.id_category_default', 'category'),
                    $dimensions['users'] . ' AS ' . $this->db->quoteName('users'),
                    $dimensions['groups'] . ' AS ' . $this->db->quoteName('groups'),
                ])
                ->from($this->db->quoteName('#__alfa_items', 'a'))
                ->where($this->db->quoteName('a.id') . ' = ' . $itemId),
            0,
            1,
        )->loadObject();

        if ($row === null) {
            return null;
        }

        $lists = self::audiences(db: $this->db, record: self::RECORD_ITEM, ids: [$itemId])[$itemId];
        $audience = ['category' => (int) $row->category];

        foreach (['users', 'groups'] as $dimension) {
            $audience[$dimension] = $lists[$dimension] + ['admits' => (bool) $row->{$dimension}];
        }

        return $audience;
    }

    /**
     * Whom each record's access lists hold, read for a whole page at once (one query): per dimension, the list that
     * holds on the record and where it comes from. A product's own list holds on a dimension when it names anyone,
     * else its main (default) category's, the rule the catalogue's queries apply ({@see self::itemDimensions()}); a
     * category's own lists hold, categories inheriting nothing. What the administrator lists tag a record with, and
     * what a page section's trial explains a refusal with.
     *
     *   product 149763, own user groups Super Users              -> groups: own, [8]; users: none, []
     *   a product with no lists, its main category Clothes for
     *   the group Wholesale (10)                                -> groups: category, [10], category 12
     *   a product for everyone                                   -> both none
     *
     * @param DatabaseInterface $db The database.
     * @param string $record {@see self::RECORD_ITEM} or {@see self::RECORD_CATEGORY}.
     * @param int[] $ids The records.
     *
     * @return array<int, array{category: int, users: array{from: string, ids: list<int>}, groups: array{from: string, ids: list<int>}}>
     *                                                                                                                                   By record; from is own, category or none, ids ascending; category is the main category a list comes
     *                                                                                                                                   from, 0 when none does. Every record asked has an entry.
     *
     * @since  3.0.0
     */
    public static function audiences(DatabaseInterface $db, string $record, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        $none = ['from' => 'none', 'ids' => []];
        $out = array_fill_keys($ids, ['category' => 0, 'users' => $none, 'groups' => $none]);

        if ($ids === []) {
            return $out;
        }

        $in = implode(',', $ids);
        $parts = [];

        foreach (self::LISTS[$record] as $dimension => [$table, $fk, $column]) {
            $parts[] = 'SELECT p.' . $db->quoteName($fk) . ' AS ' . $db->quoteName('record') . ', 0 AS ' . $db->quoteName('category')
                . ', ' . $db->quote('own') . ' AS ' . $db->quoteName('source') . ', ' . $db->quote($dimension) . ' AS ' . $db->quoteName('dimension')
                . ', p.' . $db->quoteName($column) . ' AS ' . $db->quoteName('principal')
                . ' FROM ' . $db->quoteName($table) . ' p'
                . ' WHERE p.' . $db->quoteName($fk) . ' IN (' . $in . ') AND p.' . $db->quoteName($column) . ' > 0';
        }

        if ($record === self::RECORD_ITEM) {
            foreach (self::LISTS[self::RECORD_CATEGORY] as $dimension => [$table, $fk, $column]) {
                $parts[] = 'SELECT i.' . $db->quoteName('id') . ', i.' . $db->quoteName('id_category_default')
                    . ', ' . $db->quote('category') . ', ' . $db->quote($dimension) . ', p.' . $db->quoteName($column)
                    . ' FROM ' . $db->quoteName('#__alfa_items') . ' i'
                    . ' INNER JOIN ' . $db->quoteName($table) . ' p ON p.' . $db->quoteName($fk) . ' = i.' . $db->quoteName('id_category_default')
                    . ' WHERE i.' . $db->quoteName('id') . ' IN (' . $in . ') AND p.' . $db->quoteName($column) . ' > 0';
            }
        }

        $found = [];

        foreach ((array) $db->setQuery(implode(' UNION ALL ', $parts))->loadObjectList() as $row) {
            $found[(int) $row->record][(string) $row->dimension][(string) $row->source][] = (int) $row->principal;

            if ((string) $row->source === 'category') {
                $found[(int) $row->record]['category'] = (int) $row->category;
            }
        }

        foreach ($found as $id => $lists) {
            foreach (['users', 'groups'] as $dimension) {
                // The record's own list wins on a dimension when it names anyone; only then is the main category's read.
                $from = isset($lists[$dimension]['own']) ? 'own' : (isset($lists[$dimension]['category']) ? 'category' : 'none');

                if ($from === 'none') {
                    continue;
                }

                $principals = array_values(array_unique($lists[$dimension][$from]));
                sort($principals);
                $out[$id][$dimension] = ['from' => $from, 'ids' => $principals];

                if ($from === 'category') {
                    $out[$id]['category'] = (int) ($lists['category'] ?? 0);
                }
            }
        }

        return $out;
    }

    /**
     * The condition of the administrator lists' filter Who sees it, on the records under an alias: everyone (no list
     * holds on either dimension), restricted (one does), or one user group (the list of user groups that holds names
     * it). The same rule as {@see self::audiences()}, so the filter gives exactly the records the lists tag: a product
     * with no lists of its own whose main category is for Wholesale is restricted, and found under Wholesale.
     *
     *   everyone      -> no product or category list names anyone, the main category's neither for a product
     *   restricted    -> one does
     *   8             -> the user groups that hold on it name group 8 (Super Users)
     *
     * @param DatabaseInterface $db The database.
     * @param string $record {@see self::RECORD_ITEM} or {@see self::RECORD_CATEGORY}.
     * @param string $alias The alias the records' table is joined under.
     * @param string $value The filter's value: {@see self::AUDIENCE_EVERYONE}, {@see self::AUDIENCE_RESTRICTED} or a
     *                      user group's id.
     *
     * @return string|null The condition; null when the value asks nothing.
     *
     * @since  3.0.0
     */
    public static function audienceCondition(DatabaseInterface $db, string $record, string $alias, string $value): ?string
    {
        $key = $db->quoteName($alias . '.id');
        $main = $db->quoteName($alias . '.id_category_default');
        $lists = self::LISTS[$record];
        $inherits = $record === self::RECORD_ITEM;
        // A list of the record (its own), or of its main category, holding anyone, or holding these principals.
        $holds = static function (string $dimension, bool $own, ?int $principal = null) use ($db, $lists, $key, $main): string {
            [$table, $fk, $column] = $own ? $lists[$dimension] : self::LISTS[self::RECORD_CATEGORY][$dimension];

            return 'EXISTS (SELECT 1 FROM ' . $db->quoteName($table) . ' w WHERE w.' . $db->quoteName($fk) . ' = ' . ($own ? $key : $main)
                . ' AND w.' . $db->quoteName($column) . ($principal === null ? ' > 0' : ' = ' . $principal) . ')';
        };
        $restricted = static fn (string $dimension): string => $inherits
            ? '(' . $holds($dimension, true) . ' OR ' . $holds($dimension, false) . ')'
            : $holds($dimension, true);
        $either = '(' . $restricted('users') . ' OR ' . $restricted('groups') . ')';

        if ($value === self::AUDIENCE_EVERYONE) {
            return 'NOT ' . $either;
        }

        if ($value === self::AUDIENCE_RESTRICTED) {
            return $either;
        }

        $group = ctype_digit($value) ? (int) $value : 0;

        if ($group <= 0) {
            return null;
        }

        return $inherits
            ? '((' . $holds('groups', true) . ' AND ' . $holds('groups', true, $group) . ')'
              . ' OR (NOT ' . $holds('groups', true) . ' AND ' . $holds('groups', false, $group) . '))'
            : $holds('groups', true, $group);
    }

    /**
     * Whether the Options hide the products none of whose categories opens: Hidden, the default, unless they say
     * Shown. Read on every question, so a change of the Options holds at once.
     *
     * @since  3.0.0
     */
    public static function categoriesHideProducts(): bool
    {
        return (string) ComponentHelper::getParams('com_alfa')->get(self::CATEGORY_RULE_OPTION, self::CATEGORY_RULE_HIDDEN) !== self::CATEGORY_RULE_SHOWN;
    }

    /**
     * The products shown by their categories, as a condition on a product id: one filed under a category that opens,
     * or under none that does not; null when every category opens, which hides nothing. A category row naming a
     * category that no longer exists counts as no category. Only the categories that do not open are written into the
     * condition, the shorter list in a shop whose categories are mostly published.
     *
     * @param DatabaseInterface $db The database.
     * @param string $key Quoted column holding the product id.
     * @param array{open: array<int, true>, closed: array<int, true>} $reach Which categories open
     *                                                                       ({@see CategoryAncestry::reach()}).
     *
     * @since  3.0.0
     */
    public static function categoryCondition(DatabaseInterface $db, string $key, array $reach): ?string
    {
        if ($reach['closed'] === []) {
            return null;
        }

        $closed = implode(',', array_map('intval', array_keys($reach['closed'])));
        $pivot = $db->quoteName('#__alfa_items_categories');

        return '(EXISTS (SELECT 1 FROM ' . $pivot . ' sc INNER JOIN ' . $db->quoteName('#__alfa_categories') . ' sk ON sk.id = sc.category_id'
            . ' WHERE sc.item_id = ' . $key . ' AND sc.category_id NOT IN (' . $closed . '))'
            . ' OR NOT EXISTS (SELECT 1 FROM ' . $pivot . ' hc WHERE hc.item_id = ' . $key . ' AND hc.category_id IN (' . $closed . ')))';
    }

    /**
     * How many products the Options' Hidden keeps from every visitor because none of their categories is published
     * under published ones, whoever may see the categories: the published products within their dates, filed under
     * at least one category and under no category that opens. For the update's message; 0 when there are none.
     *
     * @param DatabaseInterface $db The database.
     *
     * @since  3.0.0
     */
    public static function hiddenByUnpublishedCategories(DatabaseInterface $db): int
    {
        $condition = self::categoryCondition(db: $db, key: $db->quoteName('a.id'), reach: CategoryAncestry::reach(policy: null));

        if ($condition === null) {
            return 0;
        }

        $now = $db->quote(ActiveDateCondition::now());
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__alfa_items', 'a'))
            ->where($db->quoteName('a.state') . ' = 1')
            ->where('(' . $db->quoteName('a.publish_up') . ' IS NULL OR ' . $db->quoteName('a.publish_up') . ' <= ' . $now . ')')
            ->where('(' . $db->quoteName('a.publish_down') . ' IS NULL OR ' . $db->quoteName('a.publish_down') . ' >= ' . $now . ')')
            ->where('NOT ' . $condition);

        return (int) $db->setQuery($query)->loadResult();
    }

    /**
     * One visibility dimension, resolved against the product's declared mode.
     *
     * The mode is a COLUMN, not something inferred from whether a list happens to be
     * empty. That is what makes "own, and deliberately empty" expressible (a product
     * that is public despite sitting in a restricted category), and it is also
     * cheaper: the branch is chosen by reading a varchar instead of by two extra
     * EXISTS probes asking "does this product have a list of its own?".
     *
     * @param string $ownKey Quoted column holding the item id.
     * @param string $inheritKey Quoted column holding the default category id.
     * @param string $ownTable Item-side pivot.
     * @param string $ownFk Item-side pivot foreign key.
     * @param string $catTable Category-side pivot.
     * @param string $catFk Category-side pivot foreign key.
     * @param string $column Principal column (`user_id` / `usergroup_id`).
     * @param int[] $permitted Principals the visitor holds on this dimension.
     *
     *
     * @since  2.0.0
     */
    private function dimension(
        string $ownKey,
        string $inheritKey,
        string $ownTable,
        string $ownFk,
        string $catTable,
        string $catFk,
        string $column,
        array $permitted,
    ): string {
        $own = $this->allowlist($ownTable, $ownFk, $ownKey, $column, $permitted);
        $cat = $this->allowlist($catTable, $catFk, $inheritKey, $column, $permitted);

        $hasOwn = 'EXISTS (SELECT 1 FROM ' . $this->db->quoteName($ownTable) . ' h'
            . ' WHERE h.' . $this->db->quoteName($ownFk) . ' = ' . $ownKey
            . ' AND h.' . $this->db->quoteName($column) . ' > 0)';

        return '((' . $hasOwn . ' AND ' . $own . ')'
            . ' OR (NOT ' . $hasOwn . ' AND ' . $cat . '))';
    }

    /**
     * "Listed for me, or nothing real is listed" against one pivot table.
     *
     * @param string $table Pivot table.
     * @param string $fk Pivot foreign key column.
     * @param string $key Quoted column holding the record id to match.
     * @param string $column Principal column.
     * @param int[] $permitted Principals the visitor holds; empty means none.
     *
     *
     * @since  2.0.0
     */
    private function allowlist(string $table, string $fk, string $key, string $column, array $permitted): string
    {
        $t = $this->db->quoteName($table);
        $f = $this->db->quoteName($fk);
        $c = $this->db->quoteName($column);
        // Sentinel rows carry id 0 and mean "nothing set", so both halves test > 0.
        $any = 'NOT EXISTS (SELECT 1 FROM ' . $t . ' x WHERE x.' . $f . ' = ' . $key . ' AND x.' . $c . ' > 0)';

        if ($permitted === []) {
            return $any;
        }

        return '(EXISTS (SELECT 1 FROM ' . $t . ' x WHERE x.' . $f . ' = ' . $key
            . ' AND x.' . $c . ' IN (' . implode(',', array_map('intval', $permitted)) . '))'
            . ' OR ' . $any . ')';
    }

    /**
     * Restrict a query over `#__alfa_categories` to what this visitor may see.
     *
     * @param QueryInterface $query The query being built.
     * @param string $alias The alias `#__alfa_categories` is joined under.
     *
     *
     * @since  2.0.0
     */
    public function applyToCategories(QueryInterface $query, string $alias = 'a'): void
    {
        $query->where($this->predicate(
            key:         $this->db->quoteName($alias . '.id'),
            usersTable:  '#__alfa_categories_users',
            groupsTable: '#__alfa_categories_usergroups',
            foreignKey:  'category_id',
        ));
    }

    /**
     * Whether one item is visible, for direct access by id or alias, where there is
     * no list query to constrain.
     *
     * @param int $itemId The item id.
     * @param string $categories The categories' states asked ({@see self::applyToItems()}).
     *
     *
     * @since  2.0.0
     */
    public function canSeeItem(int $itemId, string $categories = self::CATEGORIES_PUBLISHED): bool
    {
        if ($itemId <= 0) {
            return false;
        }

        // Built from applyToItems() rather than from its own predicate, so the
        // object-level answer and the list-level answer cannot drift. They already
        // did once: inheritance was added to the query path while this one still
        // consulted the item's own allowlist only, which would have made a product
        // reachable by URL that its own listing hides.
        $query = $this->db->getQuery(true)
            ->select('1')
            ->from($this->db->quoteName('#__alfa_items', 'a'))
            ->where($this->db->quoteName('a.id') . ' = ' . $itemId);

        $this->applyToItems($query, 'a', $categories);

        return (bool) $this->db->setQuery($query, 0, 1)->loadResult();
    }

    /**
     * Whether one category is visible.
     *
     * @param int $categoryId The category id.
     *
     *
     * @since  2.0.0
     */
    public function canSeeCategory(int $categoryId): bool
    {
        if ($categoryId <= 0) {
            return false;
        }

        $query = $this->db->getQuery(true)
            ->select('1')
            ->from($this->db->quoteName('#__alfa_categories', 'a'))
            ->where($this->db->quoteName('a.id') . ' = ' . $categoryId);

        $this->applyToCategories($query, 'a');

        return (bool) $this->db->setQuery($query, 0, 1)->loadResult();
    }

    /**
     * Which items' EFFECTIVE audience changes when these records change: the blast
     * radius of a visibility edit.
     *
     * This is catalogue knowledge and belongs here, not in whatever consumes it. A
     * category edit is the dangerous case: under
     * default-category inheritance it silently alters the effective
     * audience of every product whose default category it is, which on a real
     * catalogue can be thousands of products from one checkbox. A search engine
     * holding a materialised copy must not have to know that `id_category_default`
     * exists in order to discover it, and if each engine worked it out for itself,
     * they would work it out differently.
     *
     * Only the ids are computed. What to do with them (resync now, queue, ignore)
     * is the consumer's decision.
     *
     * A category published, unpublished, moved or given another audience also
     * decides whether the products filed under it, or under a category below it,
     * show at all (Products of an unpublished category, {@see self::applyToItems()}):
     * those are affected too, whatever the Options say now, so a copy kept by an
     * engine is refreshed when the Options change as well.
     *
     * @param int[] $itemIds Items whose own allowlist changed.
     * @param int[] $categoryIds Categories whose allowlist, state or place changed.
     *
     * @return int[] Distinct item ids, ascending.
     *
     * @since  2.0.0
     */
    public function itemsAffectedBy(array $itemIds = [], array $categoryIds = []): array
    {
        $affected = array_map('intval', $itemIds);
        $categoryIds = array_values(array_filter(array_map('intval', $categoryIds)));

        if ($categoryIds !== []) {
            $lacks = fn (string $table, string $column): string =>
                'NOT EXISTS (SELECT 1 FROM ' . $this->db->quoteName($table) . ' h'
                . ' WHERE h.' . $this->db->quoteName('item_id') . ' = ' . $this->db->quoteName('id')
                . ' AND h.' . $this->db->quoteName($column) . ' > 0)';

            // Only products that actually INHERIT on at least one dimension are
            // affected. One that names its own users AND its own groups is untouched
            // by any category edit, and reindexing it would be pure waste.
            $query = $this->db->getQuery(true)
                ->select($this->db->quoteName('id'))
                ->from($this->db->quoteName('#__alfa_items'))
                ->whereIn($this->db->quoteName('id_category_default'), $categoryIds)
                ->where(
                    '(' . $lacks('#__alfa_items_users', 'user_id')
                    . ' OR ' . $lacks('#__alfa_items_usergroups', 'usergroup_id') . ')',
                );

            foreach ((array) $this->db->setQuery($query)->loadColumn() as $id) {
                $affected[] = (int) $id;
            }

            $filed = $this->db->getQuery(true)
                ->select('DISTINCT ' . $this->db->quoteName('item_id'))
                ->from($this->db->quoteName('#__alfa_items_categories'))
                ->whereIn($this->db->quoteName('category_id'), CategoryAncestry::withDescendants(categoryIds: $categoryIds));

            foreach ((array) $this->db->setQuery($filed)->loadColumn() as $id) {
                $affected[] = (int) $id;
            }
        }

        $affected = array_values(array_unique(array_filter($affected, static fn ($id) => $id > 0)));
        sort($affected);

        return $affected;
    }

    /**
     * The allowlist stored against one category.
     *
     * @param int $categoryId The category id.
     *
     * @return array{users: int[], groups: int[]}
     *
     * @since  2.0.0
     */
    public function audienceOfCategory(int $categoryId): array
    {
        return $this->audienceOf(
            id:          $categoryId,
            usersTable:  '#__alfa_categories_users',
            groupsTable: '#__alfa_categories_usergroups',
            foreignKey:  'category_id',
        );
    }

    /**
     * Read both allowlist dimensions for one record in a single round trip.
     *
     * One query rather than two because this runs once per record during a full
     * index rebuild, where a second round trip is a second round trip per product.
     *
     * @param int $id The record id.
     * @param string $usersTable Per-user pivot table.
     * @param string $groupsTable Per-group pivot table.
     * @param string $foreignKey Column in both pivots pointing back at the record.
     *
     * @return array{users: int[], groups: int[]}
     *
     * @since  2.0.0
     */
    private function audienceOf(int $id, string $usersTable, string $groupsTable, string $foreignKey): array
    {
        $audience = ['users' => [], 'groups' => []];

        if ($id <= 0) {
            return $audience;
        }

        $fk = $this->db->quoteName($foreignKey);

        // Sentinel rows carry id 0 and mean "no restriction", so they must not be
        // read back as an audience of nobody.
        $sql = 'SELECT ' . $this->db->quote('u') . ' AS ' . $this->db->quoteName('kind') . ', '
            . $this->db->quoteName('user_id') . ' AS ' . $this->db->quoteName('principal')
            . ' FROM ' . $this->db->quoteName($usersTable)
            . ' WHERE ' . $fk . ' = ' . $id . ' AND ' . $this->db->quoteName('user_id') . ' > 0'
            . ' UNION ALL '
            . 'SELECT ' . $this->db->quote('g') . ', ' . $this->db->quoteName('usergroup_id')
            . ' FROM ' . $this->db->quoteName($groupsTable)
            . ' WHERE ' . $fk . ' = ' . $id . ' AND ' . $this->db->quoteName('usergroup_id') . ' > 0';

        foreach ((array) $this->db->setQuery($sql)->loadObjectList() as $row) {
            $audience[$row->kind === 'u' ? 'users' : 'groups'][] = (int) $row->principal;
        }

        return $audience;
    }

    /**
     * A stable key for the principals this policy speaks for, so callers that cache
     * catalogue results per request do not serve one visitor's set to another.
     *
     *
     * @since  2.0.0
     */
    public function cacheKey(): string
    {
        $groups = $this->groups;
        sort($groups);

        // Keyed by ACCESS PROFILE, not by identity. Two visitors who can see exactly
        // the same catalogue should share one cache entry; keying by user id would
        // give every logged-in shopper a private copy of the category tree and make
        // the cache close to useless on a busy site.
        //
        // The user id is only part of the profile when per-user allowlists actually
        // exist somewhere; until a merchant uses that feature, group membership fully
        // determines what a visitor sees. The probe is one indexed EXISTS, resolved
        // once per request.
        //
        // The Options' Products of an unpublished category is part of it: the same
        // visitor sees other products under Hidden than under Shown.
        $profile = (self::categoriesHideProducts() ? 'h' : 's') . ':g' . implode('.', $groups);

        return self::perUserAllowlistsInUse($this->db) ? 'u' . $this->userId . ':' . $profile : $profile;
    }

    /**
     * Whether any per-USER allowlist row exists in the catalogue.
     *
     * Decides whether identity has to enter cache keys at all. Memoised for the
     * request: it is asked once per cached lookup and the answer cannot change
     * mid-request.
     *
     * @param DatabaseInterface $db The database driver.
     *
     *
     * @since  2.0.0
     */
    private static function perUserAllowlistsInUse(DatabaseInterface $db): bool
    {
        static $inUse = null;

        if ($inUse !== null) {
            return $inUse;
        }

        try {
            // Each branch parenthesised: `SELECT ... LIMIT 1 UNION ALL SELECT ... LIMIT 1`
            // is a syntax error, and the failure is silent here because the catch
            // below answers conservatively, so the optimisation would simply never
            // engage while looking like it worked.
            $sql = '(SELECT 1 FROM ' . $db->quoteName('#__alfa_items_users')
                . ' WHERE ' . $db->quoteName('user_id') . ' > 0 LIMIT 1)'
                . ' UNION ALL '
                . '(SELECT 1 FROM ' . $db->quoteName('#__alfa_categories_users')
                . ' WHERE ' . $db->quoteName('user_id') . ' > 0 LIMIT 1)';

            return $inUse = (bool) $db->setQuery($sql)->loadResult();
        } catch (Throwable) {
            // Unknown: assume they are in use, which is the conservative answer:
            // a fragmented cache is a performance cost, a shared one would be a leak.
            return $inUse = true;
        }
    }

    /**
     * The principals this policy speaks for, for callers that must carry them
     * somewhere the policy cannot reach: an engine's own filter language, a
     * queued job, another process.
     *
     * Exposed as data on purpose: it is the ASKING side, and an engine that filters
     * natively needs it without ever learning where allowlists live.
     *
     * @return array{userId: int, groups: int[]}
     *
     * @since  2.0.0
     */
    public function principals(): array
    {
        return ['userId' => $this->userId, 'groups' => $this->groups];
    }

    /**
     * Build the two-dimension allowlist predicate.
     *
     * @param string $key Quoted column holding the record id.
     * @param string $usersTable Per-user pivot table.
     * @param string $groupsTable Per-group pivot table.
     * @param string $foreignKey Column in both pivots pointing back at the record.
     *
     *
     * @since  2.0.0
     */
    private function predicate(string $key, string $usersTable, string $groupsTable, string $foreignKey): string
    {
        $users = $this->db->quoteName($usersTable);
        $groups = $this->db->quoteName($groupsTable);
        $fk = $this->db->quoteName($foreignKey);

        // A guest can never appear in a user allowlist, so for guests the dimension
        // collapses to "this record must not have one".
        $userDimension = $this->userId > 0
            ? '(EXISTS (SELECT 1 FROM ' . $users . ' au WHERE au.' . $fk . ' = ' . $key
              . ' AND au.' . $this->db->quoteName('user_id') . ' = ' . $this->userId . ')'
              . ' OR NOT EXISTS (SELECT 1 FROM ' . $users . ' au WHERE au.' . $fk . ' = ' . $key
              . ' AND au.' . $this->db->quoteName('user_id') . ' > 0))'
            : 'NOT EXISTS (SELECT 1 FROM ' . $users . ' au WHERE au.' . $fk . ' = ' . $key
              . ' AND au.' . $this->db->quoteName('user_id') . ' > 0)';

        $groupIn = $this->groups !== [] ? implode(',', $this->groups) : '0';

        $groupDimension =
            '(EXISTS (SELECT 1 FROM ' . $groups . ' ag WHERE ag.' . $fk . ' = ' . $key
            . ' AND ag.' . $this->db->quoteName('usergroup_id') . ' IN (' . $groupIn . '))'
            . ' OR NOT EXISTS (SELECT 1 FROM ' . $groups . ' ag WHERE ag.' . $fk . ' = ' . $key
            . ' AND ag.' . $this->db->quoteName('usergroup_id') . ' > 0))';

        return '(' . $userDimension . ' AND ' . $groupDimension . ')';
    }
}
