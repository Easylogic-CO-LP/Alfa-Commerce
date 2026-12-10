<?php

/**
 * ON A RUN OF ITS OWN TABLES, A PRODUCT OF THE RUN'S OWN HAS ONE END: THE RUN'S.
 *
 * tests/harness/OwnProduct.php queues its cleanup for the end of the process the first time it makes a product or a
 * location, so a run that ends early still removes them. On a run of its own tables (harness IsolatedRun on a site) the
 * run's drop takes them with its tables, the one end there is, as it does for OwnShop and InventoryFixtures.
 *
 *   [OP1] ★ on a run of its own tables (OwnShop::onRun()) OwnProduct queues no end of its own; on no run it queues its
 *         end as before. Each in a process of its own, as a site's run records itself.
 *   [OP2] ★ OwnProduct makes nothing in the shop's tables: in a process on no run, not sealed, on a site not laid fresh
 *         for the run, make() and location() refuse before any statement, naming the rule; on a run, and under the
 *         seal, refusal() lets them make.
 *   [OP3] ★ a site laid fresh for the run is no third place: OwnProduct reads no DisposableSite, so on any site it
 *         makes nothing in the shop's tables (the owner's rule: no writes to the shop's tables, on the clean site too).
 *
 * No site's database: the queue and the refusal are what is proven; the driver handed to make() is SQLite in memory,
 * which the refusal never reaches.
 *
 *   php tests/setup/own-product-suite.php joomla=<docroot>     (from the repository)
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
    fwrite(STDERR, "Run with joomla=<docroot>: Joomla's classes are read.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require_once \dirname(__DIR__) . '/harness/OwnProduct.php';

// [OP2]'s processes: one on none (no run, not sealed), one on a run, one sealed. Each asks
// OwnProduct whether it may make a product and a location, and tries both on a driver in memory.
if (isset($options['made'])) {
    require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';

    if ($options['made'] === 'run') {
        (new ReflectionProperty(IsolatedRun::class, 'run'))->setValue(null, ['prefix' => 'zownproduct000000_', 'site' => 'op_', 'log' => sys_get_temp_dir()]);
    }

    if ($options['made'] === 'sealed') {
        (new ReflectionProperty(ProcessSeam::class, 'sealed'))->setValue(null, true);
    }

    $memory = (new \Joomla\Database\DatabaseFactory())->getDriver('sqlite', ['database' => ':memory:', 'prefix' => 'op_']);
    $tried = static function (callable $make): string {
        try {
            $make();

            return 'made';
        } catch (\LogicException $e) {
            return $e->getMessage();
        } catch (\Throwable) {
            return 'went on past the refusal';
        }
    };
    echo json_encode([
        'refusal' => OwnProduct::refusal() !== null,
        'product' => $tried(static fn () => OwnProduct::make(db: $memory, tag: 'OP2')),
        'location' => $tried(static fn () => OwnProduct::location(db: $memory, tag: 'OP2')),
        'statements' => $memory->getCount(),
    ], JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}

// [OP1]'s processes: one on a run of its own tables, as a site's run records itself (IsolatedRun), one on none. Each
// asks OwnProduct to queue its end, as making its first product or location does, and says whether it did.
if (isset($options['child'])) {
    if ($options['child'] === 'run') {
        require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';
        (new ReflectionProperty(IsolatedRun::class, 'run'))->setValue(null, ['prefix' => 'zownproduct000000_', 'site' => 'op_', 'log' => sys_get_temp_dir()]);
    }

    (new ReflectionMethod(OwnProduct::class, 'queue'))->invoke(null);
    echo json_encode(['run' => OwnShop::onRun(), 'queued' => OwnProduct::queuesOwnEnd()]), "\n";
    exit(0);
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
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

echo "A product of the run's own on a run\n" . str_repeat('=', 70) . "\n";
$child = static function (string $mode) use ($docroot): array {
    $out = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg('joomla=' . $docroot) . ' child=' . $mode . ' 2>&1', $out, $code);

    return [$code, json_decode((string) end($out), true) ?? $out];
};

echo "OP1 the end of OwnProduct on a run\n";
$check('[OP1] ★ on a run OwnProduct queues no end of its own: the run\'s drop takes what it made', $child('run'), [0, ['run' => true, 'queued' => false]]);
$check('[OP1] on no run it queues its end as before', $child('alone'), [0, ['run' => false, 'queued' => true]]);

echo "OP2 OwnProduct makes nothing in the shop's tables\n";
$made = static function (string $mode) use ($docroot): array {
    $out = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg('joomla=' . $docroot) . ' made=' . $mode . ' 2>&1', $out, $code);

    return [$code, json_decode((string) end($out), true) ?? $out];
};
$refused = static fn (string $what): string => $what . ' of the run\'s own was refused: OwnProduct makes nothing in the shop\'s tables: start a run of the suite\'s own (IsolatedRun) or seal the process first (ProcessSeam::seal()), so what it makes is in the run\'s tables or in this process\'s copies';
$check('[OP2] ★ on no run, not sealed: a product and a location refused before any statement, naming the rule', $made('none'), [0, [
    'refusal' => true, 'product' => $refused('a product'), 'location' => $refused('a location'), 'statements' => 0,
]]);
$allowed = static fn (array $said): array => [$said[0], $said[1]['refusal'] ?? null, ($said[1]['product'] ?? '') !== $refused('a product'), ($said[1]['location'] ?? '') !== $refused('a location')];
$check('[OP2] ★ on a run, and under the seal, OwnProduct may make them (refusal() is null; make() and location() go past it)', [
    $allowed($made('run')), $allowed($made('sealed')),
], [[0, false, true, true], [0, false, true, true]]);

echo "OP3 a site laid fresh for the run\n";
$check('[OP3] ★ a site laid fresh for the run is no third place: OwnProduct reads no DisposableSite', str_contains((string) file_get_contents(\dirname(__DIR__) . '/harness/OwnProduct.php'), 'DisposableSite'), false);

echo "\nown product: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
