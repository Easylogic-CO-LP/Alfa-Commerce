<?php

/**
 * FOLDS OPEN AND CLOSE WITHOUT A JUMP (G102).
 *
 * Atum folds a details element in steps: the part under the summary (its ::details-content) shrinks from its height to
 * nothing and is then hidden; Bootstrap's collapse does the same with the folding box's own height. A margin on that
 * part or inside its edges is not in the height that shrinks: a top margin stays until the last step and then goes at
 * once, a bottom margin goes at once at the first step, and the page jumps by it. Padding is inside the height and
 * shrinks with it. Three folds were fixed so one by one (d4a0f5a50, 43fa885bd, ad344da83); this suite holds every fold.
 *
 *   [FS1] the folds measured are every fold in the admin and in the modules' admin: a details element, Bootstrap's
 *         collapse (in a template, a layout, or a class that writes its markup), and none made by a script; the list
 *         below names each, with its file. The modules are the package's own, as the component's manifest lists them
 *         (on a site the installed alfa.xml, InstallCompare::package()): another module a site holds is not judged
 *   [FS2] ★ each fold, as its file draws it (its PHP taken out: a word where it echoes text, every branch drawn once),
 *         measured in headless Chrome with Atum's stylesheet, the component's admin stylesheets and the modules' look
 *         editor stylesheets: its height open, at each step of its close (the part that folds at all, three quarters,
 *         half, a quarter and none of its height, as Atum's calc-size() transition and Bootstrap's collapsing height
 *         draw it) and closed. No jump: the first step is the open height, the last the closed one, and the steps in
 *         between are in step with the part that folds, to half a pixel
 *   [FS3] ★ the Variables panel of a product's own section row folds with its spacing as padding, from its own class
 *         (alfa-section-variables-fold), and no margin on the details or inside the part that folds
 *   [FS4] ★ the editor and its Variables panel are one piece on both screens: the editor's and the panel's control
 *         groups carry the classes alfa-section-editor and alfa-section-panel (Joomla's parentclass), the panel's own
 *         label hidden, in the product's section rows and on the page section screen, where the screen draws the two
 *         in one alfa-section-text container and no columns of its own; one rule of section-variables.css lays them
 *         side by side from Bootstrap's xl width (the panel a third) in that container and in a subform row holding
 *         the panel, and under it below xl. Measured in headless Chrome too: beside at 1400px, under at 1100px
 *   [FS5] ★ the filters module's section composer: a group's row (its number box, the field's own classes) and a row
 *         of no group, with Atum's stylesheet and the composer's, in the composer's width: each shows its name (a width
 *         of its own), holds its eye and does not overflow; the number box is 5rem wide, its rule naming the
 *         form-control class too, so Atum's width: 100% never takes the row (build 100: the box took the row's whole
 *         width, the name shrank to nothing and the eye left the row)
 *
 * Folds that do not animate are left out of FS2 and named here: the setup dashboard's card (data-state, shown or
 * hidden at once) and the variants' filters (hidden at once) have no steps to jump between. Every other fold is
 * measured, and a fold that jumps for any reason is red: a task's history, whose lines set the list's column while
 * they showed, keeps its column's width now (alfa-task-history). The markup drawn with every branch once can put a
 * fold in another box than its file does where a branch closes a box another opens (the audits' sections): a rule a
 * fold's jump depends on names the fold's own class.
 *
 * Reads files only, then writes one page and a browser profile in a folder of the system's temporary folder, which it
 * removes. The measurements run where Chrome is (tests/harness/HeadlessChrome.php); where it is not, FS1, FS3 and the
 * files' halves of FS4 and FS5 run, and the suite's last line says "skipped: environment" with FS2 and the browser
 * halves of FS4 and FS5, exit 2 (skipped, never passed), unless a check failed (exit 1).
 *
 *   php tests/admin/fold-steps-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/fold-steps-suite.php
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
// The repository's root, or the installed component's administrator folder, which holds the tests.
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$admin = $installed ? $component : $component . '/administrator';
$media = $installed ? $docroot . '/media/com_alfa' : $component . '/media';
$moduleMedia = static fn (string $module): string => $installed ? $docroot . '/media/' . $module : $component . '/modules/' . $module . '/media';
$atum = $docroot . '/media/templates/administrator/atum/css/template.css';

if (!is_file($atum)) {
    fwrite(STDERR, "No Atum under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

\define('_JEXEC', 1);
require_once __DIR__ . '/../harness/InstallCompare.php';

// The package's own modules and language files, as the component's manifest lists them (on a site the installed
// alfa.xml, InstallCompare::package()): another module the site holds is not the package's and is not judged.
try {
    $ownModules = array_values(array_filter(
        InstallCompare::ownExtensions(root: $installed ? $docroot : $component, repository: !$installed),
        static fn (array $extension): bool => str_starts_with($extension['name'], 'modules/'),
    ));
    $ownWords = InstallCompare::ownLanguageFiles(root: $installed ? $docroot : $component, repository: !$installed);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(2);
}

/**
 * Every fold of the admin and of the modules' admin, by file: what it folds, and how many folds the file draws.
 *
 * @var array<string, array{string, int}>
 */
