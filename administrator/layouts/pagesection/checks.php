<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * What the product pages would leave out of a page section as its form holds it (SectionchecksField), under its
 * placement: each payment or shipping method its text names that no product page shows, with a link to the list of
 * that kind of methods, and each of the site template's own product pages that does not print its placement. For a
 * section placed Not shown automatically, how to print it with its own number, its code and the call for a template
 * override, each selected whole by a click so it can be copied. Nothing when there is nothing to say. Drawn with the
 * form, and again (the task pagesection.variables) when the placement or the categories change, with the texts the
 * editors hold then.
 * Overridable as html/layouts/com_alfa/pagesection/checks.php.
 *
 * @var array{warnings: list<array{text: string, link: string, list: string}>, template: list<string>, manual: array{id: int, code: string, call: string}|null} $displayData
 *      warnings  The methods' warnings ({@see \Alfa\Component\Alfa\Administrator\Service\Catalog\SectionMethods::warnings()}).
 *      template  The template's pages that leave the placement out, one line each.
 *      manual    For a section placed Not shown automatically: its number (0 before its first save), its code,
 *                {asection 164}, and the call for a template override, PageSections::one($this->item, 164); null for
 *                any other placement.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$manual = $displayData['manual'] ?? null;
$copyable = static fn (string $text): string => '<code class="user-select-all">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</code>';
?>
<?php if ($manual !== null) : ?>
    <div class="alert alert-info small mb-3">
        <p class="mb-1"><?php echo (int) $manual['id'] > 0
            ? Text::sprintf('COM_ALFA_PAGESECTION_MANUAL_HELP', $copyable($manual['code']), $copyable($manual['call']))
            : Text::_('COM_ALFA_PAGESECTION_MANUAL_HELP_NEW'); ?></p>
        <p class="mb-0"><?php echo Text::_('COM_ALFA_PAGESECTION_MANUAL_APPLIES'); ?></p>
    </div>
<?php endif; ?>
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
