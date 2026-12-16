<?php

/**
 * @package    Easy Articles
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The CSS variables a style setting stands for, on a line of their own in small type
 * under its description: "CSS: --name", the names as code. They come from the
 * module's XML and its card look settings, never from a language string, so no
 * translation touches them. A Style tab row draws it (layouts/cssline) and so does
 * the card look editor (layouts/field/cardlook.php). It takes the description's own
 * classes, so it shows and hides with Joomla's inline help as the description does.
 * Only CSS variables' names are shown: two hyphens, then lower case letters and
 * digits in words joined by single hyphens.
 *
 * @var array $displayData variables (a list, or one text apart by commas), class (the description's classes, '' for none)
 *
 * @since  1.0.0
 */

\defined('_JEXEC') or die;

$given = $displayData['variables'] ?? [];
$variables = array_values(array_filter(
    array_map(static fn (mixed $name): string => trim((string) $name), \is_array($given) ? $given : explode(',', (string) $given)),
    static fn (string $name): bool => preg_match('/^--[a-z0-9]+(?:-[a-z0-9]+)*$/', $name) === 1,
));

if ($variables === []) {
    return;
}

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$class = trim((string) ($displayData['class'] ?? ''));
?>
<div<?php echo $class !== '' ? ' class="' . $esc($class) . '"' : ''; ?>>
    <small class="form-text">CSS: <?php echo implode(', ', array_map(static fn (string $name): string => '<code>' . $esc($name) . '</code>', $variables)); ?></small>
</div>
