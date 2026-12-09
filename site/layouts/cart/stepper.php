<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The quantity stepper (- [box] +), the one drawing of it: the product page's add to cart (cart.quantity), a cart
 * line on the cart page and a cart line in the cart module. Its look is stepper.css, its behaviour the data-action
 * each page's script reads: cart-decrement and cart-increment on a product's add to cart, cart-item-decrement,
 * cart-item-quantity and cart-item-increment on a cart line. Each control has a name a screen reader reads, which says
 * the product: a listing's cards and a cart's lines show several steppers.
 *
 * @var array $displayData {
 *     line: bool              A cart line's stepper; else a product's add to cart.
 *     name: string            The product, named by each control ('' names the controls alone).
 *     value: int              The quantity shown.
 *     min: int                The smallest quantity.
 *     max: int|string         The largest quantity, '' for no limit; at the largest, + is off, and at 0 the box is
 *                             read only.
 *     step: int               The step of - and +.
 * }
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$line = !empty($displayData['line']);
$name = (string) ($displayData['name'] ?? '');
$value = (int) ($displayData['value'] ?? 1);
$max = $displayData['max'] ?? '';
$atMax = $max !== '' && $max !== null && $value >= (int) $max;
$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
// The controls' names, with the product's.
$named = static fn (string $key): string => $esc($name !== '' ? Text::sprintf($key . '_OF', $name) : Text::_($key));
$action = $line ? 'cart-item-' : 'cart-';
?>
<div class="stepper">
    <button type="button" class="stepper-btn decrement" data-action="<?php echo $action; ?>decrement"
            aria-label="<?php echo $named('COM_ALFA_QUANTITY_DECREMENT'); ?>">-</button>
    <input class="stepper-input"
           type="number"
           name="quantity"
           <?php echo $line ? 'data-action="cart-item-quantity"' : ''; ?>
           aria-label="<?php echo $named('COM_ALFA_QUANTITY_LABEL'); ?>"
           value="<?php echo $value; ?>"
           min="<?php echo (int) ($displayData['min'] ?? 1); ?>"
           max="<?php echo $esc((string) $max); ?>"
           data-step="<?php echo (int) ($displayData['step'] ?? 1); ?>"<?php echo $line && $max !== '' && $max !== null && (int) $max === 0 ? ' readonly' : ''; ?>>
    <button type="button" class="stepper-btn increment" data-action="<?php echo $action; ?>increment"
            aria-label="<?php echo $named('COM_ALFA_QUANTITY_INCREMENT'); ?>"<?php echo $line && $atMax ? ' disabled' : ''; ?>>+</button>
</div>
