<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\Traits\AnswersListTasks;
use Alfa\Component\Alfa\Administrator\Controller\Traits\JsonRefusalTrait;
use Alfa\Component\Alfa\Administrator\Controller\Traits\UnlocksRows;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Model\PlaceModel;
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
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
    use AnswersListTasks;
    use JsonRefusalTrait;
    use UnlocksRows;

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
     * @since  3.0.0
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

        $said = PlaceModel::regionsSaid(summary: $summary, html: true);

        foreach ($said['places'] as $sentences) {
            foreach ($sentences as $sentence) {
                $this->app->enqueueMessage($sentence['text'], $sentence['type']);
            }
        }

        if ($said['pending'] !== '') {
            $this->app->enqueueMessage($said['pending']);
        }
    }

    /**
     * The parent picker's search: the places of every depth and state whose name holds what staff typed or whose code
     * begins with it, labelled with the places above them, as the fancy select reads them ([{value, text}]); never the
     * place whose parent is picked or a place inside it ({@see PlaceTree::search()}). A request without the form's
     * token, or of a user who may neither add nor edit places, is refused (403, the fancy select then lists nothing).
     *
     * @since  3.0.0
     */
    public function search(): void
    {
        $this->requireToken('get');

        $user = $this->app->getIdentity();

        $this->requirePermission(AlfaHelper::can(section: 'places', action: 'create', user: $user) || AlfaHelper::can(section: 'places', action: 'edit', user: $user));

        $results = [];

        foreach (PlaceTree::search(term: $this->input->getString('term', ''), exclude: $this->input->getInt('exclude', 0)) as $id => $label) {
            $results[] = ['value' => (string) $id, 'text' => $label];
        }

        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        echo json_encode($results, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->app->close();
    }
}
