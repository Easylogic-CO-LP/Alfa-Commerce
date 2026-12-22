<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Plugin;

use Alfa\Component\Alfa\Administrator\Extension\AlfaComponent;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
use Alfa\Component\Alfa\Administrator\Service\Cart\OperatorCheckout;
use Alfa\Component\Alfa\Administrator\Service\Maintenance\MaintenanceState;
use Closure;
use InvalidArgumentException;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\EventInterface;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;
use LogicException;
use ReflectionMethod;
use Throwable;

\defined('_JEXEC') or die;

/**
 * The single boundary between Alfa Commerce and Joomla's plugin system. Two explicit modes, broadcast and targeted,
 * with a propagating and an isolating method in each; no method changes behaviour on an optional argument.
 *
 * Broadcast: Alfa raises its public events on the application's shared dispatcher, so every enabled plugin that
 * Joomla or Alfa has loaded and that registered a listener for the event receives it, whatever its group. Before-phase
 * events use Joomla's dispatch() unchanged (a listener's exception aborts the operation and reaches the caller).
 * After-phase and display events use Alfa's isolated execution policy over Joomla's shared listener registry: the same
 * dispatcher's listeners, read through its public getListeners() in Joomla's priority order, each called with the same
 * event object, each listener's Throwable caught on its own, logged with the event and the listener's name, and the next
 * listener run; stopPropagation() stops the rest, as in Joomla; an exception alone never does, except one that ended the
 * caller's database transaction, which reaches the caller.
 *
 * Targeted: one selected plugin, booted through Joomla's own lifecycle, its handler the public method of its class
 * that has the event's name (onClearData handles onClearData), called on that instance with the event; never the
 * shared dispatcher, no declaration, no reflection. A plugin whose class has no such method takes no part. A plugin
 * that is missing, disabled or cannot be booted is PluginUnavailable, each caller mapping it to its own contract; there
 * is no fallback to another plugin. A plugin that takes targeted events is a SubscriberInterface plugin that leaves
 * them out of getSubscribedEvents(): Joomla registers every public on* method of any other plugin on the shared
 * dispatcher, so its handler would hear a broadcast of the same name too, logged as an ERROR when the event is
 * addressed to it.
 *
 * Targeted, for a named customer: the commercial plugins of a cart are the ones its customer's view levels admit
 * (admitted()), whoever operates it. A member of staff placing an order for a customer may not hold a plugin's Access
 * level, and Joomla does not load the plugin for them. Inside an operator placement only ({@see CartSubject::operator()},
 * its actor holding {@see OperatorCheckout::PERMISSION}), such a plugin, when it is admitted for that customer, is
 * booted for the customer: its name, group and params from its own row ({@see self::bootForCustomer()}), through the
 * selection methods that are given the cart's subject (participantsFor(), dispatchToEachFor(),
 * dispatchToEachIsolatedFor()). On that path a plugin's Access no longer filters staff; the plugin runs in the staff
 * member's request and reads the customer from the event, never from the application's identity: onCartTotals carries
 * the cart (CartTotalsEvent::getCart()->customer()), onOrderPlaceValidate its context's customerId; onCartItemDisplay
 * carries no customer, so what a plugin shows on a cart line must not depend on who is looking. A plugin booted this
 * way is never registered on the shared dispatcher, so it hears none of the broadcasts of the staff member's request
 * (onAlfaOrderPlaced among them), while one whose Access the staff member holds is imported for them and hears them.
 * Anywhere else such a plugin stays NOT_LOADED, and the callers refuse naming it.
 *
 * @since  2.2.0
 */
final class AlfaPluginHelper
{
    private const LOG = 'com_alfa.plugins';

    /**
     * The base class each family's plugins must extend (bootSingle()'s family check); any other group: a plugin.
     *
     * @since  2.2.0
     */
    private const FAMILIES = [
        'alfa-payments' => PaymentsPlugin::class,
        'alfa-shipments' => ShipmentsPlugin::class,
        'alfa-item-fields' => ItemFieldsPlugin::class,
        'alfa-form-fields' => FormFieldsPlugin::class,
        'alfa-search' => SearchEnginePlugin::class,
    ];

    /**
     * The operations invoke() may call: public methods declared on a family's base class.
     *
     * @since  2.2.0
     */
    private const OPERATIONS = [
        PaymentsPlugin::class => ['unbookedProviderRefunds', 'supportsOperatorPlacement', 'supportsPayAgain', 'renewalsAllowed'],
        FormFieldsPlugin::class => ['prepareDom'],
    ];

    /**
     * The helper of a process with no application (a bare harness).
     *
     * @since  2.2.0
     */
    private static ?self $bare = null;

    /**
     * @var array<string, PluginInterface> The plugins booted through the helper in this request, by identity.
     * @since  2.2.0
     */
    private array $booted = [];

    /**
     * @var array<string, true> The plugins checked for a second path of a targeted event, by identity and event.
     * @since  2.2.0
     */
    private array $pathsChecked = [];

    /**
     * @var array<string, true> The plugins whose import failed in this request, by identity: their listeners cannot be
     *                          known.
     * @since  2.2.0
     */
    private array $importFailed = [];

    /**
     * The plugins booted for a customer in this request ({@see self::bootForCustomer()}), by identity: the params from
     * their rows, which {@see self::params()} answers for them.
     *
     * @var array<string, string>
     *
     * @since  2.2.1
     */
    private array $forCustomer = [];

    /**
     * The plugins' names read in this request ({@see self::name()}), by group.element.
     *
     * @var array<string, string>
     *
     * @since  2.2.0
     */
    private array $names = [];

    /**
     * The plugins whose handler failed through dispatchToIsolated() in this request, by identity and event: each is
     * logged once.
     *
     * @var array<string, true>
     *
     * @since  2.2.1
     */
    private array $isolatedFailures = [];

    /**
     * @param JoomlaPluginLayer $layer The Joomla integration layer.
     *
     * @since  2.2.0
     */
    public function __construct(private readonly JoomlaPluginLayer $layer)
    {
    }

    /**
     * The name of a plugin in every message staff read, a notice, a refusal, a History line, a locked field: the name
     * Extensions: Plugins shows. A plugin that is not installed has no name there, so its element is
     * said. group.element is never staff text. Read once per plugin and request.
     *
     * @param PluginId $id The plugin.
     *
     * @since  2.2.0
     */
    public function name(PluginId $id): string
    {
        if (!isset($this->names[$id->key()])) {
            try {
                $this->names[$id->key()] = $this->layer->rowName($id) ?? $id->element;
            } catch (Throwable) {
                return $id->element;
            }
        }

        return $this->names[$id->key()];
    }

