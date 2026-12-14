<?php

/**
 * AN ORDER BOUGHT AGAIN ASKS NO CARRIER.
 *
 * Reorder::order() puts an order's lines in the visitor's cart through the cart's own add and says what went in. It
 * shows no total, so nothing it runs may ask the chosen carrier for the carriage: a carrier with an outside service
 * would be called for nothing. It counted the cart's units through a priced reading (the totals, the carriage among
 * them); it counts them from the cart's rows now (CartService::counts()), and each add's answer computes its grand
 * total only when it is read (CartAddResult::grandTotal()), which only the storefront's confirmation card does.
 *
 *   [RC1] ★ the reorder counts the cart's units from its rows (CartService::counts()) and asks for no priced reading:
 *         no summary, read, checkout or settle, no totals and no grand total.
 *   [RC2] ★ an add's grand total is computed when it is read: an answer made in memory with a total that records
 *         each time it is asked is not asked when it is made or when its other figures are read, is asked once on the
 *         first grandTotal() and gives the same figure after; an answer with nothing added has none.
 *   [RC3] ★ both adds (the storefront's and the order builder's) hand their total unread, and the storefront reads it
 *         only while it draws its confirmation card.
 *   [RC4] ★ and nothing else a reorder runs reaches the carrier: the cart's opening, its line writer, its row writer,
 *         its quantity clamp and its reader compute no total, read no method list and ask no quote (the carrier is
 *         asked only through the totals, the method lists and their quote); the count itself is run in memory by
 *         tests/modules/cart-module-open-suite.php CO1, which asks the store for the cart and its counts alone.
 *
 * Reads files and makes one answer in memory: no database is read and nothing is written. Asking a carrier on a site
 * needs an order, a product and a carrier of the run's own; these arms prove the calls that could reach one.
 *
 *   php tests/orders/reorder-carrier-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/reorder-carrier-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

use Alfa\Component\Alfa\Site\Service\Cart\CartAddResult;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;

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
$site = $installed ? $docroot . '/components/com_alfa' : $component . '/site';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $installed ? $component . '/src' : $component . '/administrator/src');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $site . '/src');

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

/** A file's code, its comments left out. */
$code = static fn (string $file): string => implode('', array_map(
    static fn (mixed $token): string => \is_array($token) ? (\in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]) : $token,
    token_get_all((string) file_get_contents($file)),
));

