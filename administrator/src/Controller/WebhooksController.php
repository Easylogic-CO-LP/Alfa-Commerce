<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\Traits\AnswersListTasks;
use Joomla\CMS\MVC\Controller\AdminController;

/**
 * The Webhooks list: enable, pause and delete.
 *
 * @since  3.0.0
 */
class WebhooksController extends AdminController
{
    use AnswersListTasks;

    /**
     * Proxy to the edit model.
     *
     * @param string $name Model name.
     * @param string $prefix Model prefix.
     * @param array $config Configuration array.
     *
     * @return \Joomla\CMS\MVC\Model\BaseDatabaseModel
     *
     * @since  3.0.0
     */
    public function getModel($name = 'Webhook', $prefix = 'Administrator', $config = ['ignore_request' => true])
    {
        return parent::getModel($name, $prefix, $config);
    }

    /**
     * A webhook is enabled or paused, the screen's own words.
     *
     * @since  3.0.0
     */
    protected function statePrefix(): string
    {
        return 'COM_ALFA_WEBHOOKS';
    }
}
