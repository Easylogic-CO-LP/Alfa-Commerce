<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Plugin;

use Closure;
use Exception;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Extension\DummyPlugin;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Event\DispatcherInterface;
use Joomla\Event\EventInterface;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;

\defined('_JEXEC') or die;

/**
 * Every Joomla detail of Alfa's plugin integration, in one place: PluginHelper, the
 * application's bootPlugin() and its extension container, the shared dispatcher and its listener registry, the
 * view-level plugin lists. Built on Joomla's documented public APIs only; no second dispatcher, no reflection, no
 * private state of Joomla's. A Joomla upgrade is meant to change this class only.
 *
 * @internal Used by AlfaPluginHelper only; business code asks the helper.
 *
 * @since  2.2.0
 */
final class JoomlaPluginLayer
{
    /**
     * @var array<string, object[]> The plugins a named person's view levels admit, per group and view-level signature.
     * @since  2.2.0
     */
    private array $admitted = [];

    /**
     * The request's application, or null in a process that has none (a bare harness).
     *
     * @since  2.2.0
     */
    public function application(): ?CMSApplicationInterface
    {
        try {
            return Factory::getApplication();
        } catch (Exception) {
            return null;
        }
    }

    /**
     * The shared dispatcher: the application's, read per call and never created; with no application, the container's.
     *
     * @since  2.2.0
     */
    public function dispatcher(): DispatcherInterface
    {
        $app = $this->application();

        return $app !== null ? $app->getDispatcher() : Factory::getContainer()->get(DispatcherInterface::class);
    }

    /**
     * The enabled plugins of a group in Joomla's order (ordering), as the request's view levels see them.
     *
     * @param string $group The plugin group.
     *
     * @return string[] Their elements.
     *
     * @since  2.2.0
     */
    public function enabledElements(string $group): array
    {
        $rows = PluginHelper::getPlugin($group);

        return array_values(array_map(static fn (object $row): string => (string) $row->name, \is_array($rows) ? $rows : []));
    }

    /**
     * Whether the plugin is enabled for this request: PluginHelper::isEnabled(), the list a plugin's provider reads its
     * configuration from.
     *
     * @param PluginId $id The plugin.
     *
     * @since  2.2.0
     */
    public function isEnabled(PluginId $id): bool
    {
        return PluginHelper::isEnabled($id->group, $id->element);
    }

    /**
     * The configuration Joomla lists for the plugin in this request (PluginHelper::getPlugin()'s params), or null when
     * Joomla does not list it.
     *
     * @param PluginId $id The plugin.
     *
     * @since  2.2.0
     */
    public function params(PluginId $id): ?Registry
    {
        $row = PluginHelper::isEnabled($id->group, $id->element) ? PluginHelper::getPlugin($id->group, $id->element) : null;

        return \is_object($row) ? new Registry($row->params ?? '') : null;
    }

    /**
     * Where a plugin layout is read from: the active template's override first, else the plugin's tmpl folder
     * (PluginHelper::getLayoutPath()).
     *
     * @param PluginId $id The plugin.
     * @param string $layout The layout name.
     *
     * @since  2.2.0
     */
    public function layoutPath(PluginId $id, string $layout): string
    {
        return PluginHelper::getLayoutPath($id->group, $id->element, $layout);
    }

    /**
     * The plugin's extension row, whatever the request's view levels: null when none exists, else whether it is
     * enabled.
     *
     * @param PluginId $id The plugin.
     *
     * @since  2.2.0
     */
    public function rowEnabled(PluginId $id): ?bool
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $group = $id->group;
        $element = $id->element;
        $enabled = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('enabled'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = :folder')
                ->where($db->quoteName('element') . ' = :element')
                ->bind(':folder', $group)
                ->bind(':element', $element),
            0,
            1,
        )->loadResult();

