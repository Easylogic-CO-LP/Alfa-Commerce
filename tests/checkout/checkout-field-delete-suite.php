<?php

/**
 * A CHECKOUT FIELD IS DELETED WITH ITS COLUMN, OR NOT AT ALL.
 *
 * A checkout field keeps its values in a column of the customers' details (#__alfa_user_info). Its delete removed the
 * field's rows first and the column after them. MySQL commits a transaction before a schema change, so when the
 * column's removal failed, the field was already gone, its column stayed behind and only a message said so. The rows
 * are now deleted in a transaction and the column removed on a connection of its own: a removal that fails rolls the
 * rows back, and the refusal says why.
 *
 *   [FD0] the plant: on this database a column that a generated column reads cannot be removed.
 *   [FD1] ★ a field whose column cannot be removed: the delete fails, and the page's sentence names the column and the
 *         reason, and says that the field and its column are kept. The REST API's sentence says the same with the
 *         reason left to the log, as of a failure (FailedException), not of a refusal.
 *   [FD2] ★ and the field is as it was: its row, its texts in every language, its visibility and its column.
 *   [FD3] ★ the plant taken away, the delete deletes the row, its texts, its visibility and the column.
 *   [FD4] ★ a field whose column holds a value of a placed order's address: deleted, the column kept, and the notice
 *         names it. The order is the run's own, in a stand-in for the orders only the run's connection sees.
 *   [FD5] ★ a field whose column is already missing: deleted, with no error.
 *   [FD6] ★ the removal waits for the customers' details at most SchemaChange::LOCK_WAIT seconds: while another
 *         connection holds them in an open transaction, the delete is refused after that wait, saying why on the page
 *         and over the REST API alike, and the field is as it was.
 *   [FD7] ★ inside a transaction already open, a field whose column would be removed is refused, and nothing changes.
 *   [T1]  every table of the shop's holds exactly the rows it held, read on a second connection by the shop's prefix,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables), and no table was made there; a
 *         registry Joomla fills on the first use of a feature (Smart Search's content types, on a site laid fresh) is
 *         printed as ENV when it only gained rows and the feature's own table did not move; no statement of the run
 *         named a table outside its prefix.
 *
 * Fixtures: the run's own checkout fields, written directly in the run's tables, hidden in every section, where the
 * model's delete removes them; and a stand-in for the customers' details (#__alfa_user_info_fd<run>: an id per
 * address, and the run's columns) that the model is pointed at, and a probe, both among the run's tables: the model
 * changes the stand-in's columns on a connection of its own, and FD6 holds it from another. A schema change commits by
 * itself, so the run holds no transaction. Both connections wait for a table at most 30 seconds, so a delete that
 * waits longer fails here instead of holding the run.
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun), started before anything reads the
 * database: every table of the site under the run's prefix, the component's and Joomla's configuration with the shop's
 * rows (IsolatedRun::heldOrders()), the rest empty.
 * The connection of its own a schema change runs on (SchemaChange) takes the run's prefix from the configuration the
 * run sets, so the product's own schema change lands among the run's tables, never the shop's. A statement that names
 * a table outside the run's prefix is refused and counted, and one that writes a table of the shop's is refused by the
 * default seal (harness DefaultSeal). The run's drop takes every row and both tables, the one end there is.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/checkout-field-delete-suite.php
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

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\SchemaChange;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Model\FormfieldModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\FailedException;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database (the header, THE RUN).
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zfielddel', settings: []);
// The component's tables and Joomla's configuration with the shop's rows (the assets' root among them, which names the
// group a Super User of the run's own is made in: build 90, "OwnShop: the site's root grants core.admin to no group"
// with siteTables() alone, which lays them empty), then Joomla's other tables.
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
// A second connection: the run's tables as committed (its prefix the run's).
$oracle = BackgroundTables::second();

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

echo "A checkout field is deleted with its column, or not at all\n", str_repeat('=', 70), "\n";

/** Every table of the shop's and its row count, on the second connection by the shop's prefix. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);

$before = $census();

$run = substr(bin2hex(random_bytes(4)), 0, 8);
$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$scratch = '#__alfa_user_info_fd' . $run;
$probe = '#__alfa_fd_probe' . $run;
$languageTables = array_values(array_filter(
    array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags()),
    static fn (string $tag): bool => MultilingualHelper::hasLanguageTable(tableName: '#__alfa_form_fields', langTag: $tag),
));
$languageTables = array_map(static fn (string $tag): string => '#__alfa_form_fields_' . $tag, $languageTables);

$super = OwnShop::superUser($db, 'checkout-field-delete');
check('fixture: a Super User acts', $super > 0, true);
$app->loadIdentity(new User($super));

/** A field of this run's own: its row, its text in every language, a visibility row, and its column unless told not. */
$makeField = static function (string $suffix, bool $withColumn = true) use ($db, $run, $super, $scratch, $languageTables): array {
    $name = 'fd' . $run . '_' . $suffix;
    $db->setQuery(
        'INSERT INTO ' . $db->quoteName('#__alfa_form_fields')
        . ' (' . implode(', ', $db->quoteName(['type', 'params', 'field_name', 'created_by', 'state'])) . ')'
        . " VALUES ('text', '{}', " . $db->quote($name) . ', ' . $super . ', 1)',
    )->execute();
    $id = (int) $db->insertid();

    foreach ($languageTables as $table) {
        $db->setQuery(
            'INSERT INTO ' . $db->quoteName($table) . ' (' . implode(', ', $db->quoteName(['id_formfield', 'name', 'field_label'])) . ')'
            . ' VALUES (' . $id . ', ' . $db->quote('FD ' . $suffix) . ', ' . $db->quote('FD ' . $suffix) . ')',
        )->execute();
    }

    $db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_form_fields_usergroups') . ' (' . implode(', ', $db->quoteName(['field_id', 'usergroup_id'])) . ") VALUES ({$id}, 1)")->execute();

    if ($withColumn) {
        $db->setQuery('ALTER TABLE ' . $db->quoteName($scratch) . ' ADD COLUMN ' . $db->quoteName($name) . ' varchar(255) NULL')->execute();
    }

    return [$id, $name];
};

/** What is left of a field: its row, its texts, its visibility rows, and its column, read on the second connection. */
$left = static function (int $id, string $name) use ($db, $oracle, $scratch, $languageTables): array {
    $texts = 0;

    foreach ($languageTables as $table) {
        $texts += (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($table) . ' WHERE ' . $db->quoteName('id_formfield') . ' = ' . $id)->loadResult();
    }

    return [
        'row' => (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_form_fields') . ' WHERE ' . $db->quoteName('id') . ' = ' . $id)->loadResult(),
        'texts' => $texts,
        'visibility' => (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_form_fields_usergroups') . ' WHERE ' . $db->quoteName('field_id') . ' = ' . $id)->loadResult(),
        'column' => \count($oracle->setQuery('SHOW COLUMNS FROM ' . $oracle->quoteName($scratch) . ' LIKE ' . $oracle->quote($name))->loadColumn() ?: []),
    ];
};
$whole = static fn (): array => ['row' => 1, 'texts' => \count($languageTables), 'visibility' => 1, 'column' => 1];
$gone = ['row' => 0, 'texts' => 0, 'visibility' => 0, 'column' => 0];

/**
 * The checkout field's delete as the list's Delete runs it, its model pointed at the scratch copy of the customers'
 * details: whether it deleted, what the page says (the codes of its markup read), what the REST API says, whether the
 * model's error is a refusal or a failure, and the messages queued.
 */
$delete = static function (int $id) use ($app, $factory, $scratch): array {
    $model = $factory->createModel('Formfield', 'Administrator', ['ignore_request' => true]);
    (new ReflectionProperty(FormfieldModel::class, 'orderUserInfoTableName'))->setValue($model, $scratch);
    $app->getMessageQueue(true);
    $pks = [$id];

    try {
        $deleted = (bool) $model->delete($pks);
        $error = $model->getError(null, false);

        return [
            'deleted' => $deleted,
            'error' => html_entity_decode(RefusedException::markupOf($error), ENT_QUOTES, 'UTF-8'),
            'rest' => RefusedException::textOf($error),
            'kind' => match (true) {
                $error instanceof DeleteRefusedException => 'refusal',
                $error instanceof FailedException => 'failure',
                default => get_debug_type($error),
            },
            'messages' => array_map(static fn (array $message): string => $message['type'] . ': ' . strip_tags((string) $message['message']), $app->getMessageQueue(true)),
        ];
    } catch (Throwable $e) {
        return ['deleted' => false, 'error' => 'thrown ' . $e::class . ': ' . $e->getMessage(), 'rest' => '', 'kind' => 'thrown', 'messages' => []];
    }
};

/** Whether a sentence is the key's, whatever reason stands at its mark. */
$readsAs = static function (string $sentence, string $pattern): bool {
    [$head, $tail] = explode("\x00", $pattern, 2) + [1 => ''];

    return $sentence !== '' && str_starts_with($sentence, $head) && str_ends_with($sentence, $tail);
};

try {
    $db->setQuery(
        'CREATE TABLE ' . $db->quoteName($scratch) . ' (' . $db->quoteName('id') . ' int(11) NOT NULL AUTO_INCREMENT, '
        . $db->quoteName('id_user') . ' int(11) NOT NULL DEFAULT 0, PRIMARY KEY (' . $db->quoteName('id') . '))'
        . ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    )->execute();

    // ── FD0 the plant ───────────────────────────────────────────────────────
    echo "FD0 the plant\n";
    $db->setQuery(
        'CREATE TABLE ' . $db->quoteName($probe) . ' (' . $db->quoteName('a') . ' varchar(10) NULL, '
        . $db->quoteName('b') . ' varchar(10) GENERATED ALWAYS AS (' . $db->quoteName('a') . ') VIRTUAL) ENGINE=InnoDB',
    )->execute();

    try {
        $db->setQuery('ALTER TABLE ' . $db->quoteName($probe) . ' DROP COLUMN ' . $db->quoteName('a'))->execute();
        $planted = false;
    } catch (Throwable) {
        $planted = true;
    }

    if ($planted) {
        check('[FD0] a column that a generated column reads cannot be removed on this database', $planted, true);
    }

    // ── FD1 / FD2 / FD3 a removal that fails ────────────────────────────────
    echo "FD1 a field whose column cannot be removed\n";

    if (!$planted) {
        skip('[FD1-FD3] this database removes a column a generated column reads, so no removal can be made to fail here');
    } else {
        [$id, $name] = $makeField('a');
        $db->setQuery(
            'ALTER TABLE ' . $db->quoteName($scratch) . ' ADD COLUMN ' . $db->quoteName($name . '_dep')
            . ' varchar(255) GENERATED ALWAYS AS (' . $db->quoteName($name) . ') VIRTUAL',
        )->execute();
        $refused = $delete($id);
        check(
            '[FD1] ★ the delete fails with the sentence: the column, the reason, the field and its column kept; over REST the reason is in the log',
            [$refused['deleted'], $refused['kind'], $readsAs($refused['error'], Text::plural('COM_ALFA_FORMFIELD_DELETE_COLUMNS_FAILED', 1, $name, "\x00")), str_contains($refused['error'], '()'), $refused['rest']],
            [false, 'failure', true, false, Text::plural('COM_ALFA_FORMFIELD_DELETE_COLUMNS_FAILED', 1, $name, Text::_('COM_ALFA_LOG_SAYS_WHY'))],
        );

        if ($refused['error'] !== '') {
            echo "  note [FD1] it said: {$refused['error']}\n";
        }

        check('[FD2] ★ and the field is as it was: its row, its texts in every language, its visibility and its column', $left($id, $name), $whole());

        $db->setQuery('ALTER TABLE ' . $db->quoteName($scratch) . ' DROP COLUMN ' . $db->quoteName($name . '_dep'))->execute();
        $deleted = $delete($id);
        check('[FD3] ★ the plant taken away, the delete deletes the row, its texts, its visibility and the column', [$deleted['deleted'], $deleted['error'], $left($id, $name)], [true, '', $gone]);
    }

    // ── FD4 a column of placed orders ───────────────────────────────────────
    // The run's own placed order: an address of the run's stand-in for the customers' details, and an order of its
    // own naming it, in a stand-in for the orders that only this run's connection sees (a temporary table of the same
    // name hides the run's from that connection alone). No order of the shop is read or written.
    echo "FD4 a column holding a value of a placed order's address\n";
    [$id, $name] = $makeField('b');
    $db->setQuery('INSERT INTO ' . $db->quoteName($scratch) . ' (' . $db->quoteName($name) . ") VALUES ('kept')")->execute();
    $address = (int) $db->insertid();
    $db->setQuery('CREATE TEMPORARY TABLE ' . $db->quoteName('#__alfa_orders') . ' (' . $db->quoteName('id') . ' int(11) NOT NULL PRIMARY KEY, '
        . $db->quoteName('id_address_delivery') . ' int(11) NOT NULL, ' . $db->quoteName('id_address_invoice') . ' int(11) NOT NULL)')->execute();

    try {
        $db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_orders') . " VALUES (1, {$address}, 0)")->execute();
        $deleted = $delete($id);
    } finally {
        $db->setQuery('DROP TEMPORARY TABLE IF EXISTS ' . $db->quoteName('#__alfa_orders'))->execute();
    }

    check(
        '[FD4] ★ deleted, the column kept, and the notice names it',
        [$address > 0, $deleted['deleted'], $deleted['error'], $left($id, $name), \in_array('notice: ' . Text::sprintf('COM_ALFA_FORMFIELD_COLUMNS_PRESERVED', $name), $deleted['messages'], true)],
        [true, true, '', ['row' => 0, 'texts' => 0, 'visibility' => 0, 'column' => 1], true],
    );

    // ── FD5 a column already missing ────────────────────────────────────────
    echo "FD5 a field whose column is already missing\n";
    [$id, $name] = $makeField('c', withColumn: false);
    $deleted = $delete($id);
    check(
        '[FD5] ★ deleted, with no error',
        [$deleted['deleted'], $deleted['error'], array_values(array_filter($deleted['messages'], static fn (string $line): bool => str_starts_with($line, 'error'))), $left($id, $name)],
        [true, '', [], $gone],
    );

    // ── FD6 a bounded wait ──────────────────────────────────────────────────
    echo "FD6 the removal waits for the customers' details at most " . SchemaChange::LOCK_WAIT . " seconds\n";
    [$id, $name] = $makeField('d');
    $oracle->transactionStart();

    try {
        $oracle->setQuery('SELECT COUNT(*) FROM ' . $oracle->quoteName($scratch))->loadResult();
        $started = microtime(true);
        $refused = $delete($id);
        $waited = microtime(true) - $started;
    } finally {
        $oracle->transactionRollback();
    }

    check(
        '[FD6] ★ refused after the wait, saying the customers\' details were in use, and the field is as it was',
        [$refused['deleted'], $refused['kind'], str_contains($refused['error'], Text::sprintf('COM_ALFA_FORMFIELD_TABLE_BUSY', SchemaChange::LOCK_WAIT)), $refused['rest'] === $refused['error'], $waited >= SchemaChange::LOCK_WAIT - 1 && $waited < SchemaChange::LOCK_WAIT + 30, $left($id, $name)],
        [false, 'refusal', true, true, true, $whole()],
    );
    echo '  note [FD6] waited ' . round($waited, 1) . " s\n";

    // ── FD7 inside a transaction ────────────────────────────────────────────
    echo "FD7 inside a transaction already open\n";
    $db->transactionStart();

    try {
        $refused = $delete($id);
    } finally {
        $db->transactionRollback();
    }

    check(
        '[FD7] ★ a field whose column would be removed is refused, and nothing changes',
        [$refused['deleted'], $refused['error'], $left($id, $name)],
        [false, Text::sprintf('COM_ALFA_FORMFIELD_DELETE_IN_TRANSACTION', $name), $whole()],
    );
} catch (Throwable $e) {
    $fail++;
    echo '  FAIL stopped: ' . $e::class . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
} finally {
    // A transaction a failure left open would hold the run's tables.
    if (TransactionState::isOpen(TransactionState::driver($db))) {
        $db->transactionRollback();
    }

    // The run's drop takes the fields' rows and the two tables.
    $app->getMessageQueue(true);
}

// ── T1 ──────────────────────────────────────────────────────────────────────
// A table that moved is named in the failure's own line; Joomla's own registry filled on the first use of a feature
// (Smart Search's content types, on a site laid fresh) is the environment (BackgroundTables::judge() and say()).
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
check('[T1] every table of the shop\'s holds exactly the rows it held, by the shop\'s prefix, and no table was made there' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
BackgroundTables::say(judged: $counted, arm: 'T1');
check('[T1] no statement of the run named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);

echo "\ncheckout field delete: {$pass} passed, {$fail} failed, {$skipped} skipped\n";
exit($fail === 0 ? 0 : 1);
