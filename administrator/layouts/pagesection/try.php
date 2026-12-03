<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * A page section's Try on a product (SectiontrialField): the button that posts the section as the form holds it, with
 * the product and the visitor chosen above it, to the task pagesection.trial, and the box its answer (the layout
 * pagesection.trial) is put in. Nothing of it is saved.
 * Overridable as html/layouts/com_alfa/pagesection/try.php.
 *
 * @var array{editor: string, address: string, token: string} $displayData
 *      editor   The id of the section's editor, without its language (jform_body).
 *      address  The task's address.
 *      token    The form's token.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
?>
<div class="alfa-section-trial" data-section-trial
     data-editor="<?php echo $esc($displayData['editor']); ?>"
     data-address="<?php echo $esc($displayData['address']); ?>" data-token="<?php echo $esc($displayData['token']); ?>">
    <button type="button" class="btn btn-sm btn-primary" data-section-trial-run><?php echo Text::_('COM_ALFA_PAGESECTION_TRIAL_RUN'); ?></button>
    <div class="mt-2" data-section-trial-answer aria-live="polite"></div>
</div>
