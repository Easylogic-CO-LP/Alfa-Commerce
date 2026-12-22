<?php

/**
 * @package     Plg_System_Alfasync
 * @subpackage  System
 * @author      Agamemnon Fakas <info@easylogic.gr>
 * @copyright   (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE
 *
 * Central sync plugin for Alfa Commerce.
 *
 * This plugin is the RUNTIME counterpart of script.php's postflight sync.
 * Where script.php handles the bulk seed of all existing users/groups on
 * install/update, this plugin keeps the Alfa tables in sync for every
 * subsequent Joomla event (save, delete, ...).
 *
 * All DB logic lives in SyncHelper; this file only handles:
 *   - Event subscription (getSubscribedEvents)
 *   - Argument extraction from Joomla events (typed + legacy)
 *   - Param guards (allow admins to toggle sync targets on/off)
 *   - Logging
 *
 * Extending
 * To listen to a new event:
 *   1. Add event -> handler in getSubscribedEvents().
 *   2. Write the handler (extract args, call SyncHelper).
 *   3. Add any DB logic to SyncHelper if it doesn't exist yet.
 *
 * Events of com_alfa
 * Alfa Commerce announces its own saves, after the save has committed: onItemAfterSave for an item, and
 * onAlfaAdminAfterSave for the records of its screens. Subscribe to the one you need in
 * getSubscribedEvents(), then add the handler here and the INSERT/UPDATE logic in SyncHelper.
 */

namespace Alfa\Plugin\System\Alfasync\Extension;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Card\CardRegistry;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\SetupHelper;
use Alfa\Component\Alfa\Administrator\Helper\SyncHelper;
use Alfa\Component\Alfa\Administrator\Helper\TourHelper;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin;
use Alfa\Component\Alfa\Administrator\Plugin\PluginFollower;
use Alfa\Component\Alfa\Administrator\Plugin\ShipmentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartOwner;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryAncestry;
use Alfa\Component\Alfa\Administrator\Service\Catalog\EditorLinks;
use Alfa\Component\Alfa\Administrator\Service\Catalog\OpeningCombination;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RuleScopeGuard;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ScopeDeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\VisibilityNotifier;
use Alfa\Component\Alfa\Administrator\Service\ClearData\ClearDataExtensions;
use Alfa\Component\Alfa\Administrator\Service\Customer\AccountDeletion;
use Alfa\Component\Alfa\Administrator\Service\Log\ErrorRecorder;
use Alfa\Component\Alfa\Administrator\Service\Maintenance\FactoryReset;
use Alfa\Component\Alfa\Administrator\Service\Maintenance\MaintenanceState;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceImport;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceOrder;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Alfa\Component\Alfa\Administrator\Service\Setup\AlfaInstallerGate;
use Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions;
use Alfa\Component\Alfa\Administrator\Service\Setup\ContentLanguageAddedNotice;
use Alfa\Component\Alfa\Administrator\Service\Setup\ExtensionCompatibility;
use Alfa\Component\Alfa\Administrator\Service\Setup\LanguagePacks;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\RunnerTrigger;
use Alfa\Component\Alfa\Site\Service\Cart\RecognizeKey;
use Alfa\Component\Alfa\Site\Service\Content\TextVariables;
use Exception;
use Joomla\Application\WebApplicationInterface;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Event\Editor\EditorButtonsSetupEvent;
use Joomla\CMS\Event\ErrorEvent;
use Joomla\CMS\Event\Menu\PreprocessMenuItemsEvent;
use Joomla\CMS\Event\Module\AfterModuleListEvent;
use Joomla\CMS\Event\PageCache\IsExcludedEvent;
use Joomla\CMS\Event\PageCache\SetCachingEvent;
use Joomla\CMS\Event\Result\ResultAwareInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\Event;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;
use RuntimeException;
use Throwable;

/**
 * Alfa Commerce: central sync system plugin.
 *
 * @since  1.0.0
 */
class Alfasync extends CMSPlugin implements SubscriberInterface
{
    /**
     * The Options that decide what the shop's search covers (SearchScope): a save that changes one of them asks the
     * shop's search index for a new build.
     *
     * @var string[]
     *
     * @since  3.0.0
     */
    private const SEARCH_SETTINGS = [
        'search_index_aliases',
        'search_index_manufacturers',
        'search_index_categories',
        'search_index_short_desc',
        'search_index_full_desc',
        'search_index_meta_text',
    ];

    /** @var bool */
    protected $autoloadLanguage = true;

    /**
     * The set of pricing groups each account held when its save began, by user id.
     *
     * @var array<int, string>
     * @since  2.0.0
     */
    private array $groupSetBeforeSave = [];

    /**
     * The Alfa extensions Joomla began to uninstall in this request, by id ({@see self::onExtensionBeforeUninstall()}):
     * once one is gone its row no longer says it was Alfa's. Request memory only.
     *
     * @var array<int, true>
     *
     * @since  2.2.1
     */
    private array $uninstallingAlfa = [];

    /**
     * Alfa's Options as they were when a save of them began ({@see self::onExtensionBeforeSave()}), so the save can ask
     * the one rule for the stored guest pages, and the stock settings' follow-up, with what it changed. Request memory
     * only; null when no such save began.
     *
     * @var array<string, mixed>|null
     *
     * @since  3.0.0
     */
    private ?array $alfaOptionsBeforeSave = null;

    // Event subscriptions: the only place to touch when adding a sync target

    /**
     * @return array<string, string|array{0: string, 1: int}>
     * @since  1.0.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            // A provider's webhook in its plain address marked before Joomla routes it; the texts of Alfa's guided
            // tours, before anything on an administrator request reads them.
            'onAfterInitialise' => 'onAfterInitialise',

            // The codes of a product's own texts and of the sections of its page ({afield 3}, {apayment} ...), drawn
            // by Alfa Commerce's layouts.
            'onContentPrepare' => 'onContentPrepare',

            // The shop's products, categories and manufacturers as tabs of the editor's Link window, after Joomla's own
            // (articles, contacts, menu items), whose buttons' plugins answer at the normal priority.
            'onEditorButtonsSetup' => ['onEditorButtonsSetup', Priority::LOW],

            // A server error of the request: recorded in Alfa Commerce's error log before any other listener changes
            // it, and the page shows its reference only.
            'onError' => ['onError', Priority::HIGH],

            // User events: always active
            'onUserBeforeSave' => 'onUserBeforeSave',
            'onUserAfterSave' => 'onUserAfterSave',
            'onAfterRoute' => 'onAfterRoute',
            'onUserAfterSaveGroup' => 'onUserAfterSaveGroup',
            'onUserBeforeDeleteGroup' => 'onUserBeforeDeleteGroup',
            'onUserAfterDeleteGroup' => 'onUserAfterDeleteGroup',
            'onUserAfterDelete' => 'onUserAfterDelete',

            // The users component cleaned its cache: accounts may have changed groups
            // in bulk (Users > Batch writes the memberships without a user event).
            'onContentCleanCache' => 'onContentCleanCache',

            // A site menu item saved -> the setup checklist re-checks the storefront links.
            'onContentAfterSave' => 'onContentAfterSave',

            // Hide the com_alfa "Tools" admin menu item from users without `alfa.tools`.
            'onPreprocessMenuItems' => 'onPreprocessMenuItems',

            // Carry Alfa's tour grammar onto admin screens that are not ours, and the background work's kicks onto
            // storefront pages and administrator pages that are not Alfa Commerce's.
            'onBeforeCompileHead' => 'onBeforeCompileHead',

            // The API's recovery tick, after its response.
            'onAfterRespond' => 'onAfterRespond',

            // Joomla's System - Page Cache: the cart page, and every page of a visitor with a cart, never served from it
            // nor stored in it.
            'onPageCacheSetCaching' => 'onPageCacheSetCaching',
            'onPageCacheIsExcluded' => 'onPageCacheIsExcluded',

            // Storefront menu items removed -> the setup checklist must un-tick.
            'onContentAfterDelete' => 'onContentAfterDelete',

            // Alfa plugins saved / com_alfa Options saved -> setup verdict stale; an Alfa plugin's cached cards too.
            'onExtensionAfterSave' => 'onExtensionAfterSave',

            // A content language published from the Content Languages list -> its language tables. The same plugins
            // enabled or disabled from the Plugins list -> setup verdict stale, and an Alfa plugin's cached cards.
            'onContentChangeState' => 'onContentChangeState',

            // A guided tour finished/skipped -> the checklist's tour-first buttons flip.
            'onAfterTourSaveUserState' => 'onAfterTourSaveUserState',

            // Maintenance (Clear everything): the Alfa modules are left out of every page.
            'onAfterModuleList' => 'onAfterModuleList',

            // Maintenance (Clear everything): the Options of Alfa are not saved until it has finished.
            'onExtensionBeforeSave' => 'onExtensionBeforeSave',

            // An Alfa extension uninstalled through Joomla: warned that its data stays (never refused); the cached
            // dashboard cards and setup verdict are dropped once it is gone, and the compatibility notice follows.
            'onExtensionBeforeUninstall' => 'onExtensionBeforeUninstall',
            'onExtensionAfterUninstall' => 'onExtensionAfterUninstall',

            // An Alfa language pack installed or updated: core's language sync, Joomla's own language checked. An Alfa
            // extension installed or updated: the cached dashboard cards and setup verdict are dropped, and the
            // compatibility notice follows.
            'onExtensionAfterInstall' => 'onExtensionAfterInstall',
            'onExtensionAfterUpdate' => 'onExtensionAfterInstall',

            // Extensions enabled or disabled from Extensions: Manage: an Alfa extension among them drops the
            // cached dashboard cards and setup verdict, as the Plugins list's switch does.
            'onExtensionChangeState' => 'onExtensionChangeState',

            // Custom Alfa events: uncomment + dispatch from component/plugin
            // 'onAlfaOrderAfterSave'    => 'onAlfaOrderAfterSave',
            // 'onAlfaCategoryAfterSave' => 'onAlfaCategoryAfterSave',
        ];
    }

    // User event handlers

    /**
     * Called before a Joomla user is saved (registration, profile edit, admin save).
     *
     * Remembers the set of pricing groups the account holds, so the handler that
     * runs after the save can tell whether the account moved to another set. A
     * new account has none yet.
     *
     * @param Event|array $event
     *
     *
     * @since  2.0.0
     */
    public function onUserBeforeSave($event): void
    {
        [$user, $isNew] = $this->extractUserArgs(event: $event, isNew: null, success: null);
        $userId = (int) ($user['id'] ?? 0);

        if ($isNew || $userId <= 0 || $this->paused()) {
            return;
        }

        try {
            $this->groupSetBeforeSave[$userId] = (new PriceIndexSyncService())->accountGroupSet(userId: $userId);
        } catch (Throwable $e) {
            $this->logError(caller: 'onUserBeforeSave', message: ErrorText::of($e), context: ['user_id' => $userId]);
        }
    }

