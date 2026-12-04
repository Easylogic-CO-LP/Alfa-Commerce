<?php
/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\Form\Form;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;
use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;

/**
 * The Combination Studio as an INDEPENDENT popup (order-edit pattern):
 * loaded in an iframe (layout=edit_combination&tmpl=component), with its OWN
 * form and save (item.saveCombination). On a successful save it notifies the
 * parent item screen via postMessage (alfa:combination-action) which closes
 * the dialog and re-renders through the explicit item.reload task.
 *
 * Body sections come from the shared combinations.detail layout; the gallery
 * is the variant's OWN MediaZone (#__alfa_media, origin 'combination'):
 * full upload parity with the item; no own media = the frontend inherits the
 * item gallery.
 */

$wa = $this->getDocument()->getWebAssetManager();
$wa->useStyle('com_alfa.combinations')
    ->useScript('com_alfa.combinations')
    ->useScript('com_alfa.admin.refusal')
    ->useScript('com_alfa.actions')
    ->useScript('keepalive')
    ->useScript('form.validate')
    ->useScript('com_alfa.validate.engine')
    ->useStyle('com_alfa.validate');

$combination = $this->studioCombination ?? null;
$itemId = (int) ($this->item->id ?? 0);
// The outcome of the save this window is drawn after, read once by the view; null when it was opened, not saved.
$outcome = $this->studioOutcome;

if (!$combination) : ?>
    <div class="alert alert-warning m-3"><?php echo Text::_('COM_ALFA_COMBINATION_NOT_FOUND'); ?></div>
    <?php return;
endif;

$combinationId = (int) $combination->id;

// The Studio is an iframe with its OWN document, so inject the item base net
// the in-popup adjust preview needs (prices.js reads priceCoef.baseNet), the
// same anchor the grid quick edit uses.
$this->getDocument()->addScriptOptions('com_alfa.combinations.priceCoef', [
    'baseNet' => \Alfa\Component\Alfa\Administrator\Field\AlfapricesField::baseNet($itemId),
]);

// The address the window was opened with: its save comes back to it, so the tab it shows stays.
$formAction = $this::studioUrl(itemId: $itemId, combinationId: $combinationId);

$detailLayout = new FileLayout('combinations.detail', null, ['component' => 'com_alfa', 'client' => 1]);

