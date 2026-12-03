<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The Fields tab of the editor's Alfa Commerce window: the shop's fields, each with Choose, whose settings open in the
 * window's bar at the bottom (editorwindow.bar), the list keeping its place: Show, a segmented row, puts {afield 3}
 * by Name and values, {afield 3 show=value} by Values only, {afield 3 show=label} by Name only. Each row carries its
 * three variables, made here (data-ew-outputs). A line at the top always says whose fields and values these are, by
 * the text's screen ($this->modalMode):
 *
 *   MODAL_OWN      a product's own texts: "this product", by its name; the variable names no product, and a column
 *                  shows this product's values;
 *   MODAL_SECTION  a page section's body: the product of each page the section is shown on, with "Choose one product
 *                  instead";
 *   MODAL_PRODUCT  a product chosen: its name, item= in the variable, a variable of its own as the example
 *                  ({afield 27 item=87776}), its values in the column, "Change product", and in a page section "Back
 *                  to each page's product"; a product not out for visitors says that its variables print nothing;
 *   MODAL_CHOOSE   any other text with no product chosen yet: none yet, and the products to choose from (the window
 *                  opens the products themselves there, EditorWindow::fieldsStart()).
 *
 * The column lists exactly what the variable prints (FieldValues::carried(), the variable's own reader). A field the
 * shown product has no value for says so in the column: it prints nothing. Every field is listed, a
 * specification's values and the values a customer chooses from alike, published and unpublished as on the item
 * fields screen; the list's own search, ordering and pages are kept apart from that screen's (modal=1). A choice is
 * written into "Will put in the text:" by the window's script (editor-window.js), and Insert puts it in the text.
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Itemfields\HtmlView $this
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\EditorWindow;
use Alfa\Component\Alfa\Administrator\View\Itemfields\HtmlView;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$layouts = ['component' => 'com_alfa', 'client' => 1];
$help = static fn (string $line, string $more, string $about): string => LayoutHelper::render('editorwindow.help', ['line' => $line, 'more' => $more, 'about' => $about], null, $layouts);

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn = $this->escape($this->state->get('list.direction'));
$iconStates = [-2 => 'icon-trash', 0 => 'icon-unpublish', 1 => 'icon-publish', 2 => 'icon-archive'];

// The column of values: one product's, or in a page section each page's own product.
$showValues = $this->modalItem > 0 || $this->modalMode === HtmlView::MODAL_SECTION;
$settings = '<fieldset class="mb-2" data-ew-panel="field" aria-labelledby="ew-panel-field-title" hidden>'
    . '<div class="mb-1"><span class="ew-title" id="ew-panel-field-title" data-ew-panel-title></span></div>'
    . LayoutHelper::render('editorwindow.segments', [
        'id' => 'ew-field-show', 'label' => Text::_('COM_ALFA_EDITOR_WINDOW_SHOW'), 'attribute' => 'data-ew-field-show', 'checked' => 'both',
        'options' => ['both' => Text::_('COM_ALFA_EDITOR_WINDOW_FIELD_BOTH'), 'value' => Text::_('COM_ALFA_EDITOR_WINDOW_FIELD_VALUES'), 'label' => Text::_('COM_ALFA_EDITOR_WINDOW_FIELD_NAME')],
        'help' => $help('', Text::_('COM_ALFA_EDITOR_WINDOW_FIELDS_HELP'), Text::_('COM_ALFA_EDITOR_WINDOW_SHOW')),
    ], null, $layouts)
    . '</fieldset>';
?>
<div class="container-popup" data-ew data-ew-editor="<?php echo $this->escape($this->window->editor); ?>">
    <?php echo LayoutHelper::render('editorwindow.tabs', ['tabs' => $this->windowTabs, 'active' => EditorWindow::TAB_FIELDS], null, $layouts); ?>

    <form action="<?php echo Route::_($this->modalAddress($this->modalItem)); ?>" method="post" name="adminForm" id="adminForm">

        <div class="d-flex flex-wrap align-items-center gap-2 border rounded p-2 mb-3" data-ew-product-line>
            <?php if ($this->modalMode === HtmlView::MODAL_OWN) : ?>
                <span><?php echo $this->modalItem > 0
                    ? Text::sprintf('COM_ALFA_EDITOR_WINDOW_PRODUCT_OWN', '<strong>' . $this->escape($this->modalItemName) . '</strong>')
                    : Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCT_OWN_NEW'); ?></span>
            <?php elseif ($this->modalMode === HtmlView::MODAL_SECTION) : ?>
                <span><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCT_SECTION'); ?></span>
                <?php if ($this->modalMayChoose) : ?>
                    <a class="btn btn-outline-secondary btn-sm" href="<?php echo Route::_($this->chooserAddress()); ?>"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_CHOOSE_ONE_INSTEAD'); ?></a>
                <?php endif; ?>
            <?php elseif ($this->modalMode === HtmlView::MODAL_PRODUCT) : ?>
                <span><?php echo $this->modalExample !== ''
                    ? Text::sprintf('COM_ALFA_EDITOR_WINDOW_PRODUCT_CHOSEN', '<strong>' . $this->escape($this->modalItemName) . '</strong>', '<code>' . $this->escape($this->modalExample) . '</code>')
                    : Text::sprintf('COM_ALFA_EDITOR_WINDOW_PRODUCT_CHOSEN_PLAIN', '<strong>' . $this->escape($this->modalItemName) . '</strong>'); ?></span>
                <?php if (!$this->modalOut) : ?>
                    <span class="text-danger-emphasis" data-ew-not-out><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCT_NOT_OUT'); ?></span>
                <?php endif; ?>
                <?php if ($this->modalMayChoose) : ?>
                    <a class="btn btn-outline-secondary btn-sm" href="<?php echo Route::_($this->chooserAddress()); ?>"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_CHANGE_PRODUCT'); ?></a>
                <?php endif; ?>
                <?php if ($this->window->screen === EditorWindow::SECTION_SCREEN) : ?>
                    <a class="btn btn-outline-secondary btn-sm" href="<?php echo Route::_($this->modalAddress(0)); ?>"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_BACK_TO_EACH'); ?></a>
                <?php endif; ?>
            <?php else : ?>
                <span><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCT_NONE'); ?></span>
                <?php if ($this->modalMayChoose) : ?>
                    <a class="btn btn-outline-secondary btn-sm" href="<?php echo Route::_($this->chooserAddress()); ?>"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_CHOOSE_PRODUCT'); ?></a>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php if ($this->modalMode !== HtmlView::MODAL_CHOOSE) : ?>
            <div class="mb-2"><?php echo $help(Text::_('COM_ALFA_EDITOR_WINDOW_FIELDS_LINE'), Text::_('COM_ALFA_EDITOR_WINDOW_FIELDS_HELP'), Text::_('COM_ALFA_EDITOR_WINDOW_TAB_FIELDS')); ?></div>

            <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>

            <?php if (empty($this->items)) : ?>
                <div class="alert alert-info">
                    <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                    <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
                </div>
            <?php else : ?>
                <table class="table table-sm">
                    <caption class="visually-hidden"><?php echo Text::_('COM_ALFA_ITEMFIELDS_MODAL_CAPTION'); ?></caption>
                    <thead>
                        <tr>
                            <th scope="col" class="w-1 text-center">
                                <?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'a.state', $listDirn, $listOrder); ?>
                            </th>
                            <th scope="col">
                                <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_ITEMFIELDS_NAME', 'name', $listDirn, $listOrder); ?>
                            </th>
                            <?php if ($showValues) : ?>
                                <th scope="col"><?php echo Text::_($this->modalItem > 0 ? 'COM_ALFA_ITEMFIELDS_MODAL_VALUES' : 'COM_ALFA_EDITOR_WINDOW_VALUES'); ?></th>
                            <?php endif; ?>
                            <th scope="col"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_PUT'); ?></th>
                            <th scope="col" class="w-1 d-none d-md-table-cell">
                                <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($this->items as $i => $item) : ?>
                            <?php
                            // The field as staff know it: its name in their language, else its number.
                            $title = trim((string) ($item->name ?? '')) ?: '#' . (int) $item->id;
                            $values = $this->modalValues[(int) $item->id] ?? [];
                            ?>
                            <?php
                            $outputs = [
                                'both' => $this->fieldToken((int) $item->id),
                                'value' => $this->fieldToken((int) $item->id, 'value'),
                                'label' => $this->fieldToken((int) $item->id, 'label'),
                            ];
                            ?>
                            <tr class="row<?php echo $i % 2; ?>" data-ew-field="<?php echo (int) $item->id; ?>" data-ew-name="<?php echo $this->escape($title); ?>"
                                data-ew-outputs="<?php echo $this->escape((string) json_encode($outputs, JSON_UNESCAPED_UNICODE)); ?>">
                                <td class="text-center">
                                    <span class="tbody-icon">
                                        <span class="<?php echo $iconStates[(int) $item->state] ?? 'icon-unpublish'; ?>" aria-hidden="true"></span>
                                    </span>
                                </td>
                                <th scope="row"><?php echo $this->escape($title); ?></th>
                                <?php if ($showValues) : ?>
                                    <td data-ew-values>
                                        <?php if ($this->modalItem <= 0) : ?>
                                            <span class="text-muted"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_EACH_PAGE'); ?></span>
                                        <?php elseif ($values === []) : ?>
                                            <span class="text-muted"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_NO_VALUE'); ?></span>
                                        <?php else : ?>
                                            <?php echo $this->escape(implode(', ', $values)); ?>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                                <td>
                                    <input type="radio" class="btn-check" name="ew-pick" id="ew-pick-field-<?php echo (int) $item->id; ?>" value="<?php echo (int) $item->id; ?>" data-ew-field-pick autocomplete="off">
                                    <label class="btn btn-sm btn-outline-secondary" for="ew-pick-field-<?php echo (int) $item->id; ?>">
                                        <?php echo Text::_('COM_ALFA_EDITOR_WINDOW_CHOOSE'); ?><span class="visually-hidden"> <?php echo $this->escape($title); ?></span>
                                    </label>
                                </td>
                                <td class="small d-none d-md-table-cell"><?php echo (int) $item->id; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php echo $this->pagination->getListFooter(); ?>
            <?php endif; ?>
        <?php endif; ?>

        <?php echo $this->filterForm->renderControlFields(); ?>
    </form>

    <?php echo LayoutHelper::render('editorwindow.bar', ['settings' => $settings], null, $layouts); ?>
</div>
