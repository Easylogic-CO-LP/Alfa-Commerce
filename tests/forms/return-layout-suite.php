<?php

/**
 * A RECORD OPENED FROM ANOTHER PAGE GOES BACK THERE ON CLOSE AND SAVE & CLOSE.
 *
 * What this pins, without a database:
 *
 *   R1   the shared layout form/return.php prints one hidden field, return, with the request's return value and
 *        nothing else: empty when the form was opened from its list, the value as given otherwise, base64 characters
 *        only;
 *   R2   AlfaHelper::returnPage() is the base64 of the request's address as index.php with its query, no scheme or
 *        host, and on a record form the address of the form's edit task (the one way a form is reached); both are
 *        internal to Uri::isInternal() whatever host the request or the configuration names;
 *   R3   AlfaHelper::withReturn() appends the page, url encoded, to a link that opens a record and leaves a list link
 *        as it is; the hidden field reads back exactly what was sent;
 *   R4   every record form renders the layout beside its form token, and each passes php -l;
 *   R5   every layout of com_alfa is rendered as Joomla renders a component's layouts, so a template overrides it in
 *        html/layouts/com_alfa: walking the sources of the component, its plugins and its modules (the manifest's
 *        lists), no LayoutHelper::render(), LayoutHelper::debug() or new FileLayout() passes the component's layouts
 *        folder as its base path, directly or through a variable the file sets to it, and no field puts that folder
 *        among its layout paths; every render of a layout the component ships names com_alfa and a client whose
 *        layouts hold it; such a layout looks in the administrator template's html/layouts/com_alfa before the
 *        component's folder;
 *   R6   every template of an Alfa module is found as Joomla finds a module's templates, ModuleHelper::getLayoutPath(),
 *        so a template's html/<module> overrides it on the page and after a refresh alike: no code of the modules the
 *        manifest installs names a module's tmpl folder or includes a file by a path of its own, and the cart's items,
 *        the filters' form and an item field's options are found that way on the page and in the module's redraw. The
 *        modules are the manifest's list as it is: each one it names is found on the site and read, and the shop's
 *        cart, catalogue, filters and search modules are among them.
 *
 * Run from the docroot:
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/forms/return-layout-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
// The administrator directory from __DIR__, booted through administrator/includes like the real backend.
define('JPATH_BASE', \dirname(__DIR__, 4));

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa&view=priceaudit';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->createExtensionNamespaceMap();

// The admin template pinned by hand, as a page render would set it: the layout renders without a database.
(new ReflectionProperty(CMSApplication::class, 'template'))
    ->setValue($app, (object) ['template' => 'atum', 'params' => new Registry(), 'parent' => '', 'inheritable' => 0]);
$app->set('themeInherits', '');

$component = JPATH_ADMINISTRATOR . '/components/com_alfa';
$pass = 0;
$fail = 0;

/**
 * @param string $what What is being asserted, in words.
 * @param mixed  $got  What the code did.
 * @param mixed  $want What it had to do.
 */
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got) . "\n        want " . json_encode($want) . "\n";
};

$layout = new FileLayout('form.return', $component . '/layouts');
$input = $app->getInput();
$input->set('option', 'com_alfa');
$input->set('view', 'priceaudit');
$token = base64_encode('index.php?option=com_alfa&view=priceaudit');

// ── R1: the layout ───────────────────────────────────────────────────────────
echo "R1 the return layout\n";

$check('R1a no return value: an empty hidden field, nothing else', trim($layout->render([])), '<input type="hidden" name="return" value="">');
$input->set('return', $token);
$check('R1b a return value: the same value in the hidden field', trim($layout->render([])), '<input type="hidden" name="return" value="' . $token . '">');
$input->set('return', $token . '<x>"');
$check('R1c only base64 characters pass to the field', trim($layout->render([])), '<input type="hidden" name="return" value="' . $token . 'x">');
$input->set('return', null);

