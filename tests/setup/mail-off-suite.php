<?php

/**
 * NO PHP PROCESS OF A SUITE REACHES THE MAILER, WHATEVER THE SUITE DOES ABOUT MAIL.
 *
 * SuiteRun (tests/harness/SuiteRun.php) starts every suite with harness/SuiteStart.php first, and every PHP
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
 *   [MO5] ★ the loader SuiteStart puts first leaves the next loader working: the first class asked for once Joomla's
 *         container stands, which a loader after it defines, is found, and MailOff is engaged
 *   [MO6] ★ a process whose Joomla\CMS\Factory is a suite's stand-in, and one whose container holds no Joomla
 *         configuration, run to their end under SuiteStart: MailOff is not engaged there, and one line says so, once
 *   [MO8] ★ a process that loads Joomla's classes through Composer's loader alone, Joomla's libraries not booted (no
 *         JLoader), on a site with a configuration.php, runs to its end under SuiteStart: MailOff is not engaged there,
 *         and one line says so (build 88: savings-percent stopped, "Class JLoader not found")
 *   [MO9] ★ a process whose application is a suite's stand-in with no configuration of its own (no set(), as
 *         language-tag's): MailOff engages, the container's configuration says mail is off, nothing is asked of the
 *         stand-in (build 90: "Call to undefined method LanguageTagSuiteApplication::set()" in MailOff)
 *   [MO7] ★ a process on a site whose configuration Joomla's own service loads from configuration.php (JConfig the
 *         first class asked for once the container stands) reads it under SuiteStart, and MailOff is engaged at the
 *         next class (build 87: own-product OP2's process stopped there, the configuration class not found)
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

// ── [MO9]: a suite's stand-in application, which keeps no configuration of its own ──────────────────────────────
if (isset($options['application'])) {
    \define('_JEXEC', 1);
    \define('JPATH_BASE', $docroot . '/administrator');
    require $docroot . '/administrator/includes/defines.php';
    \defined('JDEBUG') or \define('JDEBUG', false);
    require JPATH_LIBRARIES . '/bootstrap.php';
    require_once \dirname(__DIR__) . '/harness/MailOff.php';
    // Set as a suite sets its stand-in, which is no application of Joomla's type.
    (new \ReflectionProperty(\Joomla\CMS\Factory::class, 'application'))->setValue(null, new class () {
        /** A stand-in's own call, as a suite's application has. */
        public function getName(): string
        {
            return 'stand-in';
        }
    });

    try {
        MailOff::engage();
        $said = ['engaged' => true, 'mailonline' => \Joomla\CMS\Factory::getContainer()->get('config')->get('mailonline')];
    } catch (\Throwable $e) {
        $said = ['engaged' => $e::class . ': ' . $e->getMessage()];
    }

    echo json_encode($said) . "\n";
    exit(0);
}

