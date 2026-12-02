<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\MVC\Model\AdminModel;

/**
 * The Formfields controller
 *
 * @since  1.0.0
 */
class FormfieldsController extends ApiController
{
    use HasApiGuards {
        taskActions as private crudTaskActions;
    }
    use AnswersFromServices;
    use RunsListBatch;

    /**
     * The content type of the item.
     *
     * @var string
     * @since  1.0.0
     */
    protected $contentType = 'formfields';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  1.0.0
     */
    protected $default_view = 'formfields';

    /**
     * Relations the admin model clears when the key is absent from a PATCH.
     *
     * @return string[]
     *
     * @since  2.0.0
     */
    protected function preserveOnPatch(): array
    {
        return [
            'users',
            'usergroups',
        ];
    }

    /**
     * The tasks of the checkout fields and what each asks: the list's Batch asks edit, as the list asks it.
     *
     * @return array<string, list<string>>
     *
     * @since  2.3.0
     */
    protected function taskActions(): array
    {
        return ['batch' => ['edit']] + $this->crudTaskActions();
    }

    /**
     * POST v1/alfa/formfields/batch: the Checkout fields list's Batch, {"cid": [8, 9], "batch": {"group_id": 2}}, run by
     * the field model's batch command as the list's Batch dialog runs it ({@see RunsListBatch}): group_id puts each
     * field in that group, 0 in none.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function batch()
    {
        $body = $this->bodyObject(example: '{"cid": [8, 9], "batch": {"group_id": 2}}');
        $warnings = $this->unknownKeys(body: $body, keys: ['cid', 'batch'], what: 'a batch');
        [$ids, $fields, $refusals] = $this->batchOf(body: $body, table: '#__alfa_form_fields');
        array_push($warnings, ...$this->unknownKeys(body: $fields, keys: ['group_id'], what: 'the Batch dialog of checkout fields', pointer: '/batch'));
        $group = $fields['group_id'] ?? null;

        if (\is_int($group) && $group > 0) {
            [, $groupRefusals] = $this->existingIds(value: [$group], table: '#__alfa_form_field_groups', pointer: '/batch/group_id', allowEmpty: false);

            foreach ($groupRefusals as $refusal) {
                $refusals[] = new Refusal(code: $refusal->code, sentence: $refusal->sentence, pointer: '/batch/group_id');
            }
        } elseif ($group !== 0 && \is_array($body['batch'] ?? null)) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send the id of the group to put them in, or 0 for none.', pointer: '/batch/group_id');
        }

        if ($refusals !== []) {
            return $this->refuse(refusals: $refusals);
        }

        $model = $this->getModel('Formfield', 'Administrator', ['ignore_request' => true]);

        if (!$model instanceof AdminModel) {
            throw new Save(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'), 500);
        }

        return $this->runBatch(model: $model, commands: ['group_id' => (string) $group], ids: $ids, changed: ['group_id'], context: 'com_alfa.formfield', warnings: $warnings);
    }

    /**
     * Formfields list view amended to add filtering of data
     *
     * @return static A BaseController object to support chaining.
     *
     * @since  2.0.0
     */
    public function displayList()
    {
        $this->boundListPage();

        $apiFilterInfo = $this->input->get('filter', [], 'array');

        if (\array_key_exists('search', $apiFilterInfo)) {
            $this->modelState->set('filter.search', RequestScalar::member($apiFilterInfo, 'search', 'STRING', 'filter'));
        }

        if (\array_key_exists('state', $apiFilterInfo)) {
            $this->modelState->set('filter.state', RequestScalar::member($apiFilterInfo, 'state', 'INT', 'filter'));
        }

        if (\array_key_exists('group_id', $apiFilterInfo)) {
            $this->modelState->set('filter.group_id', RequestScalar::member($apiFilterInfo, 'group_id', 'INT', 'filter'));
        }

        $apiListInfo = $this->input->get('list', [], 'array');

        if (\array_key_exists('ordering', $apiListInfo)) {
            $this->modelState->set('list.ordering', RequestScalar::member($apiListInfo, 'ordering', 'STRING', 'list'));
        }

        if (\array_key_exists('direction', $apiListInfo)) {
            $this->modelState->set('list.direction', RequestScalar::member($apiListInfo, 'direction', 'STRING', 'list'));
        }

        return parent::displayList();
    }

    /**
     * A form field is deleted from the trash only, as the administrator's list of form fields deletes it.
     *
     * @since  2.2.1
     */
    protected function deletesFromTrash(): bool
    {
        return true;
    }
}
