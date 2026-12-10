<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;

// The Products list's batch of manufacturers: what to do with them (Add, Remove, Replace: batch.action, as the
// categories), and the manufacturers a new choice may take, by the one rule of the record pickers (RecordPickerPolicy),
// an unpublished one marked; a replace keeps an archived or trashed one a product holds.
$db = Factory::getContainer()->get('DatabaseDriver');
$query = $db->getQuery(true)
    ->select($db->quoteName(['a.id', 'a.state']))
    ->from($db->quoteName('#__alfa_manufacturers', 'a'))
    ->order($db->quoteName('name') . ' ASC');

// The name in the active language, from the per-language tables.
MultilingualHelper::addMultilingualJoinToQuery(
    query:             $query,
    mainAlias:         'a',
    mainPrimaryColumn: 'id',
    langTableBase:     '#__alfa_manufacturers',
    langPrimaryColumn: 'id_manufacturer',
    fields:            ['name'],
);

$options = [];

foreach ($db->setQuery($query)->loadAssocList() ?: [] as $manufacturer) {
    $reason = RecordPickerPolicy::stateReason(state: (int) $manufacturer['state']);

    if (RecordPickerPolicy::offered($reason)) {
        $options[] = HTMLHelper::_('select.option', $manufacturer['id'], RecordPickerPolicy::label(text: (string) $manufacturer['name'], reason: $reason));
    }
}

Factory::getApplication()->getDocument()->getWebAssetManager()
    ->usePreset('choicesjs')
    ->useScript('webcomponent.field-fancy-select');

// What to do with them (the categories' own control: batch.action), then the manufacturers.
?>
<?php echo LayoutHelper::render('batch.action', ['field' => 'manufacturer_action', 'id' => 'batch-manufacturer-action', 'desc' => 'COM_ALFA_BATCH_MANUFACTURER_ACTION_DESC'], '', ['component' => 'com_alfa', 'client' => 1]); ?>

<div class="control-group">
    <div class="control-label">
        <label id="batch-manufacturer-lbl" for="batch-manufacturer-id"><?php echo Text::_('COM_ALFA_BATCH_MANUFACTURER_LABEL'); ?></label>
    </div>
    <div class="controls">
        <joomla-field-fancy-select>
            <?php echo HTMLHelper::_(
                'select.genericlist',
                $options,
                'batch[manufacturer_id][]',
                [
                    // The select's id is given as genericlist's own option: an id inside list.attr loses to the one it writes.
                    'id' => 'batch-manufacturer-id',
                    'list.attr' => 'class="form-select" multiple data-placeholder="' . htmlspecialchars(Text::_('COM_ALFA_BATCH_MANUFACTURER_PLACEHOLDER'), ENT_QUOTES, 'UTF-8') . '"',
                    'list.select' => '',
                ],
            ); ?>
        </joomla-field-fancy-select>
    </div>
</div>