// ── what PHP loaded, for [MO4] ──────────────────────────────────────────────
if (isset($options['loaded'])) {
    $extensions = get_loaded_extensions();
    sort($extensions);
    echo json_encode(['extensions' => $extensions, 'ini' => array_values(array_filter(array_map('trim', explode(',', (string) php_ini_scanned_files()))))], JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

// ── [MO5]: the first class asked for once Joomla's container stands, which a loader after SuiteStart's defines ───
if (isset($options['next'])) {
    \define('_JEXEC', 1);
    \define('JPATH_BASE', $docroot . '/administrator');
    \define('JDEBUG', false);
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
    class_alias((new class () {
        public $dbtype = 'sqlite';
        public $db = ':memory:';
        public $dbprefix = 'x_';
        public $mailonline = 1;
        public $secret = 'mail-off-suite';
    })::class, 'JConfig');
    $probe = (string) $options['next'];
    file_put_contents($probe, "<?php\nfinal class MailOffSuiteNextProbe\n{\n}\n");
    // The probe's loader right after SuiteStart's, as Joomla's own loader stands after it in a request's process: the
    // loaders after SuiteStart's are taken off and put back after the probe's.
    $loaders = spl_autoload_functions();
    $at = 0;

    foreach ($loaders as $index => $loader) {
        if ($loader instanceof \Closure && str_ends_with((string) (new ReflectionFunction($loader))->getFileName(), '/harness/SuiteStart.php')) {
            $at = $index + 1;
        }
    }

    $after = \array_slice($loaders, $at);
    array_map('spl_autoload_unregister', $after);
    spl_autoload_register(static function (string $class) use ($probe): void {
        if ($class === 'MailOffSuiteNextProbe') {
            require $probe;
        }
    });
    array_map('spl_autoload_register', $after);
    // MailOff and every class it reaches loaded before the container stands, as in a REST request's process: engaging
    // it then asks PHP for no class of its own, so the probe's is the only class asked for while the loader looks.
    require_once \dirname(__DIR__) . '/harness/MailOff.php';
    $container = (new ReflectionMethod(\Joomla\CMS\Factory::class, 'createContainer'))->invoke(null);
    $container->get('config');
    \Joomla\CMS\Factory::$container = $container;
    $found = class_exists('MailOffSuiteNextProbe');
    echo json_encode(['found' => $found, 'engaged' => $container->get(\Joomla\CMS\Mail\MailerFactoryInterface::class) instanceof \MailOffMailers]) . "\n";
    exit(0);
}

// ── [MO8]: Joomla's classes through Composer's loader alone, on a site with a configuration.php ─────────────────────
if (isset($options['composer'])) {
    \define('_JEXEC', 1);
    \define('JPATH_BASE', $options['composer'] . '/administrator');
    require $options['composer'] . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/vendor/autoload.php';
    \Joomla\CMS\Factory::getContainer();
    // A class asked for after it, as the suite's first class of the component is.
    class_exists('MailOffSuiteNoSuchClassFive');
    echo json_encode(['ran' => true, 'engaged' => class_exists('MailOff', false)]) . "\n";
    exit(0);
}

// ── [MO7]: a site whose configuration Joomla's service loads itself (configuration.php in the site's root) ──────────
if (isset($options['site'])) {
    \define('_JEXEC', 1);
    \define('JPATH_BASE', $options['site'] . '/administrator');
    require $options['site'] . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
    $read = (string) \Joomla\CMS\Factory::getContainer()->get('config')->get('secret');
    // A class asked for after it, as any process asks for one.
    class_exists('MailOffSuiteNoSuchClassThree');
    echo json_encode(['read' => $read, 'engaged' => class_exists('MailOff', false)]) . "\n";
    exit(0);
}

// ── [MO6]: a suite's stand-in of Joomla's Factory, and a container with no configuration ───────────────────────
if (isset($options['standin'])) {
    if (str_ends_with($options['standin'], '.php')) {
        // The stand-in a suite that runs without Joomla declares (written by the suite in its own folder, so no tool
        // reads it for Joomla's): no container of Joomla's.
        require $options['standin'];
    } else {
        \define('_JEXEC', 1);
        \define('JPATH_BASE', $docroot . '/administrator');
        require $docroot . '/administrator/includes/defines.php';
        require JPATH_LIBRARIES . '/bootstrap.php';
        \Joomla\CMS\Factory::$container = new \Joomla\DI\Container();
    }

    // Two classes asked for after it: the line is said once.
    $asked = [class_exists('MailOffSuiteNoSuchClassOne'), class_exists('MailOffSuiteNoSuchClassTwo')];
    echo json_encode(['ran' => true, 'asked' => $asked, 'engaged' => class_exists('MailOff', false)]) . "\n";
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

    // The component's settings, which the shop's mailer reads its Reply-To from: Joomla would read them from the
    // database, and this process has none.
    require_once \dirname(__DIR__) . '/harness/Components.php';
    Components::set(['com_alfa' => new \Joomla\CMS\Component\ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}'])]);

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
ProcessEnd::folder($root);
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

// ── MO5 ─────────────────────────────────────────────────────────────────────
echo "MO5 the loader SuiteStart puts first leaves the next one working\n";
$next = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'next=' . $root . '/next-probe.php'], cwd: $root, timeout: 60);
$check('[MO5] ★ the first class asked for once the container stands, which a loader after SuiteStart\'s defines, is found; MailOff engaged', [$next['code'], $first($next['output'])], [
    0, ['found' => true, 'engaged' => true],
]);

// ── MO6 ─────────────────────────────────────────────────────────────────────
echo "MO6 a stand-in Factory, and a container with no configuration\n";
$standIns = [];

file_put_contents($root . '/stand-in-factory.php', implode("\n", ['<?php', 'namespace Joomla\\CMS;', '', 'final class Factory', '{', '    public static ?object $application = null;', '}', '']));

foreach (['factory' => 'its Joomla\\CMS\\Factory is a stand-in, with no Joomla container', 'container' => 'its container holds no Joomla configuration'] as $mode => $why) {
    $ran = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'standin=' . ($mode === 'factory' ? $root . '/stand-in-factory.php' : $mode)], cwd: $root, timeout: 60);
    $lines = array_values(array_filter(explode("\n", trim($ran['output'])), static fn (string $line): bool => str_starts_with($line, 'MailOff was not engaged')));
    $answer = array_values(array_filter(explode("\n", trim($ran['output'])), static fn (string $line): bool => str_starts_with($line, '{')));
    $standIns[$mode] = [$ran['code'], json_decode((string) ($answer[0] ?? ''), true), $lines];
    $wantStandIns[$mode] = [0, ['ran' => true, 'asked' => [false, false], 'engaged' => false], ['MailOff was not engaged in this process: ' . $why . ', so it has no Joomla mailer to stop.']];
}

