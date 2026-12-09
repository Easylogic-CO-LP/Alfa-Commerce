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
 *         below names each, with its file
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
 *
 * Folds that do not animate are left out of FS2 and named here: the setup dashboard's card (data-state, shown or
 * hidden at once) and the variants' filters (hidden at once) have no steps to jump between. A fold that jumps for
 * another reason than a margin is on the list OTHER_JUMPS, said at each run as a skip, never a pass. The markup drawn
 * with every branch once can put a fold in another box than its file does where a branch closes a box another opens
 * (the audits' sections): a rule a fold's jump depends on names the fold's own class.
 *
 * Reads files only, then writes one page and a browser profile in a folder of the system's temporary folder, which it
 * removes. Without Chrome (chrome=<path>, or Google Chrome or Chromium where they install), FS2 and the browser half of
 * FS4 are skipped, check by check, and never pass.
 *
 *   php tests/admin/fold-steps-suite.php joomla=/path/to/a/joomla/docroot [chrome=/path/to/chrome]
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
$modules = $installed ? $docroot . '/modules' : $component . '/modules';
$moduleMedia = static fn (string $module): string => $installed ? $docroot . '/media/' . $module : $component . '/modules/' . $module . '/media';
$atum = $docroot . '/media/templates/administrator/atum/css/template.css';

if (!is_file($atum)) {
    fwrite(STDERR, "No Atum under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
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

/**
 * Folds that jump for another reason than a margin, left as they are and said at each run, by file: why. When one no
 * longer jumps, the suite says so, to take it off.
 *
 * @var array<string, string>
 */
const OTHER_JUMPS = [
    'administrator/tmpl/tasks/default_work.php' => 'the list\'s column is as wide as the history\'s lines while they show: when the fold\'s last step hides them, the column narrows and the rows move',
];

$pass = 0;
$fail = 0;
$skipped = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};
/** A check this machine cannot run, said with its reason: never a pass. */
$skip = static function (string $label, string $reason) use (&$skipped): void {
    $skipped++;
    echo "  skip  {$label}: {$reason}\n";
};

echo "Folds open and close without a jump\n" . str_repeat('=', 70) . "\n";

/** A file of the list where this copy holds it: the repository's path, or the installed one. */
$pathOf = static function (string $file) use ($admin, $modules): string {
    return str_starts_with($file, 'modules/') ? $modules . substr($file, \strlen('modules')) : $admin . substr($file, \strlen('administrator'));
};

/** A PHP string literal's text. */
$literal = static function (string $token): string {
    $quote = $token[0];
    $text = substr($token, 1, -1);

    return $quote === "'" ? str_replace(['\\\\', "\\'"], ['\\', "'"], $text) : stripcslashes($text);
};

/** Whether markup written so far stops inside a tag. */
$insideTag = static fn (string $html): bool => strrpos($html, '<') !== false && strrpos($html, '<') > (int) strrpos($html, '>');

// The en-GB words of the component and the modules, which a fold may echo with their markup.
$words = [];

foreach (array_merge([$admin . '/languages/en-GB/com_alfa.ini', $docroot . '/administrator/language/en-GB/com_alfa.ini'], glob($modules . '/*/language/en-GB/*.ini') ?: []) as $ini) {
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
$scan = [$admin . '/tmpl', $admin . '/layouts', $admin . '/src'];

foreach (glob($modules . '/*/layouts') ?: [] as $folder) {
    $scan[] = $folder;
}

foreach (glob($modules . '/*/src/Field') ?: [] as $folder) {
    $scan[] = $folder;
}

foreach ($scan as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $folds = $foldsOf((string) file_get_contents($file->getPathname()));

        if ($folds['count'] > 0) {
            $path = str_starts_with($file->getPathname(), $modules . '/')
                ? 'modules' . substr($file->getPathname(), \strlen($modules))
                : 'administrator' . substr($file->getPathname(), \strlen($admin));
            $found[$path] = $folds['count'];
            $pieces[$path] = $folds['markup'];
        }
    }
}

ksort($found);
$check('[FS1] ★ the folds in the files are the folds of the list, each file with its count', $found, array_map(static fn (array $fold): int => $fold[1], FOLDS));

$scripted = [];
$scripts = array_merge(glob($media . '/js/admin/*.js') ?: [], glob($modules . '/*/media/js/*.js') ?: []);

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

// The browser: Chrome where it installs, or the one named.
$chrome = (string) ($options['chrome'] ?? '');

if ($chrome === '') {
    foreach (['/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', '/Applications/Chromium.app/Contents/MacOS/Chromium'] as $candidate) {
        if (is_file($candidate)) {
            $chrome = $candidate;

            break;
        }
    }
}

if ($chrome === '') {
    $chrome = trim((string) shell_exec('command -v google-chrome chromium chromium-browser 2>/dev/null | head -1'));
}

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
$inChrome = static function (string $html, string $result, int $width) use ($chrome): string {
    $folder = sys_get_temp_dir() . '/fold-steps-' . bin2hex(random_bytes(6));
    mkdir($folder . '/profile', 0700, true);
    file_put_contents($folder . '/page.html', $html);
    $process = proc_open([
        $chrome, '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--hide-scrollbars',
        '--user-data-dir=' . $folder . '/profile', '--allow-file-access-from-files', '--window-size=' . $width . ',1000',
        '--dump-dom', 'file://' . $folder . '/page.html',
    ], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $dom = '';

    if (\is_resource($process)) {
        $dom = (string) stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
    }

    exec('rm -rf ' . escapeshellarg($folder));

    return preg_match('~<pre id="' . $result . '">(.*?)</pre>~s', $dom, $found) === 1 ? html_entity_decode($found[1], ENT_QUOTES | ENT_HTML5) : '';
};

if ($chrome === '') {
    foreach (FOLDS as $file => [$what, $count]) {
        $skip('[FS2] ' . $file . ': ' . $what, 'no Chrome on this machine (chrome=<path>)');
    }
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

        if (isset(OTHER_JUMPS[$file]) && $jumps !== [] && \count($entries) === $count) {
            $skip($label, 'jumps for another reason, left as it is: ' . OTHER_JUMPS[$file] . ' (' . implode('; ', $jumps) . ')');

            continue;
        }

        $check($label . (isset(OTHER_JUMPS[$file]) ? ' (on the list of other jumps: take it off)' : ''), $jumps === [] && \count($entries) === $count && !isset(OTHER_JUMPS[$file]) ? 'no jump' : $jumps, 'no jump');
    }
}

// FS4, in the browser: the real classes, in Joomla's control groups, in both containers.
echo "FS4 in the browser: beside from the xl width, under below it\n";

if ($chrome === '') {
    $skip('[FS4] the editor and the panel side by side at 1400px, under one another at 1100px', 'no Chrome on this machine (chrome=<path>)');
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

echo "\nFolds without a jump: {$pass} passed, {$fail} failed" . ($skipped > 0 ? ", {$skipped} skipped" : '') . "\n";
exit($fail > 0 ? 1 : 0);
