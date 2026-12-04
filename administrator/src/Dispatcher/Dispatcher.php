<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Dispatcher;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\DisplayController;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Dialogs;
use Alfa\Component\Alfa\Administrator\Helper\IntegrityHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\SetupHelper;
use Alfa\Component\Alfa\Administrator\Helper\SyncHelper;
use Alfa\Component\Alfa\Administrator\Helper\TourHelper;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Service\Download\StoreProtection;
use Alfa\Component\Alfa\Administrator\Service\Maintenance\FactoryReset;
use Alfa\Component\Alfa\Administrator\Service\Maintenance\MaintenanceState;
use Alfa\Component\Alfa\Administrator\Service\Setup\SyncPluginState;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Dispatcher\ComponentDispatcher;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * ComponentDispatcher class for Com_Alfa, and the door of every administrator screen: a screen
 * opens only for a user holding its own Alfa permission ({@see self::checkAccess()}).
 *
 * @since  1.0.0
 */
class Dispatcher extends ComponentDispatcher
{
    /**
     * Dispatch a controller task. Redirecting the user if appropriate.
     *
     * @return void
     *
     * @since  1.0.0
     */
    public function dispatch()
    {
        $app = WebApp::of($this->app);

        // Refused before any housekeeping below runs for a request that will not be served.
        // parent::dispatch() asks again; the answer is the same.
        $this->checkAccess();

        // Maintenance (Clear everything): only the Clear everything page and its own requests are
        // served, and none of the housekeeping below runs, since it reads the Alfa tables.
        if (MaintenanceState::active()) {
            if (!$this->isMaintenanceRequest()) {
                if (
                    RequestScalar::cmd($this->input, 'format', 'html') === 'html'
                    && FactoryReset::permitted(user: $app->getIdentity())
                ) {
                    $app->redirect(Route::_('index.php?option=com_alfa&view=cleardata', false));

                    return;
                }

                throw new RuntimeException(Text::_('COM_ALFA_MAINTENANCE_ADMIN'), 503);
            }

            parent::dispatch();

            return;
        }

        // Said on every Alfa administrator page while plg_system_alfasync is off: nothing of it runs then.
        $this->warnSyncPluginOff();

        // The words of the administrator's own popup (in place of the browser's confirm() and alert()), on every Alfa
        // administrator page, for any script that asks through it; and the sentence a script says where the person
        // acted when an endpoint's answer cannot be read at all (media/js/admin/refusal.js); and the loader's name, which
        // a screen reader says while it turns (media/js/admin/alfa-core-loader.js, on many screens and fields).
        if ($app->isClient('administrator') && RequestScalar::cmd($this->input, 'format', 'html') === 'html') {
            Dialogs::strings();
            Text::script('COM_ALFA_ANSWER_UNREADABLE');
            Text::script('COM_ALFA_LOADING');
        }

        // Register the item-fields plugins' getSubscribedEvents maps (their ambient
        // events: onBeforeRender, onBeforeCompileHead, ...) with the shared
        // dispatcher through the plugin helper, on every com_alfa admin page.
        AlfaPluginHelper::get()->importGroup('alfa-item-fields');

        // Override-proof tamper banner: when the last integrity sync recorded a real
        // alarm (modified / bad signature), surface it in the admin chrome on every
        // com_alfa HTML page. Decided here (non-overridable source, signed) and read
        // from the stored verdict (no CDN call -> never blocks), so faking the Tools
        // card or overriding the notification layout still can't hide tampering.
        try {
            if (
                RequestScalar::cmd($this->input, 'format', 'html') === 'html'
                && SyncHelper::hasIntegrityAlarm()
            ) {
                // No language string (can't be silenced by a language override): the text is
                // character-encoded in IntegrityHelper, a signed source (which is checked), and
                // worded from the counts recorded with the same verdict as the notification.
                $app->enqueueMessage(
                    IntegrityHelper::alarmText(summary: IntegrityHelper::recordedSummary()),
                    'error',
                );
            }
        } catch (Throwable) {
            // Never let the tamper banner break the page.
        }

        // Ambient setup tick: one read of the KEPT checklist, owing its first run when
        // none was kept; the checklist's job judges the steps and pushes/clears the
        // `alfa.setup` notification on a real transition, never a page. Admin only:
        // this dispatcher serves the storefront too, and shoppers must never pay for
        // (or trigger) admin housekeeping.
        try {
            if (
                $app->isClient('administrator')
                && RequestScalar::cmd($this->input, 'format', 'html') === 'html'
            ) {
                SetupHelper::sync();
            }
        } catch (Throwable) {
            // Never let checklist housekeeping break the page.
        }

        // The download store's direct-download protection: said on every administrator page that
        // renders while it is not verified, unless the check is switched off in Options > Downloads
        // or the store has nothing to protect yet (no file of a product or of an order).
        // Reading it probes only when the store's path changed since the last check
        // (StoreProtection::current()); never on the storefront. A task request is left alone, so
        // the page it redirects to says it once.
        try {
            $task = strtolower(RequestScalar::cmd($this->input, 'task'));

            if (
                $app->isClient('administrator')
                && RequestScalar::cmd($this->input, 'format', 'html') === 'html'
                && ($task === '' || $task === 'display' || str_ends_with($task, '.display'))
                && StoreProtection::isOn()
                && StoreProtection::hasFiles()
            ) {
                $protection = new StoreProtection();
                $result = $protection->current();
                $warning = $protection->warning($result);

                if ($warning !== null) {
                    $app->enqueueMessage($warning, $result->state === StoreProtection::STATE_EXPOSED ? 'error' : 'warning');
                }
            }
        } catch (Throwable) {
            // Never let the protection check break the page; the Options show why it failed.
        }

        // Tour grammar supplement (Next on press steps, "Finish without saving") rides
        // with every admin HTML page (a tour runs across pages), but only while the
        // core tours plugin is there to run tours at all.
        try {
            if (
                $app->isClient('administrator')
                && RequestScalar::cmd($this->input, 'format', 'html') === 'html'
                && AlfaPluginHelper::get()->isAvailable(PluginId::from('system', 'guidedtours'))
            ) {
                TourHelper::attachGrammar($app->getDocument());
            }
        } catch (Throwable) {
            // Never let tour polish break the page.
        }

        parent::dispatch();
    }

