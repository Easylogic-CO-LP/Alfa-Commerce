<?php

/**
 * THE ADDRESS A BUYER COMES BACK TO IS THE SAME WHEREVER THE PAYMENT STARTS.
 *
 * A payment or shipping plugin gives its provider the address the buyer's browser returns to
 * (HasTransportUrlsTrait::returnUrl(), PaymentsPlugin::returnUrlFor()). A payment starts in the storefront (the
 * checkout), in the administrator (Send payment link), over the REST API and on the command line (a renewal), and the
 * address is the shop's own page in each: the same string, absolute, on https.
 *
 * Each context is a process of its own, booted as Joomla boots it: the site, the administrator and the API
 * applications on the site's address, and the console application, which takes the site's address from the Global
 * Configuration (live_site) or, where that is empty, from --live-site as a cron line gives it. Each prints the
 * addresses it builds; this process compares them.
 *
 *   [RA1] each of the four contexts booted and answered, as its own application (site, administrator, api, cli)
 *   [RA2] ★ every address is the same string from the site, the administrator, the API and the command line
 *   [RA3] ★ absolute, on https, under the site's root, its task and the plugin named: payment.response for a payment
 *         plugin, shipment.response for a shipping one; with search engine friendly URLs the component's route
 *         (component/alfa?task=), without them the plain form (index.php?option=com_alfa&task=)
 *   [RA4] the plugin's own parameters are appended encoded, in their order; one with no value is left out
 *   [RA5] ★ a plugin's returnUrl() of an order opens in the order's language, whether it is handed the Order reader or
 *         the order's row: the address of that language, with its prefix where the language filter writes one; an
 *         order whose language is gone opens in the site's default language
 *   [RA6] the payment method's Check connection card prints the address of the site's default language
 *   [RA7] nothing is written: every table holds the rows it held
 *
 * Reads only. With one published language, the arms of another language say so and judge the default's.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/return-address-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

/** The marker a context's answer follows on its output. */
const RA_MARK = '@@return-address@@';

/** The contexts, each with the folder its application runs from. */
const RA_CONTEXTS = ['site' => '', 'administrator' => '/administrator', 'api' => '/api', 'cli' => ''];

$docroot = getcwd();

