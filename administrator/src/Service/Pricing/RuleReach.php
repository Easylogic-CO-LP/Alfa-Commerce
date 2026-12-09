<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Pricing;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Alfa\Component\Alfa\Site\Service\Catalog\NewProducts;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/**
 * Whether a discount or a tax reaches a product, as SQL, by the rule the pricing engine applies: every part of the
 * rule's scope must match, and nothing may take the product out.
 *
 * The product side of a scope is its categories, manufacturers and products (a part with no
 * row, or the "every" row 0, matches every product; a product with no category is reached by nothing, as the loader
 * joins the rules through the product's categories). A discount then leaves out the products and the categories it
 * excludes, a product that counts as new (its own choice first, NewProducts) while the rule leaves new products out,
 * and a product none of whose units takes the rules. A tax has none of these.
 *
 * A discount reaches a product when it reaches a unit of it, as the engine prices the units (PriceDataLoader,
 * DiscountUnits::reaches()): the product itself, while the product's own switch is on and the rule names it whole or
 * names none of it; or a published variant the rule takes in (the product whole or not named, or the variant named)
 * and its exceptions do not leave out, while the variant's own switch takes the rules: set to apply, or as the product
 * with the product's switch on. So a product switched out of every rule is reached through a variant set to take them
 * on its own. An exception naming the product whole leaves it out; one naming a variant leaves that variant out.
 *
 * The shopper side is the place, the customer groups and the customer: here the shopper is the anonymous visitor with
 * no place, the one the price index's default context and the catalogue listing price for, so a rule naming a place or
 * a customer reaches nobody and a rule naming a group reaches the guest's groups only.
 *
 * The one builder of these conditions for everything that counts or lists what a rule reaches: the price check, the
 * discount form's Reach list and its count, its reach check with the stack counts and exclusion counts, and the
 * product list's rule filter; a discount rule's Try on a product names the parts (parts()) that leave a product out.
 * The
 * engine's loader matches the scope by joins of its own (it also returns the matched place and prices a product not
 * saved yet) and reads the exclusions and the new-products choice from the same builders, excludedSql() and
 * NewProducts::reachedByRuleSql().
 *
 * The product's own switch is the product's: a variant set in the Studio to take the rules is priced with them while
 * its product is not, and is not counted here.
 *
 * @since  2.3.0
 */
final class RuleReach
{
    /**
     * A discount rule.
     *
     * @since  2.3.0
     */
    public const DISCOUNT = 'discount';

    /**
     * A tax rule.
     *
     * @since  2.3.0
     */
    public const TAX = 'tax';

    /**
     * The parts of a reach (parts()), each by its name: the product's categories (a product with no category is
     * reached by nothing), manufacturers and products; a discount's unit of the product, its exceptions and its
     * new-products choice; the shopper's place, customer groups and account.
     *
     * @since  2.3.0
     */
    public const PART_CATEGORIES = 'categories';

    /** @since  2.3.0 */
    public const PART_MANUFACTURERS = 'manufacturers';

    /** @since  2.3.0 */
    public const PART_PRODUCTS = 'products';

    /** @since  2.3.0 */
    public const PART_UNIT = 'unit';

    /** @since  2.3.0 */
    public const PART_EXCLUDED = 'excluded';

    /** @since  2.3.0 */
    public const PART_NEW = 'new';

    /** @since  2.3.0 */
    public const PART_PLACES = 'places';

    /** @since  2.3.0 */
    public const PART_GROUPS = 'groups';

    /** @since  2.3.0 */
    public const PART_USERS = 'users';

    /**
     * The scope tables of each kind, with the column that names the rule in them. Both name products.
     *
     * @var array<string, array{categories: string, manufacturers: string, items: string|null, places: string, groups: string, users: string, key: string}>
     *
     * @since  2.3.0
     */
    private const SCOPES = [
        self::DISCOUNT => [
            'categories' => '#__alfa_discount_categories',
            'manufacturers' => '#__alfa_discount_manufacturers',
            'items' => '#__alfa_discount_items',
            'places' => '#__alfa_discount_places',
            'groups' => '#__alfa_discount_usergroups',
            'users' => '#__alfa_discount_users',
            'key' => 'discount_id',
        ],
        self::TAX => [
            'categories' => '#__alfa_tax_categories',
            'manufacturers' => '#__alfa_tax_manufacturers',
            'items' => '#__alfa_tax_items',
            'places' => '#__alfa_tax_places',
            'groups' => '#__alfa_tax_usergroups',
            'users' => '#__alfa_tax_users',
            'key' => 'tax_id',
        ],
    ];

