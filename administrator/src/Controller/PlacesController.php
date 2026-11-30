<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceDataUnavailable;
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\Router\Route;
use Throwable;

/**
 * Places list controller class.
 *
 * @since  1.0.0
 */
class PlacesController extends AdminController
{
    /**
     * Proxy for getModel.
     *
     * @param string $name Optional. Model name
     * @param string $prefix Optional. Class prefix
     * @param array $config Optional. Configuration array for model
     *
     * @return object The Model
     *
     * @since  1.0.0
     */
    public function getModel($name = 'Place', $prefix = 'Administrator', $config = ['ignore_request' => true]): object
    {
        return parent::getModel($name, $prefix, $config);
    }

    /**
     * Load regions: the regions of the selected countries, from the countries and regions list, added
     * unpublished (PlaceModel::loadRegions()); a country row's own button sends the same task for that country. One
     * message per selected place says what was added, or why nothing was: a download that failed changed nothing and
     * says to press the button again later or to add the regions by hand with New.
     *
     * @since  2.3.0
     */
    public function loadRegions(): void
    {
        $this->checkToken();

        $this->setRedirect(Route::_('index.php?option=com_alfa&view=places', false));

        if (!AlfaHelper::can(section: 'places', action: 'create', user: $this->app->getIdentity())) {
            $this->setMessage(Text::_('JLIB_APPLICATION_ERROR_CREATE_RECORD_NOT_PERMITTED'), 'error');

            return;
        }

        $pks = array_values(array_filter(array_map('intval', (array) $this->input->get('cid', [], 'array'))));

        if ($pks === []) {
            $this->setMessage(Text::_('JGLOBAL_NO_ITEM_SELECTED'), 'warning');

            return;
        }

        try {
            $summary = $this->getModel()->loadRegions($pks);
        } catch (Throwable $e) {
            $this->setMessage(ErrorText::of($e), 'error');

            return;
        }

        $languages = [];

        foreach ($summary as $country) {
            if ($country['outcome'] === 'loaded') {
                $report = $country['report'];
                $this->app->enqueueMessage(Text::sprintf(
                    'COM_ALFA_PLACES_REGIONS_LOADED',
                    $country['name'],
                    (int) $report['added'],
                    (int) $report['total'] - (int) $report['added'] - (int) $report['skipped'],
                ));

                if ((int) $report['kept'] > 0) {
                    $this->app->enqueueMessage(Text::sprintf('COM_ALFA_PLACES_REGIONS_KEPT', $country['name'], (int) $report['kept']));
                }

                if ((int) $report['retired'] > 0) {
                    $this->app->enqueueMessage(Text::sprintf('COM_ALFA_PLACES_REGIONS_RETIRED', $country['name'], (int) $report['retired']), 'warning');
                }

                if ((int) $report['skipped'] > 0) {
                    $this->app->enqueueMessage(Text::sprintf('COM_ALFA_PLACES_REGIONS_SKIPPED', $country['name'], (int) $report['skipped']), 'warning');
                }

                $languages = [...$languages, ...$report['languages']];
            } elseif ($country['outcome'] === 'failed') {
                $this->app->enqueueMessage(Text::sprintf(PlaceDataUnavailable::regionsTextKey((string) $country['kind']), $country['name']), 'error');
            } elseif ($country['outcome'] === 'none') {
                $this->app->enqueueMessage(Text::sprintf('COM_ALFA_PLACES_REGIONS_NONE', $country['name']), 'warning');
            } else {
                $this->app->enqueueMessage(Text::sprintf('COM_ALFA_PLACES_REGIONS_NOT_COUNTRY', $country['name']), 'warning');
            }
        }

        // The languages by their names, as Joomla shows them, never by their tags.
        if ($languages !== []) {
            $titles = array_map(static fn (string $tag): string => MultilingualHelper::languageTitle(langCode: $tag), array_values(array_unique($languages)));
            $this->app->enqueueMessage(Text::sprintf('COM_ALFA_PLACES_NAMES_PENDING', htmlspecialchars(implode(', ', $titles), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')));
        }
    }

    /**
     * The parent picker's search: the places of every depth and state whose name holds what staff typed or whose code
     * begins with it, labelled with the places above them, as the fancy select reads them ([{value, text}]); never the
     * place whose parent is picked or a place inside it ({@see PlaceTree::search()}). A request without the form's
     * token, or of a user who may neither add nor edit places, is answered with nothing.
     *
     * @since  2.3.0
     */
    public function search(): void
    {
        $user = $this->app->getIdentity();
        $results = [];

        if (Session::checkToken('get') && (AlfaHelper::can(section: 'places', action: 'create', user: $user) || AlfaHelper::can(section: 'places', action: 'edit', user: $user))) {
            foreach (PlaceTree::search(term: $this->input->getString('term', ''), exclude: $this->input->getInt('exclude', 0)) as $id => $label) {
                $results[] = ['value' => (string) $id, 'text' => $label];
            }
        }

        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        echo json_encode($results, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->app->close();
    }
}
