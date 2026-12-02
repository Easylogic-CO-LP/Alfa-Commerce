<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Maintenance\MaintenanceState;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * The details of products that are not fields, as a text names them ({aproduct weight}, {aproduct sku item=12}): the
 * name in the page's language, the SKU, the GTIN, the MPN, the weight (kg), the width, the height and the depth (cm)
 * and the manufacturers' names.
 *
 * The product whose page is drawn answers from what its page read (the product as the page shows it). Every other
 * product is read with the others a text names, only when the visitor may open it ({@see VisibleProducts}): one
 * statement for the products, one for their manufacturers, never one per product or per token. The caller bounds how
 * many products it asks for at once.
 *
 * @since  2.3.0
 */
final class ProductDetails
{
    /**
     * The details read in this request, by product id.
     *
     * @var array<int, array{name: string, sku: string, gtin: string, mpn: string, weight: float, width: float, height: float, depth: float, manufacturer: list<string>}>
     *
     * @since  2.3.0
     */
    private static array $read = [];

    /**
     * The details of these products, by product id; a product the visitor may not open, or that does not exist, is
     * absent.
     *
     * @param int[] $itemIds The products.
     * @param object|null $pageItem The product whose page is drawn, read from what its page read; null when there is none.
     *
     * @return array<int, array{name: string, sku: string, gtin: string, mpn: string, weight: float, width: float, height: float, depth: float, manufacturer: list<string>}>
     *
     * @since  2.3.0
     */
    public static function of(array $itemIds, ?object $pageItem = null): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));

        if ($itemIds === [] || MaintenanceState::active()) {
            return [];
        }

        $pageItemId = $pageItem !== null ? (int) ($pageItem->id ?? 0) : 0;
        $out = [];

        if ($pageItemId > 0 && \in_array($pageItemId, $itemIds, true)) {
            $out[$pageItemId] = self::ofPageItem(item: $pageItem);
        }

        $others = array_values(array_filter($itemIds, static fn (int $id): bool => $id !== $pageItemId));
        $visible = $others === [] ? [] : array_keys(array_filter(VisibleProducts::of(itemIds: $others)));

        self::read(itemIds: array_values(array_filter($visible, static fn (int $id): bool => !isset(self::$read[$id]))));

        foreach ($visible as $itemId) {
            if (isset(self::$read[$itemId])) {
                $out[$itemId] = self::$read[$itemId];
            }
        }

        return $out;
    }

    /**
     * Forget what this request read, between the runs of a test.
     *
     * @since  2.3.0
     */
    public static function forget(): void
    {
        self::$read = [];
        VisibleProducts::forget();
    }

    /**
     * The details of the product whose page is drawn, from what the page read: its name, SKU, GTIN and MPN, its
     * weight and its sizes, its manufacturers.
     *
     * @param object $item The product as the page read it.
     *
     * @return array{name: string, sku: string, gtin: string, mpn: string, weight: float, width: float, height: float, depth: float, manufacturer: list<string>}
     *
     * @since  2.3.0
     */
    private static function ofPageItem(object $item): array
    {
        $manufacturers = [];

        foreach ((array) ($item->manufacturers ?? []) as $manufacturer) {
            $name = trim((string) (((array) $manufacturer)['name'] ?? ''));

            if ($name !== '') {
                $manufacturers[] = $name;
            }
        }

        return [
            'name' => trim((string) ($item->name ?? '')),
            'sku' => trim((string) ($item->sku ?? '')),
            'gtin' => trim((string) ($item->gtin ?? '')),
            'mpn' => trim((string) ($item->mpn ?? '')),
            'weight' => (float) ($item->weight ?? 0),
            'width' => (float) ($item->width ?? 0),
            'height' => (float) ($item->height ?? 0),
            'depth' => (float) ($item->depth ?? 0),
            'manufacturer' => $manufacturers,
        ];
    }

    /**
     * Read the details of these products: one statement for the products with their names in the page's language,
     * one for their manufacturers' names.
     *
     * @param list<int> $itemIds The products, each one the visitor may open.
     *
     * @since  2.3.0
     */
    private static function read(array $itemIds): void
    {
        if ($itemIds === []) {
            return;
        }

        /** @var DatabaseInterface $db */
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['a.id', 'a.sku', 'a.gtin', 'a.mpn', 'a.weight', 'a.width', 'a.height', 'a.depth']))
            ->from($db->quoteName('#__alfa_items', 'a'))
            ->whereIn($db->quoteName('a.id'), $itemIds);

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_items',
            langPrimaryColumn: 'id_item',
            fields:            ['name'],
        );

        $makers = $db->getQuery(true)
            ->select($db->quoteName(['im.item_id', 'm.id']))
            ->from($db->quoteName('#__alfa_items_manufacturers', 'im'))
            ->join('INNER', $db->quoteName('#__alfa_manufacturers', 'm'), $db->quoteName('m.id') . ' = ' . $db->quoteName('im.manufacturer_id'))
            ->whereIn($db->quoteName('im.item_id'), $itemIds)
            ->order($db->quoteName('im.item_id') . ' ASC, ' . $db->quoteName('m.id') . ' ASC');

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $makers,
            mainAlias:         'm',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_manufacturers',
            langPrimaryColumn: 'id_manufacturer',
            fields:            ['name'],
        );

        $byItem = [];

        foreach ($db->setQuery($makers)->loadObjectList() ?: [] as $row) {
            $name = trim((string) ($row->name ?? ''));

            if ($name !== '') {
                $byItem[(int) $row->item_id][] = $name;
            }
        }

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            self::$read[(int) $row->id] = [
                'name' => trim((string) ($row->name ?? '')),
                'sku' => trim((string) ($row->sku ?? '')),
                'gtin' => trim((string) ($row->gtin ?? '')),
                'mpn' => trim((string) ($row->mpn ?? '')),
                'weight' => (float) $row->weight,
                'width' => (float) $row->width,
                'height' => (float) $row->height,
                'depth' => (float) $row->depth,
                'manufacturer' => $byItem[(int) $row->id] ?? [],
            ];
        }
    }
}
