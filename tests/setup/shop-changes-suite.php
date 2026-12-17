<?php

/**
 * A change another writer makes while a run runs is named as theirs, and the run's own leak never passes for one.
 *
 * The shared base reads the tables a run writes before and after it (tests/harness/ShopChanges.php) and judges every
 * row that moved: a changed row by the one rule of attribution (ProcessSeam::attribution()), an added row by whether
 * a person explains it, a removed row as the run's. Another writer's change is an ENV line naming the product, and the
 * user and the time when a person is named; anything else a failure, with why. This suite proves the judgement on rows
 * made by hand, with no database:
 *
 *   SC1  a real user's edit of a shop product inside the run's window, its stock untouched (the movement and the
 *        product's row name them), is theirs, named with the user and the latest time
 *   SC2  a row added by user 0 (the command line, as a run writes) is the run's
 *   SC3  a row added by a user the run acted as (actedAs(), or the identity the application holds) is the run's
 *   SC4  a row added on a record the run made (its product, by FixtureIds) is the run's, whoever is named on it
 *   SC5  a removed row, alone or beside a person's change on the same product, is the run's: the run's own processes
 *        write these tables directly, so a row gone may be the run's
 *   SC6  a row added by a user made while the run ran is the run's
 *   SC7  a name dated before the run's window explains no added row: it is the run's
 *   SC8  a person's change and the run's own on one product: the product counts against the run, so a leak cannot hide
 *        behind a person's edit
 *   SC10 a changed row counts only when it names the run: on a record of the run, or by a user the run acted as, it
 *        counts, with why; a row the command line changed that names nothing of the run, one changed before the
 *        window, and a real user's edit are another writer's, the user named when one is
 *   SC11 a change of a shop product's stock counts whoever it names, saying what and who: a real user's stock edit, a
 *        direct write to a product's stock column alone with no movement, a stock row alone, a reservation a real user
 *        added; a change of the product's other columns does not
 *   SC9  a task about an order or a product the run made (subject_type and subject_id) names the run; one about
 *        another order, a subject of another kind with the same id, or no subject, does not; the core names a task's
 *        subject by the kinds ShopChanges::SUBJECTS reads alone (its code read in the repository; SKIP in an
 *        installed copy)
 *
 *   php tests/setup/shop-changes-suite.php joomla=<docroot>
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
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';

require_once __DIR__ . '/../harness/ShopChanges.php';

use Joomla\CMS\Factory;

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

// A census opened at 15:00 on a shop whose users were 7, 42 and 812, the highest; its verdict on a group of rows, by
// its own rule: [whether it counts against the run, why, the person named on it].
$since = '2026-12-09 15:00:00';
$verdict = static function (array $rows, int $known = 812) use ($since): array {
    $census = (new ReflectionClass(ShopChanges::class))->newInstanceWithoutConstructor();

    foreach (['since' => $since, 'known' => $known] as $property => $value) {
        (new ReflectionProperty(ShopChanges::class, $property))->setValue($census, $value);
    }

    return (new ReflectionMethod(ShopChanges::class, 'verdict'))->invoke($census, $rows);
};
/** The verdict without its why: [counts, the person named]. */
$person = static fn (array $rows, int $known = 812): array => [$verdict($rows, $known)[0], $verdict($rows, $known)[2]];

$movement = static fn (int $user, string $time, int $item = 149764): array => [
    'alfa_inventory_movements', 9001, 'added',
    ['id' => 9001, 'item_id' => $item, 'combination_id' => null, 'location_id' => 3, 'qty_change' => '-2.0000', 'source_type' => 'admin', 'created_by' => $user, 'created' => $time],
];
/** A product's row changed; $moved are the stock columns among what changed (none: its name or its price). */
$product = static fn (int $user, string $time, int $item = 149764, array $moved = []): array => [
    'alfa_items', $item, 'changed',
    ['id' => $item, 'sku' => 'SHOP-1', 'stock' => '8.0000', 'modified_by' => $user, 'modified' => $time, 'created_by' => 7, 'created' => '2026-01-02 10:00:00'],
    $moved,
];
$stock = static fn (int $item = 149764): array => [
    'alfa_inventory_stock', 77, 'changed', ['id' => 77, 'item_id' => $item, 'location_id' => 3, 'quantity' => '8.0000', 'created' => '2026-01-02 10:00:00', 'modified' => '2026-12-09 15:39:10'],
];

