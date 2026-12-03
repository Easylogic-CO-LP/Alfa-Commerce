<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * How many published products a page section's categories reach (PageSectionRecords::reachCount()), as the form holds
 * them: drawn with the form, and again (the task pagesection.variables) when the categories, the subcategories switch
 * or the excluded categories change, before anything is saved. A saved section whose categories are as saved links to
 * those products in the products list; one whose categories changed says the list follows the saved ones.
 * Overridable as html/layouts/com_alfa/pagesection/reach.php.
 *
 * @var array{count: int, list: string, changed: bool} $displayData
 *      count    The published products reached.
 *      list     The products list of the saved section's products, '' for a new section.
 *      changed  Whether the categories differ from the saved ones.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
?>
<p class="mb-1"><strong><?php echo Text::plural('COM_ALFA_PAGESECTION_REACH_N', $displayData['count']); ?></strong></p>
<?php if ($displayData['list'] !== '' && !$displayData['changed'] && $displayData['count'] > 0) : ?>
    <p class="mb-1"><a href="<?php echo $esc($displayData['list']); ?>" target="_blank" rel="noopener"><?php echo Text::_('COM_ALFA_PAGESECTION_REACH_LIST'); ?></a></p>
<?php elseif ($displayData['list'] !== '' && $displayData['changed']) : ?>
    <p class="small text-muted mb-1"><?php echo Text::_('COM_ALFA_PAGESECTION_REACH_UNSAVED'); ?></p>
<?php endif; ?>
<p class="small text-muted mb-0"><?php echo Text::_('COM_ALFA_PAGESECTION_REACH_NOTE'); ?></p>