    /**
     * The name of the plugin a stored type names, for a sentence staff read: {@see self::name()} for a plugin's
     * identity, and for a stored value that names no plugin (a path, an empty type) a fixed phrase, never the value.
     *
     *   storedName('alfa-payments', 'standard')     -> "Alfa Payments - Standard"
     *   storedName('alfa-payments', '../../tmp/x')  -> "a type that names no plugin"
     *
     * @param string $group The plugin group.
     * @param string $element The stored type.
     *
     * @since  3.0.0
     */
    public function storedName(string $group, string $element): string
    {
        try {
            return $this->name(PluginId::from($group, $element));
        } catch (InvalidArgumentException) {
            return Text::_('COM_ALFA_PLUGIN_NAME_NONE');
        }
    }

    /**
     * Whether a plugin is installed on the site, enabled or not: Joomla's extensions table holds it in its group.
     *
     * @param PluginId $id The plugin.
     *
     * @since  3.0.0
     */
    public function isInstalled(PluginId $id): bool
    {
        return $this->layer->rowEnabled($id) !== null;
    }

    /**
     * The mark a plugin's name takes where staff pick or read a plugin that is not enabled: "disabled" when it
     * is installed and disabled, "not installed" when it is missing, '' when it is enabled.
     *
     * @param PluginId $id The plugin.
     *
     * @since  2.2.0
     */
    public function mark(PluginId $id): string
    {
        return match ($this->layer->rowEnabled($id)) {
            null => Text::_('COM_ALFA_PLUGIN_MARK_MISSING'),
            false => Text::_('COM_ALFA_PLUGIN_MARK_DISABLED'),
            true => '',
        };
    }

    /**
     * Why a plugin of record cannot be used, as a phrase staff read after its name: it is disabled, it is
     * not installed, or it is installed but could not be loaded. Every other reason has its own message.
     *
     * @param string $reason A PluginUnavailable reason.
     *
     * @since  2.2.0
     */
    public static function statePhrase(string $reason): string
    {
        return Text::_(match ($reason) {
            PluginUnavailable::DISABLED => 'COM_ALFA_PLUGIN_STATE_DISABLED',
            PluginUnavailable::MISSING => 'COM_ALFA_PLUGIN_STATE_MISSING',
            default => 'COM_ALFA_PLUGIN_STATE_UNLOADABLE',
        });
    }

    /**
     * The helper: com_alfa's shared service (booting the component, the same in site, administrator, API and CLI); in a
     * process with no application, a helper on the container's dispatcher (a broadcast reaches the listeners
     * already registered and imports nothing, a targeted call answers NO_APPLICATION).
     *
     * @api READ ONLY: the shared plugin helper.
     *
     * @since  2.2.0
     */
    public static function get(): self
    {
        $layer = new JoomlaPluginLayer();
        $app = $layer->application();

        if ($app === null) {
            return self::$bare ??= new self($layer);
        }

        $component = $app->bootComponent('com_alfa');

        return $component instanceof AlfaComponent ? $component->getPluginHelper() : (self::$bare ??= new self($layer));
    }

    // Broadcast: the shared dispatcher.

    /**
     * Import every enabled plugin of a group onto the shared dispatcher, one plugin at a time, so one whose boot throws is
     * logged with its identity and the others still import; idempotent through Joomla's own import cache; nothing in
     * maintenance, nothing without an application.
     *
     * @param string $group The plugin group.
     *
     * @return list<string>|null The group's plugins (group.element) whose import failed in this request, so their
     *                           listeners cannot be known (Joomla tries a plugin once per dispatcher, so a failure is
     *                           remembered); null when nothing was imported (no application, or maintenance).
     *
     * @since  2.2.0
     */
    public function importGroup(string $group): ?array
    {
        if ($this->layer->application() === null) {
            Log::add('Plugins: no application, the ' . $group . ' group is not imported; listeners already registered still hear mode A events.', Log::DEBUG, self::LOG);

            return null;
        }

        if (MaintenanceState::active()) {
            return null;
        }

        foreach ($this->layer->enabledElements($group) as $element) {
            try {
                $this->importSingle(PluginId::from($group, $element));
            } catch (Throwable $e) {
                $this->rethrowWhenTransactionEnded($e);
                $this->importFailed[$group . '.' . $element] = true;
                Log::add('Plugins: ' . $group . '.' . $element . ' could not be imported (' . $e::class . ': ' . ErrorText::of($e) . '); the other plugins of the group are imported.', Log::WARNING, self::LOG);
            }
        }

        return array_values(array_filter(array_keys($this->importFailed), static fn (string $key): bool => str_starts_with($key, $group . '.')));
    }

    /**
     * Before phases: Joomla's dispatch() on the shared dispatcher; a listener's exception propagates to the caller.
     *
     * @api ANSWERS: the event as every enabled plugin that listens left it; a listener's exception reaches the caller.
     *
     * @param EventInterface $event The event.
     *
     * @since  2.2.0
     */
    public function dispatch(EventInterface $event): EventInterface
    {
        return $this->layer->dispatch($event);
    }

    /**
     * After and display phases: Alfa's isolated policy over the shared dispatcher's listeners (Joomla's priority order,
     * the same event object, each listener's Throwable caught, logged and the next run, stopPropagation() honoured).
     *
     * @param EventInterface $event The event.
     *
     * @return ListenerFailure[] What failed; never throws a listener's error.
     *
     * @since  2.2.0
     */
    public function dispatchIsolated(EventInterface $event): array
    {
        $failures = [];

        foreach ($this->listeners($event->getName()) as $name => $listener) {
            if ($event->isStopped()) {
                break;
            }

            try {
                $listener($event);
            } catch (Throwable $e) {
                $this->rethrowWhenTransactionEnded($e);
                Log::add('Plugins: ' . $event->getName() . ': the listener ' . $name . ' failed (' . $e::class . ': ' . ErrorText::of($e) . '); the next listeners run.', Log::ERROR, self::LOG);
                $failures[] = new ListenerFailure(listener: $name, error: $e);
            }
        }

        return $failures;
    }

