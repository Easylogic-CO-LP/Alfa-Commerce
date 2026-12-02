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
use Joomla\CMS\MVC\Controller\ApiController;

/**
 * The Categories controller
 *
 * @since  1.0.0
 */
class CategoriesController extends ApiController
{
    use HasApiGuards {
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
     * A category is deleted from the trash only, as the administrator's list of categories deletes it.
     *
     * @since  2.2.1
     */
    protected function deletesFromTrash(): bool
    {
        return true;
    }
}
