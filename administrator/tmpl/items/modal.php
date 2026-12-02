<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The products list in a modal, to pick one product, with the list's own search (a product's name or SKU), filters,
 * ordering and pages, kept apart from the products screen's (modal=1). As on the products screen, published and
 * unpublished products are listed, and archived or trashed ones through the status filter. What a product's name does
 * depends on what opened the modal ($this->pick):
 *
 *   PICK_RECORD      the field Modal_Item (the product form's Related tab): the name picks the product through
 *                    Joomla's modal-content-select script, as Joomla's own article picker does;
 *   PICK_FOR_FIELDS  the editor's Product field button, in a text of no product: the name opens the fields modal for
 *                    that product, whose fields then put {afield 3 item=12} in the text;
 *   PICK_TOKEN       the editor's Alfa product button: the name puts {aitem 12} where the editor's cursor is, each of
 *                    the product's published variants listed under it {aitem 12 variant=17}, its card opening on that
 *                    variant; the categories modal is a link away, for {acategory 5}.
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Items\HtmlView $this
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\View\Items\HtmlView;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$this->getDocument()->getWebAssetManager()
    ->useScript('core')
    ->useScript('modal-content-select');

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn = $this->escape($this->state->get('list.direction'));
$iconStates = [-2 => 'icon-trash', 0 => 'icon-unpublish', 1 => 'icon-publish', 2 => 'icon-archive'];
?>
<div class="container-popup">
    <form action="<?php echo Route::_($this->pickAddress()); ?>" method="post" name="adminForm" id="adminForm">

        <?php if ($this->pick === HtmlView::PICK_FOR_FIELDS) : ?>
            <p><?php echo Text::_('COM_ALFA_ITEMS_MODAL_FIELDS_NOTE'); ?></p>
        <?php elseif ($this->pick === HtmlView::PICK_TOKEN) : ?>
            <p><?php echo Text::_('COM_ALFA_ITEMS_MODAL_TOKEN_NOTE'); ?></p>
            <?php if ($this->pickCategories) : ?>
                <p><a class="btn btn-secondary btn-sm" href="<?php echo Route::_($this->categoriesAddress()); ?>"><?php echo Text::_('COM_ALFA_ITEMS_MODAL_CHOOSE_CATEGORY'); ?></a></p>
            <?php endif; ?>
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
                        // The name the field shows once picked, by the refusals' rule (ItemModel::nameForStaff()): the
                        // product's name in the staff member's language, else its number.
                        $title = trim((string) ($item->name ?? '')) ?: '#' . (int) $item->id;
                        $attributes = 'data-content-select data-content-type="com_alfa.item"'
                            . ' data-id="' . (int) $item->id . '"'
                            . ' data-title="' . $this->escape($title) . '"';

                        // The Alfa product button's variable: the product by its number, which never changes.
                        if ($this->pick === HtmlView::PICK_TOKEN) {
                            $attributes .= ' data-html="' . $this->escape('{aitem ' . (int) $item->id . '}') . '"';
                        }
                        ?>
                        <tr class="row<?php echo $i % 2; ?>">
                            <td class="text-center">
                                <span class="tbody-icon">
                                    <span class="<?php echo $iconStates[(int) $item->state] ?? 'icon-unpublish'; ?>" aria-hidden="true"></span>
                                </span>
                            </td>
                            <th scope="row">
                                <?php if ($this->pick === HtmlView::PICK_FOR_FIELDS) : ?>
                                    <a class="select-link" href="<?php echo Route::_($this->fieldsAddress((int) $item->id)); ?>">
                                        <?php echo $this->escape($title); ?>
                                    </a>
                                <?php else : ?>
                                    <a class="select-link" href="javascript:void(0)" <?php echo $attributes; ?>>
                                        <?php echo $this->escape($title); ?>
                                    </a>
                                <?php endif; ?>
                                <?php if ($this->pick === HtmlView::PICK_TOKEN && !empty($this->pickVariants[(int) $item->id])) : ?>
                                    <ul class="list-unstyled small mb-1">
                                        <?php foreach ($this->pickVariants[(int) $item->id] as $variant) : ?>
                                            <?php $variantName = $variant['label'] . ($variant['sku'] !== '' ? ' (' . $variant['sku'] . ')' : ''); ?>
                                            <li>
                                                <a class="select-link" href="javascript:void(0)" data-content-select data-content-type="com_alfa.item"
                                                   data-id="<?php echo (int) $item->id; ?>"
                                                   data-title="<?php echo $this->escape($title . ', ' . $variantName); ?>"
                                                   data-html="<?php echo $this->escape('{aitem ' . (int) $item->id . ' variant=' . (int) $variant['id'] . '}'); ?>">
                                                    <?php echo $this->escape($variantName); ?>
                                                </a>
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
</div>
