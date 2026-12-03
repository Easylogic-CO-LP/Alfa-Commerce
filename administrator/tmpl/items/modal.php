<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The products list in a modal, with the list's own search (a product's name or SKU), filters, ordering and pages,
 * kept apart from the products screen's (modal=1). As on the products screen, published and unpublished products are
 * listed, and archived or trashed ones through the status filter. What the list is for depends on what opened it
 * ($this->pick):
 *
 *   PICK_RECORD      the field Modal_Item (the product form's Related tab): the name picks the product through
 *                    Joomla's modal-content-select script, as Joomla's own article picker does;
 *   PICK_TOKEN       the Products tab of the editor's Alfa Commerce window: each product's Link (a plain link to its
 *                    page, with the words, title and tab of the Link panel), Card ({aitem 12}) and Parts
 *                    ({aitem 12 show=image,name}, with the ticks and the combination of the Parts panel), and each
 *                    published variant's card ({aitem 12 variant=17});
 *   PICK_FOR_FIELDS  the Fields tab of that window in a text of no product: the line says whose fields these will be,
 *                    and a product's Choose opens its fields, which then put {afield 3 item=12}.
 *
 * In the window, a choice is written into "Will put in the text:" by the window's script (editor-window.js), and Insert
 * puts it where the editor's cursor is.
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Items\HtmlView $this
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\EditorWindow;
use Alfa\Component\Alfa\Administrator\View\Items\HtmlView;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$inWindow = $this->pick !== HtmlView::PICK_RECORD;
$assets = $this->getDocument()->getWebAssetManager()->useScript('core');
$assets->useScript($inWindow ? 'com_alfa.editor-window' : 'modal-content-select');
$layouts = ['component' => 'com_alfa', 'client' => 1];

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn = $this->escape($this->state->get('list.direction'));
$iconStates = [-2 => 'icon-trash', 0 => 'icon-unpublish', 1 => 'icon-publish', 2 => 'icon-archive'];
?>
<div class="container-popup"<?php if ($inWindow) : ?> data-ew data-ew-editor="<?php echo $this->escape($this->window->editor); ?>"<?php endif; ?>>
    <?php if ($inWindow) : ?>
        <?php echo LayoutHelper::render('editorwindow.tabs', ['tabs' => $this->windowTabs, 'active' => $this->pick === HtmlView::PICK_TOKEN ? EditorWindow::TAB_PRODUCTS : EditorWindow::TAB_FIELDS], null, $layouts); ?>
    <?php endif; ?>

    <form action="<?php echo Route::_($this->pickAddress()); ?>" method="post" name="adminForm" id="adminForm">

        <?php if ($this->pick === HtmlView::PICK_FOR_FIELDS) : ?>
            <?php if ($this->window->screen === EditorWindow::SECTION_SCREEN) : ?>
                <p class="d-flex flex-wrap align-items-center gap-2 border rounded p-2 mb-3" data-ew-product-line>
                    <span><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCT_CHOOSE_SECTION'); ?></span>
                    <a class="btn btn-outline-primary btn-sm" href="<?php echo Route::_($this->fieldsAddress(0)); ?>"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_BACK_TO_EACH'); ?></a>
                </p>
            <?php else : ?>
                <p class="border rounded p-2 mb-3" data-ew-product-line><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCT_NONE'); ?></p>
            <?php endif; ?>
        <?php elseif ($this->pick === HtmlView::PICK_TOKEN) : ?>
            <p class="small"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCTS_HELP'); ?></p>
        <?php endif; ?>

        <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>

        <?php if (empty($this->items)) : ?>
            <div class="alert alert-info">
                <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
            </div>
        <?php else : ?>
            <table class="table table-sm">
                <caption class="visually-hidden"><?php echo Text::_('COM_ALFA_ITEMS_SELECT_A_PRODUCT'); ?></caption>
                <thead>
                    <tr>
                        <th scope="col" class="w-1 text-center">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'a.state', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col">
                            <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_ITEMS_NAME', 'name', $listDirn, $listOrder); ?>
                        </th>
                        <?php if ($inWindow) : ?>
                            <th scope="col"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_PUT'); ?></th>
                        <?php endif; ?>
                        <th scope="col" class="d-none d-md-table-cell">
                            <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_ITEMS_SKU', 'a.sku', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col" class="w-1 d-none d-md-table-cell">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($this->items as $i => $item) : ?>
                        <?php
                        // The name the window and the field show, by the refusals' rule (ItemModel::nameForStaff()): the
                        // product's name in the staff member's language, else its number.
                        $title = trim((string) ($item->name ?? '')) ?: '#' . (int) $item->id;
                        $variants = $this->pick === HtmlView::PICK_TOKEN ? ($this->pickVariants[(int) $item->id] ?? []) : [];
                        $variantNames = array_map(
                            static fn (array $variant): array => ['id' => (int) $variant['id'], 'name' => $variant['label'] . ($variant['sku'] !== '' ? ' (' . $variant['sku'] . ')' : '')],
                            $variants,
                        );
                        $row = $this->pick !== HtmlView::PICK_TOKEN ? '' : ' data-ew-product'
                            . ' data-ew-id="' . (int) $item->id . '"'
                            . ' data-ew-name="' . $this->escape($title) . '"'
                            . ' data-ew-href="' . $this->escape($this->productAddress($item)) . '"'
                            . ' data-ew-variants="' . $this->escape((string) json_encode($variantNames, JSON_UNESCAPED_UNICODE)) . '"';
                        ?>
                        <tr class="row<?php echo $i % 2; ?>"<?php echo $row; ?>>
                            <td class="text-center">
                                <span class="tbody-icon">
                                    <span class="<?php echo $iconStates[(int) $item->state] ?? 'icon-unpublish'; ?>" aria-hidden="true"></span>
                                </span>
                            </td>
                            <th scope="row">
                                <?php if ($this->pick === HtmlView::PICK_RECORD) : ?>
                                    <a class="select-link" href="javascript:void(0)" data-content-select data-content-type="com_alfa.item"
                                       data-id="<?php echo (int) $item->id; ?>" data-title="<?php echo $this->escape($title); ?>">
                                        <?php echo $this->escape($title); ?>
                                    </a>
                                <?php elseif ($this->pick === HtmlView::PICK_FOR_FIELDS) : ?>
                                    <a href="<?php echo Route::_($this->fieldsAddress((int) $item->id)); ?>"><?php echo $this->escape($title); ?></a>
                                <?php else : ?>
                                    <?php echo $this->escape($title); ?>
                                <?php endif; ?>
                                <?php if ($variantNames !== []) : ?>
                                    <ul class="list-unstyled small mb-1 mt-1">
                                        <?php foreach ($variantNames as $variant) : ?>
                                            <li class="d-flex flex-wrap align-items-center gap-2">
                                                <span><?php echo $this->escape($variant['name']); ?></span>
                                                <button type="button" class="btn btn-sm btn-outline-secondary py-0" data-ew-action="card" data-ew-variant="<?php echo (int) $variant['id']; ?>"
                                                        aria-pressed="false" aria-label="<?php echo $this->escape(Text::sprintf('COM_ALFA_EDITOR_WINDOW_VARIANT_CARD_OF', $title . ', ' . $variant['name'])); ?>">
                                                    <?php echo Text::_('COM_ALFA_EDITOR_WINDOW_VARIANT_CARD'); ?>
                                                </button>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                                <?php if (!empty($item->categories)) : ?>
                                    <div class="small">
                                        <?php echo Text::_('COM_ALFA_ITEMS_CATEGORIES') . ': ' . $this->escape(implode(', ', array_column($item->categories, 'name'))); ?>
                                    </div>
                                <?php endif; ?>
                            </th>
                            <?php if ($this->pick === HtmlView::PICK_TOKEN) : ?>
                                <td>
                                    <div class="btn-group btn-group-sm" role="group" aria-label="<?php echo $this->escape(Text::sprintf('COM_ALFA_EDITOR_WINDOW_PUT_OF', $title)); ?>">
                                        <button type="button" class="btn btn-outline-primary" data-ew-action="link" aria-pressed="false"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_LINK'); ?></button>
                                        <button type="button" class="btn btn-outline-primary" data-ew-action="card" aria-pressed="false"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_CARD'); ?></button>
                                        <button type="button" class="btn btn-outline-primary" data-ew-action="parts" aria-pressed="false"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_PARTS'); ?></button>
                                    </div>
                                </td>
                            <?php elseif ($this->pick === HtmlView::PICK_FOR_FIELDS) : ?>
                                <td>
                                    <a class="btn btn-sm btn-outline-primary" href="<?php echo Route::_($this->fieldsAddress((int) $item->id)); ?>"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_CHOOSE'); ?></a>
                                </td>
                            <?php endif; ?>
                            <td class="small d-none d-md-table-cell"><?php echo $this->escape((string) ($item->sku ?? '')); ?></td>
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

    <?php if ($inWindow) : ?>
        <div class="position-sticky bottom-0 bg-body pt-2 pb-1">
            <?php if ($this->pick === HtmlView::PICK_TOKEN) : ?>
                <?php echo LayoutHelper::render('editorwindow.link', [], null, $layouts); ?>
                <fieldset class="border rounded p-2 mb-2" data-ew-panel="parts" hidden>
                    <legend class="h6 float-none w-auto px-1 mb-1" data-ew-panel-title></legend>
                    <div class="d-flex flex-wrap gap-3">
                        <?php foreach (['image' => 'PICTURE', 'name' => 'NAME', 'sku' => 'SKU', 'price' => 'PRICE', 'button' => 'BUTTON'] as $part => $key) : ?>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="ew-part-<?php echo $part; ?>" data-ew-part="<?php echo $part; ?>">
                                <label class="form-check-label" for="ew-part-<?php echo $part; ?>"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_PART_' . $key); ?></label>
                            </div>
                        <?php endforeach; ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="ew-part-link" data-ew-part-link checked>
                            <label class="form-check-label" for="ew-part-link"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_PART_LINK'); ?></label>
                        </div>
                    </div>
                    <div class="form-text"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_PARTS_DESC'); ?></div>
                    <div class="mt-2" data-ew-combinations hidden>
                        <label class="form-label" for="ew-combination"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_COMBINATION'); ?></label>
                        <select class="form-select form-select-sm w-auto" id="ew-combination" data-ew-combination aria-describedby="ew-combination-desc">
                            <option value=""><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_COMBINATION_ITSELF'); ?></option>
                        </select>
                        <div class="form-text" id="ew-combination-desc"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_COMBINATION_DESC'); ?></div>
                    </div>
                </fieldset>
            <?php endif; ?>
            <?php echo LayoutHelper::render('editorwindow.insert', [], null, $layouts); ?>
        </div>
    <?php endif; ?>
</div>
