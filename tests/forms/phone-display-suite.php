<?php

/**
 * A PHONE NUMBER IS SHOWN ONE WAY: INTERNATIONAL, UNLESS THE FIELD SAYS OTHERWISE.
 *
 * The phone field (the form field plugin Phone) stores a number as E.164 (+302101234567) and shows it, on the order,
 * the account and the e-mails, through its display layout (tmpl/default.php): a link that dials the E.164 number, its
 * text in the field's display format. That format had two defaults: the layout's INTERNATIONAL and the input's E164,
 * written on the input as data-display-format, which nothing reads. A shop shows a customer's number to be read, so
 * the one default is INTERNATIONAL (the country code, then the number grouped as its country writes it), and the input
 * carries no format: its script formats what is typed on its own.
 *
 *   [PD1] ★ drawn by the field's own layout from a stored number: with no format named, the text is the number
 *         INTERNATIONAL and the link dials it E.164; a field that names NATIONAL or E164 is shown so.
 *   [PD2] ★ one default in one place: the layout is the plugin's only reader of the format, with INTERNATIONAL; the
 *         input writes no format and the script reads none.
 *
 * Reads files and draws the layout in memory: no database is read and nothing is written.
 *
 *   php tests/forms/phone-display-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/forms/phone-display-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

use Joomla\Registry\Registry;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

PHP_SAPI === 'cli' or exit;
\define('_JEXEC', 1);

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[$name] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($docroot . '/includes/defines.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

\define('JPATH_BASE', $docroot);
require_once $docroot . '/includes/defines.php';
require_once JPATH_LIBRARIES . '/bootstrap.php';

// The repository's root, or the installed component's administrator folder, which holds the tests.
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$plugin = $installed ? JPATH_PLUGINS . '/alfa-form-fields/tel' : $component . '/plugins/alfa-form-fields/tel';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $installed ? $component . '/src' : $component . '/administrator/src');

// The phone library and its locale library, from the libraries this copy ships (installed: Joomla's libraries folder).
$libraries = $installed
    ? ['libphonenumber' => JPATH_LIBRARIES . '/libphonenumber/src', 'Giggsey\\Locale' => JPATH_LIBRARIES . '/giggsey/locale/src']
    : ['libphonenumber' => $component . '/libraries/lib_libphonenumber/src', 'Giggsey\\Locale' => $component . '/libraries/lib_giggsey_locale/src'];

foreach ($libraries as $namespace => $folder) {
    \JLoader::registerNamespace($namespace, $folder);
}

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ",
        json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
};

echo "A phone number is shown one way\n", str_repeat('=', 70), "\n";

// ── PD1 ─────────────────────────────────────────────────────────────────────
echo "PD1 the number as the field's layout draws it\n";

/**
 * The field's display layout, drawn for one stored number.
 *
 * @param array $params The field's settings.
 *
 * @return array{href: string, text: string}
 */
$drawn = static function (string $stored, array $params) use ($plugin): array {
    $displayData = ['field' => (object) ['value' => $stored], 'fieldParams' => new Registry(['default_region' => 'GR'] + $params)];
    ob_start();
    (static function (array $displayData, string $file): void {
        include $file;
    })($displayData, $plugin . '/tmpl/default.php');
    $html = (string) ob_get_clean();

    return [
        'href' => preg_match('/href="tel:([^"]*)"/', $html, $href) === 1 ? html_entity_decode($href[1]) : '',
        'text' => html_entity_decode(trim(strip_tags($html))),
    ];
};
$stored = '+302101234567';
$util = PhoneNumberUtil::getInstance();
$number = $util->parse($stored, 'GR');
$as = static fn (PhoneNumberFormat $format): string => $util->format($number, $format);
$check('[PD1] ★ with no format named, the text is the number INTERNATIONAL (the country code, then grouped), and the link dials it E.164', [
    $drawn($stored, []),
    $as(PhoneNumberFormat::INTERNATIONAL) !== $stored && str_starts_with($as(PhoneNumberFormat::INTERNATIONAL), '+30 '),
], [['href' => $stored, 'text' => $as(PhoneNumberFormat::INTERNATIONAL)], true]);
$check('[PD1] a field that names NATIONAL or E164 is shown so, the link the same', [
    $drawn($stored, ['display_format' => 'NATIONAL']),
    $drawn($stored, ['display_format' => 'E164']),
], [
    ['href' => $stored, 'text' => $as(PhoneNumberFormat::NATIONAL)],
    ['href' => $stored, 'text' => $stored],
]);

// ── PD2 ─────────────────────────────────────────────────────────────────────
echo "PD2 one default in one place\n";
$readers = [];

foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($plugin, \FilesystemIterator::SKIP_DOTS)) as $file) {
    $path = (string) $file;

    if (preg_match('/\.(php|js|xml)$/', $path) === 1 && !str_contains($path, '.min.') && !str_contains(basename($path), 'intlTelInput')) {
        $text = (string) file_get_contents($path);

        if (preg_match_all("/->get\\('display_format', '([^']*)'\\)|data-display-format|displayFormat\\b(?= =)|dataset\\.displayFormat/", $text, $found) > 0) {
            $readers[substr($path, \strlen($plugin) + 1)] = array_values(array_unique(array_map(
                static fn (string $whole, string $default): string => $default !== '' ? 'default ' . $default : $whole,
                $found[0],
                $found[1],
            )));
        }
    }
}

ksort($readers);
$readers = array_map(static function (array $found): array {
    sort($found);

    return $found;
}, $readers);
$check('[PD2] ★ the layout is the plugin\'s only reader of the format, with INTERNATIONAL; the input writes none and the script reads none', $readers, [
    'tmpl/default.php' => ['default INTERNATIONAL', 'displayFormat'],
]);

echo "\nphone display: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