/** One method's code, its comments left out. */
$method = static function (string $class, string $name) use ($code): string {
    $reflection = new \ReflectionMethod($class, $name);
    $lines = file((string) $reflection->getFileName()) ?: [];
    $body = implode('', \array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
    $file = tempnam(sys_get_temp_dir(), 'alfa-reorder-');
    file_put_contents($file, "<?php\n" . $body);
    $read = $code($file);
    unlink($file);

    return $read;
};

echo "An order bought again asks no carrier\n", str_repeat('=', 70), "\n";

// ── RC1 ─────────────────────────────────────────────────────────────────────
echo "RC1 the reorder's count\n";
$reorder = $method(\Alfa\Component\Alfa\Site\Service\Order\Reorder::class, 'order');
$priced = ['->summary(', '->read(', '->checkout(', 'openCheckout(', '->settle(', '->settleMoney(', 'totals()', 'grandTotal'];
$check('[RC1] ★ the units counted from the cart\'s rows, and no priced reading asked', [
    substr_count($reorder, "\$units = \$cart->counts()['quantity'];"),
    array_values(array_filter($priced, static fn (string $call): bool => str_contains($reorder, $call))),
], [1, []]);

// ── RC2 ─────────────────────────────────────────────────────────────────────
echo "RC2 an add's grand total, computed when it is read\n";
$euro = Currency::fromDatabase((object) [
    'id' => 0, 'name' => 'Euro', 'code' => 'EUR', 'number' => 978, 'symbol' => '€', 'decimal_place' => 2,
    'decimal_separator' => ',', 'thousand_separator' => '.', 'format_pattern' => '{number} {symbol}',
]);
$asked = 0;
$answer = new CartAddResult(
    added: true,
    lineId: 5,
    line: (object) ['id' => 5],
    itemCount: 2,
    quantity: 3,
    grandTotal: static function () use (&$asked, $euro): Money {
        $asked++;

        return Money::of('104.00', $euro);
    },
);
$seen = ['made' => $asked];
$seen['figures'] = [$answer->added, $answer->lineId, $answer->itemCount, $answer->quantity, $answer->stockLimit, $asked];
$first = $answer->grandTotal();
$seen['first'] = [$first?->getMinorUnits(), $asked];
$second = $answer->grandTotal();
$seen['second'] = [$second === $first, $asked];
$check('[RC2] ★ not asked when made, nor when its other figures are read; asked once on the first read, the same figure after', $seen, [
    'made' => 0, 'figures' => [true, 5, 2, 3, null, 0], 'first' => [10400, 1], 'second' => [true, 1],
]);
$check('[RC2] an answer with nothing added has no total', (new CartAddResult(false, 0, null, 0, 0))->grandTotal(), null);

// ── RC3 ─────────────────────────────────────────────────────────────────────
echo "RC3 both adds hand their total unread\n";
$unread = 'grandTotal: static fn (): Money => $again->computation->totals()->grandTotal(),';
$adds = [
    'storefront' => $method(\Alfa\Component\Alfa\Site\Service\Cart\CartService::class, 'addCommand'),
    'order builder' => $method(\Alfa\Component\Alfa\Site\Service\Cart\NamedCartEditor::class, 'add'),
];
$check('[RC3] ★ the storefront\'s add and the order builder\'s hand their total as a function, and compute no other', array_map(
    static fn (string $body): array => [substr_count($body, $unread), substr_count($body, 'totals()')],
    $adds,
), ['storefront' => [1, 1], 'order builder' => [1, 1]]);
$controller = $code($site . '/src/Controller/CartController.php');
$card = strpos($controller, "if (\$line === null || \$options['enabled'] || \$notice !== '') {");
$read = strpos($controller, "'grandTotal' => \$result?->grandTotal(),");
$cardEnds = $card === false ? false : strpos($controller, "\n        }\n", $card);
$check('[RC3] ★ the storefront reads it only while it draws its confirmation card, and nowhere else', [
    $card !== false && $read !== false && $cardEnds !== false && $read > $card && $read < $cardEnds,
    substr_count($controller, 'grandTotal()'),
], [true, 1]);

// ── RC4 ─────────────────────────────────────────────────────────────────────
echo "RC4 nothing else a reorder runs reaches the carrier\n";
$reaches = ['totals()', 'methods()', 'shipmentQuote(', 'shippingCost(', 'contributions()', '->settle'];
$parts = [];

foreach (['CartOpener', 'CartLineWriter', 'CartHydrator', 'LineQuantityClamp', 'CartItemLoader', 'CartLineConfiguration', 'CartLinePresenter'] as $class) {
    $body = $code($site . '/src/Service/Cart/' . $class . '.php');
    $parts[$class] = array_values(array_filter($reaches, static fn (string $call): bool => str_contains($body, $call)));
}

$rows = $code($site . '/src/Service/Cart/CartRowWriter.php');
$parts['CartRowWriter'] = [
    preg_match_all('/\$this->computation->(\w+)\(/', $rows, $calls) !== false ? array_values(array_unique($calls[1])) : [],
    array_values(array_filter($reaches, static fn (string $call): bool => $call !== 'methods()' && str_contains($rows, $call))),
];
$check('[RC4] ★ the cart\'s opening, line writer, reader, clamp, item loader, configuration and line presenter compute no total, read no method list and ask no quote; the row writer only drops what it computed (forgetMethods, the rules\' forget)', $parts, [
    'CartOpener' => [], 'CartLineWriter' => [], 'CartHydrator' => [], 'LineQuantityClamp' => [], 'CartItemLoader' => [],
    'CartLineConfiguration' => [], 'CartLinePresenter' => [], 'CartRowWriter' => [['forgetMethods', 'rules'], []],
]);

echo "\nreorder carrier: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