$check('[MO6] ★ both run to their end under SuiteStart, MailOff not engaged, one line saying why, once', $standIns, $wantStandIns);

// ── MO7 ─────────────────────────────────────────────────────────────────────
echo "MO7 a site whose configuration Joomla's own service loads\n";
// A site of the suite's own: the docroot's folders as links, and a configuration.php of its own (no database is asked).
$site = $root . '/site';
mkdir($site, 0700);

foreach (array_diff(scandir($docroot) ?: [], ['.', '..', 'configuration.php']) as $entry) {
    symlink($docroot . '/' . $entry, $site . '/' . $entry);
}

file_put_contents($site . '/configuration.php', "<?php\nclass JConfig\n{\n    public \$dbtype = 'mysqli';\n    public \$host = '127.0.0.1:1';\n    public \$db = 'none';\n    public \$dbprefix = 'x_';\n    public \$secret = 'mail-off-suite-site';\n}\n");
$onSite = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'site=' . $site], cwd: $root, timeout: 60);
$check('[MO7] ★ the configuration Joomla\'s service loads is read under SuiteStart, and MailOff is engaged at the next class', [$onSite['code'], $first($onSite['output'])], [
    0, ['read' => 'mail-off-suite-site', 'engaged' => true],
]);

// ── MO8 ─────────────────────────────────────────────────────────────────────
echo "MO8 Joomla's classes through Composer's loader alone\n";
$unbooted = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'composer=' . $site], cwd: $root, timeout: 60);
$check('[MO8] ★ runs to its end under SuiteStart, MailOff not engaged, one line saying why', [
    $unbooted['code'],
    json_decode((string) (array_values(array_filter(explode("\n", trim($unbooted['output'])), static fn (string $line): bool => str_starts_with($line, '{')))[0] ?? ''), true),
    array_values(array_filter(explode("\n", trim($unbooted['output'])), static fn (string $line): bool => str_starts_with($line, 'MailOff was not engaged'))),
], [0, ['ran' => true, 'engaged' => false], ['MailOff was not engaged in this process: Joomla\'s libraries are not booted (no JLoader), so it has no Joomla mailer to stop.']]);

// ── MO9 ─────────────────────────────────────────────────────────────────────
echo "MO9 a suite's stand-in application\n";
$standIn = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'application=1'], cwd: $root, timeout: 60);
$check('[MO9] ★ MailOff engages with a stand-in application that keeps no configuration: mail off in the container\'s, nothing asked of the stand-in', [
    $standIn['code'], json_decode((string) (array_values(array_filter(explode("\n", trim($standIn['output'])), static fn (string $line): bool => str_starts_with($line, '{')))[0] ?? ''), true),
], [0, ['engaged' => true, 'mailonline' => false]]);

echo "\nmail off: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
