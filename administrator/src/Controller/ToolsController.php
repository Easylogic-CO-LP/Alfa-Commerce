<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\IntegrityHelper;
use Alfa\Component\Alfa\Administrator\Helper\PackageHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Service\Download\StoreProtection;
use Alfa\Component\Alfa\Administrator\Service\FailedException;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Throwable;

/**
 * Developer tools controller: actions for the Tools view that don't belong to a
 * more specific tool controller (toolaction, media): the integrity check's Recheck
 * (recheckIntegrity), the download store's Check again (checkDownloadStore) and the
 * package export (exportPackage).
 *
 * The `exportPackage` task re-assembles the live com_alfa install back into a repo-layout
 * archive (via {@see PackageHelper}), streams it to the browser as an attachment,
 * then deletes the temporary file, so nothing is left on disk. Gated by the
 * `alfa.tools` permission and a CSRF token, matching the other Tools actions.
 *
 * @since  1.0.0
 */
class ToolsController extends BaseController
{
    /**
     * The Security tab's Recheck: the integrity check run again now against the signed checksums
     * (IntegrityHelper::recheck()), and back to the Tools page, which shows its verdict.
     *
     * @since  1.0.0
     */
    public function recheckIntegrity(): void
    {
        if (!$this->app->getIdentity()->authorise('alfa.tools', 'com_alfa')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        if (Session::checkToken('request')) {
            IntegrityHelper::recheck();
            $this->setMessage(Text::_('COM_ALFA_TOOLS_INTEGRITY_RECHECKED'));
        } else {
            $this->setMessage(Text::_('JINVALID_TOKEN'), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_alfa&view=tools', false));
    }

    /**
     * "Check again" for the download store's direct-download protection: probe it now
     * ({@see StoreProtection::check()}) and go back to the page that asked, which shows the
     * result (the dashboard, a product's Downloads panel, the Options).
     *
     * @since  2.0.0
     */
    public function checkDownloadStore(): void
    {
        if (!$this->app->getIdentity()->authorise('alfa.tools', 'com_alfa')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $return = base64_decode(RequestScalar::read($this->input, 'return', '', 'base64'), true);
        $redirect = \is_string($return) && $return !== '' && Uri::isInternal($return)
            ? $return
            : Route::_('index.php?option=com_alfa&view=dashboard', false);

        if (!Session::checkToken('request')) {
            $this->setRedirect($redirect, Text::_('JINVALID_TOKEN'), 'error');

            return;
        }

        try {
            (new StoreProtection())->check();
            $this->setRedirect($redirect, Text::_('COM_ALFA_DOWNLOADS_PROTECTION_CHECKED'));
        } catch (Throwable $e) {
            // The reason's own words go to the log, never to the page.
            Log::add(entry: 'Download store protection: Check again failed: ' . ErrorText::of($e), priority: Log::ERROR, category: 'com_alfa.downloads');
            $this->setRedirect($redirect, Text::_('COM_ALFA_DOWNLOADS_PROTECTION_FAILED'), 'error');
        }
    }

    /**
     * Build and download the extension package archive (repo layout, libraries excluded; a source package rather
     * than a guaranteed-installable one), by PackageHelper::exportArchive(). With `&changed=1` it carries the files
     * the integrity scan finds changed against the official release only. When there is nothing to export, or the
     * export failed, the request goes back to the Tools page with the sentence that says so.
     *
     * @since  1.0.0
     */
    public function exportPackage(): void
    {
        if (!$this->app->getIdentity()->authorise('alfa.tools', 'com_alfa')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $page = Route::_('index.php?option=com_alfa&view=tools', false);

        // Token accepted in GET or POST (the Tools card links via GET).
        if (!Session::checkToken('request')) {
            $this->setRedirect($page, Text::_('JINVALID_TOKEN'), 'error');

            return;
        }

        try {
            $package = PackageHelper::exportArchive(installRoot: JPATH_ROOT, changedOnly: RequestScalar::int($this->input, 'changed') === 1);
        } catch (RefusedException $e) {
            // A list that cannot be trusted is a warning; nothing changed, or nothing of the package, a notice.
            $this->setRedirect($page, $e->refusal->markup(), $e->refusal->code === 'unverified' ? 'warning' : 'notice');

            return;
        } catch (FailedException $e) {
            $this->setRedirect($page, $e->getMessage(), 'error');

            return;
        }

        PackageHelper::send(app: WebApp::of($this->app), path: $package['zip'], filename: $package['filename']);
    }
}
