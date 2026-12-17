<?php

/**
 * A RUN'S ORDER STATUSES, AND WHAT A STATUS'S SAVE WRITES, ARE THIS PROCESS'S COPIES.
 * tests/harness/OwnStatuses.php holds the status table, its name tables and the administrator recipients in this
 * process's copies (ProcessSeam): a suite that saves statuses through the status's model wrote the recipients to the
 * shop's own table.
 *   [OS1] ★ every table the status's model inserts into, updates or deletes from is one the kit holds, and so is every
 *         table its names are saved for; the recipients among them
 *
 * The code is read; no database is reached.
 *
 *   php tests/setup/own-statuses-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/own-statuses-suite.php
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
    $options[$name] = $value;
}

$repository = \dirname(__DIR__, 2);
$installed = !is_dir($repository . '/administrator/src');

\define('_JEXEC', 1);

if ($installed) {
    \define('JPATH_BASE', getcwd());
    require_once JPATH_BASE . '/includes/defines.php';
    require_once JPATH_BASE . '/includes/framework.php';
} else {
    $docroot = rtrim((string) ($options['joomla'] ?? ''), '/');

    if (!is_file($docroot . '/administrator/includes/defines.php')) {
        fwrite(STDERR, "Run with joomla=<docroot> from the repository: Joomla's classes are read.\n");
        exit(2);
    }

    \define('JPATH_BASE', $docroot . '/administrator');
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
}

require_once \dirname(__DIR__) . '/harness/OwnStatuses.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "A run's order statuses, in its own copies\n" . str_repeat('=', 70) . "\n";

// [OS1] what the status's model writes, read from its code.
$model = ($installed ? JPATH_ADMINISTRATOR . '/components/com_alfa/src' : $repository . '/administrator/src') . '/Model/OrderstatusModel.php';
$code = (string) file_get_contents($model);
preg_match_all('/->(?:insert|update|delete)\(\$[a-z]+->quoteName\(\'#__([a-z0-9_]+)\'\)/', $code, $written);
preg_match_all("/tableName:\\s*'#__([a-z0-9_]+)'/", $code, $saved);
$written = array_values(array_unique([...$written[1], ...$saved[1]]));
sort($written);
$check('[OS1] ★ every table the status\'s model writes is held, the recipients among them (' . \count($written) . ' named)',
    [\in_array('alfa_orderstatus_recipients', $written, true), array_values(array_diff($written, OwnStatuses::HELD))], [true, []]);

echo "\nown statuses: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
