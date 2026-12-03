<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Model\ItemsModel as SiteItemsModel;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

/**
 * The choices a shopper has on a category's page, or on the page of all the shop's products, for the Filters part of
 * the editor's Alfa Commerce window (tmpl/categories/modal.php): a link to such a page with filters, and the products
 * of {acategory 31 show=products} filtered the same way. Read by the site's own products list, as the category's page
 * reads them: the manufacturers of its products, the fields its filters offer with their values (a category offers
 * its own; all the products every field the filters can use), whether a price can be filtered (the shop sells
 * online), and the sorts a shopper chooses from.
 *
 * @since  2.3.0
 */
final class FilterChoices
{
    /**
     * The choices of one category's page, or of all the products.
     *
     * @param int $categoryId The category, 0 for all the products.
     *
     * @return array{manufacturers: list<array{id: int, name: string}>, fields: list<array{id: int, name: string, values: list<array{id: int, name: string}>}>, prices: bool}
     *
     * @since  2.3.0
     */
    public static function of(int $categoryId): array
    {
        $model = Models::create(SiteItemsModel::class, ['ignore_request' => true]);
        $model->setCategoryContext(categoryId: max(0, $categoryId));
        $manufacturers = [];
        $fields = [];

        foreach ($model->getAvailableManufacturers() as $id => $manufacturer) {
            $manufacturers[] = ['id' => (int) $id, 'name' => trim((string) ($manufacturer['name'] ?? '')) ?: '#' . (int) $id];
        }

        foreach ($model->getAvailableItemFieldValues() as $fieldId => $facet) {
            $values = [];

            foreach ((array) ($facet['values'] ?? []) as $valueId => $value) {
                $values[] = ['id' => (int) $valueId, 'name' => trim((string) ($value['name'] ?? '')) ?: '#' . (int) $valueId];
            }

            if ($values !== []) {
                $fields[] = ['id' => (int) $fieldId, 'name' => (string) ($facet['label'] ?? '#' . (int) $fieldId), 'values' => $values];
            }
        }

        return ['manufacturers' => $manufacturers, 'fields' => $fields, 'prices' => ShopMode::sellsOnline()];
    }

    /**
     * The sorts a shopper chooses from on a category's page, each by its word in {acategory} (order=, TextTokens::ORDERS)
     * with the sort's name on that page (the storefront's own list, components/com_alfa/forms/filter_items.xml) and
     * the sort as the page reads it from its address (list[fullordering]): only the sorts the page offers, in the
     * variable's order.
     *
     * @return array<string, array{label: string, ordering: string}> The word => the sort.
     *
     * @since  2.3.0
     */
    public static function sorts(): array
    {
        // The sort names are the storefront's words.
        Factory::getApplication()->getLanguage()->load('com_alfa', JPATH_SITE);

        $path = JPATH_SITE . '/components/com_alfa/forms/filter_items.xml';
        $xml = is_file($path) ? simplexml_load_file($path) : false;
        $labels = [];

        foreach ($xml ? ($xml->xpath('//fields[@name="list"]/field[@name="fullordering"]/option') ?: []) : [] as $option) {
            $labels[(string) $option['value']] = Text::_((string) $option);
        }

        $sorts = [];

        foreach (TextTokens::ORDERS as $word => $ordering) {
            if (isset($labels[$ordering])) {
                $sorts[$word] = ['label' => $labels[$ordering], 'ordering' => $ordering];
            }
        }

        return $sorts;
    }

    /**
     * Whether the shop has a page of all its products: a published menu item of the site that lists the products of
     * no category (index.php?option=com_alfa&view=items, no category_id). A link to all the products is offered only
     * then; without one the link would lead to Joomla's address of no menu item.
     *
     * @param DatabaseInterface $db The database.
     *
     * @since  2.3.0
     */
    public static function allProductsPage(DatabaseInterface $db): bool
    {
        $query = $db->getQuery(true)
            ->select($db->quoteName('link'))
            ->from($db->quoteName('#__menu'))
            ->where($db->quoteName('client_id') . ' = 0')
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('link') . ' LIKE ' . $db->quote('index.php?option=com_alfa&view=items%'));

        foreach ($db->setQuery($query)->loadColumn() as $link) {
            parse_str((string) parse_url((string) $link, PHP_URL_QUERY), $request);

            // A menu item of the general listing keeps its empty category: category_id= or none.
            if (($request['view'] ?? '') === 'items' && (int) ($request['category_id'] ?? 0) <= 0) {
                return true;
            }
        }

        return false;
    }
}
