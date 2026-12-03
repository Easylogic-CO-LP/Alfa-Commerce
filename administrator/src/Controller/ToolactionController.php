<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 *
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\Traits\HasToolsAjaxTrait;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\ToolRegistry;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Joomla\CMS\MVC\Controller\BaseController;
use Throwable;

/**
 * The one endpoint every plugin-contributed maintenance action goes through.
 *
 * NO BRANCHING ON ACTION IDS. This controller never learns what `search.rebuild`
 * means; it validates, delegates and formats. Twenty installed extensions therefore
 * add twenty entries to a registry rather than twenty arms to a conditional, which
 * is the difference between an extension point and a growing switch statement.
 *
 * SPEAKS THE EXISTING CLIENT CONTRACT. The Tools script already knows two shapes: a
 * one-shot call that reports a message, and a plan-then-chunk loop driven by
 * `{processed, next, total, done}`. Both are reproduced here exactly, so a
 * plugin-contributed button reuses the shipped JavaScript unchanged and no extension
 * has to ship a script merely to draw a progress bar.
 *
 * @since  2.0.0
 */
class ToolactionController extends BaseController
{
    use HasToolsAjaxTrait;

    /**
     * Run an action that completes within one request ({@see ToolRegistry::run()}).
     *
     *
     * @since  2.0.0
     */
    public function run(): void
    {
        $this->ajaxGuard();

        if ($this->refuseUnsafe()) {
            return;
        }

        try {
            $result = ToolRegistry::run(
                actionId:  RequestScalar::cmd($this->input, 'action'),
                data:      (array) $this->input->get('data', [], 'array'),
                ownerHint: RequestScalar::string($this->input, 'owner'),
            );
        } catch (Throwable $e) {
            $this->ajaxRespond([], false, ErrorText::of($e));

            return;
        }

        // The message belongs in the DATA payload, not the envelope: the Tools script
        // reads `data.message` and falls back to a generic completion label when it is
        // absent, so an envelope-only message is silently replaced by "Backfill
        // complete." - the action appearing to succeed while saying nothing it meant.
        $this->ajaxRespond($result, true, $result['message']);
    }

    /**
     * Ask an action how much work it has, in the plan shape the client expects ({@see ToolRegistry::plan()}).
     *
     *
     * @since  2.0.0
     */
    public function plan(): void
    {
        $app = WebApp::of($this->app);

        $this->ajaxGuard();

        if ($this->refuseUnsafe()) {
            return;
        }

        $action = RequestScalar::cmd($this->input, 'action');

        try {
            $plan = ToolRegistry::plan(
                actionId:  $action,
                data:      (array) $this->input->get('data', [], 'array'),
                ownerHint: RequestScalar::string($this->input, 'owner'),
            );
        } catch (Throwable $e) {
            $this->ajaxRespond([], false, ErrorText::of($e));

            return;
        }

        // An action that queued a job answers the job's progress page: the screen opens it instead of the bar. A message
        // beside it (the request joined a job already waiting or running) goes to the message area of the page that
        // opens, as Joomla carries messages to the page a redirect opens.
        if ($plan['location'] !== '' && $plan['message'] !== '') {
            $app->enqueueMessage($plan['message'], 'info');
            $app->getSession()->set('application.queue', $app->getMessageQueue());
        }

        // The job's page goes back to the page the tool was started from, which the plan names (ToolButton).
        $location = $plan['location'];
        $from = AlfaHelper::returnAddress(input: $this->input);

        $this->ajaxRespond([
            'plan' => [[
                'table' => $action,
                'total' => $plan['total'],
            ]],
            'location' => $location !== '' && $from !== '' ? $location . '&return=' . rawurlencode(base64_encode($from)) : $location,
        ]);
    }

    /**
     * Advance a chunked action by one step ({@see ToolRegistry::step()}).
     *
     *
     * @since  2.0.0
     */
    public function chunk(): void
    {
        $this->ajaxGuard();

        if ($this->refuseUnsafe()) {
            return;
        }

        try {
            $step = ToolRegistry::step(
                actionId:  RequestScalar::cmd($this->input, 'action'),
                offset:    RequestScalar::int($this->input, 'offset'),
                data:      (array) $this->input->get('data', [], 'array'),
                ownerHint: RequestScalar::string($this->input, 'owner'),
            );
        } catch (Throwable $e) {
            $this->ajaxRespond([], false, ErrorText::of($e));

            return;
        }

        $this->ajaxRespond($step);
    }

    /**
     * Refuse a state-changing action that arrives as a bare GET or without a
     * one-time key ({@see ToolRegistry::refusalOf()}).
     *
     * @return bool True when the request was refused and answered.
     *
     * @since  2.0.0
     */
    private function refuseUnsafe(): bool
    {
        $refusal = ToolRegistry::refusalOf(
            actionId: RequestScalar::cmd($this->input, 'action'),
            ownerHint: RequestScalar::string($this->input, 'owner'),
            input: $this->input,
        );

        if ($refusal === null) {
            return false;
        }

        $this->ajaxRespond([], false, $refusal);

        return true;
    }
}