const FOLDS = [
    'administrator/layouts/downloads/warning.php' => ['the server rule under the downloads protection warning', 1],
    'administrator/layouts/pagesection/variables.php' => ['the Variables panel of a product\'s own section row', 1],
    'administrator/layouts/payments/checkup.php' => ['a payment method\'s checkup steps', 1],
    'administrator/src/Field/AboutField.php' => ['the About tab\'s sections and its support report', 2],
    'administrator/src/View/Apiroutes/_apiroutes.php' => ['each group of the REST addresses', 1],
    'administrator/src/View/Inventoryaudit/_report.php' => ['each section of the inventory audit', 1],
    'administrator/src/View/Priceaudit/_report.php' => ['each section of the price audit and its index', 2],
    'administrator/src/View/Tools/_integrity.php' => ['the files of the integrity check', 1],
    'administrator/tmpl/order/edit_reconciliation.php' => ['the order\'s reconciliation panel', 1],
    'administrator/tmpl/orders/default.php' => ['an order\'s Quick view (Bootstrap\'s collapse)', 1],
    'administrator/tmpl/orderstatus/edit.php' => ['the note on the email positions', 1],
    'administrator/tmpl/outbound/default.php' => ['the JSON a sent message carried', 1],
    'administrator/tmpl/series/edit.php' => ['the note on the document positions', 1],
    'administrator/tmpl/tasks/default_work.php' => ['a task\'s history', 1],
    'administrator/tmpl/tools/default_devguide.php' => ['the developer guide and its fork steps', 3],
    'administrator/tmpl/webhookdeliveries/default.php' => ['the JSON a webhook delivery carried', 1],
    'modules/mod_alfa_catalog/layouts/field/cardlook.php' => ['the card look editor\'s fold and its groups', 2],
    'modules/mod_easy_articles/layouts/field/cardlook.php' => ['the card look editor\'s fold and its groups', 2],
];

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "Folds open and close without a jump\n" . str_repeat('=', 70) . "\n";

/** A PHP string literal's text. */
$literal = static function (string $token): string {
    $quote = $token[0];
    $text = substr($token, 1, -1);

    return $quote === "'" ? str_replace(['\\\\', "\\'"], ['\\', "'"], $text) : stripcslashes($text);
};

/** Whether markup written so far stops inside a tag. */
$insideTag = static fn (string $html): bool => strrpos($html, '<') !== false && strrpos($html, '<') > (int) strrpos($html, '>');

// The en-GB words of the component and its modules, which a fold may echo with their markup.
$words = [];

foreach (array_merge([$admin . '/languages/en-GB/com_alfa.ini'], $ownWords) as $ini) {
    if (is_file($ini)) {
        $words += array_map(static fn (string $text): string => str_replace('\\"', '"', $text), parse_ini_file($ini, false, INI_SCANNER_RAW) ?: []);
    }
}

/**
 * The folds a file draws, as markup with its PHP taken out. A template's HTML is drawn whole; where its PHP echoes
 * between tags, the en-GB words it echoes with their markup when it echoes one language string, else a word ("Text");
 * nothing where it echoes inside a tag; every branch of its conditions and loops once. A class that writes its markup
 * in strings gives each fold from the string that opens it to the one that closes it, a word where an expression
 * stands between tags.
 *
 * @return array{markup: list<string>, count: int} The pieces of markup to draw, and the folds the file holds.
 */
