<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\View;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\View\HtmlPage;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Helper\StockAlertDialog;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Pathway\Pathway;

/**
 * View class for a list of Alfa.
 *
 * @since  1.0.0
 */
class HtmlView extends BaseHtmlView
{
    use HtmlPage;

    /**
     * @var string The page's class on the wrapper, what the page is (items-list-page, orders, ...), set by the view;
     *             '' for none. A template's own rules name it beside the wrapper's class (.alfa-app.orders).
     * @since  3.0.0
     */
    protected string $pageClass = '';

    /**
     * Add categories to the page's breadcrumb trail, a name it holds already aside. Each goes with its address not
     * routed, as Joomla's own components give theirs: who prints the trail routes it, for a link beside the words and
     * whole for search engines, and a routed one can no longer be made whole.
     *
     * @param Pathway $pathway The page's trail.
     * @param array $categories From the top, each with its id and name ({@see CategoryHelper::getCategoryPath()}).
     *
     * @since  3.0.0
     */
    protected static function addToTrail(Pathway $pathway, array $categories): void
    {
        foreach ($categories as $category) {
            if (!\in_array($category['name'], $pathway->getPathwayNames())) {
                $pathway->addItem($category['name'], 'index.php?option=com_alfa&view=items&category_id=' . (int) $category['id']);
            }
        }
    }

    /**
     * Render the view wrapped in the component's container. The id (alfa-app) names the component's page, once per
     * page, for a script that means the page itself. The class (alfa-app) is the shared one every component rule is
     * scoped under (:where(.alfa-app)); a module or plugin that draws the shop's parts carries it on its own outer
     * element, so the same rules reach it. The wrapper is tagged with the page's class and the lowercased view name.
     * After it, the back-in-stock request's window, when a product the page drew offers the notify button
     * ({@see StockAlertDialog}).
     *
     * @param string|null $tpl The name of the template file to parse.
     *
     * @return void
     *
     * @since  1.0.0
     */
    public function display($tpl = null)
    {
        $viewName = strtolower($this->getName());
        $class = trim('alfa-app ' . $this->pageClass);

        echo '<div id="alfa-app" class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '" data-view="' . htmlspecialchars($viewName) . '">';

        parent::display($tpl);

        echo '</div>';
        echo StockAlertDialog::draw();
    }
}
