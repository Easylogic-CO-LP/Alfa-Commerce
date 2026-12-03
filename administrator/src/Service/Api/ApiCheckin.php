<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Api;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Model\AlfaAdminModel;
use Doctrine\Inflector\InflectorFactory;

/**
 * Which REST resources have a list's Check-in: the ones whose model's records carry an edit lock
 * (AlfaAdminModel::hasCheckin()). The webservices plugin registers POST v1/alfa/<resource>/checkin for these alone, and
 * the API's one check-in task releases the locks through the same model's checkin(), the one the list's Check-in button
 * runs.
 *
 * @since  2.3.0
 */
final class ApiCheckin
{
    /**
     * The model's name of a resource whose list has a Check-in ('items' gives 'Item', 'paymentmethods' 'Paymentmethod');
     * null for a resource without one. The model is the one the resource's routes make: the API's own model of that
     * name, else the administrator's, as Joomla's API application finds it (ApiMVCFactory).
     *
     * @param string $resource The resource, as its routes name it (items, categories, ...).
     *
     * @since  2.3.0
     */
    public static function modelName(string $resource): ?string
    {
        $name = ucfirst(InflectorFactory::create()->build()->singularize($resource));

        foreach (['Api', 'Administrator'] as $side) {
            $class = 'Alfa\\Component\\Alfa\\' . $side . '\\Model\\' . $name . 'Model';

            if (class_exists($class)) {
                return is_subclass_of($class, AlfaAdminModel::class) && $class::hasCheckin() ? $name : null;
            }
        }

        return null;
    }
}
