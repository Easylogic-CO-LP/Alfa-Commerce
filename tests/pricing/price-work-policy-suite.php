<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * A CHANGE'S PRICE WORK RUNS IN ITS REQUEST ONLY WITHIN THE WORK POLICY'S BUDGET; THE REST IS MARKED AND LEFT TO THE
 * BACKGROUND WORK, NEVER LOST.
 *
 * Every path that changes prices (a product's save, a rule's save, publish or delete, a category's, a manufacturer's or
 * an item field's change) weighs its work first, bounded (PriceIndexWorkPolicy): the products it reaches read with a
 * LIMIT, their units counted with a LIMIT, the units times the contexts against the budget. Within it the request works
 * now, starting no chunk past its seconds; past it the products are marked owed (by the reach's own condition when they
 * are too many to read) and the catalogue rebuild job is enqueued.
 *
 * The arms run with policies of their own (a budget the run's three products fit, and one they do not), so the run
 * needs no large catalogue to cross a budget. Nothing of the shop's decides an arm: in the copies the run works on, the
 * catalogue is its own products alone, the shop's taxes and discounts are off, and no price row of the shop's names a
 * currency, a place, a group or a customer, so there is one context until an arm asks for another. [WP0] says so (build
 * 103: on the demo, 2,500 products with a tax and a discount for everything, the saves of [WP8] went past the standard
 * budget and every price was the shop's).
 *
 * Fixtures: 51 products of this run's own in one published category of the run's own (harness OwnCatalogue), one more
 * than the writer's chunk of 50, one with a variant that has a price row of its own, and a discount naming the first
 * three, written through the item and discount models into this process's copies of the catalogue, of what the shop
 * derives from its prices (harness HeldCatalogue) and of the discount and tax rules (harness HeldRules). The work is
 * sealed (ProcessSeam::seal()): a statement that would reach a table no copy holds is refused and named. Nothing is
 * rolled back.
 *
 *   [WP0]  the run's ground: its products are the whole catalogue, in one context, with no rule of the shop's; a save
 *          of the item screen works under the standard budget, 2,000 rows, which the whole of it fits, and an arm that
 *          says past the budget states one the product fits and the catalogue does not.
 *   [WP1]  the standard numbers are named in one place: 2,000 index rows and one second; the units a request may write
 *          in every context are the rows over the contexts of the sets not retired, at least one.
 *   [WP2]  ★ the reach of a condition is read whole when it is within the units, and answered as too large, reading no
 *          further than one more, when it is not.
 *   [WP3]  ★ the fit counts units, not products: three products fit three units; a variant with its own price row
 *          makes four, past three.
 *   [WP4]  ★ the projection manager's rebuild of a reach: within the budget the products are rebuilt now (their index
 *          rows written, their marks cleared) and it answers so; past it they are marked by the condition, the
 *          catalogue job waits, no row is written now, and it answers that the work was left.
 *   [WP5]  ★ before a delete: within the budget the reach is read and nothing is marked; past it every product is
 *          marked before the change and nothing is read, and the rebuild after it enqueues the job.
 *   [WP6]  ★ a rule's change (syncReach(), the discount's scope): within the budget written now and told so; past it
 *          marked and left, the operator told that the background work follows, as information.
 *   [WP7]  ★ the seconds: a write past its deadline finishes the chunk under way and leaves the next marked and owed.
 *   [WP8]  ★ a price that is the first to name a currency or a place, in a shop whose rows name none: within the budget
 *          the context it asks for is prepared before the product is written, so its visitors read the product's price
 *          from the save on, a changed product's and a new one's. Past the budget the product is owed: its visitors
 *          keep the price they read, never none, while the context waits, and read the new one once the two jobs have
 *          run, the context's first. Another product saved meanwhile, whose own prices name nothing new, is written in
 *          its request as ever.
 *   [WP9]  ★ a change of the whole catalogue saved while a context is being prepared is in every product's price once
 *          the preparation ends, whichever moment it came at: between a chunk's reading of the checkpoint and its
 *          writing, the chunk writes nothing and the walk starts from the first product; between the last product and
 *          the context's being marked prepared, it is not marked; between the change's reading of the live contexts and
 *          its starting their next generation, a generation switched live is started again. The moment is made on one
 *          connection: a second handle of the product's driver, whose watch runs the other side's work before the
 *          statement named.
 *   [T1]   every table holds exactly the rows it held, read on a second connection, but those the shop writes on its
 *          own meanwhile (harness BackgroundTables), and no table of the run is left; nothing of the run's products is
 *          in the shop's tables, in those tables either; no row of the shop's changed (ProcessSeam::untouched()).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/pricing/price-work-policy-suite.php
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

use Alfa\Component\Alfa\Administrator\Event\Catalog\PricesChangedEvent;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexWorkPolicy;
use Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionManager;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\CatalogueRebuildJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\PriceSetPrepareJob;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\QueryMonitorInterface;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldRules.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnCatalogue.php';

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

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n";
};

