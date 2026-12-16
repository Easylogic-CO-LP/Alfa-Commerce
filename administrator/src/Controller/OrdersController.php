<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\Traits\UnlocksRows;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\ReconciliationJob;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\Router\Route;
use Throwable;

/**
 * Orders list controller class.
 *
 * @since  1.0.0
 */
class OrdersController extends AdminController
{
    use UnlocksRows;

    /**
     * The messages after the list's tasks speak of orders, in the words of its buttons: an order that comes back from
     * the trash is restored, not published.
     *
     * @var string
     *
     * @since  3.0.0
     */
    protected $text_prefix = 'COM_ALFA_ORDERS';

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
    public function getModel($name = 'Order', $prefix = 'Administrator', $config = ['ignore_request' => true]): object
    {
        return parent::getModel($name, $prefix, $config);
    }

    /**
     * Queue the reconciliation check, due now, and go back to the list: the orders its two attention filters list are
     * those the check keeps. A second ask while one waits or runs joins it. A POST with the form token, by a user who
     * may view orders.
     *
     * @throws NotAllowed Without a POST, the form token or the right to view orders.
     *
     * @since  3.0.0
     */
    public function recheckReconciliation(): void
    {
        // Back to the page it was pressed on (its return), the orders list by default.
        $this->setRedirect(url: Route::_(url: AlfaHelper::returnAddress(input: $this->input) ?: 'index.php?option=com_alfa&view=orders', xhtml: false));

        if (strtoupper($this->input->getMethod()) !== 'POST' || !$this->checkToken(method: 'post', redirect: false)) {
            $this->setMessage(text: Text::_('JINVALID_TOKEN_NOTICE'), type: 'error');

            return;
        }

        if (!AlfaHelper::can(section: 'orders', action: 'view', user: $this->app->getIdentity())) {
            throw new NotAllowed(message: Text::_('JERROR_ALERTNOAUTHOR'), code: 403);
        }

        try {
            $queued = TaskStaff::askNow(queued: ReconciliationJob::enqueue());
        } catch (Throwable $e) {
            Log::add('Reconciliation check: the check could not be queued: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, 'com_alfa');
            $this->setMessage(text: Text::_('COM_ALFA_RECONCILIATION_RECHECK_FAILED'), type: 'error');

            return;
        }

        $this->setMessage(text: Text::_($queued->joined ? 'COM_ALFA_RECONCILIATION_RECHECK_JOINED' : 'COM_ALFA_RECONCILIATION_RECHECK_QUEUED'), type: 'info');
    }
}
