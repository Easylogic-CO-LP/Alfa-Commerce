<?php

/**
 * PAY AGAIN: AN ORDER THAT STILL OWES MONEY IS PAID AT ITS OWN PAYMENT STEP, AND ONLY A GATEWAY THAT DECLARES IT OFFERS THAT.
 *
 * An order of the run's own whose payment failed, on a payment method of the run's own whose gateway is a stand-in that
 * declares it opens a new payment for an existing order (PaymentsPlugin::supportsPayAgain() answers true), is shown,
 * mailed and paid again as its buyer meets it: its confirmation page, its order e-mail and its Pay now link, each
 * request in a process of its own run through the site's own application, router, language filter and template (the
 * page process below), the visitor's session carried from one request to the next as a browser carries it. A second
 * stand-in gateway keeps PaymentsPlugin's default.
 *
 *   [PA1] ★ (changelog: Pay again; PaymentsPlugin::supportsPayAgain()) the order owes money and its payment failed; its
 *         gateway of record is the stand-in, which declares pay again, while a gateway that does not override
 *         supportsPayAgain() answers false; the order may be paid again (PayAgain::verdict() open).
 *   [PA2] ★ (changelog: Pay again) Pay now's link carries the order's payment token, which opens the order, and never
 *         the order's key, which does not.
 *   [PA3] ★ (changelog: Pay again) the order's confirmation page, opened by a visitor not logged in, answers 200 in the
 *         order's language and shows Pay now: its block, its button in that language, linking the page's own Pay now
 *         link, which carries the token and not the key.
 *   [PA4] ★ (changelog: Pay again) the order's e-mail to its customer, composed as the status e-mail composes it (the
 *         customer's send, with mail off nothing is sent), shows Pay now in the order's language linking the order's
 *         Pay now link. Send payment link with mail off answers mail_off for the order's address.
 *   [PA5] ★ (changelog: Pay again) Pay now followed by that visitor answers 303 to the payment step (the process page)
 *         in the order's language, and the session names the order as opened by its pay again address; no gateway is
 *         asked yet.
 *   [PA6] ★ (changelog: Pay again) the payment step, the session as the link left it, asks the order's gateway of
 *         record for the existing order, in the order's language, and sends the buyer on to the gateway's payment page;
 *         from the link to the payment page nothing is placed again: no order, order line or stock movement more, no
 *         order e-mail (task), the order's payments as they were, and every table holds the rows it held.
 *   [PA7] ★ (changelog: Pay again) made an account's order, Pay now followed by a visitor not logged in answers 303 to
 *         the login page with the notice that asks to log in, coming back to the link, the session naming no order;
 *         followed by the account's customer logged in, it answers 303 to the payment step and the session names the
 *         order.
 *   [PA8] ★ (changelog: Pay again) checked again before the payment provider is asked: the session [PA5] left, the
 *         order's gateway of record now one that does not declare pay again, the payment step answers 303 to the
 *         order's confirmation page with the reason, forgets the order, and asks no gateway.
 *   [PA9] ★ (changelog: PaymentsPlugin::supportsPayAgain()) on a gateway that does not override supportsPayAgain() the
 *         order may not be paid again (gateway): its confirmation page shows no Pay now, its e-mail carries none, Send
 *         payment link refuses, and the link followed answers 303 to the confirmation page with the reason, the session
 *         naming no order.
 *   [PA10] ★ (changelog: Pay again) the core Standard method, paid outside the shop, keeps PaymentsPlugin's
 *          supportsPayAgain().
 *   [PA11] ★ the shop showing its catalogue only, the order otherwise open to pay again (its gateway of record the
 *         stand-in that declares it): the order may not be paid again (catalogue_only); its confirmation page shows the
 *         order and no Pay now; its e-mail carries none; Send payment link refuses, staff's as well, with the sentence
 *         that names Online sales; and its link followed answers 403 (CartController refuses every storefront cart
 *         task), the session naming no order, no gateway asked.
 *   [X2]  ★ the run left nothing: every table holds the rows it held, counted on a second connection (harness
 *         BackgroundTables for the rows the shop writes on its own), no notification about the order is left, every
 *         inventory table reads as before the run's product was made, no delayed run the run owed is left, no shop row
 *         changed by the stand-ins and methods (ProcessSeam::untouched()), and no PHP warning or error in this process
 *         or in any page process.
 *
 * What it writes, all of it the run's own and removed on every way the run ends (its end, a failure, SIGTERM, SIGINT):
 * an order status (unpublished, nothing e-mailed, no stock operation), a product copied from the shop's first priced
 * product (harness OwnProduct, it moves no stock), one guest order of one line (test@easylogic.gr, placed without
 * stock) with its failed payment, and the order's own columns changed for an arm (its customer account, its gateway of
 * record) and put back. The two stand-in gateways, their #__extensions rows and the run's payment and shipping methods
 * live in this process's copies of those tables alone (harness ProcessSeam and OwnMethods), which every page process
 * adopts; the shop's own rows are never written. Online sales are set in the same copy: sell online for [PA1] to
 * [PA10], catalogue only for [PA11], whatever the shop chose. Mail is off in every process. The order's language is a published
 * language other than the site's default when the language filter is on, the default otherwise. The account of
 * [PA7] is the first active user of the site, only read.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/pay-again-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

const PA_MARK = '@@PAY-AGAIN@@';

/** The stand-in gateway that declares pay again: its plugin element. */
const PA_OPEN = 'pastubopen';

/** The stand-in gateway that keeps PaymentsPlugin's default: its plugin element. */
const PA_PLAIN = 'pastubplain';

/**
 * Declare the two stand-in gateways, once per process, after Joomla and Alfa's namespaces are loaded.
 *
 * @return void
 */
