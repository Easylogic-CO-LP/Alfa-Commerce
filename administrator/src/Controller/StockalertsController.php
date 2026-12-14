<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Model\StockalertsModel;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * The Stock alerts list's one task: delete the chosen requests. A request is never edited: it is the customer's.
 *
 * @since  3.0.0
 */
class StockalertsController extends BaseController
{
    /**
     * Delete the requests chosen in the list, one or many, by somebody allowed to
     * ({@see StockalertsModel::mayDelete()}), on a POST with the form's token.
     *
     * @return void
     *
     * @throws NotAllowed When the user may not delete requests.
     *
     * @since  3.0.0
     */
    public function delete(): void
    {
        $this->checkToken();

        if (!StockalertsModel::mayDelete(user: $this->app->getIdentity())) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $this->setRedirect(Route::_('index.php?option=com_alfa&view=stockalerts', false));
        $ids = array_map('intval', (array) $this->input->post->get('cid', [], 'array'));

        if (array_filter($ids, static fn (int $id): bool => $id > 0) === []) {
            $this->setMessage(Text::_('JGLOBAL_NO_ITEM_SELECTED'), 'warning');

            return;
        }

        try {
            $deleted = (new StockAlerts(Factory::getContainer()->get(DatabaseInterface::class)))->delete(ids: $ids);
        } catch (Throwable $e) {
            $this->setMessage(ErrorText::of($e), 'error');

            return;
        }

        $this->setMessage(Text::plural('COM_ALFA_STOCKALERTS_N_ITEMS_DELETED', $deleted));
    }
}
