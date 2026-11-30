<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

\defined('_JEXEC') or die;

use Alfa\Plugin\EditorsXtd\Alfaitems\Extension\Alfaitems;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    /**
     * Registers the plugin with the DI container: its parameters and the application, whose user the button is
     * offered to.
     *
     * @param Container $container The DI container.
     *
     * @since  2.3.0
     */
    public function register(Container $container): void
    {
        $container->set(
            key: PluginInterface::class,
            value: static function (Container $container): PluginInterface {
                $plugin = new Alfaitems(config: (array) PluginHelper::getPlugin(type: 'editors-xtd', plugin: 'alfaitems'));
                $plugin->setApplication(application: Factory::getApplication());

                return $plugin;
            },
        );
    }
};
