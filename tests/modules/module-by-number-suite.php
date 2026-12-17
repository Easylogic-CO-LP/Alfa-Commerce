<?php

/**
 * A MODULE READ BY ITS NUMBER IS ONE THE VISITOR IS SERVED: PUBLISHED, WITHIN ITS DATES, OF THEIR VIEW LEVELS.
 *
 * The scripts of the cart, filters, search and catalog modules ask the server by the number of the module they belong
 * to. The request names no page, so each module reads its settings itself, and must leave out what Joomla leaves out of
 * a page: a module not published, for other visitors, whose publishing has not begun, or is over, or of another kind.
 *
 *   [MN1] ★ each module the visitor is served is read by its own number, whichever of several it is.
 *   [MN2] ★ a number that is no such module: the cart and the filters are answered by the first one of the page, the
 *         search refuses it, the catalog has none.
 *
 * Joomla's own application and modules from the docroot, on a site with its database in memory
 * (tests/harness/MemorySite.php).
 *
 *   php tests/modules/module-by-number-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/modules/module-by-number-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Module\AlfaCart\Site\Helper\AlfaCartHelper;
use Alfa\Module\AlfaCatalog\Site\Helper\AlfaCatalogHelper;
use Alfa\Module\AlfaFilters\Site\Helper\AlfaFiltersHelper;
use Alfa\Module\AlfaSearch\Site\Helper\AlfaSearchHelper;
use Joomla\Input\Input;
use Joomla\Registry\Registry;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

/** The modules that are read by their number, each with where its own stand among the site's modules. */
const KINDS = ['mod_alfa_cart' => 100, 'mod_alfa_filters' => 200, 'mod_alfa_search' => 300, 'mod_alfa_catalog' => 400];

/** The modules there are of each kind, by their number in it, and what each is beside published for everybody. */
const EACH = [
    1 => [],
    2 => [],
    3 => ['published' => 0],
    4 => ['access' => 3],
    5 => ['publish_up' => '2999-01-01 00:00:00'],
    6 => ['publish_down' => '2020-01-01 00:00:00'],
    7 => ['publish_up' => '2020-01-01 00:00:00', 'publish_down' => '2999-01-01 00:00:00'],
];

/** A module of another kind, and a number that is none. */
const OTHER = 500;
const NONE = 999;

require_once \dirname(__DIR__) . '/harness/ThisCopy.php';
require_once \dirname(__DIR__) . '/harness/MemorySite.php';
ThisCopy::orRefuse(docroot: $docroot, parts: ['component', 'site', ...array_map(static fn (string $kind): string => 'module:' . $kind, array_keys(KINDS))]);

if (($request = MemorySite::requested()) !== null) {
    // Each module says which it is in its settings.
    $modules = [OTHER => ['module' => 'mod_custom', 'menuid' => 0, 'params' => ['number' => OTHER]]];

    foreach (KINDS as $kind => $from) {
        foreach (EACH as $number => $what) {
            $modules[$from + $number] = ['module' => $kind, 'menuid' => 0, 'params' => ['number' => $from + $number]] + $what;
        }
    }

    ksort($modules);
    MemorySite::start(docroot: $docroot, request: $request, modules: $modules);
    $private = static fn (string $class, string $method, mixed ...$with): mixed => (new ReflectionMethod($class, $method))->invoke(null, ...$with);
    // The settings a module reads for a number, as its own AJAX answer reads them.
    $read = static fn (int $number): mixed => match ($request['kind']) {
        'mod_alfa_cart' => AlfaCartHelper::instanceParams(new Input(['module_id' => (string) $number]))?->get('number'),
        'mod_alfa_filters' => (static function () use ($private, $number): mixed {
            $_SERVER['HTTP_X_MODULE_ID'] = (string) $number;

            return $private(AlfaFiltersHelper::class, 'getParams')->get('number');
        })(),
        'mod_alfa_search' => (static function () use ($private, $number): mixed {
            try {
                return $private(AlfaSearchHelper::class, 'instanceParams', $number)->get('number');
            } catch (RefusedException) {
                return 'refused';
            }
        })(),
        'mod_alfa_catalog' => (static function () use ($private, $number): mixed {
            $module = $private(AlfaCatalogHelper::class, 'loadModule', $number);

            return $module === null ? 'none' : (new Registry($module->params))->get('number');
        })(),
        default => 'no such request',
    };

    MemorySite::answer(array_map($read, $request['numbers']));
    exit(0);
}

require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

echo "A module read by its number is one the visitor is served\n" . str_repeat('=', 70) . "\n";

$run = sys_get_temp_dir() . '/alfa-module-number-' . bin2hex(random_bytes(4));
ProcessEnd::folder($run);
mkdir($run);

foreach (KINDS as $kind => $from) {
    $read = static fn (array $numbers): mixed => MemorySite::ask(docroot: $docroot, request: ['kind' => $kind, 'numbers' => $numbers], folder: $run);
    $served = [$from + 1, $from + 2, $from + 7];
    $check("[MN1] ★ {$kind}: each module the visitor is served by its own settings", $read($served), $served);
    $check("[MN2] ★ {$kind}: one not published, for other visitors, not begun, over, of another kind, and no module at all", $read([$from + 3, $from + 4, $from + 5, $from + 6, OTHER, NONE]), array_fill(0, 6, match ($kind) {
        'mod_alfa_search' => 'refused',
        'mod_alfa_catalog' => 'none',
        default => $from + 1,
    }));
}

echo "\nmodule by its number: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
