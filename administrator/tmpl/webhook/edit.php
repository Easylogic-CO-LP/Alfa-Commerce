<?php

/**
 * A webhook's edit screen, a tab a fieldset: General (name, https address, state, changes per request), Topics (the
 * changes it is told of, each with when it is told) and Security (the signing secret, shown masked and never read back,
 * New secret with the choice of what becomes of the secret replaced, until when a replaced secret still signs and the
 * button that stops it, and how a request is signed). A webhook whose address answered a redirect says so above its
 * tabs, with the Location, until it is saved. The secret is made by the shop when the webhook is new or staff press New
 * secret, and shown once in the message after that save. A saved webhook has a fourth tab, Deliveries: each change the
 * shop owed it, as a list of its own in a frame, paged and filtered with Joomla's tools, which post the one form named
 * adminForm, here the webhook's.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSignature;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$wa = $this->getDocument()->getWebAssetManager();
$wa->useStyle('com_alfa.admin')
    ->useScript('keepalive')
    ->useScript('form.validate')
    ->useScript('webcomponent.toolbar-button')
    ->useScript('com_alfa.validate.engine')
    ->useStyle('com_alfa.validate');

$item = $this->item;
$isNew = (int) ($item->id ?? 0) === 0;
$canEdit = AlfaHelper::can(section: 'webhooks', action: 'edit', user: $this->getCurrentUser());
$fieldsets = $this->form->getFieldsets();
$tab = static fn (string $fieldset): string => Text::_((string) ($fieldsets[$fieldset]->label ?? $fieldset));
?>

<form action="<?php echo Route::_('index.php?option=com_alfa&layout=edit&id=' . (int) ($item->id ?? 0)); ?>"
      method="post" name="adminForm" id="webhook-form" class="form-validate form-horizontal">

    <?php echo HTMLHelper::_('uitab.startTabSet', 'myTab', ['active' => 'general', 'recall' => true, 'breakpoint' => 768]); ?>

    <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'general', $tab('general')); ?>
    <?php if ((int) ($item->fault_status ?? 0) > 0) : ?>
        <?php // The address answered a redirect: nothing is sent until this webhook is saved or a test is taken. ?>
        <div class="alert alert-warning" role="alert">
            <?php echo Text::sprintf('COM_ALFA_WEBHOOK_FAULT', (int) $item->fault_status, $this->escape((string) $item->fault_location !== '' ? (string) $item->fault_location : '-')); ?>
        </div>
    <?php endif; ?>
    <div class="row">
        <div class="col-lg-7">
            <?php echo $this->form->renderField('name'); ?>
            <?php echo $this->form->renderField('url'); ?>
            <?php echo $this->form->renderField('state'); ?>
            <?php echo $this->form->renderField('batch_size'); ?>
        </div>
        <div class="col-lg-5">
            <?php echo $this->form->renderField('about'); ?>
            <?php if (!$isNew && !empty($item->last_attempt_at)) : ?>
                <p class="small mb-0">
                    <?php echo Text::_('COM_ALFA_WEBHOOK_LAST_DELIVERY'); ?>
                    <span class="nowrap"><?php echo HTMLHelper::_('date', (string) $item->last_attempt_at, Text::_('DATE_FORMAT_LC6')); ?></span>,
                    <span class="badge <?php echo (int) $item->last_ok === 1 ? 'bg-success' : 'bg-warning text-dark'; ?>"><?php echo $this->escape(str_starts_with((string) $item->last_result, 'COM_ALFA_') ? Text::_((string) $item->last_result) : (string) $item->last_result); ?></span>
                    <?php if (($item->last_duration_ms ?? null) !== null) : ?>
                        <span class="text-muted nowrap"><?php echo Text::sprintf('COM_ALFA_OUTBOUND_TOOK_MS', (int) $item->last_duration_ms); ?></span>
                    <?php endif; ?>
                </p>
            <?php endif; ?>
        </div>
    </div>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'topics', $tab('topics')); ?>
    <div class="row">
        <div class="col-lg-7">
            <?php echo $this->form->renderFieldset('topics'); ?>
        </div>
    </div>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'security', $tab('security')); ?>
    <div class="row">
        <div class="col-lg-7">
            <?php echo $this->form->renderField('secret_mask'); ?>
            <?php if ((string) ($item->overlap_until ?? '') !== '') : ?>
                <p class="small"><?php echo Text::sprintf('COM_ALFA_WEBHOOK_PREVIOUS_UNTIL', '<span class="nowrap">' . HTMLHelper::_('date', (string) $item->overlap_until, Text::_('DATE_FORMAT_LC6')) . '</span>'); ?></p>
                <?php if ($canEdit) : ?>
                    <?php // The button posts this form as Apply does, with end_overlap set: the replaced secret stops signing at once. ?>
                    <joomla-toolbar-button task="webhook.endoverlap" form="webhook-form" form-validation>
                        <button type="button" class="btn btn-sm btn-outline-danger">
                            <?php echo Text::_('COM_ALFA_WEBHOOK_END_OVERLAP'); ?>
                        </button>
                    </joomla-toolbar-button>
                    <div class="form-text mb-3"><?php echo Text::_('COM_ALFA_WEBHOOK_END_OVERLAP_DESC'); ?></div>
                <?php endif; ?>
            <?php endif; ?>
            <p class="small text-muted"><?php echo Text::sprintf('COM_ALFA_WEBHOOK_SIGNATURE_HINT', WebhookSignature::HEADER, WebhookSignature::TOLERANCE_SECONDS); ?></p>
        </div>
        <div class="col-lg-5">
            <?php echo $this->form->renderField('secret_note'); ?>
            <?php if (!$isNew && $canEdit) : ?>
                <?php // What becomes of the secret replaced, posted with the form: kept signing for the overlap (the default) or stopped now. ?>
                <?php echo $this->form->renderField('rotation'); ?>
                <?php // The button posts this form as Apply does, with new_secret set: the webhook is saved and the screen stays open with the new secret in the message. ?>
                <joomla-toolbar-button task="webhook.newsecret" form="webhook-form" form-validation>
                    <button type="button" class="btn btn-secondary">
                        <span class="icon-key" aria-hidden="true"></span>
                        <?php echo Text::_('COM_ALFA_WEBHOOK_NEW_SECRET'); ?>
                    </button>
                </joomla-toolbar-button>
                <div class="form-text"><?php echo Text::_('COM_ALFA_WEBHOOK_NEW_SECRET_DESC'); ?></div>
            <?php endif; ?>
        </div>
    </div>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php if (!$isNew) : ?>
        <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'deliveries', Text::_('COM_ALFA_WEBHOOK_TAB_DELIVERIES')); ?>
        <?php // Loaded when the tab is opened, not with the form. ?>
        <iframe src="<?php echo Route::_('index.php?option=com_alfa&view=webhookdeliveries&tmpl=component&modal=1&webhook_id=' . (int) $item->id); ?>"
                title="<?php echo $this->escape(Text::_('COM_ALFA_WEBHOOK_TAB_DELIVERIES')); ?>" class="webhook-deliveries" loading="lazy"></iframe>
        <?php echo HTMLHelper::_('uitab.endTab'); ?>
    <?php endif; ?>

    <?php echo HTMLHelper::_('uitab.endTabSet'); ?>

    <?php echo $this->form->getInput('new_secret'); ?>
    <?php echo $this->form->getInput('end_overlap'); ?>
    <input type="hidden" name="task" value=""/>
    <?php echo $this->form->getInput('id'); ?>
    <?php echo HTMLHelper::_('form.token'); ?>
    <?php echo LayoutHelper::render('form.return', [], JPATH_ADMINISTRATOR . '/components/com_alfa/layouts'); ?>
</form>
