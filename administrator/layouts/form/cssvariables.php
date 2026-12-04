<?php

/**
 * The CSS variables a style setting stands for, on a line of their own in small type under its description:
 * "CSS: --name", the names as code. They come from the field's XML, never from a language string, so no translation
 * touches them. Every extension of the package draws the line with this layout: a style field's row
 * (form.stylefield) and a field that draws its own rows (a module's card look). It takes the description's own
 * classes, so it shows and hides with Joomla's inline help as the description does.
 *
 * Display data:
 *   variables  list<string>  The variables' names.
 *   class      string        The description's classes (Joomla's inline help), '' for none.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * @since  2.3.0
 */

\defined('_JEXEC') or die;

$variables = array_values(array_filter(array_map('strval', (array) ($displayData['variables'] ?? [])), static fn (string $name): bool => $name !== ''));

if ($variables === []) {
    return;
}

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$class = trim((string) ($displayData['class'] ?? ''));
?>
<div<?php echo $class !== '' ? ' class="' . $esc($class) . '"' : ''; ?>>
    <small class="form-text">CSS: <?php echo implode(', ', array_map(static fn (string $name): string => '<code>' . $esc($name) . '</code>', $variables)); ?></small>
</div>
