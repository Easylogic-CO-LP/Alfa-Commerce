<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use UnexpectedValueException;

/**
 * Our own models, by their class.
 *
 * Joomla hands a model back typed as any component's model could be: ModelInterface from the MVC factory,
 * BaseDatabaseModel from a controller's or a view's getModel(). Where our code knows which of our models it asks for, it
 * names the class here and gets that class back, checked: a lookup that finds no such model, or finds another class, is
 * an error that says what came instead, never a method called on a model that does not have it.
 *
 * @since  2.3.0
 */
final class Models
{
    /**
     * Create one of our models through an MVC factory.
     *
     * The factory's name and prefix are read off the class: ItemsModel::class of the Site namespace is
     * createModel('Items', 'Site').
     *
     * @template T of BaseDatabaseModel
     *
     * @param class-string<T> $class The model, e.g. ItemsModel::class.
     * @param array<string, mixed> $config Its configuration, e.g. ['ignore_request' => true].
     * @param MVCFactoryInterface|null $factory The factory of the code asking (a controller's, a service's); null for
     *                                          the factory of com_alfa.
     *
     * @return T
     *
     * @throws InvalidArgumentException When the class is not one of our models.
     * @throws UnexpectedValueException When the factory gives no model of that class.
     *
     * @since  2.3.0
     */
    public static function create(string $class, array $config = [], ?MVCFactoryInterface $factory = null): BaseDatabaseModel
    {
        if (!preg_match('/^Alfa\\\\Component\\\\Alfa\\\\(Administrator|Site|Api)\\\\Model\\\\(\w+)Model$/', $class, $parts)) {
            throw new InvalidArgumentException($class . ' is not a model of com_alfa.');
        }

        return self::of(($factory ?? self::factory())->createModel($parts[2], $parts[1], $config), $class);
    }

    /**
     * A model Joomla handed back (a controller's getModel(), a view's), as the class our code asked for.
     *
     * @template T of BaseDatabaseModel
     *
     * @param mixed $model What the lookup returned (false when it found nothing).
     * @param class-string<T> $class The model it must be, e.g. OrderModel::class.
     *
     * @return T
     *
     * @throws UnexpectedValueException When it is not one.
     *
     * @since  2.3.0
     */
    public static function of(mixed $model, string $class): BaseDatabaseModel
    {
        if ($model instanceof $class) {
            return $model;
        }

        throw new UnexpectedValueException(\sprintf('The model %s was asked for; %s came.', $class, get_debug_type($model)));
    }

    /**
     * The MVC factory of com_alfa, for code outside the component's own controllers and services (modules, plugins,
     * helpers).
     *
     * @throws UnexpectedValueException When the booted component has no MVC factory (com_alfa's always has).
     *
     * @since  2.3.0
     */
    public static function factory(): MVCFactoryInterface
    {
        $component = Factory::getApplication()->bootComponent('com_alfa');

        if (!$component instanceof MVCFactoryServiceInterface) {
            throw new UnexpectedValueException('com_alfa booted as ' . get_debug_type($component) . ', which has no MVC factory.');
        }

        return $component->getMVCFactory();
    }
}
