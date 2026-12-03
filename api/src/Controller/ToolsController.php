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
use Alfa\Component\Alfa\Administrator\Helper\ToolButton;
use Alfa\Component\Alfa\Administrator\Helper\ToolRegistry;
use Alfa\Component\Alfa\Administrator\Plugin\PluginAction;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;
use RuntimeException;

/**
 * The tools of the Tools screen and of the Background screen's toolbar, core's and the extensions', over the REST API,
 * with the screens' permission (Use Maintenance Tools) and through the registry their buttons run (ToolRegistry):
 *
 * - GET v1/alfa/tools: every tool as its card shows it: the action and its owner (group/name; core's is
 *   core/com_alfa), its title, button, description, notice and status, its tab (surface), how it runs (single, chunked,
 *   or page: a page of its own, never run here), whether it changes the shop (mutates), whether it can run now
 *   (enabled) and the question its button asks first (confirm);
 * - POST v1/alfa/tools/run {"action", "owner"?, "once", "data"?}: a single tool, run: its message, and refresh;
 * - POST v1/alfa/tools/plan {"action", "owner"?, "once", "data"?}: a chunked tool's work sized: its total; a tool that
 *   queued a job answers 202 with the job (Location naming the task, v1/alfa/tasks/{id}), whose own work follows;
 * - POST v1/alfa/tools/chunk {"action", "owner"?, "once", "offset", "data"?}: one step from offset (0 first, then the
 *   step's next): processed, next, total, done (no more steps), message, refresh.
 *
 * A tool that changes the shop asks once, a key of the caller's own, on every request (a plan and each chunk
 * included): a request repeated with a key already used runs nothing (409 at /once), as the screens' buttons send a
 * fresh key each time. A tool no one lists is refused at /action, a tool that cannot run now (disabled) 409, and a
 * failure the tool reports 409 with its own sentence.
 *
 * @since  2.3.0
 */
class ToolsController extends ApiController
{
    use HasApiGuards;

    /**
     * The content type of the item.
     *
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'tools';

    /**
     * What each task asks: Use Maintenance Tools, as the screens and their buttons.
     *
     * @param string $task The task.
     *
     * @since  2.3.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'displayList', 'run', 'plan', 'chunk' => ApiTaskAccess::asks(TaskAccess::TOOLS_PERMISSION),
            default => null,
        };
    }

    /**
     * Every tool, as the screens list them: by tab, the higher priority first.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function displayList()
    {
        $tools = array_values(ToolRegistry::actions());
        usort($tools, static fn (PluginAction $a, PluginAction $b): int => [(string) ($a->metadata['surface'] ?? ''), $b->priority] <=> [(string) ($b->metadata['surface'] ?? ''), $a->priority]);

        return $this->answer(data: array_map(self::published(...), $tools));
    }

    /**
     * Run a single tool ({@see ToolRegistry::run()}).
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function run()
    {
        return $this->tool(keys: [], call: static fn (string $action, string $owner, array $data): array => ToolRegistry::run(actionId: $action, data: $data, ownerHint: $owner));
    }

    /**
     * Size a chunked tool's work ({@see ToolRegistry::plan()}); 202 with the job when it queued one.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function plan()
    {
        $job = 0;
        $this->tool(keys: [], call: static function (string $action, string $owner, array $data) use (&$job): array {
            $plan = ToolRegistry::plan(actionId: $action, data: $data, ownerHint: $owner);
            $job = $plan['job'];

            return ['total' => $plan['total'], 'job' => $job > 0 ? $job : null, 'message' => $plan['message']];
        });

        if ($job > 0) {
            // Location before the status: PHP answers 302 for a Location sent while the status is not 201 or 3xx, and
            // the status set after it puts 202 back (the headers go out in the order they were set).
            $this->app->setHeader('Location', TaskDocument::path(id: $job), true);
            $this->app->setHeader('status', '202', true);
        }

        return $this;
    }

    /**
     * One step of a chunked tool ({@see ToolRegistry::step()}).
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function chunk()
    {
        return $this->tool(
            keys: ['offset'],
            call: static fn (string $action, string $owner, array $data, array $body): array => ToolRegistry::step(actionId: $action, offset: (int) $body['offset'], data: $data, ownerHint: $owner),
        );
    }

    /**
     * One tool request: the body read and refused at its pointers, the one-time key asked of a tool that changes the
     * shop, the tool run, and its answer; a refusal of the registry or of the tool answered with its sentence.
     *
     * @param list<string> $keys The body's keys beyond action, owner, once and data.
     * @param callable(string, string, array<string, mixed>, array<string, mixed>): array<string, mixed> $call The run:
     *        given the action, the owner hint, the data and the body, what it answers.
     *
     * @return static
     *
     * @since  2.3.0
     */
    private function tool(array $keys, callable $call)
    {
        $body = $this->bodyObject(example: '{"action": "tasks.prune", "owner": "core/com_alfa", "once": "a key of your own"}');
        $warnings = $this->unknownKeys(body: $body, keys: array_merge(['action', 'owner', 'once', 'data'], $keys), what: 'a tool');
        $action = $body['action'] ?? null;
        $owner = $body['owner'] ?? '';
        $once = $body['once'] ?? null;
        $data = $body['data'] ?? [];
        $refusals = [];

        if (!\is_string($action) || trim($action) === '') {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send the action of a tool GET v1/alfa/tools lists, "tasks.prune".', pointer: '/action');
        }

        if (!\is_string($owner)) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send the group/name GET v1/alfa/tools names for the tool, "core/com_alfa", or leave it out.', pointer: '/owner');
        }

