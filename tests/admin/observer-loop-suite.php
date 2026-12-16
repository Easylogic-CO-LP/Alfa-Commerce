<?php

/**
 * NO SCRIPT OF THE SHOP WATCHES WHAT IT WRITES ITSELF: A WATCHER NEVER ANSWERS ITS OWN CHANGE WITHOUT END.
 *
 * A MutationObserver whose callback writes, at once, the attributes or the children it watches is called again by its
 * own write, as a microtask, without end: the page never draws again and is frozen (a picture added to a gallery froze
 * the variant window that way). A ResizeObserver that sets the size of the box it watches loops the same way.
 *
 *   [O0] the judge itself: a planted watcher of classes that sets a class, itself or through a function it calls, and
 *        a planted watcher of children that adds a child, are each found; a planted watcher that only schedules a later
 *        scan is not. Run on the variant window's script before the fix, it names that watcher (O1 and O2).
 *   [O1] every MutationObserver and ResizeObserver in the shipped scripts (the component's, the modules' and the
 *        plugins' media, never a .min) is one read for this rule and listed here with the reason it cannot loop; a new
 *        one fails until it is read and listed.
 *   [O2] ★ a MutationObserver that watches attributes writes none from its callback at once: no class, attribute,
 *        hidden or style set in the callback (the function named as the callback, and every function of the script
 *        it calls at once, read too); a later scan by a timer is allowed.
 *   [O3] ★ a MutationObserver that watches children adds, moves or removes none from its callback at once.
 *   [O4] a ResizeObserver never sets the width or height of a box from its callback.
 *
 * Reads files only: nothing is written.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/observer-loop-suite.php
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

echo "No script of the shop watches what it writes itself\n" . str_repeat('=', 70) . "\n";

/** The text inside the bracket that opens at $at, strings and comments skipped; '' when it never closes. */
$inside = static function (string $js, int $at): string {
    $open = $js[$at];
    $close = ['(' => ')', '{' => '}', '[' => ']'][$open] ?? '';
    $depth = 0;

    for ($i = $at, $length = \strlen($js); $i < $length; $i++) {
        $char = $js[$i];

        if ($char === '"' || $char === "'" || $char === '`') {
            for ($i++; $i < $length && $js[$i] !== $char; $i++) {
                $js[$i] === '\\' && $i++;
            }
        } elseif ($char === '/' && ($js[$i + 1] ?? '') === '/') {
            $i = (int) strpos($js . "\n", "\n", $i);
        } elseif ($char === '/' && ($js[$i + 1] ?? '') === '*') {
            $i = (int) strpos($js . '*/', '*/', $i) + 1;
        } elseif ($char === $open) {
            $depth++;
        } elseif ($char === $close && --$depth === 0) {
            return substr($js, $at + 1, $i - $at - 1);
        }
    }

    return '';
};

/**
 * The watchers of a script: each its kind, its callback's own text (a named callback read from its declaration), and
 * what it watches (the options of every observe() of it).
 */
$watchersOf = static function (string $js) use ($inside): array {
    $found = [];
    preg_match_all('/new (Mutation|Resize)Observer\(/', $js, $calls, PREG_OFFSET_CAPTURE);

    foreach ($calls[0] as $n => [$text, $offset]) {
        $open = $offset + \strlen($text) - 1;
        $argument = trim($inside($js, $open));
        $callback = $argument;

        if (preg_match('/^[A-Za-z_$][\w$]*$/', $argument) === 1) {
            $named = preg_match('/function ' . preg_quote($argument, '/') . '\s*\([^)]*\)\s*\{/', $js, $m, PREG_OFFSET_CAPTURE) === 1
                || preg_match('/(?:const|let|var) ' . preg_quote($argument, '/') . '\s*=\s*(?:function\s*)?\([^)]*\)\s*(?:=>\s*)?\{/', $js, $m, PREG_OFFSET_CAPTURE) === 1;
            $callback = $named ? $inside($js, $m[0][1] + \strlen($m[0][0]) - 1) : '';
        }

        $after = substr($js, $open + \strlen($inside($js, $open)) + 2);
        $options = '';

        if (preg_match('/^\s*\.observe\(/', $after, $m) === 1) {
            $options = $inside($after, \strlen($m[0]) - 1);
        }

        if (preg_match('/(?:const|let|var)\s+([A-Za-z_$][\w$]*)\s*=\s*$/', substr($js, 0, $offset), $m) === 1) {
            preg_match_all('/\b' . preg_quote($m[1], '/') . '\.observe\(/', $js, $uses, PREG_OFFSET_CAPTURE);

            foreach ($uses[0] as [$use, $at]) {
                $options .= ' ' . $inside($js, $at + \strlen($use) - 1);
            }
        }

        $found[] = [
            'kind' => $calls[1][$n][0],
            'callback' => $callback,
            'attributes' => preg_match('/attributes\s*:\s*true|attributeFilter/', $options) === 1,
            'children' => preg_match('/childList\s*:\s*true/', $options) === 1,
        ];
    }

    return $found;
};

