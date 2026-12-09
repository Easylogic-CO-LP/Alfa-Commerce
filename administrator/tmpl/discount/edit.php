<?php
/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use \Joomla\CMS\HTML\HTMLHelper;
use \Joomla\CMS\Factory;
use \Joomla\CMS\Uri\Uri;
use \Joomla\CMS\Router\Route;
use \Joomla\CMS\Language\Text;
use \Joomla\CMS\Layout\LayoutHelper;
use \Joomla\CMS\Session\Session;

$wa = $this->document->getWebAssetManager();
$wa->useScript('keepalive')
	->useScript('form.validate')
	->useScript('com_alfa.validate.engine')
	->useStyle('com_alfa.validate')
	// A product row's variant cell follows the product picked in the row.
	->useScript('com_alfa.admin.discount-variants');

?>

<form
	action="<?php echo Route::_('index.php?option=com_alfa&layout=edit&id=' . (int) $this->item->id); ?>"
	method="post" enctype="multipart/form-data" name="adminForm" id="discount-form" class="form-validate form-horizontal">


    <div class="row title-alias form-vertical mb-3">
        <div class="col-12 col-md-6">
            <?php echo $this->form->renderField('name'); ?>
        </div>
        <div class="col-12 col-md-6">
            <?php echo $this->form->renderField('name_customer'); ?>
        </div>
    </div>

    <?php echo HTMLHelper::_('uitab.startTabSet', 'myTab', array('active' => 'discount')); ?>
    <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'discount', Text::_('COM_ALFA_TAB_DISCOUNT', true)); ?>

    <div class="row">
        <div class="col-lg-9">
            <fieldset class="adminform">
                <?php echo $this->form->renderField('value'); ?>
                <?php echo $this->form->renderField('is_amount'); ?>

                <?php echo $this->form->renderField('apply_before_tax'); ?>
                <?php echo $this->form->renderField('behavior'); ?>

                <?php echo $this->form->renderField('publish_up'); ?>
                <?php echo $this->form->renderField('publish_down'); ?>

                <?php echo $this->form->renderField('filterable'); ?>
            </fieldset>

            <?php // What the rule applies to: each kind with its exception right under it (an exception always wins),
            // then the parts without one, then the new products. ?>
            <fieldset class="adminform">
                <legend><?php echo Text::_('COM_ALFA_DISCOUNT_FS_APPLIES_TO'); ?></legend>
                <?php echo $this->form->renderField('categories'); ?>
                <?php echo $this->form->renderField('excluded_categories'); ?>
                <?php echo $this->form->renderField('items'); ?>
                <?php echo $this->form->renderField('excluded_items'); ?>
                <?php echo $this->form->renderField('manufacturers'); ?>
                <?php echo $this->form->renderField('places'); ?>
                <?php echo $this->form->renderField('usergroups'); ?>
                <?php echo $this->form->renderField('users'); ?>
                <?php echo $this->form->renderField('new_products'); ?>
                <?php echo $this->form->renderField('new_days'); ?>
            </fieldset>
        </div>
        <div class="col-lg-3">
            <fieldset class="adminform">
                <?php echo $this->form->renderField('state'); ?>
                <?php echo $this->form->renderField('id'); ?>
                <?php echo $this->form->renderField('created_by'); ?>
                <?php echo $this->form->renderField('modified'); ?>
                <?php echo $this->form->renderField('modified_by'); ?>
            </fieldset>
            <?php // The saved rule's reach check, done when asked from the toolbar's Reach menu: the rules it stacks with, the products its scope leaves out. ?>
            <?php if ($this->reachOf > 0) : ?>
                <?php echo LayoutHelper::render('discount.reach', ['id' => $this->reachOf, 'stored' => $this->reachStored, 'url' => Route::_('index.php?option=com_alfa&task=discount.reach', false), 'token' => Session::getFormToken()], null, ['component' => 'com_alfa', 'client' => 1]); ?>
            <?php endif; ?>
        </div>
    </div>

	<?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'advanced', Text::_('COM_ALFA_TAB_DISCOUNT_ADVANCED', true)); ?>

    <div class="row">
        <div class="col-lg-9">
            <fieldset class="adminform">
                <legend><?php echo Text::_('COM_ALFA_DISCOUNT_TAG_FS_CARD'); ?></legend>
                <?php echo $this->form->renderField('tag_list_slot'); ?>
            </fieldset>

            <fieldset class="adminform">
                <legend><?php echo Text::_('COM_ALFA_DISCOUNT_TAG_FS_PAGE'); ?></legend>
                <?php echo $this->form->renderField('tag_item_slot'); ?>
            </fieldset>

            <fieldset class="adminform">
                <legend><?php echo Text::_('COM_ALFA_DISCOUNT_TAG_FS_APPEARANCE'); ?></legend>
                <?php echo $this->form->renderField('tag_bg'); ?>
                <?php echo $this->form->renderField('tag_color'); ?>
                <?php echo $this->form->renderField('tag_class'); ?>
                <?php echo $this->form->renderField('tag_corner'); ?>
            </fieldset>
        </div>
    </div>

	<?php echo HTMLHelper::_('uitab.endTab'); ?><?php
// CONTRIBUTED TABS. A plugin that loads a named <fieldset> into this form through
// onAlfaAdminForm gets it rendered here as its own tab, same rule as every Alfa edit
// screen: a contributed named fieldset is a new tab. This template renders no named
// fieldsets of its own (the form XML's single fieldset is unnamed), so $ownFieldsets
// stays empty.
$ownFieldsets = [];
foreach ($this->form->getFieldsets() as $fieldset) {
    if (in_array($fieldset->name, $ownFieldsets, true)) {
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
<?php
// Try on a product, opened by the Reach menu of a saved rule: drawn after the form, so the product's own picker opens
// over it and nothing of it is posted with the rule.
if ($this->tryOn) {
    $wa->useScript('com_alfa.discount-trial');
    Text::script('COM_ALFA_DISCOUNT_TRIAL_FAILED');
    echo LayoutHelper::render('discount.try', [
        'popup' => $this::TRIAL_POPUP,
        'fields' => $this->form->renderField('trial_item') . $this->form->renderField('trial_visitor') . $this->form->renderField('trial_language'),
        'id' => (int) $this->item->id,
        'address' => Route::_('index.php?option=com_alfa&task=discount.trial', false),
        'token' => Session::getFormToken(),
    ], null, ['component' => 'com_alfa', 'client' => 1]);
}
?>
