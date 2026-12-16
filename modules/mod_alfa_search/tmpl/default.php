<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

defined('_JEXEC') or die;

// The module's script finds its parts by class, inside .alfasearch-wrapper: .searchbar in a form, .searchbar-popup,
// .loading-img, and the status line by data-search-status. It reads the form's data-minchars, data-action, data-error
// and data-too-long.

// $formAction and $ajaxAction are provided by the module Dispatcher
// (getLayoutData) and extracted into this layout, built there once with Route::_
// so the com_ajax URL is rooted + SEF/language-aware (no duplicate build here).
// $ajaxAction names the module, whose settings the answer follows.

// SAME FLOOR THE HELPER ENFORCES: the client gate and the server gate must agree, or
// the module fires a request its own validator is guaranteed to reject: below two
// characters the search service answers nothing, so a shop configured at 1 would trade
// an empty dropdown for an error per keystroke.
$min_characters = max(2, (int) $params->get('minCharacters', '2'));
$loadingImageType = $params->get('loadingImageType', '3');
$loadingImageFile = $params->get('loadingImageFile', '');
$loadingImageInline = $params->get('loadingImageInline', '');
?>

<div class="alfa-app alfasearch-wrapper alfasearch-wrapper-<?php echo (int) $module->id; ?>">
    <form
            method="get"
            action="<?php echo htmlspecialchars($formAction, ENT_QUOTES, 'UTF-8'); ?>"
            data-minchars="<?php echo $min_characters ?>"
            data-action="<?php echo htmlspecialchars($ajaxAction, ENT_QUOTES, 'UTF-8'); ?>"
            data-error="<?php echo htmlspecialchars(Text::_('MOD_ALFA_SEARCH_ERROR_GENERAL'), ENT_QUOTES, 'UTF-8'); ?>"
            data-too-long="<?php echo htmlspecialchars(Text::_('MOD_ALFA_SEARCH_ERROR_TOO_LONG'), ENT_QUOTES, 'UTF-8'); ?>">

        <?php // A browser drops the query of a GET form's address, and with Search Engine Friendly URLs off the query is
        // what names the page: it is sent as fields.?>
        <?php foreach ((new Uri($formAction))->getQuery(true) as $name => $value) : ?>
            <input type="hidden" name="<?php echo htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8'); ?>" value="<?php echo htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); ?>">
        <?php endforeach; ?>

        <div class="search-container">

            <input type="search"
                   name="filter[search]"
                   class="searchbar"
                   id="search-container-input-<?php echo (int) $module->id; ?>"
                   autocomplete="off"
                   aria-label="<?php echo htmlspecialchars(Text::_('MOD_ALFA_SEARCH_SEARCHBAR_PLACEHOLDER'), ENT_QUOTES, 'UTF-8'); ?>"
                   aria-controls="search-container-popup-<?php echo (int) $module->id; ?>"
                   value="<?php echo htmlspecialchars($currentSearch, ENT_COMPAT, 'UTF-8'); ?>"
                   placeholder="<?php echo Text::_('MOD_ALFA_SEARCH_SEARCHBAR_PLACEHOLDER'); ?>">


            <?php // A picture while the search runs; the status line below says the outcome.?>
            <div class="loading-img" id="search-container-loading-img-<?php echo (int) $module->id; ?>" aria-hidden="true">
                <?php if ($loadingImageType == '0' && !empty($loadingImageFile)) {
                    echo HtmlHelper::image($loadingImageFile, '');
                } elseif ($loadingImageType == '1' && !empty($loadingImageInline)) {
                    echo $loadingImageInline;
                } elseif ($loadingImageType == '3') { ?>
                    <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
                         viewBox="0 0 100 100"
                         preserveAspectRatio="xMidYMid">
                        <circle cx="50" cy="50" fill="none" stroke="currentColor" stroke-width="6" r="35"
                                stroke-dasharray="164.93361431346415 56.97787143782138">
                            <animateTransform attributeName="transform" type="rotate" repeatCount="indefinite" dur="1s"
                                              values="0 50 50;360 50 50" keyTimes="0;1"></animateTransform>
                        </circle>
                    </svg>
                <?php } else {
                    echo '';
                } ?>
            </div>
            <button type="submit" class="search-submit-button" aria-label="<?php echo Text::_('JSEARCH_FILTER_SUBMIT'); ?>">
	            <?php echo Text::_('JSEARCH_FILTER_SUBMIT'); ?>
            </button>
        </div>
    </form>
    <div class="searchbar-popup" id="search-container-popup-<?php echo (int) $module->id; ?>" tabindex="-1" role="region"
         aria-label="<?php echo htmlspecialchars(Text::_('MOD_ALFA_SEARCH_RESULTS_LABEL'), ENT_QUOTES, 'UTF-8'); ?>">
    </div>
    <?php // What a search found, in words a screen reader says: the count, or that nothing matched.?>
    <p class="search-status" role="status" data-search-status></p>
</div>