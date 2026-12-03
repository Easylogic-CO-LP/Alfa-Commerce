<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\View;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Api\Model\AnswersItem;
use Joomla\CMS\MVC\View\JsonApiView;
use LogicException;

/**
 * The view of a resource whose model answers one record for the REST API ({@see AnswersItem::getApiItem()}): a read
 * answers that, not the record as the administrator's model loads it, and the model's getItem() stays the
 * administrator's, for every method that reads it.
 *
 * @since  2.3.0
 */
abstract class ApiItemView extends JsonApiView
{
    /**
     * One record: the given one, or the model's REST answer for the record in its state.
     *
     * @param object|null $item The record, when the caller has it.
     *
     * @return string
     *
     * @throws LogicException When the view's model has no REST answer of its own.
     *
     * @since  2.3.0
     */
    public function displayItem($item = null)
    {
        if ($item === null) {
            $model = $this->getModel();

            if (!$model instanceof AnswersItem) {
                throw new LogicException(static::class . ' answers a record through getApiItem(); its model has none.');
            }

            $item = $this->prepareItem($model->getApiItem());
        }

        return parent::displayItem($item);
    }
}
