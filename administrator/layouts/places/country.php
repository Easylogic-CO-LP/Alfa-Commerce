<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/**
 * A country's row on the Countries/Regions list, after its name: how many places the shop has inside it, once it has
 * any, as a link to the list of those places (the list filtered by that country), and Load regions for this country
 * alone, when the list has regions for it and the user may add places. The button ticks the row and sends
 * places.loadRegions, as the toolbar's button does for the countries ticked (Joomla's list-view script). An
 * administrator template overrides it in html/layouts/com_alfa/places/country.php.
 *
 * @var array $displayData id (the country), i (the row's number on the page), held (places inside the country), listed
 *                         (places of the list inside it; 0 for none), canLoad (whether the user may add places).
 */

$id = (int) ($displayData['id'] ?? 0);
$i = (int) ($displayData['i'] ?? 0);
$held = (int) ($displayData['held'] ?? 0);
$listed = (int) ($displayData['listed'] ?? 0);
$canLoad = !empty($displayData['canLoad']);

if ($listed > 0 && $canLoad) {
    Factory::getApplication()->getDocument()->getWebAssetManager()->useScript('list-view');
}
?>
<?php if ($held > 0) : ?>
    <a class="badge bg-light text-dark border text-decoration-none" data-places-held="<?php echo $held; ?>"
        href="<?php echo Route::_('index.php?option=com_alfa&view=places&filter[country]=' . $id . '&limitstart=0'); ?>"
        title="<?php echo htmlspecialchars(Text::_('COM_ALFA_PLACES_SHOW_REGIONS'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo Text::plural('COM_ALFA_PLACES_N_REGIONS', $held); ?></a>
<?php endif; ?>
<?php if ($listed > 0 && $canLoad) : ?>
    <button type="button" class="js-grid-item-action btn btn-sm btn-outline-secondary ms-2" data-item-id="cb<?php echo $i; ?>" data-item-task="places.loadRegions" data-places-load="<?php echo $i; ?>">
        <span class="icon-tree-2" aria-hidden="true"></span>
        <?php echo Text::_('COM_ALFA_PLACES_LOAD_REGIONS'); ?>
    </button>
<?php endif; ?>