    /**
     * Ask ONE booted plugin for its own answer to a broadcast question, through the plugin's public
     * Joomla subscriber map: getSubscribedEvents() names its method for the event (an entry is the method's name, or
     * the method's name and its priority), and that method is called on the booted instance with the event. No
     * dispatcher is read and nothing is reflected, so only the plugin's own declared answer is heard.
     *
     * @param LoadedPlugin $plugin The plugin, from bootSingle().
     * @param EventInterface $event The event.
     *
     * @return ListenerFailure|null Null when the plugin answered; its failure when its method threw (logged at ERROR
     *                              with the event and Class::method), for the caller to report as that failure.
     *
     * @throws PluginUnavailable NO_HANDLER when the plugin is not a subscriber or its map does not name the event (it
     *                           lists nothing for it).
     *
     * @since  2.2.0
     */
    public function askSubscriber(LoadedPlugin $plugin, EventInterface $event): ?ListenerFailure
    {
        $instance = $this->instanceOf($plugin);
        $name = $event->getName();
        $entry = $instance instanceof SubscriberInterface ? ($instance::getSubscribedEvents()[$name] ?? null) : null;
        $method = \is_array($entry) ? ($entry[0] ?? null) : $entry;

        if (!\is_string($method) || $method === '') {
            throw new PluginUnavailable(PluginUnavailable::NO_HANDLER, $plugin->id, 'The plugin ' . $plugin->id . ' does not name ' . $name . ' in its subscriber map.');
        }

        try {
            $instance->{$method}($event);
        } catch (Throwable $e) {
            $this->rethrowWhenTransactionEnded($e);
            $listener = $instance::class . '::' . $method;
            Log::add('Plugins: ' . $name . ', asked of ' . $plugin->id . ': ' . $listener . ' failed (' . $e::class . ': ' . ErrorText::of($e) . ').', Log::ERROR, self::LOG);

            return new ListenerFailure(listener: $listener, error: $e);
        }

        return null;
    }

    /**
     * The event's listeners on the shared dispatcher in Joomla's order, each named without reflection: Class::method,
     * an invokable's class, a function's name, else closure; a repeated name gets #2, #3.
     *
     * @param string $eventName The event.
     *
     * @return array<string, callable>
     *
     * @since  2.2.0
     */
    public function listeners(string $eventName): array
    {
        $named = [];

        foreach ($this->layer->listeners($eventName) as $listener) {
            $name = self::nameOf($listener);
            $key = $name;

            for ($n = 2; isset($named[$key]); $n++) {
                $key = $name . '#' . $n;
            }

            $named[$key] = $listener;
        }

        return $named;
    }

    /**
     * Whether the event has any listener on the shared dispatcher.
     *
     * @param string $eventName The event.
     *
     * @since  2.2.0
     */
    public function hasListeners(string $eventName): bool
    {
        return $this->layer->countListeners($eventName) > 0;
    }

    /**
     * Add one of Alfa's own code listeners to a Joomla event on the shared dispatcher.
     *
     * @param string $eventName The event.
     * @param callable $listener The listener.
     * @param int $priority Joomla's priority (higher runs first).
     *
     * @since  2.2.0
     */
    public function listen(string $eventName, callable $listener, int $priority = 0): void
    {
        $this->layer->addListener($eventName, $listener, $priority);
    }

    /**
     * Remove one of Alfa's own code listeners.
     *
     * @param string $eventName The event.
     * @param callable $listener The listener.
     *
     * @since  2.2.0
     */
    public function forget(string $eventName, callable $listener): void
    {
        $this->layer->removeListener($eventName, $listener);
    }

    // Targeted: one selected plugin.

    /**
     * Whether the plugin is enabled for this request (PluginHelper::isEnabled(), the one authority: the list a plugin's
     * provider reads its configuration from).
     *
     * @param PluginId $id The plugin.
     *
     * @since  2.2.0
     */
    public function isAvailable(PluginId $id): bool
    {
        return $this->layer->isEnabled($id);
    }

    /**
     * Boot one plugin through Joomla's lifecycle (the instance an import registers) and check its family; registers
     * nothing on the shared dispatcher.
     *
     * @api ANSWERS: the one plugin, loaded, for declares(), dispatchTo() and invoke(); a plugin that cannot be used is a
     *      PluginUnavailable, which says why.
     *
     * @param PluginId $id The plugin.
     *
     * @throws PluginUnavailable DISABLED, NOT_LOADED, MISSING, UNLOADABLE, WRONG_FAMILY or NO_APPLICATION.
     *
     * @since  2.2.0
     */
    public function bootSingle(PluginId $id): LoadedPlugin
    {
        // Asked every time: availability is Joomla's list, and the instance Joomla's own cache (one per element and
        // group); the helper only remembers which instance the last boot returned.
        $app = $this->layer->application();

        if ($app === null) {
            throw new PluginUnavailable(PluginUnavailable::NO_APPLICATION, $id, 'No application: the plugin ' . $id . ' cannot be booted.');
        }

        if (!$this->isAvailable($id)) {
            [$reason, $why] = match ($this->layer->rowEnabled($id)) {
                null => [PluginUnavailable::MISSING, 'is not installed'],
                false => [PluginUnavailable::DISABLED, 'is not enabled'],
                true => [PluginUnavailable::NOT_LOADED, 'is enabled, but Joomla does not load it for this request\'s user (its Access is a view level the user does not hold)'],
            };

            throw new PluginUnavailable($reason, $id, 'The plugin ' . $id . ' ' . $why . '.');
        }

        // A plugin whose import failed in this request is not booted again: Joomla would answer a placeholder for it.
        if (isset($this->importFailed[$id->key()])) {
            throw new PluginUnavailable(PluginUnavailable::UNLOADABLE, $id, 'The plugin ' . $id . ' could not be imported in this request.');
        }

        try {
            $plugin = $this->layer->boot($app, $id);
        } catch (Throwable $e) {
            // Remembered as importGroup() remembers a failed import: a second boot in this request would meet Joomla's
            // placeholder and read as missing.
            $this->importFailed[$id->key()] = true;

            throw new PluginUnavailable(PluginUnavailable::UNLOADABLE, $id, 'The plugin ' . $id . ' could not be booted (' . $e::class . ': ' . $e->getMessage() . ').', $e);
        }

        if ($this->layer->isPlaceholder($plugin)) {
            throw new PluginUnavailable(PluginUnavailable::MISSING, $id, 'The plugin ' . $id . ' is enabled but its files are missing.');
        }

        $family = self::FAMILIES[$id->group] ?? null;

        if ($family !== null && !$plugin instanceof $family) {
            throw new PluginUnavailable(PluginUnavailable::WRONG_FAMILY, $id, 'The plugin ' . $id . ' is not a ' . $family . '.');
        }

        $this->booted[$id->key()] = $plugin;

        return new LoadedPlugin($id);
    }

