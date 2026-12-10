<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The categories of the Products list's batch dialog: what to do with the categories chosen (add them, remove them, or
 * put them in place of the ones the checked products have: batch.action, the manufacturers' own control too), the
 * categories, and an optional main category (ItemModel::batchCategory()).
 *
 * The categories to add or to put in place, and the main category, are new assignments, so they follow the category
 * picker rule: published and unpublished categories none of whose parent categories is archived or trashed, an
 * unpublished one marked. The categories to remove are chosen from the same list: an archived or trashed category a
 * product has is not in it, and is taken away in the product's own form.
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;

$options = [];
$mains = [HTMLHelper::_('select.option', '', Text::_('COM_ALFA_BATCH_CATEGORY_MAIN_KEEP'))];

foreach (RecordPickerPolicy::offeredCategories() as $option) {
    $options[] = HTMLHelper::_('select.option', $option['value'], $option['text']);
    $mains[] = HTMLHelper::_('select.option', $option['value'], $option['text']);
}

Factory::getApplication()->getDocument()->getWebAssetManager()
    ->usePreset('choicesjs')
    ->useScript('webcomponent.field-fancy-select');

?>
<?php echo LayoutHelper::render('batch.action', ['field' => 'category_action', 'id' => 'batch-category-action', 'desc' => 'COM_ALFA_BATCH_CATEGORY_ACTION_DESC'], '', ['component' => 'com_alfa', 'client' => 1]); ?>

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
