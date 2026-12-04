<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemLabels;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * What makes a product new: first the product's own choice (its new_label column, the New label on its Labels tab):
 * always new, never new, or as the shop. As the shop, a product counts as new from its date (the day it was made, or
 * the day it was published, its publish-up date, the day it was made for a product published at once: the shop's
 * Counted from, Options > General > Products) until the first of these that it has: a date of its own (its new_until
 * column, New until on its Labels tab), else its date plus the days its categories give it (its category_new_days
 * column, kept by CategoryNewDays from the categories' days), else its date plus the shop's days (Options > General >
 * Products, 0 = none). The one answer for every use: the storefront's "New" label, the New arrivals filter and its
 * menu preset (the REST filter[new] too), the discount rules that leave new products out (a rule may use the shop's
 * days or days of its own; a product's choice and its own date stand either way, a rule's own days take the place of
 * the categories' and the shop's) and the price index periods that end when a product stops being new.
 *
 * Every answer is read from the product's own row: its choice, its date, its own date and the days of its categories
 * are columns of it, and the shop's days and Counted from are the Options, so a list asks no query of its own for it.
 *
 * A product with no day stored to count from (no day it was made, and, counted from the day it was published, no
 * publish-up date either) has no date, and is new only when it chose to be or has a date of its own. Every date is UTC, as it is stored, and the clock is the pricing engine's (ActiveDateCondition::now()).
 *
 * @since  2.3.0
 */
final class NewProducts
{
    /**
     * Counted from the day the product was made.
     *
     * @since  2.3.0
     */
    public const FROM_CREATED = 'created';

    /**
     * Counted from the day the product was published (its publish-up date, else the day it was made).
     *
     * @since  2.3.0
     */
    public const FROM_PUBLISHED = 'published';

    /**
     * The shop's days setting.
     *
     * @since  2.3.0
     */
    public const PARAM_DAYS = 'new_product_days';

    /**
     * The shop's counted-from setting.
     *
     * @since  2.3.0
     */
    public const PARAM_FROM = 'new_product_from';

    /**
     * The product's column of its own date: it counts as new until this moment (UTC), whatever the days; NULL for the
     * days.
     *
     * @since  2.3.0
     */
    public const UNTIL_COLUMN = 'new_until';

    /**
     * The product's column of the days its categories give it (CategoryNewDays); NULL for the shop's days.
     *
     * @since  2.3.0
     */
    public const CATEGORY_DAYS_COLUMN = 'category_new_days';

    /**
     * The days a product counts as new for the shop; 0 when the shop does not count products as new.
     *
     * @since  2.3.0
     */
    public static function days(): int
    {
        return max(0, (int) ComponentHelper::getParams('com_alfa')->get(self::PARAM_DAYS, 0));
    }

    /**
     * From which date the shop counts: FROM_CREATED or FROM_PUBLISHED.
     *
     * @since  2.3.0
     */
    public static function countedFrom(): string
    {
        return (string) ComponentHelper::getParams('com_alfa')->get(self::PARAM_FROM, self::FROM_CREATED) === self::FROM_PUBLISHED ? self::FROM_PUBLISHED : self::FROM_CREATED;
    }

    /**
     * The date a product is counted from, as stored (UTC): its publish-up date else the day it was made, or the day it
     * was made alone, by the shop's setting; null when it has none.
     *
     * @param string|null $created When the product was made.
     * @param string|null $publishUp Its publish-up date.
     * @param string|null $from FROM_CREATED or FROM_PUBLISHED; the shop's setting when omitted.
     *
     * @since  2.3.0
     */
    public static function date(?string $created, ?string $publishUp, ?string $from = null): ?string
    {
        $from ??= self::countedFrom();

        return $from === self::FROM_PUBLISHED ? (self::moment($publishUp) ?? self::moment($created)) : self::moment($created);
    }

    /**
     * A stored moment, or null for none (empty, or the zero date).
     *
     * @param string|null $date The moment as stored.
     *
     * @since  2.3.0
     */
    private static function moment(?string $date): ?string
    {
        return $date === null || trim($date) === '' || (int) $date <= 0 ? null : $date;
    }

    /**
     * The moment a product stops being new (UTC, Y-m-d H:i:s): its own date, else its date plus the days (its
     * categories', else the ones given, else the shop's); null when it has neither, the days are none, or the product
     * chose always or never to be new (no moment changes that).
     *
     * @param string|null $created When the product was made.
     * @param string|null $publishUp Its publish-up date.
     * @param int|null $days The shop's days; the Options' when omitted.
     * @param string|null $from FROM_CREATED or FROM_PUBLISHED; the shop's setting when omitted.
     * @param mixed $choice The product's choice as stored (its new_label column); null as the shop.
     * @param string|null $ownUntil Its own date (its new_until column); null for none.
     * @param int|null $categoryDays The days its categories give it (its category_new_days column); null for none.
     *
     * @since  2.3.0
     */
    public static function until(?string $created, ?string $publishUp, ?int $days = null, ?string $from = null, mixed $choice = null, ?string $ownUntil = null, ?int $categoryDays = null): ?string
    {
        if (ItemLabels::newChoice($choice) !== null) {
            return null;
        }

        $own = self::moment($ownUntil);

        if ($own !== null) {
            return Factory::getDate($own)->toSql();
        }

        $days = $categoryDays ?? $days ?? self::days();
        $date = self::date(created: $created, publishUp: $publishUp, from: $from);

        if ($date === null || $days <= 0) {
            return null;
        }

        return Factory::getDate($date)->modify('+' . $days . ' days')->toSql();
    }

    /**
     * Whether a product is new at a moment: as it chose, always or never; as the shop, its date has come (a product
     * with no date and a date of its own has come to it) and the moment it stops being new has not.
     *
     * @param string|null $created When the product was made.
     * @param string|null $publishUp Its publish-up date.
     * @param int|null $days The shop's days; the Options' when omitted.
     * @param string|null $now The moment (UTC); the engine's clock when omitted.
     * @param string|null $from FROM_CREATED or FROM_PUBLISHED; the shop's setting when omitted.
     * @param mixed $choice The product's choice as stored (its new_label column); null as the shop.
     * @param string|null $ownUntil Its own date (its new_until column); null for none.
     * @param int|null $categoryDays The days its categories give it (its category_new_days column); null for none.
     *
     * @since  2.3.0
     */
    public static function isNew(?string $created, ?string $publishUp, ?int $days = null, ?string $now = null, ?string $from = null, mixed $choice = null, ?string $ownUntil = null, ?int $categoryDays = null): bool
    {
        $chose = ItemLabels::newChoice($choice);

        if ($chose !== null) {
            return $chose === ItemLabels::NEW_ALWAYS;
        }

        $until = self::until(created: $created, publishUp: $publishUp, days: $days, from: $from, ownUntil: $ownUntil, categoryDays: $categoryDays);

        if ($until === null) {
            return false;
        }

        $now ??= ActiveDateCondition::now();
        $date = self::date(created: $created, publishUp: $publishUp, from: $from);

        return ($date === null || $now >= $date) && $now < $until;
    }

    /**
     * Whether a product row is new at a moment, from the columns it carries (created, publish_up, new_label, new_until,
     * category_new_days): the catalogue's rows and the product page's carry them all.
     *
     * @param object $item The product's row.
     * @param string|null $now The moment (UTC); the engine's clock when omitted.
     *
     * @since  2.3.0
     */
    public static function isItemNew(object $item, ?string $now = null): bool
    {
        $categoryDays = $item->{self::CATEGORY_DAYS_COLUMN} ?? null;

        return self::isNew(
            created: $item->created ?? null,
            publishUp: $item->publish_up ?? null,
            now: $now,
            choice: $item->{ItemLabels::NEW_COLUMN} ?? null,
            ownUntil: $item->{self::UNTIL_COLUMN} ?? null,
            categoryDays: $categoryDays === null || $categoryDays === '' ? null : (int) $categoryDays,
        );
    }

    /**
     * The date a product is counted from, as SQL over the items table.
     *
     * @param string $itemAlias The items table's alias.
     * @param string|null $from FROM_CREATED or FROM_PUBLISHED; the shop's setting when omitted.
     *
     * @since  2.3.0
     */
    public static function dateSql(string $itemAlias, ?string $from = null): string
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $created = $db->quoteName($itemAlias . '.created');
        $publishUp = $db->quoteName($itemAlias . '.publish_up');

        return ($from ?? self::countedFrom()) === self::FROM_PUBLISHED
            ? 'COALESCE(NULLIF(' . $publishUp . ", '0000-00-00 00:00:00'), " . $created . ')'
            : $created;
    }

    /**
     * The moment a product stops being new, as SQL over the items table: its own date, else its date plus the days
     * given; NULL when it has neither (no own date and no date, or no days given).
     *
     * @param string $itemAlias The items table's alias.
     * @param string|null $daysSql The days, as SQL (a literal, a column, or an expression of both); null for none.
     * @param string|null $from FROM_CREATED or FROM_PUBLISHED; the shop's setting when omitted.
     *
     * @since  2.3.0
     */
    public static function endSql(string $itemAlias, ?string $daysSql, ?string $from = null): string
    {
        $own = Factory::getContainer()->get(DatabaseInterface::class)->quoteName($itemAlias . '.' . self::UNTIL_COLUMN);

        return $daysSql === null
            ? $own
            : 'COALESCE(' . $own . ', DATE_ADD(' . self::dateSql(itemAlias: $itemAlias, from: $from) . ', INTERVAL ' . $daysSql . ' DAY))';
    }

    /**
     * The days a product counts as new for as the shop has them, as SQL over the items table: the days its categories
     * give it, else the shop's (none at 0); NULL when neither gives any.
     *
     * @param string $itemAlias The items table's alias.
     *
     * @since  2.3.0
     */
    public static function shopDaysSql(string $itemAlias): string
    {
        $categoryDays = Factory::getContainer()->get(DatabaseInterface::class)->quoteName($itemAlias . '.' . self::CATEGORY_DAYS_COLUMN);
        $shopDays = self::days();

        return $shopDays > 0 ? 'COALESCE(' . $categoryDays . ', ' . $shopDays . ')' : $categoryDays;
    }

    /**
     * The SQL condition that a product is within its new period at a moment: its date has come (a product with no date
     * has come to it) and the moment it stops being new ({@see self::endSql()}) has not. Never NULL: a product with
     * neither an own date nor a date and days is not within.
     *
     * @param string $itemAlias The items table's alias.
     * @param string|null $daysSql The days, as SQL; null for none (only an own date counts then).
     * @param string $momentSql The moment, as quoted SQL (UTC).
     * @param string|null $from FROM_CREATED or FROM_PUBLISHED; the shop's setting when omitted.
     *
     * @since  2.3.0
     */
    public static function withinSql(string $itemAlias, ?string $daysSql, string $momentSql, ?string $from = null): string
    {
        $date = self::dateSql(itemAlias: $itemAlias, from: $from);

        return '(COALESCE(' . $date . ' <= ' . $momentSql . ', 1) AND COALESCE(' . self::endSql(itemAlias: $itemAlias, daysSql: $daysSql, from: $from) . ' > ' . $momentSql . ', 0))';
    }

    /**
     * The SQL condition that a product counts as new at a moment: it chose always, or it chose nothing (as the shop)
     * and is within its new period by its own date, else by the days given. Never NULL, so it can be negated: a product
     * with no own date and no date, or no own date and days of 0 or less, is new only when it chose always.
     *
     * @param string $itemAlias The items table's alias.
     * @param string|null $daysSql The days, as SQL (the shop's as {@see self::shopDaysSql()} gives them, or a rule's own
     *                             column); null for none.
     * @param string $momentSql The moment, as quoted SQL (UTC).
     * @param string|null $from FROM_CREATED or FROM_PUBLISHED; the shop's setting when omitted.
     *
     * @since  2.3.0
     */
    public static function newSql(string $itemAlias, ?string $daysSql, string $momentSql, ?string $from = null): string
    {
        $choice = Factory::getContainer()->get(DatabaseInterface::class)->quoteName($itemAlias . '.' . ItemLabels::NEW_COLUMN);

        return '(COALESCE(' . $choice . ', -1) = ' . ItemLabels::NEW_ALWAYS . ' OR (' . $choice . ' IS NULL AND '
            . self::withinSql(itemAlias: $itemAlias, daysSql: $daysSql, momentSql: $momentSql, from: $from) . '))';
    }

    /**
     * The SQL condition that a product counts as new for the shop at a moment: its choice, else its own date, else the
     * days of its categories, else the shop's days, counted from the shop's counted-from setting. The New arrivals
     * filter reads it.
     *
     * @param string $itemAlias The items table's alias.
     * @param string $momentSql The moment, as quoted SQL (UTC).
     *
     * @since  2.3.0
     */
    public static function shopNewSql(string $itemAlias, string $momentSql): string
    {
        return self::newSql(itemAlias: $itemAlias, daysSql: self::shopDaysSql(itemAlias: $itemAlias), momentSql: $momentSql);
    }

    /**
     * The SQL condition that a discount rule does not leave a product out as new at a moment: the rule reaches new
     * products, or the product does not count as new by the days the rule names (the shop's, its categories' first, or
     * the rule's own), its own choice and its own date first: a product always new is left out whatever its age, one
     * never new is reached however recent, one with a date of its own is new until it. A product with no items row (one
     * not saved yet, on a LEFT JOIN) is reached. The one wording of the rule's new-products choice: the pricing engine's
     * loader and the reach counts both read it.
     *
     * @param string $ruleAlias The discounts table's alias.
     * @param string $itemAlias The items table's alias.
     * @param string $momentSql The moment, as quoted SQL (UTC).
     *
     * @since  2.3.0
     */
    public static function reachedByRuleSql(string $ruleAlias, string $itemAlias, string $momentSql): string
    {
        $shop = 'NOT ' . self::shopNewSql(itemAlias: $itemAlias, momentSql: $momentSql);
        $own = 'NOT ' . self::newSql(itemAlias: $itemAlias, daysSql: $ruleAlias . '.new_days', momentSql: $momentSql);

        return '(' . $itemAlias . '.id IS NULL OR ((' . $ruleAlias . '.new_products <> 1 OR ' . $shop . ') AND (' . $ruleAlias . '.new_products <> 2 OR ' . $own . ')))';
    }
}
