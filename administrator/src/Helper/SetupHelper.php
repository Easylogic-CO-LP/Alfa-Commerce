<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 *
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\Setup\CollectSetupChecksEvent;
use Alfa\Component\Alfa\Administrator\Panel\PanelDispatcher;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentWords;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Administrator\Service\Setup\CoreSetupProvider;
use Alfa\Component\Alfa\Administrator\Service\Setup\SetupChecklistStore;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskDocument;
use Alfa\Component\Alfa\Administrator\Setup\SetupCheck;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * The store-setup checklist engine: collect the checks, judge them in the background, read the kept verdict, and keep
 * the `alfa.setup` notification honest.
 *
 * THE VERDICT IS JUDGED BY A JOB, THE PAGES READ WHAT IT KEPT. Each step's answer is derived from what is true when the
 * job runs it ({@see SetupCheck}), never from stored progress, and the job (SetupChecklistJob) keeps the whole
 * checklist (SetupChecklistStore); every administrator page (the component dispatcher), the Dashboard's card and its
 * title tick read that, and no page runs a step. Freshness comes from three directions:
 *
 *   - schedule      - the job is owed every six hours by its own policy, the backstop for changes nothing observes
 *                     (filesystem permissions, manual database edits);
 *   - change        - {@see self::invalidateFor()} from the admin models' save/delete/publish path, and
 *                     {@see self::invalidate()} from plg_system_alfasync when the world outside com_alfa changes
 *                     (storefront menu items, gateway plugins, component params): the kept checklist is marked out of
 *                     date and a run is owed, a product save's a few minutes later so a burst of saves is judged once;
 *   - demand        - the card's "Check again", and a step's one-click fix, owe a run due now, and the card follows it.
 *
 * The steps the merchant ignored are applied when the checklist is read, so ignoring a step or showing it again
 * changes nothing kept. Notification push/clear happens ONLY when the job keeps a checklist, and re-alerts only when
 * the verdict actually transitions; a page can never nag.
 *
 * @since  2.0.0
 */
final class SetupHelper
{
    /**
     * The checklist notification's dedup key.
     *
     * @var string
     * @since  2.0.0
     */
    public const NOTIFICATION_KEY = 'alfa.setup';

    /**
     * Admin entities whose save/delete/publish can flip a detector's answer. The
     * admin models call {@see self::invalidateFor()} with their entity name; anything
     * outside this set costs nothing.
     *
     * @var string[]
     * @since  2.0.0
     */
    public const WATCHED_ENTITIES = [
        'payment',
        'shipment',
        'tax',
        'category',
        'item',
        'formfield',
        'formfieldgroup',
        'series',
        'currency',
        // The customer cancel: the status in its role, and the statuses that allow it.
        'orderstatus',
    ];

    /**
     * The shape of a checklist status ({@see self::status()}). A kept checklist of another version is judged again:
     * its rows mean something else.
     *
     * @var int
     * @since  3.0.0
     */
    public const STATUS_VERSION = 5;

    /**
     * The `#__alfa_meta` row that holds the steps the merchant ignored: a JSON list of their identities
     * (`group/element:check id`, the key of {@see self::checks()}). Per site, beside the shop's data and outside its
     * Options, so a reset of the Options keeps it.
     *
     * @var string
     * @since  3.0.0
     */
    public const IGNORED_META = 'setup.ignored';

    /**
     * The checklist as its job last kept it, the steps the merchant ignored applied as they stand now. Nothing is run:
     * a checklist never kept answers with no step and owes its first run.
     *
     * Shape:
     *   version   int     - the shape's version
     *   generated string  - when the job kept it (UTC), null when it never did
     *   checks    array[] - {id, tier, label, reason, reason_args, note, cta, tour, priority, state, provisionable,
     *                        choices, owner_group, owner_name, ignorable, ignored}, priority DESC
     *   counts    array   - total/done/required/required_missing/recommended_missing/
     *                        optional_missing/ignored; an ignored step is counted in `ignored` only
     *   signature string  - md5 over id:state:ignored triples (transition detection)
     *
     * Rows carry language KEYS, not translated strings; one kept checklist serves every administrator language;
     * renderers translate.
     *
     * @param bool $fresh True to owe a run due now as well ("Check again", a fix just made): the checklist read is
     *                    still the kept one, and the card follows the run.
     *
     * @return array The status shape above.
     *
     * @since  2.0.0
     */
    public static function status(bool $fresh = false): array
    {
        if ($fresh) {
            self::checkAgain();
        }

        $store = new SetupChecklistStore();
        $summary = $store->summary();

        if ($summary === null || (int) ($summary['version'] ?? 0) !== self::STATUS_VERSION) {
            // Never kept, or kept in another shape: its first run is owed (a run waiting is joined).
            if (!$fresh) {
                self::owe();
            }

            return self::shaped(rows: [], generated: null);
        }

        return self::shaped(rows: $store->rows(section: SetupChecklistStore::SECTION)['rows'], generated: (string) ($summary['finished_at'] ?? ''));
    }

