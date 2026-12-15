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
use Alfa\Component\Alfa\Administrator\Helper\Columns;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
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
$treeOrder = $this->treeOrder;
$hasFilters = !empty($this->activeFilters);

if ($saveOrder && !empty($this->items)) {
	$saveOrderingUrl = 'index.php?option=com_alfa&task=places.saveOrderAjax&tmpl=component&' . Session::getFormToken() . '=1';
	HTMLHelper::_('draggablelist.draggable');
}

?>

<form action="<?php echo Route::_('index.php?option=com_alfa&view=places'); ?>" method="post"
	  name="adminForm" id="adminForm">
	<div class="row">
		<div class="col-md-12">
			<div id="j-main-container" class="j-main-container">
			<?php echo LayoutHelper::render('joomla.searchtools.default', array('view' => $this)); ?>

			<?php echo LayoutHelper::render('places.tip', $this->placesTip, null, ['component' => 'com_alfa', 'client' => 1]); ?>

				<div class="clearfix"></div>
				<?php if (empty($this->items)) : ?>
					<div class="alert alert-info">
						<span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo \Joomla\CMS\Language\Text::_("INFO"); ?></span>
						<?php echo \Joomla\CMS\Language\Text::_("JGLOBAL_NO_MATCHING_RESULTS"); ?>
					</div>
				<?php else : ?>
<?php
// Plugin-contributed columns. No anchors are declared for this grid yet, so every
// contribution folds into Columns::END and renders after the last core column.
$columnsByAnchor = Columns::prepare($this->pluginColumns ?? [], []);
?><?php echo $this->renderSlot('before-grid'); ?><?php echo Actions::bulkBar($this->pluginBulkActions ?? []); ?>
				<div class="table-responsive">
				<table class="table table-striped" id="placeList" data-name="com_alfa.places">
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
						
						<th class='left'>
							<?php echo HTMLHelper::_('searchtools.sort',  'COM_ALFA_PLACES_NAME', 'name', $listDirn, $listOrder); ?>
						</th>
						<th class='left'>
							<?php echo HTMLHelper::_('searchtools.sort',  'COM_ALFA_PLACES_ISO_CODE', 'a.code2', $listDirn, $listOrder); ?>
						</th>
						<th class='left'>
							<?php echo HTMLHelper::_('searchtools.sort',  'COM_ALFA_PLACES_CODE3', 'a.code3', $listDirn, $listOrder); ?>
						</th>
						<th class='left'>
							<?php echo HTMLHelper::_('searchtools.sort',  'COM_ALFA_PLACES_CURRENCY', 'currency.name', $listDirn, $listOrder); ?>
						</th>

					<th scope="col" class="w-3 d-none d-lg-table-cell" >

						<?php echo HTMLHelper::_('searchtools.sort',  'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>					</th><?php echo Columns::heads($columnsByAnchor, Columns::END); ?><?php echo Actions::head($this->pluginRowActions ?? []); ?>
					</tr>
					</thead>
					<tbody <?php if (!empty($saveOrder)) :?> class="js-draggable" data-url="<?php echo $saveOrderingUrl; ?>" data-direction="<?php echo strtolower($listDirn); ?>" <?php endif; ?>>
					<?php foreach ($this->items as $i => $item) :
						$ordering   = ($listOrder == 'a.ordering');
						$canEdit    = AlfaHelper::can(section: 'places', action: 'edit', user: $user);
						$canChange  = AlfaHelper::can(section: 'places', action: 'edit.state', user: $user);
						$canCreate  = AlfaHelper::can(section: 'places', action: 'create', user: $user);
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
								<?php echo HTMLHelper::_('jgrid.published', $item->state, $i, 'places.', $canChange, 'cb'); ?>
							</td>
							
							<?php // In the tree order a place sits under its parent, one step in a level; in any other, or found by a search or a filter, its trail says where it is. ?>
							<td class="has-context"<?php echo $treeOrder && (int) $item->depth > 0 ? ' style="padding-inline-start: ' . (0.5 + 1.5 * min(8, (int) $item->depth)) . 'rem;"' : ''; ?> data-places-depth="<?php echo (int) $item->depth; ?>">
								<?php if (isset($item->checked_out) && $item->checked_out && ($canEdit || $canChange)) : ?>
									<?php echo HTMLHelper::_('jgrid.checkedout', $i, $item->uEditor, $item->checked_out_time, 'places.', AlfaHelper::canCheckin(section: 'places', holder: (int) $item->checked_out, user: $user)); ?>
								<?php endif; ?>
								<?php if ($canEdit) : ?>
									<a href="<?php echo Route::_('index.php?option=com_alfa&task=place.edit&id='.(int) $item->id); ?>"><?php echo $this->escape($item->name); ?></a>
								<?php else : ?>
									<?php echo $this->escape($item->name); ?>
								<?php endif; ?>
								<?php if (!empty($item->source_retired)) : ?>
									<span class="badge bg-warning text-dark" title="<?php echo $this->escape(Text::sprintf('COM_ALFA_PLACES_RETIRED_SINCE', $item->source_retired)); ?>"><?php echo Text::_('COM_ALFA_PLACES_RETIRED'); ?></span>
								<?php elseif (empty($item->source_key)) : ?>
									<span class="badge bg-secondary"><?php echo Text::_('COM_ALFA_PLACES_OWN'); ?></span>
								<?php endif; ?>
								<?php if (isset($this->countryRows[(int) $item->id])) : ?>
									<?php echo LayoutHelper::render('places.country', ['id' => (int) $item->id, 'i' => $i, 'canLoad' => $canCreate] + $this->countryRows[(int) $item->id], null, ['component' => 'com_alfa', 'client' => 1]); ?>
								<?php endif; ?>
								<?php if ((string) ($item->trail ?? '') !== '' && (!$treeOrder || $hasFilters)) : ?>
									<div class="small text-muted" data-places-trail><?php echo $this->escape((string) $item->trail); ?></div>
								<?php endif; ?>

							</td>
							<td>
								<?php echo $this->escape((string) ($item->code2 !== '' ? $item->code2 : ($item->subdivision_code ?? ''))); ?>
							</td>
							<td>
								<?php echo $item->code3; ?>
							</td>
							<td>
								<?php if ((string) ($item->currency_name ?? '') !== '') : ?>
									<?php echo $this->escape((string) $item->currency_name); ?>
								<?php elseif ((string) ($item->currency_inherited ?? '') !== '') : ?>
									<span class="text-muted" data-places-currency="inherited"><?php echo $this->escape(Text::sprintf('COM_ALFA_PLACES_CURRENCY_INHERITED', (string) $item->currency_inherited)); ?></span>
								<?php endif; ?>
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