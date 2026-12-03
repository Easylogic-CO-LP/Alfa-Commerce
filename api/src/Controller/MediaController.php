<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Model\ToolsmediaModel;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskAccess;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;

/**
 * Tools > Media over the REST API, as its screen lists and cleans the shop's media, with its permission (Use
 * Maintenance Tools), through its list model (ToolsmediaModel) and the helper its buttons call (MediaHelper):
 *
 * - GET v1/alfa/media: the media rows, newest first: what each belongs to (origin, item_id), its type, path and
 *   thumbnail with their addresses, whether what it belonged to is gone (is_orphan) and whether its file is gone
 *   (file_missing); filter[status] (orphan or missing), filter[search] (a path or origin word, or a number for the id
 *   of what it belongs to), list[ordering] (id, item_id, origin, type, ordering, path, has_parent), list[direction],
 *   page[offset] and page[limit], meta.total;
 * - DELETE v1/alfa/media/:id: the row and its files, as the screen's Delete: 204;
 * - GET v1/alfa/media/untracked: the upload files no row names (path, size in bytes, modified, url), by path,
 *   filter[search], list[direction], the pages as above;
 * - POST v1/alfa/media/untracked/delete {"paths": [...]}: those files deleted from disk, each checked again to be
 *   inside the upload folder and still named by no row: meta.deleted;
 * - POST v1/alfa/media/clean {"kind": "orphan"}: the screen's Delete all, of every orphan row, every row whose file is
 *   missing, or every untracked file (kind orphan, missing or untracked): meta.deleted and meta.message.
 *
 * @since  2.3.0
 */
class MediaController extends ApiController
{
    use HasApiGuards;

    /**
     * The content type of the item.
     *
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'media';

    /**
     * The sorts the list offers, by the name a request gives, as the screen's columns.
     *
     * @since  2.3.0
     */
    private const SORTS = ['id' => 'a.id', 'item_id' => 'a.item_id', 'origin' => 'a.origin', 'type' => 'a.type', 'ordering' => 'a.ordering', 'path' => 'a.path', 'has_parent' => 'has_parent'];

    /**
     * What each task asks: Use Maintenance Tools, as the screen and its buttons.
     *
     * @param string $task The task.
     *
     * @since  2.3.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'displayList', 'delete', 'untracked', 'deleteFiles', 'clean' => ApiTaskAccess::asks(TaskAccess::TOOLS_PERMISSION),
            default => null,
        };
    }

    /**
     * The media rows, as the screen lists them.
     *
     * @return static
     *
     * @throws Save When a filter or the sort is none the list takes (400).
     *
     * @since  2.3.0
     */
    public function displayList()
    {
        $model = $this->listModel(source: 'rows');
        $status = $this->filterValue(name: 'status');

        if ($status !== '') {
            if (!\in_array($status, ['orphan', 'missing'], true)) {
                throw new Save('filter[status] must be orphan or missing.', 400);
            }

            $model->setState('filter.status', $status);
        }

        $apiListInfo = $this->input->get('list', [], 'array');
        $asked = \array_key_exists('ordering', $apiListInfo) ? trim((string) RequestScalar::member($apiListInfo, 'ordering', 'STRING', 'list')) : '';
        $sort = $asked === '' ? 'a.id' : (self::SORTS[$asked] ?? null);

        if ($sort === null) {
            throw new Save('list[ordering] must be one of ' . implode(', ', array_keys(self::SORTS)) . '.', 400);
        }

        $model->setState('list.ordering', $sort);
        $rows = array_map(static fn (object $row): array => [
            'id' => (int) $row->id,
            'origin' => (string) $row->origin,
            'item_id' => (int) $row->item_id,
            'type' => (string) $row->type,
            'path' => (string) $row->path,
            'thumbnail' => (string) $row->thumbnail === '' ? null : (string) $row->thumbnail,
            'url' => (string) $row->url,
            'thumbnail_url' => (string) $row->thumbnail === '' ? null : (string) $row->thumbnail_url,
            'alt' => (string) $row->alt === '' ? null : (string) $row->alt,
            'ordering' => (int) $row->ordering,
            'is_orphan' => (bool) $row->is_orphan,
            'file_missing' => (bool) $row->file_missing,
        ], $model->getItems() ?: []);

        return $this->listAnswer(rows: $rows, total: (int) $model->getTotal());
    }

    /**
     * Delete one media row and its files, as the screen's Delete.
     *
     * @param int|null $id Unused: the route names the row.
     *
     * @return void
     *
     * @throws ResourceNotFound When there is no such row (404).
     *
     * @since  2.3.0
     */
    public function delete($id = null)
    {
        if (MediaHelper::deleteMediaByIds([$this->routeId(name: 'id')]) === 0) {
            throw new ResourceNotFound(Text::_('JERROR_NO_ITEMS_SELECTED'), 404);
        }

        $this->app->setHeader('status', '204', true);
    }

