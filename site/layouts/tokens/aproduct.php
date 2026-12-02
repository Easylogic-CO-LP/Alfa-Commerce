<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * One {aproduct} variable in a text: a detail of the product that is not a field, its name and its value, inline.
 * Drawn only when the product has the detail (a weight or a size of 0 is none): without it, the variable prints
 * nothing, its name included.
 *
 * Overridable as html/layouts/com_alfa/tokens/aproduct.php.
 *
 * @var array{detail: string, itemId: int, label: string, value: string, show: string} $displayData
 *      detail  The detail: name, sku, gtin, mpn, weight, width, height, depth, dimensions or manufacturer.
 *      itemId  The product.
 *      label   The detail's name in the page's language.
 *      value   The value as the page's language writes it, with its unit: "0.6 kg", "40 x 30 x 5 cm"; never empty.
 *      show    What the variable asks: label (the name only), value (the value only), '' (both).
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$label = '<span class="aproduct-label">' . $esc($displayData['label']) . '</span>';
$value = '<span class="aproduct-value">' . $esc($displayData['value']) . '</span>';

echo '<span class="aproduct" data-detail="' . $esc($displayData['detail']) . '">'
    . match ($displayData['show']) {
        'label' => $label,
        'value' => $value,
        default => Text::sprintf('COM_ALFA_VARIABLE_LABEL_AND_VALUE', $label, $value),
    }
    . '</span>';
