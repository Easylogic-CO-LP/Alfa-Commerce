<?php

/**
 * TEST ONLY: rows for every list and edit screen of the administrator, so a suite that looks at the screens looks at
 * them full, not at "no matching results".
 *
 * Each list gets two records of its own: one whose name is many words (WORDS), one whose name is a single very long
 * word (WORD), each with the other texts its list shows filled to match. The records a shop's staff make come over the
 * REST API as the suite's caller posts them ($post); what the shop itself writes (orders, carts, documents, stock
 * movements, reservations, alerts, notifications, deliveries, tasks) is inserted as its tables hold it.
 *
 *   $ids = ScreenRows::fill(db: $db, post: static fn (string $resource, array $body): int => ...);
 *   $ids['items'][0]      // the product whose name is many words; [1] the one whose name is one word
 *
 * The rows go where the given driver writes: a run of its own tables (harness IsolatedRun).
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Joomla\Database\DatabaseInterface;

final class ScreenRows
{
    /** A name of many words, longer than a line of its cell. */
    public const WORDS = 'A name of many short words, as a shop writes one for a product with its size, its colour and its maker';

    /** A name of one word, which no space breaks. */
    public const WORD = 'OneVeryLongWordWithoutAnySpaceInIt_0123456789_OneVeryLongWordWithoutAnySpaceInIt_0123456789_OneVeryLongWord';

    /**
     * Fill the lists.
     *
     * @param DatabaseInterface $db The driver whose tables take the rows.
     * @param callable(string, array<string, mixed>): int $post A record made over the REST API: its resource and its
     *                                                          body, answered with its id.
     *
     * @return array<string, list<int>> The ids made, by the list that shows them: the many words first, the word
     *                                  second.
     */
    public static function fill(DatabaseInterface $db, callable $post): array
    {
        $languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());
        $now = gmdate('Y-m-d H:i:s');
        $mark = strtoupper(bin2hex(random_bytes(3)));
        $ids = [];
        // Codes no currency and no country of the tables has.
        $free = static fn (array $tried, string $table, string $column): array => array_values(array_diff($tried, array_map('strval', $db->setQuery("SELECT {$column} FROM `#__{$table}`")->loadColumn() ?: [])));
        $money = $free(array_map(static fn (string $letter): string => 'QZ' . $letter, range('A', 'Z')), 'alfa_currencies', 'code');
        $country = $free(array_map(static fn (string $letter): string => 'Q' . $letter, range('A', 'Z')), 'alfa_places', 'code2');
        $insert = static function (string $table, array $row) use ($db): int {
            $object = (object) $row;
            $db->insertObject('#__' . $table, $object, 'id');

            return (int) ($object->id ?? 0);
        };
        $video = '<p>' . self::WORDS . '</p>';

        foreach ([self::WORDS, self::WORD] as $turn => $name) {
            $texts = static fn (array $columns): array => ['translations' => array_fill_keys($languages, $columns)];
            $sku = $turn === 0 ? 'SKU ' . $mark : 'SKU-' . $mark . '-' . substr(self::WORD, 0, 40);
            $category = $ids['categories'][] = $post('categories', $texts(['name' => $name, 'desc' => $video]) + ['parent_id' => $ids['categories'][0] ?? 0, 'state' => 1]);
            $maker = $ids['manufacturers'][] = $post('manufacturers', $texts(['name' => $name]) + ['state' => 1, 'website' => 'https://www.example.com/' . strtolower($name === self::WORD ? $name : 'maker')]);
            $label = $ids['labels'][] = $post('labels', $texts(['name' => mb_substr($name, 0, 60)]) + ['state' => 1]);
            $ids['pagesections'][] = $post('pagesections', $texts(['title' => $name, 'body' => $video]) + ['state' => 1]);
            $field = $ids['itemfields'][] = $post('itemfields', $texts(['name' => $name]) + ['type' => 'choice', 'state' => 1, 'categories' => [$category]]);
            $values = [$post('itemfields/' . $field . '/values', $texts(['name' => self::WORDS])), $post('itemfields/' . $field . '/values', $texts(['name' => self::WORD]))];
            $ids['currencies'][] = $post('currencies', ['name' => mb_substr($name, 0, 64), 'code' => $money[$turn], 'number' => 989 + $turn, 'symbol' => 'Q', 'state' => 0]);
            $ids['taxes'][] = $post('taxes', $texts(['name' => $name, 'desc' => $video]) + ['value' => 5, 'state' => 0, 'categories' => [$category], 'manufacturers' => [$maker]]);
            $ids['discounts'][] = $post('discounts', $texts(['name' => $name, 'name_customer' => $name]) + ['value' => 5, 'state' => 0, 'categories' => [$category], 'manufacturers' => [$maker],
                'publish_up' => '2026-01-05 10:00:00', 'publish_down' => '2031-07-05 10:00:00']);
            $ids['cartrules'][] = $post('cartrules', $texts(['name' => $name, 'name_customer' => $name]) + ['value' => 5, 'state' => 0, 'code' => 'CODE' . $mark . $turn . ($turn === 0 ? '' : substr(self::WORD, 0, 30))]);
            $ids['places'][] = $post('places', $texts(['name' => $name]) + ['parent_id' => 0, 'state' => 0, 'code2' => $country[$turn], 'code3' => $country[$turn] . 'Q']);
            $shipment = $ids['shipments'][] = $post('shipmentmethods', $texts(['name' => $name, 'description' => $video]) + ['state' => 1, 'type' => 'standard']);
            $payment = $ids['payments'][] = $post('paymentmethods', $texts(['name' => $name, 'description' => $video]) + ['state' => 1, 'type' => 'standard']);
            $ids['formfieldgroups'][] = $post('formfieldgroups', $texts(['title' => $name]) + ['state' => 1]);
            $ids['formfields'][] = $post('formfields', $texts(['name' => $name, 'field_label' => $name]) + ['type' => 'text', 'field_name' => strtolower('f' . $mark . '_' . $turn . ($turn === 0 ? '' : substr(self::WORD, 0, 40))), 'state' => 1,
                'registration' => 0, 'billing' => 0, 'shipping' => 0]);
            $ids['orderstatuses'][] = $post('orderstatuses', $texts(['name' => $name]) + ['state' => 1]);
            $location = $ids['locations'][] = $post('locations', ['title' => $name, 'state' => 1, 'capabilities' => ['storage', 'fulfillment'], 'kind' => 'warehouse']);
            $series = $ids['documentseries'][] = $post('documentseries', ['doc_type' => 'core.retail_receipt', 'code' => $mark . $turn, 'title' => $name, 'prefix' => $mark . '-', 'padding' => 4, 'next_number' => 1,
                'year_scoped' => 0, 'is_default' => 0, 'state' => 1, 'seller_name' => 'S']);
            // Not over the API, which looks its address up on the network.
            $webhook = $ids['webhooks'][] = $insert('alfa_outbound_consumers', ['kind' => 'webhook', 'name' => $name, 'url' => 'https://example.com/' . strtolower($turn === 0 ? 'hook-' . $mark : self::WORD . $mark), 'topics' => 'stock', 'state' => 0,
                'created' => $now, 'modified' => $now]);
            $item = $ids['items'][] = $post('items', $texts(['name' => $name, 'short_desc' => $video]) + [
                'sku' => $sku, 'gtin' => '520000000000' . $turn, 'mpn' => substr($sku, 0, 40), 'state' => 1, 'manage_stock' => 1, 'id_category_default' => $category, 'categories' => [$category], 'manufacturers' => [$maker],
                'labels' => [$label], 'prices' => [['value' => '1234.56', 'override_value' => '999.99', 'override_type' => 'start', 'state' => 1]],
                'sections' => [['title' => array_fill_keys($languages, $name), 'body' => array_fill_keys($languages, $video)]],
            ]);

            foreach ($values as $value) {
                $ids['combinations'][] = $post('items/' . $item . '/combinations', ['values' => [(string) $field => $value]]);
            }

            // What the shop writes itself.
            $email = $turn === 0 ? 'customer.' . strtolower($mark) . '@example.com' : strtolower(substr(self::WORD, 0, 60)) . '.' . strtolower($mark) . '@example.com';
            $user = $insert('users', ['name' => mb_substr($name, 0, 100), 'username' => substr('screen-' . $mark . '-' . $turn . ($turn === 0 ? '' : self::WORD), 0, 100), 'email' => $email, 'password' => '', 'block' => 0,
                'registerDate' => $now, 'params' => '{}']);
            $db->setQuery('INSERT INTO `#__user_usergroup_map` (user_id, group_id) VALUES (' . $user . ', 2)')->execute();
            $profile = $db->setQuery('SELECT id FROM `#__alfa_users` WHERE id_user = ' . $user)->loadResult();
            $ids['users'][] = (int) ($profile ?: $insert('alfa_users', ['id_user' => $user, 'note' => self::WORDS]));
            $address = $ids['addresses'][] = $insert('alfa_user_info', ['id_user' => $user, 'name' => $name, 'email' => $email, 'phone' => '+306912345678', 'address' => $name, 'city' => mb_substr($name, 0, 60), 'postcode' => '41221',
                'country' => (int) $db->setQuery("SELECT id FROM `#__alfa_places` WHERE code2 = 'GR'")->loadResult()]);
            $currency = (int) $db->setQuery('SELECT id FROM `#__alfa_currencies` WHERE number = 978')->loadResult();
            $order = $ids['orders'][] = $insert('alfa_orders', ['reference' => $mark . '-' . $turn, 'id_user' => $user, 'customer_name' => $name, 'customer_email' => $email, 'id_currency' => $currency, 'currency_scale' => 2,
                'id_payment_currency' => $currency, 'id_address_delivery' => $address, 'id_address_invoice' => $address, 'id_payment_method' => $payment, 'id_shipment_method' => $shipment, 'payment_method_name' => $name,
                'payment_method_type' => 'standard', 'shipment_method_name' => $name, 'shipment_method_type' => 'standard', 'id_order_status' => (int) $db->setQuery('SELECT id FROM `#__alfa_orders_statuses` WHERE is_initial = 1')->loadResult(),
                'source' => 'admin', 'state' => 1, 'customer_note' => $name, 'note' => $name, 'created' => $now, 'modified' => $now]);
            $line = $ids['lines'][] = $insert('alfa_order_items', ['id_item' => $item, 'id_order' => $order, 'id_shipment_method' => $shipment, 'name' => (string) json_encode(array_fill_keys($languages, $name)), 'sku' => $sku, 'quantity' => 3,
                'unit_price_tax_incl' => 1234.56, 'unit_price_tax_excl' => 1234.56, 'total_price_tax_incl' => 3703.68, 'total_price_tax_excl' => 3703.68, 'total_shipping_price_tax_incl' => 0, 'total_shipping_price_tax_excl' => 0, 'original_product_price' => 1234.56, 'base_total_tax_excl' => 3703.68, 'base_total_tax_incl' => 3703.68, 'added' => $now]);
            $ids['order_payments'][] = $insert('alfa_order_payments', ['order_reference' => $mark . '-' . $turn, 'id_order' => $order, 'id_currency' => $currency, 'currency_scale' => 2, 'amount' => 1234.56, 'id_payment_method' => $payment, 'payment_method' => $name,
                'payment_method_type' => 'standard', 'payment_type' => 'payment', 'transaction_status' => 'completed', 'transaction_id' => self::WORD, 'added' => $now, 'processed_at' => $now]);
            $ids['order_shipments'][] = $insert('alfa_order_shipments', ['id_order' => $order, 'id_shipment_method' => $shipment, 'shipment_method_name' => $name, 'shipment_method_type' => 'standard', 'id_currency' => $currency, 'tracking_number' => substr(self::WORD, 0, 60),
                'carrier_name' => mb_substr($name, 0, 60), 'added' => $now, 'status' => 'pending', 'weight' => 1, 'shipping_cost_tax_excl' => 5, 'shipping_cost_tax_incl' => 5]);
            $ids['carts'][] = $cart = $insert('alfa_cart', ['id_payment' => $payment, 'id_shipment' => $shipment, 'id_user_info_delivery' => $address, 'id_user_info_invoice' => $address, 'id_currency' => $currency, 'id_customer' => $user,
                'added' => $now, 'updated' => $now, 'recognize_key' => bin2hex(random_bytes(32)), 'source' => 'storefront']);
            $ids['cart_items'][] = $insert('alfa_cart_items', ['id_cart' => $cart, 'id_item' => $item, 'quantity' => 2]);
            $ids['documents'][] = $insert('alfa_documents', ['doc_type' => 'core.retail_receipt', 'status' => 1, 'id_series' => $series, 'number' => 1 + $turn, 'number_formatted' => $mark . '-' . ($turn === 0 ? '0001' : substr(self::WORD, 0, 40)), 'issue_date' => $now,
                'issue_date_local' => substr($now, 0, 10), 'id_order' => $order, 'id_currency' => $currency, 'currency_scale' => 2, 'currency_code' => 'EUR', 'buyer_name' => $name, 'buyer_email' => $email, 'total_tax_excl' => 3703.68, 'total_tax_incl' => 3703.68,
                'created' => $now]);
            $ids['inventorymovements'][] = $insert('alfa_inventory_movements', ['item_id' => $item, 'location_id' => $location, 'qty_change' => 5, 'movement_type' => 'adjust', 'source_type' => 'catalog_edit', 'source_id' => $item,
                'operation_id' => 'invop_' . bin2hex(random_bytes(10)), 'note' => $name, 'created' => $now]);
            $ids['reservations'][] = $insert('alfa_inventory_reservations', ['item_id' => $item, 'location_id' => $location, 'quantity' => 3, 'state' => 'active', 'source_type' => 'order', 'source_id' => $order, 'source_line_id' => $line,
                'note' => $name, 'created' => $now]);
            $ids['stockalerts'][] = $insert('alfa_stock_alerts', ['id_item' => $item, 'email' => $email, 'language' => 'en-GB', 'created' => $now, 'waiting' => 1]);
            $ids['notifications'][] = $insert('alfa_notifications', ['dedup_key' => 'screen.' . $mark . '.' . $turn, 'notify_group' => 'COM_ALFA_NOTIFY_GROUP_SETUP', 'text_domain' => 'com_alfa', 'severity' => 'warning', 'title' => $name, 'message' => $name,
                'url' => 'index.php?option=com_alfa&view=dashboard', 'created' => $now]);
            $ids['webhookdeliveries'][] = $insert('alfa_outbound_deliveries', ['consumer_id' => $webhook, 'topic' => 'stock', 'subject_id' => $item, 'payload' => '{}', 'pending' => 0, 'state' => 'failed', 'attempts' => 3, 'last_error' => $name,
                'last_attempt_at' => $now, 'created' => $now]);
            $ids['tasks'][] = $insert('alfa_tasks', ['type' => 'job', 'handler' => 'stock.audit', 'owner' => 'com_alfa', 'origin' => 'admin', 'state' => 'failed', 'payload' => '{}', 'run_after' => $now, 'created_at' => $now, 'updated_at' => $now, 'failures' => 3, 'last_error' => $name,
                'subject_type' => '', 'subject_id' => 0, 'scope_key' => 'stock.audit.' . $mark . $turn]);
        }

        return $ids;
    }
}
