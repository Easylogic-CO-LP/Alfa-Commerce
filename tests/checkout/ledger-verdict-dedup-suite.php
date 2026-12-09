<?php

/**
 * Two PaymentLedger promises a gateway plugin depends on.
 *
 * 1. saveVerdict() CARRIES THE STAGED PAYLOAD. A gateway settles a payment with
 *    a compare-and-set (->expectStatus()->saveVerdict()) because it needs to
 *    tell "someone else settled it" from "the write was refused". That path
 *    used to call updateIfStatus() with the builder's columns only, so every
 *    ->pluginData() staged on it was dropped without a word and the plugins
 *    worked around it (a second save(), or JSON in gateway_response). The
 *    payload is now merged under the order lock the write takes — order
 *    first, then the payment row — and written by the SAME conditional UPDATE
 *    as the status: a verdict that loses the race or is refused writes none
 *    of it.
 *
 * 2. ONE PROVIDER REFUND, ONE LEDGER ROW. refundPayment() refuses a refund
 *    whose non-empty transaction_id is already on a refund row of the same
 *    original: that is the provider retrying one refund, not a second refund.
 *    The refusal is the named outcome OUTCOME_DUPLICATE, never a quiet
 *    success, and it is decided inside the order lock create() takes, so two
 *    concurrent retries cannot both pass. An empty reference is never
 *    de-duplicated, references are compared byte for byte (the same letters
 *    in another case are another refund), and the same reference on ANOTHER
 *    payment is another refund. A reference longer than the column is compared
 *    as the column stores it. A full refund writes its row before it flips
 *    the original (p262: then the original is flipped when its refunds cover
 *    it, under the order lock), so a retry never flips it and nothing is put back.
 *
 * A verdict the row still matches but that changes nothing (a payload already
 * stored) is WRITE_OK, not a lost race; and a payload write's side effects run
 * after its commit, with the order taken before the payment row.
 *
 * The concurrent case is real, not simulated: a second PHP process holds the
 * order row, books the same reference and commits only after this process is
 * already waiting on the lock, so the only check that can see it is the one
 * made under the lock.
 *
 * Every row it creates hangs off one disposable guest order or the product of
 * its own that order names (harness/OwnProduct.php, no stock), and is removed
 * on every exit path, including the order's inventory operations. Its payment
 * method is of its own (harness/OwnMethods.php): a Standard method that maps no
 * order status to a completed or a refunded payment; so is the quiet status its
 * order is placed in (harness/OwnStatuses.php); both in this process's copies,
 * which no shop row of is changed. [X1] counts every
 * table of the site on a connection of its own (harness/BackgroundTables.php).
 *
 * Run against a real install, as the site user:
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/ledger-verdict-dedup-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * @since      1.14.0
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'alfa.demosites.gr';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Log\LogEntry;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

// 2026-10-02 (HYGIENE-2 H8): the session this run starts leaves a row in the
// session table, which no census counts. It is removed when the run ends.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
CliSessionRow::watch();
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnMethods.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';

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

define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_alfa/forms');

$app->loadIdentity(new User(0));

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// How deep in a transaction the connection is. Joomla keeps it protected; a
// test may look. A run that dies inside a ledger write would otherwise have
// its teardown rolled back with it when the process ends.
$transactionDepth = (static function () use ($db): \Closure {
    $property = new \ReflectionProperty(\Joomla\Database\DatabaseDriver::class, 'transactionDepth');

    return static fn (): int => (int) $property->getValue($db);
})();

$pass = 0;
$fail = 0;

/**
 * @param string $label What is being asserted.
 * @param mixed  $got   What happened.
 * @param mixed  $want  What had to happen.
 */
$check = static function (string $label, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n";
    echo '    got  ', json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    echo '    want ', json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
};

echo "Verdict payload and refund references\n", str_repeat('=', 70), "\n\n";

// The outcome under test, read by name so the unchanged ledger fails the arm
// that asks for it instead of the whole file failing to compile.
$duplicate = \defined(PaymentLedger::class . '::OUTCOME_DUPLICATE')
    ? (string) \constant(PaymentLedger::class . '::OUTCOME_DUPLICATE')
    : 'duplicate';

// ── the oracle: raw SQL over what the ledger wrote ──────────────────────────
$row = static fn (int $paymentId): ?object => $db->setQuery(
    "SELECT id, transaction_status, amount, note, plugin_data FROM `{$p}alfa_order_payments` WHERE id = " . $paymentId,
)->loadObject() ?: null;

/** The stored payload, decoded; null when the column is NULL or empty. */
$payload = static function (int $paymentId) use ($row): ?array {
    $raw = (string) ($row($paymentId)->plugin_data ?? '');

    if ($raw === '') {
        return null;
    }

    $decoded = json_decode($raw, true);

    return \is_array($decoded) ? $decoded : ['__undecodable' => $raw];
};

/** Refund rows of one original carrying one exact reference (binary compare). */
$rowsUnder = static fn (int $originalId, string $reference): int => (int) $db->setQuery(
    "SELECT COUNT(*) FROM `{$p}alfa_order_payments`
      WHERE payment_type = 'refund' AND id_refunded_payment = {$originalId}
        AND BINARY transaction_id = " . $db->quote($reference),
)->loadResult();

$refundRows = static fn (int $originalId): int => (int) $db->setQuery(
    "SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE payment_type = 'refund' AND id_refunded_payment = " . $originalId,
)->loadResult();

$activityCount = static fn (int $orderId): int => (int) $db->setQuery(
    "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = " . $orderId,
)->loadResult();

// ── census: every table of the site, on a connection of the census's own ────
$oracle = BackgroundTables::second();
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();

// ── what the fixtures need ─────────────────────────────────────────────────
$shopCurrency = Currency::getDefault();
// The order's line is a product of the run's own (OwnProduct, made below once the teardown is registered): a copy of
// the catalogue presence of the shop's first published, priced product that tracks no stock. The shop's product is
// only read. The order is a guest's, so no customer account of the shop is named.
$shopItemId   = (int) $db->setQuery(
    "SELECT i.id FROM `{$p}alfa_items` i WHERE i.state = 1
       AND EXISTS (SELECT 1 FROM `{$p}alfa_items_prices` pr WHERE pr.item_id = i.id) ORDER BY i.id",
)->loadResult();
$itemId       = 0;
// The status the run's orders are placed in: a quiet one of the run's own (OwnStatuses), in this process's copies of
// the status tables, never the shop's.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
$quietStatus = OwnStatuses::make($db, 'ledger-verdict-dedup quiet');

// The run's own 'standard' method that maps NO order status to a completed or a refunded payment, in this process's
// copies of the method tables (OwnMethods), before the first fixture: the unchanged ledger flips an original on the
// full-retry arm, and that flip must not move the fixture order. The shipping method engage() asks for is never used.
[$methodId] = OwnMethods::engage(
    $db,
    payment: ['type' => 'standard', 'name' => 'ledger-verdict-dedup payment', 'params' => ['status_on_completed' => '', 'status_on_cancelled' => '', 'status_on_refunded' => '']],
    shipment: ['type' => 'standard', 'name' => 'ledger-verdict-dedup carrier', 'params' => []],
);

$config = Factory::getApplication()->getConfig();

