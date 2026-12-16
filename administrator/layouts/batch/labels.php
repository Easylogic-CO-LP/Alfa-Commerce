<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The Products list's batch of labels: the labels to give the checked products and the labels to take off them, two
 * pickers of the shop's labels (the Labels screen), as the manufacturers picker beside them, and where the labels to
 * give sit on these products: a place on the card, a place on the product page and a corner of the image, each "as
 * the label" unless chosen (ItemModel::batch(), ItemLabels::place()). By the one rule of the record pickers
 * (RecordPickerPolicy), the labels to give are the ones a new choice may take, an unpublished one or one outside its
 * dates marked; the labels to take off are every label, an archived or trashed one marked too.
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Alfa\Component\Alfa\Site\Service\Catalog\LabelCorner;
use Alfa\Component\Alfa\Site\Service\Catalog\Labels;
use Alfa\Component\Alfa\Site\Service\Catalog\LabelSlots;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$options = ['label_add' => [], 'label_remove' => []];

foreach (Labels::all() as $id => $record) {
    $reason = RecordPickerPolicy::stateReason(state: $record->state, publishUp: $record->publish_up, publishDown: $record->publish_down);
    $option = HTMLHelper::_('select.option', (int) $id, RecordPickerPolicy::label(text: $record->label->name, reason: $reason));
    $options['label_remove'][] = $option;

    if (RecordPickerPolicy::offered($reason)) {
        $options['label_add'][] = $option;
    }
}

$cardSlots = [HTMLHelper::_('select.option', '', Text::_('COM_ALFA_LABEL_CORNER_AS_LABEL'))];

foreach (LabelSlots::of(isListing: true) as $slot => $text) {
    $cardSlots[] = HTMLHelper::_('select.option', $slot, Text::_($text));
}

$slots = [HTMLHelper::_('select.option', '', Text::_('COM_ALFA_LABEL_CORNER_AS_LABEL'))];

foreach (LabelSlots::of(isListing: false) as $slot => $text) {
    $slots[] = HTMLHelper::_('select.option', $slot, Text::_($text));
}

$corners = [HTMLHelper::_('select.option', '', Text::_('COM_ALFA_LABEL_CORNER_AS_LABEL'))];

foreach (LabelCorner::cases() as $corner) {
    $corners[] = HTMLHelper::_('select.option', $corner->value, Text::_($corner->text()));
}

Factory::getApplication()->getDocument()->getWebAssetManager()
    ->usePreset('choicesjs')
    ->useScript('webcomponent.field-fancy-select');

foreach (['label_add' => 'COM_ALFA_BATCH_LABEL_ADD_LABEL', 'label_remove' => 'COM_ALFA_BATCH_LABEL_REMOVE_LABEL'] as $command => $label) : ?>
    <div class="mb-3">
        <label id="batch-<?php echo $command; ?>-lbl" for="batch-<?php echo $command; ?>">
            <?php echo Text::_($label); ?>
        </label>
        <joomla-field-fancy-select>
            <?php echo HTMLHelper::_(
                'select.genericlist',
                $options[$command],
                'batch[' . $command . '][]',
                [
                    'id' => 'batch-' . $command,
                    'list.attr' => 'class="form-select" multiple data-placeholder="' . htmlspecialchars(Text::_('COM_ALFA_BATCH_LABEL_PLACEHOLDER'), ENT_QUOTES, 'UTF-8') . '"',
                    'list.select' => '',
                ],
            ); ?>
        </joomla-field-fancy-select>
    </div>
    <?php if ($command === 'label_add') : ?>
        <div class="row mb-3">
            <?php foreach (['list_slot' => ['COM_ALFA_BATCH_LABEL_LIST_SLOT_LABEL', $cardSlots], 'item_slot' => ['COM_ALFA_BATCH_LABEL_SLOT_LABEL', $slots], 'corner' => ['COM_ALFA_BATCH_LABEL_CORNER_LABEL', $corners]] as $place => [$placeLabel, $choices]) : ?>
                <div class="col-sm-4">
                    <label for="batch-label-place-<?php echo $place; ?>"><?php echo Text::_($placeLabel); ?></label>
                    <?php echo HTMLHelper::_(
                        'select.genericlist',
                        $choices,
                        'batch[label_place][' . $place . ']',
                        [
                            'id' => 'batch-label-place-' . $place,
                            'list.attr' => 'class="form-select" aria-describedby="batch-label-place-desc"',
                            'list.select' => '',
                        ],
                    ); ?>
                </div>
            <?php endforeach; ?>
            <div class="col-12">
                <small class="form-text" id="batch-label-place-desc"><?php echo Text::_('COM_ALFA_BATCH_LABEL_PLACE_DESC'); ?></small>
            </div>
        </div>
    <?php endif; ?>
<?php endforeach;
