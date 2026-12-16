<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Helper\Layout;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductMethods;
use Joomla\CMS\Language\Text;

// A reading, not the cart. The layouts each carrier asked for come with it,
// looked up by method id rather than hung on the method object.
$snapshot  = !empty($displayData) ? $displayData : $this->snapshot;
$shipments = $snapshot->offers->shipments;
?>
<div class="cart-methods" data-cart-shipments role="radiogroup" aria-labelledby="cart-shipment-heading">

	<?php foreach ($snapshot->offers->notices('shipment') as $notice) : ?>
        <p class="cart-methods-notice" role="status"><?php echo htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p>
	<?php endforeach; ?>

	<?php if ($shipments === []) : ?>
		<?php // What the checkout still needs, when the list waits for it (CartMethods::needs()). ?>
        <p class="cart-methods-empty"><?php echo Text::_($snapshot->offers->needsKey('shipment') ?: 'COM_ALFA_CART_NO_SHIPMENT_AVAILABLE'); ?></p>
		<?php // The products whose own shipping lists leave no method for this cart, when they are the reason. ?>
		<?php if ($snapshot->offers->notSharedFor('shipment') !== '') : ?>
        <p class="cart-methods-empty"><?php echo htmlspecialchars($snapshot->offers->notSharedFor('shipment'), ENT_QUOTES, 'UTF-8'); ?></p>
		<?php endif; ?>
	<?php endif; ?>

	<?php
	foreach ($shipments as $shipment):
		$checked = $snapshot->offers->selectedShipmentId === (int) $shipment->id ? 'checked' : '';
		$view = $snapshot->offers->viewFor('shipment', (int) $shipment->id);
		// Each method in the order every method keeps: its radio, then in its label the image the shop set (none
		// drawn without one) and its title, then the description the shop wrote, then what its plugin adds. The row
		// is a grid (cart.css .cart-method): the radio in its own column, everything after it under the title.
		$image = Layout::render('methods.image', ['image' => $snapshot->offers->imageFor('shipment', (int) $shipment->id)]);
		?>
        <div class="cart-method">
            <input
                    type="radio"
                    required
                    id="shipment_method_<?php echo $shipment->id; ?>"
                    name="shipment_method"
                    value="<?php echo $shipment->id; ?>"
				<?php echo $checked; ?>
            >

            <label for="shipment_method_<?php echo $shipment->id; ?>">
				<?php echo $image . htmlspecialchars($shipment->name, ENT_QUOTES, 'UTF-8'); ?>
            </label>

            <?php $description = ProductMethods::descriptionHtml($shipment); ?>
            <?php if ($description !== '') : ?><p class="cart-method-desc"><?php echo $description; ?></p><?php endif; ?>

			<?php if ($view !== null) : ?>
				<?php echo Layout::render($view->layout, $view->layoutData, $view->pluginType, $view->pluginName); ?>
			<?php endif; ?>

        </div>
	<?php endforeach ?>

	<?php // The methods the cart's goods keep off the list, and the products they do not deliver. ?>
	<?php foreach ($snapshot->offers->refusalsFor('shipment') as $refusal) : ?>
        <p class="cart-methods-refused"><?php echo htmlspecialchars($refusal, ENT_QUOTES, 'UTF-8'); ?></p>
	<?php endforeach; ?>

</div>