    /**
     * Called after a Joomla user is saved (registration, profile edit, admin save).
     *
     * Available in $data:
     *   id, name, username, email, password, block, sendEmail,
     *   registerDate, lastvisitDate, activation, params, groups, ...
     *
     * @param Event|array $event
     * @since  1.0.0
     */
    public function onUserAfterSave($event, ?bool $isNew = null, ?bool $success = null): void
    {
        [$data, $isNew, $success] = $this->extractUserArgs($event, $isNew, $success);

        // In maintenance the account is not followed: Clear everything gives every account its
        // row when it makes the tables again.
        if (!$success || empty($data['id']) || $this->paused()) {
            return;
        }

        $userId = (int) $data['id'];

        try {
            $inserted = SyncHelper::insertAlfaUser($this->getDatabase(), $userId);
            $this->logDebug('onUserAfterSave', ($inserted ? 'Inserted' : 'Already exists') . ': user #' . $userId);
        } catch (Exception $e) {
            $this->logError('onUserAfterSave', ErrorText::of($e), ['user_id' => $userId]);
        }

        // The customer details a registration carries are not stored here: the request's raw values never reach a
        // record. Alfa's registration stores them itself, as its form validated, filtered and pruned them
        // (RegistrationModel::register()), and no other user save writes customer details.
        $this->followAccount(caller: 'onUserAfterSave', userId: $userId);
    }

    /**
     * Alfa's guided tours do not stay at home: the storefront-menu ones are built
     * entirely out of com_menus screens, and one of their steps lives inside the
     * type window's iframe. The component's own dispatcher cannot reach those pages,
     * so without this the learner meets a press step with no Next button and no way
     * on except finding the control themselves, which is exactly what the grammar
     * supplement exists to prevent.
     *
     * Cheap and quiet: skipped on our own pages (the dispatcher already did it),
     * on anything but HTML, when core's tours plugin is off, and for users with no
     * business in com_alfa. The script itself does nothing until a com_alfa tour is
     * actually running.
     *
     * The same event carries the background work's kicks: on a
     * storefront page, kickFromStorefront(); on any administrator page, Alfa
     * Commerce's own included, for a user who manages it, kickFromAdministrator()
     * (9.44: an open staff page keeps the work going). Each costs one read when
     * nothing is due or remains.
     *
     *
     * @since  2.0.0
     */
    public function onBeforeCompileHead(): void
    {
        try {
            $app = Factory::getApplication();

            if (!$app instanceof CMSWebApplicationInterface || $app->getInput()->getCmd('format', 'html') !== 'html') {
                return;
            }

            $document = $app->getDocument();

            if (!$document instanceof HtmlDocument) {
                return;
            }

            if ($app->isClient('site')) {
                $this->kickFromStorefront($document);

                return;
            }

            if (!$app->isClient('administrator')) {
                return;
            }

            $user = $app->getIdentity();

            if (!$user || $user->guest || !$user->authorise('core.manage', 'com_alfa')) {
                return;
            }

            $this->kickFromAdministrator($document);

            if ($app->getInput()->getCmd('option', '') !== 'com_alfa' && PluginHelper::isEnabled('system', 'guidedtours')) {
                TourHelper::attachGrammar($document);
            }
        } catch (Throwable) {
            // Tour polish and the kicks never cost a page.
        }
    }

    /**
     * The storefront kick: one due read; when work is due, the page that takes the page gate (30 s)
     * carries the registered kick script, which POSTs once after the page has loaded to the guest endpoint. Nothing
     * about the queue is in the page. Alfa Commerce's own pages kick through the bell instead. During maintenance it
     * reads nothing and kicks nothing ({@see self::paused()}).
     *
     * @param HtmlDocument $document The page.
     *
     * @since  2.2.0
     */
    private function kickFromStorefront(HtmlDocument $document): void
    {
        if ($this->paused() || !Runner::due() || !Runner::openGate(gate: Runner::GATE_PAGE, seconds: Runner::PAGE_GATE_SECONDS)) {
            return;
        }

        $document->addScriptOptions('com_alfa.runner', ['url' => Uri::root(true) . '/index.php?option=com_alfa&task=runner.kick&format=raw']);
        $assets = $document->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_alfa');
        $assets->useScript('com_alfa.site.runner-kick');
    }

    /**
     * The staff kick: on an administrator page of a user who manages Alfa Commerce,
     * one read of the remaining work (Runner::remains(): what is due, and a job another worker holds now); when work
     * remains, the registered script POSTs to the staff tick after the page has loaded, the session token in the body
     * (the address carries no token), and again after Runner::STAFF_REPEAT_MS for as long as the tick's answer says
     * work remains and the page is shown, at most Runner::STAFF_REPEAT_CAP_SECONDS. When nothing is due but a job
     * starts within that stretch (Runner::startsIn()), the first tick waits for its start, and a tick that leaves
     * nothing due says when the next waiting job starts, so the page asks again then (Runner::kickDelayMs()). An open
     * staff page so keeps the work going: a job started from Tools runs to its end with no click. During maintenance it
     * reads nothing and kicks nothing.
     *
     * @param HtmlDocument $document The page.
     *
     * @since  2.2.0
     */
    private function kickFromAdministrator(HtmlDocument $document): void
    {
        if ($this->paused()) {
            return;
        }

        // Nothing to do now: a job that starts while the page stays open (a check gathering a burst of changes) has
        // the page ask at its start instead, so it runs on time with no cron.
        $remains = Runner::remains();
        $delay = Runner::kickDelayMs(remains: $remains, startsIn: $remains ? null : Runner::startsIn());

        if ($delay === null) {
            return;
        }

        $document->addScriptOptions('com_alfa.runner', [
            'startInMs' => $delay,
            'url' => Uri::base(true) . '/index.php?option=com_alfa&task=runner.tick&format=raw', 'token' => Session::getFormToken(),
            'header' => RunnerTrigger::REMAINS_HEADER, 'pauseMs' => Runner::STAFF_REPEAT_MS, 'capMs' => Runner::STAFF_REPEAT_CAP_SECONDS * 1000,
            // A tick that leaves nothing due but a job starting soon says when; the page asks again then.
            'startsHeader' => RunnerTrigger::STARTS_HEADER,
            // The Dashboard's background-work card, drawn again after each tick while it is on the page.
            'cardUrl' => Uri::base(true) . '/index.php?option=com_alfa&task=tasks.backgroundCard',
        ]);
        $assets = $document->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_alfa');
        $assets->useScript('com_alfa.admin.runner-kick');
    }

    /**
     * Joomla's System - Page Cache, the serving side: it asks on a guest's GET, before the component runs,
     * whether to use its cache. Not for the cart page, nor for a visitor with a cart ({@see self::sharesNoPage()}): a
     * page stored for another visitor is not served to them, and nothing of theirs is stored.
     *
     * @param SetCachingEvent $event Joomla's question; false answers "no caching".
     *
     * @since  2.2.0
     */
    public function onPageCacheSetCaching(SetCachingEvent $event): void
    {
        if ($this->sharesNoPage()) {
            $event->addResult(false);
        }
    }

    /**
     * Joomla's System - Page Cache, the storing side: it asks after the page is drawn whether to keep it out of
     * its cache. The same rule as the serving side, read again: what the visitor holds now.
     *
     * @param IsExcludedEvent $event Joomla's question; true answers "excluded".
     *
     * @since  2.2.0
     */
    public function onPageCacheIsExcluded(IsExcludedEvent $event): void
    {
        if ($this->sharesNoPage()) {
            $event->addResult(true);
        }
    }

