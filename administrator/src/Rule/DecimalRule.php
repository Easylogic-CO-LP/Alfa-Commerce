<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Rule;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Service\Pricing\ExactAmount;
use Alfa\Component\Alfa\Site\Service\Pricing\StoredDecimal;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use SimpleXMLElement;
use UnexpectedValueException;

/**
 * A typed amount its DECIMAL(24,8) column holds as it is, or a refusal that
 * names it.
 *
 * The pair of {@see \Alfa\Component\Alfa\Administrator\Filter\DecimalFilter}:
 * the filter hands a figure the column holds as its exact text and passes any
 * other value on untouched; this rule refuses that value by name. A figure
 * finer than the column's eight places, or with more whole digits than it
 * holds, is therefore never rounded or cut by the column. A figure below the
 * field's own min is refused as well: the browser's box refuses it, and a REST
 * call has no box.
 *
 * @since  2.0.0
 */
class DecimalRule extends FormRule
{
    /**
     * @param SimpleXMLElement $element The field element.
     * @param mixed $value The filtered value.
     * @param string|null $group The field group.
     * @param Registry|null $input The whole posted data.
     * @param Form|null $form The form.
     *
     * @return bool True when the column holds the value as it is and the field's min, if it names one, allows it.
     *
     * @throws UnexpectedValueException With the operator's words, naming the figure.
     *
     * @since  2.0.0
     */
    public function test(SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
    {
        $refusal = self::refusal(value: $value, least: (string) $element['min']);

        if ($refusal !== null) {
            throw new UnexpectedValueException($refusal);
        }

        return true;
    }

    /**
     * The rule, for a value no form brings (a parcel's weight over REST, a variant's own measure): the operator's words
     * for a value the column does not hold as it is or the minimum does not allow, or null when it passes.
     *
     * @param mixed $value The value.
     * @param string $least The smallest value taken, '' for none.
     *
     * @return string|null The refusal; null for a value that passes, an empty one among them.
     *
     * @since  3.0.0
     */
    public static function refusal(mixed $value, string $least = ''): ?string
    {
        // Emptiness is the required= attribute's business, not this rule's.
        if ($value === null || $value === '') {
            return null;
        }

        $typed = \is_string($value) ? trim($value) : $value;

        if (!\is_int($typed) && !\is_float($typed) && !(\is_string($typed) && is_numeric($typed))) {
            return Text::sprintf('COM_ALFA_ERROR_DECIMAL_NOT_A_NUMBER', \is_scalar($value) ? (string) $value : \gettype($value));
        }

        $exact = ExactAmount::ofNumber($typed);
        $least = trim($least);

        if (is_numeric($least) && $exact->compare(ExactAmount::ofNumber($least)) < 0) {
            return Text::sprintf('COM_ALFA_ERROR_DECIMAL_TOO_SMALL', (string) $typed, $least);
        }

        return match (StoredDecimal::refusal(value: $exact)) {
            StoredDecimal::FINER => Text::sprintf('COM_ALFA_ERROR_DECIMAL_TOO_FINE', (string) $typed, StoredDecimal::SCALE),
            StoredDecimal::LARGER => Text::sprintf('COM_ALFA_ERROR_DECIMAL_TOO_LARGE', (string) $typed),
            default => null,
        };
    }
}
