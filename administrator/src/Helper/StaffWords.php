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
use Throwable;

/**
 * What staff read about a write that was refused, from core's administrator language file: the one reader of the order
 * services, whose verbs run on the administrator and the REST API and also where that file is not loaded (a provider's
 * notification, the storefront, a task).
 *
 * A reason is written to follow another sentence ("No refund was started: ..."): it begins with a small letter and has
 * no full stop at its end. Where it is shown by itself, {@see self::alone()} makes it a sentence.
 *
 * Plain text: the screen that prints it escapes it.
 *
 * Usage:
 *   StaffWords::of('COM_ALFA_REFUSE_REFUND_NOTHING_LEFT', $paymentId);
 *   StaffWords::alone(StaffWords::of('COM_ALFA_REFUSE_ORDER_BUSY', $orderId));
 *
 * @since  3.0.0
 */
final class StaffWords
{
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
     * A reason of more than one sentence, as one text: a full stop between two, none at its end.
     *
     * @param array $sentences The sentences, each a nested key ({@see NotificationText::key()}).
     *
     * @since  3.0.0
     */
    public static function together(array ...$sentences): NotificationText
    {
        return NotificationText::of(NotificationText::SENTENCES, NotificationText::join(items: array_values($sentences), separator: '. '));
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
