<?php
/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */
// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Columns;
use Alfa\Component\Alfa\Administrator\Helper\Actions;

$wa = $this->getDocument()->getWebAssetManager();
$wa->useStyle('com_alfa.admin')
    ->useScript('com_alfa.admin')
    ->useScript('table.columns');

$app       = Factory::getApplication();
$user      = $this->getCurrentUser();
$userId    = $user->id;
$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn  = $this->escape($this->state->get('list.direction'));
$orderName = 'a.ordering';
$saveOrder = $listOrder == $orderName;

if ($saveOrder && !empty($this->items)) {
	$saveOrderingUrl = 'index.php?option=com_alfa&task=payments.saveOrderAjax&tmpl=component&' . Session::getFormToken() . '=1';
	HTMLHelper::_('draggablelist.draggable');
}

$columnsByAnchor = Columns::prepare($this->pluginColumns ?? [], []);   // END-only folding

?>

<form action="<?php echo Route::_('index.php?option=com_alfa&view=payments'); ?>" method="post"
	  name="adminForm" id="adminForm">
	<div class="row">
		<div class="col-md-12">
			<div id="j-main-container" class="j-main-container">
			<?php echo LayoutHelper::render('joomla.searchtools.default', array('view' => $this)); ?>

				<div class="clearfix"></div><?php echo $this->renderSlot('before-grid'); ?><?php echo Actions::bulkBar($this->pluginBulkActions ?? []); ?>

				<?php if (empty($this->items)) : ?>
					<div class="alert alert-info">
						<span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo \Joomla\CMS\Language\Text::_("INFO"); ?></span>
						<?php echo \Joomla\CMS\Language\Text::_("JGLOBAL_NO_MATCHING_RESULTS"); ?>
					</div>
				<?php else : ?>
				<div class="table-responsive">
				<table class="table table-striped" id="paymentList" data-name="com_alfa.payments">
					<thead>
					<tr>
						<td class="w-1 text-center">
                            <?php echo HTMLHelper::_('grid.checkall'); ?>
						</td>
						
                        <?php if (isset($this->items[0]->ordering)): ?>
                        <th scope="col" class="w-1 text-center d-none d-md-table-cell">
                            <?php echo HTMLHelper::_('searchtools.sort', '', 'a.ordering', $listDirn, $listOrder, null, 'asc', 'JGRID_HEADING_ORDERING', 'icon-menu-2'); ?>
                        </th>
                        <?php endif; ?>


                        <th  scope="col" class="w-1 text-center">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'a.state', $listDirn, $listOrder); ?>
                        </th>


						<th scope="col" class="w-1 d-none d-md-table-cell">
							<?php echo Text::_('COM_ALFA_HEADING_IMAGE'); ?>
						</th>

						<th class='left'>
							<?php echo HTMLHelper::_('searchtools.sort',  'COM_ALFA_PAYMENTS_NAME', 'a.name', $listDirn, $listOrder); ?>
						</th>

                        <th class='left'>
                            <?php echo HTMLHelper::_('searchtools.sort',  'COM_ALFA_PAYMENTS_TYPE', 'a.type', $listDirn, $listOrder); ?>
                        </th>

                        <th class='left'>
                            <?php echo Text::_('COM_ALFA_PAYMENTS_CATEGORIES'); ?>
                        </th>

                        <th class='left'>
                            <?php echo Text::_('COM_ALFA_PAYMENTS_MANUFACTURERS'); ?>
                        </th>

                        <th class='left'>
                            <?php echo Text::_('COM_ALFA_PAYMENTS_USERGROUPS'); ?>
                        </th>

                        <th class='left'>
                            <?php echo Text::_('COM_ALFA_PAYMENTS_PLACES'); ?>
                        </th>

                        <th class='left'>
                            <?php echo Text::_('COM_ALFA_PAYMENTS_USERS'); ?>
                        </th>

                        <th class='left'>
                            <?php echo Text::_('COM_ALFA_PAYMENTS_SHIPMENTS'); ?>
                        </th>

					    <th scope="col" class="w-3 d-none d-lg-table-cell" >

						<?php echo HTMLHelper::_('searchtools.sort',  'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>					</th><?php echo Columns::heads($columnsByAnchor, Columns::END); ?><?php echo Actions::head($this->pluginRowActions ?? []); ?>

					    </tr>
					</thead>
					<tbody <?php if (!empty($saveOrder)) :?> class="js-draggable" data-url="<?php echo $saveOrderingUrl; ?>" data-direction="<?php echo strtolower($listDirn); ?>" <?php endif; ?>>
					<?php foreach ($this->items as $i => $item) :
						$ordering   = ($listOrder == 'a.ordering');
						$canEdit    = AlfaHelper::can(section: 'payments', action: 'edit', user: $user);
						$canChange  = AlfaHelper::can(section: 'payments', action: 'edit.state', user: $user);
						?>
						<tr class="row<?php echo $i % 2; ?>" data-draggable-group='1' data-transition>
							<td class="text-center">
								<?php echo HTMLHelper::_('grid.id', $i, $item->id); ?>
							</td>

                            <?php if (isset($this->items[0]->ordering)) : ?>
                                <td class="text-center d-none d-md-table-cell">
                                    <?php
                                    $iconClass = '';
                                    if (!$canChange) {
                                        $iconClass = ' inactive';
                                    } elseif (!$saveOrder) {
                                        $iconClass = ' inactive" title="' . Text::_('JORDERINGDISABLED');
                                    }
                                    ?>
                                    <span class="sortable-handler<?php echo $iconClass ?>">
                                    <span class="icon-ellipsis-v" aria-hidden="true"></span>
                                </span>
                                    <?php if ($canChange && $saveOrder) : ?>
                                        <input type="text" name="order[]" size="5" value="<?php echo $item->ordering; ?>" class="width-20 text-area-order hidden">
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>

							
							<td class="text-center">
								<?php echo HTMLHelper::_('jgrid.published', $item->state, $i, 'payments.', $canChange, 'cb'); ?>
							</td>
							
							<td class="d-none d-md-table-cell">
								<?php // The method's image, its thumbnail; its alt the image's own, else the method's name. ?>
								<?php if (!empty($item->image->thumbnail_url)) : ?>
									<img src="<?php echo $this->escape($item->image->thumbnail_url); ?>" alt="<?php echo $this->escape(trim((string) ($item->image->alt ?? '')) !== '' ? $item->image->alt : $item->name); ?>" width="48" loading="lazy">
								<?php endif; ?>
							</td>

							<td class="has-context">
								<?php if (isset($item->checked_out) && $item->checked_out && ($canEdit || $canChange)) : ?>
									<?php echo HTMLHelper::_('jgrid.checkedout', $i, $item->uEditor, $item->checked_out_time, 'payments.', AlfaHelper::canCheckin(section: 'payments', holder: (int) $item->checked_out, user: $user)); ?>
								<?php endif; ?>
								<?php if ($canEdit) : ?>
									<a href="<?php echo Route::_('index.php?option=com_alfa&task=payment.edit&id='.(int) $item->id); ?>">
									<?php echo $this->escape($item->name); ?>
									</a>
								<?php else : ?>
												<?php echo $this->escape($item->name); ?>
								<?php endif; ?>
							</td>

                            <td>
                                <?php echo $this->escape($item->type);?>
                            </td>

                            <td>
                                <?php
                                    echo $this->escape(implode(', ', array_column($item->categories, 'name')));
                                ?>
                            </td>

                            <td>
                                <?php
                                    echo $this->escape(implode(', ', array_column($item->manufacturers, 'name')));
                                ?>
                            </td>

                            <td>
                                <?php
                                    // Joomla core usergroups expose `title`, not `name`.
                                    echo $this->escape(implode(', ', array_column($item->usergroups, 'title')));
                                ?>
                            </td>

                            <td>
                                <?php
                                    echo $this->escape(implode(', ', array_column($item->places, 'name')));
                                ?>
                            </td>

                            <td>
                                <?php
                                    echo $this->escape(implode(', ', array_column($item->users, 'name')));
                                ?>
                            </td>

                            <td>
                                <?php
                                    // No linked shipping method = offered with every shipping method.
                                    echo $item->shipments
                                        ? $this->escape(implode(', ', array_column($item->shipments, 'name')))
                                        : Text::_('COM_ALFA_FORM_SHIPMENT_ALL');
                                ?>
                            </td>
							
							<td class="d-none d-lg-table-cell">
							<?php echo $item->id; ?>

							</td><?php echo Columns::cells($columnsByAnchor, Columns::END, $item); ?><?php echo Actions::cell($this->pluginRowActions ?? [], $i, $item); ?>



						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>

				<?php echo $this->pagination->getListFooter(); ?>
				<?php endif; ?>

                <?php echo $this->filterForm->renderControlFields(); ?>
			</div>
		</div>
	</div>
</form>