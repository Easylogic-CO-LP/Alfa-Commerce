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

// A reading, not the cart. The layouts each method asked for come with it,
// looked up by method id rather than hung on the method object.
$snapshot = !empty($displayData) ? $displayData : $this->snapshot;
$payments = $snapshot->offers->payments;
$shipmentChosen = $snapshot->offers->selectedShipmentId > 0;

// Nothing offered. The shipping method is the reason only when a payment
// method would be offered without it: with one chosen, none is allowed with
// it; with one offered and none chosen yet, only payment methods tied to a
// shipping method exist and the choice comes first; with none offered
// because a carrier waits for a fact, the list names the same fact.
// Otherwise the list asks for the delivery country when its methods are
// limited to places and no address is given yet (the shipping list's own
// rule, CartMethods::needs()); else the products, the customer or the
// destination leave nothing, said plainly, and the sentences below name the
// products when they are the reason.
$byShipping = $snapshot->offers->paymentsIgnoringShipping !== [];
$emptyKey = match (true) {
    !$byShipping && $snapshot->offers->needsKey('payment') !== '' => $snapshot->offers->needsKey('payment'),
    !$byShipping                                   => 'COM_ALFA_CART_NO_PAYMENT_AVAILABLE',
    $shipmentChosen                                => 'COM_ALFA_CART_NO_PAYMENT_FOR_SHIPMENT',
    $snapshot->offers->shipments !== []            => 'COM_ALFA_CART_PAYMENT_CHOOSE_SHIPMENT_FIRST',
    $snapshot->offers->needsKey('shipment') !== '' => $snapshot->offers->needsKey('shipment'),
    default                                        => 'COM_ALFA_CART_NO_PAYMENT_AVAILABLE',
};
?>

<div class="cart-methods" data-cart-payments role="radiogroup" aria-labelledby="cart-payment-heading">

	<?php foreach ($snapshot->offers->notices('payment') as $notice) : ?>
        <p class="cart-methods-notice" role="status"><?php echo htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p>
	<?php endforeach; ?>

	<?php if ($payments === []) : ?>
        <p class="cart-methods-empty"><?php echo Text::_($emptyKey); ?></p>
		<?php // The products whose own payment lists leave no method for this cart, when they are the reason. ?>
		<?php if ($snapshot->offers->notSharedFor('payment') !== '') : ?>
        <p class="cart-methods-empty"><?php echo htmlspecialchars($snapshot->offers->notSharedFor('payment'), ENT_QUOTES, 'UTF-8'); ?></p>
		<?php endif; ?>
	<?php endif; ?>

	<?php

	foreach ($payments as $payment):

		$checked = $snapshot->offers->selectedPaymentId === (int) $payment->id ? 'checked' : '';
		$view = $snapshot->offers->viewFor('payment', (int) $payment->id);
		// Each method in the order every method keeps: its radio, then in its label the image the shop set (none
		// drawn without one) and its title, then the description the shop wrote, then what its plugin adds. The row
		// is a grid (cart.css .cart-method): the radio in its own column, everything after it under the title.
		$image = Layout::render('methods.image', ['image' => $snapshot->offers->imageFor('payment', (int) $payment->id)]);
		// The fee the method adds to the order, before it is chosen: the same figure the totals carry once it is.
		$fee = $snapshot->offers->feeFor((int) $payment->id);
		?>
        <div class="cart-method">
            <input
                    type="radio"
                    required
                    id="payment_method_<?php echo $payment->id; ?>"
                    name="payment_method"
                    value="<?php echo $payment->id; ?>"
				<?php echo $checked; ?>
				<?php // Its plugin turned the Place Order button off (the cart view event's disablePlaceOrder()): off while this one is chosen. ?>
				<?php echo $view?->disablesPlaceOrder ? 'data-cart-place-order-off' : ''; ?>
            >

            <label for="payment_method_<?php echo $payment->id; ?>">
				<?php echo $image . htmlspecialchars($payment->name, ENT_QUOTES, 'UTF-8'); ?>
				<?php if ($fee !== null) : ?><span class="cart-method-fee"><?php echo htmlspecialchars(Text::sprintf('COM_ALFA_CART_PAYMENT_FEE', $fee->format()), ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
            </label>

            <?php $description = ProductMethods::descriptionHtml($payment); ?>
            <?php if ($description !== '') : ?><p class="cart-method-desc"><?php echo $description; ?></p><?php endif; ?>

			<?php if ($view !== null) : ?>
				<?php echo Layout::render($view->layout, $view->layoutData, $view->pluginType, $view->pluginName); ?>
			<?php endif; ?>

        </div>
	<?php endforeach ?>

	<?php // The methods the cart's goods keep off the list, and the products they cannot pay for. ?>
	<?php foreach ($snapshot->offers->refusalsFor('payment') as $refusal) : ?>
        <p class="cart-methods-refused"><?php echo htmlspecialchars($refusal, ENT_QUOTES, 'UTF-8'); ?></p>
	<?php endforeach; ?>

</div>
