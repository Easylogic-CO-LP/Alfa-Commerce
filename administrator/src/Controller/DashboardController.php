<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Card\AttentionStrip;
use Alfa\Component\Alfa\Administrator\Card\CardRegistry;
use Alfa\Component\Alfa\Administrator\Card\DashboardSurface;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ChartHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardChecks;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFiguresStore;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Throwable;

/**
 * The Dashboard's actions on what it reads: Update all (every check the page reads), Check again (one tile's check),
 * and the follow of the runs while the page is open. Every check runs in the background in bounded steps; the page
 * the action was pressed on is the one it returns to (the request's return, an internal address), the Dashboard by
 * default. A POST with the form token each; the checks are the shop's, and each tile still answers to its own
 * permission (a tile the viewer may not see is neither shown nor run).
 *
 * @since  2.3.0
 */
class DashboardController extends BaseController
{
    /**
     * The most runs one follow asks after: a work bound of the follow, above the checks a Dashboard reads.
     *
     * @since  2.3.0
     */
    private const FOLLOW_JOBS = 20;

    /**
     * Update all: run every check the Dashboard reads (its figures and each tile's stored check), due now, each joining
     * a run of its kind already waiting or running, and go back: the tiles show their checks running and the top line
     * counts them, the page following them as they end.
     *
     * @since  2.3.0
     */
    public function updateAll(): void
    {
        $this->setRedirect(url: Route::_(url: $this->back(), xhtml: false));

        if (!$this->posted()) {
            return;
        }

        $update = DashboardChecks::updateAll();

        if ($update['queued'] === 0) {
            $this->setMessage(text: Text::_('COM_ALFA_DASHBOARD_UPDATE_FAILED'), type: 'error');

            return;
        }

        $this->setMessage(
            text: Text::plural('COM_ALFA_DASHBOARD_UPDATE_STARTED', $update['queued'])
                . ($update['failed'] > 0 ? ' ' . Text::plural('COM_ALFA_DASHBOARD_UPDATE_SOME_FAILED', $update['failed']) : ''),
            type: $update['failed'] > 0 ? 'warning' : 'info',
        );
    }

    /**
     * Check again on one tile (&tile=owner:id): the job of the stored result it reads, due now, joining one of its kind
     * already waiting or running (one waiting for a start ahead is so started now), and go back to the page it was
     * pressed on, where the tile shows its check running.
     *
     * @since  2.3.0
     */
    public function recheck(): void
    {
        $this->setRedirect(url: Route::_(url: $this->back(), xhtml: false));

        if (!$this->posted()) {
            return;
        }

        $tile = AttentionStrip::find(tiles: CardRegistry::tiles(screen: CardRegistry::SCREEN_DASHBOARD), key: RequestScalar::string($this->input, 'tile'));

        if ($tile === null) {
            $this->setMessage(text: Text::_('COM_ALFA_DASHBOARD_RECHECK_NONE'), type: 'warning');

            return;
        }

        $result = $tile->result();

        try {
            // A check waiting for a start ahead is started now: the ask joins its job, which becomes due now.
            $waited = StoredResult::startsAt(status: $result->status()) !== null;
            $queued = $result::owe();
            TaskStaff::dueNow(id: $queued->id);
        } catch (Throwable $e) {
            Log::add('Dashboard: ' . $result::key() . ' could not be queued: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, 'com_alfa');
            $this->setMessage(text: Text::_('COM_ALFA_DASHBOARD_RECHECK_FAILED'), type: 'error');

            return;
        }

        $this->setMessage(text: Text::sprintf($queued->joined && !$waited ? 'COM_ALFA_DASHBOARD_RECHECK_JOINED' : 'COM_ALFA_DASHBOARD_RECHECK_STARTED', DashboardChecks::label(source: $result)), type: 'info');
    }

    /**
     * The follow of the runs an open Dashboard shows running (&jobs=, their ids): whether any has ended, one read of
     * their states; and when one has, the top line and every surface drawn again by their own layouts, with the charts'
     * data, for the page to put in place. The runs themselves are worked by the runner (the staff kick of the open
     * page, the schedule), never here. JSON: {ended} or {ended, line, surfaces, charts}.
     *
     * @since  2.3.0
     */
    public function follow(): void
    {
        $app = WebApp::of($this->app);

        if (strtoupper($this->input->getMethod()) !== 'POST' || !Session::checkToken('post')) {
            $this->respond(data: null, message: Text::_('JINVALID_TOKEN_NOTICE'));

            return;
        }

        $jobs = \array_slice(array_values(array_unique(array_filter(array_map('intval', preg_split('/\s+/', RequestScalar::string($this->input->post, 'jobs')) ?: [])))), 0, self::FOLLOW_JOBS);

        if (!DashboardChecks::ended(jobs: $jobs)) {
            $this->respond(data: ['ended' => false]);

            return;
        }

        $scope = DashboardFiguresStore::cardScope(status: (new DashboardFiguresStore())->status());
        $surfaces = [];

        foreach (DashboardSurface::cases() as $surface) {
            $surfaces[$surface->value] = CardRegistry::render(CardRegistry::SCREEN_DASHBOARD, $surface, $scope);
        }

        $this->respond(data: [
            'ended' => true,
            'line' => LayoutHelper::render(
                'dashboard.checks',
                ['checks' => DashboardChecks::statuses(sources: DashboardChecks::sources())],
                null,
                ['component' => 'com_alfa', 'client' => 1],
            ),
            'surfaces' => $surfaces,
            // The charts the surfaces drew publish their data on this request's page; the page takes them in its place.
            'charts' => (object) $app->getDocument()->getScriptOptions(ChartHelper::OPTIONS_KEY),
        ]);
    }

    /**
     * Whether the request is a POST with the form token; else the message says so.
     *
     * @since  2.3.0
     */
    private function posted(): bool
    {
        if (strtoupper($this->input->getMethod()) === 'POST' && $this->checkToken(method: 'post', redirect: false)) {
            return true;
        }

        $this->setMessage(text: Text::_('JINVALID_TOKEN_NOTICE'), type: 'error');

        return false;
    }

    /**
     * The page to go back to: the one the request names, when it is internal, else the Dashboard.
     *
     * @since  2.3.0
     */
    private function back(): string
    {
        $return = AlfaHelper::returnAddress(input: $this->input);

        return $return !== '' ? $return : AttentionStrip::PAGE;
    }

    /**
     * Joomla's JSON envelope ({success, message, data}), and the application closed.
     *
     * @param array|null $data The answer; null for a refusal.
     * @param string $message The refusal's words.
     *
     * @since  2.3.0
     */
    private function respond(?array $data, string $message = ''): void
    {
        $app = WebApp::of($this->app);

        $app->setHeader('Content-Type', 'application/json', true);
        $app->sendHeaders();
        echo $data === null ? new JsonResponse(null, $message, true) : new JsonResponse($data);
        $app->close();
    }
}
