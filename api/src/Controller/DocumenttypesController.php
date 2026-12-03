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
use Alfa\Component\Alfa\Administrator\Service\DocumentTypes\DocumentTypeRegistry;
use Alfa\Component\Alfa\Api\Helper\ApiDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;

/**
 * The Documenttypes controller
 *
 * @since  2.0.0
 */
class DocumenttypesController extends ApiController
{
    use HasApiGuards {
        preprocessSaveData as private guardedPreprocessSaveData;
        taskActions as private crudTaskActions;
    }

    /**
     * The content type of the item.
     *
     * @var string
     * @since  1.0.0
     */
    protected $contentType = 'documenttypes';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  1.0.0
     */
    protected $default_view = 'documenttypes';

    /**
     * Gate document types on the 'documents' section access.xml declares; they are
     * managed from the Documents screen, and an undeclared section can never be granted.
     *
     *
     * @since  2.0.0
     */
    protected function aclSection(): string
    {
        return 'documents';
    }

    /**
     * Documenttypes list view amended to add filtering of data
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
     * Drop the pairing from every write, then apply the shared guards.
     *
     * Which sales types a credit type corrects is read here and set on the
     * type's form: a client can send no `corrects`, and the comma set core's
     * PATCH backfills from the stored row never reaches the save either.
     *
     * @param array $data The save data after core's PATCH backfill.
     *
     *
     * @since   2.0.0
     */
    protected function preprocessSaveData(array $data): array
    {
        unset($data['corrects']);

        return $this->guardedPreprocessSaveData(data: $data);
    }

    /**
     * The tasks this controller answers, by the permissions each asks: the list's Sync providers asks Edit, as the
     * button does.
     *
     * @return array<string, list<string>>
     *
     * @since  2.3.0
     */
    protected function taskActions(): array
    {
        return ['sync' => ['edit']] + $this->crudTaskActions();
    }

    /**
     * POST v1/alfa/documenttypes/sync: the list's Sync providers, the registry's own sync (DocumentTypeRegistry::
     * syncProviders()): the types every installed provider declares are registered, or brought to the provider's
     * version. meta.sync names the providers registered and, by provider, each that could not be read. Takes no body.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function sync()
    {
        $summary = (new DocumentTypeRegistry())->syncProviders();
        $title = Text::sprintf('COM_ALFA_DOCUMENTTYPES_SYNC_RESULT', \count($summary['registered']), \count($summary['errors']));

        ApiDocument::of($this->app->getDocument())->addMeta('sync', [
            'registered' => array_values($summary['registered']),
            'errors' => (object) $summary['errors'],
            'title' => $title,
        ]);
        $this->app->setHeader('status', '200', true);

        return $this;
    }
}
