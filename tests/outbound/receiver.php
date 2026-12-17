<?php

/**
 * A receiver for the suites that send to an address of their own (the webhooks' receiver suite, the image fetch
 * suite), run by PHP's built-in server on 127.0.0.1 only:
 *
 *   php -S 127.0.0.1:<port> receiver.php   (with RECEIVER_DIR naming a folder of the suite's own)
 *
 * Every request is kept in RECEIVER_DIR as request-<n>.json (its method, address, headers and body exactly as
 * received) and is answered by the first planned answer of RECEIVER_DIR/plan.json, which it takes off the plan: a
 * status, headers and a body, or a body of pad bytes in its place, after sleep seconds when it names them; or
 * maxChanges, which answers 413 when the body carries more changes than that and 200 otherwise. With nothing planned
 * it answers 200. It never acts on what it receives.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli-server' or exit;

$dir = (string) getenv('RECEIVER_DIR');

if ($dir === '' || !is_dir($dir)) {
    http_response_code(500);
    echo 'No RECEIVER_DIR.';

    return true;
}

$body = (string) file_get_contents('php://input');
$kept = glob($dir . '/request-*.json') ?: [];
file_put_contents(
    $dir . '/request-' . (\count($kept) + 1) . '.json',
    (string) json_encode(['method' => $_SERVER['REQUEST_METHOD'] ?? '', 'uri' => $_SERVER['REQUEST_URI'] ?? '', 'headers' => getallheaders(), 'body' => $body], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
);

$planFile = $dir . '/plan.json';
$plan = is_file($planFile) ? (json_decode((string) file_get_contents($planFile), true) ?: []) : [];
$answer = array_shift($plan) ?? [];
file_put_contents($planFile, (string) json_encode($plan));

if (isset($answer['maxChanges'])) {
    $changes = \count((array) (json_decode($body, true)['changes'] ?? []));
    $answer = $changes > (int) $answer['maxChanges'] ? ['status' => 413, 'body' => 'too large: ' . $changes . ' changes'] : ['status' => 200];
}

if (isset($answer['sleep'])) {
    usleep((int) round((float) $answer['sleep'] * 1000000));
}

http_response_code((int) ($answer['status'] ?? 200));

foreach ((array) ($answer['headers'] ?? []) as $name => $value) {
    header($name . ': ' . $value);
}

echo isset($answer['pad']) ? str_repeat('x', max(0, (int) $answer['pad'])) : (string) ($answer['body'] ?? 'ok');

return true;
