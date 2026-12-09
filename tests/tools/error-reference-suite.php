<?php

/**
 * A PAGE THAT FAILS WITH A SERVER ERROR SHOWS A REFERENCE AND WRITES ONE SAFE LINE UNDER IT.
 *
 * A storefront page, an administrator page and a REST API request are each made to fail with a server error, in a
 * process of their own run through the site's own application, plugins and template (the page process below), and
 * what the visitor gets and what administrator/logs/com_alfa_errors.php holds are read. The failure is made without
 * changing the shop: the page process alone registers a listener of its own, first on onAfterInitialise, that asks the
 * database for a table that does not exist (the database's refusal, naming the site's real schema) and throws, with
 * that refusal as its cause, a failure whose text carries one of each secret ErrorText::of() hides. The database user,
 * host and password, the site secret and the mail password in that text are the run's stand-ins, put into the page
 * process's configuration in memory once its database connection is open; the site's real values are only read, to
 * prove that none of them is in any line, and never printed.
 *
 *   [ER1] ★ (changelog: a failing page recorded in com_alfa_errors.php) a storefront page that fails, opened by a
 *         visitor not logged in, answers 500, shows the sentence with a reference of 16 hexadecimal characters and
 *         nothing of what failed, and sends the same reference in X-Alfa-Error-Reference.
 *   [ER2] ★ (changelog: a failing page recorded in com_alfa_errors.php) one line of
 *         administrator/logs/com_alfa_errors.php holds that reference, the client, the address asked for with the
 *         token, the password and a 32-character hexadecimal parameter hidden, the referrer's host alone, the browser,
 *         a hash of the session (never the session's id) and the user.
 *   [ER3] ★ (changelog: a failing page recorded in com_alfa_errors.php) what failed, in the line: the error's class and
 *         code, its text made safe by ErrorText::of() on one line, and where in Alfa Commerce's code it was thrown; its
 *         cause, the database's refusal, with the database's error number and the schema replaced; and the site's own
 *         database user, host, schema and password, its secret and its mail password nowhere in the line.
 *   [ER4] ★ (changelog: a failing page recorded in com_alfa_errors.php) the same page opened by a Super User shows what
 *         failed after the reference, cleaned as in the log, and the line names the user.
 *   [ER5] ★ (changelog: a failing page recorded in com_alfa_errors.php) an administrator page that fails, opened by a
 *         Super User: 500, the reference in the header and in the sentence with what failed, one line with the client
 *         administrator.
 *   [ER6] ★ (changelog: a failing page recorded in com_alfa_errors.php) a REST API request that fails: 500, the
 *         reference in the header, one line with the client api, and the answer names the reference.
 *   [ER7] ★ ErrorText::of() in this process, the run's stand-ins configured as the site's values: the
 *         database user, host, schema and password, the site secret, the mail password, an account, an address's user
 *         and password, Bearer and Basic credentials and named secrets are replaced, the site's folder taken out of a
 *         path, line breaks made spaces, a long text cut at 1,000 characters, a plain text kept as it is.
 *   [X1]  ★ the run left nothing: administrator/logs/com_alfa_errors.php holds its exact bytes again and every other log
 *         of the site its size (a log the run made is deleted), every table holds the rows it held, counted on a second
 *         connection (harness BackgroundTables for the rows the shop writes on its own), no delayed run the run owed is
 *         left, and no PHP warning or error was raised in this process or in any page process.
 *
 * The page processes run with Joomla's debug off, as a live shop does (with debug on, Joomla prints the whole chain of
 * a failure itself). Mail is off in every process. No product is made, so the inventory is judged by the row count
 * alone. The site's own configuration in this process is put back after [ER7], in memory too.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/tools/error-reference-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

const ER_MARK = '@@ERROR-REFERENCE@@';

/**
 * The run's stand-ins for the site's configured secrets and database account, made from the run's mark.
 *
 * @param string $run The run's mark.
 *
 * @return array<string, string> By configuration key.
 */
