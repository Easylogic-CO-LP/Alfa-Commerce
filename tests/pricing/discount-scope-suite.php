<?php

/**
 * A DISCOUNT RULE REACHES THE PRODUCTS IT NAMES AND NEVER THE ONES IT, OR THE PRODUCT ITSELF, LEAVES OUT.
 *
 * A rule's scope gained a sixth part, its products: named, the rule reaches those alone within its categories and
 * manufacturers; none named, every product the other parts take in. Under Except, the rule names products and
 * categories it never reaches, and leaves new products out while they are new within the shop's days (Options >
 * General > Products) or days of its own. On the product, a switch takes it out of every rule, whatever the rules say;
 * a variant follows its product unless the Studio sets its own. The loader matches the rules, the collection applies
 * the product's switch, the calculator the variant's; the REST shape of every list is ids.
 *
 * Every arm runs on disposable fixtures of this run's own, written through the real models into this process's own
 * copies: products as the item screen saves them (two with their own New choice), rules through the discount model, a
 * tax through the tax model, variant rows and three creation dates by SQL. The rule tables are copies (harness
 * HeldRules, ProcessSeam), with the price contexts and the index the shop derives from them, and the shop's own
 * discounts are switched off there, so the engine prices the fixtures by the run's rules alone (a rule of the shop's
 * set to "only this" would otherwise be the one rule it applies); the catalogue is copies too (harness HeldCatalogue).
 * The work is sealed (ProcessSeam::seal()): a save that reaches a table no copy holds is refused and named. Nothing of
 * the shop's is written, not for a moment, and nothing is rolled back; the copies go with the connection.
 *
 *   [SC1] ★ a rule naming products reaches the named product and not another of its category.
 *   [SC2] ★ a product the rule excludes, and a product in a category it excludes, are not reached; the others are.
 *   [SC3] ★ a product whose switch excludes it is reached by no rule; the rules matched to it are still kept for a
 *         variant that takes them on its own, and a variant set to excluded takes none.
 *   [SC4] ★ a rule that leaves new products out for its own days does not reach a product made today and reaches one
 *         made thirty days ago; one that uses the shop's days follows the shop's setting, and 0 days leaves out only a
 *         product always new. A product's own New choice stands for both: always new (made thirty days ago) is left out,
 *         never new (made today) is reached.
 *   [SC5] NewProducts judges the product's own choice first, then the date, the days and the counted-from setting;
 *         the table refuses a rule with its own days and none given.
 *   [SC6] the product list field reads ids, rows and JSON alike, a row naming the whole product or one of its
 *         variants; the saved rule answers its two product lists as units {item_id, combination_id}.
 *   [SC7] ★ deleting the only product a rule names is refused, naming the rule.
 *   [SC8] (needs a prepared price index context) the product's index periods end where the rule's days end; a
 *         product never new, made today, has no period ending there and its price takes both rules now; a product
 *         always new takes neither.
 *   [SC10] (needs a prepared price index context) ★ the index records beside each price the rules that gave it, period
 *         by period (none for a product excluded, none for a product whose own sale stands in for the rules), and the
 *         storefront list narrowed to a rule holds exactly the products whose price comes from it now, its count the
 *         same; the REST catalogue reads the same filter.
 *   [SC12] (needs a prepared price index context) ★ a customer whose own prices are not in the index yet (a group a
 *         rule names that had no context, then one waiting for its preparation) is not ready: the list sorted by price
 *         falls back to its default order, a filter by price or by discount rule lists nothing, each saying so, a
 *         plain list says nothing, and the price range is not given; once the context is live the customer is ready
 *         and the list sorts by price again.
 *   [SC9] ★ the prices editor's preview of a variant's row (its Studio) takes the rules the variant takes, as the engine
 *         prices it: by its own switch as stored, or by the choice its Studio holds now; its after-discounts figure is
 *         what the shop charges the variant; a combination of another product, and an unknown choice, are refused.
 *   [SC11] ★ a rule naming a product under Products and under Except: products, and a rule naming a category under
 *         Categories and under Except: categories, are saved, each with the one warning that names it and says the
 *         exception wins; the reach leaves out the product, and the products of the category, and keeps the rest.
 *   [SC13] ★ a rule naming one variant of a product takes that variant alone: the engine prices it by that rule,
 *         and the product itself and the other variant keep theirs; a rule naming the product whole and excepting its
 *         second variant takes the product and the first variant and leaves the second as it was; each unit is charged
 *         the same on the index's path and the cart's. A variant either list names, or whose own Discount rules switch
 *         is set, is priced apart from its product:
 *         (with a prepared price index context) it has a row of its own in the index, the index records each rule
 *         beside the unit it priced, and the card's price combination is the variant it opens on (the variants are
 *         made of the values of a choice field of the run, so the card resolves one).
 *   [SC14] ★ the reach counts the product for both rules, and the Reach list names the variant each takes alone or
 *         leaves out, by its values' names as the rule's variant picker shows it; two rules stack on the product only
 *         through a unit both take in; the saved rule answers its units; a variant under Products while Except:
 *         products names it is saved with the warning that names the product and the variant, reaches nothing and
 *         counts the product as excluded by the rule; a variant that is not the product's is refused, naming it.
 *   [SC15] ★ a variant a rule names alone is not removed from under it, naming the rule; a variant a rule only leaves
 *         out, or names beside another product, is removed, its rows going with it and the rule's other rows staying.
 *   [SC16] ★ a save of the Options that changes what makes a product new (A product counts as new for, Counted from)
 *         owes the catalogue job the products whose prices it moves, as System - Alfa Commerce Sync follows the save:
 *         the shop's days, the product made today and not the one made thirty days ago; the date they are counted
 *         from, under the rule on days of its own, also the product made thirty days ago and published today; never a
 *         product with its own New choice. A save that changes neither, the shop's days while only a rule on days of
 *         its own leaves new products out, and any change while no rule does, owe nothing.
 *   [SC17] ★ the base of a fixed-amount price change (Options, Price adjustments apply to) feeds no stored price, so a
 *         save of it owes the price index nothing and Reset to default asks for no rebuild: under a tax, the index's
 *         figures of a product and of its two variants adjusting it by 5, one on the net price and one on the final
 *         price, are the same under either setting, the two variants apart from each other; a price change with no
 *         base of its own (an extension's) follows the setting, priced live; the price rows' base column takes no
 *         other value and no adjust row of the shop is without one; Reset to default no longer warns.
 *   [RR1] ★ the reach the Reach list, the reach check, the price check and the product list's rule filter count by
 *         (RuleReach) reads the rule's products: the rule naming one product reaches that one alone, its live Reach
 *         count says one, and the product list filtered to the rule lists it alone.
 *   [RR2] ★ the reach leaves out the product the rule excludes and the product in a category it excludes.
 *   [RR3] ★ the reach leaves out the product whose own switch takes it out of every rule when no variant of it takes
 *         them on its own, and counts the one with a variant set to take them, as the engine prices that variant.
 *   [RR4] ★ the reach follows the rule's new-products choice: its own days, and the shop's days at none and at ten;
 *         and the product's own New choice: always new left out, never new reached.
 *   [RR5] ★ for every rule and product of the run the reach says what the engine applied to some unit of the product
 *         (itself, or a published variant by its own switch), on the product side alone and for the anonymous visitor.
 *   [RR6] the reach check's stack counts name only rules that reach the same product (read when every rule is
 *         compared).
 *   [MG1] ★ a per-language key of a field the form does not translate is not recovered from the post, every other
 *         undeclared key still is; a discount saved with a stray alias_<lang> and foo_<lang> saves its name and
 *         gives its language table no column; a product saves its name and its alias per language.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables: the runner's queue and rows, the bells, the price
 *         index, its contexts and their sets, Joomla's logs), where no row of the run's products, rules, rules'
 *         reach, or price context and its set is left; the read of the context and its set finds them in this
 *         process's copies (harness HeldRules); no row of the shop's changed (ProcessSeam::untouched()).
 *
 * Fixtures: products and rules of this run's own in two published categories of the run's own, all in the copies.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/pricing/discount-scope-suite.php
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

use Alfa\Component\Alfa\Administrator\Field\AlfapricesField;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper as Multilingual;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Maintenance\ResetToDefault;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountExclusions;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountReach;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountUnits;
use Alfa\Component\Alfa\Administrator\Service\Pricing\RuleReach;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\CatalogueRebuildJob;
use Alfa\Component\Alfa\Site\Helper\PriceUnits;
use Alfa\Component\Alfa\Site\Service\Catalog\NewProducts;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceCalculator;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContribution;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceResult;
use Alfa\Component\Alfa\Site\Service\Pricing\VariantSelection;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldRules.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnCatalogue.php';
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

echo "A discount rule reaches the products it names and never the ones left out\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$before = $census();
// The rules, this process's own copies from here, the shop's switched off there: the arms judge the run's rules.
HeldRules::engage($db, 'discount');
HeldRules::quiet('discount');
// The tax rules ([SC17] saves one) and the catalogue in this process's copies too; then the seal.
HeldRules::engage($db, 'tax');
HeldCatalogue::engage($db);
ProcessSeam::seal();

$runSuperUser = OwnShop::superUser($db, 'discount-scope');

$super = $runSuperUser;
$operator = new User($super);
$operator->setParam('timezone', 'Europe/Athens');
$app->loadIdentity($operator);

// [SC5] the pure judgements first.
echo "\nwhat makes a product new\n";
$clock = '2026-12-15 12:00:00';
$check('[SC5] a product made ten days ago is new for thirty days', NewProducts::isNew('2026-12-05 12:00:00', null, 30, $clock, NewProducts::FROM_CREATED), true);
$check('[SC5] and not for seven', NewProducts::isNew('2026-12-05 12:00:00', null, 7, $clock, NewProducts::FROM_CREATED), false);
$check('[SC5] it stops being new at its date plus the days', NewProducts::until('2026-12-05 12:00:00', null, 7, NewProducts::FROM_CREATED), '2026-12-12 12:00:00');
$check('[SC5] counted from publishing, the publish-up date rules; without one the day it was made', [NewProducts::isNew('2026-11-01 00:00:00', '2026-12-14 00:00:00', 7, $clock, NewProducts::FROM_PUBLISHED), NewProducts::isNew('2026-12-10 00:00:00', null, 7, $clock, NewProducts::FROM_PUBLISHED)], [true, true]);
$check('[SC5] no date, or no days, is never new', [NewProducts::isNew(null, null, 30, $clock), NewProducts::isNew('2026-12-14 00:00:00', null, 0, $clock)], [false, false]);
$check('[SC5] a product whose date has not come is not new yet', NewProducts::isNew('2026-12-20 00:00:00', null, 7, $clock, NewProducts::FROM_CREATED), false);
$check('[SC5] ★ a product that chose always is new however old, with no date and at no days; one that chose never is not new the day it was made',
    [NewProducts::isNew('2026-01-01 00:00:00', null, 7, $clock, NewProducts::FROM_CREATED, '1'), NewProducts::isNew(null, null, 0, $clock, null, 1), NewProducts::isNew('2026-12-15 11:00:00', null, 30, $clock, NewProducts::FROM_CREATED, '0')],
    [true, true, false]);
$check('[SC5] an empty or unknown choice is as the shop', [NewProducts::isNew('2026-12-05 12:00:00', null, 30, $clock, NewProducts::FROM_CREATED, ''), NewProducts::isNew('2026-12-05 12:00:00', null, 7, $clock, NewProducts::FROM_CREATED, '2')], [true, false]);
$check('[SC5] a product that chose never stops being new, nor starts', [NewProducts::until('2026-12-05 12:00:00', null, 7, NewProducts::FROM_CREATED, 1), NewProducts::until('2026-12-05 12:00:00', null, 7, NewProducts::FROM_CREATED, 0)], [null, null]);

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$table = $factory->createTable('Discount', 'Administrator');
$table->bind(['value' => '10', 'is_amount' => 0, 'new_products' => 2, 'new_days' => 0]);
$check('[SC5] the table refuses a rule with its own days and none given', [$table->check(), $table->getError()], [false, \Joomla\CMS\Language\Text::_('COM_ALFA_ERROR_DISCOUNT_NEW_DAYS')]);
$table = $factory->createTable('Discount', 'Administrator');
$table->bind(['value' => '10', 'is_amount' => 0, 'new_products' => 1, 'new_days' => 9]);
$check('[SC5] a rule on the shop\'s days keeps no days of its own', [$table->check(), (int) $table->new_days], [true, 0]);

echo "\nthe language keys a save takes\n";
$defaultKey = MultilingualHelper::normaliseTag(tag: MultilingualHelper::getDefaultLanguageTag());
$guardForm = \Joomla\CMS\Form\Form::getInstance('com_alfa.discount.guard', JPATH_ADMINISTRATOR . '/components/com_alfa/forms/discount.xml', ['control' => 'jform']);
$merged = Multilingual::mergeValidatedFormData(
    ['value' => '10'],
    ['value' => '10', 'name_' . $defaultKey => 'kept', 'name_customer_' . $defaultKey => 'kept too', 'alias_' . $defaultKey => 'stray', 'foo_' . $defaultKey => 'stray', 'grid_note' => 'kept'],
    $guardForm,
);
$check('[MG1] ★ the form\'s translated fields are recovered, a language key of any other field is dropped, another undeclared key is kept',
    [isset($merged['name_' . $defaultKey]), isset($merged['name_customer_' . $defaultKey]), isset($merged['alias_' . $defaultKey]), isset($merged['foo_' . $defaultKey]), isset($merged['grid_note'])],
    [true, true, false, false, true]);
$check('[MG1] the declared fields of the discount table carry no alias; the product table does', [\in_array('alias', Multilingual::declaredFields('#__alfa_discounts') ?? [], true), \in_array('alias', Multilingual::declaredFields('#__alfa_items') ?? [], true), Multilingual::declaredFields('#__alfa_nothing_here')], [false, true, null]);

echo "\nthe product list field\n";
$whole = static fn (int $id): array => ['item_id' => $id, 'combination_id' => null];
$check('[SC6] the field reads ids, rows, objects and JSON alike, each unit once, a row with a variant apart from its whole product, nothing for a row left empty',
    [
        DiscountUnits::parse([5, '7', ['item_id' => 9], (object) ['item_id' => 11], 'x', ['item_id' => 0], 5, ['item_id' => 9, 'combination_id' => '3'], ['item_id' => 9, 'combination_id' => '']]),
        DiscountUnits::parse('[3, {"item_id": 4, "combination_id": 8}]'),
        DiscountUnits::parse(''),
    ],
    [[$whole(5), $whole(7), $whole(9), $whole(11), ['item_id' => 9, 'combination_id' => 3]], [$whole(3), ['item_id' => 4, 'combination_id' => 8]], []]);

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

// A rule has a name in each language and no alias: the language schema follows the keys posted, so an alias key would
// ask for a column the rule's tables do not have.
$ruleNamed = static function (string $base) use ($tags): array {
    $data = [];

    foreach ($tags as $tag) {
        $data['name_' . MultilingualHelper::normaliseTag(tag: (string) $tag)] = $base;
    }

    return $data;
};

$itemModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
$itemController = $factory->createController('Item', 'Administrator', [], $app, $app->getInput());
$hook = new \ReflectionMethod($itemController, 'preSaveHook');
$run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
$now = ActiveDateCondition::now();
// The two published categories the fixtures live in, the run's own, in the copies (harness OwnCatalogue).
$catA = OwnCatalogue::category($db, name: 'DS category a ' . $run);
$catB = OwnCatalogue::category($db, name: 'DS category b ' . $run);

// The ids of the run's products and rules, by the column that names them: what [T1] looks for in the shop's tables.
$runIds = ['item_id' => [], 'discount_id' => []];
// The price context of the run's own and its set of groups [SC12], in tables the census leaves out (BackgroundTables),
// by their ids: [T1] reads them in this process's copies, where they are, and in the shop's tables, where they must
// not be.
/** @var array<string, list<int>> $runContext */
$runContext = ['alfa_price_group_sets' => [], 'alfa_price_contexts' => []];
$contextRows = static function (\Joomla\Database\DatabaseInterface $on) use ($p, &$runContext): array {
    $found = [];

    foreach (array_filter($runContext) as $table => $ids) {
        $count = (int) $on->setQuery("SELECT COUNT(*) FROM `{$p}{$table}` WHERE id IN (" . implode(',', array_map('intval', $ids)) . ')')->loadResult();

        if ($count > 0) {
            $found[$p . $table] = $count;
        }
    }

    return $found;
};
$contextHeld = [];

