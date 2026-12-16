<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\SetupHelper;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\Setup\SetupChecklistStore;
use Alfa\Component\Alfa\Administrator\Setup\SetupCheck;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;

/**
 * The setup checklist over the REST API, through the code its card runs and with its permissions: the checklist read
 * by anyone who may enter Alfa Commerce (core.manage), as the card; a step ignored, shown again or fixed by a Super
 * User (core.admin), as the card's buttons. Check again is POST v1/alfa/setup/check (ChecksController).
 *
 * @since  3.0.0
 */
class SetupController extends ApiController
{
    use HasApiGuards;

    /**
     * The content type of the answers.
     *
     * @var string
     * @since  3.0.0
     */
    protected $contentType = 'setup';

    /**
     * The view the answers use.
     *
     * @var string
     * @since  3.0.0
     */
    protected $default_view = 'setup';

    /**
     * What each task asks: reading entry to Alfa Commerce, as the card; ignoring, showing again and fixing a step a
     * Super User, as its buttons.
     *
     * @param string $task The task.
     *
     * @since  3.0.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'checklist' => ApiTaskAccess::asks('core.manage'),
            'ignore', 'showAgain', 'provision' => ApiTaskAccess::asks('core.admin'),
            default => null,
        };
    }

    /**
     * GET v1/alfa/setup: the setup checklist as its job last kept it, the ignored steps applied as they stand, as the
     * card shows it. Where it stands: state (never, running, complete, stale, failed), checked_at (UTC), stale_since,
     * the run waiting or running (job, its task), the failure of the last run; the counts (total, done, required and
     * each tier's steps not done, ignored) and ready (no required step left). Then each step, the highest priority
     * first: its id and owner (group.element, as ignore and show-again name it), tier, label, state (pass, warn,
     * fail), the reason it is not done, a note, the screen it opens (link), its guided tour, whether it can be ignored
     * and is, and whether it has a fix (provisionable) with the questions the fix asks (choices). A checklist never
     * kept owes its first run and answers no step.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function checklist()
    {
        return $this->answer(data: $this->said(status: SetupHelper::status()));
    }

    /**
     * POST v1/alfa/setup/ignore {"owner", "check"}: the card's Ignore (SetupHelper::ignore()): a recommended or optional
     * step that is not done leaves its tier and is listed with the ignored ones. Answers the checklist. Refused: a step
     * that is not on the checklist (422 at /check), a required step or a done one (409, the card's sentence).
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function ignore()
    {
        return $this->changeIgnored(change: static fn (string $owner, string $check): array => SetupHelper::ignore(owner: $owner, checkId: $check));
    }

    /**
     * POST v1/alfa/setup/show-again {"owner", "check"}: the card's Show again (SetupHelper::showAgain()): an ignored
     * step goes back to its tier; a step that is not ignored stays as it is. Answers the checklist.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function showAgain()
    {
        return $this->changeIgnored(change: static fn (string $owner, string $check): array => SetupHelper::showAgain(owner: $owner, checkId: $check));
    }

    /**
     * POST v1/alfa/setup/provision {"check", "answers"?}: a step's fix, as the card's Fix it (SetupHelper::provision()),
     * with the answers to the questions the step lists in choices (by name). The checklist's job judges the step again
     * at once, due now; the answer is the checklist as it stands, with that run (job). Refused: a step with no fix of
     * that id (422 at /check), a fix that says no in its own words (409 with them).
     *
     * @return static
     *
     * @throws Save When the fix failed (500, the reason in the log).
     *
     * @since  3.0.0
     */
    public function provision()
    {
        $body = $this->bodyObject(example: '{"check": "storefront.menu", "answers": {"menutype": "mainmenu"}}');
        $warnings = $this->unknownKeys(body: $body, keys: ['check', 'answers'], what: 'a setup fix');
        $check = $body['check'] ?? null;
        $answers = $body['answers'] ?? [];

        if (!\is_string($check) || $check === '') {
            return $this->refuse(refusals: [new Refusal(code: 'invalid', sentence: 'check: send the step\'s id, as GET v1/alfa/setup names it.', pointer: '/check')]);
        }

        if (!\is_array($answers) || array_filter($answers, static fn ($answer): bool => !\is_string($answer)) !== []) {
            return $this->refuse(refusals: [new Refusal(code: 'invalid', sentence: 'answers: send an object of the step\'s questions (choices, by name) and the value chosen for each.', pointer: '/answers')]);
        }

        $result = SetupHelper::provision(checkId: $check, answers: $answers);

        if (!$result['ok']) {
            $refusal = $result['unknown']
                ? new Refusal(code: 'unknown', sentence: 'check: no step of the checklist has a fix with this id.', pointer: '/check')
                : $result['refusal'];

            return $refusal !== null ? $this->refuse(refusals: [$refusal]) : throw new Save(Text::_('COM_ALFA_API_NOT_FINISHED'), 500);
        }

        return $this->answer(data: $this->said(status: SetupHelper::status()), warnings: $warnings);
    }