$writesAttributes = '/\.classList\.(add|remove|toggle|replace)\(|\.className\s*=[^=]|\.(set|remove|toggle)Attribute\(|\.hidden\s*=[^=]|\.style\.|\.dataset\.\w+\s*=[^=]/';
$writesChildren = '/\.(appendChild|append|prepend|insertBefore|insertAdjacent\w+|replaceChildren|replaceWith|removeChild|before|after)\(|\.innerHTML\s*=[^=]|\.textContent\s*=[^=]|\.remove\(\)/';
$writesSize = '/\.style\.(width|height|inlineSize|blockSize|minWidth|minHeight)\s*=|\.setProperty\(\s*[\'"](width|height)/';

/**
 * A callback's own text with the text of each function of the script it calls at once, and of the functions those
 * call, each once: a write the callback makes through a function of its script is its own write.
 */
$withCalled = static function (string $js, string $body) use ($inside): string {
    $seen = [];
    $text = $body;

    for ($depth = 0; $depth < 4; $depth++) {
        preg_match_all('/(?<![\w$.])([A-Za-z_$][\w$]*)\(/', $body, $calls);
        $more = '';

        foreach (array_unique($calls[1]) as $name) {
            if (isset($seen[$name])) {
                continue;
            }

            $seen[$name] = true;
            $quoted = preg_quote($name, '/');

            if (preg_match('/function ' . $quoted . '\s*\([^)]*\)\s*\{/', $js, $m, PREG_OFFSET_CAPTURE) === 1
                || preg_match('/(?:const|let|var) ' . $quoted . '\s*=\s*(?:function\s*)?\([^)]*\)\s*(?:=>\s*)?\{/', $js, $m, PREG_OFFSET_CAPTURE) === 1) {
                $more .= "\n" . (string) preg_replace('/(setTimeout|requestAnimationFrame|queueMicrotask)\(.*$/s', '', $inside($js, $m[0][1] + \strlen($m[0][0]) - 1));
            }
        }

        if ($more === '') {
            break;
        }

        $text .= $more;
        $body = $more;
    }

    return $text;
};

/** What is wrong with a script's watchers, each a line naming the watcher by its order in the script. */
$judge = static function (string $js) use ($watchersOf, $withCalled, $writesAttributes, $writesChildren, $writesSize): array {
    $lines = [];

    foreach ($watchersOf($js) as $n => $watcher) {
        $name = $watcher['kind'] . 'Observer ' . ($n + 1);

        if ($watcher['callback'] === '') {
            $lines[] = "{$name}: its callback could not be read";

            continue;
        }

        // A write a timer or the next frame makes is not the callback's own: it runs after the records are taken.
        $own = $withCalled($js, (string) preg_replace('/(setTimeout|requestAnimationFrame|queueMicrotask)\(.*$/s', '', $watcher['callback']));

        if ($watcher['kind'] === 'Mutation' && $watcher['attributes'] && preg_match($writesAttributes, $own) === 1) {
            $lines[] = "{$name}: watches attributes and writes one from its callback";
        }

        if ($watcher['kind'] === 'Mutation' && $watcher['children'] && preg_match($writesChildren, $own) === 1) {
            $lines[] = "{$name}: watches children and writes them from its callback";
        }

        if ($watcher['kind'] === 'Resize' && preg_match($writesSize, $own) === 1) {
            $lines[] = "{$name}: sets a size from its callback";
        }
    }

    return $lines;
};

