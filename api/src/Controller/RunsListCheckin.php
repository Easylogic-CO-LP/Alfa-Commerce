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
use Alfa\Component\Alfa\Administrator\Service\ListUnlock;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;

/**
 * A list's Unlock over the REST API, the one check-in of every resource whose list has one (ApiListActions): the
 * records left checked out by someone, their edit locks released by the method the list's Unlock button runs
 * (AlfaAdminModel::unlock()).
 *
 * POST v1/alfa/<resource>/checkin takes the ticked records as JSON, {"cid": [12, 14]}. The task asks the resource's
 * Edit permission, as the list shows its Unlock button ({@see HasApiGuards::taskActions()}); a record locked by
 * someone else is released only for a user who may use Global Check-in, as on the list. The answer is 200 with
 * meta.checkin (the records named, how many of them were locked and are released now, and the ones another user keeps
 * locked) and meta.message, the list's sentence; an id that is not one answers 422 at its pointer, a record that does
 * not exist 422 at its pointer, nothing released; when nothing was released and something stood in the way (every
 * locked record is another user's) it answers 409 with the list's sentence. Uses {@see AnswersFromServices} and
 * {@see RunsListBatch::listRecords()}.
 *
 * @since  3.0.0
 */
trait RunsListCheckin
{
    /**
     * Release the edit locks of the records named.
     *
     * @return static
     *
     * @throws ResourceNotFound When the resource's list has no Unlock (404).
     *
     * @since  3.0.0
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

        $unlock = $this->attempt(
            work: static fn (): ListUnlock => $model->unlock(ids: $ids),
            what: 'The edit locks of ' . $this->contentType . ' ' . implode(', ', $ids) . ' were not released over REST',
        );
        $said = self::plain(text: $unlock->sentence(textPrefix: $this->listTextPrefix()));

        if ($unlock->failed()) {
            $error = $model->getError(null, false);

            return $this->refuse(refusals: [$error instanceof RefusedException
                ? $error->refusal
                : new Refusal(code: 'refused', sentence: $said, status: Refusal::CONFLICT)]);
        }

        $document = $this->app->getDocument();
        $document->addMeta('checkin', ['cid' => array_values(array_unique($ids)), 'checked_in' => $unlock->released, 'kept' => $unlock->held]);
        $document->addMeta('message', $said);

        if ($warnings !== []) {
            $document->addMeta('warnings', $warnings);
        }

        $this->app->setHeader('status', '200', true);

        return $this;
    }

    /**
     * The prefix of the list's messages, its controller's text_prefix in the administrator.
     *
     * @since  3.0.0
     */
    protected function listTextPrefix(): string
    {
        return 'COM_ALFA';
    }

    /**
     * The records a list's action names and the refusal of each value that is not an id ({@see RunsListBatch}).
     *
     * @param mixed $value The list sent.
     * @param string $purpose What the records are.
     *
     * @return array{0: list<int>, 1: list<Refusal>}
     *
     * @since  3.0.0
     */
    abstract protected function listRecords(mixed $value, string $purpose): array;
}
