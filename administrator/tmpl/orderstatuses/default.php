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
use Alfa\Component\Alfa\Administrator\Helper\Actions;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Columns;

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
    $saveOrderingUrl = 'index.php?option=com_alfa&task=orderstatuses.saveOrderAjax&tmpl=component&' . Session::getFormToken() . '=1';
    HTMLHelper::_('draggablelist.draggable');
}

// Render a role badge only when the row owns that role: one call per flag,
// blank string when off so the cell collapses cleanly.
$flagBadge = static function (bool $on, string $label): string {
    return $on
        ? '<span class="badge bg-success">' . htmlspecialchars($label, ENT_COMPAT, 'UTF-8') . '</span>'
        : '';
};

// Plugin-contributed columns. Empty when no alfa* platform plugin contributed any,
// in which case every helper below emits nothing.
$columnsByAnchor = Columns::prepare($this->pluginColumns ?? [], []);   // END-only folding

?>

<form action="<?php echo Route::_('index.php?option=com_alfa&view=orderstatuses'); ?>" method="post" name="adminForm" id="adminForm">
    <div class="row">
        <div class="col-md-12">
            <?php echo LayoutHelper::render('joomla.searchtools.default', array('view' => $this)); ?>

            <div class="clearfix"></div><?php echo $this->renderSlot('before-grid'); ?><?php echo Actions::bulkBar($this->pluginBulkActions ?? []); ?>

            <?php if (empty($this->items)) : ?>
            	<div class="alert alert-info">
            		<span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo \Joomla\CMS\Language\Text::_("INFO"); ?></span>
            		<?php echo \Joomla\CMS\Language\Text::_("JGLOBAL_NO_MATCHING_RESULTS"); ?>
            	</div>
            <?php else : ?>
            <div class="table-responsive">
            <table class="table table-striped" id="orderStatusesList" data-name="com_alfa.orderstatuses">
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

                    <th scope="col">
                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_ORDERSTATUSES_NAME', 'name', $listDirn, $listOrder); ?>
                    </th>

                    <th scope="col">
                        <?php echo Text::_('COM_ALFA_ORDERSTATUSES_HEADING_ROLE'); ?>
                    </th>

                    <th scope="col">
                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_FORM_LBL_STOCK_OPERATION', 'a.stock_operation', $listDirn, $listOrder); ?>
                    </th>

                    <th scope="col" class="w-3 d-none d-lg-table-cell" >
                        <?php echo HTMLHelper::_('searchtools.sort',  'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>
                    </th><?php echo Columns::heads($columnsByAnchor, Columns::END); ?><?php echo Actions::head($this->pluginRowActions ?? []); ?>


                </tr>
                </thead>
                <tbody <?php if (!empty($saveOrder)) :?> class="js-draggable" data-url="<?php echo $saveOrderingUrl; ?>" data-direction="<?php echo strtolower($listDirn); ?>" <?php endif; ?>>
                <?php foreach ($this->items as $i => $item) :
                    $ordering   = ($listOrder == 'a.ordering');
                    $canEdit    = AlfaHelper::can(section: 'orderstatuses', action: 'edit', user: $user);
                    $canChange  = AlfaHelper::can(section: 'orderstatuses', action: 'edit.state', user: $user);
                    ?>

                    <tr class="row<?php echo $i % 2; ?>" data-draggable-group='1' data-transition=''>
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
                            <?php echo HTMLHelper::_('jgrid.published', $item->state, $i, 'orderstatuses.', $canChange, 'cb'); ?>
                        </td>

                        <td class="has-context">
                            <?php if (isset($item->checked_out) && $item->checked_out && ($canEdit || $canChange)) : ?>
                                <?php echo HTMLHelper::_('jgrid.checkedout', $i, $item->uEditor, $item->checked_out_time, 'orderstatuses.', AlfaHelper::canCheckin(section: 'orderstatuses', holder: (int) $item->checked_out, user: $user)); ?>
                            <?php endif; ?>
                            <?php if ($canEdit) : ?>
                                <a 
                                    style="padding:5px 10px;
                                        border-radius:5px;
                                        background-color: <?php echo $this->escape($item->bg_color); ?>;
                                        color: <?php echo $this->escape($item->color); ?> !important;
                                        text-decoration: none;"

                                    href="<?php echo Route::_('index.php?option=com_alfa&task=orderstatus.edit&id='.(int) $item->id); ?>">
                                <?php echo $this->escape($item->name); ?>
                                </a>
                            <?php else : ?>
                                <?php echo $this->escape($item->name); ?>
                            <?php endif; ?>
                        </td>

                        <td>
                            <?php
                            echo $flagBadge((bool) ($item->is_initial ?? 0),   Text::_('COM_ALFA_ORDERSTATUSES_BADGE_INITIAL'))
                                . ' ' . $flagBadge((bool) ($item->is_cancelled ?? 0), Text::_('COM_ALFA_ORDERSTATUSES_BADGE_CANCELLED'))
                                . ' ' . $flagBadge((bool) ($item->is_customer_cancel ?? 0), Text::_('COM_ALFA_ORDERSTATUSES_BADGE_CUSTOMER_CANCEL'))
                                . ' ' . $flagBadge((bool) ($item->is_completed ?? 0), Text::_('COM_ALFA_ORDERSTATUSES_BADGE_COMPLETED'));
                            ?>
                        </td>

                        <td>
                            <?php echo Text::_($item->stock_operation ? 'COM_ALFA_ORDERSTATUS_STOCK_KEEP' : 'COM_ALFA_ORDERSTATUS_STOCK_REMOVE'); ?>
                        </td>

                        <td class="d-none d-lg-table-cell text-center">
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

</form>