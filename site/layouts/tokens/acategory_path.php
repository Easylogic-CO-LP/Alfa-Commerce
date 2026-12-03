<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * One {acategory 31 show=path} variable in a text: the categories from the top down to category 31, the category
 * itself last, each a link to its page, between separators hidden from screen readers. The parts and the separators
 * carry the classes of a category card's path, so one stylesheet styles both. The separator is the language string
 * COM_ALFA_VARIABLE_CATEGORY_PATH_SEPARATOR (a character or an HTML entity, &rsaquo; as shipped).
 *
 * Overridable as html/layouts/com_alfa/tokens/acategory_path.php.
 *
 * @var array{categoryId: int, parts: list<array{id: int, name: string, link: string}>} $displayData
 *      categoryId  The category the path leads to.
 *      parts       The categories from the top-level one down to it, it last; never empty. Each: its id, its name in
 *                  the page's language, its page's address (not escaped).
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$separator = $escape(html_entity_decode(Text::_('COM_ALFA_VARIABLE_CATEGORY_PATH_SEPARATOR'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
?>
<nav class="category-trail">
    <?php foreach ($displayData['parts'] as $depth => $part) : ?>
    <?php if ($depth > 0) : ?>
    <span class="category-path-sep" aria-hidden="true"><?php echo $separator; ?></span>
    <?php endif; ?>
    <a class="category-path-part" data-depth="<?php echo $depth + 1; ?>" href="<?php echo $escape($part['link']); ?>"><?php echo $escape($part['name'] !== '' ? $part['name'] : '#' . $part['id']); ?></a>
    <?php endforeach; ?>
</nav>
