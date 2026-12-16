<?php

/**
 * @package    Easy Articles
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * A Style tab setting's row with the CSS variables it stands for: Joomla's own row,
 * then "CSS: --name" on a line of its own under the description.
 *
 * A field asks for it in the module's XML with two attributes: layoutIncludePath,
 * which makes Joomla read the field's row from this folder, and cssvariables, the
 * variables' names (several apart by commas). The type stays Joomla's own. This file
 * draws the row as Joomla draws it, the administrator template's overrides included,
 * and adds the line with the module's line layout (layouts/field/cssvariables.php),
 * after the description and with its classes.
 *
 * @var array $displayData What Joomla gives its row layout: the field, its label and input, the row's options.
 *
 * @since  1.0.0
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Form\FormField;
use Joomla\CMS\Layout\FileLayout;

$field = $displayData['field'] ?? null;
$options = (array) ($displayData['options'] ?? []);

// Joomla's own row, from Joomla's own places: this folder is the field's alone, so it is not read again here.
$row = (new FileLayout('joomla.form.renderfield'))->render($displayData);

// The description's classes, as Joomla's row gives them, so the line shows and hides with it (the inline help).
$class = ($options['descClass'] ?? '') ?: (!empty($options['inlineHelp']) ? 'hide-aware-inline-help d-none' : '');
$line = (new FileLayout('field.cssvariables', JPATH_ROOT . '/modules/mod_easy_articles/layouts'))->render([
    'variables' => $field instanceof FormField ? (string) $field->getAttribute('cssvariables', '') : '',
    'class' => $class,
]);

// The row closes its controls, then itself: the line goes in the controls, after the description.
if ($line !== '' && preg_match('~</div>\s*</div>\s*$~', $row, $end, PREG_OFFSET_CAPTURE) === 1) {
    $row = substr_replace($row, $line, $end[0][1], 0);
}

echo $row;