    /**
     * Boot an installed plugin whether it is enabled or not, for maintenance alone (Clear Data): never a way
     * around bootSingle(). Asked only while the maintenance lock is held (MaintenanceState::lock(), on the connection
     * given); without it, it throws and nothing is booted. A disabled plugin is given the name, group and params Joomla
     * gives an enabled one (from its row), so its onClearData may run while it is disabled. The family is checked;
     * whether it has the handler is then asked with declares() and the handler run with dispatchTo(), as everywhere.
     *
     * @param PluginId $id The plugin.
     * @param DatabaseInterface $db The connection that holds the maintenance lock.
     * @param string|null $params Its row's params, or null to leave its params as its provider made them.
     *
     * @throws LogicException When the connection does not hold the maintenance lock.
     * @throws PluginUnavailable MISSING (its files are gone), WRONG_FAMILY or NO_APPLICATION.
     * @throws Throwable What its code threw while it loaded.
     *
     * @since  2.2.0
     */
    public function bootForMaintenance(PluginId $id, DatabaseInterface $db, ?string $params = null): LoadedPlugin
    {
        if (!MaintenanceState::holdsLock(db: $db)) {
            throw new LogicException('The plugin ' . $id . ' is booted for maintenance only under the maintenance lock.');
        }

        $app = $this->layer->application();

        if ($app === null) {
            throw new PluginUnavailable(PluginUnavailable::NO_APPLICATION, $id, 'No application: the plugin ' . $id . ' cannot be booted.');
        }

        $plugin = $this->layer->bootFromRow($app, $id, $params);

        if ($this->layer->isPlaceholder($plugin)) {
            throw new PluginUnavailable(PluginUnavailable::MISSING, $id, 'The plugin ' . $id . ' is installed but its files are missing.');
        }

        $family = self::FAMILIES[$id->group] ?? null;

        if ($family !== null && !$plugin instanceof $family) {
            throw new PluginUnavailable(PluginUnavailable::WRONG_FAMILY, $id, 'The plugin ' . $id . ' is not a ' . $family . '.');
        }

        $this->booted[$id->key()] = $plugin;

        return new LoadedPlugin($id);
    }

    /**
     * Boot an installed and enabled plugin for a background job the task runner runs, whatever its Access: the job
     * runs as the system, not as the visitor whose request happened to run the runner, so whether it runs never
     * depends on that request. Never a way around bootSingle() for a request's own work: only the runner's jobs ask it.
     * The plugin is given the name, group and params Joomla gives one it loads, from its own enabled row (its provider
     * leaves them out for a plugin Joomla does not list for the request's user); its family is checked; its declaration
     * is then asked with declares() and its handler run with dispatchTo(), as everywhere.
     *
     * @param PluginId $id The plugin.
     *
     * @throws PluginUnavailable MISSING, DISABLED, UNLOADABLE, WRONG_FAMILY or NO_APPLICATION.
     *
     * @since  3.0.0
     */
    public function bootForWork(PluginId $id): LoadedPlugin
    {
        $app = $this->layer->application();

        if ($app === null) {
            throw new PluginUnavailable(PluginUnavailable::NO_APPLICATION, $id, 'No application: the plugin ' . $id . ' cannot be booted.');
        }

        $params = $this->layer->rowParams($id);

        if ($params === null) {
            throw $this->layer->rowEnabled($id) === null
                ? new PluginUnavailable(PluginUnavailable::MISSING, $id, 'The plugin ' . $id . ' is not installed.')
                : new PluginUnavailable(PluginUnavailable::DISABLED, $id, 'The plugin ' . $id . ' is not enabled.');
        }

        if (isset($this->importFailed[$id->key()])) {
            throw new PluginUnavailable(PluginUnavailable::UNLOADABLE, $id, 'The plugin ' . $id . ' could not be imported in this request.');
        }

        try {
            $plugin = $this->layer->bootFromRow($app, $id, $params);
        } catch (Throwable $e) {
            $this->importFailed[$id->key()] = true;

            throw new PluginUnavailable(PluginUnavailable::UNLOADABLE, $id, 'The plugin ' . $id . ' could not be booted (' . $e::class . ': ' . $e->getMessage() . ').', $e);
        }

        if ($this->layer->isPlaceholder($plugin)) {
            throw new PluginUnavailable(PluginUnavailable::MISSING, $id, 'The plugin ' . $id . ' is enabled but its files are missing.');
        }

        $family = self::FAMILIES[$id->group] ?? null;

        if ($family !== null && !$plugin instanceof $family) {
            throw new PluginUnavailable(PluginUnavailable::WRONG_FAMILY, $id, 'The plugin ' . $id . ' is not a ' . $family . '.');
        }

        $this->booted[$id->key()] = $plugin;

        return new LoadedPlugin($id);
    }

    /**
     * Boot, for the customer of an operator placement, a plugin the customer's view levels admit that Joomla does not
     * load for the member of staff placing the order: never a way around bootSingle(). Allowed only when the
     * subject is an operator placement ({@see CartSubject::operator()}), its actor holds {@see OperatorCheckout::PERMISSION}
     * and the plugin is one admitted() lists for its customer in the plugin's group; otherwise the plugin stays
     * NOT_LOADED. The plugin is given the name, group and params Joomla gives one it loads, from its own row (its
     * provider leaves them out for a plugin Joomla does not list), so it prices and checks with its own configuration,
     * never another one's and never the staff member's. Its family is checked; the selection then asks whether it has
     * the handler and runs it, as everywhere.
     *
     * @param PluginId $id The plugin.
     * @param CartSubject $subject The cart's subject.
     *
     * @throws PluginUnavailable NOT_LOADED when the boot is not allowed for this subject (naming the plugin, as
     *                           bootSingle() does); MISSING, UNLOADABLE, WRONG_FAMILY or NO_APPLICATION.
     *
     * @since  2.2.1
     */
    public function bootForCustomer(PluginId $id, CartSubject $subject): LoadedPlugin
    {
        $refused = static fn (string $why): PluginUnavailable => new PluginUnavailable(
            PluginUnavailable::NOT_LOADED,
            $id,
            'The plugin ' . $id . ' is enabled, but Joomla does not load it for this request\'s user (its Access is a view level the user does not hold), and it is not booted for the customer: ' . $why . '.',
        );

        if (!$subject->isOperatorPlacement()) {
            throw $refused('this is not an operator placement');
        }

        if (!OperatorCheckout::authorized($subject->actor())) {
            throw $refused('the member of staff does not hold ' . OperatorCheckout::PERMISSION);
        }

        if (!\in_array($id->key(), array_map(static fn (PluginId $admitted): string => $admitted->key(), $this->admitted($subject->customer(), $id->group)), true)) {
            throw $refused('the customer\'s view levels do not admit it');
        }

        $app = $this->layer->application();

        if ($app === null) {
            throw new PluginUnavailable(PluginUnavailable::NO_APPLICATION, $id, 'No application: the plugin ' . $id . ' cannot be booted.');
        }

        if (isset($this->importFailed[$id->key()])) {
            throw new PluginUnavailable(PluginUnavailable::UNLOADABLE, $id, 'The plugin ' . $id . ' could not be imported in this request.');
        }

        $params = $this->layer->rowParams($id)
            ?? throw new PluginUnavailable(PluginUnavailable::MISSING, $id, 'The plugin ' . $id . ' is not installed.');

        try {
            $plugin = $this->layer->bootFromRow($app, $id, $params);
        } catch (Throwable $e) {
            $this->importFailed[$id->key()] = true;

            throw new PluginUnavailable(PluginUnavailable::UNLOADABLE, $id, 'The plugin ' . $id . ' could not be booted (' . $e::class . ': ' . $e->getMessage() . ').', $e);
        }

        if ($this->layer->isPlaceholder($plugin)) {
            throw new PluginUnavailable(PluginUnavailable::MISSING, $id, 'The plugin ' . $id . ' is enabled but its files are missing.');
        }

        $family = self::FAMILIES[$id->group] ?? null;

        if ($family !== null && !$plugin instanceof $family) {
            throw new PluginUnavailable(PluginUnavailable::WRONG_FAMILY, $id, 'The plugin ' . $id . ' is not a ' . $family . '.');
        }

        $this->booted[$id->key()] = $plugin;
        $this->forCustomer[$id->key()] = $params;
        Log::add('Plugins: ' . $id . ' booted for the customer #' . (int) $subject->customer()->id . ' of an operator placement by #' . (int) $subject->actor()->id . ' (its Access is a level the member of staff does not hold).', Log::DEBUG, self::LOG);

        return new LoadedPlugin($id);
    }