echo "A change's price work runs now only within the work policy's budget\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection (BackgroundTables). */
$like = str_replace('_', '\\_', $p);
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();

// [WP1] The standard numbers, read before any fixture.
$standard = new PriceIndexWorkPolicy();
$contexts = $standard->contexts();
$setContexts = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_price_contexts` WHERE user_id = 0 AND retired_at IS NULL")->loadResult();
echo "\nthe numbers\n";
$check('[WP1] the standard budget is 2,000 index rows and one second, named once', [PriceIndexWorkPolicy::INLINE_ROWS, PriceIndexWorkPolicy::INLINE_SECONDS, $standard->rows, $standard->seconds], [2000, 1.0, 2000, 1.0]);
$check('[WP1] the contexts counted are those of the sets not retired, at least one', $contexts, max(1, $setContexts));
$check('[WP1] the units a request may write in every context are the rows over the contexts, at least one', [$standard->units(1), $standard->units(2), $standard->units(3), $standard->units(5000)], [2000, 1000, 666, 1]);

// The category the products live in: the run's own, made in the copies once they are held (below).
$category = 0;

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

/** The item screen's save: the posted data validated, passed through the controller's hook and saved. */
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

/** A published product of this run with one price row: for everyone, unless the terms say otherwise. */
$product = static function (int $n, int $id = 0, array $terms = []) use ($saveItem, $named, $run, &$category): int {
    return $saveItem([
        'id' => $id, 'state' => 1, 'sku' => 'WP-' . strtoupper($run) . '-' . $n,
        'id_category_default' => $category, 'categories' => [$category], 'manufacturers' => [],
        'prices' => [$terms + [
            'id' => 0, 'value' => '10.00000000', 'override_value' => '', 'override_type' => 'start', 'price_status' => '1',
            'country_id' => 0, 'usergroup_id' => 0, 'user_id' => 0, 'currency_id' => 0, 'quantity_start' => '', 'quantity_end' => '',
            'publish_up' => '', 'publish_down' => '',
        ]],
    ] + $named('WP disposable ' . $n . ' ' . $run, 'wp-disposable-' . $n . '-' . $run));
};

/** A policy whose budget gives exactly some units in every context the shop counts now. */
$policyOf = static fn (int $units, float $seconds = 3600.0): PriceIndexWorkPolicy => new PriceIndexWorkPolicy(rows: $units * $standard->contexts(), seconds: $seconds);

$markedOf = static fn (array $ids): array => array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_items` WHERE projection_dirty_at IS NOT NULL AND id IN (" . implode(',', $ids) . ') ORDER BY id')->loadColumn() ?: []);
$rowsOf = static fn (array $ids): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items_price_index` WHERE item_id IN (" . implode(',', $ids) . ')')->loadResult();
$unmark = static function (array $ids) use ($db, $p): void {
    $db->setQuery("UPDATE `{$p}alfa_items` SET projection_dirty_at = NULL WHERE id IN (" . implode(',', $ids) . ')')->execute();
};
$unwrite = static function (array $ids) use ($db, $p): void {
    $db->setQuery("DELETE FROM `{$p}alfa_items_price_index` WHERE item_id IN (" . implode(',', $ids) . ')')->execute();
};
$jobWaits = static fn (): bool => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_tasks` WHERE handler = " . $db->quote(CatalogueRebuildJob::NAME) . " AND state IN ('pending', 'running')")->loadResult() > 0;
// The catalogue job no longer waits in the copy of the queue, so an arm reads the job its own step enqueued.
$unqueue = static function () use ($db, $p): void {
    $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE handler = " . $db->quote(CatalogueRebuildJob::NAME))->execute();
};

$result = ['error' => 'not run'];
$runIds = [];
// The catalogue, what the shop derives from its prices and the discount rules, this process's copies from here, the
// work sealed.
HeldRules::engage($db, 'discount');
HeldRules::engage($db, 'tax');
HeldCatalogue::engage($db);
ProcessSeam::seal();
// The copies' ground is the run's alone: the shop's rules off, its products not published, none of its price rows.
HeldRules::quiet('discount');
HeldRules::quiet('tax');
$db->setQuery("UPDATE `{$p}alfa_items` SET state = 0 WHERE state <> 0")->execute();
$db->setQuery("DELETE FROM `{$p}alfa_items_prices`")->execute();

$runSuperUser = OwnShop::superUser($db, 'price-work-policy');
// The operator: a super user.
$super = $runSuperUser;
$app->loadIdentity(new User($super));
$category = OwnCatalogue::category($db, name: 'WP category ' . $run);

try {
    for ($n = 1; $n <= 51; $n++) {
        $runIds[] = $product($n);
    }

    sort($runIds);
    $three = \array_slice($runIds, 0, 3);
    $threeCondition = $db->quoteName('id') . ' IN (' . implode(',', $three) . ')';

    // Each save committed and left its marks, or its rebuilt rows, as its policy has it: cleared first, so what the
    // arms read is the policy's own doing. The contexts are brought in line with the run's price rows first,
    // so no write below adds one between a policy and its use.
    (new PriceIndexSyncService())->syncGroupSets();
    $unmark($runIds);
    $unwrite($runIds);
    PriceDataLoader::forgetLoaded();

    // [WP0] the ground the arms stand on.
    $ground = [
        'published' => (new PriceIndexSyncService())->publishedItemCount(),
        'contexts' => $standard->contexts(),
        'rules' => (int) $db->setQuery("SELECT (SELECT COUNT(*) FROM `{$p}alfa_taxes` WHERE state = 1) + (SELECT COUNT(*) FROM `{$p}alfa_discounts` WHERE state = 1)")->loadResult(),
        // [WP8]'s saves ask for the contexts of two currencies and of a place in each: the standard budget holds them
        // all.
        'within' => $standard->fitsCatalogue(generations: 6),
        // Four units a context: a product fits, the catalogue does not.
        'past' => [$policyOf(4)->fits(itemIds: [$runIds[11]]), $policyOf(4)->fitsCatalogue(generations: 1)],
    ];

    // [WP2] the reach, within and past the units.
    $reach = [
        'within' => $policyOf(3)->reach(condition: $threeCondition),
        'past' => $policyOf(2)->reach(condition: $threeCondition),
        'marked' => $markedOf($three),
    ];

    // [WP3] the fit counts units: a variant of the first product with a price row of its own is one more.
    $fitBefore = [$policyOf(3)->fits(itemIds: $three), $policyOf(2)->fits(itemIds: $three)];
    $db->setQuery("INSERT INTO `{$p}alfa_item_combinations` (item_id, signature, sku, state) VALUES ({$three[0]}, 'wp-{$run}-a', 'WP-{$run}-VA', 1)")->execute();
    $variant = (int) $db->insertid();
    $db->setQuery("INSERT INTO `{$p}alfa_items_prices` (item_id, combination_id, value, override_type, mode, state) VALUES ({$three[0]}, {$variant}, 12, 'start', 'price', 1)")->execute();
    $fit = [
        'before' => $fitBefore,
        'units' => PriceIndexSyncService::unitsUpTo(itemIds: $three, limit: 10),
        'after' => [$policyOf(4)->fits(itemIds: $three), $policyOf(3)->fits(itemIds: $three)],
        'limited' => PriceIndexSyncService::unitsUpTo(itemIds: $three, limit: 2),
    ];
    PriceDataLoader::forgetLoaded();

    // [WP4] the projection manager's rebuild of a reach, within and past.
    $within = (new ProjectionManager(policy: $policyOf(4)))->syncWhere(condition: $threeCondition, cause: PricesChangedEvent::CAUSE_ITEM);
    $manager = ['within' => ['answer' => $within, 'rows' => $rowsOf($three) > 0, 'marked' => $markedOf($three)]];
    $unwrite($three);
    $unmark($three);
    $unqueue();
    $past = (new ProjectionManager(policy: $policyOf(2)))->syncWhere(condition: $threeCondition, cause: PricesChangedEvent::CAUSE_ITEM);
    $manager['past'] = ['answer' => $past, 'rows' => $rowsOf($three), 'marked' => $markedOf($three), 'job' => $jobWaits()];
    $unmark($three);

    // [WP5] before a delete, as the delete asks it before its change, and the rebuild after it.
    $read = (new ProjectionManager(policy: $policyOf(4)))->reachBefore(condition: $threeCondition);
    $before5 = ['within' => ['read' => $read, 'marked' => $markedOf($three)]];
    $largeManager = new ProjectionManager(policy: $policyOf(2));
    $unqueue();
    $largeRead = $largeManager->reachBefore(condition: $threeCondition);
    $before5['past'] = ['read' => $largeRead, 'marked' => $markedOf($three), 'rebuilt' => $largeManager->syncReached(itemIds: $largeRead), 'rows' => $rowsOf($three), 'job' => $jobWaits()];
    $unmark($three);

    // [WP6] a rule's change: a discount naming the three products of the category, its scope written by the policy.
    $data = ['id' => 0, 'state' => 1, 'value' => '10', 'is_amount' => 0, 'behavior' => 1, 'apply_before_tax' => 1, 'categories' => [$category], 'items' => $three,
        'manufacturers' => [0], 'places' => [0], 'usergroups' => [0], 'users' => [0]] + $ruleNamed('WP disposable rule ' . $run);
    $app->getInput()->post->set('jform', $data);
    $ruleModel = $factory->createModel('Discount', 'Administrator', ['ignore_request' => true]);

    if (!$ruleModel->save($data)) {
        throw new \RuntimeException('discount save refused: ' . $ruleModel->getError());
    }

    $ruleId = (int) $ruleModel->getState('discount.id');
    $app->getMessageQueue(true);
    $unwrite($three);
    $unmark($three);
    PriceDataLoader::forgetLoaded();
    $small = new PriceIndexSyncService(policy: $policyOf(4));
    $scope = $small->discountScope($ruleId);
    $small->syncReach(conditions: [$scope], cause: PricesChangedEvent::CAUSE_DISCOUNT, causeId: $ruleId);
    $smallOutcome = $small->outcome();
    $scopeIds = $small->getItemIdsForDiscount($ruleId);
    sort($scopeIds);
    $rule = ['scope' => $scopeIds, 'within' => [$smallOutcome->products, $smallOutcome->pending, $rowsOf($three) > 0, $markedOf($three)]];
    $unwrite($three);
    $large = new PriceIndexSyncService(policy: $policyOf(2));
    $large->syncReach(conditions: [$scope], cause: PricesChangedEvent::CAUSE_DISCOUNT, causeId: $ruleId);
    $largeOutcome = $large->outcome();
    $rule['past'] = [$largeOutcome->products, $largeOutcome->pending, $largeOutcome->large, $rowsOf($three), $markedOf($three), $largeOutcome->message(), $largeOutcome->type()];
    $unmark($three);

    // [WP7] the seconds: a deadline already passed lets the first chunk of 50 finish and leaves the 51st.
    PriceDataLoader::forgetLoaded();
    $timed = new PriceIndexSyncService(policy: $policyOf(100, 0.0));
    $timed->syncItems($runIds);
    $timedOutcome = $timed->outcome();
    $deadline = [
        'written' => (int) $db->setQuery("SELECT COUNT(DISTINCT item_id) FROM `{$p}alfa_items_price_index` WHERE item_id IN (" . implode(',', \array_slice($runIds, 0, 50)) . ')')->loadResult(),
        'last' => [$rowsOf([$runIds[50]]), $markedOf([$runIds[50]])],
        'outcome' => [$timedOutcome->products, $timedOutcome->pending, $timedOutcome->large],
    ];

    // [WP8] a price that names a currency or a place no other row names, as the item screen saves it.
    PriceDataLoader::forgetLoaded();
    [$first, $second, $third] = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_currencies` WHERE state = 1 ORDER BY id", 0, 3)->loadColumn());
    $place = (int) $db->setQuery("SELECT MIN(id) FROM `{$p}alfa_places` WHERE state = 1 AND parent_id = 0")->loadResult();
    // What a guest of a currency and a place reads of a product now: the index row of the context their lists read.
    $reads = static function (int $item, int $currency, int $place = 0) use ($db, $p): ?float {
        $context = PriceIndexSyncService::readContext(context: PriceContext::forIndex(currencyId: $currency, placeId: $place, usergroupId: 0))['context'] ?? 0;
        $price = $db->setQuery("SELECT final_price FROM `{$p}alfa_items_price_index` WHERE context_id = {$context} AND item_id = {$item} AND combination_id = 0"
            . ' AND valid_from <= UTC_TIMESTAMP() AND (valid_until IS NULL OR valid_until > UTC_TIMESTAMP())')->loadResult();

        return $price === null ? null : (float) $price;
    };
    $waiting = static fn (): array => array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_price_contexts` WHERE prepared_at IS NULL ORDER BY id")->loadColumn() ?: []);
    // Every product written first, as the shop holds it before the change.
    (new ProjectionManager(policy: $policyOf(100)))->syncItems(itemIds: $runIds);
    [$changed, $owed] = [$runIds[10], $runIds[11]];
    $named8 = ['before' => [$reads($changed, $first), $reads($owed, $second)]];
    $product(n: 11, id: $changed, terms: ['value' => '12.00000000', 'currency_id' => $first]);
    $named8['changed'] = [$reads($changed, $first), $waiting()];
    $new = $runIds[] = $product(n: 60, terms: ['value' => '13.00000000', 'currency_id' => $third]);
    $named8['new'] = [$reads($new, $third), $waiting()];
    $placed = $runIds[] = $product(n: 61, terms: ['value' => '14.00000000', 'country_id' => $place]);
    $named8['place'] = [$reads($placed, $first, $place), $waiting()];

    // Past the budget: the product fits, a context over the whole catalogue does not.
    $db->setQuery("UPDATE `{$p}alfa_items_prices` SET value = 15, currency_id = {$second} WHERE item_id = {$owed}")->execute();
    $unmark($runIds);
    $unqueue();
    PriceDataLoader::forgetLoaded();
    (new ProjectionManager(policy: $policyOf(4)))->syncItem($owed);
    $named8['past'] = [$reads($owed, $second), \count($waiting()) > 0, $markedOf($runIds) === [$owed], $jobWaits()];
    // Another product meanwhile, its one price for everyone.
    $other = $runIds[12];
    $db->setQuery("UPDATE `{$p}alfa_items_prices` SET value = 16 WHERE item_id = {$other}")->execute();
    PriceDataLoader::forgetLoaded();
    (new ProjectionManager(policy: $policyOf(4)))->syncItem($other);
    $named8['other'] = [$reads($other, $second), \count($waiting()) > 0, $markedOf([$other])];

    // The two jobs, in the order the runner takes them: the contexts' (priority 50), then the catalogue's (30).
    $index = new PriceIndexSyncService();

    foreach ($waiting() as $context) {
        while ($index->prepareContextChunk(contextId: $context, limit: 200)['state'] === 'chunk') {
            continue;
        }
    }

    $named8['between'] = $reads($owed, $second);
    (new ProjectionManager())->syncItemsOrFail(itemIds: [$owed]);
    $named8['after'] = [$reads($owed, $second), $reads($owed, $first), (new PriceSetPrepareJob())->policy()->priority > (new CatalogueRebuildJob())->policy()->priority];

    // [WP9] A change of the whole catalogue, saved at three moments of a preparation under way.
    $whole = $runIds[5];
    $property = new \ReflectionProperty(PriceIndexSyncService::class, 'db');
    $rewrite = new \ReflectionMethod(PriceIndexSyncService::class, 'rewriteAsGenerations');
    // What a rule of the whole catalogue does when it is saved, its work left to the jobs.
    $changeAll = static function (int $item, int $value, ?PriceIndexSyncService $service = null) use ($db, $p, $rewrite): void {
        $db->setQuery("UPDATE `{$p}alfa_items_prices` SET value = {$value} WHERE item_id = {$item}")->execute();
        PriceDataLoader::forgetLoaded();
        $rewrite->invoke($service ?? new PriceIndexSyncService(policy: new PriceIndexWorkPolicy(rows: 1, seconds: 0.0)));
    };
    // A service on a second handle of the same connection, $meanwhile run once, before the first statement that holds
    // the words.
    $interrupted = static function (string $words, callable $meanwhile, callable $work) use ($db, $property): mixed {
        $handle = clone $db;
        $service = new PriceIndexSyncService(policy: new PriceIndexWorkPolicy(rows: 1, seconds: 0.0));
        $property->setValue($service, $handle);
        $monitor = new class ($words, $meanwhile) implements QueryMonitorInterface {
            public bool $ran = false;

            public function __construct(private readonly string $words, private readonly \Closure $meanwhile)
            {
            }

            public function startQuery(string $sql, ?array $boundParams = null): void
            {
                if (!$this->ran && str_contains($sql, $this->words)) {
                    $this->ran = true;
                    ($this->meanwhile)();
                }
            }

            public function stopQuery(): void
            {
            }
        };

        try {
            $answer = ProcessSeam::monitored($handle, $monitor, static fn (): mixed => $work($service));
        } finally {
            // The connection is the process's: the second handle lets go of it, so its end does not close it.
            (new \ReflectionProperty(DatabaseDriver::class, 'connection'))->setValue($handle, null);
        }

        return $monitor->ran ? $answer : 'the statement was not met';
    };
    // The generation being prepared beside the one a guest of the first currency reads.
    $beside = static function () use ($db, $p, $first): int {
        $live = (int) (PriceIndexSyncService::readContext(context: PriceContext::forIndex(currencyId: $first, placeId: 0, usergroupId: 0))['context'] ?? 0);

        return (int) $db->setQuery("SELECT n.id FROM `{$p}alfa_price_contexts` AS n INNER JOIN `{$p}alfa_price_contexts` AS l ON l.id = {$live} AND l.currency_id = n.currency_id"
            . ' AND l.rule_place_id = n.rule_place_id AND l.price_place_id = n.price_place_id AND l.group_set_id = n.group_set_id AND l.user_id = n.user_id WHERE n.prepared_at IS NULL')->loadResult();
    };
    // Every context that waits, prepared to its end.
    $finish = static function () use ($waiting): void {
        $index = new PriceIndexSyncService();

        for ($round = 0; $waiting() !== [] && $round < 50; $round++) {
            foreach ($waiting() as $context) {
                $index->prepareContextChunk(contextId: $context, limit: 200);
            }
        }
    };
    $published = (new PriceIndexSyncService())->publishedItemCount();
    $of = static fn (array $answer): array => [$answer['state'], $answer['written'], $answer['through']];
    $raced = [];

    // Between a chunk's checkpoint and its products' locks.
    $changeAll($whole, 10);
    $context = $beside();
    (new PriceIndexSyncService())->prepareContextChunk(contextId: $context, limit: 20);
    $raced['chunk'] = $interrupted('GET_LOCK', static fn () => $changeAll($whole, 21), static fn (PriceIndexSyncService $service): array => $of($service->prepareContextChunk(contextId: $context, limit: 20)));
    $finish();
    $raced['chunk price'] = $reads($whole, $first);

    // Between the last product and the mark.
    $changeAll($whole, 21);
    $context = $beside();
    (new PriceIndexSyncService())->prepareContextChunk(contextId: $context, limit: $published);
    $raced['mark'] = $interrupted('group_list', static fn () => $changeAll($whole, 22), static fn (PriceIndexSyncService $service): array => $of($service->prepareContextChunk(contextId: $context, limit: $published)));
    $finish();
    $raced['mark price'] = $reads($whole, $first);

    // Between a change's reading of the live contexts and their next generation: those under way, every product walked
    // before the change, end and switch.
    $changeAll($whole, 22);

    foreach ($waiting() as $context) {
        (new PriceIndexSyncService())->prepareContextChunk(contextId: $context, limit: $published);
    }

    $raced['switch'] = $interrupted('priced_at_place_id', $finish, static function (PriceIndexSyncService $service) use ($changeAll, $whole, $waiting): bool {
        $changeAll($whole, 23, $service);

        return $waiting() !== [];
    });
    $finish();
    $raced['switch price'] = $reads($whole, $first);

    $result = ['ground' => $ground, 'raced' => $raced, 'named' => $named8, 'reach' => $reach, 'fit' => $fit, 'manager' => $manager, 'before' => $before5, 'rule' => $rule, 'deadline' => $deadline, 'three' => $three, 'last' => $runIds[50]];
} catch (\Throwable $e) {
    $result = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()];
} finally {
    ProcessSeam::unseal();
    PriceDataLoader::forgetLoaded();
}

