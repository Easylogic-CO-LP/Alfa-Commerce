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
                $this->sayDeleted(deleted: $deleted, done: 'COM_ALFA_TOOLSMEDIA_N_FILES_DELETED', none: 'COM_ALFA_TOOLSMEDIA_NONE_FILES_DELETED');
            } else {
                $ids = array_values(array_filter(
                    array_map('intval', $selection),
                    static fn (int $id): bool => $id > 0,
                ));

                $deleted = MediaHelper::deleteMediaByIds($ids);
                $this->sayDeleted(deleted: $deleted, done: 'COM_ALFA_TOOLSMEDIA_N_DELETED', none: 'COM_ALFA_TOOLSMEDIA_NONE_DELETED');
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
            $this->sayDeleted(
                deleted: $deleted,
                done: $kind === 'untracked' ? 'COM_ALFA_TOOLSMEDIA_N_FILES_DELETED' : 'COM_ALFA_TOOLSMEDIA_N_DELETED',
                none: match ($kind) {
                    'untracked' => 'COM_ALFA_TOOLSMEDIA_NONE_UNTRACKED_DELETED',
                    'missing'   => 'COM_ALFA_TOOLSMEDIA_NONE_MISSING_DELETED',
                    default     => 'COM_ALFA_TOOLSMEDIA_NONE_ORPHAN_DELETED',
                },
            );
        } catch (Throwable $e) {
            $this->setMessage(ErrorText::of($e), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_alfa&view=toolsmedia', false));
    }

    /**
     * Say what a delete did: how many went, as a success, when one or more did; when none did, why, as information
     * (a 0 under a green success reads as if something went wrong unseen).
     *
     *   2 files deleted           -> success: "2 file(s) deleted from disk."
     *   0, another tab took them  -> information: "No file was deleted: the selected ones are no longer on disk."
     *
     * @param int $deleted How many the delete removed.
     * @param string $done The key of the count, with %d.
     * @param string $none The key saying why nothing was removed.
     *
     *
     * @since  2.3.0
     */
    private function sayDeleted(int $deleted, string $done, string $none): void
    {
        if ($deleted > 0) {
            $this->setMessage(Text::sprintf($done, $deleted));

            return;
        }

        $this->setMessage(Text::_($none), 'info');
    }
}
