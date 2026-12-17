<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * A payment or shipping method in the product page's methods block, drawn by core in the order every method
 * keeps: its image when the shop set one, its title, the description the shop wrote. Drawn for every method of the
 * block: what the method's plugin adds (the PaymentMethods or ShipmentMethods place of its item view event) follows
 * it, below it, and never takes its place. Pure markup.
 *
 * @var array $displayData ['method' => object (id, name, description), 'image' => object|null]
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Helper\Layout;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductMethods;

$method = $displayData['method'] ?? null;

if (!\is_object($method)) {
    return;
}

$title = (string) ($method->name ?? '');
// The description as every place prints it beside the title: escaped, its line breaks kept.
$description = ProductMethods::descriptionHtml($method);
?>
<div class="method-item">
    <span class="method-item-title"><?php echo Layout::render('methods.image', ['image' => $displayData['image'] ?? null]); ?><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></span>
    <?php if ($description !== '') : ?>
    <p class="method-item-description"><?php echo $description; ?></p>
    <?php endif; ?>
</div>