// ── R2: the page's address ───────────────────────────────────────────────────
echo "R2 the way back\n";

$check('R2a returnPage() is the base64 of index.php with the request\'s query, no scheme or host', base64_decode(AlfaHelper::returnPage(), true), 'index.php?' . Uri::getInstance()->getQuery());
$check('R2b Uri::isInternal() takes it', Uri::isInternal(base64_decode(AlfaHelper::returnPage(), true)), true);

$input->set('view', 'discount');
$input->set('layout', 'edit');
$input->set('id', 7);
$check('R2c on a record form the way back is the form\'s edit task', base64_decode(AlfaHelper::returnPage(), true), 'index.php?option=com_alfa&task=discount.edit&id=7');
$check('R2d Uri::isInternal() takes that address too', Uri::isInternal(base64_decode(AlfaHelper::returnPage(), true)), true);
$input->set('view', 'priceaudit');
$input->set('layout', null);
$input->set('id', null);

// ── R3: the links ────────────────────────────────────────────────────────────
echo "R3 the links\n";

$link = AlfaHelper::withReturn('index.php?option=com_alfa&task=item.edit&id=5');
$check('R3a a link that opens a record carries the page, url encoded', $link, 'index.php?option=com_alfa&task=item.edit&id=5&return=' . rawurlencode(AlfaHelper::returnPage()));
$check('R3b a given return is carried as given', AlfaHelper::withReturn('index.php?option=com_alfa&task=order.edit&id=9', 'QUJD'), 'index.php?option=com_alfa&task=order.edit&id=9&return=QUJD');
$check('R3c a list link is left as it is', AlfaHelper::withReturn('index.php?option=com_alfa&view=items&filter[stock]=out'), 'index.php?option=com_alfa&view=items&filter[stock]=out');
$check('R3d the field reads back what the link sent', base64_decode(rawurldecode(substr($link, strpos($link, 'return=') + 7)), true), 'index.php?' . Uri::getInstance()->getQuery());

// ── R4: every record form ────────────────────────────────────────────────────
echo "R4 the record forms\n";

$forms = glob($component . '/tmpl/*/edit.php') ?: [];
$without = [];
$broken = [];

foreach ($forms as $form) {
    $source = (string) file_get_contents($form);

    if (!str_contains($source, "LayoutHelper::render('form.return'")) {
        $without[] = basename(\dirname($form));
    }

    // Linted by the PHP this suite runs on: a bare php is whichever the PATH finds first, an older one on some hosts.
    $output = [];
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($form) . ' 2>&1', $output, $code);

    if ($code !== 0) {
        $broken[] = basename(\dirname($form));
    }
}

$check('R4a the record forms were found', \count($forms) >= 21, true);
$check('R4b every one renders the return layout', $without, []);
$check('R4c every one passes php -l', $broken, []);

// ── R5: every com_alfa layout, overridable ───────────────────────────────────
echo "R5 the layouts a template overrides\n";

/**
 * The layout renders of a source: LayoutHelper::render() and debug(), and new FileLayout(), each with its line and its
 * layout id, base path and options as written, positional or named.
 *
 * @return array<int, array{line: int, id: string, base: string, options: string}>
 */
