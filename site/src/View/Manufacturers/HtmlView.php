<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\View\Manufacturers;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Site\Helper\PageParams;
use Alfa\Component\Alfa\Site\View\HtmlView as BaseHtmlView;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;

/**
 * View class for a list of Alfa.
 *
 * @since  1.0.0
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @var string The page's class on the wrapper.
     * @since  2.3.0
     */
    protected string $pageClass = 'manufacturers-list-page';

    protected $items;

    protected $pagination;

    protected $state;

    protected $params;
    protected $showFilters;

    /**
     * The list's filter form, for the search tools; null when the model has none.
     *
     * @since  2.3.0
     */
    public ?Form $filterForm = null;

    /**
     * The filters the list applies.
     *
     * @since  2.3.0
     */
    public array $activeFilters = [];

    /**
     * Display the view
     *
     * @param string $tpl Template name
     *
     * @return void
     *
     * @throws Exception
     * @since  1.0.0
     */
    public function display($tpl = null)
    {
        $app = Factory::getApplication();

        $this->state = $this->get('State');
        $this->items = $this->get('Items');
        $this->pagination = $this->get('Pagination');
        $this->params = PageParams::of($app);

        // Alternative main layout: explicit menu/request layout wins, otherwise the
        // menu-merged params (menu item, then global config) decide.
        if ($this->getLayout() === 'default' && ($layout = $this->params->get('manufacturers_layout'))) {
            $this->setLayout($layout);
        }

        // Whether the filter panel shows here (global default, overridable per menu item).
        // OFF by default, same reasoning as the items listing: most storefronts
        // surface filtering through a module rather than an inline bar.
        $this->showFilters = (bool) $this->params->get('show_manufacturers_filters', 0);
        $this->filterForm = $this->get('FilterForm');
        $this->activeFilters = $this->get('ActiveFilters');

        // Check for errors.
        if (count($errors = $this->get('Errors'))) {
            throw new Exception(implode("\n", $errors));
        }

        $this->_prepareDocument();
        parent::display($tpl);
    }

    /**
     * Prepares the document
     *
     * @return void
     *
     * @throws Exception
     * @since  1.0.0
     */
    protected function _prepareDocument()
    {
        $app = WebApp::of(Factory::getApplication());
        $menus = $app->getMenu();
        $title = null;

        // Because the application sets a default page title,
        // we need to get it from the menu item itself
        $menu = $menus->getActive();

        if ($menu) {
            $this->params->def('page_heading', $this->params->get('page_title', $menu->title));
        } else {
            $this->params->def('page_heading', Text::_('COM_ALFA_DEFAULT_PAGE_TITLE'));
        }

        $title = $this->params->get('page_title', '');

        if (empty($title)) {
            $title = $app->get('sitename');
        } elseif ($app->get('sitename_pagetitles', 0) == 1) {
            $title = Text::sprintf('JPAGETITLE', $app->get('sitename'), $title);
        } elseif ($app->get('sitename_pagetitles', 0) == 2) {
            $title = Text::sprintf('JPAGETITLE', $title, $app->get('sitename'));
        }

        $this->getDocument()->setTitle($title);

        if ($this->params->get('menu-meta_description')) {
            $this->getDocument()->setDescription($this->params->get('menu-meta_description'));
        }

        if ($this->params->get('menu-meta_keywords')) {
            $this->getDocument()->setMetadata('keywords', $this->params->get('menu-meta_keywords'));
        }

        if ($this->params->get('robots')) {
            $this->getDocument()->setMetadata('robots', $this->params->get('robots'));
        }

        // Add Breadcrumbs
        $pathway = $app->getPathway();
        $breadcrumbTitle = Text::_('COM_ALFA_TITLE_MANUFACTURER');

        if (!in_array($breadcrumbTitle, $pathway->getPathwayNames())) {
            $pathway->addItem($breadcrumbTitle);
        }
    }

    /**
     * Check if state is set
     *
     * @param mixed $state State
     *
     * @return bool
     * @since  1.0.0
     */
    public function getState($state)
    {
        return $this->state->{$state} ?? false;
    }
}
