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
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFiguresStore;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Throwable;

/**
 * The Dashboard's one action: compute its figures again. The figures are their job's, and the page follows it.
 *
 * @since  2.3.0
 */
class DashboardController extends BaseController
{
    /**
     * Queue the Dashboard's figures, due now, and go back to it: the page follows the job and shows the new figures when
     * it ends. A second ask while one waits or runs joins it. A POST with the form token; the figures are the shop's
     * and every card still answers to its own permission.
     *
     * @since  2.3.0
     */
    public function refreshFigures(): void
    {
        $this->setRedirect(url: Route::_(url: 'index.php?option=com_alfa&view=dashboard', xhtml: false));

        if (strtoupper($this->input->getMethod()) !== 'POST' || !$this->checkToken(method: 'post', redirect: false)) {
            $this->setMessage(text: Text::_('JINVALID_TOKEN_NOTICE'), type: 'error');

            return;
        }

        try {
            $queued = DashboardFiguresStore::owe();
            TaskStaff::dueNow(id: $queued->id);
        } catch (Throwable $e) {
            Log::add('Dashboard: the figures could not be queued: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, 'com_alfa');
            $this->setMessage(text: Text::_('COM_ALFA_DASHBOARD_FIGURES_REFRESH_FAILED'), type: 'error');
        }
    }
}
