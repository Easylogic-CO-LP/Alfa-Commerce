<?php

/**
 * Over the REST API: coupons on a placed order, with the order screen's rules, and the orders changed since a time.
 *
 * [C1] POST .../coupons adds a code: 200, the order's coupons block names it with what it takes off, the order's
 *      discount total says it, and the history records it
 * [C2] refusals: the same code again (409 on_order), a code no rule has (409 not_found), no code (422 /code), a key
 *      the verb does not take (422), replaces that is not a coupon's id (422 /replaces)
 * [C3] DELETE .../coupons/:couponId removes it: 200, the block empty and the discount gone; again, 404
 * [S1] filter[changed_since] lists an order with a history entry at or after the bound and leaves out one whose
 *      history is older; a bound inside the second of the entry still lists it; a bound that is not a date answers 400
 *
 * Fixtures: the disputes suites' kit (DisputeKit.php) for its disposable paid orders and their teardown, and a
 * disposable coupon of this run's own (5.00 off the order, no conditions, no targeting), removed before the census. All
 * of it is rows of a run of the suite's own tables (harness IsolatedRun, word zocs), as every request's writes are,
 * dropped with it; the census reads the shop's tables on their own prefix, and no statement of the run may name one.
 *
 * Run where the disputes suites run (tests/disputes holds DisputeKit.php, the harness ApiCall.php), as the site user,
 * from the site's root:
 *
 *   php administrator/components/com_alfa/tests/orders/order-api-coupons-sync-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

require_once __DIR__ . '/../disputes/DisputeKit.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';

use Joomla\CMS\Factory;

$k = new DisputeKit('order-api-coupons-sync', run: 'zocs');
$db = $k->db;
$api = ApiCall::open($db, (string) Factory::getApplication()->get('secret'));
register_shutdown_function(static fn () => $api->close());
$call = static fn (string $method, string $path, ?array $body = null): array => $api->request($method, $path, $body, raw: true);
$error = static fn (array $answer): array => [
    (int) $answer['status'],
    (string) ($answer['json']['errors'][0]['source']['pointer'] ?? ''),
    (string) ($answer['json']['meta']['code'] ?? ''),
];
$coupons = static fn (array $answer): array => (array) ($answer['json']['data']['attributes']['coupons'] ?? []);
$discount = static fn (array $answer): string => (string) ($answer['json']['data']['attributes']['discount_total']['amount'] ?? '');

// The run's coupon: 5.00 off the order, open to everyone, combining with every class (an automatic rule the shop runs
// may already be on a fresh order) and taking lines whose price was set by hand (the kit's lines are).
$code = 'APISUITE' . $k->run;
$now = gmdate('Y-m-d H:i:s');
$rule = (object) [
    'code' => $code, 'discount_class' => 'order', 'action' => 'amount', 'action_value' => '5.00000000', 'overridden_lines' => 'allow',
    'combines_product' => 1, 'combines_order' => 1, 'combines_shipping' => 1, 'state' => 1, 'created' => $now, 'modified' => $now,
];
$db->insertObject('#__alfa_cart_rules', $rule, 'id');
$ruleId = (int) $rule->id;
$dropRule = static function () use ($db, $ruleId): void {
    $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_cart_rules') . ' WHERE ' . $db->quoteName('id') . ' = ' . $ruleId)->execute();
};
register_shutdown_function($dropRule);

// [C1]
[$o1] = $k->paidOrder();
$mark = $k->mark($o1);
$added = $call('POST', "v1/alfa/orders/{$o1}/coupons", ['code' => strtolower($code)]);
$held = $coupons($added)[0] ?? [];
$k->check('[C1] a code added: 200, the coupons block names it with what it takes off, the discount total says it, the history records it', [
    (int) $added['status'], [$held['code'] ?? null, $held['id_cart_rule'] ?? null, $held['discount_class'] ?? null, $held['value_tax_incl']['amount'] ?? null],
    $discount($added), $k->events($o1, $mark),
], [200, [$code, $ruleId, 'order', '5.00'], '5.00', ['coupon.added']]);
$couponId = (int) ($held['id'] ?? 0);

// [C2]
$k->check('[C2] refusals: the code again (on_order), a code no rule has (not_found), no code, a key not taken, replaces not an id', [
    $error($call('POST', "v1/alfa/orders/{$o1}/coupons", ['code' => $code])),
    $error($call('POST', "v1/alfa/orders/{$o1}/coupons", ['code' => 'NOSUCH' . $k->run])),
    $error($call('POST', "v1/alfa/orders/{$o1}/coupons", [])),
    $error($call('POST', "v1/alfa/orders/{$o1}/coupons", ['code' => $code, 'colour' => 'red'])),
    $error($call('POST', "v1/alfa/orders/{$o1}/coupons", ['code' => $code, 'replaces' => 'first'])),
], [
    [409, '', 'on_order'],
    [409, '', 'not_found'],
    [422, '/code', ''],
    [422, '/colour', ''],
    [422, '/replaces', ''],
]);

// [C3]
$removed = $call('DELETE', "v1/alfa/orders/{$o1}/coupons/{$couponId}");
$k->check('[C3] the coupon removed: 200, the block empty, the discount gone; removed again, not found', [
    (int) $removed['status'], $coupons($removed), $discount($removed), (int) $call('DELETE', "v1/alfa/orders/{$o1}/coupons/{$couponId}")['status'],
], [200, [], '0.00', 404]);

// [S1]
[$fresh] = $k->paidOrder();
[$old] = $k->paidOrder();
$db->setQuery(
    'UPDATE ' . $db->quoteName('#__alfa_order_activity_log') . ' SET ' . $db->quoteName('created') . ' = ' . $db->quote('2020-01-01 00:00:00')
    . ' WHERE ' . $db->quoteName('id_order') . ' = ' . $old,
)->execute();
$entry = (string) $db->setQuery(
    'SELECT MAX(' . $db->quoteName('created') . ') FROM ' . $db->quoteName('#__alfa_order_activity_log') . ' WHERE ' . $db->quoteName('id_order') . ' = ' . $fresh,
)->loadResult();
$ids = static fn (array $answer): array => array_map(static fn (array $row): int => (int) $row['id'], (array) ($answer['json']['data'] ?? []));
$since = static fn (string $bound): array => $ids($call('GET', 'v1/alfa/orders?filter[changed_since]=' . rawurlencode($bound) . '&page[limit]=100'));
$minuteAgo = $since(gmdate('Y-m-d\TH:i:s\Z', time() - 60));
$withinSecond = $since(str_replace(' ', 'T', $entry) . '.900000Z');
$k->check('[S1] changed_since lists the order changed at or after the bound, leaves out the one changed before, keeps the bound\'s second, and refuses a bound that is not a date', [
    \in_array($fresh, $minuteAgo, true), \in_array($old, $minuteAgo, true), \in_array($fresh, $withinSecond, true),
    $error($call('GET', 'v1/alfa/orders?filter[changed_since]=yesterday'))[0],
], [true, false, true, 400]);

$dropRule();
$k->check('[census] the run\'s coupon is gone', (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_cart_rules') . ' WHERE ' . $db->quoteName('id') . ' = ' . $ruleId)->loadResult(), 0);

$k->finish();
