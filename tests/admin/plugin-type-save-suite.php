<?php

/**
 * A RECORD IS SAVED ONLY WITH A TYPE THAT IS AN INSTALLED PLUGIN OF ITS GROUP, FROM THE EDIT SCREEN AND THE REST API.
 *
 * A payment method, a shipping method, a product field and a checkout field keep the element of the plugin that runs
 * them as their type, and the code builds file paths from it. The Type list was never checked on save: a posted type
 * that is a path, or one no plugin has, was stored.
 *
 *   [PS1] ★ through the edit screen's path (its form, the form's validation, the model's save), a record of each kind
 *         with a type that is a path, or a type no plugin of its group has, is refused with the sentence that says
 *         why, and no row is written.
 *   [PS2] ★ with an installed type, a payment method, a shipping method and a product field are saved. A checkout
 *         field's row with one passes its table's check: a checkout field's save adds a column to the checkout's
 *         table, which no transaction takes back, so it is not saved here.
 *   [PS3] ★ through the REST API (POST: the controller the API dispatcher makes, through its add() up to the answer):
 *         the same refusals with the same sentences, and an installed type saved.
 *   [PS4] ★ a payment method whose plugin was uninstalled after it was made keeps its type on save; changed to another
 *         type no plugin has, it is refused.
 *   [PS5] the shop's records whose stored type is not an installed plugin of its group, counted (a note).
 *   [T1]  every table holds exactly the rows it held, read on a second connection, but those the shop writes on its
 *         own meanwhile (harness BackgroundTables); no row of the shop's changed and nothing was written outside this
 *         process's copies (ProcessSeam::untouched()).
 *
 * Fixtures: records of this run's own, in this process's copies of the method tables (harness OwnMethods) and of the
 * catalogue's, the item fields among them (harness HeldCatalogue), the saves sealed (ProcessSeam::seal()): a save that
 * reaches a table no copy holds is refused and named. Nothing is rolled back; the copies go with the connection.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/plugin-type-save-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnMethods.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
// Joomla's own words, which every request's application loads (CMSApplication::initialiseApp()) and a CLI run does
// not: core's REST save says the model's sentence inside JLIB_APPLICATION_ERROR_SAVE_FAILED ("... error: %s"), and
// the bare key, which has no %s, dropped it.
$app->getLanguage()->load('lib_joomla', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$app->loadDocument();

// The administrator's forms draw through its template, which a suite run from the site docroot does not find among
// the installed templates: an installed one is pinned, as the suites that draw the administrator's forms do.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;
$skipped = 0;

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

/** An arm this shop cannot run, said with its reason: never a pass. */
function skip(string $reason): void
{
    global $skipped;

    $skipped++;
    echo "  SKIP {$reason}\n";
}

echo "A record is saved only with a type that is an installed plugin of its group\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();
$runSuperUser = OwnShop::superUser($db, 'plugin-type-save');

$super = $runSuperUser;
check('fixture: a Super User acts', $super > 0, true);
$superUser = new User($super);
$app->loadIdentity($superUser);

$run = substr(bin2hex(random_bytes(4)), 0, 8);
$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$tags = $db->setQuery("SELECT lang_code FROM `{$p}languages` WHERE published = 1")->loadColumn() ?: [MultilingualHelper::getDefaultLanguageTag()];

/** The record's texts in every content language, as the edit screen posts them. */
$texts = static function (array $fields, string $base) use ($tags): array {
    $data = [];

    foreach ($tags as $tag) {
        foreach ($fields as $field) {
            $data[MultilingualHelper::buildLangFieldKey($field, (string) $tag)] = $base;
        }
    }

    return $data;
};
/** The same texts as a REST client sends them. */
$translations = static function (array $fields, string $base) use ($tags): array {
    $out = [];

    foreach ($tags as $tag) {
        $out[(string) $tag] = array_fill_keys($fields, $base);
    }

    return ['translations' => $out];
};

