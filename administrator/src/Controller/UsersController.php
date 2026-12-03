<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Service\Catalog\AccountSearch;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\AdminController;
use RuntimeException;

/**
 * Users list controller class.
 *
 * @since  1.0.0
 */
class UsersController extends AdminController
{
    /**
     * Proxy for getModel.
     *
     * @param string $name Optional. Model name
     * @param string $prefix Optional. Class prefix
     * @param array $config Optional. Configuration array for model
     *
     * @return object The Model
     *
     * @since  1.0.0
     */
    public function getModel($name = 'User', $prefix = 'Administrator', $config = ['ignore_request' => true]): object
    {
        return parent::getModel($name, $prefix, $config);
    }

    /**
     * The search of an account picker, as typed (Joomla's fancy select with remote search, the like term): the accounts
     * of the picker's kind (audience: every account, or the staff) whose name, username or e-mail holds the term, by
     * name, at most a page of them, as the JSON list of {value, text} the picker takes ({@see AccountSearch}). Every
     * account is searched by a price row's User and the users scope fields, the staff by an order status's
     * administrator recipients; each kind is answered to whoever may create or edit in a section whose forms pick it
     * (AccountSearch::SECTIONS), with the form's token.
     *
     * @return void Emits JSON and closes the application.
     *
     * @since  2.3.0
     */
    public function search(): void
    {
        $this->checkToken('get');

        $app = WebApp::of(Factory::getApplication());
        $audience = RequestScalar::cmd($this->input, 'audience', AccountSearch::ALL);

        if (!AccountSearch::permitted(audience: $audience, user: $app->getIdentity())) {
            throw new RuntimeException(Text::_('JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN'), 403);
        }

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->sendHeaders();
        echo json_encode(AccountSearch::search(term: RequestScalar::string($this->input, 'like'), audience: $audience));
        $app->close();
    }
}
