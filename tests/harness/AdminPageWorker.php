<?php

/**
 * TEST ONLY: the process of one administrator page of harness/AdminPages.php. Started by AdminPages with proc_open()
 * from the site root; never run by the gate runner. It sets the request a web server would hand PHP for
 * administrator/index.php and runs what administrator/includes/app.php runs: Joomla's administrator application, its
 * template, its modules and the component's dispatcher, nothing stubbed. After the page it writes AdminPages::MARK and
 * its answer as JSON: the status and the address it was sent on to, the run it was on, and what ended it.
 *
 * The session is the process's own (Joomla's for the command line, kept in memory), with the account given signed in
 * and the record the address names held for editing, as the edit task holds it before it sends the browser to the form.
 * The request arrives in the environment: ALFA_ADMIN_PAGE_QUERY, ALFA_ADMIN_PAGE_USER, ALFA_ADMIN_PAGE_LANGUAGE,
 * ALFA_ADMIN_PAGE_ROWS, the rows a list shows on a page, and ALFA_ADMIN_PAGE_SITE, the address the page is served at:
 * the last two are list_limit and live_site in this process's memory only, and Force HTTPS is off in it: the page is
 * served over http on this machine, and a site that forces HTTPS would send every page on to https, with nothing in it.
 *
 * A suite on a run of its own tables (harness/IsolatedRun.php) hands its run down: the page reads the run's tables,
 * under the run's guard, and states the run's prefix in its answer. No mail and no webhook's request leaves the process
 * (MailOff, OutboundOff).
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

// What administrator/index.php defines before it runs the application.
\define('_JEXEC', 1);
require_once __DIR__ . '/AdminPages.php';

$query = (string) getenv('ALFA_ADMIN_PAGE_QUERY');
$site = (string) getenv('ALFA_ADMIN_PAGE_SITE');
$root = getcwd();

$_SERVER['HTTP_HOST'] = (string) preg_replace('~^https?://~', '', $site);
$_SERVER['SERVER_NAME'] = '127.0.0.1';
$_SERVER['SERVER_PORT'] = (string) (parse_url($site, PHP_URL_PORT) ?: 80);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?' . $query;
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root . '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';
$_SERVER['QUERY_STRING'] = $query;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_ACCEPT'] = 'text/html';
$_SERVER['HTTP_USER_AGENT'] = 'Alfa Commerce test run';
parse_str($query, $_GET);
$_REQUEST = $_GET;

/** What was thrown before the application answered. */
$GLOBALS['alfaAdminPage'] = '';

register_shutdown_function(static function (): void {
    $app = \Joomla\CMS\Factory::$application;
    $sent = ['status' => '200', 'location' => ''];

    foreach ($app instanceof \Joomla\Application\AbstractWebApplication ? $app->getHeaders() : [] as $header) {
        $sent[strtolower((string) $header['name'])] = (string) $header['value'];
    }

    $last = error_get_last();
    $fatal = $last !== null && \in_array($last['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE, E_USER_ERROR], true)
        ? $last['message'] . ' (' . basename($last['file']) . ':' . $last['line'] . ')' : '';

    echo AdminPages::MARK, json_encode([
        'status' => (int) $sent['status'],
        'location' => $sent['location'],
        'isolated' => class_exists('IsolatedRun', false) ? IsolatedRun::adoption() : null,
        'ended' => $GLOBALS['alfaAdminPage'] !== '' ? $GLOBALS['alfaAdminPage'] : $fatal,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
});

require_once $root . '/administrator/includes/defines.php';
require_once $root . '/administrator/includes/framework.php';

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->get('config')->set('live_site', $site);
$container->get('config')->set('list_limit', (int) getenv('ALFA_ADMIN_PAGE_ROWS'));
$container->get('config')->set('force_ssl', 0);

// Before any class of the product, then the run's tables before anything reads the database, then the mailer.
require_once __DIR__ . '/OutboundOff.php';
require_once __DIR__ . '/IsolatedRun.php';

try {
    IsolatedRun::adopt();
    MailOff::engage();

    $container->alias('session', 'session.cli')
        ->alias('JSession', 'session.cli')
        ->alias(Session::class, 'session.cli')
        ->alias(\Joomla\Session\Session::class, 'session.cli')
        ->alias(SessionInterface::class, 'session.cli');

    $app = $container->get(AdministratorApplication::class);
    Factory::$application = $app;

    $user = $container->get(UserFactoryInterface::class)->loadUserById((int) getenv('ALFA_ADMIN_PAGE_USER'));
    $user->setParam('admin_language', (string) getenv('ALFA_ADMIN_PAGE_LANGUAGE'));
    $session = $app->getSession();
    $session->start();
    $session->set('registry', new Registry());
    $session->set('user', $user);
    $app->loadIdentity($user);

    if (($_GET['layout'] ?? '') === 'edit') {
        $app->setUserState(($_GET['option'] ?? '') . '.edit.' . ($_GET['view'] ?? '') . '.id', [(int) ($_GET['id'] ?? 0)]);
    }

    $app->execute();
} catch (\Throwable $e) {
    $GLOBALS['alfaAdminPage'] = $e::class . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
}