if (isset($result['error'])) {
    $check('the fixtures and the readings', $result, 'readings');
} else {
    $three = $result['three'];

    echo "\nthe ground\n";
    $check('[WP0] the run\'s 51 products are the catalogue, in one context, no rule of the shop\'s; the standard budget fits it in each context the arms ask for, four units a context fit a product and not it',
        $result['ground'], ['published' => 51, 'contexts' => 1, 'rules' => 0, 'within' => true, 'past' => [true, false]]);

    echo "\nthe reach\n";
    $check('[WP2] ★ within three units the three products are read', $result['reach']['within'], $three);
    $check('[WP2] ★ within two they are answered as too large, and the probe alone marks nothing', [$result['reach']['past'], $result['reach']['marked']], [null, []]);

    echo "\nthe fit\n";
    $check('[WP3] three products with no variant fit three units, not two', $result['fit']['before'], [true, false]);
    $check('[WP3] ★ a variant with its own price row is a unit: four, counted no further than asked', [$result['fit']['units'], $result['fit']['limited']], [4, 2]);
    $check('[WP3] ★ so the three fit four units and no longer three', $result['fit']['after'], [true, false]);

    echo "\nthe projection manager\n";
    $check('[WP4] ★ within the budget the reach is rebuilt now: rows written, marks cleared, answered so', $result['manager']['within'], ['answer' => true, 'rows' => true, 'marked' => []]);
    $check('[WP4] ★ past it every product is marked by the condition, the catalogue job waits, no row is written now, and the work is answered as left',
        $result['manager']['past'], ['answer' => false, 'rows' => 0, 'marked' => $three, 'job' => true]);

    echo "\nbefore a delete\n";
    $check('[WP5] ★ within the budget the reach is read and nothing is marked', $result['before']['within'], ['read' => $three, 'marked' => []]);
    $check('[WP5] ★ past it nothing is read, every product is marked before the change, and the rebuild after it enqueues the job and writes nothing',
        $result['before']['past'], ['read' => null, 'marked' => $three, 'rebuilt' => false, 'rows' => 0, 'job' => true]);

    echo "\na rule's change\n";
    $check('[WP6] the discount\'s scope is the three products it names in the category', $result['rule']['scope'], $three);
    $check('[WP6] ★ within the budget the three are written now, nothing pending, nothing marked', $result['rule']['within'], [3, false, true, []]);
    $check('[WP6] ★ past it none is written now, all three are marked, and the operator is told the background work follows, as information',
        $result['rule']['past'], [0, true, true, 0, $three, Text::_('COM_ALFA_PRICE_SYNC_BACKGROUND'), 'info']);

    echo "\nthe seconds\n";
    $check('[WP7] ★ past its deadline the write finishes the first chunk of 50 and leaves the 51st marked and owed', [$result['deadline']['written'], $result['deadline']['last']], [50, [0, [$result['last']]]]);
    $check('[WP7] the outcome counts the 50 and says the rest follow, by the policy', $result['deadline']['outcome'], [50, true, true]);

    echo "\na price that names a currency or a place for the first time\n";
    $check('[WP8] before it, a visitor of either currency reads the price for everyone', $result['named']['before'], [10.0, 10.0]);
    $check('[WP8] ★ a product changed to the first price in a currency: its visitors read it from the save on, and no context waits', $result['named']['changed'], [12.0, []]);
    $check('[WP8] ★ a new product whose price is the first in a currency: the same', $result['named']['new'], [13.0, []]);
    $check('[WP8] ★ a new product whose price is the first to name a place: the same for a visitor there', $result['named']['place'], [14.0, []]);
    $check('[WP8] ★ past the budget its visitors keep the price they read while the context waits, and the product alone is marked, the catalogue job waiting', $result['named']['past'], [10.0, true, true, true]);
    $check('[WP8] ★ another product saved meanwhile, whose own price names nothing new, is written in its request and owes nothing', $result['named']['other'], [16.0, true, []]);
    $check('[WP8] ★ and the new price is read once the context is prepared, before and after the catalogue job, which the runner takes after it; the other currency no longer reads one', [$result['named']['between'], $result['named']['after']], [15.0, [15.0, null, true]]);

    echo "\na change of the whole catalogue saved while a context is being prepared\n";
    $check('[WP9] ★ between a chunk\'s checkpoint and its writing: the chunk writes nothing, the walk starts from the first product', $result['raced']['chunk'], ['chunk', 0, 0]);
    $check('[WP9] ★ and the product\'s price is the new one once it ends', $result['raced']['chunk price'], 21.0);
    $check('[WP9] ★ between the last product and the mark: not marked prepared, more to come', $result['raced']['mark'], ['chunk', 0, 0]);
    $check('[WP9] ★ and the product\'s price is the new one once it ends', $result['raced']['mark price'], 22.0);
    $check('[WP9] ★ a generation that switched live as the change began is started again, and the price is the new one', [$result['raced']['switch'], $result['raced']['switch price']], [true, 23.0]);
}

