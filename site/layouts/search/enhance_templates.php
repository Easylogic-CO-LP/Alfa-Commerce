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
 * THE MARKUP OF THE SEARCH-ENHANCEMENT PANEL: every element, class and translated
 * string the widget will ever show. `enhance.js` CREATES NOTHING: it clones these
 * fragments and fills the parts marked `data-search-enhance-slot`, so overriding THIS FILE
 * (html/layouts/com_alfa/search/enhance_templates.php in a template) restyles or
 * restructures the whole dropdown with zero JS knowledge.
 *
 * THE CONTRACT WITH THE SCRIPT IS ATTRIBUTES, NEVER STRUCTURE:
 *   template[data-search-enhance-template="..."]  names a fragment
 *   [data-search-enhance-slot="..."]              names a part the script fills
 * Classes here are styling hooks only; the script never selects by class, so an
 * override may rename or drop any of them freely. An override that removes a whole
 * fragment or slot FAILS CLOSED: that part (or the whole enhancement, for `panel`/`row`)
 * simply does not render, and the plain input keeps working.
 *
 * Fragments and their slots:
 *   panel                 the dropdown container (script toggles `hidden`); slot `options`, the list
 *                         of results (`role="listbox"`), where the script appends the suggestions
 *                         and the sections and which it hides while nothing matched
 *   suggestions           wrapper for completion chips
 *   suggestion            one chip; slot `text` (may be the root element itself)
 *   section-products,
 *   section-categories,
 *   section-manufacturers one result section each, heading baked in; slot `rows`
 *   row                   one result; slots `link`, `title`, `description`. The script
 *                         removes `href` on unrouted rows and stamps `data-unrouted`;
 *                         it stamps `data-section` with the wire section name and
 *                         `data-active` on the keyboard-highlighted element, which
 *                         also gets an `id` (when it has none) and `aria-selected`
 *                         so the input can name it in `aria-activedescendant`.
 *   empty                 the no-results notice, shown in the panel beside the list, never in it
 *   status                the words a screen reader reads out: placed once beside the input,
 *                         out of sight, before any search, and filled with
 *                         `data-search-enhance-count` (%d, the results shown) or, when nothing
 *                         matched, `data-search-enhance-none`
 *
 * A listbox may hold options only, so every wrapper and heading between the list and
 * its options is `role="presentation"`. An override that adds one must do the same. An
 * override made before the list had a slot of its own keeps its panel as the list, and the
 * no-results notice inside it, until it is made again from this layout.
 *
 * @since  2.0.0
 */
?>
<template data-search-enhance-template="panel">
	<div class="alfa-app search-enhance" hidden>
		<div class="search-options" role="listbox" data-search-enhance-slot="options"
			aria-label="<?php echo htmlspecialchars(Text::_('COM_ALFA_SEARCH_RESULTS_LABEL'), ENT_QUOTES, 'UTF-8'); ?>"></div>
	</div>
</template>

<template data-search-enhance-template="suggestions">
	<div class="search-suggestions" role="presentation"></div>
</template>

<template data-search-enhance-template="suggestion">
	<button type="button" class="search-suggestion" role="option" data-search-enhance-slot="text"></button>
</template>

<template data-search-enhance-template="section-products">
	<div class="search-section" role="presentation" data-section="products">
		<h3 class="search-section-title" role="presentation"><?php echo Text::_('COM_ALFA_SEARCH_PRODUCTS_HEADING'); ?></h3>
		<div class="search-section-rows" role="presentation" data-search-enhance-slot="rows"></div>
	</div>
</template>

<template data-search-enhance-template="section-categories">
	<div class="search-section" role="presentation" data-section="categories">
		<h3 class="search-section-title" role="presentation"><?php echo Text::_('COM_ALFA_SEARCH_CATEGORIES_HEADING'); ?></h3>
		<div class="search-section-rows" role="presentation" data-search-enhance-slot="rows"></div>
	</div>
</template>

<template data-search-enhance-template="section-manufacturers">
	<div class="search-section" role="presentation" data-section="manufacturers">
		<h3 class="search-section-title" role="presentation"><?php echo Text::_('COM_ALFA_SEARCH_MANUFACTURERS_HEADING'); ?></h3>
		<div class="search-section-rows" role="presentation" data-search-enhance-slot="rows"></div>
	</div>
</template>

<template data-search-enhance-template="row">
	<a class="search-row" role="option" data-search-enhance-slot="link">
		<span class="search-row-title" data-search-enhance-slot="title"></span>
		<span class="search-row-desc" data-search-enhance-slot="description"></span>
	</a>
</template>

<template data-search-enhance-template="empty">
	<p class="search-empty"><?php echo Text::_('COM_ALFA_SEARCH_NO_RESULTS'); ?></p>
</template>

<template data-search-enhance-template="status">
	<p class="alfa-app search-enhance-status" role="status"
		data-search-enhance-count="<?php echo htmlspecialchars(Text::_('COM_ALFA_SEARCH_RESULTS_COUNT'), ENT_QUOTES, 'UTF-8'); ?>"
		data-search-enhance-none="<?php echo htmlspecialchars(Text::_('COM_ALFA_SEARCH_NO_RESULTS'), ENT_QUOTES, 'UTF-8'); ?>"></p>
</template>
