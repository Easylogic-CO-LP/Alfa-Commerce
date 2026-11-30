<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * The tip above the Countries/Regions list, always shown: one line on loading a country's regions. Below it, a line
 * for each content language whose names could not be downloaded, with the reason. An administrator template overrides
 * it in html/layouts/com_alfa/places/tip.php.
 *
 * @var array $displayData failed: the content languages whose names could not be downloaded, each with language (its
 *                         label) and reason.
 */

$failed = (array) ($displayData['failed'] ?? []);
$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<p class="mb-3" data-places-tip>
    <span class="icon-info-circle" aria-hidden="true"></span>
    <?php echo Text::_('COM_ALFA_PLACES_TIP'); ?>
</p>
<?php foreach ($failed as $language) : ?>
    <div class="alert alert-warning" data-places-names="failed">
        <?php echo Text::sprintf('COM_ALFA_PLACES_NAMES_FAILED', $escape((string) ($language['language'] ?? '')), $escape((string) ($language['reason'] ?? ''))); ?>
    </div>
<?php endforeach; ?>
