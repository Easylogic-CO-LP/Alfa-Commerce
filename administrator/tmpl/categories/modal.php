<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The Categories tab of the editor's Alfa Commerce window. On its list, "All products" first, then the categories with
 * the list's own search, ordering and pages, kept apart from the categories screen's (modal=1); published and
 * unpublished categories are listed, as on that screen, each under its parents' names. A category is ticked, or
 * several, and Show says what the text holds:
 *
 *   Category card      {acategory 31}, several ticked {acategory 31,32} in the order ticked; Picture image=1, Number of
 *                      products count=1;
 *   Its subcategories  {acategory 30 show=children}, several ticked {acategory 30,40 show=children}, one list;
 *   Its products       {acategory 31 show=products}, How many count=4, the sort order=price, no link to the
 *                      category's page after them link=0; All products {acategory all show=products};
 *   Path               {acategory 31 show=path};
 *   Link               a plain link to the category's page, with the words, title and tab of the Link panel; to all
 *                      the products only where the shop has a page of them (FilterChoices::allProductsPage()).
 *
 * Its products, Path and Link take one category: while one of them is chosen a tick replaces the one before. With one
 * category (or All products) ticked for Its products or Link, Filters opens the Filters page (filters=31,
 * filters=all): the choices a shopper has on that page (the layout editorwindow.filters), written into the variable
 * (manufacturer=3 price_max=50) or into the link's address (filter[manufacturer][]=3&filter[price_max]=50). The ticks
 * and choices are kept by the window's script (editor-window.js) across the list's pages and the Filters page, and
 * every choice is written into "Will put in the text:".
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Categories\HtmlView $this
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\EditorWindow;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductCards;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$this->getDocument()->getWebAssetManager()
    ->useScript('core')
    ->useScript('com_alfa.editor-window');
$layouts = ['component' => 'com_alfa', 'client' => 1];
$onFilters = $this->filtersFor !== '';

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn = $this->escape($this->state->get('list.direction'));
$iconStates = [-2 => 'icon-trash', 0 => 'icon-unpublish', 1 => 'icon-publish', 2 => 'icon-archive'];
$shows = $onFilters
    ? ['products' => 'SHOW_PRODUCTS', 'link' => 'SHOW_LINK']
    : ['card' => 'SHOW_CARD', 'children' => 'SHOW_CHILDREN', 'products' => 'SHOW_PRODUCTS', 'path' => 'SHOW_PATH', 'link' => 'SHOW_LINK'];
$root = ' data-ew data-ew-editor="' . $this->escape($this->window->editor) . '"'
    . ' data-ew-all-link="' . ($this->allProductsLink ? '1' : '0') . '"'
    . ($onFilters ? ' data-ew-filters-for="' . $this->escape($this->filtersFor) . '" data-ew-filters-name="' . $this->escape($this->filtersName) . '"' : '');
