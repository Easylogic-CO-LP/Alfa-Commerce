<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Projection;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\Catalog\CollectCatalogProjectionsEvent;
use Alfa\Component\Alfa\Administrator\Event\Catalog\PricesChangedEvent;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogueRevision;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemIdRanges;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexWorkPolicy;
use Alfa\Component\Alfa\Administrator\Service\Search\ItemSearchProjection;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndexProjection;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\CatalogueRebuildJob;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseDriver;
use ReflectionClass;
use Throwable;

/**
 * Single write-path entry point that fans an item change out to every projection.
 *
 * `ItemModel` calls only `$manager->syncItem($id)` / `syncItems($ids)` /
 * `deleteForItem($id)` / `deleteForItems($ids)` (the plural forms are the batch
 * entry points and the ones a multi-row admin action must use), and it never
 * names price, item-field, or search indexes. As new projections appear
 * (stock, recommendations, analytics) they are registered here, not threaded
 * through the model.
 *
 * The manager holds no projection logic of its own; it dispatches. Each
 * projection is invoked inside its own try/catch so one failing index never
 * blocks the others, and a sync failure never blocks the admin save (mirrors
 * the original non-fatal price-sync behaviour).
 *
 * Every rebuild and removal runs under the items' locks (IndexRebuildLock): asked with a wait, never skipped,
 * never bypassed. An item whose lock is not granted, or whose rebuild fails, is marked owed
 * (`#__alfa_items.projection_dirty_at`) and the catalogue.rebuild job is enqueued, so no change is left unprojected
 * without a record that its rebuild is owed.
 *
 * Each call is one write of the price index as onAlfaPricesChanged announces it: the caller's cause (a product
 * by default; a category's or a manufacturer's change, or the catalogue job's rebuild, say so), its chunks merged into
 * one event after the commit ({@see PriceIndexSyncService::announcing()}).
 *
 * A request rebuilds by the work policy (PriceIndexWorkPolicy): items whose price work is within its budget are
 * rebuilt now, a chunk at a time, no chunk starting past its seconds; the others are owed to the catalogue job. A
 * change that reaches items through a link (a category, a manufacturer, an item field) names them by a condition on
 * #__alfa_items and reads them with the policy's LIMIT ({@see self::syncWhere()}); a reach past it is marked by the
 * condition itself, no id read into PHP.
 *
 * @since  2.0.0
 */
class ProjectionManager
{
    /**
     * Item ids one marking statement covers.
     *
     * @since  2.2.0
     */
    private const MARK_RANGE = 1000;

    /**
     * Items one locked rebuild or removal takes at a time: their locks, their marks, one call to each projection.
     *
     * @since  2.2.0
     */
    private const CHUNK_SIZE = 100;

    /** @var ProjectionInterface[] */
    private array $projections;

    /** What a request rebuilds now and what it owes to the catalogue job. */
    private PriceIndexWorkPolicy $policy;

    /** Whether the price index is among the projections: the work policy weighs price work, so it judges only then. */
    private bool $judged;

    /**
     * @param ProjectionInterface[]|null $projections Injected for testing; defaults
     *                                                to the standard catalog set.
     * @param PriceIndexWorkPolicy|null $policy Injected for testing; defaults to the standard numbers.
     *
     * @since  2.0.0
     */
    public function __construct(?array $projections = null, ?PriceIndexWorkPolicy $policy = null)
    {
        $this->policy = $policy ?? new PriceIndexWorkPolicy();
        $this->projections = $projections ?? array_merge(
            [
                new PriceProjection(),
                new ItemFieldValueProjection(),
                new ItemSearchProjection(),
                // The shop's own word index: after the field values, whose index its documents read.
                new WordIndexProjection(),
            ],
            self::collectExtensionProjections(),
        );
        $this->judged = array_filter($this->projections, static fn (ProjectionInterface $projection): bool => $projection instanceof PriceProjection) !== [];
    }

    /**
     * Projections contributed by installed extensions.
     *
     * The seam that keeps a third-party projection on the SAME write path as the
     * built-in ones. Without it, a search or analytics package can only hook the
     * models directly and re-derive "what changed" for itself, and two packages
     * would derive it differently. Registered here, they are invoked with the same
     * ids, on the same triggers, inside the same per-projection try/catch.
     *
     * A failure to collect is logged and ignored: the catalogue's own projections
     * must keep working when a third-party package is broken.
     *
     * @return ProjectionInterface[]
     *
     * @since  2.0.0
     */
    private static function collectExtensionProjections(): array
    {
        $projections = [];

        try {
            // Broadcast, isolated: a contributor that fails is logged and every later one still registers.
            $plugins = AlfaPluginHelper::get();
            $plugins->importGroup('alfa-search');
            $plugins->importGroup('alfa');

            $event = new CollectCatalogProjectionsEvent('onCollectCatalogProjections');
            $plugins->dispatchIsolated($event);

            foreach ($event->getProjections() as $entry) {
                if (($entry['projection'] ?? null) instanceof ProjectionInterface) {
                    $projections[] = $entry['projection'];
                }
            }
        } catch (Throwable $e) {
            Log::add(
                '[ProjectionManager] collecting extension projections failed; NO extension projections'
                . ' were registered for this request: ' . ErrorText::of($e),
                Log::ERROR,
                'com_alfa',
            );
        }

        return $projections;
    }

