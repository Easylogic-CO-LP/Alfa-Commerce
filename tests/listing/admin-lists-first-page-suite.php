<?php

/**
 * A NEW SEARCH OR A CHANGED FILTER OPENS AN ADMINISTRATOR LIST ON ITS FIRST PAGE; TOOLS > EXTENSIONS LEADS TO A PLUGIN'S
 * SETTINGS.
 *
 * Each request is a fresh list model of the request this suite sets on the input (its filter, list and limitstart, as
 * the list form posts them with its hidden page), and the user state the lists keep their page and filters in lives in
 * this process's session, carried from one request to the next as a merchant's would be.
 *
 *   [FP1] ★ the products list (an AlfaListModel): page 3 of a search keeps its page; a new search typed on page 3, the
 *         form still posting page 3, starts at 0 and stores 0 as the list's page; the same search with page 3 keeps
 *         page 3; a changed filter starts at 0; an ordering change keeps the page; a page size change keeps Joomla's own
 *         page (the one that holds the first row shown); a request without filters (a menu link) keeps the page the
 *         list held; a link that brings a filter and no page starts at 0; the same choices of a multiple select in
 *         another order keep the page; a multiple select emptied starts at 0; a search on page 2 of the products
 *         list's modal grid starts the modal at 0 and leaves the list's own page as it was.
 *   [FP2] ★ the orders list (a date window the list resolves and writes back): the first page click on a fresh list,
 *         every field posted empty, keeps its page; a date preset starts at 0; the preset with the bounds the list
 *         wrote, posted back on page 3, keeps the page.
 *   [FP3] ★ Tools > Media (a list on Joomla's own ListModel, a filter with a default): the first page click on a fresh
 *         list, posting the default source, keeps its page; a search starts at 0.
 *   [FP4] ★ the category picker reads no request: drawn while the request carries the products list's filters (Featured
 *         among them) and page, it lists every category, and the categories list's filters and page stay as they were.
 *   [FP5] ★ Tools > Extensions' settings: a manifest whose config declares a field has settings (a field with no type
 *         too); one with only a note, a spacer or a hidden value, an empty config, a field outside the config or no
 *         config has none; an installed plugin's manifest is read (the sync plugin has settings, the standard payments
 *         plugin none), a group or element that is not a folder name has none; the first Super User may edit plugins,
 *         a guest may not; the layout renders the plugin manager's edit task for the plugin's id, named with the
 *         plugin's name, and nothing without an id.
 *
 * Nothing is written to the database: the lists' user state lives in this process's session, FP4 reads the categories
 * and FP5 the first Super User.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/listing/admin-lists-first-page-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', \dirname(__DIR__, 5));

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';

use Alfa\Component\Alfa\Administrator\Field\CategoriesField;
use Alfa\Component\Alfa\Administrator\Plugin\PluginSettings;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;

CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
// English, whatever the site's administrator language: FP5 reads the button's words from the component's own strings.
$english = Language::getInstance('en-GB');
Factory::$language = $english;
$app->loadLanguage($english);
$english->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadIdentity(new User(0));

// The document an administrator page has, as the application's dispatch gives every page.
$app->loadDocument();

// The layout of FP5 renders as a page draws it, asking the application for its template; a suite runs from the site
// docroot, where the administrator's template is not among the installed templates, so an installed one is pinned, as
// the suites that already draw the administrator's layouts do.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new ReflectionProperty(CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

$db = $container->get('DatabaseDriver');
$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$input = $app->getInput();
$run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

/** A section that stops is one failure; the next section still runs. */
$stopped = static function (string $name, Throwable $e) use (&$fail): void {
    $fail++;
    echo "  FAIL  [{$name}] stopped: " . $e::class . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
};

echo "A new search or a changed filter opens an administrator list on its first page\n", str_repeat('=', 70), "\n";

// The user state carries from one request to the next only when the session holds its registry.
$app->setUserState('com_alfa.firstpage.probe', $run);
$sessionKeeps = $app->getUserState('com_alfa.firstpage.probe') === $run;
$app->setUserState('com_alfa.firstpage', null);
$check('the session keeps the user state between requests', $sessionKeeps, true);

/**
 * One request to a list: the input set as the request brings it (what it leaves out absent), a fresh model of it, its
 * state populated. The start the list shows and the page it keeps for the next request.
 *
 * @return array{start: int, held: int}
 */
