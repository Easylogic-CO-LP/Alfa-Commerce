<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The categories in a modal, to put one in a text: the editor's Alfa product button (EditorButtons) opens it from its
 * products modal. A category's name puts {acategory 5} where the editor's cursor is, through Joomla's
 * modal-content-select script, as Joomla's own buttons do, and Alfa Commerce draws the category's first products there.
 * The choices above the list are written into the variable the name puts in: how many products (count=), in which of
 * the shop's orders (order=), only the featured ones (featured=1), without the link to the category (link=0); the
 * script variable-options.js keeps every name's variable in step with them, changing nothing but its data-html. The
 * list's own search, ordering and pages are kept apart from the categories screen's (modal=1); published and
 * unpublished categories are listed, as on that screen, each under its parents' names.
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Categories\HtmlView $this
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Service\Catalog\ProductCards;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$this->getDocument()->getWebAssetManager()
    ->useScript('core')
    ->useScript('modal-content-select')
    ->useScript('com_alfa.variable-options');

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn = $this->escape($this->state->get('list.direction'));
$iconStates = [-2 => 'icon-trash', 0 => 'icon-unpublish', 1 => 'icon-publish', 2 => 'icon-archive'];
?>
<div class="container-popup">
    <form action="<?php echo Route::_($this->pickAddress()); ?>" method="post" name="adminForm" id="adminForm">

        <p><?php echo Text::_('COM_ALFA_CATEGORIES_MODAL_TOKEN_NOTE'); ?></p>
        <?php if ($this->pickProducts) : ?>
            <p><a class="btn btn-secondary btn-sm" href="<?php echo Route::_($this->productsAddress()); ?>"><?php echo Text::_('COM_ALFA_CATEGORIES_MODAL_CHOOSE_PRODUCT'); ?></a></p>
        <?php endif; ?>

        <?php // The variable's choices: not posted with the list, only written into each name's variable. ?>
        <fieldset class="row g-2 align-items-end mb-3" data-variable-options>
            <legend class="visually-hidden"><?php echo Text::_('COM_ALFA_CATEGORIES_MODAL_OPTIONS'); ?></legend>
            <div class="col-6 col-md-2">
                <label class="form-label" for="variable-count"><?php echo Text::_('COM_ALFA_CATEGORIES_MODAL_COUNT'); ?></label>
                <input type="number" class="form-control form-control-sm" id="variable-count" min="1" max="<?php echo ProductCards::CATEGORY_COUNT_MAX; ?>"
                       placeholder="<?php echo ProductCards::CATEGORY_COUNT; ?>" data-variable-option="count">
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label" for="variable-order"><?php echo Text::_('COM_ALFA_CATEGORIES_MODAL_ORDER'); ?></label>
                <select class="form-select form-select-sm" id="variable-order" data-variable-option="order">
                    <option value=""><?php echo Text::_('COM_ALFA_CATEGORIES_MODAL_ORDER_OWN'); ?></option>
                    <?php foreach ($this->variableOrders() as $word => $label) : ?>
                        <option value="<?php echo $this->escape($word); ?>"><?php echo $this->escape($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="variable-featured" value="1" data-variable-option="featured">
                    <label class="form-check-label" for="variable-featured"><?php echo Text::_('COM_ALFA_CATEGORIES_MODAL_FEATURED'); ?></label>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="variable-link" value="1" checked data-variable-option="link" data-off="0" data-default="1">
                    <label class="form-check-label" for="variable-link"><?php echo Text::_('COM_ALFA_CATEGORIES_MODAL_LINK'); ?></label>
                </div>
            </div>
            <p class="form-text col-12 mb-0"><?php echo Text::_('COM_ALFA_CATEGORIES_MODAL_OPTIONS_DESC'); ?></p>
        </fieldset>

        <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>

        <?php if (empty($this->items)) : ?>
            <div class="alert alert-info">
                <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
            </div>
        <?php else : ?>
            <table class="table table-sm">
                <caption class="visually-hidden"><?php echo Text::_('COM_ALFA_CATEGORIES_MODAL_CAPTION'); ?></caption>
                <thead>
                    <tr>
                        <th scope="col" class="w-1 text-center">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'a.state', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col">
                            <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_CATEGORIES_NAME', 'name', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col" class="w-1 d-none d-md-table-cell">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($this->items as $i => $item) : ?>
                        <?php
                        // The category as staff know it: its name in their language, else its number. The variable names
                        // it by its number, which never changes; the choices above are added to it as they are made.
                        $title = trim((string) ($item->name ?? '')) ?: '#' . (int) $item->id;
                        $attributes = 'data-content-select data-content-type="com_alfa.category"'
                            . ' data-id="' . (int) $item->id . '"'
                            . ' data-title="' . $this->escape($title) . '"'
                            . ' data-variable-base="' . $this->escape('acategory ' . (int) $item->id) . '"'
                            . ' data-html="' . $this->escape('{acategory ' . (int) $item->id . '}') . '"';
                        ?>
                        <tr class="row<?php echo $i % 2; ?>">
                            <td class="text-center">
                                <span class="tbody-icon">
                                    <span class="<?php echo $iconStates[(int) $item->state] ?? 'icon-unpublish'; ?>" aria-hidden="true"></span>
                                </span>
                            </td>
                            <th scope="row">
                                <a class="select-link" href="javascript:void(0)" <?php echo $attributes; ?>>
                                    <?php echo $this->escape($title); ?>
                                </a>
                                <?php if ((int) ($item->depth ?? 0) > 0) : ?>
                                    <div class="small"><?php echo $this->escape((string) ($item->path ?? '')); ?></div>
                                <?php endif; ?>
                            </th>
                            <td class="small d-none d-md-table-cell"><?php echo (int) $item->id; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php echo $this->pagination->getListFooter(); ?>
        <?php endif; ?>

        <input type="hidden" name="task" value="">
        <input type="hidden" name="boxchecked" value="0">
        <?php echo HTMLHelper::_('form.token'); ?>
    </form>
</div>
