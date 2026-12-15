<?php

/**
 * TEST ONLY: a worker process a suite starts and talks to, one JSON line each way (harness/RefundStartWorker.php,
 * harness/ProviderWordWorker.php). Started from the site root with the suite's environment, its seam among it
 * (ProcessSeam), and its PHP log in a file of its own, removed when it is stopped.
 *
 * A worker that did not start or did not answer is never read as an answer: start() throws a RuntimeException naming
 * why (the error its ready line gives, or what it printed that is not an answer and what it logged, and how it ended),
 * and read() answers {error} naming the same (build 78: a request that stopped before its application was read as an
 * answer, and the checks after it failed far from their cause). The site's database names are never printed.
 * Its ready line states the copies it holds ({ready: true, seam: ProcessSeam::adoption()}): a worker that does not hold
 * the copies of every table its suite holds does not start (ProcessSeam::adopted()), as what it wrote there would reach
 * the shop's real rows. Under an isolated run it states the prefix it is on too (isolated: IsolatedRun::adoption()): a
 * worker that booted on the shop's tables is refused and ended before it runs anything (IsolatedRun::adopted()).
 *
 *   $worker = SuiteWorker::start(JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/RefundStartWorker.php', ['42']);
 *   $worker->send(['op' => 'settle', 'row' => 12, 'amount' => '5.00']);
 *   $answer = $worker->read();      // the worker's answer, or ['error' => why there is none]
 *   $worker->stop();                // asks it to exit; kill() ends it at once
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 * @since      3.0.0
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;

require_once __DIR__ . '/ProcessEnd.php';

final class SuiteWorker
{
    /** What the worker printed that was not an answer: a page Joomla's exception handler rendered, a notice. */
    private string $printed = '';

    /**
     * @param resource $process The worker.
     * @param array<int, resource> $pipes Its input and its output.
     * @param string $log Its PHP log and everything it wrote to STDERR.
     * @param string $name Its file's name.
     */
    private function __construct(private $process, private array $pipes, private string $log, private string $name)
    {
    }

    /**
     * Start a worker and wait for its ready line.
     *
     * @param string $file The worker's file.
     * @param list<string> $arguments Its arguments.
     *
     * @return self
     *
     * @throws RuntimeException When it did not start, naming why, did not hold its suite's copies (ProcessSeam::adopted()),
     *                          or is not on its suite's isolated run (IsolatedRun::adopted()).
     *
     * @since  3.0.0
     */
    public static function start(string $file, array $arguments = []): self
    {
        $log = (string) tempnam(sys_get_temp_dir(), 'alfa-suite-worker-');
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' . $log, $file, ...$arguments],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $log, 'a']],
            $pipes,
            JPATH_BASE,
        );

        if (!\is_resource($process)) {
            @unlink($log);

            throw new RuntimeException('SuiteWorker: ' . basename($file) . ' could not be started with ' . PHP_BINARY);
        }

        $worker = new self($process, $pipes, $log, basename($file));
        $ready = $worker->read();

        if (($ready['ready'] ?? false) === true) {
            try {
                if (class_exists('ProcessSeam', false)) {
                    ProcessSeam::adopted(stated: $ready['seam'] ?? null, process: 'the worker ' . basename($file));
                }

                if (class_exists('IsolatedRun', false)) {
                    IsolatedRun::adopted(stated: $ready['isolated'] ?? null, process: 'the worker ' . basename($file));
                }
            } catch (RuntimeException $e) {
                $worker->kill();

                throw $e;
            }

            return $worker;
        }

        $status = proc_get_status($process);
        $worker->kill();

        throw new RuntimeException('SuiteWorker: ' . basename($file) . ' did not start: ' . self::hidden((string) ($ready['error'] ?? 'no ready line'))
            . ' (' . ($status['running'] ? 'still running, stopped' : 'ended with ' . $status['exitcode']) . ')');
    }

    /**
     * Send one command.
     *
     * @param array $command The command, as the worker reads it.
     *
     * @return void
     *
     * @since  3.0.0
     */
    public function send(array $command): void
    {
        fwrite($this->pipes[0], json_encode($command) . "\n");
        fflush($this->pipes[0]);
    }

    /**
     * The worker's next answer, waited for with a deadline (a pipe has no read timeout of its own); a line that is not
     * an answer is kept for the error, never read as one.
     *
     * @param float $deadline Seconds.
     *
     * @return array The answer, or ['error' => why there is none, with what the worker said].
     *
     * @since  3.0.0
     */
    public function read(float $deadline = 45.0): array
    {
        $until = microtime(true) + $deadline;

        while (($left = $until - microtime(true)) > 0) {
            $readable = [$this->pipes[1]];
            $none = null;

            if (@stream_select($readable, $none, $none, (int) $left, (int) (($left - (int) $left) * 1e6)) < 1) {
                break;
            }

            $line = fgets($this->pipes[1]);

            if ($line === false) {
                return ['error' => $this->name . ' ended without its answer' . $this->said()];
            }

            $answer = json_decode(trim($line), true);

            if (\is_array($answer)) {
                return $answer;
            }

            $this->printed .= ' ' . trim($line);
        }

        return ['error' => $this->name . ' gave no answer within ' . $deadline . ' s' . $this->said()];
    }

    /**
     * Ask the worker to exit, and wait for it.
     *
     * @return void
     *
     * @since  3.0.0
     */
    public function stop(): void
    {
        if (!\is_resource($this->process)) {
            return;
        }

        @fwrite($this->pipes[0], json_encode(['op' => 'exit']) . "\n");
        $this->close();
    }

    /**
     * End the worker at once, as a process killed mid-work ends.
     *
     * @return void
     *
     * @since  3.0.0
     */
    public function kill(): void
    {
        if (!\is_resource($this->process)) {
            return;
        }

        ProcessEnd::kill($this->process);
        $this->close();
    }

    /**
     * Its pipes closed, the process waited for, its log removed.
     *
     * @since  3.0.0
     */
    private function close(): void
    {
        @fclose($this->pipes[0]);
        @fclose($this->pipes[1]);
        proc_close($this->process);
        @unlink($this->log);
    }

    /**
     * What the worker printed that was not an answer and what it logged, as one line.
     *
     * @since  3.0.0
     */
    private function said(): string
    {
        $logged = is_file($this->log) ? (string) file_get_contents($this->log) : '';
        $said = trim((string) preg_replace('/\s+/', ' ', strip_tags($this->printed . ' ' . $logged)));

        return $said === '' ? '' : '; it said: ' . self::hidden(substr($said, 0, 600));
    }

    /**
     * A text without the site's database names.
     *
     * @since  3.0.0
     */
    private static function hidden(string $text): string
    {
        try {
            $config = Factory::getContainer()->get('config');
            $names = array_values(array_filter([(string) $config->get('user'), (string) $config->get('db'), (string) $config->get('host')], static fn (string $name): bool => $name !== ''));
        } catch (\Throwable) {
            return $text;
        }

        return str_replace($names, '[hidden]', $text);
    }
}
