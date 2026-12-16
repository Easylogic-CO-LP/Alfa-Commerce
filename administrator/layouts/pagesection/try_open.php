<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * A page section's Try on a product button, above its editor (SectiontrialField): it opens the trial's popup (the
 * layout pagesection.try) and carries what the popup's script asks with. The popup's Language starts on the editor
 * tab open when it is pressed.
 * Overridable as html/layouts/com_alfa/pagesection/try_open.php.
 *
 * @var array{popup: string, editor: string, address: string, token: string} $displayData
 *      popup    The popup's id.
 *      editor   The id of the section's editor, without its language (jform_body).
 *      address  The task's address.
 *      token    The form's token.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
?>
<div class="d-flex justify-content-end mb-2">
    <button type="button" class="btn btn-sm btn-outline-secondary" data-section-trial-open
            data-bs-toggle="modal" data-bs-target="#<?php echo $esc($displayData['popup']); ?>"
            data-editor="<?php echo $esc($displayData['editor']); ?>"
            data-address="<?php echo $esc($displayData['address']); ?>" data-token="<?php echo $esc($displayData['token']); ?>">
        <span class="icon-eye" aria-hidden="true"></span> <?php echo Text::_('COM_ALFA_PAGESECTION_TRIAL'); ?>
    </button>
</div>
