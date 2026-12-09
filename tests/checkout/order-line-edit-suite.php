<?php

/**
 * Editing an existing order line keeps its commercial terms; a reprice is asked for by name.
 *
 * THE DEFECT THIS PINS (owner, 2026-09-24). An operator opened an existing
 * order line of a variant product, changed the quantity from 3 to 4 and saved.
 * The popup had shown 49.60, four at the line's own 12.40. The row saved at
 * 141.36: four at today's catalogue price, with today's catalogue discount,
 * under today's catalogue name. Three things did it. The popup always posts
 * the line's seeded variant selection, and the controller read any posted
 * selection as a reconfigure and repriced the line from the catalogue at the
 * STORED quantity. The line writer then compared the posted unit price with
 * today's catalogue and, finding them equal, kept the catalogue result. And
 * the name, the codes and the tax were refrozen from the catalogue on every
 * save. The popup's own figure came from JavaScript arithmetic that knew none
 * of this.
 *
 * THE CONTRACT. w10a-q6, w10a-q7, w10a-q2, new::rest-patch-zero-unit-price and
 * the owner's message of 2026-09-24, as the lane design D1-D11 reconciles them:
 *
 *   - LEAVE UNCHANGED (the popup's default, the API's omitted field) rescales
 *     the line's authoritative whole-line GROSS amounts to the new quantity,
 *     rounded once at the order's frozen scale, and splits each at the line's
 *     stored tax rate for its net (2026-10-05, unit F: owner ruling
 *     w24-frozen-money-tiny-line-vat B, [FZ]); it asks the catalogue nothing;
 *     a new quantity is judged by the payable unit the line stores, as a new
 *     line is, and a line written before that unit was kept is priced again
 *     first (2026-10-05, unit F: owner ruling w28-zero-line-payable-amount,
 *     [FZL]);
 *   - CLEAR (the API's null) is the explicit reprice: today's canonical price
 *     for the line's own configuration at the POSTED quantity;
 *   - SET (the API's number) is the explicit custom price; 0 is money, a
 *     negative or malformed amount is refused and nothing is written;
 *   - a posted selection equal to the frozen one is not a reconfigure; a
 *     changed one needs Set or Clear;
 *   - a new line is priced by today's pipeline with its resolved combination,
 *     and never merged into an existing line;
 *   - the popup's preview is the save's own dry-run, column for column;
 *   - the configuration and the line are one transaction;
 *   - the admin popup and the REST verbs store the same row;
 *   - the manual discount is the line's stored SETTING (pass2::MONEY-12):
 *     omitted keeps it, a value sets it, 0 clears it, the same value twice
 *     changes nothing, and it comes off the line's pre-manual amounts; the
 *     stored per-line tick decides whether it reduces a custom price
 *     (w10a-q4, custom-price-with-manual-discount D);
 *   - a custom price stores its own whole-line net and gross, as the engine
 *     computed them (custom_total_tax_excl / custom_total_tax_incl), at every
 *     door that sets it, and clears them with the price; the manual discount
 *     on a custom price comes off that pair ("Do not reconstruct these origins
 *     later from final totals"). At the quantity the price was set or placed
 *     at, the tick on then off restores the line exactly under any tax chain
 *     ([CX3]). A quantity edit re-extends the custom rate, rate x new quantity
 *     rounded once and split at the line's stored tax rate
 *     (w19-custom-rate-quantity-edit-gross C), so on a single rate Leave
 *     stores the pair a fresh Set at the new quantity stores ([CT8], [FR4b]);
 *     a manual cut comes off the gross and its net is the split of what is
 *     left, on a kept line at its stored rate and on a freshly priced one
 *     through the chain the engine charged (2026-10-05, unit F, owner ruling
 *     w28 model G), so on a single rate Leave and Set store the same pair, and
 *     under a chain their nets differ by the stored rate's cents ([CT8], [CX2]);
 *     the tick on then off returns to the pair exactly ([FR4d]); and every
 *     quantity edit stores the saving as base - final ([P2b], [CT7], [P2d]);
 *   - a new line is checked as add-to-cart checks it: a required option left
 *     out is refused at both doors, never priced as the bare product
 *     (w15-new-line-required-options B, [RO]);
 *   - a sale the catalogue can no longer draw or resolve (an unpublished or
 *     deleted combination, a snapshot that resolves elsewhere) is shown as
 *     sold, read-only: Leave rescales its own money, Set prices it on its own
 *     stored terms, Clear refuses it (w15-sold-configuration-changed-or-gone
 *     B, [SO]);
 *   - a custom unit rate may be finer than the currency, up to 8 decimal
 *     places and 14 significant digits: the line is rate x quantity rounded
 *     once, and the rate is shown at its own precision wherever it is shown
 *     (w15-custom-price-finer-than-scale, [FR]);
 *   - a refused Save keeps what the operator typed, as the payment and
 *     shipment modals do: the popup comes back (kept=1) with the price
 *     command and its amount, the quantity, the manual discount, the
 *     configuration and a new line's product, nothing is written, and any
 *     other open forgets it ([KL]). A composition that carried a chosen file
 *     reopens as the popup first showed it, because the file cannot be
 *     posted again; a baseline rides the redisplay only for a composition
 *     the operator changed.
 *
 * NOTHING HERE TOUCHES A MERCHANT ROW. Every product, field, combination,
 * price, discount, series, order and line is this run's own, created below
 * and removed by id in the teardown; so is the blocked, passwordless account
 * each cold-pricing drive is run under, removed as that drive ends. The status
 * is the run's own too, in this process's copies of the status tables
 * (harness/OwnStatuses.php), and the staff verbs act as the run's own Super
 * User (harness/OwnShop.php), made before the first count. The status notifies
 * nobody and the series is this run's, so no mail is sent and no real document
 * number is used. The census at the end reads through a SECOND connection: the
 * run's rows by id, and every table of the site counted before the first
 * fixture and after the teardown (harness/BackgroundTables.php). The runner's
 * tables are this process's copies, so the run's rows there are read on this
 * connection, and a bell left in the copy on purpose is found ([T1]).
 *
 * Run from the docroot:
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/order-line-edit-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'alfa.demosites.gr';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/FixtureIds.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';

use Alfa\Component\Alfa\Administrator\Controller\OrderController;
use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderHelper;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentRenderer;
use Alfa\Component\Alfa\Administrator\Service\Document\OrderItemLines;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryService;
use Alfa\Component\Alfa\Administrator\Service\Order\InventoryBridge;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderLineMoney;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationFacts;
use Alfa\Component\Alfa\Api\Controller\OrderopsController;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Service\Checkout\OrderPlacement;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\ExplicitPriceInstruction;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceCalculator;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceComputationEngine;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Alfa\Component\Alfa\Site\Service\Pricing\VariantSelection;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\QueryMonitorInterface;
use Joomla\Input\Input;
use Joomla\Session\SessionInterface;

// 2026-10-02 (HYGIENE-2 H8): the session this run starts leaves a row in the
// session table, which no census counts. It is removed when the run ends.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadDocument();

define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_alfa/forms');

$app->loadIdentity(new User(0));

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// THE ORACLE HAS ITS OWN CONNECTION. "Committed" is only provable by a reader
// that shares no transaction with the writer, and it reads the real tables,
// never this process's copies.
$other = BackgroundTables::second();

$pass = 0;
$fail = 0;
$skip = 0;

/**
 * @param string $what What is being asserted.
 * @param mixed  $got  What happened.
 * @param mixed  $want What had to happen.
 */
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n";
    echo '    got  ', var_export($got, true), "\n";
    echo '    want ', var_export($want, true), "\n";
};

$skipped = static function (string $what, string $why) use (&$skip): void {
    $skip++;
    echo "  SKIP {$what}: {$why}\n";
};

/** Records every statement, so what a save or a preview wrote can be asserted. */
final class LineEditRecorder implements QueryMonitorInterface
{
    /** @var string[] */
    public array $seen = [];

    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        $this->seen[] = $sql;
    }

    public function stopQuery(): void
    {
    }
}

/**
 * Fails the first statement that carries every needle and starts with the verb.
 *
 * The monitor sees the SQL with the prefix already replaced, so the needles are
 * handed in prefixed.
 */
final class LineEditFailAt implements QueryMonitorInterface
{
    public bool $fired = false;

    /**
     * @param string[] $needles Fragments the statement must all contain.
     * @param string   $verb    The statement verb.
     */
    public function __construct(private array $needles, private string $verb)
    {
    }

    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        if ($this->fired || !str_starts_with(ltrim(strtoupper($sql)), $this->verb)) {
            return;
        }

        foreach ($this->needles as $needle) {
            if (!str_contains($sql, $needle)) {
                return;
            }
        }

        $this->fired = true;

        throw new ExecutionFailureException($sql, 'Injected failure for this test', 1213);
    }

    public function stopQuery(): void
    {
    }
}

/**
 * The shipped controller, with its one output seam observed instead of closing
 * the process. Every task, guard and decoder is the shipped one.
 */
final class LineEditProbeController extends OrderController
{
    /** @var array|null What the dry-run task answered. */
    public ?array $emitted = null;

    /** @var \Closure|null The order model the next tasks get instead of the shipped one ([KL13]). */
    public static ?\Closure $orderModel = null;

    protected function emitOrderItemPreview(array $response): void
    {
        $this->emitted = $response;
    }

    protected function getOrderModel(): \Alfa\Component\Alfa\Administrator\Model\OrderModel
    {
        return self::$orderModel !== null ? (self::$orderModel)() : parent::getOrderModel();
    }
}

/**
 * The shipped REST controller; only displayItem() is replaced, because it
 * renders a JSON:API document a CLI harness has no application for.
 */
final class LineEditProbeOrderopsController extends OrderopsController
{
    /**
     * @var string
     */
    protected $name = 'orders';

    /**
     * @param   integer|null  $id  The order id the verb finished on.
     *
     * @return  static
     */
    public function displayItem($id = null)
    {
        return $this;
    }

    /**
     * The API application's own model. A CLI harness boots the SITE
     * application, whose MVC prefix would name a model the API never uses.
     */
    public function getModel($name = '', $prefix = '', $config = [])
    {
        return $this->factory->createModel(ucfirst($name ?: 'order'), 'Api', $config + ['ignore_request' => true]);
    }
}

echo "Editing an order line keeps its terms; a reprice is asked for by name\n", str_repeat('=', 70), "\n\n";

$run = bin2hex(random_bytes(4));
$tag = 'ALFA-LE-' . strtoupper($run);

$created = [
    'torn' => false,
    'users' => [],
    'orders' => [], 'series' => [], 'userinfo' => [], 'documents' => [],
    'items' => [], 'fields' => [], 'values' => [], 'combos' => [], 'categories' => [],
    'prices' => [], 'discounts' => [], 'locations' => [],
];

// ── the translation tables the fixtures write names into ─────────────────────
$langTables = ['items' => [], 'combos' => [], 'fields' => [], 'values' => []];

foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa\\_item%'")->loadColumn() ?: [] as $table) {
    if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', (string) $table)) {
        continue;
    }

    $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn() ?: [];

    if (!\in_array('name', $columns, true)) {
        continue;
    }

    if (\in_array('id_item', $columns, true) && str_starts_with((string) $table, $p . 'alfa_items_')) {
        $langTables['items'][] = (string) $table;
    } elseif (\in_array('id_item_combination', $columns, true)) {
        $langTables['combos'][] = (string) $table;
    } elseif (\in_array('id_item_field_value', $columns, true)) {
        $langTables['values'][] = (string) $table;
    } elseif (\in_array('id_item_field', $columns, true)) {
        $langTables['fields'][] = (string) $table;
    }
}

// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

// ── teardown, registered BEFORE the first fixture row ───────────────────────
// Id-scoped and idempotent: it deletes exactly what this run recorded, and a
// shutdown re-entry after a fatal retries the whole sweep.
$teardown = static function () use ($since, $db, $p, &$created, $langTables, $tag): void {
    if ($created['torn']) {
        return;
    }

    try {
        // A fault arm that died mid-save must not leave the sweep inside its transaction.
        if ((int) (new \ReflectionProperty($db, 'transactionDepth'))->getValue($db) > 0) {
            $db->transactionRollback();
        }
    } catch (\Throwable $e) {
        echo '  note an open transaction could not be rolled back: ', $e->getMessage(), "\n";
    }

    $db->setMonitor(null);

    // 2026-10-02 (HYGIENE-2 H9): AN EMPTY LIST IS NOT A STATEMENT. A list is
    // the distinct positive ids this run recorded; one that holds nothing is
    // '' and $sweep skips the statement built on it. It never reads as 0: in
    // the shop's tables 0 is a real key (a guest's rows, the "all" row of a
    // scope), and a statement keyed by it removes rows this run never made.
    $ids = static fn (array $list): string => implode(',', array_filter(
        array_map('intval', array_unique($list)),
        static fn (int $id): bool => $id > 0,
    ));
    $sweep = static function (string $sql) use ($db): void {
        if (str_contains($sql, 'IN ()') || str_contains($sql, "IN ('')")) {
            return;
        }

        try {
            $db->setQuery($sql)->execute();
        } catch (\Throwable $e) {
            echo '  note a teardown statement failed: ', $e->getMessage(), "\n";
        }
    };

    // Holds and deductions go back before the rows that name them do.
    foreach ($created['orders'] as $orderId) {
        try {
            InventoryBridge::restoreOrder((int) $orderId);
        } catch (\Throwable $e) {
            echo '  note restoreOrder failed for a fixture order: ', $e->getMessage(), "\n";
        }
    }

    $orders = $ids($created['orders']);
    $items = $ids($created['items']);

    foreach ($orders === '' ? [] : ($db->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_order IN ({$orders})")->loadColumn() ?: []) as $docId) {
        $created['documents'][] = FixtureIds::id('alfa_documents', (int) $docId);
    }

    $docs = $ids($created['documents']);
    $sweep("DELETE FROM `{$p}alfa_document_taxes` WHERE id_document IN ({$docs})");
    $sweep("DELETE FROM `{$p}alfa_document_items` WHERE id_document IN ({$docs})");
    $sweep("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE source_type = 'document' AND source_id IN ({$docs})");
    $sweep("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'document' AND source_id IN ({$docs})");
    $sweep("DELETE FROM `{$p}alfa_documents` WHERE id IN ({$docs})");

    // The operations behind this run's own stock rows, its receipt included, go with them.
    $sweep(
        "DELETE FROM `{$p}alfa_inventory_operations` WHERE operation_id IN (SELECT operation_id FROM ("
        . "SELECT operation_id FROM `{$p}alfa_inventory_movements` WHERE item_id IN ({$items}) AND operation_id <> ''"
        . " UNION SELECT operation_id FROM `{$p}alfa_inventory_reservations` WHERE item_id IN ({$items}) AND operation_id <> '') x)",
    );

    foreach (['alfa_inventory_movements', 'alfa_inventory_reservations', 'alfa_inventory_stock'] as $table) {
        $sweep("DELETE FROM `{$p}{$table}` WHERE item_id IN ({$items})");
    }

    $locations = $ids($created['locations']);
    $sweep("DELETE FROM `{$p}alfa_inventory_stock` WHERE location_id IN ({$locations})");
    $sweep("DELETE FROM `{$p}alfa_inventory_locations` WHERE id IN ({$locations}) AND title LIKE " . $db->quote($tag . '%'));

    $sweep("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id IN ({$orders})");
    $sweep("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id IN ({$orders})");
    $sweep("DELETE FROM `{$p}alfa_order_downloads` WHERE id_order IN ({$orders})");
    $sweep("DELETE FROM `{$p}alfa_order_item_fields` WHERE id_order IN ({$orders})");
    $sweep("DELETE FROM `{$p}alfa_order_activity_log` WHERE id_order IN ({$orders})");
    $sweep("DELETE FROM `{$p}alfa_order_items` WHERE id_order IN ({$orders})");

    foreach ($created['orders'] as $orderId) {
        $orderId = (int) $orderId;
        $sweep(
            "DELETE FROM `{$p}alfa_notifications` WHERE dedup_key IN ("
            . $db->quote('order:' . $orderId) . ', ' . $db->quote('orders.activitylog.' . $orderId) . ')'
            . ' OR dedup_key LIKE ' . $db->quote('documents.autoissue.' . $orderId . '.%'),
        );
    }

    // The work the order's changes owed after their commit goes with the order.
    $sweep("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id IN ({$orders})");
    $sweep("DELETE FROM `{$p}alfa_orders` WHERE id IN ({$orders})");

    // The cold-pricing accounts. Each drive removes its own, so this finds one
    // only after a drive died; the name marker keeps it off any other account.
    $users = $ids($created['users']);
    $sweep("DELETE FROM `{$p}user_usergroup_map` WHERE user_id IN ({$users})");
    $sweep("DELETE FROM `{$p}users` WHERE id IN ({$users}) AND username LIKE " . $db->quote(strtolower($tag) . '.cold.%'));

    $sweep("DELETE FROM `{$p}alfa_user_info` WHERE id IN (" . $ids($created['userinfo']) . ')');
    $sweep("DELETE FROM `{$p}alfa_document_series` WHERE id IN (" . $ids($created['series']) . ')');

    $discounts = $ids($created['discounts']);
    $sweep("DELETE FROM `{$p}alfa_discount_categories` WHERE discount_id IN ({$discounts})");
    $sweep("DELETE FROM `{$p}alfa_discounts` WHERE id IN ({$discounts})");

    $combos = $ids($created['combos']);

    foreach ($langTables['combos'] as $table) {
        $sweep('DELETE FROM ' . $db->quoteName($table) . " WHERE id_item_combination IN ({$combos})");
    }

    $sweep("DELETE FROM `{$p}alfa_item_combination_values` WHERE combination_id IN ({$combos})");
    $sweep("DELETE FROM `{$p}alfa_item_combinations` WHERE id IN ({$combos})");

    foreach ($langTables['items'] as $table) {
        $sweep('DELETE FROM ' . $db->quoteName($table) . " WHERE id_item IN ({$items})");
    }

    $sweep("DELETE FROM `{$p}alfa_item_option_values` WHERE item_id IN ({$items})");
    $sweep("DELETE FROM `{$p}alfa_items_price_index` WHERE item_id IN ({$items})");
    $sweep("DELETE FROM `{$p}alfa_items_prices` WHERE item_id IN ({$items})");
    $sweep("DELETE FROM `{$p}alfa_items_categories` WHERE item_id IN ({$items})");
    $sweep("DELETE FROM `{$p}alfa_items` WHERE id IN ({$items}) AND sku LIKE " . $db->quote($tag . '%'));

    $values = $ids($created['values']);

    foreach ($langTables['values'] as $table) {
        $sweep('DELETE FROM ' . $db->quoteName($table) . " WHERE id_item_field_value IN ({$values})");
    }

    $sweep("DELETE FROM `{$p}alfa_item_field_values` WHERE id IN ({$values})");

    $fields = $ids($created['fields']);

    foreach ($langTables['fields'] as $table) {
        $sweep('DELETE FROM ' . $db->quoteName($table) . " WHERE id_item_field IN ({$fields})");
    }

    $sweep("DELETE FROM `{$p}alfa_item_fields` WHERE id IN ({$fields})");
    $sweep("DELETE FROM `{$p}alfa_categories` WHERE id IN (" . $ids($created['categories']) . ')');

    ItemFieldsHelper::clearCache();

    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started.
    DelayedRuns::withdraw(db: $db, since: $since);

    // Raised only after the whole sweep ran: a sweep that died half-way is
    // retried in full by the shutdown re-entry.
    $created['torn'] = true;
};

register_shutdown_function($teardown);

// ── what every arm reads ─────────────────────────────────────────────────────
/** The money, identity and pricing-intent columns a line edit decides. */
$columns = [
    'quantity', 'id_combination', 'name', 'sku', 'gtin', 'mpn', 'weight', 'tax_name', 'tax_rate',
    'unit_price_tax_incl', 'unit_price_tax_excl', 'original_product_price',
    'base_total_tax_excl', 'base_total_tax_incl', 'reference_total_tax_excl', 'reference_total_tax_incl',
    'total_price_tax_excl', 'total_price_tax_incl',
    'discount_percent', 'discount_amount_tax_excl', 'discount_amount_tax_incl', 'custom_unit_price_tax_incl',
    // The custom price's own whole line (lane CT): parity and "nothing
    // written" arms compare it with the money it explains.
    'custom_total_tax_excl', 'custom_total_tax_incl',
    // The operator's stored intent (pass2::MONEY-12, w10a-q4): a parity or
    // "nothing written" arm compares it as it compares the money.
    'manual_discount_percent', 'manual_discount_scope',
    // The exact figures of a piece the money is rounded from, which every
    // writer writes with it and the percent is measured on ([FR4a], [FR4b]):
    // a parity or "nothing written" arm compares them as it compares the money.
    'exact_base_unit_tax_incl', 'exact_reference_unit_tax_incl', 'exact_final_unit_tax_incl',
];

/** One committed line, read through the second connection. */
$row = static fn (int $lineId): array => (array) ($other->setQuery(
    "SELECT * FROM `{$p}alfa_order_items` WHERE id = " . $lineId,
)->loadAssoc() ?: []);

/** The columns a line edit decides, normalised so a float and a decimal string compare. */
$normal = static function ($value) {
    if ($value === null) {
        return null;
    }

    if (\is_int($value) || \is_float($value) || (\is_string($value) && is_numeric($value) && !str_starts_with($value, '{'))) {
        return sprintf('%.8F', (float) $value);
    }

    return (string) $value;
};

$state = static function (int $lineId) use ($row, $columns, $normal): array {
    $all = $row($lineId);
    $out = [];

    foreach ($columns as $column) {
        $out[$column] = \array_key_exists($column, $all) ? $normal($all[$column]) : '(missing)';
    }

    return $out;
};

/** A line's frozen configuration rows, through the second connection. */
$snapshot = static fn (int $lineId): array => (array) ($other->setQuery(
    "SELECT id, id_item_field, id_item_field_value, field_label, value_text, payload, price_impact_tax_incl
       FROM `{$p}alfa_order_item_fields` WHERE id_order_item = " . $lineId . ' ORDER BY id',
)->loadAssocList() ?: []);

$currency = Currency::getDefault();
$minor = static fn ($value): int => Money::of((float) $value, $currency)->getMinorUnits();

/** Round-half-away of a minor-unit ratio: the rescale rule, stated independently. */
$rescaled = static function (int $oldMinor, int $newQty, int $oldQty): int {
    $numerator = $oldMinor * $newQty;
    $quotient = intdiv($numerator, $oldQty);
    $remainder = $numerator - $quotient * $oldQty;

    if (2 * abs($remainder) >= $oldQty) {
        $quotient += $numerator < 0 ? -1 : 1;
    }

    return $quotient;
};

/**
 * The net of a whole-line gross at a rate stated in thousandths of a percent (24% is 24000), half away from zero:
 * the split at a line's stored rate, stated independently (2026-10-05, unit F).
 */
$splitAt = static function (int $grossMinor, int $rateThousandths): int {
    $numerator = $grossMinor * 100000;
    $denominator = 100000 + $rateThousandths;
    $quotient = intdiv($numerator, $denominator);
    $remainder = $numerator - $quotient * $denominator;

    if (2 * abs($remainder) >= $denominator) {
        $quotient += $numerator < 0 ? -1 : 1;
    }

    return $quotient;
};

$superId = OwnShop::superUser($db, 'order-line-edit');

// Every table of the site, counted on the second connection before the first fixture and before this process holds a
// copy of any table; counted again after the teardown ([T1]).
$census = static fn (): array => BackgroundTables::census(db: $other, prefix: $p);
$censusBefore = $census();

$servedCategory = (int) $db->setQuery(
    "SELECT i.id_category_default FROM `{$p}alfa_items` i
      WHERE i.state = 1 AND i.id_category_default > 0
        AND EXISTS (SELECT 1 FROM `{$p}alfa_items_prices` pr WHERE pr.item_id = i.id AND pr.state = 1)
      ORDER BY i.id ASC",
    0,
    1,
)->loadResult();

$factory = $app->bootComponent('com_alfa')->getMVCFactory();

/**
 * POST to the shipped order controller, the way the popup does.
 *
 * Session::checkToken() and VariantHelper::requestSelection() both read the
 * APPLICATION's input, so the controller is handed that same object.
 *
 * @param string $task    saveOrderItem | previewOrderItem.
 * @param int    $lineId  The line (0 = a new one).
 * @param int    $orderId The order.
 * @param array  $post    Top-level post keys (jform, custom_price_action, sel, ...).
 * @param QueryMonitorInterface|null $monitor Installed around the task only.
 * @param array  $uploads conf_file uploads in $_FILES shape (name/type/tmp_name/error/size), or none.
 *
 * @return array What happened.
 */
$drive = static function (string $task, int $lineId, int $orderId, array $post, ?QueryMonitorInterface $monitor = null, array $uploads = []) use ($app, $factory, $superId, $db): array {
    $input = $app->getInput();
    $keys = ['jform', 'custom_price_action', 'custom_unit_price_tax_incl', 'manual_discount_percent', 'manual_discount_scope',
        'sel', 'opt', 'conf', 'id', 'id_order', 'task', 'custom_price', 'itemfields_payload_baseline', 'conf_file_chosen',
        'manual_discount_percent_shown', 'manual_discount_scope_shown'];

    foreach ($keys as $key) {
        $input->set($key, null);
        $input->post->set($key, null);
    }

    // The upload a browser would send beside the post, in $_FILES shape. The
    // platform's Files::set() is a deliberate no-op, so the decoded source is
    // written directly; cleared again below so no later arm inherits it.
    $filesSource = new \ReflectionProperty(Input::class, 'data');
    $filesData = (array) $filesSource->getValue($input->files);
    unset($filesData['conf_file']);

    if ($uploads !== []) {
        $filesData['conf_file'] = $uploads;
    }

    $filesSource->setValue($input->files, $filesData);

    foreach (['id' => $lineId, 'id_order' => $orderId] + $post as $key => $value) {
        $input->set($key, $value);
        $input->post->set($key, $value);
    }

    // A session the platform considers NEW is waved through as expired, so
    // the counter is nudged past its first request or a token could not fail.
    $app->getSession()->set('session.counter', 2);
    $token = Session::getFormToken();
    $input->set($token, 1);
    $input->post->set($token, 1);

    $app->loadIdentity(new User($superId));
    $app->getMessageQueue(true);

    $controller = new LineEditProbeController([], $factory, $app, $input);
    $thrown = '';
    $redirect = '';

    if ($monitor !== null) {
        $db->setMonitor($monitor);
    }

    try {
        if (!method_exists($controller, $task)) {
            throw new \BadMethodCallException('the controller has no task ' . $task);
        }

        $controller->$task();
        // Where the task sends the popup: the kept-post arms ([KL]) read it.
        $redirect = html_entity_decode((string) (new \ReflectionProperty($controller, 'redirect'))->getValue($controller));
    } catch (\Throwable $e) {
        $thrown = $e::class . ': ' . $e->getMessage();
    } finally {
        $db->setMonitor(null);
    }

    $queue = $app->getMessageQueue(true);

    foreach (array_merge($keys, [$token]) as $key) {
        $input->set($key, null);
        $input->post->set($key, null);
    }

    $filesData = (array) $filesSource->getValue($input->files);
    unset($filesData['conf_file']);
    $filesSource->setValue($input->files, $filesData);
    $app->loadIdentity(new User(0));

    return [
        'thrown' => $thrown,
        'errors' => array_values(array_map(
            static fn (array $m): string => (string) $m['message'],
            array_filter($queue, static fn (array $m): bool => \in_array($m['type'] ?? '', ['error', 'danger'], true)),
        )),
        'messages' => array_column($queue, 'message'),
        'emitted' => $controller->emitted,
        'redirect' => $redirect,
    ];
};

/**
 * One REST call, exactly as the route reaches the controller.
 *
 * @param string $task    updateLine | addLine.
 * @param int    $orderId The :id route variable.
 * @param int    $lineId  The :lineId route variable (0 for addLine).
 * @param array  $body    The decoded JSON body.
 *
 * @return array{class: string, code: int, message: string}
 */
$rest = static function (string $task, int $orderId, int $lineId, array $body) use ($app, $factory, $superId): array {
    $method = $task === 'addLine' ? 'POST' : 'PATCH';
    $_SERVER['REQUEST_METHOD'] = $method;
    $input = new Input([]);

    if ($method === 'POST') {
        $input->post->set('id', $orderId);
    } else {
        $input->set('id', $orderId);
        $input->set('lineId', $lineId);
    }

    $input->set('data', $body);

    $controller = new LineEditProbeOrderopsController([], $factory, $app, $input);
    $app->loadIdentity(new User($superId));
    $app->getMessageQueue(true);

    try {
        $controller->execute($task);
        $thrown = ['class' => '', 'code' => 0, 'message' => ''];
    } catch (\Throwable $e) {
        $thrown = ['class' => $e::class, 'code' => (int) $e->getCode(), 'message' => $e->getMessage()];
    } finally {
        $app->loadIdentity(new User(0));
        $app->getMessageQueue(true);
        $_SERVER['REQUEST_METHOD'] = 'POST';
    }

    return $thrown;
};

/** What the popup posts for a line: its own keys and quantity, and the price command. */
$popup = static fn (int $lineId, int $orderId, int $itemId, int $quantity, array $extra = []): array => array_merge([
    'jform' => ['id' => $lineId, 'id_order' => $orderId, 'id_item' => $itemId, 'quantity' => $quantity],
    'custom_price_action' => 'leave',
    'custom_unit_price_tax_incl' => '',
    'manual_discount_percent' => '',
], $extra);

/** Does any recorded statement name one of these table fragments? */
$touches = static function (array $seen, array $fragments): array {
    $hits = [];

    foreach ($seen as $sql) {
        foreach ($fragments as $fragment) {
            if (str_contains($sql, $fragment)) {
                $hits[$fragment] = true;
            }
        }
    }

    return array_keys($hits);
};

$writes = static fn (array $seen): array => array_values(array_filter(
    $seen,
    static fn (string $sql): bool => (bool) preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql),
));

/**
 * Runs a drive under a price context no pricing call of this process has used.
 *
 * PriceDataLoader keeps a product's price, discount and tax rows in a
 * per-request memo keyed by the product and the whole price context, so a
 * product priced earlier in this suite is priced again WITHOUT reading a
 * pricing table, and a "reads no pricing table" leg taken on a plain drive
 * cannot fail (ORDERLINE fix pass, review-proofs F1). The order's customer is
 * set to a disposable account made for this one drive. An account is part of
 * the price context only when it loads: an id no user holds prices as the
 * anonymous visitor, with no user id, and that is the context every guest
 * order of this suite has already used. So the account is a real row, and it
 * holds the guest group, which gives it the groups those guest orders are
 * priced with. Its id is new to the process: the order's price context is
 * then new, and any pricing call inside the drive reads the tables the
 * recorder watches. A drive whose context did not take the account is not
 * run: every "reads no pricing table" leg taken here would pass unproven.
 * The loader also keeps each product's price rows for the whole process,
 * whatever the context, so a new context alone no longer makes a pricing call
 * read the price table: the drive runs with every row the loader kept
 * forgotten, as a writer of the rows forgets them (forgetLoaded()), so a
 * pricing call inside it reads the price table as well.
 * The customer is restored and the account removed before this returns; the
 * teardown removes one a fatal left behind.
 *
 * @param int      $orderId The order the drive writes.
 * @param callable $run     The drive.
 *
 * @return mixed What the drive returned.
 */
$coldPricing = static function (int $orderId, callable $run) use ($db, $p, $tag, &$created): mixed {
    static $drives = 0;

    $drives++;

    $account = (object) [
        'name' => 'Line edit cold context', 'username' => strtolower($tag) . '.cold.' . $drives,
        'email' => strtolower($tag) . '.cold.' . $drives . '@example.test', 'password' => '', 'block' => 1, 'sendEmail' => 0,
        'registerDate' => gmdate('Y-m-d H:i:s'), 'params' => '{}', 'authProvider' => '',
    ];
    $db->insertObject('#__users', $account, 'id');
    $freshUser = (int) $account->id;
    $created['users'][] = FixtureIds::id('users', $freshUser);
    $db->setQuery(
        "INSERT INTO `{$p}user_usergroup_map` (user_id, group_id) VALUES ({$freshUser}, "
        . (int) \Joomla\CMS\Component\ComponentHelper::getParams('com_users')->get('guest_usergroup', 1) . ')',
    )->execute();

    $customer = $db->setQuery("SELECT id_user FROM `{$p}alfa_orders` WHERE id = " . $orderId)->loadResult();
    $db->setQuery("UPDATE `{$p}alfa_orders` SET id_user = " . $freshUser . ' WHERE id = ' . $orderId)->execute();

    try {
        if (OrderHelper::buildOrderPriceContext($orderId)->getUserId() !== $freshUser) {
            throw new \RuntimeException('The cold-pricing account ' . $freshUser . ' did not reach the order\'s price context.');
        }

        PriceDataLoader::forgetLoaded();

        return $run();
    } finally {
        $db->setQuery(
            "UPDATE `{$p}alfa_orders` SET id_user = " . ($customer === null ? 'NULL' : (int) $customer) . ' WHERE id = ' . $orderId,
        )->execute();
        $db->setQuery("DELETE FROM `{$p}user_usergroup_map` WHERE user_id = " . $freshUser)->execute();
        $db->setQuery("DELETE FROM `{$p}users` WHERE id = " . $freshUser . ' AND username = ' . $db->quote($account->username))->execute();
    }
};

try {
    if ($superId <= 0 || $servedCategory <= 0 || $currency->getDecimalPlaces() !== 2) {
        $skipped('the whole suite', 'this install lacks a Super User, a served category, or a two-decimal default currency');

        throw new \RuntimeException('preconditions');
    }

    $now = gmdate('Y-m-d H:i:s');

    // ══ FIXTURES ═════════════════════════════════════════════════════════════
    // THE STATUS GOES IN FIRST, outside any transaction: a quiet one of the
    // run's own (OwnStatuses), in this process's copies of the status tables,
    // after the shop's in their order. It RESERVES (stock_operation 1): an edit
    // converges holds, and nothing is physically deducted.
    $statusId = OwnStatuses::make($db, 'order-line-edit reserving ' . $tag, ['stock_operation' => 1, 'ordering' => 9000]);

    $category = (object) [
        'parent_id' => 0, 'meta_data' => '{}', 'layouts' => '{}', 'list_options' => '{}',
        'state' => 0, 'created_by' => 0, 'modified' => $now, 'modified_by' => 0, 'ordering' => 0,
    ];
    $db->insertObject('#__alfa_categories', $category, 'id');
    $created['categories'][] = FixtureIds::id('alfa_categories', (int) $category->id);
    $fixtureCategory = (int) $category->id;

    /** A product of this run's own, named in every language. */
    $makeItem = static function (string $key, int $manageStock, array $categories) use ($db, $servedCategory, $tag, $now, $langTables, &$created): int {
        $item = (object) [
            'id_category_default' => $servedCategory, 'sku' => $tag . '-' . $key, 'gtin' => 'GTIN-' . $key,
            // No product starts with stock figures (the columns stay NULL): an
            // untracked product needs none, and a tracked one's come from its
            // kernel receipt, which writes them.
            'mpn' => 'MPN-' . $key, 'quantity_min' => 1,
            'quantity_step' => 1, 'manage_stock' => $manageStock, 'weight' => 2, 'is_virtual' => 0,
            // Holds are claims, not shelf moves: a reserving order may hold more
            // than the shelf carries, so the kernel's backorder guard never
            // decides an arm here.
            'backorder' => 'allow',
            'state' => 1, 'modified' => $now, 'meta_data' => '{}', 'layouts' => '{}',
        ];
        $db->insertObject('#__alfa_items', $item, 'id');
        $itemId = (int) $item->id;
        $created['items'][] = FixtureIds::id('alfa_items', $itemId);

        foreach ($categories as $categoryId) {
            $link = (object) ['item_id' => $itemId, 'category_id' => $categoryId];
            $db->insertObject('#__alfa_items_categories', $link);
        }

        foreach ($langTables['items'] as $table) {
            $name = (object) ['id_item' => $itemId, 'name' => 'Catalogue ' . $key . ' ' . $tag, 'alias' => strtolower($tag . '-' . $key)];
            $db->insertObject($table, $name);
        }

        return $itemId;
    };

    /** A price row (net), item-level or for one combination. */
    $makePrice = static function (int $itemId, float $net, ?int $combinationId = null) use ($db, $currency, &$created): void {
        $price = (object) [
            'value' => $net, 'item_id' => $itemId, 'combination_id' => $combinationId, 'mode' => 'price',
            'currency_id' => $currency->getId(), 'usergroup_id' => 0, 'user_id' => 0, 'country_id' => 0,
            'state' => 1, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0,
        ];
        $db->insertObject('#__alfa_items_prices', $price, 'id');
        $created['prices'][] = FixtureIds::id('alfa_items_prices', (int) $price->id);
    };

    $plainId = $makeItem('PLAIN', 0, [$servedCategory]);
    $makePrice($plainId, 12.50);

    $managedId = $makeItem('STOCK', 1, [$servedCategory]);
    $makePrice($managedId, 12.50);

    // ITS STOCK IS AT A LOCATION OF ITS OWN (owner ruling 2026-10-06): the 100 units
    // it carries are received there through the kernel, so the holds an edit
    // converges are drawn from this run's own stock, never at the shop's default
    // location. The figure on the row is the receipt's, as before.
    $location = (object) [
        'title' => $tag . '-LOC', 'location_type' => 'physical', 'capabilities' => 'storage,fulfillment',
        'kind' => 'warehouse', 'is_default' => 0, 'state' => 1, 'ordering' => 999,
        'created' => $now, 'created_by' => 0, 'modified_by' => 0,
    ];
    $db->insertObject('#__alfa_inventory_locations', $location, 'id');
    $created['locations'][] = FixtureIds::id('alfa_inventory_locations', (int) $location->id);
    $db->setQuery("UPDATE `{$p}alfa_items` SET stock = 0, available_quantity = 0 WHERE id = {$managedId}")->execute();

    if ((new InventoryService())->adjust(itemId: $managedId, combinationId: null, quantityDelta: 100.0, locationId: (int) $location->id, sourceType: 'test_fixture', sourceId: $managedId) === null) {
        throw new \RuntimeException('the stock of the run\'s own product was not received');
    }

    // A VARIANT product: one choice dimension with two values, a combination
    // on each, the second with a price and a name of its own, and a live
    // catalogue discount scoped to this run's category alone.
    $variantId = $makeItem('VAR', 0, [$servedCategory, $fixtureCategory]);
    $makePrice($variantId, 10.00);

    // A 2.2.x docroot still has the field key column, NOT NULL and unique, which 2.3.0 dropped: written only there,
    // never read; the run keeps its fields by id.
    $fieldKey = array_key_exists('field_name', $db->getTableColumns('#__alfa_item_fields'));
    $field = (object) (($fieldKey ? ['field_name' => 'le_' . $run . '_size'] : []) + [
        'type' => 'choice', 'informational' => 0, 'required' => 0,
        'show_on_listing' => 0, 'params' => json_encode(['render_as' => 'buttons']), 'state' => 1, 'ordering' => 0,
    ]);
    $db->insertObject('#__alfa_item_fields', $field, 'id');
    $created['fields'][] = FixtureIds::id('alfa_item_fields', (int) $field->id);
    $fieldId = (int) $field->id;

    foreach ($langTables['fields'] as $table) {
        $name = (object) ['id_item_field' => $fieldId, 'name' => 'LE Size', 'alias' => 'le-size-' . $run];
        $db->insertObject($table, $name);
    }

    $valueIds = [];

    foreach (['a' => 'Small', 'b' => 'Large'] as $key => $label) {
        $value = (object) ['item_field_id' => $fieldId, 'params' => '{}', 'state' => 1, 'ordering' => \count($valueIds)];
        $db->insertObject('#__alfa_item_field_values', $value, 'id');
        $created['values'][] = FixtureIds::id('alfa_item_field_values', (int) $value->id);
        $valueIds[$key] = (int) $value->id;

        foreach ($langTables['values'] as $table) {
            $name = (object) ['id_item_field_value' => (int) $value->id, 'name' => $label, 'alias' => strtolower($label) . '-' . $run];
            $db->insertObject($table, $name);
        }
    }

    $comboIds = [];

    foreach (['a' => 1, 'b' => 0] as $key => $default) {
        $combo = (object) [
            'item_id' => $variantId, 'signature' => (string) $valueIds[$key],
            'sku' => $key === 'b' ? $tag . '-VAR-B' : '',
            'default_on' => $default, 'state' => 1, 'ordering' => \count($comboIds),
        ];
        $db->insertObject('#__alfa_item_combinations', $combo, 'id');
        $created['combos'][] = FixtureIds::id('alfa_item_combinations', (int) $combo->id);
        $comboIds[$key] = (int) $combo->id;

        $link = (object) ['combination_id' => (int) $combo->id, 'value_id' => $valueIds[$key]];
        $db->insertObject('#__alfa_item_combination_values', $link);
    }

    foreach ($langTables['combos'] as $table) {
        $name = (object) ['id_item_combination' => $comboIds['b'], 'name' => 'Catalogue VAR Large ' . $tag];
        $db->insertObject($table, $name);
    }

    // A THIRD combination the catalogue has since UNPUBLISHED (Medium): a
    // line that sold it can no longer be shown as sold.
    $medium = (object) ['item_field_id' => $fieldId, 'params' => '{}', 'state' => 1, 'ordering' => 2];
    $db->insertObject('#__alfa_item_field_values', $medium, 'id');
    $created['values'][] = FixtureIds::id('alfa_item_field_values', (int) $medium->id);
    $retired = (object) [
        'item_id' => $variantId, 'signature' => (string) $medium->id, 'sku' => $tag . '-VAR-M',
        'default_on' => 0, 'state' => 0, 'ordering' => 2,
    ];
    $db->insertObject('#__alfa_item_combinations', $retired, 'id');
    $created['combos'][] = FixtureIds::id('alfa_item_combinations', (int) $retired->id);
    $comboIds['m'] = (int) $retired->id;
    $link = (object) ['combination_id' => $comboIds['m'], 'value_id' => (int) $medium->id];
    $db->insertObject('#__alfa_item_combination_values', $link);

    // Each combination has a price of its own, so pricing the line WITHOUT its
    // selection (the item-level 10.00) is visibly wrong.
    $makePrice($variantId, 11.00, $comboIds['a']);
    $makePrice($variantId, 20.00, $comboIds['b']);

    $discount = (object) [
        'value' => 5, 'is_amount' => 0, 'behavior' => 0, 'apply_before_tax' => 1,
        'state' => 1, 'ordering' => -1, 'created_by' => 0, 'modified' => $now, 'modified_by' => 0,
    ];
    $db->insertObject('#__alfa_discounts', $discount, 'id');
    $created['discounts'][] = FixtureIds::id('alfa_discounts', (int) $discount->id);
    $scope = (object) ['discount_id' => (int) $discount->id, 'category_id' => $fixtureCategory];
    $db->insertObject('#__alfa_discount_categories', $scope);

    /** A field of this run's own, with its values, named in every language. */
    $makeField = static function (string $key, string $type, int $required, array $labels) use ($db, $run, $langTables, &$created, $fieldKey): array {
        $field = (object) (($fieldKey ? ['field_name' => 'le_' . $run . '_' . $key] : []) + [
            'type' => $type, 'informational' => 0, 'required' => $required,
            'show_on_listing' => 0, 'params' => json_encode(['render_as' => 'buttons']), 'state' => 1, 'ordering' => 0,
        ]);
        $db->insertObject('#__alfa_item_fields', $field, 'id');
        $created['fields'][] = FixtureIds::id('alfa_item_fields', (int) $field->id);

        foreach ($langTables['fields'] as $table) {
            $name = (object) ['id_item_field' => (int) $field->id, 'name' => 'LE ' . ucfirst($key), 'alias' => 'le-' . $key . '-' . $run];
            $db->insertObject($table, $name);
        }

        $values = [];

        foreach ($labels as $valueKey => $label) {
            $value = (object) ['item_field_id' => (int) $field->id, 'params' => '{}', 'state' => 1, 'ordering' => \count($values)];
            $db->insertObject('#__alfa_item_field_values', $value, 'id');
            $created['values'][] = FixtureIds::id('alfa_item_field_values', (int) $value->id);
            $values[$valueKey] = (int) $value->id;

            foreach ($langTables['values'] as $table) {
                $name = (object) ['id_item_field_value' => (int) $value->id, 'name' => $label, 'alias' => strtolower($label) . '-' . $key . '-' . $run];
                $db->insertObject($table, $name);
            }
        }

        return [(int) $field->id, $values];
    };

    /** Offer a field's values on a product as free options. */
    $offer = static function (int $itemId, array $valueIds) use ($db): void {
        foreach (array_values($valueIds) as $ordering => $valueId) {
            $row = (object) ['item_id' => $itemId, 'value_id' => $valueId, 'operation' => null, 'amount' => 0, 'apply_on' => null, 'ordering' => $ordering];
            $db->insertObject('#__alfa_item_option_values', $row, 'id');
        }
    };

    // AN OPTION-ONLY product (no combinations): a REQUIRED plain choice the
    // popup renders as opt[] — the dimension no variant fixture exercises.
    $optionItemId = $makeItem('OPT', 0, [$servedCategory]);
    $makePrice($optionItemId, 12.50);
    [$optionFieldId, $optionValues] = $makeField('colour', 'choice', 1, ['red' => 'Red', 'blue' => 'Blue']);
    $offer($optionItemId, $optionValues);

    // A PAYLOAD product: one configurator field (a payload widget's field
    // carries a single value and the composition as its payload).
    $payloadItemId = $makeItem('PAY', 0, [$servedCategory]);
    $makePrice($payloadItemId, 12.50);
    [$payloadFieldId, $payloadValues] = $makeField('design', 'configurator3d', 0, ['one' => 'Design']);
    $offer($payloadItemId, $payloadValues);

    ItemFieldsHelper::clearCache();

    // ── the orders ─────────────────────────────────────────────────────────
    $address = (object) ['id_user' => 0, 'name' => 'Line edit ' . $run, 'email' => 'line.edit.' . $run . '@example.test'];
    $db->insertObject('#__alfa_user_info', $address, 'id');
    $created['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $address->id);

    /**
     * An authoritative line, stated whole-line: what a real writer freezes.
     *
     * @param int         $itemId   The product.
     * @param int         $qty      The quantity.
     * @param array       $money    [baseIncl, baseExcl, refIncl, refExcl, finalIncl, finalExcl] in minor units, or null for a pre-Item-3 row.
     * @param string      $name     The line's own frozen name.
     * @param float|null  $custom   A stored custom unit price.
     * @param int|null    $combo    The combination.
     */
    $line = static function (int $itemId, int $qty, ?array $money, string $name, ?float $custom = null, ?int $combo = null) use ($tag): array {
        $final = $money ?? [0, 0, 0, 0, 2000, 1613];
        [$baseIncl, $baseExcl, $refIncl, $refExcl, $finalIncl, $finalExcl] = $final;
        $unitIncl = (int) round($finalIncl / $qty);
        $unitExcl = (int) round($finalExcl / $qty);

        $out = [
            'id_item' => $itemId,
            'id_combination' => $combo,
            'quantity' => $qty,
            'name' => json_encode(['en_gb' => $name, 'el_gr' => $name], JSON_UNESCAPED_UNICODE),
            'sku' => 'LINE-' . substr(md5($name), 0, 8),
            'gtin' => 'LG-' . substr(md5($name), 8, 6),
            'mpn' => 'LM-' . substr(md5($name), 14, 6),
            'weight' => 1.5,
            'unit_price_tax_incl' => $unitIncl / 100,
            'unit_price_tax_excl' => $unitExcl / 100,
            'total_price_tax_incl' => $finalIncl / 100,
            'total_price_tax_excl' => $finalExcl / 100,
            'original_product_price' => ($money === null ? $unitExcl : (int) round($baseExcl / $qty)) / 100,
            'tax_rate' => 24.0,
            'tax_name' => 'Frozen VAT ' . $tag,
        ];

        if ($money !== null) {
            $out += [
                'base_total_tax_incl' => $baseIncl / 100,
                'base_total_tax_excl' => $baseExcl / 100,
                'reference_total_tax_incl' => $refIncl / 100,
                'reference_total_tax_excl' => $refExcl / 100,
                'discount_amount_tax_incl' => max(0, $baseIncl - $finalIncl) / 100,
                'discount_amount_tax_excl' => max(0, $baseExcl - $finalExcl) / 100,
                'discount_percent' => $baseIncl > 0 ? round(max(0, $baseIncl - $finalIncl) / $baseIncl * 100, 2) : 0.0,
            ];
        }

        if ($custom !== null) {
            $out['custom_unit_price_tax_incl'] = $custom;
        }

        // What a piece is paid before any discount, as a line the engine priced
        // carries it: the custom rate, or the undiscounted gross over the
        // quantity, to eight places. A quantity edit on the line's own terms is
        // judged by it ([FZL]); an arm that needs another states its own.
        if ($money !== null) {
            $count = intdiv(2 * $baseIncl * 1000000 + $qty, 2 * $qty);
            $out['payable_unit'] = $custom !== null ? sprintf('%.8F', $custom) : sprintf('%d.%08d', intdiv($count, 100000000), $count % 100000000);
        }

        return $out;
    };

    $flat = static fn (int $incl, int $excl): array => [$incl, $excl, $incl, $excl, $incl, $excl];

    /**
     * Stores placed lines as their specs state them. Placement makes every line's money through OrderLineMoney:
     * a line stating no authority is given its charge as its base, a custom-priced line its pair, a line stating
     * no payable unit its base over its quantity, and every line units, a list price and a saving derived from what
     * it charges. These fixtures stand for rows older versions wrote as well, so a column a spec leaves out that a
     * row written before it holds as NULL is stored NULL (no authority for a null $money, no pair beside a custom
     * price, no payable unit), and the units, list price, saving and pair a spec states are stored as stated.
     *
     * @param array $specs   The line specs, in the order they were placed.
     * @param array $lineIds The placed lines' ids, in the same order.
     */
    $storeAsStated = static function (array $specs, array $lineIds) use ($db, $p): void {
        $lineIds = array_values($lineIds);
        $nullWhenLeftOut = ['base_total_tax_excl', 'base_total_tax_incl', 'reference_total_tax_excl', 'reference_total_tax_incl',
            'custom_total_tax_excl', 'custom_total_tax_incl', 'payable_unit'];
        $asStated = ['unit_price_tax_incl', 'unit_price_tax_excl', 'original_product_price', 'discount_percent',
            'discount_amount_tax_excl', 'discount_amount_tax_incl', 'custom_total_tax_excl', 'custom_total_tax_incl'];

        foreach (array_values($specs) as $index => $spec) {
            $set = [];

            foreach ($nullWhenLeftOut as $column) {
                if (($spec[$column] ?? null) === null) {
                    $set[$column] = $column . ' = NULL';
                }
            }

            // A row without whole-line money holds no exact figures of a piece either: no writer writes them for it
            // and the update fills none.
            if (($spec['base_total_tax_excl'] ?? null) === null) {
                foreach (['exact_base_unit_tax_incl', 'exact_reference_unit_tax_incl', 'exact_final_unit_tax_incl'] as $column) {
                    $set[$column] = $column . ' = NULL';
                }
            }

            foreach ($asStated as $column) {
                if (($spec[$column] ?? null) !== null) {
                    $set[$column] = $column . ' = ' . $db->quote((string) $spec[$column]);
                }
            }

            $db->setQuery("UPDATE `{$p}alfa_order_items` SET " . implode(', ', $set) . ' WHERE id = ' . (int) $lineIds[$index])->execute();
        }
    };

    $lineSpecs = [
        'A'  => $line($plainId, 2, $flat(2000, 1613), 'Owner line A ' . $run),
        'B'  => $line($variantId, 3, $flat(3720, 3000), 'E2E line B ' . $run, null, $comboIds['a']),
        'B2' => $line($variantId, 3, $flat(3720, 3000), 'E2E line B2 ' . $run, null, $comboIds['a']),
        'B3' => $line($variantId, 3, $flat(3720, 3000), 'E2E line B3 ' . $run, null, $comboIds['a']),
        'B4' => $line($variantId, 3, $flat(3720, 3000), 'E2E line B4 ' . $run, null, $comboIds['a']),
        'P'  => $line($plainId, 3, $flat(10000, 8065), 'Hundred line ' . $run),
        'D'  => $line($plainId, 3, [12000, 9677, 11000, 8871, 10000, 8065], 'Discounted line ' . $run),
        'S'  => $line($plainId, 2, [2500, 2016, 2500, 2016, 2400, 1935], 'Custom line ' . $run, 12.00),
        'Z0' => $line($plainId, 2, $flat(2000, 1613), 'Set zero line ' . $run),
        'S9' => $line($plainId, 2, $flat(2000, 1613), 'Set nine line ' . $run),
        'C'  => $line($plainId, 2, [2500, 2016, 2500, 2016, 2400, 1935], 'Clear line ' . $run, 12.00),
        'E'  => $line($plainId, 2, $flat(2000, 1613), 'Empty amount line ' . $run),
        'N'  => $line($plainId, 2, null, 'Legacy line ' . $run),
        'N2' => $line($plainId, 2, null, 'Legacy clear line ' . $run),
        'Q0' => $line($plainId, 1, $flat(1000, 806), 'Zero quantity line ' . $run),
        'M'  => $line($plainId, 2, $flat(5000, 4032), 'Manual discount line ' . $run),
        'MS' => $line($plainId, 2, [2500, 2016, 2500, 2016, 2400, 1935], 'Manual on custom line ' . $run, 12.00),
        'X1' => $line($plainId, 3, $flat(3720, 3000), 'Parity leave ' . $run),
        'X2' => $line($plainId, 3, $flat(3720, 3000), 'Parity leave ' . $run),
        'Y1' => $line($plainId, 2, $flat(2000, 1613), 'Parity set ' . $run),
        'Y2' => $line($plainId, 2, $flat(2000, 1613), 'Parity set ' . $run),
        'Z1' => $line($plainId, 2, [2500, 2016, 2500, 2016, 2400, 1935], 'Parity clear ' . $run, 12.00),
        'Z2' => $line($plainId, 2, [2500, 2016, 2500, 2016, 2400, 1935], 'Parity clear ' . $run, 12.00),
        'W'  => $line($plainId, 2, $flat(2000, 1613), 'Refusal line ' . $run),
        'H'  => $line($managedId, 2, $flat(3100, 2500), 'Stock line ' . $run),
        // FIX PASS fixtures. NS*: variant lines on the NON-default combination
        // with NO frozen snapshot — what the REST addLine and the legacy corpus
        // leave behind (LA-R1).
        'NS'   => $line($variantId, 2, $flat(4000, 3226), 'No snapshot line ' . $run, null, $comboIds['b']),
        'NS2'  => $line($variantId, 2, $flat(4000, 3226), 'No snapshot clear ' . $run, null, $comboIds['b']),
        'NSa'  => $line($variantId, 2, $flat(4000, 3226), 'No snapshot parity ' . $run, null, $comboIds['b']),
        'NSr'  => $line($variantId, 2, $flat(4000, 3226), 'No snapshot parity ' . $run, null, $comboIds['b']),
        'NSca' => $line($variantId, 2, $flat(4000, 3226), 'No snapshot parity clear ' . $run, null, $comboIds['b']),
        'NScr' => $line($variantId, 2, $flat(4000, 3226), 'No snapshot parity clear ' . $run, null, $comboIds['b']),
        'NU'   => $line($variantId, 2, $flat(4000, 3226), 'Retired combination line ' . $run, null, $comboIds['m']),
        'O'    => $line($optionItemId, 2, $flat(2000, 1613), 'Option line ' . $run),
        'PL'   => $line($payloadItemId, 2, $flat(3000, 2419), 'Payload line ' . $run),
        'QV'   => $line($plainId, 2, $flat(2000, 1613), 'Quantity refusal line ' . $run),
        'RD'   => $line($plainId, 3, [12000, 9677, 12000, 9677, 10000, 8065], 'REST discount line ' . $run),
        'RDa'  => $line($plainId, 2, $flat(5000, 4032), 'Manual parity ' . $run),
        'RDr'  => $line($plainId, 2, $flat(5000, 4032), 'Manual parity ' . $run),
        'SP'   => $line($plainId, 2, $flat(2000, 1613), 'Precision line ' . $run),
        'SPr'  => $line($plainId, 2, $flat(2000, 1613), 'Precision REST line ' . $run),
    ];

    $orderDraft = static fn (array $lines): array => [
        'id_user' => 0, 'customer_name' => 'Line edit ' . $run, 'customer_email' => 'line.edit.' . $run . '@example.test',
        'customer_is_guest' => 1, 'id_order_status' => $statusId, 'id_address_delivery' => (int) $address->id,
        'id_address_invoice' => (int) $address->id, 'id_currency' => $currency->getId(), 'source' => 'admin',
        'created_by' => 0, 'actor_name' => 'Order line edit suite', 'deduct_stock' => false, 'lines' => $lines,
    ];

    $placed = OrderCreator::create(draft: $orderDraft(array_values($lineSpecs)));
    $orderId = (int) $placed->orderId;
    $created['orders'][] = FixtureIds::id('alfa_orders', $orderId);
    $lines = array_combine(array_keys($lineSpecs), array_map('intval', $placed->lineIds));
    $storeAsStated($lineSpecs, $placed->lineIds);

    // Frozen at the order's own scale, as a real placement freezes it.
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $orderId)->execute();
    $db->setQuery("UPDATE `{$p}alfa_order_items` SET quantity = 0 WHERE id = " . $lines['Q0'])->execute();

    // The variant lines' frozen configuration: Small, as the customer chose it.
    // B4's snapshot says Large while its row sells Small: a configuration that
    // no longer resolves to the line's own combination.
    foreach (['B' => 'a', 'B2' => 'a', 'B3' => 'a', 'B4' => 'b'] as $key => $frozenValue) {
        $frozen = (object) [
            'id_order_item' => $lines[$key], 'id_order' => $orderId, 'id_item_field' => $fieldId,
            'id_item_field_value' => $valueIds[$frozenValue], 'field_label' => json_encode(['en_gb' => 'LE Size (frozen)']),
            'value_text' => json_encode(['en_gb' => 'Small (frozen)']), 'payload' => null,
            'price_impact_tax_excl' => 0, 'price_impact_tax_incl' => 0,
        ];
        $db->insertObject('#__alfa_order_item_fields', $frozen, 'id');
    }

    // The option line froze Red; the payload line froze a composition, in the
    // shape a payload widget stores it.
    $storedDesign = json_encode(['model' => 'le-' . $run, 'images' => [], 'texts' => ['0_0' => ['value' => 'Frozen']]], JSON_UNESCAPED_SLASHES);

    foreach ([
        ['O', $optionFieldId, $optionValues['red'], null],
        ['PL', $payloadFieldId, $payloadValues['one'], $storedDesign],
    ] as [$key, $frozenField, $frozenValue, $frozenPayload]) {
        $frozen = (object) [
            'id_order_item' => $lines[$key], 'id_order' => $orderId, 'id_item_field' => $frozenField,
            'id_item_field_value' => $frozenValue, 'field_label' => json_encode(['en_gb' => 'Frozen ' . $key]),
            'value_text' => json_encode(['en_gb' => 'Frozen value']), 'payload' => $frozenPayload,
            'price_impact_tax_excl' => 0, 'price_impact_tax_incl' => 0,
        ];
        $db->insertObject('#__alfa_order_item_fields', $frozen, 'id');
    }

    $context = OrderHelper::buildOrderPriceContext($orderId);
    $calculator = new PriceCalculator();

    /** Today's canonical price, asked independently of any writer. */
    $canonical = static fn (int $itemId, int $qty, ?int $combo = null) => $calculator->calculate(
        $itemId,
        $qty,
        $context,
        $combo !== null ? new VariantSelection(combinationId: $combo) : null,
    );

    $legacyRow = $row($lines['N']);
    $check('fixture: every line was placed with the authority it states',
        [\count($lines), $row($lines['A'])['base_total_tax_incl'] ?? null, \array_key_exists('base_total_tax_excl', $legacyRow) && $legacyRow['base_total_tax_excl'] === null, (int) ($row($lines['Q0'])['quantity'] ?? -1)],
        [\count($lineSpecs), '20.00000000', true, 0]);

    $pricingFragments = [
        $p . 'alfa_items_prices', $p . 'alfa_discount', $p . 'alfa_tax', $p . 'alfa_cart_rule',
        $p . 'alfa_coupon', $p . 'alfa_items_price_index',
    ];
    $nameFragments = array_merge($langTables['items'], $langTables['combos']);

    // ══ [A] THE OWNER'S EXAMPLE: x2 @ 10.00, quantity to 3, nothing said about price ══
    echo "[A] a quantity edit keeps the line's own terms (w10a-q6 1, 2, 3, 8)\n";

    $before = $state($lines['A']);
    $recorder = new LineEditRecorder();
    // Under a cold price context, so [A3]'s pricing half can fail (ORDERLINE fix pass, 2026-09-25).
    $saved = $coldPricing($orderId, static fn (): array => $drive('saveOrderItem', $lines['A'], $orderId, $popup($lines['A'], $orderId, $plainId, 3), $recorder));
    $after = $state($lines['A']);

    $check('[A1] quantity 2 -> 3 with Leave unchanged: x3 @ 10.00, whole line 30.00 — never today\'s catalogue',
        ['errors' => $saved['errors'], 'thrown' => $saved['thrown'], 'qty' => $after['quantity'], 'unit' => $after['unit_price_tax_incl'], 'total' => $after['total_price_tax_incl']],
        ['errors' => [], 'thrown' => '', 'qty' => '3.00000000', 'unit' => '10.00000000', 'total' => '30.00000000']);
    // RE-AUTHORED 2026-10-05 (unit F; owner ruling w24-frozen-money-tiny-line-vat
    // B: "Do not independently rescale stored net and gross amounts"): the gross
    // is rescaled and the net is its split at the line's stored 24%,
    // round(30.00 / 1.24) = 24.19. It was the net rescaled on its own,
    // round(16.13 x 3 / 2) = 24.20.
    $check('[A1b] …the net is the split of the rescaled gross at the line\'s stored rate: round(30.00 / 1.24) = 24.19, never the net rescaled on its own (24.20)',
        $after['total_price_tax_excl'], sprintf('%.8F', $splitAt(3000, 24000) / 100));
    $check('[A2] name, codes, weight, combination, tax and custom price are the line\'s own, unchanged (provenance)',
        array_intersect_key($after, array_flip(['name', 'sku', 'gtin', 'mpn', 'weight', 'id_combination', 'tax_rate', 'tax_name', 'custom_unit_price_tax_incl'])),
        array_intersect_key($before, array_flip(['name', 'sku', 'gtin', 'mpn', 'weight', 'id_combination', 'tax_rate', 'tax_name', 'custom_unit_price_tax_incl'])));
    $check('[A3] the save asked no price, discount, tax, cart-rule or coupon table anything, and refroze no name',
        $touches($recorder->seen, array_merge($pricingFragments, $nameFragments)), []);

    // ══ [B] THE MEASURED SHAPE: a variant line under a live discount, 3 -> 4 ══
    echo "[B] the measured 49.60 -> 141.36 defect is gone\n";

    $snapBefore = $snapshot($lines['B']);
    $beforeB = $state($lines['B']);
    $savedB = $drive('saveOrderItem', $lines['B'], $orderId, $popup($lines['B'], $orderId, $variantId, 4, [
        // The popup ALWAYS posts the seeded selection. Seeded = frozen.
        'sel' => [$fieldId => $valueIds['a']],
    ]));
    $afterB = $state($lines['B']);

    $check('[B1] the seeded selection is not a reconfigure: 3 -> 4 saves 4/3 of the stored 37.20 = 49.60, at the line\'s own 12.40',
        ['errors' => $savedB['errors'], 'total' => $afterB['total_price_tax_incl'], 'unit' => $afterB['unit_price_tax_incl'], 'qty' => $afterB['quantity']],
        ['errors' => [], 'total' => '49.60000000', 'unit' => '12.40000000', 'qty' => '4.00000000']);
    $check('[B2] …under its own frozen name and combination, never the catalogue\'s',
        [$afterB['name'], $afterB['id_combination'], $afterB['sku'], $afterB['discount_amount_tax_incl']],
        [$beforeB['name'], $beforeB['id_combination'], $beforeB['sku'], $beforeB['discount_amount_tax_incl']]);
    $check('[B3] …and its frozen configuration rows are untouched, id for id', $snapshot($lines['B']), $snapBefore);

    // ASKED ONLY NOW. The loader memoises per request, so a canonical figure
    // computed before [A] would have hidden a catalogue read from [A3].
    $plainToday = $canonical($plainId, 3);
    $smallToday = $canonical($variantId, 4, $comboIds['a']);

    $check('fixture: today\'s catalogue would have priced [A] and [B] DIFFERENTLY from their own terms — neither arm is vacuous',
        [
            'plain_x3' => $plainToday->getTotal()->getMinorUnits() !== 3000,
            'small_x4' => $smallToday->getTotal()->getMinorUnits() !== 4960,
            'small_discounted' => $smallToday->hasDiscount(),
        ],
        ['plain_x3' => true, 'small_x4' => true, 'small_discounted' => true]);

    // ══ [P] THE ARITHMETIC: whole-line authority, rounded once ══════════════
    echo "[P] rescaling rounds once, from the whole line (w10a-q6 4, 5, 6, 7)\n";

    $savedP = $drive('saveOrderItem', $lines['P'], $orderId, $popup($lines['P'], $orderId, $plainId, 2));
    $afterP = $state($lines['P']);

    $check('[P1] 100.00 at quantity 3 edited to 2 is 66.67 — never 33.33 x 2 = 66.66',
        ['errors' => $savedP['errors'], 'total' => $afterP['total_price_tax_incl'], 'net' => $afterP['total_price_tax_excl']],
        ['errors' => [], 'total' => '66.67000000', 'net' => sprintf('%.8F', $rescaled(8065, 2, 3) / 100)]);
    $check('[P1b] …and the per-unit display is derived from the rescaled whole line (66.67 / 2), not carried from 33.33',
        $afterP['unit_price_tax_incl'], '33.34000000');

    $savedD = $drive('saveOrderItem', $lines['D'], $orderId, $popup($lines['D'], $orderId, $plainId, 2));
    $afterD = $state($lines['D']);
    $old = ['base_total_tax_incl' => 12000, 'base_total_tax_excl' => 9677, 'reference_total_tax_incl' => 11000,
        'reference_total_tax_excl' => 8871, 'total_price_tax_incl' => 10000, 'total_price_tax_excl' => 8065];
    $want = [];

    // RE-AUTHORED 2026-10-05 (unit F; INDEX-v2 3.2 F-2.2): each gross (base,
    // reference, final) is round(old x 2 / 3) of its own whole-line gross, and
    // each net is the split of that gross at the line's stored 24%. Only the
    // base net moves: 64.51 (96.77 x 2 / 3) became 64.52 (80.00 / 1.24).
    foreach ($old as $column => $amount) {
        $want[$column] = str_ends_with($column, '_incl')
            ? $rescaled($amount, 2, 3)
            : $splitAt($rescaled($old[substr($column, 0, -4) . 'incl'], 2, 3), 24000);
    }

    $got = [];

    foreach (array_keys($old) as $column) {
        $got[$column] = $minor($afterD[$column]);
    }

    $check('[P2] base, reference and final: each gross is round(old x 2 / 3) of its own whole-line gross, and each net is the split of that gross at the line\'s stored rate (80.00 / 64.52, 73.33 / 59.14, 66.67 / 53.77)',
        ['errors' => $savedD['errors'], 'money' => $got], ['errors' => [], 'money' => $want]);
    // RE-AUTHORED 2026-09-25 (w17-custom-price-quantity-edit-parity Part 2): after
    // a quantity edit the stored saving is base - final, in each space
    // (MONEY-12), never its own rescale. RE-AUTHORED 2026-10-05 (unit F): the
    // two nets are the splits of the two grosses, so the net saving is
    // 64.52 - 53.77 = 10.75 (it was 64.51 - 53.77 = 10.74).
    $check('[P2b] the whole-line saving is base − final of the new amounts, in both spaces: 13.33 and 10.75 (w17 Part 2, MONEY-12)',
        [$minor($afterD['discount_amount_tax_incl']), $minor($afterD['discount_amount_tax_excl'])],
        [$want['base_total_tax_incl'] - $want['total_price_tax_incl'], $want['base_total_tax_excl'] - $want['total_price_tax_excl']]);
    // RE-WORDED 2026-10-05 (unit F): the tax is the rescaled gross less its
    // split at the stored rate; its value, 12.90, did not move.
    $check('[P2c] …the stated discount rate is the line\'s own, unchanged, and the tax is the rescaled gross less its split at the stored rate',
        [$afterD['discount_percent'], $minor($afterD['total_price_tax_incl']) - $minor($afterD['total_price_tax_excl'])],
        ['16.67000000', $want['total_price_tax_incl'] - $want['total_price_tax_excl']]);

    // ══ [Q7] THE PRICE COMMAND ═══════════════════════════════════════════════
    echo "[Q7] the popup's three-way price command (w10a-q7)\n";

    $layoutDir = JPATH_ADMINISTRATOR . '/components/com_alfa/layouts';
    $rendered = LayoutHelper::render('order.item_price_command', [
        'is_new' => false,
        'stored_custom_price' => '12.00',
        'step' => '0.01',
    ], $layoutDir);
    $checkedOf = static function (string $html, string $value): bool {
        return (bool) preg_match('/<input[^>]*value="' . $value . '"[^>]*\bchecked\b[^>]*>/', $html)
            || (bool) preg_match('/<input[^>]*\bchecked\b[^>]*value="' . $value . '"[^>]*>/', $html);
    };

    $check('[Q7.1] an existing line\'s popup opens with Leave unchanged selected, and only that',
        ['leave' => $checkedOf($rendered, 'leave'), 'set' => $checkedOf($rendered, 'set'), 'clear' => $checkedOf($rendered, 'clear'), 'named' => str_contains($rendered, 'name="custom_price_action"')],
        ['leave' => true, 'set' => false, 'clear' => false, 'named' => true]);

    $template = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/order/edit_order_item.php');
    $check('[Q7.1b] the popup renders that control', str_contains($template, "'order.item_price_command'"), true);

    // The popup itself, rendered from the shipped template on this run's own
    // lines with the model's own data — not a fixture of the markup.
    $renderPopup = static function (int $lineId, ?int $onOrder = null) use ($app, $factory, $orderId): string {
        $onOrder ??= $orderId;
        $model = $factory->createModel('Order', 'Administrator', ['ignore_request' => true]);
        $view = new class () {
            public $document;
            public $form;
            public $orderItem;
            public $order;
            public $configItem;
            public $newItemId = 0;
            public $soldReadOnly = false;

            public function escape($value): string
            {
                return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
            }

            public function getDocument()
            {
                return $this->document;
            }
        };

        $app->getInput()->set('id', $lineId);
        $app->getInput()->set('id_order', $onOrder);

        try {
            $view->document = $app->getDocument();
            // What the component dispatcher does before any com_alfa view renders.
            $view->document->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');
            $view->orderItem = $model->getOrderItemData($lineId);
            OrderHelper::attachOrderItemFields([$view->orderItem]);
            $view->order = $model->getItem($onOrder);
            $config = $model->getOrderItemConfig($lineId);
            $view->configItem = $config->item ?? null;
            // As HtmlView sets it; property_exists only so the fail-first baseline renders.
            $view->soldReadOnly = $config !== null && property_exists($config, 'soldReadOnly') ? $config->soldReadOnly : false;
            $view->form = $model->getOrderItemForm($view->orderItem);

            ob_start();

            try {
                (function (): void {
                    include JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/order/edit_order_item.php';
                })->call($view);
            } finally {
                $html = (string) ob_get_clean();
            }
        } catch (\Throwable $e) {
            $html = 'RENDER FAILED: ' . $e::class . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine();
        } finally {
            $app->getInput()->set('id', null);
            $app->getInput()->set('id_order', null);
        }

        return $html;
    };

    $popupHtml = $renderPopup($lines['S']);
    // RE-AUTHORED (lane A2): the manual discount input opens on the line's
    // STORED manual percentage (pass2::MONEY-12 target; dossier §3.4 "The
    // popup's manual input binds from manual_discount_percent"), 0.00 here —
    // no longer empty, which was lane A's delta contract D3.
    $check('[Q7.1c] the real popup of a custom-priced line opens on Leave, the amount input disabled (not posted), the manual discount on its stored 0.00, the preview slots present — and its behaviour is the registered media script, not inline JS',
        [
            'rendered' => !str_starts_with($popupHtml, 'RENDER FAILED'),
            'leave' => $checkedOf($popupHtml, 'leave'),
            'set' => $checkedOf($popupHtml, 'set'),
            'amount_disabled' => (bool) preg_match('/<input[^>]*name="custom_unit_price_tax_incl"[^>]*\bdisabled\b/', $popupHtml),
            'amount_shows_stored' => (bool) preg_match('/<input[^>]*name="custom_unit_price_tax_incl"[^>]*value="12"/', $popupHtml),
            'discount_shows_stored' => (bool) preg_match('/<input[^>]*name="manual_discount_percent"[^>]*value="0\.00"/', $popupHtml),
            'preview' => str_contains($popupHtml, 'data-order-item-preview-field="total_price_tax_incl"'),
            'no_inline_script' => !str_contains($template, '<script'),
            'script' => (static function () use ($app): bool {
                try {
                    return $app->getDocument()->getWebAssetManager()->isAssetActive('script', 'com_alfa.admin.order-item');
                } catch (\Throwable $e) {
                    return false;
                }
            })(),
        ],
        [
            'rendered' => true, 'leave' => true, 'set' => false, 'amount_disabled' => true, 'amount_shows_stored' => true,
            'discount_shows_stored' => true, 'preview' => true, 'no_inline_script' => true, 'script' => true,
        ]);

    if (str_starts_with($popupHtml, 'RENDER FAILED')) {
        echo '    ', $popupHtml, "\n";
    }

    $beforeS = $state($lines['S']);
    $recorderS = new LineEditRecorder();
    $savedS = $drive('saveOrderItem', $lines['S'], $orderId, $popup($lines['S'], $orderId, $plainId, 3, [
        // The popup DISPLAYS the stored custom price; displaying is not Set.
        'custom_unit_price_tax_incl' => '12.00',
    ]), $recorderS);
    $afterS = $state($lines['S']);
    $customWrites = array_values(array_filter(
        $writes($recorderS->seen),
        static fn (string $sql): bool => str_contains($sql, 'custom_unit_price_tax_incl'),
    ));

    $check('[Q7.2] Leave writes no custom-price mutation: no statement names the column, and the stored 12.00 stands',
        ['errors' => $savedS['errors'], 'writes' => $customWrites, 'custom' => $afterS['custom_unit_price_tax_incl'], 'total' => $afterS['total_price_tax_incl']],
        ['errors' => [], 'writes' => [], 'custom' => $beforeS['custom_unit_price_tax_incl'], 'total' => '36.00000000']);

    $savedZ0 = $drive('saveOrderItem', $lines['Z0'], $orderId, $popup($lines['Z0'], $orderId, $plainId, 2, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '0',
    ]));
    $afterZ0 = $state($lines['Z0']);

    $check('[Q7.3] Set 0 stores an explicit ZERO price — not NULL — and the line charges nothing',
        ['errors' => $savedZ0['errors'], 'custom' => $afterZ0['custom_unit_price_tax_incl'], 'total' => $afterZ0['total_price_tax_incl']],
        ['errors' => [], 'custom' => '0.00000000', 'total' => '0.00000000']);

    $savedS9 = $drive('saveOrderItem', $lines['S9'], $orderId, $popup($lines['S9'], $orderId, $plainId, 3, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '9.00',
    ]));
    $afterS9 = $state($lines['S9']);

    $check('[Q7.4] Set 9.00 stores that override and prices the POSTED quantity at it: 3 x 9.00',
        ['errors' => $savedS9['errors'], 'custom' => $afterS9['custom_unit_price_tax_incl'], 'total' => $afterS9['total_price_tax_incl'], 'qty' => $afterS9['quantity']],
        ['errors' => [], 'custom' => '9.00000000', 'total' => '27.00000000', 'qty' => '3.00000000']);

    $beforeC = $state($lines['C']);
    $savedC = $drive('saveOrderItem', $lines['C'], $orderId, $popup($lines['C'], $orderId, $plainId, 3, [
        'custom_price_action' => 'clear',
    ]));
    $afterC = $state($lines['C']);

    $check('[Q7.5] Clear removes the override and reprices at today\'s canonical price for the posted quantity (w10a-q6 9)',
        ['errors' => $savedC['errors'], 'custom' => $afterC['custom_unit_price_tax_incl'], 'total' => $minor($afterC['total_price_tax_incl']), 'unit' => $minor($afterC['unit_price_tax_incl'])],
        ['errors' => [], 'custom' => null, 'total' => $plainToday->getTotal()->getMinorUnits(), 'unit' => $plainToday->getPrice()->getMinorUnits()]);
    $check('[Q7.5b] …and Clear renames nothing: the line keeps its own name and codes',
        [$afterC['name'], $afterC['sku'], $afterC['gtin'], $afterC['mpn']],
        [$beforeC['name'], $beforeC['sku'], $beforeC['gtin'], $beforeC['mpn']]);

    $beforeE = $state($lines['E']);
    $savedEmpty = $drive('saveOrderItem', $lines['E'], $orderId, $popup($lines['E'], $orderId, $plainId, 2, [
        'custom_unit_price_tax_incl' => '',
    ]));
    $check('[Q7.6] an empty amount under Leave is Leave: nothing changes', [$savedEmpty['errors'], $state($lines['E'])], [[], $beforeE]);

    $savedEmptySet = $drive('saveOrderItem', $lines['E'], $orderId, $popup($lines['E'], $orderId, $plainId, 3, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '',
    ]));
    $check('[Q7.6b] an empty amount under Set is REFUSED — never read as Clear — and nothing is written',
        [\count($savedEmptySet['errors']) > 0, $state($lines['E'])], [true, $beforeE]);

    // Opening and saving: the popup posts back everything it displayed.
    $beforeOpen = $state($lines['D']);
    $logBefore = (int) $other->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId}")->loadResult();
    $recorderOpen = new LineEditRecorder();
    $savedOpen = $drive('saveOrderItem', $lines['D'], $orderId, $popup($lines['D'], $orderId, $plainId, 2, [
        'jform' => [
            'id' => $lines['D'], 'id_order' => $orderId, 'id_item' => $plainId, 'quantity' => 2,
            'unit_price_tax_incl' => $beforeOpen['unit_price_tax_incl'], 'total_price_tax_incl' => $beforeOpen['total_price_tax_incl'],
            'discount_percent' => $beforeOpen['discount_percent'],
        ],
    ]), $recorderOpen);
    $lineWrites = array_values(array_filter(
        $writes($recorderOpen->seen),
        static fn (string $sql): bool => str_contains($sql, $p . 'alfa_order_items') || str_contains($sql, $p . 'alfa_order_item_fields'),
    ));

    $check('[Q7.7] opening and saving without a price action preserves the line EXACTLY — no line write at all',
        ['errors' => $savedOpen['errors'], 'row' => $state($lines['D']), 'writes' => $lineWrites],
        ['errors' => [], 'row' => $beforeOpen, 'writes' => []]);
    $check('[Q7.7b] …and a save that changed nothing records no edit',
        (int) $other->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId}")->loadResult(), $logBefore);

    // Admin and REST, the same operation on twin lines.
    $parityBefore = ['X1' => $state($lines['X1']), 'Y1' => $state($lines['Y1']), 'Z1' => $state($lines['Z1'])];
    $parity = [];
    $parity['leave'] = [
        $drive('saveOrderItem', $lines['X1'], $orderId, $popup($lines['X1'], $orderId, $plainId, 4))['errors'],
        $rest('updateLine', $orderId, $lines['X2'], ['quantity' => 4]),
    ];
    $parity['set'] = [
        $drive('saveOrderItem', $lines['Y1'], $orderId, $popup($lines['Y1'], $orderId, $plainId, 3, ['custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '9.50']))['errors'],
        $rest('updateLine', $orderId, $lines['Y2'], ['quantity' => 3, 'custom_unit_price_tax_incl' => 9.5]),
    ];
    $parity['clear'] = [
        $drive('saveOrderItem', $lines['Z1'], $orderId, $popup($lines['Z1'], $orderId, $plainId, 3, ['custom_price_action' => 'clear']))['errors'],
        $rest('updateLine', $orderId, $lines['Z2'], ['quantity' => 3, 'custom_unit_price_tax_incl' => null]),
    ];

    $noThrow = ['class' => '', 'code' => 0, 'message' => ''];
    $check('[Q7.8] admin Leave / Set / Clear and REST omitted / number / null all succeeded',
        $parity, ['leave' => [[], $noThrow], 'set' => [[], $noThrow], 'clear' => [[], $noThrow]]);
    // Identical AND moved: two doors that both ignored the operation would
    // also store identical rows, so each admin row must differ from its own
    // state before the operation.
    $check('[Q7.8b] …and stored IDENTICAL rows, column for column — rows the operation actually changed',
        [
            'leave' => $state($lines['X1']) === $state($lines['X2']) && $state($lines['X1']) !== $parityBefore['X1'],
            'set'   => $state($lines['Y1']) === $state($lines['Y2']) && $state($lines['Y1']) !== $parityBefore['Y1'],
            'clear' => $state($lines['Z1']) === $state($lines['Z2']) && $state($lines['Z1']) !== $parityBefore['Z1'],
        ],
        ['leave' => true, 'set' => true, 'clear' => true]);
    $check('[Q7.8c] …the REST quantity edit rescaled too (37.20 x 4/3 = 49.60) and the REST null really cleared',
        [$state($lines['X2'])['total_price_tax_incl'], $state($lines['Z2'])['custom_unit_price_tax_incl'], $state($lines['Y2'])['custom_unit_price_tax_incl']],
        ['49.60000000', null, '9.50000000']);

    // RE-AUTHORED (lane CT). new::rest-patch-zero-unit-price: "No separate
    // boolean flag if nullability already says it." The custom price now also
    // stores its whole-line net and gross (new::custom-price-with-manual-
    // discount, Persistence), which are money beside the unit instruction, not
    // a state: every column naming "custom" must be one of those three and
    // nullable decimal money, so a flag of any type or name still fails here.
    $customColumns = [];

    foreach ($other->setQuery("SHOW COLUMNS FROM `{$p}alfa_order_items`")->loadAssocList() ?: [] as $column) {
        if (str_contains((string) $column['Field'], 'custom')) {
            $customColumns[(string) $column['Field']] = [(string) $column['Type'], (string) $column['Null']];
        }
    }

    $check('[Q7.9] no custom-price flag column exists beside the nullable money columns: the unit instruction and its whole-line pair are the only columns naming "custom", all nullable decimal money',
        $customColumns,
        [
            'custom_unit_price_tax_incl' => ['decimal(24,8)', 'YES'],
            'custom_total_tax_excl' => ['decimal(24,8)', 'YES'],
            'custom_total_tax_incl' => ['decimal(24,8)', 'YES'],
        ]);

    $controllerCode = SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Controller/OrderController.php');
    $modelCode = SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Model/OrderModel.php');
    $check('[Q7.10] the old custom-price checkbox and every path that interpreted it are gone',
        [
            'tmpl_checkbox' => str_contains($template, 'name="custom_price"') || str_contains($template, 'order-item-custom-price'),
            'controller' => (bool) preg_match("/['\"]custom_price['\"]/", $controllerCode),
            'model' => (bool) preg_match("/['\"]custom_price['\"]/", $modelCode),
        ],
        ['tmpl_checkbox' => false, 'controller' => false, 'model' => false]);

    // ══ [W] w10a-q2 AT BOTH DOORS ════════════════════════════════════════════
    echo "[W] a negative or malformed custom price is refused at both doors, writing nothing (w10a-q2)\n";

    $beforeW = $state($lines['W']);
    $refusals = [];

    foreach (['negative' => -1, 'text' => 'abc', 'boolean' => true, 'empty' => ''] as $case => $value) {
        $answer = $rest('updateLine', $orderId, $lines['W'], ['quantity' => 3, 'custom_unit_price_tax_incl' => $value]);
        $refusals[$case] = [$answer['code'], str_contains($answer['message'], 'custom_unit_price_tax_incl')];
    }

    $overload = $rest('updateLine', $orderId, $lines['W'], ['quantity' => 3, 'unit_price_tax_incl' => 5]);
    $adminNegative = $drive('saveOrderItem', $lines['W'], $orderId, $popup($lines['W'], $orderId, $plainId, 3, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '-1',
    ]));

    $check('[W1] REST refuses a negative, a text, a boolean and an empty amount with a 400 naming the field',
        $refusals,
        ['negative' => [400, true], 'text' => [400, true], 'boolean' => [400, true], 'empty' => [400, true]]);
    $check('[W2] REST refuses writing the derived unit_price_tax_incl instead of the custom price', $overload['code'], 400);
    $check('[W3] the popup refuses a negative Set as well', \count($adminNegative['errors']) > 0, true);
    $check('[W4] …and nothing was written by any refused request', $state($lines['W']), $beforeW);

    // ══ [C] PREVIEW == SAVE ══════════════════════════════════════════════════
    echo "[C] the popup's preview is the save's own dry-run (D8)\n";

    $previewPost = $popup($lines['B'], $orderId, $variantId, 5, ['sel' => [$fieldId => $valueIds['a']]]);
    $beforePreview = $state($lines['B']);
    $recorderPreview = new LineEditRecorder();
    $preview = $drive('previewOrderItem', $lines['B'], $orderId, $previewPost, $recorderPreview);
    $check('[C4] the dry-run ANSWERED (a planned write, not an error) and wrote nothing',
        [$preview['emitted']['success'] ?? null, ($preview['emitted']['columns'] ?? []) !== [], $writes($recorderPreview->seen), $state($lines['B'])],
        [true, true, [], $beforePreview]);

    $previewColumns = (array) ($preview['emitted']['columns'] ?? []);
    $savedAfterPreview = $drive('saveOrderItem', $lines['B'], $orderId, $previewPost);
    $committed = $row($lines['B']);
    $mismatch = [];

    foreach ($previewColumns as $column => $value) {
        if ($normal($value) !== $normal(\array_key_exists($column, $committed) ? $committed[$column] : '(missing)')) {
            $mismatch[$column] = ['preview' => $normal($value), 'saved' => $normal(\array_key_exists($column, $committed) ? $committed[$column] : '(missing)')];
        }
    }

    $check('[C1] Leave 4 -> 5 on the variant line: the dry-run answered, and every column it named is what the save committed',
        ['thrown' => $preview['thrown'], 'success' => $preview['emitted']['success'] ?? null, 'columns' => $previewColumns !== [], 'saved' => $savedAfterPreview['errors'], 'mismatch' => $mismatch],
        ['thrown' => '', 'success' => true, 'columns' => true, 'saved' => [], 'mismatch' => []]);
    $check('[C1b] …and it named the money the save writes: 37.20 x 5 / 3 = 62.00',
        $normal($previewColumns['total_price_tax_incl'] ?? null), '62.00000000');

    // Clear and Set, on twin-shaped lines, preview then save.
    $pairs = [];

    foreach ([
        'clear' => [$lines['N2'], ['custom_price_action' => 'clear']],
        'set'   => [$lines['E'], ['custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '7.25']],
    ] as $case => [$lineId, $extra]) {
        $post = $popup($lineId, $orderId, $plainId, 3, $extra);
        $answer = $drive('previewOrderItem', $lineId, $orderId, $post);
        $cols = (array) ($answer['emitted']['columns'] ?? []);
        $savedCase = $drive('saveOrderItem', $lineId, $orderId, $post);
        $after = $row($lineId);
        $diff = [];

        foreach ($cols as $column => $value) {
            if ($normal($value) !== $normal(\array_key_exists($column, $after) ? $after[$column] : '(missing)')) {
                $diff[$column] = [$normal($value), $normal(\array_key_exists($column, $after) ? $after[$column] : '(missing)')];
            }
        }

        $pairs[$case] = ['answered' => $cols !== [], 'saved' => $savedCase['errors'], 'diff' => $diff];
    }

    $check('[C2] Clear: preview and save agree column for column (on a pre-Item-3 line, which Clear may price)',
        $pairs['clear'], ['answered' => true, 'saved' => [], 'diff' => []]);
    $check('[C3] Set: preview and save agree column for column', $pairs['set'], ['answered' => true, 'saved' => [], 'diff' => []]);

    // ══ [G] A NEW LINE, PREVIEWED AND SAVED ══════════════════════════════════
    echo "[G] a new line: today's pipeline, its resolved combination, preview == save (D7)\n";

    $newPost = [
        'jform' => ['id' => 0, 'id_order' => $orderId, 'id_item' => $variantId, 'quantity' => 2],
        'custom_price_action' => 'leave', 'custom_unit_price_tax_incl' => '', 'manual_discount_percent' => '',
        'sel' => [$fieldId => $valueIds['a']],
    ];
    $idsBefore = array_map('intval', $other->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadColumn() ?: []);
    $newPreview = $drive('previewOrderItem', 0, $orderId, $newPost);
    $newSaved = $drive('saveOrderItem', 0, $orderId, $newPost);
    $idsAfter = array_map('intval', $other->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadColumn() ?: []);
    $newIds = array_values(array_diff($idsAfter, $idsBefore));
    $newRow = $newIds !== [] ? $row($newIds[0]) : [];
    $smallX2 = $canonical($variantId, 2, $comboIds['a']);
    $newCols = (array) ($newPreview['emitted']['columns'] ?? []);
    $newDiff = [];

    foreach ($newCols as $column => $value) {
        if ($normal($value) !== $normal(\array_key_exists($column, $newRow) ? $newRow[$column] : '(missing)')) {
            $newDiff[$column] = [$normal($value), $normal(\array_key_exists($column, $newRow) ? $newRow[$column] : '(missing)')];
        }
    }

    $check('[G1] the new variant line carries its RESOLVED combination and today\'s DISCOUNTED price — no undiscounted quote recorded as an override',
        [
            'saved' => $newSaved['errors'], 'one_new' => \count($newIds),
            'combination' => (int) ($newRow['id_combination'] ?? 0),
            'total' => $minor($newRow['total_price_tax_incl'] ?? 0),
            'custom' => \array_key_exists('custom_unit_price_tax_incl', $newRow) ? $newRow['custom_unit_price_tax_incl'] : 'x',
        ],
        [
            'saved' => [], 'one_new' => 1, 'combination' => $comboIds['a'],
            'total' => $smallX2->getTotal()->getMinorUnits(), 'custom' => null,
        ]);
    $check('[G2] …and its preview named exactly what the save wrote', ['answered' => $newCols !== [], 'diff' => $newDiff], ['answered' => true, 'diff' => []]);
    $check('[G2b] …and the new line froze its configuration in the same save',
        array_map('intval', array_column($newIds !== [] ? $snapshot($newIds[0]) : [], 'id_item_field_value')), [$valueIds['a']]);
    // REST addLine is the same writer with the same pricing: its row matches
    // the popup's new line column for column.
    $restIdsBefore = array_map('intval', $other->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadColumn() ?: []);
    $restAdded = $rest('addLine', $orderId, 0, ['id_item' => $variantId, 'id_combination' => $comboIds['a'], 'quantity' => 2]);
    $restNew = array_values(array_diff(
        array_map('intval', $other->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadColumn() ?: []),
        $restIdsBefore,
    ));

    $check('[G3] REST addLine prices a new line exactly as the popup does: identical row, column for column',
        ['thrown' => $restAdded, 'one_new' => \count($restNew), 'same' => $restNew !== [] && $newIds !== [] && $state($restNew[0]) === $state($newIds[0])],
        ['thrown' => $noThrow, 'one_new' => 1, 'same' => true]);

    $guessCount = (int) $other->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadResult();
    $noCombination = $rest('addLine', $orderId, 0, ['id_item' => $variantId, 'quantity' => 1]);
    $overloadAdd = $rest('addLine', $orderId, 0, ['id_item' => $plainId, 'quantity' => 1, 'unit_price_tax_incl' => 1]);

    $check('[G4] REST addLine refuses a variant product without its combination (never guessed) and the derived unit price as an input, writing nothing',
        [$noCombination['code'], $overloadAdd['code'], (int) $other->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadResult()],
        [409, 400, $guessCount]);

    // ══ [F] THE SAME PRODUCT AGAIN IS A NEW LINE ═════════════════════════════
    echo "[F] adding a product the order already has creates a second line (D7)\n";

    $aBefore = $state($lines['A']);
    $plainCount = static fn (): int => (int) $other->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id_order = {$orderId} AND id_item = {$plainId}",
    )->loadResult();
    $countBefore = $plainCount();
    $addPost = [
        'jform' => ['id' => 0, 'id_order' => $orderId, 'id_item' => $plainId, 'quantity' => 1],
        'custom_price_action' => 'leave', 'custom_unit_price_tax_incl' => '', 'manual_discount_percent' => '',
    ];
    $addedAgain = $drive('saveOrderItem', 0, $orderId, $addPost);
    $plainX1 = $canonical($plainId, 1);
    $newest = (array) ($other->setQuery(
        "SELECT * FROM `{$p}alfa_order_items` WHERE id_order = {$orderId} AND id_item = {$plainId} ORDER BY id DESC",
        0,
        1,
    )->loadAssoc() ?: []);

    $check('[F1] a second line of the same product, at today\'s price, beside the first — never merged into it',
        ['saved' => $addedAgain['errors'], 'count' => $plainCount() - $countBefore, 'total' => $minor($newest['total_price_tax_incl'] ?? 0), 'first' => $state($lines['A'])],
        ['saved' => [], 'count' => 1, 'total' => $plainX1->getTotal()->getMinorUnits(), 'first' => $aBefore]);

    // ══ [E] CONFIGURATION ════════════════════════════════════════════════════
    echo "[E] only a CHANGED selection reconfigures, and it needs a pricing command (D5)\n";

    $beforeB2 = $state($lines['B2']);
    $snapB2 = $snapshot($lines['B2']);
    $leaveChanged = $drive('saveOrderItem', $lines['B2'], $orderId, $popup($lines['B2'], $orderId, $variantId, 3, [
        'sel' => [$fieldId => $valueIds['b']],
    ]));

    $check('[E1] a changed selection under Leave unchanged is refused, and nothing moved',
        ['refused' => \count($leaveChanged['errors']) > 0, 'row' => $state($lines['B2']), 'snapshot' => $snapshot($lines['B2'])],
        ['refused' => true, 'row' => $beforeB2, 'snapshot' => $snapB2]);

    // ══ [I] ONE TRANSACTION ══════════════════════════════════════════════════
    echo "[I] a failure anywhere in the save leaves no configuration change behind (D9)\n";

    $reconfigure = $popup($lines['B2'], $orderId, $variantId, 4, [
        'custom_price_action' => 'clear',
        'sel' => [$fieldId => $valueIds['b']],
    ]);

    // The snapshot's own INSERT — AFTER the line UPDATE and the old rows'
    // DELETE have run. Only a transaction can take those two back: without one,
    // the line would keep its new quantity and lose its configuration.
    $failLine = new LineEditFailAt([$p . 'alfa_order_item_fields'], 'INSERT');
    $failedLine = $drive('saveOrderItem', $lines['B2'], $orderId, $reconfigure, $failLine);

    $check('[I1] the configuration write fails after the line write: the line write and the old rows\' removal roll back with it',
        ['fired' => $failLine->fired, 'refused' => \count($failedLine['errors']) > 0, 'row' => $state($lines['B2']), 'snapshot' => $snapshot($lines['B2'])],
        ['fired' => true, 'refused' => true, 'row' => $beforeB2, 'snapshot' => $snapB2]);

    // The last write of the save — its history row, after the snapshot moved.
    $failLog = new LineEditFailAt([$p . 'alfa_order_activity_log'], 'INSERT');
    $failedLog = $drive('saveOrderItem', $lines['B2'], $orderId, $reconfigure, $failLog);

    $check('[I2] the history write fails: the snapshot replace and the line write roll back with it',
        ['fired' => $failLog->fired, 'refused' => \count($failedLog['errors']) > 0, 'row' => $state($lines['B2']), 'snapshot' => $snapshot($lines['B2'])],
        ['fired' => true, 'refused' => true, 'row' => $beforeB2, 'snapshot' => $snapB2]);

    $clearChanged = $drive('saveOrderItem', $lines['B2'], $orderId, $reconfigure);
    $afterB2 = $state($lines['B2']);
    $largeX4 = $canonical($variantId, 4, $comboIds['b']);
    $nowSnap = $snapshot($lines['B2']);

    $check('[E2] the same change under Clear takes the new combination\'s identity and today\'s price for it',
        [
            'saved' => $clearChanged['errors'],
            'combination' => (int) $afterB2['id_combination'],
            'total' => $minor($afterB2['total_price_tax_incl']),
            'sku' => $afterB2['sku'],
            'named' => str_contains((string) $afterB2['name'], 'Catalogue VAR Large ' . $tag),
            'snapshot' => array_map('intval', array_column($nowSnap, 'id_item_field_value')),
        ],
        [
            'saved' => [], 'combination' => $comboIds['b'], 'total' => $largeX4->getTotal()->getMinorUnits(),
            'sku' => $tag . '-VAR-B', 'named' => true, 'snapshot' => [$valueIds['b']],
        ]);

    // ══ [D] CLEAR ON THE LINE'S OWN CONFIGURATION ════════════════════════════
    echo "[D] Clear reprices the line's OWN configuration, never a bare item (D4)\n";

    $beforeB3 = $state($lines['B3']);
    $snapB3 = $snapshot($lines['B3']);
    $clearOwn = $drive('saveOrderItem', $lines['B3'], $orderId, $popup($lines['B3'], $orderId, $variantId, 2, [
        'custom_price_action' => 'clear',
        'sel' => [$fieldId => $valueIds['a']],
    ]));
    $afterB3 = $state($lines['B3']);
    $smallX2Today = $canonical($variantId, 2, $comboIds['a']);

    $check('[D4] Clear with the seeded selection prices the line\'s own combination at the posted quantity, and keeps its name, codes and configuration',
        [
            'saved' => $clearOwn['errors'],
            'total' => $minor($afterB3['total_price_tax_incl']),
            'identity' => [$afterB3['name'], $afterB3['sku'], $afterB3['id_combination']],
            'snapshot' => $snapshot($lines['B3']),
        ],
        [
            'saved' => [],
            'total' => $smallX2Today->getTotal()->getMinorUnits(),
            'identity' => [$beforeB3['name'], $beforeB3['sku'], $beforeB3['id_combination']],
            'snapshot' => $snapB3,
        ]);

    $beforeB4 = $state($lines['B4']);
    $unresolved = $drive('saveOrderItem', $lines['B4'], $orderId, $popup($lines['B4'], $orderId, $variantId, 3, [
        'custom_price_action' => 'clear',
    ]));

    $check('[D5b] a frozen configuration that no longer resolves to the line\'s own combination is refused, never priced as something else',
        ['refused' => \count($unresolved['errors']) > 0, 'row' => $state($lines['B4'])], ['refused' => true, 'row' => $beforeB4]);
    // A-R4, RE-AUTHORED 2026-09-25 (w15-sold-configuration-changed-or-gone B): the
    // way out that now exists is Set on the line's own stored terms.
    $check('[D5c] …and the refusal names the way out: Set, on the line\'s own terms',
        str_contains(implode(' ', $unresolved['errors']), 'Choose Set to give it a custom price on its own terms'), true);

    // ══ [R] THE REFUSALS ═════════════════════════════════════════════════════
    echo "[R] Leave unchanged is refused where there is nothing to rescale — never guessed (D2)\n";

    $beforeN = $state($lines['N']);
    $legacy = $drive('saveOrderItem', $lines['N'], $orderId, $popup($lines['N'], $orderId, $plainId, 3));
    $check('[R1] a line with no whole-line authority cannot be rescaled: refused by name, nothing written',
        ['refused' => str_contains(implode(' ', $legacy['errors']), 'no authoritative line totals'), 'row' => $state($lines['N'])],
        ['refused' => true, 'row' => $beforeN]);

    $beforeQ0 = $state($lines['Q0']);
    $zero = $drive('saveOrderItem', $lines['Q0'], $orderId, $popup($lines['Q0'], $orderId, $plainId, 2));
    $check('[R2] a line at quantity 0 has no ratio to rescale by: refused by name, nothing written',
        ['refused' => str_contains(implode(' ', $zero['errors']), 'quantity of 0'), 'row' => $state($lines['Q0'])],
        ['refused' => true, 'row' => $beforeQ0]);

    $beforeA = $state($lines['A']);
    $crossOrder = $drive('saveOrderItem', $lines['A'], $orderId, $popup($lines['A'], 999999999, $plainId, 5));
    $check('[R3] a line posted under another order is refused, never edited across orders (it used to be)',
        ['refused' => \count($crossOrder['errors']) > 0, 'row' => $state($lines['A'])], ['refused' => true, 'row' => $beforeA]);

    // ══ [M] THE MANUAL DISCOUNT ══════════════════════════════════════════════
    echo "[M] a manual discount the operator CHANGED is an instruction; an untouched one is nothing (D3)\n";

    $beforeM = $state($lines['M']);
    $manual = $drive('saveOrderItem', $lines['M'], $orderId, $popup($lines['M'], $orderId, $plainId, 2, [
        'manual_discount_percent' => '10',
    ]));
    $afterM = $state($lines['M']);

    $check('[M1] a CHANGED 10% comes off the kept whole line in both spaces: 50.00 -> 45.00, 40.32 -> 36.29; the base stands',
        ['errors' => $manual['errors'], 'total' => $afterM['total_price_tax_incl'], 'net' => $afterM['total_price_tax_excl'],
            'base' => $afterM['base_total_tax_incl'], 'saving' => $afterM['discount_amount_tax_incl'], 'name' => $afterM['name']],
        ['errors' => [], 'total' => '45.00000000', 'net' => '36.29000000',
            'base' => $beforeM['base_total_tax_incl'], 'saving' => '5.00000000', 'name' => $beforeM['name']]);

    $beforeMS = $state($lines['MS']);
    $onCustom = $drive('saveOrderItem', $lines['MS'], $orderId, $popup($lines['MS'], $orderId, $plainId, 2, [
        'manual_discount_percent' => '10',
    ]));
    // RE-AUTHORED (lane A2): the per-line scope now exists (w10a-q4 A), so the
    // lane A refusal that stood in for it is gone. With the tick at its
    // default, off, the manual discount is stored as intent and does not
    // reduce the negotiated line (w10a-q4 verification 1; custom-price D).
    $afterMS = $state($lines['MS']);
    $check('[M2] a manual discount on a custom-priced line, with the tick at its default (off), is kept as intent and does not reduce the negotiated 24.00 (w10a-q4 1)',
        ['errors' => $onCustom['errors'], 'total' => $afterMS['total_price_tax_incl'], 'net' => $afterMS['total_price_tax_excl'],
            'manual' => $afterMS['manual_discount_percent'], 'scope' => $afterMS['manual_discount_scope']],
        ['errors' => [], 'total' => $beforeMS['total_price_tax_incl'], 'net' => $beforeMS['total_price_tax_excl'],
            'manual' => '10.00000000', 'scope' => 'exclude_custom_price']);

    // M now carries a STORED 10% saving (M1). The old popup bound that stored
    // percent into jform[discount_percent] and the old writer re-applied it;
    // the post below carries it exactly so, beside an EMPTY instruction field.
    $beforeM3 = $state($lines['M']);
    $untouched = $drive('saveOrderItem', $lines['M'], $orderId, $popup($lines['M'], $orderId, $plainId, 2, [
        'jform' => [
            'id' => $lines['M'], 'id_order' => $orderId, 'id_item' => $plainId, 'quantity' => 2,
            'discount_percent' => $beforeM3['discount_percent'],
        ],
    ]));
    $check('[M3] a line with a stored 10% saving, posted back with that stored percent and an untouched (empty) instruction: nothing is re-applied, nothing written',
        [$untouched['errors'], $beforeM3['discount_percent'], $state($lines['M'])], [[], '10.00000000', $beforeM3]);

    // LA-R5. The unit columns follow the whole line on EVERY path: a manual
    // discount leaves unit = whole-line / quantity, so a later quantity-only
    // edit shows the same unit price (the owner's "x 3 @ 10.00").
    $savedM4 = $drive('saveOrderItem', $lines['M'], $orderId, $popup($lines['M'], $orderId, $plainId, 3));
    $afterM4 = $state($lines['M']);
    $check('[M4] after a manual discount the unit is the discounted whole line / quantity (45.00 / 2 = 22.50), and a Leave 2 -> 3 keeps it: 3 x 22.50 = 67.50',
        ['m1_unit' => $beforeM3['unit_price_tax_incl'], 'errors' => $savedM4['errors'], 'unit' => $afterM4['unit_price_tax_incl'], 'total' => $afterM4['total_price_tax_incl']],
        ['m1_unit' => '22.50000000', 'errors' => [], 'unit' => '22.50000000', 'total' => '67.50000000']);

    // ══ [H] STOCK ════════════════════════════════════════════════════════════
    echo "[H] a quantity change still converges the line's stock claim exactly as before\n";

    InventoryBridge::syncOrderLines($orderId);
    $held = static fn (int $lineId): float => (float) $other->setQuery(
        "SELECT COALESCE(SUM(quantity - fulfilled_quantity - released_quantity), 0) FROM `{$p}alfa_inventory_reservations`
          WHERE source_type = 'order' AND source_id = {$orderId} AND source_line_id = {$lineId} AND state = 'active'",
    )->loadResult();
    $heldBefore = $held($lines['H']);
    $recorderH = new LineEditRecorder();
    $savedH = $drive('saveOrderItem', $lines['H'], $orderId, $popup($lines['H'], $orderId, $managedId, 3), $recorderH);
    $lockSeen = array_values(array_filter(
        $recorderH->seen,
        static fn (string $sql): bool => str_contains($sql, $p . 'alfa_orders') && str_contains(strtoupper($sql), 'FOR UPDATE'),
    ));
    $recorderSame = new LineEditRecorder();
    $sameH = $drive('saveOrderItem', $lines['H'], $orderId, $popup($lines['H'], $orderId, $managedId, 3), $recorderSame);
    $lockSame = array_values(array_filter(
        $recorderSame->seen,
        static fn (string $sql): bool => str_contains($sql, $p . 'alfa_orders') && str_contains(strtoupper($sql), 'FOR UPDATE'),
    ));

    $check('[H1] 2 -> 3 on a managed line: the reconciler ran and the hold converged to 3',
        ['errors' => $savedH['errors'], 'before' => $heldBefore, 'after' => $held($lines['H']), 'locked' => $lockSeen !== []],
        ['errors' => [], 'before' => 2.0, 'after' => 3.0, 'locked' => true]);
    $check('[H2] …and a save that keeps the quantity runs no reconcile at all',
        ['errors' => $sameH['errors'], 'locked' => $lockSame, 'after' => $held($lines['H'])], ['errors' => [], 'locked' => [], 'after' => 3.0]);

    // 2026-10-06 (owner ruling): the hold is drawn from this run's own stock, at
    // its own location, never from a location of the shop's.
    $holdLocations = array_map('intval', $other->setQuery(
        "SELECT DISTINCT location_id FROM `{$p}alfa_inventory_reservations`
          WHERE source_type = 'order' AND source_id = {$orderId} AND source_line_id = {$lines['H']} AND state = 'active'",
    )->loadColumn() ?: []);
    $check("[H3] the hold is on this run's own location, never on one of the shop's", $holdLocations, $created['locations']);

    // ══ [L] THE ACTIVITY LOG NAMES THE LINE ══════════════════════════════════
    $lastEdit = (array) ($other->setQuery(
        "SELECT * FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND entity_id = " . $lines['B']
        . " AND event = 'item.edited' ORDER BY id DESC",
        0,
        1,
    )->loadAssoc() ?: []);
    $check('[L1] the edit is logged under the line\'s own frozen name, not the catalogue product\'s (D11)',
        [
            'own' => str_contains(json_encode($lastEdit, JSON_UNESCAPED_UNICODE) ?: '', 'E2E line B ' . $run),
            'catalogue' => str_contains(json_encode($lastEdit, JSON_UNESCAPED_UNICODE) ?: '', 'Catalogue VAR ' . $tag),
        ],
        ['own' => true, 'catalogue' => false]);

    // ══ [X] AFTER ISSUANCE ═══════════════════════════════════════════════════
    echo "[X] a quantity edit after issuance is permitted, the document stands, the drift shows (w10a-q6 10)\n";

    if (!DocumentHelper::isIssuerEnabled()) {
        $skipped('[X1]-[X3]', 'documents_issuer is not com_alfa on this site');
    } else {
        $series = (object) [
            'doc_type' => DocumentHelper::TYPE_INVOICE, 'code' => 'LE-' . strtoupper($run), 'title' => 'Line edit fixture',
            'prefix' => 'LE' . strtoupper($run) . '-', 'padding' => 4, 'next_number' => 1, 'year_scoped' => 0,
            'current_year' => (int) gmdate('Y'), 'seller_name' => 'Line Edit Fixture Seller', 'is_default' => 0,
            'state' => 1, 'created' => $now, 'modified' => $now,
        ];
        $db->insertObject('#__alfa_document_series', $series, 'id');
        $created['series'][] = FixtureIds::id('alfa_document_series', (int) $series->id);

        $issuedSpecs = [$line($plainId, 2, $flat(2480, 2000), 'Issued line ' . $run)];
        $issued = OrderCreator::create(draft: $orderDraft($issuedSpecs));
        $issuedOrder = (int) $issued->orderId;
        $created['orders'][] = FixtureIds::id('alfa_orders', $issuedOrder);
        $issuedLine = (int) ($issued->lineIds[0] ?? 0);
        $storeAsStated($issuedSpecs, $issued->lineIds);
        $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $issuedOrder)->execute();

        $app->loadIdentity(new User($superId));
        $language = DocumentHelper::defaultLanguageTag();
        $invoice = DocumentIssuer::issue([
            'doc_type' => DocumentHelper::TYPE_INVOICE, 'id_order' => $issuedOrder, 'id_series' => (int) $series->id,
            'language' => $language,
            'lines' => OrderItemLines::buildSalesLines(
                orderId: $issuedOrder,
                docType: DocumentHelper::TYPE_INVOICE,
                picks: [$issuedLine => ['selected' => 1, 'quantity' => 2]],
                language: $language,
            ),
        ], true, false);
        $app->loadIdentity(new User(0));
        $created['documents'][] = FixtureIds::id('alfa_documents', (int) $invoice->id);

        $docItems = static fn (): array => (array) ($other->setQuery(
            "SELECT * FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $invoice->id . ' ORDER BY id',
        )->loadAssocList() ?: []);
        $docHeader = static fn (): array => (array) ($other->setQuery(
            "SELECT status, number_formatted, total_tax_excl, total_tax, total_tax_incl FROM `{$p}alfa_documents` WHERE id = " . (int) $invoice->id,
        )->loadAssoc() ?: []);
        $memberOf = static function (int $order, int $lineId): array {
            $facts = json_decode(json_encode(ReconciliationFacts::forOrder($order)) ?: '{}', true);

            foreach ((array) ($facts['coverage']['sales']['pools']['items']['members'] ?? []) as $member) {
                if ((int) ($member['source'] ?? 0) === $lineId) {
                    return ['capacity' => $member['capacity'], 'consumed' => $member['consumed'], 'remaining' => $member['remaining'], 'state' => $member['state']];
                }
            }

            return [];
        };

        $itemsBefore = $docItems();
        $headerBefore = $docHeader();
        $memberBefore = $memberOf($issuedOrder, $issuedLine);
        $afterIssue = $drive('saveOrderItem', $issuedLine, $issuedOrder, $popup($issuedLine, $issuedOrder, $plainId, 3));

        $check('[X1] fixture: the invoice was issued and documents the line in full',
            [(int) $invoice->status === DocumentHelper::STATUS_ISSUED, $memberBefore['state'] ?? null],
            [true, ReconciliationFacts::STATE_FULL]);
        $check('[X2] the quantity edit after issuance is NOT refused, and rescales: 24.80 x 3 / 2 = 37.20',
            ['errors' => $afterIssue['errors'], 'total' => $state($issuedLine)['total_price_tax_incl']],
            ['errors' => [], 'total' => '37.20000000']);
        $check('[X3] the issued document is unchanged, line for line, and the drift is exposed by ReconciliationFacts',
            ['items' => $docItems() === $itemsBefore, 'header' => $docHeader() === $headerBefore, 'member' => $memberOf($issuedOrder, $issuedLine)],
            ['items' => true, 'header' => true, 'member' => ['capacity' => 37.2, 'consumed' => 24.8, 'remaining' => 12.4, 'state' => ReconciliationFacts::STATE_PARTIAL]]);
    }

    // ══ FIX PASS ═════════════════════════════════════════════════════════════
    // Every arm below posts what the RENDERED popup posts where a popup
    // renders: the shipped template, rendered on the line, collected the way a
    // browser collects a form (checked radios, selected options, hidden and
    // text inputs; disabled controls are not posted).

    /** The form a browser would submit, collected from popup markup. */
    $formPostOf = static function (string $html): array {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_clear_errors();
        $form = $dom->getElementById('order-item-form');

        if (!$form) {
            return ['__render' => substr($html, 0, 300)];
        }

        $xpath = new \DOMXPath($dom);
        $pairs = [];

        foreach ($xpath->query('.//input|.//select|.//textarea', $form) as $control) {
            $name = $control->getAttribute('name');
            $tag = strtolower($control->nodeName);
            $type = strtolower($control->getAttribute('type'));

            if ($name === '' || $control->hasAttribute('disabled') || \in_array($type, ['file', 'submit', 'button'], true)) {
                continue;
            }

            if ($tag === 'input' && \in_array($type, ['radio', 'checkbox'], true) && !$control->hasAttribute('checked')) {
                continue;
            }

            if ($tag === 'select') {
                $picked = null;

                foreach ($xpath->query('.//option', $control) as $option) {
                    $picked ??= $option;

                    if ($option->hasAttribute('selected')) {
                        $picked = $option;

                        break;
                    }
                }

                if ($picked !== null) {
                    $pairs[] = [$name, $picked->getAttribute('value')];
                }

                continue;
            }

            $pairs[] = [$name, $tag === 'textarea' ? $control->textContent : $control->getAttribute('value')];
        }

        parse_str(implode('&', array_map(static fn (array $pair): string => rawurlencode($pair[0]) . '=' . rawurlencode($pair[1]), $pairs)), $post);
        unset($post['task']);

        return $post;
    };

    /** The form a browser would submit, collected from the rendered popup. */
    $renderedPost = static fn (int $lineId, ?int $onOrder = null): array => $formPostOf($renderPopup($lineId, $onOrder));

    /** The rendered post with the quantity (and anything else) replaced. */
    $withPost = static function (array $post, array $jform = [], array $extra = []): array {
        $post['jform'] = array_replace((array) ($post['jform'] ?? []), $jform);

        return array_replace($post, $extra);
    };

    $lineWritesOf = static fn (LineEditRecorder $recorder): array => array_values(array_filter(
        $writes($recorder->seen),
        static fn (string $sql): bool => str_contains($sql, $p . 'alfa_order_items') || str_contains($sql, $p . 'alfa_order_item_fields'),
    ));

    // ══ [NS] A VARIANT LINE WITH NO FROZEN SNAPSHOT (LA-R1) ══════════════════
    echo "[NS] a variant line with no frozen snapshot is its STORED combination, never the default (D5, LA-R1)\n";

    $nsPost = $renderedPost($lines['NS']);
    $check('[NS1] the popup of a no-snapshot line on the non-default combination seeds THAT combination (Large), not the default (Small)',
        (int) ($nsPost['sel'][$fieldId] ?? 0), $valueIds['b']);

    $beforeNS = $state($lines['NS']);
    $recorderNS = new LineEditRecorder();
    $openNS = $drive('saveOrderItem', $lines['NS'], $orderId, $nsPost, $recorderNS);
    $check('[NS2] opening and saving it unchanged (the rendered post, Leave, same quantity) is not a reconfigure: no error, no line write',
        ['errors' => $openNS['errors'], 'writes' => $lineWritesOf($recorderNS), 'row' => $state($lines['NS'])],
        ['errors' => [], 'writes' => [], 'row' => $beforeNS]);

    $leaveNS = $drive('saveOrderItem', $lines['NS'], $orderId, $withPost($nsPost, ['quantity' => 3]));
    $afterNS = $state($lines['NS']);
    $check('[NS3] a Leave quantity edit 2 -> 3 rescales it (40.00 x 3 / 2 = 60.00) on its own combination, name and codes',
        ['errors' => $leaveNS['errors'], 'total' => $afterNS['total_price_tax_incl'], 'identity' => [$afterNS['id_combination'], $afterNS['name'], $afterNS['sku']]],
        ['errors' => [], 'total' => '60.00000000', 'identity' => [$beforeNS['id_combination'], $beforeNS['name'], $beforeNS['sku']]]);

    $beforeNS2 = $state($lines['NS2']);
    $clearNS = $drive('saveOrderItem', $lines['NS2'], $orderId, $withPost($renderedPost($lines['NS2']), [], ['custom_price_action' => 'clear']));
    $afterNS2 = $state($lines['NS2']);
    $largeX2 = $canonical($variantId, 2, $comboIds['b']);
    $check('[NS4] an admin Clear reprices the line\'s OWN combination (Large) and keeps its identity — it does not move it to the default',
        ['errors' => $clearNS['errors'], 'combination' => (int) $afterNS2['id_combination'], 'total' => $minor($afterNS2['total_price_tax_incl']), 'identity' => [$afterNS2['name'], $afterNS2['sku']]],
        ['errors' => [], 'combination' => $comboIds['b'], 'total' => $largeX2->getTotal()->getMinorUnits(), 'identity' => [$beforeNS2['name'], $beforeNS2['sku']]]);

    $nsParity = [
        'leave' => [
            $drive('saveOrderItem', $lines['NSa'], $orderId, $withPost($renderedPost($lines['NSa']), ['quantity' => 3]))['errors'],
            $rest('updateLine', $orderId, $lines['NSr'], ['quantity' => 3]),
        ],
        'clear' => [
            $drive('saveOrderItem', $lines['NSca'], $orderId, $withPost($renderedPost($lines['NSca']), [], ['custom_price_action' => 'clear']))['errors'],
            $rest('updateLine', $orderId, $lines['NScr'], ['custom_unit_price_tax_incl' => null]),
        ],
    ];
    $check('[NS5] admin (rendered popup) and REST store IDENTICAL rows for Leave and for Clear on no-snapshot variant lines, both on the stored combination (w10a-q7 8, D10)',
        [
            'answers' => $nsParity,
            'leave' => $state($lines['NSa']) === $state($lines['NSr']),
            'clear' => $state($lines['NSca']) === $state($lines['NScr']),
            'combinations' => [(int) $state($lines['NSa'])['id_combination'], (int) $state($lines['NSca'])['id_combination']],
        ],
        [
            'answers' => ['leave' => [[], $noThrow], 'clear' => [[], $noThrow]],
            'leave' => true, 'clear' => true, 'combinations' => [$comboIds['b'], $comboIds['b']],
        ]);

    // RE-AUTHORED 2026-09-25 (w15-sold-configuration-changed-or-gone B). A line
    // that sold a combination the catalogue has UNPUBLISHED cannot be drawn as
    // sold, so the popup shows what it sold, read-only, and posts no
    // configuration: open-and-save is nothing said. (It was refused as "no
    // longer offers" before the ruling.)
    $beforeNU = $state($lines['NU']);
    $recorderNU = new LineEditRecorder();
    $openNU = $drive('saveOrderItem', $lines['NU'], $orderId, $renderedPost($lines['NU']), $recorderNU);
    $check('[NS6] a line whose sold combination is no longer offered: open-and-save of the rendered popup is accepted and writes nothing',
        ['errors' => $openNU['errors'], 'writes' => $lineWritesOf($recorderNU), 'row' => $state($lines['NU'])],
        ['errors' => [], 'writes' => [], 'row' => $beforeNU]);

    // ══ [SO] WHAT WAS SOLD IS A READ-ONLY FACT (w15-sold-configuration-changed-or-gone B) ══
    // "The popup shows the sold configuration read-only … Leave then rescales the
    // line's own money … Set keeps the sold combination. Where the snapshot no
    // longer resolves, Set works on the line's stored amounts … The stored tax
    // rate is used, and today's pricing is not called. Clear keeps today's rule
    // and reprices only what still resolves." Its own order; SD sells a 4th
    // combination that is deleted right after the sale. No variant popup is
    // rendered after this section, so none sees the added value.
    echo "[SO] a sale the catalogue can no longer draw or resolve is shown as sold; Leave rescales it, Set prices it on its own terms, Clear refuses it\n";

    $extraValue = (object) ['item_field_id' => $fieldId, 'params' => '{}', 'state' => 1, 'ordering' => 3];
    $db->insertObject('#__alfa_item_field_values', $extraValue, 'id');
    $created['values'][] = FixtureIds::id('alfa_item_field_values', (int) $extraValue->id);

    foreach ($langTables['values'] as $table) {
        $name = (object) ['id_item_field_value' => (int) $extraValue->id, 'name' => 'Extra', 'alias' => 'extra-' . $run];
        $db->insertObject($table, $name);
    }

    $goneCombo = (object) [
        'item_id' => $variantId, 'signature' => (string) $extraValue->id, 'sku' => $tag . '-VAR-X',
        'default_on' => 0, 'state' => 1, 'ordering' => 3,
    ];
    $db->insertObject('#__alfa_item_combinations', $goneCombo, 'id');
    $created['combos'][] = FixtureIds::id('alfa_item_combinations', (int) $goneCombo->id);
    $comboIds['x'] = (int) $goneCombo->id;
    $link = (object) ['combination_id' => $comboIds['x'], 'value_id' => (int) $extraValue->id];
    $db->insertObject('#__alfa_item_combination_values', $link);
    ItemFieldsHelper::clearCache();

    $soldSpecs = [
        'SU'  => $line($variantId, 2, $flat(4000, 3226), 'Sold unpublished ' . $run, null, $comboIds['m']),
        'SUr' => $line($variantId, 2, $flat(4000, 3226), 'Sold unpublished ' . $run, null, $comboIds['m']),
        'SD'  => $line($variantId, 2, $flat(4000, 3226), 'Sold deleted ' . $run, null, $comboIds['x']),
        'SDr' => $line($variantId, 2, $flat(4000, 3226), 'Sold deleted ' . $run, null, $comboIds['x']),
        'SR'  => $line($variantId, 3, $flat(3720, 3000), 'Sold unresolved ' . $run, null, $comboIds['a']),
        'SRr' => $line($variantId, 3, $flat(3720, 3000), 'Sold unresolved ' . $run, null, $comboIds['a']),
        'SN'  => $line($variantId, 2, null, 'Sold legacy unresolved ' . $run, null, $comboIds['a']),
        'SNr' => $line($variantId, 2, null, 'Sold legacy unresolved ' . $run, null, $comboIds['a']),
    ];
    $placedS = OrderCreator::create(draft: $orderDraft(array_values($soldSpecs)));
    $orderS = (int) $placedS->orderId;
    $created['orders'][] = FixtureIds::id('alfa_orders', $orderS);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $orderS)->execute();
    $so = array_combine(array_keys($soldSpecs), array_map('intval', $placedS->lineIds));
    $storeAsStated($soldSpecs, $placedS->lineIds);

    // x is deleted right after the sale: its row and its value link.
    $db->setQuery("DELETE FROM `{$p}alfa_item_combination_values` WHERE combination_id = " . $comboIds['x'])->execute();
    $db->setQuery("DELETE FROM `{$p}alfa_item_combinations` WHERE id = " . $comboIds['x'])->execute();
    ItemFieldsHelper::clearCache();

    // SR and SN froze Large while their rows sell Small: a snapshot that no
    // longer resolves to the line's own combination (the B4 pattern).
    foreach (['SR', 'SRr', 'SN', 'SNr'] as $key) {
        $frozen = (object) [
            'id_order_item' => $so[$key], 'id_order' => $orderS, 'id_item_field' => $fieldId,
            'id_item_field_value' => $valueIds['b'], 'field_label' => json_encode(['en_gb' => 'LE Size (frozen)']),
            'value_text' => json_encode(['en_gb' => 'Large (frozen)']), 'payload' => null,
            'price_impact_tax_excl' => 0, 'price_impact_tax_incl' => 0,
        ];
        $db->insertObject('#__alfa_order_item_fields', $frozen, 'id');
    }

    $identityKeys = array_flip(['id_combination', 'name', 'sku', 'gtin', 'mpn', 'weight', 'tax_rate', 'tax_name']);
    $soldNames = ['SU' => 'Sold unpublished ' . $run, 'SD' => 'Sold deleted ' . $run, 'SR' => 'Sold unresolved ' . $run];
    $soldHtml = [];
    $soldPosts = [];
    $soldShown = [];

    foreach (['SU', 'SD', 'SR'] as $key) {
        $soldHtml[$key] = $renderPopup($so[$key], $orderS);
        $soldPosts[$key] = $renderedPost($so[$key], $orderS);
        $soldShown[$key] = [
            'readonly' => str_contains($soldHtml[$key], 'data-order-item-sold-readonly'),
            'name' => str_contains($soldHtml[$key], htmlspecialchars($soldNames[$key], ENT_QUOTES, 'UTF-8')),
            'posts' => array_values(array_intersect(['sel', 'opt', 'conf'], array_keys($soldPosts[$key]))),
        ];
    }

    $check('[SO1] the popup of a line sold as an unpublished combination (SU), a deleted one (SD) or a snapshot that no longer resolves (SR) shows what was sold, read-only, under the line\'s frozen name, and posts no configuration; a line that can be drawn (B) has no read-only block',
        ['sold' => $soldShown, 'control' => str_contains($renderPopup($lines['B']), 'data-order-item-sold-readonly')],
        ['sold' => array_fill_keys(['SU', 'SD', 'SR'], ['readonly' => true, 'name' => true, 'posts' => []]), 'control' => false]);

    // RE-AUTHORED 2026-10-06 (after-kernel LIST item 10; owner ruling OD10 B,
    // inv-od10-line-on-gone-variant-refuses-whole, as OD26 keeps it for a line
    // whose combination was deleted: "Do not partially fulfil/reverse an
    // operation while silently skipping an unresolved line ... refuse the
    // operation and require explicit operator resolution ... The error must
    // identify the exact order line / former combination causing the refusal").
    // Under the inventory kernel a quantity edit converges the stock of the WHOLE
    // order, so on order S, which holds SD/SDr sold as a combination deleted after
    // the sale and never resolved, any quantity edit is refused whole, naming the
    // unresolved line and its former combination, and nothing is written; a larger
    // quantity on SD/SDr itself is a new claim on an identity that no longer
    // exists and is refused before anything is written. This arm expected both
    // Leaves to rescale. The unpublished-combination Leave it was written for
    // keeps its expectations on an order of its own, which holds no unresolved
    // line.
    /** An order of the [SO] lines' own: [order id, line ids by key]; a fixture that is not created stops the run. */
    $soldOrder = static function (array $specs) use ($orderDraft, $storeAsStated, $db, $p, $currency, &$created): array {
        $placedOwn = OrderCreator::create(draft: $orderDraft(array_values($specs)));
        $ownOrder = (int) $placedOwn->orderId;

        if ($ownOrder <= 0 || \count($placedOwn->lineIds) !== \count($specs)) {
            throw new \RuntimeException('an [SO] order of its own was not created');
        }

        $created['orders'][] = FixtureIds::id('alfa_orders', $ownOrder);
        $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $ownOrder)->execute();
        $storeAsStated($specs, $placedOwn->lineIds);

        return [$ownOrder, array_combine(array_keys($specs), array_map('intval', $placedOwn->lineIds))];
    };
    $goneSentence = \Joomla\CMS\Language\Text::_('COM_ALFA_ORDER_ITEM_REFUSED_IDENTITY_GONE');
    /** Whether a refusal names an unresolved line of order S (SD or SDr) and its former, deleted combination. */
    $namesUnresolved = static fn (string $message): bool => preg_match(
        '/Order line #(\\d+) refers to combination #' . $comboIds['x'] . ' of item #' . $variantId . ', which no longer exists and has no recorded resolution/',
        $message,
        $named,
    ) === 1 && \in_array((int) $named[1], [$so['SD'], $so['SDr']], true);

    [$orderSU, $su] = $soldOrder([
        'SU'  => $line($variantId, 2, $flat(4000, 3226), 'Sold unpublished own ' . $run, null, $comboIds['m']),
        'SUr' => $line($variantId, 2, $flat(4000, 3226), 'Sold unpublished own ' . $run, null, $comboIds['m']),
    ]);
    $beforeSU = $state($su['SU']);
    $snapSU = $snapshot($su['SU']);
    $leaveSU = $drive('saveOrderItem', $su['SU'], $orderSU, $withPost($renderedPost($su['SU'], $orderSU), ['quantity' => 3]));
    $leaveSUr = $rest('updateLine', $orderSU, $su['SUr'], ['quantity' => 3]);
    $afterSU = $state($su['SU']);

    $wholeSU = $state($so['SU']);
    $wholeSUr = $state($so['SUr']);
    $leaveSUs = $drive('saveOrderItem', $so['SU'], $orderS, $withPost($soldPosts['SU'], ['quantity' => 3]));
    $leaveSUsr = $rest('updateLine', $orderS, $so['SUr'], ['quantity' => 3]);
    $beforeSD = $state($so['SD']);
    $beforeSDr = $state($so['SDr']);
    $leaveSD = $drive('saveOrderItem', $so['SD'], $orderS, $withPost($soldPosts['SD'], ['quantity' => 3]));
    $leaveSDr = $rest('updateLine', $orderS, $so['SDr'], ['quantity' => 3]);
    $check('[SO2] on an order of its own, a Leave 2 -> 3 of the rendered post of the unpublished-combination line rescales its own money, 60.00 / 48.39, and keeps its combination, name, codes and snapshot; REST stores the identical row. On order S, which also holds SD/SDr sold as a combination deleted after the sale and never resolved, the same Leave of its unpublished line is refused WHOLE at both doors (REST 409), naming the unresolved line and its former combination, and nothing is written; SD/SDr raised 2 -> 3 are refused as a new claim on an identity that no longer exists, at both doors, and nothing is written (OD10 B)',
        [
            'su' => [$leaveSU['errors'], $afterSU['total_price_tax_incl'], $afterSU['total_price_tax_excl'],
                array_intersect_key($afterSU, $identityKeys) === array_intersect_key($beforeSU, $identityKeys), $snapshot($su['SU']) === $snapSU],
            'su_rest' => [$leaveSUr, $state($su['SUr']) === $afterSU],
            'whole' => [\count($leaveSUs['errors']), $namesUnresolved(implode(' ', $leaveSUs['errors'])), $state($so['SU']) === $wholeSU],
            'whole_rest' => [$leaveSUsr['class'], $leaveSUsr['code'], $namesUnresolved($leaveSUsr['message']), $state($so['SUr']) === $wholeSUr],
            'sd' => [$leaveSD['errors'], $state($so['SD']) === $beforeSD],
            'sd_rest' => [$leaveSDr, $state($so['SDr']) === $beforeSDr],
        ],
        [
            'su' => [[], '60.00000000', '48.39000000', true, true],
            'su_rest' => [$noThrow, true],
            'whole' => [1, true, true],
            'whole_rest' => [\Joomla\CMS\MVC\Controller\Exception\Save::class, 409, true, true],
            'sd' => [[$goneSentence], true],
            'sd_rest' => [['class' => \Joomla\CMS\MVC\Controller\Exception\Save::class, 'code' => 409, 'message' => $goneSentence], true],
        ]);

    $beforeSU3 = $state($so['SU']);
    $setSU = $drive('saveOrderItem', $so['SU'], $orderS, $withPost($soldPosts['SU'], ['quantity' => 2], [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '11.00',
    ]));
    $setSUr = $rest('updateLine', $orderS, $so['SUr'], ['quantity' => 2, 'custom_unit_price_tax_incl' => 11]);
    $afterSU3 = $state($so['SU']);
    $unpublishedX2 = $canonical($variantId, 2, $comboIds['m']);
    $check('[SO3] Set 11.00 at 2 on the unpublished combination keeps the sold combination, name and codes: custom 11.00, total 22.00, base and reference today\'s for THAT combination; REST stores the identical row',
        [
            'errors' => $setSU['errors'], 'rest' => $setSUr, 'custom' => $afterSU3['custom_unit_price_tax_incl'], 'total' => $afterSU3['total_price_tax_incl'],
            'identity' => array_intersect_key($afterSU3, array_flip(['id_combination', 'name', 'sku'])) === array_intersect_key($beforeSU3, array_flip(['id_combination', 'name', 'sku'])),
            'base' => $minor($afterSU3['base_total_tax_incl']), 'reference' => $minor($afterSU3['reference_total_tax_incl']),
            'twin' => $state($so['SUr']) === $afterSU3,
        ],
        [
            'errors' => [], 'rest' => $noThrow, 'custom' => '11.00000000', 'total' => '22.00000000', 'identity' => true,
            'base' => $unpublishedX2->getBaseTotalWithTax()->getMinorUnits(), 'reference' => $unpublishedX2->getReference()->getTotal()->getMinorUnits(),
            'twin' => true,
        ]);

    // THE NO-READ PROBE CAN FAIL (ORDERLINE fix pass, review-proofs F1): a dry
    // run of a Set on a line that still resolves (SU) prices through the engine,
    // and under a cold price context the recorder sees the price table it reads.
    // [SO4] and [SO7] take their "no pricing table" legs the same way.
    $recorderNR1 = new LineEditRecorder();
    $previewNR1 = $coldPricing($orderS, static fn (): array => $drive('previewOrderItem', $so['SU'], $orderS, $withPost($soldPosts['SU'], ['quantity' => 2], [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '11.00',
    ]), $recorderNR1));
    $check('[NR1] the no-read probe sees a pricing call: under a price context no drive has used, a dry-run Set on a line that still resolves (SU) reads the price table',
        [$previewNR1['emitted']['success'] ?? null, \in_array($p . 'alfa_items_prices', $touches($recorderNR1->seen, $pricingFragments), true)],
        [true, true]);

    $beforeSR = $state($so['SR']);
    $snapSR = $snapshot($so['SR']);
    $recorderSO4 = new LineEditRecorder();
    $setSR = $coldPricing($orderS, static fn (): array => $drive('saveOrderItem', $so['SR'], $orderS, $withPost($soldPosts['SR'], [], [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '11.00',
    ]), $recorderSO4));
    $setSRr = $rest('updateLine', $orderS, $so['SRr'], ['custom_unit_price_tax_incl' => 11]);
    $afterSR = $state($so['SR']);
    $check('[SO4] Set 11.00 on a line whose snapshot no longer resolves prices it on its own stored terms, reading no price, discount, tax or rule table: 3 x 11.00 = 33.00, net at its stored 24% 26.61, the pair the same; base and reference 37.20 / 30.00 kept; saving 4.20 / 3.39 (11.29%); tax, combination, name, codes and snapshot unchanged; REST stores the identical row',
        [
            'errors' => $setSR['errors'], 'rest' => $setSRr, 'custom' => $afterSR['custom_unit_price_tax_incl'],
            'total' => [$afterSR['total_price_tax_incl'], $afterSR['total_price_tax_excl']],
            'pair' => [$afterSR['custom_total_tax_incl'], $afterSR['custom_total_tax_excl']],
            'base' => [$afterSR['base_total_tax_incl'], $afterSR['base_total_tax_excl'], $afterSR['reference_total_tax_incl'], $afterSR['reference_total_tax_excl']],
            'saving' => [$afterSR['discount_amount_tax_incl'], $afterSR['discount_amount_tax_excl'], $afterSR['discount_percent']],
            'kept' => array_intersect_key($afterSR, $identityKeys) === array_intersect_key($beforeSR, $identityKeys) && $snapshot($so['SR']) === $snapSR,
            'read' => $touches($recorderSO4->seen, $pricingFragments),
            'twin' => $state($so['SRr']) === $afterSR,
        ],
        [
            'errors' => [], 'rest' => $noThrow, 'custom' => '11.00000000',
            'total' => ['33.00000000', '26.61000000'],
            'pair' => ['33.00000000', '26.61000000'],
            'base' => ['37.20000000', '30.00000000', '37.20000000', '30.00000000'],
            'saving' => ['4.20000000', '3.39000000', '11.29000000'],
            'kept' => true, 'read' => [], 'twin' => true,
        ]);

    // RE-AUTHORED 2026-10-06 (after-kernel LIST item 10; owner ruling OD10 B, as
    // at [SO2]): a Set at a new quantity is a quantity edit, so on order S it is
    // refused whole while SD/SDr stand unresolved, naming the unresolved line, and
    // nothing is written. This arm expected the Set at 4 to be written there. The
    // Set at 4 it was written for keeps its expectations on an order of its own:
    // the same kind of line (sold Small, its snapshot Large), set at 3 first as
    // [SO4] sets it.
    [$orderSR, $sr] = $soldOrder([
        'SR'  => $line($variantId, 3, $flat(3720, 3000), 'Sold unresolved own ' . $run, null, $comboIds['a']),
        'SRr' => $line($variantId, 3, $flat(3720, 3000), 'Sold unresolved own ' . $run, null, $comboIds['a']),
    ]);

    foreach (['SR', 'SRr'] as $key) {
        $frozenOwn = (object) [
            'id_order_item' => $sr[$key], 'id_order' => $orderSR, 'id_item_field' => $fieldId,
            'id_item_field_value' => $valueIds['b'], 'field_label' => json_encode(['en_gb' => 'LE Size (frozen)']),
            'value_text' => json_encode(['en_gb' => 'Large (frozen)']), 'payload' => null,
            'price_impact_tax_excl' => 0, 'price_impact_tax_incl' => 0,
        ];
        $db->insertObject('#__alfa_order_item_fields', $frozenOwn, 'id');

        if ((int) ($frozenOwn->id ?? 0) <= 0) {
            throw new \RuntimeException('the [SO5] snapshot row was not created');
        }
    }

    $setSR3 = $drive('saveOrderItem', $sr['SR'], $orderSR, $withPost($renderedPost($sr['SR'], $orderSR), [], [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '11.00',
    ]));
    $setSR3r = $rest('updateLine', $orderSR, $sr['SRr'], ['custom_unit_price_tax_incl' => 11]);
    $check('fixture [SO5]: the line of its own order set at 3 as [SO4] sets it, 33.00 at both doors',
        [$setSR3['errors'], $setSR3r, $state($sr['SR'])['total_price_tax_incl'], $state($sr['SRr']) === $state($sr['SR'])],
        [[], $noThrow, '33.00000000', true]);

    $setSR4 = $drive('saveOrderItem', $sr['SR'], $orderSR, $withPost($renderedPost($sr['SR'], $orderSR), ['quantity' => 4], [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '11.00',
    ]));
    $setSR4r = $rest('updateLine', $orderSR, $sr['SRr'], ['quantity' => 4, 'custom_unit_price_tax_incl' => 11]);
    $afterSR4 = $state($sr['SR']);

    $wholeSR = $state($so['SR']);
    $wholeSRr = $state($so['SRr']);
    $setSR4s = $drive('saveOrderItem', $so['SR'], $orderS, $withPost($renderedPost($so['SR'], $orderS), ['quantity' => 4], [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '11.00',
    ]));
    $setSR4sr = $rest('updateLine', $orderS, $so['SRr'], ['quantity' => 4, 'custom_unit_price_tax_incl' => 11]);
    $check('[SO5] on an order of its own, Set 11.00 at 4 on a line whose snapshot no longer resolves (set at 3 first): base and reference are its own rescaled, 49.60 / 40.00 (w10a-q6), the line 44.00 / 35.48, saving 5.60 / 4.52 (11.29%); both doors identical. On order S, which holds the unresolved SD/SDr, the same Set at 4 is refused WHOLE at both doors (REST 409), naming the unresolved line and its former combination, and the line keeps what [SO4] wrote (OD10 B)',
        [
            'errors' => $setSR4['errors'], 'rest' => $setSR4r,
            'base' => [$afterSR4['base_total_tax_incl'], $afterSR4['base_total_tax_excl'], $afterSR4['reference_total_tax_incl'], $afterSR4['reference_total_tax_excl']],
            'total' => [$afterSR4['total_price_tax_incl'], $afterSR4['total_price_tax_excl']],
            'saving' => [$afterSR4['discount_amount_tax_incl'], $afterSR4['discount_amount_tax_excl'], $afterSR4['discount_percent']],
            'twin' => $state($sr['SRr']) === $afterSR4,
            'whole' => [\count($setSR4s['errors']), $namesUnresolved(implode(' ', $setSR4s['errors'])), $state($so['SR']) === $wholeSR],
            'whole_rest' => [$setSR4sr['class'], $setSR4sr['code'], $namesUnresolved($setSR4sr['message']), $state($so['SRr']) === $wholeSRr],
        ],
        [
            'errors' => [], 'rest' => $noThrow,
            'base' => ['49.60000000', '40.00000000', '49.60000000', '40.00000000'],
            'total' => ['44.00000000', '35.48000000'],
            'saving' => ['5.60000000', '4.52000000', '11.29000000'],
            'twin' => true,
            'whole' => [1, true, true],
            'whole_rest' => [\Joomla\CMS\MVC\Controller\Exception\Save::class, 409, true, true],
        ]);

    $authorityOf = static fn (int $lineId): array => array_intersect_key(
        $row($lineId),
        array_flip(['base_total_tax_excl', 'base_total_tax_incl', 'reference_total_tax_excl', 'reference_total_tax_incl',
            'discount_amount_tax_excl', 'discount_amount_tax_incl', 'discount_percent', 'original_product_price']),
    );
    $authoritySN = $authorityOf($so['SN']);
    $setSN = $drive('saveOrderItem', $so['SN'], $orderS, $withPost($renderedPost($so['SN'], $orderS), [], [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '11.00',
    ]));
    $setSNr = $rest('updateLine', $orderS, $so['SNr'], ['custom_unit_price_tax_incl' => 11]);
    $afterSN = $state($so['SN']);
    $check('[SO6] Set 11.00 on such a line with no whole-line authority is accepted: the line and its pair 22.00 / 17.74, custom 11.00, and its eight authority columns are byte for byte what they were (base and reference stay NULL, never guessed); REST stores the identical row',
        [
            'errors' => $setSN['errors'], 'rest' => $setSNr, 'custom' => $afterSN['custom_unit_price_tax_incl'],
            'money' => [$afterSN['total_price_tax_incl'], $afterSN['total_price_tax_excl'], $afterSN['custom_total_tax_incl'], $afterSN['custom_total_tax_excl']],
            'authority' => $authorityOf($so['SN']) === $authoritySN, 'base' => [$afterSN['base_total_tax_incl'], $afterSN['reference_total_tax_incl']],
            'twin' => $state($so['SNr']) === $afterSN,
        ],
        [
            'errors' => [], 'rest' => $noThrow, 'custom' => '11.00000000',
            'money' => ['22.00000000', '17.74000000', '22.00000000', '17.74000000'],
            'authority' => true, 'base' => [null, null],
            'twin' => true,
        ]);

    $recorderSO7 = new LineEditRecorder();
    $postSD = $withPost($renderedPost($so['SD'], $orderS), ['quantity' => 2], [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '11.00',
    ]);
    $setSD = $coldPricing($orderS, static fn (): array => $drive('saveOrderItem', $so['SD'], $orderS, $postSD, $recorderSO7));
    $setSDr = $rest('updateLine', $orderS, $so['SDr'], ['quantity' => 2, 'custom_unit_price_tax_incl' => 11]);
    $afterSD2 = $state($so['SD']);
    $check('[SO7] Set 11.00 at 2 on the line sold as a DELETED combination prices it on its own terms, reading no pricing table: the line and its pair 22.00 / 17.74, base 40.00 / 32.26 its own, saving 18.00 / 14.52 (45.00%), the deleted id kept; REST stores the identical row',
        [
            'errors' => $setSD['errors'], 'rest' => $setSDr,
            'money' => [$afterSD2['total_price_tax_incl'], $afterSD2['total_price_tax_excl'], $afterSD2['custom_total_tax_incl'], $afterSD2['custom_total_tax_excl']],
            'base' => [$afterSD2['base_total_tax_incl'], $afterSD2['base_total_tax_excl']],
            'saving' => [$afterSD2['discount_amount_tax_incl'], $afterSD2['discount_amount_tax_excl'], $afterSD2['discount_percent']],
            'combination' => (int) $afterSD2['id_combination'], 'read' => $touches($recorderSO7->seen, $pricingFragments),
            'twin' => $state($so['SDr']) === $afterSD2,
        ],
        [
            'errors' => [], 'rest' => $noThrow,
            'money' => ['22.00000000', '17.74000000', '22.00000000', '17.74000000'],
            'base' => ['40.00000000', '32.26000000'],
            'saving' => ['18.00000000', '14.52000000', '45.00000000'],
            'combination' => $comboIds['x'], 'read' => [],
            'twin' => true,
        ]);

    $beforeClearSR = $state($so['SR']);
    $beforeClearSD = $state($so['SD']);
    $clearSR = $drive('saveOrderItem', $so['SR'], $orderS, $withPost($renderedPost($so['SR'], $orderS), [], ['custom_price_action' => 'clear']));
    $clearSD = $drive('saveOrderItem', $so['SD'], $orderS, $withPost($renderedPost($so['SD'], $orderS), [], ['custom_price_action' => 'clear']));
    $check('[SO8] Clear on a sale that no longer resolves (SR) or whose combination is deleted (SD) is refused, naming Set as the way out, and nothing is written',
        [
            'sr' => [str_contains(implode(' ', $clearSR['errors']), 'Choose Set'), $state($so['SR']) === $beforeClearSR],
            'sd' => [str_contains(implode(' ', $clearSD['errors']), 'Choose Set'), $state($so['SD']) === $beforeClearSD],
        ],
        ['sr' => [true, true], 'sd' => [true, true]]);

    $check('[SO9] the real order view hands the template the read-only flag getOrderItemConfig() decides',
        str_contains(SourceFile::code(path: JPATH_ADMINISTRATOR . '/components/com_alfa/src/View/Order/HtmlView.php'), '$this->soldReadOnly = $config !== null && $config->soldReadOnly;'),
        true);

    // ══ [OP] AN OPTION-ONLY PRODUCT (A-R5) ═══════════════════════════════════
    echo "[OP] an option-only line, posted as its rendered popup posts it\n";

    $oPost = $renderedPost($lines['O']);
    $beforeO = $state($lines['O']);
    $snapO = $snapshot($lines['O']);
    $recorderO = new LineEditRecorder();
    $openO = $drive('saveOrderItem', $lines['O'], $orderId, $oPost, $recorderO);
    $check('[OP1] the rendered popup posts the frozen option (Red), and open-and-save writes nothing',
        ['seeded' => (int) ($oPost['opt'][$optionFieldId] ?? 0), 'errors' => $openO['errors'], 'writes' => $lineWritesOf($recorderO), 'row' => $state($lines['O'])],
        ['seeded' => $optionValues['red'], 'errors' => [], 'writes' => [], 'row' => $beforeO]);

    $leaveO = $drive('saveOrderItem', $lines['O'], $orderId, $withPost($oPost, ['quantity' => 3]));
    $check('[OP2] a Leave quantity edit 2 -> 3 rescales it (20.00 -> 30.00) and leaves its frozen option rows as they were',
        ['errors' => $leaveO['errors'], 'total' => $state($lines['O'])['total_price_tax_incl'], 'snapshot' => $snapshot($lines['O'])],
        ['errors' => [], 'total' => '30.00000000', 'snapshot' => $snapO]);

    $beforeO3 = $state($lines['O']);
    $changedO = $drive('saveOrderItem', $lines['O'], $orderId, $withPost($oPost, ['quantity' => 3], ['opt' => [$optionFieldId => $optionValues['blue']]]));
    $check('[OP3] a CHANGED option under Leave is refused, and nothing moves',
        ['refused' => \count($changedO['errors']) > 0, 'row' => $state($lines['O']), 'snapshot' => $snapshot($lines['O'])],
        ['refused' => true, 'row' => $beforeO3, 'snapshot' => $snapO]);

    // ══ [PL] A PAYLOAD WIDGET (A-R1, A-R3) ═══════════════════════════════════
    echo "[PL] a payload widget's own re-serialisation is not a reconfigure; the operator's change is (A-R1)\n";

    // What a widget posts after it initialised on the frozen composition: the
    // same design, re-keyed and with keys the stored one lacks (configurator3d
    // writes areaBgs and its live camera on init).
    $initDesign = json_decode($storedDesign, true);
    $initDesign['areaBgs'] = new \stdClass();
    $initDesign['camera'] = ['position' => [0, 1.4, 4], 'target' => [0, 0, 0]];
    $initJson = json_encode($initDesign, JSON_UNESCAPED_SLASHES);
    $changedDesign = $initDesign;
    $changedDesign['texts'] = ['0_0' => ['value' => 'Changed by the operator']];
    $changedJson = json_encode($changedDesign, JSON_UNESCAPED_SLASHES);
    $plPost = static fn (int $quantity, string $posted, ?string $baseline, array $extra = []): array => $popup($lines['PL'], $orderId, $payloadItemId, $quantity, [
        'jform' => [
            'id' => $lines['PL'], 'id_order' => $orderId, 'id_item' => $payloadItemId, 'quantity' => $quantity,
            'itemfields_payload' => [$payloadFieldId => $posted],
        ],
    ] + ($baseline !== null ? ['itemfields_payload_baseline' => [$payloadFieldId => $baseline]] : []) + $extra);

    $beforePL = $state($lines['PL']);
    $snapPL = $snapshot($lines['PL']);
    $noBaseline = $drive('saveOrderItem', $lines['PL'], $orderId, $plPost(2, $initJson, null));
    $check('[PL1] with no displayed baseline, a composition that differs from the frozen one is a change: Leave refuses it, nothing written',
        ['refused' => \count($noBaseline['errors']) > 0, 'row' => $state($lines['PL']), 'snapshot' => $snapshot($lines['PL'])],
        ['refused' => true, 'row' => $beforePL, 'snapshot' => $snapPL]);

    $recorderPL = new LineEditRecorder();
    $openPL = $drive('saveOrderItem', $lines['PL'], $orderId, $plPost(2, $initJson, $initJson), $recorderPL);
    $check('[PL2] the widget\'s own re-serialisation, posted with the baseline it displayed, is NOT a reconfigure: open-and-save writes nothing',
        ['errors' => $openPL['errors'], 'writes' => $lineWritesOf($recorderPL), 'row' => $state($lines['PL'])],
        ['errors' => [], 'writes' => [], 'row' => $beforePL]);

    $leavePL = $drive('saveOrderItem', $lines['PL'], $orderId, $plPost(3, $initJson, $initJson));
    $check('[PL3] …and a Leave quantity edit 2 -> 3 rescales the line (30.00 -> 45.00) keeping the FROZEN composition, row for row',
        ['errors' => $leavePL['errors'], 'total' => $state($lines['PL'])['total_price_tax_incl'], 'snapshot' => $snapshot($lines['PL'])],
        ['errors' => [], 'total' => '45.00000000', 'snapshot' => $snapPL]);

    $beforePL4 = $state($lines['PL']);
    $operatorChanged = $drive('saveOrderItem', $lines['PL'], $orderId, $plPost(3, $changedJson, $initJson));
    $check('[PL4] a composition the operator CHANGED (posted differs from its displayed baseline) is a reconfigure: Leave refuses it, nothing written',
        ['refused' => \count($operatorChanged['errors']) > 0, 'row' => $state($lines['PL']), 'snapshot' => $snapshot($lines['PL'])],
        ['refused' => true, 'row' => $beforePL4, 'snapshot' => $snapPL]);

    // A-R3. The preview sends no bytes, only a per-slot "a file is chosen"
    // marker; the save sends the upload. Both must reach the same verdict. The
    // composition itself is posted exactly as frozen, so the FILE is the only
    // thing that can make either of them a reconfigure.
    $upload = [
        'name' => [$payloadFieldId => ['0_0' => 'art.png']], 'type' => [$payloadFieldId => ['0_0' => 'image/png']],
        'tmp_name' => [$payloadFieldId => ['0_0' => '/nonexistent/le-' . $run]], 'error' => [$payloadFieldId => ['0_0' => UPLOAD_ERR_OK]],
        'size' => [$payloadFieldId => ['0_0' => 10]],
    ];
    $unmarkedPreview = $drive('previewOrderItem', $lines['PL'], $orderId, $plPost(3, $storedDesign, $storedDesign));
    $markedPreview = $drive('previewOrderItem', $lines['PL'], $orderId, $plPost(3, $storedDesign, $storedDesign, ['conf_file_chosen' => [$payloadFieldId => ['0_0' => '1']]]));
    $uploadSave = $drive('saveOrderItem', $lines['PL'], $orderId, $plPost(3, $storedDesign, $storedDesign), null, $upload);

    if (($markedPreview['emitted']['message'] ?? 'p') !== html_entity_decode((string) ($uploadSave['errors'][0] ?? 's'), ENT_QUOTES, 'UTF-8')) {
        echo '    note [PL5] preview said: ', var_export($markedPreview['emitted']['message'] ?? null, true),
            "\n    note [PL5] save said:    ", var_export($uploadSave['errors'], true), "\n";
    }

    $check('[PL5] a chosen file: the preview (marker, no bytes) and the save (the upload) give the SAME refusal under Leave, and nothing is written (D8)',
        [
            'unmarked' => [$unmarkedPreview['emitted']['success'] ?? null, $unmarkedPreview['emitted']['display']['changed'] ?? null],
            'preview' => $markedPreview['emitted']['success'] ?? null,
            'same' => ($markedPreview['emitted']['message'] ?? 'p') === html_entity_decode((string) ($uploadSave['errors'][0] ?? 's'), ENT_QUOTES, 'UTF-8'),
            'row' => $state($lines['PL']), 'snapshot' => $snapshot($lines['PL']),
        ],
        ['unmarked' => [true, false], 'preview' => false, 'same' => true, 'row' => $beforePL4, 'snapshot' => $snapPL]);

    // ══ [QV] A QUANTITY IS A POSITIVE WHOLE NUMBER, AT BOTH DOORS (LA-R2) ════
    echo "[QV] a malformed or non-positive quantity is refused at both doors, never coerced (LA-R2, A-R7)\n";

    $beforeQV = $state($lines['QV']);
    $adminQuantity = [];

    foreach (['zero' => 0, 'negative' => -5, 'text' => 'abc', 'fraction' => '2.9', 'empty' => '', 'boolean' => true] as $case => $bad) {
        $post = $popup($lines['QV'], $orderId, $plainId, 1);
        $post['jform']['quantity'] = $bad;
        $answer = $drive('previewOrderItem', $lines['QV'], $orderId, $post);
        $saved = $drive('saveOrderItem', $lines['QV'], $orderId, $post);
        $adminQuantity[$case] = [
            $answer['emitted']['success'] ?? null,
            stripos((string) ($answer['emitted']['message'] ?? ''), 'quantity') !== false,
            \count($saved['errors']) > 0,
        ];
    }

    $check('[QV1] the popup\'s preview and save refuse 0, -5, "abc", "2.9", "" and true, naming the quantity',
        $adminQuantity, array_fill_keys(['zero', 'negative', 'text', 'fraction', 'empty', 'boolean'], [false, true, true]));

    $restQuantity = [];

    foreach (['zero' => 0, 'negative' => -5, 'text' => 'abc', 'boolean' => true, 'fraction' => 2.9, 'fraction_text' => '2.9'] as $case => $bad) {
        $answer = $rest('updateLine', $orderId, $lines['QV'], ['quantity' => $bad]);
        $restQuantity[$case] = [$answer['code'], str_contains($answer['message'], 'quantity')];
    }

    $check('[QV2] REST PATCH refuses the same with a 400 naming quantity',
        $restQuantity, array_fill_keys(['zero', 'negative', 'text', 'boolean', 'fraction', 'fraction_text'], [400, true]));

    $countQV = (int) $other->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadResult();
    $restAdd = [];

    foreach (['zero' => ['quantity' => 0], 'text' => ['quantity' => 'abc'], 'missing' => []] as $case => $quantity) {
        $answer = $rest('addLine', $orderId, 0, ['id_item' => $plainId] + $quantity);
        $restAdd[$case] = [$answer['code'], str_contains($answer['message'], 'quantity')];
    }

    $check('[QV3] REST addLine refuses a zero, a text and a MISSING quantity with a 400 naming it — never a guessed 1',
        [$restAdd, (int) $other->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadResult()],
        [array_fill_keys(['zero', 'text', 'missing'], [400, true]), $countQV]);
    $check('[QV4] …and nothing any refused request sent was written', $state($lines['QV']), $beforeQV);

    // ══ [RD] THE REST MANUAL DISCOUNT HAS THE ADMIN'S NAME (LA-R3) ═══════════
    echo "[RD] REST names the manual discount as the popup does; the stored rate is not an input (LA-R3, D3)\n";

    $beforeRD = $state($lines['RD']);
    $stored = $rest('updateLine', $orderId, $lines['RD'], ['discount_percent' => 10]);
    $echo = $rest('updateLine', $orderId, $lines['RD'], ['quantity' => 3, 'discount_percent' => (float) $beforeRD['discount_percent']]);
    $check('[RD1] discount_percent (the stored whole-line rate) is refused as an input with a 400 that names manual_discount_percent',
        [$stored['code'], str_contains($stored['message'], 'manual_discount_percent')], [400, true]);
    $check('[RD2] a read-modify-write that echoes the stored rate is refused too — it is never re-applied as a manual percent — and nothing is written',
        [$echo['code'], $state($lines['RD'])], [400, $beforeRD]);

    $manualParity = [
        $drive('saveOrderItem', $lines['RDa'], $orderId, $popup($lines['RDa'], $orderId, $plainId, 2, ['manual_discount_percent' => '10']))['errors'],
        $rest('updateLine', $orderId, $lines['RDr'], ['manual_discount_percent' => 10]),
    ];
    $check('[RD3] the popup\'s manual_discount_percent and REST\'s manual_discount_percent store IDENTICAL rows (50.00 -> 45.00)',
        [$manualParity, $state($lines['RDa']) === $state($lines['RDr']), $state($lines['RDr'])['total_price_tax_incl']],
        [[[], $noThrow], true, '45.00000000']);

    // ══ [W5]-[W7] THE CUSTOM PRICE, READ AS MONEY (LA-R6, A-R2) ══════════════
    echo "[W5] a Set rate keeps its own precision, charged once; a malformed one is refused (w15-custom-price-finer-than-scale, A-R2)\n";

    // RE-AUTHORED 2026-09-25 (w15-custom-price-finer-than-scale, the owner's own
    // ruling): a custom unit rate may be finer than the currency's scale, up to
    // Alfa's storage precision. The line is rate x quantity rounded once, and
    // the rate is stored as entered. It was refused before the ruling (LA-R6).
    $precision = $drive('saveOrderItem', $lines['SP'], $orderId, $popup($lines['SP'], $orderId, $plainId, 2, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '12.345',
    ]));
    $precisionRest = $rest('updateLine', $orderId, $lines['SPr'], ['custom_unit_price_tax_incl' => 9.999]);
    $afterFineSP = $state($lines['SP']);
    $afterFineSPr = $state($lines['SPr']);
    $check('[W5] a Set rate finer than the order\'s scale is accepted at both doors and charged once: popup 12.345 x 2 = 24.69 with the unit shown as the rate, REST 9.999 x 2 = 20.00',
        [
            'admin' => [$precision['errors'], $afterFineSP['custom_unit_price_tax_incl'], $afterFineSP['total_price_tax_incl'], $afterFineSP['unit_price_tax_incl']],
            'rest' => [$precisionRest, $afterFineSPr['custom_unit_price_tax_incl'], $afterFineSPr['total_price_tax_incl']],
        ],
        [
            'admin' => [[], '12.34500000', '24.69000000', '12.34500000'],
            'rest' => [$noThrow, '9.99900000', '20.00000000'],
        ]);

    $atScale = $drive('saveOrderItem', $lines['SP'], $orderId, $popup($lines['SP'], $orderId, $plainId, 2, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '12.35',
    ]));
    $afterSP = $state($lines['SP']);
    $check('[W5b] …while an amount at the scale is stored as the very unit charged: 12.35, 2 x 12.35 = 24.70',
        [$atScale['errors'], $afterSP['custom_unit_price_tax_incl'], $afterSP['unit_price_tax_incl'], $afterSP['total_price_tax_incl']],
        [[], '12.35000000', '12.35000000', '24.70000000']);

    $beforeW5 = $state($lines['W']);
    $grammar = [
        'admin_exponent' => \count($drive('saveOrderItem', $lines['W'], $orderId, $popup($lines['W'], $orderId, $plainId, 3, [
            'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '1e1',
        ]))['errors']) > 0,
        'rest_exponent' => $rest('updateLine', $orderId, $lines['W'], ['custom_unit_price_tax_incl' => '1e1'])['code'],
    ];
    $check('[W6] "1e1" is not a written amount: refused at both doors (w10a-q2 "malformed numeric input")',
        $grammar, ['admin_exponent' => true, 'rest_exponent' => 400]);

    $filterNames = [];

    foreach (['int', 'float', 'uint'] as $word) {
        $answer = $drive('previewOrderItem', $lines['W'], $orderId, $popup($lines['W'], $orderId, $plainId, 3, [
            'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => $word,
        ]));
        $filterNames['set_' . $word] = $answer['emitted']['success'] ?? null;
    }

    $filterNames['manual_int'] = $drive('previewOrderItem', $lines['W'], $orderId, $popup($lines['W'], $orderId, $plainId, 3, [
        'custom_price_action' => 'clear', 'manual_discount_percent' => 'int',
    ]))['emitted']['success'] ?? null;
    $filterNames['saved'] = \count($drive('saveOrderItem', $lines['W'], $orderId, $popup($lines['W'], $orderId, $plainId, 3, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => 'int',
    ]))['errors']) > 0;

    $check('[W7] the words "int", "float" and "uint" are text, not a price of 0 (the post is read raw, never through a filter it names) — refused, nothing written',
        [$filterNames, $state($lines['W'])],
        [['set_int' => false, 'set_float' => false, 'set_uint' => false, 'manual_int' => false, 'saved' => true], $beforeW5]);

    // ══ [G5] THE CONFIGURATION'S OWN MESSAGES ARE TRANSLATED (A-R6) ══════════
    echo "[G5] a configuration refusal reaches the popup translated\n";

    $required = $drive('previewOrderItem', 0, $orderId, [
        'jform' => ['id' => 0, 'id_order' => $orderId, 'id_item' => $optionItemId, 'quantity' => 1],
        'custom_price_action' => 'leave', 'custom_unit_price_tax_incl' => '', 'manual_discount_percent' => '',
        // A select-rendered option posts its empty placeholder.
        'opt' => [$optionFieldId => ''],
    ]);
    $requiredMessage = (string) ($required['emitted']['message'] ?? '');
    $check('[G5] a new line missing a REQUIRED option is refused in words, naming the field — never the raw language key',
        [$required['emitted']['success'] ?? null, str_contains($requiredMessage, 'COM_ALFA_'), str_contains($requiredMessage, 'LE Colour')],
        [false, false, true]);

    // ══ [G5a]-[G5d] THE POPUP WORDS A CONFIGURATION REFUSAL FOR STAFF (w15-operator-wording B) ══
    // The storefront's sentences that speak to a shopper are said to the operator in the
    // order line's own words; a field plugin's sentence, and the invalid-selection one, stay
    // as they are. Expected texts are read from the catalogue FILES, never from Text::_().
    echo "[G5a] a configuration refusal is said to staff in the order line's words\n";

    $readCatalogue = static function (string $path): array {
        $ini = parse_ini_file($path, false, INI_SCANNER_RAW) ?: [];

        return array_map(static fn ($v): string => str_replace('\\"', '"', (string) $v), $ini);
    };
    $adminIni    = $readCatalogue(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini');
    $siteIni     = $readCatalogue(JPATH_SITE . '/language/en-GB/com_alfa.ini');
    $placeholder = static fn (string $text): int => preg_match_all('/%(\d+\$)?[sdfu]/', $text);
    $lineCount   = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id_order = " . $orderId)->loadResult();

    $requiredPost = [
        'jform' => ['id' => 0, 'id_order' => $orderId, 'id_item' => $optionItemId, 'quantity' => 1],
        'custom_price_action' => 'leave', 'custom_unit_price_tax_incl' => '', 'manual_discount_percent' => '',
        'opt' => [$optionFieldId => ''],
    ];
    $staffRequired = sprintf($adminIni['COM_ALFA_ORDER_ITEM_ERROR_FIELD_REQUIRED'] ?? '<missing>', 'LE Colour');
    $linesBefore   = $lineCount();
    $requiredSaid  = $drive('previewOrderItem', 0, $orderId, $requiredPost);
    $requiredSaved = $drive('saveOrderItem', 0, $orderId, $requiredPost);

    $check('[G5a] ★ a missing REQUIRED option is said to staff: "Choose a value for <field> for this line." in the preview and, escaped, on save, with nothing written; the key is the admin catalogue\'s alone and takes the storefront key\'s parameters',
        [
            'preview' => (string) ($requiredSaid['emitted']['message'] ?? ''),
            'save'    => $requiredSaved['errors'],
            'written' => $lineCount() - $linesBefore,
            'key'     => [
                isset($adminIni['COM_ALFA_ORDER_ITEM_ERROR_FIELD_REQUIRED']),
                isset($siteIni['COM_ALFA_ORDER_ITEM_ERROR_FIELD_REQUIRED']),
                $placeholder($adminIni['COM_ALFA_ORDER_ITEM_ERROR_FIELD_REQUIRED'] ?? '') === $placeholder($siteIni['COM_ALFA_CART_FIELD_REQUIRED'] ?? '-'),
            ],
        ],
        [
            'preview' => $staffRequired,
            'save'    => [htmlspecialchars($staffRequired, ENT_QUOTES, 'UTF-8')],
            'written' => 0,
            'key'     => [true, false, true],
        ]);

    // No sel, and an empty option: the configuration is posted (so the display default
    // resolves a combination) while the product's one dimension is left unanswered.
    $variantPost = [
        'jform' => ['id' => 0, 'id_order' => $orderId, 'id_item' => $variantId, 'quantity' => 1],
        'custom_price_action' => 'leave', 'custom_unit_price_tax_incl' => '', 'manual_discount_percent' => '',
        'opt' => [''],
    ];
    $staffOptions = $adminIni['COM_ALFA_ORDER_ITEM_ERROR_CHOOSE_OPTIONS'] ?? '<missing>';
    $linesBefore  = $lineCount();
    $optionsSaid  = $drive('previewOrderItem', 0, $orderId, $variantPost);
    $optionsSaved = $drive('saveOrderItem', 0, $orderId, $variantPost);

    $check('[G5b] ★ a variant line whose options were not chosen is said to staff: "Choose the product\'s options first." in the preview and, escaped, on save, with nothing written',
        [
            'preview' => (string) ($optionsSaid['emitted']['message'] ?? ''),
            'save'    => $optionsSaved['errors'],
            'written' => $lineCount() - $linesBefore,
        ],
        [
            'preview' => $staffOptions,
            'save'    => [htmlspecialchars($staffOptions, ENT_QUOTES, 'UTF-8')],
            'written' => 0,
        ]);

    // The popup's own catalogue order: the storefront's, then the admin's over it.
    $app->getLanguage()->load('com_alfa', JPATH_SITE);
    $app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);

    try {
        $wording = (new \ReflectionClassConstant(\Alfa\Component\Alfa\Administrator\Model\OrderModel::class, 'OPERATOR_CONFIGURATION_WORDING'))->getValue();
        $plugin  = \Alfa\Component\Alfa\Administrator\Helper\ItemConfigurationHelper::refusalText(
            refusal: ['key' => null, 'params' => [], 'text' => 'A <b>plugin</b> sentence'],
            wording: $wording,
        );
        $invalid = \Alfa\Component\Alfa\Administrator\Helper\ItemConfigurationHelper::refusalText(
            refusal: ['key' => 'COM_ALFA_CART_INVALID_SELECTION', 'params' => [], 'text' => null],
            wording: $wording,
        );
    } catch (\Throwable $e) {
        [$wording, $plugin, $invalid] = ['<' . $e::class . ': ' . $e->getMessage() . '>', null, null];
    }

    $check('[G5c] the three keys that speak to a shopper are the only ones reworded; a field plugin\'s own sentence and the invalid-selection sentence reach the operator as written',
        ['wording' => $wording, 'plugin' => $plugin, 'invalid' => $invalid],
        [
            'wording' => [
                'COM_ALFA_CART_FIELD_REQUIRED' => 'COM_ALFA_ORDER_ITEM_ERROR_FIELD_REQUIRED',
                'COM_ALFA_CART_CHOOSE_OPTIONS' => 'COM_ALFA_ORDER_ITEM_ERROR_CHOOSE_OPTIONS',
                'COM_ALFA_CART_FIELD_TAKES_NO_COMPOSITION' => 'COM_ALFA_ORDER_ITEM_ERROR_FIELD_TAKES_NO_COMPOSITION',
            ],
            'plugin'  => 'A <b>plugin</b> sentence',
            'invalid' => $siteIni['COM_ALFA_CART_INVALID_SELECTION'] ?? '<missing>',
        ]);

    // [G5d] A composition for a field that takes none: posted beside the chosen colour it is
    // refused by the configuration's check, sent as a file only by the save's preparation of
    // the compositions. Both are said to staff in the order line's words, never the
    // storefront's sentence that asks a shopper to add the item again.
    $compositionPost = [
        'jform' => ['id' => 0, 'id_order' => $orderId, 'id_item' => $optionItemId, 'quantity' => 1, 'itemfields_payload' => [$optionFieldId => '{"text":"G5d"}']],
        'custom_price_action' => 'leave', 'custom_unit_price_tax_incl' => '', 'manual_discount_percent' => '',
        'opt' => [$optionFieldId => (string) $optionValues['red']],
    ];
    $filePost = $compositionPost;
    unset($filePost['jform']['itemfields_payload']);
    $fileUpload = [
        'name' => [$optionFieldId => ['0_0' => 'art.png']], 'type' => [$optionFieldId => ['0_0' => 'image/png']],
        'tmp_name' => [$optionFieldId => ['0_0' => '/nonexistent/le-g5d-' . $run]], 'error' => [$optionFieldId => ['0_0' => UPLOAD_ERR_OK]],
        'size' => [$optionFieldId => ['0_0' => 10]],
    ];
    $staffComposition = sprintf($adminIni['COM_ALFA_ORDER_ITEM_ERROR_FIELD_TAKES_NO_COMPOSITION'] ?? '<missing>', 'LE Colour');
    $linesBefore      = $lineCount();
    $compositionSaid  = $drive('previewOrderItem', 0, $orderId, $compositionPost);
    $compositionSaved = $drive('saveOrderItem', 0, $orderId, $compositionPost);
    $fileSaved        = $drive('saveOrderItem', 0, $orderId, $filePost, null, $fileUpload);

    $check('[G5d] ★ a composition for a field that takes none is said to staff in the order line\'s words, in the preview and on save, posted beside the choice or sent as a file, with nothing written; the key is the admin catalogue\'s alone and takes the storefront key\'s parameters',
        [
            'preview' => (string) ($compositionSaid['emitted']['message'] ?? ''),
            'save'    => $compositionSaved['errors'],
            'file'    => $fileSaved['errors'],
            'written' => $lineCount() - $linesBefore,
            'key'     => [
                isset($adminIni['COM_ALFA_ORDER_ITEM_ERROR_FIELD_TAKES_NO_COMPOSITION']),
                isset($siteIni['COM_ALFA_ORDER_ITEM_ERROR_FIELD_TAKES_NO_COMPOSITION']),
                $placeholder($adminIni['COM_ALFA_ORDER_ITEM_ERROR_FIELD_TAKES_NO_COMPOSITION'] ?? '') === $placeholder($siteIni['COM_ALFA_CART_FIELD_TAKES_NO_COMPOSITION'] ?? '-'),
            ],
        ],
        [
            'preview' => $staffComposition,
            'save'    => [htmlspecialchars($staffComposition, ENT_QUOTES, 'UTF-8')],
            'file'    => [htmlspecialchars($staffComposition, ENT_QUOTES, 'UTF-8')],
            'written' => 0,
            'key'     => [true, false, true],
        ]);

    // ══ [RO] A NEW LINE IS CHECKED AS ADD-TO-CART CHECKS IT (w15-new-line-required-options B) ══
    // "In the new-line branch with nothing posted, call ItemConfigurationHelper::
    // validate, as the posted branch already does … The popup and REST both reach
    // this branch, so one change covers both doors. No new API field."
    echo "[RO] a new line missing a required option is refused at both doors, never priced as the bare product\n";

    $roCount = static fn (): int => (int) $other->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadResult();
    // A buttons field posts nothing at all before a pick: no sel, opt or conf key.
    $noOptionPost = [
        'jform' => ['id' => 0, 'id_order' => $orderId, 'id_item' => $optionItemId, 'quantity' => 1],
        'custom_price_action' => 'leave', 'custom_unit_price_tax_incl' => '', 'manual_discount_percent' => '',
    ];
    $countRO1 = $roCount();
    $roPreview = $drive('previewOrderItem', 0, $orderId, $noOptionPost);
    $roSave = $drive('saveOrderItem', 0, $orderId, $noOptionPost);
    $roMessages = [(string) ($roPreview['emitted']['message'] ?? ''), implode(' ', $roSave['errors'])];
    $check('[RO1] a new popup line of a product with a REQUIRED option, posting no option at all: the preview and the save refuse it in words naming the field, and no line is written',
        [
            'preview' => $roPreview['emitted']['success'] ?? null,
            'named' => array_map(static fn (string $message): bool => str_contains($message, 'LE Colour'), $roMessages),
            'key' => array_map(static fn (string $message): bool => str_contains($message, 'COM_ALFA_'), $roMessages),
            'written' => $roCount() - $countRO1,
        ],
        ['preview' => false, 'named' => [true, true], 'key' => [false, false], 'written' => 0]);

    $countRO2 = $roCount();
    $roRest = $rest('addLine', $orderId, 0, ['id_item' => $optionItemId, 'quantity' => 1]);
    $check('[RO2] REST addLine of the same product (the body carries no options) is refused with a 409 naming the field, and no line is written',
        [$roRest['code'], str_contains($roRest['message'], 'LE Colour'), $roCount() - $countRO2], [409, true, 0]);

    // What the API dispatcher loads: the administrator catalogue only. addLine
    // must load the storefront catalogue itself, or the storefront-only
    // COM_ALFA_CART_INVALID_SELECTION would reach a client as a raw key.
    $countRO3 = $roCount();
    $leanLanguage = new \Joomla\CMS\Language\Language('en-GB');
    $leanLanguage->load('com_alfa', JPATH_ADMINISTRATOR);
    [$keptLanguage, $keptFactoryLanguage] = [$app->getLanguage(), Factory::$language];

    try {
        $app->loadLanguage($leanLanguage);
        Factory::$language = $leanLanguage;
        $roLean = $rest('addLine', $orderId, 0, ['id_item' => $optionItemId, 'quantity' => 1]);
        $roLeanFacts = [
            'code' => $roLean['code'],
            'named' => str_contains($roLean['message'], 'LE Colour'),
            'key' => str_contains($roLean['message'], 'COM_ALFA_'),
            'invalid_worded' => \Joomla\CMS\Language\Text::_('COM_ALFA_CART_INVALID_SELECTION') !== 'COM_ALFA_CART_INVALID_SELECTION',
            'written' => $roCount() - $countRO3,
        ];
    } finally {
        $app->loadLanguage($keptLanguage);
        Factory::$language = $keptFactoryLanguage;
    }

    $check('[RO3] …with only the administrator catalogue loaded, as the API dispatcher loads it, the refusal is still in words, and the storefront-only COM_ALFA_CART_INVALID_SELECTION reads as a sentence',
        $roLeanFacts, ['code' => 409, 'named' => true, 'key' => false, 'invalid_worded' => true, 'written' => 0]);

    $g6Before = array_map('intval', $other->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadColumn() ?: []);
    $g6 = $rest('addLine', $orderId, 0, ['id_item' => $plainId, 'quantity' => 1]);
    $g6New = array_values(array_diff(array_map('intval', $other->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadColumn() ?: []), $g6Before));
    $check('[G6] a plain line added through REST, and the popup\'s new plain line ([F1]), store id_combination NULL (w15-new-line-required-options B, a confirmed REST change)',
        [$g6, \count($g6New), $g6New !== [] ? $row($g6New[0])['id_combination'] : 'x', \array_key_exists('id_combination', $newest) ? $newest['id_combination'] : 'x'],
        [$noThrow, 1, null, null]);

    // ══ [FR] A CUSTOM UNIT RATE FINER THAN THE CURRENCY (w15-custom-price-finer-than-scale) ══
    // "A custom unit rate may use precision finer than the currency's settlement
    // scale … authoritative unit rate × authoritative quantity → calculate with
    // full supported precision → round the authoritative whole-line monetary
    // result once … 0.125 × 1000 = EUR 125.00 must be representable … preserve/
    // display the authoritative entered unit-rate precision where the rate
    // itself is shown." With it, the w19 C leg (a quantity edit re-extends the
    // rate) and w17 Part 2's gross twin [P2d]. Its own order, so no total
    // another arm reads moves. [FR11] runs before [FR8], which issues documents.
    echo "[FR] a unit rate finer than the currency: stored as entered, charged once, shown at its own precision\n";

    $fineCurrency = Currency::getDefault();
    /** formatRate()/format() of the shop currency; a missing method is a failed leg, never a fatal. */
    $rateOf = static function (string $rate) use ($fineCurrency): string {
        try {
            return $fineCurrency->formatRate(rate: $rate);
        } catch (\Throwable $e) {
            return 'threw: ' . $e->getMessage();
        }
    };
    $moneyText = static fn (float $amount): string => $fineCurrency->format(amount: $amount);

    $fineSpecs = [
        'FR'   => $line($plainId, 2, $flat(2000, 1613), 'Fine rate line ' . $run),
        'FRr'  => $line($plainId, 2, $flat(2000, 1613), 'Fine rate line ' . $run),
        'FQ'   => $line($plainId, 2, $flat(2000, 1613), 'Fine quantity line ' . $run),
        'FQr'  => $line($plainId, 2, $flat(2000, 1613), 'Fine quantity line ' . $run),
        'FM'   => $line($plainId, 2, $flat(2000, 1613), 'Fine quantity line ' . $run),
        'FMr'  => $line($plainId, 2, $flat(2000, 1613), 'Fine quantity line ' . $run),
        'FB'   => $line($plainId, 2, $flat(2000, 1613), 'Fine boundary line ' . $run),
        'FA'   => $line($plainId, 2, $flat(2000, 1613), 'Fine at-scale line ' . $run),
        // A line placed before this lane (a NULL pair) at a finer rate.
        'FL'   => $line($plainId, 1000, [1550000, 1250000, 1550000, 1250000, 12500, 10081], 'Fine legacy line ' . $run, 0.125),
        'P2G'  => $line($plainId, 3, [1001, 807, 1001, 807, 1000, 806], 'Part two gross line ' . $run),
        'P2Gr' => $line($plainId, 3, [1001, 807, 1001, 807, 1000, 806], 'Part two gross line ' . $run),
    ];
    $placedF = OrderCreator::create(draft: $orderDraft(array_values($fineSpecs)));
    $orderF = (int) $placedF->orderId;
    $created['orders'][] = FixtureIds::id('alfa_orders', $orderF);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $orderF)->execute();
    $fl = array_combine(array_keys($fineSpecs), array_map('intval', $placedF->lineIds));
    $storeAsStated($fineSpecs, $placedF->lineIds);
    $unitsOfState = static fn (array $lineState): array => [$lineState['unit_price_tax_incl'], $lineState['unit_price_tax_excl']];

    $fr1Post = $popup($fl['FR'], $orderF, $plainId, 1000, ['custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '0.125']);
    $fr2 = $drive('previewOrderItem', $fl['FR'], $orderF, $fr1Post);
    $fr1 = $drive('saveOrderItem', $fl['FR'], $orderF, $fr1Post);
    $fr1r = $rest('updateLine', $orderF, $fl['FRr'], ['quantity' => 1000, 'custom_unit_price_tax_incl' => 0.125]);
    $afterFR = $state($fl['FR']);
    $check('[FR1] Set 0.125 at 1000: the rate is stored as entered, the line is 0.125 x 1000 = 125.00, rounded once (net 100.81), the pair the same; the gross unit IS the rate and the net unit is 100.81 / 1000 at eight decimals; REST stores the identical row',
        [
            'errors' => $fr1['errors'], 'rest' => $fr1r, 'custom' => $afterFR['custom_unit_price_tax_incl'],
            'total' => [$afterFR['total_price_tax_incl'], $afterFR['total_price_tax_excl']],
            'pair' => [$afterFR['custom_total_tax_incl'], $afterFR['custom_total_tax_excl']],
            'units' => $unitsOfState($afterFR), 'twin' => $state($fl['FRr']) === $afterFR,
        ],
        [
            'errors' => [], 'rest' => $noThrow, 'custom' => '0.12500000',
            'total' => ['125.00000000', '100.81000000'],
            'pair' => ['125.00000000', '100.81000000'],
            'units' => ['0.12500000', '0.10081000'], 'twin' => true,
        ]);

    $fr2Display = (array) ($fr2['emitted']['display'] ?? []);
    $fr2Columns = (array) ($fr2['emitted']['columns'] ?? []);
    $committedFR = $row($fl['FR']);
    $fr2Diff = [];

    foreach ($fr2Columns as $column => $value) {
        if ($normal($value) !== $normal(\array_key_exists($column, $committedFR) ? $committedFR[$column] : '(missing)')) {
            $fr2Diff[$column] = [$normal($value), $normal(\array_key_exists($column, $committedFR) ? $committedFR[$column] : '(missing)')];
        }
    }

    $check('[FR2] the dry run of that post, run before the save, shows the rate and the unit at their own precision and the total at the currency\'s, and names exactly what the save wrote',
        [
            'success' => $fr2['emitted']['success'] ?? null,
            'shown' => [$fr2Display['custom_unit_price_tax_incl'] ?? null, $fr2Display['unit_price_tax_incl'] ?? null, $fr2Display['total_price_tax_incl'] ?? null],
            'answered' => $fr2Columns !== [], 'diff' => $fr2Diff,
        ],
        ['success' => true, 'shown' => [$rateOf('0.125'), $rateOf('0.125'), $moneyText(125.00)], 'answered' => true, 'diff' => []]);

    $beforeFB = $state($fl['FB']);
    $fbPopup = $drive('saveOrderItem', $fl['FB'], $orderF, $popup($fl['FB'], $orderF, $plainId, 2, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '0.123456789',
    ]));
    $fbRest = [];

    foreach (['nine_places' => 0.123456789, 'fifteen_digits' => 1234567.12345678, 'float_sum' => 0.1 + 0.2] as $case => $value) {
        $answer = $rest('updateLine', $orderF, $fl['FB'], ['custom_unit_price_tax_incl' => $value]);
        $fbRest[$case] = [$answer['code'], str_contains($answer['message'], 'custom_unit_price_tax_incl')];
    }

    $refusedFB = $state($fl['FB']);
    $fbBoundary = $drive('saveOrderItem', $fl['FB'], $orderF, $popup($fl['FB'], $orderF, $plainId, 2, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '123456.12345678',
    ]));
    $check('[FR3] a rate beyond Alfa\'s precision is refused at both doors and nothing is written: popup 0.123456789 (in words: at most 8 decimal places), REST 0.123456789, 1234567.12345678 and 0.1 + 0.2 (400 naming the field); the boundary 123456.12345678 is stored exactly and charged once, 2 x it = 246912.25',
        [
            'popup' => str_contains(implode(' ', $fbPopup['errors']), 'at most 8 decimal places'),
            'rest' => $fbRest,
            'unwritten' => $refusedFB === $beforeFB,
            'boundary' => [$fbBoundary['errors'], (string) ($row($fl['FB'])['custom_unit_price_tax_incl'] ?? ''), $state($fl['FB'])['total_price_tax_incl']],
        ],
        [
            'popup' => true,
            'rest' => array_fill_keys(['nine_places', 'fifteen_digits', 'float_sum'], [400, true]),
            'unwritten' => true,
            'boundary' => [[], '123456.12345678', '246912.25000000'],
        ]);

    $fr3b = $rest('updateLine', $orderF, $fl['FB'], ['quantity' => 1000, 'custom_unit_price_tax_incl' => 0.00001]);
    $afterFR3b = $state($fl['FB']);
    $check('[FR3b] REST 0.00001, a float whose shortest text is 1.0E-5, is the rate 0.00001: at 1000 the line is 0.01',
        [$fr3b, $afterFR3b['custom_unit_price_tax_incl'], $afterFR3b['total_price_tax_incl']], [$noThrow, '0.00001000', '0.01000000']);

    // THE SET BOX ROUND-TRIPS THE RATE ALFA STORED (ORDERLINE fix pass,
    // review-rulings F1). FB now holds 0.00001, a value PHP prints as 1.0E-5;
    // the popup fills the Set amount with the canonical text, and choosing Set
    // without retyping posts that text back, accepted, the line unchanged.
    $fbHtml = $renderPopup($fl['FB'], $orderF);
    $fbBox = '(no box)';

    if (preg_match('/<input[^>]*name="custom_unit_price_tax_incl"[^>]*>/', $fbHtml, $fbTag) === 1 && preg_match('/\svalue="([^"]*)"/', $fbTag[0], $fbValue) === 1) {
        $fbBox = html_entity_decode($fbValue[1], ENT_QUOTES, 'UTF-8');
    }

    $fbResave = $drive('saveOrderItem', $fl['FB'], $orderF, $withPost($renderedPost($fl['FB'], $orderF), [], [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => $fbBox,
    ]));
    $check('[FR3c] a stored rate below 0.0001 opens in the Set box as a plain decimal, 0.00001 (never 1.0E-5), and choosing Set without retyping re-posts it, accepted, the line unchanged',
        ['box' => $fbBox, 'errors' => $fbResave['errors'], 'unchanged' => $state($fl['FB']) === $afterFR3b],
        ['box' => '0.00001', 'errors' => [], 'unchanged' => true]);

    $fq = $drive('saveOrderItem', $fl['FQ'], $orderF, $popup($fl['FQ'], $orderF, $plainId, 3, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '0.125',
    ]));
    $fqr = $rest('updateLine', $orderF, $fl['FQr'], ['quantity' => 3, 'custom_unit_price_tax_incl' => 0.125]);
    $afterFQ = $state($fl['FQ']);
    // RE-AUTHORED 2026-12-04 (build 54, FR4a): the stated rate is measured on
    // the exact line, 0.125 x 3 = 0.375 of 46.50, as the cart measures it:
    // 99.19, the same rate FR4b re-derives at 1000. The 99.18 it read was the
    // saving worked back from the 0.38 rounded to cents.
    $check('[FR4a] Set 0.125 at 3: 0.38 / 0.31 once, base 46.50 / 37.50 (today\'s 12.50 net x 3), saving 46.12 / 37.19 (99.19%, the rate on 0.375 exactly, as at 1000), the gross unit the rate and the net unit 0.31 / 3 at eight decimals, and the exact piece kept beside the cents, 15.50 before any discount and 0.125 charged; REST stores the identical row',
        [
            'errors' => $fq['errors'], 'rest' => $fqr,
            'total' => [$afterFQ['total_price_tax_incl'], $afterFQ['total_price_tax_excl']],
            'pair' => [$afterFQ['custom_total_tax_incl'], $afterFQ['custom_total_tax_excl']],
            'base' => [$afterFQ['base_total_tax_incl'], $afterFQ['base_total_tax_excl']],
            'saving' => [$afterFQ['discount_amount_tax_incl'], $afterFQ['discount_amount_tax_excl'], $afterFQ['discount_percent']],
            'exact' => [$afterFQ['exact_base_unit_tax_incl'], $afterFQ['exact_final_unit_tax_incl']],
            'units' => $unitsOfState($afterFQ), 'twin' => $state($fl['FQr']) === $afterFQ,
        ],
        [
            'errors' => [], 'rest' => $noThrow,
            'total' => ['0.38000000', '0.31000000'],
            'pair' => ['0.38000000', '0.31000000'],
            'base' => ['46.50000000', '37.50000000'],
            'saving' => ['46.12000000', '37.19000000', '99.19000000'],
            'exact' => ['15.50000000', '0.12500000'],
            'units' => ['0.12500000', '0.10333333'], 'twin' => true,
        ]);

    $fq1000 = $drive('saveOrderItem', $fl['FQ'], $orderF, $popup($fl['FQ'], $orderF, $plainId, 1000));
    $fq1000r = $rest('updateLine', $orderF, $fl['FQr'], ['quantity' => 1000]);
    $fr4bRow = $state($fl['FQ']);
    $check('[FR4b] Leave 3 -> 1000 re-extends the rate (w19-custom-rate-quantity-edit-gross C): 0.125 x 1000 = 125.00 once, split at the frozen 24%, 100.81 (VAT 24.19), the pair the same; base 15500.00 / 12500.00 its own rescaled; saving base - final 15375.00 / 12399.19 and the stated rate re-derived, 99.19, on the exact piece the line keeps, 15.50 and 0.125 as at 3; the gross unit the rate, the net unit 0.10081, never the rescaled 126.67 / 103.33; both doors identical',
        [
            'errors' => $fq1000['errors'], 'rest' => $fq1000r,
            'total' => [$fr4bRow['total_price_tax_incl'], $fr4bRow['total_price_tax_excl']],
            'pair' => [$fr4bRow['custom_total_tax_incl'], $fr4bRow['custom_total_tax_excl']],
            'base' => [$fr4bRow['base_total_tax_incl'], $fr4bRow['base_total_tax_excl']],
            'saving' => [$fr4bRow['discount_amount_tax_incl'], $fr4bRow['discount_amount_tax_excl'], $fr4bRow['discount_percent']],
            'units' => $unitsOfState($fr4bRow), 'custom' => $fr4bRow['custom_unit_price_tax_incl'],
            'exact' => [$fr4bRow['exact_base_unit_tax_incl'], $fr4bRow['exact_final_unit_tax_incl']],
            'twin' => $state($fl['FQr']) === $fr4bRow,
        ],
        [
            'errors' => [], 'rest' => $noThrow,
            'total' => ['125.00000000', '100.81000000'],
            'pair' => ['125.00000000', '100.81000000'],
            'base' => ['15500.00000000', '12500.00000000'],
            'saving' => ['15375.00000000', '12399.19000000', '99.19000000'],
            'units' => ['0.12500000', '0.10081000'], 'custom' => '0.12500000',
            'exact' => ['15.50000000', '0.12500000'],
            'twin' => true,
        ]);

    $fm = $drive('saveOrderItem', $fl['FM'], $orderF, $popup($fl['FM'], $orderF, $plainId, 3, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '0.125',
        'manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $fmr = $rest('updateLine', $orderF, $fl['FMr'], [
        'quantity' => 3, 'custom_unit_price_tax_incl' => 0.125, 'manual_discount_percent' => 10, 'manual_discount_scope' => 'apply_to_custom_price',
    ]);
    $setFM = $state($fl['FM']);
    $fm1000 = $drive('saveOrderItem', $fl['FM'], $orderF, $popup($fl['FM'], $orderF, $plainId, 1000));
    $fm1000r = $rest('updateLine', $orderF, $fl['FMr'], ['quantity' => 1000]);
    $leaveFM = $state($fl['FM']);
    $leaveFMTwin = $state($fl['FMr']) === $leaveFM;
    $fmOff = $drive('saveOrderItem', $fl['FM'], $orderF, $popup($fl['FM'], $orderF, $plainId, 1000, ['manual_discount_percent' => '0']));
    $fmOffr = $rest('updateLine', $orderF, $fl['FMr'], ['manual_discount_percent' => 0]);
    $offFM = $state($fl['FM']);
    $moneyKeys = array_flip(['unit_price_tax_incl', 'unit_price_tax_excl', 'original_product_price', 'base_total_tax_excl', 'base_total_tax_incl',
        'reference_total_tax_excl', 'reference_total_tax_incl', 'total_price_tax_excl', 'total_price_tax_incl', 'discount_percent',
        'discount_amount_tax_excl', 'discount_amount_tax_incl', 'custom_unit_price_tax_incl', 'custom_total_tax_excl', 'custom_total_tax_incl']);
    // RE-AUTHORED 2026-10-05 (unit F fix pass, review B3; owner ruling w28
    // model G): the Set at 3 is freshly priced, and its cut now comes off the
    // gross with the net the split of what is left: 0.38 less 0.04 = 0.34, and
    // 0.34 / 1.24 = 0.27 (its net was cut on its own: 0.31 less 0.03 = 0.28).
    $check('[FR4d] with a 10% cut on the custom price (set at 3: 0.34 / 0.27, 99.27%), Leave 3 -> 1000 cuts the re-extended pair: 112.50 / 90.73 off 125.00 / 100.81, saving 15387.50 / 12409.27 (99.27%), units 0.1125 / 0.09073; the cut off at 1000 returns 125.00 / 100.81 at the rate (99.19%), and the money row then IS the row of the line that never had the cut ([FR4b]); both doors identical at each step',
        [
            'errors' => [$fm['errors'], $fm1000['errors'], $fmOff['errors']], 'rest' => [$fmr, $fm1000r, $fmOffr],
            'set' => [$setFM['total_price_tax_incl'], $setFM['total_price_tax_excl'], $setFM['discount_percent']],
            'leave' => [$leaveFM['total_price_tax_incl'], $leaveFM['total_price_tax_excl'], [$leaveFM['custom_total_tax_incl'], $leaveFM['custom_total_tax_excl']],
                [$leaveFM['base_total_tax_incl'], $leaveFM['base_total_tax_excl']],
                [$leaveFM['discount_amount_tax_incl'], $leaveFM['discount_amount_tax_excl'], $leaveFM['discount_percent']], $unitsOfState($leaveFM)],
            'off' => [$offFM['total_price_tax_incl'], $offFM['total_price_tax_excl'], $offFM['unit_price_tax_incl'], $offFM['discount_percent']],
            'restored' => array_intersect_key($offFM, $moneyKeys) === array_intersect_key($fr4bRow, $moneyKeys),
            'twins' => [$leaveFMTwin, $state($fl['FMr']) === $offFM],
        ],
        [
            'errors' => [[], [], []], 'rest' => [$noThrow, $noThrow, $noThrow],
            'set' => ['0.34000000', '0.27000000', '99.27000000'],
            'leave' => ['112.50000000', '90.73000000', ['125.00000000', '100.81000000'], ['15500.00000000', '12500.00000000'],
                ['15387.50000000', '12409.27000000', '99.27000000'], ['0.11250000', '0.09073000']],
            'off' => ['125.00000000', '100.81000000', '0.12500000', '99.19000000'],
            'restored' => true,
            'twins' => [true, true],
        ]);

    // w17 Part 2 in the GROSS space, at the currency's scale: base and final
    // round to the same 6.67, so base - final is 0.00 where the rescaled stored
    // saving would be 0.01. RE-AUTHORED 2026-10-05 (unit F): each net is the
    // split of its gross at the stored 24%, so base and final are both
    // 6.67 / 5.38 and the net saving is 0.00 too (the final net was 8.06 x 2 / 3
    // = 5.37, a net saving of 0.01 beside a gross saving of 0.00).
    $p2g = $drive('saveOrderItem', $fl['P2G'], $orderF, $popup($fl['P2G'], $orderF, $plainId, 2));
    $p2gr = $rest('updateLine', $orderF, $fl['P2Gr'], ['quantity' => 2]);
    $afterP2G = $state($fl['P2G']);
    $check('[P2d] a quantity edit 3 -> 2 stores the saving as base − final in both spaces: base 6.67 / 5.38, final 6.67 / 5.38 (each net the split of its gross), saving 0.00 / 0.00, the stated 0.10% carried; both doors identical (w17 Part 2)',
        [
            'errors' => $p2g['errors'], 'rest' => $p2gr,
            'base' => [$afterP2G['base_total_tax_incl'], $afterP2G['base_total_tax_excl']],
            'final' => [$afterP2G['total_price_tax_incl'], $afterP2G['total_price_tax_excl']],
            'saving' => [$afterP2G['discount_amount_tax_incl'], $afterP2G['discount_amount_tax_excl'], $afterP2G['discount_percent']],
            'twin' => $state($fl['P2Gr']) === $afterP2G,
        ],
        [
            'errors' => [], 'rest' => $noThrow,
            'base' => ['6.67000000', '5.38000000'],
            'final' => ['6.67000000', '5.38000000'],
            'saving' => ['0.00000000', '0.00000000', '0.10000000'],
            'twin' => true,
        ]);

    $frHtml = $renderPopup($fl['FR'], $orderF);
    $amountInput = preg_match('/<input[^>]*name="custom_unit_price_tax_incl"[^>]*>/', $frHtml, $amountTag) === 1 ? $amountTag[0] : '';
    $escapedRate = static fn (string $rate): string => htmlspecialchars($rateOf($rate), ENT_QUOTES, 'UTF-8');
    $check('[FR5] the popup of that line shows the rate as entered: the Set input holds 0.125 with an eight-decimal step, "Current custom price" and "This line now" show 0.125 and 0.10081 at their own precision, and 0.13 appears nowhere',
        [
            'value' => str_contains($amountInput, 'value="0.125"'),
            'step' => str_contains($amountInput, 'step="0.00000001"'),
            'current' => str_contains($frHtml, \Joomla\CMS\Language\Text::sprintf('COM_ALFA_ORDER_ITEM_CUSTOM_CURRENT', $escapedRate('0.125'))),
            'now' => [str_contains($frHtml, $escapedRate('0.125')), str_contains($frHtml, $escapedRate('0.10081'))],
            'rounded' => str_contains($frHtml, htmlspecialchars($moneyText(0.13), ENT_QUOTES, 'UTF-8')),
        ],
        ['value' => true, 'step' => true, 'current' => true, 'now' => [true, true], 'rounded' => false]);

    $frItem = null;

    foreach (OrderHelper::getOrderItems(orderId: $orderF) as $orderLine) {
        if ((int) $orderLine->id === $fl['FR']) {
            $frItem = $orderLine;
        }
    }

    $check('[FR6] the order screen\'s lines list reads the units at their own precision: 0.125 and 0.10081, and the template prints that text',
        [
            [$frItem->unit_price_tax_incl_formatted ?? '(missing)', $frItem->unit_price_tax_excl_formatted ?? '(missing)'],
            str_contains(SourceFile::code(path: JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/order/edit_order_items.php'), '$fieldName . \'_formatted\''),
        ],
        [[$rateOf('0.125'), $rateOf('0.10081')], true]);

    // THE ORDERS LIST (ORDERLINE fix pass, review-proofs F2, review-rulings F4):
    // its product panel reads every line's unit at its own precision, in the
    // order's currency, or as the number alone on an order with none (648 demo
    // orders have none); the template escapes both texts.
    $listedOrder = static function (int $orderId) use ($factory): ?object {
        $list = $factory->createModel('Orders', 'Administrator', ['ignore_request' => true]);
        $list->setState('filter.search', 'id:' . $orderId);
        $list->setState('list.limit', 5);

        foreach ($list->getItems() ?: [] as $listed) {
            if ((int) $listed->id === $orderId) {
                return $listed;
            }
        }

        return null;
    };
    $listedUnits = static function (?object $listed, int $lineId): array {
        foreach ((array) ($listed->_items ?? []) as $listedLine) {
            if ((int) $listedLine->id === $lineId) {
                return [$listedLine->unit_price_tax_incl_formatted ?? '(missing)', $listedLine->unit_price_tax_excl_formatted ?? '(missing)'];
            }
        }

        return ['(no line)', '(no line)'];
    };
    $listedFR = $listedOrder($orderF);
    $productsView = new class () {
        public $currentItem;

        public function escape($value): string
        {
            return htmlspecialchars((string) $value, ENT_COMPAT, 'UTF-8');
        }
    };
    $productsView->currentItem = $listedFR;
    ob_start();

    try {
        (function (): void {
            include JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/orders/default_products.php';
        })->call($productsView);
    } catch (\Throwable $e) {
        echo 'RENDER FAILED: ', $e->getMessage();
    } finally {
        $productsHtml = (string) ob_get_clean();
    }

    // Re-authored 2026-10-01 (w21-orders-without-currency A: "enforce
    // explicit mandatory order currency permanently and remove all runtime
    // fallback behaviour"). An order that names no currency showed its unit
    // as a bare number in the list, which reads as money in the shop's
    // currency; it now shows the notice in its place. The fixture is made to
    // name none with the value the schema still admits: 0, since the column
    // refuses NULL. Restored below, as before.
    $noCurrencyNotice = \Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrency::notice();
    $currencyOfF = (int) $db->setQuery("SELECT id_currency FROM `{$p}alfa_orders` WHERE id = " . $orderF)->loadResult();
    $db->setQuery("UPDATE `{$p}alfa_orders` SET id_currency = 0 WHERE id = " . $orderF)->execute();

    try {
        $noCurrencyUnits = $listedUnits($listedOrder($orderF), $fl['FR']);
    } finally {
        $db->setQuery("UPDATE `{$p}alfa_orders` SET id_currency = " . $currencyOfF . ' WHERE id = ' . $orderF)->execute();
    }

    $productsTemplate = SourceFile::code(path: JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/orders/default_products.php');
    $check('[OL1] the orders list shows the unit at its own precision: 0.125 and 0.10081 in the order\'s currency, the notice in their place on an order with no currency and never a bare number, and its product panel prints that text escaped',
        [
            'currency' => $listedUnits($listedFR, $fl['FR']),
            'no_currency' => $noCurrencyUnits,
            'printed' => str_contains($productsHtml, htmlspecialchars($rateOf('0.125'), ENT_COMPAT, 'UTF-8')),
            'escaped' => [
                str_contains($productsTemplate, '$this->escape($oi->unit_price_tax_incl_formatted)'),
                str_contains($productsTemplate, '$this->escape($oi->unit_price_tax_excl_formatted)'),
            ],
        ],
        [
            'currency' => [$rateOf('0.125'), $rateOf('0.10081')],
            'no_currency' => [$noCurrencyNotice, $noCurrencyNotice],
            'printed' => true,
            'escaped' => [true, true],
        ]);

    // FL, placed before this lane with a NULL pair: its manual cut is taken off
    // the rate x quantity rounded once, never the unit-first 0.13 x 1000.
    $flOn = $drive('saveOrderItem', $fl['FL'], $orderF, $popup($fl['FL'], $orderF, $plainId, 1000, [
        'manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $onFL = $state($fl['FL']);
    $flOff = $drive('saveOrderItem', $fl['FL'], $orderF, $popup($fl['FL'], $orderF, $plainId, 1000, [
        'manual_discount_percent' => '10.00', 'manual_discount_scope' => 'exclude_custom_price',
    ]));
    $offFL = $state($fl['FL']);
    $check('[FR9] a legacy line at 0.125 x 1000 with no pair: a 10% cut on the custom price comes off 125.00 / 100.81 once, 112.50 / 90.73 (unit 0.1125); the tick off returns 125.00 / 100.81 at the rate; the pair stays NULL',
        [
            'errors' => [$flOn['errors'], $flOff['errors']],
            'on' => [$onFL['total_price_tax_incl'], $onFL['total_price_tax_excl'], $onFL['unit_price_tax_incl']],
            'off' => [$offFL['total_price_tax_incl'], $offFL['total_price_tax_excl'], $offFL['unit_price_tax_incl']],
            'pair' => [$offFL['custom_total_tax_incl'], $offFL['custom_total_tax_excl']],
        ],
        [
            'errors' => [[], []],
            'on' => ['112.50000000', '90.73000000', '0.11250000'],
            'off' => ['125.00000000', '100.81000000', '0.12500000'],
            'pair' => [null, null],
        ]);

    // A LEGACY LINE PRICED UNIT-FIRST (ORDERLINE fix pass, review-rulings F2): a
    // rate finer than the currency placed before this lane charged 0.13 x 1000 =
    // 130.00 and stored that as its pair. The unit shows the rate only beside a
    // total that IS the rate times the quantity, rounded once, so every write at
    // its quantity shows 130.00 / 1000 = 0.13, never 0.125 beside 130.00. FY pins
    // the other half of the rule: while a manual cut applies to the custom price,
    // even one that rounds to nothing, the unit is whole line / quantity. Their
    // own order, so no other arm reads their units.
    $legacySpecs = [
        'FX' => $line($plainId, 1000, [1550000, 1250000, 1550000, 1250000, 13000, 10484], 'Fine unit-first line ' . $run, 0.125),
        'FY' => $line($plainId, 2, $flat(2000, 1613), 'Fine small cut line ' . $run),
    ];
    $placedX = OrderCreator::create(draft: $orderDraft(array_values($legacySpecs)));
    $orderX = (int) $placedX->orderId;
    $created['orders'][] = FixtureIds::id('alfa_orders', $orderX);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $orderX)->execute();
    $fx = array_combine(array_keys($legacySpecs), array_map('intval', $placedX->lineIds));
    $storeAsStated($legacySpecs, $placedX->lineIds);
    $db->setQuery("UPDATE `{$p}alfa_order_items` SET custom_total_tax_incl = 130.00, custom_total_tax_excl = 104.84 WHERE id = " . $fx['FX'])->execute();
    $moneyAndUnits = static fn (array $lineState): array => [$lineState['total_price_tax_incl'], $lineState['total_price_tax_excl'], $lineState['unit_price_tax_incl'], $lineState['unit_price_tax_excl']];

    $fxOpen = $drive('saveOrderItem', $fx['FX'], $orderX, $popup($fx['FX'], $orderX, $plainId, 1000, [
        'manual_discount_percent' => '10', 'manual_discount_scope' => 'exclude_custom_price',
    ]));
    $openFX = $state($fx['FX']);
    $fxOn = $drive('saveOrderItem', $fx['FX'], $orderX, $popup($fx['FX'], $orderX, $plainId, 1000, [
        'manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $onFX = $state($fx['FX']);
    $fxOff = $drive('saveOrderItem', $fx['FX'], $orderX, $popup($fx['FX'], $orderX, $plainId, 1000, [
        'manual_discount_percent' => '0', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $offFX = $state($fx['FX']);
    // RE-AUTHORED 2026-10-05 (unit F; INDEX-v2 3.2 F-2.1): a manual percentage on
    // a kept line comes off the gross and the net is the split of what is
    // left: 117.00 at the stored 24% is 94.35 (a net unit of 0.09435). It was
    // the net cut on its own, 104.84 - 10.48 = 94.36.
    $check('[FR9b] a legacy line charging 130.00 for 1000 at a rate of 0.125 shows 130.00 / 1000 = 0.13 as its unit on every write at its quantity: a manual 10 that leaves the custom price alone, 10 on it (117.00 / 94.35, its split at 24%, a unit of 0.117), then 0 back to its own 130.00; never the rate 0.125 beside 130.00',
        ['errors' => [$fxOpen['errors'], $fxOn['errors'], $fxOff['errors']], 'open' => $moneyAndUnits($openFX), 'on' => $moneyAndUnits($onFX), 'off' => $moneyAndUnits($offFX)],
        [
            'errors' => [[], [], []],
            'open' => ['130.00000000', '104.84000000', '0.13000000', '0.10484000'],
            'on' => ['117.00000000', '94.35000000', '0.11700000', '0.09435000'],
            'off' => ['130.00000000', '104.84000000', '0.13000000', '0.10484000'],
        ]);

    $fySet = $drive('saveOrderItem', $fx['FY'], $orderX, $popup($fx['FY'], $orderX, $plainId, 3, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '0.125',
        'manual_discount_percent' => '1', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $setFY = $state($fx['FY']);
    $fyOne = $drive('saveOrderItem', $fx['FY'], $orderX, $popup($fx['FY'], $orderX, $plainId, 1));
    $oneFY = $state($fx['FY']);
    $check('[FR9c] a 1% cut on the custom price that rounds to nothing still states whole line / quantity as the unit: Set 0.125 at 3 is 0.38 (a unit of 0.12666667), and Leave to 1 re-extends 0.125 x 1 = 0.13, cut 0.00, a unit of 0.13; never the rate 0.125 while a cut applies',
        ['errors' => [$fySet['errors'], $fyOne['errors']], 'set' => $moneyAndUnits($setFY), 'one' => $moneyAndUnits($oneFY)],
        [
            'errors' => [[], []],
            'set' => ['0.38000000', '0.31000000', '0.12666667', '0.10333333'],
            'one' => ['0.13000000', '0.10000000', '0.13000000', '0.10000000'],
        ]);

    $mailHtml = LayoutHelper::render('emails.partials.order_items', ['items' => OrderHelper::getOrderItems(orderId: $orderF)], JPATH_ADMINISTRATOR . '/components/com_alfa/layouts');
    $check('[FR7] the order email prints the unit at its own precision, 0.125, beside the total 125.00, and never a unit of 0.13',
        [
            str_contains($mailHtml, htmlspecialchars($rateOf('0.125'), ENT_COMPAT, 'UTF-8')),
            str_contains($mailHtml, htmlspecialchars($moneyText(125.00), ENT_COMPAT, 'UTF-8')),
            str_contains($mailHtml, '>' . htmlspecialchars($moneyText(0.13), ENT_COMPAT, 'UTF-8') . '<'),
        ],
        [true, true, false]);

    $fa = $drive('saveOrderItem', $fl['FA'], $orderF, $popup($fl['FA'], $orderF, $plainId, 2, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '12.35',
    ]));
    $apiLines = [];

    foreach ((array) ($factory->createModel('Order', 'Api', ['ignore_request' => true])->getApiItem(pk: $orderF)->lines ?? []) as $apiLine) {
        $apiLines[(int) $apiLine['id']] = $apiLine;
    }

    $apiFR = $apiLines[$fl['FR']] ?? [];
    $apiFA = $apiLines[$fl['FA']] ?? [];
    $check('[FR10] REST reads a finer rate back in the existing shape, the rate itself, formatted at its own precision, with no minor units (a rounded 13 would be the 0.13 the ruling forbids); a rate at the scale keeps its minor units',
        [
            'fa_errors' => $fa['errors'],
            'fr_custom' => $apiFR['custom_unit_price_tax_incl'] ?? '(missing)',
            'fr_unit' => $apiFR['unit_price_tax_incl'] ?? '(missing)',
            'fa_custom' => $apiFA['custom_unit_price_tax_incl'] ?? '(missing)',
        ],
        [
            'fa_errors' => [],
            // 2026-10-06 API-DECIMAL (owner ruling: published amounts are exact decimal strings): the amounts are text.
            'fr_custom' => ['amount' => '0.125', 'formatted' => $rateOf('0.125'), 'minor_units' => null],
            'fr_unit' => ['amount' => '0.125', 'formatted' => $rateOf('0.125'), 'minor_units' => null],
            'fa_custom' => ['amount' => '12.35', 'formatted' => $moneyText(12.35), 'minor_units' => 1235],
        ]);

    // [FR11] before [FR8]: a line with a document cannot be deleted.
    $fnBefore = array_map('intval', $other->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$orderF}")->loadColumn() ?: []);
    $fnAdded = $rest('addLine', $orderF, 0, ['id_item' => $plainId, 'quantity' => 1000, 'custom_unit_price_tax_incl' => 0.125]);
    $fnNew = array_values(array_diff(array_map('intval', $other->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$orderF}")->loadColumn() ?: []), $fnBefore));
    $fnId = $fnNew[0] ?? 0;
    $summaryOf = static fn (string $event): string => (string) $other->setQuery(
        "SELECT summary FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderF} AND event = " . $other->quote($event)
        . ' AND entity_id = ' . (int) $fnId . ' ORDER BY id DESC',
        0,
        1,
    )->loadResult();
    $addedSummary = $summaryOf('item.added');
    $deletedSummary = '';

    if ($fnId > 0) {
        $app->loadIdentity(new User($superId));

        try {
            $factory->createModel('Order', 'Administrator', ['ignore_request' => true])->deleteOrderItem(id: $fnId, orderId: $orderF);
        } finally {
            $app->loadIdentity(new User(0));
            $app->getMessageQueue(true);
        }

        $deletedSummary = $summaryOf('item.deleted');
    }

    $check('[FR11] the order history writes the rate as entered: "×1000 at 0.125" when the line is added through REST, and "price: 0.125" when it is deleted — never 0.13',
        [
            // Re-authored (copy-clean 2026-10-12, owner ruling): the history writes 'x1000 at 0.125' (ASCII x).
            'added' => [$fnAdded, \count($fnNew), str_contains($addedSummary, 'x1000 at 0.125'), str_contains($addedSummary, 'at 0.13')],
            'deleted' => [str_contains($deletedSummary, 'price: 0.125'), (int) $other->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id = " . (int) $fnId)->loadResult()],
        ],
        ['added' => [$noThrow, 1, true, false], 'deleted' => [true, 0]]);

    if (!DocumentHelper::isIssuerEnabled() || !isset($series)) {
        $skipped('[FR8]', 'documents_issuer is not com_alfa on this site');
    } else {
        $app->loadIdentity(new User($superId));
        $frLanguage = DocumentHelper::defaultLanguageTag();
        $frDocuments = [];
        $frIssued = '';

        try {
            foreach ([1, 2] as $frDocument) {
                $issuedFR = DocumentIssuer::issue(
                    draft: [
                        'doc_type' => DocumentHelper::TYPE_INVOICE, 'id_order' => $orderF, 'id_series' => (int) $series->id,
                        'language' => $frLanguage,
                        'lines' => OrderItemLines::buildSalesLines(
                            orderId: $orderF,
                            docType: DocumentHelper::TYPE_INVOICE,
                            picks: [$fl['FR'] => ['selected' => 1, 'quantity' => 500]],
                            language: $frLanguage,
                        ),
                    ],
                    manageTransaction: true,
                    applyStockEffect: false,
                );
                $created['documents'][] = FixtureIds::id('alfa_documents', (int) $issuedFR->id);
                $frDocuments[] = (int) $issuedFR->id;
            }
        } catch (\Throwable $e) {
            // A refused issue is this arm's failure, never the suite's.
            $frIssued = $e::class . ': ' . $e->getMessage();
        } finally {
            $app->loadIdentity(new User(0));
        }

        $docLine = static fn (int $documentId): array => (array) ($other->setQuery(
            "SELECT quantity, unit_price_tax_incl, unit_price_tax_excl, total_tax_incl, total_tax_excl FROM `{$p}alfa_document_items` WHERE id_document = " . $documentId,
        )->loadAssoc() ?: []);
        $docTaxes = static fn (int $documentId): array => (array) ($other->setQuery(
            "SELECT base_tax_excl, tax_amount FROM `{$p}alfa_document_taxes` WHERE id_document = " . $documentId,
        )->loadAssoc() ?: []);
        $firstDocument = $db->setQuery("SELECT * FROM `{$p}alfa_documents` WHERE id = " . (int) ($frDocuments[0] ?? 0))->loadObject();
        $printed = LayoutHelper::render('documents.partials.lines', [
            'lines' => $db->setQuery("SELECT * FROM `{$p}alfa_document_items` WHERE id_document = " . (int) ($frDocuments[0] ?? 0))->loadObjectList() ?: [],
            'document' => $firstDocument,
            'showPrices' => true,
        ], JPATH_ADMINISTRATOR . '/components/com_alfa/layouts');
        // A document prints its numbers with the decimal separator of its own language (DocumentRenderer::separators()):
        // 0,1008 on a Greek document, 0.1008 on an English one.
        $frPrints = static fn (string $figure): string => str_replace('.', DocumentRenderer::separators(document: $firstDocument)['decimal'], $figure);

        // RE-AUTHORED 2026-10-05 (unit F; INDEX-v2 3.2 F-1): a part document
        // allocates the line's gross cumulatively and its net is the split of
        // that cumulative gross at the line's stored 24%: the first states
        // 62.50 / 50.40 (VAT 12.10), the second the remainder 62.50 / 50.41
        // (VAT 12.09). It was each axis from the unit, 50.41 then 50.40.
        // RE-AUTHORED 2026-10-05 (unit L; INDEX-v2 3.3 L-6): a document line
        // prints the unit of its own total, under the shop's default (Auto) the
        // fewest decimals that give the line back: 50.40 over 500 is 0,1008. It
        // printed the order line's stored 0,10081, which times 500 is 50.405.
        $check('[FR8] two invoices of 500 each: the first freezes the rate and the net unit 0.10081 and states half the line, 62.50, with its split at 24%, 50.40; the second takes the remainder, 62.50 / 50.41; the tax rows 50.40 / 12.10 and 50.41 / 12.09; the first prints its own net per unit, 0,1008, never the order line\'s 0,10081 and never a two-decimal 0,10, in the separators of the document\'s language',
            [
                'issued' => $frIssued,
                'lines' => array_map($docLine, $frDocuments),
                'taxes' => array_map($docTaxes, $frDocuments),
                'printed' => [
                    str_contains($printed, '>' . $frPrints('0.1008') . '<'), str_contains($printed, $frPrints('50.40')),
                    str_contains($printed, '>' . $frPrints('0.10') . '<'), str_contains($printed, $frPrints('0.10081')),
                ],
            ],
            [
                'issued' => '',
                'lines' => [
                    ['quantity' => '500.00000000', 'unit_price_tax_incl' => '0.12500000', 'unit_price_tax_excl' => '0.10081000', 'total_tax_incl' => '62.50000000', 'total_tax_excl' => '50.40000000'],
                    ['quantity' => '500.00000000', 'unit_price_tax_incl' => '0.12500000', 'unit_price_tax_excl' => '0.10081000', 'total_tax_incl' => '62.50000000', 'total_tax_excl' => '50.41000000'],
                ],
                'taxes' => [
                    ['base_tax_excl' => '50.40000000', 'tax_amount' => '12.10000000'],
                    ['base_tax_excl' => '50.41000000', 'tax_amount' => '12.09000000'],
                ],
                'printed' => [true, true, false, false],
            ]);
    }

    // ══ [MT] THE MANUAL DISCOUNT IS THE LINE'S SETTING (lane A2) ══════════════
    // pass2::MONEY-12: "omitted → manual discount UNCHANGED; explicit positive →
    // set/change; explicit 0 → clear the manual discount" and its checks
    // "PATCH omitting discount_percent preserves the manual discount; explicit
    // zero clears only the manual discount". w10a-q4: the tick "is not UI-only
    // state", persisted beside the percentage it governs. Both are stored on
    // the line (manual_discount_percent, manual_discount_scope) and nothing is
    // inferred from the line's money.
    echo "[MT] a sent manual discount is the line's setting: omitted keeps it, a value sets it, 0 clears it (pass2::MONEY-12, w10a-q4)\n";

    // An order of its own, so these lines move no total another arm reads.
    // Twins (MT/MTr, SC/SCr, OWa/OWr) share a name, so their rows compare.
    $targetSpecs = [
        'MT'  => $line($plainId, 2, $flat(5000, 4032), 'Manual target line ' . $run),
        'MTr' => $line($plainId, 2, $flat(5000, 4032), 'Manual target line ' . $run),
        'MC'  => $line($plainId, 2, [6000, 4839, 5000, 4032, 5000, 4032], 'Catalogue saving line ' . $run),
        'ML'  => $line($plainId, 2, [5000, 4032, 5000, 4032, 4500, 3629], 'Unrecorded cut line ' . $run),
        'SC'  => $line($plainId, 2, [2500, 2016, 2500, 2016, 2400, 1935], 'Scope line ' . $run, 12.00),
        'SCr' => $line($plainId, 2, [2500, 2016, 2500, 2016, 2400, 1935], 'Scope line ' . $run, 12.00),
        'OWo' => $line($plainId, 1, $flat(10000, 8065), 'Owner scope off line ' . $run),
        'OWa' => $line($plainId, 1, $flat(10000, 8065), 'Owner scope line ' . $run),
        'OWr' => $line($plainId, 1, $flat(10000, 8065), 'Owner scope line ' . $run),
        'SA'  => $line($plainId, 2, $flat(5000, 4032), 'Set keeps scope line ' . $run),
        'SX'  => $line($plainId, 2, $flat(5000, 4032), 'Scope without custom line ' . $run),
        'CL'  => $line($plainId, 2, [2500, 2016, 2500, 2016, 2400, 1935], 'Clear scope line ' . $run, 12.00),
        // Fix pass: a Set over a ticked line (twins), and two lines a stale popup is saved on.
        'SS'  => $line($plainId, 2, [2500, 2016, 2500, 2016, 2400, 1935], 'Set over tick line ' . $run, 12.00),
        'SSr' => $line($plainId, 2, [2500, 2016, 2500, 2016, 2400, 1935], 'Set over tick line ' . $run, 12.00),
        'D1'  => $line($plainId, 2, $flat(5000, 4032), 'Stale popup plain line ' . $run),
        'D2'  => $line($plainId, 2, [2500, 2016, 2500, 2016, 2400, 1935], 'Stale popup custom line ' . $run, 12.00),
        // [MD1] (w15-manual-discount-clear A): a manual discount on a custom price, cleared with 0.
        'MD'  => $line($plainId, 2, [2500, 2016, 2500, 2016, 2400, 1935], 'Manual clear custom ' . $run, 12.00),
        'MDr' => $line($plainId, 2, [2500, 2016, 2500, 2016, 2400, 1935], 'Manual clear custom ' . $run, 12.00),
    ];
    $placedT = OrderCreator::create(draft: $orderDraft(array_values($targetSpecs)));
    $orderT = (int) $placedT->orderId;
    $created['orders'][] = FixtureIds::id('alfa_orders', $orderT);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $orderT)->execute();
    $t = array_combine(array_keys($targetSpecs), array_map('intval', $placedT->lineIds));
    $storeAsStated($targetSpecs, $placedT->lineIds);

    $check('fixture: every target line starts with no manual discount and the default scope, as the ALTER leaves every existing line; ML carries a cut nothing recorded',
        [$state($t['MT'])['manual_discount_percent'], $state($t['SC'])['manual_discount_scope'], $state($t['ML'])['total_price_tax_incl'], $state($t['ML'])['reference_total_tax_incl']],
        ['0.00000000', 'exclude_custom_price', '45.00000000', '50.00000000']);

    $mt1 = $drive('saveOrderItem', $t['MT'], $orderT, $popup($t['MT'], $orderT, $plainId, 2, ['manual_discount_percent' => '10']));
    $afterMT1 = $state($t['MT']);
    $check('[MT1] 10 SETS the manual discount: 50.00 -> 45.00 (net 40.32 -> 36.29), and the line stores the 10.00 it was told, with the scope at its default',
        ['errors' => $mt1['errors'], 'total' => $afterMT1['total_price_tax_incl'], 'net' => $afterMT1['total_price_tax_excl'],
            'saving' => $afterMT1['discount_amount_tax_incl'], 'manual' => $afterMT1['manual_discount_percent'], 'scope' => $afterMT1['manual_discount_scope']],
        ['errors' => [], 'total' => '45.00000000', 'net' => '36.29000000',
            'saving' => '5.00000000', 'manual' => '10.00000000', 'scope' => 'exclude_custom_price']);

    $rt1 = $rest('updateLine', $orderT, $t['MTr'], ['manual_discount_percent' => 10]);
    $check('[RT1] REST manual_discount_percent 10 stores the IDENTICAL row, the manual intent included (w10a-q7 API parity)',
        [$rt1, $state($t['MTr']) === $afterMT1], [$noThrow, true]);

    $recorderMT2 = new LineEditRecorder();
    $mt2 = $drive('saveOrderItem', $t['MT'], $orderT, $popup($t['MT'], $orderT, $plainId, 2, ['manual_discount_percent' => '10']), $recorderMT2);
    $rt2 = $rest('updateLine', $orderT, $t['MTr'], ['manual_discount_percent' => 10]);
    $check('[MT2] the same 10 sent again (retyped in the popup, retried over REST) changes nothing: never 19%, and the popup save writes nothing',
        ['errors' => $mt2['errors'], 'writes' => $writes($recorderMT2->seen), 'popup' => $state($t['MT']), 'rest' => [$rt2, $state($t['MTr'])]],
        ['errors' => [], 'writes' => [], 'popup' => $afterMT1, 'rest' => [$noThrow, $afterMT1]]);

    $mt3 = $drive('saveOrderItem', $t['MT'], $orderT, $popup($t['MT'], $orderT, $plainId, 2, ['manual_discount_percent' => '20']));
    $afterMT3 = $state($t['MT']);
    $rt3 = $rest('updateLine', $orderT, $t['MTr'], ['manual_discount_percent' => 20]);
    $check('[MT3] 20 REPLACES it, taken off the line\'s own pre-manual 50.00 / 40.32: 40.00 / 32.26, never 45.00 cut again to 36.00; the saving is base - final, 10.00 (20.00%)',
        ['errors' => $mt3['errors'], 'total' => $afterMT3['total_price_tax_incl'], 'net' => $afterMT3['total_price_tax_excl'],
            'saving' => $afterMT3['discount_amount_tax_incl'], 'percent' => $afterMT3['discount_percent'], 'manual' => $afterMT3['manual_discount_percent']],
        ['errors' => [], 'total' => '40.00000000', 'net' => '32.26000000',
            'saving' => '10.00000000', 'percent' => '20.00000000', 'manual' => '20.00000000']);
    $check('[RT3] …and REST 20 stores the identical row', [$rt3, $state($t['MTr']) === $afterMT3], [$noThrow, true]);

    $recorderMT4 = new LineEditRecorder();
    // Under a cold price context, so [MT4]'s no-read leg can fail (ORDERLINE fix pass, 2026-09-25).
    $mt4 = $coldPricing($orderT, static fn (): array => $drive('saveOrderItem', $t['MT'], $orderT, $popup($t['MT'], $orderT, $plainId, 2, ['manual_discount_percent' => '0']), $recorderMT4));
    $afterMT4 = $state($t['MT']);
    $rt4 = $rest('updateLine', $orderT, $t['MTr'], ['manual_discount_percent' => 0]);
    $check('[MT4] 0 CLEARS only the manual discount: the line is back at its own 50.00 / 40.32 with no saving and manual 0.00, and no price, discount, tax or rule table was read (no silent reprice)',
        ['errors' => $mt4['errors'], 'total' => $afterMT4['total_price_tax_incl'], 'net' => $afterMT4['total_price_tax_excl'],
            'saving' => $afterMT4['discount_amount_tax_incl'], 'percent' => $afterMT4['discount_percent'],
            'manual' => $afterMT4['manual_discount_percent'], 'read' => $touches($recorderMT4->seen, $pricingFragments)],
        ['errors' => [], 'total' => '50.00000000', 'net' => '40.32000000',
            'saving' => '0.00000000', 'percent' => '0.00000000', 'manual' => '0.00000000', 'read' => []]);
    $check('[RT4] …and REST 0 stores the identical row', [$rt4, $state($t['MTr']) === $afterMT4], [$noThrow, true]);

    $drive('saveOrderItem', $t['MT'], $orderT, $popup($t['MT'], $orderT, $plainId, 2, ['manual_discount_percent' => '10']));
    $mt5 = $drive('saveOrderItem', $t['MT'], $orderT, $popup($t['MT'], $orderT, $plainId, 3));
    $afterMT5 = $state($t['MT']);
    $rest('updateLine', $orderT, $t['MTr'], ['manual_discount_percent' => 10]);
    $rt5 = $rest('updateLine', $orderT, $t['MTr'], ['quantity' => 3]);
    $check('[MT5] an omitted manual discount (an emptied box, a PATCH without the field) keeps it: 2 -> 3 rescales 45.00 to 67.50 and the stored 10.00 stays, identically at both doors',
        ['errors' => $mt5['errors'], 'total' => $afterMT5['total_price_tax_incl'], 'manual' => $afterMT5['manual_discount_percent'],
            'rest' => [$rt5, $state($t['MTr']) === $afterMT5]],
        ['errors' => [], 'total' => '67.50000000', 'manual' => '10.00000000', 'rest' => [$noThrow, true]]);

    $mt6 = $drive('saveOrderItem', $t['MT'], $orderT, $popup($t['MT'], $orderT, $plainId, 4, ['manual_discount_percent' => '10.00']));
    $afterMT6 = $state($t['MT']);
    $check('[MT6] the popup posts back the 10.00 it opened on beside a quantity change: 3 -> 4 only rescales, 67.50 -> 90.00, never a second cut to 81.00',
        ['errors' => $mt6['errors'], 'total' => $afterMT6['total_price_tax_incl'], 'manual' => $afterMT6['manual_discount_percent']],
        ['errors' => [], 'total' => '90.00000000', 'manual' => '10.00000000']);

    // ── a line with a catalogue saving: the manual part is its own ─────────
    $mc1 = $drive('saveOrderItem', $t['MC'], $orderT, $popup($t['MC'], $orderT, $plainId, 2, ['manual_discount_percent' => '10']));
    $afterMC1 = $state($t['MC']);
    $check('[MC1] on a line with a catalogue saving, a manual 10 stacks on its customer price (MONEY-03 3): 50.00 -> 45.00, saving 60.00 - 45.00 = 15.00 (25.00%)',
        [$mc1['errors'], $afterMC1['total_price_tax_incl'], $afterMC1['discount_amount_tax_incl'], $afterMC1['discount_percent'], $afterMC1['manual_discount_percent']],
        [[], '45.00000000', '15.00000000', '25.00000000', '10.00000000']);

    $mc2 = $drive('saveOrderItem', $t['MC'], $orderT, $popup($t['MC'], $orderT, $plainId, 2, ['manual_discount_percent' => '0']));
    $afterMC2 = $state($t['MC']);
    $check('[MC2] 0 clears ONLY the manual part: back to 50.00 with the catalogue saving of 10.00 (16.67%) standing on the 60.00 base',
        [$mc2['errors'], $afterMC2['total_price_tax_incl'], $afterMC2['discount_amount_tax_incl'], $afterMC2['discount_percent'], $afterMC2['manual_discount_percent'], $afterMC2['base_total_tax_incl']],
        [[], '50.00000000', '10.00000000', '16.67000000', '0.00000000', '60.00000000']);

    // ── a line whose earlier cut nothing recorded (lane A's delta, or any
    //    pre-ALTER line): no backfill from its money ─────────────────────────
    $beforeML = $state($t['ML']);
    $recorderML = new LineEditRecorder();
    $ml1 = $drive('saveOrderItem', $t['ML'], $orderT, $popup($t['ML'], $orderT, $plainId, 2, ['manual_discount_percent' => '0']), $recorderML);
    $check('[ML1] a line whose 45.00 carries a cut nothing recorded reads manual 0.00 (never inferred from its money); 0 sent to it changes nothing and writes nothing',
        [$beforeML['manual_discount_percent'], $ml1['errors'], $writes($recorderML->seen), $state($t['ML'])],
        ['0.00000000', [], [], $beforeML]);

    $ml2 = $drive('saveOrderItem', $t['ML'], $orderT, $popup($t['ML'], $orderT, $plainId, 2, ['manual_discount_percent' => '20']));
    $afterML2 = $state($t['ML']);
    $check('[ML2] …and a manual 20 is taken off its own pre-manual 50.00, replacing the unrecorded cut: 40.00, never 45.00 cut again to 36.00',
        [$ml2['errors'], $afterML2['total_price_tax_incl'], $afterML2['manual_discount_percent']], [[], '40.00000000', '20.00000000']);

    // ── a manual discount on a custom price, cleared with 0 (w15-manual-discount-clear A) ──
    // "Sending 0 removes only the manual reduction. The line keeps the price it
    // was sold at. Today's catalogue is used only when the operator picks the
    // price command Clear."
    $drive('saveOrderItem', $t['MD'], $orderT, $popup($t['MD'], $orderT, $plainId, 2, ['custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '12.00']));
    $drive('saveOrderItem', $t['MD'], $orderT, $popup($t['MD'], $orderT, $plainId, 2, [
        'manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $cutMD = $state($t['MD']);
    // The same probe on this order (ORDERLINE fix pass, review-proofs F1): a dry
    // run of a Set of 12.00 prices through the engine and is seen, so [MD1]'s
    // "no pricing table" leg, taken the same way, can fail.
    $recorderNR2 = new LineEditRecorder();
    $previewNR2 = $coldPricing($orderT, static fn (): array => $drive('previewOrderItem', $t['MD'], $orderT, $popup($t['MD'], $orderT, $plainId, 2, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '12.00',
    ]), $recorderNR2));
    $check('[NR2] …and on the manual-discount order: a dry-run Set of 12.00 on MD reads the price table under a price context no drive has used',
        [$previewNR2['emitted']['success'] ?? null, \in_array($p . 'alfa_items_prices', $touches($recorderNR2->seen, $pricingFragments), true)],
        [true, true]);

    $recorderMD = new LineEditRecorder();
    $md1 = $coldPricing($orderT, static fn (): array => $drive('saveOrderItem', $t['MD'], $orderT, $popup($t['MD'], $orderT, $plainId, 2, [
        'manual_discount_percent' => '0', 'manual_discount_scope' => 'apply_to_custom_price',
    ]), $recorderMD));
    $afterMD = $state($t['MD']);
    $rest('updateLine', $orderT, $t['MDr'], ['custom_unit_price_tax_incl' => 12]);
    $rest('updateLine', $orderT, $t['MDr'], ['manual_discount_percent' => 10, 'manual_discount_scope' => 'apply_to_custom_price']);
    $md1r = $rest('updateLine', $orderT, $t['MDr'], ['manual_discount_percent' => 0]);
    // RE-AUTHORED 2026-10-05 (unit F; INDEX-v2 3.2 F-2.1): the cut on a kept
    // line comes off the gross and the net is the split of what is left,
    // 21.60 / 1.24 = 17.42 (it was 19.35 - 1.94 = 17.41).
    $check('[MD1] a manual 10 on a custom 12.00 x 2 with the tick on (21.60 / 17.42, the split of 21.60 at 24%), then 0: the line is back at its own 24.00 / 19.35, custom 12.00 and the tick kept, manual 0.00, and no price, discount, tax or rule table was read; REST stores the identical row',
        [
            'cut' => [$cutMD['total_price_tax_incl'], $cutMD['total_price_tax_excl']],
            'errors' => $md1['errors'], 'rest' => $md1r,
            'cleared' => [$afterMD['total_price_tax_incl'], $afterMD['total_price_tax_excl'], $afterMD['custom_unit_price_tax_incl'], $afterMD['manual_discount_scope'], $afterMD['manual_discount_percent']],
            'read' => $touches($recorderMD->seen, $pricingFragments),
            'twin' => $state($t['MDr']) === $afterMD,
        ],
        [
            'cut' => ['21.60000000', '17.42000000'],
            'errors' => [], 'rest' => $noThrow,
            'cleared' => ['24.00000000', '19.35000000', '12.00000000', 'apply_to_custom_price', '0.00000000'],
            'read' => [],
            'twin' => true,
        ]);

    // ══ [SC] THE PER-LINE TICK: APPLY THIS DISCOUNT TO THE CUSTOM PRICE ═══════
    echo "[SC] the tick decides whether the manual discount reduces a custom price, and it is stored (w10a-q4 A, custom-price-with-manual-discount D)\n";

    $sc1 = $drive('saveOrderItem', $t['SC'], $orderT, $popup($t['SC'], $orderT, $plainId, 2, [
        'manual_discount_percent' => '10', 'manual_discount_scope' => 'exclude_custom_price',
    ]));
    $afterSC1 = $state($t['SC']);
    $check('[SC1] custom 12.00 x 2 with a manual 10 and the tick OFF, its default: the negotiated 24.00 / 19.35 stands and the 10.00 is stored as intent',
        [$sc1['errors'], $afterSC1['total_price_tax_incl'], $afterSC1['total_price_tax_excl'], $afterSC1['custom_unit_price_tax_incl'], $afterSC1['manual_discount_percent'], $afterSC1['manual_discount_scope']],
        [[], '24.00000000', '19.35000000', '12.00000000', '10.00000000', 'exclude_custom_price']);

    $sc1r = $rest('updateLine', $orderT, $t['SCr'], ['manual_discount_percent' => 10]);
    $check('[SC1r] REST without manual_discount_scope stores the identical row: the scope is never inferred from a discount being present (w10a-q4 4)',
        [$sc1r, $state($t['SCr']) === $afterSC1], [$noThrow, true]);

    $sc2 = $drive('saveOrderItem', $t['SC'], $orderT, $popup($t['SC'], $orderT, $plainId, 2, [
        'manual_discount_percent' => '10.00', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $afterSC2 = $state($t['SC']);
    // RE-AUTHORED 2026-10-05 (unit F; INDEX-v2 3.2 F-2.1): the net is the split
    // of the cut gross at the stored 24%, 17.42 (it was 19.35 - 1.94 = 17.41).
    $check('[SC2] the tick ON applies it after the custom price: 24.00 -> 21.60 (net 19.35 -> 17.42, the split of 21.60), saving 25.00 - 21.60 = 3.40, and the tick is stored (w10a-q4 2, 5)',
        [$sc2['errors'], $afterSC2['total_price_tax_incl'], $afterSC2['total_price_tax_excl'], $afterSC2['discount_amount_tax_incl'], $afterSC2['custom_unit_price_tax_incl'], $afterSC2['manual_discount_percent'], $afterSC2['manual_discount_scope']],
        [[], '21.60000000', '17.42000000', '3.40000000', '12.00000000', '10.00000000', 'apply_to_custom_price']);

    $sc2r = $rest('updateLine', $orderT, $t['SCr'], ['manual_discount_scope' => 'apply_to_custom_price']);
    $check('[SC2r] REST manual_discount_scope apply_to_custom_price stores the identical row (w10a-q4 6)',
        [$sc2r, $state($t['SCr']) === $afterSC2], [$noThrow, true]);

    $recorderSC3 = new LineEditRecorder();
    $sc3 = $drive('saveOrderItem', $t['SC'], $orderT, $popup($t['SC'], $orderT, $plainId, 2, [
        'manual_discount_percent' => '10.00', 'manual_discount_scope' => 'apply_to_custom_price',
    ]), $recorderSC3);
    $check('[SC3] the same tick and percentage sent again change nothing and write nothing',
        [$sc3['errors'], $writes($recorderSC3->seen), $state($t['SC'])], [[], [], $afterSC2]);

    $sc4 = $drive('saveOrderItem', $t['SC'], $orderT, $popup($t['SC'], $orderT, $plainId, 2, [
        'manual_discount_percent' => '10.00', 'manual_discount_scope' => 'exclude_custom_price',
    ]));
    $afterSC4 = $state($t['SC']);
    $check('[SC4] the tick OFF again returns the line to its negotiated 24.00 / 19.35 (2 x 12.00, at its own frozen 24%), the 10.00 kept as intent',
        [$sc4['errors'], $afterSC4['total_price_tax_incl'], $afterSC4['total_price_tax_excl'], $afterSC4['manual_discount_percent'], $afterSC4['manual_discount_scope']],
        [[], '24.00000000', '19.35000000', '10.00000000', 'exclude_custom_price']);

    $scLog = (array) ($other->setQuery(
        "SELECT * FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderT} AND entity_id = " . $t['SC']
        . " AND event = 'item.edited' ORDER BY id ASC",
        0,
        1,
    )->loadAssoc() ?: []);
    $check('[L2] a manual-intent change that moves no money (SC1, the tick off) is still recorded in the order history, naming the manual discount',
        str_contains((string) ($scLog['context'] ?? ''), 'manual_discount_percent'), true);

    $owOff = $drive('saveOrderItem', $t['OWo'], $orderT, $popup($t['OWo'], $orderT, $plainId, 1, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '80.00',
        'manual_discount_percent' => '10', 'manual_discount_scope' => 'exclude_custom_price',
    ]));
    $owOn = $drive('saveOrderItem', $t['OWa'], $orderT, $popup($t['OWa'], $orderT, $plainId, 1, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '80.00',
        'manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $owRest = $rest('updateLine', $orderT, $t['OWr'], [
        'custom_unit_price_tax_incl' => 80, 'manual_discount_percent' => 10, 'manual_discount_scope' => 'apply_to_custom_price',
    ]);
    $check('[SC5] the owner\'s example: custom 80 with a manual 10% is 80.00 with the tick off and 72.00 with it on, and REST\'s manual_discount_scope stores the row the admin tick stores (w10a-q4 1, 2, 6)',
        [
            'off' => [$owOff['errors'], $state($t['OWo'])['total_price_tax_incl'], $state($t['OWo'])['manual_discount_scope']],
            'on' => [$owOn['errors'], $state($t['OWa'])['total_price_tax_incl'], $state($t['OWa'])['manual_discount_scope']],
            'rest' => [$owRest, $state($t['OWr']) === $state($t['OWa'])],
        ],
        [
            'off' => [[], '80.00000000', 'exclude_custom_price'],
            'on' => [[], '72.00000000', 'apply_to_custom_price'],
            'rest' => [$noThrow, true],
        ]);

    $drive('saveOrderItem', $t['SA'], $orderT, $popup($t['SA'], $orderT, $plainId, 2, ['manual_discount_percent' => '10']));
    $sa = $rest('updateLine', $orderT, $t['SA'], ['custom_unit_price_tax_incl' => 20]);
    $afterSA = $state($t['SA']);
    $check('[SC6] setting a custom price does not tick the box: a line carrying a manual 10 is Set to 20.00 and charges 2 x 20.00 = 40.00, the 10.00 kept as intent, the scope still off (w10a-q4 3)',
        [$sa, $afterSA['total_price_tax_incl'], $afterSA['custom_unit_price_tax_incl'], $afterSA['manual_discount_percent'], $afterSA['manual_discount_scope']],
        [$noThrow, '40.00000000', '20.00000000', '10.00000000', 'exclude_custom_price']);

    $beforeSX = $state($t['SX']);
    $sxPopup = $drive('saveOrderItem', $t['SX'], $orderT, $popup($t['SX'], $orderT, $plainId, 2, ['manual_discount_scope' => 'apply_to_custom_price']));
    $sxRest = $rest('updateLine', $orderT, $t['SX'], ['manual_discount_scope' => 'apply_to_custom_price']);
    $check('[SC7] "apply to the custom price" on a line with no custom price is refused at both doors and nothing is written: left on, it would silently cut the next custom price (w10a-q4 3)',
        ['popup' => \count($sxPopup['errors']) > 0, 'rest' => $sxRest['code'] >= 400, 'row' => $state($t['SX'])],
        ['popup' => true, 'rest' => true, 'row' => $beforeSX]);

    $drive('saveOrderItem', $t['CL'], $orderT, $popup($t['CL'], $orderT, $plainId, 2, [
        'manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    // Under Clear the popup hides the tick, so it posts no scope.
    $cl = $drive('saveOrderItem', $t['CL'], $orderT, $popup($t['CL'], $orderT, $plainId, 2, [
        'custom_price_action' => 'clear', 'manual_discount_percent' => '10.00',
    ]));
    $afterCL = $state($t['CL']);
    $plainX2Today = $canonical($plainId, 2);
    $grossToday = $plainX2Today->getTotal();
    $netToday = $plainX2Today->getSubtotal();
    $check('[SC8] Clear on a custom line whose manual discount applied: the override goes, the scope returns to its default, and the 10% comes off today\'s canonical price (MONEY-03 3)',
        [$cl['errors'], $afterCL['custom_unit_price_tax_incl'], $afterCL['manual_discount_scope'], $afterCL['manual_discount_percent'],
            $minor($afterCL['total_price_tax_incl']), $minor($afterCL['total_price_tax_excl'])],
        [[], null, 'exclude_custom_price', '10.00000000',
            $grossToday->subtract($grossToday->percentage(10))->getMinorUnits(), $netToday->subtract($netToday->percentage(10))->getMinorUnits()]);

    // ══ [RT6]/[MT7] WHAT IS NOT A MANUAL DISCOUNT OR A SCOPE ═════════════════
    $beforeMTv = $state($t['MT']);
    $badRest = [];

    foreach ([
        'three_decimals' => ['manual_discount_percent', ['manual_discount_percent' => 10.005]],
        'over_hundred' => ['manual_discount_percent', ['manual_discount_percent' => 100.01]],
        'scope_word' => ['manual_discount_scope', ['manual_discount_scope' => 'yes']],
        'scope_null' => ['manual_discount_scope', ['manual_discount_scope' => null]],
    ] as $case => [$field, $body]) {
        $answer = $rest('updateLine', $orderT, $t['MT'], $body);
        $badRest[$case] = [$answer['code'], str_contains($answer['message'], $field)];
    }

    $check('[RT6] REST refuses a manual percent finer than its column (10.005) or over 100, and a scope that is not one of its two values, with a 400 naming the field',
        $badRest, array_fill_keys(['three_decimals', 'over_hundred', 'scope_word', 'scope_null'], [400, true]));

    $badPopup = [
        'three_decimals' => \count($drive('saveOrderItem', $t['MT'], $orderT, $popup($t['MT'], $orderT, $plainId, 4, ['manual_discount_percent' => '10.005']))['errors']) > 0,
        'scope_word' => \count($drive('saveOrderItem', $t['MT'], $orderT, $popup($t['MT'], $orderT, $plainId, 4, ['manual_discount_scope' => 'yes']))['errors']) > 0,
    ];
    $check('[MT7] the popup refuses the same, and nothing any refused request sent was written',
        [$badPopup, $state($t['MT'])], [['three_decimals' => true, 'scope_word' => true], $beforeMTv]);

    // ══ [UI] THE POPUP SHOWS THE STORED INTENT ══════════════════════════════
    echo "[UI] the popup opens on the stored percentage, and shows the tick only while a custom price is set\n";

    $htmlMT = $renderPopup($t['MT'], $orderT);
    $htmlSC = $renderPopup($t['SC'], $orderT);
    $htmlSCr = $renderPopup($t['SCr'], $orderT);
    $tagOf = static fn (string $html, string $pattern): string => preg_match($pattern, $html, $match) ? $match[0] : '';
    $scopeBox = static fn (string $html): string => $tagOf($html, '/<input[^>]*type="checkbox"[^>]*name="manual_discount_scope"[^>]*>/');
    $scopeDefault = static fn (string $html): string => $tagOf($html, '/<input[^>]*type="hidden"[^>]*name="manual_discount_scope"[^>]*>/');
    $scopeBlock = static fn (string $html): string => $tagOf($html, '/<div[^>]*data-order-item-manual-scope[^>]*>/');
    $has = static fn (string $tag, string $attribute): bool => (bool) preg_match('/\s' . $attribute . '(\s|>|=|\/)/', $tag);

    $check('[UI1] the real popup opens its manual discount on the line\'s stored percentage, 10.00, so posting it back is no instruction',
        [(bool) preg_match('/<input[^>]*name="manual_discount_percent"[^>]*value="10\.00"/', $htmlMT), str_starts_with($htmlMT, 'RENDER FAILED')],
        [true, false]);
    $check('[UI2] on a custom-priced line the popup shows "Apply this discount to the custom price", unticked at its default and ticked once stored; on a line with no custom price it is hidden and posts nothing (w10a-q4 A)',
        [
            'sc_shown' => $scopeBlock($htmlSC) !== '' && !$has($scopeBlock($htmlSC), 'hidden'),
            'sc_label' => str_contains($htmlSC, 'Apply this discount to the custom price'),
            'sc_box' => [$scopeBox($htmlSC) !== '', $has($scopeBox($htmlSC), 'checked'), $has($scopeBox($htmlSC), 'disabled'), str_contains($scopeBox($htmlSC), 'value="apply_to_custom_price"')],
            'sc_default' => [str_contains($scopeDefault($htmlSC), 'value="exclude_custom_price"'), $has($scopeDefault($htmlSC), 'disabled')],
            'scr_ticked' => $has($scopeBox($htmlSCr), 'checked'),
            'mt_hidden' => $scopeBlock($htmlMT) !== '' && $has($scopeBlock($htmlMT), 'hidden'),
            'mt_posts_nothing' => [$has($scopeBox($htmlMT), 'disabled'), $has($scopeDefault($htmlMT), 'disabled')],
        ],
        [
            'sc_shown' => true, 'sc_label' => true, 'sc_box' => [true, false, false, true],
            'sc_default' => [true, false], 'scr_ticked' => true,
            'mt_hidden' => true, 'mt_posts_nothing' => [true, true],
        ]);

    $recorderUI = new LineEditRecorder();
    $previewUI = $drive('previewOrderItem', $t['MT'], $orderT, $popup($t['MT'], $orderT, $plainId, 4, ['manual_discount_percent' => '20']), $recorderUI);
    $columnsUI = (array) ($previewUI['emitted']['columns'] ?? []);
    $check('[UI3] the dry run answers with the manual intent the save would store and shows it, and writes nothing',
        [$previewUI['emitted']['success'] ?? null, $normal($columnsUI['manual_discount_percent'] ?? null), $columnsUI['manual_discount_scope'] ?? null,
            $previewUI['emitted']['display']['manual_discount_percent'] ?? null, $writes($recorderUI->seen)],
        // The popup prints a percentage by AlfaHelper::percentDisplay(): 20%, not 20.00% (2.1.0, P3-70).
        [true, '20.00000000', 'exclude_custom_price', '20%', []]);

    $savedUI = $drive('saveOrderItem', $t['MT'], $orderT, $popup($t['MT'], $orderT, $plainId, 4, ['manual_discount_percent' => '20']));
    $committedUI = $row($t['MT']);
    $mismatchUI = [];

    foreach ($columnsUI as $column => $value) {
        // A committed NULL is a value, not a missing column (lane CT: a kept
        // line names its NULL custom pair), as [G2] reads it.
        $committedValue = \array_key_exists($column, $committedUI) ? $committedUI[$column] : '(missing)';

        if ($normal($value) !== $normal($committedValue)) {
            $mismatchUI[$column] = [$normal($value), $normal($committedValue)];
        }
    }

    // At quantity 4 the line's own pre-manual amount is its reference, 50.00
    // rescaled 2 -> 3 -> 4 = 100.00, so 20% off is 80.00.
    $check('[UI3b] …and every column the dry run named is what the save committed: 20% off the pre-manual 100.00 = 80.00',
        [$savedUI['errors'], $mismatchUI, $normal($committedUI['total_price_tax_incl'] ?? null)], [[], [], '80.00000000']);

    // ══ [RB] THE API READS BACK WHAT IT ACCEPTS (fix pass, A2R-1) ════════════
    // w10a-q4: "The API must expose the same explicit state as the
    // administrator UI." An omitted field keeps the stored value, so a REST
    // client has to be able to read that value, and the tick beside it.
    echo "[RB] the API order line shows the manual discount, the tick and the custom price the popup shows (w10a-q4)\n";

    /** Each API order line's manual intent and custom price (minor units), by line id. */
    $apiIntent = static function (int $order) use ($factory): array {
        $item = $factory->createModel('Order', 'Api', ['ignore_request' => true])->getApiItem($order);
        $out = [];

        foreach ((array) ($item->lines ?? []) as $apiLine) {
            $custom = \array_key_exists('custom_unit_price_tax_incl', $apiLine) ? $apiLine['custom_unit_price_tax_incl'] : '(missing)';
            $out[(int) $apiLine['id']] = [
                'manual_discount_percent' => \array_key_exists('manual_discount_percent', $apiLine) ? $apiLine['manual_discount_percent'] : '(missing)',
                'manual_discount_scope' => \array_key_exists('manual_discount_scope', $apiLine) ? $apiLine['manual_discount_scope'] : '(missing)',
                'custom_unit_price_tax_incl' => \is_array($custom) ? ($custom['minor_units'] ?? '(no minor units)') : $custom,
            ];
        }

        return $out;
    };

    $readBack = $apiIntent($orderT);
    $check('[RB1] the API line reads back the stored intent the popup renders (UI1, UI2): SCr 10.00 with the tick on over its 12.00 custom price, SC 10.00 with it off, MT 20.00 with no custom price',
        [$readBack[$t['SCr']] ?? null, $readBack[$t['SC']] ?? null, $readBack[$t['MT']] ?? null],
        [
            // 2026-10-06 API-DECIMAL (owner ruling: published amounts are exact decimal strings): the percentage is its decimal text.
            ['manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price', 'custom_unit_price_tax_incl' => 1200],
            ['manual_discount_percent' => '10', 'manual_discount_scope' => 'exclude_custom_price', 'custom_unit_price_tax_incl' => 1200],
            ['manual_discount_percent' => '20', 'manual_discount_scope' => 'exclude_custom_price', 'custom_unit_price_tax_incl' => null],
        ]);

    // ══ [SC9] A NEW CUSTOM PRICE KEEPS THE LINE'S STORED TICK (fix pass, A2R-3)
    // The built reading, raised as an owner question: the tick is the line's
    // persisted intent (w10a-q4 "Persist the explicit instruction with the
    // line"), and the dossier's PATCH table reads "manual_discount_scope absent
    // → unchanged". The popup under Set shows the stored tick and posts it;
    // REST omits it. Both doors store the same row and both now show the tick.
    $drive('saveOrderItem', $t['SS'], $orderT, $popup($t['SS'], $orderT, $plainId, 2, [
        'manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $rest('updateLine', $orderT, $t['SSr'], ['manual_discount_percent' => 10, 'manual_discount_scope' => 'apply_to_custom_price']);
    $ss = $drive('saveOrderItem', $t['SS'], $orderT, $popup($t['SS'], $orderT, $plainId, 2, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '15.00',
        'manual_discount_percent' => '10.00', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $ssr = $rest('updateLine', $orderT, $t['SSr'], ['custom_unit_price_tax_incl' => 15]);
    $afterSS = $state($t['SS']);
    $readSS = $apiIntent($orderT);
    $check('[SC9] Set 15.00 over a line whose tick is on keeps the tick at both doors: 2 x 15.00 - 10% = 27.00, identical rows, and the API line shows the tick that cut it',
        [$ss['errors'], $ssr, $afterSS['total_price_tax_incl'], $afterSS['custom_unit_price_tax_incl'], $afterSS['manual_discount_scope'],
            $state($t['SSr']) === $afterSS, $readSS[$t['SSr']] ?? null],
        [[], $noThrow, '27.00000000', '15.00000000', 'apply_to_custom_price', true,
            ['manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price', 'custom_unit_price_tax_incl' => 1500]]); // 2026-10-06 API-DECIMAL (owner ruling: published amounts are exact decimal strings): the percentage is text.

    // ══ [ST] A STALE POPUP NEVER UNDOES A NEWER CHANGE (fix pass, A2R-4) ═════
    // w10a-q7: "Opening and saving an order line must never change its pricing
    // simply because the form was submitted." Beside the manual discount and
    // the tick it holds, the popup posts the values it SHOWED when it opened.
    // A posted value equal to the shown one was not touched, so it is not
    // stated, as an untouched payload widget is not (A-R1): a popup opened
    // before another change keeps that change. What the operator changed is
    // stated, and replaces it.
    echo "[ST] a popup opened before another change to the manual discount or the tick keeps that change; only what the operator changed is stated\n";

    $drive('saveOrderItem', $t['D1'], $orderT, $popup($t['D1'], $orderT, $plainId, 2, ['manual_discount_percent' => '10']));
    $drive('saveOrderItem', $t['D2'], $orderT, $popup($t['D2'], $orderT, $plainId, 2, [
        'manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $staleD1 = $renderedPost($t['D1'], $orderT);
    $staleD2 = $renderedPost($t['D2'], $orderT);

    $check('[UI4] the popup posts the manual discount and the tick it showed, as the line stores them',
        [$staleD1['manual_discount_percent_shown'] ?? null, $staleD1['manual_discount_scope_shown'] ?? null,
            $staleD2['manual_discount_percent_shown'] ?? null, $staleD2['manual_discount_scope_shown'] ?? null],
        ['10.00', 'exclude_custom_price', '10.00', 'apply_to_custom_price']);

    // Another operator changes both lines through REST after the popups opened.
    $rest('updateLine', $orderT, $t['D1'], ['manual_discount_percent' => 20]);
    $rest('updateLine', $orderT, $t['D2'], ['manual_discount_scope' => 'exclude_custom_price']);
    $newerD1 = $state($t['D1']);
    $newerD2 = $state($t['D2']);

    $recorderST = new LineEditRecorder();
    $stalePreview = $drive('previewOrderItem', $t['D1'], $orderT, $staleD1);
    $staleSave1 = $drive('saveOrderItem', $t['D1'], $orderT, $staleD1, $recorderST);
    $recorderST2 = new LineEditRecorder();
    $staleSave2 = $drive('saveOrderItem', $t['D2'], $orderT, $staleD2, $recorderST2);
    $check('[ST1] the untouched stale popups save without an error and write nothing, their dry run says nothing changes and shows the newer 20%, and the newer values stand: D1 20.00 / 40.00, D2 off / 24.00',
        [
            'preview' => [$stalePreview['emitted']['success'] ?? null, $stalePreview['emitted']['display']['changed'] ?? null,
                $stalePreview['emitted']['display']['manual_discount_percent'] ?? null],
            'd1' => [$staleSave1['errors'], $writes($recorderST->seen), $state($t['D1'])],
            'd2' => [$staleSave2['errors'], $writes($recorderST2->seen), $state($t['D2'])],
            'newer' => [$newerD1['manual_discount_percent'], $newerD1['total_price_tax_incl'], $newerD2['manual_discount_scope'], $newerD2['total_price_tax_incl']],
        ],
        [
            'preview' => [true, false, '20%'],
            'd1' => [[], [], $newerD1],
            'd2' => [[], [], $newerD2],
            'newer' => ['20.00000000', '40.00000000', 'exclude_custom_price', '24.00000000'],
        ]);

    $changedD1 = $drive('saveOrderItem', $t['D1'], $orderT, $withPost($staleD1, [], ['manual_discount_percent' => '5']));
    $quantityD2 = $drive('saveOrderItem', $t['D2'], $orderT, $withPost($staleD2, ['quantity' => 3]));
    $check('[ST2] from the same stale popups, what the operator changed is stated: a new 5 on D1 is 5% off its pre-manual 50.00 = 47.50; a quantity change on D2 keeps the newer tick (off), 3 x 12.00 = 36.00, never 32.40',
        [$changedD1['errors'], $state($t['D1'])['total_price_tax_incl'], $state($t['D1'])['manual_discount_percent'],
            $quantityD2['errors'], $state($t['D2'])['total_price_tax_incl'], $state($t['D2'])['manual_discount_scope']],
        [[], '47.50000000', '5.00000000', [], '36.00000000', 'exclude_custom_price']);

    $beforeTamperD1 = $state($t['D1']);
    $beforeTamperD2 = $state($t['D2']);
    $tamperedPercent = $drive('saveOrderItem', $t['D1'], $orderT, $withPost($renderedPost($t['D1'], $orderT), [], [
        'manual_discount_percent' => '7', 'manual_discount_percent_shown' => 'abc',
    ]));
    $tamperedScope = $drive('saveOrderItem', $t['D2'], $orderT, $withPost($renderedPost($t['D2'], $orderT), [], [
        'manual_discount_scope' => 'apply_to_custom_price', 'manual_discount_scope_shown' => 'yes',
    ]));
    $check('[ST3] a shown value that is not a percentage or a scope is refused, and nothing is written',
        [\count($tamperedPercent['errors']) > 0, \count($tamperedScope['errors']) > 0, $state($t['D1']), $state($t['D2'])],
        [true, true, $beforeTamperD1, $beforeTamperD2]);

    // ══ [SCH] THE TWO COLUMNS ════════════════════════════════════════════════
    $installSql = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/sql/install.mysql.utf8.sql');
    $itemsStart = (int) strpos($installSql, 'CREATE TABLE IF NOT EXISTS `#__alfa_order_items` (');
    $itemsBlock = substr($installSql, $itemsStart, (int) strpos($installSql, "\n) ENGINE=", $itemsStart) - $itemsStart);
    $live = [];

    foreach ($other->setQuery("SHOW FULL COLUMNS FROM `{$p}alfa_order_items` WHERE Field IN ('manual_discount_percent', 'manual_discount_scope')")->loadAssocList() ?: [] as $column) {
        $live[$column['Field']] = [$column['Type'], $column['Null'], $column['Default']];
    }

    ksort($live);
    $check('[SCH1] the installer declares the manual percentage and the scope as the w10 dossier drafted them, and the live table carries them identically',
        [
            'percent' => (bool) preg_match('/`manual_discount_percent` decimal\(5,2\) NOT NULL DEFAULT 0\.00 COMMENT/', $itemsBlock),
            'scope' => (bool) preg_match("/`manual_discount_scope` varchar\\(24\\) NOT NULL DEFAULT 'exclude_custom_price' COMMENT/", $itemsBlock),
            'live' => $live,
        ],
        [
            'percent' => true,
            'scope' => true,
            'live' => ['manual_discount_percent' => ['decimal(5,2)', 'NO', '0.00'], 'manual_discount_scope' => ['varchar(24)', 'NO', 'exclude_custom_price']],
        ]);

    // ══ [CT] THE CUSTOM PRICE'S OWN WHOLE LINE (lane CT) ═════════════════════
    // new::custom-price-with-manual-discount, Persistence: "Preserve the origin
    // of line pricing/adjustments sufficiently to explain: … explicit price
    // override … Do not reconstruct these origins later from final totals."
    // A custom-priced line stores the custom price applied to the whole line,
    // net and gross, as the engine computed it (custom_total_tax_excl /
    // custom_total_tax_incl), wherever the price is set; a quantity edit
    // re-extends it from the rate (w19-custom-rate-quantity-edit-gross C),
    // Clear removes it, and a manual discount on the custom price is taken off
    // it. A line written before the columns (NULL) is not backfilled and keeps
    // the rebuild from its unit and its frozen rate. After a quantity edit the
    // pair is the rate's own result at the new quantity; [CT3], [CT7] and
    // [CT8] state what that means.
    echo "[CT] a custom price stores its own whole-line net and gross, at both doors, and it moves with the line (lane CT)\n";

    $customSpecs = [
        'CS'  => $line($plainId, 2, $flat(5000, 4032), 'Custom total line ' . $run),
        'CSr' => $line($plainId, 2, $flat(5000, 4032), 'Custom total line ' . $run),
        // [CT7]: a plain line with a catalogue saving (base 25.00 / 20.16
        // over 24.00 / 19.35), so its rescaled saving rounds on its own.
        'CN'  => $line($plainId, 2, [2500, 2016, 2400, 1935, 2400, 1935], 'Plain saving line ' . $run),
        'CNr' => $line($plainId, 2, [2500, 2016, 2400, 1935, 2400, 1935], 'Plain saving line ' . $run),
    ];

    // [CT8]: a custom price set at 1, then a quantity-only edit to N (popup
    // and REST), beside a fresh Set at N (popup and REST).
    $cqQuantities = [10, 25, 100];

    foreach ($cqQuantities as $cqN) {
        foreach (['', 'r', 's', 'sr'] as $cqDoor) {
            $customSpecs['CQ' . $cqN . $cqDoor] = $line($plainId, 1, $flat(1500, 1210), 'Custom rescale line ' . $cqN . ' ' . $run);
        }
    }
    $placedC = OrderCreator::create(draft: $orderDraft(array_values($customSpecs)));
    $orderC = (int) $placedC->orderId;
    $created['orders'][] = FixtureIds::id('alfa_orders', $orderC);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $orderC)->execute();
    $c = array_combine(array_keys($customSpecs), array_map('intval', $placedC->lineIds));
    $storeAsStated($customSpecs, $placedC->lineIds);

    /** The pair a line stores, [gross, net]; $state reads a NULL as null and an absent column as '(missing)'. */
    $pairOf = static fn (array $lineState): array => [$lineState['custom_total_tax_incl'], $lineState['custom_total_tax_excl']];

    /** A line's money, without the operator's intent columns. */
    $moneyOf = static fn (array $lineState): array => array_diff_key($lineState, ['manual_discount_percent' => true, 'manual_discount_scope' => true]);

    // The engine's own custom-price line, asked independently of any writer.
    $contextC = OrderHelper::buildOrderPriceContext($orderC);
    $engine2x12 = $calculator->calculate($plainId, 2, $contextC, null, ExplicitPriceInstruction::perUnitTaxIncl(12.00));
    $enginePair = [$normal($engine2x12->getExplicitPriceTotalWithTax()?->getAmount()), $normal($engine2x12->getExplicitPriceTotal()?->getAmount())];

    $ct1 = $drive('saveOrderItem', $c['CS'], $orderC, $popup($c['CS'], $orderC, $plainId, 2, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '12.00',
    ]));
    $ct1r = $rest('updateLine', $orderC, $c['CSr'], ['custom_unit_price_tax_incl' => 12]);
    $afterCT1 = $state($c['CS']);
    $check('[CT1] Set 12.00 x 2 stores the custom price\'s own whole line as the engine computed it, 24.00 / 19.35, beside the unit instruction, and REST stores the identical row',
        ['errors' => $ct1['errors'], 'rest' => $ct1r, 'pair' => $pairOf($afterCT1), 'engine' => $enginePair,
            'unit' => $afterCT1['custom_unit_price_tax_incl'], 'twin' => $state($c['CSr']) === $afterCT1],
        ['errors' => [], 'rest' => $noThrow, 'pair' => ['24.00000000', '19.35000000'], 'engine' => ['24.00000000', '19.35000000'],
            'unit' => '12.00000000', 'twin' => true]);

    $drive('saveOrderItem', $c['CS'], $orderC, $popup($c['CS'], $orderC, $plainId, 2, [
        'manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $rest('updateLine', $orderC, $c['CSr'], ['manual_discount_percent' => 10, 'manual_discount_scope' => 'apply_to_custom_price']);
    $onCT2 = $state($c['CS']);
    $onCT2r = $state($c['CSr']);
    $drive('saveOrderItem', $c['CS'], $orderC, $popup($c['CS'], $orderC, $plainId, 2, [
        'manual_discount_percent' => '10.00', 'manual_discount_scope' => 'exclude_custom_price',
    ]));
    $rest('updateLine', $orderC, $c['CSr'], ['manual_discount_scope' => 'exclude_custom_price']);
    $offCT2 = $state($c['CS']);
    // RE-AUTHORED 2026-10-05 (unit F; INDEX-v2 3.2 F-2.1): the line set at 12.00
    // x 2 is kept by the tick, so its cut comes off the gross and the net is
    // the split of 21.60 at the stored 24%, 17.42 (it was 17.41).
    $check('[CT2] the tick on cuts the line to 21.60 / 17.42 and leaves the pair standing; the tick off returns every money column to the Set-time row; both doors identical at each step',
        ['on' => [$onCT2['total_price_tax_incl'], $onCT2['total_price_tax_excl'], $pairOf($onCT2)], 'on_twin' => $onCT2r === $onCT2,
            'off' => $moneyOf($offCT2) === $moneyOf($afterCT1), 'off_twin' => $state($c['CSr']) === $offCT2],
        ['on' => ['21.60000000', '17.42000000', ['24.00000000', '19.35000000']], 'on_twin' => true,
            'off' => true, 'off_twin' => true]);

    $ct3 = $drive('saveOrderItem', $c['CS'], $orderC, $popup($c['CS'], $orderC, $plainId, 3, ['manual_discount_percent' => '10.00']));
    $ct3r = $rest('updateLine', $orderC, $c['CSr'], ['quantity' => 3]);
    $afterCT3 = $state($c['CS']);
    // Re-extended from the rate (w19-custom-rate-quantity-edit-gross C): 12.00 x 3
    // = 36.00, split at the frozen 24%: 3600 / 1.24 = 2903.2, rounded once 29.03.
    // (The superseded rescale, 19.35 x 3 / 2 = 29.025, happens to round to the
    // same cent here.) Re-labelled 2026-09-25 for w19-custom-rate-quantity-edit-gross
    // C; the figures are unchanged.
    $check('[CT3] a quantity-only edit re-extends the custom rate (w19-custom-rate-quantity-edit-gross C): 2 -> 3 is 12.00 x 3 = 36.00 / 29.03, the unit instruction 12.00 unchanged, and REST stores the identical row',
        ['errors' => $ct3['errors'], 'rest' => $ct3r, 'pair' => $pairOf($afterCT3),
            'expected' => [sprintf('%.8F', 1200 * 3 / 100), sprintf('%.8F', round(1200 * 3 / 1.24) / 100)],
            'total' => [$afterCT3['total_price_tax_incl'], $afterCT3['total_price_tax_excl']],
            'unit' => $afterCT3['custom_unit_price_tax_incl'], 'twin' => $state($c['CSr']) === $afterCT3],
        ['errors' => [], 'rest' => $noThrow, 'pair' => ['36.00000000', '29.03000000'],
            'expected' => ['36.00000000', '29.03000000'],
            'total' => ['36.00000000', '29.03000000'],
            'unit' => '12.00000000', 'twin' => true]);

    // RE-AUTHORED 2026-09-25 (w17-custom-price-quantity-edit-parity Part 2): the
    // owner ruled that a quantity edit stores the saving as base - final
    // (MONEY-12). The 2 -> 3 edit already stores 37.50 - 29.03 = 8.47 (it used
    // to store the rescaled 8.48), and a plain line 1.21 (not 1.22), so the
    // tick on then off returns the whole money row exactly.

    /** base_total_tax_excl - total_price_tax_excl of a stored line, as a normalised amount. */
    $baseMinusFinal = static fn (array $lineState): string => sprintf(
        '%.8F',
        ($minor($lineState['base_total_tax_excl']) - $minor($lineState['total_price_tax_excl'])) / 100,
    );

    $drive('saveOrderItem', $c['CS'], $orderC, $popup($c['CS'], $orderC, $plainId, 3, [
        'manual_discount_percent' => '10.00', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $rest('updateLine', $orderC, $c['CSr'], ['manual_discount_scope' => 'apply_to_custom_price']);
    $drive('saveOrderItem', $c['CS'], $orderC, $popup($c['CS'], $orderC, $plainId, 3, [
        'manual_discount_percent' => '10.00', 'manual_discount_scope' => 'exclude_custom_price',
    ]));
    $rest('updateLine', $orderC, $c['CSr'], ['manual_discount_scope' => 'exclude_custom_price']);
    $offCT7 = $state($c['CS']);

    $drive('saveOrderItem', $c['CN'], $orderC, $popup($c['CN'], $orderC, $plainId, 3));
    $rest('updateLine', $orderC, $c['CNr'], ['quantity' => 3]);
    $qtyCN = $state($c['CN']);
    $drive('saveOrderItem', $c['CN'], $orderC, $popup($c['CN'], $orderC, $plainId, 3, ['manual_discount_percent' => '10']));
    $rest('updateLine', $orderC, $c['CNr'], ['manual_discount_percent' => 10]);
    $drive('saveOrderItem', $c['CN'], $orderC, $popup($c['CN'], $orderC, $plainId, 3, ['manual_discount_percent' => '0']));
    $rest('updateLine', $orderC, $c['CNr'], ['manual_discount_percent' => 0]);
    $offCN = $state($c['CN']);

    $check('[CT7] after a quantity edit (2 -> 3) the saving is already base - final, 37.50 - 29.03 = 8.47 (w17 Part 2), and the tick on then off returns the whole money row exactly; a plain line the same (1.21); both doors identical',
        [
            'custom' => [
                'rest' => $moneyOf($offCT7) === $moneyOf($afterCT3),
                'saving' => [$afterCT3['discount_amount_tax_excl'], $offCT7['discount_amount_tax_excl']],
                'base_minus_final' => $baseMinusFinal($offCT7),
                'twin' => $state($c['CSr']) === $offCT7,
            ],
            'plain' => [
                'rest' => $moneyOf($offCN) === $moneyOf($qtyCN),
                'saving' => [$qtyCN['discount_amount_tax_excl'], $offCN['discount_amount_tax_excl']],
                'base_minus_final' => $baseMinusFinal($offCN),
                'twin' => $state($c['CNr']) === $offCN,
            ],
        ],
        [
            'custom' => ['rest' => true, 'saving' => ['8.47000000', '8.47000000'], 'base_minus_final' => '8.47000000', 'twin' => true],
            'plain' => ['rest' => true, 'saving' => ['1.21000000', '1.21000000'], 'base_minus_final' => '1.21000000', 'twin' => true],
        ]);

    $pairBeforeClear = $pairOf($state($c['CS']));
    $ct4 = $drive('saveOrderItem', $c['CS'], $orderC, $popup($c['CS'], $orderC, $plainId, 3, [
        'custom_price_action' => 'clear', 'manual_discount_percent' => '10.00',
    ]));
    $ct4r = $rest('updateLine', $orderC, $c['CSr'], ['custom_unit_price_tax_incl' => null]);
    $afterCT4 = $state($c['CS']);
    $check('[CT4] Clear removes the pair with the custom price at both doors: the line held 36.00 / 29.03 and now holds NULL, NULL, never a custom whole line beside no custom price',
        ['errors' => $ct4['errors'], 'rest' => $ct4r, 'before' => $pairBeforeClear, 'unit' => $afterCT4['custom_unit_price_tax_incl'],
            'pair' => $pairOf($afterCT4), 'twin' => $state($c['CSr']) === $afterCT4],
        ['errors' => [], 'rest' => $noThrow, 'before' => ['36.00000000', '29.03000000'], 'unit' => null,
            'pair' => [null, null], 'twin' => true]);

    $idsOfC = static fn (): array => array_map('intval', $other->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$orderC}")->loadColumn() ?: []);
    $beforeNew = $idsOfC();
    $ct5 = $drive('saveOrderItem', 0, $orderC, [
        'jform' => ['id' => 0, 'id_order' => $orderC, 'id_item' => $plainId, 'quantity' => 2],
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '12.00', 'manual_discount_percent' => '',
    ]);
    $newPopup = array_values(array_diff($idsOfC(), $beforeNew));
    $beforeNewRest = $idsOfC();
    $ct5r = $rest('addLine', $orderC, 0, ['id_item' => $plainId, 'quantity' => 2, 'custom_unit_price_tax_incl' => 12]);
    $newRest = array_values(array_diff($idsOfC(), $beforeNewRest));
    $check('[CT5] a new line priced at a custom 12.00 x 2 stores the pair from its first write, in the popup and through REST addLine, identically',
        ['errors' => $ct5['errors'], 'rest' => $ct5r, 'one_each' => [\count($newPopup), \count($newRest)],
            'pair' => $newPopup !== [] ? $pairOf($state($newPopup[0])) : '(no line)',
            'twin' => $newPopup !== [] && $newRest !== [] && $state($newPopup[0]) === $state($newRest[0])],
        ['errors' => [], 'rest' => $noThrow, 'one_each' => [1, 1],
            'pair' => ['24.00000000', '19.35000000'], 'twin' => true]);

    $check('[CT6] a custom-priced line written before the columns (SC, placed without them, as the ALTER left every existing line) is never backfilled: after every Leave write above its pair is still NULL, and its tick used the rebuild from 2 x 12.00 at its frozen 24% ([SC4])',
        [$state($t['SC'])['custom_unit_price_tax_incl'], $pairOf($state($t['SC']))],
        ['12.00000000', [null, null]]);

    // LEAVE RE-EXTENDS THE RATE (w19-custom-rate-quantity-edit-gross C;
    // re-authored 2026-09-25). The pair set at 1 is 12.00 / 9.68 (9.677
    // rounded). A quantity-only edit to N re-extends the rate, 12.00 x N, split
    // at the line's frozen 24%: at 10 the pair is 120.00 / 96.77, what a fresh
    // Set at 10 prices (the superseded rescale gave 96.80). The tick on cuts
    // that pair, so Leave and Set store the same net, and the tick off returns
    // to the pair exactly.
    $cqLeave = [];
    $cqSet = [];
    $cqGap = [];
    $cqRestored = [];
    $cqTwins = [];

    foreach ($cqQuantities as $cqN) {
        [$leaveId, $leaveRestId, $setId, $setRestId] = [$c['CQ' . $cqN], $c['CQ' . $cqN . 'r'], $c['CQ' . $cqN . 's'], $c['CQ' . $cqN . 'sr']];

        $drive('saveOrderItem', $leaveId, $orderC, $popup($leaveId, $orderC, $plainId, 1, [
            'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '12.00',
        ]));
        $rest('updateLine', $orderC, $leaveRestId, ['custom_unit_price_tax_incl' => 12]);
        $drive('saveOrderItem', $leaveId, $orderC, $popup($leaveId, $orderC, $plainId, $cqN));
        $rest('updateLine', $orderC, $leaveRestId, ['quantity' => $cqN]);
        $qtyState = $state($leaveId);

        $drive('saveOrderItem', $leaveId, $orderC, $popup($leaveId, $orderC, $plainId, $cqN, [
            'manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price',
        ]));
        $rest('updateLine', $orderC, $leaveRestId, ['manual_discount_percent' => 10, 'manual_discount_scope' => 'apply_to_custom_price']);
        $leaveOn = $state($leaveId);

        $drive('saveOrderItem', $setId, $orderC, $popup($setId, $orderC, $plainId, $cqN, [
            'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '12.00',
            'manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price',
        ]));
        $rest('updateLine', $orderC, $setRestId, [
            'quantity' => $cqN, 'custom_unit_price_tax_incl' => 12,
            'manual_discount_percent' => 10, 'manual_discount_scope' => 'apply_to_custom_price',
        ]);
        $setOn = $state($setId);

        $leaveTwin = $state($leaveRestId) === $leaveOn;

        $drive('saveOrderItem', $leaveId, $orderC, $popup($leaveId, $orderC, $plainId, $cqN, [
            'manual_discount_percent' => '10.00', 'manual_discount_scope' => 'exclude_custom_price',
        ]));
        $rest('updateLine', $orderC, $leaveRestId, ['manual_discount_scope' => 'exclude_custom_price']);

        $cqLeave[$cqN] = [$leaveOn['total_price_tax_incl'], $leaveOn['total_price_tax_excl'], $pairOf($leaveOn)];
        $cqSet[$cqN] = [$setOn['total_price_tax_incl'], $setOn['total_price_tax_excl'], $pairOf($setOn)];
        $cqGap[$cqN] = $minor($leaveOn['total_price_tax_excl'] ?? 0) - $minor($setOn['total_price_tax_excl'] ?? 0);
        $cqRestored[$cqN] = $moneyOf($state($leaveId)) === $moneyOf($qtyState);
        $cqTwins[$cqN] = [$leaveTwin, $state($setRestId) === $setOn, $state($leaveRestId) === $state($leaveId)];
    }

    // RE-AUTHORED 2026-10-05 (unit F; INDEX-v2 3.2 F-2.1): the pair Leave
    // re-extends is unchanged, 12.00 x N split at the stored 24%, and the tick
    // on a KEPT line cuts the gross and splits what is left: 108.00 / 1.24 =
    // 87.10, 270.00 / 1.24 = 217.74, 1080.00 / 1.24 = 870.97. RE-AUTHORED
    // AGAIN the same day (unit F fix pass, review B3; owner ruling w28 model G,
    // "one split of the total"): a FRESH Set with the tick on follows the same
    // rule through the chain the engine charged, so Set stores 87.10, 217.74
    // and 870.97 too (it cut its net on its own: 87.09, 217.75). Leave and Set
    // agree again, as they did before unit F.
    $check('[CT8] after a quantity-only edit Leave re-extends the custom rate and splits it at the line\'s stored rate; with the tick on (10%) the cut comes off the gross and the net is the split of what is left, on the kept line and on a fresh Set alike: 12.00 set at 1, then 10 / 25 / 100: Leave and Set both 108.00 / 87.10, 270.00 / 217.74, 1080.00 / 870.97; the tick off returns the quantity-edited row exactly; both doors identical',
        ['leave' => $cqLeave, 'set' => $cqSet, 'gap_minor' => $cqGap, 'restored' => $cqRestored, 'twins' => $cqTwins],
        [
            'leave' => [
                10 => ['108.00000000', '87.10000000', ['120.00000000', '96.77000000']],
                25 => ['270.00000000', '217.74000000', ['300.00000000', '241.94000000']],
                100 => ['1080.00000000', '870.97000000', ['1200.00000000', '967.74000000']],
            ],
            'set' => [
                10 => ['108.00000000', '87.10000000', ['120.00000000', '96.77000000']],
                25 => ['270.00000000', '217.74000000', ['300.00000000', '241.94000000']],
                100 => ['1080.00000000', '870.97000000', ['1200.00000000', '967.74000000']],
            ],
            'gap_minor' => [10 => 0, 25 => 0, 100 => 0],
            'restored' => [10 => true, 25 => true, 100 => true],
            'twins' => [10 => [true, true, true], 25 => [true, true, true], 100 => [true, true, true]],
        ]);

    // ══ [CP] THE CHECKOUT FREEZE CARRIES THE PAIR (w10a-q1) ══════════════════
    // "AT PLACEMENT the cart's custom-price instruction and its pricing
    // provenance are carried onto the order line." A cart line reaches the
    // freeze priced by the call the cart hydrator makes, with the instruction
    // read from the cart line's stored column; the freeze is the checkout's own
    // method and the insert is OrderCreator's.
    echo "[CP] a cart line's custom price is placed with its own whole-line net and gross (w10a-q1)\n";

    $freeze = new \ReflectionMethod(OrderPlacement::class, 'freezeLineFromCartItem');
    $placement = (new \ReflectionClass(OrderPlacement::class))->newInstanceWithoutConstructor();

    /** A cart line as the hydrator hands it to the freeze, priced by the given result. */
    $cartLine = static fn (int $itemId, int $qty, object $price): object => (object) [
        'id_item' => $itemId, 'combination_id' => null, 'quantity' => $qty,
        'data' => (object) ['sku' => $tag . '-CP', 'gtin' => null, 'mpn' => null, 'weight' => 1, 'is_virtual' => 0, 'price' => $price],
    ];

    $frozenCustom = $freeze->invoke($placement, $cartLine($plainId, 2, $calculator->calculate(
        $plainId, 2, $contextC, null, ExplicitPriceInstruction::fromStoredColumn('12.00000000'),
    )));
    $frozenPlain = $freeze->invoke($placement, $cartLine($plainId, 2, $calculator->calculate(
        $plainId, 2, $contextC, null, ExplicitPriceInstruction::fromStoredColumn(null),
    )));
    $placedP = OrderCreator::create(draft: $orderDraft([$frozenCustom, $frozenPlain]));
    $orderP = (int) $placedP->orderId;
    $created['orders'][] = FixtureIds::id('alfa_orders', $orderP);
    [$cpCustom, $cpPlain] = array_map('intval', $placedP->lineIds);
    $check('[CP1] placed from a cart line at a custom 12.00 x 2, the order line stores the pair the cart\'s engine result computed, 24.00 / 19.35, beside the unit instruction; a line with no custom price stores NULL, NULL',
        ['custom' => [$state($cpCustom)['custom_unit_price_tax_incl'], $pairOf($state($cpCustom))],
            'plain' => [$state($cpPlain)['custom_unit_price_tax_incl'], $pairOf($state($cpPlain))]],
        ['custom' => ['12.00000000', ['24.00000000', '19.35000000']],
            'plain' => [null, [null, null]]]);

    // ══ [CX] A SEQUENTIAL TAX CHAIN (lane A2 fix pass, F2) ═══════════════════
    // The reviewer's cases: 17.5% then 1.5%, compounding (effective 19.2625%,
    // stored as 19.263 in the 3-decimal tax_rate). The demo's own taxes are one
    // 24% rule that says "only this tax", which pre-empts any chain, so the
    // chain is priced by the engine's own compute() with in-memory tax rows (the
    // shape pricing/explicit-price-suite.php drives), frozen by the checkout's
    // own freeze and inserted by OrderCreator. From there every Leave edit runs
    // through the shipped writer at both doors. The Set side is the Set
    // branch's own money path (fromPriceResult(), then the model's
    // withManualDiscount()) on that same engine result.
    echo "[CX] under a 17.5% then 1.5% chain, at the placed quantity, the tick on then off restores the line exactly, and Leave stores what Set stores (lane A2 F2)\n";

    $chainTaxes = [
        (object) ['id' => 930001, 'ordering' => 0, 'value' => 17.5, 'behavior' => 2, 'item_id' => 0, 'name' => 'Seq A ' . $tag],
        (object) ['id' => 930002, 'ordering' => 1, 'value' => 1.5, 'behavior' => 2, 'item_id' => 0, 'name' => 'Seq B ' . $tag],
    ];
    $chainEngine = new PriceComputationEngine();
    $chainContext = PriceContext::forIndex((int) $currency->getId(), 0, 0);

    /** The engine's result for a custom-priced line under the chain. */
    $chainPriced = static fn (int $qty, float $baseNet, float $customUnit): object => $chainEngine->compute(
        $plainId,
        $qty,
        [(object) ['value' => $baseNet, 'quantity_start' => null, 'quantity_end' => null,
            'override_value' => null, 'override_type' => 'start', 'publish_up' => null, 'publish_down' => null]],
        [],
        $chainTaxes,
        $chainContext,
        ExplicitPriceInstruction::perUnitTaxIncl($customUnit),
    );

    $orderModelCT = $factory->createModel('Order', 'Administrator', ['ignore_request' => true]);
    $setBranch = new \ReflectionMethod($orderModelCT, 'withManualDiscount');

    /** What the Set branch writes for this engine result with a manual cut, in hundredths. */
    $setSide = static fn (object $result, int $hundredths, int $qty): array => $setBranch->invoke(
        $orderModelCT,
        OrderLineMoney::fromPriceResult($result),
        $hundredths,
        $currency,
        $qty,
    )->toColumns();

    $chainCases = [
        '10k' => [1, 10000.00, 10000.00],
        '50k' => [1, 50000.00, 50000.00],
        '3q'  => [3, 3000.00, 3333.33],
    ];
    $chainResults = [];
    $chainLines = [];

    foreach ($chainCases as $case => [$qty, $baseNet, $customUnit]) {
        $chainResults[$case] = $chainPriced($qty, $baseNet, $customUnit);
        $frozenLine = $freeze->invoke($placement, $cartLine($plainId, $qty, $chainResults[$case]));
        $chainLines[$case] = $frozenLine;
        $chainLines[$case . 'r'] = $frozenLine;
    }

    // A line written before the columns: the same 10k line, stored without its pair once placed (placement writes
    // the pair the checkout's money carries for every custom-priced line).
    $chainLines['L'] = $chainLines['10k'];

    $placedX = OrderCreator::create(draft: $orderDraft(array_values($chainLines)));
    $orderX = (int) $placedX->orderId;
    $created['orders'][] = FixtureIds::id('alfa_orders', $orderX);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $orderX)->execute();
    $x = array_combine(array_keys($chainLines), array_map('intval', $placedX->lineIds));
    $db->setQuery("UPDATE `{$p}alfa_order_items` SET custom_total_tax_excl = NULL, custom_total_tax_incl = NULL WHERE id = " . $x['L'])->execute();

    $placedPairs = [];
    $enginePairs = [];

    foreach (array_keys($chainCases) as $case) {
        $placedPairs[$case] = [$pairOf($state($x[$case])), $state($x[$case])['tax_rate']];
        $enginePairs[$case] = [[
            $normal($chainResults[$case]->getExplicitPriceTotalWithTax()?->getAmount()),
            $normal($chainResults[$case]->getExplicitPriceTotal()?->getAmount()),
        ], '19.26300000'];
    }

    // RE-WORDED 2026-10-05 (unit F; INDEX-v2 3.2 F-3): the placed pair is the
    // engine's, and the stored three-decimal rate is the tax context money
    // derived from the line is split at from here on (no schema change); the
    // two can differ by cents in the net and the VAT, never in the gross.
    $check('[CX1] each chain line is placed with the pair the engine computed (10k: 10000.00 / 8384.87, 50k: 50000.00 / 41924.33), beside the 3-decimal effective rate 19.263, which cannot rebuild that net and which money derived from the line is split at',
        ['placed' => $placedPairs, 'headline' => [$placedPairs['10k'][0], $placedPairs['50k'][0]]],
        ['placed' => $enginePairs, 'headline' => [['10000.00000000', '8384.87000000'], ['50000.00000000', '41924.33000000']]]);

    /** The money columns the Set branch decides, from a toColumns() map, normalised. */
    $setMoney = static fn (array $columns): array => array_map($normal, [
        'total_price_tax_incl' => $columns['total_price_tax_incl'] ?? null,
        'total_price_tax_excl' => $columns['total_price_tax_excl'] ?? null,
        'unit_price_tax_incl' => $columns['unit_price_tax_incl'] ?? null,
        'unit_price_tax_excl' => $columns['unit_price_tax_excl'] ?? null,
        'discount_amount_tax_incl' => $columns['discount_amount_tax_incl'] ?? null,
        'discount_amount_tax_excl' => $columns['discount_amount_tax_excl'] ?? null,
        'discount_percent' => $columns['discount_percent'] ?? null,
        'custom_total_tax_incl' => $columns['custom_total_tax_incl'] ?? null,
        'custom_total_tax_excl' => $columns['custom_total_tax_excl'] ?? null,
    ]);
    // In $setMoney's key order, so the two compare with ===.
    $rowMoney = static fn (array $lineState): array => array_merge($setMoney([]), array_intersect_key($lineState, $setMoney([])));

    $onLeave = [];
    $onSet = [];
    $onTwins = [];
    $offRestored = [];
    $offTwins = [];

    foreach ($chainCases as $case => [$qty]) {
        $placedState = $state($x[$case]);

        $drive('saveOrderItem', $x[$case], $orderX, $popup($x[$case], $orderX, $plainId, $qty, [
            'manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price',
        ]));
        $rest('updateLine', $orderX, $x[$case . 'r'], ['manual_discount_percent' => 10, 'manual_discount_scope' => 'apply_to_custom_price']);
        $onState = $state($x[$case]);
        $onLeave[$case] = $rowMoney($onState);
        $onSet[$case] = $setMoney($setSide($chainResults[$case], 1000, $qty));
        $onTwins[$case] = $state($x[$case . 'r']) === $onState;

        $drive('saveOrderItem', $x[$case], $orderX, $popup($x[$case], $orderX, $plainId, $qty, [
            'manual_discount_percent' => '10.00', 'manual_discount_scope' => 'exclude_custom_price',
        ]));
        $rest('updateLine', $orderX, $x[$case . 'r'], ['manual_discount_scope' => 'exclude_custom_price']);
        $offState = $state($x[$case]);
        $offRestored[$case] = $moneyOf($offState) === $moneyOf($placedState) ? true : [$moneyOf($placedState), $moneyOf($offState)];
        $offTwins[$case] = $state($x[$case . 'r']) === $offState;
    }

    // RE-AUTHORED 2026-10-05 (unit F; INDEX-v2 3.2 F-2.1 and F-3: "On a line with
    // more than one tax the net/VAT split can then differ by cents from what
    // fresh pricing stores (9,000.00: net 7,546.35 against 7,546.38); the gross
    // never differs"). A manual 10 with the tick on, kept by Leave, comes off
    // the gross and the net is the split of what is left at the stored 19.263.
    // The Set branch on the same engine result is fresh pricing: since the
    // fix pass of 2026-10-05 (review B3; owner ruling w28 model G) its cut
    // also comes off the gross, and its net is the split of what is left
    // through the chain the engine charged, 17.5% then 1.5%: 7546.38,
    // 37731.89 (it cut the pair's net on its own: 37731.90), 7546.37. The
    // gross is the same; the nets differ by the stored three-decimal rate.
    $grossNet = static fn (array $money): array => [$money['total_price_tax_incl'] ?? null, $money['total_price_tax_excl'] ?? null];
    $check('[CX2] a manual 10 with the tick on, kept by Leave, comes off the gross and the net is the split at the stored 19.263 (10k: 9000.00 / 7546.35; 50k: 45000.00 / 37731.74; 3 units: 8999.99 / 7546.34); the Set branch cuts the same gross and splits it through the engine\'s chain (7546.38, 37731.89, 7546.37); REST stores the identical row',
        ['leave' => array_map($grossNet, $onLeave), 'set' => array_map($grossNet, $onSet), 'twins' => $onTwins],
        [
            'leave' => ['10k' => ['9000.00000000', '7546.35000000'], '50k' => ['45000.00000000', '37731.74000000'], '3q' => ['8999.99000000', '7546.34000000']],
            'set' => ['10k' => ['9000.00000000', '7546.38000000'], '50k' => ['45000.00000000', '37731.89000000'], '3q' => ['8999.99000000', '7546.37000000']],
            'twins' => array_fill_keys(array_keys($chainCases), true),
        ]);

    $check('[CX3] the tick off again returns every money column to the placed row exactly (10k net 8384.87, never 8384.83; 50k 41924.33, never 41924.15), at both doors',
        ['restored' => $offRestored, 'twins' => $offTwins],
        ['restored' => array_fill_keys(array_keys($chainCases), true), 'twins' => array_fill_keys(array_keys($chainCases), true)]);

    // THE LEGACY PATH, STATED EXACTLY. A custom-priced line whose pair is NULL
    // was written before the columns existed; nothing backfills it, so its
    // pre-manual amounts are still rebuilt from the custom unit x quantity in
    // the gross and the net divided out at its stored 3-decimal rate. Exact on
    // a single rate ([SC4]); under this chain the rebuilt net is
    // 10000.00 / 1.19263 = 8384.83 against the 8384.87 the engine charged.
    $legacyPlaced = $state($x['L']);
    $drive('saveOrderItem', $x['L'], $orderX, $popup($x['L'], $orderX, $plainId, 1, [
        'manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $drive('saveOrderItem', $x['L'], $orderX, $popup($x['L'], $orderX, $plainId, 1, [
        'manual_discount_percent' => '10.00', 'manual_discount_scope' => 'exclude_custom_price',
    ]));
    $legacyOff = $state($x['L']);
    // RE-WORDED 2026-10-05 (unit F; INDEX-v2 3.2 F-3): the rebuild is the split
    // at the stored rate, the one this unit applies to all frozen money; the
    // figures stand. The expected net is stated by the suite's own integer
    // split, no longer by a float factor.
    $check('[CX4] a chain line written before the columns keeps the rebuild, unbackfilled: its pair stays NULL, and the tick on then off leaves 10000.00 / 8384.83, the split at the stored 19.263, where the placed line charged 8384.87',
        [$pairOf($legacyPlaced), $pairOf($legacyOff), $legacyPlaced['total_price_tax_excl'], $legacyOff['total_price_tax_incl'], $legacyOff['total_price_tax_excl'],
            sprintf('%.8F', $splitAt(1000000, 19263) / 100)],
        [[null, null], [null, null], '8384.87000000', '10000.00000000', '8384.83000000', '8384.83000000']);

    // ══ [CSCH] THE PAIR'S TWO COLUMNS ════════════════════════════════════════
    $liveCT = [];

    foreach ($other->setQuery("SHOW FULL COLUMNS FROM `{$p}alfa_order_items` WHERE Field IN ('custom_total_tax_excl', 'custom_total_tax_incl')")->loadAssocList() ?: [] as $column) {
        $liveCT[$column['Field']] = [$column['Type'], $column['Null'], $column['Default']];
    }

    ksort($liveCT);
    $liveOrder = array_values(array_intersect(
        array_map('strval', $other->setQuery("SHOW COLUMNS FROM `{$p}alfa_order_items`")->loadColumn() ?: []),
        ['custom_unit_price_tax_incl', 'custom_total_tax_excl', 'custom_total_tax_incl', 'manual_discount_percent'],
    ));
    $check('[CSCH1] the installer declares the pair as nullable whole-line money directly after the unit instruction, and the live table carries it identically, in the same place',
        [
            'declared' => (bool) preg_match(
                '/`custom_unit_price_tax_incl` [^\n]*\n\s*`custom_total_tax_excl` decimal\(24,8\) DEFAULT NULL COMMENT [^\n]*\n\s*`custom_total_tax_incl` decimal\(24,8\) DEFAULT NULL COMMENT /',
                $itemsBlock,
            ),
            'live' => $liveCT,
            'order' => $liveOrder,
        ],
        [
            'declared' => true,
            'live' => ['custom_total_tax_excl' => ['decimal(24,8)', 'YES', null], 'custom_total_tax_incl' => ['decimal(24,8)', 'YES', null]],
            'order' => ['custom_unit_price_tax_incl', 'custom_total_tax_excl', 'custom_total_tax_incl', 'manual_discount_percent'],
        ]);

    // ══ [KL] A REFUSED SAVE KEEPS WHAT THE OPERATOR TYPED ════════════════════
    // The owner's standing rule: a refusal keeps the operator's input. The
    // popup used to come back from a refused Save rendered from the stored
    // line: the command back on Leave, the typed amount, quantity and discount
    // gone, and a new line's product and options with them (ORDERLINE
    // review-rulings F3; integrator decision 2026-09-25). It follows the
    // payment and shipment modals now: the refusal keeps the post for that
    // line and redirects with kept=1, the one open that reads it back. Every
    // popup here is rendered by the REAL order view for its URL, and "what it
    // shows" is the form a browser posts from it.
    echo "[KL] a refused popup Save comes back with what was typed, and writes nothing\n";

    // Their own order: KP/KT are twins (same name, so the same codes).
    $keptSpecs = [
        'KP'  => $line($plainId, 2, $flat(2000, 1613), 'Kept plain line ' . $run),
        'KT'  => $line($plainId, 2, $flat(2000, 1613), 'Kept plain line ' . $run),
        'KB'  => $line($variantId, 3, $flat(3720, 3000), 'Kept variant line ' . $run, null, $comboIds['a']),
        'KPL' => $line($payloadItemId, 2, $flat(3000, 2419), 'Kept payload line ' . $run),
        // [KL10]/[KL11]: payload twins of KPL, each on its own frozen composition.
        'KU'  => $line($payloadItemId, 2, $flat(3000, 2419), 'Kept upload line ' . $run),
        'KR'  => $line($payloadItemId, 2, $flat(3000, 2419), 'Kept untouched line ' . $run),
    ];
    $placedK = OrderCreator::create(draft: $orderDraft(array_values($keptSpecs)));
    $orderK = (int) $placedK->orderId;
    $created['orders'][] = FixtureIds::id('alfa_orders', $orderK);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $orderK)->execute();
    $k = array_combine(array_keys($keptSpecs), array_map('intval', $placedK->lineIds));
    $storeAsStated($keptSpecs, $placedK->lineIds);

    // KB froze Small and KPL a composition, as the main order's B and PL did.
    foreach ([
        ['KB', $fieldId, $valueIds['a'], null],
        ['KPL', $payloadFieldId, $payloadValues['one'], $storedDesign],
        ['KU', $payloadFieldId, $payloadValues['one'], $storedDesign],
        ['KR', $payloadFieldId, $payloadValues['one'], $storedDesign],
    ] as [$key, $frozenField, $frozenValue, $frozenPayload]) {
        $frozen = (object) [
            'id_order_item' => $k[$key], 'id_order' => $orderK, 'id_item_field' => $frozenField,
            'id_item_field_value' => $frozenValue, 'field_label' => json_encode(['en_gb' => 'Frozen ' . $key]),
            'value_text' => json_encode(['en_gb' => 'Frozen value']), 'payload' => $frozenPayload,
            'price_impact_tax_excl' => 0, 'price_impact_tax_incl' => 0,
        ];
        $db->insertObject('#__alfa_order_item_fields', $frozen, 'id');
    }

    $keptKey = static fn (int $lineId): string => 'com_alfa.edit.order.item.' . $orderK . '.' . $lineId;
    $lineCountK = static fn (): int => (int) $other->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id_order = {$orderK}")->loadResult();
    $said = static fn (string $key, ...$args): string => htmlspecialchars(
        $args === [] ? \Joomla\CMS\Language\Text::_($key) : \Joomla\CMS\Language\Text::sprintf($key, ...$args),
        ENT_QUOTES,
        'UTF-8',
    );

    /** Where a task sent the popup. */
    $sentTo = static function (array $driven): array {
        parse_str((string) parse_url((string) ($driven['redirect'] ?? ''), PHP_URL_QUERY), $query);

        return [
            'layout' => (string) ($query['layout'] ?? ''),
            'id' => (int) ($query['id'] ?? 0),
            'id_order' => (int) ($query['id_order'] ?? 0),
            'kept' => (int) ($query['kept'] ?? 0),
        ];
    };

    /**
     * The popup as the real order view renders it for its URL. `kept` is the
     * flag only a refused Save's redirect carries; the order screen opens the
     * popup without it.
     */
    $viewPopup = static function (int $lineId, bool $kept = false) use ($app, $factory, $superId, $orderK): string {
        $input = $app->getInput();
        $input->set('id', $lineId);
        $input->set('id_order', $orderK);
        $input->set('kept', $kept ? 1 : null);
        $app->loadIdentity(new User($superId));
        $level = ob_get_level();

        try {
            $document = $app->getDocument();
            $document->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');
            $document->setToolbar(
                'toolbar',
                Factory::getContainer()->get(\Joomla\CMS\Toolbar\ToolbarFactoryInterface::class)->createToolbar('toolbar'),
            );

            $view = $factory->createView('Order', 'Administrator', 'Html', ['base_path' => JPATH_COMPONENT_ADMINISTRATOR]);
            $view->setModel($factory->createModel('Order', 'Administrator', ['ignore_request' => true]), true);
            $view->setDocument($document);
            $view->setLayout('edit_order_item');

            ob_start();
            $view->display();
            $html = (string) ob_get_contents();
        } catch (\Throwable $e) {
            $html = 'RENDER FAILED: ' . $e::class . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine();
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            $input->set('id', null);
            $input->set('id_order', null);
            $input->set('kept', null);
            $app->loadIdentity(new User(0));
        }

        return $html;
    };

    /** What the popup shows, read as the form a browser posts from it. */
    $shows = static function (string $html) use ($formPostOf): array {
        $post = $formPostOf($html);
        $page = new \DOMDocument();
        $page->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $choices = [];

        foreach ((new \DOMXPath($page))->query("//input[@name='custom_price_action'][@checked]") as $choice) {
            $choices[] = $choice->getAttribute('value');
        }

        return [
            'choices' => $choices,
            'amount' => $post['custom_unit_price_tax_incl'] ?? null,
            'quantity' => $post['jform']['quantity'] ?? null,
            'manual' => $post['manual_discount_percent'] ?? null,
            'product' => (int) ($post['jform']['id_item'] ?? 0),
        ];
    };

    /** The operator's edit of an opened popup: its own post with the typed values in. */
    $typed = static fn (int $lineId, array $jform, array $extra = []): array => $withPost($formPostOf($viewPopup($lineId)), $jform, $extra);

    $precisionSaid = $said('COM_ALFA_ORDER_ITEM_ERROR_CUSTOM_PRICE_PRECISION', Currency::SCALE_MAX, ExplicitPriceInstruction::MAX_SIGNIFICANT_DIGITS);

    // [KL1] a refusal at the controller's decoder, on an existing line.
    $beforeKP = $state($k['KP']);
    $kl1 = $drive('saveOrderItem', $k['KP'], $orderK, $typed($k['KP'], ['quantity' => '5'], [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '0.123456789', 'manual_discount_percent' => '7.5',
        'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $kl1Html = $viewPopup($k['KP'], true);
    $check('[KL1] ★ a refused Save of an existing line (Set 0.123456789, beyond the unit-rate precision; quantity 5; manual 7.5 applied to the custom price) is said, writes nothing and redirects with kept=1; the redisplay shows Set, and only Set, with the typed amount, quantity 5, manual 7.5 and the tick on',
        ['said' => $kl1['errors'], 'sent' => $sentTo($kl1), 'row' => $state($k['KP']), 'shows' => $shows($kl1Html), 'tick' => $formPostOf($kl1Html)['manual_discount_scope'] ?? null],
        [
            'said' => [$precisionSaid],
            'sent' => ['layout' => 'edit_order_item', 'id' => $k['KP'], 'id_order' => $orderK, 'kept' => 1],
            'row' => $beforeKP,
            'shows' => ['choices' => ['set'], 'amount' => '0.123456789', 'quantity' => '5', 'manual' => '7.5', 'product' => $plainId],
            'tick' => 'apply_to_custom_price',
        ]);

    // [KL2] the redisplay is a working form: only the amount is corrected.
    $kl2 = $drive('saveOrderItem', $k['KP'], $orderK, $withPost($formPostOf($kl1Html), [], ['custom_unit_price_tax_incl' => '9.50']));
    $twinKT = $drive('saveOrderItem', $k['KT'], $orderK, $typed($k['KT'], ['quantity' => '5'], [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '9.50', 'manual_discount_percent' => '7.5',
        'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $afterKP = $state($k['KP']);
    $check('[KL2] ★ with the amount corrected to 9.50 and nothing else touched, Save from the redisplay writes exactly what the typed post writes on a twin line (Set 9.50, quantity 5, manual 7.5 on the custom price), and the success forgets the kept post',
        [
            'errors' => [$kl2['errors'], $twinKT['errors']],
            'sent' => $sentTo($kl2)['layout'],
            'row' => $afterKP,
            'typed' => [$afterKP['custom_unit_price_tax_incl'], $afterKP['quantity'], $afterKP['manual_discount_percent']],
            'kept' => $app->getUserState($keptKey($k['KP'])),
        ],
        [
            'errors' => [[], []],
            'sent' => 'edit_order_item_return',
            'row' => $state($k['KT']),
            'typed' => ['9.50000000', '5.00000000', '7.50000000'],
            'kept' => null,
        ]);

    // [KL3] a refusal inside the line writer, then any other open.
    $beforeKP3 = $state($k['KP']);
    $kl3 = $drive('saveOrderItem', $k['KP'], $orderK, $typed($k['KP'], ['quantity' => '0'], ['manual_discount_percent' => '3']));
    $heldKL3 = \is_array($app->getUserState($keptKey($k['KP'])));
    $kl3Kept = $shows($viewPopup($k['KP'], true));
    $kl3Bare = $shows($viewPopup($k['KP']));
    $check('[KL3] ★ a refusal from the line writer (quantity 0) keeps the post too: the kept=1 redisplay shows quantity 0 and manual 3 over the stored line; opening the popup any other way (no kept=1) shows the stored line and forgets the post',
        [
            'said' => $kl3['errors'],
            'row' => $state($k['KP']),
            'held' => $heldKL3,
            'kept' => $kl3Kept,
            'bare' => $kl3Bare,
            'after' => $app->getUserState($keptKey($k['KP'])),
        ],
        [
            'said' => [$said('COM_ALFA_ORDER_ITEM_ERROR_QUANTITY_INVALID')],
            'row' => $beforeKP3,
            'held' => true,
            'kept' => ['choices' => ['leave'], 'amount' => null, 'quantity' => '0', 'manual' => '3', 'product' => $plainId],
            'bare' => ['choices' => ['leave'], 'amount' => null, 'quantity' => '5', 'manual' => '7.50', 'product' => $plainId],
            'after' => null,
        ]);

    // [KL4] a post is one line's.
    $drive('saveOrderItem', $k['KP'], $orderK, $typed($k['KP'], ['quantity' => '0']));
    $kl4B = $shows($viewPopup($k['KB'], true));
    $kl4New = $shows($viewPopup(0, true));
    $check('[KL4] a post kept for one line never fills another: the variant line\'s popup and a new line\'s, even opened with kept=1, show their own values, and the first line\'s post is still held for its own redisplay',
        ['B' => $kl4B, 'new' => $kl4New, 'held' => \is_array($app->getUserState($keptKey($k['KP'])))],
        [
            'B' => ['choices' => ['leave'], 'amount' => null, 'quantity' => '3', 'manual' => '0.00', 'product' => $variantId],
            'new' => ['choices' => ['leave'], 'amount' => null, 'quantity' => '1', 'manual' => '', 'product' => 0],
            'held' => true,
        ]);

    $kl4Product = $drive('saveOrderItem', $k['KP'], $orderK, $typed($k['KP'], ['quantity' => '4', 'id_item' => (string) $optionItemId]));
    $check('[KL4b] an existing line keeps its product: a refused post naming another product comes back with its typed quantity 4 and still posts the line\'s own product',
        ['said' => $kl4Product['errors'], 'shows' => $shows($viewPopup($k['KP'], true))],
        [
            'said' => [$said('COM_ALFA_ORDER_ITEM_ERROR_PRODUCT_CHANGE')],
            'shows' => ['choices' => ['leave'], 'amount' => null, 'quantity' => '4', 'manual' => '7.50', 'product' => $plainId],
        ]);

    // [KL5] "Choose Set": a changed variant under Leave.
    $beforeKB = $state($k['KB']);
    $snapKB = $snapshot($k['KB']);
    $openKB = $formPostOf($viewPopup($k['KB']));
    $kl5 = $drive('saveOrderItem', $k['KB'], $orderK, $withPost($openKB, ['quantity' => '4'], ['sel' => [$fieldId => (string) $valueIds['b']]]));
    $kl5Html = $viewPopup($k['KB'], true);
    $kl5Post = $formPostOf($kl5Html);
    $check('[KL5] ★ a changed configuration under Leave is refused ("Choose Set or Clear") and writes nothing; the redisplay still shows Large chosen and quantity 4, not the frozen Small and 3',
        [
            'said' => $kl5['errors'],
            'sent' => $sentTo($kl5),
            'row' => $state($k['KB']),
            'snapshot' => $snapshot($k['KB']),
            'opened_on' => (int) ($openKB['sel'][$fieldId] ?? 0),
            'size' => (int) ($kl5Post['sel'][$fieldId] ?? 0),
            'shows' => $shows($kl5Html),
        ],
        [
            'said' => [$said('COM_ALFA_ORDER_ITEM_ERROR_RECONFIGURE_NEEDS_PRICE')],
            'sent' => ['layout' => 'edit_order_item', 'id' => $k['KB'], 'id_order' => $orderK, 'kept' => 1],
            'row' => $beforeKB,
            'snapshot' => $snapKB,
            'opened_on' => $valueIds['a'],
            'size' => $valueIds['b'],
            'shows' => ['choices' => ['leave'], 'amount' => null, 'quantity' => '4', 'manual' => '0.00', 'product' => $variantId],
        ]);

    $kl5b = $drive('saveOrderItem', $k['KB'], $orderK, $withPost($kl5Post, [], ['custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '9.00']));
    $afterKB = $state($k['KB']);
    $check('[KL5b] choosing Set 9.00 on that redisplay and saving writes the kept choice: Large (its own combination), quantity 4, at 9.00',
        ['errors' => $kl5b['errors'], 'combination' => (int) ($row($k['KB'])['id_combination'] ?? 0), 'typed' => [$afterKB['quantity'], $afterKB['custom_unit_price_tax_incl']]],
        ['errors' => [], 'combination' => $comboIds['b'], 'typed' => ['4.00000000', '9.00000000']]);

    // [KL6] a new line, configured, refused at the decoder.
    $countK6 = $lineCountK();
    $kl6 = $drive('saveOrderItem', 0, $orderK, $popup(0, $orderK, $optionItemId, 3, [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '0.123456789', 'manual_discount_percent' => '5',
        'opt' => [$optionFieldId => (string) $optionValues['blue']],
    ]));
    $kl6Html = $viewPopup(0, true);
    $check('[KL6] ★ a refused NEW line comes back configured for its product, not at the search: the product, its chosen option (Blue), quantity 3, Set with the typed amount and manual 5; no line is written',
        [
            'said' => $kl6['errors'],
            'sent' => $sentTo($kl6),
            'written' => $lineCountK() - $countK6,
            'shows' => $shows($kl6Html),
            'colour' => (int) ($formPostOf($kl6Html)['opt'][$optionFieldId] ?? 0),
            'named' => str_contains($kl6Html, 'Catalogue OPT ' . $tag),
        ],
        [
            'said' => [$precisionSaid],
            'sent' => ['layout' => 'edit_order_item', 'id' => 0, 'id_order' => $orderK, 'kept' => 1],
            'written' => 0,
            'shows' => ['choices' => ['set'], 'amount' => '0.123456789', 'quantity' => '3', 'manual' => '5', 'product' => $optionItemId],
            'colour' => $optionValues['blue'],
            'named' => true,
        ]);

    // [KL7] a new line refused for its missing required option ([RO]).
    $countK7 = $lineCountK();
    $kl7 = $drive('saveOrderItem', 0, $orderK, $popup(0, $orderK, $optionItemId, 4));
    $kl7Html = $viewPopup(0, true);
    $check('[KL7] ★ a new line refused for its missing REQUIRED option keeps its product and quantity 4: the operator picks the option on the redisplay instead of searching again',
        [
            'said' => \count($kl7['errors']) === 1 && str_contains($kl7['errors'][0], 'LE Colour'),
            'written' => $lineCountK() - $countK7,
            'shows' => $shows($kl7Html),
            'colour' => $formPostOf($kl7Html)['opt'] ?? null,
        ],
        [
            'said' => true,
            'written' => 0,
            'shows' => ['choices' => ['leave'], 'amount' => null, 'quantity' => '4', 'manual' => '', 'product' => $optionItemId],
            'colour' => null,
        ]);

    // [KL7b] a command the new-line popup does not offer.
    $countK7b = $lineCountK();
    $kl7b = $drive('saveOrderItem', 0, $orderK, $popup(0, $orderK, $optionItemId, 2, ['custom_price_action' => 'clear']));
    $check('[KL7b] a command a new line is not offered (Clear, posted by hand) comes back as Leave: exactly one choice is checked, and no line is written',
        ['refused' => $kl7b['errors'] !== [], 'written' => $lineCountK() - $countK7b, 'choices' => $shows($viewPopup(0, true))['choices']],
        ['refused' => true, 'written' => 0, 'choices' => ['leave']]);

    // [KL8] a payload widget's composition, and the baseline it first showed.
    // The operator's composition is the widget's own with a text typed and a
    // model of its own: the plugin stores the model as posted whatever the
    // field authors, so a refreeze from this composition can be told apart
    // from the frozen one.
    $typedDesign = $initDesign;
    $typedDesign['texts'] = ['0_0' => ['value' => 'Typed before the refusal']];
    $typedDesign['model'] = 'le-' . $run . '-typed';
    $typedJson = json_encode($typedDesign, JSON_UNESCAPED_SLASHES);
    $beforeKPL = $state($k['KPL']);
    $snapKPL = $snapshot($k['KPL']);
    $kl8 = $drive('saveOrderItem', $k['KPL'], $orderK, $popup($k['KPL'], $orderK, $payloadItemId, 2, [
        'jform' => [
            'id' => $k['KPL'], 'id_order' => $orderK, 'id_item' => $payloadItemId, 'quantity' => 2,
            'itemfields_payload' => [$payloadFieldId => $typedJson],
        ],
        'itemfields_payload_baseline' => [$payloadFieldId => $initJson],
    ]));
    $keptKL8 = (array) $app->getUserState($keptKey($k['KPL']));
    $kl8Html = $viewPopup($k['KPL'], true);
    $kl8Post = $formPostOf($kl8Html);

    // The hook order-item.js reads a carried baseline by: its data attribute,
    // naming the field, inside the popup's form. A post read by input name
    // alone would not notice the hook gone.
    $baselineHooks = static function (string $html): array {
        $page = new \DOMDocument();
        $page->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $hooks = [];

        foreach ((new \DOMXPath($page))->query("//form[@id='order-item-form']//input[@data-order-item-payload-baseline]") as $input) {
            $hooks[$input->getAttribute('data-order-item-payload-baseline')] = $input->getAttribute('name');
        }

        return $hooks;
    };

    // The seed the popup's field surfaces open on, read at the model's one
    // seeding seam: the kept composition on the redisplay, the frozen one otherwise.
    $seedProbe = new class (['ignore_request' => true], $factory) extends \Alfa\Component\Alfa\Administrator\Model\OrderModel {
        /** @var array[] Every seed handed to the field plugins. */
        public array $seeds = [];

        protected function dispatchItemConfigSurfaces(object $item, array $seed): void
        {
            $this->seeds[] = $seed;
            parent::dispatchItemConfigSurfaces(item: $item, seed: $seed);
        }
    };
    $seedProbe->setDatabase($db);

    try {
        $seedProbe->getOrderItemConfig(orderItemId: $k['KPL'], keptConfiguration: (array) ($keptKL8['configuration'] ?? []));
        $seedProbe->getOrderItemConfig(orderItemId: $k['KPL']);
        $seeded = array_map(static fn (array $seed) => $seed['payloads'][$payloadFieldId] ?? null, $seedProbe->seeds);
    } catch (\Throwable $e) {
        $seeded = $e::class . ': ' . $e->getMessage();
    }

    $check('[KL8] ★ a payload widget\'s changed composition, refused under Leave, is kept with the baseline the widget first showed: the redisplay seeds the widget with the typed composition and carries that first baseline on the hook order-item.js reads (data-order-item-payload-baseline naming the field), and nothing is written',
        [
            'refused' => $kl8['errors'] !== [],
            'sent' => $sentTo($kl8)['kept'],
            'row' => $state($k['KPL']),
            'snapshot' => $snapshot($k['KPL']),
            'kept' => [$keptKL8['configuration']['fullPayloads'][$payloadFieldId] ?? null, $keptKL8['configuration']['payloadBaselines'][$payloadFieldId] ?? null],
            'carried' => $kl8Post['itemfields_payload_baseline'][$payloadFieldId] ?? null,
            'hook' => $baselineHooks($kl8Html),
            'seeded' => $seeded,
        ],
        [
            'refused' => true,
            'sent' => 1,
            'row' => $beforeKPL,
            'snapshot' => $snapKPL,
            'kept' => [$typedJson, $initJson],
            'carried' => $initJson,
            'hook' => [(string) $payloadFieldId => 'itemfields_payload_baseline[' . $payloadFieldId . ']'],
            'seeded' => [$typedJson, $storedDesign],
        ]);

    // What a browser posts from that redisplay: the widget, re-opened on the
    // seeded composition, posts it; its baseline is the one the redisplay
    // carries, else the widget's own value (media/com_alfa/js/admin/order-item.js).
    $kl8b = $drive('saveOrderItem', $k['KPL'], $orderK, $withPost($kl8Post, ['itemfields_payload' => [$payloadFieldId => $typedJson]], [
        'itemfields_payload_baseline' => [$payloadFieldId => $kl8Post['itemfields_payload_baseline'][$payloadFieldId] ?? $typedJson],
        'custom_price_action' => 'set',
        'custom_unit_price_tax_incl' => '9.00',
    ]));
    $check('[KL8b] ★ Set 9.00 saved from that redisplay writes the typed composition: it is still read as the operator\'s change, never as the frozen one',
        [
            'errors' => $kl8b['errors'],
            'custom' => $state($k['KPL'])['custom_unit_price_tax_incl'],
            'model' => array_map(
                static fn ($payload) => json_decode((string) $payload, true)['model'] ?? null,
                array_column($snapshot($k['KPL']), 'payload'),
            ),
        ],
        ['errors' => [], 'custom' => '9.00000000', 'model' => ['le-' . $run . '-typed']]);

    // [KL9] what is kept is printed as text.
    $kl9 = $drive('saveOrderItem', $k['KT'], $orderK, $typed($k['KT'], [], [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '1<b>x</b>"', 'manual_discount_percent' => '5<i>y</i>',
        'manual_discount_percent_shown' => '<s>z</s>',
    ]));
    $kl9Html = $viewPopup($k['KT'], true);
    $kl9Post = $formPostOf($kl9Html);
    $check('[KL9] every kept value is printed escaped: markup posted in the amount, the manual discount and the value the popup opened on comes back as the same text, never as markup',
        [
            'said' => $kl9['errors'] !== [],
            'back' => [$kl9Post['custom_unit_price_tax_incl'] ?? null, $kl9Post['manual_discount_percent'] ?? null, $kl9Post['manual_discount_percent_shown'] ?? null],
            'markup' => [str_contains($kl9Html, '<b>x'), str_contains($kl9Html, '<i>y'), str_contains($kl9Html, '<s>z')],
        ],
        ['said' => true, 'back' => ['1<b>x</b>"', '5<i>y</i>', '<s>z</s>'], 'markup' => [false, false, false]]);

    // [KL10] a composition that carried a chosen file (review B1, 2026-09-25).
    // The widget marks a chosen file's slot "@pending" and the file rides the
    // form beside it. A browser cannot post that file again, so a composition
    // kept with the marker would claim an upload the redisplay cannot carry:
    // the plugin prices the marked slot, then drops it when it freezes.
    $pendingDesign = $initDesign;
    $pendingDesign['images'] = ['0_0' => '@pending'];
    $pendingDesign['model'] = 'le-' . $run . '-pending';
    $pendingJson = json_encode($pendingDesign, JSON_UNESCAPED_SLASHES);
    $photo = [
        'name' => [$payloadFieldId => ['0_0' => 'photo.png']], 'type' => [$payloadFieldId => ['0_0' => 'image/png']],
        'tmp_name' => [$payloadFieldId => ['0_0' => '/nonexistent/le-' . $run . '-kl10']], 'error' => [$payloadFieldId => ['0_0' => UPLOAD_ERR_OK]],
        'size' => [$payloadFieldId => ['0_0' => 10]],
    ];
    $beforeKU = $state($k['KU']);
    $snapKU = $snapshot($k['KU']);
    $kl10 = $drive('saveOrderItem', $k['KU'], $orderK, $popup($k['KU'], $orderK, $payloadItemId, 2, [
        'jform' => [
            'id' => $k['KU'], 'id_order' => $orderK, 'id_item' => $payloadItemId, 'quantity' => 2,
            'itemfields_payload' => [$payloadFieldId => $pendingJson],
        ],
        'conf' => [$payloadFieldId => '{"filled":["0_0"]}'],
        'itemfields_payload_baseline' => [$payloadFieldId => $initJson],
    ]), null, $photo);
    $keptKL10 = (array) $app->getUserState($keptKey($k['KU']));
    $kl10Html = $viewPopup($k['KU'], true);
    $kl10Post = $formPostOf($kl10Html);
    $seedProbe->seeds = [];

    try {
        $seedProbe->getOrderItemConfig(orderItemId: $k['KU'], keptConfiguration: (array) ($keptKL10['configuration'] ?? []));
        $seededKU = $seedProbe->seeds[0]['payloads'][$payloadFieldId] ?? null;
    } catch (\Throwable $e) {
        $seededKU = $e::class . ': ' . $e->getMessage();
    }

    $check('[KL10] ★ a composition that carried a chosen file, refused under Leave, is not kept as posted: the file cannot be posted again, so the field reopens on the design the popup first showed, claims no upload and carries no baseline; nothing is written',
        [
            'said' => $kl10['errors'],
            'sent' => $sentTo($kl10)['kept'],
            'row' => $state($k['KU']),
            'snapshot' => $snapshot($k['KU']),
            'kept' => [
                $keptKL10['configuration']['fullPayloads'][$payloadFieldId] ?? null,
                $keptKL10['configuration']['payloads'][$payloadFieldId] ?? null,
                $keptKL10['configuration']['payloadBaselines'][$payloadFieldId] ?? null,
            ],
            'carried' => $kl10Post['itemfields_payload_baseline'][$payloadFieldId] ?? null,
            'seeded' => $seededKU,
        ],
        [
            'said' => [$said('COM_ALFA_ORDER_ITEM_ERROR_RECONFIGURE_NEEDS_PRICE')],
            'sent' => 1,
            'row' => $beforeKU,
            'snapshot' => $snapKU,
            'kept' => [$initJson, null, null],
            'carried' => null,
            'seeded' => $initJson,
        ]);

    // What a browser posts from that redisplay without choosing the file
    // again: the widget posts the composition it was seeded with; its baseline
    // is the one the redisplay carries, else the widget's own value.
    $kl10b = $drive('saveOrderItem', $k['KU'], $orderK, $withPost($kl10Post, ['itemfields_payload' => [$payloadFieldId => (string) $seededKU]], [
        'itemfields_payload_baseline' => [$payloadFieldId => $kl10Post['itemfields_payload_baseline'][$payloadFieldId] ?? (string) $seededKU],
        'custom_price_action' => 'set',
        'custom_unit_price_tax_incl' => '9.00',
    ]));
    $check('[KL10b] ★ Set 9.00 saved from that redisplay, the file not chosen again, keeps the frozen design: no composition that claimed the missing upload is frozen',
        [
            'errors' => $kl10b['errors'],
            'custom' => $state($k['KU'])['custom_unit_price_tax_incl'],
            'model' => array_map(
                static fn ($payload) => json_decode((string) $payload, true)['model'] ?? null,
                array_column($snapshot($k['KU']), 'payload'),
            ),
        ],
        ['errors' => [], 'custom' => '9.00000000', 'model' => ['le-' . $run]]);

    // [KL11] a composition nobody touched, across a refusal for something else
    // (review R1/F3, 2026-09-25). The widget re-opened on the kept composition
    // re-serialises it with its live camera, which it never restores from a
    // payload, so what it posts need not equal what it was seeded with.
    $beforeKR = $state($k['KR']);
    $snapKR = $snapshot($k['KR']);
    $kl11 = $drive('saveOrderItem', $k['KR'], $orderK, $popup($k['KR'], $orderK, $payloadItemId, 0, [
        'jform' => [
            'id' => $k['KR'], 'id_order' => $orderK, 'id_item' => $payloadItemId, 'quantity' => '0',
            'itemfields_payload' => [$payloadFieldId => $initJson],
        ],
        'itemfields_payload_baseline' => [$payloadFieldId => $initJson],
    ]));
    $keptKL11 = (array) $app->getUserState($keptKey($k['KR']));
    $kl11Post = $formPostOf($viewPopup($k['KR'], true));
    $reopenedDesign = $initDesign;
    $reopenedDesign['camera'] = ['position' => [0.2, 1.3, 4.6], 'target' => [0, 0, 0]];
    $reopenedJson = json_encode($reopenedDesign, JSON_UNESCAPED_SLASHES);
    $kl11b = $drive('saveOrderItem', $k['KR'], $orderK, $withPost($kl11Post, ['quantity' => '3', 'itemfields_payload' => [$payloadFieldId => $reopenedJson]], [
        'itemfields_payload_baseline' => [$payloadFieldId => $kl11Post['itemfields_payload_baseline'][$payloadFieldId] ?? $reopenedJson],
    ]));
    $check('[KL11] ★ a composition nobody touched, refused for something else (quantity 0), carries no baseline across the redisplay: re-serialised differently by its re-opened widget it still reads as untouched, so quantity 3 under Leave saves and keeps the frozen design',
        [
            'said' => $kl11['errors'],
            'kept' => [$keptKL11['configuration']['fullPayloads'][$payloadFieldId] ?? null, $keptKL11['configuration']['payloadBaselines'][$payloadFieldId] ?? null],
            'carried' => $kl11Post['itemfields_payload_baseline'][$payloadFieldId] ?? null,
            'saved' => $kl11b['errors'],
            'row' => [$beforeKR['quantity'], $state($k['KR'])['quantity']],
            'snapshot' => $snapshot($k['KR']),
        ],
        [
            'said' => [$said('COM_ALFA_ORDER_ITEM_ERROR_QUANTITY_INVALID')],
            'kept' => [$initJson, null],
            'carried' => null,
            'saved' => [],
            'row' => ['2.00000000', '3.00000000'],
            'snapshot' => $snapKR,
        ]);

    // [KL12] the manual discount the popup opened on, across a refusal (review
    // F4, 2026-09-25): the untouched box is posted back equal to it, so it is
    // not stated, and a change saved elsewhere meanwhile is never written over.
    $openKP12 = $formPostOf($viewPopup($k['KP']));
    $kl12 = $drive('saveOrderItem', $k['KP'], $orderK, $withPost($openKP12, [], [
        'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '0.123456789',
    ]));
    $db->setQuery("UPDATE `{$p}alfa_order_items` SET manual_discount_percent = 2.5 WHERE id = " . $k['KP'])->execute();
    $kl12b = $drive('saveOrderItem', $k['KP'], $orderK, $withPost($formPostOf($viewPopup($k['KP'], true)), [], ['custom_unit_price_tax_incl' => '9.50']));
    $check('[KL12] the manual discount the popup opened on (7.50) is kept across a refusal: saved from the kept=1 redisplay with the box untouched, it is not stated, so the 2.5 another operator saved meanwhile stands',
        [
            'opened_on' => [$openKP12['manual_discount_percent'] ?? null, $openKP12['manual_discount_percent_shown'] ?? null],
            'said' => $kl12['errors'],
            'saved' => $kl12b['errors'],
            'manual' => $state($k['KP'])['manual_discount_percent'],
            'custom' => $state($k['KP'])['custom_unit_price_tax_incl'],
        ],
        [
            'opened_on' => ['7.50', '7.50'],
            'said' => [$precisionSaid],
            'saved' => [],
            'manual' => '2.50000000',
            'custom' => '9.50000000',
        ]);

    // [KL13] a refusal still comes back when the draft's line form cannot be
    // built (review F7, 2026-09-25): the line form is loaded only for the
    // kept draft, after the save was refused.
    LineEditProbeController::$orderModel = static function () use ($factory, $db): \Alfa\Component\Alfa\Administrator\Model\OrderModel {
        $model = new class (['ignore_request' => true], $factory) extends \Alfa\Component\Alfa\Administrator\Model\OrderModel {
            public function getOrderItemForm($data = [], $loadData = true)
            {
                throw new \RuntimeException('the line form is not available');
            }
        };
        $model->setDatabase($db);

        return $model;
    };

    try {
        $kl13 = $drive('saveOrderItem', $k['KT'], $orderK, $typed($k['KT'], ['quantity' => '4'], [
            'custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '0.123456789',
        ]));
    } finally {
        LineEditProbeController::$orderModel = null;
    }

    $keptKL13 = (array) $app->getUserState($keptKey($k['KT']));
    $check('[KL13] a refusal whose kept draft cannot load the line form still comes back as that refusal: said, redirected with kept=1, the typed command and amount kept, the line fields not',
        [
            'thrown' => $kl13['thrown'],
            'said' => $kl13['errors'],
            'sent' => $sentTo($kl13),
            'kept' => [$keptKL13['jform'] ?? null, $keptKL13['custom_price_action'] ?? null, $keptKL13['custom_unit_price_tax_incl'] ?? null],
        ],
        [
            'thrown' => '',
            'said' => [$precisionSaid],
            'sent' => ['layout' => 'edit_order_item', 'id' => $k['KT'], 'id_order' => $orderK, 'kept' => 1],
            'kept' => [[], 'set', '0.123456789'],
        ]);

    // ══ [ZL] A QUANTITY THAT IS NOT CHARGED IS REFUSED ═══════════════════════
    // 2026-10-02 (unit ZERO-LINE). A unit finer than the currency is a valid
    // price: 0.004 a piece is 4.00 for a thousand. One piece of it is a line
    // of 0.00, so an order line is never written at a quantity its price does
    // not charge: a new line, a quantity raised or lowered on the line's own
    // terms, a custom rate set or cleared, at the popup and over REST alike.
    // The refusal is one sentence, naming the smallest quantity that is
    // charged; order-line editing sells any whole quantity, so that is the
    // arithmetic one. A free product, and a line a discount takes to zero, are
    // written.
    echo "[ZL] a quantity whose priced line settles at nothing is refused at both doors, and nothing is written\n";

    // 2026-10-05 (unit SMALL-FIXES, item 8): the sentence names the next quantity
    // at or above the one asked that is charged, which with quantity tiers is not
    // the smallest that can be ordered (a dearer tier below it may be); it says so.
    $tooSmallZ = 'This quantity is too small to be charged at its price. The next quantity that can be ordered is %d.';
    $fineItem  = $makeItem('FINE', 0, [$servedCategory]);
    $makePrice($fineItem, 0.004);
    $freeItem  = $makeItem('FREE', 0, [$servedCategory]);
    $makePrice($freeItem, 0.0);
    ItemFieldsHelper::clearCache();

    $zSpecs = [
        // 1000 pieces at 0.004: 4.00 and 0.96 of tax.
        'ZK'  => $line($fineItem, 1000, $flat(496, 400), 'Kept fine line ' . $run),
        'ZKr' => $line($fineItem, 1000, $flat(496, 400), 'Kept fine REST line ' . $run),
        'ZP'  => $line($plainId, 1, $flat(1550, 1250), 'Rate line ' . $run),
        'ZPr' => $line($plainId, 1, $flat(1550, 1250), 'Rate REST line ' . $run),
        // One piece of the fine product at a custom 5.00: its catalogue price is 0.004.
        'ZC'  => $line($fineItem, 1, [0, 0, 0, 0, 500, 403], 'Custom fine line ' . $run, 5.00),
        'ZD'  => $line($plainId, 1, $flat(1550, 1250), 'Full discount line ' . $run),
    ];
    $placedZ = OrderCreator::create(draft: $orderDraft(array_values($zSpecs)));
    $orderZ  = (int) $placedZ->orderId;
    $created['orders'][] = FixtureIds::id('alfa_orders', $orderZ);
    $z = array_combine(array_keys($zSpecs), array_map('intval', $placedZ->lineIds));
    $storeAsStated($zSpecs, $placedZ->lineIds);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $orderZ)->execute();

    $idsZ    = static fn (): array => array_map('intval', $other->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$orderZ} ORDER BY id")->loadColumn() ?: []);
    $newZ    = static fn (int $itemId, int $quantity, array $extra = []): array => array_merge([
        'jform' => ['id' => 0, 'id_order' => $orderZ, 'id_item' => $itemId, 'quantity' => $quantity],
        'custom_price_action' => 'leave', 'custom_unit_price_tax_incl' => '', 'manual_discount_percent' => '',
    ], $extra);
    $refused = static fn (int $smallest): array => ['class' => \Joomla\CMS\MVC\Controller\Exception\Save::class, 'code' => 409, 'message' => sprintf($tooSmallZ, $smallest)];
    $figures = static fn (array $rowZ): array => [$minor($rowZ['total_price_tax_incl'] ?? -1), (int) ($rowZ['quantity'] ?? -1)];

    // A new line, at the popup.
    $before   = $idsZ();
    $previewZ = $drive('previewOrderItem', 0, $orderZ, $newZ($fineItem, 1));
    $savedZ   = $drive('saveOrderItem', 0, $orderZ, $newZ($fineItem, 1));
    $check('[ZL1] a new line of 1 at 0.004 is refused in the one sentence, naming 2: by the preview and by the save, and no line is written',
        ['preview' => $previewZ['emitted'], 'said' => $savedZ['errors'], 'thrown' => $savedZ['thrown'], 'lines' => $idsZ()],
        ['preview' => ['success' => false, 'message' => sprintf($tooSmallZ, 2)], 'said' => [sprintf($tooSmallZ, 2)], 'thrown' => '', 'lines' => $before]);

    $savedZ2 = $drive('saveOrderItem', 0, $orderZ, $newZ($fineItem, 2));
    $newTwo  = array_values(array_diff($idsZ(), $before));
    $check('[ZL2] a new line of 2 is written, at 0.01',
        ['said' => $savedZ2['errors'], 'new' => \count($newTwo), 'line' => $newTwo !== [] ? $figures($row($newTwo[0])) : null],
        ['said' => [], 'new' => 1, 'line' => [1, 2]]);

    $before  = $idsZ();
    $savedF  = $drive('saveOrderItem', 0, $orderZ, $newZ($freeItem, 1));
    $newFree = array_values(array_diff($idsZ(), $before));
    $check('[ZL3] a free product is written at 1, at 0.00: a unit of zero is never refused',
        ['said' => $savedF['errors'], 'new' => \count($newFree), 'line' => $newFree !== [] ? $figures($row($newFree[0])) : null],
        ['said' => [], 'new' => 1, 'line' => [0, 1]]);

    // A quantity changed on the line's own terms (Leave).
    $beforeZK = $state($z['ZK']);
    $downZK   = $drive('saveOrderItem', $z['ZK'], $orderZ, $popup($z['ZK'], $orderZ, $fineItem, 1));
    $check('[ZL4] a kept line of 1000 lowered to 1 is refused in the same sentence, by what the line itself charged (4.96 for 1000), and it is left as it was',
        ['said' => $downZK['errors'], 'row' => $state($z['ZK'])], ['said' => [sprintf($tooSmallZ, 2)], 'row' => $beforeZK]);

    $twoZK = $drive('saveOrderItem', $z['ZK'], $orderZ, $popup($z['ZK'], $orderZ, $fineItem, 2));
    $check('[ZL5] …and lowered to 2 it is written, at 0.01', ['said' => $twoZK['errors'], 'line' => $figures($row($z['ZK']))], ['said' => [], 'line' => [1, 2]]);

    // A custom rate set, and one cleared.
    $beforeZP = $state($z['ZP']);
    $setZP    = $drive('saveOrderItem', $z['ZP'], $orderZ, $popup($z['ZP'], $orderZ, $plainId, 1, ['custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '0.004']));
    $check('[ZL6] a custom rate of 0.004 on a line of 1 is refused in the same sentence, and the line is left as it was',
        ['said' => $setZP['errors'], 'row' => $state($z['ZP'])], ['said' => [sprintf($tooSmallZ, 2)], 'row' => $beforeZP]);

    $setZP2 = $drive('saveOrderItem', $z['ZP'], $orderZ, $popup($z['ZP'], $orderZ, $plainId, 2, ['custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '0.004']));
    $check('[ZL7] …and with the quantity raised to 2 in the same save it is written: the rate stored as entered, the line 0.01',
        ['said' => $setZP2['errors'], 'line' => $figures($row($z['ZP'])), 'rate' => $state($z['ZP'])['custom_unit_price_tax_incl']],
        ['said' => [], 'line' => [1, 2], 'rate' => '0.00400000']);

    $beforeZC = $state($z['ZC']);
    $clearZC  = $drive('saveOrderItem', $z['ZC'], $orderZ, $popup($z['ZC'], $orderZ, $fineItem, 1, ['custom_price_action' => 'clear']));
    $check('[ZL8] clearing the custom 5.00 of a line of 1 would return it to 0.004 x 1: refused in the same sentence, and the 5.00 stays',
        ['said' => $clearZC['errors'], 'row' => $state($z['ZC'])], ['said' => [sprintf($tooSmallZ, 2)], 'row' => $beforeZC]);

    // A line a discount takes to zero is charged before the discount.
    $fullZD = $drive('saveOrderItem', $z['ZD'], $orderZ, $popup($z['ZD'], $orderZ, $plainId, 1, ['manual_discount_percent' => '100']));
    $check('[ZL9] a manual discount of 100 percent is written: 15.50 less all of it is 0.00, and that is not this refusal',
        ['said' => $fullZD['errors'], 'line' => $figures($row($z['ZD'])), 'manual' => $state($z['ZD'])['manual_discount_percent']],
        ['said' => [], 'line' => [0, 1], 'manual' => '100.00000000']);

    // The REST line verbs reach the same writer and answer 409 with the same sentence.
    $before   = $idsZ();
    $restOne  = $rest('addLine', $orderZ, 0, ['id_item' => $fineItem, 'quantity' => 1]);
    $afterOne = $idsZ();
    $restTwo  = $rest('addLine', $orderZ, 0, ['id_item' => $fineItem, 'quantity' => 2]);
    $restNewZ = array_values(array_diff($idsZ(), $afterOne));
    $check('[ZL10] REST addLine: 1 at 0.004 answers 409 with the same sentence and writes nothing; 2 are written, at 0.01',
        ['one' => $restOne, 'lines' => $afterOne, 'two' => $restTwo, 'new' => \count($restNewZ), 'line' => $restNewZ !== [] ? $figures($row($restNewZ[0])) : null],
        ['one' => $refused(2), 'lines' => $before, 'two' => $noThrow, 'new' => 1, 'line' => [1, 2]]);

    $beforeZKr = $state($z['ZKr']);
    $beforeZPr = $state($z['ZPr']);
    $restDown  = $rest('updateLine', $orderZ, $z['ZKr'], ['quantity' => 1]);
    $restRate  = $rest('updateLine', $orderZ, $z['ZPr'], ['custom_unit_price_tax_incl' => 0.004]);
    $check('[ZL11] REST updateLine: a kept line lowered to 1, and a custom rate of 0.004 on a line of 1, each answer 409 with the same sentence and leave the line as it was',
        ['down' => $restDown, 'rate' => $restRate, 'rows' => [$state($z['ZKr']), $state($z['ZPr'])]],
        ['down' => $refused(2), 'rate' => $refused(2), 'rows' => [$beforeZKr, $beforeZPr]]);

    $restUp = $rest('updateLine', $orderZ, $z['ZKr'], ['quantity' => 2]);
    $check('[ZL12] …and the same line lowered to 2 over REST is written, at 0.01',
        ['thrown' => $restUp, 'line' => $figures($row($z['ZKr']))], ['thrown' => $noThrow, 'line' => [1, 2]]);

    // ══ [FZ] FROZEN MONEY: THE GROSS IS THE AUTHORITY, THE NET ITS SPLIT ═════
    // 2026-10-05 (unit F; owner ruling w24-frozen-money-tiny-line-vat B, placed
    // by INDEX-v2 3.2): "Whenever Alfa derives a new monetary total from
    // already-stored/frozen line money, use one canonical net/VAT split from
    // the authoritative resulting total and the frozen/stored tax rate". A
    // quantity-only edit rescales each stored gross and splits it at the
    // line's stored rate; a manual percentage on a kept line comes off the
    // gross and the net is the split of what is left. Nothing reads a price,
    // a discount, a tax or a rule. Every expected figure is the suite's own
    // integer arithmetic ($rescaled, $splitAt) or a literal recomputed in
    // recon/w21-pricing/v2/unit-F/figures.md. Its own order; mail is off for
    // the process before it is placed.
    echo "[FZ] money derived from a line's stored money: the gross is rescaled or cut, and the net is its split at the line's stored rate\n";

    require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
    MailOff::engage();

    $taxedAt = static fn (array $spec, float $rate): array => array_replace($spec, ['tax_rate' => $rate]);
    $fzSpecs = [
        'FZ1'  => $taxedAt($line($plainId, 1, $flat(7, 7), 'Frozen tiny line ' . $run), 5.5),
        'FZ1r' => $taxedAt($line($plainId, 1, $flat(7, 7), 'Frozen tiny line ' . $run), 5.5),
        'FZ2'  => $line($plainId, 1, $flat(1172, 945), 'Frozen hundred line ' . $run),
        'FZ3'  => $taxedAt($line($plainId, 1, $flat(1000000, 838487), 'Frozen chain line ' . $run), 19.263),
        'FZ3b' => $taxedAt($line($plainId, 1, $flat(1000000, 838487), 'Frozen chain twin ' . $run), 19.263),
        'FZ13' => $taxedAt($line($plainId, 1, $flat(13, 12), 'Frozen cut line ' . $run), 5.5),
        'FZ14' => $line($plainId, 2, [2500, 2016, 2500, 2016, 2400, 1935], 'Frozen custom cut line ' . $run, 12.00)
            + ['custom_total_tax_incl' => 24.00, 'custom_total_tax_excl' => 19.35],
    ];
    $placedFZ = OrderCreator::create(draft: $orderDraft(array_values($fzSpecs)));
    $orderFZ = (int) $placedFZ->orderId;

    // A fixture that was not created stops the run; only a positive id is
    // recorded (added 2026-10-05 12:45Z, the binding fixture rule).
    if ($orderFZ <= 0 || \count($placedFZ->lineIds) !== \count($fzSpecs) || min(array_map('intval', $placedFZ->lineIds)) <= 0) {
        throw new \RuntimeException('the [FZ] fixture order was not created');
    }

    $created['orders'][] = FixtureIds::id('alfa_orders', $orderFZ);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $orderFZ)->execute();
    $fz = array_combine(array_keys($fzSpecs), array_map('intval', $placedFZ->lineIds));
    $storeAsStated($fzSpecs, $placedFZ->lineIds);
    $pairsOf = static fn (array $lineState): array => [
        'base' => [$lineState['base_total_tax_incl'], $lineState['base_total_tax_excl']],
        'reference' => [$lineState['reference_total_tax_incl'], $lineState['reference_total_tax_excl']],
        'final' => [$lineState['total_price_tax_incl'], $lineState['total_price_tax_excl']],
        'saving' => [$lineState['discount_amount_tax_incl'], $lineState['discount_amount_tax_excl']],
    ];
    $money8 = static fn (int $minorUnits): string => sprintf('%.8F', $minorUnits / 100);

    $check('fixture: the [FZ] lines are placed at their stated rates (5.5, 24, 19.263) and money',
        [$state($fz['FZ1'])['tax_rate'], $state($fz['FZ3'])['tax_rate'], $state($fz['FZ3'])['total_price_tax_excl'], $state($fz['FZ14'])['custom_total_tax_excl']],
        ['5.50000000', '19.26300000', '8384.87000000', '19.35000000']);

    $fz1 = $drive('saveOrderItem', $fz['FZ1'], $orderFZ, $popup($fz['FZ1'], $orderFZ, $plainId, 1000));
    $fz1r = $rest('updateLine', $orderFZ, $fz['FZ1r'], ['quantity' => 1000]);
    $afterFZ1 = $state($fz['FZ1']);
    $at1000 = [$money8(7000), $money8($splitAt(7000, 5500))];
    $check('[FZ1] Leave 1 -> 1000 of a line stored 0.07 / 0.07 at 5.5%: base, reference and final are 70.00 / 66.35 (VAT 3.65), the saving 0.00 / 0.00, never 70.00 / 70.00 (a taxed line with no VAT); popup and REST store the identical row',
        ['errors' => $fz1['errors'], 'rest' => $fz1r, 'money' => $pairsOf($afterFZ1), 'twin' => $state($fz['FZ1r']) === $afterFZ1],
        ['errors' => [], 'rest' => $noThrow, 'money' => ['base' => $at1000, 'reference' => $at1000, 'final' => $at1000, 'saving' => [$money8(0), $money8(0)]], 'twin' => true]);

    $recorderFZ2 = new LineEditRecorder();
    $fz2 = $coldPricing($orderFZ, static fn (): array => $drive('saveOrderItem', $fz['FZ2'], $orderFZ, $popup($fz['FZ2'], $orderFZ, $plainId, 100), $recorderFZ2));
    $check('[FZ2] Leave 1 -> 100 of 11.72 / 9.45 at 24% stores 1172.00 / 945.16, the split of 1172.00 (VAT 226.84), never 945.00, and reads no price, discount, tax or rule table',
        ['errors' => $fz2['errors'], 'final' => $pairsOf($state($fz['FZ2']))['final'], 'read' => $touches($recorderFZ2->seen, $pricingFragments)],
        ['errors' => [], 'final' => [$money8(117200), $money8($splitAt(117200, 24000))], 'read' => []]);

    $fz3On = $drive('saveOrderItem', $fz['FZ3'], $orderFZ, $popup($fz['FZ3'], $orderFZ, $plainId, 1, ['manual_discount_percent' => '10']));
    $onFZ3 = $state($fz['FZ3']);
    $fz3Off = $drive('saveOrderItem', $fz['FZ3'], $orderFZ, $popup($fz['FZ3'], $orderFZ, $plainId, 1, ['manual_discount_percent' => '0']));
    $offFZ3 = $state($fz['FZ3']);
    $check('[FZ3] a manual 10% at the SAME quantity on a kept line stored 10000.00 / 8384.87 at 19.263 comes off the gross and the net is the split of what is left, 9000.00 / 7546.35 (the net cut on its own was 7546.38); base and reference stay 10000.00 / 8384.87; 0 returns the line to 10000.00 / 8384.87 exactly',
        ['errors' => [$fz3On['errors'], $fz3Off['errors']], 'on' => $pairsOf($onFZ3), 'off' => $pairsOf($offFZ3)['final']],
        [
            'errors' => [[], []],
            'on' => [
                'base' => [$money8(1000000), $money8(838487)], 'reference' => [$money8(1000000), $money8(838487)],
                'final' => [$money8(900000), $money8($splitAt(900000, 19263))],
                'saving' => [$money8(100000), $money8(838487 - $splitAt(900000, 19263))],
            ],
            'off' => [$money8(1000000), $money8(838487)],
        ]);

    $fz3b = $drive('saveOrderItem', $fz['FZ3b'], $orderFZ, $popup($fz['FZ3b'], $orderFZ, $plainId, 2));
    $check('[FZ3b] its twin, Leave 1 -> 2: 20000.00 / 16769.66, the split at the stored 19.263, never the net doubled on its own, 16769.74',
        ['errors' => $fz3b['errors'], 'final' => $pairsOf($state($fz['FZ3b']))['final']],
        ['errors' => [], 'final' => [$money8(2000000), $money8($splitAt(2000000, 19263))]]);

    $fz13 = $drive('saveOrderItem', $fz['FZ13'], $orderFZ, $popup($fz['FZ13'], $orderFZ, $plainId, 1, ['manual_discount_percent' => '20']));
    $check('[FZ13] a manual 20% on a kept line of 0.13 / 0.12 at 5.5% is 0.10 / 0.09 (VAT 0.01), never 0.10 / 0.10, a taxed line with no VAT',
        ['errors' => $fz13['errors'], 'final' => $pairsOf($state($fz['FZ13']))['final']],
        ['errors' => [], 'final' => [$money8(10), $money8($splitAt(10, 5500))]]);

    $fz14On = $drive('saveOrderItem', $fz['FZ14'], $orderFZ, $popup($fz['FZ14'], $orderFZ, $plainId, 2, [
        'manual_discount_percent' => '10', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $onFZ14 = $state($fz['FZ14']);
    $fz14Up = $drive('saveOrderItem', $fz['FZ14'], $orderFZ, $popup($fz['FZ14'], $orderFZ, $plainId, 10, [
        'manual_discount_percent' => '10.00', 'manual_discount_scope' => 'apply_to_custom_price',
    ]));
    $upFZ14 = $state($fz['FZ14']);
    $check('[FZ14] a custom 12.00 x 2 with a 10% cut on the custom price: at 2 it is 21.60 / 17.42; Leave 2 -> 10 re-extends the pair to 120.00 / 96.77 and the cut comes off its gross, 108.00, with the net the split of what is left, 87.10 (the pair\'s net cut on its own was 87.09)',
        ['errors' => [$fz14On['errors'], $fz14Up['errors']], 'at2' => $pairsOf($onFZ14)['final'], 'at10' => [$pairsOf($upFZ14)['final'], $pairOf($upFZ14)]],
        [
            'errors' => [[], []],
            'at2' => [$money8(2160), $money8($splitAt(2160, 24000))],
            'at10' => [[$money8(10800), $money8($splitAt(10800, 24000))], [$money8(12000), $money8($splitAt(12000, 24000))]],
        ]);

    // In memory, at scales no fixture order of this shop holds: a currency of
    // no decimals and one of eight, as Currency::atScale() states them.
    $memRow = static fn (int $qty, string $rate, array $money): array => [
        'quantity' => $qty, 'tax_rate' => $rate,
        'base_total_tax_incl' => $money[0], 'base_total_tax_excl' => $money[1],
        'reference_total_tax_incl' => $money[2], 'reference_total_tax_excl' => $money[3],
        'total_price_tax_incl' => $money[4], 'total_price_tax_excl' => $money[5],
        'discount_amount_tax_excl' => '0', 'discount_amount_tax_incl' => '0', 'discount_percent' => '0.00',
    ];
    $scale0 = $currency->atScale(0);
    $scale8 = $currency->atScale(8);
    $kept0 = OrderLineMoney::rescaledForQuantity(row: $memRow(3, '10.000', ['1000', '909', '1000', '909', '1000', '909']), newQuantity: 2, currency: $scale0);
    $kept8 = OrderLineMoney::rescaledForQuantity(row: $memRow(1, '5.500', array_fill(0, 6, '0.00000007')), newQuantity: 1000, currency: $scale8);
    $check('[FZ4] in memory: at no decimals 1000 / 909 at 10% for 3, kept at 2, is 667 / 606; at eight decimals 0.00000007 / 0.00000007 at 5.5% for 1, kept at 1000, is 0.00007000 / 0.00006635, never 0.00007000 / 0.00007000',
        // RE-AUTHORED 2026-10-06 (MONEY-WRITE): the line holds each figure as its
        // Money; the arms of [FZ4] read their amounts, every figure unchanged.
        [
            'scale0' => [sprintf('%.0F', $kept0->totalTaxIncl->getAmount()), sprintf('%.0F', $kept0->totalTaxExcl->getAmount())],
            'scale8' => [sprintf('%.8F', $kept8->totalTaxIncl->getAmount()), sprintf('%.8F', $kept8->totalTaxExcl->getAmount()), sprintf('%.8F', $kept8->baseTotalTaxExcl->getAmount()), sprintf('%.8F', $kept8->referenceTotalTaxExcl->getAmount())],
        ],
        [
            'scale0' => [(string) $rescaled(1000, 2, 3), (string) $splitAt($rescaled(1000, 2, 3), 10000)],
            'scale8' => ['0.00007000', sprintf('%.8F', $splitAt(7000, 5500) / 100000000), sprintf('%.8F', $splitAt(7000, 5500) / 100000000), sprintf('%.8F', $splitAt(7000, 5500) / 100000000)],
        ]);

    $keptRef = OrderLineMoney::rescaledForQuantity(row: $memRow(3, '24.000', ['12.00', '9.68', '9.05', '7.30', '8.00', '6.45']), newQuantity: 2, currency: $currency);
    $check('[FZ4c] in memory, the reference pair too: base 12.00 / 9.68, reference 9.05 / 7.30 and final 8.00 / 6.45 at 24% for 3, kept at 2: nets 6.45, 4.86 and 4.30, each the split of its gross (the reference net rescaled on its own was 4.87)',
        [sprintf('%.2F', $keptRef->baseTotalTaxExcl->getAmount()), sprintf('%.2F', $keptRef->referenceTotalTaxIncl->getAmount()), sprintf('%.2F', $keptRef->referenceTotalTaxExcl->getAmount()), sprintf('%.2F', $keptRef->totalTaxExcl->getAmount())],
        [
            sprintf('%.2F', $splitAt($rescaled(1200, 2, 3), 24000) / 100), sprintf('%.2F', $rescaled(905, 2, 3) / 100),
            sprintf('%.2F', $splitAt($rescaled(905, 2, 3), 24000) / 100), sprintf('%.2F', $splitAt($rescaled(800, 2, 3), 24000) / 100),
        ]);

    $noRate = $memRow(3, '24.000', ['12.00', '9.68', '12.00', '9.68', '12.00', '9.68']);
    unset($noRate['tax_rate']);

    try {
        OrderLineMoney::rescaledForQuantity(row: $noRate, newQuantity: 2, currency: $currency);
        $noRateAnswer = 'rescaled';
    } catch (\Throwable $e) {
        $noRateAnswer = $e::class . ': ' . $e->getMessage();
    }

    $check('[FZ4d] a row handed in without its tax rate is refused by name, never split at a rate of nothing',
        $noRateAnswer, 'DomainException: The line carries no authoritative whole-line money to rescale.');

    $keptChain = OrderLineMoney::rescaledForQuantity(row: $memRow(1, '19.263', ['10000.00', '8384.87', '10000.00', '8384.87', '10000.00', '8384.87']), newQuantity: 1, currency: $currency)
        ->withPreManualTotals(currency: $currency, quantity: 1, taxRate: 19.263);
    $uncut = $keptChain->withManualDiscountPercent(percent: 0.0, currency: $currency, quantity: 1);
    $check('[FZ4e] (control) a manual cut of nothing on a kept line derives no total: the line keeps its own 10000.00 / 8384.87, never the split at its stored 19.263, 8384.83',
        [sprintf('%.2F', $uncut->totalTaxIncl->getAmount()), sprintf('%.2F', $uncut->totalTaxExcl->getAmount())],
        ['10000.00', '8384.87']);

    // ══ [FZL] A KEPT LINE AT A NEW QUANTITY IS JUDGED AS A NEW LINE IS ═══════
    // 2026-10-05 (unit F, section F-ZL; owner ruling w28-zero-line-payable-amount
    // "What the customer pays", on finding F1 of the verification of unit
    // ZERO-LINE). A quantity edit on the line's own terms (Leave) asks the one
    // predicate with the payable unit the line stores: what a piece is paid
    // before any discount, as the engine stated it when the line was written.
    // Never with the money the line stores: a sale stores its list as the
    // base, and a discount is not this refusal. A line written before the unit
    // was kept is refused at a new quantity, in the sentence that asks for its
    // price to be set again; at the quantity it holds it is not judged.
    echo "[FZL] a kept line at a new quantity is judged by the payable unit it stores, as a new line is\n";

    $payableOf = static fn (array $spec, ?string $unit): array => array_replace($spec, ['payable_unit' => $unit]);
    $zlSpecs = [
        // A sale of 0.004 net at 24% (0.00496 to pay a piece) on a list of 1.00, held at 1000.
        'S'  => $payableOf($line($plainId, 1000, [124000, 100000, 124000, 100000, 496, 400], 'Sale line ' . $run), '0.00496'),
        'Sr' => $payableOf($line($plainId, 1000, [124000, 100000, 124000, 100000, 496, 400], 'Sale REST line ' . $run), '0.00496'),
        // 0.0045 net at 24% (0.00558 to pay a piece), held at 1000.
        'N'  => $payableOf($line($plainId, 1000, $flat(558, 450), 'Net-stated line ' . $run), '0.00558'),
        // 0.006 net at 24% (0.00744 to pay a piece) less 50 percent, held at 1000: 3.72 charged.
        'H'  => $payableOf($line($plainId, 1000, [744, 600, 744, 600, 372, 300], 'Half-off tiny line ' . $run), '0.00744'),
        'F'  => $payableOf($line($plainId, 1, $flat(0, 0), 'Free line ' . $run), '0'),
        // 10.00 at 24% less 100 percent: 12.40 to pay a piece, 0.00 charged.
        'D'  => $payableOf($line($plainId, 1, [1240, 1000, 1240, 1000, 0, 0], 'Fully discounted line ' . $run), '12.40'),
        // Written before the payable unit was kept.
        'X'  => $payableOf($line($plainId, 1, $flat(1550, 1250), 'Unit-less line ' . $run), null),
        'Xr' => $payableOf($line($plainId, 1, $flat(1550, 1250), 'Unit-less REST line ' . $run), null),
    ];
    $placedZL = OrderCreator::create(draft: $orderDraft(array_values($zlSpecs)));
    $orderZL  = (int) $placedZL->orderId;

    // A fixture that was not created stops the run; only a positive id is recorded.
    if ($orderZL <= 0 || \count($placedZL->lineIds) !== \count($zlSpecs) || min(array_map('intval', $placedZL->lineIds)) <= 0) {
        throw new \RuntimeException('the [FZL] fixture order was not created');
    }

    $created['orders'][] = FixtureIds::id('alfa_orders', $orderZL);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $orderZL)->execute();
    $zl = array_combine(array_keys($zlSpecs), array_map('intval', $placedZL->lineIds));
    $storeAsStated($zlSpecs, $placedZL->lineIds);

    // Re-worded 2026-10-05 (unit F fix pass, review B2): Clear prices the line
    // again as well as Set, so the sentence names both.
    $noUnit      = 'This line was saved before the price a customer pays per piece was kept with it, so its quantity cannot be changed on its own terms. Choose Set or Clear to price it again.';
    $refusedRest = static fn (string $sentence): array => ['class' => \Joomla\CMS\MVC\Controller\Exception\Save::class, 'code' => 409, 'message' => $sentence];
    $pays        = static fn (int $lineId): mixed => $row($lineId)['payable_unit'] ?? null;
    $idsZL       = static fn (): array => array_map('intval', $other->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$orderZL} ORDER BY id")->loadColumn() ?: []);

    $check('fixture: OrderCreator writes the payable unit a line states, and X and Xr are stored without one, as a line written before it was kept',
        [$pays($zl['S']), $pays($zl['N']), $pays($zl['F']), $pays($zl['X']), $pays($zl['Xr'])],
        ['0.00496000', '0.00558000', '0.00000000', null, null]);

    $beforeS  = $state($zl['S']);
    $beforeSr = $state($zl['Sr']);
    $downS    = $drive('saveOrderItem', $zl['S'], $orderZL, $popup($zl['S'], $orderZL, $plainId, 1));
    $restS    = $rest('updateLine', $orderZL, $zl['Sr'], ['quantity' => 1]);
    $check('[FZL1] a sale of 0.004 net at 24% (0.00496 to pay a piece) on a list of 1.00, held at 1000 and lowered to 1: refused at the popup and over REST (409) in the one sentence, naming 2, and both lines are left as they were; never judged by the list it stores (1.24 for one piece)',
        ['said' => $downS['errors'], 'row' => $state($zl['S']), 'rest' => $restS, 'restRow' => $state($zl['Sr'])],
        ['said' => [sprintf($tooSmallZ, 2)], 'row' => $beforeS, 'rest' => $refused(2), 'restRow' => $beforeSr]);

    $twoS = $drive('saveOrderItem', $zl['S'], $orderZL, $popup($zl['S'], $orderZL, $plainId, 2));
    $check('[FZL1b] …and lowered to 2 it is written, at 0.01, its payable unit carried as it was',
        ['said' => $twoS['errors'], 'line' => $figures($row($zl['S'])), 'pays' => $pays($zl['S'])],
        ['said' => [], 'line' => [1, 2], 'pays' => '0.00496000']);

    $oneN = $drive('saveOrderItem', $zl['N'], $orderZL, $popup($zl['N'], $orderZL, $plainId, 1));
    $check('[FZL2] 0.0045 net at 24% (0.00558 to pay a piece), held at 1000 and lowered to 1: ACCEPTED, as a new line of it is, and written at 0.01 / 0.01',
        ['said' => $oneN['errors'], 'line' => $figures($row($zl['N'])), 'net' => $minor($row($zl['N'])['total_price_tax_excl'] ?? -1)],
        ['said' => [], 'line' => [1, 1], 'net' => $splitAt(1, 24000)]);

    $oneH = $drive('saveOrderItem', $zl['H'], $orderZL, $popup($zl['H'], $orderZL, $plainId, 1));
    $check('[FZL3] judged before any discount: 0.006 net at 24% (0.00744 to pay a piece) less 50 percent, held at 1000 (3.72 charged) and lowered to 1, is written: one piece is paid 0.01 before the discount, and its charged total of 0.00 is the discount\'s, not this refusal (judged by what the line charged it would be refused)',
        ['said' => $oneH['errors'], 'line' => $figures($row($zl['H'])), 'base' => $minor($row($zl['H'])['base_total_tax_incl'] ?? -1)],
        ['said' => [], 'line' => [0, 1], 'base' => 1]);

    $upF = $drive('saveOrderItem', $zl['F'], $orderZL, $popup($zl['F'], $orderZL, $plainId, 1000));
    $upD = $drive('saveOrderItem', $zl['D'], $orderZL, $popup($zl['D'], $orderZL, $plainId, 3));
    $check('[FZL4] a free line raised from 1 to 1000, and a line a 100 percent discount takes to 0.00 raised from 1 to 3, are both written at 0.00: a payable unit of zero is never refused, and a discount is not this refusal',
        ['said' => [$upF['errors'], $upD['errors']], 'lines' => [$figures($row($zl['F'])), $figures($row($zl['D']))]],
        ['said' => [[], []], 'lines' => [[0, 1000], [0, 3]]]);

    $beforeX  = $state($zl['X']);
    $beforeXr = $state($zl['Xr']);
    $upX      = $drive('saveOrderItem', $zl['X'], $orderZL, $popup($zl['X'], $orderZL, $plainId, 2));
    $restX    = $rest('updateLine', $orderZL, $zl['Xr'], ['quantity' => 2]);
    $check('[FZL5] a line written before its payable unit was kept, raised from 1 to 2: refused at the popup and over REST (409) in the sentence that asks for its price to be set again, never judged from its totals, and both lines are left as they were',
        ['said' => $upX['errors'], 'row' => $state($zl['X']), 'rest' => $restX, 'restRow' => $state($zl['Xr'])],
        ['said' => [$noUnit], 'row' => $beforeX, 'rest' => $refusedRest($noUnit), 'restRow' => $beforeXr]);

    $cutX = $drive('saveOrderItem', $zl['X'], $orderZL, $popup($zl['X'], $orderZL, $plainId, 1, ['manual_discount_percent' => '10']));
    $check('[FZL5b] …at the quantity it holds it is not judged: a manual 10 percent is written (15.50 less 1.55 = 13.95), and its payable unit stays NULL',
        ['said' => $cutX['errors'], 'line' => $figures($row($zl['X'])), 'pays' => $pays($zl['X'])],
        ['said' => [], 'line' => [1395, 1], 'pays' => null]);

    $setX = $drive('saveOrderItem', $zl['X'], $orderZL, $popup($zl['X'], $orderZL, $plainId, 2, ['custom_price_action' => 'set', 'custom_unit_price_tax_incl' => '15.50']));
    $check('[FZL5c] …and Set prices it again at 2: the custom 15.50 is what a piece is paid, and it is stored with the line',
        ['said' => $setX['errors'], 'line' => $figures($row($zl['X'])), 'pays' => $pays($zl['X'])],
        ['said' => [], 'line' => [3100, 2], 'pays' => '15.50000000']);

    // The writers: a new line stores the unit the engine states, and Leave carries it.
    $netItem = $makeItem('NETF', 0, [$servedCategory]);

    if ($netItem <= 0) {
        throw new \RuntimeException('the [FZL] product was not created');
    }

    $makePrice($netItem, 0.0045);
    ItemFieldsHelper::clearCache();
    $newLine = static fn (int $itemId, int $quantity): array => [
        'jform' => ['id' => 0, 'id_order' => $orderZL, 'id_item' => $itemId, 'quantity' => $quantity],
        'custom_price_action' => 'leave', 'custom_unit_price_tax_incl' => '', 'manual_discount_percent' => '',
    ];

    $beforeNew = $idsZL();
    $newFine   = $drive('saveOrderItem', 0, $orderZL, $newLine($fineItem, 2));
    $fineIds   = array_values(array_diff($idsZL(), $beforeNew));
    $fineId    = $fineIds[0] ?? 0;
    $upFine    = $fineId > 0 ? $drive('saveOrderItem', $fineId, $orderZL, $popup($fineId, $orderZL, $fineItem, 5)) : ['errors' => ['no line was written']];
    $check('[FZL6] a new line of 2 at 0.004 net at 24% stores the unit the engine states, 0.00496 to pay a piece, and a Leave to 5 carries it unchanged (0.03)',
        ['said' => [$newFine['errors'], $upFine['errors']], 'pays' => $fineId > 0 ? $pays($fineId) : null, 'line' => $fineId > 0 ? $figures($row($fineId)) : null],
        ['said' => [[], []], 'pays' => '0.00496000', 'line' => [$rescaled(1, 5, 2), 5]]);

    $beforeNet = $idsZL();
    $newNet    = $drive('saveOrderItem', 0, $orderZL, $newLine($netItem, 1));
    $netIds    = array_values(array_diff($idsZL(), $beforeNet));
    $check('[FZL7] a new line of 1 at 0.0045 net at 24% is written at 0.01, judged by what a piece is paid (0.00558), never by its net unit',
        ['said' => $newNet['errors'], 'new' => \count($netIds), 'line' => $netIds !== [] ? $figures($row($netIds[0])) : null, 'pays' => $netIds !== [] ? $pays($netIds[0]) : null],
        ['said' => [], 'new' => 1, 'line' => [1, 1], 'pays' => '0.00558000']);

    // ══ [LU] / [LD] THE UNIT IS PRESENTATION: ONE RULE, THE RECORD'S SCALE, THE AGREED RATE ON DOCUMENTS ══
    // 2026-10-05 (unit L parts A and B; owner rulings authoritative-stored-precision
    // v2 sections 5-7, w24-screens-frozen-currency-scale A, w24-doc-line-custom-rate-column
    // A, w28-exact-intermediate-precision "presentation formatting must never feed
    // back into calculation"). Every unit beside a quantity and a line total is
    // printed by ONE rule, Currency::unitFigure(), at the record's frozen scale,
    // under ONE shop setting, unit_display_precision: "Currency decimals" prints
    // the unit at the scale; Auto starts at the scale and adds decimals only while
    // they are needed: an agreed rate shows its own stored decimals, any other unit
    // the fewest decimals at which unit x quantity, rounded at the scale, gives back
    // the line. The setting is flipped in memory only and restored; nothing is
    // saved. Their own orders, so no total another arm reads moves.
    echo "[LU] a unit is shown by one rule from the line's own facts, at the record's scale, under one setting\n";

    $unitParams = \Joomla\CMS\Component\ComponentHelper::getParams('com_alfa');
    /** Run with the shop's unit setting at a value (null = unset), restoring what it was. */
    $underSetting = static function (?string $value, callable $read) use ($unitParams) {
        $had = $unitParams->exists('unit_display_precision');
        $was = $unitParams->get('unit_display_precision');

        if ($value === null) {
            $unitParams->remove('unit_display_precision');
        } else {
            $unitParams->set('unit_display_precision', $value);
        }

        try {
            return $read();
        } finally {
            if ($had) {
                $unitParams->set('unit_display_precision', $was);
            } else {
                $unitParams->remove('unit_display_precision');
            }
        }
    };
    /** A number as the shop currency writes it, symbol included; the figure is stated here, never formatted. */
    $shopText = static fn (string $figure): string => str_replace(
        ['{number}', '{symbol}'],
        [str_replace('.', $currency->getDecimalSeparator(), $figure), $currency->getSymbol()],
        $currency->getFormatPattern(),
    );
    $unitLine = static function (int $qty, int $incl, int $excl, string $unitIncl, string $unitExcl, string $name, ?string $custom = null) use ($line, $plainId, $flat): array {
        $spec = $line($plainId, $qty, $flat($incl, $excl), $name, $custom !== null ? (float) $custom : null);
        $spec['unit_price_tax_incl'] = $unitIncl;
        $spec['unit_price_tax_excl'] = $unitExcl;

        return $spec;
    };
    $unitSpecs = [
        // An ordinary line of 1234.00 / 995.16 for 100, its net unit stored as 9.95.
        'LO' => $unitLine(100, 123400, 99516, '12.34', '9.95', 'Unit ordinary ' . $run),
        // The owner's example: 105.64 for 7, the gross unit stored as 15.09.
        'LG' => $unitLine(7, 10564, 8519, '15.09', '12.17', 'Unit seven ' . $run),
        // Legacy-shaped: a stored division tail beside a line of 11.56 for 1, and 34.69 for 3.
        'LL' => $unitLine(1, 1434, 1156, '14.34', '11.564516', 'Unit legacy one ' . $run),
        'LQ' => $unitLine(3, 4302, 3469, '14.34', '11.564516', 'Unit legacy three ' . $run),
        // An agreed rate of 0.125: uncut at 3 (0.38), cut to nothing at 3 (unit 0.12666667),
        // a legacy line charging 130.00 for 1000 at it, and 0.125 x 1000 = 125.00.
        'LR' => $unitLine(3, 38, 31, '0.125', '0.10333333', 'Unit rate uncut ' . $run, '0.125'),
        'LC' => $unitLine(3, 38, 31, '0.12666667', '0.10333333', 'Unit rate cut ' . $run, '0.125'),
        'LX' => $unitLine(1000, 13000, 10484, '0.13', '0.10484', 'Unit rate legacy ' . $run, '0.125'),
        'LT' => $unitLine(1000, 12500, 10081, '0.125', '0.10081', 'Unit rate thousand ' . $run, '0.125'),
        'LN' => $unitLine(2, 2000, 1613, '10.00', '8.065', 'Unit plain ' . $run),
    ];
    $placedU = OrderCreator::create(draft: $orderDraft(array_values($unitSpecs)));
    $orderU = (int) $placedU->orderId;

    if ($orderU <= 0 || \count($placedU->lineIds) !== \count($unitSpecs)) {
        throw new \RuntimeException('the [LU] order was not created');
    }

    $storeAsStated($unitSpecs, $placedU->lineIds);

    $created['orders'][] = FixtureIds::id('alfa_orders', $orderU);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $orderU)->execute();
    $lu = array_combine(array_keys($unitSpecs), array_map('intval', $placedU->lineIds));

    // An order frozen at scale 4 on the two-decimal shop currency.
    $unitSpecs4 = [$unitLine(3, 3720, 3000, '12.40', '10.00', 'Unit scale four ' . $run)];
    $placedU4 = OrderCreator::create(draft: $orderDraft($unitSpecs4));
    $orderU4 = (int) $placedU4->orderId;

    if ($orderU4 <= 0 || \count($placedU4->lineIds) !== 1) {
        throw new \RuntimeException('the [LU3] order was not created');
    }

    $storeAsStated($unitSpecs4, $placedU4->lineIds);

    $created['orders'][] = FixtureIds::id('alfa_orders', $orderU4);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 4, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $orderU4)->execute();
    $lu4 = (int) $placedU4->lineIds[0];

    /** Every surface's text for one line's units: [gross, net] per surface. */
    $unitSurfaces = static function (int $orderId, array $lineIds) use ($listedOrder, $listedUnits, $renderPopup, $factory): array {
        $out = [];
        $helper = [];

        foreach (OrderHelper::getOrderItems(orderId: $orderId) as $orderLine) {
            $helper[(int) $orderLine->id] = [$orderLine->unit_price_tax_incl_formatted ?? '(missing)', $orderLine->unit_price_tax_excl_formatted ?? '(missing)'];
        }

        $listed = $listedOrder($orderId);
        $mail = LayoutHelper::render('emails.partials.order_items', ['items' => OrderHelper::getOrderItems(orderId: $orderId)], JPATH_ADMINISTRATOR . '/components/com_alfa/layouts');
        $api = [];

        foreach ((array) ($factory->createModel('Order', 'Api', ['ignore_request' => true])->getApiItem(pk: $orderId)->lines ?? []) as $apiLine) {
            $api[(int) $apiLine['id']] = $apiLine;
        }

        foreach ($lineIds as $key => $lineId) {
            $popupHtml = $renderPopup($lineId, $orderId);
            $popupUnits = preg_match('/<dd class="col-6 text-end mb-1">([^<]*?)\s*<span class="text-muted">\(([^<]*)\)<\/span><\/dd>/', $popupHtml, $terms) === 1
                ? [html_entity_decode(trim($terms[1]), ENT_QUOTES, 'UTF-8'), html_entity_decode($terms[2], ENT_QUOTES, 'UTF-8')]
                : ['(no terms)', '(no terms)'];
            $out[$key] = [
                'screen' => $helper[$lineId] ?? ['(no line)', '(no line)'],
                'list' => $listedUnits($listed, $lineId),
                'popup' => $popupUnits,
                'mail' => isset($helper[$lineId]) && str_contains($mail, '>' . htmlspecialchars($helper[$lineId][0], ENT_COMPAT, 'UTF-8') . '<'),
                'rest' => [$api[$lineId]['unit_price_tax_incl']['formatted'] ?? '(missing)', $api[$lineId]['unit_price_tax_excl']['formatted'] ?? '(missing)'],
            ];
        }

        return $out;
    };
    /** The same text on every screen surface of a line, the mail printing the gross one. */
    $everywhere = static fn (string $incl, string $excl, ?array $rest = null): array => [
        'screen' => [$incl, $excl], 'list' => [$incl, $excl], 'popup' => [$incl, $excl], 'mail' => true, 'rest' => $rest ?? [$incl, $excl],
    ];
    $unitKeys = ['LO', 'LG', 'LL', 'LQ', 'LR', 'LC', 'LX'];
    $pick = static fn (array $keys) => array_intersect_key($lu, array_flip($keys));
    $autoSeen = $underSetting(null, static fn (): array => $unitSurfaces($orderU, $pick($unitKeys)));
    $currencySeen = $underSetting('currency', static fn (): array => $unitSurfaces($orderU, $pick($unitKeys)));
    // REST is data: one fixed form, the Auto form at the record's scale, whatever the setting.
    $restAuto = static fn (string $key) => $autoSeen[$key]['rest'];

    // 2026-10-05 fix pass (verification B-5): REST's amount and minor_units are
    // the stored unit (9.95, 995) beside the printed 9,9516 €, in both modes.
    $restNetLO = static fn (): array => array_values(array_map(
        static fn (array $apiLine): array => [$apiLine['unit_price_tax_excl']['amount'] ?? null, $apiLine['unit_price_tax_excl']['minor_units'] ?? null],
        array_filter(
            (array) ($factory->createModel('Order', 'Api', ['ignore_request' => true])->getApiItem(pk: $orderU)->lines ?? []),
            static fn (array $apiLine): bool => (int) $apiLine['id'] === $lu['LO'],
        ),
    ));
    $check('[LU1] an ordinary line of 1234.00 / 995.16 for 100 (net unit stored 9.95): order screen, orders list, popup, e-mail and REST show 12,34 € and 9,9516 € under Auto, and 12,34 € and 9,95 € under Currency decimals (REST keeps 9,9516 €, its amount the stored 9.95 and its minor units 995); the owner\'s 105.64 for 7 shows 15,091 € under Auto and 15,09 € under Currency decimals',
        [
            'auto' => [$autoSeen['LO'], $autoSeen['LG']], 'currency' => [$currencySeen['LO'], $currencySeen['LG']],
            'rest_data' => [$underSetting(null, $restNetLO), $underSetting('currency', $restNetLO)],
        ],
        [
            'auto' => [$everywhere($shopText('12.34'), $shopText('9.9516')), $everywhere($shopText('15.091'), $shopText('12.17'))],
            'currency' => [
                $everywhere($shopText('12.34'), $shopText('9.95'), [$shopText('12.34'), $shopText('9.9516')]),
                $everywhere($shopText('15.09'), $shopText('12.17'), [$shopText('15.091'), $shopText('12.17')]),
            ],
            // 2026-10-06 API-DECIMAL (owner ruling: published amounts are exact decimal strings): the amount is text.
            'rest_data' => [[['9.95', 995]], [['9.95', 995]]],
        ]);

    $check('[LU2] a legacy-shaped line (14.34 / 11.564516 for 1, lines 14.34 / 11.56) shows 14,34 € and 11,56 € on every surface in both modes, never the stored tail; at 3 (34.69) the net shows 11,563 € under Auto and 11,56 € under Currency decimals',
        ['auto' => [$autoSeen['LL'], $autoSeen['LQ']], 'currency' => [$currencySeen['LL'], $currencySeen['LQ']]],
        [
            'auto' => [$everywhere($shopText('14.34'), $shopText('11.56')), $everywhere($shopText('14.34'), $shopText('11.563'))],
            'currency' => [
                $everywhere($shopText('14.34'), $shopText('11.56')),
                $everywhere($shopText('14.34'), $shopText('11.56'), [$shopText('14.34'), $shopText('11.563')]),
            ],
        ]);

    $check('[LU6] an agreed rate of 0.125: uncut at 3 (line 0.38) the gross unit IS the rate, 0,125 € under Auto and 0,13 € under Currency decimals; cut to nothing (stored unit 0.12666667) it is the line per unit, 0,127 €; the net 0.31 for 3 shows 0,103 €; a legacy line charging 130.00 for 1000 at that rate shows 0,13 €; the REST custom field stays the rate itself, 0,125 €',
        [
            'auto' => [$autoSeen['LR']['screen'], $autoSeen['LC']['screen'], $autoSeen['LX']['screen'], $autoSeen['LR']['list'], $autoSeen['LC']['popup'], $restAuto('LR'), $restAuto('LC')],
            'currency' => [$currencySeen['LR']['screen'], $currencySeen['LC']['screen'], $currencySeen['LX']['screen'], $currencySeen['LR']['popup'], $currencySeen['LR']['rest']],
            'custom' => $underSetting('currency', static fn () => array_map(
                static fn (array $apiLine) => $apiLine['custom_unit_price_tax_incl']['formatted'] ?? null,
                array_values(array_filter(
                    (array) ($factory->createModel('Order', 'Api', ['ignore_request' => true])->getApiItem(pk: $orderU)->lines ?? []),
                    static fn (array $apiLine): bool => \in_array((int) $apiLine['id'], [$lu['LR'], $lu['LC']], true),
                )),
            )),
        ],
        [
            'auto' => [
                [$shopText('0.125'), $shopText('0.103')], [$shopText('0.127'), $shopText('0.103')], [$shopText('0.13'), $shopText('0.10484')],
                [$shopText('0.125'), $shopText('0.103')], [$shopText('0.127'), $shopText('0.103')],
                [$shopText('0.125'), $shopText('0.103')], [$shopText('0.127'), $shopText('0.103')],
            ],
            'currency' => [
                [$shopText('0.13'), $shopText('0.10')], [$shopText('0.13'), $shopText('0.10')], [$shopText('0.13'), $shopText('0.10')],
                [$shopText('0.13'), $shopText('0.10')], [$shopText('0.125'), $shopText('0.103')],
            ],
            'custom' => [$shopText('0.125'), $shopText('0.125')],
        ]);

    // [LU3] A CONTROL (green before this unit): the frozen-scale reader of every
    // order surface is OrderCurrency, so an order frozen at scale 4 prints its
    // units and totals at four decimals and REST says 4.
    $scaleFour = static fn (string $figure): string => str_replace(
        ['{number}', '{symbol}'],
        [str_replace('.', $currency->getDecimalSeparator(), $figure), $currency->getSymbol()],
        $currency->getFormatPattern(),
    );
    $seen4 = $underSetting(null, static fn (): array => $unitSurfaces($orderU4, ['U4' => $lu4]))['U4'];
    $screen4 = null;

    foreach (OrderHelper::getOrderItems(orderId: $orderU4) as $orderLine) {
        $screen4 = $orderLine->total_price_tax_incl->format();
    }

    $api4 = $factory->createModel('Order', 'Api', ['ignore_request' => true])->getApiItem(pk: $orderU4);
    $check('[LU3] (control) an order frozen at scale 4 on the two-decimal shop currency: order screen, orders list, popup, e-mail and REST print its units at four decimals, 12,4000 € and 10,0000 €, its total 37,2000 €, and the REST currency block says 4',
        [
            'units' => $seen4,
            'total' => $screen4,
            'rest' => [($api4->currency['decimal_places'] ?? null), $api4->lines[0]['total_price_tax_incl']['formatted'] ?? null],
        ],
        [
            'units' => $everywhere($scaleFour('12.4000'), $scaleFour('10.0000')),
            'total' => $scaleFour('37.2000'),
            'rest' => [4, $scaleFour('37.2000')],
        ]);

    // [LU5] The setting is presentation: flipping it between two reads changes
    // what the screen shows and nothing stored, and no REST figure.
    $storedU = static fn (): array => [
        (array) $other->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = " . $orderU)->loadAssoc(),
        (array) $other->setQuery("SELECT * FROM `{$p}alfa_order_items` WHERE id_order = " . $orderU . ' ORDER BY id')->loadAssocList(),
    ];
    $restU = static fn (): array => array_map(
        static fn (array $apiLine): array => [$apiLine['unit_price_tax_incl'], $apiLine['unit_price_tax_excl'], $apiLine['total_price_tax_incl'], $apiLine['total_price_tax_excl'], $apiLine['custom_unit_price_tax_incl']],
        (array) ($factory->createModel('Order', 'Api', ['ignore_request' => true])->getApiItem(pk: $orderU)->lines ?? []),
    );
    $beforeFlip = [$storedU(), $underSetting('auto', $restU)];
    $screenAuto = $underSetting('auto', static fn () => $unitSurfaces($orderU, $pick(['LO']))['LO']['screen']);
    $screenCurrency = $underSetting('currency', static fn () => $unitSurfaces($orderU, $pick(['LO']))['LO']['screen']);
    $afterFlip = [$storedU(), $underSetting('currency', $restU)];
    $check('[LU5] flipping the unit setting between two reads changes what the order screen shows (9,9516 € then 9,95 €) and no stored column of the order or its lines, and no REST amount, minor unit or formatted figure',
        ['shown' => [$screenAuto[1], $screenCurrency[1]], 'stored' => $afterFlip[0] === $beforeFlip[0], 'rest' => $afterFlip[1] === $beforeFlip[1]],
        ['shown' => [$shopText('9.9516'), $shopText('9.95')], 'stored' => true, 'rest' => true]);

    // [LU8] Added 2026-10-09 (FROZEN-STACK fix pass, review F7): the order
    // screen's line reader publishes no per-unit `price`. It was the line total
    // divided by the quantity at the currency's scale, so 125 at 0.004464 (a line
    // of 0.56) read 0.00; nothing reads it, and the unit is the one rule's text.
    $unitSpecs8 = [$unitLine(125, 56, 45, '0.004464', '0.0036', 'Unit sub-cent ' . $run)];
    $placedU8 = OrderCreator::create(draft: $orderDraft($unitSpecs8));
    $orderU8 = (int) $placedU8->orderId;

    if ($orderU8 <= 0 || \count($placedU8->lineIds) !== 1) {
        throw new \RuntimeException('the [LU8] order was not created');
    }

    $storeAsStated($unitSpecs8, $placedU8->lineIds);

    $created['orders'][] = FixtureIds::id('alfa_orders', $orderU8);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $orderU8)->execute();
    $lines8 = $underSetting(null, static fn (): array => OrderHelper::getOrderItems(orderId: $orderU8));
    // The popup's line reader (OrderModel::getOrderItemData()) had its own alias,
    // the stored unit as Money at the scale: gone too (main's decision 2026-10-09).
    $popupLine8 = $factory->createModel('Order', 'Administrator', ['ignore_request' => true])->getOrderItemData((int) $placedU8->lineIds[0]);
    $check('[LU8] OrderHelper::getOrderItems() and the popup\'s OrderModel::getOrderItemData() give a line of 125 at 0.004464 (0,56 €) no per-unit `price` alias; its total is 0,56 € and its unit text is not zero',
        [
            'lines' => \count($lines8),
            'price' => array_map(static fn (object $l): bool => property_exists($l, 'price'), $lines8),
            'total' => array_map(static fn (object $l): string => $l->total_price_tax_incl->format(), $lines8),
            'unit_zero' => array_map(static fn (object $l): bool => \in_array((string) $l->unit_price_tax_incl_formatted, [$shopText('0.00'), $shopText('0')], true), $lines8),
            'popup' => [(int) ($popupLine8->id ?? 0) === (int) $placedU8->lineIds[0], \is_object($popupLine8) && property_exists($popupLine8, 'price')],
        ],
        ['lines' => 1, 'price' => [false], 'total' => [$shopText('0.56')], 'unit_zero' => [false], 'popup' => [true, false]]);

    // [LD1] The agreed rate is a fact of the document line: its column.
    $installSql = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/sql/install.mysql.utf8.sql');
    $documentTable = preg_match('/CREATE TABLE IF NOT EXISTS `#__alfa_document_items` \((.*?)\) ENGINE/s', $installSql, $documentDdl) === 1 ? $documentDdl[1] : '';
    $liveColumn = (array) ($other->setQuery("SHOW COLUMNS FROM `{$p}alfa_document_items` LIKE 'custom_unit_price_tax_incl'")->loadAssoc() ?: []);
    $check('[LD1] the installer declares document_items.custom_unit_price_tax_incl decimal(24,8) DEFAULT NULL, right after original_unit_price_tax_excl, and the live table matches',
        [
            'declared' => preg_match('/`original_unit_price_tax_excl` decimal\(24,8\) DEFAULT NULL[^\n]*\n\s*`custom_unit_price_tax_incl` decimal\(24,8\) DEFAULT NULL COMMENT /', $documentTable) === 1,
            'live' => [$liveColumn['Type'] ?? null, $liveColumn['Null'] ?? null, \array_key_exists('Default', $liveColumn) ? $liveColumn['Default'] : 'absent'],
        ],
        ['declared' => true, 'live' => ['decimal(24,8)', 'YES', null]]);

    // [LD2a] The sales draft carries the order line's agreed rate; an ordinary line none.
    $unitDraft = [];

    foreach (OrderItemLines::buildSalesLines(
        orderId: $orderU,
        docType: DocumentHelper::TYPE_INVOICE,
        picks: [$lu['LT'] => ['selected' => 1, 'quantity' => 1000], $lu['LN'] => ['selected' => 1, 'quantity' => 2]],
        language: DocumentHelper::defaultLanguageTag(),
    ) as $draftLine) {
        $unitDraft[(int) $draftLine['id_order_item']] = \array_key_exists('custom_unit_price_tax_incl', $draftLine) ? $draftLine['custom_unit_price_tax_incl'] : '(no key)';
    }

    $check('[LD2a] an invoice draft of the 0.125 x 1000 line carries its agreed rate, 0.12500000, as the order line states it; an ordinary line carries null',
        [
            \array_key_exists($lu['LT'], $unitDraft) ? $unitDraft[$lu['LT']] : '(no line)',
            \array_key_exists($lu['LN'], $unitDraft) ? $unitDraft[$lu['LN']] : '(no line)',
        ],
        ['0.12500000', null]);

    // [LD3a] REST document lines and the two pickers, on a document issued into the run's own series.
    if (!DocumentHelper::isIssuerEnabled() || !isset($series)) {
        $skipped('[LD3a]', 'documents_issuer is not com_alfa on this site');
    } else {
        $app->loadIdentity(new User($superId));
        $unitIssued = '';
        $unitDocument = 0;

        try {
            $issuedU = DocumentIssuer::issue(
                draft: [
                    'doc_type' => DocumentHelper::TYPE_INVOICE, 'id_order' => $orderU, 'id_series' => (int) $series->id,
                    'language' => DocumentHelper::defaultLanguageTag(),
                    'lines' => OrderItemLines::buildSalesLines(
                        orderId: $orderU,
                        docType: DocumentHelper::TYPE_INVOICE,
                        picks: [$lu['LT'] => ['selected' => 1, 'quantity' => 1000], $lu['LN'] => ['selected' => 1, 'quantity' => 2]],
                        language: DocumentHelper::defaultLanguageTag(),
                    ),
                ],
                manageTransaction: true,
                applyStockEffect: false,
            );

            if ((int) ($issuedU->id ?? 0) > 0) {
                $unitDocument = (int) $issuedU->id;
                $created['documents'][] = FixtureIds::id('alfa_documents', $unitDocument);
            }
        } catch (\Throwable $e) {
            // A refused issue is this arm's failure, never the suite's.
            $unitIssued = $e::class . ': ' . $e->getMessage();
        } finally {
            $app->loadIdentity(new User(0));
        }

        $apiDocument = [];

        if ($unitDocument > 0) {
            foreach ((array) ($factory->createModel('Document', 'Api', ['ignore_request' => true])->getItem(pk: $unitDocument)->lines ?? []) as $apiLine) {
                $apiLine = (array) $apiLine;
                $apiDocument[(int) $apiLine['id_order_item']] = [
                    'custom' => \array_key_exists('custom_unit_price_tax_incl', $apiLine) ? $apiLine['custom_unit_price_tax_incl'] : '(no key)',
                    'gross' => $apiLine['unit_price_tax_incl'] ?? null,
                    'net' => $apiLine['unit_price_tax_excl'] ?? null,
                ];
            }
        }

        /** The two pickers' unit cells: [the group's corrected document id, 0 for the sales group][line id] => text. */
        $pickerCells = static function (int $orderId): array {
            $form = new Form('unit-display-' . $orderId);
            $form->load('<form><field name="id_order" type="hidden"/><field name="doc_type" type="hidden"/><field name="id_corrects" type="hidden"/></form>');
            $form->bind(['id_order' => $orderId, 'doc_type' => DocumentHelper::TYPE_INVOICE]);
            $field = new \Alfa\Component\Alfa\Administrator\Field\DocumentLinesField($form);
            $field->setup(new \SimpleXMLElement('<field name="lines" type="documentlines"/>'), null);
            $cells = [];
            // The HTML is read as any caller of a form field reads it: FormField gives its
            // protected input through __get(), which draws it on the first read.
            $inputOf = static fn (\Joomla\CMS\Form\FormField $formField): string => (string) $formField->input;

            preg_match_all('/<table[^>]*data-corrects="(\d+)"[^>]*>(.*?)<\/table>/s', $inputOf($field), $groups, PREG_SET_ORDER);

            foreach ($groups as [, $corrects, $body]) {
                preg_match_all('/<tr data-line-id="(\d+)"[^>]*>.*?<td class="text-end">([^<]*)<\/td>/s', $body, $rows, PREG_SET_ORDER);

                foreach ($rows as [, $lineId, $text]) {
                    $cells[(int) $corrects][(int) $lineId] = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
                }
            }

            return $cells;
        };
        $plainFigure = static fn (string $figure): string => str_replace('.', $currency->getDecimalSeparator(), $figure);
        // A part document: [FR8]'s first invoice states 50.40 for 500 of the 0.125 line, its stored net unit 0.10081.
        $partNet = '(no part document)';

        if ((int) ($frDocuments[0] ?? 0) > 0) {
            foreach ((array) ($factory->createModel('Document', 'Api', ['ignore_request' => true])->getItem(pk: (int) $frDocuments[0])->lines ?? []) as $apiLine) {
                $partNet = ((array) $apiLine)['unit_price_tax_excl']['formatted'] ?? '(missing)';
            }
        }

        $pickAuto = $underSetting(null, static fn (): array => $pickerCells($orderU));
        $pickCurrency = $underSetting('currency', static fn (): array => $pickerCells($orderU));
        $check('[LD3a] REST document lines state the agreed rate under its own key (null on the ordinary line) and their units in the fixed Auto form, 0,125 € and 0,10081 € for 125.00 / 100.81 over 1000, and 0,1008 € for 50.40 over 500 on a part document (stored unit 0.10081); the sales picker shows the order line\'s unit by the setting (0,125 / 0,13 for the rate, 9,9516 never: it prints the gross 12,34) and the credit picker the document line\'s (0,125 under Auto from 125.00 over 1000, 0,13 under Currency decimals)',
            [
                'issued' => $unitIssued,
                'rest_lines' => [array_keys($apiDocument) === [$lu['LT'], $lu['LN']], \count($apiDocument)],
                'rest_ordinary' => \array_key_exists($lu['LN'], $apiDocument) ? $apiDocument[$lu['LN']]['custom'] : '(no line)',
                'rest_units' => [($apiDocument[$lu['LT']]['gross']['formatted'] ?? null), ($apiDocument[$lu['LT']]['net']['formatted'] ?? null), ($apiDocument[$lu['LT']]['net']['amount'] ?? null)],
                'rest_part' => $partNet,
                'sales' => [$pickAuto[0][$lu['LR']] ?? null, $pickCurrency[0][$lu['LR']] ?? null, $pickAuto[0][$lu['LO']] ?? null, $pickAuto[0][$lu['LG']] ?? null, $pickCurrency[0][$lu['LG']] ?? null],
                'credit' => [$pickAuto[$unitDocument][$lu['LT']] ?? null, $pickCurrency[$unitDocument][$lu['LT']] ?? null],
            ],
            [
                'issued' => '',
                'rest_lines' => [true, 2],
                'rest_ordinary' => null,
                // 2026-10-06 API-DECIMAL (owner ruling: published amounts are exact decimal strings): the net unit's amount is text.
                'rest_units' => [$shopText('0.125'), $shopText('0.10081'), '0.10081'],
                'rest_part' => $shopText('0.1008'),
                'sales' => [$plainFigure('0.125'), $plainFigure('0.13'), $plainFigure('12.34'), $plainFigure('15.091'), $plainFigure('15.09')],
                'credit' => ['0,125', '0,13'],
            ]);
    }

    // [LD4] The printed document's net unit is the line's own net total per unit,
    // at the document's frozen scale (two decimals where it froze none).
    $printedUnits = static function (?int $scale, array $lines): array {
        $html = LayoutHelper::render('documents.partials.lines', [
            'lines' => array_map(static fn (array $printed): object => (object) ($printed + [
                'name' => 'Unit display print', 'sku' => '', 'description' => null, 'unit' => '',
                'discount_tax_excl' => 0, 'tax_rate' => 24, 'total_tax_incl' => 0,
            ]), $lines),
            'document' => (object) ['currency_scale' => $scale],
            'showPrices' => true,
        ], JPATH_ADMINISTRATOR . '/components/com_alfa/layouts');
        preg_match_all('/<tr>\s*<td class="ctr">\d+<\/td>.*?<td class="num">([^<]*)<\/td>/s', $html, $cells);

        return $cells[1];
    };
    // A document prints its numbers with the decimal separator of its language, and these name none: English's
    // (DocumentRenderer::separators()).
    $printsAs = static fn (string $figure): string => str_replace('.', DocumentRenderer::separators(document: (object) ['currency_scale' => null])['decimal'], $figure);
    $legacyPrint = [
        ['unit_price_tax_excl' => '11.032258', 'total_tax_excl' => '11.03', 'quantity' => '1.00000000'],
        ['unit_price_tax_excl' => '-32.83871', 'total_tax_excl' => '-32.84', 'quantity' => '1.00000000'],
        ['unit_price_tax_excl' => '0.10081', 'total_tax_excl' => '50.40', 'quantity' => '500.00000000'],
    ];
    $wholePrint = [['unit_price_tax_excl' => '333', 'total_tax_excl' => '1000', 'quantity' => '3.00000000']];
    $check('[LD4] the printed net unit on a document with no frozen scale: 11.032258 (line 11.03) prints 11,03 and -32.83871 (line -32.84) prints -32,84 in both modes, 50.40 for 500 prints 0,1008 under Auto and 0,10 under Currency decimals; at a frozen scale of 0, 1000 for 3 prints 333,3 under Auto and 333 under Currency decimals',
        [
            'auto' => $underSetting(null, static fn () => [$printedUnits(null, $legacyPrint), $printedUnits(0, $wholePrint)]),
            'currency' => $underSetting('currency', static fn () => [$printedUnits(null, $legacyPrint), $printedUnits(0, $wholePrint)]),
        ],
        [
            'auto' => [[$printsAs('11.03'), $printsAs('-32.84'), $printsAs('0.1008')], [$printsAs('333.3')]],
            'currency' => [[$printsAs('11.03'), $printsAs('-32.84'), $printsAs('0.10')], ['333']],
        ]);

    // ══ [LU1d] [LU4] [LD2] HELD WITH THE OrderModel AND DocumentIssuer HUNKS OF UNIT L ══
    // 2026-10-05 (unit L parts A and B). These legs read the two frozen files'
    // hunks (held/held_hunks.py): the popup's dry run and its after-save figures,
    // the history text (INDEX-v2 3.3 L-7: the Auto form, whatever the setting),
    // and the agreed rate written on the document line at issue
    // (w24-doc-line-custom-rate-column A). They join the suite with those hunks.
    echo "[LU-held] the popup after save, the history text and the agreed rate frozen on the document line\n";

    $dryUnits = static function (string $key, int $qty) use ($drive, $popup, $lu, $orderU, $plainId): array {
        $dry = $drive('previewOrderItem', $lu[$key], $orderU, $popup($lu[$key], $orderU, $plainId, $qty));
        $shown = (array) ($dry['emitted']['display'] ?? []);

        return [$shown['unit_price_tax_incl'] ?? '(missing)', $shown['unit_price_tax_excl'] ?? '(missing)', $shown['custom_unit_price_tax_incl'] ?? '(missing)'];
    };
    $check('[LU1d] the popup\'s dry run, which is what it shows after the save, prints the units by the rule: 12,34 € and 9,9516 € under Auto, 12,34 € and 9,95 € under Currency decimals for 995.16 over 100; the uncut 0.125 line 0,125 € / 0,103 € under Auto and 0,13 € / 0,10 € under Currency decimals, its custom rate 0,125 € in both',
        [
            'auto' => $underSetting(null, static fn () => [$dryUnits('LO', 100), $dryUnits('LR', 3)]),
            'currency' => $underSetting('currency', static fn () => [$dryUnits('LO', 100), $dryUnits('LR', 3)]),
        ],
        [
            'auto' => [[$shopText('12.34'), $shopText('9.9516'), ''], [$shopText('0.125'), $shopText('0.103'), $shopText('0.125')]],
            'currency' => [[$shopText('12.34'), $shopText('9.95'), ''], [$shopText('0.13'), $shopText('0.10'), $shopText('0.125')]],
        ]);

    // [LU4] an order frozen at scale 0: the history writes the unit in the Auto
    // form at that scale, even while the shop shows Currency decimals.
    $unitSpecs0 = [$unitLine(1, 1300, 1048, '13', '10.48', 'Unit scale zero ' . $run)];
    $placed0 = OrderCreator::create(draft: $orderDraft($unitSpecs0));
    $order0 = (int) $placed0->orderId;

    if ($order0 <= 0) {
        throw new \RuntimeException('the [LU4] order was not created');
    }

    $storeAsStated($unitSpecs0, $placed0->lineIds);

    $created['orders'][] = $order0;
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 0, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $order0)->execute();
    $idsOf0 = static fn (): array => array_map('intval', $other->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = " . $order0)->loadColumn() ?: []);
    $before0 = $idsOf0();
    $added0 = $underSetting('currency', static fn () => $rest('addLine', $order0, 0, ['id_item' => $plainId, 'quantity' => 3, 'custom_unit_price_tax_incl' => 12.5]));
    $new0 = array_values(array_diff($idsOf0(), $before0));
    $line0 = (int) ($new0[0] ?? 0);
    $summary0 = static fn (string $event): string => (string) $other->setQuery(
        "SELECT summary FROM `{$p}alfa_order_activity_log` WHERE id_order = {$order0} AND event = " . $other->quote($event)
        . ' AND entity_id = ' . $line0 . ' ORDER BY id DESC',
        0,
        1,
    )->loadResult();
    $addedText = $line0 > 0 ? $summary0('item.added') : '';
    $deletedText = '';

    if ($line0 > 0) {
        $app->loadIdentity(new User($superId));

        try {
            $underSetting('currency', static fn () => $factory->createModel('Order', 'Administrator', ['ignore_request' => true])->deleteOrderItem(id: $line0, orderId: $order0));
        } finally {
            $app->loadIdentity(new User(0));
            $app->getMessageQueue(true);
        }

        $deletedText = $summary0('item.deleted');
    }

    $check('[LU4] an order frozen at scale 0, the shop showing Currency decimals: a line of 3 at an agreed 12.5 (38 for the line) is logged "×3 at 12.5" when added and "price: 12.5" when deleted, the Auto form at the order\'s scale (never 12.50, never 13)',
        [
            // Re-authored (copy-clean 2026-10-12, owner ruling): the history writes 'x3 at 12.5' (ASCII x).
            'added' => [$added0, \count($new0), str_contains($addedText, 'x3 at 12.5'), str_contains($addedText, 'at 12.50'), str_contains($addedText, 'at 13')],
            'deleted' => [str_contains($deletedText, 'price: 12.5,'), str_contains($deletedText, 'price: 12.50')],
        ],
        ['added' => [$noThrow, 1, true, false, false], 'deleted' => [true, false]]);

    // [LD2] the agreed rate is written on the document line at issue and kept.
    if (!DocumentHelper::isIssuerEnabled() || !isset($series) || !isset($unitDocument) || $unitDocument <= 0) {
        $skipped('[LD2]', 'no invoice of the [LD3a] lines was issued on this site');
    } else {
        $docRates = static fn (int $documentId): array => array_column(
            (array) ($other->setQuery(
                "SELECT id_order_item, custom_unit_price_tax_incl FROM `{$p}alfa_document_items` WHERE id_document = " . $documentId . ' ORDER BY id',
            )->loadAssocList() ?: []),
            'custom_unit_price_tax_incl',
            'id_order_item',
        );
        $heldSeries = static function (string $docType, string $code) use ($db, $now, &$created): int {
            $made = (object) [
                'doc_type' => $docType, 'code' => $code, 'title' => 'Unit display fixture',
                'prefix' => $code . '-', 'padding' => 4, 'next_number' => 1, 'year_scoped' => 0,
                'current_year' => (int) gmdate('Y'), 'seller_name' => 'Unit Display Fixture Seller', 'is_default' => 0,
                'state' => 1, 'created' => $now, 'modified' => $now,
            ];
            $db->insertObject('#__alfa_document_series', $made, 'id');

            if ((int) ($made->id ?? 0) <= 0) {
                throw new \RuntimeException('the [LD2] series ' . $code . ' was not created');
            }

            $created['series'][] = (int) $made->id;

            return (int) $made->id;
        };
        $noteSeries = $heldSeries(DocumentHelper::TYPE_DELIVERY_NOTE, 'UN' . strtoupper($run));
        $creditSeriesU = $heldSeries(DocumentHelper::TYPE_CREDIT_INVOICE, 'UC' . strtoupper($run));
        $language = DocumentHelper::defaultLanguageTag();
        $app->loadIdentity(new User($superId));
        $heldIssued = '';
        $noteDocument = 0;
        $creditDocument = 0;

        try {
            $note = DocumentIssuer::issue(
                draft: [
                    'doc_type' => DocumentHelper::TYPE_DELIVERY_NOTE, 'id_order' => $orderU, 'id_series' => $noteSeries, 'language' => $language,
                    'lines' => OrderItemLines::buildSalesLines(
                        orderId: $orderU,
                        docType: DocumentHelper::TYPE_DELIVERY_NOTE,
                        picks: [$lu['LT'] => ['selected' => 1, 'quantity' => 1000]],
                        language: $language,
                    ),
                ],
                manageTransaction: true,
                applyStockEffect: false,
            );

            if ((int) ($note->id ?? 0) > 0) {
                $noteDocument = (int) $note->id;
                $created['documents'][] = $noteDocument;
            }
        } catch (\Throwable $e) {
            $heldIssued = 'note: ' . $e::class . ': ' . $e->getMessage();
        } finally {
            $app->loadIdentity(new User(0));
        }

        $invoiceRates = $docRates($unitDocument);
        $noteRates = $noteDocument > 0 ? $docRates($noteDocument) : [];

        // The order line's custom price is cleared; the document keeps its own.
        $clearedLT = $rest('updateLine', $orderU, $lu['LT'], ['custom_unit_price_tax_incl' => null]);
        $orderLineRate = \array_key_exists('custom_unit_price_tax_incl', $row($lu['LT'])) ? $row($lu['LT'])['custom_unit_price_tax_incl'] : 'absent';
        $creditDraft = OrderItemLines::buildCreditLines(correctsId: $unitDocument, picks: [$lu['LT'] => ['selected' => 1, 'quantity' => 1000]]);
        $apiAfter = [];

        foreach ((array) ($factory->createModel('Document', 'Api', ['ignore_request' => true])->getItem(pk: $unitDocument)->lines ?? []) as $apiLine) {
            $apiLine = (array) $apiLine;
            $apiAfter[(int) $apiLine['id_order_item']] = $apiLine['custom_unit_price_tax_incl'] ?? '(no key)';
        }

        $reprinted = $db->setQuery("SELECT * FROM `{$p}alfa_documents` WHERE id = " . $unitDocument)->loadObject();
        $reprint = LayoutHelper::render('documents.partials.lines', [
            'lines' => $db->setQuery("SELECT * FROM `{$p}alfa_document_items` WHERE id_document = " . $unitDocument . ' ORDER BY id')->loadObjectList() ?: [],
            'document' => $reprinted,
            'showPrices' => true,
        ], JPATH_ADMINISTRATOR . '/components/com_alfa/layouts');
        // In the decimal separator of the document's own language, as a document prints every number.
        $reprintedUnit = '>' . str_replace('.', DocumentRenderer::separators(document: $reprinted)['decimal'], '0.10081') . '<';
        $creditCell = [
            $underSetting(null, static fn () => $pickerCells($orderU)[$unitDocument][$lu['LT']] ?? null),
            $underSetting('currency', static fn () => $pickerCells($orderU)[$unitDocument][$lu['LT']] ?? null),
        ];

        $app->loadIdentity(new User($superId));

        try {
            $credit = DocumentIssuer::issue(DocumentIssuer::frozenBuyer(DocumentHelper::getById($unitDocument)) + [
                'doc_type' => DocumentHelper::TYPE_CREDIT_INVOICE, 'id_order' => $orderU, 'id_series' => $creditSeriesU,
                'id_corrects' => $unitDocument, 'created_by' => 0, 'language' => $language,
                'lines' => OrderItemLines::buildCreditLines(correctsId: $unitDocument, picks: [$lu['LT'] => ['selected' => 1, 'quantity' => 1000]]),
            ], true, false);

            if ((int) ($credit->id ?? 0) > 0) {
                $creditDocument = (int) $credit->id;
                $created['documents'][] = $creditDocument;
            }
        } catch (\Throwable $e) {
            $heldIssued .= ' credit: ' . $e::class . ': ' . $e->getMessage();
        } finally {
            $app->loadIdentity(new User(0));
        }

        // 2026-10-05 fix pass (verification B-4): an uncut agreed rate whose line
        // does not divide exactly, 0.125 x 3 = 0.38. Its document line carries
        // the rate, so the credit picker and REST print 0,125, never 0.38 / 3.
        $rateDocument = 0;
        $app->loadIdentity(new User($superId));

        try {
            $rateInvoice = DocumentIssuer::issue(
                draft: [
                    'doc_type' => DocumentHelper::TYPE_INVOICE, 'id_order' => $orderU, 'id_series' => (int) $series->id, 'language' => $language,
                    'lines' => OrderItemLines::buildSalesLines(
                        orderId: $orderU,
                        docType: DocumentHelper::TYPE_INVOICE,
                        picks: [$lu['LR'] => ['selected' => 1, 'quantity' => 3]],
                        language: $language,
                    ),
                ],
                manageTransaction: true,
                applyStockEffect: false,
            );

            if ((int) ($rateInvoice->id ?? 0) > 0) {
                $rateDocument = (int) $rateInvoice->id;
                $created['documents'][] = $rateDocument;
            }
        } catch (\Throwable $e) {
            $heldIssued .= ' rate invoice: ' . $e::class . ': ' . $e->getMessage();
        } finally {
            $app->loadIdentity(new User(0));
        }

        $rateRest = '(no document)';

        if ($rateDocument > 0) {
            foreach ((array) ($factory->createModel('Document', 'Api', ['ignore_request' => true])->getItem(pk: $rateDocument)->lines ?? []) as $apiLine) {
                $rateRest = ((array) $apiLine)['unit_price_tax_incl']['formatted'] ?? '(missing)';
            }
        }

        $ratePart = [
            'stored' => $rateDocument > 0 ? ($docRates($rateDocument)[(string) $lu['LR']] ?? '(no line)') : '(no document)',
            'picker' => [
                $underSetting(null, static fn () => $pickerCells($orderU)[$rateDocument][$lu['LR']] ?? null),
                $underSetting('currency', static fn () => $pickerCells($orderU)[$rateDocument][$lu['LR']] ?? null),
            ],
            'rest' => $rateRest,
        ];

        $check('[LD2] the invoice of the 0.125 x 1000 line holds 0.12500000 and the ordinary line NULL; a delivery note of it (no money) NULL; after the order line\'s custom price is cleared the credit draft, the credit picker (0,125 / 0,13), REST ({"0.125", "0,125 €", null}) and the re-print (0,10081) still carry the document\'s own, and a credit note of it stores 0.12500000; an uncut 0.125 x 3 (0.38) invoiced alone stores 0.12500000 and its credit picker (0,125 / 0,13) and REST (0,125 €) print the rate, never 0.38 / 3 (fix pass, B-4)',
            [
                'issued' => $heldIssued,
                'invoice' => [$invoiceRates[(string) $lu['LT']] ?? '(no line)', \array_key_exists((string) $lu['LN'], $invoiceRates) ? $invoiceRates[(string) $lu['LN']] : '(no line)'],
                'note' => \array_key_exists((string) $lu['LT'], $noteRates) ? $noteRates[(string) $lu['LT']] : '(no line)',
                'cleared' => [$clearedLT, $orderLineRate],
                'draft' => $creditDraft[0]['custom_unit_price_tax_incl'] ?? '(no key)',
                'picker' => $creditCell,
                'rest' => $apiAfter[$lu['LT']] ?? '(no line)',
                'reprint' => str_contains($reprint, $reprintedUnit),
                'credit' => $creditDocument > 0 ? ($docRates($creditDocument)[(string) $lu['LT']] ?? '(no line)') : '(no credit)',
                'agreed_part' => $ratePart,
            ],
            [
                'issued' => '',
                'invoice' => ['0.12500000', null],
                'note' => null,
                'cleared' => [$noThrow, null],
                'draft' => '0.12500000',
                'picker' => ['0,125', '0,13'],
                // Re-derived 2026-10-08 (FROZEN-STACK): a REST amount is its exact decimal
                // text (owner ruling 2026-10-06, built by API-DECIMAL).
                'rest' => ['amount' => '0.125', 'formatted' => $shopText('0.125'), 'minor_units' => null],
                'reprint' => true,
                'credit' => '0.12500000',
                'agreed_part' => ['stored' => '0.12500000', 'picker' => ['0,125', '0,13'], 'rest' => $shopText('0.125')],
            ]);
    }

    // [LU7] 2026-10-05 fix pass (verification B-2). The popup's frozen
    // composition and the order screen's field impacts state no false
    // arithmetic: the base is the unit AS STORED (12.345) less the stored
    // impacts, exactly, and every figure prints through the one rule at the
    // order's scale under the setting; an impact below one minor unit (0.004)
    // is shown, never dropped.
    $unitSpecs7 = [$unitLine(2, 2469, 1991, '12.345', '9.955', 'Unit composition ' . $run)];
    $placedU7 = OrderCreator::create(draft: $orderDraft($unitSpecs7));
    $orderU7 = (int) $placedU7->orderId;

    if ($orderU7 <= 0 || \count($placedU7->lineIds) !== 1) {
        throw new \RuntimeException('the [LU7] order was not created');
    }

    $storeAsStated($unitSpecs7, $placedU7->lineIds);

    $created['orders'][] = FixtureIds::id('alfa_orders', $orderU7);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 2, id_currency = " . (int) $currency->getId() . ' WHERE id = ' . $orderU7)->execute();
    $lineU7 = (int) $placedU7->lineIds[0];

    foreach ([['LU7 Size ' . $run, 'Large', '2.00000000'], ['LU7 Engraving ' . $run, 'Initials', '0.00400000']] as [$impactLabel, $impactValue, $impactAmount]) {
        $impactRow = (object) [
            'id_order_item' => $lineU7, 'id_order' => $orderU7, 'id_item_field' => $fieldId,
            'id_item_field_value' => $valueIds['a'], 'field_label' => json_encode(['en_gb' => $impactLabel]),
            'value_text' => json_encode(['en_gb' => $impactValue]), 'payload' => null,
            'price_impact_tax_excl' => 0, 'price_impact_tax_incl' => $impactAmount,
        ];
        $db->insertObject('#__alfa_order_item_fields', $impactRow, 'id');

        if ((int) ($impactRow->id ?? 0) <= 0) {
            throw new \RuntimeException('the [LU7] field row was not created');
        }
    }

    $baseLabel = htmlspecialchars(\Joomla\CMS\Language\Text::_('COM_ALFA_ORDER_ITEM_BASE_PRICE'), ENT_QUOTES, 'UTF-8');
    /** The popup's composition (base, impacts) and the order screen's impacts, as printed. */
    $composition = static function () use ($renderPopup, $lineU7, $orderU7, $baseLabel): array {
        $html = $renderPopup($lineU7, $orderU7);
        $at = strpos($html, 'data-price-breakdown-lines');
        $block = $at === false ? '' : substr($html, $at, 4000);
        $block = strstr($block, 'mt-3 mb-2', true) ?: $block;
        $base = preg_match('/<span>' . preg_quote($baseLabel, '/') . '<\/span>\s*<span>([^<]*)<\/span>/', $block, $baseCell) === 1
            ? html_entity_decode($baseCell[1], ENT_QUOTES, 'UTF-8') : '(no base)';
        preg_match_all('/<span class="text-success">([^<]*)<\/span>/', $block, $impactCells);
        $screen = [];

        foreach (OrderHelper::getOrderItems(orderId: $orderU7) as $orderLine) {
            foreach ((array) ($orderLine->fields ?? []) as $orderField) {
                $screen[] = $orderField->impact;
            }
        }

        return [
            'base' => $base,
            'popup' => array_map(static fn (string $cell): string => html_entity_decode($cell, ENT_QUOTES, 'UTF-8'), $impactCells[1]),
            'screen' => $screen,
        ];
    };
    $check('[LU7] the frozen composition of a unit stored as 12.345 with impacts of 2.00 and 0.004: under Auto the base is 10,341 € (the stored unit less the impacts, exactly) beside +2,00 € and +0,004 €; under Currency decimals 10,34 € beside +2,00 € and +0,00 €; the order screen shows the same two impacts; the 0.004 is never dropped',
        ['auto' => $underSetting(null, $composition), 'currency' => $underSetting('currency', $composition)],
        [
            'auto' => [
                'base' => $shopText('10.341'),
                'popup' => ['+' . $shopText('2.00'), '+' . $shopText('0.004')],
                'screen' => ['+' . $shopText('2.00'), '+' . $shopText('0.004')],
            ],
            'currency' => [
                'base' => $shopText('10.34'),
                'popup' => ['+' . $shopText('2.00'), '+' . $shopText('0.00')],
                'screen' => ['+' . $shopText('2.00'), '+' . $shopText('0.00')],
            ],
        ]);
} catch (\Throwable $unexpected) {
    if ($unexpected->getMessage() !== 'preconditions') {
        $fail++;
        echo '  FAIL the suite itself raised ', $unexpected::class, ': ', $unexpected->getMessage(),
            "\n       at ", $unexpected->getFile(), ':', $unexpected->getLine(), "\n";
    }
} finally {
    $db->setMonitor(null);
    $app->loadIdentity(new User(0));
    $teardown();
}

// ══ census, through the second connection ══════════════════════════════════
$ids = static fn (array $list): string => implode(',', array_filter(array_map('intval', array_unique($list)))) ?: '0';
$left = [];

foreach ([
    'alfa_orders' => 'id IN (' . $ids($created['orders']) . ')',
    'alfa_order_items' => 'id_order IN (' . $ids($created['orders']) . ')',
    'alfa_order_item_fields' => 'id_order IN (' . $ids($created['orders']) . ')',
    'alfa_order_activity_log' => 'id_order IN (' . $ids($created['orders']) . ')',
    'alfa_documents' => 'id_order IN (' . $ids($created['orders']) . ')',
    'alfa_document_items' => 'id_document IN (' . $ids($created['documents']) . ')',
    'alfa_document_series' => 'id IN (' . $ids($created['series']) . ')',
    'alfa_user_info' => 'id IN (' . $ids($created['userinfo']) . ')',
    'users' => 'id IN (' . $ids($created['users']) . ') OR username LIKE ' . $other->quote(strtolower($tag) . '.cold.%'),
    'user_usergroup_map' => 'user_id IN (' . $ids($created['users']) . ')',
    'alfa_items' => 'id IN (' . $ids($created['items']) . ') OR sku LIKE ' . $other->quote($tag . '%'),
    'alfa_items_prices' => 'item_id IN (' . $ids($created['items']) . ')',
    'alfa_items_categories' => 'item_id IN (' . $ids($created['items']) . ')',
    'alfa_item_option_values' => 'item_id IN (' . $ids($created['items']) . ')',
    'alfa_item_fields' => 'id IN (' . $ids($created['fields']) . ')',
    'alfa_item_field_values' => 'id IN (' . $ids($created['values']) . ')',
    'alfa_item_combinations' => 'id IN (' . $ids($created['combos']) . ')',
    'alfa_item_combination_values' => 'combination_id IN (' . $ids($created['combos']) . ')',
    'alfa_categories' => 'id IN (' . $ids($created['categories']) . ')',
    'alfa_discounts' => 'id IN (' . $ids($created['discounts']) . ')',
    'alfa_discount_categories' => 'discount_id IN (' . $ids($created['discounts']) . ')',
    'alfa_inventory_reservations' => 'item_id IN (' . $ids($created['items']) . ')',
    'alfa_inventory_movements' => 'item_id IN (' . $ids($created['items']) . ')',
    'alfa_inventory_stock' => 'item_id IN (' . $ids($created['items']) . ')',
    // Placement records go with their order lines: the database removes them.
    'alfa_inventory_line_provenance' => 'order_id IN (' . $ids(list: $created['orders']) . ')',
    'alfa_inventory_operations' => "source_type = 'order' AND source_id IN (" . $ids($created['orders']) . ')',
    'alfa_inventory_locations' => 'id IN (' . $ids($created['locations']) . ')',
] as $table => $where) {
    $count = (int) $other->setQuery("SELECT COUNT(*) FROM `{$p}{$table}` WHERE {$where}")->loadResult();

    if ($count !== 0) {
        $left[$table] = $count;
    }
}

// 2026-10-02 (HYGIENE-2 H9): the tables the teardown names that the list above
// does not, keyed as the teardown keys them, so every table it names is read.
$alerts = [];

foreach (array_filter(array_map('intval', $created['orders'])) as $orderId) {
    $alerts[] = 'dedup_key IN (' . $other->quote('order:' . $orderId) . ', ' . $other->quote('orders.activitylog.' . $orderId) . ')'
        . ' OR dedup_key LIKE ' . $other->quote('documents.autoissue.' . $orderId . '.%');
}

$named = [
    ['alfa_document_taxes', 'id_document IN (' . $ids($created['documents']) . ')'],
    ['alfa_inventory_effect_outbox', 'order_id IN (' . $ids($created['orders']) . ") OR (source_type = 'document' AND source_id IN (" . $ids($created['documents']) . '))'],
    ['alfa_inventory_operations', "source_type = 'document' AND source_id IN (" . $ids($created['documents']) . ')'],
    ['alfa_inventory_stock', 'item_id IN (' . $ids($created['items']) . ')'],
    ['alfa_inventory_stock', 'location_id IN (' . $ids($created['locations']) . ')'],
    ['alfa_inventory_operations', "source_type = 'test_fixture' AND source_id IN (" . $ids($created['items']) . ')'],
    ['alfa_order_downloads', 'id_order IN (' . $ids($created['orders']) . ')'],
    // The tasks of the run's orders, in any state.
    ['alfa_tasks', "subject_type = 'order' AND subject_id IN (" . $ids($created['orders']) . ')'],
    ['alfa_items_price_index', 'item_id IN (' . $ids($created['items']) . ')'],
    ['alfa_notifications', $alerts === [] ? '0 = 1' : '(' . implode(') OR (', $alerts) . ')'],
];

foreach (['combos' => 'id_item_combination', 'items' => 'id_item', 'values' => 'id_item_field_value', 'fields' => 'id_item_field'] as $kind => $key) {
    foreach ($langTables[$kind] as $table) {
        $named[] = [substr($table, \strlen($p)), $key . ' IN (' . $ids($created[$kind]) . ')'];
    }
}

// The runner's tables (its queue, the work it owes, its bells) are this process's
// copies once the status is held (harness/ProcessSeam.php): the run's rows there
// live in the copies, where the teardown removes them, so they are read on this
// connection; the shop's own table is read on the second, for none of the run's.
$residue = static function (array $named) use ($db, $other, $p): array {
    $found = [];

    foreach ($named as [$table, $where]) {
        $readers = ProcessSeam::holds($table) ? ['copy of ' . $table => $db, $table => $other] : [$table => $other];

        foreach ($readers as $key => $reader) {
            $count = (int) $reader->setQuery("SELECT COUNT(*) FROM `{$p}{$table}` WHERE {$where}")->loadResult();

            if ($count !== 0) {
                $found[$key] = ($found[$key] ?? 0) + $count;
            }
        }
    }

    return $found;
};

foreach ($residue($named) as $table => $count) {
    $left[$table] = ($left[$table] ?? 0) + $count;
}

$check('[T1] census through a second connection, and of this process\'s copies: no row of this run survives', $left, []);
$counted = BackgroundTables::judge(before: $censusBefore, after: $census(), prefix: $p);
$check('[T1] every table holds exactly the rows it held, and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
$check('[T1] no shop row was changed: the run\'s status lived in this process only', ProcessSeam::untouched(), []);

// The read of the copies finds what the teardown would leave there: one bell of
// the run's first order, written to the copy of the bells, is counted, then removed.
$firstOrder = (int) (array_values(array_filter(array_map('intval', $created['orders'])))[0] ?? 0);

if (ProcessSeam::holds('alfa_notifications') && $firstOrder > 0) {
    $leftBefore = $residue($named);
    $probe = ProcessSeam::insert('alfa_notifications', ['dedup_key' => 'order:' . $firstOrder, 'created' => gmdate('Y-m-d H:i:s')]);
    $leftWith = $residue($named);
    ProcessSeam::delete('alfa_notifications', ['id' => $probe]);
    $check(
        '[T1] a bell of the run\'s order left in this process\'s copy turns the census red',
        [$leftWith['copy of alfa_notifications'] ?? 0, $leftWith['alfa_notifications'] ?? 0, $residue($named)],
        [($leftBefore['copy of alfa_notifications'] ?? 0) + 1, $leftBefore['alfa_notifications'] ?? 0, $leftBefore],
    );
} else {
    $skipped('[T1] the read of the copies', 'the run made no order, or holds no copy of the bells');
}

// ══ [T2] a teardown that has nothing to remove writes nothing ════════════════
// 2026-10-02 (HYGIENE-2 H9). The teardown is entered once more with every list
// empty, as it is after a run that stopped before its first fixture row. The
// connection's own statement counters say what it executed: no DELETE and no
// UPDATE. Until today an empty list read as 0, and forty DELETEs keyed IN (0)
// ran on tables in which 0 is a real key (a guest's rows, the "all" row of a
// scope).
$writes = static fn (): int => array_sum(array_map(
    static fn (array $row): int => (int) $row['Value'],
    $db->setQuery(
        "SHOW SESSION STATUS WHERE Variable_name IN ('Com_delete', 'Com_delete_multi', 'Com_update', 'Com_update_multi')",
    )->loadAssocList() ?: [],
));

foreach ($created as $kind => $list) {
    if (\is_array($list)) {
        $created[$kind] = [];
    }
}

$created['torn'] = false;
$writesBefore = $writes();
$teardown();
$check('[T2] a teardown entered with every list empty executes no DELETE and no UPDATE', [$created['torn'], $writes() - $writesBefore], [true, 0]);

echo "\norder line edit: {$pass} passed, {$fail} failed, {$skip} skipped\n";

exit($fail === 0 ? 0 : 1);
