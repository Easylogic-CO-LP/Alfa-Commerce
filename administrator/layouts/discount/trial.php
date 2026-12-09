<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The answer of a discount rule's Try on a product (the task discount.trial, DiscountTrial): whether the saved rule
 * lowers the product's price now for the visitor, as the price engine prices it, and every reason it does not. When it
 * does: what it takes off, the price without it and with it, and the name the product page gives it in the language
 * tried. When it does not: what the visitor pays, unless the product has no price for him. Then what the rule leaves
 * out of the product, its variants.
 * Overridable as html/layouts/com_alfa/discount/trial.php.
 *
 * @var array{rule: string, product: string, visitor: string, language: string, lowers: bool, price: string, without: string, took: string, named: string, reasons: list<string>, notes: list<string>} $displayData
 *      rule     The rule's name for the administrator.
 *      product  The product's name.
 *      visitor  The visitor: Not logged in, or the user group's name.
 *      language The language tried, named for the administrator.
 *      lowers   Whether the rule lowers the price now.
 *      price    What the visitor pays for one; '' when the product has no price for him.
 *      without  The price without the rule, when it lowers it.
 *      took     What the rule takes off, when it lowers it.
 *      named    The name the product page gives the rule, when it lowers it.
 *      reasons  Why not, each in a sentence; empty when it lowers it.
 *      notes    The variants it leaves out.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$lowers = (bool) $displayData['lowers'];
?>
<div class="alert <?php echo $lowers ? 'alert-success' : 'alert-warning'; ?> small mb-2" data-discount-trial-lowers="<?php echo $lowers ? '1' : '0'; ?>">
    <p class="mb-1"><strong><?php echo Text::_($lowers ? 'COM_ALFA_DISCOUNT_TRIAL_LOWERS' : 'COM_ALFA_DISCOUNT_TRIAL_NOT_LOWERS'); ?></strong></p>
    <p class="mb-1"><?php echo Text::sprintf('COM_ALFA_DISCOUNT_TRIAL_WHO', $esc($displayData['rule']), $esc($displayData['product']), $esc($displayData['visitor'])); ?></p>
    <p class="mb-1"><?php echo Text::sprintf('COM_ALFA_DISCOUNT_TRIAL_LANGUAGE_IS', $esc($displayData['language'])); ?></p>
    <?php if ($lowers) : ?>
        <p class="mb-1" data-discount-trial-took><?php echo Text::sprintf('COM_ALFA_DISCOUNT_TRIAL_TOOK', $esc($displayData['took']), $esc($displayData['without']), $esc($displayData['price'])); ?></p>
        <p class="mb-1"><?php echo Text::sprintf('COM_ALFA_DISCOUNT_TRIAL_NAMED', $esc($displayData['named'])); ?></p>
    <?php elseif ($displayData['price'] !== '') : ?>
        <p class="mb-1"><?php echo Text::sprintf('COM_ALFA_DISCOUNT_TRIAL_PAYS', $esc($displayData['price'])); ?></p>
    <?php endif; ?>
    <?php if ($displayData['reasons'] !== []) : ?>
        <ul class="mb-0 ps-3" data-discount-trial-reasons>
            <?php foreach ($displayData['reasons'] as $reason) : ?>
                <li><?php echo $esc($reason); ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
<?php foreach ($displayData['notes'] as $note) : ?>
    <p class="small text-muted mb-1"><?php echo $esc($note); ?></p>
<?php endforeach; ?>
