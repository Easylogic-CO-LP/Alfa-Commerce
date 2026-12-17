<?php

/**
 * The Background screen following one job (&job=N): its progress, followed while the page is open by the progress
 * script, whose every call is a 2-second tick on this job (task=tasks.process), paced by the answer (the line under
 * the bar says why the page waits). Closing the page loses nothing: the job waits for the next run. When the job
 * ends, one sentence says how, coloured by it, the job's report is printed here, and the page loads itself again so
 * the list below shows the row as it ended. The script fills this layout's elements. Its Back returns to the page the
 * job was started from when the address names one (return), else to the Background list. A page that shows a job
 * waiting for a start ahead (startsAt) says when it starts and follows it from that moment, so looking at it never
 * starts it early; the job's own page (Process now) works it at once.
 *
 * Available $displayData:
 *   - job     (array|null) TaskStaff::job()
 *   - missing (bool)       &job named no job
 *   - id      (int)        the job asked for
 *   - startsAt (string)    UTC, the start a waiting job waits for, to follow it from then; '' to work it now
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * @since  2.2.0
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredMoment;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

$job = $displayData['job'] ?? null;
$e   = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
// Back to the page the job was started from (an internal address the request names), else to the list.
$from = AlfaHelper::returnAddress(input: Factory::getApplication()->getInput());
$list = Route::_($from !== '' ? $from : 'index.php?option=com_alfa&view=tasks');
$back = Text::_($from !== '' ? 'COM_ALFA_TASKS_PROGRESS_RETURN' : 'COM_ALFA_TASKS_PROGRESS_BACK');

if (!empty($displayData['missing'])) : ?>
    <div class="alert alert-warning">
        <?php echo Text::sprintf('COM_ALFA_TASKS_JOB_GONE_ID', (int) ($displayData['id'] ?? 0)); ?>
        <a href="<?php echo $list; ?>"><?php echo $back; ?></a>
    </div>
    <?php return;
endif;

if (!is_array($job)) {
    return;
}

// com_alfa's asset registry, read here too: a page of another component, or a raw AJAX render, has not read it.
$assets = Factory::getApplication()->getDocument()->getWebAssetManager();
$assets->getRegistry()->addExtensionRegistryFile('com_alfa');
$assets->useScript('com_alfa.admin.task-progress');
$key = 'COM_ALFA_TASKS_JOB_STATE_' . strtoupper($job['state']);
// How the job ended, said once and coloured by it, the bar solid in the same colour; the script shows the same when
// the job ends while the page is open.
$ends = [
    Tasks::STATE_DONE => ['COM_ALFA_TASKS_PROGRESS_END_DONE', 'text-success', 'bg-success'],
    Tasks::STATE_FAILED => ['COM_ALFA_TASKS_PROGRESS_END_FAILED', 'text-danger', 'bg-danger'],
    Tasks::STATE_RESOLVED => ['COM_ALFA_TASKS_PROGRESS_END_RESOLVED', 'text-muted', 'bg-secondary'],
];
$ended = $ends[$job['state']] ?? null;
$report = implode(' ', (array) ($job['reportLines'] ?? []));
// A job waiting for a start ahead, on a page that only shows it: followed from that start, a second after it.
$startsAt = (string) ($displayData['startsAt'] ?? '');
$startsIn = $ended === null && StoredMoment::ahead(utc: $startsAt) ? (StoredMoment::secondsUntil(utc: $startsAt) + 1) * 1000 : 0;
?>
<div class="card mb-3" id="job-progress" data-job-progress<?php echo $ended === null ? '' : ' data-job-ended'; ?> data-id="<?php echo (int) $job['id']; ?>" data-token="<?php echo Session::getFormToken(); ?>"
    data-url="<?php echo $e(Route::_('index.php?option=com_alfa&task=tasks.process', false)); ?>" data-starts-in="<?php echo $startsIn; ?>">
    <div class="card-header">
        <?php echo Text::sprintf('COM_ALFA_TASKS_PROGRESS_TITLE', (int) $job['id'], $job['label'] !== '' ? Text::_($job['label']) : ''); ?>
    </div>
    <div class="card-body">
        <div class="progress mb-2" style="height: 1.25rem;">
            <div class="progress-bar<?php echo $ended === null ? ' progress-bar-striped progress-bar-animated' : ' ' . $ended[2]; ?>" data-job-bar role="progressbar"
                style="width: <?php echo (int) $job['percent']; ?>%" aria-valuemin="0" aria-valuemax="100"
                aria-valuenow="<?php echo (int) $job['percent']; ?>" aria-label="<?php echo $e(Text::_('COM_ALFA_TASKS_COL_PROGRESS')); ?>"></div>
        </div>
        <p class="mb-1">
            <?php // The state alone when the total is 0, else the state and how far the job is. ?>
            <?php $units = TaskStaff::unitsText(done: (int) $job['done'], total: (int) $job['total'], percent: (int) $job['percent']); ?>
            <strong data-job-state><?php echo $startsIn > 0 ? $e(Text::sprintf('COM_ALFA_STORED_STATE_WAITING_AT', StoredMoment::date(utc: $startsAt))) : (Text::_($key) === $key ? $e($job['state']) : Text::_($key)); ?></strong><span data-job-units-line<?php echo $units === '' ? ' hidden' : ''; ?>>,
            <span data-job-units><?php echo $e($units); ?></span></span>
        </p>
        <p class="text-danger mb-1" data-job-error<?php echo $job['error'] === '' ? ' hidden' : ''; ?>><?php echo $e(Tasks::errorText($job['error'])); ?></p>
        <p class="text-muted mb-1" data-job-wait hidden></p>
        <?php foreach ($ends as $endState => [$endKey, $endClass]) : ?>
            <p class="<?php echo $endClass; ?> mb-1" data-job-end="<?php echo $e($endState); ?>"<?php echo $job['state'] === $endState ? '' : ' hidden'; ?>><?php echo Text::_($endKey); ?></p>
        <?php endforeach; ?>
        <p class="mb-1" data-job-report<?php echo $report === '' ? ' hidden' : ''; ?>><?php echo $e($report); ?></p>
        <p class="small text-muted mb-2"><?php echo Text::_('COM_ALFA_TASKS_PROGRESS_DESC'); ?></p>
        <a class="btn btn-sm btn-secondary" href="<?php echo $list; ?>"><?php echo $back; ?></a>
    </div>
</div>