$allName = Text::_('COM_ALFA_EDITOR_WINDOW_ALL_PRODUCTS');
?>
<div class="container-popup"<?php echo $root; ?>>
    <?php echo LayoutHelper::render('editorwindow.tabs', ['tabs' => $this->windowTabs, 'active' => EditorWindow::TAB_CATEGORIES], null, $layouts); ?>

    <?php if ($onFilters) : ?>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <h2 class="h5 mb-0"><?php echo Text::sprintf('COM_ALFA_EDITOR_WINDOW_FILTERS_OF', $this->escape($this->filtersName)); ?></h2>
            <a class="btn btn-secondary btn-sm" href="<?php echo Route::_($this->window->categories()); ?>"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_BACK_TO_CATEGORIES'); ?></a>
        </div>
        <p class="small"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_FILTERS_DESC'); ?></p>
    <?php else : ?>
        <p class="small"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_CATEGORIES_HELP'); ?></p>
    <?php endif; ?>

    <div class="border rounded p-2 mb-3">
        <?php if (!$onFilters) : ?>
            <p class="d-flex flex-wrap align-items-center gap-2 mb-2" data-ew-ticked-line hidden>
                <span class="fw-semibold"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_TICKED'); ?></span>
                <span data-ew-ticked></span>
                <button type="button" class="btn btn-link btn-sm p-0" data-ew-untick><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_UNTICK_ALL'); ?></button>
            </p>
        <?php endif; ?>
        <fieldset class="mb-2">
            <legend class="fw-semibold fs-6 float-start w-auto me-2 mb-0"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_SHOW'); ?></legend>
            <?php foreach ($shows as $show => $key) : ?>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="ew-show" id="ew-show-<?php echo $show; ?>" value="<?php echo $show; ?>" data-ew-show>
                    <label class="form-check-label" for="ew-show-<?php echo $show; ?>"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_' . $key); ?></label>
                </div>
            <?php endforeach; ?>
        </fieldset>
        <?php if (!$onFilters) : ?>
            <div class="mb-2" data-ew-for-show="card children">
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" id="ew-option-image" data-ew-option="image">
                    <label class="form-check-label" for="ew-option-image"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_PICTURE'); ?></label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" id="ew-option-count" data-ew-option="count">
                    <label class="form-check-label" for="ew-option-count"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_COUNT'); ?></label>
                </div>
                <div class="form-text"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_CARD_OPTIONS_DESC'); ?></div>
            </div>
        <?php endif; ?>
        <div class="row g-2 mb-2">
            <div class="col-6 col-md-3" data-ew-for-show="products">
                <label class="form-label" for="ew-number"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_HOW_MANY'); ?></label>
                <input type="number" class="form-control form-control-sm" id="ew-number" min="1" max="<?php echo ProductCards::CATEGORY_COUNT_MAX; ?>"
                       placeholder="<?php echo ProductCards::CATEGORY_COUNT; ?>" data-ew-number aria-describedby="ew-number-desc">
                <div class="form-text" id="ew-number-desc"><?php echo Text::sprintf('COM_ALFA_EDITOR_WINDOW_HOW_MANY_DESC', ProductCards::CATEGORY_COUNT, ProductCards::CATEGORY_COUNT_MAX); ?></div>
            </div>
            <div class="col-6 col-md-4 align-self-center" data-ew-for-show="products">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="ew-option-link" data-ew-option="link" checked aria-describedby="ew-option-link-desc">
                    <label class="form-check-label" for="ew-option-link"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_LINK_AFTER'); ?></label>
                </div>
                <div class="form-text" id="ew-option-link-desc"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_LINK_AFTER_DESC'); ?></div>
            </div>
            <div class="col-12 col-md-5" data-ew-for-show="<?php echo $onFilters ? 'products link' : 'products'; ?>">
                <label class="form-label" for="ew-order"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_SORT'); ?></label>
                <select class="form-select form-select-sm" id="ew-order" data-ew-order aria-describedby="ew-order-desc">
                    <option value="" data-ew-ordering=""><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_SORT_OWN'); ?></option>
                    <?php foreach ($this->sorts() as $word => $sort) : ?>
                        <option value="<?php echo $this->escape($word); ?>" data-ew-ordering="<?php echo $this->escape($sort['ordering']); ?>"><?php echo $this->escape($sort['label']); ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text" id="ew-order-desc"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_SORT_DESC'); ?></div>
            </div>
            <?php if (!$onFilters) : ?>
                <div class="col-12 col-md-4 align-self-center" data-ew-for-show="products link">
                    <a class="btn btn-outline-primary btn-sm" href="#" data-ew-filters-go hidden><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_FILTERS_GO'); ?></a>
                    <div class="form-text"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_FILTERS_GO_DESC'); ?></div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($onFilters) : ?>
        <?php echo LayoutHelper::render('editorwindow.filters', ['choices' => $this->filterChoices], null, $layouts); ?>
    <?php else : ?>
        <form action="<?php echo Route::_($this->pickAddress()); ?>" method="post" name="adminForm" id="adminForm">

            <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>

            <table class="table table-sm">
                <caption class="visually-hidden"><?php echo Text::_('COM_ALFA_CATEGORIES_MODAL_CAPTION'); ?></caption>
                <thead>
                    <tr>
                        <th scope="col" class="w-1"><span class="visually-hidden"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_TICK_COLUMN'); ?></span></th>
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
                    <tr>
                        <td>
                            <input class="form-check-input" type="checkbox" id="ew-category-all" value="all" data-ew-category
                                   data-ew-name="<?php echo $this->escape($allName); ?>"
                                   data-ew-filters-address="<?php echo $this->escape(Route::_($this->window->categoryFilters(0), false)); ?>">
                        </td>
                        <td></td>
                        <th scope="row">
                            <label for="ew-category-all"><?php echo $this->escape($allName); ?></label>
                            <div class="small"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_ALL_PRODUCTS_DESC'); ?></div>
                        </th>
                        <td class="d-none d-md-table-cell"></td>
                    </tr>
                    <?php foreach ($this->items as $i => $item) : ?>
                        <?php
                        // The category as staff know it: its name in their language, else its number. The variable and the
                        // link name it by its number, which never changes.
                        $title = trim((string) ($item->name ?? '')) ?: '#' . (int) $item->id;
                        $tickId = 'ew-category-' . (int) $item->id;
                        ?>
                        <tr class="row<?php echo $i % 2; ?>">
                            <td>
                                <input class="form-check-input" type="checkbox" id="<?php echo $tickId; ?>" value="<?php echo (int) $item->id; ?>" data-ew-category
                                       data-ew-name="<?php echo $this->escape($title); ?>"
                                       data-ew-filters-address="<?php echo $this->escape(Route::_($this->window->categoryFilters((int) $item->id), false)); ?>">
                            </td>
                            <td class="text-center">
                                <span class="tbody-icon">
                                    <span class="<?php echo $iconStates[(int) $item->state] ?? 'icon-unpublish'; ?>" aria-hidden="true"></span>
                                </span>
                            </td>
                            <th scope="row">
                                <label for="<?php echo $tickId; ?>"><?php echo $this->escape($title); ?></label>
                                <?php if ((int) ($item->depth ?? 0) > 0) : ?>
                                    <div class="small"><?php echo $this->escape((string) ($item->path ?? '')); ?></div>
                                <?php endif; ?>
                            </th>
                            <td class="small d-none d-md-table-cell"><?php echo (int) $item->id; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if (empty($this->items)) : ?>
                <div class="alert alert-info">
                    <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                    <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
                </div>
            <?php else : ?>
                <?php echo $this->pagination->getListFooter(); ?>
            <?php endif; ?>

            <input type="hidden" name="task" value="">
            <input type="hidden" name="boxchecked" value="0">
            <?php echo HTMLHelper::_('form.token'); ?>
        </form>
    <?php endif; ?>

    <div class="position-sticky bottom-0 bg-body pt-2 pb-1">
        <?php echo LayoutHelper::render('editorwindow.link', [], null, $layouts); ?>
        <?php echo LayoutHelper::render('editorwindow.insert', [], null, $layouts); ?>
    </div>
</div>
