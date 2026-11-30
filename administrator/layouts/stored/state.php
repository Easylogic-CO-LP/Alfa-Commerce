<?php

/**
 * Where a stored result stands, the block its page opens with: never checked, running (the job followed on the page by
 * the progress layout), checked how long ago and when, failed with its reason, or out of date since a change; the
 * moment of the last complete result when another state is shown; the next scheduled run; and the one action, "Check
 * again", a POST that queues the same job and comes back to the page it was pressed on (its return, this page).
 * Moments are said as StoredMoment says them, "9 minutes ago (30/11, 12:30)".
 *
 * Available $displayData:
 *   - status  (array)  StoredResult::status()
 *   - recheck (string) The task URL of the action, '' for none
 *   - words   (array)  Language keys that word the states, by state (never, running, complete, failed, stale), and
 *                      recheck for the action's label; a state not named takes the shared wording
 *   - follow  (bool)   Follow a running job on the page (the progress layout); false where the page cannot. Only a
 *                      user who may use Tools follows one: the progress layout asks the Background screen's own endpoint
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * @since  2.3.0
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredMoment;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Session\Session;

$status = (array) ($displayData['status'] ?? []);
$recheck = (string) ($displayData['recheck'] ?? '');
$state = (string) ($status['state'] ?? StoredResult::STATE_NEVER);
$summary = $status['summary'] ?? null;
$words = (array) ($displayData['words'] ?? []) + [
    'never' => 'COM_ALFA_STORED_STATE_NEVER',
    'running' => 'COM_ALFA_STORED_STATE_RUNNING',
    'complete' => 'COM_ALFA_STORED_CHECKED',
    'failed' => 'COM_ALFA_STORED_STATE_FAILED',
    'stale' => 'COM_ALFA_STORED_STATE_STALE',
    'recheck' => 'COM_ALFA_STORED_RECHECK',
];
$e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

// A stored moment as the lines say it: how long ago, then when, in the reader's time zone and short date format.
$checked = static fn (?string $utc): string => Text::sprintf((string) $words['complete'], StoredMoment::when(utc: (string) $utc));

$finishedAt = \is_array($summary) ? (string) ($summary['finished_at'] ?? '') : '';

// A job that waits is never said to run: one waiting for its start says when, one waiting to be picked up says so.
$startsAt = StoredResult::startsAt(status: $status);
$onSentence = match (true) {
    $startsAt !== null => Text::sprintf('COM_ALFA_STORED_STATE_QUEUED_AT', StoredMoment::date(utc: $startsAt)),
    (string) ($status['job']['state'] ?? '') === Tasks::STATE_PENDING => Text::_('COM_ALFA_STORED_STATE_QUEUED'),
    default => Text::_((string) $words['running']),
};
$sentence = match ($state) {
    StoredResult::STATE_NEVER => Text::_((string) $words['never']),
    StoredResult::STATE_RUNNING => $onSentence,
    StoredResult::STATE_FAILED => Text::sprintf((string) $words['failed'], $e($status['failure'] ?? '')),
    StoredResult::STATE_STALE => Text::sprintf((string) $words['stale'], StoredMoment::when(utc: (string) ($status['stale_since'] ?? ''))),
    default => $checked($finishedAt),
};
$class = match ($state) {
    StoredResult::STATE_FAILED => 'alert-danger',
    StoredResult::STATE_STALE, StoredResult::STATE_NEVER => 'alert-warning',
    default => 'alert-info',
};
?>
<div class="alert <?php echo $class; ?> d-flex flex-wrap align-items-center gap-3 stored-state" role="status" data-stored-state="<?php echo $e($state); ?>">
    <div class="flex-grow-1">
        <?php echo $sentence; ?>
        <?php if (\is_array($summary) && $state !== StoredResult::STATE_COMPLETE) : ?>
            <span class="d-block small"><?php echo $checked($finishedAt); ?></span>
        <?php endif; ?>
        <span class="d-block small text-muted">
            <?php echo !empty($status['scheduled']) ? Text::sprintf('COM_ALFA_STORED_NEXT_RUN', StoredMoment::date(utc: (string) ($status['next_run_at'] ?? ''))) : Text::_('COM_ALFA_STORED_NOT_SCHEDULED'); ?>
        </span>
    </div>
    <?php if ($recheck !== '') : ?>
        <?php // The same job queued again; the task comes back to this page, which follows the job. ?>
        <form method="post" action="<?php echo $e($recheck); ?>" class="mb-0">
            <input type="hidden" name="<?php echo Session::getFormToken(); ?>" value="1">
            <input type="hidden" name="return" value="<?php echo $e(AlfaHelper::returnPage()); ?>">
            <?php // A check waiting for a start ahead is started now by the same action: its job, joined, becomes due now. ?>
            <button type="submit" class="btn btn-sm btn-secondary"><?php echo Text::_($startsAt !== null ? 'COM_ALFA_STORED_CHECK_NOW' : (string) $words['recheck']); ?></button>
        </form>
    <?php endif; ?>
</div>
<?php if (($displayData['follow'] ?? true) && \is_array($status['job'] ?? null) && (bool) Factory::getApplication()->getIdentity()?->authorise('alfa.tools', 'com_alfa')) : ?>
    <?php // The job, followed while the page is open (one waiting for a start ahead, from that start); it loads the page
          // again when the job ends. ?>
    <?php echo LayoutHelper::render('tasks.progress', ['job' => $status['job'], 'missing' => false, 'id' => (int) $status['job']['id'], 'startsAt' => (string) $startsAt], JPATH_ADMINISTRATOR . '/components/com_alfa/layouts'); ?>
<?php endif; ?>
