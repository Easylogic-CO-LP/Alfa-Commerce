<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * One {alfacategory} token in a text: the category's first products, in the category's own order, as a grid of the
 * cards the shop's lists draw, then a link to the category's page. A template overrides it as
 * html/plg_content_alfaitems/category.php.
 *
 * @var array{categoryId: int, name: string, link: string, cards: list<string>} $displayData
 *      categoryId  The category.
 *      name        Its name in the page's language.
 *      link        Its page's address.
 *      cards       Its first products' cards, HTML, in its order; never empty.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$name = $displayData['name'] !== '' ? $displayData['name'] : '#' . (int) $displayData['categoryId'];
?>
<div class="alfa-products">
    <div class="list-container">
        <?php echo implode("\n", $displayData['cards']); ?>
    </div>
    <p class="products-more">
        <a href="<?php echo htmlspecialchars($displayData['link'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo Text::sprintf('PLG_CONTENT_ALFAITEMS_CATEGORY_LINK', htmlspecialchars($name, ENT_QUOTES, 'UTF-8')); ?></a>
    </p>
</div>
