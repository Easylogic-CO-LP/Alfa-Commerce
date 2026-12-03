<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * One {acategory 31 show=products} variable in a text: the category's first products, in the order asked (the
 * category's own when the variable names none) after the filters it names, as a grid of the cards the shop's lists
 * draw, then a link to the category's page unless the variable says link=0. The link carries the filters and the order
 * the grid was read with, so it opens the whole list the grid shows the start of: {acategory 31 show=products count=4
 * manufacturer=3} links to category 31's page with manufacturer 3 ticked. {acategory all show=products} is the whole
 * shop's: category 0, its link the shop's products page, worded COM_ALFA_VARIABLE_ALL_PRODUCTS_LINK.
 *
 * Overridable as html/layouts/com_alfa/tokens/acategory_products.php.
 *
 * @var array{categoryId: int, name: string, link: string, cards: list<string>, showLink: bool} $displayData
 *      categoryId  The category, 0 for the whole shop.
 *      name        Its name in the page's language; '' for the whole shop.
 *      link        Its page's address with the grid's filters and order, routed, not escaped.
 *      cards       Its first products' cards, HTML, in order; never empty.
 *      showLink    Whether the link to the category is drawn.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$name = $displayData['name'] !== '' ? $displayData['name'] : '#' . (int) $displayData['categoryId'];
$words = (int) $displayData['categoryId'] === 0
    ? Text::_('COM_ALFA_VARIABLE_ALL_PRODUCTS_LINK')
    : Text::sprintf('COM_ALFA_VARIABLE_CATEGORY_LINK', htmlspecialchars($name, ENT_QUOTES, 'UTF-8'));
?>
<div class="alfa-products">
    <div class="list-container">
        <?php echo implode("\n", $displayData['cards']); ?>
    </div>
    <?php if ($displayData['showLink']) : ?>
    <p class="products-more">
        <a href="<?php echo htmlspecialchars($displayData['link'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo $words; ?></a>
    </p>
    <?php endif; ?>
</div>
