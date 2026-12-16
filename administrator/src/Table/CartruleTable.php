<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Table;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Administrator\Table\Traits\HasUniqueValuesTrait;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseInterface;

/**
 * Cart rule table.
 *
 * @since  2.0.0
 */
class CartruleTable extends Table
{
    use HasUniqueValuesTrait;

    /**
     * Indicates that columns fully support the NULL value in the database:
     * the rule's `code` MUST stay NULL for automatic rules (an empty string
     * would collide on the unique key and break the coupon semantics).
     *
     * @var bool
     * @since  2.0.0
     */
    protected $_supportNullValue = true;

    /**
     * Constructor
     *
     * @param DatabaseInterface $db A database connector object.
     *
     * @since  2.0.0
     */
    public function __construct(DatabaseInterface $db)
    {
        $this->typeAlias = 'com_alfa.cartrule';
        parent::__construct('#__alfa_cart_rules', 'id', $db);
        $this->setColumnAlias('published', 'state');
    }

    /**
     * Normalise the discount base before validation, and refuse a discount that takes more than the price: a value
     * below zero, or a percentage above 100 (the discount rules' own ceiling). A fixed amount is capped by the engine
     * at what it is taken off. A coupon code another rule has is refused too.
     *
     * A line-item rule ALWAYS measures on its matching lines: the engine takes
     * that branch whatever `discount_base` says, so "Whole cart" is a choice
     * with no effect. Rather than store a value that lies about the behaviour,
     * fold it onto the one that describes it. The merchant sees their choice
     * corrected to "Matching lines" on reload, which is also the clearest way
     * to teach the rule.
     *
     * @return bool True when the row may be stored.
     *
     * @since  2.0.0
     */
    public function check()
    {
        if (!parent::check()) {
            return false;
        }

        if ((string) $this->discount_class === 'product' && (string) $this->discount_base === 'cart') {
            $this->discount_base = 'matching';
        }

        $value = $this->action_value ?? 0;

        if (is_numeric($value) && (float) $value < 0) {
            $this->setError(RefusedException::invalid(code: 'invalid', sentence: Text::_('COM_ALFA_ERROR_DISCOUNT_VALUE_NEGATIVE'), pointer: '/action_value'));

            return false;
        }

        if ((string) ($this->action ?? 'percent') === 'percent' && is_numeric($value) && (float) $value > 100) {
            $this->setError(RefusedException::invalid(code: 'invalid', sentence: Text::_('COM_ALFA_ERROR_DISCOUNT_PERCENT_RANGE'), pointer: '/action_value'));

            return false;
        }

        $code = self::couponCode($this->code ?? null);

        return $code === null || $this->heldAlone(values: ['code' => $code], sentence: Text::sprintf('COM_ALFA_ERROR_CARTRULE_CODE_TAKEN', $code), pointer: '/code');
    }

    /**
     * Normalise before storing: a blank code becomes NULL (automatic rule).
     *
     * @param bool $updateNulls True to update fields even if they are null.
     *
     * @return bool True on success.
     *
     * @since  2.0.0
     */
    public function store($updateNulls = true)
    {
        $this->code = self::couponCode($this->code ?? null);

        return parent::store($updateNulls);
    }

    /**
     * A coupon code as the row holds it: trimmed, in capitals; null for none.
     *
     * @param mixed $code The code as given.
     *
     * @since  3.0.0
     */
    private static function couponCode(mixed $code): ?string
    {
        $code = strtoupper(trim((string) $code));

        return $code === '' ? null : $code;
    }
}