$saveItem = static function (array $data) use ($app, $itemModel, $itemController, $hook, &$runIds): int {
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

    $id = (int) $itemModel->getState('item.id');
    $runIds['item_id'][] = $id;

    return $id;
};

$product = static function (string $tag, int $category, int $rules = 1, string $sale = '', array $more = []) use ($saveItem, $named, $run): int {
    return $saveItem($more + [
        'id' => 0, 'state' => 1, 'sku' => 'DS-' . strtoupper($run) . '-' . $tag,
        'id_category_default' => $category, 'categories' => [$category], 'manufacturers' => [],
        'discount_rules' => $rules,
        'prices' => [[
            'id' => 0, 'value' => '100.00000000', 'override_value' => $sale, 'override_type' => 'start', 'price_status' => '1',
            'country_id' => 0, 'usergroup_id' => 0, 'user_id' => 0, 'currency_id' => 0, 'quantity_start' => '', 'quantity_end' => '',
            'publish_up' => '', 'publish_down' => '',
        ]],
    ] + $named('DS disposable ' . $tag . ' ' . $run, 'ds-disposable-' . $tag . '-' . $run));
};

$saveRule = static function (array $data) use ($app, $factory, $ruleNamed, $run, &$runIds): int {
    $data += ['id' => 0, 'state' => 1, 'is_amount' => 0, 'behavior' => 1, 'apply_before_tax' => 1, 'manufacturers' => [0], 'places' => [0], 'usergroups' => [0], 'users' => [0]]
        + $ruleNamed('DS disposable rule ' . ($data['tag'] ?? '') . ' ' . $run);
    unset($data['tag']);
    $app->getInput()->post->set('jform', $data);
    $model = $factory->createModel('Discount', 'Administrator', ['ignore_request' => true]);

    if (!$model->save($data)) {
        throw new \RuntimeException('discount save refused: ' . $model->getError());
    }

    $id = (int) $model->getState('discount.id');
    $runIds['discount_id'][] = $id;

    return $id;
};

$params = ComponentHelper::getParams('com_alfa');
$shopDaysBefore = $params->get(NewProducts::PARAM_DAYS);
$shopFromBefore = $params->get(NewProducts::PARAM_FROM);
$adjustBaseBefore = $params->get('combination_adjust_target');
$result = ['error' => 'not run'];

