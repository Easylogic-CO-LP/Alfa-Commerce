<?php

/**
 * TEST ONLY: the process of one REST request of harness/ApiCall.php. Started by ApiCall with proc_open() from
 * the site root; never run by the gate runner. It sets the request a web server would hand PHP (the method, the
 * address below api/index.php, the JSON body, the X-Joomla-Token header) and runs api/includes/app.php, what
 * api/index.php runs once its PHP version check has passed: Joomla's own entry, nothing stubbed. After the answer it
 * writes ApiCall::MARK and the headers the application set (the status among them), as JSON, with what the request
 * wrote to the tables read back in this process's copies (the runner's, and those the suite named with
 * ProcessSeam::readBack(): ProcessSeam::runnerWrites()), which the suite never reads,
 * and whether the request completed: whether its application ran, what was thrown before it answered, the fatal error
 * that ended it, and every Throwable Joomla's exception handler caught (its CRITICAL line, ExceptionHandler).
 *
 * The site's address is the one thing a web server gives that the command line cannot: with no live_site in
 * configuration.php, Joomla run from the command line takes the request's own path as the API's base address
 * (Uri::base()), and the API router, which reads the route as what follows that base, then reads every address as
 * empty and answers 404. So the worker loads what app.php loads first (the API's paths and Joomla's framework, which
 * app.php then finds loaded) and sets live_site, in this process's memory only, to the address the request is made to;
 * the base is then /api, as a web server derives it from the script's folder. configuration.php is never touched.
 *
 * The request arrives in the environment: ALFA_API_CALL_METHOD, ALFA_API_CALL_PATH, ALFA_API_CALL_BODY and
 * ALFA_API_CALL_TOKEN (never printed). The copies of shop tables the suite holds (ProcessSeam) arrive there too, and
 * the request holds them as well, and states it in its answer (ProcessSeam::adoption()), which ApiCall checks. A suite
 * on a run of its own tables (tests/harness/IsolatedRun.php) hands its run down the same way: the request works on the
 * run's tables, under the run's guard, before anything reads the database, and states the run's prefix in its answer
 * (IsolatedRun::adoption()), which ApiCall checks, so the records one request makes are there for the next and never
 * in the shop's tables. No request reaches the mailer: MailOff is engaged in its process, whatever the suite did about
 * mail, and keeps what it refuses where the suite's MailOff keeps it when the suite named a file (MailOff::RECORD). No
 * webhook's request leaves it either (OutboundOff, loaded before any class of the product).
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 * @since      2.2.1
 */

PHP_SAPI === 'cli' or exit;

// What api/index.php defines before it runs the application.
\define('_JEXEC', 1);
require_once __DIR__ . '/ApiCall.php';

$method = (string) getenv('ALFA_API_CALL_METHOD');
$target = (string) getenv('ALFA_API_CALL_PATH');
$body = (string) getenv('ALFA_API_CALL_BODY');
[$path, $query] = array_pad(explode('?', $target, 2), 2, '');
$root = getcwd();

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['SERVER_PORT'] = '80';
$_SERVER['REQUEST_METHOD'] = $method;
$_SERVER['REQUEST_URI'] = '/api/index.php/' . $target;
$_SERVER['SCRIPT_NAME'] = '/api/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root . '/api/index.php';
$_SERVER['PHP_SELF'] = '/api/index.php/' . $path;
$_SERVER['PATH_INFO'] = '/' . $path;
$_SERVER['QUERY_STRING'] = $query;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_ACCEPT'] = 'application/vnd.api+json';
$_SERVER['CONTENT_TYPE'] = 'application/json';
$_SERVER['HTTP_X_JOOMLA_TOKEN'] = (string) getenv('ALFA_API_CALL_TOKEN');

// Request headers a suite sends besides the token (Idempotency-Key), as a JSON object of name to value.
foreach ((array) json_decode((string) getenv('ALFA_API_CALL_HEADERS'), true) as $name => $value) {
    $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', (string) $name))] = (string) $value;
}
parse_str($query, $_GET);
$_REQUEST = $_GET;

// What the JSON input reads when php://input is empty, as it is from the command line.
if ($body !== '') {
    $GLOBALS['HTTP_RAW_POST_DATA'] = $body;
}

/** What was thrown before the application answered, and what Joomla's exception handler caught. */
$GLOBALS['alfaApiCall'] = ['thrown' => '', 'caught' => []];

