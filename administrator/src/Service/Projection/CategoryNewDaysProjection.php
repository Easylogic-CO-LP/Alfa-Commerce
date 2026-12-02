<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Projection;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryNewDays;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * Keeps the days a product's categories give it to count as new for (its category_new_days column,
 * {@see CategoryNewDays}) in line with its categories, on the same path as every other projection: a product's
 * rebuild, now or by the catalogue job, writes them as the categories stand. It runs before the price index, whose
 * periods end when a product stops being new.
 *
 * The value lives on the product's own row, so a removal has nothing to remove: it goes with the row, and a product
 * unpublished keeps it for the day it is published again. Idempotent: a product whose value is already right is not
 * written.
 *
 * @since  2.3.0
 */
class CategoryNewDaysProjection implements ProjectionInterface
{
    private DatabaseInterface $db;

    /**
     * @param DatabaseInterface|null $db Injected for testing; defaults to the container driver.
     *
     * @since  2.3.0
     */
    public function __construct(?DatabaseInterface $db = null)
    {
        $this->db = $db ?? Factory::getContainer()->get('DatabaseDriver');
    }

    /**
     * @inheritDoc
     * @since  2.3.0
     */
    public function syncItem(int $itemId): void
    {
        $this->syncItems(itemIds: [$itemId]);
    }

    /**
     * Write the products' days from their categories; a failure is logged, the next rebuild writes them.
     *
     * @param int[] $itemIds The item primary keys.
     *
     * @since  2.3.0
     */
    public function syncItems(array $itemIds): void
    {
        try {
            $this->syncItemsOrFail(itemIds: $itemIds);
        } catch (Throwable $e) {
            Log::add('[CategoryNewDaysProjection] The days the categories give ' . \count($itemIds) . ' product(s) were not written: ' . ErrorText::of($e), Log::WARNING, IndexRebuildLock::LOG_CATEGORY);
        }
    }

    /**
     * Write the products' days from their categories and let a failure reach the caller (the catalogue job's path).
     *
     * @param int[] $itemIds The item primary keys.
     *
     * @throws Throwable Whatever the write met.
     *
     * @since  2.3.0
     */
    public function syncItemsOrFail(array $itemIds): void
    {
        CategoryNewDays::write(db: $this->db, itemIds: $itemIds);
    }

    /**
     * Nothing to remove: the value goes with the product's row.
     *
     * @param int $itemId The item primary key.
     *
     * @since  2.3.0
     */
    public function deleteForItem(int $itemId): void
    {
    }

    /**
     * Nothing to remove: the value goes with the products' rows.
     *
     * @param int[] $itemIds The item primary keys.
     *
     * @since  2.3.0
     */
    public function deleteForItems(array $itemIds): void
    {
    }
}
