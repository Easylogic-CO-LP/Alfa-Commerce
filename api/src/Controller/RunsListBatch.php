<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\Database\DatabaseInterface;

/**
 * A list's Batch over the REST API, in the shape the list's Batch dialog posts it: {"cid": [12, 14], "batch": {...}},
 * the records ticked and the dialog's fields, by their names in the dialog, every record and value named by its id.
 * Joomla's web services have no batch of their own (ApiController, ApiModel and the core routes offer none), so the
 * request is read as Joomla's FormController::batch() reads the dialog's post and run by the same code, the list
 * model's batch commands (AdminModel::batch()), with their checks. The answer is 200 with meta.batch: the records, the
 * dialog's fields run and the messages the commands said; a batch the commands refuse whole answers 409 with their
 * sentence. Uses {@see AnswersFromServices}.
 *
 * @since  2.3.0
 */
trait RunsListBatch
{
    /**
     * The most records one batch request names.
     *
     * @since  2.3.0
     */
    public const BATCH_MOST = 1000;

    /**
     * The records a batch names, cid as the dialog posts the ticked rows: a list of 1 to BATCH_MOST record ids, each a
     * record of the table; and the dialog's fields, batch, an object.
     *
     * @param array $body The body.
     * @param string $table The records' table.
     *
     * @return array{0: list<int>, 1: array<string, mixed>, 2: list<Refusal>} The ids, the dialog's fields, the refusals.
     *
     * @since  2.3.0
     */
    protected function batchOf(array $body, string $table): array
    {
        $ids = $body['cid'] ?? null;
        $fields = $body['batch'] ?? null;
        $refusals = [];

        if (!\is_array($fields) || $fields === [] || array_is_list($fields)) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send batch, an object of the Batch dialog\'s fields, {"category_id": [3, 5]}.', pointer: '/batch');
            $fields = [];
        }

        if (!\is_array($ids) || !array_is_list($ids) || $ids === []) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send cid, the list of the records the batch changes, [12, 14].', pointer: '/cid');

            return [[], $fields, $refusals];
        }

        if (\count($ids) > self::BATCH_MOST) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send at most ' . self::BATCH_MOST . ' records a request; ' . \count($ids) . ' were sent.', pointer: '/cid');

            return [[], $fields, $refusals];
        }

        [$found, $idRefusals] = $this->existingIds(value: $ids, table: $table, pointer: '/cid', allowEmpty: false);

        return [$found, $fields, array_merge($refusals, $idRefusals)];
    }

    /**
     * A list of ids, each a row of the table: the ids, and a refusal at the pointer of each one that is not.
     *
     * @param mixed $value The list sent.
     * @param string $table The table its ids are rows of.
     * @param string $pointer Where the list stands in the request.
     * @param bool $allowEmpty Whether an empty list is taken.
     *
     * @return array{0: list<int>, 1: list<Refusal>}
     *
     * @since  2.3.0
     */
    protected function existingIds(mixed $value, string $table, string $pointer, bool $allowEmpty): array
    {
        if (!\is_array($value) || !array_is_list($value) || (!$allowEmpty && $value === [])) {
            return [[], [new Refusal(code: 'invalid', sentence: $allowEmpty ? 'send a list of ids.' : 'send a list of one id or more.', pointer: $pointer)]];
        }

        $ids = [];
        $refusals = [];

        foreach ($value as $index => $id) {
            if (!\is_int($id) && !(\is_string($id) && preg_match('/^[1-9][0-9]{0,9}$/D', $id) === 1)) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send an id, a whole number above 0.', pointer: $pointer . '/' . $index);

                continue;
            }

            if ((int) $id < 1) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send an id, a whole number above 0.', pointer: $pointer . '/' . $index);

                continue;
            }

            $ids[$index] = (int) $id;
        }

        if ($ids === []) {
            return [[], $refusals];
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $found = array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName($table))
                ->whereIn($db->quoteName('id'), array_values(array_unique($ids))),
        )->loadColumn() ?: []);

        foreach ($ids as $index => $id) {
            if (!\in_array($id, $found, true)) {
                $refusals[] = new Refusal(code: 'not_found', sentence: 'there is no record ' . $id . ' to name here.', pointer: $pointer . '/' . $index, status: Refusal::INVALID);
            }
        }

        return [array_values(array_unique($ids)), $refusals];
    }

    /**
     * Run the batch commands on the records through the list's model, as FormController::batch() runs them, and answer:
     * 200 with meta.batch {cid, changed, messages}, or 409 with the commands' sentence when they refused the batch whole
     * (nothing of it written).
     *
     * @param AdminModel $model The list's model, the one its Batch dialog runs.
     * @param array<string, mixed> $commands The batch's values, by command, as the dialog posts them.
     * @param list<int> $ids The records.
     * @param list<string> $changed The dialog's fields run, for the answer.
     * @param string $context The records' context (com_alfa.item), as FormController::batch() names it.
     * @param list<array<string, string>> $warnings The warnings of the request.
     *
     * @return static
     *
     * @since  2.3.0
     */
    protected function runBatch(AdminModel $model, array $commands, array $ids, array $changed, string $context, array $warnings = [])
    {
        $contexts = [];

        foreach ($ids as $id) {
            $contexts[$id] = $context . '.' . $id;
        }

        // The messages the commands say are the batch's answer; the ones queued before are not.
        $told = \count($this->app->getMessageQueue());
        $done = $model->batch($commands, $ids, $contexts);
        $messages = [];

        foreach (\array_slice($this->app->getMessageQueue(), $told) as $message) {
            $text = trim(html_entity_decode(strip_tags((string) ($message['message'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if ($text !== '') {
                $messages[] = ['type' => (string) ($message['type'] ?? 'message'), 'title' => $text];
            }
        }

        if (!$done) {
            $error = $model->getError();
            $sentence = trim(html_entity_decode(strip_tags($error instanceof \Throwable ? $error->getMessage() : (string) $error), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            return $this->refuse(refusals: [new Refusal(code: 'refused', sentence: $sentence !== '' ? $sentence : 'The batch was refused.', status: Refusal::CONFLICT)]);
        }

        $document = $this->app->getDocument();
        $document->addMeta('batch', ['cid' => $ids, 'changed' => $changed, 'messages' => $messages]);

        if ($warnings !== []) {
            $document->addMeta('warnings', $warnings);
        }

        $this->app->setHeader('status', '200', true);

        return $this;
    }
}
