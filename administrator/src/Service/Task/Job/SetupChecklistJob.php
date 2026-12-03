<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Task\Job;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\SetupHelper;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTemplateCheck;
use Alfa\Component\Alfa\Administrator\Service\Setup\SetupChecklistStore;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResultJob;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredStep;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Setup\SetupCheck;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * Judge the store-setup checklist: every step of core and of the plugins run one after another, its answer kept
 * (SetupChecklistStore) for the setup card, the Dashboard and the `alfa.setup` notification, which read nothing else.
 * Owed every six hours (the span of its policy), by a save that can change a step's answer, by "Check again" on the
 * card, and after a step's one-click fix; one job, a second ask joining the one waiting, and one made once it has
 * started running it once more from the start when it ends.
 *
 * The steps are listed when the run begins (SetupHelper::checks(), core's and every plugin's) and run in that order, the
 * runner sizing how many a step of the job runs by the time the last took: one step of the checklist can read the whole
 * catalogue (the SKUs held twice), so none waits for another inside one long piece. A step whose plugin is gone when its
 * turn comes is left out; a step that throws, core's or a plugin's, is kept as not checked with why and logged
 * (SetupHelper::failedRow()), and the others run. The last step of the job keeps the checklist whole and brings the
 * notification in line, and the notice of the places the site template's product pages leave out
 * (SectionTemplateCheck::notify()). Light: it reads, and writes the result only.
 *
 * It runs under whatever ticks the runner: an administrator page, a storefront page, the REST API or the console. No
 * core step reads the request or the administrator application: each reads the database, the component's and
 * Joomla's configuration, or the media folder (whose rights are those of the process that runs it). A row keeps core's
 * words as keys and parameters, said in the reader's language when the card shows it. A plugin's step writes its
 * values when it runs, so the component's administrator language is loaded for it, as the administrator page it was
 * written for had it.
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
        return new JobPolicy(label: 'COM_ALFA_TASKS_HANDLER_SETUP_CHECKLIST', weight: JobPolicy::LIGHT, priority: 6, initialUnits: 1, rerunOnMerge: true, everyMinutes: 360);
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

        // A plugin's step says its values in words when it runs: the component's administrator texts are loaded for it.
        if ($from < $to) {
            Factory::getApplication()->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
        }

        $checks = $from < $to ? SetupHelper::checks() : [];
        $rows = [];

        for ($index = $from; $index < $to; $index++) {
            $check = $checks[(string) $ids[$index]] ?? null;

            if ($check === null) {
                continue;
            }

            // A step that throws fails alone (a plugin's among them): kept as not checked, with why, and the steps after
            // it run. A failure that ended the run's transaction ends this step of the job instead, which must not keep
            // what the server discarded.
            try {
                $row = SetupHelper::checkRow(check: $check);
            } catch (Throwable $e) {
                if (TransactionState::endedBy(db: $db, failure: $e)) {
                    throw $e;
                }

                $row = SetupHelper::failedRow(check: $check, failure: $e);
            }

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

        // The site template changes outside the shop: the notice of the places its product pages leave out is brought in
        // line with it here, every six hours, as well as after each write of the sections.
        SectionTemplateCheck::notify(db: Factory::getContainer()->get(DatabaseInterface::class));
    }

    protected function sentence(array $summary): ?NotificationText
    {
        $missing = (int) ($summary['required_missing'] ?? 0);

        return $missing > 0 ? NotificationText::of(NotificationText::SENTENCES, NotificationText::plural('COM_ALFA_SETUP_STORED_REQUIRED_MISSING', $missing)) : null;
    }
}
