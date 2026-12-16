<?php

/**
 * EVERY JSON ENDPOINT OF THE ADMINISTRATOR REFUSES IN JSON: STATUS 403, A PLAIN SENTENCE, THE SHAPE OF ITS OTHER ERRORS.
 *
 * An endpoint the administrator's scripts call for JSON checked the form token and the permission before its try, in
 * Joomla's own way: a bad token redirected to the page before (an HTML page under a JSON request), a permission missing
 * threw a 403 that Joomla drew as its HTML error page, and others answered JSON with status 200 or quietly nothing. The
 * scripts could read none of it. Now each checks the token first, before it reads or writes anything, and then the
 * permission, through one shared way (JsonRefusalTrait): status 403, Joomla's JSON error with a plain sentence
 * ({"success":false,"message":"...","messages":...,"data":null}), the shape their other errors have.
 *
 *   [J0] ★ the list: the endpoints this suite posts to are exactly the public methods of the administrator's
 *         controllers that answer JSON (directly or through a method of their own class or traits), so a JSON endpoint
 *         added later and not refused here fails.
 *   [J1] ★ each, posted a bad token (a POST as the scripts send it, asking for JSON): status 403, a JSON content type,
 *         Joomla's JSON error with the invalid token sentence, nothing else; no redirect, no HTML page, no exception.
 *   [J2] ★ one way: no JSON endpoint, nor a method of its class it reaches, checks the token or refuses a permission
 *         by Joomla's redirecting checkToken(), a 403 thrown or set by hand, or the token sentence said by hand; the
 *         shared refusal is the one that says it.
 *   [J3] the media card's script, which showed the refusal's sentence while it came with status 200, reads the JSON
 *         of a 403 too.
 *
 * Each endpoint is posted in a process of its own, with Joomla's libraries and a stand-in administrator application
 * (a guest, a session in memory, close() caught): the token is refused before anything is read, so no database is
 * needed and nothing is written.
 *
 *   php tests/admin/json-refusal-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/json-refusal-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

/**
 * The JSON endpoints of the administrator's controllers, Controller::method.
 */
const JSON_ENDPOINTS = [
    'Cart::addLine', 'Cart::applyCoupon', 'Cart::choosePayment', 'Cart::chooseShipment', 'Cart::createBuilderCart',
    'Cart::pointAddress', 'Cart::priceLineConfig', 'Cart::removeCoupon', 'Cart::removeLine', 'Cart::searchProducts',
    'Cart::setLinePrice', 'Cart::setQuantity', 'Cart::snapshot', 'Cart::takeOver',
    'Cartrule::conditionValues',
    'Category::inlineLoad', 'Category::inlineSave',
    'Dashboard::follow',
    'Discount::reach', 'Discount::trial', 'Discount::variantCell',
    'Item::addInfoValues', 'Item::addOptions', 'Item::bulkStock', 'Item::combinationDeleteCheck', 'Item::executeFieldAction',
    'Item::fieldsPopup', 'Item::generateCombinations', 'Item::inlineLoad', 'Item::inlineSave', 'Item::pricePreview',
    'Item::relatedVariant', 'Item::saveVisibility', 'Item::sectionVariables',
    'Itemdownloads::delete', 'Itemdownloads::replace', 'Itemdownloads::upload',
    'Manufacturer::inlineLoad', 'Manufacturer::inlineSave',
    'Media::getSource',
    'Notifications::dismiss', 'Notifications::markRead',
    'Order::getOrderActions', 'Order::previewOrderItem', 'Order::searchProducts', 'Order::updateOrder',
    'Orders::deleteCheck',
    'Pagesection::trial', 'Pagesection::variables',
    'Places::search',
    'Seo::getPreview',
    'Setup::state',
    'Tasks::backgroundCard', 'Tasks::process',
    'Toolaction::chunk', 'Toolaction::plan', 'Toolaction::run',
    'User::deleteUserinfo', 'User::saveUserinfo',
    'Users::search',
];

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
$component = is_dir(\dirname(__DIR__, 2) . '/administrator/src') ? \dirname(__DIR__, 2) : $docroot . '/administrator/components/com_alfa';
$adminSrc = is_dir($component . '/administrator/src') ? $component . '/administrator/src' : $component . '/src';
$siteSrc = is_dir($component . '/site/src') ? $component . '/site/src' : $docroot . '/components/com_alfa/src';

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_dir($adminSrc . '/Controller')) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no component's controllers: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

