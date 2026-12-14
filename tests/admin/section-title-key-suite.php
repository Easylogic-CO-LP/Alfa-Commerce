<?php

/**
 * A PAGE SECTION'S TITLE AND KEY, AS THE OWNER RULED: SIDE BY SIDE ON TOP, THE TITLE MARKED REQUIRED IN THE MAIN LANGUAGE
 * UNLESS ITS TEXT IS ONE VARIABLE ALONE.
 *
 * The title sat alone on top and the key in the Publishing options tab; the title carried no required mark, so an empty
 * one was refused only by the save, after the page had gone (PagesectionModel: the main language needs a title unless
 * its text is one variable alone, which titles the section by its own name).
 *
 *   [T1] ★ the row: the title (col-md-8) and the key beside it (col-md-4) on top, as an article's Title and Alias,
 *         nothing else in the row and no empty column; the key is drawn there alone (the Publishing options tab that
 *         once held it is gone, its fields beside the section since the owner's ruling of 14 Dec).
 *   [T2] ★ the placeholders: the key's box says Made from the title; the title's box in the main language says
 *         Required (main language), the other languages' boxes not.
 *   [T3] ★ required: the edit screen marks the title required (the star, the browser's check on Save), in the main
 *         language's box only; the form file does not, so the save's own rule, which knows the exception, has the last
 *         word.
 *   [T4] ★ the exception: the browser's pattern for one variable alone takes every text the save takes without a
 *         title (<p>{ashipping}</p>, {afield 3}, a product's detail) and none it refuses (words, two variables, an empty
 *         text); the screen's script lifts the required mark and its star and says Made from the variable while the main
 *         language's text matches, clears the marks of a Save tried before, and reads the text again on the editor's
 *         change event, not on a timer.
 *
 * Joomla's libraries, the component's classes and words; nothing is written and no database is asked.
 *
 *   php tests/admin/section-title-key-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/section-title-key-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
$component = is_dir(\dirname(__DIR__, 2) . '/administrator/src') ? \dirname(__DIR__, 2) : $docroot . '/administrator/components/com_alfa';
$admin = is_dir($component . '/administrator/src') ? $component . '/administrator' : $component;

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($admin . '/tmpl/pagesection/edit.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no component: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $admin . '/src');

use Alfa\Component\Alfa\Administrator\Field\MultilingualTextField;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionVariables;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;

$language = new Language('en-GB');
$language->load('joomla', JPATH_ADMINISTRATOR, 'en-GB', true, false);
// The component's words: the repository keeps them in languages/, an installed site in administrator/language/.
$wordsFile = is_file($admin . '/languages/en-GB/com_alfa.ini') ? $admin . '/languages/en-GB/com_alfa.ini' : JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini';
(new \ReflectionMethod($language, 'loadLanguage'))->invoke($language, $wordsFile, 'com_alfa');
Factory::$language = $language;

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "A page section's title and key: side by side on top, the title required unless one variable alone\n" . str_repeat('=', 70) . "\n";

$read = static fn (string $path): string => is_file($path) ? (string) file_get_contents($path) : '';
$screen = $read($admin . '/tmpl/pagesection/edit.php');
$formFile = $read($admin . '/forms/pagesection.xml');
$view = $read($admin . '/src/View/Pagesection/HtmlView.php');
$words = (array) parse_ini_string($read($wordsFile), false, INI_SCANNER_RAW);

// ── T1 ──────────────────────────────────────────────────────────────────────
echo "T1 the row\n";
$top = (string) strstr((string) strstr($screen, '<form '), "'uitab.startTabSet'", true);
preg_match_all('/<div class="(col[^"]*)"[^>]*>\s*(?:<\?php echo \$this->form->renderField\(\'([a-z_]+)\'\); \?>)?/', $top, $columns, PREG_SET_ORDER);
$check('[T1] ★ on top: the title in col-md-8 and the key in col-md-4, nothing else, no empty column',
    array_map(static fn (array $column): array => [$column[1], $column[2] ?? ''], $columns),
    [['col-12 col-md-8', 'title'], ['col-12 col-md-4', 'section_key']]);
$check('[T1] ★ the key is drawn once, on top: no other part of the screen holds it (the Publishing tab that once did is gone, its fields beside the section)', [
    substr_count($screen, "renderField('section_key')"), str_contains($screen, "'uitab.addTab', 'myTab', 'publishing'"),
], [1, false]);

// ── T2 ──────────────────────────────────────────────────────────────────────
echo "T2 the placeholders\n";
$form = simplexml_load_string($formFile);
$titleElement = $form ? ($form->xpath('//field[@name="title"]')[0] ?? null) : null;
$keyElement = $form ? ($form->xpath('//field[@name="section_key"]')[0] ?? null) : null;
$check('[T2] the key\'s box says Made from the title', [(string) ($keyElement['hint'] ?? ''), $words[(string) ($keyElement['hint'] ?? '')] ?? null], ['COM_ALFA_FORM_HINT_PAGESECTION_KEY', 'Made from the title']);

/**
 * One box of the title as MultilingualTextField draws it (its own drawing of an input), for the main language or
 * another, required or not.
 */
