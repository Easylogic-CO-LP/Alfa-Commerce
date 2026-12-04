<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The box under a page section's placement (SectionchecksField), for every placement: for a section placed Not shown
 * automatically, that it appears only where its code is put; its ID with its code, {asection 164}, and the call for a
 * template override, PageSections::one($this->item, 164), each selected whole by a click so it can be copied, or,
 * before its first save, that they come with the save; that its key works in place of the ID, but a key may change and
 * the ID never; and that the code shows it only on the products it applies to. Under it, what the product pages would
 * leave out of the section: each payment or shipping method its text names that no product page shows, with a link to
 * the list of that kind of methods, and each of the site template's own product pages that does not print its
 * placement. Drawn with the form, and again (the task pagesection.variables) when the placement or the categories
 * change, with the texts the editors hold then.
 * Overridable as html/layouts/com_alfa/pagesection/checks.php.
 *
 * @var array{warnings: list<array{text: string, link: string, list: string}>, template: list<string>, code: array{id: int, code: string, call: string}, manual: bool} $displayData
 *      warnings  The methods' warnings ({@see \Alfa\Component\Alfa\Administrator\Service\Catalog\SectionMethods::warnings()}).
 *      template  The template's pages that leave the placement out, one line each.
 *      code      The section's ID (0 before its first save), its code, {asection 164}, and the call for a template
 *                override, PageSections::one($this->item, 164); code and call '' before the first save.
 *      manual    Whether the section is placed Not shown automatically.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$code = $displayData['code'];
$copyable = static fn (string $text): string => '<code class="user-select-all">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</code>';
?>
<div class="alert alert-info small mb-3">
    <?php if ($displayData['manual']) : ?>
        <p class="mb-1"><?php echo Text::_('COM_ALFA_PAGESECTION_CODEBOX_MANUAL'); ?></p>
    <?php endif; ?>
    <p class="mb-1"><?php echo (int) $code['id'] > 0
        ? Text::sprintf('COM_ALFA_PAGESECTION_CODEBOX_ID', (int) $code['id'], $copyable($code['code']), $copyable($code['call']))
        : Text::_('COM_ALFA_PAGESECTION_CODEBOX_NEW'); ?></p>
    <p class="mb-1"><?php echo Text::_('COM_ALFA_PAGESECTION_CODEBOX_KEY'); ?></p>
    <p class="mb-0"><?php echo Text::_('COM_ALFA_PAGESECTION_CODEBOX_APPLIES'); ?></p>
</div>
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
