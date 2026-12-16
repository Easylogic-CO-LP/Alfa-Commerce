<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\View\Places;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Extension\AlfaComponent;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\TourHelper;
use Alfa\Component\Alfa\Administrator\Model\PlacesModel;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceDataset;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceDataUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceImport;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceOrder;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\PlaceNamesJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Toolbar\DeleteButton;
use Alfa\Component\Alfa\Administrator\Toolbar\ListActions;
use Alfa\Component\Alfa\Administrator\View\AlfaHtmlView as BaseHtmlView;
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Throwable;

/**
 * View class for a list of Places.
 *
 * @since  1.0.0
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @var string The entity a plugin targets with $context->targets('place').
     * @since  2.0.0
     */
    protected string $alfaEntity = 'place';
    protected $items;

    protected $pagination;

    protected $state;

    public $filterForm;

    public $activeFilters;

    /**
     * What the tip above the list shows besides its one line: the content languages whose names could not be
     * downloaded, each with the reason ({@see self::placesTip()}).
     *
     * @var array{failed: list<array{language: string, reason: string}>}
     * @since  3.0.0
     */
    public array $placesTip = ['failed' => []];

    /**
     * Per country row of the page: how many places of the list its regions are (a country of the list with regions
     * gets the row's Load regions), and how many places the shop has inside it ({@see self::countryRows()}).
     *
     * @var array<int, array{listed: int, held: int}>
     * @since  3.0.0
     */
    public array $countryRows = [];

    /**
     * Whether the list is in the tree order: each country by its name followed by the places inside it, at every depth
     * (the order the list opens in, once the language's order is built, {@see PlaceOrder}).
     *
     * @since  3.0.0
     */
    public bool $treeOrder = false;

    /**
     * Display the view
     *
     * @param string $tpl The name of the template file to parse; automatically searches through the template paths.
     *
     * @return void
     * @since  1.0.0
     */
    public function display($tpl = null)
    {
        $model = Models::of($this->getModel(), PlacesModel::class);

        $this->items = $model->getItems();
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();
        $this->placesTip = $this->placesTip();
        $this->countryRows = $this->countryRows();
        $this->treeOrder = (string) $this->state->get('list.ordering') === 'tree'
            && (new PlaceOrder(db: Factory::getContainer()->get('DatabaseDriver')))->built(suffix: MultilingualHelper::getCurrentLanguageTag());

        $this->addToolbar();

        // Add form control fields
        $this->filterForm
            ->addControlField('task', '')
            ->addControlField('boxchecked', '0');

        parent::display($tpl);
    }

    /**
     * Add the page title and toolbar.
     *
     * @return void
     *
     * @since  1.0.0
     */
    protected function addToolbar()
    {
        $user = $this->getCurrentUser();
        $canCreate = AlfaHelper::can(section: 'places', action: 'create', user: $user);
        $canEdit = AlfaHelper::can(section: 'places', action: 'edit', user: $user);
        $canChange = AlfaHelper::can(section: 'places', action: 'edit.state', user: $user);
        $canDelete = AlfaHelper::can(section: 'places', action: 'delete', user: $user);
        $toolbar = $this->htmlDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_ALFA_TITLE_PLACES'), 'generic');

        if ($canCreate) {
            $toolbar->addNew('place.add');

            // The regions of the selected countries, from the countries and regions list, added unpublished; each
            // country row has the same action for itself.
            $toolbar->standardButton('load-regions', 'COM_ALFA_PLACES_LOAD_REGIONS', 'places.loadRegions')
                ->icon('icon-tree-2')
                ->listCheck(true);
        }

        // Check-in is part of editing, so the status menu opens for either permission.
        if ($canChange || $canEdit) {
            $dropdown = $toolbar->dropdownButton('status-group')
                ->text('JTOOLBAR_CHANGE_STATUS')
                ->toggleSplit(false)
                ->icon('fas fa-ellipsis-h')
                ->buttonClass('btn btn-action')
                ->listCheck(true);

            $childBar = $dropdown->getChildToolbar();

            if ($canChange) {
                $childBar->publish('places.publish')->listCheck(true);
                $childBar->unpublish('places.unpublish')->listCheck(true);
                $childBar->archive('places.archive')->listCheck(true);

                if ($this->state->get('filter.state') != AlfaComponent::CONDITION_TRASHED) {
                    ListActions::moveToTrash(menu: $childBar, task: 'places.trash');
                }
            }

            if ($canEdit) {
                ListActions::unlock(menu: $childBar, task: 'places.checkin');
            }
        }

        // Emptying the trash is a delete: it needs the delete permission alone, not edit.state.
        if ($this->state->get('filter.state') == AlfaComponent::CONDITION_TRASHED && $canDelete) {
            DeleteButton::fromTrash(toolbar: $toolbar, task: 'places.delete', asks: 'COM_ALFA_DELETE_ASKS_PLACES', says: 'COM_ALFA_DELETE_SAYS_PLACES');
        }

        // Options opens com_config, which itself requires core.admin.
        if ($user->authorise('core.admin', 'com_alfa')) {
            $toolbar->preferences('com_alfa');
        }

        TourHelper::toolbarHelp($toolbar, $this->getName());
        \Alfa\Component\Alfa\Administrator\Helper\NotificationHelper::toolbarBadge($toolbar);
    }

    /**
     * The content languages whose names could not be downloaded, with the reason: what the names jobs recorded
     * ({@see PlaceImport::languagesApplied()}), shown while the runner waits to try again; a language whose job runs
     * now is left out. Nothing is downloaded here.
     *
     * @return array{failed: list<array{language: string, reason: string}>}
     *
     * @since  3.0.0
     */
    private function placesTip(): array
    {
        $tip = ['failed' => []];

        try {
            $applied = (new PlaceImport(db: Factory::getContainer()->get('DatabaseDriver')))->languagesApplied();

            foreach (MultilingualHelper::publishedLanguages() as $tag => $suffix) {
                $entry = (array) ($applied[$suffix] ?? []);
                $job = Runner::latestJob(scopeKey: PlaceNamesJob::scopeFor(suffix: $suffix));

                if (!isset($entry['failed']) || ($job !== null && $job['state'] === 'running')) {
                    continue;
                }

                $tip['failed'][] = [
                    'language' => MultilingualHelper::languageTitle(langCode: $tag),
                    'reason' => Text::_(PlaceDataUnavailable::textKey((string) $entry['failed'])),
                ];
            }
        } catch (Throwable) {
            // The tip is help, never a stop: the list shows without it.
        }

        return $tip;
    }

    /**
     * The country rows of the page: for each country of the list, how many places its regions are in the list, and for
     * each country, how many places the shop has inside it ({@see PlaceTree::countInside()}, one read per level).
     *
     * @return array<int, array{listed: int, held: int}>
     *
     * @since  3.0.0
     */
    private function countryRows(): array
    {
        $rows = [];

        foreach ((array) $this->items as $item) {
            if ((int) ($item->parent_id ?? 0) === 0) {
                $rows[(int) $item->id] = ['listed' => 0, 'held' => 0, 'key' => (string) ($item->source_key ?? '')];
            }
        }

        if ($rows === []) {
            return [];
        }

        try {
            $dataset = new PlaceDataset();

            foreach ($rows as $id => $row) {
                $rows[$id]['listed'] = $row['key'] === '' ? 0 : $dataset->regionCount(country: $row['key']);
            }
        } catch (Throwable) {
            // Without the list, no row offers Load regions; the counts below still show.
        }

        foreach (PlaceTree::countInside(placeIds: array_keys($rows)) as $id => $held) {
            $rows[$id]['held'] = $held;
        }

        return array_map(static fn (array $row): array => ['listed' => $row['listed'], 'held' => $row['held']], $rows);
    }
}
