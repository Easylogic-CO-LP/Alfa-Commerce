<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * A cart line's remove button, the one drawing of it: on the cart page and in the cart module. It shows an icon; its
 * name, which a screen reader reads and the pointer shows, says the line's product, and the icon is hidden from
 * screen readers. Each page's script reads data-action="cart-item-remove".
 *
 * @var array $displayData {
 *     name: string  The line's product.
 * }
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$label = htmlspecialchars(Text::sprintf('COM_ALFA_CART_LINE_REMOVE', (string) ($displayData['name'] ?? '')), ENT_QUOTES, 'UTF-8');
?>
<button type="button" class="cart-item-remove" data-action="cart-item-remove" title="<?php echo $label; ?>" aria-label="<?php echo $label; ?>">
    <svg height="20" width="20" viewBox="0 0 32 32" fill="currentColor" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg">
        <path d="m3 7h2v20.48a3.53 3.53 0 0 0 3.52 3.52h15a3.53 3.53 0 0 0 3.48-3.52v-20.48h2a1 1 0 0 0 0-2h-26a1 1 0 0 0 0 2zm22 0v20.48a1.52 1.52 0 0 1 -1.52 1.52h-15a1.52 1.52 0 0 1 -1.48-1.52v-20.48z"/>
        <path d="m12 3h8a1 1 0 0 0 0-2h-8a1 1 0 0 0 0 2z"/>
        <path d="m12.68 25a1 1 0 0 0 1-1v-12a1 1 0 0 0 -2 0v12a1 1 0 0 0 1 1z"/>
        <path d="m19.32 25a1 1 0 0 0 1-1v-12a1 1 0 0 0 -2 0v12a1 1 0 0 0 1 1z"/>
    </svg>
</button>
