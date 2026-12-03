<?php

/**
 * THE SHARED CLASS: THE COMPONENT'S STYLES SCOPE ONLY WITH :where(.alfa-app), AND THE ID MEANS THE PAGE.
 *
 * The component's wrapper is <div id="alfa-app" class="alfa-app ...">: the id names the component's page, once per
 * page; the class is the scope every component rule is written under, carried too by the outer element of every
 * module and plugin that draws the shop's parts (a card, a price, a button, the cart's lines). The component's
 * stylesheets name no module or plugin: each extension styles what is its own. This suite reads the files and proves
 * it. It needs no database and boots nothing; it runs from the repository's root (the gate) and from a site's root
 * (an install), where it reads the installed copies.
 *
 *   [AA1] ★ no rule of the component's stylesheets (storefront, administrator, the form field plugins, the sources
 *         and the minified copies) names a module's or a plugin's root: .mod-alfa-..., .mod-easy-articles...,
 *         .alfasearch-..., .alfa-products, .product-parts, or any other .mod-... class but Joomla's breadcrumb.
 *   [AA2] ★ no rule names the wrapper's id (#alfa-app): the class is what a rule means.
 *   [AA3] every storefront rule starts at the shared class (:where(.alfa-app) or :where(.alfa-app.<root>)), but the
 *         three roots outside the shop's class, each named: the design tokens (:root), the lightbox's skin
 *         (.glightbox-storefront, GLightbox's own root) and Joomla's breadcrumb (.mod-breadcrumbs__item).
 *   [AA4] ★ the markup: the storefront's and the administrator's wrapper print id="alfa-app" and class alfa-app; the
 *         cart, catalogue, filters and search modules carry alfa-app on their outer element; the two roots a script
 *         appends outside the wrapper (the added to cart card, the search panel) carry it on their own root.
 *   [AA5] ★ the scripts read the wrapper's id only where they mean the component's page: the filters module's
 *         listing (2), the variant reload's product page (1), the orders screen (2); no other.
 *   [AA6] the search module prints no fixed id: each id ends in the module's id, and its script finds its parts
 *         inside its own root, so two search modules on a page work and repeat no id.
 *
 *   php tests/modules/alfa-app-class-suite.php                                             (repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/modules/alfa-app-class-suite.php    (install)
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 * @since      2.3.0
 */

PHP_SAPI === 'cli' or exit;

$root = (string) getcwd();
$repository = is_file($root . '/alfa.xml') && is_dir($root . '/media/css/site');

if (!$repository && !is_dir($root . '/media/com_alfa/css/site')) {
    fwrite(STDERR, "Run from the repository's root or from a site's root with Alfa Commerce installed.\n");
    exit(2);
}

/**
 * A file's path in this tree: the repository's own, or where the install put it.
 *
 * @param string $file The file as the repository names it.
 *
 * @return string The absolute path.
 */
function path_of(string $file): string
{
    global $root, $repository;

    if ($repository) {
        return $root . '/' . $file;
    }

    $map = [
        '#^media/(css|js)/#' => 'media/com_alfa/$1/',
        '#^plugins/alfa-form-fields/(\w+)/media/#' => 'media/plg_alfa-form-fields_$1/',
        '#^modules/(mod_\w+)/media/#' => 'media/$1/',
        '#^site/(src|layouts|tmpl)/#' => 'components/com_alfa/$1/',
        '#^administrator/src/#' => 'administrator/components/com_alfa/src/',
    ];

    foreach ($map as $pattern => $replacement) {
        if (preg_match($pattern, $file) === 1) {
            return $root . '/' . preg_replace($pattern, $replacement, $file);
        }
    }

    return $root . '/' . $file;
}

/**
 * The files of a folder of the tree that match a pattern, as the repository names them.
 *
 * @param string $folder The folder as the repository names it.
 * @param string $pattern A glob pattern for the file names.
 *
 * @return list<string> The files, as the repository names them.
 */
function files_of(string $folder, string $pattern): array
{
    $found = glob(path_of($folder) . '/' . $pattern) ?: [];
    sort($found);

    return array_map(static fn (string $path): string => $folder . '/' . basename($path), $found);
}

