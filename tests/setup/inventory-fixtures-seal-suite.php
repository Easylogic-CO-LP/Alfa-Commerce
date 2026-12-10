<?php

/**
 * The inventory fixtures write in this process's copies, under the seal, and say in one place whether the run reached
 * the shop (tests/harness/InventoryFixtures.php).
 *
 *   IS1 ★ hold() holds the orders with the catalogue (HeldOrders), the taxes and the discounts (HeldRules); begin()
 *       holds them, then seals (ProcessSeam::seal()); the fixture opens no transaction anywhere.
 *   IS2 ★ begin() and hold() are refused inside a transaction; nothing is held and nothing sealed when they are.
 *   IS3 ★ off a run the constructor holds the copies before any row is written, so no fixture row is ever one of the
 *       shop's own tables: nothing is left to sweep.
 *   IS4 ★ an address is made only where the address table is the run's: off a run it is refused before any statement,
 *       naming the suite, and nothing is written, a site laid fresh for the run no other place (the fixtures read no
 *       DisposableSite); on a run it is made before begin(); while sealed it is refused and nothing is written.
 *   IS5 ★ end() is refused without begin(); it lifts the seal and throws, naming each, when ProcessSeam::untouched()
 *       counted anything; when it counted nothing it returns.
 *   IS6 ★ teardown() lifts the seal and writes nothing, and nothing is kept for the process's end.
 *   IS7 ★ a live fixture (a published category, an enabled location, a claimable obligation, an order out of the
 *       trash) is a row of the copies or of a run's tables: nothing refuses it for the shop's sake.
 *   IS8   the fixture has no rollback(), commit() or inTransaction(), and no suite calls them on one.
 *
 * The fixture is made without its constructor, on SQLite in memory, which holds the address table (alfa_user_info);
 * the seam's state, and the run's for IS4 (harness IsolatedRun), are set and read through reflection and put back
 * after each arm. No site's database is reached.
 *
 *   php tests/setup/inventory-fixtures-seal-suite.php joomla=<docroot>     (from the repository)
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

if (!is_file($docroot . '/administrator/includes/defines.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';

// The component's classes, from the repository or from an installed component.
$component = \dirname(__DIR__, 2);
$admin = is_dir($component . '/administrator/src') ? $component . '/administrator/src' : $component . '/src';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $admin);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', is_dir($component . '/site/src') ? $component . '/site/src' : \dirname($component, 3) . '/components/com_alfa/src');

require_once \dirname(__DIR__) . '/harness/InventoryFixtures.php';
require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';

use Joomla\Database\DatabaseInterface;
use Joomla\Database\Sqlite\SqliteDriver;

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

/** SQLite in memory holding the shop's address table, the one real table the fixture writes. */
$database = static function (): SqliteDriver {
    $db = new SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']);
    $db->setQuery('CREATE TABLE x_alfa_user_info (id INTEGER PRIMARY KEY AUTOINCREMENT, id_user INTEGER NOT NULL DEFAULT 0, name TEXT)')->execute();

    return $db;
};

/** A fixture on the database, without its constructor (which asks the run's own Super User of a site). */
$fixture = static function (DatabaseInterface $db): InventoryFixtures {
    $fx = (new \ReflectionClass(InventoryFixtures::class))->newInstanceWithoutConstructor();
    $given = ['db' => $db, 'token' => 'ISseal', 'pid' => (new \ReflectionMethod(InventoryFixtures::class, 'processId'))->invoke(null), 'superUserId' => 0];

    foreach ($given as $name => $value) {
        (new \ReflectionProperty(InventoryFixtures::class, $name))->setValue($fx, $value);
    }

    return $fx;
};

/** A private property of the fixture, read or set. */
$state = static function (InventoryFixtures $fx, string $name, mixed ...$value): mixed {
    return (function () use ($name, $value): mixed {
        if ($value !== []) {
            $this->{$name} = $value[0];
        }

        return $this->{$name};
    })->call($fx);
};

/** A private static of the seam, read or set. */
$seam = static function (string $name, mixed ...$value): mixed {
    $property = new \ReflectionProperty(ProcessSeam::class, $name);

    if ($value !== []) {
        $property->setValue(null, $value[0]);
    }

    return $property->getValue();
};

