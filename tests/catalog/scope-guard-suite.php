<?php

/**
 * THE LAST ENTRY OF A SCOPE PART IS NEVER REMOVED SILENTLY.
 *
 * An empty part of a scope means everything is allowed, so what is deleted is refused when it is the last entry of a
 * part somewhere: a discount's, a tax's and a cart rule's (as before), and a payment or a shipping method's categories,
 * manufacturers and places. A category on a shipping method's categories not delivered refuses too. Joomla's customer
 * groups are refused through the users event the sync plugin answers; an account's delete cannot be refused there, so
 * its rules are named to staff. A form saved unchanged never turns a part whose entity was deleted into every one: the
 * pickers keep the deleted entity on its part, marked.
 *
 *   [SG1] ★ a category that is the last one a shipping method serves is not deleted: the refusal names the method,
 *         the category and the method's row stay; the REST model answers the same refusal as text.
 *   [SG2] ★ a category a method serves beside another is deleted, its row goes and the other stays.
 *   [SG3] ★ a delete of several is judged as a whole: a method's only two categories are refused together.
 *   [SG4] ★ a manufacturer that is the last one of a payment method is not deleted.
 *   [SG5] ★ a place that is the last one of a shipping method is not deleted.
 *   [SG6] ★ a category on a shipping method's categories not delivered is not deleted.
 *   [SG7] ★ a customer group that is the last one of a discount and of a payment method, and that a price row is
 *         for, refuses its delete: by the guard, and by the sync plugin's answer to Joomla's event, which names
 *         them and counts the price rows. A group nothing names alone is not refused.
 *   [SG8] ★ the rules and methods that name a deleted account are named (what its notification says).
 *   [SG9] ★ a discount whose customer group and customer no longer exist offers both to its form, marked as
 *         deleted; saved with what its form posts, the two parts are stored as they were, never as every group or
 *         every customer; emptied on purpose, a part is stored as every one.
 *   [SG10] ★ a users scope field drawn is Joomla's fancy select searching the accounts as typed (users.search, with the
 *         form's token, from two letters), never every account of the site: it offers the form's own option, the
 *         accounts the record holds by name and the deleted one marked, both selected, and no other account; the held
 *         accounts are named with one query.
 *   [SG11] ★ every account picker of the forms is the search, with no query and no layout of its own: the users scope
 *         fields (products, categories, discounts, taxes, cart rules, payment and shipping methods, checkout fields)
 *         of every account, the order status's administrator recipients of the staff; each kind's search answers the
 *         sections of its forms, and no field of the forms lists the accounts by a query.
 *   [SG12] ★ each kind's search answers whoever may create or edit in one of its sections and nobody else, a visitor
 *         neither; the endpoint asks the form's token, then that permission, before it answers; each section declares
 *         both.
 *   [SG13] ★ the staff search finds the accounts not blocked that can log in to the administrator, as Joomla decides
 *         it (a group that allows the login, or a Super User's), never a blocked one, a customer, or one whose other
 *         group denies the login; the order status's administrator recipients field searches them (users.search,
 *         audience staff) and offers the recipients it holds by name and e-mail, the blocked one and the deleted one
 *         marked, all selected, named with one query.
 *   [SG14] ★ a recipient that can no longer log in to the administrator (by its groups, or since its other group denies
 *         it) is marked in the recipients field, is never sent the order's details: the status e-mail names it first
 *         as not sent to, once, and sends to the staff alone; the order's history says it in one line naming it; the
 *         one definition of "the status tells staff" counts the staff alone.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables); no row of the shop's changed and
 *         nothing was written outside this process's copies (ProcessSeam::untouched()).
 *
 * Fixtures: categories, manufacturers, a place, payment and shipping methods, a product with a price row and discounts
 * of this run's own, in this process's copies: the catalogue, the orders and the rules (harness InventoryFixtures), the
 * methods with their scopes (harness OwnMethods) and the places (harness HeldPlaces), the work sealed
 * (ProcessSeam::seal()): a statement that would reach a table no copy holds is refused and named. Nothing is rolled
 * back but [SG7]'s guard transaction, which holds only its locked reads of the copies. The customer groups of [SG7] and
 * the accounts of [SG10] and [SG13] (in the site's groups, read as Joomla reads them) are the run's own (harness
 * OwnShop): real rows, made before the seal and removed after it, so the shop's reads of the groups and the accounts
 * see them. For SG13 a deny of the administrator login on one group in the site's root rules, and for SG14 an order
 * status of the run's own with its recipients (harness OwnStatuses): both in this process's copies. SG14 gives the
 * run's status this run's accounts as its administrator recipients and runs its e-mail for an order of the run's own
 * with mail off (nothing is sent). The group and the account that "no longer exist" are ids above every existing one,
 * never rows of the shop.
 *
 * A place's delete reads the customers' addresses under a lock (AddressPlaces::holdersOf()), which no copy can serve:
 * under the seal it is refused and named, so [SG5] awaits a run on a prefix of its own (harness IsolatedRun). It runs
 * last, so every other arm is read meanwhile.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/scope-guard-suite.php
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
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Field\ScopeusergroupsField;
use Alfa\Component\Alfa\Administrator\Field\ScopeusersField;
use Alfa\Component\Alfa\Administrator\Field\StaffusersField;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderHistoryHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\AccountSearch;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RuleScopeGuard;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ScopeDeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStatusEmail;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Event\User\UserGroupBeforeDeleteEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\UserGroupsHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Table\Usergroup;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnMethods.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldPlaces.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$app->loadDocument();

// The administrator's layouts render here as a page draws them, asking the application for its template; a suite runs
// from the site docroot, where the administrator's template is not among the installed templates, so an installed one
// is pinned, as the suites that already draw the administrator's layouts do.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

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
    echo "  FAIL {$what}\n    got  ", json_encode($got), "\n    want ", json_encode($want), "\n";
}

/**
 * The attributes of the first element of that name, each read on its own (a bare one is ''), its value unescaped:
 * never by its place among the others, so a mark added beside them (data-alfa-search) changes nothing here.
 *
 * @return array<string, string>
 */
