<?php

/**
 * A TAX RULE CAN NAME PRODUCTS: IT REACHES THOSE ALONE, SO ONE PRODUCT CAN TAKE A RATE ITS CATEGORY DOES NOT.
 *
 * A tax's scope has a products part like a discount's (#__alfa_tax_items): named, the tax reaches those products alone
 * within its categories and manufacturers; none named, every product the other parts take in. The loader matches it,
 * the engine applies the first "only this" tax in the rules' order, the reach (RuleReach) counts by it, and so does the
 * price check's finding of products no tax reaches; the price index writes it; the saved tax and its REST resource
 * answer its products as ids; a product a tax names alone is not deleted from under it.
 *
 * Every arm runs on disposable fixtures of this run's own inside one transaction that is rolled back: a category of the
 * run (by SQL, as the scope guard suite makes one), three products in it through the item model, and two taxes through
 * the tax model, ordered before every tax of the shop so the shop's own taxes never stand in front of them. The shop's
 * taxes are unpublished in this process's copy of the tax table (harness ProcessSeam), so none reaches the run's
 * category; no shop row is written, and [T1] proves it.
 *
 *   [TX1] ★ the loader matches the tax naming one product to that product alone, and the category's tax to all three,
 *         in the rules' order.
 *   [TX2] ★ the engine prices the named product with the named tax alone (both "only this", the named one first) and
 *         the other two with the category's.
 *   [TX3] ★ the reach, as the Reach counts, the price check and the products list's filter read it, says the same.
 *   [TX4] the saved tax answers ids for its products, none for a tax naming none; the REST resource renders them and
 *         a PATCH keeps them when it leaves them out.
 *   [TX5] ★ deleting the only product a tax names is refused, naming the tax, and the product stays.
 *   [TX6] (needs a prepared price index context) ★ the index writes the named product's tax at the named rate and the
 *         others' at the category's.
 *   [TX7] ★ while only the tax naming one product exists, the price check's finding of products no tax reaches holds
 *         the other two and not the named one.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/pricing/tax-scope-suite.php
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

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceAudit;
use Alfa\Component\Alfa\Administrator\Service\Pricing\RuleReach;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceCalculator;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
CliSessionRow::watch();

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
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n";
}

echo "A tax rule can name products\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection. */
$like = str_replace('_', '\\_', $p);
$census = static function () use ($oracle, $like): array {
    $out = [];

    foreach ($oracle->setQuery("SHOW TABLES LIKE '" . $like . "%'")->loadColumn() as $table) {
        if (str_contains($table, 'session')) {
            continue;
        }

        $out[$table] = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$table}`")->loadResult();
    }

    return $out;
};
$before = $census();

$super = (int) $db->setQuery(
    "SELECT m.user_id FROM `{$p}user_usergroup_map` m INNER JOIN `{$p}users` u ON u.id = m.user_id WHERE m.group_id = 8 AND u.block = 0 ORDER BY m.user_id",
    0,
    1,
)->loadResult();
$app->loadIdentity(new User($super));

$tags = $db->setQuery("SELECT lang_code FROM `{$p}languages` WHERE published = 1")->loadColumn() ?: [MultilingualHelper::getDefaultLanguageTag()];
$named = static function (string $base, string $alias) use ($tags): array {
    $data = [];

    foreach ($tags as $tag) {
        $key = MultilingualHelper::normaliseTag(tag: (string) $tag);
        $data['name_' . $key] = $base;
        $data['alias_' . $key] = $alias . '-' . $key;
    }

    return $data;
};
$ruleNamed = static function (string $base) use ($tags): array {
    $data = [];

    foreach ($tags as $tag) {
        $data['name_' . MultilingualHelper::normaliseTag(tag: (string) $tag)] = $base;
    }

    return $data;
};

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$itemModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
$itemController = $factory->createController('Item', 'Administrator', [], $app, $app->getInput());
$hook = new \ReflectionMethod($itemController, 'preSaveHook');
$run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));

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

$saveTax = static function (array $data) use ($app, $factory, $ruleNamed, $run): int {
    $data += ['id' => 0, 'state' => 1, 'behavior' => 0, 'manufacturers' => [0], 'places' => [0], 'usergroups' => [0], 'users' => [0]]
        + $ruleNamed('TX disposable tax ' . ($data['tag'] ?? '') . ' ' . $run);
    unset($data['tag']);
    $app->getInput()->post->set('jform', $data);
    $model = $factory->createModel('Tax', 'Administrator', ['ignore_request' => true]);

    if (!$model->save($data)) {
        throw new \RuntimeException('tax save refused: ' . $model->getError());
    }

    return (int) $model->getState('tax.id');
};

// The shop's taxes stand aside: unpublished in this process's copy of the tax table, so no tax of the shop reaches the
// run's category, and the run's taxes are the only ones this process prices with.
ProcessSeam::engage($db, 'alfa_taxes');
$shopTaxIds = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_taxes` WHERE state = 1")->loadColumn() ?: []);

if ($shopTaxIds !== []) {
    ProcessSeam::update('alfa_taxes', ['state' => 0], ['id' => $shopTaxIds]);
}

$result = ['error' => 'not run'];
$db->transactionStart();

try {
    // The run's category, by SQL, with its name in every language table.
    $categoryRow = (object) ['parent_id' => 0, 'state' => 1, 'modified' => gmdate('Y-m-d H:i:s')];
    $db->insertObject('#__alfa_categories', $categoryRow, 'id');
    $category = (int) $categoryRow->id;

    foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa\\_categories\\_%'")->loadColumn() as $table) {
        if (preg_match('/^' . preg_quote($p . 'alfa_categories', '/') . '_[a-z]{2,3}_[a-z]{2,3}$/', $table)
            && \in_array('name', $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn(), true)) {
            $nameRow = (object) ['id_category' => $category, 'name' => 'TX disposable category ' . $run];
            $db->insertObject($table, $nameRow);
        }
    }

    $product = static fn (string $tag): int => $saveItem([
        'id' => 0, 'state' => 1, 'sku' => 'TX-' . strtoupper($run) . '-' . $tag,
        'id_category_default' => $category, 'categories' => [$category], 'manufacturers' => [],
        'prices' => [[
            'id' => 0, 'value' => '100.00000000', 'override_value' => '', 'override_type' => 'start', 'price_status' => '1',
            'country_id' => 0, 'usergroup_id' => 0, 'user_id' => 0, 'currency_id' => 0, 'quantity_start' => '', 'quantity_end' => '',
            'publish_up' => '', 'publish_down' => '',
        ]],
    ] + $named('TX disposable ' . $tag . ' ' . $run, 'tx-disposable-' . $tag . '-' . $run));

    $pA = $product('a');
    $pB = $product('b');
    $pC = $product('c');
    $three = [$pA, $pB, $pC];
    sort($three);

    // The tax naming one product, first in the rules' order: every tax of the shop comes after it.
    $first = (int) $db->setQuery("SELECT COALESCE(MIN(ordering), 0) FROM `{$p}alfa_taxes`")->loadResult() - 10;
    $tNamed = $saveTax(['tag' => 'named', 'value' => '24', 'categories' => [$category], 'items' => [$pB]]);
    $db->setQuery("UPDATE `{$p}alfa_taxes` SET ordering = " . $first . " WHERE id = {$tNamed}")->execute();
    $mine = [$tNamed];

    // [TX7] While it is the run's only tax: the price check's finding of products no tax reaches, over the run's three.
    $audit = PriceAudit::begin(db: $db);
    $setSql = new \ReflectionMethod($audit, 'setSql');
    $untaxed = array_map('intval', $db->setQuery(
        'SELECT s.item_id FROM ' . $setSql->invoke($audit, PriceAudit::SECTION_UNTAXED) . ' AS s WHERE s.item_id IN (' . implode(',', $three) . ') ORDER BY s.item_id',
    )->loadColumn() ?: []);
    $shopTaxes = (int) $db->setQuery(
        'SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_taxes', 't') . ' WHERE t.state = 1 AND t.id <> ' . $tNamed
        . ' AND ' . RuleReach::sql(kind: RuleReach::TAX, ruleId: $db->quoteName('t.id'), itemId: (string) $pA),
    )->loadResult();

    // The category's tax, right after the named one.
    $tCategory = $saveTax(['tag' => 'category', 'value' => '6', 'categories' => [$category], 'items' => []]);
    $db->setQuery("UPDATE `{$p}alfa_taxes` SET ordering = " . ($first + 1) . " WHERE id = {$tCategory}")->execute();
    $mine[] = $tCategory;
    $ours = static fn (array $ids): array => array_values(array_intersect(array_map('intval', $ids), $mine));

    // [TX1] the loader, [TX2] the engine, for the anonymous visitor.
    $context = PriceContext::forIndex(currencyId: Currency::getDefault()->getId(), placeId: 0, usergroupId: 0)->withCustomer(customer: new User());
    PriceDataLoader::forgetLoaded();
    $data = (new PriceDataLoader())->loadBatch($three, $context);
    $matched = [];

    foreach (['a' => $pA, 'b' => $pB, 'c' => $pC] as $name => $id) {
        $matched[$name] = $ours(array_map(static fn (object $row): int => (int) $row->id, $data->getTaxesFor($id)));
    }

    PriceDataLoader::forgetLoaded();
    $units = (new PriceCalculator())->calculateUnits([$pA => [0], $pB => [0], $pC => [0]], 1, $context);
    $applied = [];

    foreach (['a' => $pA, 'b' => $pB, 'c' => $pC] as $name => $id) {
        $applied[$name] = $ours(array_map(static fn ($tax): int => (int) $tax->id, $units[$id][0]->getTaxes()->getApplied()));
    }

    // [TX3] the reach.
    $reaches = static fn (int $taxId, int $itemId): bool => (int) $db->setQuery(
        'SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_items', 'a') . ' WHERE ' . $db->quoteName('a.id') . ' = ' . $itemId
        . ' AND ' . RuleReach::sql(kind: RuleReach::TAX, ruleId: (string) $taxId, itemId: $db->quoteName('a.id')),
    )->loadResult() === 1;
    $reach = [
        'named' => [$reaches($tNamed, $pA), $reaches($tNamed, $pB), $reaches($tNamed, $pC)],
        'category' => [$reaches($tCategory, $pA), $reaches($tCategory, $pB), $reaches($tCategory, $pC)],
    ];

    // [TX4] the saved taxes, the REST resource's fields and what a PATCH keeps.
    $taxModel = static fn () => $factory->createModel('Tax', 'Administrator', ['ignore_request' => true]);
    $saved = ['named' => $taxModel()->getItem($tNamed)->items, 'category' => $taxModel()->getItem($tCategory)->items];
    $rendered = (new \ReflectionClass(\Alfa\Component\Alfa\Api\View\Taxes\JsonapiView::class))->getDefaultProperties()['fieldsToRenderItem'] ?? [];
    $controller = (new \ReflectionClass(\Alfa\Component\Alfa\Api\Controller\TaxesController::class))->newInstanceWithoutConstructor();
    $kept = (new \ReflectionMethod($controller, 'preserveOnPatch'))->invoke($controller);
    $rest = ['rendered' => \in_array('items', $rendered, true), 'kept' => \in_array('items', $kept, true)];

    // [TX5] the only product a tax names cannot be deleted under it.
    $deleteModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $pks = [$pB];
    $deleted = $deleteModel->delete($pks);
    $deleteError = (string) $deleteModel->getError();
    $guard = ['result' => $deleted, 'named' => str_contains($deleteError, 'TX disposable tax named ' . $run), 'kept' => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items` WHERE id = {$pB}")->loadResult()];

    // [TX6] the index, for the anonymous visitor's prepared context.
    $read = PriceIndexSyncService::readContext(context: $context);
    $index = null;

    if ($read !== null) {
        PriceDataLoader::forgetLoaded();
        (new PriceIndexSyncService())->syncItems($three);
        $at = $db->quote(ActiveDateCondition::now());
        $index = [];

        foreach (['a' => $pA, 'b' => $pB, 'c' => $pC] as $name => $id) {
            $rate = $db->setQuery(
                "SELECT ROUND(tax_amount / base_price_with_discounts, 2) FROM `{$p}alfa_items_price_index` WHERE context_id = " . (int) $read['context']
                . " AND item_id = {$id} AND combination_id = 0 AND valid_from <= {$at} AND (valid_until IS NULL OR valid_until > {$at})",
            )->loadResult();
            $index[$name] = $rate === null ? null : (string) $rate;
        }
    }

    $result = ['three' => $three, 'ids' => ['a' => $pA, 'b' => $pB, 'c' => $pC, 'named' => $tNamed, 'category' => $tCategory], 'untaxed' => $untaxed, 'shopTaxes' => $shopTaxes,
        'matched' => $matched, 'applied' => $applied, 'reach' => $reach, 'saved' => $saved, 'rest' => $rest, 'guard' => $guard, 'index' => $index];
} catch (\Throwable $e) {
    $result = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()];
} finally {
    TransactionState::rollBackLevel(db: $db);
    PriceDataLoader::forgetLoaded();
}

if (isset($result['error'])) {
    check('the fixtures and the readings', $result, 'readings');
} else {
    ['a' => $pA, 'b' => $pB, 'c' => $pC, 'named' => $tNamed, 'category' => $tCategory] = $result['ids'];

    echo "\nthe loader and the engine\n";
    check('[TX1] ★ the tax naming one product matches it alone; the category\'s tax matches all three, after the named one',
        $result['matched'], ['a' => [$tCategory], 'b' => [$tNamed, $tCategory], 'c' => [$tCategory]]);
    check('[TX2] ★ the named product is taxed by the named tax alone, the other two by the category\'s',
        $result['applied'], ['a' => [$tCategory], 'b' => [$tNamed], 'c' => [$tCategory]]);

    echo "\nthe reach\n";
    check('[TX3] ★ the tax naming one product reaches it alone; the category\'s reaches all three', $result['reach'], ['named' => [false, true, false], 'category' => [true, true, true]]);

    echo "\nthe saved tax and its REST resource\n";
    check('[TX4] the saved taxes answer ids for their products: one, and none', $result['saved'], ['named' => [$pB], 'category' => []]);
    check('[TX4] the REST resource renders the products and a PATCH that leaves them out keeps them', $result['rest'], ['rendered' => true, 'kept' => true]);

    echo "\nthe delete guard\n";
    check('[TX5] ★ deleting the only product a tax names is refused, naming the tax, and the product stays', $result['guard'], ['result' => false, 'named' => true, 'kept' => 1]);

    if ($result['index'] === null) {
        echo "  skip [TX6] the price index holds no prepared context for the anonymous visitor on this shop\n";
    } else {
        check('[TX6] ★ the index taxes the named product at the named rate and the other two at the category\'s', $result['index'], ['a' => '0.06', 'b' => '0.24', 'c' => '0.06']);
    }

    check('[TX7] no tax of the shop reaches the run\'s category in this process', $result['shopTaxes'], 0);
    check('[TX7] ★ with only the tax naming one product, the products no tax reaches are the other two and not the named one',
        $result['untaxed'], array_values(array_diff($result['three'], [$pB])));
}

echo "\nthe tables as they were\n";
$after = $census();
$diff = [];

foreach ($before as $table => $count) {
    if (($after[$table] ?? null) !== $count && !BackgroundTables::owns(table: $table, prefix: $p)) {
        $diff[$table] = ['before' => $count, 'after' => $after[$table] ?? null];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [T1] {$busy}\n";
}

check('[T1] every table holds exactly the rows it held', $diff, []);
check('[T1] no shop row changed: the shop\'s taxes stood aside in this process only', ProcessSeam::untouched(), []);

echo "\ntax scope: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