/** What a call throws: its class and whether its message holds the words, or null when it returns. */
$thrown = static function (callable $call, string $words): ?array {
    try {
        $call();
    } catch (\Throwable $e) {
        return [\get_class($e), str_contains($e->getMessage(), $words)];
    }

    return null;
};

$addresses = static fn (SqliteDriver $db): int => (int) $db->setQuery('SELECT COUNT(*) FROM x_alfa_user_info')->loadResult();

/** A method's code as written, its comments taken out. */
$source = (string) file_get_contents(\dirname(__DIR__) . '/harness/InventoryFixtures.php');
$code = static function (string $method) use ($source): string {
    $reflected = new \ReflectionMethod(InventoryFixtures::class, $method);
    $lines = \array_slice(explode("\n", $source), $reflected->getStartLine() - 1, $reflected->getEndLine() - $reflected->getStartLine() + 1);

    return (string) preg_replace('#//[^\n]*#', '', implode("\n", $lines));
};
$withoutComments = static function (string $php): string {
    $kept = '';

    foreach (token_get_all($php) as $token) {
        $kept .= \is_array($token) ? (\in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]) : $token;
    }

    return $kept;
};

echo "The inventory fixtures, in the copies and under the seal\n" . str_repeat('=', 70) . "\n";

// ── IS1 ─────────────────────────────────────────────────────────────────────
echo "IS1 hold() holds the kits, begin() holds them and seals, and no transaction is opened\n";
$hold = $code('hold');
$begin = $code('begin');
$at = static fn (string $needle): int => ($found = strpos($begin, $needle)) === false ? -1 : $found;
$check('IS1 ★ hold() holds the orders with the catalogue, the taxes and the discounts', [
    str_contains($hold, 'HeldOrders::engage($this->db)'),
    str_contains($hold, "HeldRules::engage(\$this->db, 'tax')"),
    str_contains($hold, "HeldRules::engage(\$this->db, 'discount')"),
], [true, true, true]);
$check('IS1 ★ begin() holds them, then seals', [$at('$this->hold()') > 0, $at('ProcessSeam::seal()') > $at('$this->hold()')], [true, true]);
$check('IS1 ★ the fixture opens no transaction anywhere', substr_count($withoutComments($source), 'transactionStart('), 0);

// ── IS2 ─────────────────────────────────────────────────────────────────────
echo "IS2 begin() refused\n";
$db = $database();
$fx = $fixture($db);
$db->transactionStart();
$check('IS2 ★ inside a transaction', $thrown(static fn () => $fx->begin(), 'inside a transaction'), [\LogicException::class, true]);
$check('IS2 ★ and so is hold(), which the constructor calls', $thrown(static fn () => (function (): void {
    $this->hold();
})->call($fx), 'outside a transaction'), [\LogicException::class, true]);
$db->transactionRollback();
$check('IS2 nothing is held and nothing sealed when they are refused', [$state($fx, 'held'), $fx->begun(), $seam('sealed'), ProcessSeam::holds('alfa_orders')], [false, false, false, false]);

// ── IS3 ─────────────────────────────────────────────────────────────────────
echo "IS3 the copies, from the first row\n";
$built = $code('__construct');
$check('IS3 ★ off a run the constructor holds the copies, its last step, before any row is written', [
    str_contains($built, 'if (!OwnRows::onRun()) {'), str_contains($built, '$this->hold();'),
    preg_match('/insertObject|setQuery|->execute\(/', $built),
], [true, true, 0]);
$check('IS3 ★ no fixture row is the shop\'s, so nothing sweeps one', [
    str_contains($source, '$shopRows'), str_contains($source, 'function touched('),
    array_values(array_filter(get_class_methods(InventoryFixtures::class), static fn (string $method): bool => str_starts_with($method, 'sweep'))),
], [false, false, []]);

// ── IS4 ─────────────────────────────────────────────────────────────────────
echo "IS4 the run's addresses\n";
/** The run this process is on, as IsolatedRun keeps it: set for an arm and put back. */
$onRun = static function (?array $run): void {
    (new \ReflectionProperty(IsolatedRun::class, 'run'))->setValue(null, $run);
};
$fx = $fixture($db);
$watch = new \Joomla\Database\Monitor\DebugMonitor();
$db->setMonitor($watch);
$refused = $thrown(static fn () => $fx->address(['id_user' => 0, 'name' => 'IS off a run']), 'inventory-fixtures-seal-suite.php would make an address in the shop\'s own alfa_user_info');
$db->setMonitor(null);
$statements = $watch->getLogs();
$check('IS4 ★ off a run: refused before any statement, naming the suite, nothing written',
    [$refused, $statements, $addresses($db)], [[\LogicException::class, true], [], 0]);