// ── One endpoint, in its own process ────────────────────────────────────────
if (isset($options['one'])) {
    [$controllerName, $method] = explode('::', $options['one'], 2);
    $badToken = str_repeat('0', 32);
    $request = ['option' => 'com_alfa', 'task' => strtolower($controllerName) . '.' . $method, 'format' => 'json', $badToken => '1'];
    $_GET = $_POST = $_REQUEST = $request;
    $_SERVER = array_merge($_SERVER, [
        'HTTP_HOST' => 'localhost', 'REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/administrator/index.php', 'SCRIPT_NAME' => '/administrator/index.php',
        'PHP_SELF' => '/administrator/index.php', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTPS' => 'off',
    ]);

    define('_JEXEC', 1);
    define('JDEBUG', false);
    define('JPATH_BASE', $docroot . '/administrator');
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
    // The component's folders as the dispatcher names them (the views' paths, which Joomla keeps inside the site).
    define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
    define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
    define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);

    $language = new \Joomla\CMS\Language\Language('en-GB');
    $language->load('joomla', JPATH_ADMINISTRATOR, 'en-GB', true, false);
    \Joomla\CMS\Factory::$language = $language;

    $input = new \Joomla\Input\Input();
    $config = new \Joomla\Registry\Registry(['secret' => 'json-refusal-suite', 'live_site' => '', 'session_handler' => 'none']);
    $app = new class ($input, $config, null, \Joomla\CMS\Factory::getContainer()) extends \Joomla\CMS\Application\AdministratorApplication {
        /** What the request answered, printed once when the application closes (as Joomla's close() ends the request). */
        public static ?\Closure $report = null;

        private ?\Joomla\CMS\Session\Session $memory = null;

        public function close($code = 0): void
        {
            (self::$report)('');

            exit(0);
        }

        public function getSession()
        {
            if ($this->memory === null) {
                // A signed-in administrator's session: started, and past its first request (Joomla sends a new one to
                // its login page whatever the request).
                $this->memory = new \Joomla\CMS\Session\Session(new \Joomla\Session\Storage\RuntimeStorage());
                $this->memory->start();
                $this->memory->set('session.counter', 2);
            }

            return $this->memory;
        }

        public function getIdentity(): \Joomla\CMS\User\User
        {
            return new \Joomla\CMS\User\User();
        }
    };
    $app->loadLanguage($language);
    \Joomla\CMS\Factory::$application = $app;

    $app::$report = static function (string $threw) use ($app): void {
        $body = (string) ob_get_clean();
        $headers = [];

        foreach ($app->getHeaders() as $header) {
            $headers[strtolower((string) $header['name'])] = (string) $header['value'];
        }

        echo "\nJSON_REFUSAL_RESULT " . json_encode([
            'status' => $headers['status'] ?? '200',
            'type' => $headers['content-type'] ?? '',
            'location' => $headers['location'] ?? '',
            'body' => $body,
            'threw' => $threw,
            'sentence' => \Joomla\CMS\Language\Text::_('JINVALID_TOKEN_NOTICE'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    };

    ob_start();

    try {
        $controller = (new \Joomla\CMS\MVC\Factory\MVCFactory('Alfa\\Component\\Alfa'))->createController($controllerName, 'Administrator', ['option' => 'com_alfa'], $app, $input);
        $controller->execute($method);

        // A redirect the task set is followed as the dispatcher follows it (the application closes there).
        if ($controller instanceof \Joomla\CMS\MVC\Controller\BaseController) {
            $controller->redirect();
        }

        ($app::$report)('');
    } catch (\Throwable $e) {
        ($app::$report)($e::class . ': ' . $e->getMessage());
    }

    exit(0);
}

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "Every JSON endpoint of the administrator refuses in JSON\n" . str_repeat('=', 70) . "\n";

/**
 * A class's methods and their bodies, its traits' (the controllers' Traits folder) included.
 *
 * @return array<string, array{public: bool, body: string, from: string}>
 */
$methodsOf = static function (string $file) use ($adminSrc, &$methodsOf): array {
    $tokens = token_get_all((string) file_get_contents($file));
    $methods = [];
    $count = \count($tokens);

    for ($i = 0; $i < $count; $i++) {
        // The traits it uses, read the same way.
        if (\is_array($tokens[$i]) && $tokens[$i][0] === T_USE && preg_match('/^\s*(\w+Trait)\s*;/', implode('', array_map(static fn ($t) => \is_array($t) ? $t[1] : $t, \array_slice($tokens, $i + 1, 6))), $m) === 1) {
            $trait = $adminSrc . '/Controller/Traits/' . $m[1] . '.php';

            if (is_file($trait) && realpath($trait) !== realpath($file)) {
                $methods += $methodsOf($trait);
            }
        }

        if (!\is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
            continue;
        }

        $public = true;

        for ($j = $i - 1; $j > 0 && $i - $j < 8; $j--) {
            if (\is_array($tokens[$j]) && \in_array($tokens[$j][0], [T_PROTECTED, T_PRIVATE], true)) {
                $public = false;
            }
        }

        $k = $i + 1;

        while (\is_array($tokens[$k]) && $tokens[$k][0] === T_WHITESPACE) {
            $k++;
        }

        if (!\is_array($tokens[$k]) || $tokens[$k][0] !== T_STRING) {
            continue;
        }

        $name = $tokens[$k][1];

        while ($k < $count && $tokens[$k] !== '{' && $tokens[$k] !== ';') {
            $k++;
        }

        if ($tokens[$k] === ';') {
            continue;
        }

        $depth = 0;
        $body = '';

        for (; $k < $count; $k++) {
            $token = $tokens[$k];
            $body .= \is_array($token) ? $token[1] : $token;
            $depth += ($token === '{' || (\is_array($token) && \in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) ? 1 : ($token === '}' ? -1 : 0);

            if ($depth === 0) {
                break;
            }
        }

        $methods[$name] = ['public' => $public, 'body' => $body, 'from' => basename($file)];
    }

    return $methods;
};

// ── J0 ──────────────────────────────────────────────────────────────────────
echo "J0 the list\n";
$scanned = [];
$bodies = [];

foreach (glob($adminSrc . '/Controller/*Controller.php') as $file) {
    $methods = $methodsOf($file);
    $json = array_filter($methods, static fn (array $method): bool => preg_match('/JsonResponse|application\/json|json_encode/i', $method['body']) === 1);

    do {
        $grew = false;

        foreach ($methods as $name => $method) {
            if (!isset($json[$name]) && preg_match('/(?:\$this->|self::|static::)(' . implode('|', array_map('preg_quote', array_keys($json) ?: ['-'])) . ')\s*\(/', $method['body']) === 1) {
                $json[$name] = $method;
                $grew = true;
            }
        }
    } while ($grew);

    $controller = substr(basename($file, '.php'), 0, -\strlen('Controller'));

    foreach ($json as $name => $method) {
        if ($method['public'] && !str_starts_with($name, '__')) {
            $scanned[] = $controller . '::' . $name;
            // The endpoint and every method of its class and traits it reaches, for J2.
            $seen = [$name => true];
            $queue = [$name];
            $bodies[$controller . '::' . $name] = '';

            while ($queue !== []) {
                $body = $methods[array_shift($queue)]['body'] ?? '';
                $bodies[$controller . '::' . $name] .= $body;
                preg_match_all('/\$this->(\w+)\s*\(/', $body, $calls);

                // The shared refusal's own methods are the one way, not an own one.
                foreach ($calls[1] as $callee) {
                    if (isset($methods[$callee]) && !isset($seen[$callee]) && $methods[$callee]['from'] !== 'JsonRefusalTrait.php') {
                        $seen[$callee] = true;
                        $queue[] = $callee;
                    }
                }
            }
        }
    }
}

sort($scanned);
$listed = JSON_ENDPOINTS;
sort($listed);
$check('[J0] ★ the endpoints posted to are every public method of the controllers that answers JSON (' . \count($listed) . ')', [array_values(array_diff($scanned, $listed)), array_values(array_diff($listed, $scanned))], [[], []]);

// ── J1 ──────────────────────────────────────────────────────────────────────
echo "J1 a bad token\n";
$wrong = [];
$sentence = null;

foreach (JSON_ENDPOINTS as $endpoint) {
    $output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=0 ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg('joomla=' . $docroot) . ' ' . escapeshellarg('--one=' . $endpoint) . ' 2>/dev/null');
    $result = preg_match('/\nJSON_REFUSAL_RESULT (.*)\n?$/s', $output, $m) === 1 ? json_decode($m[1], true) : null;

    if (!\is_array($result)) {
        $wrong[$endpoint] = 'no answer: ' . substr(trim($output), -200);

        continue;
    }

    $sentence ??= $result['sentence'];
    $answer = json_decode($result['body'], true);
    $got = [
        'status' => $result['status'],
        'json' => str_starts_with($result['type'], 'application/json'),
        'answer' => \is_array($answer) ? array_intersect_key($answer, ['success' => 0, 'message' => 0, 'data' => 0]) : substr($result['body'], 0, 120),
        'redirect' => $result['location'],
        'threw' => $result['threw'],
    ];
    $want = ['status' => '403', 'json' => true, 'answer' => ['success' => false, 'message' => $result['sentence'], 'data' => null], 'redirect' => '', 'threw' => ''];

    // What differs, as the endpoint answered it.
    $differs = array_filter($got, static fn (mixed $value, string $key): bool => $value !== $want[$key], ARRAY_FILTER_USE_BOTH);

    if ($differs !== []) {
        $wrong[$endpoint] = $differs;
    }
}

$check('[J1] ★ each endpoint, posted a bad token, answers status 403 in JSON with the invalid token sentence, nothing else', $wrong, []);
echo '        (' . \count(JSON_ENDPOINTS) . ' posted; the sentence: ' . ($sentence ?? '?') . ")\n";

// ── J2 ──────────────────────────────────────────────────────────────────────
echo "J2 one way\n";
$ownWays = [];

foreach (JSON_ENDPOINTS as $endpoint) {
    // Joomla's token checks (a redirect, or a bool each endpoint answers its own way), the invalid token sentence said
    // by hand, a 403 thrown (Joomla's HTML error page) or set by hand.
    if (preg_match('/\$this->checkToken\(|Session::checkToken\(|JINVALID_TOKEN|throw new [\w\\\\]*(?:Exception|NotAllowed)\([^;]*,\s*403\)|setHeader\(\s*\'status\',\s*\'403/', $bodies[$endpoint] ?? '', $said) === 1) {
        $ownWays[$endpoint] = $said[0];
    }
}

$traitFile = $adminSrc . '/Controller/Traits/JsonRefusalTrait.php';
$trait = is_file($traitFile) ? (string) file_get_contents($traitFile) : '';
$check('[J2] ★ no JSON endpoint, nor a method of its class it reaches, checks the token or refuses a permission its own way: the shared refusal says it', $ownWays, []);
$check('[J2] the shared refusal: status 403, Joomla\'s JSON error with the sentence, the application closed', [
    str_contains($trait, "\$app->setHeader('status', (string) \$status, true);"),
    str_contains($trait, 'echo new JsonResponse(null, $sentence, true);'),
    str_contains($trait, '$app->close();'),
], [true, true, true]);

// ── J3 ──────────────────────────────────────────────────────────────────────
echo "J3 the screen says it\n";
// The media card's script showed the refusal's sentence when it came with status 200; with 403 it reads the JSON all
// the same, so the editor still reads why (an expired token), not a generic error.
$mediazoneFile = is_file($component . '/media/js/admin/mediazone.js') ? $component . '/media/js/admin/mediazone.js' : $docroot . '/media/com_alfa/js/admin/mediazone.js';
$mediazone = is_file($mediazoneFile) ? (string) file_get_contents($mediazoneFile) : '';
$check('[J3] the media card reads a refusal\'s JSON and shows its message, whatever the status', [
    $mediazone !== '',
    str_contains($mediazone, "if (!response.ok) throw new Error('Network response was not ok');"),
    str_contains($mediazone, '.then(response => response.json().catch(() => {'),
], [true, false, true]);

echo "\njson refusal: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