    /**
     * Rebuild every projection for a single item (save / re-publish), under the item's lock.
     *
     * The lock is asked with its wait (IndexRebuildLock); the item's mark is read after the grant, every projection
     * rebuilds it, and the mark is cleared by compare-and-set on the value read. A lock not granted, or a projection
     * that fails, leaves the item marked and the catalogue job enqueued; nothing reaches the caller but a failure that
     * ended the transaction it called in. An item whose price work is past the work policy's budget (its variants with
     * prices of their own, in every context), or whose prices name a context that is not ready
     * ({@see self::pricesReady()}), is owed to the catalogue job instead.
     *
     * @param int $itemId The item primary key.
     * @param string $cause Why, as onAlfaPricesChanged says it (a PricesChangedEvent::CAUSE_ constant).
     * @param int|null $causeId What caused it; null for the item itself.
     *
     * @since  2.0.0
     */
    public function syncItem(int $itemId, string $cause = PricesChangedEvent::CAUSE_ITEM, ?int $causeId = null): void
    {
        if ($itemId > 0 && $this->judged && !$this->policy->fits(itemIds: [$itemId])) {
            self::owe(itemIds: [$itemId]);

            return;
        }

        if ($itemId > 0) {
            self::announcing(cause: $cause, causeId: $causeId, itemIds: [$itemId], work: function () use ($itemId): void {
                if (!$this->pricesReady(itemIds: [$itemId])) {
                    self::owe(itemIds: [$itemId]);

                    return;
                }

                $this->rebuildLocked(itemIds: [$itemId], operation: 'syncItem(' . $itemId . ')');
            });
        }
    }

