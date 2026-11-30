<?php

/**
 * Tools > Extensions: the way to a plugin's own settings, the plugin's screen in Joomla's plugin manager, beside the
 * plugin's name. The page renders it only for a plugin whose manifest declares settings, and only for a user who may
 * edit plugins there ({@see \Alfa\Component\Alfa\Administrator\Plugin\PluginSettings}).
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * @var array $displayData  [
 *     'id'   => int: the plugin's extension id,
 *     'name' => string: the plugin's name as the row shows it,
 * ]
 *
 * @since  2.3.0
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$id = (int) ($displayData['id'] ?? 0);

if ($id <= 0) {
    return;
}

$name = (string) ($displayData['name'] ?? '');
?>
<a class="btn btn-sm btn-outline-secondary ms-2"
   href="<?php echo Route::_('index.php?option=com_plugins&task=plugin.edit&extension_id=' . $id); ?>"
   aria-label="<?php echo htmlspecialchars(Text::sprintf('COM_ALFA_EXTENSIONS_SETTINGS_OF', $name), ENT_QUOTES, 'UTF-8'); ?>">
    <span class="icon-cog" aria-hidden="true"></span>
    <?php echo Text::_('COM_ALFA_EXTENSIONS_SETTINGS'); ?>
</a>