$request = static function (string $list, array $request) use ($factory, $input, $app): array {
    foreach (['filter', 'list', 'limitstart', 'modal', 'layout', 'discount'] as $key) {
        $input->set($key, $request[$key] ?? null);
    }

    $model = $factory->createModel($list, 'Administrator');
    $start = (int) $model->getState('list.start');
    $context = (string) (new ReflectionProperty($model, 'context'))->getValue($model);

    return ['start' => $start, 'held' => (int) $app->getUserState($context . '.limitstart')];
};

// FP1
echo "\n[FP1] the products list\n";

try {
    $app->setUserState('com_alfa.items', null);
    // The fields the products list's form posts every time; a multiple select is posted only with something chosen.
    $items = static fn (array $chosen = []): array => array_merge(
        ['search' => '', 'state' => '', 'featured' => '', 'stock' => '', 'discount' => '', 'shipment' => ''],
        $chosen,
    );
    $list = ['fullordering' => 'a.id DESC', 'limit' => '20'];

    $request('Items', ['filter' => $items(['search' => 'lamp' . $run]), 'list' => $list, 'limitstart' => 0]);
    $check('[FP1] ★ page 3 of a search keeps its page', $request('Items', ['filter' => $items(['search' => 'lamp' . $run]), 'list' => $list, 'limitstart' => 40]), ['start' => 40, 'held' => 40]);
    $check('[FP1] ★ a new search typed on page 3 (the form still posting page 3) starts at 0 and keeps 0 as the list\'s page', $request('Items', ['filter' => $items(['search' => 'desk' . $run]), 'list' => $list, 'limitstart' => 40]), ['start' => 0, 'held' => 0]);
    $check('[FP1] ★ the same search with page 3 keeps page 3', $request('Items', ['filter' => $items(['search' => 'desk' . $run]), 'list' => $list, 'limitstart' => 40]), ['start' => 40, 'held' => 40]);
    $check('[FP1] ★ a changed filter on page 3 starts at 0', $request('Items', ['filter' => $items(['search' => 'desk' . $run, 'state' => '1']), 'list' => $list, 'limitstart' => 40]), ['start' => 0, 'held' => 0]);

    $request('Items', ['filter' => $items(['search' => 'desk' . $run, 'state' => '1']), 'list' => $list, 'limitstart' => 40]);
    $check('[FP1] an ordering change on page 3 keeps the page', $request('Items', ['filter' => $items(['search' => 'desk' . $run, 'state' => '1']), 'list' => ['fullordering' => 'a.id ASC', 'limit' => '20'], 'limitstart' => 40]), ['start' => 40, 'held' => 40]);

    $request('Items', ['filter' => $items(['search' => 'desk' . $run, 'state' => '1']), 'list' => $list, 'limitstart' => 60]);
    $check('[FP1] a page size change keeps Joomla\'s own page: 50 a page from page 4 of 20 is the page that holds row 61', $request('Items', ['filter' => $items(['search' => 'desk' . $run, 'state' => '1']), 'list' => ['fullordering' => 'a.id DESC', 'limit' => '50'], 'limitstart' => 60]), ['start' => 50, 'held' => 60]);
    $check('[FP1] ★ a request without filters (a menu link) keeps the page the list held', $request('Items', []), ['start' => 50, 'held' => 60]);
    $check('[FP1] ★ a link that brings a filter and no page starts at 0', $request('Items', ['filter' => ['category' => ['5']]]), ['start' => 0, 'held' => 0]);

    $request('Items', ['filter' => $items(['category' => ['3', '5']]), 'list' => $list, 'limitstart' => 0]);
    $request('Items', ['filter' => $items(['category' => ['3', '5']]), 'list' => $list, 'limitstart' => 40]);
    $check('[FP1] the same choices of a multiple select in another order keep the page', $request('Items', ['filter' => $items(['category' => ['5', '3']]), 'list' => $list, 'limitstart' => 40]), ['start' => 40, 'held' => 40]);
    $check('[FP1] ★ a multiple select emptied (posted no more) starts at 0', $request('Items', ['filter' => $items(), 'list' => $list, 'limitstart' => 40]), ['start' => 0, 'held' => 0]);

    $request('Items', ['filter' => $items(), 'list' => $list, 'limitstart' => 40]);
    $request('Items', ['filter' => $items(), 'list' => $list, 'limitstart' => 0, 'modal' => 1, 'layout' => 'modal']);
    $request('Items', ['filter' => $items(), 'list' => $list, 'limitstart' => 20, 'modal' => 1, 'layout' => 'modal']);
    $modal = $request('Items', ['filter' => $items(['search' => 'chair' . $run]), 'list' => $list, 'limitstart' => 20, 'modal' => 1, 'layout' => 'modal']);
    $check('[FP1] a search on page 2 of the modal grid starts the modal at 0 and leaves the list\'s own page as it was', [$modal, (int) $app->getUserState('com_alfa.items.limitstart')], [['start' => 0, 'held' => 0], 40]);
} catch (Throwable $e) {
    $stopped('FP1', $e);
} finally {
    $app->setUserState('com_alfa.items', null);
}

