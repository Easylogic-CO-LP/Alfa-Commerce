<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Module\AlfaCatalog\Site\Provider;

use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Site\Model\ItemsModel;
use Alfa\Component\Alfa\Site\Model\ManufacturersModel;
use Joomla\CMS\Factory;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The manufacturers of a tab: chosen ones, or every manufacturer the shop shows; the featured ones only when the tab
 * says so.
 *
 * Read through the component's Manufacturers model, so what a visitor sees here is what the shop's Manufacturers page
 * shows them: published manufacturers, names in the page's language, the logos and the links the shop builds. One
 * read for the manufacturers and one for their logos, whatever their number. The optional product counts are one
 * more read for all of them together, made by the listing model itself (ItemsModel::getManufacturerCounts()): the
 * products this visitor may see and the stock policy shows, counted per manufacturer.
 *
 * A tab shows as many manufacturers as its number says, and all of them when the number is 0.
 *
 * @since  3.0.0
 */
final class ManufacturersProvider implements ProviderInterface
{
    /**
     * @var string[] What an entry shows: its logo and its name, its logo only, or its name only.
     * @since  3.0.0
     */
    public const SHOW = ['logo_name', 'logo', 'name'];

    /**
     * @var string[] Where an entry leads: the catalogue filtered by the manufacturer, or the manufacturer's own page.
     * @since  3.0.0
     */
    public const LINK = ['products', 'page'];

    /**
     * @var array<string, string> The order, as the setting names it, and the list ordering the model is handed for it.
     * @since  3.0.0
     */
    public const ORDERING = ['name' => 'name', 'ordering' => 'a.ordering'];

    /**
     * A manufacturers tab's query.
     *
     * @param array $row The stored tab row.
     * @param string $display The tab's presentation.
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    public function query(array $row, string $display): array
    {
        return [
            'ids' => Providers::ids($row['man_ids'] ?? []),
            'featured' => (int) ($row['man_featured'] ?? 0) === 1,
            'ordering' => Providers::choice($row['man_ordering'] ?? '', array_keys(self::ORDERING)),
            'limit' => max(0, (int) ($row['man_limit'] ?? 0)),
            'show' => Providers::choice($row['man_show'] ?? '', self::SHOW),
            'link' => Providers::choice($row['man_link'] ?? '', self::LINK),
            'counts' => (int) ($row['man_show_count'] ?? 0) === 1,
        ];
    }

    /**
     * The manufacturers of a tab: one object per manufacturer with its id, name, link, logo ('' when it has none),
     * the logo's description and its product count (null when counts are off).
     *
     * @param array<string, mixed> $query The tab's query.
     * @param Registry $params The module's settings.
     *
     * @return list<object>
     *
     * @since  3.0.0
     */
    public function records(array $query, Registry $params): array
    {
        $model = Models::create(ManufacturersModel::class, ['ignore_request' => true]);

        $chosen = Providers::ids($query['ids'] ?? []);

        if ($chosen !== []) {
            $model->setState('filter.manufacturers', $chosen);
        }

        if (!empty($query['featured'])) {
            $model->setState('filter.featured', 1);
        }

        $model->setState('list.ordering', self::ORDERING[Providers::choice($query['ordering'] ?? '', array_keys(self::ORDERING))]);
        $model->setState('list.direction', 'ASC');
        $model->setState('list.start', 0);
        // The operator's number; 0 is every manufacturer the shop shows.
        $model->setState('list.limit', max(0, (int) ($query['limit'] ?? 0)));

        $rows = $model->getItems() ?: [];
        $toPage = ($query['link'] ?? '') === 'page';
        // Every count in one read: the listing model counts its own result per manufacturer.
        $productCounts = !empty($query['counts']) && $rows !== []
            ? Models::create(ItemsModel::class, ['ignore_request' => true])
                ->getManufacturerCounts(array_map(static fn (object $row): int => (int) $row->id, $rows))
            : null;
        $records = [];

        foreach ($rows as $row) {
            $id = (int) $row->id;
            $name = (string) ($row->name ?? '');
            $media = $row->medias[0] ?? null;

            $records[] = (object) [
                'id' => $id,
                'name' => $name,
                'link' => (string) ($toPage ? $row->details_link : $row->link),
                'image' => (string) ($media->thumbnail_url ?? ''),
                // A logo always says whose it is: its own description, else the manufacturer's name.
                'alt' => trim((string) ($media->alt ?? '')) ?: $name,
                'count' => $productCounts === null ? null : (int) ($productCounts[$id] ?? 0),
            ];
        }

        return $records;
    }

    /**
     * A stored result is one page's (a link follows the page's menu item).
     *
     * @param array<string, mixed> $query The tab's query.
     * @param Registry $params The module's settings.
     *
     * @return array<int, mixed>
     *
     * @since  3.0.0
     */
    public function varies(array $query, Registry $params): array
    {
        return [Factory::getApplication()->getInput()->getInt('Itemid', 0)];
    }
}
