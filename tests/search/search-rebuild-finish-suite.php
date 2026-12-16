<?php

/**
 * THE SEARCH REBUILD'S FINISH WAITS FOR THE ENGINE WITHIN EACH TICK'S BUDGET: A ONE SECOND TICK WAITS A SECOND, NEVER
 * THE WHOLE TWENTY SECOND WINDOW.
 *
 *   SR1  ★ the finish is three steps: the live saves written again, the engine waited for, the generation activated
 *        once; each wait asks the engine for at most what the tick has left;
 *   SR2  ★ the window of FINISH_TIMEOUT is counted across the waits from the first: an engine still unsettled when it
 *        ends fails the step with the engine named and the seconds, and the retry waits in a window of its own;
 *   SR3  ★ the runner's whole finish still refuses an engine that does not settle, and still refuses an engine that
 *        rejected documents after acknowledging them.
 *   SR4    no row of the shop's changed and nothing was written outside this process's copies
 *        (ProcessSeam::untouched()).
 *
 * A stand-in indexer (it settles after a given number of waits, and records how long each wait was allowed) and a
 * stand-in document source; the rebuild's store rows are written in this process's copies of the shop's search tables
 * (harness HeldCatalogue), the work sealed (ProcessSeam::seal()). Nothing is rolled back; the copies go with the
 * connection.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/search/search-rebuild-finish-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', \dirname(__DIR__, 5));

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';

use Alfa\Component\Alfa\Administrator\Service\Search\DocumentSourceInterface;
use Alfa\Component\Alfa\Administrator\Service\Search\IndexGeneration;
use Alfa\Component\Alfa\Administrator\Service\Search\IndexWriteResult;
use Alfa\Component\Alfa\Administrator\Service\Search\RebuildProgress;
use Alfa\Component\Alfa\Administrator\Service\Search\RebuildRunner;
use Alfa\Component\Alfa\Administrator\Service\Search\RebuildStore;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchIndexerInterface;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\SearchRebuildJob;
use Alfa\Component\Alfa\Administrator\Service\Task\JobChunk;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskError;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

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

\define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$db = $container->get('DatabaseDriver');

$pass = 0;
$fail = 0;
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got) . "\n        want " . json_encode($want) . "\n";
};

/** An engine that settles after so many waits, each wait recorded with the time it was allowed. */
$indexer = static fn (int $settleAfter, array $lateFailures = []): SearchIndexerInterface => new class ($settleAfter, $lateFailures) implements SearchIndexerInterface {
    public int $awaits = 0;

    /** @var list<float> */
    public array $allowed = [];

    public bool $activated = false;

    public function __construct(private readonly int $settleAfter, private readonly array $lateFailures)
    {
    }

    public function createGeneration(): IndexGeneration
    {
        return new IndexGeneration('suite-generation');
    }

    public function writeTargets(): array
    {
        return [];
    }

    public function write(IndexGeneration $generation, array $documents): IndexWriteResult
    {
        return new IndexWriteResult(written: \count($documents));
    }

    public function delete(IndexGeneration $generation, array $ids): IndexWriteResult
    {
        return new IndexWriteResult();
    }

    public function activateGeneration(IndexGeneration $generation): void
    {
        $this->activated = true;
    }

    public function dropGeneration(IndexGeneration $generation): void
    {
    }

    public function await(IndexGeneration $generation, float $timeoutSeconds = 30.0): IndexWriteResult
    {
        $this->awaits++;
        $this->allowed[] = $timeoutSeconds;

        if ($this->awaits < $this->settleAfter) {
            // A real engine polls for as long as it is allowed; the stand-in takes up to 0.3 s of it and says unknown.
            usleep((int) (min($timeoutSeconds, 0.3) * 1e6));

            throw new \RuntimeException('not settled within the time given');
        }

        return new IndexWriteResult(failures: $this->lateFailures);
    }

    public function preferredBatchSize(): int
    {
        return 50;
    }
};

$source = new class () implements DocumentSourceInterface {
    public function languages(): array
    {
        return [];
    }

    public function countRecords(): int
    {
        return 0;
    }

    public function documents(int $afterId = 0): iterable
    {
        return [];
    }

    public function documentsFor(array $recordIds): iterable
    {
        return [];
    }
};

