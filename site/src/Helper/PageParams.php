<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\Registry\Registry;

/**
 * The shop's options for the page being served.
 *
 * On the site, the component's options with the active menu item's over them (SiteApplication::getParams(), the only
 * application that has a menu item to merge). Anywhere else a storefront model or view runs (the REST API, the search
 * service, the administrator), no menu item is active, so the component's own options are the whole answer.
 *
 * @since  2.3.0
 */
final class PageParams
{
    /**
     * The options for the page the application serves.
     *
     * @param CMSApplicationInterface $app The running application.
     *
     * @since  2.3.0
     */
    public static function of(CMSApplicationInterface $app): Registry
    {
        return $app instanceof SiteApplication ? $app->getParams('com_alfa') : ComponentHelper::getParams('com_alfa');
    }
}