    /**
     * Whether this request's page is the visitor's own and must never be shared through Joomla's page cache: the cart
     * view (any of its addresses and layouts, the cart and the checkout form), the customer's own orders (the orders
     * and order views, an order's document), or a visitor whose session keeps
     * checkout details typed into that form, or a pricing context a site's own code set for this visitor (the session's
     * alfa.currency_id or alfa.location_id, PriceContext::fromSession(): every price on the page is figured for this
     * visitor), or whose browser owns a guest cart with lines (the cart module on every page shows them). Any other
     * page of a visitor with no cart stays cached. When the cart cannot be read, the page is not shared.
     *
     * @since  2.2.0
     */
    private function sharesNoPage(): bool
    {
        try {
            $app = $this->getApplication();

            // Joomla's page cache keeps the pages of web requests alone.
            if (!$app instanceof CMSWebApplicationInterface) {
                return false;
            }

            $input = $app->getInput();

            // The cart view, the customer's own orders (My orders and an order's page) and an order's document: answers
            // of one visitor at addresses every visitor shares.
            if ($input->getCmd('option') === 'com_alfa'
                && (\in_array($input->getCmd('view'), ['cart', 'orders', 'order'], true) || $input->getCmd('task') === 'order.document')) {
                return true;
            }

            if (!empty($app->getUserState('com_alfa.cart.form_data'))) {
                return true;
            }

            $session = $app->getSession();

            if ((int) $session->get('alfa.currency_id', 0) > 0 || (int) $session->get('alfa.location_id', 0) > 0) {
                return true;
            }

            // The browser's own key, read as the cart reads it; without one the visitor has no guest cart.
            $key = (string) $input->cookie->get(RecognizeKey::COOKIE, '');

            if (!CartOwner::isWellFormedKey($key)) {
                return false;
            }

            $db = $this->getDatabase();

            return (bool) $db->setQuery(
                $db->getQuery(true)
                    ->select('1')
                    ->from($db->quoteName('#__alfa_cart', 'c'))
                    ->join('INNER', $db->quoteName('#__alfa_cart_items', 'i'), $db->quoteName('i.id_cart') . ' = ' . $db->quoteName('c.id'))
                    ->where($db->quoteName('c.recognize_key') . ' = :key')
                    ->where($db->quoteName('c.id_customer') . ' = 0')
                    ->bind(':key', $key),
                0,
                1,
            )->loadResult();
        } catch (Throwable $e) {
            $this->logError(__FUNCTION__, 'the cart could not be read, the page is kept out of the page cache: ' . $e::class . ': ' . ErrorText::of($e));

            return true;
        }
    }

    /**
     * The API's recovery tick: one due read per API request; when work is due, the request that takes
     * the API gate (5 s) ticks after its response: 1,000 ms where the server can finish the response first, 250 ms
     * inline where it cannot. Never under a lock or in a transaction (Runner::tick() refuses), and never during
     * maintenance.
     *
     * @since  2.2.0
     */
    public function onAfterRespond(): void
    {
        try {
            if (!Factory::getApplication()->isClient('api') || $this->paused() || !Runner::due() || !Runner::openGate(gate: Runner::GATE_API, seconds: Runner::ENDPOINT_GAP_SECONDS)) {
                return;
            }

            RunnerTrigger::afterResponse(trigger: 'api', budgetMs: Runner::TICK_MS, inlineMs: Runner::API_INLINE_MS);
        } catch (Throwable) {
            // The API's answer is already sent: its tick never costs it.
        }
    }

    /**
     * Draw the codes of a product's own texts and of the sections of its page ({@see TextVariables::prepareItem()}).
     *
     * @param ContentPrepareEvent $event The text being prepared, with its context.
     *
     * @since  3.0.0
     */
    public function onContentPrepare(ContentPrepareEvent $event): void
    {
        TextVariables::prepareItem(item: $event->getItem(), context: (string) $event->getContext());
    }

    /**
     * The shop's products, categories and manufacturers as tabs of the editor's Link window (TinyMCE's Link, then
     * Browse), after Joomla's articles, contacts and menu items, as Joomla's article button offers its tab: each tab
     * lists its records in the list's modal layout, and a click puts the record's link in the window's address box
     * ({@see EditorLinks}). No editor button is added. Offered in the administrator only, to a user who may manage Alfa
     * Commerce, each tab to a user who may open its list (an editor who may see the products but not the manufacturers
     * has the Product tab alone); none while Alfa Commerce is in maintenance, when its screens are shut. A failure leaves
     * the window without the tabs and is logged; the editor still opens.
     *
     * @param EditorButtonsSetupEvent $event The editor's buttons being set up.
     *
     * @since  3.0.0
     */
    public function onEditorButtonsSetup(EditorButtonsSetupEvent $event): void
    {
        try {
            $app = $this->getApplication();

            if (!$app instanceof CMSWebApplicationInterface || !$app->isClient('administrator') || $this->paused()) {
                return;
            }

            $user = $app->getIdentity();
            $document = $app->getDocument();

            if (!$user instanceof User || !$document instanceof HtmlDocument || !$user->authorise('core.manage', 'com_alfa')) {
                return;
            }

            $this->loadLanguage();
            $providers = [];

            foreach (EditorLinks::SOURCES as $key => $source) {
                if (AlfaHelper::mayOpenScreen(view: $source['view'], user: $user)) {
                    $providers[$key] = [
                        'title' => Text::_($source['title']),
                        'icon' => $source['icon'],
                        'src' => EditorLinks::pickerAddress(view: $source['view']),
                        'select' => 'content',
                    ];
                }
            }

            if ($providers !== []) {
                $document->addScriptOptions('editor-link-providers', $providers, true);
            }
        } catch (Throwable $e) {
            $this->logError(__FUNCTION__, 'The shop\'s tabs were left out of the editor\'s Link window: ' . ErrorText::of(failure: $e));
        }
    }

    /**
     * Before Joomla routes the request. On the site, a provider's webhook in its plain address is
     * marked as one ({@see self::markProviderWebhook()}). On the administrator client, Alfa's
     * guided-tour texts, com_alfa.tours.ini, are loaded for a signed-in user: Joomla's tour loader
     * looks for one file per tour, so Alfa loads its one file here, the first event that knows the
     * user's language, before the header's tour menu, the Guided Tours screens and the tour runner's
     * JSON request read the texts.
     *
     * @since  2.1.2
     */
    public function onAfterInitialise(): void
    {
        $app = Factory::getApplication();

        if ($app->isClient('site')) {
            $this->markProviderWebhook(input: $app->getInput());

            return;
        }

        if (!$app->isClient('administrator')) {
            return;
        }

        $user = $app->getIdentity();

        if (!$user || $user->guest) {
            return;
        }

        $app->getLanguage()->load('com_alfa.tours', JPATH_ADMINISTRATOR);
    }

    /**
     * A provider's server calling a webhook in its plain address, index.php?option=com_alfa with
     * task=payment.webhook or task=shipment.webhook (the address HasTransportUrlsTrait::webhookUrlFor()
     * builds), names no language and asks for no page. It is marked so here, before Joomla routes it,
     * through the two switches Joomla itself reads: nolangfilter, on which the language filter takes
     * the site's default language instead of redirecting a GET to a language prefix, and the raw
     * format, because Joomla's SEF plugin redirects HTML pages only. The controller then answers a GET
     * as it answers a POST, with the plugin's own status and body, so a provider that checks the
     * address with a GET and does not follow redirects reaches the plugin. An address registered in
     * the routed form names its language and is left as it is.
     *
     * The task's suffix is read first, so an ordinary request of the component (the cart's own
     * requests among them) loads neither family's plugin base to compare one string.
     *
     * @param \Joomla\Input\Input $input The request.
     *
     * @since  2.2.1
     */
    private function markProviderWebhook(\Joomla\Input\Input $input): void
    {
        $task = $input->getCmd('task', '');

        if (
            $input->getCmd('option') !== 'com_alfa'
            || !str_ends_with($task, '.webhook')
            || !\in_array($task, [PaymentsPlugin::webhookTask(), ShipmentsPlugin::webhookTask()], true)
        ) {
            return;
        }

        $input->set('nolangfilter', 1);
        $input->set('format', 'raw');
    }

    /**
     * Redirects the stock com_users registration page to our com_alfa one.
     * Login, profile, MFA (methods/method/captive), reset and remind are NOT touched.
     *
     * @since  1.0.1
     */
    public function onAfterRoute(): void
    {
        $app = Factory::getApplication();
        $input = $app->getInput();

        // Maintenance (Clear everything): a request of an Alfa module or Alfa plugin through
        // com_ajax is answered 503 (the module's own page is left out in onAfterModuleList), and
        // the administrator is told on every other screen.
        if ($input->getCmd('option') === 'com_ajax' && $this->isAlfaAjax(input: $input) && $this->paused()) {
            $this->loadLanguage();

            throw new RuntimeException(Text::_('PLG_SYSTEM_ALFASYNC_MAINTENANCE_STOREFRONT'), 503);
        }

        if ($app->isClient('administrator')) {
            $this->sayMaintenance();

            return;
        }

        if (!$app instanceof SiteApplication) {
            return;
        }

        if ($input->getCmd('option') !== 'com_users' || $input->getCmd('view') !== 'registration') {
            return;
        }

        // In maintenance Joomla's own registration page stays: the Alfa one is not served.
        if ($this->paused()) {
            return;
        }

        // Let activation and the post-submit complete screen through.
        if ($input->getCmd('task') === 'registration.activate' || $input->getCmd('layout') === 'complete') {
            return;
        }

        $url = 'index.php?option=com_alfa&view=registration';
        $return = $input->getBase64('return', '');

        if ($return !== '') {
            $url .= '&return=' . $return;
        }

        $app->redirect(Route::_($url, false));
    }

