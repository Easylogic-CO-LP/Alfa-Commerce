<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * One product field as a plain read-only list of its values, in place of the buy form in catalogue-only mode:
 * the field's name, then each value's name, as text. No input, no link, nothing a script reads. In the Specifications
 * section, where the product page lists it, it is the cells of one row of its table, the name as the row's header; on
 * a card a list. A presenter: the model decided which fields are listed, and where.
 *
 * Overridable as html/layouts/com_alfa/item/fields_readonly.php.
 *
 * @var array{field: object, values: object[], slot: string} $displayData The field (->display_name), the values it
 *      offers (->display_name) and the slot it is drawn in (specifications-section on the product page, buy-form on
 *      a card).
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;

$field = $displayData['field'] ?? null;
$values = (array) ($displayData['values'] ?? []);

if (!\is_object($field) || $values === []) {
    return;
}

$esc = static fn (mixed $text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
$name = $esc($field->display_name ?? $field->field_name ?? '');
?>
<?php if (($displayData['slot'] ?? '') === ItemSurface::SpecificationsSection->value) : ?>
<th scope="row" class="spec-field-label item-field-readonly-name"><?php echo $name; ?></th>
<td class="spec-field-values item-field-readonly-values">
    <?php echo implode(', ', array_map(static fn (mixed $value): string => $esc($value->display_name ?? ''), $values)); ?>
</td>
<?php else : ?>
<dl class="item-field-readonly">
    <dt class="item-field-readonly-name"><?php echo $name; ?></dt>
    <?php foreach ($values as $value) : ?>
        <dd class="item-field-readonly-value"><?php echo $esc($value->display_name ?? ''); ?></dd>
    <?php endforeach; ?>
</dl>
<?php endif; ?>