    /**
     * What this request already holds through the helper; never boots.
     *
     * @param PluginId $id The plugin.
     *
     * @since  2.2.0
     */
    public function resolve(PluginId $id): ?LoadedPlugin
    {
        return isset($this->booted[$id->key()]) ? new LoadedPlugin($id) : null;
    }

    /**
     * Engage one plugin's own ambient subscriptions on the shared dispatcher (PluginHelper::importPlugin() for that
     * plugin, idempotent); dispatches nothing. A plugin not enabled is not imported.
     *
     * @param PluginId $id The plugin.
     *
     * @since  2.2.0
     */
    public function importSingle(PluginId $id): void
    {
        $app = $this->layer->application();

        if ($app === null || !$this->isAvailable($id)) {
            return;
        }

        $this->layer->import($id);
    }

    /**
     * Whether the selected plugin has a handler for the event, a public method of its class named as the event
     * ({@see self::handles()}): a caller that tolerates a plugin with no handler asks this first, so that anything
     * leaving dispatchTo() afterwards is the handler's own failure.
     *
     * @api READ ONLY: whether the plugin handles the event.
     *
     * @param LoadedPlugin $plugin The plugin, from bootSingle() or resolve().
     * @param string $eventName The event.
     *
     * @since  2.2.0
     */
    public function declares(LoadedPlugin $plugin, string $eventName): bool
    {
        return self::handles($this->instanceOf($plugin), $eventName);
    }

    /**
     * Whether the selected plugin draws through a display event: its own class implements the event's handler
     * ({@see self::implementsOwn()}). The core asks a method plugin's display events (onItemView, onCartView,
     * onCartViewAssets, onOrderProcessView, onOrderCompleteView) only of a plugin that does, so the places a plugin
     * draws in are the ones its own code names, never the ones the core would like.
     *
     * @param LoadedPlugin $plugin The plugin, from bootSingle() or resolve().
     * @param string $eventName The display event.
     *
     * @since  3.0.0
     */
    public function draws(LoadedPlugin $plugin, string $eventName): bool
    {
        return self::implementsOwn($this->instanceOf($plugin), $eventName);
    }

    /**
     * Whether a plugin's own class implements an event's handler: it handles the event ({@see self::handles()}) and
     * the method is declared by its class or any class between it and Alfa Commerce's plugin bases, not by one of the
     * bases, whose display handlers are empty defaults. A plugin made as an anonymous class counts as its own.
     *
     *   class Card extends PaymentsPlugin { public function onItemView($e): void {...} }  -> true
     *   class Card extends PaymentsPlugin { }                                              -> false (a base's default)
     *   class Card extends VendorBase { }, VendorBase implementing onCartView              -> true
     *
     * @param PluginInterface $plugin The plugin.
     * @param string $eventName The event.
     *
     * @since  3.0.0
     */
    public static function implementsOwn(PluginInterface $plugin, string $eventName): bool
    {
        if (!self::handles($plugin, $eventName)) {
            return false;
        }

        $declaring = (new ReflectionMethod($plugin, $eventName))->getDeclaringClass();

        return $declaring->isAnonymous() || $declaring->getNamespaceName() !== __NAMESPACE__;
    }

    /**
     * Call the selected plugin's method of the event's name with the event; the handler's exception propagates (the
     * operation's own contract), a PluginUnavailable it throws included: that is the handler's failure, never the
     * helper's answer.
     *
     * @api ANSWERS: the event as the one plugin's handler left it; the handler's exception reaches the caller.
     *
     * @param LoadedPlugin $plugin The plugin, from bootSingle() or resolve().
     * @param EventInterface $event The event.
     *
     * @throws PluginUnavailable NO_HANDLER when the plugin has no handler for the event (ask declares() first).
     *
     * @since  2.2.0
     */
    public function dispatchTo(LoadedPlugin $plugin, EventInterface $event): EventInterface
    {
        $name = $event->getName();

        $this->handlerOf($plugin, $name)->{$name}($event);

        return $event;
    }

    /**
     * Call the selected plugin's method of the event's name with the event, isolated: the handler's Throwable is
     * logged, once per plugin and event in the request, with what the plugin was asked for, and answered false, so the
     * caller goes on without that plugin's part (a display that drops one field, never the page). As in
     * dispatchToEachIsolated(), a failure that ended the caller's transaction is never hidden: it reaches the caller.
     *
     * @param LoadedPlugin $plugin The plugin, from bootSingle() or resolve().
     * @param EventInterface $event The event.
     * @param string $for What the plugin was asked for, as the log names it (a field and the screen).
     *
     * @return bool True when the handler ran through; false when it failed (logged).
     *
     * @throws PluginUnavailable NO_HANDLER when the plugin was not booted through the helper or has no handler for the
     *                           event (ask declares() first): core's lookup, refused as dispatchTo() refuses it, never
     *                           isolated.
     *
     * @since  2.2.1
     */
    public function dispatchToIsolated(LoadedPlugin $plugin, EventInterface $event, string $for): bool
    {
        // Core's own lookups stay outside the isolation: a plugin not booted through the helper, or an event it has no
        // handler for, is the caller's fault and is refused as dispatchTo() refuses it, never logged as the plugin's.
        $name = $event->getName();
        $instance = $this->handlerOf($plugin, $name);

        try {
            $instance->{$name}($event);
        } catch (Throwable $e) {
            $this->rethrowWhenTransactionEnded($e);
            $key = $plugin->id->key() . '|' . $event->getName();

            if (!isset($this->isolatedFailures[$key])) {
                $this->isolatedFailures[$key] = true;
                Log::add('Plugins: ' . $event->getName() . ': the plugin ' . $plugin->id . ' failed for ' . $for . ' (' . $e::class . ': ' . ErrorText::of($e) . '); it is shown without that plugin\'s part.', Log::ERROR, self::LOG);
            }

            return false;
        }

        return true;
    }

