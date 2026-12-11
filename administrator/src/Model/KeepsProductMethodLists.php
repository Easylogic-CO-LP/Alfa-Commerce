<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Model;

use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * A model of a kind of method the products' and variants' own lists name (ShipmentModel, PaymentModel, through
 * Traits\HasProductMethodListsTrait): its controllers tell it whether the request confirms a change of state or a
 * delete those lists are warned of (the states unpublish.confirmed and delete.confirmed), and read what its last save
 * left.
 *
 * @since  2.3.0
 */
interface KeepsProductMethodLists
{
    /**
     * The kind of method the model keeps.
     *
     * @since  2.3.0
     */
    public function methodKind(): MethodKind;

    /**
     * How many products the last save of this model left with no published method on their lists.
     *
     * @since  2.3.0
     */
    public function leftWithoutPublished(): int;
}
