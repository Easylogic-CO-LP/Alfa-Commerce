<?php

/**
 * THE STATUS A CUSTOMER'S CANCEL MOVES AN ORDER TO IS A ROLE OF THE ORDER STATUS.
 *
 * One order status holds the customer cancel role (is_customer_cancel: Order statuses, a cancellation status, the Roles
 * tab): the status an order moves to when its customer cancels it from their account. The Options no longer name it.
 *
 *   [S1] the schema: the column on this site is tinyint(1) NOT NULL DEFAULT 0; the install SQL, the update SQL and the
 *        installer's new columns define it alike, after is_completed; the install SQL seeds the role on Cancelled
 *        (id 5) alone.
 *   [F1] the status form: the role is a switch of the Roles fieldset, integer-filtered and held to its two options (a
 *        value other than 0 and 1 is refused), shown only while Cancellation status is Yes (showon is_cancelled:1).
 *   [F2] the Options: no customer_cancel_status field and no Customer account fieldset; no form asks for the
 *        CustomerCancelStatus field; the en-GB keys of the role are there and those of the Options field are gone.
 *   [U1] the role saved on a cancellation status through the status's save: that status holds it, and it alone.
 *   [U2] saved on a second cancellation status, the role moves there; saved again on the first by an update, it moves
 *        back: one holder each time.
 *   [U3] refused outside the cancelled family: a new status with the role and without Cancellation status is not
 *        written, and an existing status that is not a cancellation status keeps its row; each said with the sentence.
 *   [U4] the holder taking Cancellation status off while it keeps the role is refused, as the edit screen posts it
 *        (the switch hidden, still on) and as an update that sends Cancellation status alone; taking both off in one
 *        save is accepted.
 *   [U5] the role has no last-holder guard: the only holder turns it off, and no status holds it.
 *   [R1] CustomerCancel::target() is the holder while it is published and in the cancelled family.
 *   [R2] the holder unpublished: target() is null, while the status still holds the role; published again, it is the
 *        target again.
 *   [R3] no status in the role: target() is null; a status outside the cancelled family that holds the flag by a
 *        direct write is no target either.
 *   [N1] no role means no cancel: a customer's own order in a status that allows the cancel is OFF while no status
 *        holds the role, OPEN while a published one holds it, OFF again while the holder is unpublished; an order in
 *        the holder itself, or in a status that does not allow the cancel, is NOT_ALLOWED.
 *   [M1] the update's step (CustomerCancelRoleUpdate::fromOptions()): with no Options value it does nothing; a value
 *        naming a cancellation status, no holder: that status takes the role, the value goes and every other Option
 *        stays; a second run finds nothing; a value naming a status outside the cancelled family sets no role and goes;
 *        a status that holds the role already keeps it and the value goes.
 *   [T1] every write was in this process's copies: the run's statuses, their count and the Options read as before
 *        on a connection of their own, and ProcessSeam::untouched() counts no change; every table of the shop's holds
 *        exactly the rows it held, read by the shop's prefix, and no statement of the run named a table outside its
 *        prefix (IsolatedRun::refused()).
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun), started before anything reads the
 * database: the configuration with the shop's rows (the order statuses, their names and the extensions among them),
 * the accounts and the orders empty; Joomla's other tables empty. No shop row is written, not even for a moment, and
 * no column is added to a table of the shop's. Within the run, the order statuses, their names, their recipients
 * (harness OwnStatuses.php) and the extensions table (the Options) are this process's copies
 * (harness/ProcessSeam.php), made before the first write, and every write of the run lands there, the role taken
 * from the shop's holder (as the run's configuration holds it) included. The statuses of the run are made through
 * the order status model, as the edit screen and the REST API make them, named in the default content language; the
 * language table and its column are made sure of before the copies are made. The operator is a Super User of the
 * run's own (harness/OwnShop.php). No order is written: the verdict is asked of an order read into memory. No mail,
 * no stock.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/customer-cancel-role-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions;
use Alfa\Component\Alfa\Administrator\Service\Setup\CustomerCancelRoleUpdate;
use Alfa\Component\Alfa\Site\Service\Order\CustomerCancel;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database: every table an order reaches under a prefix of its own, laid from the
// shop's definition with its keys (harness IsolatedRun), the configuration with the shop's rows, the rest empty;
// Joomla's other tables empty. The configuration names the run's prefix from here.
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zcancelrole', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = TransactionState::driver($container->get('DatabaseDriver'));
$p = $db->getPrefix();
// The run's tables as committed, never a copy this process holds (by the configuration's prefix, the run's); the
// shop's are counted on it by the shop's prefix.
$oracle = BackgroundTables::second();
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$before = $census();

$pass = 0;
$fail = 0;

/**
 * @param string $what What is being asserted.
 * @param mixed  $got  What happened.
 * @param mixed  $want What had to happen.
 */
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n";
    echo '    got  ', var_export($got, true), "\n";
    echo '    want ', var_export($want, true), "\n";
};