if (($argv[1] ?? '') === '--context') {
    // A CONTEXT: boot one application as Joomla boots it, print the addresses it builds, end.
    $context = (string) ($argv[2] ?? '');
    $address = (string) getenv('RA_SITE');

    if (!\array_key_exists($context, RA_CONTEXTS) || $address === '') {
        fwrite(STDERR, "unknown context or no site address\n");
        exit(2);
    }

    $site = parse_url($address);
    $path = rtrim((string) ($site['path'] ?? ''), '/');

    if ($context === 'cli') {
        // The console application takes the site's address the way a cron line runs it: live_site, else --live-site.
        if ((string) getenv('RA_LIVE_SITE_OPTION') === '1') {
            $_SERVER['argv'] = [$argv[0], '--live-site=' . $address];
            $argv = $_SERVER['argv'];
        }
    } else {
        $_SERVER['HTTP_HOST'] = (string) ($site['host'] ?? '') . (isset($site['port']) ? ':' . $site['port'] : '');
        $_SERVER['HTTPS'] = 'on';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        // The request's path is the application's folder: Joomla reads the base of a command-line run from it.
        $_SERVER['REQUEST_URI'] = $path . RA_CONTEXTS[$context] . '/';
        $_SERVER['SCRIPT_NAME'] = $path . RA_CONTEXTS[$context] . '/index.php';
    }

    \define('_JEXEC', 1);
    \define('JPATH_BASE', $docroot . RA_CONTEXTS[$context]);

    require_once JPATH_BASE . '/includes/defines.php';
    require_once JPATH_BASE . '/includes/framework.php';
    require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
    CliSessionRow::watch();

    $container = \Joomla\CMS\Factory::getContainer();
    $container->alias('session', 'session.cli')
        ->alias('JSession', 'session.cli')
        ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
        ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');

    $app = match ($context) {
        'site' => $container->get(\Joomla\CMS\Application\SiteApplication::class),
        'administrator' => $container->get(\Joomla\CMS\Application\AdministratorApplication::class),
        'api' => $container->get(\Joomla\CMS\Application\ApiApplication::class),
        'cli' => $container->get(\Joomla\Console\Application::class),
    };
    \Joomla\CMS\Factory::$application = $app;
    $app->createExtensionNamespaceMap();

    if ($context === 'cli') {
        // What the console application's execute() does first, before it runs a command.
        (new \ReflectionMethod($app, 'populateHttpHost'))->invoke($app);
    }

    $db = $container->get(\Joomla\Database\DatabaseInterface::class);
    $p = $db->getPrefix();
    $languages = $db->setQuery("SELECT lang_code, lang_id, sef FROM `{$p}languages` WHERE published = 1 ORDER BY ordering, lang_id")->loadAssocList('lang_code') ?: [];
    $gone = (int) $db->setQuery("SELECT COALESCE(MAX(lang_id), 0) + 1000 FROM `{$p}languages`")->loadResult();
    $filter = $db->setQuery("SELECT enabled, params FROM `{$p}extensions` WHERE type = 'plugin' AND folder = 'system' AND element = 'languagefilter'")->loadObject();
    $payments = \Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin::class;
    $shipments = \Alfa\Component\Alfa\Administrator\Plugin\ShipmentsPlugin::class;

    // A payment plugin of the run's own, in memory: its returnUrl() is the one every gateway calls.
    $gateway = new class (['name' => 'standard', 'type' => 'alfa-payments', 'params' => new \Joomla\Registry\Registry()]) extends \Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin {
        /** The address this plugin gives its provider for an order, with its own parameters. */
        public function address(object $order, array $extra): string
        {
            return $this->returnUrl($order, $extra);
        }

        public function onCartView($event): void
        {
        }

        public function onItemView($event): void
        {
        }

        public function onOrderProcessView($event): void
        {
        }

        public function onOrderCompleteView($event): void
        {
        }
    };

    $answer = [
        'client' => $app->getName(),
        'sef' => (bool) $app->get('sef', true),
        'filter' => $filter !== null && (int) $filter->enabled === 1
            ? ['remove_default_prefix' => (int) (new \Joomla\Registry\Registry((string) $filter->params))->get('remove_default_prefix', 0) === 1]
            : null,
        'default' => \Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper::getDefaultLanguageCode(),
        'sefs' => array_map(static fn (array $language): string => (string) $language['sef'], $languages),
        'payment' => $payments::returnUrlFor(element: 'standard'),
        'extras' => $payments::returnUrlFor(element: 'standard', extra: ['ref' => 'A b/c&d', 'none' => '', 'n' => 7]),
        'shipment' => $shipments::returnUrlFor(element: 'standard'),
        'languages' => [],
        'orders' => [],
        'rows' => [],
        'gone' => $gateway->address((object) ['id' => 0, 'id_language' => $gone], ['ref' => 'R1']),
        'card' => (new \Alfa\Component\Alfa\Administrator\Event\Payments\PaymentCheckupEvent('onPaymentCheckup', [
            'subject' => (object) ['id' => 0, 'type' => 'standard', 'params' => '{}'], 'variant' => 'general',
        ]))->returnUrl(),
    ];

    foreach ($languages as $tag => $language) {
        $row = (object) ['id' => 0, 'id_language' => (int) $language['lang_id']];
        $answer['languages'][$tag] = $payments::returnUrlFor(element: 'standard', extra: ['ref' => 'R1'], language: $tag);
        $answer['orders'][$tag] = $gateway->address(\Alfa\Component\Alfa\Site\Service\Order\Order::of($row), ['ref' => 'R1']);
        $answer['rows'][$tag] = $gateway->address($row, ['ref' => 'R1']);
    }

    echo "\n", RA_MARK, json_encode($answer, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";

    exit(0);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot);

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

$config = new JConfig();
$db = (new \Joomla\Database\DatabaseFactory())->getDriver((string) $config->dbtype, [
    'host' => $config->host, 'user' => $config->user, 'password' => $config->password, 'database' => $config->db, 'prefix' => $config->dbprefix,
]);
$p = $db->getPrefix();

$pass = 0;
$fail = 0;

function check(string $what, mixed $got, mixed $want): void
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

echo "The address a buyer comes back to is the same wherever the payment starts\n", str_repeat('=', 70), "\n";

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';

/** Every table's row count, but the sessions' and the tables the shop writes meanwhile (BackgroundTables). */
$census = static function () use ($db, $p): array {
    $out = [];

    foreach ($db->setQuery("SHOW TABLES LIKE '" . str_replace('_', '\\_', $p) . "%'")->loadColumn() as $table) {
        if (!str_contains((string) $table, 'session') && !BackgroundTables::owns(table: (string) $table, prefix: $p)) {
            $out[$table] = (int) $db->setQuery("SELECT COUNT(*) FROM `{$table}`")->loadResult();
        }
    }

    return $out;
};
$before = $census();

// The site's address: the Global Configuration's, else the demo's, which a command-line run is then given as
// --live-site.
$live = rtrim(trim((string) $config->live_site), '/');
$address = $live !== '' ? $live : 'https://alfa.demosites.gr';
$root = (string) preg_replace('#^http://#i', 'https://', $address) . '/';

if ($live === '') {
    echo "  note the Global Configuration names no site address: the command line is given {$address} as --live-site\n";
}

$answers = [];

foreach (array_keys(RA_CONTEXTS) as $context) {
    $process = proc_open(
        [PHP_BINARY, __FILE__, '--context', $context],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $docroot,
        ['RA_SITE' => $address, 'RA_LIVE_SITE_OPTION' => $live === '' ? '1' : '0'] + getenv(),
    );

    if (!\is_resource($process)) {
        $answers[$context] = null;
        continue;
    }

    fclose($pipes[0]);
    $output = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    $at = strrpos($output, RA_MARK);
    $answers[$context] = $at === false ? null : json_decode(trim(substr($output, $at + \strlen(RA_MARK))), true);

    if ($code !== 0 || !\is_array($answers[$context]) || trim($errors) !== '') {
        echo "  note [{$context}] exit {$code}: ", trim(substr($output, 0, $at === false ? 2000 : min($at, 2000))), ' ', trim(substr($errors, 0, 2000)), "\n";
    }
}

$answered = array_filter($answers, 'is_array');
check(
    '[RA1] each context booted and answered as its own application',
    array_map(static fn (?array $answer): ?string => $answer['client'] ?? null, $answers),
    ['site' => 'site', 'administrator' => 'administrator', 'api' => 'api', 'cli' => 'cli'],
);

if (\count($answered) === \count(RA_CONTEXTS)) {
    $site = $answers['site'];
    $addresses = static fn (array $answer): array => array_diff_key($answer, array_flip(['client']));

    check(
        '[RA2] ★ every address is the same string from the site, the administrator, the API and the command line',
        array_map($addresses, $answers),
        array_fill_keys(array_keys(RA_CONTEXTS), $addresses($site)),
    );

    $sef = (bool) $site['sef'];
    $form = $sef ? 'component/alfa?' : 'index.php?option=com_alfa&';
    $named = static fn (string $url, string $task): array => [
        str_starts_with($url, $root), str_contains($url, $form), str_ends_with($url, 'task=' . $task . '&method=standard'),
    ];
    check(
        '[RA3] ★ absolute, on https, under the site\'s root (' . $root . '), the task and the plugin named in the ' . ($sef ? 'component\'s route' : 'plain form'),
        [$named($site['payment'], 'payment.response'), $named($site['shipment'], 'shipment.response')],
        [[true, true, true], [true, true, true]],
    );
    check(
        '[RA4] the plugin\'s parameters appended encoded, in their order; the one with no value left out',
        $site['extras'],
        $site['payment'] . '&ref=A%20b%2Fc%26d&n=7',
    );

    $default = (string) $site['default'];
    $tags = array_keys($site['languages']);
    $other = array_values(array_diff($tags, [$default]))[0] ?? null;

    if ($other === null) {
        echo "  note the site publishes one language: the arms of another language judge the default's\n";
    }

    // Where the language filter writes a language into a search engine friendly address: every language but the
    // default, and the default too unless the filter removes its prefix.
    $prefixed = static fn (string $tag): bool => $site['filter'] !== null && $sef && ($tag !== $default || !$site['filter']['remove_default_prefix']);
    $prefixOf = static fn (string $tag): string => $prefixed($tag) ? '/' . $site['sefs'][$tag] . '/component/alfa?' : '';
    $byLanguage = [];
    $wanted = [];

    foreach ($tags as $tag) {
        $byLanguage[$tag] = [
            'reader' => $site['orders'][$tag] === $site['languages'][$tag],
            'row' => $site['rows'][$tag] === $site['languages'][$tag],
            'prefix' => $prefixOf($tag) === '' || str_contains($site['languages'][$tag], $prefixOf($tag)),
        ];
        $wanted[$tag] = ['reader' => true, 'row' => true, 'prefix' => true];
    }

    check(
        '[RA5] ★ an order\'s address is the address of its language, from the Order reader and from the row alike, its prefix where the filter writes one'
            . ($other !== null && $prefixed($other) ? ' (' . $other . ': /' . $site['sefs'][$other] . '/)' : ''),
        $byLanguage,
        $wanted,
    );
    check(
        '[RA5] ★ an order whose language is gone opens in the default language; the languages\' addresses differ where their prefixes do',
        [$site['gone'] === $site['languages'][$default], $other === null || !$prefixed($other) || $site['languages'][$other] !== $site['languages'][$default]],
        [true, true],
    );
    check(
        '[RA6] the Check connection card prints the address of the default language',
        [$site['card'] === $site['payment'], $site['payment'] . '&ref=R1' === $site['languages'][$default]],
        [true, true],
    );
}

check('[RA7] nothing is written: every table holds the rows it held', $census(), $before);

echo "\nreturn-address: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
