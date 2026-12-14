<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use SimpleXMLElement;
use Throwable;

/**
 * The fields of a form a write's data does not pass, each a refusal at its JSON pointer: the one place a refusal by a
 * form's rules names its field. The form's own rules are asked field by field, as Joomla's Form::validate() asks them,
 * on the data filtered as Form::process() filters it; a field the form disables that the data sends is refused as
 * Joomla refuses it. The pointer is the field's name, after its groups' names: the key the write's body sends.
 *
 *   a discount with no value                   -> Field required: Value, at /value
 *   a delivery field the shop requires, empty  -> Field required: Postcode, at /fields/postcode
 *
 * @since  3.0.0
 */
final class FormRefusals
{
    /**
     * The code of a refusal by a form's rules.
     *
     * @since  3.0.0
     */
    public const CODE = 'invalid';

    /**
     * The refusals of the form's rules, in the form's order; [] when every field takes the data's value.
     *
     * @param Form $form The form the data was validated against.
     * @param array $data The data, as the model was asked to validate it.
     *
     * @return list<Refusal>
     *
     * @since  3.0.0
     */
    public static function of(Form $form, array $data): array
    {
        $filtered = $form->filter($data);
        $input = new Registry(\is_array($filtered) ? $filtered : $data);
        $xml = $form->getXml();
        $refusals = [];

        // Every field of the form, its subforms' own fields aside, as Form::validate() reads them.
        foreach ($xml instanceof SimpleXMLElement ? ($xml->xpath('//field[not(ancestor::field/form/*)]') ?: []) : [] as $element) {
            $name = (string) $element['name'];
            $group = implode('.', array_map('strval', $element->xpath('ancestor::fields[@name]/@name') ?: []));
            $key = $group !== '' ? $group . '.' . $name : $name;
            $pointer = '/' . str_replace('.', '/', $key);

            // A field the form disables is not posted by its screen, so a write that sends one is refused, in Joomla's
            // words.
            if (\in_array((string) $element['disabled'], ['true', 'disabled'], true) && $input->exists($key)) {
                $refusals[] = new Refusal(code: self::CODE, sentence: Text::sprintf('JLIB_FORM_VALIDATE_FIELD_INVALID', self::label(element: $element)), pointer: $pointer);

                continue;
            }

            $field = $form->getField($name, $group !== '' ? $group : null);

            // A field the form does not draw takes no value either.
            if ($field === false) {
                if ($input->exists($key)) {
                    $refusals[] = new Refusal(code: self::CODE, sentence: Text::sprintf('JLIB_FORM_VALIDATE_FIELD_INVALID', $key), pointer: $pointer);
                }

                continue;
            }

            $valid = $field->validate($input->get($key), $group, $input);

            if ($valid instanceof Throwable) {
                $refusals[] = new Refusal(code: self::CODE, sentence: $valid->getMessage(), pointer: $pointer);
            }
        }

        return $refusals;
    }

    /**
     * A field's name as Joomla's Form::validate() says it: its label, translated unless the field says not to, else its
     * name.
     *
     * @param SimpleXMLElement $element The field's element.
     *
     * @since  3.0.0
     */
    private static function label(SimpleXMLElement $element): string
    {
        $label = (string) $element['label'];

        if ($label === '') {
            return Text::_((string) $element['name']);
        }

        return \in_array((string) $element['translateLabel'], ['false', 'off', '0'], true) ? $label : Text::_($label);
    }
}