echo "Customer cancel status: a role of the order status\n", str_repeat('=', 70), "\n\n";

// The column first: without it the role cannot be stored, and nothing below means anything.
$column = $db->setQuery(
    'SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
    . ' AND TABLE_NAME = ' . $db->quote($p . 'alfa_orders_statuses') . " AND COLUMN_NAME = 'is_customer_cancel'",
)->loadAssoc();

if (!\is_array($column)) {
    echo "  FAIL the order statuses have no is_customer_cancel column: install the package with the installer, which adds it\n";
    echo "\n0 passed, 1 failed\n";
    exit(1);
}

// The operator: a Super User of the run's own, who may save and publish order statuses.
$operatorId = OwnShop::superUser($db, 'customer-cancel-role');

if ($operatorId <= 0) {
    echo "  no Super User to act as; nothing run\n";
    exit(1);
}

$app->loadIdentity(new User($operatorId));

/** The run's statuses as committed, compared before and after, read on the census's connection. */
$statuses = static fn (): array => $oracle->setQuery(
    "SELECT id, state, is_initial, is_cancelled, is_completed, is_customer_cancel, customer_can_cancel FROM `{$p}alfa_orders_statuses` ORDER BY id",
)->loadAssocList() ?: [];

/** The run's Options exactly as committed, read on the census's connection. */
$optionsRaw = static fn (): string => (string) $oracle->setQuery(
    "SELECT params FROM `{$p}extensions` WHERE type = 'component' AND element = 'com_alfa'",
)->loadResult();

/** The statuses that hold the role, by id. */
$holders = static fn (): array => array_map('intval', $db->setQuery(
    "SELECT id FROM `{$p}alfa_orders_statuses` WHERE is_customer_cancel = 1 ORDER BY id",
)->loadColumn() ?: []);

/** One status's flags as stored. */
$row = static fn (int $id): array => array_map('intval', (array) $db->setQuery(
    "SELECT state, is_cancelled, is_customer_cancel, customer_can_cancel FROM `{$p}alfa_orders_statuses` WHERE id = {$id}",
)->loadAssoc());

$count = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders_statuses`")->loadResult();
$shopCount = static fn (): int => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders_statuses`")->loadResult();

$statusesBefore = $statuses();
$optionsBefore = $optionsRaw();
$countBefore = $shopCount();
$holdersBefore = $holders();

echo '  the holder of the role the run took from the shop: ', $holdersBefore === [] ? 'none' : '#' . implode(', #', $holdersBefore), "\n\n";

// S1: the schema
$check('[S1] the column on this site is tinyint(1) NOT NULL DEFAULT 0',
    [strtolower((string) $column['COLUMN_TYPE']), (string) $column['IS_NULLABLE'], trim((string) $column['COLUMN_DEFAULT'], "'")],
    ['tinyint(1)', 'NO', '0']);

$install = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/sql/install.mysql.utf8.sql');
$update = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/sql/updates/mysql/2.3.0.sql');
preg_match('/^  `is_customer_cancel` (tinyint\(1\) NOT NULL DEFAULT 0 COMMENT \'(?:[^\']|\'\')*\'),$/m', $install, $installed);
preg_match('/ADD COLUMN `is_customer_cancel` (.*?) AFTER `is_completed` \/\*\* CAN FAIL \*\*\/;/', $update, $updated);
$definition = $installed[1] ?? null;
$check('[S1] the install SQL defines the column', $definition !== null, true);
$check('[S1] the update SQL adds it as the install SQL defines it, after is_completed', $updated[1] ?? null, $definition);

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/script.php';
$newColumns = (new ReflectionClassConstant(com_alfaInstallerScript::class, 'NEW_COLUMNS'))->getValue();
$check('[S1] the installer adds it the same way where it is missing',
    $newColumns['#__alfa_orders_statuses']['is_customer_cancel'] ?? null, [$definition, 'is_completed']);