    /**
     * Rows as the job kept them, made a checklist status: the ignored steps applied, the counts, the order and the
     * signature (see status()).
     *
     * @param list<array> $rows The kept rows, one a step.
     * @param string|null $generated When they were kept, null for never.
     *
     * @since  3.0.0
     */
    public static function shaped(array $rows, ?string $generated): array
    {
        $counts = [
            'total' => 0,
            'done' => 0,
            'required' => 0,
            'required_missing' => 0,
            'recommended_missing' => 0,
            'optional_missing' => 0,
            'ignored' => 0,
        ];

        // The steps the merchant ignored. The tier decides whether an ignore applies, each time: a step whose tier
        // becomes required is counted as required while it is, its ignore kept for when it is not.
        $ignoredSet = array_flip(self::ignored());

        foreach ($rows as &$row) {
            $identity = (string) ($row['owner_group'] ?? '') . '/' . (string) ($row['owner_name'] ?? '') . ':' . (string) ($row['id'] ?? '');
            $row['ignored'] = isset($ignoredSet[$identity]) && !empty($row['ignorable']);

            if ($row['ignored']) {
                $counts['ignored']++;

                continue;
            }

            $counts['total']++;
            $counts['required'] += ($row['tier'] ?? '') === SetupCheck::TIER_REQUIRED ? 1 : 0;

            if (($row['state'] ?? '') === SetupCheck::STATE_PASS) {
                $counts['done']++;
            } elseif (isset($counts[($row['tier'] ?? '') . '_missing'])) {
                $counts[$row['tier'] . '_missing']++;
            }
        }

        unset($row);

        usort($rows, static fn (array $a, array $b): int => (int) ($b['priority'] ?? 0) <=> (int) ($a['priority'] ?? 0));

        $pairs = array_map(static fn (array $row): string => $row['id'] . ':' . $row['state'] . ':' . (int) $row['ignored'], $rows);

        return [
            'version' => self::STATUS_VERSION,
            'generated' => $generated,
            'checks' => $rows,
            'counts' => $counts,
            'signature' => md5(implode('|', $pairs)),
        ];
    }

    /**
     * One step judged now, as the job keeps it: its answer, the words of its reason with their values, its note and
     * the facts the card needs; never whether it is ignored, which is read with the checklist. A step whose probe threw
     * is kept as not checked ({@see self::failedRow()}).
     *
     * @param SetupCheck $check The step.
     *
     * @return array{id: string, tier: string, label: string, reason: string, reason_args: array, note: mixed, cta: string, tour: string, priority: int, state: string, provisionable: bool, choices: array, owner_group: string, owner_name: string, ignorable: bool}
     *
     * @since  3.0.0
     */
    public static function checkRow(SetupCheck $check): array
    {
        $state = $check->run();

        if ($check->failure() !== null) {
            return self::failedRow(check: $check, failure: $check->failure());
        }

        $reasonArgs = $state === SetupCheck::STATE_PASS ? [] : $check->reasonArgumentsNow();

        return [
            'id' => $check->id,
            'tier' => $check->tier,
            'label' => $check->label,
            'reason' => $state === SetupCheck::STATE_PASS ? $check->reason : $check->reasonFor(arguments: $reasonArgs),
            'reason_args' => $reasonArgs,
            'note' => $check->noteNow(),
            'cta' => $check->cta,
            'tour' => $check->tour,
            'priority' => $check->priority,
            'state' => $state,
            'provisionable' => $check->canProvision(),
            // What the auto-fix must be told before it runs (e.g. which menu).
            'choices' => $check->canProvision() ? $check->choices() : [],
            'owner_group' => (string) ($check->metadata['owner_group'] ?? ''),
            'owner_name' => (string) ($check->metadata['owner_name'] ?? ''),
            'ignorable' => $check->ignorable(),
        ];
    }