$box = static function (bool $isDefault, bool $required) use ($titleElement): string {
    if ($titleElement === null) {
        return '';
    }

    $field = new MultilingualTextField();
    $set = static function (string $property, mixed $value) use ($field): void {
        $reflection = new \ReflectionProperty($field, $property);
        $reflection->setValue($field, $value);
    };
    $set('element', $titleElement);
    $set('hint', (string) $titleElement['hint']);
    $set('class', $required ? 'required' : '');
    $draw = new \ReflectionMethod($field, 'buildInputHtml');

    return (string) $draw->invoke($field, 'jform_title_' . ($isDefault ? 'en_gb' : 'el_gr'), 'jform[title_' . ($isDefault ? 'en_gb' : 'el_gr') . ']', '', $required, $isDefault, '');
};
$placeholder = static fn (string $html): ?string => preg_match('/ placeholder="([^"]*)"/', $html, $m) === 1 ? html_entity_decode($m[1], ENT_QUOTES) : null;
$main = $box(true, true);
$other = $box(false, false);
$check('[T2] ★ the title\'s box in the main language says Required (main language), another language\'s says Title',
    [$placeholder($main), $placeholder($other)], ['Required (main language)', 'Title']);

// ── T3 ──────────────────────────────────────────────────────────────────────
echo "T3 required\n";
$check('[T3] ★ the edit screen marks the title required; the form file does not, so the save\'s rule has the last word', [
    str_contains($view, "\$this->form->setFieldAttribute('title', 'required', 'true');"),
    isset($titleElement['required']),
], [true, false]);
$check('[T3] ★ drawn required, the main language\'s box carries the required attribute and class; another language\'s neither', [
    str_contains($main, ' required=""'), (bool) preg_match('/ class="[^"]*\brequired\b/', $main),
    str_contains($other, ' required=""'), (bool) preg_match('/ class="[^"]*\brequired\b/', $other),
], [true, true, false, false]);

// ── T4 ──────────────────────────────────────────────────────────────────────
echo "T4 the exception\n";
$source = SectionVariables::aloneSource();
$cases = [
    '<p>{ashipping}</p>' => true,
    '{ashipping}' => true,
    '<p>&nbsp;{apayment}&nbsp;</p>' => true,
    '<p>{afield 3}</p>' => true,
    '<p>{aproduct sku}</p>' => true,
    '<div><p>{ashipping show=label}</p></div>' => true,
    '<p>Delivery in two days: {ashipping}</p>' => false,
    '<p>{ashipping}</p><p>{apayment}</p>' => false,
    '' => false,
    '<p>Warranty: two years.</p>' => false,
    '<p>{loadmodule mod_custom}</p>' => false,
];
$matched = [];
$saveTakes = [];

foreach ($cases as $text => $alone) {
    $matched[$text] = $source !== '' && preg_match('~' . $source . '~i', $text) === 1;
    $saveTakes[$text] = SectionVariables::namesItself(body: $text);
}

$check('[T4] ★ the save takes these without a title, and refuses the others', $saveTakes, $cases);
$check('[T4] ★ the browser\'s pattern matches exactly the texts the save takes without a title', $matched, $saveTakes);
$check('[T4] ★ the screen\'s script: the pattern and both placeholders from the server, the mark and its star lifted while the text matches', [
    str_contains($screen, "'alone' => SectionVariables::aloneSource(),"),
    str_contains($screen, "'required' => Text::_('COM_ALFA_FORM_HINT_PAGESECTION_TITLE_REQUIRED'),"),
    str_contains($screen, "'fromVariable' => Text::_('COM_ALFA_FORM_HINT_PAGESECTION_TITLE_FROM_VARIABLE'),"),
    str_contains($screen, 'titleInput.required = !optional;'),
    str_contains($screen, "titleInput.classList.toggle('required', !optional);"),
    str_contains($screen, 'titleInput.placeholder = optional ? rule.fromVariable : rule.required;'),
    str_contains($screen, "[data-section-title]:has(input[data-ml-default]:not([required])) .control-label .star { display: none; }"),
    str_contains($screen, '<div class="col-12 col-md-8" data-section-title>'),
    str_contains($screen, 'document.formvalidator.removeMarking(titleInput);'),
    str_contains($screen, "titleInput.dispatchEvent(new CustomEvent('alfa:field-change', { bubbles: true }));"),
], array_fill(0, 10, true));
$check('[T4] ★ read again on the editor\'s change event (TinyMCE\'s, or the textarea\'s), never on a timer', [
    str_contains($screen, "editor.on('change input', () => recheck(editor.getContent()));"),
    str_contains($screen, "window.tinymce.on('AddEditor', (event) => watch(event.editor));"),
    str_contains($screen, "['change', 'input'].forEach((type) => bodyArea.addEventListener(type, () => recheck(read())));"),
    (bool) preg_match('/setInterval|setTimeout\(\s*recheck/', $screen),
], [true, true, true, false]);
$check('[T4] the words', [
    $words['COM_ALFA_FORM_HINT_PAGESECTION_TITLE_REQUIRED'] ?? null,
    $words['COM_ALFA_FORM_HINT_PAGESECTION_TITLE_FROM_VARIABLE'] ?? null,
], ['Required (main language)', 'Made from the variable']);

echo "\nsection title and key: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
