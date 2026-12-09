<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * Under a page section's placement and its note (SectionchecksField), what the product pages would leave out of the
 * section: each payment or shipping method its text names that no product page shows, with a link to the list of that
 * kind of methods, and each of the site template's own product pages that does not print its placement. Nothing when
 * nothing is left out. Drawn with the form, and again (the task pagesection.variables) when the placement or the
 * categories change, with the texts the editors hold then.
 * Overridable as html/layouts/com_alfa/pagesection/checks.php.
 *
 * @var array{warnings: list<array{text: string, link: string, list: string}>, template: list<string>} $displayData
 *      warnings  The methods' warnings ({@see \Alfa\Component\Alfa\Administrator\Service\Catalog\SectionMethods::warnings()}).
 *      template  The template's pages that leave the placement out, one line each.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
?>
<?php if ($displayData['warnings'] === [] && $displayData['template'] === []) {
    return;
} ?>
<div class="alert alert-warning small mb-3">
    <ul class="mb-0 ps-3">
        <?php foreach ($displayData['warnings'] as $warning) : ?>
            <li>
                <?php echo $esc($warning['text']); ?>
                <a href="<?php echo $esc($warning['link']); ?>" target="_blank" rel="noopener"><?php echo $esc($warning['list']); ?></a>
            </li>
        <?php endforeach; ?>
        <?php foreach ($displayData['template'] as $line) : ?>
            <li><?php echo $esc($line); ?></li>
        <?php endforeach; ?>
    </ul>
    <?php if ($displayData['template'] !== []) : ?>
        <p class="mb-0 mt-1"><?php echo Text::_('COM_ALFA_PAGESECTION_CHECKS_TEMPLATE_NOTE'); ?></p>
    <?php endif; ?>
</div>
