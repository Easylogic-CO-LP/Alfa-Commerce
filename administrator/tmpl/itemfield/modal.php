<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The field's form in a window over another screen (a product's "New value" button), as Joomla draws a record in a
 * modal: the toolbar on top, then the field's own edit layout. One sentence first says that the field is the shop's,
 * shared by every product that uses it.
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Itemfield\HtmlView $this
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

?>
<div class="subhead noshadow mb-3">
    <?php echo $this->getDocument()->getToolbar('toolbar')->render(); ?>
</div>
<div class="container-popup">
    <div class="alert alert-info">
        <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
        <?php echo Text::_('COM_ALFA_ITEMFIELD_NEW_VALUE_SHARED'); ?>
    </div>
    <?php $this->setLayout('edit'); ?>
    <?php echo $this->loadTemplate(); ?>
</div>
