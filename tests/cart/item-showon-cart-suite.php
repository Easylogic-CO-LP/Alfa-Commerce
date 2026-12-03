<?php

/**
 * A PRODUCT'S FIELD THAT ITS VISIBILITY RULE HIDES IS NO PART OF THE CART LINE.
 *
 * A product's fields carry visibility rules (ShowOn). The browser hides a field its rule hides and sends nothing for
 * it; the cart writer (CartLineWriter::add(), through asOffered()) judges the same rules on what the request sends
 * (ItemConfigurationHelper::hiddenFields()) and drops a hidden field's value before the line is priced, validated or
 * stored, so a request that sends one anyway (an old page, a hand made post, an edit that kept it) buys what the
 * customer saw. The product of this run: a price of 10 and three option fields, in this order:
 *
 *   Gift wrap   Yes, No           free
 *   Ribbon      Red               required, +5, shows only while Gift wrap is Yes
 *   Packaging   Box               required, free, no rule
 *
 *   [SC1] ★ Gift wrap No with Ribbon Red sent: the line is added, Ribbon is not stored on it (its configuration is
 *         Gift wrap No and Packaging Box), and it is the line Gift wrap No with no Ribbon makes.
 *   [SC2] ★ its price is not added: that line costs what the line with no Ribbon costs; Gift wrap Yes with Ribbon
 *         Red costs more (the +5 counted while Ribbon shows).
 *   [SC3] ★ a hidden required field does not block: Gift wrap No with no Ribbon is added.
 *   [SC4] ★ a shown required field blocks: Gift wrap Yes with no Ribbon is refused, naming Ribbon, and writes no line;
 *         a required field with no rule blocks as before: no Packaging is refused, naming Packaging.
 *   [SC5] ★ an edit of a line goes the same way: a line of Gift wrap Yes and Ribbon Red edited to Gift wrap No, with
 *         Ribbon still sent, keeps no Ribbon and costs what the line with no Ribbon costs.
 *   [SC6] ★ a line stored while Ribbon showed, after its rule changed (Ribbon now shows only while Gift wrap is No):
 *         its rows are left as they are, and the cart reads it without Ribbon (CartLineConfiguration::rowsOf()): its
 *         summary has no Ribbon, it costs what the line with no Ribbon costs and the cart's total is that cost; the
 *         order placed from it (the placement's own freeze of the line's money and of its fields, on an order of this
 *         run) holds that cost and no Ribbon; an add of what the line now is merges into it.
 *   [T1]  every table holds exactly the rows it held, read on a second connection, but those the shop writes on its
 *         own meanwhile (harness BackgroundTables).
 *
 * Fixtures: a published category, a published product priced 10 that manages no stock, three choice fields scoped
 * to the category with their option rows, one cart of this run's own per case and, for [SC6], an order of this run
 * (InventoryFixtures::order()), all written inside the fixture transaction and rolled back. No shop product is read or changed and no stock is read or moved. The browser's half
 * of the same rules (the same fields hidden, the same values sent) is tests/item/item-showon-twins-suite.php.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/cart/item-showon-cart-suite.php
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

use Alfa\Component\Alfa\Administrator\Service\Cart\AddToCartCommand;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Service\Cart\OpenedCart;
use Alfa\Component\Alfa\Site\Service\Checkout\OrderPlacement;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CartInternals.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
$app->loadDocument();
$app->loadIdentity(new User(0));

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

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

echo "A product's field that its visibility rule hides is no part of the cart line\n", str_repeat('=', 76), "\n";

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

$before = $census();
// When the run began: a committed write of an order's facts owes the shop's checks a delayed run that no id of the run
// names. Every write of the run is inside the fixture transaction and rolled back with what it owed; the teardown
// withdraws those owed since then all the same, and the census proves none is left (DelayedRuns).
$since = DelayedRuns::since(db: $db);
// The run's orders, for the census: the fixture transaction rolls them back with the tasks they owed.
$runOrders = [];
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'SC' . $run);
// Registered after the fixtures' own teardown, so at shutdown it runs after it, outside any transaction.
register_shutdown_function(static fn () => DelayedRuns::withdraw(db: $db, since: $since));
$fx->begin();

try {
    $currency = (int) Currency::getDefault()->getId();

    // THE PRODUCT. Every row is written before the product is first read: the field loader keeps what it read.
    $category = $fx->category(1);
    $itemId = $fx->item(columns: [
        'state' => 1, 'manage_stock' => 0, 'is_virtual' => 0, 'quantity_min' => 1, 'quantity_step' => 1, 'weight' => 0,
        'publish_up' => gmdate('Y-m-d H:i:s', time() - 60), 'publish_down' => gmdate('Y-m-d H:i:s', time() + 1800),
        'id_category_default' => $category,
    ]);
    $fx->price(itemId: $itemId, combinationId: null, value: 10.0);

    $wrap = $fx->choiceField(values: ['Yes', 'No'], categoryId: $category);
    $ribbon = $fx->choiceField(values: ['Red'], categoryId: $category);
    $packaging = $fx->choiceField(values: ['Box'], categoryId: $category);
    [$wrapId, $ribbonId, $packagingId] = [$wrap['field_id'], $ribbon['field_id'], $packaging['field_id']];
    [$yes, $no, $red, $box] = [$wrap['values']['Yes'], $wrap['values']['No'], $ribbon['values']['Red'], $packaging['values']['Box']];

    // Ribbon shows only while Gift wrap is Yes, as the field's rule builder writes it; Ribbon and Packaging are required.
    $rule = ['match' => 'all', 'action' => 'show', 'rules' => [['operand' => $wrapId . '.value', 'operator' => '=', 'value' => $yes]]];
    $db->setQuery(
        'UPDATE ' . $db->quoteName('#__alfa_item_fields') . ' SET required = 1, params = '
        . $db->quote((string) json_encode(['showon' => json_encode($rule), 'showon_effect' => 'hide']))
        . ' WHERE id = ' . (int) $ribbonId,
    )->execute();
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_item_fields') . ' SET required = 1 WHERE id = ' . (int) $packagingId)->execute();

    // The product offers each value as an option; Ribbon Red adds 5.
    foreach ([[$yes, null, null], [$no, null, null], [$red, '+', 5.0], [$box, null, null]] as $ordering => [$valueId, $operation, $amount]) {
        $option = (object) [
            'item_id' => $itemId, 'value_id' => $valueId, 'operation' => $operation,
            'amount' => $amount, 'apply_on' => $operation === null ? null : 'start', 'ordering' => $ordering,
        ];
        $db->insertObject('#__alfa_item_option_values', $option, 'id');
    }

    $loaded = ItemFieldsHelper::getDataForItem($itemId);
    $names = [];
    $rules = [];

    foreach ($loaded->fields as $field) {
        $names[(int) $field->id] = (string) ($field->display_name ?? '');
        $rules[(int) $field->id] = isset($field->params_decoded['showon']);
    }

    check(
        'fixture: the product offers its three fields, in their order, Ribbon\'s rule kept by the field loader',
        [array_keys($names), $rules[$ribbonId] ?? null],
        [[$wrapId, $ribbonId, $packagingId], true],
    );

    // ONE CART PER CASE, so no two cases merge into one line.
    $cart = static function () use ($db, $currency): int {
        $row = (object) [
            'id_payment' => 0, 'id_shipment' => 0,
            'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0,
            'id_currency' => $currency, 'id_customer' => 0,
            'added' => gmdate('Y-m-d H:i:s'), 'updated' => gmdate('Y-m-d H:i:s'),
            'recognize_key' => bin2hex(random_bytes(32)),
        ];
        $db->insertObject('#__alfa_cart', $row, 'id');

        return (int) $row->id;
    };

    $open = static fn (int $cartId): OpenedCart => CartInternals::open($cartId, CartSubject::shopper(new User(0)));

    /** Add to a cart what a request sends (field => value), as the buy form posts it (opt[]): the line, and the refusals told. */
    $add = static function (int $cartId, array $sent, int $editLineId = 0) use ($open, $app, $itemId): array {
        $app->getMessageQueue(true);
        $command = new AddToCartCommand(
            itemId: $itemId,
            quantity: 1,
            selection: ['selection' => [], 'optionValueIds' => $sent, 'payloads' => []],
            editLineId: $editLineId,
        );
        $lineId = $open($cartId)->lines->add($command);
        $told = [];

        foreach ($app->getMessageQueue(true) as $message) {
            if (\in_array($message['type'] ?? '', ['warning', 'error'], true)) {
                $told[] = (string) $message['message'];
            }
        }

        return ['line' => $lineId === false ? 0 : (int) $lineId, 'told' => $told];
    };

    /** What a line keeps of the configuration: field => value, from its stored rows. */
    $stored = static function (int $lineId) use ($db, $p): array {
        $out = [];

        foreach ($db->setQuery(
            "SELECT id_item_field, id_item_field_value FROM `{$p}alfa_cart_item_fields` WHERE id_cart_item = " . $lineId
            . ' ORDER BY id_item_field',
        )->loadObjectList() ?: [] as $row) {
            $out[(int) $row->id_item_field] = (int) $row->id_item_field_value;
        }

        return $out;
    };

    /** What a cart's one line costs, as the cart prices it (null when it is not priced). */
    $cost = static function (int $cartId) use ($open): ?string {
        $lines = $open($cartId)->hydrator->current()->lines();
        $line = reset($lines);

        return \is_object($line) && \is_object($line->data->price ?? null)
            ? sprintf('%.4f', $line->data->price->getTotal()->getAmount())
            : null;
    };

    $lineCount = static fn (int $cartId): int => (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_cart_items` WHERE id_cart = " . $cartId,
    )->loadResult();

    // The line Gift wrap No makes with no Ribbon sent: what the hidden cases must equal.
    $plainCart = $cart();
    $plain = $add($plainCart, [$wrapId => $no, $packagingId => $box]);

    // [SC3]
    check('[SC3] ★ a hidden required field does not block: Gift wrap No, no Ribbon, is added', [$plain['line'] > 0, $plain['told']], [true, []]);
    check('[SC3] its line keeps Gift wrap No and Packaging Box', $stored($plain['line']), [$wrapId => $no, $packagingId => $box]);

    // [SC1]
    $hiddenCart = $cart();
    $hidden = $add($hiddenCart, [$wrapId => $no, $ribbonId => $red, $packagingId => $box]);
    check('[SC1] ★ Gift wrap No with Ribbon Red sent is added', [$hidden['line'] > 0, $hidden['told']], [true, []]);
    check('[SC1] ★ Ribbon is not stored on the line: it keeps Gift wrap No and Packaging Box', $stored($hidden['line']), [$wrapId => $no, $packagingId => $box]);

    // [SC2]
    $shownCart = $cart();
    $shown = $add($shownCart, [$wrapId => $yes, $ribbonId => $red, $packagingId => $box]);
    $plainCost = $cost($plainCart);
    $hiddenCost = $cost($hiddenCart);
    $shownCost = $cost($shownCart);
    check('[SC2] fixture: Gift wrap Yes with Ribbon Red is added and keeps Ribbon (what the add was told: none)', [$shown['line'] > 0, $shown['told'], $stored($shown['line'])], [true, [], [$wrapId => $yes, $ribbonId => $red, $packagingId => $box]]);
    check('[SC2] fixture: every line is priced', [$plainCost !== null, $hiddenCost !== null, $shownCost !== null], [true, true, true]);
    check('[SC2] ★ the hidden Ribbon\'s price is not added: the line costs what the line with no Ribbon costs', $hiddenCost, $plainCost);
    check('[SC2] ★ while Ribbon shows, its +5 is counted: that line costs more', (float) $shownCost > (float) $plainCost, true);

    // [SC4]
    $refusedCart = $cart();
    $refused = $add($refusedCart, [$wrapId => $yes, $packagingId => $box]);
    check(
        '[SC4] ★ a shown required field blocks: Gift wrap Yes with no Ribbon is refused, naming Ribbon, and writes no line',
        [$refused['line'], \in_array(Text::sprintf('COM_ALFA_CART_FIELD_REQUIRED', $names[$ribbonId]), $refused['told'], true), $lineCount($refusedCart)],
        [0, true, 0],
    );
    $noPackaging = $add($refusedCart, [$wrapId => $no]);
    check(
        '[SC4] ★ a required field with no rule blocks as before: no Packaging is refused, naming Packaging',
        [$noPackaging['line'], \in_array(Text::sprintf('COM_ALFA_CART_FIELD_REQUIRED', $names[$packagingId]), $noPackaging['told'], true), $lineCount($refusedCart)],
        [0, true, 0],
    );

    // [SC5]
    $editCart = $cart();
    $first = $add($editCart, [$wrapId => $yes, $ribbonId => $red, $packagingId => $box]);

    // Read before the edit: the edit is what takes Ribbon off this line.
    check(
        '[SC5] fixture: the line of Gift wrap Yes and Ribbon Red is added and keeps Ribbon (what the add was told: none)',
        [$first['line'] > 0, $first['told'], $stored($first['line'])[$ribbonId] ?? null],
        [true, [], $red],
    );
    $edited = $add($editCart, [$wrapId => $no, $ribbonId => $red, $packagingId => $box], $first['line']);
    check(
        '[SC5] ★ edited to Gift wrap No with Ribbon still sent, the same line keeps no Ribbon and costs what the line with no Ribbon costs',
        [$edited['line'] === $first['line'], $edited['told'], $stored($first['line']), $cost($editCart), $lineCount($editCart)],
        [true, [], [$wrapId => $no, $packagingId => $box], $plainCost, 1],
    );

    // [SC6] A line stored while Ribbon showed. Then Ribbon's rule changes: it shows only while Gift wrap is No. The
    // product is read again, as the next request reads it; the line's rows are not touched.
    $staleCart = $cart();
    $stale = $add($staleCart, [$wrapId => $yes, $ribbonId => $red, $packagingId => $box]);
    $staleBefore = $cost($staleCart);
    check(
        '[SC6] fixture: the line of Gift wrap Yes and Ribbon Red is added, keeps Ribbon and costs more than the line with no Ribbon (what the add was told: none)',
        [$stale['line'] > 0, $stale['told'], $stored($stale['line'])[$ribbonId] ?? null, (float) $staleBefore > (float) $plainCost],
        [true, [], $red, true],
    );

    $changed = ['match' => 'all', 'action' => 'show', 'rules' => [['operand' => $wrapId . '.value', 'operator' => '=', 'value' => $no]]];
    $db->setQuery(
        'UPDATE ' . $db->quoteName('#__alfa_item_fields') . ' SET params = '
        . $db->quote((string) json_encode(['showon' => json_encode($changed), 'showon_effect' => 'hide']))
        . ' WHERE id = ' . (int) $ribbonId,
    )->execute();
    ItemFieldsHelper::clearCache();

    $read = $open($staleCart);
    $lines = $read->hydrator->current()->lines();
    $line = reset($lines);
    $listed = \is_object($line) ? array_map(static fn (object $entry): int => (int) $entry->field_id, (array) ($line->fields ?? [])) : [];
    sort($listed);
    $expectedListed = [$wrapId, $packagingId];
    sort($expectedListed);
    check('[SC6] ★ the line\'s rows are left as they are: Ribbon is still stored', $stored($stale['line'])[$ribbonId] ?? null, $red);
    check(
        '[SC6] ★ the cart reads the line without Ribbon: its summary lists Gift wrap and Packaging, it costs what the line with no Ribbon costs, and the cart\'s total is that cost',
        [$listed, $cost($staleCart), sprintf('%.4f', $read->computation->totals()->total()->getAmount())],
        [$expectedListed, $plainCost, $plainCost],
    );

    // The order placed from it: the placement's own freeze of each line's money and of its fields, on an order of
    // this run whose one line stands for the line placed.
    $placement = new OrderPlacement(CartInternals::placement($open($staleCart)), null, CartSubject::shopper(new User(0)));
    $freezeLine = \Closure::bind(static fn (OrderPlacement $o, object $l): array => $o->freezeLineFromCartItem($l), null, OrderPlacement::class);
    $freezeFields = \Closure::bind(static fn (OrderPlacement $o, array $ids, int $orderId) => $o->freezeCartLineExtras($ids, $orderId), null, OrderPlacement::class);
    $order = $fx->order([['item_id' => $itemId, 'combination_id' => null, 'quantity' => 1]]);
    $runOrders[] = (int) $order['order_id'];
    $frozen = $freezeLine($placement, $line);
    $freezeFields($placement, $order['line_ids'], (int) $order['order_id']);
    $orderFields = array_map('intval', $db->setQuery(
        "SELECT id_item_field FROM `{$p}alfa_order_item_fields` WHERE id_order_item = " . (int) $order['line_ids'][0] . ' ORDER BY id_item_field',
    )->loadColumn() ?: []);
    check(
        '[SC6] ★ the order holds the line at that cost and with Gift wrap and Packaging, no Ribbon',
        [sprintf('%.4f', $frozen['money']->totalTaxIncl->getAmount()), $orderFields],
        [$plainCost, $expectedListed],
    );

    $merged = $add($staleCart, [$wrapId => $yes, $packagingId => $box]);
    check(
        '[SC6] ★ an add of what the line now is (Gift wrap Yes, Packaging Box) merges into it',
        [$merged['line'] === $stale['line'], $merged['told'], $lineCount($staleCart)],
        [true, [], 1],
    );
} catch (\Throwable $thrown) {
    check('the suite ran to its end', \get_class($thrown) . ': ' . $thrown->getMessage() . ' @ ' . basename($thrown->getFile()) . ':' . $thrown->getLine(), null);
} finally {
    $app->getMessageQueue(true);
    $fx->rollback();
    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started.
    DelayedRuns::withdraw(db: $db, since: $since);
}

$after = $census();
$moved = [];

foreach ($before as $key => $count) {
    if (($after[$key] ?? null) !== $count && !BackgroundTables::owns(table: $key, prefix: $p)) {
        $moved[$key] = [$count, $after[$key] ?? null];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [T1] {$busy}\n";
}

check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);
check('[T1] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $runOrders), []);
check('[T1] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);

echo "\nitem showon cart: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