    /**
     * The groups the anonymous visitor is priced with: the "any group" sentinel and the guest group with its parents.
     *
     * @return int[]
     *
     * @since  2.3.0
     */
    public static function guestGroups(): array
    {
        return array_values(array_unique([0, ...PriceContext::customerGroups(customer: new User())]));
    }

    /**
     * The condition that a rule reaches a product for the anonymous visitor: the product side and the shopper side.
     *
     * @param string $kind DISCOUNT or TAX.
     * @param string $ruleId The rule's id as SQL: a quoted column (d.id) or a literal.
     * @param string $itemId The product's id as SQL: a quoted column (a.id) or a literal.
     * @param int[]|null $groupIds The shopper's groups; the guest's when omitted.
     * @param string|null $now The moment a product is judged new at (UTC); the engine's clock when omitted.
     * @param bool $productSwitch Whether the product's own discount rules switch counts: false reads it as on, as for a
     *                            variant set to take the rules on its own, which they reach whatever its product's
     *                            switch.
     * @param bool $productItself Whether the rule must reach the product itself (its unit 0, the price of a product
     *                            with no variant chosen): a discount naming only variants of it does not. False: any
     *                            unit of it.
     *
     * @return string A parenthesised condition.
     *
     * @throws InvalidArgumentException For a kind that is neither.
     *
     * @since  2.3.0
     */
    public static function sql(string $kind, string $ruleId, string $itemId, ?array $groupIds = null, ?string $now = null, bool $productSwitch = true, bool $productItself = false): string
    {
        return '(' . implode(' AND ', self::parts(kind: $kind, ruleId: $ruleId, itemId: $itemId, groupIds: $groupIds, now: $now, productSwitch: $productSwitch, productItself: $productItself)) . ')';
    }

    /**
     * The condition that a rule reaches a product for a shopper, part by part, in the order sql() joins them: each
     * part holds when that part of the rule does not take the product out, and sql() is all of them. What a discount
     * rule's Try on a product names, for each part that does not hold.
     *
     * @param string $kind DISCOUNT or TAX.
     * @param string $ruleId The rule's id as SQL.
     * @param string $itemId The product's id as SQL.
     * @param int[]|null $groupIds The shopper's groups; the guest's when omitted.
     * @param string|null $now The moment a product is judged new at (UTC); the engine's clock when omitted.
     * @param bool $productSwitch Whether the product's own switch counts (see sql()).
     * @param bool $productItself Whether the product itself must be reached, not only a variant of it (see sql()).
     *
     * @return array<string, string> PART_* => a parenthesised condition. A tax has no unit, exceptions or new-products
     *                               part.
     *
     * @throws InvalidArgumentException For a kind that is neither.
     *
     * @since  2.3.0
     */
    public static function parts(string $kind, string $ruleId, string $itemId, ?array $groupIds = null, ?string $now = null, bool $productSwitch = true, bool $productItself = false): array
    {
        $scopes = self::scopes(kind: $kind);
        $groups = implode(',', array_map('intval', $groupIds ?? self::guestGroups())) ?: '0';

        return self::productParts(kind: $kind, ruleId: $ruleId, itemId: $itemId, now: $now, productSwitch: $productSwitch, productItself: $productItself) + [
            self::PART_PLACES => self::scope(scopes: $scopes, table: $scopes['places'], column: 'place_id', ruleId: $ruleId, in: null),
            self::PART_GROUPS => self::scope(scopes: $scopes, table: $scopes['groups'], column: 'usergroup_id', ruleId: $ruleId, in: $groups),
            self::PART_USERS => self::scope(scopes: $scopes, table: $scopes['users'], column: 'user_id', ruleId: $ruleId, in: null),
        ];
    }

    /**
     * The product side alone, for any shopper: the rule's scope takes the product in and nothing takes it out. What
     * a rule's reach over the catalogue is counted and listed by.
     *
     * @param string $kind DISCOUNT or TAX.
     * @param string $ruleId The rule's id as SQL.
     * @param string $itemId The product's id as SQL.
     * @param string|null $now The moment a product is judged new at (UTC); the engine's clock when omitted.
     *
     * @return string A parenthesised condition.
     *
     * @throws InvalidArgumentException For a kind that is neither.
     *
     * @since  2.3.0
     */
    public static function productSql(string $kind, string $ruleId, string $itemId, ?string $now = null): string
    {
        return '(' . implode(' AND ', self::productParts(kind: $kind, ruleId: $ruleId, itemId: $itemId, now: $now)) . ')';
    }

