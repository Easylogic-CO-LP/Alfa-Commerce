<?php

/**
 * Where a stored result stands, the block its page opens with: never checked, running (the job followed on the page by
 * the progress layout), checked at a moment with its age, failed with its reason, or out of date since a change; the
 * moment of the last complete result when another state is shown; the next scheduled run; and the one action, "Check
 * again", a POST that queues the same job.
 *
 * Available $displayData:
 *   - status  (array)  StoredResult::status()
 *   - recheck (string) The task URL of the action, '' for none
 *   - words   (array)  Language keys that word the states, by state (never, running, complete, failed, stale), and
 *                      recheck for the action's label; a state not named takes the shared wording
 *   - follow  (bool)   Follow a running job on the page (the progress layout); false where the page cannot
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * @since  2.3.0
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Session\Session;

$status = (array) ($displayData['status'] ?? []);
$recheck = (string) ($displayData['recheck'] ?? '');
$words = (array) ($displayData['words'] ?? []);
$state = (string) ($status['state'] ?? StoredResult::STATE_NEVER);
$summary = $status['summary'] ?? null;
$word = static fn (string $key): string => (string) ($words[$key] ?? ('COM_ALFA_STORED_STATE_' . strtoupper($key)));
$e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

// A stored moment (UTC) in the user's time zone, with how long ago it was; none as a dash.
$date = static fn (?string $utc): string => $utc === null || $utc === '' ? '-' : HTMLHelper::_('date', $utc, Text::_('DATE_FORMAT_LC5'));
$age = static fn (?string $utc): string => $utc === null || $utc === '' ? '' : HTMLHelper::_('date.relative', $utc);
$checked = static fn (?string $utc): string => Text::sprintf('COM_ALFA_STORED_CHECKED', $date($utc), $age($utc));

$class = match ($state) {
    StoredResult::STATE_FAILED => 'alert-danger',
    StoredResult::STATE_STALE, StoredResult::STATE_NEVER => 'alert-warning',
    default => 'alert-info',
};
$finishedAt = \is_array($summary) ? (string) ($summary['finished_at'] ?? '') : '';
?>
<div class="alert <?php echo $class; ?> d-flex flex-wrap align-items-center gap-3 stored-state" role="status" data-stored-state="<?php echo $e($state); ?>">
    <div class="flex-grow-1">
        <?php echo match ($state) {
            StoredResult::STATE_NEVER => Text::_($word('never')),
            StoredResult::STATE_RUNNING => Text::_($word('running')),
            StoredResult::STATE_FAILED => Text::sprintf($word('failed'), $e($status['failure'] ?? '')),
            StoredResult::STATE_STALE => Text::sprintf($word('stale'), $date((string) ($status['stale_since'] ?? ''))),
            default => $checked($finishedAt),
        }; ?>
        <?php if (\is_array($summary) && $state !== StoredResult::STATE_COMPLETE) : ?>
            <span class="d-block small"><?php echo $checked($finishedAt); ?></span>
        <?php endif; ?>
        <span class="d-block small text-muted">
            <?php echo !empty($status['scheduled']) ? Text::sprintf('COM_ALFA_STORED_NEXT_RUN', $date((string) ($status['next_run_at'] ?? ''))) : Text::_('COM_ALFA_STORED_NOT_SCHEDULED'); ?>
        </span>
    </div>
    <?php if ($recheck !== '') : ?>
        <form method="post" action="<?php echo $e($recheck); ?>" class="mb-0">
            <input type="hidden" name="<?php echo Session::getFormToken(); ?>" value="1">
            <button type="submit" class="btn btn-sm btn-secondary"><?php echo Text::_($word('recheck')); ?></button>
        </form>
    <?php endif; ?>
</div>
<?php if (($displayData['follow'] ?? true) && \is_array($status['job'] ?? null)) : ?>
    <?php // The job running, followed while the page is open; it loads the page again when the job ends. ?>
    <?php echo LayoutHelper::render('tasks.progress', ['job' => $status['job'], 'missing' => false, 'id' => (int) $status['job']['id']], JPATH_ADMINISTRATOR . '/components/com_alfa/layouts'); ?>
<?php endif; ?>
