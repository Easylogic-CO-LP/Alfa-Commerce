<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 *
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The Products list's batch dialog: a section of the whole width each, in the administrator template's own markup for
 * a group of fields (a fieldset with its legend): the categories, the manufacturers, the labels, and the access, its
 * users and its user groups side by side.
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;

/** @var \Alfa\Component\Alfa\Administrator\View\Items\HtmlView $this */

$layout = ['component' => 'com_alfa', 'client' => 1];
?>

<div class="p-3">
    <fieldset class="options-form">
        <legend><?php echo Text::_('COM_ALFA_BATCH_SECTION_CATEGORIES'); ?></legend>
        <?php echo LayoutHelper::render('batch.categories', options: $layout); ?>
    </fieldset>

    <fieldset class="options-form">
        <legend><?php echo Text::_('COM_ALFA_BATCH_SECTION_MANUFACTURERS'); ?></legend>
        <?php echo LayoutHelper::render('batch.manufacturers', options: $layout); ?>
    </fieldset>

    <fieldset class="options-form">
        <legend><?php echo Text::_('COM_ALFA_BATCH_SECTION_LABELS'); ?></legend>
        <?php echo LayoutHelper::render('batch.labels', options: $layout); ?>
    </fieldset>

    <fieldset class="options-form">
        <legend><?php echo Text::_('COM_ALFA_BATCH_SECTION_ACCESS'); ?></legend>
        <div class="row">
            <div class="form-group col-md-6">
                <?php echo LayoutHelper::render('batch.user', options: $layout); ?>
            </div>
            <div class="form-group col-md-6">
                <?php echo LayoutHelper::render('batch.usergroups', options: $layout); ?>
            </div>
        </div>
    </fieldset>
</div>
<div class="btn-toolbar p-3">
    <joomla-toolbar-button task="item.batch" class="ms-auto">
        <button type="button" class="btn btn-success"><?php echo Text::_('JGLOBAL_BATCH_PROCESS'); ?></button>
    </joomla-toolbar-button>
</div>
