<?php

/**
 * NO WEBHOOK'S REQUEST OF A PROCESS OF A SUITE LEAVES THIS MACHINE, WHATEVER THE SUITE DOES AND WHATEVER THE RUNNER'S
 * GATES SAY.
 *
 * SuiteRun (tests/harness/SuiteRun.php) starts every suite with harness/SuiteStart.php first, and every PHP process the
 * suite starts the same way: OutboundOff (tests/harness/OutboundOff.php) stands in for the request the outbound feed's
 * one transport sends (WebhookClient::post(), its curl_exec()), records its address and sends nothing.
 *
 *   [OO1] ★ a suite that does nothing about webhooks, run by SuiteRun, posts a webhook's request through the product's
 *         WebhookClient: nothing is sent (no answer, no error of a connection), OutboundOff records the address; a
 *         process the suite starts that posts one is refused and recorded the same way
 *   [OO2] the same script started without SuiteRun has no stand-in: the one in [OO1] is SuiteRun's (it is never asked
 *         to post)
 *   [OO3] ★ a record file the suite's environment names (OutboundOff::RECORD) keeps the refusals of the suite and of the
 *         process it starts together
 *   [OO4] a request to a loopback address written as a literal does not leave this machine (a suite's own receiver's):
 *         it goes as it is, reaches the address, where nothing listens and the connection is refused, and nothing is
 *         recorded
 *   [OO5] ★ a request to a name, localhost among them, is stopped and recorded as every other is: where a name leads is
 *         not read
 *
 * Each request is for an address that can be reached by no one: a name under .invalid, pinned to 192.0.2.1 (an address
 * set aside for documentation, routed nowhere), so a request let through could still reach no one. Writes only in a
 * folder of its own in the system's temporary folder, removed at the end.
 *
 *   php tests/setup/outbound-off-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/outbound-off-suite.php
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
$repository = \dirname(__DIR__, 2);

if (!is_file($docroot . '/administrator/includes/defines.php')) {
    fwrite(STDERR, "Run with joomla=<docroot>: Joomla's libraries are read.\n");
    exit(2);
}

/** The stand-in's function, as PHP finds it for the Outbound namespace's calls. */
$standIn = 'Alfa\\Component\\Alfa\\Administrator\\Service\\Outbound\\curl_exec';

// ── the script of [OO4] and [OO5] ───────────────────────────────────────────
// loopback: a webhook's request to a port of this machine where nothing listens, by its literal address, or by the name
// localhost with name=1.
if (isset($options['loopback'])) {
    \define('_JEXEC', 1);
    \define('JPATH_BASE', $docroot . '/administrator');
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', is_dir($repository . '/administrator/src') ? $repository . '/administrator/src' : $repository . '/src');
    $port = (int) $options['loopback'];
    $host = isset($options['name']) ? 'localhost' : '127.0.0.1';
    $answer = (new \Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookClient())->post(
        url: 'http://' . $host . ':' . $port . '/hook',
        vetted: ['host' => $host, 'port' => $port, 'ip' => '127.0.0.1'],
        body: '{"id":1}',
        headers: ['Content-Type' => 'application/json'],
    );
    echo json_encode(['answer' => [$answer['status'], $answer['error'] !== ''], 'kept' => class_exists('OutboundOff', false) ? array_map(static fn (string $line): string => (string) preg_replace('/, in process \d+$/', '', $line), OutboundOff::refused()) : null], JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}

// ── the scripts a suite would be ────────────────────────────────────────────
// post: a script that does nothing about webhooks and posts a webhook's request through WebhookClient; with started=1
// it also starts one more process of the same script and says what that one said. look: whether the stand-in stands,
// never asked to post.
if (isset($options['post']) || isset($options['look'])) {
    \define('_JEXEC', 1);
    \define('JPATH_BASE', $docroot . '/administrator');
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', is_dir($repository . '/administrator/src') ? $repository . '/administrator/src' : $repository . '/src');

    if (isset($options['look'])) {
        echo json_encode(['stand-in' => \function_exists($standIn), 'OutboundOff' => class_exists('OutboundOff', false)]), "\n";
        exit(0);
    }

    $host = 'outbound-off-' . (isset($options['started']) ? 'suite' : 'process') . '.invalid';
    $answer = (new \Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookClient())->post(
        url: 'https://' . $host . '/hook',
        vetted: ['host' => $host, 'port' => 443, 'ip' => '192.0.2.1'],
        body: '{"id":1}',
        headers: ['Content-Type' => 'application/json'],
    );
    $said = [
        'stand-in' => \function_exists($standIn),
        'answer' => [$answer['status'], $answer['error']],
        'kept' => class_exists('OutboundOff', false) ? array_map(static fn (string $line): string => (string) preg_replace('/, in process \d+$/', '', $line), OutboundOff::refused()) : null,
    ];

    if (isset($options['started'])) {
        $process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'post=1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        $said['started'] = json_decode(trim((string) strtok($out, "\n")), true) ?: substr(trim($out . ' ' . $err), 0, 400);
    }

    echo json_encode($said, JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}

require_once \dirname(__DIR__) . '/harness/SuiteRun.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "No webhook's request of a process of a suite leaves this machine\n" . str_repeat('=', 70) . "\n";

$root = sys_get_temp_dir() . '/alfa-outbound-off-suite-' . bin2hex(random_bytes(3));
mkdir($root, 0700);
register_shutdown_function(static function () use ($root): void {
    foreach (glob($root . '/*') ?: [] as $file) {
        unlink($file);
    }

    rmdir($root);
});
$first = static fn (string $output): mixed => json_decode(trim((string) strtok($output, "\n")), true) ?? substr(trim($output), 0, 400);
// OutboundOff::RECORD: the environment variable that names the record file to the processes a process starts.
$recordName = 'ALFA_OUTBOUND_OFF_RECORD';
$suite = 'a webhook\'s request refused, outbound off: POST https://outbound-off-suite.invalid/hook';
$started = 'a webhook\'s request refused, outbound off: POST https://outbound-off-process.invalid/hook';

// ── OO1 ─────────────────────────────────────────────────────────────────────
echo "OO1 a suite that does nothing about webhooks, run by SuiteRun\n";
$run = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'post=1', 'started=1'], cwd: $root, timeout: 60);
$check('[OO1] ★ a webhook\'s request posted through WebhookClient by a suite that does nothing about webhooks: the stand-in\'s, no answer and no connection\'s error, the address recorded; a process the suite started, the same',
    [$run['code'], $first($run['output'])],
    [0, [
        'stand-in' => true, 'answer' => [0, ''], 'kept' => [$suite],
        'started' => ['stand-in' => true, 'answer' => [0, ''], 'kept' => [$started]],
    ]]);