/**
 * Every selector of a stylesheet, one by one (a list split at its commas), outside @keyframes, comments set aside.
 *
 * @param string $css The stylesheet.
 *
 * @return list<string> The selectors.
 */
function selectors_of(string $css): array
{
    $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
    $selectors = [];
    $stack = [];
    $buffer = '';
    $length = \strlen($css);

    for ($i = 0; $i < $length; $i++) {
        $char = $css[$i];

        if ($char === '{') {
            $prelude = trim($buffer);
            $buffer = '';
            $inFrames = $stack !== [] && str_starts_with(end($stack), '@keyframes');
            $stack[] = $prelude;

            if ($prelude !== '' && $prelude[0] !== '@' && !$inFrames) {
                foreach (preg_split('/,(?![^()]*\))/', $prelude) as $part) {
                    $selectors[] = trim((string) preg_replace('/\s+/', ' ', $part));
                }
            }
        } elseif ($char === '}') {
            array_pop($stack);
            $buffer = '';
        } elseif ($char === ';') {
            $buffer = '';
        } else {
            $buffer .= $char;
        }
    }

    return $selectors;
}

/**
 * A script's code without its comments: block comments and lines that are a comment.
 *
 * @param string $js The script.
 *
 * @return string The code.
 */
function code_of(string $js): string
{
    $js = (string) preg_replace('#/\*.*?\*/#s', '', $js);

    return (string) preg_replace('#^\s*//.*$#m', '', $js);
}

$pass = 0;
$fail = 0;

/**
 * One check: what is got against what is wanted.
 *
 * @param string $what What the check proves.
 * @param mixed $got What the files say.
 * @param mixed $want What they must say.
 *
 * @return void
 */
function check(string $what, mixed $got, mixed $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
}

// The component's stylesheets: the storefront's, the administrator's and the form field plugins', each source with
// its minified copy (what Joomla loads with debug off). A library that ships minified, with no source of ours beside
// it (intl-tel-input's), is the library's and is left out.
$ours = static fn (string $file): bool => !str_ends_with($file, '.min.css') || is_file(path_of(substr($file, 0, -8) . '.css'));
$storefront = array_values(array_filter(array_merge(
    files_of('media/css/site', '*.css'),
    files_of('plugins/alfa-form-fields/choice/media/css', '*.css'),
    files_of('plugins/alfa-form-fields/tel/media/css', '*.css'),
), $ours));
$stylesheets = array_merge($storefront, array_values(array_filter(files_of('media/css/admin', '*.css'), $ours)));

check('[AA1] the stylesheets are found', \count($stylesheets) > 40 && \count($storefront) > 20, true);

$moduleRoots = [];
$idRules = [];
$outside = [];
// The roots outside the shop's class, each for its reason (see [AA3] above).
$ownRoots = '/^(:root|:is\(:root|\.glightbox-storefront\b|:where\(\.mod-breadcrumbs__item\))/';

foreach ($stylesheets as $file) {
    foreach (selectors_of((string) file_get_contents(path_of($file))) as $selector) {
        if (preg_match('/\.(mod-(?!breadcrumbs__item\b)[\w-]+|alfasearch[\w-]*|alfa-products|product-parts)\b/', $selector) === 1) {
            $moduleRoots[] = basename($file) . ': ' . $selector;
        }

        if (str_contains($selector, '#alfa-app')) {
            $idRules[] = basename($file) . ': ' . $selector;
        }

        if (\in_array($file, $storefront, true) && !str_starts_with($selector, ':where(.alfa-app') && preg_match($ownRoots, $selector) !== 1) {
            $outside[] = basename($file) . ': ' . $selector;
        }
    }
}

check('[AA1] ★ no rule names a module\'s or a plugin\'s root', \array_slice(array_values(array_unique($moduleRoots)), 0, 8), []);
check('[AA2] ★ no rule names the wrapper\'s id', \array_slice(array_values(array_unique($idRules)), 0, 8), []);
check('[AA3] every storefront rule starts at the shared class, but the three named roots', \array_slice(array_values(array_unique($outside)), 0, 8), []);

// [AA4] The markup.
$read = static fn (string $file): string => (string) @file_get_contents(path_of($file));
$site = $read('site/src/View/HtmlView.php');
check('[AA4] ★ the storefront\'s wrapper prints the id and the class, the page\'s class after it', [
    str_contains($site, "echo '<div id=\"alfa-app\" class=\"' . htmlspecialchars(\$class, ENT_QUOTES, 'UTF-8') . '\""),
    str_contains($site, "\$class = trim('alfa-app ' . \$this->pageClass);"),
], [true, true]);