    /**
     * A step that could not be judged, as the job keeps it: its probe threw, or reading its row did (a plugin's step
     * among them). It answers warn, never pass, so a required one counts as not done; its reason says it could not be
     * checked and why, in short; it offers no fix; and the failure is logged with the step's owner. The other steps are
     * judged as usual.
     *
     * @param SetupCheck $check The step.
     * @param Throwable $failure What failed.
     *
     * @return array<string, mixed> The row, as checkRow() answers it.
     *
     * @since  3.0.0
     */
    public static function failedRow(SetupCheck $check, Throwable $failure): array
    {
        $owner = (string) ($check->metadata['owner_group'] ?? '') . '/' . (string) ($check->metadata['owner_name'] ?? '');
        Log::add('SetupHelper: the setup step ' . $owner . ':' . $check->id . ' could not be checked: ' . $failure::class . ': ' . ErrorText::of($failure), Log::WARNING, 'com_alfa.setup');

        return [
            'id' => $check->id,
            'tier' => $check->tier,
            'label' => $check->label,
            'reason' => 'COM_ALFA_SETUP_CHECK_FAILED',
            'reason_args' => [TaskDocument::shortError(error: ErrorText::of($failure))],
            'note' => '',
            'cta' => $check->cta,
            'tour' => $check->tour,
            'priority' => $check->priority,
            'state' => SetupCheck::STATE_WARN,
            'provisionable' => false,
            'choices' => [],
            'owner_group' => (string) ($check->metadata['owner_group'] ?? ''),
            'owner_name' => (string) ($check->metadata['owner_name'] ?? ''),
            'ignorable' => $check->ignorable(),
        ];
    }

    /**
     * Every step of the checklist, core's and every plugin's, by identity (`owner_group/owner_name:check_id`): what
     * the job runs.
     *
     * @return array<string, SetupCheck>
     *
     * @since  3.0.0
     */
    public static function checks(): array
    {
        return self::collect();
    }

    /**
     * Bring the `alfa.setup` notification in line with the kept checklist: what the job does when it keeps one.
     *
     * @since  3.0.0
     */
    public static function follow(): void
    {
        $summary = (new SetupChecklistStore())->summary();

        if ($summary !== null) {
            self::applyNotification(status: ['counts' => ['required_missing' => (int) ($summary['required_missing'] ?? 0)]]);
        }
    }

    /**
     * Something outside the models changed what a step may answer (a storefront menu item, a gateway plugin, the
     * component's Options, Clear everything): the kept checklist is marked out of date and a run is owed. Cheap and
     * safe to call optimistically: one write and one ask of the job, after the change's commit.
     *
     * @since  2.0.0
     */
    public static function invalidate(): void
    {
        SetupChecklistStore::changed();
    }

    /**
     * Mark the checklist out of date IF this admin entity can flip a detector, and owe a run: a product's save owes
     * it a few minutes later, so a burst of product saves is judged by one run; any other watched entity's save owes
     * it now. The admin models call this on every successful save/delete/publish with their `$alfaEntity`; the set
     * membership keeps order saves and other hot paths at zero cost.
     *
     * @param string $entity The model's entity name, e.g. `payment`.
     *
     * @since  2.0.0
     */
    public static function invalidateFor(string $entity): void
    {
        if (\in_array($entity, self::WATCHED_ENTITIES, true)) {
            SetupChecklistStore::changed(minutes: $entity === 'item' ? SetupChecklistStore::PRODUCT_SAVE_MINUTES : 0);
        }
    }

    /**
     * Ambient tick for the component dispatcher: one read of the kept checklist's summary, owing its first run when
     * none was kept (or one of another shape), and never let checklist housekeeping touch the page.
     *
     * @since  2.0.0
     */
    public static function sync(): void
    {
        try {
            $summary = (new SetupChecklistStore())->summary();

            if ($summary === null || (int) ($summary['version'] ?? 0) !== self::STATUS_VERSION) {
                self::owe();
            }
        } catch (Throwable $e) {
            Log::add('SetupHelper: ambient sync failed: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.setup');
        }
    }

    /**
     * Owe a run of the checklist's job, due now, as the card's "Check again" and a fix do: a run waiting is joined
     * (SetupChecklistStore::checkNow(), the REST API's Check again too). Logged, never the caller's failure.
     *
     * @since  3.0.0
     */
    public static function checkAgain(): void
    {
        try {
            SetupChecklistStore::checkNow();
        } catch (Throwable $e) {
            Log::add('SetupHelper: the checklist could not be queued: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.setup');
        }
    }

