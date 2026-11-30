<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * The note above the Countries/Regions list: a download of names that failed or still waits, said plainly with what to
 * do; then, collapsed, how countries and regions work, with an example; then the line that names where the names come
 * from and under which licence. An administrator template overrides it in html/layouts/com_alfa/places/note.php.
 *
 * @var array $displayData version (the list applied), source (its source and licence), whole (the countries whose
 *                         regions need no download), languages (each with language, its label, and state: in, pending,
 *                         failed with its reason, or english).
 */

$version = (string) ($displayData['version'] ?? '');
$source = (string) ($displayData['source'] ?? '');
$whole = array_map('strval', (array) ($displayData['whole'] ?? []));
$languages = (array) ($displayData['languages'] ?? []);
$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php foreach ($languages as $language) : ?>
    <?php if (($language['state'] ?? '') === 'failed') : ?>
        <div class="alert alert-warning" data-places-names="failed">
            <?php echo Text::sprintf('COM_ALFA_PLACES_NOTE_NAMES_FAILED', $escape((string) $language['language']), $escape((string) $language['reason'])); ?>
        </div>
    <?php elseif (($language['state'] ?? '') === 'pending') : ?>
        <div class="alert alert-info" data-places-names="pending">
            <?php echo Text::sprintf('COM_ALFA_PLACES_NOTE_NAMES_PENDING', $escape((string) $language['language'])); ?>
        </div>
    <?php endif; ?>
<?php endforeach; ?>
<details class="mb-3" data-places-note>
    <summary style="cursor:pointer;font-weight:600;">
        <span class="icon-info-circle" aria-hidden="true"></span>
        <?php echo Text::_('COM_ALFA_PLACES_NOTE_TITLE'); ?>
    </summary>
    <div class="mt-2">
        <p><?php echo Text::_('COM_ALFA_PLACES_NOTE_BODY'); ?></p>
        <p><?php echo Text::sprintf('COM_ALFA_PLACES_NOTE_EXAMPLE', $escape($whole === [] ? Text::_('COM_ALFA_PLACES_NOTE_WHOLE_NONE') : implode(', ', $whole))); ?></p>
        <p><?php echo Text::_('COM_ALFA_PLACES_NOTE_NAMES'); ?></p>
        <?php foreach ($languages as $language) : ?>
            <?php if (($language['state'] ?? '') === 'english') : ?>
                <p><?php echo Text::sprintf('COM_ALFA_PLACES_NOTE_NAMES_ENGLISH', $escape((string) $language['language'])); ?></p>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</details>
<?php if ($source !== '') : ?>
    <p class="small text-muted" data-places-credit><?php echo Text::sprintf('COM_ALFA_PLACES_NOTE_CREDIT', $escape($source), $escape($version)); ?></p>
<?php endif; ?>