function er_standins(string $run): array
{
    return [
        'user' => 'aeru' . $run,
        'host' => 'aerh' . $run . '.invalid',
        'password' => 'aerP' . $run . 'w0rd',
        'secret' => 'aerK' . $run . 'secret',
        'smtppass' => 'aerM' . $run . 'smtp',
    ];
}

/**
 * The text of the failure the run makes: one of each secret ErrorText::of() hides, on two lines. Its glue words are
 * none a database schema is named, so the site's real schema, which the page process keeps configured, is not in it.
 *
 * @param string $run The run's mark.
 */
function er_failure(string $run): string
{
    $standin = er_standins($run);

    return 'aer ' . $run . ' failed: login ' . $standin['user'] . ' at ' . $standin['host'] . ', pass ' . $standin['password']
        . ', secret ' . $standin['secret'] . ', smtp ' . $standin['smtppass'] . "; account 'aera" . $run . "'@'aerb" . $run . "' refused;"
        . ' via https://aerc' . $run . ':aerq' . $run . '@pay.invalid/notify; Authorization: Bearer aert' . $run . 'x; token=aerk' . $run
        . "\nsecond line";
}

/**
 * The failure's text as ErrorText::of() must answer it with the stand-ins configured, written out by hand.
 *
 * @param string $run The run's mark.
 */
function er_cleaned(string $run): string
{
    return 'aer ' . $run . " failed: login <user> at <host>, pass <secret>, secret <secret>, smtp <secret>; account '<user>'@'<host>'"
        . ' refused; via https://<user>:<secret>@pay.invalid/notify; Authorization: Bearer <secret>; token=<secret> second line';
}

