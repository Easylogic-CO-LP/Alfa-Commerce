<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * A page section's Try on a product popup, opened by the button above its editor (the layout pagesection.try_open):
 * the product, the visitor and the language, in a form of their own, the button that posts them with the section as
 * the edit form holds it to the task pagesection.trial, and the box its answer (the layout pagesection.trial) is put
 * in: whether the page shows the section, why not, and the section as the page draws it. The edit screen draws it
 * after its form, so the product's own picker opens over it. Nothing of it is saved.
 * Overridable as html/layouts/com_alfa/pagesection/try.php.
 *
 * @var array{popup: string, fields: string} $displayData
 *      popup   The popup's id, the button's data-bs-target.
 *      fields  The product's, the visitor's and the language's fields, drawn (no language on a shop of one).
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$body = '<form class="alfa-section-trial form-vertical p-3" data-section-trial onsubmit="return false">'
    . '<p class="small text-muted">' . Text::_('COM_ALFA_PAGESECTION_TRIAL_HELP') . '</p>'
    . $displayData['fields']
    . '<button type="button" class="btn btn-primary" data-section-trial-run>' . Text::_('COM_ALFA_PAGESECTION_TRIAL_RUN') . '</button>'
    . '<div class="mt-3" data-section-trial-answer aria-live="polite"></div>'
    . '</form>';

// As tall as its answer: a long one scrolls the popup, as the page scrolls.
echo HTMLHelper::_('bootstrap.renderModal', $displayData['popup'], ['title' => Text::_('COM_ALFA_PAGESECTION_TRIAL')], $body);