    /**
     * Whether the items' prices may be written now, asked before their locks are: a price that is the first to name a
     * currency, a place, a group or a customer asks for a context of its own, prepared now within the work policy; past
     * it the items are the caller's to owe, so their visitors keep the price they read until the context's job ran
     * ({@see PriceIndexSyncService::readyForNewTerms()}).
     *
     * @param int[] $itemIds The items.
     *
     * @since  3.0.0
     */
    private function pricesReady(array $itemIds): bool
    {
        foreach ($this->projections as $projection) {
            if ($projection instanceof PriceProjection && !$projection->ready(itemIds: $itemIds, policy: $this->policy)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Run one call as one write the price index announces: for a product's cause with no id given, the product
     * when the call names one, else 0.
     *
     * @param string $cause The cause.
     * @param int|null $causeId Its id, or null.
     * @param int[] $itemIds The call's items.
     * @param callable $work fn(): mixed, the call's work.
     *
     * @return mixed What the work answers.
     *
     * @since  2.2.0
     */
    private static function announcing(string $cause, ?int $causeId, array $itemIds, callable $work): mixed
    {
        $itemIds = array_values(array_unique(array_map('intval', $itemIds)));

        return PriceIndexSyncService::announcing(cause: $cause, causeId: $causeId ?? (\count($itemIds) === 1 ? $itemIds[0] : 0), work: $work);
    }

    /**
     * Rebuild every projection for a batch of items (bulk fan-out), a chunk at a time, each chunk under its items'
     * locks taken in ascending id order. An item whose lock is not granted is left out of its chunk, marked and
     * enqueued; the others go on. By the work policy: items whose price work is past its budget, or whose prices name a
     * context that is not ready, are owed to the catalogue job whole, and no chunk starts past its seconds, the items
     * left owed.
     *
     * @param int[] $itemIds The item primary keys.
     * @param string $cause Why, as onAlfaPricesChanged says it (a PricesChangedEvent::CAUSE_ constant).
     * @param int|null $causeId What caused it; null for the item when one is named, else 0.
     *
     * @return bool True when every item was rebuilt now (or asked: a lock or a failure owes an item too), false when
     *              the work policy left items to the catalogue job.
     *
     * @since  2.0.0
     */
    public function syncItems(array $itemIds, string $cause = PricesChangedEvent::CAUSE_ITEM, ?int $causeId = null): bool
    {
        return (bool) self::announcing(cause: $cause, causeId: $causeId, itemIds: $itemIds, work: fn (): bool => $this->syncItemsAnnounced(itemIds: $itemIds));
    }

    /**
     * The work of syncItems(), inside its announcement.
     *
     * @param int[] $itemIds The item primary keys.
     *
     * @since  2.2.0
     */
    private function syncItemsAnnounced(array $itemIds): bool
    {
        $itemIds = self::ascending(itemIds: $itemIds);

        // No item: the projections are still asked (the price index aligns its sets of groups).
        if ($itemIds === []) {
            foreach ($this->projections as $projection) {
                try {
                    $projection->syncItems([]);
                } catch (Throwable $e) {
                    $this->logFailure($projection, 'syncItems(0 items)', $e);
                }
            }

            return true;
        }

        if ($this->judged && (!$this->policy->fits(itemIds: $itemIds) || !$this->pricesReady(itemIds: $itemIds))) {
            self::owe(itemIds: $itemIds);

            return false;
        }

        // Marked before the first chunk, cleared chunk by chunk as each commits: a request that stops between chunks
        // leaves the rest owed to the catalogue job.
        self::mark(itemIds: $itemIds);
        $until = $this->judged ? $this->policy->deadline() : null;
        $chunks = array_chunk($itemIds, self::CHUNK_SIZE);

        foreach ($chunks as $index => $chunk) {
            if ($until !== null && $index > 0 && microtime(true) >= $until) {
                self::owe(itemIds: array_merge(...\array_slice($chunks, $index)));

                return false;
            }

            $this->rebuildLocked(itemIds: $chunk, operation: 'syncItems(' . \count($chunk) . ' items)');
        }

        return true;
    }

    /**
     * Rebuild the items a condition names, after the change that reached them has committed: read with the work
     * policy's LIMIT, rebuilt now when the policy lets the request (syncItems()), otherwise marked owed by the condition
     * itself, no id read into PHP, and left to the catalogue job.
     *
     * @param string $condition An SQL condition on #__alfa_items (its column names bare), from core's own code only.
     * @param string $cause Why, as onAlfaPricesChanged says it (a PricesChangedEvent::CAUSE_ constant).
     * @param int|null $causeId What caused it.
     * @param bool $words Whether the change reaches what the items' search words are made of (a name the shop's search
     *                    covers, a searchable field): their words are then owed until the rebuild writes them.
     *
     * @return bool True when they were rebuilt now, false when they were left to the catalogue job.
     *
     * @since  3.0.0
     */
    public function syncWhere(string $condition, string $cause = PricesChangedEvent::CAUSE_ITEM, ?int $causeId = null, bool $words = true): bool
    {
        $itemIds = $this->policy->reach(condition: $condition);

        // Words owed until the items' rebuild writes them, now or in the background: a search reads them live
        // meanwhile.
        if ($itemIds === null) {
            self::oweWhere(condition: $condition);

            if ($words) {
                self::oweWords(condition: $condition, itemIds: null);
            }

            return false;
        }

        if ($words) {
            self::oweWords(condition: $condition, itemIds: $itemIds);
        }

        return $itemIds === [] || $this->syncItems(itemIds: $itemIds, cause: $cause, causeId: $causeId);
    }

    /**
     * The search words of the items a committed change reaches, owed (WordIndex::owe()): by their ids when read, else
     * by the condition. A failure to record it is logged; the change has committed, and the items' rebuild writes
     * their words all the same.
     *
     * @param string $condition An SQL condition on #__alfa_items, from core's own code only.
     * @param int[]|null $itemIds The items, when read.
     *
     * @since  3.0.0
     */
    private static function oweWords(string $condition, ?array $itemIds): void
    {
        try {
            if ($itemIds === null) {
                WordIndex::oweWhere(condition: $condition);
            } elseif ($itemIds !== []) {
                WordIndex::owe(itemIds: $itemIds);
            }
        } catch (Throwable $e) {
            Log::add('[ProjectionManager] the search words of a change\'s items could not be marked owed: ' . ErrorText::of($e), Log::WARNING, IndexRebuildLock::LOG_CATEGORY);
        }
    }

    /**
     * Before a change that removes what names the items (a delete), inside its transaction: the items a condition
     * names, read with the work policy's LIMIT. Their ids when a request may rebuild them, for syncReached() once the
     * change has committed; otherwise null, and they are marked owed now by the condition, in the change's
     * transaction, so the marks commit with it and no rebuild reads them before.
     *
     * @param string $condition An SQL condition on #__alfa_items (its column names bare), from core's own code only.
     * @param bool $words Whether the change reaches what the items' search words are made of: their words are then
     *                    owed with it.
     *
     * @return int[]|null
     *
     * @since  3.0.0
     */
    public function reachBefore(string $condition, bool $words = true): ?array
    {
        $itemIds = $this->policy->reach(condition: $condition);

        if ($itemIds === null) {
            self::markForRebuildWhere(condition: $condition);
        }

        // Their search words are owed with the change, in its transaction: a failure here is the change's.
        if ($words && $itemIds === null) {
            WordIndex::oweWhere(condition: $condition);
        } elseif ($words) {
            WordIndex::owe(itemIds: $itemIds);
        }

        return $itemIds;
    }

    /**
     * After the change reachBefore() was read for has committed: the items it read rebuilt (syncItems()), or the
     * catalogue job enqueued for those it marked.
     *
     * @param int[]|null $itemIds What reachBefore() answered.
     * @param string $cause Why, as onAlfaPricesChanged says it (a PricesChangedEvent::CAUSE_ constant).
     * @param int|null $causeId What caused it.
     *
     * @return bool True when they were rebuilt now, false when they were left to the catalogue job.
     *
     * @since  3.0.0
     */
    public function syncReached(?array $itemIds, string $cause = PricesChangedEvent::CAUSE_ITEM, ?int $causeId = null): bool
    {
        if ($itemIds === null) {
            self::enqueueRebuild();

            return false;
        }

        return $itemIds === [] || $this->syncItems(itemIds: $itemIds, cause: $cause, causeId: $causeId);
    }

    /**
     * Rebuild several items in every projection, item by item, and answer which failed and which were busy (the
     * catalogue.rebuild job's path): the job clears an item's mark only when its rebuild committed.
     *
     * The job keeps its own transactions: the items' locks are taken in ascending order, and each
     * item is rebuilt in a transaction begun after its grant and committed before its release, so it reads the item as
     * committed when the lock was granted. The asks wait no longer than the deadline the job's chunk has (the tick's
     * budget, never past its lease); an item whose lock was not granted by then is answered as busy and keeps its
     * mark: the writer holding it rebuilds it, or the job's next tick does. An item whose lock failed (the database
     * cannot lock for this connection) is rebuilt without it: the job holds the heavy slot, and every request meeting
     * the same failure marks and enqueues instead, so the job is its only writer. A failure rolls that item back
     * alone, is logged, and the item is answered as failed; one that ended a transaction the caller holds is rethrown.
     *
     * @param int[] $itemIds The item primary keys.
     * @param float|null $until The deadline of the asks, as microtime(true); null for the full wait each.
     * @param string $cause Why, as onAlfaPricesChanged says it (a PricesChangedEvent::CAUSE_ constant; the catalogue
     *                      job's rebuild by default).
     * @param int $causeId What caused it; 0 for a rebuild.
     *
     * @return array{failed: int[], busy: int[]} The items whose rebuild failed, and those whose lock was not granted.
     *
     * @throws Throwable A failure that ended the caller's transaction.
     *
     * @since  2.2.0
     */
    public function syncItemsOrFail(array $itemIds, ?float $until = null, string $cause = PricesChangedEvent::CAUSE_REBUILD, int $causeId = 0): array
    {
        return self::announcing(cause: $cause, causeId: $causeId, itemIds: $itemIds, work: fn (): array => $this->syncItemsOrFailAnnounced(itemIds: $itemIds, until: $until));
    }

    /**
     * The work of syncItemsOrFail(), inside its announcement.
     *
     * @param int[] $itemIds The item primary keys.
     * @param float|null $until The deadline of the asks.
     *
     * @return array{failed: int[], busy: int[]} The items whose rebuild failed, and those whose lock was not granted.
     *
     * @since  2.2.0
     */
    private function syncItemsOrFailAnnounced(array $itemIds, ?float $until): array
    {
        $db = self::db();
        $lock = new IndexRebuildLock($db);
        $status = $lock->acquire(itemIds: $itemIds, until: $until);
        $open = array_keys($status, IndexRebuildLock::GRANTED, true);
        $failed = [];
        $busy = [];

        try {
            foreach ($status as $itemId => $state) {
                if ($state === IndexRebuildLock::TIMEOUT) {
                    $busy[] = $itemId;

                    continue;
                }

                $rebuilt = $state === IndexRebuildLock::GRANTED
                    ? $this->rebuildAlone(db: $db, itemId: $itemId)
                    : IndexRebuildLock::unlocked($db, fn (): bool => $this->rebuildAlone(db: $db, itemId: $itemId));

                if (!$rebuilt) {
                    $failed[] = $itemId;
                }

                if ($state === IndexRebuildLock::GRANTED) {
                    $lock->release(itemIds: [$itemId]);
                    $open = array_values(array_diff($open, [$itemId]));
                }
            }
        } finally {
            $lock->release(itemIds: $open);
        }

        return ['failed' => $failed, 'busy' => $busy];
    }

    /**
     * Rebuild one item in every projection, in a transaction level of its own, begun now (after its lock's grant).
     *
     * @param DatabaseDriver $db The connection.
     * @param int $itemId The item.
     *
     * @return bool Whether the rebuild committed.
     *
     * @throws Throwable A failure that ended a transaction the caller holds.
     *
     * @since  2.2.0
     */
    private function rebuildAlone(DatabaseDriver $db, int $itemId): bool
    {
        $nested = TransactionState::isOpen(db: $db);
        $current = null;
        $db->transactionStart(true);

        try {
            foreach ($this->projections as $projection) {
                $current = $projection;
                self::rebuild(projection: $projection, itemIds: [$itemId]);
            }

            TransactionState::commitLevel($db);

            return true;
        } catch (Throwable $e) {
            if (TransactionState::rollBackLevel(db: $db, failure: $e) && $nested) {
                throw $e;
            }

            if ($current !== null) {
                $this->logFailure($current, 'syncItemsOrFail(item ' . $itemId . ')', $e);
            }

            return false;
        }
    }

    /**
     * Rebuild items in every projection under their locks: the locks asked (ascending, with the wait), the marks read
     * after the grant, every projection asked, the marks cleared by compare-and-set when every projection rebuilt
     * them; an item not granted, or a chunk a projection failed, marked and enqueued.
     *
     * @param int[] $itemIds The items, at most one chunk.
     * @param string $operation What the log names.
     *
     * @throws Throwable A failure that ended the transaction the caller holds.
     *
     * @since  2.2.0
     */
    private function rebuildLocked(array $itemIds, string $operation): void
    {
        $db = self::db();
        $lock = new IndexRebuildLock($db);
        $status = $lock->acquire(itemIds: $itemIds);
        $granted = array_keys($status, IndexRebuildLock::GRANTED, true);
        self::owe(itemIds: array_keys(array_diff_key($status, array_flip($granted))));

        if ($granted === []) {
            return;
        }

        $nested = TransactionState::isOpen(db: $db);

        try {
            // Read after the grant: a mark written later is a value this rebuild did not read, and it stays.
            $read = self::marksOf(itemIds: $granted);
            $failed = false;

            foreach ($this->projections as $projection) {
                try {
                    self::rebuild(projection: $projection, itemIds: $granted);
                } catch (Throwable $e) {
                    // A failure that ended the transaction this rebuild was called inside is that caller's to hear:
                    // logged and swallowed here, the caller would commit work the server has already discarded.
                    if ($nested && (!TransactionState::isOpen(db: $db) || TransactionState::endedBy(db: $db, failure: $e))) {
                        throw $e;
                    }

                    $this->logFailure($projection, $operation, $e);
                    $failed = true;
                }
            }

            if ($failed) {
                self::owe(itemIds: $granted);
            } else {
                self::clearOwn(read: $read);
            }
        } finally {
            $lock->release(itemIds: $granted);
        }
    }

    /**
     * Ask one projection to rebuild items through its failing variant, so a failure reaches the manager.
     *
     * @param ProjectionInterface $projection The projection.
     * @param int[] $itemIds The items.
     *
     * @throws Throwable What the projection met.
     *
     * @since  2.2.0
     */
    private static function rebuild(ProjectionInterface $projection, array $itemIds): void
    {
        $projection->syncItemsOrFail(itemIds: $itemIds);
    }

    /**
     * Remove a batch of items from every projection (unpublish / trash / delete).
     *
     * The batch entry point: an admin action operating on a selection calls this
     * once with the whole set instead of looping {@see self::deleteForItem()},
     * so each projection can collapse the removal into a single statement.
     *
     * A removal writes the items' rows too, so it holds their locks: a chunk at a time, in ascending id order,
     * with the wait. An item whose lock is not granted, or whose removal a projection failed, is marked and enqueued:
     * the catalogue job brings its rows in line with what it is then. The marks of the items removed are cleared by
     * compare-and-set on the value read after the grant, as a rebuild clears them.
     *
     * Each projection gets the whole chunk in one call (deleteForItems()).
     *
     * @param int[] $itemIds The item primary keys.
     * @param string $cause Why, as onAlfaPricesChanged says it (a PricesChangedEvent::CAUSE_ constant).
     * @param int|null $causeId What caused it; null for the item when one is named, else 0.
     *
     * @since  2.0.0
     */
    public function deleteForItems(array $itemIds, string $cause = PricesChangedEvent::CAUSE_ITEM, ?int $causeId = null): void
    {
        self::announcing(cause: $cause, causeId: $causeId, itemIds: $itemIds, work: fn () => $this->deleteForItemsAnnounced(itemIds: $itemIds));
    }

    /**
     * The work of deleteForItems(), inside its announcement.
     *
     * @param int[] $itemIds The item primary keys.
     *
     * @since  2.2.0
     */
    private function deleteForItemsAnnounced(array $itemIds): void
    {
        $itemIds = self::ascending(itemIds: $itemIds);

        // Nothing selected: never spin the projection list, and never let an
        // empty set reach a projection that would build `IN ()`.
        if ($itemIds === []) {
            return;
        }

        $lock = new IndexRebuildLock(self::db());

        foreach (array_chunk($itemIds, self::CHUNK_SIZE) as $chunk) {
            $status = $lock->acquire(itemIds: $chunk);
            $granted = array_keys($status, IndexRebuildLock::GRANTED, true);
            self::owe(itemIds: array_keys(array_diff_key($status, array_flip($granted))));

            if ($granted === []) {
                continue;
            }

            try {
                // Read after the grant, as a rebuild reads them: a change that marked the items before its write (an
                // unpublish) is cleared once its removal is done, and a mark written later stays.
                $read = self::marksOf(itemIds: $granted);
                $failed = false;

                foreach ($this->projections as $projection) {
                    try {
                        $projection->deleteForItems(itemIds: $granted);
                    } catch (Throwable $e) {
                        $this->logFailure($projection, 'deleteForItems(' . count($granted) . ' items)', $e);
                        $failed = true;
                    }
                }

                if ($failed) {
                    self::owe(itemIds: $granted);
                } else {
                    self::clearOwn(read: $read);
                }
            } finally {
                $lock->release(itemIds: $granted);
            }
        }
    }

    /**
     * Remove one item from every projection (unpublish / trash / delete).
     *
     * Convenience for callers holding a single id; the set-shaped
     * {@see self::deleteForItems()} is the primitive.
     *
     * @param int $itemId The item primary key.
     * @param string $cause Why, as onAlfaPricesChanged says it (a PricesChangedEvent::CAUSE_ constant).
     * @param int|null $causeId What caused it; null for the item itself.
     *
     * @since  2.0.0
     */
    public function deleteForItem(int $itemId, string $cause = PricesChangedEvent::CAUSE_ITEM, ?int $causeId = null): void
    {
        $this->deleteForItems(itemIds: [$itemId], cause: $cause, causeId: $causeId);
    }

    /**
     * Reduce a raw id list to unique, positive integers.
     *
     * `array_filter()` alone keeps negatives, and a negative id can throw out of
     * a projection's own lookups and abort the rest of the batch.
     *
     * @param int[]|string[] $itemIds The raw id list.
     *
     * @return int[] The normalized ids, re-indexed from zero.
     *
     * @since  2.0.0
     */
    private static function positiveIds(array $itemIds): array
    {
        return array_values(
            array_unique(
                array_filter(
                    array_map('intval', $itemIds),
                    static fn (int $itemId): bool => $itemId > 0,
                ),
            ),
        );
    }

    /**
     * Unique positive item ids, ascending: the order every set of item locks is taken in.
     *
     * @param array<int|string> $itemIds The raw id list.
     *
     * @return int[]
     *
     * @since  2.2.0
     */
    private static function ascending(array $itemIds): array
    {
        $itemIds = self::positiveIds(itemIds: $itemIds);
        sort($itemIds);

        return $itemIds;
    }

    /**
     * The site's connection, the one that holds the item locks.
     *
     * @since  2.2.0
     */
    private static function db(): DatabaseDriver
    {
        return Factory::getContainer()->get('DatabaseDriver');
    }

    /**
     * Log a non-fatal projection failure to the com_alfa channel.
     *
     * @param ProjectionInterface $projection The projection that threw.
     * @param string $operation Human-readable operation label.
     * @param Throwable $e The caught exception.
     *
     * @since  2.0.0
     */
    private function logFailure(ProjectionInterface $projection, string $operation, Throwable $e): void
    {
        $short = (new ReflectionClass($projection))->getShortName();

        Log::add(
            '[ProjectionManager] ' . $short . '::' . $operation . ' failed: ' . ErrorText::of($e),
            Log::WARNING,
            'com_alfa',
        );
    }

    //  THE CATALOGUE JOB'S DIRTY SCOPE
    //
    //  #__alfa_items.projection_dirty_at marks an item whose projections are owed a rebuild (NULL = current). An item
    //  save writes it before its row and clears it with its rebuild; a lock not granted or a rebuild that failed writes
    //  it and enqueues the job; Tools marks every item. A rebuild clears a mark by compare-and-set on the value it read
    //  after its grant, so a mark written meanwhile survives. The catalogue.rebuild job walks the marked items by
    //  ascending id; a tick's due read turns a mark older than the grace into the job (Runner).

    /**
     * Mark items owed a rebuild, now by the database clock (one statement per 1,000 ids).
     *
     * @param int[] $itemIds The items.
     *
     * @since  2.2.0
     */
    public static function mark(array $itemIds): void
    {
        $db = self::db();

        foreach (array_chunk(self::ascending(itemIds: $itemIds), self::MARK_RANGE) as $range) {
            $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_items') . ' SET ' . $db->quoteName('projection_dirty_at') . ' = UTC_TIMESTAMP(6) WHERE '
                . $db->quoteName('id') . ' IN (' . implode(',', $range) . ')')->execute();
        }
    }

    /**
     * Before an item change committed outside the item save (the lock rule of the save): the item's lock asked
     * with its wait, then the item marked by the statement the save uses, so the change is never committed unmarked.
     * Answer to give rebuildChanged() once the change is made, in a finally.
     *
     * @param int $itemId The item about to change.
     *
     * @return array{item: int, lock: IndexRebuildLock, held: int[]}
     *
     * @since  2.2.0
     */
    public static function markChange(int $itemId): array
    {
        $lock = new IndexRebuildLock(self::db());
        $held = array_keys($lock->acquire(itemIds: [$itemId]), IndexRebuildLock::GRANTED, true);

        try {
            self::mark(itemIds: [$itemId]);
            // Its search words are owed with the change too (a variant's name or code, a value): a search reads the item
            // live until the rebuild writes them.
            WordIndex::owe(itemIds: [$itemId]);
        } catch (Throwable $e) {
            $lock->release(itemIds: $held);

            throw $e;
        }

        return ['item' => $itemId, 'lock' => $lock, 'held' => $held];
    }

    /**
     * After the change markChange() announced: the item rebuilt under its lock (its mark cleared), or, when the lock
     * was not granted within its wait, the rebuild owed to the catalogue job (the change stands); the lock released.
     *
     * @param array{item: int, lock: IndexRebuildLock, held: int[]} $change What markChange() answered.
     *
     * @since  2.2.0
     */
    public static function rebuildChanged(array $change): void
    {
        try {
            if ($change['held'] !== []) {
                (new self())->syncItem($change['item']);
            } else {
                self::owe(itemIds: [$change['item']]);
            }
        } finally {
            $change['lock']->release(itemIds: $change['held']);
        }
    }

    /**
     * After the change markChange() announced, made inside a caller's transaction: the lock released (the caller holds
     * it too, or the catalogue job takes the item), the item left marked for the caller's rebuild after its commit.
     *
     * @param array{item: int, lock: IndexRebuildLock, held: int[]} $change What markChange() answered.
     *
     * @since  3.0.0
     */
    public static function leaveChanged(array $change): void
    {
        $change['lock']->release(itemIds: $change['held']);
    }

    /**
     * The database clock as a mark: what a new item's insert carries.
     *
     * @since  2.2.0
     */
    public static function markNow(): string
    {
        return (string) self::db()->setQuery('SELECT UTC_TIMESTAMP(6)')->loadResult();
    }

    /**
     * Owe items a rebuild: mark them and enqueue the catalogue job (the one waiting or running takes it, with its
     * rerun). A failure to record it is logged; it never reaches the caller, whose own work has committed.
     *
     * @param int[] $itemIds The items.
     *
     * @since  2.2.0
     */
    public static function owe(array $itemIds): void
    {
        $itemIds = self::ascending(itemIds: $itemIds);

        if ($itemIds === []) {
            return;
        }

        CatalogueRevision::moved();

        try {
            self::mark(itemIds: $itemIds);
            CatalogueRebuildJob::enqueue();
        } catch (Throwable $e) {
            Log::add(
                '[ProjectionManager] items ' . implode(', ', $itemIds) . ' are owed a rebuild that could not be recorded: ' . ErrorText::of($e),
                Log::ERROR,
                IndexRebuildLock::LOG_CATEGORY,
            );
        }
    }

    /**
     * Owe the items a condition names a rebuild: marked by the condition (markForRebuildWhere()), no id read, and the
     * catalogue job enqueued. A failure to record it is logged; it never reaches the caller, whose own work has
     * committed.
     *
     * @param string $condition An SQL condition on #__alfa_items, from core's own code only.
     *
     * @since  3.0.0
     */
    public static function oweWhere(string $condition): void
    {
        CatalogueRevision::moved();

        try {
            self::markForRebuildWhere(condition: $condition);
            CatalogueRebuildJob::enqueue();
        } catch (Throwable $e) {
            Log::add(
                '[ProjectionManager] the items of a change are owed a rebuild that could not be recorded: ' . ErrorText::of($e),
                Log::ERROR,
                IndexRebuildLock::LOG_CATEGORY,
            );
        }
    }

    /**
     * The catalogue job enqueued for items marked already; a failure to enqueue it is logged (a tick's due read turns
     * an old mark into the job).
     *
     * @since  3.0.0
     */
    private static function enqueueRebuild(): void
    {
        try {
            CatalogueRebuildJob::enqueue();
        } catch (Throwable $e) {
            Log::add('[ProjectionManager] the catalogue job could not be enqueued for marked items: ' . ErrorText::of($e), Log::ERROR, IndexRebuildLock::LOG_CATEGORY);
        }
    }

    /**
     * Mark every item owed a rebuild, in ranges of 1,000 ids (one statement per range, never one row per item).
     *
     * @return int The items marked.
     *
     * @since  2.2.0
     */
    public static function markAllForRebuild(): int
    {
        return self::markForRebuildWhere(condition: '');
    }

    /**
     * Mark the items a condition names owed a rebuild, in ranges of 1,000 ids as markAllForRebuild() does: one
     * statement per range, so a large catalogue is never scanned or locked whole by one statement, and only for ranges
     * that hold products (ItemIdRanges), so ids far apart cost nothing for the span between them.
     *
     * @param string $condition An SQL condition on #__alfa_items, from core's own code only; '' for every item.
     *
     * @return int The items marked.
     *
     * @since  3.0.0
     */
    public static function markForRebuildWhere(string $condition): int
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $items = $db->quoteName('#__alfa_items');
        $marked = 0;

        foreach (ItemIdRanges::starts(db: $db, size: self::MARK_RANGE) as $from) {
            $db->setQuery('UPDATE ' . $items . ' SET ' . $db->quoteName('projection_dirty_at') . ' = UTC_TIMESTAMP(6) WHERE ' . $db->quoteName('id')
                . ' BETWEEN ' . $from . ' AND ' . ($from + self::MARK_RANGE - 1) . ($condition === '' ? '' : ' AND (' . $condition . ')'))->execute();
            $marked += (int) $db->getAffectedRows();
        }

        return $marked;
    }

    /**
     * The marked items after an id, ascending, each with the mark as read.
     *
     * @param int $after The last item already rebuilt in this pass.
     * @param int $limit At most this many.
     *
     * @return array<int, string> Item id => its projection_dirty_at.
     *
     * @since  2.2.0
     */
    public static function markedAfter(int $after, int $limit): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $rows = $db->setQuery(
            'SELECT ' . $db->quoteName('id') . ', ' . $db->quoteName('projection_dirty_at') . ' FROM ' . $db->quoteName('#__alfa_items')
            . ' WHERE ' . $db->quoteName('projection_dirty_at') . ' IS NOT NULL AND ' . $db->quoteName('id') . ' > ' . $after
            . ' ORDER BY ' . $db->quoteName('id') . ' ASC',
            0,
            max(1, $limit),
        )->loadAssocList() ?: [];

        return array_combine(array_map('intval', array_column($rows, 'id')), array_map('strval', array_column($rows, 'projection_dirty_at'))) ?: [];
    }

