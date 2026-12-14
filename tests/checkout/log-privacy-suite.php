<?php

/**
 * NO CUSTOMER DATA GOES TO A LOG: A LINE SAYS WHAT HAPPENED AND NAMES RECORDS BY THEIR IDS.
 *
 * With a checkout field set to Unique, every order placement wrote everything the customer typed (name, e-mail, phone,
 * address) to administrator/logs/com_alfa_orders.php, and the statement of the check with the values in it, at debug
 * level, which Alfa Commerce's logs took always. The check now writes nothing of them, a database's refusal that quotes
 * a value reaches a log with <value> in its place, a failed search names its words' length alone, and the logs take
 * debug lines only while Joomla's Debug System is on.
 *
 *   [PL1] ★ a placement's customer details with two Unique fields, saved by a logged-in customer (the placement's
 *         saveUserInfo(), run on SQLite, every line of every log at every level caught): the details are saved and no
 *         line holds a value the customer typed.
 *   [PL2] ★ the same with a phone another customer already holds: the placement refuses it, the customer is told which
 *         field, the log line names the field alone, and no line holds a value the customer typed.
 *   [PL3] ★ a refusal of the database that quotes the value (MySQL's own duplicate entry, raised on the details'
 *         write): the line says the save failed, with <value> where the database quoted it; ErrorText::of(), the one
 *         rule every failure's text goes through on its way to a log, hides the value of a duplicate entry (MySQL,
 *         MariaDB, PostgreSQL) and of an incorrect or truncated one, and keeps every other text as it was.
 *   [PL7] ★ a mail server's refusal names the recipient: ErrorText::of() answers it with <address>, for an address
 *         in quotes, in angle brackets, in Greek letters, inside a page's address and escaped there; the accounts and
 *         addresses its other rules cover read as they did, and no writer of the package takes an address out itself.
 *   [PL4] ★ Joomla's debug decides: with Debug System off the logs of Alfa Commerce take every level but debug, with it
 *         on every level (each run in a process of its own, as JDEBUG is a constant); the system plugin's own log
 *         keeps every level, as its own Debug log switch decides its debug lines; every registration in the package
 *         that writes a file of Alfa Commerce takes the same levels.
 *   [PL5] ★ a failed search (the catalogue search's products read, its model refused) logs the length of the words,
 *         never the words; every log line of the search service names the words through their length alone.
 *   [PL6] no log call in the package writes a whole set of values (json_encode, print_r, var_export or serialize of a
 *         variable), the checkout's submitted details or a statement's text, but the ones read here: each holds a
 *         state, ids or counts.
 *
 *   [PL8] ★ no log line is made from a language key: a process that loaded no language (a task, the console) writes the
 *         key itself, and an administrator in Greek writes Greek. The order e-mails' line says the order, the status and
 *         the cleaned reason in English; every other log call of the package takes its words from no key, but the four
 *         that show Joomla's own refusal on the screen through its jerror log.
 *
 * Joomla is not booted. The component's files are loaded from the repository, or from an installed site; the words are
 * their keys (a stand-in of Text); the database is SQLite in memory with the real statements, the check's MySQL union
 * of parenthesised selects read as SQLite's selects from subqueries, the same members, and a write of the details
 * refused with MySQL's own text when [PL3] asks for it. Nothing is written to a shop.
 *
 *   php tests/checkout/log-privacy-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/log-privacy-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Joomla\CMS\Language {
    // The words: each key as itself, a sentence with its values after it.
    final class Text
    {
        public static function _($key, $jsSafe = false, $interpretBackSlashes = true, $script = false): string
        {
            return (string) $key;
        }

        public static function sprintf($key, ...$values): string
        {
            return $key . ':' . implode('|', array_map('strval', $values));
        }
    }
}

namespace {
    PHP_SAPI === 'cli' or exit;

    define('_JEXEC', 1);

    $options = [];

    foreach (\array_slice($argv, 1) as $argument) {
        [$name, $value] = explode('=', $argument, 2) + [1 => ''];
        $options[$name] = $value;
    }

    // [PL4]'s own process: Joomla's debug as asked, before anything reads it.
    if (($options['part'] ?? '') === 'levels') {
        \define('JDEBUG', ($options['debug'] ?? '') === '1');
    }

    $docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

    if (!is_file($docroot . '/libraries/vendor/autoload.php')) {
        fwrite(STDERR, "No Joomla vendor folder under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
        exit(2);
    }

    if (!class_exists(PDO::class) || !\in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        fwrite(STDERR, "PHP's pdo_sqlite is needed: the statements are run on SQLite in memory.\n");
        exit(2);
    }

    $loader = require $docroot . '/libraries/vendor/autoload.php';
    // The repository's root, or the installed component's administrator folder, which holds the tests.
    $root = \dirname(__DIR__, 2);
    $installed = !is_dir($root . '/administrator/src');
    // Where a file named by its place in the repository is: there, or where Joomla installs it.
    $path = static function (string $file) use ($root, $installed, $docroot): string {
        if (!$installed) {
            return $root . '/' . $file;
        }

        return match (true) {
            str_starts_with($file, 'administrator/') => $root . '/' . substr($file, \strlen('administrator/')),
            str_starts_with($file, 'site/') => $docroot . '/components/com_alfa/' . substr($file, \strlen('site/')),
            str_starts_with($file, 'api/') => $docroot . '/api/components/com_alfa/' . substr($file, \strlen('api/')),
            default => $root . '/' . $file,
        };
    };
    $loader->addPsr4('Alfa\\Component\\Alfa\\Administrator\\', $path('administrator/src'));
    $loader->addPsr4('Alfa\\Component\\Alfa\\Site\\', $path('site/src'));
    $loader->addPsr4('Alfa\\Component\\Alfa\\Api\\', $path('api/src'));
    \define('JPATH_ROOT', $docroot);
    \define('JPATH_ADMINISTRATOR', $docroot . '/administrator');
    \define('JPATH_SITE', $docroot);

    require_once $path('tests/harness/HeadlessChrome.php');
    require_once $path('tests/harness/InstallCompare.php');

    use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
    use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
    use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
    use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
    use Alfa\Component\Alfa\Administrator\Service\Search\CatalogSearchService;
    use Alfa\Component\Alfa\Administrator\Service\Search\SearchIntent;
    use Alfa\Component\Alfa\Site\Service\Checkout\OrderPlacement;
    use Joomla\CMS\Application\CMSApplicationInterface;
    use Joomla\CMS\Application\SiteApplication;
    use Joomla\CMS\Factory;
    use Joomla\CMS\Log\Log;
    use Joomla\CMS\Log\LogEntry;
    use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
    use Joomla\CMS\User\User;
    use Joomla\Database\DatabaseInterface;
    use Joomla\Database\Exception\ExecutionFailureException;
    use Joomla\Input\Input;

    // [PL4]'s own process: the levels each category's file logger takes, as Joomla's logger finds them.
    if (($options['part'] ?? '') === 'levels') {
        $answer = [];

        try {
            AlfaLog::register();
            $instance = (new \ReflectionProperty(Log::class, 'instance'))->getValue();
            $find = new \ReflectionMethod(Log::class, 'findLoggers');
            $answer = [
                'priorities' => AlfaLog::priorities(),
                'debug com_alfa.orders' => \count($find->invoke($instance, Log::DEBUG, 'com_alfa.orders')),
                'warning com_alfa.orders' => \count($find->invoke($instance, Log::WARNING, 'com_alfa.orders')),
                'debug com_alfa.errors' => \count($find->invoke($instance, Log::DEBUG, 'com_alfa.errors')),
                'debug alfa_sync' => \count($find->invoke($instance, Log::DEBUG, 'alfa_sync')),
            ];
        } catch (\Throwable $e) {
            $answer = ['threw' => $e::class . ': ' . $e->getMessage()];
        }

        echo json_encode($answer), "\n";
        exit(0);
    }

    /**
     * SQLite in memory. The Unique check's MySQL union of parenthesised selects, each with its LIMIT, is read as SQLite's
     * union of selects from those same subqueries; a write of the customer's details is refused with the text set here,
     * as MySQL would refuse it, when a check asks for it.
     */
    final class LogPrivacyDatabase extends \Joomla\Database\Sqlite\SqliteDriver
    {
        public ?string $refusal = null;

        public function setQuery($query, $offset = 0, $limit = 0)
        {
            if (\is_string($query) && str_starts_with(ltrim($query), '(SELECT ')) {
                $query = (string) preg_replace('/\((SELECT .*? LIMIT 1)\)/s', 'SELECT * FROM ($1)', $query);
            }

            return parent::setQuery($query, $offset, $limit);
        }

        public function execute()
        {
            if ($this->refusal !== null && preg_match('/^\s*INSERT INTO\s+\S*alfa_user_info/i', (string) $this->sql)) {
                throw new ExecutionFailureException((string) $this->sql, $this->refusal, 1062);
            }

            return parent::execute();
        }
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
    // What a check reads, or why it could not be read: a build without the fix fails the check, it does not stop the run.
    $try = static function (callable $read): mixed {
        try {
            return $read();
        } catch (\Throwable $e) {
            return 'threw ' . $e::class . ': ' . $e->getMessage();
        }
    };

    echo "No customer data goes to a log\n" . str_repeat('=', 70) . "\n";

    // Every line of every log, at every level: one logger with no category takes them all.
    $lines = [];
    Log::addLogger(['logger' => 'callback', 'callback' => static function (LogEntry $entry) use (&$lines): void {
        $lines[] = [(int) $entry->priority, (string) $entry->category, (string) $entry->message];
    }], Log::ALL);
    // The lines that hold one of the values given, whole or in part of a line.
    $holding = static function (array $values) use (&$lines): array {
        return array_values(array_filter($lines, static function (array $line) use ($values): bool {
            foreach ($values as $value) {
                if (str_contains($line[2], $value)) {
                    return true;
                }
            }

            return false;
        }));
    };

    // The shop, on SQLite: the checkout's fields, two of them Unique, the customers' details and the orders.
    $lite = new LogPrivacyDatabase(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']);
    $container = new \Joomla\DI\Container();
    $container->share(DatabaseInterface::class, $lite);
    $container->share('DatabaseDriver', $lite);
    Factory::$container = $container;

    foreach ([
        'CREATE TABLE x_alfa_form_fields (id INTEGER PRIMARY KEY, field_name TEXT NOT NULL, role TEXT, `unique` INTEGER DEFAULT 0, state INTEGER DEFAULT 1)',
        "INSERT INTO x_alfa_form_fields VALUES (1, 'name', 'name', 0, 1), (2, 'email', 'email', 1, 1), (3, 'phone', 'phone', 1, 1), (4, 'address', 'address', 0, 1)",
        'CREATE TABLE x_alfa_user_info (id INTEGER PRIMARY KEY AUTOINCREMENT, id_user INTEGER NOT NULL DEFAULT 0, name TEXT, email TEXT, phone TEXT, address TEXT)',
        'CREATE TABLE x_alfa_orders (id INTEGER PRIMARY KEY, id_address_delivery INTEGER, id_address_invoice INTEGER)',
    ] as $statement) {
        $lite->setQuery($statement)->execute();
    }

    // The placement as the storefront makes it for a logged-in customer, down to what saving the details reads.
    // Joomla's site application, made without its request, with a session of its own in memory: what the customer
    // is told is its message queue.
    $app = (new \ReflectionClass(SiteApplication::class))->newInstanceWithoutConstructor();
    $app->setSession(new \Joomla\Session\Session(new \Joomla\Session\Storage\RuntimeStorage()));
    $told = static fn (): array => array_map(static fn (array $message): array => [$message['message'], $message['type']], $app->getMessageQueue(true));
    $placementFor = static function (int $userId) use ($lite, $app): OrderPlacement {
        $customer = new User();
        $customer->id = $userId;
        $placement = (new \ReflectionClass(OrderPlacement::class))->newInstanceWithoutConstructor();

        foreach (['db' => $lite, 'app' => $app, 'user' => $customer, 'subject' => CartSubject::shopper($customer)] as $property => $value) {
            (new \ReflectionProperty(OrderPlacement::class, $property))->setValue($placement, $value);
        }

        return $placement;
    };
    $save = static fn (OrderPlacement $placement, array $data): mixed => (new \ReflectionMethod(OrderPlacement::class, 'saveUserInfo'))->invoke($placement, $data);
    $details = ['name' => 'Eleni Dokimi', 'email' => 'eleni.dokimi@example.invalid', 'phone' => '+30 699 000 1717', 'address' => 'Odos Dokimis 17'];

    echo "\nPL1 a placement with Unique fields\n";
    $lines = [];
    $saved = $try(static fn (): mixed => $save($placementFor(42), $details));
    $check('[PL1] ★ the details of customer #42 are saved, the account\'s e-mail left to the account', $try(static fn (): array => [
        \is_object($saved) && (int) $saved->id > 0,
        (array) $lite->setQuery('SELECT id_user, name, email, phone, address FROM x_alfa_user_info')->loadAssoc(),
    ]), [true, ['id_user' => 42, 'name' => 'Eleni Dokimi', 'email' => null, 'phone' => '+30 699 000 1717', 'address' => 'Odos Dokimis 17']]);
    $check('[PL1] ★ no line of any log, at any level, holds a value the customer typed', $holding(array_values($details)), []);

    echo "\nPL2 a Unique value another customer holds\n";
    $lite->setQuery("INSERT INTO x_alfa_user_info (id_user, name, email, phone, address) VALUES (7, 'Another', 'another@example.invalid', '+30 699 000 2828', 'Elsewhere 1')")->execute();
    $taken = ['phone' => '+30 699 000 2828'] + $details;
    $lines = [];
    $told();
    $refusing = $placementFor(43);
    $refused = $try(static fn (): mixed => $save($refusing, $taken));
    $check('[PL2] ★ the placement refuses it and tells the customer which field', [$refused, $refusing->getFailures(), $told()], [
        null,
        [['code' => 'COM_ALFA_ORDER_ERROR_FIELD_NOT_UNIQUE', 'params' => ['field' => 'phone']]],
        [['COM_ALFA_ORDER_ERROR_FIELD_NOT_UNIQUE:phone', 'error']],
    ]);
    $check('[PL2] ★ the log line names the field alone', array_values(array_filter($lines, static fn (array $line): bool => $line[0] !== Log::DEBUG)), [
        [Log::WARNING, 'com_alfa.orders', 'Unique field violation(s): phone'],
    ]);
    $check('[PL2] ★ no line of any log, at any level, holds a value the customer typed', $holding(array_values($taken)), []);

    echo "\nPL3 a refusal of the database that quotes the value\n";
    $fresh = ['name' => 'Nikos Dokimos', 'email' => 'nikos.dokimos@example.invalid', 'phone' => '+30 699 000 3939', 'address' => 'Odos Elegxou 3'];
    $lite->refusal = "Duplicate entry '+30 699 000 3939' for key 'idx_phone'";
    $lines = [];
    $refusedByDatabase = $try(static fn (): mixed => $save($placementFor(0), $fresh));
    $lite->refusal = null;
    $check('[PL3] ★ the save fails and its line says so, with <value> where the database quoted the phone', [
        $refusedByDatabase,
        array_values(array_filter($lines, static fn (array $line): bool => $line[0] !== Log::DEBUG)),
    ], [null, [[Log::ERROR, 'com_alfa.orders', "User info save error: Duplicate entry '<value>' for key 'idx_phone'"]]]);
    $check('[PL3] ★ no line of any log, at any level, holds a value the customer typed', $holding(array_values($fresh)), []);
    $check('[PL3] ★ ErrorText::of() hides the value a database quotes: a duplicate entry (MySQL, MariaDB, PostgreSQL), an incorrect or truncated value', $try(static fn (): array => array_map(ErrorText::of(...), [
        "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'eleni@example.invalid-3' for key 'idx_email'",
        "Duplicate entry 'it's, two words' for key 'name'",
        'Key (email)=(eleni@example.invalid) already exists.',
        "Incorrect integer value: '+30 699 000 1717' for column 'phone' at row 1",
        "Truncated incorrect DOUBLE value: 'Odos Dokimis 17'",
    ])), [
        "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '<value>' for key 'idx_email'",
        "Duplicate entry '<value>' for key 'name'",
        'Key (email)=(<value>) already exists.',
        "Incorrect integer value: '<value>' for column 'phone' at row 1",
        "Truncated incorrect DOUBLE value: '<value>'",
    ]);
    $check('[PL3] every other text is kept as it was', $try(static fn (): array => array_map(ErrorText::of(...), [
        "Table 'x_alfa_orders' doesn't exist",
        "Data too long for column 'phone' at row 1",
        'UNIQUE constraint failed: x_alfa_user_info.phone',
    ])), ["Table 'x_alfa_orders' doesn't exist", "Data too long for column 'phone' at row 1", 'UNIQUE constraint failed: x_alfa_user_info.phone']);

    echo "\nPL7 a mail server's refusal that names the recipient\n";
    $check('[PL7] ★ the recipient a mailer\'s failure names is taken out, wherever it stands', $try(static fn (): array => array_map(ErrorText::of(...), [
        'SMTP Error: The following recipients failed: eleni.k+shop@mail.example.invalid: 550 5.1.1 User unknown',
        'Invalid address:  (to): "eleni@example.invalid"',
        '550 <ELENI@EXAMPLE.INVALID>... no such user, eleni@example.invalid.',
        'ελένη@παράδειγμα.ελ refused',
        'GET /orders?email=eleni@example.invalid&next=eleni%40example.invalid failed',
    ])), [
        'SMTP Error: The following recipients failed: <address>: 550 5.1.1 User unknown',
        'Invalid address:  (to): "<address>"',
        '550 <<address>>... no such user, <address>.',
        '<address> refused',
        'GET /orders?email=<address>&next=<address> failed',
    ]);
    $check('[PL7] an account, an address with a user and password and an @ alone read as before', $try(static fn (): array => array_map(ErrorText::of(...), [
        "Access denied for user 'someone'@'10.0.0.5' (using password: YES)",
        'https://someone:hidden9@pay.example.invalid/notify',
        '@media print, 5 @ 2.50 and a @param line',
    ])), [
        "Access denied for user '<user>'@'<host>' (using password: YES)",
        'https://<user>:<secret>@pay.example.invalid/notify',
        '@media print, 5 @ 2.50 and a @param line',
    ]);

    echo "\nPL4 Joomla's debug decides\n";
    $levels = static function (string $debug) use ($docroot): array {
        $output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg('joomla=' . $docroot)
            . ' part=levels debug=' . $debug . ' 2>&1');
        $answer = json_decode(trim((string) strrchr("\n" . trim($output), "\n")), true);

        return \is_array($answer) ? $answer : ['answered' => trim($output)];
    };
    $check('[PL4] ★ Debug System off: the logs of Alfa Commerce take every level but debug; the system plugin\'s log keeps it', $levels('0'), [
        'priorities' => Log::ALL & ~Log::DEBUG,
        'debug com_alfa.orders' => 0,
        'warning com_alfa.orders' => 1,
        'debug com_alfa.errors' => 0,
        'debug alfa_sync' => 1,
    ]);
    $check('[PL4] ★ Debug System on: every level', $levels('1'), [
        'priorities' => Log::ALL,
        'debug com_alfa.orders' => 1,
        'warning com_alfa.orders' => 1,
        'debug com_alfa.errors' => 1,
        'debug alfa_sync' => 1,
    ]);

    // Every registration of a file logger in the package, by file, with the levels it gives: the component's code and
    // the package's own modules and plugins, as its manifest lists them (never another extension the site holds).
    $packageFiles = static function () use ($path, $installed, $root, $docroot): array {
        $files = [];
        $folders = [$path('administrator/src'), $path('site/src'), $path('api/src')];

        foreach (InstallCompare::ownExtensions(root: $installed ? $docroot : $root, repository: !$installed) as $extension) {
            $folders[] = $extension['folder'];
        }

        foreach ($folders as $folder) {
            if (!is_dir($folder)) {
                continue;
            }

            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php' && !str_contains($file->getPathname(), '/tests/')) {
                    $files[] = $file->getPathname();
                }
            }
        }

        sort($files);

        return $files;
    };
    // Each call's arguments, from its opening parenthesis to the one that closes it.
    $calls = static function (string $source, string $opening): array {
        $found = [];
        $offset = 0;

        while (($at = strpos($source, $opening, $offset)) !== false) {
            $depth = 1;
            $end = $at + \strlen($opening);

            while ($end < \strlen($source) && $depth > 0) {
                $depth += match ($source[$end]) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };
                $end++;
            }

            $found[] = (string) preg_replace('/\s+/', ' ', substr($source, $at, $end - $at));
            $offset = $end;
        }

        return $found;
    };
    $registrations = [];

    foreach ($packageFiles() as $file) {
        foreach ($calls((string) file_get_contents($file), 'Log::addLogger(') as $call) {
            if (str_contains($call, "'logger' => 'callback'")) {
                continue; // Lines kept in memory, no file.
            }

            $registrations[basename($file)][] = match (true) {
                str_contains($call, 'priorities()') => 'Joomla\'s debug',
                // AlfaLog's map: each category's levels, read through Joomla's logger above.
                basename($file) === 'AlfaLog.php' && str_contains($call, '$levels') => 'the map\'s, above',
                str_contains($call, 'Log::ALL') => 'every level',
                default => $call,
            };
        }
    }

    ksort($registrations);
    $check('[PL4] ★ every registration that writes a file of Alfa Commerce takes the levels Joomla\'s debug gives; the system plugin\'s own log and the Easy Articles module (errors alone) every level', $registrations, [
        'AlfaInstallerGate.php' => ['Joomla\'s debug'],
        'AlfaLog.php' => ['the map\'s, above'],
        'AlfaSearchHelper.php' => ['Joomla\'s debug'],
        'Alfasync.php' => ['every level'],
        'EasyArticlesHelper.php' => ['every level'],
        'ErrorRecorder.php' => ['Joomla\'s debug'],
        'NotificationHelper.php' => ['Joomla\'s debug'],
        'Plugin.php' => ['Joomla\'s debug'],
    ]);

    echo "\nPL5 a failed search\n";
    $refusingFactory = new class () implements MVCFactoryInterface {
        public function createController($name, $prefix, array $config, CMSApplicationInterface $app, Input $input)
        {
            throw new \RuntimeException('No controller in this run.');
        }

        public function createModel($name, $prefix = '', array $config = [])
        {
            throw new \RuntimeException('No model in this run.');
        }

        public function createView($name, $prefix = '', $type = '', array $config = [])
        {
            throw new \RuntimeException('No view in this run.');
        }

        public function createTable($name, $prefix = '', array $config = [])
        {
            throw new \RuntimeException('No table in this run.');
        }
    };
    $words = 'eleni.dokimi@example.invalid';
    $lines = [];
    $rows = $try(static fn (): mixed => (new \ReflectionMethod(CatalogSearchService::class, 'itemRows'))
        ->invoke(new CatalogSearchService($refusingFactory), $words, 5, false, false, false, SearchIntent::SEARCH));
    $check('[PL5] ★ the products read fails, its line names the length of the words, never the words', [\is_array($rows) ? $rows['rows'] : $rows, $lines], [
        [],
        [[Log::ERROR, 'com_alfa', 'Items search failed | {"keyword_length":' . mb_strlen($words) . ',"error":"No model in this run."}']],
    ]);
    $service = (string) file_get_contents($path('administrator/src/Service/Search/CatalogSearchService.php'));
    $check('[PL5] ★ every log line of the search service names the words through their length alone', array_values(array_filter(
        $calls($service, '$this->log('),
        static fn (string $call): bool => str_contains(str_replace('self::length($keyword)', '', $call), '$keyword'),
    )), []);

    echo "\nPL6 the package's log calls\n";
    $writing = [];

    foreach ($packageFiles() as $file) {
        foreach ($calls((string) file_get_contents($file), 'Log::add(') as $call) {
            if (preg_match('/(json_encode|print_r|var_export|serialize)\(\s*\$\w+|\$this->(deliveryData|billingData)\b|\$(unionQuery|sql|query)\b(?!\s*->)/', $call, $match)) {
                $writing[] = basename($file) . ': ' . $match[0];
            }
        }
    }

    sort($writing);
    $check('[PL6] the log calls that write a set of values or a statement: a lock\'s answer (true, false or null) and the search\'s own line (the error and the words\' length, [PL5])', $writing, [
        'CatalogSearchService.php: json_encode($context',
        'NamedLock.php: var_export($released',
        'OrderMoneyLock.php: var_export($released',
    ]);

    echo "\nPL8 the words of a log line\n";
    $check('[PL8] ★ an order e-mail that was not sent: the order, the status and the cleaned reason, in English with no language loaded', $try(static fn (): mixed => (new \ReflectionMethod(EmailService::class, 'notSentLine'))
        ->invoke(null, 901, 4, ErrorText::of('SMTP Error: The following recipients failed: eleni@example.invalid'))), 'Order #901: the e-mail of status #4 was not sent: SMTP Error: The following recipients failed: <address>');
    $worded = [];

    foreach ([...$packageFiles(), $path('script.php')] as $file) {
        $source = (string) file_get_contents($file);

        foreach (['Log::add(', 'Log::write(', 'Tasks::log(', 'self::log(', '$this->log(', '$this->logWarning(', 'self::maintenanceLog('] as $writer) {
            foreach ($calls($source, $writer) as $call) {
                // $this->log([...]) of a payment or shipping plugin is a row of the order's own history, which staff read
                // on the order's screen in their words: no log file.
                if (str_starts_with($call, '$this->log([')) {
                    continue;
                }

                if (preg_match("/(?<!\\w)Text::\\w+\\(|'(?:COM|PLG|MOD)_ALFA_[A-Z_]+'/", $call) === 1 && !str_contains($call, "'jerror'")) {
                    $worded[] = basename($file) . ': ' . mb_substr($call, 0, 120);
                }
            }
        }
    }

    $check('[PL8] ★ no log call of the package takes its words from a language key', $worded, []);

    echo "\nlog privacy: {$pass} passed, {$fail} failed\n";
    exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: []));
}
