<?php

/**
 * A CHECKOUT FIELD IS SAVED WITH ITS COLUMN, OR NOT AT ALL.
 *
 * A checkout field keeps its values in a column of the customers' details (#__alfa_user_info). Its save wrote the
 * field's row first and made or renamed the column after it, on the same connection, waiting for the table as long as
 * the server allows (a year, by default) while every checkout waited behind it. MySQL commits a transaction before a
 * schema change, so a change that failed left a new field without its column, or a renamed one whose row named a
 * column the table does not have. The row, its texts and its visibility are now written in a transaction and the
 * column changed last on a connection of its own, waiting at most SchemaChange::LOCK_WAIT seconds: a change that fails
 * rolls the row back, and the refusal says why (409 over the REST API).
 *
 *   [FS1] ★ a new field whose column cannot be made (another connection holds the customers' details): refused after
 *         the wait with the sentence that names the column and the reason, 409; no row, no texts, no visibility, no
 *         column.
 *   [FS2] ★ the same field saved while nothing holds them: its row, its texts, its visibility and its column, the row
 *         naming the column.
 *   [FS3] ★ a rename whose column cannot be renamed: refused, 409; the row keeps its name and its texts, the column
 *         its name.
 *   [FS4] ★ the rename saved: the row and the column take the new name together, the old column is gone.
 *   [FS5] ★ a saved field's type does not change: another type is refused, 409, the row as it was; another sql_type
 *         is not written, the field keeps its own.
 *   [FS6] ★ inside a transaction already open, a save that would change a column is refused, 409, and nothing changes.
 *   [FS7] ★ over the REST API a PATCH of another type is answered with the model's refusal, its status 409 and its
 *         sentence, not core's 400.
 *   [FS8] ★ a new field whose column type is not one a checkout field can have: refused with the sentence, 409, no
 *         row and no column (it threw, and the edit screen showed an error page).
 *   [FS9] ★ a rename keeps the column's type, collation and comment, read from the column as it stands (it kept only
 *         the type).
 *   [FS10] ★ a place field's column gets its key in the table the model works on, the stand-in here; the shop's
 *         customers' details keep the keys they had (the keys were made on the shop's table whatever the model's).
 *   [T1]  every table holds exactly the rows it held, read on a second connection, but those the shop writes on its
 *         own meanwhile (harness BackgroundTables).
 *
 * Fixtures: the run's own checkout fields, saved through the edit screen's path (the form, its validation, the
 * model's save), and a stand-in for the customers' details (#__alfa_user_info_fs<run>: an id per address, and the
 * run's columns) that the model is pointed at. A schema change commits by itself, so the run holds no transaction:
 * every fixture is removed at the end, whatever failed. A save that makes a column keys the place columns of the
 * stand-in only. Both connections wait for a table at most 30 seconds, so a save
 * that waits longer fails here instead of holding the run. FS1 and FS3 each wait SchemaChange::LOCK_WAIT seconds.
 *
 * WHERE IT RUNS. The run's fields are saved as the edit screen saves them, in the shop's real table of checkout fields:
 * published, and shown in the delivery section to every visitor. For as long as the run lasts, every checkout of the
 * site would show them. The suite therefore runs only on a site the relay laid fresh for the run
 * (harness/DisposableSite.php). Everywhere else it ends with 2 (skipped) before its first fixture, saying why.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/checkout-field-save-suite.php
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
use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\SchemaChange;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Model\FormfieldModel;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/DisposableSite.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('lib_joomla', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
MailOff::engage();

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

// The run's fields are the edit screen's: published and shown in the delivery section to every visitor, from the
// shop's real table of checkout fields. Only a site laid fresh for the run may show them (the header).
$notFresh = DisposableSite::refusal(root: JPATH_ROOT, database: (string) $conf->get('db'), prefix: $p);

if ($notFresh !== null) {
    echo "skipped: the run's checkout fields would show in the delivery section of every checkout while it runs; {$notFresh}\n";
    exit(2);
}

foreach ([$db, $oracle] as $connection) {
    $connection->setQuery('SET SESSION lock_wait_timeout = 30')->execute();
}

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

echo "A checkout field is saved with its column, or not at all\n", str_repeat('=', 70), "\n";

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

$runSuperUser = OwnShop::superUser($db, 'checkout-field-save');
$before = $census();

$super = $runSuperUser;
check('fixture: a Super User acts', $super > 0, true);
$superUser = new User($super);
$app->loadIdentity($superUser);

$run = substr(bin2hex(random_bytes(4)), 0, 8);
$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$scratch = '#__alfa_user_info_fs' . $run;
$tags = $db->setQuery("SELECT lang_code FROM `{$p}languages` WHERE published = 1")->loadColumn() ?: [MultilingualHelper::getDefaultLanguageTag()];
$languageTables = array_values(array_filter(
    array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags()),
    static fn (string $tag): bool => MultilingualHelper::hasLanguageTable(tableName: '#__alfa_form_fields', langTag: $tag),
));
$languageTables = array_map(static fn (string $tag): string => '#__alfa_form_fields_' . $tag, $languageTables);
$madeIds = [];
$madeNames = [];
$busy = Text::sprintf('COM_ALFA_FORMFIELD_TABLE_BUSY', SchemaChange::LOCK_WAIT);

/** The edit screen's data of a checkout field: its type, its column name, its label in every language, a group that sees it. */
$fieldData = static function (string $name, string $label, int $id = 0, string $type = 'text', string $sqlType = 'varchar(255)') use ($tags): array {
    $data = [
        'id' => $id, 'type' => $type, 'field_name' => $name, 'state' => 1,
        'registration' => 0, 'shipping' => 1, 'billing' => 0,
        'usergroups' => ['1'], 'formfieldsparams' => ['sql_type' => $sqlType],
    ];

    foreach ($tags as $tag) {
        foreach (['name', 'field_label'] as $field) {
            $data[MultilingualHelper::buildLangFieldKey($field, (string) $tag)] = $label;
        }
    }

    return $data;
};

