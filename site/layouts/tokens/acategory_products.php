<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * One {acategory 31 show=products} variable in a text: the category's first products, in the order asked (the
 * category's own when the variable names none), as a grid of the cards the shop's lists draw, then a link to the
 * category's page unless the variable says link=0.
 *
 * Overridable as html/layouts/com_alfa/tokens/acategory_products.php.
 *
 * @var array{categoryId: int, name: string, link: string, cards: list<string>, showLink: bool} $displayData
 *      categoryId  The category.
 *      name        Its name in the page's language.
 *      link        Its page's address.
 *      cards       Its first products' cards, HTML, in order; never empty.
 *      showLink    Whether the link to the category is drawn.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$name = $displayData['name'] !== '' ? $displayData['name'] : '#' . (int) $displayData['categoryId'];
?>
<div class="alfa-products">
    <div class="list-container">
        <?php echo implode("\n", $displayData['cards']); ?>
    </div>
    <?php if ($displayData['showLink']) : ?>
    <p class="products-more">
        <a href="<?php echo htmlspecialchars($displayData['link'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo Text::sprintf('COM_ALFA_VARIABLE_CATEGORY_LINK', htmlspecialchars($name, ENT_QUOTES, 'UTF-8')); ?></a>
    </p>
    <?php endif; ?>
</div>