$foldsOf = static function (string $source) use ($literal, $insideTag, $words): array {
    $tokens = token_get_all($source);
    $html = '';
    $echoes = false;
    $block = '';
    $literals = [];

    foreach ($tokens as $token) {
        [$id, $text] = \is_array($token) ? [$token[0], $token[1]] : [null, $token];

        if ($id === T_INLINE_HTML) {
            $html .= $text;
        } elseif ($id === T_OPEN_TAG) {
            [$echoes, $block] = [false, ''];
        } elseif ($id === T_OPEN_TAG_WITH_ECHO || $id === T_ECHO || $id === T_PRINT) {
            $echoes = true;
        } elseif ($id === T_CLOSE_TAG) {
            $said = preg_match_all('~Text::(?:_|sprintf)\(\s*\'([A-Z0-9_]+)\'~', $block, $keys) === 1 ? ($words[$keys[1][0]] ?? null) : null;
            $html .= $echoes && !$insideTag($html) ? ($said !== null ? (string) preg_replace('/%(?:\d\$)?[sd]/', 'Text', $said) : 'Text') : '';
            $echoes = false;
        } else {
            $block .= $text;
        }

        if ($id === T_CONSTANT_ENCAPSED_STRING) {
            $literals[] = $literal($text);
        } elseif (!\in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true) && $text !== '.') {
            $literals[] = null;
        }
    }

    $html = (string) preg_replace(['~<!--.*?-->~s', '~<script\b.*?</script>~is'], '', $html);
    $count = preg_match_all('~<details[\s>]~', $html) + preg_match_all('~class="[^"<]*(?<![\w-])collapse(?![\w-])~', $html);

    if ($count > 0) {
        return ['markup' => [$html], 'count' => $count];
    }

    // The folds in strings: each from the string that opens it to the one that closes it.
    $markup = [];
    $open = null;

    foreach ($literals as $at => $text) {
        if ($open === null && $text !== null && str_contains($text, '<details')) {
            $open = $at;
        }

        if ($open !== null && $text !== null && str_contains($text, '</details>')) {
            $piece = '';
            $word = false;

            foreach (\array_slice($literals, $open, $at - $open + 1) as $part) {
                if ($part === null) {
                    $word = true;

                    continue;
                }

                $piece .= ($word && !$insideTag($piece) ? 'Text' : '') . $part;
                $word = false;
            }

            $markup[] = substr($piece, (int) strpos($piece, '<details'));
            $open = null;
        }
    }

    return ['markup' => $markup, 'count' => \count($markup)];
};

// FS1
echo "FS1 every fold of the admin and of the modules' admin is measured\n";
$found = [];
$pieces = [];
// Each folder scanned, with the name its files go by in the list: the component's admin, and the package's own modules.
$scan = [$admin . '/tmpl' => 'administrator/tmpl', $admin . '/layouts' => 'administrator/layouts', $admin . '/src' => 'administrator/src'];

foreach ($ownModules as $module) {
    $scan += array_filter([$module['folder'] . '/layouts' => $module['name'] . '/layouts', $module['folder'] . '/src/Field' => $module['name'] . '/src/Field'], 'is_dir', ARRAY_FILTER_USE_KEY);
}

foreach ($scan as $folder => $name) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $folds = $foldsOf((string) file_get_contents($file->getPathname()));

        if ($folds['count'] > 0) {
            $path = $name . substr($file->getPathname(), \strlen($folder));
            $found[$path] = $folds['count'];
            $pieces[$path] = $folds['markup'];
        }
    }
}

ksort($found);
$check('[FS1] ★ the folds in the files are the folds of the list, each file with its count', $found, array_map(static fn (array $fold): int => $fold[1], FOLDS));

$scripted = [];
$scripts = glob($media . '/js/admin/*.js') ?: [];

foreach ($ownModules as $module) {
    array_push($scripts, ...(glob($moduleMedia($module['element']) . '/js/*.js') ?: []));
}


foreach ($scripts as $script) {
    if (!str_ends_with($script, '.min.js') && preg_match('~createElement\(\s*[\'"]details|<details[\s>]|classList\.(?:add|toggle)\(\s*[\'"]collapse[\'"]~', (string) file_get_contents($script)) === 1) {
        $scripted[] = basename($script);
    }
}

$check('[FS1] no script makes a fold of its own the list cannot draw', $scripted, []);

