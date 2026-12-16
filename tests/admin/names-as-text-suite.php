<?php

/**
 * A NAME SOMEBODY TYPED REACHES A PAGE AS TEXT, ONCE, AND THE REST API AS IT WAS TYPED.
 *
 * The variants grid's bulk Set stock refused a figure below zero with the stock location's name as markup: a name that
 * holds a script ran in the administrator's browser. Joomla's filters take the tags out of a name a form or the REST
 * API writes, so such a name comes only from a row written without them, an importer's or a script's; a name with an
 * ampersand or "5 < 6" from there read wrong too. Other sentences were escaped in part: the REST API answered "S&amp;K
 * 3 is the SKU of", and the administrator printed the product's name beside it as markup.
 *
 * The rule: a refusal's sentence (Refusal) is plain text, as the REST API answers it; a page prints Refusal::markup(),
 * and a model's error, which Joomla's controllers print as markup, is RefusedException::ofModel(). A sentence made for
 * a page has its names escaped once, and comes into a refusal by Refusal::fromMarkup().
 *
 *   [NT1] ★ the rule itself: a sentence's two forms, and back.
 *   [NT2] ★ the stock targets' sentences (InventoryCommands::problemText()), every code: the location's and the
 *         product's names escaped once; the product's own refusals are the same sentences.
 *   [NT3] ★ the bulk Set stock refused (item.bulkStock's markup) and the stock window's by location: the variant's and
 *         the location's names as text.
 *   [NT4] ★ a product save refused: its stock at a location, its SKU, its address, its category, its price: the page
 *         reads the names as typed, the refusal's sentence is plain, with no entity in it.
 *   [NT5] ★ a variant refused (its values, its SKU, its stock, its price) the same way.
 *   [NT6] ★ what the administrator's message area is given: the SKU a copy leaves empty, a currency that cannot leave
 *         service.
 *   [NT7] ★ in Chrome: each of those sentences printed as the dialog prints one and as Joomla's message layout does,
 *         where </noscript> in a name would open the page to it: nothing runs, no name makes an element.
 *   [NT8] ★ the sweep: no administrator or storefront code hands Joomla's messages a refusal's plain sentence, or one
 *         of the name readers' names, without escaping it.
 *   [NT9] the bulk Set stock's count of one variant says the locations, not the count again.
 *   [NT10] ★ the messages a script shows in the administrator's toast, which prints text, are handed to it as text: the
 *         inline edits' and the orders list's answers, whose scripts give them to no other place.
 *   [NT11] ★ a variant an open order line relies on, deleted: the page reads the order as a link to it, the REST API
 *         reads the words alone; the names in both whole, a refusal's link kept wherever the refusal is copied.
 *   [NT12] ★ who shows a failure as text reads its words: a model's error of every kind, a SKU in use thrown to the
 *         list's quick edit, and the field a form disables, whose sentence the REST API matches with Joomla's.
 *   [NT13] ★ an e-mail address in a list's cell reads as it was typed, with a place to break after its @ and no other
 *         element in it.
 *   [T1]  every table holds exactly the rows it held, read on a second connection; no row of the shop's changed.
 *
 * Fixtures: products, a variant field with its value, a category, two stock locations and an order of the run's own, in
 * this process's copies (harness HeldOrders), the work sealed. Their names are written straight to the rows, as an
 * importer would, since no form lets them in.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/names-as-text-suite.php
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

if (!is_file(JPATH_BASE . '/includes/defines.php')) {
    echo "skipped: no Joomla here, run it from a docroot\n";
    exit(2);
}

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\EmailAddress;
use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\QueuedMessages;
use Alfa\Component\Alfa\Administrator\Model\CurrencyModel;
use Alfa\Component\Alfa\Administrator\Model\ItemModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CombinationService;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemWriteService;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SkuInUseException;
use Alfa\Component\Alfa\Administrator\Service\FormRefusals;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryCommands;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

$component = JPATH_ADMINISTRATOR . '/components/com_alfa';
$harness = $component . '/tests/harness/';
require_once $harness . 'BackgroundTables.php';
require_once $harness . 'MailOff.php';
require_once $harness . 'HeldOrders.php';
require_once $harness . 'OwnCatalogue.php';
require_once $harness . 'OwnShop.php';
require_once $harness . 'HeadlessChrome.php';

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
$english->load('lib_joomla', JPATH_ADMINISTRATOR);
$english->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', $component);
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', $component);
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$oracle = BackgroundTables::second();
$pass = 0;
$fail = 0;
$unmeasured = [];

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
};

echo "A name somebody typed reaches a page as text, and the REST API as it was typed\n", str_repeat('=', 70), "\n";

/** A name that runs if it ever reaches a page as markup, and that reads wrong when it is cut or escaped twice. */
$named = static fn (string $word): string => $word . ' A & B 5 < 6 "Q" \'s</noscript><img src=x onerror=hit()>';
/** How a page reads a sentence of markup: its text; what a name made an element of is not read. */
$reads = static fn (string $markup): string => preg_match('/<(?!br>)/', $markup) === 1
    ? 'MARKUP: ' . strip_tags($markup)
    : html_entity_decode(str_replace('<br>', "\n", $markup), ENT_QUOTES | ENT_HTML5, 'UTF-8');
