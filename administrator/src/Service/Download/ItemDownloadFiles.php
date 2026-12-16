<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Download;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * The bytes of a product's downloadable files (`#__alfa_item_downloads`): Upload, Replace and Delete, as the product's
 * Downloads tab does them and the REST API's downloads routes do them, the one way each is done. Every byte goes through
 * the download store (Storage): an object a sold download still holds is kept when its row goes or is replaced. A row's
 * title, variant, limits and state are written by the item save's own writer (Entitlements::saveItemDownloadsMeta()).
 *
 * @api CHANGE CATALOGUE: a product's downloadable files.
 *
 * @since  3.0.0
 */
final class ItemDownloadFiles
{
    /**
     * The table of the files.
     *
     * @since  3.0.0
     */
    public const TABLE = '#__alfa_item_downloads';

    /**
     * Upload: a new file of the product, stored, its row written at the end of the product's list.
     *
     * @param int $itemId The product.
     * @param string $sourcePath The file to store: a PHP upload's temporary file, or a file of the request's own.
     * @param bool $isUpload Whether it is a PHP upload (moved with its origin checked), else moved as a plain file.
     * @param string $fileName The file's name, as the customer sees it.
     * @param string $title The file's title; empty for its name.
     * @param int $combinationId The variant it belongs to; 0 for every variant.
     * @param int $maxDownloads The downloads a buyer has; 0 for no limit.
     * @param int $daysValid The days a buyer's download stays valid; 0 for no limit.
     * @param int $state 1 published, 0 unpublished.
     * @param int $userId Who uploads it.
     *
     * @return object The row written, its id with it.
     *
     * @throws RuntimeException When the store refuses the file, or the database the row: nothing is written, and the
     *                          file does not stay in the store.
     *
     * @since  3.0.0
     */
    public static function upload(
        int $itemId,
        string $sourcePath,
        bool $isUpload,
        string $fileName,
        string $title,
        int $combinationId,
        int $maxDownloads,
        int $daysValid,
        int $state,
        int $userId,
    ): object {
        $ordering = self::nextOrdering(itemId: $itemId);
        $stored = Storage::put(sourcePath: $sourcePath, isUpload: $isUpload);
        $row = (object) [
            'item_id' => $itemId,
            'combination_id' => $combinationId > 0 ? $combinationId : null,
            'title' => $title !== '' ? $title : $fileName,
            'storage_disk' => $stored->storage_disk,
            'storage_key' => $stored->storage_key,
            'mime_type' => $stored->mime_type,
            'file_size' => $stored->file_size,
            'sha256' => $stored->sha256,
            'original_filename' => $fileName,
            'display_filename' => $fileName,
            'max_downloads' => max(0, $maxDownloads),
            'days_valid' => max(0, $daysValid),
            'state' => $state === 0 ? 0 : 1,
            'ordering' => $ordering,
            'created_by' => $userId,
            'modified_by' => $userId,
        ];

        self::write(stored: $stored, write: static fn (DatabaseInterface $db): bool => $db->insertObject(self::TABLE, $row, 'id'));

        return $row;
    }

    /**
     * Replace: the row's stored object swapped for a new file. The downloads already sold then serve the new file; the
     * object it held goes once the row holds the new one and no sold download holds it.
     *
     * @param object $row The file's row.
     * @param string $sourcePath The new file.
     * @param bool $isUpload Whether it is a PHP upload.
     * @param string $fileName Its name.
     * @param int $userId Who replaces it.
     *
     * @return object The columns written, the row's id with them.
     *
     * @throws RuntimeException When the store refuses the file, or the database the row: nothing is written, and the
     *                          file does not stay in the store.
     *
     * @since  3.0.0
     */
    public static function replace(object $row, string $sourcePath, bool $isUpload, string $fileName, int $userId): object
    {
        $stored = Storage::put(sourcePath: $sourcePath, isUpload: $isUpload);
        $update = (object) [
            'id' => (int) $row->id,
            'storage_disk' => $stored->storage_disk,
            'storage_key' => $stored->storage_key,
            'mime_type' => $stored->mime_type,
            'file_size' => $stored->file_size,
            'sha256' => $stored->sha256,
            'original_filename' => $fileName,
            'display_filename' => $fileName,
            'modified_by' => $userId,
        ];
        self::write(stored: $stored, write: static fn (DatabaseInterface $db): bool => $db->updateObject(self::TABLE, $update, 'id'));

        // GC invariant: kept automatically while any snapshot needs it.
        Storage::deleteIfOrphaned(disk: (string) $row->storage_disk, key: (string) $row->storage_key);

        return $update;
    }

    /**
     * Write the row of an object just stored. A row the database does not take leaves no file behind: the object goes,
     * unless a row holds it all the same or the database cannot say ({@see Storage::deleteIfOrphaned()}).
     *
     * @param object $stored The object, as {@see Storage::put()} gave it.
     * @param callable(DatabaseInterface): bool $write The row's write.
     *
     * @throws Throwable What the write threw.
     *
     * @since  3.0.0
     */
    private static function write(object $stored, callable $write): void
    {
        try {
            $write(Factory::getContainer()->get(DatabaseInterface::class));
        } catch (Throwable $e) {
            Storage::deleteIfOrphaned(disk: (string) $stored->storage_disk, key: (string) $stored->storage_key);

            throw $e;
        }
    }

    /**
     * Delete: the file's row, then its object once nothing holds it. Sold downloads are not touched: their snapshot
     * keeps the object they hold.
     *
     * @param object $row The file's row.
     *
     * @since  3.0.0
     */
    public static function delete(object $row): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $rowId = (int) $row->id;
        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName(self::TABLE))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $rowId),
        )->execute();
        Storage::deleteIfOrphaned(disk: (string) $row->storage_disk, key: (string) $row->storage_key);
    }

    /**
     * A file's row by its id; null when there is none.
     *
     * @param int $id The row.
     *
     * @since  3.0.0
     */
    public static function find(int $id): ?object
    {
        if ($id <= 0) {
            return null;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName(self::TABLE))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id);

        return $db->setQuery($query)->loadObject() ?: null;
    }

    /**
     * The next place in a product's list of files.
     *
     * @param int $itemId The product.
     *
     * @since  3.0.0
     */
    private static function nextOrdering(int $itemId): int
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select('COALESCE(MAX(' . $db->quoteName('ordering') . '), 0) + 1')
            ->from($db->quoteName(self::TABLE))
            ->where($db->quoteName('item_id') . ' = :itemId')
            ->bind(':itemId', $itemId);

        return (int) $db->setQuery($query)->loadResult();
    }
}
