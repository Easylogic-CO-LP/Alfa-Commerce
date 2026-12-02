<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The shop's fields in a modal, to put one in a text: the editor's Product field button (EditorButtons) opens it. A
 * field's name puts its variable where the editor's cursor is, the field's name and its values ({afield 3}); the Value
 * and Name buttons beside it put the values only (show=value) or the name only (show=label). It goes in through Joomla's
 * modal-content-select script, as Joomla's own Fields button does, and Alfa Commerce draws the values in its place.
 * What the variable names follows the text's screen ($this->modalMode):
 *
 *   MODAL_OWN      a product's own texts: {afield 3}, and a column of this product's values;
 *   MODAL_SECTION  a page section's body: {afield 3}, the product of each page the section is drawn on, with a way to
 *                  name one product instead;
 *   MODAL_PRODUCT  a product chosen: {afield 3 item=12}, and a column of its values;
 *   MODAL_CHOOSE   any other text with no product chosen yet: the products to choose from first.
 *
 * Every field is listed, a specification's values and the values a customer chooses from alike, published and
 * unpublished as on the item fields screen; the list's own search, ordering and pages are kept apart from that screen's
 * (modal=1).
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Itemfields\HtmlView $this
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\EditorModals;
use Alfa\Component\Alfa\Administrator\View\Itemfields\HtmlView;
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

// The column of values, for the product whose values the tokens show.
$showValues = $this->modalItem > 0;
?>
<div class="container-popup">
    <form action="<?php echo Route::_($this->modalAddress($this->modalItem)); ?>" method="post" name="adminForm" id="adminForm">

        <?php if ($this->modalMode === HtmlView::MODAL_CHOOSE) : ?>
            <p><?php echo Text::_('COM_ALFA_ITEMFIELDS_MODAL_NOTE_CHOOSE'); ?></p>
            <?php if ($this->modalMayChoose) : ?>
                <p><a class="btn btn-primary" href="<?php echo Route::_($this->chooserAddress()); ?>"><?php echo Text::_('COM_ALFA_ITEMFIELDS_MODAL_CHOOSE_PRODUCT'); ?></a></p>
            <?php endif; ?>
        <?php else : ?>
            <?php if ($this->modalMode === HtmlView::MODAL_OWN) : ?>
                <p><?php echo Text::_('COM_ALFA_ITEMFIELDS_MODAL_NOTE_OWN'); ?></p>
            <?php elseif ($this->modalMode === HtmlView::MODAL_SECTION) : ?>
                <p><?php echo Text::_('COM_ALFA_ITEMFIELDS_MODAL_NOTE_SECTION'); ?></p>
                <?php if ($this->modalMayChoose) : ?>
                    <p><a class="btn btn-secondary btn-sm" href="<?php echo Route::_($this->chooserAddress()); ?>"><?php echo Text::_('COM_ALFA_ITEMFIELDS_MODAL_CHOOSE_PRODUCT'); ?></a></p>
                <?php endif; ?>
            <?php else : ?>
                <p><?php echo Text::sprintf('COM_ALFA_ITEMFIELDS_MODAL_NOTE_PRODUCT', $this->modalItem, '<strong>' . $this->escape($this->modalItemName) . '</strong>'); ?></p>
                <p>
                    <?php if ($this->modalMayChoose) : ?>
                        <a class="btn btn-secondary btn-sm" href="<?php echo Route::_($this->chooserAddress()); ?>"><?php echo Text::_('COM_ALFA_ITEMFIELDS_MODAL_OTHER_PRODUCT'); ?></a>
                    <?php endif; ?>
                    <?php if ($this->modalScreen === EditorModals::SECTION_SCREEN) : ?>
                        <a class="btn btn-secondary btn-sm" href="<?php echo Route::_($this->modalAddress(0)); ?>"><?php echo Text::_('COM_ALFA_ITEMFIELDS_MODAL_PAGE_PRODUCT'); ?></a>
                    <?php endif; ?>
                </p>
            <?php endif; ?>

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
                            <th scope="col">
                                <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_ITEMFIELDS_FIELD_NAME', 'a.field_name', $listDirn, $listOrder); ?>
                            </th>
                            <?php if ($showValues) : ?>
                                <th scope="col"><?php echo Text::_('COM_ALFA_ITEMFIELDS_MODAL_VALUES'); ?></th>
                            <?php endif; ?>
                            <th scope="col" class="w-1 d-none d-md-table-cell">
                                <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($this->items as $i => $item) : ?>
                            <?php
                            // The field as staff know it: its name in their language, else its key.
                            $key = (string) $item->field_name;
                            $title = trim((string) ($item->name ?? '')) ?: $key;
                            $values = $this->modalValues[(int) $item->id] ?? [];
                            $select = fn (string $token): string => 'data-content-select data-content-type="com_alfa.itemfield"'
                                . ' data-id="' . (int) $item->id . '"'
                                . ' data-title="' . $this->escape($title) . '"'
                                . ' data-html="' . $this->escape($token) . '"';
                            ?>
                            <tr class="row<?php echo $i % 2; ?>">
                                <td class="text-center">
                                    <span class="tbody-icon">
                                        <span class="<?php echo $iconStates[(int) $item->state] ?? 'icon-unpublish'; ?>" aria-hidden="true"></span>
                                    </span>
                                </td>
                                <th scope="row">
                                    <button type="button" class="btn btn-sm btn-success w-100" <?php echo $select($this->fieldToken((int) $item->id)); ?>>
                                        <?php echo $this->escape($title); ?>
                                    </button>
                                    <span class="d-flex gap-1 mt-1">
                                        <button type="button" class="btn btn-sm btn-outline-secondary flex-fill" <?php echo $select($this->fieldToken((int) $item->id, 'value')); ?>>
                                            <?php echo Text::_('COM_ALFA_ITEMFIELDS_MODAL_VALUE_ONLY'); ?>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary flex-fill" <?php echo $select($this->fieldToken((int) $item->id, 'label')); ?>>
                                            <?php echo Text::_('COM_ALFA_ITEMFIELDS_MODAL_NAME_ONLY'); ?>
                                        </button>
                                    </span>
                                </th>
                                <td><code><?php echo $this->escape($key); ?></code></td>
                                <?php if ($showValues) : ?>
                                    <td>
                                        <?php if ($values === []) : ?>
                                            <span class="text-muted"><?php echo Text::_('COM_ALFA_ITEMFIELDS_MODAL_NO_VALUE'); ?></span>
                                        <?php else : ?>
                                            <?php echo $this->escape(implode(', ', $values)); ?>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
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
</div>
