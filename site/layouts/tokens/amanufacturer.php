<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * One {amanufacturer} variable shown as manufacturer cards: {amanufacturer 3}, or {amanufacturer 3,5,9} in the order
 * written. Each card is a link to the manufacturer's page holding its logo, then its name. logo=0 leaves the logo out,
 * name=0 the name; a card with no logo to show (logo=0, or a manufacturer without one) keeps its name, so a card is
 * never an empty link. The logo's alt is "" when the name is shown beside it, else the name.
 *
 * Overridable as html/layouts/com_alfa/tokens/amanufacturer.php.
 *
 * @var array{manufacturerIds: list<int>, cards: list<array{id: int, name: string, link: string, logo: string}>, logo: bool, name: bool} $displayData
 *      manufacturerIds  The manufacturers the variable names, in the order written.
 *      cards            The cards, in order; never empty. Each: the manufacturer's id, its name in the page's language,
 *                       its page's address (not escaped), its logo's address ('' when it has none or the variable does
 *                       not ask).
 *      logo             Whether the variable shows the logos (not logo=0).
 *      name             Whether the variable shows the names (not name=0).
 */

\defined('_JEXEC') or die;

$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
?>
<ul class="manufacturer-cards">
    <?php foreach ($displayData['cards'] as $card) : ?>
    <?php
    $name = $card['name'] !== '' ? $card['name'] : '#' . (int) $card['id'];
    $logo = $displayData['logo'] ? $card['logo'] : '';
    $named = $displayData['name'] || $logo === '';
    ?>
    <li class="manufacturer-card" data-manufacturer="<?php echo (int) $card['id']; ?>">
        <a class="manufacturer-card-link" href="<?php echo $escape($card['link']); ?>">
            <?php if ($logo !== '') : ?>
            <span class="manufacturer-logo"><img src="<?php echo $escape($logo); ?>" alt="<?php echo $named ? '' : $escape($name); ?>" loading="lazy"></span>
            <?php endif; ?>
            <?php if ($named) : ?>
            <span class="manufacturer-name"><?php echo $escape($name); ?></span>
            <?php endif; ?>
        </a>
    </li>
    <?php endforeach; ?>
</ul>