foreach (['administrator/src/View/HtmlView.php', 'administrator/src/View/AlfaFormView.php'] as $file) {
    check('[AA4] ★ the administrator\'s wrapper prints the id and the class: ' . basename(\dirname($file)) . '/' . basename($file), substr_count($read($file), '<div id="alfa-app" class="alfa-app" data-view="'), 1);
}

$roots = [
    'mod_alfa_cart' => 'mod-alfa-cart',
    'mod_alfa_catalog' => 'mod-alfa-catalog',
    'mod_alfa_filters' => 'mod-alfa-filters-wrapper',
    'mod_alfa_search' => 'alfasearch-wrapper',
];
$carried = [];

foreach ($roots as $module => $class) {
    preg_match('/<div class="([^"]*\b' . preg_quote($class, '/') . '\b[^"]*)"/', $read('modules/' . $module . '/tmpl/default.php'), $match);
    $carried[$module] = preg_split('/\s+/', (string) ($match[1] ?? ''))[0] ?? '';
}

check('[AA4] ★ every module that draws the shop\'s parts carries alfa-app first on its outer element', $carried, array_fill_keys(array_keys($roots), 'alfa-app'));
check('[AA4] ★ the added to cart card carries alfa-app on each of its three roots', [substr_count($read('site/layouts/cart/added.php'), '<div class="alfa-app cart-added" data-cart-added'), substr_count($read('site/layouts/cart/added.php'), 'class="cart-added"')], [3, 0]);
check('[AA4] ★ the search panel carries alfa-app on its root', substr_count($read('site/layouts/search/enhance_templates.php'), '<div class="alfa-app search-enhance"'), 1);

// [AA5] The scripts' uses of the wrapper's id, counted in their code.
$scripts = array_merge(
    files_of('media/js/site', '*.js'),
    files_of('media/js/site/item', '*.js'),
    files_of('media/js/site/cart', '*.js'),
    files_of('media/js/site/search', '*.js'),
    files_of('media/js/site/validate', '*.js'),
    files_of('media/js/admin', '*.js'),
    files_of('modules/mod_alfa_cart/media/js', '*.js'),
    files_of('modules/mod_alfa_catalog/media/js', '*.js'),
    files_of('modules/mod_alfa_filters/media/js', '*.js'),
    files_of('modules/mod_alfa_search/media/js', '*.js'),
);
$uses = [];

foreach ($scripts as $file) {
    if (str_contains($file, '.min.')) {
        continue;
    }

    $count = preg_match_all('/#alfa-app\b|getElementById\(\s*[\'"]alfa-app[\'"]\s*\)/', code_of((string) file_get_contents(path_of($file))));

    if ($count > 0) {
        $uses[basename($file)] = $count;
    }
}

ksort($uses);
check('[AA5] the scripts are found', \count($scripts) > 30, true);
check('[AA5] ★ the id only where the code means the component\'s page', $uses, ['filters.js' => 2, 'orders-list.js' => 2, 'variant.js' => 1]);

// [AA6] The search module.
$search = $read('modules/mod_alfa_search/tmpl/default.php');
preg_match_all('/\bid="([^"]*)"/', $search, $ids);
check('[AA6] every id the search module prints ends in the module\'s id', array_values(array_filter($ids[1], static fn (string $id): bool => !str_ends_with($id, '<?php echo (int) $module->id; ?>'))), []);
check('[AA6] the search module prints its three ids', \count($ids[1]), 3);
$searchbar = code_of($read('modules/mod_alfa_search/media/js/searchbar.js'));
check('[AA6] its script reads no element by a fixed id and starts one search per module root', [
    preg_match('/querySelector\(\s*[\'"]#|getElementById\(/', $searchbar),
    str_contains($searchbar, "document.querySelectorAll('.alfasearch-wrapper').forEach("),
], [0, true]);

echo ($fail ? "  {$fail} FAILED, " : '  ') . "{$pass}/" . ($pass + $fail) . " passed\n";

exit($fail ? 1 : 0);
