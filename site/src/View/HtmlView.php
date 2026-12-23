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
use Joomla\CMS\Menu\MenuItem;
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
     * Whether a menu item shows this very page: one of the component's for the view and, when the page is one record's
     * (a product, a manufacturer), for that record. Joomla starts the breadcrumb trail with the page's menu item and
     * that one's parents, so a page that is its menu item's own adds nothing to it. A menu item is told by what it
     * shows, never by its title, which is the merchant's own words: a part of the trail left out or added by its name
     * put a category after its own menu item, and named a page twice under a menu item titled otherwise.
     *
     * @param MenuItem|null $menu The page's menu item, null for none.
     * @param string $view The page's view (items, item, manufacturers, manufacturer, blank).
     * @param int $id The record the page shows, 0 for a page of no one record.
     *
     * @since  3.0.1
     */
    protected static function menuShows(?MenuItem $menu, string $view, int $id = 0): bool
    {
        return $menu !== null
            && ($menu->query['option'] ?? '') === 'com_alfa'
            && ($menu->query['view'] ?? '') === $view
            && ($id === 0 || (int) ($menu->query['id'] ?? 0) === $id);
    }

    /**
     * Add a page's categories to its breadcrumb trail, the ones below the page's menu item. Joomla starts the trail
     * with the menu item and that one's parents, so under a menu item of a category of the path the trail goes on with
     * the categories after that one: under one of Plugins, the page of Plugins, Migration adds Migration, and under one
     * of Migration it adds nothing. Under any other menu item (every product, a category outside the path, another
     * kind of page, none) the whole path is added, as Joomla's own components add theirs. Each goes with its address
     * not routed, as Joomla's own components give theirs: who prints the trail routes it, for a link beside the words
     * and whole for search engines, and a routed one can no longer be made whole.
     *
     * @param Pathway $pathway The page's trail.
     * @param array $categories From the top, each with its id and name ({@see CategoryHelper::getCategoryPath()}).
     * @param MenuItem|null $menu The page's menu item, null for none.
     *
     * @since  3.0.0
     */
    protected static function addToTrail(Pathway $pathway, array $categories, ?MenuItem $menu): void
    {
        $shown = 0;

        if (self::menuShows(menu: $menu, view: 'items')) {
            $at = array_search((int) ($menu->query['category_id'] ?? 0), array_map(static fn (array $category): int => (int) $category['id'], $categories), true);
            $shown = $at === false ? 0 : $at + 1;
        }

        foreach (\array_slice($categories, $shown) as $category) {
            $pathway->addItem($category['name'], 'index.php?option=com_alfa&view=items&category_id=' . (int) $category['id']);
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
