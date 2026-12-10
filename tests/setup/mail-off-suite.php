<?php

/**
 * NO PHP PROCESS OF A SUITE REACHES THE MAILER, WHATEVER THE SUITE DOES ABOUT MAIL.
 *
 * SuiteRun (tests/harness/SuiteRun.php) starts every suite with harness/MailOffAtStart.php first, and every PHP
 * process the suite starts the same way: MailOff (tests/harness/MailOff.php) is engaged as soon as Joomla's container
 * stands.
 *
 *   [MO1] ★ a suite that does nothing about mail, run by SuiteRun, sends a staff message through the product's
 *         EmailService: the mailer it gets is MailOff's stand-in, nothing leaves, and MailOff records the message; a
 *         process the suite starts that sends one is refused and records it the same way
 *   [MO2] the same script started without SuiteRun gets Joomla's own mailer, which would send (it is never asked to):
 *         the stand-in in [MO1] is SuiteRun's doing
 *   [MO3] ★ a record file the suite's environment names (MailOff::RECORD) keeps the refusals of the suite and of the
 *         process it starts together
 *   [MO4] ★ a PHP process SuiteRun starts loads every extension this process loads, from every ini file this process
 *         read, and one ini file more, SuiteRun's: PHP's own folder of ini files is kept (on many servers its files
 *         load mysqli)
 *
 * Each script is a Joomla of its own, booted from the docroot's libraries with a configuration in memory: no database,
 * mail on, and a mailer that would only reach a port nothing listens on, so a message that were let through could still
 * reach no one. Its address is test@easylogic.gr. Writes only in a folder of its own in the system's temporary folder,
 * removed at the end.
 *
 *   php tests/setup/mail-off-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/mail-off-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[$name] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
$repository = \dirname(__DIR__, 2);

if (!is_file($docroot . '/administrator/includes/defines.php')) {
    fwrite(STDERR, "Run with joomla=<docroot>: Joomla's libraries are read.\n");
    exit(2);
}

// ── what PHP loaded, for [MO4] ──────────────────────────────────────────────
if (isset($options['loaded'])) {
    $extensions = get_loaded_extensions();
    sort($extensions);
    echo json_encode(['extensions' => $extensions, 'ini' => array_values(array_filter(array_map('trim', explode(',', (string) php_ini_scanned_files()))))], JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

// ── the scripts a suite would be ────────────────────────────────────────────
// send: a script that does nothing about mail and sends a staff message through EmailService; with started=1 it also
// starts one more process of the same script and says what that one said. look: the mailer the container gives,
// never asked to send.
if (isset($options['send']) || isset($options['look'])) {
    \define('_JEXEC', 1);
    \define('JPATH_BASE', $docroot . '/administrator');
    \define('JDEBUG', false);
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['REQUEST_URI'] = '/administrator/index.php';
    $_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
    $logs = (string) ($options['logs'] ?? sys_get_temp_dir());
    class_alias((new class () {
        public $dbtype = 'sqlite';
        public $host = '';
        public $user = '';
        public $password = '';
        public $db = ':memory:';
        public $dbprefix = 'x_';
        public $mailonline = 1;
        public $mailer = 'smtp';
        public $smtphost = '127.0.0.1';
        public $smtpport = 9;
        public $smtpauth = 0;
        public $mailfrom = 'test@easylogic.gr';
        public $fromname = 'mail-off-suite';
        public $live_site = 'http://localhost';
        public $log_path = '';
        public $tmp_path = '';
        public $secret = 'mail-off-suite';
    })::class, 'JConfig');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', is_dir($repository . '/administrator/src') ? $repository . '/administrator/src' : $repository . '/src');

    $container = \Joomla\CMS\Factory::getContainer();

    // The mailer a message would go through if it were let through: SMTP to a port nothing listens on, so it could reach
    // no one. The configuration the container holds is set, not only JConfig's: the container reads no JConfig here.
    foreach (['mailer' => 'smtp', 'smtphost' => '127.0.0.1', 'smtpport' => 9, 'smtpauth' => 0, 'smtpsecure' => 'none', 'mailfrom' => 'test@easylogic.gr', 'fromname' => 'mail-off-suite', 'log_path' => $logs, 'tmp_path' => $logs] as $name => $value) {
        $container->get('config')->set($name, $value);
    }

    $container->alias('session', 'session.cli')
        ->alias('JSession', 'session.cli')
        ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
        ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
    $app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
    \Joomla\CMS\Factory::$application = $app;
    $app->loadLanguage();
    $mailer = $container->get(\Joomla\CMS\Mail\MailerFactoryInterface::class)->createMailer();

    if (isset($options['look'])) {
        echo json_encode(['mailer' => $mailer::class, 'MailOff' => class_exists('MailOff', false)], JSON_UNESCAPED_SLASHES) . "\n";
        exit(0);
    }

    // A docroot of the harness keeps no language files: the message's language is then given as installed, as a site
    // has it, so the message is written as on a site.
    $installed = \Alfa\Component\Alfa\Administrator\Helper\InstalledLanguage::class;

    if (class_exists($installed) && $installed::tag(tag: 'en-GB') === null) {
        (new \ReflectionProperty($installed, 'installed'))->setValue(null, [$installed::ADMINISTRATOR => ['en-GB' => true]]);
    }

    [$outcome, $error] = \Alfa\Component\Alfa\Administrator\Service\Order\EmailService::sendStaffMessage(
        recipient: 'test@easylogic.gr',
        subject: 'MO a staff message ' . (isset($options['started']) ? 'of the suite' : 'of a process it started'),
        text: 'mail-off-suite',
        orderId: 1,
        language: 'en-GB',
    );
    $said = [
        'mailer' => $mailer::class,
        'outcome' => $outcome,
        'refused as mail off' => str_contains($error, 'JLIB_MAIL_FUNCTION_OFFLINE') || str_contains($error, 'disabled'),
        'kept' => class_exists('MailOff', false) ? array_map(static fn (string $line): string => (string) preg_replace('/, in .*$/', '', $line), MailOff::refused()) : null,
    ];

    if (isset($options['started'])) {
        $process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'send=1', 'logs=' . $logs], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        $said['started'] = json_decode(trim(strtok($out, "\n") ?: ''), true) ?: substr(trim($out . ' ' . $err), 0, 400);
    }

    echo json_encode($said, JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

require_once \dirname(__DIR__) . '/harness/SuiteRun.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "No process of a suite reaches the mailer\n" . str_repeat('=', 70) . "\n";

$root = sys_get_temp_dir() . '/alfa-mail-off-suite-' . bin2hex(random_bytes(3));
mkdir($root, 0700);
register_shutdown_function(static function () use ($root): void {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
        $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }

    rmdir($root);
});
// MailOff::RECORD: the environment variable that names MailOff's record file to the processes a process starts.
$recordName = 'ALFA_MAIL_OFF_RECORD';
$first = static fn (string $output): mixed => json_decode(trim((string) strtok($output, "\n")), true) ?? substr(trim($output), 0, 400);
$suite = 'a message refused, mail being off: \'MO a staff message of the suite\' to 1 recipients';
$started = 'a message refused, mail being off: \'MO a staff message of a process it started\' to 1 recipients';

// ── MO1 ─────────────────────────────────────────────────────────────────────
echo "MO1 a suite that does nothing about mail, run by SuiteRun\n";
$run = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'send=1', 'started=1', 'logs=' . $root], cwd: $root, timeout: 60);
$check('[MO1] ★ a staff message sent through EmailService by a suite that does nothing about mail: the stand-in\'s mailer, refused as with mail off, recorded; a process the suite started, the same',
    [$run['code'], $first($run['output'])],
    [0, [
        'mailer' => 'MailOffMail', 'outcome' => 'failed', 'refused as mail off' => true, 'kept' => [$suite],
        'started' => ['mailer' => 'MailOffMail', 'outcome' => 'failed', 'refused as mail off' => true, 'kept' => [$started]],
    ]]);

// ── MO2 ─────────────────────────────────────────────────────────────────────
echo "MO2 the same script without SuiteRun\n";
// The environment this suite has, but any folder of ini files SuiteRun added (when SuiteRun runs this suite too).
$environment = getenv();
$folders = array_values(array_filter(explode(PATH_SEPARATOR, (string) ($environment['PHP_INI_SCAN_DIR'] ?? '')), static fn (string $folder): bool => !str_contains($folder, '/alfa-mail-off-')));
unset($environment['PHP_INI_SCAN_DIR'], $environment['ALFA_MAIL_OFF_EARLIER'], $environment[$recordName]);

if (array_filter($folders) !== []) {
    $environment['PHP_INI_SCAN_DIR'] = implode(PATH_SEPARATOR, $folders);
}

$process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'look=1', 'logs=' . $root], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $environment);
$out = (string) stream_get_contents($pipes[1]);
$err = (string) stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$check('[MO2] started without SuiteRun, the script gets Joomla\'s own mailer and no MailOff: the stand-in in [MO1] is SuiteRun\'s',
    [proc_close($process), $first($out . $err)],
    [0, ['mailer' => 'Joomla\\CMS\\Mail\\Mail', 'MailOff' => false]]);

// ── MO3 ─────────────────────────────────────────────────────────────────────
echo "MO3 a record file the suite's environment names\n";
$record = $root . '/refused';
putenv($recordName . '=' . $record);
$run = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'send=1', 'started=1', 'logs=' . $root], cwd: $root, timeout: 60);
putenv($recordName);
$kept = array_map(static fn (string $line): string => (string) preg_replace('/, in .*$/', '', $line), is_file($record) ? (file($record, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : []);
sort($kept);
$check('[MO3] ★ the suite\'s refusal and the refusal of the process it started are kept together in the file its environment names', [$run['code'], $kept], [0, [$started, $suite]]);

// ── MO4 ─────────────────────────────────────────────────────────────────────
echo "MO4 PHP's own ini files in a process SuiteRun starts\n";
$run = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'loaded=1'], cwd: $root, timeout: 60);
$there = $first($run['output']);
$here = get_loaded_extensions();
sort($here);
$read = array_values(array_filter(array_map('trim', explode(',', (string) php_ini_scanned_files()))));
$more = \is_array($there) ? array_values(array_diff($there['ini'], $read)) : [];
$check('[MO4] ★ every extension this process loads, every ini file it read, and SuiteRun\'s one more', [
    $run['code'], \is_array($there) ? $there['extensions'] : $there, \is_array($there) ? array_values(array_diff($read, $there['ini'])) : null,
    \count($more), basename((string) ($more[0] ?? '')),
], [0, $here, [], 1, 'alfa-mail-off.ini']);

echo "\nmail off: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
