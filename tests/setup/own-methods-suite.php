<?php

/**
 * A RUN OFFERS ONLY METHODS OF ITS OWN, IN ITS OWN PROCESS.
 *
 * tests/harness/OwnMethods.php holds the payment and shipping method tables in this process's copies and writes the
 * run's methods there. This suite proves what a method of the run's own can say beside its plugin and its name: the
 * categories it serves and the taxes a shipping method's charge carries.
 *
 *   [OM1] ★ engage() holds the method tables, their names, their scopes, the taxes a shipping method's charge
 *         carries, the categories it does not deliver and the taxes a payment method's fee carries in this process's
 *         copies; every shop method is unpublished there, the run's two are published
 *   [OM2] ★ a method's categories, as the method lists, the checkout and the shipments ledger read them
 *         (MethodCategoryScope): one that names none serves every category and refuses no line; one scoped to
 *         categories with none given serves none and refuses every line; one that names a category serves a line of
 *         it and refuses a line of none
 *   [OM3] ★ the taxes a shipping method's charge carries, as the shipping tax reader reads them (ShippingTaxResolver):
 *         the one it names, a row in the copy and none in the shop's table; a method that names none carries none
 *   [OM4] a method the kit cannot write is refused before anything is written: a key it does not take, taxes for a
 *         payment method, a category, a tax or a customer group that is not an id
 *   [OM5] no shop row changed and none of the run's reached the shop (ProcessSeam::untouched())
 *   [OM6] ★ every table the payment and the shipping method's models write on a save or a delete (their scopes, rules
 *         and lists, setAssocsToDb() and the delete's pivots) is one the kit holds, and so are the tables their names
 *         are saved for
 *   [OM7] ★ a shipping method named on the product page and open to one customer group: its row says so, its customer
 *         groups' scope holds that group alone, every other scope its 0 row; a method that names neither is not on
 *         the product page
 *
 * OM6 reads the code; OM1 to OM5 and OM7 run only on a site (the installed copy) and SKIP in the repository.
 *
 *   php tests/setup/own-methods-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/own-methods-suite.php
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

\defined('_JEXEC') or \define('_JEXEC', 1);

if ($installed) {
    \defined('JPATH_BASE') or \define('JPATH_BASE', getcwd());
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['REQUEST_URI'] = '/administrator/index.php';
    $_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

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

require_once \dirname(__DIR__) . '/harness/CliSessionRow.php';
require_once \dirname(__DIR__) . '/harness/BackgroundTables.php';
require_once \dirname(__DIR__) . '/harness/OwnMethods.php';

use Alfa\Component\Alfa\Site\Service\Cart\MethodCategoryScope;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxResolver;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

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

echo "A run offers only methods of its own\n" . str_repeat('=', 70) . "\n";

// [OM6] what the methods' models write, read from their code.
$models = $installed ? JPATH_ADMINISTRATOR . '/components/com_alfa/src/Model' : $repository . '/administrator/src/Model';
$written = [];
$saved = [];

foreach (['Payment', 'Shipment'] as $model) {
    $code = (string) file_get_contents($models . '/' . $model . 'Model.php');
    // Each setAssocsToDb() call to its closing parenthesis, and each list of pivots a delete empties.
    preg_match_all('/setAssocsToDb\((.*?)\);/s', $code, $calls);
    preg_match_all('/foreach \(\[([^\]]*)\] as \$pivotTable\)/', $code, $loops);

    foreach ([...$calls[1], ...$loops[1]] as $part) {
        preg_match_all("/'#__([a-z0-9_]+)'/", $part, $found);

        foreach ($found[1] as $table) {
            $written[$table] = true;
        }
    }

    preg_match_all("/tableName:\s*'#__([a-z0-9_]+)'/", $code, $named);

    foreach ($named[1] as $table) {
        $saved[$table] = true;
    }
}

ksort($written);
ksort($saved);
$check('[OM6] ★ every table the method models\' saves and deletes write is held (' . \count($written) . ' named), and so is every table their names are saved for',
    [\count($written) >= 13, array_values(array_diff(array_keys($written), OwnMethods::tables())), array_keys($saved), array_values(array_diff(array_keys($saved), OwnMethods::tables()))],
    [true, [], ['alfa_payments', 'alfa_shipments'], []]);

if (!$installed) {
    echo "  SKIP [OM1] to [OM5] and [OM7] write methods in a site's copies: run the installed copy\n";
    echo "\nown methods: {$pass} passed, {$fail} failed\n";

    exit($fail === 0 ? 0 : 1);
}

CliSessionRow::watch();
$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->createExtensionNamespaceMap();
$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
// The shop's tables as committed, never a copy this process holds.
$oracle = BackgroundTables::second();

$run = 'OM' . strtoupper(bin2hex(random_bytes(3)));
// A category and a tax of the shop's, read only: the run's methods name them in its copies.
$category = (int) $db->setQuery("SELECT COALESCE(MIN(id), 0) FROM `{$p}alfa_categories`")->loadResult();
$tax = (int) $db->setQuery("SELECT COALESCE(MIN(id), 0) FROM `{$p}alfa_taxes`")->loadResult();

[$payment, $shipment] = OwnMethods::engage($db,
    payment: ['type' => 'standard', 'name' => $run . ' payment', 'params' => []],
    shipment: ['type' => 'standard', 'name' => $run . ' shipping', 'params' => []]);

// [OM1]
$held = ['alfa_payments', 'alfa_shipments', 'alfa_payment_categories', 'alfa_payment_shipments', 'alfa_payment_fee_taxes', 'alfa_shipment_categories',
    'alfa_shipment_places', 'alfa_shipment_taxes', 'alfa_shipment_excluded_categories'];
$base = ProcessSeam::base();
$published = static fn (string $table): array => array_map('intval', $db->setQuery("SELECT id FROM `{$p}{$table}` WHERE state = 1 ORDER BY id")->loadColumn() ?: []);
$check('[OM1] ★ the method tables, their scopes, the shipping taxes, the categories not delivered and the fee taxes are this process\'s copies; only the run\'s two methods are published there', [
    array_values(array_filter($held, static fn (string $table): bool => !ProcessSeam::holds($table))), $payment > $base, $shipment > $base,
    $published('alfa_payments'), $published('alfa_shipments'),
], [[], true, true, [$payment], [$shipment]]);

// [OM2]
$servesNone = OwnMethods::shipment(['type' => 'standard', 'name' => $run . ' serves no category', 'params' => [], 'categories' => []]);
$servesOne = $category > 0 ? OwnMethods::shipment(['type' => 'standard', 'name' => $run . ' serves one category', 'params' => [], 'categories' => [$category]]) : 0;
$lines = ['in' => ['categories' => [$category]], 'none' => ['categories' => []]];
$refused = static fn (int $method): array => array_keys(MethodCategoryScope::ofShipment($method)->refused($lines));
$check('[OM2] ★ every category when it names none, none when it is scoped to categories with none given (every line refused)', [
    $refused($shipment), MethodCategoryScope::ofShipment($shipment)->restricts(), $refused($servesNone), MethodCategoryScope::ofShipment($servesNone)->restricts(),
], [[], false, ['in', 'none'], true]);

if ($servesOne > 0) {
    $check('[OM2] ★ a method that names a category serves a line of it and refuses a line of none', $refused($servesOne), ['none']);
} else {
    echo "  note [OM2] the shop holds no category: a method that names one is not written\n";
}

// [OM3]
$taxIds = new ReflectionMethod(ShippingTaxResolver::class, 'methodTaxIds');
$carries = static fn (int $method): array => $taxIds->invoke(new ShippingTaxResolver(), $db, $method);

if ($tax > 0) {
    $taxed = OwnMethods::shipment(['type' => 'standard', 'name' => $run . ' taxed', 'params' => [], 'taxes' => [$tax]]);
    $check('[OM3] ★ the tax a shipping method\'s charge carries, as the shipping tax reader reads it, in the copy and not in the shop\'s table; none when it names none', [
        $carries($taxed), (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_shipment_taxes` WHERE shipment_id = {$taxed}")->loadResult(), $carries($shipment),
    ], [[$tax], 0, []]);
} else {
    echo "  note [OM3] the shop holds no tax: a shipping method that names one is not written\n";
}

// [OM4]
$methods = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_shipments`")->loadResult()
    + (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_payments`")->loadResult();
$refusal = static function (callable $write) use ($methods): string {
    $before = $methods();

    try {
        $write();

        return 'written';
    } catch (\InvalidArgumentException) {
        return $methods() === $before ? 'refused' : 'refused after a row was written';
    }
};
$check('[OM4] refused before anything is written: a key it does not take, taxes for a payment method, a category, a tax or a customer group that is not an id', [
    $refusal(static fn () => OwnMethods::shipment(['type' => 'standard', 'name' => $run . ' x', 'params' => [], 'shipping_tax_mode' => 'proportional'])),
    $refusal(static fn () => OwnMethods::payment(['type' => 'standard', 'name' => $run . ' x', 'params' => [], 'taxes' => [1]])),
    $refusal(static fn () => OwnMethods::shipment(['type' => 'standard', 'name' => $run . ' x', 'params' => [], 'categories' => [0]])),
    $refusal(static fn () => OwnMethods::shipment(['type' => 'standard', 'name' => $run . ' x', 'params' => [], 'taxes' => ['1']])),
    $refusal(static fn () => OwnMethods::shipment(['type' => 'standard', 'name' => $run . ' x', 'params' => [], 'usergroups' => [0]])),
], ['refused', 'refused', 'refused', 'refused', 'refused']);

// [OM7]
$group = (int) $db->setQuery("SELECT COALESCE(MIN(id), 0) FROM `{$p}usergroups` WHERE id > 1")->loadResult();
$shown = OwnMethods::shipment(['type' => 'standard', 'name' => $run . ' shown to one group', 'params' => [], 'show_on_product' => 1, 'usergroups' => [$group]]);
$methodOf = static function (int $method) use ($db, $p): array {
    $scope = static fn (string $pivot, string $column): array => array_map('intval', $db->setQuery("SELECT {$column} FROM `{$p}alfa_shipment_{$pivot}` WHERE shipment_id = {$method} ORDER BY {$column}")->loadColumn() ?: []);

    return [
        (int) $db->setQuery("SELECT show_on_product FROM `{$p}alfa_shipments` WHERE id = {$method}")->loadResult(),
        $scope('usergroups', 'usergroup_id'), $scope('categories', 'category_id'), $scope('manufacturers', 'manufacturer_id'), $scope('users', 'user_id'), $scope('places', 'place_id'),
    ];
};
$check('[OM7] ★ named on the product page and open to one customer group: its row says so, the groups\' scope holds that group alone, every other scope its 0 row; the run\'s first method is not on the product page', [
    $methodOf($shown), $methodOf($shipment)[0],
], [[1, [$group], [0], [0], [0], [0]], 0]);

// [OM5]
$check('[OM5] no shop row changed and none of the run\'s reached the shop', ProcessSeam::untouched(), []);

echo "\nown methods: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
