<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Pricing;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Model\ItemModel as AdminItemModel;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Alfa\Component\Alfa\Site\Service\Pricing\AppliedDiscount;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceCalculator;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceComputationEngine;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceResult;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use RuntimeException;

/**
 * A discount rule's Try on a product: whether the saved rule lowers one product's price now, for a visitor who is not
 * logged in or a customer of one user group, and if not, every reason why.
 *
 * The answer is the storefront's: the price engine prices the product itself (no variant chosen, one piece) for that
 * visitor as the shop does (PriceCalculator, the shop's default currency, a visitor whose place is not known), and the
 * rule lowers the price when the engine applies it and it takes something off. What it takes off is measured by the
 * same engine: the price with the rules that applied, against the price with the same rules without this one.
 *
 * Why not is read from what the engine was given and did, and from the conditions the engine's own reach is built of
 * (RuleReach::parts(), at the engine's moment, with the visitor's groups): the rule is not published or outside its
 * period; the product is not in its categories, of its manufacturers or among its products; the rule leaves it out
 * under Except, or as a new product; the product is set to take no discount rule; the rule names only variants of it;
 * the rule is for some places, customer groups or customer accounts only; its amount is zero; another rule applies
 * alone on the product (Only this discount); or it applies and takes nothing, its amount not above zero or the price
 * zero without it, by itself or after the rules applied with it (the stacking). Each reason
 * that holds is named. A rule the engine leaves out for none of these is said to be left out without one, never
 * given a reason that is not true.
 *
 * The language tried is the product page's: the name the page gives the rule is its name for the shopper in it.
 *
 * @since  2.3.0
 */
final class DiscountTrial
{
    /**
     * Each part of a reach that does not hold, as a reason. The unit part is told apart below: the product's own
     * switch, or variants alone.
     *
     * @var array<string, string>
     *
     * @since  2.3.0
     */
    private const PART_REASONS = [
        RuleReach::PART_CATEGORIES => 'COM_ALFA_DISCOUNT_TRIAL_CATEGORIES',
        RuleReach::PART_MANUFACTURERS => 'COM_ALFA_DISCOUNT_TRIAL_MANUFACTURERS',
        RuleReach::PART_PRODUCTS => 'COM_ALFA_DISCOUNT_TRIAL_PRODUCTS',
        RuleReach::PART_EXCLUDED => 'COM_ALFA_DISCOUNT_TRIAL_EXCLUDED',
        RuleReach::PART_NEW => 'COM_ALFA_DISCOUNT_TRIAL_NEW',
        RuleReach::PART_PLACES => 'COM_ALFA_DISCOUNT_TRIAL_PLACES',
        RuleReach::PART_GROUPS => 'COM_ALFA_DISCOUNT_TRIAL_GROUPS',
        RuleReach::PART_USERS => 'COM_ALFA_DISCOUNT_TRIAL_USERS',
    ];

