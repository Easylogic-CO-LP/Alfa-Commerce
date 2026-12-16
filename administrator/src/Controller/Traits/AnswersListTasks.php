<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller\Traits;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Model\AlfaAdminModel;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Exception;
use Joomla\CMS\Language\Text;
use RuntimeException;

/**
 * A list's state tasks (publish, unpublish, archive, trash) and its delete, answered by what they did: the number is of
 * the records that changed, read before and after the task, and a task the model refused says why. Joomla's own tasks
 * count the records left in the selection and do not look at the model's answer to a change of state, so a refused
 * one was said to be done.
 *
 * Used by a list controller (an AdminController) whose getModel() answers the record model (AlfaAdminModel).
 *
 * @since  3.0.0
 */
trait AnswersListTasks
{
    /**
     * The state each task sets, as Joomla maps them, and the text that says how many records took it.
     *
     * @var array<string, array{0: int, 1: string}>
     *
     * @since  3.0.0
     */
    private const STATE_TASKS = [
        'publish' => [1, '_N_ITEMS_PUBLISHED'],
        'unpublish' => [0, '_N_ITEMS_UNPUBLISHED'],
        'archive' => [2, '_N_ITEMS_ARCHIVED'],
        'trash' => [-2, '_N_ITEMS_TRASHED'],
        'report' => [-3, '_N_ITEMS_TRASHED'],
    ];

    /**
     * Give the selected records the state of the task. Records that had it already are not counted, and with none
     * changed nothing is said of the number.
     *
     * @since  3.0.0
     */
    public function publish(): void
    {
        [$state, $counted] = self::STATE_TASKS[$this->getTask()] ?? self::STATE_TASKS['unpublish'];

        $this->answerTask(
            run: static fn (AlfaAdminModel $model, array $ids): bool => (bool) $model->publish($ids, $state),
            done: static fn (AlfaAdminModel $model, array $ids): array => array_keys(
                $model->listValues(ids: $ids, column: $model->getTable()->getColumnAlias('published')),
                $state,
                true,
            ),
            counted: $this->statePrefix() . $counted,
        );
    }

    /**
     * Delete the selected records. With none deleted that is said too: a product that was sold is archived instead.
     *
     * @since  3.0.0
     */
    public function delete(): void
    {
        $this->answerTask(
            run: static fn (AlfaAdminModel $model, array $ids): bool => (bool) $model->delete($ids),
            done: static fn (AlfaAdminModel $model, array $ids): array => array_values(
                array_diff($ids, $model->listValues(ids: $ids, column: $model->getTable()->getKeyName())),
            ),
            counted: $this->text_prefix . '_N_ITEMS_DELETED',
            orNone: true,
        );
    }

    /**
     * The prefix of the texts that count a change of state: the list's own, unless its states have words of their own
     * (a location is enabled, not published).
     *
     * @since  3.0.0
     */
    protected function statePrefix(): string
    {
        return $this->text_prefix;
    }

    /**
     * Run a task on the selected records and say what it did: how many changed and, when the model refused or the task
     * failed, why. The reason is the model's error, or what it queued on the way; a refusal with neither (a plugin that
     * says no and nothing else) is said to have none.
     *
     * @param callable(AlfaAdminModel, list<int>): bool $run The task.
     * @param callable(AlfaAdminModel, list<int>): list<int> $done The records that stand as the task leaves them.
     * @param string $counted The text that counts them.
     * @param bool $orNone Whether the number is said also when it is none.
     *
     * @since  3.0.0
     */
    private function answerTask(callable $run, callable $done, string $counted, bool $orNone = false): void
    {
        $this->checkToken();
        $this->setRedirect(url: $this->getRedirectUrlToList());

        $ids = array_values(array_filter(array_map('intval', (array) $this->input->get('cid', [], 'int'))));

        if ($ids === []) {
            $this->getLogger()->warning(Text::_($this->text_prefix . '_NO_ITEM_SELECTED'), ['category' => 'jerror']);

            return;
        }

        $model = $this->getModel();

        if (!$model instanceof AlfaAdminModel) {
            throw new RuntimeException(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'), 500);
        }

        $before = $done($model, $ids);
        $told = \count($this->app->getMessageQueue());

        try {
            $refusal = $run($model, $ids) ? null : RefusedException::markupOf(error: $model->getError(null, false));
        } catch (Exception $e) {
            $refusal = ErrorText::of($e);
        }

        $changed = \count(array_diff($done($model, $ids), $before));

        if ($refusal === null) {
            if ($changed > 0 || $orNone) {
                $this->setMessage(text: Text::plural($counted, $changed));
            }

            return;
        }

        $said = array_column(\array_slice($this->app->getMessageQueue(), $told), 'message');

        if ($changed > 0) {
            $this->app->enqueueMessage(msg: Text::plural($counted, $changed), type: 'message');
        } elseif ($refusal === '' && $said === []) {
            $refusal = Text::_('COM_ALFA_ACTION_REFUSED_NO_REASON');
        }

        if ($refusal !== '' && !\in_array($refusal, $said, true)) {
            $this->setMessage(text: $refusal, type: 'error');
        }
    }
}
