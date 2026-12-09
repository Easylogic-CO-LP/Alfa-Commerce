<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Field\SectiontrialField;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionVariables;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$wa = $this->document->getWebAssetManager();
$wa->useScript('keepalive')
    ->useScript('form.validate')
    ->useScript('com_alfa.validate.engine')
    ->useStyle('com_alfa.validate');

// The title's star follows its main-language box: shown while the box is required, gone while the text there is one
// variable alone (the script below lifts the requirement).
$wa->addInlineStyle('[data-section-title]:has(input[data-ml-default]:not([required])) .control-label .star { display: none; }');

// The title's input and the editor in the shop's default language: the key is made from that title while the key is
// empty, and the title is required there unless that text is one variable alone.
$defaultTag = MultilingualHelper::getDefaultLanguageTag();
$defaultTitleInputId = 'jform_title_' . $defaultTag;
$titleRule = [
    'body' => 'jform_body_' . $defaultTag,
    'alone' => SectionVariables::aloneSource(),
    'required' => Text::_('COM_ALFA_FORM_HINT_PAGESECTION_TITLE_REQUIRED'),
    'fromVariable' => Text::_('COM_ALFA_FORM_HINT_PAGESECTION_TITLE_FROM_VARIABLE'),
];
?>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const titleInput = document.getElementById('<?php echo $this->escape($defaultTitleInputId); ?>');
  const keyInput = document.getElementById('jform_section_key');

  if (!titleInput) {
    return;
  }

  // The title is required in the main language unless the text there is one variable alone ({ashipping}, {afield 3}),
  // which titles the section by its own name: the box's required mark (the browser's check on Save, and the star by
  // the style above) and its placeholder follow that text, read again on the editor's change event. The save asks the
  // same rule (PagesectionModel::save()) and has the last word.
  const rule = <?php echo json_encode($titleRule, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
  const alone = new RegExp(rule.alone, 'i');
  const bodyArea = document.getElementById(rule.body);

  const recheck = (html) => {
    const optional = alone.test(html);

    titleInput.required = !optional;
    titleInput.classList.toggle('required', !optional);
    titleInput.placeholder = optional ? rule.fromVariable : rule.required;

    // A box marked by a Save tried while it was required is cleared: Joomla's validator's mark and the component's
    // validation, which reads the box again on its field-change event.
    if (optional && titleInput.classList.contains('invalid')) {
      if (document.formvalidator) {
        document.formvalidator.removeMarking(titleInput);
      }

      titleInput.dispatchEvent(new CustomEvent('alfa:field-change', { bubbles: true }));
    }
  };

  // What the main language's editor holds now: through Joomla's editor API, else its textarea.
  const read = () => {
    const editor = window.Joomla && Joomla.editors && Joomla.editors.instances[rule.body];

    try {
      return editor ? editor.getValue() : (bodyArea ? bodyArea.value : '');
    } catch (error) {
      return bodyArea ? bodyArea.value : '';
    }
  };

  recheck(bodyArea ? bodyArea.value : '');

  // TinyMCE (Joomla's default editor): its change and input events on the main language's editor, made now or later.
  if (window.tinymce) {
    const watch = (editor) => {
      if (editor && editor.id === rule.body) {
        editor.on('change input', () => recheck(editor.getContent()));
      }
    };

    window.tinymce.get().forEach(watch);
    window.tinymce.on('AddEditor', (event) => watch(event.editor));
  }

  // Any other editor writes its textarea (the None editor as you type).
  if (bodyArea) {
    ['change', 'input'].forEach((type) => bodyArea.addEventListener(type, () => recheck(read())));
  }

  // The key is made from the default-language title while the key box is empty and nobody typed in it; the save
  // makes it from the title when it is empty and keeps it unique, so this only shows what the key will be. Digits
  // alone name a section by its number in a text's code, {asection 164}, so a title of digits alone, 2026, gives the
  // key section-2026, as the save makes it (PageSectionRecords::key()).
  if (!keyInput) {
    return;
  }

  let auto = keyInput.value.trim() === '';

  const slugify = (value) => value
    .toString().toLowerCase().trim()
    .normalize('NFD').replace(/\p{M}/gu, '')
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .replace(/^(\d+)$/, '<?php echo PageSectionRecords::NUMBER_KEY_PREFIX; ?>$1');

  keyInput.addEventListener('input', () => {
    auto = keyInput.value.trim() === '';
  });

  titleInput.addEventListener('input', () => {
    if (auto) {
      keyInput.value = slugify(titleInput.value);
    }
  });
});
</script>

