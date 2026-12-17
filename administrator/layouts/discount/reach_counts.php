<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * A saved discount rule's stored reach check, in its form's card: the moment it was done, the products of its
 * manufacturers its categories leave out, the rules it stacks with on a product, each with the count, and the products
 * of its scope it never reaches (excluded by the rule, or on their own). Rendered on the server for the card and its
 * action (DiscountController::reach()). Read only; checked from the rule as last saved by DiscountReach.
 *
 * @var array $displayData
 *   - array $reach What DiscountReach::of() answered, or the job stored.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$reach = (array) $displayData['reach'];
$e = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
?>
<ul class="list-unstyled mb-0 small">
    <?php if ((string) ($reach['computed_at'] ?? '') !== '') : ?>
        <li class="mb-2 text-muted"><?php echo $e(Text::sprintf('COM_ALFA_DISCOUNT_REACH_CHECKED_ON', HTMLHelper::_('date', (string) $reach['computed_at'], Text::_('DATE_FORMAT_LC5')))); ?></li>
    <?php endif; ?>

    <?php if (($reach['outside'] ?? null) !== null && (int) $reach['outside'] > 0) : ?>
        <li class="mb-2">
            <a href="<?php echo $e((string) $reach['outside_url']); ?>"><?php echo $e(Text::plural('COM_ALFA_DISCOUNT_REACH_OUTSIDE', (int) $reach['outside'])); ?></a>
        </li>
    <?php endif; ?>

    <?php if ((int) $reach['behavior'] === 0) : ?>
        <li class="mb-2 text-muted"><?php echo Text::_('COM_ALFA_DISCOUNT_REACH_ONLY_THIS'); ?></li>
    <?php elseif ($reach['stacks'] === []) : ?>
        <li class="mb-2 text-muted"><?php echo Text::_('COM_ALFA_DISCOUNT_REACH_STACKS_NONE'); ?></li>
    <?php else : ?>
        <?php foreach ($reach['stacks'] as $stack) : ?>
            <li class="mb-2">
                <?php echo $e(Text::plural('COM_ALFA_DISCOUNT_REACH_STACKS', (int) $stack['count'], (string) $stack['name'])); ?>
                <a href="<?php echo $e((string) $stack['url']); ?>"><?php echo Text::_('COM_ALFA_DISCOUNT_REACH_OPEN_RULE'); ?></a>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php $exclusions = (array) ($reach['exclusions'] ?? []); ?>
    <?php if ((int) ($exclusions['by_rule'] ?? 0) > 0 || (int) ($exclusions['own'] ?? 0) > 0) : ?>
        <li class="mb-2" id="discount-exclusions"><?php echo $e(Text::sprintf('COM_ALFA_DISCOUNT_EXCLUSIONS_COUNTS', (int) $exclusions['by_rule'], (int) $exclusions['own'])); ?></li>
    <?php endif; ?>

    <li class="text-muted"><?php echo Text::_('COM_ALFA_DISCOUNT_REACH_NOTE'); ?></li>
</ul>