// ── teardown, registered before the first fixture row ───────────────────────
$torn         = false;
$ownedOrders  = [];
$userInfoMark = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_user_info`")->loadResult();
// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since        = DelayedRuns::since(db: $db);

$teardown = static function () use (&$db, &$p, &$ownedOrders, &$userInfoMark, &$torn, $transactionDepth, $since): void {
    if ($torn) {
        return;
    }

    // A fatal inside a ledger write can leave its transaction open; a DELETE
    // issued inside it would be rolled back with it at shutdown.
    try {
        for ($guard = 0; $guard < 8 && $transactionDepth() > 0; $guard++) {
            echo '  teardown: a transaction was left open at depth ', $transactionDepth(), " — rolling it back\n";
            $db->transactionRollback(true);
        }
    } catch (\Throwable $e) {
        echo '  teardown: rollback — ', $e->getMessage(), "\n";
    }

    $orders = array_values(array_unique(array_filter(array_map('intval', $ownedOrders))));

    if ($orders !== []) {
        $list = implode(',', $orders);

        // Read while the orders still exist: the address ids live on the order.
        $addresses = [];

        try {
            $addresses = array_values(array_filter(array_map('intval', $db->setQuery(
                "SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id IN ({$list})
                 UNION
                 SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id IN ({$list})",
            )->loadColumn() ?: [])));
        } catch (\Throwable $e) {
            echo '  teardown: addresses — ', $e->getMessage(), "\n";
        }

        $statements = [];

        foreach (['alfa_order_shipment_items', 'alfa_order_items', 'alfa_order_payments',
            'alfa_order_shipments', 'alfa_order_activity_log', 'alfa_order_cart_rule'] as $table) {
            $statements[] = "DELETE FROM `{$p}{$table}` WHERE id_order IN ({$list})";
        }

        $statements[] = "DELETE FROM `{$p}alfa_orders` WHERE id IN ({$list})";
        $statements[] = "DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id IN ({$list})";
        // The work the orders' writes owed after their commit, kept as tasks about each order.
        $statements[] = "DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id IN ({$list})";

        $keys = implode(',', array_map(static fn (int $id): string => $db->quote('order:' . $id), $orders));
        $statements[] = "DELETE FROM `{$p}alfa_notifications` WHERE dedup_key IN ({$keys})";

        // Only an address this run's order names AND that is newer than the
        // mark: the checkout helper reuses a customer's existing address.
        $addresses = array_values(array_filter($addresses, static fn (int $id): bool => $id > $userInfoMark));

        if ($addresses !== []) {
            $statements[] = "DELETE FROM `{$p}alfa_user_info` WHERE id IN (" . implode(',', $addresses) . ')';
        }

        foreach ($statements as $sql) {
            try {
                $db->setQuery($sql)->execute();
            } catch (\Throwable $e) {
                echo '  teardown: ', $e->getMessage(), "\n";
            }
        }
    }

    // The run's product, after the order that named it: its rows, its stock ledger and its location, by their ids.
    try {
        OwnProduct::cleanup(db: $db);
    } catch (\Throwable $e) {
        echo '  teardown: the run\'s product: ', $e->getMessage(), "\n";
    }

    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started.
    DelayedRuns::withdraw(db: $db, since: $since);

    $torn = true;
};

register_shutdown_function($teardown);

// The product of the run's own that the fixture order names: it sells and moves no stock (no stock of its own).
$itemId = $shopItemId > 0 ? OwnProduct::copyOf(db: $db, shopItemId: $shopItemId, tag: 'lvd' . bin2hex(random_bytes(4))) : 0;

$fixturesReady = $itemId > 0 && $quietStatus > 0 && $methodId > 0;

if (!$fixturesReady) {
    echo "  FAIL [F0] fixtures: this install cannot host the suite\n";
    echo '    got  ', json_encode([
        'item' => $itemId, 'quiet_status' => $quietStatus, 'own_method' => $methodId,
    ]), "\n";
    echo "    want every value above to be positive\n";
    $teardown();

    echo "\nledger-verdict-dedup: 0 passed, 1 failed\n";

    exit(1);
}

// ═══ fixtures ═══════════════════════════════════════════════════════════════
$made = OrderCreator::create(draft: [
    'id_user'           => 0,
    'customer_is_guest' => 1,
    'customer_name'     => 'Ledger Verdict',
    'customer_email'    => 'ledger.verdict@example.test',
    'id_currency'       => (int) $shopCurrency->getId(),
    'conversion_rate'   => 1.0,
    'id_order_status'   => $quietStatus,
    'id_payment_method' => $methodId,
    'source'            => 'backend',
    'created_by'        => 0,
    'actor_name'        => 'ledger-verdict-dedup-suite',
    'deduct_stock'      => false,
    'lines'             => [[
        'id_item'             => $itemId,
        'quantity'            => 1,
        'total_price_tax_excl' => 100.0,
        'total_price_tax_incl' => 100.0,
    ]],
]);

$orderId       = (int) $made->orderId;
$ownedOrders[] = $orderId;
$run           = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));

$paymentRow = static fn (float $amount, string $status, string $reference): int => (int) PaymentLedger::create([
    'id_order'            => $orderId,
    'payment_type'        => 'payment',
    'transaction_status'  => $status,
    'amount'              => $amount,
    'id_payment_method'   => $methodId,
    'payment_method'      => 'Ledger verdict suite',
    'payment_method_type' => 'standard',
    'transaction_id'      => $reference,
]);

// 10 pending (the verdict arms) + 20 completed (the refund arms) + 10 completed
// (the concurrent arm) + 10 completed (another original) + 3 × 10 completed (the
// full-refund concurrency arms) + 10 completed (the reference arms [D15]-[D21])
// = 90.00 of the order's 100.00.
$verdictId  = $paymentRow(10.0, 'pending', 'LGV-' . $run);
$originalId = $paymentRow(20.0, 'completed', 'LGR-' . $run);

$check(
    '[F1] non-vacuous: an order, a pending payment and a completed payment exist',
    [$orderId > 0, (string) ($row($verdictId)->transaction_status ?? ''), (string) ($row($originalId)->transaction_status ?? '')],
    [true, 'pending', 'completed'],
);

// ═══ 1. saveVerdict() CARRIES THE STAGED PAYLOAD ════════════════════════════
echo "1. saveVerdict() writes the payload with the verdict\n";

// Something another writer stored earlier — the merge must keep it.
PaymentLedger::load($verdictId)->pluginData(['seeded' => 'kept'])->save();
$check('[V0] the seed payload is stored through save()', $payload($verdictId), ['seeded' => 'kept']);

$verdict = PaymentLedger::load($verdictId)
    ->expectStatus(PaymentLedger::STATUS_PENDING)
    ->completed()
    ->bookkeeping()
    ->pluginData(['installments' => 3, 'wallet' => 'apple_pay'])
    ->saveVerdict();

$check('[V1] a compare-and-set that wins answers WRITE_OK', $verdict, PaymentLedger::WRITE_OK);
$check('[V1] and the status moved', (string) ($row($verdictId)->transaction_status ?? ''), 'completed');
$check(
    '[V1] and the staged payload is stored with it, merged over what was there',
    $payload($verdictId),
    ['seeded' => 'kept', 'installments' => 3, 'wallet' => 'apple_pay'],
);

// The row is completed now, so a writer still expecting 'pending' has lost.
$verdict = PaymentLedger::load($verdictId)
    ->expectStatus(PaymentLedger::STATUS_PENDING)
    ->failed()
    ->bookkeeping()
    ->pluginData(['late' => 'must not land'])
    ->saveVerdict();

$check('[V2] a compare-and-set that lost answers WRITE_RACED', $verdict, PaymentLedger::WRITE_RACED);
$check('[V2] the status the winner wrote stands', (string) ($row($verdictId)->transaction_status ?? ''), 'completed');
$check(
    '[V2] and the loser wrote none of its payload — it rides the same conditional write',
    $payload($verdictId),
    ['seeded' => 'kept', 'installments' => 3, 'wallet' => 'apple_pay'],
);

$verdict = PaymentLedger::load($verdictId)
    ->note('LG verdict note ' . $run)
    ->pluginData(['plain' => 1])
    ->saveVerdict();

$check('[V3] a verdict with no expected status answers WRITE_OK', $verdict, PaymentLedger::WRITE_OK);
$check('[V3] its column change is stored', (string) ($row($verdictId)->note ?? ''), 'LG verdict note ' . $run);
$check(
    '[V3] and so is its payload',
    $payload($verdictId),
    ['seeded' => 'kept', 'installments' => 3, 'wallet' => 'apple_pay', 'plain' => 1],
);

$verdict = PaymentLedger::load($verdictId)->pluginData(['only' => 'payload'])->saveVerdict();

$check('[V4] a payload-only verdict answers WRITE_OK', $verdict, PaymentLedger::WRITE_OK);
$check(
    '[V4] and it is a write, not a no-op',
    $payload($verdictId),
    ['seeded' => 'kept', 'installments' => 3, 'wallet' => 'apple_pay', 'plain' => 1, 'only' => 'payload'],
);

$verdict = PaymentLedger::load($verdictId)->removePluginData(['wallet'])->saveVerdict();

$check('[V5] removing a key through a verdict answers WRITE_OK', $verdict, PaymentLedger::WRITE_OK);
$check(
    '[V5] and the key is gone, the rest kept',
    $payload($verdictId),
    ['seeded' => 'kept', 'installments' => 3, 'plain' => 1, 'only' => 'payload'],
);

$amountBefore = (string) ($row($verdictId)->amount ?? '');

$verdict = PaymentLedger::load($verdictId)
    ->expectStatus(PaymentLedger::STATUS_COMPLETED)
    ->amount(9999.0)
    ->bookkeeping()
    ->pluginData(['refused' => 'must not land'])
    ->saveVerdict();

$check('[V6] a verdict the money cap refuses answers WRITE_FAILED', $verdict, PaymentLedger::WRITE_FAILED);
$check('[V6] the amount is untouched', (string) ($row($verdictId)->amount ?? ''), $amountBefore);
$check(
    '[V6] and none of its payload was written',
    $payload($verdictId),
    ['seeded' => 'kept', 'installments' => 3, 'plain' => 1, 'only' => 'payload'],
);

// ── [V7] the payload is merged with the ORDER held, never before it ─────────
// A second process holds the order row. While this write waits for it, that
// process asks for the payment row without waiting. The ledger's hierarchy is
// order first, then the row: a write that took the payment row to merge its
// payload before queueing for the order would be holding it here, and would
// be the one half of a deadlock with any money write already holding the
// order.
$probeCode = <<<'CHILD'
$in = json_decode(stream_get_contents(STDIN), true);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $m = new mysqli($in['host'], $in['user'], $in['password'], $in['db']);
    $m->set_charset('utf8mb4');
    $m->begin_transaction();
    $m->query($in['lock']);
    echo "LOCKED\n";
    fflush(STDOUT);
    usleep(1500000);
    $q = new mysqli($in['host'], $in['user'], $in['password'], $in['db']);
    $q->begin_transaction();
    try {
        $q->query($in['probe']);
        echo "PROBE FREE\n";
    } catch (Throwable $e) {
        echo 'PROBE HELD ', $e->getCode(), "\n";
    }
    $q->rollback();
    usleep(1500000);
    $m->commit();
    echo "COMMITTED\n";
} catch (Throwable $e) {
    echo 'CHILD ERROR ', $e->getMessage(), "\n";
}
CHILD;

/**
 * Run one write while another process holds the order row and probes the
 * payment row mid-wait.
 *
 * @param \Closure $write fn(): mixed — the write under test.
 *
 * @return array{line:string,rest:string,result:mixed,waited:float}
 */
$whileOrderHeld = static function (\Closure $write) use ($probeCode, $config, $p, &$orderId, &$verdictId): array {
    $line   = '';
    $rest   = '';
    $result = null;
    $waited = 0.0;

    $child = proc_open(
        [PHP_BINARY, '-r', $probeCode],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );

    if (!\is_resource($child)) {
        return ['line' => $line, 'rest' => $rest, 'result' => $result, 'waited' => $waited];
    }

    fwrite($pipes[0], (string) json_encode([
        'host'     => (string) $config->get('host'),
        'user'     => (string) $config->get('user'),
        'password' => (string) $config->get('password'),
        'db'       => (string) $config->get('db'),
        'lock'     => "SELECT id FROM `{$p}alfa_orders` WHERE id = {$orderId} FOR UPDATE",
        'probe'    => "SELECT id FROM `{$p}alfa_order_payments` WHERE id = {$verdictId} FOR UPDATE NOWAIT",
    ]));
    fclose($pipes[0]);

    stream_set_timeout($pipes[1], 15);
    $line = trim((string) fgets($pipes[1]));

    if ($line === 'LOCKED') {
        $started = microtime(true);
        $result  = $write();
        $waited  = microtime(true) - $started;
    }

    $rest = trim((string) stream_get_contents($pipes[1]) . ' ' . (string) stream_get_contents($pipes[2]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($child);

    return ['line' => $line, 'rest' => $rest, 'result' => $result, 'waited' => $waited];
};

$held = $whileOrderHeld(static fn (): int => PaymentLedger::load($verdictId)
    ->expectStatus(PaymentLedger::STATUS_COMPLETED)
    ->note('LG V7 ' . $run)
    ->bookkeeping()
    ->pluginData(['v7' => 'after the order'])
    ->saveVerdict());

$check(
    '[V7] non-vacuous: the other process held the order, probed the row and let go',
    [$held['line'], str_contains($held['rest'], 'PROBE '), str_contains($held['rest'], 'COMMITTED')],
    ['LOCKED', true, true],
);
$check('[V7] non-vacuous: this verdict waited on the order lock', $held['waited'] >= 2.0, true);
$check('[V7] while it waited it did not hold the payment row', str_contains($held['rest'], 'PROBE FREE'), true);
$check('[V7] once the order was free it landed', [$held['result'], (string) ($row($verdictId)->note ?? '')], [PaymentLedger::WRITE_OK, 'LG V7 ' . $run]);
$check(
    '[V7] with its payload, merged over what was there when it held the order',
    $payload($verdictId),
    ['seeded' => 'kept', 'installments' => 3, 'plain' => 1, 'only' => 'payload', 'v7' => 'after the order'],
);

// ── [V8] save() with a payload keeps the same order ────────────────────────
// The plain write (no expected status) is the one save() makes most often. It
// merges its payload by the same rule: with the order held, never before.
$held = $whileOrderHeld(static fn (): int|false => PaymentLedger::load($verdictId)
    ->note('LG V8 ' . $run)
    ->pluginData(['v8' => 'after the order'])
    ->save());

$check(
    '[V8] non-vacuous: the other process held the order, probed the row and let go',
    [$held['line'], str_contains($held['rest'], 'PROBE '), str_contains($held['rest'], 'COMMITTED')],
    ['LOCKED', true, true],
);
$check('[V8] non-vacuous: this save() waited on the order lock', $held['waited'] >= 2.0, true);
$check('[V8] while a save() with a payload waited it did not hold the payment row', str_contains($held['rest'], 'PROBE FREE'), true);
$check(
    '[V8] once the order was free it landed, with its payload',
    [$held['result'], (string) ($row($verdictId)->note ?? ''), $payload($verdictId)['v8'] ?? null],
    [$verdictId, 'LG V8 ' . $run, 'after the order'],
);

// ── [V9] a payload opens no transaction around its write ──────────────────
// Status automation, entitlements and document auto-issue call plugin code,
// and plugin code that throws or opens its own transaction must not reach a
// payment write that is still open. The write owes that work as background
// tasks, run once the outermost transaction has committed, and its change-diff
// activity row commits with the write, inside the write's own transaction. A
// payload merged in a transaction of its own put the write, and the work after
// it, one level deeper, inside a transaction still open. So the depth at the
// activity row's INSERT of a write with a payload must be the depth of the same
// write without one.

/**
 * Run a call with a hook on every activity-row INSERT this connection makes.
 *
 * @param \Closure $onInsert fn(): void — runs before the INSERT executes.
 * @param \Closure $call     fn(): mixed — the call under test.
 *
 * @return mixed What the call returned.
 */
$onActivityInsert = static function (\Closure $onInsert, \Closure $call) use ($db) {
    $monitor = new class ($onInsert) implements \Joomla\Database\QueryMonitorInterface {
        public function __construct(private \Closure $onInsert)
        {
        }

        public function startQuery(string $sql, ?array $boundParams = null): void
        {
            if (stripos(ltrim($sql), 'INSERT') === 0 && str_contains($sql, 'alfa_order_activity_log')) {
                ($this->onInsert)();
            }
        }

        public function stopQuery(): void
        {
        }
    };

    $previous = $db->getMonitor();
    $db->setMonitor($monitor);

    try {
        return $call();
    } finally {
        $db->setMonitor($previous);
    }
};

$depthAtActivity = [];
$recordDepth     = static function () use (&$depthAtActivity, $transactionDepth): void {
    $depthAtActivity[] = $transactionDepth();
};

$plainBare = $onActivityInsert($recordDepth, static fn (): int|false => PaymentLedger::load($verdictId)
    ->note('LG V9 plain bare ' . $run)
    ->save());
$plainBareDepths = $depthAtActivity;

$depthAtActivity = [];
$plainSaved      = $onActivityInsert($recordDepth, static fn (): int|false => PaymentLedger::load($verdictId)
    ->note('LG V9 plain ' . $run)
    ->pluginData(['v9' => 'plain'])
    ->save());
$plainDepths = $depthAtActivity;

$depthAtActivity = [];
$armedBare       = $onActivityInsert($recordDepth, static fn (): int|false => PaymentLedger::load($verdictId)
    ->expectStatus(PaymentLedger::STATUS_COMPLETED)
    ->note('LG V9 armed bare ' . $run)
    ->bookkeeping()
    ->save());
$armedBareDepths = $depthAtActivity;

$depthAtActivity = [];
$armedSaved      = $onActivityInsert($recordDepth, static fn (): int|false => PaymentLedger::load($verdictId)
    ->expectStatus(PaymentLedger::STATUS_COMPLETED)
    ->note('LG V9 armed ' . $run)
    ->bookkeeping()
    ->pluginData(['v9' => 'armed'])
    ->save());
$armedDepths = $depthAtActivity;

$check(
    '[V9] non-vacuous: all four writes landed and each logged its change',
    [$plainBare, $plainSaved, $armedBare, $armedSaved, \count($plainBareDepths), \count($plainDepths), \count($armedBareDepths), \count($armedDepths)],
    [$verdictId, $verdictId, $verdictId, $verdictId, 1, 1, 1, 1],
);
$check(
    '[V9] non-vacuous: without a payload the activity row commits with the write, inside its own transaction',
    [($plainBareDepths[0] ?? 0) > 0, ($armedBareDepths[0] ?? 0) > 0],
    [true, true],
);
$check('[V9] a save() with a payload writes at the depth of the same save() without one: no transaction of its own around the write', $plainDepths, $plainBareDepths);
$check('[V9] and so does a compare-and-set save() with a payload', $armedDepths, $armedBareDepths);

// ── [V10] a verdict with nothing left to change is not a lost race ─────────
// A redelivered webhook stages the payload it already stored. The conditional
// UPDATE matches the row and changes nothing; the driver reports 0 rows, which
// must not read as "another channel won". Only a row that left the expected
// status is a lost race.
$storedBefore   = $payload($verdictId);
$activityBefore = $activityCount($orderId);

$repeated = PaymentLedger::load($verdictId)
    ->expectStatus(PaymentLedger::STATUS_COMPLETED)
    ->bookkeeping()
    ->pluginData(['only' => 'payload'])
    ->saveVerdict();
$absentRemoved = PaymentLedger::load($verdictId)
    ->expectStatus(PaymentLedger::STATUS_COMPLETED)
    ->removePluginData(['never_stored'])
    ->saveVerdict();
$realLoss = PaymentLedger::load($verdictId)
    ->expectStatus(PaymentLedger::STATUS_PENDING)
    ->bookkeeping()
    ->pluginData(['only' => 'payload'])
    ->saveVerdict();

$check('[V10] non-vacuous: the payload being repeated is already stored', $storedBefore['only'] ?? null, 'payload');
$check('[V10] an armed verdict whose payload is already stored answers WRITE_OK', $repeated, PaymentLedger::WRITE_OK);
$check('[V10] so does one removing a key that is not there', $absentRemoved, PaymentLedger::WRITE_OK);
$check('[V10] the same payload against a status the row left is still a lost race', $realLoss, PaymentLedger::WRITE_RACED);
$check(
    '[V10] none of them changed the row or logged anything',
    [(string) ($row($verdictId)->transaction_status ?? ''), $payload($verdictId), $activityCount($orderId)],
    ['completed', $storedBefore, $activityBefore],
);

// ═══ 2. ONE PROVIDER REFUND, ONE ROW ════════════════════════════════════════
echo "2. a refund reference already booked on the same payment is refused by name\n";

$check(
    '[D0] the refusal is a named outcome, mirrored for plugins',
    [
        \defined(PaymentLedger::class . '::OUTCOME_DUPLICATE') ? \constant(PaymentLedger::class . '::OUTCOME_DUPLICATE') : null,
        \defined(PaymentsPlugin::class . '::OUTCOME_DUPLICATE') ? \constant(PaymentsPlugin::class . '::OUTCOME_DUPLICATE') : null,
    ],
    ['duplicate', 'duplicate'],
);

$currency = PaymentLedger::refundableRemainder($originalId)->getCurrency();
$money    = static fn (float $amount): Money => Money::of($amount, $currency);

// A call into what the unchanged ledger lacks (referenceHash(), findLinkedRow(),
// the transaction_id_hash column) prints red instead of stopping the suite.
$attempt = static function (\Closure $f): mixed {
    try {
        return $f();
    } catch (\Throwable $e) {
        return ['threw' => get_class($e) . ': ' . $e->getMessage()];
    }
};

/** A row's stored reference and key, read raw. */
$storedReference = static fn (int $id): mixed => $attempt(static fn (): array => (array) $db->setQuery(
    "SELECT transaction_id, transaction_id_hash FROM `{$p}alfa_order_payments` WHERE id = " . $id,
)->loadAssoc());

/** Every column of a row, read raw: a snapshot to compare a refused write against. */
$fullRow = static fn (int $id): ?array => $db->setQuery("SELECT * FROM `{$p}alfa_order_payments` WHERE id = " . $id)->loadAssoc() ?: null;
$refA     = 're_LG_A_' . $run;
$refB     = 're_LG_B_' . $run;
$refC     = 're_LG_C_' . $run;

$first = PaymentLedger::refundPayment($originalId, $money(5.0), [
    'transaction_id' => $refA,
    'gateway_moved'  => true,
    'reason'         => 'LG first',
]);

$check('[D1] the first refund under a reference is booked', [$first['outcome'], $first['refund_id'] > 0], [PaymentLedger::OUTCOME_OK, true]);
$check('[D1] one row carries the reference', $rowsUnder($originalId, $refA), 1);

$activityBefore = $activityCount($orderId);

$second = PaymentLedger::refundPayment($originalId, $money(5.0), [
    'transaction_id' => $refA,
    'gateway_moved'  => true,
    'reason'         => 'LG provider retry',
]);

$check('[D2] the provider retry is refused as a duplicate', $second['outcome'], $duplicate);
$check('[D2] it wrote no row', [$second['refund_id'], $rowsUnder($originalId, $refA), $refundRows($originalId)], [0, 1, 1]);
$check(
    '[D2] its reason names the row that already records it',
    str_contains((string) $second['reason'], '#' . (int) $first['refund_id']),
    true,
);
$check('[D2] and nothing else was written for the order', $activityCount($orderId), $activityBefore);
$check('[D2] the original is still completed', (string) ($row($originalId)->transaction_status ?? ''), 'completed');

$third = PaymentLedger::refundPayment($originalId, $money(5.0), [
    'transaction_id' => $refB,
    'gateway_moved'  => true,
    'reason'         => 'LG another refund',
]);

$check('[D3] a different reference is another refund, and is booked', $third['outcome'], PaymentLedger::OUTCOME_OK);
$check('[D3] two refund rows now', [$rowsUnder($originalId, $refB), $refundRows($originalId)], [1, 2]);

// An empty reference names nothing, so it cannot say two refunds are one. The
// first row stores '' itself (not NULL), so a check that forgot the empty case
// would find it.
$emptyStored = PaymentLedger::create([
    'id_order'            => $orderId,
    'payment_type'        => 'refund',
    'transaction_status'  => 'refunded',
    'amount'              => 1.0,
    'id_refunded_payment' => $originalId,
    'refund_type'         => 'partial',
    'id_payment_method'   => $methodId,
    'transaction_id'      => '',
]);
$noReference  = PaymentLedger::refundPayment($originalId, $money(1.0), ['reason' => 'LG no reference']);
$blankOption  = PaymentLedger::refundPayment($originalId, $money(1.0), ['transaction_id' => '', 'reason' => 'LG blank reference']);

$check(
    '[D4] refunds without a reference are never de-duplicated',
    [$emptyStored !== false, $noReference['outcome'], $blankOption['outcome'], $refundRows($originalId)],
    [true, PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_OK, 5],
);

// 20 − 5 − 5 − 1 − 1 − 1 leaves 7: a retry of A for exactly that would be a FULL
// refund. It must be refused before anything is written (p262: the row comes
// first and the flip only after it, so a refused row flips nothing).
$remaining      = PaymentLedger::refundableRemainder($originalId);
$activityBefore = $activityCount($orderId);

$fullRetry = PaymentLedger::refundPayment($originalId, $remaining, [
    'transaction_id' => $refA,
    'gateway_moved'  => true,
    'reason'         => 'LG retry sized as the remainder',
]);

$check('[D5] non-vacuous: the retry is sized as the whole remainder', $remaining->format(false), $money(7.0)->format(false));
$check('[D5] a retry that would be a full refund is refused as a duplicate', $fullRetry['outcome'], $duplicate);
$check('[D5] the original was never flipped', (string) ($row($originalId)->transaction_status ?? ''), 'completed');
$check('[D5] and nothing was written for the order — no flip, no rollback', $activityCount($orderId), $activityBefore);
$check('[D5] still one row under the reference', [$rowsUnder($originalId, $refA), $refundRows($originalId)], [1, 5]);

// A retry is a retry whatever it asks for: one asking for more than is left is
// still the refund already booked, not an over-refund. Only the early check
// answers this — the amount checks after it would call it not refundable.
$overRetry = PaymentLedger::refundPayment($originalId, $money(8.0), [
    'transaction_id' => $refA,
    'gateway_moved'  => true,
    'reason'         => 'LG retry asking for more than is left',
]);

$check(
    '[D5] a retry asking for more than is left is still answered as a duplicate',
    [$money(8.0)->greaterThan($remaining), $overRetry['outcome'], $refundRows($originalId)],
    [true, $duplicate, 5],
);

// A reference is compared byte for byte: the column's collation folds case,
// a provider's reference does not. The same letters in another case are
// another refund.
$caseVariant = strtolower($refA);
$otherCase   = PaymentLedger::refundPayment($originalId, $money(1.0), [
    'transaction_id' => $caseVariant,
    'gateway_moved'  => true,
    'reason'         => 'LG same letters, other case',
]);

$check('[D9] non-vacuous: the variant differs from the booked reference only by case', [$caseVariant !== $refA, strcasecmp($caseVariant, $refA)], [true, 0]);
$check('[D9] a reference differing only by case is another refund, and is booked', $otherCase['outcome'], PaymentLedger::OUTCOME_OK);
$check('[D9] each spelling carries one row', [$rowsUnder($originalId, $refA), $rowsUnder($originalId, $caseVariant)], [1, 1]);

// ── [D10] an over-long reference is stored whole and compared whole ────────
// Re-authored 2026-09-25 for w17-refund-dedup-matching B: the reference is stored
// whole (the owner: "equality means equality of the complete provider reference"),
// and its lookup key is the SHA-256 of the complete value. A fixed length replaces
// the column width this arm used to read.
$refLong = 're_LG_L_' . $run . '_' . str_repeat('x', 300);

$longFirst = PaymentLedger::refundPayment($originalId, $money(1.0), [
    'transaction_id' => $refLong,
    'gateway_moved'  => true,
    'reason'         => 'LG over-long reference',
]);
$longRetry = PaymentLedger::refundPayment($originalId, $money(1.0), [
    'transaction_id' => $refLong,
    'gateway_moved'  => true,
    'reason'         => 'LG over-long reference, provider retry',
]);

$check('[D10] non-vacuous: the reference is longer than the 254 the column used to hold', mb_strlen($refLong) > 254, true);
$check('[D10] the first refund under an over-long reference is booked', $longFirst['outcome'], PaymentLedger::OUTCOME_OK);
$check('[D10] its provider retry is refused as a duplicate', [$longRetry['outcome'], $longRetry['refund_id']], [$duplicate, 0]);
$check('[D10] ★ one row carries the complete reference', $rowsUnder($originalId, $refLong), 1);
$check(
    '[D10] ★ that row stores it byte for byte, keyed by the SHA-256 of the whole value',
    $storedReference((int) $longFirst['refund_id']),
    ['transaction_id' => $refLong, 'transaction_id_hash' => hash('sha256', $refLong)],
);

// ── [D14] two references sharing their first 254 characters are two refunds ─
$refLong2 = mb_substr($refLong, 0, 254) . 'y' . str_repeat('z', 45);

$check('[D14] non-vacuous: the payment still has at least 1,00 to refund', PaymentLedger::refundableRemainder($originalId)->greaterThanOrEqual($money(1.0)), true);

$longSecond = PaymentLedger::refundPayment($originalId, $money(1.0), [
    'transaction_id' => $refLong2,
    'gateway_moved'  => true,
    'reason'         => 'LG over-long reference sharing the first 254 characters',
]);

$check('[D14] ★ a reference that shares its first 254 characters with a booked one is another refund, and is booked', $longSecond['outcome'], PaymentLedger::OUTCOME_OK);
$check(
    '[D14] ★ each reference has exactly one row, stored whole',
    [$rowsUnder($originalId, $refLong), $rowsUnder($originalId, $refLong2), ($storedReference((int) $longSecond['refund_id'])['transaction_id'] ?? null) === $refLong2],
    [1, 1, true],
);

// ── another process holds the order and books a refund meanwhile ───────────
// It takes the order row, runs its statements, and commits three seconds later.
// This process makes its call while those rows are uncommitted, so every read
// before the lock misses them; only a check made once the lock is granted can
// see them.
$childCode = <<<'CHILD'
$in = json_decode(stream_get_contents(STDIN), true);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $m = new mysqli($in['host'], $in['user'], $in['password'], $in['db']);
    $m->set_charset('utf8mb4');
    $m->query('SET SESSION innodb_lock_wait_timeout = 20');
    $m->begin_transaction();
    foreach ($in['statements'] as $sql) {
        $m->query($sql);
    }
    echo 'LOCKED ', $m->insert_id, "\n";
    fflush(STDOUT);
    sleep(3);
    $m->commit();
    echo "COMMITTED\n";
} catch (Throwable $e) {
    echo 'CHILD ERROR ', $e->getMessage(), "\n";
}
CHILD;

/**
 * A refund row as another writer would insert it: raw SQL, no ledger.
 *
 * @param int    $originalId The payment it refunds.
 * @param float  $amount     Its amount.
 * @param string $reference  Its transaction_id.
 * @param string $refundType 'partial' or 'full'.
 *
 * @return string The INSERT, prefix resolved.
 */
$refundInsert = static function (int $originalId, float $amount, string $reference, string $refundType) use ($db, $p, &$orderId): string {
    $original = $db->setQuery("SELECT * FROM `{$p}alfa_order_payments` WHERE id = " . $originalId)->loadObject();

    $insert = $db->getQuery(true)
        ->insert($db->quoteName('#__alfa_order_payments'))
        ->columns($db->quoteName([
            'id_order', 'id_currency', 'currency_scale', 'amount', 'id_payment_method', 'payment_method',
            'payment_method_type', 'id_refunded_payment', 'payment_type', 'transaction_status',
            'transaction_id', 'refund_type', 'note', 'added',
        ]))
        ->values(implode(',', [
            $orderId,
            (int) ($original->id_currency ?? 0),
            ($original->currency_scale ?? null) === null ? 'NULL' : (int) $original->currency_scale,
            $db->quote(sprintf('%.8F', $amount)),
            (int) ($original->id_payment_method ?? 0),
            $db->quote((string) ($original->payment_method ?? '')),
            $db->quote((string) ($original->payment_method_type ?? '')),
            $originalId,
            $db->quote('refund'),
            $db->quote('refunded'),
            $db->quote($reference),
            $db->quote($refundType),
            $db->quote('ledger-verdict-dedup concurrent writer'),
            $db->quote(Factory::getDate('now', 'UTC')->toSql()),
        ]));

    return $db->replacePrefix((string) $insert);
};

/**
 * Make one call while another process holds the order and runs statements.
 *
 * @param array<string> $statements Run after the order lock, before the commit.
 * @param \Closure      $call       fn(): mixed — the call under test.
 *
 * @return array{line:string,rest:string,result:mixed,waited:float}
 */
$whileAnotherBooks = static function (array $statements, \Closure $call) use ($childCode, $config, $p, &$orderId): array {
    $line   = '';
    $rest   = '';
    $result = null;
    $waited = 0.0;

    $child = proc_open(
        [PHP_BINARY, '-r', $childCode],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );

    if (!\is_resource($child)) {
        return ['line' => $line, 'rest' => $rest, 'result' => $result, 'waited' => $waited];
    }

    fwrite($pipes[0], (string) json_encode([
        'host'       => (string) $config->get('host'),
        'user'       => (string) $config->get('user'),
        'password'   => (string) $config->get('password'),
        'db'         => (string) $config->get('db'),
        'statements' => array_merge(["SELECT id FROM `{$p}alfa_orders` WHERE id = {$orderId} FOR UPDATE"], $statements),
    ]));
    fclose($pipes[0]);

    stream_set_timeout($pipes[1], 15);
    $line = trim((string) fgets($pipes[1]));

    if (str_starts_with($line, 'LOCKED ')) {
        $started = microtime(true);
        $result  = $call();
        $waited  = microtime(true) - $started;
    }

    $rest = trim((string) stream_get_contents($pipes[1]) . ' ' . (string) stream_get_contents($pipes[2]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($child);

    return ['line' => $line, 'rest' => $rest, 'result' => $result, 'waited' => $waited];
};

// ── [D6] the check that matters is the one under the lock ──────────────────
// The other process books reference C against a payment of its own; this
// process asks for C as a partial refund. The payment is fresh so nothing
// earlier in the run decides this arm.
$concurrentId     = $paymentRow(10.0, 'completed', 'LGK-' . $run);
$concurrentStatus = (string) ($row($concurrentId)->transaction_status ?? '');

$d6 = $whileAnotherBooks(
    [$refundInsert($concurrentId, 1.0, $refC, 'partial')],
    static fn (): array => PaymentLedger::refundPayment($concurrentId, $money(1.0), [
        'transaction_id' => $refC,
        'gateway_moved'  => true,
        'reason'         => 'LG concurrent retry',
    ]),
);

$check(
    '[D6] non-vacuous: the other process held the order and committed reference C',
    [$concurrentStatus, str_starts_with($d6['line'], 'LOCKED '), str_contains($d6['rest'], 'COMMITTED')],
    ['completed', true, true],
);
$check('[D6] non-vacuous: this call waited on the order lock', $d6['waited'] >= 2.0, true);
$check('[D6] the concurrent retry is refused as a duplicate, under the lock', $d6['result']['outcome'] ?? null, $duplicate);
$check('[D6] exactly one row carries reference C — the other process\'s', [$rowsUnder($concurrentId, $refC), $refundRows($concurrentId)], [1, 1]);
$check('[D6] and the payment is still completed', (string) ($row($concurrentId)->transaction_status ?? ''), 'completed');

// ── [D11] a concurrent retry of a FULL refund ──────────────────────────────
// The other process refunds the whole payment under reference F — it marks
// the payment refunded and books the row — while this process retries F for
// the remainder. p262 (round 8d): money a provider moved is decided in one
// transaction under the order lock from its first read, so the retry reads the
// payment once the other process has committed and answers as the same retry
// made after it: the payment is refunded already (a finished operation, nothing
// written), not a race, and not a refund to report as unrecorded.
$fullId         = $paymentRow(10.0, 'completed', 'LGF-' . $run);
$refF           = 're_LG_F_' . $run;
$activityBefore = $activityCount($orderId);

$d11 = $whileAnotherBooks(
    [
        "UPDATE `{$p}alfa_order_payments` SET transaction_status = 'refunded' WHERE id = {$fullId}",
        $refundInsert($fullId, 10.0, $refF, 'full'),
    ],
    static fn (): array => PaymentLedger::refundPayment($fullId, null, [
        'transaction_id' => $refF,
        'gateway_moved'  => true,
        'reason'         => 'LG concurrent full retry',
    ]),
);

$check(
    '[D11] non-vacuous: the other process held the order, refunded the payment under F and committed',
    [str_starts_with($d11['line'], 'LOCKED '), str_contains($d11['rest'], 'COMMITTED')],
    [true, true],
);
$check('[D11] non-vacuous: this call waited on the order lock', $d11['waited'] >= 2.0, true);
$check('[D11] (p262 r8d) a concurrent retry of a full refund already booked answers as the same retry after it: already refunded, not a race', $d11['result']['outcome'] ?? null, PaymentLedger::OUTCOME_ALREADY_REFUNDED);
$check(
    '[D11] the payment is refunded once, by one row under F',
    [(string) ($row($fullId)->transaction_status ?? ''), $rowsUnder($fullId, $refF), $refundRows($fullId)],
    ['refunded', 1, 1],
);
$check('[D11] and this call wrote nothing', $activityCount($orderId), $activityBefore);

// ── [D12] a retry sized as the remainder never flips the original ──────────
// The other process books reference R as a partial refund while this process
// retries R for the whole remainder. A full refund writes its row first and
// create() asks for R once it holds the order (p262): no flip, and no rollback
// of one.
$partialId      = $paymentRow(10.0, 'completed', 'LGP-' . $run);
$refR           = 're_LG_R_' . $run;
$sizedAs        = PaymentLedger::refundableRemainder($partialId)->format(false);
$activityBefore = $activityCount($orderId);

$d12 = $whileAnotherBooks(
    [$refundInsert($partialId, 1.0, $refR, 'partial')],
    static fn (): array => PaymentLedger::refundPayment($partialId, null, [
        'transaction_id' => $refR,
        'gateway_moved'  => true,
        'reason'         => 'LG concurrent retry sized as the remainder',
    ]),
);

$check(
    '[D12] non-vacuous: the other process held the order and committed reference R',
    [str_starts_with($d12['line'], 'LOCKED '), str_contains($d12['rest'], 'COMMITTED'), $sizedAs],
    [true, true, $money(10.0)->format(false)],
);
$check('[D12] non-vacuous: this call waited on the order lock', $d12['waited'] >= 2.0, true);
$check('[D12] a concurrent retry sized as the remainder is answered as a duplicate', $d12['result']['outcome'] ?? null, $duplicate);
$check('[D12] the original was never flipped — no flip, no rollback', $activityCount($orderId), $activityBefore);
$check(
    '[D12] it is still completed, with one row under R',
    [(string) ($row($partialId)->transaction_status ?? ''), $rowsUnder($partialId, $refR), $refundRows($partialId)],
    ['completed', 1, 1],
);

// -- [D13] the row before the flip (p262) -----------------------------------
// p262 ([RC2]'s cause): a full refund used to flip the original first and write
// its row afterwards, so every other writer could see a refunded payment with
// no refund row behind it (and a refund ended meanwhile re-evaluated it back to
// completed). Now the row is written first, and the original is flipped only
// once its settled refunds cover it. Round 8d: money a provider moved is one
// transaction under the order lock, and the flip runs after its commit. Seen
// from another connection: at the INSERT of the row's activity line (inside the
// transaction) nothing of the call is visible yet; at the flip's UPDATE (after
// the commit) the row is in the books and the payment is still completed; at
// the flip's activity line the payment is refunded with its row. No reader sees
// a refunded payment with no row behind it.
$windowId     = $paymentRow(10.0, 'completed', 'LGW-' . $run);
$refW         = 're_LG_W_' . $run;
$seen         = [];
$look         = static function () use ($config, $p, $windowId, $refW): array {
    try {
        $other = new \mysqli((string) $config->get('host'), (string) $config->get('user'), (string) $config->get('password'), (string) $config->get('db'));
        $other->set_charset('utf8mb4');
        $status = (string) $other->query("SELECT transaction_status FROM `{$p}alfa_order_payments` WHERE id = {$windowId}")->fetch_row()[0];
        $rows = (int) $other->query("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$windowId} AND transaction_id = '" . $other->real_escape_string($refW) . "'")->fetch_row()[0];
        $other->close();

        return [$status, $rows];
    } catch (\Throwable $e) {
        return ['error ' . $e->getMessage()];
    }
};
$monitor = new class (static function (string $sql) use (&$seen, $look, $windowId): void {
    $sql = ltrim($sql);

    if (stripos($sql, 'INSERT') === 0 && str_contains($sql, 'alfa_order_activity_log')) {
        $seen[] = ['line', ...$look()];
    } elseif (stripos($sql, 'UPDATE') === 0 && str_contains($sql, 'alfa_order_payments') && str_contains($sql, "`transaction_status` = 'refunded'") && str_contains($sql, '`id` = ' . $windowId . ' AND')) {
        $seen[] = ['flip', ...$look()];
    }
}) implements \Joomla\Database\QueryMonitorInterface {
    public function __construct(private \Closure $onQuery)
    {
    }

    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        ($this->onQuery)($sql);
    }

    public function stopQuery(): void
    {
    }
};

$activityBefore = $activityCount($orderId);
$previous       = $db->getMonitor();
$db->setMonitor($monitor);

try {
    $d13 = PaymentLedger::refundPayment($windowId, null, [
        'transaction_id' => $refW,
        'gateway_moved'  => true,
        'reason'         => 'LG the row before the flip',
    ]);
} finally {
    $db->setMonitor($previous);
}

$firstFlip = array_values(array_filter($seen, static fn (array $s): bool => $s[0] === 'flip'))[0] ?? null;
$check(
    '[D13] (p262 r8d) seen from another connection: nothing of the call at the line of its row (one transaction), the row in the books and the payment still completed at the flip, and never a refunded payment with no row',
    [$seen[0] ?? null, $firstFlip, array_values(array_filter($seen, static fn (array $s): bool => ($s[1] ?? '') === 'refunded' && ($s[2] ?? 1) === 0))],
    [['line', 'completed', 0], ['flip', 'completed', 1], []],
);
$check('[D13] (p262) the full refund is booked and then the payment is flipped: two logged changes (the row, the flip)', [$d13['outcome'] ?? null, $activityCount($orderId) - $activityBefore], [PaymentLedger::OUTCOME_OK, 2]);
$check(
    '[D13] (p262) the payment is refunded, with one row under W',
    [(string) ($row($windowId)->transaction_status ?? ''), $rowsUnder($windowId, $refW), $refundRows($windowId)],
    ['refunded', 1, 1],
);

// The same reference on ANOTHER payment is another refund.
$otherId   = $paymentRow(10.0, 'completed', 'LGO-' . $run);
$elsewhere = PaymentLedger::refundPayment($otherId, $money(1.0), [
    'transaction_id' => $refA,
    'gateway_moved'  => true,
    'reason'         => 'LG same reference, other payment',
]);

$check('[D7] non-vacuous: the other payment exists and is completed', (string) ($row($otherId)->transaction_status ?? ''), 'completed');
$check('[D7] the same reference against another payment is booked', $elsewhere['outcome'], PaymentLedger::OUTCOME_OK);
$check('[D7] each payment carries it once', [$rowsUnder($originalId, $refA), $rowsUnder($otherId, $refA)], [1, 1]);

// The rule sits where the row is born, so a refund row built by hand is held
// to it too — and only the reference refuses it: the same row under a fresh
// reference is written.
$handRow = static fn (string $reference): int|false => PaymentLedger::create([
    'id_order'            => $orderId,
    'payment_type'        => 'refund',
    'transaction_status'  => 'refunded',
    'amount'              => 1.0,
    'id_refunded_payment' => $otherId,
    'refund_type'         => 'partial',
    'id_payment_method'   => $methodId,
    'transaction_id'      => $reference,
]);

$handBuilt = $handRow($refA);

$check('[D8] a hand-built refund row repeating a booked reference is refused', $handBuilt, false);
$check('[D8] and not written', [$rowsUnder($otherId, $refA), $refundRows($otherId)], [1, 1]);

$handFresh = $handRow('re_LG_D_' . $run);

$check('[D8] non-vacuous: the same row under a fresh reference is written', [$handFresh !== false && $handFresh > 0, $refundRows($otherId)], [true, 2]);

// ═══ 3. A FAILED OR CANCELLED ROW RESERVES NOTHING; EVERY WAY INTO A MONEY-
//        COUNTING REFUND STATE RUNS THE SAME INVARIANT (w17-refund-dedup-matching B) ═══
echo "3. failed and cancelled refunds reserve no reference; the reference is the complete value\n";

// A fresh original, so no earlier arm decides these.
$refundPay = $paymentRow(10.0, 'completed', 'LGQ-' . $run);
$refF      = 're_LG_FF_' . $run;
$refX      = 're_LG_FX_' . $run;
$refB2     = 're_LG_B2_' . $run;
$refF2     = 're_LG_F2_' . $run;
$refF3     = 're_LG_F3_' . $run;

/** A refund row of $refundPay written through the ledger's create(). */
$voidedRefund = static fn (string $status, string $reference, array $extra = []): int => (int) PaymentLedger::create($extra + [
    'id_order'            => $orderId,
    'payment_type'        => 'refund',
    'transaction_status'  => $status,
    'amount'              => 1.0,
    'id_refunded_payment' => $refundPay,
    'refund_type'         => 'partial',
    'id_payment_method'   => $methodId,
    'transaction_id'      => $reference,
]);

$check('[D15] non-vacuous: the fresh original is completed with 10,00 to refund',
    [(string) ($row($refundPay)->transaction_status ?? ''), PaymentLedger::refundableRemainder($refundPay)->format(false)],
    ['completed', $money(10.0)->format(false)]);

// ── [D15] a failed row does not reserve its reference ──────────────────────
$rowF      = $voidedRefund('failed', $refF);
$snapshotF = $fullRow($rowF);
$bookedA   = PaymentLedger::refundPayment($refundPay, $money(1.0), [
    'transaction_id' => $refF,
    'gateway_moved'  => true,
    'reason'         => 'LG D15 genuine booking',
]);

$check('[D15] ★ a genuine booking under a failed row\'s reference writes a new row', [$rowF > 0, $bookedA['outcome'], $bookedA['refund_id'] > 0 && $bookedA['refund_id'] !== $rowF], [true, PaymentLedger::OUTCOME_OK, true]);
$check('[D15] ★ and the failed row is not rewritten, in any column', $fullRow($rowF) === $snapshotF, true);

// ── [D16] nor does a cancelled row ─────────────────────────────────────────
$rowX      = $voidedRefund('cancelled', $refX);
$snapshotX = $fullRow($rowX);
$bookedX   = PaymentLedger::refundPayment($refundPay, $money(1.0), [
    'transaction_id' => $refX,
    'gateway_moved'  => true,
    'reason'         => 'LG D16 genuine booking',
]);

$check('[D16] ★ a genuine booking under a cancelled row\'s reference writes a new row, and the cancelled row is not rewritten',
    [$rowX > 0, $bookedX['outcome'], $fullRow($rowX) === $snapshotX],
    [true, PaymentLedger::OUTCOME_OK, true]);

// ── [D17] a failed row cannot come back under a reference another owns ─────
// The ledger writes why it refused to the orders log (com_alfa.orders); on a
// storefront request it queues no message, so the reason is read in the log.
$ordersLog = [];
Log::addLogger(
    ['logger' => 'callback', 'callback' => static function (LogEntry $entry) use (&$ordersLog): void {
        $ordersLog[] = (string) $entry->message;
    }],
    Log::ALL,
    ['com_alfa.orders'],
);
$revivedF = PaymentLedger::update($rowF, ['id_order' => $orderId, 'transaction_status' => 'completed']);
$warnedF  = array_values(array_filter(
    $ordersLog,
    static fn (string $text): bool => str_contains($text, 'cannot take reference'),
));

$check('[D17] ★ moving a failed refund back to completed is refused while another active refund of the payment owns its reference',
    [$revivedF, $fullRow($rowF) === $snapshotF, \count($warnedF)],
    [false, true, 1]);

// ── [D18] the compare-and-set path runs the same invariant ─────────────────
$rowG      = $voidedRefund('failed', $refF);
$snapshotG = $fullRow($rowG);
$casG      = PaymentLedger::updateIfStatus($rowG, ['id_order' => $orderId, 'transaction_status' => 'completed'], 'failed');

$check('[D18] ★ updateIfStatus() moving a failed refund to completed under an owned reference answers WRITE_FAILED and writes nothing',
    [$rowG > 0, $casG, $fullRow($rowG) === $snapshotG],
    [true, PaymentLedger::WRITE_FAILED, true]);

// ── [D19] an active refund cannot take a reference another owns ────────────
$bookedB   = PaymentLedger::refundPayment($refundPay, $money(1.0), [
    'transaction_id' => $refB2,
    'gateway_moved'  => true,
    'reason'         => 'LG D19 active refund',
]);
$rowB      = (int) $bookedB['refund_id'];
$snapshotB = $fullRow($rowB);
$retaggedB = PaymentLedger::update($rowB, ['id_order' => $orderId, 'transaction_id' => $refF]);

$check('[D19] ★ giving an active refund a reference another active refund of the payment owns is refused, and the row is unchanged',
    [$bookedB['outcome'], $retaggedB, $fullRow($rowB) === $snapshotB],
    [PaymentLedger::OUTCOME_OK, false, true]);

// ── [D20] pins: a failed row reserves nothing, so it may name anything ─────
$rowF2   = $voidedRefund('failed', $refF2);
$rowF3   = $voidedRefund('failed', $refF3);
$liveF2  = PaymentLedger::update($rowF2, ['id_order' => $orderId, 'transaction_status' => 'completed']);
$tagF3   = PaymentLedger::update($rowF3, ['id_order' => $orderId, 'transaction_id' => $refF]);

$check('[D20] pin: (i) a failed refund whose reference nobody owns may come back to completed; (ii) a failed refund may carry a reference an active refund owns, and stays failed',
    [
        [$liveF2, (string) ($row($rowF2)->transaction_status ?? '')],
        [$tagF3, (string) ($row($rowF3)->transaction_status ?? ''), (string) ($fullRow($rowF3)['transaction_id'] ?? '')],
    ],
    [
        [true, 'completed'],
        [true, 'failed', $refF],
    ]);

// ── [D21] the key: generated by the database, never by the ledger ──────────
$columnInfo = $attempt(static fn (): array => (array) $db->setQuery(
    "SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, CHARACTER_SET_NAME, IS_GENERATED, EXTRA
       FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $db->quote($p . 'alfa_order_payments') . "
        AND COLUMN_NAME IN ('transaction_id', 'transaction_id_hash')",
)->loadAssocList('COLUMN_NAME'));
$keys = array_map('strval', $db->setQuery(
    "SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $db->quote($p . 'alfa_order_payments') . "
        AND INDEX_NAME IN ('idx_transaction_id', 'idx_transaction_id_hash')",
)->loadColumn() ?: []);
sort($keys);

$check('[D21] ★ (a) transaction_id is mediumtext; transaction_id_hash is a stored generated ascii char(64); the full-reference key replaced the column key',
    [
        $columnInfo['transaction_id']['DATA_TYPE'] ?? null,
        array_map('strval', array_intersect_key($columnInfo['transaction_id_hash'] ?? [], ['DATA_TYPE' => 1, 'CHARACTER_MAXIMUM_LENGTH' => 1, 'CHARACTER_SET_NAME' => 1, 'IS_GENERATED' => 1, 'EXTRA' => 1])),
        $keys,
    ],
    [
        'mediumtext',
        ['DATA_TYPE' => 'char', 'CHARACTER_MAXIMUM_LENGTH' => '64', 'CHARACTER_SET_NAME' => 'ascii', 'IS_GENERATED' => 'ALWAYS', 'EXTRA' => 'STORED GENERATED'],
        ['idx_transaction_id_hash'],
    ]);

$parity = $attempt(static function () use ($db, $p, $orderId): array {
    $sqlMismatch = (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId}
            AND NOT (BINARY transaction_id_hash <=> BINARY IF(OCTET_LENGTH(transaction_id) > 0, SHA2(transaction_id, 256), NULL))",
    )->loadResult();
    $rows = $db->setQuery(
        "SELECT id, transaction_id, transaction_id_hash FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} AND OCTET_LENGTH(transaction_id) > 0",
    )->loadObjectList() ?: [];
    $phpMismatch = array_values(array_filter($rows, static fn (object $r): bool => PaymentLedger::referenceHash(reference: (string) $r->transaction_id) !== $r->transaction_id_hash));

    return ['sql' => $sqlMismatch, 'php' => \count($phpMismatch), 'rows' => \count($rows) > 5];
});

$check('[D21] ★ (b) on every row of the order the key is the SHA-256 of the whole reference, in SQL and in PHP', $parity, ['sql' => 0, 'php' => 0, 'rows' => true]);

$refC21  = 're_LG_C21_' . $run;
$refC22  = 're_LG_C22_' . $run;
$bookedC = PaymentLedger::refundPayment($refundPay, $money(1.0), [
    'transaction_id' => $refC21,
    'gateway_moved'  => true,
    'reason'         => 'LG D21 active refund C',
]);
$rowC     = (int) $bookedC['refund_id'];
$movedC   = PaymentLedger::update($rowC, ['id_order' => $orderId, 'transaction_id' => $refC22]);

$check('[D21] ★ (c) a reference change moves the key with it',
    [$bookedC['outcome'], $movedC, $storedReference($rowC)],
    [PaymentLedger::OUTCOME_OK, true, ['transaction_id' => $refC22, 'transaction_id_hash' => hash('sha256', $refC22)]]);

$zeros   = str_repeat('0', 64);
$refD21  = 're_LG_D21_' . $run;
$rowD    = $voidedRefund('refunded', $refD21, ['transaction_id_hash' => $zeros]);
$keyC    = $storedReference($rowC)['transaction_id_hash'] ?? null;
$noteC1  = PaymentLedger::update($rowC, ['id_order' => $orderId, 'transaction_id_hash' => $zeros, 'note' => 'D21d']);
$noteC2  = PaymentLedger::updateIfStatus($rowC, ['id_order' => $orderId, 'transaction_id_hash' => $zeros, 'note' => 'D21d2'], (string) ($row($rowC)->transaction_status ?? ''));
$rawRefused = $attempt(static function () use ($db, $p, $rowC, $zeros): string {
    $db->setQuery("UPDATE `{$p}alfa_order_payments` SET transaction_id_hash = " . $db->quote($zeros) . " WHERE id = {$rowC}")->execute();

    return 'written';
});

$check('[D21] ★ (d) the ledger never writes the key: a create and both updates carrying one are written with the key the database derives',
    [
        $rowD > 0,
        $storedReference($rowD),
        [$noteC1, $noteC2, (string) ($row($rowC)->note ?? '')],
        $storedReference($rowC)['transaction_id_hash'] ?? null,
    ],
    [
        true,
        ['transaction_id' => $refD21, 'transaction_id_hash' => hash('sha256', $refD21)],
        [true, PaymentLedger::WRITE_OK, 'D21d2'],
        $keyC,
    ]);
$check('[D21] ★ (d) non-vacuous: a raw write of the key is refused by the database (error 1906), so a ledger that passed it on would lose its write',
    [\is_array($rawRefused) && str_contains((string) ($rawRefused['threw'] ?? ''), '1906') || (\is_array($rawRefused) && stripos((string) ($rawRefused['threw'] ?? ''), 'generated column') !== false), $storedReference($rowC)['transaction_id_hash'] ?? null],
    [true, hash('sha256', $refC22)]);

$refE    = 'ré_LG_' . $run . ' ';
$bookedE = PaymentLedger::refundPayment($refundPay, $money(1.0), [
    'transaction_id' => $refE,
    'gateway_moved'  => true,
    'reason'         => 'LG D21 multibyte reference with a trailing space',
]);
$foundE = $attempt(static fn (): array => [
    (int) (PaymentLedger::findLinkedRow($refundPay, 'refund', $refE)?->id ?? 0),
    PaymentLedger::findLinkedRow($refundPay, 'refund', rtrim($refE)),
    PaymentLedger::findLinkedRow($refundPay, 'refund', mb_strtoupper($refE)),
]);

$check('[D21] ★ (e) the key is byte-exact: a multibyte reference with a trailing space is found whole, and neither its trimmed nor its upper-case form finds it',
    [$bookedE['outcome'], $foundE],
    [PaymentLedger::OUTCOME_OK, [(int) $bookedE['refund_id'], null, null]]);

$check('[X0] the run left no transaction open', $transactionDepth(), 0);

// ═══ [X1] nothing left behind ═══════════════════════════════════════════════
$teardown();

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
$check('[X1] every table holds exactly the rows it held, and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
BackgroundTables::say(judged: $counted, arm: 'X1');
$check('[X1] no shop row changed: the run\'s method and status were this process\'s copies alone', ProcessSeam::untouched(), []);
$check('[X1] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $ownedOrders), []);
$check('[X1] every inventory table reads as it did before the run\'s product was made', OwnProduct::asFound(), []);
$check('[X1] no delayed run of the shop\'s checks that the run owed is left', DelayedRuns::left(db: $db, since: $since), []);

echo "\nledger-verdict-dedup: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
