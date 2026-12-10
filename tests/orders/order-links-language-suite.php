<?php

/**
 * A CUSTOMER'S LINKS OPEN IN THE LANGUAGE THE ORDER WAS PLACED IN: THE DOWNLOAD LINKS TOO.
 *
 * The links an order's customer is given name the order's language (OrderLanguage: the tag of the order's
 * id_language, the site's default when it names none or one that is gone), so the page each opens, and what it says,
 * are in that language whoever sends them: the order's page (OrderConfirmation::pageUrl()), Pay now (PayAgain::link())
 * and each download link the order's e-mail carries (Entitlements::getLinksForOrder()).
 *
 *   [OL1] ★ a download link of an order placed in another language than the site's default is the route of its address
 *         with that language, its token and the guest's key kept.
 *   [OL2] ★ an order that names no language, or one that is gone, links its downloads in the site's default language.
 *   [OL3] ★ Pay now and the order's page of the same order name its language, and the order's e-mail builds Pay now
 *         from the order's row, its language with it.
 *   [T1]  every table holds exactly the rows it held, read on a second connection, but those the shop writes on its
 *         own meanwhile (harness BackgroundTables); no row of the shop's changed, and the work reached no table this
 *         process holds no copy of (ProcessSeam::untouched()).
 *
 * Fixtures: a disposable guest order of this run's own (OrderCreator, no lines, customer test@easylogic.gr) in a quiet
 * order status of the run's own (harness OwnStatuses), and one download entitlement of it written as a row; the link's
 * token is rotated too. Every table an order and what follows it write is this process's own copy (harness HeldOrders:
 * the orders and their downloads and activity, the stock's commands, the catalogue they reach), with the queue, the
 * bells, the deliveries and the facts the order owes, and the work is sealed: a statement that would write or lock a
 * table of the shop's is refused before it runs. Nothing is sent, served or written in the shop's tables, not even for
 * a moment. With one published language, the arms of another language say so and judge the default's.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/order-links-language-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\PaymentToken;
use Alfa\Component\Alfa\Administrator\Service\Download\Entitlements;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Site\Service\Order\OrderConfirmation;
use Alfa\Component\Alfa\Site\Service\Order\PayAgain;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldOrders.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = BackgroundTables::second();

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

echo "A customer's links open in the order's language\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$before = $census();

// The site's default language and another published one, when the site has one.
$defaultTag = (string) MultilingualHelper::getDefaultLanguageCode();
$languages = $db->setQuery("SELECT lang_id, lang_code FROM `{$p}languages` WHERE published = 1 ORDER BY ordering, lang_id")->loadAssocList('lang_code', 'lang_id') ?: [];
$otherTag = (string) (array_values(array_diff(array_keys($languages), [$defaultTag]))[0] ?? '');
$orderTag = $otherTag !== '' ? $otherTag : $defaultTag;
$goneId = (int) $db->setQuery("SELECT COALESCE(MAX(lang_id), 0) + 1000 FROM `{$p}languages`")->loadResult();

if ($otherTag === '') {
    echo "  note the site publishes one language: the arms of another language judge the default's\n";
}

/** The route of a site address, absolute, as the e-mails carry it. */
$route = static fn (string $url): string => Route::link(client: 'site', url: $url, xhtml: false, absolute: true);

// The run's order goes into a quiet status of the run's own, and every table the work writes is this process's copy:
// every table of the orders and what follows them (HeldOrders), the queue, the bells, the deliveries and the facts by
// the seam's first copy.
$quiet = OwnStatuses::make($db, 'order links ' . bin2hex(random_bytes(3)));
HeldOrders::engage($db);
ProcessSeam::seal();

