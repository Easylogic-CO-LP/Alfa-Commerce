<?php

/**
 * A subscription freezes the order line's tax label, and its column holds it.
 *
 * Activation copies the purchased line into #__plg_alfa_subscriptions so every
 * renewal charges the signup snapshot rather than today's catalogue. The tax
 * label travels with it — and the plugin kept its own copy of the column at the
 * width the order line used to have. Under strict mode that is not a shorter
 * label: it is error 1406 raised inside a status transition, so widening the
 * order line alone would have moved the failure from checkout to activation.
 *
 * This suite proves the plugin's column is as wide as the catalogue names a
 * tax and as the component's clamp cuts to, that a real activation carries a
 * full-width label across untouched, and that the copy goes through that clamp,
 * so a line whose name is wider than the column (the order line keeps a
 * combined rules' name whole) can never abort an activation either.
 *
 * A real activation is driven twice: once at the width both columns always
 * held, so the fixture wiring and the teardown of the four plugin tables — none
 * of which the gate census covers — answer the same on any database, and once
 * at the catalogue width, which is what the widening is for.
 *
 * The subscriptions plugin is outside the shipped v1 scope; this suite skips
 * cleanly, on the record, where it is not installed.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/plugins/subscription-taxname-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';

use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

// 2026-10-02 (HYGIENE-2 H8): the session this run starts leaves a row in the
// session table, which no census counts. It is removed when the run ends.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')->alias(SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
$app->loadIdentity(new User(0));
$app->loadDocument();

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

$pass = 0;
$fail = 0;
$skip = 0;

function check(string $label, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n       got:  " . var_export($got, true) . "\n       want: " . var_export($want, true) . "\n";
}

/**
 * An arm this database cannot satisfy, on the record with its reason.
 *
 * A precondition that is not met is never a pass: it is counted separately and
 * printed in the tally, so an arm that quietly stopped running is visible.
 */
function skip(string $reason): void
{
    global $skip;

    $skip++;
    echo "  SKIP {$reason}\n";
}

echo "Subscriptions freeze the order line's tax label\n", str_repeat('=', 70), "\n\n";

$pluginRoot = JPATH_PLUGINS . '/alfa/subscriptions';

if (!is_dir($pluginRoot) || !PluginHelper::isEnabled('alfa', 'subscriptions')) {
    echo "  SKIP the subscriptions plugin is not installed or not enabled on this install\n";
    echo "\nsubscription tax name: 0 passed, 0 failed, 1 skipped\n";

    exit(0);
}

// ── 1. the declared widths ──────────────────────────────────────────────────
// The plugin's column is a copy of the order line's name, and the catalogue
// names a tax at a set width. The order line keeps the applied name whole, as
// text, because a combined rules' name joined with ' + ' can pass that width;
// the plugin's copy is a column of its own, as wide as the catalogue and as
// wide as the component's clamp cuts to. Each is read from the source that owns
// it, never from memory.
$declared = static function (string $sql, string $table, string $column): int {
    $start = strpos($sql, 'CREATE TABLE IF NOT EXISTS `' . $table . '` (');

    if ($start === false) {
        throw new \RuntimeException('the installer declares no ' . $table);
    }

    $end = strpos($sql, "\n) ENGINE=", $start);
    $block = substr($sql, $start, $end === false ? null : $end - $start);

    if (!preg_match('/^\s*`' . preg_quote($column, '/') . '`\s+varchar\((\d+)\)/mi', $block, $m)) {
        throw new \RuntimeException('the installer declares no varchar ' . $table . '.' . $column);
    }

    return (int) $m[1];
};

/** The type an installer declares for a column, in lower case: text, varchar(255). */
$declaredType = static function (string $sql, string $table, string $column): string {
    $start = strpos($sql, 'CREATE TABLE IF NOT EXISTS `' . $table . '` (');

    if ($start === false) {
        throw new \RuntimeException('the installer declares no ' . $table);
    }

    $end = strpos($sql, "\n) ENGINE=", $start);
    $block = substr($sql, $start, $end === false ? null : $end - $start);

    return preg_match('/^\s*`' . preg_quote($column, '/') . '`\s+(\w+(?:\(\d+\))?)/mi', $block, $m) ? strtolower($m[1]) : '';
};

