<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrency;

/**
 * An amount of an order's money: a number input that steps by the order's smallest unit.
 *
 * The order is the one the form holds (id_order), as validate="orderMoney"
 * ({@see \Alfa\Component\Alfa\Administrator\Rule\OrderMoneyRule}) reads it, and
 * its currency is taken at the scale the order keeps: the step is 1 at no
 * decimal places, 0.01 at two, 0.001 at three. The browser then takes every
 * exact amount of that money; the rule refuses a finer one on the server.
 *
 * A number with decimals ({@see DecimalField}): the value is shown as the exact
 * text it is bound with (form/field/decimal, Joomla's number input without its
 * float cast), as a float prints fourteen digits and a Save that changed
 * nothing else would write back what it showed.
 *
 * @since  2.0.0
 */
class OrderMoneyField extends DecimalField
{
    /**
     * The form field type.
     *
     * @var string
     *
     * @since  2.0.0
     */
    protected $type = 'OrderMoney';

    /**
     * The number input's data, its step the order's smallest unit.
     *
     * @return array
     *
     * @since  2.0.0
     */
    protected function getLayoutData()
    {
        $data = parent::getLayoutData();
        $scale = OrderCurrency::of(orderId: (int) $this->form->getValue('id_order'))->getDecimalPlaces();

        $data['step'] = $scale === 0 ? '1' : '0.' . str_repeat('0', $scale - 1) . '1';

        return $data;
    }
}
