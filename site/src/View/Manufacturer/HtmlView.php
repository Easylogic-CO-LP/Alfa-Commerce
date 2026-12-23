<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\View\Manufacturer;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Helper\ContentPrepare;
use Alfa\Component\Alfa\Site\Helper\PageParams;
use Alfa\Component\Alfa\Site\View\HtmlView as BaseHtmlView;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

/**
 * View class for a list of Alfa.
 *
 * @since  1.0.0
 */
class HtmlView extends BaseHtmlView
{
    protected $state;

    protected $item;

    protected $form;

    protected $params;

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
        $this->item = $this->get('Item');

        // An invalid/unpublished manufacturer id must 404, not fatal later when the
        // template reads $this->item->name on null.
        if (empty($this->item)) {
            throw new Exception(Text::_('JGLOBAL_RESOURCE_NOT_FOUND'), 404);
        }

        $this->params = PageParams::of($app);

        // Alternative main layout: explicit menu/request layout wins, otherwise the
        // menu-merged params (menu item, then global config) decide.
        if ($this->getLayout() === 'default' && ($layout = $this->params->get('manufacturer_layout'))) {
            $this->setLayout($layout);
        }

        // Check for errors.
        if (count($errors = $this->get('Errors'))) {
            throw new Exception(implode("\n", $errors));
        }

        $this->_prepareDocument();

        // The manufacturer's description runs the site's content plugins on its page, once in the request, as a
        // product's texts do on theirs; the page's meta description was made from it as written, above.
        $this->item->desc = ContentPrepare::text(text: (string) ($this->item->desc ?? ''), context: ContentPrepare::MANUFACTURER_CONTEXT);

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
        // We need to get it from the menu manufacturer itself
        $menu = $menus->getActive();

        if ($menu) {
            $this->params->def('page_heading', $this->params->get('page_title', $menu->title));
        } else {
            $this->params->def('page_heading', Text::_('COM_ALFA_DEFAULT_PAGE_TITLE'));
        }

        $title = $this->item->name;

        if (empty($title)) {
            $title = $app->get('sitename');
        } elseif ($app->get('sitename_pagetitles', 0) == 1) {
            $title = Text::sprintf('JPAGETITLE', $app->get('sitename'), $title);
        } elseif ($app->get('sitename_pagetitles', 0) == 2) {
            $title = Text::sprintf('JPAGETITLE', $title, $app->get('sitename'));
        }

        if (!empty($this->item->meta_title)) {
            $title = $this->item->meta_title;
        }

        $this->getDocument()->setTitle($title);

        // Meta Description: the manufacturer's own, else made from its description as written, the content plugins'
        // tokens taken out (AlfaHelper::metaDescription()); else the menu item's.
        $metaDescription = $this->params->get('menu-meta_description', '');
        $fromText = AlfaHelper::metaDescription(text: (string) ($this->item->desc ?? ''));

        if (!empty($this->item->meta_desc)) {
            $metaDescription = $this->item->meta_desc;
        } elseif ($fromText !== '') {
            $metaDescription = $fromText;
        }

        if (!empty($metaDescription)) {
            $this->getDocument()->setDescription($metaDescription);
        }

        if ($this->params->get('menu-meta_keywords')) {
            $this->getDocument()->setMetadata('keywords', $this->params->get('menu-meta_keywords'));
        }

        // Robots: item-level meta_data overrides menu-level
        $metaRobots = $this->params->get('robots', '');

        if (!empty($this->item->meta_data)) {
            $otherMetaData = json_decode($this->item->meta_data, true) ?: [];

            if (!empty($otherMetaData['robots'])) {
                $metaRobots = $otherMetaData['robots'];
            }
        }

        if (!empty($metaRobots)) {
            $this->getDocument()->setMetadata('robots', $metaRobots);
        }

        // The breadcrumb trail. On the manufacturer's own menu item Joomla's trail ends with this page already.
        // Anywhere else: the list of manufacturers, unless the menu item is the list's own, then the manufacturer.
        if (!self::menuShows(menu: $menu, view: 'manufacturer', id: (int) $this->item->id)) {
            $pathway = $app->getPathway();

            if (!self::menuShows(menu: $menu, view: 'manufacturers')) {
                $pathway->addItem(Text::_('COM_ALFA_TITLE_MANUFACTURERS'), 'index.php?option=com_alfa&view=manufacturers');
            }

            $pathway->addItem((string) $this->item->name);
        }
    }
}
