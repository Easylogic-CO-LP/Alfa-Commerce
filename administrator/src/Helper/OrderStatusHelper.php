<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

defined('_JEXEC') or die;

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\ParameterType;
use RuntimeException;

/**
 * OrderStatusHelper
 *
 * Semantic lookups over `#__alfa_orders_statuses`. Statuses are user-defined
 * (no seeded IDs, no constants) so any code that needs "the brand-new-order
 * status" or "the cancellation family" must ask this helper rather than
 * hardcoding an ID. Admin marks which rows own each role via the role
 * flags in the orderstatus form; OrderstatusModel enforces the invariants:
 *
 *   - is_initial   - singleton: exactly one row across the whole table.
 *   - is_cancelled - multi-row family: any number of rows (Returned,
 *                    Refunded, Cancelled all carry it).
 *   - is_completed - multi-row family: any number of rows (Delivered,
 *                    Picked up, Paid all carry it).
 *   - is_customer_cancel - singleton, optional: one row at most, of the
 *                    cancelled family (the status a customer's cancel
 *                    moves an order to).
 *
 * Hence getInitialId() and getCustomerCancelId() return a single id while
 * getCancelledIds() / getCompletedIds() return arrays; callers that need
 * "is this status in the cancelled family?" should use isCancelled($id)
 * instead of walking the ids list.
 *
 * Results are memoised for the lifetime of the request. Callers that need
 * fresh data after writing should call self::clearCache().
 *
 * @since  1.0.0
 */
class OrderStatusHelper
{
    /**
     * Default ORDER BY column for getAll() and the lookups built on it.
     */
    private const DEFAULT_ORDER_COLUMN = 'ordering';

    /**
     * Request-scoped cache of every status row keyed by id, indexed by
     * the ORDER BY column used to retrieve them. Callers passing
     * different order columns each get their own cached slice so the
     * iteration order matches what they asked for.
     *
     * Shape: ['ordering' => [id => row, ...], 'name' => [id => row, ...]]
     *
     * @var array<string, array<int, object>>
     */
    protected static array $statusesCache = [];

    /**
     * Request-scoped cache of the names customers read, keyed "<status id>|<language tags tried>".
     *
     * @var array<string, string>
     *
     * @since  3.0.0
     */
    private static array $customerNames = [];

    /**
     * Load every status row keyed by id, ordered by the requested column.
     *
     * Memoised per `$orderBy` value for the lifetime of the request.
     * Includes unpublished rows on purpose: an order may still
     * reference a status that's been unpublished, and admin-side
     * activity logging needs the historical name without falling
     * through to a blank cell.
     *
     * @param string|null $orderBy Status column to ORDER BY. Defaults
     *                             to `ordering` when null / empty. The
     *                             column name is wrapped in quoteName()
     *                             so admins can't inject SQL via the
     *                             argument.
     *
     * @return array<int, object> Rows keyed by PK, iteration order
     *                            matching the requested column (with
     *                            `id ASC` as the deterministic
     *                            tiebreaker).
     *
     * @since  1.0.0
     */
    public static function getAll(?string $orderBy = null): array
    {
        $orderColumn = ($orderBy !== null && $orderBy !== '') ? $orderBy : self::DEFAULT_ORDER_COLUMN;

        if (isset(self::$statusesCache[$orderColumn])) {
            return self::$statusesCache[$orderColumn];
        }

        try {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_orders_statuses'))
                ->order($db->quoteName($orderColumn) . ' ASC')
                ->order($db->quoteName('id') . ' ASC');

            $db->setQuery(query: $query);
            $rows = $db->loadObjectList('id') ?: [];
        } catch (Exception $e) {
            Log::add(
                entry:    'OrderStatusHelper::getAll failed: ' . ErrorText::of($e),
                priority: Log::ERROR,
                category: 'com_alfa.orderstatus',
            );
            $rows = [];
        }

        self::$statusesCache[$orderColumn] = $rows;

        return $rows;
    }

    /**
     * Reset the request-scoped cache for every order column.
     *
     * Call after writing to `#__alfa_orders_statuses` so the next
     * lookup re-queries the DB.
     *
     *
     * @since  1.0.0
     */
    public static function clearCache(): void
    {
        self::$statusesCache = [];
        self::$customerNames = [];
    }