    /**
     * What the rule's scope takes in, before anything is left out: the product has a category, and the rule's
     * categories, manufacturers and (a discount's) products match it. The products a discount excludes, or that are
     * excluded on their own, are counted against this.
     *
     * @param string $kind DISCOUNT or TAX.
     * @param string $ruleId The rule's id as SQL.
     * @param string $itemId The product's id as SQL.
     *
     * @return string A parenthesised condition.
     *
     * @throws InvalidArgumentException For a kind that is neither.
     *
     * @since  2.3.0
     */
    public static function scopeSql(string $kind, string $ruleId, string $itemId): string
    {
        return '(' . implode(' AND ', self::scopeParts(scopes: self::scopes(kind: $kind), ruleId: $ruleId, itemId: $itemId)) . ')';
    }

    /**
     * The condition that a discount rule's own exclusions take a product out: the rule names the product whole, or a
     * category the product is in, under Except. An exception naming one of its variants leaves the product in.
     *
     * @param string $ruleId The rule's id as SQL.
     * @param string $itemId The product's id as SQL.
     * @param string|null $categoryLinks The product-to-category links as SQL (a table or a derived table of its
     *                                   shape); the link table when omitted.
     *
     * @return string A parenthesised condition.
     *
     * @since  2.3.0
     */
    public static function excludedSql(string $ruleId, string $itemId, ?string $categoryLinks = null): string
    {
        $db = self::db();
        $categoryLinks ??= $db->quoteName('#__alfa_items_categories');

        return '(EXISTS (SELECT 1 FROM ' . $db->quoteName('#__alfa_discount_excluded_items', 'xi')
            . ' WHERE ' . $db->quoteName('xi.discount_id') . ' = ' . $ruleId . ' AND ' . $db->quoteName('xi.item_id') . ' = ' . $itemId
            . ' AND ' . $db->quoteName('xi.combination_id') . ' IS NULL)'
            . ' OR EXISTS (SELECT 1 FROM ' . $db->quoteName('#__alfa_discount_excluded_categories', 'xc')
            . ' INNER JOIN ' . $categoryLinks . ' AS ' . $db->quoteName('xic') . ' ON ' . $db->quoteName('xic.item_id') . ' = ' . $itemId
            . ' WHERE ' . $db->quoteName('xc.discount_id') . ' = ' . $ruleId . ' AND ' . $db->quoteName('xc.category_id') . ' = ' . $db->quoteName('xic.category_id') . '))';
    }

    /**
     * The condition that a product's own switch takes it out of every discount rule.
     *
     * @param string $itemId The product's id as SQL.
     *
     * @return string A parenthesised condition.
     *
     * @since  2.3.0
     */
    public static function switchedOffSql(string $itemId): string
    {
        $db = self::db();

        return '(EXISTS (SELECT 1 FROM ' . $db->quoteName('#__alfa_items', 'sw') . ' WHERE ' . $db->quoteName('sw.id') . ' = ' . $itemId
            . ' AND ' . $db->quoteName('sw.discount_rules') . ' = 0))';
    }

    /**
     * The scope tables of a kind.
     *
     * @param string $kind DISCOUNT or TAX.
     *
     * @return array{categories: string, manufacturers: string, items: string|null, places: string, groups: string, users: string, key: string}
     *
     * @throws InvalidArgumentException For a kind that is neither.
     *
     * @since  2.3.0
     */
    private static function scopes(string $kind): array
    {
        return self::SCOPES[$kind] ?? throw new InvalidArgumentException(sprintf('A rule is a %s or a %s, not "%s".', self::DISCOUNT, self::TAX, $kind));
    }