$layoutCalls = static function (string $source): array {
    $tokens = token_get_all($source);
    $total = \count($tokens);
    $kindOf = static fn ($token) => \is_array($token) ? $token[0] : null;
    $names = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED];
    $calls = [];

    for ($i = 0; $i < $total; $i++) {
        if (!\in_array($kindOf($tokens[$i]), $names, true)) {
            continue;
        }

        $name = $tokens[$i][1];
        $open = null;

        if (preg_match('~(^|\\\\)LayoutHelper$~', $name) && $kindOf($tokens[$i + 1] ?? null) === T_DOUBLE_COLON
            && \in_array(\is_array($tokens[$i + 2] ?? null) ? $tokens[$i + 2][1] : '', ['render', 'debug'], true)) {
            [$open, $basePosition, $optionsPosition] = [$i + 3, 2, 3];
        } elseif (preg_match('~(^|\\\\)FileLayout$~', $name)) {
            $before = $i - 1;

            while ($before >= 0 && $kindOf($tokens[$before]) === T_WHITESPACE) {
                $before--;
            }

            if ($before >= 0 && $kindOf($tokens[$before]) === T_NEW) {
                [$open, $basePosition, $optionsPosition] = [$i + 1, 1, 2];
            }
        }

        if ($open === null) {
            continue;
        }

        while ($kindOf($tokens[$open] ?? null) === T_WHITESPACE) {
            $open++;
        }

        if (($tokens[$open] ?? null) !== '(') {
            continue;
        }

        $depth = 0;
        $arguments = [];
        $current = '';

        for ($at = $open; $at < $total; $at++) {
            $token = $tokens[$at];
            $text = \is_array($token) ? $token[1] : $token;

            if (\in_array($text, ['(', '[', '{'], true) || \in_array($kindOf($token), [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
                if (++$depth === 1) {
                    continue;
                }
            } elseif (\in_array($text, [')', ']', '}'], true) && --$depth === 0) {
                $arguments[] = trim($current);

                break;
            } elseif ($depth === 1 && $text === ',') {
                $arguments[] = trim($current);
                $current = '';

                continue;
            }

            if (!\in_array($kindOf($token), [T_COMMENT, T_DOC_COMMENT], true)) {
                $current .= $text;
            }
        }

        $positional = [];
        $named = [];

        foreach ($arguments as $argument) {
            if ($argument === '') {
                continue;
            }

            if (preg_match('~^(\w+)\s*:(?!:)\s*(.*)$~s', $argument, $match)) {
                $named[$match[1]] = $match[2];
            } else {
                $positional[] = $argument;
            }
        }

        $calls[] = [
            'line' => (int) $tokens[$i][2],
            'id' => $positional[0] ?? $named['layoutFile'] ?? $named['layoutId'] ?? '',
            'base' => $positional[$basePosition] ?? $named['basePath'] ?? '',
            'options' => $positional[$optionsPosition] ?? $named['options'] ?? '',
        ];
    }

    return $calls;
};

// The sources: the component's three trees (its suites aside), and the plugins and modules its manifest installs.
$manifest = simplexml_load_file($component . '/alfa.xml');
$trees = [$component, JPATH_SITE . '/components/com_alfa', (\defined('JPATH_API') ? JPATH_API : JPATH_ROOT . '/api') . '/components/com_alfa'];

foreach ($manifest === false ? [] : ($manifest->xpath('/extension/plugins/plugin') ?: []) as $plugin) {
    $trees[] = JPATH_PLUGINS . '/' . $plugin['group'] . '/' . $plugin['plugin'];
}

$moduleTrees = [];

foreach ($manifest === false ? [] : ($manifest->xpath('/extension/modules/module') ?: []) as $module) {
    $trees[] = $moduleTrees[] = JPATH_SITE . '/modules/' . $module['module'];
}

$folderPattern = "~/components/com_alfa/layouts|JPATH_COMPONENT(?:_ADMINISTRATOR|_SITE)?\\s*\\.\\s*'/layouts~";
$own = ['admin' => $component . '/layouts', 'site' => JPATH_SITE . '/components/com_alfa/layouts'];
$walked = ['trees' => 0, 'files' => 0, 'renders' => 0];
$fixedBase = [];
$notByComponent = [];

foreach ($trees as $tree) {
    if (!is_dir($tree)) {
        continue;
    }

    $walked['trees']++;

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tree, FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = $file->getPathname();

        if ($file->getExtension() !== 'php' || str_starts_with($path, $component . '/tests/')) {
            continue;
        }

        $source = (string) file_get_contents($path);
        $where = substr($path, \strlen(JPATH_ROOT) + 1);
        $walked['files']++;

        // A value as the file sets it: a variable's assignment, the expression itself otherwise.
        $valueOf = static function (string $expression) use ($source): string {
            if (!preg_match('~^\$\w+$~', $expression)) {
                return $expression;
            }

            preg_match_all('~' . preg_quote($expression, '~') . '\s*=\s*([^;]+);~', $source, $assigned);

            return implode("\n", $assigned[1]);
        };

        if (str_contains($source, 'function getLayoutPaths') && preg_match($folderPattern, $source)) {
            $fixedBase[] = $where . ' getLayoutPaths()';
        }

        foreach ($layoutCalls($source) as $call) {
            if ($call['base'] !== '' && preg_match($folderPattern, $valueOf($call['base']))) {
                $fixedBase[] = $where . ':' . $call['line'] . ' ' . $call['id'];
            }

            // A layout the component ships, named as written: it names com_alfa and a client whose layouts hold it.
            if (!preg_match("~^'([a-z0-9_.]+)'$~", $call['id'], $id) || str_starts_with($id[1], 'joomla.')) {
                continue;
            }

            $relative = '/' . str_replace('.', '/', $id[1]) . '.php';

            if (!is_file($own['admin'] . $relative) && !is_file($own['site'] . $relative)) {
                continue;
            }

            $walked['renders']++;
            $options = $valueOf($call['options']);
            $client = preg_match("~'client'\\s*=>\\s*(?:'admin'|'1'|1(?!\\d))~", $options) ? 'admin'
                : (preg_match("~'client'\\s*=>\\s*(?:'site'|'0'|0(?!\\d))~", $options) ? 'site' : null);

            if (!preg_match("~'component'\\s*=>\\s*'com_alfa'~", $options) || $client === null || !is_file($own[$client] . $relative)) {
                $notByComponent[] = $where . ':' . $call['line'] . ' ' . $id[1];
            }
        }
    }
}