// FS3
echo "FS3 the Variables panel folds with its spacing as padding, from its own class\n";
$panelLayout = (string) file_get_contents($admin . '/layouts/pagesection/variables.php');
$panelCss = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($media . '/css/admin/section-variables.css'));
/** The declarations of the rule whose selector is exactly $selector, in a media query or not, white space made single, '' when none. */
$ruleOf = static function (string $css, string $selector): string {
    $css = (string) preg_replace('/\s+/', ' ', $css);

    return preg_match('/(?:^|[{}])\s*' . preg_quote($selector, '/') . '\s*\{([^{}]*)\}/', $css, $found) === 1 ? trim($found[1]) : '';
};
preg_match('~<details\b[^>]*>~', $panelLayout, $details);
preg_match('~</summary>\s*(<div\b[^>]*>)~', $panelLayout, $fold);
$check('[FS3] ★ the details carries its own class and no margin class', $details[0] ?? '', '<details class="alfa-section-variables-details">');
$check('[FS3] ★ the part that folds is one box of its own class, which holds the panel', $fold[1] ?? '', '<div class="alfa-section-variables-fold">');
$check('[FS3] ★ that class holds its content\'s margins and its spacing under the summary is padding', $ruleOf($panelCss, '.alfa-section-variables-fold'), 'display: flow-root; padding-block-start: .5rem;');
$check('[FS3] no margin in the panel\'s stylesheet on the fold or the panel inside it', preg_match('~\.alfa-section-variables-(?:details|fold)[^{]*\{[^}]*margin~', $panelCss), 0);

// FS4
echo "FS4 the editor and its Variables panel are one piece on both screens\n";
$forms = $installed ? $component . '/forms' : $component . '/administrator/forms';
$itemRow = simplexml_load_file($forms . '/item.xml')->xpath('//fieldset[@name="sections"]/field[@name="sections"]/form')[0];
$sectionForm = simplexml_load_file($forms . '/pagesection.xml');
/** The classes and the hidden label of a form's editor and panel. */
$pieceOf = static function (\SimpleXMLElement $form): array {
    $field = static fn (string $name): ?\SimpleXMLElement => $form->xpath('.//field[@name="' . $name . '"]')[0] ?? null;

    return [
        'editor' => (string) ($field('body')['parentclass'] ?? ''),
        'panel' => (string) ($field('variables')['parentclass'] ?? ''),
        'panel label' => (string) ($field('variables')['hiddenLabel'] ?? ''),
    ];
};
$piece = ['editor' => 'alfa-section-editor', 'panel' => 'alfa-section-panel', 'panel label' => 'true'];
$check('[FS4] ★ a product\'s section row: the editor and the panel carry the piece\'s classes, the panel\'s label hidden', $pieceOf($itemRow), $piece);
$check('[FS4] ★ the page section screen\'s form: the same', $pieceOf($sectionForm), $piece);
$sectionTemplate = (string) file_get_contents($admin . '/tmpl/pagesection/edit.php');
$contentTab = substr($sectionTemplate, (int) strpos($sectionTemplate, "'uitab.addTab', 'myTab', 'content'"));
$contentTab = substr($contentTab, 0, (int) strpos($contentTab, "'uitab.endTab'"));
preg_match_all('~<div class="([^"]*)">|renderField\(\'(\w+)\'\)|getInput\(\'(\w+)\'\)~', (string) preg_replace('/<\?php\s*\/\/.*?\?>/s', '', $contentTab), $drawn, PREG_SET_ORDER);
$check('[FS4] ★ the page section screen draws the two in one alfa-section-text container, with no columns of its own', array_map(
    static fn (array $match): string => ($match[1] ?? '') !== '' ? 'div.' . $match[1] : (($match[2] ?? '') !== '' ? 'field ' . $match[2] : 'input ' . ($match[3] ?? '')),
    $drawn,
), ['input trial', 'div.alfa-section-text', 'field body', 'field variables']);
$layoutRule = '.alfa-section-text, .subform-repeatable-group:has(> .alfa-section-panel)';
$check('[FS4] ★ one rule lays them out from the xl width: two columns, the panel a third, in either container', str_contains($panelCss, '@media (min-width: 1200px)') && $ruleOf($panelCss, $layoutRule) !== ''
    ? $ruleOf($panelCss, $layoutRule) : 'no such rule', 'display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); column-gap: 1.5rem; align-items: start;');

