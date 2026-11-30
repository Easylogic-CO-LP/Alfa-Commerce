<?php

/**
 * TEST ONLY: the delayed runs a suite's own committed writes owe the shop's stored checks. A committed write of an
 * order's facts (a payment, parcel or dispute row, a document, a coupon) marks the orders' reconciliation check out of
 * date and owes it a run CHANGE_MINUTES later (ReconciliationStore::changed()); a committed product save owes the setup
 * checklist one a few minutes later. Those jobs are the shop's, scoped to the whole shop: no id of the run names them,
 * so a census of the run's own rows never sees one, and a run left one waiting in the queue after the suite had ended.
 *
 * A suite that commits such writes notes when it began (since()) and, at its teardown, withdraws the delayed runs owed
 * since then that have not started (withdraw()); its census then expects none left (left()). A run owed before the
 * suite began, joined by its writes, is the shop's and is left as it is, and so is one that has started.
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
 *   $since = DelayedRuns::since(db: $db);                      // before the first write
 *   DelayedRuns::withdraw(db: $db, since: $since);             // in the teardown
 *   $check('[census] no delayed run of the shop's checks is left', DelayedRuns::left(db: $db, since: $since), []);
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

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
     * The delayed runs owed since a moment that have not started: core's shop-wide jobs of HANDLERS, waiting for a start
     * still ahead, created since then, with no step walked and no failure.
     *
     * @param DatabaseInterface $db The connection: one that reads what is committed.
     * @param string $since The moment the run began (since()).
     *
     * @return list<int> Their ids.
     */
    public static function left(DatabaseInterface $db, string $since): array
    {
        return array_map('intval', $db->setQuery(
            'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName(Tasks::TABLE)
            . ' WHERE ' . self::where(db: $db, since: $since) . ' ORDER BY ' . $db->quoteName('id'),
        )->loadColumn() ?: []);
    }

    /**
     * Withdraw the delayed runs a run owed: those left() names, removed by their ids and only while they still have not
     * started. A failure is said, never thrown: a teardown goes on.
     *
     * @param DatabaseInterface $db The connection, outside any transaction.
     * @param string $since The moment the run began (since()).
     *
     * @return int How many were withdrawn.
     */
    public static function withdraw(DatabaseInterface $db, string $since): int
    {
        try {
            $ids = self::left(db: $db, since: $since);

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