<form action="<?php echo Route::_('index.php?option=com_alfa&layout=edit&id=' . (int) $this->item->id); ?>"
      method="post" enctype="multipart/form-data" name="adminForm" id="pagesection-form" class="form-validate form-horizontal">

    <?php // On top, as an article's Title and Alias: the title, and the key beside it, made from the title while it is
          // empty. ?>
    <div class="row title-alias form-vertical mb-3">
        <div class="col-12 col-md-8" data-section-title>
            <?php echo $this->form->renderField('title'); ?>
        </div>
        <div class="col-12 col-md-4">
            <?php echo $this->form->renderField('section_key'); ?>
        </div>
    </div>

    <?php echo HTMLHelper::_('uitab.startTabSet', 'myTab', ['active' => 'pagesection', 'recall' => true, 'breakpoint' => 768]); ?>
    <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'pagesection', Text::_('COM_ALFA_TAB_PAGESECTION', true)); ?>
    <div class="row">
        <div class="col-lg-9">
            <?php // Where the page shows it, with what the product pages would leave out of it, then which products show
                  // it, with how many that is. ?>
            <fieldset class="adminform">
                <?php echo $this->form->renderField('placement'); ?>
                <?php echo $this->form->renderField('manual_note'); ?>
                <?php echo $this->form->renderField('record_note'); ?>
                <?php echo $this->form->getInput('checks'); ?>
                <?php echo $this->form->renderField('categories'); ?>
                <?php echo $this->form->renderField('with_subcategories'); ?>
                <?php echo $this->form->renderField('excluded_categories'); ?>
                <?php echo $this->form->renderField('reach'); ?>
            </fieldset>
        </div>
        <div class="col-lg-3">
            <?php // Beside them, as a module's status and access are: whether it is published and who sees it. ?>
            <?php echo $this->form->renderField('state'); ?>
            <?php echo $this->form->renderField('access'); ?>
        </div>
    </div>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'content', Text::_('COM_ALFA_TAB_PAGESECTION_CONTENT', true)); ?>
    <?php // The text across the tab: Try on a product above the editor, then the editor with its language tabs and the
          // Variables panel beside it. ?>
    <?php echo $this->form->getInput('trial'); ?>
    <div class="row">
        <div class="col-xl-8">
            <?php echo $this->form->renderField('body'); ?>
        </div>
        <div class="col-xl-4">
            <?php echo $this->form->getInput('variables'); ?>
        </div>
    </div>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'publishing', Text::_('JGLOBAL_FIELDSET_PUBLISHING')); ?>
    <div class="row">
        <div class="col-12">
            <fieldset id="fieldset-publishingdata" class="options-form">
                <legend><?php echo Text::_('JGLOBAL_FIELDSET_PUBLISHING'); ?></legend>
                <div>
                    <?php echo $this->form->renderField('publish_up'); ?>
                    <?php echo $this->form->renderField('publish_down'); ?>
                    <?php echo $this->form->renderField('created_by'); ?>
                    <?php echo $this->form->renderField('modified_by'); ?>
                    <?php echo $this->form->renderField('modified'); ?>
                    <?php echo $this->form->renderField('id'); ?>
                </div>
            </fieldset>
        </div>
    </div>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php
    // CONTRIBUTED TABS. A plugin that loads a named <fieldset> into this form through onAlfaAdminForm gets it rendered
    // here as its own tab, the rule of every Alfa edit screen. This template renders no named fieldsets of its own.
    foreach ($this->form->getFieldsets() as $fieldset) {
        if ($fieldset->name === '' || $fieldset->name === null) {
            continue;
        }

        $fieldsetLabel = !empty($fieldset->label)
            ? Text::_($fieldset->label)
            : ucwords(str_replace('_', ' ', $fieldset->name));

        echo HTMLHelper::_('uitab.addTab', 'myTab', 'plg-' . $fieldset->name, $fieldsetLabel);
        echo '<div class="row"><div class="col-12"><fieldset class="options-form"><legend>'
            . $fieldsetLabel . '</legend><div>'
            . $this->form->renderFieldset($fieldset->name)
            . '</div></fieldset></div></div>';
        echo HTMLHelper::_('uitab.endTab');
    }
    ?>
    <?php echo HTMLHelper::_('uitab.endTabSet'); ?>

    <?php echo $this->form->renderControlFields(); ?>
    <?php echo LayoutHelper::render('form.return', [], null, ['component' => 'com_alfa', 'client' => 1]); ?>
</form>

<?php // Try on a product's popup, after the form as the order status e-mail's Preview is: the product's picker opens
      // over it, and its product, visitor and language (no list on a shop of one language) are posted by its script,
      // never by a save. ?>
<?php echo LayoutHelper::render('pagesection.try', [
    'popup' => SectiontrialField::POPUP,
    'fields' => $this->form->renderField('trial_item') . $this->form->renderField('trial_visitor') . $this->form->renderField('trial_language'),
], null, ['component' => 'com_alfa', 'client' => 1]); ?>
