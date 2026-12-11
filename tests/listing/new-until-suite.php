<?php

/**
 * A PRODUCT STAYS NEW FOR ITS OWN TIME: A DATE OF ITS OWN, ELSE THE SHOP'S DAYS, READ FROM ITS ROW.
 *
 * As the shop (its New choice empty), a product counts as new from its date (made or published, the shop's Counted
 * from) until its own New until (new_until), else for the shop's days; its categories give it no days. NewProducts says
 * it for the New label, the New arrivals filter, the discount rules that leave new products out and the price index's
 * periods, from the product's row alone.
 *
 * Every database arm runs on disposable fixtures of this run's own: categories with their names, products through the
 * real product model, the categories' saves through the real category model, all in this process's own copies of
 * every table they write (harness ProcessSeam); the shop's days are set on the component's params in this process and
 * put back. The work is sealed: a statement that would write or lock a table of the shop's is refused before it runs,
 * so no shop table is written, not even for a moment.
 *
 *   [NU1] the install SQL, the 2.3.0 update and the installer's NEW_COLUMNS state the product's new_until alike
 *         (after new_label), and the database has it; the days per category (the category's new_days, the product's
 *         category_new_days) are stated in none of the three, the update drops them (LEFTOVER_COLUMNS, decision 3
 *         of 11 Dec) and the database has neither.
 *   [NU2] the rules on their own: an own date wins over the shop's days, 0 days is not new, an own date counts for a
 *         product with no date, Yes and No stand before all of it, a row's columns read the same, by the shop's days
 *         alone (a category's days a row may still carry count for nothing).
 *   [NU3] ★ a category gives its products no days: its form offers none, and a product at the top, one level down,
 *         two levels down or in two categories is new as the shop's days and its date make it.
 *   [NU4] ★ New until is stored in UTC, empty as NULL; the item form offers New until beside the New choice and says
 *         under it what an empty date gives: the shop's days, or not new while the shop sets none.
 *   [NU5] ★ the New arrivals filter and the New label agree on each product: new by the shop's days, not new past
 *         them, an own date past or still to come, Yes and No; the filter asks no query of its own.
 *   [NU6] ★ a category's save, through the category model, moves no product's New: a move to the top and a save that
 *         posts days both save, and its products stay as the shop's days make them.
 *   [NU7] ★ the discount rules: one that leaves new products out by the shop's days leaves out the products the shop
 *         counts new; one with days of its own uses them over the shop's, and a product's own date still stands.
 *   [NU8] ★ the price index: a product's period ends at its own date, else at its date plus the shop's days, the
 *         rule's own days apart, whatever its categories; a save of Counted from or of the shop's days owes the
 *         products on the shop's days (and the rules' own), never one with a date of its own.
 *   [NU9] ★ the REST API: the item reads new_until (UTC, null for none) and a write of null empties it; a date with Z is
 *         that moment; a category renders no days.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables); no row of the shop's changed, and the work reached no
 *         table this process holds no copy of (ProcessSeam::untouched()).
 *
 * Fixtures: categories and products of this run's own, named with the run's suffix. The operator is the first active
 * Super User.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/listing/new-until-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', dirname(__DIR__, 5));
\defined('JDEBUG') or \define('JDEBUG', false);

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceMap;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemLabels;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Site\Service\Catalog\Label;
use Alfa\Component\Alfa\Site\Service\Catalog\Labels;
use Alfa\Component\Alfa\Site\Service\Catalog\NewProducts;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\Monitor\DebugMonitor;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldRules.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$english = Language::getInstance('en-GB');
Factory::$language = $english;
$app->loadLanguage($english);
$english->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;
$skip = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n";
};

echo "A product stays new for its own time\n", str_repeat('=', 70), "\n";

/**
 * The entries of a map named, in the order named, an absent one as null: what an arm reads and what it wants are built
 * in the same order, so they compare on their values (the arms compare with ===, which weighs a map's order).
 */
$pick = static fn (array $from, array $keys): array => array_combine($keys, array_map(static fn (string $key): mixed => $from[$key] ?? null, $keys));

/** Every table's row count, on the second connection (BackgroundTables). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$before = $census();

// [NU1] The product's own date, as the three places state it and as the database has it; the days per category, in none.
echo "\nthe columns\n";
$admin = JPATH_ADMINISTRATOR . '/components/com_alfa';
$stated = ['error' => null];

try {
    $install = (string) file_get_contents($admin . '/sql/install.mysql.utf8.sql');
    $update = (string) file_get_contents($admin . '/sql/updates/mysql/2.3.0.sql');

    if (!class_exists('com_alfaInstallerScript', false)) {
        require_once $admin . '/script.php';
    }

    $newColumns = (new \ReflectionClassConstant('com_alfaInstallerScript', 'NEW_COLUMNS'))->getValue();
    $stated = [];

    $leftover = (new \ReflectionClassConstant('com_alfaInstallerScript', 'LEFTOVER_COLUMNS'))->getValue();

    foreach ([['#__alfa_items', 'category_new_days'], ['#__alfa_categories', 'new_days']] as [$table, $column]) {
        preg_match('/CREATE TABLE IF NOT EXISTS `' . preg_quote($table, '/') . '` \((.*?)\n\) ENGINE/s', $install, $create);
        $stated['gone ' . $column] = [
            'install' => str_contains($create[1] ?? '', '  `' . $column . '` '),
            'update' => str_contains($update, 'ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` '),
            'new columns' => isset($newColumns[$table][$column]),
            'dropped' => \in_array($column, $leftover[$table] ?? [], true),
            'database' => (int) $db->setQuery(
                'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '
                . $db->quote(str_replace('#__', $p, $table)) . ' AND COLUMN_NAME = ' . $db->quote($column),
            )->loadResult() === 1,
        ];
    }

    foreach ([['#__alfa_items', 'new_until', 'new_label']] as [$table, $column, $follows]) {
        [$definition, $after] = $newColumns[$table][$column] ?? ['', ''];
        preg_match('/CREATE TABLE IF NOT EXISTS `' . preg_quote($table, '/') . '` \((.*?)\n\) ENGINE/s', $install, $create);
        $previous = preg_match('/\n  `' . preg_quote($follows, '/') . '` [^\n]*\n  `' . preg_quote($column, '/') . '` /', $create[1] ?? '') === 1;
        $stated[$column] = [
            'after' => $after === $follows,
            'install' => $definition !== '' && str_contains($create[1] ?? '', '  `' . $column . '` ' . $definition . ',') && $previous,
            'update' => $definition !== '' && str_contains($update, 'ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition . ' AFTER `' . $follows . '` /** CAN FAIL **/;'),
            'once' => substr_count($update, 'ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ') === 1,
            'database' => (int) $db->setQuery(
                'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '
                . $db->quote(str_replace('#__', $p, $table)) . ' AND COLUMN_NAME = ' . $db->quote($column),
            )->loadResult() === 1,
        ];
    }
} catch (\Throwable $e) {
    $stated = ['error' => \get_class($e) . ': ' . $e->getMessage()];
}

