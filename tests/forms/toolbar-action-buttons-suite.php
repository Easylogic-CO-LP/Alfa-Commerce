<?php

/**
 * THE ACTION LOOK (btn-action) IS ONLY FOR A TOOLBAR DROPDOWN WHOSE FACE OPENS ITS MENU.
 *
 * A discount rule's Reach was a split button (its face one action, a chevron beside it the menu) drawn with Joomla's
 * btn-action class, which adds the dropdown's own chevron: the button showed three. By the owner's ruling of 4 Dec,
 * Reach is one dropdown holding both actions, as Joomla's Actions and the product's Preview: its face opens the menu,
 * whose first item opens the products it reaches now in the shared window and whose second is Check again, for those
 * who may edit discounts. By the owner's ruling of 9 Dec it is one button for a discount rule, a page section and a
 * label (ReachButton), drawn by the one shared code.
 *
 *   [B1] every toolbar button of the administrator's views and of the shared toolbar buttons drawn with btn-action is a
 *        dropdown whose face opens its menu (toggleSplit(false)); no plain, link or split button is.
 *   [B2] Reach is that dropdown, one for the three (ReachButton): its face Reach with the search icon, its first item
 *        Products it applies to opening the record's Reach list in the shared window under that title, with the
 *        window's scripts; the discount rule, the page section and the label forms add it for a saved record, the rule
 *        then Check again and Try on a product (opening its popup, which the edit screen then draws) only for a user
 *        who may check; a user who may not gets the list alone, in the same dropdown.
 *   [B3] the button's words are in the administrator's language file.
 *
 * Reads files only: nothing is written.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/forms/toolbar-action-buttons-suite.php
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

echo "The action look is only for a toolbar dropdown whose face opens its menu\n" . str_repeat('=', 70) . "\n";

/** The statements of a PHP file, each its code with comments left out and white space made single. */
$statements = static function (string $code): array {
    $out = [];
    $current = '';

    foreach (token_get_all($code) as $token) {
        if (\is_array($token) && \in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        $text = \is_array($token) ? $token[1] : $token;

        if ($text === ';' || $text === '{' || $text === '}') {
            $out[] = trim((string) preg_replace('/\s+/', ' ', $current));
            $current = '';

            continue;
        }

        $current .= $text;
    }

    return array_values(array_filter($out, static fn (string $s): bool => $s !== ''));
};

$views = JPATH_ADMINISTRATOR . '/components/com_alfa/src/View';
$toolbars = JPATH_ADMINISTRATOR . '/components/com_alfa/src/Toolbar';

if (!is_dir($views)) {
    fwrite(STDERR, "The component's files are not where an installed com_alfa keeps them.\n");
    exit(2);
}

$offending = [];
$seen = 0;

$sources = new AppendIterator();
$sources->append(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($views, FilesystemIterator::SKIP_DOTS)));
$sources->append(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($toolbars, FilesystemIterator::SKIP_DOTS)));

foreach ($sources as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }

    foreach ($statements((string) file_get_contents($file->getPathname())) as $statement) {
        if (!str_contains($statement, 'btn-action')) {
            continue;
        }

        $seen++;

        if (!str_contains($statement, '->dropdownButton(') || !str_contains($statement, '->toggleSplit(false)')) {
            $offending[] = basename(\dirname($file->getPathname())) . '/' . $file->getFilename() . ': ' . substr($statement, 0, 120);
        }
    }
}

$check('[B1] the administrator\'s views draw buttons with btn-action', $seen > 0, true);
$check('[B1] each of them is a dropdown whose face opens its menu (toggleSplit(false))', $offending, []);

$joined = static function (string $file) use ($statements): string {
    $out = '';

    foreach ($statements((string) file_get_contents($file)) as $statement) {
        $out .= $statement . " ;\n";
    }

    return $out;
};
$button = $joined($toolbars . '/ReachButton.php');
$discount = $joined($views . '/Discount/HtmlView.php');