    /**
     * How many items are marked.
     *
     * @since  2.2.0
     */
    public static function markedCount(): int
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        return (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_items') . ' WHERE ' . $db->quoteName('projection_dirty_at') . ' IS NOT NULL')->loadResult();
    }

    /**
     * The marks of items as read now, for a writer that clears them itself once its rows committed
     * ({@see self::clearOwn()}): read after the items' locks are granted, so a mark written later stays.
     *
     * @param int[] $itemIds The items.
     *
     * @return array<int, string> Item id => its projection_dirty_at; the items marked only.
     *
     * @since  3.0.0
     */
    public static function marks(array $itemIds): array
    {
        return self::marksOf(itemIds: $itemIds);
    }

    /**
     * The marks of items, as read now (the items marked only).
     *
     * @param int[] $itemIds The items.
     *
     * @return array<int, string> Item id => its projection_dirty_at.
     *
     * @since  2.2.0
     */
    private static function marksOf(array $itemIds): array
    {
        $db = self::db();

        try {
            return array_map('strval', KeyedColumn::read(
                db: $db,
                query: 'SELECT ' . $db->quoteName('id') . ', ' . $db->quoteName('projection_dirty_at') . ' FROM ' . $db->quoteName('#__alfa_items')
                . ' WHERE ' . $db->quoteName('projection_dirty_at') . ' IS NOT NULL AND ' . $db->quoteName('id') . ' IN (' . implode(',', self::ascending(itemIds: $itemIds)) . ')',
                key: 'id',
                column: 'projection_dirty_at',
            ));
        } catch (Throwable $e) {
            Log::add('[ProjectionManager] the marks of items ' . implode(', ', $itemIds) . ' could not be read; they stay: ' . ErrorText::of($e), Log::WARNING, IndexRebuildLock::LOG_CATEGORY);

            return [];
        }
    }