    /**
     * The upload files no row names, as the screen's Untracked files.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function untracked()
    {
        $model = $this->listModel(source: 'files');
        $rows = array_map(static fn (object $file): array => [
            'id' => (string) $file->path,
            'path' => (string) $file->path,
            'size' => (int) $file->size,
            'modified' => gmdate('Y-m-d H:i:s', (int) $file->mtime),
            'url' => (string) $file->url,
        ], $model->getUntrackedMediaItems());

        return $this->listAnswer(rows: $rows, total: (int) $model->getTotal());
    }

    /**
     * Delete the untracked files named, as the screen's Delete on its Untracked files.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function deleteFiles()
    {
        $body = $this->bodyObject(example: '{"paths": ["images/com_alfa/items/old.webp"]}');
        $warnings = $this->unknownKeys(body: $body, keys: ['paths'], what: 'a delete of files');
        $paths = $body['paths'] ?? null;

        if (!\is_array($paths) || $paths === [] || !array_is_list($paths) || array_filter($paths, static fn (mixed $path): bool => !\is_string($path) || trim($path) === '') !== []) {
            return $this->refuse(refusals: [new Refusal(code: 'invalid', sentence: 'send the paths of untracked files GET v1/alfa/media/untracked lists, ["images/com_alfa/items/old.webp"].', pointer: '/paths')]);
        }

        $deleted = MediaHelper::deleteUntrackedFiles(array_map('strval', $paths));

        return $this->cleaned(kind: 'untracked', deleted: $deleted, warnings: $warnings);
    }

    /**
     * Delete all of a kind, as the screen's Delete all buttons ({@see MediaHelper::deleteAll()}).
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function clean()
    {
        $body = $this->bodyObject(example: '{"kind": "orphan"}');
        $warnings = $this->unknownKeys(body: $body, keys: ['kind'], what: 'a clean');
        $kind = $body['kind'] ?? null;

        if (!\is_string($kind) || !\in_array($kind, MediaHelper::LEFTOVERS, true)) {
            return $this->refuse(refusals: [new Refusal(code: 'invalid', sentence: 'send what to delete all of: orphan (rows whose product, category, manufacturer, combination or method is gone), missing (rows whose file is gone) or untracked (files no row names).', pointer: '/kind')]);
        }

        return $this->cleaned(kind: $kind, deleted: MediaHelper::deleteAll(kind: $kind), warnings: $warnings);
    }

    /**
     * The answer of a clean: what was deleted, with the screen's sentence.
     *
     * @param string $kind What was deleted.
     * @param int $deleted How many rows (orphan, missing) or files (untracked).
     * @param list<array<string, string>> $warnings The request's warnings.
     *
     * @return static
     *
     * @since  2.3.0
     */
    private function cleaned(string $kind, int $deleted, array $warnings)
    {
        $this->answer(data: ['id' => $kind, 'kind' => $kind, 'deleted' => $deleted], warnings: $warnings);
        $this->app->getDocument()->addMeta('deleted', $deleted);
        $this->app->getDocument()->addMeta('message', Text::sprintf($kind === 'untracked' ? 'COM_ALFA_TOOLSMEDIA_N_FILES_DELETED' : 'COM_ALFA_TOOLSMEDIA_N_DELETED', $deleted));

        return $this;
    }

    /**
     * The screen's list model, set as the request asks: the rows or the untracked files, the search, the direction and
     * the page.
     *
     * @param string $source rows or files.
     *
     * @throws Save When list[direction] is neither asc nor desc (400).
     *
     * @since  2.3.0
     */
    private function listModel(string $source): ToolsmediaModel
    {
        $this->boundListPage();
        $page = $this->input->get('page', [], 'array');
        $apiListInfo = $this->input->get('list', [], 'array');
        $direction = \array_key_exists('direction', $apiListInfo) ? strtoupper(trim((string) RequestScalar::member($apiListInfo, 'direction', 'STRING', 'list'))) : ($source === 'files' ? 'ASC' : 'DESC');

        if (!\in_array($direction, ['ASC', 'DESC'], true)) {
            throw new Save('list[direction] must be asc or desc.', 400);
        }

        $model = Models::of($this->factory->createModel('Toolsmedia', 'Administrator', ['ignore_request' => true]), ToolsmediaModel::class);
        $model->setState('filter.source', $source);
        $model->setState('filter.search', $this->filterValue(name: 'search'));
        $model->setState('list.ordering', 'a.id');
        $model->setState('list.direction', $direction);
        $model->setState('list.start', (int) $page['offset']);
        $model->setState('list.limit', (int) $page['limit']);

        return $model;
    }

    /**
     * A filter[...] value of the request, trimmed; '' when absent.
     *
     * @param string $name The filter.
     *
     * @since  2.3.0
     */
    private function filterValue(string $name): string
    {
        $apiFilterInfo = $this->input->get('filter', [], 'array');

        return \array_key_exists($name, $apiFilterInfo) ? trim((string) RequestScalar::member($apiFilterInfo, $name, 'STRING', 'filter')) : '';
    }

    /**
     * A page of a list, with meta.total.
     *
     * @param list<array<string, mixed>> $rows The page's rows.
     * @param int $total The rows of the whole list.
     *
     * @return static
     *
     * @since  2.3.0
     */
    private function listAnswer(array $rows, int $total)
    {
        $this->answer(data: $rows);
        $this->app->getDocument()->addMeta('total', $total);

        return $this;
    }
}
