<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

/**
 * Footer buttons for an action popup, declared on the event via addButton().
 * Each button maps to an AlfaAction behaviour via data-attributes:
 *   - has 'action' -> data-action-run  (load that action in THIS popup)
 *   - 'reload'     -> data-action-reload (close + refresh)
 *   - otherwise    -> data-action-close  (just close)
 *
 * @var array $displayData ['buttons' => array]
 */
$buttons = (array) ($displayData['buttons'] ?? []);

if (!$buttons) {
    return;
}

$esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

// The footer's own stylesheet (media/css/admin/action-page.css): pinned at the bottom of the popup.
// com_alfa's asset registry, read here too: a page of another component, or a raw AJAX render, has not read it.
$assets = Factory::getApplication()->getDocument()->getWebAssetManager();
$assets->getRegistry()->addExtensionRegistryFile('com_alfa');
$assets->useStyle('com_alfa.action-page');
?>
<div class="action-buttons">
    <?php foreach ($buttons as $btn) : ?>
        <?php
        $label = (string) ($btn['label'] ?? Text::_('JCLOSE'));
        $class = (string) ($btn['class'] ?? 'btn-primary');
        $action = $btn['action'] ?? null;

        if ($action) {
            $hook = 'data-action-run="' . $esc($action) . '"'
                . ' data-action-data="' . $esc(json_encode((object) ($btn['data'] ?? []))) . '"';
        } elseif (!empty($btn['reload'])) {
            $hook = 'data-action-reload';
        } else {
            $hook = 'data-action-close';
        }
        ?>
        <button type="button" class="btn <?php echo $esc($class); ?>" <?php echo $hook; ?>>
            <?php echo $esc($label); ?>
        </button>
    <?php endforeach; ?>
</div>
