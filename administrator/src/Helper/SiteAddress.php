<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\ConsoleApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;

/**
 * The site's root address, the same in every application.
 *
 * In the site, the administrator and the REST API it is Joomla's Uri::root(). On the command line Joomla has no request
 * to read it from: the console application is told the address by the Website URL of the Global Configuration
 * (live_site) or, where that is empty, by the --live-site option a cron line gives, and fakes a request from it. When
 * that address names no folder (https://shop.example, the way a cron line usually writes it), the faked request has no
 * path and Joomla's Uri takes the path of the script that runs instead, so Uri::root() reads
 * https://shop.example/home/shop/public_html/cli/joomla.php/. Here the command line's root is the address it was given,
 * read the way Uri::root() reads live_site: its scheme, host, port and folder.
 *
 *   SiteAddress::root();   // https://shop.example/ in every application
 *
 * @since  2.3.0
 */
final class SiteAddress
{
    /**
     * The site's root address, with a trailing slash.
     *
     * On the command line: the Website URL of the Global Configuration, else the --live-site option; with neither,
     * Joomla's own answer (its placeholder address, which says the site address is not known).
     *
     * @since  2.3.0
     */
    public static function root(): string
    {
        $app = Factory::getApplication();

        if ($app instanceof ConsoleApplication) {
            $given = trim((string) $app->get('live_site', ''));

            if ($given === '') {
                $given = trim((string) $app->getConsoleInput()->getParameterOption(['--live-site'], ''));
            }

            if ($given !== '') {
                return rtrim((new Uri($given))->toString(['scheme', 'host', 'port', 'path']), '/\\') . '/';
            }
        }

        return rtrim(Uri::root(), '/') . '/';
    }
}