/** The edit screen's save, its model pointed at the stand-in: the form, its validation, the model's save, the post as the screen sends it. */
$formSave = static function (array $data) use ($app, $factory, $scratch, &$madeIds, &$madeNames): array {
    $model = $factory->createModel('Formfield', 'Administrator', ['ignore_request' => true]);
    (new ReflectionProperty(FormfieldModel::class, 'orderUserInfoTableName'))->setValue($model, $scratch);
    $app->getInput()->post->set('jform', $data);
    $app->getMessageQueue(true);
    $madeNames[] = (string) $data['field_name'];

    try {
        $form = $model->getForm($data, false);
        $valid = $form ? $model->validate($form, $data) : false;

        if ($valid === false) {
            return ['saved' => false, 'error' => 'not valid: ' . implode(' ', array_map(static fn ($e): string => $e instanceof \Throwable ? $e->getMessage() : (string) $e, $model->getErrors())), 'status' => 0, 'id' => 0];
        }

        $saved = (bool) $model->save($valid);
        $error = $model->getError(null, false);
        $id = $saved ? (int) $model->getState($model->getName() . '.id') : 0;

        if ($id > 0) {
            $madeIds[$id] = true;
        }

        return [
            'saved' => $saved,
            'error' => $saved ? '' : (string) $model->getError(),
            'status' => $error instanceof RefusedException ? $error->refusal->status : 0,
            'id' => $id,
        ];
    } catch (\Throwable $e) {
        return ['saved' => false, 'error' => 'thrown ' . $e::class . ': ' . $e->getMessage(), 'status' => 0, 'id' => 0];
    } finally {
        $app->getInput()->post->set('jform', null);
        $app->getMessageQueue(true);
    }
};