    /**
     * Call an operation its family's base class declares on the selected plugin; its exceptions propagate.
     *
     * @api ANSWERS: what the plugin's operation answers; its exception reaches the caller.
     *
     * @param LoadedPlugin $plugin The plugin, from bootSingle() or resolve().
     * @param string $operation The operation (PaymentsPlugin: unbookedProviderRefunds, supportsOperatorPlacement,
     *                          supportsPayAgain, renewalsAllowed; FormFieldsPlugin: prepareDom).
     * @param mixed ...$arguments Its arguments.
     *
     * @throws PluginUnavailable NO_HANDLER when the operation is not one of its family's.
     *
     * @since  2.2.0
     */
    public function invoke(LoadedPlugin $plugin, string $operation, mixed ...$arguments): mixed
    {
        $instance = $this->instanceOf($plugin);

        foreach (self::OPERATIONS as $family => $operations) {
            if ($instance instanceof $family && \in_array($operation, $operations, true)) {
                return $instance->{$operation}(...$arguments);
            }
        }

        throw new PluginUnavailable(PluginUnavailable::NO_HANDLER, $plugin->id, 'The plugin ' . $plugin->id . ' has no operation ' . $operation . ' of its family.');
    }

    // Plugin lists.

    /**
     * The enabled plugins of a group in Joomla's order, as the request's view levels see them.
     *
     * @param string $group The plugin group.
     *
     * @return PluginId[]
     *
     * @since  2.2.0
     */
    public function available(string $group): array
    {
        return array_map(static fn (string $element): PluginId => PluginId::from($group, $element), $this->layer->enabledElements($group));
    }

    /**
     * The configuration Joomla lists for an enabled plugin in this request (its params); for a plugin booted for the
     * customer of an operator placement in this request ({@see self::bootForCustomer()}), the params of its row it was
     * booted with; else null (the plugin is not enabled for the request's user). A read only: nothing is imported or
     * booted.
     *
     * @param PluginId $id The plugin.
     *
     * @since  2.2.0
     */
    public function params(PluginId $id): ?Registry
    {
        return $this->layer->params($id)
            ?? (isset($this->forCustomer[$id->key()]) ? new Registry($this->forCustomer[$id->key()] === '' ? '{}' : $this->forCustomer[$id->key()]) : null);
    }

    /**
     * Where one of a plugin's layouts is read from: the active template's override, else the plugin's own tmpl folder.
     * A path only, the same for a plugin booted for the customer of an operator placement: the plugin is neither
     * imported nor booted.
     *
     * @param PluginId $id The plugin.
     * @param string $layout The layout name.
     *
     * @since  2.2.0
     */
    public function layoutPath(PluginId $id, string $layout): string
    {
        return $this->layer->layoutPath($id, $layout);
    }

    /**
     * The plugins of a group a NAMED person's view levels admit, in Joomla's order (the customer's access
     * levels decide which plugins price a cart and judge its placement, whoever operates it).
     *
     * @param User $customer The person whose context decides participation.
     * @param string $group The plugin group.
     *
     * @return PluginId[]
     *
     * @since  2.2.0
     */
    public function admitted(User $customer, string $group): array
    {
        return array_map(static fn (string $element): PluginId => PluginId::from($group, $element), $this->layer->admittedElements($customer, $group));
    }

    // Targeted, over a selection.

    /**
     * One event object to each plugin in the order given, each once, each through its method of the event's name; a
     * plugin that is unavailable or has no such method takes no part; a handler's exception propagates and the rest do
     * not run; stops when the event is stopped. A selected plugin Joomla does not load for the request's user
     * (NOT_LOADED) cannot take its part, so nothing runs: the selection is refused before the first handler.
     *
     * @param iterable<PluginId> $plugins The selection.
     * @param EventInterface $event The event.
     *
     * @throws PluginUnavailable NOT_LOADED, naming the first such plugin, before any handler runs.
     *
     * @since  2.2.0
     */
    public function dispatchToEach(iterable $plugins, EventInterface $event): EventInterface
    {
        return $this->deliverToEach($this->loadedSelection($plugins, $event, null), $event);
    }

    /**
     * dispatchToEach() over the plugins admitted for a cart's customer, given the cart's subject: inside an
     * operator placement a selected plugin Joomla does not load for the member of staff is booted for the customer
     * ({@see self::bootForCustomer()}) and takes its part; where that boot is not allowed, it refuses the selection as
     * dispatchToEach() does.
     *
     * @param CartSubject $subject The cart's subject: the customer the selection was admitted for, and who operates it.
     * @param iterable<PluginId> $plugins The selection.
     * @param EventInterface $event The event.
     *
     * @throws PluginUnavailable NOT_LOADED, naming the first plugin that cannot take its part, before any handler runs.
     *
     * @since  2.2.1
     */
    public function dispatchToEachFor(CartSubject $subject, iterable $plugins, EventInterface $event): EventInterface
    {
        return $this->deliverToEach($this->loadedSelection($plugins, $event, $subject), $event);
    }

    /**
     * The plugins of a selection that take part in the event, in the order given, each once, with no handler run: those
     * booted that have a handler for it. A selected plugin Joomla does not load for the request's user (NOT_LOADED)
     * refuses the selection, as dispatchToEach() refuses it before its first handler. A caller that then delivers the
     * event to them one at a time (to name the plugin whose handler threw) keeps that order: the refusal comes before
     * any plugin is asked.
     *
     * @param iterable<PluginId> $plugins The selection.
     * @param EventInterface $event The event.
     *
     * @return list<PluginId>
     *
     * @throws PluginUnavailable NOT_LOADED, naming the first such plugin.
     *
     * @since  2.2.1
     */
    public function participants(iterable $plugins, EventInterface $event): array
    {
        return array_map(static fn (array $participant): PluginId => $participant[0], $this->loadedSelection($plugins, $event, null));
    }

    /**
     * participants() over the plugins admitted for a cart's customer, given the cart's subject, as
     * dispatchToEachFor() selects them.
     *
     * @param CartSubject $subject The cart's subject.
     * @param iterable<PluginId> $plugins The selection.
     * @param EventInterface $event The event.
     *
     * @return list<PluginId>
     *
     * @throws PluginUnavailable NOT_LOADED, naming the first plugin that cannot take its part.
     *
     * @since  2.2.1
     */
    public function participantsFor(CartSubject $subject, iterable $plugins, EventInterface $event): array
    {
        return array_map(static fn (array $participant): PluginId => $participant[0], $this->loadedSelection($plugins, $event, $subject));
    }

