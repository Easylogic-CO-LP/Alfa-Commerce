<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * Default cart-line FIELD presentation: the plain label:value summary. A field's
 * plugin may REPLACE this with its own layout via onCartItemView (e.g. render the
 * stored artwork); CartLinePresenter picks the descriptor, this is
 * the fallback when no plugin owns the field. Its look is cart-field.css, loaded
 * here, so every cart that draws it shows it the same.
 *
 * @var array $displayData ['label' => string, 'value' => string, 'has_payload' => bool]: the value's name, or the words
 *            the field's plugin says for what was typed or composed; has_payload with no value is one it says none for.
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

// com_alfa's asset registry, read here too: a page of another component has not read it.
$assets = Factory::getApplication()->getDocument()->getWebAssetManager();
$assets->getRegistry()->addExtensionRegistryFile('com_alfa');
$assets->useStyle('com_alfa.cart-field');

$label      = $displayData['label'] ?? '';
$value      = $displayData['value'] ?? '';
$hasPayload = !empty($displayData['has_payload']);
?>
<span class="cart-item-field-label"><?php echo htmlspecialchars((string) $label); ?>:</span>
<span class="cart-item-field-value"><?php echo (string) $value === '' && $hasPayload ? Text::_('COM_ALFA_CART_FIELD_CUSTOM') : htmlspecialchars((string) $value); ?></span>
