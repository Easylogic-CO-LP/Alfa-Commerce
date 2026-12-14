<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\StockAlert;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockVisibilityPolicy;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceCalculator;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Alfa\Component\Alfa\Site\Service\Pricing\PricingIntent;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Whether a unit (a product, or one variant of it) can be bought now: what a back-in-stock e-mail says, asked before
 * one is written and again before it is sent.
 *
 * Two questions. Of the unit, the same for everybody ({@see self::onSale()}): the shop sells online, the product is
 * published and within its period, the variant is published, and the shop's stock rule lets it be sold. Of a customer
 * ({@see self::by()}): the catalogue shows the product to that customer (the product's and the categories' audiences,
 * the categories' publishing), and a price applies to them, from the quantity the product page opens with or from a
 * larger one, as the notify button asks it. A customer is the account the request was made with, or a guest, at the
 * place the product page was priced for, or with no place known; priced in the shop's default currency. An account
 * that may not sign in buys nothing.
 *
 * @since  3.0.0
 */
final class BuyableUnit
{
    /**
     * @param DatabaseInterface $db The shop's connection.
     *
     * @since  3.0.0
     */
    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * Whether the unit is on sale, whoever asks.
     *
     * @param int $itemId The product.
     * @param int $combinationId The variant, 0 for none.
     *
     * @since  3.0.0
     */
    public function onSale(int $itemId, int $combinationId): bool
    {
        if (!ShopMode::sellsOnline()) {
            return false;
        }

        $policy = new StockVisibilityPolicy();
        $now = ActiveDateCondition::now();
        $query = $this->db->getQuery(true)
            ->select('1')
            ->from($this->db->quoteName('#__alfa_items', 'a'))
            ->where($this->db->quoteName('a.id') . ' = :item')
            ->where($this->db->quoteName('a.state') . ' = 1')
            ->where('(' . $this->db->quoteName('a.publish_up') . ' IS NULL OR ' . $this->db->quoteName('a.publish_up') . ' <= :from)')
            ->where('(' . $this->db->quoteName('a.publish_down') . ' IS NULL OR ' . $this->db->quoteName('a.publish_down') . ' >= :until)')
            ->bind(':item', $itemId, ParameterType::INTEGER)
            ->bind(':from', $now)
            ->bind(':until', $now);

        if ($combinationId > 0) {
            $query->join('INNER', $this->db->quoteName('#__alfa_item_combinations', 'c'), $this->db->quoteName('c.item_id') . ' = ' . $this->db->quoteName('a.id'))
                ->where($this->db->quoteName('c.id') . ' = :combination')
                ->where($this->db->quoteName('c.state') . ' = 1')
                ->where($policy->combinationSellableExpression(combinationAlias: 'c', itemAlias: 'a'))
                ->bind(':combination', $combinationId, ParameterType::INTEGER);
        } else {
            $query->where($policy->sellableExpression(alias: 'a'));
        }

        return (bool) $this->db->setQuery($query, 0, 1)->loadResult();
    }

    /**
     * Whether a customer can buy the unit now.
     *
     * @param int $itemId The product.
     * @param int $combinationId The variant, 0 for none.
     * @param int $userId The customer's account, 0 for a guest.
     * @param int $placeId The place the product page was priced for, 0 for none.
     *
     * @since  3.0.0
     */
    public function by(int $itemId, int $combinationId, int $userId, int $placeId): bool
    {
        if (!$this->onSale(itemId: $itemId, combinationId: $combinationId)) {
            return false;
        }

        $customer = $userId > 0 ? new User(identifier: $userId) : new User();

        // An account Joomla does not let in: gone, blocked, or not activated yet, which it keeps blocked until then.
        if ($userId > 0 && ((int) $customer->id !== $userId || (int) $customer->block === 1)) {
            return false;
        }

        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName(['a.id', 'a.quantity_min']))
            ->from($this->db->quoteName('#__alfa_items', 'a'))
            ->where($this->db->quoteName('a.id') . ' = :item')
            ->bind(':item', $itemId, ParameterType::INTEGER);
        (new CatalogAccessPolicy(userId: (int) $customer->id, groups: $customer->getAuthorisedGroups(), db: $this->db))->applyToItems(query: $query, alias: 'a');
        $item = $this->db->setQuery($query, 0, 1)->loadObject();

        if (!\is_object($item)) {
            return false;
        }

        $price = (new PriceCalculator())->calculateUnits(
            units: [$itemId => [$combinationId]],
            quantities: [$itemId => PricingIntent::catalog()->getQuantityForItem($item)],
            context: PriceContext::forIndex(currencyId: Currency::getDefault()->getId(), placeId: 0, usergroupId: 0)
                ->withCustomer(customer: $customer)->withLocation(placeId: $placeId),
        )[$itemId][$combinationId] ?? null;

        return $price !== null && ($price->isPriced() || $price->pricedFrom() !== null);
    }
}
