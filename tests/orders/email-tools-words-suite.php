<?php

/**
 * THE ORDER STATUS'S EMAIL TOOLS SAY WHY IN WORDS, IN THEIR OWN FRAME.
 *
 * Preview email and Send test open in a frame of the order status's edit screen. When they refused or could not show
 * the email, the frame held a bare English word or an English page: "Forbidden" (no right), "Invalid token" (an old
 * form), "Missing or invalid status id." under "Email preview could not be rendered", and an empty frame when the status
 * could not be read. Now each says it in the administrator's language: a small page with the tool's heading and a
 * sentence that says what to do, Joomla's own sentence where Joomla has one.
 *
 *   [E0] the tools: the controller's own tasks are Preview email, the Send test form and its sending; the preview shell
 *        no screen opened is gone with its words.
 *   [E1] ★ each task asked by an account without the right: status 403, a page in the administrator's language with
 *        the tool's heading and Joomla's no-permission sentence (JERROR_ALERTNOAUTHOR), no bare word.
 *   [E2] ★ the sending posted with an old form token: status 403, the page with the Send test heading and Joomla's
 *        token sentence (JINVALID_TOKEN_NOTICE).
 *   [E3] ★ each task naming no saved status: the page says to save the status first (COM_ALFA_ORDERSTATUS_EMAIL_NOT_SAVED),
 *        under its tool's heading.
 *   [E4] ★ the preview of a status that is not there says so with its number (COM_ALFA_ORDEREMAIL_TEST_STATUS_NOT_FOUND),
 *        never an empty frame; of one the database does not answer for, that the preview could not be shown, never that
 *        the status is not there.
 *   [E5] the words: the heading, the not-saved sentence and the could-not-be-shown sentence are COM_ALFA keys with plain
 *        sentences that say what to do; a failed preview shows its reason below its sentence; every page of the tools
 *        names the administrator's language and a keyed title; none of the old English is left in the controller.
 *
 * Each run is a process of its own with Joomla's libraries and a stand-in administrator application (a session in
 * memory, close() caught, an account that holds every right or none): nothing reaches a database, nothing is sent.
 *
 *   php tests/orders/email-tools-words-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/email-tools-words-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

/**
 * The tools' tasks and the heading each shows.
 */