/**
 * Joomla's exception handler logs every Throwable it catches as one CRITICAL line (ExceptionHandler::logException()):
 * its first sentence is kept. A function, not a closure: Log::addLogger() serialises its options.
 */
function alfaApiCallCaught(\Joomla\CMS\Log\LogEntry $entry): void
{
    $GLOBALS['alfaApiCall']['caught'][] = (string) preg_replace('/\. Stack trace:.*$/s', '', (string) $entry->message);
}

register_shutdown_function(static function (): void {
    $app = \Joomla\CMS\Factory::$application;
    $headers = $app instanceof \Joomla\Application\AbstractWebApplication ? $app->getHeaders() : [];
    $last = error_get_last();
    $fatal = $last !== null && \in_array($last['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE, E_USER_ERROR], true)
        ? $last['message'] . ' (' . basename($last['file']) . ':' . $last['line'] . ')' : '';

    try {
        $runner = class_exists('ProcessSeam', false) ? ProcessSeam::runnerWrites() : [];
    } catch (\Throwable $e) {
        $runner = ['unread' => $e::class . ': ' . $e->getMessage()];
    }

    echo ApiCall::MARK, json_encode([
        'headers' => $headers,
        'runner' => $runner,
        'seam' => class_exists('ProcessSeam', false) ? ProcessSeam::adoption() : null,
        'isolated' => class_exists('IsolatedRun', false) ? IsolatedRun::adoption() : null,
        'ran' => $app instanceof \Joomla\CMS\Application\ApiApplication,
        'thrown' => $GLOBALS['alfaApiCall']['thrown'],
        'fatal' => $fatal,
        'caught' => $GLOBALS['alfaApiCall']['caught'],
        // What the default seal refused in this request, caught or not, and what the application told its user.
        'refused' => class_exists('DefaultSeal', false) ? DefaultSeal::refusals() : [],
        'messages' => $app instanceof \Joomla\CMS\Application\CMSApplication ? array_map(
            static fn (array $message): string => (string) ($message['type'] ?? 'message') . ': ' . strip_tags((string) ($message['message'] ?? '')),
            $app->getMessageQueue(),
        ) : [],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
});

// What app.php loads before it builds the application, in its order; app.php then finds each one loaded.
if (file_exists($root . '/api/defines.php')) {
    include_once $root . '/api/defines.php';
}

require_once $root . '/api/includes/defines.php';
// The API's framework, where api/includes/defines.php puts JPATH_BASE: the site's api folder.
require_once $root . '/api/includes/framework.php';

// The site's address, before anything reads the base address: the API's base is then /api, as on a web server.
\Joomla\CMS\Factory::getContainer()->get('config')->set('live_site', 'http://' . $_SERVER['HTTP_HOST']);

// No webhook's request leaves this process (OutboundOff): loaded before any class of the product, as SuiteStart loads it
// in every process of a suite SuiteRun runs; a request of a suite run by hand is covered too.
require_once __DIR__ . '/OutboundOff.php';

// The suite's run of its own tables, when it is on one (IsolatedRun): the request is on the run's tables from here,
// before anything reads the database, its mail kept with the run's. Nothing when no run started the suite.
require_once __DIR__ . '/IsolatedRun.php';
IsolatedRun::adopt();

// No request reaches the mailer (MailOff), before the application is built on the configuration: the product does
// everything up to the hand-off, and the stand-in refuses it and records it.
require_once __DIR__ . '/MailOff.php';
MailOff::engage();

\Joomla\CMS\Log\Log::addLogger(['logger' => 'callback', 'callback' => 'alfaApiCallCaught'], \Joomla\CMS\Log\Log::CRITICAL, ['error']);

// The suite's copies of shop tables (tests/harness/ProcessSeam.php: the run's own methods and order statuses, a stub
// plugin row), held on this request's connection too, before the application is built: the request reads what the
// suite reads, as the suite's other processes do. Nothing when the suite holds none. What is thrown before the
// application answers is said in the answer, never rendered as one.
try {
    require_once __DIR__ . '/ProcessSeam.php';
    ProcessSeam::adopt(\Joomla\CMS\Factory::getContainer()->get('DatabaseDriver'));

    require $root . '/api/includes/app.php';
} catch (\Throwable $e) {
    $GLOBALS['alfaApiCall']['thrown'] = $e::class . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
}