// The cards: a core card names no folder of its own, so its layout is found as every other.
$cards = (string) file_get_contents($component . '/src/Card/CardRegistry.php');
$surface = (string) file_get_contents($component . '/layouts/card/surface.php');

if (preg_match($folderPattern, $cards)) {
    $fixedBase[] = substr($component, \strlen(JPATH_ROOT) + 1) . '/src/Card/CardRegistry.php layoutBase()';
}

if (!preg_match("~\\\$card\\['layout_base'\\],\\s*\\['component' => 'com_alfa', 'client' => 1\\]~", $surface)) {
    $notByComponent[] = substr($component, \strlen(JPATH_ROOT) + 1) . '/layouts/card/surface.php the card';
}

// com_alfa pinned as installed and enabled, as a page reads it from the extensions table: a layout that names its
// component asks whether that component is enabled, and this suite runs without a database.
(new ReflectionProperty(ComponentHelper::class, 'components'))
    ->setValue(null, ['com_alfa' => new ComponentRecord(['option' => 'com_alfa', 'enabled' => 1])]);

$lookup = array_map(
    static fn (string $path): string => rtrim($path, '/'),
    (new FileLayout('form.return', null, ['component' => 'com_alfa', 'client' => 1]))->getDefaultIncludePaths(),
);
$override = array_search(JPATH_ADMINISTRATOR . '/templates/atum/html/layouts/com_alfa', $lookup, true);
$ownFolder = array_search($component . '/layouts', $lookup, true);

$check('R5a the component, its plugins and its modules were read, with their layout renders',
    [$walked['trees'] >= 3, $walked['files'] >= 500, $walked['renders'] >= 100], [true, true, true]);
$check('R5b no render passes the component\'s layouts folder as its base path, and no field puts it among its layout paths', $fixedBase, []);
$check('R5c every render of a layout the component ships names com_alfa and a client whose layouts hold it', $notByComponent, []);
$check('R5d such a layout looks in the administrator template\'s html/layouts/com_alfa before the component\'s folder',
    [$override !== false, $ownFolder !== false && $override !== false && $override < $ownFolder], [true, true]);

