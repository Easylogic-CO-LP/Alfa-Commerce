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
 * Models by their class: ours, and those of Joomla's own components.
 *
 * Joomla hands a model back typed as any component's model could be: ModelInterface from the MVC factory,
 * BaseDatabaseModel from a controller's or a view's getModel(). Where our code knows which model it asks for, it names
 * the class here and gets that class back, checked: a lookup that finds no such model, or finds another class, is an
 * error that says what came instead, never a method called on a model that does not have it.
 *
 * @since  2.3.0
 */
final class Models
{
    /**
     * Create a model through an MVC factory.
     *
     * The component, the factory's name and its prefix are read off the class: ItemsModel::class of our Site namespace
     * is createModel('Items', 'Site') of com_alfa; ManageModel::class of Joomla\Component\Installer\Administrator is
     * createModel('Manage', 'Administrator') of com_installer.
     *
     * @template T of BaseDatabaseModel
     *
     * @param class-string<T> $class The model, e.g. ItemsModel::class.
     * @param array<string, mixed> $config Its configuration, e.g. ['ignore_request' => true].
     * @param MVCFactoryInterface|null $factory The factory of the code asking (a controller's, a service's); null for
     *                                          the factory of the model's component.
     *
     * @return T
     *
     * @throws InvalidArgumentException When the class is not a model of com_alfa or of a Joomla component.
     * @throws UnexpectedValueException When the factory gives no model of that class.
     *
     * @since  2.3.0
     */
    public static function create(string $class, array $config = [], ?MVCFactoryInterface $factory = null): BaseDatabaseModel
    {
        if (preg_match('/^Alfa\\\\Component\\\\Alfa\\\\(Administrator|Site|Api)\\\\Model\\\\(\w+)Model$/', $class, $parts)) {
            [, $prefix, $name] = $parts;
            $component = 'com_alfa';
        } elseif (preg_match('/^Joomla\\\\Component\\\\(\w+)\\\\(Administrator|Site|Api)\\\\Model\\\\(\w+)Model$/', $class, $parts)) {
            [, $component, $prefix, $name] = $parts;
            $component = 'com_' . strtolower($component);
        } else {
            throw new InvalidArgumentException($class . ' is not a model of com_alfa or of a Joomla component.');
        }

        return self::of(($factory ?? self::factory($component))->createModel($name, $prefix, $config), $class);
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
     * The MVC factory of a component, com_alfa's when none is named; for code outside the component's own controllers
     * and services (modules, plugins, helpers).
     *
     * @param string $component The component, e.g. com_content.
     *
     * @throws UnexpectedValueException When the booted component has no MVC factory (com_alfa's always has).
     *
     * @since  2.3.0
     */
    public static function factory(string $component = 'com_alfa'): MVCFactoryInterface
    {
        $booted = Factory::getApplication()->bootComponent($component);

        if (!$booted instanceof MVCFactoryServiceInterface) {
            throw new UnexpectedValueException($component . ' booted as ' . get_debug_type($booted) . ', which has no MVC factory.');
        }

        return $booted->getMVCFactory();
    }
}
