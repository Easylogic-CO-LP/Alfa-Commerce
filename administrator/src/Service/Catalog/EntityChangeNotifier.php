<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\Catalog\CatalogEntityChangedEvent;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Joomla\CMS\Log\Log;
use Throwable;

/**
 * Announces that auxiliary catalogue entity rows (categories, manufacturers, item field values) changed.
 *
 * THE SIBLING OF {@see VisibilityNotifier}, upholding the same rule for a different
 * band of state: **no catalogue state may change without an event-producing path.**
 * A consumer materialising these rows (a search engine that indexes categories and
 * manufacturers, for one) is only as correct as the signals it receives; a rename that stays
 * quiet does not fail, it produces an index that answers confidently with the OLD
 * name until the next full rebuild.
 *
 * A one-line call site is the point: the mutation sites say WHAT changed and nothing
 * else. Which plugin groups are loaded to hear it and what happens when nobody
 * listens live here, so a new emission point cannot get either subtly different.
 * Today's emission points: category/manufacturer save, delete, state change, inline
 * rename, and the tools backfill; every write of item field values
 * (ItemFieldValueService: the Values tab, the REST API, a write built in code, a field's
 * deletion), after its outermost commit. Batch reparenting deliberately does NOT emit: it
 * changes tree position, not the name/description/state a materialised copy carries.
 *
 * Notification NEVER fails a save: the catalogue is the source of truth and has
 * already been written; a stale copy is recoverable, a lost edit is not.
 *
 * @since  2.0.0
 */
final class EntityChangeNotifier
{
    /**
     * Announce changed (or removed) entity rows.
     *
     * @param string $entity Entity kind: `category` | `manufacturer` (the
     *                       SearchEntity backed values) | `itemfieldvalue`.
     * @param int[] $ids Changed row ids in the entity's own table domain.
     * @param bool $removed True when the rows were deleted (they can no longer be
     *                      re-read); false for every other change.
     *
     *
     * @since  2.0.0
     */
    public static function changed(string $entity, array $ids, bool $removed = false): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if ($entity === '' || $ids === []) {
            return;
        }

        CatalogueRevision::moved();

        try {
            $plugins = AlfaPluginHelper::get();

            // Both groups, mirroring VisibilityNotifier: search engines live in
            // `alfa-search`, while a feature package may also keep a copy. An
            // after phase (broadcast, isolated): one listener's failure is
            // logged and the next listener still hears the change.
            $plugins->importGroup('alfa-search');
            $plugins->importGroup('alfa');

            $plugins->dispatchIsolated(
                new CatalogEntityChangedEvent('onAlfaCatalogEntityChanged', [
                    'entity' => $entity,
                    'ids' => $ids,
                    'removed' => $removed,
                ]),
            );
        } catch (Throwable $e) {
            Log::add(
                entry:    'EntityChangeNotifier: listeners failed for ' . \count($ids)
                          . ' ' . $entity . ' row(s): ' . ErrorText::of($e),
                priority: Log::WARNING,
                category: 'com_alfa.catalog',
            );
        }
    }
}
