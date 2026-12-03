<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Model\PlaceModel;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;

/**
 * The Places controller
 *
 * @since  1.0.0
 */
class PlacesController extends ApiController
{
    use HasApiGuards {
        taskActions as private crudTaskActions;
    }

    /**
     * The content type of the item.
     *
     * @var string
     * @since  1.0.0
     */
    protected $contentType = 'places';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  1.0.0
     */
    protected $default_view = 'places';

    /**
     * Places list view amended to add filtering of data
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
     * A place is deleted from the trash only, as the administrator's list of places deletes it.
     *
     * @since  2.2.1
     */
    protected function deletesFromTrash(): bool
    {
        return true;
    }

    /**
     * The countries and regions list's key of a place, the day it dropped the place and what it gave it are written
     * by the installation and by loading a country's regions only.
     *
     * @return string[]
     *
     * @since  2.3.0
     */
    protected function unwrittenKeys(): array
    {
        return ['source_key', 'source_retired', 'source_record'];
    }

    /**
     * Where the keys of {@see self::unwrittenKeys()} are written instead.
     *
     * @since  2.3.0
     */
    protected function unwrittenReason(): string
    {
        return 'they are the countries and regions list\'s, written when Alfa Commerce is installed or updated and when'
            . ' a country\'s regions are loaded (POST v1/alfa/places/{id}/regions, or Load regions on the Countries/Regions'
            . ' screen). Nothing was saved.';
    }

    /**
     * The tasks and the actions they ask: Load regions asks Places: Create, as its button.
     *
     * @return array<string, list<string>>
     *
     * @since  2.3.0
     */
    protected function taskActions(): array
    {
        return $this->crudTaskActions() + ['loadRegions' => ['create']];
    }

    /**
     * POST v1/alfa/places/:id/regions: the Countries/Regions screen's Load regions for one country, by the code its
     * button runs (PlaceModel::loadRegions()): every place of the countries and regions list inside the country that
     * the shop lacks is added, unpublished, under its parent; the ones it has keep their ids and every name or code the
     * shop changed. Answers the country's id and name, the outcome (loaded with added, unchanged, kept, retired and
     * skipped; or none, the list has no regions for it) and the screen's sentences (said); meta.message names the
     * languages the new regions get their names in, in the background. Refused with the screen's sentence: a place
     * that is not a country of the list 409; a download that failed, nothing changed, 503. A place that does not exist
     * 404.
     *
     * @return static
     *
     * @throws ResourceNotFound When there is no such place (404).
     * @throws Save When the download failed (503).
     *
     * @since  2.3.0
     */
    public function loadRegions()
    {
        $placeId = $this->routeId(name: 'id');
        $model = Models::of($this->getModel('Place', 'Administrator', ['ignore_request' => true]), PlaceModel::class);
        $country = $model->loadRegions([$placeId])[$placeId] ?? null;

        if ($country === null) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        $said = PlaceModel::regionsSaid(summary: [$placeId => $country], html: false);
        $sentences = array_column($said['places'][$placeId] ?? [], 'text');

        if ($country['outcome'] === 'not_country') {
            return $this->refuse(refusals: [new Refusal(code: 'not_country', sentence: implode(' ', $sentences), status: Refusal::CONFLICT)]);
        }

        if ($country['outcome'] === 'failed') {
            throw new Save(implode(' ', $sentences), 503);
        }

        $report = (array) ($country['report'] ?? []);

        if ($said['pending'] !== '') {
            $this->app->getDocument()->addMeta('message', $said['pending']);
        }

        return $this->answer(data: [
            'id' => $placeId,
            'name' => (string) $country['name'],
            'outcome' => (string) $country['outcome'],
            'added' => (int) ($report['added'] ?? 0),
            'unchanged' => $report === [] ? 0 : (int) $report['total'] - (int) $report['added'] - (int) $report['skipped'],
            'kept' => (int) ($report['kept'] ?? 0),
            'retired' => (int) ($report['retired'] ?? 0),
            'skipped' => (int) ($report['skipped'] ?? 0),
            'said' => $sentences,
        ]);
    }
}