/** Which of the names a text holds whole, as they were typed, with nothing escaped in it. */
$holds = static fn (string $text, string ...$names): array => [
    array_map(static fn (string $name): bool => str_contains($text, $name), $names),
    preg_match('/&(amp|lt|gt|quot|#0?39|apos);/', $text),
];
$whole = static fn (int $names): array => [array_fill(0, $names, true), 0];

$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();
$run = strtoupper(bin2hex(random_bytes(3)));
$tags = $db->setQuery("SELECT lang_code FROM `{$p}languages` WHERE published = 1")->loadColumn() ?: [MultilingualHelper::getDefaultLanguageTag()];
$keys = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), $tags);
$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$result = [];
// Every sentence made for a page, for [NT7].
$printed = [];

HeldOrders::engage($db);
ProcessSeam::engage($db, 'alfa_currencies');
// Two enabled stock locations, the run's own, in this process's copy.
$db->setQuery("UPDATE `{$p}alfa_inventory_locations` SET state = 0, is_default = 0")->execute();
$location = static fn (string $word, int $default): int => ProcessSeam::insert('alfa_inventory_locations', [
    'title' => $named($word), 'location_type' => 'physical', 'capabilities' => 'storage,fulfillment', 'kind' => 'warehouse',
    'is_default' => $default, 'state' => 1, 'ordering' => $default, 'created' => gmdate('Y-m-d H:i:s'),
]);
$shelf = $location('Shelf', 1);
$store = $location('Store', 0);
ProcessSeam::seal();

/** The messages queued by the work, as the message area is given them. */
$queued = static function (callable $work) use ($app): array {
    $app->getMessageQueue(true);
    $work();

    return array_map(static fn (array $message): string => (string) $message['message'], $app->getMessageQueue(true));
};