$same = ['after' => true, 'install' => true, 'update' => true, 'once' => true, 'database' => true];
$gone = ['install' => false, 'update' => false, 'new columns' => false, 'dropped' => true, 'database' => false];
$check('[NU1] the install SQL, the 2.3.0 update and NEW_COLUMNS state the product\'s own date alike, and the database has it; the days per category are in none of them, the update drops them and the database has neither', $stated, ['gone category_new_days' => $gone, 'gone new_days' => $gone, 'new_until' => $same]);

// [NU2] The rules on their own, at a fixed clock: a product made on 5 December, the clock on 15 December.
echo "\nthe rules\n";
$clock = '2026-12-15 12:00:00';
$made = '2026-12-05 12:00:00';
$created = NewProducts::FROM_CREATED;
$check('[NU2] the shop\'s 7 days are over, its 30 are not; an own date still to come keeps it new, a past one ends it, whatever the days',
    [
        NewProducts::isNew($made, null, 7, $clock, $created),
        NewProducts::isNew($made, null, 30, $clock, $created),
        NewProducts::isNew($made, null, 7, $clock, $created, null, '2026-12-20 00:00:00'),
        NewProducts::isNew($made, null, 30, $clock, $created, null, '2026-12-10 00:00:00'),
    ],
    [false, true, true, false]);
$check('[NU2] it stops being new at its own date, else at its date plus the shop\'s days',
    [
        NewProducts::until($made, null, 7, $created, null, '2027-03-01 08:00:00'),
        NewProducts::until($made, null, 7, $created),
        NewProducts::until($made, null, 30, $created),
    ],
    ['2027-03-01 08:00:00', '2026-12-12 12:00:00', '2027-01-04 12:00:00']);
$check('[NU2] the shop\'s 0 days: not new; an own date counts for a product with no date',
    [NewProducts::isNew($made, null, 0, $clock, $created), NewProducts::isNew(null, null, 30, $clock, $created, null, '2026-12-20 00:00:00'), NewProducts::isNew(null, null, 30, $clock, $created)],
    [false, true, false]);
$check('[NU2] Yes and No stand before an own date and the shop\'s days',
    [NewProducts::isNew($made, null, 30, $clock, $created, ItemLabels::NEW_NEVER, '2027-01-01 00:00:00'), NewProducts::isNew('2020-01-01 00:00:00', null, 0, $clock, $created, ItemLabels::NEW_ALWAYS, '2020-02-01 00:00:00'), NewProducts::until($made, null, 30, $created, 1, '2027-01-01 00:00:00')],
    [false, true, null]);
$check('[NU2] a product whose date has not come is not new yet, even with an own date', NewProducts::isNew('2026-12-20 00:00:00', null, 30, $clock, $created, null, '2027-01-01 00:00:00'), false);

// A row read on the shop's 7 days, set on the component's params for these reads alone and put back: a category's
// days the row carries (category_new_days, as a database not yet updated still holds) count for nothing.
$rowParams = ComponentHelper::getParams('com_alfa');
$rowKept = [$rowParams->get(NewProducts::PARAM_DAYS), $rowParams->get(NewProducts::PARAM_FROM)];
$rowParams->set(NewProducts::PARAM_DAYS, 7);
$rowParams->set(NewProducts::PARAM_FROM, NewProducts::FROM_CREATED);

try {
    $rows = [
        NewProducts::isItemNew((object) ['created' => $made, 'publish_up' => null, 'new_label' => null, 'new_until' => null, 'category_new_days' => '30'], $clock),
        NewProducts::isItemNew((object) ['created' => '2026-12-13 12:00:00', 'publish_up' => null, 'new_label' => null, 'new_until' => null, 'category_new_days' => '0'], $clock),
        NewProducts::isItemNew((object) ['created' => $made, 'publish_up' => null, 'new_label' => null, 'new_until' => '0000-00-00 00:00:00'], $clock),
        NewProducts::isItemNew((object) ['created' => $made, 'publish_up' => null, 'new_label' => null, 'new_until' => '2026-12-16 00:00:00'], $clock),
    ];
} finally {
    $rowParams->set(NewProducts::PARAM_DAYS, $rowKept[0]);
    $rowParams->set(NewProducts::PARAM_FROM, $rowKept[1]);
}