$seededRoles = [];

if (preg_match('/INSERT INTO `#__alfa_orders_statuses` \(([^)]*)\)\s*SELECT \* FROM \((.*?)\) AS `seed`/s', $install, $seed) === 1) {
    $columns = array_map(static fn (string $name): string => trim($name, " `\n"), explode(',', $seed[1]));
    $at = array_search('is_customer_cancel', $columns, true);

    foreach (explode("\n", $seed[2]) as $line) {
        if ($at === false || preg_match('/^\s*(?:UNION ALL )?SELECT (.+)$/', $line, $values) !== 1) {
            continue;
        }

        $values = array_map(static fn (string $value): string => trim((string) preg_replace('/ AS `\w+`$/', '', trim($value))), explode(',', $values[1]));
        $seededRoles[(int) $values[0]] = $values[$at] ?? null;
    }
}

$check('[S1] the install SQL seeds the role on Cancelled (id 5) alone', $seededRoles, [1 => '0', 2 => '0', 3 => '0', 4 => '0', 5 => '1', 6 => '0']);

// F1: the status form
$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$form = $factory->createModel('Orderstatus', 'Administrator', ['ignore_request' => true])->getForm([], false);
$check('[F1] the status form has the role', $form !== false && $form->getField('is_customer_cancel') !== false, true);
$check('[F1] in the Roles fieldset', $form !== false && \array_key_exists('jform_is_customer_cancel', $form->getFieldset('roles')), true);
$check('[F1] a switch of 0 and 1, shown only while Cancellation status is Yes', $form !== false ? [
    $form->getFieldAttribute('is_customer_cancel', 'type'),
    $form->getFieldAttribute('is_customer_cancel', 'layout'),
    $form->getFieldAttribute('is_customer_cancel', 'filter'),
    $form->getFieldAttribute('is_customer_cancel', 'validate'),
    $form->getFieldAttribute('is_customer_cancel', 'showon'),
    $form->getFieldAttribute('is_customer_cancel', 'default'),
] : null, ['radio', 'joomla.form.field.radio.switcher', 'integer', 'options', 'is_cancelled:1', '0']);

$roleField = $form !== false ? $form->getField('is_customer_cancel') : false;
$check('[F1] the field takes 0 and 1 and refuses any other value', $roleField !== false ? [
    $roleField->validate('1') === true,
    $roleField->validate('0') === true,
    $roleField->validate('2') === true,
] : null, [true, true, false]);