    /**
     * Ignore a step or show it again, from the request's owner and check, and answer the checklist with the list as
     * it now stands.
     *
     * @param callable(string, string): array{ok: bool, error: string} $change SetupHelper::ignore() or showAgain().
     *
     * @return static
     *
     * @since  3.0.0
     */
    private function changeIgnored(callable $change)
    {
        $body = $this->bodyObject(example: '{"owner": "core.com_alfa", "check": "mail.configured"}');
        $warnings = $this->unknownKeys(body: $body, keys: ['owner', 'check'], what: 'a setup step');
        $refusals = [];

        foreach (['owner' => 'the step\'s owner, group.element (core.com_alfa for core\'s steps)', 'check' => 'the step\'s id'] as $key => $what) {
            if (!\is_string($body[$key] ?? null) || $body[$key] === '') {
                $refusals[] = new Refusal(code: 'invalid', sentence: $key . ': send ' . $what . ', as GET v1/alfa/setup names it.', pointer: '/' . $key);
            }
        }

        if ($refusals !== []) {
            return $this->refuse(refusals: $refusals);
        }

        $result = $change((string) $body['owner'], (string) $body['check']);

        if (!$result['ok']) {
            return $this->refuse(refusals: [$result['error'] === 'COM_ALFA_SETUP_IGNORE_UNKNOWN'
                ? new Refusal(code: 'unknown', sentence: Text::_($result['error']), pointer: '/check')
                : new Refusal(code: 'refused', sentence: Text::_($result['error']), status: Refusal::CONFLICT)]);
        }

        return $this->answer(data: $this->said(status: SetupHelper::status()), warnings: $warnings);
    }

    /**
     * The checklist as the answer carries it, in the reader's language, with where the kept checklist stands.
     *
     * @param array $status SetupHelper::status().
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    private function said(array $status): array
    {
        $stored = (new SetupChecklistStore())->status();
        $job = \is_array($stored['job'] ?? null) ? $stored['job'] : null;
        $counts = (array) ($status['counts'] ?? []);

        return [
            'id' => 1,
            'state' => (string) $stored['state'],
            'checked_at' => $status['generated'] ?? null,
            'stale_since' => $stored['stale_since'] ?? null,
            'job' => $job === null ? null : ['id' => (int) $job['id'], 'state' => (string) $job['state'], 'task' => $this->routeAddress(route: 'v1/alfa/tasks/' . (int) $job['id'])],
            'failure' => (string) $stored['failure'] !== '' ? (string) $stored['failure'] : null,
            'counts' => $counts,
            'ready' => $status['generated'] !== null && (int) ($counts['required_missing'] ?? 0) === 0,
            'steps' => array_map(fn (array $row): array => $this->step(row: $row), (array) ($status['checks'] ?? [])),
        ];
    }

    /**
     * One step in the reader's language, as the card words it, as plain text.
     *
     * @param array $row A row of the checklist (SetupHelper::checkRow()).
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    private function step(array $row): array
    {
        $done = ($row['state'] ?? '') === SetupCheck::STATE_PASS;
        $reason = (string) ($row['reason'] ?? '');
        $reasonArgs = array_map(static fn ($value): string => NotificationText::readParameter($value), (array) ($row['reason_args'] ?? []));
        $note = (string) ($row['note'] ?? '');
        $provisionable = !empty($row['provisionable']);

        return [
            'id' => (string) $row['id'],
            'owner' => (string) ($row['owner_group'] ?? '') . '.' . (string) ($row['owner_name'] ?? ''),
            'tier' => (string) ($row['tier'] ?? ''),
            'label' => self::plain(Text::_((string) ($row['label'] ?? ''))),
            'state' => (string) ($row['state'] ?? ''),
            'reason' => $done || $reason === '' ? null : self::plain($reasonArgs === [] ? Text::_($reason) : Text::sprintf($reason, ...$reasonArgs)),
            'note' => $note === '' ? null : self::plain(Text::_($note)),
            'link' => (string) ($row['cta'] ?? '') !== '' ? (string) $row['cta'] : null,
            'tour' => (string) ($row['tour'] ?? '') !== '' ? (string) $row['tour'] : null,
            'priority' => (int) ($row['priority'] ?? 0),
            'ignorable' => !empty($row['ignorable']),
            'ignored' => !empty($row['ignored']),
            'provisionable' => $provisionable,
            'choices' => $provisionable ? array_map(static fn (array $choice): array => [
                'name' => (string) ($choice['name'] ?? ''),
                'label' => self::plain(Text::_((string) ($choice['label'] ?? ''))),
                'options' => array_map(
                    static fn ($value, $text): array => ['value' => (string) $value, 'text' => NotificationText::readParameter($text)],
                    array_keys((array) ($choice['options'] ?? [])),
                    array_values((array) ($choice['options'] ?? [])),
                ),
            ], (array) ($row['choices'] ?? [])) : [],
        ];
    }

    /**
     * A sentence of the card as plain text.
     *
     * @param string $text The sentence, with its markup.
     *
     * @since  3.0.0
     */
    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
