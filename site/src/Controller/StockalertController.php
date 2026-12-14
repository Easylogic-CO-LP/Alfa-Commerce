<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * The link of a back-in-stock e-mail that deletes the request it answered, with the address kept for it.
 *
 * @since  3.0.0
 */
class StockalertController extends BaseController
{
    /**
     * Delete the request the link's secret names, and say so on the shop's first page.
     *
     * A link opened from a mailbox, with no session and nobody signed in: the secret, made for that one request, is
     * what allows it. It carries no id and no address, and the only thing it can do is delete.
     *
     * @return void
     *
     * @since  3.0.0
     */
    public function unsubscribe(): void
    {
        $secret = (string) RequestScalar::read($this->input, 'token', '', 'alnum');
        $this->setRedirect(Uri::base());

        try {
            $forgotten = (new StockAlerts(Factory::getContainer()->get(DatabaseInterface::class)))->forget(secret: $secret);
        } catch (Throwable $e) {
            Log::add('A back-in-stock request was not deleted from its e-mail: ' . ErrorText::of($e), Log::ERROR, StockAlerts::LOG);
            $this->setMessage(Text::_('COM_ALFA_STOCK_ALERT_NOT_DELETED'), 'error');

            return;
        }

        $this->setMessage(Text::_($forgotten ? 'COM_ALFA_STOCK_ALERT_DELETED' : 'COM_ALFA_STOCK_ALERT_DELETED_BEFORE'), $forgotten ? 'message' : 'notice');
    }
}