// FP2
echo "\n[FP2] the orders list\n";

try {
    $app->setUserState('com_alfa.orders', null);
    $orders = static fn (array $chosen = []): array => array_merge(
        [
            'search' => '', 'id_order_status' => '', 'show_trashed' => '', 'payment' => '', 'reconciliation' => '', 'dispute' => '',
            'overpaid' => '', 'fulfilment' => '', 'waiting' => '', 'date_range' => '', 'date_start' => '', 'date_end' => '',
        ],
        $chosen,
    );
    $list = ['fullordering' => 'a.id DESC', 'limit' => '20'];

    // The first visit: the list writes its empty date window into its filters.
    $request('Orders', []);
    $check('[FP2] ★ the first page click on a fresh list, every field posted empty, keeps its page', $request('Orders', ['filter' => $orders(), 'list' => $list, 'limitstart' => 20]), ['start' => 20, 'held' => 20]);
    $check('[FP2] ★ a date preset starts at 0', $request('Orders', ['filter' => $orders(['date_range' => 'today']), 'list' => $list, 'limitstart' => 20]), ['start' => 0, 'held' => 0]);

    $window = [
        'date_range' => 'today',
        'date_start' => (string) $app->getUserState('com_alfa.orders.filter.date_start'),
        'date_end' => (string) $app->getUserState('com_alfa.orders.filter.date_end'),
    ];
    $check('[FP2] the list wrote the preset\'s bounds into its filters', $window['date_start'] !== '' && $window['date_end'] !== '', true);
    $check('[FP2] ★ the preset with the bounds the list wrote, posted back on page 3, keeps the page', $request('Orders', ['filter' => $orders($window), 'list' => $list, 'limitstart' => 40]), ['start' => 40, 'held' => 40]);
} catch (Throwable $e) {
    $stopped('FP2', $e);
} finally {
    $app->setUserState('com_alfa.orders', null);
}

// FP3
echo "\n[FP3] Tools > Media\n";

try {
    $app->setUserState('com_alfa.toolsmedia', null);
    $list = ['fullordering' => 'a.id DESC', 'limit' => '25'];

    $request('Toolsmedia', []);
    $check('[FP3] ★ the first page click on a fresh list, posting the default source, keeps its page', $request('Toolsmedia', ['filter' => ['source' => 'rows', 'search' => '', 'status' => ''], 'list' => $list, 'limitstart' => 25]), ['start' => 25, 'held' => 25]);
    $check('[FP3] ★ a search on page 2 starts at 0', $request('Toolsmedia', ['filter' => ['source' => 'rows', 'search' => 'logo' . $run, 'status' => ''], 'list' => $list, 'limitstart' => 25]), ['start' => 0, 'held' => 0]);
} catch (Throwable $e) {
    $stopped('FP3', $e);
} finally {
    $app->setUserState('com_alfa.toolsmedia', null);
}

// FP4
echo "\n[FP4] the category picker\n";

try {
    $heldFilter = ['search' => 'kept' . $run];
    $app->setUserState('com_alfa.categories', null);
    $app->setUserState('com_alfa.categories.filter', $heldFilter);
    $app->setUserState('com_alfa.categories.limitstart', 20);

    foreach (['filter' => ['search' => 'lamp' . $run, 'featured' => '1', 'state' => ''], 'list' => ['fullordering' => 'a.id DESC', 'limit' => '20'], 'limitstart' => 40, 'modal' => null, 'layout' => null] as $key => $value) {
        $input->set($key, $value);
    }

    $field = new CategoriesField();
    $field->setup(new SimpleXMLElement('<field name="category" type="categories"/>'), '');
    $rows = (new ReflectionMethod($field, 'loadModelRows'))->invoke($field);
    $every = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_categories'))->loadResult();

    $check('[FP4] ★ the picker lists every category, not narrowed by the request\'s filters', \is_array($rows) ? \count($rows) : null, $every);
    $check('[FP4] ★ the categories list keeps its filters and its page', [(array) $app->getUserState('com_alfa.categories.filter'), (int) $app->getUserState('com_alfa.categories.limitstart')], [$heldFilter, 20]);
} catch (Throwable $e) {
    $stopped('FP4', $e);
} finally {
    $app->setUserState('com_alfa.categories', null);

    foreach (['filter', 'list', 'limitstart'] as $key) {
        $input->set($key, null);
    }
}