// The browser: the suites' one helper for headless Chrome, and the checks it could not measure, where there is none.
require_once __DIR__ . '/../harness/HeadlessChrome.php';
$chrome = HeadlessChrome::binary();
$unmeasured = [];

// FS2
echo "FS2 each fold measured in the steps of its close: no jump\n";
$styles = [$atum];

foreach (glob($media . '/css/admin/*.css') ?: [] as $sheet) {
    if (!str_ends_with($sheet, '.min.css')) {
        $styles[] = $sheet;
    }
}

foreach (array_keys(array_filter(FOLDS, static fn (string $file): bool => str_starts_with($file, 'modules/'), ARRAY_FILTER_USE_KEY)) as $file) {
    $styles[] = $moduleMedia(explode('/', $file)[1]) . '/css/look-editor.css';
}

$sections = '';

foreach (FOLDS as $file => [$what]) {
    foreach ($pieces[$file] ?? [] as $markup) {
        // Each file's markup parsed on its own, in a template: a tag one branch leaves open or closes twice stays in it.
        $sections .= '<template data-fold-file="' . htmlspecialchars($file, ENT_QUOTES) . '">' . $markup . '</template>' . "\n";
    }
}

/** The page measuring every fold: its result as JSON in pre#fold-result. */
$page = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
    . implode('', array_map(static fn (string $sheet): string => '<link rel="stylesheet" href="file://' . htmlspecialchars((string) realpath($sheet), ENT_QUOTES) . '">', array_unique($styles)))
    // No transition runs: the steps are drawn one by one, and a fold opened again is open at once.
    . '<style>.fold-file { display: flow-root; } #alfa-app { inline-size: 1200px; } .fold-file details::details-content, .fold-file .collapsing { transition: none !important; }</style>'
    . '<style id="fold-step"></style></head><body>'
    . '<div id="alfa-app" class="alfa-app">' . $sections . '</div><pre id="fold-result"></pre><script>' . <<<'JS'
(() => {
    const step = document.getElementById('fold-step');
    const app = document.getElementById('alfa-app');
    document.querySelectorAll('template[data-fold-file]').forEach((template) => {
        const section = document.createElement('section');
        section.className = 'fold-file';
        section.dataset.foldFile = template.dataset.foldFile;
        section.append(template.content.cloneNode(true));
        app.append(section);
    });
    const folds = Array.from(document.querySelectorAll('.fold-file details, .fold-file .collapse'));
    const results = [];
    folds.forEach((fold) => { if (fold.tagName === 'DETAILS') { fold.open = true; } else { fold.classList.add('show'); } });
    folds.forEach((fold, index) => {
        const box = fold.closest('[data-fold-file]');
        const height = () => Math.round(box.getBoundingClientRect().height * 100) / 100;
        const entry = { file: box.dataset.foldFile, kind: fold.tagName === 'DETAILS' ? 'details' : 'collapse', cls: fold.getAttribute('class') || '', rest: height(), steps: [] };
        if (entry.kind === 'details') {
            fold.setAttribute('data-fold-at', String(index));
            const part = '[data-fold-at="' + index + '"]::details-content';
            fold.open = false;
            [1, 0.75, 0.5, 0.25, 0].forEach((share) => {
                step.textContent = part + '{content-visibility:visible!important;opacity:1!important;block-size:calc-size(auto, size * ' + share + ')!important}';
                entry.steps.push(height());
            });
            step.textContent = '';
            entry.closed = height();
            fold.open = true;
        } else {
            const full = fold.getBoundingClientRect().height;
            fold.classList.remove('collapse', 'show');
            fold.classList.add('collapsing');
            [1, 0.75, 0.5, 0.25, 0].forEach((share) => {
                fold.style.height = (full * share) + 'px';
                entry.steps.push(height());
            });
            fold.classList.remove('collapsing');
            fold.classList.add('collapse');
            fold.style.height = '';
            entry.closed = height();
            fold.classList.add('show');
        }
        results.push(entry);
    });
    document.getElementById('fold-result').textContent = JSON.stringify(results);
})();
JS . '</script></body></html>';

/**
 * A page drawn in headless Chrome at this window width: the text of its pre#$result, '' when Chrome gave none.
 */
$inChrome = static function (string $html, string $result, int $width): string {
    $dom = (string) HeadlessChrome::dom($html, $width);

    return preg_match('~<pre id="' . $result . '">(.*?)</pre>~s', $dom, $found) === 1 ? html_entity_decode($found[1], ENT_QUOTES | ENT_HTML5) : '';
};