$finish = new \ReflectionMethod(SearchRebuildJob::class, 'finish');
$job = new SearchRebuildJob();
$engine = 'suite-engine';
$progress = new RebuildProgress(generation: 'suite-generation', enumerated: true);
$step = static fn (?array $checkpoint, float $budget, SearchIndexerInterface $engineIndexer, RebuildStore $store): JobChunk => $finish->invoke(
    $job,
    (new JobRun(id: 0, handler: SearchRebuildJob::NAME, scopeKey: SearchRebuildJob::scopeFor(engine: $engine), payload: ['engine' => $engine], checkpoint: $checkpoint, doneUnits: 0, totalUnits: 0, trigger: 'suite'))->until(until: microtime(true) + $budget),
    $store,
    new RebuildRunner($source, $engineIndexer),
    $engine,
    $progress,
);

// The shop's search tables, among the catalogue's, in this process's copies; then the seal.
HeldCatalogue::engage($db);
ProcessSeam::seal();

try {
    $store = new RebuildStore();
    $store->open($engine, $progress);

    // ── SR1 ───────────────────────────────────────────────────────────────────
    echo "SR1 three steps, each wait within the tick\n";
    $settling = $indexer(3);
    $first = $step(['finish' => true], 1.0, $settling, $store);
    $check('SR1 ★ the first step writes the live saves again and moves to the wait', [$first->finished, $first->checkpoint['finish'] ?? null], [false, 'settle']);
    $checkpoint = $first->checkpoint;
    $stages = [];

    for ($n = 0; $n < 3; $n++) {
        $chunk = $step($checkpoint, 1.0, $settling, $store);
        $stages[] = $chunk->checkpoint['finish'] ?? null;
        $checkpoint = $chunk->checkpoint;
    }

    $check('SR1 ★ waited until the engine settled, then to the activation', $stages, ['settle', 'settle', 'activate']);
    $check('SR1 ★ no wait was allowed more than the tick had left', array_values(array_filter($settling->allowed, static fn (float $allowed): bool => $allowed > 1.0)), []);
    $done = $step($checkpoint, 1.0, $settling, $store);
    $check('SR1 ★ the last step activates the generation once and closes the rebuild', [$done->finished, $settling->activated, $store->current($engine)], [true, true, null]);

    // ── SR2 ───────────────────────────────────────────────────────────────────
    echo "SR2 the window across the waits\n";
    $never = $indexer(PHP_INT_MAX);
    $late = ['finish' => 'settle', 'reconciled' => 0, 'since' => microtime(true) - SearchRebuildJob::FINISH_TIMEOUT + 0.2];

    try {
        $step($late, 1.0, $never, $store);
        $failed = null;
    } catch (TaskError $e) {
        $failed = $e;
    }

    $check('SR2 ★ unsettled at the window\'s end: the step fails with the engine and the seconds', [$failed !== null, ($never->allowed[0] ?? 99.0) <= 0.21], [true, true]);
    $retry = $step(['since' => microtime(true) - SearchRebuildJob::FINISH_TIMEOUT - 5] + $late, 0.5, $never, $store);
    $check('SR2 ★ the retry waits in a window of its own, at most its tick', [$retry->finished, $retry->checkpoint['finish'] ?? null, ($never->allowed[1] ?? 99.0) <= 0.5, (float) ($retry->checkpoint['since'] ?? 0) > microtime(true) - 2], [false, 'settle', true, true]);

    // ── SR3 ───────────────────────────────────────────────────────────────────
    echo "SR3 the whole finish still refuses\n";
    $refused = static function (callable $call): bool {
        try {
            $call();
        } catch (\RuntimeException) {
            return true;
        }

        return false;
    };
    $check('SR3 ★ an engine that does not settle is refused', $refused(static fn () => (new RebuildRunner($source, $indexer(PHP_INT_MAX)))->finish($progress, 0.1)), true);
    $check('SR3 ★ an engine that rejected documents after acknowledging them is refused', $refused(static fn () => (new RebuildRunner($source, $indexer(1, ['7' => 'rejected'])))->finish($progress, 0.1)), true);
} finally {
    ProcessSeam::unseal();
}

echo "SR4 the shop's tables\n";
$check('SR4 no row of the shop\'s changed and nothing was written outside this process\'s copies', ProcessSeam::untouched(), []);

echo "\nsearch rebuild finish: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
