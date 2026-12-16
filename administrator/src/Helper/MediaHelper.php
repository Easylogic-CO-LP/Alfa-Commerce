<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\Media\AfterProcessEvent;
use Alfa\Component\Alfa\Administrator\Event\Media\BeforeDeleteEvent;
use Alfa\Component\Alfa\Administrator\Event\Media\BeforeProcessEvent;
use Alfa\Component\Alfa\Administrator\Event\Media\ThumbnailEvent;
use Alfa\Component\Alfa\Administrator\Event\Media\ValidateEvent;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Service\Media\MediaFetch;
use Alfa\Component\Alfa\Administrator\Service\Media\MediaLimits;
use Alfa\Component\Alfa\Administrator\Service\Media\MediaUrls;
use Exception;
use FilesystemIterator;
use InvalidArgumentException;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\AbstractEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Helper\MediaHelper as CmsMediaHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Image\Image;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\String\StringHelper;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

class MediaHelper
{
    /**
     * The capability group that owns media processing.
     *
     * @var string
     * @since  2.0.0
     */
    private const MEDIA_GROUP = 'alfa-media';

    /**
     * What getMediaData() has read in this request, by origin, items and options. Emptied by every write of media
     * rows: a request that reads an item's media, saves them and reads them again (a REST PATCH, which answers
     * with the saved record) is answered with what is stored, not with what was read before the save.
     *
     * @var array<string, array>
     * @since  2.2.1
     */
    private static array $mediaRead = [];

    /**
     * The longest image description (alt) a media row holds: its column is varchar(75). The tile's input, saveMedia
     * and the API's media rows all hold to it, so a longer one never fails a gallery save.
     *
     * @var int
     * @since  2.2.0
     */
    public const ALT_MAX_LENGTH = 75;

    /**
     * The types a media row is written as: image, a picture of the site's files (uploaded, picked, or fetched from an
     * address and stored), and url, an outside address shown from there. The tile posts one of them (layouts
     * mediazone/item.php), saveMedia() treats a row of url as an address and any other as a file, and the API's
     * media rows take only these ({@see \Alfa\Component\Alfa\Api\Controller\HasApiGuards::normaliseMediaRow()}).
     * A read without media shows a row of type placeholder, which is never written.
     *
     * @var list<string>
     * @since  3.0.0
     */
    public const TYPES = ['image', 'url'];

    /**
     * The longest file name a folder takes, in bytes, its extension included (255 on the Linux file systems a shop runs
     * on, ext4 and XFS).
     *
     * @var int
     * @since  3.0.0
     */
    private const FILE_NAME_BYTES = 255;

    /**
     * The longest path or address of an image the shop keeps, in characters: #__alfa_media.path (an image's folder, a
     * slash and its file name, or an outside image's address whole), thumbnail and source_url (the address an image was
     * fetched from) each hold this many. A file name is cut to the room it leaves after the folder, and an address
     * longer than it is refused.
     *
     * @var int
     * @since  3.0.0
     */
    public const PATH_LENGTH = 2048;

    /**
     * The thumbnail box a site uses when it stores none (500 x 500; the Options form's default, which an
     * installation stores, ComponentOptions::defaults()).
     *
     * @var int
     * @since  2.2.0
     */
    public const THUMBNAIL_BOX = 500;

    /**
     * The smallest side of the thumbnail box: the Options fields refuse less, and thumbnailBox() reads a
     * stored side below it as this.
     *
     * @var int
     * @since  3.0.0
     */
    public const THUMBNAIL_BOX_MIN = 100;

    /**
     * The placeholder image the package ships: what a gallery image with no thumbnail of its own is drawn as when the
     * site sets no placeholder of its own in Options, Images.
     *
     * @var string
     * @since  3.0.0
     */
    public const PLACEHOLDER = 'media/com_alfa/images/placeholders/no-image.webp';

    /**
     * The largest side of the thumbnail box: the Options fields refuse more, and thumbnailBox() reads a
     * stored side above it as this.
     *
     * @var int
     * @since  3.0.0
     */
    public const THUMBNAIL_BOX_MAX = 5000;

    /**
     * What GD takes, in bytes a pixel of the image, to decode an image for its thumbnail, by image type: PHP's peak
     * around a thumbnail's making less the usage before it, measured at 1500, 2500 and 3500 px a side and fitted, for the
     * worst variant of each format: a PNG with alpha 8.61 (libpng's buffer of the whole image, then GD's own 4 bytes), a
     * JPEG 4.61 (progressive the same), a WebP 4.61 (alpha the same), a GIF 1.05; rounded up. A type not measured reads
     * as a PNG, the most.
     *
     * @var array<int, float>
     * @since  3.0.0
     */
    private const DECODE_BYTES_PER_PIXEL = [IMAGETYPE_PNG => 8.7, IMAGETYPE_JPEG => 4.7, IMAGETYPE_WEBP => 4.7, IMAGETYPE_GIF => 1.1];

    /**
     * What a decode takes whatever its size, beyond the thumbnail's own canvas (the measured fit's fixed part, rounded
     * up), in bytes.
     *
     * @var int
     * @since  3.0.0
     */
    private const DECODE_FIXED = 4194304;

    /**
     * The margin over the measured need: a quarter more.
     *
     * @var float
     * @since  3.0.0
     */
    private const DECODE_SAFETY = 1.25;

    /**
     * A row's thumbnail_origin when its thumbnail was made from the row's own image: the Recreate thumbnails job
     * may make it again.
     *
     * @var string
     * @since  2.2.0
     */
    public const THUMBNAIL_FROM_IMAGE = 'image';

    /**
     * A row's thumbnail_origin when its thumbnail is a picture the merchant chose on the tile: the Recreate
     * thumbnails job leaves it as it is. A row written before thumbnail origins were recorded stores neither (NULL).
     *
     * @var string
     * @since  2.2.0
     */
    public const THUMBNAIL_CHOSEN = 'chosen';

    /**
     * The kinds of leftover media Tools > Media deletes all of at once ({@see self::deleteAll()}): the rows whose
     * product, category, manufacturer, combination or method is gone (orphan), the rows whose file is gone (missing),
     * and the upload files no row names (untracked).
     *
     * @since  3.0.0
     */
    public const LEFTOVERS = ['orphan', 'missing', 'untracked'];

    /**
     * Standard image MIME types accepted out of the box.
     *
     * Single source of truth for the fallback used when the component's
     * "Allowed Image Types" (media_mime) setting is left empty: an empty
     * setting means "allow all standard image types", not "allow none". Shared
     * by the upload gate (MediaZoneField / grid layout -> client validation) and
     * server-side handling so both ends agree.
     *
     * @var string[]
     * @since  1.0.0
     */
    public const DEFAULT_IMAGE_MIMES = [
        'image/jpeg',
        'image/gif',
        'image/png',
        'image/bmp',
        'image/webp',
        'image/avif',
    ];

    /**
     * Canonical, safe file extension for each supported image MIME type.
     *
     * The stored file extension is ALWAYS taken from this map, keyed by the
     * real MIME detected from the file's own bytes (never from the client's
     * upload metadata), so a forged upload can never dictate the on-disk
     * extension (e.g. a ".php" masquerading as an image).
     *
     * @var array<string, string>
     * @since  2.0.0
     */
    private const MIME_EXTENSION_MAP = [
        'image/jpeg' => 'jpg',
        'image/gif' => 'gif',
        'image/png' => 'png',
        'image/bmp' => 'bmp',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
    ];

    /**
     * The media manager's image extensions while com_media stores none: the default of its Legal Image Extensions, as
     * Joomla's media manager reads it.
     *
     * @var string
     * @since  2.2.1
     */
    private const MEDIA_IMAGE_EXTENSIONS = 'bmp,gif,jpg,jpeg,png,webp,avif';

    /**
     * Resolve the effective allowed image MIME types.
     *
     * Returns the configured types, or, when none are configured, the full
     * {@see self::DEFAULT_IMAGE_MIMES} set, so uploads work without requiring the
     * admin to pre-select every type.
     *
     * @param mixed $configured The raw media_mime config value (array|string|null).
     *
     * @return string[] The effective allowed MIME types.
     *
     * @since  1.0.0
     */
    public static function resolveAllowedMimes($configured): array
    {
        $mimes = array_values(array_filter((array) $configured));

        return $mimes ?: self::DEFAULT_IMAGE_MIMES;
    }

    /**
     * Is this a remote image URL that is safe to store and later render?
     *
     * Only absolute http/https URLs with a host qualify. Everything else (
     * javascript:, data:, vbscript:, file:, protocol-relative "//evil/x.png"
     * and bare paths) is rejected, because the stored value is emitted
     * directly into an image src on the storefront and in documents.
     *
     * @param string $url Client-supplied media source.
     *
     *
     * @since  2.0.0
     */
    private static function isSafeRemoteUrl(string $url): bool
    {
        $url = trim($url);

        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = (string) parse_url($url, PHP_URL_HOST);

        return \in_array($scheme, ['http', 'https'], true) && $host !== '';
    }

    /**
     * Validate a file as a real image and return the safe extension to store it under.
     *
     * Reads the actual image type from the file's magic bytes via getimagesize()
     * (the client-supplied MIME and the original filename extension are never
     * trusted) and confirms it is one of the allowed types. This is the
     * authoritative, plugin-independent gate: it holds even when no alfa-media
     * optimizer plugin is installed to process the upload.
     *
     * @param string $source Absolute path to the file on disk.
     * @param string[] $allowedMimes Effective allowed MIME types.
     *
     * @return string|null Canonical extension (e.g. "jpg"), or null when the file
     *                     is not a valid image of an allowed type.
     *
     * @since  2.0.0
     */
    private static function validatedImageExtension(string $source, array $allowedMimes): ?string
    {
        if ($source === '' || !is_file($source)) {
            return null;
        }

        // getimagesize() inspects the file header, so a mislabelled or disguised
        // file (e.g. PHP renamed to .png) is detected here.
        $info = @getimagesize($source);

        if ($info === false || empty($info['mime'])) {
            return null;
        }

        $mime = strtolower($info['mime']);

        if (!\in_array($mime, array_map('strtolower', $allowedMimes), true)) {
            return null;
        }

        $extension = self::MIME_EXTENSION_MAP[$mime] ?? null;

        if ($extension === null) {
            return null;
        }

        // A header alone can be faked (a valid image signature followed by a PHP
        // payload still satisfies getimagesize). When GD can decode this format,
        // require a full decode so only genuinely renderable images pass.
        if (self::gdCanDecode($mime) && @imagecreatefromstring((string) file_get_contents($source)) === false) {
            return null;
        }

        return $extension;
    }

    /**
     * Whether the local GD extension can fully decode the given image MIME type.
     *
     * Used to decide if a full-decode check is safe to enforce: for formats GD
     * cannot handle (e.g. AVIF on a GD build without libavif) the decode would
     * wrongly fail a valid file, so validation falls back to the header check.
     *
     * @param string $mime The detected image MIME type.
     *
     * @return bool True when GD can decode this format on this server.
     *
     * @since  2.0.0
     */
    private static function gdCanDecode(string $mime): bool
    {
        if (!\function_exists('imagecreatefromstring') || !\function_exists('gd_info')) {
            return false;
        }

        $gd = gd_info();

        return match ($mime) {
            'image/jpeg' => !empty($gd['JPEG Support']),
            'image/png' => !empty($gd['PNG Support']),
            'image/gif' => !empty($gd['GIF Read Support']),
            'image/bmp' => !empty($gd['BMP Support']),
            'image/webp' => !empty($gd['WebP Support']),
            'image/avif' => !empty($gd['AVIF Support']),
            default => false,
        };
    }

    /**
     * Maximum upload size the server will actually accept, in bytes.
     *
     * The effective ceiling is the smaller of PHP's upload_max_filesize and
     * post_max_size (a single uploaded file must fit inside the whole POST body).
     * A directive of 0 means "unlimited" and is ignored; if both are unlimited
     * this returns 0. An upload takes the smaller of this and Joomla's Media
     * limit ({@see MediaLimits::upload()}), which the drop gates are given.
     *
     * @return int Effective max upload size in bytes (0 = unlimited).
     *
     * @since  1.0.0
     */
    public static function maxUploadBytes(): int
    {
        $toBytes = static function ($value): int {
            $value = trim((string) $value);

            if ($value === '') {
                return 0;
            }

            $number = (int) $value;
            $unit = strtolower($value[\strlen($value) - 1]);

            return match ($unit) {
                'g' => $number * 1024 * 1024 * 1024,
                'm' => $number * 1024 * 1024,
                'k' => $number * 1024,
                default => (int) $value,
            };
        };

        $limits = array_filter([
            $toBytes(\ini_get('upload_max_filesize')),
            $toBytes(\ini_get('post_max_size')),
        ]);

        return $limits ? min($limits) : 0;
    }

    /**
     * Resolve a stored (relative) media path to a browser URL for display.
     *
     * Storage stays relative + portable (the `path` column, which the admin save
     * round-trips and the server uses as JPATH_ROOT . '/' . path for file ops);
     * this builds the absolute URL by prefixing the site's root (SiteAddress::root(),
     * which honours root / subfolder / subdomain installs, and the command line). Values that are
     * already absolute (external `type=url` media (http/https), protocol-relative
     * URLs, or data URIs) are returned untouched.
     *
     * @param string|null $path Relative media path (e.g. "images/commerce/x.webp").
     *
     * @return string Absolute URL, or '' for an empty path.
     *
     * @since  1.0.0
     */
    public static function toUrl(?string $path): string
    {
        $path = trim((string) $path);

        // Empty, or already an absolute / protocol-relative / data URL -> leave as-is.
        if ($path === ''
            || str_starts_with($path, 'http://')
            || str_starts_with($path, 'https://')
            || str_starts_with($path, '//')
            || str_starts_with($path, 'data:')) {
            return $path;
        }

        return SiteAddress::root() . ltrim($path, '/');
    }

