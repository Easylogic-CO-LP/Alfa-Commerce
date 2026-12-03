<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * One {acategory} variable shown as category cards: {acategory 31}, {acategory 31,32,33} in the order written, or
 * {acategory 30 show=children} and {acategory 30,40 show=children}, the categories inside them in the tree's order.
 * Each card is a link to the category's page holding the categories above it (from the top down, the category itself
 * not among them), then its name; image=1 puts its picture first, count=1 its number of products after the name.
 *
 * Each part of the path and each separator is an element of its own, the separator hidden from screen readers, so a
 * stylesheet can style or hide any of them. The separator is the language string
 * COM_ALFA_VARIABLE_CATEGORY_PATH_SEPARATOR (a character or an HTML entity, &rsaquo; as shipped), the number
 * COM_ALFA_VARIABLE_CATEGORY_COUNT.
 *
 * Overridable as html/layouts/com_alfa/tokens/acategory.php.
 *
 * @var array{show: string, categoryIds: list<int>, cards: list<array{id: int, name: string, link: string, path: list<array{id: int, name: string}>, image: string, count: int|null}>, image: bool, count: bool} $displayData
 *      show         '' for the cards of the categories named, children for the cards of the categories inside them.
 *      categoryIds  The categories the variable names, in the order written.
 *      cards        The cards, in order; never empty. Each: the category's id, its name in the page's language, its
 *                   page's address (not escaped), the categories above it from the top down (id, name), its picture's
 *                   address ('' when it has none or the variable does not ask), its number of products (null when the
 *                   variable does not ask).
 *      image        Whether the variable asks for the pictures (image=1).
 *      count        Whether the variable asks for the numbers of products (count=1).
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$separator = $escape(html_entity_decode(Text::_('COM_ALFA_VARIABLE_CATEGORY_PATH_SEPARATOR'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
?>
<ul class="category-cards">
    <?php foreach ($displayData['cards'] as $card) : ?>
    <li class="category-card" data-category="<?php echo (int) $card['id']; ?>">
        <a class="category-card-link" href="<?php echo $escape($card['link']); ?>">
            <?php if ($displayData['image'] && $card['image'] !== '') : ?>
            <span class="category-image"><img src="<?php echo $escape($card['image']); ?>" alt="" loading="lazy"></span>
            <?php endif; ?>
            <?php if ($card['path'] !== []) : ?>
            <span class="category-path">
                <?php foreach ($card['path'] as $depth => $part) : ?>
                <?php if ($depth > 0) : ?>
                <span class="category-path-sep" aria-hidden="true"><?php echo $separator; ?></span>
                <?php endif; ?>
                <span class="category-path-part" data-depth="<?php echo $depth + 1; ?>"><?php echo $escape($part['name'] !== '' ? $part['name'] : '#' . $part['id']); ?></span>
                <?php endforeach; ?>
            </span>
            <?php endif; ?>
            <span class="category-name"><?php echo $escape($card['name'] !== '' ? $card['name'] : '#' . $card['id']); ?><?php if ($displayData['count'] && $card['count'] !== null) : ?> <span class="category-count"><?php echo $escape(Text::sprintf('COM_ALFA_VARIABLE_CATEGORY_COUNT', $card['count'])); ?></span><?php endif; ?></span>
        </a>
    </li>
    <?php endforeach; ?>
</ul>
