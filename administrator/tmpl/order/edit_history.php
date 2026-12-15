<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */
/**
 * Order Activity Timeline
 *
 * Single data source: order_activity_log (unified event table)
 * Every event has a status snapshot; no separate status table needed.
 *
 * Data: $this->activityLog (from OrderModel::getOrderActivityLog()), newest
 * first, at most OrderModel::HISTORY_SHOWN (a display limit); $this->activityTotal,
 * how many the order has, so the tab says when it shows fewer. Each line is read from its stored event and context through
 * OrderHistoryHelper::line(); the stored summary where the context lacks the
 * facts. A status change says its note to the customer and whether the customer
 * is e-mailed; the e-mail's own entry says who it reached and when, with the
 * note it carried; the status e-mail sent again by staff and a save of the
 * internal note read as such.
 *
 * @package    Alfa Commerce
 * @since  1.0.0
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\OrderHistoryHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderLabels;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentMoney;
use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;

$log = $this->activityLog ?? [];
$logTotal = (int) ($this->activityTotal ?? \count($log));

// Event metadata: icons, colors per entity type
$entityMeta = [
	'order'    => ['icon' => 'icon-file-alt', 'color' => 'secondary', 'label' => 'COM_ALFA_ORDER_HISTORY_ENTITY_ORDER'],
	'item'     => ['icon' => 'icon-cube',     'color' => 'primary',   'label' => 'COM_ALFA_ITEMS'],
	'payment'  => ['icon' => 'icon-credit',   'color' => 'success',   'label' => 'COM_ALFA_PAYMENTS'],
	'shipment' => ['icon' => 'icon-cubes',    'color' => 'info',      'label' => 'COM_ALFA_SHIPMENTS'],
	'coupon'   => ['icon' => 'icon-tag',      'color' => 'warning',   'label' => 'COM_ALFA_ORDER_HISTORY_ENTITY_COUPON'],
];

// Action part -> badge color
$actionColors = [
	'created'            => 'secondary',
	'edited'             => 'info',
	'added'              => 'success',
	'deleted'            => 'danger',
	'captured'           => 'success',
	'refunded'           => 'dark',
	'failed'             => 'danger',
	'tracking_updated'   => 'info',
	'delivered'          => 'success',
	// A status change with its note, and the e-mails it and staff send: told apart at a glance.
	'status_changed'     => 'primary',
	'transition_refused' => 'danger',
	'email_sent'         => 'success',
	'email_resent'       => 'info',
	'email_held'         => 'warning',
	'email_failed'       => 'danger',
	'email_skipped'      => 'warning',
];
?>

<div class="row mt-3">
    <div class="col-12">

        <!-- Header + Filters -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h3 class="mb-0">
                <span class="icon-clock me-2"></span>
				<?php echo Text::_('COM_ALFA_ORDER_HISTORY'); ?>
            </h3>
            <div class="btn-group btn-group-sm flex-wrap" role="group" id="tl-filter">
                <button type="button" class="btn btn-outline-secondary active" data-filter="all">
					<?php echo Text::_('JALL'); ?>
                </button>
				<?php foreach ($entityMeta as $entityKey => $meta) : ?>
                    <button type="button" class="btn btn-outline-<?php echo $meta['color']; ?>" data-filter="<?php echo $entityKey; ?>">
                        <span class="<?php echo $meta['icon']; ?>"></span> <?php echo Text::_($meta['label']); ?>
                    </button>
				<?php endforeach; ?>
            </div>
        </div>

		<?php if (empty($log)) : ?>
            <div class="alert alert-info">
				<?php echo Text::_('COM_ALFA_NO_HISTORY'); ?>
            </div>
		<?php else : ?>
            <div class="tl">
				<?php foreach ($log as $entry) :
					// Parse "entity.action" from event column
					$parts  = explode('.', $entry->event, 2);
					$entity = $parts[0] ?? 'order';
					$action = $parts[1] ?? '';
					$meta   = $entityMeta[$entity] ?? ['icon' => 'icon-info', 'color' => 'secondary'];
					$aColor = $actionColors[$action] ?? 'secondary';

					// Context JSON
					$context    = !empty($entry->context) ? json_decode($entry->context, true) : null;
					$hasContext = !empty($context);

					// A credit's shipping and fee choices:
					// read as a table, never as raw JSON.
					$isCreditCharges = $entry->event === 'document.credit_charges' && \is_array($context);
					?>
                    <div class="tl-row" data-entity="<?php echo $this->escape($entity); ?>">

                        <!-- Marker -->
                        <div class="tl-marker bg-<?php echo $meta['color']; ?>">
                            <span class="<?php echo $meta['icon']; ?>"></span>
                        </div>

                        <!-- Card -->
                        <div class="tl-card">
                            <!-- Top: badges + status pill + timestamp -->
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
									<span class="badge bg-<?php echo $aColor; ?>">
										<?php echo $this->escape(OrderLabels::historyAction($action)); ?>
									</span>
                                    <?php // -emphasis / -subtle flip with the admin colour scheme; the plain
                                    // contextual pair is tuned for a light page and drops to
                                    // 1.86:1 on a dark card. ?>
                                    <span class="badge text-<?php echo $meta['color']; ?>-emphasis border border-<?php echo $meta['color']; ?>-subtle">
										<?php echo $this->escape(OrderLabels::historyEntity($entity)); ?>
									</span>
									<?php if (!empty($entry->status_name)) : ?>
                                        <span class="badge bg-body-tertiary text-body-emphasis border ms-1" title="<?php echo Text::_('COM_ALFA_ORDER_STATUS_AT_TIME'); ?>">
											<?php echo $this->escape($entry->status_name); ?>
										</span>
									<?php endif; ?>
                                </div>
                                <small class="text-muted text-nowrap ms-3">
									<?php echo HTMLHelper::_('date', $entry->created, Text::_('DATE_FORMAT_LC2')); ?>
                                </small>
                            </div>

                            <!-- Summary -->
                            <div class="tl-summary mt-1">
								<?php if ($isCreditCharges) : ?>
									<?php echo Text::sprintf(
										'COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_SUMMARY',
										$this->escape((string) ($context['number'] ?? '')),
										$this->escape((string) ($context['corrected'] ?? '')),
									); ?>
								<?php else : ?>
									<?php echo $this->escape(OrderHistoryHelper::line($entry, $this->order)); ?>
								<?php endif; ?>
                            </div>

                            <!-- Actor + expand -->
                            <div class="d-flex justify-content-between align-items-center mt-1">
                                <small class="text-muted">
									<?php if (!empty($entry->employee_name)) : ?>
                                        <span class="icon-user"></span>
										<?php echo $this->escape($entry->employee_name); ?>
									<?php endif; ?>
                                </small>
								<?php if ($hasContext) : ?>
                                    <button type="button"
                                            class="btn btn-sm btn-link p-0 text-muted tl-toggle"
                                            data-target="ctx-<?php echo (int) $entry->id; ?>">
										<?php echo Text::_('COM_ALFA_VIEW_DETAILS'); ?>
                                        <span class="icon-chevron-down"></span>
                                    </button>
								<?php endif; ?>
                            </div>

                            <!-- Expandable context -->
							<?php if ($hasContext) : ?>
                                <div class="tl-ctx" id="ctx-<?php echo (int) $entry->id; ?>" style="display:none;">
									<?php
									// Diff events (edited) have {field: {from, to}} structure
									// Snapshot events (added, deleted, created) have flat key-value
									$isDiff = ($action === 'edited');
									?>
									<?php if ($isDiff) : ?>
                                        <!-- Changes diff table -->
                                        <div class="table-responsive">
                                        <table class="table table-sm table-bordered mb-0 mt-2 fold" style="font-size:.85em;">
                                            <thead>
                                            <tr><th><?php echo Text::_('COM_ALFA_FIELD'); ?></th><th><?php echo Text::_('COM_ALFA_BEFORE'); ?></th><th><?php echo Text::_('COM_ALFA_AFTER'); ?></th></tr>
                                            </thead>
                                            <tbody>
											<?php foreach ($context as $field => $diff) :
												if (!is_array($diff)) continue;
												$fromDisplay = $diff['from_name'] ?? $diff['from'] ?? '-';
												$toDisplay   = $diff['to_name'] ?? $diff['to'] ?? '-';
												if (is_array($fromDisplay)) $fromDisplay = json_encode($fromDisplay);
												if (is_array($toDisplay)) $toDisplay = json_encode($toDisplay);
												?>
                                                <tr>
                                                    <td class="fw-bold"><?php echo $this->escape(OrderHistoryHelper::fieldLabel(name: (string) $field)); ?></td>
                                                    <td class="text-danger" data-cell-label="<?php echo $this->escape(Text::_('COM_ALFA_BEFORE')); ?>"><?php echo $this->escape($fromDisplay); ?></td>
                                                    <td class="text-success" data-cell-label="<?php echo $this->escape(Text::_('COM_ALFA_AFTER')); ?>"><?php echo $this->escape($toDisplay); ?></td>
                                                </tr>
											<?php endforeach; ?>
                                            </tbody>
                                        </table>
                                        </div>
									<?php elseif ($isCreditCharges) : ?>
										<?php
										// Gross amounts at the corrected document's frozen scale.
										$money = DocumentMoney::formatter((object) ['currency_scale' => (int) $context['scale']]);
										?>
                                        <!-- A credit's shipping and fee choices -->
                                        <div class="table-responsive">
                                        <table class="table table-sm table-bordered mb-0 mt-2 credit-charges fold" style="font-size:.85em;">
                                            <caption class="caption-top pb-1">
												<?php echo Text::sprintf('COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_CURRENCY', $this->escape((string) ($context['currency'] ?? ''))); ?>
                                            </caption>
                                            <thead>
                                            <tr>
                                                <th scope="col"><?php echo $this->escape(Text::_('COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_CHARGE')); ?></th>
                                                <th scope="col" class="text-end"><?php echo $this->escape(Text::_('COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_ORIGINAL')); ?></th>
                                                <th scope="col" class="text-end"><?php echo $this->escape(Text::_('COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_CREDITED_BEFORE')); ?></th>
                                                <th scope="col" class="text-end"><?php echo $this->escape(Text::_('COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_AVAILABLE_BEFORE')); ?></th>
                                                <th scope="col"><?php echo $this->escape(Text::_('COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_DECISION')); ?></th>
                                                <th scope="col" class="text-end"><?php echo $this->escape(Text::_('COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_CREDITED_NOW')); ?></th>
                                                <th scope="col" class="text-end"><?php echo $this->escape(Text::_('COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_REMAINING_AFTER')); ?></th>
                                            </tr>
                                            </thead>
                                            <tbody>
											<?php foreach ((array) ($context['entries'] ?? []) as $row) :
												$label = (string) ($row['label'] ?? '');
												$chosen = ($row['decision'] ?? '') === 'selected';
												?>
                                                <tr>
                                                    <td>
														<?php echo $this->escape($label); ?>
														<?php foreach ((array) ($row['discount_shares'] ?? []) as $share) : ?>
                                                            <div class="small text-muted">
																<?php echo Text::sprintf(
																	'COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_DISCOUNT_SHARE',
																	$this->escape((string) ($share['label'] ?? '')),
																	$this->escape($money((float) ($share['share'] ?? 0))),
																); ?>
                                                            </div>
														<?php endforeach; ?>
                                                    </td>
                                                    <td class="text-end" data-cell-label="<?php echo $this->escape(Text::_('COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_ORIGINAL')); ?>"><?php echo $this->escape($money((float) ($row['original'] ?? 0))); ?></td>
                                                    <td class="text-end" data-cell-label="<?php echo $this->escape(Text::_('COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_CREDITED_BEFORE')); ?>"><?php echo $this->escape($money((float) ($row['credited_before'] ?? 0))); ?></td>
                                                    <td class="text-end" data-cell-label="<?php echo $this->escape(Text::_('COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_AVAILABLE_BEFORE')); ?>"><?php echo $this->escape($money((float) ($row['remaining_before'] ?? 0))); ?></td>
                                                    <td data-cell-label="<?php echo $this->escape(Text::_('COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_DECISION')); ?>"><?php echo $this->escape(Text::_($chosen ? 'COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_SELECTED' : 'COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_EXCLUDED')); ?></td>
                                                    <td class="text-end" data-cell-label="<?php echo $this->escape(Text::_('COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_CREDITED_NOW')); ?>"><?php echo $this->escape($money((float) ($row['credited_now'] ?? 0))); ?></td>
                                                    <td class="text-end" data-cell-label="<?php echo $this->escape(Text::_('COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_REMAINING_AFTER')); ?>"><?php echo $this->escape($money((float) ($row['remaining_after'] ?? 0))); ?></td>
                                                </tr>
											<?php endforeach; ?>
                                            </tbody>
                                        </table>
                                        </div>
										<?php foreach ((array) ($context['shipping_discounts'] ?? []) as $discount) : ?>
                                            <div class="small text-muted mt-1">
												<?php echo Text::sprintf(
													'COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_SHIPPING_DISCOUNT',
													$this->escape((string) ($discount['label'] ?? '')),
													$this->escape($money((float) ($discount['credited_now'] ?? 0))),
													$this->escape($money((float) ($discount['remaining_after'] ?? 0))),
												); ?>
                                            </div>
										<?php endforeach; ?>
									<?php else : ?>
                                        <!-- Generic: key-value list, read by OrderHistoryHelper::details() (the sentence's record and the
                                             handler left out, the task, the recipients and a gateway said in words, each field by its label) -->
                                        <div class="mt-2 p-2 bg-body-tertiary rounded" style="font-size:.85em;">
											<?php foreach (OrderHistoryHelper::details($context) as [$key, $val]) : ?>
                                                <div class="d-flex justify-content-between py-1 border-bottom">
                                                    <span class="fw-bold"><?php echo $this->escape($key); ?></span>
                                                    <span class="text-muted"><?php echo $this->escape($val); ?></span>
                                                </div>
											<?php endforeach; ?>
                                        </div>
									<?php endif; ?>
                                </div>
							<?php endif; ?>
                        </div>
                    </div>
				<?php endforeach; ?>
            </div>
			<?php if ($logTotal > \count($log)) : ?>
                <div class="alert alert-info mt-3">
					<?php echo Text::sprintf('COM_ALFA_ORDER_HISTORY_SHOWN', \count($log), $logTotal); ?>
                </div>
			<?php endif; ?>
		<?php endif; ?>
    </div>
</div>

<!-- Styles -->
<style>
    .tl { position: relative; padding-left: 40px; }
    .tl::before { content:''; position:absolute; left:15px; top:0; bottom:0; width:2px; background:var(--border-color, #dee2e6); }
    .tl-row { position: relative; padding-bottom: 20px; }
    .tl-row:last-child { padding-bottom: 0; }
    .tl-row[data-hidden="true"] { display: none; }
    .tl-marker {
        position:absolute; left:-40px; top:0; width:30px; height:30px; border-radius:50%;
        display:flex; align-items:center; justify-content:center;
        color:#fff; font-size:12px; z-index:1; border:3px solid var(--body-bg, #fff); box-shadow:0 0 0 2px var(--border-color, #dee2e6);
    }
    .tl-card {
        background:var(--card-bg, #fff); border:1px solid var(--border-color, #e9ecef); border-radius:6px; padding:12px 16px;
        transition: border-color .15s, box-shadow .15s;
    }
    .tl-card:hover { border-color:var(--secondary-color, #ced4da); box-shadow:0 1px 4px rgba(0,0,0,.06); }
    .tl-summary { font-size:.925em; color:var(--body-color, #212529); }
</style>

<!-- JS: Filter + Expand -->
<script>
    (function() {
        'use strict';

        // Filter
        document.querySelectorAll('#tl-filter [data-filter]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var filter = this.getAttribute('data-filter');
                document.querySelectorAll('#tl-filter .btn').forEach(function(b) { b.classList.remove('active'); });
                this.classList.add('active');

                document.querySelectorAll('.tl-row').forEach(function(row) {
                    var entity = row.getAttribute('data-entity');
                    row.setAttribute('data-hidden', filter !== 'all' && entity !== filter ? 'true' : 'false');
                });
            });
        });

        // Expand/collapse
        document.querySelectorAll('.tl-toggle').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var el = document.getElementById(this.getAttribute('data-target'));
                if (el) {
                    var open = el.style.display === 'none';
                    el.style.display = open ? '' : 'none';
                    var icon = this.querySelector('[class*="icon-chevron"]');
                    if (icon) icon.className = open ? 'icon-chevron-up' : 'icon-chevron-down';
                }
            });
        });
    })();
</script>