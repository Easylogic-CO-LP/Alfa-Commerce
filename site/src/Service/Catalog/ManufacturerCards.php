<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;

/**
 * The manufacturers a text shows ({amanufacturer 3}, {amanufacturer 3,5,9}, {amanufacturer 3 show=products}): for
 * each, its name in the page's language, the link to its page, and when the text asks, its logo.
 *
 * A manufacturer is shown when it is published: a manufacturer carries no access level, so a published one is one
 * every visitor may see. Bounded by kind, whatever the number of variables: the manufacturers in one read, their logos
 * in one more ({@see MediaHelper::getMediaData()}). A manufacturer's links are made once in the request. The caller
 * bounds how many it names.
 *
 * @since  2.3.0
 */
final class ManufacturerCards
{
    /**
     * The links to the manufacturers' pages made in this request, by manufacturer id (not escaped).
     *
     * @var array<int, string>
     *
     * @since  2.3.0
     */
    private static array $links = [];

    /**
     * The cards of these manufacturers, those that are shown. The logo is the first of the manufacturer's pictures,
     * its thumbnail; a manufacturer without one has none.
     *
     * @param list<int> $manufacturerIds The manufacturers.
     * @param bool $logos Whether their logos are read.
     *
     * @return array<int, array{name: string, link: string, logo: string}> By manufacturer id, those shown; logo '' without
     *         a logo or when not read.
     *
     * @since  2.3.0
     */
    public static function of(array $manufacturerIds, bool $logos): array
    {
        $manufacturerIds = array_values(array_unique(array_filter(array_map('intval', $manufacturerIds), static fn (int $id): bool => $id > 0)));

        if ($manufacturerIds === []) {
            return [];
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('a.id'))
            ->from($db->quoteName('#__alfa_manufacturers', 'a'))
            ->whereIn($db->quoteName('a.id'), $manufacturerIds)
            ->where($db->quoteName('a.state') . ' = 1');

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_manufacturers',
            langPrimaryColumn: 'id_manufacturer',
            fields:            ['name'],
        );

        $names = [];

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $names[(int) $row->id] = trim((string) ($row->name ?? ''));
        }

        if ($names === []) {
            return [];
        }

        $media = $logos ? MediaHelper::getMediaData(origin: 'manufacturer', itemIDs: array_keys($names)) : [];
        $cards = [];

        // In the order asked.
        foreach ($manufacturerIds as $manufacturerId) {
            if (!isset($names[$manufacturerId])) {
                continue;
            }

            $logo = $media[$manufacturerId][0] ?? null;

            $cards[$manufacturerId] = [
                'name' => $names[$manufacturerId],
                'link' => self::link(manufacturerId: $manufacturerId),
                'logo' => \is_object($logo) ? trim((string) ($logo->thumbnail_url ?? '')) : '',
            ];
        }

        return $cards;
    }

    /**
     * The address of a manufacturer's page (not escaped), made once in the request.
     *
     * @param int $manufacturerId The manufacturer.
     *
     * @since  2.3.0
     */
    public static function link(int $manufacturerId): string
    {
        return self::$links[$manufacturerId] ??= Route::_('index.php?option=com_alfa&view=manufacturer&id=' . $manufacturerId, false);
    }

    /**
     * The address of the list of a manufacturer's products (not escaped), the list its page links to as all its
     * products, with the filters and the sort of a grid of them, as the list reads them from its address:
     * filter[manufacturer]=3, then each filter by its key (filter[on_sale]=1, filter[fields][5]=12,13), then
     * list[fullordering]. The grid {amanufacturer 3 show=products on_sale=1 order=price} links to
     * index.php?option=com_alfa&view=items&filter[manufacturer]=3&filter[on_sale]=1&list[fullordering]=pf.final_price%20ASC,
     * where its products go on in the same order.
     *
     * @param int $manufacturerId The manufacturer.
     * @param array<string, string|array<int, string>> $filters The grid's filters, by the address's key
     *        ({@see \Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens::filters()}); a manufacturer= among them
     *        is left out, the list being this manufacturer's.
     * @param string $ordering The grid's sort as the list reads it ({@see \Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens::ORDERS}),
     *                         '' for the list's own.
     *
     * @since  2.3.0
     */
    public static function productsLink(int $manufacturerId, array $filters, string $ordering): string
    {
        $address = 'index.php?option=com_alfa&view=items&filter[manufacturer]=' . $manufacturerId;

        foreach ($filters as $key => $value) {
            if ($key === 'manufacturer') {
                continue;
            }

            foreach (\is_array($value) ? $value : ['' => $value] as $fieldId => $values) {
                $address .= '&filter[' . $key . ']' . ($fieldId !== '' ? '[' . (int) $fieldId . ']' : '') . '=' . str_replace('%2C', ',', rawurlencode((string) $values));
            }
        }

        if ($ordering !== '') {
            $address .= '&list[fullordering]=' . rawurlencode($ordering);
        }

        return Route::_($address, false);
    }

    /**
     * Forget the links made in this request: for a run that changes the manufacturers and draws them again in the same
     * request.
     *
     * @since  2.3.0
     */
    public static function forget(): void
    {
        self::$links = [];
    }
}
