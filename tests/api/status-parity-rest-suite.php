<?php

/**
 * Every list's Change status over REST, run by the code the list's buttons run and asking what they ask: Publish,
 * Unpublish, Archive and Trash (a webhook's Enable and Pause, an order's Trash and Restore), Feature and Unfeature, and
 * a checkout field's chips. The list asks Change State alone for each; over REST each is its own route asking the same,
 * where a PATCH asks Edit.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. A request in another
 * process reads only what is committed, so the label and the unpublished category of the run's own, made over REST, are
 * committed, and removed by id on every exit path through the API's own delete, from the trash, with what the shop
 * derives from them: their names in each language go with them; what the runner owes for a save (the catalogue's
 * rebuild, the setup checklist's run) stays in the run's copies of its tables (below); the lines the API's writes left
 * in Joomla's action log go with the run's user. Neither has products, so no search words and no price index row name
 * them. The webhooks are the run's copy of the shop's (harness/ProcessSeam.php), with the runner's tables the seam
 * holds, and read back: every request holds the run's copies, says what it wrote there, and the suite holds it for
 * itself and the next request (ProcessSeam::readBack(), carry()). The run's webhook, made paused over REST, lives in
 * those copies only. Its save checks its address resolves to public addresses, so it is at https://example.com, a name
 * reserved for examples (RFC 2606): nothing but that lookup leaves the server, and the arm checks the copies owe it no
 * delivery and no delivery job; a save at a .invalid address is refused. No order and no checkout field is changed: an
 * order's routes are asked of one that does not exist, and a checkout field's chip is asked for the level the field
 * already has.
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
 *         plugin's, when the shop has one) refused at its pointer and kept as it was; one at a .invalid address is not
 *         made (422 at /url, naming the address); no delivery is owed the run's
 *   [SP5] ★ an order's state: a PATCH refused, naming the list's route; the route refuses a state the Orders list does not
 *         set (0) and an order that does not exist
 *   [SP6] ★ a checkout field's chip: a system field asked below what its role needs stored at that level (as it was),
 *         the field answered with meta.visibility and the list's sentence; refused at their pointers: a section and a
 *         level the chips do not offer, a level sent as text; a field that does not exist 404
 *   [SP9] no PHP warning or error in any request; nothing of the run is left: every table holds exactly the rows it
 *         held, counted on a second connection, no shop row changed (ProcessSeam::untouched()), and Joomla's action log
 *         holds no line of the run's user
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
CliSessionRow::watch();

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
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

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
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($conf->get('dbtype'), [
    'host' => $conf->get('host'), 'user' => $conf->get('user'), 'password' => $conf->get('password'),
    'database' => $conf->get('db'), 'prefix' => $p,
]);

$pass = 0;
$fail = 0;

function check(string $what, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
}

echo "Every list's Change status over REST\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection. */
$census = static function () use ($oracle, $p): array {
    $out = [];

    foreach ($oracle->setQuery("SHOW TABLES LIKE '" . str_replace('_', '\\_', $p) . "%'")->loadColumn() as $table) {
        if (str_contains($table, 'session')) {
            continue;
        }

        $out[$table] = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$table}`")->loadResult();
    }

    return $out;
};

$before = $census();
$run = 'SP' . strtoupper(bin2hex(random_bytes(3)));
$since = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
// The run's own Super User is made before the seam holds anything: it is a row of the shop's users, removed by close().
$api = ApiCall::open($db, (string) $app->get('secret'));
register_shutdown_function(static fn () => $api->close());
// The webhooks are this process's copy, read back from every request (the header).
ProcessSeam::engage($db, 'alfa_outbound_consumers');
ProcessSeam::readBack('alfa_outbound_consumers');
$languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());

$logs = [];

/** One request as a REST client sends it, its PHP problems kept, what it wrote to the webhooks, their deliveries, the bells and the queue held for the suite and the next request. */
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];

    foreach (['alfa_outbound_consumers', 'alfa_outbound_deliveries', 'alfa_notifications', 'alfa_tasks'] as $table) {
        ProcessSeam::carry($answer['runner'], $table);
    }

    return $answer;
};

// The run's rows, removed by id on every exit path: the label and the category through the API's own delete, from the
// trash; what the API's writes logged as the run's user. The webhook lives in the run's copies.
/** @var array{labels: list<int>, categories: list<int>, webhooks: list<int>, user: int} $owned */
$owned = ['labels' => [], 'categories' => [], 'webhooks' => [], 'user' => $api->userId];
$teardown = static function () use (&$owned, $db, $p, $since, $ask): void {
    $logged = [];

    foreach (['labels', 'categories'] as $resource) {
        foreach (array_values(array_filter(array_map('intval', $owned[$resource]), static fn (int $id): bool => $id > 0)) as $id) {
            $ask('POST', 'v1/alfa/' . $resource . '/state', ['cid' => [$id], 'state' => -2]);
            $ask('DELETE', 'v1/alfa/' . $resource . '/' . $id);
            $logged[] = $id;
        }

        $owned[$resource] = [];
    }

    foreach (array_values(array_filter(array_map('intval', $owned['webhooks']), static fn (int $id): bool => $id > 0)) as $id) {
        $logged[] = $id;
    }

    $owned['webhooks'] = [];

    if ($logged !== []) {
        $db->setQuery("DELETE FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN (" . implode(',', $logged) . ') AND user_id = ' . (int) $owned['user']
            . ' AND log_date >= ' . $db->quote($since))->execute();
    }
};
register_shutdown_function($teardown);

/** A text in every content language, as a write sends it. */
$named = static fn (string $text): array => ['translations' => array_fill_keys($languages, ['name' => $text])];
$meta = static fn (array $answer, string $key): mixed => $answer['json']['meta'][$key] ?? null;
$errors = static fn (array $answer): array => array_map(
    static fn (array $error): string => (int) ($error['code'] ?? 0) . ' ' . (string) ($error['source']['pointer'] ?? ''),
    (array) ($answer['json']['errors'] ?? []),
);
/** One column of one row, as the suite reads it: the run's copy of a table the seam holds, the shop's table otherwise; null when the row is not there. */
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
    check('[SP1] ★ each list\'s Change status as its toolbar draws it is the one its model declares (the states, and Feature); no list the suite does not know', [$declared, $unknown], [$drawn, []]);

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
    check('[SP1] ★ the API routes page lists each list\'s Change status route, running its task and asking the list\'s Change State alone', $routed, $expected);
    check('[SP1] ★ a resource whose list has no Change status has no route (404); a PATCH still asks Edit', [
        (int) $ask('POST', 'v1/alfa/users/state', ['cid' => [1], 'state' => 0])['status'], $patch,
    ], [404, ['v1/alfa/labels/:id' => ['alfa.labels.edit'], 'v1/alfa/webhooks/:id' => ['alfa.webhooks.edit']]]);

    // [SP2] A label of the run's, unpublished, through the Labels list's buttons.
    $made = $ask('POST', 'v1/alfa/labels', $named($run . ' label') + ['state' => 0]);
    $owned['labels'][] = $label = (int) ($made['json']['data']['id'] ?? 0);
    $labels = '#__alfa_labels';
    $published = $ask('POST', 'v1/alfa/labels/state', ['cid' => [$label], 'state' => 1, 'note' => $run]);
    $again = $ask('POST', 'v1/alfa/labels/state', ['cid' => [$label], 'state' => 1]);
    check('[SP2] ★ Publish: 200, the label changed now, its state 1, a key the change does not take a warning; again 200, nothing changed', [
        (int) $made['status'], $label > 0, (int) $published['status'], $changed($published, 'state'), $stored($labels, $label, 'state'),
        array_column((array) $meta($published, 'warnings'), 'pointer'), (int) $again['status'], $changed($again, 'state'),
    ], [201, true, 200, ['cid' => [$label], 'state' => 1, 'changed' => [$label], 'kept' => []], 1, ['/note'], 200, ['cid' => [$label], 'state' => 1, 'changed' => [], 'kept' => []]]);

    $archived = $ask('POST', 'v1/alfa/labels/state', ['cid' => [$label], 'state' => 2]);
    $untrashedDelete = $ask('DELETE', 'v1/alfa/labels/' . $label);
    check('[SP2] ★ Archive: its state 2; a DELETE out of the trash 409, naming the list\'s Trash, the label kept', [
        (int) $archived['status'], $stored($labels, $label, 'state'), (int) $untrashedDelete['status'],
        str_contains(ApiCall::errorTitle($untrashedDelete), 'POST v1/alfa/labels/state'), $stored($labels, $label, 'state'),
    ], [200, 2, 409, true, 2]);

    $labelMissing = $missing($labels);
    check('[SP2] ★ refused at their pointers, nothing changed: a state the list does not set, no list of records, an id that is not one, a record that does not exist', [
        $errors($ask('POST', 'v1/alfa/labels/state', ['cid' => [$label], 'state' => 5])),
        $errors($ask('POST', 'v1/alfa/labels/state', ['cid' => $label, 'state' => 1])),
        $errors($ask('POST', 'v1/alfa/labels/state', ['cid' => [$label, 'x'], 'state' => 1])),
        $errors($ask('POST', 'v1/alfa/labels/state', ['cid' => [$labelMissing], 'state' => 1])),
        $stored($labels, $label, 'state'),
    ], [['422 /state'], ['422 /cid'], ['422 /cid/1'], ['422 /cid/0'], 2]);

    $trashed = $ask('POST', 'v1/alfa/labels/state', ['cid' => [$label], 'state' => -2]);
    $deleted = $ask('DELETE', 'v1/alfa/labels/' . $label);

    if ((int) $deleted['status'] === 204) {
        $owned['labels'] = [];
    }

    check('[SP2] ★ Trash: its state -2; then DELETE 204, the label gone', [
        (int) $trashed['status'], $changed($trashed, 'state'), (int) $deleted['status'], $stored($labels, $label, 'state'),
    ], [200, ['cid' => [$label], 'state' => -2, 'changed' => [$label], 'kept' => []], 204, null]);

    // [SP3] Feature and Unfeature of an unpublished category of the run's.
    $made = $ask('POST', 'v1/alfa/categories', $named($run . ' category') + ['parent_id' => 0, 'state' => 0]);
    $owned['categories'][] = $category = (int) ($made['json']['data']['id'] ?? 0);
    $categories = '#__alfa_categories';
    $featured = $ask('POST', 'v1/alfa/categories/featured', ['cid' => [$category], 'featured' => 1]);
    $flagOn = $stored($categories, $category, 'featured');
    $unfeatured = $ask('POST', 'v1/alfa/categories/featured', ['cid' => [$category], 'featured' => 0]);
    check('[SP3] ★ Feature, then Unfeature: 200 each, the category changed now, the flag stored', [
        (int) $made['status'], (int) $featured['status'], $changed($featured, 'featured'), $flagOn,
        (int) $unfeatured['status'], $changed($unfeatured, 'featured'), $stored($categories, $category, 'featured'),
    ], [201, 200, ['cid' => [$category], 'featured' => 1, 'changed' => [$category], 'kept' => []], 1,
        200, ['cid' => [$category], 'featured' => 0, 'changed' => [$category], 'kept' => []], 0]);
    check('[SP3] ★ a value but 1 or 0 422 at /featured, nothing changed; a list without Feature has no route (404)', [
        $errors($ask('POST', 'v1/alfa/categories/featured', ['cid' => [$category], 'featured' => 2])), $stored($categories, $category, 'featured'),
        (int) $ask('POST', 'v1/alfa/labels/featured', ['cid' => [1], 'featured' => 1])['status'],
    ], [['422 /featured'], 0, 404]);

    // [SP4] A webhook of the run's copy, made paused: Enable, then Pause at once. A save checks its address resolves to
    // public addresses: one at a .invalid host is not made.
    $consumers = OutboundFeed::CONSUMERS;
    $invalid = $ask('POST', 'v1/alfa/webhooks', ['name' => $run . ' invalid', 'url' => 'https://' . strtolower($run) . '.invalid/hook', 'topics' => [OutboundTopics::STOCK], 'state' => 0]);
    check('[SP4] ★ a webhook at a .invalid address is not made: 422 at /url, naming the address', [
        (int) $invalid['status'], $errors($invalid), str_contains(ApiCall::errorTitle($invalid), Text::sprintf('COM_ALFA_WEBHOOK_ERROR_URL', Text::_(OutboundAddressRefused::NOT_PUBLIC))),
        (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($consumers) . ' WHERE name = ' . $db->quote($run . ' invalid'))->loadResult(),
    ], [422, ['422 /url'], true, 0]);
    $made = $ask('POST', 'v1/alfa/webhooks', ['name' => $run . ' hook', 'url' => 'https://example.com/alfa-suite-' . strtolower($run), 'topics' => [OutboundTopics::ORDER_STATUS, OutboundTopics::STOCK], 'state' => 0]);
    $owned['webhooks'][] = $webhook = (int) ($made['json']['data']['id'] ?? 0);
    $enabled = $ask('POST', 'v1/alfa/webhooks/state', ['cid' => [$webhook], 'state' => 1]);
    $enabledState = $stored($consumers, $webhook, 'state');
    $paused = $ask('POST', 'v1/alfa/webhooks/state', ['cid' => [$webhook], 'state' => 0]);
    check('[SP4] ★ Enable, then Pause: 200 each, the webhook changed now, its state stored', [
        (int) $made['status'], (int) $enabled['status'], $changed($enabled, 'state'), $enabledState,
        (int) $paused['status'], $changed($paused, 'state'), $stored($consumers, $webhook, 'state'),
    ], [201, 200, ['cid' => [$webhook], 'state' => 1, 'changed' => [$webhook], 'kept' => []], 1,
        200, ['cid' => [$webhook], 'state' => 0, 'changed' => [$webhook], 'kept' => []], 0]);

    $plugin = (int) $db->setQuery('SELECT COALESCE(MIN(id), 0) FROM ' . $db->quoteName($consumers) . ' WHERE kind <> ' . $db->quote(OutboundConsumers::KIND_WEBHOOK))->loadResult();
    $pluginState = $plugin > 0 ? $stored($consumers, $plugin, 'state') : null;
    $pluginAsked = $plugin > 0 ? $errors($ask('POST', 'v1/alfa/webhooks/state', ['cid' => [$plugin], 'state' => $pluginState === 1 ? 0 : 1])) : ['422 /cid/0'];

    if ($plugin === 0) {
        echo "  note [SP4] the shop has no plugin's consumer: a consumer that is not a webhook is not asked\n";
    }

    check('[SP4] ★ Archive refused (the list sets 1 and 0); a consumer that is not a webhook refused at its pointer, kept as it was', [
        $errors($ask('POST', 'v1/alfa/webhooks/state', ['cid' => [$webhook], 'state' => 2])), $stored($consumers, $webhook, 'state'),
        $pluginAsked, $plugin > 0 ? $stored($consumers, $plugin, 'state') : null,
    ], [['422 /state'], 0, ['422 /cid/0'], $pluginState]);
    check('[SP4] the webhook is the run\'s copy\'s alone, and its save, Enable and Pause owe it no delivery and no delivery job', [
        $webhook > ProcessSeam::base(),
        (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' WHERE consumer_id = ' . $webhook)->loadResult(),
        (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName(Tasks::TABLE) . ' WHERE scope_key = ' . $db->quote(OutboundDeliveryJob::NAME . ':' . $webhook))->loadResult(),
    ], [true, 0, 0]);

    // [SP5] An order's state, asked of an order that does not exist: refused before anything is read.
    $orderMissing = $missing('#__alfa_orders');
    $patched = $ask('PATCH', 'v1/alfa/orders/' . $orderMissing, ['state' => -2]);
    check('[SP5] ★ an order\'s state: a PATCH refused (422), naming the Orders list\'s route; the route refuses state 0 and an order that does not exist', [
        (int) $patched['status'], str_contains(ApiCall::errorTitle($patched), 'POST v1/alfa/orders/state'),
        $errors($ask('POST', 'v1/alfa/orders/state', ['cid' => [$orderMissing], 'state' => 0])),
    ], [422, true, ['422 /state', '422 /cid/0']]);

    // [SP6] A checkout field's chip, asked for the level the field keeps: a system field below what its role needs is
    // stored at that level, which it already has; otherwise a field's own level in its first section.
    $fields = $oracle->setQuery('SELECT id, role, is_system, registration, shipping, billing FROM ' . $oracle->quoteName('#__alfa_form_fields') . ' ORDER BY is_system DESC, id')->loadAssocList() ?: [];
    $pick = null;

    foreach ($fields as $row) {
        foreach (FormfieldModel::VISIBILITY_SECTIONS as $section) {
            $floor = (int) $row['is_system'] === 1 ? RoleRegistry::floor((string) $row['role'], $section) : 0;

            if ($floor > 0 && (int) $row[$section] === $floor) {
                $pick = [(int) $row['id'], $section, 0, $floor];

                break 2;
            }
        }
    }

    if ($pick === null && $fields !== []) {
        $pick = [(int) $fields[0]['id'], 'registration', (int) $fields[0]['registration'], (int) $fields[0]['registration']];
        echo "  note [SP6] no system field sits at its role's level: the chip is asked for a field's own level\n";
    }

    if ($pick === null) {
        echo "  note [SP6] the shop has no checkout field: the chip is asked only of one that does not exist\n";
    } else {
        [$fieldId, $section, $asked, $kept] = $pick;
        $set = $ask('POST', 'v1/alfa/formfields/' . $fieldId . '/visibility', ['section' => $section, 'level' => $asked]);
        check('[SP6] ★ the chip: 200, the field answered, meta.visibility the level stored, the list\'s sentence; the field as it was', [
            (int) $set['status'], (string) ($set['json']['data']['id'] ?? ''), $meta($set, 'visibility'), (string) $meta($set, 'message') !== '', $stored('#__alfa_form_fields', $fieldId, $section),
        ], [200, (string) $fieldId, ['section' => $section, 'level' => $kept], true, $kept]);
        check('[SP6] ★ refused at their pointers: a section and a level the chips do not offer, a level sent as text', [
            $errors($ask('POST', 'v1/alfa/formfields/' . $fieldId . '/visibility', ['section' => 'nosuch', 'level' => 3])),
            $errors($ask('POST', 'v1/alfa/formfields/' . $fieldId . '/visibility', ['section' => $section, 'level' => (string) $kept])),
            $stored('#__alfa_form_fields', $fieldId, $section),
        ], [['422 /section', '422 /level'], ['422 /level'], $kept]);
    }

    check('[SP6] ★ a field that does not exist: 404', (int) $ask('POST', 'v1/alfa/formfields/' . $missing('#__alfa_form_fields') . '/visibility', ['section' => 'registration', 'level' => 1])['status'], 404);
} catch (\Throwable $e) {
    check('[run] the run went through', $e::class . ': ' . $e->getMessage(), 'no Throwable');
} finally {
    $teardown();
    $api->close();
}

// [SP9]
check('[SP9] no PHP warning or error in any request', array_values(array_filter(array_merge(...array_values($logs ?: [[]])))), []);
$after = $census();
$moved = [];

foreach ($before as $key => $countBefore) {
    if (($after[$key] ?? null) !== $countBefore && !BackgroundTables::owns(table: $key, prefix: $p)) {
        $moved[$key] = [$countBefore, $after[$key] ?? null];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [SP9] {$busy}\n";
}

check('[SP9] nothing of the run is left: every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);
check('[SP9] no shop row changed and none of the run\'s reached the shop: its webhook, and what the runner owed for its saves, lived in the run\'s copies', ProcessSeam::untouched(), []);
check('[SP9] Joomla\'s action log holds no line of the run\'s user: what the label\'s, the category\'s and the webhook\'s writes logged is gone',
    (int) $oracle->setQuery('SELECT COUNT(*) FROM ' . $oracle->quoteName('#__action_logs') . ' WHERE user_id = ' . (int) $owned['user'])->loadResult(), 0);

echo "\nstatus parity rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
