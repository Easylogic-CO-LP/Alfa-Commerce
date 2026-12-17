<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Card\AttentionStrip;
use Alfa\Component\Alfa\Administrator\Card\CardRegistry;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardChecks;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFiguresStore;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;

/**
 * The Dashboard over the REST API, as it reads for its viewer and through the code its buttons run (DashboardChecks):
 *
 * - GET v1/alfa/dashboard: its figures as its job kept them (the day they were read on, the row of tiles, each
 *   period's takings and signals), for a user who may view orders, as the cards that show them; its checks, each with
 *   its name, state, the line the Dashboard says of it, when it was checked and its run; and the tiles of its attention
 *   strip this viewer sees that have something to act on: severity, kind, figure, sentence, lines, when, and whether
 *   Check again is offered (recheck);
 * - POST v1/alfa/dashboard/update: Update all, every check the viewer's Dashboard reads due now, each joining a run of
 *   its kind already waiting or running: 202 with the Dashboard, meta.update (queued, joined, failed, jobs) and the
 *   Dashboard's sentence;
 * - POST v1/alfa/dashboard/tiles/:tile/recheck: Check again on one tile, named by its key, its extension and its name
 *   as core.com_alfa:prices: 202 with its check, Location naming the run's task, meta.message; a tile the viewer does
 *   not see 404.
 *
 * The Dashboard opens for every administrator user, and so do these; each tile and the figures answer to their own
 * permissions, as on the page.
 *
 * @since  3.0.0
 */
class DashboardController extends ApiController
{
    use HasApiGuards;
    use AnswersStoredResults;

    /**
     * The content type of the item.
     *
     * @var string
     * @since  3.0.0
     */
    protected $contentType = 'dashboard';

    /**
     * What each task asks: nothing beyond the API's sign-in, as the Dashboard; its tiles and figures ask their own.
     *
     * @param string $task The task.
     *
     * @since  3.0.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'displayItem', 'update', 'recheck' => ApiTaskAccess::asks(),
            default => null,
        };
    }

    /**
     * The Dashboard as it reads for this viewer.
     *
     * @param int|null $id Unused: there is one Dashboard.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function displayItem($id = null)
    {
        return $this->answer(data: self::dashboard());
    }

    /**
     * Update all ({@see DashboardChecks::updateAll()}).
     *
     * @return static
     *
     * @throws Save When no check could be asked for (500), each logged.
     *
     * @since  3.0.0
     */
    public function update()
    {
        $update = DashboardChecks::updateAll();

        if ($update['queued'] === 0) {
            throw new Save($update['message'], 500);
        }

        $this->answer(data: self::dashboard(), status: 202);
        $this->app->getDocument()->addMeta('update', ['queued' => $update['queued'], 'joined' => $update['joined'], 'failed' => $update['failed'], 'jobs' => $update['jobs']]);
        $this->app->getDocument()->addMeta('message', $update['message']);

        return $this;
    }

    /**
     * Check again on one tile ({@see DashboardChecks::recheck()}).
     *
     * @return static
     *
     * @throws RefusedException When the viewer sees no such tile (404).
     * @throws Save When its check could not be queued (500), logged.
     *
     * @since  3.0.0
     */
    public function recheck()
    {
        $tile = $this->routeText(name: 'tile');
        $recheck = $this->attempt(
            work: static fn (): ?array => DashboardChecks::recheck(tile: $tile),
            what: 'Dashboard: the check of ' . $tile . ' was not started over REST',
        );

        if ($recheck === null) {
            throw RefusedException::notFound(code: 'not_found', sentence: Text::_('COM_ALFA_DASHBOARD_RECHECK_NONE'));
        }

        $result = $recheck['result'];
        $this->answer(data: self::check(key: $result::key(), label: DashboardChecks::label(source: $result), status: $result->status()));
        $this->app->getDocument()->addMeta('message', $recheck['message']);
        $this->acceptedFor(job: $recheck['job']);

        return $this;
    }

    /**
     * The Dashboard for this viewer: its figures, its checks and its tiles.
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    private static function dashboard(): array
    {
        $tiles = AttentionStrip::rows(tiles: CardRegistry::tiles(screen: CardRegistry::SCREEN_DASHBOARD))['rows'] ?? [];

        return [
            'id' => 'dashboard',
            // The cards that show the figures answer to the orders' view permission.
            'figures' => AlfaHelper::can(section: 'orders', action: 'view') ? (new DashboardFiguresStore())->figures() : null,
            'checks' => array_map(
                static fn (array $check): array => self::check(key: $check['key'], label: $check['label'], status: $check['status']),
                DashboardChecks::statuses(sources: DashboardChecks::sources()),
            ),
            'tiles' => array_map(static fn (array $row): array => [
                'tile' => (string) $row['tile'],
                'severity' => (string) $row['severity'],
                'kind' => (string) $row['kind'],
                'value' => (string) $row['value'],
                'text' => self::plain(text: (string) $row['text']),
                'lines' => array_values(array_map(static fn (array $line): string => self::plain(text: (string) $line['text']), (array) $row['lines'])),
                'when' => self::plain(text: (string) $row['when']),
                'recheck' => $row['action'] !== [],
            ], $tiles),
        ];
    }

    /**
     * A check as the API publishes it: where it stands ({@see AnswersStoredResults::storedStatus()}), its result's name,
     * its job's name and the Dashboard's line of it.
     *
     * @param string $key The result's key.
     * @param string $label Its job's name.
     * @param array $status Its status (StoredResult::status()).
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    private static function check(string $key, string $label, array $status): array
    {
        return self::storedStatus(key: $key, status: $status) + ['key' => $key, 'label' => $label, 'when' => self::plain(text: AttentionStrip::when(status: $status))];
    }
}
