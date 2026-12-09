<?php

/**
 * TEST ONLY (the REST suites): one REST request in a process of its own, run by the API application
 * exactly as api/index.php runs it (the router, the token login, the component, Joomla's JSON:API error handlers), and
 * its answer: the status, the headers, the body and every PHP warning, notice or error the request raised.
 *
 * The identity is a Joomla API token of the shop's first active Super User: the one the user already holds (read, never
 * replaced, never printed), or one made for this run and removed by close(). The request itself runs in
 * harness/ApiCallWorker.php, started from the site root with proc_open(); its PHP log goes to a file of its own, read
 * and removed after the request.
 *
 *   $api = ApiCall::open($db, $app->get('secret'));
 *   $answer = $api->request('GET', 'v1/alfa/taxes/12');      // ['status', 'headers', 'body', 'json', 'log']
 *   $api->close();
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 * @since      2.2.1
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/ShopChanges.php';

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
     * @param DatabaseInterface $db The site's database.
     * @param int $userId The Super User the requests run as.
     * @param string $token The API token (never printed).
     * @param bool $minted Whether this run made the token (and removes it on close()).
     *
     * @since  2.2.1
     */
    private function __construct(
        private readonly DatabaseInterface $db,
        public readonly int $userId,
        private readonly string $token,
        private bool $minted,
    ) {
    }

    /**
     * The shop's first active Super User, with its API token.
     *
     * @param DatabaseInterface $db The site's database.
     * @param string $secret The site's secret (the token's key).
     *
     * @throws RuntimeException When the site has no active Super User, or the user's token is switched off.
     *
     * @since  2.2.1
     */
    public static function open(DatabaseInterface $db, string $secret): self
    {
        $userId = (int) $db->setQuery(
            'SELECT u.id FROM #__users u JOIN #__user_usergroup_map m ON m.user_id = u.id'
            . ' WHERE m.group_id = 8 AND u.block = 0 ORDER BY u.id',
            0,
            1,
        )->loadResult();

        if ($userId <= 0) {
            throw new RuntimeException('ApiCall: this site has no active Super User');
        }

        $rows = $db->setQuery(
            'SELECT profile_key, profile_value FROM #__user_profiles WHERE user_id = ' . $userId
            . " AND profile_key IN ('joomlatoken.token', 'joomlatoken.enabled')",
        )->loadAssocList('profile_key', 'profile_value');
        $minted = false;

        if (!isset($rows['joomlatoken.token'])) {
            $rows['joomlatoken.token'] = base64_encode(random_bytes(32));
            $db->setQuery(
                'INSERT INTO #__user_profiles (user_id, profile_key, profile_value, ordering) VALUES ('
                . $userId . ", 'joomlatoken.token', " . $db->quote($rows['joomlatoken.token']) . ', 1), ('
                . $userId . ", 'joomlatoken.enabled', '1', 2)",
            )->execute();
            $minted = true;
        } elseif ((string) ($rows['joomlatoken.enabled'] ?? '') !== '1') {
            throw new RuntimeException('ApiCall: the Super User\'s API token is switched off; nothing was changed');
        }

        $token = base64_encode('sha256:' . $userId . ':' . hash_hmac('sha256', base64_decode($rows['joomlatoken.token']), $secret));

        // The requests act as this user: a change that names it is never taken for another person's.
        ShopChanges::actedAs($userId);

        return new self(db: $db, userId: $userId, token: $token, minted: $minted);
    }

    /**
     * Remove the token this run made; a token the user already held is left as it is.
     *
     * @since  2.2.1
     */
    public function close(): void
    {
        if ($this->minted) {
            $this->db->setQuery(
                'DELETE FROM #__user_profiles WHERE user_id = ' . $this->userId . " AND profile_key IN ('joomlatoken.token', 'joomlatoken.enabled')",
            )->execute();
            $this->minted = false;
        }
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
     *
     * @return array{status: int, headers: array<string, string>, body: string, json: mixed, log: string[]}
     *               The log holds the PHP warnings, notices and errors the request raised (deprecations aside).
     *
     * @since  2.2.1
     */
    public function request(string $method, string $path, ?array $body = null, bool $raw = false): array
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
            // A suite that switched mail off (MailOff::engage()) has it off in its requests too: the request's process
            // reads the site's own setting otherwise, and would send.
            'ALFA_API_CALL_MAIL_OFF' => \Joomla\CMS\Factory::getContainer()->get('config')->get('mailonline', true) ? '' : '1',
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

        // Joomla's API writes "[]" after a 204; a web server drops a 204's body, and so does this reading.
        $status = (int) ($headers['status'] ?? 200);

        if ($status === 204) {
            $answerBody = '';
        }

        return [
            'status' => $at === false ? 0 : $status,
            'headers' => $headers,
            'body' => $answerBody,
            'json' => json_decode($answerBody, true),
            'log' => array_map(static fn (string $line): string => preg_replace('/^\[[^\]]*\] /', '', $line), $problems),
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
