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
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\TourHelper;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceDataset;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceDataUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceImport;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\PlaceNamesJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\View\AlfaHtmlView as BaseHtmlView;
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Database\ParameterType;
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
     * What the note above the list shows: the list's version and source, the countries whose regions need no
     * download, and the state of the names of each content language ({@see self::placesNote()}).
     *
     * @var array<string, mixed>
     * @since  2.3.0
     */
    public array $placesNote = [];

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
        $model = $this->getModel();

        $this->items = $model->getItems();
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();
        $this->placesNote = $this->placesNote();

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
        $toolbar = $this->getDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_ALFA_TITLE_PLACES'), 'generic');

        if ($canCreate) {
            $toolbar->addNew('place.add');

            // The regions of the selected countries, from the countries and regions list, added unpublished.
            $toolbar->standardButton('load-regions', 'COM_ALFA_PLACES_LOAD_REGIONS', 'places.loadRegions')
                ->icon('icon-tree-2')
                ->listCheck(true);
        }

        if ($canEdit) {
            // The names in the content languages the package does not name, downloaded again in the background.
            $toolbar->standardButton('load-names', 'COM_ALFA_PLACES_LOAD_NAMES', 'places.loadNames')
                ->icon('icon-language');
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
                    $childBar->trash('places.trash')->listCheck(true);
                }
            }

            if ($canEdit) {
                $childBar->checkin('places.checkin')->listCheck(true);
            }
        }

        // Emptying the trash is a delete: it needs the delete permission alone, not edit.state.
        if ($this->state->get('filter.state') == AlfaComponent::CONDITION_TRASHED && $canDelete) {
            $toolbar->delete('places.delete')
            ->text('JTOOLBAR_EMPTY_TRASH')
            ->message('JGLOBAL_CONFIRM_DELETE')
            ->listCheck(true);
        }

        // Options opens com_config, which itself requires core.admin.
        if ($user->authorise('core.admin', 'com_alfa')) {
            $toolbar->preferences('com_alfa');
        }

        TourHelper::toolbarHelp($toolbar, $this->getName());
        \Alfa\Component\Alfa\Administrator\Helper\NotificationHelper::toolbarBadge($toolbar);
    }

    /**
     * What the note above the list shows: the version of the countries and regions list the shop applied and its
     * source, the countries whose regions need no download, and per content language where its names come from and
     * whether they are in, waiting in the background, or failed to download (with the reason). Read from what the
     * import recorded and the names jobs' state; nothing is computed or downloaded here.
     *
     * @return array{version: string, source: string, whole: string[], languages: list<array{language: string, state: string, reason: string}>}
     *
     * @since  2.3.0
     */
    private function placesNote(): array
    {
        $note = ['version' => '', 'source' => '', 'whole' => [], 'languages' => []];

        try {
            $dataset = new PlaceDataset();
            $import = new PlaceImport(db: Factory::getContainer()->get('DatabaseDriver'), dataset: $dataset);
            $manifest = $dataset->manifest();
            $cldr = (array) ($manifest['sources'][0] ?? []);
            $note['version'] = (string) ($import->appliedVersion() ?? $dataset->version());
            $note['source'] = trim((string) ($cldr['name'] ?? '') . ' ' . (string) ($cldr['release'] ?? '') . ', ' . (string) ($cldr['licence'] ?? ''), ' ,');
            $db = Factory::getContainer()->get('DatabaseDriver');
            $whole = $dataset->whole() === [] ? [] : ($db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__alfa_places'))
                    ->where($db->quoteName('parent_id') . ' = 0')
                    ->whereIn($db->quoteName('source_key'), $dataset->whole(), ParameterType::STRING),
            )->loadColumn() ?: []);
            $note['whole'] = array_values(PlaceTree::names(placeIds: array_map('intval', $whole)));
            $applied = $import->languagesApplied();

            foreach (MultilingualHelper::publishedLanguages() as $tag => $suffix) {
                $source = $dataset->languageSource(tag: $tag);
                $entry = (array) ($applied[$suffix] ?? []);
                $job = Runner::latestJob(scopeKey: PlaceNamesJob::scopeFor(suffix: $suffix));
                $state = match (true) {
                    $job !== null && \in_array($job['state'], ['pending', 'running'], true) => 'pending',
                    isset($entry['failed']) => 'failed',
                    $source['kind'] === 'none' => 'english',
                    ($entry['version'] ?? '') !== '' => 'in',
                    default => 'pending',
                };
                $note['languages'][] = [
                    'language' => html_entity_decode(MultilingualHelper::languageLabel($tag), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    'state' => $state,
                    'reason' => isset($entry['failed']) ? Text::_(PlaceDataUnavailable::textKey((string) $entry['failed'])) : '',
                ];
            }
        } catch (Throwable) {
            // The note is help, never a stop: the list shows without it.
        }

        return $note;
    }
}