    /**
     * clearMarks() for a rebuild in a request: a failure is logged, the marks stay and the job rebuilds them again.
     *
     * @param array<int, string> $read Item id => the mark as read.
     *
     * @since  2.2.0
     */
    public static function clearOwn(array $read): void
    {
        try {
            self::clearMarks(read: $read);
        } catch (Throwable $e) {
            Log::add('[ProjectionManager] rebuilt items kept their marks: ' . ErrorText::of($e), Log::WARNING, IndexRebuildLock::LOG_CATEGORY);
        }
    }

    /**
     * The items that still hold the mark read before their rebuild (one statement): what a rebuild that failed still
     * owes. An item whose mark another writer cleared or wrote again meanwhile is not among them.
     *
     * @param array<int, string> $read Item id => the mark as read.
     *
     * @return int[] The items still marked with the value read, ascending.
     *
     * @since  2.2.0
     */
    public static function stillMarked(array $read): array
    {
        if ($read === []) {
            return [];
        }

        $now = self::marksOf(itemIds: array_keys($read));

        return array_values(array_filter(
            self::ascending(itemIds: array_keys($read)),
            static fn (int $itemId): bool => isset($now[$itemId]) && $now[$itemId] === (string) $read[$itemId],
        ));
    }

    /**
     * Clear the marks of rebuilt items, each only while it still holds the value read before its rebuild.
     *
     * @param array<int, string> $read Item id => the mark as read.
     *
     * @return int The marks cleared.
     *
     * @since  2.2.0
     */
    public static function clearMarks(array $read): int
    {
        if ($read === []) {
            return 0;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $column = $db->quoteName('projection_dirty_at');
        $each = [];

        foreach ($read as $id => $at) {
            $each[] = '(' . $db->quoteName('id') . ' = ' . (int) $id . ' AND ' . $column . ' = ' . $db->quote((string) $at) . ')';
        }

        $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_items') . ' SET ' . $column . ' = NULL WHERE ' . implode(' OR ', $each))->execute();

        return (int) $db->getAffectedRows();
    }
}
