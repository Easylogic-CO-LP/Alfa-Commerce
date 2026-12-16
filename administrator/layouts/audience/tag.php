<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * Who sees a product or a category, as a small neutral tag under its name in the Products and the Categories lists,
 * only when not everyone does (AudienceTags::read()): Joomla's users icon (never the lock, which Joomla's lists show
 * for a record someone has open), the user groups by title and the customers by name, two at most, then how many more;
 * the main category when the lists come from it; every name, list by list, in its title. The icon is hidden from
 * screen readers, which read the words beside it.
 *
 *   own user groups Super Users                      -> [users] Super Users
 *   its main category Clothes for Wholesale           -> [users] Wholesale (from the category Clothes)
 *   own customers Anna, Maria, Nikos, Zoe             -> [users] Anna, Maria +2
 *
 * Override at html/layouts/com_alfa/audience/tag.php.
 *
 * @var array $displayData ['audience' => array{users: array{from: string, names: list<string>}, groups: array{from: string, names: list<string>}, category: string}|null]
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$audience = $displayData['audience'] ?? null;

if (!is_array($audience)) {
    return;
}

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$names = [];
$lines = [];
$sources = [];

// The user groups first, then the customers, as the title lists them.
foreach (['groups' => 'COM_ALFA_AUDIENCE_GROUPS', 'users' => 'COM_ALFA_AUDIENCE_USERS'] as $dimension => $key) {
    $list = $audience[$dimension] ?? ['from' => 'none', 'names' => []];

    if ($list['from'] === 'none' || $list['names'] === []) {
        continue;
    }

    array_push($names, ...$list['names']);
    $sources[] = $list['from'];
    $line = Text::sprintf($key, implode(', ', $list['names']));
    $lines[] = $list['from'] === 'category' ? Text::sprintf('COM_ALFA_AUDIENCE_FROM_CATEGORY', $line, (string) $audience['category']) : $line;
}

if ($names === []) {
    return;
}

$shown = implode(', ', array_slice($names, 0, 2)) . (count($names) > 2 ? ' +' . (count($names) - 2) : '');

if (in_array('category', $sources, true)) {
    $shown = Text::sprintf(
        in_array('own', $sources, true) ? 'COM_ALFA_AUDIENCE_PARTLY_FROM_CATEGORY' : 'COM_ALFA_AUDIENCE_FROM_CATEGORY',
        $shown,
        (string) $audience['category'],
    );
}

// A customer of the list who is also in one of the groups: both lists hold, each must admit him.
if (count($sources) === 2) {
    $lines[] = Text::_('COM_ALFA_AUDIENCE_BOTH');
}
?>
<div class="audience-tag" title="<?php echo $esc(Text::_('COM_ALFA_AUDIENCE_ONLY') . "\n" . implode("\n", $lines)); ?>">
    <span class="icon-users" aria-hidden="true"></span>
    <span><span class="visually-hidden"><?php echo Text::_('COM_ALFA_AUDIENCE_ONLY'); ?> </span><?php echo $esc($shown); ?></span>
</div>
