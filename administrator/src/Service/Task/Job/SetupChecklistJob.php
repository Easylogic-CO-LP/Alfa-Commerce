<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Task\Job;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\SetupHelper;
use Alfa\Component\Alfa\Administrator\Service\Setup\SetupChecklistStore;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResultJob;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredStep;
use Alfa\Component\Alfa\Administrator\Setup\SetupCheck;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseDriver;

/**
 * Judge the store-setup checklist: every step of core and of the plugins run one after another, its answer kept
 * (SetupChecklistStore) for the setup card, the Dashboard and the `alfa.setup` notification, which read nothing else.
 * Owed every six hours (the span of its policy), by a save that can change a step's answer, by "Check again" on the
 * card, and after a step's one-click fix.
 *
 * The steps are listed when the run begins (SetupHelper::checks(), core's and every plugin's) and run in that order, the
 * runner sizing how many a step of the job runs by the time the last took: one step of the checklist can read the whole
 * catalogue (the SKUs held twice), so none waits for another inside one long piece. A step whose plugin is gone when its
 * turn comes is left out. The last step of the job keeps the checklist whole and brings the notification in line.
 * Light: it reads, and writes the result only.
 *
 * @since  2.3.0
 */
final class SetupChecklistJob extends StoredResultJob
{
    /**
     * The handler's name, and its one scope.
     *
     * @since  2.3.0
     */
    public const NAME = 'setup.checklist';

    public function policy(): JobPolicy
    {
        return new JobPolicy(label: 'COM_ALFA_TASKS_HANDLER_SETUP_CHECKLIST', weight: JobPolicy::LIGHT, priority: 6, initialUnits: 1, rerunOnMerge: false, everyMinutes: 360);
    }

    public function total(JobRun $run): int
    {
        $state = self::stateOf(run: $run);

        // One unit a step of the checklist, as the run listed them when it began.
        return $state === null ? \count(SetupHelper::checks()) : \count((array) ($state['ids'] ?? []));
    }

    protected function store(DatabaseDriver $db): StoredResult
    {
        return new SetupChecklistStore(db: $db);
    }

    protected function begin(DatabaseDriver $db): array
    {
        return ['ids' => array_map('strval', array_keys(SetupHelper::checks())), 'index' => 0, 'required_missing' => 0];
    }

    protected function step(DatabaseDriver $db, array $state, int $units): StoredStep
    {
        $ids = (array) $state['ids'];
        $from = (int) $state['index'];
        $to = min(\count($ids), $from + $units);
        $checks = $from < $to ? SetupHelper::checks() : [];
        $rows = [];

        for ($index = $from; $index < $to; $index++) {
            $check = $checks[(string) $ids[$index]] ?? null;

            if ($check === null) {
                continue;
            }

            $row = SetupHelper::checkRow(check: $check);
            $rows[] = $row;

            if ($row['tier'] === SetupCheck::TIER_REQUIRED && $row['state'] !== SetupCheck::STATE_PASS) {
                $state['required_missing'] = (int) $state['required_missing'] + 1;
            }
        }

        $state['index'] = $to;

        return new StoredStep(state: $state, units: $to - $from, done: $to >= \count($ids), rows: $rows === [] ? [] : [SetupChecklistStore::SECTION => $rows]);
    }

    protected function describe(DatabaseDriver $db, array $state): array
    {
        return ['version' => SetupHelper::STATUS_VERSION, 'required_missing' => (int) $state['required_missing']];
    }

    protected function kept(StoredResult $store, array $summary): void
    {
        SetupHelper::follow();
    }

    protected function sentence(array $summary): string
    {
        $missing = (int) ($summary['required_missing'] ?? 0);

        return $missing > 0 ? Text::plural('COM_ALFA_SETUP_STORED_REQUIRED_MISSING', $missing) : '';
    }
}