    /**
     * A media file's address as a page draws it: the address of one of this site's files (as toUrl() makes it)
     * with a version of the file itself, as getMediaData() gives every reader an image's url and every thumbnail_url:
     * ?v= a short digest of its modification time, size and inode, so a file written again under a name the browser has
     * seen (a thumbnail made again, an image uploaded again under the name of one deleted) is never drawn from the
     * browser's cache. Any other address (another site's, a blob, a data URI, one with its own query or fragment such as
     * a library pick's joomlaImage part, one holding a NUL byte, which no file is named with) and a file that is not
     * there are returned as they are. The stored paths and the form values stay as they are: this is the address a page
     * draws, never one it posts back.
     *
     * @param string|null $url The address, absolute (toUrl()).
     *
     * @return string The address to draw.
     *
     * @since  3.0.0
     */
    public static function displayUrl(?string $url): string
    {
        $url = trim((string) $url);
        $root = SiteAddress::root();

        if (!str_starts_with($url, $root)) {
            return $url;
        }

        $relative = substr($url, \strlen($root));

        if ($relative === '' || strpbrk($relative, "?#\0") !== false || str_contains($relative, '..')) {
            return $url;
        }

        $stat = @stat(JPATH_ROOT . '/' . $relative);

        return $stat === false ? $url : $url . '?v=' . substr(md5($stat['mtime'] . ':' . $stat['size'] . ':' . $stat['ino']), 0, 10);
    }

    /**
     * Whether an image's file leaves the server with its record, when the image is removed or what it belongs to is
     * deleted: Options, Images, Complete Media Deletion, on by default.
     *
     * @since  3.0.0
     */
    public static function deletesFiles(): bool
    {
        return (bool) ComponentHelper::getParams('com_alfa')->get('media_full_deletion', 1);
    }