$check('[NU2] a row reads the same from its columns, by the shop\'s days alone (a category\'s 30 or 0 days on it count for nothing), a zero date as none',
    $rows, [false, true, false, true]);

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$tags = $db->setQuery("SELECT lang_code FROM `{$p}languages` WHERE published = 1")->loadColumn() ?: [MultilingualHelper::getDefaultLanguageTag()];
$run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
$now = ActiveDateCondition::now();
$shift = static fn (int $seconds): string => gmdate('Y-m-d H:i:s', strtotime($now . ' UTC') + $seconds);
$day = 86400;

/** Names and aliases in every published language, as a form posts them. */
$named = static function (string $base, string $alias) use ($tags): array {
    $data = [];

    foreach ($tags as $tag) {
        $key = MultilingualHelper::normaliseTag(tag: (string) $tag);
        $data['name_' . $key] = $base;
        $data['alias_' . $key] = $alias . '-' . $key;
    }

    return $data;
};

$result = ['error' => 'not run'];
// Every table the categories' and the products' saves write, this process's copies from here (HeldCatalogue), and the
// discount tables the run's two rules are written in (HeldRules); the categories' name tables, read before their
// copies are made. The work is sealed. First: the copies give the component its settings anew from the copy of the
// extensions (ProcessSeam), so the Options the run sets in memory are set on that record, after it (build 88: set
// before, they were lost, and NU4 and NU5 read the shop's days).
$categoryNames = ProcessSeam::languageTables($db, 'alfa_categories');
HeldCatalogue::engage($db);
HeldRules::engage($db, 'discount');
ProcessSeam::seal();

$params = ComponentHelper::getParams('com_alfa');
$kept = ['days' => $params->get(NewProducts::PARAM_DAYS), 'from' => $params->get(NewProducts::PARAM_FROM), 'offset' => $app->get('offset')];
$restore = static function () use ($params, $kept, $app): void {
    $params->set(NewProducts::PARAM_DAYS, $kept['days']);
    $params->set(NewProducts::PARAM_FROM, $kept['from']);
    $app->set('offset', $kept['offset']);
    Labels::forget();
};
$params->set(NewProducts::PARAM_DAYS, 30);
$params->set(NewProducts::PARAM_FROM, NewProducts::FROM_CREATED);
// The dates the form posts are read in the operator's time zone, else the site's, here UTC: what is stored is read
// back in that zone.
$app->set('offset', 'UTC');
$zone = (string) $app->getIdentity()->getParam('timezone', $app->get('offset'));
Labels::forget();


// The run's own Super User (OwnShop), after the seal, in this process's copies.
$runSuperUser = OwnShop::superUser($db, 'new-until');
$operatorId = $runSuperUser;

if ($operatorId <= 0) {
    echo "\nThe site needs an active Super User to act as; it has none.\n";
    echo "\nnew until: {$pass} passed, " . ($fail + 1) . " failed, {$skip} skipped\n";
    exit(1);
}

$app->loadIdentity(new User($operatorId));