    /**
     * Owe a run of the checklist's job (a run waiting is joined). Logged, never the caller's failure.
     *
     * @since  3.0.0
     */
    private static function owe(): void
    {
        try {
            SetupChecklistStore::owe();
        } catch (Throwable $e) {
            Log::add('SetupHelper: the checklist could not be queued: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.setup');
        }
    }

    /**
     * Merge key/value pairs into com_alfa's extension params: fresh read, merge,
     * write, so concurrent editors lose at most their own keys. The in-request
     * ComponentHelper registry is refreshed best-effort so later reads in the same
     * request see the new values.
     *
     * @param array<string, scalar> $pairs The params to set.
     *
     *
     * @since  2.0.0
     */
    public static function mergeParams(array $pairs): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $element = 'com_alfa';
        $type = 'component';

        $query = $db->getQuery(true)
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('element') . ' = :element')
            ->bind(':type', $type, ParameterType::STRING)
            ->bind(':element', $element, ParameterType::STRING);

        $current = json_decode((string) $db->setQuery($query, 0, 1)->loadResult(), true);
        $params = json_encode(array_merge(\is_array($current) ? $current : [], $pairs));

        $query = $db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('params') . ' = :params')
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('element') . ' = :element')
            ->bind(':params', $params, ParameterType::STRING)
            ->bind(':type', $type, ParameterType::STRING)
            ->bind(':element', $element, ParameterType::STRING);

        $db->setQuery($query)->execute();

        try {
            $registry = ComponentHelper::getParams('com_alfa');

            foreach ($pairs as $key => $value) {
                $registry->set($key, $value);
            }
        } catch (Throwable) {
            // Per-request convenience only; the DB row is the truth.
        }
    }

    /**
     * The site's published CONTENT languages as a lang_code => sef map, or [] on a
     * monolingual site (one published language means per-language routing is
     * meaningless). Detection and provisioning share this so "reachable" always
     * means the same thing.
     *
     * @return array<string, string> e.g. ['el-GR' => 'el', 'en-GB' => 'en'].
     *
     * @since  2.0.0
     */
    public static function contentLanguages(): array
    {
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select($db->quoteName(['lang_code', 'sef']))
                ->from($db->quoteName('#__languages'))
                ->where($db->quoteName('published') . ' = 1');

            $rows = (array) $db->setQuery($query)->loadObjectList();

            if (\count($rows) < 2) {
                return [];
            }

            $map = [];

            foreach ($rows as $row) {
                $map[(string) $row->lang_code] = (string) $row->sef;
            }

            return $map;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * The menu item ids the setup checklist itself created: the ONLY menu rows any
     * future cleanup may touch. Read fresh from the params row, not the per-request
     * registry, because provisioning tracks ids in the same request that reads them.
     *
     * @return int[]
     *
     * @since  2.0.0
     */
    public static function createdMenuIds(): array
    {
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $element = 'com_alfa';
            $type = 'component';

            $query = $db->getQuery(true)
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = :type')
                ->where($db->quoteName('element') . ' = :element')
                ->bind(':type', $type, ParameterType::STRING)
                ->bind(':element', $element, ParameterType::STRING);

            $params = json_decode((string) $db->setQuery($query, 0, 1)->loadResult(), true);
            $ids = json_decode((string) ($params['setup_created_menu_ids'] ?? '[]'), true);

            return \is_array($ids) ? array_values(array_map('intval', $ids)) : [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Run one check's auto-fix. The check must exist and declare a provisioner;
     * whatever it creates, the verdict is judged again at once by the checklist's job
     * (owed due now, the card following it): success is the DETECTOR flipping, never
     * the provisioner's word.
     *
     * @param string $checkId The check id, e.g. `storefront.menu`.
     * @param array<string, string> $answers The merchant's answers to the check's own questions, by name: each a value
     *                                       of the question's list, kept as a command word (letters, digits, _ . -).
     *
     * @return array{ok: bool, error: string, unknown: bool, refusal: Refusal|null} unknown when no step of the
     *                                                                              checklist with a fix has the id;
     *                                                                              error what the card prints; refusal
     *                                                                              when the fix said no in its own
     *                                                                              words, null when it failed (the
     *                                                                              reason is logged).
     *
     * @since  2.0.0
     */
    public static function provision(string $checkId, array $answers = []): array
    {
        $filter = InputFilter::getInstance();
        $answers = array_map(static fn ($answer): string => (string) $filter->clean((string) $answer, 'CMD'), $answers);

        foreach (self::collect() as $check) {
            if ($check->id !== $checkId || !$check->canProvision()) {
                continue;
            }

            try {
                $check->runProvision($answers);
                SetupChecklistStore::markStale();
                self::checkAgain();

                return ['ok' => true, 'error' => '', 'unknown' => false, 'refusal' => null];
            } catch (Throwable $e) {
                // Whatever half-happened, the next run must look again.
                SetupChecklistStore::markStale();
                self::checkAgain();
                Log::add('SetupHelper: provision ' . $checkId . ' failed: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.setup');

                $words = DocumentWords::refused($e);

                return ['ok' => false, 'error' => ErrorText::of($e), 'unknown' => false, 'refusal' => match (true) {
                    $e instanceof RefusedException => $e->refusal,
                    $words !== '' => new Refusal(code: 'refused', sentence: $words, status: Refusal::CONFLICT),
                    default => null,
                }];
            }
        }

        return ['ok' => false, 'error' => 'No provisionable check: ' . $checkId, 'unknown' => true, 'refusal' => null];
    }

    /**
     * The identities of the steps the merchant ignored (`group/element:check id`), as stored.
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    public static function ignored(): array
    {
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $name = self::IGNORED_META;
            $query = $db->getQuery(true)
                ->select($db->quoteName('value'))
                ->from($db->quoteName('#__alfa_meta'))
                ->where($db->quoteName('name') . ' = :name')
                ->bind(':name', $name, ParameterType::STRING);
            $stored = json_decode((string) $db->setQuery($query)->loadResult(), true);
        } catch (Throwable) {
            return [];
        }

        return \is_array($stored) ? array_values(array_unique(array_filter($stored, static fn ($value): bool => \is_string($value) && $value !== ''))) : [];
    }

    /**
     * Ignore one step of the checklist: a recommended or optional step that is not done. A required step is never
     * ignored, and a done step has nothing to ignore.
     *
     * @param string $owner The step's owner, `group.element` (`core.com_alfa` for core's steps).
     * @param string $checkId The step's id, e.g. `mail.configured`.
     *
     * @return array{ok: bool, error: string} The error is a language key.
     *
     * @since  3.0.0
     */
    public static function ignore(string $owner, string $checkId): array
    {
        $identity = self::identity(owner: $owner, checkId: $checkId);
        $check = $identity === '' ? null : (self::collect()[$identity] ?? null);

        if ($check === null) {
            return ['ok' => false, 'error' => 'COM_ALFA_SETUP_IGNORE_UNKNOWN'];
        }

        if (!$check->ignorable()) {
            return ['ok' => false, 'error' => 'COM_ALFA_SETUP_IGNORE_REQUIRED'];
        }

        // Done as the kept checklist judged it: the step is not run in the request.
        foreach (self::status()['checks'] as $row) {
            if ((string) $row['owner_group'] . '/' . (string) $row['owner_name'] . ':' . (string) $row['id'] === $identity && $row['state'] === SetupCheck::STATE_PASS) {
                return ['ok' => false, 'error' => 'COM_ALFA_SETUP_IGNORE_DONE'];
            }
        }

        return self::changeIgnored(static fn (array $identities): array => array_merge($identities, [$identity]));
    }

    /**
     * Show an ignored step again. Any stored identity is removed, whether its step is on the checklist or not: a step
     * whose plugin has gone can still be taken off the list.
     *
     * @param string $owner The step's owner, `group.element`.
     * @param string $checkId The step's id.
     *
     * @return array{ok: bool, error: string} The error is a language key.
     *
     * @since  3.0.0
     */
    public static function showAgain(string $owner, string $checkId): array
    {
        $identity = self::identity(owner: $owner, checkId: $checkId);

        return self::changeIgnored(static fn (array $identities): array => array_values(array_diff($identities, [$identity])));
    }

    /**
     * A step's identity from its owner as the card names it (`group.element`) and its id: the key of
     * {@see self::collect()}. '' when the owner names no group and element.
     *
     * @param string $owner `group.element`.
     * @param string $checkId The step's id.
     *
     *
     * @since  3.0.0
     */
    private static function identity(string $owner, string $checkId): string
    {
        $parts = explode('.', $owner, 2);

        return \count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '' && $checkId !== ''
            ? $parts[0] . '/' . $parts[1] . ':' . $checkId
            : '';
    }

    /**
     * Change the ignored list in one transaction: the row is read locked (SELECT ... FOR UPDATE), so two
     * administrators who press at once change it one after the other and neither loses the other's choice, then
     * written again (removed when the list is empty). A read that fails refuses the change and writes nothing, so it
     * never replaces the list; a stored value that is not a list is read as an empty one and written as a list.
     *
     * @param callable $change fn(list<string> $identities): list<string>, the list as it is to be.
     *
     * @return array{ok: bool, error: string} The error is a language key.
     *
     * @since  3.0.0
     */
    private static function changeIgnored(callable $change): array
    {
        /** @var DatabaseDriver $db */
        $db = Factory::getContainer()->get(DatabaseDriver::class);
        $where = $db->quoteName('name') . ' = ' . $db->quote(self::IGNORED_META);

        $db->transactionStart(true);

        try {
            $read = $db->getQuery(true)
                ->select($db->quoteName('value'))
                ->from($db->quoteName('#__alfa_meta'))
                ->where($where);
            $stored = $db->setQuery((string) $read . ' FOR UPDATE')->loadResult();
            $identities = $stored === null ? [] : json_decode((string) $stored, true);

            // A stored value that is not a list is read as no step ignored, as the evaluation reads it, and the
            // change writes a list again: only a read that fails refuses.
            if (!\is_array($identities)) {
                Log::add('SetupHelper: the stored list of ignored setup steps was not a list; it is read as empty.', Log::WARNING, 'com_alfa.setup');
                $identities = [];
            }

            $identities = array_values(array_unique(array_filter(
                $change(array_values(array_filter($identities, static fn ($value): bool => \is_string($value) && $value !== ''))),
                static fn ($value): bool => \is_string($value) && $value !== '',
            )));

            $db->setQuery($db->getQuery(true)->delete($db->quoteName('#__alfa_meta'))->where($where))->execute();

            if ($identities !== []) {
                // A variable, not an inline expression: insertObject() takes the row by reference.
                $row = (object) ['name' => self::IGNORED_META, 'value' => json_encode($identities, JSON_UNESCAPED_SLASHES)];
                $db->insertObject('#__alfa_meta', $row);
            }

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);
            Log::add('SetupHelper: the ignored setup steps were not changed (' . $e::class . ').', Log::WARNING, 'com_alfa.setup');

            return ['ok' => false, 'error' => 'COM_ALFA_SETUP_IGNORE_NOT_SAVED'];
        }

        // Nothing kept changes: the ignored steps are applied when the checklist is read.
        return ['ok' => true, 'error' => ''];
    }

    /**
     * Collect every check: core's first (in the event's constructor), then every
     * listener's on the shared dispatcher, in one isolated dispatch after the `alfa`
     * platform group is imported; a listener that throws is skipped (logged in
     * com_alfa.plugins, and named in com_alfa.setup). Each plugin's check is owned by the contributor it names to
     * CollectSetupChecksEvent::add() (group.element, attribution only).
     *
     * @return array<string, SetupCheck> Keyed `owner_group/owner_name:check_id`.
     *
     * @since  2.0.0
     */
    private static function collect(): array
    {
        // Core's checks first, owned by core.com_alfa, in the event before any plugin is asked (its constructor).
        $event = new CollectSetupChecksEvent(CollectSetupChecksEvent::NAME, ['coreChecks' => (new CoreSetupProvider())->checks()]);
        $skipped = [];

        // Every listener on the shared dispatcher (broadcast, a display phase, isolated), the
        // platform group imported first (a plugin that cannot import is logged and the others are imported); each
        // check names its plugin.
        $plugins = AlfaPluginHelper::get();
        $plugins->importGroup(PanelDispatcher::PLATFORM_GROUP);

        foreach ($plugins->dispatchIsolated($event) as $failure) {
            $skipped[] = $failure->listener . ' (' . ErrorText::of($failure->error) . ')';
        }

        if ($skipped !== []) {
            Log::add(
                entry:    'SetupHelper: skipped broken setup contributors: ' . implode('; ', $skipped),
                priority: Log::WARNING,
                category: 'com_alfa.setup',
            );
        }

        // Composite identity, first registration wins: ids are shared vocabulary and
        // two owners may legitimately declare the same one.
        $indexed = [];

        foreach ($event->getChecks() as $check) {
            $owner = ($check->metadata['owner_group'] ?? '') . '/' . ($check->metadata['owner_name'] ?? '');
            $key = $owner . ':' . $check->id;

            if ($check->id !== '' && !isset($indexed[$key])) {
                $indexed[$key] = $check;
            }
        }

        return $indexed;
    }

    /**
     * Reconcile the `alfa.setup` notification with a checklist the job just kept.
     *
     * Transitions only: all required steps done -> hard-clear (a fluctuating live
     * state must not fill history); missing count UNCHANGED -> content refresh that
     * preserves read state (no nag); count CHANGED -> constant re-alert, because the
     * situation the merchant read about is no longer the situation.
     *
     * @param array $status The kept checklist's counts (required_missing among them).
     *
     *
     * @since  2.0.0
     */
    private static function applyNotification(array $status): void
    {
        try {
            $missing = (int) ($status['counts']['required_missing'] ?? 0);

            if ($missing === 0) {
                if (NotificationHelper::exists(self::NOTIFICATION_KEY)) {
                    NotificationHelper::clear(dedupKey: self::NOTIFICATION_KEY, hard: true);
                }

                return;
            }

            $title = NotificationText::of('COM_ALFA_NOTIFY_SETUP_TITLE', $missing);

            NotificationHelper::push(
                dedupKey: self::NOTIFICATION_KEY,
                title: $title,
                options: [
                    'group' => NotificationHelper::GROUP_SETUP,
                    'severity' => 'warning',
                    'message' => NotificationText::of('COM_ALFA_NOTIFY_SETUP_MESSAGE'),
                    // The administrator's address as it is, as every notice gives it: the job that raises this runs
                    // under whatever ticked it, a storefront page or the console among them, whose router is not the
                    // administrator's.
                    'url' => 'index.php?option=com_alfa&view=dashboard',
                    'dismissible' => false,
                    // Re-alert only on a real transition; an unchanged verdict keeps
                    // its read state and stays quiet.
                    'constant' => self::storedTitle() !== [$title->key, $title->args],
                    'link' => ['action' => 'alfa.tools', 'asset' => 'com_alfa'],
                ],
            );
        } catch (Throwable $e) {
            Log::add('SetupHelper: notification reconcile failed: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.setup');
        }
    }

    /**
     * Render the setup card: the SINGLE render path, used by the Dashboard view on
     * page load and by the refresh endpoint, so the two can never drift (the
     * notifications badge convention). The card says where the kept checklist stands
     * (checked when, checking now, out of date, failed), and while the job runs the
     * card asks for itself again until it ends.
     *
     * @param bool $fresh True to owe a run of the checklist due now ("Check again",
     *                    the card refreshed after a step was dealt with); the card shows
     *                    the kept checklist and follows the run.
     *
     * @return string The rendered `setup.card` layout.
     *
     * @since  2.0.0
     */
    public static function renderCard(bool $fresh = false): string
    {
        $status = self::status($fresh);
        $uids = array_values(array_filter(array_map(
            static fn (array $row): string => (string) ($row['tour'] ?? ''),
            $status['checks'] ?? [],
        )));

        return LayoutHelper::render(
            'setup.card',
            [
                'status' => $status,
                // Where the kept checklist stands: its state, when it was kept, the run following it.
                'stored' => (new SetupChecklistStore())->status(),
                'tours' => self::tourAvailability($uids),
                'state' => self::cardState(),
                // Decided per viewer at render time; status() is kept for everyone. A
                // one-click fix creates site menu items, so it is a Super User's
                // (SetupController::provision refuses anyone else).
                'canProvision' => (bool) Factory::getApplication()->getIdentity()?->authorise('core.admin', 'com_alfa'),
            ],
            null,
            ['component' => 'com_alfa', 'client' => 1],
        );
    }

    /**
     * Which of the given guided-tour uids actually exist (published) and whether the
     * CURRENT user has already completed or skipped each: drives the tour-first
     * button flip on checklist rows. With no tours, an empty answer
     * simply renders plain CTAs: the card degrades, never breaks.
     *
     * @param string[] $uids Tour uids (`com_alfa.*`).
     *
     * @return array<string, array{id: int, seen: bool}> Keyed by uid; absent = no such tour.
     *
     * @since  2.0.0
     */
    public static function tourAvailability(array $uids): array
    {
        $uids = array_values(array_unique(array_filter($uids)));

        if ($uids === []) {
            return [];
        }

        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select($db->quoteName(['id', 'uid']))
                ->from($db->quoteName('#__guidedtours'))
                ->whereIn($db->quoteName('uid'), $uids, ParameterType::STRING)
                ->where($db->quoteName('published') . ' = 1');

            $tours = (array) $db->setQuery($query)->loadObjectList();

            if ($tours === []) {
                return [];
            }

            // Per-user tour outcomes, the 5.2 autostart state: profile keys
            // `guidedtour.id.<id>` holding {"state":"completed|skipped|delayed",...}.
            $userId = (int) (Factory::getApplication()->getIdentity()->id ?? 0);
            $seen = [];

            if ($userId > 0) {
                $like = 'guidedtour.id.%';
                $query = $db->getQuery(true)
                    ->select($db->quoteName(['profile_key', 'profile_value']))
                    ->from($db->quoteName('#__user_profiles'))
                    ->where($db->quoteName('user_id') . ' = :user')
                    ->where($db->quoteName('profile_key') . ' LIKE :like')
                    ->bind(':user', $userId, ParameterType::INTEGER)
                    ->bind(':like', $like, ParameterType::STRING);

                foreach ((array) $db->setQuery($query)->loadObjectList() as $row) {
                    $tourId = (int) substr((string) $row->profile_key, \strlen('guidedtour.id.'));
                    $state = (string) (json_decode((string) $row->profile_value, true)['state'] ?? '');

                    if ($tourId > 0 && \in_array($state, ['completed', 'skipped'], true)) {
                        $seen[$tourId] = true;
                    }
                }
            }

            $availability = [];

            foreach ($tours as $tour) {
                $availability[(string) $tour->uid] = [
                    'id' => (int) $tour->id,
                    'seen' => !empty($seen[(int) $tour->id]),
                ];
            }

            return $availability;
        } catch (Throwable) {
            // No tours table / no user: plain CTAs.
            return [];
        }
    }

    /**
     * The current user's card presentation state: 'open' or 'collapsed'. Stored in
     * `#__user_profiles` (NOT localStorage: it must survive browsers and machines,
     * and a colleague's dismissal must not hide the card from everyone).
     *
     * @return string 'open' | 'collapsed'.
     *
     * @since  2.0.0
     */
    public static function cardState(): string
    {
        try {
            $userId = (int) (Factory::getApplication()->getIdentity()->id ?? 0);

            if ($userId <= 0) {
                return 'open';
            }

            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $key = 'alfa.setup.card';
            $query = $db->getQuery(true)
                ->select($db->quoteName('profile_value'))
                ->from($db->quoteName('#__user_profiles'))
                ->where($db->quoteName('user_id') . ' = :user')
                ->where($db->quoteName('profile_key') . ' = :key')
                ->bind(':user', $userId, ParameterType::INTEGER)
                ->bind(':key', $key, ParameterType::STRING);

            return $db->setQuery($query)->loadResult() === 'collapsed' ? 'collapsed' : 'open';
        } catch (Throwable) {
            return 'open';
        }
    }

    /**
     * Persist the current user's card state.
     *
     * @param string $state 'open' | 'collapsed' (anything else is coerced to 'open').
     *
     *
     * @since  2.0.0
     */
    public static function setCardState(string $state): void
    {
        try {
            $userId = (int) (Factory::getApplication()->getIdentity()->id ?? 0);

            if ($userId <= 0) {
                return;
            }

            $state = $state === 'collapsed' ? 'collapsed' : 'open';
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $key = 'alfa.setup.card';

            $query = $db->getQuery(true)
                ->delete($db->quoteName('#__user_profiles'))
                ->where($db->quoteName('user_id') . ' = :user')
                ->where($db->quoteName('profile_key') . ' = :key')
                ->bind(':user', $userId, ParameterType::INTEGER)
                ->bind(':key', $key, ParameterType::STRING);
            $db->setQuery($query)->execute();

            // A variable, not an inline expression: insertObject() takes the row by
            // reference and PHP 8 fatals on a temporary.
            $row = (object) [
                'user_id' => $userId,
                'profile_key' => $key,
                'profile_value' => $state,
                'ordering' => 1,
            ];

            $db->insertObject('#__user_profiles', $row);
        } catch (Throwable $e) {
            Log::add('SetupHelper: card state save failed: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.setup');
        }
    }

    /**
     * The currently stored checklist notification title, for transition detection: its key and parameters, compared
     * as such (the stored text is a snapshot in the shop's default administrator language).
     *
     * @return array{0: string, 1: list<mixed>} ['', []] when no row carries the key.
     *
     * @since  2.0.0
     */
    private static function storedTitle(): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $key = self::NOTIFICATION_KEY;
        $query = $db->getQuery(true)
            ->select($db->quoteName(['title_key', 'text_args']))
            ->from($db->quoteName('#__alfa_notifications'))
            ->where($db->quoteName('dedup_key') . ' = :key')
            ->bind(':key', $key, ParameterType::STRING);

        $row = $db->setQuery($query, 0, 1)->loadObject();

        return $row === null ? ['', []] : [(string) $row->title_key, NotificationText::arguments(row: $row)['title'] ?? []];
    }
}