        if ($once !== null && (!\is_string($once) || \strlen($once) > 200)) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send a key of your own for this request, up to 200 characters: a request repeated with the same key is not run again.', pointer: '/once');
        }

        if (!\is_array($data) || ($data !== [] && array_is_list($data))) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send an object of the tool\'s fields, or leave it out.', pointer: '/data');
        }

        if (\in_array('offset', $keys, true) && (!\is_int($body['offset'] ?? null) || $body['offset'] < 0)) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send where this step starts: 0 first, then the last step\'s next.', pointer: '/offset');
        }

        if ($refusals !== []) {
            return $this->refuse(refusals: $refusals);
        }

        $action = trim((string) $action);
        $owner = trim((string) $owner);
        $listed = array_filter(
            ToolRegistry::actions(),
            static fn (PluginAction $tool, string $key): bool => $tool->id === $action && ($owner === '' || str_starts_with($key, $owner . ':')),
            ARRAY_FILTER_USE_BOTH,
        );

        if ($listed === []) {
            return $this->refuse(refusals: [new Refusal(
                code: 'invalid',
                sentence: $owner === '' ? 'no tool ' . $action . ' is listed: send the action of a tool GET v1/alfa/tools lists.'
                    : 'no tool ' . $action . ' of ' . $owner . ' is listed: send the action and the owner of a tool GET v1/alfa/tools lists.',
                pointer: $owner === '' ? '/action' : '/owner',
            )]);
        }

        $tool = array_values($listed)[0];

        // A card whose button opens a page of its own (the price check) runs nothing here: the page is read and acted on
        // at its own address.
        if ((string) ($tool->metadata['link'] ?? '') !== '') {
            return $this->refuse(refusals: [new Refusal(code: 'invalid', sentence: $action . ' is a page of its own, not a tool to run: GET v1/alfa/tools lists it with runs "page".', pointer: '/action')]);
        }

        // The key where the registry's rule reads it, as the screens' buttons post it.
        $this->input->set('once', \is_string($once) ? $once : '');
        $unsafe = ToolRegistry::refusalOf(actionId: $action, ownerHint: $owner, input: $this->input);

        if ($unsafe !== null) {
            return $this->refuse(refusals: [new Refusal(
                code: \is_string($once) && trim($once) !== '' ? 'already_run' : 'invalid',
                sentence: $unsafe . '.',
                pointer: '/once',
                status: \is_string($once) && trim($once) !== '' ? Refusal::CONFLICT : Refusal::INVALID,
            )]);
        }

        try {
            $answer = $call($action, $owner, $data, $body);
        } catch (RuntimeException $e) {
            // The registry's refusal (a tool that cannot run now, 403, is a conflict with its state) or the tool's own
            // failure, in its words: a tool may have done part of its work, so nothing here says nothing was done.
            $code = (int) $e->getCode();

            throw new Save(self::plain(text: ErrorText::of($e)), $code === 403 ? Refusal::CONFLICT : ($code >= 400 && $code < 600 ? $code : 500), $e);
        }

        $owner = self::ownerOf(tool: $tool);

        return $this->answer(data: ['id' => $owner . ':' . $action, 'action' => $action, 'owner' => $owner]
            + array_map(static fn (mixed $value): mixed => \is_string($value) ? self::plain(text: $value) : $value, $answer), warnings: $warnings);
    }

    /**
     * A tool as the API publishes it: what its card shows, in plain words.
     *
     * @param PluginAction $tool The tool.
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    private static function published(PluginAction $tool): array
    {
        $text = static fn (string $key): ?string => ($key = trim($key)) === '' ? null : self::plain(text: Text::_($key));
        $owner = self::ownerOf(tool: $tool);
        $page = (string) ($tool->metadata['link'] ?? '');

        return [
            'id' => $owner . ':' . $tool->id,
            'action' => $tool->id,
            'owner' => $owner,
            'title' => self::plain(text: Text::_($tool->label)),
            'button' => self::plain(text: ToolButton::label($tool)),
            'description' => $text((string) ($tool->metadata['description'] ?? '')),
            'notice' => $text((string) ($tool->metadata['notice'] ?? '')),
            // A finished text, never a language key.
            'status' => trim((string) ($tool->metadata['status'] ?? '')) === '' ? null : self::plain(text: (string) $tool->metadata['status']),
            'surface' => (string) ($tool->metadata['surface'] ?? ''),
            'runs' => $page !== '' ? 'page' : ((bool) ($tool->metadata['chunked'] ?? false) ? 'chunked' : 'single'),
            'mutates' => $tool->mutates,
            'enabled' => $tool->enabled,
            'confirm' => $tool->requires_confirmation ? self::plain(text: Text::_($tool->confirmation_message ?? 'JGLOBAL_CONFIRM_DELETE')) : null,
            'priority' => $tool->priority,
        ];
    }

    /**
     * A tool's owner, group/name.
     *
     * @param PluginAction $tool The tool.
     *
     * @since  2.3.0
     */
    private static function ownerOf(PluginAction $tool): string
    {
        return ($tool->metadata['owner_group'] ?? '') . '/' . ($tool->metadata['owner_name'] ?? '');
    }

    /**
     * A text written for a page (a language string may carry HTML and entities), as plain words.
     *
     * @param string $text The text.
     *
     * @since  2.3.0
     */
    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
