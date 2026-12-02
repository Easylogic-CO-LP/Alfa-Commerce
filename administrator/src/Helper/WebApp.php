<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\CMSApplicationInterface;
use LogicException;

/**
 * The application serving a web request, for code that only runs in one.
 *
 * Joomla hands the running application over as CMSApplicationInterface, which a command-line application implements
 * too; the headers, the user state, the session, the document and the message queue a request answers with belong to
 * CMSApplication (the site, the administrator, the REST API). Code that answers a web request (a controller's task, a
 * view, an AJAX endpoint) asks for it here once and gets it checked: run anywhere else, it stops with an error that
 * says so, instead of calling a method the application does not have.
 *
 * Code that also runs outside a web request (a service a CLI task uses) narrows with instanceof itself and does what
 * the other case needs.
 *
 * @since  2.3.0
 */
final class WebApp
{
    /**
     * The application, as the web application it is while a request is served.
     *
     * @param CMSApplicationInterface $app The running application.
     *
     * @throws LogicException When it is not a web application (a command-line run).
     *
     * @since  2.3.0
     */
    public static function of(CMSApplicationInterface $app): CMSApplication
    {
        if (!$app instanceof CMSApplication) {
            throw new LogicException('This runs while a web request is served; the application is ' . get_debug_type($app) . '.');
        }

        return $app;
    }
}
