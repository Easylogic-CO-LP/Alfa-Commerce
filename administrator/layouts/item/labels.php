<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The labels a product carries, as small chips in the label's own name and colours: the Products list, under the
 * product's name (ItemLabels::chips()). The shop's labels it ticks come first, in the order of the Labels screen, then
 * its own; one the storefront does not show now (an unpublished label, one outside its dates) is drawn faded and says
 * so. Override at html/layouts/com_alfa/item/labels.php.
 *
 * @var array $displayData ['labels' => list<array{name: string, bg: string, color: string, now: bool}>]
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$labels = (array) ($displayData['labels'] ?? []);

if ($labels === []) {
    return;
}

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
?>
<div class="label-chips">
    <?php foreach ($labels as $label) : ?>
        <?php
            $style = ((string) $label['bg'] !== '' ? 'background:' . $label['bg'] . ';' : '') . ((string) $label['color'] !== '' ? 'color:' . $label['color'] . ';' : '');
            $classes = 'badge rounded-0' . ($style === '' ? ' text-bg-dark' : '') . (!empty($label['now']) ? '' : ' not-now');
        ?>
        <span class="<?php echo $classes; ?>"<?php echo $style !== '' ? ' style="' . $esc($style) . '"' : ''; ?><?php echo !empty($label['now']) ? '' : ' title="' . $esc(Text::_('COM_ALFA_ITEMS_LABEL_NOT_NOW')) . '"'; ?>><?php echo $esc((string) $label['name']); ?><?php if (empty($label['now'])) : ?><span class="visually-hidden"> (<?php echo Text::_('COM_ALFA_ITEMS_LABEL_NOT_NOW'); ?>)</span><?php endif; ?></span>
    <?php endforeach; ?>
</div>