try {
    $params->set(NewProducts::PARAM_DAYS, 0);
    $params->set(NewProducts::PARAM_FROM, NewProducts::FROM_CREATED);

    $pIn = $product('in', $catA);
    $pOut = $product('out', $catA);
    $pExcl = $product('excl', $catA);
    $pCatExcl = $product('catexcl', $catB);
    $pSwitch = $product('switch', $catA, 0);
    // A product switched out of every rule with no variant: no unit of it takes them.
    $pOff = $product('off', $catA, 0);
    $pNew = $product('new', $catA);
    $pOld = $product('old', $catA);
    // A product of category A with its own sale: the sale stands in for every rule.
    $pSale = $product('sale', $catA, 1, '80.00000000');
    // Two products with their own New choice, saved as the Labels tab saves it: always new (made thirty days ago,
    // below), and never new (made today).
    $pAlways = $product('always', $catA, 1, '', ['new_label' => '1']);
    $pNever = $product('never', $catA, 1, '', ['new_label' => '0']);

    // A product made thirty days ago, and a variant of the excluded product that takes the rules on its own and one
    // that takes none.
    $db->setQuery("UPDATE `{$p}alfa_items` SET created = " . $db->quote(gmdate('Y-m-d H:i:s', strtotime($now . ' UTC') - 30 * 86400)) . " WHERE id IN ({$pOld}, {$pAlways})")->execute();
    $db->setQuery("INSERT INTO `{$p}alfa_item_combinations` (item_id, signature, sku, state, discount_rules) VALUES ({$pSwitch}, 'ds-{$run}-a', 'DS-{$run}-VA', 1, 1), ({$pSwitch}, 'ds-{$run}-b', 'DS-{$run}-VB', 1, 0)")->execute();
    [$vApply, $vExcluded] = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_item_combinations` WHERE item_id = {$pSwitch} ORDER BY id")->loadColumn());

    $d1 = $saveRule(['tag' => 'D1', 'value' => '10', 'categories' => [$catA], 'items' => [$pIn]]);
    $d2 = $saveRule(['tag' => 'D2', 'value' => '20', 'categories' => [$catA, $catB], 'excluded_items' => [$pExcl], 'excluded_categories' => [$catB]]);
    $d3 = $saveRule(['tag' => 'D3', 'value' => '5', 'categories' => [$catA], 'new_products' => 2, 'new_days' => 7]);
    $d4 = $saveRule(['tag' => 'D4', 'value' => '7', 'categories' => [$catA], 'new_products' => 1]);

    // [MG1] a rule saved with stray language keys: saved, named, and no column made of them; a product keeps its alias.
    $gStray = $saveRule(['tag' => 'G', 'value' => '1', 'categories' => [$catA], 'alias_' . $defaultKey => 'stray-alias', 'foo_' . $defaultKey => 'stray']);
    $ruleColumns = $db->setQuery('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $db->quote($p . 'alfa_discounts_' . $defaultKey))->loadColumn() ?: [];
    $guard = [
        'saved' => $gStray > 0,
        'name' => $db->setQuery("SELECT name FROM `{$p}alfa_discounts_{$defaultKey}` WHERE id_discount = {$gStray}")->loadResult(),
        'columns' => [\in_array('alias', $ruleColumns, true), \in_array('foo', $ruleColumns, true)],
        'product' => $db->setQuery("SELECT name, alias FROM `{$p}alfa_items_{$defaultKey}` WHERE id_item = {$pIn}")->loadAssoc(),
    ];

    echo "fixture ids: items={$pIn},{$pOut},{$pExcl},{$pCatExcl},{$pSwitch},{$pOff},{$pNew},{$pOld},{$pAlways},{$pNever} variants={$vApply},{$vExcluded} discounts={$d1},{$d2},{$d3},{$d4},{$gStray} (inside the rolled-back transaction)\n";

    $context = PriceContext::forIndex(currencyId: Currency::getDefault()->getId(), placeId: 0, usergroupId: 0)->withCustomer(customer: new User());
    $items = [$pIn, $pOut, $pExcl, $pCatExcl, $pSwitch, $pOff, $pNew, $pOld, $pAlways, $pNever];

    /** The rules of this run matched to a product by their scope and exclusions, after the product's switch, and
     *  applied to some unit of it: itself, or a published variant by its own switch. */
    $matched = static function (int $itemId, array $mine) use ($context, $items, $db, $p): array {
        PriceDataLoader::forgetLoaded();
        $data = (new PriceDataLoader())->loadBatch($items, $context);
        $ids = static fn (array $rows): array => array_values(array_intersect(array_map(static fn (object $row): int => (int) $row->id, $rows), $mine));
        $units = $ids($data->getDiscountsFor($itemId));

        foreach ($db->setQuery("SELECT id, discount_rules FROM `{$p}alfa_item_combinations` WHERE item_id = {$itemId} AND state = 1")->loadObjectList() ?: [] as $variant) {
            $units = array_merge($units, $ids($data->getUnitDiscountsFor($itemId, $variant->discount_rules === null ? null : (int) $variant->discount_rules, (int) $variant->id)));
        }

        return ['rules' => $ids($data->getRuleDiscountsFor($itemId)), 'applied' => $ids($data->getDiscountsFor($itemId)), 'apply' => $data->rulesApplyFor($itemId), 'units' => array_values(array_unique($units))];
    };
    $mine = [$d1, $d2, $d3, $d4];

    $reach = [];

    foreach (['in' => $pIn, 'out' => $pOut, 'excl' => $pExcl, 'catexcl' => $pCatExcl, 'switch' => $pSwitch, 'off' => $pOff, 'new' => $pNew, 'old' => $pOld, 'always' => $pAlways, 'never' => $pNever] as $name => $id) {
        $reach[$name] = $matched($id, $mine);
    }

    // The reach as the Reach card, the price check and the product list's rule filter count it: the product side
    // alone, and with the anonymous visitor's side.
    $reaches = static fn (int $ruleId, int $itemId, bool $visitor = false): bool => (int) $db->setQuery(
        'SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_items', 'a') . ' WHERE ' . $db->quoteName('a.id') . ' = ' . $itemId . ' AND '
        . ($visitor
            ? RuleReach::sql(kind: RuleReach::DISCOUNT, ruleId: (string) $ruleId, itemId: $db->quoteName('a.id'))
            : RuleReach::productSql(kind: RuleReach::DISCOUNT, ruleId: (string) $ruleId, itemId: $db->quoteName('a.id'))),
    )->loadResult() === 1;
    $counted = [];

    foreach (['d1' => $d1, 'd2' => $d2, 'd3' => $d3, 'd4' => $d4] as $ruleName => $ruleId) {
        foreach (['in' => $pIn, 'out' => $pOut, 'excl' => $pExcl, 'catexcl' => $pCatExcl, 'switch' => $pSwitch, 'off' => $pOff, 'new' => $pNew, 'old' => $pOld, 'always' => $pAlways, 'never' => $pNever] as $name => $id) {
            $counted[$ruleName][$name] = [
                'product' => $reaches($ruleId, $id),
                'visitor' => $reaches($ruleId, $id, true),
                'engine' => \in_array($ruleId, $reach[$name]['units'], true),
            ];
        }
    }

    // The live Reach count and the reach check of the rule naming one product, and the product list narrowed to that
    // rule: each read on its own, so one that cannot be read in a command-line run says so and the other arms still
    // stand.
    try {
        $reachService = new DiscountReach(db: $db);
        $reached = $reachService->count($d1);
        $card = $reachService->of($d1);
        $card = ['reaches' => $reached, 'more' => $card['more'] ?? null, 'exclusions' => $card['exclusions'] ?? null,
            'stacks' => array_column(array_values(array_filter($card['stacks'] ?? [], static fn (array $stack): bool => \in_array((int) $stack['id'], $mine, true))), 'count', 'id')];
    } catch (\Throwable $e) {
        $card = ['error' => \get_class($e) . ': ' . $e->getMessage()];
    }

    try {
        $listModel = $factory->createModel('Items', 'Administrator', ['ignore_request' => true]);
        $listModel->setState('filter.state', 1);
        $listModel->setState('filter.discount', $d1);
        $listModel->setState('list.ordering', 'a.id');
        $listModel->setState('list.direction', 'ASC');
        $listModel->setState('list.start', 0);
        $listModel->setState('list.limit', 0);
        $listed = array_map(static fn (object $row): int => (int) $row->id, $listModel->getItems() ?: []);
    } catch (\Throwable $e) {
        $listed = ['error' => \get_class($e) . ': ' . $e->getMessage()];
    }

    // [SC11] a product named in both lists of its kind, and a category named in both lists of its kind, each on a rule
    // of its own: saved, warned by name, the exception wins. The category's rule names no products, so what it reaches
    // is its categories' products alone. Saved after the card and the list above are read, so neither is among the
    // rules they count.
    $warningsOf = static function (array $rule) use ($app, $saveRule): array {
        $app->getMessageQueue(true);
        $id = $saveRule($rule);

        return ['id' => $id, 'warnings' => array_values(array_map(
            static fn (array $message): string => (string) $message['message'],
            array_filter($app->getMessageQueue(true), static fn (array $message): bool => ($message['type'] ?? '') === 'warning'),
        ))];
    };
    $warned = static fn (array $warnings, string $key): array => array_values(array_filter($warnings, static fn (string $warning): bool => str_starts_with($warning, (string) strstr(\Joomla\CMS\Language\Text::_($key), '%s', true))));
    $byProducts = $warningsOf(['tag' => 'D5', 'value' => '3', 'categories' => [$catA], 'items' => [$pIn, $pOut], 'excluded_items' => [$pOut]]);
    $byCategories = $warningsOf(['tag' => 'D6', 'value' => '3', 'categories' => [$catA, $catB], 'excluded_categories' => [$catB]]);
    $clash = [
        'saved' => [$byProducts['id'] > 0, $byCategories['id'] > 0],
        'products' => $warned($byProducts['warnings'], 'COM_ALFA_DISCOUNT_SCOPE_CLASH_PRODUCTS'),
        'categories' => $warned($byCategories['warnings'], 'COM_ALFA_DISCOUNT_SCOPE_CLASH_CATEGORIES'),
        'unwarned' => [\count($warned($byProducts['warnings'], 'COM_ALFA_DISCOUNT_SCOPE_CLASH_CATEGORIES')), \count($warned($byCategories['warnings'], 'COM_ALFA_DISCOUNT_SCOPE_CLASH_PRODUCTS'))],
        // The warning is markup: a name is in it as HTML text.
        'category' => htmlspecialchars(MultilingualHelper::getTranslatedValue(id: $catB, tableName: '#__alfa_categories', primaryColumnName: 'id_category', field: 'name'), ENT_QUOTES, 'UTF-8'),
        'reachProducts' => [$reaches($byProducts['id'], $pIn), $reaches($byProducts['id'], $pOut)],
        'reachCategories' => [$reaches($byCategories['id'], $pIn), $reaches($byCategories['id'], $pCatExcl)],
    ];

    // The shop's days: ten, then none.
    $params->set(NewProducts::PARAM_DAYS, 10);
    $shopTen = ['new' => $matched($pNew, [$d4]), 'old' => $matched($pOld, [$d4]), 'counted' => [$reaches($d4, $pNew), $reaches($d4, $pOld)],
        'always' => $matched($pAlways, [$d4]), 'never' => $matched($pNever, [$d4]), 'chose' => [$reaches($d4, $pAlways), $reaches($d4, $pNever)]];
    $params->set(NewProducts::PARAM_DAYS, 0);

    // The variants: one takes the rules on its own, one takes none, while the product takes none.
    PriceDataLoader::forgetLoaded();
    $loader = new PriceDataLoader();
    $switches = [$loader->combinationDiscountSwitch($vApply), $loader->combinationDiscountSwitch($vExcluded), $loader->combinationDiscountSwitch(0)];
    $units = (new PriceCalculator())->calculateUnits([$pSwitch => [0, $vApply, $vExcluded]], 1, $context);
    $appliedIds = static fn ($result): array => array_values(array_intersect(array_map(static fn ($d): int => (int) $d->id, $result->getDiscounts()->getApplied()), $mine));
    $variants = ['product' => $appliedIds($units[$pSwitch][0]), 'apply' => $appliedIds($units[$pSwitch][$vApply]), 'excluded' => $appliedIds($units[$pSwitch][$vExcluded])];

    // The saved rule, as the form and the REST resource read it.
    $saved = $factory->createModel('Discount', 'Administrator', ['ignore_request' => true])->getItem($d2);
    $savedShape = ['items' => $saved->items, 'excluded_items' => $saved->excluded_items, 'excluded_categories' => $saved->excluded_categories, 'new' => [(int) $saved->new_products, (int) $saved->new_days]];
    $savedD3 = $factory->createModel('Discount', 'Administrator', ['ignore_request' => true])->getItem($d3);

    // [SC7] the only product D1 names cannot be deleted under it.
    $deleteModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $pks = [$pIn];
    $deleted = $deleteModel->delete($pks);
    $deleteError = (string) $deleteModel->getError();
    $stillThere = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items` WHERE id = {$pIn}")->loadResult();

    // [SC8] the index periods of the product made today end where D3's seven days end; the two products with their own
    // New choice: whether a period of theirs ends there, and the run's new-products rules beside their price now.
    $read = PriceIndexSyncService::readContext(context: $context);
    $edge = null;

    if ($read !== null) {
        (new PriceIndexSyncService())->syncItems([$pNew, $pAlways, $pNever]);
        $indexContext = (int) $read['context'];
        $created = (string) $db->setQuery("SELECT created FROM `{$p}alfa_items` WHERE id = {$pNew}")->loadResult();
        $edge = [
            'until' => $db->setQuery("SELECT valid_until FROM `{$p}alfa_items_price_index` WHERE context_id = {$indexContext} AND item_id = {$pNew} AND combination_id = 0 ORDER BY valid_from", 0, 1)->loadResult(),
            'expected' => NewProducts::until($created, null, 7, NewProducts::FROM_CREATED),
        ];
        $at = $db->quote(ActiveDateCondition::now());

        foreach (['always' => $pAlways, 'never' => $pNever] as $name => $id) {
            $sevenDays = NewProducts::until((string) $db->setQuery("SELECT created FROM `{$p}alfa_items` WHERE id = {$id}")->loadResult(), null, 7, NewProducts::FROM_CREATED);
            $ends = $db->setQuery("SELECT valid_until FROM `{$p}alfa_items_price_index` WHERE context_id = {$indexContext} AND item_id = {$id} AND combination_id = 0 AND valid_until IS NOT NULL")->loadColumn() ?: [];
            $rulesNow = $db->setQuery(
                "SELECT d.discount_id FROM `{$p}alfa_items_price_index_discounts` d"
                . " INNER JOIN `{$p}alfa_items_price_index` i ON i.context_id = d.context_id AND i.item_id = d.item_id AND i.combination_id = d.combination_id AND i.valid_from = d.valid_from"
                . " WHERE d.context_id = {$indexContext} AND d.item_id = {$id} AND d.combination_id = 0"
                . " AND i.valid_from <= {$at} AND (i.valid_until IS NULL OR i.valid_until > {$at}) ORDER BY d.discount_id",
            )->loadColumn() ?: [];
            $edge[$name] = ['endsAtSeven' => \in_array($sevenDays, $ends, true), 'rules' => array_values(array_intersect(array_map('intval', $rulesNow), [$d3, $d4]))];
        }
    }

    // [SC10] The rules beside each price, and the storefront list narrowed to a rule: this run's products of category A
    // written into the index now (the one excluded by its switch and the one with its own sale among them), read in the
    // context the storefront reads for this process's visitor.
    $visitor = PriceIndexSyncService::readContext(context: PriceContext::fromSession());
    $byRule = null;

    if ($visitor !== null) {
        $written = [$pIn, $pOut, $pSwitch, $pSale];
        (new PriceIndexSyncService())->syncItems($written);
        $visitorContext = (int) $visitor['context'];

        /** The run's rules recorded beside each written product's row of the period that holds the moment. */
        $rulesAt = static function (string $moment) use ($db, $p, $visitorContext, $written, $mine): array {
            $at = $db->quote($moment);
            $out = array_fill_keys($written, []);

            foreach ($db->setQuery(
                "SELECT d.item_id, d.discount_id FROM `{$p}alfa_items_price_index_discounts` d"
                . " INNER JOIN `{$p}alfa_items_price_index` i ON i.context_id = d.context_id AND i.item_id = d.item_id AND i.combination_id = d.combination_id AND i.valid_from = d.valid_from"
                . " WHERE d.context_id = {$visitorContext} AND d.combination_id = 0 AND d.item_id IN (" . implode(',', $written) . ')'
                . " AND i.valid_from <= {$at} AND (i.valid_until IS NULL OR i.valid_until > {$at}) ORDER BY d.item_id, d.discount_id",
            )->loadObjectList() ?: [] as $row) {
                if (\in_array((int) $row->discount_id, $mine, true)) {
                    $out[(int) $row->item_id][] = (int) $row->discount_id;
                }
            }

            return $out;
        };

        /** The storefront list over the written products alone, narrowed to the rules given: its products and its count. */
        $listedBy = static function (array $discounts) use ($factory, $written): array {
            $model = $factory->createModel('Items', 'Site', ['ignore_request' => true]);
            $model->setState('filter.id', $written);
            $model->setState('filter.discount', $discounts);
            $model->setState('plugin.layouts', false);
            $model->setState('list.media', false);
            $model->setState('list.price', false);
            $model->setState('list.limit', 0);
            $model->setState('list.start', 0);
            $ids = array_map(static fn (object $item): int => (int) $item->id, $model->getItems() ?: []);
            sort($ids);

            return ['ids' => $ids, 'total' => (int) $model->getTotal()];
        };

        $createdIn = (string) $db->setQuery("SELECT created FROM `{$p}alfa_items` WHERE id = {$pIn}")->loadResult();
        $byRule = [
            'now' => $rulesAt(ActiveDateCondition::now()),
            'later' => $rulesAt(NewProducts::until($createdIn, null, 7, NewProducts::FROM_CREATED))[$pIn],
            'd1' => $listedBy([$d1]),
            'd2' => $listedBy([$d2]),
            'both' => $listedBy([$d1, $d2]),
            'd3' => $listedBy([$d3]),
            'none' => $listedBy([]),
        ];
    }

    // [SC9] The prices editor's preview of a variant's row, as its Studio asks for it: the variants of the excluded
    // product, and a variant that follows the product the rules reach, made last so no reading above sees it.
    PriceDataLoader::forgetLoaded();
    $db->setQuery("INSERT INTO `{$p}alfa_item_combinations` (item_id, signature, sku, state, discount_rules) VALUES ({$pIn}, 'ds-{$run}-c', 'DS-{$run}-VC', 1, NULL)")->execute();
    $vFollow = (int) $db->insertid();
    $runRules = static fn (array $names): array => array_values(array_filter($names, static fn (string $name): bool => str_ends_with($name, ' ' . $run)));

    /** The preview's reading of an any-context row of the variant: excluded, the run's rules, and the figure for 100. */
    $previewOf = static function (int $itemId, int $combinationId, ?string $choice = null) use ($runRules): array {
        $preview = AlfapricesField::rowPreview(itemId: $itemId, row: [], combinationId: $combinationId, variantRules: $choice);

        return [
            'excluded' => $preview['excluded'],
            'rules' => $runRules(array_map(static fn (array $discount): string => (string) $discount['name'], $preview['discounts'])),
            'after' => round(max(0.0, (100.0 * (float) $preview['a']) + (float) $preview['b']), (int) $preview['decimals']),
        ];
    };
    $refusal = static function (callable $ask): string {
        try {
            $ask();

            return 'answered';
        } catch (\InvalidArgumentException) {
            return 'refused';
        }
    };
    $engineUnits = (new PriceCalculator())->calculateUnits([$pSwitch => [$vApply, $vExcluded], $pIn => [$vFollow]], 1, $context);
    $engineRules = static fn ($unit): array => $runRules(array_map(static fn ($discount): string => (string) $discount->name, $unit->getDiscounts()->getApplied()));
    $charged = static fn (int $itemId, int $combinationId): ?float => AlfapricesField::chargedPrice(itemId: $itemId, combinationId: $combinationId)?->getAmount();
    $studio = [
        'stored' => ['apply' => $previewOf($pSwitch, $vApply), 'excluded' => $previewOf($pSwitch, $vExcluded), 'follow' => $previewOf($pIn, $vFollow)],
        'chosen' => [
            'excluded as apply' => $previewOf($pSwitch, $vExcluded, '1'),
            'apply as the product' => $previewOf($pSwitch, $vApply, ''),
            'follow as excluded' => $previewOf($pIn, $vFollow, '0'),
            'follow as the product' => $previewOf($pIn, $vFollow, ''),
        ],
        'product' => $previewOf($pSwitch, 0),
        'engine' => [
            'apply' => $engineRules($engineUnits[$pSwitch][$vApply]),
            'excluded' => $engineRules($engineUnits[$pSwitch][$vExcluded]),
            'follow' => $engineRules($engineUnits[$pIn][$vFollow]),
        ],
        'charged' => ['apply' => $charged($pSwitch, $vApply), 'excluded' => $charged($pSwitch, $vExcluded), 'follow' => $charged($pIn, $vFollow)],
        'refused' => [
            $refusal(static fn () => AlfapricesField::rowPreview(itemId: $pIn, row: [], combinationId: $vApply)),
            $refusal(static fn () => AlfapricesField::rowPreview(itemId: $pSwitch, row: [], combinationId: $vApply, variantRules: 'x')),
        ],
    ];

    // [SC12] A customer whose own prices are not in the index yet: the operator of this run, once a rule names a group
    // of theirs no rule named before (a pricing group, so their set is new and has no context), then while their set's
    // context waits for its preparation, then once it is live. The process's read caches are emptied between the steps.
    $readiness = null;
    $guestRead = PriceIndexSyncService::readContext(context: $context);
    $forgetReads = static function (): void {
        foreach (['pricingGroups' => null, 'resolved' => [], 'readContexts' => []] as $name => $value) {
            (new \ReflectionProperty(PriceIndexSyncService::class, $name))->setValue(null, $value);
        }
    };
    $forgetReads();
    $newGroups = array_values(array_diff(PriceContext::customerGroups(customer: $operator), PriceContext::customerGroups(customer: new User()), PriceIndexSyncService::pricingGroups()));

    if (($guestRead['ready'] ?? false) && $newGroups !== []) {
        $guestRow = $db->setQuery("SELECT * FROM `{$p}alfa_price_contexts` WHERE id = " . (int) $guestRead['context'])->loadObject();
        $db->setQuery("INSERT INTO `{$p}alfa_discount_usergroups` (discount_id, usergroup_id) VALUES ({$d4}, {$newGroups[0]})")->execute();
        $forgetReads();
        $fourOf = [$pIn, $pOut, $pSwitch, $pSale];

        /** The storefront list of the four products as the operator reads it, with the state given. */
        $listAs = static function (array $state) use ($factory, $fourOf): array {
            $model = $factory->createModel('Items', 'Site', ['ignore_request' => true]);
            $model->setState('filter.id', $fourOf);
            $model->setState('plugin.layouts', false);
            $model->setState('list.media', false);
            $model->setState('list.price', false);
            $model->setState('list.limit', 0);
            $model->setState('list.start', 0);

            foreach ($state as $key => $value) {
                $model->setState($key, $value);
            }

            $ids = array_map(static fn (object $item): int => (int) $item->id, $model->getItems() ?: []);
            sort($ids);

            return ['ids' => $ids, 'pending' => $model->pricesPending(), 'order' => $model->shownOrder()];
        };
        $byPrice = ['list.ordering' => 'pf.final_price', 'list.direction' => 'ASC'];
        $operatorReady = static fn (): bool => (bool) (PriceIndexSyncService::readContext(context: PriceContext::fromSession())['ready'] ?? false);
        $readiness = ['new' => [
            'ready' => $operatorReady(),
            'sorted' => $listAs($byPrice),
            'sale' => $listAs(['filter.on_sale' => 1]),
            'rule' => $listAs(['filter.discount' => [$d2]]),
            'plain' => $listAs([]),
            'range' => $factory->createModel('Items', 'Site', ['ignore_request' => true])->getAvailablePriceRange(),
        ]];

        // The operator's set, as the alignment writes it, and its context waiting for its preparation.
        $ownGroups = array_values(array_intersect(PriceContext::customerGroups(customer: $operator), PriceIndexSyncService::pricingGroups()));
        sort($ownGroups);
        $ownList = implode(',', $ownGroups);
        $db->setQuery("INSERT INTO `{$p}alfa_price_group_sets` (group_list, digest) VALUES (" . $db->quote($ownList) . ', ' . $db->quote(sha1($ownList)) . ')')->execute();
        $ownSet = (int) $db->insertid();
        $runContext['alfa_price_group_sets'][] = $ownSet;
        $db->setQuery(
            "INSERT INTO `{$p}alfa_price_contexts` (currency_id, rule_place_id, price_place_id, priced_at_place_id, group_set_id, user_id, generation, is_live, requested_at, prepared_at)"
            . ' VALUES (' . (int) $guestRow->currency_id . ', ' . (int) $guestRow->rule_place_id . ', ' . (int) $guestRow->price_place_id . ', ' . (int) $guestRow->priced_at_place_id
            . ", {$ownSet}, 0, 1, NULL, UTC_TIMESTAMP(), NULL)",
        )->execute();
        $ownContext = (int) $db->insertid();
        $runContext['alfa_price_contexts'][] = $ownContext;
        $forgetReads();
        $readiness['waiting'] = ['ready' => $operatorReady(), 'sorted' => $listAs($byPrice)];

        // Its preparation done and switched live.
        $db->setQuery("UPDATE `{$p}alfa_price_contexts` SET is_live = 1, prepared_at = UTC_TIMESTAMP() WHERE id = {$ownContext}")->execute();
        $forgetReads();
        $readiness['live'] = ['ready' => $operatorReady(), 'sorted' => $listAs($byPrice), 'guest' => (bool) (PriceIndexSyncService::readContext(context: $context)['ready'] ?? false)];
        $forgetReads();
    }

    // [SC13] [SC14] [SC15] A product with two variants and rules naming them, made last so no reading above sees them:
    // D7 names the first variant alone; D8 names the product whole and leaves the second variant out. Both are set to
    // only this and put first in the order, so a unit's charged price says which of the two it took, whatever other
    // rules reach its category; a unit neither takes keeps the price it had before them.
    $pVar = $product('var', $catA);
    $db->setQuery("INSERT INTO `{$p}alfa_item_combinations` (item_id, signature, sku, state) VALUES ({$pVar}, 'ds-{$run}-v1', 'DS-{$run}-V1', 1), ({$pVar}, 'ds-{$run}-v2', 'DS-{$run}-V2', 1)")->execute();
    [$vOne, $vTwo] = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_item_combinations` WHERE item_id = {$pVar} ORDER BY id")->loadColumn());

    // The card resolves the variant it opens on from the values a variant is made of: a choice field of the run, one
    // value for each variant, named in every content language as a value is, so the rule's variant picker, its Reach
    // list and its warnings call each variant by the name staff gave it. A field reaches a product only through the
    // values of its variants, so no other product is offered it. A docroot that still has the field's key column
    // (NOT NULL, unique) gets a word of the run there.
    $fieldKey = \in_array('field_name', $db->setQuery("SHOW COLUMNS FROM `{$p}alfa_item_fields`")->loadColumn(), true) ? ['field_name' => 'ds_' . $run] : [];
    $variantField = (object) ($fieldKey + ['type' => 'choice', 'params' => '{}', 'state' => 1, 'ordering' => 0]);
    $db->insertObject('#__alfa_item_fields', $variantField, 'id');
    $variantNames = [];

    foreach ([$vOne, $vTwo] as $ordering => $variant) {
        $variantValue = (object) ['item_field_id' => (int) $variantField->id, 'params' => '{}', 'state' => 1, 'ordering' => $ordering];
        $db->insertObject('#__alfa_item_field_values', $variantValue, 'id');
        $db->setQuery("INSERT INTO `{$p}alfa_item_combination_values` (combination_id, value_id) VALUES ({$variant}, " . (int) $variantValue->id . ')')->execute();
        $variantNames[$variant] = 'DS value ' . ($ordering + 1) . ' ' . $run;

        foreach (MultilingualHelper::getLanguageTags() as $tag) {
            $db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_item_field_values_' . MultilingualHelper::normaliseTag(tag: $tag)) . ' (id_item_field_value, name, alias) VALUES ('
                . (int) $variantValue->id . ', ' . $db->quote($variantNames[$variant]) . ', ' . $db->quote('ds-value-' . ($ordering + 1) . '-' . $run) . ')')->execute();
        }
    }

    /** Each unit of the product as the index's path and the cart's path price it: after discounts as a share of its base
     *  price before them (the shop's prices may hold their tax), the rules, charged. */
    $unitsOf = static function () use ($pVar, $vOne, $vTwo, $context): array {
        PriceDataLoader::forgetLoaded();
        $units = (new PriceCalculator())->calculateUnits([$pVar => [0, $vOne, $vTwo]], 1, $context);
        $out = [];

        foreach ([0, $vOne, $vTwo] as $combinationId) {
            $unit = $units[$pVar][$combinationId];
            $cart = (new PriceCalculator())->calculate(productIds: $pVar, quantities: 1, context: $context, selection: new VariantSelection(combinationId: $combinationId));
            $out[$combinationId] = [
                'subtotal' => round((float) $unit->getSubtotalPrice()->getAmount(), 2),
                'share' => (float) $unit->getBasePrice()->getAmount() > 0 ? round((float) $unit->getSubtotalPrice()->getAmount() / (float) $unit->getBasePrice()->getAmount(), 2) : null,
                'applied' => array_map(static fn ($discount): int => (int) $discount->id, $unit->getDiscounts()->getApplied()),
                'charged' => [round((float) $unit->getPrice()->getAmount(), 2), round((float) $cart->getPrice()->getAmount(), 2)],
            ];
        }

        return $out;
    };
    /** A product's variants priced apart from it, as the index and the card's price combination judge them. */
    $apart = static fn (int $itemId): array => array_map('intval', $db->setQuery(
        "SELECT oc.id FROM `{$p}alfa_item_combinations` oc WHERE oc.item_id = {$itemId} AND " . PriceIndexSyncService::ownPriceSql(combinationAlias: 'oc') . ' ORDER BY oc.id',
    )->loadColumn() ?: []);
    $apartBefore = $apart($pVar);
    $unitsBefore = $unitsOf();
    $byOne = $warningsOf(['tag' => 'D7', 'value' => '10', 'behavior' => 0, 'categories' => [$catA], 'items' => [['item_id' => $pVar, 'combination_id' => $vOne]]]);
    $byWhole = $warningsOf(['tag' => 'D8', 'value' => '30', 'behavior' => 0, 'categories' => [$catA], 'items' => [$pVar], 'excluded_items' => [['item_id' => $pVar, 'combination_id' => $vTwo]]]);
    [$d7, $d8] = [$byOne['id'], $byWhole['id']];
    $db->setQuery("UPDATE `{$p}alfa_discounts` SET ordering = -1000 WHERE id IN ({$d7}, {$d8})")->execute();
    $unitsAfter = $unitsOf();
    $ours = static fn (array $unit): array => array_values(array_intersect($unit['applied'], [$d7, $d8]));
    $indexed = null;

    $pointer = null;
    $rowsOfUnits = null;

    if (isset($visitorContext)) {
        (new PriceIndexSyncService())->syncItems([$pVar]);
        $at = $db->quote(ActiveDateCondition::now());
        $indexed = [0 => [], $vOne => [], $vTwo => []];
        $rowsOfUnits = array_map('intval', $db->setQuery(
            "SELECT combination_id FROM `{$p}alfa_items_price_index` WHERE context_id = {$visitorContext} AND item_id = {$pVar}"
            . " AND valid_from <= {$at} AND (valid_until IS NULL OR valid_until > {$at}) ORDER BY combination_id",
        )->loadColumn() ?: []);
        $pointer = $db->setQuery("SELECT opening_combination_id, price_combination_id FROM `{$p}alfa_items` WHERE id = {$pVar}")->loadRow();

        foreach ($db->setQuery(
            "SELECT d.combination_id, d.discount_id FROM `{$p}alfa_items_price_index_discounts` d"
            . " INNER JOIN `{$p}alfa_items_price_index` i ON i.context_id = d.context_id AND i.item_id = d.item_id AND i.combination_id = d.combination_id AND i.valid_from = d.valid_from"
            . " WHERE d.context_id = {$visitorContext} AND d.item_id = {$pVar} AND d.discount_id IN ({$d7}, {$d8})"
            . " AND i.valid_from <= {$at} AND (i.valid_until IS NULL OR i.valid_until > {$at}) ORDER BY d.combination_id, d.discount_id",
        )->loadObjectList() ?: [] as $row) {
            $indexed[(int) $row->combination_id][] = (int) $row->discount_id;
        }
    }

    $savedD8 = $factory->createModel('Discount', 'Administrator', ['ignore_request' => true])->getItem($d8);
    $variantRules = [
        'units' => [
            'one' => [$unitsAfter[$vOne]['share'], $ours($unitsAfter[$vOne])],
            'itself' => [$unitsAfter[0]['share'], $ours($unitsAfter[0])],
            'two' => [$unitsAfter[$vTwo]['subtotal'] === $unitsBefore[$vTwo]['subtotal'], $ours($unitsAfter[$vTwo])],
        ],
        'paths' => array_map(static fn (array $unit): bool => $unit['charged'][0] === $unit['charged'][1], array_values($unitsAfter)),
        'apart' => [$apartBefore, $apart($pVar)],
        // The excluded product's two variants, one set to take the rules and one excluded from all: their own switches.
        'switched' => $apart($pSwitch),
        'indexed' => $indexed,
        'rowsOfUnits' => $rowsOfUnits,
        'pointer' => $pointer === null ? null : array_map('intval', $pointer),
        'reach' => [$reaches($d7, $pVar), $reaches($d8, $pVar)],
        'notes' => [DiscountUnits::variantsOf(db: $db, discountId: $d7, itemIds: [$pVar]), DiscountUnits::variantsOf(db: $db, discountId: $d8, itemIds: [$pVar])],
        'saved' => ['items' => $savedD8->items, 'excluded_items' => $savedD8->excluded_items],
        'quiet' => [\count($warned($byOne['warnings'], 'COM_ALFA_DISCOUNT_SCOPE_CLASH_PRODUCTS')), \count($warned($byWhole['warnings'], 'COM_ALFA_DISCOUNT_SCOPE_CLASH_PRODUCTS'))],
    ];

    // [SC14] what two rules stack on: a product counts only through a unit both take in. D11 names the second variant
    // beside another product of the run, so it reaches the product through that variant alone.
    $d11 = $saveRule(['tag' => 'D11', 'value' => '1', 'categories' => [$catA], 'items' => [['item_id' => $pVar, 'combination_id' => $vTwo], $pIn]]);
    $reachCheck = new DiscountReach(db: $db);
    $stackedOn = static fn (int $ruleId, int $otherId): int => (int) (array_column($reachCheck->stacksWith(discountId: $ruleId, others: [(object) ['id' => $otherId, 'name' => '']]), 'count')[0] ?? 0);
    $variantRules['stacks'] = [$stackedOn($d7, $d11), $stackedOn($d8, $d11), $stackedOn($d7, $d8)];

    // [SC15] the removal of a variant, as the variants grid's save asks it inside its transaction: one of the arm's own
    // over this process's copies, committed (a refused removal writes nothing).
    $removalOf = static function (array $combinationIds) use ($db): string {
        $db->transactionStart();

        try {
            DiscountUnits::forgetCombinations(db: $db, combinationIds: $combinationIds);

            return 'removed';
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        } finally {
            $db->transactionCommit();
        }
    };
    $variantRules['removal'] = [
        'named' => $removalOf([$vOne]),
        'namedRows' => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_discount_items` WHERE discount_id = {$d7} AND combination_id = {$vOne}")->loadResult(),
        'excepted' => $removalOf([$vTwo]),
        'exceptedRows' => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_discount_excluded_items` WHERE discount_id = {$d8} AND combination_id = {$vTwo}")->loadResult(),
        'besideRows' => [
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_discount_items` WHERE discount_id = {$d11} AND combination_id = {$vTwo}")->loadResult(),
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_discount_items` WHERE discount_id = {$d11} AND item_id = {$pIn} AND combination_id IS NULL")->loadResult(),
        ],
    ];

    // [SC14] a variant under Products while Except: products names it; then a variant of another product.
    $byClash = $warningsOf(['tag' => 'D9', 'value' => '2', 'categories' => [$catA], 'items' => [['item_id' => $pVar, 'combination_id' => $vOne]], 'excluded_items' => [['item_id' => $pVar, 'combination_id' => $vOne]]]);
    $variantRules['clash'] = [
        'warning' => $warned($byClash['warnings'], 'COM_ALFA_DISCOUNT_SCOPE_CLASH_PRODUCTS')[0] ?? '',
        'reach' => $reaches($byClash['id'], $pVar),
        'exclusions' => (new DiscountExclusions(db: $db))->counts(discountId: $byClash['id']),
    ];

    try {
        $saveRule(['tag' => 'D10', 'value' => '2', 'categories' => [$catA], 'items' => [['item_id' => $pVar, 'combination_id' => $vApply]]]);
        $variantRules['stranger'] = 'saved';
    } catch (\RuntimeException $e) {
        $variantRules['stranger'] = $e->getMessage();
    }

    $variantRules['ids'] = ['d7' => $d7, 'd8' => $d8, 'var' => $pVar, 'one' => $vOne, 'two' => $vTwo, 'apply' => $vApply];
    $variantRules['names'] = [$variantNames[$vOne], $variantNames[$vTwo]];

    // [SC16] a save of the Options that changes what makes a product new, as System - Alfa Commerce Sync follows it:
    // the run's products are unmarked, the save followed, and the ones marked owed read. The product made thirty days
    // ago is published as long; one more, made thirty days ago, is published today, so it is new only while the shop
    // counts from publishing.
    $db->setQuery("UPDATE `{$p}alfa_items` SET publish_up = created WHERE id IN ({$pNew}, {$pOld}, {$pAlways}, {$pNever})")->execute();
    $db->setQuery("UPDATE `{$p}alfa_items` SET created = " . $db->quote(gmdate('Y-m-d H:i:s', strtotime($now . ' UTC') - 30 * 86400)) . ', publish_up = ' . $db->quote($now) . " WHERE id = {$pOut}")->execute();
    $newcomers = ['new' => $pNew, 'old' => $pOld, 'published today' => $pOut, 'always' => $pAlways, 'never' => $pNever];
    $owedBy = static function (array $before, array $after) use ($db, $p, $newcomers): array {
        $list = implode(',', $newcomers);
        $db->setQuery("UPDATE `{$p}alfa_items` SET projection_dirty_at = NULL WHERE id IN ({$list})")->execute();
        PriceIndexSyncService::followNewProductSettings(before: $before, after: $after);
        $marked = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_items` WHERE id IN ({$list}) AND projection_dirty_at IS NOT NULL")->loadColumn() ?: []);

        return array_keys(array_filter($newcomers, static fn (int $id): bool => \in_array($id, $marked, true)));
    };
    $shop = static fn (int $days, string $from): array => [NewProducts::PARAM_DAYS => $days, NewProducts::PARAM_FROM => $from];
    [$fromCreated, $fromPublished] = [NewProducts::FROM_CREATED, NewProducts::FROM_PUBLISHED];
    $followed = ['days' => $owedBy($shop(0, $fromCreated), $shop(10, $fromCreated))];
    $followed['job'] = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_tasks` WHERE handler = " . $db->quote(CatalogueRebuildJob::NAME) . " AND state IN ('pending', 'running')")->loadResult() > 0;
    $followed['neither'] = $owedBy($shop(10, $fromCreated) + ['include_subcategories' => 1], $shop(10, $fromCreated) + ['include_subcategories' => 0]);
    $followed['from'] = $owedBy($shop(0, $fromCreated), $shop(0, $fromPublished));
    // The rule on the shop's days unpublished: the rule on days of its own is the one left; then none.
    $db->setQuery("UPDATE `{$p}alfa_discounts` SET state = 0 WHERE id = {$d4}")->execute();
    $followed['own days alone'] = [$owedBy($shop(0, $fromCreated), $shop(10, $fromCreated)), $owedBy($shop(0, $fromCreated), $shop(0, $fromPublished))];
    $db->setQuery("UPDATE `{$p}alfa_discounts` SET state = 0 WHERE id = {$d3}")->execute();
    $followed['no rule'] = $owedBy($shop(0, $fromCreated), $shop(10, $fromPublished));

    // [SC17] the base of a fixed-amount price change. A product out of every discount rule, taxed by the run's own tax
    // (24%, naming it), with a variant adjusting it by +5 on the net price and one by +5 on the final price, written as
    // the variants grid stores them; each unit priced as the index prices it (no option, no extension's change), under
    // either setting, and the first variant priced live with an extension's +5 that names no base.
    $pAdjust = $product('adjust', $catA, 0);
    $db->setQuery("INSERT INTO `{$p}alfa_item_combinations` (item_id, signature, sku, state) VALUES ({$pAdjust}, 'ds-{$run}-net', 'DS-{$run}-NET', 1), ({$pAdjust}, 'ds-{$run}-final', 'DS-{$run}-FINAL', 1)")->execute();
    [$vOnNet, $vOnFinal] = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_item_combinations` WHERE item_id = {$pAdjust} ORDER BY id")->loadColumn());

    foreach ([$vOnNet => 'start', $vOnFinal => 'final'] as $combinationId => $base) {
        $db->setQuery(
            "INSERT INTO `{$p}alfa_items_prices` (item_id, combination_id, mode, value, override_type, operation, currency_id, country_id, usergroup_id, user_id, state)"
            . " VALUES ({$pAdjust}, {$combinationId}, 'adjust', '5', " . $db->quote($base) . ", '+', 0, 0, 0, 0, 1)",
        )->execute();
    }

    $taxData = ['id' => 0, 'state' => 1, 'behavior' => 0, 'value' => '24', 'categories' => [$catA], 'items' => [$pAdjust], 'manufacturers' => [0], 'places' => [0], 'usergroups' => [0], 'users' => [0]]
        + $ruleNamed('DS disposable tax ' . $run);
    $app->getInput()->post->set('jform', $taxData);
    $taxModel = $factory->createModel('Tax', 'Administrator', ['ignore_request' => true]);

    if (!$taxModel->save($taxData)) {
        throw new \RuntimeException('tax save refused: ' . $taxModel->getError());
    }

    $final = static fn (PriceResult $price): ?string => $price->isPriced() ? PriceUnits::exact(price: $price, figure: 'final') : null;
    $pricedUnder = static function (string $base) use ($params, $context, $pAdjust, $vOnNet, $vOnFinal, $final): array {
        $params->set('combination_adjust_target', $base);
        PriceDataLoader::forgetLoaded();
        $units = (new PriceCalculator())->calculateUnits([$pAdjust => [0, $vOnNet, $vOnFinal]], [$pAdjust => 1], $context)[$pAdjust] ?? [];
        $extension = new PriceContribution(code: 'ds.sc17', label: 'SC17', operation: '+', amount: 5.0, target: '');
        $live = (new PriceCalculator())->calculateVariant($pAdjust, 1, new VariantSelection(combinationId: $vOnNet, contributions: [$extension]), $context);

        return ['units' => array_map($final, $units), 'live' => $final($live)];
    };
    $adjustBase = [
        'net' => $pricedUnder('start'),
        'final' => $pricedUnder('final'),
        'ids' => ['product' => $pAdjust, 'net' => $vOnNet, 'final' => $vOnFinal],
        'column' => $db->setQuery('SELECT COLUMN_TYPE, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $db->quote($p . 'alfa_items_prices') . " AND COLUMN_NAME = 'override_type'")->loadAssoc(),
        'unbased' => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items_prices` WHERE mode = 'adjust' AND override_type NOT IN ('start', 'final')")->loadResult(),
    ];

    $result = ['reach' => $reach, 'shopTen' => $shopTen, 'switches' => $switches, 'variants' => $variants, 'saved' => $savedShape, 'savedD3' => [(int) $savedD3->new_products, (int) $savedD3->new_days],
        'delete' => ['result' => $deleted, 'named' => str_contains($deleteError, 'DS disposable rule D1 ' . $run), 'kept' => $stillThere], 'edge' => $edge,
        'ids' => ['d1' => $d1, 'd2' => $d2, 'd3' => $d3, 'd4' => $d4, 'excl' => $pExcl, 'in' => $pIn, 'excluded variant' => $vExcluded], 'guard' => $guard,
        'counted' => $counted, 'card' => $card, 'listed' => $listed, 'studio' => $studio, 'byRule' => $byRule, 'readiness' => $readiness,
        'written' => ['out' => $pOut, 'switch' => $pSwitch, 'sale' => $pSale], 'clash' => $clash, 'run' => $run, 'variantRules' => $variantRules, 'followed' => $followed, 'adjustBase' => $adjustBase];
    $contextHeld = $contextRows($db);
} catch (\Throwable $e) {
    $result = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()];
} finally {
    ProcessSeam::unseal();
    $params->set(NewProducts::PARAM_DAYS, $shopDaysBefore);
    $params->set(NewProducts::PARAM_FROM, $shopFromBefore);
    $params->set('combination_adjust_target', $adjustBaseBefore);
    PriceDataLoader::forgetLoaded();
}

if (isset($result['error'])) {
    $check('the fixtures and the readings', $result, 'readings');
} else {
    ['d1' => $d1, 'd2' => $d2, 'd3' => $d3, 'd4' => $d4, 'excl' => $pExcl, 'in' => $pIn, 'excluded variant' => $vExcluded] = $result['ids'];
    ['out' => $pOut, 'switch' => $pSwitch, 'sale' => $pSale] = $result['written'];
    $r = $result['reach'];
    $has = static fn (array $list, int $id): bool => \in_array($id, $list, true);

    echo "\nthe products a rule reaches\n";
    $check('[SC1] ★ the rule naming a product reaches it', $has($r['in']['rules'], $d1), true);
    $check('[SC1] ★ and not another product of its category', $has($r['out']['rules'], $d1), false);
    $check('[SC2] ★ the rule with exclusions reaches the products it does not name', [$has($r['in']['rules'], $d2), $has($r['out']['rules'], $d2)], [true, true]);
    $check('[SC2] ★ not the product it excludes', $has($r['excl']['rules'], $d2), false);
    $check('[SC2] ★ not a product in a category it excludes', $has($r['catexcl']['rules'], $d2), false);
    $check('[SC3] ★ the product whose switch excludes it is matched by the rules and takes none', [$has($r['switch']['rules'], $d2), $r['switch']['applied'], $r['switch']['apply']], [true, [], false]);
    $check('[SC3] a product with the switch on takes what matches it', [$r['in']['apply'], $has($r['in']['applied'], $d2)], [true, true]);
    $check('[SC3] the variants read their own switch: on its own, excluded, and none for the product itself', $result['switches'], [1, 0, null]);
    $check('[SC3] ★ the excluded product\'s own unit takes no rule, its variant set to take them does, its variant set to excluded does not',
        [$result['variants']['product'], $has($result['variants']['apply'], $d2), $result['variants']['excluded']], [[], true, []]);
    $check('[SC4] ★ a rule leaving new products out for seven days of its own skips the product made today and reaches the one made thirty days ago', [$has($r['new']['rules'], $d3), $has($r['old']['rules'], $d3)], [false, true]);
    $check('[SC4] ★ a rule on the shop\'s days reaches both while the shop counts no product as new', [$has($r['new']['rules'], $d4), $has($r['old']['rules'], $d4)], [true, true]);
    $check('[SC4] ★ and skips the product made today once the shop counts ten days', [$has($result['shopTen']['new']['rules'], $d4), $has($result['shopTen']['old']['rules'], $d4)], [false, true]);
    $check('[SC4] ★ the product always new, made thirty days ago, is left out by the rule on its own days and by the rule on the shop\'s days, even while the shop counts no days',
        [$has($r['always']['rules'], $d3), $has($r['always']['rules'], $d4)], [false, false]);
    $check('[SC4] ★ the product never new, made today, is reached by both', [$has($r['never']['rules'], $d3), $has($r['never']['rules'], $d4)], [true, true]);
    $check('[SC4] ★ at ten days the choices stand: the one always new left out, the one never new reached', [$has($result['shopTen']['always']['rules'], $d4), $has($result['shopTen']['never']['rules'], $d4)], [false, true]);

    echo "\nthe reach the card, the price check and the product list count by\n";
    $c = $result['counted'];
    $side = static fn (string $rule, string $key): array => array_map(static fn (array $row): bool => $row[$key], $c[$rule]);
    $check('[RR1] ★ the rule naming one product reaches that product and no other of its category', [$c['d1']['in']['product'], $c['d1']['out']['product']], [true, false]);
    $check('[RR1] ★ its live Reach count says one published product, and its reach check none excluded', [$result['card']['reaches'] ?? $result['card'], $result['card']['exclusions'] ?? null], [1, ['by_rule' => 0, 'own' => 0]]);
    $check('[RR1] ★ the product list filtered to the rule lists that product alone', $result['listed'], [$result['ids']['in']]);
    $check('[RR2] ★ the reach leaves out the product the rule excludes and the product in a category it excludes, and keeps the others',
        [$c['d2']['excl']['product'], $c['d2']['catexcl']['product'], $c['d2']['in']['product'], $c['d2']['out']['product']], [false, false, true, true]);
    $check('[RR3] ★ the reach leaves out the product whose own switch takes it out of every rule when no variant of it takes them on its own', [$c['d2']['off']['product'], $c['d4']['off']['product']], [false, false]);
    $check('[RR3] ★ and counts the product switched out with a variant set to take them, as the engine prices that variant', [$c['d2']['switch']['product'], $c['d4']['switch']['product'], $c['d2']['switch']['engine'], $c['d4']['switch']['engine']], [true, true, true, true]);
    $check('[RR4] ★ a rule leaving new products out for seven days of its own does not reach the product made today and reaches the one made thirty days ago', [$c['d3']['new']['product'], $c['d3']['old']['product']], [false, true]);
    $check('[RR4] ★ a rule on the shop\'s days reaches both while the shop counts no product as new', [$c['d4']['new']['product'], $c['d4']['old']['product']], [true, true]);
    $check('[RR4] ★ and leaves the product made today out once the shop counts ten days', $result['shopTen']['counted'], [false, true]);
    $check('[RR4] ★ the reach leaves out the product always new and keeps the product never new, for the rule on its own days and the rule on the shop\'s days',
        [$c['d3']['always']['product'], $c['d4']['always']['product'], $c['d3']['never']['product'], $c['d4']['never']['product']], [false, false, true, true]);
    $check('[RR4] ★ and the same at ten days', $result['shopTen']['chose'], [false, true]);

    foreach (['d1', 'd2', 'd3', 'd4'] as $rule) {
        $check('[RR5] ★ the reach of rule ' . strtoupper($rule) . ' is what the engine applied, product by product', $side($rule, 'product'), $side($rule, 'engine'));
        $check('[RR5] ★ and the same for the anonymous visitor', $side($rule, 'visitor'), $side($rule, 'engine'));
    }

    if (isset($result['card']['error'])) {
        $check('[RR6] the card of the rule is read', $result['card']['error'], 'read');
    } elseif ((int) $result['card']['more'] > 0) {
        echo "  skip [RR6] the shop has more combining rules than the card compares, so this run's rules may not be among them\n";
    } else {
        $check('[RR6] the rule naming one product stacks on it with the two rules that reach it, and not with the rule that leaves it out as new', $result['card']['stacks'], [$d2 => 1, $d4 => 1]);
    }

    echo "\nthe same product or category in both lists\n";
    $clash = $result['clash'];
    $productWarning = $clash['products'][0] ?? '';
    $categoryWarning = $clash['categories'][0] ?? '';
    $check('[SC11] ★ both rules are saved, each with the one warning of its kind', [$clash['saved'], \count($clash['products']), \count($clash['categories']), $clash['unwarned']], [[true, true], 1, 1, [0, 0]]);
    $check('[SC11] ★ the products warning names the product in both lists and not the one only under Products', [str_contains($productWarning, 'DS disposable out ' . $result['run']), str_contains($productWarning, 'DS disposable in ' . $result['run'])], [true, false]);
    $check('[SC11] ★ the categories warning names the category in both lists', $clash['category'] !== '' && str_contains($categoryWarning, $clash['category']), true);
    $check('[SC11] ★ the product exception wins: the rule reaches the product only under Products and not the product in both lists', $clash['reachProducts'], [true, false]);
    $check('[SC11] ★ the category exception wins: the rule reaches a product of the category only under Categories and not a product of the category in both lists', $clash['reachCategories'], [true, false]);

    echo "\na rule naming a variant\n";
    $vr = $result['variantRules'];
    ['d7' => $d7, 'd8' => $d8, 'var' => $pVar, 'one' => $vOne, 'two' => $vTwo, 'apply' => $vApply] = $vr['ids'];
    [$nameOne, $nameTwo] = $vr['names'];
    $check('[SC13] ★ the rule naming the first variant alone (10%) prices that variant: nine tenths of its base after discounts, by that rule alone', $vr['units']['one'], [0.9, [$d7]]);
    $check('[SC13] ★ the rule naming the product whole (30%) and excepting the second variant prices the product itself: seven tenths of its base, by that rule alone', $vr['units']['itself'], [0.7, [$d8]]);
    $check('[SC13] ★ the second variant takes neither rule and keeps the price it had before them', $vr['units']['two'], [true, []]);
    $check('[SC13] ★ each unit is charged the same on the index\'s path and the cart\'s', $vr['paths'], [true, true, true]);

    $check('[SC13] ★ a variant either list names is priced apart from its product: none before the rules, both after', $vr['apart'], [[], [$vOne, $vTwo]]);
    $check('[SC13] ★ a variant whose own Discount rules switch is set is priced apart too, whether it takes the rules or is excluded from all', $vr['switched'], [$vApply, $vExcluded]);

    if ($vr['indexed'] === null) {
        echo "  skip [SC13] the price index holds no prepared context for this process's visitor on this shop\n";
    } else {
        $check('[SC13] ★ the index holds a row now for the product itself and for each variant a rule names', $vr['rowsOfUnits'], [0, $vOne, $vTwo]);
        $check('[SC13] ★ the index records each rule beside the unit it priced: the product whole rule on the product itself, the variant rule on its variant, none on the variant both leave', [$vr['indexed'][0], $vr['indexed'][$vOne], $vr['indexed'][$vTwo]], [[$d8], [$d7], []]);

        $check('[SC13] the card opens on a variant of the fixture product, resolved from its values', \in_array($vr['pointer'][0], [$vOne, $vTwo], true), true);
        $check('[SC13] ★ the card\'s price combination is the variant it opens on, priced apart now that a rule names it', $vr['pointer'][1], $vr['pointer'][0]);
    }

    $check('[SC14] ★ the reach counts the product for both rules', $vr['reach'], [true, true]);
    $check('[SC14] ★ the Reach list names the variant the first rule takes alone and the variant the second leaves out, by its values\' names as the variant picker shows it', $vr['notes'], [[$pVar => ['only' => [$nameOne], 'except' => []]], [$pVar => ['only' => [], 'except' => [$nameTwo]]]]);
    $check('[SC14] ★ two rules stack on a product only through a unit both take in: none between the rule naming the first variant and the one naming the second, none between the rule excepting the second and the one naming it, one product between the two rules taking the first',
        $vr['stacks'], [0, 0, 1]);
    $check('[SC14] the saved rule answers its units: the product whole, and the variant it leaves out', $vr['saved'], ['items' => [['item_id' => $pVar, 'combination_id' => null]], 'excluded_items' => [['item_id' => $pVar, 'combination_id' => $vTwo]]]);
    $check('[SC14] neither rule is warned: a whole product beside an exception of one of its variants is no clash', $vr['quiet'], [0, 0]);
    $check('[SC14] ★ a variant under Products while Except: products names it is saved with the warning that names the product and the variant, and the rule reaches nothing of it',
        [str_contains($vr['clash']['warning'], 'DS disposable var ' . $result['run'] . ': ' . $nameOne), $vr['clash']['reach']], [true, false]);
    $check('[SC14] the rule that names a variant and leaves it out counts the product as excluded by the rule', $vr['clash']['exclusions'], ['by_rule' => 1, 'own' => 0]);
    $check('[SC14] ★ a variant of another product is refused, naming it', [str_contains($vr['stranger'], (string) strstr(\Joomla\CMS\Language\Text::_('COM_ALFA_DISCOUNT_UNIT_NOT_VARIANT'), '%s', true)), str_contains($vr['stranger'], '#' . $vApply)], [true, true]);
    $check('[SC15] ★ the variant a rule names alone is not removed, naming the rule, and its row stays', [str_contains($vr['removal']['named'], 'DS disposable rule D7 ' . $result['run']), $vr['removal']['namedRows']], [true, 1]);
    $check('[SC15] ★ the variant a rule only leaves out, or names beside another product, is removed: the exception row and the variant row go, the rule\'s other product stays',
        [$vr['removal']['excepted'], $vr['removal']['exceptedRows'], $vr['removal']['besideRows']], ['removed', 0, [0, 1]]);

    echo "\nthe saved rule\n";
    $check('[SC6] the saved rule answers units for its products and its excluded products, ids for its excluded categories, and its new-products choice', $result['saved'], ['items' => [], 'excluded_items' => [['item_id' => $pExcl, 'combination_id' => null]], 'excluded_categories' => [$catB], 'new' => [0, 0]]);
    $check('[SC6] the rule with its own days keeps them', $result['savedD3'], [2, 7]);

    echo "\nthe language keys a save takes\n";
    $guard = $result['guard'];
    $check('[MG1] ★ a rule saved with a stray alias and a stray foo key saves its name and gets no column of them', [$guard['saved'], $guard['name'], $guard['columns']], [true, 'DS disposable rule G ' . $run, [false, false]]);
    $check('[MG1] a product still saves its name and its alias in the language', [$guard['product']['name'] ?? null, ($guard['product']['alias'] ?? '') !== ''], ['DS disposable in ' . $run, true]);

    echo "\nthe delete guard\n";
    $check('[SC7] ★ deleting the only product a rule names is refused, naming the rule, and the product stays', $result['delete'], ['result' => false, 'named' => true, 'kept' => 1]);

    if ($result['edge'] === null) {
        echo "  skip [SC8] the price index holds no prepared context for the anonymous visitor on this shop\n";
    } else {
        $check('[SC8] the index period of the product made today ends where the rule\'s seven days end', $result['edge']['until'], $result['edge']['expected']);
        $check('[SC8] ★ the product never new, made today, has no period ending there, and its price now takes both rules that leave new products out',
            $result['edge']['never'], ['endsAtSeven' => false, 'rules' => [$d3, $d4]]);
        $check('[SC8] ★ the product always new, made thirty days ago, takes neither, even while the shop counts no days', $result['edge']['always']['rules'], []);
    }

    if ($result['byRule'] === null) {
        echo "  skip [SC10] the price index holds no prepared context for this process's visitor on this shop\n";
    } else {
        echo "\nthe rules beside each price, and the list narrowed to a rule\n";
        $b = $result['byRule'];
        ['out' => $pOut, 'switch' => $pSwitch, 'sale' => $pSale] = $result['written'];
        $pIn = $result['ids']['in'];
        $check('[SC10] ★ the index records the rules that give each price now: the named and the category rules on the named product, the category rules on the other, none on the product excluded by its switch, none on the product whose own sale stands in for them',
            $b['now'], [$pIn => [$d1, $d2, $d4], $pOut => [$d2, $d4], $pSwitch => [], $pSale => []]);
        $check('[SC10] ★ period by period: once the rule leaving new products out for seven days reaches the named product, its next period records it too', $b['later'], [$d1, $d2, $d3, $d4]);
        $check('[SC10] ★ the storefront list narrowed to the rule naming one product holds that product alone, its count one', $b['d1'], ['ids' => [$pIn], 'total' => 1]);
        $check('[SC10] ★ narrowed to the category rule it holds the two products it prices, not the one excluded by its switch nor the one with its own sale, its count two', $b['d2'], ['ids' => [$pIn, $pOut], 'total' => 2]);
        $check('[SC10] two rules read as either', $b['both'], ['ids' => [$pIn, $pOut], 'total' => 2]);
        $check('[SC10] a rule that prices none of them now lists none, while the list without the filter holds all four', [$b['d3'], $b['none']['ids']], [['ids' => [], 'total' => 0], [$pIn, $pOut, $pSwitch, $pSale]]);
    }

    if ($result['readiness'] === null) {
        echo "  skip [SC12] no prepared context reads as the anonymous visitor's own, or every group of the operator is a guest's or priced already\n";
    } else {
        $r12 = $result['readiness'];
        $four = [$pIn, $pOut, $pSwitch, $pSale];
        $check('[SC12] ★ a customer whose group a rule names now, with no context of their set yet, is not ready', $r12['new']['ready'], false);
        $check('[SC12] ★ their list sorted by price falls back to its default order and says so, every product listed',
            [$r12['new']['sorted']['pending'], $r12['new']['sorted']['order'] !== 'sort:price:asc', $r12['new']['sorted']['ids']], [true, true, $four]);
        $check('[SC12] ★ a filter by sale and a filter by discount rule list nothing and say so',
            [[$r12['new']['sale']['ids'], $r12['new']['sale']['pending']], [$r12['new']['rule']['ids'], $r12['new']['rule']['pending']]], [[[], true], [[], true]]);
        $check('[SC12] a plain list says nothing and holds the four; no price range is given', [$r12['new']['plain']['pending'], $r12['new']['plain']['ids'], $r12['new']['range']], [false, $four, ['min' => null, 'max' => null]]);
        $check('[SC12] ★ while their set\'s context waits for its preparation they are still not ready, and the sort still falls back', [$r12['waiting']['ready'], $r12['waiting']['sorted']['pending']], [false, true]);
        $check('[SC12] ★ once it is live they are ready and the list sorts by price again; the guest stays ready',
            [$r12['live']['ready'], $r12['live']['sorted']['pending'], $r12['live']['sorted']['order'], $r12['live']['guest']], [true, false, 'sort:price:asc', true]);
    }

    $catalogue = (string) @file_get_contents(JPATH_ROOT . '/api/components/com_alfa/src/Controller/CatalogitemsController.php');
    $check('[SC10] the REST catalogue reads the same filter, filter[discount]', str_contains($catalogue, "\$this->modelState->set('filter.discount'"), true);

    echo "\nthe Studio's preview of a variant's price row\n";
    $s = $result['studio'];
    $rule = static fn (string $tag): string => 'DS disposable rule ' . $tag . ' ' . $run;
    $check('[SC9] ★ the preview of a variant lists the rules the engine applies to it: the variant set to take them while its product is excluded, the one set to excluded, the one that follows the product the rules reach',
        [$s['stored']['apply']['rules'], $s['stored']['excluded']['rules'], $s['stored']['follow']['rules']],
        [$s['engine']['apply'], $s['engine']['excluded'], $s['engine']['follow']]);
    $check('[SC9] ★ which are the run\'s rules that reach the product for the first and the third, and none for the second',
        [\in_array($rule('D2'), $s['stored']['apply']['rules'], true), $s['stored']['excluded']['rules'], \in_array($rule('D1'), $s['stored']['follow']['rules'], true), \in_array($rule('D2'), $s['stored']['follow']['rules'], true)],
        [true, [], true, true]);
    $check('[SC9] ★ and says excluded exactly for the variant that takes no rule', [$s['stored']['apply']['excluded'], $s['stored']['excluded']['excluded'], $s['stored']['follow']['excluded']], [false, true, false]);
    $within = static fn (?float $charged, float $after): bool => $charged !== null && abs($charged - $after) < 0.015;
    $check('[SC9] ★ the after-discounts figure of each is what the shop charges the variant, within the cent the two engine runs round to, and the rules take it below the excluded one',
        [$within($s['charged']['apply'], $s['stored']['apply']['after']), $within($s['charged']['excluded'], $s['stored']['excluded']['after']), $within($s['charged']['follow'], $s['stored']['follow']['after']), $s['stored']['apply']['after'] < $s['stored']['excluded']['after']],
        [true, true, true, true]);
    $check('[SC9] ★ the choice its Studio holds now stands in for the stored one: the excluded variant set to take the rules, the variant taking them set as its excluded product, the variant that follows set to excluded, and set as the product again',
        [$s['chosen']['excluded as apply'], $s['chosen']['apply as the product'], [$s['chosen']['follow as excluded']['excluded'], $s['chosen']['follow as excluded']['rules']], $s['chosen']['follow as the product']],
        [$s['stored']['apply'], $s['product'], [true, []], $s['stored']['follow']]);
    $check('[SC9] the product\'s own rows keep the product\'s switch', [$s['product']['excluded'], $s['product']['rules']], [true, []]);
    $check('[SC9] a combination of another product, and a choice that is none of the three, are refused', $s['refused'], ['refused', 'refused']);

    echo "\nthe Options that make a product new\n";
    $f = $result['followed'];
    $check('[SC16] ★ a save of A product counts as new for, 0 to 10 days, owes the price index the product made today, and not the one made thirty days ago nor one with its own New choice', $f['days'], ['new']);
    $check('[SC16] ★ the catalogue job waits to rewrite them', $f['job'], true);
    $check('[SC16] a save that changes neither setting owes nothing', $f['neither'], []);
    $check('[SC16] ★ a save of Counted from, under the rule on days of its own, owes the product made today and the one made thirty days ago and published today', $f['from'], ['new', 'published today']);
    $check('[SC16] with only the rule on days of its own, the shop\'s days owe nothing and Counted from owes the same two', $f['own days alone'], [[], ['new', 'published today']]);
    $check('[SC16] with no published rule that leaves new products out, a change of both owes nothing', $f['no rule'], []);
    $sync = (string) @file_get_contents(JPATH_PLUGINS . '/system/alfasync/src/Extension/Alfasync.php');
    $check('[SC16] a shop\'s own Options save asks it (System - Alfa Commerce Sync)', str_contains($sync, 'PriceIndexSyncService::followNewProductSettings('), true);

    echo "\nthe base of a fixed-amount price change\n";
    $a = $result['adjustBase'];
    ['net' => $aNet, 'final' => $aFinal] = $a['ids'];
    $check('[SC17] ★ the tax applies: the variant adjusting the net price and the one adjusting the final price are priced apart',
        [$a['net']['units'][$aNet] !== null, $a['net']['units'][$aNet] !== $a['net']['units'][$aFinal]], [true, true]);
    $check('[SC17] ★ the index\'s figures of the product and of both variants are the same under either setting', $a['final']['units'], $a['net']['units']);
    $check('[SC17] ★ a price change with no base of its own (an extension\'s) follows the setting, priced live', [$a['net']['live'] !== null, $a['net']['live'] !== $a['final']['live']], [true, true]);
    $check('[SC17] every price row names its base: the column takes start or final and nothing else, and no adjust row of the shop is without one',
        [strtolower((string) ($a['column']['COLUMN_TYPE'] ?? '')), $a['column']['IS_NULLABLE'] ?? null, $a['unbased']], ["enum('start','final')", 'NO', 0]);
    $resetPage = (string) @file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Controller/ResetdefaultsController.php');
    $check('[SC17] Reset to default asks for no rebuild: no list of Options the index follows, no warning, no text for it',
        [\defined(ResetToDefault::class . '::PRICE_INDEX_KEYS'), str_contains($resetPage, 'COM_ALFA_RESET_REBUILD_PROJECTIONS'), $english->hasKey('COM_ALFA_RESET_REBUILD_PROJECTIONS')],
        [false, false, false]);
}

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
$moved = $counted['moved'];

// The tables the shop writes meanwhile are not judged by their count: the run's own products, rules, the reach kept of
// each rule, and its price context and set are looked for in them instead.
$runLeft = BackgroundTables::rowsOf(db: $oracle, prefix: $p, ids: $runIds)
    + BackgroundTables::metaOf(db: $oracle, prefix: $p, names: array_map(static fn (int $id): string => DiscountReach::META_PREFIX . $id, $runIds['discount_id']))
    + $contextRows($oracle);

foreach ($runLeft as $table => $rows) {
    $moved[$table] = ['rows of the run' => $rows];
}

BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] the read of the run\'s price context and its set finds them in this process\'s copies',
    isset($result['error']) ? 'the readings stopped first' : $contextHeld, array_combine(array_map(static fn (string $table): string => $p . $table, array_keys(array_filter($runContext))), array_map('count', array_filter($runContext))));
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$moved, $counted['left']], [[], []]);
$check('[T1] no shop row was changed: the rules, the price contexts and the index were this process\'s copies alone', ProcessSeam::untouched(), []);

echo "\ndiscount scope: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