// FP5
echo "\n[FP5] Tools > Extensions: a plugin's settings\n";

try {
    $manifest = static fn (string $config): SimpleXMLElement => new SimpleXMLElement('<extension type="plugin" group="alfa">' . $config . '</extension>');
    $config = static fn (string $fields): string => '<config><fields name="params"><fieldset name="basic">' . $fields . '</fieldset></fields></config>';

    $check('[FP5] ★ a field in the config: settings', PluginSettings::declaredIn(manifest: $manifest($config('<field name="greeting" type="text"/>'))), true);
    $check('[FP5] a field with no type (Joomla\'s text): settings', PluginSettings::declaredIn(manifest: $manifest($config('<field name="greeting"/>'))), true);
    $check('[FP5] ★ only a note, a spacer and a hidden value: none', PluginSettings::declaredIn(manifest: $manifest($config('<field name="a" type="note"/><field name="b" type="spacer"/><field name="c" type="hidden"/>'))), false);
    $check('[FP5] an empty config: none', PluginSettings::declaredIn(manifest: $manifest('<config/>')), false);
    $check('[FP5] a field outside the config: none', PluginSettings::declaredIn(manifest: $manifest('<fields><field name="a" type="text"/></fields>')), false);
    $check('[FP5] no config: none', PluginSettings::declaredIn(manifest: $manifest('')), false);

    $check('[FP5] ★ an installed plugin\'s manifest is read: the sync plugin has settings', PluginSettings::declared(group: 'system', element: 'alfasync'), true);
    $check('[FP5] ★ the standard payments plugin has none', PluginSettings::declared(group: 'alfa-payments', element: 'standard'), false);
    $check('[FP5] a group or element that is not a folder name has none', [PluginSettings::declared(group: '..', element: 'alfasync'), PluginSettings::declared(group: 'system', element: '../system/alfasync')], [false, false]);
    $check('[FP5] a plugin that is not installed has none', PluginSettings::declared(group: 'system', element: 'missing' . $run), false);

    $superUser = (int) $db->setQuery(
        $db->getQuery(true)
            ->select($db->quoteName('user_id'))
            ->from($db->quoteName('#__user_usergroup_map'))
            ->where($db->quoteName('group_id') . ' = 8')
            ->order($db->quoteName('user_id')),
        0,
        1,
    )->loadResult();
    $check('[FP5] ★ the first Super User may edit plugins, a guest may not', [$superUser > 0 && PluginSettings::mayEdit(user: new User($superUser)), PluginSettings::mayEdit(user: new User(0))], [true, false]);

    $layouts = JPATH_ADMINISTRATOR . '/components/com_alfa/layouts';
    $html = LayoutHelper::render('extensions.settings', ['id' => 7, 'name' => 'Example ' . $run], $layouts);
    $check('[FP5] ★ the layout opens the plugin manager\'s edit task for the plugin\'s id', str_contains($html, 'option=com_plugins&amp;task=plugin.edit&amp;extension_id=7"'), true);
    $check('[FP5] the button says Settings, translated, and is named with the plugin\'s name', [
        Text::_('COM_ALFA_EXTENSIONS_SETTINGS') !== 'COM_ALFA_EXTENSIONS_SETTINGS',
        trim(strip_tags($html)) === Text::_('COM_ALFA_EXTENSIONS_SETTINGS'),
        str_contains($html, 'aria-label="' . htmlspecialchars(Text::sprintf('COM_ALFA_EXTENSIONS_SETTINGS_OF', 'Example ' . $run), ENT_QUOTES, 'UTF-8') . '"'),
    ], [true, true, true]);
    $check('[FP5] nothing without an id', trim(LayoutHelper::render('extensions.settings', ['id' => 0, 'name' => 'Example'], $layouts)), '');
} catch (Throwable $e) {
    $stopped('FP5', $e);
}

echo "\nadmin lists first page: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
