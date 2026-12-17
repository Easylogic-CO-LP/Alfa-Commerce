<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Helper\GetForm;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$animation = $params->get('animation', 'fromLeft');
$imageType = $params->get('imageType', 'default');
$imageFile = (string) $params->get('imageFile', '');
$fixed = $params->get('fixed_btn', '0');
$fixed_pos = $params->get('fixed_pos', 'bottom-right');

$minimum_price = $getMinMax['min'];
$maximum_price = $getMinMax['max'];

$loadingImg = $params->get('loadingImg', 'default');
$loadingImageFile = (string) $params->get('loadingImageFile', '');
$headerTxt = (string) $params->get('headerTxt', '');

// Route::_ roots what it returns (SiteRouter::buildBase() prepends Uri::root(true) to every
// path it builds), so nothing prefixes the base here. Concatenating Uri::base(true) in front of
// it emitted the base TWICE (/shop/shop/...) on any install below the document root, and nothing
// at all on one at the root, which is why it went unseen.
// The AJAX render must stay on THIS menu item. With SEF on, Route::_ resolves to
// the menu alias and the Itemid is implied; with SEF OFF it emits a bare
// index.php?option=com_alfa&view=items, Joomla falls back to whatever menu item
// it considers default for the component, and the view then renders with THAT
// item's params instead of this page's. Read it from the ACTIVE MENU, not from
// the request: a SEF request carries no Itemid at all.
$activeMenu = Factory::getApplication()->getMenu()->getActive();
$activeItemid = $activeMenu ? (int) $activeMenu->id : 0;
// The routed category rides along too. Without it the re-render is the MENU
// ITEM's listing: on /en/katastema/fashion every AJAX apply-or-clear swapped in
// the whole catalogue while the URL still said Fashion. Same read as
// $updateFiltersAction below: the router sets category_id when it parses the
// category alias, so getInt() resolves it on a SEF URL, and Route::_ folds it
// back into the alias: the action becomes this page's own URL plus tmpl.
$appInput = Factory::getApplication()->getInput();
$ajaxCatId = $appInput->getInt('category_id', 0);
$ajaxAction = Route::_('index.php?option=com_alfa&tmpl=component&view=items'
    . ($ajaxCatId ? '&category_id=' . $ajaxCatId : '')
    . ($activeItemid ? '&Itemid=' . $activeItemid : ''));
// The form's own submit (the panel's results button when the results apply on submit) lands
// on the listing whose products the button counted: on a listing page, this page, its menu
// item and its category; anywhere else, the shop's listing.
$onListing = $appInput->getCmd('option') === 'com_alfa' && $appInput->getCmd('view') === 'items';
$formAction = Route::_(
    'index.php?option=com_alfa&view=items'
        . ($onListing && $ajaxCatId ? '&category_id=' . $ajaxCatId : '')
        . ($onListing && $activeItemid ? '&Itemid=' . $activeItemid : ''),
    false,
);

// Route::_ so the URL is language/SEF-aware and ROOTED (e.g. /en/?option=com_ajax...),
// same as the item page's reloadUrl. The second arg false returns a clean "&"
// (not "&amp;") for use in the fetch/dataset URL. A raw "index.php?..." is relative:
// the browser resolves it against the current SEF page (/en/katastema) ->
// /en/index.php?... which the router can't parse (404).
//
// The refresh re-renders fields whose shape depends on the BROWSING CONTEXT
// (the limit dropdown resolves category -> menu -> global page sizes), and a
// bare com_ajax request has neither a routed category nor the page's menu item
// - the re-rendered dropdown would silently fall back to the global tier. So
// the page's category_id and Itemid ride along.
$updateFiltersAction = Route::_(
    'index.php?option=com_ajax&module=alfa_filters&method=getFilters&format=json'
        . ($ajaxCatId ? '&category_id=' . $ajaxCatId : '')
        . (($ajaxItemId = $appInput->getInt('Itemid', 0)) ? '&Itemid=' . $ajaxItemId : ''),
    false,
);

$moduleId = $module->id;

