<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 *
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\Traits\JsonRefusalTrait;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\SetupHelper;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Session\Session;

/**
 * Async endpoints for the setup checklist card, the same two-endpoint shape the
 * notification badge uses: `card` re-renders the SINGLE render path fresh and returns
 * HTML for an in-place node swap; `state` persists the current user's open/collapsed
 * preference. Backend-only and token-checked. The card and its state need only entry to
 * Alfa, which the dispatcher already enforces (each row links to a screen that guards
 * itself); provisioning writes site configuration and is kept for administrators.
 *
 * @since  2.0.0
 */
class SetupController extends BaseController
{
    use JsonRefusalTrait;

    /**
     * Return the rendered card. Asked plainly it owes a run of the checklist's job due now ("Check again", the card
     * refreshed after a step was dealt with) and shows the kept checklist with the run on; asked with follow=1 (the
     * card following a run) it owes nothing and shows where the kept checklist stands.
     *
     *
     * @since  2.0.0
     */
    public function card(): void
    {
        $app = WebApp::of($this->app);

        if (!Session::checkToken('get')) {
            $app->setHeader('status', '403 Forbidden', true);
            $app->sendHeaders();
            $app->close();
        }

        $app->setHeader('Content-Type', 'text/html; charset=utf-8', true);
        $app->sendHeaders();

        echo SetupHelper::renderCard(fresh: !$this->input->getBool('follow', false));

        $app->close();
    }

    /**
     * Persist the current user's card presentation state ('open' | 'collapsed').
     *
     *
     * @since  2.0.0
     */
    public function state(): void
    {
        $this->requireToken();

        $app = WebApp::of($this->app);

        SetupHelper::setCardState(RequestScalar::cmd($this->input, 'state', 'open'));

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->sendHeaders();

        echo json_encode(['ok' => true]);

        $app->close();
    }

    /**
     * Run one check's auto-fix (e.g. create the storefront menu items) and return the
     * card, which follows the run of the checklist's job the fix owes. A failed provision
     * answers 409 with the reason as text; the page keeps its current card.
     *
     *
     * @since  2.0.0
     */
    public function provision(): void
    {
        $app = WebApp::of($this->app);

        $this->checkToken();
        $this->assertAdministrator();

        // Answers to the check's own questions (e.g. which menu to create in).
        $answers = [];

        foreach ((array) $this->input->get('answer', [], 'array') as $name => $value) {
            $answers[(string) $name] = (string) $value;
        }

        $result = SetupHelper::provision(RequestScalar::cmd($this->input, 'check'), $answers);

        if (!$result['ok']) {
            $app->setHeader('status', '409 Conflict', true);
            $app->setHeader('Content-Type', 'text/plain; charset=utf-8', true);
            $app->sendHeaders();

            echo $result['error'];

            $app->close();
        }

        $app->setHeader('Content-Type', 'text/html; charset=utf-8', true);
        $app->sendHeaders();

        echo SetupHelper::renderCard(fresh: true);

        $app->close();
    }

    /**
     * Ignore one step of the checklist (a recommended or optional step that is not done) and return the card. A step that is not on the checklist, a required step or a done one answers 409 with the sentence; the page
     * keeps its current card.
     *
     *
     * @since  2.3.0
     */
    public function ignore(): void
    {
        $this->checkToken();
        $this->assertAdministrator();

        $this->answer(SetupHelper::ignore(
            owner: RequestScalar::cmd($this->input, 'owner'),
            checkId: RequestScalar::cmd($this->input, 'check'),
        ));
    }

    /**
     * Show an ignored step again and return the card. Any stored step is taken off the ignored list,
     * whether it is on the checklist now or not. A list that cannot be read or written answers 409 with the sentence.
     *
     *
     * @since  2.3.0
     */
    public function showAgain(): void
    {
        $this->checkToken();
        $this->assertAdministrator();

        $this->answer(SetupHelper::showAgain(
            owner: RequestScalar::cmd($this->input, 'owner'),
            checkId: RequestScalar::cmd($this->input, 'check'),
        ));
    }

    /**
     * Answer a change of the ignored list: 409 with its sentence when it was refused, else the card, the kept checklist
     * read with the list as it now stands (no step is judged again for it).
     *
     * @param array{ok: bool, error: string} $result What the change answered.
     *
     *
     * @since  2.3.0
     */
    private function answer(array $result): void
    {
        $app = WebApp::of($this->app);

        if (!$result['ok']) {
            $app->setHeader('status', '409 Conflict', true);
            $app->setHeader('Content-Type', 'text/plain; charset=utf-8', true);
            $app->sendHeaders();

            echo Text::_($result['error']);

            $app->close();
        }

        $app->setHeader('Content-Type', 'text/html; charset=utf-8', true);
        $app->sendHeaders();

        echo SetupHelper::renderCard();

        $app->close();
    }

    /**
     * Guard: the current user administers com_alfa.
     *
     * Provisioning creates and associates Joomla site menu items (configuration of the
     * site itself, not of one shop section), so it stays with the component's
     * administrators rather than any section permission.
     *
     *
     * @since  2.0.0
     */
    private function assertAdministrator(): void
    {
        if (!$this->app->getIdentity()->authorise('core.admin', 'com_alfa')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }
}