$attributesOf = static function (string $html, string $element): array {
    if (!preg_match('~<' . preg_quote($element, '~') . '\b([^>]*)>~', $html, $tag)) {
        return [];
    }

    preg_match_all('~([^\s=/>"]+)(?:="([^"]*)")?~', $tag[1], $pairs, PREG_SET_ORDER);
    $attributes = [];

    foreach ($pairs as $pair) {
        $attributes[$pair[1]] = html_entity_decode($pair[2] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    return $attributes;
};
// The attributes the account pickers search by: as typed, the like term, from two letters, at that address.
$searchOf = static fn (array $attributes, string $url): array => [
    'remote-search' => $attributes['remote-search'] ?? null,
    'term-key' => $attributes['term-key'] ?? null,
    'min-term-length' => $attributes['min-term-length'] ?? null,
    'url' => preg_match($url, $attributes['url'] ?? '') === 1,
];
$searchWant = ['remote-search' => '', 'term-key' => 'like', 'min-term-length' => '2', 'url' => true];

echo "The last entry of a scope part is never removed silently\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, which never counts this process's copies. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$runSuperUser = OwnShop::superUser($db, 'scope-guard');
$before = $census();
$run = bin2hex(random_bytes(3));
// [SG7]'s customer groups, the run's own: real rows, made before the seal and removed after it (OwnShop), so real
// accounts could be mapped to them and the shop's reads of the groups see them.
$group = OwnShop::group($db, 'sg-' . $run);
$freeGroup = OwnShop::group($db, 'sg-free-' . $run);
// [SG10]'s account the users field must not offer, blocked.
$otherUser = OwnShop::account($db, 'sg-disposable-' . $run, [OwnShop::registeredGroup()], blocked: true);

// [SG13] the staff: groups read as Joomla reads them, then accounts of this run's own in a group that may log in
// to the administrator, in a Super Users group, blocked, a customer's, and one whose other group comes to deny it.
$rootRules = Access::getAssetRules(1);
$groupPaths = array_map(static fn (object $read): array => array_map('intval', (array) $read->path), UserGroupsHelper::getInstance()->getAll());
ksort($groupPaths);
$groupIds = array_keys($groupPaths);
$may = static fn (int $group, string $action): ?bool => $rootRules->allow($action, $groupPaths[$group]);
$loginGroup = $superGroup = $customerGroup = $denyGroup = 0;

foreach ($groupIds as $candidate) {
    $admin = $may($candidate, 'core.admin');
    $login = $may($candidate, 'core.login.admin');
    $superGroup = $superGroup ?: ($admin === true ? $candidate : 0);
    $loginGroup = $loginGroup ?: ($login === true && $admin !== true ? $candidate : 0);
    $customerGroup = $customerGroup ?: ($login !== true && $admin !== true ? $candidate : 0);
}

foreach ($groupIds as $candidate) {
    if ($loginGroup > 0 && !\in_array($candidate, $groupPaths[$loginGroup], true) && $may($candidate, 'core.admin') !== true) {
        $denyGroup = $candidate;

        break;
    }
}

check('fixture: groups that may log in to the administrator, as Super Users or by the login alone, one that may not, and one to deny the login',
    [$loginGroup > 0, $superGroup > 0, $customerGroup > 0, $denyGroup > 0], [true, true, true, true]);
// [SG13]'s staff: accounts of the run's own, real rows made before the seal, in a group that may log in to the
// administrator, blocked in it, in a customer's group, in that group and the one [SG13] comes to deny, and in a Super
// Users group. Each one's name, username and e-mail are OwnShop's, read back.
$staff = [];

foreach (['a' => [[$loginGroup], false], 'b' => [[$loginGroup], true], 'c' => [[$customerGroup], false], 'd' => [[$loginGroup, $denyGroup], false], 'e' => [[$superGroup], false]] as $tag => [$groups, $blocked]) {
    $staff[$tag] = \in_array(0, $groups, true) ? 0 : OwnShop::account($db, 'sg-staff-' . $run . '-' . $tag, $groups, blocked: $blocked);
}

[$staffA, $staffB, $staffC, $staffD, $staffE] = array_values($staff);
$staffRows = array_map(static fn (int $id): array => $id > 0 ? (array) $db->setQuery("SELECT name, username, email FROM `{$p}users` WHERE id = {$id}")->loadAssoc() : ['name' => '', 'username' => '', 'email' => ''], $staff);

// The status [SG14] e-mails for, the run's own, with the statuses' recipients, and the site's access rules [SG13]
// denies a login in: in this process's copies. The methods' tables, with a payment and a shipping method of the run's
// own that no arm names (OwnMethods), and the places (HeldPlaces): the arms' methods and place are written there. Then
// the fixtures' copies and the seal.
$ownStatus = OwnStatuses::make($db, 'scope-guard ' . $run);
ProcessSeam::engage($db, 'assets');
OwnMethods::engage($db,
    payment: ['type' => 'standard', 'name' => 'SG payment ' . $run, 'params' => []],
    shipment: ['type' => 'standard', 'name' => 'SG shipment ' . $run, 'params' => []]);
HeldPlaces::engage($db);
$fx = new InventoryFixtures(db: $db, token: 'SG' . $run, superUserId: $runSuperUser);
$fx->begin();
$reached = '';

try {
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $now = gmdate('Y-m-d H:i:s');
    $operatorId = $runSuperUser;
    check('fixture: an operator to delete and save as', $operatorId > 0, true);
    $app->loadIdentity(new User($operatorId));

    /** A row of this run's own, by SQL, and its name in every language table that has one. */
    $named = static function (string $base, string $langKey, int $id, string $name) use ($db, $p): void {
        foreach ($db->setQuery("SHOW TABLES LIKE '{$p}{$base}\\_%'")->loadColumn() as $table) {
            if (!preg_match('/^' . preg_quote($p . $base, '/') . '_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
                continue;
            }

            $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn();

            if (\in_array($langKey, $columns, true) && \in_array('name', $columns, true)) {
                $row = (object) [$langKey => $id, 'name' => $name];
                $db->insertObject($table, $row);
            }
        }
    };
    $category = static function (string $label) use ($db, $now, $named, $run): int {
        $row = (object) ['parent_id' => 0, 'state' => 1, 'modified' => $now];
        $db->insertObject('#__alfa_categories', $row, 'id');
        $named('alfa_categories', 'id_category', (int) $row->id, 'ALFA SG category ' . $label . ' ' . $run);

        return (int) $row->id;
    };
    $manufacturer = static function (string $label) use ($db, $now, $named, $run): int {
        $row = (object) ['state' => 1, 'modified' => $now];
        $db->insertObject('#__alfa_manufacturers', $row, 'id');
        $named('alfa_manufacturers', 'id_manufacturer', (int) $row->id, 'ALFA SG manufacturer ' . $label . ' ' . $run);

        return (int) $row->id;
    };
    $place = static function (string $label) use ($db, $named, $run): int {
        $row = (object) ['code2' => 'ZZ', 'code3' => 'ZZZ', 'parent_id' => 0, 'state' => 1];
        $db->insertObject('#__alfa_places', $row, 'id');
        $named('alfa_places', 'id_place', (int) $row->id, 'ALFA SG place ' . $label . ' ' . $run);

        return (int) $row->id;
    };

    /** A payment or a shipping method of this run's own, with the scope rows given ([part => ids]); every other part is the "every one" row. */
    $method = static function (string $kind, string $label, array $scope) use ($db, $p, $named, $run): int {
        $row = (object) ['type' => 'standard', 'color' => '', 'bg_color' => '', 'params' => '{}', 'show_on_product' => 1, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0, 'state' => 1];
        $db->insertObject('#__alfa_' . $kind . 's', $row, 'id');
        $id = (int) $row->id;

        foreach (['categories' => 'category_id', 'manufacturers' => 'manufacturer_id', 'places' => 'place_id', 'usergroups' => 'usergroup_id', 'users' => 'user_id'] as $part => $column) {
            foreach ($scope[$part] ?? [0] as $value) {
                $db->setQuery("INSERT INTO `{$p}alfa_{$kind}_{$part}` ({$kind}_id, {$column}) VALUES ({$id}, " . (int) $value . ')')->execute();
            }
        }

        foreach ($scope['excluded_categories'] ?? [] as $value) {
            $db->setQuery("INSERT INTO `{$p}alfa_shipment_excluded_categories` (shipment_id, category_id) VALUES ({$id}, " . (int) $value . ')')->execute();
        }

        $named('alfa_' . $kind . 's', 'id_' . $kind, $id, 'ALFA SG ' . $kind . ' ' . $label . ' ' . $run);

        return $id;
    };
    $rowsOf = static fn (string $table, string $key, int $id, string $column): array => array_map('intval', $db->setQuery(
        "SELECT {$column} FROM `{$p}{$table}` WHERE {$key} = {$id} ORDER BY {$column}",
    )->loadColumn() ?: []);
    $exists = static fn (string $table, int $id): bool => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}{$table}` WHERE id = {$id}")->loadResult() === 1;

    /** A delete through a model: whether it was done, and the refusal as the REST answer carries it. */
    $delete = static function (string $name, array $ids, string $side = 'Administrator') use ($app, $factory): array {
        $model = $factory->createModel($name, $side, ['ignore_request' => true]);
        $pks = $ids;
        $done = (bool) $model->delete($pks);
        $error = $model->getError(null, false);
        $app->getMessageQueue(true);

        return [
            'done' => $done,
            'scope' => $error instanceof ScopeDeleteRefusedException,
            'refusal' => $error instanceof DeleteRefusedException ? $error->plain : (\is_string($error) ? $error : ''),
        ];
    };

    // [SG1] the last category of a shipping method.
    $catLast = $category('last');
    $shipOne = $method('shipment', 'one category', ['categories' => [$catLast]]);
    $shipName = 'ALFA SG shipment one category ' . $run;
    $one = $delete('Category', [$catLast]);
    check('[SG1] ★ the last category a shipping method serves is not deleted', [$one['done'], $one['scope'], $exists('alfa_categories', $catLast)], [false, true, true]);
    check('[SG1] ★ the refusal is the methods\' sentence and names the method', [str_contains($one['refusal'], $shipName), str_contains($one['refusal'], sprintf('(#%d)', $shipOne))], [true, true]);
    check('[SG1] ★ the method keeps its category', $rowsOf('alfa_shipment_categories', 'shipment_id', $shipOne, 'category_id'), [$catLast]);
    $rest = $delete('Category', [$catLast], 'Api');
    check('[SG1] ★ the REST model refuses it with the same sentence, as text', [$rest['done'], $rest['refusal'] === $one['refusal'], str_contains($rest['refusal'], '<')], [false, true, false]);

    // [SG2] one of two.
    $catA = $category('a');
    $catB = $category('b');
    $shipTwo = $method('shipment', 'two categories', ['categories' => [$catA, $catB]]);
    $two = $delete('Category', [$catA]);
    check('[SG2] ★ a category a method serves beside another is deleted', [$two['done'], $two['refusal'], $exists('alfa_categories', $catA)], [true, '', false]);
    check('[SG2] ★ its row goes and the other stays', $rowsOf('alfa_shipment_categories', 'shipment_id', $shipTwo, 'category_id'), [$catB]);

    // [SG3] the whole selection.
    $catC = $category('c');
    $catD = $category('d');
    $payTwo = $method('payment', 'two categories', ['categories' => [$catC, $catD]]);
    $together = $delete('Category', [$catC, $catD]);
    check('[SG3] ★ a payment method\'s only two categories are refused together', [$together['done'], $together['scope'], str_contains($together['refusal'], 'ALFA SG payment two categories ' . $run)], [false, true, true]);
    check('[SG3] ★ both stay, with their rows', [$exists('alfa_categories', $catC), $exists('alfa_categories', $catD), $rowsOf('alfa_payment_categories', 'payment_id', $payTwo, 'category_id')], [true, true, [$catC, $catD]]);

    // [SG4] the last manufacturer of a payment method.
    $maker = $manufacturer('last');
    $payMaker = $method('payment', 'one manufacturer', ['manufacturers' => [$maker]]);
    $made = $delete('Manufacturer', [$maker]);
    check('[SG4] ★ the last manufacturer of a payment method is not deleted, and the refusal names the method',
        [$made['done'], $made['scope'], str_contains($made['refusal'], 'ALFA SG payment one manufacturer ' . $run), $rowsOf('alfa_payment_manufacturers', 'payment_id', $payMaker, 'manufacturer_id')], [false, true, true, [$maker]]);

    // [SG6] a category not delivered.
    $catNot = $category('not delivered');
    $shipNot = $method('shipment', 'not delivered', ['excluded_categories' => [$catNot]]);
    $notDelivered = $delete('Category', [$catNot]);
    check('[SG6] ★ a category on a shipping method\'s categories not delivered is not deleted, and the refusal names the method',
        [$notDelivered['done'], $notDelivered['scope'], str_contains($notDelivered['refusal'], 'ALFA SG shipment not delivered ' . $run), $rowsOf('alfa_shipment_excluded_categories', 'shipment_id', $shipNot, 'category_id')], [false, true, true, [$catNot]]);

    // [SG7] a customer group of this run's own (made before the seal): the last group of a discount and of a payment
    // method, with a price row.

    $tags = $db->setQuery("SELECT lang_code FROM `{$p}languages` WHERE published = 1")->loadColumn() ?: [MultilingualHelper::getDefaultLanguageTag()];
    $saveDiscount = static function (array $data) use ($app, $factory, $tags, $run): int {
        $data += ['id' => 0, 'state' => 1, 'value' => '10', 'is_amount' => 0, 'behavior' => 1, 'apply_before_tax' => 1,
            'categories' => [0], 'manufacturers' => [0], 'places' => [0], 'usergroups' => [0], 'users' => [0]];

        foreach ($tags as $tag) {
            $data['name_' . MultilingualHelper::normaliseTag(tag: (string) $tag)] ??= 'ALFA SG discount ' . ($data['tag'] ?? '') . ' ' . $run;
        }

        unset($data['tag']);
        $app->getInput()->post->set('jform', $data);
        $model = $factory->createModel('Discount', 'Administrator', ['ignore_request' => true]);

        if (!$model->save($data)) {
            throw new \RuntimeException('discount save refused: ' . $model->getError());
        }

        $app->getMessageQueue(true);

        return (int) ($data['id'] ?: $model->getState('discount.id'));
    };

    $forGroup = $saveDiscount(['tag' => 'group', 'usergroups' => [$group]]);
    $payGroup = $method('payment', 'one group', ['usergroups' => [$group]]);
    $priced = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'is_virtual' => 0, 'quantity_min' => 1, 'quantity_step' => 1, 'weight' => 0]);
    $fx->price(itemId: $priced, combinationId: null, value: 10.0);
    $db->setQuery("UPDATE `{$p}alfa_items_prices` SET usergroup_id = {$group} WHERE item_id = {$priced}")->execute();

    $guarded = null;
    // The guard reads under locks inside the transaction of the delete it judges, and refuses to run outside one: here
    // the transaction holds its reads of the copies alone, as the sync plugin's does.
    $db->transactionStart();

    try {
        RuleScopeGuard::assertScopesSurvive(db: $db, axis: RuleScopeGuard::AXIS_USERGROUP, ids: [$group]);
    } catch (ScopeDeleteRefusedException $refused) {
        $guarded = [
            str_contains($refused->plain, 'ALFA SG discount group ' . $run),
            str_contains($refused->plain, 'ALFA SG payment one group ' . $run),
            array_column($refused->rules, 'id', 'kind'),
        ];
    } finally {
        $db->transactionRollback();
    }

    check('[SG7] ★ the guard refuses the group for the discount and the payment method it is the last group of', $guarded, [true, true, ['discount' => $forGroup, 'payment' => $payGroup]]);

    $asked = static function (int $groupId) use ($app, $db): array|string {
        try {
            $record = new Usergroup($db);
            $record->load($groupId);
            $event = new UserGroupBeforeDeleteEvent('onUserBeforeDeleteGroup', ['data' => $record->getProperties(), 'context' => 'com_users.group', 'subject' => $record]);
            $app->bootPlugin('alfasync', 'system')->onUserBeforeDeleteGroup($event);

            return ['refused' => \in_array(false, (array) $event->getArgument('result', []), true), 'error' => (string) $record->getError()];
        } catch (\Throwable $e) {
            return \get_class($e) . ': ' . $e->getMessage();
        }
    };
    $answer = $asked($group);
    check('[SG7] ★ the sync plugin answers Joomla\'s event with a refusal', \is_array($answer) ? $answer['refused'] : $answer, true);
    check('[SG7] ★ the error on the group names the discount and the method and counts the price row',
        \is_array($answer)
            ? [str_contains($answer['error'], 'ALFA SG discount group ' . $run), str_contains($answer['error'], 'ALFA SG payment one group ' . $run),
                str_contains($answer['error'], htmlspecialchars(Text::sprintf('COM_ALFA_USERGROUP_DELETE_HAS_PRICE_ROWS', 1, 1), ENT_QUOTES, 'UTF-8'))]
            : $answer,
        [true, true, true]);
    $freeAnswer = $asked($freeGroup);
    check('[SG7] a group nothing names is not refused', \is_array($freeAnswer) ? [$freeAnswer['refused'], $freeAnswer['error']] : $freeAnswer, [false, '']);

    // [SG8] and [SG9] a group and an account that do not exist: ids above every existing one.
    $goneGroup = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}usergroups`")->loadResult();
    $goneUser = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}users`")->loadResult();
    $orphaned = $saveDiscount(['tag' => 'orphaned', 'usergroups' => [$goneGroup], 'users' => [$goneUser]]);
    $shipUser = $method('shipment', 'one customer', ['users' => [$goneUser]]);
    $stillNamed = array_column(RuleScopeGuard::named(db: $db, axis: RuleScopeGuard::AXIS_USER, ids: [$goneUser]), 'id', 'kind');
    check('[SG8] ★ the discount and the shipping method that name a deleted account are named', $stillNamed, ['discount' => $orphaned, 'shipment' => $shipUser]);

    $model = $factory->createModel('Discount', 'Administrator', ['ignore_request' => true]);
    $model->setState('discount.id', $orphaned);
    $form = $model->getForm([], true);
    $offered = static function (string $field) use ($form): array {
        $picker = $form->getField($field);
        $options = (new \ReflectionMethod($picker, 'getOptions'))->invoke($picker);
        $texts = [];

        foreach ($options as $option) {
            $texts[(int) $option->value] = (string) $option->text;
        }

        // What a browser posts of a multiple select: the stored values that are among its options.
        return ['texts' => $texts, 'posted' => array_values(array_filter(array_map('intval', (array) $picker->value), static fn (int $id): bool => isset($texts[$id])))];
    };
    $groups = $offered('usergroups');
    $users = $offered('users');
    check('[SG9] ★ the form offers the deleted group, marked', [$form->getField('usergroups') instanceof ScopeusergroupsField, $groups['texts'][$goneGroup] ?? null], [true, Text::sprintf('COM_ALFA_SCOPE_ENTITY_DELETED', $goneGroup)]);
    check('[SG9] ★ and the deleted account, marked', $users['texts'][$goneUser] ?? null, Text::sprintf('COM_ALFA_SCOPE_ENTITY_DELETED', $goneUser));
    check('[SG9] ★ so a form saved unchanged posts both', [$groups['posted'], $users['posted']], [[$goneGroup], [$goneUser]]);

    $saveDiscount(['id' => $orphaned, 'tag' => 'orphaned', 'usergroups' => $groups['posted'], 'users' => $users['posted']]);
    check('[SG9] ★ saved with what the form posts, the two parts are stored as they were, never as every one',
        [$rowsOf('alfa_discount_usergroups', 'discount_id', $orphaned, 'usergroup_id'), $rowsOf('alfa_discount_users', 'discount_id', $orphaned, 'user_id')], [[$goneGroup], [$goneUser]]);
    $saveDiscount(['id' => $orphaned, 'tag' => 'orphaned', 'usergroups' => [], 'users' => $users['posted']]);
    check('[SG9] emptied on purpose, the groups are every group and the customers stay',
        [$rowsOf('alfa_discount_usergroups', 'discount_id', $orphaned, 'usergroup_id'), $rowsOf('alfa_discount_users', 'discount_id', $orphaned, 'user_id')], [[0], [$goneUser]]);

    // [SG10] a discount's users field drawn for the operator's account and the deleted one, beside an account of this
    // run's own that it must not offer.
    check('fixture: an account the field must not offer (made before the seal)', $otherUser > 0, true);
    $picker = $factory->createModel('Discount', 'Administrator', ['ignore_request' => true])->getForm([], false)
        ->getField('users', null, [$operatorId, $goneUser]);
    $counted = $db->getCount();
    (new \ReflectionMethod($picker, 'getOptions'))->invoke($picker);
    $counted = $db->getCount() - $counted;
    $drawn = (string) $picker->input;
    $element = $attributesOf($drawn, 'joomla-field-fancy-select');
    preg_match_all('~<option value="([^"]*)"([^>]*)>([^<]*)</option>~', $drawn, $listed, PREG_SET_ORDER);
    $offered = [];

    foreach ($listed as [, $value, $attributes, $text]) {
        $offered[$value] = [html_entity_decode($text, ENT_QUOTES, 'UTF-8'), str_contains($attributes, 'selected')];
    }

    check('[SG10] ★ a users scope field is Joomla\'s fancy select searching the accounts as typed through users.search, with the form\'s token, from two letters',
        [$picker instanceof ScopeusersField, $searchOf($element, '~^index\.php\?option=com_alfa&task=users\.search&format=json&[0-9a-f]{32}=1$~')],
        [true, $searchWant]);
    check('[SG10] ★ it offers All Users, the account the discount holds by name and the deleted one marked, both selected, and no other account',
        $offered,
        [
            0 => [Text::_('COM_ALFA_FORM_USER_ALL'), false],
            $operatorId => [AccountSearch::labels(userIds: [$operatorId])[$operatorId] ?? 'missing', true],
            $goneUser => [Text::sprintf('COM_ALFA_SCOPE_ENTITY_DELETED', $goneUser), true],
        ]);
    check('[SG10] the accounts it holds are named with one query, whatever the number of the site\'s accounts', $counted, 1);

    // [SG12] who may search: a user granted exactly the permissions given on com_alfa.
    $granted = static fn (array $permissions): User => new class ($permissions) extends User {
        /**
         * @param string[] $permissions The permissions granted.
         */
        public function __construct(private readonly array $permissions)
        {
            parent::__construct();
        }

        public function authorise($action, $assetname = null)
        {
            return $assetname === 'com_alfa' && \in_array($action, $this->permissions, true);
        }
    };
    $searchers = [];
    $everySection = [];

    foreach (AccountSearch::SECTIONS as $audience => $sections) {
        foreach ($sections as $section) {
            $searchers[$audience . ':' . $section] = [
                AccountSearch::permitted(audience: $audience, user: $granted(['alfa.' . $section . '.edit'])),
                AccountSearch::permitted(audience: $audience, user: $granted(['alfa.' . $section . '.create'])),
            ];
            $everySection[] = $section;
        }
    }

    check('[SG12] ★ who may edit or who may create in any one of the sections whose forms pick a kind of accounts may search that kind',
        $searchers, array_fill_keys(array_keys($searchers), [true, true]));
    $viewer = $granted([
        ...array_map(static fn (string $section): string => 'alfa.' . $section . '.view', $everySection),
        'alfa.orders.edit', 'alfa.users.edit', 'alfa.users.create',
    ]);
    check('[SG12] ★ nobody else: a visitor may not, nor a user who views those sections and edits others (orders, customers); one who edits discounts alone may not search the staff; a kind no form picks is searched by nobody',
        [
            AccountSearch::permitted(audience: AccountSearch::ALL, user: new User(0)),
            AccountSearch::permitted(audience: AccountSearch::STAFF, user: new User(0)),
            AccountSearch::permitted(audience: AccountSearch::ALL, user: $viewer),
            AccountSearch::permitted(audience: AccountSearch::STAFF, user: $viewer),
            AccountSearch::permitted(audience: AccountSearch::STAFF, user: $granted(['alfa.discounts.edit'])),
            AccountSearch::permitted(audience: 'customers', user: $granted(['alfa.discounts.edit', 'alfa.orderstatuses.edit'])),
        ],
        [false, false, false, false, false, false]);

    // [SG13] the staff, made before the seal: the search by the beginning of their usernames.
    $searched = static fn (string $audience): array => array_map('intval', array_column(AccountSearch::search(term: 'alfa-run-sg-staff-' . $run . '-', audience: $audience), 'value'));
    $staffFound = [$searched(AccountSearch::STAFF), $searched(AccountSearch::ALL)];

    $root = $db->setQuery("SELECT rules FROM `{$p}assets` WHERE id = 1")->loadResult();
    $rules = json_decode((string) $root, true) ?: [];
    $rules['core.login.admin'][$denyGroup] = 0;
    ProcessSeam::update('assets', ['rules' => (string) json_encode($rules, JSON_FORCE_OBJECT)], ['id' => 1]);
    Access::clearStatics();
    $denied = $searched(AccountSearch::STAFF);

    check('[SG13] ★ the staff search finds the account of a group that may log in to the administrator and the Super User, never the blocked one or the customer; every account search finds all five',
        $staffFound, [[$staffA, $staffD, $staffE], [$staffA, $staffB, $staffC, $staffD, $staffE]]);
    check('[SG13] ★ an account whose other group denies the administrator login is no longer found, as Joomla no longer lets it in',
        $denied, [$staffA, $staffE]);

    $recipients = $factory->createModel('Orderstatus', 'Administrator', ['ignore_request' => true])->getForm([], false)
        ->getField('admin_recipient_ids', null, [$staffA, $staffB, $goneUser]);
    $counted = $db->getCount();
    (new \ReflectionMethod($recipients, 'getOptions'))->invoke($recipients);
    $counted = $db->getCount() - $counted;
    $drawn = (string) $recipients->input;
    $element = $attributesOf($drawn, 'joomla-field-fancy-select');
    preg_match_all('~<option value="([^"]*)"([^>]*)>([^<]*)</option>~', $drawn, $listed, PREG_SET_ORDER);
    $offered = [];

    foreach ($listed as [, $value, $attributes, $text]) {
        $offered[$value] = [html_entity_decode($text, ENT_QUOTES, 'UTF-8'), str_contains($attributes, 'selected')];
    }

    $staffLabel = static fn (string $tag): string => $staffRows[$tag]['name'] . ' (' . $staffRows[$tag]['username'] . '), ' . $staffRows[$tag]['email'];
    check('[SG13] ★ the order status\'s administrator recipients field is Joomla\'s fancy select searching the staff as typed (users.search, audience staff), with the form\'s token, from two letters',
        [
            $recipients instanceof StaffusersField,
            $searchOf($element, '~^index\.php\?option=com_alfa&task=users\.search&audience=staff&format=json&[0-9a-f]{32}=1$~'),
            $element['placeholder'] ?? null,
        ],
        [true, $searchWant, Text::sprintf('COM_ALFA_STAFF_USERS_SEARCH', AccountSearch::MIN_TERM)]);
    check('[SG13] ★ it offers the recipients it holds by name and e-mail, the blocked one and the deleted one marked, all selected, and no other account',
        $offered,
        [
            $staffA => [$staffLabel('a'), true],
            $staffB => [Text::sprintf('COM_ALFA_STAFF_USERS_BLOCKED', $staffLabel('b')), true],
            $goneUser => [Text::sprintf('COM_ALFA_SCOPE_ENTITY_DELETED', $goneUser), true],
        ]);
    check('[SG13] the recipients it holds are named with one query', $counted, 1);

    // [SG14] SG13's accounts as recipients: a (staff), b (blocked), c (a customer's group), d (staff by its group, denied
    // by its other one since SG13), e (a Super User), and the deleted one.
    $held = $factory->createModel('Orderstatus', 'Administrator', ['ignore_request' => true])->getForm([], false)
        ->getField('admin_recipient_ids', null, [$staffA, $staffC, $staffD, $staffB, $goneUser]);
    $counted = $db->getCount();
    $heldOptions = (new \ReflectionMethod($held, 'getOptions'))->invoke($held);
    $counted = $db->getCount() - $counted;
    check('[SG14] ★ the recipients field marks the ones that can no longer log in to the administrator, by their groups or since another group denies it, beside the blocked and the deleted one; named with one query',
        [array_column(array_map(static fn (object $option): array => [(int) $option->value, (string) $option->text], $heldOptions), 1, 0), $counted],
        [[
            $staffA => $staffLabel('a'),
            $staffC => Text::sprintf('COM_ALFA_STAFF_USERS_NO_ADMIN', $staffLabel('c')),
            $staffD => Text::sprintf('COM_ALFA_STAFF_USERS_NO_ADMIN', $staffLabel('d')),
            $staffB => Text::sprintf('COM_ALFA_STAFF_USERS_BLOCKED', $staffLabel('b')),
            $goneUser => Text::sprintf('COM_ALFA_SCOPE_ENTITY_DELETED', $goneUser),
        ], 1]);

    $address = static fn (string $tag): string => $staffRows[$tag]['email'];
    $recipientsOf = static function (int $status, array $users) use ($db, $p): void {
        foreach ($users as $user) {
            $db->setQuery("INSERT INTO `{$p}alfa_orderstatus_recipients` (id_orderstatus, id_user) VALUES ({$status}, " . (int) $user . ')')->execute();
        }
    };
    $statusBase = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}alfa_orders_statuses`")->loadResult();
    $recipientsOf($statusBase, [$staffA, $staffB, $staffC, $staffD, $staffE, $goneUser]);
    $recipientsOf($statusBase + 1, [$staffB, $staffC]);
    $resolved = EmailService::adminRecipients(statusId: $statusBase);
    sort($resolved['send']);
    ksort($resolved['skip']);
    $wanted = ['send' => [$address('a'), $address('e')], 'skip' => [$address('c') => $staffLabel('c'), $address('d') => $staffLabel('d')]];
    sort($wanted['send']);
    ksort($wanted['skip']);
    check('[SG14] ★ the status e-mail goes to its staff recipients alone; the ones that can no longer log in to the administrator are named among those it is not sent to; a blocked or a deleted one is neither',
        $resolved, $wanted);
    $tellsStaff = static fn (int $status): int => (int) $db->setQuery(
        'SELECT ' . EmailService::staffRecipientsSql(statusColumn: 't.id') . ' FROM (SELECT ' . $status . ' AS id) AS t',
    )->loadResult();
    check('[SG14] the one definition of "the status tells staff" counts the staff alone: a status whose recipients are all blocked or without administrator access owes no e-mail',
        [$tellsStaff($statusBase), $tellsStaff($statusBase + 1)], [1, 0]);

    // The e-mail itself: an order of the run's own (in the shop's default currency), the run's status, its recipients a
    // and c, mail off.
    $orderId = (int) $fx->order(lines: [['item_id' => $priced, 'combination_id' => null, 'quantity' => 1]])['order_id'];
    check('fixture: an order to e-mail about and a status to e-mail for', [$orderId > 0, $ownStatus > 0], [true, true]);
    $recipientsOf($ownStatus, [$staffA, $staffC]);
    $sending = static function (array $settled) use ($orderId, $ownStatus): array {
        $reported = [];
        EmailService::deliverForStatus(
            orderId: $orderId,
            statusId: $ownStatus,
            attempt: static fn (string $unit): bool => !\in_array($unit, $settled, true),
            outcome: static function (string $unit, string $outcome, string $error) use (&$reported): void {
                $reported[] = [$unit, $outcome, $outcome === EmailService::OUTCOME_SKIPPED ? $error : ''];
            },
            customer: false,
        );

        return $reported;
    };
    $skipUnit = EmailService::UNIT_SKIPPED . 'admin:' . $address('c');
    check('[SG14] ★ sending, the e-mail first names the recipient without administrator access as not sent to, then attempts the staff one alone (mail is off: nothing is sent)',
        $sending([]), [[$skipUnit, EmailService::OUTCOME_SKIPPED, $staffLabel('c')], ['admin:' . $address('a'), EmailService::OUTCOME_MAIL_OFF, '']]);
    check('[SG14] once: a run that finds it settled (a retry, a resend) does not name it again',
        $sending([$skipUnit]), [['admin:' . $address('a'), EmailService::OUTCOME_MAIL_OFF, '']]);

    // The order's history line the e-mail's run writes for it, then settles the unit; never one of those sent.
    $lastEntry = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_order_activity_log`")->loadResult();
    (new \ReflectionMethod(OrderStatusEmail::class, 'recordSkipped'))->invoke(null, $orderId, 0, ['key' => 'COM_ALFA_ORDER_TASK_STATUS_EMAIL', 'args' => [['status' => $ownStatus]]], $staffLabel('c'));
    $entries = $db->setQuery(
        "SELECT * FROM `{$p}alfa_order_activity_log` WHERE id > {$lastEntry} AND id_order = {$orderId} AND event = 'order.email_skipped'",
    )->loadObjectList() ?: [];
    $line = isset($entries[0]) ? OrderHistoryHelper::line(entry: $entries[0], order: (object) ['id' => $orderId]) : '';
    $context = isset($entries[0]) ? (json_decode((string) $entries[0]->context, true) ?: []) : [];
    $runSource = (string) strstr(SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Order/Task/OrderStatusEmail.php'), 'protected function work(TaskRun $run): void');
    $settles = [
        strpos($runSource, 'if ($outcome === EmailService::OUTCOME_SKIPPED) {'),
        strpos($runSource, 'self::recordSkipped('),
        strpos($runSource, '$run->unit(unit: $unit, outcome: TaskRun::DONE);'),
    ];
    check('[SG14] ★ the order\'s history says it in one line naming the recipient; the run writes it, then settles the unit, and lists it never among those sent',
        [
            \count($entries),
            $context['text']['key'] ?? null,
            str_contains($line, $staffLabel('c')),
            str_contains((string) ($entries[0]->summary ?? ''), $staffLabel('c') . ': the account can no longer log in to the administrator'),
            !\in_array(false, $settles, true) && $settles[0] < $settles[1] && $settles[1] < $settles[2],
            array_column((new \ReflectionMethod(OrderStatusEmail::class, 'sentUnits'))->invoke(null, [
                ['unit' => $skipUnit, 'outcome' => 'done', 'at' => '2026-11-30 10:00:00'],
                ['unit' => 'admin:' . $address('a'), 'outcome' => 'done', 'at' => '2026-11-30 10:00:01'],
            ]), 'unit'),
        ],
        [1, 'COM_ALFA_ORDER_TASK_EMAIL_SKIPPED', true, true, true, ['admin:' . $address('a')]]);

    // [SG5] the last place of a shipping method: last, since it awaits IsolatedRun (the header).
    $where = $place('last');
    $shipPlace = $method('shipment', 'one place', ['places' => [$where]]);
    $placed = $delete('Place', [$where]);
    check('[SG5] ★ the last place of a shipping method is not deleted, and the refusal names the method',
        [$placed['done'], $placed['scope'], str_contains($placed['refusal'], 'ALFA SG shipment one place ' . $run), $rowsOf('alfa_shipment_places', 'shipment_id', $shipPlace, 'place_id')], [false, true, true, [$where]]);
} catch (\Throwable $e) {
    check('the fixtures and the readings', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(), 'readings');
} finally {
    $app->getMessageQueue(true);
    $app->loadIdentity(new User(0));

    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $reached = $e->getMessage();
    }

    Access::clearStatics();
}

// [SG11] every account picker of the forms, the sections each kind's search answers, and no field listing the accounts.
$pickers = [];
$pickerSections = [AccountSearch::ALL => [], AccountSearch::STAFF => []];
$listing = [];

foreach (glob(JPATH_ADMINISTRATOR . '/components/com_alfa/forms/*.xml') ?: [] as $file) {
    $form = basename($file, '.xml');
    $xml = simplexml_load_string(SourceFile::read($file));

    if ($xml === false) {
        $pickers[$form] = 'unreadable';

        continue;
    }

    foreach ($xml->xpath('//field[@type="scopeusers" or @type="staffusers"]') ?: [] as $field) {
        $audience = (string) $field['type'] === 'staffusers' ? AccountSearch::STAFF : AccountSearch::ALL;
        $pickers[$form . ':' . $field['name']] = [$audience, isset($field['query']), (string) $field['layout']];
        $pickerSections[$audience][AlfaHelper::permissionSection($form)] = true;
    }

    foreach ($xml->xpath('//field[@query]') ?: [] as $field) {
        if (stripos((string) $field['query'], '#__users') !== false) {
            $listing[] = $form . ':' . $field['name'];
        }
    }
}

ksort($pickers);
$answered = [];

foreach ($pickerSections as $audience => $sections) {
    $sections = array_keys($sections);
    $searchedSections = AccountSearch::SECTIONS[$audience];
    sort($sections);
    sort($searchedSections);
    $answered[$audience] = $sections === $searchedSections;
}

check('[SG11] ★ every account picker of the forms is the search, with no query and no layout of its own: the users scope fields every account, the recipients the staff',
    $pickers,
    [
        ...array_fill_keys(['cartrule:allowedUsers', 'category:allowedUsers', 'discount:users', 'formfield:users', 'item:allowedUsers'], [AccountSearch::ALL, false, '']),
        'orderstatus:admin_recipient_ids' => [AccountSearch::STAFF, false, ''],
        ...array_fill_keys(['payment:users', 'shipment:users', 'tax:users'], [AccountSearch::ALL, false, '']),
    ]);
check('[SG11] each kind\'s search answers the sections of its forms, and only them', $answered, [AccountSearch::ALL => true, AccountSearch::STAFF => true]);
check('[SG11] ★ no field of the forms lists the accounts by a query', $listing, []);

// [SG12] the endpoint, and the permissions it asks.
$searchSource = (string) strstr(SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Controller/UsersController.php'), 'public function search(): void');
$asked = [
    strpos($searchSource, "\$this->requireToken('get');"),
    strpos($searchSource, 'AccountSearch::permitted(audience: $audience, user: $app->getIdentity())'),
    strpos($searchSource, 'AccountSearch::search('),
];
check('[SG12] ★ the endpoint (users.search) asks the form\'s token, then the permission, before it answers',
    [!\in_array(false, $asked, true), $asked[0] < $asked[1], $asked[1] < $asked[2]], [true, true, true]);
$actions = [];

foreach (simplexml_load_string(SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/access.xml'))->xpath('//action') ?: [] as $action) {
    $actions[(string) $action['name']] = true;
}

$declared = [];

foreach (AccountSearch::SECTIONS as $sections) {
    foreach ($sections as $section) {
        $declared[$section] = [isset($actions['alfa.' . $section . '.create']), isset($actions['alfa.' . $section . '.edit'])];
    }
}

check('[SG12] each of those sections declares its create and edit permissions (access.xml)', $declared, array_fill_keys(array_keys($declared), [true, true]));

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
check('[T1] no row of the shop\'s changed and nothing was written outside this process\'s copies', $reached, '');

echo "\nscope guard: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
