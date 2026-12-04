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
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$wa = $this->document->getWebAssetManager();
$wa->useScript('keepalive')
    ->useScript('form.validate')
    ->useScript('com_alfa.validate.engine')
    ->useStyle('com_alfa.validate');

// The title's input in the shop's default language: the key is made from it while the key is empty.
$defaultTitleInputId = 'jform_title_' . MultilingualHelper::getDefaultLanguageTag();
?>

<script>
document.addEventListener('DOMContentLoaded', () => {
  // The key is made from the default-language title while the key box is empty and nobody typed in it; the save
  // makes it from the title when it is empty and keeps it unique, so this only shows what the key will be.
  const titleInput = document.getElementById('<?php echo $this->escape($defaultTitleInputId); ?>');
  const keyInput = document.getElementById('jform_section_key');

  if (!titleInput || !keyInput) {
    return;
  }

  let auto = keyInput.value.trim() === '';

  const slugify = (value) => value
    .toString().toLowerCase().trim()
    .normalize('NFD').replace(/\p{M}/gu, '')
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '');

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

    <?php // The title alone on top; the key, a name for the list only, is with the publishing options. ?>
    <div class="row form-vertical mb-3">
        <div class="col-12 col-md-8">
            <?php echo $this->form->renderField('title'); ?>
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
                    <?php echo $this->form->renderField('section_key'); ?>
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
      // over it, and its product and visitor are posted by its script, never by a save. ?>
<?php echo LayoutHelper::render('pagesection.try', [
    'popup' => SectiontrialField::POPUP,
    'fields' => $this->form->renderField('trial_item') . $this->form->renderField('trial_visitor'),
], null, ['component' => 'com_alfa', 'client' => 1]); ?>
