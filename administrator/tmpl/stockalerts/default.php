<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\Actions;
use Alfa\Component\Alfa\Administrator\Helper\Columns;
use Alfa\Component\Alfa\Administrator\Helper\EmailAddress;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

/** @var \Alfa\Component\Alfa\Administrator\View\Stockalerts\HtmlView $this */

$wa = $this->getDocument()->getWebAssetManager();
$wa->useStyle('com_alfa.admin')
    ->useScript('com_alfa.admin')
    ->useScript('multiselect');
// The menu that hides columns is the list's own screen's: a product's alerts in a window show them all.
$this->isModal || $wa->useScript('table.columns');

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn = $this->escape($this->state->get('list.direction'));

$columnsByAnchor = Columns::prepare($this->pluginColumns ?? [], []);   // END-only folding
// A row is chosen for the toolbar's Delete: on the list's own screen, for a user who may delete.
$choose = $this->canDelete && !$this->isModal;
?>

<form action="<?php echo Route::_('index.php?option=com_alfa&view=stockalerts'
          . ($this->isModal ? '&tmpl=component&modal=1' : '')); ?>" method="post"
      name="adminForm" id="adminForm">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>

                <div class="clearfix"></div><?php echo $this->renderSlot('before-grid'); ?><?php echo Actions::bulkBar($this->pluginBulkActions ?? []); ?>

                <?php if (empty($this->items)) : ?>
                    <div class="alert alert-info">
                        <span class="icon-info-circle" aria-hidden="true"></span>
                        <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
                    </div>
                <?php else : ?>
                <div class="table-responsive">
                <table class="table table-striped" id="stockalertsList" data-name="com_alfa.stockalerts">
                    <caption class="visually-hidden"><?php echo Text::_('COM_ALFA_STOCKALERTS_TITLE'); ?></caption>
                    <thead>
                    <tr>
                        <?php if ($choose) : ?>
                        <td class="w-1 text-center">
                            <?php echo HTMLHelper::_('grid.checkall'); ?>
                        </td>
                        <?php endif; ?>
                        <th scope="col">
                            <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_STOCKALERTS_HEADING_PRODUCT', 'name', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col"><?php echo Text::_('COM_ALFA_STOCKALERTS_HEADING_EMAIL'); ?></th>
                        <th scope="col" class="d-none d-md-table-cell"><?php echo Text::_('COM_ALFA_STOCKALERTS_HEADING_CUSTOMER'); ?></th>
                        <th scope="col" class="d-none d-lg-table-cell">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_LANGUAGE', 'a.language', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col" class="text-nowrap">
                            <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_STOCKALERTS_HEADING_ASKED', 'a.created', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col" class="text-center">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'a.notified', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col" class="text-nowrap d-none d-md-table-cell"><?php echo Text::_('COM_ALFA_STOCKALERTS_HEADING_SENT'); ?></th>
                        <th scope="col" class="w-3 d-none d-lg-table-cell">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>
                        </th><?php echo Columns::heads($columnsByAnchor, Columns::END); ?><?php echo Actions::head($this->pluginRowActions ?? []); ?>

                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($this->items as $i => $item) : ?>
                        <?php // Its e-mail sent; waiting for the product; or written and not gone, with its task (StockAlerts::written()).
                              [$badge, $state] = match (true) {
                                  $item->notified !== null => ['bg-success', 'SENT'],
                                  $item->waiting !== null => ['bg-warning text-dark', 'WAITING'],
                                  default => ['bg-danger', 'NOT_SENT'],
                              }; ?>
                        <tr class="row<?php echo $i % 2; ?>">
                            <?php if ($choose) : ?>
                            <td class="text-center">
                                <?php echo HTMLHelper::_('grid.id', $i, (int) $item->id, false, 'cid', 'cb', (string) $item->email); ?>
                            </td>
                            <?php endif; ?>
                            <th scope="row">
                                <?php echo $this->escape((string) $item->name !== '' ? (string) $item->name : '#' . (int) $item->id_item); ?>
                                <?php if ((int) $item->id_combination > 0) : ?>
                                    <div class="small"><?php echo $this->escape($item->variant !== '' ? $item->variant : Text::sprintf('COM_ALFA_INVENTORY_COMBINATION_N', (int) $item->id_combination)); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($item->item_sku)) : ?>
                                    <div class="small text-muted"><code class="raw-value"><?php echo $this->escape($item->item_sku); ?></code></div>
                                <?php endif; ?>
                            </th>
                            <td><?php echo EmailAddress::forCell((string) $item->email); ?></td>
                            <td class="d-none d-md-table-cell">
                                <?php if ((int) $item->id_user === 0) : ?>
                                    <span class="text-muted"><?php echo Text::_('COM_ALFA_STOCKALERTS_GUEST'); ?></span>
                                <?php elseif ($this->canEditCustomers && (int) $item->customer_id > 0) : ?>
                                    <a href="<?php echo Route::_('index.php?option=com_alfa&task=user.edit&id=' . (int) $item->customer_id); ?>">
                                        <?php echo $this->escape((string) ($item->user_name ?? '') !== '' ? (string) $item->user_name : '#' . (int) $item->id_user); ?>
                                    </a>
                                <?php else : ?>
                                    <?php echo $this->escape((string) ($item->user_name ?? '') !== '' ? (string) $item->user_name : '#' . (int) $item->id_user); ?>
                                <?php endif; ?>
                            </td>
                            <td class="d-none d-lg-table-cell">
                                <?php echo $this->escape((string) ($item->language_title ?? '') !== '' ? (string) $item->language_title : (string) $item->language); ?>
                            </td>
                            <td class="text-nowrap"><?php echo HTMLHelper::_('date', $item->created, Text::_('DATE_FORMAT_LC5')); ?></td>
                            <td class="text-center">
                                <span class="badge <?php echo $badge; ?>"<?php echo $state === 'NOT_SENT' ? ' title="' . $this->escape(Text::_('COM_ALFA_STOCKALERTS_STATE_NOT_SENT_DESC')) . '"' : ''; ?>>
                                    <?php echo Text::_('COM_ALFA_STOCKALERTS_STATE_' . $state); ?>
                                </span>
                            </td>
                            <td class="text-nowrap d-none d-md-table-cell">
                                <?php echo $item->notified === null ? '' : HTMLHelper::_('date', $item->notified, Text::_('DATE_FORMAT_LC5')); ?>
                            </td>
                            <td class="d-none d-lg-table-cell"><?php echo (int) $item->id; ?></td><?php echo Columns::cells($columnsByAnchor, Columns::END, $item); ?><?php echo Actions::cell($this->pluginRowActions ?? [], $i, $item); ?>

                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>

                <?php echo $this->pagination->getListFooter(); ?>
                <?php endif; ?>

                <input type="hidden" name="task" value=""/>
                <input type="hidden" name="boxchecked" value="0"/>
                <?php echo HTMLHelper::_('form.token'); ?>
            </div>
        </div>
    </div>
</form>
