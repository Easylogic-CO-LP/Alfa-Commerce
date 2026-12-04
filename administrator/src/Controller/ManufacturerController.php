<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\Traits\HasFailedCopyRedirect;
use Alfa\Component\Alfa\Administrator\Controller\Traits\HasFormPermissions;
use Alfa\Component\Alfa\Administrator\Controller\Traits\HasInlineEditTrait;
use Alfa\Component\Alfa\Administrator\Controller\Traits\JsonRefusalTrait;
use Alfa\Component\Alfa\Administrator\Event\Catalog\PricesChangedEvent;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualAliasConfig;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Model\ManufacturerModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogueFacts;
use Alfa\Component\Alfa\Administrator\Service\Catalog\EntityChangeNotifier;
use Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionManager;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchScope;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Manufacturer controller class.
 *
 * @since  1.0.0
 */
class ManufacturerController extends FormController
{
    use HasFormPermissions;
    use HasFailedCopyRedirect;
    use HasInlineEditTrait;
    use JsonRefusalTrait;

    /**
     * Base table backing the inline quick-edit endpoints.
     *
     * @since  2.0.0
     */
    private const INLINE_TABLE = '#__alfa_manufacturers';

    /**
     * Primary column of this entity's per-language aux tables.
     *
     * @since  2.0.0
     */
    private const INLINE_PRIMARY_COLUMN = 'id_manufacturer';

    /**
     * Translatable fields this list may quick-edit. Anything else is refused, so
     * a crafted request cannot reach a field the list does not render.
     *
     * @since  2.0.0
     */
    private const INLINE_FIELDS = ['name'];

    protected $view_list = 'manufacturers';

    /**
     * Inline quick-edit: load a translatable field's per-language values for the
     * list editor. Returns each installed content language exactly as stored
     * (no fallback), so the editor shows empty where a translation is missing.
     *
     *
     * @since  2.0.0
     */
    public function inlineLoad(): void
    {
        $this->assertInlineAuthorised();

        try {
            $id = RequestScalar::int($this->input, 'id');
            $field = RequestScalar::cmd($this->input, 'element');

            if ($id <= 0 || !\in_array($field, self::INLINE_FIELDS, true)) {
                throw new RuntimeException(Text::_('COM_ALFA_INLINE_UNSUPPORTED_FIELD'));
            }

            $this->assertRecordUnlocked(id: $id, table: self::INLINE_TABLE);

            $html = $this->renderInlineMultilingualEditor(
                id:            $id,
                table:         self::INLINE_TABLE,
                primaryColumn: self::INLINE_PRIMARY_COLUMN,
                field:         $field,
            );

            $this->sendInlineJson(true, '', ['html' => $html]);
        } catch (Throwable $e) {
            $this->sendInlineJson(false, ErrorText::of($e));
        }
    }

    /**
     * Inline quick-edit: persist a translatable field edited from the
     * manufacturers list, then rebuild the search documents of every linked item
     * - the brand name is projected into them, so without this the old name keeps
     * matching and the new one never does.
     *
     *
     * @since  2.0.0
     */
    public function inlineSave(): void
    {
        $this->assertInlineAuthorised();

        try {
            $payload = $this->readInlineJsonBody();
            $id = (int) ($payload['id'] ?? 0);
            $field = (string) ($payload['field'] ?? '');
            $values = $payload['values'] ?? [];

            if ($id <= 0 || !\in_array($field, self::INLINE_FIELDS, true)) {
                throw new RuntimeException(Text::_('COM_ALFA_INLINE_UNSUPPORTED_FIELD'));
            }

            $this->assertRecordUnlocked(id: $id, table: self::INLINE_TABLE);

            // What its products' catalogue data hold of it, before the rename: an unchanged name rebuilds nothing.
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $factsBefore = CatalogueFacts::linked(db: $db, table: self::INLINE_TABLE, languageKey: self::INLINE_PRIMARY_COLUMN, id: $id);

            $display = $this->saveInlineMultilingualField(
                id:            $id,
                table:         self::INLINE_TABLE,
                primaryColumn: self::INLINE_PRIMARY_COLUMN,
                field:         $field,
                values:        \is_array($values) ? $values : [],
                // Manufacturers are flat, so their slugs dedupe globally (no ::SCOPE entry).
                aliasFields:   MultilingualAliasConfig::FIELDS[self::INLINE_TABLE],
                aliasScope:    MultilingualAliasConfig::SCOPE[self::INLINE_TABLE],
            );

            $done = $factsBefore === CatalogueFacts::linked(db: $db, table: self::INLINE_TABLE, languageKey: self::INLINE_PRIMARY_COLUMN, id: $id)
                || $this->resyncLinkedItems(manufacturerId: $id);

            // The inline rename bypasses ManufacturerModel::save(), so the entity
            // signal must be emitted here too, after the aux rows were written.
            EntityChangeNotifier::changed(entity: 'manufacturer', ids: [$id]);

            $this->sendInlineJson(true, Text::_('COM_ALFA_INLINE_SAVED') . ($done ? '' : ' ' . Text::_('COM_ALFA_CATALOGUE_SYNC_FOLLOWS')), ['display' => $display]);
        } catch (Throwable $e) {
            $this->sendInlineJson(false, ErrorText::of($e));
        }
    }

    /**
     * Re-sync the search documents of every item carrying this manufacturer.
     *
     * Mirrors ManufacturerModel::resyncLinkedItems(), which is private and so
     * unreachable from here; the items are named by the model's linkedCondition().
     *
     * Never fatal: a search index is downstream of the catalogue and must not be
     * able to fail a rename.
     *
     * @param int $manufacturerId The renamed manufacturer id.
     *
     * @return bool False when the work policy left the items to the background work.
     *
     * @since  2.0.0
     */
    private function resyncLinkedItems(int $manufacturerId): bool
    {
        if ($manufacturerId <= 0) {
            return true;
        }

        try {
            // By the work policy: few enough items are rebuilt now, more are marked and left to the background work.
            return (new ProjectionManager())->syncWhere(
                condition: ManufacturerModel::linkedCondition(db: Factory::getContainer()->get('DatabaseDriver'), manufacturerIds: [$manufacturerId]),
                cause:     PricesChangedEvent::CAUSE_MANUFACTURER,
                causeId:   $manufacturerId,
                // A brand's name is in its products' search words only when the shop's search covers brand names.
                words:     SearchScope::fromConfig()->manufacturers,
            );
        } catch (Throwable $e) {
            Log::add(
                '[ManufacturerController::inlineSave] Search re-sync failed for manufacturer '
                . $manufacturerId . ': ' . ErrorText::of($e),
                Log::WARNING,
                'com_alfa',
            );

            return true;
        }
    }
}
