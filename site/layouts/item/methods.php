<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The product page's payment methods or shipment methods block: one frame, one method per row (core's drawing of the
 * method, the layout methods.item, then what its plugin adds below it). In the buy form the frame carries its heading; in
 * a text that holds it, a page section's, the section's heading stands for it, and the buy form's place takes nothing
 * (PageSections::settle()). Nothing when no method of the kind is shown on the product, and nothing when the page drew
 * the block already: it is drawn once on a page (PageSections::drawsBlock()).
 *
 * Overridable as html/layouts/com_alfa/item/methods.php.
 *
 * @var array $displayData ['item' => object, 'kind' => 'payment' or 'shipment', 'heading' => bool]
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Alfa\Component\Alfa\Site\Helper\PageSections;
use Alfa\Component\Alfa\Site\Helper\Surface;
use Joomla\CMS\Language\Text;

$item = $displayData['item'] ?? null;
$kind = ($displayData['kind'] ?? '') === 'shipment' ? 'shipment' : 'payment';
$heading = (bool) ($displayData['heading'] ?? true);
$slot = $kind === 'shipment' ? ItemSurface::ShipmentMethods : ItemSurface::PaymentMethods;

if (!\is_object($item) || !Surface::has($item, $slot)) {
    return;
}

// Drawn once on a page: a second print of the whole block, by a text or the buy form, draws nothing.
if (!PageSections::drawsBlock($item, $kind === 'shipment' ? TextTokens::SHIPPING : TextTokens::PAYMENT)) {
    return;
}
?>
<div class="item-methods item-<?php echo $kind; ?>-methods">
    <?php if ($heading) : ?>
    <span class="item-methods-title item-<?php echo $kind; ?>-method-title"><?php echo htmlspecialchars(Text::_($kind === 'shipment' ? 'COM_ALFA_ITEM_SHIPMENT_METHODS' : 'COM_ALFA_ITEM_PAYMENT_METHODS'), ENT_QUOTES, 'UTF-8'); ?></span>
    <?php endif; ?>

    <div class="item-methods-inner item-<?php echo $kind; ?>-method-inner">
        <?php echo Surface::render($item, $slot); ?>
    </div>
</div>
