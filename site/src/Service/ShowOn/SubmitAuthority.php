<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\ShowOn;

use Alfa\Component\Alfa\Site\Service\FieldState\StateBag;
use Joomla\CMS\Form\Form;

defined('_JEXEC') or die;

/**
 * The SUBMIT half of ShowOn for alfa-form-fields: {@see InitialState} decides the
 * first paint, the JS engine owns every live toggle, and this decides what the
 * server is allowed to demand once the customer presses submit.
 *
 * It exists because the browser and the form disagreed: the engine disables a
 * hidden field's inputs, so the field never posts, while `Form::validate()` went
 * on enforcing `required` against the value that could not possibly arrive, and a
 * hidden-but-required field made checkout unsubmittable.
 *
 * Same rule, same evaluator, same state contract as the JS twin, applied per
 * SECTION: a bucket is one ShowOn scope (`data-showon-scope` in the DOM), so the
 * delivery and invoice copies of a field (identical names, separate answers)
 * never read each other's values.
 *
 * A hidden field is REMOVED from the form, not merely relaxed: dropping the
 * element takes it out of `Form::filter()` too, so a value posted for a field the
 * rules hide can never reach the order or the saved user-info row.
 *
 * A product's fields (the options a customer chooses on the product page) are
 * judged by the same passes when a product goes into a cart or onto an order
 * ({@see self::hiddenItemFields()}): the buy form is one scope, and each field
 * answers under its number.
 *
 * @since  2.0.0
 */
final class SubmitAuthority
{
    /**
     * Fixpoint cap for chained rules (A hides B hides C); mirrors MAX_PASSES in
     * media/com_alfa/js/site/showon/showon-engine.js.
     */
    private const MAX_PASSES = 6;

    /**
     * Drop every ShowOn-hidden field of one section from both the form and the
     * submitted values.
     *
     * @param Form $form The form being validated (mutated: hidden fields removed).
     * @param object[] $fields The active field definitions for this section's context.
     * @param array $values The section's posted values, field name => value.
     * @param string $group The form group the section's fields live under.
     * @param array $extra Non-field surfaces of the same scope that a rule may
     *                     address (name => value); the checkout's own
     *                     `invoice_differs` toggle is one. Without them a leaf
     *                     reading such a surface would be neutral here while the
     *                     browser, which sees it in the DOM, found it decisive.
     *
     * @return array The values with every hidden field removed.
     *
     * @since  2.0.0
     */
    public static function prune(Form $form, array $fields, array $values, string $group, array $extra = []): array
    {
        foreach (self::hiddenFields(fields: $fields, values: $values, extra: $extra) as $name) {
            $form->removeField($name, $group);
            unset($values[$name]);
        }

        return $values;
    }

    /**
     * The names of the fields of one section that the rules hide for these values: what {@see self::prune()} removes,
     * read only. A caller that says which values it did not keep (the REST order write, in meta.warnings) asks
     * this beside the prune, so the two answer from one decision.
     *
     * @param object[] $fields The active field definitions for this section's context.
     * @param array $values The section's posted values, field name => value.
     * @param array $extra Non-field surfaces of the same scope a rule may address (see {@see self::prune()}).
     *
     * @return string[] The hidden field names.
     *
     * @since  2.3.0
     */
    public static function hiddenFields(array $fields, array $values, array $extra = []): array
    {
        // A rule addresses a field by its number (12.value); the form and the posted values name it by its name.
        $addresses = [];
        $rules = [];

        foreach ($fields as $field) {
            $name = (string) ($field->field_name ?? '');
            $id = (int) ($field->id ?? 0);

            if ($name === '' || $id <= 0) {
                continue;
            }

            $addresses[$name] = (string) $id;
            $rule = self::ruleOf($field);

            if ($rule !== null) {
                $rules[$name] = $rule;
            }
        }

        if (!$rules) {
            return [];
        }

        // $extra surfaces answer but are never themselves targets: they carry no
        // definition and so cannot be removed from the form.
        return array_map('strval', array_keys(self::hidden(addresses: $addresses, rules: $rules, values: $values, extra: $extra)));
    }

