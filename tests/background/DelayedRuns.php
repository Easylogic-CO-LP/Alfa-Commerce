<?php

/**
 * TEST ONLY: the delayed runs a suite's own committed writes owe the shop's stored checks. A committed write of an
 * order's facts (a payment, parcel or dispute row, a document, a coupon) marks the orders' reconciliation check out of
 * date and owes it a run CHANGE_MINUTES later (ReconciliationStore::changed()); a committed product save owes the setup
 * checklist one a few minutes later. Those jobs are the shop's, scoped to the whole shop: no id of the run names them,
 * so a census of the run's own rows never sees one, and a run left one waiting in the queue after the suite had ended.
 *
 * A suite that commits such writes notes when it began (since()) and, at its teardown, withdraws the delayed runs it
 * owed since then that have not started (withdraw()); its census then expects none of its own left (left()). A delayed
 * run is the run's only when the row names the run, as ShopChanges::namesRun() reads a row and OwnShop::remove() takes
 * the queue's: queued by a user the run made or acted as (created_by), or about a record the run made (subject_type
 * and subject_id). Any other delayed run owed while the run ran is the shop's (a person's save, the shop's work): it is
 * printed as an ENV line and never withdrawn. A run owed before the suite began, joined by its writes, is the shop's
 * and is left as it is, and so is one that has started.
 *
 * A suite whose queue is the seam's copy (ProcessSeam, engaged by OwnStatuses::make() or a kit) says so (seam: true):
 * withdraw() then refuses while this process holds no copy of the queue, so a run that stopped before the seam was
 * engaged never reaches the shop's queue.
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
 *   $since = DelayedRuns::since(db: $db);                      // before the first write
 *   DelayedRuns::withdraw(db: $db, since: $since);             // in the teardown (seam: true in a suite of the seam)
 *   $check('[census] no delayed run of the shop's checks is left', DelayedRuns::left(db: $db, since: $since), []);
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once \dirname(__DIR__) . '/harness/ShopChanges.php';
require_once \dirname(__DIR__) . '/harness/ProcessSeam.php';

use Alfa\Component\Alfa\Administrator\Service\Task\DueRead;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\ReconciliationJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\SetupChecklistJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\Database\DatabaseInterface;

final class DelayedRuns
{
    /**
     * The checks a change owes a run with a delay: their jobs are shop-wide (the scope is the job's name).
     *
     * @var list<string>
     */
    public const HANDLERS = [ReconciliationJob::NAME, SetupChecklistJob::NAME];

    /**
     * The moment a run begins, by the database's clock, as a job's created_at reads it.
     *
     * @param DatabaseInterface $db The connection.
     */
    public static function since(DatabaseInterface $db): string
    {
        return (string) $db->setQuery('SELECT UTC_TIMESTAMP(6)')->loadResult();
    }

    /**
     * The run's own delayed runs owed since a moment that have not started: core's shop-wide jobs of HANDLERS, waiting
     * for a start still ahead, created since then, with no step walked and no failure, whose row names the run
     * (owed()).
     *
     * @param DatabaseInterface $db The connection: one that reads what is committed.
     * @param string $since The moment the run began (since()).
     *
     * @return list<int> Their ids.
     */
    public static function left(DatabaseInterface $db, string $since): array
    {
        return self::owed(db: $db, since: $since)[0];
    }

    /**
     * Withdraw the delayed runs the run owed: those left() names, removed by their ids and only while they still have
     * not started. Every other delayed run owed since the moment is printed as an ENV line and stays. In a suite of the
     * seam ($seam), nothing is withdrawn while this process holds no copy of the queue. A failure is said, never
     * thrown: a teardown goes on.
     *
     * @param DatabaseInterface $db The connection, outside any transaction.
     * @param string $since The moment the run began (since()).
     * @param bool $seam The suite's queue is the seam's copy: never withdraw from the shop's.
     *
     * @return int How many were withdrawn.
     */
    public static function withdraw(DatabaseInterface $db, string $since, bool $seam = false): int
    {
        try {
            if ($seam && !ProcessSeam::holds(Tasks::TABLE)) {
                echo "  teardown: the delayed runs are not withdrawn: this suite's queue is the seam's copy, which this process does not hold, and the shop's queue is never touched\n";

                return 0;
            }

            [$ids, $others] = self::owed(db: $db, since: $since);

            foreach ($others as $line) {
                echo '  ENV   [delayed] ', $line, "\n";
            }

            if ($ids === []) {
                return 0;
            }

            $db->setQuery(
                'DELETE FROM ' . $db->quoteName(Tasks::TABLE) . ' WHERE ' . $db->quoteName('id') . ' IN (' . implode(',', $ids) . ')'
                . ' AND ' . self::where(db: $db, since: $since),
            )->execute();

            return (int) $db->getAffectedRows();
        } catch (\Throwable $e) {
            echo '  teardown: the delayed runs could not be withdrawn: ', $e->getMessage(), "\n";

            return 0;
        }
    }

    /**
     * The delayed runs owed since a moment that have not started, by whose they are: the ids of those whose row names
     * the run (ShopChanges::namesRun() on the user that queued it and the record it is about), and a line for each of
     * the others.
     *
     * @param DatabaseInterface $db The connection.
     * @param string $since The moment the run began.
     *
     * @return array{0: list<int>, 1: list<string>}
     */
    private static function owed(DatabaseInterface $db, string $since): array
    {
        $ids = [];
        $others = [];

        foreach ($db->setQuery(
            'SELECT ' . implode(', ', $db->quoteName(['id', 'handler', 'created_by', 'subject_type', 'subject_id'])) . ' FROM ' . $db->quoteName(Tasks::TABLE)
            . ' WHERE ' . self::where(db: $db, since: $since) . ' ORDER BY ' . $db->quoteName('id'),
        )->loadAssocList() ?: [] as $row) {
            if (ShopChanges::namesRun(['created_by' => $row['created_by'], 'subject_type' => $row['subject_type'], 'subject_id' => $row['subject_id']]) !== null) {
                $ids[] = (int) $row['id'];

                continue;
            }

            $others[] = '#__alfa_tasks row ' . (int) $row['id'] . ': job ' . $row['handler'] . ', created_by ' . (int) $row['created_by']
                . ', a delayed run of the shop\'s checks owed while the run ran that names nothing of the run\'s: not withdrawn';
        }

        return [$ids, $others];
    }

    /**
     * The condition that names a delayed run owed since a moment.
     *
     * @param DatabaseInterface $db The connection.
     * @param string $since The moment.
     */
    private static function where(DatabaseInterface $db, string $since): string
    {
        $handlers = implode(',', array_map(static fn (string $name): string => $db->quote($name), self::HANDLERS));

        return $db->quoteName('type') . ' = ' . $db->quote(Tasks::TYPE_JOB)
            . ' AND ' . $db->quoteName('owner') . ' = ' . $db->quote(DueRead::CORE_OWNER)
            . ' AND ' . $db->quoteName('handler') . ' IN (' . $handlers . ')'
            . ' AND ' . $db->quoteName('scope_key') . ' = ' . $db->quoteName('handler')
            . ' AND ' . $db->quoteName('state') . ' = ' . $db->quote(Tasks::STATE_PENDING)
            . ' AND ' . $db->quoteName('run_after') . ' > UTC_TIMESTAMP(3)'
            . ' AND ' . $db->quoteName('done_units') . ' = 0 AND ' . $db->quoteName('failures') . ' = 0'
            . ' AND ' . $db->quoteName('created_at') . ' >= ' . $db->quote($since);
    }
}
