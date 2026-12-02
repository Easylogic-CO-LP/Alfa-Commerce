<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Download\Entitlements;
use Alfa\Component\Alfa\Administrator\Service\Download\ItemDownloadFiles;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ConnectionFailureException;
use Joomla\Database\Exception\ExecutionFailureException;
use Throwable;

/**
 * A product's downloadable files over the REST API, through the code the product's Downloads tab calls: Upload, Replace
 * and Delete through ItemDownloadFiles (the download store, an object kept while a sold download still needs it), a
 * file's title, variant, limits and state through the item save's own writer (Entitlements::saveItemDownloadsMeta()).
 *
 * - GET v1/alfa/items/:id/downloads, GET v1/alfa/items/:id/downloads/:downloadId: the files, in the tab's order;
 * - POST v1/alfa/items/:id/downloads: Upload, a new file with its title, variant and limits;
 * - PATCH v1/alfa/items/:id/downloads/:downloadId: its title, variant, limits and state;
 * - POST v1/alfa/items/:id/downloads/:downloadId/file: Replace, the file's bytes, the downloads already sold then
 *   serving the new file;
 * - DELETE v1/alfa/items/:id/downloads/:downloadId: Delete, the downloads already sold keeping the file they hold.
 *
 * A file is sent in the JSON body as {"file": {"name": "manual.pdf", "content": "<base64>"}}, or as a multipart
 * form's part named file (its other fields as form fields). Reads ask Products: View; every write Products: Edit, as
 * the tab's buttons are edits of the product.
 *
 * @since  2.3.0
 */
class ItemdownloadsController extends ApiController
{
    use HasApiGuards;
    use AnswersFromServices;

    /**
     * The keys a file's body takes.
     *
     * @since  2.3.0
     */
    private const BODY_KEYS = ['title', 'combination_id', 'max_downloads', 'days_valid', 'state', 'file'];

    /**
     * The longest title the file's row keeps.
     *
     * @since  2.3.0
     */
    private const TITLE_MOST = 255;

    /**
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'downloads';

    /**
     * @var string
     * @since  2.3.0
     */
    protected $default_view = 'downloads';

    /**
     * A product's files are the product's: the product's permissions.
     *
     * @since  2.3.0
     */
    protected function aclSection(): string
    {
        return 'items';
    }

    /**
     * The tasks and what each asks: the reads view, every write edit (the product's).
     *
     * @return array<string, list<string>>
     *
     * @since  2.3.0
     */
    protected function taskActions(): array
    {
        return [
            'displayList' => ['view'],
            'displayItem' => ['view'],
            'upload' => ['edit'],
            'change' => ['edit'],
            'replace' => ['edit'],
            'remove' => ['edit'],
        ];
    }

