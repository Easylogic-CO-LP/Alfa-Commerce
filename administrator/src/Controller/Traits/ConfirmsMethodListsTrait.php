<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller\Traits;

use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Model\KeepsProductMethodLists;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The back office's lists of shipping and payment methods: the operator's confirmation of a delete that products' own
 * lists still name, or of a change of state that would leave products with no published method on their lists, as the
 * button printed with the model's message posts it (KeepsProductMethodLists). The model judges with it, and judges the
 * lists again.
 *
 * @since  2.3.0
 */
trait ConfirmsMethodListsTrait
{
    /**
     * The model, told whether the request confirms: the form's confirm=1.
     *
     * @param object $model The list's model.
     *
     * @since  2.3.0
     */
    private function confirmedFromRequest(object $model): object
    {
        if ($model instanceof KeepsProductMethodLists && method_exists($model, 'setState')) {
            $confirmed = RequestScalar::int($this->input->post, 'confirm') === 1;
            $model->setState('delete.confirmed', $confirmed);
            $model->setState('unpublish.confirmed', $confirmed);
        }

        return $model;
    }
}
