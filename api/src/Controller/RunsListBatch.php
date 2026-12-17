<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Model\AlfaAdminModel;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiListActions;
use Alfa\Component\Alfa\Administrator\Service\BatchRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Throwable;

/**
 * A list's Batch over the REST API, the one batch of every resource whose list has one (ApiListActions): as a save
 * goes through Joomla's ApiController to the resource's model, the batch goes to the model the list's Batch button
 * runs, through Joomla's AdminModel::batch() with that model's batch commands (AlfaAdminModel::batch()).
 *
 * POST v1/alfa/<resource>/batch takes the Batch dialog's post as JSON, {"cid": [12, 14], "batch": {...}}: the records
 * ticked and the dialog's fields by their names in the dialog, every record and value named by its id. Joomla's web
 * services have no batch of their own. The task asks the resource's Edit permission, as the list's Batch button does
 * ({@see HasApiGuards::taskActions()}). The answer is 200 with meta.batch: the records, the dialog's fields run and the
 * messages the commands said; the values the model refuses answer 422, each at its pointer, nothing written; a batch
 * the commands refuse whole answers 409 with their sentence. Uses {@see AnswersFromServices}.
 *
 * @since  3.0.0
 */
trait RunsListBatch
{
    /**
     * The most records one batch request names.
     *
     * @since  3.0.0
     */
    public const BATCH_MOST = 1000;

    /**
     * Run the list's Batch.
     *
     * @return static
     *
     * @throws ResourceNotFound When the resource's list has no Batch (404).
     *
     * @since  3.0.0
     */
    public function batch()
    {
        if (!ApiListActions::batches(resource: $this->contentType)) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        $model = $this->getModel(ApiListActions::modelName(resource: $this->contentType), 'Administrator', ['ignore_request' => true]);

        if (!$model instanceof AlfaAdminModel) {
            throw new Save(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'), 500);
        }

        $dialog = $model->batchFields();
        $body = $this->bodyObject(example: '{"cid": [12, 14], "batch": {"' . $dialog[0] . '": ...}}');
        $warnings = $this->unknownKeys(body: $body, keys: ['cid', 'batch'], what: 'a batch');
        $fields = $body['batch'] ?? null;
        $refusals = [];

        if (!\is_array($fields) || $fields === [] || array_is_list($fields)) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send batch, an object of the Batch dialog\'s fields: ' . implode(', ', $dialog) . '.', pointer: '/batch');
            $fields = [];
        }

        array_push($warnings, ...$this->unknownKeys(body: $fields, keys: $dialog, what: 'the Batch dialog', pointer: '/batch'));
        [$ids, $idRefusals] = $this->listRecords(value: $body['cid'] ?? null, purpose: 'the records the batch changes');
        array_push($refusals, ...$idRefusals);

        if ($refusals !== []) {
            return $this->refuse(refusals: $refusals);
        }

        // Each record's context, as FormController::batch() names it: com_alfa.<the model's name>.<id>.
        $context = 'com_alfa.' . strtolower($model->getName());
        $commands = array_intersect_key($fields, array_flip($dialog));
        $contexts = [];

        foreach ($ids as $id) {
            $contexts[$id] = $context . '.' . $id;
        }

        // The messages the commands say are the batch's answer; the ones queued before are not.
        $told = \count($this->app->getMessageQueue());
        $what = 'The batch of ' . $this->contentType . ' #' . StaffWords::few($ids, ', #') . ' was not done over REST';
        $done = $this->attempt(work: static fn (): bool => (bool) $model->batch($commands, $ids, $contexts), what: $what);
        $messages = $this->listMessages(told: $told);

        if (!$done) {
            $error = $model->getError(null, false);

            if ($error instanceof BatchRefusedException) {
                return $this->refuse(refusals: $error->refusals);
            }

            $failure = self::failureOf(error: $error);

            if ($failure !== null) {
                throw $this->failed(failure: $failure, what: $what, sentence: Text::_('COM_ALFA_API_NOT_FINISHED'));
            }

            // The model's error, else the refusal it queued as its list shows one.
            return $this->refuse(refusals: [new Refusal(code: 'refused', sentence: self::listRefusal(error: $error, otherwise: $this->queuedRefusal(told: $told) ?: 'The batch was refused.'), status: Refusal::CONFLICT)]);
        }

        $document = $this->app->getDocument();
        $document->addMeta('batch', ['cid' => array_values(array_unique($ids)), 'changed' => array_keys($commands), 'messages' => $messages]);

        if ($warnings !== []) {
            $document->addMeta('warnings', $warnings);
        }

        $this->app->setHeader('status', '200', true);

        return $this;
    }

    /**
     * The records a list's action names, cid as the list posts the ticked rows (the Batch, the Check-in, the Change
     * status): a list of 1 to BATCH_MOST ids, and a refusal at the pointer of each one that is not an id. The model
     * refuses an id that is not one of its records (AlfaAdminModel::judgeSelection()).
     *
     * @param mixed $value The list sent.
     * @param string $purpose What the records are, for the refusal of a list that is not one ('the records the batch
     *                        changes').
     *
     * @return array{0: list<int>, 1: list<Refusal>}
     *
     * @since  3.0.0
     */
    protected function listRecords(mixed $value, string $purpose): array
    {
        if (!\is_array($value) || !array_is_list($value) || $value === []) {
            return [[], [new Refusal(code: 'invalid', sentence: 'send cid, the list of ' . $purpose . ', [12, 14].', pointer: '/cid')]];
        }

        if (\count($value) > self::BATCH_MOST) {
            return [[], [new Refusal(code: 'invalid', sentence: 'send at most ' . self::BATCH_MOST . ' records a request; ' . \count($value) . ' were sent.', pointer: '/cid')]];
        }

        $ids = [];
        $refusals = [];

        foreach ($value as $index => $id) {
            $one = \is_int($id) ? $id : (\is_string($id) && preg_match('/^[1-9][0-9]{0,9}$/D', $id) === 1 ? (int) $id : 0);

            if ($one < 1) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send an id, a whole number above 0.', pointer: '/cid/' . $index);
            }

            $ids[] = $one;
        }

        return [$ids, $refusals];
    }

    /**
     * What a list's model said while it ran a list's action, each {type, title} in plain words: the messages queued since
     * the queue held $told of them, which are the action's answer; the ones queued before are not.
     *
     * @param int $told How many messages the queue held before the action.
     *
     * @return list<array{type: string, title: string}>
     *
     * @since  3.0.0
     */
    protected function listMessages(int $told): array
    {
        $messages = [];

        foreach (\array_slice($this->app->getMessageQueue(), $told) as $message) {
            $text = self::plain(text: (string) ($message['message'] ?? ''));

            if ($text !== '') {
                $messages[] = ['type' => (string) ($message['type'] ?? 'message'), 'title' => $text];
            }
        }

        return $messages;
    }

    /**
     * The sentence a list's model refused an action with, in plain words; $otherwise when it gave none.
     *
     * @param mixed $error The model's error (a sentence or a refusal thrown as one; never a failure).
     * @param string $otherwise The sentence when the model gave none.
     *
     * @since  3.0.0
     */
    protected static function listRefusal(mixed $error, string $otherwise): string
    {
        $sentence = $error instanceof Throwable ? RefusedException::textOf($error) : self::plain(text: (string) $error);

        return $sentence !== '' ? $sentence : $otherwise;
    }
}
