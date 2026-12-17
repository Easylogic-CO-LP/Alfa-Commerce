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
 * is given it one by one), a place on the card, a place on the product page and a corner of the image for this product,
 * each empty for the label's own. A label with categories says whether they show it on this product as it is saved, and
 * offers Hide on this product, which turns it off here alone, as a product hides a page section; the tick wins, so the
 * stylesheet hides the choice while the tick is on (admin.css, .product-labels). The first choice of each names what
 * the label has. The labels are listed by the one rule of the record pickers: an unpublished label or one outside its
 * dates is offered too, marked, so products are ticked before its day; an archived or trashed one is listed only while
 * the product ticks it, marked. A template overrides this layout at html/layouts/com_alfa/form/field/itemlabels.php.
 *
 * The corner counts only where the label sits in the image: on the card or on the product page, at the place chosen
 * in the row (each option's data-slot, the label's own for its first). The stylesheet shows the corner select only
 * then, and says so otherwise (admin.css, .product-labels), as the choices change.
 *
 * Receives Joomla's field layout data and: rows (id, name, bg, color, card and page (the label's own slot value, ''
 * where it is not shown), corner (the label's own), mark (the words of its state, '' for none), reached (whether its
 * categories reach this product as saved, null for a label without categories)), cardSlots and slots (the card's and
 * the page's places, value => name), corners (value => text), value (by label id: on, hidden, corner, list_slot,
 * item_slot). A product may show a label at a place where the label itself is not shown.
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
<div class="table-responsive">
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
                $choice = ($value[$labelId] ?? []) + ['on' => 0, 'hidden' => 0, 'corner' => '', 'list_slot' => '', 'item_slot' => ''];
                $reached = $row['reached'] ?? null;
                $swatch = ((string) $row['bg'] !== '' ? 'background:' . $row['bg'] . ';' : '') . ((string) $row['color'] !== '' ? 'color:' . $row['color'] . ';' : '');
                $field = $name . '[' . $labelId . ']';
                // The card's and the page's place selects: the label's own place first, then the context's places.
                $places = [
                    'list_slot' => ['COM_ALFA_ITEM_LABELS_CARDS', (string) $row['card'], $cardSlots],
                    'item_slot' => ['COM_ALFA_ITEM_LABELS_PAGE', (string) $row['page'], $slots],
                ];
            ?>
            <tr>
                <td>
                    <span class="badge rounded-0<?php echo $swatch === '' ? ' text-bg-dark' : ''; ?>"<?php echo $swatch !== '' ? ' style="' . $esc($swatch) . '"' : ''; ?>><?php echo $esc((string) $row['name']); ?></span>
                    <?php if ((string) ($row['mark'] ?? '') !== '') : ?>
                        <span class="text-muted small ms-2"><?php echo $esc((string) $row['mark']); ?></span>
                    <?php endif; ?>
                </td>
                <td class="text-center">
                    <input type="checkbox" class="form-check-input label-on" id="<?php echo $esc($id . '_' . $labelId . '_on'); ?>"
                           name="<?php echo $esc($field . '[on]'); ?>" value="1"<?php echo (int) $choice['on'] === 1 ? ' checked' : ''; ?>
                           aria-label="<?php echo $esc(Text::_('COM_ALFA_ITEM_LABELS_COL_SHOWN') . ': ' . $row['name']); ?>">
                    <?php if ($reached !== null) : ?>
                        <div class="small text-muted text-start mt-1"><?php echo Text::_($reached ? 'COM_ALFA_ITEM_LABELS_BY_CATEGORIES' : 'COM_ALFA_ITEM_LABELS_NOT_BY_CATEGORIES'); ?></div>
                        <div class="form-check text-start label-hide">
                            <input type="checkbox" class="form-check-input" id="<?php echo $esc($id . '_' . $labelId . '_hidden'); ?>"
                                   name="<?php echo $esc($field . '[hidden]'); ?>" value="1"<?php echo (int) $choice['hidden'] === 1 ? ' checked' : ''; ?>>
                            <label class="form-check-label small" for="<?php echo $esc($id . '_' . $labelId . '_hidden'); ?>"><?php echo Text::_('COM_ALFA_ITEM_LABELS_HIDE'); ?></label>
                        </div>
                    <?php endif; ?>
                </td>
                <td>
                    <div class="positions">
                        <?php foreach ($places as $key => [$placeLabel, $own, $options]) : ?>
                            <?php $selectId = $id . '_' . $labelId . '_' . $key; ?>
                            <label class="small text-muted" for="<?php echo $esc($selectId); ?>"><?php echo Text::_($placeLabel); ?></label>
                            <select class="form-select form-select-sm position-select" id="<?php echo $esc($selectId); ?>"
                                    name="<?php echo $esc($field . '[' . $key . ']'); ?>"
                                    aria-label="<?php echo $esc(Text::_($placeLabel) . ': ' . $row['name']); ?>">
                                <option value="" data-slot="<?php echo $esc($own); ?>"><?php echo $esc(Text::sprintf('COM_ALFA_ITEM_LABELS_POSITION_AS_LABEL', $own !== '' ? (string) ($options[$own] ?? $own) : Text::_('COM_ALFA_LABEL_SLOT_NONE'))); ?></option>
                                <?php foreach ($options as $slotValue => $slotText) : ?>
                                    <option value="<?php echo $esc((string) $slotValue); ?>" data-slot="<?php echo $esc((string) $slotValue); ?>"<?php echo (string) $choice[$key] === (string) $slotValue ? ' selected' : ''; ?>><?php echo $esc((string) $slotText); ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endforeach; ?>
                    </div>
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
</div>
<?php endif; ?>