/** A field as the database holds it, read on the second connection: its row by its id or its name, its texts, its visibility, the stand-in's columns of its names. */
$held = static function (int $id, array $names) use ($oracle, $scratch, $languageTables): array {
    $row = $id > 0
        ? $oracle->setQuery('SELECT ' . $oracle->quoteName('field_name') . ', ' . $oracle->quoteName('type') . ', ' . $oracle->quoteName('params') . ' FROM ' . $oracle->quoteName('#__alfa_form_fields') . ' WHERE ' . $oracle->quoteName('id') . ' = ' . $id)->loadAssoc()
        : null;
    $byName = (int) $oracle->setQuery('SELECT COUNT(*) FROM ' . $oracle->quoteName('#__alfa_form_fields') . ' WHERE ' . $oracle->quoteName('field_name') . ' IN (' . implode(',', array_map([$oracle, 'quote'], $names)) . ')')->loadResult();
    $labels = [];

    foreach ($languageTables as $table) {
        $label = $id > 0 ? $oracle->setQuery('SELECT ' . $oracle->quoteName('field_label') . ' FROM ' . $oracle->quoteName($table) . ' WHERE ' . $oracle->quoteName('id_formfield') . ' = ' . $id)->loadResult() : null;

        if ($label !== null) {
            $labels[] = (string) $label;
        }
    }

    $columns = array_map('strval', array_keys($oracle->getTableColumns($scratch)));

    return [
        'name' => $row['field_name'] ?? null,
        'type' => $row['type'] ?? null,
        'sql_type' => $row !== null ? ((json_decode((string) $row['params'], true) ?: [])['sql_type'] ?? null) : null,
        'rows_by_name' => $byName,
        'labels' => array_values(array_unique($labels)),
        'visibility' => $id > 0 ? (int) $oracle->setQuery('SELECT COUNT(*) FROM ' . $oracle->quoteName('#__alfa_form_fields_usergroups') . ' WHERE ' . $oracle->quoteName('field_id') . ' = ' . $id)->loadResult() : 0,
        'columns' => array_values(array_intersect($names, $columns)),
    ];
};

/** A save while another connection holds the stand-in in an open transaction; how long it waited. */
$whileHeld = static function (array $data) use ($oracle, $scratch, $formSave): array {
    $oracle->transactionStart();

    try {
        $oracle->setQuery('SELECT COUNT(*) FROM ' . $oracle->quoteName($scratch))->loadResult();
        $started = microtime(true);
        $saved = $formSave($data);
        $saved['waited'] = microtime(true) - $started;
    } finally {
        $oracle->transactionRollback();
    }

    return $saved;
};
$waitedTheBound = static fn (float $waited): bool => $waited >= SchemaChange::LOCK_WAIT - 1 && $waited < SchemaChange::LOCK_WAIT + 30;

