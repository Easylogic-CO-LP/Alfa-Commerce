<?php
/**
 * Orders List: Main Template
 *
 * Architecture: row and detail panel are inline here (straightforward,
 * no reuse). The 5 detail panel sections are delegated to sub-templates
 * because they have distinct logic and grow independently.
 *
 * Sub-template map:
 *   default_products.php  -> Products grid
 *   default_shipments.php -> Shipments list + action button placeholders
 *   default_payments.php  -> Payments list + refund data + action placeholders
 *   default_discounts.php -> Cart rules / discount codes
 *   default_notes.php     -> Customer + internal notes
 *
 * Per-row data for sub-templates is passed via:
 *   $this->currentItem - the current order object (set once per loop iteration)
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\Actions;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Columns;
use Alfa\Component\Alfa\Administrator\Helper\OrderLabels;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Language\Text;

// Web assets
$wa = $this->getDocument()->getWebAssetManager();
$wa->useStyle('com_alfa.admin')
	->useScript('com_alfa.admin')
	->usePreset('com_alfa.toast')
	->useStyle('com_alfa.admin.orders-list')
	->useScript('com_alfa.admin.orders-list')
	->useScript('com_alfa.actions');

Text::script('JCLOSE'); //used by actions modal popups

// The words orders-list.js says after a status change from the list, and when the list cannot be drawn again.
Text::script('COM_ALFA_ORDERS_STATUS_SAVED');
Text::script('COM_ALFA_ORDERS_STATUS_NOT_SAVED');
Text::script('COM_ALFA_ORDERS_STATUS_NO_ANSWER');
Text::script('COM_ALFA_ORDERS_REFRESH_FAILED');

// NOTE: table.columns deliberately NOT loaded; it adds "X/X Columns"
// dropdown to ALL <table> elements including inner detail panel tables.

// Loads Bootstrap UMD bundle -> creates window.bootstrap.
// Required for the action modal (Alfa.openActionFrame -> bootstrap.Modal).
// The edit view gets this via HTMLHelper::_('bootstrap.tooltip').
// The list view has no tooltips that trigger it implicitly.
HTMLHelper::_('bootstrap.modal');

// Bootstrap's collapse script drives Quick view; loaded here so the modal list
// (tmpl=component) has it as well as the full page.
HTMLHelper::_('bootstrap.collapse');

// View-level variables
$listOrder     = $this->escape($this->state->get('list.ordering'));
$listDirn      = $this->escape($this->state->get('list.direction'));
$user          = $this->getCurrentUser();
$canEdit       = AlfaHelper::can(section: 'orders', action: 'edit', user: $user);
// The inline status select: exactly what order.updateOrder asks for a status-only change.
$canChange     = AlfaHelper::can(section: 'orders', action: 'edit.state', user: $user);
$orderStatuses = $this->orderStatuses;

// Plugin-declared columns (onAlfaAdminListColumns)
// Grouped by their anchor; unknown anchors fold into Columns::END so a
// declared column always renders and the table stays rectangular.
$columnsByAnchor = Columns::prepare(
    $this->pluginColumns ?? [],
    ['id', 'customer', 'amount', 'date', 'payment', 'shipment', 'status'],
);
// The core columns: checkbox, attention, order (with its Quick view), customer,
// amount, date, payment, shipment and status.
$colspan = 8 + count($this->pluginColumns ?? []) + Actions::span($this->pluginRowActions ?? []);
?>

<?php // While a reconciliation filter is on, the orders it lists are those the reconciliation check kept: where the
      // check stands (when it ran, out of date, running, failed) and its Check again, above the list's own form. ?>
<?php if (!empty($this->reconciliationStatus) && !$this->isModal) : ?>
    <div class="orders-reconciliation-note">
        <p class="mb-1"><?php echo Text::_('COM_ALFA_ORDERS_RECONCILIATION_KEPT'); ?></p>
        <?php echo LayoutHelper::render('stored.state', [
            'status' => $this->reconciliationStatus,
            'recheck' => Route::_('index.php?option=com_alfa&task=orders.recheckReconciliation', false),
            'words' => ['never' => 'COM_ALFA_RECONCILIATION_STATE_NEVER', 'stale' => 'COM_ALFA_RECONCILIATION_STATE_STALE'],
            'follow' => false,
        ], null, ['component' => 'com_alfa', 'client' => 1]); ?>
    </div>
<?php endif; ?>

<form action="<?php echo Route::_('index.php?option=com_alfa&view=orders'
          . ($this->isModal ? '&tmpl=component&modal=1' : '')); ?>"
      method="post" name="adminForm" id="adminForm">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">

				<?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
                <div class="clearfix"></div>
                <?php // The product filter has no field in the bar on purpose, so it says
                      // itself what it is doing - otherwise it is an invisible filter that
                      // survives navigation. ?>
                <?php if (!empty($this->filteredItemName)) : ?>
                    <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <span>
                            <span class="icon-info-circle" aria-hidden="true"></span>
                            <?php echo Text::sprintf('COM_ALFA_ORDERS_FILTERED_BY_ITEM', $this->escape($this->filteredItemName)); ?>
                        </span>
                        <?php if (!$this->isModal) : ?>
                            <a class="alert-link fw-semibold"
                               href="<?php echo Route::_('index.php?option=com_alfa&view=orders&filter[item_id]=0', false); ?>">
                                <?php echo Text::_('COM_ALFA_ORDERS_FILTERED_BY_ITEM_CLEAR'); ?> &rarr;
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php // "Placed over 48 hours ago" inside a window that ends before the
                      // cutoff can never match. Without this the grid answers with a bare
                      // "no orders", which reads as a quiet shop, not a dead filter. ?>
                <?php if (!empty($this->unsatisfiableWaiting)) : ?>
                    <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <span>
                            <span class="icon-warning" aria-hidden="true"></span>
                            <?php echo Text::sprintf('COM_ALFA_ORDERS_WAITING_EXCLUDES_RANGE', $this->escape($this->unsatisfiableWaiting)); ?>
                        </span>
                        <?php if (!$this->isModal) : ?>
                            <a class="alert-link fw-semibold"
                               href="<?php echo Route::_('index.php?option=com_alfa&view=orders&filter[waiting]=', false); ?>">
                                <?php echo Text::_('COM_ALFA_ORDERS_WAITING_EXCLUDES_RANGE_CLEAR'); ?> &rarr;
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php echo $this->renderSlot('before-grid'); ?><?php echo Actions::bulkBar($this->pluginBulkActions ?? []); ?>


                <?php // data-records-list is the refresh hook: orders-list.js replaces this node
                      // in place after an action. Keep it if you override the id. Below 480 px an
                      // order's row folds (fold): its cells wrap under the order
                      // number, each named by its data-cell-label, the select-all box kept. ?>
                <div class="table-responsive">
                <table class="table table-striped table-hover fold" id="orderList" data-records-list="orders">

                    <!--  HEADER                                      -->
                    <thead>
                    <tr>
                        <th style="width:1%"  class="text-center fold-keep"><?php echo HTMLHelper::_('grid.checkall'); ?></th>
                        <th style="width:4%"  class="text-center"><?php echo HTMLHelper::_('searchtools.sort', 'ID', 'a.id', $listDirn, $listOrder); ?></th>
                        <?php echo Columns::heads($columnsByAnchor, 'id'); ?>
                        <th><?php echo Text::_('COM_ALFA_CUSTOMER'); ?></th>
                        <?php echo Columns::heads($columnsByAnchor, 'customer'); ?>
                        <th style="width:12%" class="text-center"><?php echo Text::_('COM_ALFA_AMOUNT'); ?></th>
                        <?php echo Columns::heads($columnsByAnchor, 'amount'); ?>
                        <th style="width:10%" class="text-center"><?php echo HTMLHelper::_('searchtools.sort', Text::_('COM_ALFA_DATE'), 'a.created', $listDirn, $listOrder); ?></th>
                        <?php echo Columns::heads($columnsByAnchor, 'date'); ?>
                        <th style="width:8%"  class="text-center"><?php echo Text::_('COM_ALFA_PAYMENT'); ?></th>
                        <?php echo Columns::heads($columnsByAnchor, 'payment'); ?>
                        <th style="width:16%" class="text-center"><?php echo Text::_('COM_ALFA_SHIPMENT'); ?></th>
                        <?php echo Columns::heads($columnsByAnchor, 'shipment'); ?>
                        <th style="width:8%"  class="text-center"><?php echo Text::_('COM_ALFA_STATUS'); ?></th>
                        <?php echo Columns::heads($columnsByAnchor, 'status'); ?>
                        <?php echo Columns::heads($columnsByAnchor, Columns::END); ?><?php echo Actions::head($this->pluginRowActions ?? []); ?>
                    </tr>
                    </thead>

                    <!--  FOOTER (pagination)                         -->

                    <!--  BODY                                        -->
                    <tbody>

					<?php if (empty($this->items)) : ?>
                        <tr>
                            <td colspan="<?php echo $colspan; ?>" class="text-center">
                                <p class="mt-4 mb-4"><?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?></p>
                            </td>
                        </tr>
					<?php else : ?>

						<?php foreach ($this->items as $i => $item) :

							// Per-row computed values
							$detailId        = 'od-' . (int) $item->id;
							$currentStatusId = (int) ($item->id_order_status ?? 0);
							$currentStatus   = $orderStatuses[$currentStatusId] ?? null;
							$pSts            = $item->payment_status ?? 'unpaid';
							$fStatus         = $item->fulfillment_status ?? 'unfulfilled';
							$totalItems      = (int) ($item->total_items ?? 0);
							$fulItems        = (int) ($item->fulfilled_items ?? 0);

							// Pass item to section sub-templates via $this->currentItem.
							// loadTemplate() shares the full $this scope so sub-templates
							// read it directly; no extract() or globals needed.
							$this->currentItem = $item;
							?>

                            <!-- Main row -->
                            <tr>

                                <!-- Checkbox -->
                                <td class="text-center">
									<?php echo HTMLHelper::_('grid.id', $i, $item->id); ?>
                                </td>

                                <!-- Order ID + reference + Quick view -->
                                <td class="text-center">
									<?php if (isset($item->checked_out) && $item->checked_out && ($canEdit || $canChange)) : ?>
										<?php echo HTMLHelper::_('jgrid.checkedout', $i, $item->uEditor, $item->checked_out_time, 'orders.', AlfaHelper::canCheckin(section: 'orders', holder: (int) $item->checked_out, user: $user)); ?>
									<?php endif; ?>

									<?php if ($canEdit) : ?>
                                        <a href="<?php echo Route::_('index.php?option=com_alfa&task=order.edit&id=' . (int) $item->id); ?>"
                                           <?php echo $this->isModal ? 'target="_blank" rel="noopener"' : ''; ?>
                                           title="<?php echo $this->escape(Text::_('COM_ALFA_ORDERS_OPEN_ORDER')); ?>"
                                           class="badge bg-primary text-white" style="font-size:1em">
                                            #<?php echo (int) $item->id; ?>
                                        </a>
									<?php else : ?>
                                        <span class="badge bg-secondary">#<?php echo (int) $item->id; ?></span>
									<?php endif; ?>
									<?php if (!empty($item->needs_attention)) : ?>
										<?php
											// The attention mark sits by the order number: one badge that names every
											// reason behind it in its title, red for a defect (reconciliation, an order
											// that names no currency), amber for work (overpaid, an unsettled credit note).
											$reasons = array_map(
												static fn (string $r): string => Text::_('COM_ALFA_ATTENTION_' . strtoupper($r)),
												$item->attention_reasons ?? [],
											);
										?>
                                        <span class="badge <?php echo !empty($item->needs_reconciliation) || ($item->currency_notice ?? '') !== '' ? 'bg-danger' : 'bg-warning text-dark'; ?> ms-1"
                                              data-attention="<?php echo htmlspecialchars(implode(',', $item->attention_reasons ?? []), ENT_QUOTES, 'UTF-8'); ?>"
                                              title="<?php echo htmlspecialchars(implode(' - ', $reasons), ENT_QUOTES, 'UTF-8'); ?>">
                                            <span class="visually-hidden"><?php echo Text::_('COM_ALFA_LIST_ATTENTION'); ?>:</span>
											<?php echo \count($reasons); ?>
                                        </span>
									<?php endif; ?>

									<?php if (trim((string) ($item->note ?? '')) !== '') : ?>
										<?php // Staff's internal note on the order: the whole note is its hover text, and the Quick view
										      // below prints it in full. ?>
                                        <span class="icon-comment ms-1 text-muted" role="img"
                                              title="<?php echo $this->escape(trim((string) $item->note)); ?>"
                                              aria-label="<?php echo $this->escape(Text::_('COM_ALFA_INTERNAL_NOTE')); ?>"></span>
									<?php endif; ?>

									<?php if (!empty($item->reference)) : ?>
                                        <small class="d-block text-muted"><?php echo $this->escape($item->reference); ?></small>
									<?php endif; ?>

                                    <?php // Opens the read-only panel below the row; the order number opens the order. ?>
                                    <button class="btn btn-link btn-sm btn-quickview" type="button"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#<?php echo $detailId; ?>"
                                            aria-expanded="false"
                                            aria-controls="<?php echo $detailId; ?>">
                                        <span class="btn-quickview-arrow" aria-hidden="true">&#9654;</span>
                                        <?php echo $this->escape(Text::_('COM_ALFA_ORDERS_QUICK_VIEW')); ?>
                                    </button>
                                </td>

                                <?php echo Columns::cells($columnsByAnchor, 'id', $item); ?>

                                <!-- Customer: the order's snapshot (guests and deleted accounts included) -->
                                <td data-cell-label="<?php echo $this->escape(Text::_('COM_ALFA_CUSTOMER')); ?>">
									<?php $customer = \Alfa\Component\Alfa\Administrator\Service\Order\OrderIdentity::forOrder($item); ?>
									<?php if ($customer['name'] !== '') : ?>
                                        <div class="customer-name"><?php echo $this->escape($customer['name']); ?></div>
									<?php endif; ?>
									<?php if ($customer['email'] !== '') : ?>
                                        <?php // A long address may break after its @, so the row still fits the window. ?>
                                        <div class="customer-email"><?php echo str_replace('@', '@<wbr>', $this->escape($customer['email'])); ?></div>
									<?php endif; ?>
									<?php if ($customer['name'] === '' && $customer['email'] === '') : ?>
                                        <span class="text-muted"><?php echo Text::_('COM_ALFA_GUEST'); ?></span>
									<?php elseif ($customer['kind'] === 'guest') : ?>
                                        <span class="badge bg-light text-dark border"><?php echo Text::_('COM_ALFA_CUSTOMER_KIND_GUEST'); ?></span>
									<?php elseif ($customer['kind'] === 'deleted') : ?>
                                        <span class="badge bg-light text-muted border"><?php echo Text::_('COM_ALFA_CUSTOMER_KIND_DELETED'); ?></span>
									<?php endif; ?>
                                </td>

                                <?php echo Columns::cells($columnsByAnchor, 'customer', $item); ?>

                                <!-- Amount: held / total + payment status badge -->
                                <td class="text-center" data-cell-label="<?php echo $this->escape(Text::_('COM_ALFA_AMOUNT')); ?>">
									<?php if (($item->currency_notice ?? '') !== '') : ?>
										<?php // The order names no currency: it has no amount and no payment state to show. ?>
                                    <span class="badge bg-danger"><?php echo $this->escape($item->currency_notice); ?></span>
									<?php else : ?>
									<?php
									// Tooltip: breakdown of products + shipping - discounts
									$ttParts = [];
									if (isset($item->items_total_money))
										$ttParts[] = Text::_('COM_ALFA_PRODUCTS') . ': ' . $item->items_total_money->format();
									if ((float) ($item->shipping_total ?? 0) > 0 && isset($item->shipping_total_money))
										$ttParts[] = Text::_('COM_ALFA_SHIPPING') . ': ' . $item->shipping_total_money->format();
									if ((float) ($item->contributions_total ?? 0) > 0 && isset($item->contributions_total_money))
										$ttParts[] = Text::_('COM_ALFA_CONTRIBUTIONS') . ': ' . $item->contributions_total_money->format();
									if ((float) ($item->discount_total ?? 0) > 0 && isset($item->discount_total_money))
										$ttParts[] = Text::_('COM_ALFA_DISCOUNTS') . ": \u{2212}" . $item->discount_total_money->format();
									$tt = implode('<br>', $ttParts);
									?>
                                    <div class="price-display tip"
									     <?php if ($tt) : ?>data-tip="<?php echo $this->escape($tt); ?>"<?php endif; ?>
                                         style="cursor:<?php echo $tt ? 'help' : 'default'; ?>">
                                        <?php // What the shop holds now: completed payments less refunds and
                                              // chargebacks. With the Due line it adds up to the total; the gross
                                              // ever paid stays in the payment rows. ?>
                                        <span class="price-paid">
                                            <?php echo isset($item->still_held_money)
	                                            ? $item->still_held_money->format()
	                                            : number_format((float) ($item->still_held ?? 0), 2); ?>
                                        </span>
                                        <span class="price-total">
                                            / <?php echo isset($item->order_total_money)
												? $item->order_total_money->format()
												: number_format((float) ($item->order_total ?? 0), 2); ?>
                                        </span>
                                        <small class="d-block text-muted" style="font-weight:normal;font-size:0.76em">
											<?php echo Text::_('COM_ALFA_EXCL_VAT'); ?>:
											<?php echo isset($item->order_total_tax_excl_money)
												? $item->order_total_tax_excl_money->format()
												: number_format((float) ($item->order_total_tax_excl ?? 0), 2); ?>
                                        </small>
                                    </div>

                                    <div class="mt-1">
                                        <span class="pay-sts badge-<?php echo $pSts; ?>">
                                            <?php switch ($pSts) {
	                                            case 'paid':    echo Text::_('COM_ALFA_PAID'); break;
	                                            case 'partial': echo Text::_('COM_ALFA_PARTIAL') . ' (' . ($item->held_percentage ?? 0) . '%)'; break;
	                                            case 'refunded':           echo Text::_('COM_ALFA_REFUNDED'); break;
	                                            case 'partially_refunded': echo Text::_('COM_ALFA_PARTIALLY_REFUNDED'); break;
	                                            default:        echo Text::_('COM_ALFA_UNPAID');
                                            } ?>
                                        </span>
                                        <?php if (!empty($item->disputes_undecided)) : ?>
                                            <span class="badge bg-danger"><?php echo Text::_('COM_ALFA_DISPUTE_BADGE'); ?></span>
                                        <?php endif; ?>
										<?php if (!empty($item->total_refunded_real)) : ?>
                                            <small class="d-block text-muted" style="font-weight:normal;font-size:0.76em">
                                                <?php echo Text::_('COM_ALFA_REFUNDED'); ?>:
                                                &minus;<?php echo isset($item->total_refunded_real_money)
													? $item->total_refunded_real_money->format()
													: number_format((float) $item->total_refunded_real, 2); ?>
                                            </small>
										<?php endif; ?>
										<?php // What the customer's bank took back: with Refunded it explains the held figure. ?>
										<?php if (isset($item->charged_back_money)) : ?>
                                            <small class="d-block text-muted" style="font-weight:normal;font-size:0.76em">
                                                <?php echo $this->escape(Text::_('COM_ALFA_PAYMENT_TYPE_CHARGEBACK')); ?>:
                                                &minus;<?php echo $item->charged_back_money->format(); ?>
                                            </small>
										<?php endif; ?>
										<?php // Still due: the model's figure, the totals card's Balance Due. ?>
										<?php if (isset($item->balance_due_money)) : ?>
                                            <small class="d-block text-danger" style="font-weight:normal;font-size:0.76em">
                                                <?php echo $this->escape(Text::sprintf('COM_ALFA_ORDERS_DUE', $item->balance_due_money->format())); ?>
                                            </small>
										<?php endif; ?>
                                    </div>

									<?php if ($pSts === 'partial') : ?>
                                        <div class="bar-wrap">
                                            <div class="bar-fill yellow" style="width:<?php echo $item->held_percentage ?? 0; ?>%"></div>
                                        </div>
									<?php endif; ?>
									<?php endif; ?>
                                </td>

                                <?php echo Columns::cells($columnsByAnchor, 'amount', $item); ?>

                                <!-- Created date + age -->
                                <td class="text-center" data-cell-label="<?php echo $this->escape(Text::_('COM_ALFA_DATE')); ?>">
									<?php if (!empty($item->created)) : ?>
										<?php echo HTMLHelper::_('date', $item->created, Text::_('DATE_FORMAT_LC2')); ?>
                                        <span class="order-age d-block">
                                            <?php echo ($item->order_age_days ?? 0) . ' ' . Text::_('COM_ALFA_DAYS_AGO'); ?>
                                        </span>
									<?php endif; ?>
                                </td>

                                <?php echo Columns::cells($columnsByAnchor, 'date', $item); ?>

                                <!-- Payment method badge -->
                                <td class="text-center" data-cell-label="<?php echo $this->escape(Text::_('COM_ALFA_PAYMENT')); ?>">
									<?php if (!empty($item->payment_method_name)) : ?>
                                        <span class="method-badge"
                                              style="color:<?php echo $this->escape($item->payment_color ?? '#000'); ?>;
                                                      background:<?php echo $this->escape($item->payment_bg_color ?? '#d1ecf1'); ?>">
                                            <?php echo $this->escape($item->payment_method_name); ?>
                                        </span>
									<?php else : ?>
                                        <span class="text-muted">-</span>
									<?php endif; ?>
                                </td>

                                <?php echo Columns::cells($columnsByAnchor, 'payment', $item); ?>

                                <!-- Shipments: each shipment row + fulfillment summary -->
                                <td class="text-center" data-cell-label="<?php echo $this->escape(Text::_('COM_ALFA_SHIPMENT')); ?>">
									<?php if (!empty($item->_shipments)) : ?>
										<?php foreach ($item->_shipments as $si => $sh) :
											$shStatus   = $sh->status ?? 'pending';
											$shStsClass = in_array($shStatus, ['shipped','delivered','pending','cancelled'], true)
												? $shStatus : 'pending';
											?>
                                            <div class="ship-row<?php echo $si > 0 ? ' mt-1' : ''; ?>">
                                                <span class="ship-id">#<?php echo (int) $sh->id; ?></span>
                                                <span class="ship-method">
                                                    <?php echo $this->escape(mb_strimwidth($sh->shipment_method_name ?? '-', 0, 18, '...')); ?>
                                                </span>
                                                <span class="sts sts-<?php echo $shStsClass; ?>"><?php echo $this->escape(OrderLabels::shipmentStatus($shStatus)); ?></span>
												<?php if (!empty($sh->tracking_number)) : ?>
                                                    <small class="d-block text-mono text-muted" style="font-size:0.72em">
														<?php echo $this->escape($sh->tracking_number); ?>
                                                    </small>
												<?php endif; ?>
                                            </div>
										<?php endforeach; ?>
									<?php else : ?>
                                        <span class="text-muted">-</span>
									<?php endif; ?>

									<?php if ($totalItems > 0) : ?>
                                        <div class="mt-1" style="border-top:1px solid #eee;padding-top:3px">
											<?php if ($fStatus === 'fulfilled') : ?>
                                                <span class="ful-badge ok">✓ <?php echo Text::_('COM_ALFA_FULFILLED'); ?></span>
											<?php elseif ($fStatus === 'partial') : ?>
                                                <span class="ful-badge warn"><?php echo $fulItems . '/' . $totalItems; ?></span>
                                                <div class="bar-wrap">
                                                    <div class="bar-fill green" style="width:<?php echo $item->fulfillment_percentage ?? 0; ?>%"></div>
                                                </div>
											<?php else : ?>
                                                <span class="ful-badge danger"><?php echo Text::_('COM_ALFA_UNFULFILLED'); ?></span>
											<?php endif; ?>
                                        </div>
									<?php endif; ?>
                                </td>

                                <?php echo Columns::cells($columnsByAnchor, 'shipment', $item); ?>

                                <!-- Order status: editable dropdown or read-only badge -->
                                <td class="text-center" data-cell-label="<?php echo $this->escape(Text::_('COM_ALFA_STATUS')); ?>">
									<?php if ($canChange) : ?>
                                        <!-- Editable: styled <select> with AJAX on change -->
                                        <select class="status-select"
                                                id="order-status-<?php echo (int) $item->id; ?>"
                                                aria-label="<?php echo $this->escape(Text::_('COM_ALFA_STATUS')); ?>"
                                                data-order-id="<?php echo (int) $item->id; ?>"
                                                data-original="<?php echo $currentStatusId; ?>"
                                                style="background-color:<?php echo $this->escape($currentStatus->bg_color ?? '#f0f0f0'); ?>;
                                                        color:<?php echo $this->escape($currentStatus->color ?? '#000'); ?>;">
											<?php foreach ($orderStatuses as $osId => $os) :
												// Show active statuses + the current one (even if inactive).
												// Inactive statuses that are not current are skipped.
												$isActive  = (int) ($os->state ?? 1) === 1;
												$isCurrent = ($osId === $currentStatusId);
												if (!$isActive && !$isCurrent) continue;
												?>
                                                <option value="<?php echo (int) $osId; ?>"
                                                        data-color="<?php echo $this->escape($os->color ?? '#000'); ?>"
                                                        data-bg="<?php echo $this->escape($os->bg_color ?? '#f0f0f0'); ?>"
													<?php echo $isCurrent ? 'selected' : ''; ?>>
													<?php echo $this->escape($os->name); ?>
                                                </option>
											<?php endforeach; ?>
                                        </select>
									<?php else : ?>
                                        <!-- Read-only: static badge (no edit.state permission) -->
										<?php if ($currentStatus) : ?>
                                            <span class="method-badge"
                                                  style="color:<?php echo $this->escape($currentStatus->color ?? '#000'); ?>;
                                                          background:<?php echo $this->escape($currentStatus->bg_color ?? '#f0f0f0'); ?>;">
                                                <?php echo $this->escape($currentStatus->name); ?>
                                            </span>
										<?php else : ?>
                                            <span class="text-muted"><?php echo Text::_('COM_ALFA_UNKNOWN'); ?></span>
										<?php endif; ?>
									<?php endif; ?>
                                </td>

                                <?php echo Columns::cells($columnsByAnchor, 'status', $item); ?>
                                <?php echo Columns::cells($columnsByAnchor, Columns::END, $item); ?><?php echo Actions::cell($this->pluginRowActions ?? [], $i, $item); ?>

                            </tr>
                            <!-- End main row -->

                            <!-- Detail panel -->
                            <!-- Collapsible row: expands below the main row.      -->
                            <!-- Each section delegates to its own sub-template.   -->
                            <tr class="detail-row">
                                <td colspan="<?php echo $colspan; ?>" class="p-0 fold-line">
                                    <div class="collapse" id="<?php echo $detailId; ?>" data-order-id="<?php echo (int) $item->id; ?>">
                                        <div class="dp">

                                            <!-- Products grid -->
											<?php echo $this->loadTemplate('products'); ?>

                                            <!-- Shipments + Payments side by side -->
											<?php if (!empty($item->_shipments) || !empty($item->_payments)) : ?>
                                                <div class="dp-cols">
													<?php if (!empty($item->_shipments)) : ?>
														<?php echo $this->loadTemplate('shipments'); ?>
													<?php endif; ?>
													<?php if (!empty($item->_payments)) : ?>
														<?php echo $this->loadTemplate('payments'); ?>
													<?php endif; ?>
                                                </div>
											<?php endif; ?>

                                            <!-- Discounts -->
											<?php if (!empty($item->_discounts)) : ?>
												<?php echo $this->loadTemplate('discounts'); ?>
											<?php endif; ?>

                                            <!-- Notes -->
											<?php if (!empty($item->customer_note) || !empty($item->note)) : ?>
												<?php echo $this->loadTemplate('notes'); ?>
											<?php endif; ?>

                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <!-- End detail panel -->

						<?php endforeach; ?>

					<?php endif; ?>

                    </tbody>
                </table>
                </div>

                <?php echo $this->pagination->getListFooter(); ?>

				<?php echo $this->filterForm->renderControlFields(); ?>

            </div>
        </div>
    </div>

	<?php echo HTMLHelper::_('form.token'); ?>
</form>