// Each kind: its model, its REST controller, its table, its texts, what its form needs besides, and an installed type.
$kinds = [
    'payments' => ['model' => 'Payment', 'rest' => 'Paymentmethods', 'table' => 'alfa_payments', 'texts' => ['name'], 'extra' => [], 'prefer' => 'standard', 'saved' => true],
    'shipments' => ['model' => 'Shipment', 'rest' => 'Shipmentmethods', 'table' => 'alfa_shipments', 'texts' => ['name'], 'extra' => ['price_entry_mode' => 'tax_included'], 'prefer' => 'standard', 'saved' => true],
    'itemfields' => ['model' => 'Itemfield', 'rest' => 'Itemfields', 'table' => 'alfa_item_fields', 'texts' => ['name'], 'extra' => [], 'prefer' => 'choice', 'saved' => true],
    'formfields' => ['model' => 'Formfield', 'rest' => 'Formfields', 'table' => 'alfa_form_fields', 'texts' => ['name', 'field_label'], 'extra' => [], 'prefer' => 'text', 'saved' => false],
];
$plugins = AlfaPluginHelper::get();

foreach ($kinds as $kind => $about) {
    $group = AlfaHelper::pluginGroup(type: $kind);
    $enabled = array_map(static fn ($id): string => $id->element, $plugins->available($group));
    $kinds[$kind]['group'] = $group;
    $kinds[$kind]['installed'] = \in_array($about['prefer'], $enabled, true) ? $about['prefer'] : ($enabled[0] ?? null);
}

