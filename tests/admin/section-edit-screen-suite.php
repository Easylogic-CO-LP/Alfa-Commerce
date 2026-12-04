<?php

/**
 * A PAGE SECTION'S EDIT SCREEN, LAID OUT AS THE OWNER RULED: WHERE AND ON WHICH PRODUCTS, THEN ITS CONTENT, THEN THE TRIAL
 * IN A POPUP, EVERY HELP TEXT PLAIN.
 *
 * The screen had the title and the key on top, the placement and the editor in one tab, and beside them a sidebar of
 * state, access, the categories, the subcategories switch, the excluded categories, the count and the whole trial
 * (product, visitor, language, Try it): crowded, and its help texts hard to read.
 *
 *   [E1] ★ the title on top with the key beside it, as an article's Title and Alias (the owner's later ruling, G53: the
 *        key had moved to the Publishing options tab, which now starts with the publishing dates).
 *   [E2] ★ the tab Section: the placement (with its checks), the categories, With subcategories, Except in and the count
 *        in the column, state and access alone beside it.
 *   [E3] ★ With subcategories shows only once a category is chosen (showon categories!:): without one the section is
 *        on every product and the switch changes nothing.
 *   [E4] ★ the tab Content right after Section: Try on a product above the editor, the editor with its language tabs
 *        and the Variables panel beside it, nothing else in the tab.
 *   [E5] ★ the trial is a popup, as the order status e-mail's Preview: one button (an eye, Try on a product) opens it;
 *        the edit screen draws it after its form, so the product's picker opens over it; it holds the product, the
 *        visitor, the language, Try it and the answer, in a form of its own; the answer draws the section as the page
 *        does under the result.
 *   [E6] ★ the language tried is the popup's Language list, after the product and the visitor (the owner's later
 *        ruling, G54: G43 had no list, the trial read the editor tab's): the button chooses in it the editor tab open
 *        when it is pressed, Try it posts the list, the task tries it (the default when none is posted, a shop of one
 *        language, which has no list), the answer names it on a line of its own (Language: English).
 *   [E7] ★ every help text on the screen is plain, with one worked example: the five the owner quoted as written
 *        (Title, Key, Categories, With subcategories, Except in), and Placement, Access, Content, the Variables
 *        panel's intro, Start from, the count's note and the trial's, its Language list's among them.
 *   [E8] the minified script is made from its source; the words are in the language file.
 *
 * Reads files only: nothing is written.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/section-edit-screen-suite.php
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

echo "A page section's edit screen: where, then content, the trial in a popup, plain help\n" . str_repeat('=', 70) . "\n";

$admin = JPATH_ADMINISTRATOR . '/components/com_alfa';
$read = static fn (string $path): string => is_file($path) ? (string) file_get_contents($path) : '';
$screen = $read($admin . '/tmpl/pagesection/edit.php');
$form = $read($admin . '/forms/pagesection.xml');
$opener = $read($admin . '/layouts/pagesection/try_open.php');
$popup = $read($admin . '/layouts/pagesection/try.php');
$answer = $read($admin . '/layouts/pagesection/trial.php');
$field = $read($admin . '/src/Field/SectiontrialField.php');
$controller = $read($admin . '/src/Controller/PagesectionController.php');
$trial = $read($admin . '/src/Service/Catalog/SectionTrial.php');
$script = $read(JPATH_ROOT . '/media/com_alfa/js/admin/section-trial.js');
$minified = $read(JPATH_ROOT . '/media/com_alfa/js/admin/section-trial.min.js');
$wordsFile = $read($admin . '/languages/en-GB/com_alfa.ini') ?: $read(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini');
$words = $wordsFile !== '' ? (array) parse_ini_string($wordsFile, false, INI_SCANNER_RAW) : [];

if ($screen === '' || $form === '' || $words === []) {
    fwrite(STDERR, "The component's files are not where an installed com_alfa keeps them.\n");
    exit(2);
}

// The fields a part of the screen draws, in their order: renderField('x') and getInput('x').
$drawn = static function (string $part): array {
    preg_match_all("/(?:renderField|getInput)\\('([a-z_]+)'\\)/", $part, $found);

    return $found[1];
};
// A part of the screen between two markers, '' when the first is missing.
$between = static function (string $from, string $to) use ($screen): string {
    $start = strpos($screen, $from);

    if ($start === false) {
        return '';
    }

    $end = strpos($screen, $to, $start + \strlen($from));

    return substr($screen, $start, $end === false ? null : $end - $start);
};
$tab = static fn (string $name): string => $between("'uitab.addTab', 'myTab', '{$name}'", "'uitab.endTab'");
$top = $between('<form ', "'uitab.startTabSet'");
$sectionTab = $tab('pagesection');
$contentTab = $tab('content');
$publishingTab = $tab('publishing');

echo "E1 the title and the key beside it on top\n";
$check('[E1] ★ on top: the title and the key', $drawn($top), ['title', 'section_key']);
$check('[E1] ★ the Publishing options tab starts with the publishing dates', \array_slice($drawn($publishingTab), 0, 2), ['publish_up', 'publish_down']);

echo "\nE2 the tab Section\n";
$column = substr($sectionTab, (int) strpos($sectionTab, 'col-lg-9'), (int) strpos($sectionTab, 'col-lg-3') - (int) strpos($sectionTab, 'col-lg-9'));
$sidebar = substr($sectionTab, (int) strpos($sectionTab, 'col-lg-3'));
$check('[E2] ★ the column: placement, its checks, categories, With subcategories, Except in, the count', $drawn($column), ['placement', 'checks', 'categories', 'with_subcategories', 'excluded_categories', 'reach']);
$check('[E2] ★ beside it: state and access only', $drawn($sidebar), ['state', 'access']);

echo "\nE3 With subcategories\n";
$check('[E3] ★ shown once a category is chosen', (bool) preg_match('/<field name="with_subcategories"[^>]*showon="categories!:"/s', $form), true);

echo "\nE4 the tab Content\n";
preg_match_all("/'uitab\\.addTab', 'myTab', '([a-z]+)'/", $screen, $tabs);
$check('[E4] ★ the tabs: Section, Content, Publishing options', $tabs[1], ['pagesection', 'content', 'publishing']);
$check('[E4] ★ Content: Try on a product above the editor, the editor, the Variables panel; nothing else', $drawn($contentTab), ['trial', 'body', 'variables']);
$check('[E4] the tab is named Content', [str_contains($contentTab, "Text::_('COM_ALFA_TAB_PAGESECTION_CONTENT', true)"), $words['COM_ALFA_TAB_PAGESECTION_CONTENT'] ?? null], [true, 'Content']);

echo "\nE5 the trial is a popup\n";
$afterForm = substr($screen, (int) strrpos($screen, '</form>'));
$check('[E5] ★ the button: an eye, Try on a product, opening the popup', [
    str_contains($opener, 'data-bs-toggle="modal" data-bs-target="#<?php echo $esc($displayData[\'popup\']); ?>"'),
    str_contains($opener, '<span class="icon-eye" aria-hidden="true"></span> <?php echo Text::_(\'COM_ALFA_PAGESECTION_TRIAL\'); ?>'),
    str_contains($field, "LayoutHelper::render('pagesection.try_open', ["),
    str_contains($field, "'popup' => self::POPUP,"),
], [true, true, true, true]);
$check('[E5] ★ the popup is drawn after the form, with the product, the visitor and the language', [
    str_contains($afterForm, "LayoutHelper::render('pagesection.try', ["),
    str_contains($afterForm, "'popup' => SectiontrialField::POPUP,"),
    str_contains($afterForm, "'fields' => \$this->form->renderField('trial_item') . \$this->form->renderField('trial_visitor') . \$this->form->renderField('trial_language'),"),
    substr_count($screen, "renderField('trial_item')") + substr_count($screen, "renderField('trial_visitor')") + substr_count($screen, "renderField('trial_language')"),
], [true, true, true, 3]);
$check('[E5] ★ the popup: Joomla\'s Bootstrap modal, a form of its own with the help, the fields, Try it and the answer', [
    str_contains($popup, "HTMLHelper::_('bootstrap.renderModal', \$displayData['popup'], ['title' => Text::_('COM_ALFA_PAGESECTION_TRIAL')], \$body);"),
    (bool) preg_match('/<form class="alfa-section-trial form-vertical p-3" data-section-trial onsubmit="return false">.*COM_ALFA_PAGESECTION_TRIAL_HELP.*\$displayData\[\'fields\'\].*data-section-trial-run.*data-section-trial-answer.*<\/form>/s', $popup),
], [true, true]);
$check('[E5] the answer draws the section as the page does, under the result', (bool) preg_match('/<div class="card card-body small mb-2">\s*<\?php if \(\$displayData\[\'title\'\] !== \'\'\) : \?>/', $answer), true);
$check('[E5] the script posts the popup\'s product and visitor with the section as the form holds it', [
    str_contains($script, 'const data = new FormData(form);'),
    str_contains($script, "new FormData(trial).forEach((value, name) => {\n                data.set(name, value);"),
], [true, true]);

echo "\nE6 the language tried: the popup's list, starting on the editor tab\n";
$check('[E6] ★ a Language list in the popup, after the product and the visitor, with its words', [
    str_contains($form, '<field name="trial_language" type="sectiontriallanguage" filter="unset"'),
    is_file($admin . '/src/Field/SectiontriallanguageField.php'),
    str_contains($screen, "\$this->form->renderField('trial_item') . \$this->form->renderField('trial_visitor') . \$this->form->renderField('trial_language')"),
    $words['COM_ALFA_FORM_LBL_PAGESECTION_TRIAL_LANGUAGE'] ?? null,
], [true, true, true, 'Language']);
$check('[E6] ★ the button chooses the open editor tab\'s language in the list when pressed; Try it posts the list, nothing of its own', [
    (bool) preg_match("/opener\\.addEventListener\\('click', \\(\\) => \\{\\s*const open = openLanguage\\(\\);/", $script),
    str_contains($script, "return areas.length === 1 || (tab !== null && tab.hasAttribute('active') && tab.id.endsWith(area.id));"),
    str_contains($script, 'languages.value = open;'),
    str_contains($script, "data.set('trial_language'"),
], [true, true, true, false]);
$check('[E6] ★ the task tries it, the default when none is posted', [
    str_contains($controller, "\$language = SectionTrial::language(posted: (string) (\$posted['trial_language'] ?? ''));"),
    str_contains($trial, ': MultilingualHelper::getDefaultLanguageTag();'),
    str_contains($trial, 'getLanguage()->getTag()'),
], [true, true, false]);
$check('[E6] ★ the answer names it on a line of its own', [
    str_contains($answer, "Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_LANGUAGE_IS', \$esc(\$displayData['language']))"),
    $words['COM_ALFA_PAGESECTION_TRIAL_LANGUAGE_IS'] ?? null,
    $words['COM_ALFA_PAGESECTION_TRIAL_WHO'] ?? null,
], [true, 'Language: %s', '%1$s, opened by: %2$s.']);

echo "\nE7 plain help texts\n";
$quoted = [
    'COM_ALFA_FORM_DESC_PAGESECTION_TITLE' => "The section's heading on the product page, or its tab's name when the sections show as tabs. For example Warranty. Leave it empty only when the content is one variable alone: the title then comes by itself, Shipping methods for {ashipping}. A language left empty shows the title of the shop's main language.",
    'COM_ALFA_FORM_DESC_PAGESECTION_KEY' => "A short name for the section in the Page sections list, to find it by search. For example warranty. Left empty, it is made from the title. The product page does not use it.",
    'COM_ALFA_FORM_DESC_PAGESECTION_CATEGORIES' => "Which products show the section. With categories, only the products in one of them, as their main category or another. With none, every product, and every product you add later. For example Clothes: a size guide shows only on clothes.",
    'COM_ALFA_FORM_DESC_PAGESECTION_WITH_SUBCATEGORIES' => "Yes: also the products of their subcategories. For example Clothes with Yes also shows it on a jumper in Clothes > Knitwear. No: only the products directly in Clothes.",
    'COM_ALFA_FORM_DESC_PAGESECTION_EXCLUDED_CATEGORIES' => "Categories whose products never show the section, their subcategories included, whatever other category the product is in. For example Gift cards: a Warranty section shows on every product except gift cards.",
];
$check('[E7] ★ the five the owner quoted, as written', array_intersect_key($words, $quoted), $quoted);
$helps = [
    'COM_ALFA_FORM_DESC_PAGESECTION_TITLE', 'COM_ALFA_FORM_DESC_PAGESECTION_KEY', 'COM_ALFA_FORM_DESC_PAGESECTION_PLACEMENT',
    'COM_ALFA_FORM_DESC_PAGESECTION_CATEGORIES', 'COM_ALFA_FORM_DESC_PAGESECTION_WITH_SUBCATEGORIES', 'COM_ALFA_FORM_DESC_PAGESECTION_EXCLUDED_CATEGORIES',
    'COM_ALFA_PAGESECTION_REACH_NOTE', 'COM_ALFA_FORM_DESC_PAGESECTION_ACCESS', 'COM_ALFA_FORM_DESC_PAGESECTION_BODY', 'COM_ALFA_PAGESECTION_VARIABLES_HELP',
    'COM_ALFA_PAGESECTION_START_HELP', 'COM_ALFA_PAGESECTION_TRIAL_HELP', 'COM_ALFA_FORM_DESC_PAGESECTION_TRIAL_ITEM', 'COM_ALFA_FORM_DESC_PAGESECTION_TRIAL_VISITOR',
    'COM_ALFA_FORM_DESC_PAGESECTION_TRIAL_LANGUAGE',
    'COM_ALFA_FORM_DESC_PAGESECTION_PUBLISH_UP', 'COM_ALFA_FORM_DESC_PAGESECTION_PUBLISH_DOWN',
];
$examples = [];
$long = [];

foreach ($helps as $key) {
    $text = (string) ($words[$key] ?? '');
    // One worked example: "For example", or the panel's own shown-on-a-jumper case.
    $examples[$key] = substr_count($text, 'For example') + substr_count($text, 'shows Material: Wool on a jumper');

    if (\strlen($text) > 330) {
        $long[] = $key;
    }
}

$check('[E7] ★ every help text on the screen has one worked example', array_filter($examples, static fn (int $count): bool => $count !== 1), []);
$check('[E7] ★ and is short: none over 330 characters', $long, []);
$check('[E7] the trial\'s help no longer names the editor tab; the Language list says it starts there', [
    str_contains((string) ($words['COM_ALFA_PAGESECTION_TRIAL_HELP'] ?? ''), 'editor tab'),
    str_contains((string) ($words['COM_ALFA_FORM_DESC_PAGESECTION_TRIAL_LANGUAGE'] ?? ''), 'It starts on the editor tab you were on.'),
], [false, true]);

echo "\nE8 the build\n";
$check('[E8] the minified script is made from its source', [$minified !== '', str_contains($minified, 'trial_language'), str_contains($minified, 'data-section-trial-open')], [true, true, true]);

echo "\n  {$pass}/" . ($pass + $fail) . " passed\n";
exit($fail === 0 ? 0 : 1);