    /**
     * The product's files, in the tab's order.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function displayList()
    {
        $itemId = $this->routeId(name: 'id');
        $this->requireItem(itemId: $itemId);

        return $this->answer(data: array_map(static fn (object $row): array => self::shown(row: $row), Entitlements::getFilesForItem(itemId: $itemId)));
    }

    /**
     * One file of the product.
     *
     * @param int|null $id Unused: the route names the product and the file.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function displayItem($id = null)
    {
        $itemId = $this->routeId(name: 'id');
        $this->requireItem(itemId: $itemId);

        return $this->answer(data: self::shown(row: $this->requireFile(itemId: $itemId, downloadId: $this->routeId(name: 'downloadId'))));
    }

    /**
     * Upload: a new file of the product, as the tab's Upload stores it, its title the file's name when none is sent;
     * 201 with the file and its address in Location.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function upload()
    {
        $itemId = $this->routeId(name: 'id');
        $this->requireItem(itemId: $itemId);
        [$body, $file] = $this->sent();
        $warnings = $this->unknownKeys(body: $body, keys: self::BODY_KEYS, what: 'a file');
        [$meta, $refusals] = $this->metaOf(body: $body, itemId: $itemId);

        if ($file === null) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send the file, {"name": "manual.pdf", "content": "<base64>"}, or a multipart part named file.', pointer: '/file');
        } elseif ($file instanceof Refusal) {
            $refusals[] = $file;
        }

        if ($refusals !== [] || !\is_array($file)) {
            $this->forget(file: $file);

            return $this->refuse(refusals: $refusals);
        }

        $userId = (int) $this->app->getIdentity()->id;
        $row = $this->stored(file: $file, write: static fn (): object => ItemDownloadFiles::upload(
            itemId: $itemId,
            sourcePath: $file['path'],
            isUpload: $file['upload'],
            fileName: $file['name'],
            title: (string) ($meta['title'] ?? ''),
            combinationId: (int) ($meta['combination_id'] ?? 0),
            maxDownloads: (int) ($meta['max_downloads'] ?? 0),
            daysValid: (int) ($meta['days_valid'] ?? 0),
            state: (int) ($meta['state'] ?? 1),
            userId: $userId,
        ));

        $this->answer(data: self::shown(row: $this->requireFile(itemId: $itemId, downloadId: (int) $row->id)), status: 201, warnings: $warnings);
        $this->app->setHeader('Location', Uri::root() . 'api/index.php/v1/alfa/items/' . $itemId . '/downloads/' . (int) $row->id, true);

        return $this;
    }

    /**
     * A change of the file's title, variant, limits or state, written by the item save's own writer; what the body
     * leaves out stays as it is. A file cannot be sent here: Replace is its own route.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function change()
    {
        $itemId = $this->routeId(name: 'id');
        $this->requireItem(itemId: $itemId);
        $row = $this->requireFile(itemId: $itemId, downloadId: $this->routeId(name: 'downloadId'));
        $body = $this->bodyObject(example: '{"title": "Manual", "max_downloads": 5, "days_valid": 30, "state": 1}');

        if (\array_key_exists('file', $body)) {
            return $this->refuse(refusals: [new Refusal(code: 'invalid', sentence: 'a file is replaced by POST v1/alfa/items/' . $itemId . '/downloads/' . (int) $row->id . '/file. Nothing was saved.', pointer: '/file')]);
        }

        $warnings = $this->unknownKeys(body: $body, keys: self::BODY_KEYS, what: 'a file');
        [$meta, $refusals] = $this->metaOf(body: $body, itemId: $itemId);

        if ($refusals !== []) {
            return $this->refuse(refusals: $refusals);
        }

        Entitlements::saveItemDownloadsMeta(itemId: $itemId, payload: [(int) $row->id => $meta + [
            'title' => (string) $row->title,
            'combination_id' => (int) ($row->combination_id ?? 0),
            'max_downloads' => (int) $row->max_downloads,
            'days_valid' => (int) $row->days_valid,
            'state' => (int) $row->state,
        ]]);

        return $this->answer(data: self::shown(row: $this->requireFile(itemId: $itemId, downloadId: (int) $row->id)), warnings: $warnings);
    }

    /**
     * Replace: the file's bytes, as the tab's Replace swaps them; the object it held goes once no sold download holds it.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function replace()
    {
        $itemId = $this->routeId(name: 'id');
        $this->requireItem(itemId: $itemId);
        $row = $this->requireFile(itemId: $itemId, downloadId: $this->routeId(name: 'downloadId'));
        [$body, $file] = $this->sent();
        $warnings = $this->unknownKeys(body: $body, keys: ['file'], what: 'a replacement');

        if (!\is_array($file)) {
            return $this->refuse(refusals: [$file instanceof Refusal ? $file : new Refusal(code: 'invalid', sentence: 'send the file, {"name": "manual.pdf", "content": "<base64>"}, or a multipart part named file.', pointer: '/file')]);
        }

        $userId = (int) $this->app->getIdentity()->id;
        $this->stored(file: $file, write: static fn (): object => ItemDownloadFiles::replace(
            row: $row,
            sourcePath: $file['path'],
            isUpload: $file['upload'],
            fileName: $file['name'],
            userId: $userId,
        ));

        return $this->answer(data: self::shown(row: $this->requireFile(itemId: $itemId, downloadId: (int) $row->id)), warnings: $warnings);
    }

    /**
     * Delete: the file's row, then its object once nothing holds it; the downloads already sold keep theirs. 204.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function remove()
    {
        $itemId = $this->routeId(name: 'id');
        $this->requireItem(itemId: $itemId);
        $row = $this->requireFile(itemId: $itemId, downloadId: $this->routeId(name: 'downloadId'));
        ItemDownloadFiles::delete(row: $row);
        $this->app->setHeader('status', '204', true);

        return $this;
    }

    /**
     * The file's row as a read gives it: never where the store keeps it.
     *
     * @param object $row The row.
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    private static function shown(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'item_id' => (int) $row->item_id,
            'combination_id' => (int) ($row->combination_id ?? 0) > 0 ? (int) $row->combination_id : null,
            'title' => (string) $row->title,
            'filename' => (string) ($row->display_filename ?? $row->original_filename ?? ''),
            'mime_type' => (string) ($row->mime_type ?? ''),
            'file_size' => (int) ($row->file_size ?? 0),
            'sha256' => (string) ($row->sha256 ?? ''),
            'max_downloads' => (int) $row->max_downloads,
            'days_valid' => (int) $row->days_valid,
            'state' => (int) $row->state,
            'ordering' => (int) $row->ordering,
            'created' => (string) ($row->created ?? '') !== '' ? (string) $row->created : null,
            'created_by' => (int) ($row->created_by ?? 0),
            'modified' => (string) ($row->modified ?? '') !== '' ? (string) $row->modified : null,
            'modified_by' => (int) ($row->modified_by ?? 0),
        ];
    }

    /**
     * The file's title, variant, limits and state a body sends, in the tab's names: the values, and a refusal at the
     * pointer of each one that cannot be taken. A variant is a current variant of the product, null for every one.
     *
     * @param array $body The body.
     * @param int $itemId The product.
     *
     * @return array{0: array<string, int|string>, 1: list<Refusal>}
     *
     * @since  2.3.0
     */
    private function metaOf(array $body, int $itemId): array
    {
        $meta = [];
        $refusals = [];

        if (\array_key_exists('title', $body)) {
            $title = \is_string($body['title']) ? trim($body['title']) : null;

            if ($title === null || $title === '' || mb_strlen($title, 'UTF-8') > self::TITLE_MOST) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send a title of 1 to ' . self::TITLE_MOST . ' characters.', pointer: '/title');
            } else {
                $meta['title'] = $title;
            }
        }

