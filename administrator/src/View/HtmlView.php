<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\View;

// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

/**
 * View class for a list of Alfa.
 *
 * @since  1.0.0
 */
class HtmlView extends BaseHtmlView
{
    use HtmlPage;

    /**
     * Render the view wrapped in the shared <div id="alfa-app" class="alfa-app"> container: the id names the
     * component's screen for a script that means the screen itself, the class is the root every administrator rule is
     * scoped under (:where(.alfa-app)); tagged with the lower-cased view name for the scripts to hook into.
     *
     * @param string|null $tpl The name of the template file to parse
     *
     * @return void
     *
     * @since  1.0.0
     */
    public function display($tpl = null)
    {
        $viewName = strtolower($this->getName());

        echo '<div id="alfa-app" class="alfa-app" data-view="' . htmlspecialchars($viewName) . '">';

        parent::display($tpl);

        echo '</div>';
    }
}
