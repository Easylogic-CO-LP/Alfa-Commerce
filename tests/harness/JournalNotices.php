<?php

/**
 * A notification as it stands for the connection that reads it, the notices of its key still owed included.
 *
 * WHY THIS EXISTS. Inside a transaction a push or a clear is recorded as a notice single and written to the table only
 * after the commit (NotificationHelper, Tasks::notice()). A suite that raises a notice inside a sandbox it rolls back,
 * and reads the notice there, finds no row in the table.
 *
 * WHAT IT DOES. It reads the stored row with the key's notice singles still owed (pending or running, this
 * connection's uncommitted ones included) applied over it in the order raised, each one raised before the row's last
 * write skipped, as NotificationHelper::exists() and isOpen() answer, with its text. What it answers is what the
 * writes would leave. A single holding later writes of its key (`then`, each with when it was raised) is its writes
 * one by one. Staff archiving a notice inside the sandbox is NotificationHelper::clear(), which joins the same journal.
 *
 * WHO CALLS IT.
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/JournalNotices.php';
 *   $row = JournalNotices::row($db, $key);          // null when none would stand
 *   $n = JournalNotices::count($db, 'payments.unbooked.' . $id . '.');   // the keys under a prefix that would stand
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\Database\DatabaseDriver;

final class JournalNotices
{
    /**
     * A key's notification as it would stand after the notices of the key still owed are written: its columns (dedup_key,
     * notify_group, severity, title, message, url, view_access, url_access, readed, dismissed), or null.
     *
     * @param DatabaseDriver $db The connection.
     * @param string $key The key.
     *
     * @return array<string, mixed>|null
     */
    public static function row(DatabaseDriver $db, string $key): ?array
    {
        $row = $db->setQuery(
            'SELECT dedup_key, notify_group, severity, title, message, url, view_access, url_access, readed, dismissed, modified FROM '
            . $db->quoteName('#__alfa_notifications') . ' WHERE dedup_key = ' . $db->quote($key)
            . ' AND (expires IS NULL OR expires > UTC_TIMESTAMP())',
        )->loadAssoc() ?: null;
        $modified = (string) ($row['modified'] ?? '');

        if ($row !== null) {
            unset($row['modified']);
        }

        $owed = $db->setQuery(
            'SELECT id, created_at, payload FROM ' . $db->quoteName('#__alfa_tasks') . " WHERE handler = 'notice' AND state IN ('pending', 'running')"
            . ' AND payload LIKE ' . $db->quote(Tasks::noticePattern(key: $key)) . ' ORDER BY id',
        )->loadAssocList() ?: [];

        $writes = [];

        foreach ($owed as $single) {
            $op = json_decode((string) $single['payload'], true);

            if (!\is_array($op) || ($op['key'] ?? null) !== $key) {
                continue;
            }

            $then = \is_array($op['then'] ?? null) ? $op['then'] : [];
            unset($op['then']);
            $writes[] = [(string) $single['created_at'], $op];

            foreach ($then as $later) {
                if (\is_array($later)) {
                    $at = (string) ($later['raised'] ?? $single['created_at']);
                    unset($later['raised']);
                    $writes[] = [$at, $later];
                }
            }
        }

        foreach ($writes as [$raised, $op]) {
            if ($modified !== '' && strcmp($modified, $raised) > 0) {
                continue;
            }

            if (($op['op'] ?? '') === 'push') {
                $options = (array) ($op['options'] ?? []);
                $severity = \in_array($options['severity'] ?? '', ['success', 'info', 'warning', 'danger'], true) ? $options['severity'] : 'info';
                $fresh = $row === null;
                $row = array_merge($row ?? ['readed' => null, 'dismissed' => null], array_filter([
                    'dedup_key' => $key,
                    'notify_group' => (string) ($options['group'] ?? NotificationHelper::GROUP_GENERAL),
                    'severity' => $severity,
                    'title' => self::text(packed: $op['title'] ?? ''),
                    'message' => self::text(packed: $options['message'] ?? ''),
                    'url' => NotificationHelper::safeUrl((string) ($options['url'] ?? '')),
                    'view_access' => $options['view']['action'] ?? null,
                    'url_access' => $options['link']['action'] ?? null,
                ], static fn ($value): bool => $value !== null));

                if ($fresh || !empty($options['constant'])) {
                    $row['readed'] = null;
                    $row['dismissed'] = null;
                }
            } elseif (!empty($op['hard'])) {
                $row = null;
            } elseif ($row !== null && $row['dismissed'] === null) {
                $row['dismissed'] = 'pending';
            }
        }

        return $row;
    }

    /**
     * A title or a message as the write would store it: a key and its parameters as its snapshot, in the shop's default
     * administrator language; literal text as written.
     *
     * @param mixed $packed What the notice keeps ({@see NotificationText::pack()}).
     */
    private static function text(mixed $packed): string
    {
        $text = NotificationText::unpack(packed: $packed);

        return $text instanceof NotificationText ? NotificationText::snapshot(text: $text) : $text;
    }

    /**
     * How many keys under a prefix would carry a notification after the notices still owed are written.
     *
     * @param DatabaseDriver $db The connection.
     * @param string $prefix The prefix.
     */
    public static function count(DatabaseDriver $db, string $prefix): int
    {
        return \count(NotificationHelper::keys($prefix));
    }
}