try {
    // The run's categories, with their names: Phones with Apple inside it and Cases inside Apple; Clothes, Plain and
    // Parts at the top. None gives its products days.
    $nameIn = static function (int $id, string $name, string $alias) use ($categoryNames): void {
        foreach (array_keys($categoryNames) as $table) {
            ProcessSeam::link($table, ['id_category' => $id, 'name' => $name, 'alias' => $alias . '-' . substr($table, -5)]);
        }
    };
    $category = static function (string $label, int $parent) use ($now, $nameIn, $run): int {
        $id = ProcessSeam::insert('alfa_categories', ['parent_id' => $parent, 'state' => 1, 'modified' => $now, 'meta_data' => '{}', 'layouts' => '{}', 'list_options' => '{}']);
        $nameIn($id, 'NU ' . $label . ' ' . $run, 'nu-' . strtolower($label) . '-' . $run);

        return $id;
    };
    $cPhones = $category('Phones', 0);
    $cApple = $category('Apple', $cPhones);
    $cCases = $category('Cases', $cApple);
    $cClothes = $category('Clothes', 0);
    $cPlain = $category('Plain', 0);
    $cParts = $category('Parts', 0);
    $mine = [$cPhones, $cApple, $cCases, $cClothes, $cPlain, $cParts];
    $categoryModel = static fn () => $factory->createModel('Category', 'Administrator', ['ignore_request' => true]);
    // The category form, as the category screen and a REST write build it: its state field, and none for days.
    $categoryForm = $categoryModel()->getForm([], false);
    $categoryFields = $categoryForm ? ['state' => $categoryForm->getField('state') !== false, 'new_days' => $categoryForm->getField('new_days') !== false] : null;

    $itemModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $itemController = $factory->createController('Item', 'Administrator', [], $app, $app->getInput());
    $hook = new \ReflectionMethod($itemController, 'preSaveHook');
    $saveItem = static function (array $data) use ($app, $itemModel, $itemController, $hook): int {
        $app->getInput()->post->set('jform', $data);
        $form = $itemModel->getForm($data, false);
        $valid = $form ? $itemModel->validate($form, $data) : false;

        if ($valid === false) {
            throw new \RuntimeException('item validate refused: ' . implode(' ', array_map('strval', $itemModel->getErrors())));
        }

        $valid = $hook->invoke($itemController, $itemModel, $valid);

        if (!$itemModel->save($valid)) {
            throw new \RuntimeException('item save refused: ' . $itemModel->getError());
        }

        return (int) $itemModel->getState('item.id');
    };
    $productData = static function (string $tag, array $categories, array $more = []) use ($named, $run): array {
        return $more + [
            'id' => 0, 'state' => 1, 'sku' => 'NU-' . strtoupper($run) . '-' . strtoupper($tag),
            'id_category_default' => $categories[0], 'categories' => $categories, 'manufacturers' => [],
            'new_label' => '', 'new_until' => '', 'new_label_corner' => '', 'own_labels' => [],
            'prices' => [[
                'id' => 0, 'value' => '100.00000000', 'override_value' => '', 'override_type' => 'start', 'price_status' => '1',
                'country_id' => 0, 'usergroup_id' => 0, 'user_id' => 0, 'currency_id' => 0, 'quantity_start' => '', 'quantity_end' => '',
                'publish_up' => '', 'publish_down' => '',
            ]],
        ] + $named('NU disposable ' . $tag . ' ' . $run, 'nu-disposable-' . $tag . '-' . $run);
    };
    $product = static fn (string $tag, array $categories, array $more = []): int => $saveItem($productData($tag, $categories, $more));
    $madeAgo = static function (int $id, int $days) use ($shift, $day): void {
        ProcessSeam::update('alfa_items', ['created' => $shift(-$days * $day), 'publish_up' => null], ['id' => $id]);
    };

    // Every product's date is set to the run's clock or before it (a save stamps the moment it runs, a second or more
    // after the clock read above). The products, on the shop's 30 days: in Apple (one level under Phones), made sixty
    // days ago; in Plain, forty days ago and today; in Apple and Clothes, sixty days ago; in Cases (two levels under
    // Phones), in Parts and in Clothes, today; an own date gone, on a product made today; an own date ten days on, on
    // one made two hundred days ago; Yes on one two hundred days old; No with an own date to come.
    $pApple = $product('apple', [$cApple]);
    $madeAgo($pApple, 60);
    $pPlainOld = $product('plain-old', [$cPlain]);
    $madeAgo($pPlainOld, 40);
    $pPlainNew = $product('plain-new', [$cPlain]);
    $madeAgo($pPlainNew, 0);
    $pBoth = $product('both', [$cApple, $cClothes]);
    $madeAgo($pBoth, 60);
    $pCases = $product('cases', [$cCases]);
    $madeAgo($pCases, 0);
    $pParts = $product('parts', [$cParts]);
    $madeAgo($pParts, 0);
    $ownGone = $shift(-$day);
    $pOwnGone = $product('own-gone', [$cPlain], ['new_until' => $ownGone]);
    $madeAgo($pOwnGone, 0);
    $ownSoon = gmdate('Y-m-d H:i:00', strtotime($now . ' UTC') + 10 * $day);
    $pOwnSoon = $product('own-soon', [$cPlain], ['new_until' => $ownSoon]);
    $madeAgo($pOwnSoon, 200);
    $pAlways = $product('always', [$cPlain], ['new_label' => '1']);
    $madeAgo($pAlways, 200);
    $pNever = $product('never', [$cPlain], ['new_label' => '0', 'new_until' => $ownSoon]);
    $madeAgo($pNever, 0);
    $pClothes = $product('clothes', [$cClothes]);
    $madeAgo($pClothes, 0);
    $ownSoonStored = (string) $db->setQuery("SELECT new_until FROM `{$p}alfa_items` WHERE id = {$pOwnSoon}")->loadResult();
    $products = ['apple' => $pApple, 'plain-old' => $pPlainOld, 'plain-new' => $pPlainNew, 'both' => $pBoth, 'cases' => $pCases, 'parts' => $pParts,
        'own-gone' => $pOwnGone, 'own-soon' => $pOwnSoon, 'always' => $pAlways, 'never' => $pNever, 'clothes' => $pClothes];
    echo 'fixture ids: categories=' . implode(',', $mine) . ' items=' . implode(',', $products) . " (in this process's copies)\n";
    $list = implode(',', $products);

    // [NU4] What each save wrote.
    // Read as objects: loadAssocList() with a column gives the whole row in place of a NULL value.
    $column = static function (string $name) use ($db, $p, $list, $products): array {
        $byId = $db->setQuery("SELECT id, `{$name}` FROM `{$p}alfa_items` WHERE id IN ({$list})")->loadObjectList('id');
        $out = [];

        foreach ($products as $tag => $id) {
            $value = isset($byId[$id]) ? $byId[$id]->{$name} : null;
            $out[$tag] = $value === null ? null : (string) $value;
        }

        return $out;
    };
    $written = ['until' => $column(NewProducts::UNTIL_COLUMN)];

    // A REST-shaped write of null for New until: the stored date is emptied.
    $wire = ['new_until' => null];
    $pRest = $product('rest', [$cPlain], ['new_until' => $ownSoon]);
    $restBefore = $db->setQuery("SELECT new_until FROM `{$p}alfa_items` WHERE id = {$pRest}")->loadResult();
    $saveItem(['id' => $pRest] + ItemLabels::fromWire(data: $wire + $productData('rest', [$cPlain]), body: $wire));
    $restAfter = $db->setQuery("SELECT new_until FROM `{$p}alfa_items` WHERE id = {$pRest}")->loadResult();

    // The item form: the field and the line under it, for a product in Apple, one in Plain and one not saved yet, on
    // the shop's 30 days; and for the one in Apple while the shop sets no days.
    $formOf = static function (int $id) use ($factory): array {
        $model = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
        $model->setState('item.id', $id);
        $form = $model->getForm([], false);

        return [
            (string) $form->getFieldAttribute('new_until', 'type'),
            (string) $form->getFieldAttribute('new_until', 'showon'),
            (string) $form->getFieldAttribute('new_until', 'filter'),
            html_entity_decode(strip_tags((string) preg_replace('/^.*<span class="d-block[^"]*">/s', '', (string) $form->getFieldAttribute('new_until', 'description'))), ENT_QUOTES, 'UTF-8'),
        ];
    };
    $forms = ['apple' => $formOf($pApple), 'plain' => $formOf($pPlainOld), 'unsaved' => $formOf(0)];
    $params->set(NewProducts::PARAM_DAYS, 0);

    try {
        $forms['no days'] = $formOf($pApple);
    } finally {
        $params->set(NewProducts::PARAM_DAYS, 30);
    }

    $fieldsetOrder = array_values(array_map(
        static fn (object $field): string => (string) $field->fieldname,
        $factory->createModel('Item', 'Administrator', ['ignore_request' => true])->getForm([], false)->getFieldset('labels'),
    ));

    // [NU5] The New label and the New arrivals filter, now.
    $asItem = static function (int $id) use ($db, $p): object {
        $row = $db->setQuery("SELECT * FROM `{$p}alfa_items` WHERE id = {$id}")->loadObject();
        $row->surfaces = new SurfaceMap([]);
        $row->price = null;

        return $row;
    };
    Labels::forget();
    $labelled = [];

    foreach ($products as $tag => $id) {
        $labelled[$tag] = \in_array(Labels::KEY_NEW, array_map(static fn (Label $label): string => $label->key, Labels::of($asItem($id), true, $now)), true);
    }

    $listed = static function (array $state) use ($factory, $products): object {
        $model = $factory->createModel('Items', 'Site', ['ignore_request' => true]);
        $model->setState('filter.id', array_values($products));
        $model->setState('plugin.layouts', false);
        $model->setState('list.media', false);
        $model->setState('list.price', false);
        $model->setState('list.limit', 0);
        $model->setState('list.start', 0);

        foreach ($state as $key => $value) {
            $model->setState($key, $value);
        }

        return $model;
    };
    $ids = static fn (array $items): array => array_values(array_map(static fn (object $item): int => (int) $item->id, $items));
    $filtered = ['error' => null];

    try {
        $counted = static function (array $state) use ($db, $listed, $ids): array {
            $monitor = new DebugMonitor();
            $read = ProcessSeam::monitored($db, $monitor, static fn (): array => $ids($listed($state)->getItems() ?: []));

            return [$read, \count($monitor->getLogs()), \count(array_filter($monitor->getLogs(), static fn (string $sql): bool => str_contains($sql, 'new_until'))), $monitor->getLogs()];
        };
        /** The statements one read runs that the other does not, by their shape (numbers and quoted values as ?), each once per run of it. */
        $beyond = static function (array $these, array $those): array {
            $shape = static fn (string $sql): string => (string) preg_replace(['/\'(?:[^\'\\\\]|\\\\.)*\'/', '/\b\d+\b/', '/\s+/'], ['?', '?', ' '], trim($sql));
            $left = array_count_values(array_map($shape, $those));
            $extra = [];

            foreach (array_map($shape, $these) as $sql) {
                if (($left[$sql] ?? 0) > 0) {
                    $left[$sql]--;
                } else {
                    $extra[] = mb_substr($sql, 0, 400);
                }
            }

            return $extra;
        };
        // Each read warmed once first, so the counts compare the reads and not a first read's caches.
        $listed([])->getItems();
        $listed(['filter.new' => 1])->getItems();
        [$all, $allQueries, , $allLogs] = $counted([]);
        [$new, $newQueries, $newNaming, $newLogs] = $counted(['filter.new' => 1]);
        sort($new);
        $filtered = ['error' => null, 'new' => $new, 'all' => \count($all), 'queries' => [$allQueries, $newQueries], 'naming' => $newNaming,
            'beyond' => ['without' => $beyond($allLogs, $newLogs), 'with' => $beyond($newLogs, $allLogs)]];
    } catch (\Throwable $e) {
        $filtered['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    // [NU7] The discount rules' words, over a rule of each kind written as a row of its own.
    $reachedBy = static function (int $newProducts, int $newDays) use ($db, $p, $list, $now, $products): array {
        $reached = array_map('intval', $db->setQuery(
            "SELECT ni.id FROM `{$p}alfa_items` AS ni CROSS JOIN (SELECT {$newProducts} AS new_products, {$newDays} AS new_days) AS nr"
            . " WHERE ni.id IN ({$list}) AND " . NewProducts::reachedByRuleSql(ruleAlias: 'nr', itemAlias: 'ni', momentSql: $db->quote($now)),
        )->loadColumn() ?: []);

        return array_keys(array_filter($products, static fn (int $id): bool => !\in_array($id, $reached, true)));
    };
    $leftOut = ['shop' => $reachedBy(1, 0), 'own14' => $reachedBy(2, 14), 'own300' => $reachedBy(2, 300)];

    // [NU8] The price index's periods, while a published rule leaves new products out by the shop's days and one by
    // 14 days of its own (rows of this run, in this process's copy), and the products a save of Counted from owes.
    $rule = static fn (int $newProducts, int $newDays): int => ProcessSeam::insert('alfa_discounts', ['value' => '10', 'behavior' => 0, 'apply_before_tax' => 0, 'modified' => $now, 'state' => 1, 'new_products' => $newProducts, 'new_days' => $newDays]);
    // The shop's own published rules on days of their own add their edges and their days beside the run's: read first,
    // and expected.
    $otherOwnDays = array_map('intval', $db->setQuery("SELECT DISTINCT new_days FROM `{$p}alfa_discounts` WHERE state = 1 AND new_products = 2")->loadColumn() ?: []);
    $rules = [$rule(1, 0), $rule(2, 14)];
    $createdOf = static fn (int $id): string => (string) $db->setQuery("SELECT created FROM `{$p}alfa_items` WHERE id = {$id}")->loadResult();
    $plus = static fn (string $date, int $days): string => gmdate('Y-m-d H:i:s', strtotime($date . ' UTC') + $days * $day);
    $edgesOf = new \ReflectionMethod(PriceIndexSyncService::class, 'edgesOf');
    // A product made today with a date of its own ten days on, apart from the list's products: neither the shop's 30
    // days nor the rule's 14 give it an edge.
    $pOwnToday = $product('own-today', [$cPlain], ['new_until' => $ownSoon]);
    $madeAgo($pOwnToday, 0);
    $edges = $edgesOf->invoke(new PriceIndexSyncService(), [$pCases, $pPlainNew, $pOwnToday, $pAlways], $now);
    $has = static fn (int $id, string $edge): bool => \in_array($edge, $edges[$id] ?? [], true);
    $periods = [
        'cases, two levels under a category: the shop\'s 30 days and the rule\'s 14' => [$has($pCases, $plus($createdOf($pCases), 30)), $has($pCases, $plus($createdOf($pCases), 14))],
        'plain: the shop\'s 30 days and the rule\'s 14' => [$has($pPlainNew, $plus($createdOf($pPlainNew), 30)), $has($pPlainNew, $plus($createdOf($pPlainNew), 14))],
        'own date: its date, not the days' => [$has($pOwnToday, $ownSoonStored), $has($pOwnToday, $plus($createdOf($pOwnToday), 30)), $has($pOwnToday, $plus($createdOf($pOwnToday), 14))],
        'always: no new edge' => array_values(array_filter($edges[$pAlways] ?? [], static fn (string $edge): bool => \in_array($edge, [$plus($createdOf($pAlways), 30), $plus($createdOf($pAlways), 14)], true))),
    ];
    $owedBy = static function (array $before, array $after) use ($db, $p, $list, $products): array {
        ProcessSeam::update('alfa_items', ['projection_dirty_at' => null], ['id' => array_values($products)]);
        PriceIndexSyncService::followNewProductSettings(before: $before, after: $after);
        $marked = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_items` WHERE id IN ({$list}) AND projection_dirty_at IS NOT NULL")->loadColumn() ?: []);

        return array_keys(array_filter($products, static fn (int $id): bool => \in_array($id, $marked, true)));
    };
    $shop = static fn (int $days, string $from): array => [NewProducts::PARAM_DAYS => $days, NewProducts::PARAM_FROM => $from];
    $owed = [
        'from' => $owedBy($shop(30, NewProducts::FROM_CREATED), $shop(30, NewProducts::FROM_PUBLISHED)),
        'days' => $owedBy($shop(30, NewProducts::FROM_CREATED), $shop(45, NewProducts::FROM_CREATED)),
    ];
    ProcessSeam::update('alfa_items', ['projection_dirty_at' => null], ['id' => array_values($products)]);
    // The two rules go before the categories' saves rebuild the products: only this run's ids, each a positive one.
    $rules = array_values(array_filter($rules, static fn (int $id): bool => $id > 0));

    if ($rules !== []) {
        ProcessSeam::delete('alfa_discounts', ['id' => $rules]);
    }

    // [NU6] The categories' saves, through the category model: Apple moved to the top, and Clothes saved with days
    // posted beside its fields (as an older form or a REST write would send them), which no field takes.
    $saveCategory = static function (int $id, array $changes) use ($app, $db, $p, $categoryModel, $named, $run): array {
        $row = $db->setQuery("SELECT parent_id, state FROM `{$p}alfa_categories` WHERE id = {$id}")->loadAssoc();
        $data = $changes + ['id' => $id, 'parent_id' => (int) $row['parent_id'], 'state' => (int) $row['state'], 'robots' => '']
            + $named('NU saved ' . $id . ' ' . $run, 'nu-saved-' . $id . '-' . $run);
        $app->getInput()->post->set('jform', $data);
        $model = $categoryModel();
        $form = $model->getForm($data, false);
        $valid = $form ? $model->validate($form, $data) : false;

        if ($valid === false) {
            return ['validate', implode(' ', array_map('strval', $model->getErrors()))];
        }

        return [$model->save($valid) ? 'saved' : 'refused', (string) $model->getError()];
    };
    /** Whether the New label is on each product named, read anew from its row, in the order named. */
    $newOf = static function (array $tags) use ($products, $asItem, $now, $pick): array {
        Labels::forget();

        return array_map(
            static fn (int $id): bool => \in_array(Labels::KEY_NEW, array_map(static fn (Label $label): string => $label->key, Labels::of($asItem($id), true, $now)), true),
            $pick($products, $tags),
        );
    };
    $followed = [];
    $followed['apple to the top'] = [$saveCategory($cApple, ['parent_id' => 0]), $newOf(['apple', 'cases', 'both'])];
    $followed['clothes with days posted'] = [$saveCategory($cClothes, ['new_days' => '90']), $newOf(['clothes', 'both'])];

    // [NU9] The REST reads: the item's New until as its view prepares it, and the fields a category renders.
    // The REST views by the names their files have, which the autoloader finds them by (each class is declared
    // JsonApiView).
    $itemsApiView = 'Alfa\\Component\\Alfa\\Api\\View\\Items\\JsonapiView';
    $categoriesApiView = 'Alfa\\Component\\Alfa\\Api\\View\\Categories\\JsonapiView';
    $itemView = new \ReflectionMethod($itemsApiView, 'prepareItem');
    $itemViewInstance = (new \ReflectionClass($itemsApiView))->newInstanceWithoutConstructor();
    $restItem = static fn (?string $until): mixed => $itemView->invoke($itemViewInstance, (object) ['new_until' => $until])->new_until;
    $categoryRendered = (new \ReflectionClass($categoriesApiView))->getDefaultProperties();
    $rest = [
        'item' => [$restItem('2027-03-01 08:00:00'), $restItem(null), $restItem(''), $restItem('0000-00-00 00:00:00')],
        'category' => [\in_array('new_days', $categoryRendered['fieldsToRenderItem'] ?? [], true), \in_array('new_days', $categoryRendered['fieldsToRenderList'] ?? [], true), \in_array('name', $categoryRendered['fieldsToRenderItem'] ?? [], true)],
        'wire' => ItemLabels::fromWire(data: ['new_until' => '2027-01-01 00:00:00'], body: ['new_until' => null])['new_until'],
        'nulled' => [$restBefore !== null, $restAfter],
    ];

    $result = ['categoryFields' => $categoryFields, 'written' => $written, 'forms' => $forms, 'fieldsetOrder' => $fieldsetOrder, 'labelled' => $labelled, 'filtered' => $filtered,
        'leftOut' => $leftOut, 'periods' => $periods, 'owed' => $owed, 'otherOwnDays' => $otherOwnDays, 'followed' => $followed, 'rest' => $rest, 'products' => $products,
        'ownSoon' => [$ownSoonStored, Factory::getDate($ownSoon, $zone)->toSql()]];
} catch (\Throwable $e) {
    $result = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()];
} finally {
    ProcessSeam::unseal();
    $restore();
}

if (isset($result['error'])) {
    $check('the fixtures and the readings', $result, 'readings');
} else {
    $products = $result['products'];

    echo "\nthe categories give no days\n";
    $check('[NU3] ★ the category form offers no days: its state field read, no new_days field', $result['categoryFields'], ['state' => true, 'new_days' => false]);
    $check('[NU3] ★ a product is new as the shop\'s 30 days and its date make it, whatever its categories: one level down and in two categories sixty days old, not new; two levels down and at the top made today, new',
        $pick($result['labelled'], ['apple', 'both', 'cases', 'parts', 'clothes']),
        ['apple' => false, 'both' => false, 'cases' => true, 'parts' => true, 'clothes' => true]);

    echo "\nwhat a save writes\n";
    $check('[NU4] ★ New until is stored in UTC from the operator\'s time zone, as a publish date is, an empty one as NULL',
        $pick($result['written']['until'], ['apple', 'own-soon', 'never']), ['apple' => null, 'own-soon' => $result['ownSoon'][1], 'never' => $result['ownSoon'][1]]);
    $check('[NU4] ★ the item form offers New until as a date in UTC beside the New choice, shown while it is As the shop',
        [\array_slice($result['forms']['apple'], 0, 3), \array_slice($result['fieldsetOrder'], array_search('new_label', $result['fieldsetOrder'], true) ?: 0, 2)],
        [['calendar', 'new_label!:0,1', 'user_utc'], ['new_label', 'new_until']]);
    $check('[NU4] ★ under it, what an empty date gives: the shop\'s 30 days for a product in Apple, one in Plain and one not saved yet; not new while the shop sets no days',
        [$result['forms']['apple'][3], $result['forms']['plain'][3], $result['forms']['unsaved'][3], $result['forms']['no days'][3]],
        [Text::plural('COM_ALFA_ITEM_NEW_UNTIL_EMPTY_SHOP', 30), Text::plural('COM_ALFA_ITEM_NEW_UNTIL_EMPTY_SHOP', 30), Text::plural('COM_ALFA_ITEM_NEW_UNTIL_EMPTY_SHOP', 30), Text::_('COM_ALFA_ITEM_NEW_UNTIL_EMPTY_NONE')]);

    echo "\nthe New label and New arrivals\n";
    $wantNew = ['apple' => false, 'plain-old' => false, 'plain-new' => true, 'both' => false, 'cases' => true, 'parts' => true,
        'own-gone' => false, 'own-soon' => true, 'always' => true, 'never' => false, 'clothes' => true];
    $check('[NU5] ★ the New label: by the shop\'s days, not past them, an own date gone or to come, Yes and No',
        $result['labelled'], $wantNew);

    if ($result['filtered']['error'] !== null) {
        $check('[NU5] ★ the storefront listing model runs in this process', $result['filtered']['error'], null);
    } else {
        $keptIds = array_values(array_intersect_key($products, array_filter($wantNew)));
        sort($keptIds);
        $check('[NU5] ★ New arrivals lists the very products the New label is on', $result['filtered']['new'], $keptIds);
        $check('[NU5] ★ the filter asks no query of its own: the list reads with as many statements with it as without it, the own date read in the list\'s statement',
            [$result['filtered']['queries'][0] === $result['filtered']['queries'][1], $result['filtered']['naming'] >= 1, $result['filtered']['all']], [true, true, \count($products)]);

        // When the two reads differ, the statements only one of them ran, so the cause is read from the run.
        if ($result['filtered']['queries'][0] !== $result['filtered']['queries'][1]) {
            echo '    statements: ' . $result['filtered']['queries'][0] . ' without the filter, ' . $result['filtered']['queries'][1] . " with it\n";

            foreach ($result['filtered']['beyond'] as $read => $statements) {
                foreach ($statements as $sql) {
                    echo "    only {$read} the filter: {$sql}\n";
                }
            }
        }
    }

    echo "\nthe discount rules\n";
    $check('[NU7] ★ a rule on the shop\'s days leaves out the products the shop counts new: by the shop\'s days, an own date to come, Yes',
        $result['leftOut']['shop'], ['plain-new', 'cases', 'parts', 'own-soon', 'always', 'clothes']);
    $check('[NU7] ★ a rule on 14 days of its own: the shop\'s days give way to its own, a product made today is left out, an own date still stands',
        $result['leftOut']['own14'], ['plain-new', 'cases', 'parts', 'own-soon', 'always', 'clothes']);
    $check('[NU7] a rule on 300 days of its own reaches the product whose own date is gone and leaves out the one made two hundred days ago with a date to come',
        [\in_array('own-gone', $result['leftOut']['own300'], true), \in_array('own-soon', $result['leftOut']['own300'], true), \in_array('plain-old', $result['leftOut']['own300'], true)], [false, true, true]);

    echo "\nthe price index\n";
    // A rule of the shop's own on more than 40 days of its own owes the product made forty days ago as well, on more
    // than 60 those made sixty days ago.
    $otherOver = static fn (int $floor): bool => array_filter($result['otherOwnDays'], static fn (int $days): bool => $days > $floor) !== [];

    if ($result['otherOwnDays'] !== []) {
        echo '  note the shop\'s published rules on days of their own: ' . implode(', ', $result['otherOwnDays']) . " days\n";
    }

    $check('[NU8] ★ a product\'s period ends at its own date, else at its date plus the shop\'s days, the rule\'s own 14 days apart, whatever its categories',
        $result['periods'], [
            'cases, two levels under a category: the shop\'s 30 days and the rule\'s 14' => [true, true],
            'plain: the shop\'s 30 days and the rule\'s 14' => [true, true],
            'own date: its date, not the days' => [true, false, false],
            'always: no new edge' => [],
        ]);
    $check('[NU8] ★ a save of Counted from owes the products new by the shop\'s days or the rules\' own, never one with a date of its own, Yes or No',
        $result['owed']['from'], array_values(array_filter([$otherOver(60) ? 'apple' : '', $otherOver(40) ? 'plain-old' : '', 'plain-new', $otherOver(60) ? 'both' : '', 'cases', 'parts', 'clothes'])));
    $check('[NU8] ★ a save of the shop\'s days owes the products on the shop\'s days, whatever their categories, the one forty days old that 45 days make new again among them',
        $result['owed']['days'], ['plain-old', 'plain-new', 'cases', 'parts', 'clothes']);

    echo "\na category's save\n";
    $check('[NU6] ★ Apple moved to the top saves, and its products stay as the shop\'s days make them: sixty days old not new, made today new',
        $result['followed']['apple to the top'], [['saved', ''], ['apple' => false, 'cases' => true, 'both' => false]]);
    $check('[NU6] ★ Clothes saved with 90 days posted saves, and no field takes the days: its product made sixty days ago stays not new',
        $result['followed']['clothes with days posted'], [['saved', ''], ['clothes' => true, 'both' => false]]);

    echo "\nthe REST API\n";
    $check('[NU9] ★ the item reads New until in UTC, null for none; a write of null empties a stored date',
        [$result['rest']['item'], $result['rest']['wire'], $result['rest']['nulled']], [['2027-03-01 08:00:00', null, null, null], '', [true, null]]);
    $check('[NU9] ★ a category renders no days, in an item or a list (its name read, as the view renders it)', $result['rest']['category'], [false, false, true]);
}

// [NU9] The item form as the REST API builds and filters it: New until with Z is that moment. Nothing is saved.
echo "\na REST write's date\n";
$apiApp = $container->get(\Joomla\CMS\Application\ApiApplication::class);
$restDate = ['error' => null];

try {
    Factory::$application = $apiApp;
    $apiApp->loadLanguage($english);
    $apiApp->loadIdentity(new User($operatorId));
    $zone = (string) $apiApp->getIdentity()->getParam('timezone', $apiApp->get('offset'));
    $payload = ['new_until' => '2027-03-01T10:00:00Z'];
    $restForm = $apiApp->bootComponent('com_alfa')->getMVCFactory()->createModel('Item', 'Administrator', ['ignore_request' => true])->getForm($payload, false);
    $restDate['got'] = [$restForm->filter($payload)['new_until'] ?? null, $restForm->filter(['new_until' => '2027-03-01 10:00:00'])['new_until'] ?? null];
    $restDate['want'] = ['2027-03-01 10:00:00', Factory::getDate('2027-03-01 10:00:00', $zone)->toSql()];
} catch (\Throwable $e) {
    $restDate['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
} finally {
    Factory::$application = $app;
}

if ($restDate['error'] !== null) {
    $check('[NU9] ★ the REST API reads New until', $restDate['error'], null);
} else {
    $check('[NU9] ★ a REST write\'s New until with Z is that moment, one without is read in the API user\'s time zone, as publish_up is', $restDate['got'], $restDate['want']);
}

echo "\nthe tables as they were\n";
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no shop row was changed and no table of the shop\'s was reached: the categories, the products and the rules were this process\'s copies alone', ProcessSeam::untouched(), []);

echo "\nnew until: {$pass} passed, {$fail} failed, {$skip} skipped\n";
exit($fail > 0 ? 1 : 0);