    /**
     * Called after a Joomla usergroup is saved (Users -> Groups).
     *
     * Available in $group: id, title, parent_id.
     *
     * @param Event|array $event
     * @since  1.0.0
     */
    public function onUserAfterSaveGroup($event, ?bool $isNew = null): void
    {
        [$group, $isNew] = $this->extractGroupArgs($event, $isNew);

        if (empty($group['id']) || $this->paused()) {
            return;
        }

        $groupId = (int) $group['id'];

        try {
            // Pass null -> SyncHelper reads prices_display defaults from
            // the seeded com_alfa component params via ComponentHelper.
            $inserted = SyncHelper::insertAlfaUsergroup($this->getDatabase(), $groupId);
            $this->logDebug('onUserAfterSaveGroup', ($inserted ? 'Inserted' : 'Already exists') . ': group #' . $groupId);
        } catch (Exception $e) {
            $this->logError('onUserAfterSaveGroup', ErrorText::of($e), ['group_id' => $groupId]);
        }

        // A group given another parent is followed by onContentCleanCache: the
        // users component cleans its cache after every save of a group.
    }

    /**
     * Called before a Joomla user group is deleted (Users > Groups). Joomla's group model refuses the delete when a
     * listener answers false, and shows the error set on the group's record, so the delete of a group that a rule
     * or a method would be left without is refused here, the Joomla way: the last customer group of a discount, a
     * tax, a payment method or a shipping method (RuleScopeGuard, as a category's delete is judged), and a group
     * that price rows are for. An emptied part is saved as every group, and a price row without its group would be
     * a price for every group. Joomla deletes the groups under a group with it, so they are judged with it.
     *
     * Joomla deletes the groups of a selection one by one and asks before each, so of two groups that are a rule's
     * only two the first is deleted and the second refused: the rule keeps a group either way. Joomla holds no
     * transaction over the question and its delete, so a rule saved between the two is not seen; the pickers keep a
     * deleted group on its part, so that rule does not widen either.
     *
     * A judgement that cannot be read refuses nothing: the group's rows stay, and a rule that names only a deleted
     * group reaches nobody.
     *
     * @param Event|array $event
     *
     * @since  3.0.0
     */
    public function onUserBeforeDeleteGroup($event): void
    {
        if (!$event instanceof Event || $this->paused()) {
            return;
        }

        $group = $event->getArgument('subject');
        $groupId = (int) (\is_object($group) ? ($group->id ?? 0) : (((array) $group)['id'] ?? 0));

        if ($groupId <= 0) {
            return;
        }

        try {
            $refusal = $this->groupDeleteRefusal(groupId: $groupId);
        } catch (Throwable $e) {
            $this->logError(caller: 'onUserBeforeDeleteGroup', message: ErrorText::of($e), context: ['group_id' => $groupId]);

            return;
        }

        if ($refusal === null) {
            return;
        }

        // The sentence names rules and methods by the shop's own text: escaped, since Joomla prints the error as HTML.
        if (\is_object($group) && method_exists($group, 'setError')) {
            $group->setError(htmlspecialchars($refusal, ENT_QUOTES, 'UTF-8'));
        }

        if ($event instanceof ResultAwareInterface) {
            $event->addResult(false);
        } else {
            $event->setArgument('result', array_merge((array) $event->getArgument('result', []), [false]));
        }
    }

    /**
     * Why a customer group is not deleted, or null when nothing names it alone: the rules and methods it is the
     * last group of, and the price rows that are for it, counted. The groups under it go with it, so all of them are
     * judged as one, and the refusal names them.
     *
     * @param int $groupId The group.
     *
     * @since  3.0.0
     */
    private function groupDeleteRefusal(int $groupId): ?string
    {
        // The sentences are the component's: its language file is not loaded on Joomla's Users screens.
        Factory::getApplication()->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);

        $db = TransactionState::driver(db: $this->getDatabase());
        $sentences = [];
        $under = self::groupsUnder(db: $db, groupId: $groupId);
        $groupIds = [$groupId, ...array_keys($under)];

        // The guard reads under locks, inside a transaction: this one holds only its reads.
        $db->transactionStart(true);

        try {
            RuleScopeGuard::assertScopesSurvive(db: $db, axis: RuleScopeGuard::AXIS_USERGROUP, ids: $groupIds);
        } catch (ScopeDeleteRefusedException $refused) {
            $sentences[] = $refused->plain;
        } finally {
            TransactionState::commitLevel(db: $db);
        }

