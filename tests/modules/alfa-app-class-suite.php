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
 * WHAT IT READS: what the core package installs, taken from its manifests. The component's manifest (alfa.xml) names
 * the plugins and modules it bundles; each extension's web asset manifest (joomla.asset.json, in its media folder)
 * names its stylesheets and scripts; the component's code registers two more by their own address
 * (registerAndUseStyle, registerAndUseScript), and actions.js links the action frame's stylesheet (frame.css) by a name
 * it puts together. A file that sits in the same folders on a site and that none of these names is not the package's
 * (a copy an earlier build left, which Joomla never deletes, or another extension's): it is left out and named in a
 * note. In the repository a further check proves the reading misses no stylesheet or script the package ships.
 *
 *   [AA1] ★ no rule of the component's stylesheets (storefront, administrator, the plugins it bundles, the sources and
 *         the minified copies) names a module's or a plugin's root: .mod-alfa-..., .mod-easy-articles...,
 *         .alfasearch-..., .alfa-products, .product-parts, or any other .mod-... class but Joomla's breadcrumb.
 *   [AA2] ★ no rule names the wrapper's id (#alfa-app): the class is what a rule means.
 *   [AA3] every storefront rule (every stylesheet but the administrator's own, so the validation feedback shared by
 *         both too) starts at the shared class (:where(.alfa-app) or :where(.alfa-app.<root>)), but the three roots
 *         outside the shop's class, each named: the design tokens (:root), the lightbox's skin (.glightbox-storefront,
 *         GLightbox's own root) and Joomla's breadcrumb (.mod-breadcrumbs__item).
 *   [AA4] ★ the markup: the storefront's and the administrator's wrapper print id="alfa-app" and class alfa-app; the
 *         cart, catalogue, filters and search modules carry alfa-app on their outer element; the two roots a script
 *         appends outside the wrapper (the added to cart card, the search panel) carry it on their own root.
 *   [AA5] ★ the scripts read the wrapper's id only where they mean the component's page: the filters module's
 *         listing (1, the results it fills and marks busy), the variant reload's product page (1), the orders screen
 *         (2); no other.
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
 * @since      3.0.0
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
        '#^alfa\.xml$#' => 'administrator/components/com_alfa/alfa.xml',
        '#^media/(css|js|joomla\.asset\.json)(/|$)#' => 'media/com_alfa/$1$2',
        '#^plugins/([\w-]+)/(\w+)/media/#' => 'media/plg_$1_$2/',
        '#^modules/(mod_\w+)/media/#' => 'media/$1/',
        '#^site/(src|layouts|tmpl)(/|$)#' => 'components/com_alfa/$1$2',
        '#^administrator/src(/|$)#' => 'administrator/components/com_alfa/src$1',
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
 * Every file below a folder of the tree with one of the extensions, as the repository names them.
 *
 * @param string $folder The folder as the repository names it.
 * @param list<string> $extensions The file extensions, without the dot.
 *
 * @return list<string> The files, as the repository names them.
 */
function tree_of(string $folder, array $extensions): array
{
    $base = path_of($folder);
    $found = [];

    if (!is_dir($base)) {
        return [];
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (\in_array(strtolower((string) pathinfo((string) $file, PATHINFO_EXTENSION)), $extensions, true)) {
            $found[] = $folder . '/' . str_replace('\\', '/', substr((string) $file, \strlen($base) + 1));
        }
    }

    sort($found);

    return $found;
}

/**
 * The extensions the core package installs, from the component's manifest: the component, then each plugin and each
 * module it bundles, by the name of its media folder on a site, with where the repository keeps its media and code.
 *
 * @return array<string, array{media: string, code: string}> Keyed by the media folder's name (com_alfa,
 *         plg_<group>_<name>, mod_<name>).
 */
function package_extensions(): array
{
    $manifest = @simplexml_load_file(path_of('alfa.xml'));
    $extensions = ['com_alfa' => ['media' => 'media', 'code' => '']];

    if (!$manifest instanceof SimpleXMLElement) {
        return $extensions;
    }

    foreach ($manifest->plugins->plugin ?? [] as $plugin) {
        $folder = 'plugins/' . (string) $plugin['group'] . '/' . (string) $plugin['plugin'];
        $extensions['plg_' . (string) $plugin['group'] . '_' . (string) $plugin['plugin']] = ['media' => $folder . '/media', 'code' => $folder];
    }

    foreach ($manifest->modules->module ?? [] as $module) {
        $folder = 'modules/' . (string) $module['module'];
        $extensions[(string) $module['module']] = ['media' => $folder . '/media', 'code' => $folder];
    }

    return $extensions;
}

/**
 * A media address (an asset's uri, or a path below the site's media folder) as the repository names the file, '' when
 * it is not one of the package's own extensions.
 *
 * @param string $uri The address: com_alfa/site/list.min.css as a web asset names it, or media/com_alfa/css/... .
 * @param string $type css or js, the folder Joomla looks in for an asset's uri.
 * @param array<string, array{media: string, code: string}> $extensions The package's extensions.
 *
 * @return string The file, as the repository names it.
 */
function media_file(string $uri, string $type, array $extensions): string
{
    if (preg_match('#^media/([\w-]+)/(.+)$#', $uri, $match) === 1) {
        return isset($extensions[$match[1]]) ? $extensions[$match[1]]['media'] . '/' . $match[2] : '';
    }

    if (preg_match('#^([\w-]+)/(.+)$#', $uri, $match) === 1) {
        return isset($extensions[$match[1]]) ? $extensions[$match[1]]['media'] . '/' . $type . '/' . $match[2] : '';
    }

    return '';
}

/**
 * The stylesheets or scripts of the core package: each extension's registered ones (joomla.asset.json), those the code
 * registers by its own address, and the named ones; each with its source beside its minified copy. A library that
 * ships minified with no source of the package's beside it (intl-tel-input's, GLightbox's) is the library's.
 *
 * @param string $type css or js.
 * @param array<string, array{media: string, code: string}> $extensions The package's extensions.
 * @param list<string> $named Files the package loads by a name its code puts together, as the repository names them.
 *
 * @return list<string> The files, as the repository names them.
 */
function package_files(string $type, array $extensions, array $named): array
{
    $assetType = $type === 'css' ? 'style' : 'script';
    $minified = $named;

    foreach ($extensions as $extension) {
        $registry = json_decode((string) @file_get_contents(path_of($extension['media'] . '/joomla.asset.json')), true);

        foreach ((array) ($registry['assets'] ?? []) as $asset) {
            if (($asset['type'] ?? '') === $assetType && \is_string($asset['uri'] ?? null)) {
                $minified[] = media_file($asset['uri'], $type, $extensions);
            }
        }
    }

    // What the code registers by its own address: registerAndUseStyle('name', 'media/com_alfa/css/...').
    $code = array_merge(tree_of('administrator/src', ['php']), tree_of('site/src', ['php']));

    foreach ($extensions as $extension) {
        if ($extension['code'] !== '') {
            $code = array_merge($code, tree_of($extension['code'] . '/src', ['php']), tree_of($extension['code'] . '/services', ['php']));
        }
    }

    foreach ($code as $file) {
        preg_match_all('/registerAndUse' . ($type === 'css' ? 'Style' : 'Script') . '\(\s*[\'"][^\'"]+[\'"]\s*,\s*[\'"](media\/[^\'"]+)[\'"]/', (string) file_get_contents(path_of($file)), $found);

        foreach ($found[1] as $uri) {
            $minified[] = media_file($uri, $type, $extensions);
        }
    }

    $files = [];

    foreach (array_unique(array_filter($minified)) as $file) {
        $source = (string) preg_replace('/\.min\.' . $type . '$/', '.' . $type, $file);

        if (!is_file(path_of($source))) {
            continue;
        }

        $files[] = $source;

        if ($source !== $file && is_file(path_of($file))) {
            $files[] = $file;
        }
    }

    $files = array_values(array_unique($files));
    sort($files);

    return $files;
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

// The stylesheets of the component and of the plugins it bundles, as its manifests name them, each source with its
// minified copy (what Joomla loads with debug off). The action frame's stylesheet is linked by actions.js, by a name
// it puts together ('media/com_alfa/css/admin/frame' + form + '.css').
$extensions = package_extensions();
$bundled = array_filter($extensions, static fn (string $name): bool => !str_starts_with($name, 'mod_'), ARRAY_FILTER_USE_KEY);
$stylesheets = package_files('css', $bundled, ['media/css/admin/frame.min.css']);
$storefront = array_values(array_filter($stylesheets, static fn (string $file): bool => !str_starts_with($file, 'media/css/admin/')));

check('[AA1] the package\'s manifests were read: the component, its plugins and modules, the stylesheets', [\count($extensions) > 10, \count($stylesheets) > 40, \count($storefront) > 20], [true, true, true]);

// The stylesheets in the same folders that the package does not name, and the sources the package ships.
$present = [];

foreach ($bundled as $extension) {
    foreach (tree_of($extension['media'] . '/css', ['css']) as $file) {
        if (is_file(path_of((string) preg_replace('/\.min\.css$/', '.css', $file)))) {
            $present[] = $file;
        }
    }
}

$unnamed = array_values(array_diff($present, $stylesheets));

if ($repository) {
    check('[AA1] the reading misses no stylesheet the package ships: each is registered, registered by the code or named', $unnamed, []);
} elseif ($unnamed !== []) {
    echo '  note  left out, not installed by this package: ' . implode(', ', $unnamed) . "\n";
}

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

check('[AA4] ★ the administrator\'s wrapper prints the id and the class, in the one place its two base views draw it', [
    substr_count($read('administrator/src/View/HtmlPage.php'), '<div id="alfa-app" class="alfa-app" data-view="'),
    substr_count($read('administrator/src/View/HtmlView.php'), '$this->drawScreen('),
    substr_count($read('administrator/src/View/AlfaFormView.php'), '$this->drawScreen('),
], [1, 1, 1]);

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

// [AA5] The scripts' uses of the wrapper's id, counted in their code: the component's and its modules' scripts, as
// their manifests name them.
$scripts = package_files('js', $extensions, []);
$presentScripts = [];

foreach ($extensions as $extension) {
    foreach (tree_of($extension['media'] . '/js', ['js']) as $file) {
        if (is_file(path_of((string) preg_replace('/\.min\.js$/', '.js', $file)))) {
            $presentScripts[] = $file;
        }
    }
}

$unnamedScripts = array_values(array_diff($presentScripts, $scripts));

if ($repository) {
    check('[AA5] the reading misses no script the package ships: each is registered or registered by the code', $unnamedScripts, []);
} elseif ($unnamedScripts !== []) {
    echo '  note  left out, not installed by this package: ' . implode(', ', $unnamedScripts) . "\n";
}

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
check('[AA5] ★ the id only where the code means the component\'s page', $uses, ['filters.js' => 1, 'orders-list.js' => 2, 'variant.js' => 1]);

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

// The counts check() keeps.
$passed = (int) $GLOBALS['pass'];
$failed = (int) $GLOBALS['fail'];
echo ($failed ? "  {$failed} FAILED, " : '  ') . "{$passed}/" . ($passed + $failed) . " passed\n";

exit($failed ? 1 : 0);
