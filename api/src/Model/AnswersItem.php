<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Model;

\defined('_JEXEC') or die;

/**
 * A REST model whose answer is more than the administrator's record: the record as its form loads it (getItem(), the
 * administrator model's own, which every method of the model reads, its save among them) with what the API adds or
 * reshapes for the wire (a translated name, the translations asked for, money as amounts). The resource's view answers
 * a read with getApiItem() ({@see \Alfa\Component\Alfa\Api\View\ShowsApiItem}); nothing else reads it.
 *
 * @since  2.3.0
 */
interface AnswersItem
{
    /**
     * The record as the REST API answers it.
     *
     * @param int|null $pk The record; the model state's when null.
     *
     * @return object|false The record, or false when there is none.
     *
     * @since  2.3.0
     */
    public function getApiItem($pk = null);
}
