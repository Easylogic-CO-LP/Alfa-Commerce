<?php

/**
 * Every list's Change status over REST, run by the code the list's buttons run and asking what they ask: Publish,
 * Unpublish, Archive and Trash (a webhook's Enable and Pause, an order's Trash and Restore), Feature and Unfeature, and
 * a checkout field's chips. The list asks Change State alone for each; over REST each is its own route asking the same,
 * where a PATCH asks Edit.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. A label and an
 * unpublished category of the run's own are made over REST; a webhook of the run's own, made paused over REST, whose
 * save checks its address resolves to public addresses, so it is at https://example.com, a name reserved for examples
 * (RFC 2606): nothing but that lookup leaves the server, and the arm checks the run owes it no delivery and no delivery
 * job; a save at a .invalid address is refused. A consumer that is not a webhook is a plugin's of the run's own. An
 * order's routes are asked of one that does not exist, and a checkout field's chip is asked of a system field of the
 * run's own, the run's e-mail field giving it its role, a role being one field's.
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun, word zsprest), started before anything reads
 * the database: every table an order reaches under the run's prefix, the configuration with the shop's rows (the
 * labels, the categories, the checkout fields among it), the webhooks, their deliveries, the queue and the bells empty;
 * Joomla's other tables empty; the runner's gates shut. Every request's process adopts the run (ApiCallWorker), so what
 * one request writes the suite and the next request read alike. The run's drop takes every row the suite and its
 * requests wrote, the one end there is; no order, checkout field, label, category or webhook of the shop's is read or
 * written.
 *
 *   [SP1] ★ the routes: every list with a Change status (read from its toolbar) has POST v1/alfa/<resource>/state, the
 *         states it takes the ones the list's buttons set (its model's listStates()), asking the permission the list
 *         asks for them, Change State, alone; the three lists with Feature and Unfeature have POST <resource>/featured
 *         asking the same; the checkout fields list's chips POST formfields/:id/visibility, asking Form fields: Change
 *         State; a resource whose list has none has no route (404); a PATCH still asks Edit
 *   [SP2] ★ the Labels list's buttons on a label of the run's: Publish, again (nothing changed), Archive; a DELETE out of
 *         the trash 409 naming the list's Trash; Trash, then DELETE 204. Refused at their pointers, nothing changed: a
 *         state the list does not set, no list of records, an id that is not one, a record that does not exist; a key
 *         the change does not take a warning
 *   [SP3] ★ Feature and Unfeature of the run's category: meta.featured, the flag stored; a value but 1 or 0 422 at
 *         /featured; a list without Feature has no route (404)
 *   [SP4] ★ a webhook's Enable and Pause; Archive refused (its list sets 1 and 0); a consumer that is not a webhook (a
 *         plugin's of the run's own) refused at its pointer and kept as it was; one at a .invalid address is not made
 *         (422 at /url, naming the address); no delivery is owed the run's
 *   [SP5] ★ an order's state: a PATCH refused, naming the list's route; the route refuses a state the Orders list does not
 *         set (0) and an order that does not exist
 *   [SP6] ★ a checkout field's chip: a system field of the run's own, asked below what its role needs, stored at that
 *         level (as it was), the field answered with meta.visibility and the list's sentence; refused at their
 *         pointers: a section and a level the chips do not offer, a level sent as text; a field another user has open
 *         409, in the words of the lists' other locked cells; a field that does not exist 404
 *         a write the database refuses 500, in plain words with none of the database's
 *   [SP7] ★ a record the model's own rule keeps (a system field's DELETE, the default location's Disable and its
 *         DELETE): 409 with the rule's sentence
 *   [SP8] ★ a plugin that says no to a change of state or to a DELETE without a word: 409 that a plugin refused and
 *         gave no reason; one that gives its words: 409 with them; one that fails while it is asked: 500 in plain
 *         words; the record there each time
 *   [SP9] no PHP warning or error in any request; every table of the shop's holds exactly the rows it held, read on a
 *         connection of the census's own under the shop's prefix, no table was made there, and the media folders hold
 *         the files they held; no statement of the run, in any of its processes, named a table outside its prefix
 *         (IsolatedRun::refused())
 *
 * Run from the site root: php administrator/components/com_alfa/tests/api/status-parity-rest-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or \define('_JEXEC', 1);
\defined('JPATH_BASE') or \define('JPATH_BASE', getcwd());
\defined('JDEBUG') or \define('JDEBUG', false);

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';

use Alfa\Component\Alfa\Administrator\Event\Admin\AdminBeforeDeleteEvent;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\RoleRegistry;
use Alfa\Component\Alfa\Administrator\Model\FormfieldModel;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiListActions;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiRouteRegistrar;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundAddressRefused;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundFeed;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundTopics;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\OutboundDeliveryJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Api\Controller\LabelsController;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Event\Event;
use Joomla\Input\Input;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database (harness IsolatedRun): every table an order reaches under a prefix of its
// own, the configuration with the shop's rows, the rest empty; Joomla's other tables empty.
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zsprest', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
// Joomla's own words, as the administrator loads them when it starts (CMSApplication::loadLibraryLanguage()).
$app->getLanguage()->load('lib_joomla', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
// The census's own connection; the shop's tables are counted on it by the shop's prefix, the run's read by #__.
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
};

echo "Every list's Change status over REST\n", str_repeat('=', 70), "\n";

/** Every table of the shop's and its media files, on the census's own connection under the shop's prefix. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);

$before = $census();
$run = 'SP' . strtoupper(bin2hex(random_bytes(3)));
// The run's own Super User and its token, rows of the run.
$api = ApiCall::open($db, (string) $app->get('secret'));
$languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());

$logs = [];

/** One request as a REST client sends it, its PHP problems kept. */
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];

    return $answer;
};

