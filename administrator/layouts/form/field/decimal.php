<?php

/**
 * Alfa Commerce
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * A number with decimals (DecimalField, and OrderMoneyField built on it): Joomla's number input, asking a phone for
 * the keyboard with a decimal point, its value printed as the exact text it was bound with, without the zeros a stored
 * amount carries after its last digit (50.00000000 as 50, 12.34500000 as 12.345). Joomla's own layout casts the
 * value to a float, which prints fourteen digits: 81474912.58707305 would show as 81474912.587073, and a Save that
 * changed nothing else would write that back. A whole number or a float bound as one is printed with up to Alfa's
 * eight decimals. A value that is not a number is left out, as Joomla's does.
 *
 * Receives Joomla's number layout data; $step is the field's own: "any", or the step it was given.
 */

defined('_JEXEC') or die;

extract($displayData);

$attributes = [
    !empty($class) ? 'class="form-control ' . $class . '"' : 'class="form-control"',
    !empty($description) ? 'aria-describedby="' . ($id ?: $name) . '-desc"' : '',
    $disabled ? 'disabled' : '',
    $readonly ? 'readonly' : '',
    strlen($hint) ? 'placeholder="' . htmlspecialchars($hint, ENT_COMPAT, 'UTF-8') . '"' : '',
    !empty($onchange) ? 'onchange="' . $onchange . '"' : '',
    isset($max) ? 'max="' . $max . '"' : '',
    !empty($step) ? 'step="' . $step . '"' : '',
    isset($min) ? 'min="' . $min . '"' : '',
    $required ? 'required' : '',
    !empty($autocomplete) ? 'autocomplete="' . $autocomplete . '"' : '',
    $autofocus ? 'autofocus' : '',
    $dataAttribute,
];

if (\is_int($value)) {
    $value = (string) $value;
} elseif (\is_float($value) && is_finite($value)) {
    $value = sprintf('%.8F', $value);
}

$value = \is_string($value) && is_numeric(trim($value)) ? trim($value) : '';

if (preg_match('/^-?\d*\.\d*$/', $value) === 1) {
    $value = rtrim(rtrim($value, '0'), '.');
    $value = \in_array($value, ['', '-'], true) ? '0' : $value;
}
?>
<input
    type="number"
    inputmode="decimal"
    name="<?php echo $name; ?>"
    id="<?php echo $id; ?>"
    value="<?php echo htmlspecialchars($value, ENT_COMPAT, 'UTF-8'); ?>"
    <?php echo implode(' ', $attributes); ?>>
