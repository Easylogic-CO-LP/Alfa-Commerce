<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\Actions;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Columns;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

$wa = $this->getDocument()->getWebAssetManager();
$wa->useStyle('com_alfa.admin')
    ->useScript('com_alfa.admin')
    ->useScript('table.columns')
    ->usePreset('com_alfa.toast');

$user = $this->getCurrentUser();
$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn = $this->escape($this->state->get('list.direction'));
$saveOrder = $listOrder == 'a.ordering';

if ($saveOrder && !empty($this->items)) {
    $saveOrderingUrl = 'index.php?option=com_alfa&task=pagesections.saveOrderAjax&tmpl=component&' . Session::getFormToken() . '=1';
    HTMLHelper::_('draggablelist.draggable');
}

// Plugin-declared columns (onAlfaAdminListColumns), folded after the last core column.
$columnsByAnchor = Columns::prepare($this->pluginColumns ?? [], ['categories']);
$canEdit = AlfaHelper::can(section: 'pagesections', action: 'edit', user: $user);
$canChange = AlfaHelper::can(section: 'pagesections', action: 'edit.state', user: $user);
?>

<form action="<?php echo Route::_('index.php?option=com_alfa&view=pagesections'); ?>" method="post" name="adminForm" id="adminForm">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>

                <div class="clearfix"></div><?php echo $this->renderSlot('before-grid'); ?><?php echo Actions::bulkBar($this->pluginBulkActions ?? []); ?>

                <p class="text-muted"><?php echo Text::_('COM_ALFA_PAGESECTIONS_ORDER_HELP'); ?></p>

                <?php if (empty($this->items)) : ?>
                    <div class="alert alert-info">
                        <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                        <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
                    </div>
                <?php else : ?>
                <table class="table table-striped" id="pagesectionList">
                    <thead>
                    <tr>
                        <th class="w-1 text-center">
                            <?php echo HTMLHelper::_('grid.checkall'); ?>
                        </th>
                        <th scope="col" class="w-1 text-center d-none d-md-table-cell">
                            <?php echo HTMLHelper::_('searchtools.sort', '', 'a.ordering', $listDirn, $listOrder, null, 'asc', 'JGRID_HEADING_ORDERING', 'icon-menu-2'); ?>
                        </th>
                        <th scope="col" class="w-1 text-center">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'a.state', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col">
                            <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_PAGESECTIONS_TITLE', 'title', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col" class="d-none d-md-table-cell">
                            <?php echo Text::_('COM_ALFA_PAGESECTIONS_PLACEMENT'); ?>
                        </th>
                        <th scope="col" class="d-none d-md-table-cell">
                            <?php echo Text::_('COM_ALFA_FORM_LBL_PAGESECTION_CATEGORIES'); ?>
                        </th>
                        <?php echo Columns::heads($columnsByAnchor, 'categories'); ?>
                        <th scope="col" class="w-3 d-none d-lg-table-cell">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>
                        </th><?php echo Columns::heads($columnsByAnchor, Columns::END); ?><?php echo Actions::head($this->pluginRowActions ?? []); ?>
                    </tr>
                    </thead>
                    <tbody <?php if (!empty($saveOrder)) : ?> class="js-draggable" data-url="<?php echo $saveOrderingUrl; ?>" data-direction="<?php echo strtolower($listDirn); ?>" <?php endif; ?>>
                    <?php foreach ($this->items as $i => $item) : ?>
                        <?php
                            // A section without a title of its own is named by its one variable, else by its key.
                            $title = trim((string) $item->title);
                            $shownAs = (string) ($item->shown_as ?? '');
                            $name = $title !== '' ? $title : ($shownAs !== '' ? $shownAs : (string) $item->section_key);
                        ?>
                        <tr class="row<?php echo $i % 2; ?>" data-draggable-group="1" data-transition>
                            <td class="text-center">
                                <?php echo HTMLHelper::_('grid.id', $i, $item->id); ?>
                            </td>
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
                                    <input type="text" name="order[]" size="5" value="<?php echo (int) $item->ordering; ?>" class="width-20 text-area-order hidden">
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php // With its dates: a published section that has ended or not begun shows Joomla's expired or pending icon. ?>
                                <?php echo HTMLHelper::_('jgrid.published', $item->state, $i, 'pagesections.', $canChange, 'cb', $item->publish_up, $item->publish_down); ?>
                            </td>
                            <td>
                                <?php if (isset($item->checked_out) && $item->checked_out && ($canEdit || $canChange)) : ?>
                                    <?php echo HTMLHelper::_('jgrid.checkedout', $i, $item->uEditor, $item->checked_out_time, 'pagesections.', AlfaHelper::canCheckin(section: 'pagesections', holder: (int) $item->checked_out, user: $user)); ?>
                                <?php endif; ?>
                                <?php if ($canEdit) : ?>
                                    <a href="<?php echo Route::_('index.php?option=com_alfa&task=pagesection.edit&id=' . (int) $item->id); ?>"
                                       title="<?php echo Text::_('JACTION_EDIT'); ?> <?php echo $this->escape($name); ?>">
                                        <?php echo $this->escape($name); ?>
                                    </a>
                                <?php else : ?>
                                    <?php echo $this->escape($name); ?>
                                <?php endif; ?>
                                <?php if ($title === '') : ?>
                                    <span class="small text-muted">(<?php echo Text::_('COM_ALFA_PAGESECTIONS_TITLE_OWN_NONE'); ?>)</span>
                                <?php endif; ?>
                                <div class="small text-muted">
                                    <?php echo Text::_('COM_ALFA_FORM_LBL_PAGESECTION_KEY'); ?>: <?php echo $this->escape((string) $item->section_key); ?>
                                </div>
                                <?php // The publishing dates and the access level, when the section has them: an empty date is no bound,
                                      // and Public (level 1, which every visitor holds) restricts nobody. ?>
                                <?php if (!empty($item->publish_up)) : ?>
                                    <div class="small text-muted">
                                        <?php echo Text::_('COM_ALFA_FORM_LBL_PAGESECTION_PUBLISH_UP'); ?>: <?php echo HTMLHelper::_('date', $item->publish_up, Text::_('DATE_FORMAT_LC5')); ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($item->publish_down)) : ?>
                                    <div class="small text-muted">
                                        <?php echo Text::_('COM_ALFA_FORM_LBL_PAGESECTION_PUBLISH_DOWN'); ?>: <?php echo HTMLHelper::_('date', $item->publish_down, Text::_('DATE_FORMAT_LC5')); ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ((int) $item->access !== 1) : ?>
                                    <div class="small text-muted">
                                        <?php echo Text::_('COM_ALFA_FORM_LBL_PAGESECTION_ACCESS'); ?>: <?php echo $this->escape((string) ($item->access_level ?? '') !== '' ? (string) $item->access_level : '#' . (int) $item->access); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="d-none d-md-table-cell">
                                <?php $placement = PageSectionPlacement::of((string) $item->placement); ?>
                                <?php echo Text::_($placement->text()); ?>
                                <?php // Placed nowhere by itself: its code, selected whole by a click, to copy into a product's text. ?>
                                <?php if (!$placement->drawnByItself()) : ?>
                                    <div class="small">
                                        <?php echo Text::_('COM_ALFA_PAGESECTIONS_CODE'); ?>:
                                        <code class="user-select-all"><?php echo $this->escape(TextTokens::sectionCode(section: (int) $item->id)); ?></code>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="d-none d-md-table-cell">
                                <?php if ((array) $item->categories === []) : ?>
                                    <span class="text-muted"><?php echo Text::_('COM_ALFA_PAGESECTIONS_ALL_PRODUCTS'); ?></span>
                                <?php else : ?>
                                    <?php echo $this->escape(implode(', ', array_column((array) $item->categories, 'name'))); ?>
                                    <?php if ((int) ($item->with_subcategories ?? 1) === 1) : ?>
                                        <div class="small text-muted"><?php echo Text::_('COM_ALFA_PAGESECTIONS_WITH_SUBCATEGORIES'); ?></div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if ((array) ($item->excluded_categories ?? []) !== []) : ?>
                                    <div class="small text-muted"><?php echo Text::sprintf('COM_ALFA_PAGESECTIONS_EXCEPT', $this->escape(implode(', ', array_column((array) $item->excluded_categories, 'name')))); ?></div>
                                <?php endif; ?>
                            </td>
                            <?php echo Columns::cells($columnsByAnchor, 'categories', $item); ?>
                            <td class="d-none d-lg-table-cell">
                                <?php echo (int) $item->id; ?>
                            </td><?php echo Columns::cells($columnsByAnchor, Columns::END, $item); ?><?php echo Actions::cell($this->pluginRowActions ?? [], $i, $item); ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>

                <?php echo $this->pagination->getListFooter(); ?>
                <?php endif; ?>

                <?php echo $this->filterForm->renderControlFields(); ?>
            </div>
        </div>
    </div>
</form>