    /**
     * The same, each handler's Throwable logged with the event and the plugin's identity and the next plugin run. A
     * selected plugin Joomla does not load for the request's user (NOT_LOADED) is a failure of its own, logged at
     * WARNING and answered with its PluginUnavailable, never dropped silently; the others run.
     *
     * @param iterable<PluginId> $plugins The selection.
     * @param EventInterface $event The event.
     *
     * @return ListenerFailure[]
     *
     * @since  2.2.0
     */
    public function dispatchToEachIsolated(iterable $plugins, EventInterface $event): array
    {
        return $this->deliverToEachIsolated($this->selection($plugins, $event, null), $event);
    }

    /**
     * dispatchToEachIsolated() over the plugins admitted for a cart's customer, given the cart's subject, as
     * dispatchToEachFor() selects them: a plugin that cannot take its part is a failure of its own, NOT_LOADED.
     *
     * @param CartSubject $subject The cart's subject.
     * @param iterable<PluginId> $plugins The selection.
     * @param EventInterface $event The event.
     *
     * @return ListenerFailure[]
     *
     * @since  2.2.1
     */
    public function dispatchToEachIsolatedFor(CartSubject $subject, iterable $plugins, EventInterface $event): array
    {
        return $this->deliverToEachIsolated($this->selection($plugins, $event, $subject), $event);
    }

    /**
     * Run each selected plugin's handler, in order, a handler's exception reaching the caller; stops when the event is
     * stopped.
     *
     * @param list<array{0: PluginId, 1: PluginInterface}> $selected What loadedSelection() answered.
     * @param EventInterface $event The event.
     *
     * @since  2.2.1
     */
    private function deliverToEach(array $selected, EventInterface $event): EventInterface
    {
        $name = $event->getName();

        foreach ($selected as [$id, $instance]) {
            if ($event->isStopped()) {
                break;
            }

            $this->callFor($id, $event, static fn () => $instance->{$name}($event));
        }

        return $event;
    }

    /**
     * Run each selected plugin's handler, in order, each one's Throwable logged and answered as its failure; the plugins
     * that could not take their part answered first, as failures of their own.
     *
     * @param array{0: list<array{0: PluginId, 1: PluginInterface}>, 1: list<PluginUnavailable>} $selection What selection() answered.
     * @param EventInterface $event The event.
     *
     * @return ListenerFailure[]
     *
     * @since  2.2.1
     */
    private function deliverToEachIsolated(array $selection, EventInterface $event): array
    {
        $failures = [];
        $name = $event->getName();
        [$selected, $notLoaded] = $selection;

        foreach ($notLoaded as $unavailable) {
            $failures[] = new ListenerFailure(listener: (string) $unavailable->plugin?->key(), error: $unavailable);
        }

        foreach ($selected as [$id, $instance]) {
            if ($event->isStopped()) {
                break;
            }

            try {
                $this->callFor($id, $event, static fn () => $instance->{$name}($event));
            } catch (Throwable $e) {
                $this->rethrowWhenTransactionEnded($e);
                Log::add('Plugins: ' . $event->getName() . ': the plugin ' . $id . ' failed (' . $e::class . ': ' . ErrorText::of($e) . '); the next plugins run.', Log::ERROR, self::LOG);
                $failures[] = new ListenerFailure(listener: $id->key(), error: $e);
            }
        }

        return $failures;
    }

    /**
     * Forget the admitted lists read in this process (test harnesses that enable or disable plugins in one process).
     *
     * @internal
     *
     * @since  2.2.0
     */
    public function forgetAdmitted(): void
    {
        $this->layer->forgetAdmitted();
    }

    // Inside.

    /**
     * The selection's plugins that take part: each identity once, booted, that has a handler for the event; and
     * apart, the selected plugins Joomla does not load for the request's user (NOT_LOADED), which cannot take part and
     * must not be left out silently. A plugin missing or unloadable takes no part, logged at WARNING; any other
     * unavailable one at DEBUG. Given a cart's subject, a plugin Joomla does not load for the request's user is booted
     * for its customer where that is allowed ({@see self::bootSelected()}).
     *
     * @param iterable<PluginId> $plugins The selection.
     * @param EventInterface $event The event.
     * @param CartSubject|null $subject The cart's subject, for the methods given one; null for the others.
     *
     * @return array{0: list<array{0: PluginId, 1: PluginInterface}>, 1: list<PluginUnavailable>}
     *
     * @since  2.2.0
     */
    private function selection(iterable $plugins, EventInterface $event, ?CartSubject $subject): array
    {
        $out = [];
        $notLoaded = [];
        $seen = [];

        foreach ($plugins as $id) {
            if (isset($seen[$id->key()])) {
                continue;
            }

            $seen[$id->key()] = true;

            try {
                $instance = $this->instanceOf($this->bootSelected($id, $subject));
            } catch (PluginUnavailable $unavailable) {
                if ($unavailable->reason === PluginUnavailable::NOT_LOADED) {
                    // Only a plugin that has a handler for the event has a part to take: one that does not takes no
                    // part, silently, whoever operates the cart.
                    if ($this->handlesUnloaded($id, $event->getName()) === false) {
                        Log::add('Plugins: ' . $event->getName() . ': ' . $id . ' is not loaded for this request\'s user and has no handler for the event; it takes no part.', Log::DEBUG, self::LOG);

                        continue;
                    }

                    Log::add('Plugins: ' . $event->getName() . ': ' . ErrorText::of($unavailable) . ' It cannot take its part here.', Log::WARNING, self::LOG);
                    $notLoaded[] = $unavailable;

                    continue;
                }

                $level = \in_array($unavailable->reason, [PluginUnavailable::MISSING, PluginUnavailable::UNLOADABLE], true) ? Log::WARNING : Log::DEBUG;
                Log::add('Plugins: ' . $event->getName() . ': ' . ErrorText::of($unavailable) . ' It takes no part.', $level, self::LOG);

                continue;
            }

            if (self::handles($instance, $event->getName())) {
                $this->checkOnePath($id, $instance, $event->getName());
                $out[] = [$id, $instance];
            }
        }

        return [$out, $notLoaded];
    }

    /**
     * The selection's plugins that take part, refused as a whole when a selected plugin that has a part to take is one
     * Joomla does not load for the request's user: the one rule of dispatchToEach() and participants().
     *
     * @param iterable<PluginId> $plugins The selection.
     * @param EventInterface $event The event.
     * @param CartSubject|null $subject The cart's subject, for the methods given one; null for the others.
     *
     * @return list<array{0: PluginId, 1: PluginInterface}>
     *
     * @throws PluginUnavailable NOT_LOADED, naming the first such plugin.
     *
     * @since  2.2.1
     */
    private function loadedSelection(iterable $plugins, EventInterface $event, ?CartSubject $subject): array
    {
        [$selected, $notLoaded] = $this->selection($plugins, $event, $subject);

        if ($notLoaded !== []) {
            throw $notLoaded[0];
        }

        return $selected;
    }

