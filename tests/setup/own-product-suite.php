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
 *
 * No database: the queue is what is proven, and a process with nothing made has nothing for an end to remove.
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

echo "\nown product: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
