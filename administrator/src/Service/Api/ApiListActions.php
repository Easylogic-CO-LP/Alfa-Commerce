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
 * Which of a list's buttons a REST resource offers, read from the record model those buttons run: the Batch (the model
 * declares batch commands, AlfaAdminModel::hasBatch()), the Check-in (its records carry an edit lock, hasCheckin()) and
 * the Change status (the states its buttons set, listStates(), and Feature and Unfeature where the model features
 * records, HasFeaturedTrait). The webservices plugin registers POST v1/alfa/<resource>/batch, /checkin, /state and
 * /featured for these alone, and the API's tasks run the same model (RunsListBatch, RunsListCheckin, RunsListStatus).
 *
 * @since  2.3.0
 */
final class ApiListActions
{
    /**
     * The record model of a resource's routes, as Joomla's API application finds it (ApiMVCFactory): the API's model of
     * the resource's name in the singular, else the administrator's ('shipmentmethods' gives the API's
     * ShipmentmethodModel, a ShipmentModel); null when it is none of Alfa's record models.
     *
     * @param string $resource The controller's name, as its routes name it (items, shipmentmethods, series, ...).
     *
     * @return class-string<AlfaAdminModel>|null
     *
     * @since  2.3.0
     */
    public static function modelClass(string $resource): ?string
    {
        $name = self::modelName(resource: $resource);

        foreach (['Api', 'Administrator'] as $client) {
            $class = 'Alfa\\Component\\Alfa\\' . $client . '\\Model\\' . $name . 'Model';

            if (class_exists($class)) {
                return is_subclass_of($class, AlfaAdminModel::class) ? $class : null;
            }
        }

        return null;
    }

    /**
     * The model's name a resource's controller makes it by: the resource's name in the singular ('items' gives 'Item',
     * 'series' 'Series').
     *
     * @param string $resource The controller's name.
     *
     * @since  2.3.0
     */
    public static function modelName(string $resource): string
    {
        return ucfirst(InflectorFactory::create()->build()->singularize($resource));
    }

    /**
     * Whether a resource's list has a Batch.
     *
     * @param string $resource The controller's name.
     *
     * @since  2.3.0
     */
    public static function batches(string $resource): bool
    {
        $class = self::modelClass(resource: $resource);

        return $class !== null && $class::hasBatch();
    }

    /**
     * Whether a resource's list has a Check-in.
     *
     * @param string $resource The controller's name.
     *
     * @since  2.3.0
     */
    public static function checksIn(string $resource): bool
    {
        $class = self::modelClass(resource: $resource);

        return $class !== null && $class::hasCheckin();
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