/** A text in every content language, as a write sends it. */
$named = static fn (string $text): array => ['translations' => array_fill_keys($languages, ['name' => $text])];
$meta = static fn (array $answer, string $key): mixed => $answer['json']['meta'][$key] ?? null;
$errors = static fn (array $answer): array => array_map(
    static fn (array $error): string => (int) ($error['code'] ?? 0) . ' ' . (string) ($error['source']['pointer'] ?? ''),
    (array) ($answer['json']['errors'] ?? []),
);
/** One column of one row of the run's, as the suite reads it; null when the row is not there. */
$stored = static function (string $table, int $id, string $column) use ($db): ?int {
    $value = $db->setQuery('SELECT ' . $db->quoteName($column) . ' FROM ' . $db->quoteName($table) . ' WHERE id = ' . $id)->loadResult();

    return $value === null ? null : (int) $value;
};
/** An id no row of the table has. */
$missing = static fn (string $table): int => (int) $oracle->setQuery('SELECT COALESCE(MAX(id), 0) + 1000 FROM ' . $oracle->quoteName($table))->loadResult();
/** What a change answered in meta.state or meta.featured, without the messages the model said. */
$changed = static function (array $answer, string $name) use ($meta): mixed {
    $said = $meta($answer, $name);

    return \is_array($said) ? array_diff_key($said, ['messages' => true]) : $said;
};