try {
    $db->setQuery(
        'CREATE TABLE ' . $db->quoteName($scratch) . ' (' . $db->quoteName('id') . ' int(11) NOT NULL AUTO_INCREMENT, '
        . $db->quoteName('id_user') . ' int(11) NOT NULL DEFAULT 0, PRIMARY KEY (' . $db->quoteName('id') . '))'
        . ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    )->execute();
    $name = 'fs' . $run . '_a';
    $renamed = 'fs' . $run . '_b';

    // ── FS1 a new field whose column cannot be made ─────────────────────────
    echo "FS1 a new field whose column cannot be made\n";
    $refused = $whileHeld($fieldData($name, 'FS made ' . $run));
    check(
        '[FS1] ★ refused after the wait with the sentence (the column, the reason), 409',
        [$refused['saved'], $refused['error'], $refused['status'], $waitedTheBound((float) $refused['waited'])],
        [false, Text::sprintf('COM_ALFA_FORMFIELD_SAVE_COLUMN_FAILED', $name, $busy), 409, true],
    );
    check('[FS1] ★ no row, no texts, no visibility, no column', $held(0, [$name]), ['name' => null, 'type' => null, 'sql_type' => null, 'rows_by_name' => 0, 'labels' => [], 'visibility' => 0, 'columns' => []]);

    // ── FS2 the same field saved ────────────────────────────────────────────
    echo "FS2 the same field saved while nothing holds the customers' details\n";
    $saved = $formSave($fieldData($name, 'FS made ' . $run));
    $id = (int) $saved['id'];
    check(
        '[FS2] ★ its row, its texts, its visibility and its column, the row naming the column',
        [$saved['saved'], $saved['error'], $held($id, [$name])],
        [true, '', ['name' => $name, 'type' => 'text', 'sql_type' => 'varchar(255)', 'rows_by_name' => 1, 'labels' => ['FS made ' . $run], 'visibility' => 1, 'columns' => [$name]]],
    );

    if ($id <= 0) {
        throw new RuntimeException('FS2 made no field, so the arms after it have none to change.');
    }

    // ── FS3 a rename whose column cannot be renamed ─────────────────────────
    echo "FS3 a rename whose column cannot be renamed\n";
    $refused = $whileHeld($fieldData($renamed, 'FS renamed ' . $run, $id));
    check(
        '[FS3] ★ refused after the wait, 409; the row keeps its name and its texts, the column its name',
        [$refused['saved'], $refused['error'], $refused['status'], $waitedTheBound((float) $refused['waited']), $held($id, [$name, $renamed])],
        [false, Text::sprintf('COM_ALFA_FORMFIELD_SAVE_COLUMN_FAILED', $renamed, $busy), 409, true, ['name' => $name, 'type' => 'text', 'sql_type' => 'varchar(255)', 'rows_by_name' => 1, 'labels' => ['FS made ' . $run], 'visibility' => 1, 'columns' => [$name]]],
    );

    // ── FS4 the rename saved ────────────────────────────────────────────────
    echo "FS4 the rename saved\n";
    $saved = $formSave($fieldData($renamed, 'FS renamed ' . $run, $id));
    check(
        '[FS4] ★ the row and the column take the new name together, the old column is gone',
        [$saved['saved'], $saved['error'], $held($id, [$name, $renamed])],
        [true, '', ['name' => $renamed, 'type' => 'text', 'sql_type' => 'varchar(255)', 'rows_by_name' => 1, 'labels' => ['FS renamed ' . $run], 'visibility' => 1, 'columns' => [$renamed]]],
    );

    // ── FS5 the type of a saved field ───────────────────────────────────────
    echo "FS5 a saved field keeps its type\n";
    $kept = ['name' => $renamed, 'type' => 'text', 'sql_type' => 'varchar(255)', 'rows_by_name' => 1, 'labels' => ['FS renamed ' . $run], 'visibility' => 1, 'columns' => [$renamed]];
    $retyped = $formSave($fieldData($renamed, 'FS renamed ' . $run, $id, 'textarea', 'text'));
    check(
        '[FS5] ★ another type refused with the sentence, 409, the row as it was',
        [$retyped['saved'], $retyped['error'], $retyped['status'], $held($id, [$renamed])],
        [false, Text::sprintf('COM_ALFA_FORMFIELD_TYPE_LOCKED', $renamed), 409, $kept],
    );
    $resized = $formSave($fieldData($renamed, 'FS renamed ' . $run, $id, 'text', 'int(11)'));
    check('[FS5] ★ another sql_type is not written: saved, the field keeps its own', [$resized['saved'], $resized['error'], $held($id, [$renamed])], [true, '', $kept]);

    // ── FS6 inside a transaction ────────────────────────────────────────────
    echo "FS6 inside a transaction already open\n";
    $db->transactionStart();

    try {
        $refused = $formSave($fieldData($name, 'FS again ' . $run, $id));
    } finally {
        $db->transactionRollback();
    }

    check(
        '[FS6] ★ a save that would change a column is refused, 409, and nothing changes',
        [$refused['saved'], $refused['error'], $refused['status'], $held($id, [$name, $renamed])],
        [false, Text::sprintf('COM_ALFA_FORMFIELD_SAVE_IN_TRANSACTION', $name), 409, ['name' => $renamed] + $kept],
    );

    // ── FS7 REST ────────────────────────────────────────────────────────────
    echo "FS7 the REST API answers the model's refusal\n";
    $apiApp = $container->get(\Joomla\CMS\Application\ApiApplication::class);
    $apiApp->loadLanguage($app->getLanguage());
    $apiFactory = $apiApp->bootComponent('com_alfa')->getMVCFactory();
    Factory::$application = $apiApp;
    $input = $apiApp->getInput();
    $input->set('option', 'com_alfa');
    $input->set('data', ['type' => 'textarea']);
    $input->server->set('REQUEST_METHOD', 'PATCH');
    $apiApp->loadIdentity($superUser);

    try {
        $controller = $apiFactory->createController('Formfields', 'Api', [], $apiApp, $input);
        $answer = (function (int $id): array {
            $this->refuseUnwrittenKeys(update: true);

            try {
                $this->save($id);

                return ['saved', 0, ''];
            } catch (RefusedException $e) {
                return [$e::class, $e->refusal->status, $e->refusal->sentence];
            } catch (\Throwable $e) {
                return [$e::class, (int) $e->getCode(), $e->getMessage()];
            }
        })->call($controller, $id);
    } finally {
        foreach (['data', 'jform'] as $key) {
            $input->set($key, null);
        }

        $input->post->set('jform', null);
        $input->server->set('REQUEST_METHOD', 'GET');
        $apiApp->getMessageQueue(true);
        Factory::$application = $app;
    }

    check(
        '[FS7] ★ a PATCH of another type: the model\'s refusal, 409, its sentence; the row as it was',
        [$answer, $held($id, [$renamed])],
        [[RefusedException::class, 409, Text::sprintf('COM_ALFA_FORMFIELD_TYPE_LOCKED', $renamed)], $kept],
    );

    // ── FS8 a column type that is not one ───────────────────────────────────
    echo "FS8 a column type a checkout field cannot have\n";
    $badType = 'fs' . $run . '_e';
    $refused = $formSave($fieldData($badType, 'FS bad type ' . $run, 0, 'text', 'varchar(255) DEFAULT 1'));
    check(
        '[FS8] ★ refused with the sentence, 409; no row, no column',
        [$refused['saved'], $refused['error'], $refused['status'], $held(0, [$badType])['rows_by_name'], $held(0, [$badType])['columns']],
        [false, Text::_('COM_ALFA_FORMFIELD_SQL_TYPE_REFUSED'), 409, 0, []],
    );

    // ── FS9 a rename keeps the column's definition ──────────────────────────
    echo "FS9 a rename keeps the column's type, collation and comment\n";
    $before9 = 'fs' . $run . '_c';
    $after9 = 'fs' . $run . '_d';
    $made9 = $formSave($fieldData($before9, 'FS kept ' . $run));
    $definitionOf = static function (string $column) use ($oracle, $scratch): array {
        $row = $oracle->setQuery('SHOW FULL COLUMNS FROM ' . $oracle->quoteName($scratch) . ' LIKE ' . $oracle->quote($column))->loadAssoc();

        return $row === null ? [] : [(string) $row['Type'], (string) $row['Collation'], (string) $row['Null'], (string) $row['Comment']];
    };

    if (!$made9['saved']) {
        check('[FS9] fixture: the field to rename is saved', $made9['error'], '');
    } else {
        $db->setQuery(
            'ALTER TABLE ' . $db->quoteName($scratch) . ' MODIFY ' . $db->quoteName($before9)
            . " varchar(191) COLLATE utf8mb4_bin NULL COMMENT 'kept by a rename'",
        )->execute();
        $renamed9 = $formSave($fieldData($after9, 'FS kept ' . $run, (int) $made9['id']));
        check(
            '[FS9] ★ the renamed column is varchar(191), utf8mb4_bin, NULL, its comment kept; the old name gone',
            [$renamed9['saved'], $renamed9['error'], $definitionOf($after9), $definitionOf($before9)],
            [true, '', ['varchar(191)', 'utf8mb4_bin', 'YES', 'kept by a rename'], []],
        );
    }

    // ── FS10 a place field's key ────────────────────────────────────────────
    echo "FS10 a place field's column is keyed in the table the model works on\n";
    $placeTypes = array_map(static fn ($plugin): string => (string) $plugin->element, AlfaPluginHelper::get()->available(AlfaHelper::pluginGroup(type: 'formfields')));

    if (!\in_array(FieldsHelper::PLACE_FIELD_TYPE, $placeTypes, true)) {
        skip('[FS10] the place field type (' . FieldsHelper::PLACE_FIELD_TYPE . ') is not an enabled checkout field type on this shop');
    } else {
        $keysOf = static function (string $table) use ($oracle): array {
            $keys = array_map(
                static fn (array $key): string => $key['Key_name'] . '(' . $key['Seq_in_index'] . ':' . $key['Column_name'] . ')',
                $oracle->setQuery('SHOW KEYS FROM ' . $oracle->quoteName($table))->loadAssocList() ?: [],
            );
            sort($keys);

            return $keys;
        };
        $shopKeys = $keysOf('#__alfa_user_info');
        $place = 'fs' . $run . '_place';
        $placed = $formSave($fieldData($place, 'FS place ' . $run, 0, FieldsHelper::PLACE_FIELD_TYPE, 'int(11)'));
        check(
            '[FS10] ★ saved; its column is keyed in the stand-in (idx_ and its name), the shop\'s customers\' details keep their keys',
            [$placed['saved'], $placed['error'], \in_array('idx_' . $place . '(1:' . $place . ')', $keysOf($scratch), true), $keysOf('#__alfa_user_info') === $shopKeys],
            [true, '', true, true],
        );
    }
} catch (Throwable $e) {
    $fail++;
    echo '  FAIL stopped: ' . $e::class . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
} finally {
    Factory::$application = $app;

    // A transaction a failure left open would hold the run's tables.
    if (TransactionState::isOpen(TransactionState::driver($db))) {
        $db->transactionRollback();
    }

    // Every fixture, whatever failed: the fields' rows (by id, and by the run's names), texts and visibility, and the
    // stand-in table.
    $names = array_values(array_unique($madeNames));
    $ids = array_map('intval', array_keys($madeIds));

    if ($names !== []) {
        $ids = array_values(array_unique(array_merge($ids, array_map('intval', $oracle->setQuery(
            'SELECT ' . $oracle->quoteName('id') . ' FROM ' . $oracle->quoteName('#__alfa_form_fields') . ' WHERE ' . $oracle->quoteName('field_name')
            . ' IN (' . implode(',', array_map([$oracle, 'quote'], $names)) . ')',
        )->loadColumn() ?: []))));
    }

    if ($ids !== []) {
        $in = implode(',', $ids);

        foreach (array_merge(['#__alfa_form_fields' => 'id', '#__alfa_form_fields_usergroups' => 'field_id', '#__alfa_form_fields_users' => 'field_id'], array_fill_keys($languageTables, 'id_formfield')) as $table => $key) {
            $oracle->setQuery('DELETE FROM ' . $oracle->quoteName($table) . ' WHERE ' . $oracle->quoteName($key) . " IN ({$in})")->execute();
        }
    }

    $oracle->setQuery('DROP TABLE IF EXISTS ' . $oracle->quoteName($scratch))->execute();
    $app->getMessageQueue(true);
}

// ── T1 ──────────────────────────────────────────────────────────────────────
$after = $census();
$moved = [];

foreach ($before as $key => $count) {
    if (($after[$key] ?? null) !== $count && !BackgroundTables::owns(table: $key, prefix: $p)) {
        $moved[$key] = [$count, $after[$key] ?? null];
    }
}

check('[T1] every table holds exactly the rows it held, and no table of this run is left', [$moved, array_values(array_diff(array_keys($after), array_keys($before)))], [[], []]);
$noted = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($noted !== '') {
    echo "  note [T1] {$noted}\n";
}

echo "\ncheckout field save: {$pass} passed, {$fail} failed, {$skipped} skipped\n";
exit($fail === 0 ? 0 : 1);