        // A price row is for one group: every row that names one of these would lose its only group. One statement on
        // the rows' group index.
        $priced = $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*) AS ' . $db->quoteName('rows'))
                ->select('COUNT(DISTINCT ' . $db->quoteName('item_id') . ') AS ' . $db->quoteName('products'))
                ->from($db->quoteName('#__alfa_items_prices'))
                ->whereIn($db->quoteName('usergroup_id'), $groupIds),
        )->loadObject();

        if ((int) ($priced->rows ?? 0) > 0) {
            $sentences[] = Text::sprintf('COM_ALFA_USERGROUP_DELETE_HAS_PRICE_ROWS', (int) $priced->rows, (int) $priced->products);
        }

        if ($sentences !== [] && $under !== []) {
            $sentences[] = Text::sprintf('COM_ALFA_USERGROUP_DELETE_WITH_GROUPS_UNDER', implode(', ', $under));
        }

        return $sentences === [] ? null : implode(' ', $sentences);
    }

    /**
     * The groups under a group, which Joomla deletes with it, by name.
     *
     * @param DatabaseInterface $db The connection.
     * @param int $groupId The group.
     *
     * @return array<int, string> The names by group.
     *
     * @since  3.0.0
     */
    private static function groupsUnder(DatabaseInterface $db, int $groupId): array
    {
        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['under.id', 'under.title']))
                ->from($db->quoteName('#__usergroups', 'g'))
                ->join('INNER', $db->quoteName('#__usergroups', 'under'), $db->quoteName('under.lft') . ' > ' . $db->quoteName('g.lft')
                    . ' AND ' . $db->quoteName('under.rgt') . ' < ' . $db->quoteName('g.rgt'))
                ->where($db->quoteName('g.id') . ' = ' . $groupId)
                ->order($db->quoteName('under.lft') . ' ASC'),
        )->loadAssocList() ?: [];

        return array_combine(array_map('intval', array_column($rows, 'id')), array_column($rows, 'title'));
    }

    /**
     * Called after a Joomla usergroup is deleted (Users -> Groups). Joomla
     * removes the groups under it with it and names only the one: the price
     * display of every group that is gone goes ({@see SyncHelper::removeGoneUsergroups()}),
     * then the price index follows the groups customers hold now.
     *
     * @param Event|array $event
     *
     *
     * @since  2.0.0
     */
    public function onUserAfterDeleteGroup($event): void
    {
        [$group] = $this->extractGroupArgs(event: $event, isNew: null);

        if ((int) ($group['id'] ?? 0) <= 0 || $this->paused()) {
            return;
        }

        try {
            $removed = SyncHelper::removeGoneUsergroups(db: $this->getDatabase());
            $this->logDebug('onUserAfterDeleteGroup', 'Price display of ' . $removed . ' deleted group(s) removed');
        } catch (Throwable $e) {
            $this->logError('onUserAfterDeleteGroup', ErrorText::of($e), ['group_id' => (int) $group['id']]);
        }

        $this->followCustomerGroups(caller: 'onUserAfterDeleteGroup');
    }

    /**
     * One account was saved: when it now holds another set of pricing groups
     * than before, or a set the price index does not know yet, have the index
     * follow. A registration into the usual group, or a profile saved with the
     * same groups, costs nothing more.
     *
     * @param string $caller The handler, for the log.
     * @param int $userId The account.
     *
     *
     * @since  2.0.0
     */
    private function followAccount(string $caller, int $userId): void
    {
        $before = $this->groupSetBeforeSave[$userId] ?? null;
        unset($this->groupSetBeforeSave[$userId]);

        try {
            $index = new PriceIndexSyncService();
            $now = $index->accountGroupSet(userId: $userId);

            if ($now !== $before || !$index->holdsGroupSet(groupSet: $now)) {
                $this->followCustomerGroups(caller: $caller);
            }
        } catch (Throwable $e) {
            $this->logError(caller: $caller, message: ErrorText::of($e), context: ['user_id' => $userId]);
        }
    }

    /**
     * The groups customers hold may have changed: have the price index request
     * the sets of pricing groups they now hold that it does not know (each
     * set's price.set.prepare job prepares it) and drop the ones nobody holds. Never
     * breaks the caller's save.
     *
     * @param string $caller The handler, for the log.
     *
     *
     * @since  2.0.0
     */
    private function followCustomerGroups(string $caller): void
    {
        try {
            $requested = (new PriceIndexSyncService())->syncGroupSets();
            $this->logDebug(caller: $caller, message: 'Price index followed the customers\' groups: ' . $requested . ' set(s) requested');
        } catch (Throwable $e) {
            $this->logError(caller: $caller, message: ErrorText::of($e));
        }
    }

    /**
     * Called when a component's cache is cleaned. The users component cleans it
     * after an account is saved, deleted, blocked or activated in the back office,
     * after a group is saved (given another parent included) and after Users >
     * Batch, which places accounts in groups or takes them out without any user
     * event: have the price index follow the groups customers now hold. A group's
     * removal does not clean it; onUserAfterDeleteGroup follows that.
     *
     * @param Event|array $event
     *
     *
     * @since  2.0.0
     */
    public function onContentCleanCache($event): void
    {
        $group = $event instanceof Event
            ? (string) ($event->getArgument('defaultgroup') ?? '')
            : (string) (((array) $event)['defaultgroup'] ?? '');

        if ($group === 'com_users' && !$this->paused()) {
            $this->followCustomerGroups(caller: 'onContentCleanCache');
        }
    }

    /**
     * Called after a Joomla user is deleted: the customer's data goes and the books keep theirs
     * ({@see AccountDeletion::forget()}), the price index follows the groups, and staff hear of rules that still name
     * the account.
     *
     * @param Event|array $event
     * @since  1.0.0
     */
    public function onUserAfterDelete($event, ?bool $success = null): void
    {
        if ($event instanceof Event) {
            $user = (array) ($event->getArgument('subject') ?? $event->getArgument('0') ?? []);
            $success = (bool) ($event->getArgument('1') ?? $event->getArgument('success') ?? true);
        } else {
            $user = (array) $event;
            $success = (bool) $success;
        }

        if (!$success || empty($user['id']) || $this->paused()) {
            return;
        }

        $userId = (int) $user['id'];

        // Every step below uses the connection, so without one there is nothing to do but log it.
        try {
            $db = $this->getDatabase();
        } catch (Throwable $e) {
            $this->logError('onUserAfterDelete', ErrorText::of($e), ['user_id' => $userId]);

            return;
        }

        // The customer's own data goes, what the books keep stays: AccountDeletion is the one path. Its one
        // transaction leaves everything as it was when a statement fails, and the failure is logged.
        try {
            $done = AccountDeletion::forget(userId: $userId, name: (string) ($user['name'] ?? ''), email: (string) ($user['email'] ?? ''), db: $db);
            $this->logDebug('onUserAfterDelete', 'Customer data of deleted user #' . $userId . ' forgotten: ' . json_encode($done));
        } catch (Throwable $e) {
            $this->logError('onUserAfterDelete', ErrorText::of($e), ['user_id' => $userId]);
        }

        // The account's set of pricing groups may be held by nobody now.
        $this->followCustomerGroups(caller: 'onUserAfterDelete');

        $this->noticeAccountStillNamed(userId: $userId);
    }

    /**
     * An account was deleted that rules, methods or price rows are for. Joomla asks nobody before it deletes an
     * account (it raises onUserBeforeDelete and reads no answer), so the delete cannot be refused; the rows are kept,
     * since a rule that names only a deleted account reaches nobody and widens nothing, and staff are told which
     * rules and how many price rows now name it. Their forms list the deleted account on its part, so a later save
     * keeps the part as it is unless staff change it.
     *
     * @param int $userId The deleted account.
     *
     * @since  3.0.0
     */
    private function noticeAccountStillNamed(int $userId): void
    {
        try {
            $db = TransactionState::driver(db: $this->getDatabase());
            $named = array_column(RuleScopeGuard::named(db: $db, axis: RuleScopeGuard::AXIS_USER, ids: [$userId]), 'plainLabel');
            $rows = (int) $db->setQuery(
                $db->getQuery(true)
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__alfa_items_prices'))
                    ->where($db->quoteName('user_id') . ' = ' . $userId),
            )->loadResult();

            if ($named === [] && $rows === 0) {
                return;
            }

            NotificationHelper::push(
                'scope.account_deleted.' . $userId,
                NotificationText::of('COM_ALFA_NOTIFY_ACCOUNT_DELETED_SCOPES_TITLE', $userId),
                [
                    'severity' => 'warning',
                    'group' => NotificationHelper::GROUP_GENERAL,
                    'message' => NotificationText::of('COM_ALFA_NOTIFY_ACCOUNT_DELETED_SCOPES_MSG', $named === [] ? '-' : implode(', ', $named), $rows),
                ],
            );
        } catch (Throwable $e) {
            $this->logError(caller: 'onUserAfterDelete', message: ErrorText::of($e), context: ['user_id' => $userId, 'step' => 'scope notice']);
        }
    }

    // Content event handlers: uncomment in getSubscribedEvents() to activate

    /**
     * Called after any content item is saved: a site menu item re-checks the
     * storefront links of the setup checklist ({@see self::handleContentSave()}).
     * A content language is not a content save; see {@see self::onExtensionAfterSave()}.
     *
     * @param Event|array $event
     * @since  1.0.0
     */
    public function onContentAfterSave($event): void
    {
        // Prefer the typed accessor (Joomla\CMS\Event\Model\AfterSaveEvent::getContext());
        // fall back to positional args for legacy / generic Event dispatch.
        $context = ($event instanceof Event && method_exists($event, 'getContext'))
            ? (string) $event->getContext()
            : (string) (is_array($event) ? ($event[0] ?? '') : '');

        $this->handleContentSave($context);
    }

    /**
     * Route a content-save context to the relevant Alfa sync.
     *
     * Kept as a separate dispatcher so more contexts can be added over time
     * (each with its own guard + SyncHelper call) without touching the event
     * subscription wiring above.
     *
     * @param string $context Joomla content context, e.g. 'com_languages.language'.
     * @since  1.0.0
     */
    private function handleContentSave(string $context): void
    {
        // In maintenance nothing is followed: Clear everything makes the language tables itself.
        if (!\in_array($context, ['com_languages.language', 'com_menus.item'], true) || $this->paused()) {
            return;
        }

        switch ($context) {
            // A content language was added/edited -> (re)create the per-language
            // translation tables for every translatable Alfa entity. A language that had
            // none yet is new to the shop: its notice says what it lacks (never an error,
            // the default language shows meanwhile), read before the sync makes them.
            case 'com_languages.language':
                try {
                    $added = ContentLanguageAddedNotice::newLanguages();
                    $result = SyncHelper::syncLanguageSchema();
                    $this->logDebug('handleContentSave', 'Language schema synced: ' . count($result['tables']) . ' table(s).');
                    ContentLanguageAddedNotice::languagesAdded(codes: $added);
                    // The shop's search index holds the products' words per content language: a new build is asked
                    // when the languages changed, which its job reads.
                    WordIndex::requestBuild();
                    // The countries and regions are named in a language just added: its names are downloaded once,
                    // in the background, and its order of the places is made there too.
                    PlaceImport::oweNamesFor(suffixes: $added);
                    (new PlaceOrder(db: Factory::getContainer()->get('DatabaseDriver')))->oweUnbuilt();
                } catch (Throwable $e) {
                    $this->logError('handleContentSave', ErrorText::of($e), ['context' => $context]);
                }

                // Which language the shop keeps its texts under follows the content languages published, which a
                // step of the setup checklist reads.
                $this->invalidateSetup('content language saved');
                break;

                // A site menu item changed -> a storefront link may have (dis)appeared,
                // which the setup checklist's `storefront.menu` detector watches.
            case 'com_menus.item':
                $this->invalidateSetup('menu item saved');
                break;

                // Future: add more content contexts that should trigger a sync here.
        }
    }

    /**
     * Called after any content item is deleted. Storefront menu items: removing the shop
     * or cart link must un-tick the setup checklist. Content languages: the notice of
     * a language that is no longer one resolves ({@see ContentLanguageAddedNotice::languagesRemoved()}),
     * and the checklist's content language step is read again.
     *
     * @param Event|array $event
     * @since  2.0.0
     */
    public function onContentAfterDelete($event): void
    {
        $context = ($event instanceof Event && method_exists($event, 'getContext'))
            ? (string) $event->getContext()
            : (string) (is_array($event) ? ($event[0] ?? '') : '');

        if ($context === 'com_menus.item' && !$this->paused()) {
            $this->invalidateSetup('menu item deleted');
        }

        if ($context === 'com_languages.language' && !$this->paused()) {
            ContentLanguageAddedNotice::languagesRemoved();
            // A language no longer one leaves the shop's search index at its next build.
            WordIndex::requestBuild();
            $this->invalidateSetup('content language deleted');
        }
    }

    /**
     * Called after an extension row is saved. Two saves flip setup detectors or cards
     * without touching any Alfa table: saving an Alfa plugin, its enabled state or Access
     * among what changes (its own setup rows and cards, and the correctness join in the
     * payments and shipping checks), and saving
     * com_alfa's own Options (store identity, default currency, media location).
     *
     * Languages: Content Languages announces its saves here too (com_languages
     * LanguageModel: onExtensionAfterSave, never onContentAfterSave): a content
     * language added or edited gets its #__alfa_*_<langtag> tables, through the same
     * routine the installer and the admin "Resync languages" button use.
     *
     * @param Event|array $event
     * @since  2.0.0
     */
    public function onExtensionAfterSave($event): void
    {
        if ($event instanceof Event) {
            $context = method_exists($event, 'getContext')
                ? (string) $event->getContext()
                : (string) ($event->getArgument('context') ?? $event->getArgument('0') ?? '');
            $item = method_exists($event, 'getItem')
                ? $event->getItem()
                : ($event->getArgument('subject') ?? $event->getArgument('1') ?? null);
        } else {
            $context = (string) ($event[0] ?? '');
            $item = $event[1] ?? null;
        }

        if ($context === 'com_languages.language') {
            $this->handleContentSave($context);

            return;
        }

        if (!\in_array($context, ['com_config.component', 'com_plugins.plugin'], true) || $this->paused()) {
            return;
        }

        if ($context === 'com_config.component') {
            $component = (string) ($item->element ?? $item->name ?? '');

            if ($component === 'com_alfa') {
                $this->invalidateSetup('com_alfa options saved');

                // Online sales or the missing translation rule changed: the one rule of every write of the Options
                // for the stored guest pages (ComponentOptions::followStoredPages()). Joomla's Options save writes the
                // row itself, not through ComponentOptions::write(), so this save asks it here, with the Options it
                // found before.
                if ($this->alfaOptionsBeforeSave !== null) {
                    $after = (new Registry((string) ($item->params ?? '{}')))->toArray();
                    ComponentOptions::followStoredPages(
                        before: $this->alfaOptionsBeforeSave,
                        after: $after,
                    );
                    $this->followStockSettings(before: $this->alfaOptionsBeforeSave, after: $after);
                    $this->followSearchSettings(before: $this->alfaOptionsBeforeSave, after: $after);
                    $this->followCategoryRule(before: $this->alfaOptionsBeforeSave, after: $after);
                    // What makes a product new: the products whose prices it moves are owed to the catalogue job.
                    PriceIndexSyncService::followNewProductSettings(before: $this->alfaOptionsBeforeSave, after: $after);
                }

                $this->alfaOptionsBeforeSave = null;
            }

            // The guest group, or the group new accounts are placed in, may be another one.
            // This request read the options before they were saved: it takes the saved
            // ones, so the sets requested are those of the options as they are now.
            if ($component === 'com_users') {
                ComponentHelper::getComponent('com_users')->setParams(new Registry($item->params ?? '{}'));
                $this->followCustomerGroups(caller: 'onExtensionAfterSave');
            }

            return;
        }

        // com_plugins.plugin
        $this->invalidateForExtensions(ids: [(int) ($item->extension_id ?? 0)], how: 'saved');
        // An alfa plugin keeps its consumer row of the shop's changes and its declared background work as it is now.
        PluginFollower::follow(extensionIds: [(int) ($item->extension_id ?? 0)]);
    }

    /**
     * The search settings saved with other values: what the shop's search covers changed, so the shop's search index
     * is asked to write every product's words again in the background (its job begins a new build for the settings,
     * WordIndex::advance()); meanwhile every product is found by the words it has. Never breaks the save: a job that
     * cannot be queued is logged, and the job's own hourly span begins it.
     *
     * @param array $before The Options before the save.
     * @param array $after The Options saved.
     *
     * @since  3.0.0
     */
    private function followSearchSettings(array $before, array $after): void
    {
        $changed = false;

        foreach (self::SEARCH_SETTINGS as $key) {
            $changed = $changed || (string) ($before[$key] ?? '') !== (string) ($after[$key] ?? '');
        }

        if ($changed) {
            WordIndex::requestBuild();
        }
    }

    /**
     * Products of an unpublished category saved with the other value (an absent one is Hidden): which products show
     * changed for every category that does not open, so an engine that keeps a copy of the catalogue is told every
     * category changed (VisibilityNotifier), and refreshes the products filed under them. Never breaks the save: the
     * notifier logs a listener's failure.
     *
     * @param array $before The Options before the save.
     * @param array $after The Options saved.
     *
     * @since  3.0.0
     */
    private function followCategoryRule(array $before, array $after): void
    {
        $shown = static fn (array $params): bool => (string) ($params[CatalogAccessPolicy::CATEGORY_RULE_OPTION] ?? '') === CatalogAccessPolicy::CATEGORY_RULE_SHOWN;

        if ($shown($before) === $shown($after)) {
            return;
        }

        try {
            // Every category, whatever its state: the two halves of the one read of the categories.
            $reach = CategoryAncestry::reach(policy: null, anyState: true);
            VisibilityNotifier::changed(categoryIds: array_keys($reach['open'] + $reach['closed']));
        } catch (Throwable $e) {
            $this->logError(caller: 'onExtensionAfterSave', message: 'the search engines were not told that Products of an unpublished category changed: ' . ErrorText::of($e));
        }
    }

    /**
     * The shop-wide stock settings saved with other values: the stock action, the backorder default or the
     * safety floor decide which combination a listing card opens on, so every product's opening combination is
     * decided again (the price index reads its row by it; no price row is written); a failure owes every item to the
     * catalogue job instead. Never breaks the save.
     *
     * @param array $before The Options before the save.
     * @param array $after The Options saved.
     *
     * @since  3.0.0
     */
    private function followStockSettings(array $before, array $after): void
    {
        $changed = false;

        foreach (['stock_action', 'backorder', 'min_qty'] as $key) {
            $changed = $changed || (string) ($before[$key] ?? '') !== (string) ($after[$key] ?? '');
        }

        if (!$changed) {
            return;
        }

        try {
            ComponentHelper::getComponent('com_alfa')->setParams(new Registry($after));
            OpeningCombination::refreshAll();
        } catch (Throwable $e) {
            $this->logError(caller: 'onExtensionAfterSave', message: 'the opening combinations were not decided again after the stock settings changed, every item is owed: ' . ErrorText::of($e));

            // Every item owed instead: the catalogue job's writer decides the pointers of the products it writes.
            OpeningCombination::afterCommand(itemIds: [], all: true);
        }
    }

    /**
     * The extensions whose state the setup checklist or the dashboard reads: an Alfa extension (a plugin of a group
     * alfa... or of an Alfa\ namespace, a module mod_alfa..., a package pkg_alfa...;
     * {@see ClearDataExtensions::installed()}): its setup rows and cards, and the correctness join of the payments and
     * shipping checks. One of them saved from its form
     * ({@see self::onExtensionAfterSave()}), or enabled or disabled from the Plugins list
     * ({@see self::onContentChangeState()}) or from Extensions: Manage ({@see self::onExtensionChangeState()}), makes
     * the setup verdict stale, and an Alfa extension the cached cards too.
     *
     * @param list<int> $ids The extension ids.
     * @param string $how How they changed, for the debug log.
     *
     * @since  2.2.1
     */
    private function invalidateForExtensions(array $ids, string $how): void
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));

        if ($ids === []) {
            return;
        }

        try {
            if ($this->alfaExtensions(ids: $ids) !== []) {
                $this->invalidateForAlfaExtension($how);
            }
        } catch (Throwable $e) {
            $this->logError('invalidateForExtensions', ErrorText::of($e), ['ids' => $ids]);
        }
    }

    /**
     * Which of the extensions are installed Alfa extensions ({@see ClearDataExtensions::installed()}, the one answer).
     *
     * @param list<int> $ids Extension ids.
     *
     * @return list<array<string, mixed>>
     *
     * @since  2.2.1
     */
    private function alfaExtensions(array $ids): array
    {
        return ClearDataExtensions::installed(db: $this->getDatabase(), ids: $ids);
    }

    /**
     * An Alfa extension installed, updated, uninstalled, enabled, disabled or saved: the cached
     * dashboard cards and setup verdict are dropped, so its cards and setup rows are drawn, or left out, from the next
     * page on instead of when their cache expires (5 minutes, 6 hours). Never breaks the caller.
     *
     * @param string $why Log context.
     *
     * @since  2.2.1
     */
    private function invalidateForAlfaExtension(string $why): void
    {
        $this->invalidateSetup('an Alfa extension ' . $why);

        try {
            CardRegistry::invalidate();
        } catch (Throwable $e) {
            $this->logError('invalidateForAlfaExtension', ErrorText::of($e), ['why' => $why]);
        }
    }

    /**
     * After an Alfa extension is installed, updated or uninstalled: the notification that names the extensions
     * not known to work with this Alfa Commerce follows the verdict ({@see ExtensionCompatibility::notify()}): raised
     * again, unread, when an extension is newly named, brought up to date when one is no longer named,
     * withdrawn when none is left. Not while Alfa is in maintenance. Never breaks the caller.
     *
     * @since  2.2.1
     */
    private function followCompatibility(): void
    {
        if ($this->paused()) {
            return;
        }

        try {
            ExtensionCompatibility::notify();
        } catch (Throwable $e) {
            $this->logError('followCompatibility', ErrorText::of($e));
        }
    }

    /**
     * Called after records of any component changed state. A content language published
     * from the Content Languages list (its status toggle, or Publish over the selected rows)
     * announces itself here, never as a save (AdminModel::publish): it gets its
     * #__alfa_*_<langtag> tables, as a language saved in its edit form does
     * ({@see self::onExtensionAfterSave()}). A plugin enabled or disabled from the Plugins
     * list (its status toggle, or Enable / Disable over the selected rows) announces itself
     * here too, context com_plugins.plugin, the extension ids as the subject: a plugin a setup
     * detector reads makes the verdict stale, as its save does. A content language put in any
     * other state makes the setup checklist stale, as its content language step reads the
     * languages published. Any other record changes nothing.
     *
     * @param Event|array $event
     * @since  2.1.0
     */
    public function onContentChangeState($event): void
    {
        if ($event instanceof Event) {
            $context = method_exists($event, 'getContext')
                ? (string) $event->getContext()
                : (string) ($event->getArgument('context') ?? $event->getArgument('0') ?? '');
            $value = method_exists($event, 'getValue')
                ? (int) $event->getValue()
                : (int) ($event->getArgument('value') ?? $event->getArgument('2') ?? 0);
            $pks = method_exists($event, 'getPks')
                ? (array) $event->getPks()
                : (array) ($event->getArgument('subject') ?? $event->getArgument('1') ?? []);
        } else {
            $context = (string) ($event[0] ?? '');
            $value = (int) ($event[2] ?? 0);
            $pks = (array) ($event[1] ?? []);
        }

        if ($context === 'com_languages.language' && $value === 1) {
            $this->handleContentSave($context);
        } elseif ($context === 'com_languages.language' && !$this->paused()) {
            // Unpublished, archived or trashed: no longer a content language the shop can keep its texts under.
            $this->invalidateSetup('content language state changed');
        }

        if ($context === 'com_plugins.plugin' && $pks !== [] && !$this->paused()) {
            $this->invalidateForExtensions(ids: array_map('intval', $pks), how: $value === 1 ? 'enabled' : 'disabled');
            // A consumer plugin enabled delivers again with its topics; disabled, its row is paused and keeps what waits.
            // Its declared background work runs again when it is enabled and waits while it is disabled.
            PluginFollower::follow(extensionIds: array_map('intval', $pks));
        }
    }

    /**
     * Called before extensions are enabled or disabled from Extensions: Manage (com_installer's ManageModel::publish(),
     * context com_installer.manage, the extension ids as the subject; Joomla announces it before it stores each one).
     * An Alfa extension among them drops the cached dashboard cards and setup verdict, which the next
     * page computes from the stored state, as the Plugins list's switch does.
     *
     * @param Event $event Joomla's BeforeChangeStateEvent.
     *
     * @since  2.2.1
     */
    public function onExtensionChangeState(Event $event): void
    {
        $context = (string) ($event->getArgument('context') ?? $event->getArgument('0') ?? '');
        $pks = (array) ($event->getArgument('subject') ?? $event->getArgument('1') ?? []);
        $value = (int) ($event->getArgument('value') ?? $event->getArgument('2') ?? 0);

        if ($context !== 'com_installer.manage' || $pks === []) {
            return;
        }

        $this->invalidateForExtensions(ids: array_map('intval', $pks), how: ($value === 1 ? 'enabled' : 'disabled') . ' in Extensions: Manage');
        // The declared background work of an alfa plugin waits while it is disabled and runs again once it is enabled.
        PluginFollower::switching(extensionIds: array_map('intval', $pks), enabled: $value === 1);
    }

    /**
     * Called when com_guidedtours records a per-user tour outcome (completed,
     * skipped, delayed). Only OUR tours matter: the setup card renders its
     * tour-first buttons from that state, so the cached verdict must re-derive.
     *
     * @param Event|array $event
     * @since  2.0.0
     */
    public function onAfterTourSaveUserState($event): void
    {
        try {
            $tourId = 0;

            if ($event instanceof Event) {
                $tourId = (int) ($event->getArgument('tourId') ?? $event->getArgument('0') ?? 0);
            } elseif (is_array($event)) {
                $tourId = (int) ($event[0] ?? 0);
            }

            if ($tourId <= 0 || $this->paused()) {
                return;
            }

            $db = $this->getDatabase();
            $uid = (string) $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('uid'))
                    ->from($db->quoteName('#__guidedtours'))
                    ->where($db->quoteName('id') . ' = ' . $tourId),
            )->loadResult();

            if (str_starts_with($uid, 'com_alfa.')) {
                $this->invalidateSetup('tour state saved: ' . $uid);
            }
        } catch (Throwable $e) {
            $this->logError('onAfterTourSaveUserState', ErrorText::of($e));
        }
    }

    /**
     * Drop the cached setup verdict; the next admin page recomputes and reconciles
     * the `alfa.setup` notification. Never breaks the caller's save.
     *
     * @param string $why Log context.
     * @since  2.0.0
     */
    private function invalidateSetup(string $why): void
    {
        try {
            SetupHelper::invalidate();
            $this->logDebug('invalidateSetup', $why);
        } catch (Throwable $e) {
            $this->logError('invalidateSetup', ErrorText::of($e), ['why' => $why]);
        }
    }

    // Maintenance (Clear everything)

    /**
     * Leave the Alfa modules out of the page while Alfa is in maintenance: each reads the Alfa
     * tables, which Clear everything is removing and making again. A page without one is not
     * asked about maintenance at all.
     *
     * @param AfterModuleListEvent $event The module list event.
     *
     * @since  2.1.0
     */
    public function onAfterModuleList(AfterModuleListEvent $event): void
    {
        $modules = $event->getModules();
        $isAlfa = static fn (object $module): bool => str_starts_with((string) ($module->module ?? ''), 'mod_alfa_');

        if (array_filter($modules, $isAlfa) === [] || !$this->paused()) {
            return;
        }

        $event->updateModules(array_values(array_filter($modules, static fn (object $module): bool => !$isAlfa($module))));
    }

    /**
     * Refuse a save of Alfa's Options while Clear everything has not finished (running, paused,
     * failed or stopped): the Options are part of what it resets, and a merchant who changes them in
     * between would see them replaced or would set them on a shop that is not whole. Joomla's Options
     * save stops on a false result (com_config ComponentModel::save()).
     *
     * It also keeps the Options as they were before the save, for the one rule of the stored guest pages
     * ({@see ComponentOptions::followStoredPages()}) the save after it asks: Joomla's Options save writes
     * the row itself, never through ComponentOptions::write(), which asks the rule for every other write.
     *
     * @param Event $event The save event (Joomla's BeforeSaveEvent): context, the extension table.
     *
     * @since  2.1.0
     */
    public function onExtensionBeforeSave(Event $event): void
    {
        $context = (string) ($event->getArgument('context') ?? $event->getArgument('0') ?? '');
        $item = $event->getArgument('subject') ?? $event->getArgument('1');

        if ($context !== 'com_config.component' || !\is_object($item) || (string) ($item->element ?? '') !== 'com_alfa') {
            return;
        }

        // The Options as they were before this save, for the rule the save after it asks.
        $this->alfaOptionsBeforeSave = ComponentOptions::stored();

        if (!$this->paused()) {
            return;
        }

        $this->loadLanguage();

        // The save says the table's error when a result is false.
        if (method_exists($item, 'setError')) {
            $item->setError(Text::_('PLG_SYSTEM_ALFASYNC_OPTIONS_REFUSED_MAINTENANCE'));
        }

        $event->setArgument('result', [...(array) ($event->getArgument('result') ?? []), false]);
    }

    /**
     * An Alfa plugin or package is about to be uninstalled through Joomla (Extensions > Manage, the command line,
     * or Tools > Extensions): say, in the one shared wording, that its data stays
     * ({@see AlfaInstallerGate::uninstallNotice()}), and write it to the maintenance log. Joomla's own event, which
     * cannot refuse: the uninstall always goes on. Not said for a module, Alfa Commerce, what it bundles, another
     * vendor's extension, or an extension whose data this request has just cleared.
     *
     * @param Event $event Joomla's BeforeUninstallEvent: the extension's id.
     *
     * @since  2.1.0
     */
    public function onExtensionBeforeUninstall(Event $event): void
    {
        $extensionId = (int) ($event->getArgument('eid') ?? $event->getArgument('0') ?? 0);

        // An Alfa extension: remembered, so its cards and setup rows are dropped once it is gone; after
        // the uninstall its row no longer says whose it was.
        try {
            if ($extensionId > 0 && $this->alfaExtensions(ids: [$extensionId]) !== []) {
                $this->uninstallingAlfa[$extensionId] = true;
            }
        } catch (Throwable $e) {
            $this->logError(caller: 'onExtensionBeforeUninstall', message: ErrorText::of($e));
        }

        try {
            $entry = (new ClearDataExtensions())->uninstalling(extensionId: $extensionId);

            if ($entry === null) {
                return;
            }

            $app = Factory::getApplication();
            $app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
            $notice = AlfaInstallerGate::uninstallNotice(name: (string) $entry['name'], key: (string) $entry['key']);

            if ($notice !== null) {
                $app->enqueueMessage($notice, 'warning');
            }
        } catch (Throwable) {
            // A warning only: it never stands in the way of an uninstall.
        }
    }

    /**
     * An extension installed or updated through Joomla: when it is an Alfa language pack, core's language sync names
     * the seeded records in its language and Joomla's own language of that tag is checked
     * ({@see LanguagePacks::afterInstall()}). It never fails the installation.
     *
     * @param Event $event Joomla's AfterInstallEvent or AfterUpdateEvent: the installer and the extension's id.
     *
     * @since  2.1.4
     */
    public function onExtensionAfterInstall(Event $event): void
    {
        try {
            $installer = $event->getArgument('installer');
            LanguagePacks::afterInstall(
                extensionId: (int) $event->getArgument('eid'),
                manifest:    $installer instanceof Installer ? $installer->getManifest() : null,
            );
        } catch (Throwable $e) {
            $this->logError(caller: 'onExtensionAfterInstall', message: ErrorText::of($e));
        }

        // An Alfa extension installed or updated: its cards and setup rows are drawn from the next page on,
        // and the compatibility notice follows its manifest (raised again when it is newly named).
        try {
            $extensionId = (int) $event->getArgument('eid');

            if ($extensionId > 0 && $this->alfaExtensions(ids: [$extensionId]) !== []) {
                $this->invalidateForAlfaExtension('installed or updated');
                $this->followCompatibility();
                // An alfa plugin installed or updated: its consumer row and its declared background work as it is now.
                PluginFollower::follow(extensionIds: [$extensionId]);
            }
        } catch (Throwable $e) {
            $this->logError(caller: 'onExtensionAfterInstall', message: ErrorText::of($e));
        }
    }

    /**
     * An extension uninstalled through Joomla: when it was an Alfa extension
     * ({@see self::onExtensionBeforeUninstall()} remembered it) and it is gone, the cached dashboard cards and setup
     * verdict are dropped, so its cards and setup rows are no longer drawn, and the compatibility notice follows. It
     * never fails the uninstall.
     *
     * @param Event $event Joomla's AfterUninstallEvent: the installer, the extension's id and whether it was removed.
     *
     * @since  2.2.1
     */
    public function onExtensionAfterUninstall(Event $event): void
    {
        $extensionId = (int) ($event->getArgument('eid') ?? 0);

        if (!isset($this->uninstallingAlfa[$extensionId])) {
            return;
        }

        unset($this->uninstallingAlfa[$extensionId]);

        if (!$event->getArgument('removed')) {
            return;
        }

        $this->invalidateForAlfaExtension('uninstalled');
        $this->followCompatibility();
        // A consumer plugin removed takes its consumer row and what it was owed with it; a plugin's declared work is
        // closed: what waits is cancelled, what failed or is held stays for staff.
        PluginFollower::forgetMissing();
    }

    /**
     * Whether Alfa is in maintenance, which every handler that works on the Alfa tables asks
     * first ({@see MaintenanceState}).
     *
     * @since  2.1.0
     */
    private function paused(): bool
    {
        return MaintenanceState::active();
    }

    /**
     * Whether a com_ajax request is one of an Alfa module (`module=alfa_...`) or of a plugin of an
     * Alfa group (`group=alfa...`).
     *
     * @param \Joomla\Input\Input $input The request.
     *
     * @since  2.1.0
     */
    private function isAlfaAjax(\Joomla\Input\Input $input): bool
    {
        return str_starts_with($input->getCmd('module', ''), 'alfa_')
            || str_starts_with($input->getCmd('group', ''), 'alfa');
    }

    /**
     * Tell an administrator who manages Alfa, on every screen that is not Alfa's own, that Alfa
     * is in maintenance and where Clear everything stopped. Alfa's screens say it themselves.
     *
     * @since  2.1.0
     */
    private function sayMaintenance(): void
    {
        try {
            $app = Factory::getApplication();

            if ($app->getInput()->getCmd('format', 'html') !== 'html' || $app->getInput()->getCmd('option', '') === 'com_alfa') {
                return;
            }

            $user = $app->getIdentity();

            if (!$user || $user->guest || !$user->authorise('core.manage', 'com_alfa') || !$this->paused()) {
                return;
            }

            $state = MaintenanceState::current() ?? [];
            $phase = (string) ($state['phase'] ?? '');
            $this->loadLanguage();

            // The step and the reason (a database message, a server path) only for those who may
            // clear Alfa data; everyone else is told that Alfa is in maintenance, and no more.
            if (!FactoryReset::permitted(user: $user)) {
                $app->enqueueMessage(Text::_('PLG_SYSTEM_ALFASYNC_MAINTENANCE_NOTICE_PLAIN'), 'warning');

                return;
            }

            $app->enqueueMessage(
                Text::sprintf(
                    match ($phase) {
                        'failed' => 'PLG_SYSTEM_ALFASYNC_MAINTENANCE_NOTICE_FAILED',
                        'paused' => 'PLG_SYSTEM_ALFASYNC_MAINTENANCE_NOTICE_PAUSED',
                        default => 'PLG_SYSTEM_ALFASYNC_MAINTENANCE_NOTICE',
                    },
                    Text::_('PLG_SYSTEM_ALFASYNC_CLEAR_STEP_' . strtoupper((string) ($state['step'] ?? ''))),
                    htmlspecialchars((string) ($state['error'] ?? ''), ENT_QUOTES, 'UTF-8'),
                ) . ' ' . Text::_('PLG_SYSTEM_ALFASYNC_MAINTENANCE_NOTICE_LINK'),
                $phase === 'failed' ? 'error' : 'warning',
            );
        } catch (Throwable) {
            // The notice never costs a page.
        }
    }

    // Admin menu handlers

    /**
     * Hide the com_alfa "Tools" and "Background" admin menu items from users without `alfa.tools`.
     * Cosmetic only: the views and their controllers enforce the same permission.
     *
     * Flagging an item with menu_show=0 makes Joomla's CssMenu drop it.
     *
     * @param PreprocessMenuItemsEvent $event The admin-menu preprocess event.
     *
     *
     * @since  1.0.0
     */
    public function onPreprocessMenuItems(PreprocessMenuItemsEvent $event): void
    {
        if ($event->getContext() !== 'com_menus.administrator.module') {
            return;
        }

        // Permitted users keep the item; resolve the permission once.
        $canSeeTools = Factory::getApplication()->getIdentity()->authorise('alfa.tools', 'com_alfa');

        if ($canSeeTools) {
            return;
        }

        foreach ($event->getItems() as $item) {
            $link = (string) $item->link;
            $isToolsMenuItem = str_contains($link, 'option=com_alfa') && (str_contains($link, 'view=tools') || str_contains($link, 'view=tasks'));

            if ($isToolsMenuItem) {
                $item->getParams()->set('menu_show', 0);
            }
        }
    }

    // Argument extraction helpers

    /**
     * Extracts [userData, isNew, success] from a typed Event or legacy array call.
     *
     * @return array{0: array, 1: bool, 2: bool}
     * @since  1.0.0
     */
    private function extractUserArgs($event, ?bool $isNew, ?bool $success): array
    {
        if ($event instanceof Event) {
            $data = (array) ($event->getArgument('subject') ?? $event->getArgument('0') ?? []);
            $isNew = (bool) ($event->getArgument('1') ?? $event->getArgument('isNew') ?? false);
            $success = (bool) ($event->getArgument('2') ?? $event->getArgument('success') ?? true);
        } else {
            $data = (array) $event;
            $isNew = (bool) $isNew;
            $success = (bool) $success;
        }

        return [$data, $isNew, $success];
    }

    /**
     * Extracts [groupData, isNew] from a typed Event or legacy array call.
     *
     * @return array{0: array, 1: bool}
     * @since  1.0.0
     */
    private function extractGroupArgs($event, ?bool $isNew): array
    {
        if ($event instanceof Event) {
            $group = (array) ($event->getArgument('subject') ?? $event->getArgument('0') ?? []);
            $isNew = (bool) ($event->getArgument('1') ?? $event->getArgument('isNew') ?? false);
        } else {
            $group = (array) $event;
            $isNew = (bool) $isNew;
        }

        return [$group, $isNew];
    }

    // Database helper

    /**
     * Returns the DB driver. Prefers the injected $this->db (Joomla 4.2+).
     *
     * @return \Joomla\Database\DatabaseInterface
     * @since  1.0.0
     */
    private function getDatabase()
    {
        if (isset($this->db)) {
            return $this->db;
        }

        return Factory::getContainer()->get('DatabaseDriver');
    }

    // Logging

    private function logError(string $caller, string $message, array $context = []): void
    {
        $this->writeLog(Log::ERROR, $caller, $message, $context);
    }

    private function logDebug(string $caller, string $message): void
    {
        if (!(bool) $this->params->get('debug_log', 0)) {
            return;
        }

        $this->writeLog(Log::DEBUG, $caller, $message);
    }

    private function writeLog(int $level, string $caller, string $message, array $context = []): void
    {
        Log::addLogger(['text_file' => 'alfa_sync.php'], Log::ALL, ['alfa_sync']);

        $ctx = empty($context) ? '' : ' | ' . json_encode($context);
        Log::add('[' . $caller . '] ' . $message . $ctx, $level, 'alfa_sync');
    }

    /**
     * A server error of the request (an uncaught throwable that is not a 4xx; on the REST API one answered 500): one
     * line in Alfa Commerce's error log ({@see ErrorRecorder}), the reference in a response header, and the error the
     * page shows replaced by a sentence with that reference, the original chained to it as its cause; a Super User
     * reads the failure's own text under the reference (cleaned by {@see ErrorText}), because the person who can fix
     * the shop should not have to open the log for the reason, while a visitor is told nothing of the inside. The
     * status stays the error's own 5xx (500 for any other code). A REST API answer Joomla's JSON:API handlers give keeps its own
     * sentence and status, with the header ({@see ErrorRecorder::keepsAnswer()}). A 4xx is Joomla's own and is left as
     * it is. Nothing is retried and nothing is held back from the log; a failure here never changes the page.
     *
     * @param ErrorEvent $event The application's error event.
     *
     * @since  3.0.0
     */
    public function onError(ErrorEvent $event): void
    {
        try {
            $error = $event->getError();
            $app = $event->getApplication();

            if (!$app instanceof CMSApplicationInterface || !ErrorRecorder::isServerError(error: $error, app: $app)) {
                return;
            }

            $reference = ErrorRecorder::reference();
            ErrorRecorder::record(error: $error, app: $app, reference: $reference);

            if ($app instanceof WebApplicationInterface) {
                $app->setHeader(ErrorRecorder::HEADER, $reference, true);
            }

            if (ErrorRecorder::keepsAnswer(error: $error, app: $app)) {
                return;
            }

            $this->loadLanguage();

            $identity = $app->getIdentity();
            $sentence = $identity !== null && $identity->authorise('core.admin')
                ? Text::sprintf('PLG_SYSTEM_ALFASYNC_ERROR_REFERENCE_REASON', $reference, ErrorText::of($error))
                : Text::sprintf('PLG_SYSTEM_ALFASYNC_ERROR_REFERENCE', $reference);

            $event->setError(new RuntimeException($sentence, ErrorRecorder::status(error: $error), $error));
        } catch (Throwable) {
            // The error page is Joomla's own, as if this listener were not there.
        }
    }
}
