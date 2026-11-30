<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The body of a field page section: the values the product carries for the section's informational field, as text.
 * The section's heading is its own title, else the field's name. A presenter: PageSections decided the section is
 * shown.
 *
 * Overridable as html/layouts/com_alfa/item/section_field.php.
 *
 * @var array $displayData ['field' => object (the item's field entry: label, value, the definition), 'values' => object[] (display_name), 'item' => object]
 */

defined('_JEXEC') or die;

$values = array_values(array_filter((array) ($displayData['values'] ?? []), 'is_object'));

if ($values === []) {
    return;
}

$esc = static fn (mixed $text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
?>
<p class="spec-field-values">
    <?php echo implode(', ', array_map(static fn (object $value): string => $esc($value->display_name ?? ''), $values)); ?>
</p>
