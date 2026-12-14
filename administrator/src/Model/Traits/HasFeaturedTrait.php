<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Model\Traits;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogueRevision;
use Alfa\Component\Alfa\Administrator\Service\RecordChange;
use Joomla\CMS\Language\Text;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * Feature records, or take them off the featured ones: the featured column of the entity's table, written for the star
 * of its list and the list's Featured and Unfeatured actions
 * ({@see \Alfa\Component\Alfa\Administrator\Controller\Traits\HasFeaturedTasks}). The edit form writes the same column
 * through its own field.
 *
 * Featuring is a change of state: it asks the entity's edit.state permission, as publishing does (canEditState()). The
 * records not at the value yet are read and written in one transaction, which the model's own work of the change shares
 * ({@see self::featuredChanged()}); a record already at the value is not written again. A change moves the catalogue
 * revision after its commit ({@see CatalogueRevision}), as a save through the model does.
 *
 * Used by a record model of the component (an AlfaAdminModel) whose table has the featured column.
 *
 * @since  3.0.0
 */
trait HasFeaturedTrait
{
    /**
     * Feature the records, or take them off the featured ones.
     *
     * @param int[] $pks The records.
     * @param int $value 1 featured, 0 not featured.
     *
     * @return bool True when the records hold the value; false with the reason as the model's error, nothing written.
     *
     * @since  3.0.0
     */
    public function featured(array $pks, int $value): bool
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $pks), static fn (int $id): bool => $id > 0)));
        $value = $value === 1 ? 1 : 0;

        if ($ids === []) {
            $this->setError(Text::_('JGLOBAL_NO_ITEM_SELECTED'));

            return false;
        }

        if (!$this->canEditState((object) [])) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'));

            return false;
        }

        $db = $this->alfaDriver();
        $table = $db->quoteName($this->getTable()->getTableName());
        $db->transactionStart(asSavepoint: true);

        try {
            $changing = array_map('intval', $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('id'))
                    ->from($table)
                    ->whereIn($db->quoteName('id'), $ids)
                    ->where($db->quoteName('featured') . ' <> :value')
                    ->bind(':value', $value, ParameterType::INTEGER),
            )->loadColumn() ?: []);

            if ($changing !== []) {
                $db->setQuery(
                    $db->getQuery(true)
                        ->update($table)
                        ->set($db->quoteName('featured') . ' = :value')
                        ->whereIn($db->quoteName('id'), $changing)
                        ->bind(':value', $value, ParameterType::INTEGER),
                )->execute();

                $this->featuredChanged(ids: $changing);

                // The storefront's lists read the flag (a featured-only list, its filters' counts): their stored
                // figures are current no more once this commits.
                CatalogueRevision::changedFor(entity: $this->alfaEntity, db: $db);
                RecordChange::tell(entity: $this->alfaEntity, ids: $changing, db: $db);
            }

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);
            $this->setError(ErrorText::of($e));

            return false;
        }

        $this->cleanCache();

        return true;
    }

    /**
     * The model's own work of a change of the flag, in the transaction that writes it: nothing unless the model says.
     *
     * @param int[] $ids The records whose flag changed.
     *
     * @return void
     *
     * @since  3.0.0
     */
    protected function featuredChanged(array $ids): void
    {
    }
}
