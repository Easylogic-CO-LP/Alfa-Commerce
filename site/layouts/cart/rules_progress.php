<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * Cart rules progress: the nudge surface. Renders the engine's
 * distance-to-eligibility structure for the near-miss rules worth showing
 * (already filtered by CartRules::displayableProgress()):
 *
 *   - amount goals   -> milestone bar ("X more to unlock ...")
 *   - group goals    -> checklist rows (✔ / ○ + "add N more")
 *
 * Heterogeneous conditions are never blended into one percentage. Applied
 * rules do not appear here; their totals row is the celebration. Reusable:
 * the cart page and the mini-cart render the same layout.
 *
 * @var array $displayData ['rules' => object[] (pre-filtered engine structure),
 *                          'currency' => \Alfa\Component\Alfa\Site\Service\Pricing\Currency]
 */

use Alfa\Component\Alfa\Site\Helper\CartShows;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Language\Text;

defined('_JEXEC') or die;

$rules    = $displayData['progress'] ?? [];
$currency = $displayData['currency'] ?? null;

if ($rules === [] || $currency === null) {
    return;
}

// An amount goal states what the cart's goods come to, so it shows only where the cart shows its subtotal; a rule
// with nothing else to show is then left out.
$amountGoals = CartShows::options()->subtotal;
$rules = $amountGoals ? $rules : array_values(array_filter($rules, static fn (object $rule): bool => !empty($rule->groups)));

if ($rules === []) {
    return;
}

$money = static fn (float $amount): string => Money::of($amount, $currency)->format();
?>
<div class="cart-rules-progress">
    <?php foreach ($rules as $rule): ?>
        <?php // Its look is cart.css, from the shop's palette, light and dark; the marks are hidden from screen
              // readers, as the words say it all. ?>
        <div class="cart-rule-goal">
            <div class="cart-rule-goal-title">
                <span aria-hidden="true">🔒</span> <?php echo htmlspecialchars($rule->name, ENT_QUOTES, 'UTF-8'); ?>
            </div>

            <?php // Amount goal -> milestone bar?>
            <?php if ($amountGoals && $rule->min_amount !== null && !$rule->min_amount->satisfied):
                // The two amounts the engine compared, in minor units: the bar
                // is full only when nothing remains, and the goal shown is the
                // amount that reaches the rule.
                $current = Money::of((float) $rule->min_amount->current, $currency);
                $target = $current->add(Money::of((float) $rule->min_amount->remaining, $currency));
                $percent = $target->getMinorUnits() > $current->getMinorUnits()
                    ? min(99, intdiv(max(0, $current->getMinorUnits()) * 100, $target->getMinorUnits()))
                    : 100;
                ?>
                <div class="cart-rule-goal-amount">
                    <div class="cart-rule-goal-remaining">
                        <?php echo Text::sprintf('COM_ALFA_CARTRULE_PROGRESS_AMOUNT_REMAINING', $money((float) $rule->min_amount->remaining)); ?>
                    </div>
                    <div class="cart-rule-goal-bar" aria-hidden="true">
                        <div class="cart-rule-goal-bar-fill" style="width:<?php echo $percent; ?>%;"></div>
                    </div>
                    <div class="cart-rule-goal-figures">
                        <?php echo $current->format(); ?> / <?php echo $target->format(); ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php // Group goals -> checklist rows?>
            <?php if (!empty($rule->groups)): ?>
                <ul class="cart-rule-goal-checklist">
                    <?php foreach ($rule->groups as $i => $group): ?>
                        <li<?php echo $group->satisfied ? ' data-done' : ''; ?>>
                            <span aria-hidden="true"><?php echo $group->satisfied ? '✔' : '○'; ?></span>
                            <?php if ($group->satisfied): ?>
                                <?php echo Text::sprintf('COM_ALFA_CARTRULE_PROGRESS_GROUP_DONE', $i + 1); ?>
                            <?php else: ?>
                                <?php echo Text::plural('COM_ALFA_CARTRULE_PROGRESS_GROUP_ADD', (int) $group->remaining, $i + 1); ?>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
