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
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceDataUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceImport;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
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

        if ($languages !== []) {
            $this->app->enqueueMessage(Text::sprintf('COM_ALFA_PLACES_NAMES_PENDING', implode(', ', array_unique($languages))));
        }
    }

    /**
     * Download names: the names of the countries and regions in every content language other than English, downloaded
     * again in the background from cdn.alfacommerce.gr. A name the shop changed stays.
     *
     * @since  2.3.0
     */
    public function loadNames(): void
    {
        $this->checkToken();

        $this->setRedirect(Route::_('index.php?option=com_alfa&view=places', false));

        if (!AlfaHelper::can(section: 'places', action: 'edit', user: $this->app->getIdentity())) {
            $this->setMessage(Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'), 'error');

            return;
        }

        try {
            $asked = (new PlaceImport(db: Factory::getContainer()->get('DatabaseDriver')))->oweNames(onlyOwed: false);
        } catch (Throwable $e) {
            $this->setMessage(ErrorText::of($e), 'error');

            return;
        }

        $this->setMessage($asked === [] ? Text::_('COM_ALFA_PLACES_NAMES_NONE_NEEDED') : Text::sprintf('COM_ALFA_PLACES_NAMES_ASKED', implode(', ', $asked)));
    }
}