        foreach (['max_downloads', 'days_valid'] as $key) {
            if (\array_key_exists($key, $body)) {
                if (!\is_int($body[$key]) || $body[$key] < 0) {
                    $refusals[] = new Refusal(code: 'invalid', sentence: 'send a whole number, 0 for no limit.', pointer: '/' . $key);
                } else {
                    $meta[$key] = $body[$key];
                }
            }
        }

        if (\array_key_exists('state', $body)) {
            if ($body['state'] !== 0 && $body['state'] !== 1) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send 1 (published) or 0 (unpublished).', pointer: '/state');
            } else {
                $meta['state'] = $body['state'];
            }
        }

        if (\array_key_exists('combination_id', $body)) {
            $combinationId = $body['combination_id'];

            if ($combinationId === null || $combinationId === 0) {
                $meta['combination_id'] = 0;
            } elseif (!\is_int($combinationId) || !$this->isCurrentVariant(itemId: $itemId, combinationId: $combinationId)) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send a current variant of this product, or null for every variant.', pointer: '/combination_id');
            } else {
                $meta['combination_id'] = $combinationId;
            }
        }

        return [$meta, $refusals];
    }

    /**
     * The body and the file a request sends: a multipart form's fields and its part named file, or the JSON body and
     * its file object decoded into a temporary file. The file is its temporary path and its name, a refusal when it
     * cannot be read, null when none is sent.
     *
     * @return array{0: array<string, mixed>, 1: array{path: string, name: string, upload: bool}|Refusal|null}
     *
     * @since  2.3.0
     */
    private function sent(): array
    {
        $part = $this->input->files->get('file', null, 'raw');

        if (\is_array($part) && isset($part['error'])) {
            $body = [];

            foreach (self::BODY_KEYS as $key) {
                $value = $this->input->post->get($key, null, 'raw');

                if ($value !== null && $key !== 'file') {
                    // A form field arrives as text: the whole numbers the body takes are read as such.
                    $body[$key] = $key === 'title' ? (string) $value : (preg_match('/^-?[0-9]{1,9}$/D', (string) $value) === 1 ? (int) $value : $value);
                }
            }

            if ((int) $part['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($part['tmp_name'] ?? ''))) {
                return [$body, new Refusal(code: 'invalid', sentence: Text::_('COM_ALFA_DOWNLOADS_ERROR_UPLOAD'), pointer: '/file')];
            }

            return [$body, ['path' => (string) $part['tmp_name'], 'name' => self::fileName(name: (string) ($part['name'] ?? '')) ?? 'file', 'upload' => true]];
        }

        $body = $this->bodyObject(example: '{"title": "Manual", "file": {"name": "manual.pdf", "content": "<base64>"}}');

        if (!\array_key_exists('file', $body)) {
            return [$body, null];
        }

        $sent = $body['file'];
        $name = \is_array($sent) && \is_string($sent['name'] ?? null) ? self::fileName(name: $sent['name']) : null;
        $bytes = \is_array($sent) && \is_string($sent['content'] ?? null) ? base64_decode($sent['content'], true) : false;

        if ($name === null || $bytes === false || $bytes === '') {
            return [$body, new Refusal(code: 'invalid', sentence: 'send {"name": "manual.pdf", "content": "<base64>"}: a file name and the file\'s bytes in base64, not empty.', pointer: '/file')];
        }

        $path = tempnam((string) $this->app->get('tmp_path', sys_get_temp_dir()), 'alfa-download-');

        if ($path === false || file_put_contents($path, $bytes) !== \strlen($bytes)) {
            throw new Save(Text::_('COM_ALFA_DOWNLOADS_ERROR_UPLOAD'), 500);
        }

        return [$body, ['path' => $path, 'name' => $name, 'upload' => false]];
    }

    /**
     * A file's name as the store keeps it: its last part, without control characters, at most 255 characters; null
     * when nothing is left.
     *
     * @since  2.3.0
     */
    private static function fileName(string $name): ?string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $name))));

        return $name === '' || $name === '.' || $name === '..' || mb_strlen($name, 'UTF-8') > 255 ? null : $name;
    }

    /**
     * The file put in the download store by the tab's own Upload or Replace ({@see ItemDownloadFiles}).
     *
     * @param array{path: string, name: string, upload: bool} $file The file sent.
     * @param callable(): object $write The tab's Upload or Replace of it.
     *
     * @return object What the write answers.
     *
     * @throws Save When the store refuses it (500).
     *
     * @since  2.3.0
     */
    private function stored(array $file, callable $write): object
    {
        try {
            return $write();
        } catch (ExecutionFailureException | ConnectionFailureException $e) {
            // The database's own words (a query's text, its tables) never leave: the sentence alone, the detail logged.
            $this->forget(file: $file);
            AlfaLog::register();
            Log::add('A download file over REST was not written: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, 'com_alfa');

            throw new Save(Text::_('COM_ALFA_DOWNLOADS_ERROR_UPLOAD'), 500, $e);
        } catch (Throwable $e) {
            $this->forget(file: $file);

            throw new Save(Text::_('COM_ALFA_DOWNLOADS_ERROR_UPLOAD') . ' ' . ErrorText::of($e), 500, $e);
        }
    }

    /**
     * Remove the temporary file a JSON body was decoded into, when it was not stored.
     *
     * @param mixed $file The file sent.
     *
     * @since  2.3.0
     */
    private function forget(mixed $file): void
    {
        if (\is_array($file) && !$file['upload'] && is_file($file['path'])) {
            @unlink($file['path']);
        }
    }

    /**
     * Whether the variant is a current variant (published or unpublished, not archived) of the product.
     *
     * @since  2.3.0
     */
    private function isCurrentVariant(int $itemId, int $combinationId): bool
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        return (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__alfa_item_combinations'))
                ->where($db->quoteName('id') . ' = ' . $combinationId)
                ->where($db->quoteName('item_id') . ' = ' . $itemId)
                ->where(CombinationState::currentSql(column: $db->quoteName('state'))),
        )->loadResult() > 0;
    }

    /**
     * The product's file the route names; 404 when the product has no such file.
     *
     * @throws ResourceNotFound When it has none (404).
     *
     * @since  2.3.0
     */
    private function requireFile(int $itemId, int $downloadId): object
    {
        foreach (Entitlements::getFilesForItem(itemId: $itemId) as $row) {
            if ((int) $row->id === $downloadId) {
                return $row;
            }
        }

        throw new ResourceNotFound(Text::_('COM_ALFA_DOWNLOADS_ERROR_NOT_FOUND'), 404);
    }

    /**
     * Answer 404 for a product that does not exist.
     *
     * @throws ResourceNotFound When it does not (404).
     *
     * @since  2.3.0
     */
    private function requireItem(int $itemId): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        if ($itemId <= 0 || (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_items') . ' WHERE id = ' . $itemId)->loadResult() === 0) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }
    }
}
