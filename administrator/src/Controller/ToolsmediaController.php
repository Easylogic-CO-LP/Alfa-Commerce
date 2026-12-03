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
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Throwable;

/**
 * Controller for the Tools -> Media maintenance view.
 *
 * @since  1.0.0
 */
class ToolsmediaController extends BaseController
{
    /**
     * Delete the selected media rows (and their files): orphan / missing-file
     * cleanup. Gated by the alfa.tools permission.
     *
     *
     * @since  1.0.0
     */
    public function delete(): void
    {
        $this->checkToken();

        if (!$this->app->getIdentity()->authorise('alfa.tools', 'com_alfa')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        // 'files' mode selects by relative path; 'rows' mode by media row id.
        $source = (string) ($this->input->get('filter', [], 'array')['source'] ?? 'rows');
        $selection = $this->input->get('cid', [], 'array');

        try {
            if (empty($selection)) {
                $this->setMessage(Text::_('JERROR_NO_ITEMS_SELECTED'), 'warning');
            } elseif ($source === 'files') {
                $deleted = MediaHelper::deleteUntrackedFiles(array_map('strval', $selection));
                $this->setMessage(Text::sprintf('COM_ALFA_TOOLSMEDIA_N_FILES_DELETED', $deleted));
            } else {
                $ids = array_values(array_filter(
                    array_map('intval', $selection),
                    static fn (int $id): bool => $id > 0,
                ));

                $deleted = MediaHelper::deleteMediaByIds($ids);
                $this->setMessage(Text::sprintf('COM_ALFA_TOOLSMEDIA_N_DELETED', $deleted));
            }
        } catch (Throwable $e) {
            $this->setMessage(ErrorText::of($e), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_alfa&view=toolsmedia', false));
    }

    /**
     * Delete every orphan media row (and its files) across all pages ({@see MediaHelper::deleteAll()}). Gated by the
     * alfa.tools permission.
     *
     *
     * @since  1.0.0
     */
    public function deleteAllOrphans(): void
    {
        $this->deleteAll(kind: 'orphan');
    }

    /**
     * Delete every media row whose file is missing on disk, across all pages ({@see MediaHelper::deleteAll()}).
     * Gated by the alfa.tools permission.
     *
     *
     * @since  1.0.0
     */
    public function deleteAllMissing(): void
    {
        $this->deleteAll(kind: 'missing');
    }

    /**
     * Delete every untracked upload file (a file on disk with no #__alfa_media row) across all pages
     * ({@see MediaHelper::deleteAll()}): each path is checked again to be inside the upload root and still untracked
     * before it is removed. Gated by the alfa.tools permission.
     *
     *
     * @since  1.0.0
     */
    public function deleteAllUntracked(): void
    {
        $this->deleteAll(kind: 'untracked');
    }

    /**
     * Delete every leftover of a kind ({@see MediaHelper::deleteAll()}) and say how many went.
     *
     * @param string $kind One of {@see MediaHelper::LEFTOVERS}.
     *
     *
     * @since  1.0.0
     */
    private function deleteAll(string $kind): void
    {
        $this->checkToken();

        if (!$this->app->getIdentity()->authorise('alfa.tools', 'com_alfa')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        try {
            $deleted = MediaHelper::deleteAll(kind: $kind);
            $this->setMessage(Text::sprintf($kind === 'untracked' ? 'COM_ALFA_TOOLSMEDIA_N_FILES_DELETED' : 'COM_ALFA_TOOLSMEDIA_N_DELETED', $deleted));
        } catch (Throwable $e) {
            $this->setMessage(ErrorText::of($e), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_alfa&view=toolsmedia', false));
    }
}
