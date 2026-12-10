<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * What the Products list's batch does with one of the products' lists (ItemModel::BATCH_LISTS: the categories, the
 * manufacturers): a group of three buttons, Add (chosen as the dialog starts), Remove and Replace, posted as the list's
 * action field, with the sentence that says what each does to that list.
 *
 * Display data: field, the action's field (category_action); id, the group's id; desc, the language key of its
 * sentence.
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Model\ItemModel;
use Joomla\CMS\Language\Text;

/** @var array{field: string, id: string, desc: string} $displayData */
['field' => $field, 'id' => $id, 'desc' => $desc] = $displayData;
$actions = [
    ItemModel::BATCH_ADD => 'COM_ALFA_BATCH_ACTION_ADD',
    ItemModel::BATCH_REMOVE => 'COM_ALFA_BATCH_ACTION_REMOVE',
    ItemModel::BATCH_REPLACE => 'COM_ALFA_BATCH_ACTION_REPLACE',
];
$i = 0;
?>
<div class="control-group">
    <div class="control-label">
        <label id="<?php echo $id; ?>-lbl"><?php echo Text::_('COM_ALFA_BATCH_ACTION_LABEL'); ?></label>
    </div>
    <div class="controls">
        <fieldset id="<?php echo $id; ?>" aria-labelledby="<?php echo $id; ?>-lbl" aria-describedby="<?php echo $id; ?>-desc">
            <legend class="visually-hidden"><?php echo Text::_('COM_ALFA_BATCH_ACTION_LABEL'); ?></legend>
            <div class="btn-group radio">
                <?php foreach ($actions as $action => $text) : ?>
                    <input class="btn-check" type="radio" id="<?php echo $id . $i; ?>" name="batch[<?php echo $field; ?>]"
                        value="<?php echo $action; ?>"<?php echo $action === ItemModel::BATCH_ADD ? ' checked' : ''; ?>>
                    <label for="<?php echo $id . $i++; ?>" class="btn btn-outline-secondary"><?php echo Text::_($text); ?></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <div class="form-text" id="<?php echo $id; ?>-desc"><?php echo Text::_($desc); ?></div>
    </div>
</div>
