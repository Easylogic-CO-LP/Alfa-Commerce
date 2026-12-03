<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The Manufacturers tab of the editor's Alfa Commerce window. On its list, the manufacturers with the list's own
 * search, ordering and pages, kept apart from the manufacturers screen's (modal=1); published and unpublished ones are
 * listed, as on that screen, each with its logo. A manufacturer is ticked, or several, and Show says what the text
 * holds:
 *
 *   Manufacturer card  {amanufacturer 3}, several ticked {amanufacturer 3,5} in the order ticked; Logo unticked logo=0,
 *                      Name unticked name=0;
 *   Its products       {amanufacturer 3 show=products}, How many count=4, the sort order=price, no link to the list of
 *                      its products after them link=0;
 *   Link               a plain link to the manufacturer's page, index.php?option=com_alfa&view=manufacturer&id=3, with
 *                      the words, title and tab of the Link panel. The manufacturer's page reads no filter from its
 *                      address, so the link takes none.
 *
 * Its products and Link take one manufacturer: while one of them is chosen a tick replaces the one before. With one
 * manufacturer ticked for Its products, Filters opens the Filters page (filters=3): the choices a shopper has on the
 * list of its products (the layout editorwindow.filters), written into the variable (on_sale=1 price_max=50). The ticks
 * and choices are kept by the window's script (editor-window.js) across the list's pages and the Filters page, and
 * every choice is written into "Will put in the text:".
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Manufacturers\HtmlView $this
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

foreach (['TICK_MANUFACTURER', 'MANUFACTURER_PARTS_NONE'] as $key) {
    Text::script('COM_ALFA_EDITOR_WINDOW_' . $key);
}

$layouts = ['component' => 'com_alfa', 'client' => 1];
$onFilters = $this->filtersFor > 0;

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn = $this->escape($this->state->get('list.direction'));
$iconStates = [-2 => 'icon-trash', 0 => 'icon-unpublish', 1 => 'icon-publish', 2 => 'icon-archive'];
$shows = $onFilters
    ? ['products' => 'SHOW_MANUFACTURER_PRODUCTS']
    : ['card' => 'SHOW_MANUFACTURER_CARD', 'products' => 'SHOW_MANUFACTURER_PRODUCTS', 'link' => 'SHOW_LINK'];
$root = ' data-ew data-ew-editor="' . $this->escape($this->window->editor) . '"'
    . ($onFilters ? ' data-ew-manufacturer-filters-for="' . $this->filtersFor . '" data-ew-manufacturer-filters-name="' . $this->escape($this->filtersName) . '"' : '');
?>
<div class="container-popup"<?php echo $root; ?>>
    <?php echo LayoutHelper::render('editorwindow.tabs', ['tabs' => $this->windowTabs, 'active' => EditorWindow::TAB_MANUFACTURERS], null, $layouts); ?>

    <?php if ($onFilters) : ?>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <h2 class="h5 mb-0"><?php echo Text::sprintf('COM_ALFA_EDITOR_WINDOW_FILTERS_OF', $this->escape($this->filtersName)); ?></h2>
            <a class="btn btn-secondary btn-sm" href="<?php echo Route::_($this->window->manufacturers()); ?>"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_BACK_TO_MANUFACTURERS'); ?></a>
        </div>
        <p class="small"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_FILTERS_DESC'); ?></p>
    <?php else : ?>
        <p class="small"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURERS_HELP'); ?></p>
    <?php endif; ?>

    <div class="border rounded p-2 mb-3">
        <?php if (!$onFilters) : ?>
            <p class="d-flex flex-wrap align-items-center gap-2 mb-2" data-ew-ticked-line hidden>
                <span class="fw-semibold"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURERS_TICKED'); ?></span>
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
            <div class="mb-2" data-ew-for-show="card">
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" id="ew-option-logo" data-ew-option="logo" checked>
                    <label class="form-check-label" for="ew-option-logo"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_LOGO'); ?></label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" id="ew-option-name" data-ew-option="name" checked>
                    <label class="form-check-label" for="ew-option-name"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_NAME'); ?></label>
                </div>
                <div class="form-text"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_CARD_DESC'); ?></div>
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
                <div class="form-text" id="ew-option-link-desc"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_LINK_AFTER_DESC'); ?></div>
            </div>
            <div class="col-12 col-md-5" data-ew-for-show="products">
                <label class="form-label" for="ew-order"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_SORT'); ?></label>
                <select class="form-select form-select-sm" id="ew-order" data-ew-order aria-describedby="ew-order-desc">
                    <option value=""><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_SORT_OWN'); ?></option>
                    <?php foreach ($this->sorts() as $word => $sort) : ?>
                        <option value="<?php echo $this->escape($word); ?>"><?php echo $this->escape($sort['label']); ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text" id="ew-order-desc"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_SORT_DESC'); ?></div>
            </div>
            <?php if (!$onFilters) : ?>
                <div class="col-12 col-md-4 align-self-center" data-ew-for-show="products">
                    <a class="btn btn-outline-primary btn-sm" href="#" data-ew-filters-go hidden><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_FILTERS_GO'); ?></a>
                    <div class="form-text"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_FILTERS_GO_DESC'); ?></div>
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
                <caption class="visually-hidden"><?php echo Text::_('COM_ALFA_MANUFACTURERS_MODAL_CAPTION'); ?></caption>
                <thead>
                    <tr>
                        <th scope="col" class="w-1"><span class="visually-hidden"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_TICK_COLUMN'); ?></span></th>
                        <th scope="col" class="w-1 text-center">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'a.state', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col" class="w-1"><span class="visually-hidden"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_LOGO'); ?></span></th>
                        <th scope="col">
                            <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_MANUFACTURERS_NAME', 'name', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col" class="w-1 d-none d-md-table-cell">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($this->items as $i => $item) : ?>
                        <?php
                        // The manufacturer as staff know it: its name in their language, else its number. The variable and
                        // the link name it by its number, which never changes.
                        $title = trim((string) ($item->name ?? '')) ?: '#' . (int) $item->id;
                        $tickId = 'ew-manufacturer-' . (int) $item->id;
                        $logo = $this->logos[(int) $item->id] ?? '';
                        ?>
                        <tr class="row<?php echo $i % 2; ?>">
                            <td>
                                <input class="form-check-input" type="checkbox" id="<?php echo $tickId; ?>" value="<?php echo (int) $item->id; ?>" data-ew-manufacturer
                                       data-ew-name="<?php echo $this->escape($title); ?>"
                                       data-ew-filters-address="<?php echo $this->escape(Route::_($this->window->manufacturerFilters((int) $item->id), false)); ?>">
                            </td>
                            <td class="text-center">
                                <span class="tbody-icon">
                                    <span class="<?php echo $iconStates[(int) $item->state] ?? 'icon-unpublish'; ?>" aria-hidden="true"></span>
                                </span>
                            </td>
                            <td>
                                <?php if ($logo !== '') : ?>
                                    <img src="<?php echo $this->escape($logo); ?>" alt="" width="40" height="40" class="object-fit-contain" loading="lazy">
                                <?php endif; ?>
                            </td>
                            <th scope="row">
                                <label for="<?php echo $tickId; ?>"><?php echo $this->escape($title); ?></label>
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
