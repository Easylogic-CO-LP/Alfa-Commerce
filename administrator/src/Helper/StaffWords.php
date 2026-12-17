<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Throwable;

/**
 * What staff read about a write that was refused, from core's administrator language file: the one reader of the order
 * services, whose verbs run on the administrator and the REST API and also where that file is not loaded (a provider's
 * notification, the storefront, a task).
 *
 * A reason is written to follow another sentence ("No refund was started: ..."): it begins with a small letter and has
 * no full stop at its end. Where it is shown by itself, {@see self::alone()} makes it a sentence; where a sentence
 * carries it, {@see self::carry()} ends that sentence once, also when the reason is a whole sentence.
 *
 * Plain text: the screen that prints it escapes it.
 *
 * Usage:
 *   StaffWords::of('COM_ALFA_REFUSE_REFUND_NOTHING_LEFT', $paymentId);
 *   StaffWords::alone(StaffWords::of('COM_ALFA_REFUSE_ORDER_BUSY', $orderId));
 *   StaffWords::carry('COM_ALFA_LEDGER_ACTION_FAILED', $reason);
 *
 * @since  3.0.0
 */
final class StaffWords
{
    /** How many records {@see self::few()} names before it says how many more there are. */
    public const FEW = 5;

    /**
     * The words of a language key, with its values in their places.
     *
     * @param string $key The language key.
     * @param mixed ...$values The values of its places, in order: literals, or parameters of {@see NotificationText}.
     *
     * @since  3.0.0
     */
    public static function of(string $key, mixed ...$values): string
    {
        return self::read(NotificationText::of($key, ...$values));
    }

    /**
     * The words of a text that a notice keeps too, as its key and values.
     *
     * @param NotificationText $text The text.
     *
     * @since  3.0.0
     */
    public static function read(NotificationText $text): string
    {
        self::load();

        return NotificationText::read(text: $text);
    }

    /**
     * A reason of more than one sentence, as one text: a full stop between two, none at its end. Whole reasons may be
     * given too, already in words: each after the first then begins with a capital, as a sentence does.
     *
     * @param array|string ...$sentences The sentences: a nested key ({@see NotificationText::key()}), or a reason's words.
     *
     * @since  3.0.0
     */
    public static function together(array|string ...$sentences): NotificationText
    {
        $items = [];

        foreach (array_values($sentences) as $index => $sentence) {
            $items[] = \is_array($sentence) ? $sentence : self::reason($index === 0 ? $sentence : self::alone($sentence));
        }

        return NotificationText::of(NotificationText::SENTENCES, NotificationText::join(items: $items, separator: '. '));
    }

    /**
     * Items that may hold commas of their own, as one list in the reader's language ({@see NotificationText::items()}).
     *
     * @param string[] $items The items, in words.
     *
     * @since  3.0.0
     */
    public static function items(array $items): string
    {
        self::load();

        return NotificationText::readParameter(NotificationText::items($items));
    }

    /**
     * Records that a refusal names, when there may be any number of them: the first five, then how many more ("#3, #4,
     * #5, #6, #7 and 95 more"). The ones that say most are given first.
     *
     * @param array $records The records, in words or by number; escaped already where the sentence is markup.
     * @param string $separator What stands between two of them.
     *
     * @since  3.0.0
     */
    public static function few(array $records, string $separator = ', '): string
    {
        self::load();

        $more = \count($records) - self::FEW;

        return implode($separator, \array_slice($records, 0, self::FEW))
            . ($more > 0 ? ' ' . Text::plural('COM_ALFA_DASHCARD_ATTENTION_LINES_MORE', $more) : '');
    }

    /**
     * A sentence with the reason it carries in its place ("Nothing was recorded: %s."). The carrier ends the sentence,
     * so a reason that is a whole sentence gives up its own full stop.
     *
     * @param string $carrier The carrier's language key, with one place and its full stop.
     * @param string $reason The reason, in words.
     *
     * @since  3.0.0
     */
    public static function carry(string $carrier, string $reason): string
    {
        return self::of($carrier, self::reason($reason));
    }

    /**
     * A text as a reason that another sentence carries: without the full stop at its end.
     *
     * @param string $text The text.
     *
     * @since  3.0.0
     */
    public static function reason(string $text): string
    {
        return rtrim(trim($text), '.');
    }

    /**
     * A reason as a sentence of its own: its first letter a capital, a full stop at its end. One that is a sentence
     * already reads the same.
     *
     * @param string $reason The reason, as it follows another sentence.
     *
     * @since  3.0.0
     */
    public static function alone(string $reason): string
    {
        $reason = trim($reason);

        if ($reason === '') {
            return '';
        }

        return mb_strtoupper(mb_substr($reason, 0, 1)) . mb_substr($reason, 1) . (preg_match('/[.!?]$/u', $reason) === 1 ? '' : '.');
    }

    /**
     * Load core's administrator language for com_alfa on a request that has not. The storefront's own com_alfa strings
     * are loaded again over it, so a string both files hold keeps its storefront wording for the rest of the request.
     *
     * @since  3.0.0
     */
    public static function load(): void
    {
        try {
            $language = Factory::getApplication()->getLanguage();
            $loaded = array_keys((array) ($language->getPaths('com_alfa') ?? []));
            $from = static fn (string $root): bool => array_filter($loaded, static fn (string $file): bool => str_starts_with($file, $root)) !== [];

            if ($from(JPATH_ADMINISTRATOR . '/')) {
                return;
            }

            $language->load('com_alfa', JPATH_ADMINISTRATOR);

            if ($from(JPATH_SITE . '/language/') || $from(JPATH_SITE . '/components/')) {
                $language->load('com_alfa', JPATH_SITE, null, true);
            }
        } catch (Throwable) {
            // No application or no language: the words are then their language key; the log keeps the detail.
        }
    }
}