try {
    // [SP1] The routes, against every list's toolbar. A list's buttons name their task as <list>.<task>, its Change
    // State ask names its section; the REST resource and controller of each list are named here.
    $lists = [
        'Cartrules' => ['cartrules', 'cartrules'], 'Categories' => ['categories', 'categories'], 'Currencies' => ['currencies', 'currencies'],
        'Discounts' => ['discounts', 'discounts'], 'Documentseries' => ['documentseries', 'series'], 'Documenttypes' => ['documenttypes', 'documenttypes'],
        'Formfieldgroups' => ['formfieldgroups', 'formfieldgroups'], 'Formfields' => ['formfields', 'formfields'], 'Itemfields' => ['itemfields', 'itemfields'],
        'Items' => ['items', 'items'], 'Labels' => ['labels', 'labels'], 'Locations' => ['locations', 'locations'],
        'Manufacturers' => ['manufacturers', 'manufacturers'], 'Orders' => ['orders', 'orders'], 'Orderstatuses' => ['orderstatuses', 'orderstatuses'],
        'Pagesections' => ['pagesections', 'pagesections'], 'Payments' => ['paymentmethods', 'paymentmethods'], 'Places' => ['places', 'places'],
        'Shipments' => ['shipmentmethods', 'shipmentmethods'], 'Taxes' => ['taxes', 'taxes'], 'Webhooks' => ['webhooks', 'webhooks'],
    ];
    $buttons = ['publish' => 1, 'unpublish' => 0, 'archive' => 2, 'trash' => -2];
    $drawn = [];
    $declared = [];
    $expected = [];
    $unknown = [];

    foreach (glob(JPATH_COMPONENT_ADMINISTRATOR . '/src/View/*/HtmlView.php') ?: [] as $file) {
        $view = basename(\dirname($file));
        $source = (string) file_get_contents($file);
        preg_match_all("/'[a-z]+\\.(publish|unpublish|archive|trash|featured)'/", $source, $tasks);

        if ($tasks[1] === []) {
            continue;
        }

        if (!isset($lists[$view])) {
            $unknown[] = $view;

            continue;
        }

        [$path, $controller] = $lists[$view];
        $states = array_values(array_unique(array_map(static fn (string $task): int => $buttons[$task], array_diff($tasks[1], ['featured']))));
        sort($states);
        $drawn[$path] = [$states, \in_array('featured', $tasks[1], true)];
        $listed = ApiListActions::states(resource: $controller);
        sort($listed);
        $declared[$path] = [$listed, ApiListActions::features(resource: $controller)];
        preg_match("/can\\(section: '([a-z]+)', action: 'edit\\.state'/", $source, $section);
        $permission = [AlfaHelper::permissionName(section: (string) ($section[1] ?? $path), action: 'edit.state')];
        $expected['POST v1/alfa/' . $path . '/state'] = [$controller . '.changeState', $permission];

        if (\in_array('featured', $tasks[1], true)) {
            $expected['POST v1/alfa/' . $path . '/featured'] = [$controller . '.changeFeatured', $permission];
        }
    }

    ksort($drawn);
    ksort($declared);
    $check('[SP1] ★ each list\'s Change status as its toolbar draws it is the one its model declares (the states, and Feature); no list the suite does not know', [$declared, $unknown], [$drawn, []]);

    $routed = [];
    $patch = [];

    foreach (ApiRouteRegistrar::collectCore() as $entry) {
        $route = $entry['route'];
        $name = implode(',', $route->getMethods()) . ' ' . $route->getPattern();

        if (preg_match('#^v1/alfa/[a-z]+/(state|featured)$#', $route->getPattern()) === 1 || $route->getPattern() === 'v1/alfa/formfields/:id/visibility') {
            $routed[$name] = [$route->getController(), $entry['access']?->permissions];
        }

        if (\in_array($route->getPattern(), ['v1/alfa/labels/:id', 'v1/alfa/webhooks/:id'], true) && \in_array('PATCH', $route->getMethods(), true)) {
            $patch[$route->getPattern()] = $entry['access']?->permissions;
        }
    }

    $expected['POST v1/alfa/formfields/:id/visibility'] = ['formfields.visibility', [AlfaHelper::permissionName(section: 'formfields', action: 'edit.state')]];
    ksort($routed);
    ksort($expected);
    $check('[SP1] ★ the API routes page lists each list\'s Change status route, running its task and asking the list\'s Change State alone', $routed, $expected);
    $check('[SP1] ★ a resource whose list has no Change status has no route (404); a PATCH still asks Edit', [
        (int) $ask('POST', 'v1/alfa/users/state', ['cid' => [1], 'state' => 0])['status'], $patch,
    ], [404, ['v1/alfa/labels/:id' => ['alfa.labels.edit'], 'v1/alfa/webhooks/:id' => ['alfa.webhooks.edit']]]);

    // [SP2] A label of the run's, unpublished, through the Labels list's buttons.
    $made = $ask('POST', 'v1/alfa/labels', $named($run . ' label') + ['state' => 0]);
    $label = (int) ($made['json']['data']['id'] ?? 0);
    $labels = '#__alfa_labels';
    $published = $ask('POST', 'v1/alfa/labels/state', ['cid' => [$label], 'state' => 1, 'note' => $run]);
    $again = $ask('POST', 'v1/alfa/labels/state', ['cid' => [$label], 'state' => 1]);
    $check('[SP2] ★ Publish: 200, the label changed now, its state 1, a key the change does not take a warning; again 200, nothing changed', [
        (int) $made['status'], $label > 0, (int) $published['status'], $changed($published, 'state'), $stored($labels, $label, 'state'),
        array_column((array) $meta($published, 'warnings'), 'pointer'), (int) $again['status'], $changed($again, 'state'),
    ], [201, true, 200, ['cid' => [$label], 'state' => 1, 'changed' => [$label], 'kept' => []], 1, ['/note'], 200, ['cid' => [$label], 'state' => 1, 'changed' => [], 'kept' => []]]);

    $archived = $ask('POST', 'v1/alfa/labels/state', ['cid' => [$label], 'state' => 2]);
    $untrashedDelete = $ask('DELETE', 'v1/alfa/labels/' . $label);
    $check('[SP2] ★ Archive: its state 2; a DELETE out of the trash 409, naming the list\'s Trash, the label kept', [
        (int) $archived['status'], $stored($labels, $label, 'state'), (int) $untrashedDelete['status'],
        str_contains(ApiCall::errorTitle($untrashedDelete), 'POST v1/alfa/labels/state'), $stored($labels, $label, 'state'),
    ], [200, 2, 409, true, 2]);

    $labelMissing = $missing($labels);
    $check('[SP2] ★ refused at their pointers, nothing changed: a state the list does not set, no list of records, an id that is not one, a record that does not exist', [
        $errors($ask('POST', 'v1/alfa/labels/state', ['cid' => [$label], 'state' => 5])),
        $errors($ask('POST', 'v1/alfa/labels/state', ['cid' => $label, 'state' => 1])),
        $errors($ask('POST', 'v1/alfa/labels/state', ['cid' => [$label, 'x'], 'state' => 1])),
        $errors($ask('POST', 'v1/alfa/labels/state', ['cid' => [$labelMissing], 'state' => 1])),
        $stored($labels, $label, 'state'),
    ], [['422 /state'], ['422 /cid'], ['422 /cid/1'], ['422 /cid/0'], 2]);

    $trashed = $ask('POST', 'v1/alfa/labels/state', ['cid' => [$label], 'state' => -2]);
    $deleted = $ask('DELETE', 'v1/alfa/labels/' . $label);

    $check('[SP2] ★ Trash: its state -2; then DELETE 204, the label gone', [
        (int) $trashed['status'], $changed($trashed, 'state'), (int) $deleted['status'], $stored($labels, $label, 'state'),
    ], [200, ['cid' => [$label], 'state' => -2, 'changed' => [$label], 'kept' => []], 204, null]);

    // [SP3] Feature and Unfeature of an unpublished category of the run's.
    $made = $ask('POST', 'v1/alfa/categories', $named($run . ' category') + ['parent_id' => 0, 'state' => 0]);
    $category = (int) ($made['json']['data']['id'] ?? 0);
    $categories = '#__alfa_categories';
    $featured = $ask('POST', 'v1/alfa/categories/featured', ['cid' => [$category], 'featured' => 1]);
    $flagOn = $stored($categories, $category, 'featured');
    $unfeatured = $ask('POST', 'v1/alfa/categories/featured', ['cid' => [$category], 'featured' => 0]);
    $check('[SP3] ★ Feature, then Unfeature: 200 each, the category changed now, the flag stored', [
        (int) $made['status'], (int) $featured['status'], $changed($featured, 'featured'), $flagOn,
        (int) $unfeatured['status'], $changed($unfeatured, 'featured'), $stored($categories, $category, 'featured'),
    ], [201, 200, ['cid' => [$category], 'featured' => 1, 'changed' => [$category], 'kept' => []], 1,
        200, ['cid' => [$category], 'featured' => 0, 'changed' => [$category], 'kept' => []], 0]);
    $check('[SP3] ★ a value but 1 or 0 422 at /featured, nothing changed; a list without Feature has no route (404)', [
        $errors($ask('POST', 'v1/alfa/categories/featured', ['cid' => [$category], 'featured' => 2])), $stored($categories, $category, 'featured'),
        (int) $ask('POST', 'v1/alfa/labels/featured', ['cid' => [1], 'featured' => 1])['status'],
    ], [['422 /featured'], 0, 404]);

    // [SP4] A webhook of the run's copy, made paused: Enable, then Pause at once. A save checks its address resolves to
    // public addresses: one at a .invalid host is not made.
    $consumers = OutboundFeed::CONSUMERS;
    $invalid = $ask('POST', 'v1/alfa/webhooks', ['name' => $run . ' invalid', 'url' => 'https://' . strtolower($run) . '.invalid/hook', 'topics' => [OutboundTopics::STOCK], 'state' => 0]);
    $check('[SP4] ★ a webhook at a .invalid address is not made: 422 at /url, naming the address', [
        (int) $invalid['status'], $errors($invalid), str_contains(ApiCall::errorTitle($invalid), Text::sprintf('COM_ALFA_WEBHOOK_ERROR_URL', Text::_(OutboundAddressRefused::NOT_PUBLIC))),
        (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($consumers) . ' WHERE name = ' . $db->quote($run . ' invalid'))->loadResult(),
    ], [422, ['422 /url'], true, 0]);
    $made = $ask('POST', 'v1/alfa/webhooks', ['name' => $run . ' hook', 'url' => 'https://example.com/alfa-suite-' . strtolower($run), 'topics' => [OutboundTopics::ORDER_STATUS, OutboundTopics::STOCK], 'state' => 0]);
    $webhook = (int) ($made['json']['data']['id'] ?? 0);
    $enabled = $ask('POST', 'v1/alfa/webhooks/state', ['cid' => [$webhook], 'state' => 1]);
    $enabledState = $stored($consumers, $webhook, 'state');
    $paused = $ask('POST', 'v1/alfa/webhooks/state', ['cid' => [$webhook], 'state' => 0]);
    $check('[SP4] ★ Enable, then Pause: 200 each, the webhook changed now, its state stored', [
        (int) $made['status'], (int) $enabled['status'], $changed($enabled, 'state'), $enabledState,
        (int) $paused['status'], $changed($paused, 'state'), $stored($consumers, $webhook, 'state'),
    ], [201, 200, ['cid' => [$webhook], 'state' => 1, 'changed' => [$webhook], 'kept' => []], 1,
        200, ['cid' => [$webhook], 'state' => 0, 'changed' => [$webhook], 'kept' => []], 0]);

    // A plugin's consumer of the run's own: a consumer that is not a webhook.
    $pluginRow = (object) ['kind' => OutboundConsumers::KIND_PLUGIN, 'plugin' => 'alfa-suite.' . strtolower($run), 'name' => $run . ' extension',
        'topics' => OutboundTopics::ORDER_STATUS, 'state' => 1, 'created' => gmdate('Y-m-d H:i:s'), 'modified' => gmdate('Y-m-d H:i:s')];
    $db->insertObject($consumers, $pluginRow, 'id');
    $plugin = (int) $pluginRow->id;
    $pluginState = $stored($consumers, $plugin, 'state');
    $pluginAsked = $errors($ask('POST', 'v1/alfa/webhooks/state', ['cid' => [$plugin], 'state' => 0]));

    $check('[SP4] ★ Archive refused (the list sets 1 and 0); a consumer that is not a webhook refused at its pointer, kept as it was', [
        $errors($ask('POST', 'v1/alfa/webhooks/state', ['cid' => [$webhook], 'state' => 2])), $stored($consumers, $webhook, 'state'),
        $pluginAsked, $stored($consumers, $plugin, 'state'),
    ], [['422 /state'], 0, ['422 /cid/0'], $pluginState]);
    $check('[SP4] the webhook is the run\'s alone, none of the shop\'s by its name, and its save, Enable and Pause owe it no delivery and no delivery job', [
        $stored($consumers, $webhook, 'state') !== null
            && (int) $oracle->setQuery('SELECT COUNT(*) FROM ' . $oracle->quoteName($sitePrefix . 'alfa_outbound_consumers') . ' WHERE name = ' . $oracle->quote($run . ' hook'))->loadResult() === 0,
        (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' WHERE consumer_id = ' . $webhook)->loadResult(),
        (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName(Tasks::TABLE) . ' WHERE scope_key = ' . $db->quote(OutboundDeliveryJob::NAME . ':' . $webhook))->loadResult(),
    ], [true, 0, 0]);

    // [SP5] An order's state, asked of an order that does not exist: refused before anything is read.
    $orderMissing = $missing('#__alfa_orders');
    $patched = $ask('PATCH', 'v1/alfa/orders/' . $orderMissing, ['state' => -2]);
    $check('[SP5] ★ an order\'s state: a PATCH refused (422), naming the Orders list\'s route; the route refuses state 0 and an order that does not exist', [
        (int) $patched['status'], str_contains(ApiCall::errorTitle($patched), 'POST v1/alfa/orders/state') && str_contains(ApiCall::errorTitle($patched), 'as the Orders list\'s Move to trash and Restore from the trash do.'),
        $errors($ask('POST', 'v1/alfa/orders/state', ['cid' => [$orderMissing], 'state' => 0])),
    ], [422, true, ['422 /state', '422 /cid/0']]);

    // [SP6] A checkout field's chip, on a system field of the run's own. It takes the e-mail role, which the run's e-mail
    // field gives up (a role is one field's); asked below what the role needs in the delivery section, it is stored at
    // that level, which it already has.
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_form_fields') . ' SET role = NULL WHERE role = ' . $db->quote(RoleRegistry::EMAIL))->execute();
    $section = 'shipping';
    $kept = RoleRegistry::floor(RoleRegistry::EMAIL, $section);
    $fieldRow = (object) [
        'group_id' => 0, 'type' => 'text', 'params' => '{}', 'field_name' => 'sp_' . strtolower($run) . '_mail', 'role' => RoleRegistry::EMAIL,
        'is_system' => 1, 'registration' => $kept, 'shipping' => $kept, 'billing' => 0, 'unique' => 0, 'ordering' => 0, 'created_by' => $api->userId, 'state' => 0,
    ];
    $db->insertObject('#__alfa_form_fields', $fieldRow, 'id');
    $fieldId = (int) $fieldRow->id;
    $set = $ask('POST', 'v1/alfa/formfields/' . $fieldId . '/visibility', ['section' => $section, 'level' => 0]);
    $check('[SP6] ★ the chip: 200, the field answered, meta.visibility the level stored, the list\'s sentence; the field as it was', [
        (int) $set['status'], (string) ($set['json']['data']['id'] ?? ''), $meta($set, 'visibility'), (string) $meta($set, 'message') !== '', $stored('#__alfa_form_fields', $fieldId, $section),
    ], [200, (string) $fieldId, ['section' => $section, 'level' => $kept], true, $kept]);
    $check('[SP6] ★ refused at their pointers: a section and a level the chips do not offer, a level sent as text', [
        $errors($ask('POST', 'v1/alfa/formfields/' . $fieldId . '/visibility', ['section' => 'nosuch', 'level' => 3])),
        $errors($ask('POST', 'v1/alfa/formfields/' . $fieldId . '/visibility', ['section' => $section, 'level' => (string) $kept])),
        $stored('#__alfa_form_fields', $fieldId, $section),
    ], [['422 /section', '422 /level'], ['422 /level'], $kept]);

    // Another user has the field open. The request answers in the language its own application loads, so the sentence
    // is matched against every one installed.
    $inWords = static function (string $key, string $after = ''): array {
        $sentences = [];

        foreach (glob(JPATH_ADMINISTRATOR . '/language/*/com_alfa.ini') ?: [] as $file) {
            $sentences[] = html_entity_decode(LanguageHelper::parseIniFile($file)[$key] ?? $key, ENT_QUOTES) . $after;
        }

        return $sentences;
    };

    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_form_fields') . ' SET checked_out = ' . ((int) $api->userId + 1000000) . ' WHERE id = ' . $fieldId)->execute();
    $open = $ask('POST', 'v1/alfa/formfields/' . $fieldId . '/visibility', ['section' => 'registration', 'level' => 0]);
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_form_fields') . ' SET checked_out = NULL WHERE id = ' . $fieldId)->execute();
    $check('[SP6] ★ a field another user has open: 409, in the words of the lists\' other locked cells, nothing changed', [
        (int) $open['status'], \in_array(ApiCall::errorTitle($open), $inWords('COM_ALFA_INLINE_LOCKED', '. Nothing was saved.'), true), $stored('#__alfa_form_fields', $fieldId, 'registration'),
    ], [409, true, $kept]);

    $check('[SP6] ★ a field that does not exist: 404', (int) $ask('POST', 'v1/alfa/formfields/' . $missing('#__alfa_form_fields') . '/visibility', ['section' => 'registration', 'level' => 1])['status'], 404);

    // The database refuses the write, as the run's table is told to: its words name the constraint and the schema.
    $db->setQuery('ALTER TABLE ' . $db->quoteName('#__alfa_form_fields') . ' ADD CONSTRAINT sp_keeps_out CHECK (field_name <> ' . $db->quote($fieldRow->field_name) . ' OR billing = 0)')->execute();
    $failed = $api->request('POST', 'v1/alfa/formfields/' . $fieldId . '/visibility', ['section' => 'billing', 'level' => 2], raw: true);
    $db->setQuery('ALTER TABLE ' . $db->quoteName('#__alfa_form_fields') . ' DROP CONSTRAINT sp_keeps_out')->execute();
    $check('[SP6] ★ a write the database refuses: 500 in plain words, with none of the database\'s, nothing changed', [
        (int) $failed['status'], \in_array(ApiCall::errorTitle($failed), $inWords('COM_ALFA_FORMFIELD_VISIBILITY_FAILED'), true),
        preg_match('/sp_keeps_out|constraint|' . preg_quote((string) $app->get('db'), '/') . '/i', $failed['body']), $stored('#__alfa_form_fields', $fieldId, 'billing'),
    ], [500, true, 0, 0]);

    // [SP7] A record the model's own rule keeps. The system field is put in the trash by the suite: no list can.
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_form_fields') . ' SET state = -2 WHERE id = ' . $fieldId)->execute();
    $kept = $ask('DELETE', 'v1/alfa/formfields/' . $fieldId);
    $default = (int) $db->setQuery('SELECT id FROM ' . $db->quoteName('#__alfa_inventory_locations') . ' WHERE is_default = 1')->loadResult();
    $disabled = $ask('POST', 'v1/alfa/locations/state', ['cid' => [$default], 'state' => 0]);
    $check('[SP7] ★ a system field\'s DELETE and the default location\'s Disable: 409 with the rule\'s sentence, and both are there', [
        (int) $kept['status'], \in_array(ApiCall::errorTitle($kept), $inWords('COM_ALFA_FORMFIELD_SYSTEM_KEPT'), true), $stored('#__alfa_form_fields', $fieldId, 'state'),
        (int) $disabled['status'], \in_array(ApiCall::errorTitle($disabled), $inWords('COM_ALFA_LOCATION_ERROR_DISABLE_DEFAULT', ' Nothing was saved.'), true), $stored('#__alfa_inventory_locations', $default, 'state'),
    ], [409, true, -2, 409, true, 1]);

    // The same location sent away for good. A DELETE asks only for a record in the trash, and no list puts this one
    // there, so the suite does: the rule of the delete itself is what answers.
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_inventory_locations') . ' SET state = -2 WHERE id = ' . $default)->execute();
    $undeleted = $ask('DELETE', 'v1/alfa/locations/' . $default);
    $check('[SP7] ★ the default location\'s DELETE: 409 with the rule\'s sentence, no failure of the server, and it is there', [
        (int) $undeleted['status'], \in_array(ApiCall::errorTitle($undeleted), $inWords('COM_ALFA_LOCATION_ERROR_DELETE_DEFAULT'), true) ? '' : ApiCall::errorTitle($undeleted), $stored('#__alfa_inventory_locations', $default, 'state'),
    ], [409, '', -2]);
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_inventory_locations') . ' SET state = 1 WHERE id = ' . $default)->execute();

    // [SP8] A plugin is heard in this process: the API's controller runs here on the run's label.
    $label = (int) ($ask('POST', 'v1/alfa/labels', $named($run . ' kept') + ['state' => 1])['json']['data']['id'] ?? 0);
    $app->loadIdentity(new User($api->userId));
    $heard = static function (string $event, callable $listener, callable $work) use ($app, $label): string {
        $controller = new LabelsController(['option' => 'com_alfa'], $app->bootComponent('com_alfa')->getMVCFactory(), $app, new Input(['id' => $label]));
        $app->getDispatcher()->addListener($event, $listener);

        try {
            $work($controller);

            return 'no refusal';
        } catch (Save $e) {
            return $e->getCode() . ' ' . $e->getMessage();
        } finally {
            $app->getDispatcher()->removeListener($event, $listener);
        }
    };
    $saysNo = static function (Event $event): void {
        $event->setArgument('result', [...$event->getArgument('result', []), false]);
    };
    $delete = static function (LabelsController $controller) use ($label): void {
        $controller->delete($label);
    };
    // The body of a change of state, where Joomla reads one when the process has no request of its own.
    $disable = static function (LabelsController $controller) use ($label): void {
        $GLOBALS['HTTP_RAW_POST_DATA'] = json_encode(['cid' => [$label], 'state' => 0]);

        try {
            $controller->changeState();
        } finally {
            unset($GLOBALS['HTTP_RAW_POST_DATA']);
        }
    };
    $noReason = '409 ' . Text::_('COM_ALFA_ACTION_REFUSED_NO_REASON');
    $check('[SP8] ★ a plugin that says no to a change of state and nothing else: 409 saying so, the state as it was', [
        $heard('onContentBeforeChangeState', $saysNo, $disable), $stored($labels, $label, 'state'),
    ], [$noReason, 1]);
    $ask('POST', 'v1/alfa/labels/state', ['cid' => [$label], 'state' => -2]);
    $check('[SP8] ★ a plugin that says no to a DELETE and nothing else: 409 saying so, never 204 for a record that is there', [$heard('onContentBeforeDelete', $saysNo, $delete), $stored($labels, $label, 'state')], [$noReason, -2]);
    $words = 'The label ' . $run . ' is printed on a shelf & stays.';
    $check('[SP8] ★ a plugin that says no to a DELETE in its own words: 409 with them, the record there', [
        $heard('onAlfaAdminBeforeDelete', static function (AdminBeforeDeleteEvent $event) use ($words): void {
            $event->getAdminContext()->addError($words);
        }, $delete), $stored($labels, $label, 'state'),
    ], ['409 ' . $words, -2]);
    $check('[SP8] ★ a plugin that fails while it is asked about a DELETE: 500 in plain words, not its own; nothing deleted', [
        $heard('onAlfaAdminBeforeDelete', static function () use ($run): void {
            throw new \RuntimeException("Table '{$run}.gone' doesn't exist");
        }, $delete), $stored($labels, $label, 'state'),
    ], ['500 ' . Text::_('COM_ALFA_DELETE_LISTENER_FAILED'), -2]);
} catch (\Throwable $e) {
    $check('[run] the run went through', $e::class . ': ' . $e->getMessage(), 'no Throwable');
}

// [SP9]
$check('[SP9] no PHP warning or error in any request', array_values(array_filter(array_merge(...($logs ?: [[]])))), []);
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'SP9');
$check('[SP9] every table of the shop\'s holds exactly the rows it held (' . \count($before) . ' read on a connection of the census\'s own under the shop\'s prefix), and no table was made there' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[SP9] no statement of the run, in any of its processes, named a table outside its prefix (IsolatedRun::refused())', IsolatedRun::refused(), []);

echo "\nstatus parity rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
