<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * One {afield} variable in a text: the field's name and the values the product carries for it, as its page names them,
 * inline, so the variable can stand in the middle of a sentence. Drawn only when the product has a value: with none,
 * the variable prints nothing, its name included.
 *
 * Overridable as html/layouts/com_alfa/tokens/afield.php.
 *
 * @var array{fieldId: int, itemId: int, label: string, values: list<string>, show: string} $displayData
 *      fieldId  The field, by its number.
 *      itemId   The product the values are of.
 *      label    The field's name in the page's language.
 *      values   The names of the values, in the page's language, in the product's order; never empty.
 *      show     What the variable asks: label (the name only), value (the values only), '' (both).
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$label = '<span class="afield-label">' . $esc($displayData['label']) . '</span>';
$values = '<span class="afield-values">' . implode(', ', array_map($esc, $displayData['values'])) . '</span>';

// Nothing printed around the span: the variable stands inside a sentence, whose own spaces stay as the shop wrote them.
echo '<span class="afield" data-field-id="' . (int) $displayData['fieldId'] . '">'
    . match ($displayData['show']) {
        'label' => $label,
        'value' => $values,
        default => Text::sprintf('COM_ALFA_VARIABLE_LABEL_AND_VALUE', $label, $values),
    }
    . '</span>';