if ($chrome === '') {
    $unmeasured[] = '[FS2]';
} else {
    $measured = json_decode($inChrome($page, 'fold-result', 1400), true) ?: [];
    $byFile = [];

    foreach ($measured as $entry) {
        $byFile[$entry['file']][] = $entry;
    }

    foreach (FOLDS as $file => [$what, $count]) {
        $entries = $byFile[$file] ?? [];
        $jumps = [];

        foreach ($entries as $at => $entry) {
            [$open, $last] = [$entry['steps'][0], $entry['steps'][4]];
            $off = [];

            if (abs($entry['rest'] - $open) > .5) {
                $off[] = round($entry['rest'] - $open, 2) . 'px at the first step';
            }

            if (abs($last - $entry['closed']) > .5) {
                $off[] = round($last - $entry['closed'], 2) . 'px at the last step';
            }

            foreach ([1 => .75, 2 => .5, 3 => .25] as $index => $share) {
                $inStep = $last + $share * ($open - $last);

                if (abs($entry['steps'][$index] - $inStep) > .5) {
                    $off[] = round($entry['steps'][$index] - $inStep, 2) . 'px out of step at ' . ($share * 100) . '%';
                }
            }

            if ($open - $last < 1) {
                $off[] = 'nothing folds';
            }

            if ($off !== []) {
                $jumps[] = 'fold ' . ($at + 1) . ' (' . $entry['kind'] . ($entry['cls'] !== '' ? '.' . str_replace(' ', '.', $entry['cls']) : '') . '): ' . implode(', ', $off);
            }
        }

        $label = '[FS2] ★ ' . $file . ': ' . $what . ', ' . \count($entries) . ' measured';

        $check($label, $jumps === [] && \count($entries) === $count ? 'no jump' : $jumps, 'no jump');
    }
}

// FS4, in the browser: the real classes, in Joomla's control groups, in both containers.
echo "FS4 in the browser: beside from the xl width, under below it\n";

if ($chrome === '') {
    $unmeasured[] = '[FS4] in the browser';
} else {
    $group = static fn (string $class, string $height): string => '<div class="control-group ' . $class . '"><div class="control-label"><label>Text</label></div><div class="controls"><div style="block-size: ' . $height . '"></div></div></div>';
    $pair = $group($piece['editor'], '20rem') . '<div class="control-group ' . $piece['panel'] . '"><div class="visually-hidden"></div><div class="controls"><div style="block-size: 8rem"></div></div></div>';
    $placed = '<!DOCTYPE html><html><head><meta charset="utf-8"><link rel="stylesheet" href="file://' . htmlspecialchars((string) realpath($atum), ENT_QUOTES) . '">'
        . '<link rel="stylesheet" href="file://' . htmlspecialchars((string) realpath($media . '/css/admin/section-variables.css'), ENT_QUOTES) . '"></head><body>'
        . '<div class="alfa-section-text" id="screen">' . $pair . '</div>'
        . '<div class="subform-repeatable-group" id="row"><div class="btn-toolbar text-end"></div>' . $group('', '2rem') . $pair . '</div>'
        . '<pre id="placed"></pre><script>'
        . "document.getElementById('placed').textContent = JSON.stringify(['screen', 'row'].map((id) => {"
        . " const box = document.getElementById(id), editor = box.querySelector('.alfa-section-editor').getBoundingClientRect(), panel = box.querySelector('.alfa-section-panel').getBoundingClientRect();"
        . " return panel.left >= editor.right - 1 && Math.abs(panel.top - editor.top) < 1 ? 'beside' : (panel.top >= editor.bottom - 1 ? 'under' : 'overlapping'); }));"
        . '</script></body></html>';
    $check('[FS4] ★ at 1400px the panel is beside the editor, on the screen and in a row', json_decode($inChrome($placed, 'placed', 1400), true), ['beside', 'beside']);
    $check('[FS4] ★ at 1100px it is under the editor, on the screen and in a row', json_decode($inChrome($placed, 'placed', 1100), true), ['under', 'under']);
}

