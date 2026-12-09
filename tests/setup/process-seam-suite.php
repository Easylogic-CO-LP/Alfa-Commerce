<?php

/**
 * EVERY PROCESS OF A RUN READS AND WRITES THE RUN'S COPIES, AND THE SUITE READS WHAT EACH ONE WROTE.
 *
 * tests/harness/ProcessSeam.php holds copies of shop tables on a suite's connection; a process the suite starts holds
 * the same copies (adopt()), and what it writes to the runner's tables there, and to any table the suite holds and
 * names with readBack(), it says in its answer (runnerWrites()), which the suite holds in its own copy (carry()).
 * Build 78: every REST request of a suite holding the seam stopped before its application ran, the extensions' classes
 * not yet known where the request's process adopted the seam, and answered nothing; five suites went red at once.
 *
 *   [PS1] ★ a REST request (ApiCall) holds the suite's copies: the bell lists the notice the suite made there; the
 *         request's Mark read is in its answer, the suite holds it (carry()) and reads it in its copy, and the next
 *         request lists the notice as read; the shop's bells hold nothing of the run's
 *   [PS2] ★ a notice a process the suite starts raises (NotificationHelper::push()) is in that process's answer, and
 *         the suite, holding it, counts it in its copy; the shop's bells hold nothing of the run's, and no shop row
 *         changed (ProcessSeam::untouched())
 *   [PS6] ★ a table held beside the runner's is read back once the suite names it (readBack()): before, what a REST
 *         request writes there is not in its answer and carry() refuses it; after, a webhook of the run's copy enabled
 *         over REST is in the answer, held, read enabled by the suite and by the next request, and deleted over REST
 *         it is gone from the suite's copy too; the shop's webhooks hold nothing of the run's, and no shop row changed
 *
 * What the product derives from a table a process holds is held with it (ProcessSeam::DERIVATIONS). The alignment of
 * the price contexts, which every save of a product, a price, a discount or a tax runs, drops every group set and
 * context it no longer reads as held, with their index rows: over a copy that took a membership away it would drop the
 * shop's own.
 *
 *   [PS3] ★ the map is the code's: every table the alignment's code names (PriceIndexSyncService from alignedContexts()
 *         through every method it calls, the lineage of a group PriceContext reads, PlaceTree, the users component's
 *         options) is one the map reads or writes, the runner's own rows, or the products (marked only on a shop with
 *         no prepared context); the map reads none the code does not name; every table a statement there writes is one
 *         the map writes, each statement read; every table whose rows hang on one it writes (a foreign key of the
 *         install SQL) is written with it, and the map writes nothing else
 *   [PS4] copies(): a copy of any table the derivation reads brings every table it writes; one it does not read brings
 *         none
 *   [PS5] ★ every membership taken away in the copy of the user group map, then the alignment every save runs: the
 *         shop's group sets and price contexts as they were (census connection), and no shop row changed; the alignment
 *         never runs over the copy unless every table it writes is held
 *
 * The shop's foreign keys hold in the copies, which the server gives none: the seam carries ON DELETE CASCADE. Build 79:
 * a rewrite of a product's index rows deleted the rows and left the rules beside them, which the shop's key takes with
 * them; the rules written again broke on their key, and the rewrite was left to the catalogue job (tax-scope TX6).
 *
 *   [PS7] ★ in the run's own rows of the copies: an index row removed takes its rule and leaves the other period's,
 *         and written again with its rule nothing breaks on the key; a context removed while a monitor of the suite's
 *         own stood in the seam's place takes its index rows and their rules once the seam's watch is back; no shop row
 *         changed and the watch was handed back (ProcessSeam::untouched())
 *
 * untouched() counts a change of a real row only when it is the run's (ProcessSeam's attribution): the shop's own work,
 * its runner among them, changes real rows while a suite runs and names no one (build 79: a bell of the shop's, raised
 * during a run). Every other change is shown as an ENV line naming the table, the row and the columns.
 *
 *   [PS8] ★ two claims of the run's own in the shop's one-time keys, written in the shop's table before the table is
 *         held and changed there afterwards on another connection, as another process would: the one that names the
 *         run's user is counted, naming the table, the row, the column and why it is the run's; the one that names no
 *         one of the run is not counted and is shown as an ENV line naming the table, the row and the column
 *
 * PS3 and PS4 read the code and the map. PS1, PS2, PS5, PS6, PS7 and PS8 run only on a site (the installed copy), where
 * the seam has MySQL; SKIP in the repository.
 *
 *   php tests/setup/process-seam-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/process-seam-suite.php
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

$repository = \dirname(__DIR__, 2);
$installed = !is_dir($repository . '/administrator/src');

\define('_JEXEC', 1);

if ($installed) {
    \define('JPATH_BASE', getcwd());
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['REQUEST_URI'] = '/administrator/index.php';
    $_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

    require_once JPATH_BASE . '/includes/defines.php';
    require_once JPATH_BASE . '/includes/framework.php';
} else {
    $docroot = rtrim((string) ($options['joomla'] ?? ''), '/');

    if (!is_file($docroot . '/administrator/includes/defines.php')) {
        fwrite(STDERR, "Run with joomla=<docroot> from the repository: Joomla's classes are read.\n");
        exit(2);
    }

    \define('JPATH_BASE', $docroot . '/administrator');
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $repository . '/administrator/src');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $repository . '/site/src');
}

require_once \dirname(__DIR__) . '/harness/CliSessionRow.php';
require_once \dirname(__DIR__) . '/harness/BackgroundTables.php';
require_once \dirname(__DIR__) . '/harness/ProcessSeam.php';
require_once \dirname(__DIR__) . '/harness/ApiCall.php';

use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundTopics;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSecretVault;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Database\QueryMonitorInterface;
use Joomla\Session\SessionInterface;

$db = null;
$app = null;

if ($installed) {
    CliSessionRow::watch();
    $container = Factory::getContainer();
    $container->alias('session', 'session.cli')
        ->alias('JSession', 'session.cli')
        ->alias(Session::class, 'session.cli')
        ->alias(SessionInterface::class, 'session.cli');
    $app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
    Factory::$application = $app;
    $app->createExtensionNamespaceMap();
    $db = $container->get('DatabaseDriver');
}

// [PS2]'s process: it holds the suite's copies, raises one notice and answers what it wrote to the runner's tables.
if (($options['child'] ?? '') === 'notice') {
    ProcessSeam::adopt($db);
    NotificationHelper::push((string) $options['key'], (string) $options['title'], ['severity' => 'info']);
    echo json_encode(['runner' => ProcessSeam::runnerWrites()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
}

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "Every process of a run reads and writes the run's copies\n" . str_repeat('=', 70) . "\n";

// ── PS3 ─────────────────────────────────────────────────────────────────────
echo "PS3 the price contexts' map is the code's\n";
$derivation = ProcessSeam::DERIVATIONS['price contexts'];
$service = new \ReflectionClass(PriceIndexSyncService::class);
$constants = array_filter($service->getConstants(), static fn ($value): bool => \is_string($value) && str_starts_with($value, '#__'));

/** Each method's body in a file, by its name, without its comments: what the tokenizer reads as code and strings. */
$bodies = static function (string $file): array {
    $tokens = token_get_all((string) file_get_contents($file));
    $count = \count($tokens);
    $out = [];

    for ($i = 0; $i < $count; $i++) {
        if (!\is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
            continue;
        }

        $j = $i + 1;

        while ($j < $count && \is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
            $j++;
        }

        if ($j >= $count || !\is_array($tokens[$j]) || $tokens[$j][0] !== T_STRING) {
            continue;
        }

        $name = $tokens[$j][1];
        $k = $j;

        while ($k < $count && $tokens[$k] !== '{' && $tokens[$k] !== ';') {
            $k++;
        }

        if ($k >= $count || $tokens[$k] === ';') {
            continue;
        }

        $depth = 0;
        $text = '';

        for ($m = $k; $m < $count; $m++) {
            $token = $tokens[$m];

            if ($token === '{' || (\is_array($token) && \in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif ($token === '}') {
                $depth--;
            }

            if (!\is_array($token) || !\in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $text .= \is_array($token) ? $token[1] : $token;
            }

            if ($depth === 0) {
                break;
            }
        }

        $out[$name] = $text;
        $i = $m;
    }

    return $out;
};

/** The tables a text names: '#__x' and the class's constants that hold one; a language table's stem left out. */
$tablesIn = static function (string $text) use ($constants): array {
    preg_match_all('/#__([a-z0-9_]+)/', $text, $named);
    preg_match_all('/self::([A-Z][A-Z_]*)\b/', $text, $named2);
    $tables = $named[1];

    foreach ($named2[1] as $constant) {
        if (isset($constants[$constant])) {
            $tables[] = substr($constants[$constant], 3);
        }
    }

    return array_values(array_unique(array_filter($tables, static fn (string $table): bool => !str_ends_with($table, '_'))));
};

$methods = $bodies((string) $service->getFileName());
$tree = [];
$todo = ['alignedContexts'];

while ($todo !== []) {
    $name = array_pop($todo);

    if (isset($tree[$name]) || !isset($methods[$name])) {
        continue;
    }

    $tree[$name] = $methods[$name];
    preg_match_all('/(?:\$this->|self::|static::)(\w+)\(/', $methods[$name], $called);
    array_push($todo, ...$called[1]);
}

$code = implode("\n", $tree);
$named = $tablesIn($code);

// The classes the alignment asks: what each reads is read by the alignment.
if (str_contains($code, 'PriceContext::groupLineages(')) {
    $named = [...$named, ...$tablesIn($bodies((string) (new \ReflectionClass(PriceContext::class))->getFileName())['groupLineages'] ?? '')];
}

if (str_contains($code, 'PlaceTree::')) {
    $named = [...$named, ...$tablesIn(implode("\n", $bodies((string) (new \ReflectionClass(PlaceTree::class))->getFileName())))];
}

if (str_contains($code, "ComponentHelper::getParams('com_users')")) {
    $named[] = 'extensions';
}

$named = array_values(array_unique($named));
$beside = ['alfa_meta', 'alfa_items'];

// What its statements write, each statement read: the table quoted after its verb, or the variable named so.
$written = [];
$unread = [];

foreach ($tree as $name => $body) {
    preg_match_all("/'(INSERT(?:\\s+IGNORE)?\\s+INTO|DELETE\\s+FROM|UPDATE|REPLACE\\s+INTO)\\s+'\\s*\\.\\s*([^\\n]{0,160})/", $body, $statements, PREG_SET_ORDER);

    foreach ($statements as [$all, $verb, $rest]) {
        if (preg_match("/^\\$[\\w>-]+->quoteName\\(\\s*(?:'#__(\\w+)'|self::(\\w+))\\s*\\)/", $rest, $quoted)) {
            $written[] = $quoted[1] !== '' ? $quoted[1] : substr((string) ($constants[$quoted[2]] ?? ''), 3);
        } elseif (preg_match('/^\\$(\\w+)\\b/', $rest, $variable)
            && preg_match('/\\$' . $variable[1] . "\\s*=\\s*\\$[\\w>-]+->quoteName\\(\\s*(?:'#__(\\w+)'|self::(\\w+))\\s*\\)/", $body, $assigned)) {
            $written[] = $assigned[1] !== '' ? $assigned[1] : substr((string) ($constants[$assigned[2]] ?? ''), 3);
        } else {
            $unread[] = $name . ': ' . $verb . ' ' . substr($rest, 0, 60);
        }
    }

    if (preg_match('/->(?:insert|update|delete)\\(|insertObject\\(|updateObject\\(/', $body)) {
        $unread[] = $name . ': a statement the query builder makes';
    }
}

$written = array_values(array_unique($written));

// The tables whose rows hang on one the map writes: a foreign key of the install SQL referencing it.
$installSql = (string) file_get_contents(is_file($repository . '/administrator/sql/install.mysql.utf8.sql')
    ? $repository . '/administrator/sql/install.mysql.utf8.sql' : $repository . '/sql/install.mysql.utf8.sql');
$hanging = [];

foreach (preg_split('/;\\s*\\n/', $installSql) as $statement) {
    if (preg_match('/CREATE TABLE IF NOT EXISTS `#__(\\w+)`/', $statement, $made) && preg_match_all('/REFERENCES\\s+`#__(\\w+)`/', $statement, $parents)) {
        if (array_intersect($parents[1], $derivation['writes']) !== []) {
            $hanging[] = $made[1];
        }
    }
}

$hanging = array_values(array_unique($hanging));
$map = [...$derivation['reads'], ...$derivation['writes']];
$check('[PS3] ★ every table the alignment\'s code names is one the map reads or writes, the runner\'s own rows or the products; the map reads none the code does not name', [
    \count($tree) > 10, array_values(array_diff($named, $map, $beside)), array_values(array_diff($derivation['reads'], $named)),
], [true, [], []]);
$check('[PS3] ★ every table a statement there writes is one the map writes, each statement read; every table hanging on one it writes is written with it, and the map writes nothing else', [
    \count($written) >= 3, array_values(array_diff($written, $derivation['writes'], ProcessSeam::RUNNER_WHOLE)), $unread,
    array_values(array_diff($hanging, $derivation['writes'])), array_values(array_diff($derivation['writes'], $written, $hanging)),
], [true, [], [], [], []]);

// ── PS4 ─────────────────────────────────────────────────────────────────────
echo "PS4 copies()\n";
$lacking = [];

foreach ($derivation['reads'] as $read) {
    $missing = array_values(array_diff($derivation['writes'], ProcessSeam::copies([$read])));

    if ($missing !== []) {
        $lacking[$read] = $missing;
    }
}

$runnerTables = [...ProcessSeam::RUNNER_EMPTY, ...ProcessSeam::RUNNER_WHOLE];
$plain = ProcessSeam::copies(['alfa_orders', '#__alfa_orders']);
sort($plain);
$want = [...$runnerTables, 'alfa_orders'];
sort($want);
$check('[PS4] ★ a copy of any table the derivation reads brings every table it writes', [\count($derivation['reads']) > 0, $lacking], [true, []]);
$check('[PS4] a table it does not read brings none: the runner\'s tables and the one named, once', $plain, $want);

if (!$installed) {
    echo "  SKIP [PS1] a REST request's process and the suite's copies need a site: run the installed copy\n";
    echo "  SKIP [PS2] a notice a process of the suite raises needs a site: run the installed copy\n";
    echo "  SKIP [PS5] the alignment over a copy needs a site: run the installed copy\n";
    echo "  SKIP [PS6] a table read back needs a site: run the installed copy\n";
    echo "  SKIP [PS7] the shop's foreign keys in the copies need a site: run the installed copy\n";
    echo "  SKIP [PS8] a change of a real row needs a site: run the installed copy\n";
} else {
    $p = $db->getPrefix();
    $census = BackgroundTables::second();
    $run = 'PS' . strtoupper(bin2hex(random_bytes(3)));
    $key = 'ps-' . strtolower($run);
    $inShop = static fn (): int => (int) $census->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key LIKE " . $census->quote($key . '-%'),
    )->loadResult();
    // The run's own Super User is made before the seam holds anything: it is a row of the shop's users, removed by close().
    $api = ApiCall::open($db, (string) $app->get('secret'));

    try {
        ProcessSeam::engage($db);

        // [PS1]
        echo "PS1 a REST request holds the suite's copies, and the suite reads what it wrote\n";
        $notice = ProcessSeam::insert('alfa_notifications', [
            'dedup_key' => $key . '-rest', 'notify_group' => '', 'severity' => 'info', 'title' => $run . ' notice',
            'message' => $run . ' message', 'url' => 'index.php?option=com_alfa&view=dashboard', 'dismissible' => 1,
            'created' => gmdate('Y-m-d H:i:s'),
        ]);
        $listed = static function (array $answer) use ($notice): array {
            foreach ((array) ($answer['json']['data'] ?? []) as $row) {
                if ((int) ($row['id'] ?? 0) === $notice) {
                    return [(string) ($row['attributes']['title'] ?? ''), ($row['attributes']['read'] ?? null) !== null];
                }
            }

            return [];
        };
        $bell = $api->request('GET', 'v1/alfa/notifications?filter[search]=' . rawurlencode($run . ' notice'));
        $read = $api->request('POST', 'v1/alfa/notifications/' . $notice . '/read');
        $reported = $read['runner']['alfa_notifications'][(string) $notice] ?? null;
        $held = ProcessSeam::carry($read['runner'], 'alfa_notifications', [$notice]);
        $readHere = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE id = {$notice} AND readed IS NOT NULL")->loadResult();
        $bellAgain = $api->request('GET', 'v1/alfa/notifications?filter[search]=' . rawurlencode($run . ' notice'));
        $check('[PS1] ★ the bell lists the notice the suite made in its copy; Mark read answers it and its write; held, the suite reads it read, and the next request lists it read; no PHP warning in any', [
            $bell['status'], $listed($bell), $read['status'], \is_array($reported) && ($reported['readed'] ?? null) !== null, $held, $readHere,
            $bellAgain['status'], $listed($bellAgain), [...$bell['log'], ...$read['log'], ...$bellAgain['log']],
        ], [200, [$run . ' notice', false], 200, true, 1, 1, 200, [$run . ' notice', true], []]);
        $check('[PS1] the shop\'s bells hold nothing of the run\'s', $inShop(), 0);

        // [PS2]
        echo "PS2 a notice a process of the suite raises is counted by the suite\n";
        $process = proc_open(
            [PHP_BINARY, __FILE__, 'child=notice', 'key=' . $key . '-child', 'title=' . $run . ' raised by a process of the suite'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            getcwd(),
        );
        $said = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        $answer = json_decode(trim((string) strtok($said, "\n")), true) ?: [];
        $raised = array_values(array_filter(
            (array) ($answer['runner']['alfa_notifications'] ?? []),
            static fn ($row): bool => \is_array($row) && ($row['dedup_key'] ?? '') === $key . '-child',
        ));

        if ($raised === []) {
            echo '    the process said: ' . substr(trim($said . ' ' . $errors), 0, 400) . "\n";
        }

        $heldChild = ProcessSeam::carry((array) ($answer['runner'] ?? []), 'alfa_notifications');
        $counted = (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote($key . '-child'),
        )->loadResult();
        $check('[PS2] ★ the process raised its notice in its copy and said so; the suite holds it and counts it once', [$code, \count($raised), $heldChild >= 1, $counted], [0, 1, true, 1]);
        $check('[PS2] the shop\'s bells hold nothing of the run\'s', $inShop(), 0);
        $check('[PS2] no shop row changed: the run\'s rows were its processes\' copies alone', ProcessSeam::untouched(), []);

        // [PS6]
        echo "PS6 a table held beside the runner's is read back once the suite names it\n";
        $consumers = 'alfa_outbound_consumers';
        ProcessSeam::engage($db, $consumers);
        $hook = ProcessSeam::insert($consumers, [
            'kind' => OutboundConsumers::KIND_WEBHOOK, 'name' => $run . ' hook', 'url' => 'https://' . strtolower($run) . '.invalid/hook',
            'secret' => WebhookSecretVault::seal(secret: $run), 'topics' => OutboundTopics::STOCK, 'state' => 0,
            'created' => gmdate('Y-m-d H:i:s'), 'modified' => gmdate('Y-m-d H:i:s'),
        ]);
        $stateHere = static fn (): ?int => ($state = $db->setQuery("SELECT state FROM `{$p}{$consumers}` WHERE id = {$hook}")->loadResult()) === null ? null : (int) $state;
        $stateThere = static fn (array $answer): mixed => $answer['json']['data']['attributes']['state'] ?? 'absent';
        $unnamed = $api->request('POST', 'v1/alfa/webhooks/state', ['cid' => [$hook], 'state' => 1]);

        try {
            ProcessSeam::carry($unnamed['runner'], $consumers);
            $carriedUnnamed = 'carried';
        } catch (\LogicException) {
            $carriedUnnamed = 'refused';
        }

        $check('[PS6] ★ before the suite names the table, what a request writes there is not in its answer, carry() refuses it, and the suite reads its copy as it was', [
            $unnamed['status'], \array_key_exists($consumers, $unnamed['runner']), $carriedUnnamed, $stateHere(),
        ], [200, false, 'refused', 0]);

        ProcessSeam::readBack($consumers);
        $enabled = $api->request('POST', 'v1/alfa/webhooks/state', ['cid' => [$hook], 'state' => 1]);
        $reportedHook = $enabled['runner'][$consumers][(string) $hook] ?? null;
        $heldHook = ProcessSeam::carry($enabled['runner'], $consumers);
        $readAgain = $api->request('GET', 'v1/alfa/webhooks/' . $hook);
        $check('[PS6] ★ named, a webhook of the run\'s copy enabled over REST is in the answer; held, the suite reads it enabled, and so does the next request', [
            $enabled['status'], (int) ($reportedHook['state'] ?? -1), $heldHook, $stateHere(), $readAgain['status'], $stateThere($readAgain),
        ], [200, 1, 1, 1, 200, 1]);

        $deleted = $api->request('DELETE', 'v1/alfa/webhooks/' . $hook);
        $goneRows = (array) ($deleted['runner'][$consumers] ?? []);
        $reportedGone = \array_key_exists((string) $hook, $goneRows) && $goneRows[(string) $hook] === null;
        ProcessSeam::carry($deleted['runner'], $consumers);
        $check('[PS6] ★ deleted over REST, it is said gone in the answer, gone from the suite\'s copy, and the next request does not find it', [
            $deleted['status'], $reportedGone, $stateHere(), $api->request('GET', 'v1/alfa/webhooks/' . $hook)['status'],
            [...$unnamed['log'], ...$enabled['log'], ...$readAgain['log'], ...$deleted['log']],
        ], [204, true, null, 404, []]);
        $check('[PS6] the shop\'s webhooks hold nothing of the run\'s, and no shop row changed', [
            (int) $census->setQuery("SELECT COUNT(*) FROM `{$p}{$consumers}` WHERE id = {$hook} OR name = " . $census->quote($run . ' hook'))->loadResult(),
            ProcessSeam::untouched(),
        ], [0, []]);
    } catch (\Throwable $e) {
        $check('[PS0] the run reached its arms', $e::class . ': ' . $e->getMessage(), 'no Throwable');
    } finally {
        $api->close();
    }

    // [PS5] After the run's own Super User is gone: its group link is a row of the shop's map, removed by close().
    echo "PS5 a membership taken away in a copy leaves the shop's group sets and price contexts\n";
    $shopSets = static fn (): array => [
        array_map('intval', $census->setQuery("SELECT id FROM `{$p}alfa_price_group_sets` ORDER BY id")->loadColumn() ?: []),
        array_map('intval', $census->setQuery("SELECT id FROM `{$p}alfa_price_contexts` ORDER BY id")->loadColumn() ?: []),
    ];

    try {
        $before = $shopSets();
        ProcessSeam::engage($db, 'user_usergroup_map');
        $unheld = array_values(array_filter($derivation['writes'], static fn (string $table): bool => !ProcessSeam::holds($table)));

        // Never run over a copy that does not hold what the alignment writes: it would drop the shop's own rows.
        if ($unheld !== []) {
            $check('[PS5] ★ the alignment runs over the copy only with every table it writes held', $unheld, []);
        } else {
            $copySets = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_price_group_sets`")->loadResult();
            $groups = array_map('intval', $db->setQuery("SELECT DISTINCT group_id FROM `{$p}user_usergroup_map`")->loadColumn() ?: []);
            $setsBefore = $copySets();
            $taken = $groups === [] ? 0 : ProcessSeam::delete('user_usergroup_map', ['group_id' => $groups]);
            (new PriceIndexSyncService())->alignContexts();
            echo "  note [PS5] memberships taken away in the copy: {$taken}; group sets in the copy {$setsBefore} before the alignment and "
                . $copySets() . ' after; in the shop ' . \count($before[0]) . "\n";
            $check('[PS5] ★ every membership taken away in the copy, then the alignment every save runs: the shop\'s group sets and price contexts as they were, read on the census connection', [$taken > 0, $shopSets()], [true, $before]);
            $check('[PS5] no shop row changed (ProcessSeam::untouched())', ProcessSeam::untouched(), []);
        }
    } catch (\Throwable $e) {
        $check('[PS5] the arm reached its end', $e::class . ': ' . $e->getMessage(), 'no Throwable');
    }

    // [PS7] The run's own rows in the copies of the index and its rules: a context of the run's, a product's rows in two
    // periods, each with a rule beside it.
    echo "PS7 the shop's foreign keys hold in the copies\n";

    try {
        ProcessSeam::engage($db, 'alfa_taxes');
        $epoch = '1000-01-01 00:00:00';
        $later = '2000-01-01 00:00:00';
        $item = (int) $db->setQuery("SELECT COALESCE(MIN(id), 0) FROM `{$p}alfa_items`")->loadResult();
        $set = ProcessSeam::insert('alfa_price_group_sets', ['group_list' => $key, 'digest' => sha1($key)]);
        $context = ProcessSeam::insert('alfa_price_contexts', [
            'currency_id' => 0, 'rule_place_id' => 0, 'price_place_id' => 0, 'priced_at_place_id' => 0, 'group_set_id' => $set, 'user_id' => 0, 'generation' => 1, 'is_live' => null,
        ]);
        $row = static fn (string $from): array => ['context_id' => $context, 'item_id' => $item, 'combination_id' => 0, 'valid_from' => $from];
        $write = static function (string $from) use ($row): void {
            ProcessSeam::link('alfa_items_price_index', $row($from));
            ProcessSeam::link('alfa_items_price_index_discounts', $row($from) + ['discount_id' => 1]);
        };
        $rules = static fn (): array => $db->setQuery("SELECT valid_from FROM `{$p}alfa_items_price_index_discounts` WHERE context_id = {$context} ORDER BY valid_from")->loadColumn() ?: [];
        $rows = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items_price_index` WHERE context_id = {$context}")->loadResult();
        $write($epoch);
        $write($later);

        // A row removed takes its rule; written again with it, nothing breaks on the rule's key.
        ProcessSeam::delete('alfa_items_price_index', ['context_id' => $context, 'valid_from' => $epoch]);
        $afterRow = $rules();
        $write($epoch);
        $again = $rules();

        // A monitor of the suite's own stands in the seam's place for the context's removal, then hands it back.
        $found = $db->getMonitor();
        $db->setMonitor(new class () implements QueryMonitorInterface {
            /**
             * @param string     $sql         The statement.
             * @param array|null $boundParams Its bound values.
             */
            public function startQuery(string $sql, ?array $boundParams = null): void
            {
            }

            /**
             * The statement ran.
             */
            public function stopQuery(): void
            {
            }
        });

        try {
            ProcessSeam::delete('alfa_price_contexts', ['id' => $context]);
        } finally {
            $db->setMonitor($found);
        }

        $check('[PS7] ★ an index row removed takes its rule and leaves the other period\'s; written again with its rule, nothing breaks; the context removed unwatched takes its rows and their rules once the watch is back',
            [$afterRow, $again, $rows(), $rules()], [[$later], [$epoch, $later], 0, []]);
        $check('[PS7] no shop row changed, and the seam\'s watch was handed back (ProcessSeam::untouched())', ProcessSeam::untouched(), []);
    } catch (\Throwable $e) {
        $check('[PS7] the arm reached its end', $e::class . ': ' . $e->getMessage(), 'no Throwable');
    }

    // [PS8] Two claims of the run's own in the shop's one-time keys, inert rows (no one presents their keys), written
    // on the census's connection before the table is held, then changed there as another process would change them:
    // one names the run's user, the other names no one of the run (user 0). Both are removed at the end.
    echo "PS8 a change of a real row is counted only when it is the run's\n";
    $claims = ['ours' => [(int) $api->userId, hash('sha256', $key . '-ours')], 'theirs' => [0, hash('sha256', $key . '-theirs')]];
    $claimed = static fn (int $later): string => gmdate('Y-m-d H:i:s', time() + $later);

    try {
        foreach ($claims as [$user, $hash]) {
            $census->setQuery("INSERT INTO `{$p}alfa_action_once` (id_user, key_hash, claimed) VALUES ({$user}, " . $census->quote($hash) . ', ' . $census->quote($claimed(0)) . ')')->execute();
        }

        ProcessSeam::engage($db, 'alfa_action_once');

        foreach ($claims as [$user, $hash]) {
            $census->setQuery("UPDATE `{$p}alfa_action_once` SET claimed = " . $census->quote($claimed(60)) . " WHERE id_user = {$user} AND key_hash = " . $census->quote($hash))->execute();
        }

        ob_start();

        try {
            $counted = ProcessSeam::untouched();
        } finally {
            $shown = (string) ob_get_clean();
            echo $shown;
        }

        $row = static fn (string $whose): string => 'alfa_action_once ' . $claims[$whose][0] . '/' . $claims[$whose][1] . ': claimed changed in the shop';
        $about = static fn (array $lines, string $whose): array => array_values(array_filter($lines, static fn (string $line): bool => str_starts_with($line, $row($whose))));
        $shownLines = array_map(static fn (string $line): string => (string) preg_replace('/^\s*ENV\s+/', '', $line), preg_split('~\r\n|\r|\n~', $shown) ?: []);
        $check('[PS8] ★ the change that names the run\'s user is counted, naming the table, the row, the column and why; the change that names no one of the run is not counted and is shown as an ENV line naming them', [
            \count($about($counted, 'ours')), str_contains((string) ($about($counted, 'ours')[0] ?? ''), 'by the run (id_user names users ' . $claims['ours'][0]),
            $about($counted, 'theirs'), \count($about($shownLines, 'theirs')), str_contains((string) ($about($shownLines, 'theirs')[0] ?? ''), 'not by the run'),
        ], [1, true, [], 1, true]);
    } catch (\Throwable $e) {
        $check('[PS8] the arm reached its end', $e::class . ': ' . $e->getMessage(), 'no Throwable');
    } finally {
        foreach ($claims as [$user, $hash]) {
            $census->setQuery("DELETE FROM `{$p}alfa_action_once` WHERE id_user = {$user} AND key_hash = " . $census->quote($hash))->execute();
        }
    }
}

echo "\nprocess seam: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
