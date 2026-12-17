<?php
/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Helper\Layout;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

$app = Factory::getApplication();
$params = $app->getParams();

$wa = $this->document->getWebAssetManager();
$wa->useScript('com_alfa.list');

// The cards' files, the one list every place that draws the shop's cards loads (CardAssets), the buying scripts only
// for cards that sell: in catalogue-only mode a card has no buy form, as its item says ($item->sellsOnline, the first
// card answering for the page); a page with no card asks the shop's switch.
$firstCard = \is_array($this->items) && $this->items !== [] ? reset($this->items) : null;
\Alfa\Component\Alfa\Site\Helper\CardAssets::cards(
    document: $this->document,
    sells: \is_object($firstCard) ? (bool) ($firstCard->sellsOnline ?? true) : \Alfa\Component\Alfa\Site\Helper\ShopMode::sellsOnline(),
);

// NO search assets load here, on purpose. The enhancement widget loads in the
// `list.filter_form` layout, beside the input that declares `data-search-enhance`. A consumer
// of the attribution belongs to the engine that issued the handle, which loads it from its
// own media when the view announces the result set (onAlfaResultSetRender). This template
// only DECLARES the attribution, through the view's two calls; declaring is data-only and
// engine-neutral.

// Price display settings, resolved per user group by the view. To change what the
// price layout shows on this page, override with an Alfa\Component\Alfa\Site\Helper\
// PriceSettings preset (minimal(), or the make() builder with each figure's one
// name, such as final_price); the full API is documented in the manual.
$priceSettings = $this->priceSettings;

// One h1 per page: the page heading when it shows, the category title then an h2; else the title is the h1.
$titleTag = $this->showPageHeading ? 'h2' : 'h1';
?>

<?php if ($this->showPageHeading) : ?>
<div class="page-header">
    <h1><?php echo $this->escape($this->params->get('page_heading')); ?></h1>
</div>
<?php endif; ?>

<?php if ($this->showCategoryTitle) : ?>
<<?php echo $titleTag; ?> class="category-title"><?php echo $this->escape($this->category->name); ?></<?php echo $titleTag; ?>>
<?php endif; ?>

<?php // The category's description as the site's content plugins left it (the view runs them on the editor's saved
      // text, in the context com_alfa.category), as the manufacturer page prints its own. ?>
<?php if ($this->showCategoryDescription) : ?>
<div class="category-description"><?php echo $this->category->desc; ?></div>
<?php endif; ?>

<?php // Subcategory strip. Gone entirely once a filter has replaced the category
      // context, when the merchant asked for that (hide_categories_when_filtered):
      // the view already left $this->categories empty, so an overriding sub-template
      // that reads it directly obeys the setting without knowing about it. ?>
<?php if ($this->showCategories): ?>
<?php echo $this->loadTemplate($this->listCategoriesTpl); ?>
<?php endif; ?>

<?php if ($this->showFilters): ?>
<?php echo Layout::render('list.filter_form', ['view' => $this]); ?>
<?php endif; ?>

<?php // The visitor's own prices are being prepared: the list did not sort or narrow by a price, said so the order or
      // an empty list is not taken for the shop's answer. The prices on the cards are the visitor's own already. ?>
<?php if ($this->pricesPending) : ?>
<p class="list-prices-notice" role="status"><?php echo Text::_('COM_ALFA_ITEMS_PRICES_PENDING'); ?></p>
<?php endif; ?>

<?php // THE RESULTS REGION: the pagination and the list. Focusable by its markup (tabindex -1),
      // which an override keeps or drops; list-form.js brings it into view, with the filter form right above it,
      // after a filter swap (alfa:results:updated) and on a page the view marks (data-results-reveal: a later page, a
      // submitted filter), and focuses it on such a page. Named by the results counter, so the focus announces how many products show;
      // after its swap a filters module's status line says the same name, the focus staying on the shopper's control. ?>
<section data-results tabindex="-1"<?php echo $this->resultsCounter !== '' ? ' aria-labelledby="results-counter"' : ''; ?><?php echo $this->revealResults ? ' data-results-reveal' : ''; ?>>
    <?php if ($this->resultsCounter !== '') : ?>
    <span id="results-counter" hidden><?php echo $this->escape($this->resultsCounter); ?></span>
    <?php endif; ?>
    <?php // More products matched the search than one search lists: said where the results are, inside the region a
          // filter swaps, so it always speaks of the list shown. ?>
    <?php if ($this->searchLimit !== null) : ?>
    <p class="search-limited" data-search-limited><?php echo Text::sprintf('COM_ALFA_ITEMS_SEARCH_LIMITED', (int) $this->searchLimit); ?></p>
    <?php endif; ?>
    <?php // The shop is building its search index and this search could not read every product yet: said there too, so
          // a short list is not taken for the shop's whole answer. ?>
    <?php if ($this->searchPartial) : ?>
    <p class="list-search-notice" data-search-partial><?php echo Text::_('COM_ALFA_ITEMS_SEARCH_PARTIAL'); ?></p>
    <?php endif; ?>
    <?php // No products: the list's own sentence for none, never Joomla's counter of a range ("1 - 0 / 0 items"),
          // which its pagination layout prints whatever the total. ?>
    <?php if ((int) $this->pagination->total === 0) : ?>
    <p class="list-empty" data-list-empty><?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?></p>
    <?php else : ?>
    <?php echo $this->pagination->getListFooter(); ?>
    <?php endif; ?>
    <?php
    // CLICK ATTRIBUTION IS DECLARED, NEVER INFERRED, and only through the view's two calls:
    // resultSetAttributes() on the container (the handle and the shown order, once for
    // the result set), resultAttributes() on each card (its global position). With no handle
    // neither renders anything. An override keeps these two calls.
    //
    // The offset makes the rank GLOBAL: without it page 2 would report positions 1-25 again
    // and every ranking projection built on this data would be wrong in a way nobody notices.
    $positionOffset = (int) ($this->pagination->limitstart ?? 0);
    $position = $positionOffset;
    ?>
    <div class="list-container items-list"<?php echo $this->resultSetAttributes(); ?>>
        <?php foreach ($this->items as $item) : ?>
            <?php // ONE overridable card sub-template ("item" slot), shared with the
                  // single-card reload. Chain per row: item -> category -> menu/global. ?>
            <?php $this->item = $item; $this->itemPosition = ++$position; ?>
            <?php echo $this->loadTemplate($this->cardTplFor($item)); ?>
        <?php endforeach; ?>
    </div>
    <?php if ((int) $this->pagination->total > 0) : ?>
    <?php echo $this->pagination->getListFooter(); ?>
    <?php endif; ?>
</section>
