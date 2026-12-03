<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\View\Categories;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Extension\AlfaComponent;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\EditorModals;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\TourHelper;
use Alfa\Component\Alfa\Administrator\Model\CategoriesModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Alfa\Component\Alfa\Administrator\View\HasAdminEvents;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Alfa\Component\Alfa\Administrator\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/**
 * View class for a list of Categories.
 *
 * @since  1.0.0
 */
class HtmlView extends BaseHtmlView
{
    use HasAdminEvents;

    protected $items;

    protected $pagination;

    protected $state;

    public $filterForm;

    public $activeFilters;

    /**
     * The editor the modal layout puts a token in, as the Alfa product button named it.
     *
     * @since  2.3.0
     */
    public string $pickEditor = '';

    /**
     * Whether the modal layout offers the products back: to a user who may open them.
     *
     * @since  2.3.0
     */
    public bool $pickProducts = false;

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
        // Assigned, not declared: the trait owns the property (see the Order view).
        $this->alfaEntity = 'category';

        $model = Models::of($this->getModel(), CategoriesModel::class);

        $this->items = $model->getItems();
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();

        // The modal layout picks a category for the Alfa product button's token: no toolbar.
        if ($this->getLayout() === 'modal') {
            $this->pickEditor = RequestScalar::cmd(input: Factory::getApplication()->getInput(), name: 'editor');
            $this->pickProducts = AlfaHelper::mayOpenScreen(view: 'items', layout: 'modal', user: $this->getCurrentUser());
        } else {
            $this->addToolbar();
        }

        // Add form control fields
        $this->filterForm
            ->addControlField('task', '')
            ->addControlField('boxchecked', '0');

        parent::display($tpl);
    }

    /**
     * The orders the categories modal offers for {acategory 5 order=...}: each word of the variable with the name the
     * shop's listing gives its sort (the storefront's own sort list, components/com_alfa/forms/filter_items.xml), only
     * the sorts that list offers, in the variable's order.
     *
     * @return array<string, string> The word => the sort's name.
     *
     * @since  2.3.0
     */
    public function variableOrders(): array
    {
        // The sort names are the storefront's words.
        Factory::getApplication()->getLanguage()->load('com_alfa', JPATH_SITE);

        $path = JPATH_SITE . '/components/com_alfa/forms/filter_items.xml';
        $xml = is_file($path) ? simplexml_load_file($path) : false;
        $labels = [];

        foreach ($xml ? ($xml->xpath('//fields[@name="list"]/field[@name="fullordering"]/option') ?: []) : [] as $option) {
            $labels[(string) $option['value']] = Text::_((string) $option);
        }

        $orders = [];

        foreach (TextTokens::ORDERS as $word => $ordering) {
            if (isset($labels[$ordering])) {
                $orders[$word] = $labels[$ordering];
            }
        }

        return $orders;
    }

    /**
     * The modal layout's own address, which its search, ordering and pages post to, for the same editor
     * ({@see EditorModals::categories()}).
     *
     * @since  2.3.0
     */
    public function pickAddress(): string
    {
        return EditorModals::categories(editor: $this->pickEditor);
    }

    /**
     * The products modal of the Alfa product button, for the same editor ({@see EditorModals::products()}).
     *
     * @since  2.3.0
     */
    public function productsAddress(): string
    {
        return EditorModals::products(editor: $this->pickEditor);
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
        $canCreate = AlfaHelper::can(section: 'categories', action: 'create', user: $user);
        $canEdit = AlfaHelper::can(section: 'categories', action: 'edit', user: $user);
        $canChange = AlfaHelper::can(section: 'categories', action: 'edit.state', user: $user);
        $canDelete = AlfaHelper::can(section: 'categories', action: 'delete', user: $user);
        $toolbar = $this->htmlDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_ALFA_TITLE_CATEGORIES'), 'generic');

        if ($canCreate) {
            $toolbar->addNew('category.add');
        }

        // State changes, featuring among them, need edit.state; batch and check-in are editing and need edit.
        if ($canChange || $canEdit) {
            $dropdown = $toolbar->dropdownButton('status-group')
                ->text('JTOOLBAR_CHANGE_STATUS')
                ->toggleSplit(false)
                ->icon('fas fa-ellipsis-h')
                ->buttonClass('btn btn-action')
                ->listCheck(true);

            $childBar = $dropdown->getChildToolbar();

            if ($canChange) {
                $childBar->publish('categories.publish')->listCheck(true);
                $childBar->unpublish('categories.unpublish')->listCheck(true);
                $childBar->standardButton('featured', 'COM_ALFA_TOOLBAR_FEATURE', 'categories.featured')->listCheck(true);
                $childBar->standardButton('unfeatured', 'COM_ALFA_TOOLBAR_UNFEATURE', 'categories.unfeatured')->listCheck(true);
                $childBar->archive('categories.archive')->listCheck(true);

                if ($this->state->get('filter.state') != AlfaComponent::CONDITION_TRASHED) {
                    $childBar->trash('categories.trash')->listCheck(true);
                }
            }

            if ($canEdit) {
                $childBar->popupButton('batch', 'JTOOLBAR_BATCH')
                    ->popupType('inline')
                    ->textHeader(Text::_('COM_ALFA_BATCH_OPTIONS'))
                    ->url('#joomla-dialog-batch')
                    ->modalWidth('800px')
                    ->modalHeight('fit-content')
                    ->listCheck(true);

                $childBar->checkin('categories.checkin')->listCheck(true);
            }
        }

        // Emptying the trash is a delete, whatever the user may do to states.
        if ($this->state->get('filter.state') == AlfaComponent::CONDITION_TRASHED && $canDelete) {
            $toolbar->delete('categories.delete')
                ->text('JTOOLBAR_EMPTY_TRASH')
                ->message('JGLOBAL_CONFIRM_DELETE')
                ->listCheck(true);
        }

        // Options are com_config's screen, which asks core.admin itself.
        if ($user->authorise('core.admin', 'com_alfa')) {
            $toolbar->preferences('com_alfa');
        }

        TourHelper::toolbarHelp($toolbar, $this->getName());
        \Alfa\Component\Alfa\Administrator\Helper\NotificationHelper::toolbarBadge($toolbar);
    }
}