// F2: the Options
$config = simplexml_load_string(SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/config.xml'));
$check('[F2] the Options have no customer_cancel_status field', $config !== false ? \count($config->xpath('//field[@name="customer_cancel_status"]') ?: []) : null, 0);
$check('[F2] and no Customer account fieldset', $config !== false ? \count($config->xpath('//fieldset[@name="cart_account"]') ?: []) : null, 0);
$check('[F2] no field of the Options asks for the CustomerCancelStatus field', $config !== false ? \count($config->xpath('//field[@type="CustomerCancelStatus"]') ?: []) : null, 0);

if (is_file(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Field/CustomerCancelStatusField.php')) {
    echo "  NOTE the CustomerCancelStatus field class is still on this site, a file the package no longer ships and nothing loads: delete it by hand\n";
}

$english = $container->get(LanguageFactoryInterface::class)->createLanguage('en-GB');
$english->load('com_alfa', JPATH_ADMINISTRATOR, 'en-GB', true);
$check('[F2] the en-GB keys of the role are there', [
    $english->hasKey('COM_ALFA_FORM_LBL_ORDER_STATUS_IS_CUSTOMER_CANCEL'),
    $english->hasKey('COM_ALFA_FORM_LBL_ORDER_STATUS_IS_CUSTOMER_CANCEL_DESC'),
    $english->hasKey('COM_ALFA_ORDERSTATUSES_BADGE_CUSTOMER_CANCEL'),
    $english->hasKey('COM_ALFA_ORDERSTATUS_SAVE_CUSTOMER_CANCEL_NEEDS_CANCELLED'),
], [true, true, true, true]);
$check('[F2] and those of the Options field are gone', [
    $english->hasKey('COM_ALFA_CONFIG_FIELDSET_CUSTOMER_ACCOUNT'),
    $english->hasKey('COM_ALFA_CONFIG_CUSTOMER_CANCEL_STATUS_LABEL'),
    $english->hasKey('COM_ALFA_CONFIG_CUSTOMER_CANCEL_STATUS_DESC'),
    $english->hasKey('COM_ALFA_CONFIG_CUSTOMER_CANCEL_STATUS_CHOOSE'),
], [false, false, false, false]);

// The statuses of the run are named in the default content language. Its table and column are made sure of here,
// before the copies are made: a copy is made of the table as it is.
$tag = MultilingualHelper::getDefaultLanguageTag();
$run = substr(bin2hex(random_bytes(4)), 0, 8);
MultilingualHelper::ensureLangSchemaForData(tableName: '#__alfa_orders_statuses', primaryColumnName: 'id_orderstatus', data: ['name_' . $tag => 'Customer cancel role suite']);

// Every table the run writes is this process's copy from here on: the statuses, their names and the recipients a
// status save rewrites (OwnStatuses), and the extensions table, whose Options row the update's step writes. What the
// process read of them before is read again.
OwnStatuses::hold($db);
ProcessSeam::engage($db, 'extensions');

$refusal = Text::_('COM_ALFA_ORDERSTATUS_SAVE_CUSTOMER_CANCEL_NEEDS_CANCELLED');

// The Options key the update carries to the role, as CustomerCancelRoleUpdate reads it.
$optionKey = 'customer_cancel_status';

/**
 * Save a status through the order status model, as the edit screen and the REST API save it.
 *
 * @return array{0: bool, 1: int, 2: string[]} Whether it was saved, its id, and the messages the save queued.
 */
$save = static function (array $data) use ($factory, $app): array {
    $model = $factory->createModel('Orderstatus', 'Administrator', ['ignore_request' => true]);
    $app->getMessageQueue(true);
    $saved = (bool) $model->save($data);
    $messages = array_map(static fn (array $message): string => (string) $message['message'], $app->getMessageQueue(true));

    return [$saved, $saved ? (int) $model->getState('orderstatus.id') : 0, $messages];
};

/** A new status of the run, published, with no role but those given. */
$status = static fn (string $label, array $flags = []): array => array_replace([
    'id' => 0,
    'name_' . $tag => 'Customer cancel role suite ' . $run . ' ' . $label,
    'color' => 'rgba(0, 0, 0, 1)',
    'bg_color' => 'rgba(214, 214, 214, 1)',
    'stock_operation' => 1,
    'state' => 1,
    'is_initial' => 0,
    'is_cancelled' => 0,
    'is_completed' => 0,
    'is_customer_cancel' => 0,
    'customer_can_cancel' => 0,
], $flags);

/** An update of a status of the run: its name and the flags given, every other column as stored. */
$change = static fn (int $id, string $label, array $flags): array => ['id' => $id, 'name_' . $tag => 'Customer cancel role suite ' . $run . ' ' . $label] + $flags;

/** A direct write to the statuses, read again by the next lookup. */
$write = static function (string $set, string $where) use ($db, $p): void {
    $db->setQuery("UPDATE `{$p}alfa_orders_statuses` SET {$set} WHERE {$where}")->execute();
    OrderStatusHelper::clearCache();
};

/** The Options with the value the update carries set, or left out (null). */
$withOption = static function (?string $value) use ($db, $optionKey): array {
    $stored = ComponentOptions::stored(db: $db);
    unset($stored[$optionKey]);

    if ($value !== null) {
        $stored[$optionKey] = $value;
    }

    ComponentOptions::write(params: $stored, db: $db);

    return $stored;
};

/** The Options without the value the update carries. */
$withoutOption = static function () use ($db, $optionKey): array {
    $stored = ComponentOptions::stored(db: $db);
    unset($stored[$optionKey]);

    return $stored;
};

$verdictFor = new ReflectionMethod(CustomerCancel::class, 'verdictFor');

/** The verdict of a customer's own order in a status, read into memory: no order is written. */
$verdict = static fn (int $statusId): string => $verdictFor->invoke(
    null,
    (object) ['id' => 0, 'id_user' => $operatorId, 'id_order_status' => $statusId, 'state' => 1],
    $operatorId,
);

try {
    // U1: the role on a cancellation status
    [$savedA, $a, $messagesA] = $save($status('A', ['is_cancelled' => 1, 'is_customer_cancel' => 1]));
    $check('[U1] a cancellation status saved with the role is accepted, with no refusal', [$savedA, $a > 0, \in_array($refusal, $messagesA, true)], [true, true, false]);
    $check('[U1] it holds the role, and no other status does', $holders(), [$a]);

    // U2: the role moves
    [$savedB, $b] = $save($status('B', ['is_cancelled' => 1, 'is_customer_cancel' => 1]));
    $check('[U2] a second cancellation status saved with the role is accepted', [$savedB, $b > 0], [true, true]);
    $check('[U2] the role moved there: the second alone holds it', $holders(), [$b]);
    [$savedBack] = $save($change($a, 'A', ['is_customer_cancel' => 1]));
    $check('[U2] set again on the first by an update, it moves back: the first alone', [$savedBack, $holders()], [true, [$a]]);

    // U3: refused outside the cancelled family
    $statusesBeforeU3 = $count();
    [$savedC, , $messagesC] = $save($status('C', ['is_customer_cancel' => 1]));
    $check('[U3] a new status with the role and without Cancellation status is refused', $savedC, false);
    $check('[U3] with the sentence', \in_array($refusal, $messagesC, true), true);
    $check('[U3] nothing is written: no new status, the holder as it was', [$count(), $holders()], [$statusesBeforeU3, [$a]]);

    [$savedD, $d] = $save($status('D', ['customer_can_cancel' => 1]));
    $check('[U3] a status outside the cancelled family that allows the cancel is saved', [$savedD, $d > 0], [true, true]);
    [$savedRole, , $messagesRole] = $save($change($d, 'D', ['is_customer_cancel' => 1]));
    $check('[U3] given the role by an update, it is refused with the sentence', [$savedRole, \in_array($refusal, $messagesRole, true)], [false, true]);
    $check('[U3] its row is as it was, the holder too', [$row($d), $holders()], [['state' => 1, 'is_cancelled' => 0, 'is_customer_cancel' => 0, 'customer_can_cancel' => 1], [$a]]);

    // U4: the holder cannot leave the cancelled family while it keeps the role
    [$savedHidden, , $messagesHidden] = $save($change($a, 'A', ['is_cancelled' => 0, 'is_customer_cancel' => 1]));
    $check('[U4] Cancellation status taken off the holder, the role switch still on (the edit screen hides it), is refused',
        [$savedHidden, \in_array($refusal, $messagesHidden, true)], [false, true]);
    [$savedAlone, , $messagesAlone] = $save($change($a, 'A', ['is_cancelled' => 0]));
    $check('[U4] an update that sends Cancellation status alone is refused the same way: the stored role counts',
        [$savedAlone, \in_array($refusal, $messagesAlone, true)], [false, true]);
    $check('[U4] the holder is as it was', $row($a), ['state' => 1, 'is_cancelled' => 1, 'is_customer_cancel' => 1, 'customer_can_cancel' => 0]);
    [$savedBoth] = $save($change($a, 'A', ['is_cancelled' => 0, 'is_customer_cancel' => 0]));
    $check('[U4] both taken off in one save: accepted, and no status holds the role', [$savedBoth, $row($a)['is_cancelled'] ?? null, $holders()], [true, 0, []]);

    // U5: no last-holder guard
    [$savedOn] = $save($change($b, 'B', ['is_customer_cancel' => 1]));
    [$savedOff, , $messagesOff] = $save($change($b, 'B', ['is_customer_cancel' => 0]));
    $check('[U5] the only holder turns the role off: accepted, with no refusal', [$savedOn, $savedOff, \in_array($refusal, $messagesOff, true)], [true, true, false]);
    $check('[U5] and no status holds it', $holders(), []);

    // R: the target
    $save($change($b, 'B', ['is_customer_cancel' => 1]));
    $check('[R1] the holder, published and a cancellation status, is the target', [OrderStatusHelper::getCustomerCancelId(), CustomerCancel::target()], [$b, $b]);
    $check('[N1] a customer\'s own order in a status that allows the cancel: OPEN', $verdict($d), CustomerCancel::OPEN);
    $check('[N1] an order in the holder itself: NOT_ALLOWED', $verdict($b), CustomerCancel::NOT_ALLOWED);
    $check('[N1] an order in a status that does not allow the cancel: NOT_ALLOWED', $verdict($a), CustomerCancel::NOT_ALLOWED);

    $write('state = 0', 'id = ' . $b);
    $check('[R2] the holder unpublished: no target, while it still holds the role', [CustomerCancel::target(), OrderStatusHelper::getCustomerCancelId()], [null, $b]);
    $check('[N1] then the same order: OFF', $verdict($d), CustomerCancel::OFF);
    $write('state = 1', 'id = ' . $b);
    $check('[R2] published again, it is the target again', CustomerCancel::target(), $b);

    $write('is_customer_cancel = 0', 'is_customer_cancel = 1');
    $check('[R3] no status in the role: no target', [OrderStatusHelper::getCustomerCancelId(), CustomerCancel::target()], [null, null]);
    $check('[N1] no role means no cancel: the same order is OFF', $verdict($d), CustomerCancel::OFF);
    $write('is_customer_cancel = 1', 'id = ' . $d);
    $check('[R3] a status outside the cancelled family holding the flag by a direct write is no target', CustomerCancel::target(), null);
    $write('is_customer_cancel = 0', 'id = ' . $d);

    // M1: the update's step
    $withOption(null);
    $check('[M1] Options without the value: the step does nothing', CustomerCancelRoleUpdate::fromOptions(db: $db), null);

    $kept = $withOption((string) $b);
    unset($kept[$optionKey]);
    $check('[M1] a value naming a cancellation status, no holder: it takes the role', CustomerCancelRoleUpdate::fromOptions(db: $db), ['named' => $b, 'holder' => $b]);
    $check('[M1] it alone', $holders(), [$b]);
    $check('[M1] the value is gone, every other Option as it was', $withoutOption() === $kept && !\array_key_exists($optionKey, ComponentOptions::stored(db: $db)), true);
    $check('[M1] a second run finds nothing', CustomerCancelRoleUpdate::fromOptions(db: $db), null);

    $write('is_customer_cancel = 0', 'is_customer_cancel = 1');
    $withOption((string) $d);
    $check('[M1] a value naming a status outside the cancelled family sets no role', CustomerCancelRoleUpdate::fromOptions(db: $db), ['named' => $d, 'holder' => 0]);
    $check('[M1] no status holds it, and the value is gone', [$holders(), \array_key_exists($optionKey, ComponentOptions::stored(db: $db))], [[], false]);

    $write('is_cancelled = 1', 'id = ' . $a);
    $write('is_customer_cancel = 1', 'id = ' . $b);
    $withOption((string) $a);
    $check('[M1] a status that holds the role already keeps it', CustomerCancelRoleUpdate::fromOptions(db: $db), ['named' => $a, 'holder' => $b]);
    $check('[M1] the one named does not take it, and the value is gone', [$holders(), \array_key_exists($optionKey, ComponentOptions::stored(db: $db))], [[$b], false]);
} catch (\Throwable $e) {
    $fail++;
    echo '  FAIL the run stopped: ', \get_class($e), ': ', $e->getMessage(), ' (', basename($e->getFile()), ':', $e->getLine(), ")\n";
} finally {
    // Every write of the run is in this process's copies, which go with its connection.
    $app->loadIdentity(new User(0));
}

$check('[T1] the run\'s statuses as committed are as they were, its holder of the role included', $statuses(), $statusesBefore);
$check('[T1] as many statuses as before, as committed', $shopCount(), $countBefore);
$check('[T1] the run\'s Options as committed are as they were, byte for byte', $optionsRaw(), $optionsBefore);
$check('[T1] every write of the run was in this process\'s copies', ProcessSeam::untouched(), []);
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table of the shop\'s holds exactly the rows it held (' . \count($before) . ' read on a connection of the census\'s own, by the shop\'s prefix), no table was made there, and the media folders and the download store hold the files they held' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no statement of the run named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);

echo "\n", $pass, ' passed, ', $fail, " failed\n";
exit($fail > 0 ? 1 : 0);