// [T1] The run's products, by the ids it knows, in every table that references them, then every table as it was.
$after = $census();
$moved = array_filter($before, static fn (int $count, string $table): bool => ($after[$table] ?? null) !== $count, ARRAY_FILTER_USE_BOTH);
$columns = [];

foreach ($oracle->setQuery("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE '" . $like . "%' AND COLUMN_NAME IN ('id', 'item_id', 'id_item')")->loadRowList() ?: [] as [$table, $column]) {
    $columns[$table][] = $column;
}

$outlived = [];

foreach (array_keys($moved) as $table) {
    if ($runIds === []) {
        break;
    }

    $where = [];

    foreach ($columns[$table] ?? [] as $column) {
        if ($column !== 'id' || $table === $p . 'alfa_items') {
            $where[] = "`{$column}` IN (" . implode(',', $runIds) . ')';
        }
    }

    if ($where === []) {
        continue;
    }

    $found = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$table}` WHERE " . implode(' OR ', $where))->loadResult();

    if ($found > 0) {
        $outlived[$table] = $found;
    }
}

$check('[T1] ★ nothing of the run is in the shop\'s tables, by the ids it knows (a row found is named, never removed: the shop\'s tables are not written)', $outlived, []);
// The tables the census leaves out (BackgroundTables), read by the run's products whether their count moved or not.
$check('[T1] no row of the run\'s products is in a table the shop writes on its own', BackgroundTables::rowsOf(db: $oracle, prefix: $p, ids: ['item_id' => $runIds, 'id_item' => $runIds]), []);
// Every other table as it was.
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no row of the shop\'s changed and nothing was written outside this process\'s copies', ProcessSeam::untouched(), []);

echo "\nprice work policy: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
