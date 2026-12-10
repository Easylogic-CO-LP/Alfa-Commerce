<?php

/**
 * A SUITE PRICES BY ITS OWN RULES IN ITS OWN COPIES OF THE RULE TABLES.
 * tests/harness/HeldRules.php holds the discount or the tax tables in this process's copies (ProcessSeam), where a
 * suite switches the shop's rules off and writes its own: four suites switched every rule of the shop's off in the
 * shop's own table, or changed a rule of the shop's, inside a transaction rolled back after, and every visitor's prices
 * were the shop's without its rules while it ran.
 *   [HR1] ★ what it holds of a kind is every rule table the kind's model writes: the rule and its scopes, each table
 *         TaxModel or DiscountModel names (the name tables, one per language, are the database's to list)
 *   [HR2] holding them holds what the shop derives from them: the group sets, the price contexts and the index
 *   [HR3] a kind that is neither is refused before any connection, and the shop's rules are switched off only in a
 *         copy held: asked to with none held, it refuses and says so
 *
 * Nothing connects, nothing is written.
 *
 *   php tests/setup/held-rules-suite.php joomla=<docroot>     (from the repository)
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

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

if (!is_file($docroot . '/administrator/includes/defines.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';

// The component's classes, from the repository or from an installed component.
$component = \dirname(__DIR__, 2);
$admin = is_dir($component . '/administrator/src') ? $component . '/administrator/src' : $component . '/src';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $admin);

require_once \dirname(__DIR__) . '/harness/HeldRules.php';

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

echo "The rules of a suite's own, in its own copies\n" . str_repeat('=', 70) . "\n";

// ── HR1 ─────────────────────────────────────────────────────────────────────
echo "HR1 every rule table of a kind\n";
$named = static function (string $model, string $stem) use ($admin): array {
    preg_match_all('/#__(' . $stem . '[a-z_]*)/', (string) file_get_contents($admin . '/Model/' . $model), $found);
    $tables = array_values(array_unique($found[1]));
    sort($tables);

    return $tables;
};
$held = static function (string $kind): array {
    $tables = HeldRules::tables($kind);
    sort($tables);

    return $tables;
};
$check('[HR1] ★ a tax: its rule and every scope table TaxModel names', $held('tax'), $named('TaxModel.php', 'alfa_tax'));
$check('[HR1] ★ a discount: its rule and every scope table DiscountModel names', $held('discount'), $named('DiscountModel.php', 'alfa_discount'));
$check('[HR1] the rule table comes first, as engage() reads its name tables by it', [HeldRules::tables('tax')[0], HeldRules::tables('discount')[0]], ['alfa_taxes', 'alfa_discounts']);

// ── HR2 ─────────────────────────────────────────────────────────────────────
echo "HR2 what the shop derives from them\n";
$derived = ['alfa_price_group_sets', 'alfa_price_contexts', 'alfa_items_price_index', 'alfa_items_price_index_discounts'];
$check('[HR2] holding either kind holds the group sets, the price contexts and the index with it',
    [array_values(array_diff($derived, ProcessSeam::copies(HeldRules::tables('tax')))), array_values(array_diff($derived, ProcessSeam::copies(HeldRules::tables('discount'))))],
    [[], []]);

// ── HR3 ─────────────────────────────────────────────────────────────────────
echo "HR3 refusals\n";
$refusal = static function (callable $call): string {
    try {
        $call();
    } catch (\Throwable $e) {
        return $e::class . ': ' . $e->getMessage();
    }

    return 'none';
};
$check('[HR3] ★ a kind that is neither is refused before any connection; switching the shop\'s rules off with no copy held is refused and said', [
    $refusal(static fn () => HeldRules::engage(new \Joomla\Database\Sqlite\SqliteDriver(['database' => ':memory:']), 'shipment')),
    $refusal(static fn () => HeldRules::quiet('discount')),
    $refusal(static fn () => HeldRules::quiet('shipment')),
], [
    'InvalidArgumentException: a held rule is a discount or a tax, not shipment',
    'LogicException: HeldRules::quiet() switches off the rules engage() holds; discount is not held',
    'LogicException: HeldRules::quiet() switches off the rules engage() holds; shipment is not held',
]);

echo "\nheld rules: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
