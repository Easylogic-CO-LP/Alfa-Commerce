<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Download\ItemDownloadFiles;
use Exception;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Session\Session;

/**
 * AJAX CRUD for an item's downloadable files (`#__alfa_item_downloads`),
 * driven by the Downloads tab of the item editor.
 *
 * Tasks (all POST, all JSON) - file BYTES only; row metadata saves through
 * ItemModel::save() with the rest of the item form:
 *   itemdownloads.upload  - new file row (multipart: file + metadata)
 *   itemdownloads.replace - swap a row's object with a new upload; the old
 *                           object is handed to deleteIfOrphaned(), so it
 *                           survives while any entitlement snapshot needs it
 *   itemdownloads.delete  - remove the row, then GC the orphaned object
 *
 * Storage objects are NEVER touched directly; every byte goes through
 * ItemDownloadFiles and Storage (GC invariant lives there), the code the
 * REST API's downloads routes call too.
 *
 * @since  2.0.0
 */
class ItemdownloadsController extends BaseController
{
    /**
     * Upload a new downloadable file for an item.
     *
     * @return void Emits a JsonResponse with the created row.
     *
     * @since  2.0.0
     */
    public function upload(): void
    {
        if (!$this->authorised()) {
            return;
        }

        $input = $this->app->getInput();
        $itemId = RequestScalar::int($input->post, 'item_id');
        $file = $input->files->get('file', null, 'raw');

        if ($itemId <= 0 || !\is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            echo new JsonResponse(null, Text::_('COM_ALFA_DOWNLOADS_ERROR_UPLOAD'), true);
            $this->app->close();
        }

        try {
            $row = ItemDownloadFiles::upload(
                itemId: $itemId,
                sourcePath: $file['tmp_name'],
                isUpload: true,
                fileName: basename((string) $file['name']),
                title: trim(RequestScalar::string($input->post, 'title')),
                combinationId: RequestScalar::int($input->post, 'combination_id'),
                maxDownloads: RequestScalar::int($input->post, 'max_downloads'),
                daysValid: RequestScalar::int($input->post, 'days_valid'),
                state: 1,
                userId: (int) $this->app->getIdentity()->id,
            );

            echo new JsonResponse($row);
        } catch (Exception $e) {
            echo new JsonResponse(null, ErrorText::of($e), true);
        }

        $this->app->close();
    }

    /**
     * Replace a row's stored object with a freshly uploaded file.
     *
     * Existing entitlements keep working and (per the live-file policy)
     * start serving the NEW file. The old object is GC'd only when no
     * entitlement snapshot references it any more.
     *
     * @return void Emits a JsonResponse with the updated row.
     *
     * @since  2.0.0
     */
    public function replace(): void
    {
        if (!$this->authorised()) {
            return;
        }

        $input = $this->app->getInput();
        $id = RequestScalar::int($input->post, 'id');
        $file = $input->files->get('file', null, 'raw');

        $row = $this->loadRow(id: $id);

        if ($row === null || !\is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            echo new JsonResponse(null, Text::_('COM_ALFA_DOWNLOADS_ERROR_UPLOAD'), true);
            $this->app->close();
        }

        try {
            echo new JsonResponse(ItemDownloadFiles::replace(
                row: $row,
                sourcePath: $file['tmp_name'],
                isUpload: true,
                fileName: basename((string) $file['name']),
                userId: (int) $this->app->getIdentity()->id,
            ));
        } catch (Exception $e) {
            echo new JsonResponse(null, ErrorText::of($e), true);
        }

        $this->app->close();
    }

    /**
     * Delete a file row, then GC its object if nothing references it.
     *
     * Sold entitlements are NOT touched: their snapshot keeps the old
     * storage_key referenced, so the object survives the row.
     *
     * @return void Emits a JsonResponse.
     *
     * @since  2.0.0
     */
    public function delete(): void
    {
        if (!$this->authorised()) {
            return;
        }

        $input = $this->app->getInput();
        $row = $this->loadRow(id: RequestScalar::int($input->post, 'id'));

        if ($row === null) {
            echo new JsonResponse(null, Text::_('COM_ALFA_DOWNLOADS_ERROR_NOT_FOUND'), true);
            $this->app->close();
        }

        try {
            ItemDownloadFiles::delete(row: $row);
            echo new JsonResponse(['id' => (int) $row->id]);
        } catch (Exception $e) {
            echo new JsonResponse(null, ErrorText::of($e), true);
        }

        $this->app->close();
    }

    /**
     * CSRF + permission gate shared by every task. Emits the error response itself.
     *
     * The files belong to the item being edited, so uploading, replacing and removing one
     * are all edits of that item (alfa.items.edit), never a delete of the item itself.
     *
     * @return bool True when the request may proceed.
     *
     * @since  2.0.0
     */
    protected function authorised(): bool
    {
        if (!Session::checkToken()) {
            echo new JsonResponse(null, Text::_('JINVALID_TOKEN_NOTICE'), true);
            $this->app->close();
        }

        if (!AlfaHelper::can(section: 'items', action: 'edit', user: $this->app->getIdentity())) {
            echo new JsonResponse(null, Text::_('JERROR_ALERTNOAUTHOR'), true);
            $this->app->close();
        }

        return true;
    }

    /**
     * Load a `#__alfa_item_downloads` row by PK.
     *
     * @param int $id Row PK.
     *
     * @since  2.0.0
     */
    protected function loadRow(int $id): ?object
    {
        return ItemDownloadFiles::find(id: $id);
    }
}
