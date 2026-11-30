<?php

/**
 * Alfa Commerce
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * A product's Labels tab (ItemlabelsField): a table of the shop's labels in their order, each with a tick (this product
 * shows it), a place on the product page and a corner of the image for this product, empty for the label's own. The
 * first choice of each names what the label has; under the label, where it sits on the cards. An unpublished label is
 * offered too, marked, so products are ticked before its day. A template overrides this layout at
 * html/layouts/com_alfa/form/field/itemlabels.php.
 *
 * The corner counts only where the label sits in the image: on the cards (the label's own place, data-card-image) or
 * on the product page (the place chosen in the row, each option's data-slot). The stylesheet shows the corner select
 * only then, and says so otherwise (admin.css, .product-labels), as the choices change.
 *
 * Receives Joomla's field layout data and: rows (id, name, bg, color, card and page (the label's own slot value, ''
 * where it does not show), corner (the label's own), published), slots and cardSlots (value => name), corners
 * (value => text), value (by label id: on, corner, item_slot).
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$name = (string) $displayData['name'];
$id = (string) $displayData['id'];
$rows = (array) ($displayData['rows'] ?? []);
$slots = (array) ($displayData['slots'] ?? []);
$cardSlots = (array) ($displayData['cardSlots'] ?? []);
$corners = (array) ($displayData['corners'] ?? []);
$value = (array) ($displayData['value'] ?? []);
?>
<?php if ($rows === []) : ?>
    <div class="form-text"><?php echo Text::sprintf('COM_ALFA_ITEM_LABELS_NONE_YET', Route::_('index.php?option=com_alfa&view=labels')); ?></div>
<?php else : ?>
<table class="table table-sm align-middle product-labels" id="<?php echo $esc($id); ?>">
    <thead>
        <tr>
            <th scope="col"><?php echo Text::_('COM_ALFA_ITEM_LABELS_COL_LABEL'); ?></th>
            <th scope="col" class="text-center"><?php echo Text::_('COM_ALFA_ITEM_LABELS_COL_SHOWN'); ?></th>
            <th scope="col"><?php echo Text::_('COM_ALFA_ITEM_LABELS_COL_POSITION'); ?></th>
            <th scope="col"><?php echo Text::_('COM_ALFA_ITEM_LABELS_COL_CORNER'); ?></th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($rows as $row) : ?>
            <?php
                $labelId = (int) $row['id'];
                $choice = $value[$labelId] ?? ['on' => 0, 'corner' => '', 'item_slot' => ''];
                $card = (string) $row['card'];
                $page = (string) $row['page'];
                $swatch = ((string) $row['bg'] !== '' ? 'background:' . $row['bg'] . ';' : '') . ((string) $row['color'] !== '' ? 'color:' . $row['color'] . ';' : '');
                $field = $name . '[' . $labelId . ']';
            ?>
            <tr data-card-image="<?php echo $card === 'image' ? '1' : '0'; ?>">
                <td>
                    <span class="badge rounded-0<?php echo $swatch === '' ? ' text-bg-dark' : ''; ?>"<?php echo $swatch !== '' ? ' style="' . $esc($swatch) . '"' : ''; ?>><?php echo $esc((string) $row['name']); ?></span>
                    <?php if (!$row['published']) : ?>
                        <span class="text-muted small ms-2"><?php echo Text::_('JUNPUBLISHED'); ?></span>
                    <?php endif; ?>
                    <div class="text-muted small mt-1">
                        <?php echo $esc(Text::sprintf('COM_ALFA_ITEM_LABELS_ON_CARDS', $card !== '' ? (string) ($cardSlots[$card] ?? $card) : Text::_('COM_ALFA_ITEM_LABELS_NOT_SHOWN'))); ?>
                    </div>
                </td>
                <td class="text-center">
                    <input type="checkbox" class="form-check-input" id="<?php echo $esc($id . '_' . $labelId . '_on'); ?>"
                           name="<?php echo $esc($field . '[on]'); ?>" value="1"<?php echo (int) $choice['on'] === 1 ? ' checked' : ''; ?>
                           aria-label="<?php echo $esc(Text::_('COM_ALFA_ITEM_LABELS_COL_SHOWN') . ': ' . $row['name']); ?>">
                </td>
                <td>
                    <?php if ($page !== '') : ?>
                        <select class="form-select form-select-sm position-select" id="<?php echo $esc($id . '_' . $labelId . '_item_slot'); ?>"
                                name="<?php echo $esc($field . '[item_slot]'); ?>"
                                aria-label="<?php echo $esc(Text::_('COM_ALFA_ITEM_LABELS_COL_POSITION') . ': ' . $row['name']); ?>">
                            <option value="" data-slot="<?php echo $esc($page); ?>"><?php echo $esc(Text::sprintf('COM_ALFA_ITEM_LABELS_POSITION_AS_LABEL', (string) ($slots[$page] ?? $page))); ?></option>
                            <?php foreach ($slots as $slotValue => $slotText) : ?>
                                <option value="<?php echo $esc((string) $slotValue); ?>" data-slot="<?php echo $esc((string) $slotValue); ?>"<?php echo (string) $choice['item_slot'] === (string) $slotValue ? ' selected' : ''; ?>><?php echo $esc((string) $slotText); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else : ?>
                        <?php // The label is not on the product page: a place chosen before stays, to count again if it returns. ?>
                        <input type="hidden" name="<?php echo $esc($field . '[item_slot]'); ?>" value="<?php echo $esc((string) $choice['item_slot']); ?>">
                        <span class="text-muted small"><?php echo Text::_('COM_ALFA_ITEM_LABELS_NOT_ON_PAGE'); ?></span>
                    <?php endif; ?>
                </td>
                <td>
                    <select class="form-select form-select-sm corner-select" id="<?php echo $esc($id . '_' . $labelId . '_corner'); ?>"
                            name="<?php echo $esc($field . '[corner]'); ?>"
                            aria-label="<?php echo $esc(Text::_('COM_ALFA_ITEM_LABELS_COL_CORNER') . ': ' . $row['name']); ?>">
                        <option value=""><?php echo $esc(Text::sprintf('COM_ALFA_ITEM_LABELS_CORNER_AS_LABEL', (string) ($corners[(string) $row['corner']] ?? $row['corner']))); ?></option>
                        <?php foreach ($corners as $cornerValue => $cornerText) : ?>
                            <option value="<?php echo $esc((string) $cornerValue); ?>"<?php echo (string) $choice['corner'] === (string) $cornerValue ? ' selected' : ''; ?>><?php echo $esc((string) $cornerText); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="text-muted small corner-none"><?php echo Text::_('COM_ALFA_ITEM_LABELS_CORNER_NOT_IN_IMAGE'); ?></span>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
