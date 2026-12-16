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
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;

/**
 * A list's Change status over the REST API, the one of every resource whose list has one (ApiListActions): the states
 * its buttons set (Publish 1, Unpublish 0, Archive 2, Move to trash -2, as each list offers them: a webhook's Enable
 * and Pause are 1 and 0, an order's Move to trash and Restore from the trash -2 and 1) and, where the list has them,
 * Feature and Unfeature. Each runs the model the list's buttons run through the method they call, AdminModel::publish()
 * for a state and the model's featured() for the flag, with the permission they ask, Change State alone
 * ({@see HasApiGuards::taskActions()}).
 *
 * POST v1/alfa/<resource>/state takes {"cid": [12, 14], "state": 0}, POST v1/alfa/<resource>/featured takes
 * {"cid": [12, 14], "featured": 1}: the records ticked, as the list posts them, by id. A value the list does not set, an
 * id that is not one, and an id that is no record of the list answer 422, each at its pointer, nothing changed. The
 * answer is 200 with meta.state (or meta.featured): the records, the value, the ones changed now, the ones the change
 * kept as they were (another user has one open, a rule of the model keeps it) and the messages the model said. A change
 * the model refuses whole, or one that leaves every record it names as it was, answers 409 with the model's sentence.
 *
 * For a controller that uses {@see HasApiGuards}: it reads the selection and the model's messages as the list's Batch
 * does ({@see RunsListBatch}).
 *
 * @since  3.0.0
 */
trait RunsListStatus
{
    /**
     * The words of each state a list sets.
     *
     * @since  3.0.0
     */
    private const STATE_WORDS = [1 => 'published', 0 => 'unpublished', 2 => 'archived', -2 => 'trashed'];

    /**
     * Give the records the state, as the list's Publish, Unpublish, Archive and Move to trash do.
     *
     * @return static
     *
     * @throws ResourceNotFound When the resource's list has no Change status (404).
     *
     * @since  3.0.0
     */
    public function changeState()
    {
        $model = $this->statusModel();
        $states = $model::listStates();

        if ($states === []) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        $body = $this->bodyObject(example: '{"cid": [12, 14], "state": ' . $states[0] . '}');
        $warnings = $this->unknownKeys(body: $body, keys: ['cid', 'state'], what: 'a change of state');
        $state = self::listValue(value: $body['state'] ?? null, values: $states);
        $words = implode(', ', array_map(static fn (int $one): string => $one . ' (' . self::STATE_WORDS[$one] . ')', $states));
        $refusals = $state === null ? [new Refusal(code: 'invalid', sentence: 'send state, one of ' . $words . '.', pointer: '/state')] : [];
        $ids = $this->judgedRecords(model: $model, value: $body['cid'] ?? null, purpose: 'the records to change', refusals: $refusals);

        if ($refusals !== [] || $state === null) {
            return $this->refuse(refusals: $refusals);
        }

        $column = $model->getTable()->getColumnAlias('published');
        $before = $model->listValues(ids: $ids, column: $column);
        $told = \count($this->app->getMessageQueue());
        $done = $this->attempt(
            work: static function () use ($model, $ids, $state): bool {
                return (bool) $model->publish($ids, $state);
            },
            what: $this->listWork(name: 'state', ids: $ids),
        );

        return $this->answerListChange(model: $model, name: 'state', value: $state, done: $done, ids: $ids, before: $before, after: $model->listValues(ids: $ids, column: $column), told: $told, warnings: $warnings);
    }

    /**
     * Feature the records (1) or take them off the featured ones (0), as the list's Feature and Unfeature do.
     *
     * @return static
     *
     * @throws ResourceNotFound When the resource's list has no Feature (404).
     *
     * @since  3.0.0
     */
    public function changeFeatured()
    {
        $model = $this->statusModel();

        if (!method_exists($model, 'featured')) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        $body = $this->bodyObject(example: '{"cid": [12, 14], "featured": 1}');
        $warnings = $this->unknownKeys(body: $body, keys: ['cid', 'featured'], what: 'a change of featured');
        $value = self::listValue(value: $body['featured'] ?? null, values: [1, 0]);
        $refusals = $value === null ? [new Refusal(code: 'invalid', sentence: 'send featured, 1 (featured) or 0 (not featured).', pointer: '/featured')] : [];
        $ids = $this->judgedRecords(model: $model, value: $body['cid'] ?? null, purpose: 'the records to change', refusals: $refusals);

        if ($refusals !== [] || $value === null) {
            return $this->refuse(refusals: $refusals);
        }

        $before = $model->listValues(ids: $ids, column: 'featured');
        $told = \count($this->app->getMessageQueue());
        $done = $this->attempt(
            work: static fn (): bool => (bool) $model->featured($ids, $value),
            what: $this->listWork(name: 'featured', ids: $ids),
        );

        return $this->answerListChange(model: $model, name: 'featured', value: $value, done: $done, ids: $ids, before: $before, after: $model->listValues(ids: $ids, column: 'featured'), told: $told, warnings: $warnings);
    }

