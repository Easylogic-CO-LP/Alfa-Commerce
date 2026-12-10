<?php

/**
 * A run says, by id, every row it creates.
 *
 * WHY THIS EXISTS. A run that is killed, or that misbehaves, leaves rows behind,
 * and the only safe way to remove them, or to attribute what they did, is by
 * their ids. A run that never said which rows were its own leaves that to
 * guesswork: a repair once could attribute only a handful of hundreds of test
 * orders.
 *
 * WHAT IT DOES. Each id the run records is printed at once, on a line of its
 * own that begins "fixture ids: " and names its table: "fixture ids:
 * alfa_orders=705768". When the run ends it prints ONE line with everything it
 * recorded: "fixture ids: alfa_orders=705768,705769; users=58144", after every
 * shutdown function, also when one exits or throws and on SIGTERM (harness
 * ProcessEnd). A run killed part way has printed every id it had recorded up to
 * then; a run that ends prints the whole list on its last such line. Only positive ids are recorded.
 *
 * WHO CALLS IT. A suite, where it records an id it created:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/FixtureIds.php';
 *   $created['orders'][] = FixtureIds::id('alfa_orders', (int) $order->orderId);
 *
 * id() answers the id it was given, so it wraps the value where it is recorded.
 *
 * A GOLDEN MASTER, whose stdout is its record, calls toStderr() first: its lines
 * then go to stderr, and the record stays byte for byte what it was.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/ProcessEnd.php';

final class FixtureIds
{
    /** @var array<string, array<string, true>> Table => ids recorded, in order. */
    private static array $ids = [];

    /** @var int|null The process that prints the closing line. */
    private static ?int $owner = null;

    /** @var bool Whether the lines go to stderr. */
    private static bool $stderr = false;

    /**
     * Print every line to stderr from now on: stdout is a golden master's record.
     *
     * @return void
     *
     * @since  1.14.0
     */
    public static function toStderr(): void
    {
        self::$stderr = true;
    }

    /**
     * Record one id this run created, print it, and answer it unchanged.
     *
     * @param string $table The table the row is in (without the prefix).
     * @param mixed  $id    The row's id; a value that is not a positive id or a non-empty key is answered
     *                      and not recorded.
     *
     * @return mixed The id given, unchanged.
     *
     * @since  1.14.0
     */
    public static function id(string $table, mixed $id): mixed
    {
        if (\is_int($id) || (\is_string($id) && ctype_digit($id))) {
            if ((int) $id > 0) {
                self::record($table, (int) $id);
            }
        } elseif (\is_string($id) && $id !== '') {
            self::record($table, $id);
        }

        return $id;
    }

    /**
     * Record ids this run created, and print them.
     *
     * @param string     $table The table the rows are in (without the prefix).
     * @param int|string ...$ids The rows' ids.
     *
     * @return void
     *
     * @since  1.14.0
     */
    public static function record(string $table, int|string ...$ids): void
    {
        $new = [];

        foreach ($ids as $id) {
            $key = (string) $id;

            if ($key === '' || $key === '0' || (\is_int($id) && $id < 0) || isset(self::$ids[$table][$key])) {
                continue;
            }

            self::$ids[$table][$key] = true;
            $new[] = $key;
        }

        if ($new === []) {
            return;
        }

        if (self::$owner === null) {
            // The closing line, at this process's end however it ends but by SIGKILL, only in this process (harness
            // ProcessEnd).
            self::$owner = getmypid();
            ProcessEnd::last(what: 'the closing line of the fixture ids', work: static function (): void {
                fwrite(self::$stderr ? STDERR : STDOUT, self::line() . "\n");
            });
        }

        fwrite(self::$stderr ? STDERR : STDOUT, 'fixture ids: ' . $table . '=' . implode(',', $new) . "\n");
    }

    /**
     * The ids the run recorded for a table, as strings.
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    public static function of(string $table): array
    {
        return array_map('strval', array_keys(self::$ids[$table] ?? []));
    }

    /**
     * Everything recorded so far, on one line.
     *
     * @return string
     *
     * @since  1.14.0
     */
    public static function line(): string
    {
        $parts = [];

        foreach (self::$ids as $table => $ids) {
            $parts[] = $table . '=' . implode(',', array_keys($ids));
        }

        return 'fixture ids: ' . implode('; ', $parts);
    }
}
