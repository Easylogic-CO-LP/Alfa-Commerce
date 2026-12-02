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
 * Which REST resources have a list's Batch: the ones whose administrator model declares batch commands
 * (AlfaAdminModel::hasBatch()), the model the list's Batch button runs. The webservices plugin registers
 * POST v1/alfa/<resource>/batch for these alone, and the API's one batch task runs the same model.
 *
 * @since  2.3.0
 */
final class ApiBatch
{
    /**
     * The administrator model's name of a resource whose list has a Batch ('items' gives 'Item'); null for a resource
     * without one.
     *
     * @param string $resource The resource, as its routes name it (items, categories, ...).
     *
     * @since  2.3.0
     */
    public static function modelName(string $resource): ?string
    {
        $name = ucfirst(InflectorFactory::create()->build()->singularize($resource));
        $class = 'Alfa\\Component\\Alfa\\Administrator\\Model\\' . $name . 'Model';

        return class_exists($class) && is_subclass_of($class, AlfaAdminModel::class) && $class::hasBatch() ? $name : null;
    }
}