// ── OO2 ─────────────────────────────────────────────────────────────────────
echo "OO2 the same script without SuiteRun\n";
// The environment this suite has, but any folder of ini files SuiteRun added (when SuiteRun runs this suite too).
$environment = getenv();
$folders = array_values(array_filter(explode(PATH_SEPARATOR, (string) ($environment['PHP_INI_SCAN_DIR'] ?? '')), static fn (string $folder): bool => !str_contains($folder, '/alfa-mail-off-')));
unset($environment['PHP_INI_SCAN_DIR'], $environment['ALFA_MAIL_OFF_EARLIER'], $environment[$recordName]);

if (array_filter($folders) !== []) {
    $environment['PHP_INI_SCAN_DIR'] = implode(PATH_SEPARATOR, $folders);
}

$process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'look=1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $environment);
$out = (string) stream_get_contents($pipes[1]);
$err = (string) stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$check('[OO2] started without SuiteRun, the script has no stand-in and no OutboundOff: the stand-in in [OO1] is SuiteRun\'s',
    [proc_close($process), $first($out . $err)],
    [0, ['stand-in' => false, 'OutboundOff' => false]]);

// ── OO3 ─────────────────────────────────────────────────────────────────────
echo "OO3 a record file the suite's environment names\n";
$record = $root . '/refused';
putenv($recordName . '=' . $record);
$run = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'post=1', 'started=1'], cwd: $root, timeout: 60);
putenv($recordName);
$kept = array_map(static fn (string $line): string => (string) preg_replace('/, in process \d+$/', '', $line), is_file($record) ? (file($record, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : []);
sort($kept);
$check('[OO3] ★ the suite\'s refusal and the refusal of the process it started are kept together in the file its environment names', [$run['code'], $kept], [0, [$started, $suite]]);

// ── OO4 ─────────────────────────────────────────────────────────────────────
echo "OO4 a request to this machine itself\n";
// A port of this machine where nothing listens: taken free, and let go.
$listening = stream_socket_server('tcp://127.0.0.1:0', $code, $message);
$closed = (int) substr((string) stream_socket_get_name($listening, false), strrpos((string) stream_socket_get_name($listening, false), ':') + 1);
fclose($listening);
$run = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'loopback=' . $closed], cwd: $root, timeout: 60);
$check('[OO4] a request to a loopback address written as a literal does not leave this machine: it goes as it is, refused there, nothing listening, and nothing recorded', [$run['code'], $first($run['output'])], [0, ['answer' => [0, true], 'kept' => []]]);

// ── OO5 ─────────────────────────────────────────────────────────────────────
echo "OO5 a request to a name\n";
$run = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'loopback=' . $closed, 'name=1'], cwd: $root, timeout: 60);
$check('[OO5] ★ a request to a name, localhost here, is stopped and recorded as every other is: no answer, no connection\'s error', [$run['code'], $first($run['output'])],
    [0, ['answer' => [0, false], 'kept' => ['a webhook\'s request refused, outbound off: POST http://localhost:' . $closed . '/hook']]]);

echo "\noutbound off: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
