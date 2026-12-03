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
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\ClearData\ClearDataExtensions;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskAccess;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;
use RuntimeException;
use Throwable;

/**
 * Tools > Extensions over the REST API: Alfa's extensions as the screen lists them, and its Clear Data, Remove
 * extension only, Remove extension and its data and Try loading again, through the service the screen calls
 * (ClearDataExtensions), with its permission (Use Maintenance Tools) and the ones each action asks beside it:
 *
 * - GET v1/alfa/extensions: every installed Alfa extension but Alfa Commerce and what it bundles, and every plugin of
 *   another group that clears data of its own in Alfa, a package with its extensions in children: id (the extension's
 *   id), key, type, element, folder, client_id, name, version, enabled, locked, description, support (what Clear Data
 *   can do with it: supported, unsupported, failed, unread, remove_only, or busy while a clear is at work), last (its
 *   last Clear Data), language_pack, settings (whether this user may open its settings), compatibility (whether it is
 *   built for this version of Alfa Commerce); meta busy, may_clear, may_remove and phrase (what a clear asks to be typed);
 * - POST v1/alfa/extensions/clear {"ids": [12], "phrase": "DELETE EXTENSION DATA"}: Clear Data of those extensions;
 * - POST v1/alfa/extensions/remove {"ids": [12]}: Remove extension only, Joomla uninstalls them and their data stays;
 * - POST v1/alfa/extensions/remove-data {"ids": [12], "phrase": "DELETE EXTENSION DATA"}: Remove extension and its
 *   data, each one clears its data, then Joomla uninstalls it;
 * - POST v1/alfa/extensions/:id/retry-load: Try loading again, the next read loads its code again.
 *
 * The three actions answer each extension's outcome in the order sent (cleared, removed, kept, failed or refused, with
 * the screen's sentence). A request that may not start answers as the screen refuses it: 403 for a permission, 422 at
 * /ids or /phrase, 409 while Clear everything or another Clear Data is at work; an unexpected failure 500, its details
 * in the maintenance log.
 *
 * @since  2.3.0
 */
class ExtensionsController extends ApiController
{
    use HasApiGuards;

    /**
     * The content type of the item.
     *
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'extensions';

    /**
     * What each task asks: Use Maintenance Tools, as the screen; a clear and a removal ask the service's own beside it.
     *
     * @param string $task The task.
     *
     * @since  2.3.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'displayList', 'clear', 'remove', 'removeData', 'retryLoad' => ApiTaskAccess::asks(TaskAccess::TOOLS_PERMISSION),
            default => null,
        };
    }

    /**
     * The extensions as the screen lists them for this user ({@see ClearDataExtensions::listing()}).
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function displayList()
    {
        $user = $this->app->getIdentity();
        $listing = (new ClearDataExtensions())->listing(user: $user);
        $this->answer(data: array_map(static fn (array $row): array => self::published(entry: $row, verdicts: $listing['verdicts'] ?? [], row: true), $listing['rows']));
        $document = $this->app->getDocument();
        $document->addMeta('busy', $listing['busy']);
        $document->addMeta('may_clear', ClearDataExtensions::permitted(user: $user));
        $document->addMeta('may_remove', ClearDataExtensions::mayRemove(user: $user));
        $document->addMeta('phrase', ClearDataExtensions::PHRASE);

        return $this;
    }

    /**
     * An extension as the API publishes it: a row of the screen, or one of a package's extensions (without children and
     * the language pack's mark, which the row carries).
     *
     * @param array<string, mixed> $entry The row or the package's extension, as the service lists it.
     * @param array<string, array<string, mixed>> $verdicts Whether each is built for this version, by key.
     * @param bool $row Whether it is a row of the screen.
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    private static function published(array $entry, array $verdicts, bool $row): array
    {
        $support = (array) $entry['support'];
        $last = \is_array($entry['last'] ?? null) ? $entry['last'] : null;
        $verdict = $verdicts[(string) $entry['key']] ?? null;
        $text = static fn (mixed $value): ?string => trim((string) $value) === '' ? null : self::plain(text: (string) $value);
        $published = [
            'id' => (int) $entry['extension_id'],
            'key' => (string) $entry['key'],
            'type' => (string) $entry['type'],
            'element' => (string) $entry['element'],
            'folder' => $text($entry['folder']),
            'client_id' => (int) $entry['client_id'],
            'name' => self::plain(text: (string) $entry['label']),
            'version' => $text($entry['version']),
            'enabled' => (bool) $entry['enabled'],
            'locked' => (bool) $entry['locked'],
            'description' => $text($entry['description']),
            'support' => ['status' => (string) $support['status'], 'message' => $text($support['message'] ?? ''), 'stale' => (bool) ($support['stale'] ?? false)],
            'last' => $last === null ? null : [
                'status' => (string) $last['status'],
                'at' => $text($last['at'] ?? ''),
                'source' => $text($last['source'] ?? ''),
                'message' => $text($last['message'] ?? ''),
            ],
            'settings' => (bool) $entry['settings'],
            'compatibility' => $verdict === null ? null : ['verdict' => (string) $verdict['verdict'], 'built_for' => $verdict['range']?->describe()],
        ];

        if (!$row) {
            return $published;
        }

        return $published + [
            'language_pack' => (bool) $entry['language_pack'],
            'children' => array_map(static fn (array $child): array => self::published(entry: $child, verdicts: $verdicts, row: false), (array) $entry['children']),
        ];
    }

    /**
     * Clear Data of the extensions sent ({@see ClearDataExtensions::clearData()}).
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function clear()
    {
        return $this->carry(task: 'clear', phrase: true, call: fn (array $ids, string $phrase): array => (new ClearDataExtensions())->clearData(user: $this->app->getIdentity(), ids: $ids, phrase: $phrase));
    }

    /**
     * Remove extension only ({@see ClearDataExtensions::remove()}).
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function remove()
    {
        return $this->carry(task: 'remove', phrase: false, call: fn (array $ids, string $phrase): array => (new ClearDataExtensions())->remove(user: $this->app->getIdentity(), ids: $ids));
    }

    /**
     * Remove extension and its data ({@see ClearDataExtensions::removeWithData()}).
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function removeData()
    {
        return $this->carry(task: 'removeData', phrase: true, call: fn (array $ids, string $phrase): array => (new ClearDataExtensions())->removeWithData(user: $this->app->getIdentity(), ids: $ids, phrase: $phrase));
    }

    /**
     * Try loading again ({@see ClearDataExtensions::retryLoad()}): changes no data.
     *
     * @return static
     *
     * @throws NotAllowed When the user may not use Tools (403).
     * @throws RefusedException When the screen does not list the extension (404).
     * @throws Save When a clear is at work (409), or on an unexpected failure (500), logged.
     *
     * @since  2.3.0
     */
    public function retryLoad()
    {
        $id = $this->routeId(name: 'id');

        try {
            $name = (new ClearDataExtensions())->retryLoad(user: $this->app->getIdentity(), extensionId: $id);
        } catch (RuntimeException $e) {
            throw match ((int) $e->getCode()) {
                403 => new NotAllowed(ErrorText::of($e), 403),
                400 => RefusedException::notFound(code: 'not_found', sentence: ErrorText::of($e)),
                409 => new Save(ErrorText::of($e), 409),
                default => self::unexpected(task: 'retryLoad', error: $e),
            };
        } catch (Throwable $e) {
            throw self::unexpected(task: 'retryLoad', error: $e);
        }

        $this->answer(data: ['id' => $id, 'name' => self::plain(text: $name)]);
        $this->app->getDocument()->addMeta('message', self::plain(text: Text::sprintf('COM_ALFA_EXTENSIONS_RETRY_LOAD_DONE', $name)));

        return $this;
    }