        return $enabled === null ? null : (int) $enabled === 1;
    }

    /**
     * The params of the plugin's enabled extension row, whatever the request's view levels: null when no enabled row
     * exists (the customer boot of an operator placement).
     *
     * @param PluginId $id The plugin.
     *
     * @since  2.2.1
     */
    public function rowParams(PluginId $id): ?string
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $group = $id->group;
        $element = $id->element;
        $params = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = :folder')
                ->where($db->quoteName('element') . ' = :element')
                ->where($db->quoteName('enabled') . ' = 1')
                ->bind(':folder', $group)
                ->bind(':element', $element),
            0,
            1,
        )->loadResult();

        return $params === null ? null : (string) $params;
    }

    /**
     * The plugin's name as Extensions: Plugins shows it: its extension row's name, translated through the plugin's own
     * .sys.ini; null when no row exists (the plugin is not installed). Read beside rowEnabled(), whatever the request's
     * view levels.
     *
     * @param PluginId $id The plugin.
     *
     * @since  2.2.0
     */
    public function rowName(PluginId $id): ?string
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $group = $id->group;
        $element = $id->element;
        $name = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('name'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = :folder')
                ->where($db->quoteName('element') . ' = :element')
                ->bind(':folder', $group)
                ->bind(':element', $element),
            0,
            1,
        )->loadResult();

        if ($name === null) {
            return null;
        }

        $extension = 'plg_' . $group . '_' . $element;
        $language = Factory::getApplication()->getLanguage();
        $language->load($extension . '.sys', JPATH_ADMINISTRATOR) || $language->load($extension . '.sys', JPATH_PLUGINS . '/' . $group . '/' . $element);

        return Text::_((string) $name);
    }

    /**
     * Import one plugin onto the shared dispatcher: PluginHelper::importPlugin(), idempotent through Joomla's own
     * import cache (one registration per dispatcher, group and element).
     *
     * @param PluginId $id The plugin.
     *
     * @since  2.2.0
     */
    public function import(PluginId $id): void
    {
        PluginHelper::importPlugin($id->group, $id->element);
    }

    /**
     * The instance Joomla holds for the plugin (the application's bootPlugin(), its extension container; the one
     * instance per element and group that an import registers). A missing plugin comes back as Joomla's DummyPlugin.
     *
     * @param CMSApplicationInterface $app The application.
     * @param PluginId $id The plugin.
     *
     * @since  2.2.0
     */
    public function boot(CMSApplicationInterface $app, PluginId $id): PluginInterface
    {
        return $app->bootPlugin($id->element, $id->group);
    }

    /**
     * Boot an installed plugin Joomla does not list for this request: Joomla's bootPlugin(), then the name and group,
     * and the params when given, that Joomla gives a plugin it lists and the provider of one it does not list leaves out
     * (its provider builds it from PluginHelper::getPlugin(), which knows the plugins enabled for the request's user
     * only; CMSPlugin keeps the name and group protected and has no setter, so they are set from the plugin's own
     * scope). Only what is empty is filled. A plugin that asks Joomla to load its language when it is built
     * (CMSPlugin's autoloadLanguage) found no name to load it by; once its name and group are filled, its language is
     * loaded, Joomla's own step (CMSPlugin::loadLanguage(): the administrator's language folder, then the plugin's own),
     * so its texts and the labels it gives are translated. The helper asks this only for its maintenance boot, under
     * the maintenance lock (Clear Data of a disabled plugin), for its customer boot inside an operator placement and
     * for a background job the task runner runs (bootForWork()).
     *
     * @param CMSApplicationInterface $app The application.
     * @param PluginId $id The plugin.
     * @param string|null $params Its row's params, or null to leave its params as its provider made them.
     *
     * @since  2.2.0
     */
    public function bootFromRow(CMSApplicationInterface $app, PluginId $id, ?string $params): PluginInterface
    {
        $plugin = $app->bootPlugin($id->element, $id->group);

        if ($plugin instanceof CMSPlugin) {
            // Answers whether the plugin's language is owed: it asks for it when built, and it had no name then. Run in
            // the plugin's own scope, which keeps its name, group and language switch protected.
            $owesLanguage = Closure::bind(function (string $element, string $folder, ?string $params): bool {
                $named = false;

                if ((string) $this->_name === '') {
                    $this->_name = $element;
                    $named = true;
                }

                if ((string) $this->_type === '') {
                    $this->_type = $folder;
                    $named = true;
                }

                if ($params !== null && !$this->params instanceof Registry) {
                    $this->params = new Registry($params === '' ? '{}' : $params);
                }

                return $named && $this->autoloadLanguage;
            }, $plugin, CMSPlugin::class);

            if ($owesLanguage($id->element, $id->group, $params)) {
                $plugin->loadLanguage();
            }
        }

        return $plugin;
    }

    /**
     * The group and element a booted plugin carries (CMSPlugin keeps them protected, as its _type and _name, and has no
     * getter, so they are read from the plugin's own scope); null for any other plugin, or one that carries none.
     *
     * @param PluginInterface $plugin The plugin.
     *
     * @return array{0: string, 1: string}|null The group and the element.
     *
     * @since  2.3.0
     */
    public function identity(PluginInterface $plugin): ?array
    {
        if (!$plugin instanceof CMSPlugin) {
            return null;
        }

        [$group, $element] = Closure::bind(function (): array {
            return [(string) $this->_type, (string) $this->_name];
        }, $plugin, CMSPlugin::class)();

        return $group === '' || $element === '' ? null : [$group, $element];
    }

    /**
     * Whether Joomla answered a missing plugin's boot with its placeholder.
     *
     * @param PluginInterface $plugin What bootPlugin() returned.
     *
     * @since  2.2.0
     */
    public function isPlaceholder(PluginInterface $plugin): bool
    {
        return $plugin instanceof DummyPlugin;
    }

    /**
     * The events a booted plugin puts on the shared dispatcher when imported, for the one-path check of a targeted
     * event: a subscriber's map; for any other plugin, the given names it has as public methods (Joomla registers every
     * public on* method of a plugin that is not a subscriber).
     *
     * @param PluginInterface $plugin The booted plugin.
     * @param string[] $names The names to check against.
     *
     * @return string[]
     *
     * @since  2.2.0
     */
    public function sharedNames(PluginInterface $plugin, array $names): array
    {
        if ($plugin instanceof SubscriberInterface) {
            return array_values(array_intersect($names, array_keys($plugin::getSubscribedEvents())));
        }

        return array_values(array_filter($names, static fn (string $name): bool => is_callable([$plugin, $name])));
    }

    /**
     * The plugins of a group a NAMED person's view levels admit: Joomla's own filter
     * (enabled, a plugin, state 0 or 1, access in that person's view levels, by ordering), for that person rather than
     * the request's identity, so a cart operated by staff is priced by the customer's plugins.
     *
     * @param User $customer The person whose context decides participation.
     * @param string $group The plugin group.
     *
     * @return string[] Their elements, in Joomla's order.
     *
     * @since  2.2.0
     */
    public function admittedElements(User $customer, string $group): array
    {
        $levels = array_values(array_map('intval', $customer->getAuthorisedViewLevels()));

        // A person with no view level sees nothing, which is not the same as no filter at all.
        if ($levels === []) {
            return [];
        }

        $key = $group . '|' . implode(',', $levels);

        if (!isset($this->admitted[$key])) {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $this->admitted[$key] = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('element'))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('enabled') . ' = 1')
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('state') . ' IN (0, 1)')
                    ->where($db->quoteName('folder') . ' = :folder')
                    ->whereIn($db->quoteName('access'), $levels, ParameterType::INTEGER)
                    ->order($db->quoteName('ordering'))
                    ->bind(':folder', $group),
            )->loadColumn() ?: [];
        }

        return array_values(array_map('strval', $this->admitted[$key]));
    }

    /**
     * Forget the admitted lists read in this process (test harnesses that enable or disable plugins in one process).
     *
     * @since  2.2.0
     */
    public function forgetAdmitted(): void
    {
        $this->admitted = [];
    }

    /**
     * The event's listeners on the shared dispatcher, in the order its dispatch() calls them (getListeners(), sorted by
     * priority).
     *
     * @param string $eventName The event.
     *
     * @return callable[]
     *
     * @since  2.2.0
     */
    public function listeners(string $eventName): array
    {
        return array_values($this->dispatcher()->getListeners($eventName));
    }

    /**
     * How many listeners the event has on the shared dispatcher.
     *
     * @param string $eventName The event.
     *
     * @since  2.2.0
     */
    public function countListeners(string $eventName): int
    {
        return (int) $this->dispatcher()->countListeners($eventName);
    }

    /**
     * Joomla's dispatch() of the event on the shared dispatcher, unchanged.
     *
     * @param EventInterface $event The event.
     *
     * @since  2.2.0
     */
    public function dispatch(EventInterface $event): EventInterface
    {
        return $this->dispatcher()->dispatch($event->getName(), $event);
    }

    /**
     * Add a listener to the shared dispatcher.
     *
     * @param string $eventName The event.
     * @param callable $listener The listener.
     * @param int $priority Joomla's priority (higher runs first).
     *
     * @since  2.2.0
     */
    public function addListener(string $eventName, callable $listener, int $priority): void
    {
        $this->dispatcher()->addListener($eventName, $listener, $priority);
    }

    /**
     * Remove a listener from the shared dispatcher.
     *
     * @param string $eventName The event.
     * @param callable $listener The listener.
     *
     * @since  2.2.0
     */
    public function removeListener(string $eventName, callable $listener): void
    {
        $this->dispatcher()->removeListener($eventName, $listener);
    }
}
