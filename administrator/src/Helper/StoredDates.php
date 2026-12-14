<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

use DateTimeImmutable;
use Joomla\CMS\Form\Field\SubformField;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use SimpleXMLElement;

/**
 * A form reads dates that no one typed on a screen: a record's stored values laid back, what code gives, a REST body.
 *
 * A calendar of an edit form is drawn and typed in the date order of the operator's language (translateformat): 25-03-2031
 * 10:00:00 in Greek. Joomla's calendar field then reads every value in that order, whoever sends it, and throws on a
 * stored 2031-03-25 10:00:00. In English the two orders are the same. {@see self::read()} runs a step in which the form,
 * and every form its subforms hold, reads a date as Joomla's Date does, in any language, and leaves the form as it was:
 * a subform's form is one of the whole request's, and a screen drawn or read after keeps the operator's order. The REST
 * API has no screen: a form it loads reads dates so from then on ({@see self::always()}).
 *
 * THE TIME is the filter's: a field that says so (user_utc, server_utc) reads a value with no offset in the user's or
 * the site's time zone and turns it into UTC, what a body of the REST API means by one. A stored value is UTC already, so
 * reading it moves it by the zone's hours: {@see self::putBack()} gives the fields laid back what they held.
 *
 *     $valid = StoredDates::read(form: $form, work: fn (): array|bool => $form->process($data));
 *
 * @since  3.0.0
 */
final class StoredDates
{
    /**
     * Run a step with the form's calendars reading stored dates.
     *
     * @template T
     *
     * @param Form $form The form.
     * @param callable(): T $work The step: it filters or validates data by the form.
     *
     * @return T What the step answers; what it throws is thrown on.
     *
     * @since  3.0.0
     */
    public static function read(Form $form, callable $work): mixed
    {
        $calendars = self::calendarsOf(form: $form);
        $said = array_map(static fn (SimpleXMLElement $calendar): string => (string) $calendar['translateformat'], $calendars);

        foreach ($calendars as $calendar) {
            $calendar['translateformat'] = 'false';
        }

        try {
            return $work();
        } finally {
            foreach ($calendars as $index => $calendar) {
                $calendar['translateformat'] = $said[$index];
            }
        }
    }

    /**
     * A date a screen's calendar posted where no form filters it (a list's date filter), in the one order every language
     * reads: 25-03-2031 posted in Greek is 2031-03-25. Text that is not in the operator's order (a link's, a bookmark's)
     * is answered as it came.
     *
     * @param string $posted The text posted.
     * @param bool $time Whether the calendar shows a time.
     *
     * @since  3.0.0
     */
    public static function ofCalendar(string $posted, bool $time): string
    {
        $date = DateTimeImmutable::createFromFormat('!' . Text::_($time ? 'DATE_FORMAT_FILTER_DATETIME' : 'DATE_FORMAT_FILTER_DATE'), trim($posted));

        // A day a month does not have (31-02) is no date, not the next month's.
        return $date === false || DateTimeImmutable::getLastErrors() !== false ? $posted : $date->format($time ? 'Y-m-d H:i:s' : 'Y-m-d');
    }

    /**
     * Have the form's calendars read stored dates for the rest of the request: a form loaded where no screen is drawn.
     *
     * @param Form $form The form.
     *
     * @since  3.0.0
     */
    public static function always(Form $form): void
    {
        foreach (self::calendarsOf(form: $form) as $calendar) {
            $calendar['translateformat'] = 'false';
        }
    }

    /**
     * The validated data with the fields laid back from a stored record as the record holds them, where the form's
     * filter reads a date into UTC: the field itself, or a field of its subform's rows, at any depth.
     *
     * @param Form $form The form.
     * @param array<string, mixed> $valid The data as the form's filter gave it.
     * @param array<string, mixed> $stored The data before it.
     * @param string[] $laidBack The fields that hold a stored value.
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    public static function putBack(Form $form, array $valid, array $stored, array $laidBack): array
    {
        foreach (array_unique($laidBack) as $key) {
            if (\array_key_exists($key, $valid) && \array_key_exists($key, $stored) && self::holdsUtcDates(field: $form->getField($key))) {
                $valid[$key] = $stored[$key];
            }
        }

        return $valid;
    }

    /**
     * Whether a field holds a date its filter reads as the user's or the server's local time and turns into UTC
     * (user_utc, server_utc): itself, or a field of its subform's rows, at any depth.
     *
     * @param FormField|false $field The field, false for a name the form has not.
     *
     * @since  3.0.0
     */
    private static function holdsUtcDates(FormField|false $field): bool
    {
        if ($field === false) {
            return false;
        }

        if (\in_array(strtoupper((string) $field->getAttribute('filter')), ['USER_UTC', 'SERVER_UTC'], true)) {
            return true;
        }

        if (!$field instanceof SubformField) {
            return false;
        }

        foreach ($field->loadSubForm()->getFieldset() as $inner) {
            if (self::holdsUtcDates(field: $inner)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The calendars that read the operator's order, in the form and in the form of every subform it holds, whose rows
     * are filtered by a form of their own (a product's own labels and their periods).
     *
     * @param Form $form The form.
     *
     * @return list<SimpleXMLElement>
     *
     * @since  3.0.0
     */
    private static function calendarsOf(Form $form): array
    {
        $xml = $form->getXml();
        $calendars = $xml->xpath("//field[translate(@type, 'CALENDR', 'calendr') = 'calendar'][@translateformat and not(@translateformat = 'false' or @translateformat = '')]") ?: [];

        foreach ($xml->xpath("//field[translate(@type, 'SUBFORM', 'subform') = 'subform'][not(ancestor::field)]") ?: [] as $element) {
            $groups = array_map('strval', $element->xpath('ancestor::fields[@name]/@name') ?: []);
            $field = $form->getField((string) $element['name'], $groups === [] ? null : implode('.', $groups));

            if ($field instanceof SubformField) {
                array_push($calendars, ...self::calendarsOf(form: $field->loadSubForm()));
            }
        }

        return $calendars;
    }
}