// FS5: the filters module's section composer, its rows drawn with the field's own classes and measured.
echo "FS5 the filters module's section composer: every row shows its name and its eye\n";
$composerField = (string) @file_get_contents(($installed ? $docroot : $component) . '/modules/mod_alfa_filters/src/Field/FilterSectionsField.php');
$composerSheet = $moduleMedia('mod_alfa_filters') . '/css/sections-admin.css';
$composerCss = (string) preg_replace('~/\*.*?\*/~s', '', (string) @file_get_contents($composerSheet));
$boxClass = preg_match('~<input type="number" class="([^"]+)"~', $composerField, $found) === 1 ? $found[1] : '';
$check('[FS5] ★ the number box of a group\'s row is a form-control sized by a rule naming that class too, so Atum\'s width: 100% never wins; the name keeps a width of its own', [
    $boxClass,
    $ruleOf($composerCss, ':where(.afx-sections) .afx-section > .afx-section-length.form-control'),
    str_contains($ruleOf($composerCss, ':where(.afx-sections) .afx-section-name'), 'min-width: 6rem;'),
], ['form-control form-control-sm afx-section-length', 'flex: 0 0 5rem; width: 5rem; min-width: 5rem; max-width: 5rem;', true]);

if ($chrome === '') {
    $unmeasured[] = '[FS5] in the browser';
} else {
    // A group's row (its number box) and a row of no group, as the field draws them, in the composer's own width.
    $composerRow = static fn (string $key, string $name, string $kind, bool $box): string => '<li class="afx-section" data-key="' . $key . '" draggable="true">'
        . '<span class="afx-section-grip icon-ellipsis-v" aria-hidden="true"></span><span class="afx-section-name">' . $name . '</span>'
        . '<span class="afx-section-kind">' . $kind . '</span>'
        . ($box ? '<input type="number" class="' . htmlspecialchars($boxClass, ENT_QUOTES) . '" data-afx-length min="0" step="1" value="" placeholder="5">' : '')
        . '<button type="button" class="afx-section-eye" aria-pressed="true"><span class="icon-eye" aria-hidden="true"></span><span class="visually-hidden">Show</span></button></li>';
    // Both orders of the two stylesheets: a page of the administrator may print the composer's before Atum's.
    $sheet = static fn (string $file): string => '<link rel="stylesheet" href="file://' . htmlspecialchars((string) realpath($file), ENT_QUOTES) . '">';
    $composer = static fn (bool $composerFirst, string $scheme = 'light'): string => '<!DOCTYPE html><html data-color-scheme="' . $scheme . '"><head><meta charset="utf-8">'
        . ($composerFirst ? $sheet($composerSheet) . $sheet($atum) : $sheet($atum) . $sheet($composerSheet)) . '</head><body>'
        . '<div class="afx-sections" data-afx-sections><ul class="afx-sections-list">'
        . $composerRow('field:7', 'Colour of the frame', 'Field', true) . $composerRow('categories', 'Categories', 'Built in', true)
        . $composerRow('availability', 'Availability', 'Built in', false)
        . '</ul></div><pre id="composer"></pre><script>'
        . "document.getElementById('composer').textContent = JSON.stringify([...document.querySelectorAll('.afx-section')].map((row) => {"
        . " const box = row.getBoundingClientRect(), name = row.querySelector('.afx-section-name').getBoundingClientRect(), eye = row.querySelector('.afx-section-eye').getBoundingClientRect();"
        . ' const length = row.querySelector(\'.afx-section-length\');'
        . " return [row.dataset.key, name.width > 0, eye.left >= box.left && eye.right <= box.right + .5, row.scrollWidth <= row.clientWidth, length ? Math.round(length.getBoundingClientRect().width) : null]; }));"
        . '</script></body></html>';
    $rows = [['field:7', true, true, true, 80], ['categories', true, true, true, 80], ['availability', true, true, true, null]];
    $check('[FS5] ★ each row shows its name, holds its eye and does not overflow; a group\'s number box is 80px (5rem), whatever Atum gives a form-control, the composer\'s stylesheet printed before Atum\'s and after it, in Atum\'s light and dark', [
        'before' => json_decode($inChrome($composer(true), 'composer', 1400), true),
        'after' => json_decode($inChrome($composer(false), 'composer', 1400), true),
        'before, dark' => json_decode($inChrome($composer(true, 'dark'), 'composer', 1400), true),
    ], ['before' => $rows, 'after' => $rows, 'before, dark' => $rows]);
}

echo "\nFolds without a jump: {$pass} passed, {$fail} failed\n";
exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));
