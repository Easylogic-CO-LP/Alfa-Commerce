<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\CartRetentionJob;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Throwable;

/**
 * The Carts list's own tasks.
 *
 * The list is read-only by design (a cart is the shopper's working document),
 * so this carries no edit, publish or delete of a chosen row. What it does
 * carry is the one thing the merchant does TO the list: retention, asked for now.
 *
 * @since  2.0.0
 */
class CartsController extends BaseController
{
    /**
     * Delete the carts nobody has touched for longer than the retention period: the retention job, due now.
     *
     * THE END OF THE CART LIFECYCLE is the shop's own background work (CartRetentionJob), owed once a day and walking
     * the expired carts in bites, so no request deletes them and no total is cut. This door asks for it now: the
     * Carts screen's toolbar, behind the dialog that says what will go, submitted as a POST with the form token by
     * somebody allowed to delete carts. The operator is sent to the Background screen, which follows the job and
     * shows what it deleted.
     *
     *
     * @since  2.0.0
     */
    public function purge(): void
    {
        $this->checkToken();

        if (!AlfaHelper::can(section: 'carts', action: 'delete', user: $this->app->getIdentity())) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $this->setRedirect(Route::_('index.php?option=com_alfa&view=carts', false));

        try {
            $queued = CartRetentionJob::enqueue();
            TaskStaff::dueNow(id: $queued->id);
        } catch (Throwable $e) {
            $this->setMessage(ErrorText::of($e), 'error');

            return;
        }

        $this->setMessage(Text::_($queued->joined ? 'COM_ALFA_CARTS_PURGE_JOINED' : 'COM_ALFA_CARTS_PURGE_QUEUED'));
        $this->setRedirect(Route::_(TaskStaff::progressPage(id: $queued->id, from: 'index.php?option=com_alfa&view=carts'), false));
    }
}