function pa_stubs(): void
{
    if (class_exists('PayAgainOpenStub', false)) {
        return;
    }

    /**
     * A gateway of the run's own that declares it opens a new payment for an existing order. Asked for its process view,
     * it records the order it was asked for and sends the buyer to an address of the run's own naming that order and the
     * request's language, as a gateway sends the buyer to the payment page it made for the new attempt.
     */
    final class PayAgainOpenStub extends \Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin
    {
        /** The run's mark, in the address of its payment page. */
        public static string $run = '';

        /** @var int[] The orders its process view was asked for. */
        public static array $asked = [];

        public function supportsPayAgain(): bool
        {
            return true;
        }

        public function onOrderProcessView($event): void
        {
            $orderId = $event->getOrder()->id();
            self::$asked[] = $orderId;
            $event->setRedirectUrl('https://pay.invalid/' . self::$run . '/order-' . $orderId . '/' . \Joomla\CMS\Factory::getApplication()->getLanguage()->getTag());
        }

        public function onOrderCompleteView($event): void
        {
        }

        public function onCartView($event): void
        {
        }

        public function onItemView($event): void
        {
        }
    }

    /** A gateway of the run's own that does not override supportsPayAgain(); it records the orders it was asked for. */
    final class PayAgainPlainStub extends \Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin
    {
        /** @var int[] The orders its process view was asked for. */
        public static array $asked = [];

        public function onOrderProcessView($event): void
        {
            self::$asked[] = $event->getOrder()->id();
        }

        public function onOrderCompleteView($event): void
        {
        }

        public function onCartView($event): void
        {
        }

        public function onItemView($event): void
        {
        }
    }
}

/**
 * An address on the site, as the page process takes it: below the site's root, its query kept.
 *
 * @param string $site The site's root address.
 * @param string $address A full address, or a path from the domain's root as a redirect gives it.
 *
 * @return string The address below the site's root.
 */
function pa_target(string $site, string $address): string
{
    $path = (string) parse_url($address, PHP_URL_PATH);
    $query = (string) parse_url($address, PHP_URL_QUERY);
    $basePath = rtrim((string) parse_url($site, PHP_URL_PATH), '/');

    if ($basePath !== '' && str_starts_with($path, $basePath)) {
        $path = substr($path, \strlen($basePath));
    }

    return ltrim($path, '/') . ($query !== '' ? '?' . $query : '');
}

