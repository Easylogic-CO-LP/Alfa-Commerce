<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * A record's categories in a list, the Categories column of the Sections list and of the Labels list (CategoryScope):
 * the categories it names, and whether they reach their subcategories; the words of a record that names none, which
 * the list gives (a section is on every product, a label only on the products given it); then the categories it is
 * not shown in. Override at html/layouts/com_alfa/list/categories.php.
 *
 * @var array $displayData [
 *     'categories' => list<array{id: int, name: string}>, the categories it names,
 *     'with_subcategories' => int, 1 when they reach their subcategories,
 *     'excluded' => list<array{id: int, name: string}>, the categories it is not shown in,
 *     'none' => string, the words for a record that names no category,
 * ]
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$names = static fn (array $categories): string => implode(', ', array_map(static fn (mixed $category): string => (string) ((array) $category)['name'], $categories));
$categories = (array) ($displayData['categories'] ?? []);
$excluded = (array) ($displayData['excluded'] ?? []);
?>
<?php if ($categories === []) : ?>
    <span class="text-muted"><?php echo $esc((string) ($displayData['none'] ?? '')); ?></span>
<?php else : ?>
    <?php echo $esc($names($categories)); ?>
    <?php if ((int) ($displayData['with_subcategories'] ?? 1) === 1) : ?>
        <div class="small text-muted"><?php echo Text::_('COM_ALFA_LIST_CATEGORIES_WITH_SUBCATEGORIES'); ?></div>
    <?php endif; ?>
<?php endif; ?>
<?php if ($excluded !== []) : ?>
    <div class="small text-muted"><?php echo Text::sprintf('COM_ALFA_LIST_CATEGORIES_EXCEPT', $esc($names($excluded))); ?></div>
<?php endif; ?>