    /**
     * The product side, part by part: the scope takes the product in, and for a discount nothing takes it out: a unit
     * of it takes the rules (unitSql()), not the rule's exclusions, not the rule's new-products choice at the moment.
     *
     * @param string $kind DISCOUNT or TAX.
     * @param string $ruleId The rule's id as SQL.
     * @param string $itemId The product's id as SQL.
     * @param string|null $now The moment a product is judged new at (UTC); the engine's clock when omitted.
     * @param bool $productSwitch Whether the product's own switch counts (see sql()).
     * @param bool $productItself Whether the product itself must be reached, not only a variant of it (see sql()).
     *
     * @return array<string, string> PART_* => a condition.
     *
     * @throws InvalidArgumentException For a kind that is neither.
     *
     * @since  2.3.0
     */
    private static function productParts(string $kind, string $ruleId, string $itemId, ?string $now, bool $productSwitch = true, bool $productItself = false): array
    {
        $parts = self::scopeParts(scopes: self::scopes(kind: $kind), ruleId: $ruleId, itemId: $itemId);

        if ($kind !== self::DISCOUNT) {
            return $parts;
        }

        $db = self::db();

        // The rule's new-products choice is read from the rule's own row beside the product's, in the engine's words.
        return $parts + [
            self::PART_UNIT => self::unitSql(ruleId: $ruleId, itemId: $itemId, productItself: $productItself, productSwitch: $productSwitch),
            self::PART_EXCLUDED => '(NOT ' . self::excludedSql(ruleId: $ruleId, itemId: $itemId) . ')',
            self::PART_NEW => '(EXISTS (SELECT 1 FROM ' . $db->quoteName('#__alfa_discounts', 'nr')
                . ' INNER JOIN ' . $db->quoteName('#__alfa_items', 'ni') . ' ON ' . $db->quoteName('ni.id') . ' = ' . $itemId
                . ' WHERE ' . $db->quoteName('nr.id') . ' = ' . $ruleId
                . ' AND ' . NewProducts::reachedByRuleSql(ruleAlias: 'nr', itemAlias: 'ni', momentSql: $db->quote($now ?? ActiveDateCondition::now())) . '))',
        ];
    }

    /**
     * The condition that a discount rule takes in a unit of a product that takes the rules, as the engine prices it:
     * the product itself, named whole or not named, while the product's own switch is on; or, unless the product
     * itself is asked for, a published variant the rule takes in and does not except whose own switch takes the rules
     * (set to apply, or as the product with the product's switch on).
     *
     * @param string $ruleId The rule's id as SQL.
     * @param string $itemId The product's id as SQL.
     * @param bool $productItself Whether only the product itself counts, not a variant of it.
     * @param bool $productSwitch Whether the product's own switch counts; false reads it as on (see sql()).
     *
     * @since  2.3.0
     */
    private static function unitSql(string $ruleId, string $itemId, bool $productItself = false, bool $productSwitch = true): string
    {
        $db = self::db();
        $productOn = $productSwitch ? 'NOT ' . self::switchedOffSql(itemId: $itemId) : '1 = 1';
        $itself = '(' . $productOn . ' AND ' . self::itselfSql(ruleId: $ruleId, itemId: $itemId) . ')';

        if ($productItself) {
            return $itself;
        }

        return '(' . $itself
            . ' OR EXISTS (SELECT 1 FROM ' . $db->quoteName('#__alfa_item_combinations', 'uc')
            . ' WHERE ' . $db->quoteName('uc.item_id') . ' = ' . $itemId . ' AND ' . $db->quoteName('uc.state') . ' = ' . CombinationState::PUBLISHED
            . ' AND ' . self::variantTakesRulesSql(alias: 'uc', productOn: $productOn)
            . ' AND ' . self::takesVariantSql(ruleId: $ruleId, itemId: $itemId, combinationId: $db->quoteName('uc.id')) . '))';
    }

    /**
     * The condition that a variant's own switch takes the discount rules: set to apply, or as the product while the
     * product's switch is on.
     *
     * @param string $alias The alias of #__alfa_item_combinations in the caller's statement.
     * @param string $productOn The condition that the product's switch is on.
     *
     * @since  2.3.0
     */
    private static function variantTakesRulesSql(string $alias, string $productOn): string
    {
        $switch = self::db()->quoteName($alias . '.discount_rules');

        return '(' . $switch . ' = 1 OR (' . $switch . ' IS NULL AND ' . $productOn . '))';
    }

    /**
     * The condition that a discount rule's own lists take in no unit of a product its scope takes in: it names the
     * product only by variants, and each of them is excepted by the rule, unpublished or not the product's (the save
     * warns of the first). Counted with the rule's own exclusions (DiscountExclusions); the switches are
     * switchedOutSql()'s.
     *
     * @param string $ruleId The rule's id as SQL.
     * @param string $itemId The product's id as SQL.
     *
     * @return string A parenthesised condition.
     *
     * @since  2.3.0
     */
    public static function noUnitSql(string $ruleId, string $itemId): string
    {
        $db = self::db();

        return '(NOT ' . self::itselfSql(ruleId: $ruleId, itemId: $itemId)
            . ' AND NOT EXISTS (SELECT 1 FROM ' . $db->quoteName('#__alfa_item_combinations', 'nc')
            . ' WHERE ' . $db->quoteName('nc.item_id') . ' = ' . $itemId . ' AND ' . $db->quoteName('nc.state') . ' = ' . CombinationState::PUBLISHED
            . ' AND ' . self::takesVariantSql(ruleId: $ruleId, itemId: $itemId, combinationId: $db->quoteName('nc.id')) . '))';
    }