// The variant's own gallery: the same MediaZone field the item uses, bound
// to the 'combination' origin.
$galleryForm = new Form('com_alfa.combination.gallery.' . $combinationId, ['control' => 'jform']);
$galleryForm->load('<form addfieldprefix="Alfa\Component\Alfa\Administrator\Field">
    <field name="medias" type="MediaZone" multiple="true" types="media,url" hiddenLabel="true" label="COM_ALFA_COMBINATION_GALLERY"/>
</form>');
$galleryForm->bind([
    'medias' => MediaHelper::getMediaData(origin: 'combination', itemIDs: $combinationId),
]);
?>

<!-- Native Joomla toolbar: same chrome as the order-edit popups. -->
<div class="subhead noshadow mb-0">
    <?php echo $this->getDocument()->getToolbar('toolbar')->render(); ?>
</div>

<form action="<?php echo $formAction; ?>" method="post" enctype="multipart/form-data"
      name="adminForm" id="combination-form" class="form-validate form-horizontal studio">


    <?php echo $detailLayout->render([
        'combination' => $combination,
        'descriptors' => $this->combinationOverrideFields,
        'languages' => $this->contentLanguages,
        'escaper' => $this,
        'item' => $this->item,
        'galleryForm' => $galleryForm,
        'shipping' => $this->studioShipments ?? null,
    ]); ?>

    <input type="hidden" name="task" value="">
    <input type="hidden" name="id" value="<?php echo $itemId; ?>">
    <input type="hidden" name="combination_id" value="<?php echo $combinationId; ?>">
    <!-- The variant's price rows as this window rendered them: a save over rows
         changed elsewhere since is refused. -->
    <input type="hidden" name="jform[combinations][<?php echo $combinationId; ?>][price_rows_rendered]"
           value="<?php echo $this->escape(ItemFieldsAdminHelper::priceRowsState(rows: (array) ($combination->price_rows ?? []))); ?>">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>

<script>
// Close button (native toolbar): just tells the parent; nothing is saved.
window.alfaStudioCancel = () => {
  window.parent.postMessage({
    messageType: 'alfa:combination-action',
    shouldClose: true,
    saved: false
  }, window.location.origin);
};

document.addEventListener('DOMContentLoaded', () => {
  // Variant downloads: file bytes ride the same itemdownloads AJAX tasks as
  // the item tab; metadata rides the Studio form save.
  const dl = document.getElementById('combination-downloads');
  if (dl) {
    const token = [...document.querySelectorAll('#combination-form input[type="hidden"]')]
      .find((input) => /^[a-f0-9]{32}$/.test(input.name));
    const send = (task, formData, button) => {
      if (token) { formData.append(token.name, '1'); }
      if (button) { button.disabled = true; }
      fetch('index.php?option=com_alfa&task=itemdownloads.' + task + '&format=json', { method: 'POST', body: formData })
        // The answer whatever its status; one that cannot be read, or none, says so in the site's words.
        .then(Alfa.refusal.read)
        .then((json) => {
          if (json.success) { window.location.reload(); }
          else { Alfa.alert(json.message || Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE')); if (button) { button.disabled = false; } }
        })
        .catch(() => { Alfa.alert(Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE')); if (button) { button.disabled = false; } });
    };
    const uploadBtn = document.getElementById('combo-download-upload');
    uploadBtn.addEventListener('click', () => {
      const file = document.getElementById('combo-download-file');
      if (!file.files.length) { return; }
      const fd = new FormData();
      fd.append('item_id', dl.dataset.itemId);
      fd.append('combination_id', dl.dataset.combinationId);
      fd.append('file', file.files[0]);
      fd.append('title', document.getElementById('combo-download-title').value);
      fd.append('max_downloads', document.getElementById('combo-download-max').value);
      fd.append('days_valid', document.getElementById('combo-download-days').value);
      send('upload', fd, uploadBtn);
    });
    dl.querySelectorAll('tr[data-download-id]').forEach((row) => {
      row.querySelector('[data-action="replace"]').addEventListener('change', function () {
        if (!this.files.length) { return; }
        const fd = new FormData();
        fd.append('id', row.dataset.downloadId);
        fd.append('file', this.files[0]);
        send('replace', fd, null);
      });
      row.querySelector('[data-action="delete"]').addEventListener('click', function () {
        const fd = new FormData();
        fd.append('id', row.dataset.downloadId);
        send('delete', fd, this);
      });
    });
  }


  // One-shot dirty signal: lets the parent warn before prev/next navigation
  // (or any iframe swap) would discard unsaved Studio edits.
  const markDirty = () => {
    window.parent.postMessage({ messageType: 'alfa:combination-dirty' }, window.location.origin);
    document.removeEventListener('change', markDirty, true);
    document.removeEventListener('input', markDirty, true);
  };
  document.addEventListener('change', markDirty, true);
  document.addEventListener('input', markDirty, true);

  // The tab the window shows is the one Joomla's tab set remembers for its address, also when it was opened on a
  // tab by the address's fragment (the previous or next variant opens on the tab the current one showed), which
  // the tab set shows without remembering: an Apply comes back to the same address and shows the same tab.
  customElements.whenDefined('joomla-tab').then(() => {
    const tabset = document.getElementById('combinationStudioTabs');
    const shown = tabset ? tabset.querySelector(':scope > joomla-tab-element[active]') : null;

    if (shown && typeof tabset.saveState === 'function') {
      tabset.saveState(shown.id);
    }
  });

  // Drawn after a save made here: Apply stays in the dialog (the parent only marks itself for a DEFERRED reload),
  // Save & Close closes it too.
  <?php if ($outcome !== null) : ?>
  window.parent.postMessage({
    messageType: 'alfa:combination-action',
    shouldClose: <?php echo $outcome['close'] ? 'true' : 'false'; ?>,
    saved: <?php echo $outcome['saved'] ? 'true' : 'false'; ?>
  }, window.location.origin);
  <?php endif; ?>
});
</script>
