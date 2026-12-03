<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * One variable of the Variables panel beside a page section's editor: its name, which puts the variable where the
 * editor's cursor is, and its other forms beside it (value, name, description), each putting its own. Joomla's editor
 * buttons script does the putting: each button carries Joomla's insert action and the text to put.
 * Overridable as html/layouts/com_alfa/pagesection/variable.php.
 *
 * @var array{label: string, token: string, forms?: list<array{label: string, token: string}>, search?: string} $displayData
 *      label   The variable's name, as the panel shows it.
 *      token   The variable as it is put in the text, {afield 3}.
 *      forms   Its other forms: show=value, show=label, show=content.
 *      search  Words the panel's search finds it by, besides its name and its token.
 */

\defined('_JEXEC') or die;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$insert = static fn (string $token): string => $esc((string) json_encode(['content' => $token], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
$search = mb_strtolower($displayData['label'] . ' ' . $displayData['token'] . ' ' . ($displayData['search'] ?? ''), 'UTF-8');
?>
<div class="alfa-variable" data-variable-search="<?php echo $esc($search); ?>">
    <button type="button" class="btn btn-sm btn-outline-primary alfa-variable-main"
            data-joomla-editor-button-action="insert" data-joomla-editor-button-options="<?php echo $insert($displayData['token']); ?>"
            title="<?php echo $esc($displayData['token']); ?>"><?php echo $esc($displayData['label']); ?></button>
    <?php foreach ($displayData['forms'] ?? [] as $form) : ?>
        <button type="button" class="btn btn-sm btn-link alfa-variable-form"
                data-joomla-editor-button-action="insert" data-joomla-editor-button-options="<?php echo $insert($form['token']); ?>"
                title="<?php echo $esc($form['token']); ?>"><?php echo $esc($form['label']); ?></button>
    <?php endforeach; ?>
</div>
