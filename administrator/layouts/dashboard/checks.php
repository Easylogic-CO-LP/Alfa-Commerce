<?php

/**
 * The Dashboard's top line: how fresh everything the page shows is, and Update all. Its moment is the oldest of the
 * checks the page reads (its figures and the stored check of each tile the viewer may see), so it never claims more
 * than is true; changes made since and a check that failed are said after it, and Update all follows after a dot,
 * with what it does as its title. While any check runs the line counts the checks done instead and offers nothing,
 * and the page follows the runs (dashboard-follow.js), the tiles and this line drawn again in place as each ends. A
 * check whose job waits for a start ahead (a burst of changes gathered into one run) is not counted as running: its
 * tile says when it starts, and the page follows it from that moment (data-starts-in) when it comes within the stretch
 * the page's kick asks for (Runner::STAFF_REPEAT_CAP_SECONDS); a later one is followed by the next page load.
 *
 * Available $displayData:
 *   - checks (array) DashboardChecks::statuses(): list of {label, status}
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * @since  2.3.0
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Card\AttentionStrip;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredMoment;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

$checks = (array) ($displayData['checks'] ?? []);
$e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$runs = [];
$running = 0;
$oldest = null;
$never = false;
$changed = false;
$failed = null;
$firstStart = null;

foreach ($checks as $check) {
    $status = (array) ($check['status'] ?? []);
    $state = (string) ($status['state'] ?? '');
    $finished = (string) ($status['summary']['finished_at'] ?? '');

    $startsAt = StoredResult::startsAt(status: $status);

    if ($state === StoredResult::STATE_RUNNING && $startsAt === null) {
        $running++;
        $runs[] = (int) ($status['job']['id'] ?? 0);
    } elseif ($startsAt !== null && StoredMoment::secondsUntil(utc: $startsAt) <= Runner::STAFF_REPEAT_CAP_SECONDS) {
        // Followed from its start, which the page's kick asks for within its stretch; a later one, the next page load.
        $runs[] = (int) ($status['job']['id'] ?? 0);
        $firstStart = $firstStart === null ? $startsAt : min($firstStart, $startsAt);
    }

    if ($finished === '') {
        $never = true;
    } else {
        $oldest = $oldest === null ? $finished : min($oldest, $finished);
    }

    $changed = $changed || $state === StoredResult::STATE_STALE || ($startsAt !== null && !empty($status['stale_since']));
    $failed ??= $state === StoredResult::STATE_FAILED
        ? Text::sprintf('COM_ALFA_DASHBOARD_CHECKS_FAILED', (string) ($check['label'] ?? ''), TaskDocument::shortError(error: (string) ($status['failure'] ?? '')))
        : null;
}

$runs = array_values(array_filter($runs));
$said = match (true) {
    $running > 0 => [Text::sprintf('COM_ALFA_DASHBOARD_CHECKS_RUNNING', \count($checks) - $running, \count($checks))],
    $oldest === null => [Text::_('COM_ALFA_DASHBOARD_CHECKS_NEVER')],
    default => [
        $never ? Text::_('COM_ALFA_DASHBOARD_CHECKS_SOME_NEVER') : Text::sprintf('COM_ALFA_DASHBOARD_CHECKS_AS_OF', StoredMoment::when(utc: $oldest)),
        $changed ? Text::_('COM_ALFA_DASHBOARD_CHECKS_CHANGED') : '',
        (string) $failed,
    ],
};
$help = Text::_('COM_ALFA_DASHBOARD_UPDATE_ALL_HELP');
?>
<div class="stored-line small text-muted d-flex flex-wrap align-items-baseline gap-2" role="status" data-dashboard-checks
    data-running="<?php echo $e(implode(' ', $runs)); ?>"
    <?php if ($runs !== []) : ?>
        data-url="<?php echo $e(Route::_('index.php?option=com_alfa&task=dashboard.follow', false)); ?>" data-token="<?php echo $e(Session::getFormToken()); ?>"
        data-pause="<?php echo Runner::STAFF_REPEAT_MS; ?>" data-cap="<?php echo Runner::STAFF_REPEAT_CAP_SECONDS * 1000; ?>"
        data-starts-in="<?php echo $running === 0 && $firstStart !== null ? (StoredMoment::secondsUntil(utc: $firstStart) + 1) * 1000 : 0; ?>"
    <?php endif; ?>>
    <span><?php echo $e(implode(' ', array_filter($said, static fn (string $sentence): bool => $sentence !== ''))); ?></span>
    <?php // Update all, after its dot, only while nothing runs: a run already under way is what the line says instead. ?>
    <?php if ($running === 0) : ?>
        <span class="d-inline-flex align-items-baseline gap-2"><span aria-hidden="true">&middot;</span>
            <form method="post" action="<?php echo $e(Route::_('index.php?option=com_alfa&task=dashboard.updateAll', false)); ?>" class="mb-0">
                <input type="hidden" name="<?php echo Session::getFormToken(); ?>" value="1">
                <input type="hidden" name="return" value="<?php echo $e(base64_encode(AttentionStrip::PAGE)); ?>">
                <button type="submit" class="btn btn-sm btn-link p-0 align-baseline" title="<?php echo $e($help); ?>"><?php echo Text::_('COM_ALFA_DASHBOARD_UPDATE_ALL'); ?></button>
            </form>
        </span>
    <?php endif; ?>
</div>
