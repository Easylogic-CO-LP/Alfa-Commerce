<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller\Traits;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Session\Session;

/**
 * The one way an administrator endpoint that answers JSON refuses a request: status 403, a plain sentence in Joomla's
 * JSON error ({"success":false,"message":"...","messages":...,"data":null}, the keys of the endpoints' other answers),
 * and the request ends there. The form token is checked first, before anything is read or written, then the
 * permission. A script reads the refusal as it reads any other error of the endpoint (the answer is not ok, its
 * message says why), never an HTML page or a redirect.
 *
 *   $this->requireToken();                                   a bad token: 403, "The security token did not match..."
 *   $this->requirePermission(AlfaHelper::can(section: 'items', action: 'edit'));
 *                                                            a user without the right: 403, "You don't have permission..."
 *
 * Every JSON endpoint of the administrator's controllers refuses through it; tests/admin/json-refusal-suite.php posts a
 * bad token to each of them.
 *
 * @since  2.3.0
 */
trait JsonRefusalTrait
{
    /**
     * The request's form token, else refused (403, Joomla's invalid token sentence). Read as Joomla's
     * Session::checkToken() reads it, the X-CSRF-Token header or the field named by the token, but never sent on to the
     * login page as Joomla sends a session on its first request: a script asked for JSON.
     *
     *   a form's field holding the token, or a script's X-CSRF-Token header   passes
     *   a token of another session, or none                                   refused, 403
     *   postOnly and opened as a link (a GET), even with the token            refused, 405
     *
     * @param string $method Where the field is read: post (the default), get, or request (either).
     * @param bool $postOnly Whether only a POST may ask: an endpoint that changes something.
     *
     * @return void
     *
     * @since  2.3.0
     */
    protected function requireToken(string $method = 'post', bool $postOnly = false): void
    {
        $token = Session::getFormToken();
        $held = $this->input->server->get('HTTP_X_CSRF_TOKEN', '', 'alnum') === $token
            || (string) $this->input->{$method}->get($token, '', 'alnum') !== '';

        if (!$held) {
            $this->refuseRequest(Text::_('JINVALID_TOKEN_NOTICE'));
        }

        if ($postOnly && strtoupper((string) $this->input->getMethod()) !== 'POST') {
            $this->refuseRequest(Text::_('JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN'), 405);
        }
    }

    /**
     * The user's right, else refused (403, the sentence given, or Joomla's own that the user has no permission).
     *
     *   requirePermission(AlfaHelper::can(section: 'items', action: 'edit'))   a user without it: refused, 403
     *
     * @param bool $allowed Whether the user may.
     * @param string $sentence The refusal in plain words, translated; '' for Joomla's own.
     *
     * @return void
     *
     * @since  2.3.0
     */
    protected function requirePermission(bool $allowed, string $sentence = ''): void
    {
        if (!$allowed) {
            $this->refuseRequest($sentence !== '' ? $sentence : Text::_('JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN'));
        }
    }

    /**
     * How the controller refuses: in JSON. A controller whose JSON endpoints also take a form's post gives its own,
     * sending the form back to its page with the sentence and every other request to refuseInJson() (the cart builder).
     *
     * @param string $sentence The refusal in plain words, translated.
     * @param int $status The HTTP status.
     *
     * @return void Never returns: the application is closed.
     *
     * @since  2.3.0
     */
    protected function refuseRequest(string $sentence, int $status = 403): void
    {
        $this->refuseInJson($sentence, $status);
    }

    /**
     * The refusal in JSON: the status, Joomla's JSON error with the sentence, and the application closed, so nothing
     * after the call runs.
     *
     * @param string $sentence The refusal in plain words, translated.
     * @param int $status The HTTP status: 403, or 405 for a link opened where only a POST may ask.
     *
     * @return void Never returns: the application is closed.
     *
     * @since  2.3.0
     */
    protected function refuseInJson(string $sentence, int $status = 403): void
    {
        $app = WebApp::of($this->app);

        $app->setHeader('status', (string) $status, true);
        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->sendHeaders();

        echo new JsonResponse(null, $sentence, true);

        $app->close();
    }
}
