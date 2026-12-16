<?php

/**
 * A USER GROUP DELETED IN JOOMLA: WHAT IT LEAVES IN THE SHOP.
 *
 * The group is deleted the way Users > Groups deletes one (com_users' own model, as a Super User), so Joomla deletes
 * the groups under it with it and raises its two group events, which the system plugin answers.
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun), started before anything reads the
 * database: the configuration with the shop's rows (the groups and their price display among them), the accounts and
 * the orders empty. Every request's process adopts the run (ApiCallWorker). A statement that names a table outside the
 * run's prefix is refused and counted.
 *
 *   [UD1] ★ every column of the install SQL whose name may name an account or a user group has a stated answer to its
 *         deletion (harness AccountColumns), and no stated column is gone from the SQL: a table added to the schema
 *         cannot leave it open.
 *   [UD2] ★ a group with two groups under it is deleted: the price display of the three goes, every other group's
 *         stays, and Reset to default lists none of the three (a nameless row is nobody's group).
 *   [UD3] ★ a group named by every column that may name one is deleted: each does what is stated of it (its row goes,
 *         or it keeps the number), one row planted a table.
 *   [UD4] ★ a group is not deleted while a price row, or the last of a discount's customer groups, is a group's under
 *         it, which goes with it: the refusal names what stands in the way and the groups under it; nothing is deleted.
 *   [UD5] ★ a price display left by a group deleted before is removed by the installation's and the update's step, and
 *         by Tools > Users & groups, which says how many it removed.
 *   [UD6] ★ a checkout field and a document rule of an order status keep a group deleted since on their part, marked,
 *         so a save never turns it into every group; no form picks the groups a record is for with a list that drops
 *         one.
 *   [UD7] every table of the shop's holds exactly the rows it held, read on a connection of the census's own under the
 *         shop's prefix, and no statement of the run named a table outside its prefix.
 *
 * Fixtures: groups of the run's own, saved by com_users' model under the root group, a product with a price row and a
 * discount, all in the run's tables. Mail is off. No stock is read or moved.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/usergroup-deletion-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/AccountColumns.php';

use Alfa\Component\Alfa\Administrator\Service\Maintenance\ResetToDefault;
use Alfa\Component\Alfa\Administrator\Service\Setup\InstallSteps;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zgroupdel', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_users', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

if (!PluginHelper::isEnabled('system', 'alfasync')) {
    fwrite(STDERR, "System - Alfa Commerce (plg_system_alfasync) is not installed and enabled on this site.\n");
    exit(2);
}

// The system plugin hears the group events: subscribed as a web request subscribes it.
PluginHelper::importPlugin('system', 'alfasync');
MailOff::engage();

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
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

echo "A user group deleted in Joomla: what it leaves in the shop\n", str_repeat('=', 70), "\n";

/** Every table of the shop's and its files, on the census's own connection, by the shop's own prefix. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$before = $census();
$run = 'UD' . strtoupper(bin2hex(random_bytes(3)));
$api = ApiCall::open($isolated->db, (string) $app->get('secret'));
$app->loadIdentity(new User($api->userId));

$count = static fn (string $table, string $where): int => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}{$table}` WHERE {$where}")->loadResult();
$groups = static fn (): object => $app->bootComponent('com_users')->getMVCFactory()->createModel('Group', 'Administrator', ['ignore_request' => true]);
$root = (int) $db->setQuery('SELECT id FROM #__usergroups WHERE parent_id = 0')->loadResult();

/** A group of the run's own, saved as Users > Groups saves one; its number. */
$group = static function (string $word, int $parent) use ($db, $groups, $run): int {
    $model = $groups();

    if (!$model->save(['id' => 0, 'title' => $run . ' ' . $word, 'parent_id' => $parent])) {
        throw new RuntimeException('the group was not saved: ' . $model->getError());
    }

    return (int) $db->setQuery('SELECT id FROM #__usergroups WHERE title = ' . $db->quote($run . ' ' . $word))->loadResult();
};
/** Delete a group as Users > Groups does; the model's answer and its error. */
$delete = static function (int $id) use ($groups): array {
    $model = $groups();
    $pks = [$id];

    return [(bool) $model->delete($pks), html_entity_decode((string) $model->getError(), ENT_QUOTES, 'UTF-8')];
};
/** The groups Reset to default lists, those of the run's own and the ones with no name. */
$listed = static fn (): array => array_values(array_filter(
    (new ResetToDefault($db))->preview()['groups'],
    static fn (array $row): bool => $row['title'] === '' || str_starts_with($row['title'], $run),
));