    /**
     * Delete all media belonging to the given entities (rows always; files only
     * when the `media_full_deletion` setting is on, mirroring the per-image
     * delete in saveMedia). Call from an entity's delete() so removing a
     * manufacturer / item / category doesn't leave orphaned media rows + files.
     *
     * The rows go in the caller's transaction, when one is open; once it has committed, the plugins hear
     * onAlfaMediaBeforeDelete with the rows and then the files go, so a delete rolled back keeps them. With no
     * transaction open, both follow at once.
     *
     * @param int[] $itemIds Entity ids whose media should be removed.
     * @param string $origin Media origin ('item' | 'category' | 'manufacturer' | 'combination' | 'payment' | 'shipment').
     *
     *
     * @since  1.0.0
     */
    public static function deleteMediaForItems(array $itemIds, string $origin): void
    {
        $itemIds = array_values(array_filter(
            array_map('intval', $itemIds),
            static fn (int $id): bool => $id > 0,
        ));

        if (empty($itemIds) || $origin === '') {
            return;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'path', 'thumbnail']))
                ->from($db->quoteName('#__alfa_media'))
                ->where($db->quoteName('origin') . ' = ' . $db->quote($origin))
                ->whereIn($db->quoteName('item_id'), $itemIds),
        )->loadObjectList();

        if ($rows === []) {
            return;
        }

        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName('#__alfa_media'))
                ->where($db->quoteName('origin') . ' = ' . $db->quote($origin))
                ->whereIn($db->quoteName('item_id'), $itemIds),
        )->execute();

        self::$mediaRead = [];

        $withFiles = self::deletesFiles();

        PostCommit::defer(
            db: $db,
            label: 'the removal of the ' . $origin . ' media of ' . \count($itemIds) . ' entities',
            work: static function () use ($rows, $withFiles): void {
                self::dispatchBeforeDelete(rows: $rows);

                if ($withFiles) {
                    self::deleteFilesOfRows(rows: $rows);
                }
            },
        );
    }

    /**
     * Rows processed per slice by {@see self::deleteMediaByIds()}. Keeps the
     * IN(...) clause and per-batch file work bounded so a single request can
     * safely clear a very large selection ("show all") or the whole table.
     *
     * @since  1.0.0
     */
    private const DELETE_BATCH_SIZE = 500;

    /**
     * Delete media by their own row ids: rows plus any existing local files.
     * Used by the Tools -> Media maintenance view to clean up selected orphan /
     * missing-file rows. Always removes the file when present (explicit cleanup).
     *
     * The work is processed in slices of {@see self::DELETE_BATCH_SIZE} so an
     * arbitrarily large id set (e.g. "show all" + select-all, or delete-all)
     * never produces an oversized IN(...) clause.
     *
     * @param int[] $mediaIds #__alfa_media row ids to delete.
     *
     * @return int Number of rows removed.
     *
     * @since  1.0.0
     */
    public static function deleteMediaByIds(array $mediaIds): int
    {
        $mediaIds = array_values(array_unique(array_filter(
            array_map('intval', $mediaIds),
            static fn (int $id): bool => $id > 0,
        )));

        if (empty($mediaIds)) {
            return 0;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $deleted = 0;

        foreach (array_chunk($mediaIds, self::DELETE_BATCH_SIZE) as $batch) {
            $rows = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['id', 'path', 'thumbnail']))
                    ->from($db->quoteName('#__alfa_media'))
                    ->whereIn($db->quoteName('id'), $batch),
            )->loadObjectList();

            // Let a plugin clean up derivatives before the rows/files go away.
            self::dispatchBeforeDelete($rows);

            self::deleteFilesOfRows(rows: $rows);

            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->quoteName('#__alfa_media'))
                    ->whereIn($db->quoteName('id'), $batch),
            )->execute();

            // The rows there were, never the ids asked: an id of a row already gone deletes nothing.
            $deleted += \count($rows);
        }

        self::$mediaRead = [];

        return $deleted;
    }

    /**
     * Delete the local files of these rows, each only when no other media row names it as its path or its thumbnail
     * (two rows may name one file, a pick of an image already in the save folder or a tile thumbnail taken
     * from it, and deleting one row must never take the other's image). The rows themselves are the caller's to
     * delete; a file that only they name goes, a file another row names stays. External URLs and empty columns are
     * skipped; a file that is missing or locked never blocks the delete.
     *
     * @param object[] $rows Media rows (id, path, thumbnail) about to be deleted.
     *
     * @since  2.2.0
     */
    private static function deleteFilesOfRows(array $rows): void
    {
        $files = [];
        $ids = [];

        foreach ($rows as $row) {
            $ids[] = (int) $row->id;

            foreach ([$row->path, $row->thumbnail] as $file) {
                $file = self::localFile(path: (string) $file);

                if ($file !== '') {
                    $files[$file] = true;
                }
            }
        }

        foreach (array_diff(array_keys($files), self::filesNamedByOtherRows(files: array_keys($files), exceptIds: $ids)) as $file) {
            $absolute = JPATH_ROOT . '/' . $file;

            if (is_file($absolute)) {
                try {
                    File::delete($absolute);
                } catch (Throwable $e) {
                    // Best-effort: a missing/locked file must not block the delete.
                }
            }
        }
    }

    /**
     * The site-relative file a path or thumbnail column names, or '' for an empty column or an external URL (a type
     * url row stores an absolute URL).
     *
     * @param string $path The column as stored.
     *
     * @return string The relative path, no leading slash.
     *
     * @since  2.2.0
     */
    private static function localFile(string $path): string
    {
        $file = ltrim(trim($path), '/');

        if ($file === ''
            || str_starts_with($file, 'http://')
            || str_starts_with($file, 'https://')
            || str_starts_with($file, '//')
            || str_contains($file, '://')) {
            return '';
        }

        return $file;
    }

    /**
     * Which of these files another media row names as its path or its thumbnail: every row but the given
     * ones, a stored value with or without its leading slash.
     *
     * @param string[] $files Site-relative files, no leading slash.
     * @param int[] $exceptIds The rows that do not count (the ones being deleted or rewritten).
     *
     * @return string[] The files still named elsewhere.
     *
     * @since  2.2.0
     */
    public static function filesNamedByOtherRows(array $files, array $exceptIds = []): array
    {
        $files = array_values(array_unique(array_filter(array_map(static fn ($file): string => ltrim((string) $file, '/'), $files))));

        if ($files === []) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $named = [];

        foreach (array_chunk($files, self::DELETE_BATCH_SIZE) as $batch) {
            $values = implode(',', array_map([$db, 'quote'], array_merge($batch, array_map(static fn (string $file): string => '/' . $file, $batch))));
            $query = $db->getQuery(true)
                ->select($db->quoteName(['path', 'thumbnail']))
                ->from($db->quoteName('#__alfa_media'))
                ->where('(' . $db->quoteName('path') . ' IN (' . $values . ') OR ' . $db->quoteName('thumbnail') . ' IN (' . $values . '))');
            $except = array_values(array_filter(array_map('intval', $exceptIds), static fn (int $id): bool => $id > 0));

            if ($except !== []) {
                $query->whereNotIn($db->quoteName('id'), $except);
            }

            foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
                foreach ([$row->path, $row->thumbnail] as $file) {
                    $named[ltrim((string) $file, '/')] = true;
                }
            }
        }

        return array_values(array_intersect($files, array_keys($named)));
    }

    /**
     * Whether a site-relative file lies inside a folder: the folder's own path followed by a separator, so a save
     * folder images/commerce never takes in images/commerce-old.
     *
     * @param string $file Site-relative file.
     * @param string $folder Site-relative folder.
     *
     * @return bool True when it lies inside.
     *
     * @since  2.2.0
     */
    public static function insideFolder(string $file, string $folder): bool
    {
        $folder = trim($folder, '/');

        return $folder !== '' && str_starts_with(ltrim($file, '/'), $folder . '/');
    }

    /**
     * Delete every leftover of a kind, as Tools > Media's Delete all buttons: every orphan row or every row whose file
     * is missing with its files, or every untracked upload file.
     *
     * @param string $kind One of {@see self::LEFTOVERS}.
     *
     * @return int The rows deleted (orphan, missing) or the files deleted (untracked).
     *
     * @throws InvalidArgumentException When the kind is none of them.
     *
     * @since  3.0.0
     */
    public static function deleteAll(string $kind): int
    {
        return match ($kind) {
            'orphan' => self::deleteMediaByIds(self::findOrphanMediaIds()),
            'missing' => self::deleteMediaByIds(self::findMissingFileMediaIds()),
            'untracked' => self::deleteUntrackedFiles(array_map(static fn (object $file): string => $file->path, self::findUntrackedFiles())),
            default => throw new InvalidArgumentException('A kind of leftover media is one of ' . implode(', ', self::LEFTOVERS) . ' (given: ' . $kind . ').'),
        };
    }

    /**
     * Return the ids of every media row whose (origin, item_id) no longer points
     * at a live parent entity (item / category / manufacturer / combination /
     * payment method / shipping method).
     * Detected purely
     * in SQL via LEFT JOINs. Used by the Tools -> Media "delete all orphans" action.
     *
     * @return int[]
     *
     * @since  1.0.0
     */
    public static function findOrphanMediaIds(): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select($db->quoteName('a.id'))
            ->from($db->quoteName('#__alfa_media', 'a'))
            ->join('LEFT', $db->quoteName('#__alfa_items', 'i')
                . ' ON a.origin = ' . $db->quote('item') . ' AND i.id = a.item_id')
            ->join('LEFT', $db->quoteName('#__alfa_categories', 'c')
                . ' ON a.origin = ' . $db->quote('category') . ' AND c.id = a.item_id')
            ->join('LEFT', $db->quoteName('#__alfa_manufacturers', 'm')
                . ' ON a.origin = ' . $db->quote('manufacturer') . ' AND m.id = a.item_id')
            ->join('LEFT', $db->quoteName('#__alfa_item_combinations', 'co')
                . ' ON a.origin = ' . $db->quote('combination') . ' AND co.id = a.item_id')
            ->join('LEFT', $db->quoteName('#__alfa_payments', 'pm')
                . ' ON a.origin = ' . $db->quote('payment') . ' AND pm.id = a.item_id')
            ->join('LEFT', $db->quoteName('#__alfa_shipments', 'sm')
                . ' ON a.origin = ' . $db->quote('shipment') . ' AND sm.id = a.item_id')
            ->where('(CASE a.origin'
                . ' WHEN ' . $db->quote('item') . ' THEN (i.id IS NOT NULL)'
                . ' WHEN ' . $db->quote('category') . ' THEN (c.id IS NOT NULL)'
                . ' WHEN ' . $db->quote('manufacturer') . ' THEN (m.id IS NOT NULL)'
                . ' WHEN ' . $db->quote('combination') . ' THEN (co.id IS NOT NULL)'
                . ' WHEN ' . $db->quote('payment') . ' THEN (pm.id IS NOT NULL)'
                . ' WHEN ' . $db->quote('shipment') . ' THEN (sm.id IS NOT NULL)'
                . ' ELSE 1 END) = 0');

        return array_map('intval', $db->setQuery($query)->loadColumn() ?: []);
    }

    /**
     * Return the ids of every local-file media row whose file is absent on disk.
     * Disk presence is not expressible in SQL, so each local row is stat()-ed
     * here. External (type=url) and path-less rows are skipped. Used by both the
     * Tools -> Media "file missing" filter and the "delete all missing" action.
     *
     * @return int[]
     *
     * @since  1.0.0
     */
    public static function findMissingFileMediaIds(): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'path']))
                ->from($db->quoteName('#__alfa_media'))
                ->where($db->quoteName('type') . ' != ' . $db->quote('url'))
                ->where($db->quoteName('path') . ' != ' . $db->quote('')),
        )->loadObjectList();

        $missing = [];

        foreach ($rows as $row) {
            if (!is_file(JPATH_ROOT . '/' . ltrim((string) $row->path, '/'))) {
                $missing[] = (int) $row->id;
            }
        }

        return $missing;
    }

    /**
     * Absolute path of the com_alfa upload root (media_save_location).
     *
     *
     * @since  1.0.0
     */
    public static function getUploadRoot(): string
    {
        $saveFolder = ltrim(
            (string) ComponentHelper::getParams('com_alfa')->get('media_save_location', '/images/commerce'),
            '/',
        );

        return rtrim(JPATH_ROOT . '/' . $saveFolder, '/');
    }

    /**
     * Every media path tracked in #__alfa_media: both `path` and `thumbnail`,
     * keyed by relative path for O(1) lookup. Including the thumbnail column
     * ensures generated thumbnails are never treated as untracked.
     *
     * @return array<string, true>
     *
     * @since  1.0.0
     */
    private static function getTrackedRelativePaths(): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['path', 'thumbnail']))
                ->from($db->quoteName('#__alfa_media')),
        )->loadObjectList();

        $tracked = [];

        foreach ($rows as $row) {
            foreach ([$row->path, $row->thumbnail] as $value) {
                $value = str_replace('\\', '/', ltrim((string) $value, '/'));

                if ($value !== '') {
                    $tracked[$value] = true;
                }
            }
        }

        return $tracked;
    }

    /**
     * Walk the upload root and return every file that has NO row in
     * #__alfa_media (neither as a path nor a thumbnail): leftovers from aborted
     * uploads, manual copies, or records deleted without their files.
     *
     * @return object[] Each: { path (relative), size (int bytes), mtime (int) }.
     *
     * @since  1.0.0
     */
    public static function findUntrackedFiles(): array
    {
        $root = self::getUploadRoot();

        if (!is_dir($root)) {
            return [];
        }

        $tracked = self::getTrackedRelativePaths();
        $rootLen = strlen(rtrim(JPATH_ROOT, '/') . '/');
        $files = [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY,
        );

        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($fileInfo->getPathname(), $rootLen));

            if ($relative === '' || isset($tracked[$relative])) {
                continue;
            }

            $files[] = (object) [
                'path' => $relative,
                'size' => (int) $fileInfo->getSize(),
                'mtime' => (int) $fileInfo->getMTime(),
            ];
        }

        return $files;
    }

    /**
     * Delete the given untracked files from disk. Each path is validated to be
     * inside the upload root (blocks traversal) and confirmed still untracked
     * before removal; a file referenced by any media row is never deleted.
     *
     * @param string[] $relativePaths Relative paths (as listed by findUntrackedFiles()).
     *
     * @return int Number of files deleted.
     *
     * @since  1.0.0
     */
    public static function deleteUntrackedFiles(array $relativePaths): int
    {
        $realRoot = realpath(self::getUploadRoot());

        if ($realRoot === false) {
            return 0;
        }

        $tracked = self::getTrackedRelativePaths();
        $deleted = 0;

        foreach ($relativePaths as $relative) {
            $relative = str_replace('\\', '/', ltrim((string) $relative, '/'));

            // Never touch a path that a media row points at.
            if ($relative === '' || isset($tracked[$relative])) {
                continue;
            }

            $absolute = realpath(JPATH_ROOT . '/' . $relative);

            // Must resolve to a real file inside the upload root.
            if ($absolute === false
                || !is_file($absolute)
                || !str_starts_with($absolute, $realRoot . DIRECTORY_SEPARATOR)) {
                continue;
            }

            try {
                File::delete($absolute);
                $deleted++;
            } catch (Throwable $e) {
                // Best-effort: a locked/removed file must not abort the batch.
            }
        }

        return $deleted;
    }

    /**
     * Saves and processes media items (uploads or existing selections).
     *
     * Iterates through the provided media array, handles file moving/copying,
     * resizing, and database insertion/updates.
     *
     * @param array $mediaData The array of media items from the request.
     * @param array $droppedMedia The array for drag-and-dropped files.
     * @param int $itemId The ID of the parent item these media belong to.
     * @param string $mediaOrigin Identifier for the media origin based on model name (e.g., 'item', 'category').
     * @param string $customFileName Reserved (alias-based naming is no longer a component setting).
     * @param int $copiedFrom The record this one is a copy of (its form's Save as Copy, the REST API's copy); 0 for
     *                        any other save. A copy's tiles are the original's rows: each one kept becomes the copy's
     *                        own row of the same image, and the original's rows stay as they are.
     *
     * @throws Exception
     * @since  1.0.0
     */
    public static function saveMedia(array $mediaData, array $droppedMedia, int $itemId, string $mediaOrigin, string $customFileName = '', int $copiedFrom = 0): true
    {
        try {
            return self::writeMedia($mediaData, $droppedMedia, $itemId, $mediaOrigin, $copiedFrom);
        } finally {
            self::$mediaRead = [];
        }
    }

    /**
     * The work of {@see self::saveMedia()}: the rows and files of one entity's media, as the request sends them.
     *
     * @param array $mediaData The array of media items from the request.
     * @param array $droppedMedia The array for drag-and-dropped files.
     * @param int $itemId The ID of the parent item these media belong to.
     * @param string $mediaOrigin Identifier for the media origin based on model name (e.g., 'item', 'category').
     * @param int $copiedFrom The record this one is a copy of; 0 for any other save.
     *
     * @throws Exception
     * @since  2.2.1
     */
    private static function writeMedia(array $mediaData, array $droppedMedia, int $itemId, string $mediaOrigin, int $copiedFrom = 0): true
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        // configuration
        $params = ComponentHelper::getParams('com_alfa');

        $saveFolder = ltrim($params->get('media_save_location', '/images/commerce'), '/');
        $absolutePath = JPATH_ROOT . '/' . $saveFolder;

        if (!Folder::exists($absolutePath)) {
            Folder::create($absolutePath);
        }

        $urlDefaultThumbnail = trim($params->get('media_url_thumbnail', 'media/com_alfa/images/placeholders/url.webp'));
        $allowedMimes = self::resolveAllowedMimes($params->get('media_mime'));

        $dropIndex = 0;
        $ordering = 0;

        // The images a REST API client gave as addresses that this save does not fetch itself: a background job fetches
        // them once the save has committed (MediaUrls::queue()), each at the place it was given.
        $queued = [];

        // The stored rows the form sends, read whole: a tile left as it was keeps its own thumbnail, and only its own
        // (processThumbnail()). Only the record's own rows are read, and a copy's original's: a row of another record is
        // never changed or deleted by this one's save, whatever id is posted.
        $existingIds = array_values(array_filter(
            array_map('intval', array_filter(array_keys($mediaData), static fn ($id): bool => !str_contains((string) $id, 'new-'))),
            static fn (int $id): bool => $id > 0,
        ));
        $owners = array_values(array_unique(array_filter([$itemId, $copiedFrom], static fn (int $id): bool => $id > 0)));
        $stored = $existingIds === [] || $owners === [] ? [] : ($db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_media'))
                ->whereIn($db->quoteName('id'), $existingIds)
                ->whereIn($db->quoteName('item_id'), $owners)
                ->where($db->quoteName('origin') . ' = ' . $db->quote($mediaOrigin)),
        )->loadObjectList('id') ?: []);

        foreach ($mediaData as $id => $media) {
            // Check if media is new
            $isNew = str_contains($id, 'new-');
            $alt = self::cappedAlt(alt: (string) ($media['alt'] ?? ''));
            $finalThumbnail = '';
            // What the thumbnail was made from: the row's own image, or a picture chosen on the tile; null for
            // none. An existing row's tile left as it was keeps its stored origin ($keepOrigin).
            $thumbnailOrigin = null;
            $keepOrigin = false;

            // Determine type of newly added media (drag & dropped OR selected by Joomla's media picker)
            $isDrop = str_starts_with($media['source'], 'blob:');
            $isPicker = str_starts_with($media['source'], 'picker:');
            $isUrl = $media['type'] == 'url';

            // An outside image's address is kept whole: one longer than the column holds is refused, by its pointer
            // over the REST API, and its row is not written; the save stands with everything else.
            if ($isUrl && mb_strlen((string) $media['source'], 'UTF-8') > self::PATH_LENGTH) {
                self::refuseLongAddress(pointer: (string) ($media['pointer'] ?? ''), url: (string) $media['source']);
                $ordering++;

                continue;
            }

            // An image a REST API client gave as an address: fetched before the save (its token names the file this
            // request fetched), or left for the background job.
            $fetched = $isNew && isset($media['fetched']) ? MediaUrls::take(token: (string) $media['fetched']) : null;

            if ($isNew && !isset($media['fetched']) && (string) ($media['fetch'] ?? '') !== '') {
                $queued[] = ['url' => (string) $media['fetch'], 'alt' => $alt, 'ordering' => $ordering, 'pointer' => (string) ($media['pointer'] ?? '')];
                $ordering++;

                continue;
            }

            // The tile's own thumbnail, for every non-blob source (a blob thumbnail is the dropped file's own, made below
            // from the dropped file itself). Made only once the image it belongs to stands: a new image after
            // its own checks and its store, a URL after its scheme check, an existing row only when it is kept. Before,
            // it was made first, so an image refused afterwards had already written a thumbnail no row names and had
            // told onAlfaMediaThumbnail of it.
            $tileThumbnail = static function () use (&$finalThumbnail, &$thumbnailOrigin, &$keepOrigin, $media, $isNew, $isPicker, $id, $stored, $urlDefaultThumbnail, $absolutePath, $params): void {
                if (str_contains($media['thumbnail'], 'blob:')) {
                    return;
                }

                $finalThumbnail = self::processThumbnail(
                    rawThumbnail:       $media['thumbnail'],
                    defaultThumbPath:   $urlDefaultThumbnail,
                    absolutePath:       $absolutePath,
                    params:             $params,
                    stored:             $isNew ? null : ($stored[(int) $id] ?? null),
                );

                if (!$isNew && isset($stored[(int) $id]) && self::keepsStoredThumbnail(cleanThumb: self::thumbnailSource(rawThumbnail: $media['thumbnail']), stored: $stored[(int) $id])) {
                    $keepOrigin = true;
                } elseif ($finalThumbnail !== '') {
                    // A new pick whose thumbnail is the picked file, or an existing row's tile pointed at its own image,
                    // is made from the row's image; any other picture was chosen on the tile.
                    $imageSource = $isNew
                        ? ($isPicker ? ltrim(rawurldecode(str_replace('picker://', '', HTMLHelper::cleanImageURL($media['source'])->url)), '/') : null)
                        : (isset($stored[(int) $id]) ? ltrim((string) $stored[(int) $id]->path, '/') : null);
                    $thumbnailOrigin = $imageSource !== null && self::thumbnailSource(rawThumbnail: $media['thumbnail']) === $imageSource
                        ? self::THUMBNAIL_FROM_IMAGE
                        : self::THUMBNAIL_CHOSEN;
                }
            };

            // New media
            if ($isNew) {
                $src = '';
                $nameForFile = '';
                // The image's format as its own bytes say (validatedImageExtension()), once it is accepted.
                $safeExtension = '';

                // FIND THE UNIQUE NAME FOR THE FILE
                // The image's name as staff gave it, for a refusal.
                $sourceName = '';

                if ($isDrop) { // Dropped Media Handler
                    //dropped media and mediaData has the same ordering sequence
                    if (isset($droppedMedia[$dropIndex])) {
                        $file = $droppedMedia[$dropIndex];
                        $sourceName = (string) $file['name'];

                        $noError = $file['error'] === 0;

                        $dropIndex++; //keep track of the ordering sequence

                        // Joomla's Media limit within PHP's (MediaLimits::upload()): the Images tab and a variant's
                        // cell refuse a larger file before the save, and the save refuses it here, in the same words.
                        $limit = MediaLimits::upload();
                        $bytes = $noError ? (int) @filesize((string) $file['tmp_name']) : 0;

                        if ($limit > 0 && $bytes > $limit) {
                            Factory::getApplication()->enqueueMessage(
                                Text::sprintf('COM_ALFA_MEDIA_FILE_TOO_LARGE', htmlspecialchars($sourceName, ENT_QUOTES, 'UTF-8'), MediaLimits::megabytes($bytes), MediaLimits::megabytes($limit)),
                                'error',
                            );
                            $noError = false;
                        }

                        if ($noError) {
                            // Authoritative server-side check: the stored extension is
                            // derived from the file's real magic bytes (NOT the client
                            // MIME), and anything that is not an allowed image is rejected.
                            $safeExtension = self::validatedImageExtension($file['tmp_name'], $allowedMimes);

                            if ($safeExtension === null) {
                                Factory::getApplication()->enqueueMessage(
                                    Text::sprintf('COM_ALFA_MEDIA_ERROR_INVALID_IMAGE', htmlspecialchars((string) $file['name'], ENT_QUOTES, 'UTF-8')),
                                    'error',
                                );
                            } else {
                                $src = $file['tmp_name'];

                                // Prevent errors and overwrites by setting a unique file name if it already exists in the directory
                                $nameForFile = self::getUniqueFilename(
                                    name:           $file['name'],
                                    basePath:       $absolutePath,
                                    outputFormat:   $safeExtension,
                                );
                            }
                        }
                    }
                } elseif ($fetched !== null) { // An image fetched from the address a REST API client gave
                    $sourceName = $fetched['name'];

                    // The same check as a drop: the stored extension comes from the file's content, never its name.
                    $safeExtension = self::validatedImageExtension($fetched['file'], $allowedMimes);

                    if ($safeExtension === null) {
                        MediaUrls::refuse(pointer: (string) ($media['pointer'] ?? ''), url: $fetched['url'], reason: 'its content is not an image of a type the shop takes (Options, Images, Allowed Image Types)');
                        @unlink($fetched['file']);
                        $ordering++;
                        continue;
                    }

                    $src = $fetched['file'];
                    $nameForFile = self::getUniqueFilename(
                        name:           $fetched['name'],
                        basePath:       $absolutePath,
                        outputFormat:   $safeExtension,
                    );
                } elseif ($isPicker) { // Joomla Media Picker Handler
                    $cleanPath = HTMLHelper::cleanImageURL($media['source']);
                    // The media field stores a URL: a file name with a space arrives as %20.
                    $cleanPath = rawurldecode(str_replace('picker://', '', $cleanPath->url));
                    $sourceName = basename($cleanPath);

                    // Containment: the resolved file must sit inside one of the
                    // media roots, not merely inside the web root: a picker path
                    // is only ever produced by the media manager, so anything
                    // outside those roots is forged, and scoping this way stops an
                    // API caller referencing (and copying) images from
                    // administrator/ or any other non-media folder.
                    // The media folders are mediaRoots(), the one definition a
                    // thumbnail's source is held to as well.
                    $realSrc = realpath(JPATH_ROOT . '/' . $cleanPath);
                    $withinRoot = false;

                    if ($realSrc !== false) {
                        foreach (self::mediaRoots() as $rootReal) {
                            if (str_starts_with($realSrc, $rootReal . \DIRECTORY_SEPARATOR)) {
                                $withinRoot = true;
                                break;
                            }
                        }
                    }

                    // Same authoritative image check as the drop path; the stored
                    // extension comes from the real MIME, never the picked path.
                    $safeExtension = $withinRoot
                        ? self::validatedImageExtension($realSrc, $allowedMimes)
                        : null;

                    if ($safeExtension === null) {
                        Factory::getApplication()->enqueueMessage(
                            Text::sprintf('COM_ALFA_MEDIA_ERROR_INVALID_IMAGE', htmlspecialchars(basename($cleanPath), ENT_QUOTES, 'UTF-8')),
                            'error',
                        );
                    } else {
                        $src = $realSrc;

                        $nameForFile = self::getUniqueFilename(
                            name:           $cleanPath,
                            basePath:       $absolutePath,
                            outputFormat:   $safeExtension,
                        );
                    }
                }

                // PREPARE OBJECT FOR INSERT ON MEDIA TABLE
                $insertObject = null;
                if ($isUrl) { // URL HANDLER
                    // The stored path is rendered straight into src/href, so only
                    // real remote image schemes may be persisted. Without this a
                    // javascript:/data:/file: source becomes stored XSS (the
                    // scheme check in MediaController::validateUrl guards only the
                    // AJAX preview endpoint, which API writes never reach).
                    if (!self::isSafeRemoteUrl((string) ($media['source'] ?? ''))) {
                        Factory::getApplication()->enqueueMessage(
                            Text::sprintf('COM_ALFA_MEDIA_ERROR_INVALID_IMAGE', htmlspecialchars((string) ($media['source'] ?? ''), ENT_QUOTES, 'UTF-8')),
                            'error',
                        );
                        $ordering++;
                        continue;
                    }

                    $tileThumbnail();

                    $insertObject = (object) [
                        'item_id' => $itemId,
                        'path' => $media['source'],
                        'thumbnail' => $finalThumbnail,
                        'thumbnail_origin' => $thumbnailOrigin,
                        'alt' => $alt,
                        'ordering' => $ordering,
                        'type' => $media['type'],
                        'origin' => $mediaOrigin,
                    ];
                } else {
                    // Check media source existence
                    $srcExists = !empty($src) && file_exists($src);

                    // If source exists, process media for uploading to database
                    if ($srcExists) {
                        $dest = $absolutePath . '/' . $nameForFile;

                        // Validation gate: a plugin may veto a file before processing.
                        $valid = self::dispatchValidate(
                            source:       $src,
                            origin:       $mediaOrigin,
                            field:        'image',
                            allowedMimes: $allowedMimes,
                        );

                        if ($valid === false) {
                            // Skip this file; the error was already enqueued. An image fetched from an address is
                            // refused in the REST answer too, as every image of the write that is not stored is.
                            if ($fetched !== null) {
                                MediaUrls::refuse(pointer: (string) ($media['pointer'] ?? ''), url: $fetched['url'], reason: 'a plugin of the shop refused it before it was stored');
                            }

                            $ordering++;
                            continue;
                        }

                        // Hand processing to the plugin layer. The main-image event
                        // carries NO format/quality/dimensions; the plugin reads its
                        // own per-context settings. If no plugin handles the image it
                        // is stored AS-IS with an empty dominant colour.
                        $result = self::dispatchProcess(
                            eventName:    'onAlfaMediaBeforeProcess',
                            source:       $src,
                            dest:         $dest,
                            origin:       $mediaOrigin,
                            field:        'image',
                            allowedMimes: $allowedMimes,
                        );

                        // Use the final path the plugin wrote (falls back to the
                        // proposed dest when nothing was processed/rewritten).
                        $dest = $result['dest'];
                        $relativeDest = ltrim(str_replace(JPATH_ROOT . '/', '', $dest), '/');
                        $storeOk = true;

                        if (!$result['processed']) {
                            // No plugin processed the image -> store the original unchanged.
                            try {
                                File::copy($src, $dest);
                            } catch (Throwable $e) {
                                $storeOk = false;
                            }
                        } elseif ($relativeDest === '' || !is_file(JPATH_ROOT . '/' . $relativeDest)) {
                            // A plugin that claims the image and writes no file gets no row: the row
                            // would name a file that is not there, a broken image on the storefront.
                            Factory::getApplication()->enqueueMessage(
                                Text::sprintf('COM_ALFA_MEDIA_ERROR_PROCESSED_NO_FILE', htmlspecialchars($sourceName, ENT_QUOTES, 'UTF-8')),
                                'error',
                            );
                            $storeOk = false;
                        }

                        // An image fetched from an address that could not be stored is refused in the REST answer.
                        if (!$storeOk && $fetched !== null) {
                            MediaUrls::refuse(pointer: (string) ($media['pointer'] ?? ''), url: $fetched['url'], reason: 'it could not be stored');
                        }

                        // CORE concern: the dominant colour is the image-load placeholder
                        // and must always be stored, plugin or not. Compute it from the
                        // FINAL file now that $dest is settled (optimised or copied as-is).
                        $color = $storeOk ? self::dominantColor($dest) : '';

                        // The tile's own thumbnail, now that the image stands.
                        if ($storeOk) {
                            $tileThumbnail();
                        }

                        // A new image with no thumbnail of its own gets one: a drop (its blob URL is
                        // browser-only and unreachable server-side) and an API pick that names none
                        // (every image's thumbnail is real). It is made from the image as staff
                        // gave it: the dropped file, the picked library file, read as an
                        // allowed image from its own bytes above, not from the stored image, which a
                        // plugin may have made smaller, so its detail never depends on that plugin; the
                        // thumbnail plugins still set its format and quality. It is named after the
                        // stored image, in the original's format. On subsequent saves the thumbnail is
                        // the row's own, which the processThumbnail() call at the top of the loop keeps.
                        if ($storeOk && ((str_contains($media['thumbnail'], 'blob:') && $isDrop) || $finalThumbnail === '')) {
                            $guarded = false;
                            $finalThumbnail = self::writeThumbnail(
                                source:     $src,
                                dest:       self::thumbnailDestination(source: pathinfo($relativeDest, PATHINFO_FILENAME) . '.' . $safeExtension, absolutePath: $absolutePath),
                                params:     $params,
                                guarded:    $guarded,
                                sourceName: $isDrop ? $sourceName : '',
                            );
                            $thumbnailOrigin = $finalThumbnail === '' ? null : self::THUMBNAIL_FROM_IMAGE;
                        }

                        if ($storeOk) {
                            $insertObject = (object) [
                                'item_id' => $itemId,
                                'path' => $relativeDest,
                                'thumbnail' => $finalThumbnail,
                                'thumbnail_origin' => $thumbnailOrigin,
                                'color' => $color,
                                'alt' => $alt,
                                // The background job stores each image at the place the request gave it.
                                'ordering' => isset($media['position']) ? (int) $media['position'] : $ordering,
                                'type' => $media['type'],
                                'origin' => $mediaOrigin,
                            ];

                            // An image fetched from an address keeps the address, and its hash so it is not fetched
                            // twice for this record.
                            if ($fetched !== null) {
                                $insertObject->source_url = $fetched['url'];
                                $insertObject->source_url_hash = MediaFetch::urlHash($fetched['url']);
                            }

                            // Notify the plugin layer after a successful processing/insert prep.
                            self::dispatchAfterProcess(
                                source:    $src,
                                dest:      $dest,
                                origin:    $mediaOrigin,
                                field:     'image',
                                color:     $color,
                                processed: $result['processed'],
                            );
                        }
                    }
                }

                if (!empty($insertObject)) {
                    $db->insertObject('#__alfa_media', $insertObject);
                }

                // The fetched file is stored (or refused): its temporary copy goes.
                if ($fetched !== null) {
                    @unlink($fetched['file']);
                }
            }

            // Existing media
            else {
                $row = $stored[(int) $id] ?? null;
                $copied = $row !== null && (int) $row->item_id !== $itemId;

                // A posted id that is not one of the record's own rows (nor, for a copy, the original's) is passed over.
                if ($row === null) {
                    continue;
                }

                $toDelete = isset($media['delete']) && $media['delete'] == 1;
                $isFullDelete = self::deletesFiles();

                if ($toDelete && $copied) {
                    // A copy does not take an image its tile removes; the original keeps its row and its files.
                    continue;
                }

                if ($toDelete) {
                    // The row goes in the caller's transaction. Once that has committed, the plugins hear
                    // onAlfaMediaBeforeDelete with the row, then
                    // its files go when the setting says so. A save rolled back keeps the row and its files, and tells
                    // no plugin. A failure of the delete reaches the caller, whose transaction it may have ended.
                    $removed = $db->setQuery(
                        $db->getQuery(true)
                            ->select($db->quoteName(['id', 'path', 'thumbnail']))
                            ->from($db->quoteName('#__alfa_media'))
                            ->where($db->quoteName('id') . ' = ' . (int) $id),
                    )->loadObject();

                    $db->setQuery(
                        $db->getQuery(true)
                            ->delete($db->quoteName('#__alfa_media'))
                            ->where($db->quoteName('id') . ' = ' . (int) $id),
                    )->execute();

                    if ($removed) {
                        $mediaId = (int) $id;
                        PostCommit::defer(
                            db: $db,
                            label: 'the removal of media #' . $mediaId,
                            work: static function () use ($removed, $mediaId, $absolutePath, $isFullDelete): void {
                                self::dispatchBeforeDelete(rows: [$removed]);

                                if ($isFullDelete) {
                                    self::deleteRemovedFiles(files: [(string) $removed->path, (string) $removed->thumbnail], mediaId: $mediaId, absolutePath: $absolutePath);
                                }
                            },
                        );
                    }
                } elseif ($copied) {
                    $tileThumbnail();

                    // The copy's own row of the original's image: the same file, colour, type and source, with the
                    // tile's alt text, place and thumbnail. The original's row is not touched.
                    $copy = clone $row;
                    unset($copy->id);
                    $copy->item_id = $itemId;
                    $copy->alt = $alt;
                    $copy->ordering = $ordering;
                    $copy->thumbnail = $finalThumbnail;

                    if (!$keepOrigin) {
                        $copy->thumbnail_origin = $finalThumbnail === '' ? null : $thumbnailOrigin;
                    }

                    $source = $media['source'] ?? '';

                    if (($media['type'] ?? '') === 'url'
                        && (str_starts_with($source, 'http://') || str_starts_with($source, 'https://'))) {
                        $copy->path = $source;
                    }

                    $db->insertObject('#__alfa_media', $copy);
                } else {
                    $tileThumbnail();

                    // Update ordering, alt text and thumbnail for existing records.
                    // The stored file path is immutable and is never taken from the
                    // client here; only an external URL may be re-pointed.
                    $obj = (object) [
                        'id' => (int) $id,
                        'alt' => $alt,
                        'ordering' => $ordering,
                        'thumbnail' => $finalThumbnail,
                    ];

                    // The origin follows the thumbnail; a tile left as it was keeps its own (a row written before
                    // thumbnail origins were recorded keeps NULL).
                    if (!$keepOrigin) {
                        $obj->thumbnail_origin = $finalThumbnail === '' ? null : $thumbnailOrigin;
                    }

                    // Allow re-pointing a type=url record to another http/https URL
                    // only, never a local filesystem path.
                    $source = $media['source'] ?? '';
                    if (($media['type'] ?? '') === 'url'
                        && (str_starts_with($source, 'http://') || str_starts_with($source, 'https://'))) {
                        $obj->path = $source;
                    }

                    $db->updateObject('#__alfa_media', $obj, 'id', true);
                }
            }
            $ordering++;
        }

        MediaUrls::queue(origin: $mediaOrigin, recordId: $itemId, images: $queued);

        return true;
    }

    /**
     * Delete the files of a media row removed by a save, once the save has committed: the main image and the
     * thumbnail, but only files that actually resolve inside the media folder (a tampered path column can never lead a
     * delete outside it) and never a file another row names.
     *
     * @param string[] $files The removed row's path and thumbnail.
     * @param int $mediaId The removed row.
     * @param string $absolutePath Absolute filesystem path to the media save directory.
     *
     * @since  2.2.1
     */
    private static function deleteRemovedFiles(array $files, int $mediaId, string $absolutePath): void
    {
        $mediaRoot = realpath($absolutePath);
        $namedElsewhere = self::filesNamedByOtherRows(files: $files, exceptIds: [$mediaId]);

        foreach ($files as $path) {
            if ($path === '' || \in_array(ltrim($path, '/'), $namedElsewhere, true)) {
                continue;
            }

            $real = realpath(JPATH_ROOT . '/' . ltrim($path, '/'));

            if ($real !== false
                && $mediaRoot !== false
                && str_starts_with($real, $mediaRoot . \DIRECTORY_SEPARATOR)) {
                File::delete($real);
            }
        }
    }

    /**
     * Processes and saves a thumbnail image.
     *
     * Returns an empty string if the thumbnail is missing or matches the default placeholder; returns the row's own
     * stored thumbnail when the tile still shows it (an existing row re-saved as it was: its stored thumbnail, or its
     * path where it stores none or stores its path), so a re-save writes no file; otherwise makes a new thumbnail of
     * the given image at the configured box. A file that merely lies inside the save folder is NOT kept as it is:
     * it may be another row's image, and a new row then gets its own copy, never another row's file. A source
     * that is not an image file of the media folders (isThumbnailSource()) is refused with a message and gives none.
     *
     * @param string $rawThumbnail Raw (relative) thumbnail path, possibly URL-encoded and with a fragment.
     * @param string $defaultThumbPath Path of the default placeholder thumbnail to compare against.
     * @param string $absolutePath Absolute filesystem path to the media save directory.
     * @param object $params Component parameters object.
     * @param object|null $stored The row's stored path and thumbnail when it already exists; null for a new row.
     *
     * @return string Relative path of the thumbnail, or empty string if none.
     * @since  1.0.0
     */
    private static function processThumbnail(string $rawThumbnail, string $defaultThumbPath, string $absolutePath, object $params, ?object $stored = null): string
    {
        // Strip URL fragments (e.g., cache busters), decode what the media field encoded (a space is %20) and
        // normalize leading slashes.
        $cleanThumb = self::thumbnailSource(rawThumbnail: $rawThumbnail);
        $cleanDefault = ltrim($defaultThumbPath, '/');

        // Save empty string when no thumbnail is set or user selected the default placeholder
        if (empty($cleanThumb) || $cleanThumb === $cleanDefault) {
            return '';
        }

        // The row's own thumbnail, unchanged: kept as stored, with no file written.
        if ($stored !== null && self::keepsStoredThumbnail(cleanThumb: $cleanThumb, stored: $stored)) {
            return (string) $stored->thumbnail;
        }

        // The source is a client-supplied relative path: only an image file of the media folders may be one
        // (isThumbnailSource()). The forms and the API refuse such a save before it writes (thumbnailRefusals()); a
        // caller of saveMedia() that did not ask is told here, and nothing is read or copied.
        $sourcePath = JPATH_ROOT . '/' . $cleanThumb;

        if (!self::isThumbnailSource(file: $sourcePath)) {
            Factory::getApplication()->enqueueMessage(
                Text::sprintf('COM_ALFA_MEDIA_ERROR_THUMBNAIL_SOURCE', htmlspecialchars($cleanThumb, ENT_QUOTES, 'UTF-8')),
                'error',
            );

            return '';
        }

        return self::makeThumbnail(source: $sourcePath, dest: self::thumbnailDestination(source: $cleanThumb, absolutePath: $absolutePath), params: $params);
    }

    /**
     * A thumbnail as the tile or the API sends it, read as a site-relative file: its fragment (a cache buster, the media
     * field's joomlaImage part) dropped, what the media field encoded decoded (a space arrives as %20), no leading
     * slash.
     *
     * @param string $rawThumbnail The thumbnail as sent.
     *
     * @return string Site-relative file, or '' for none.
     *
     * @since  2.2.0
     */
    private static function thumbnailSource(string $rawThumbnail): string
    {
        return ltrim(rawurldecode((string) strtok($rawThumbnail, '#')), '/');
    }

    /**
     * Whether a tile still shows the row's own stored thumbnail (an existing row re-saved as it was): its stored
     * thumbnail, or its path where it stores none or stores its path. Such a tile writes no file and keeps its origin.
     *
     * @param string $cleanThumb The tile's thumbnail, read by {@see self::thumbnailSource()}.
     * @param object $stored The row's stored path and thumbnail.
     *
     * @since  2.2.0
     */
    private static function keepsStoredThumbnail(string $cleanThumb, object $stored): bool
    {
        $ownThumbnail = ltrim((string) $stored->thumbnail, '/');
        $ownPath = ltrim((string) $stored->path, '/');

        return $cleanThumb === $ownThumbnail || ($cleanThumb === $ownPath && ($ownThumbnail === '' || $ownThumbnail === $ownPath));
    }

    /**
     * Where a new thumbnail of an image is written (saveMedia's and the Recreate thumbnails job's one naming): in
     * the save folder, `<the image's name>-thumb` with the image's extension, at a name whose stem no file on disk has in
     * any extension and no media row names, so a plugin writing another format can never overwrite another file.
     *
     * @param string $source The image, site-relative.
     * @param string $absolutePath Absolute path of the save folder.
     *
     * @return string Absolute path proposed for the thumbnail.
     *
     * @since  2.2.0
     */
    public static function thumbnailDestination(string $source, string $absolutePath): string
    {
        return rtrim($absolutePath, '/') . '/' . self::getUniqueFilename(
            name:           pathinfo($source, PATHINFO_FILENAME),
            basePath:       $absolutePath,
            outputFormat:   pathinfo($source, PATHINFO_EXTENSION) ?: 'jpg',
            suffix:         '-thumb',
        );
    }

    /**
     * Write a thumbnail of an image at the configured box (the one writer, for a saved tile and for the Recreate
     * thumbnails job): the plugin layer first (onAlfaMediaThumbnail, which owns the format and the quality), else the
     * always-on baseline resize, else, only when GD cannot resize, a plain copy. An existing file at the destination is
     * overwritten. Only a source isThumbnailSource() accepts is used: any other file is not handed to a plugin,
     * resized or copied, and none is written, so the plain copy is only ever of an image GD cannot read (an AVIF on a
     * GD without AVIF).
     *
     * THE BOX RULE IS CORE'S: a thumbnail is never larger than its image's pixels nor
     * than the box. A plugin's thumbnail is measured once it is written; one that breaks the rule is written again from
     * the image by the baseline resize, in the plugin's own format at the path it chose (else in the image's format at
     * the proposed path, the plugin's file removed) and $guarded is set; the media log's line of the thumbnail says so.
     * The baseline never enlarges an image.
     *
     * @param string $source Absolute path of the image.
     * @param string $dest Absolute path proposed for the thumbnail.
     * @param object|null $params Component parameters; null to read them.
     * @param bool $guarded Set to true when a plugin's thumbnail broke the box rule and was written again.
     *
     * @return string Relative path of the file written (a plugin may change its extension), or '' when none was.
     *
     * @since  2.2.0
     */
    public static function makeThumbnail(string $source, string $dest, ?object $params = null, bool &$guarded = false): string
    {
        $guarded = false;

        if (!self::isThumbnailSource(file: $source)) {
            return '';
        }

        return self::writeThumbnail(source: $source, dest: $dest, params: $params, guarded: $guarded);
    }

    /**
     * The writer behind makeThumbnail(): the same plugin event, box rule and baseline, for a source already held
     * to its rule. makeThumbnail() asks isThumbnailSource() first; saveMedia() hands it a new image's original as staff
     * gave it (a drop's uploaded file, which lies outside the media folders, once validatedImageExtension() has read it
     * from its own bytes as an allowed image), so the thumbnail's detail never depends on what a plugin did to the stored
     * image. Every thumbnail it writes, or fails to, is one DEBUG line of the media log (com_alfa.media,
     * com_alfa_media.php): the source and its size, the box, the result and its size, and how it was written.
     *
     * @param string $source Absolute path of the image.
     * @param string $dest Absolute path proposed for the thumbnail, its extension the format of the image.
     * @param object|null $params Component parameters; null to read them.
     * @param bool $guarded Set to true when a plugin's thumbnail broke the box rule and was written again.
     * @param string $sourceName The image's name as staff gave it, for the media log, when the source is an upload.
     *
     * @return string Relative path of the file written (a plugin may change its extension), or '' when none was.
     *
     * @since  3.0.0
     */
    private static function writeThumbnail(string $source, string $dest, ?object $params, bool &$guarded, string $sourceName = ''): string
    {
        $guarded = false;

        // Thumbnail SIZE is a component concern (a thumbnail must never be the
        // full image). FORMAT/QUALITY are plugin concerns, applied only when a
        // plugin handles the event; otherwise the always-on baseline resize runs.
        [$thumbnailWidth, $thumbnailHeight] = self::thumbnailBox(params: $params);
        $params ??= ComponentHelper::getParams('com_alfa');
        $allowedMimes = self::resolveAllowedMimes($params->get('media_mime'));

        // An image too large for the memory this process has left is never decoded, by a plugin or by GD: a fatal
        // error there would end the whole save. Staff are told why, and the image keeps no thumbnail.
        $decode = self::decodeCheck(file: $source, boxWidth: $thumbnailWidth, boxHeight: $thumbnailHeight);

        if (!$decode['fits']) {
            $name = $sourceName !== '' ? $sourceName : basename($source);
            $needMb = (int) ceil($decode['need'] / 1048576);
            $roomMb = (int) floor(max(0, (int) $decode['room']) / 1048576);

            try {
                Factory::getApplication()->enqueueMessage(
                    Text::sprintf('COM_ALFA_MEDIA_ERROR_THUMBNAIL_MEMORY', htmlspecialchars($name, ENT_QUOTES, 'UTF-8'), $decode['width'], $decode['height'], $needMb, $roomMb),
                    'warning',
                );
            } catch (Throwable) {
                // No application to tell (a command line run): the media log says it below.
            }

            Log::add(
                'Thumbnail: source ' . ($sourceName !== '' ? $sourceName . ' (' . $source . ')' : ltrim(str_replace(JPATH_ROOT . '/', '', $source), '/'))
                . ' ' . $decode['width'] . ' x ' . $decode['height'] . ', box ' . $thumbnailWidth . ' x ' . $thumbnailHeight
                . ', result none: about ' . $needMb . ' MB needed to decode it and draw its thumbnail, ' . $roomMb . ' MB left under memory_limit.',
                Log::DEBUG,
                'com_alfa.media',
            );

            return '';
        }

        // Hand thumbnail processing to the plugin layer, carrying the component's
        // thumbnail dimensions as the target size. The plugin owns FORMAT/QUALITY.
        $result = self::dispatchProcess(
            eventName:    'onAlfaMediaThumbnail',
            source:       $source,
            dest:         $dest,
            origin:       'thumbnail',
            field:        'thumbnail',
            maxWidth:     $thumbnailWidth,
            maxHeight:    $thumbnailHeight,
            allowedMimes: $allowedMimes,
        );

        if ($result['processed']) {
            // Plugin resized/converted it; use the path it actually wrote, and only a file that is there: a
            // plugin that claims the thumbnail and writes nothing leaves no thumbnail, never a name of no file.
            $written = ltrim(str_replace(JPATH_ROOT . '/', '', $result['dest']), '/');

            if ($written === '' || !is_file(JPATH_ROOT . '/' . $written)) {
                $final = '';
                $how = 'none: a media plugin claimed it and wrote no file';
            } elseif (!self::breaksThumbnailRule(source: $source, thumbnail: JPATH_ROOT . '/' . $written, boxWidth: $thumbnailWidth, boxHeight: $thumbnailHeight)) {
                $final = $written;
                $how = 'by a media plugin';
            } else {
                // The box rule holds whatever the plugin did: a thumbnail larger than its image or the box is
                // written again from the image.
                $guarded = true;
                $how = 'by a media plugin at ' . self::sizeText(file: JPATH_ROOT . '/' . $written) . ', larger than its image or the box, so written again by the box rule';
                $final = self::rewriteThumbnail(source: $source, written: $written, dest: $dest, boxWidth: $thumbnailWidth, boxHeight: $thumbnailHeight);
            }
        } elseif (self::resizeThumbnail($source, $dest, $thumbnailWidth, $thumbnailHeight)) {
            // No plugin -> always-on baseline resize so the thumbnail is never the full image.
            $final = ltrim(str_replace(JPATH_ROOT . '/', '', $dest), '/');
            $how = 'by the baseline resize';
        } else {
            // A plain copy only if GD cannot resize it.
            try {
                File::copy($source, $dest);
                $final = ltrim(str_replace(JPATH_ROOT . '/', '', $dest), '/');
                $how = 'copied as it is: GD cannot resize this image';
            } catch (Throwable $e) {
                $final = '';
                $how = 'none: GD cannot resize this image and the copy failed';
            }
        }

        // One diagnostic line a thumbnail, so a thumbnail reported blurred can be read back from the media log.
        Log::add(
            'Thumbnail: source ' . ($sourceName !== '' ? $sourceName . ' (' . $source . ')' : ltrim(str_replace(JPATH_ROOT . '/', '', $source), '/'))
            . ' ' . self::sizeText(file: $source) . ', box ' . $thumbnailWidth . ' x ' . $thumbnailHeight
            . ', result ' . ($final === '' ? 'none' : $final . ' ' . self::sizeText(file: JPATH_ROOT . '/' . $final)) . ', ' . $how . '.',
            Log::DEBUG,
            'com_alfa.media',
        );

        return $final;
    }

    /**
     * An image file's size and type for the media log: "1600 x 1200 image/jpeg", or "(size not readable)".
     *
     * @param string $file Absolute path of the file.
     *
     * @since  3.0.0
     */
    private static function sizeText(string $file): string
    {
        $info = @getimagesize($file);

        return $info === false ? '(size not readable)' : $info[0] . ' x ' . $info[1] . ' ' . $info['mime'];
    }

    /**
     * The size of an image's thumbnail in a box (the one rule the writer, the box guard and the Recreate
     * thumbnails job share): the image scaled to fit inside the box, its aspect kept, never enlarged.
     *
     * @param int $width The image's width in pixels.
     * @param int $height The image's height in pixels.
     * @param int $boxWidth The box's width.
     * @param int $boxHeight The box's height.
     *
     * @return array{0: int, 1: int} Width, height.
     *
     * @since  3.0.0
     */
    public static function thumbnailSize(int $width, int $height, int $boxWidth, int $boxHeight): array
    {
        $width = max(1, $width);
        $height = max(1, $height);
        $scale = min(max(1, $boxWidth) / $width, max(1, $boxHeight) / $height, 1);

        return [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
    }

    /**
     * The memory one thumbnail of an image takes, in bytes: a quarter more than GD's measured peak for its type (its
     * pixels at DECODE_BYTES_PER_PIXEL, the thumbnail's own canvas at 4 bytes a pixel, the image fitted in the box and
     * never enlarged, and DECODE_FIXED).
     *
     * @param int $width The image's width.
     * @param int $height The image's height.
     * @param int $type Its IMAGETYPE_*.
     * @param int $boxWidth The box's width.
     * @param int $boxHeight The box's height.
     *
     * @since  3.0.0
     */
    public static function decodeNeed(int $width, int $height, int $type, int $boxWidth, int $boxHeight): int
    {
        $rate = self::DECODE_BYTES_PER_PIXEL[$type] ?? self::DECODE_BYTES_PER_PIXEL[IMAGETYPE_PNG];
        [$canvasWidth, $canvasHeight] = self::thumbnailSize(width: $width, height: $height, boxWidth: $boxWidth, boxHeight: $boxHeight);

        return (int) ceil(self::DECODE_SAFETY * ($rate * max(1, $width) * max(1, $height) + $canvasWidth * $canvasHeight * 4 + self::DECODE_FIXED));
    }

    /**
     * Whether making an image's thumbnail fits the memory this process has left: its size and type as Joomla's image
     * helper reads them from the file's header, nothing decoded (Image::getImageFileProperties()), decodeNeed() for
     * them, against memory_limit (read by CmsMediaHelper::toBytes(), Joomla's media helper) less the process's real
     * usage. An image whose size cannot be read, and a process with no memory limit, are not refused here (the writer
     * falls back as it does for any image it cannot resize).
     *
     * @param string $file Absolute path of the image.
     * @param int|null $boxWidth The box's width; null for the site's.
     * @param int|null $boxHeight The box's height; null for the site's.
     *
     * @return array{fits: bool, need: int, room: int|null, width: int, height: int} Whether it fits, the bytes it needs,
     *                                                                               the bytes left (null with no limit)
     *                                                                               and the image's size.
     *
     * @since  3.0.0
     */
    public static function decodeCheck(string $file, ?int $boxWidth = null, ?int $boxHeight = null): array
    {
        try {
            $image = Image::getImageFileProperties($file);
        } catch (Throwable) {
            return ['fits' => true, 'need' => 0, 'room' => null, 'width' => 0, 'height' => 0];
        }

        if ($boxWidth === null || $boxHeight === null) {
            [$boxWidth, $boxHeight] = self::thumbnailBox();
        }

        $width = (int) $image->width;
        $height = (int) $image->height;
        $need = self::decodeNeed(width: $width, height: $height, type: (int) $image->type, boxWidth: $boxWidth, boxHeight: $boxHeight);
        $limit = trim((string) \ini_get('memory_limit'));
        $bytes = $limit === '' || $limit === '-1' ? 0 : (int) (new CmsMediaHelper())->toBytes($limit);

        if ($bytes <= 0) {
            return ['fits' => true, 'need' => $need, 'room' => null, 'width' => $width, 'height' => $height];
        }

        $room = $bytes - memory_get_usage(true);

        return ['fits' => $need <= $room, 'need' => $need, 'room' => $room, 'width' => $width, 'height' => $height];
    }

    /**
     * Whether a written thumbnail breaks the box rule: wider or taller than the box, or than its image. An image
     * whose size cannot be read is held to the box alone; a thumbnail whose size cannot be read is left to its plugin.
     *
     * @param string $source Absolute path of the image.
     * @param string $thumbnail Absolute path of the thumbnail.
     * @param int $boxWidth The box's width.
     * @param int $boxHeight The box's height.
     *
     * @since  3.0.0
     */
    private static function breaksThumbnailRule(string $source, string $thumbnail, int $boxWidth, int $boxHeight): bool
    {
        $made = @getimagesize($thumbnail);

        if ($made === false) {
            return false;
        }

        $image = @getimagesize($source);

        return $made[0] > $boxWidth || $made[1] > $boxHeight
            || ($image !== false && ($made[0] > $image[0] || $made[1] > $image[1]));
    }

    /**
     * Write again a plugin's thumbnail that broke the box rule: the baseline resize of the image, in the format
     * the plugin wrote, at its path; when GD cannot write that format, in the image's own format at the proposed path,
     * the plugin's file removed. Nothing within the rule written: no thumbnail, never an enlarged one.
     *
     * @param string $source Absolute path of the image.
     * @param string $written The plugin's thumbnail, site-relative.
     * @param string $dest Absolute path proposed for the thumbnail.
     * @param int $boxWidth The box's width.
     * @param int $boxHeight The box's height.
     *
     * @return string Relative path of the thumbnail, or '' when none could be written.
     *
     * @since  3.0.0
     */
    private static function rewriteThumbnail(string $source, string $written, string $dest, int $boxWidth, int $boxHeight): string
    {
        $writtenPath = JPATH_ROOT . '/' . $written;
        $before = @getimagesize($writtenPath);
        $format = $before === false ? '' : (string) $before['mime'];
        $final = '';

        if ($format !== '' && self::resizeThumbnail(src: $source, dest: $writtenPath, maxW: $boxWidth, maxH: $boxHeight, outputMime: $format)) {
            $final = $written;
        } elseif (self::resizeThumbnail(src: $source, dest: $dest, maxW: $boxWidth, maxH: $boxHeight)) {
            $final = ltrim(str_replace(JPATH_ROOT . '/', '', $dest), '/');
        }

        if ($final !== $written && is_file($writtenPath)) {
            try {
                File::delete($writtenPath);
            } catch (Throwable) {
                // Left behind, it is a file no row names: Tools > Media lists it.
            }
        }

        return $final;
    }

    /**
     * Whether a file may be the source of a thumbnail: the one rule the administrator saves, the API and the
     * Recreate thumbnails job share. makeThumbnail() applies it before anything is handed to a plugin, resized or
     * copied; thumbnailRefusals() asks it before a save writes anything, and processThumbnail() and ThumbnailRecreation
     * ask it to say why no thumbnail was made.
     *
     * The file must (a) lie inside one of the media folders (mediaRoots(), the folders the media picker is held to as
     * well) and (b) be an image of its own extension (isImageOfItsExtension()). Before, any file the site could read
     * inside its root (a backup, a log, the configuration file) could be named as a thumbnail and was copied, its
     * extension kept, into the save folder.
     *
     * @param string $file Absolute path of the file.
     *
     * @since  2.2.1
     */
    public static function isThumbnailSource(string $file): bool
    {
        $real = realpath($file);

        if ($real === false || !is_file($real)) {
            return false;
        }

        foreach (self::mediaRoots() as $root) {
            if (str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                return self::isImageOfItsExtension(file: $file);
            }
        }

        return false;
    }

    /**
     * Whether a file is an image of its own extension: it carries one of the media manager's image extensions
     * (com_media's Legal Image Extensions), under its own name and the file it leads to alike, and the type
     * getimagesize() reads from its header agrees with that extension.
     *
     * @param string $file Absolute path of the file.
     *
     * @since  2.2.1
     */
    private static function isImageOfItsExtension(string $file): bool
    {
        $real = realpath($file);

        if ($real === false || !is_file($real)) {
            return false;
        }

        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $allowed = array_map(
            static fn (string $one): string => strtolower(trim($one)),
            explode(',', (string) ComponentHelper::getParams('com_media')->get('image_extensions', self::MEDIA_IMAGE_EXTENSIONS)),
        );

        if ($extension === '' || !\in_array($extension, $allowed, true) || strtolower(pathinfo($real, PATHINFO_EXTENSION)) !== $extension) {
            return false;
        }

        $info = @getimagesize($real);
        $type = $info === false ? null : (self::MIME_EXTENSION_MAP[strtolower($info['mime'])] ?? null);

        return $type !== null && ($type === $extension || ($type === 'jpg' && $extension === 'jpeg'));
    }

    /**
     * The media folders, as real absolute paths: the one definition the media picker's containment and a
     * thumbnail's source share. Joomla's com_media names two (file_path and image_path, configured separately and not
     * interchangeable), and the component adds its own save folder, where the images it stores are. A folder that
     * does not exist is left out, and so is one that is the site root itself or holds it (an empty setting, a link to a
     * parent, the filesystem root).
     *
     * @return string[]
     *
     * @since  2.2.1
     */
    private static function mediaRoots(): array
    {
        $mediaParams = ComponentHelper::getParams('com_media');
        $folders = [
            $mediaParams->get('file_path', 'images'),
            $mediaParams->get('image_path', 'images'),
            ComponentHelper::getParams('com_alfa')->get('media_save_location', '/images/commerce'),
        ];
        $siteRoot = realpath(JPATH_ROOT);
        $roots = [];

        foreach ($folders as $folder) {
            $folder = trim((string) $folder, '/');
            $real = $folder === '' ? false : realpath(JPATH_ROOT . '/' . $folder);

            // A folder that is the site root or holds it is never a root; the filesystem root itself ends with its
            // separator, so the separator is trimmed before it is added.
            $holdsSite = $siteRoot !== false && $real !== false
                && ($real === $siteRoot || str_starts_with($siteRoot, rtrim($real, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR));

            if ($real !== false && $siteRoot !== false && is_dir($real) && !$holdsSite) {
                $roots[$real] = $real;
            }
        }

        return array_values($roots);
    }

    /**
     * The thumbnails of a gallery post the thumbnail rule refuses: one message for each tile whose thumbnail
     * would be made from a file isThumbnailSource() does not accept, read as saveMedia() would read it (a drop's blob,
     * no thumbnail, the placeholder and a tile left showing its own stored thumbnail make none; a tile marked for
     * deletion makes none). The administrator saves and the API ask it before they write anything and refuse the whole
     * save when it names one, so a refused thumbnail never clears or replaces what a row stores.
     *
     * @param array $mediaData The gallery as posted (jform[media]: tiles keyed by row id, or "new-..." for a new one).
     *
     * @return string[] The refusal messages; none when every thumbnail may be made.
     *
     * @since  2.2.1
     */
    public static function thumbnailRefusals(array $mediaData): array
    {
        $default = ltrim(
            trim((string) ComponentHelper::getParams('com_alfa')->get('media_url_thumbnail', 'media/com_alfa/images/placeholders/url.webp')),
            '/',
        );
        $tiles = [];

        foreach ($mediaData as $id => $media) {
            $media = (array) $media;
            $raw = (string) ($media['thumbnail'] ?? '');
            $clean = self::thumbnailSource(rawThumbnail: $raw);

            if (str_contains($raw, 'blob:') || $clean === '' || $clean === $default || (int) ($media['delete'] ?? 0) === 1) {
                continue;
            }

            $tiles[] = [str_contains((string) $id, 'new-') ? 0 : (int) $id, $clean];
        }

        $existing = array_values(array_filter(array_column($tiles, 0), static fn (int $id): bool => $id > 0));
        $stored = [];

        if ($existing !== []) {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $stored = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['id', 'path', 'thumbnail']))
                    ->from($db->quoteName('#__alfa_media'))
                    ->whereIn($db->quoteName('id'), $existing),
            )->loadObjectList('id') ?: [];
        }

        $refusals = [];

        foreach ($tiles as [$id, $clean]) {
            if (isset($stored[$id]) && self::keepsStoredThumbnail(cleanThumb: $clean, stored: $stored[$id])) {
                continue;
            }

            if (!self::isThumbnailSource(file: JPATH_ROOT . '/' . $clean)) {
                $refusals[] = Text::sprintf('COM_ALFA_MEDIA_ERROR_THUMBNAIL_SOURCE', htmlspecialchars($clean, ENT_QUOTES, 'UTF-8'));
            }
        }

        return array_values(array_unique($refusals));
    }

    /**
     * The files a thumbnail copy may have left that are not images, for the update to list: every file of the
     * save folder that is not an image of its own extension, and every file a media row names as its thumbnail that is
     * not one, each with the rows that name it as their image or their thumbnail. Such a copy can stand in the save
     * folder from before the thumbnail rule (isThumbnailSource()) held. Nothing is changed or deleted: staff remove
     * them by hand. The save folder's index.html and its hidden files (a .htaccess) are never such a copy and are not
     * listed.
     *
     * @return array<string, int[]> Site-relative file => the ids of the media rows that name it.
     *
     * @since  2.2.1
     */
    public static function nonImageFiles(): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $files = [];

        foreach (glob(self::getUploadRoot() . '/*') ?: [] as $file) {
            $name = basename($file);

            if (is_file($file) && $name !== 'index.html' && !str_starts_with($name, '.') && !self::isImageOfItsExtension(file: $file)) {
                $files[ltrim(str_replace(JPATH_ROOT . '/', '', $file), '/')] = true;
            }
        }

        $named = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('thumbnail'))
                ->from($db->quoteName('#__alfa_media'))
                ->where($db->quoteName('type') . ' != ' . $db->quote('url'))
                ->where($db->quoteName('thumbnail') . ' IS NOT NULL')
                ->where($db->quoteName('thumbnail') . ' != ' . $db->quote('')),
        )->loadColumn() ?: [];

        foreach (array_unique($named) as $thumbnail) {
            $relative = ltrim((string) $thumbnail, '/');

            if (!str_contains($relative, '://') && is_file(JPATH_ROOT . '/' . $relative) && !self::isImageOfItsExtension(file: JPATH_ROOT . '/' . $relative)) {
                $files[$relative] = true;
            }
        }

        $listed = [];

        foreach (array_keys($files) as $relative) {
            $slashed = '/' . $relative;
            $listed[$relative] = array_map('intval', $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__alfa_media'))
                    ->where('(' . $db->quoteName('path') . ' IN (:a1, :b1) OR ' . $db->quoteName('thumbnail') . ' IN (:a2, :b2))')
                    ->bind(':a1', $relative)
                    ->bind(':b1', $slashed)
                    ->bind(':a2', $relative)
                    ->bind(':b2', $slashed)
                    ->order($db->quoteName('id')),
            )->loadColumn() ?: []);
        }

        ksort($listed);

        return $listed;
    }

    /**
     * The thumbnail box, width and height: the site's stored values, else 500 x 500. A stored side outside the
     * range the Options fields accept is read as the nearest end of it, THUMBNAIL_BOX_MIN to THUMBNAIL_BOX_MAX;
     * a side stored as no number is one the site does not store.
     *
     * @param object|null $params Component parameters; null to read them.
     *
     * @return array{0: int, 1: int} Width, height.
     *
     * @since  2.2.0
     */
    public static function thumbnailBox(?object $params = null): array
    {
        $params ??= ComponentHelper::getParams('com_alfa');
        $side = static fn (mixed $stored): int => is_numeric($stored)
            ? max(self::THUMBNAIL_BOX_MIN, min(self::THUMBNAIL_BOX_MAX, (int) $stored))
            : self::THUMBNAIL_BOX;

        return [
            $side($params->get('media_thumbnail_width', self::THUMBNAIL_BOX)),
            $side($params->get('media_thumbnail_height', self::THUMBNAIL_BOX)),
        ];
    }

    /**
     * An image description as a row holds it: at most {@see self::ALT_MAX_LENGTH} characters. A longer one is
     * shortened, and the editor is told once per save, in plain words, instead of the save failing on the column.
     * The form's own input stops at the same length, and the API refuses a longer one.
     *
     * @param string $alt The description as sent.
     *
     * @return string The description as stored.
     *
     * @since  2.2.0
     */
    private static function cappedAlt(string $alt): string
    {
        if (StringHelper::strlen($alt) <= self::ALT_MAX_LENGTH) {
            return $alt;
        }

        static $told = false;

        if (!$told) {
            $told = true;

            try {
                Factory::getApplication()->enqueueMessage(Text::sprintf('COM_ALFA_MEDIA_ALT_TOO_LONG', self::ALT_MAX_LENGTH), 'warning');
            } catch (Throwable) {
                // No application to tell (a CLI caller): the description is shortened all the same.
            }
        }

        return StringHelper::substr($alt, 0, self::ALT_MAX_LENGTH);
    }

    /**
     * Generates a unique filename to prevent overwriting existing files.
     *
     * UNIQUE BY STEM: a media plugin may write another format than the one proposed (the Media Optimizer set to
     * WebP turns photo.jpg into photo.webp), so a name is free only when no file on disk has its stem in any extension
     * and no media row names a file of that stem (a row whose file is gone keeps its name); otherwise a second upload of
     * one name would overwrite the first item's image.
     *
     * THE NAME FITS WHERE IT IS KEPT: the stem is cut so the file name stays within a file name's bytes and the
     * folder, a slash and the file name within the path the media table keeps ({@see self::PATH_LENGTH}), with room for
     * the longest extension a plugin may write. A folder too long to leave room for any name is refused.
     *
     * @param string $name Original or alias based filename (e.g., 'photo.jpg')
     * @param string $basePath The directory path to check for conflicts.
     * @param string $outputFormat The target file extension (e.g., 'webp').
     * @param string $suffix Optional suffix appended to the name (e.g., 'thumb').
     *
     * @return string The unique filename with extension.
     *
     * @throws RuntimeException When the folder leaves no room for a file name in the path the shop keeps.
     *
     * @since  1.0.0
     */
    private static function getUniqueFilename(
        string $name,
        string $basePath,
        string $outputFormat,
        string $suffix = '',
    ): string {
        $name = OutputFilter::stringURLSafe(pathinfo($name, PATHINFO_FILENAME));

        // The suffix ends the name whole ('thumb' -> 'my-article-thumb'), however long the name is cut.
        $tail = OutputFilter::stringURLSafe($suffix);
        $tail = $tail !== '' ? '-' . $tail : '';

        // The first stem no file and no row has; the counter goes on the stem, before the extension (photo-2026.jpg,
        // then photo-2026-2.jpg). The stem leaves room for the longest extension an image of it can be written with (a
        // plugin may write photo.webp for photo.jpg), so the whole file name stays within a file name's bytes.
        $longestExtension = max(\strlen($outputFormat), ...array_map('strlen', array_values(self::MIME_EXTENSION_MAP)));
        $folder = self::relativeFolder(basePath: $basePath);
        $stemRoom = min(self::FILE_NAME_BYTES, self::PATH_LENGTH - mb_strlen($folder, 'UTF-8') - 1) - 1 - $longestExtension;

        if ($stemRoom < 1) {
            throw new RuntimeException(Text::sprintf('COM_ALFA_MEDIA_ERROR_FOLDER_TOO_LONG', '/' . $folder, self::PATH_LENGTH));
        }

        // The stem is in Latin letters (stringURLSafe), so its bytes are its characters.
        $stem = FreeName::after(
            name: $name,
            taken: static fn (string $candidate): bool => self::stemTaken(basePath: $basePath, stem: $candidate),
            limit: $stemRoom,
            inBytes: true,
            tail: $tail,
        );

        return $stem . '.' . $outputFormat;
    }

    /**
     * Whether a stem is taken in a folder: a file of that stem in any extension (or none), or a media row naming one as
     * its path or its thumbnail, stored with or without a leading slash.
     *
     * @param string $basePath Absolute path of the folder.
     * @param string $stem The name without its extension.
     *
     * @since  2.2.0
     */
    private static function stemTaken(string $basePath, string $stem): bool
    {
        $folder = rtrim($basePath, '/');
        $pattern = preg_replace('/[\\[\\]*?{}]/', '\\\\$0', $folder . '/' . $stem) . '.*';

        if (file_exists($folder . '/' . $stem) || (glob($pattern, GLOB_NOSORT) ?: []) !== []) {
            return true;
        }

        $relative = self::relativeFolder(basePath: $basePath);
        $db = Factory::getContainer()->get('DatabaseDriver');
        $likes = [];

        foreach ([$relative . '/' . $stem, '/' . $relative . '/' . $stem] as $file) {
            $like = $db->quote($db->escape($file, true) . '.%', false);
            $likes[] = $db->quoteName('path') . ' LIKE ' . $like;
            $likes[] = $db->quoteName('thumbnail') . ' LIKE ' . $like;
        }

        return (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__alfa_media'))
                ->where('(' . implode(' OR ', $likes) . ')'),
        )->loadResult() > 0;
    }

    /**
     * A folder as the media table keeps it in a path: from the site's root, without a leading or a trailing slash
     * (images/commerce).
     *
     * @param string $basePath Absolute path of the folder.
     *
     * @since  3.0.0
     */
    private static function relativeFolder(string $basePath): string
    {
        $folder = rtrim($basePath, '/');

        return ltrim(str_starts_with($folder, JPATH_ROOT . '/') ? substr($folder, \strlen(JPATH_ROOT) + 1) : $folder, '/');
    }

    /**
     * Refuse an image address longer than the shop keeps ({@see self::PATH_LENGTH}): by its pointer when a REST API
     * request gave it (MediaUrls::refuse(), answered with the record saved), else in a message on the screen. The
     * address is shown by its first 100 characters.
     *
     * @param string $pointer The address's place in the request, '' for a form.
     * @param string $url The address.
     *
     * @since  3.0.0
     */
    public static function refuseLongAddress(string $pointer, string $url): void
    {
        $shown = mb_strlen($url, 'UTF-8') > 100 ? mb_substr($url, 0, 100, 'UTF-8') . '...' : $url;

        if ($pointer !== '') {
            MediaUrls::refuse(pointer: $pointer, url: $shown, reason: 'the address is longer than the ' . self::PATH_LENGTH . ' characters the shop keeps for an image');

            return;
        }

        Factory::getApplication()->enqueueMessage(
            Text::sprintf('COM_ALFA_MEDIA_ERROR_ADDRESS_TOO_LONG', htmlspecialchars($shown, ENT_QUOTES, 'UTF-8'), self::PATH_LENGTH),
            'error',
        );
    }

    /**
     * Get media data for items, optionally with placeholder fallback
     *
     * @param string $origin Media origin identifier
     * @param int|array|null $itemIDs Single ID or array of IDs
     * @param bool $usePlaceHolder Whether an item with no media gets the placeholder picture.
     *
     * @return list<object>|array<int, list<object>> A single ID: its media objects. Several IDs: item id => its media objects.
     *
     * @since  1.0.0
     */
    public static function getMediaData(string $origin, int|array|null $itemIDs, $usePlaceHolder = false): array
    {
        // 1. Normalize input
        $single = !is_array($itemIDs);
        $itemIDs = array_map('intval', (array) $itemIDs);

        if (empty($itemIDs)) {
            return [];
        }

        // 2. Request-level memo: the same (origin, items) is fetched several times
        // per page (product render + cart + listing); every write of media rows empties it.
        sort($itemIDs);
        $cacheKey = $origin . '|' . implode(',', $itemIDs) . '|' . (int) $usePlaceHolder . '|' . (int) $single;

        if (isset(self::$mediaRead[$cacheKey])) {
            return self::$mediaRead[$cacheKey];
        }

        // 3. Config
        $params = ComponentHelper::getParams('com_alfa');
        $placeholderPath = trim($params->get('media_placeholder', 'media/com_alfa/images/placeholders/no-image.webp'));
        $urlThumbnailPath = trim($params->get('media_url_thumbnail', 'media/com_alfa/images/placeholders/url.webp'));

        // 4. Query
        $db = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__alfa_media'))
            ->whereIn($db->quoteName('item_id'), $itemIDs)
            ->where($db->quoteName('origin') . ' = ' . $db->quote($origin))
            ->order($db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' ASC');
        $db->setQuery($query);
        $results = $db->loadObjectList();

        // 4. Process results (single loop: thumbnails + grouping)
        $grouped = [];
        foreach ($results as $result) {
            // A gallery image with no thumbnail of its own (not made yet, or refused as too large for the memory) is
            // drawn as the placeholder, never as its stored file; its thumbnail path stays the image's, for the forms.
            $noThumbnail = $result->type === 'image' && empty($result->thumbnail);

            // Resolve empty thumbnail first (while data is raw)
            if (empty($result->thumbnail)) {
                $result->thumbnail = ltrim(self::resolveThumbnail(
                    result: $result,
                    urlThumbnailPath: $urlThumbnailPath,
                ), '/');
            }

            // THEN clean both paths for output (relative, kept for storage / admin
            // round-trip / server-side file ops).
            $result->path = ltrim($result->path, '/');

            // Display URLs (absolute) for templates; never mutate the relative path. An image's file and every thumbnail
            // carry their file's version (displayUrl()), so every page, module, cart and API answer that draws one
            // never shows a file written again from a cache; the stored paths, which the forms and the API post back,
            // stay as they are. A web address (a row of type url) is drawn as it is stored: the API reads a row's url
            // back as its address, so a GET echoed back keeps it as it was.
            $result->url = $result->type === 'url' ? self::toUrl($result->path) : self::displayUrl(self::toUrl($result->path));
            $result->thumbnail_url = self::displayUrl(self::toUrl($noThumbnail ? ($placeholderPath !== '' ? $placeholderPath : self::PLACEHOLDER) : $result->thumbnail));

            $grouped[$result->item_id][] = $result;
        }

        // 5. Placeholder (if enabled)
        $placeholder = !empty($placeholderPath) && $usePlaceHolder
            ? self::getPlaceholderMedia($placeholderPath)
            : null;

        // 6. Return
        if ($single) {
            $firstGroup = reset($grouped) ?: [];

            return self::$mediaRead[$cacheKey] = !empty($firstGroup) ? $firstGroup : ($placeholder ? [$placeholder] : []);
        }

        if ($placeholder) {
            $grouped += array_fill_keys($itemIDs, [$placeholder]);
        }

        return self::$mediaRead[$cacheKey] = $grouped;
    }

    /**
     * Resolves a display thumbnail for records with no stored thumbnail.
     * Images fall back to their own path; URL media uses the configured URL thumbnail.
     * @since  1.0.0
     */
    private static function resolveThumbnail(object $result, string $urlThumbnailPath): string
    {
        return match ($result->type) {
            'image' => $result->path,
            'url' => $urlThumbnailPath,
            default => $result->path
        };
    }

    /**
     * Get placeholder media object from component params
     *
     * @param string $placeholderPath The placeholder picture's path (the caller reads it from the Options).
     *
     * @return object A media object of type placeholder.
     *
     * @since  1.0.0
     */
    private static function getPlaceholderMedia(string $placeholderPath): object
    {
        // Create a pseudo-media object matching the structure of real media
        return (object) [
            'id' => 0,
            'item_id' => 0,
            'path' => $placeholderPath,
            'thumbnail' => $placeholderPath,
            'url' => self::displayUrl(self::toUrl($placeholderPath)),
            'thumbnail_url' => self::displayUrl(self::toUrl($placeholderPath)),
            'alt' => 'Placeholder image',
            'ordering' => 0,
            'type' => 'placeholder',
            'color' => null,
            'origin' => 'placeholder',
        ];
    }

    /**
     * Per-MIME GD loader functions, keyed by source MIME type. Used by
     * {@see self::dominantColor()} to open the final file for colour sampling.
     *
     * @var array<string, string>
     * @since  1.0.0
     */
    private const COLOR_LOADERS = [
        'image/jpeg' => 'imagecreatefromjpeg',
        'image/png' => 'imagecreatefrompng',
        'image/gif' => 'imagecreatefromgif',
        'image/webp' => 'imagecreatefromwebp',
        'image/avif' => 'imagecreatefromavif',
    ];

    /**
     * Compute the dominant (average) colour of an image file as an rgb(r,g,b)
     * string. This is a CORE component concern: the value populates the
     * `color` column on #__alfa_media and is used as the image-load placeholder
     * regardless of whether the optimizer plugin is installed. It must always be
     * computed from the FINAL stored file (whether the plugin optimised it or it
     * was copied as-is).
     *
     * Samples every 10th pixel for speed (same logic that previously lived in
     * the processing engine). Returns '' when the file is missing/unreadable or
     * the server lacks the GD loader for the file's format; the column then
     * stays empty rather than blocking the save.
     *
     * @param string $imagePath Absolute path of the final image file.
     *
     * @return string Dominant colour as 'rgb(r,g,b)', or '' on failure.
     *
     * @since  1.0.0
     */
    private static function dominantColor(string $imagePath): string
    {
        if ($imagePath === '' || !is_file($imagePath)) {
            return '';
        }

        $info = @getimagesize($imagePath);

        if ($info === false) {
            return '';
        }

        $loaderFunction = self::COLOR_LOADERS[$info['mime']] ?? null;

        if ($loaderFunction === null || !function_exists($loaderFunction)) {
            return '';
        }

        $gd = @$loaderFunction($imagePath);

        if (!$gd) {
            return '';
        }

        if ($info['mime'] === 'image/png') {
            imagepalettetotruecolor($gd);
            imagealphablending($gd, true);
            imagesavealpha($gd, true);
        }

        $r_total = $g_total = $b_total = $total = 0;

        // Sample every 10th pixel instead of every single one for speed.
        $step = 10;

        for ($x = 0; $x < imagesx($gd); $x += $step) {
            for ($y = 0; $y < imagesy($gd); $y += $step) {
                $rgb = imagecolorat($gd, $x, $y);
                $r_total += ($rgb >> 16) & 0xFF;
                $g_total += ($rgb >> 8) & 0xFF;
                $b_total += $rgb & 0xFF;
                $total++;
            }
        }

        // A GD image is one pixel or more, so the sample holds at least one.
        imagedestroy($gd);

        return sprintf(
            'rgb(%d,%d,%d)',
            (int) round($r_total / $total),
            (int) round($g_total / $total),
            (int) round($b_total / $total),
        );
    }

    /**
     * Baseline thumbnail resize: the always-on component fallback used when no
     * optimizer plugin handles {@see onAlfaMediaThumbnail}. Scales the source to
     * FIT inside ($maxW x $maxH) preserving aspect ratio, never enlarging it
     * ({@see self::thumbnailSize()}), and writes it in the SAME format as the
     * source (no conversion, no fancy compression; that is the plugin's job),
     * or in $outputMime when the box guard rewrites a plugin's thumbnail in the
     * plugin's format. This guarantees a thumbnail is never the full image.
     *
     * Returns false when the file is missing/unreadable, the server lacks the GD
     * loader/encoder for the format, or the write fails; the caller then copies
     * the original as a last resort.
     *
     * @param string $src Absolute source image path.
     * @param string $dest Absolute destination path (extension matches the format written).
     * @param int $maxW Maximum thumbnail width.
     * @param int $maxH Maximum thumbnail height.
     * @param string|null $outputMime The format to write; null for the source's own.
     *
     * @return bool True when a resized thumbnail was written, false otherwise.
     *
     * @since  1.0.0
     */
    private static function resizeThumbnail(string $src, string $dest, int $maxW, int $maxH, ?string $outputMime = null): bool
    {
        if ($src === '' || !is_file($src) || $maxW < 1 || $maxH < 1) {
            return false;
        }

        $info = @getimagesize($src);

        if ($info === false) {
            return false;
        }

        $loaderFunction = self::COLOR_LOADERS[$info['mime']] ?? null;

        if ($loaderFunction === null || !function_exists($loaderFunction)) {
            return false;
        }

        $srcGd = @$loaderFunction($src);

        if (!$srcGd) {
            return false;
        }

        // A GD image is one pixel or more on each side.
        $srcW = imagesx($srcGd);
        $srcH = imagesy($srcGd);

        // Scale to fit inside the box, preserving aspect ratio; never upscale.
        [$newW, $newH] = self::thumbnailSize(width: $srcW, height: $srcH, boxWidth: $maxW, boxHeight: $maxH);
        $outputMime ??= (string) $info['mime'];

        $dstGd = imagecreatetruecolor($newW, $newH);

        // Preserve transparency for formats that support it; a format without it gets white where the source is clear.
        if (\in_array($outputMime, ['image/png', 'image/gif', 'image/webp', 'image/avif'], true)) {
            imagealphablending($dstGd, false);
            imagesavealpha($dstGd, true);
            $transparent = imagecolorallocatealpha($dstGd, 0, 0, 0, 127);
            imagefill($dstGd, 0, 0, $transparent);
        } else {
            imagefill($dstGd, 0, 0, (int) imagecolorallocate($dstGd, 255, 255, 255));
        }

        imagecopyresampled($dstGd, $srcGd, 0, 0, 0, 0, $newW, $newH, $srcW, $srcH);

        // Encode in the source's format, or the one asked for (no other conversion here).
        $result = match ($outputMime) {
            'image/jpeg' => imagejpeg($dstGd, $dest),
            'image/png' => imagepng($dstGd, $dest),
            'image/gif' => imagegif($dstGd, $dest),
            'image/webp' => function_exists('imagewebp') ? imagewebp($dstGd, $dest) : false,
            'image/avif' => function_exists('imageavif') ? imageavif($dstGd, $dest) : false,
            default => false,
        };

        imagedestroy($srcGd);
        imagedestroy($dstGd);

        return (bool) $result;
    }

    /**
     * Dispatch the pre-process validation event so a plugin can veto a file.
     *
     * @param string $source Absolute source path of the upload.
     * @param string $origin Media origin (item|category|manufacturer).
     * @param string $field Logical field name ('image' | 'thumbnail').
     * @param array $allowedMimes Allowed source MIME types.
     *
     * @return bool True when valid (or unhandled), false when a plugin vetoed it
     *              (the plugin's error message is enqueued here).
     *
     * @since  1.0.0
     */
    private static function dispatchValidate(string $source, string $origin, string $field, array $allowedMimes): bool
    {
        $event = new ValidateEvent('onAlfaMediaValidate', [
            'source' => $source,
            'origin' => $origin,
            'field' => $field,
            'allowedMimes' => $allowedMimes,
        ]);

        self::dispatchMedia($event);

        if (!$event->isValid()) {
            $error = $event->getError();

            if ($error !== '') {
                Factory::getApplication()->enqueueMessage($error, 'error');
            }

            return false;
        }

        return true;
    }

    /**
     * Dispatch an image-processing event (onAlfaMediaBeforeProcess for full-size
     * media, onAlfaMediaThumbnail for thumbnails) and read the result back.
     *
     * The component performs NO processing itself: a plugin resizes/converts
     * source -> dest and sets processed=true. When no plugin handles the file,
     * processed stays false, and the caller stores the original unchanged. The
     * dominant colour is NOT part of this contract; the component always
     * computes it from the final file via {@see self::dominantColor()}.
     *
     * The main-image path (onAlfaMediaBeforeProcess) carries NO
     * format/quality/dimensions; the plugin reads its own per-context settings.
     * The thumbnail path (onAlfaMediaThumbnail) carries the component's thumbnail
     * maxWidth/maxHeight (component owns thumbnail SIZE), and the plugin applies
     * its own FORMAT/QUALITY.
     *
     * @param string $eventName Event name to dispatch.
     * @param string $source Absolute source path.
     * @param string $dest Absolute destination path (plugin may rewrite).
     * @param string $origin Media origin / context.
     * @param string $field Logical field name.
     * @param array $allowedMimes Allowed source MIME types.
     * @param int $maxWidth Thumbnail target max width (thumbnail path only).
     * @param int $maxHeight Thumbnail target max height (thumbnail path only).
     *
     * @return array{dest:string, processed:bool}
     *
     * @since  1.0.0
     */
    private static function dispatchProcess(
        string $eventName,
        string $source,
        string $dest,
        string $origin,
        string $field,
        array $allowedMimes,
        int $maxWidth = 0,
        int $maxHeight = 0,
    ): array {
        $arguments = [
            'source' => $source,
            'dest' => $dest,
            'origin' => $origin,
            'field' => $field,
            'maxWidth' => $maxWidth,
            'maxHeight' => $maxHeight,
            'allowedMimes' => $allowedMimes,
        ];

        // Thumbnails get their own distinct event class so listeners can target
        // them separately; everything else is a full-size process event.
        $event = $eventName === 'onAlfaMediaThumbnail'
            ? new ThumbnailEvent($eventName, $arguments)
            : new BeforeProcessEvent($eventName, $arguments);

        self::dispatchMedia($event);

        return [
            // getFinalPath() falls back to the proposed dest when the plugin
            // did not rewrite the path; dest itself is never mutated.
            'dest' => $event->getFinalPath(),
            'processed' => $event->isProcessed(),
        ];
    }

    /**
     * Dispatch the post-process notification event (side-effects only).
     *
     * @param string $source Absolute source path.
     * @param string $dest Absolute destination path that was stored.
     * @param string $origin Media origin / context.
     * @param string $field Logical field name.
     * @param string $color Dominant colour computed for the stored file.
     * @param bool $processed Whether a plugin actually processed the image.
     *
     *
     * @since  1.0.0
     */
    private static function dispatchAfterProcess(string $source, string $dest, string $origin, string $field, string $color, bool $processed): void
    {
        $event = new AfterProcessEvent('onAlfaMediaAfterProcess', [
            'source' => $source,
            'dest' => $dest,
            'origin' => $origin,
            'field' => $field,
            'color' => $color,
            'processed' => $processed,
        ]);

        self::dispatchMedia($event);
    }

    /**
     * Dispatch the pre-delete cleanup event so a plugin can purge derivatives
     * before the component removes the media files: on every delete path,
     * Tools > Media, an image removed in a save and an entity deleted
     * with its gallery. A delete inside a transaction raises it once that has
     * committed, the rows then already gone from the table.
     *
     * @param object[] $rows Media rows being deleted (id, path, thumbnail).
     *
     *
     * @since  1.0.0
     */
    private static function dispatchBeforeDelete(array $rows): void
    {
        if (empty($rows)) {
            return;
        }

        $paths = [];

        foreach ($rows as $row) {
            foreach ([$row->path ?? '', $row->thumbnail ?? ''] as $p) {
                $p = ltrim((string) $p, '/');

                if ($p !== '') {
                    $paths[] = $p;
                }
            }
        }

        $event = new BeforeDeleteEvent('onAlfaMediaBeforeDelete', [
            'rows' => $rows,
            'paths' => $paths,
        ]);

        self::dispatchMedia($event);
    }

    /**
     * Raise one media event on the shared dispatcher (broadcast), the alfa-media group imported
     * first, under Alfa's isolated policy, so every enabled and loaded listener hears it whatever its group, and one
     * that throws is logged while the next runs, as the media pipeline always absorbed a failing plugin.
     *
     * The same event instance travels through every listener in turn, so isValid(), getFinalPath() and isProcessed()
     * accumulate across them.
     *
     * @param AbstractEvent $event The media event.
     *
     * @return AbstractEvent The same event, after every listener has (maybe) mutated it.
     *
     * @since  2.0.0
     */
    private static function dispatchMedia(AbstractEvent $event): AbstractEvent
    {
        $plugins = AlfaPluginHelper::get();
        $plugins->importGroup(self::MEDIA_GROUP);
        $plugins->dispatchIsolated($event);

        return $event;
    }
}
