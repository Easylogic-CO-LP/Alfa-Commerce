<?php

/**
 * A GUEST ORDER SAVED WITH ITS DETAILS UNTOUCHED KEEPS ITS DETAILS RECORD.
 *
 * A guest's details belong to no account, and UserInfoHelper::insertData() wrote a new row for a guest on every call.
 * So every save of the order screen of a guest's order, a save of the status alone too, wrote the details again as a
 * new row, pointed the order at it, removed the row of before, and the order's history said that the delivery and
 * the billing address had changed, though nobody touched one. A registered customer's order reused the identical row
 * and said nothing. The helper now keeps the row the caller names when it says exactly the values sent.
 *
 * The same comparison decided whether a registered customer's details are a row already saved. It read two numeric
 * texts as numbers in every column, so a postcode 01234 was 1234 and a phone +302101234567 was 302101234567: the
 * correction was taken for the row already saved and dropped. Texts are now compared letter for letter, and numbers
 * as numbers only in a number column (UserInfoHelper::sameValue()).
 *
 *   [GD0] the fixtures: a guest order made over REST with every field of its delivery details, invoiced to them.
 *   [GD1] ★ over REST, a PATCH that sends a delivery field as it is stored: the order keeps its details record, no
 *         row is written, the history gains no entry.
 *   [GD2] ★ the order screen's save, its details section posted whole as stored (and a note changed): the order
 *         keeps its details record, no statement writes #__alfa_user_info, the history says the note alone. The same
 *         on a record with columns of no value, which the form posts empty.
 *   [GD3] ★ an order invoiced to details of its own: saved untouched over REST and as the screen posts it, it keeps
 *         both records.
 *   [GD4] a corrected value still lands on a new record the order points at, the record of before is removed, and
 *         the history says the field that changed.
 *   [GD5] ★ a postcode corrected from 1234 to 01234 on a guest's order is a change: the new record holds 01234.
 *   [GD6] ★ a registered customer's details that differ from a saved row only as 1234 from 01234, or by a phone's
 *         plus sign, are not that row: saved from the account screen's way (insertData()) and from the checkout's
 *         way (insertOrComplete()) the answer holds the value sent. Identical details still answer the saved row.
 *   [GD7] the one comparison: texts letter for letter with their edges trimmed, no value as the empty text, two
 *         numbers of a number column as numbers.
 *
 * THE RUN. All of it is rows of a run of the suite's own tables (harness IsolatedRun through DisputeKit); the REST
 * requests run on them too (ApiCall). Mail is off, and the orders are placed with "silent".
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/guest-details-row-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

require_once __DIR__ . '/../disputes/DisputeKit.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';

use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\RoleRegistry;
use Alfa\Component\Alfa\Administrator\Helper\UserInfoHelper;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Joomla\CMS\Factory;
use Joomla\Database\QueryMonitorInterface;

/** Counts the statements of an operation that write one table. */
final class DetailsWrites implements QueryMonitorInterface
{
    public int $writes = 0;

    /** @param string $table The table's name, with its prefix. */
    public function __construct(private readonly string $table)
    {
    }

    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        if (preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql) === 1 && str_contains($sql, $this->table)) {
            $this->writes++;
        }
    }

    public function stopQuery(): void
    {
    }
}

$k = new DisputeKit('guest details row', run: 'zguestrow');
MailOff::engage();

$app = Factory::getApplication();
$db = $k->db;
$p = $k->p;
$run = 'GD' . $k->run;
$api = ApiCall::open($db, (string) $app->get('secret'));
$logs = [];

