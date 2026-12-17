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
use Alfa\Component\Alfa\Administrator\Controller\Traits\HasFeaturedTasks;
use Alfa\Component\Alfa\Administrator\Controller\Traits\UnlocksRows;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\User\User;

/**
 * Items list controller class.
 *
 * @since  1.0.0
 */
class ItemsController extends AdminController
{
    use AnswersListTasks;
    use HasFeaturedTasks;
    use UnlocksRows;

    /**
     * Restore the selected archived products to the active catalogue.
     *
     * An archived product is kept for the history of earlier orders, and
     * publishing never brings it back: this is the one way back. The item model
     * has each product judged by the inventory service and, when it passes,
     * written unpublished with one recorded operation; it reports every product's
     * outcome in the message queue.
     *
     * An explicit operator action: a POST with the form token, by a Super User.
     *
     *
     * @throws NotAllowed Without a POST, the form token or Super User rights.
     *
     * @since  2.0.0
     */
    public function restoreArchived(): void
    {
        if (strtoupper((string) $this->input->getMethod()) !== 'POST') {
            throw new NotAllowed(message: Text::_('JERROR_ALERTNOAUTHOR'), code: 405);
        }

        if (!$this->checkToken(method: 'post', redirect: false)) {
            throw new NotAllowed(message: Text::_('JINVALID_TOKEN_NOTICE'), code: 403);
        }

        $user = $this->app->getIdentity();

        if (!$user instanceof User || !$user->authorise(action: 'core.admin', assetname: 'com_alfa')) {
            throw new NotAllowed(message: Text::_('JERROR_ALERTNOAUTHOR'), code: 403);
        }

        $this->setRedirect(url: $this->getRedirectUrlToList());

        $pks = array_values(array_filter(
            array_map('intval', (array) $this->input->get(name: 'cid', default: [], filter: 'array')),
            static fn (int $id): bool => $id > 0,
        ));

        if ($pks === []) {
            $this->setMessage(text: Text::_('JGLOBAL_NO_ITEM_SELECTED'), type: 'warning');

            return;
        }

        $this->getModel()->restoreArchived(pks: $pks);
    }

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
    public function getModel($name = 'Item', $prefix = 'Administrator', $config = ['ignore_request' => true]): object
    {
        return parent::getModel($name, $prefix, $config);
    }
}
