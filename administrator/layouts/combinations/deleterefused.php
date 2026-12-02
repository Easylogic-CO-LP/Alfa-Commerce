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
 * Why variants of the grid cannot be deleted now, said the moment their delete is pressed: item.combinationDeleteCheck
 * answers with it and combinations.js shows it in the administrator's own popup (Alfa.alert), which keeps the line
 * breaks of what it shows: the answer is sent without the blank space between the tags. First what holds every
 * deletion back (the product's own stock, its stock figures), then each variant held back with its reason and a
 * button that opens its Edit window on its Stock tab (data-delete-open-stock), then what to do. The reasons are the item
 * save's own sentences, as markup: the names in them escaped, their order lines linked.
 *
 * @var array $displayData
 *   - string[]           $product  What holds every deletion back.
 *   - array<int, string> $variants The reason of each variant held back, by variant id.
 *   - array<int, string> $labels   The variants' labels, by variant id.
 */
$product = (array) ($displayData['product'] ?? []);
$variants = (array) ($displayData['variants'] ?? []);
$labels = (array) ($displayData['labels'] ?? []);
$esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<?php foreach ($product as $text) : ?>
    <p class="mb-2"><?php echo $text; ?></p>
<?php endforeach; ?>
<?php foreach ($variants as $combinationId => $text) : ?>
    <div class="delete-refused-variant">
        <p class="mb-1"><?php echo $text; ?></p>
        <button type="button" class="btn btn-sm btn-outline-primary" data-delete-open-stock="<?php echo (int) $combinationId; ?>"><span class="icon-edit" aria-hidden="true"></span> <?php echo $esc(Text::sprintf('COM_ALFA_COMBI_DELETE_OPEN_STOCK', $labels[$combinationId] ?? ('#' . (int) $combinationId))); ?></button>
    </div>
<?php endforeach; ?>
<?php if ($variants !== []) : ?>
    <p class="delete-refused-what"><?php echo Text::_('COM_ALFA_COMBI_DELETE_REFUSED_WHAT'); ?></p>
<?php endif; ?>
