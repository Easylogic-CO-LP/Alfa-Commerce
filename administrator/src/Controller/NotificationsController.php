<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\Traits\JsonRefusalTrait;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\SyncHelper;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryEffectOutbox;
use Alfa\Component\Alfa\Administrator\Service\Setup\ContentLanguageNotice;
use Alfa\Component\Alfa\Administrator\Service\Setup\InformationNotices;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\RunnerHealth;
use Alfa\Component\Alfa\Administrator\Service\Task\RunnerTrigger;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

/**
 * Notifications controller, the async endpoints behind the backend bell: `panel`
 * (re-render the badge component), `markRead` and `dismiss`. The history screen is a
 * plain display and needs no task of its own.
 *
 * A BaseController on purpose: an AdminController would also answer delete, publish,
 * check-in and reordering tasks that this store has no use for, guarded only by the
 * core permissions. Reading needs alfa.notifications.view; marking read and dismissing
 * need alfa.notifications.edit.state and a row the user is allowed to see
 * ({@see NotificationHelper::changeable()}). Writes go through {@see NotificationHelper}.
 *
 * @since  1.0.0
 */
class NotificationsController extends BaseController
{
    use JsonRefusalTrait;

    /**
     * Async endpoint for the toolbar badge. Returns the rendered badge COMPONENT (button
     * + panel) as HTML: the same `renderBadge()` the toolbar uses on page load, so the
     * JS just swaps the node in place (no client-side building). `&open=1` preserves the
     * open state across the refresh.
     *
     *
     * @since  1.0.0
     */
    public function panel(): void
    {
        $app = WebApp::of($this->app);

        // State-touching async endpoint (runs the cached integrity sync): require the token.
        if (!Session::checkToken('get')) {
            $app->setHeader('status', '403 Forbidden', true);
            $app->sendHeaders();
            $app->close();
        }

        $this->assertCanView();

        // This async fetch (fired after page load by integrity-check.js) is where the
        // 24h-cached integrity check runs, never during page render. Then it returns the
        // freshly-rendered component so the badge reloads with any change.
        SyncHelper::syncIntegrity();

        // Same throttled pattern for stock movements still owed: a request that was cut
        // off cannot warn about itself, so the bell fetch notices it; no scheduler needed.
        InventoryEffectOutbox::syncNotice();

        // And for work a save owes and its request did not finish: its attention notice every few minutes, and the
        // background work's health notice; the work itself runs in the bell's tick below. Finished tasks are
        // pruned at most once an hour.
        Tasks::recoverThrottled();
        RunnerHealth::sync();
        Tasks::pruneThrottled();

        // And for expired notifications: deleted here at most once an hour, never on a
        // page render (every read already leaves them out).
        NotificationHelper::purgeThrottled();

        // A site language with no published content language is said here too.
        ContentLanguageNotice::sync();

        // And what the administrators are told rather than asked to do: Joomla's page cache, a library a
        // feature needs that is missing or disabled, online sales off, the products priced only from a larger
        // quantity than they sell from (at most every ten minutes) and the Alfa extensions not built for this
        // version (at most every hour).
        InformationNotices::sync();

        $app->setHeader('Content-Type', 'text/html; charset=utf-8', true);
        $app->sendHeaders();

        // The page the bell is on, handed by its script, so a record a notification opens goes back there.
        echo NotificationHelper::renderBadge((bool) RequestScalar::int($this->input, 'open'), (string) RequestScalar::read($this->input, 'return', '', 'base64'));

        // Then, when work is due, the bell's tick: the request every Alfa Commerce page already
        // makes, so the background work keeps running while Alfa Sync is disabled. The badge is answered first and the
        // response finished where the server allows; otherwise the badge waits at most the tick.
        if (Runner::due()) {
            RunnerTrigger::afterResponse(trigger: 'bell', budgetMs: Runner::TICK_MS, inlineMs: Runner::TICK_MS);
        }

        $app->close();
    }

    /**
     * Mark a notification read (records the current user).
     *
     *
     * @since  1.0.0
     */
    public function markRead(): void
    {
        $this->requireToken();

        $row = $this->changeableRow();

        if ($row !== null) {
            NotificationHelper::markRead(id: (int) $row->id, userId: (int) $this->app->getIdentity()->id);
        }

        $this->respondJson(['ok' => true]);
    }

    /**
     * Dismiss a notification -> archive it to history.
     *
     *
     * @since  1.0.0
     */
    public function dismiss(): void
    {
        // 'request' so both the badge POST and the history-view GET link work (token still required).
        $this->requireToken('request');

        $row = $this->changeableRow();

        if ($row !== null) {
            NotificationHelper::dismiss(id: (int) $row->id);
        }

        // The bell panel calls this over XHR and wants JSON; the history list
        // links to it with a plain anchor, and a browser landing on a JSON body
        // is a dead end; send that caller back to the list it came from.
        if ($this->wantsJson()) {
            $this->respondJson(['ok' => true]);
        }

        $this->app->enqueueMessage(Text::_('COM_ALFA_NOTIFY_DISMISSED_MSG'), 'message');
        $this->setRedirect(Route::_('index.php?option=com_alfa&view=notifications', false));
    }

    /**
     * The notification the request names, when the user may change it (NotificationHelper::changeable(), the rule the
     * REST API asks too), else refused: the permission missing, or a row hidden from the user.
     *
     * @return object|null The row, or null when there is none.
     *
     * @since  2.3.0
     */
    private function changeableRow(): ?object
    {
        try {
            return NotificationHelper::changeable(id: (int) RequestScalar::int($this->input, 'id'));
        } catch (NotAllowed $e) {
            $this->refuseRequest(ErrorText::of($e));

            return null;
        }
    }

    /**
     * How the bell's endpoints refuse (JsonRefusalTrait): the bell's request, a script asking for JSON, takes the JSON
     * refusal; the history list's Dismiss link, a page opened in the browser, goes back to the list with the sentence.
     *
     * @param string $sentence The refusal in plain words, translated.
     * @param int $status The HTTP status, for the JSON refusal.
     *
     * @return void Never returns: the application is closed.
     *
     * @since  2.3.0
     */
    protected function refuseRequest(string $sentence, int $status = 403): void
    {
        if ($this->wantsJson()) {
            $this->refuseInJson($sentence, $status);
        }

        $this->setRedirect(Route::_('index.php?option=com_alfa&view=notifications', false), $sentence, 'error');
        $this->redirect();
    }

    /**
     * Does this caller expect JSON (an explicit format, or a fetch/XHR request)?
     *
     *
     * @since  1.0.0
     */
    private function wantsJson(): bool
    {
        if (\in_array(RequestScalar::read($this->input, 'format', '', 'word'), ['json', 'raw'], true)) {
            return true;
        }

        $server = $this->input->server;

        return strtolower((string) $server->getString('HTTP_X_REQUESTED_WITH', '')) === 'xmlhttprequest'
            || str_contains((string) $server->getString('HTTP_ACCEPT', ''), 'application/json');
    }

    /**
     * Guard: the current user may see the notification centre.
     *
     *
     * @throws NotAllowed When alfa.notifications.view is not granted.
     *
     * @since  2.0.0
     */
    private function assertCanView(): void
    {
        if (!NotificationHelper::canView()) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    /**
     * Emit a JSON response and end the request.
     *
     * @param array $payload The data to encode.
     *
     *
     * @since  1.0.0
     */
    private function respondJson(array $payload): void
    {
        $app = WebApp::of($this->app);

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->sendHeaders();

        echo json_encode($payload);

        $app->close();
    }
}
