<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The fields of the Variables panel: those that apply to the section's categories (SectionVariables::fields()), each
 * putting {afield 3} (its name and its values), with its value alone and its name alone beside it. Drawn with the
 * panel, and again by the form (the task pagesection.variables) when the section's categories change.
 * Overridable as html/layouts/com_alfa/pagesection/variables_fields.php.
 *
 * @var array{fields: list<array{id: int, name: string, informational: bool}>, scoped: bool, note?: string} $displayData
 *      fields  The fields, in the shop's order.
 *      scoped  Whether the section names categories (else every field is offered).
 *      note    The language key of the sentence above them, for a product's own sections; a section's by default.
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;

$options = ['component' => 'com_alfa', 'client' => 1];
?>
<p class="small text-muted mb-1">
    <?php echo Text::_($displayData['note'] ?? ($displayData['scoped'] ? 'COM_ALFA_PAGESECTION_VARIABLES_FIELDS_SCOPED' : 'COM_ALFA_PAGESECTION_VARIABLES_FIELDS_ALL')); ?>
</p>
<?php if ($displayData['fields'] === []) : ?>
    <p class="small mb-0"><?php echo Text::_('COM_ALFA_PAGESECTION_VARIABLES_FIELDS_NONE'); ?></p>
<?php endif; ?>
<?php foreach ($displayData['fields'] as $field) : ?>
    <?php echo LayoutHelper::render('pagesection.variable', [
        'label' => $field['name'],
        'token' => TextTokens::fieldCode(field: (int) $field['id']),
        'forms' => [
            ['label' => Text::_('COM_ALFA_PAGESECTION_VARIABLES_SHOW_VALUE'), 'token' => TextTokens::fieldCode(field: (int) $field['id'], show: 'value')],
            ['label' => Text::_('COM_ALFA_PAGESECTION_VARIABLES_SHOW_LABEL'), 'token' => TextTokens::fieldCode(field: (int) $field['id'], show: 'label')],
        ],
    ], null, $options); ?>
<?php endforeach; ?>
