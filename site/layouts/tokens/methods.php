<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The methods of an {apayment} or {ashipping} variable in a text, as it asks for them:
 *
 *   no show=      the block of the methods, one method per row: on a product's page the buy box's own block (the
 *                 parts the methods' plugins draw included), elsewhere each method as Alfa Commerce draws it (its
 *                 picture, its name, its description: the layout methods.item); one method's row for {apayment 2}
 *   show=label    their names, joined, inline; with image=yes each name after its picture
 *   show=content  their descriptions, the text the shop wrote in each method
 *   show=image    their pictures, the one the shop set for each method (nothing for a method without one)
 *
 * Drawn only when a method applies: with none, the variable prints nothing.
 *
 * Overridable as html/layouts/com_alfa/tokens/methods.php.
 *
 * @var array{kind: string, methodId: int, methods: list<object>, show: string, image: bool, box: string} $displayData
 *      kind      payment or shipment.
 *      methodId  The method the variable names, 0 for all.
 *      methods   The methods that apply, in the shop's order (id, name, description, image); never empty.
 *      show      label, content, image or '' (the block).
 *      image     With show=label, whether each name follows its picture (image=yes).
 *      box       The product page's own block of every method, HTML; '' elsewhere and for one method.
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Helper\Layout;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductMethods;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$kind = $displayData['kind'] === 'shipment' ? 'shipment' : 'payment';
$methods = $displayData['methods'];

// The method's own values set in the administration, through core's helpers: its picture is the layout methods.image,
// as in core's row of a method.
$picture = static fn (object $method): string => trim(Layout::render('methods.image', ['image' => $method->image ?? null]));

if ($displayData['show'] === 'label') {
    $withPicture = !empty($displayData['image']);
    echo '<span class="amethods-names">' . implode(', ', array_map(static fn (object $method): string => ($withPicture ? $picture($method) : '') . $esc((string) ($method->name ?? '')), $methods)) . '</span>';

    return;
}

if ($displayData['show'] === 'image') {
    $pictures = implode('', array_map($picture, $methods));

    if ($pictures !== '') {
        echo '<span class="amethods-images">' . $pictures . '</span>';
    }

    return;
}

if ($displayData['show'] === 'content') {
    foreach ($methods as $method) {
        $description = ProductMethods::descriptionHtml($method);

        if ($description !== '') {
            echo '<span class="amethods-description">' . $description . '</span>';
        }
    }

    return;
}

if ($displayData['box'] !== '') {
    echo $displayData['box'];

    return;
}
?>
<div class="item-methods item-<?php echo $kind; ?>-methods">
    <div class="item-methods-inner item-<?php echo $kind; ?>-method-inner">
        <?php foreach ($methods as $method) : ?>
            <?php echo Layout::render('methods.item', ['method' => $method, 'image' => $method->image ?? null]); ?>
        <?php endforeach; ?>
    </div>
</div>
