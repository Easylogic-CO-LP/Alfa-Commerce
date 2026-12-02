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
use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryNewDays;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\MVC\Model\AdminModel;

/**
 * The Categories controller
 *
 * @since  1.0.0
 */
class CategoriesController extends ApiController
{
    use AnswersFromServices;
    use RunsListBatch;
    use HasApiGuards {
        taskActions as private crudTaskActions;
        preprocessSaveData as private guardedPreprocessSaveData;
    }

    /**
     * The content type of the item.
     *
     * @var string
     * @since  1.0.0
     */
    protected $contentType = 'categories';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  1.0.0
     */
    protected $default_view = 'categories';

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
            'allowedUsers',
            'allowedUserGroups',
            'robots',
        ];
    }

    /**
     * A null the write sends for the days its products count as new for reads as the empty value, as its parent: the
     * form keeps an empty value and drops a null, which would keep the stored one. Then the guards' own preparation.
     *
     * @param array $data The write's data, as the API reads it.
     *
     * @return array
     *
     * @since  2.3.0
     */
    protected function preprocessSaveData(array $data): array
    {
        $body = $this->requestBody();

        if (\array_key_exists(CategoryNewDays::COLUMN, $body) && $body[CategoryNewDays::COLUMN] === null) {
            $data[CategoryNewDays::COLUMN] = '';
        }

        return $this->guardedPreprocessSaveData(data: $data);
    }

    /**
     * Categories list view amended to add filtering of data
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

        // The featured ones (1) or the others (0), as the list's Featured filter.
        $featured = $this->featuredFilter(filters: $apiFilterInfo);

        if ($featured !== null) {
            $this->modelState->set('filter.featured', $featured);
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
     * The tasks of the categories and what each asks: the list's Batch asks edit, as the list asks it.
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
     * POST v1/alfa/categories/batch: the Categories list's Batch, {"cid": [4, 7], "batch": {"parent_id": 3}}, run by
     * the category model's batch command as the list's Batch dialog runs it ({@see RunsListBatch}): parent_id moves
     * each category under that category, "root" (or 0) to the top level. The model's own checks hold: a destination
     * that is archived, trashed or inside one is refused whole; a category that would sit under itself, one another user
     * holds checked out, and one whose address another category already has under the destination stay where they are,
     * each said in meta.batch.messages.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function batch()
    {
        $body = $this->bodyObject(example: '{"cid": [4, 7], "batch": {"parent_id": 3}}');
        $warnings = $this->unknownKeys(body: $body, keys: ['cid', 'batch'], what: 'a batch');
        [$ids, $fields, $refusals] = $this->batchOf(body: $body, table: '#__alfa_categories');
        array_push($warnings, ...$this->unknownKeys(body: $fields, keys: ['parent_id'], what: 'the Batch dialog of categories', pointer: '/batch'));
        $parent = $fields['parent_id'] ?? null;

        if ($parent === 'root' || $parent === 0) {
            $parent = 'root';
        } elseif (\is_int($parent) && $parent > 0) {
            [, $parentRefusals] = $this->existingIds(value: [$parent], table: '#__alfa_categories', pointer: '/batch/parent_id', allowEmpty: false);

            foreach ($parentRefusals as $refusal) {
                $refusals[] = new Refusal(code: $refusal->code, sentence: $refusal->sentence, pointer: '/batch/parent_id');
            }

            $parent = (string) $parent;
        } elseif (\is_array($body['batch'] ?? null)) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send the id of the category to move them under, or "root" for the top level.', pointer: '/batch/parent_id');
        }

        if ($refusals !== []) {
            return $this->refuse(refusals: $refusals);
        }

        $model = $this->getModel('Category', 'Administrator', ['ignore_request' => true]);

        if (!$model instanceof AdminModel) {
            throw new Save(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'), 500);
        }

        return $this->runBatch(model: $model, commands: ['parent_id' => $parent], ids: $ids, changed: ['parent_id'], context: 'com_alfa.category', warnings: $warnings);
    }

    /**
     * A category is deleted from the trash only, as the administrator's list of categories deletes it.
     *
     * @since  2.2.1
     */
    protected function deletesFromTrash(): bool
    {
        return true;
    }
}