try {
    $app->loadIdentity(new User(OwnShop::superUser($db, 'names-as-text')));
    $category = OwnCatalogue::category($db, name: 'NT ' . $run);
    $archived = OwnCatalogue::category($db, name: 'NT archived ' . $run);

    /** A record's name in every language, straight to its rows. */
    $rename = static function (string $table, string $key, int $id, string $name) use ($keys): void {
        foreach ($keys as $tag) {
            ProcessSeam::update($table . '_' . $tag, ['name' => $name], [$key => $id]);
        }
    };
    $product = static function (string $word) use ($run, $category, $tags): int {
        $texts = [];

        foreach ($tags as $tag) {
            $tag = MultilingualHelper::normaliseTag(tag: (string) $tag);
            $texts += ['name_' . $tag => $word . ' ' . $run, 'alias_' . $tag => 'nt-' . strtolower($word . '-' . $run) . '-' . $tag];
        }

        $made = ItemWriteService::create()->with($texts + ['state' => 1, 'sku' => 'S&K ' . $word . ' ' . $run, 'categories' => [$category], 'id_category_default' => $category,
            'manage_stock' => 1, 'prices' => [['value' => '10.00', 'price_status' => '1', 'override_type' => 'start']]])->save();

        return $made->saved ? $made->id : throw new RuntimeException('the product was not made: ' . implode(' ', $made->refusals));
    };
    $coat = $product('Coat');
    $scarf = $product('Scarf');
    $rename('alfa_items', 'id_item', $coat, $named('Coat'));
    $rename('alfa_items', 'id_item', $scarf, $named('Scarf'));
    $rename('alfa_categories', 'id_category', $archived, $named('Hats'));
    ProcessSeam::update('alfa_categories', ['state' => 2], ['id' => $archived]);

    // A variant field with one value, and the scarf's variant of it.
    $field = ProcessSeam::insert('alfa_item_fields', ['type' => 'choice', 'state' => 1, 'ordering' => 0]);
    $value = ProcessSeam::insert('alfa_item_field_values', ['item_field_id' => $field, 'state' => 1, 'ordering' => 0]);

    foreach ($keys as $tag) {
        ProcessSeam::link('alfa_item_fields_' . $tag, ['id_item_field' => $field, 'name' => $named('Colour')]);
        ProcessSeam::link('alfa_item_field_values_' . $tag, ['id_item_field_value' => $value, 'name' => $named('Red'), 'alias' => 'red']);
    }

    $variant = CombinationService::create(itemId: $scarf)->with(fields: ['manage_stock' => 1, 'state' => 1])->values(values: [$field => $value])->save();
    $result['fixture'] = [$variant->saved, array_map(static fn (Refusal $refusal): string => $refusal->sentence, $variant->refusals)];
    $red = $variant->id;

    // [NT2]
    $problems = [
        'location_disabled' => ['code' => 'location_disabled', 'location_id' => $store],
        'negative_floor' => ['code' => 'negative_floor', 'location_id' => $store],
        'reserved_floor' => ['code' => 'reserved_floor', 'location_id' => $store, 'item_id' => $scarf, 'combination_id' => $red, 'on_hand' => 4.0, 'reserved' => 3.0, 'requested' => 1.0],
    ];
    $targets = new ReflectionMethod(ItemModel::class, 'targetRefusals');
    $itemModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);

    foreach ($problems as $code => $problem) {
        $markup = (string) InventoryCommands::problemText(itemId: $scarf, combinationId: $red, problem: $problem, titles: InventoryCommands::locationTitles());
        $printed['target ' . $code] = $markup;
        $names = $code === 'reserved_floor' ? [$named('Store'), $named('Scarf'), $named('Red')] : [$named('Store')];
        $result['targets'][$code] = [$holds($reads($markup), ...$names) === $whole(\count($names)), $targets->invoke($itemModel, [$problem]) === [$markup]];
    }

    // [NT3]
    $refused = static function (callable $work): string {
        try {
            $work();

            return 'not refused';
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
    };
    $printed['bulk stock'] = $refused(static fn () => ItemFieldsAdminHelper::bulkLocationStock(itemId: $scarf, combinationIds: [$red], figures: [$store => '-4']));
    $printed['stock window'] = implode('<br>', ItemFieldsAdminHelper::locationStockRefusals(itemId: $scarf, cells: ItemFieldsAdminHelper::locationStockCells(payload: [
        $red => ['stock' => [$store => '-4'], 'stock_baseline' => [$store => '0']],
    ])));

    // [NT4] Each refused save: what the page is given, and the refusal's plain sentence.
    $saves = [
        'stock' => [$coat, ['inventory_stock' => [(string) $store => '-4']], [$named('Store')]],
        'sku' => [$coat, ['sku' => 'S&K Scarf ' . $run], ['S&K Scarf ' . $run, $named('Scarf')]],
        'address' => [$coat, ['alias_' . $keys[0] => 'nt-scarf-' . strtolower($run) . '-' . $keys[0]], [strip_tags($named('Scarf'))]],
        'category' => [$coat, ['categories' => [$category, $archived]], [$named('Hats')]],
        'price' => [$coat, ['prices' => [['value' => '5 & 6', 'price_status' => '1', 'override_type' => 'start']]], ['5 & 6']],
    ];

    foreach ($saves as $what => [$id, $data, $names]) {
        $model = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
        $write = ItemWriteService::change($id)->with($data);
        $written = $write->save();
        $printed['save ' . $what] = implode(' ', $written->refusals);
        $result['saves'][$what] = [$written->saved, $holds($reads($printed['save ' . $what]), ...$names)];
        $result['wantSaves'][$what] = [false, $whole(\count($names))];
    }

    // The same refusal as the REST API reads it: the model's error, its sentence plain and its message the page's.
    $refuse = new ReflectionMethod(ItemModel::class, 'refuseField');
    $refuse->invoke($itemModel, '/sku', $named('Plain'));
    $plainError = $itemModel->getError(null, false);
    $refuse->invoke($itemModel, '/sku', htmlspecialchars($named('Escaped'), ENT_QUOTES, 'UTF-8'), Refusal::INVALID, 'invalid', true);
    $escapedError = $itemModel->getError(null, false);
    $result['doors'] = array_map(
        static fn (mixed $error): array => $error instanceof RefusedException ? [$error->refusal->sentence, $error->getMessage(), $error->refusal->pointer] : ['no refusal'],
        [$plainError, $escapedError],
    );

    // [NT5]
    $sentences = static fn (array $refusals): string => implode(' ', array_map(static fn (Refusal $refusal): string => $refusal->sentence, $refusals));
    $markups = static fn (array $refusals): string => implode(' ', array_map(static fn (Refusal $refusal): string => $refusal->markup(), $refusals));
    $variants = [
        'the same values' => [CombinationService::create(itemId: $scarf)->with(fields: ['state' => 1])->values(values: [$field => $value])->save()->refusals, [$named('Scarf'), $named('Red')]],
        'a SKU taken' => [CombinationService::change(itemId: $scarf, combinationId: $red)->with(fields: ['sku' => 'S&K Coat ' . $run])->save()->refusals, ['S&K Coat ' . $run, $named('Coat')]],
        'its stock' => [CombinationService::change(itemId: $scarf, combinationId: $red)->stock(figures: [$store => '-4'], read: [$store => '0'])->refusals(), [$named('Store')]],
        'a price' => [CombinationService::change(itemId: $scarf, combinationId: $red)->prices(rows: [['value' => '5 < 6']])->refusals(), ['5 < 6']],
    ];

    foreach ($variants as $what => [$refusals, $names]) {
        $printed['variant ' . $what] = $markups($refusals);
        $result['variants'][$what] = [$holds($sentences($refusals), ...$names), $holds($reads($markups($refusals)), ...$names)];
        $result['wantVariants'][$what] = [$whole(\count($names)), $whole(\count($names))];
    }

    // [NT11] An open order line of the red scarf, placed as stock, as an order's placement records one.
    $order = ProcessSeam::insert('alfa_orders', ['reference' => substr('NT' . $run, 0, 20), 'customer_name' => 'NT', 'customer_email' => 'nt@example.com', 'customer_is_guest' => 1,
        'source' => 'admin', 'state' => 1, 'id_currency' => 47, 'id_payment_currency' => 47, 'created' => gmdate('Y-m-d H:i:s'), 'modified' => gmdate('Y-m-d H:i:s')]);
    $line = ProcessSeam::insert('alfa_order_items', ['id_item' => $scarf, 'id_order' => $order, 'id_combination' => $red, 'id_shipment_method' => 0, 'name' => '{}', 'sku' => '', 'quantity' => 2]);
    ProcessSeam::insert('alfa_inventory_line_provenance', ['order_item_id' => $line, 'order_id' => $order, 'item_id' => $scarf, 'combination_id' => $red, 'tracked' => 1, 'created' => gmdate('Y-m-d H:i:s')]);
    $model = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $write = ItemWriteService::change($scarf)->with(['combinations' => [], 'deleted_combination_ids' => (string) $red]);
    (new ReflectionMethod($write, 'prepare'))->invoke($write, $model);
    $deleted = $write->save(model: $model);
    $error = $model->getError(null, false);
    $removed = CombinationService::remove(itemId: $scarf, combinationIds: [$red]);
    $result['held'] = [
        'the form' => [$deleted->saved, implode(' ', $deleted->refusals), $error instanceof RefusedException ? $error->refusal->sentence : 'no refusal'],
        'the variant' => [$removed->saved, $markups($removed->refusals), $sentences($removed->refusals)],
        'the variant, at another place' => [$removed->saved, $markups(array_map(static fn (Refusal $refusal): Refusal => $refusal->at(pointer: '/combinations/0'), $removed->refusals)), $sentences($removed->refusals)],
    ];
    $result['link'] = '<a href="index.php?option=com_alfa&amp;task=order.edit&amp;id=' . $order . '" target="_blank" rel="noopener">';

    // [NT6]
    $copied = [];

    foreach ($keys as $at => $tag) {
        $copied += ['name_' . $tag => 'Copy ' . $run, 'alias_' . $tag => 'nt-copy-' . strtolower($run) . '-' . $at];
    }

    $warnings = ItemWriteService::create()->asCopyOf(originalId: $scarf)->with($copied + ['state' => 1, 'sku' => 'S&K Scarf ' . $run, 'categories' => [$category], 'id_category_default' => $category])->save()->warnings;
    $printed['a copy\'s SKU'] = implode(' ', array_column($warnings, 'message'));
    $result['copy'] = $holds($reads($printed['a copy\'s SKU']), 'S&K Scarf ' . $run, $named('Scarf'));
    $currencies = $factory->createModel('Currency', 'Administrator', ['ignore_request' => true]);
    $db->setQuery("UPDATE `{$p}alfa_currencies` SET name = " . $db->quote(strip_tags($named('Euro'))))->execute();
    $published = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_currencies` WHERE state = 1")->loadColumn());
    ['keep' => $left, 'refusals' => $refusals] = (new ReflectionMethod(CurrencyModel::class, 'protectedCurrencies'))->invoke($currencies, $published);
    $keepsOut = new ReflectionMethod(CurrencyModel::class, 'alfaKeepsOut');
    $printed['currencies'] = implode(' ', $queued(static fn () => $keepsOut->invoke($currencies, $left, $refusals)));
    $result['currencies'] = $holds($reads($printed['currencies']), strip_tags($named('Euro')));
} catch (Throwable $e) {
    $check('the run went through', $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
} finally {
    ProcessSeam::unseal();
}

echo "\nthe rule\n";
$name = $named('Name');
$refusal = new Refusal(code: 'taken', sentence: $name, pointer: '/sku');
$check('[NT1] ★ a refusal\'s sentence is as it was typed, its page form the same text with no element in it', [$refusal->sentence, $reads($refusal->markup())], [$name, $name]);
$check('[NT1] ★ a sentence made for a page comes in as plain text and goes out once escaped', [
    Refusal::fromMarkup(code: 'taken', markup: $refusal->markup())->sentence, Refusal::fromMarkup(code: 'taken', markup: $refusal->markup())->markup() === $refusal->markup(),
], [$name, true]);
$check('[NT1] ★ a model\'s error is printed as the page\'s form, a service\'s is plain text; both carry the one refusal', [
    $reads(RefusedException::ofModel(refusal: $refusal)->getMessage()), (new RefusedException(refusal: $refusal))->getMessage(), RefusedException::ofModel(refusal: $refusal)->refusal === $refusal,
], [$name, $name, true]);
$check('fixture: the variant of the run\'s own value is made', $result['fixture'] ?? null, [true, []]);

echo "\nthe stock\n";
$check('[NT2] ★ every stock sentence names the location, the product and the variant as they were typed, and the product\'s own refusals are the same sentences', $result['targets'] ?? null, array_fill_keys(['location_disabled', 'negative_floor', 'reserved_floor'], [true, true]));
$check('[NT3] ★ the bulk Set stock refused: the variant\'s and the location\'s names are text', $holds($reads($printed['bulk stock'] ?? ''), $named('Red'), $named('Store')), $whole(2));
$check('[NT3] ★ the stock window refused by location: the same', $holds($reads($printed['stock window'] ?? ''), $named('Red'), $named('Store')), $whole(2));

echo "\nthe saves\n";
$check('[NT4] ★ a product save refused for its stock, its SKU, its address, its category or its price reads the names as typed', $result['saves'] ?? null, $result['wantSaves'] ?? []);
$check('[NT4] ★ a field refused by a model: the sentence plain for the REST API, the message the page\'s, from a plain sentence and from one made for a page', array_map(
    static fn (array $door): array => [$door[0], $reads((string) ($door[1] ?? '')), $door[2] ?? ''],
    $result['doors'] ?? [],
), [[$named('Plain'), $named('Plain'), '/sku'], [$named('Escaped'), $named('Escaped'), '/sku']]);
$check('[NT5] ★ a variant refused for its values, its SKU, its stock or its price: plain for the REST API, text on the page', $result['variants'] ?? null, $result['wantVariants'] ?? []);
$check('[NT6] ★ a copy that leaves its SKU empty names the SKU and the product that holds it', $result['copy'] ?? null, $whole(2));
$check('[NT6] ★ a currency that cannot leave service is named as typed', $result['currencies'] ?? null, $whole(1));

$check('[NT1] ★ a sentence made for a page keeps a link to a screen of the component and the end of a line; any other markup in it is words', [
    Refusal::fromMarkup(code: 'x', markup: 'A &amp; B<br><a href="index.php?option=com_alfa&amp;view=orders">5 &lt; 6</a>')->sentence,
    Refusal::fromMarkup(code: 'x', markup: 'A &amp; B<br><a href="index.php?option=com_alfa&amp;view=orders">5 &lt; 6</a>')->markup(),
    Refusal::fromMarkup(code: 'x', markup: $name)->sentence, Refusal::fromMarkup(code: 'x', markup: $name)->markup() === $refusal->markup(),
    Refusal::fromMarkup(code: 'x', markup: '<a href="javascript:hit()">A<a href="index.php?option=com_users">B')->markup(),
], ['A & B 5 < 6', 'A &amp; B<br><a href="index.php?option=com_alfa&amp;view=orders">5 &lt; 6</a>', $name, true, '&lt;a href=&quot;javascript:hit()&quot;&gt;A&lt;a href=&quot;index.php?option=com_users&quot;&gt;B']);

$link = $result['link'] ?? 'no order';

foreach ($result['held'] ?? ['a variant an order relies on' => [true, '', '']] as $what => [$saved, $page, $words]) {
    $text = strip_tags($page);
    $check("[NT11] ★ {$what}: refused, the order a link on the page, its names whole", [$saved, substr_count($page, $link), substr_count($page, '<'), $holds(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $named('Red'))], [false, 1, 2, $whole(1)]);
    $check("[NT11] ★ {$what}: the sentence of the REST API is the words alone, the same the page reads", [$words, str_contains($words, '<a '), $holds($words, $named('Red'))], [html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'), false, $whole(1)]);
}

// [NT12]
try {
    $words = array_map(RefusedException::textOf(...), [
        RefusedException::ofModel(refusal: $refusal), new DeleteRefusedException($refusal->markup(), $name), new RuntimeException($refusal->markup()), $refusal->markup(), false,
    ]);
} catch (Throwable $e) {
    $words = $e->getMessage();
}

$check('[NT12] ★ a model\'s error as text: a refusal, a refused delete, another failure, a sentence, none', $words, [$name, $name, $name, $name, '']);
$check('[NT12] ★ a SKU in use, thrown to the list\'s quick edit, which shows text', (new SkuInUseException(refusal: $refusal))->getMessage(), $name);
$form = new Form('names-as-text');
$form->load('<form><field name="size" type="text" disabled="true" translateLabel="false" label="' . htmlspecialchars('A & B "Q" \'s', ENT_QUOTES | ENT_XML1, 'UTF-8') . '" /></form>');

try {
    $form->validate(['size' => '1']);
    $thrown = 'nothing';
} catch (RuntimeException $e) {
    $thrown = $e->getMessage();
}

$check('[NT12] ★ a field the form disables: Joomla\'s sentence and the refusal\'s are one, its label with an ampersand and quotation marks, at the field', [
    array_map(static fn (Refusal $one): array => [$one->sentence === $thrown, $one->pointer], FormRefusals::of(form: $form, data: ['size' => '1'])), str_contains($thrown, 'A & B "Q" \'s'),
], [[[true, '/size']], true]);

// [NT7] Printed as the two places print them: the dialog's paragraph, and Joomla's message layout, whose copy for a
// page without scripts stands in <noscript>.
echo "\nin the browser\n";
$layout = (string) file_get_contents(JPATH_ROOT . '/layouts/joomla/system/message.php');
$check('[NT7] Joomla\'s message layout still prints the messages in <noscript>, as they are', [str_contains($layout, '$msgOutput .= $msg;'), str_contains($layout, "'<noscript>' . \$msgOutput . '</noscript>'")], [true, true]);

$check('[NT7] the sentences of every arm above are there to print: the targets, the bulk and the window\'s, the saves, the variants, the copy, the currencies',
    [\count($printed), \count(array_filter($printed, static fn (string $markup): bool => $markup !== '' && $markup !== 'not refused'))], [16, 16]);

if (HeadlessChrome::binary() === '') {
    $unmeasured[] = '[NT7]';
} else {
    $seen = HeadlessChrome::session(
        '<script>window.ran = 0; window.hit = () => { window.ran++; };</script><div id="queue"><noscript>'
            . implode('', array_map(static fn (string $markup): string => '<div class="alert">' . $markup . '</div>', $printed)) . '</noscript></div><div id="dialog"></div>',
        static function (HeadlessChromeTab $tab) use ($printed): mixed {
            $tab->evaluate('document.getElementById("dialog").innerHTML = ' . json_encode(implode('', array_map(static fn (string $markup): string => '<p>' . $markup . '</p>', $printed))) . ';');
            $tab->wait(600);

            return $tab->evaluate('({ran: window.ran, made: document.querySelectorAll("img").length, paragraphs: document.querySelectorAll("#dialog p").length})');
        },
    );
    $check('[NT7] ★ ' . \count($printed) . ' sentences printed as the dialog and the message area print them: nothing ran and no name made an element', $seen, ['ran' => 0, 'made' => 0, 'paragraphs' => \count($printed)]);
}

// [NT8] The code, statement by statement: what is handed to the message area or kept as a save's warning.
echo "\nthe code\n";
$readers = '~->sentence\b|labelFor\(|nameForStaff\(|->statusName\(|->storedName\(|currencyNames\(|->number_formatted\b|\[\'name\'\]|basename\(~';
$handed = [];
/** A file's code, its comments left out. */
$codeOf = static function (string $path): string {
    $code = '';

    foreach (token_get_all((string) file_get_contents($path)) as $token) {
        $code .= \is_array($token) ? (\in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]) : $token;
    }

    return $code;
};

foreach ([$component . '/src', JPATH_ROOT . '/components/com_alfa/src'] as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        preg_match_all('~->(?:enqueueMessage|setMessage|warn)\([^;]*;~', $codeOf($file->getPathname()), $statements);

        foreach ($statements[0] as $statement) {
            if (preg_match($readers, $statement) === 1 && preg_match('~htmlspecialchars\(|->markup\(\)|escape\(~', $statement) !== 1) {
                $handed[] = $file->getBasename() . ': ' . mb_substr((string) preg_replace('/\s+/', ' ', $statement), 0, 140);
            }
        }
    }
}

$check('[NT8] ★ no message is given a refusal\'s plain sentence or a name as it was typed', $handed, []);
$check('[NT9] one variant set at one location, and at two', [
    Text::plural('COM_ALFA_COMBI_BULK_STOCK_DONE', 1, Text::plural('COM_ALFA_COMBI_BULK_STOCK_AT', 1)),
    Text::plural('COM_ALFA_COMBI_BULK_STOCK_DONE', 1, Text::plural('COM_ALFA_COMBI_BULK_STOCK_AT', 2)),
], ['Stock set for 1 variant at 1 location.', 'Stock set for 1 variant at 2 locations.']);

// [NT10]
$app->getMessageQueue(true);
$app->enqueueMessage($refusal->markup() . '<br>Again', 'warning');
$told = QueuedMessages::asText($app->getMessageQueue(true));
$check('[NT10] ★ a queued message reads as it was typed in the toast', $told, [['message' => $name . ' Again', 'type' => 'warning']]);
$queuedToScripts = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($component . '/src', FilesystemIterator::SKIP_DOTS)) as $file) {
    $code = $file->getExtension() === 'php' ? $codeOf($file->getPathname()) : '';

    if (preg_match('/json_encode\(\$response\)/', $code) === 1 && str_contains($code, 'getMessageQueue(true)')) {
        $queuedToScripts[$file->getBasename()] = preg_match_all('/getMessageQueue\(true\)/', $code) === preg_match_all('/QueuedMessages::asText\([^;]*getMessageQueue\(true\)/', $code);
    }
}

ksort($queuedToScripts);
$check('[NT10] ★ both answers that carry the queue to a script carry it as text', $queuedToScripts, ['HasInlineEditTrait.php' => true, 'OrderController.php' => true]);
$scripts = static fn (string $file): string => (string) file_get_contents(JPATH_ROOT . '/media/com_alfa/js/admin/' . $file);
$check('[NT10] the toast prints text, and the two scripts give their answers\' messages to it', [
    str_contains($scripts('toast.js'), 'document.createTextNode(String(message))'),
    str_contains($scripts('inline-edit.js'), 'res.messages.forEach(function (m) { notify(m.message, mapType(m.type)); });'),
    str_contains($scripts('orders-list.js'), "Alfa.notify(msg.message, MESSAGE_TYPE_MAP[msg.type] || 'default');"),
], [true, true, true]);

// [NT13]
$address = EmailAddress::markup($name . '@example.com');
$check('[NT13] ★ an e-mail address in a list\'s cell: the text as typed, a place to break after its @, no other element', [
    $reads(str_replace('@<wbr>', '@', $address)), substr_count($address, '@<wbr>'),
], [$name . '@example.com', 1]);

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no row of the shop\'s changed', ProcessSeam::untouched(), []);

echo "\nnames as text: {$pass} passed, {$fail} failed\n";

exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));
