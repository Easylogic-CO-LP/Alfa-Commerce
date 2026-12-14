<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\PriceWindow;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

/**
 * The items list's price window: a product's prices changed without opening the product, in the shared action frame
 * the list opens it in (actions.js). On top the product's own price rows in the item form's own field, below them its
 * variants (prices_variants.php). Save posts to item.applyPrices and Save & Close to item.savePrices, which write
 * through the item save and come back here; the list's figure of the product is then sent to the list behind the window,
 * which closes after it when Save & Close asked it (item-window.js).
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Item\HtmlView $this
 */
$window = $this->priceWindow;

$this->getDocument()->getWebAssetManager()
    ->useStyle('com_alfa.admin')
    ->useScript('keepalive')
    ->useScript('form.validate')
    ->useScript('com_alfa.validate.engine')
    ->useStyle('com_alfa.validate')
    ->useScript('com_alfa.admin.item-window');
?>
<?php if (!$window->exists) : ?>
    <div class="alert alert-warning"><?php echo Text::_('COM_ALFA_PRICE_WINDOW_MISSING'); ?></div>
    <?php return; ?>
<?php endif; ?>

<?php if ($this->priceFigure !== null) : ?>
    <?php // The product's price as the list shows it now, for the list behind the window. ?>
    <template data-item-window-cell="price" data-id="<?php echo $window->itemId; ?>"><?php echo LayoutHelper::render('prices.figure', [
        'id'     => $window->itemId,
        'figure' => $this->priceFigure,
        'name'   => $window->name,
        'url'    => Route::_('index.php?option=com_alfa&view=item&layout=prices&id=' . $window->itemId, false),
    ], null, ['component' => 'com_alfa', 'client' => 1]); ?></template>
<?php endif; ?>

<?php if ($this->windowCloses) : ?>
    <span data-item-window-done hidden></span>
<?php endif; ?>

<form action="<?php echo Route::_('index.php?option=com_alfa&view=item&layout=prices&id=' . $window->itemId); ?>"
      method="post" name="adminForm" id="adminForm" class="form-validate price-window">

    <?php if ($window->heldBy > 0) : ?>
        <div class="alert alert-warning">
            <?php echo Text::_('COM_ALFA_INLINE_LOCKED'); ?>.
            <?php echo $this->escape(Text::sprintf(
                'COM_ALFA_PRICE_WINDOW_HELD',
                $window->heldByName,
                $window->heldSince !== '' ? HTMLHelper::_('date', $window->heldSince, Text::_('DATE_FORMAT_LC2')) : '',
            )); ?>
        </div>
    <?php endif; ?>

    <?php // Read only while another user holds the product: every control below is disabled with the fieldset. ?>
    <fieldset class="price-window-body"<?php echo $window->editable() ? '' : ' disabled'; ?>>
        <fieldset id="fieldset-pricedata" class="options-form">
            <legend><?php echo Text::_('COM_ALFA_FORM_FIELDSET_PRICE'); ?></legend>
            <?php echo $this->form->renderField('prices'); ?>
        </fieldset>

        <?php if ($window->variants !== PriceWindow::VARIANTS_NONE) : ?>
            <?php echo $this->loadTemplate('variants'); ?>
        <?php endif; ?>
    </fieldset>

    <input type="hidden" name="task" value="">
    <input type="hidden" name="id" value="<?php echo $window->itemId; ?>">
    <?php // The state the product's own prices were read in: a save over prices changed elsewhere since is refused. ?>
    <input type="hidden" name="prices_state" value="<?php echo $this->escape($window->pricesState); ?>">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
