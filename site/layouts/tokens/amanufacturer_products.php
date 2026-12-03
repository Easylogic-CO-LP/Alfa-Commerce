<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * One {amanufacturer 3 show=products} variable in a text: the manufacturer's first products, of every category, in the
 * order asked (the shop's own when the variable names none) after the filters it names, as a grid of the cards the
 * shop's lists draw, then a link to the list of all the manufacturer's products, with the grid's filters and order,
 * unless the variable says link=0. The link is worded COM_ALFA_VARIABLE_MANUFACTURER_LINK, "All products of Brembo".
 *
 * Overridable as html/layouts/com_alfa/tokens/amanufacturer_products.php.
 *
 * @var array{manufacturerId: int, name: string, link: string, cards: list<string>, showLink: bool} $displayData
 *      manufacturerId  The manufacturer.
 *      name            Its name in the page's language.
 *      link            The address of the list of its products, filtered and sorted as the grid (not escaped).
 *      cards           Its first products' cards, HTML, in order; never empty.
 *      showLink        Whether the link is drawn.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$name = $displayData['name'] !== '' ? $displayData['name'] : '#' . (int) $displayData['manufacturerId'];
?>
<div class="alfa-products">
    <div class="list-container">
        <?php echo implode("\n", $displayData['cards']); ?>
    </div>
    <?php if ($displayData['showLink']) : ?>
    <p class="products-more">
        <a href="<?php echo htmlspecialchars($displayData['link'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo Text::sprintf('COM_ALFA_VARIABLE_MANUFACTURER_LINK', htmlspecialchars($name, ENT_QUOTES, 'UTF-8')); ?></a>
    </p>
    <?php endif; ?>
</div>
