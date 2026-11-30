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
use Joomla\CMS\MVC\Controller\ApiController;

/**
 * The Page sections controller: the shop's page sections (v1/alfa/pagesections), listed in the order the product page
 * shows them, read, made, changed and deleted with the permissions of the Page sections screen
 * (alfa.pagesections.view, create, edit, delete).
 *
 * @since  2.3.0
 */
class PagesectionsController extends ApiController
{
    use HasApiGuards;

    /**
     * The content type of the item.
     *
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'pagesections';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  2.3.0
     */
    protected $default_view = 'pagesections';

    /**
     * The categories a section applies to: a PATCH that leaves them out keeps them.
     *
     * @return string[]
     *
     * @since  2.3.0
     */
    protected function preserveOnPatch(): array
    {
        return ['categories'];
    }

    /**
     * Page sections list view amended to add filtering of data: filter[search] (the title or the key), filter[state],
     * filter[type].
     *
     * @return static A BaseController object to support chaining.
     *
     * @since  2.3.0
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

        if (\array_key_exists('type', $apiFilterInfo)) {
            $this->modelState->set('filter.type', RequestScalar::member($apiFilterInfo, 'type', 'STRING', 'filter'));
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
     * A page section is deleted from the trash only, as the administrator's list of page sections deletes it.
     *
     * @since  2.3.0
     */
    protected function deletesFromTrash(): bool
    {
        return true;
    }
}