// A language table's name column is a VARCHAR of the helper's one length constant.
$multilingual = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Helper/MultilingualHelper.php');
$columnRule = substr($multilingual, (int) strpos($multilingual, 'function columnTypeForField'));
$catalogueWidth = (str_contains($columnRule, '\'VARCHAR(\' . self::VARCHAR_LENGTH . ") NOT NULL DEFAULT')
    && preg_match('/\bconst VARCHAR_LENGTH = (\d+);/', $multilingual, $rule)) ? (int) $rule[1] : 0;

$lineType = $declaredType(
    SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/sql/install.mysql.utf8.sql'),
    '#__alfa_order_items',
    'tax_name',
);
$pluginWidth = $declared(
    SourceFile::read($pluginRoot . '/sql/install.mysql.utf8.sql'),
    '#__plg_alfa_subscriptions',
    'tax_name',
);

check('1. a catalogue tax name is 255 characters wide', $catalogueWidth, 255);
check('   the order line keeps the name whole, and the plugin declares its copy as wide as the catalogue and the clamp',
    [$lineType, $pluginWidth, OrderCreator::TAX_NAME_MAX], ['text', $catalogueWidth, $catalogueWidth]);

// The live table, on a connection of its own.
$observer = (new DatabaseFactory())->getDriver($app->get('dbtype'), [
    'host' => $app->get('host'), 'user' => $app->get('user'), 'password' => $app->get('password'),
    'database' => $app->get('db'), 'prefix' => $app->get('dbprefix'),
]);
$liveType = strtolower((string) ($observer->setQuery(
    "SHOW COLUMNS FROM `{$p}plg_alfa_subscriptions` LIKE 'tax_name'",
)->loadAssoc()['Type'] ?? ''));

check('1b. and the live plugin column is exactly what its installer declares', $liveType, 'varchar(' . $pluginWidth . ')');
check('    which is the width the catalogue names a tax in', $liveType, 'varchar(' . $catalogueWidth . ')');

// ── 2. the copy goes through the shared clamp ───────────────────────────────
// Belt and braces: a line written before the widening, or one whose whole name
// is wider than the plugin's column, must never abort an activation. The clamp
// is the component's, so the plugin cannot drift to a different number.
$engineSource = SourceFile::code($pluginRoot . '/src/Engine/SubscriptionEngine.php');

check('2. activation copies the label through the component clamp',
    str_contains($engineSource, 'OrderCreator::clampTaxName('), true);
check('   and the renewal draft hands the frozen label to the writer that clamps', [
    str_contains($engineSource, "'tax_name' => (string) \$subscription->tax_name"),
    str_contains($engineSource, 'OrderCreator::create(draft: $this->buildRenewalDraft('),
], [true, true]);

// ── the fixture ─────────────────────────────────────────────────────────────
// A throwaway product, a subscription field of this suite's own and one order
// whose line carries a label as wide as the column allows. Nothing here touches
// a catalogue row that was already on the shop.
$label = static function (int $length): string {
    $seed = 'ΦόροςΔοκιμήςΕτικέταςΜόνεϋΑλφαΠροστιθέμενηςΑξίας';

    return mb_substr(str_repeat($seed, (int) ceil($length / mb_strlen($seed)) + 1), 0, $length);
};

$wideLabel = $label($catalogueWidth);

$createdOrders = [];
$createdItems = [];
$createdNameTables = [];
$createdFields = [];
$createdFieldValues = [];
$createdOptionRows = [];
$createdAddresses = [];
$createdUsers = [];
$torn = false;

// The per-language item tables are written too (one name row per installed
// content language), and none of them is in the gate's census either — so they
// are discovered here, before the count, and the census covers every table the
// suite touches rather than most of them.
$censusTables = array_values(array_unique(array_merge(
    ['plg_alfa_subscriptions', 'plg_alfa_subscriptions_orders', 'plg_alfa_subscriptions_attempts',
        'plg_alfa_subscriptions_plans', 'alfa_orders', 'alfa_order_items', 'alfa_order_item_fields',
        'alfa_order_activity_log', 'alfa_items', 'alfa_items_prices', 'alfa_items_categories',
        'alfa_item_fields', 'alfa_item_field_values', 'alfa_item_option_values',
        'alfa_item_combination_field_params', 'alfa_user_info', 'alfa_inventory_operations',
        'alfa_notifications', 'alfa_documents', 'alfa_outbound_deliveries'],
    array_values(array_filter(array_map(
        static function (string $table) use ($db, $p): string {
            if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
                return '';
            }

            $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn();

            if (!\in_array('id_item', $columns, true) || !\in_array('name', $columns, true)) {
                return '';
            }

            return substr($table, \strlen($p));
        },
        $db->setQuery("SHOW TABLES LIKE '{$p}alfa_items\\_%'")->loadColumn() ?: [],
    ))),
)));