$rows = static fn (string $table): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}{$table}`")->loadResult();
$path = '../../../../tmp/pt-' . $run;
$unknown = 'noplugin' . $run;
$notAName = Text::sprintf('COM_ALFA_PLUGIN_TYPE_NOT_A_NAME', $path);
$notInstalled = Text::sprintf('COM_ALFA_PLUGIN_TYPE_NOT_INSTALLED', $unknown);

/** The edit screen's save: the form, its validation, the model's save, the post as the screen sends it. */
$formSave = static function (string $kind, array $data) use ($app, $factory, $kinds): array {
    $model = $factory->createModel($kinds[$kind]['model'], 'Administrator', ['ignore_request' => true]);
    $app->getInput()->post->set('jform', $data);
    $app->getMessageQueue(true);

    try {
        $form = $model->getForm($data, false);
        $valid = $form ? $model->validate($form, $data) : false;

        if ($valid === false) {
            return ['saved' => false, 'error' => 'not valid: ' . implode(' ', array_map(static fn ($e): string => $e instanceof \Throwable ? $e->getMessage() : (string) $e, $model->getErrors())), 'id' => 0];
        }

        $saved = (bool) $model->save($valid);

        return ['saved' => $saved, 'error' => $saved ? '' : (string) $model->getError(), 'id' => $saved ? (int) $model->getState($model->getName() . '.id') : 0];
    } catch (\Throwable $e) {
        return ['saved' => false, 'error' => $e::class . ': ' . $e->getMessage(), 'id' => 0];
    } finally {
        $app->getInput()->post->set('jform', null);
        $app->getMessageQueue(true);
    }
};

$apiApp = $container->get(\Joomla\CMS\Application\ApiApplication::class);
$apiApp->loadLanguage($app->getLanguage());
$apiApp->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$apiFactory = $apiApp->bootComponent('com_alfa')->getMVCFactory();

/**
 * A REST POST: the body as a client sends it, to the controller the API dispatcher makes (the component's factory, so
 * it has its own name, form factory and router), through what its add() runs before the answer: the access check, the
 * refusal of keys a create does not write, and its own save. The answer add() then draws needs the JSON:API document a
 * CLI run has not; the id the save gives is what it would answer.
 */
$restSave = static function (string $kind, array $body) use ($app, $apiApp, $apiFactory, $kinds, $superUser): array {
    Factory::$application = $apiApp;
    $input = $apiApp->getInput();
    $input->set('option', 'com_alfa');
    $input->set('data', $body);
    $input->server->set('REQUEST_METHOD', 'POST');
    $apiApp->loadIdentity($superUser);
    $apiApp->getMessageQueue(true);

    try {
        $controller = $apiFactory->createController($kinds[$kind]['rest'], 'Api', [], $apiApp, $input);
        $id = (function (): mixed {
            if (!$this->allowAdd()) {
                throw new \RuntimeException('JLIB_APPLICATION_ERROR_CREATE_RECORD_NOT_PERMITTED');
            }

            $this->refuseUnwrittenKeys(update: false);

            return $this->save();
        })->call($controller);

        return ['saved' => true, 'error' => '', 'status' => 0, 'id' => (int) $id];
    } catch (\Throwable $e) {
        // The status the API's error handlers answer: a refused save's own code, else 400 (Joomla's for a Save).
        return ['saved' => false, 'error' => $e->getMessage(), 'status' => (int) $e->getCode() ?: 400, 'id' => 0];
    } finally {
        foreach (['data', 'jform'] as $key) {
            $input->set($key, null);
        }

        $input->post->set('jform', null);
        $input->server->set('REQUEST_METHOD', 'GET');
        $apiApp->getMessageQueue(true);
        Factory::$application = $app;
    }
};

// The texts' language tables, before the copies: a save that finds one missing makes it, and a copy is made of the
// tables there are.
foreach (['alfa_payments' => ['id_payment', ['name']], 'alfa_shipments' => ['id_shipment', ['name']], 'alfa_form_fields' => ['id_formfield', ['name', 'field_label']]] as $table => [$key, $fields]) {
    MultilingualHelper::ensureLangSchemaForData(tableName: '#__' . $table, primaryColumnName: $key, data: $texts($fields, 'PT'));
}

// The method tables and the catalogue's in this process's copies, then the seal. OwnMethods offers a method of each kind
// of the run's own there; the counts below are read before and after each save, so they do not change what is proven.
OwnMethods::engage(
    $db,
    payment: ['type' => $kinds['payments']['installed'] ?? 'standard', 'name' => 'PT payment ' . $run, 'params' => []],
    shipment: ['type' => $kinds['shipments']['installed'] ?? 'standard', 'name' => 'PT shipment ' . $run, 'params' => []],
);
HeldCatalogue::engage($db);
ProcessSeam::seal();

try {
    // ── PS1 / PS2 the edit screen ───────────────────────────────────────────
    echo "PS1 the edit screen refuses a type that is a path or names no plugin\n";

    foreach ($kinds as $kind => $about) {
        $data = static fn (string $type): array => ['id' => 0, 'state' => 0, 'type' => $type] + $texts($about['texts'], "PT {$kind} {$run}") + $about['extra'];
        $held = $rows($about['table']);
        $refused = [$formSave($kind, $data($path)), $formSave($kind, $data($unknown))];
        check(
            "[PS1] ★ {$kind}: a type that is a path and a type no plugin of {$about['group']} has are refused with the sentence, no row written",
            [array_map(static fn (array $save): array => [$save['saved'], $save['error']], $refused), $rows($about['table'])],
            [[[false, $notAName], [false, $notInstalled]], $held],
        );

        if ($about['installed'] === null) {
            skip("[PS2] {$kind}: no plugin of {$about['group']} is enabled on this shop");

            continue;
        }

        if ($about['saved']) {
            $saved = $formSave($kind, $data($about['installed']));
            $kinds[$kind]['formId'] = $saved['id'];
            check("[PS2] ★ {$kind}: with the installed type {$about['installed']} it is saved", [$saved['saved'], $saved['error'], $rows($about['table'])], [true, '', $held + 1]);
        } else {
            $table = $factory->createModel($about['model'], 'Administrator', ['ignore_request' => true])->getTable();
            $table->bind(['id' => 0, 'type' => $about['installed']]);
            check("[PS2] ★ {$kind}: a row with the installed type {$about['installed']} passes its table's check (not saved: its save adds a column)", [$table->check(), (string) $table->getError()], [true, '']);
        }
    }

    // ── PS3 REST ────────────────────────────────────────────────────────────
    echo "PS3 the REST API likewise\n";

    foreach ($kinds as $kind => $about) {
        $body = static fn (string $type): array => ['type' => $type] + $translations($about['texts'], "PT rest {$kind} {$run}") + $about['extra'];
        $held = $rows($about['table']);
        $refused = [$restSave($kind, $body($path)), $restSave($kind, $body($unknown))];
        check(
            "[PS3] ★ {$kind}: POST with a type that is a path and with a type no plugin has is refused with the sentence, 400 as every refused save, no row written",
            [array_map(static fn (array $save): array => [$save['saved'], $save['status']], $refused), str_contains($refused[0]['error'], $notAName), str_contains($refused[1]['error'], $notInstalled), $rows($about['table'])],
            [[[false, 400], [false, 400]], true, true, $held],
        );

        if ($refused[0]['error'] !== '' && !str_contains($refused[0]['error'], $notAName)) {
            echo "  note [PS3] {$kind} answered: {$refused[0]['error']}\n";
        }

        if ($about['installed'] === null || !$about['saved']) {
            continue;
        }

        $saved = $restSave($kind, $body($about['installed']));
        check("[PS3] ★ {$kind}: POST with the installed type {$about['installed']} is saved", [$saved['saved'], $saved['error'], $rows($about['table'])], [true, '', $held + 1]);
    }

    // ── PS4 a method whose plugin is gone ───────────────────────────────────
    echo "PS4 a method keeps the type of a plugin uninstalled since\n";
    $methodId = (int) ($kinds['payments']['formId'] ?? 0);

    if ($methodId <= 0) {
        skip('[PS4] no payment method was saved in PS2 to keep its type');
    } else {
        $gone = 'gone' . $run;
        ProcessSeam::update('alfa_payments', ['type' => $gone], ['id' => $methodId]);
        $again = static fn (string $type): array => ['id' => $methodId, 'state' => 0, 'type' => $type] + $texts(['name'], "PT payments kept {$run}");
        $kept = $formSave('payments', $again($gone));
        $changed = $formSave('payments', $again('other' . $run));
        $stored = (string) $db->setQuery("SELECT type FROM `{$p}alfa_payments` WHERE id = {$methodId}")->loadResult();
        check(
            '[PS4] ★ saved with its own type unchanged though no plugin has it; changed to another type no plugin has, refused, the stored type kept',
            [$kept['saved'], $kept['error'], $changed['saved'], $changed['error'], $stored],
            [true, '', false, Text::sprintf('COM_ALFA_PLUGIN_TYPE_NOT_INSTALLED', 'other' . $run), $gone],
        );
    }
} finally {
    ProcessSeam::unseal();
}

// ── PS5 the shop's own records ───────────────────────────────────────────────
echo "PS5 the shop's records whose type is not an installed plugin of its group\n";
$stray = [];

foreach (['alfa_payments' => 'alfa-payments', 'alfa_shipments' => 'alfa-shipments', 'alfa_form_fields' => 'alfa-form-fields', 'alfa_item_fields' => 'alfa-item-fields'] as $table => $group) {
    $found = $oracle->setQuery(
        "SELECT t.id, t.type, t.type COLLATE utf8mb4_bin REGEXP '^[a-z0-9_-]+$' AS is_a_name FROM `{$p}{$table}` t"
        . " LEFT JOIN `{$p}extensions` e ON e.type = 'plugin' AND e.folder = " . $oracle->quote($group) . ' AND e.element COLLATE utf8mb4_bin = t.type COLLATE utf8mb4_bin'
        . ' WHERE e.extension_id IS NULL ORDER BY t.id',
    )->loadObjectList() ?: [];
    $stray[$table] = array_map(static fn (object $row): string => '#' . $row->id . ' ' . json_encode((string) $row->type, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ((int) $row->is_a_name === 1 ? '' : ' (no plugin name)'), $found);
}

foreach ($stray as $table => $found) {
    echo "  note [PS5] {$table}: " . \count($found) . ($found === [] ? '' : ': ' . implode(', ', $found)) . "\n";
}

// ── T1 ──────────────────────────────────────────────────────────────────────
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
check('[T1] no row of the shop\'s changed and nothing was written outside this process\'s copies', ProcessSeam::untouched(), []);

echo "\nplugin type save: {$pass} passed, {$fail} failed, {$skipped} skipped\n";

exit($fail === 0 ? 0 : 1);
