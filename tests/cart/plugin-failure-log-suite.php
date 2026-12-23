<?php

/**
 * A PLUGIN THAT FAILS IN THE CART IS WRITTEN TO THE CART LOG AS AN ERROR.
 *
 * The cart goes on without a plugin that throws. A payment or shipping method keeps its place without its panel, or
 * without the code its panel needs; the totals are made without the charge a plugin could not name; a carrier that
 * cannot give its price leaves the list with a reason the shopper reads. The cart's two helpers wrote each of these as
 * a warning, while the product page writes a field that fails in onItemView as an error, and the plugin helper writes
 * an isolated listener's failure as an error. A shop's log read for errors only showed neither a method whose cart
 * panel never drew nor a carrier taken off every cart.
 *
 *   [PF1] the helper of the optional parts writes one line to com_alfa.cart at Log::ERROR, with what it was given and
 *         the failure's class and text: a panel (onCartView), the code a panel needs (onCartViewAssets), a charge of
 *         the totals (onCartTotals).
 *   [PF2] the helper of a carrier's price writes one line to com_alfa.cart at Log::ERROR, naming the carrier and that
 *         the method is withdrawn.
 *   [PF3] the cart's five catches of a plugin's failure go through those two helpers, and nothing else in the class
 *         writes to the log but its word, a warning, to a payment plugin that turned the Place Order button off and
 *         drew no panel (which is no failure: the button stays on).
 *   [PF4] the product page writes a field's failure in onItemView at the same level.
 *
 * Opens no database and writes no log file: the lines are kept in memory by a logger of the run's own. JDEBUG is off
 * for the run, as on a shop; with it on, both helpers raise the failure instead of writing it, as before.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/cart/plugin-failure-log-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', \dirname(__DIR__, 5));

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';

// The component's classes are found through Joomla's map of extension namespaces, which an application makes when it
// starts; this suite starts none, so it makes the map as the application would (createExtensionNamespaceMap()).
\JLoader::register('JNamespacePsr4Map', JPATH_LIBRARIES . '/namespacemap.php');
(new \JNamespacePsr4Map())->load();

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Site\Service\Cart\CartPluginDispatch;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Log\LogEntry;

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

echo "A plugin that fails in the cart is written to the cart log as an error\n" . str_repeat('=', 70) . "\n";

try {
    // Every line the cart's category is given during the run, kept in memory: its level, its category, its words.
    $lines = [];
    Log::addLogger(
        ['logger' => 'callback', 'callback' => static function (LogEntry $entry) use (&$lines): void {
            $lines[] = [$entry->priority, $entry->category, (string) $entry->message];
        }],
        Log::ALL,
        ['com_alfa.cart'],
    );

    // The helpers read nothing of the object: neither the cart nor the application it is made with is needed.
    $dispatch = (new ReflectionClass(CartPluginDispatch::class))->newInstanceWithoutConstructor();

    /** The lines one call of a helper writes. */
    $written = static function (string $helper, string $given, Throwable $failure) use ($dispatch, &$lines): array {
        $lines = [];
        (new ReflectionMethod(CartPluginDispatch::class, $helper))->invoke($dispatch, $given, $failure);

        return $lines;
    };

    $check('the run writes instead of raising: JDEBUG is off', JDEBUG, false);

    // [PF1] The optional parts, in the words each catch hands the helper.
    $failure = new RuntimeException('The panel could not be drawn.');
    $text = ErrorText::of($failure);

    foreach ([
        'a method\'s panel (onCartView)' => 'payment view failed (onCartView, alfa-payments/proof, method #7)',
        'the code a panel needs (onCartViewAssets)' => 'shipment assets failed (onCartViewAssets, alfa-shipments/proof)',
        'a charge of the totals (onCartTotals)' => 'Cart totals contribution failed (alfa/proof)',
    ] as $part => $given) {
        $check(
            "[PF1] {$part} that fails is one line of the cart log, an error",
            $written('pluginFailed', $given, $failure),
            [[Log::ERROR, 'com_alfa.cart', $given . ': RuntimeException - ' . $text]],
        );
    }

    // [PF2] The carrier's price.
    $failure = new DomainException('The carrier gave no price.');
    $check(
        '[PF2] a carrier that fails to price is one line of the cart log, an error, the method withdrawn',
        $written('quoteFailed', 'proof', $failure),
        [[Log::ERROR, 'com_alfa.cart', 'Shipping quote failed (proof), method withdrawn: DomainException - ' . ErrorText::of($failure)]],
    );

    // [PF3] The catches. Read with every run of white space as one space, so a call broken over lines reads as one.
    $flat = static fn (string $path): string => (string) preg_replace('/\s+/', ' ', SourceFile::read($path));
    $cart = $flat(JPATH_SITE . '/components/com_alfa/src/Service/Cart/CartPluginDispatch.php');

    $check('[PF3] the three optional parts hand their failure to the one helper', [
        str_contains($cart, '$this->pluginFailed( $kind . \' view failed (onCartView, \' . $group . \'/\' . $type . \', method #\' . $methodId . \')\', $e, );'),
        str_contains($cart, '$this->pluginFailed( $kind . \' assets failed (onCartViewAssets, \' . $group . \'/\' . $type . \')\', $e, );'),
        str_contains($cart, '$this->pluginFailed(\'Cart totals contribution failed (\' . $failure->listener . \')\', $failure->error);'),
        substr_count($cart, '$this->pluginFailed('),
    ], [true, true, true, 3]);
    $check('[PF3] a carrier that throws and a carrier whose answer prices nothing hand theirs to the other', [
        str_contains($cart, '$this->quoteFailed($type, $e);'),
        str_contains($cart, '$this->quoteFailed((string) $currentType, $e);'),
        substr_count($cart, '$this->quoteFailed('),
    ], [true, true, 2]);
    $check('[PF3] and the class writes nothing else to the log, but its word to a payment plugin that turned the Place Order button off and drew no panel', [
        substr_count($cart, 'Log::add('),
        str_contains($cart, 'Log::add( \'Cart: \' . $group . \'/\' . $type . \' turned the Place Order button off for method #\' . $methodId . \' and drew no panel in onCartView; the button stays on. Set a layout that says why.\', Log::WARNING, \'com_alfa.cart\', );'),
    ], [3, true]);

    // [PF4] The level the cart's is level with.
    $item = $flat(JPATH_SITE . '/components/com_alfa/src/View/Item/HtmlView.php');
    $check(
        '[PF4] the product page writes a field that fails in onItemView as an error',
        str_contains($item, 'failed in onItemView (\' . $e::class . \': \' . ErrorText::of($e) . \'); the page renders without it.\', Log::ERROR, \'com_alfa\');'),
        true,
    );
} catch (Throwable $e) {
    $check('the arms ran to their end', $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no error');
}

echo "\nplugin failure log: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