echo "SC1 another person's change\n";
$check('[SC1] ★ a real user\'s edit of a shop product inside the window, its stock untouched: theirs, named with the user and the latest time',
    $person([$movement(812, '2026-12-09 15:39:10'), $product(812, '2026-12-09 15:39:11')]), [false, [812, '2026-12-09 15:39:11']]);

echo "SC2 to SC8 what stays the run's\n";
// Even on a shop whose users table held a row 0, user 0 is the command line's.
$check('[SC2] ★ a row added by user 0, as a command-line run writes, is the run\'s',
    $person([$movement(0, '2026-12-09 15:39:10'), $stock()]), [true, null]);

ShopChanges::actedAs(42);
$check('[SC3] ★ a row added by a user the run acted as is the run\'s', $person([$movement(42, '2026-12-09 15:39:10')]), [true, null]);
// A stand-in of the application, set by reflection: it is asked only who it acts as.
$application = new ReflectionProperty(Factory::class, 'application');
$application->setValue(null, new class () {
    public function getIdentity(): object
    {
        return (object) ['id' => 812];
    }
});
$check('[SC3] ★ a row added by the user the application acts as is the run\'s', $person([$movement(812, '2026-12-09 15:39:10')]), [true, null]);
$application->setValue(null, null);

FixtureIds::record('alfa_items', 5551);
$check('[SC4] ★ a row added on a product the run made is the run\'s, though a real user is named on it',
    $person([$movement(812, '2026-12-09 15:39:10', 5551)]), [true, null]);

$check('[SC5] ★ a removed row is the run\'s, saying why', $verdict([['alfa_inventory_movements', 9002, 'removed', null]]),
    [true, 'alfa_inventory_movements 9002 is gone, and a process of the run writes this table itself', null]);
$check('[SC5] ★ a removed row beside a person\'s change on one product: the product is the run\'s',
    $person([$movement(812, '2026-12-09 15:39:10'), ['alfa_inventory_stock', 78, 'removed', null]]), [true, null]);
$check('[SC6] ★ a row added by a user made while the run ran is the run\'s', $person([$movement(9300, '2026-12-09 15:39:10')]), [true, null]);
$check('[SC7] ★ a name dated before the window explains no added row: it is the run\'s',
    $person([$movement(812, '2026-12-09 14:59:59'), $stock()]), [true, null]);
$check('[SC8] ★ a person\'s edit and the run\'s own movement on one product: the product counts against the run',
    $person([$movement(812, '2026-12-09 15:39:10'), ['alfa_inventory_movements', 9003, 'added', ['id' => 9003, 'item_id' => 149764, 'created_by' => 0, 'created' => '2026-12-09 15:40:00']]]), [true, null]);

echo "SC10 a changed row by the one rule of attribution\n";
$check('[SC10] ★ a changed movement of the run\'s product counts, saying why; a product row modified by a user the run acted as counts', [
    $verdict([['alfa_inventory_movements', 9004, 'changed', ['id' => 9004, 'item_id' => 5551, 'created_by' => 0, 'created' => '2026-12-09 15:39:10']]]),
    $person([$product(42, '2026-12-09 15:39:10')]),
], [[true, 'alfa_inventory_movements 9004: item_id names alfa_items 5551, a record the run made', null], [true, null]]);
$check('[SC10] ★ a product row the command line changed, and one changed before the window, its stock untouched: another writer\'s, no one named', [
    $person([$product(0, '2026-12-09 15:39:10')]), $person([$product(812, '2026-12-09 14:59:59')]),
], [[false, null], [false, null]]);
$check('[SC10] ★ a real user\'s edit of a product row alone: another writer\'s, the user and the time named', $person([$product(812, '2026-12-09 15:39:10')]), [false, [812, '2026-12-09 15:39:10']]);

