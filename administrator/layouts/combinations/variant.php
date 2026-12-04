<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Joomla\CMS\Language\Text;

/**
 * One variant as the screens that list a product's variants name it: its label (its values' names), a badge while it
 * is not published, and its signature (its values' codes) under them. The product form's variants grid and the items
 * list's price and stock windows draw it here, so a change made here shows on all of them. An administrator template
 * overrides it in html/layouts/com_alfa/combinations/variant.php.
 *
 * @var array $displayData
 *   - object $combination The variant: label, signature and state.
 *   - bool   $badge       Whether an unpublished variant carries the Unpublished badge; the variants grid, which shows
 *                         each variant's Status box beside it, passes false.
 *   - bool   $open        Whether the label is a button opening the variant's Edit window, as a Joomla list's title
 *                         opens its edit (the product form's grid: combinations.js opens its row's Edit, [data-open-edit],
 *                         so the window's previous and next still step one variant at a time); false draws it as text.
 */
$combination = $displayData['combination'];
$badge = (bool) ($displayData['badge'] ?? true);
$open = (bool) ($displayData['open'] ?? false);
$esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<?php if ($open) : ?>
    <button type="button" class="variant-label variant-open" data-open-edit><?php echo $esc($combination->label ?? ''); ?></button>
<?php else : ?>
    <span class="variant-label"><?php echo $esc($combination->label ?? ''); ?></span>
<?php endif; ?>
<?php if ($badge && (int) ($combination->state ?? 0) !== CombinationState::PUBLISHED) : ?>
    <span class="badge bg-secondary fw-normal"><?php echo Text::_('JUNPUBLISHED'); ?></span>
<?php endif; ?>
<div class="signature"><?php echo $esc($combination->signature ?? ''); ?></div>