try {
    // [UD1]
    $schema = AccountColumns::judge(installSql: JPATH_ADMINISTRATOR . '/components/com_alfa/sql/install.mysql.utf8.sql');
    $check('[UD1] ★ every column of the install SQL that may name an account or a user group (' . $schema['columns'] . ') has a stated answer to its deletion, and none stated is gone',
        [$schema['unstated'], $schema['gone']], [[], []]);

    // [UD2]
    $top = $group('trade', $root);
    $middle = $group('trade north', $top);
    $leaf = $group('trade north one', $middle);
    $beside = $group('beside', $root);
    $three = "{$top}, {$middle}, {$leaf}";
    $db->setQuery("UPDATE #__alfa_usergroups SET prices_enable = 1 WHERE usergroup_id IN ({$three}, {$beside})")->execute();
    $others = $count('alfa_usergroups', "usergroup_id NOT IN ({$three})");
    $check('fixture: a saved group has its price display, and Reset to default lists the four changed ones',
        [$count('alfa_usergroups', "usergroup_id IN ({$three})"), \count($listed())], [3, 4]);
    $check('[UD2] ★ Users deletes the group with the two under it', [$delete($top), $count('usergroups', "id IN ({$three})")], [[true, ''], 0]);
    $check('[UD2] ★ the price display of the three goes and every other group\'s stays',
        [$count('alfa_usergroups', "usergroup_id IN ({$three})"), $count('alfa_usergroups', "usergroup_id NOT IN ({$three})")], [0, $others]);
    $check('[UD2] ★ Reset to default lists the group that is there, and none without a name', array_column($listed(), 'title'), [$run . ' beside']);

    // [UD3]
    $named = $group('named', $root);
    $answers = AccountColumns::answers(AccountColumns::GROUP);
    // A price row for the group refuses the delete (UD4), and its price display is made with the group.
    $planted = array_diff_key($answers, array_flip(['alfa_items_prices.usergroup_id', 'alfa_usergroups.usergroup_id']));
    $holds = static fn (string $table, string $column): int|string => match ($column) {
        'group_list' => $root . ',' . $named,
        'issues_doc_rules' => json_encode([['usergroups' => [(string) $named], 'series' => 'invoice']]),
        default => $named,
    };
    $rows = AccountColumns::plantAll(db: $db, answers: $planted, named: $holds, beside: ['alfa_price_group_sets' => ['digest' => sha1($root . ',' . $named)]]);
    $planted['alfa_usergroups.usergroup_id'] = $answers['alfa_usergroups.usergroup_id'];
    $rows['alfa_usergroups'] = 'usergroup_id = ' . $named;
    $check('fixture: a row in each of ' . \count($rows) . ' tables names the group, and it is deleted',
        [array_keys(array_diff(AccountColumns::found(db: $db, answers: $planted, planted: $rows, named: $holds), [AccountColumns::STAYS])), $delete($named)], [[], [true, '']]);
    $found = AccountColumns::found(db: $db, answers: $planted, planted: $rows, named: $holds);
    $wrong = [];

    foreach ($planted as $column => [$answer, $why]) {
        if ($found[$column] !== $answer) {
            $wrong[$column] = $found[$column] . ', stated ' . $answer . ' (' . $why . ')';
        }
    }

    $check('[UD3] ★ each of the ' . \count($planted) . ' columns that may name a group and do not refuse its delete does what is stated of it', $wrong, []);

    // [UD4]
    $over = $group('over', $root);
    $priced = $group('over priced', $over);
    $price = AccountColumns::plant(db: $db, table: 'alfa_items_prices', named: ['usergroup_id' => $priced, 'state' => 0]);
    $refused = $delete($over);
    $check('[UD4] ★ a group is not deleted while a price row is for a group under it, and the refusal counts the row and names that group', [
        $refused[0], str_contains($refused[1], Text::sprintf('COM_ALFA_USERGROUP_DELETE_HAS_PRICE_ROWS', 1, 1)),
        str_contains($refused[1], Text::sprintf('COM_ALFA_USERGROUP_DELETE_WITH_GROUPS_UNDER', $run . ' over priced')),
        $count('usergroups', "id IN ({$over}, {$priced})"), $count('alfa_usergroups', "usergroup_id IN ({$over}, {$priced})"),
    ], [false, true, true, 2, 2]);
    $db->setQuery('DELETE FROM #__alfa_items_prices WHERE ' . $price)->execute();

    $discount = AccountColumns::plant(db: $db, table: 'alfa_discounts', named: ['state' => 0]);
    $discountId = (int) $db->setQuery('SELECT id FROM #__alfa_discounts WHERE ' . $discount)->loadResult();
    $db->setQuery("INSERT INTO #__alfa_discount_usergroups (discount_id, usergroup_id) VALUES ({$discountId}, {$over}), ({$discountId}, {$priced})")->execute();
    $refused = $delete($over);
    $check('[UD4] ★ nor while a discount is for it and a group under it alone: the two go together, and the refusal names the discount', [
        $refused[0], str_contains($refused[1], '#' . $discountId), $count('usergroups', "id IN ({$over}, {$priced})"), $count('alfa_discount_usergroups', "discount_id = {$discountId}"),
    ], [false, true, 2, 2]);
    $db->setQuery("INSERT INTO #__alfa_discount_usergroups (discount_id, usergroup_id) VALUES ({$discountId}, {$beside})")->execute();
    $check('[UD4] with a third group on the discount they are deleted', [$delete($over), $count('usergroups', "id IN ({$over}, {$priced})")], [[true, ''], 0]);

    // [UD5]
    $gone = (int) $db->setQuery('SELECT MAX(id) + 1000 FROM #__usergroups')->loadResult();
    $leave = static fn (): mixed => $db->setQuery("INSERT INTO #__alfa_usergroups (usergroup_id, prices_enable, prices_display) VALUES ({$gone}, 1, '{}'), ({$gone} + 1, 0, '{}')")->execute();
    $leave();
    $there = $count('alfa_usergroups', "usergroup_id < {$gone}");
    $db->setQuery("DELETE FROM #__alfa_usergroups WHERE usergroup_id = {$beside}")->execute();
    $check('[UD5] ★ the installation\'s and the update\'s step removes the rows of groups deleted before, keeps every other and adds the missing one',
        [(new InstallSteps(db: $db))->syncUsergroups(), $count('alfa_usergroups', "usergroup_id >= {$gone}"), $count('alfa_usergroups', "usergroup_id < {$gone}")], [1, 0, $there]);
    $leave();
    $ran = $api->request('POST', 'v1/alfa/tools/run', ['action' => 'tools.users', 'once' => bin2hex(random_bytes(8))]);
    // The tool's sentence, in whatever language the request answers: its last figure is the groups removed.
    $said = preg_match_all('/\d+/', (string) ($ran['json']['data']['attributes']['message'] ?? ''), $figures) > 0 ? (int) end($figures[0]) : null;
    $check('[UD5] ★ Tools > Users & groups removes them too, and says how many',
        [(int) $ran['status'], $said, $count('alfa_usergroups', "usergroup_id >= {$gone}")], [200, 2, 0]);

    // [UD6]
    $forms = JPATH_ADMINISTRATOR . '/components/com_alfa/forms/';
    $kept = [];
    $rootTitle = (string) $db->setQuery("SELECT title FROM #__usergroups WHERE id = {$root}")->loadResult();

    foreach (['checkout field' => 'formfield', 'document rule of an order status' => 'orderstatus_doc_rule'] as $what => $file) {
        $form = $container->get(FormFactoryInterface::class)->createForm('zgroupdel.' . $file, []);
        $form->loadFile($forms . $file . '.xml');
        $form->setValue('usergroups', null, [(string) $gone, (string) $root]);
        $field = $form->getField('usergroups');
        $texts = array_column(array_map(static fn (mixed $option): array => (array) $option, (new ReflectionMethod($field, 'getOptions'))->invoke($field)), 'text', 'value');
        $kept[$what] = [$texts[$gone] ?? null, trim((string) ($texts[$root] ?? ''), '- ')];
    }

    $check('[UD6] ★ a checkout field and a document rule offer the deleted group they hold, marked, beside the one that is there',
        $kept, array_fill_keys(array_keys($kept), [Text::sprintf('COM_ALFA_SCOPE_ENTITY_DELETED', $gone), $rootTitle]));
    $dropping = [];

    foreach (glob($forms . '*.xml') ?: [] as $file) {
        foreach (simplexml_load_file($file)->xpath('//field[@multiple="true"]') ?: [] as $field) {
            if (strtolower((string) $field['type']) === 'usergrouplist') {
                $dropping[] = basename($file) . ' ' . $field['name'];
            }
        }
    }

    $check('[UD6] ★ no form picks the groups a record is for with a list that drops a deleted one', $dropping, []);
} catch (\Throwable $e) {
    $check('[UD0] the run reached its arms', \get_class($e) . ': ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
}

// [UD7]
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'UD7');
$check('[UD7] every table of the shop\'s holds exactly the rows it held (' . \count($before) . ' read on a connection of the census\'s own, by the shop\'s prefix), no table was made there, and the media folders and the download store hold the files they held' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[UD7] no statement of the run, in any of its processes, named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);

echo "\nuser group deletion: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