    /**
     * Boot a selected plugin: through Joomla's lifecycle (bootSingle()), or, when Joomla does not load it for the
     * request's user and the selection was given a cart's subject, for that subject's customer
     * ({@see self::bootForCustomer()}, which refuses NOT_LOADED where it is not allowed).
     *
     * @param PluginId $id The plugin.
     * @param CartSubject|null $subject The cart's subject, for the methods given one; null for the others.
     *
     * @throws PluginUnavailable As bootSingle() or bootForCustomer().
     *
     * @since  2.2.1
     */
    private function bootSelected(PluginId $id, ?CartSubject $subject): LoadedPlugin
    {
        try {
            return $this->bootSingle($id);
        } catch (PluginUnavailable $unavailable) {
            if ($subject === null || $unavailable->reason !== PluginUnavailable::NOT_LOADED) {
                throw $unavailable;
            }

            return $this->bootForCustomer($id, $subject);
        }
    }

    /**
     * Whether a plugin Joomla does not load for the request's user has a handler for the event, read from an instance
     * built without its parameters (Joomla's own boot, as its provider builds it from an empty list entry), or from the
     * one already built. Only its class is read: no handler of that instance is ever called, it is not kept as this
     * helper's instance, and it never replaces one already built. Null when it cannot be read (the selection then keeps
     * the refusal).
     *
     * @param PluginId $id The plugin.
     * @param string $eventName The event.
     *
     * @since  2.2.0
     */
    private function handlesUnloaded(PluginId $id, string $eventName): ?bool
    {
        $app = $this->layer->application();

        if ($app === null) {
            return null;
        }

        try {
            $instance = $this->booted[$id->key()] ?? $this->layer->boot($app, $id);
        } catch (Throwable) {
            return null;
        }

        return $this->layer->isPlaceholder($instance) ? null : self::handles($instance, $eventName);
    }

    /**
     * Run one plugin's handler in a selection loop, the event told which plugin is answering when it checks the
     * contributors its typed methods are given.
     *
     * @param PluginId $id The plugin.
     * @param EventInterface $event The event.
     * @param Closure $call The handler's call.
     *
     * @since  2.2.0
     */
    private function callFor(PluginId $id, EventInterface $event, Closure $call): void
    {
        if (!$event instanceof SelectionContributorsInterface) {
            $call();

            return;
        }

        $event->answering($id);

        try {
            $call();
        } finally {
            $event->answering(null);
        }
    }

    /**
     * Isolation never hides a failure that ended the caller's transaction (a deadlock inside it): that one reaches the
     * caller, which must not commit work the server already discarded.
     *
     * @param Throwable $e What failed.
     *
     * @throws Throwable The failure, when it ended the caller's transaction.
     *
     * @since  2.2.0
     */
    private function rethrowWhenTransactionEnded(Throwable $e): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        if (TransactionState::endedBy(db: $db, failure: $e)) {
            throw $e;
        }
    }

    /**
     * The booted instance of a loaded plugin that has a handler for the event, for dispatchTo() and
     * dispatchToIsolated() alike.
     *
     * @param LoadedPlugin $plugin The plugin.
     * @param string $eventName The event.
     *
     * @throws PluginUnavailable NO_HANDLER when the plugin was not booted through the helper, or has no handler for the
     *                           event.
     *
     * @since  2.2.1
     */
    private function handlerOf(LoadedPlugin $plugin, string $eventName): PluginInterface
    {
        $instance = $this->instanceOf($plugin);

        if (!self::handles($instance, $eventName)) {
            throw new PluginUnavailable(PluginUnavailable::NO_HANDLER, $plugin->id, 'The plugin ' . $plugin->id . ' has no public method ' . $eventName . '() for the event.');
        }

        $this->checkOnePath($plugin->id, $instance, $eventName);

        return $instance;
    }

    /**
     * The instance the helper booted for a loaded plugin.
     *
     * @param LoadedPlugin $plugin The plugin.
     *
     * @throws PluginUnavailable NO_HANDLER when the plugin was not booted through this helper.
     *
     * @since  2.2.0
     */
    private function instanceOf(LoadedPlugin $plugin): PluginInterface
    {
        return $this->booted[$plugin->id->key()]
            ?? throw new PluginUnavailable(PluginUnavailable::NO_HANDLER, $plugin->id, 'The plugin ' . $plugin->id . ' was not booted through the helper.');
    }

    /**
     * Whether a plugin handles a targeted event: its class has a public method named as the event, the handler the
     * core calls with the event. The ONE reader, used by declares(), dispatchTo(), the selection loops and the
     * maintenance boot's sites. A method reached only through __call(), or not public, is no handler.
     *
     * @param PluginInterface $plugin The plugin.
     * @param string $eventName The event.
     *
     * @since  2.2.0
     */
    public static function handles(PluginInterface $plugin, string $eventName): bool
    {
        return $eventName !== '' && method_exists($plugin, $eventName) && \is_callable([$plugin, $eventName]);
    }

    /**
     * Log an ERROR, once per plugin and event in the request, when a plugin given a targeted event also puts that
     * event on the shared dispatcher (its subscriber map names it, or, not being a subscriber, Joomla registers its
     * public method): its handler would run through two paths.
     *
     * @param PluginId $id The plugin.
     * @param PluginInterface $plugin Its instance.
     * @param string $eventName The targeted event.
     *
     * @since  2.2.0
     */
    private function checkOnePath(PluginId $id, PluginInterface $plugin, string $eventName): void
    {
        $key = $id->key() . '|' . $eventName;

        if (isset($this->pathsChecked[$key])) {
            return;
        }

        $this->pathsChecked[$key] = true;

        foreach ($this->layer->sharedNames($plugin, [$eventName]) as $event) {
            Log::add('Plugins: ' . $id . ' lists ' . $event . ' both as a targeted handler and on the shared dispatcher; a handler runs through one path only.', Log::ERROR, self::LOG);
        }
    }

    /**
     * A listener's name without reflection: Class::method, an invokable's class, a function's name, else closure.
     *
     * @param callable $listener The listener.
     *
     * @since  2.2.0
     */
    private static function nameOf(callable $listener): string
    {
        if (\is_array($listener)) {
            return (\is_object($listener[0]) ? $listener[0]::class : (string) $listener[0]) . '::' . (string) $listener[1];
        }

        if ($listener instanceof Closure) {
            return 'closure';
        }

        if (\is_object($listener)) {
            return $listener::class;
        }

        return \is_string($listener) ? $listener : 'listener';
    }
}
