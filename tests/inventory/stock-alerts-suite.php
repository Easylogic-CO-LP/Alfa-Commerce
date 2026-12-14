<?php

/**
 * BACK-IN-STOCK ALERTS: A VISITOR ASKS TO BE TOLD BY E-MAIL WHEN A PRODUCT, OR A VARIANT OF IT, CAN BE BOUGHT AGAIN.
 *
 * The notify button of a product the shop sells but that is out of stock, with the stock action Notify, opens a small
 * window over the page: an e-mail address and a consent box. The request is kept in the shop's own table
 * (#__alfa_stock_alerts) until the product can be bought again.
 *
 *   [SA1] ★ the table: the install SQL and 2.3.0.sql make it alike, and the installer's NEW_TABLES lists it, so an
 *         updated shop gets it as a new one does.
 *
 * Reads files only: nothing is written.
 *
 *   php tests/inventory/stock-alerts-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/inventory/stock-alerts-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\define('_JEXEC', 1);

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[$name] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

if (!is_file($docroot . '/libraries/vendor/autoload.php')) {
    fwrite(STDERR, "No Joomla vendor folder under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

$loader = require $docroot . '/libraries/vendor/autoload.php';
\define('JPATH_ROOT', $docroot);
\define('JPATH_ADMINISTRATOR', $docroot . '/administrator');
\define('JPATH_SITE', $docroot);

// The repository's root, or the installed component's administrator folder, which holds the tests.
$root = \dirname(__DIR__, 2);
$installed = !is_dir($root . '/administrator/src');
// Where a file named by its place in the repository is: there, or where Joomla installs it.
$path = static function (string $file) use ($root, $installed, $docroot): string {
    if (!$installed) {
        return $root . '/' . $file;
    }

    return match (true) {
        str_starts_with($file, 'administrator/') => $root . '/' . substr($file, \strlen('administrator/')),
        str_starts_with($file, 'site/') => $docroot . '/components/com_alfa/' . substr($file, \strlen('site/')),
        str_starts_with($file, 'script.php') => $root . '/script.php',
        default => $root . '/' . $file,
    };
};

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
// What a check reads, or why it could not be read: a build without the change fails the check, it does not stop the run.
$try = static function (callable $read): mixed {
    try {
        return $read();
    } catch (\Throwable $e) {
        return 'threw ' . $e::class . ': ' . $e->getMessage();
    }
};

echo "Back-in-stock alerts\n" . str_repeat('=', 70) . "\n";

// ── SA1 ─────────────────────────────────────────────────────────────────────
// The table's CREATE as a file writes it, '' when it has none.
$create = static fn (string $sql, string $table): string => preg_match('/CREATE TABLE IF NOT EXISTS `' . preg_quote($table, '/') . '` \(.*?\) ENGINE=[^\n]*;[ \t]*$/ms', $sql, $found) === 1 ? $found[0] : '';
$install = (string) file_get_contents($path('administrator/sql/install.mysql.utf8.sql'));
$update = (string) file_get_contents($path('administrator/sql/updates/mysql/2.3.0.sql'));
$check('[SA1] ★ the install SQL and 2.3.0.sql make #__alfa_stock_alerts alike, with one waiting request per address and unit and one row per unsubscribe secret; NEW_TABLES lists it', $try(static function () use ($install, $update, $create, $path): array {
    if (!class_exists('com_alfaInstallerScript', false)) {
        require_once $path('script.php');
    }

    $made = $create($install, '#__alfa_stock_alerts');

    return [
        $made !== '',
        $made === $create($update, '#__alfa_stock_alerts'),
        str_contains($made, 'UNIQUE KEY `idx_waiting` (`id_item`, `id_combination`, `email`, `waiting`)'),
        str_contains($made, 'UNIQUE KEY `idx_token` (`token`)'),
        \in_array('#__alfa_stock_alerts', (new \ReflectionClassConstant('com_alfaInstallerScript', 'NEW_TABLES'))->getValue(), true),
    ];
}), [true, true, true, true, true]);

echo str_repeat('-', 70) . "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
