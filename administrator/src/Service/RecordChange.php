<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\General\RecordsChangedEvent;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * Says that records were changed where Joomla's own save does not say it: the one announcer of onAlfaRecordsChanged
 * ({@see RecordsChangedEvent}), which names the doors that call it.
 *
 * @since  3.0.0
 */
final class RecordChange
{
    /**
     * Tell the listeners once the write has committed, never after a rollback. A listener's failure is logged and
     * changes nothing of the write; with no listener nothing is kept.
     *
     * @param string $entity The kind of record: item, category, manufacturer.
     * @param array<int|string> $ids The records.
     * @param bool $prices Whether their price rows changed.
     * @param DatabaseInterface|null $db The connection of the write; the container's when null.
     *
     * @since  3.0.0
     */
    public static function tell(string $entity, array $ids, bool $prices = false, ?DatabaseInterface $db = null): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return;
        }

        try {
            $plugins = AlfaPluginHelper::get();
            $plugins->importGroup('alfa');

            if (!$plugins->hasListeners(RecordsChangedEvent::NAME)) {
                return;
            }
        } catch (Throwable $e) {
            Log::add(RecordsChangedEvent::NAME . ' of ' . $entity . ' ' . implode(', ', $ids) . ' was not told: ' . ErrorText::of($e), Log::WARNING, 'com_alfa');

            return;
        }

        PostCommit::defer(
            db: TransactionState::driver(db: $db ?? Factory::getContainer()->get(DatabaseInterface::class)),
            label: RecordsChangedEvent::NAME . ' of ' . $entity,
            work: static function () use ($plugins, $entity, $ids, $prices): void {
                $plugins->dispatchIsolated(new RecordsChangedEvent(RecordsChangedEvent::NAME, ['entity' => $entity, 'ids' => $ids, 'prices' => $prices]));
            },
        );
    }
}
