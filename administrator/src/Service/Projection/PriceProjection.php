<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Projection;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexWorkPolicy;
use Throwable;

/**
 * Adapter exposing the existing {@see PriceIndexSyncService} as a projection.
 *
 * The price index predates the projection layer and carries extra,
 * pricing-specific entry points (syncByDiscount/syncByTax). This thin adapter
 * lets it sit behind the common {@see ProjectionManager} fan-out alongside the
 * item-field and search projections, so `ItemModel` calls one boundary and the
 * pricing service keeps its own richer API untouched.
 *
 * Removal too is the service's (deleteForItems(): a chunked, set-shaped
 * DELETE), so the index has one writer and it announces every row it removes.
 *
 * @since  2.0.0
 */
class PriceProjection implements ProjectionInterface
{
    private PriceIndexSyncService $service;

    /**
     * @param PriceIndexSyncService|null $service Injected for testing; defaults to a new instance.
     *
     * @since  2.0.0
     */
    public function __construct(?PriceIndexSyncService $service = null)
    {
        $this->service = $service ?? new PriceIndexSyncService();
    }

    /**
     * Whether a request may write its products' prices now: the contexts their prices name for the first time are
     * prepared first ({@see PriceIndexSyncService::readyForNewTerms()}).
     *
     * @param int[] $itemIds The items.
     * @param PriceIndexWorkPolicy $policy What the request prepares now.
     *
     * @since  3.0.0
     */
    public function ready(array $itemIds, PriceIndexWorkPolicy $policy): bool
    {
        return $this->service->readyForNewTerms(itemIds: $itemIds, policy: $policy);
    }

    /**
     * @inheritDoc
     * @since  2.0.0
     */
    public function syncItem(int $itemId): void
    {
        // The manager holds the items' rebuild marks and clears them itself.
        $this->service->syncItem($itemId, marked: true);
    }

    /**
     * @inheritDoc
     * @since  2.0.0
     */
    public function syncItems(array $itemIds): void
    {
        $this->service->syncItems($itemIds, marked: true);
    }

    /**
     * Rebuild the price index rows of several items and let a failure reach the caller (the catalogue.rebuild
     * job's path).
     *
     * @param int[] $itemIds The item primary keys.
     *
     * @throws Throwable Whatever the rebuild met.
     *
     * @since  2.2.0
     */
    public function syncItemsOrFail(array $itemIds): void
    {
        $this->service->syncItemsOrFail(itemIds: $itemIds, marked: true);
    }

    /**
     * @inheritDoc
     * @since  2.0.0
     */
    public function deleteForItem(int $itemId): void
    {
        $this->deleteForItems(itemIds: [$itemId]);
    }

    /**
     * Remove the price index rows for a whole batch of items.
     *
     * The set-shaped delete {@see ProjectionManager} prefers, made by the service:
     * one statement per chunk of the selection, so the IN-list cannot
     * outgrow the driver's placeholder limit on a select-all trash.
     *
     * @param int[] $itemIds The item primary keys.
     *
     * @since  2.0.0
     */
    public function deleteForItems(array $itemIds): void
    {
        // The index has one writer: the removal is the service's, which announces the rows it removes
        // (onAlfaPricesChanged).
        $this->service->deleteForItems(itemIds: $itemIds);
    }
}
