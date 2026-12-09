<?php

/**
 * A RUN'S CURRENCIES ARE ITS OWN, IN ITS OWN PROCESS.
 *
 * tests/harness/OwnCurrencies.php holds the currency table in this process's copy and writes the run's currencies
 * there. This suite proves what a currency of the run's own is, as the shop's currency reader reads it (Currency).
 *
 *   [CU1] ★ make() holds the currency table in this process's copy; each currency is of the run's range, with a code
 *         of its own that the shop does not use (QM to QZ), no ISO number, and none of them is in the shop's table
 *   [CU2] ★ as the shop reads a currency: the decimals, the separators, the format pattern and the symbol asked, an
 *         amount formatted by them; the defaults (2 decimals, a point and a comma, {number} {symbol}, the code as the
 *         symbol) when none is asked
 *   [CU3] ★ a published currency is one the shop trades in (Currency::published(), found by its code); an unpublished
 *         one is not, and is still read by its id, as an order placed in it reads it
 *   [CU4] a currency with no name is refused before anything is written
 *   [CU5] no shop row changed and none of the run's reached the shop (ProcessSeam::untouched())
 *
 * Run from the site root: php administrator/components/com_alfa/tests/setup/own-currencies-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or \define('_JEXEC', 1);
\defined('JPATH_BASE') or \define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnCurrencies.php';
CliSessionRow::watch();

use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->createExtensionNamespaceMap();
$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
// The shop's tables as committed, never a copy this process holds.
$oracle = BackgroundTables::second();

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

echo "A run's currencies are its own\n" . str_repeat('=', 70) . "\n";

$run = 'CU' . strtoupper(bin2hex(random_bytes(3)));
$plain = OwnCurrencies::make($db, name: $run . ' plain');
$fine = OwnCurrencies::make($db, name: $run . ' fine', decimals: 3, decimalSeparator: ',', thousandSeparator: '.', formatPattern: '{symbol} {number}', symbol: 'q$');
$hidden = OwnCurrencies::make($db, name: $run . ' hidden', published: false);
$ours = [$plain, $fine, $hidden];
$codes = array_map(static fn (int $id): string => Currency::loadById($id)->getCode(), $ours);

// [CU1]
$shopCodes = array_map('strtoupper', $oracle->setQuery("SELECT code FROM `{$p}alfa_currencies`")->loadColumn() ?: []);
$check('[CU1] ★ the currency table is this process\'s copy; each currency is of the run\'s range, with a code of its own from QM to QZ that the shop does not use, and no ISO number', [
    ProcessSeam::holds('alfa_currencies'), array_values(array_filter($ours, static fn (int $id): bool => $id <= ProcessSeam::base())),
    \count(array_unique($codes)), array_values(array_filter($codes, static fn (string $code): bool => preg_match('/^Q[M-Z][A-Z]$/', $code) !== 1)),
    array_values(array_intersect($codes, $shopCodes)),
    array_map(static fn (int $id): mixed => $db->setQuery("SELECT number FROM `{$p}alfa_currencies` WHERE id = {$id}")->loadResult(), $ours),
], [true, [], 3, [], [], [null, null, null]]);
$check('[CU1] none of the run\'s currencies is in the shop\'s table', (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_currencies` WHERE id IN (" . implode(',', $ours) . ')')->loadResult(), 0);

// [CU2]
$read = static function (int $id): array {
    $currency = Currency::loadById($id);

    return [
        $currency->getDecimalPlaces(), $currency->getDecimalSeparator(), $currency->getThousandSeparator(), $currency->getFormatPattern(),
        $currency->getSymbol(), $currency->format(1234.5),
    ];
};
$check('[CU2] ★ as the shop reads them: the decimals, separators, pattern and symbol asked, or the defaults with the code as the symbol, and an amount formatted by them', [
    $read($fine), $read($plain),
], [
    [3, ',', '.', '{symbol} {number}', 'q$', 'q$ 1.234,500'], [2, '.', ',', '{number} {symbol}', $codes[0], '1,234.50 ' . $codes[0]],
]);

// [CU3]
$byCode = static function (string $code): string {
    try {
        return (string) Currency::loadByCode($code)->getId();
    } catch (\RuntimeException) {
        return 'not found';
    }
};
$traded = array_map(static fn (Currency $currency): int => $currency->getId(), Currency::published());
$check('[CU3] ★ a published currency is one the shop trades in, found by its code; an unpublished one is not, and is read by its id', [
    \in_array($plain, $traded, true), \in_array($hidden, $traded, true), $byCode($codes[0]), $byCode($codes[2]), Currency::loadById($hidden)->getId(),
], [true, false, (string) $plain, 'not found', $hidden]);

// [CU4]
$count = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_currencies`")->loadResult();
$before = $count();

try {
    OwnCurrencies::make($db, name: ' ');
    $refused = 'written';
} catch (\InvalidArgumentException) {
    $refused = $count() === $before ? 'refused' : 'refused after a row was written';
}

$check('[CU4] a currency with no name is refused before anything is written', $refused, 'refused');

// [CU5]
$check('[CU5] no shop row changed and none of the run\'s reached the shop', ProcessSeam::untouched(), []);

echo "\nown currencies: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