echo "O0 the judge\n";
$check('[O0] a watcher of classes that sets a class is found', $judge("new MutationObserver((records) => {\n    card.classList.add('x');\n}).observe(grid, { attributes: true, attributeFilter: ['class'] });"), ['MutationObserver 1: watches attributes and writes one from its callback']);
$check('[O0] a watcher of children that adds a child is found', $judge("var w = new MutationObserver(function () { grid.appendChild(card); });\nw.observe(grid, { childList: true });"), ['MutationObserver 1: watches children and writes them from its callback']);
$check('[O0] a named callback is read from its declaration', $judge("function again() { el.setAttribute('a', '1'); }\nnew MutationObserver(again).observe(el, { attributes: true });"), ['MutationObserver 1: watches attributes and writes one from its callback']);
$check('[O0] a write made through a function of the script the callback calls is found', $judge("const show = (card) => {\n    card.classList.add('x');\n};\nnew MutationObserver(() => {\n    show(first());\n}).observe(grid, { subtree: true, attributes: true });"), ['MutationObserver 1: watches attributes and writes one from its callback']);
$check('[O0] a watcher that only schedules a later scan is not found', $judge("function schedule() { if (busy) { return; } busy = true; window.setTimeout(function () { el.classList.add('x'); }, 0); }\nvar w = new MutationObserver(schedule);\nw.observe(el, { attributes: true });"), []);

// Every shipped script, by the media folders the package's manifests install: the component's, and each module's and
// plugin's alfa.xml bundles, as its own manifest names it. A folder by name alone would take in another package's
// extensions installed beside it (mod_alfa_catalog_pro, plg_alfa_analytics), whose scripts are not this package's.
$component = JPATH_ADMINISTRATOR . '/components/com_alfa';
$package = simplexml_load_file(is_file($component . '/alfa.xml') ? $component . '/alfa.xml' : \dirname((string) realpath($component)) . '/alfa.xml') ?: null;
$mediaFolders = ['com_alfa' => true];

foreach ($package?->xpath('plugins/plugin') ?: [] as $plugin) {
    $manifests[] = JPATH_PLUGINS . '/' . $plugin['group'] . '/' . $plugin['plugin'] . '/' . $plugin['plugin'] . '.xml';
}

foreach ($package?->xpath('modules/module') ?: [] as $module) {
    $manifests[] = JPATH_SITE . '/modules/' . $module['module'] . '/' . $module['module'] . '.xml';
    $manifests[] = JPATH_ADMINISTRATOR . '/modules/' . $module['module'] . '/' . $module['module'] . '.xml';
}

foreach ($manifests ?? [] as $manifest) {
    $media = is_file($manifest) ? (string) (simplexml_load_file($manifest)?->media['destination'] ?? '') : '';

    if ($media !== '') {
        $mediaFolders[$media] = true;
    }
}

$scripts = [];

foreach (array_filter(array_map(static fn (string $media): string => JPATH_ROOT . '/media/' . $media, array_keys($mediaFolders)), 'is_dir') as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'js' && !str_ends_with($file->getFilename(), '.min.js')) {
            $scripts[substr($file->getPathname(), \strlen(JPATH_ROOT . '/media/'))] = (string) file_get_contents($file->getPathname());
        }
    }
}

if (!isset($scripts['com_alfa/js/admin/combinations.js'])) {
    fwrite(STDERR, "The component's scripts are not where an installed com_alfa keeps them.\n");
    exit(2);
}

ksort($scripts);

echo "\nO1 the watchers, each read\n";
// Each watcher with why it cannot answer its own change.
$read = [
    // The chart's box is watched and the chart inside it is resized: ECharts sizes its canvas, never the box.
    'com_alfa/js/admin/charts.js' => ['Resize', 'Resize'],
    // A tour step's class and hidden are watched by a callback that only schedules one scan by a timer; the page's
    // children are watched to find new steps, and a step found is given a mark attribute, which nothing watches.
    'com_alfa/js/admin/tours.js' => ['Mutation', 'Mutation'],
];
$inventory = [];

foreach ($scripts as $path => $js) {
    $kinds = array_column($watchersOf($js), 'kind');

    if ($kinds !== []) {
        $inventory[$path] = $kinds;
    }
}

$check('[O1] every watcher of the shipped scripts is one read and listed', $inventory, $read);

echo "\nO2 to O4 no watcher answers its own change\n";

foreach ($scripts as $path => $js) {
    if (isset($inventory[$path])) {
        $check("[O2-O4] ★ {$path}", $judge($js), []);
    }
}

echo "\nobserver loops: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
