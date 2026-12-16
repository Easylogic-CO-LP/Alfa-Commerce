<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * The body of the popup of the orders list's Delete Permanently (OrderDeleteCheck), shown by delete-button.js in the
 * administrator's own popup: the orders that will be deleted, the orders that cannot be with the records that keep each,
 * then what goes with an order and what stays. The popup's header asks the question. Every value is the shop's or the
 * customer's own text, escaped here.
 *
 * @var array $displayData
 *   - array{count: int, orders: array<int, array>} $deleted  How many will be deleted, and the first of them.
 *   - array{count: int, orders: array<int, array>} $kept     How many cannot be, and the first of them.
 *     An order is {number, reference, date, customer, total, kept: string, status: object|null}.
 *   - bool $evidence  Whether one of those kept has records that keep it.
 *   - bool $guests    Whether a guest placed one of those deleted.
 *   - bool $accounts  Whether an account placed one of those deleted.
 */
$groups = array_filter([
    'COM_ALFA_ORDERS_DELETE_LIST_GO' => $displayData['deleted'],
    'COM_ALFA_ORDERS_DELETE_LIST_KEPT' => $displayData['kept'],
], static fn (array $group): bool => $group['count'] > 0);
$says = $displayData['deleted']['count'] === 0 ? [] : array_filter([
    'COM_ALFA_ORDERS_DELETE_SAYS_RECORDS',
    $displayData['guests'] ? 'COM_ALFA_ORDERS_DELETE_SAYS_GUEST' : '',
    'COM_ALFA_ORDERS_DELETE_SAYS_STOCK',
    $displayData['accounts'] ? 'COM_ALFA_ORDERS_DELETE_SAYS_ACCOUNT' : '',
]);
$esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<?php if ($says !== []) : ?>
    <?php // First, so it is in sight on a small screen too, where the rest of the popup scrolls. ?>
    <p><?php echo Text::_('COM_ALFA_DELETE_NO_UNDO'); ?></p>
<?php endif; ?>
<?php foreach ($groups as $heading => $group) : ?>
    <p class="fw-bold mb-1"><?php echo Text::sprintf($heading, $group['count']); ?></p>
    <?php // A long list scrolls on its own, so the other list and what goes with an order stay in sight. ?>
    <ul class="list-group list-group-flush border rounded mb-3" style="max-block-size:11.5rem;overflow:auto">
        <?php foreach ($group['orders'] as $order) : ?>
            <li class="list-group-item py-2">
                <div class="d-flex justify-content-between gap-3">
                    <span>
                        <strong><?php echo $esc($order['number']); ?></strong>
                        <?php if ($order['reference'] !== '') : ?>
                            <span class="text-muted ms-1"><?php echo $esc($order['reference']); ?></span>
                        <?php endif; ?>
                        <span class="ms-1"><?php echo $esc($order['customer']); ?></span>
                    </span>
                    <strong class="text-nowrap"><?php echo $esc($order['total']); ?></strong>
                </div>
                <div class="d-flex justify-content-between align-items-center gap-3 small">
                    <span class="text-muted"><?php echo $esc($order['date']); ?></span>
                    <?php if ($order['status'] !== null) : ?>
                        <span class="badge flex-shrink-0" style="max-inline-size:50%;color:<?php echo $esc($order['status']->color ?? '#000'); ?>;background:<?php echo $esc($order['status']->bg_color ?? '#f0f0f0'); ?>;"><?php echo $esc($order['status']->name); ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($order['kept'] !== '') : ?>
                    <div class="mt-1"><?php echo $esc($order['kept']); ?></div>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
        <?php if ($group['count'] > \count($group['orders'])) : ?>
            <li class="list-group-item py-2 text-muted"><?php echo Text::plural('COM_ALFA_DASHCARD_ATTENTION_LINES_MORE', $group['count'] - \count($group['orders'])); ?></li>
        <?php endif; ?>
    </ul>
<?php endforeach; ?>
<?php if ($displayData['evidence']) : ?>
    <p><?php echo Text::_('COM_ALFA_ORDERS_DELETE_KEPT_WHY'); ?></p>
<?php endif; ?>
<?php if ($says !== []) : ?>
    <ul class="mb-0 ps-3">
        <?php foreach ($says as $sentence) : ?>
            <li><?php echo Text::_($sentence); ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