    /**
     * The body's ids and phrase, then the work, then each extension's outcome. A refusal of the service before it
     * starts answers as the screen's: its permission 403, the selection 422 at /ids, the phrase 422 at /phrase, a
     * clear at work 409.
     *
     * @param string $task The task, for the log.
     * @param bool $phrase Whether the action asks for the phrase.
     * @param callable(list<int>, string): list<array{key: string, name: string, status: string, message: string}> $call The work.
     *
     * @return static
     *
     * @throws NotAllowed When the user may not (403).
     * @throws Save When a clear is at work (409), or on an unexpected failure (500), logged.
     *
     * @since  2.3.0
     */
    private function carry(string $task, bool $phrase, callable $call)
    {
        $example = $phrase ? '{"ids": [12], "phrase": "' . ClearDataExtensions::PHRASE . '"}' : '{"ids": [12]}';
        $body = $this->bodyObject(example: $example);
        $warnings = $this->unknownKeys(body: $body, keys: $phrase ? ['ids', 'phrase'] : ['ids'], what: 'this action');
        $ids = $body['ids'] ?? null;
        $refusals = [];

        if (!\is_array($ids) || $ids === [] || !array_is_list($ids) || array_filter($ids, static fn (mixed $id): bool => !\is_int($id) || $id <= 0) !== []) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send the ids of the extensions, as GET v1/alfa/extensions gives them, [12].', pointer: '/ids');
        }

        if ($phrase && !\is_string($body['phrase'] ?? null)) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'the words that confirm it were not sent.', pointer: '/phrase', confirm: 'Send phrase, ' . ClearDataExtensions::PHRASE . ', to confirm.');
        }

        if ($refusals !== []) {
            return $this->refuse(refusals: $refusals);
        }

        try {
            $results = $call(array_values($ids), $phrase ? (string) $body['phrase'] : '');
        } catch (RuntimeException $e) {
            $code = (int) $e->getCode();
            $sentence = ErrorText::of($e);

            if ($code === 400) {
                return $this->refuse(refusals: [new Refusal(code: 'invalid', sentence: $sentence, pointer: $e->getMessage() === ClearDataExtensions::phraseRefusal() ? '/phrase' : '/ids')]);
            }

            throw match ($code) {
                403 => new NotAllowed($sentence, 403),
                409 => new Save($sentence, 409),
                default => self::unexpected(task: $task, error: $e),
            };
        } catch (Throwable $e) {
            throw self::unexpected(task: $task, error: $e);
        }

        return $this->answer(data: array_map(static fn (array $result): array => [
            'id' => $result['key'],
            'key' => $result['key'],
            'name' => self::plain(text: $result['name']),
            'status' => $result['status'],
            'message' => self::plain(text: $result['message']),
        ], $results), warnings: $warnings);
    }

    /**
     * An unexpected failure (a lost lock, a database error, an extension's or the system's failure): its details go to
     * the maintenance log, as the screen writes them; the answer says the screen's one sentence.
     *
     * @param string $task The task.
     * @param Throwable $error What was thrown.
     *
     * @since  2.3.0
     */
    private static function unexpected(string $task, Throwable $error): Save
    {
        ClearDataExtensions::logUnexpected(task: 'REST ' . $task, error: $error);

        return new Save(Text::_('COM_ALFA_EXTENSIONS_ERROR_UNEXPECTED'), 500, $error);
    }
}
