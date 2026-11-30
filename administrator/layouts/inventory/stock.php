<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * The Stock cell of the items list that opens the product's stock window: for a product with variants, the total of
 * their stock on hand with how many variants hold it; for one without, on a shop with several locations, its stock on
 * hand at them all. With the stock window's address it is a link that opens the window in the shared action frame
 * (actions.js, data-action-frame-link), where the stock is changed; without it, plain text. A product without variants
 * on a shop with one location keeps the list's inline stock editor.
 *
 * The stock window sends this same markup back to the list after a save, and the list puts it in place of the cell
 * (data-inline-cell="stock"), as the list's other refreshed cells; ItemListCells::stock() draws it for the window.
 *
 * @var array $displayData
 *   - int    $id       The product.
 *   - string $name     Its name, for the window's title.
 *   - string $stock    The total, formatted as the back office prints quantities.
 *   - int    $variants How many variants hold it; 0 for a product without variants.
 *   - string $url      The stock window's address; '' when the operator may not change the product.
 */
$id = (int) $displayData['id'];
$stock = (string) ($displayData['stock'] ?? '');
$variants = (int) ($displayData['variants'] ?? 0);
$url = (string) ($displayData['url'] ?? '');
$esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$hint = $variants > 0
    ? Text::_('COM_ALFA_ITEMS_STOCK_PER_VARIANT_HINT') . ($url !== '' ? "\n" . Text::_('COM_ALFA_ITEMS_STOCK_CHANGE') : '')
    : Text::_('COM_ALFA_ITEMS_STOCK_PER_LOCATION_HINT') . ($url !== '' ? "\n" . Text::_('COM_ALFA_ITEMS_STOCK_CHANGE_LOCATIONS') : '');
?>
<span class="item-stock" data-inline-cell="stock" data-id="<?php echo $id; ?>">
    <?php if ($url !== '') : ?>
        <a href="<?php echo $esc($url); ?>" class="text-nowrap" data-action-frame-link
           data-frame-title="<?php echo $esc(Text::sprintf('COM_ALFA_STOCK_WINDOW_TITLE', (string) ($displayData['name'] ?? ''))); ?>"
           title="<?php echo $esc($hint); ?>"><?php echo $esc($stock); ?></a>
    <?php else : ?>
        <span class="text-muted" title="<?php echo $esc($hint); ?>"><?php echo $esc($stock); ?></span>
    <?php endif; ?>
    <?php if ($variants > 0) : ?>
        <small class="d-block text-muted"><?php echo $esc(Text::plural('COM_ALFA_ITEMS_STOCK_IN_VARIANTS', $variants)); ?></small>
    <?php endif; ?>
</span>
