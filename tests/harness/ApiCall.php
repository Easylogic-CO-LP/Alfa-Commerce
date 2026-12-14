<?php

/**
 * TEST ONLY (the REST suites): one REST request in a process of its own, run by the API application
 * exactly as api/index.php runs it (the router, the token login, the component, Joomla's JSON:API error handlers), and
 * its answer: the status, the headers, the body and every PHP warning, notice or error the request raised.
 *
 * The identity isa Joomla API token of a Super User of the run's own (OwnShop::superUser()), made by open() with the
 * token (never printed), rows of the run's tables or of this process's copies, which go with them; no person's
 * account or token of the shop is read. The request itself runs in harness/ApiCallWorker.php, started from the site
 * root with proc_open(); its PHP log goes to a file of its own, read and removed after the request.
 *
 *   $api = ApiCall::open($db, $app->get('secret'));
 *   $answer = $api->request('GET', 'v1/alfa/taxes/12');      // ['status', 'headers', 'body', 'json', 'log', 'runner', 'isolated']
 *
 * 'runner' is what the request wrote to the tables read back (the runner's queue, the work it owes, its bells, its slots
 * and its own rows, and every table the suite named with ProcessSeam::readBack()), which the request's process holds
 * copies of when the suite holds the seam (ProcessSeam::runnerWrites()): the suite never reads them otherwise, and holds
 * what the next request must begin from with ProcessSeam::carry().
 *
 * A request whose process did not complete it is never read as an answer: one that ended without its answer, threw
 * before its application answered, ended on a fatal error, or never ran its application throws a RuntimeException
 * naming what the process said (build 78: requests that stopped before their application were read as a 200 with
 * nothing, and 43 checks of one suite failed far from their cause). A Throwable Joomla's exception handler caught in a
 * request answered 500 or above is in its log, as a PHP error is. A request whose process did not hold the copies of
 * the tables the suite holds is no answer either: its answer states what it held, and ProcessSeam::adopted() throws a
 * RuntimeException naming the request and the tables it lacked.
 *
 * A suite on a run of its own tables (harness IsolatedRun) opens ApiCall on the run's driver: the run's Super User and
 * token are rows of the run, and every request works on the run's tables (ApiCallWorker adopts the run), so the
 * records one request makes are there for the next. Its answer states the run's prefix ('isolated'); a request that
 * was not on the run is no answer, and IsolatedRun::adopted() throws a RuntimeException naming it.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 * @since      2.2.1
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/OwnShop.php';
require_once __DIR__ . '/ProcessSeam.php';

use Joomla\Database\DatabaseInterface;

final class ApiCall
{
    /**
     * The line the worker writes after the answer's body, followed by the answer's headers as JSON.
     *
     * @since  2.2.1
     */
    public const MARK = "\n@@ALFA-API-CALL@@";

    /**
     * @param int $userId The run's own account the requests run as.
     * @param string $token The API token (never printed).
     *
     * @since  2.2.1
     */
    private function __construct(
        public readonly int $userId,
        private readonly string $token,
    ) {
    }

    /**
     * A Super User of the run's own, with an API token of its own.
     *
     * @param DatabaseInterface $db The site's database.
     * @param string $secret The site's secret (the token's key).
     *
     * @throws RuntimeException When the site's root grants core.admin to no group.
     *
     * @since  2.2.1
     */
    public static function open(DatabaseInterface $db, string $secret): self
    {
        return self::signedIn(db: $db, secret: $secret, userId: OwnShop::superUser($db, 'api'));
    }

    /**
     * An account of the run's own (OwnShop::account()), given an API token of its own.
     *
     * @param DatabaseInterface $db The site's database.
     * @param string $secret The site's secret (the token's key).
     * @param int $userId The account.
     *
     * @since  3.0.0
     */
    public static function signedIn(DatabaseInterface $db, string $secret, int $userId): self
    {
        $seed = base64_encode(random_bytes(32));
        $rows = [
            ['user_id' => $userId, 'profile_key' => 'joomlatoken.token', 'profile_value' => $seed, 'ordering' => 1],
            ['user_id' => $userId, 'profile_key' => 'joomlatoken.enabled', 'profile_value' => '1', 'ordering' => 2],
        ];

        // Where OwnShop made the Super User: in the seam's copy of the profiles, the token is written there as the seam
        // writes, so each request's process, which adopts the copies, finds it; on a run, or a site laid fresh, in the
        // table.
        if (ProcessSeam::holds('user_profiles')) {
            foreach ($rows as $row) {
                ProcessSeam::link('user_profiles', $row);
            }
        } else {
            foreach ($rows as $row) {
                $profile = (object) $row;
                $db->insertObject('#__user_profiles', $profile);
            }
        }
        $token = base64_encode('sha256:' . $userId . ':' . hash_hmac('sha256', base64_decode($seed), $secret));

        return new self(userId: $userId, token: $token);
    }

    /**
     * One request, answered.
     *
     * A body may name a record's texts by their language suffix (name_en_gb), as the suites write them: the request
     * sends them in the translations object ({"translations": {"en_gb": {"name": ...}}}), the one shape the API's writes
     * take (a key with a language suffix is refused there). A body sent with $raw is sent as it is.
     *
     * @param string $method GET, POST, PATCH or DELETE.
     * @param string $path The route below api/index.php, with its query string: v1/alfa/taxes/12.
     * @param array|null $body The JSON body, or null for none.
     * @param bool $raw Send the body exactly as given.
     * @param array<string, string> $headers Request headers besides the token (Idempotency-Key), by name.
     *
     * @return array{status: int, headers: array<string, string>, body: string, json: mixed, log: string[], runner: array<string, array<string, array<string, mixed>|null>>, isolated: string|null, messages: list<string>, refused: list<string>}
     *               The log holds the PHP warnings, notices and errors the request raised (deprecations aside), and
     *               each Throwable Joomla's exception handler caught when the answer is 500 or above; isolated is the
     *               prefix of the run the request was on, null when none.
     *
     * @throws RuntimeException When the request's process did not complete it, did not hold the suite's copies (the
     *                          header), or was not on the suite's run of its own tables (IsolatedRun::adopted()).
     *
     * @since  2.2.1
     */
    public function request(string $method, string $path, ?array $body = null, bool $raw = false, array $headers = []): array
    {
        if ($body !== null && !$raw) {
            $body = self::withTranslationsObject(body: $body);
        }

        $log = tempnam(sys_get_temp_dir(), 'alfa-api-call-');
        $env = array_merge(getenv(), [
            'ALFA_API_CALL_METHOD' => strtoupper($method),
            'ALFA_API_CALL_PATH' => ltrim($path, '/'),
            'ALFA_API_CALL_BODY' => $body === null ? '' : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'ALFA_API_CALL_TOKEN' => $this->token,
            'ALFA_API_CALL_HEADERS' => $headers === [] ? '' : json_encode($headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $command = [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' . $log,
            '-d', 'error_reporting=-1', '-d', 'memory_limit=512M', __DIR__ . '/ApiCallWorker.php'];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, JPATH_ROOT, $env);

        if (!\is_resource($process)) {
            throw new RuntimeException('ApiCall: the request process could not be started');
        }

        fclose($pipes[0]);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $lines = file_exists($log) ? (file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
        @unlink($log);
        $problems = array_values(array_filter(
            array_merge($lines, $err === '' ? [] : explode("\n", trim($err))),
            static fn (string $line): bool => (bool) preg_match('/PHP (Warning|Notice|Fatal error|Parse error|Recoverable fatal error)|Uncaught/', $line),
        ));

        $at = strrpos($out, self::MARK);
        $answerBody = $at === false ? $out : substr($out, 0, $at);
        $meta = $at === false ? [] : (json_decode(trim(substr($out, $at + \strlen(self::MARK))), true) ?: []);
        $headers = [];

        foreach ((array) ($meta['headers'] ?? []) as $header) {
            $headers[strtolower((string) ($header['name'] ?? ''))] = (string) ($header['value'] ?? '');
        }

        $incomplete = match (true) {
            $at === false => 'it ended without its answer',
            (string) ($meta['thrown'] ?? '') !== '' => 'it threw before its application answered: ' . $meta['thrown'],
            (string) ($meta['fatal'] ?? '') !== '' => 'a fatal error ended it: ' . $meta['fatal'],
            ($meta['ran'] ?? false) !== true => 'its application never ran',
            default => '',
        };

        if ($incomplete !== '') {
            $said = trim(preg_replace('/\s+/', ' ', strip_tags($answerBody . ' ' . implode(' ', $problems) . ' ' . $err)));

            throw new RuntimeException('ApiCall: the request ' . strtoupper($method) . ' ' . ltrim($path, '/') . ' did not complete, '
                . $incomplete . ($said !== '' ? '; it said: ' . substr($said, 0, 400) : ''));
        }

        if (class_exists('ProcessSeam', false)) {
            ProcessSeam::adopted(stated: $meta['seam'] ?? null, process: 'the request ' . strtoupper($method) . ' ' . ltrim($path, '/'));
            // What the default seal refused in the request, counted as the seam counts its own refusals (untouched()):
            // a statement the product caught and turned into a warning is a refusal all the same (build 95).
            ProcessSeam::refusedIn(process: 'the request ' . strtoupper($method) . ' ' . ltrim($path, '/'), lines: array_map('strval', (array) ($meta['refused'] ?? [])));
        }

        // A suite on a run of its own tables: the request was on the run's too (IsolatedRun::adoption()), or it is refused.
        if (class_exists('IsolatedRun', false)) {
            IsolatedRun::adopted(stated: $meta['isolated'] ?? null, process: 'the request ' . strtoupper($method) . ' ' . ltrim($path, '/'));
        }

        // Joomla's API writes "[]" after a 204; a web server drops a 204's body, and so does this reading.
        $status = (int) ($headers['status'] ?? 200);

        if ($status >= 500) {
            $problems = [...$problems, ...array_map('strval', (array) ($meta['caught'] ?? []))];
        }

        if ($status === 204) {
            $answerBody = '';
        }

        return [
            'status' => $at === false ? 0 : $status,
            'headers' => $headers,
            'body' => $answerBody,
            'json' => json_decode($answerBody, true),
            'log' => array_map(static fn (string $line): string => preg_replace('/^\[[^\]]*\] /', '', $line), $problems),
            'runner' => (array) ($meta['runner'] ?? []),
            'isolated' => isset($meta['isolated']) ? (string) $meta['isolated'] : null,
            // What the request's application told its user (type: words), and what the default seal refused in it.
            'messages' => array_map('strval', (array) ($meta['messages'] ?? [])),
            'refused' => array_map('strval', (array) ($meta['refused'] ?? [])),
        ];
    }

    /**
     * A body's keys with a language suffix (name_en_gb) moved into its translations object; a text the object
     * already names is kept.
     *
     * @param array $body The body.
     *
     * @since  2.2.2
     */
    public static function withTranslationsObject(array $body): array
    {
        $helper = 'Alfa\\Component\\Alfa\\Administrator\\Helper\\MultilingualHelper';
        $tags = class_exists($helper) ? $helper::getLanguageTags() : [];

        foreach (array_keys($body) as $key) {
            foreach ($tags as $tag) {
                $suffix = '_' . $tag;

                if (\is_string($key) && \strlen($key) > \strlen($suffix) && str_ends_with($key, $suffix)) {
                    $field = substr($key, 0, -\strlen($suffix));
                    $body['translations'][$tag][$field] ??= $body[$key];
                    unset($body[$key]);

                    break;
                }
            }
        }

        return $body;
    }

    /**
     * The first error title of a JSON:API error answer, '' when there is none.
     *
     * @param array $answer An answer of {@see self::request()}.
     *
     * @since  2.2.1
     */
    public static function errorTitle(array $answer): string
    {
        return (string) ($answer['json']['errors'][0]['title'] ?? '');
    }
}
