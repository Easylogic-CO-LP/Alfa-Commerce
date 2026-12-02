<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;

/**
 * The webhook a route names, as the Webhooks screen finds it: a row of the consumers of the shop's changes of the kind
 * webhook. An extension's row in the same table is not a webhook, and a route naming one answers 404, as one naming
 * nothing does.
 *
 * @since  2.3.0
 */
trait FindsWebhooks
{
    /**
     * The webhook's stored row.
     *
     * @param int $id The webhook.
     *
     * @throws ResourceNotFound When there is no webhook of that id (404).
     *
     * @since  2.3.0
     */
    protected function requireWebhook(int $id): object
    {
        $stored = OutboundConsumers::find(id: $id);

        if ($stored === null || (string) $stored->kind !== OutboundConsumers::KIND_WEBHOOK) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $stored;
    }
}