    /**
     * Warn on an Alfa administrator page that renders while plg_system_alfasync is disabled, not installed, or enabled
     * with an Access visitors who are not logged in do not hold ({@see SyncPluginState}): what keeps a shopper with a
     * cart, or with prices of their own, from being served a page Joomla's page cache stored for another visitor, the
     * guided tours' texts and Alfa's following of Joomla's users and user groups run through it (Alfa Commerce's own
     * pages and modules that show a visitor's own data keep themselves out of the page cache without it). The link to
     * the plugin is offered only to a user who may manage plugins. Cost on every Alfa administrator HTML page: one
     * indexed read of the plugin's extension row (SyncPluginState::read(); the guest's view levels are read once per
     * request), besides the checklist's own read of its kept summary through SetupHelper::sync(); one more read, of the
     * plugin's id, only when a warning is shown.
     *
     * @since  2.1.2
     */
    private function warnSyncPluginOff(): void
    {
        try {
            $task = strtolower(RequestScalar::cmd($this->input, 'task'));

            if (
                !$this->app->isClient('administrator')
                || RequestScalar::cmd($this->input, 'format', 'html') !== 'html'
                || ($task !== '' && $task !== 'display' && !str_ends_with($task, '.display'))
            ) {
                return;
            }

            $state = SyncPluginState::read();

            if ($state === SyncPluginState::EFFECTIVE && AlfaPluginHelper::get()->isAvailable(PluginId::from('system', 'alfasync'))) {
                return;
            }

            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $id = (int) $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('extension_id'))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                    ->where($db->quoteName('element') . ' = ' . $db->quote('alfasync')),
            )->loadResult();

            $message = Text::_(match (true) {
                $id <= 0 => 'COM_ALFA_SYNC_PLUGIN_MISSING',
                $state === SyncPluginState::NOT_FOR_GUESTS => 'COM_ALFA_SYNC_PLUGIN_NOT_FOR_GUESTS',
                default => 'COM_ALFA_SYNC_PLUGIN_DISABLED',
            });

            if ($id > 0 && $this->app->getIdentity()?->authorise('core.manage', 'com_plugins')) {
                $message .= ' <a href="' . Route::_('index.php?option=com_plugins&task=plugin.edit&extension_id=' . $id) . '">'
                    . Text::_($state === SyncPluginState::NOT_FOR_GUESTS ? 'COM_ALFA_SYNC_PLUGIN_OPEN_ACCESS' : 'COM_ALFA_SYNC_PLUGIN_OPEN') . '</a>';
            }