// THE PAGE PROCESS: one storefront request, as index.php runs it, by a visitor (0) or a user logged in. It sets the
// request a web server hands PHP for a GET of the address below the site's root, adopts the parent's copies of the
// extensions and method tables (the stand-in gateways and the run's methods), registers the stand-ins, puts the
// session the browser carries from the request before back in place once the application has started it, runs the
// site's application whole, and prints after PA_MARK the status, the redirect's address, what it printed, its
// language, the session's order, the messages it queued, the orders each stand-in was asked for, the addresses and
// words it makes itself, and the PHP errors logged.
if (($argv[1] ?? '') === 'child') {
    [, , $site, $target, $viewer, $run, $orderId, $carried] = $argv + [null, null, '', '', '0', '', '0', ''];
    $parts = parse_url((string) $site) ?: [];
    $base = rtrim((string) ($parts['path'] ?? ''), '/');
    [$path, $query] = array_pad(explode('?', (string) $target, 2), 2, '');
    $cwd = (string) getcwd();

    $_SERVER['HTTP_HOST'] = (string) ($parts['host'] ?? 'localhost');
    $_SERVER['SERVER_NAME'] = (string) ($parts['host'] ?? 'localhost');
    $_SERVER['SERVER_PORT'] = ($parts['scheme'] ?? 'https') === 'https' ? '443' : '80';
    $_SERVER['HTTPS'] = ($parts['scheme'] ?? 'https') === 'https' ? 'on' : 'off';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $base . '/' . $target;
    $_SERVER['SCRIPT_NAME'] = $base . '/index.php';
    $_SERVER['SCRIPT_FILENAME'] = $cwd . '/index.php';
    $_SERVER['PHP_SELF'] = $base . '/' . $path;
    $_SERVER['QUERY_STRING'] = $query;
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['HTTP_USER_AGENT'] = 'pay-again-suite ' . $run;
    $_SERVER['HTTP_ACCEPT'] = 'text/html';
    parse_str($query, $_GET);
    $_POST = [];
    $_COOKIE = [];
    $_REQUEST = $_GET;

    \define('_JEXEC', 1);
    \define('JPATH_BASE', $cwd);
    require_once JPATH_BASE . '/includes/defines.php';
    require_once JPATH_BASE . '/includes/framework.php';
    require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
    require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
    CliSessionRow::watch();

    error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
    ini_set('display_errors', '0');
    $errorLog = JPATH_ROOT . '/tmp/pay-again-' . bin2hex(random_bytes(6)) . '.log';
    ini_set('log_errors', '1');
    ini_set('error_log', $errorLog);

    $container = \Joomla\CMS\Factory::getContainer();
    $container->alias('session', 'session.cli')
        ->alias('JSession', 'session.cli')
        ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
        ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
    $container->get('config')->set('live_site', (string) $site);
    $container->get('config')->set('mailonline', false);

    $app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
    \Joomla\CMS\Factory::$application = $app;
    $app->loadIdentity((int) $viewer > 0
        ? $container->get(\Joomla\CMS\User\UserFactoryInterface::class)->loadUserById((int) $viewer)
        : new \Joomla\CMS\User\User(0));
    $app->createExtensionNamespaceMap();
    $app->set('mailonline', false);

    // The parent's copies, with every write it made in them: the stand-ins' #__extensions rows and the run's methods.
    $db = $container->get('DatabaseDriver');
    ProcessSeam::adopt($db);

    pa_stubs();
    \PayAgainOpenStub::$run = (string) $run;

    foreach ([PA_OPEN => \PayAgainOpenStub::class, PA_PLAIN => \PayAgainPlainStub::class] as $element => $class) {
        $stub = new $class(['name' => $element, 'type' => 'alfa-payments', 'params' => '{}']);
        $stub->setApplication($app);
        \Joomla\CMS\Extension\ExtensionHelper::$extensions[\Joomla\CMS\Extension\PluginInterface::class][$element . ':alfa-payments'] = $stub;
    }

    // The session the browser carries from the request before: set first thing once the application has started,
    // before the address is routed, as a session read from its cookie would be.
    $carry = json_decode((string) base64_decode((string) $carried), true);

    if (\is_array($carry) && $carry !== []) {
        $app->getDispatcher()->addListener('onAfterInitialise', static function () use ($app, $carry): void {
            foreach ($carry as $key => $value) {
                $app->setUserState((string) $key, $value);
            }
        }, \Joomla\Event\Priority::MAX);
    }

    $level = ob_get_level();
    ob_start();

    register_shutdown_function(static function () use ($app, $db, $level, $errorLog, $orderId): void {
        $buffered = '';

        while (ob_get_level() > $level) {
            $buffered = (string) ob_get_clean() . $buffered;
        }

        $headers = [];

        foreach ($app->getHeaders() as $header) {
            $headers[strtolower((string) $header['name'])] = (string) $header['value'];
        }

        // What this process makes of the order in its own language: Pay now's link, the addresses of the payment step,
        // the login page and the order's confirmation page, and the words its pages say.
        $made = [];

        try {
            $order = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__alfa_orders') . ' WHERE ' . $db->quoteName('id') . ' = ' . (int) $orderId)->loadObject();
            $made = [
                'payLink' => \is_object($order) ? \Alfa\Component\Alfa\Site\Service\Order\PayAgain::link(order: $order) : '',
                'processAt' => \Joomla\CMS\Router\Route::_('index.php?option=com_alfa&view=cart&layout=default_order_process', false),
                'loginAt' => \Joomla\CMS\Router\Route::_('index.php?option=com_users&view=login', false),
                'completedAt' => \is_object($order) ? \Joomla\CMS\Router\Route::_('index.php?option=com_alfa&view=cart&layout=default_order_completed&id=' . (int) $orderId . '&key=' . rawurlencode((string) $order->secure_key), false) : '',
                'button' => \Joomla\CMS\Language\Text::_('COM_ALFA_PAY_AGAIN_BUTTON'),
                'login' => \Joomla\CMS\Language\Text::_('COM_ALFA_PAY_AGAIN_LOGIN_REQUIRED'),
                'gateway' => \Alfa\Component\Alfa\Site\Service\Order\PayAgain::sentence(\Alfa\Component\Alfa\Site\Service\Order\PayAgain::GATEWAY),
            ];
        } catch (\Throwable $e) {
            $made = ['error' => $e::class . ': ' . \Alfa\Component\Alfa\Administrator\Helper\ErrorText::of($e)];
        }

        $logged = is_file($errorLog) ? (string) file_get_contents($errorLog) : '';
        is_file($errorLog) && unlink($errorLog);
        $error = error_get_last();

        echo "\n" . PA_MARK . json_encode([
            'status' => (int) ($headers['status'] ?? 200),
            'location' => (string) ($headers['location'] ?? ''),
            'buffered' => base64_encode($buffered),
            'language' => (string) $app->getLanguage()->getTag(),
            'session' => [
                'id' => (int) $app->getUserState(\Alfa\Component\Alfa\Site\Service\Checkout\SessionOrder::ID),
                'origin' => (string) $app->getUserState(\Alfa\Component\Alfa\Site\Service\Checkout\SessionOrder::ORIGIN),
            ],
            'messages' => array_values(array_map(static fn ($message): string => (string) ($message['message'] ?? ''), $app->getMessageQueue())),
            'asked' => ['open' => \PayAgainOpenStub::$asked, 'plain' => \PayAgainPlainStub::$asked],
            'made' => $made,
            // What this request queued about the order: the queue is this process's copy (ProcessSeam), which its parent
            // never reads, and held no task of the order when the request began.
            'queued' => (int) $db->setQuery(
                'SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_tasks') . " WHERE subject_type = 'order' AND subject_id = " . (int) $orderId,
            )->loadResult(),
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
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

if (!is_file(JPATH_BASE . '/includes/defines.php')) {
    fwrite(STDERR, "Run from the site's root.\n");
    exit(2);
}

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\PaymentToken;
use Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Cart\OperatorPaymentPolicy;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderMailActions;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Service\Checkout\SessionOrder;
use Alfa\Component\Alfa\Site\Service\Order\PayAgain;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnMethods.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OrderNotifications.php';
CliSessionRow::watch();

// This process's own PHP warnings and errors, kept for [X2]; PHP still handles each as it would.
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

$app = $container->get(SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
$app->loadDocument();
$app->loadIdentity(new User(0));
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($conf->get('dbtype'), [
    'host' => $conf->get('host'), 'user' => $conf->get('user'), 'password' => $conf->get('password'),
    'database' => $conf->get('db'), 'prefix' => $p,
]);
$live = rtrim(trim((string) $conf->get('live_site')), '/');
$site = $live !== '' ? $live : 'https://alfa.demosites.gr';
$run = bin2hex(random_bytes(4));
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
 * One storefront request in a process of its own (the page process above), a redirect the router or the language
 * filter answers with 301 followed as a browser follows it, up to three times.
 *
 * @param string $site The site's root address.
 * @param string $target The address below the site's root.
 * @param int $viewer The user logged in, 0 for a visitor not logged in.
 * @param string $run The run's mark.
 * @param int $orderId The run's order.
 * @param array<string, mixed> $carry The session's values the browser carries from the request before.
 * @param list<string> $problems The PHP errors each process logged, added to.
 *
 * @return array|null The answer of the last request, its body what the process printed before its report and what
 *                    its buffer held; null when a process did not answer.
 */
function pa_page(string $site, string $target, int $viewer, string $run, int $orderId, array $carry, array &$problems): ?array
{
    for ($hop = 0; $hop < 4; $hop++) {
        $process = proc_open(
            [PHP_BINARY, __FILE__, 'child', $site, $target, (string) $viewer, $run, (string) $orderId, base64_encode((string) json_encode($carry))],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            JPATH_ROOT,
        );

        if (!\is_resource($process)) {
            $problems[] = 'a page process could not be started';

            return null;
        }

        fclose($pipes[0]);
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        $at = strrpos($output, PA_MARK);
        $answer = $at === false ? null : json_decode(trim(substr($output, $at + \strlen(PA_MARK))), true);

        if (!\is_array($answer)) {
            echo '  note a page process did not answer: ', ErrorText::of(trim(substr($output, 0, 1500))), "\n";
            $problems[] = 'a page process did not answer';

            return null;
        }

        $answer['body'] = substr($output, 0, $at) . base64_decode((string) $answer['buffered']);

        foreach (array_filter([(string) $answer['fatal'], trim((string) $answer['log'])]) as $logged) {
            $problems[] = ErrorText::of($logged);
        }

        $location = (string) $answer['location'];
        $onSite = $location !== '' && (parse_url($location, PHP_URL_HOST) ?? parse_url($site, PHP_URL_HOST)) === parse_url($site, PHP_URL_HOST);

        if ((int) $answer['status'] !== 301 || !$onSite) {
            return $answer;
        }

        $target = pa_target($site, $location);
    }

    return $answer;
}

/**
 * Pay now on a page: the address its button links and the button's words, null when the page has no Pay now.
 *
 * @param string $body The page.
 *
 * @return array{href: string, text: string}|null
 */
function pa_pay_now(string $body): ?array
{
    if (!preg_match('~<div class="order-pay-again"[^>]*>(.*?)</div>~s', $body, $block)) {
        return null;
    }

    preg_match('~<a\s[^>]*href="([^"]*)"[^>]*>(.*?)</a>~s', $block[1], $button);

    return [
        'href' => html_entity_decode($button[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        'text' => trim(html_entity_decode(strip_tags($button[2] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
    ];
}

echo "Pay again: an order that owes money is paid at its own payment step, through a gateway that declares it\n", str_repeat('=', 70), "\n";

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

/** The tables whose row count moved between two censuses, but those the shop writes on its own. */
$moved = static function (array $from, array $to) use ($p): array {
    $out = [];

    foreach ($from as $table => $count) {
        if (($to[$table] ?? null) !== $count && !BackgroundTables::owns(table: $table, prefix: $p)) {
            $out[$table] = [$count, $to[$table] ?? null];
        }
    }

    return $out;
};

$before = $census();
$attentionBefore = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key = 'alfa.tasks.attention'")->loadResult() > 0;

/** The language tables of a record kind: <table>_<language> holding its key. */
$languageTables = static function (string $table, string $key) use ($db): array {
    return array_values(array_filter($db->setQuery("SHOW TABLES LIKE '" . $db->getPrefix() . str_replace('_', '\\_', $table) . "\\_%'")->loadColumn() ?: [], static function (string $one) use ($db, $key): bool {
        if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $one)) {
            return false;
        }

        return \in_array($key, $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($one))->loadColumn() ?: [], true);
    }));
};
$statusTexts = $languageTables('alfa_orders_statuses', 'id_orderstatus');
$owned = ['orders' => [], 'statuses' => []];
$torn = false;

// The run's rows, whatever ends it: the order and what hangs off it (notifications first, the order last), its
// product, its status, the delayed runs its writes owed. The copies of the seam go with the connection.
$teardown = static function () use (&$torn, &$owned, $db, $p, $attentionBefore, $statusTexts): void {
    if ($torn) {
        return;
    }

    $torn = true;

    try {
        $orders = array_values(array_filter(array_map('intval', $owned['orders'])));

        if ($orders !== []) {
            $list = implode(',', $orders);
            OrderNotifications::forget(db: $db, orderIds: $orders);
            $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key IN (" . implode(',', array_map(static fn (int $id): string => $db->quote('order:' . $id), $orders)) . ')')->execute();

            foreach (['alfa_order_items', 'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_activity_log', 'alfa_order_cart_rule'] as $table) {
                $db->setQuery("DELETE FROM `{$p}{$table}` WHERE id_order IN ({$list})")->execute();
            }


            if (!$attentionBefore) {
                $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key = 'alfa.tasks.attention'")->execute();
            }

            if ((string) $db->setQuery("SHOW TABLES LIKE '{$p}alfa_outbound_deliveries'")->loadResult() !== '') {
                $db->setQuery("DELETE FROM `{$p}alfa_outbound_deliveries` WHERE topic LIKE 'order.%' AND subject_id IN ({$list})")->execute();
            }

            $addresses = array_values(array_filter(array_map('intval', $db->setQuery(
                "SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id IN ({$list}) UNION SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id IN ({$list})",
            )->loadColumn() ?: [])));
            $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id IN ({$list})")->execute();

            if ($addresses !== []) {
                $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id IN (" . implode(',', $addresses) . ')')->execute();
            }
        }

        // The run's product, after the order that named it.
        OwnProduct::cleanup(db: $db);

        foreach (array_map('intval', $owned['statuses']) as $status) {
            foreach ($statusTexts as $table) {
                $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_orderstatus = {$status}")->execute();
            }

            $db->setQuery("DELETE FROM `{$p}alfa_orderstatus_recipients` WHERE id_orderstatus = {$status}")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_orders_statuses` WHERE id = {$status}")->execute();
        }
    } catch (Throwable $e) {
        echo '  note the run\'s rows could not all be removed: ', ErrorText::of($e), "\n";
    }

    unset(ExtensionHelper::$extensions[PluginInterface::class][PA_OPEN . ':alfa-payments'], ExtensionHelper::$extensions[PluginInterface::class][PA_PLAIN . ':alfa-payments']);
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

$problems = [];

try {
    // THE STAND-INS: installed and enabled for this process and its page processes only. Alfa boots a payment plugin
    // only when Joomla lists it as enabled; the rows are in this process's copy of #__extensions, which each page
    // process adopts, and Joomla's plugin list and the payment policy's memo are read again from the copy.
    ProcessSeam::engage($db, 'extensions');

    foreach ([PA_OPEN, PA_PLAIN] as $element) {
        ProcessSeam::insert('extensions', [
            'package_id' => 0, 'name' => $element, 'type' => 'plugin', 'element' => $element, 'folder' => 'alfa-payments',
            'client_id' => 0, 'enabled' => 1, 'access' => 1, 'protected' => 0, 'locked' => 0,
            'manifest_cache' => json_encode(['name' => $element, 'type' => 'plugin', 'version' => '1.0.0']),
            'params' => '{}', 'custom_data' => '', 'ordering' => 0, 'state' => 0,
        ]);
    }

    (new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
    OperatorPaymentPolicy::forget();

    // Online sales, in this process's copy of the component's Options, which every page process adopts: sell online
    // until [PA11], whatever the shop chose. This process reads the Options again from the copy.
    $shopOptions = (string) $db->setQuery("SELECT params FROM `{$p}extensions` WHERE type = 'component' AND element = 'com_alfa'")->loadResult();
    $sellOnline = static function (bool $online) use ($shopOptions): void {
        $options = json_decode($shopOptions) ?: new stdClass();
        $options->catalogue_only = $online ? 0 : 1;
        ProcessSeam::update('extensions', ['params' => json_encode($options)], ['type' => 'component', 'element' => 'com_alfa']);
        (new ReflectionProperty(ComponentHelper::class, 'components'))->setValue(null, []);
    };
    $sellOnline(true);
    pa_stubs();
    PayAgainOpenStub::$run = $run;
    $gateways = [];

    foreach ([PA_OPEN => PayAgainOpenStub::class, PA_PLAIN => PayAgainPlainStub::class] as $element => $class) {
        $gateways[$element] = new $class(['name' => $element, 'type' => 'alfa-payments', 'params' => '{}']);
        $gateways[$element]->setApplication($app);
        ExtensionHelper::$extensions[PluginInterface::class][$element . ':alfa-payments'] = $gateways[$element];
    }

    // The run's payment method, on the stand-in that declares pay again, and a shipping method, in this process's
    // copies; every shop method is unpublished there alone.
    [$methodId] = OwnMethods::engage($db,
        payment: ['type' => PA_OPEN, 'name' => 'Pay again ' . $run, 'params' => []],
        shipment: ['type' => 'standard', 'name' => 'Pay again ' . $run, 'params' => []]);

    // An order status of the run's own that does nothing: unpublished, no role, nothing e-mailed, no document, no stock
    // operation, no staff told; named in every language table.
    $quiet = (object) ['color' => '#ffffff', 'bg_color' => '#654321', 'stock_operation' => 0, 'is_initial' => 0, 'is_cancelled' => 0, 'is_completed' => 0,
        'is_customer_cancel' => 0, 'customer_can_cancel' => 0, 'notify_customer' => 0, 'email_layout_customer' => 'emails.order.default',
        'email_layout_admin' => 'emails.order.default', 'issues_doc_rules' => '[]', 'issues_delivery_note' => 0, 'attach_document_pdf' => 0, 'requires_paid' => 0,
        'allow_unpaid_exception' => 0, 'grants_downloads' => 0, 'documents_require_paid' => 0, 'state' => 0, 'created_by' => 0, 'modified' => gmdate('Y-m-d H:i:s'),
        'modified_by' => 0, 'ordering' => 0];
    $db->insertObject('#__alfa_orders_statuses', $quiet, 'id');
    $owned['statuses'][] = $statusId = (int) $quiet->id;

    foreach ($statusTexts as $table) {
        $db->setQuery('INSERT INTO ' . $db->quoteName($table) . ' (id_orderstatus, name, name_customer) VALUES (' . $statusId . ', ' . $db->quote('Pay again ' . $run) . ', ' . $db->quote('Pay again ' . $run) . ')')->execute();
    }

    // The order's language: another published language than the site's default, which the language filter serves.
    $defaultTag = (string) MultilingualHelper::getDefaultLanguageCode();
    $languages = $db->setQuery("SELECT lang_id, lang_code FROM `{$p}languages` WHERE published = 1 ORDER BY ordering, lang_id")->loadAssocList('lang_code', 'lang_id') ?: [];
    $others = PluginHelper::isEnabled('system', 'languagefilter')
        ? array_values(array_filter(array_diff(array_keys($languages), [$defaultTag]), static fn (string $tag): bool => is_dir(JPATH_SITE . '/language/' . $tag)))
        : [];
    $orderTag = $others[0] ?? $defaultTag;

    if ($others === []) {
        echo "  note the site serves one language: the order's language is the site's default\n";
    }

    // The line's product: a copy of the shop's first published, priced product that tracks no stock (OwnProduct).
    $shopProduct = (int) $db->setQuery(
        "SELECT i.id FROM `{$p}alfa_items` i WHERE i.state = 1 AND EXISTS (SELECT 1 FROM `{$p}alfa_items_prices` pr WHERE pr.item_id = i.id) ORDER BY i.id",
        0,
        1,
    )->loadResult();
    $product = $shopProduct > 0 ? OwnProduct::copyOf(db: $db, shopItemId: $shopProduct, tag: $run) : 0;
    $customerId = (int) $db->setQuery("SELECT id FROM `{$p}users` WHERE block = 0 AND activation IN ('', '0') ORDER BY id", 0, 1)->loadResult();

    if ($product <= 0) {
        check('[PA0] fixtures: the shop has a published, priced product to copy', $shopProduct, 'a product');

        throw new RuntimeException('no product to copy');
    }

    // The order of the run's own: a guest's, one line of 25 owed, placed without stock, on the run's method.
    $made = OrderCreator::create(draft: [
        'id_payment_method' => $methodId,
        'payment_method_type' => PA_OPEN,
        'payment_method_name' => 'Pay again ' . $run,
        'id_user' => 0,
        'customer_is_guest' => 1,
        'customer_name' => 'Pay again ' . $run,
        'customer_email' => 'test@easylogic.gr',
        'id_currency' => (int) Currency::getDefault()->getId(),
        'conversion_rate' => 1.0,
        'id_order_status' => $statusId,
        'id_language' => (int) ($languages[$orderTag] ?? 0),
        'source' => 'admin',
        'created_by' => 0,
        'actor_name' => 'pay again suite ' . $run,
        'deduct_stock' => false,
        'lines' => [['id_item' => $product, 'quantity' => 1, 'total_price_tax_excl' => 25.0, 'total_price_tax_incl' => 25.0]],
    ]);
    $owned['orders'][] = $orderId = (int) $made->orderId;

    // Its payment, failed at the gateway.
    $failedId = (int) PaymentLedger::create([
        'id_order' => $orderId, 'payment_type' => PaymentLedger::TYPE_PAYMENT, 'transaction_status' => PaymentLedger::STATUS_FAILED,
        'amount' => 25.0, 'id_payment_method' => $methodId, 'transaction_id' => 'PA-' . $run,
    ]);

    /** The order's row as stored. */
    $row = static fn (): ?object => $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadObject() ?: null;
    $order = $row();
    $key = (string) ($order->secure_key ?? '');
    $token = $key !== '' ? PaymentToken::for($orderId, $key) : '';
    check('[PA0] fixtures: the run\'s order with its key, in its language, and its failed payment', [
        $orderId > 0, \strlen($key) >= 32, (int) ($order->id_language ?? -1), $failedId > 0,
    ], [true, true, (int) ($languages[$orderTag] ?? 0), true]);

    // [PA1]
    echo "\nthe order and its gateway\n";
    check('[PA1] ★ (changelog: Pay again; PaymentsPlugin::supportsPayAgain()) the order owes money, its payment failed, its gateway of record is the stand-in that declares pay again, a gateway that does not override supportsPayAgain() answers false, and the order may be paid again', [
        PaymentLedger::amountToCollect($order) > 0,
        (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} AND transaction_status = " . $db->quote(PaymentLedger::STATUS_FAILED))->loadResult(),
        (string) $order->payment_method_type,
        $gateways[PA_OPEN]->supportsPayAgain(),
        $gateways[PA_PLAIN]->supportsPayAgain(),
        (new ReflectionMethod(PayAgainPlainStub::class, 'supportsPayAgain'))->getDeclaringClass()->getName(),
        PayAgain::verdict(orderId: $orderId),
    ], [true, 1, PA_OPEN, true, false, PaymentsPlugin::class, PayAgain::OPEN]);

    // [PA2]
    $link = PayAgain::link(order: $order);
    check('[PA2] ★ (changelog: Pay again) Pay now\'s link carries the order\'s payment token, which opens the order, and never its key, which does not', [
        $link !== '', str_contains($link, $token), str_contains($link, $key), (int) (PayAgain::orderFromLink(orderId: $orderId, token: $token)?->id ?? 0),
        PayAgain::orderFromLink(orderId: $orderId, token: $key),
    ], [true, true, false, $orderId, null]);

    // [PA4] The customer's status e-mail as EmailService composes it for the customer's send, with the shop's default
    // texts for the layout: the order, its status and the layout's context are EmailService's own (its private steps,
    // reached by reflection), so nothing is sent and no task is written.
    echo "\nthe order's e-mail\n";
    $service = new ReflectionClass(EmailService::class);
    $call = static fn (string $name, mixed ...$args): mixed => $service->getMethod($name)->invoke(null, ...$args);
    $composed = static function () use ($call, $orderId, $statusId, $orderTag): array {
        $loaded = $call('loadOrder', $orderId);
        $status = $call('loadStatusForLanguage', $statusId, $orderTag);

        if (!\is_object($loaded) || !\is_object($status)) {
            return ['payUrl' => null, 'html' => ''];
        }

        $layout = (string) ($status->email_layout_customer ?? '') ?: 'emails.order.default';
        $context = $call('buildLayoutContext', $loaded, $status, 'customer', $orderTag, true);
        $html = $call('renderEmailHtml', EmailService::defaultsForLanguage(layoutId: $layout, langTag: $orderTag), $call('buildTokens', $loaded, $status, $orderTag), $layout, $context);

        return ['payUrl' => $context['payUrl'] ?? null, 'html' => (string) $html];
    };

    // Pay now's words in the order's language, read by a language of their own: the order's, else the site's.
    $wordIn = static function (string $tag) use ($container): string {
        $language = $container->get(LanguageFactoryInterface::class)->createLanguage($tag, false);
        $language->load('com_alfa', JPATH_ADMINISTRATOR, $tag);

        return $language->_('COM_ALFA_ORDEREMAIL_PAY_NOW');
    };
    $payWord = $wordIn($orderTag);
    $payWord = $payWord !== 'COM_ALFA_ORDEREMAIL_PAY_NOW' ? $payWord : $wordIn($app->getLanguage()->getTag());
    $mail = $composed();
    check('[PA4] ★ (changelog: Pay again) the order\'s e-mail to its customer shows Pay now in the order\'s language, linking the order\'s Pay now link', [
        $mail['payUrl'] === $link,
        str_contains($mail['html'], 'href="' . htmlspecialchars($link, ENT_COMPAT, 'UTF-8') . '"'),
        str_contains($mail['html'], '>' . htmlspecialchars($payWord, ENT_COMPAT, 'UTF-8') . '</a>'),
    ], [true, true, true]);
    $sent = EmailService::sendPaymentLink(orderId: $orderId);
    check('[PA4] Send payment link with mail off: the order may be paid again, nothing is sent, the answer names the order\'s address', [
        $sent['outcome'] ?? null, $sent['recipient'] ?? null,
    ], [EmailService::OUTCOME_MAIL_OFF, 'test@easylogic.gr']);

    // [PA3]
    echo "\nthe order's confirmation page\n";
    $completedAddress = 'index.php?option=com_alfa&view=cart&layout=default_order_completed&id=' . $orderId . '&key=' . rawurlencode($key) . '&lang=' . $orderTag;
    $page = pa_page($site, $completedAddress, 0, $run, $orderId, [], $problems);
    $shown = pa_pay_now((string) ($page['body'] ?? ''));
    $pageLink = (string) ($page['made']['payLink'] ?? '');
    check('[PA3] ★ (changelog: Pay again) the order\'s confirmation page, a visitor not logged in, answers 200 in the order\'s language and shows Pay now, its button in that language linking the page\'s Pay now link, with the token and without the key', [
        $page['status'] ?? null, $page['language'] ?? null, $shown !== null, ($shown['href'] ?? null) === $pageLink && $pageLink !== '',
        ($shown['text'] ?? null) === trim(html_entity_decode((string) ($page['made']['button'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
        str_contains($pageLink, $token), str_contains($pageLink, $key),
    ], [200, $orderTag, true, true, true, true, false]);

    // [PA5] and [PA6]: the link the page shows, followed by the same visitor, then the payment step it leads to.
    echo "\nPay now followed\n";
    $payTarget = pa_target($site, $pageLink);
    $has = static fn (string $table): bool => (string) $oracle->setQuery("SHOW TABLES LIKE '{$p}{$table}'")->loadResult() !== '';
    $counts = static function () use ($oracle, $p, $orderId, $has): array {
        $one = static fn (string $sql): int => (int) $oracle->setQuery($sql)->loadResult();

        return [
            'orders' => $one("SELECT COUNT(*) FROM `{$p}alfa_orders`"),
            'order lines' => $one("SELECT COUNT(*) FROM `{$p}alfa_order_items`"),
            'stock movements' => $has('alfa_inventory_movements') ? $one("SELECT COUNT(*) FROM `{$p}alfa_inventory_movements`") : 0,
            'the order\'s payments' => $one("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId}"),
            // None may reach the shop's queue: each process's queue is its own copy (ProcessSeam).
            'the order\'s tasks in the shop\'s queue' => $one("SELECT COUNT(*) FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = {$orderId}"),
        ];
    };
    $countsBefore = $counts();
    $censusBefore = $census();
    $paid = pa_page($site, $payTarget, 0, $run, $orderId, [], $problems);
    $processAt = (string) ($paid['made']['processAt'] ?? '');
    check('[PA5] ★ (changelog: Pay again) Pay now followed answers 303 to the payment step in the order\'s language, the session names the order opened by its pay again address, and no gateway is asked yet', [
        $paid['status'] ?? null, $processAt !== '' && str_ends_with((string) ($paid['location'] ?? ''), $processAt), $paid['language'] ?? null,
        $paid['session'] ?? null, $paid['asked'] ?? null,
    ], [303, true, $orderTag, ['id' => $orderId, 'origin' => $orderId . ':' . SessionOrder::PAY_AGAIN], ['open' => [], 'plain' => []]]);

    $carried = [SessionOrder::ID => (int) ($paid['session']['id'] ?? 0), SessionOrder::ORIGIN => (string) ($paid['session']['origin'] ?? '')];
    $step = pa_page($site, pa_target($site, (string) ($paid['location'] ?? '')), 0, $run, $orderId, $carried, $problems);
    check('[PA6] ★ (changelog: Pay again) the payment step asks the order\'s gateway of record for the existing order, in the order\'s language, and sends the buyer on to its payment page', [
        $step['status'] ?? null, $step['location'] ?? null, $step['language'] ?? null, $step['asked'] ?? null,
    ], [303, 'https://pay.invalid/' . $run . '/order-' . $orderId . '/' . $orderTag, $orderTag, ['open' => [$orderId], 'plain' => []]]);
    check('[PA6] ★ (changelog: Pay again) from the link to the payment page nothing is placed again: no order, order line or stock movement more, no order e-mail, the order\'s payments as they were', $counts(), $countsBefore);
    check('[PA6] and neither page queued any work about the order (an e-mail, a stock single), as each request answers of its own queue', [$paid['queued'] ?? null, $step['queued'] ?? null], [0, 0]);
    check('[PA6] and every table holds the rows it held (second connection; the shop\'s own background tables aside)', $moved($censusBefore, $census()), []);

    // [PA7]
    echo "\nan account's order\n";

    if ($customerId <= 0) {
        echo "  note [PA7] the site has no active user: the account's order is not judged\n";
    } else {
        $db->setQuery("UPDATE `{$p}alfa_orders` SET id_user = {$customerId}, customer_is_guest = 0 WHERE id = {$orderId}")->execute();

        try {
            $refused = pa_page($site, $payTarget, 0, $run, $orderId, [], $problems);
            $loginAt = (string) ($refused['made']['loginAt'] ?? '');
            $location = (string) ($refused['location'] ?? '');
            parse_str((string) parse_url($location, PHP_URL_QUERY), $loginQuery);
            $back = (string) base64_decode(strtr((string) ($loginQuery['return'] ?? ''), ' ', '+'));
            check('[PA7] ★ (changelog: Pay again) Pay now of an account\'s order, followed by a visitor not logged in, answers 303 to the login page with the notice that asks to log in, coming back to the link; the session names no order and no gateway is asked', [
                $refused['status'] ?? null, $loginAt !== '' && parse_url($location, PHP_URL_PATH) === parse_url($loginAt, PHP_URL_PATH),
                $back !== '' && str_ends_with($back, $payTarget), \in_array((string) ($refused['made']['login'] ?? ''), (array) ($refused['messages'] ?? []), true),
                $refused['session']['id'] ?? null, $refused['asked'] ?? null,
            ], [303, true, true, true, 0, ['open' => [], 'plain' => []]]);

            $own = pa_page($site, $payTarget, $customerId, $run, $orderId, [], $problems);
            check('[PA7] ★ (changelog: Pay again) followed by the account\'s customer logged in, it answers 303 to the payment step and the session names the order', [
                $own['status'] ?? null, str_ends_with((string) ($own['location'] ?? ''), (string) ($own['made']['processAt'] ?? "\0")), $own['session'] ?? null,
            ], [303, true, ['id' => $orderId, 'origin' => $orderId . ':' . SessionOrder::PAY_AGAIN]]);
        } finally {
            $db->setQuery("UPDATE `{$p}alfa_orders` SET id_user = 0, customer_is_guest = 1 WHERE id = {$orderId}")->execute();
        }
    }

    // [PA8] and [PA9]: the order's gateway of record now the stand-in that keeps PaymentsPlugin's default.
    echo "\na gateway that does not declare pay again\n";
    $db->setQuery("UPDATE `{$p}alfa_orders` SET payment_method_type = " . $db->quote(PA_PLAIN) . " WHERE id = {$orderId}")->execute();
    $again = pa_page($site, pa_target($site, (string) ($paid['location'] ?? '')), 0, $run, $orderId, $carried, $problems);
    $completedAt = (string) ($again['made']['completedAt'] ?? '');
    check('[PA8] ★ (changelog: Pay again) checked again before the provider is asked: the payment step, the session the link left, answers 303 to the order\'s confirmation page with the reason, forgets the order and asks no gateway', [
        $again['status'] ?? null, $completedAt !== '' && str_ends_with((string) ($again['location'] ?? ''), $completedAt),
        \in_array((string) ($again['made']['gateway'] ?? ''), (array) ($again['messages'] ?? []), true), $again['session']['id'] ?? null, $again['asked'] ?? null,
    ], [303, true, true, 0, ['open' => [], 'plain' => []]]);

    $plainMail = $composed();
    $thrown = '';

    try {
        EmailService::sendPaymentLink(orderId: $orderId);
    } catch (RuntimeException $e) {
        $thrown = $e->getMessage();
    }

    $plainPage = pa_page($site, $completedAddress, 0, $run, $orderId, [], $problems);
    $plainPaid = pa_page($site, $payTarget, 0, $run, $orderId, [], $problems);
    check('[PA9] ★ (changelog: PaymentsPlugin::supportsPayAgain()) on a gateway that does not override supportsPayAgain() the order may not be paid again (gateway); its e-mail carries no Pay now and Send payment link refuses', [
        PayAgain::verdict(orderId: $orderId), $plainMail['payUrl'], $plainMail['html'] !== '' && !str_contains($plainMail['html'], $token),
        str_contains($thrown, '(' . PayAgain::GATEWAY . ')'),
    ], [PayAgain::GATEWAY, '', true, true]);
    check('[PA9] ★ (changelog: PaymentsPlugin::supportsPayAgain()) its confirmation page shows the order and no Pay now', [
        $plainPage['status'] ?? null, str_contains((string) ($plainPage['body'] ?? ''), 'order-facts'), pa_pay_now((string) ($plainPage['body'] ?? '')),
    ], [200, true, null]);
    check('[PA9] ★ (changelog: PaymentsPlugin::supportsPayAgain()) its link followed answers 303 to the order\'s confirmation page with the reason, the session naming no order, no gateway asked', [
        $plainPaid['status'] ?? null, $completedAt !== '' && str_ends_with((string) ($plainPaid['location'] ?? ''), $completedAt),
        \in_array((string) ($plainPaid['made']['gateway'] ?? ''), (array) ($plainPaid['messages'] ?? []), true), $plainPaid['session']['id'] ?? null, $plainPaid['asked'] ?? null,
    ], [303, true, true, 0, ['open' => [], 'plain' => []]]);

    // [PA10]
    $standard = 'Alfa\\Plugin\\AlfaPayments\\Standard\\Extension\\Standard';

    if (class_exists($standard)) {
        check('[PA10] ★ (changelog: Pay again) the core Standard method keeps PaymentsPlugin\'s supportsPayAgain(), so its orders are never offered Pay now',
            (new ReflectionMethod($standard, 'supportsPayAgain'))->getDeclaringClass()->getName(), PaymentsPlugin::class);
    } else {
        echo "  note [PA10] the Standard payment plugin is not installed on this site\n";
    }

    // [PA11] The shop showing its catalogue only, the order otherwise open to pay again: its gateway of record the
    // stand-in that declares it again.
    echo "\nthe shop shows its catalogue only\n";
    $db->setQuery("UPDATE `{$p}alfa_orders` SET payment_method_type = " . $db->quote(PA_OPEN) . " WHERE id = {$orderId}")->execute();
    $sellOnline(false);
    check('[PA11] fixtures: the shop shows its catalogue only in this process and its page processes', ShopMode::sellsOnline(), false);

    $catalogueMail = $composed();
    $thrown = '';
    $staffRefused = '';

    try {
        EmailService::sendPaymentLink(orderId: $orderId);
    } catch (RuntimeException $e) {
        $thrown = $e->getMessage();
    }

    try {
        OrderMailActions::sendPaymentLink(orderId: $orderId, actor: new User(0));
    } catch (RefusedException $e) {
        $staffRefused = $e->getMessage();
    }

    $cataloguePage = pa_page($site, $completedAddress, 0, $run, $orderId, [], $problems);
    $cataloguePaid = pa_page($site, $payTarget, 0, $run, $orderId, [], $problems);
    check('[PA11] ★ the order may not be paid again while the shop shows its catalogue only; its e-mail carries no Pay now; Send payment link refuses, staff\'s with the sentence that names Online sales', [
        PayAgain::verdict(orderId: $orderId), $catalogueMail['payUrl'], $catalogueMail['html'] !== '' && !str_contains($catalogueMail['html'], $token),
        str_contains($thrown, '(' . PayAgain::CATALOGUE_ONLY . ')'), $staffRefused,
    ], [PayAgain::CATALOGUE_ONLY, '', true, true, $app->getLanguage()->_('COM_ALFA_ORDER_PAYMENT_LINK_REFUSED_CATALOGUE_ONLY')]);
    check('[PA11] ★ its confirmation page shows the order and no Pay now', [
        $cataloguePage['status'] ?? null, str_contains((string) ($cataloguePage['body'] ?? ''), 'order-facts'), pa_pay_now((string) ($cataloguePage['body'] ?? '')),
    ], [200, true, null]);
    check('[PA11] ★ its link followed answers 403, every storefront cart task refused, the session naming no order, no gateway asked', [
        $cataloguePaid['status'] ?? null, $cataloguePaid['session']['id'] ?? null, $cataloguePaid['asked'] ?? null,
    ], [403, 0, ['open' => [], 'plain' => []]]);
    $sellOnline(true);
} catch (Throwable $e) {
    check('[run] the run went through', $e::class . ': ' . ErrorText::of($e) . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
} finally {
    $teardown();
}

// [X2]
echo "\nnothing of the run is left\n";
$after = $census();
$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [X2] {$busy}\n";
}

check('[X2] ★ every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved($before, $after), []);
check('[X2] ★ no notification about the run\'s order is left', OrderNotifications::left(db: $db, orderIds: array_values(array_filter(array_map('intval', [$orderId ?? 0])))), 0);
check('[X2] ★ every inventory table reads as it did before the run\'s product was made', OwnProduct::asFound(), []);
check('[X2] ★ no shop row changed: the stand-ins\' #__extensions rows and the run\'s methods were this process\'s copies alone', ProcessSeam::untouched(), []);
check('[X2] ★ no PHP warning or error in this process or in any page process', array_values(array_merge($warnings, $problems)), []);

echo "\npay again: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
