<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

/**
 * Joomla's queued messages, handed to a script that shows them as text.
 *
 * The queue holds markup: Joomla prints it in the page, so a name in a message is escaped. A script's answer shows its
 * messages in the administrator's toast, which prints text, where an escaped name would read as its codes.
 *
 * @since  3.0.0
 */
final class QueuedMessages
{
    /**
     * The messages with their words as text.
     *
     * @param array<int, array{message?: mixed, type?: mixed}> $queued Joomla's queue, getMessageQueue().
     *
     * @return list<array{message: string, type: string}>
     *
     * @since  3.0.0
     */
    public static function asText(array $queued): array
    {
        return array_values(array_map(static fn (array $message): array => [
            'message' => trim(html_entity_decode(strip_tags((string) preg_replace('~<br\s*/?>~i', ' ', (string) ($message['message'] ?? ''))), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            'type' => (string) ($message['type'] ?? ''),
        ], $queued));
    }
}