    /**
     * The condition that no unit of a product takes a discount rule by the switches: the product's own switch off for
     * the product itself and its variants that follow it, a variant's own set to excluded. Read beside the rule's own
     * exclusions (excludedSql(), noUnitSql()), it counts the products left out on their own (DiscountExclusions), so
     * the reach and the two exclusion counts never count one product twice or not at all.
     *
     * @param string $ruleId The rule's id as SQL.
     * @param string $itemId The product's id as SQL.
     *
     * @return string A parenthesised condition.
     *
     * @since  2.3.0
     */
    public static function switchedOutSql(string $ruleId, string $itemId): string
    {
        return '(NOT ' . self::unitSql(ruleId: $ruleId, itemId: $itemId) . ')';
    }

    /**
     * The condition that two discount rules, both reaching a product (productSql()), take in one same unit of it that
     * takes the rules: the product itself while its switch is on, or one of its published variants whose own switch
     * takes them. Two rules that name no variant of it take in all of it alike. The Reach panel's "stacks with" counts
     * by it: two rules whose units of a product never meet do not stack on it.
     *
     * @param string $ruleA The one rule's id as SQL.
     * @param string $ruleB The other rule's id as SQL.
     * @param string $itemId The product's id as SQL.
     *
     * @return string A parenthesised condition.
     *
     * @since  2.3.0
     */
    public static function sharedUnitSql(string $ruleA, string $ruleB, string $itemId): string
    {
        $db = self::db();
        $namesVariants = static fn (string $ruleId): string => '(' . implode(' OR ', array_map(
            static fn (string $table): string => 'EXISTS (SELECT 1 FROM ' . $db->quoteName($table, 'sv')
                . ' WHERE ' . $db->quoteName('sv.discount_id') . ' = ' . $ruleId . ' AND ' . $db->quoteName('sv.item_id') . ' = ' . $itemId
                . ' AND ' . $db->quoteName('sv.combination_id') . ' IS NOT NULL)',
            ['#__alfa_discount_items', '#__alfa_discount_excluded_items'],
        )) . ')';
        $variant = $db->quoteName('sc.id');
        $productOn = 'NOT ' . self::switchedOffSql(itemId: $itemId);

        return '((NOT ' . $namesVariants($ruleA) . ' AND NOT ' . $namesVariants($ruleB) . ')'
            . ' OR (' . $productOn . ' AND ' . self::itselfSql(ruleId: $ruleA, itemId: $itemId) . ' AND ' . self::itselfSql(ruleId: $ruleB, itemId: $itemId) . ')'
            . ' OR EXISTS (SELECT 1 FROM ' . $db->quoteName('#__alfa_item_combinations', 'sc')
            . ' WHERE ' . $db->quoteName('sc.item_id') . ' = ' . $itemId . ' AND ' . $db->quoteName('sc.state') . ' = ' . CombinationState::PUBLISHED
            . ' AND ' . self::variantTakesRulesSql(alias: 'sc', productOn: $productOn)
            . ' AND ' . self::takesVariantSql(ruleId: $ruleA, itemId: $itemId, combinationId: $variant)
            . ' AND ' . self::takesVariantSql(ruleId: $ruleB, itemId: $itemId, combinationId: $variant) . '))';
    }

    /**
     * The condition that a discount rule takes in the product itself, its price with no variant chosen: it names the
     * product whole, or names none of it (the scope then decides).
     *
     * @param string $ruleId The rule's id as SQL.
     * @param string $itemId The product's id as SQL.
     *
     * @return string A parenthesised condition.
     *
     * @since  2.3.0
     */
    private static function itselfSql(string $ruleId, string $itemId): string
    {
        $db = self::db();
        $rows = ' FROM ' . $db->quoteName('#__alfa_discount_items', 'ui') . ' WHERE ' . $db->quoteName('ui.discount_id') . ' = ' . $ruleId
            . ' AND ' . $db->quoteName('ui.item_id') . ' = ' . $itemId;

        return '(EXISTS (SELECT 1' . $rows . ' AND ' . $db->quoteName('ui.combination_id') . ' IS NULL) OR NOT EXISTS (SELECT 1' . $rows . '))';
    }