/** One request as a REST client sends it, its PHP problems kept. */
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];

    return $answer;
};
$count = static fn (string $sql): int => (int) $db->setQuery($sql)->loadResult();
/** The order's two details records: [delivery, invoice]. */
$pointers = static fn (int $order): array => array_map('intval', (array) $db->setQuery("SELECT id_address_delivery, COALESCE(id_address_invoice, 0) FROM `{$p}alfa_orders` WHERE id = {$order}")->loadRow());
$rows = static fn (): int => $count("SELECT COUNT(*) FROM `{$p}alfa_user_info`");
$valueOf = static fn (int $row, string $column): ?string => $db->setQuery('SELECT ' . $db->quoteName($column) . " FROM `{$p}alfa_user_info` WHERE id = {$row}")->loadResult();
/** The entries of an order's history that say an edit or a corrected customer, newest last: [event, the fields the edit names]. */
$edits = static function (int $order) use ($db, $p): array {
    $entries = $db->setQuery("SELECT event, summary FROM `{$p}alfa_order_activity_log` WHERE id_order = {$order} AND event IN ('order.edited', 'order.customer_changed') ORDER BY id")->loadRowList() ?: [];

    return array_map(static fn (array $entry): array => [(string) $entry[0], str_starts_with((string) $entry[1], 'Edited: ') ? explode(', ', substr((string) $entry[1], 8)) : []], $entries);
};