try {
    $order = OrderCreator::create(draft: [
        'id_user' => 0, 'customer_name' => 'Order links suite', 'customer_email' => 'test@easylogic.gr', 'customer_is_guest' => 1,
        'id_order_status' => $quiet, 'id_address_delivery' => 0, 'id_address_invoice' => 0,
        'id_language' => (int) ($languages[$orderTag] ?? 0),
        'source' => 'admin', 'created_by' => 0, 'actor_name' => 'Order links suite', 'allow_empty' => true, 'lines' => [],
    ], manageTransaction: false);
    $orderId = (int) $order->orderId;
    $row = $db->setQuery("SELECT id, id_user, secure_key, id_language FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadObject();
    $key = (string) ($row->secure_key ?? '');
    check('fixture: a guest order of this run, with its key, in the order\'s language', [$orderId > 0, $key !== '', (int) ($row->id_language ?? 0)], [true, true, (int) ($languages[$orderTag] ?? 0)]);

    // One download entitlement of the order, available: a row as the grant writes one.
    $hash = hash('sha256', 'order links suite ' . bin2hex(random_bytes(16)));
    ProcessSeam::insert('alfa_order_downloads', [
        'id_order' => $orderId, 'id_order_item' => 0, 'token_prefix' => substr($hash, 0, 8), 'token_hash' => $hash,
        'display_filename' => 'Order links suite.pdf', 'storage_key' => hash('sha256', 'order links suite object'),
        'status' => Entitlements::STATUS_AVAILABLE, 'granted_at' => gmdate('Y-m-d H:i:s'),
    ]);

    /** The order's download link, its token and the address it routes, in a language. */
    $download = static function () use ($orderId, $key): array {
        $links = Entitlements::getLinksForOrder(orderId: $orderId, secureKey: $key);
        $url = (string) ($links[0]->url ?? '');
        preg_match('/[?&]token=([0-9a-f]+)/', $url, $token);

        return ['url' => $url, 'token' => $token[1] ?? '', 'count' => \count($links)];
    };
    $addressIn = static fn (string $token, string $tag): string => 'index.php?option=com_alfa&task=download.serve&token=' . $token . '&sk=' . $key . '&lang=' . $tag;

    // [OL1]
    echo "\nthe download link\n";
    $in = $download();
    check('[OL1] the order has one download link, with its token', [$in['count'], \strlen($in['token'])], [1, 64]);
    check('[OL1] ★ the download link is the route of its address in the order\'s language, the token and the key kept', $in['url'], $route($addressIn($in['token'], $orderTag)));

    if ($otherTag !== '') {
        $apart = $route($addressIn($in['token'], $otherTag)) !== $route($addressIn($in['token'], $defaultTag));
        echo $apart ? "  note the site routes the two languages apart\n" : "  note the site routes the two languages alike (no language prefix)\n";
    }

    // [OL2]
    echo "\nan order with no language, or one that is gone\n";
    ProcessSeam::update('alfa_orders', ['id_language' => 0], ['id' => $orderId]);
    $none = $download();
    ProcessSeam::update('alfa_orders', ['id_language' => $goneId], ['id' => $orderId]);
    $gone = $download();
    check('[OL2] ★ an order that names no language links its downloads in the site\'s default language', $none['url'], $route($addressIn($none['token'], $defaultTag)));
    check('[OL2] ★ and so does one whose language is gone', $gone['url'], $route($addressIn($gone['token'], $defaultTag)));
    ProcessSeam::update('alfa_orders', ['id_language' => (int) ($languages[$orderTag] ?? 0)], ['id' => $orderId]);

    // [OL3]
    echo "\nPay now and the order's page\n";
    $orderRow = (object) ['id' => $orderId, 'id_user' => 0, 'secure_key' => $key, 'id_language' => (int) ($languages[$orderTag] ?? 0)];
    check('[OL3] ★ Pay now names the order\'s language',
        PayAgain::link(order: $orderRow),
        $route('index.php?option=com_alfa&task=cart.pay&id_order=' . $orderId . '&token=' . PaymentToken::for($orderId, $key) . '&lang=' . $orderTag));
    check('[OL3] ★ the order\'s page names it too',
        OrderConfirmation::pageUrl(order: $orderRow),
        $route('index.php?option=com_alfa&view=cart&layout=default_order_completed&id=' . $orderId . '&key=' . rawurlencode($key) . '&lang=' . $orderTag));
    $emails = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Order/EmailService.php');
    check('[OL3] ★ the order\'s e-mail builds Pay now from the order\'s row, its language with it, never from a row without it',
        [str_contains($emails, 'PayAgain::link(order: $order)'), str_contains($emails, 'PayAgain::link((object)')],
        [true, false]);
} catch (\Throwable $e) {
    check('[OL0] the run reached its arms', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
} finally {
    ProcessSeam::unseal();
}

// [T1]
echo "\nthe tables as they were\n";
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
check('[T1] no shop row changed and no table of the shop\'s was reached: the order, its status, its download and what it owed were this process\'s copies alone', ProcessSeam::untouched(), []);

echo "\norder links language: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