// THE PAGE PROCESS: one request of a client (site, administrator or api), as its index.php runs it, by a visitor (0) or
// a user. It sets the request a web server hands PHP for a GET of the address below the client's folder, opens the
// database connection, puts the run's stand-ins into the configuration in memory, registers the failing listener, runs
// the client's application whole, and prints after ER_MARK the status, the headers, what was printed into its buffer,
// the session's id, the user, the language and the PHP errors logged.
if (($argv[1] ?? '') === 'child') {
    [, , $client, $site, $target, $viewer, $run] = $argv + [null, null, 'site', '', '', '0', ''];
    $parts = parse_url((string) $site) ?: [];
    $base = rtrim((string) ($parts['path'] ?? ''), '/');
    $folder = ['administrator' => '/administrator', 'api' => '/api'][$client] ?? '';
    [$path, $query] = array_pad(explode('?', (string) $target, 2), 2, '');
    $cwd = (string) getcwd();

    $_SERVER['HTTP_HOST'] = (string) ($parts['host'] ?? 'localhost');
    $_SERVER['SERVER_NAME'] = (string) ($parts['host'] ?? 'localhost');
    $_SERVER['SERVER_PORT'] = ($parts['scheme'] ?? 'https') === 'https' ? '443' : '80';
    $_SERVER['HTTPS'] = ($parts['scheme'] ?? 'https') === 'https' ? 'on' : 'off';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $base . $folder . '/' . $target;
    $_SERVER['SCRIPT_NAME'] = $base . $folder . '/index.php';
    $_SERVER['SCRIPT_FILENAME'] = $cwd . $folder . '/index.php';
    $_SERVER['PHP_SELF'] = $base . $folder . '/' . $path;
    $_SERVER['QUERY_STRING'] = $query;
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['HTTP_USER_AGENT'] = 'error-reference-suite ' . $run;
    $_SERVER['HTTP_REFERER'] = 'https://aerref' . $run . '.invalid/from/page?token=aerreftok' . $run;
    $_SERVER['HTTP_ACCEPT'] = $client === 'api' ? 'application/vnd.api+json' : 'text/html';
    parse_str($query, $_GET);
    $_POST = [];
    $_REQUEST = $_GET;

    \define('_JEXEC', 1);
    // As a live shop runs: with debug on, Joomla prints the whole chain of a failure on the page itself.
    \define('JDEBUG', false);
    \define('JPATH_BASE', $cwd . $folder);
    require_once JPATH_BASE . '/includes/defines.php';
    require_once JPATH_BASE . '/includes/framework.php';
    require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
    CliSessionRow::watch();

    error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
    ini_set('display_errors', '0');
    $errorLog = JPATH_ROOT . '/tmp/error-reference-' . bin2hex(random_bytes(6)) . '.log';
    ini_set('log_errors', '1');
    ini_set('error_log', $errorLog);

    $container = \Joomla\CMS\Factory::getContainer();
    $container->alias('session', 'session.cli')
        ->alias('JSession', 'session.cli')
        ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
        ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
    $container->get('config')->set('live_site', (string) $site);
    $container->get('config')->set('mailonline', false);

    $application = [
        'administrator' => \Joomla\CMS\Application\AdministratorApplication::class,
        'api' => \Joomla\CMS\Application\ApiApplication::class,
    ][$client] ?? \Joomla\CMS\Application\SiteApplication::class;
    $app = $container->get($application);
    \Joomla\CMS\Factory::$application = $app;
    $app->loadIdentity((int) $viewer > 0
        ? $container->get(\Joomla\CMS\User\UserFactoryInterface::class)->loadUserById((int) $viewer)
        : new \Joomla\CMS\User\User(0));
    $app->createExtensionNamespaceMap();
    $app->set('mailonline', false);

    // The connection opens with the site's real account; only then do the stand-ins take the configuration's place,
    // so the failure's text and its cleaning are judged against values the run made.
    $db = $container->get('DatabaseDriver');
    $db->connect();

    foreach (er_standins((string) $run) as $key => $value) {
        $app->set($key, $value);
    }

    // A web request has its session from its first line: the line's hash of it is judged.
    $app->getSession()->start();

    // The failure: the database's refusal of a table that does not exist, thrown on with the run's text.
    $app->getDispatcher()->addListener('onAfterInitialise', static function () use ($db, $run): void {
        $cause = null;

        try {
            $db->setQuery('SELECT 1 FROM ' . $db->quoteName('#__alfa_nosuch_' . $run))->loadResult();
        } catch (\Throwable $e) {
            $cause = $e;
        }

        throw new \RuntimeException(er_failure((string) $run), 0, $cause);
    }, \Joomla\Event\Priority::MAX);

    $level = ob_get_level();
    ob_start();

    register_shutdown_function(static function () use ($app, $level, $errorLog): void {
        $buffered = '';

        while (ob_get_level() > $level) {
            $buffered = (string) ob_get_clean() . $buffered;
        }

        $headers = [];

        foreach ($app->getHeaders() as $header) {
            $headers[strtolower((string) $header['name'])] = (string) $header['value'];
        }

        $logged = is_file($errorLog) ? (string) file_get_contents($errorLog) : '';
        is_file($errorLog) && unlink($errorLog);
        $error = error_get_last();

        echo "\n" . ER_MARK . json_encode([
            'status' => (int) ($headers['status'] ?? 200),
            'headers' => $headers,
            'buffered' => base64_encode($buffered),
            'session' => (string) $app->getSession()->getId(),
            'user' => (int) ($app->getIdentity()->id ?? 0),
            'language' => (string) $app->getLanguage()->getTag(),
            'fatal' => \in_array($error['type'] ?? 0, [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true) ? (string) strtok((string) $error['message'], "\n") : '',
            'log' => $logged,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    });

    $app->execute();

    exit(0);
}

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Log\ErrorRecorder;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
CliSessionRow::watch();

// This process's own PHP warnings and errors, kept for [X1]; PHP still handles each as it would.
$warnings = [];
set_error_handler(static function (int $level, string $message, string $file = '', int $line = 0) use (&$warnings): bool {
    if (!\in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true)) {
        $warnings[] = $message . ' @ ' . basename($file) . ':' . $line;
    }

    return false;
});

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($conf->get('dbtype'), [
    'host' => $conf->get('host'), 'user' => $conf->get('user'), 'password' => $conf->get('password'),
    'database' => $conf->get('db'), 'prefix' => $p,
]);

// The site's own values a line must never hold: read, compared, never printed.
$real = [];

foreach (['db', 'user', 'host', 'password', 'secret', 'smtppass'] as $key) {
    $real[$key] = (string) $app->get($key);
}

$pass = 0;
$fail = 0;

function check(string $what, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
}

/**
 * One request in a process of its own (the page process above).
 *
 * @param string $client site, administrator or api.
 * @param string $site The site's root address.
 * @param string $target The address below the client's folder.
 * @param int $viewer The user, 0 for a visitor not logged in.
 * @param string $run The run's mark.
 *
 * @return array{status: int, headers: array<string, string>, body: string, session: string, user: int, language: string, fatal: string, log: string}|null
 *         The answer, null when the process did not answer. The body is what the process printed before its report,
 *         Joomla's error page having closed every buffer, and what its buffer held.
 */
function er_page(string $client, string $site, string $target, int $viewer, string $run): ?array
{
    $process = proc_open([PHP_BINARY, __FILE__, 'child', $client, $site, $target, (string) $viewer, $run], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, JPATH_ROOT);

    if (!\is_resource($process)) {
        return null;
    }

    fclose($pipes[0]);
    $output = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    $at = strrpos($output, ER_MARK);
    $answer = $at === false ? null : json_decode(trim(substr($output, $at + \strlen(ER_MARK))), true);

    if (!\is_array($answer)) {
        echo '  note the page process did not answer: ', ErrorText::of(trim(substr($output, 0, 1500))), "\n";

        return null;
    }

    $answer['body'] = substr($output, 0, $at) . base64_decode((string) $answer['buffered']);

    return $answer;
}

echo "A page that fails with a server error shows a reference and writes one safe line\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection. */
$census = static function () use ($oracle, $p): array {
    $out = [];

    foreach ($oracle->setQuery("SHOW TABLES LIKE '" . str_replace('_', '\\_', $p) . "%'")->loadColumn() as $table) {
        if (str_contains($table, 'session')) {
            continue;
        }

        $out[$table] = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$table}`")->loadResult();
    }

    return $out;
};

$before = $census();
$since = DelayedRuns::since(db: $db);

// The logs as found: the error log byte for byte, every other log by its size.
$logPath = rtrim((string) $app->get('log_path', JPATH_ADMINISTRATOR . '/logs'), '/\\');
$errorLog = $logPath . '/' . ErrorRecorder::FILE;
$errorBytes = is_file($errorLog) ? (string) file_get_contents($errorLog) : null;
$logSizes = [];

foreach (glob($logPath . '/*') ?: [] as $file) {
    if (is_file($file) && $file !== $errorLog) {
        $logSizes[$file] = (int) filesize($file);
    }
}

/** The logs that differ from how they were found, by file name: the error log by its bytes, every other by its size. */
$logsMoved = static function () use ($logPath, $errorLog, $errorBytes, $logSizes): array {
    clearstatcache();
    $moved = [];
    $now = is_file($errorLog) ? (string) file_get_contents($errorLog) : null;

    if ($now !== $errorBytes) {
        $moved[basename($errorLog)] = 'bytes differ';
    }

    foreach (glob($logPath . '/*') ?: [] as $file) {
        if (is_file($file) && $file !== $errorLog && (int) filesize($file) !== ($logSizes[$file] ?? -1)) {
            $moved[basename($file)] = isset($logSizes[$file]) ? 'size differs' : 'made by the run';
        }
    }

    return $moved;
};

// The site's own configuration in memory, as found: [ER7] puts the stand-ins in its place for a while.
$configured = new ReflectionProperty(ErrorText::class, 'configured');
$torn = false;

// The run's traces, whatever ends it: the logs put back, the delayed runs it owed withdrawn, the configuration in
// memory and ErrorText's reading of it as found.
$teardown = static function () use (&$torn, $app, $db, $since, $real, $configured, $logPath, $errorLog, $errorBytes, $logSizes): void {
    if ($torn) {
        return;
    }

    $torn = true;

    foreach ($real as $key => $value) {
        $app->set($key, $value);
    }

    $configured->setValue(null, null);

    try {
        if ($errorBytes === null) {
            is_file($errorLog) && unlink($errorLog);
        } else {
            file_put_contents($errorLog, $errorBytes);
        }

        clearstatcache();

        foreach (glob($logPath . '/*') ?: [] as $file) {
            if (!is_file($file) || $file === $errorLog) {
                continue;
            }

            if (!isset($logSizes[$file])) {
                unlink($file);
            } elseif ((int) filesize($file) > $logSizes[$file]) {
                $handle = fopen($file, 'r+');

                if ($handle !== false) {
                    ftruncate($handle, $logSizes[$file]);
                    fclose($handle);
                }
            }
        }
    } catch (Throwable $e) {
        echo '  note the logs could not all be put back: ', ErrorText::of($e), "\n";
    }

    DelayedRuns::withdraw(db: $db, since: $since);
};

register_shutdown_function($teardown);

if (\function_exists('pcntl_async_signals') && \function_exists('pcntl_signal')) {
    pcntl_async_signals(true);

    foreach ([\SIGTERM, \SIGINT] as $signal) {
        pcntl_signal($signal, static function (int $signo) use ($teardown): void {
            pcntl_signal(\SIGTERM, \SIG_IGN);
            pcntl_signal(\SIGINT, \SIG_IGN);
            $teardown();
            exit(128 + $signo);
        });
    }
}

$run = bin2hex(random_bytes(4));
$standins = er_standins($run);

// [ER7] ErrorText::of() in this process, with the run's stand-ins as the site's configured values.
echo "\nErrorText::of()\n";

try {
    foreach ($standins + ['db' => 'aerd' . $run] as $key => $value) {
        $app->set($key, $value);
    }

    // The configured values are read once per request: read again now, with the stand-ins in place.
    $configured->setValue(null, null);
    $text = er_failure($run);
    check('[ER7] ★ the database user, host and password, the site secret, the mail password, an account, an address\'s user and password, a Bearer credential and a token are replaced, the line break made a space', ErrorText::of($text), er_cleaned($run));
    check('[ER7] ★ a failure is read by its message alike', ErrorText::of(new RuntimeException($text)), er_cleaned($run));
    check('[ER7] ★ the schema, where it stands as a word of its own', ErrorText::of("Table 'aerd{$run}.jos_alfa_x' doesn't exist"), "Table '<schema>.jos_alfa_x' doesn't exist");
    check('[ER7] ★ the server\'s refusal of the account keeps "using password: YES"',
        ErrorText::of("Access denied for user '{$standins['user']}'@'{$standins['host']}' (using password: YES)"),
        "Access denied for user '<user>'@'<host>' (using password: YES)");
    check('[ER7] ★ a named key and a Basic credential', ErrorText::of("api_key: aerz{$run} and Basic dXNlcjpwYXNz"), 'api_key: <secret> and Basic <secret>');
    check('[ER7] ★ the site\'s folder is taken out of a path, the folder itself reads "."',
        ErrorText::of('failed in ' . JPATH_ROOT . DIRECTORY_SEPARATOR . 'administrator/logs, root ' . JPATH_ROOT),
        'failed in administrator/logs, root .');
    check('[ER7] ★ a text longer than 1,000 characters is cut there', ErrorText::of(str_repeat('x', 1200)), str_repeat('x', 1000) . '...');
    check('[ER7] ★ a plain text is kept as it is', ErrorText::of('Order 12 could not be saved: the stock is short.'), 'Order 12 could not be saved: the stock is short.');
} catch (Throwable $e) {
    check('[ER7] ErrorText was asked', $e::class . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
} finally {
    foreach ($real as $key => $value) {
        $app->set($key, $value);
    }

    $configured->setValue(null, null);
}

// The pages.
$live = rtrim(trim((string) $app->get('live_site')), '/');
$site = ($live !== '' ? $live : 'https://alfa.demosites.gr') . '/';
$base = rtrim((string) parse_url($site, PHP_URL_PATH), '/');
$hexName = md5('aer' . $run);
$asked = 'aer=' . $run . '&token=aertokv' . $run . '&password=aerpwv' . $run . '&' . $hexName . '=1&q=keep';
$hidden = 'aer=' . $run . '&token=***&password=***&' . $hexName . '=***&q=keep';

// A Super User: the first one not blocked, of a group that holds core.admin.
$superUser = 0;

foreach ($db->setQuery("SELECT id FROM `{$p}usergroups` ORDER BY id")->loadColumn() ?: [] as $group) {
    if (Access::checkGroup((int) $group, 'core.admin')) {
        $superUser = (int) $db->setQuery(
            "SELECT u.id FROM `{$p}users` AS u INNER JOIN `{$p}user_usergroup_map` AS m ON m.user_id = u.id"
            . ' WHERE m.group_id = ' . (int) $group . ' AND u.block = 0 ORDER BY u.id',
            0,
            1,
        )->loadResult();

        if ($superUser > 0) {
            break;
        }
    }
}

/** A sentence of System - Alfa Commerce Sync in a language, as the plugin loads its words. */
$sentence = static function (string $tag, string $key, string ...$values) use ($container): string {
    $language = $container->get(LanguageFactoryInterface::class)->createLanguage($tag);
    $language->load('plg_system_alfasync', JPATH_ADMINISTRATOR) || $language->load('plg_system_alfasync', JPATH_PLUGINS . '/system/alfasync');

    return vsprintf($language->_($key), $values);
};

/** The lines of the error log that carry a reference, from the reference on. */
$linesOf = static function (string $reference) use ($errorLog): array {
    $lines = [];

    foreach (is_file($errorLog) ? (file($errorLog, FILE_IGNORE_NEW_LINES) ?: []) : [] as $line) {
        $at = strpos($line, 'reference ' . $reference . ' | ');

        if ($at !== false) {
            $lines[] = substr($line, $at);
        }
    }

    return $lines;
};

/** Which of the site's own values a text holds, by their names alone: secrets anywhere, the account as a word. */
$leaks = static function (string $text) use ($real): array {
    $found = [];

    foreach (['password', 'secret', 'smtppass'] as $key) {
        if (mb_strlen($real[$key]) >= 4 && str_contains($text, $real[$key])) {
            $found[] = $key;
        }
    }

    foreach (['db', 'user', 'host'] as $key) {
        if (mb_strlen($real[$key]) >= 2 && preg_match('/(?<![\p{L}\p{N}_.-])' . preg_quote($real[$key], '/') . '(?![\p{L}\p{N}_-])/u', $text) === 1) {
            $found[] = $key;
        }
    }

    return $found;
};

$suitePath = 'administrator/components/com_alfa/tests/tools/error-reference-suite.php';
$pageLogs = [];

/**
 * One failing request and its line: the answer and its reference judged under the request's arm, the line's first parts
 * under the line's arm.
 *
 * @return array{answer: array, reference: string, parts: list<string>}|null
 */
$fails = static function (string $arm, string $lineArm, string $client, string $folder, string $target, int $viewer) use ($site, $base, $run, $hidden, $linesOf, &$pageLogs): ?array {
    $answer = er_page($client, $site, $target, $viewer, $run);

    if ($answer === null) {
        check("[{$arm}] the {$client} request answered", false, true);

        return null;
    }

    $pageLogs[$arm] = [$answer['fatal'], trim($answer['log'])];
    $reference = (string) ($answer['headers'][strtolower(ErrorRecorder::HEADER)] ?? '');
    check("[{$arm}] ★ the {$client} request fails with 500 and a reference of 16 hexadecimal characters in X-Alfa-Error-Reference",
        [$answer['status'], preg_match('/^[0-9a-f]{16}$/', $reference) === 1], [500, true]);
    $lines = $reference === '' ? [] : $linesOf($reference);
    check("[{$lineArm}] ★ the error log holds one line under that reference", \count($lines), 1);
    $parts = explode(' | ', (string) ($lines[0] ?? ''));
    [$path] = explode('?', $target, 2);
    check("[{$lineArm}] ★ the line names the client, the address with its secrets hidden, the referrer's host alone, the browser, a hash of the session and the user",
        \array_slice($parts, 1, 6),
        [
            $client,
            'GET ' . $base . $folder . '/' . $path . '?' . ($client === 'api' ? '' : 'option=com_alfa&view=items&') . $hidden,
            'referrer aerref' . $run . '.invalid',
            'agent "error-reference-suite ' . $run . '"',
            'session ' . ($answer['session'] === '' ? '(no session)' : substr(hash('sha256', $answer['session']), 0, 12)),
            'user ' . $viewer,
        ]);

    return ['answer' => $answer, 'reference' => $reference, 'parts' => $parts];
};

/** The error part and its cause, and what the whole line must not hold. */
$whatFailed = static function (string $arm, array $page) use ($run, $p, $suitePath, $leaks, $standins): void {
    $parts = $page['parts'];
    $line = implode(' | ', $parts);
    $error = (string) ($parts[7] ?? '');
    check("[{$arm}] ★ what failed: the class and code, the text made safe on one line, where in Alfa Commerce's code",
        preg_match('/^error RuntimeException \(0\): ' . preg_quote(er_cleaned($run), '/') . ' at ' . preg_quote($suitePath, '/') . ':\d+$/', $error) === 1, true);
    $refusal = array_values(array_filter(
        \array_slice($parts, 8),
        static fn (string $part): bool => str_starts_with($part, 'cause ') && str_contains($part, ' sql ') && str_contains($part, '1146'),
    ));
    check("[{$arm}] ★ its cause, the database's refusal, with the database's error number and the schema replaced",
        [\count($refusal) > 0, str_contains((string) ($refusal[0] ?? ''), "'<schema>." . $p . 'alfa_nosuch_' . $run . "'")], [true, true]);
    check("[{$arm}] ★ the line ends with the memory and the time", preg_match('/^memory [0-9.]+ MB, time [0-9.]+ s$/', (string) end($parts)) === 1, true);
    $held = array_values(array_filter(
        array_merge(array_values($standins), ['aertokv' . $run, 'aerpwv' . $run, 'aerreftok' . $run, 'aera' . $run, 'aerq' . $run, 'aert' . $run, 'aerk' . $run, $page['answer']['session']]),
        static fn (string $value): bool => $value !== '' && str_contains($line, $value),
    ));
    check("[{$arm}] ★ the line holds no stand-in, no hidden value of the address or the referrer, and not the session's id", \count($held), 0);
    check("[{$arm}] ★ the line holds none of the site's own database user, host, schema and password, its secret or its mail password", $leaks($line), []);
};

/** Whether a page's body holds anything of what failed. */
$tells = static function (string $body) use ($run, $standins): array {
    return array_values(array_filter(
        array_merge(array_values($standins), [$run . ' failed', 'alfa_nosuch_' . $run, '&lt;secret&gt;']),
        static fn (string $value): bool => str_contains($body, $value),
    ));
};

try {
    // [ER1] [ER2] [ER3] A storefront page, a visitor.
    echo "\na storefront page, a visitor not logged in (changelog: a failing page recorded in com_alfa_errors.php; ErrorText::of())\n";
    $guest = $fails('ER1', 'ER2', 'site', '', 'index.php?option=com_alfa&view=items&' . $asked, 0);

    if ($guest !== null) {
        $visitorSentence = $sentence($guest['answer']['language'], 'PLG_SYSTEM_ALFASYNC_ERROR_REFERENCE', $guest['reference']);
        check('[ER1] ★ the page shows the sentence with the reference', str_contains($guest['answer']['body'], htmlspecialchars($visitorSentence, ENT_QUOTES, 'UTF-8')), true);
        check('[ER1] ★ and nothing of what failed', $tells($guest['answer']['body']), []);
        check('[ER2] ★ the session is hashed: the page had one', $guest['answer']['session'] !== '', true);
        $whatFailed('ER3', $guest);
    }

    // [ER4] The same page, a Super User.
    echo "\nthe same page, a Super User (changelog: a failing page recorded in com_alfa_errors.php)\n";
    check('[ER4] a Super User of the site opens it', $superUser > 0, true);

    if ($superUser > 0) {
        $super = $fails('ER4', 'ER4', 'site', '', 'index.php?option=com_alfa&view=items&' . $asked, $superUser);

        if ($super !== null) {
            $reason = $sentence($super['answer']['language'], 'PLG_SYSTEM_ALFASYNC_ERROR_REFERENCE_REASON', $super['reference'], er_cleaned($run));
            check('[ER4] ★ the page shows the reference and what failed, cleaned as in the log', str_contains($super['answer']['body'], htmlspecialchars($reason, ENT_QUOTES, 'UTF-8')), true);
            $whatFailed('ER4', $super);
        }

        // [ER5] An administrator page, a Super User.
        echo "\nan administrator page, a Super User (changelog: a failing page recorded in com_alfa_errors.php)\n";
        $admin = $fails('ER5', 'ER5', 'administrator', '/administrator', 'index.php?option=com_alfa&view=items&' . $asked, $superUser);

        if ($admin !== null) {
            $reason = $sentence($admin['answer']['language'], 'PLG_SYSTEM_ALFASYNC_ERROR_REFERENCE_REASON', $admin['reference'], er_cleaned($run));
            check('[ER5] ★ the page shows the reference and what failed, cleaned as in the log', str_contains($admin['answer']['body'], htmlspecialchars($reason, ENT_QUOTES, 'UTF-8')), true);
            $whatFailed('ER5', $admin);
        }
    }

    // [ER6] A REST API request, no token.
    echo "\na REST API request (changelog: a failing page recorded in com_alfa_errors.php)\n";
    $api = $fails('ER6', 'ER6', 'api', '/api', 'index.php/v1/alfa/items?' . $asked, 0);

    if ($api !== null) {
        check('[ER6] ★ the answer names the reference, as the header does', str_contains($api['answer']['body'], $api['reference']), true);
        check('[ER6] ★ and nothing of what failed', $tells($api['answer']['body']), []);
        $whatFailed('ER6', $api);
    }
} catch (Throwable $e) {
    check('[ER0] the run reached its arms', $e::class . ': ' . ErrorText::of($e) . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
}

// [X1] The run left nothing.
echo "\nthe run left nothing\n";
$teardown();
check('[X1] ★ the error log holds its exact bytes again, every other log its size, no log of the run is left', $logsMoved(), []);
$after = $census();
$moved = [];

foreach ($before as $table => $count) {
    if (($after[$table] ?? null) !== $count && !BackgroundTables::owns(table: $table, prefix: $p)) {
        $moved[$table] = [$count, $after[$table] ?? null];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [X1] {$busy}\n";
}

check('[X1] ★ every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);
check('[X1] ★ no delayed run of the shop\'s checks that the run owed is left', DelayedRuns::left(db: $db, since: $since), []);
check('[X1] ★ no PHP warning or error in any page process', array_filter($pageLogs, static fn (array $log): bool => $log !== ['', '']), []);
check('[X1] ★ no PHP warning or error in this process', $warnings, []);

echo "\nerror reference: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
