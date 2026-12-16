<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller\Traits;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Model\AlfaAdminModel;

/**
 * The Featured and Unfeatured tasks of a list whose records can be featured, as Joomla's lists of articles and contacts
 * have them: the star of a row ({@see \Alfa\Component\Alfa\Administrator\Button\FeaturedButton}) and the toolbar's two
 * actions over the selected rows post here. The list's record model writes the flag
 * ({@see \Alfa\Component\Alfa\Administrator\Model\Traits\HasFeaturedTrait::featured()}) and asks the entity's edit.state
 * permission, as publishing does.
 *
 * Used beside {@see AnswersListTasks} by a list controller (an AdminController) whose getModel() answers the record
 * model.
 *
 * @since  3.0.0
 */
trait HasFeaturedTasks
{
    /**
     * Feature the selected records.
     *
     *
     * @since  3.0.0
     */
    public function featured(): void
    {
        $this->changeFeatured(value: 1);
    }

    /**
     * Take the selected records off the featured ones.
     *
     *
     * @since  3.0.0
     */
    public function unfeatured(): void
    {
        $this->changeFeatured(value: 0);
    }

    /**
     * Write the flag on the selected records and answer as the list's other tasks do: the number is of the records that
     * took it, and a refusal (no edit.state permission) or a failed write says why.
     *
     * @param int $value 1 to feature, 0 to take off.
     *
     * @since  3.0.0
     */
    private function changeFeatured(int $value): void
    {
        $this->answerTask(
            run: static fn (AlfaAdminModel $model, array $ids): bool => method_exists($model, 'featured') && $model->featured(pks: $ids, value: $value),
            done: static fn (AlfaAdminModel $model, array $ids): array => array_keys($model->listValues(ids: $ids, column: 'featured'), $value, true),
            counted: $this->text_prefix . ($value === 1 ? '_N_ITEMS_FEATURED' : '_N_ITEMS_UNFEATURED'),
        );
    }
}