            $this->app->enqueueMessage($message, 'warning');
        } catch (Throwable) {
            // Never let the warning break the page.
        }
    }

    /**
     * The controller for this request, and the page it renders, whenever the task it runs is
     * display.
     *
     * Judged by what BaseController::execute() will really run: the task ComponentDispatcher handed
     * over (it writes the task half of controller.task back to the input, and a request without a
     * task runs display), else the controller's default task. When that is display, the view
     * display() renders (the request's, else the controller's own) must be one the user may open,
     * however the request spelled it: a task nobody declared, a controller named without a task,
     * a controller.display.more command.
     *
     * @param string $name Controller name.
     * @param string $client Client, e.g. Administrator.
     * @param array $config Controller config.
     *
     *
     * @throws NotAllowed When the page may not be opened.
     *
     * @since  2.0.0
     */
    public function getController(string $name, string $client = '', array $config = []): BaseController
    {
        $controller = parent::getController($name, $client, $config);

        if (!$this->app->isClient('administrator')) {
            return $controller;
        }

        $task = strtolower(RequestScalar::cmd($this->input, 'task', 'display'));

        [$taskMap, $defaultView] = (fn (): array => [$this->taskMap, (string) $this->default_view])->call($controller);

        // BaseController::execute(): the task's own method, else the default task.
        if (strtolower((string) ($taskMap[$task] ?? $taskMap['__default'] ?? '')) !== 'display') {
            return $controller;
        }

        // BaseController::display(): the request's view, else the controller's default view.
        $view = RequestScalar::cmd($this->input, 'view', $defaultView);

        if (!$this->mayOpen(view: strtolower($view))) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        // A record's form is rendered only by the display controller, which refuses an id the edit task
        // did not hold; another controller's display would render it past that check.
        $layout = RequestScalar::string($this->input, 'layout');

        if (
            !$controller instanceof DisplayController
            && AlfaHelper::isRecordForm(view: strtolower($view), layout: $layout)
            && AlfaHelper::recordId(view: strtolower($view), input: $this->input) > 0
        ) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        return $controller;
    }

    /**
     * Whether the request is one Alfa serves while in maintenance: the Clear everything page, or
     * one of its requests (run, Try again, Continue anyway, Run again). Read the way
     * {@see self::checkAccess()} reads the command.
     *
     * @since  2.1.0
     */
    private function isMaintenanceRequest(): bool
    {
        $command = strtolower(RequestScalar::cmd($this->input, 'task'));

        if (str_contains($command, '.')) {
            return \in_array($command, ['cleardata.run', 'cleardata.retry', 'cleardata.proceed', 'cleardata.resume'], true);
        }

        return ($command === '' || $command === 'display')
            && strtolower(RequestScalar::cmd($this->input, 'view')) === 'cleardata'
            && strtolower(RequestScalar::cmd($this->input, 'controller')) === '';
    }

    /**
     * Joomla's door, then Alfa's: entering the component (Joomla's own core.manage), then the
     * screen being opened, by its own permission. A screen this map does not know stays shut.
     *
     * The command is read exactly as ComponentDispatcher::dispatch() reads it, so a page is refused
     * here, before any housekeeping runs; {@see self::getController()} judges it again against the
     * controller that will really run. A task (save, publish, delete, an AJAX endpoint) is refused
     * by the controller and model that run it, which also guards the same work when it arrives
     * through the API or from code.
     *
     * @return void
     *
     * @throws NotAllowed When the user may not open the screen.
     *
     * @since  2.0.0
     */
    protected function checkAccess()
    {
        parent::checkAccess();

        if (!$this->app->isClient('administrator')) {
            return;
        }

        $command = RequestScalar::cmd($this->input, 'task', 'display');

        if (str_contains($command, '.')) {
            [$controller, $task] = explode('.', $command);
        } else {
            $controller = RequestScalar::cmd($this->input, 'controller', 'display');
            $task = $command;
        }

        if ($task !== '' && strtolower($task) !== 'display') {
            return;
        }

        // A controller's default view is its own name; the display controller's is the dashboard.
        $controller = strtolower($controller);
        $view = strtolower(RequestScalar::cmd($this->input, 'view') ?: ($controller === 'display' ? 'dashboard' : $controller));

        if (!$this->mayOpen(view: $view)) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    /**
     * May the current user open this screen: {@see AlfaHelper::mayOpenScreen()}, the same answer a
     * plugin's link to the screen is shown by.
     *
     * @param string $view The requested view, lower-cased.
     *
     *
     * @since  2.0.0
     */
    private function mayOpen(string $view): bool
    {
        // Each of these checks its own permission when it renders.
        if (\in_array($view, AlfaHelper::SELF_GUARDED_SCREENS, true)) {
            return true;
        }

        // Read as BaseController::display() reads it: a string, so a template:layout pair survives.
        $layout = RequestScalar::string($this->input, 'layout');

        return AlfaHelper::mayOpenScreen(
            view: $view,
            layout: $layout,
            id: AlfaHelper::recordId(view: $view, input: $this->input),
            user: $this->app->getIdentity(),
        );
    }
}