// ── R6: every module template, overridable ───────────────────────────────────
echo "R6 the module templates a template overrides\n";

// A path that names a module's tmpl folder, written in a string; and an include of a file by a path of its own.
$tmplFolder = "~/modules/[^/'\"]+/tmpl\\b|^['\"]?/tmpl\\b~";
$ownPath = "~__DIR__|__FILE__|dirname\\s*\\(|JPATH_|\\.php['\"]~";
$moduleFiles = 0;
$fixedTmpl = [];
// The PHP files read per module the manifest names, so a module it names that the site lacks, or that holds no code,
// shows by its name.
$readPerModule = array_fill_keys(array_map('basename', $moduleTrees), 0);

foreach ($moduleTrees as $tree) {
    if (!is_dir($tree)) {
        continue;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tree, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $moduleFiles++;
        $readPerModule[basename($tree)]++;
        $where = substr($file->getPathname(), \strlen(JPATH_ROOT) + 1);
        $tokens = token_get_all((string) file_get_contents($file->getPathname()));

        foreach ($tokens as $at => $token) {
            if (!\is_array($token)) {
                continue;
            }

            if (\in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true) && preg_match($tmplFolder, $token[1])) {
                $fixedTmpl[] = $where . ':' . $token[2] . ' ' . $token[1];
            }

            if (!\in_array($token[0], [T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE], true)) {
                continue;
            }

            $expression = '';

            for ($next = $at + 1; isset($tokens[$next]) && $tokens[$next] !== ';' && !(\is_array($tokens[$next]) && $tokens[$next][0] === T_CLOSE_TAG); $next++) {
                $expression .= \is_array($tokens[$next]) ? $tokens[$next][1] : $tokens[$next];
            }

            if (preg_match($ownPath, $expression)) {
                $fixedTmpl[] = $where . ':' . $token[2] . ' ' . trim($expression);
            }
        }
    }
}

// The three a module draws again after a change: found the same way on the page and in the redraw.
$moduleSource = static fn (string $path): string => is_file(JPATH_SITE . '/modules/' . $path) ? (string) file_get_contents(JPATH_SITE . '/modules/' . $path) : '';
$cartItems = "ModuleHelper::getLayoutPath('mod_alfa_cart', 'default_items')";
$filtersForm = "ModuleHelper::getLayoutPath('mod_alfa_filters', 'default_form_content')";

$check(
    'R6a the modules the manifest installs were read: the shop\'s four among them, each found and read',
    [array_values(array_diff(['mod_alfa_cart', 'mod_alfa_catalog', 'mod_alfa_filters', 'mod_alfa_search'], array_keys($readPerModule))), array_keys(array_filter($readPerModule, static fn (int $read): bool => $read === 0)), $moduleFiles >= 50],
    [[], [], true],
);
$check('R6b no module names a module\'s tmpl folder or includes a file by a path of its own', $fixedTmpl, []);
$check('R6c the cart\'s items, the filters\' form and an item field\'s options are found through ModuleHelper::getLayoutPath() on the page and in the redraw',
    [
        str_contains($moduleSource('mod_alfa_cart/tmpl/default.php'), $cartItems),
        str_contains($moduleSource('mod_alfa_cart/src/Helper/AlfaCartHelper.php'), $cartItems),
        str_contains($moduleSource('mod_alfa_filters/tmpl/default.php'), $filtersForm),
        str_contains($moduleSource('mod_alfa_filters/src/Helper/AlfaFiltersHelper.php'), $filtersForm),
        str_contains($moduleSource('mod_alfa_filters/tmpl/default_filters.php'), "ModuleHelper::getLayoutPath('mod_alfa_filters', 'default_field')"),
    ],
    [true, true, true, true, true]);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