$censusOf = static function () use ($db, $p, $censusTables): array {
    $out = [];

    foreach ($censusTables as $table) {
        $out[$table] = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($p . $table))->loadResult();
    }

    return $out;
};

$census = $censusOf();
// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

// ── teardown, registered before the first fixture row ───────────────────────
// Activation COMMITS, and NONE of the four plugin tables is in the gate's
// census — a row left here would be invisible and would make the next run's
// activation silently no-op through subscriptionExists(). So the removal is a
// shutdown function as well as a finally, is idempotent, and addresses every
// row by an id this run created.
$teardown = static function () use (
    $db,
    $p,
    $censusOf,
    $census,
    $since,
    &$torn,
    &$createdOrders,
    &$createdItems,
    &$createdNameTables,
    &$createdFields,
    &$createdFieldValues,
    &$createdOptionRows,
    &$createdAddresses,
    &$createdUsers
): void {
    if ($torn) {
        return;
    }

    // 2026-10-08 (TEST-CLEANUP): EVERY STATEMENT IS GUARDED. A statement that throws (a lost connection, a
    // lock wait, a driver error) is noted and the sweep goes on with the next one; the sweep is final
    // only after a pass in which every statement ran, so a shutdown pass retries what failed. Every
    // statement is keyed by recorded ids, so a second pass removes nothing the first one did not.
    $sweepFailed = false;
    $guarded = static function (callable $statement) use (&$sweepFailed): void {
        try {
            $statement();
        } catch (\Throwable $e) {
            $sweepFailed = true;
            echo '  note a teardown statement failed: ', $e->getMessage(), "\n";
        }
    };

    $owned = array_values(array_unique(array_filter(array_map('intval', $createdOrders))));

    if ($owned !== []) {
        $orderList = implode(',', $owned);

        // The subscriptions this run's orders established, children first —
        // read from the origin order, so a row the engine wrote and this suite
        // never saw goes out with the rest.
        $subscriptions = array_values(array_filter(array_map('intval', $db->setQuery(
            "SELECT id FROM `{$p}plg_alfa_subscriptions` WHERE id_origin_order IN ({$orderList})",
        )->loadColumn() ?: [])));

        $subscriptions = array_values(array_unique(array_merge($subscriptions, array_filter(array_map('intval', $db->setQuery(
            "SELECT id_subscription FROM `{$p}plg_alfa_subscriptions_orders` WHERE id_order IN ({$orderList})",
        )->loadColumn() ?: [])))));

        if ($subscriptions !== []) {
            $subscriptionList = implode(',', $subscriptions);
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}plg_alfa_subscriptions_orders` WHERE id_subscription IN ({$subscriptionList})")->execute());
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}plg_alfa_subscriptions_attempts` WHERE id_subscription IN ({$subscriptionList})")->execute());
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}plg_alfa_subscriptions` WHERE id IN ({$subscriptionList})")->execute());
        }

        foreach (['alfa_order_downloads', 'alfa_order_shipment_items', 'alfa_order_items', 'alfa_order_payments',
            'alfa_order_shipments', 'alfa_order_activity_log', 'alfa_order_cart_rule', 'alfa_order_item_fields',
            'alfa_order_contributions'] as $table) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}{$table}` WHERE id_order IN ({$orderList})")->execute());
        }

        // The work the order's changes owed after their commit goes with the order.
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id IN ({$orderList})")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id IN ({$orderList})")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id IN ({$orderList})")->execute());

        // What the outgoing queue holds to tell of these orders, so no receiver is told of an order that is gone.
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_outbound_deliveries` WHERE topic LIKE 'order.%' AND subject_id IN ({$orderList})")->execute());

        $ours = array_map(static fn ($id) => $db->quote('order:' . (int) $id), $owned);
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key IN (" . implode(',', $ours) . ')')->execute());
    }

    foreach (array_unique(array_map('intval', $createdOptionRows)) as $id) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_item_combination_field_params` WHERE scope = 'option' AND scope_id = " . $id)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_item_option_values` WHERE id = " . $id)->execute());
    }

    foreach (array_unique(array_map('intval', $createdFieldValues)) as $id) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_item_field_values` WHERE id = " . $id)->execute());
    }

    foreach (array_unique(array_map('intval', $createdFields)) as $id) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_item_combination_field_params` WHERE field_id = " . $id)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_item_fields` WHERE id = " . $id)->execute());
    }

    foreach (array_unique(array_map('intval', $createdItems)) as $id) {
        foreach (array_unique($createdNameTables) as $table) {
            $guarded(static fn () => $db->setQuery('DELETE FROM ' . $db->quoteName($table) . ' WHERE id_item = ' . $id)->execute());
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_items_prices` WHERE item_id = " . $id)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_items_categories` WHERE item_id = " . $id)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_items` WHERE id = " . $id)->execute());
    }

    foreach (array_unique(array_map('intval', $createdAddresses)) as $id) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id = " . $id)->execute());
    }

    // The subscriber last: every row above that names the account is gone by now.
    foreach (array_unique(array_map('intval', $createdUsers)) as $id) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}users` WHERE id = " . $id)->execute());
    }

    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started: the last
    // write, after every one above.
    $guarded(static fn () => DelayedRuns::withdraw(db: $db, since: $since));

    // The census will not do this for the plugin's own tables, so the suite
    // says it itself.
    if ($owned !== []) {
        $orderList = implode(',', $owned);
        check('the suite left no subscription behind',
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}plg_alfa_subscriptions` WHERE id_origin_order IN ({$orderList})")->loadResult(), 0);
        check('nor a link row',
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}plg_alfa_subscriptions_orders` WHERE id_order IN ({$orderList})")->loadResult(), 0);
        check('nor an order of its own',
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE id IN ({$orderList})")->loadResult(), 0);
    }

    $users = array_values(array_unique(array_filter(array_map('intval', $createdUsers))));

    if ($users !== []) {
        check('nor the account it subscribed with',
            (int) $db->setQuery('SELECT COUNT(*) FROM `' . $p . 'users` WHERE id IN (' . implode(',', $users) . ')')->loadResult(), 0);
    }

    check('and every table it wrote is back where it found it', $censusOf(), $census);
    check('and no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);

    // Only a pass in which every statement ran is final: a failed one is retried by the next pass.
    $torn = !$sweepFailed;
};

register_shutdown_function($teardown);

$logged = [];
Log::addLogger(
    ['logger' => 'callback', 'callback' => static function ($entry) use (&$logged): void { $logged[] = $entry; }],
    Log::ALL,
    ['com_alfa.orders'],
);

$clampWarnings = static function () use (&$logged): array {
    return array_values(array_map(
        static fn ($entry): string => (string) $entry->message,
        array_filter(
            $logged,
            static fn ($entry): bool => (int) $entry->priority === Log::WARNING
                && str_contains((string) $entry->message, 'order_items.tax_name'),
        ),
    ));
};

try {
    $stamp = gmdate('Y-m-d H:i:s');

    // The subscriber is an account of this run's own, never a customer of the shop: the subscription and its orders
    // are written for it.
    $accountTag = bin2hex(random_bytes(4));
    $account = (object) ['name' => 'Subscription Tax Label', 'username' => 'alfa.subtax.' . $accountTag,
        'email' => 'subscription-tax-label-' . $accountTag . '@example.test', 'password' => '', 'block' => 0, 'sendEmail' => 0,
        'registerDate' => gmdate('Y-m-d H:i:s'), 'activation' => '', 'params' => '{}', 'authProvider' => ''];
    $db->insertObject('#__users', $account, 'id');
    $subscriber = (int) $account->id;
    $createdUsers[] = $subscriber;
    $quiet = (int) $db->setQuery(
        "SELECT id FROM `{$p}alfa_orders_statuses`
          WHERE state = 1 AND is_cancelled = 0 AND notify_customer = 0
            AND issues_delivery_note = 0 AND COALESCE(issues_doc_rules, '') = ''
            AND grants_downloads = 0 AND requires_paid = 0
          ORDER BY id ASC",
        0,
        1,
    )->loadResult();
    $category = (int) $db->setQuery("SELECT category_id FROM `{$p}alfa_items_categories` WHERE category_id > 0 ORDER BY category_id ASC", 0, 1)->loadResult();

    check('3. the run has an account of its own to subscribe, and the shop a quiet status and a category', [$subscriber > 0, $quiet > 0, $category > 0], [true, true, true]);

    if ($subscriber <= 0 || $quiet <= 0 || $category <= 0) {
        throw new \RuntimeException('the fixture preconditions are not met on this database');
    }

    // Unpublished throughout: the fixture exists to be sold to itself, and must
    // not appear anywhere a shopper or a merchant looks while it does.
    $item = (object) ['id_category_default' => $category, 'sku' => 'ALFA-SUBTAX-' . bin2hex(random_bytes(3)),
        'quantity_min' => 1, 'quantity_step' => 1,
        'manage_stock' => 0, 'weight' => 0.5, 'is_virtual' => 0, 'state' => 0, 'modified' => $stamp];
    $db->insertObject('#__alfa_items', $item, 'id');
    $itemId = (int) $item->id;
    $createdItems[] = $itemId;

    $link = (object) ['item_id' => $itemId, 'category_id' => $category];
    $db->insertObject('#__alfa_items_categories', $link);

    foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa_items\\_%'")->loadColumn() as $table) {
        if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
            continue;
        }

        $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn();

        if (!\in_array('id_item', $columns, true) || !\in_array('name', $columns, true)) {
            continue;
        }

        $nameRow = (object) ['id_item' => $itemId, 'name' => 'Subscription tax label fixture',
            'alias' => 'subscription-tax-label-fixture-' . $itemId];
        $db->insertObject($table, $nameRow);
        $createdNameTables[] = $table;
    }

    // The activation source is the SUBSCRIPTION ITEM FIELD frozen on the line,
    // so the fixture carries its own field definition, its own value and its
    // own billing terms rather than borrowing the shop's.
    // A 2.2.x docroot still has the field key column, NOT NULL and unique, which 2.3.0 dropped: written only there,
    // never read.
    $fieldKey = array_key_exists('field_name', $db->getTableColumns('#__alfa_item_fields'));
    $field = (object) (($fieldKey ? ['field_name' => 'subtax-plan-' . $itemId] : []) + ['type' => 'subscription',
        'informational' => 0, 'required' => 0, 'filterable' => 0, 'searchable' => 0,
        'show_on_listing' => 0, 'params' => '{}', 'state' => 0, 'ordering' => 0,
        'created_by' => 0, 'modified_by' => 0]);
    $db->insertObject('#__alfa_item_fields', $field, 'id');
    $fieldId = (int) $field->id;
    $createdFields[] = $fieldId;

    $value = (object) ['item_field_id' => $fieldId, 'params' => '{}', 'state' => 0, 'ordering' => 0,
        'created_by' => 0, 'modified_by' => 0];
    $db->insertObject('#__alfa_item_field_values', $value, 'id');
    $valueId = (int) $value->id;
    $createdFieldValues[] = $valueId;

    $option = (object) ['item_id' => $itemId, 'value_id' => $valueId, 'operation' => null,
        'amount' => null, 'apply_on' => null, 'ordering' => 0];
    $db->insertObject('#__alfa_item_option_values', $option, 'id');
    $optionRowId = (int) $option->id;
    $createdOptionRows[] = $optionRowId;

    $terms = (object) ['scope' => 'option', 'scope_id' => $optionRowId, 'field_id' => $fieldId,
        'item_id' => $itemId, 'params' => json_encode(['period' => 'month', 'interval_count' => 1,
            'trial_days' => 0, 'signup_fee' => 0])];
    $db->insertObject('#__alfa_item_combination_field_params', $terms);

    $address = (object) ['id_user' => $subscriber, 'name' => 'Subscription Tax Label',
        'email' => 'subscription-tax-label@example.test'];
    $db->insertObject('#__alfa_user_info', $address, 'id');
    $createdAddresses[] = (int) $address->id;

    // ── the order, and the activation, driven twice ─────────────────────────
    // One order per label: an order line carries exactly one tax label, and
    // subscriptionExists() keys on the origin order, so the two arms cannot
    // share one. The writer also freezes the field choice on the line — that
    // row is the single activation source FieldTerms::forOrder() reads.
    $writeOrder = static function (string $taxLabel) use (
        $db,
        $p,
        $subscriber,
        $quiet,
        $itemId,
        $fieldId,
        $valueId,
        $address,
        &$createdOrders
    ): array {
        $created = null;
        $refusal = '';

        try {
            $created = OrderCreator::create(draft: [
                'id_user' => $subscriber,
                'customer_name' => 'Subscription Tax Label',
                'customer_email' => (string) $address->email,
                'id_order_status' => $quiet,
                'id_address_delivery' => (int) $address->id,
                'id_address_invoice' => (int) $address->id,
                'id_payment_method' => 0,
                'source' => 'admin',
                'created_by' => 0,
                'actor_name' => 'Subscription tax name suite',
                'deduct_stock' => false,
                'lines' => [[
                    'id_item' => $itemId,
                    'quantity' => 1,
                    'total_price_tax_excl' => 10.0,
                    'total_price_tax_incl' => 12.4,
                    'tax_rate' => 24.0,
                    'tax_name' => $taxLabel,
                ]],
            ]);
            $createdOrders[] = (int) $created->orderId;
        } catch (\Throwable $refused) {
            $refusal = $refused->getMessage();
        }

        $orderId = (int) ($created->orderId ?? 0);
        $lineId = (int) ($created->lineIds[0] ?? 0);

        if ($orderId > 0) {
            $frozenChoice = (object) ['id_order_item' => $lineId, 'id_order' => $orderId,
                'id_item_field' => $fieldId, 'id_item_field_value' => $valueId];
            $db->insertObject('#__alfa_order_item_fields', $frozenChoice, 'id');
        }

        return [
            'order' => $orderId,
            'refusal' => $refusal,
            'stored' => $orderId > 0
                ? (string) $db->setQuery("SELECT tax_name FROM `{$p}alfa_order_items` WHERE id = {$lineId}")->loadResult()
                : null,
        ];
    };

    // The real post-placement entry point, on the real order row.
    $activate = static function (int $orderId) use ($db, $p): array {
        $order = $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadObject();
        $engine = new \Alfa\Plugin\Alfa\Subscriptions\Engine\SubscriptionEngine();
        $activated = $engine->activateForOrder($order);
        $subscription = $db->setQuery(
            "SELECT id, tax_name FROM `{$p}plg_alfa_subscriptions` WHERE id_origin_order = {$orderId}",
        )->loadObject();

        return [
            'created' => $activated,
            'label' => $subscription === null ? null : (string) $subscription->tax_name,
            'links' => (int) $db->setQuery(
                "SELECT COUNT(*) FROM `{$p}plg_alfa_subscriptions_orders` WHERE id_order = {$orderId}",
            )->loadResult(),
        ];
    };

    // ── 4. the width the plugin column always held, end to end ──────────────
    // 16 characters is what BOTH columns held before this decision, so this arm
    // answers the same on an unaltered database as on a widened one. It is what
    // proves the fixture wiring, the engine call and the teardown's own deletes
    // of the four plugin tables — none of which the gate census covers — rather
    // than leaving them to run for the first time behind the widening.
    $logged = [];
    $shortLabel = $label(16);
    $short = $writeOrder($shortLabel);

    check('4. an order line carries a label of the width the columns always held',
        $short['order'] > 0 ?: $short['refusal'], true);
    check('   stored whole on the line', $short['stored'], $shortLabel);

    if ($short['order'] > 0) {
        $logged = [];
        $shortRun = $activate($short['order']);

        check('4b. the activation subscribed that line', $shortRun['created'], 1);
        check('4c. freezing the order line\'s label byte for byte', $shortRun['label'], $shortLabel);
        check('4d. with nothing clamped on the way', $clampWarnings(), []);
        check('4e. and the origin order linked to it', $shortRun['links'], 1);
    } else {
        skip('4b. the activation arm at the old width: no order line could be written to activate from — see 4.');
    }

    // ── 5. the full catalogue width ─────────────────────────────────────────
    $logged = [];
    $wide = $writeOrder($wideLabel);

    check('5. an order line can carry a full-width tax label', $wide['order'] > 0 ?: $wide['refusal'], true);
    check('   stored whole on the line at the catalogue width', $wide['stored'], $wideLabel);

    if ($wide['order'] > 0) {
        $logged = [];
        $wideRun = $activate($wide['order']);

        check('6. the activation subscribed the full-width line', $wideRun['created'], 1);
        check('6b. and the subscription froze the order line\'s label, byte for byte', $wideRun['label'], $wideLabel);
        check('    at its full length', $wideRun['label'] === null ? null : mb_strlen($wideRun['label']), $catalogueWidth);
        check('6c. with nothing clamped on the way', $clampWarnings(), []);
        check('6d. and the origin order linked to it', $wideRun['links'], 1);
    } else {
        skip('6. the full-width activation arm: no order line could be written to activate from — see 5.');
    }
} catch (\Throwable $unexpected) {
    $fail++;
    echo '  FAIL the suite itself raised ', $unexpected::class, ': ', $unexpected->getMessage(),
        "\n       at ", $unexpected->getFile(), ':', $unexpected->getLine(), "\n";
} finally {
    $teardown();
}

echo "\nsubscription tax name: {$pass} passed, {$fail} failed", $skip > 0 ? ", {$skip} skipped" : '', "\n";

exit($fail === 0 ? 0 : 1);
