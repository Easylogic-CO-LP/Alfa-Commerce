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
 *   PICK_TOKEN       the Products tab of the editor's Alfa Commerce window: each product and each of its published
 *                    combinations has Link and Card, a small segmented pair (radios of one group, so one pick at a
 *                    time), whose settings open in the window's bar at the bottom (editorwindow.bar), the list keeping
 *                    its place. Link: a plain link to its page, with the words, title and tab of the Link panel; a
 *                    combination's opens the page with that combination chosen (sel[5]=12, read by the product page
 *                    from its address). Card: the ticks Picture, Name, SKU, Price, Button and Links to the product;
 *                    all ticked the shop's card, {aitem 12} or {aitem 12 variant=17}, fewer only those parts,
 *                    {aitem 12 show=image,name variant=17 link=0};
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
$help = static fn (string $line, string $more, string $about): string => LayoutHelper::render('editorwindow.help', ['line' => $line, 'more' => $more, 'about' => $about], null, $layouts);

/** Link and Card for a product or a combination: two radios of the page's one pick, as a small segmented pair. */
$pick = static function (string $id, string $name): string {
    $esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $out = '<div class="btn-group btn-group-sm" role="group" aria-label="' . $esc(Text::sprintf('COM_ALFA_EDITOR_WINDOW_PUT_OF', $name)) . '">';

    foreach (['link' => 'COM_ALFA_EDITOR_WINDOW_LINK', 'card' => 'COM_ALFA_EDITOR_WINDOW_CARD'] as $action => $key) {
        $out .= '<input type="radio" class="btn-check" name="ew-pick" id="' . $esc($id . '-' . $action) . '" value="' . $action . '"'
            . ' data-ew-action="' . $action . '" autocomplete="off">'
            . '<label class="btn btn-outline-secondary" for="' . $esc($id . '-' . $action) . '">' . Text::_($key) . '</label>';
    }

    return $out . '</div>';
};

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
                    <a class="btn btn-outline-secondary btn-sm" href="<?php echo Route::_($this->fieldsAddress(0)); ?>"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_BACK_TO_EACH'); ?></a>
                </p>
            <?php else : ?>
                <p class="border rounded p-2 mb-3" data-ew-product-line><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCT_NONE'); ?></p>
            <?php endif; ?>
        <?php elseif ($this->pick === HtmlView::PICK_TOKEN) : ?>
            <div class="mb-2"><?php echo $help(Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCTS_LINE'), Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCTS_HELP'), Text::_('COM_ALFA_EDITOR_WINDOW_TAB_PRODUCTS')); ?></div>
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
                        $row = $this->pick !== HtmlView::PICK_TOKEN ? '' : ' data-ew-product'
                            . ' data-ew-id="' . (int) $item->id . '"'
                            . ' data-ew-name="' . $this->escape($title) . '"'
                            . ' data-ew-href="' . $this->escape($this->productAddress($item)) . '"';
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
                                <?php if ($variants !== []) : ?>
                                    <ul class="list-unstyled small fw-normal mb-1 mt-1">
                                        <?php foreach ($variants as $variant) : ?>
                                            <?php $variantName = $variant['label'] . ($variant['sku'] !== '' ? ' (' . $variant['sku'] . ')' : ''); ?>
                                            <li class="d-flex flex-wrap align-items-center gap-2 py-1" data-ew-combination data-ew-variant="<?php echo (int) $variant['id']; ?>"
                                                data-ew-name="<?php echo $this->escape($title . ', ' . $variant['label']); ?>"
                                                data-ew-selection="<?php echo $this->escape((string) json_encode((object) $variant['selection'])); ?>">
                                                <span><?php echo $this->escape($variantName); ?></span>
                                                <?php echo $pick('ew-pick-' . (int) $item->id . '-' . (int) $variant['id'], $title . ', ' . $variantName); ?>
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
                                <td><?php echo $pick('ew-pick-' . (int) $item->id, $title); ?></td>
                            <?php elseif ($this->pick === HtmlView::PICK_FOR_FIELDS) : ?>
                                <td>
                                    <a class="btn btn-sm btn-outline-secondary" href="<?php echo Route::_($this->fieldsAddress((int) $item->id)); ?>"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_CHOOSE'); ?></a>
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
        <?php
        $settings = '';

        if ($this->pick === HtmlView::PICK_TOKEN) {
            $settings = LayoutHelper::render('editorwindow.link', [], null, $layouts)
                . '<fieldset class="mb-2" data-ew-panel="card" aria-labelledby="ew-panel-card-title" hidden>'
                . '<div class="mb-1"><span class="ew-title" id="ew-panel-card-title" data-ew-panel-title></span>'
                . $help('', Text::_('COM_ALFA_EDITOR_WINDOW_CARD_HELP'), Text::_('COM_ALFA_EDITOR_WINDOW_CARD')) . '</div>'
                . LayoutHelper::render('editorwindow.ticks', [
                    'label' => Text::_('COM_ALFA_EDITOR_WINDOW_CARD'),
                    'ticks' => array_merge(
                        array_map(
                            static fn (string $part, string $key): array => ['id' => 'ew-part-' . $part, 'text' => Text::_('COM_ALFA_EDITOR_WINDOW_PART_' . $key), 'attribute' => 'data-ew-part="' . $part . '"', 'checked' => true],
                            ['image', 'name', 'sku', 'price', 'button'],
                            ['PICTURE', 'NAME', 'SKU', 'PRICE', 'BUTTON'],
                        ),
                        [['id' => 'ew-part-link', 'text' => Text::_('COM_ALFA_EDITOR_WINDOW_PART_LINK'), 'attribute' => 'data-ew-part-link', 'checked' => true]],
                    ),
                ], null, $layouts)
                . '<div class="form-text mt-1">' . Text::_('COM_ALFA_EDITOR_WINDOW_CARD_LINE') . '</div>'
                . '</fieldset>';
        }

        echo LayoutHelper::render('editorwindow.bar', ['settings' => $settings], null, $layouts);
        ?>
    <?php endif; ?>
</div>
