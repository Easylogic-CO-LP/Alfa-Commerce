<?php

/**
 * The inventory fixtures write in this process's copies, under the seal, and say in one place whether the run reached
 * the shop (tests/harness/InventoryFixtures.php).
 *
 *   IS1 ★ begin() holds the orders with the catalogue (HeldOrders), the taxes and the discounts (HeldRules), then seals
 *       (ProcessSeam::seal()); the fixture opens no transaction anywhere.
 *   IS2 ★ begin() is refused inside a transaction, and after a fixture row was written to the shop's own tables, which
 *       the copies would shadow; nothing is held when it is refused.
 *   IS3 ★ a fixture row written before begin() is a row of the shop's own tables; once the copies are held it is not.
 *   IS4 ★ an address of the run's own is a real row, made before begin() and recorded; while sealed it is refused and
 *       nothing is written.
 *   IS5 ★ end() is refused without begin(); it lifts the seal, removes the run's addresses and throws, naming each,
 *       when ProcessSeam::untouched() counted anything; when it counted nothing it returns.
 *   IS6 ★ the teardown of a fixture whose rows are in the copies ends the seal and removes the addresses, and sweeps
 *       nothing.
 *   IS7 ★ a live fixture (a published category, an enabled location, a claimable obligation, an order out of the
 *       trash) is refused before the copies are held, and made once they are.
 *   IS8   the fixture has no rollback(), commit() or inTransaction(), and no suite calls them on one.
 *
 * The fixture is made without its constructor, on SQLite in memory, which holds the one real table it writes
 * (alfa_user_info); the seam's state is set and read through reflection and put back after each arm. No site's
 * database is reached.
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
echo "IS1 begin() holds the kits and seals, and no transaction is opened\n";
$begin = $code('begin');
$at = static fn (string $needle): int => ($found = strpos($begin, $needle)) === false ? -1 : $found;
$check('IS1 ★ begin() holds the orders with the catalogue, the taxes and the discounts', [
    $at('HeldOrders::engage($this->db)') > 0,
    $at("HeldRules::engage(\$this->db, 'tax')") > 0,
    $at("HeldRules::engage(\$this->db, 'discount')") > 0,
], [true, true, true]);
$check('IS1 ★ and seals after them', $at('ProcessSeam::seal()') > max($at('HeldOrders::engage($this->db)'), $at("HeldRules::engage(\$this->db, 'discount')")), true);
$check('IS1 ★ the fixture opens no transaction anywhere', substr_count($withoutComments($source), 'transactionStart('), 0);

// ── IS2 ─────────────────────────────────────────────────────────────────────
echo "IS2 begin() refused\n";
$db = $database();
$fx = $fixture($db);
$db->transactionStart();
$check('IS2 ★ inside a transaction', $thrown(static fn () => $fx->begin(), 'inside a transaction'), [\LogicException::class, true]);
$db->transactionRollback();
$fx = $fixture($db);
$state($fx, 'shopRows', true);
$check('IS2 ★ after a fixture row written to the shop\'s own tables', $thrown(static fn () => $fx->begin(), 'shop\'s own tables'), [\LogicException::class, true]);
$check('IS2 nothing is held and nothing sealed when it is refused', [$state($fx, 'held'), $fx->begun(), $seam('sealed'), ProcessSeam::holds('alfa_orders')], [false, false, false, false]);

// ── IS3 ─────────────────────────────────────────────────────────────────────
echo "IS3 a write before begin()\n";
$touched = static function (InventoryFixtures $fx): void {
    (function (): void {
        $this->touched();
    })->call($fx);
};
$fx = $fixture($db);
$touched($fx);
$check('IS3 ★ a fixture row written before begin() is a row of the shop\'s own tables', $state($fx, 'shopRows'), true);
$fx = $fixture($db);
$state($fx, 'held', true);
$touched($fx);
$check('IS3 ★ once the copies are held it is not', $state($fx, 'shopRows'), false);

// ── IS4 ─────────────────────────────────────────────────────────────────────
echo "IS4 the run's addresses\n";
$fx = $fixture($db);
$id = $fx->address(['id_user' => 0, 'name' => 'IS address']);
$check('IS4 ★ made before begin() as a real row, and recorded', [$id > 0, $addresses($db), $state($fx, 'addresses')], [true, 1, [$id]]);
$state($fx, 'begun', true);
$check('IS4 ★ refused while sealed', $thrown(static fn () => $fx->address(['id_user' => 0, 'name' => 'IS sealed']), 'before begin()'), [\LogicException::class, true]);
$check('IS4 ★ and nothing is written', [$addresses($db), $state($fx, 'addresses')], [1, [$id]]);

// ── IS5 ─────────────────────────────────────────────────────────────────────
echo "IS5 end()\n";
$check('IS5 ★ refused without begin()', $thrown(static fn () => $fixture($db)->end(), 'without begin()'), [\LogicException::class, true]);
$refusal = 'a statement the seal refused, before it ran: it reaches x_users, which this process holds no copy of';
$seam('real', $database());
$seam('refused', [$refusal]);
$seam('sealed', true);
$said = $thrown(static fn () => $fx->end(), $refusal);
$check('IS5 ★ it lifts the seal and removes the run\'s addresses', [$fx->begun(), $seam('sealed'), $addresses($db), $state($fx, 'addresses')], [false, false, 0, []]);
$check('IS5 ★ and throws, naming what untouched() counted', $said, [\RuntimeException::class, true]);
$seam('refused', []);
$fx = $fixture($db);
$state($fx, 'begun', true);
$seam('real', $database());
$check('IS5 ★ with nothing counted it returns', $thrown(static fn () => $fx->end(), ''), null);

// ── IS6 ─────────────────────────────────────────────────────────────────────
echo "IS6 the teardown of a fixture in the copies\n";
$fx = $fixture($db);
$fx->address(['id_user' => 0, 'name' => 'IS teardown']);
$state($fx, 'held', true);
$state($fx, 'begun', true);
$seam('sealed', true);
$removed = $fx->teardown();
$check('IS6 ★ it ends the seal and removes the addresses', [$fx->begun(), $seam('sealed'), $addresses($db), $state($fx, 'addresses')], [false, false, 0, []]);
$check('IS6 ★ and sweeps nothing', [$removed, $state($fx, 'removed')], [[], []]);

// ── IS7 ─────────────────────────────────────────────────────────────────────
echo "IS7 a live fixture\n";
$live = static function (InventoryFixtures $fx): ?array {
    try {
        (function (): void {
            $this->assertNotLive(state: 1, what: 'enabled location');
        })->call($fx);
    } catch (\Throwable $e) {
        return [\get_class($e), str_contains($e->getMessage(), 'after begin()')];
    }

    return null;
};
$fx = $fixture($db);
$check('IS7 ★ refused before the copies are held', $live($fx), [\LogicException::class, true]);
$state($fx, 'held', true);
$check('IS7 ★ made once they are, sealed or not', $live($fx), null);
$check('IS7 ★ a claimable obligation and an order out of the trash ask the same', [
    str_contains($code('effectObligation'), 'if (!$this->held) {'),
    str_contains($code('orderStatus'), 'if (!$this->held) {'),
], [true, true]);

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