echo "SC11 a shop product's stock\n";
$stockMoved = ['stock', 'available_quantity'];
$check('[SC11] ★ a real user\'s stock edit inside the window counts, saying the stock that changed, the user and the time', $verdict([
    $movement(812, '2026-12-09 15:39:10'), $product(812, '2026-12-09 15:39:11', 149764, $stockMoved), $stock(),
]), [true, 'alfa_items 149764: a shop product\'s stock (alfa_items stock, available_quantity), which counts whoever changes it; user 812 is named on it at 2026-12-09 15:39:11 UTC', [812, '2026-12-09 15:39:11']]);
$check('[SC11] ★ a direct write to a shop product\'s stock column alone, with no movement, counts, saying no one is named on it and when', $verdict([
    $product(0, '2026-12-09 15:39:10', 149764, ['stock']),
]), [true, 'alfa_items 149764: a shop product\'s stock (alfa_items stock), which counts whoever changes it; no one is named on it, between 2026-12-09 15:00:00 UTC and the end of the run', null]);
$check('[SC11] ★ a stock row alone counts; a reservation a real user added counts, naming the user', [
    $person([$stock()]),
    $person([['alfa_inventory_reservations', 501, 'added', ['id' => 501, 'item_id' => 149764, 'quantity' => '1.0000', 'created_by' => 812, 'created' => '2026-12-09 15:39:10']]]),
], [[true, null], [true, [812, '2026-12-09 15:39:10']]]);

echo "SC9 a task's subject\n";
FixtureIds::record('alfa_orders', 7001);
$task = static fn (string $kind, int $id): array => [
    'id' => 3301, 'type' => 'single', 'owner' => 'com_alfa', 'handler' => 'order.status_email', 'state' => 'pending', 'subject_type' => $kind,
    'subject_id' => $id, 'scope_key' => '', 'payload' => '{}', 'created_by' => 0, 'created_at' => '2026-12-09 15:39:10',
];
$check('[SC9] ★ a task about an order or a product the run made names the run; about another order, a subject of another kind with that id, or no subject, it does not', [
    ShopChanges::namesRun($task('order', 7001)), ShopChanges::namesRun($task('item', 5551)), ShopChanges::namesRun($task('order', 7002)), ShopChanges::namesRun($task('document', 7001)), ShopChanges::namesRun($task('', 0)),
], [
    'subject_type and subject_id name alfa_orders 7001, a record the run made', 'subject_type and subject_id name alfa_items 5551, a record the run made',
    null, null, null,
]);

$repository = \dirname(__DIR__, 2);

if (!is_file($repository . '/script.php') || !is_dir($repository . '/administrator/src')) {
    echo "  SKIP [SC9] the core's code is read in the repository: run the repository's copy with joomla=<docroot>\n";
} else {
    // Every ->about( of the product's code, comments left out, by the kind it names: a quoted word, or a variable by
    // the quoted words its file assigns it; anything else is named as it is written.
    $kinds = [];

    foreach (['administrator', 'site', 'api', 'plugins', 'modules'] as $folder) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($repository . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php' || preg_match('#/(tests|vendor)/#', (string) $file) === 1) {
                continue;
            }

            $code = implode('', array_map(
                static fn ($token): string => \is_array($token) ? (\in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]) : $token,
                token_get_all((string) file_get_contents((string) $file)),
            ));
            preg_match_all('/->about\(\s*([^,)]*)/', $code, $found);

            foreach (array_map('trim', $found[1]) as $kind) {
                if (preg_match("/^'([a-z_]+)'$/", $kind, $word) === 1) {
                    $kinds[$word[1]] = true;
                } elseif (preg_match('/^\\$[A-Za-z_]+$/', $kind) === 1
                    && preg_match_all('/' . preg_quote($kind, '/') . "\\s*=\\s*'([a-z_]+)'\\s*;/", $code, $assigned) > 0) {
                    $kinds += array_fill_keys($assigned[1], true);
                } else {
                    $kinds[$kind] = true;
                }
            }
        }
    }

    ksort($kinds);
    $check('[SC9] ★ the core names a task\'s subject by the kinds ShopChanges reads alone (ShopChanges::SUBJECTS)', array_keys($kinds), array_keys(ShopChanges::SUBJECTS));
}

echo "\nshop changes: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