    /**
     * The condition that a discount rule takes in one variant of a product: it takes in the product itself or names
     * that variant, and no exception of it names the variant. The variant's own state and switch are the caller's.
     *
     * @param string $ruleId The rule's id as SQL.
     * @param string $itemId The product's id as SQL.
     * @param string $combinationId The variant's id as SQL.
     *
     * @return string A parenthesised condition.
     *
     * @since  2.3.0
     */
    private static function takesVariantSql(string $ruleId, string $itemId, string $combinationId): string
    {
        $db = self::db();
        $names = static fn (string $table, string $alias): string => 'EXISTS (SELECT 1 FROM ' . $db->quoteName($table, $alias)
            . ' WHERE ' . $db->quoteName($alias . '.discount_id') . ' = ' . $ruleId . ' AND ' . $db->quoteName($alias . '.item_id') . ' = ' . $itemId
            . ' AND ' . $db->quoteName($alias . '.combination_id') . ' = ' . $combinationId . ')';

        return '((' . self::itselfSql(ruleId: $ruleId, itemId: $itemId) . ' OR ' . $names('#__alfa_discount_items', 'tv') . ')'
            . ' AND NOT ' . $names('#__alfa_discount_excluded_items', 'tx') . ')';
    }

    /**
     * What the scope takes in, part by part: the product has a category and the rule's categories match one of them,
     * the rule's manufacturers match the product's, and the rule's products match the product.
     *
     * @param array{categories: string, manufacturers: string, items: string|null, key: string} $scopes The kind's tables.
     * @param string $ruleId The rule's id as SQL.
     * @param string $itemId The product's id as SQL.
     *
     * @return array<string, string> PART_CATEGORIES, PART_MANUFACTURERS and PART_PRODUCTS => a condition.
     *
     * @since  2.3.0
     */
    private static function scopeParts(array $scopes, string $ruleId, string $itemId): array
    {
        $db = self::db();
        $itemCategories = 'SELECT ' . $db->quoteName('ic.category_id') . ' FROM ' . $db->quoteName('#__alfa_items_categories', 'ic')
            . ' WHERE ' . $db->quoteName('ic.item_id') . ' = ' . $itemId;
        $itemManufacturers = 'SELECT ' . $db->quoteName('im.manufacturer_id') . ' FROM ' . $db->quoteName('#__alfa_items_manufacturers', 'im')
            . ' WHERE ' . $db->quoteName('im.item_id') . ' = ' . $itemId;
        $parts = [
            self::PART_CATEGORIES => '(EXISTS (' . $itemCategories . ')'
                . ' AND ' . self::scope(scopes: $scopes, table: $scopes['categories'], column: 'category_id', ruleId: $ruleId, in: $itemCategories) . ')',
            self::PART_MANUFACTURERS => self::scope(scopes: $scopes, table: $scopes['manufacturers'], column: 'manufacturer_id', ruleId: $ruleId, in: $itemManufacturers),
        ];

        if ($scopes['items'] !== null) {
            $parts[self::PART_PRODUCTS] = self::scope(scopes: $scopes, table: $scopes['items'], column: 'item_id', ruleId: $ruleId, in: $itemId);
        }

        return $parts;
    }

    /**
     * One part of a scope: the rule has no row of it, or a row that is the "every" row 0 or names one of the values
     * given (a list, a subquery, or nothing: then only the "every" row matches).
     *
     * @param array{key: string} $scopes The kind's tables.
     * @param string $table The part's table.
     * @param string $column The part's value column.
     * @param string $ruleId The rule's id as SQL.
     * @param string|null $in The values that match, as SQL inside IN (...); null for none besides the "every" row.
     *
     * @since  2.3.0
     */
    private static function scope(array $scopes, string $table, string $column, string $ruleId, ?string $in): string
    {
        $db = self::db();
        $own = $db->quoteName('s.' . $scopes['key']) . ' = ' . $ruleId;
        $value = $db->quoteName('s.' . $column);
        $match = $value . ' = 0' . ($in === null ? '' : ' OR ' . $value . ' IN (' . $in . ')');
        $from = ' FROM ' . $db->quoteName($table, 's') . ' WHERE ' . $own;

        return '(NOT EXISTS (SELECT 1' . $from . ') OR EXISTS (SELECT 1' . $from . ' AND (' . $match . ')))';
    }

    /**
     * The database, for quoting names.
     *
     * @since  2.3.0
     */
    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}
