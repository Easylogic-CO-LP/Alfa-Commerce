<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\StockWindow;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/**
 * The items list's stock window: a product's stock changed without opening the product, in the shared action frame the
 * list opens it in (actions.js). On top the product's own stock in the item form's own stock field (its figure at each
 * location on a shop with several; for a product with variants, the total of theirs), below it its variants
 * (stock_variants.php). Save posts to item.applyStock and Save & Close to item.saveStock, which write through the item
 * save and the stock ledger and come back here; the list's Stock and Available cells of the product are then sent to
 * the list behind the window, which closes after it when Save & Close asked it (item-window.js).
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Item\HtmlView $this
 */
$window = $this->stockWindow;

$this->getDocument()->getWebAssetManager()
    ->useStyle('com_alfa.admin')
    ->useScript('keepalive')
    ->useScript('form.validate')
    ->useScript('com_alfa.admin.item-window');
?>
<?php if (!$window->exists) : ?>
    <div class="alert alert-warning"><?php echo Text::_('COM_ALFA_STOCK_WINDOW_MISSING'); ?></div>
    <?php return; ?>
<?php endif; ?>

<?php foreach ($this->stockCells as $cellName => $cellMarkup) : ?>
    <?php // The product's cells as the list draws them now, for the list behind the window. ?>
    <template data-item-window-cell="<?php echo $this->escape($cellName); ?>" data-id="<?php echo $window->itemId; ?>"><?php echo $cellMarkup; ?></template>
<?php endforeach; ?>

<?php if ($this->windowCloses) : ?>
    <span data-item-window-done hidden></span>
<?php endif; ?>

<form action="<?php echo Route::_('index.php?option=com_alfa&view=item&layout=stock&id=' . $window->itemId); ?>"
      method="post" name="adminForm" id="adminForm" class="form-validate stock-window">

    <?php if ($window->heldBy > 0) : ?>
        <div class="alert alert-warning">
            <?php echo Text::_('COM_ALFA_INLINE_LOCKED'); ?>.
            <?php echo $this->escape(Text::sprintf(
                'COM_ALFA_STOCK_WINDOW_HELD',
                $window->heldByName,
                $window->heldSince !== '' ? HTMLHelper::_('date', $window->heldSince, Text::_('DATE_FORMAT_LC2')) : '',
            )); ?>
        </div>
    <?php endif; ?>

    <?php // Read only while another user holds the product: every control below is disabled with the fieldset. ?>
    <fieldset class="stock-window-body"<?php echo $window->editable() ? '' : ' disabled'; ?>>
        <fieldset id="fieldset-stockdata" class="options-form">
            <legend><?php echo Text::_('COM_ALFA_FORM_LBL_ITEM_STOCK'); ?></legend>
            <?php echo $this->form->renderField('stock'); ?>
        </fieldset>

        <?php if ($window->variants !== StockWindow::VARIANTS_NONE) : ?>
            <?php echo $this->loadTemplate('variants'); ?>
        <?php endif; ?>
    </fieldset>

    <input type="hidden" name="task" value="">
    <input type="hidden" name="id" value="<?php echo $window->itemId; ?>">
    <?php // The state the product's stock was read in: a save over stock that moved since is refused. ?>
    <input type="hidden" name="stock_state" value="<?php echo $this->escape($window->stockState); ?>">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
