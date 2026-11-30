<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller\Traits;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * The Featured and Unfeatured tasks of a list whose records can be featured, as Joomla's lists of articles and contacts
 * have them: the star of a row ({@see \Alfa\Component\Alfa\Administrator\Button\FeaturedButton}) and the toolbar's two
 * actions over the selected rows post here. The list's record model writes the flag
 * ({@see \Alfa\Component\Alfa\Administrator\Model\Traits\HasFeaturedTrait::featured()}) and asks the entity's edit.state
 * permission, as publishing does.
 *
 * Used by a list controller (an AdminController) whose getModel() answers the record model.
 *
 * @since  2.3.0
 */
trait HasFeaturedTasks
{
    /**
     * Feature the selected records.
     *
     * @return void
     *
     * @since  2.3.0
     */
    public function featured(): void
    {
        $this->changeFeatured(value: 1);
    }

    /**
     * Take the selected records off the featured ones.
     *
     * @return void
     *
     * @since  2.3.0
     */
    public function unfeatured(): void
    {
        $this->changeFeatured(value: 0);
    }

    /**
     * Write the flag on the selected records and say how many: a POST with the form token. A selection of no record
     * says so; a refusal (no edit.state permission, a failed write) shows the model's reason, and nothing is written.
     *
     * @param int $value 1 to feature, 0 to take off.
     *
     * @return void
     *
     * @since  2.3.0
     */
    private function changeFeatured(int $value): void
    {
        $this->checkToken();
        $this->setRedirect(url: $this->getRedirectUrlToList());

        $ids = array_values(array_filter(
            array_map('intval', (array) $this->input->get(name: 'cid', default: [], filter: 'array')),
            static fn (int $id): bool => $id > 0,
        ));

        if ($ids === []) {
            $this->setMessage(text: Text::_('JGLOBAL_NO_ITEM_SELECTED'), type: 'warning');

            return;
        }

        $model = $this->getModel();

        if (!$model->featured(pks: $ids, value: $value)) {
            $this->setMessage(text: (string) $model->getError(), type: 'error');

            return;
        }

        $this->setMessage(text: Text::plural($this->text_prefix . ($value === 1 ? '_N_ITEMS_FEATURED' : '_N_ITEMS_UNFEATURED'), \count($ids)));
    }
}