$check('IS4 ★ a site laid fresh for the run is no other place: the fixtures read no DisposableSite', str_contains($source, 'DisposableSite'), false);
$onRun(['site' => 'x_', 'prefix' => 'zseal123456_']);

try {
    $id = $fx->address(['id_user' => 0, 'name' => 'IS address']);
    $check('IS4 ★ on a run it is made, before begin(), a row of the run\'s table', [$id > 0, $addresses($db)], [true, 1]);
    $state($fx, 'begun', true);
    $check('IS4 ★ refused while sealed', $thrown(static fn () => $fx->address(['id_user' => 0, 'name' => 'IS sealed']), 'before begin()'), [\LogicException::class, true]);
    $check('IS4 ★ and nothing is written', $addresses($db), 1);
} finally {
    $onRun(null);
}

// ── IS5 ─────────────────────────────────────────────────────────────────────
echo "IS5 end()\n";
$check('IS5 ★ refused without begin()', $thrown(static fn () => $fixture($db)->end(), 'without begin()'), [\LogicException::class, true]);
$refusal = 'a statement the seal refused, before it ran: it reaches x_users, which this process holds no copy of';
$seam('real', $database());
$seam('refused', [$refusal]);
$seam('sealed', true);
$said = $thrown(static fn () => $fx->end(), $refusal);
$check('IS5 ★ it lifts the seal', [$fx->begun(), $seam('sealed')], [false, false]);
$check('IS5 ★ and throws, naming what untouched() counted', $said, [\RuntimeException::class, true]);
$seam('refused', []);
$fx = $fixture($db);
$state($fx, 'begun', true);
$seam('real', $database());
$check('IS5 ★ with nothing counted it returns', $thrown(static fn () => $fx->end(), ''), null);

// ── IS6 ─────────────────────────────────────────────────────────────────────
echo "IS6 the teardown\n";
$fx = $fixture($db);
$state($fx, 'held', true);
$state($fx, 'begun', true);
$seam('sealed', true);
$pending = ProcessEnd::pending();
$fx->teardown();
$check('IS6 ★ it lifts the seal', [$fx->begun(), $seam('sealed')], [false, false]);
$check('IS6 ★ and writes nothing, nor keeps anything for the process\'s end', [preg_match_all('/DELETE|insertObject|->execute\(|setQuery\(/', $code('teardown')), ProcessEnd::pending() - $pending, str_contains($source, 'ProcessEnd::')], [0, 0, false]);

// ── IS7 ─────────────────────────────────────────────────────────────────────
echo "IS7 a live fixture\n";
$check('IS7 ★ nothing refuses a live fixture for the shop\'s sake: a category, a location, an obligation, an order\'s status', [
    str_contains($source, 'function assertNotLive('),
    array_values(array_filter(['category', 'location', 'setLocationState', 'effectObligation', 'orderStatus'], static fn (string $method): bool => str_contains($code($method), '$this->held'))),
], [false, []]);

// ── IS8 ─────────────────────────────────────────────────────────────────────
echo "IS8 the transaction's methods are gone\n";
$check('IS8 the fixture has no rollback(), commit() or inTransaction()', array_values(array_filter(['rollback', 'commit', 'inTransaction'], static fn (string $method): bool => method_exists(InventoryFixtures::class, $method))), []);
$callers = [];

foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__), \FilesystemIterator::SKIP_DOTS)) as $file) {
    $text = $file->isFile() && str_ends_with($file->getFilename(), '-suite.php') ? (string) file_get_contents($file->getPathname()) : '';

    if (preg_match_all('/(\$\w+)\s*=\s*new InventoryFixtures\b/', $text, $made) > 0) {
        foreach (array_unique($made[1]) as $variable) {
            if (preg_match('/' . preg_quote($variable, '/') . '->(rollback|commit|inTransaction)\(/', $text) === 1) {
                $callers[] = $file->getFilename();
            }
        }
    }
}

$check('IS8 no suite calls them on a fixture', $callers, []);

echo "\ninventory fixtures seal: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
