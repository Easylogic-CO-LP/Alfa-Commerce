<?php
/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * Sub-template: linked Joomla account display, edit modal and trigger buttons.
 *
 * Rendered from edit.php via $this->loadTemplate('user_popup').
 * Expects $this->linkedUser (bool) and $this->editUrl (string).
 */

// No direct access.
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\EmailAddress;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

if (!$this->linkedUser || !$this->editUrl) {
    return;
}

// The popup shows the Alfa loader while the account's form loads in it.
$this->getDocument()->getWebAssetManager()->useScript('com_alfa.core-loader');
?>

<?php // Name, username and email?>
<p class="mb-1">
    <strong><?php echo $this->escape($this->item->joomla_name ?? '-'); ?></strong>
    <?php if (($this->item->joomla_username ?? '') !== '') : ?>
        <code class="raw-value ms-2"><?php echo EmailAddress::markup((string) $this->item->joomla_username); ?></code>
    <?php endif; ?>
    <span class="text-muted ms-2">
        <?php echo EmailAddress::markup((string) ($this->item->joomla_email ?? '')); ?>
    </span>
</p>

<?php // What is edited in the Joomla user, said above the button that opens it. ?>
<p class="form-text mt-0 mb-2"><?php echo Text::_('COM_ALFA_USER_JOOMLA_ACCOUNT_NOTE'); ?></p>

<?php // Trigger buttons?>
<button type="button"
        class="btn btn-sm btn-outline-secondary"
        data-bs-toggle="modal"
        data-bs-target="#joomlaUserModal">
    <span class="icon-expand me-1" aria-hidden="true"></span>
    <?php echo Text::_('COM_ALFA_BTN_EDIT_JOOMLA_USER_POPUP'); ?>
</button>

<?php
// New-tab link gets a return URL so Joomla redirects back to this record
// after save, instead of dropping the user on the com_users list.
$newTabUrl = $this->editUrl
    . '&return=' . base64_encode(
        'index.php?option=com_alfa&task=user.edit&id=' . (int) $this->item->id
    );
?>

<?php // Modal?>
<?php
echo HTMLHelper::_(
    'bootstrap.renderModal',
    'joomlaUserModal',
    [
        'title'  => Text::_('COM_ALFA_MODAL_EDIT_USER_TITLE'),
        'height' => '90vh',
        'width'  => '100%',
        'footer' => '<button type="button" class="btn btn-secondary"
                             data-bs-dismiss="modal">'
                  . Text::_('JCLOSE')
                  . '</button>',
    ],
    '<div style="position:relative;width:100%;height:80vh;">
        <alfa-core-loader id="joomlaUserLoader" inline size="140" hidden
             style="position:absolute;inset:0;pointer-events:none"></alfa-core-loader>
        <iframe
            id="joomlaUserIframe"
            src=""
            data-src="' . $this->escape($this->editUrl) . '"
            style="width:100%;height:100%;border:0;opacity:0;transition:opacity .15s ease;"
            allowfullscreen>
        </iframe>
    </div>'
);
?>

<?php // JS?>
<script>
document.addEventListener('DOMContentLoaded', () => {

    const modal  = document.getElementById('joomlaUserModal');
    const iframe = document.getElementById('joomlaUserIframe');
    const loader = document.getElementById('joomlaUserLoader');

    if (!modal || !iframe || !loader) return;

    let editFormLoaded = false;

    function showLoader() {
        loader.hidden = false;
        iframe.style.opacity = '0';
    }

    function hideLoader() {
        loader.hidden = true;
        iframe.style.opacity = '1';
    }

    modal.addEventListener('show.bs.modal', () => {
        editFormLoaded = false;
        showLoader();
        iframe.src = iframe.dataset.src;
    });

    iframe.addEventListener('load', () => {
        if (!editFormLoaded) {
            editFormLoaded = true;
            hideLoader();
            return;
        }
        bootstrap.Modal.getInstance(modal).hide();
        window.location.reload();
    });

    modal.addEventListener('hide.bs.modal', () => {
        showLoader();
        iframe.src = '';
        editFormLoaded = false;
    });

});
</script>