?>
<?php // The group opener's icon and whether it turns while open: the stylesheet reads both here.?>
<div class="alfa-app mod-alfa-filters-wrapper mod-alfa-filters-<?= $moduleId ?> <?= $fixed ? 'filters-fixed ' . $fixed_pos :
 '' ?>" data-module-id="<?= $moduleId ?>" data-af-icon="<?= htmlspecialchars($groupSettings['icon'], ENT_QUOTES, 'UTF-8') ?>"<?= $groupSettings['turn'] ? ' data-af-icon-turn' : '' ?>>
    <button class="filters-offcanvas-toggler"
            id="filters-toggler-<?=$moduleId?>"
            aria-haspopup="dialog"
            aria-controls="filters-offcanvas-<?=$moduleId?>"
            aria-expanded="false">
		<?= Text::_('MOD_ALFAFILTERS_TOGGLE_BUTTON_TXT') ?>
    </button>

    <?php // The panel is a dialog, named by the module's button. Over the page the script opens it as a
          // modal: the browser draws it in its top layer, placed against the screen, so a page header that
          // slides away with a transform cannot carry it off the screen, and the page behind it is inert.
          // Where it can be a column it is printed open, so the column holds its place from the first
          // paint; the script closes it where the screen is narrower than the breakpoint.?>
    <dialog class="filters-offcanvas-wrapper filters-offcanvas <?= $animation ?>"
            id="filters-offcanvas-<?=$moduleId?>"
            aria-labelledby="filters-toggler-<?=$moduleId?>"<?= $fixed ? '' : ' open' ?>>
        <div class="filters-wrapper-inner">
            <div class="filters-header">
                <?php if ($headerTxt !== '') : ?>
                    <h2 class="filters-header-title"><?= $headerTxt ?></h2>
                <?php endif; ?>
                <button type="button" class="filters-close-btn" aria-label="<?= Text::_('MOD_ALFAFILTERS_CLOSE_BTN_LABEL') ?>">
					<?php // The button's name says Close; its picture, whichever it is, is hidden from screen readers.?>
					<?php if ($imageType === 'image'):?>
                        <img src="<?=htmlspecialchars($imageFile, ENT_QUOTES, 'UTF-8')?>" alt="">
					<?php elseif ($imageType === 'svg' && !empty($svg_close_button)):?>
						<span aria-hidden="true"><?= $svg_close_button ?></span>
					<?php else:?>
                        <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><g stroke-width="0"></g><g stroke-linecap="round" stroke-linejoin="round"></g><g><path fill-rule="evenodd" clip-rule="evenodd" d="M19.207 6.207a1 1 0 0 0-1.414-1.414L12 10.586 6.207 4.793a1 1 0 0 0-1.414 1.414L10.586 12l-5.793 5.793a1 1 0 1 0 1.414 1.414L12 13.414l5.793 5.793a1 1 0 0 0 1.414-1.414L13.414 12l5.793-5.793z" fill="#000000"></path></g>
                        </svg>
					<?php endif; ?>
                </button>
            </div>
            <!-- The column's Clear all. Over the page the panel's foot carries it, beside
                 the results button; in the column the breakpoint CSS shows this bar. -->
            <div class="filters-actions">
                <button type="button" class="af-reset-all">
                    <?= Text::_('MOD_ALFAFILTERS_FILTER_RESET_ALL_BTN') ?>
                </button>
            </div>
            <form
                    method="get"
                    action="<?= htmlspecialchars($formAction, ENT_QUOTES, 'UTF-8'); ?>"
                    data-action="<?= $ajaxAction; ?>"
                    data-filters-action="<?= $updateFiltersAction; ?>"
                    id="filters-form-<?= $moduleId ?>"
                    name="alfaFilterForm"
                    class="mod-alfa-filters"
                    data-showon-scope
            >
                <?php // What the address's query says, which a GET form's address loses. The script leaves these fields
                      // out of the requests it makes while the results are filtered live.?>
                <?= GetForm::addressFields($formAction); ?>

                <div class="af-form-content">
                    <?php require ModuleHelper::getLayoutPath('mod_alfa_filters', 'default_form_content'); ?>
                </div>
            </form>
        </div>
        <?php // The panel's status line, which a screen reader says; the focus stays on the control the shopper is
              // on. Applied live, the script writes the results' name (their count) here after each swap; applied on
              // submit, the count the panel's foot offers after each refresh. Inside the dialog, so it is heard while
              // the panel lies over the page too.?>
        <p class="af-results-status" role="status" data-af-results-status></p>
        <?php // Inside the dialog, so it shows over the panel in the top layer too.?>
        <div class="filters-loading-overlay" aria-hidden="true">
            <?php if ($loadingImg === 'image'): ?>
                <div class="af-loading-anim">
                    <img src="<?=htmlspecialchars($loadingImageFile, ENT_QUOTES, 'UTF-8')?>" alt="<?= Text::_('MOD_ALFAFILTERS_LOADING_ICON_ALT') ?>">
                </div>
            <?php elseif ($loadingImg === 'svg' && !empty($svg_loading_icon)) : ?>
                <div class="af-loading-anim">
                    <?= $svg_loading_icon ?>
                </div>
            <?php else :?>
                <svg width="100" height="100" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="50" cy="50" r="47" fill="none" stroke="#e0e0e0" stroke-width="3"/>
                    <circle cx="50" cy="50" r="47" fill="none" stroke="#3b82f6" stroke-width="3" stroke-dasharray="74 222" stroke-linecap="round">
                        <animateTransform attributeName="transform" type="rotate" from="0 50 50" to="360 50 50" dur="0.6s" repeatCount="indefinite"/>
                    </circle>
                </svg>
            <?php endif; ?>
        </div>
    </dialog>
</div>
