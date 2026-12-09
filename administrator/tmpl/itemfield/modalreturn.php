<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The end page of the field's form in a window. Saved or closed (from-task save or cancel), it tells the screen that
 * opened the window through Joomla's modal-content-select script, as Joomla's own modals do; that screen closes the
 * window. Refused (from-task refused: no permission, the field held by someone else, a bad token), it shows Joomla's
 * message only and tells nothing: the field was never opened here, and the window is closed by hand.
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Itemfield\HtmlView $this
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Joomla\CMS\Factory;

if (\in_array(RequestScalar::cmd(Factory::getApplication()->getInput(), 'from-task'), ['save', 'cancel'], true)) {
    $this->getDocument()->getWebAssetManager()->useScript('modal-content-select');
    $this->getDocument()->addScriptOptions('content-select-on-load', ['contentType' => 'com_alfa.itemfield', 'id' => (int) $this->item->id], false);
}
