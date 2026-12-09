<?php

/**
 * EVERY PROCESS OF A RUN READS AND WRITES THE RUN'S COPIES, AND THE SUITE READS WHAT EACH ONE WROTE.
 *
 * tests/harness/ProcessSeam.php holds copies of shop tables on a suite's connection; a process the suite starts holds
 * the same copies (adopt()), and what it writes to the runner's tables there it says in its answer (runnerWrites()),
 * which the suite holds in its own copy (carry()). Build 78: every REST request of a suite holding the seam stopped
 * before its application ran, the extensions' classes not yet known where the request's process adopted the seam, and
 * answered nothing; five suites went red at once.
 *
 *   [PS1] ★ a REST request (ApiCall) holds the suite's copies: the bell lists the notice the suite made there; the
 *         request's Mark read is in its answer, the suite holds it (carry()) and reads it in its copy, and the next
 *         request lists the notice as read; the shop's bells hold nothing of the run's
 *   [PS2] ★ a notice a process the suite starts raises (NotificationHelper::push()) is in that process's answer, and
 *         the suite, holding it, counts it in its copy; the shop's bells hold nothing of the run's, and no shop row
 *         changed (ProcessSeam::untouched())
 *
 * Both run only on a site (the installed copy), where the seam has MySQL; SKIP in the repository.
 *
 *   php tests/setup/process-seam-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/process-seam-suite.php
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

\define('_JEXEC', 1);

if ($installed) {
    \define('JPATH_BASE', getcwd());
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
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $repository . '/administrator/src');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $repository . '/site/src');
}

require_once \dirname(__DIR__) . '/harness/CliSessionRow.php';
require_once \dirname(__DIR__) . '/harness/BackgroundTables.php';
require_once \dirname(__DIR__) . '/harness/ProcessSeam.php';
require_once \dirname(__DIR__) . '/harness/ApiCall.php';

use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

$db = null;
$app = null;

if ($installed) {
    CliSessionRow::watch();
    $container = Factory::getContainer();
    $container->alias('session', 'session.cli')
        ->alias('JSession', 'session.cli')
        ->alias(Session::class, 'session.cli')
        ->alias(SessionInterface::class, 'session.cli');
    $app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
    Factory::$application = $app;
    $app->createExtensionNamespaceMap();
    $db = $container->get('DatabaseDriver');
}

// [PS2]'s process: it holds the suite's copies, raises one notice and answers what it wrote to the runner's tables.
if (($options['child'] ?? '') === 'notice') {
    ProcessSeam::adopt($db);
    NotificationHelper::push((string) $options['key'], (string) $options['title'], ['severity' => 'info']);
    echo json_encode(['runner' => ProcessSeam::runnerWrites()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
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
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "Every process of a run reads and writes the run's copies\n" . str_repeat('=', 70) . "\n";

if (!$installed) {
    echo "  SKIP [PS1] a REST request's process and the suite's copies need a site: run the installed copy\n";
    echo "  SKIP [PS2] a notice a process of the suite raises needs a site: run the installed copy\n";
} else {
    $p = $db->getPrefix();
    $census = BackgroundTables::second();
    $run = 'PS' . strtoupper(bin2hex(random_bytes(3)));
    $key = 'ps-' . strtolower($run);
    $inShop = static fn (): int => (int) $census->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key LIKE " . $census->quote($key . '-%'),
    )->loadResult();
    // The run's own Super User is made before the seam holds anything: it is a row of the shop's users, removed by close().
    $api = ApiCall::open($db, (string) $app->get('secret'));

    try {
        ProcessSeam::engage($db);

        // [PS1]
        echo "PS1 a REST request holds the suite's copies, and the suite reads what it wrote\n";
        $notice = ProcessSeam::insert('alfa_notifications', [
            'dedup_key' => $key . '-rest', 'notify_group' => '', 'severity' => 'info', 'title' => $run . ' notice',
            'message' => $run . ' message', 'url' => 'index.php?option=com_alfa&view=dashboard', 'dismissible' => 1,
            'created' => gmdate('Y-m-d H:i:s'),
        ]);
        $listed = static function (array $answer) use ($notice): array {
            foreach ((array) ($answer['json']['data'] ?? []) as $row) {
                if ((int) ($row['id'] ?? 0) === $notice) {
                    return [(string) ($row['attributes']['title'] ?? ''), ($row['attributes']['read'] ?? null) !== null];
                }
            }

            return [];
        };
        $bell = $api->request('GET', 'v1/alfa/notifications?filter[search]=' . rawurlencode($run . ' notice'));
        $read = $api->request('POST', 'v1/alfa/notifications/' . $notice . '/read');
        $reported = $read['runner']['alfa_notifications'][(string) $notice] ?? null;
        $held = ProcessSeam::carry($read['runner'], 'alfa_notifications', [$notice]);
        $readHere = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE id = {$notice} AND readed IS NOT NULL")->loadResult();
        $bellAgain = $api->request('GET', 'v1/alfa/notifications?filter[search]=' . rawurlencode($run . ' notice'));
        $check('[PS1] ★ the bell lists the notice the suite made in its copy; Mark read answers it and its write; held, the suite reads it read, and the next request lists it read; no PHP warning in any', [
            $bell['status'], $listed($bell), $read['status'], \is_array($reported) && ($reported['readed'] ?? null) !== null, $held, $readHere,
            $bellAgain['status'], $listed($bellAgain), [...$bell['log'], ...$read['log'], ...$bellAgain['log']],
        ], [200, [$run . ' notice', false], 200, true, 1, 1, 200, [$run . ' notice', true], []]);
        $check('[PS1] the shop\'s bells hold nothing of the run\'s', $inShop(), 0);

        // [PS2]
        echo "PS2 a notice a process of the suite raises is counted by the suite\n";
        $process = proc_open(
            [PHP_BINARY, __FILE__, 'child=notice', 'key=' . $key . '-child', 'title=' . $run . ' raised by a process of the suite'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            getcwd(),
        );
        $said = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        $answer = json_decode(trim((string) strtok($said, "\n")), true) ?: [];
        $raised = array_values(array_filter(
            (array) ($answer['runner']['alfa_notifications'] ?? []),
            static fn ($row): bool => \is_array($row) && ($row['dedup_key'] ?? '') === $key . '-child',
        ));

        if ($raised === []) {
            echo '    the process said: ' . substr(trim($said . ' ' . $errors), 0, 400) . "\n";
        }

        $heldChild = ProcessSeam::carry((array) ($answer['runner'] ?? []), 'alfa_notifications');
        $counted = (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote($key . '-child'),
        )->loadResult();
        $check('[PS2] ★ the process raised its notice in its copy and said so; the suite holds it and counts it once', [$code, \count($raised), $heldChild >= 1, $counted], [0, 1, true, 1]);
        $check('[PS2] the shop\'s bells hold nothing of the run\'s', $inShop(), 0);
        $check('[PS2] no shop row changed: the run\'s rows were its processes\' copies alone', ProcessSeam::untouched(), []);
    } catch (\Throwable $e) {
        $check('[PS0] the run reached its arms', $e::class . ': ' . $e->getMessage(), 'no Throwable');
    } finally {
        $api->close();
    }
}

echo "\nprocess seam: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
