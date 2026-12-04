<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 *
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller\Traits;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Joomla\CMS\Response\JsonResponse;

/**
 * The guard and the reply shared by every Tools-screen AJAX endpoint. The guard refuses through JsonRefusalTrait.
 *
 * Extracted because a second endpoint appeared. While these lived as private methods
 * on one controller, any new maintenance endpoint (including one serving
 * plugin-contributed actions) had to restate the permission check and the response
 * envelope, and a restatement is where the two eventually drift: one endpoint
 * validating the token, the next forgetting to.
 *
 * @since  2.0.0
 */
trait HasToolsAjaxTrait
{
    /**
     * The CSRF token, accepted in GET or POST, then the Tools permission; refused through JsonRefusalTrait (which every
     * controller using this trait uses too: 403 and the sentence in JSON), so a caller may simply invoke it first and
     * continue. The token comes first, so a refused request reads nothing.
     *
     * What this does NOT decide is whether the request may change state: a mutating action is additionally held to a
     * POST with a one-time key by the endpoint, once it knows which action it is; an endpoint that only a POST may ask
     * says so (postOnly, a link opened instead is refused with 405).
     *
     * @param bool $postOnly Whether only a POST may ask.
     *
     * @return void
     *
     * @since  2.0.0
     */
    private function ajaxGuard(bool $postOnly = false): void
    {
        $this->requireToken('request', $postOnly);
        $this->requirePermission($this->app->getIdentity()->authorise('alfa.tools', 'com_alfa'));
    }

    /**
     * Emit Joomla's JSON envelope ({success, message, data}) and close the app.
     *
     * @param array<string, mixed> $data Payload, returned under `data` on success.
     * @param bool $success Success flag.
     * @param string $message Message; used as the error text when failing.
     *
     *
     * @since  2.0.0
     */
    private function ajaxRespond(array $data = [], bool $success = true, string $message = ''): void
    {
        $app = WebApp::of($this->app);

        $app->setHeader('Content-Type', 'application/json', true);
        $app->sendHeaders();

        echo $success
            ? new JsonResponse($data, $message !== '' ? $message : null)
            : new JsonResponse(null, $message, true);

        $app->close();
    }
}
