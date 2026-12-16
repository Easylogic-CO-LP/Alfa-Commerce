<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

defined('_JEXEC') or die;

use Alfa\Plugin\AlfaFormFields\Tel\Extension\Tel;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

// Events are auto-wired from Tel::getSubscribedEvents() (inherited empty default
// from FormFieldsPlugin via SubscriberInterface). Do NOT pass a DispatcherInterface
// to the constructor; that pattern is E_USER_DEPRECATED in Joomla 5+ and removed
// in Joomla 7. See libraries/src/Plugin/CMSPlugin.php:133.

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            function (Container $container) {
                $plugin = new Tel(
                    (array) PluginHelper::getPlugin('alfa-form-fields', 'tel'),
                );
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            },
        );
    }
};