$check('[B2] Reach is one dropdown: its face Reach, the search icon, the action look, opening its menu', str_contains($button, "\$menu = \$toolbar->dropdownButton('reach') ->text('COM_ALFA_REACH') ->toggleSplit(false) ->icon('icon-search') ->buttonClass('btn btn-action') ->getChildToolbar() ;"), true);
$check('[B2] its first item opens the record\'s Reach list in the shared window, under that title', str_contains($button, "\$menu->linkButton('reach-list', 'COM_ALFA_REACH_LIST') ->url(Reach::url(kind: \$kind, id: \$id)) ->icon('icon-list') ->attributes(['data-action-frame-link' => '', 'data-frame-title' => htmlspecialchars(Text::_('COM_ALFA_REACH_LIST'), ENT_QUOTES, 'UTF-8')]) ;"), true);
$check('[B2] the button asks for the shared window\'s scripts itself', str_contains($button, "\$wa->useScript('bootstrap.modal') ->useScript('com_alfa.actions') ;"), true);
$adds = [];

foreach (['Discount' => 'DISCOUNT', 'Pagesection' => 'SECTION', 'Label' => 'LABEL'] as $view => $kind) {
    $code = $joined($views . '/' . $view . '/HtmlView.php');
    $adds[$view] = substr_count($code, 'ReachButton::add(toolbar: $this->htmlDocument()->getToolbar(), kind: Reach::' . $kind . ', id: (int) $this->item->id)');
    // A record not saved yet has nothing to reach: the page section and the label add it inside if (!$isNew).
    $adds[$view . ' saved only'] = $view === 'Discount' ? str_contains($code, "if (!\$isNew) ;\n\$this->addReachButton(canCheck: \$canEdit)") : preg_match('/if \(!\$isNew\) ;\n(?:\$menu = )?ReachButton::add\(/', $code) === 1;
}

$check('[B2] the discount rule, the page section and the label forms each add the one button, for a saved record', $adds, ['Discount' => 1, 'Discount saved only' => true, 'Pagesection' => 1, 'Pagesection saved only' => true, 'Label' => 1, 'Label saved only' => true]);
$check('[B2] no view draws a Reach dropdown of its own', array_values(array_filter(
    iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($views, FilesystemIterator::SKIP_DOTS)), false),
    static fn (SplFileInfo $file): bool => $file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), "dropdownButton('reach')"),
)), []);
$check('[B2] the rule\'s second item is Check again, only for a user who may check', str_contains($discount, "\$menu = ReachButton::add(toolbar: \$this->htmlDocument()->getToolbar(), kind: Reach::DISCOUNT, id: (int) \$this->item->id) ;\nif (\$canCheck) ;\n\$menu->basicButton('reach-check', 'COM_ALFA_DISCOUNT_REACH_CHECK_AGAIN') ->icon('icon-refresh') ->attributes(['data-discount-reach-ask' => '']) ;"), true);
$check('[B2] the rule\'s third item is Try on a product, opening its popup, for the same user; the edit screen draws the popup then', [
    str_contains($discount, "\$menu->basicButton('reach-trial', 'COM_ALFA_DISCOUNT_TRIAL') ->icon('icon-eye') ->attributes(['data-bs-toggle' => 'modal', 'data-bs-target' => '#' . self::TRIAL_POPUP]) ;\n\$this->tryOn = true ;"),
    strpos($discount, "'reach-check'") < strpos($discount, "'reach-trial'"),
    str_contains((string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/discount/edit.php'), "if (\$this->tryOn) {\n    \$wa->useScript('com_alfa.discount-trial');"),
], [true, true, true]);
$check('[B2] no split button is left on the rule\'s toolbar', str_contains($discount, 'toggleSplit(true)'), false);

$english = (array) (@parse_ini_file(JPATH_ADMINISTRATOR . '/components/com_alfa/languages/en-GB/com_alfa.ini') ?: @parse_ini_file(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini') ?: []);
$check('[B3] the face says Reach', $english['COM_ALFA_REACH'] ?? null, 'Reach');
$check('[B3] the list item says what it opens', $english['COM_ALFA_REACH_LIST'] ?? null, 'Products it applies to');

echo "\ntoolbar action buttons: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