    /**
     * The name staff read for a status, in the request's language: "#12" when it has none, or is gone.
     *
     * @param int $statusId The status.
     *
     * @since  3.0.0
     */
    public static function name(int $statusId): string
    {
        $name = trim((string) (AlfaHelper::getOrderStatuses()[$statusId]->name ?? ''));

        return $name !== '' ? $name : '#' . $statusId;
    }

    /**
     * The same name as a parameter of a text that a notice or the order's history keeps ({@see NotificationText}): the
     * name in every content language, so each reader reads it in their own.
     *
     * @param int $statusId The status.
     *
     * @return array{ml: array<string, string>}|string
     *
     * @throws RuntimeException When the names cannot be read ({@see MultilingualHelper::getMultilingualData()}).
     *
     * @since  3.0.0
     */
    public static function nameText(int $statusId): array|string
    {
        $names = array_filter(array_map(
            static fn (array $texts): string => trim((string) ($texts['name'] ?? '')),
            MultilingualHelper::getMultilingualData($statusId, 'id_orderstatus', '#__alfa_orders_statuses'),
        ));

        return $names !== [] ? NotificationText::content($names) : '#' . $statusId;
    }

    /**
     * The name a customer reads for a status, in one language: the customer-facing name the shop gave it in that
     * language, else its internal name in that language; a language that has neither reads the default content
     * language the same way. The internal name stays the administration's.
     *
     * Every surface a customer reads asks this, so the rule lives here alone: the account's orders and its order page,
     * the order-completed page and the {status_customer} token of the status e-mails.
     *
     * @param int $statusId The status.
     * @param string $langTag The language, as Joomla writes it ("el-GR") or as the tables do ("el_gr"); '' for the
     *                        language of the request.
     *
     * @return string '' when the status has no name in either language.
     *
     * @since  3.0.0
     */
    public static function customerName(int $statusId, string $langTag = ''): string
    {
        if ($statusId <= 0) {
            return '';
        }

        $tags = array_values(array_unique([
            $langTag !== '' ? MultilingualHelper::normaliseTag(tag: $langTag) : MultilingualHelper::getCurrentLanguageTag(),
            MultilingualHelper::getDefaultLanguageTag(),
        ]));
        $key = $statusId . '|' . implode(',', $tags);

        if (isset(self::$customerNames[$key])) {
            return self::$customerNames[$key];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $name = '';

        foreach ($tags as $tag) {
            if (!MultilingualHelper::hasLanguageTable(tableName: '#__alfa_orders_statuses', langTag: $tag)) {
                continue;
            }

            $row = $db->setQuery(
                $db->getQuery(true)
                    ->select('*')
                    ->from($db->quoteName('#__alfa_orders_statuses_' . $tag))
                    ->where($db->quoteName('id_orderstatus') . ' = :id')
                    ->bind(':id', $statusId, ParameterType::INTEGER),
            )->loadObject();

            foreach (['name_customer', 'name'] as $column) {
                $value = trim((string) ($row->{$column} ?? ''));

                if ($value !== '') {
                    $name = $value;

                    break 2;
                }
            }
        }

        return self::$customerNames[$key] = $name;
    }

    /**
     * Resolve the ID of the row marked is_initial = 1.
     *
     * Falls back to the lowest-id published row, then to null. The
     * fallback exists so a freshly installed system without a
     * nominated initial status still produces a sensible default for
     * new-order creation; in steady state the cross-row enforcer in
     * OrderstatusModel guarantees exactly one is_initial holder.
     *
     * @return int|null The status PK or null if the table is empty.
     *
     * @since  1.0.0
     */
    public static function getInitialId(): ?int
    {
        return self::resolveRoleId(flag: 'is_initial', allowFallback: true);
    }

    /**
     * Return every status id whose is_cancelled flag is set to 1.
     *
     * The cancellation role is multi-row by design: "Returned",
     * "Refunded", and "Cancelled" can all be in the family. Callers
     * that want to test a single id should prefer isCancelled() over
     * walking this list.
     *
     * @return int[] Status PKs in the cancelled family. Empty array
     *               when no row has been nominated yet.
     *
     * @since  1.0.0
     */
    public static function getCancelledIds(): array
    {
        return self::resolveRoleIds(flag: 'is_cancelled');
    }

    /**
     * Return every status id whose is_completed flag is set to 1.
     *
     * The completed role is multi-row by design: "Delivered",
     * "Picked up", and "Paid" can all be in the family.
     *
     * @return int[] Status PKs in the completed family. Empty array
     *               when no row has been nominated yet.
     *
     * @since  1.0.0
     */
    public static function getCompletedIds(): array
    {
        return self::resolveRoleIds(flag: 'is_completed');
    }

    /**
     * Resolve the ID of the row marked is_customer_cancel = 1: the status an order moves to when its customer
     * cancels it from their account.
     *
     * No fallback: a shop with no row in the role offers its customers no cancel. The row is read as stored, whatever
     * its state; whether a cancel may move an order to it is CustomerCancel::target()'s question.
     *
     * @return int|null The status PK, or null when no row holds the role.
     *
     * @since  3.0.0
     */
    public static function getCustomerCancelId(): ?int
    {
        return self::resolveRoleId(flag: 'is_customer_cancel', allowFallback: false);
    }

    /**
     * Test whether a given status id is the initial status.
     *
     * @param int|null $statusId The status id to test.
     *
     * @return bool True only when $statusId matches the row marked is_initial.
     *
     * @since  1.0.0
     */
    public static function isInitial(?int $statusId): bool
    {
        return self::hasFlag(statusId: $statusId, flag: 'is_initial');
    }

    /**
     * Test whether a given status id is the cancellation status.
     *
     * @param int|null $statusId The status id to test.
     *
     * @return bool True only when $statusId matches the row marked is_cancelled.
     *
     * @since  1.0.0
     */
    public static function isCancelled(?int $statusId): bool
    {
        return self::hasFlag(statusId: $statusId, flag: 'is_cancelled');
    }

    /**
     * Test whether a given status id is the completion status.
     *
     * @param int|null $statusId The status id to test.
     *
     * @return bool True only when $statusId matches the row marked is_completed.
     *
     * @since  1.0.0
     */
    public static function isCompleted(?int $statusId): bool
    {
        return self::hasFlag(statusId: $statusId, flag: 'is_completed');
    }

    /**
     * Get a single status row by id, or null if missing.
     *
     * @param int|null $statusId The status PK.
     *
     * @return object|null Status row or null when unknown.
     *
     * @since  1.0.0
     */
    public static function getById(?int $statusId): ?object
    {
        if (!$statusId) {
            return null;
        }

        return self::getAll()[$statusId] ?? null;
    }

    /**
     * Resolve the id of the row that owns a given singleton role flag.
     *
     * Used by getInitialId() and getCustomerCancelId(), the singleton
     * roles; is_cancelled / is_completed are multi-row families (which
     * go through resolveRoleIds() instead).
     *
     * @param string $flag The singleton role flag column.
     * @param bool $allowFallback When true and no row owns the role,
     *                            fall back to the first published row
     *                            by `ordering`. Used by is_initial so
     *                            new orders always get a status even
     *                            before nomination.
     *
     * @return int|null Status PK or null if nothing matches.
     *
     * @since  1.0.0
     */
    protected static function resolveRoleId(string $flag, bool $allowFallback): ?int
    {
        foreach (self::getAll() as $row) {
            if ((int) ($row->{$flag} ?? 0) === 1) {
                return (int) $row->id;
            }
        }

        if (!$allowFallback) {
            return null;
        }

        // Fallback: first published row in admin-configured ordering.
        foreach (self::getAll() as $row) {
            if ((int) ($row->state ?? 0) === 1) {
                return (int) $row->id;
            }
        }

        return null;
    }

    /**
     * Resolve every row id whose multi-row role flag is set to 1.
     *
     * Ordering follows the cached order (set in getAll(): ordering ASC),
     * so callers that walk the array see the admin-controlled drag order.
     *
     * @param string $flag One of: is_cancelled, is_completed.
     *
     * @return int[] Row PKs in the family. Empty when no row holds the
     *               flag.
     *
     * @since  1.0.0
     */
    protected static function resolveRoleIds(string $flag): array
    {
        $ids = [];

        foreach (self::getAll() as $row) {
            if ((int) ($row->{$flag} ?? 0) === 1) {
                $ids[] = (int) $row->id;
            }
        }

        return $ids;
    }

    /**
     * Shared body of the is{Role} checks.
     *
     * @param int|null $statusId The status id under test.
     * @param string $flag Role flag column name.
     *
     * @return bool True when the row identified by $statusId has $flag = 1.
     *
     * @since  1.0.0
     */
    protected static function hasFlag(?int $statusId, string $flag): bool
    {
        if (!$statusId) {
            return false;
        }

        $row = self::getById(statusId: $statusId);

        return $row !== null && (int) ($row->{$flag} ?? 0) === 1;
    }
}
