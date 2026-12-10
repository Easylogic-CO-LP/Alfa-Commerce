<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The categories of the Products list's batch dialog: what to do with the categories chosen (add them, remove them, or
 * put them in place of the ones the checked products have), the categories, and an optional main category
 * (ItemModel::batchCategory()).
 *
 * The categories to add or to put in place, and the main category, are new assignments, so they follow the category
 * picker rule: published and unpublished categories none of whose parent categories is archived or trashed, an
 * unpublished one marked. The categories to remove are chosen from the same list: an archived or trashed category a
 * product has is not in it, and is taken away in the product's own form.
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Model\ItemModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$options = [];
$mains = [HTMLHelper::_('select.option', '', Text::_('COM_ALFA_BATCH_CATEGORY_MAIN_KEEP'))];

foreach (RecordPickerPolicy::offeredCategories() as $option) {
    $options[] = HTMLHelper::_('select.option', $option['value'], $option['text']);
    $mains[] = HTMLHelper::_('select.option', $option['value'], $option['text']);
}

$actions = [
    ItemModel::BATCH_CATEGORY_ADD => 'COM_ALFA_BATCH_CATEGORY_ACTION_ADD',
    ItemModel::BATCH_CATEGORY_REMOVE => 'COM_ALFA_BATCH_CATEGORY_ACTION_REMOVE',
    ItemModel::BATCH_CATEGORY_REPLACE => 'COM_ALFA_BATCH_CATEGORY_ACTION_REPLACE',
];

Factory::getApplication()->getDocument()->getWebAssetManager()
    ->usePreset('choicesjs')
    ->useScript('webcomponent.field-fancy-select');

?>
<div class="control-group">
    <div class="control-label">
        <label id="batch-category-action-lbl"><?php echo Text::_('COM_ALFA_BATCH_CATEGORY_ACTION_LABEL'); ?></label>
    </div>
    <div class="controls">
        <fieldset id="batch-category-action" aria-labelledby="batch-category-action-lbl" aria-describedby="batch-category-action-desc">
            <legend class="visually-hidden"><?php echo Text::_('COM_ALFA_BATCH_CATEGORY_ACTION_LABEL'); ?></legend>
            <div class="btn-group radio">
                <?php $i = 0; ?>
                <?php foreach ($actions as $action => $text) : ?>
                    <input class="btn-check" type="radio" id="batch-category-action<?php echo $i; ?>" name="batch[category_action]"
                        value="<?php echo $action; ?>"<?php echo $action === ItemModel::BATCH_CATEGORY_ADD ? ' checked' : ''; ?>>
                    <label for="batch-category-action<?php echo $i++; ?>" class="btn btn-outline-secondary"><?php echo Text::_($text); ?></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <div class="form-text" id="batch-category-action-desc"><?php echo Text::_('COM_ALFA_BATCH_CATEGORY_ACTION_DESC'); ?></div>
    </div>
</div>

<div class="control-group">
    <div class="control-label">
        <label id="batch-category-lbl" for="batch-category-id"><?php echo Text::_('COM_ALFA_BATCH_CATEGORY_LABEL'); ?></label>
    </div>
    <div class="controls">
        <joomla-field-fancy-select>
            <?php echo HTMLHelper::_(
                'select.genericlist',
                $options,
                'batch[category_id][]',
                [
                    // The select's id is given as genericlist's own option: an id inside list.attr loses to the one it writes.
                    'id' => 'batch-category-id',
                    'list.attr' => 'class="form-select" multiple data-placeholder="'
                        . htmlspecialchars(Text::_('COM_ALFA_BATCH_CATEGORY_PLACEHOLDER'), ENT_QUOTES, 'UTF-8') . '"',
                    'list.select' => '',
                ],
            ); ?>
        </joomla-field-fancy-select>
    </div>
</div>

<div class="control-group">
    <div class="control-label">
        <label id="batch-category-main-lbl" for="batch-category-main"><?php echo Text::_('COM_ALFA_BATCH_CATEGORY_MAIN_LABEL'); ?></label>
    </div>
    <div class="controls">
        <?php echo HTMLHelper::_(
            'select.genericlist',
            $mains,
            'batch[category_main]',
            [
                'id' => 'batch-category-main',
                'list.attr' => 'class="form-select" aria-describedby="batch-category-main-desc"',
                'list.select' => '',
            ],
        ); ?>
        <div class="form-text" id="batch-category-main-desc"><?php echo Text::_('COM_ALFA_BATCH_CATEGORY_MAIN_DESC'); ?></div>
    </div>
</div>
