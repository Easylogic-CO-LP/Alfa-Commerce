<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Order;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;

/**
 * One charge the order carries beside its goods and its shipping, as it froze it when it was placed, read: a charge a
 * plugin added to the cart's totals (onCartTotals), or the payment method's fee (code payment_fee).
 *
 * Its money is its own, with its own tax rate: the order's total adds it to the goods and the shipping. A gateway that
 * sends the provider order lines with their tax sends each charge as its own line from these figures.
 *
 *     foreach ($order->contributions() as $charge) { ...a line of $charge->amount(), tax $charge->tax()... }
 *
 * READ-ONLY. Made by Order::contributions().
 *
 * @since  3.0.1
 */
final class OrderContribution
{
    /**
     * @param object $row The `#__alfa_order_contributions` record.
     * @param Currency $currency The order's currency.
     *
     * @since  3.0.1
     */
    public function __construct(private readonly object $row, private readonly Currency $currency)
    {
    }

    /** @return int The frozen charge's own id. @since 3.0.1 */
    public function id(): int
    {
        return (int) ($this->row->id ?? 0);
    }

    /** @return string The charge's fixed name, as its plugin gave it; payment_fee for the payment method's fee. @since 3.0.1 */
    public function code(): string
    {
        return (string) ($this->row->code ?? '');
    }

    /** @return string Who added it, group.element.code as the order recorded it; the fee names its method's plugin. @since 3.0.1 */
    public function source(): string
    {
        return (string) ($this->row->source ?? '');
    }

    /** @return string The name the customer read in the totals. @since 3.0.1 */
    public function name(): string
    {
        return MultilingualHelper::resolveLangMap((string) ($this->row->name ?? ''));
    }

    /** @return Money The charge, tax included: the figure the order's total adds. @since 3.0.1 */
    public function amount(): Money
    {
        return $this->money($this->row->amount_tax_incl ?? '0');
    }

    /** @return Money The charge, tax excluded. @since 3.0.1 */
    public function amountExcl(): Money
    {
        return $this->money($this->row->amount_tax_excl ?? '0');
    }

    /** @return Money The charge's own tax: amount() less amountExcl(). @since 3.0.1 */
    public function tax(): Money
    {
        return $this->amount()->subtract($this->amountExcl());
    }

    /** @return string The rate it was taxed at, in percent as exact decimal text: '24.000', '0.000' untaxed. @since 3.0.1 */
    public function taxRate(): string
    {
        return (string) ($this->row->tax_rate ?? '0.000');
    }

    /**
     * A frozen figure in the order's currency, read as the decimal text the column holds.
     *
     * @param mixed $value The column's value.
     *
     * @since  3.0.1
     */
    private function money(mixed $value): Money
    {
        return Money::of((string) $value, $this->currency);
    }
}
