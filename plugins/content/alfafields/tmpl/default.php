<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * One {alfafield} token in a text: the values the product carries for the field, as its specifications list them,
 * inline, so the token can stand in the middle of a sentence. A template overrides it as
 * html/plg_content_alfafields/default.php.
 *
 * @var array{field: string, itemId: int, values: list<string>} $displayData
 *      field   The field's machine name, as the token names it (lower case).
 *      itemId  The product the values are of.
 *      values  The names of the values, in the page's language, in the product's order; never empty.
 */

\defined('_JEXEC') or die;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

// Nothing printed around the span: the token stands inside a sentence, whose own spaces stay as the shop wrote them.
echo '<span class="spec-field-values">' . implode(', ', array_map($esc, $displayData['values'])) . '</span>';