    /**
     * The fields of one product that its visibility rules hide for these answers, as field number => true: the
     * product's half of {@see self::hiddenFields()}, settled by the same passes and the same evaluator.
     *
     * The buy form is one scope and every field the page draws answers in it under its number, so a condition on
     * such a field is always decisive: a field with no answer is "not set". A field the page does not draw (its
     * plugin is unavailable) is not in $answers: a condition on it reads an address the state does not hold and is
     * skipped, as the engine skips one whose field it does not find on the page. A field the rules hide gives no
     * answer to the next pass, as the engine disables its inputs before it reads the form again.
     *
     * @param array<int, array> $rules Field number => its rule, for the fields that carry one.
     * @param array<int, mixed> $answers Every field of the product the page draws: its number => its answer (a
     *                                   value's number, a composition, a list of them, or null).
     *
     * @return array<int, true> The hidden fields, by number.
     *
     * @since  2.3.0
     */
    public static function hiddenItemFields(array $rules, array $answers): array
    {
        if ($rules === []) {
            return [];
        }

        $addresses = [];

        foreach (array_keys($answers) as $fieldId) {
            $addresses[(int) $fieldId] = (string) (int) $fieldId;
        }

        $hidden = [];

        foreach (array_keys(self::hidden(addresses: $addresses, rules: $rules, values: $answers, extra: [])) as $fieldId) {
            $hidden[(int) $fieldId] = true;
        }

        return $hidden;
    }

    /**
     * Settle which fields the rules hide. Re-evaluated until stable because a
     * hidden field stops contributing its value, exactly how the JS engine
     * parks a hidden field's inputs before the next pass reads the DOM.
     *
     * @param array<int|string, string> $addresses Every active field of the section: its name => its number, the
     *                                              prefix of its address in a rule (a product's field is named by its
     *                                              number).
     * @param array $rules Field name => rule tree, for the fields that carry one.
     * @param array $values The section's posted values, by field name.
     * @param array $extra Non-field surfaces of the same scope, by the name a rule addresses them with.
     *
     * @return array<int|string, true> The hidden field names, as a set.
     *
     * @since  2.0.0
     */
    private static function hidden(array $addresses, array $rules, array $values, array $extra): array
    {
        $evaluator = new RuleEvaluator();
        $hidden = [];

        for ($pass = 0; $pass < self::MAX_PASSES; $pass++) {
            $bag = new StateBag();

            foreach ($extra as $name => $value) {
                $bag->put(field: (string) $name, slice: ['value' => self::normalise($value)]);
            }

            // Every active field carries `.value`: null is a real "not set",
            // never an absent address, so a leaf reading a field of this section
            // is always decisive (and one reading another section stays neutral).
            foreach ($addresses as $name => $address) {
                $bag->put(
                    field: $address,
                    slice: ['value' => isset($hidden[$name]) ? null : self::normalise($values[$name] ?? null)],
                );
            }

            $changed = false;

            foreach ($rules as $name => $rule) {
                $isHidden = !$evaluator->isVisible($rule, $bag);

                if ($isHidden !== isset($hidden[$name])) {
                    $changed = true;

                    if ($isHidden) {
                        $hidden[$name] = true;
                    } else {
                        unset($hidden[$name]);
                    }
                }
            }

            if (!$changed) {
                break;
            }
        }

        return $hidden;
    }

    /**
     * A field's rule tree, or null when it carries none. The definition stores
     * `showon` as JSON inside the JSON params, so the inner value is still a
     * string at this point.
     *
     * @param object $field The field definition row.
     *
     *
     * @since  2.0.0
     */
    private static function ruleOf(object $field): ?array
    {
        $params = $field->params ?? null;

        if (\is_string($params)) {
            $params = json_decode($params, true);
        }

        $rule = \is_array($params) ? ($params['showon'] ?? null) : null;

        if (\is_string($rule)) {
            $rule = json_decode($rule, true);
        }

        return \is_array($rule) && !empty($rule['rules']) ? $rule : null;
    }

    /**
     * Normalise a posted value the way the JS StateReader does, so both twins
     * compare the same thing: an empty answer is "not set" (null), never the
     * empty string, and a multi-value field keeps only its real picks.
     *
     * @param mixed $value The posted value.
     *
     * @return mixed Scalar, list of scalars, or null.
     *
     * @since  2.0.0
     */
    private static function normalise(mixed $value): mixed
    {
        if (\is_array($value)) {
            $value = array_values(array_filter(
                $value,
                static fn ($entry) => !\is_array($entry) && trim((string) $entry) !== '',
            ));

            return match (\count($value)) {
                0 => null,
                1 => $value[0],
                default => $value,
            };
        }

        return trim((string) ($value ?? '')) === '' ? null : $value;
    }
}