    /**
     * The answer: the rule's name for the administrator (rule); what the visitor pays for one (price, '' when the
     * product has no price for him); when the rule lowers it, the price without it (without), what it takes off (took)
     * and the name the product page gives it in the language tried (named), else '' each; every reason it does not
     * (reasons); and the variants of the product it leaves out (notes).
     *
     *   the rule applies and takes 5.00 off    -> lowers true, took 5.00, without 25.00, price 20.00, reasons []
     *   the rule is for Wholesale, tried for a visitor who is not logged in
     *                                          -> lowers false, reasons [It is not for this visitor's user group.]
     *
     * @param DatabaseInterface $db The database.
     * @param int $discountId The saved rule.
     * @param int $itemId The product.
     * @param User $visitor The visitor (SectionTrialVisitor::of()).
     * @param string $visitorName The visitor in words: Not logged in, or the group's name.
     * @param string $language The language tried, lower-snake (SectionTrial::language()).
     *
     * @return array{rule: string, product: string, visitor: string, language: string, lowers: bool, price: string, without: string, took: string, named: string, reasons: list<string>, notes: list<string>}
     *
     * @throws RuntimeException When the rule does not exist.
     *
     * @since  2.3.0
     */
    public static function run(DatabaseInterface $db, int $discountId, int $itemId, User $visitor, string $visitorName, string $language): array
    {
        $rule = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'state', 'publish_up', 'publish_down', 'value', 'behavior']))
                ->from($db->quoteName('#__alfa_discounts'))
                ->where($db->quoteName('id') . ' = ' . $discountId),
        )->loadObject();

        if ($rule === null) {
            throw new RuntimeException('The discount rule ' . $discountId . ' does not exist.');
        }

        $now = ActiveDateCondition::now();
        $context = PriceContext::forIndex(currencyId: Currency::getDefault()->getId(), placeId: 0, usergroupId: 0)
            ->withCustomer(customer: $visitor)
            ->withReferenceDate(referenceDate: $now);
        $answer = [
            'rule' => (string) (PriceAudit::ruleNames(db: $db, kind: RuleReach::DISCOUNT, ids: [$discountId])[$discountId] ?? '') ?: '#' . $discountId,
            'product' => AdminItemModel::nameForStaff(itemId: $itemId),
            'visitor' => $visitorName,
            'language' => MultilingualHelper::languageName(langCode: $language),
            'lowers' => false,
            'price' => '',
            'without' => '',
            'took' => '',
            'named' => '',
            'reasons' => [],
            'notes' => [],
        ];

        // The product page in the language tried: the rule's name for the shopper is read in it.
        $override = MultilingualHelper::getContentLanguageOverride();
        MultilingualHelper::setContentLanguage($language);
        $storefront = MultilingualHelper::readAsStorefront(true);

        try {
            PriceDataLoader::forgetLoaded();
            $result = (new PriceCalculator())->calculate($itemId, 1, $context);
            $data = (new PriceDataLoader())->loadBatch([$itemId], $context);

            if (!$result instanceof PriceResult || !$result->isPriced()) {
                $answer['reasons'] = [Text::_('COM_ALFA_DISCOUNT_TRIAL_NO_PRICE')];

                return $answer;
            }

            $answer['price'] = $result->getTotal()->format();
            $applied = $result->getDiscounts()->getApplied();
            $own = array_values(array_filter($applied, static fn (AppliedDiscount $one): bool => $one->id === $discountId));

            if ($own !== []) {
                // The same engine, the same rules that applied, without this one: what this one takes off.
                $others = array_values(array_filter(
                    $data->getDiscountsFor($itemId),
                    static fn (object $row): bool => (int) $row->id !== $discountId && \in_array((int) $row->id, array_map(static fn (AppliedDiscount $one): int => $one->id, $applied), true),
                ));
                $without = (new PriceComputationEngine())->compute($itemId, 1, $data->getPricesFor($itemId), $others, $data->getTaxesFor($itemId), $context);
                $took = $without->getExactTotalWithTax()->minus($result->getExactTotalWithTax());

                if ($took->isPositive()) {
                    $answer['lowers'] = true;
                    $answer['without'] = $without->getTotal()->format();
                    $answer['took'] = $took->toMoney($result->getCurrency())->format();
                    $answer['named'] = $own[0]->name;
                } else {
                    // It applies and takes nothing: its amount is not above zero (the engine floors it at zero), or the
                    // price is zero without it, by itself or after the rules applied with it.
                    $answer['reasons'] = [Text::_(match (true) {
                        (float) $rule->value <= 0.0 => 'COM_ALFA_DISCOUNT_TRIAL_ZERO',
                        $without->getExactTotalWithTax()->isPositive() => 'COM_ALFA_DISCOUNT_TRIAL_UNNAMED',
                        $others === [] => 'COM_ALFA_DISCOUNT_TRIAL_NOTHING_LEFT',
                        default => 'COM_ALFA_DISCOUNT_TRIAL_STACKING',
                    })];
                }
            } else {
                $answer['reasons'] = self::whyNot(db: $db, rule: $rule, itemId: $itemId, context: $context, now: $now, rows: $data->getDiscountsFor($itemId), applied: $applied);
            }
        } finally {
            MultilingualHelper::readAsStorefront($storefront);
            MultilingualHelper::setContentLanguage($override);
        }

        $except = DiscountUnits::variantsOf(db: $db, discountId: $discountId, itemIds: [$itemId])[$itemId]['except'] ?? [];

        if ($except !== []) {
            $answer['notes'][] = Text::sprintf('COM_ALFA_DISCOUNT_TRIAL_EXCEPT_VARIANTS', implode(', ', $except));
        }

        return $answer;
    }

    /**
     * Every reason the engine does not apply the rule to the product itself for the visitor.
     *
     * @param DatabaseInterface $db The database.
     * @param object $rule The rule's row: id, state, publish_up, publish_down, value, behavior.
     * @param int $itemId The product.
     * @param PriceContext $context The visitor's context.
     * @param string $now The engine's moment.
     * @param list<object> $rows The rules the engine was given for the product itself, in their order.
     * @param list<AppliedDiscount> $applied The rules it applied.
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    private static function whyNot(DatabaseInterface $db, object $rule, int $itemId, PriceContext $context, string $now, array $rows, array $applied): array
    {
        $discountId = (int) $rule->id;
        $reasons = [];

        if ((int) $rule->state !== 1) {
            $reasons[] = Text::_('COM_ALFA_DISCOUNT_TRIAL_UNPUBLISHED');
        }

        $period = RulePeriod::status(publishUp: $rule->publish_up, publishDown: $rule->publish_down, now: $now);

        if ($period !== RulePeriod::ACTIVE) {
            $reasons[] = Text::_($period === RulePeriod::EXPIRED ? 'COM_ALFA_DISCOUNT_TRIAL_EXPIRED' : 'COM_ALFA_DISCOUNT_TRIAL_UPCOMING');
        }

        // The engine's own conditions, part by part, at its moment and for the visitor's groups: the product itself.
        $parts = RuleReach::parts(kind: RuleReach::DISCOUNT, ruleId: (string) $discountId, itemId: (string) $itemId, groupIds: $context->getUserGroups(), now: $now, productItself: true)
            + ['switched' => '(NOT ' . RuleReach::switchedOffSql(itemId: (string) $itemId) . ')'];
        $held = (array) $db->setQuery(
            'SELECT ' . implode(', ', array_map(
                static fn (string $name, string $condition): string => 'CASE WHEN ' . $condition . ' THEN 1 ELSE 0 END AS ' . $db->quoteName($name),
                array_keys($parts),
                $parts,
            )),
        )->loadAssoc();
        $holds = static fn (string $part): bool => (int) ($held[$part] ?? 0) === 1;

        foreach (self::PART_REASONS as $part => $key) {
            if (!$holds($part)) {
                $reasons[] = Text::_($key);
            }
        }

        if (!$holds(RuleReach::PART_UNIT)) {
            if (!$holds('switched')) {
                $reasons[] = Text::_('COM_ALFA_DISCOUNT_TRIAL_SWITCHED_OFF');
            }

            $only = DiscountUnits::variantsOf(db: $db, discountId: $discountId, itemIds: [$itemId])[$itemId]['only'] ?? [];

            if ($only !== []) {
                $reasons[] = Text::sprintf('COM_ALFA_DISCOUNT_TRIAL_VARIANTS_ONLY', implode(', ', $only));
            }
        }

        if ($reasons !== []) {
            return $reasons;
        }

        // The engine was given the rule: what it did with it.
        if (\in_array($discountId, array_map(static fn (object $row): int => (int) $row->id, $rows), true)) {
            // The engine skips a rule whose amount is zero.
            if ((float) $rule->value === 0.0) {
                return [Text::_('COM_ALFA_DISCOUNT_TRIAL_ZERO')];
            }

            $alone = array_values(array_filter($rows, static fn (object $row): bool => (int) $row->behavior === 0 && (int) $row->id !== $discountId
                && \in_array((int) $row->id, array_map(static fn (AppliedDiscount $one): int => $one->id, $applied), true)));

            if ($alone !== []) {
                $name = PriceAudit::ruleNames(db: $db, kind: RuleReach::DISCOUNT, ids: [(int) $alone[0]->id])[(int) $alone[0]->id] ?? '';

                return [Text::sprintf('COM_ALFA_DISCOUNT_TRIAL_ALONE', $name !== '' ? $name : '#' . (int) $alone[0]->id)];
            }
        }

        return [Text::_('COM_ALFA_DISCOUNT_TRIAL_UNNAMED')];
    }
}