try {
    // The customer's details as a create sends them: every field of the section, each filled as its kind takes it.
    $place = $count("SELECT id FROM `{$p}alfa_places` WHERE parent_id = 0 AND state = 1 ORDER BY id LIMIT 1");
    $choices = [];
    $form = UserInfoHelper::adminForm(null, 0);

    foreach ($form->getGroup(FieldsHelper::FIELDS_KEY) as $formField) {
        $xml = $form->getFieldXml((string) $formField->fieldname, FieldsHelper::FIELDS_KEY);

        foreach ($xml instanceof SimpleXMLElement ? $xml->option : [] as $candidate) {
            if ((string) $candidate['value'] !== '') {
                $choices[(string) $formField->fieldname] = (string) $candidate['value'];

                break;
            }
        }
    }

    $details = static function (string $context, string $flavour) use ($api, $run, $place, $choices): array {
        $out = [];

        foreach (FieldsHelper::getFields($context, null, (int) $api->userId) as $field) {
            $name = (string) $field->field_name;
            $role = (string) ($field->role ?? '');
            $type = strtolower((string) ($field->type ?? ''));
            $out[$name] = match (true) {
                $role === RoleRegistry::EMAIL => 'test@easylogic.gr',
                $role === RoleRegistry::PHONE || $type === 'tel' => '2101234567',
                $role === RoleRegistry::COUNTRY || $type === 'country' => $place,
                $role === RoleRegistry::POSTCODE => '10431',
                isset($choices[$name]) => $choices[$name],
                default => $run . ' ' . $flavour . ' ' . substr($name, 0, 16),
            };
        }

        return $out;
    };
    $delivery = $details('cart.shipping', 'd');
    $billing = $details('cart.billing', 'b');
    $postcode = (string) RoleRegistry::column(RoleRegistry::POSTCODE);
    $phone = (string) RoleRegistry::column(RoleRegistry::PHONE);
    // A text field of the delivery section whose filter keeps a value as it is written: the one a change is made to.
    $keepsText = ['', '0', 'string', 'raw', 'safehtml', '\\Joomla\\CMS\\Component\\ComponentHelper::filterText'];
    $textColumn = '';

    foreach (FieldsHelper::getFields('cart.shipping', null, (int) $api->userId) as $field) {
        if (!\in_array((string) ($field->type ?? ''), ['text', 'textarea'], true) || \in_array((string) ($field->role ?? ''), [RoleRegistry::NAME, RoleRegistry::EMAIL, RoleRegistry::POSTCODE, RoleRegistry::PHONE], true)) {
            continue;
        }

        $params = \is_string($field->params ?? null) ? (json_decode($field->params, true) ?: []) : (array) ($field->params ?? []);

        if (\in_array((string) ($params['filter'] ?? ''), $keepsText, true)) {
            $textColumn = (string) $field->field_name;

            break;
        }
    }

    /** A guest order of one line, placed over REST with its details: its id. */
    $guestOrder = static function (string $note, array $more = []) use ($ask, $delivery, $k): int {
        $made = $ask('POST', 'v1/alfa/orders', array_replace([
            FieldsHelper::FIELDS_KEY => $delivery, 'customer_note' => $note, 'id_order_status' => $k->status, 'silent' => true,
            'lines' => [['id_item' => $k->item, 'quantity' => 1, 'custom_unit_price_tax_incl' => '25.00']],
        ], $more));
        $id = (int) ($made['json']['data']['id'] ?? 0);

        if ($id <= 0) {
            throw new RuntimeException('a guest order was not made: ' . (int) $made['status'] . ' ' . ApiCall::errorTitle($made));
        }

        $k->owned['orders'][] = FixtureIds::id('alfa_orders', $id);

        return $id;
    };
    /** A details record as the order screen's form posts its section: every column as a text, a list as a list. */
    $posted = static function (int $row) use ($db, $p): array {
        $stored = (array) $db->setQuery("SELECT * FROM `{$p}alfa_user_info` WHERE id = {$row}")->loadAssoc();
        unset($stored['id'], $stored['id_user']);

        return array_map(static function (mixed $value): mixed {
            $list = \is_string($value) && str_starts_with($value, '[') ? json_decode($value, true) : null;

            return \is_array($list) && array_is_list($list) ? $list : (string) ($value ?? '');
        }, $stored);
    };
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    /** Save the way the order screen's form does: the order's row prefilled, its sections posted whole. What it wrote to #__alfa_user_info is counted. */
    $screenSave = static function (int $order, array $changes, array $sections) use ($app, $factory, $db, $p): array {
        $app->getMessageQueue(true);
        /** @var OrderModel $model */
        $model = $factory->createModel('Order', 'Administrator', ['ignore_request' => true]);
        $data = array_replace($model->prefillData($order, $changes), $sections);
        $monitor = new DetailsWrites(table: $p . 'alfa_user_info');
        $ok = ProcessSeam::monitored($db, $monitor, static fn (): bool => (bool) $model->save($data));

        return ['saved' => $ok, 'error' => (string) $model->getError(), 'writes' => $monitor->writes];
    };

    // [GD0]
    $one = $guestOrder($run . ' one');
    [$oneDelivery, $oneInvoice] = $pointers($one);
    $k->check('[GD0] the fixtures: a guest order with every field of its delivery details, invoiced to them, a postcode field, a phone field and a text field', [
        $one > 0, $oneDelivery > 0, $oneInvoice === $oneDelivery, $count("SELECT id_user FROM `{$p}alfa_user_info` WHERE id = {$oneDelivery}"),
        $count("SELECT customer_is_guest FROM `{$p}alfa_orders` WHERE id = {$one}"), $postcode !== '', $phone !== '', $textColumn !== '',
    ], [true, true, true, 0, 1, true, true, true]);

    // [GD1] Over REST, a field sent as it is stored.
    $before = [$pointers($one), $rows(), $edits($one)];
    $same = $ask('PATCH', 'v1/alfa/orders/' . $one, [FieldsHelper::FIELDS_KEY => [$textColumn => (string) $valueOf($oneDelivery, $textColumn)]]);
    $k->check('[GD1] ★ (changelog: a guest order saved with its details untouched keeps its details record) a PATCH that sends a delivery field as stored: 200, the order keeps its record, no row more, the history as it was', [
        (int) $same['status'], [$pointers($one), $rows(), $edits($one)] === $before, $pointers($one),
    ], [200, true, [$oneDelivery, $oneDelivery]]);

    // [GD2] The order screen's save, its section whole as stored, a note changed. The record is read anew: each arm
    // stands on what the order holds as it begins.
    [$held] = $pointers($one);
    $before = [$pointers($one), $rows()];
    $entries = \count($edits($one));
    $saved = $screenSave($one, ['note' => $run . ' a note of staff'], [FieldsHelper::FIELDS_KEY => $posted($held)]);
    $k->check('[GD2] ★ (changelog: a guest order saved with its details untouched keeps its details record) the order screen\'s save with the details as stored: saved, the order keeps its record, nothing writes the details table, the history says the note alone', [
        $saved, [$pointers($one), $rows()] === $before, \array_slice($edits($one), $entries),
    ], [['saved' => true, 'error' => '', 'writes' => 0], true, [['order.edited', ['note']]]]);

    // [GD2] The same on a record that holds no value in a column (NULL) and an empty text in another: the form posts
    // both empty.
    $three = $guestOrder($run . ' three');
    [$threeDelivery] = $pointers($three);
    $countryColumn = (string) RoleRegistry::column(RoleRegistry::COUNTRY);
    $emptied = array_merge([$db->quoteName($textColumn) . ' = NULL', $db->quoteName($phone) . " = ''"], $countryColumn !== '' ? [$db->quoteName($countryColumn) . ' = NULL'] : []);
    $db->setQuery('UPDATE ' . $db->quoteName($p . 'alfa_user_info') . ' SET ' . implode(', ', $emptied) . " WHERE id = {$threeDelivery}")->execute();
    $before = [$pointers($three), $rows(), $edits($three)];
    $emptySaved = $screenSave($three, [], [FieldsHelper::FIELDS_KEY => $posted($threeDelivery)]);
    $k->check('[GD2] ★ the same on a record with columns of no value and an empty one, the form posting them empty: saved, the record kept, nothing written, nothing said', [
        $emptySaved, [$pointers($three), $rows(), $edits($three)] === $before, [$valueOf($threeDelivery, $textColumn), $valueOf($threeDelivery, $phone)],
    ], [['saved' => true, 'error' => '', 'writes' => 0], true, [null, '']]);

    // [GD3] An order invoiced to details of its own.
    $two = $guestOrder($run . ' two', ['invoice_differs' => 1, FieldsHelper::BILLING_FIELDS_KEY => $billing]);
    [$twoDelivery, $twoInvoice] = $pointers($two);
    $before = [$pointers($two), $rows(), $edits($two)];
    $overRest = [
        (int) $ask('PATCH', 'v1/alfa/orders/' . $two, [FieldsHelper::FIELDS_KEY => [$textColumn => (string) $valueOf($twoDelivery, $textColumn)]])['status'],
        (int) $ask('PATCH', 'v1/alfa/orders/' . $two, ['invoice_differs' => 1, FieldsHelper::BILLING_FIELDS_KEY => [$textColumn => (string) $valueOf($pointers($two)[1], $textColumn)]])['status'],
    ];
    $afterRest = [$pointers($two), $rows(), $edits($two)];
    [$heldDelivery, $heldInvoice] = $pointers($two);
    $onScreen = $screenSave($two, ['invoice_differs' => 1], [FieldsHelper::FIELDS_KEY => $posted($heldDelivery), FieldsHelper::BILLING_FIELDS_KEY => $posted($heldInvoice)]);
    $k->check('[GD3] ★ an order invoiced to details of its own, saved untouched: over REST (the delivery field, then the invoice field) and as the screen posts both sections, it keeps both records and nothing is written or said', [
        $twoInvoice > 0 && $twoInvoice !== $twoDelivery, $overRest, $afterRest === $before, $onScreen, [$pointers($two), $rows(), $edits($two)] === $before,
    ], [true, [200, 200], true, ['saved' => true, 'error' => '', 'writes' => 0], true]);

    // [GD4] A corrected value.
    [$held] = $pointers($one);
    $counted = $rows();
    $entries = \count($edits($one));
    $changed = $ask('PATCH', 'v1/alfa/orders/' . $one, [FieldsHelper::FIELDS_KEY => [$textColumn => $run . ' corrected']]);
    [$newDelivery, $newInvoice] = $pointers($one);
    $said = \array_slice($edits($one), $entries);
    $k->check('[GD4] a corrected value lands on a new record the order points at (its invoice with it), the record of before is removed, and the history names the field', [
        (int) $changed['status'], $newDelivery > $held, $newInvoice === $newDelivery, (string) $valueOf($newDelivery, $textColumn),
        $count("SELECT COUNT(*) FROM `{$p}alfa_user_info` WHERE id = {$held}"), $rows() === $counted,
        \in_array($textColumn, (array) ($said[0][1] ?? []), true),
    ], [200, true, true, $run . ' corrected', 0, true, true]);

    // [GD5] A postcode that differs only by its leading zero is a change.
    $db->setQuery('UPDATE ' . $db->quoteName($p . 'alfa_user_info') . ' SET ' . $db->quoteName($postcode) . " = '1234' WHERE id = {$newDelivery}")->execute();
    $corrected = $screenSave($one, [], [FieldsHelper::FIELDS_KEY => array_replace($posted($newDelivery), [$postcode => '01234'])]);
    [$zeroDelivery] = $pointers($one);
    $k->check('[GD5] ★ (changelog: a correction that differs only as 01234 from 1234 is kept) a guest order\'s postcode corrected from 1234 to 01234 on the screen: saved on a new record that holds 01234', [
        $corrected['saved'], $corrected['error'], $zeroDelivery !== $newDelivery, (string) $valueOf($zeroDelivery, $postcode),
    ], [true, '', true, '01234']);

    // [GD6] A registered customer's rows: the account screen's way and the checkout's way.
    $member = $k->member;
    $base = array_replace(array_map(static fn (mixed $value): string => \is_array($value) ? (string) json_encode($value) : (string) $value, $delivery), [$postcode => '1234', $phone => '302101234567']);
    $first = UserInfoHelper::insertData(userId: $member, data: $base);
    $again = UserInfoHelper::insertData(userId: $member, data: $base);
    $zero = UserInfoHelper::insertData(userId: $member, data: array_replace($base, [$postcode => '01234']));
    $plus = UserInfoHelper::insertOrComplete(userId: $member, data: array_replace($base, [$phone => '+302101234567']));
    $atCheckout = UserInfoHelper::insertOrComplete(userId: $member, data: $base);
    $k->check('[GD6] ★ (changelog: a correction that differs only as 01234 from 1234 is kept) a registered customer\'s details: the identical ones answer the saved row, by the account\'s way and by the checkout\'s; a postcode 01234 against 1234 and a phone with its plus sign are rows of their own that hold the value sent', [
        $first > 0, $again === $first, $atCheckout === $first,
        $zero > 0 && $zero !== $first, (string) $valueOf($zero, $postcode), (string) $valueOf($first, $postcode),
        $plus > 0 && !\in_array($plus, [$first, $zero], true), (string) $valueOf($plus, $phone),
    ], [true, true, true, true, '01234', '1234', true, '+302101234567']);

    // [GD7] The one comparison.
    $sameValue = \Closure::bind(static fn (string $column, mixed $stored, mixed $submitted): bool => UserInfoHelper::sameValue(column: $column, stored: $stored, submitted: $submitted), null, UserInfoHelper::class);
    $types = $db->getTableColumns($p . 'alfa_user_info');
    $numberColumn = (string) (array_key_first(array_filter($types, static fn (string $type, string $name): bool => !\in_array($name, ['id', 'id_user'], true) && preg_match('/^(tinyint|smallint|mediumint|int|bigint|decimal|numeric|float|double)/i', $type) === 1, ARRAY_FILTER_USE_BOTH)) ?? '');
    $k->check('[GD7] the one comparison: texts letter for letter with their edges trimmed, no value as the empty text, two numbers of a number column (' . $numberColumn . ') as numbers', [
        $sameValue($postcode, '01234', '1234'), $sameValue($postcode, '1234', ' 1234 '), $sameValue($postcode, null, ''), $sameValue($postcode, 'ab', 'AB'),
        $sameValue($phone, '+302101234567', '302101234567'), $sameValue($postcode, '1e3', '1000'),
        $numberColumn !== '', $sameValue($numberColumn, '84', '84.0'), $sameValue($numberColumn, '84', '85'), $sameValue($numberColumn, null, ''), $sameValue($numberColumn, '0', ''),
    ], [false, true, true, false, false, false, true, true, false, true, false]);
} catch (Throwable $e) {
    $k->check('[run] the run went through', $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), '');
}

$k->check('[log] no PHP warning or error in any request', array_values(array_filter(array_merge(...array_map(static fn ($log): array => (array) $log, $logs ?: [[]])))), []);
$k->finish();