const TOOLS = [
    'previewEmail' => 'COM_ALFA_ORDERSTATUS_PREVIEW_FAILED_HEADING',
    'sendTestForm' => 'COM_ALFA_ORDEREMAIL_TEST_RESULT_FAILED',
    'sendTestEmail' => 'COM_ALFA_ORDEREMAIL_TEST_RESULT_FAILED',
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
$words = is_file($component . '/administrator/languages/en-GB/com_alfa.ini')
    ? $component . '/administrator/languages/en-GB/com_alfa.ini'
    : $docroot . '/administrator/language/en-GB/com_alfa.ini';

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($adminSrc . '/Controller/OrderstatusController.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no component's controllers: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

// ── One task, in its own process ────────────────────────────────────────────
if (isset($options['one'])) {
    $task = $options['one'];
    $allowed = ($options['rights'] ?? '') === 'all';
    $token = $options['token'] ?? 'good';
    $statusId = (int) ($options['status'] ?? 0);
    $request = ['option' => 'com_alfa', 'task' => 'orderstatus.' . $task, 'tmpl' => 'component', 'id' => $statusId, 'status_id' => $statusId, 'order_id' => 1, 'destination' => 'test@easylogic.gr'];
    $_GET = $_POST = $_REQUEST = $request;
    $_SERVER = array_merge($_SERVER, [
        'HTTP_HOST' => 'localhost', 'REQUEST_METHOD' => $task === 'sendTestEmail' ? 'POST' : 'GET', 'REQUEST_URI' => '/administrator/index.php',
        'SCRIPT_NAME' => '/administrator/index.php', 'PHP_SELF' => '/administrator/index.php', 'HTTPS' => 'off',
    ]);

    // The site's configuration as this run names it: a database no one listens on, so nothing reaches one.
    if (!class_exists('JConfig', false)) {
        final class JConfig
        {
            public $dbtype = 'mysqli';
            public $host = '127.0.0.1:1';
            public $user = 'email_tools_words_suite';
            public $password = '';
            public $db = 'email_tools_words_suite';
            public $dbprefix = 'x_';
            public $secret = 'email-tools-words-suite';
            public $live_site = '';
            public $debug = false;
        }
    }

    define('_JEXEC', 1);
    define('JDEBUG', false);
    define('JPATH_BASE', $docroot . '/administrator');
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
    define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
    define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
    define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);

    // Joomla's words from the docroot, the component's from this copy (the words the build ships).
    $language = new class ('en-GB') extends \Joomla\CMS\Language\Language {
        /** @param array<string, string> $strings */
        public function add(array $strings): void
        {
            $this->strings = array_merge($this->strings, $strings);
        }
    };
    $language->load('joomla', JPATH_ADMINISTRATOR, 'en-GB', true, false);
    $language->add(array_change_key_case(\Joomla\CMS\Language\LanguageHelper::parseIniFile($words), CASE_UPPER));
    \Joomla\CMS\Factory::$language = $language;

    $input = new \Joomla\Input\Input();
    $config = new \Joomla\Registry\Registry(['secret' => 'email-tools-words-suite', 'live_site' => '', 'session_handler' => 'none']);
    $app = new class ($input, $config, null, \Joomla\CMS\Factory::getContainer()) extends \Joomla\CMS\Application\AdministratorApplication {
        public static ?\Closure $report = null;

        public static bool $allowed = false;

        private ?\Joomla\CMS\Session\Session $memory = null;

        private ?\Joomla\CMS\User\User $account = null;

        public function close($code = 0): void
        {
            (self::$report)('');

            exit(0);
        }

        public function getSession()
        {
            if ($this->memory === null) {
                $this->memory = new \Joomla\CMS\Session\Session(new \Joomla\Session\Storage\RuntimeStorage());
                $this->memory->start();
                $this->memory->set('session.counter', 2);
            }

            return $this->memory;
        }

        /** @return \Joomla\CMS\User\User */
        public function getIdentity()
        {
            // A signed-in account that holds every right, or none: its rights are answered here, never read from a database.
            return $this->account ??= new class (self::$allowed) extends \Joomla\CMS\User\User {
                public function __construct(private bool $holds)
                {
                    parent::__construct();
                    $this->id = 42;
                    $this->email = 'test@easylogic.gr';
                    $this->guest = 0;
                }

                public function authorise($action, $assetname = null)
                {
                    return $this->holds;
                }
            };
        }
    };
    $app::$allowed = $allowed;
    $app->loadLanguage($language);
    \Joomla\CMS\Factory::$application = $app;

    if ($task === 'sendTestEmail') {
        $name = $token === 'good' ? \Joomla\CMS\Session\Session::getFormToken() : str_repeat('0', 32);
        $input->post->set($name, '1');
        $input->set($name, '1');
    }

    // A database that answers, and holds no such status.
    if (($options['database'] ?? '') === 'empty') {
        $container = \Joomla\CMS\Factory::getContainer();
        $aliases = new \ReflectionProperty(\Joomla\DI\Container::class, 'aliases');
        $aliases->setValue($container, array_diff_key($aliases->getValue($container), ['DatabaseDriver' => true]));
        $container->set('DatabaseDriver', new class () {
            /** The query of the question, whatever is asked of it. */
            public function __call(string $name, array $arguments): mixed
            {
                return match ($name) {
                    'quoteName', 'quote' => '',
                    'loadObject' => null,
                    default => $this,
                };
            }
        });
    }

    $app::$report = static function (string $threw) use ($app, $language): void {
        $body = (string) ob_get_clean();
        $headers = [];

        foreach ($app->getHeaders() as $header) {
            $headers[strtolower((string) $header['name'])] = (string) $header['value'];
        }

        $say = static fn (string $key): string => htmlspecialchars($language->_($key), ENT_COMPAT, 'UTF-8');

        echo "\nEMAIL_TOOLS_RESULT " . json_encode([
            'status' => $headers['status'] ?? '200',
            'type' => $headers['content-type'] ?? '',
            'body' => $body,
            'threw' => $threw,
            'words' => [
                'noRight' => $say('JERROR_ALERTNOAUTHOR'),
                'oldForm' => $say('JINVALID_TOKEN_NOTICE'),
                'notSaved' => $say('COM_ALFA_ORDERSTATUS_EMAIL_NOT_SAVED'),
                'notFound' => htmlspecialchars(sprintf($language->_('COM_ALFA_ORDEREMAIL_TEST_STATUS_NOT_FOUND'), 7), ENT_COMPAT, 'UTF-8'),
                'notShown' => $say('COM_ALFA_ORDERSTATUS_PREVIEW_FAILED'),
                'COM_ALFA_ORDERSTATUS_PREVIEW_FAILED_HEADING' => $say('COM_ALFA_ORDERSTATUS_PREVIEW_FAILED_HEADING'),
                'COM_ALFA_ORDEREMAIL_TEST_RESULT_FAILED' => $say('COM_ALFA_ORDEREMAIL_TEST_RESULT_FAILED'),
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    };

    ob_start();

    try {
        $controller = (new \Joomla\CMS\MVC\Factory\MVCFactory('Alfa\\Component\\Alfa'))->createController('Orderstatus', 'Administrator', ['option' => 'com_alfa'], $app, $input);
        $controller->execute($task);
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

/**
 * One task's answer, run in a process of its own.
 *
 * @return array{status: string, type: string, body: string, threw: string, words: array<string, string>}|string
 */
$run = static function (string $task, string $rights, string $token = 'good', int $status = 0, string $database = 'away') use ($docroot): array|string {
    $output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=0 ' . escapeshellarg(__FILE__)
        . ' ' . escapeshellarg('joomla=' . $docroot) . ' ' . escapeshellarg('--one=' . $task) . ' ' . escapeshellarg('--rights=' . $rights)
        . ' ' . escapeshellarg('--token=' . $token) . ' ' . escapeshellarg('--status=' . $status) . ' ' . escapeshellarg('--database=' . $database) . ' 2>/dev/null');

    $result = preg_match('/\nEMAIL_TOOLS_RESULT (.*)\n?$/s', $output, $m) === 1 ? json_decode($m[1], true) : null;

    return \is_array($result) ? $result : 'no answer: ' . substr(trim($output), -300);
};

/**
 * What a tool's page lacks or holds wrongly: its status, a page, its heading, the sentence, no bare word, no error.
 *
 * @return array<string, mixed>
 */
$page = static function (array|string $result, string $heading, string $sentence, string $status): array {
    if (!\is_array($result)) {
        return ['answer' => $result];
    }

    $body = $result['body'];
    $got = [
        'status' => $result['status'],
        'page' => str_starts_with($result['type'], 'text/html') && str_starts_with(ltrim($body), '<!doctype html>'),
        'heading' => $result['words'][$heading] !== '' && $result['words'][$heading] !== $heading && str_contains($body, '<h1>' . $result['words'][$heading] . '</h1>'),
        'sentence' => $result['words'][$sentence] !== '' && str_contains($body, $result['words'][$sentence]),
        'language' => str_contains($body, '<html lang="en-GB">'),
        'threw' => $result['threw'],
    ];
    $want = ['status' => $status, 'page' => true, 'heading' => true, 'sentence' => true, 'language' => true, 'threw' => ''];

    return array_filter($got, static fn (mixed $value, string $key): bool => $value !== $want[$key], ARRAY_FILTER_USE_BOTH);
};

echo "The order status's email tools say why in words\n" . str_repeat('=', 70) . "\n";

$controllerFile = $adminSrc . '/Controller/OrderstatusController.php';
$controller = (string) file_get_contents($controllerFile);

// ── E0 ──────────────────────────────────────────────────────────────────────
echo "E0 the tools\n";
preg_match_all('~\n    public function (\w+)\(~', $controller, $publics);
$own = array_values(array_diff($publics[1], ['getModel', 'allowAdd', 'allowEdit', 'cancel', 'save', 'edit', 'add']));
sort($own);
$tasks = array_keys(TOOLS);
sort($tasks);
$check('[E0] the controller\'s own tasks are the email tools: ' . implode(', ', $tasks), $own, $tasks);
$check('[E0] the preview shell no screen opened is gone, with its words', [
    str_contains($controller, 'function previewShell('),
    str_contains($controller, 'function renderShellHtml('),
    str_contains((string) file_get_contents($words), 'COM_ALFA_ORDERSTATUS_PREVIEW_EMAIL_TITLE_WITH_ID'),
], [false, false, false]);

// ── E1 ──────────────────────────────────────────────────────────────────────
echo "E1 an account without the right\n";
$wrong = [];

foreach (TOOLS as $task => $heading) {
    $differs = $page($run($task, 'none', 'good', 7), $heading, 'noRight', '403');

    if ($differs !== []) {
        $wrong[$task] = $differs;
    }
}

$check('[E1] ★ each task refuses an account without the right in a page: 403, its heading, Joomla\'s no-permission sentence', $wrong, []);

// ── E2 ──────────────────────────────────────────────────────────────────────
echo "E2 an old form\n";
$check('[E2] ★ the sending refuses an old form token in a page: 403, the Send test heading, Joomla\'s token sentence', $page($run('sendTestEmail', 'all', 'old', 7), TOOLS['sendTestEmail'], 'oldForm', '403'), []);

// ── E3 ──────────────────────────────────────────────────────────────────────
echo "E3 no saved status\n";
$wrong = [];

foreach (TOOLS as $task => $heading) {
    $differs = $page($run($task, 'all', 'good', 0), $heading, 'notSaved', '200');

    if ($differs !== []) {
        $wrong[$task] = $differs;
    }
}

$check('[E3] ★ each task naming no saved status says to save the status first, under its heading', $wrong, []);

// ── E4 ──────────────────────────────────────────────────────────────────────
echo "E4 a status that is not there, and one that cannot be read\n";
$check('[E4] ★ the preview of a status that is not there says so with its number, never an empty frame', $page($run('previewEmail', 'all', 'good', 7, database: 'empty'), TOOLS['previewEmail'], 'notFound', '200'), []);
$away = $run('previewEmail', 'all', 'good', 7);
$check('[E4] ★ of a status the database does not answer for, that the preview could not be shown, never that the status is not there', [
    $page($away, TOOLS['previewEmail'], 'notShown', '200'), \is_array($away) && str_contains($away['body'], $away['words']['notFound']),
], [[], false]);

// ── E5 ──────────────────────────────────────────────────────────────────────
echo "E5 the words\n";
$ini = (string) file_get_contents($words);
$sentence = static fn (string $key): string => preg_match('/^' . preg_quote($key, '/') . '\s*=\s*"(.*)"\s*$/m', $ini, $m) === 1 ? $m[1] : '';

$check('[E5] the heading, the not-saved sentence and the could-not-be-shown sentence are COM_ALFA words; the two sentences say what to do', [
    $sentence('COM_ALFA_ORDERSTATUS_PREVIEW_FAILED_HEADING') !== '',
    str_contains($sentence('COM_ALFA_ORDERSTATUS_EMAIL_NOT_SAVED'), 'Save the status first'),
    str_contains($sentence('COM_ALFA_ORDERSTATUS_PREVIEW_FAILED'), 'save the status'),
], [true, true, true]);
$check('[E5] a failed preview shows the could-not-be-shown sentence and its reason below it, escaped', [
    (bool) preg_match('~catch \(Throwable \$e\) \{.*?\$this->framePage\(\s*heading:\s*Text::_\(\'COM_ALFA_ORDERSTATUS_PREVIEW_FAILED_HEADING\'\),\s*sentence:\s*Text::_\(\'COM_ALFA_ORDERSTATUS_PREVIEW_FAILED\'\),\s*reason:\s*ErrorText::of\(\$e\),~s', $controller),
    substr_count($controller, 'htmlspecialchars($reason, ENT_COMPAT, \'UTF-8\')'),
], [true, 1]);

$old = ["echo 'Forbidden'", "echo 'Invalid token'", "'Missing or invalid status id.'", '<title>Preview error</title>', 'Email preview could not be rendered', 'No active languages.', '<html lang="en">', '<title>Send test email</title>', '<title>Send test email: result</title>'];
$check('[E5] none of the old English is left in the controller', array_values(array_filter($old, static fn (string $text): bool => str_contains($controller, $text))), []);

echo "\nemail tools words: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
