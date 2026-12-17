<?php

/**
 * A MEDIA CARD SAYS ITS TYPE IN THE ADMINISTRATOR'S LANGUAGE, AND ITS PATH BOX SHOWS THE FILE NAME.
 *
 * The card's type badge printed the stored type upper-cased (IMAGE, URL), in English on a Greek screen. Its path box,
 * as wide as the card, showed the start of a file's path (images/commerce/items/...) and cut the file name off.
 *
 *   [M1] ★ the badge is a language string for every type: a picture from an address elsewhere (url) a Link, every
 *        other one (a file of the site's, an older one stored with no type) a Picture; nothing upper-cased by code.
 *   [M2] ★ the path box carries the whole path as its tip, and a file's (read only) shows its end, the file name, in
 *        native CSS: the start gives way to an ellipsis, a path that fits is held to the left. An address typed for a
 *        picture from elsewhere stays an ordinary box.
 *   [M3] the minified stylesheet is made from its source; the words are in the language file.
 *   [M4] ★ deleting a card asks about a link or an image, by the card's own type, and after every delete, of a card
 *        saved or not, the gallery is looked at again: with none left it says so in the words, and with the picture,
 *        the page drew an empty one with, which the page keeps aside once.
 *
 * Reads files only: nothing is written. Checked in headless Chrome too: a long path shows "...photo-name-final.jpg",
 * a short one "images/short.jpg" at the left; a saved picture, a saved link and a new link deleted one after the other
 * ask "image", "link", "link", and the words of an empty gallery are there after the last one alone.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/media-card-words-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "A media card says its type in the administrator's language and shows its file name\n" . str_repeat('=', 70) . "\n";

$admin = JPATH_ADMINISTRATOR . '/components/com_alfa';
$read = static fn (string $path): string => is_file($path) ? (string) file_get_contents($path) : '';
$card = $read($admin . '/layouts/mediazone/item.php');
$styles = $read(JPATH_ROOT . '/media/com_alfa/css/admin/mediazone.css');
$words = $read($admin . '/languages/en-GB/com_alfa.ini') ?: $read(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini');
$helper = $read($admin . '/src/Helper/MediaHelper.php');

if ($card === '' || $styles === '') {
    fwrite(STDERR, "The component's files are not where an installed com_alfa keeps them.\n");
    exit(2);
}

echo "M1 the type badge\n";
$check('[M1] ★ nothing upper-cased by code', str_contains($card, 'strtoupper('), false);
$check('[M1] ★ a Link for an address elsewhere, a Picture for every other', str_contains($card, "\$typeName = Text::_(\$type === 'url' ? 'COM_ALFA_MEDIA_TYPE_URL' : 'COM_ALFA_MEDIA_TYPE_IMAGE');"), true);
$check('[M1] the badge prints it, escaped', str_contains($card, "<?= htmlspecialchars(\$typeName, ENT_QUOTES, 'UTF-8'); ?></span>"), true);
preg_match("/public const TYPES = \\[([^\\]]*)\\];/", $helper, $types);
$check('[M1] the types a card can have are the two named', $types[1] ?? '', "'image', 'url'");

echo "\nM2 the path box\n";
$check('[M2] ★ the whole path is its tip', (bool) preg_match('/class="form-control media-source-input"\s+title="<\?= \$source; \?>"/', $card), true);
$rule = preg_match('/:where\(\.alfa-app\) \.media-source-input\[readonly\] \{([^}]*)\}/', $styles, $found) ? $found[1] : '';
$check('[M2] ★ a file\'s box shows its end, the start an ellipsis, a short one at the left', [str_contains($rule, 'direction: rtl;'), str_contains($rule, 'text-overflow: ellipsis;'), str_contains($rule, 'text-align: left;')], [true, true, true]);
$check('[M2] only the read only box: an address typed stays an ordinary box', [str_contains($card, "<?= \$type !== 'url' ? 'readonly' : ''; ?>"), preg_match_all('/\.media-source-input(?!\[readonly\])/', $styles)], [true, 0]);

echo "\nM3 built, and the words\n";
$check('[M3] the minified stylesheet has the rule', str_contains($read(JPATH_ROOT . '/media/com_alfa/css/admin/mediazone.min.css'), '.media-source-input[readonly]{direction:rtl'), true);

foreach (['COM_ALFA_MEDIA_TYPE_IMAGE', 'COM_ALFA_MEDIA_TYPE_URL', 'COM_ALFA_MEDIA_DELETE_CONFIRM', 'COM_ALFA_MEDIA_DELETE_LINK_CONFIRM'] as $key) {
    $check("[M3] {$key} is in the language file", (bool) preg_match('/^' . $key . '="[^"]+"$/m', $words), true);
}

echo "\nM4 deleting a card\n";
$grid = $read($admin . '/layouts/mediazone/grid.php');
$script = $read(JPATH_ROOT . '/media/com_alfa/js/admin/mediazone.js');
$built = $read(JPATH_ROOT . '/media/com_alfa/js/admin/mediazone.min.js');
$check('[M4] ★ the question is by the card\'s type, and both are handed to the script', [
    (bool) preg_match("/typeInputSelector\)\?\.value === 'url'\s*\? this\.getText\(this\.config\.messages\.deleteLinkConfirm/", $script),
    str_contains($grid, "Text::script('COM_ALFA_MEDIA_DELETE_CONFIRM');"), str_contains($grid, "Text::script('COM_ALFA_MEDIA_DELETE_LINK_CONFIRM');"),
], [true, true, true]);
$remove = preg_match('/\n        removeCard\(card, isNew\) \{(.*?)\n        \},/s', $script, $found) ? $found[1] : '';
$check('[M4] ★ a delete of either kind of card ends with the look at the gallery', (bool) preg_match('/\n            \}\s*this\.updatePlaceholder\(\);\s*$/', $remove), true);
$check('[M4] ★ an empty gallery is drawn from one text, by the page and by the script', [
    substr_count($grid, 'class="media-placeholder"'), substr_count($grid, '<?= $emptyHtml; ?>'), str_contains($grid, '<template data-media-empty><?= $emptyHtml; ?></template>'), str_contains($script, 'empty.content.cloneNode(true)'),
], [1, 2, true, true]);
$check('[M4] the minified script has both', [str_contains($built, 'COM_ALFA_MEDIA_DELETE_LINK_CONFIRM'), str_contains($built, '[data-media-empty]')], [true, true]);

echo "\nmedia card words: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