    /**
     * The record model the list's buttons run, as this controller makes its models: the resource's name in the singular.
     *
     * @throws ResourceNotFound When the resource has no record model of Alfa's (404).
     *
     * @since  3.0.0
     */
    private function statusModel(): AlfaAdminModel
    {
        $model = $this->getModel(ApiListActions::modelName(resource: $this->contentType), '', ['ignore_request' => true]);

        if (!$model instanceof AlfaAdminModel) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $model;
    }

    /**
     * The value sent, when it is one of the values the list sets: a whole number, or its digits as text.
     *
     * @param mixed $value The value sent.
     * @param list<int> $values The values the list sets.
     *
     * @since  3.0.0
     */
    private static function listValue(mixed $value, array $values): ?int
    {
        $number = \is_int($value) ? $value : (\is_string($value) && preg_match('/^-?[0-9]$/D', $value) === 1 ? (int) $value : null);

        return $number !== null && \in_array($number, $values, true) ? $number : null;
    }

    /**
     * The records the change names (cid): their ids, every refusal of the list sent added to $refusals, and, when the
     * ids are ids, the refusal of each that is no record of the list (AlfaAdminModel::judgeSelection()).
     *
     * @param AlfaAdminModel $model The list's model.
     * @param mixed $value The list sent.
     * @param string $purpose What the records are, for the refusal of a list that is not one.
     * @param list<Refusal> $refusals The refusals so far.
     *
     * @return list<int>
     *
     * @since  3.0.0
     */
    private function judgedRecords(AlfaAdminModel $model, mixed $value, string $purpose, array &$refusals): array
    {
        [$ids, $selectionRefusals] = $this->listRecords(value: $value, purpose: $purpose);

        if ($selectionRefusals === []) {
            [, $selectionRefusals] = $model->judgeSelection(records: $ids);
        }

        array_push($refusals, ...$selectionRefusals);

        return array_values(array_unique($ids));
    }

    /**
     * What a change of a list's records did not do, as the log says it when the change failed.
     *
     * @param string $name The value's name: state or featured.
     * @param list<int> $ids The records.
     *
     * @since  3.0.0
     */
    private function listWork(string $name, array $ids): string
    {
        return 'The ' . $name . ' of ' . $this->contentType . ' #' . StaffWords::few($ids, ', #') . ' was not changed over REST';
    }

    /**
     * Answer a list's change: 409 with the model's sentence when it refused the change whole, or when every record it
     * names was left as it was, and that no reason was given when there is none; 500 when the model's error is a
     * failure ({@see self::failureOf()}); otherwise 200 with meta.<name>: the records, the value, the ones changed now,
     * the ones kept as they were and what the model said.
     *
     * @param AlfaAdminModel $model The list's model.
     * @param string $name The value's name: state or featured.
     * @param int $value The value asked.
     * @param bool $done Whether the model's method says it ran.
     * @param list<int> $ids The records, as the change names them.
     * @param array<int, int> $before Each record's value before.
     * @param array<int, int> $after Each record's value after.
     * @param int $told How many messages the queue held before the change.
     * @param list<array{code: string, title: string, pointer: string}> $warnings The keys the body sent and the change
     *                                                                            does not take.
     *
     * @return static
     *
     * @since  3.0.0
     */
    private function answerListChange(AlfaAdminModel $model, string $name, int $value, bool $done, array $ids, array $before, array $after, int $told, array $warnings)
    {
        $messages = $this->listMessages(told: $told);
        $changed = [];
        $kept = [];

        foreach ($ids as $id) {
            $was = $before[$id] ?? null;

            if (($after[$id] ?? $was) !== $value) {
                $kept[] = $id;
            } elseif ($was !== $value) {
                $changed[] = $id;
            }
        }

        if (!$done || \count($kept) === \count($ids)) {
            $error = $model->getError(null, false);
            $failure = self::failureOf(error: $error);

            if ($failure !== null) {
                throw $this->failed(failure: $failure, what: $this->listWork(name: $name, ids: $ids), sentence: Text::_('COM_ALFA_API_NOT_FINISHED'));
            }

            // A model's own refusal (one that waits for a confirmation says how to send it) is answered as it is.
            if ($error instanceof RefusedException) {
                return $this->refuse(refusals: [$error->refusal]);
            }

            $sentence = self::listRefusal(error: $error, otherwise: implode(' ', array_column($messages, 'title')));

            // A plugin that says no and nothing else.
            if ($sentence === '') {
                throw new Save(Text::_('COM_ALFA_ACTION_REFUSED_NO_REASON'), Refusal::CONFLICT);
            }

            return $this->refuse(refusals: [new Refusal(code: 'refused', sentence: $sentence, status: Refusal::CONFLICT)]);
        }

        $document = $this->app->getDocument();
        $document->addMeta($name, ['cid' => $ids, $name => $value, 'changed' => $changed, 'kept' => $kept, 'messages' => $messages]);

        if ($warnings !== []) {
            $document->addMeta('warnings', $warnings);
        }

        $this->app->setHeader('status', '200', true);

        return $this;
    }
}
