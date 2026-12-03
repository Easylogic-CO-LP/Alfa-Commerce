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
 * Which REST resources have a list's Change status, and what it offers: the states the list's buttons set, declared by
 * the record model they run (AlfaAdminModel::listStates()), and Feature and Unfeature where the model features records
 * (HasFeaturedTrait). The webservices plugin registers POST v1/alfa/<resource>/state and POST v1/alfa/<resource>/featured
 * for these alone, and the API's tasks run the same model ({@see \Alfa\Component\Alfa\Api\Controller\RunsListStatus}).
 *
 * @since  2.3.0
 */
final class ApiListStatus
{
    /**
     * The record model the REST controller of a resource runs, as Joomla's API factory finds it: the API's model of the
     * resource's name in the singular, else the administrator's ('shipmentmethods' gives the API's ShipmentmethodModel,
     * a ShipmentModel); null when it is none of Alfa's record models.
     *
     * @param string $resource The controller's name, as its routes name it (items, shipmentmethods, series, ...).
     *
     * @return class-string<AlfaAdminModel>|null
     *
     * @since  2.3.0
     */
    public static function modelClass(string $resource): ?string
    {
        $name = ucfirst(InflectorFactory::create()->build()->singularize($resource));

        foreach (['Api', 'Administrator'] as $client) {
            $class = 'Alfa\\Component\\Alfa\\' . $client . '\\Model\\' . $name . 'Model';

            if (class_exists($class)) {
                return is_subclass_of($class, AlfaAdminModel::class) ? $class : null;
            }
        }

        return null;
    }

    /**
     * The states a resource's list sets with its Change status; none for a resource whose list has none.
     *
     * @param string $resource The controller's name.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    public static function states(string $resource): array
    {
        $class = self::modelClass(resource: $resource);

        return $class === null ? [] : $class::listStates();
    }

    /**
     * Whether a resource's list has Feature and Unfeature: its model features records.
     *
     * @param string $resource The controller's name.
     *
     * @since  2.3.0
     */
    public static function features(string $resource): bool
    {
        $class = self::modelClass(resource: $resource);

        return $class !== null && method_exists($class, 'featured');
    }
}
