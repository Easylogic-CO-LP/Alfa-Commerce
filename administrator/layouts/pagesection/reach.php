<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * How many published products a page section's categories reach (PageSectionRecords::reachCount()), as the form holds
 * them, less the products that hide it on their Sections tab: drawn with the form, and again (the task
 * pagesection.variables) when the categories, the subcategories switch or the excluded categories change, before
 * anything is saved. Two sentences, one shown by the Placement on the form (the field's stylesheet): Shown on N
 * products, or, Not shown automatically, that it applies to them and shows only where its code is put. A saved section
 * whose categories changed says the toolbar's Reach lists the products as saved.
 * Overridable as html/layouts/com_alfa/pagesection/reach.php.
 *
 * @var array{count: int, saved: bool, changed: bool} $displayData
 *      count    The published products reached.
 *      saved    Whether the section is saved (its Reach lists its products).
 *      changed  Whether the categories differ from the saved ones.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

?>
<p class="mb-1" data-reach-shown><strong><?php echo Text::plural('COM_ALFA_PAGESECTION_REACH_N', $displayData['count']); ?></strong></p>
<p class="mb-1" data-reach-applies><strong><?php echo Text::plural('COM_ALFA_PAGESECTION_REACH_APPLIES', $displayData['count']); ?></strong></p>
<?php if ($displayData['saved'] && $displayData['changed']) : ?>
    <p class="small text-muted mb-1"><?php echo Text::_('COM_ALFA_PAGESECTION_REACH_UNSAVED'); ?></p>
<?php endif; ?>
<p class="small text-muted mb-0"><?php echo Text::_('COM_ALFA_PAGESECTION_REACH_NOTE'); ?></p>
