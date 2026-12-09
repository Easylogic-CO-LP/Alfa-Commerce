<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * Cart region: quantity controls (- [input name="quantity"] +). An auxiliary
 * surface rendered inside the MAIN (cart.add). Always emits the data-action /
 * data-step / min / max / name="quantity" the add-to-cart + quantity JS read.
 *
 * The stepper itself is cart.stepper, the one drawing of it, shared with the
 * cart lines of the cart page and of a cart module.
 *
 * The figures are the cart's own, in whole units, under the displayed unit's
 * quantity rules (the active combination's where it sets them): the smallest
 * sale, its increment and the largest sale within the maximum, so every figure
 * the stepper reaches is a quantity the cart keeps unchanged. Stock is not
 * consulted: the line the cart keeps is still no more than the shelf supplies.
 * The raw rule values are never rendered.
 *
 * @var object $displayData The item, as the model resolved it (its quantity
 *                          rules, combinations and displayed variant).
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Cart\CartQuantityPolicy;
use Alfa\Component\Alfa\Site\Helper\Layout;

$item = $displayData;

$activeId = $item->variant->activeCombination->id ?? null;
$bounds   = CartQuantityPolicy::bounds(
    item: $item,
    combinationId: $activeId !== null ? (int) $activeId : null,
);

$minimum = $bounds['minimum'] ?? 1;
$maximum = $bounds['maximum'] ?? '';
?>

<?php echo Layout::render('cart.stepper', [
    'line' => false,
    // A listing shows a stepper on each card: each names its product.
    'name' => (string) ($item->name ?? ''),
    'value' => $minimum,
    'min' => $minimum,
    'max' => $maximum,
    'step' => $bounds['increment'],
]); ?>
