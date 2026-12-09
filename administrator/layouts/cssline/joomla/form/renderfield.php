<?php

/**
 * A setting's row with the CSS variables it stands for: Joomla's own row, then "CSS: --name" on a line of its own
 * under the description.
 *
 * A field asks for it in its XML with two attributes Joomla already knows how to carry: layoutIncludePath, which
 * makes Joomla read the field's row from this folder, and cssvariables, the variables' names (several apart by
 * commas). The type stays Joomla's own (color, number and the rest). This file draws the row as Joomla draws it,
 * the site's administrator template overrides included, and adds the line with the component's line layout
 * (form.cssvariables), after the description and with its classes. A field that names no variable gets Joomla's
 * row as it is.
 *
 *   <field name="..." type="color" cssvariables="--name"
 *          layoutIncludePath="administrator/components/com_alfa/layouts/cssline" .../>
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * @since  2.3.0
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Form\FormField;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Layout\LayoutHelper;

/** @var array $displayData What Joomla gives its row layout: the field, its label and input, the row's options. */
$field = $displayData['field'] ?? null;
$options = (array) ($displayData['options'] ?? []);

// Joomla's own row, from Joomla's own places: this folder is the field's alone, so it is not read again here.
$row = (new FileLayout('joomla.form.renderfield'))->render($displayData);

// The description's classes, as Joomla's row gives them, so the line shows and hides with it (the inline help).
$class = ($options['descClass'] ?? '') ?: (!empty($options['inlineHelp']) ? 'hide-aware-inline-help d-none' : '');
$line = LayoutHelper::render(
    'form.cssvariables',
    ['variables' => $field instanceof FormField ? (string) $field->getAttribute('cssvariables', '') : '', 'class' => $class],
    null,
    ['component' => 'com_alfa', 'client' => 1],
);

// The row closes its controls, then itself: the line goes in the controls, after the description.
if ($line !== '' && preg_match('~</div>\s*</div>\s*$~', $row, $end, PREG_OFFSET_CAPTURE) === 1) {
    $row = substr_replace($row, $line, $end[0][1], 0);
}

echo $row;
