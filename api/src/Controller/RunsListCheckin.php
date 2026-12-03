<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Model\AlfaAdminModel;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiListActions;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;

/**
 * A list's Check-in over the REST API, the one check-in of every resource whose list has one (ApiListActions): the
 * records left checked out by someone, their edit locks released by the resource's model's checkin(), the one the
 * list's Check-in button runs (AlfaAdminModel::checkin()).
 *
 * POST v1/alfa/<resource>/checkin takes the ticked records as JSON, {"cid": [12, 14]}. The task asks the resource's
 * Edit permission, as the list shows its Check-in button ({@see HasApiGuards::taskActions()}); a record locked by
 * someone else is released only for a user who may use Global Check-in, as on the list. The answer is 200 with
 * meta.checkin (the records named and how many of them were locked and are released now) and meta.message, the
 * list's sentence; an id that is not one answers 422 at its pointer, a record that does not exist 422 at its pointer,
 * nothing released; a check-in the model refuses (a record locked by someone else) answers 409 with the list's
 * sentence. Uses {@see AnswersFromServices} and {@see RunsListBatch::listRecords()}.
 *
 * @since  2.3.0
 */
trait RunsListCheckin
{
    /**
     * Release the edit locks of the records named.
     *
     * @return static
     *
     * @throws ResourceNotFound When the resource's list has no Check-in (404).
     *
     * @since  2.3.0
     */
    public function checkin()
    {
        if (!ApiListActions::checksIn(resource: $this->contentType)) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        $model = $this->getModel(ApiListActions::modelName(resource: $this->contentType), '', ['ignore_request' => true]);

        if (!$model instanceof AlfaAdminModel) {
            throw new Save(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'), 500);
        }

        $body = $this->bodyObject(example: '{"cid": [12, 14]}');
        $warnings = $this->unknownKeys(body: $body, keys: ['cid'], what: 'a check-in');
        [$ids, $refusals] = $this->listRecords(value: $body['cid'] ?? null, purpose: 'the records to check in');

        if ($refusals !== []) {
            return $this->refuse(refusals: $refusals);
        }

        $told = \count($this->app->getMessageQueue());
        $released = $model->checkin($ids);

        if ($released === false) {
            $error = $model->getError(null, false);

            if ($error instanceof RefusedException) {
                return $this->refuse(refusals: [$error->refusal]);
            }

            // The model's error, else the refusal it queued as its list shows one.
            $said = self::listRefusal(error: $error, otherwise: $this->queuedRefusal(told: $told));

            return $this->refuse(refusals: [new Refusal(code: 'refused', sentence: Text::sprintf('JLIB_APPLICATION_ERROR_CHECKIN_FAILED', $said), status: Refusal::CONFLICT)]);
        }

        $document = $this->app->getDocument();
        $document->addMeta('checkin', ['cid' => array_values(array_unique($ids)), 'checked_in' => (int) $released]);
        $document->addMeta('message', Text::plural('COM_ALFA_N_ITEMS_CHECKED_IN', (int) $released));

        if ($warnings !== []) {
            $document->addMeta('warnings', $warnings);
        }

        $this->app->setHeader('status', '200', true);

        return $this;
    }

    /**
     * The records a list's action names and the refusal of each value that is not an id ({@see RunsListBatch}).
     *
     * @param mixed $value The list sent.
     * @param string $purpose What the records are.
     *
     * @return array{0: list<int>, 1: list<Refusal>}
     *
     * @since  2.3.0
     */
    abstract protected function listRecords(mixed $value, string $purpose): array;
}
