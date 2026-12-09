<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * The catalogue's revision: a number that moves after every committed change of what the storefront's lists of
 * products are made of, so a figure stored from those lists (the filters' counts) is served only while it is current.
 *
 * WHAT MOVES IT. Every write of the price index (each outermost write of PriceIndexSyncService, a price period that
 * begins included); a save, a state change or a delete of a product, a category, a manufacturer, an item field, a
 * label or a discount rule through the administrator ({@see self::changedFor()}, from AlfaAdminModel); a change of the
 * products' visibility (VisibilityNotifier) or of categories and manufacturers (EntityChangeNotifier) from any other
 * path; a write of an item field's values, whose names, order and settings the filters show (ItemFieldValueService,
 * through EntityChangeNotifier, which announces them); and products owed a rebuild (ProjectionManager). Stock has its own number, the inventory version
 * ({@see \Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService::inventoryVersion()}), which
 * a reader takes beside this one.
 *
 * AFTER THE COMMIT. It moves once the outermost transaction of the change has committed (PostCommit), so a reader that
 * sees the new number reads the change; a figure built while the change was still being written is stored under the
 * old number, which no reader asks for again.
 *
 * NEVER A FAILURE OF THE CHANGE. A number that could not move is logged and the change stands. A stored figure is
 * also bounded by its own age, which covers that, and what moves no number at all: a product's publishing window or
 * the new products' window opening or closing as time passes.
 *
 * One row of #__alfa_meta: a read is one read by its primary key.
 *
 * @since  2.3.0
 */
final class CatalogueRevision
{
    /**
     * The #__alfa_meta row that holds the number.
     *
     * @var string
     *
     * @since  2.3.0
     */
    public const META = 'catalogue.revision';

    /**
     * The administrator's entities whose records the storefront's lists of products are made of.
     *
     * @var string[]
     *
     * @since  2.3.0
     */
    private const ENTITIES = ['item', 'category', 'manufacturer', 'itemfield', 'label', 'discount'];

    /**
     * The number now; 0 before anything has moved it.
     *
     * @api READ ONLY: the catalogue's revision, for an extension that stores a figure of the storefront's lists of
     *      products and serves it only while this number (and the inventory version, for stock) is the one it was
     *      stored under.
     *
     * @param DatabaseInterface|null $db The connection; Joomla's when none is given.
     *
     * @since  2.3.0
     */
    public static function current(?DatabaseInterface $db = null): int
    {
        $db ??= Factory::getContainer()->get(DatabaseInterface::class);

        return (int) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('value'))
                ->from($db->quoteName('#__alfa_meta'))
                ->where($db->quoteName('name') . ' = ' . $db->quote(self::META)),
        )->loadResult();
    }

    /**
     * Move the number for a change of a record of the administrator, when the storefront's lists are made of records
     * of that entity; any other entity moves nothing.
     *
     * @param string $entity The administrator's entity (AlfaAdminModel's alfaEntity).
     * @param DatabaseDriver|null $db The connection the change is written on, when it is the caller's own.
     *
     * @since  2.3.0
     */
    public static function changedFor(string $entity, ?DatabaseDriver $db = null): void
    {
        if (\in_array($entity, self::ENTITIES, true)) {
            self::moved(db: $db);
        }
    }

    /**
     * Move the number once the change being written has committed, at once when no transaction is open.
     *
     * @param DatabaseDriver|null $db The connection the change is written on; Joomla's when none is given.
     *
     * @since  2.3.0
     */
    public static function moved(?DatabaseDriver $db = null): void
    {
        try {
            $db ??= TransactionState::driver(db: Factory::getContainer()->get(DatabaseInterface::class));

            PostCommit::defer(db: $db, label: 'the catalogue revision moved', work: static function () use ($db): void {
                self::write(db: $db);
            });
        } catch (Throwable $e) {
            self::failed(e: $e);
        }
    }

    /**
     * One more on the stored number, the row made on its first move.
     *
     * @param DatabaseDriver $db The connection.
     *
     * @since  2.3.0
     */
    private static function write(DatabaseDriver $db): void
    {
        try {
            $db->setQuery(
                'INSERT INTO ' . $db->quoteName('#__alfa_meta') . ' (' . $db->quoteName('name') . ', ' . $db->quoteName('value') . ')'
                . ' VALUES (' . $db->quote(self::META) . ', ' . $db->quote('1') . ')'
                . ' ON DUPLICATE KEY UPDATE ' . $db->quoteName('value') . ' = CAST(' . $db->quoteName('value') . ' AS UNSIGNED) + 1',
            )->execute();
        } catch (Throwable $e) {
            self::failed(e: $e);
        }
    }

    /**
     * Log a number that did not move; the change it was for stands.
     *
     * @param Throwable $e The failure.
     *
     * @since  2.3.0
     */
    private static function failed(Throwable $e): void
    {
        Log::add(
            'The catalogue revision did not move: ' . ErrorText::of($e) . '. Figures stored from the storefront\'s lists are served until their own age ends.',
            Log::WARNING,
            'com_alfa',
        );
    }
}
