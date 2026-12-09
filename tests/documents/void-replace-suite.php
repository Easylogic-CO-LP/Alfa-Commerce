<?php

/**
 * §4B Void & Replace — one coordinated act, never a half-state.
 *
 * The owner's canonical document reconciliation contract, §4B and §14, and the
 * rulings of 2026-09-23. The only two observable outcomes are: the source still
 * ACTIVE with no replacement, or the source VOIDED + the replacement ISSUED +
 * the replacement naming the source in `id_replaces`. [R9] makes the replacement
 * fail AFTER the void has run inside the transaction, and proves the first
 * outcome in full — status, counters, audit rows, and that no listener was told.
 *
 * THE SEVENTEEN OWNER PROOFS, and where each is:
 *   1 clean invoice replaced [R1] · 2 new id and number [R2] · 3 default series,
 *   not the source's [R3] · 4 a new date [R4] · 5 id_replaces [R5] · 6 the
 *   original rewritten only by the canonical void [R6] · 7 the order byte for
 *   byte [R7] · 8 preview == issued [R8] · 9 a failing issue rolls it all back
 *   [R9] · 10 the issuance pair refused [R10] · 11 the replace capability
 *   succeeds [R11] · 12 stock-moving unavailable [R12] · 13 a live corrective
 *   blocks [R13] · 14 surviving claims shrink the replacement [R14] · 15 a
 *   wallet-settled note reversed through the wallet ledger [R15] · 16 no double
 *   settlement reversal, and a refunded note refused [R16] · 17 id_corrects is
 *   never provenance [R17]. Plus: events only after COMMIT [R18], provenance
 *   cannot be forged [R19], a stale preview is refused [R20], the relationship
 *   is audited [R21].
 *
 * THE FOLLOW-UP RULINGS OF 2026-09-24:
 *   BUYER — defaulted from the frozen source [R22], edited, previewed and
 *   persisted exactly [R23], an unpreviewed buyer refused [R24], the issuer's
 *   own validation (tax id [R25], column widths [R26]), a subscriber cannot
 *   rewrite it mid-act [R27], the current order never leaks in [R28], and the
 *   modal round trip through the real controller and view [R29a–d]; an
 *   abandoned edit never comes back [R29e], an untouched field posts back what
 *   it displayed [R29f], a sparse source's blanks stay blank [R29g], and the
 *   read-only source block shows what is carried unchanged [R29h].
 *   CHAIN — five deep with no limit [R30], a corrupt cycle [R31] and self-loop
 *   [R32] read safely and refused, one successor ever [R33].
 *   FILE LOGS — nothing claims a reversal a rollback undid [R34], the committed
 *   lines after COMMIT [R35], a lost envelope transaction refused [R36], an
 *   unwritable log never reports a committed act as failed [R37], nor masks a
 *   veto [R39]; a plain void writes its committed wallet line too [R40].
 *   TARGET — a charge alone is replaced, and nothing left is refused [R38].
 *   SERIES — the follow-up arms draw no number from the real series [R41];
 *   since 2026-09-28 no arm does, the baseline arms and [R44] included; since
 *   2026-09-29 no type of the run is what the product picks for a shop
 *   document while the run is on [T0], and a credit correction of the run's
 *   own sales documents takes the run's credit type by name [T0b].
 *
 * ROUND 2 (2026-09-24, cross-lane review):
 *   BUYER — replacing an EDITED replacement defaults to ITS buyer [R23b].
 *   MODAL — no client validator on the form [R29f], money at the frozen scales
 *   [R29i], an edited email that is not an address refused on the server
 *   [R29j], a source of another order refused [R29k], an external issuer
 *   refused [R29l], operator messages escaped [R29m], the correction modal's
 *   Issue bound to its preview through the controller [R46].
 *   CHAIN — twelve members, past any example limit [R30]; every anomaly kind on
 *   disposable rows: fork [R31b], dangling [R31c], foreign order [R31d], type
 *   mismatch [R31e], non-monotonic [R31f]; a double submit replaces once [R33b].
 *   FILE LOGS — every committed line was written after its row was committed,
 *   seen by a second connection at the instant it was logged [R35] [R40] [R42].
 *   TARGET — charges that net to nothing are no target [R43]; a charge-only note
 *   of a credit type that restores stock moved no stock and is replaced,
 *   twice [R44].
 *   ISSUER — a line whose VAT runs against its gross is refused [R45].
 *
 * ROUND 3 (2026-09-25, returns item 7):
 *   ZERO — a 0,00 quantity correction is replaced by one [CA-b8].
 *   PICKS — a replacement reads only the invoice its note corrects [R47].
 *   BUYER — a credit note that names no document it corrects is refused by the
 *   buyer's named reason, never as a missing document [R48].
 *   UNAVAILABLE — a credit note's replacement previewed before a Void left
 *   another note of the order unrecorded is refused when executed, asked again
 *   under the lock with the source released; the unrecorded note itself and an
 *   invoice stay replaceable [CA-i7]. Fix pass: both operator sentences read
 *   true when they name several notes (3c); the refusal outranks a missing
 *   buyer (8); the unrecorded note's own replacement executes (5b). Unit B4:
 *   the strategy screen asks with the note released, so a grant note's Replace
 *   is refused as unavailable before it is drawn (1b); a refused Replace shows
 *   staff the operator sentence, never the issuer's technical words (3d).
 *   Unit B4 fix pass: what staff read names the note: the correction modal's
 *   strategy rows (1c) (3e), a Replace of the grant note posted anyway (1c),
 *   and a correction in the credit direction, whose row is never "Available"
 *   and whose Issue banner is the sentence naming the note (3f); a refusal's
 *   operator words carrying markup are escaped on a Replace [R29m]. Unit B3
 *   fix pass 2: with two notes unrecorded, a refusal names every note that
 *   blocks the act and exempts only the note being replaced (9); a Void that
 *   commits while the act waits on the order lock is seen by that act (10).
 *   Unit B5 (2026-09-26): a grant note's Replace, refused while the note still
 *   accounts for the notes that take back its grant, says so, naming them, on
 *   the screen and in the act (1b) (1c) (9e); the order-level sentence stays
 *   the calculator's and the proposal's (3b) (3f).
 *   Unit B5 fix pass: a Replace refused by notes that the note being
 *   replaced does not account for is told as that replacement's refusal,
 *   naming the note and the notes, on every surface, never in the
 *   order-level sentence, which stays the calculator's and the proposal's
 *   ((3) (3b)-(3e) (8) (9b)-(9e) (10)).
 *   REFUSALS — every refusal Void & Replace states reaches staff as a plain
 *   sentence naming the document, escaped, and never as the issuer's
 *   technical words, and nothing is written [CA-r1] [R29b]. Fix pass: a
 *   wallet spent after the preview is refused under the lock before
 *   anything is voided (o), and every sentence is pinned word for word (p).
 *
 * ROUND 4 (2026-10-01, returns item 7, unit O2W; unit P-W4 review R4):
 *   CUSTOMER CREDIT — the replacement of a credit note frozen for customer
 *   credit carries that destination: the source's hold ends with its void and
 *   the replacement's begins [W1]; the order screen pays the replacement in
 *   after the act's COMMIT, once [W2], and warns as Issue warns when the
 *   pay-in is refused [W3] or fails [W4], the replacement then waiting; a
 *   source with no destination is replaced as before [W5]; a subscriber that
 *   drops the destination during the act is refused [W6]; the modal says what
 *   happens to the customer credit [W7]; the order's Documents panel says, on
 *   the row of a note that waits, that its credit is not paid in and what is
 *   held [W8]; no document of the section took a shop number [W9].
 *
 * ROUND 5 (2026-10-02, returns item 7, unit O2W additions; the main session's
 * decisions on that unit's open points 1 and 2):
 *   BEFORE NUMBERING — a Replace of a note frozen for customer credit asks
 *   the customer's account inside the act, once the source is voided and
 *   before the replacement is numbered: a blocked account refuses the whole
 *   act, framed as at Issue [W3], and so does a replacement above what the
 *   order can still give back, while the source's own hold does not count
 *   against its replacement [W10]; only a pay-in that fails after the COMMIT
 *   leaves a waiting replacement [W4].
 *   PAY IN — the waiting row offers one action, "Pay in the customer credit",
 *   to whoever may issue the credit, while the note can still take it [W8];
 *   a click pays the note in once, and a double click pays nothing twice
 *   [W11]; on a blocked account the ledger refuses and the row keeps waiting
 *   [W12]; the task is gated as issuing is, pays in only a note of its order
 *   that was issued to customer credit, and spends its key last [W13]; a
 *   source with no destination asks nothing of the account [W14].
 *
 * ROUND 6 (2026-10-02, returns item 7, unit O2W fix pass; the one reviewer's
 * findings O2W-R1, R2, R6 and R7 with the main session's decisions):
 *   WHAT STAFF ARE TOLD — a credit that was not paid in is told in one
 *   sentence for Issue, Replace and the pay-in action: not paid in and why,
 *   the note waits on its row, the three ways out, not by hand [W15] [W16];
 *   a click on a note that is owed nothing is information, not a failure,
 *   and writes no failure line [W11]; a voided note is told that customer
 *   credit cannot receive it, never that it waits [W13] [W16]; the waiting
 *   row names what the note still waits for, and its button does not ask
 *   the browser to validate the credit form's other field [W8].
 *   THE PAYMENTS LEDGER — a refund that names a document is recorded only
 *   while that document is issued: one recorded against a voided and
 *   replaced note is refused before anything is written [W17].
 *
 * ROUND 7 (2026-10-05, unit REFUND-DOC-UPDATE; the O2W fix pass's open point
 * 15.9 (2)): THE DOCUMENT A REFUND NAMES, ON EVERY WRITE. An edit of a refund
 *   row is judged as a new refund is: putting a voided note on it [RD1], a
 *   note of another order or a move to another order [RD2], or raising it
 *   above its note's own ceiling [RD3] is refused in the create's words and
 *   writes nothing. A pending refund whose note was voided before it settles
 *   is refused when an operator settles it, with the way out, and the way out
 *   is recorded; the provider's settle of it is never refused: it is written,
 *   logged CRITICAL and marked for staff [RD4]. A refund that names no
 *   document, and an edit that changes nothing the document answers for, are
 *   as before [RD5]; so is the create path, gateway_moved included [RD6].
 *   Fix pass (2026-10-05): a row turned into a refund is judged [RD8]; a
 *   compare-and-set from one settled status to another is no confirmation
 *   [RD9]; a refund still pending holds its note against a second refund and
 *   a pay-in [RD10]; a settle weighs the note's ceiling, and the provider's
 *   notice is plain words from a language key [RD11] [RD4]; a marked settle
 *   never fails for its log [RD12]; a REST settle of a refund is staff's act
 *   [RD13]; a settle racing a void of its note on two connections is refused
 *   [RD14].
 *
 * FIXTURES. A NON-default invoice series, so the series policy is provable (a
 * replacement that copied the source's series would land on it); a credit type
 * with stock effect NONE, because every core credit type restores stock and is
 * therefore never ordinarily replaceable; a real customer with a paid order,
 * because a credit note can only fund a wallet from money the order took; and
 * two ACL actors — one holding the issuing pair plus the right to void, one
 * holding ONLY documents.replace. Everything is removed; the com_alfa asset's
 * rules are restored byte for byte.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());
\defined('JDEBUG') or \define('JDEBUG', false);

$_SERVER['HTTP_HOST'] = 'alfa.demosites.gr';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/FixtureIds.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OrderNotifications.php';
// 2026-10-06 (SUITE-HAZARD-3): its order lines name a product of the run's own
// (tests/harness/OwnProduct.php), never a shop product.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Alfa\Component\Alfa\Administrator\Service\Document\CorrectionStrategies;
use Alfa\Component\Alfa\Administrator\Service\Document\CreditCalculator;
use Alfa\Component\Alfa\Administrator\Service\Document\CreditInput;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentDraft;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Document\IncrementalCorrection;
use Alfa\Component\Alfa\Administrator\Service\Document\OrderChargeLines;
use Alfa\Component\Alfa\Administrator\Service\Document\OrderItemLines;
use Alfa\Component\Alfa\Administrator\Service\Document\VoidAndReplace;
use Alfa\Component\Alfa\Administrator\Service\DocumentTypes\DocumentTypeRegistry;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrency;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationFacts;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

/**
 * The documents log, made unwritable on demand for [R37]: a callback logger
 * that throws exactly what FormattedtextLogger throws on a file it cannot write.
 * A function name, not a closure, because Log::addLogger() serialises its options.
 */
function voidReplaceSuiteUnwritableLog(\Joomla\CMS\Log\LogEntry $entry): void
{
    if (!empty($GLOBALS['voidReplaceSuiteLogFails'])) {
        throw new \RuntimeException('Cannot write to log file.');
    }
}

/**
 * What a second connection sees at the instant a "committed" line is logged
 * (round 2, 2026-09-24). A committed line may only be written once its row is
 * durable, so the row must already be visible from outside the transaction:
 * the replacement, issued and naming its source, for the documents line; the
 * wallet rows of the note, for a credit line. Named, not a closure, because
 * Log::addLogger() serialises its options; the oracle is reached through
 * $GLOBALS for the same reason.
 */
function voidReplaceSuiteCommitWitness(\Joomla\CMS\Log\LogEntry $entry): void
{
    $oracle = $GLOBALS['voidReplaceSuiteOracle'] ?? null;

    if ($oracle === null) {
        return;
    }

    $p = $oracle->getPrefix();

    // Re-authored (copy-clean 2026-10-12, owner ruling): the documents log reads 'Void & Replace committed: ...'.
    if (preg_match('/Void & Replace committed: .*\(#(\d+)\) voided and replaced by .*\(#(\d+)\)/u', $entry->message, $m) === 1) {
        $row = $oracle->setQuery(
            "SELECT status, COALESCE(id_replaces, 0) AS id_replaces FROM `{$p}alfa_documents` WHERE id = " . (int) $m[2]
        )->loadAssoc();
        $GLOBALS['voidReplaceSuiteWitnessed'][] = [
            'line'   => 'documents',
            'source' => (int) $m[1],
            'saw'    => $row ? [(int) $row['status'], (int) $row['id_replaces']] : null,
        ];

        return;
    }

    if (preg_match('/Customer credit (credit|debit) committed: user \d+, .*\((\w+) #(\d+)\)/u', $entry->message, $m) === 1) {
        $GLOBALS['voidReplaceSuiteWitnessed'][] = [
            'line'   => 'credit',
            'type'   => $m[1],
            'source' => (int) $m[3],
            'saw'    => (array) $oracle->setQuery(
                "SELECT entry_type FROM `{$p}alfa_customer_credit_transactions` WHERE source_type = " . $oracle->quote($m[2])
                . ' AND source_id = ' . (int) $m[3] . ' ORDER BY id'
            )->loadColumn(),
        ];
    }
}

/**
 * Every line written to the payments log, with its priority, for section RD
 * (2026-10-05, unit REFUND-DOC-UPDATE): a settle the provider confirmed
 * against the ledger's check is logged CRITICAL there. A function name, not a
 * closure, because Log::addLogger() serialises its options.
 */
function voidReplaceSuitePaymentsLine(\Joomla\CMS\Log\LogEntry $entry): void
{
    $GLOBALS['voidReplaceSuitePaymentsLines'][] = [(int) $entry->priority, (string) $entry->message];
}

/**
 * Every line written to the orders log, for section RD: the payments ledger
 * writes the detail of a refusal there and tells staff a plain sentence. A
 * function name, not a closure, because Log::addLogger() serialises its
 * options.
 */
function voidReplaceSuiteOrdersLine(\Joomla\CMS\Log\LogEntry $entry): void
{
    $GLOBALS['voidReplaceSuiteOrdersLines'][] = (string) $entry->message;
}

/**
 * The payments log made unwritable on demand, for [RD12] (2026-10-05, unit
 * REFUND-DOC-UPDATE fix pass): it throws what FormattedtextLogger throws on a
 * file it cannot write, as [R37] does for the documents log. A function name,
 * not a closure, because Log::addLogger() serialises its options.
 */
function voidReplaceSuitePaymentsLogFails(\Joomla\CMS\Log\LogEntry $entry): void
{
    if (!empty($GLOBALS['voidReplaceSuitePaymentsLogFails'])) {
        throw new \RuntimeException('Cannot write to log file.');
    }
}

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadDocument();

define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// 2026-10-05 (SUITE-HAZARD-2): this run's grants on the com_alfa asset are written to this
// process's own copy of the assets table, never to the shop's
// (tests/harness/ProcessSeam.php).
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
ProcessSeam::engage($db, 'assets');

// A SECOND CONNECTION: what another request can see is what is COMMITTED.
$oracle = (new DatabaseFactory())->getDriver((string) $app->get('dbtype'), [
    'host'     => (string) $app->get('host'),
    'user'     => (string) $app->get('user'),
    'password' => (string) $app->get('password'),
    'database' => (string) $app->get('db'),
    'prefix'   => (string) $app->get('dbprefix'),
]);
$GLOBALS['voidReplaceSuiteOracle'] = $oracle;
$GLOBALS['voidReplaceSuiteWitnessed'] = [];

$pass = 0;
$fail = 0;
$skip = 0;

$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n";
    echo '       got:  ', var_export($got, true), "\n";
    echo '       want: ', var_export($want, true), "\n";
};

$minor = static fn ($v): int => (int) round((float) $v * 100);

/** The capability check for a GIVEN user, without swapping the identity. */
$can = static fn (string $section, string $action, User $user): bool
    => \Alfa\Component\Alfa\Administrator\Helper\AlfaHelper::can(section: $section, action: $action, user: $user);

echo "§4B Void & Replace — one coordinated act, never a half-state\n", str_repeat('=', 74), "\n\n";

$run = substr(bin2hex(random_bytes(4)), 0, 8);
$state = [
    'orders' => [], 'userinfo' => [], 'documents' => [], 'series' => [], 'types' => [],
    'users' => [], 'groups' => [], 'asset' => 0, 'rulesBefore' => null, 'listeners' => [],
    // One-time keys the pay-in arms posted ([W11]-[W13]): a spent key is a
    // committed claim row, removed by its hash.
    'once' => [],
    // The customer profile row [W18] makes for the profile's credit actions,
    // removed by its id.
    'profiles' => [],
    // The CLI session's metadata row, written when the form token's session
    // starts ([R29]); its id is this run's own and random.
    'session' => '',
    // 2026-10-05 (unit REFUND-DOC-UPDATE): the refund rows section RD writes.
    // A provider's settle against the ledger's check leaves a notice keyed by
    // its refund row; the sweep removes the notice of each recorded id.
    'refunds' => [],
];
$torn = false;
// When the run began: a document issued or voided and a payment row owe the shop's reconciliation check a delayed run
// that no id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

$sweep = static function () use ($db, $p, $app, &$state, &$torn, $since): void {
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

    foreach ($state['listeners'] as [$event, $listener]) {
        $app->getDispatcher()->removeListener($event, $listener);
    }

    // Replacements first could matter to nothing here: every row goes by id.
    $docs = array_map('intval', $state['documents']);

    foreach ($state['orders'] as $orderId) {
        if ((int) $orderId <= 0) {
            continue;
        }

        foreach ($db->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_order = " . (int) $orderId)->loadColumn() ?: [] as $d) {
            $docs[] = (int) $d;
        }
    }

    // 2026-10-05 (unit SMALL-FIXES; the rule of 12:45Z): a statement keyed by
    // one recorded id refuses a non-positive one, in every loop below.
    foreach (array_unique($docs) as $documentId) {
        if ($documentId <= 0) {
            continue;
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'document' AND source_id = {$documentId}")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE source_type = 'document' AND source_id = {$documentId}")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_customer_credit_transactions` WHERE source_type = 'credit_note' AND source_id = {$documentId}")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_document_taxes` WHERE id_document = {$documentId}")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_document_items` WHERE id_document = {$documentId}")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_documents` WHERE id = {$documentId}")->execute());
    }

    foreach ($state['orders'] as $orderId) {
        if ((int) $orderId <= 0) {
            continue;
        }

        foreach (['alfa_order_activity_log', 'alfa_order_items', 'alfa_order_downloads', 'alfa_order_item_fields', 'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_cart_rule'] as $table) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}{$table}` WHERE id_order = " . (int) $orderId)->execute());
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id = " . (int) $orderId)->execute());

        // 2026-10-15 (P2-59): and every notice that links to this run's orders, by the exact link to each:
        // a notice kind not named above, or one about a payment row already removed, is never left behind
        // pointing at an order that is gone (tests/harness/OrderNotifications.php).
        $guarded(static fn () => OrderNotifications::forget(db: $db, orderIds: [(int) $orderId]));

        // The work the order's changes owed after their commit goes with the order.
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = " . (int) $orderId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = " . (int) $orderId)->execute());
    }

    foreach ($state['users'] as $userId) {
        // Only an id this run recorded (2026-10-02, HYGIENE-2 H9): 0 is the
        // guest, and a row keyed by it is the shop's, never this run's.
        if ((int) $userId <= 0) {
            continue;
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = " . (int) $userId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_customer_credit_accounts` WHERE id_user = " . (int) $userId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}user_usergroup_map` WHERE user_id = " . (int) $userId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}users` WHERE id = " . (int) $userId)->execute());
    }

    foreach ($state['profiles'] as $profileId) {
        // Only an id this run recorded: an empty list runs no statement.
        if ((int) $profileId <= 0) {
            continue;
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_users` WHERE id = " . (int) $profileId)->execute());
    }

    foreach ($state['userinfo'] as $infoId) {
        if ((int) $infoId <= 0) {
            continue;
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id = " . (int) $infoId)->execute());
    }

    foreach ($state['series'] as $seriesId) {
        if ((int) $seriesId <= 0) {
            continue;
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_document_series` WHERE id = " . (int) $seriesId)->execute());
    }

    foreach ($state['types'] as $alias) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_document_types` WHERE alias = " . $db->quote($alias))->execute());
    }

    if ($state['asset'] > 0 && $state['rulesBefore'] !== null) {
        $guarded(static fn () => ProcessSeam::update('assets', ['rules' => (string) $state['rulesBefore']], ['id' => (int) $state['asset']]));
    }

    foreach ($state['groups'] as $groupId) {
        if ((int) $groupId <= 0) {
            continue;
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}usergroups` WHERE id = " . (int) $groupId)->execute());
    }

    if ($state['session'] !== '') {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}session` WHERE session_id = " . $db->quote($state['session']))->execute());
    }

    foreach (array_unique($state['once']) as $once) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_action_once` WHERE key_hash = " . $db->quote(hash('sha256', (string) $once)))->execute());
    }

    foreach ($state['refunds'] as $refundId) {
        // Only an id this run recorded: an empty list runs no statement.
        if ((int) $refundId <= 0) {
            continue;
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote('payments.refund.unreconciled.' . (int) $refundId))->execute());
    }

    Access::clearStatics();

    // Last, after every write above: the delayed runs of the shop's checks the run's writes owed and that have not
    // started.
    $guarded(static fn () => DelayedRuns::withdraw(db: $db, since: $since));

    // Only a pass in which every statement ran is final: a failed one is retried by the next pass.
    $torn = !$sweepFailed;
};

register_shutdown_function($sweep);

try {
    // ══ FIXTURE TYPE FIRST: DocumentHelper caches the registry on first read ══
    // 2026-09-29 (HYGIENE fix pass): the product walks the registry in order
    // and takes the first type that fits: the credit type of a correction,
    // the sales type of a positive delta. At ordering 0 this run's types came
    // first, so a shop correction made while the run was on was issued on
    // this run's type and series, and the sweep then removed both. Every type
    // of the run is registered after every type the shop has, and [T0] proves
    // it while the run is on.
    $shopTypes = [];

    foreach ($oracle->setQuery("SELECT alias, quantity_pool FROM `{$p}alfa_document_types` ORDER BY ordering ASC, id ASC")->loadAssocList() ?: [] as $shopType) {
        $shopTypes[(string) $shopType['alias']] = (string) $shopType['quantity_pool'];
    }

    $afterShopTypes = 1 + (int) $oracle->setQuery("SELECT MAX(ordering) FROM `{$p}alfa_document_types`")->loadResult();

    // The stock-free credit type corrects the plain sales type below; before
    // 2026-09-29 it was found as the first credit type of the registry, until
    // 2026-10-05 by its alias, which extends the sales alias. 2026-10-05
    // (DOC-CORRECTS): it states that it corrects the sales type (owner ruling
    // w27 A), so it is registered after it (below).
    $salesAlias = 'voidreplace.sales.' . $run;
    $creditAlias = $salesAlias . '.credit';

    // A sales type that REQUIRES a tax id, for the same reason registered
    // first. No core type sets requires_buyer_tax_id, so without it the
    // issuer's normal buyer validation has nothing to refuse (2026-09-24).
    $taxAlias = 'voidreplace.taxinv.' . $run;
    (new DocumentTypeRegistry())->register(
        definition: [
            'alias'                 => $taxAlias,
            'family'                => DocumentHelper::FAMILY_SALES,
            'quantity_pool'         => DocumentHelper::POOL_SALES,
            'shows_prices'          => 1,
            'movement_mode'         => 'none',
            'requires_buyer_tax_id' => 1,
            'stock_effect'          => DocumentHelper::STOCK_EFFECT_NONE,
            'ordering'              => $afterShopTypes,
        ],
        provider: 'alfa-tests.voidreplace',
        providerVersion: '1.0.0',
    );
    $state['types'][] = FixtureIds::id('alfa_document_types', $taxAlias);

    // A plain sales type with its own default series, registered first for
    // the same reason. The follow-up arms (section K onward) issue and replace
    // on it, so a run draws no number from the shop's real invoice series
    // (reviewer 2026-09-24); since 2026-09-28 the baseline arms issue on a
    // sales type of this run's own too (below).
    (new DocumentTypeRegistry())->register(
        definition: [
            'alias'         => $salesAlias,
            'family'        => DocumentHelper::FAMILY_SALES,
            'quantity_pool' => DocumentHelper::POOL_SALES,
            'shows_prices'  => 1,
            'movement_mode' => 'none',
            'stock_effect'  => DocumentHelper::STOCK_EFFECT_NONE,
            'ordering'      => $afterShopTypes,
        ],
        provider: 'alfa-tests.voidreplace',
        providerVersion: '1.0.0',
    );
    $state['types'][] = FixtureIds::id('alfa_document_types', $salesAlias);

    (new DocumentTypeRegistry())->register(
        definition: [
            'alias'         => $creditAlias,
            'family'        => DocumentHelper::FAMILY_CREDIT,
            'quantity_pool' => DocumentHelper::POOL_CREDIT,
            'shows_prices'  => 1,
            'movement_mode' => 'none',
            'corrects'      => [$salesAlias],
            // NONE on purpose: every core credit type RESTORES stock, and a
            // stock-moving document is never ordinarily replaced (§14).
            'stock_effect'  => DocumentHelper::STOCK_EFFECT_NONE,
            'ordering'      => $afterShopTypes,
        ],
        provider: 'alfa-tests.voidreplace',
        providerVersion: '1.0.0',
    );
    $state['types'][] = FixtureIds::id('alfa_document_types', $creditAlias);

    // 2026-09-28 (HYGIENE, recon/series-gap): the baseline arms (A-J) and
    // [R44] issued on core.invoice and core.credit_invoice, whose replacements
    // take the type's DEFAULT series, so every run drew real numbers from the
    // shop's series and the sweep then deleted the documents. They now issue on
    // a sales type and a restoring credit type of this run's own, each shaped
    // as the core type it stands in for, with a default series and a second,
    // non-default one: a replacement still lands on its type's default and not
    // on the source's series ([R3]), on this run's numbers. The credit alias
    // extends the sales alias, which is how a proposal finds the credit type
    // that corrects a sales document. 2026-09-29 (HYGIENE fix pass): the
    // sales alias no longer carries "invoice", the name a proposal matches a
    // shop invoice's credit type on.
    $invoiceAlias = 'voidreplace.inv.' . $run;
    $restoreAlias = $invoiceAlias . '.credit';

    foreach ([
        $invoiceAlias => [DocumentHelper::FAMILY_SALES, DocumentHelper::POOL_SALES, 'optional', 'no', DocumentHelper::STOCK_EFFECT_NONE],
        $restoreAlias => [DocumentHelper::FAMILY_CREDIT, DocumentHelper::POOL_CREDIT, 'none', 'required', DocumentHelper::STOCK_EFFECT_RESTORE],
    ] as $alias => [$family, $pool, $movement, $original, $effect]) {
        (new DocumentTypeRegistry())->register(
            definition: [
                'alias'             => $alias,
                'family'            => $family,
                'quantity_pool'     => $pool,
                'shows_prices'      => 1,
                'movement_mode'     => $movement,
                'requires_original' => $original,
                // 2026-10-05 (DOC-CORRECTS): the restoring credit type states
                // that it corrects the invoice-shaped type, registered before it.
                'corrects'          => $family === DocumentHelper::FAMILY_CREDIT ? [$invoiceAlias] : [],
                'stock_effect'      => $effect,
                'ordering'          => $afterShopTypes,
            ],
            provider: 'alfa-tests.voidreplace',
            providerVersion: '1.0.0',
        );
        $state['types'][] = FixtureIds::id('alfa_document_types', $alias);
    }

    if (!DocumentHelper::isIssuerEnabled()) {
        $skip++;
        echo "  skip [R0] documents_issuer is not com_alfa on this site\n";
        echo "\nvoid replace: {$pass} passed, {$fail} failed, {$skip} skipped\n";

        exit(0);
    }

    // The series the shop has before this run makes any: [R41] reads that
    // none of this run's documents drew from one of them.
    $shopSeriesIds = array_map('intval', $oracle->setQuery("SELECT id FROM `{$p}alfa_document_series` ORDER BY id")->loadColumn() ?: []);

    $makeSeries = static function (string $docType, string $code, int $isDefault, ?string $prefix = null) use ($db, $run, &$state): int {
        $row = (object) [
            'doc_type' => $docType, 'code' => $code, 'title' => 'void replace fixture ' . $run,
            'prefix' => $prefix ?? $code . '-', 'padding' => 4, 'next_number' => 1, 'year_scoped' => 0,
            'current_year' => null, 'seller_name' => 'Void Replace Fixture Seller', 'is_default' => $isDefault,
            'state' => 1, 'created' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'modified_by' => 0,
        ];
        $db->insertObject('#__alfa_document_series', $row, 'id');
        $state['series'][] = FixtureIds::id('alfa_document_series', (int) $row->id);

        return (int) $row->id;
    };

    $otherInvoiceSeries = $makeSeries($invoiceAlias, 'VRX' . substr($run, 0, 4), 0);
    $creditSeries = $makeSeries($creditAlias, 'VRC' . substr($run, 0, 4), 1);
    $taxSeries = $makeSeries($taxAlias, 'VRT' . substr($run, 0, 4), 1);
    $salesSeries = $makeSeries($salesAlias, 'VRS' . substr($run, 0, 4), 1);
    $defaultInvoiceSeries = $makeSeries($invoiceAlias, 'VRD' . substr($run, 0, 4), 1);
    // The restoring credit type's default: where [R44]'s replacements land.
    $makeSeries($restoreAlias, 'VRR' . substr($run, 0, 4), 1);

    $superId = OwnShop::superUser($db, 'void-replace');
    $super = $container->get(UserFactoryInterface::class)->loadUserById($superId);
    $app->loadIdentity($super);

    // 2026-10-06 (SUITE-HAZARD-3, the owner's rule on test stock): the order
    // lines name a product of this run's own, an unpublished copy of the shop's
    // first product that manages no stock (tests/harness/OwnProduct.php): no
    // storefront lists it and no line of the run reaches a shop product.
    $shopItem = (int) $db->setQuery("SELECT id FROM `{$p}alfa_items` ORDER BY id ASC LIMIT 1")->loadResult();
    $itemId = $shopItem > 0 ? OwnProduct::copyOf($db, $shopItem, 'VR' . strtoupper($run), columns: ['state' => 0]) : 0;
    // The orders stand in a quiet status of the run's own (tests/harness/OwnStatuses.php), in this process's copies of
    // the status tables, never in one of the shop's.
    $quietStatus = OwnStatuses::make($db, 'void-replace quiet');
    $language = DocumentHelper::defaultLanguageTag();

    $check('[R0] non-vacuous: a stock-free credit type, a NON-default invoice series beside the default one, and a Super User',
        [
            'credit_type'   => \in_array($creditAlias, DocumentHelper::creditTypes(), true),
            'type_effect'   => DocumentHelper::stockEffectOf($creditAlias),
            'two_series'    => $otherInvoiceSeries > 0 && $defaultInvoiceSeries > 0 && $otherInvoiceSeries !== $defaultInvoiceSeries,
            'credit_series' => (int) DocumentHelper::defaultSeriesId($creditAlias) === $creditSeries,
            'super'         => $super->authorise('core.admin'),
            'sales_series'  => \in_array($salesAlias, DocumentHelper::salesTypes(), true)
                && (int) DocumentHelper::defaultSeriesId($salesAlias) === $salesSeries,
        ],
        ['credit_type' => true, 'type_effect' => DocumentHelper::STOCK_EFFECT_NONE, 'two_series' => true, 'credit_series' => true, 'super' => true, 'sales_series' => true]);

    $check('[R0p] the order lines name a product of this run\'s own: an unpublished copy that manages no stock, never a shop product',
        $itemId > 0 ? $db->setQuery("SELECT LEFT(sku, 5) AS mark, state, manage_stock FROM `{$p}alfa_items` WHERE id = {$itemId}")->loadAssoc() : null,
        ['mark' => 'OWNP-', 'state' => 0, 'manage_stock' => 0]);

    // 2026-09-29 (HYGIENE fix pass): while this run is on, none of its types
    // may be what the product picks for a shop document. The walk that takes
    // the first type that fits meets every shop type before one of this
    // run's, and no alias of the run carries the name of a shop type.
    $position = array_flip(array_keys(DocumentHelper::typeRows()));
    $runTypes = $state['types'];

    $check('[T0] ★ while this run is on, the product still picks a shop type for a shop document: every type the run registers sorts after every type the shop has, the first credit and sales types are the shop\'s, and no alias of the run carries the name of a shop type',
        [
            'non_vacuous' => [\count($runTypes), \in_array(DocumentHelper::POOL_CREDIT, $shopTypes, true), \in_array(DocumentHelper::POOL_SALES, $shopTypes, true)],
            'after_shop'  => min(PHP_INT_MAX, ...array_map(static fn (string $alias): int => $position[$alias] ?? -1, $runTypes))
                > max(-1, ...array_map(static fn (string $alias): int => $position[$alias] ?? -1, array_keys($shopTypes))),
            'first'       => [\in_array(DocumentHelper::creditTypes()[0] ?? '', $runTypes, true), \in_array(DocumentHelper::salesTypes()[0] ?? '', $runTypes, true)],
            'named'       => array_values(array_filter($runTypes, static fn (string $alias): bool => array_filter(
                array_keys($shopTypes),
                static fn (string $shop): bool => str_contains($alias, str_replace('core.', '', $shop)),
            ) !== [])),
        ],
        ['non_vacuous' => [5, true, true], 'after_shop' => true, 'first' => [false, false], 'named' => []]);

    // ── fixture helpers ─────────────────────────────────────────────────────
    $makeOrder = static function (string $arm, float $qty, int $userId = 0) use ($db, $itemId, $quietStatus, $run, &$state): array {
        $info = (object) ['id_user' => $userId, 'name' => "Void Replace {$arm} {$run}", 'email' => "voidreplace.{$arm}.{$run}@example.test"];
        $db->insertObject('#__alfa_user_info', $info, 'id');
        $state['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $info->id);

        $made = OrderCreator::create(draft: [
            'id_user' => $userId, 'customer_name' => (string) $info->name, 'customer_email' => (string) $info->email,
            'customer_is_guest' => $userId > 0 ? 0 : 1, 'id_order_status' => $quietStatus,
            'id_address_delivery' => (int) $info->id, 'id_address_invoice' => (int) $info->id,
            'source' => 'admin', 'created_by' => 0, 'actor_name' => 'Void replace suite', 'deduct_stock' => false,
            'lines' => [[
                'id_item' => $itemId, 'quantity' => $qty,
                'name' => json_encode(['en_gb' => "Void replace {$arm}"], JSON_UNESCAPED_UNICODE),
                'sku' => 'VR-' . strtoupper($arm) . '-' . $run,
                'unit_price_tax_excl' => 10.00, 'unit_price_tax_incl' => 12.40,
                'total_price_tax_excl' => 10.00 * $qty, 'total_price_tax_incl' => 12.40 * $qty, 'tax_rate' => 24.0,
            ]],
        ]);
        $state['orders'][] = FixtureIds::id('alfa_orders', (int) $made->orderId);

        return [(int) $made->orderId, (int) ($made->lineIds[0] ?? 0)];
    };

    $invoice = static function (int $orderId, int $lineId, float $qty, int $seriesId, array $extra = []) use ($invoiceAlias, $language, &$state): object {
        $document = DocumentIssuer::issue([
            'doc_type' => $invoiceAlias, 'id_order' => $orderId, 'id_series' => $seriesId, 'language' => $language,
            'buyer_name' => 'Replace Buyer Ltd', 'buyer_vat_number' => 'EL123456789',
            'lines' => OrderItemLines::buildSalesLines(
                orderId: $orderId, docType: $invoiceAlias,
                picks: [$lineId => ['selected' => 1, 'quantity' => $qty]], language: $language,
            ),
        ] + $extra, true, false);
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $document->id);

        return $document;
    };

    $setQuantity = static function (int $lineId, float $qty) use ($db, $p): void {
        $db->setQuery(
            "UPDATE `{$p}alfa_order_items` SET quantity = {$qty}, total_price_tax_excl = " . (10.00 * $qty)
            . ', total_price_tax_incl = ' . (12.40 * $qty) . ' WHERE id = ' . (int) $lineId
        )->execute();
    };

    $status = static fn (int $documentId): int => (int) $oracle->setQuery(
        "SELECT status FROM `{$p}alfa_documents` WHERE id = {$documentId}"
    )->loadResult();

    $seriesNext = static fn (int $seriesId): int => (int) $oracle->setQuery(
        "SELECT next_number FROM `{$p}alfa_document_series` WHERE id = {$seriesId}"
    )->loadResult();

    $fingerprintOfRows = static fn (string $sql): string => md5((string) json_encode($oracle->setQuery($sql)->loadAssocList()));

    // ── [CA-r1] what staff read of a refused Void & Replace ─────────────────
    // 2026-09-26 (returns item 7, unit B5; unit B4 fix-pass review P-F4):
    // every refusal DocumentIssuer::replace() states carries an operator
    // sentence, so staff never read "DocumentIssuer: void and replace failed:
    // …"; the technical message stays the exception's and the log's. Each leg
    // asks one refusal path for its key and its sentence (no class name, no
    // "#id"), and that nothing was written. replaceDocument() prints that
    // sentence escaped ([R29m]); the legs driven through it show so. (a) is
    // [R29b]; (b), (d)-(g) and (i) are driven through the controller, after
    // [R29m]; (c), (h), (j)-(n) ask the issuer itself.
    $replaceRefusal = static function (callable $act): array {
        try {
            $act();

            return ['key' => 'NOT REFUSED', 'text' => '', 'plain' => false];
        } catch (\Throwable $e) {
            $refusal = DocumentRefusedException::in($e);
            $text = $refusal?->operatorText() ?? $e->getMessage();

            // Fix pass 2026-09-26 (review F1): a raw key is never plain; a lost
            // language string would otherwise read as its own expectation.
            return [
                'key'   => $refusal?->key() ?? '',
                'text'  => $text,
                'plain' => !str_contains($text, 'DocumentIssuer') && preg_match('/#\d/', $text) !== 1
                    && preg_match('/^COM_ALFA_[A-Z_]+$/', $text) !== 1,
            ];
        }
    };
    /** What an act must not have written: the source's status, its successors and the order's documents. */
    $writtenR1 = static fn (int $orderId, int $documentId): array => [
        (int) $oracle->setQuery("SELECT status FROM `{$p}alfa_documents` WHERE id = {$documentId}")->loadResult(),
        (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_replaces = {$documentId}")->loadResult(),
        (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = {$orderId}")->loadResult(),
    ];
    /** A refusal's expected reading: its key and its sentence, plain. */
    $plainR1 = static fn (string $key, ...$values): array => ['key' => $key, 'text' => Text::sprintf($key, ...$values), 'plain' => true];

    // ── what listeners are told, and what was COMMITTED when they were told ─
    $told = [];
    $recorder = static function (string $name) use (&$told, $oracle, $p): callable {
        return static function ($event) use (&$told, $name, $oracle, $p): void {
            $document = $event->getArgument('document');
            $id = (int) ($document->id ?? 0);
            $told[] = [
                'event'            => $name,
                'id'               => $id,
                // Read on the SECOND connection: only a committed row is visible there.
                'committed_status' => (int) $oracle->setQuery("SELECT status FROM `{$p}alfa_documents` WHERE id = {$id}")->loadResult(),
            ];
        };
    };

    foreach (['onDocumentVoided', 'onDocumentIssued'] as $eventName) {
        $listener = $recorder($eventName);
        $app->getDispatcher()->addListener($eventName, $listener);
        $state['listeners'][] = [$eventName, $listener];
    }

    // ═══════════════════════════════════════════════════════════════════════
    // A — the clean replacement: identity, series, date, provenance, figures
    // ═══════════════════════════════════════════════════════════════════════
    [$orderA, $lineA] = $makeOrder('a', 4);
    $sourceA = $invoice($orderA, $lineA, 4, $otherInvoiceSeries);

    // A past date on the source, so "the replacement is dated when it is
    // issued" is a comparison that can fail.
    $db->setQuery(
        "UPDATE `{$p}alfa_documents` SET issue_date = '2026-01-15 10:00:00', issue_date_local = '2026-01-15' WHERE id = " . (int) $sourceA->id
    )->execute();

    $setQuantity($lineA, 3);

    $sourceBefore = $oracle->setQuery("SELECT * FROM `{$p}alfa_documents` WHERE id = " . (int) $sourceA->id)->loadAssoc();
    $sourceItemsBefore = $fingerprintOfRows("SELECT * FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $sourceA->id . ' ORDER BY id');
    $sourceTaxesBefore = $fingerprintOfRows("SELECT * FROM `{$p}alfa_document_taxes` WHERE id_document = " . (int) $sourceA->id . ' ORDER BY id');
    $orderRowBefore = $fingerprintOfRows("SELECT * FROM `{$p}alfa_orders` WHERE id = {$orderA}");
    $orderItemsBefore = $fingerprintOfRows("SELECT * FROM `{$p}alfa_order_items` WHERE id_order = {$orderA} ORDER BY id");
    $defaultNextBefore = $seriesNext($defaultInvoiceSeries);
    $otherNextBefore = $seriesNext($otherInvoiceSeries);

    $proposalA = VoidAndReplace::propose((int) $sourceA->id, $super);

    $check('[R0b] proposing wrote nothing: the source is still issued, no document was added, no counter moved',
        [
            'available' => $proposalA->available,
            'source'    => $status((int) $sourceA->id),
            'documents' => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = {$orderA}")->loadResult(),
            'counters'  => [$seriesNext($defaultInvoiceSeries), $seriesNext($otherInvoiceSeries)],
        ],
        [
            'available' => true,
            'source'    => DocumentHelper::STATUS_ISSUED,
            'documents' => 1,
            'counters'  => [$defaultNextBefore, $otherNextBefore],
        ]);

    $told = [];
    $replacementA = VoidAndReplace::execute((int) $sourceA->id, 'void replace suite: clean replacement', $proposalA->fingerprint, $super);
    $state['documents'][] = FixtureIds::id('alfa_documents', (int) $replacementA->id);

    $check('[R1] a clean non-stock invoice is voided and replaced in one act',
        ['source' => $status((int) $sourceA->id), 'replacement' => $status((int) $replacementA->id)],
        ['source' => DocumentHelper::STATUS_VOIDED, 'replacement' => DocumentHelper::STATUS_ISSUED]);

    $check('[R2] the replacement is a NEW document with a NEW number — the original keeps its own',
        [
            'new_id'      => (int) $replacementA->id !== (int) $sourceA->id,
            'new_number'  => (string) $replacementA->number_formatted !== (string) $sourceA->number_formatted,
            'source_kept' => (string) $oracle->setQuery("SELECT number_formatted FROM `{$p}alfa_documents` WHERE id = " . (int) $sourceA->id)->loadResult(),
        ],
        ['new_id' => true, 'new_number' => true, 'source_kept' => (string) $sourceA->number_formatted]);

    $check('[R3] the replacement takes the type\'s DEFAULT series and its next number — NOT the source\'s series, which did not move',
        [
            'series'       => (int) $replacementA->id_series,
            'number'       => (int) $replacementA->number,
            'default_next' => $seriesNext($defaultInvoiceSeries),
            'source_series_next' => $seriesNext($otherInvoiceSeries),
        ],
        [
            'series'       => $defaultInvoiceSeries,
            'number'       => $defaultNextBefore,
            'default_next' => $defaultNextBefore + 1,
            'source_series_next' => $otherNextBefore,
        ]);

    $check('[R4] the replacement is dated when it is issued, not on the source\'s 2026-01-15',
        [
            'source_date'      => (string) $oracle->setQuery("SELECT issue_date_local FROM `{$p}alfa_documents` WHERE id = " . (int) $sourceA->id)->loadResult(),
            'replacement_date' => (string) $replacementA->issue_date_local,
        ],
        ['source_date' => '2026-01-15', 'replacement_date' => Factory::getDate('now', DocumentHelper::shopTimezone())->format('Y-m-d', true)]);

    $check('[R5] replacement.id_replaces is the original, and the inverse is derived — no replaced_by column exists',
        [
            'id_replaces'   => (int) $replacementA->id_replaces,
            'derived'       => (int) $oracle->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_replaces = " . (int) $sourceA->id)->loadResult(),
            'no_replaced_by' => (int) $oracle->setQuery(
                "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$p}alfa_documents' AND COLUMN_NAME = 'replaced_by'"
            )->loadResult(),
        ],
        ['id_replaces' => (int) $sourceA->id, 'derived' => (int) $replacementA->id, 'no_replaced_by' => 0]);

    $sourceAfter = $oracle->setQuery("SELECT * FROM `{$p}alfa_documents` WHERE id = " . (int) $sourceA->id)->loadAssoc();
    $changed = array_keys(array_filter($sourceAfter, static fn ($v, $k) => ($sourceBefore[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH));
    sort($changed);

    // A CLASSIFICATION, not a list: `modified`/`modified_by` are canonical
    // void columns too, but whether their VALUE changes depends on the clock
    // second and on who issued it — so the arm asks that nothing OUTSIDE the
    // canonical set moved, and that the four void facts were set.
    $canonical = ['modified', 'modified_by', 'status', 'void_reason', 'voided_at', 'voided_by'];

    $check('[R6] the original changed ONLY in the canonical void columns; its lines and VAT rows are byte-identical',
        [
            'outside'    => array_values(array_diff($changed, $canonical)),
            'void_facts' => array_values(array_intersect(['status', 'void_reason', 'voided_at', 'voided_by'], $changed)),
            'items'      => $fingerprintOfRows("SELECT * FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $sourceA->id . ' ORDER BY id'),
            'taxes'      => $fingerprintOfRows("SELECT * FROM `{$p}alfa_document_taxes` WHERE id_document = " . (int) $sourceA->id . ' ORDER BY id'),
        ],
        [
            'outside'    => [],
            'void_facts' => ['status', 'void_reason', 'voided_at', 'voided_by'],
            'items'      => $sourceItemsBefore,
            'taxes'      => $sourceTaxesBefore,
        ]);

    $check('[R7] the current order is byte-identical: its row and its lines',
        [
            'order' => $fingerprintOfRows("SELECT * FROM `{$p}alfa_orders` WHERE id = {$orderA}"),
            'items' => $fingerprintOfRows("SELECT * FROM `{$p}alfa_order_items` WHERE id_order = {$orderA} ORDER BY id"),
        ],
        ['order' => $orderRowBefore, 'items' => $orderItemsBefore]);

    $issuedLines = $oracle->setQuery(
        "SELECT quantity, total_tax_excl, tax_amount, total_tax_incl FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $replacementA->id . ' ORDER BY id'
    )->loadAssocList();

    $check('[R8] preview == issued: every line, and the totals, to the minor unit — the current three units, never a clone of the original four',
        [
            'lines'  => array_map(static fn ($l): array => [(float) $l->quantity, $minor($l->total_tax_excl), $minor($l->tax_amount), $minor($l->total_tax_incl)], $proposalA->preview->lines),
            'totals' => [$minor($proposalA->preview->totals->excl), $minor($proposalA->preview->totals->tax), $minor($proposalA->preview->totals->incl)],
            'source_total' => $minor($sourceA->total_tax_incl),
        ],
        [
            'lines'  => array_map(static fn ($l): array => [(float) $l['quantity'], $minor($l['total_tax_excl']), $minor($l['tax_amount']), $minor($l['total_tax_incl'])], $issuedLines),
            'totals' => [$minor($replacementA->total_tax_excl), $minor($replacementA->total_tax), $minor($replacementA->total_tax_incl)],
            'source_total' => 4960,
        ]);

    $check('[R17a] an invoice replacement carries NO id_corrects: provenance is id_replaces, and id_corrects is the credit axis',
        (int) ($replacementA->id_corrects ?? 0), 0);

    $check('[R18] listeners were told only AFTER COMMIT: when each event fired, a second connection already saw the committed row',
        $told,
        [
            ['event' => 'onDocumentVoided', 'id' => (int) $sourceA->id, 'committed_status' => DocumentHelper::STATUS_VOIDED],
            ['event' => 'onDocumentIssued', 'id' => (int) $replacementA->id, 'committed_status' => DocumentHelper::STATUS_ISSUED],
        ]);

    $check('[R21] the relationship is audited on its own, naming both documents and the strategy',
        (array) $oracle->setQuery(
            "SELECT event FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderA} AND event = 'document.replaced'"
        )->loadColumn(),
        ['document.replaced']);

    // ═══════════════════════════════════════════════════════════════════════
    // B — the replacement FAILS after the void ran: nothing may remain
    // ═══════════════════════════════════════════════════════════════════════
    [$orderB, $lineB] = $makeOrder('b', 2);
    $sourceB = $invoice($orderB, $lineB, 2, $defaultInvoiceSeries);
    $proposalB = VoidAndReplace::propose((int) $sourceB->id, $super);

    $countersBefore = [$seriesNext($defaultInvoiceSeries), $seriesNext($otherInvoiceSeries)];
    $activityBefore = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderB}")->loadResult();
    $documentsBefore = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = {$orderB}")->loadResult();

    // A subscriber that vetoes the REPLACEMENT's issue — which runs after the
    // void has already happened inside the transaction.
    $veto = static function ($event): void {
        if ((int) ($event->getDraft()['id_replaces'] ?? 0) > 0) {
            throw new RuntimeException('void replace suite: the replacement issue is vetoed');
        }
    };
    $app->getDispatcher()->addListener('onDocumentBeforeIssue', $veto);
    $state['listeners'][] = ['onDocumentBeforeIssue', $veto];

    $told = [];
    $failure = '';

    try {
        VoidAndReplace::execute((int) $sourceB->id, 'void replace suite: must roll back', $proposalB->fingerprint, $super);
    } catch (\Throwable $e) {
        $failure = $e->getMessage();
    }

    $app->getDispatcher()->removeListener('onDocumentBeforeIssue', $veto);

    $check('[R9] ★ a replacement that fails AFTER the void rolls the WHOLE act back: source still active, no replacement, no counter moved, no audit row, and no listener told',
        [
            'failed'      => str_contains($failure, 'vetoed'),
            'source'      => $status((int) $sourceB->id),
            'voided_at'   => $oracle->setQuery("SELECT voided_at FROM `{$p}alfa_documents` WHERE id = " . (int) $sourceB->id)->loadResult(),
            'replacement' => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_replaces = " . (int) $sourceB->id)->loadResult(),
            'documents'   => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = {$orderB}")->loadResult(),
            'counters'    => [$seriesNext($defaultInvoiceSeries), $seriesNext($otherInvoiceSeries)],
            'activity'    => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderB}")->loadResult(),
            'told'        => $told,
        ],
        [
            'failed'      => true,
            'source'      => DocumentHelper::STATUS_ISSUED,
            'voided_at'   => null,
            'replacement' => 0,
            'documents'   => $documentsBefore,
            'counters'    => $countersBefore,
            'activity'    => $activityBefore,
            'told'        => [],
        ]);

    // ═══════════════════════════════════════════════════════════════════════
    // C — stock-moving: a COMBINED invoice moved the goods
    // ═══════════════════════════════════════════════════════════════════════
    [$orderC, $lineC] = $makeOrder('c', 2);
    $sourceC = $invoice($orderC, $lineC, 2, $defaultInvoiceSeries, ['is_combined' => true, 'movement_purpose' => '1']);
    $proposalC = VoidAndReplace::propose((int) $sourceC->id, $super);
    $forced = '';

    try {
        // Past the screen, straight at the issuer: the lock-held guard is the barrier.
        DocumentIssuer::replace(
            (int) $sourceC->id, 'void replace suite: forced past the screen',
            static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $sourceC->id)),
            str_repeat('0', 64), $superId,
        );
    } catch (\Throwable $e) {
        $forced = $e->getMessage();
    }

    $check('[R12] a stock-moving document is UNAVAILABLE with the reason — on the screen, and at the issuer when forced past it — and stays active',
        [
            'reason'  => $proposalC->reason,
            'forced'  => str_contains($forced, 'moved stock'),
            'source'  => $status((int) $sourceC->id),
            'no_repl' => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_replaces = " . (int) $sourceC->id)->loadResult(),
        ],
        ['reason' => CorrectionStrategies::REASON_STOCK_MOVING, 'forced' => true, 'source' => DocumentHelper::STATUS_ISSUED, 'no_repl' => 0]);

    // [CA-r1] (c) the stock refusal, as staff read it.
    $writtenBeforeC = $writtenR1($orderC, (int) $sourceC->id);
    $movedC = $replaceRefusal(static fn () => DocumentIssuer::replace(
        (int) $sourceC->id, 'void replace suite: [CA-r1] (c)',
        static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $sourceC->id)),
        str_repeat('0', 64), $superId,
    ));

    $check('[CA-r1] (c) ★ the Replace of a document that moved stock is refused in the plain sentence naming it, never in the issuer\'s words, and nothing is written',
        ['refusal' => $movedC, 'written' => $writtenR1($orderC, (int) $sourceC->id)],
        ['refusal' => $plainR1('COM_ALFA_REPLACEMENT_REFUSED_STOCK_MOVING', (string) $sourceC->number_formatted), 'written' => $writtenBeforeC]);

    // ═══════════════════════════════════════════════════════════════════════
    // D — a live corrective blocks
    // ═══════════════════════════════════════════════════════════════════════
    [$orderD, $lineD] = $makeOrder('d', 3);
    $sourceD = $invoice($orderD, $lineD, 3, $defaultInvoiceSeries);
    // Re-authored 2026-09-24 (owner ruling 3): a credit is made out to the
    // buyer of the document it corrects, read through the issuer's one reader,
    // and the issuer refuses any other. This note and the six below (noteF,
    // noteG, noteR3, itemNoteY2, noteN, noteN2) used to carry NO buyer against
    // an invoice that has one; each now carries its corrected invoice's frozen
    // buyer, so every arm keeps its meaning.
    $noteD = DocumentIssuer::issue([
        'doc_type' => $creditAlias, 'id_order' => $orderD, 'id_series' => $creditSeries, 'id_corrects' => (int) $sourceD->id, 'language' => $language,
        'lines' => OrderItemLines::buildCreditLines(correctsId: (int) $sourceD->id,
            picks: [$lineD => ['selected' => 1, 'quantity' => 1]]),
    ] + DocumentIssuer::frozenBuyer($sourceD), true, false);
    $state['documents'][] = FixtureIds::id('alfa_documents', (int) $noteD->id);
    $blocked = '';

    try {
        DocumentIssuer::replace((int) $sourceD->id, 'void replace suite: blocked',
            static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $sourceD->id)),
            str_repeat('0', 64), $superId);
    } catch (\Throwable $e) {
        $blocked = $e->getMessage();
    }

    $check('[R13] a live corrective blocks Void & Replace on the screen and at the issuer, and nothing changes',
        [
            'reason'  => VoidAndReplace::propose((int) $sourceD->id, $super)->reason,
            'issuer'  => str_contains($blocked, 'non-voided corrective documents'),
            'source'  => $status((int) $sourceD->id),
        ],
        ['reason' => CorrectionStrategies::REASON_ACTIVE_CORRECTIVES, 'issuer' => true, 'source' => DocumentHelper::STATUS_ISSUED]);

    // ═══════════════════════════════════════════════════════════════════════
    // E — surviving claims shrink the replacement
    // ═══════════════════════════════════════════════════════════════════════
    [$orderE, $lineE] = $makeOrder('e', 4);
    $sourceE = $invoice($orderE, $lineE, 3, $defaultInvoiceSeries);
    $survivorE = $invoice($orderE, $lineE, 1, $defaultInvoiceSeries);
    $setQuantity($lineE, 3);
    $proposalE = VoidAndReplace::propose((int) $sourceE->id, $super);
    $replacementE = VoidAndReplace::execute((int) $sourceE->id, 'void replace suite: surviving claim', $proposalE->fingerprint, $super);
    $state['documents'][] = FixtureIds::id('alfa_documents', (int) $replacementE->id);

    $check('[R14] ★ with another invoice still claiming one unit, the replacement covers the current three MINUS that one — two units, not three, not the original\'s three',
        [
            'surviving'   => array_map(static fn ($c): int => $c->id, $proposalE->surviving),
            'replacement' => $minor($replacementE->total_tax_incl),
            'survivor'    => $status((int) $survivorE->id),
            'order_net'   => $minor($replacementE->total_tax_incl) + $minor($survivorE->total_tax_incl),
        ],
        [
            'surviving'   => [(int) $survivorE->id],
            'replacement' => 2480,
            'survivor'    => DocumentHelper::STATUS_ISSUED,
            'order_net'   => 3720,
        ]);

    // ═══════════════════════════════════════════════════════════════════════
    // F — a WALLET-settled credit note is replaced through the wallet ledger
    // ═══════════════════════════════════════════════════════════════════════
    $customer = (object) [
        'name' => 'Void Replace Customer ' . $run, 'username' => 'voidreplace.customer.' . $run,
        'email' => 'voidreplace.customer.' . $run . '@example.test', 'password' => '', 'block' => 0,
        'sendEmail' => 0, 'registerDate' => gmdate('Y-m-d H:i:s'), 'params' => '{}',
    ];
    $db->insertObject('#__users', $customer, 'id');
    $state['users'][] = FixtureIds::id('users', (int) $customer->id);

    [$orderF, $lineF] = $makeOrder('f', 4, (int) $customer->id);
    PaymentLedger::create([
        'id_order' => $orderF, 'payment_type' => PaymentLedger::TYPE_PAYMENT,
        'transaction_status' => PaymentLedger::STATUS_COMPLETED, 'amount' => 49.60,
        'id_payment_method' => 0, 'payment_method' => 'Void replace suite',
    ]);
    $invoiceF = $invoice($orderF, $lineF, 4, $defaultInvoiceSeries);
    $setQuantity($lineF, 3);
    $noteF = DocumentIssuer::issue([
        'doc_type' => $creditAlias, 'id_order' => $orderF, 'id_series' => $creditSeries, 'id_corrects' => (int) $invoiceF->id, 'language' => $language,
        'lines' => OrderItemLines::buildCreditLines(correctsId: (int) $invoiceF->id,
            picks: [$lineF => ['selected' => 1, 'quantity' => 1]]),
    ] + DocumentIssuer::frozenBuyer($invoiceF), true, false);
    $state['documents'][] = FixtureIds::id('alfa_documents', (int) $noteF->id);
    CustomerCreditLedger::applyCreditNote(document: $noteF, userId: (int) $customer->id);

    $walletCredited = CustomerCreditLedger::balance((int) $customer->id);
    $ledgerNet = CustomerCreditLedger::creditNoteNet((int) $noteF->id);

    $setQuantity($lineF, 2);
    $proposalF = VoidAndReplace::propose((int) $noteF->id, $super);
    $replacementF = VoidAndReplace::execute((int) $noteF->id, 'void replace suite: wallet-settled note', $proposalF->fingerprint, $super);
    $state['documents'][] = FixtureIds::id('alfa_documents', (int) $replacementF->id);

    $check('[R15] ★ the wallet-settled note\'s credit is taken back through the WALLET LEDGER, exactly its ledger net, and the note\'s own entries net to zero',
        [
            'ledger_net_was' => $minor($ledgerNet),
            'wallet_before'  => $minor($walletCredited),
            'wallet_after'   => $minor(CustomerCreditLedger::balance((int) $customer->id)),
            'note_net_now'   => $minor(CustomerCreditLedger::creditNoteNet((int) $noteF->id)),
            'note'           => $status((int) $noteF->id),
        ],
        [
            'ledger_net_was' => 1240,
            'wallet_before'  => 1240,
            'wallet_after'   => 0,
            'note_net_now'   => 0,
            'note'           => DocumentHelper::STATUS_VOIDED,
        ]);

    $check('[R16a] ★ the reversal happened ONCE, and the replacement is not silently settled — settling it is a separate, explicit act (§11)',
        [
            'note_entries'        => (int) $oracle->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions` WHERE source_type = 'credit_note' AND source_id = " . (int) $noteF->id
            )->loadResult(),
            'replacement_entries' => (int) $oracle->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions` WHERE source_type = 'credit_note' AND source_id = " . (int) $replacementF->id
            )->loadResult(),
        ],
        ['note_entries' => 2, 'replacement_entries' => 0]);

    $check('[R17b] the credit REPLACEMENT corrects the same INVOICE (its credit axis) and names the replaced NOTE in id_replaces — the two are never confused',
        [
            'id_corrects' => (int) $replacementF->id_corrects,
            'id_replaces' => (int) $replacementF->id_replaces,
            'credit'      => $minor($replacementF->total_tax_incl),
        ],
        ['id_corrects' => (int) $invoiceF->id, 'id_replaces' => (int) $noteF->id, 'credit' => 2480]);

    // ═══════════════════════════════════════════════════════════════════════
    // G — a REFUND-settled note cannot be replaced
    // ═══════════════════════════════════════════════════════════════════════
    [$orderG, $lineG] = $makeOrder('g', 4);
    PaymentLedger::create([
        'id_order' => $orderG, 'payment_type' => PaymentLedger::TYPE_PAYMENT,
        'transaction_status' => PaymentLedger::STATUS_COMPLETED, 'amount' => 49.60,
        'id_payment_method' => 0, 'payment_method' => 'Void replace suite',
    ]);
    $invoiceG = $invoice($orderG, $lineG, 4, $defaultInvoiceSeries);
    $noteG = DocumentIssuer::issue([
        'doc_type' => $creditAlias, 'id_order' => $orderG, 'id_series' => $creditSeries, 'id_corrects' => (int) $invoiceG->id, 'language' => $language,
        'lines' => OrderItemLines::buildCreditLines(correctsId: (int) $invoiceG->id,
            picks: [$lineG => ['selected' => 1, 'quantity' => 1]]),
    ] + DocumentIssuer::frozenBuyer($invoiceG), true, false);
    $state['documents'][] = FixtureIds::id('alfa_documents', (int) $noteG->id);
    PaymentLedger::create([
        'id_order' => $orderG, 'payment_type' => PaymentLedger::TYPE_REFUND,
        'transaction_status' => PaymentLedger::STATUS_COMPLETED, 'amount' => 12.40,
        'id_document' => (int) $noteG->id, 'id_payment_method' => 0, 'payment_method' => 'Void replace suite refund',
    ]);
    $refundsBefore = $fingerprintOfRows("SELECT * FROM `{$p}alfa_order_payments` WHERE id_order = {$orderG} ORDER BY id");
    $refundForced = '';

    try {
        DocumentIssuer::replace((int) $noteG->id, 'void replace suite: refunded',
            static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $noteG->id)),
            str_repeat('0', 64), $superId);
    } catch (\Throwable $e) {
        $refundForced = $e->getMessage();
    }

    $check('[R16b] a note settled by a REFUND is refused — on the screen and at the issuer — rather than inventing compensating money, and nothing moves',
        [
            'reason'   => VoidAndReplace::propose((int) $noteG->id, $super)->reason,
            'issuer'   => str_contains($refundForced, 'settled by a refund'),
            'note'     => $status((int) $noteG->id),
            'payments' => $fingerprintOfRows("SELECT * FROM `{$p}alfa_order_payments` WHERE id_order = {$orderG} ORDER BY id"),
        ],
        ['reason' => VoidAndReplace::REASON_REFUND_SETTLED, 'issuer' => true, 'note' => DocumentHelper::STATUS_ISSUED, 'payments' => $refundsBefore]);

    // ═══════════════════════════════════════════════════════════════════════
    // H — provenance cannot be forged; I — a stale preview is refused
    // ═══════════════════════════════════════════════════════════════════════
    DocumentIssuer::void(documentId: (int) $sourceC->id, reason: 'void replace suite: an ordinary manual void');
    $forged = '';

    try {
        DocumentIssuer::issue([
            'doc_type' => $invoiceAlias, 'id_order' => $orderC, 'id_series' => $defaultInvoiceSeries,
            'id_replaces' => (int) $sourceC->id, 'language' => $language,
            'lines' => OrderItemLines::buildSalesLines(orderId: $orderC, docType: $invoiceAlias,
                picks: [$lineC => ['selected' => 1, 'quantity' => 2]], language: $language),
        ], true, false);
    } catch (\Throwable $e) {
        $forged = $e->getMessage();
    }

    $check('[R19] a manual void followed by an ordinary issue CANNOT claim to be a replacement (§19 N5): id_replaces is refused outside the workflow',
        [
            'refused' => str_contains($forged, 'written only by the explicit Void & Replace workflow'),
            'none'    => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_replaces = " . (int) $sourceC->id)->loadResult(),
        ],
        ['refused' => true, 'none' => 0]);

    [$orderI, $lineI] = $makeOrder('i', 4);
    $sourceI = $invoice($orderI, $lineI, 4, $defaultInvoiceSeries);
    $staleProposal = VoidAndReplace::propose((int) $sourceI->id, $super);
    $setQuantity($lineI, 2);
    $stale = '';

    try {
        VoidAndReplace::execute((int) $sourceI->id, 'void replace suite: stale', $staleProposal->fingerprint, $super);
    } catch (\Throwable $e) {
        $stale = $e->getMessage();
    }

    $check('[R20] a preview confirmed BEFORE the order changed is refused at commit — never silently re-computed — and the source stays active',
        ['refused' => str_contains($stale, 'no longer matches the preview'), 'source' => $status((int) $sourceI->id)],
        ['refused' => true, 'source' => DocumentHelper::STATUS_ISSUED]);

    // ═══════════════════════════════════════════════════════════════════════
    // J — the permission boundary, with REAL actors
    // ═══════════════════════════════════════════════════════════════════════
    $asset = $db->setQuery("SELECT id, rules FROM `{$p}assets` WHERE name = 'com_alfa'")->loadAssoc();
    $state['asset'] = (int) $asset['id'];
    $state['rulesBefore'] = (string) ($asset['rules'] ?? '{}');

    $makeGroup = static function (string $role) use ($db, $p, $run, &$state): int {
        $edge = (int) $db->setQuery("SELECT COALESCE(MAX(rgt), 0) FROM `{$p}usergroups`")->loadResult();
        $row = (object) ['parent_id' => 1, 'lft' => $edge + 1, 'rgt' => $edge + 2, 'title' => 'Alfa void replace ' . $role . ' ' . $run];
        $db->insertObject('#__usergroups', $row, 'id');
        $state['groups'][] = FixtureIds::id('usergroups', (int) $row->id);

        return (int) $row->id;
    };
    $makeActor = static function (string $role, int $groupId) use ($db, $p, $run, &$state): int {
        $row = (object) [
            'name' => 'Alfa Void Replace ' . ucfirst($role), 'username' => 'alfa.voidreplace.' . $role . '.' . $run,
            'email' => 'voidreplace.' . $role . '.' . $run . '@example.test', 'password' => '', 'block' => 0,
            'sendEmail' => 0, 'registerDate' => gmdate('Y-m-d H:i:s'), 'params' => '{}', 'authProvider' => '',
        ];
        $db->insertObject('#__users', $row, 'id');
        $state['users'][] = FixtureIds::id('users', (int) $row->id);
        $db->setQuery("INSERT INTO `{$p}user_usergroup_map` (user_id, group_id) VALUES (" . (int) $row->id . ", {$groupId})")->execute();

        return (int) $row->id;
    };

    $issuerGroup = $makeGroup('issuer');
    $replacerGroup = $makeGroup('replacer');
    $issuerActor = $makeActor('issuer', $issuerGroup);
    $replacerActor = $makeActor('replacer', $replacerGroup);

    $rules = json_decode($state['rulesBefore'], true) ?: [];

    // The issuer holds EVERYTHING short of the replace capability: the pair
    // that authorises issuing, AND the right to void. The replacer holds the
    // replace capability and NOTHING else.
    foreach ([
        'alfa.orders.edit'          => [$issuerGroup],
        'alfa.documents.create'     => [$issuerGroup],
        'alfa.documents.edit.state' => [$issuerGroup],
        'alfa.documents.replace'    => [$replacerGroup],
    ] as $action => $groups) {
        foreach ($groups as $groupId) {
            $rules[$action][(string) $groupId] = 1;
        }
    }

    ProcessSeam::update('assets', ['rules' => json_encode($rules, JSON_FORCE_OBJECT)], ['id' => (int) $state['asset']]);
    Access::clearStatics();
    $check('[SH1] the grants and the run\'s status are in force in this process only: no shop row changed', ProcessSeam::untouched(), []);

    $actAs = static function (int $userId) use ($app, $container): User {
        Access::clearStatics();
        $user = $container->get(UserFactoryInterface::class)->loadUserById($userId);
        $app->loadIdentity($user);

        return $user;
    };

    [$orderJ, $lineJ] = $makeOrder('j', 2);
    $app->loadIdentity($super);
    $sourceJ = $invoice($orderJ, $lineJ, 2, $defaultInvoiceSeries);
    $fingerprintJ = VoidAndReplace::propose((int) $sourceJ->id, $super)->fingerprint;

    $issuerUser = $actAs($issuerActor);
    $issuerRefusal = '';

    try {
        VoidAndReplace::execute((int) $sourceJ->id, 'void replace suite: issuer', $fingerprintJ, $issuerUser);
    } catch (\Throwable $e) {
        $issuerRefusal = $e->getMessage();
    }

    $directRefusal = '';

    try {
        // And straight at the issuer, which is public and must not be a way round it.
        DocumentIssuer::replace((int) $sourceJ->id, 'void replace suite: issuer, direct',
            static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $sourceJ->id)),
            $fingerprintJ, $issuerActor);
    } catch (\Throwable $e) {
        $directRefusal = $e->getMessage();
    }

    $check('[R10] ★ an actor holding the issuing pair AND the right to void is refused Void & Replace — by the service and by the issuer — and nothing changes',
        [
            'can_issue'  => [
                $can('orders', 'edit', $issuerUser),
                $can('documents', 'create', $issuerUser),
                $can('documents', 'edit.state', $issuerUser),
            ],
            'service'    => str_contains($issuerRefusal, 'Void & Replace Sales Documents permission'),
            'issuer'     => str_contains($directRefusal, 'Void & Replace Sales Documents permission'),
            'source'     => $status((int) $sourceJ->id),
        ],
        ['can_issue' => [true, true, true], 'service' => true, 'issuer' => true, 'source' => DocumentHelper::STATUS_ISSUED]);

    // [CA-r1] (j) the permission refusal, as staff read it: asked of the issuer
    // itself, since the screen and the service refuse such an actor first.
    $writtenBeforeJ = $writtenR1($orderJ, (int) $sourceJ->id);
    $deniedJ = $replaceRefusal(static fn () => DocumentIssuer::replace(
        (int) $sourceJ->id, 'void replace suite: [CA-r1] (j)',
        static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $sourceJ->id)),
        $fingerprintJ, $issuerActor,
    ));

    $check('[CA-r1] (j) ★ an actor without the Void & Replace permission is refused by the issuer in the plain sentence naming the permission, and nothing is written',
        ['refusal' => $deniedJ, 'written' => $writtenR1($orderJ, (int) $sourceJ->id)],
        ['refusal' => $plainR1('COM_ALFA_REPLACEMENT_REFUSED_PERMISSION'), 'written' => $writtenBeforeJ]);

    $replacerUser = $actAs($replacerActor);
    $replacementJ = null;
    $replacerThrew = '';

    try {
        $replacementJ = VoidAndReplace::execute(
            (int) $sourceJ->id, 'void replace suite: replacer',
            VoidAndReplace::propose((int) $sourceJ->id, $replacerUser)->fingerprint, $replacerUser,
        );
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $replacementJ->id);
    } catch (\Throwable $e) {
        $replacerThrew = $e->getMessage();
    }

    $check('[R11] ★ an actor holding ONLY documents.replace — neither issuing nor voiding — carries it out',
        [
            'can'         => [
                $can('orders', 'edit', $replacerUser),
                $can('documents', 'create', $replacerUser),
                $can('documents', 'edit.state', $replacerUser),
                $can('documents', 'replace', $replacerUser),
            ],
            'threw'       => $replacerThrew,
            'id_replaces' => (int) ($replacementJ->id_replaces ?? 0),
            'source'      => $status((int) $sourceJ->id),
        ],
        ['can' => [false, false, false, true], 'threw' => '', 'id_replaces' => (int) $sourceJ->id, 'source' => DocumentHelper::STATUS_VOIDED]);

    $app->loadIdentity($super);

    /**
     * Run one call, returning [its result, ''] or [null, what it threw]. Each
     * arm below then fails on its own words instead of ending the suite.
     *
     * @return array{0: mixed, 1: string}
     */
    $attempt = static function (callable $work): array {
        try {
            return [$work(), ''];
        } catch (\Throwable $e) {
            return [null, $e::class . ': ' . $e->getMessage()];
        }
    };

    $documentsOf = static fn (int $orderId): int => (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = {$orderId}"
    )->loadResult();

    $successorsOf = static fn (int $documentId): int => (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_replaces = {$documentId} AND id <> {$documentId}"
    )->loadResult();

    // ═══════════════════════════════════════════════════════════════════════
    // K — the replacement's buyer (owner ruling 2026-09-24): defaulted from the
    // frozen SOURCE, editable before issue, previewed, and persisted exactly
    // ═══════════════════════════════════════════════════════════════════════
    // Every order from here on belongs to a follow-up arm ([R41] counts them).
    // 2026-09-24: these arms moved from the real invoice series to the fixture
    // sales type; their "no counter moved" checks now read the fixture series,
    // the one their replacements would draw from.
    $followUpFrom = \count($state['orders']);

    $buyerColumns = ['buyer_name', 'buyer_vat_number', 'buyer_tax_office', 'buyer_activity', 'buyer_country', 'buyer_email', 'buyer_address'];

    /** The seven buyer columns of a committed row, in column order. */
    $buyerOf = static fn (int $documentId): array => (array) $oracle->setQuery(
        'SELECT ' . implode(', ', $buyerColumns) . " FROM `{$p}alfa_documents` WHERE id = {$documentId}"
    )->loadAssoc();

    /** A sales document of any type, carrying EXACTLY the given buyer keys. */
    $issueWithBuyer = static function (int $orderId, int $lineId, float $qty, string $docType, int $seriesId, array $buyer) use ($language, &$state): object {
        $document = DocumentIssuer::issue([
            'doc_type' => $docType, 'id_order' => $orderId, 'id_series' => $seriesId, 'language' => $language,
            'lines' => OrderItemLines::buildSalesLines(
                orderId: $orderId, docType: $docType,
                picks: [$lineId => ['selected' => 1, 'quantity' => $qty]], language: $language,
            ),
        ] + $buyer, true, false);
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $document->id);

        return $document;
    };

    /** Which columns of a row moved outside the canonical void set. */
    $outsideVoid = static function (array $before, int $documentId) use ($oracle, $p, $canonical): array {
        $after = (array) $oracle->setQuery("SELECT * FROM `{$p}alfa_documents` WHERE id = {$documentId}")->loadAssoc();

        return array_values(array_diff(
            array_keys(array_filter($after, static fn ($v, $k) => ($before[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH)),
            $canonical,
        ));
    };

    $fullBuyer = [
        'buyer_name'       => 'Frozen Buyer Ltd ' . $run,
        'buyer_vat_number' => 'EL111222333',
        'buyer_tax_office' => 'Frozen Tax Office',
        'buyer_activity'   => 'Frozen Activity',
        'buyer_country'    => 'GR',
        'buyer_email'      => 'frozen.' . $run . '@example.test',
        'buyer_address'    => ['text' => 'Frozen Street 1, Athens'],
    ];

    // What $invoice() gives the baseline arms, for the follow-up arms on the fixture type.
    $invoiceBuyer = ['buyer_name' => 'Replace Buyer Ltd', 'buyer_vat_number' => 'EL123456789'];

    // ── [R22] no edit: the source's whole block, an empty VAT included ──────
    [$orderK1, $lineK1] = $makeOrder('k1', 2);
    $sourceK1 = $issueWithBuyer($orderK1, $lineK1, 2, $salesAlias, $salesSeries, $fullBuyer);
    [$orderK2, $lineK2] = $makeOrder('k2', 2);
    $sourceK2 = $issueWithBuyer($orderK2, $lineK2, 2, $salesAlias, $salesSeries, ['buyer_name' => 'Sparse Buyer ' . $run]);

    $sourceK1Buyer = $buyerOf((int) $sourceK1->id);
    $sourceK2Buyer = $buyerOf((int) $sourceK2->id);
    $proposalK1 = VoidAndReplace::propose((int) $sourceK1->id, $super);
    $proposalK2 = VoidAndReplace::propose((int) $sourceK2->id, $super);
    [$replacementK1, $errK1] = $attempt(static fn () => VoidAndReplace::execute((int) $sourceK1->id, 'void replace suite: buyer carried', $proposalK1->fingerprint, $super));
    [$replacementK2, $errK2] = $attempt(static fn () => VoidAndReplace::execute((int) $sourceK2->id, 'void replace suite: sparse buyer carried', $proposalK2->fingerprint, $super));

    foreach ([$replacementK1, $replacementK2] as $made) {
        if ($made) {
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $made->id);
        }
    }

    $check('[R22] ★ with no edit the preview shows the SOURCE\'s frozen buyer and the replacement lands with all seven buyer columns equal to it — a full block, and a sparse one whose empty VAT stays empty',
        [
            'non_vacuous'    => [
                $sourceK1Buyer['buyer_country'] ?? null,
                $sourceK2Buyer['buyer_vat_number'] ?? null,
                \array_key_exists('buyer_address', $sourceK2Buyer) ? $sourceK2Buyer['buyer_address'] : 'no column',
            ],
            'preview_full'   => $proposalK1->preview->buyer ?? 'absent',
            'landed_full'    => $replacementK1 ? $buyerOf((int) $replacementK1->id) : $errK1,
            'preview_sparse' => $proposalK2->preview->buyer ?? 'absent',
            'landed_sparse'  => $replacementK2 ? $buyerOf((int) $replacementK2->id) : $errK2,
        ],
        [
            'non_vacuous'    => ['GR', '', null],
            'preview_full'   => $sourceK1Buyer,
            'landed_full'    => $sourceK1Buyer,
            'preview_sparse' => $sourceK2Buyer,
            'landed_sparse'  => $sourceK2Buyer,
        ]);

    // ── [R23] an edited name and VAT: previewed, fingerprinted, persisted ──
    $edit = ['buyer_name' => 'Edited Buyer SA ' . $run, 'buyer_vat_number' => 'EL987654321'];
    [$orderK3, $lineK3] = $makeOrder('k3', 2);
    $sourceK3 = $issueWithBuyer($orderK3, $lineK3, 2, $salesAlias, $salesSeries, $fullBuyer);
    $sourceK3Row = (array) $oracle->setQuery("SELECT * FROM `{$p}alfa_documents` WHERE id = " . (int) $sourceK3->id)->loadAssoc();
    $sourceK3Items = $fingerprintOfRows("SELECT * FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $sourceK3->id . ' ORDER BY id');
    $expectedK3 = array_merge($buyerOf((int) $sourceK3->id), $edit);
    $plainK3 = VoidAndReplace::propose((int) $sourceK3->id, $super);
    $editedK3 = VoidAndReplace::propose((int) $sourceK3->id, $super, $edit);
    [$replacementK3, $errK3] = $attempt(static fn () => VoidAndReplace::execute((int) $sourceK3->id, 'void replace suite: buyer edited', $editedK3->fingerprint, $super, $edit));

    if ($replacementK3) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $replacementK3->id);
    }

    $check('[R23] ★ an edited name and VAT show in the preview, change the fingerprint, and land EXACTLY on the replacement with the rest of the source\'s block carried; the source row moved only in the canonical void columns',
        [
            'preview'        => $editedK3->preview->buyer ?? 'absent',
            'fingerprint'    => $editedK3->fingerprint !== '' && $editedK3->fingerprint !== $plainK3->fingerprint,
            'landed'         => $replacementK3 ? $buyerOf((int) $replacementK3->id) : $errK3,
            'source_buyer'   => $buyerOf((int) $sourceK3->id),
            'source_outside' => $outsideVoid($sourceK3Row, (int) $sourceK3->id),
            'source_items'   => $fingerprintOfRows("SELECT * FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $sourceK3->id . ' ORDER BY id'),
        ],
        [
            'preview'        => $expectedK3,
            'fingerprint'    => true,
            'landed'         => $expectedK3,
            'source_buyer'   => array_intersect_key($sourceK3Row, array_flip($buyerColumns)),
            'source_outside' => [],
            'source_items'   => $sourceK3Items,
        ]);

    // ── [R23b] replacing an EDITED replacement defaults to ITS buyer ────────
    // The seam of the buyer ruling and the chain: the default is the IMMEDIATE
    // source's frozen block, so R1's edit carries to R2 and the original's
    // buyer never comes back (round 2, 2026-09-24).
    [$orderK3b, $lineK3b] = $makeOrder('k3b', 2);
    $sourceK3b = $issueWithBuyer($orderK3b, $lineK3b, 2, $salesAlias, $salesSeries, $fullBuyer);
    $expectedR1 = array_merge($buyerOf((int) $sourceK3b->id), $edit);
    $editedK3b = VoidAndReplace::propose((int) $sourceK3b->id, $super, $edit);
    [$r1K3b, $errR1K3b] = $attempt(static fn () => VoidAndReplace::execute((int) $sourceK3b->id, 'void replace suite: R1 edited', $editedK3b->fingerprint, $super, $edit));
    $r2Proposal = $r1K3b ? VoidAndReplace::propose((int) $r1K3b->id, $super) : null;
    [$r2K3b, $errR2K3b] = $r1K3b && $r2Proposal
        ? $attempt(static fn () => VoidAndReplace::execute((int) $r1K3b->id, 'void replace suite: R2 with no edit', $r2Proposal->fingerprint, $super))
        : [null, $errR1K3b];

    foreach ([$r1K3b, $r2K3b] as $made) {
        if ($made) {
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $made->id);
        }
    }

    $check('[R23b] ★ replacing an EDITED replacement with no edit defaults to the IMMEDIATE source\'s buyer: R2 previews and lands R1\'s edited block, never the original\'s',
        [
            'r1'         => $r1K3b ? $buyerOf((int) $r1K3b->id) : $errR1K3b,
            'r2_preview' => $r2Proposal->preview->buyer ?? 'absent',
            'r2_landed'  => $r2K3b ? $buyerOf((int) $r2K3b->id) : $errR2K3b,
            'original'   => $r2K3b ? $buyerOf((int) $r2K3b->id)['buyer_name'] === $fullBuyer['buyer_name'] : 'no R2',
        ],
        [
            'r1'         => $expectedR1,
            'r2_preview' => $expectedR1,
            'r2_landed'  => $expectedR1,
            'original'   => false,
        ]);

    // ── [R24] a buyer other than the previewed one is refused ──────────────
    [$orderK4, $lineK4] = $makeOrder('k4', 2);
    $sourceK4 = $issueWithBuyer($orderK4, $lineK4, 2, $salesAlias, $salesSeries, $fullBuyer);
    $editedK4 = VoidAndReplace::propose((int) $sourceK4->id, $super, $edit);
    $countersK4 = [$seriesNext($salesSeries)];
    $documentsK4 = $documentsOf($orderK4);
    [$madeK4a, $differentK4] = $attempt(static fn () => VoidAndReplace::execute(
        (int) $sourceK4->id, 'void replace suite: never previewed', $editedK4->fingerprint, $super, ['buyer_name' => 'Never Previewed ' . $run] + $edit,
    ));
    [$madeK4b, $droppedK4] = $attempt(static fn () => VoidAndReplace::execute(
        (int) $sourceK4->id, 'void replace suite: edit dropped', $editedK4->fingerprint, $super,
    ));

    foreach ([$madeK4a, $madeK4b] as $made) {
        if ($made) {
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $made->id);
        }
    }

    $check('[R24] ★ confirming a buyer other than the one previewed — a different edit, or the edit dropped — is refused by the fingerprint, and nothing is voided or issued',
        [
            'different'  => str_contains($differentK4, 'no longer matches the preview'),
            'dropped'    => str_contains($droppedK4, 'no longer matches the preview'),
            'source'     => $status((int) $sourceK4->id),
            'successors' => $successorsOf((int) $sourceK4->id),
            'documents'  => $documentsOf($orderK4),
            'counters'   => [$seriesNext($salesSeries)],
        ],
        [
            'different'  => true,
            'dropped'    => true,
            'source'     => DocumentHelper::STATUS_ISSUED,
            'successors' => 0,
            'documents'  => $documentsK4,
            'counters'   => $countersK4,
        ]);

    // ── [R25] a type that requires a tax id: clearing the VAT is refused ───
    $taxMessage = 'requires buyer_name and, per configuration, buyer_vat_number (tax ID)';
    [$orderK5, $lineK5] = $makeOrder('k5', 2);
    $sourceK5 = $issueWithBuyer($orderK5, $lineK5, 2, $taxAlias, $taxSeries,
        ['buyer_name' => 'Tax Buyer ' . $run, 'buyer_vat_number' => 'EL555666777']);
    $keepsVat = VoidAndReplace::propose((int) $sourceK5->id, $super);
    $clearedVat = VoidAndReplace::propose((int) $sourceK5->id, $super, ['buyer_vat_number' => '']);
    $taxNext = $seriesNext($taxSeries);
    [$madeK5, $clearedRefusal] = $attempt(static fn () => VoidAndReplace::execute(
        (int) $sourceK5->id, 'void replace suite: VAT cleared', $keepsVat->fingerprint, $super, ['buyer_vat_number' => ''],
    ));

    if ($madeK5) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $madeK5->id);
    }

    $check('[R25] ★ on a type that REQUIRES a tax id, clearing the VAT makes the preview invalid in the issuer\'s own words and execute is refused the same way — nothing changes',
        [
            'non_vacuous' => [DocumentHelper::requiresBuyerVat($taxAlias), (int) DocumentHelper::defaultSeriesId($taxAlias) === $taxSeries, $keepsVat->available],
            'preview'     => [$clearedVat->available, $clearedVat->reason, str_contains((string) $clearedVat->detail, $taxMessage)],
            'execute'     => str_contains($clearedRefusal, $taxMessage),
            'source'      => $status((int) $sourceK5->id),
            'successors'  => $successorsOf((int) $sourceK5->id),
            'counter'     => $seriesNext($taxSeries),
        ],
        [
            'non_vacuous' => [true, true, true],
            'preview'     => [false, VoidAndReplace::REASON_ISSUER_REFUSED, true],
            'execute'     => true,
            'source'      => DocumentHelper::STATUS_ISSUED,
            'successors'  => 0,
            'counter'     => $taxNext,
        ]);

    // ── [R26] the column widths are validation, and preview and issue agree ─
    [$orderK6, $lineK6] = $makeOrder('k6', 1);
    $draftK6 = [
        'doc_type' => $salesAlias, 'id_order' => $orderK6, 'id_series' => $salesSeries, 'language' => $language,
        'lines' => OrderItemLines::buildSalesLines(orderId: $orderK6, docType: $salesAlias,
            picks: [$lineK6 => ['selected' => 1, 'quantity' => 1]], language: $language),
    ];
    $widthAnswers = [];

    // A two-byte letter: the width is CHARACTERS, as the utf8mb4 column counts.
    foreach (['buyer_name' => 255, 'buyer_vat_number' => 20, 'buyer_tax_office' => 100, 'buyer_activity' => 255, 'buyer_email' => 255] as $key => $width) {
        $widthAnswers[$key] = [
            DocumentIssuer::preview($draftK6 + [$key => str_repeat('α', $width)])->valid,
            DocumentIssuer::preview($draftK6 + [$key => str_repeat('α', $width + 1)])->valid,
        ];
    }

    $widthAnswers['buyer_country'] = array_map(
        static fn (string $country): bool => DocumentIssuer::preview($draftK6 + ['buyer_country' => $country])->valid,
        ['', 'GR', 'G', 'GRC'],
    );

    $longVat = str_repeat('9', 21);
    $nextK6 = $seriesNext($salesSeries);
    [$madeK6, $issuedLong] = $attempt(static fn () => DocumentIssuer::issue($draftK6 + ['buyer_vat_number' => $longVat], true, false));
    $afterLong = [$documentsOf($orderK6), $seriesNext($salesSeries)];

    if ($madeK6) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $madeK6->id);
    }

    [$orderK6b, $lineK6b] = $makeOrder('k6b', 1);
    $sourceK6b = $issueWithBuyer($orderK6b, $lineK6b, 1, $salesAlias, $salesSeries, $fullBuyer);
    $tooLongVr = VoidAndReplace::propose((int) $sourceK6b->id, $super, ['buyer_vat_number' => $longVat]);

    $check('[R26] ★ every buyer width is the issuer\'s validation: at the column width a draft previews, one character over it is refused in the PREVIEW, and issue() refuses it in the same words instead of a raw SQL error',
        [
            'widths'      => $widthAnswers,
            'issue'       => [str_contains($issuedLong, 'buyer_vat_number'), str_contains($issuedLong, 'Data too long')],
            'issued'      => $afterLong,
            'replacement' => [$tooLongVr->available, $tooLongVr->reason, str_contains((string) $tooLongVr->detail, 'buyer_vat_number')],
        ],
        [
            'widths'      => [
                'buyer_name' => [true, false], 'buyer_vat_number' => [true, false], 'buyer_tax_office' => [true, false],
                'buyer_activity' => [true, false], 'buyer_email' => [true, false], 'buyer_country' => [true, true, false, false],
            ],
            'issue'       => [true, false],
            'issued'      => [0, $nextK6],
            'replacement' => [false, VoidAndReplace::REASON_ISSUER_REFUSED, true],
        ]);

    // ── [R27] a subscriber rewriting the buyer DURING the act is refused ────
    [$orderK7, $lineK7] = $makeOrder('k7', 2);
    $sourceK7 = $issueWithBuyer($orderK7, $lineK7, 2, $salesAlias, $salesSeries, $fullBuyer);
    $proposalK7 = VoidAndReplace::propose((int) $sourceK7->id, $super);
    $countersK7 = [$seriesNext($salesSeries)];
    $documentsK7 = $documentsOf($orderK7);
    $activityK7 = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderK7}")->loadResult();

    // onDocumentBeforeIssue runs AFTER the fingerprint check, inside issue().
    $amend = static function ($event): void {
        $draft = $event->getDraft();

        if ((int) ($draft['id_replaces'] ?? 0) > 0) {
            $draft['buyer_name'] = 'Amended By A Listener';
            $event->updateDraft($draft);
        }
    };
    $app->getDispatcher()->addListener('onDocumentBeforeIssue', $amend);
    $state['listeners'][] = ['onDocumentBeforeIssue', $amend];

    [$madeK7, $amended] = $attempt(static fn () => VoidAndReplace::execute((int) $sourceK7->id, 'void replace suite: buyer amended', $proposalK7->fingerprint, $super));
    $app->getDispatcher()->removeListener('onDocumentBeforeIssue', $amend);

    if ($madeK7) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $madeK7->id);
    }

    $check('[R27] ★ an onDocumentBeforeIssue subscriber that rewrites the buyer DURING the replacement is refused by the post-issue verification, and the whole act rolls back',
        [
            'refused'    => str_contains($amended, 'did not land as previewed') && str_contains($amended, 'buyer'),
            'source'     => $status((int) $sourceK7->id),
            'successors' => $successorsOf((int) $sourceK7->id),
            'documents'  => $documentsOf($orderK7),
            'counters'   => [$seriesNext($salesSeries)],
            'activity'   => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderK7}")->loadResult(),
        ],
        [
            'refused'    => true,
            'source'     => DocumentHelper::STATUS_ISSUED,
            'successors' => 0,
            'documents'  => $documentsK7,
            'counters'   => $countersK7,
            'activity'   => $activityK7,
        ]);

    // ── [R28] the order as it stands NOW never reaches the replacement ─────
    [$orderK8, $lineK8] = $makeOrder('k8', 2);
    $snapshot = ['buyer_name' => 'Snapshot Buyer ' . $run, 'buyer_email' => 'snapshot.' . $run . '@example.test'];
    $sourceK8 = $issueWithBuyer($orderK8, $lineK8, 2, $salesAlias, $salesSeries, $snapshot);
    $db->setQuery(
        "UPDATE `{$p}alfa_orders` SET customer_name = " . $db->quote('Current Customer ' . $run)
        . ', customer_email = ' . $db->quote('current.' . $run . '@example.test') . " WHERE id = {$orderK8}"
    )->execute();
    $db->setQuery(
        "UPDATE `{$p}alfa_user_info` SET name = " . $db->quote('Current Customer ' . $run)
        . ', email = ' . $db->quote('current.' . $run . '@example.test')
        . " WHERE id = (SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id = {$orderK8})"
    )->execute();
    $proposalK8 = VoidAndReplace::propose((int) $sourceK8->id, $super);
    [$replacementK8, $errK8] = $attempt(static fn () => VoidAndReplace::execute((int) $sourceK8->id, 'void replace suite: order moved on', $proposalK8->fingerprint, $super));

    if ($replacementK8) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $replacementK8->id);
    }

    $landedK8 = $replacementK8 ? $buyerOf((int) $replacementK8->id) : [];

    $check('[R28] ★ the order and its customer as they stand NOW never reach the replacement: the preview and the landed row carry the source\'s frozen buyer',
        [
            'order_moved' => (string) $oracle->setQuery("SELECT customer_name FROM `{$p}alfa_orders` WHERE id = {$orderK8}")->loadResult(),
            'preview'     => [$proposalK8->preview->buyer['buyer_name'] ?? 'absent', $proposalK8->preview->buyer['buyer_email'] ?? 'absent'],
            'landed'      => $replacementK8 ? [$landedK8['buyer_name'], $landedK8['buyer_email']] : $errK8,
        ],
        [
            'order_moved' => 'Current Customer ' . $run,
            'preview'     => [$snapshot['buyer_name'], $snapshot['buyer_email']],
            'landed'      => [$snapshot['buyer_name'], $snapshot['buyer_email']],
        ]);

    // ── [R29] the modal round trip: the real controller and the real view ──
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $input = $app->getInput();

    // A web session carries the user-state registry from its first request;
    // the CLI session is started bare, so it is given one the same way
    // WebApplication::afterSessionStart() does. Nudged past its first request
    // so a missing token is refused rather than waved through.
    $session = $app->getSession();

    if ($session->get('registry') === null) {
        $session->set('registry', new \Joomla\Registry\Registry());
    }

    $session->set('session.counter', 2);
    // 2026-10-08 (TEST-CLEANUP): printed as it is recorded, so a killed run's session row is found by id.
    $state['session'] = FixtureIds::id('session', (string) $session->getId());

    // Rendering needs a template, and a suite runs from the SITE docroot:
    // JPATH_THEMES is the site templates folder, so the admin's atum is out of
    // reach and getTemplate() throws. An installed template is pinned instead
    // (decimal-rule-values-suite does the same); none overrides com_alfa's
    // order layouts, so the component's own tmpl is what renders.
    $installed = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

    if ($installed !== []) {
        (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
            ->setValue($app, (object) ['template' => basename($installed[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
        $app->set('themeInherits', '');
    }

    // The component's asset registry, as its dispatcher loads it on a real request.
    $app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');

    /**
     * POST one order.* task as the modal's form does, through the real controller.
     *
     * @return array{thrown: string, redirect: string, errors: string[], success: string[]}
     */
    $post = static function (string $task, array $fields) use ($app, $input, $factory): array {
        $token = Session::getFormToken();
        $input->post->set($token, '1');

        foreach ($fields as $key => $value) {
            $input->set($key, $value);
            $input->post->set($key, $value);
        }

        $app->getMessageQueue(true);
        $thrown = '';
        $redirect = '';

        try {
            if (!Session::checkToken()) {
                throw new \RuntimeException('the form token was not accepted');
            }

            $controller = $factory->createController('Order', 'Administrator', [], $app, $input);
            $controller->{$task}();
            $redirect = (string) (new \ReflectionProperty($controller, 'redirect'))->getValue($controller);
        } catch (\Throwable $e) {
            $thrown = $e::class . ': ' . $e->getMessage();
        } finally {
            $input->post->set($token, null);

            foreach (array_keys($fields) as $key) {
                $input->set($key, null);
                $input->post->set($key, null);
            }
        }

        $errors = [];
        $success = [];

        foreach ($app->getMessageQueue(true) as $message) {
            if (($message['type'] ?? '') === 'error' || ($message['type'] ?? '') === 'warning') {
                $errors[] = (string) $message['message'];
            } elseif (($message['type'] ?? '') === 'success') {
                $success[] = (string) $message['message'];
            }
        }

        return ['thrown' => $thrown, 'redirect' => $redirect, 'errors' => $errors, 'success' => $success];
    };

    /**
     * The replacement modal as the real HtmlView renders it. `kept` is the flag
     * only the controller's own redirects carry; the documents panel opens the
     * modal without it.
     */
    $renderModal = static function (int $orderId, int $sourceId, bool $kept = false) use ($app, $factory): array {
        $app->getInput()->set('id_order', $orderId);
        $app->getInput()->set('id_source', $sourceId);
        $app->getInput()->set('kept', $kept ? 1 : null);
        $app->getMessageQueue(true);

        // A request of its own: a fresh toolbar, or earlier renders' buttons
        // would still be on it (the CLI shares one document).
        $app->getDocument()->setToolbar(
            'toolbar',
            Factory::getContainer()->get(\Joomla\CMS\Toolbar\ToolbarFactoryInterface::class)->createToolbar('toolbar'),
        );

        $view = $factory->createView('Order', 'Administrator', 'Html', ['base_path' => JPATH_COMPONENT_ADMINISTRATOR]);
        $view->setModel($factory->createModel('Order', 'Administrator', ['ignore_request' => true]), true);
        $view->setDocument($app->getDocument());
        $view->setLayout('edit_replacement');

        $thrown = '';
        $code = 0;
        $html = '';
        $level = ob_get_level();
        ob_start();

        try {
            $view->display();
            $html = (string) ob_get_contents();
        } catch (\Throwable $e) {
            $thrown = $e::class . ': ' . $e->getMessage();
            $code = (int) $e->getCode();
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            $app->getInput()->set('id_order', null);
            $app->getInput()->set('id_source', null);
            $app->getInput()->set('kept', null);
        }

        if ($thrown !== '') {
            echo "  DIAG the modal raised: {$thrown}\n";
        }

        return ['html' => $html, 'thrown' => $thrown, 'code' => $code];
    };

    /**
     * The modal as the browser loads it after a controller's redirect: that
     * URL's own query, flag included. 2026-09-24: [R29a/b/d] follow the
     * redirect instead of re-opening the modal bare, since a bare open now
     * starts from the source ([R29e]).
     */
    $followRedirect = static function (array $posted) use ($renderModal): array {
        parse_str((string) parse_url(html_entity_decode($posted['redirect']), PHP_URL_QUERY), $query);

        return $renderModal((int) ($query['id_order'] ?? 0), (int) ($query['id_source'] ?? 0), (int) ($query['kept'] ?? 0) === 1);
    };

    /** The value an <input name="…"> carries on the page, or null when there is none. */
    $fieldValue = static function (string $html, string $name): ?string {
        if (preg_match('/<input\b[^>]*\bname="' . preg_quote($name, '/') . '"[^>]*>/', $html, $tag) !== 1) {
            return null;
        }

        return preg_match('/\bvalue="([^"]*)"/', $tag[0], $value) === 1 ? html_entity_decode($value[1], ENT_QUOTES, 'UTF-8') : '';
    };

    $reasonOnPage = static fn (string $html): ?string => preg_match('/<textarea\b[^>]*\bname="reason"[^>]*>(.*?)<\/textarea>/s', $html, $m) === 1
        ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') : null;

    [$orderK9, $lineK9] = $makeOrder('k9', 2);
    $sourceK9 = $issueWithBuyer($orderK9, $lineK9, 2, $salesAlias, $salesSeries, $fullBuyer);
    $stateKey = 'com_alfa.edit.order.replacement.' . (int) $sourceK9->id;
    $modalFields = ['id_order' => (string) $orderK9, 'id_source' => (string) $sourceK9->id];

    $opened = $renderModal($orderK9, (int) $sourceK9->id);

    $previewPosted = $post('previewReplacement', $modalFields + [
        'buyer_name'       => $edit['buyer_name'],
        'buyer_vat_number' => $edit['buyer_vat_number'],
        'buyer_tax_office' => $fullBuyer['buyer_tax_office'],
        'buyer_activity'   => $fullBuyer['buyer_activity'],
        'buyer_email'      => $fullBuyer['buyer_email'],
        'reason'           => 'void replace suite: previewed reason',
    ]);
    $afterPreview = $followRedirect($previewPosted);
    $editedK9 = VoidAndReplace::propose((int) $sourceK9->id, $super, array_merge(
        array_intersect_key($fullBuyer, array_flip(['buyer_tax_office', 'buyer_activity', 'buyer_email'])), $edit,
    ));

    $check('[R29a] ★ order.previewReplacement stores the posted buyer and reason in the user state and returns to the modal, writing nothing; the modal then shows those values PREVIEWED under the fingerprint of that very preview',
        [
            'opened'      => [$fieldValue($opened['html'], 'buyer_name'), $fieldValue($opened['html'], 'buyer_vat_number')],
            'posted'      => [$previewPosted['thrown'], str_contains($previewPosted['redirect'], 'layout=edit_replacement'), $previewPosted['errors']],
            'state'       => $app->getUserState($stateKey),
            'written'     => [$status((int) $sourceK9->id), $successorsOf((int) $sourceK9->id), $documentsOf($orderK9)],
            'shown'       => [$fieldValue($afterPreview['html'], 'buyer_name'), $fieldValue($afterPreview['html'], 'buyer_vat_number'), $reasonOnPage($afterPreview['html'])],
            'fingerprint' => $fieldValue($afterPreview['html'], 'fingerprint'),
            'source_kept' => str_contains($afterPreview['html'], $fullBuyer['buyer_name']),
        ],
        [
            'opened'      => [$fullBuyer['buyer_name'], $fullBuyer['buyer_vat_number']],
            'posted'      => ['', true, []],
            'state'       => [
                'buyer'  => [
                    'buyer_name' => $edit['buyer_name'], 'buyer_vat_number' => $edit['buyer_vat_number'],
                    'buyer_tax_office' => $fullBuyer['buyer_tax_office'], 'buyer_activity' => $fullBuyer['buyer_activity'],
                    'buyer_email' => $fullBuyer['buyer_email'],
                ],
                'reason' => 'void replace suite: previewed reason',
            ],
            'written'     => [DocumentHelper::STATUS_ISSUED, 0, 1],
            'shown'       => [$edit['buyer_name'], $edit['buyer_vat_number'], 'void replace suite: previewed reason'],
            'fingerprint' => $editedK9->fingerprint,
            'source_kept' => true,
        ]);

    // An edit confirmed WITHOUT previewing it: the fingerprint refuses it, and
    // the operator's values come back previewed under a fresh fingerprint.
    $unpreviewedName = 'Confirmed Unpreviewed ' . $run;
    $blindPosted = $post('replaceDocument', $modalFields + [
        'buyer_name'       => $unpreviewedName,
        'buyer_vat_number' => $edit['buyer_vat_number'],
        'buyer_tax_office' => $fullBuyer['buyer_tax_office'],
        'buyer_activity'   => $fullBuyer['buyer_activity'],
        'buyer_email'      => $fullBuyer['buyer_email'],
        'reason'           => 'void replace suite: confirmed blind',
        'fingerprint'      => (string) $fieldValue($afterPreview['html'], 'fingerprint'),
    ]);
    $afterBlind = $followRedirect($blindPosted);
    $blindState = (array) $app->getUserState($stateKey, []);

    // Re-authored 2026-09-26 (unit B5, B4 fix-pass review P-F4; [CA-r1] (a)):
    // the fingerprint's refusal reached staff as "DocumentIssuer: void and
    // replace failed: the replacement no longer matches …". It is now told in
    // its operator sentence naming the document, escaped, and the technical
    // message stays the log's.
    $check('[R29b] ★ confirming an edit that was never previewed is refused by the fingerprint, in the plain sentence naming the document ([CA-r1] (a)), and changes nothing; the edit and the reason survive in the user state and come back previewed under a FRESH fingerprint',
        [
            'refused'     => [$blindPosted['thrown'], $blindPosted['errors']],
            'written'     => [$status((int) $sourceK9->id), $successorsOf((int) $sourceK9->id)],
            'state'       => [$blindState['buyer']['buyer_name'] ?? null, $blindState['reason'] ?? null],
            'shown'       => [$fieldValue($afterBlind['html'], 'buyer_name'), $reasonOnPage($afterBlind['html'])],
            'fresh'       => $fieldValue($afterBlind['html'], 'fingerprint') !== null
                && $fieldValue($afterBlind['html'], 'fingerprint') !== $fieldValue($afterPreview['html'], 'fingerprint'),
        ],
        [
            'refused'     => ['', [htmlspecialchars(Text::sprintf('COM_ALFA_REPLACEMENT_REFUSED_PREVIEW_CHANGED', (string) $sourceK9->number_formatted), ENT_QUOTES, 'UTF-8')]],
            'written'     => [DocumentHelper::STATUS_ISSUED, 0],
            'state'       => [$unpreviewedName, 'void replace suite: confirmed blind'],
            'shown'       => [$unpreviewedName, 'void replace suite: confirmed blind'],
            'fresh'       => true,
        ]);

    $confirmed = $post('replaceDocument', $modalFields + [
        'buyer_name'       => $unpreviewedName,
        'buyer_vat_number' => $edit['buyer_vat_number'],
        'buyer_tax_office' => $fullBuyer['buyer_tax_office'],
        'buyer_activity'   => $fullBuyer['buyer_activity'],
        'buyer_email'      => $fullBuyer['buyer_email'],
        'reason'           => 'void replace suite: confirmed after preview',
        'fingerprint'      => (string) $fieldValue($afterBlind['html'], 'fingerprint'),
    ]);
    $replacementK9 = (int) $oracle->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_replaces = " . (int) $sourceK9->id)->loadResult();

    if ($replacementK9 > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $replacementK9);
    }

    // Cancel clears what an abandoned preview left behind.
    [$orderK10, $lineK10] = $makeOrder('k10', 1);
    $sourceK10 = $issueWithBuyer($orderK10, $lineK10, 1, $salesAlias, $salesSeries, $fullBuyer);
    $cancelKey = 'com_alfa.edit.order.replacement.' . (int) $sourceK10->id;
    $post('previewReplacement', ['id_order' => (string) $orderK10, 'id_source' => (string) $sourceK10->id, 'buyer_name' => 'Abandoned ' . $run, 'reason' => 'abandoned']);
    $abandoned = $app->getUserState($cancelKey);
    $post('cancelReplacement', ['id_order' => (string) $orderK10, 'id_source' => (string) $sourceK10->id]);

    $check('[R29c] ★ confirming the previewed edit carries it out through the controller and clears the user state; cancelling clears an abandoned preview\'s state',
        [
            'confirmed'   => [$confirmed['thrown'], $confirmed['errors'], \count($confirmed['success'])],
            'landed'      => $replacementK9 > 0 ? $buyerOf($replacementK9)['buyer_name'] : 'no replacement',
            'source'      => $status((int) $sourceK9->id),
            'cleared'     => $app->getUserState($stateKey),
            'abandoned'   => \is_array($abandoned) ? ($abandoned['buyer']['buyer_name'] ?? null) : $abandoned,
            'cancelled'   => $app->getUserState($cancelKey),
        ],
        [
            'confirmed'   => ['', [], 1],
            'landed'      => $unpreviewedName,
            'source'      => DocumentHelper::STATUS_VOIDED,
            'cleared'     => null,
            'abandoned'   => 'Abandoned ' . $run,
            'cancelled'   => null,
        ]);

    // An invalid buyer must stay correctable: the refused preview still draws
    // the buyer fields, bound to what the operator typed.
    [$orderK11, $lineK11] = $makeOrder('k11', 1);
    $sourceK11 = $issueWithBuyer($orderK11, $lineK11, 1, $taxAlias, $taxSeries,
        ['buyer_name' => 'Tax Buyer ' . $run, 'buyer_vat_number' => 'EL555666777']);
    $refusedPosted = $post('previewReplacement', ['id_order' => (string) $orderK11, 'id_source' => (string) $sourceK11->id, 'buyer_vat_number' => '', 'reason' => 'kept']);
    $refusedPage = $followRedirect($refusedPosted);
    $post('cancelReplacement', ['id_order' => (string) $orderK11, 'id_source' => (string) $sourceK11->id]);

    $check('[R29d] a preview the issuer REFUSES for the buyer still renders the buyer fields bound to the operator\'s values, so an invalid buyer can be corrected — and offers no commit',
        [
            'reason_shown' => str_contains($refusedPage['html'], $taxMessage),
            'fields'       => [$fieldValue($refusedPage['html'], 'buyer_name'), $fieldValue($refusedPage['html'], 'buyer_vat_number')],
            'commit'       => str_contains($refusedPage['html'], 'order.replaceDocument'),
            'preview'      => str_contains($refusedPage['html'], 'order.previewReplacement'),
        ],
        [
            'reason_shown' => true,
            'fields'       => ['Tax Buyer ' . $run, ''],
            'commit'       => false,
            'preview'      => true,
        ]);

    /** The five editable buyer fields exactly as the page shows them — what an untouched form posts back. */
    $shownBuyer = static function (string $html) use ($fieldValue): array {
        $shown = [];

        foreach (VoidAndReplace::EDITABLE_BUYER as $key) {
            $shown[$key] = (string) $fieldValue($html, $key);
        }

        return $shown;
    };

    /** The read-only source-buyer block of the page. */
    $sourceBlock = static fn (string $html): string => preg_match('/<dl\b[^>]*\bid="replacement-source-buyer"[^>]*>(.*?)<\/dl>/s', $html, $m) === 1 ? $m[1] : '';

    // ── [R29e] a modal closed without Cancel forgets what it showed ─────────
    // Its own X, Esc and a backdrop click never reach order.cancelReplacement;
    // the next open from the documents panel must still start from the source.
    [$orderK12, $lineK12] = $makeOrder('k12', 1);
    $sourceK12 = $issueWithBuyer($orderK12, $lineK12, 1, $salesAlias, $salesSeries, $fullBuyer);
    $abandonKey = 'com_alfa.edit.order.replacement.' . (int) $sourceK12->id;
    $abandonedPosted = $post('previewReplacement', ['id_order' => (string) $orderK12, 'id_source' => (string) $sourceK12->id]
        + ['buyer_name' => 'Abandoned Edit ' . $run, 'buyer_vat_number' => 'EL000111222']
        + array_intersect_key($fullBuyer, array_flip(VoidAndReplace::EDITABLE_BUYER))
        + ['reason' => 'void replace suite: abandoned edit']);
    $redisplayed = $followRedirect($abandonedPosted);
    $reopened = $renderModal($orderK12, (int) $sourceK12->id);

    $check('[R29e] ★ an edit previewed and then abandoned by closing the modal (its X, Esc or the backdrop — none reaches order.cancelReplacement) does NOT come back: the next open from the documents panel shows the source\'s buyer, an empty reason and the unedited fingerprint, and the kept state is gone; only the controller\'s own redisplay shows what was kept',
        [
            'redisplay'   => [$fieldValue($redisplayed['html'], 'buyer_name'), $reasonOnPage($redisplayed['html'])],
            'reopened'    => [$fieldValue($reopened['html'], 'buyer_name'), $fieldValue($reopened['html'], 'buyer_vat_number'), $reasonOnPage($reopened['html'])],
            'fingerprint' => $fieldValue($reopened['html'], 'fingerprint'),
            'state'       => $app->getUserState($abandonKey),
        ],
        [
            'redisplay'   => ['Abandoned Edit ' . $run, 'void replace suite: abandoned edit'],
            'reopened'    => [$fullBuyer['buyer_name'], $fullBuyer['buyer_vat_number'], ''],
            'fingerprint' => VoidAndReplace::propose((int) $sourceK12->id, $super)->fingerprint,
            'state'       => null,
        ]);

    // ── [R29f] an untouched field posts back what it DISPLAYED ─────────────
    // Which is not always its stored bytes: the email layout shows an
    // internationalised domain in Unicode, and the string filter strips a '<'
    // from a name. A confirm with no edit must still land the source's exact
    // bytes on the FIRST click, and a Preview with no edit must not turn the
    // display into an edit. The form must carry no client validator either:
    // the server is the one validator, and a browser check would block Cancel
    // and Preview on a fresh open (empty required reason) and a confirm of a
    // frozen email the browser rejects. 2026-09-24: this used to ask only the
    // toolbar button for form-validation, which the form's own validator
    // (form-validate + com_alfa.validate.engine) overrode; it now asks the
    // rendered form and the page's scripts.
    $displayBuyer = [
        'buyer_name'       => 'Trip <Co> & Sons ' . $run,
        'buyer_vat_number' => 'EL444555666',
        'buyer_country'    => 'GR',
        'buyer_email'      => 'info.' . $run . '@xn--bcher-kva.example',
    ];
    $idsOf = static fn (int $orderId, object $source): array => ['id_order' => (string) $orderId, 'id_source' => (string) $source->id];

    [$orderK13, $lineK13] = $makeOrder('k13', 1);
    $sourceK13 = $issueWithBuyer($orderK13, $lineK13, 1, $salesAlias, $salesSeries, $displayBuyer);
    $sourceK13Buyer = $buyerOf((int) $sourceK13->id);
    $pageK13 = $renderModal($orderK13, (int) $sourceK13->id);
    $shownK13 = $shownBuyer($pageK13['html']);
    $firstClick = $post('replaceDocument', $idsOf($orderK13, $sourceK13) + $shownK13 + [
        'reason'      => 'void replace suite: untouched, first click',
        'fingerprint' => (string) $fieldValue($pageK13['html'], 'fingerprint'),
    ]);
    $replacementK13 = (int) $oracle->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_replaces = " . (int) $sourceK13->id)->loadResult();

    if ($replacementK13 > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $replacementK13);
    }

    [$orderK14, $lineK14] = $makeOrder('k14', 1);
    $sourceK14 = $issueWithBuyer($orderK14, $lineK14, 1, $salesAlias, $salesSeries, $displayBuyer);
    $sourceK14Buyer = $buyerOf((int) $sourceK14->id);
    $pageK14 = $renderModal($orderK14, (int) $sourceK14->id);
    $previewedK14 = $post('previewReplacement', $idsOf($orderK14, $sourceK14) + $shownBuyer($pageK14['html']) + ['reason' => 'void replace suite: untouched preview']);
    $keptK14 = (array) $app->getUserState('com_alfa.edit.order.replacement.' . (int) $sourceK14->id, []);
    $afterK14 = $followRedirect($previewedK14);
    $confirmK14 = $post('replaceDocument', $idsOf($orderK14, $sourceK14) + $shownBuyer($afterK14['html']) + [
        'reason'      => 'void replace suite: untouched, previewed',
        'fingerprint' => (string) $fieldValue($afterK14['html'], 'fingerprint'),
    ]);
    $replacementK14 = (int) $oracle->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_replaces = " . (int) $sourceK14->id)->loadResult();

    if ($replacementK14 > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $replacementK14);
    }

    $formTag = preg_match('/<form\b[^>]*\bid="replacement-form"[^>]*>/s', $pageK13['html'], $formMatch) === 1 ? $formMatch[0] : '';
    $assets = $app->getDocument()->getWebAssetManager();

    $check('[R29f] ★ a confirm with NO edit lands the source\'s exact buyer bytes on the first click — a punycode email the page shows in Unicode, a name the string filter would alter — and a Preview with no edit keeps those bytes and the unedited fingerprint; the rendered form carries no client validator',
        [
            'non_vacuous'      => [
                $shownK13['buyer_email'] !== $sourceK13Buyer['buyer_email'],
                \Joomla\CMS\Filter\InputFilter::getInstance()->clean($sourceK13Buyer['buyer_name'], 'string') !== $sourceK13Buyer['buyer_name'],
            ],
            'first_click'      => [$firstClick['thrown'], $firstClick['errors'], \count($firstClick['success'])],
            'landed_first'     => $replacementK13 > 0 ? $buyerOf($replacementK13) : 'no replacement',
            'preview_kept'     => $keptK14['buyer'] ?? null,
            'preview_same'     => $fieldValue($afterK14['html'], 'fingerprint') === $fieldValue($pageK14['html'], 'fingerprint'),
            'confirmed'        => [$confirmK14['thrown'], $confirmK14['errors']],
            'landed_previewed' => $replacementK14 > 0 ? $buyerOf($replacementK14) : 'no replacement',
            'no_validator'     => [
                'form'          => $formTag !== '',
                'form_validate' => str_contains($formTag, 'form-validate'),
                'novalidate'    => preg_match('/\bnovalidate\b/', $formTag) === 1,
                'alfa_engine'   => $assets->isAssetActive('script', 'com_alfa.validate.engine'),
                'core_validate' => $assets->isAssetActive('script', 'form.validate'),
            ],
        ],
        [
            'non_vacuous'      => [true, true],
            'first_click'      => ['', [], 1],
            'landed_first'     => $sourceK13Buyer,
            'preview_kept'     => array_intersect_key($sourceK14Buyer, array_flip(VoidAndReplace::EDITABLE_BUYER)),
            'preview_same'     => true,
            'confirmed'        => ['', []],
            'landed_previewed' => $sourceK14Buyer,
            'no_validator'     => [
                'form' => true, 'form_validate' => false, 'novalidate' => true, 'alfa_engine' => false, 'core_validate' => false,
            ],
        ]);

    // ── [R29o] the void dialog's redirects route back into com_alfa ──────
    // DocumentsController extends BaseController, which never sets $option,
    // and it built all three of its modal redirects from it: the return after
    // a void, the form after a refusal and Close landed on
    // `index.php?option=&view=documents…`, which Joomla answers with "View
    // not found" inside the dialog (found in the browser, 2026-09-24). Driven
    // through the real controller on a disposable document.
    $voidTask = static function (string $task, array $fields) use ($app, $input, $factory): array {
        $token = Session::getFormToken();
        $input->post->set($token, '1');

        foreach ($fields as $key => $value) {
            $input->set($key, $value);
            $input->post->set($key, $value);
        }

        $app->getMessageQueue(true);
        $redirect = '';
        $thrown = '';

        try {
            $controller = $factory->createController('Documents', 'Administrator', [], $app, $input);
            $controller->{$task}();
            $redirect = (string) (new \ReflectionProperty($controller, 'redirect'))->getValue($controller);
        } catch (\Throwable $e) {
            $thrown = $e::class . ': ' . $e->getMessage();
        } finally {
            $input->post->set($token, null);

            foreach (array_keys($fields) as $key) {
                $input->set($key, null);
                $input->post->set($key, null);
            }
        }

        $app->getMessageQueue(true);
        parse_str((string) parse_url($redirect, PHP_URL_QUERY), $query);

        return [$thrown, array_intersect_key($query, array_flip(['option', 'view', 'layout', 'tmpl', 'reload']))];
    };

    [$orderK20, $lineK20] = $makeOrder('k20', 1);
    $sourceK20 = $issueWithBuyer($orderK20, $lineK20, 1, $salesAlias, $salesSeries, ['buyer_name' => 'Void Dialog ' . $run]);
    $closedK20 = $voidTask('cancelVoid', ['id' => (int) $sourceK20->id]);
    $refusedK20 = $voidTask('void', ['id' => (int) $sourceK20->id, 'reason' => '']);
    $voidedK20 = $voidTask('void', ['id' => (int) $sourceK20->id, 'reason' => 'void replace suite: [R29o]']);

    $check('[R29o] ★ the void dialog routes back into com_alfa: a void lands on its return page, a refused void back on its form, and Close on the return page without a reload — none on option= empty',
        [
            'closed'  => $closedK20,
            'refused' => $refusedK20,
            'voided'  => $voidedK20,
            'status'  => (int) $oracle->setQuery("SELECT status FROM `{$p}alfa_documents` WHERE id = " . (int) $sourceK20->id)->loadResult(),
        ],
        [
            'closed'  => ['', ['option' => 'com_alfa', 'view' => 'documents', 'layout' => 'void_return', 'tmpl' => 'component', 'reload' => '0']],
            'refused' => ['', ['option' => 'com_alfa', 'view' => 'documents', 'tmpl' => 'component', 'layout' => 'void']],
            'voided'  => ['', ['option' => 'com_alfa', 'view' => 'documents', 'tmpl' => 'component', 'layout' => 'void_return']],
            'status'  => DocumentHelper::STATUS_VOIDED,
        ]);

    // ── [R29p] every Close is a cancel to the validation engine ───────────
    // com_alfa.validate.engine holds a submit while a required field is empty
    // unless the task is a cancel. It recognised only `x.cancel`, and every
    // modal's Close is `x.cancelSomething` (documents.cancelVoid,
    // order.cancelPayment…): the void dialog's Close was held on its empty
    // reason, in the browser (2026-09-24). The engine's own rule, read from its
    // submit gate, is asked about every cancel task a com_alfa toolbar has.
    // A toolbar Delete is held the same way (order.deletePayment with Amount
    // cleared posted nothing, F-21), so every toolbar delete/remove task is
    // asked too. The gate has ONE exemption test: a second would be unread here.
    // A form's Close is drawn by CloseButton::add() (G38: Cancel on a new record, Close on a saved one), which hands
    // its task to the toolbar's cancel(): its tasks are read from those calls too, once the helper is seen to do so.
    $engineCode = SourceFile::read(JPATH_ROOT . '/media/com_alfa/js/site/validate/validate-engine.js');
    $cancelRule = preg_match_all('~if \((/\\\\\.[^\n]*?/)\.test\(task\)\)~', $engineCode, $ruleMatch) === 1 ? $ruleMatch[1][0] . 'D' : '';
    $cancelTasks = [];
    $deleteTasks = [];
    $closeIsCancel = str_contains(SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Toolbar/CloseButton.php'), 'return $toolbar->cancel($task, self::label($isNew));');

    foreach (glob(JPATH_ADMINISTRATOR . '/components/com_alfa/src/View/*/HtmlView.php') ?: [] as $viewFile) {
        $viewCode = SourceFile::code($viewFile);
        preg_match_all("/->cancel\\('([a-z]+\\.[A-Za-z]+)'/", $viewCode, $cancels);
        preg_match_all("/CloseButton::add\\([^;]*?task:\\s*'([a-z]+\\.[A-Za-z]+)'/s", $viewCode, $closes);
        $cancels[1] = array_merge($cancels[1], $closeIsCancel ? $closes[1] : []);
        preg_match_all("/->delete\\('([a-z]+\\.[A-Za-z]+)'/", $viewCode, $deletes);
        $cancelTasks = array_merge($cancelTasks, $cancels[1]);
        $deleteTasks = array_merge($deleteTasks, $deletes[1]);
    }

    $cancelTasks = array_values(array_unique($cancelTasks));
    $deleteTasks = array_values(array_unique($deleteTasks));
    sort($cancelTasks);
    sort($deleteTasks);
    $asCancel = static fn (string $task): bool => $cancelRule !== '' && preg_match($cancelRule, $task) === 1;

    $check('[R29p] ★ the validation engine lets every com_alfa Close through — each toolbar cancel task, documents.cancelVoid among them — and every toolbar Delete/Remove — order.deletePayment, order.deleteShipment, order.deleteOrderItem and cart.removeLine among them — and still holds a void, a save and a task that merely starts with "cancel", "delete" or "remove"',
        [
            'rule'               => $cancelRule !== '',
            'non_vacuous'        => \in_array('documents.cancelVoid', $cancelTasks, true) && \count($cancelTasks) >= 5,
            'held_back'          => array_values(array_filter($cancelTasks, static fn (string $task): bool => !$asCancel($task))),
            'still_held'         => array_map($asCancel, ['documents.void', 'order.save', 'order.cancellation']),
            'delete_non_vacuous' => array_values(array_diff(['cart.removeLine', 'order.deleteOrderItem', 'order.deletePayment', 'order.deleteShipment'], $deleteTasks)),
            'delete_held_back'   => array_values(array_filter($deleteTasks, static fn (string $task): bool => !$asCancel($task))),
            'delete_still_held'  => array_map($asCancel, ['order.deleted', 'cart.removal', 'order.saveAndDelete', 'order.undelete']),
        ],
        ['rule' => true, 'non_vacuous' => true, 'held_back' => [], 'still_held' => [false, false, false],
            'delete_non_vacuous' => [], 'delete_held_back' => [], 'delete_still_held' => [false, false, false, false]]);

    // ── [R29q] a buyer the type cannot take makes the proposal UNAVAILABLE ─
    // Owner ruling 2026-09-24 (tax ID): an additional document of a type that
    // requires a buyer tax ID, on an order whose canonical buyer has none, is
    // not proposed — and the modal says so on the strategy row too, never
    // "available" beside a correction that cannot be made.
    $renderCorrection = static function (int $orderId, int $sourceId) use ($app, $factory): string {
        $app->getInput()->set('id_order', $orderId);
        $app->getInput()->set('id_source', $sourceId);
        $app->getMessageQueue(true);
        $app->getDocument()->setToolbar(
            'toolbar',
            Factory::getContainer()->get(\Joomla\CMS\Toolbar\ToolbarFactoryInterface::class)->createToolbar('toolbar'),
        );

        $view = $factory->createView('Order', 'Administrator', 'Html', ['base_path' => JPATH_COMPONENT_ADMINISTRATOR]);
        $view->setModel($factory->createModel('Order', 'Administrator', ['ignore_request' => true]), true);
        $view->setDocument($app->getDocument());
        $view->setLayout('edit_correction');

        $html = '';
        $level = ob_get_level();
        ob_start();

        try {
            $view->display();
            $html = (string) ob_get_contents();
        } catch (\Throwable $e) {
            echo "  DIAG the correction modal raised: ", $e::class, ': ', $e->getMessage(), "\n";
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            $app->getInput()->set('id_order', null);
            $app->getInput()->set('id_source', null);
        }

        return $html;
    };

    [$orderQ, $lineQ] = $makeOrder('q', 1);
    $sourceQ = $issueWithBuyer($orderQ, $lineQ, 1, $taxAlias, $taxSeries, $fullBuyer);
    $setQuantity($lineQ, 2);
    $proposalQ = IncrementalCorrection::propose($orderQ, (int) $sourceQ->id, $super);
    $pageQ = $renderCorrection($orderQ, (int) $sourceQ->id);
    $insufficient = Text::_('COM_ALFA_CORRECTION_REASON_BUYER_INSUFFICIENT');
    $strategyRow = preg_match('/<tr\b[^>]*data-strategy="incremental"[^>]*>.*?<\/tr>/s', $pageQ, $rowQ) === 1 ? $rowQ[0] : '';

    $check('[R29q] ★ an additional invoice of a type that requires a buyer tax ID, on an order whose buyer has none, is UNAVAILABLE with the reason — in the proposal, at the top of the modal and on the Incremental strategy row — and the modal offers no Issue button',
        [
            'proposal'     => [$proposalQ->available, $proposalQ->reason, $proposalQ->detail, $proposalQ->direction],
            'alert'        => str_contains($pageQ, htmlspecialchars($insufficient, ENT_QUOTES, 'UTF-8')) || str_contains($pageQ, $insufficient),
            'strategy_row' => [
                'says_why'  => $strategyRow !== '' && (str_contains($strategyRow, $insufficient) || str_contains($strategyRow, htmlspecialchars($insufficient, ENT_QUOTES, 'UTF-8'))),
                'available' => str_contains($strategyRow, Text::_('COM_ALFA_STRATEGY_AVAILABLE')),
            ],
            'issue_button' => str_contains($pageQ, 'task="order.issueCorrection"'),
        ],
        [
            'proposal'     => [false, IncrementalCorrection::REASON_BUYER_INSUFFICIENT, 'buyer_vat_number', IncrementalCorrection::DIRECTION_POSITIVE],
            'alert'        => true,
            'strategy_row' => ['says_why' => true, 'available' => false],
            'issue_button' => false,
        ]);

    // ── [R29n] every toolbar button can find the form it submits ──────────
    // Joomla.submitbutton() looks for `form.form-validate`, else `#adminForm`;
    // the replacement form is neither, so a button that does not name it
    // throws in core.js and submits nothing — Preview, Void & Replace and
    // Close all did, in the browser (2026-09-24). Read from the rendered page.
    preg_match_all('/<joomla-toolbar-button\b[^>]*\btask="([^"]+)"[^>]*>/', $pageK13['html'], $buttonTags, PREG_SET_ORDER);
    $buttonForms = [];

    foreach ($buttonTags as [$tag, $task]) {
        $buttonForms[$task] = preg_match('/\bform="([^"]*)"/', $tag, $named) === 1 ? $named[1] : null;
    }

    ksort($buttonForms);

    $check('[R29n] ★ every button of the replacement modal names the form it submits — Preview, Void & Replace and Close each carry form="replacement-form"',
        $buttonForms,
        ['order.cancelReplacement' => 'replacement-form', 'order.previewReplacement' => 'replacement-form', 'order.replaceDocument' => 'replacement-form']);

    // ── [R29g] a sparse source's blanks stay blank ─────────────────────────
    [$orderK15, $lineK15] = $makeOrder('k15', 1);
    $sourceK15 = $issueWithBuyer($orderK15, $lineK15, 1, $salesAlias, $salesSeries, ['buyer_name' => 'Sparse Modal Buyer ' . $run]);
    $sparsePage = $renderModal($orderK15, (int) $sourceK15->id);

    $check('[R29g] a sparse source opens with ITS blanks blank: the empty VAT, tax office, activity and email are not filled from the order, whose customer has a name and an email of its own',
        [
            'order'  => (array) $oracle->setQuery("SELECT customer_name, customer_email FROM `{$p}alfa_orders` WHERE id = {$orderK15}")->loadRow(),
            'fields' => array_values($shownBuyer($sparsePage['html'])),
        ],
        [
            'order'  => ["Void Replace k15 {$run}", "voidreplace.k15.{$run}@example.test"],
            'fields' => ['Sparse Modal Buyer ' . $run, '', '', '', ''],
        ]);

    // ── [R29h] the read-only source block shows what is carried unchanged ──
    $check('[R29h] the read-only source block shows every buyer column the replacement carries: the five editable ones AND the country and address, which are carried unchanged',
        [
            'name'    => str_contains($sourceBlock($opened['html']), '>' . $fullBuyer['buyer_name'] . '<'),
            'country' => str_contains($sourceBlock($opened['html']), '>' . $fullBuyer['buyer_country'] . '<'),
            'address' => str_contains($sourceBlock($opened['html']), $fullBuyer['buyer_address']['text']),
        ],
        ['name' => true, 'country' => true, 'address' => true]);

    // ═══════════════════════════════════════════════════════════════════════
    // K2 — the modal and its tasks, round 2 (cross-lane review, 2026-09-24)
    // ═══════════════════════════════════════════════════════════════════════
    /** A parcel on an order, as an order save writes one. */
    $addParcel = static function (int $orderId, string $name, float $excl, float $incl) use ($db, $p): int {
        $parcel = (object) [
            'id_order' => $orderId, 'id_shipment_method' => 0, 'shipment_method_name' => $name,
            'shipment_method_type' => '',
            'id_currency' => (int) $db->setQuery("SELECT id_currency FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadResult(),
            'shipping_cost_tax_excl' => $excl, 'shipping_cost_tax_incl' => $incl,
            // 2026-10-09 (SHIPPING-VAT, owner ruling pass2::MONEY-11): a taxed parcel states the VAT rate it was taxed at;
            // the rate is the one this pair always meant (read back from it before rates were frozen), so every figure is unchanged.
            'shipping_tax_rate' => (float) $excl > 0 && (float) $incl > (float) $excl ? round(((float) $incl / (float) $excl - 1) * 100, 3) : 0.0,
            'added' => gmdate('Y-m-d H:i:s'), 'status' => 'pending',
        ];
        $db->insertObject('#__alfa_order_shipments', $parcel, 'id');

        return (int) $parcel->id;
    };

    /** A shipping-class discount rule on an order. */
    $addShippingRule = static function (int $orderId, float $excl, float $tax, float $incl) use ($db, $run): int {
        $rule = (object) [
            'id_order' => $orderId, 'id_cart_rule' => 0, 'name' => 'VR-SHIP-' . $run, 'code' => 'VR-SHIP-' . $run,
            'value_tax_excl' => $excl, 'value_tax' => $tax, 'value_tax_incl' => $incl,
            'discount_class' => 'shipping', 'free_shipping' => 0, 'deleted' => 0,
        ];
        $db->insertObject('#__alfa_order_cart_rule', $rule, 'id_order_cart_rule');

        return (int) $rule->id_order_cart_rule;
    };

    /** Re-price a parcel, as an order save would. */
    $setShipping = static function (int $shipmentId, float $excl, float $incl) use ($db, $p): void {
        $db->setQuery(
            "UPDATE `{$p}alfa_order_shipments` SET shipping_cost_tax_excl = {$excl}, shipping_cost_tax_incl = {$incl}, shipping_tax_rate = "
            . ($excl > 0 && $incl > $excl ? round(($incl / $excl - 1) * 100, 3) : 0) . " WHERE id = {$shipmentId}"
        )->execute();
    };

    // ── [R29i] money at the frozen scales ──────────────────────────────────
    // The source is issued at scale 3 and the order then read at scale 1, so a
    // hard-coded two decimals, the preview's scale on the source line and the
    // source's scale on the preview are each told apart from the right answer.
    [$orderK16, $lineK16] = $makeOrder('k16', 2);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 3 WHERE id = {$orderK16}")->execute();
    $sourceK16 = $issueWithBuyer($orderK16, $lineK16, 2, $salesAlias, $salesSeries, $invoiceBuyer);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET currency_scale = 1 WHERE id = {$orderK16}")->execute();
    $pageK16 = $renderModal($orderK16, (int) $sourceK16->id);
    $sourceLine = preg_match('/<strong>[^<]*<\/strong>(.*?)<\/p>/s', $pageK16['html'], $m) === 1 ? $m[1] : '';
    $footer = preg_match('/<tfoot>(.*?)<\/tfoot>/s', $pageK16['html'], $m) === 1 ? $m[1] : '';
    preg_match_all('/<td class="text-end"[^>]*>\s*([0-9.,-]+)\s*<\/td>/', preg_match('/<tbody>(.*?)<\/tbody>/s', $pageK16['html'], $m) === 1 ? $m[1] : '', $cells);
    preg_match_all('/<th class="text-end">\s*([0-9.,-]+)/', $footer, $totals);

    $check('[R29i] ★ the replacement modal prints the preview at the PREVIEW\'s frozen scale and the document being voided at ITS OWN — never at a hard-coded two decimals',
        [
            'scales'      => [(int) $oracle->setQuery("SELECT currency_scale FROM `{$p}alfa_documents` WHERE id = " . (int) $sourceK16->id)->loadResult(), 1],
            // The figure before the currency code: the type label is the
            // disposable alias's run id, which is sometimes all digits.
            // Re-authored (copy-clean 2026-10-12, owner ruling): the modal separates the source's figures with ' - ' (was a middle dot).
            'source_line' => preg_match('/\s-\s+([0-9.,]+)\s+[A-Z]{3}\b/u', $sourceLine, $m) === 1 ? $m[1] : '',
            'lines'       => $cells[1] ?? [],
            'totals'      => $totals[1] ?? [],
        ],
        [
            'scales'      => [3, 1],
            'source_line' => '24,800',
            'lines'       => ['20,0', '4,8', '24,8'],
            'totals'      => ['20,0', '4,8', '24,8'],
        ]);

    // ── [R29j] an EDITED email must be an email address ─────────────────────
    [$orderK17, $lineK17] = $makeOrder('k17', 1);
    $sourceK17 = $issueWithBuyer($orderK17, $lineK17, 1, $salesAlias, $salesSeries, $fullBuyer);
    $idsK17 = ['id_order' => (string) $orderK17, 'id_source' => (string) $sourceK17->id];
    $keptK17 = array_intersect_key($fullBuyer, array_flip(VoidAndReplace::EDITABLE_BUYER));
    $plainK17 = VoidAndReplace::propose((int) $sourceK17->id, $super);
    $badPreview = $post('previewReplacement', $idsK17 + ['buyer_email' => 'not-an-email'] + $keptK17 + ['reason' => 'void replace suite: bad email']);
    $badPage = $followRedirect($badPreview);
    $badConfirm = $post('replaceDocument', $idsK17 + ['buyer_email' => 'not-an-email'] + $keptK17 + [
        'reason' => 'void replace suite: bad email confirmed', 'fingerprint' => $plainK17->fingerprint,
    ]);
    [$madeK17, $serviceK17] = $attempt(static fn () => VoidAndReplace::execute(
        (int) $sourceK17->id, 'void replace suite: bad email, service', $plainK17->fingerprint, $super, ['buyer_email' => 'not-an-email'],
    ));

    if ($madeK17) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $madeK17->id);
    }

    // A frozen email that is no address at all, carried untouched, is never
    // re-validated: it is the document's fact, not an edit.
    [$orderK18, $lineK18] = $makeOrder('k18', 1);
    $frozenOdd = 'frozen-not-an-address-' . $run;
    $sourceK18 = $issueWithBuyer($orderK18, $lineK18, 1, $salesAlias, $salesSeries,
        ['buyer_name' => 'Frozen Odd Email ' . $run, 'buyer_email' => $frozenOdd]);
    $badText = html_entity_decode($badPage['html'], ENT_QUOTES, 'UTF-8');

    $check('[R29j] ★ an EDITED buyer email that is not an email address is refused on the server — at preview, with the typed value kept and correctable, and at confirm by the controller and by the service — while a Unicode domain, an emptied email and an untouched frozen email no browser accepts all pass',
        [
            'odd'       => \Joomla\CMS\Mail\MailHelper::isEmailAddress($frozenOdd),
            'preview'   => [
                str_contains($badText, "buyer_email 'not-an-email' is not an email address"),
                $fieldValue($badPage['html'], 'buyer_email'),
                str_contains($badPage['html'], 'order.replaceDocument'),
                str_contains($badPage['html'], 'order.previewReplacement'),
            ],
            'confirm'   => [
                $badConfirm['thrown'],
                (bool) array_filter($badConfirm['errors'], static fn (string $m): bool => str_contains($m, 'is not an email address')),
            ],
            'service'   => str_contains($serviceK17, "buyer_email 'not-an-email' is not an email address"),
            'written'   => [$status((int) $sourceK17->id), $successorsOf((int) $sourceK17->id)],
            'accepted'  => [
                VoidAndReplace::propose((int) $sourceK17->id, $super, ['buyer_email' => 'info.' . $run . '@bücher.example'])->available,
                VoidAndReplace::propose((int) $sourceK17->id, $super, ['buyer_email' => ''])->available,
                VoidAndReplace::propose((int) $sourceK18->id, $super)->available,
            ],
        ],
        [
            'odd'       => false,
            'preview'   => [true, 'not-an-email', false, true],
            'confirm'   => ['', true],
            'service'   => true,
            'written'   => [DocumentHelper::STATUS_ISSUED, 0],
            'accepted'  => [true, true, true],
        ]);
    $post('cancelReplacement', $idsK17);

    // ── [R29k] the source must belong to the order the modal names ─────────
    [$orderK19, $lineK19] = $makeOrder('k19', 1);
    $sourceK19 = $issueWithBuyer($orderK19, $lineK19, 1, $salesAlias, $salesSeries, $fullBuyer);
    $elsewhere = ['id_order' => (string) $orderK17, 'id_source' => (string) $sourceK19->id];
    $mismatchPage = $renderModal($orderK17, (int) $sourceK19->id);
    $mismatchPreview = $post('previewReplacement', $elsewhere + ['buyer_name' => 'Elsewhere ' . $run, 'reason' => 'void replace suite: elsewhere']);
    $mismatchState = $app->getUserState('com_alfa.edit.order.replacement.' . (int) $sourceK19->id);
    // Whatever a preview kept is dropped, so the confirm below carries the
    // source's own fingerprint and only the order check can stop it.
    $post('cancelReplacement', $elsewhere);
    $mismatchConfirm = $post('replaceDocument', $elsewhere + [
        'reason' => 'void replace suite: elsewhere', 'fingerprint' => VoidAndReplace::propose((int) $sourceK19->id, $super)->fingerprint,
    ]);
    $landedK19 = (int) $oracle->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_replaces = " . (int) $sourceK19->id)->loadResult();

    if ($landedK19 > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $landedK19);
    }

    $check('[R29k] ★ a source document of ANOTHER order is refused: the modal answers 400, Preview keeps nothing and Replace replaces nothing',
        [
            'modal'    => [$mismatchPage['code'], str_contains($mismatchPage['thrown'], 'does not belong to this order')],
            'preview'  => [$mismatchPreview['errors'], $mismatchState],
            'confirm'  => [$mismatchConfirm['errors'], $mismatchConfirm['success']],
            'written'  => [$status((int) $sourceK19->id), $successorsOf((int) $sourceK19->id)],
        ],
        [
            'modal'    => [400, true],
            'preview'  => [[Text::_('COM_ALFA_REPLACEMENT_SOURCE_NOT_IN_ORDER')], null],
            'confirm'  => [[Text::_('COM_ALFA_REPLACEMENT_SOURCE_NOT_IN_ORDER')], []],
            'written'  => [DocumentHelper::STATUS_ISSUED, 0],
        ]);

    // ── [R29l] an external issuer: nothing is voided or issued ─────────────
    // The setting is switched in THIS process only (the component's params
    // object) and restored below; nothing is written to the extension row.
    [$orderK20, $lineK20] = $makeOrder('k20', 1);
    $sourceK20 = $issueWithBuyer($orderK20, $lineK20, 1, $salesAlias, $salesSeries, $fullBuyer);
    $fingerprintK20 = VoidAndReplace::propose((int) $sourceK20->id, $super)->fingerprint;
    $idsK20 = ['id_order' => (string) $orderK20, 'id_source' => (string) $sourceK20->id];
    $issuerParams = ComponentHelper::getParams('com_alfa');
    $issuerWas = $issuerParams->get('documents_issuer', 'com_alfa');
    $issuerParams->set('documents_issuer', 'external');

    try {
        $externalOff = DocumentHelper::isIssuerEnabled();
        $externalProposal = VoidAndReplace::propose((int) $sourceK20->id, $super);
        [$madeK20, $externalExecute] = $attempt(static fn () => VoidAndReplace::execute((int) $sourceK20->id, 'void replace suite: external', $fingerprintK20, $super));
        $externalPreview = $post('previewReplacement', $idsK20 + ['buyer_name' => 'External ' . $run, 'reason' => 'void replace suite: external']);
        $externalState = $app->getUserState('com_alfa.edit.order.replacement.' . (int) $sourceK20->id);
        $externalConfirm = $post('replaceDocument', $idsK20 + ['reason' => 'void replace suite: external', 'fingerprint' => $fingerprintK20]);
    } finally {
        $issuerParams->set('documents_issuer', $issuerWas);
    }

    $landedK20 = (int) $oracle->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_replaces = " . (int) $sourceK20->id)->loadResult();

    foreach ([$madeK20 ? (int) $madeK20->id : 0, $landedK20] as $made) {
        if ($made > 0) {
            $state['documents'][] = FixtureIds::id('alfa_documents', $made);
        }
    }

    $check('[R29l] ★ with documents issued by an external system, Void & Replace is refused by the service (propose and execute) and by both controller tasks, which return early as issueCorrection does — and nothing is voided, issued or kept',
        [
            'switched' => [$externalOff, DocumentHelper::isIssuerEnabled()],
            'propose'  => [$externalProposal->available, $externalProposal->reason],
            'execute'  => str_contains($externalExecute, 'external system'),
            'preview'  => [$externalPreview['errors'], $externalState],
            'confirm'  => [$externalConfirm['errors'], $externalConfirm['success']],
            'written'  => [$status((int) $sourceK20->id), $successorsOf((int) $sourceK20->id)],
        ],
        [
            'switched' => [false, true],
            'propose'  => [false, 'issuer_external'],
            'execute'  => true,
            'preview'  => [[Text::_('COM_ALFA_DOCUMENTS_ISSUER_EXTERNAL_MSG')], null],
            'confirm'  => [[Text::_('COM_ALFA_DOCUMENTS_ISSUER_EXTERNAL_MSG')], []],
            'written'  => [DocumentHelper::STATUS_ISSUED, 0],
        ]);

    // ── [R29m] what reaches the message queue is escaped ───────────────────
    // Joomla renders queued messages as HTML. A replacement's refusal carries
    // the issuer's words; a correction's carries charge names.
    [$orderK21, $lineK21] = $makeOrder('k21', 1);
    $sourceK21 = $issueWithBuyer($orderK21, $lineK21, 1, $salesAlias, $salesSeries, $fullBuyer);
    $markupVeto = static function ($event): void {
        if ((int) ($event->getDraft()['id_replaces'] ?? 0) > 0 || !empty($GLOBALS['voidReplaceSuiteVetoOrder'])
            && (int) ($event->getDraft()['id_order'] ?? 0) === (int) $GLOBALS['voidReplaceSuiteVetoOrder']) {
            throw new RuntimeException('void replace suite: vetoed <b>R29m</b>');
        }
    };
    $app->getDispatcher()->addListener('onDocumentBeforeIssue', $markupVeto);
    $state['listeners'][] = ['onDocumentBeforeIssue', $markupVeto];
    $escapedReplace = $post('replaceDocument', ['id_order' => (string) $orderK21, 'id_source' => (string) $sourceK21->id] + [
        'reason' => 'void replace suite: markup veto', 'fingerprint' => VoidAndReplace::propose((int) $sourceK21->id, $super)->fingerprint,
    ]);

    // A correction whose Issue fails in the issuer's words.
    [$orderK22, $lineK22] = $makeOrder('k22', 2);
    $issueWithBuyer($orderK22, $lineK22, 1, $salesAlias, $salesSeries, $invoiceBuyer);
    $GLOBALS['voidReplaceSuiteVetoOrder'] = $orderK22;
    $escapedIssue = $post('issueCorrection', [
        'id_order' => (string) $orderK22, 'id_source' => '0',
        'fingerprint' => (string) (IncrementalCorrection::propose($orderK22, 0, $super)->fingerprint ?? ''),
    ]);
    $GLOBALS['voidReplaceSuiteVetoOrder'] = 0;
    $app->getDispatcher()->removeListener('onDocumentBeforeIssue', $markupVeto);

    // 2026-09-25 (unit B4 fix pass, review P-F2): a Replace refused in the
    // operator's words shows them, and their values are catalogue data: a
    // line's name with markup reaches the queue escaped, as the issuer's own
    // words do above.
    $markupWords = static function ($event): void {
        if ((int) ($event->getDraft()['id_replaces'] ?? 0) > 0) {
            throw new DocumentRefusedException(
                message: 'void replace suite: refused <b>R29m</b>',
                key:     'COM_ALFA_DOCUMENTS_REFUSED_CHARGE_NO_SOURCE',
                values:  [1, '<b>R29m</b>'],
            );
        }
    };
    $app->getDispatcher()->addListener('onDocumentBeforeIssue', $markupWords);
    $state['listeners'][] = ['onDocumentBeforeIssue', $markupWords];
    $escapedWords = $post('replaceDocument', ['id_order' => (string) $orderK21, 'id_source' => (string) $sourceK21->id] + [
        'reason' => 'void replace suite: markup words', 'fingerprint' => VoidAndReplace::propose((int) $sourceK21->id, $super)->fingerprint,
    ]);
    $app->getDispatcher()->removeListener('onDocumentBeforeIssue', $markupWords);

    // A correction refused with a charge name for its detail: a shipping cut a
    // free-shipping discount absorbs whole, on a parcel named with markup.
    [$orderK23, $lineK23] = $makeOrder('k23', 4);
    $shipK23 = $addParcel($orderK23, 'Courier <i>R29m</i>', 10.00, 12.40);
    $ruleK23 = $addShippingRule($orderK23, 10.00, 2.40, 12.40);
    $invoiceK23 = DocumentIssuer::issue([
        'doc_type' => $salesAlias, 'id_order' => $orderK23, 'id_series' => $salesSeries, 'language' => $language,
        'buyer_name' => 'Markup Buyer ' . $run,
        'lines' => DocumentDraft::lines(
            orderId: $orderK23, docType: $salesAlias, picks: [$lineK23 => ['selected' => 1, 'quantity' => 4]],
            chargePicks: ['shipping' => [$shipK23], 'fees' => [], 'rules' => [$ruleK23]], correctsId: 0, language: $language,
        ),
    ], true, false);
    $state['documents'][] = FixtureIds::id('alfa_documents', (int) $invoiceK23->id);
    $setShipping($shipK23, 5.00, 6.20);
    $escapedRefusal = $post('issueCorrection', ['id_order' => (string) $orderK23, 'id_source' => (string) $invoiceK23->id, 'fingerprint' => '']);

    $markupIn = static fn (array $messages, string $raw, string $escaped): array => [
        (bool) array_filter($messages, static fn (string $m): bool => str_contains($m, $escaped)),
        (bool) array_filter($messages, static fn (string $m): bool => str_contains($m, $raw)),
    ];

    $check('[R29m] ★ every operator message that can carry names is escaped before it is queued: a refused replacement\'s issuer words, a refused replacement\'s operator words, a failed correction\'s issuer words, and a refused correction\'s charge names',
        [
            'replace'  => $markupIn($escapedReplace['errors'], '<b>R29m</b>', '&lt;b&gt;R29m&lt;/b&gt;'),
            'words'    => [
                $markupIn($escapedWords['errors'], '<b>R29m</b>', '&lt;b&gt;R29m&lt;/b&gt;'),
                $escapedWords['errors'] === [htmlspecialchars(Text::sprintf('COM_ALFA_DOCUMENTS_REFUSED_CHARGE_NO_SOURCE', 1, '<b>R29m</b>'), ENT_QUOTES, 'UTF-8')],
            ],
            'issue'    => $markupIn($escapedIssue['errors'], '<b>R29m</b>', '&lt;b&gt;R29m&lt;/b&gt;'),
            'refusal'  => $markupIn($escapedRefusal['errors'], '<i>R29m</i>', '&lt;i&gt;R29m&lt;/i&gt;'),
            'written'  => [$status((int) $sourceK21->id), $successorsOf((int) $sourceK21->id), $documentsOf($orderK22), $documentsOf($orderK23)],
        ],
        [
            'replace'  => [true, false],
            'words'    => [[true, false], true],
            'issue'    => [true, false],
            'refusal'  => [true, false],
            'written'  => [DocumentHelper::STATUS_ISSUED, 0, 1, 1],
        ]);

    // ── [CA-r1] (b)-(n): the rest of replace()'s refusals, as staff read them ─
    // 2026-09-26 (unit B5, P-F4). Through the controller where staff can reach
    // the refusal from the Replace modal: the banner is the escaped operator
    // sentence, alone. The issuer itself for the refusals a screen reaches
    // first or never (a keyed and a keyless preview, the reason, the nesting,
    // the preview of a voided document).
    $replaceBanner = static fn (int $orderId, object $source, string $fingerprint = '') => $post('replaceDocument', [
        'id_order' => (string) $orderId, 'id_source' => (string) $source->id,
        'reason' => 'void replace suite: [CA-r1]', 'fingerprint' => $fingerprint !== '' ? $fingerprint : str_repeat('0', 64),
    ]);
    $bannerOf = static function (array $posted, int $sourceId) use ($app): array {
        $app->setUserState('com_alfa.edit.order.replacement.' . $sourceId, null);

        return [$posted['thrown'], $posted['errors'], $posted['success']];
    };
    $escapedR1 = static fn (string $key, ...$values): array => ['', [htmlspecialchars(Text::sprintf($key, ...$values), ENT_QUOTES, 'UTF-8')], []];

    // (b) A document no longer issued: C, voided by hand above ([R19]).
    $beforeB = $writtenR1($orderC, (int) $sourceC->id);
    $bannerB = $bannerOf($replaceBanner($orderC, $sourceC), (int) $sourceC->id);

    // (d) A live corrective: D, which note D still corrects ([R13]).
    $beforeD = $writtenR1($orderD, (int) $sourceD->id);
    $bannerD = $bannerOf($replaceBanner($orderD, $sourceD), (int) $sourceD->id);

    // (e) A note a refund settled ([R16b]).
    $beforeE = $writtenR1($orderG, (int) $noteG->id);
    $bannerE = $bannerOf($replaceBanner($orderG, $noteG), (int) $noteG->id);

    // (f) A corrupt chain: a fresh document made to replace itself, on this
    // run's own row, restored after.
    [$orderR1f, $lineR1f] = $makeOrder('r1f', 1);
    $sourceR1f = $issueWithBuyer($orderR1f, $lineR1f, 1, $salesAlias, $salesSeries, $invoiceBuyer);
    $db->setQuery("UPDATE `{$p}alfa_documents` SET id_replaces = id WHERE id = " . (int) $sourceR1f->id)->execute();
    CorrectionStrategies::clearCache();
    $beforeF = $writtenR1($orderR1f, (int) $sourceR1f->id);
    $bannerF = $bannerOf($replaceBanner($orderR1f, $sourceR1f), (int) $sourceR1f->id);
    $afterF = $writtenR1($orderR1f, (int) $sourceR1f->id);
    $db->setQuery("UPDATE `{$p}alfa_documents` SET id_replaces = NULL WHERE id = " . (int) $sourceR1f->id)->execute();
    CorrectionStrategies::clearCache();

    // (g) Nothing left to replace: two invoices of one unit each, the order
    // cut to one unit, so the other invoice covers all the order holds.
    // Fix pass 2026-09-26 (review F5): numbered on a series whose numbers
    // carry "&", so the banner shows that it escapes a number, once.
    [$orderR1g, $lineR1g] = $makeOrder('r1g', 2);
    $ampersandSeries = $makeSeries($salesAlias, 'VRA' . substr($run, 0, 4), 0, 'VR&A' . substr($run, 0, 4) . '-');
    $sourceR1g = $issueWithBuyer($orderR1g, $lineR1g, 1, $salesAlias, $ampersandSeries, $invoiceBuyer);
    $issueWithBuyer($orderR1g, $lineR1g, 1, $salesAlias, $ampersandSeries, $invoiceBuyer);
    $setQuantity($lineR1g, 1);
    $beforeG = $writtenR1($orderR1g, (int) $sourceR1g->id);
    $bannerG = $bannerOf($replaceBanner($orderR1g, $sourceR1g), (int) $sourceR1g->id);

    // (i) Not as previewed: a subscriber rewrites the replacement's buyer
    // while it is issued ([R27]'s shape), confirmed with the true fingerprint.
    [$orderR1i, $lineR1i] = $makeOrder('r1i', 1);
    $sourceR1i = $issueWithBuyer($orderR1i, $lineR1i, 1, $salesAlias, $salesSeries, $fullBuyer);
    $fingerprintR1i = VoidAndReplace::propose((int) $sourceR1i->id, $super)->fingerprint;
    $amendR1 = static function ($event): void {
        $draft = $event->getDraft();

        if ((int) ($draft['id_replaces'] ?? 0) > 0) {
            $draft['buyer_name'] = 'Amended By A Listener [CA-r1]';
            $event->updateDraft($draft);
        }
    };
    $app->getDispatcher()->addListener('onDocumentBeforeIssue', $amendR1);
    $state['listeners'][] = ['onDocumentBeforeIssue', $amendR1];
    $beforeI = $writtenR1($orderR1i, (int) $sourceR1i->id);
    $bannerI = $bannerOf($replaceBanner($orderR1i, $sourceR1i, $fingerprintR1i), (int) $sourceR1i->id);
    $app->getDispatcher()->removeListener('onDocumentBeforeIssue', $amendR1);

    $check('[CA-r1] (b) (d) (e) (f) (g) (i) ★ a Replace refused because its document is not issued, is still corrected, was refunded, sits in a corrupt chain, has nothing left to replace, or did not land as previewed shows staff the plain sentence naming the document, escaped (seen once on the "&" number of (g)) and alone, and writes nothing',
        [
            'observed'    => [
                str_contains((string) $sourceR1g->number_formatted, '&'),
                str_contains(implode('', $bannerG[1]), htmlspecialchars((string) $sourceR1g->number_formatted, ENT_QUOTES, 'UTF-8')),
                str_contains(implode('', $bannerG[1]), '&amp;amp;'),
            ],
            'not_issued'  => [$bannerB, $writtenR1($orderC, (int) $sourceC->id)],
            'correctives' => [$bannerD, $writtenR1($orderD, (int) $sourceD->id)],
            'refunded'    => [$bannerE, $writtenR1($orderG, (int) $noteG->id)],
            'chain'       => [$bannerF, $afterF],
            'nothing'     => [$bannerG, $writtenR1($orderR1g, (int) $sourceR1g->id)],
            'landed'      => [$bannerI, $writtenR1($orderR1i, (int) $sourceR1i->id)],
        ],
        [
            'observed'    => [true, true, false],
            'not_issued'  => [$escapedR1('COM_ALFA_REPLACEMENT_REFUSED_NOT_ISSUED', (string) $sourceC->number_formatted), $beforeB],
            'correctives' => [$escapedR1('COM_ALFA_REPLACEMENT_REFUSED_CORRECTIVES', (string) $sourceD->number_formatted, (string) $noteD->number_formatted), $beforeD],
            'refunded'    => [$escapedR1('COM_ALFA_REPLACEMENT_REFUSED_REFUND_SETTLED', (string) $noteG->number_formatted), $beforeE],
            'chain'       => [$escapedR1('COM_ALFA_REPLACEMENT_REFUSED_CORRUPT_CHAIN', (string) $sourceR1f->number_formatted), $beforeF],
            'nothing'     => [$escapedR1('COM_ALFA_REPLACEMENT_REFUSED_NOTHING_LEFT', (string) $sourceR1g->number_formatted), $beforeG],
            'landed'      => [$escapedR1('COM_ALFA_REPLACEMENT_REFUSED_NOT_AS_PREVIEWED', (string) $sourceR1i->number_formatted), $beforeI],
        ]);

    // (h) A preview the issuer refuses in operator words keeps them: the
    // replacement drafted with a fee line that bills no order charge.
    // (h2) One it refuses without them is told in the replacement's own
    // sentence: the draft names another order's line.
    [$orderR1h, $lineR1h] = $makeOrder('r1h', 1);
    $sourceR1h = $issueWithBuyer($orderR1h, $lineR1h, 1, $salesAlias, $salesSeries, $invoiceBuyer);
    $draftR1h = static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $sourceR1h->id));
    $beforeH = $writtenR1($orderR1h, (int) $sourceR1h->id);
    $keyedH = $replaceRefusal(static fn () => DocumentIssuer::replace(
        (int) $sourceR1h->id, 'void replace suite: [CA-r1] (h)',
        static function () use ($draftR1h): ?array {
            $draft = $draftR1h();
            $draft['lines'][] = [
                'line_type' => DocumentHelper::LINE_FEE, 'id_order_item' => null, 'name' => 'Void replace [CA-r1] fee',
                'quantity' => 1, 'unit_price_tax_excl' => 1.00, 'unit_price_tax_incl' => 1.00, 'tax_rate' => 0.0,
                'total_tax_excl' => 1.00, 'total_tax_incl' => 1.00,
            ];

            return $draft;
        },
        str_repeat('0', 64), $superId,
    ));
    $keylessH = $replaceRefusal(static fn () => DocumentIssuer::replace(
        (int) $sourceR1h->id, 'void replace suite: [CA-r1] (h2)',
        static function () use ($draftR1h, $lineD): ?array {
            $draft = $draftR1h();
            $draft['lines'][0]['id_order_item'] = $lineD;

            return $draft;
        },
        str_repeat('0', 64), $superId,
    ));

    // (k) No reason; (l) inside an issuing envelope, and inside another Void &
    // Replace; (n) the preview of a replacement of a voided document.
    $reasonK = $replaceRefusal(static fn () => DocumentIssuer::replace((int) $sourceR1h->id, '   ', $draftR1h, str_repeat('0', 64), $superId));
    $envelopedL = $replaceRefusal(static fn () => DocumentIssuer::envelope(
        work: static fn () => DocumentIssuer::replace((int) $sourceR1h->id, 'void replace suite: [CA-r1] (l)', $draftR1h, str_repeat('0', 64), $superId),
    ));
    $nestedL = $replaceRefusal(static fn () => DocumentIssuer::replace(
        (int) $sourceR1h->id, 'void replace suite: [CA-r1] (l2)',
        static fn (): ?array => DocumentIssuer::replace((int) $sourceR1h->id, 'void replace suite: [CA-r1] (l2) inner', $draftR1h, str_repeat('0', 64), $superId),
        str_repeat('0', 64), $superId,
    ));
    $previewN = $replaceRefusal(static fn () => DocumentIssuer::previewReplacement(
        (int) $sourceC->id,
        static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $sourceC->id)),
    ));

    $check('[CA-r1] (h) (h2) (k) (l) (n) ★ the issuer\'s own refusals of a replacement read in plain words: a keyed preview refusal keeps its sentence, a keyless one gets the replacement\'s, and a missing reason, a nested act and the preview of a voided document each get theirs; nothing is written',
        [
            'keyed'     => $keyedH,
            'keyless'   => $keylessH,
            'reason'    => $reasonK,
            'enveloped' => $envelopedL,
            'nested'    => $nestedL,
            'voided'    => $previewN,
            'written'   => [$writtenR1($orderR1h, (int) $sourceR1h->id), $writtenR1($orderC, (int) $sourceC->id)],
        ],
        [
            'keyed'     => $plainR1('COM_ALFA_DOCUMENTS_REFUSED_CHARGE_NO_SOURCE', 2, 'Void replace [CA-r1] fee'),
            'keyless'   => $plainR1('COM_ALFA_REPLACEMENT_REFUSED_PREVIEW', (string) $sourceR1h->number_formatted),
            'reason'    => $plainR1('COM_ALFA_DOCUMENTS_VOID_NEEDS_REASON'),
            'enveloped' => $plainR1('COM_ALFA_REPLACEMENT_REFUSED_NESTED'),
            'nested'    => $plainR1('COM_ALFA_REPLACEMENT_REFUSED_NESTED'),
            'voided'    => $plainR1('COM_ALFA_REPLACEMENT_REFUSED_NOT_ISSUED', (string) $sourceC->number_formatted),
            'written'   => [$beforeH, $beforeB],
        ]);

    // ── [R46] the correction modal's Issue is bound to its preview ─────────
    // The controller half of the preview binding (money#4): the order changes
    // between the modal and the click, so the posted fingerprint no longer
    // matches and nothing is issued; the fresh preview's fingerprint issues.
    [$orderK24, $lineK24] = $makeOrder('k24', 2);
    $issueWithBuyer($orderK24, $lineK24, 1, $salesAlias, $salesSeries, $invoiceBuyer);
    $staleFingerprint = (string) (IncrementalCorrection::propose($orderK24, 0, $super)->fingerprint ?? '');
    $setQuantity($lineK24, 3);
    $nextK24 = $seriesNext($salesSeries);
    $staleIssue = $post('issueCorrection', ['id_order' => (string) $orderK24, 'id_source' => '0', 'fingerprint' => $staleFingerprint]);
    $afterStale = [$documentsOf($orderK24), $seriesNext($salesSeries)];
    $freshFingerprint = (string) (IncrementalCorrection::propose($orderK24, 0, $super)->fingerprint ?? '');
    $freshIssue = $post('issueCorrection', ['id_order' => (string) $orderK24, 'id_source' => '0', 'fingerprint' => $freshFingerprint]);
    $issuedK24 = (array) $oracle->setQuery(
        "SELECT total_tax_incl FROM `{$p}alfa_documents` WHERE id_order = {$orderK24} ORDER BY id"
    )->loadColumn();

    $check('[R46] ★ the correction modal\'s Issue issues only what was previewed: a fingerprint from before the order changed is refused through the controller with nothing issued and the modal redisplayed, and the fresh preview\'s fingerprint issues exactly the two units now owed',
        [
            'non_vacuous' => [$staleFingerprint !== '', $freshFingerprint !== '', $staleFingerprint !== $freshFingerprint],
            'stale'       => [
                $staleIssue['success'],
                (bool) array_filter($staleIssue['errors'], static fn (string $m): bool => str_contains($m, Text::_('COM_ALFA_CORRECTION_REASON_PREVIEW_CHANGED'))),
                str_contains($staleIssue['redirect'], 'layout=edit_correction'),
            ],
            'unchanged'   => $afterStale,
            'fresh'       => [$freshIssue['errors'], \count($freshIssue['success'])],
            'issued'      => array_map($minor, $issuedK24),
            'series'      => $seriesNext($salesSeries),
        ],
        [
            'non_vacuous' => [true, true, true],
            'stale'       => [[], true, true],
            'unchanged'   => [1, $nextK24],
            'fresh'       => [[], 1],
            'issued'      => [1240, 2480],
            'series'      => $nextK24 + 1,
        ]);

    foreach ((array) $oracle->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_order IN ({$orderK22}, {$orderK24})")->loadColumn() as $made) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $made);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // L — a replacement chain of any depth, derived by traversal
    // ═══════════════════════════════════════════════════════════════════════
    // 2026-09-24: twelve members, eleven replacements — past both example
    // limits the owner named (5 and 10); a chain of five could not tell "no
    // limit" from either. replacedBy() is gone (it had no product caller): the
    // successors are read from replacementChain() itself.
    [$orderL, $lineL] = $makeOrder('l', 3);
    $chainIds = [(int) $issueWithBuyer($orderL, $lineL, 3, $salesAlias, $salesSeries, $invoiceBuyer)->id];
    $stepsOffered = [];

    for ($step = 1; $step <= 11; $step++) {
        $head = (int) end($chainIds);
        $proposal = VoidAndReplace::propose($head, $super);
        $stepsOffered[] = $proposal->available;
        [$next, $why] = $attempt(static fn () => VoidAndReplace::execute($head, "void replace suite: chain step {$step}", $proposal->fingerprint, $super));

        if (!$next) {
            echo "  DIAG chain step {$step} refused: {$why}\n";

            break;
        }

        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $next->id);
        $chainIds[] = (int) $next->id;
    }

    $chainRead = static function (int $documentId) use ($attempt): array|string {
        [$chain, $error] = $attempt(static fn () => DocumentHelper::replacementChain($documentId));

        return $chain ? [
            'members' => $chain->members, 'root' => $chain->root, 'head' => $chain->head,
            'live' => $chain->live, 'anomalies' => $chain->anomalies,
        ] : $error;
    };

    $headL = (int) end($chainIds);
    $expectedChain = ['members' => $chainIds, 'root' => $chainIds[0], 'head' => $headL, 'live' => $headL, 'anomalies' => []];
    [$middle, $middleError] = $attempt(static fn () => DocumentHelper::replacementChain($chainIds[5] ?? 0));
    $link = static fn (int $k): int => $chainIds[$k] ?? -1;

    $check('[R30] ★ a chain of TWELVE — A replaced by R1, R1 by R2, … R10 by R11, past both example limits of 5 and 10 — every step offered and carried out; read from ANY member (root, middle, head) it is the same chain, only R11 live and the rest voided',
        [
            'steps'       => $stepsOffered,
            'length'      => \count($chainIds),
            'provenance'  => array_map(static fn (int $id): int => (int) $oracle->setQuery("SELECT COALESCE(id_replaces, 0) FROM `{$p}alfa_documents` WHERE id = {$id}")->loadResult(), $chainIds),
            'statuses'    => array_map($status, $chainIds),
            'read_from'   => array_map($chainRead, $chainIds),
            'nearest'     => $middle ? [$middle->predecessors, $middle->successors] : $middleError,
            'successor'   => array_map(static fn (int $id): int => DocumentHelper::replacementChain($id)->successors[0] ?? 0, $chainIds),
        ],
        [
            'steps'       => array_fill(0, 11, true),
            'length'      => 12,
            'provenance'  => array_merge([0], array_map($link, range(0, 10))),
            'statuses'    => array_merge(array_fill(0, 11, DocumentHelper::STATUS_VOIDED), [DocumentHelper::STATUS_ISSUED]),
            'read_from'   => array_fill(0, 12, $expectedChain),
            'nearest'     => [array_map($link, [4, 3, 2, 1, 0]), array_map($link, [6, 7, 8, 9, 10, 11])],
            'successor'   => array_merge(array_map($link, range(1, 11)), [0]),
        ]);

    // ── [R31] a corrupt CYCLE, made by raw UPDATE on these disposable rows ──
    $rootL = $chainIds[0];
    $fingerprintHead = VoidAndReplace::propose($headL, $super)->fingerprint;
    $countersL = [$seriesNext($salesSeries)];
    $documentsL = $documentsOf($orderL);

    /**
     * What the strategy, the screen and the issuer each say about replacing the head, and what it cost.
     *
     * 2026-09-24: the strategy engine memoises a chain per document for the
     * request (review finding integration#5). A raw UPDATE here is an
     * out-of-band write, as another request's or a repair's would be, so the
     * verdict is asked the way a fresh request asks it: the memo is cleared
     * first, as a repair must. The strategy's detail must now name the kind
     * too, so a stale memo can never pass for the right answer.
     */
    $corruptVerdict = static function () use ($attempt, $headL, $super, $superId, $fingerprintHead, $chainIds): array {
        $fresh = $attempt(static fn () => CorrectionStrategies::clearCache())[1];
        $started = hrtime(true);
        [$chain, $error] = $attempt(static fn () => DocumentHelper::replacementChain($headL));
        $elapsed = (hrtime(true) - $started) / 1e6;
        $strategy = CorrectionStrategies::forDocument($headL, $super)[CorrectionStrategies::VOID_AND_REPLACE];
        $screen = VoidAndReplace::propose($headL, $super)->reason;
        [$made, $issuer] = $attempt(static fn () => DocumentIssuer::replace(
            $headL, 'void replace suite: corrupt chain',
            static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById($headL)),
            $fingerprintHead, $superId,
        ));

        return [
            'fresh'     => $fresh,
            'chain'     => $chain ? [\count($chain->members) <= \count($chainIds) + 1, array_values(array_unique(array_column($chain->anomalies, 'kind')))] : $error,
            'anomalies' => $chain ? $chain->anomalies : $error,
            'bounded'   => $elapsed < 5000.0,
            'strategy'  => [$strategy->available, $strategy->reason],
            'detail'    => $strategy->detail,
            'screen'    => $screen,
            'issuer'    => $issuer,
            'made'      => $made ? (int) $made->id : 0,
        ];
    };

    $db->setQuery("UPDATE `{$p}alfa_documents` SET id_replaces = {$headL} WHERE id = {$rootL}")->execute();
    $cycle = $corruptVerdict();

    if ($cycle['made'] > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $cycle['made']);
    }

    $check('[R31] ★ a corrupt CYCLE (A made to replace R11): the reader returns in bounded time naming it, Void & Replace is refused by the strategy AND by the issuer, and nothing is written',
        [
            'fresh'    => $cycle['fresh'],
            'chain'    => $cycle['chain'],
            'bounded'  => $cycle['bounded'],
            'strategy' => $cycle['strategy'],
            'detail'   => str_contains($cycle['detail'], 'cycle at #'),
            'screen'   => $cycle['screen'],
            'issuer'   => str_contains($cycle['issuer'], 'cycle'),
            'written'  => [$status($headL), $documentsOf($orderL), [$seriesNext($salesSeries)]],
        ],
        [
            'fresh'    => '',
            'chain'    => [true, ['cycle']],
            'bounded'  => true,
            'strategy' => [false, 'corrupt_chain'],
            'detail'   => true,
            'screen'   => 'corrupt_chain',
            'issuer'   => true,
            'written'  => [DocumentHelper::STATUS_ISSUED, $documentsL, $countersL],
        ]);

    // ── [R32] a SELF-LOOP on the live head, the cycle repaired first ───────
    $db->setQuery("UPDATE `{$p}alfa_documents` SET id_replaces = NULL WHERE id = {$rootL}")->execute();
    $db->setQuery("UPDATE `{$p}alfa_documents` SET id_replaces = {$headL} WHERE id = {$headL}")->execute();
    $documentsL = $documentsOf($orderL);
    $loop = $corruptVerdict();

    if ($loop['made'] > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $loop['made']);
    }

    $check('[R32] ★ a corrupt SELF-LOOP (R11 made to replace itself): the reader returns in bounded time naming it, Void & Replace is refused by the strategy AND by the issuer, and nothing is written',
        [
            'fresh'    => $loop['fresh'],
            'chain'    => \is_array($loop['chain']) ? [$loop['chain'][0], \in_array('self_loop', $loop['chain'][1], true)] : $loop['chain'],
            'bounded'  => $loop['bounded'],
            'strategy' => $loop['strategy'],
            'detail'   => str_contains($loop['detail'], 'self_loop at #'),
            'screen'   => $loop['screen'],
            'issuer'   => str_contains($loop['issuer'], 'self_loop'),
            'written'  => [$status($headL), $documentsOf($orderL), [$seriesNext($salesSeries)]],
        ],
        [
            'fresh'    => '',
            'chain'    => [true, true],
            'bounded'  => true,
            'strategy' => [false, 'corrupt_chain'],
            'detail'   => true,
            'screen'   => 'corrupt_chain',
            'issuer'   => true,
            'written'  => [DocumentHelper::STATUS_ISSUED, $documentsL, $countersL],
        ]);

    // ── [R31b]–[R31f] every other anomaly kind, one at a time ───────────────
    // On the same disposable chain, each made by a raw UPDATE and repaired
    // before the next, as [R31] and [R32] do. The self-loop is repaired first.
    $db->setQuery("UPDATE `{$p}alfa_documents` SET id_replaces = " . $link(10) . " WHERE id = {$headL}")->execute();
    $repaired = static fn (): array => DocumentHelper::replacementChain($headL)->anomalies;

    /** One anomaly: corrupt, read the verdict, repair, and state what each side said. */
    $anomalyArm = static function (string $label, string $kind, int $at, string $corrupt, string $repair)
    use ($db, $check, $corruptVerdict, $repaired, $status, $documentsOf, $seriesNext, $headL, $orderL, $salesSeries, &$state): void {
        $before = [$repaired(), $documentsOf($orderL), $seriesNext($salesSeries)];
        $db->setQuery($corrupt)->execute();
        $verdict = $corruptVerdict();
        $db->setQuery($repair)->execute();

        if ($verdict['made'] > 0) {
            $state['documents'][] = FixtureIds::id('alfa_documents', $verdict['made']);
        }

        $check($label,
            [
                'clean_before' => $before[0],
                'fresh'        => $verdict['fresh'],
                'anomalies'    => $verdict['anomalies'],
                'chain'        => $verdict['chain'],
                'bounded'      => $verdict['bounded'],
                'strategy'     => $verdict['strategy'],
                'detail'       => str_contains($verdict['detail'], "{$kind} at #{$at}"),
                'screen'       => $verdict['screen'],
                'issuer'       => str_contains($verdict['issuer'], "{$kind} at #{$at}"),
                'written'      => [$status($headL), $documentsOf($orderL), $seriesNext($salesSeries)],
                'repaired'     => $repaired(),
            ],
            [
                'clean_before' => [],
                'fresh'        => '',
                'anomalies'    => [['kind' => $kind, 'at' => $at]],
                'chain'        => [true, [$kind]],
                'bounded'      => true,
                'strategy'     => [false, 'corrupt_chain'],
                'detail'       => true,
                'screen'       => 'corrupt_chain',
                'issuer'       => true,
                'written'      => [DocumentHelper::STATUS_ISSUED, $before[1], $before[2]],
                'repaired'     => [],
            ]);
    };

    $documentsTable = "`{$p}alfa_documents`";

    $anomalyArm(
        '[R31b] ★ a FORK (R5 made to name R3, which R4 already names): the reader names it at R3 in bounded time, Void & Replace of the head is refused by the strategy AND by the issuer, and nothing is written',
        'fork', $link(3),
        "UPDATE {$documentsTable} SET id_replaces = " . $link(3) . ' WHERE id = ' . $link(5),
        "UPDATE {$documentsTable} SET id_replaces = " . $link(4) . ' WHERE id = ' . $link(5),
    );

    $missingId = (int) $oracle->setQuery("SELECT COALESCE(MAX(id), 0) + 1000000 FROM {$documentsTable}")->loadResult();

    $anomalyArm(
        '[R31c] ★ a DANGLING link (A made to name a document that does not exist): named at A in bounded time, refused by the strategy AND by the issuer, and nothing is written',
        'dangling', $link(0),
        "UPDATE {$documentsTable} SET id_replaces = {$missingId} WHERE id = " . $link(0),
        "UPDATE {$documentsTable} SET id_replaces = NULL WHERE id = " . $link(0),
    );

    $anomalyArm(
        '[R31d] ★ a link into ANOTHER ORDER (A made to name a document of another fixture order): named foreign at A in bounded time, refused by the strategy AND by the issuer, and nothing is written',
        'foreign_order', $link(0),
        "UPDATE {$documentsTable} SET id_replaces = " . (int) $sourceK1->id . ' WHERE id = ' . $link(0),
        "UPDATE {$documentsTable} SET id_replaces = NULL WHERE id = " . $link(0),
    );

    $anomalyArm(
        '[R31e] ★ a TYPE MISMATCH (A given another type than R1 that replaced it): named at R1 in bounded time, refused by the strategy AND by the issuer, and nothing is written',
        'type_mismatch', $link(1),
        "UPDATE {$documentsTable} SET doc_type = " . $db->quote($taxAlias) . ' WHERE id = ' . $link(0),
        "UPDATE {$documentsTable} SET doc_type = " . $db->quote($salesAlias) . ' WHERE id = ' . $link(0),
    );

    // A document of the same order and type, issued AFTER the chain, for A to
    // name: a link that points forward and closes no cycle.
    $setQuantity($lineL, 4);
    $laterL = (int) $issueWithBuyer($orderL, $lineL, 1, $salesAlias, $salesSeries, $invoiceBuyer)->id;

    $anomalyArm(
        '[R31f] ★ a NON-MONOTONIC link (A made to name a document issued after it): named at A in bounded time, refused by the strategy AND by the issuer, and nothing is written',
        'non_monotonic', $link(0),
        "UPDATE {$documentsTable} SET id_replaces = {$laterL} WHERE id = " . $link(0),
        "UPDATE {$documentsTable} SET id_replaces = NULL WHERE id = " . $link(0),
    );

    // ── [R33] one successor, ever: a withdrawn replacement still counts ────
    [$orderL2, $lineL2] = $makeOrder('l2', 2);
    $sourceL2 = $issueWithBuyer($orderL2, $lineL2, 2, $salesAlias, $salesSeries, $invoiceBuyer);
    $proposalL2 = VoidAndReplace::propose((int) $sourceL2->id, $super);
    [$replacementL2, $errL2] = $attempt(static fn () => VoidAndReplace::execute((int) $sourceL2->id, 'void replace suite: to be withdrawn', $proposalL2->fingerprint, $super));
    $withdrawnId = $replacementL2 ? (int) $replacementL2->id : 0;

    if ($withdrawnId > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $withdrawnId);
        DocumentIssuer::void(documentId: $withdrawnId, reason: 'void replace suite: the replacement withdrawn');
    }

    $second = DocumentIssuer::preview([
        'doc_type' => $salesAlias, 'id_order' => $orderL2, 'id_series' => $salesSeries,
        'language' => $language, 'id_replaces' => (int) $sourceL2->id,
        'lines' => OrderItemLines::buildSalesLines(orderId: $orderL2, docType: $salesAlias,
            picks: [$lineL2 => ['selected' => 1, 'quantity' => 2]], language: $language),
    ]);

    $check('[R33] a document replaced once cannot take a second replacement even after the first was withdrawn by a plain void — the one-successor rule counts ANY successor — and the chain reads as withdrawn, with no live head',
        [
            'made'    => $withdrawnId > 0 ? $status($withdrawnId) : $errL2,
            'second'  => [$second->valid, str_contains($second->reason, 'already has a replacement')],
            'chain'   => $chainRead((int) $sourceL2->id),
        ],
        [
            'made'    => DocumentHelper::STATUS_VOIDED,
            'second'  => [false, true],
            'chain'   => ['members' => [(int) $sourceL2->id, $withdrawnId], 'root' => (int) $sourceL2->id, 'head' => $withdrawnId, 'live' => 0, 'anomalies' => []],
        ]);

    // ── [R33b] a double submit replaces once ─────────────────────────────────
    // The same confirmed preview posted twice, through the canonical workflow:
    // the second finds its source already voided and is refused under the
    // order lock, so no competing replacement can exist.
    [$orderL3, $lineL3] = $makeOrder('l3', 2);
    $sourceL3 = $issueWithBuyer($orderL3, $lineL3, 2, $salesAlias, $salesSeries, $invoiceBuyer);
    $proposalL3 = VoidAndReplace::propose((int) $sourceL3->id, $super);
    $nextL3 = $seriesNext($salesSeries);
    [$firstL3, $firstErrL3] = $attempt(static fn () => VoidAndReplace::execute((int) $sourceL3->id, 'void replace suite: submitted once', $proposalL3->fingerprint, $super));
    [$secondL3, $secondErrL3] = $attempt(static fn () => VoidAndReplace::execute((int) $sourceL3->id, 'void replace suite: submitted twice', $proposalL3->fingerprint, $super));

    foreach ([$firstL3, $secondL3] as $made) {
        if ($made) {
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $made->id);
        }
    }

    $check('[R33b] ★ a double submit — execute() twice with the same confirmed fingerprint — replaces once: the second is refused because the source is no longer issued, the source keeps exactly one successor, and the fixture series moved by one',
        [
            'first'      => $firstL3 ? [$status((int) $firstL3->id), (int) $firstL3->id_replaces] : $firstErrL3,
            'second'     => [$secondL3 === null, str_contains($secondErrL3, 'not issued')],
            'successors' => $successorsOf((int) $sourceL3->id),
            'chain'      => $firstL3 ? DocumentHelper::replacementChain((int) $sourceL3->id)->members : [],
            'series'     => $seriesNext($salesSeries),
        ],
        [
            'first'      => [DocumentHelper::STATUS_ISSUED, (int) $sourceL3->id],
            'second'     => [true, true],
            'successors' => 1,
            'chain'      => [(int) $sourceL3->id, $firstL3 ? (int) $firstL3->id : -1],
            'series'     => $nextL3 + 1,
        ]);

    // ═══════════════════════════════════════════════════════════════════════
    // R — a CHARGE alone is something to replace; nothing left is refused
    // ═══════════════════════════════════════════════════════════════════════
    /** One parcel of shipping, 5.00 net / 6.20 gross, on an order. */
    $withShipping = static function (int $orderId) use ($db, $p): int {
        $parcel = (object) [
            'id_order' => $orderId, 'id_shipment_method' => 0, 'shipment_method_name' => 'Courier',
            'shipment_method_type' => '',
            'id_currency' => (int) $db->setQuery("SELECT id_currency FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadResult(),
            'shipping_cost_tax_excl' => 5.00, 'shipping_cost_tax_incl' => 6.20,
            // 2026-10-09 (SHIPPING-VAT, owner ruling pass2::MONEY-11): a taxed parcel states the VAT rate it was taxed at;
            // the rate is the one this pair always meant (read back from it before rates were frozen), so every figure is unchanged.
            'shipping_tax_rate' => 24.0,
            'added' => gmdate('Y-m-d H:i:s'), 'status' => 'pending',
        ];
        $db->insertObject('#__alfa_order_shipments', $parcel, 'id');

        return (int) $parcel->id;
    };

    /** A fixture sales document of exactly these item and charge picks, through the one assembler. */
    $issuePicked = static function (int $orderId, array $picks, array $chargePicks) use ($language, $salesAlias, $salesSeries, $run, &$state): object {
        $document = DocumentIssuer::issue([
            'doc_type' => $salesAlias, 'id_order' => $orderId, 'id_series' => $salesSeries, 'language' => $language,
            'buyer_name' => 'Charge Buyer ' . $run,
            'lines' => DocumentDraft::lines(
                orderId: $orderId, docType: $salesAlias, picks: $picks, chargePicks: $chargePicks, correctsId: 0, language: $language,
            ),
        ], true, false);
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $document->id);

        return $document;
    };

    $linesOf = static fn (int $documentId): array => array_map(
        static fn (array $l): array => [(string) $l['line_type'], (int) $l['id_source'], $minor($l['total_tax_incl'])],
        (array) $oracle->setQuery(
            "SELECT line_type, COALESCE(id_source, 0) AS id_source, total_tax_incl FROM `{$p}alfa_document_items` WHERE id_document = {$documentId} ORDER BY id"
        )->loadAssocList(),
    );

    // S covered only the shipping; V, which survives, covers every unit.
    [$orderR1, $lineR1] = $makeOrder('r1', 2);
    $shipR1 = $withShipping($orderR1);
    $shippingOnly = $issuePicked($orderR1, [], ['shipping' => [$shipR1]]);
    $goodsR1 = $issuePicked($orderR1, [$lineR1 => ['selected' => 1, 'quantity' => 2]], []);
    $proposalR1 = VoidAndReplace::propose((int) $shippingOnly->id, $super);
    [$replacementR1, $errR1] = $attempt(static fn () => VoidAndReplace::execute((int) $shippingOnly->id, 'void replace suite: shipping only', $proposalR1->fingerprint, $super));

    if ($replacementR1) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $replacementR1->id);
    }

    // S2 covered one unit; V2 covers the other unit AND the shipping; the order
    // then holds one unit. Released, S2 leaves no item and no charge to cover.
    [$orderR2, $lineR2] = $makeOrder('r2', 2);
    $shipR2 = $withShipping($orderR2);
    $coveredR2 = $issuePicked($orderR2, [$lineR2 => ['selected' => 1, 'quantity' => 1]], []);
    $issuePicked($orderR2, [$lineR2 => ['selected' => 1, 'quantity' => 1]], ['shipping' => [$shipR2]]);
    $setQuantity($lineR2, 1);
    $documentsR2 = $documentsOf($orderR2);
    $countersR2 = [$seriesNext($salesSeries)];
    $proposalR2 = VoidAndReplace::propose((int) $coveredR2->id, $super);
    [$madeR2, $forcedR2] = $attempt(static fn () => DocumentIssuer::replace(
        (int) $coveredR2->id, 'void replace suite: nothing left',
        static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $coveredR2->id)),
        str_repeat('0', 64), $superId,
    ));

    if ($madeR2) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $madeR2->id);
    }

    $check('[R38] ★ a charge alone is a replacement target: a shipping-only invoice whose goods are all covered by a surviving invoice is replaced by a shipping-only replacement of exactly that charge; where what survives covers every item AND charge there is nothing to replace — on the screen and at the issuer — and nothing changes',
        [
            'charge_only' => [
                $proposalR1->available, $proposalR1->reason,
                $proposalR1->preview ? array_map(static fn ($l): array => [(string) $l->line_type, (int) $l->id_source, $minor($l->total_tax_incl)], $proposalR1->preview->lines) : [],
            ],
            'landed'      => $replacementR1 ? $linesOf((int) $replacementR1->id) : $errR1,
            'statuses'    => [$status((int) $shippingOnly->id), $status((int) $goodsR1->id), $replacementR1 ? $status((int) $replacementR1->id) : 0],
            'no_target'   => [
                $proposalR2->reason, str_contains($forcedR2, 'nothing left to replace'),
                $status((int) $coveredR2->id), $successorsOf((int) $coveredR2->id), $documentsOf($orderR2), [$seriesNext($salesSeries)],
            ],
        ],
        [
            'charge_only' => [true, '', [[DocumentHelper::LINE_SHIPPING, $shipR1, 620]]],
            'landed'      => [[DocumentHelper::LINE_SHIPPING, $shipR1, 620]],
            'statuses'    => [DocumentHelper::STATUS_VOIDED, DocumentHelper::STATUS_ISSUED, DocumentHelper::STATUS_ISSUED],
            'no_target'   => [VoidAndReplace::REASON_NO_REPLACEMENT_TARGET, true, DocumentHelper::STATUS_ISSUED, 0, $documentsR2, $countersR2],
        ]);

    // ── [R43] charges that net to nothing are no replacement target ─────────
    // A free-shipping invoice (a 12,40 parcel and a 12,40 shipping rule), a
    // one-unit note on the stock-free credit type, the order back to four
    // units, then the parcel cut to 6,20: released, the note leaves only the
    // shipping cut, and the discount the order no longer applies absorbs it
    // whole. A replacement of that would total 0,00 and burn a number.
    [$orderR3, $lineR3] = $makeOrder('r3', 4);
    $shipR3 = $addParcel($orderR3, 'Courier', 10.00, 12.40);
    $ruleR3 = $addShippingRule($orderR3, 10.00, 2.40, 12.40);
    $invoiceR3 = $issuePicked($orderR3, [$lineR3 => ['selected' => 1, 'quantity' => 4]], ['shipping' => [$shipR3], 'fees' => [], 'rules' => [$ruleR3]]);
    $setQuantity($lineR3, 3);
    // Its corrected invoice's frozen buyer (owner ruling 3, re-authored 2026-09-24).
    $noteR3 = DocumentIssuer::issue([
        'doc_type' => $creditAlias, 'id_order' => $orderR3, 'id_series' => $creditSeries, 'id_corrects' => (int) $invoiceR3->id, 'language' => $language,
        'lines' => OrderItemLines::buildCreditLines(correctsId: (int) $invoiceR3->id,
            picks: [$lineR3 => ['selected' => 1, 'quantity' => 1]]),
    ] + DocumentIssuer::frozenBuyer($invoiceR3), true, false);
    $state['documents'][] = FixtureIds::id('alfa_documents', (int) $noteR3->id);
    $setQuantity($lineR3, 4);
    $setShipping($shipR3, 5.00, 6.20);
    $documentsR3 = $documentsOf($orderR3);
    $creditNextR3 = $seriesNext($creditSeries);
    $proposalR3 = VoidAndReplace::propose((int) $noteR3->id, $super);
    [$madeR3, $forcedR3] = $attempt(static fn () => DocumentIssuer::replace(
        (int) $noteR3->id, 'void replace suite: zero-total target',
        static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $noteR3->id)),
        str_repeat('0', 64), $superId,
    ));

    if ($madeR3) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $madeR3->id);
    }

    $check('[R43] ★ a note whose release leaves only a shipping cut the free-shipping discount absorbs whole has NO replacement target — the screen answers no_replacement_target, the issuer finds nothing left, and nothing is written',
        [
            'non_vacuous' => [$minor($invoiceR3->total_tax_incl), $minor($noteR3->total_tax_incl), OrderChargeLines::chargeDrift($orderR3)->offset],
            'screen'      => [$proposalR3->available, $proposalR3->reason, $proposalR3->preview === null],
            'issuer'      => str_contains($forcedR3, 'nothing left to replace'),
            'written'     => [$status((int) $noteR3->id), $successorsOf((int) $noteR3->id), $documentsOf($orderR3), $seriesNext($creditSeries)],
        ],
        [
            'non_vacuous' => [4960, 1240, true],
            'screen'      => [false, VoidAndReplace::REASON_NO_REPLACEMENT_TARGET, true],
            'issuer'      => true,
            'written'     => [DocumentHelper::STATUS_ISSUED, 0, $documentsR3, $creditNextR3],
        ]);

    // ── [CA-b8] a 0,00 quantity correction is replaced by one (w14-zero C) ──
    // FX-C11, on the stock-free credit type: two free units invoiced, the order
    // cut to one, and a one-unit 0,00 note of that line issued by hand (the
    // issuer has no zero rule). Released, the note leaves one unit the order
    // no longer holds: its replacement is a 0,00 note carrying that unit. The
    // order line's quantity is cut by statement with its totals kept at 0,00;
    // $setQuantity would re-price it at 12,40. The note's lines come through
    // DocumentDraft::lines(), the one assembler, with no charge picked
    // (2026-09-25, review: the item builder is reached only through it once
    // credit lines are read from the corrected document).
    try {
        [$orderB8, $lineB8] = $makeOrder('b8', 2);
        $db->setQuery(
            "UPDATE `{$p}alfa_order_items`
                SET unit_price_tax_excl = 0, unit_price_tax_incl = 0, total_price_tax_excl = 0, total_price_tax_incl = 0,
                    original_product_price = 0
              WHERE id = {$lineB8}"
        )->execute();
        $invoiceB8 = $issuePicked($orderB8, [$lineB8 => ['selected' => 1, 'quantity' => 2]], ['shipping' => [], 'fees' => [], 'rules' => []]);
        $db->setQuery("UPDATE `{$p}alfa_order_items` SET quantity = 1 WHERE id = {$lineB8}")->execute();
        $noteB8 = DocumentIssuer::issue([
            'doc_type' => $creditAlias, 'id_order' => $orderB8, 'id_series' => $creditSeries, 'id_corrects' => (int) $invoiceB8->id,
            'lines' => DocumentDraft::lines(
                orderId: $orderB8, docType: $creditAlias, picks: [$lineB8 => ['selected' => 1, 'quantity' => 1]],
                chargePicks: OrderChargeLines::manualCreditPicks(correctsId: (int) $invoiceB8->id, posted: []),
                correctsId: (int) $invoiceB8->id, language: $language,
            ),
        ] + DocumentIssuer::frozenBuyer($invoiceB8), true, false);
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $noteB8->id);

        $proposalB8 = VoidAndReplace::propose((int) $noteB8->id, $super);
        [$replacementB8, $errB8] = $proposalB8->available
            ? $attempt(static fn () => VoidAndReplace::execute((int) $noteB8->id, 'void replace suite: [CA-b8] quantity correction', $proposalB8->fingerprint, $super))
            : [null, 'not offered: ' . $proposalB8->reason . ' ' . $proposalB8->detail];

        if ($replacementB8) {
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $replacementB8->id);
        }

        /** Item lines as [quantity, incl, excl, tax] in minor units, from preview or committed rows alike. */
        $itemLinesB8 = static fn (array $lines): array => array_values(array_map(
            static fn (object $l): array => [(float) $l->quantity, $minor($l->total_tax_incl), $minor($l->total_tax_excl), $minor($l->tax_amount)],
            array_filter($lines, static fn (object $l): bool => (string) $l->line_type === DocumentHelper::LINE_ITEM),
        ));
        $driftB8 = IncrementalCorrection::lineDrift($orderB8);

        $check('[CA-b8] a 0,00 note of a unit the order no longer holds is offered Void & Replace, and replaced by a 0,00 note carrying that one unit: the source is voided and no drift is left',
            [
                'non_vacuous' => [$minor($invoiceB8->total_tax_incl), $minor($noteB8->total_tax_incl)],
                'offered'     => [$proposalB8->available, $proposalB8->reason, $proposalB8->preview ? $itemLinesB8($proposalB8->preview->lines) : null],
                'replacement' => $replacementB8 ? [
                    $itemLinesB8($oracle->setQuery("SELECT quantity, total_tax_incl, total_tax_excl, tax_amount, line_type FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $replacementB8->id)->loadObjectList() ?: []),
                    $minor($replacementB8->total_tax_incl),
                    (int) $replacementB8->id_replaces,
                ] : $errB8,
                'source'      => $status((int) $noteB8->id),
                'drift'       => $driftB8,
            ],
            [
                'non_vacuous' => [0, 0],
                'offered'     => [true, '', [[1.0, 0, 0, 0]]],
                'replacement' => [[[1.0, 0, 0, 0]], 0, (int) $noteB8->id],
                'source'      => DocumentHelper::STATUS_VOIDED,
                'drift'       => ['positive' => [], 'negative' => []],
            ]);
    } catch (\Throwable $e) {
        $fail++;
        echo '  FAIL [CA-b8] raised ', $e::class, ': ', $e->getMessage(), "\n";
    }

    // ── [R47] a replacement reads only the invoice its note corrects (FX-K2) ─
    // w14-credit-current-order-fallback A: L1 and a parcel on INV-A, L2 on
    // INV-B only, a charge-only credit X of INV-A's parcel, and L2 cut by one
    // unit. X's replacement corrects INV-A, which never carried L2.
    try {
        $addressK2 = (object) ['id_user' => 0, 'name' => "Void Replace k2 {$run}", 'email' => "voidreplace.k2.{$run}@example.test"];
        $db->insertObject('#__alfa_user_info', $addressK2, 'id');
        $state['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $addressK2->id);
        $madeK2 = OrderCreator::create(draft: [
            'id_user' => 0, 'customer_name' => (string) $addressK2->name, 'customer_email' => (string) $addressK2->email,
            'customer_is_guest' => 1, 'id_order_status' => $quietStatus,
            'id_address_delivery' => (int) $addressK2->id, 'id_address_invoice' => (int) $addressK2->id,
            'source' => 'admin', 'created_by' => 0, 'actor_name' => 'Void replace suite', 'deduct_stock' => false,
            'lines' => array_map(static fn (array $l): array => [
                'id_item' => $itemId, 'quantity' => $l[1],
                'name' => json_encode(['en_gb' => "Void replace k2 {$l[0]}"], JSON_UNESCAPED_UNICODE),
                'sku' => 'VR-K2-' . strtoupper($l[0]) . '-' . $run,
                'unit_price_tax_excl' => 10.00, 'unit_price_tax_incl' => 12.40,
                'total_price_tax_excl' => 10.00 * $l[1], 'total_price_tax_incl' => 12.40 * $l[1], 'tax_rate' => 24.0,
            ], [['l1', 1], ['l2', 2]]),
        ]);
        $orderK2 = (int) $madeK2->orderId;
        $state['orders'][] = FixtureIds::id('alfa_orders', $orderK2);
        [$lineK2a, $lineK2b] = array_map('intval', $madeK2->lineIds);
        $shipK2 = $addParcel($orderK2, 'Courier', 5.00, 6.20);
        $invoiceK2A = $issuePicked($orderK2, [$lineK2a => ['selected' => 1, 'quantity' => 1]], ['shipping' => [$shipK2], 'fees' => [], 'rules' => []]);
        $invoiceK2B = $issuePicked($orderK2, [$lineK2b => ['selected' => 1, 'quantity' => 2]], ['shipping' => [], 'fees' => [], 'rules' => []]);
        $noteK2 = DocumentIssuer::issue([
            'doc_type' => $creditAlias, 'id_order' => $orderK2, 'id_series' => $creditSeries, 'id_corrects' => (int) $invoiceK2A->id,
            'lines' => DocumentDraft::lines(
                orderId: $orderK2, docType: $creditAlias, picks: [],
                chargePicks: OrderChargeLines::manualCreditPicks(correctsId: (int) $invoiceK2A->id, posted: [
                    'shipping' => [(string) $shipK2], 'amounts' => ['shipping' => [(string) $shipK2 => '6.20']],
                ]),
                correctsId: (int) $invoiceK2A->id, language: $language,
            ),
        ] + DocumentIssuer::frozenBuyer($invoiceK2A), true, false);
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $noteK2->id);
        $setQuantity($lineK2b, 1);

        $builtK2 = DocumentIssuer::previewReplacement(
            (int) $noteK2->id,
            static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $noteK2->id)),
        );
        $l2Lines = \count(array_filter(
            (array) ($builtK2->draft['lines'] ?? []),
            static fn (array $line): bool => (int) ($line['id_order_item'] ?? 0) === $lineK2b,
        ));

        $check('[R47] ★ the replacement of a note that corrects INV-A carries no line for L2, which only INV-B charged — the drift on L2 is not credited against INV-A',
            [
                'non_vacuous' => [$minor($noteK2->total_tax_incl), IncrementalCorrection::lineDrift($orderK2)['negative']],
                'l2_lines'    => $l2Lines,
            ],
            [
                'non_vacuous' => [620, [$lineK2b => 1.0]],
                'l2_lines'    => 0,
            ]);
    } catch (\Throwable $e) {
        $fail++;
        echo '  FAIL [R47] raised ', $e::class, ': ', $e->getMessage(), "\n";
    }

    // ── [R48] a credit note that names no document it corrects ─────────────
    // Review 2026-09-25 (returns item 7, unit A fix pass): a credit note's
    // replacement takes its buyer from the document it corrects, and that
    // buyer is resolved before anything else is read from that document. So a
    // note that names none is refused with the buyer's named reason, on the
    // screen and in the act alike, never as "document #0 does not exist". The
    // note is issued on the stock-free credit type against a fixture invoice,
    // and its id_corrects is then cleared by statement on this disposable row:
    // the shape of a note issued before credits named what they correct.
    try {
        [$orderN0, $lineN0] = $makeOrder('n0', 2);
        $invoiceN0 = $issuePicked($orderN0, [$lineN0 => ['selected' => 1, 'quantity' => 2]], ['shipping' => [], 'fees' => [], 'rules' => []]);
        $setQuantity($lineN0, 1);
        $noteN0 = DocumentIssuer::issue([
            'doc_type' => $creditAlias, 'id_order' => $orderN0, 'id_series' => $creditSeries, 'id_corrects' => (int) $invoiceN0->id,
            'lines' => DocumentDraft::lines(
                orderId: $orderN0, docType: $creditAlias, picks: [$lineN0 => ['selected' => 1, 'quantity' => 1]],
                chargePicks: OrderChargeLines::manualCreditPicks(correctsId: (int) $invoiceN0->id, posted: []),
                correctsId: (int) $invoiceN0->id, language: $language,
            ),
        ] + DocumentIssuer::frozenBuyer($invoiceN0), true, false);
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $noteN0->id);
        $db->setQuery("UPDATE `{$p}alfa_documents` SET id_corrects = NULL WHERE id = " . (int) $noteN0->id)->execute();
        $sourceN0 = DocumentHelper::getById((int) $noteN0->id);
        $namedN0 = sprintf(
            'credit note %s names no document it corrects, so there is no buyer to make its replacement out to.',
            (string) $noteN0->number_formatted,
        );
        $documentsN0 = $documentsOf($orderN0);
        $creditNextN0 = $seriesNext($creditSeries);

        [, $buildN0] = $attempt(static fn () => VoidAndReplace::buildDraft($sourceN0));
        $proposalN0 = VoidAndReplace::propose((int) $noteN0->id, $super);
        [$madeN0, $actN0] = $attempt(static fn () => VoidAndReplace::execute(
            (int) $noteN0->id, 'void replace suite: [R48] no corrected document', str_repeat('0', 64), $super,
        ));

        if ($madeN0) {
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $madeN0->id);
        }

        $check('[R48] ★ the replacement of a credit note that names no document it corrects is refused by the buyer\'s named reason — by the draft builder, on the screen and in the act — and nothing is written',
            [
                'non_vacuous' => [(int) $noteN0->id_corrects === (int) $invoiceN0->id, $sourceN0->id_corrects, DocumentHelper::stockEffectOf($creditAlias)],
                'build'       => $buildN0,
                'screen'      => [$proposalN0->available, $proposalN0->reason, $proposalN0->detail],
                'act'         => $actN0,
                'written'     => [$status((int) $noteN0->id), $successorsOf((int) $noteN0->id), $documentsOf($orderN0), $seriesNext($creditSeries)],
            ],
            [
                'non_vacuous' => [true, null, DocumentHelper::STOCK_EFFECT_NONE],
                'build'       => \RuntimeException::class . ': ' . $namedN0,
                'screen'      => [false, VoidAndReplace::REASON_BUYER_UNAVAILABLE, $namedN0],
                'act'         => \RuntimeException::class . ': DocumentIssuer: void and replace failed: ' . $namedN0,
                'written'     => [DocumentHelper::STATUS_ISSUED, 0, $documentsN0, $creditNextN0],
            ]);
    } catch (\Throwable $e) {
        $fail++;
        echo '  FAIL [R48] raised ', $e::class, ': ', $e->getMessage(), "\n";
    }

    // ── [CA-i7] a credit note's replacement asks UNAVAILABLE under the lock ─
    // 2026-09-25 (returns item 7, unit B3; unit B review R-4, reproduced by
    // lanes/B/probe-r1-r4.txt): replace() re-checked only guardReplaceable()
    // and the fingerprint, so a replacement previewed before a Void made the
    // order's credits unavailable still executed. FX-I7, the probe's shape on
    // this suite's fixture sales type and stock-free credit type: an order of
    // L 2 × 10,00, M 2 × 5,00 and N 2 × 3,00 (no tax) and an order discount D
    // of 2,00 that no invoice carries. INV-A carries L × 2, INV-B M × 2, INV-C
    // N × 1. Note G grants 1,00 of D on INV-A; note R credits one L and
    // reverses 0,50 of that grant (credit-charge-lines-suite [14e]'s shape).
    // The order then holds one L and one M, and the clean note NY credits one
    // M on INV-B. Voiding G leaves R reversing a discount nothing still active
    // on INV-A accounts for, so every credit on the order is unavailable. The
    // notes carry hand-built lines, as the probe's did; the issuer checks them.
    try {
        $addressI7 = (object) ['id_user' => 0, 'name' => "Void Replace i7 {$run}", 'email' => "voidreplace.i7.{$run}@example.test"];
        $db->insertObject('#__alfa_user_info', $addressI7, 'id');
        $state['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $addressI7->id);
        $madeI7 = OrderCreator::create(draft: [
            'id_user' => 0, 'customer_name' => (string) $addressI7->name, 'customer_email' => (string) $addressI7->email,
            'customer_is_guest' => 1, 'id_order_status' => $quietStatus,
            'id_address_delivery' => (int) $addressI7->id, 'id_address_invoice' => (int) $addressI7->id,
            'source' => 'admin', 'created_by' => 0, 'actor_name' => 'Void replace suite', 'deduct_stock' => false,
            'lines' => array_map(static fn (array $l): array => [
                'id_item' => $itemId, 'quantity' => 2,
                'name' => json_encode(['en_gb' => "Void replace i7 {$l[0]}"], JSON_UNESCAPED_UNICODE),
                'sku' => 'VR-I7-' . strtoupper($l[0]) . '-' . $run,
                'unit_price_tax_excl' => $l[1], 'unit_price_tax_incl' => $l[1],
                'total_price_tax_excl' => 2 * $l[1], 'total_price_tax_incl' => 2 * $l[1], 'tax_rate' => 0.0,
            ], [['l', 10.00], ['m', 5.00], ['n', 3.00]]),
        ]);
        $orderI7 = (int) $madeI7->orderId;
        $state['orders'][] = FixtureIds::id('alfa_orders', $orderI7);
        [$lineI7L, $lineI7M, $lineI7N] = array_map('intval', $madeI7->lineIds);
        $noCharges = ['shipping' => [], 'fees' => []];
        $invoiceI7A = $issuePicked($orderI7, [$lineI7L => ['selected' => 1, 'quantity' => 2]], $noCharges);
        $invoiceI7B = $issuePicked($orderI7, [$lineI7M => ['selected' => 1, 'quantity' => 2]], $noCharges);
        $invoiceI7C = $issuePicked($orderI7, [$lineI7N => ['selected' => 1, 'quantity' => 1]], $noCharges);
        // A sales draft claims its share of every order discount on the
        // order, so D is added once the three invoices are issued, as a
        // coupon added after them would be: that keeps D off every invoice.
        $ruleI7 = (object) [
            'id_order' => $orderI7, 'id_cart_rule' => 0, 'name' => 'VR-I7-' . $run, 'code' => 'VR-I7-' . $run,
            'value_tax_excl' => 2.00, 'value_tax' => 0.00, 'value_tax_incl' => 2.00,
            'discount_class' => 'order', 'free_shipping' => 0, 'deleted' => 0,
        ];
        $db->insertObject('#__alfa_order_cart_rule', $ruleI7, 'id_order_cart_rule');
        $ruleI7Id = (int) $ruleI7->id_order_cart_rule;

        $creditI7 = static function (object $invoice, array $lines) use ($orderI7, $creditAlias, $creditSeries, &$state): object {
            $note = DocumentIssuer::issue(DocumentIssuer::frozenBuyer(DocumentHelper::getById((int) $invoice->id)) + [
                'doc_type' => $creditAlias, 'id_order' => $orderI7, 'id_series' => $creditSeries,
                'id_corrects' => (int) $invoice->id, 'created_by' => 0, 'lines' => $lines,
            ], true, false);
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $note->id);

            return $note;
        };
        $discountI7 = static fn (float $amount): array => [
            'line_type' => DocumentHelper::LINE_ADJUSTMENT, 'id_order_item' => null, 'id_source' => $ruleI7Id,
            'name' => 'Void replace i7 discount', 'quantity' => 1, 'unit_price_tax_excl' => $amount, 'unit_price_tax_incl' => $amount,
            'tax_rate' => 0.0, 'total_tax_excl' => $amount, 'total_tax_incl' => $amount,
        ];
        $goodsI7 = static fn (int $lineId, string $name, float $unit): array => [
            'line_type' => DocumentHelper::LINE_ITEM, 'id_order_item' => $lineId, 'name' => $name, 'quantity' => 1.0,
            'unit_price_tax_excl' => $unit, 'unit_price_tax_incl' => $unit, 'tax_rate' => 0.0,
            'total_tax_excl' => $unit, 'total_tax_incl' => $unit,
        ];
        $cutI7 = static function (int $lineId, float $unit) use ($db, $p): void {
            $db->setQuery(
                "UPDATE `{$p}alfa_order_items` SET quantity = 1, total_price_tax_excl = {$unit}, total_price_tax_incl = {$unit} WHERE id = {$lineId}"
            )->execute();
        };
        $unrecordedI7 = static fn (): array => array_map(
            static fn (object $note): array => [$note->id, $note->number_formatted],
            OrderChargeLines::unrecordedCreditNotes(orderId: $orderI7),
        );
        $replacedRowsI7 = static fn (): int => (int) $oracle->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderI7} AND event = 'document.replaced'"
        )->loadResult();

        $grantI7 = $creditI7($invoiceI7A, [$discountI7(1.00)]);
        $reversalI7 = $creditI7($invoiceI7A, [$goodsI7($lineI7L, 'Void replace i7 L', 10.00), $discountI7(-0.50)]);
        $cutI7($lineI7L, 10.00);
        $cutI7($lineI7M, 5.00);
        $noteNY = $creditI7($invoiceI7B, [$goodsI7($lineI7M, 'Void replace i7 M', 5.00)]);
        $numberR = (string) $reversalI7->number_formatted;
        $unrecordedBeforeI7 = $unrecordedI7();

        // 1. Previewed while every note of the order is recorded.
        $proposalNY = VoidAndReplace::propose((int) $noteNY->id, $super);

        // 1b. 2026-09-25 (unit B4, review R-F1 of unit B3's fix pass): the
        // screen answers the Replace of G as its builder will. G's replacement
        // is built with G released, where nothing still active on INV-A
        // accounts for R's reversal, so the strategy and the proposal both
        // refuse it, naming R, while G is still issued.
        // Re-authored 2026-09-26 (unit B5, B4 fix-pass review B4R-2): the
        // order is not affected while G stands, and other credits on it can
        // still be issued, so the refusal is told in the shape it has: G still
        // accounts for R ('credit_still_accounts'), never the order-level
        // 'credit_unavailable', which (3f) keeps pinned for the order's own
        // credit once G is void (the fix pass moved NY's Replace, (3e), to
        // 'replacement_unavailable').
        $strategyG = CorrectionStrategies::forDocument((int) $grantI7->id, $super)[CorrectionStrategies::VOID_AND_REPLACE];
        $proposalG = VoidAndReplace::propose((int) $grantI7->id, $super);

        $check('[CA-i7] (1b) ★ with G still issued, the Replace of G is refused because G still accounts for R, naming R, on the strategy screen and in the proposal alike: never drawn and then refused by the issuer, never told as the order\'s credits being unavailable',
            [
                'strategy' => [$strategyG->available, $strategyG->reason, $strategyG->detail],
                'proposal' => [$proposalG->available, $proposalG->reason, $proposalG->detail],
                'recorded' => [$unrecordedI7(), $status((int) $grantI7->id)],
            ],
            [
                'strategy' => [false, 'credit_still_accounts', $numberR],
                'proposal' => [false, 'credit_still_accounts', $numberR],
                'recorded' => [[], DocumentHelper::STATUS_ISSUED],
            ]);

        // 1c. 2026-09-25 (unit B4 fix pass, reviews B4R-1 and B4R-3): what
        // staff read of that refusal names R. The documents tab draws no
        // Replace for G, so the correction modal's strategy row is where staff
        // read why, and it names the note. A Replace of G posted anyway (a
        // stale modal, a second tab) is refused in the act's operator
        // sentence naming R, with nothing written. The wording of both
        // sentences in this shape is the main session's open point (B4R-2);
        // this pins that R is named and no technical words reach staff.
        // Re-authored 2026-09-26 (unit B5, B4R-2 placed): both surfaces now
        // read the one sentence for this shape, that G cannot be replaced while
        // it still accounts for R, and what to do instead; never "No credit can
        // be issued on this order", which is false while G stands.
        $strategyRowOf = static function (string $html, string $strategy): string {
            return preg_match('/<tr\b[^>]*data-strategy="' . $strategy . '"[^>]*>.*?<\/tr>/s', $html, $row) === 1 ? $row[0] : '';
        };
        $unavailableRow = static fn (string $row): array => [
            'says_why'  => str_contains($row, Text::_('COM_ALFA_CORRECTION_REASON_CREDIT_UNAVAILABLE')),
            'names_r'   => str_contains($row, htmlspecialchars($numberR, ENT_QUOTES, 'UTF-8')),
            'available' => str_contains($row, Text::_('COM_ALFA_STRATEGY_AVAILABLE')),
        ];
        $technicalIn = static fn (array $messages): bool => (bool) array_filter(
            $messages,
            static fn (string $m): bool => str_contains($m, 'DocumentIssuer:') || str_contains($m, 'are unavailable:'),
        );
        $pageG = $renderCorrection($orderI7, (int) $grantI7->id);
        $documentsBeforeG = $documentsOf($orderI7);
        $creditNextBeforeG = $seriesNext($creditSeries);
        $stateKeyG = 'com_alfa.edit.order.replacement.' . (int) $grantI7->id;
        $postedG = $post('replaceDocument', [
            'id_order'    => (string) $orderI7,
            'id_source'   => (string) $grantI7->id,
            'reason'      => 'void replace suite: [CA-i7] (1c) the grant',
            'fingerprint' => str_repeat('0', 64),
        ]);
        $app->setUserState($stateKeyG, null);

        $rowG = $strategyRowOf($pageG, CorrectionStrategies::VOID_AND_REPLACE);

        $check('[CA-i7] (1c) ★ what staff read of the refused Replace of G says that G still accounts for R, naming R: the correction modal\'s strategy row in that sentence, never the order-level one, and a Replace of G posted anyway refused in the same sentence naming G and R, with nothing written',
            [
                'row'       => [
                    'says_why'    => str_contains($rowG, Text::_('COM_ALFA_CORRECTION_REASON_CREDIT_STILL_ACCOUNTS')),
                    'order_level' => str_contains($rowG, Text::_('COM_ALFA_CORRECTION_REASON_CREDIT_UNAVAILABLE')),
                    'names_r'     => str_contains($rowG, htmlspecialchars($numberR, ENT_QUOTES, 'UTF-8')),
                    'available'   => str_contains($rowG, Text::_('COM_ALFA_STRATEGY_AVAILABLE')),
                ],
                'banner'    => [$postedG['thrown'], $postedG['errors'], $postedG['success']],
                // Fix pass 2026-09-26 (review F1): the banner names both
                // notes of itself, so a sentence that lost a placeholder is red.
                'names'     => [
                    str_contains(implode('', $postedG['errors']), htmlspecialchars((string) $grantI7->number_formatted, ENT_QUOTES, 'UTF-8')),
                    str_contains(implode('', $postedG['errors']), htmlspecialchars($numberR, ENT_QUOTES, 'UTF-8')),
                ],
                'technical' => $technicalIn($postedG['errors']),
                'written'   => [$status((int) $grantI7->id), $successorsOf((int) $grantI7->id), $documentsOf($orderI7), $seriesNext($creditSeries), $replacedRowsI7()],
            ],
            [
                'row'       => ['says_why' => true, 'order_level' => false, 'names_r' => true, 'available' => false],
                'banner'    => ['', [htmlspecialchars(Text::sprintf('COM_ALFA_CREDIT_UNAVAILABLE_STILL_ACCOUNTS', (string) $grantI7->number_formatted, $numberR), ENT_QUOTES, 'UTF-8')], []],
                'names'     => [true, true],
                'technical' => false,
                'written'   => [DocumentHelper::STATUS_ISSUED, 0, $documentsBeforeG, $creditNextBeforeG, 0],
            ]);

        // 2. An ordinary Void of the grant: voiding it is allowed, since no
        // live document corrects G itself.
        DocumentIssuer::void(documentId: (int) $grantI7->id, reason: 'void replace suite: [CA-i7] the grant', actorId: $superId);
        $unrecordedAfterI7 = $unrecordedI7();
        $documentsI7 = $documentsOf($orderI7);
        $creditNextI7 = $seriesNext($creditSeries);

        $check('[CA-i7] (1)-(2) non-vacuous: the replacement of NY is offered while every note is recorded, and voiding G leaves R, and R alone, unrecorded',
            [
                'before'  => $unrecordedBeforeI7,
                'offered' => [$proposalNY->available, $proposalNY->reason, $proposalNY->fingerprint !== ''],
                'after'   => $unrecordedAfterI7,
                'grant'   => $status((int) $grantI7->id),
            ],
            [
                'before'  => [],
                'offered' => [true, '', true],
                'after'   => [[(int) $reversalI7->id, $numberR]],
                'grant'   => DocumentHelper::STATUS_VOIDED,
            ]);

        // 3. The replacement previewed before the Void, executed after it.
        $refusalI7 = null;
        $executedI7 = '';

        try {
            $madeNY = VoidAndReplace::execute((int) $noteNY->id, 'void replace suite: [CA-i7] after the void', (string) $proposalNY->fingerprint, $super);
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $madeNY->id);
            $executedI7 = 'EXECUTED: replacement ' . $madeNY->number_formatted . ' (#' . (int) $madeNY->id . ')';
        } catch (\Throwable $e) {
            $refusalI7 = DocumentRefusedException::in($e);
            $executedI7 = $e::class . ': ' . $e->getMessage();
        }

        $technicalI7 = "credits on order #{$orderI7} are unavailable: credit note {$numberR} carries a charge line that nothing still active on its invoice accounts for.";
        $numberNY = (string) $noteNY->number_formatted;

        // Re-authored 2026-09-26 (unit B5 fix pass, reviews RV-F3 and F3; unit
        // B3 review RR2-1): a refused Replace names only the notes that block
        // THAT Replace, so it is told as this replacement's refusal, naming NY
        // and R, never in the order-level sentence ("No credit can be issued on
        // this order … makes credits available again"), which (9d) shows false
        // for a Replace. The technical message says the same.
        $check('[CA-i7] (3) ★ executing the replacement previewed before the Void is refused under the lock as that replacement\'s refusal, naming NY and R: never issued, never answered as nothing to replace',
            $refusalI7 === null ? $executedI7 : [$refusalI7->key(), $refusalI7->values(), $refusalI7->getMessage()],
            [
                'COM_ALFA_CREDIT_UNAVAILABLE_REPLACEMENT',
                [$numberNY, $numberR],
                "credit note {$numberNY} cannot be replaced: with it voided, credit note {$numberR} carries a charge line that nothing still active on its invoice accounts for.",
            ]);

        // 4. Nothing was voided, numbered, issued or audited.
        $check('[CA-i7] (4) NY is still issued, nothing replaces it, the credit series drew no number and no document.replaced row was written',
            [
                'ny'         => $status((int) $noteNY->id),
                'successors' => $successorsOf((int) $noteNY->id),
                'documents'  => $documentsOf($orderI7),
                'series'     => $seriesNext($creditSeries),
                'audited'    => $replacedRowsI7(),
            ],
            [
                'ny'         => DocumentHelper::STATUS_ISSUED,
                'successors' => 0,
                'documents'  => $documentsI7,
                'series'     => $creditNextI7,
                'audited'    => 0,
            ]);

        // 3d. 2026-09-25 (unit B4, review R-F2 of unit B3's fix pass): the
        // same stale confirmation posted through the real controller, as the
        // replacement modal posts it. The issuer wraps the refusal in its own
        // "void and replace failed" words; staff read the refusal's operator
        // sentence, escaped, never that technical text.
        $stateKeyNY = 'com_alfa.edit.order.replacement.' . (int) $noteNY->id;
        $postedNY = $post('replaceDocument', [
            'id_order'    => (string) $orderI7,
            'id_source'   => (string) $noteNY->id,
            'reason'      => 'void replace suite: [CA-i7] (3d) through the controller',
            'fingerprint' => (string) $proposalNY->fingerprint,
        ]);
        $keptNY = (array) $app->getUserState($stateKeyNY, []);
        $app->setUserState($stateKeyNY, null);

        // Re-authored 2026-09-26 (unit B5 fix pass, reviews RV-F3 and F3): the
        // banner is the replacement's own sentence naming NY and R, never the
        // order-level one; it names both notes of itself (review F1).
        $check('[CA-i7] (3d) ★ a Replace refused as unavailable through the controller shows staff that replacement\'s sentence naming NY and R, escaped, never the order-level sentence and none of the technical words; the typed reason is kept and nothing is written',
            [
                'banner'    => [$postedNY['thrown'], $postedNY['errors'], $postedNY['success']],
                'names'     => [
                    str_contains(implode('', $postedNY['errors']), htmlspecialchars($numberNY, ENT_QUOTES, 'UTF-8')),
                    str_contains(implode('', $postedNY['errors']), htmlspecialchars($numberR, ENT_QUOTES, 'UTF-8')),
                    str_contains(implode('', $postedNY['errors']), 'on this order'),
                ],
                'technical' => (bool) array_filter($postedNY['errors'], static fn (string $m): bool => str_contains($m, 'DocumentIssuer:') || str_contains($m, 'are unavailable:') || str_contains($m, 'cannot be replaced:')),
                'kept'      => [$keptNY['reason'] ?? null, str_contains($postedNY['redirect'], 'kept=1')],
                'written'   => [$status((int) $noteNY->id), $successorsOf((int) $noteNY->id), $documentsOf($orderI7), $seriesNext($creditSeries), $replacedRowsI7()],
            ],
            [
                'banner'    => ['', [htmlspecialchars(Text::sprintf('COM_ALFA_CREDIT_UNAVAILABLE_REPLACEMENT', $numberNY, $numberR), ENT_QUOTES, 'UTF-8')], []],
                'names'     => [true, true, false],
                'technical' => false,
                'kept'      => ['void replace suite: [CA-i7] (3d) through the controller', true],
                'written'   => [DocumentHelper::STATUS_ISSUED, 0, $documentsI7, $creditNextI7, 0],
            ]);

        // 3e. 2026-09-25 (unit B4 fix pass, reviews B4R-1 and B4R-3): with G
        // voided the order is affected, and the correction modal of a credit
        // note of it names R on the Void & Replace row, where staff read why
        // no Replace is drawn.
        $pageNY = $renderCorrection($orderI7, (int) $noteNY->id);
        $rowNY = $strategyRowOf($pageNY, CorrectionStrategies::VOID_AND_REPLACE);

        // Re-authored 2026-09-26 (unit B5 fix pass, reviews RV-F3 and F3): the
        // row gives the replacement's own reason, naming R, never the
        // order-level one, which is false for a Replace.
        $check('[CA-i7] (3e) ★ on the affected order the correction modal of NY says on its Void & Replace row why that replacement is refused, naming R, never in the order-level sentence',
            [
                'says_why'    => str_contains($rowNY, Text::_('COM_ALFA_CORRECTION_REASON_REPLACEMENT_UNAVAILABLE')),
                'order_level' => str_contains($rowNY, Text::_('COM_ALFA_CORRECTION_REASON_CREDIT_UNAVAILABLE')),
                'names_r'     => str_contains($rowNY, htmlspecialchars($numberR, ENT_QUOTES, 'UTF-8')),
                'available'   => str_contains($rowNY, Text::_('COM_ALFA_STRATEGY_AVAILABLE')),
            ],
            ['says_why' => true, 'order_level' => false, 'names_r' => true, 'available' => false]);

        // 3f. 2026-09-25 (unit B4 fix pass, reviews B4R-4 and B4R-5): a
        // correction in the credit direction on the affected order is refused
        // as unavailable, and staff read it so: the modal's "Correct the
        // difference" row says why and names R, never "Available" beside a
        // correction that cannot be made, and an Issue posted anyway is
        // refused in the sentence naming R, never with the bare note number.
        // The drift is one M taken off the order, on the fixture's own line,
        // restored at once.
        $readLineM = static fn (): array => array_map('strval', (array) $oracle->setQuery(
            "SELECT quantity, total_price_tax_excl, total_price_tax_incl FROM `{$p}alfa_order_items` WHERE id = {$lineI7M}"
        )->loadRow());
        $lineMBefore = $readLineM();
        $db->setQuery(
            "UPDATE `{$p}alfa_order_items` SET quantity = 0, total_price_tax_excl = 0, total_price_tax_incl = 0 WHERE id = {$lineI7M}"
        )->execute();

        try {
            $proposalI7B = IncrementalCorrection::propose($orderI7, (int) $invoiceI7B->id, $super);
            $pageI7B = $renderCorrection($orderI7, (int) $invoiceI7B->id);
            $postedI7B = $post('issueCorrection', [
                'id_order'    => (string) $orderI7,
                'id_source'   => (string) $invoiceI7B->id,
                'fingerprint' => '',
            ]);
        } finally {
            $db->setQuery(
                "UPDATE `{$p}alfa_order_items` SET quantity = {$lineMBefore[0]}, total_price_tax_excl = {$lineMBefore[1]}, "
                . "total_price_tax_incl = {$lineMBefore[2]} WHERE id = {$lineI7M}"
            )->execute();
        }

        $check('[CA-i7] (3f) ★ a credit-direction correction on the affected order: refused as unavailable naming R, its strategy row says so and is never "Available", no Issue is drawn, and an Issue posted anyway is refused in the sentence naming R; nothing is written and M is restored',
            [
                'proposal'  => [$proposalI7B->available, $proposalI7B->reason, $proposalI7B->detail, $proposalI7B->direction],
                'row'       => $unavailableRow($strategyRowOf($pageI7B, CorrectionStrategies::INCREMENTAL)),
                'issue'     => str_contains($pageI7B, 'task="order.issueCorrection"'),
                'banner'    => [$postedI7B['thrown'], $postedI7B['errors'], $postedI7B['success']],
                'technical' => $technicalIn($postedI7B['errors']),
                'written'   => [$documentsOf($orderI7), $seriesNext($creditSeries)],
                'restored'  => $readLineM() === $lineMBefore,
            ],
            [
                'proposal'  => [false, CorrectionStrategies::REASON_CREDIT_UNAVAILABLE, $numberR, IncrementalCorrection::DIRECTION_NEGATIVE],
                'row'       => ['says_why' => true, 'names_r' => true, 'available' => false],
                'issue'     => false,
                'banner'    => ['', [Text::sprintf('COM_ALFA_CORRECTION_UNAVAILABLE', htmlspecialchars(Text::sprintf('COM_ALFA_CREDIT_UNAVAILABLE_UNRECORDED', $numberR), ENT_QUOTES, 'UTF-8'))], []],
                'technical' => false,
                'written'   => [$documentsI7, $creditNextI7],
                'restored'  => true,
            ]);

        // The same fact in the calculator's words, and the operator's two
        // sentences say what is true of R: it took money back and recorded
        // its rule, but nothing still active on INV-A accounts for that rule.
        $calculatedI7 = CreditCalculator::calculate(new CreditInput(
            orderId: $orderI7, docType: $creditAlias, seriesId: $creditSeries, correctsId: (int) $invoiceI7B->id,
            itemPicks: [$lineI7M => ['selected' => 1, 'quantity' => 1]], postedCharges: [], actorId: 0, printNote: null,
        ));
        $sentenceI7 = Text::sprintf('COM_ALFA_CREDIT_UNAVAILABLE_UNRECORDED', $numberR);
        $reasonI7 = Text::_('COM_ALFA_CORRECTION_REASON_CREDIT_UNAVAILABLE');
        $replacementI7 = Text::sprintf('COM_ALFA_CREDIT_UNAVAILABLE_REPLACEMENT', $numberNY, $numberR);
        $replacementReasonI7 = Text::_('COM_ALFA_CORRECTION_REASON_REPLACEMENT_UNAVAILABLE');

        // Re-authored 2026-09-26 (unit B5 fix pass, reviews RV-F3 and F3): the
        // act's operator sentence is the replacement's own, and the two
        // Replace sentences state the same premise for the note being
        // replaced voided; the calculator keeps the order-level sentence.
        $check('[CA-i7] (3b) ★ the calculator states the order-level technical sentence, the act the replacement\'s sentence, and every operator sentence says the note carries an amount nothing still active on its invoice accounts for, never that it gave one back without recording its charge',
            [
                'calculator' => [$calculatedI7->outcome->value, $calculatedI7->detail],
                'operator'   => $refusalI7?->operatorText(),
                'premise'    => [
                    str_contains($sentenceI7, 'nothing still active on the invoice it corrects accounts for'),
                    str_contains($reasonI7, 'nothing still active on the invoice it corrects accounts for'),
                    str_contains($replacementI7, 'nothing still active on the invoice each of them corrects would account for'),
                    str_contains($replacementReasonI7, 'nothing still active on the invoice each credit note named below corrects would account for'),
                    str_contains($sentenceI7 . $reasonI7 . $replacementI7 . $replacementReasonI7, 'without recording'),
                ],
            ],
            [
                'calculator' => ['unavailable', $technicalI7],
                'operator'   => $replacementI7,
                'premise'    => [true, true, true, true, false],
            ]);

        // 2026-09-25 (unit B3 fix pass, review R-F3): the reason names the
        // note or notes, joined by ', ', so neither operator sentence may speak
        // of one note only: voiding one of two named notes leaves the order
        // unavailable.
        $pluralI7 = Text::sprintf('COM_ALFA_CREDIT_UNAVAILABLE_UNRECORDED', 'CN-0001, CN-0002');
        // Extended 2026-09-26 (unit B5 fix pass, reviews RV-F3 and F3): the
        // two Replace sentences are held to the same rule.
        $pluralReplacementI7 = Text::sprintf('COM_ALFA_CREDIT_UNAVAILABLE_REPLACEMENT', 'CN-0009', 'CN-0001, CN-0002');

        $check('[CA-i7] (3c) ★ every unavailable sentence, the order\'s and the replacement\'s, reads true when the reason names two notes: they speak of every note named, never of one note alone',
            [
                'names'    => [str_contains($pluralI7, 'CN-0001, CN-0002'), str_contains($pluralReplacementI7, 'CN-0001, CN-0002')],
                'singular' => array_values(array_filter(
                    ['Voiding that note', 'credit note CN-0001, CN-0002 carries', 'an earlier credit note carries', 'The note is named', 'voiding it'],
                    static fn (string $words): bool => str_contains($pluralI7 . ' ' . $reasonI7 . ' ' . $pluralReplacementI7 . ' ' . $replacementReasonI7, $words),
                )),
                'every'    => [
                    str_contains($pluralI7, 'Voiding every note'), str_contains($reasonI7, 'Voiding every note'),
                    str_contains($pluralReplacementI7, 'Voiding every note'), str_contains($replacementReasonI7, 'Voiding every note'),
                ],
            ],
            [
                'names'    => [true, true],
                'singular' => [],
                'every'    => [true, true, true, true],
            ]);

        // 5. The exception: R's replacement is built with R released, so it
        // is not refused as unavailable; the order holds one L, so R's
        // replacement carries that unit.
        $proposalR = VoidAndReplace::propose((int) $reversalI7->id, $super);

        $check('[CA-i7] (5) the unrecorded note itself stays replaceable: its replacement is offered, carrying the one L the order no longer holds',
            [$proposalR->available, $proposalR->reason, $proposalR->detail, $proposalR->preview ? array_map(
                static fn (object $l): array => [(string) $l->line_type, (int) $l->id_order_item, (float) $l->quantity],
                $proposalR->preview->lines,
            ) : null],
            [true, '', '', [[DocumentHelper::LINE_ITEM, $lineI7L, 1.0]]]);

        // 6. Void & Replace of an invoice is not a credit operation.
        $proposalC = VoidAndReplace::propose((int) $invoiceI7C->id, $super);
        [$builtC, $buildErrC] = $attempt(static fn () => DocumentIssuer::previewReplacement(
            (int) $invoiceI7C->id,
            static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $invoiceI7C->id)),
        ));

        $check('[CA-i7] (6) an invoice of the same order stays replaceable: the screen offers it and its builder refuses nothing',
            [$proposalC->available, $proposalC->reason, $proposalC->detail, $buildErrC, $builtC !== null && $builtC->draft !== null],
            [true, '', '', '', true]);

        // 8. Asked before the control below, while R is still unrecorded.
        // 2026-09-25 (unit B3 fix pass, review R-F4): unavailability
        // outranks the buyer refusal inside the builder. Note X credits one N
        // on INV-C, and its id_corrects is then cleared on this disposable row
        // ([R48]'s shape), so its replacement has no buyer to take. R is still
        // unrecorded, so the builder, the screen and the act refuse X as
        // unavailable, naming R, before its missing buyer is asked.
        $noteX = $creditI7($invoiceI7C, [$goodsI7($lineI7N, 'Void replace i7 N', 3.00)]);
        $db->setQuery("UPDATE `{$p}alfa_documents` SET id_corrects = NULL WHERE id = " . (int) $noteX->id)->execute();
        $sourceX = DocumentHelper::getById((int) $noteX->id);
        $documentsX = $documentsOf($orderI7);
        $creditNextX = $seriesNext($creditSeries);
        $refusalOfX = static function (callable $work): array {
            try {
                $work();

                return ['NOT REFUSED'];
            } catch (\Throwable $e) {
                $refusal = DocumentRefusedException::in($e);

                return $refusal === null ? [$e::class . ': ' . $e->getMessage()] : [$refusal->key(), $refusal->values()];
            }
        };
        [, $buyerX] = $attempt(static fn () => VoidAndReplace::replacementBuyer($sourceX));
        $buildX = $refusalOfX(static fn () => DocumentIssuer::previewReplacement(
            (int) $noteX->id,
            static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $noteX->id)),
        ));
        $proposalX = VoidAndReplace::propose((int) $noteX->id, $super);
        $actX = $refusalOfX(static function () use ($noteX, $super, &$state): void {
            $madeX = VoidAndReplace::execute((int) $noteX->id, 'void replace suite: [CA-i7] (8)', str_repeat('0', 64), $super);
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $madeX->id);
        });

        $check('[CA-i7] (8) a credit note whose missing buyer would refuse it is refused as unavailable first, naming R: by the builder, on the screen and in the act, and nothing is written',
            [
                'non_vacuous' => [$sourceX->id_corrects, $buyerX, $unrecordedI7()],
                'build'       => $buildX,
                'screen'      => [$proposalX->available, $proposalX->reason, $proposalX->detail],
                'act'         => $actX,
                'written'     => [$status((int) $noteX->id), $successorsOf((int) $noteX->id), $documentsOf($orderI7), $seriesNext($creditSeries)],
            ],
            [
                'non_vacuous' => [
                    null,
                    \RuntimeException::class . ': ' . sprintf(
                        'credit note %s names no document it corrects, so there is no buyer to make its replacement out to.',
                        (string) $noteX->number_formatted,
                    ),
                    [[(int) $reversalI7->id, $numberR]],
                ],
                // Re-authored 2026-09-26 (unit B5 fix pass, reviews RV-F3 and
                // F3): told as X's replacement's refusal, naming X and R.
                'build'       => ['COM_ALFA_CREDIT_UNAVAILABLE_REPLACEMENT', [(string) $noteX->number_formatted, $numberR]],
                'screen'      => [false, 'replacement_unavailable', $numberR],
                'act'         => ['COM_ALFA_CREDIT_UNAVAILABLE_REPLACEMENT', [(string) $noteX->number_formatted, $numberR]],
                'written'     => [DocumentHelper::STATUS_ISSUED, 0, $documentsX, $creditNextX],
            ]);

        // 7. Control: once R is voided too, nothing is unrecorded, and NY's
        // replacement is offered and executes.
        DocumentIssuer::void(documentId: (int) $reversalI7->id, reason: 'void replace suite: [CA-i7] the reversal', actorId: $superId);
        $proposalNY7 = VoidAndReplace::propose((int) $noteNY->id, $super);
        [$madeNY7, $errNY7] = $proposalNY7->available
            ? $attempt(static fn () => VoidAndReplace::execute((int) $noteNY->id, 'void replace suite: [CA-i7] control', (string) $proposalNY7->fingerprint, $super))
            : [null, 'not offered: ' . $proposalNY7->reason . ' ' . $proposalNY7->detail];

        if ($madeNY7) {
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $madeNY7->id);
        }

        $check('[CA-i7] (7) control: with R voided too nothing is unrecorded, and NY\'s replacement is offered and executes',
            [
                'unrecorded'  => $unrecordedI7(),
                'replacement' => $madeNY7 ? [$status((int) $madeNY7->id), (int) $madeNY7->id_replaces, $minor($madeNY7->total_tax_incl)] : $errNY7,
                'ny'          => $status((int) $noteNY->id),
            ],
            [
                'unrecorded'  => [],
                'replacement' => [DocumentHelper::STATUS_ISSUED, (int) $noteNY->id, 500],
                'ny'          => DocumentHelper::STATUS_VOIDED,
            ]);
    } catch (\Throwable $e) {
        $fail++;
        echo '  FAIL [CA-i7] raised ', $e::class, ': ', $e->getMessage(), "\n";
    }

    // ── [CA-i7] (5b) the unrecorded note's own replacement executes ─────────
    // 2026-09-25 (returns item 7, unit B3 fix pass; review P-F2): leg (5)
    // reaches the exception only through propose(). Here the replacement of
    // the unrecorded note is EXECUTED, which holds only while the check is
    // asked with the source already released under replace()'s lock: asked
    // with the source still issued, it would name the source itself. A twin
    // of FX-I7 reduced to INV-A: an order of L 2 × 10,00 (no tax) and an order
    // discount D of 2,00 that no invoice carries; INV-A carries L × 2; G grants
    // 1,00 of D, R credits one L and reverses 0,50 of that grant; the order
    // then holds one L, and voiding G leaves R the order's only unrecorded
    // note.
    try {
        $address5b = (object) ['id_user' => 0, 'name' => "Void Replace i7b {$run}", 'email' => "voidreplace.i7b.{$run}@example.test"];
        $db->insertObject('#__alfa_user_info', $address5b, 'id');
        $state['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $address5b->id);
        $made5b = OrderCreator::create(draft: [
            'id_user' => 0, 'customer_name' => (string) $address5b->name, 'customer_email' => (string) $address5b->email,
            'customer_is_guest' => 1, 'id_order_status' => $quietStatus,
            'id_address_delivery' => (int) $address5b->id, 'id_address_invoice' => (int) $address5b->id,
            'source' => 'admin', 'created_by' => 0, 'actor_name' => 'Void replace suite', 'deduct_stock' => false,
            'lines' => [[
                'id_item' => $itemId, 'quantity' => 2,
                'name' => json_encode(['en_gb' => 'Void replace i7b l'], JSON_UNESCAPED_UNICODE),
                'sku' => 'VR-I7B-L-' . $run,
                'unit_price_tax_excl' => 10.00, 'unit_price_tax_incl' => 10.00,
                'total_price_tax_excl' => 20.00, 'total_price_tax_incl' => 20.00, 'tax_rate' => 0.0,
            ]],
        ]);
        $order5b = (int) $made5b->orderId;
        $state['orders'][] = FixtureIds::id('alfa_orders', $order5b);
        $line5b = (int) $made5b->lineIds[0];
        $invoice5b = $issuePicked($order5b, [$line5b => ['selected' => 1, 'quantity' => 2]], ['shipping' => [], 'fees' => []]);
        // Added once INV-A is issued, so INV-A carries none of D.
        $rule5b = (object) [
            'id_order' => $order5b, 'id_cart_rule' => 0, 'name' => 'VR-I7B-' . $run, 'code' => 'VR-I7B-' . $run,
            'value_tax_excl' => 2.00, 'value_tax' => 0.00, 'value_tax_incl' => 2.00,
            'discount_class' => 'order', 'free_shipping' => 0, 'deleted' => 0,
        ];
        $db->insertObject('#__alfa_order_cart_rule', $rule5b, 'id_order_cart_rule');
        $rule5bId = (int) $rule5b->id_order_cart_rule;
        $credit5b = static function (array $lines) use ($order5b, $invoice5b, $creditAlias, $creditSeries, &$state): object {
            $note = DocumentIssuer::issue(DocumentIssuer::frozenBuyer(DocumentHelper::getById((int) $invoice5b->id)) + [
                'doc_type' => $creditAlias, 'id_order' => $order5b, 'id_series' => $creditSeries,
                'id_corrects' => (int) $invoice5b->id, 'created_by' => 0, 'lines' => $lines,
            ], true, false);
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $note->id);

            return $note;
        };
        $discount5b = static fn (float $amount): array => [
            'line_type' => DocumentHelper::LINE_ADJUSTMENT, 'id_order_item' => null, 'id_source' => $rule5bId,
            'name' => 'Void replace i7b discount', 'quantity' => 1, 'unit_price_tax_excl' => $amount, 'unit_price_tax_incl' => $amount,
            'tax_rate' => 0.0, 'total_tax_excl' => $amount, 'total_tax_incl' => $amount,
        ];
        $unrecorded5b = static fn (): array => array_map(
            static fn (object $note): array => [$note->id, $note->number_formatted],
            OrderChargeLines::unrecordedCreditNotes(orderId: $order5b),
        );

        $grant5b = $credit5b([$discount5b(1.00)]);
        $reversal5b = $credit5b([
            [
                'line_type' => DocumentHelper::LINE_ITEM, 'id_order_item' => $line5b, 'name' => 'Void replace i7b l', 'quantity' => 1.0,
                'unit_price_tax_excl' => 10.00, 'unit_price_tax_incl' => 10.00, 'tax_rate' => 0.0,
                'total_tax_excl' => 10.00, 'total_tax_incl' => 10.00,
            ],
            $discount5b(-0.50),
        ]);
        $db->setQuery(
            "UPDATE `{$p}alfa_order_items` SET quantity = 1, total_price_tax_excl = 10.00, total_price_tax_incl = 10.00 WHERE id = {$line5b}"
        )->execute();
        DocumentIssuer::void(documentId: (int) $grant5b->id, reason: 'void replace suite: [CA-i7] (5b) the grant', actorId: $superId);
        $unrecordedBefore5b = $unrecorded5b();

        $proposal5b = VoidAndReplace::propose((int) $reversal5b->id, $super);
        [$replaced5b, $error5b] = $proposal5b->available
            ? $attempt(static fn () => VoidAndReplace::execute((int) $reversal5b->id, 'void replace suite: [CA-i7] (5b)', (string) $proposal5b->fingerprint, $super))
            : [null, 'not offered: ' . $proposal5b->reason . ' ' . $proposal5b->detail];

        if ($replaced5b) {
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $replaced5b->id);
        }

        $check('[CA-i7] (5b) the unrecorded note\'s own replacement executes: asked with R released under the lock, R does not refuse itself, and afterwards nothing on the order is unrecorded',
            [
                'non_vacuous' => $unrecordedBefore5b,
                'replacement' => $replaced5b
                    ? [$status((int) $replaced5b->id), (int) $replaced5b->id_replaces, (int) $replaced5b->id_corrects, $minor($replaced5b->total_tax_incl)]
                    : $error5b,
                'r'           => $status((int) $reversal5b->id),
                'after'       => $unrecorded5b(),
            ],
            [
                'non_vacuous' => [[(int) $reversal5b->id, (string) $reversal5b->number_formatted]],
                // The one L (10,00) and the whole of D (2,00), which nothing
                // active grants once G is voided and R released: INV-A's 20,00
                // less 12,00 is the order's 8,00.
                'replacement' => [DocumentHelper::STATUS_ISSUED, (int) $reversal5b->id, (int) $invoice5b->id, 1200],
                'r'           => DocumentHelper::STATUS_VOIDED,
                'after'       => [],
            ]);
    } catch (\Throwable $e) {
        $fail++;
        echo '  FAIL [CA-i7] (5b) raised ', $e::class, ': ', $e->getMessage(), "\n";
    }

    // Shared by (9) and (10): FX-I7's pieces on an order of their own. An
    // order of the given lines (no tax); an order discount that no invoice
    // carries, added once the order's invoices are issued, because a sales
    // draft claims its share of every order discount already on the order; a
    // fixture credit note of given lines against one of its invoices; one
    // discount line on that rule; one goods unit; a line cut on the order;
    // the order's unrecorded notes; a refusal read as its key and values.
    $orderOfI7 = static function (string $label, array $lines) use ($db, $itemId, $quietStatus, $run, &$state): array {
        $address = (object) ['id_user' => 0, 'name' => "Void Replace {$label} {$run}", 'email' => "voidreplace.{$label}.{$run}@example.test"];
        $db->insertObject('#__alfa_user_info', $address, 'id');
        $state['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $address->id);
        $made = OrderCreator::create(draft: [
            'id_user' => 0, 'customer_name' => (string) $address->name, 'customer_email' => (string) $address->email,
            'customer_is_guest' => 1, 'id_order_status' => $quietStatus,
            'id_address_delivery' => (int) $address->id, 'id_address_invoice' => (int) $address->id,
            'source' => 'admin', 'created_by' => 0, 'actor_name' => 'Void replace suite', 'deduct_stock' => false,
            'lines' => array_map(static fn (array $l): array => [
                'id_item' => $itemId, 'quantity' => $l[1],
                'name' => json_encode(['en_gb' => "Void replace {$label} {$l[0]}"], JSON_UNESCAPED_UNICODE),
                'sku' => 'VR-' . strtoupper($label) . '-' . strtoupper($l[0]) . '-' . $run,
                'unit_price_tax_excl' => $l[2], 'unit_price_tax_incl' => $l[2],
                'total_price_tax_excl' => $l[1] * $l[2], 'total_price_tax_incl' => $l[1] * $l[2], 'tax_rate' => 0.0,
            ], $lines),
        ]);
        $orderId = (int) $made->orderId;
        $state['orders'][] = FixtureIds::id('alfa_orders', $orderId);

        return [$orderId, array_map('intval', $made->lineIds)];
    };
    $ruleOfI7 = static function (int $orderId, string $label, float $value = 2.00) use ($db, $run): int {
        $rule = (object) [
            'id_order' => $orderId, 'id_cart_rule' => 0, 'name' => 'VR-' . strtoupper($label) . '-' . $run, 'code' => 'VR-' . strtoupper($label) . '-' . $run,
            'value_tax_excl' => $value, 'value_tax' => 0.00, 'value_tax_incl' => $value,
            'discount_class' => 'order', 'free_shipping' => 0, 'deleted' => 0,
        ];
        $db->insertObject('#__alfa_order_cart_rule', $rule, 'id_order_cart_rule');

        return (int) $rule->id_order_cart_rule;
    };
    $noteOfI7 = static function (int $orderId, object $invoice, array $lines) use ($creditAlias, $creditSeries, &$state): object {
        $note = DocumentIssuer::issue(DocumentIssuer::frozenBuyer(DocumentHelper::getById((int) $invoice->id)) + [
            'doc_type' => $creditAlias, 'id_order' => $orderId, 'id_series' => $creditSeries,
            'id_corrects' => (int) $invoice->id, 'created_by' => 0, 'lines' => $lines,
        ], true, false);
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $note->id);

        return $note;
    };
    $discountOfI7 = static fn (int $ruleId, float $amount): array => [
        'line_type' => DocumentHelper::LINE_ADJUSTMENT, 'id_order_item' => null, 'id_source' => $ruleId,
        'name' => 'Void replace i7 discount', 'quantity' => 1, 'unit_price_tax_excl' => $amount, 'unit_price_tax_incl' => $amount,
        'tax_rate' => 0.0, 'total_tax_excl' => $amount, 'total_tax_incl' => $amount,
    ];
    $unitOfI7 = static fn (int $lineId, string $name, float $unit): array => [
        'line_type' => DocumentHelper::LINE_ITEM, 'id_order_item' => $lineId, 'name' => $name, 'quantity' => 1.0,
        'unit_price_tax_excl' => $unit, 'unit_price_tax_incl' => $unit, 'tax_rate' => 0.0,
        'total_tax_excl' => $unit, 'total_tax_incl' => $unit,
    ];
    $cutToOneI7 = static function (int $lineId, float $unit) use ($db, $p): void {
        $db->setQuery(
            "UPDATE `{$p}alfa_order_items` SET quantity = 1, total_price_tax_excl = {$unit}, total_price_tax_incl = {$unit} WHERE id = {$lineId}"
        )->execute();
    };
    $unrecordedOfI7 = static fn (int $orderId): array => array_map(
        static fn (object $note): array => [(int) $note->id, (string) $note->number_formatted],
        OrderChargeLines::unrecordedCreditNotes(orderId: $orderId),
    );
    $replacedRowsOfI7 = static fn (int $orderId): int => (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND event = 'document.replaced'"
    )->loadResult();
    $refusalOfI7 = static function (callable $work): array {
        try {
            $work();

            return ['NOT REFUSED'];
        } catch (\Throwable $e) {
            $refusal = DocumentRefusedException::in($e);

            return $refusal === null ? [$e::class . ': ' . $e->getMessage()] : [$refusal->key(), $refusal->values()];
        }
    };
    $strategyOfI7 = static function (object $note) use ($super): array {
        $strategy = CorrectionStrategies::forDocument((int) $note->id, $super)[CorrectionStrategies::VOID_AND_REPLACE];

        return [$strategy->available, $strategy->reason, $strategy->detail];
    };

    // ── [CA-i7] (9) two unrecorded notes: every note named, the exception narrow ─
    // 2026-09-26 (returns item 7, unit B3 fix pass 2; round-2 review RR2-2):
    // every leg above has one unrecorded note. Here one Void leaves two notes
    // of one invoice unrecorded, one of them reversing the last cent. An order
    // of L 3 × 10,00 and M 2 × 5,00 and the order discount D; INV-A carries
    // L × 3, INV-B M × 2. G grants 1,00 of D on INV-A; R1 credits one L and
    // reverses 0,50 of that grant, R2 credits one L and reverses 0,01 of it.
    // The order then holds one L and one M, and the clean note NY credits one
    // M on INV-B. Voiding G leaves R1 and R2 unrecorded. A refusal names every
    // note that blocks the act, joined in id order; the note being replaced
    // is exempt, and no other note is.
    try {
        [$order9, [$line9L, $line9M]] = $orderOfI7('i7c', [['l', 3, 10.00], ['m', 2, 5.00]]);
        $noCharges9 = ['shipping' => [], 'fees' => []];
        $invoice9A = $issuePicked($order9, [$line9L => ['selected' => 1, 'quantity' => 3]], $noCharges9);
        $invoice9B = $issuePicked($order9, [$line9M => ['selected' => 1, 'quantity' => 2]], $noCharges9);
        $rule9 = $ruleOfI7($order9, 'i7c');
        $grant9 = $noteOfI7($order9, $invoice9A, [$discountOfI7($rule9, 1.00)]);
        $reversal9a = $noteOfI7($order9, $invoice9A, [$unitOfI7($line9L, 'Void replace i7c L', 10.00), $discountOfI7($rule9, -0.50)]);
        $reversal9b = $noteOfI7($order9, $invoice9A, [$unitOfI7($line9L, 'Void replace i7c L', 10.00), $discountOfI7($rule9, -0.01)]);
        $cutToOneI7($line9L, 10.00);
        $note9NY = $noteOfI7($order9, $invoice9B, [$unitOfI7($line9M, 'Void replace i7c M', 5.00)]);
        $cutToOneI7($line9M, 5.00);
        $number9a = (string) $reversal9a->number_formatted;
        $number9b = (string) $reversal9b->number_formatted;
        $unrecordedBefore9 = $unrecordedOfI7($order9);

        // Previewed while every note of the order is recorded.
        $proposal9NY = VoidAndReplace::propose((int) $note9NY->id, $super);
        $proposal9a = VoidAndReplace::propose((int) $reversal9a->id, $super);

        // (9e) 2026-09-26 (unit B5, B4 fix-pass review B4R-2): the Replace of
        // G while it stands. R1 and R2 both take back part of G's grant, so G
        // still accounts for both: its Replace is refused in that sentence,
        // naming both, by the screen and by the builder alike. Then R2's
        // reversal is made to name no rule (on this run's own row, restored
        // below): R2 is unaccounted for as the order stands, so the order's
        // credits are unavailable, and the same Replace is told in the
        // order-level sentence, still naming both.
        // Re-authored 2026-09-26 (unit B5 fix pass, reviews RV-F2 and F2): the
        // order-level sentence then called R1 a note nothing accounts for,
        // while G still does, and the calculator on the same order names R2
        // alone. The Replace is told as that replacement's refusal instead,
        // naming G, R1 and R2 truthfully: with G voided nothing accounts for
        // either reversal.
        $grantAct9 = static fn (): object => DocumentIssuer::previewReplacement(
            (int) $grant9->id,
            static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $grant9->id)),
        );
        $both9 = $number9a . ', ' . $number9b;
        $stands9 = [$strategyOfI7($grant9), $refusalOfI7($grantAct9)];
        $line9b = (int) $oracle->setQuery(
            "SELECT id FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $reversal9b->id . " AND line_type = 'adjustment'"
        )->loadResult();
        $db->setQuery("UPDATE `{$p}alfa_document_items` SET id_source = NULL WHERE id = {$line9b}")->execute();
        $affected9 = [$unrecordedOfI7($order9), $strategyOfI7($grant9), $refusalOfI7($grantAct9)];
        $db->setQuery("UPDATE `{$p}alfa_document_items` SET id_source = {$rule9} WHERE id = {$line9b}")->execute();

        $check('[CA-i7] (9e) ★ the Replace of a grant note is refused because it still accounts for every note that takes back its grant, naming each, while the order stands; once one of them is unaccounted for as the order stands, the replacement\'s own sentence names them all, never the order-level one',
            ['stands' => $stands9, 'affected' => $affected9, 'restored' => $unrecordedOfI7($order9), 'grant' => $status((int) $grant9->id)],
            [
                'stands'   => [
                    [false, 'credit_still_accounts', $both9],
                    ['COM_ALFA_CREDIT_UNAVAILABLE_STILL_ACCOUNTS', [(string) $grant9->number_formatted, $both9]],
                ],
                'affected' => [
                    [[(int) $reversal9b->id, $number9b]],
                    [false, 'replacement_unavailable', $both9],
                    ['COM_ALFA_CREDIT_UNAVAILABLE_REPLACEMENT', [(string) $grant9->number_formatted, $both9]],
                ],
                'restored' => [],
                'grant'    => DocumentHelper::STATUS_ISSUED,
            ]);


        // (9f) The shape is the same wherever it is asked, the note's own
        // status apart. A grant note G2 that is itself unaccounted for as the
        // order stands (a second grant of it made to name no rule, on this
        // run's own row) still accounts for R: the screen, where G2 is issued,
        // and the builder, where it is released, both refuse its Replace in
        // that sentence, naming R alone, never G2 itself.
        [$order9f, [$line9fL]] = $orderOfI7('i7f', [['l', 2, 10.00]]);
        $invoice9f = $issuePicked($order9f, [$line9fL => ['selected' => 1, 'quantity' => 2]], $noCharges9);
        $rule9f = $ruleOfI7($order9f, 'i7f');
        $rule9f2 = $ruleOfI7($order9f, 'i7f2', 1.00);
        $grant9f = $noteOfI7($order9f, $invoice9f, [$discountOfI7($rule9f, 1.00), $discountOfI7($rule9f2, 0.10)]);
        $reversal9f = $noteOfI7($order9f, $invoice9f, [$unitOfI7($line9fL, 'Void replace i7f L', 10.00), $discountOfI7($rule9f, -0.50)]);
        $cutToOneI7($line9fL, 10.00);
        $db->setQuery(
            "UPDATE `{$p}alfa_document_items` SET id_source = NULL WHERE id_document = " . (int) $grant9f->id
            . " AND line_type = 'adjustment' AND id_source = " . $rule9f2
        )->execute();
        $grantAct9f = static fn (): object => DocumentIssuer::previewReplacement(
            (int) $grant9f->id,
            static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $grant9f->id)),
        );
        $number9f = (string) $reversal9f->number_formatted;

        $check('[CA-i7] (9f) ★ a grant note that is itself unaccounted for as the order stands still accounts for R: the screen and the builder both refuse its Replace in that sentence, naming R alone',
            [
                'itself'  => $unrecordedOfI7($order9f),
                'screen'  => $strategyOfI7($grant9f),
                'builder' => $refusalOfI7($grantAct9f),
                'grant'   => $status((int) $grant9f->id),
            ],
            [
                'itself'  => [[(int) $grant9f->id, (string) $grant9f->number_formatted]],
                'screen'  => [false, 'credit_still_accounts', $number9f],
                'builder' => ['COM_ALFA_CREDIT_UNAVAILABLE_STILL_ACCOUNTS', [(string) $grant9f->number_formatted, $number9f]],
                'grant'   => DocumentHelper::STATUS_ISSUED,
            ]);

        DocumentIssuer::void(documentId: (int) $grant9->id, reason: 'void replace suite: [CA-i7] (9) the grant', actorId: $superId);
        $documents9 = $documentsOf($order9);
        $creditNext9 = $seriesNext($creditSeries);

        $check('[CA-i7] (9a) non-vacuous: both replacements are offered while every note is recorded, and voiding G leaves R1 and R2 unrecorded, R2 for a reversal of 0,01',
            [
                'before'  => $unrecordedBefore9,
                'offered' => [
                    [$proposal9NY->available, $proposal9NY->fingerprint !== ''],
                    [$proposal9a->available, $proposal9a->fingerprint !== ''],
                ],
                'after'   => $unrecordedOfI7($order9),
                'cent'    => $minor($oracle->setQuery(
                    "SELECT total_tax_incl FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $reversal9b->id . " AND line_type = 'adjustment'"
                )->loadResult()),
                'grant'   => $status((int) $grant9->id),
            ],
            [
                'before'  => [],
                'offered' => [[true, true], [true, true]],
                'after'   => [[(int) $reversal9a->id, $number9a], [(int) $reversal9b->id, $number9b]],
                'cent'    => -1,
                'grant'   => DocumentHelper::STATUS_VOIDED,
            ]);

        // The Replace of R1 is judged with R1 released: R2 still blocks it.
        $build9a = $refusalOfI7(static fn () => DocumentIssuer::previewReplacement(
            (int) $reversal9a->id,
            static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $reversal9a->id)),
        ));
        $proposal9aAfter = VoidAndReplace::propose((int) $reversal9a->id, $super);
        $act9a = $refusalOfI7(static function () use ($reversal9a, $proposal9a, $super, &$state): void {
            $made = VoidAndReplace::execute((int) $reversal9a->id, 'void replace suite: [CA-i7] (9b)', (string) $proposal9a->fingerprint, $super);
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $made->id);
        });

        $check('[CA-i7] (9b) the exception is the note being replaced and no other: the Replace of R1 is refused as unavailable naming R2 alone, by the builder, on the screen, in the proposal and in the act, and R2\'s names R1 alone',
            [
                'build'    => $build9a,
                'screen'   => $strategyOfI7($reversal9a),
                'proposal' => [$proposal9aAfter->available, $proposal9aAfter->reason, $proposal9aAfter->detail],
                'act'      => $act9a,
                'r2'       => $strategyOfI7($reversal9b),
            ],
            // Re-authored 2026-09-26 (unit B5 fix pass, reviews RV-F3 and F3;
            // unit B3 review RR2-1): told as that replacement's refusal, naming
            // the note and R2, never "Voiding every note concerned makes
            // credits available again", which (9d) shows false for a Replace.
            [
                'build'    => ['COM_ALFA_CREDIT_UNAVAILABLE_REPLACEMENT', [$number9a, $number9b]],
                'screen'   => [false, 'replacement_unavailable', $number9b],
                'proposal' => [false, 'replacement_unavailable', $number9b],
                'act'      => ['COM_ALFA_CREDIT_UNAVAILABLE_REPLACEMENT', [$number9a, $number9b]],
                'r2'       => [false, 'replacement_unavailable', $number9a],
            ]);

        // The Replace of NY releases neither note, so both block it.
        $act9NY = $refusalOfI7(static function () use ($note9NY, $proposal9NY, $super, &$state): void {
            $made = VoidAndReplace::execute((int) $note9NY->id, 'void replace suite: [CA-i7] (9c)', (string) $proposal9NY->fingerprint, $super);
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $made->id);
        });

        $check('[CA-i7] (9c) every note that blocks the act is named: the Replace of NY is refused naming R1 and R2, in id order, on the screen and in the act, and nothing is written',
            [
                'screen'  => $strategyOfI7($note9NY),
                'act'     => $act9NY,
                'written' => [
                    [$status((int) $reversal9a->id), $status((int) $reversal9b->id), $status((int) $note9NY->id)],
                    [$successorsOf((int) $reversal9a->id), $successorsOf((int) $note9NY->id)],
                    $documentsOf($order9), $seriesNext($creditSeries), $replacedRowsOfI7($order9),
                ],
            ],
            // Re-authored 2026-09-26 (unit B5 fix pass, reviews RV-F3 and F3).
            [
                'screen'  => [false, 'replacement_unavailable', "{$number9a}, {$number9b}"],
                'act'     => ['COM_ALFA_CREDIT_UNAVAILABLE_REPLACEMENT', [(string) $note9NY->number_formatted, "{$number9a}, {$number9b}"]],
                'written' => [
                    [DocumentHelper::STATUS_ISSUED, DocumentHelper::STATUS_ISSUED, DocumentHelper::STATUS_ISSUED],
                    [0, 0],
                    $documents9, $creditNext9, 0,
                ],
            ]);

        // Voiding every note R1's refusal named frees R1's Replace; the order's
        // other credits stay unavailable, now naming R1.
        DocumentIssuer::void(documentId: (int) $reversal9b->id, reason: 'void replace suite: [CA-i7] (9d) the note R1\'s refusal named', actorId: $superId);
        $proposal9aFreed = VoidAndReplace::propose((int) $reversal9a->id, $super);

        $check('[CA-i7] (9d) a Replace\'s refusal names what blocks that Replace: once R2 is voided the Replace of R1 is offered, while the Replace of NY is still refused, naming R1',
            [
                'unrecorded' => $unrecordedOfI7($order9),
                'r1'         => [$strategyOfI7($reversal9a), [$proposal9aFreed->available, $proposal9aFreed->reason, $proposal9aFreed->detail]],
                'ny'         => $strategyOfI7($note9NY),
            ],
            [
                'unrecorded' => [[(int) $reversal9a->id, $number9a]],
                'r1'         => [[true, '', ''], [true, '', '']],
                // Re-authored 2026-09-26 (unit B5 fix pass, reviews RV-F3 and F3).
                'ny'         => [false, 'replacement_unavailable', $number9a],
            ]);
    } catch (\Throwable $e) {
        $fail++;
        echo '  FAIL [CA-i7] (9) raised ', $e::class, ': ', $e->getMessage(), "\n";
    }

    // ── [CA-i7] (10) asked again under the lock, while a Void commits ───────
    // 2026-09-26 (returns item 7, unit B3 fix pass 2; round-2 review RR2-3):
    // every leg above voids G before the act starts, so none can tell an act
    // that reads the order under its lock from one whose snapshot was fixed
    // before the lock. FX-I7 reduced to INV-A and INV-B, with G still issued
    // when NY's replacement is previewed. A forked holder then voids G in its
    // own transaction (void() takes the order lock first) and commits only
    // once it sees the act's order-lock read waiting behind it. The act must
    // judge what the Void committed: refused as unavailable, naming R, with
    // nothing written.
    if (!(\function_exists('pcntl_fork') && \function_exists('pcntl_waitpid') && \function_exists('posix_kill'))) {
        $skip++;
        echo "  skip [CA-i7] (10) this PHP cannot fork (pcntl), so the concurrent Void cannot be run\n";
    } else {
        try {
            [$order10, [$line10L, $line10M]] = $orderOfI7('i7d', [['l', 2, 10.00], ['m', 2, 5.00]]);
            $noCharges10 = ['shipping' => [], 'fees' => []];
            $invoice10A = $issuePicked($order10, [$line10L => ['selected' => 1, 'quantity' => 2]], $noCharges10);
            $invoice10B = $issuePicked($order10, [$line10M => ['selected' => 1, 'quantity' => 2]], $noCharges10);
            $rule10 = $ruleOfI7($order10, 'i7d');
            $grant10 = $noteOfI7($order10, $invoice10A, [$discountOfI7($rule10, 1.00)]);
            $reversal10 = $noteOfI7($order10, $invoice10A, [$unitOfI7($line10L, 'Void replace i7d L', 10.00), $discountOfI7($rule10, -0.50)]);
            $cutToOneI7($line10L, 10.00);
            $note10NY = $noteOfI7($order10, $invoice10B, [$unitOfI7($line10M, 'Void replace i7d M', 5.00)]);
            $cutToOneI7($line10M, 5.00);
            $number10R = (string) $reversal10->number_formatted;
            $unrecordedBefore10 = $unrecordedOfI7($order10);
            $proposal10 = VoidAndReplace::propose((int) $note10NY->id, $super);
            $documents10 = $documentsOf($order10);
            $creditNext10 = $seriesNext($creditSeries);

            // The act's order-lock read, as the holder sees it waiting.
            $lockRead10 = "{$p}alfa_orders` WHERE `id` = {$order10} FOR UPDATE";
            $signals10 = rtrim(sys_get_temp_dir(), '/') . '/alfa_vr_i7_' . bin2hex(random_bytes(6));
            $holder10 = ['locked' => false, 'queued' => false, 'committed' => 0.0, 'error' => 'no answer from the holder'];
            $act10 = ['NOT RUN'];
            $window10 = [0.0, 0.0];

            if (!@mkdir($signals10, 0700) && !is_dir($signals10)) {
                throw new \RuntimeException('the race could not create its signal directory');
            }

            try {
                // A child inherits the parent's socket otherwise, and its end
                // would close the connection underneath the parent.
                $db->disconnect();
                $pid10 = pcntl_fork();

                if ($pid10 === 0) {
                    $said = ['locked' => false, 'queued' => false, 'committed' => 0.0, 'error' => ''];

                    // The holder tells none of this suite's listeners: they
                    // read the second connection, whose socket it shares.
                    foreach ($state['listeners'] as [$event, $listener]) {
                        $app->getDispatcher()->removeListener($event, $listener);
                    }

                    $GLOBALS['voidReplaceSuiteOracle'] = null;

                    try {
                        $db->connect();
                        $db->transactionStart();
                        DocumentIssuer::void(
                            documentId: (int) $grant10->id,
                            reason: 'void replace suite: [CA-i7] (10) the concurrent Void',
                            actorId: $superId,
                            manageTransaction: false,
                        );
                        $said['locked'] = true;
                        file_put_contents($signals10 . '/locked', '1');
                        $until = microtime(true) + 20.0;

                        while (!$said['queued'] && microtime(true) < $until) {
                            $said['queued'] = (int) $db->setQuery(
                                'SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID <> CONNECTION_ID() AND INFO LIKE '
                                . $db->quote('%' . $lockRead10 . '%')
                            )->loadResult() > 0;

                            if (!$said['queued']) {
                                usleep(10000);
                            }
                        }

                        $db->transactionCommit();
                        $said['committed'] = microtime(true);
                    } catch (\Throwable $e) {
                        $said['error'] = $e::class . ': ' . $e->getMessage();
                    }

                    file_put_contents($signals10 . '/said', (string) json_encode($said));
                    // The child ends without the shutdown functions it
                    // inherited: the fixtures are the parent's to remove.
                    posix_kill(getmypid(), \defined('SIGKILL') ? \SIGKILL : 9);

                    for (;;) {
                        sleep(60);
                    }
                }

                $db->connect();

                if ($pid10 === -1) {
                    throw new \RuntimeException('the holder could not be forked');
                }

                $waitUntil10 = microtime(true) + 30.0;

                while (!is_file($signals10 . '/locked') && !is_file($signals10 . '/said') && microtime(true) < $waitUntil10) {
                    usleep(2000);
                }

                if (is_file($signals10 . '/locked')) {
                    $window10[0] = microtime(true);
                    $act10 = $refusalOfI7(static function () use ($note10NY, $proposal10, $super, &$state): void {
                        $made = VoidAndReplace::execute((int) $note10NY->id, 'void replace suite: [CA-i7] (10) the act', (string) $proposal10->fingerprint, $super);
                        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $made->id);
                    });
                    $window10[1] = microtime(true);
                }

                $reapUntil10 = microtime(true) + 30.0;

                while (pcntl_waitpid($pid10, $exit10, \WNOHANG) === 0) {
                    if (microtime(true) > $reapUntil10) {
                        posix_kill($pid10, \defined('SIGKILL') ? \SIGKILL : 9);
                        pcntl_waitpid($pid10, $exit10);
                        break;
                    }

                    usleep(20000);
                }
            } finally {
                if (!$db->connected()) {
                    $db->connect();
                }

                $said10 = json_decode((string) @file_get_contents($signals10 . '/said'), true);
                $holder10 = \is_array($said10) ? $said10 : $holder10;

                foreach (glob($signals10 . '/*') ?: [] as $file) {
                    @unlink($file);
                }

                @rmdir($signals10);
            }

            $committed10 = (float) ($holder10['committed'] ?? 0.0);

            $check('[CA-i7] (10) a Void of G that commits while the replacement of NY waits on the order lock is seen by that act: queued behind the Void, it is refused as unavailable naming R, and nothing is written',
                [
                    'non_vacuous' => [$unrecordedBefore10, $proposal10->available, $proposal10->fingerprint !== ''],
                    'holder'      => [$holder10['locked'] ?? false, $holder10['queued'] ?? false, $holder10['error'] ?? ''],
                    'queued'      => $committed10 > 0.0 && $window10[0] < $committed10 && $window10[1] >= $committed10,
                    'act'         => $act10,
                    'written'     => [
                        $status((int) $grant10->id), $status((int) $note10NY->id), $successorsOf((int) $note10NY->id),
                        $documentsOf($order10), $seriesNext($creditSeries), $replacedRowsOfI7($order10), $unrecordedOfI7($order10),
                    ],
                ],
                [
                    'non_vacuous' => [[], true, true],
                    'holder'      => [true, true, ''],
                    'queued'      => true,
                    // Re-authored 2026-09-26 (unit B5 fix pass, reviews RV-F3
                    // and F3): the replacement's own refusal, naming NY and R.
                    'act'         => ['COM_ALFA_CREDIT_UNAVAILABLE_REPLACEMENT', [(string) $note10NY->number_formatted, $number10R]],
                    'written'     => [
                        DocumentHelper::STATUS_VOIDED, DocumentHelper::STATUS_ISSUED, 0,
                        $documents10, $creditNext10, 0, [[(int) $reversal10->id, $number10R]],
                    ],
                ]);
        } catch (\Throwable $e) {
            $fail++;
            echo '  FAIL [CA-i7] (10) raised ', $e::class, ': ', $e->getMessage(), "\n";
        }
    }

    // ── [R44] a charge-only note of a restoring credit type moved no stock ──
    // core.credit_invoice restores stock, so every note of it used to be
    // barred as stock-moving. One that carries no item line moved nothing, so
    // it is replaced like any other (ruling 1's buyer correction needs it). The
    // invoice and the note sit on non-default fixture series; the replacements
    // take the type's default series by ruling 3. Since 2026-09-28 (HYGIENE)
    // the note's type is the run's restoring credit type, shaped as
    // core.credit_invoice, so that default series is the run's own too.
    $restoreCreditSeries = $makeSeries($restoreAlias, 'VRK' . substr($run, 0, 4), 0);
    [$orderY, $lineY] = $makeOrder('y', 4);
    $shipY = $addParcel($orderY, 'Courier', 5.00, 6.20);
    $invoiceY = DocumentIssuer::issue([
        'doc_type' => $invoiceAlias, 'id_order' => $orderY, 'id_series' => $otherInvoiceSeries, 'language' => $language,
        'buyer_name' => 'Core Credit Buyer ' . $run, 'buyer_vat_number' => 'EL123456789',
        'lines' => DocumentDraft::lines(
            orderId: $orderY, docType: $invoiceAlias, picks: [$lineY => ['selected' => 1, 'quantity' => 4]],
            chargePicks: ['shipping' => [$shipY], 'fees' => [], 'rules' => []], correctsId: 0, language: $language,
        ),
    ], true, false);
    $state['documents'][] = FixtureIds::id('alfa_documents', (int) $invoiceY->id);
    $setShipping($shipY, 2.50, 3.10);
    $cutY = IncrementalCorrection::propose($orderY, (int) $invoiceY->id, $super);
    [$noteY, $noteErrY] = $cutY->available
        ? $attempt(static fn () => DocumentIssuer::issue(['id_series' => $restoreCreditSeries] + $cutY->draft))
        : [null, 'no proposal: ' . $cutY->reason];

    if ($noteY) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $noteY->id);
    }

    $previewLines = static fn (?object $proposal): array => $proposal && $proposal->preview ? array_map(
        static fn ($l): array => [(string) $l->line_type, (int) ($l->id_source ?? 0), $minor($l->total_tax_incl), $minor($l->total_tax_excl), $minor($l->tax_amount)],
        $proposal->preview->lines,
    ) : [];
    $landedLines = static fn (int $documentId): array => array_map(
        static fn (array $l): array => [(string) $l['line_type'], (int) $l['id_source'], $minor($l['total_tax_incl']), $minor($l['total_tax_excl']), $minor($l['tax_amount'])],
        (array) $oracle->setQuery(
            "SELECT line_type, COALESCE(id_source, 0) AS id_source, total_tax_incl, total_tax_excl, tax_amount FROM `{$p}alfa_document_items` WHERE id_document = {$documentId} ORDER BY id"
        )->loadAssocList(),
    );
    $shippingCredit = [[DocumentHelper::LINE_SHIPPING, $shipY, 310, 250, 60]];

    $proposalY1 = $noteY ? VoidAndReplace::propose((int) $noteY->id, $super) : null;
    [$replacementY1, $errY1] = $proposalY1 && $proposalY1->available
        ? $attempt(static fn () => VoidAndReplace::execute((int) $noteY->id, 'void replace suite: charge-only restoring note', $proposalY1->fingerprint, $super))
        : [null, 'not offered: ' . ($proposalY1->reason ?? $noteErrY)];

    if ($replacementY1) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $replacementY1->id);
    }

    $factsY = ReconciliationFacts::forOrder($orderY);
    $proposalY2 = $replacementY1 ? VoidAndReplace::propose((int) $replacementY1->id, $super) : null;
    [$replacementY2, $errY2] = $proposalY2 && $proposalY2->available
        ? $attempt(static fn () => VoidAndReplace::execute((int) $replacementY1->id, 'void replace suite: charge-only restoring note, again', $proposalY2->fingerprint, $super))
        : [null, 'not offered: ' . ($proposalY2->reason ?? $errY1)];

    if ($replacementY2) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $replacementY2->id);
    }

    $chargeOnlyIds = array_filter([(int) ($noteY->id ?? 0), (int) ($replacementY1->id ?? 0), (int) ($replacementY2->id ?? 0)]);
    // What §14 guards is a physical MOVEMENT. Voiding a restore-type note
    // still journals its reversal command even when there was nothing to
    // reverse — a command with no movement — so the arm counts movements
    // booked under these documents' operations, not the command rows
    // (re-authored 2026-09-24 after the first run: 2 commands, 0 movements).
    $operationsY = (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_inventory_movements` m
           JOIN `{$p}alfa_inventory_operations` o ON o.operation_id = m.operation_id
          WHERE o.source_type = 'document' AND o.source_id IN (" . (implode(',', $chargeOnlyIds) ?: '0') . ')'
    )->loadResult();

    // …and a note of that restoring type that DOES carry an item line stays barred.
    [$orderY2, $lineY2] = $makeOrder('y2', 2);
    $invoiceY2 = $invoice($orderY2, $lineY2, 2, $otherInvoiceSeries);
    $setQuantity($lineY2, 1);
    // Its corrected invoice's frozen buyer (owner ruling 3, re-authored 2026-09-24).
    $itemNoteY2 = DocumentIssuer::issue([
        'doc_type' => $restoreAlias, 'id_order' => $orderY2, 'id_series' => $restoreCreditSeries,
        'id_corrects' => (int) $invoiceY2->id, 'language' => $language,
        'lines' => OrderItemLines::buildCreditLines(
            correctsId: (int) $invoiceY2->id, picks: [$lineY2 => ['selected' => 1, 'quantity' => 1]]),
    ] + DocumentIssuer::frozenBuyer($invoiceY2), true, false);
    $state['documents'][] = FixtureIds::id('alfa_documents', (int) $itemNoteY2->id);
    [$forcedY2Made, $forcedY2] = $attempt(static fn () => DocumentIssuer::replace(
        (int) $itemNoteY2->id, 'void replace suite: item note forced',
        static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById((int) $itemNoteY2->id)),
        str_repeat('0', 64), $superId,
    ));

    if ($forcedY2Made) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $forcedY2Made->id);
    }

    $check('[R44] ★ a proposer-issued shipping-only note of a credit type that restores stock (core.credit_invoice\'s shape; 3,10 of 6,20) is offered Void & Replace and replaced by exactly the shipping drift left — id_corrects the invoice, id_replaces the note, preview == landed — with no stock movement, the facts still reconciled, and a second replacement keeps id_corrects; a note of that type WITH an item line stays barred',
        [
            'non_vacuous' => [$cutY->draft['doc_type'] ?? '', DocumentHelper::stockEffectOf($restoreAlias), $noteY ? $landedLines((int) $noteY->id) : $noteErrY],
            'offered'     => [$proposalY1->available ?? null, $proposalY1->reason ?? null, $previewLines($proposalY1)],
            'first'       => $replacementY1 ? [
                $landedLines((int) $replacementY1->id), (int) $replacementY1->id_corrects, (int) $replacementY1->id_replaces,
                (string) $replacementY1->doc_type, $status((int) $noteY->id),
            ] : $errY1,
            'facts'       => [$factsY->needs_reconciliation, $factsY->coverage->sales->pools->shipping->state ?? null],
            'second'      => $replacementY2 ? [
                $previewLines($proposalY2), $landedLines((int) $replacementY2->id), (int) $replacementY2->id_corrects, (int) $replacementY2->id_replaces,
            ] : $errY2,
            'operations'  => $operationsY,
            'item_note'   => [
                VoidAndReplace::propose((int) $itemNoteY2->id, $super)->reason,
                str_contains($forcedY2, 'moved stock'),
                $status((int) $itemNoteY2->id), $successorsOf((int) $itemNoteY2->id),
            ],
        ],
        [
            'non_vacuous' => [$restoreAlias, DocumentHelper::STOCK_EFFECT_RESTORE, $shippingCredit],
            'offered'     => [true, '', $shippingCredit],
            'first'       => [$shippingCredit, (int) $invoiceY->id, (int) ($noteY->id ?? -1), $restoreAlias, DocumentHelper::STATUS_VOIDED],
            'facts'       => [false, ReconciliationFacts::STATE_FULL],
            'second'      => [$shippingCredit, $shippingCredit, (int) $invoiceY->id, (int) ($replacementY1->id ?? -1)],
            'operations'  => 0,
            'item_note'   => [CorrectionStrategies::REASON_STOCK_MOVING, true, DocumentHelper::STATUS_ISSUED, 0],
        ]);

    // ── [R44b] …but not when its replacement would carry goods ──────────────
    // The order then loses a unit, so the note's replacement would credit an
    // item on a type that restores stock: the issuer refuses a replacement
    // that moves stock, so the screen does not offer it, and the act forced
    // past the screen with its own fingerprint rolls back whole.
    $headY = (int) ($replacementY2->id ?? 0);
    $setQuantity($lineY, 3);
    $documentsY = $documentsOf($orderY);
    $goodsProposal = $headY > 0 ? VoidAndReplace::propose($headY, $super) : null;
    $builderY = static fn (): ?array => VoidAndReplace::buildDraft(DocumentHelper::getById($headY));
    [$goodsMade, $goodsForced] = $headY > 0 ? $attempt(static function () use ($headY, $builderY, $superId) {
        $built = DocumentIssuer::previewReplacement($headY, $builderY);

        return DocumentIssuer::replace($headY, 'void replace suite: goods on a restore type', $builderY,
            DocumentIssuer::draftFingerprint($built->draft, $built->preview), $superId);
    }) : [null, 'no head'];

    if ($goodsMade) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $goodsMade->id);
    }

    $check('[R44b] ★ a charge-only note of that restoring type whose replacement would now carry an item is NOT offered (stock_moving), and forced past the screen the issuer rolls the act back: nothing voided, nothing issued',
        [
            'screen'  => [$goodsProposal->available ?? null, $goodsProposal->reason ?? null],
            'issuer'  => str_contains($goodsForced, 'would move stock'),
            'written' => [$status($headY), $successorsOf($headY), $documentsOf($orderY)],
        ],
        [
            'screen'  => [false, CorrectionStrategies::REASON_STOCK_MOVING],
            'issuer'  => true,
            'written' => [DocumentHelper::STATUS_ISSUED, 0, $documentsY],
        ]);

    // ── [T0b] a credit of this run's own documents takes this run's type ────
    // 2026-09-29 (HYGIENE fix pass): with this run's types after the shop's,
    // the first credit type of the registry is the shop's, whose default
    // series is the shop's. A credit correction of a sales document of this
    // run finds this run's credit type by name instead.
    $creditTypeFor = new \ReflectionMethod(IncrementalCorrection::class, 'creditTypeFor');

    $check('[T0b] a credit correction of a sales document of this run takes this run\'s credit type by name, never the shop\'s first one: the plain sales type\'s stock-free credit type, the invoice-shaped type\'s restoring one',
        [$creditTypeFor->invoke(null, (int) $sourceK1->id), $creditTypeFor->invoke(null, (int) $invoiceY->id)],
        [$creditAlias, $restoreAlias]);

    // ── [R45] a line whose VAT runs against its gross is never issued ──────
    // Defence in depth in the issuer (money#2). The parcel's net rose above
    // its gross delta (6,20/5,00 invoiced, now 9,30/8,23), and the sales
    // builder states the 3,10 delta with a 3,23 net: VAT −0,13 on a positive
    // gross. preview() and issue() refuse it alike, in the issuer's words.
    [$orderR4, $lineR4] = $makeOrder('r4', 4);
    $shipR4 = $addParcel($orderR4, 'Courier', 5.00, 6.20);
    $issuePicked($orderR4, [$lineR4 => ['selected' => 1, 'quantity' => 4]], ['shipping' => [$shipR4], 'fees' => [], 'rules' => []]);
    $setShipping($shipR4, 8.23, 9.30);
    $draftR4 = [
        'doc_type' => $salesAlias, 'id_order' => $orderR4, 'id_series' => $salesSeries, 'language' => $language,
        'buyer_name' => 'Charge Buyer ' . $run,
        'lines' => DocumentDraft::lines(
            orderId: $orderR4, docType: $salesAlias, picks: [], chargePicks: ['shipping' => [$shipR4], 'fees' => [], 'rules' => []],
            correctsId: 0, language: $language,
        ),
    ];
    $previewR4 = DocumentIssuer::preview($draftR4);
    $documentsR4 = $documentsOf($orderR4);
    $nextR4 = $seriesNext($salesSeries);
    [$madeR4, $issuedR4] = $attempt(static fn () => DocumentIssuer::issue($draftR4, true, false));

    if ($madeR4) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $madeR4->id);
    }

    $opposite = "a line's VAT never has the opposite sign of its gross";

    $check('[R45] ★ a charge line with VAT −0,13 against a gross of 3,10 (net 3,23) previews INVALID and issue() refuses it in the same words — nothing is written, no number is drawn',
        [
            'non_vacuous' => array_map(static fn (array $l): array => [$minor($l['total_tax_incl']), $minor($l['total_tax_excl'])], $draftR4['lines']),
            'preview'     => [$previewR4->valid, str_contains($previewR4->reason, $opposite)],
            'issue'       => str_contains($issuedR4, $opposite),
            'written'     => [$documentsOf($orderR4), $seriesNext($salesSeries)],
        ],
        [
            'non_vacuous' => [[310, 323]],
            'preview'     => [false, true],
            'issue'       => true,
            'written'     => [$documentsR4, $nextR4],
        ]);

    // ═══════════════════════════════════════════════════════════════════════
    // M — the log FILES around a rolled-back and a committed act (owner
    // ruling): the database audit is authoritative; a file line may record an
    // attempt, but never a success that a rollback then undid
    // ═══════════════════════════════════════════════════════════════════════
    $logPath = rtrim((string) $app->get('log_path', JPATH_ADMINISTRATOR . '/logs'), '/');
    $creditLog = $logPath . '/com_alfa.credit.log.php';
    $documentsLog = $logPath . '/com_alfa_documents.php';
    $logSize = static function (string $file): int {
        clearstatcache(true, $file);

        return is_file($file) ? (int) filesize($file) : 0;
    };
    $logSince = static function (string $file, int $offset) use ($logSize): string {
        if ($logSize($file) <= $offset) {
            return '';
        }

        $handle = fopen($file, 'rb');

        if ($handle === false) {
            return '';
        }

        try {
            fseek($handle, $offset);

            return (string) stream_get_contents($handle);
        } finally {
            fclose($handle);
        }
    };

    /** Each appended line naming a document, classified by what it claims. */
    $claims = static function (string $text, int $documentId): array {
        $out = [];

        foreach (explode("\n", $text) as $line) {
            if (!preg_match('/#' . $documentId . '\b/', $line)) {
                continue;
            }

            $out[] = match (true) {
                str_contains($line, 'rolled back')   => 'rolled_back',
                str_contains($line, 'staged')        => 'staged',
                str_contains($line, 'committed')     => 'committed',
                default                              => 'unqualified',
            };
        }

        return $out;
    };

    // Every committed line from here on is witnessed: what the second
    // connection saw at the instant it was logged (round 2, 2026-09-24). The
    // arms below ask that each one saw its row already committed.
    \Joomla\CMS\Log\Log::addLogger(
        ['logger' => 'callback', 'callback' => 'voidReplaceSuiteCommitWitness'],
        \Joomla\CMS\Log\Log::ALL,
        ['com_alfa.documents', 'com_alfa.credit'],
    );

    /** The witnessed committed lines about one document since a mark. */
    $witnessedSince = static fn (int $mark, int $documentId): array => array_values(array_filter(
        \array_slice($GLOBALS['voidReplaceSuiteWitnessed'], $mark),
        static fn (array $seen): bool => $seen['source'] === $documentId,
    ));

    $walletCustomer = (object) [
        'name' => 'Void Replace Wallet ' . $run, 'username' => 'voidreplace.wallet.' . $run,
        'email' => 'voidreplace.wallet.' . $run . '@example.test', 'password' => '', 'block' => 0,
        'sendEmail' => 0, 'registerDate' => gmdate('Y-m-d H:i:s'), 'params' => '{}',
    ];
    $db->insertObject('#__users', $walletCustomer, 'id');
    $state['users'][] = FixtureIds::id('users', (int) $walletCustomer->id);

    [$orderN, $lineN] = $makeOrder('n', 4, (int) $walletCustomer->id);
    PaymentLedger::create([
        'id_order' => $orderN, 'payment_type' => PaymentLedger::TYPE_PAYMENT,
        'transaction_status' => PaymentLedger::STATUS_COMPLETED, 'amount' => 49.60,
        'id_payment_method' => 0, 'payment_method' => 'Void replace suite',
    ]);
    $invoiceN = $issueWithBuyer($orderN, $lineN, 4, $salesAlias, $salesSeries, $invoiceBuyer);
    $setQuantity($lineN, 3);
    // Its corrected invoice's frozen buyer (owner ruling 3, re-authored 2026-09-24).
    $noteN = DocumentIssuer::issue([
        'doc_type' => $creditAlias, 'id_order' => $orderN, 'id_series' => $creditSeries, 'id_corrects' => (int) $invoiceN->id, 'language' => $language,
        'lines' => OrderItemLines::buildCreditLines(correctsId: (int) $invoiceN->id,
            picks: [$lineN => ['selected' => 1, 'quantity' => 1]]),
    ] + DocumentIssuer::frozenBuyer($invoiceN), true, false);
    $state['documents'][] = FixtureIds::id('alfa_documents', (int) $noteN->id);
    $applyMark = $logSize($creditLog);
    $witnessMark = \count($GLOBALS['voidReplaceSuiteWitnessed']);
    CustomerCreditLedger::applyCreditNote(document: $noteN, userId: (int) $walletCustomer->id);
    $applyWitnessed = $witnessedSince($witnessMark, (int) $noteN->id);
    $applyText = $logSince($creditLog, $applyMark);
    $setQuantity($lineN, 2);

    // ── [R42] a wallet credit's committed line comes from its owner ─────────
    // write() joins applyCreditNote()'s transaction, so it can only say
    // STAGED; the committed line is applyCreditNote()'s, after its own COMMIT
    // (2026-09-24). Without it the log would hold no success line at all.
    $committedLine = array_values(array_filter(
        explode("\n", $applyText),
        static fn (string $l): bool => str_contains($l, ' committed: user ') && preg_match('/#' . (int) $noteN->id . '\b/', $l) === 1,
    ));

    $check('[R42] crediting a note to the wallet logs the entry STAGED inside the transaction and then COMMITTED once, by the transaction\'s owner, with the amount and the balance — and when the committed line was written a second connection already saw the credit row',
        [
            'lines'     => $claims($applyText, (int) $noteN->id),
            'figure'    => $committedLine !== [] && str_contains($committedLine[0], 'user ' . (int) $walletCustomer->id . ', ')
                && str_contains($committedLine[0], '(credit_note #' . (int) $noteN->id . ')'),
            'witnessed' => $applyWitnessed,
        ],
        [
            'lines'     => ['staged', 'committed'],
            'figure'    => true,
            'witnessed' => [['line' => 'credit', 'type' => 'credit', 'source' => (int) $noteN->id, 'saw' => ['credit']]],
        ]);
    $proposalN = VoidAndReplace::propose((int) $noteN->id, $super);

    // ── [R34] rolled back after the wallet reversal ran ─────────────────────
    $walletN = $minor(CustomerCreditLedger::balance((int) $walletCustomer->id));
    $noteEntries = static fn (): int => (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions` WHERE source_type = 'credit_note' AND source_id = " . (int) $noteN->id
    )->loadResult();
    $entriesN = $noteEntries();
    $activityN = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderN}")->loadResult();
    $creditNext = $seriesNext($creditSeries);

    // Re-authored 2026-10-08 (release unit ATOMICITY, owner card w23 A): onDocumentBeforeIssue
    // is asked before the act's transaction, so its veto stops the act before the void and
    // the wallet reversal. The act is failed AFTER them by the caller's own last check before
    // a number is drawn.
    $creditMark = $logSize($creditLog);
    $documentsMark = $logSize($documentsLog);
    [$madeN, $rolledBack] = $attempt(static fn () => VoidAndReplace::execute(
        (int) $noteN->id, 'void replace suite: logged rollback', $proposalN->fingerprint, $super, null,
        static function (): void {
            throw new \RuntimeException('vetoed after the wallet reversal by the run');
        },
    ));
    $creditText = $logSince($creditLog, $creditMark);
    $documentsText = $logSince($documentsLog, $documentsMark);

    if ($madeN) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $madeN->id);
    }

    $rolledLine = array_values(array_filter(explode("\n", $documentsText), static fn (string $l): bool => str_contains($l, 'rolled back') && str_contains($l, '#' . (int) $noteN->id)));

    $check('[R34] ★ a replacement rolled back AFTER the wallet reversal ran leaves no file line claiming that reversal happened — only the staged wording — and the documents log says the act rolled back, naming the source; the database is unchanged',
        [
            'failed'    => str_contains($rolledBack, 'vetoed'),
            'credit'    => $claims($creditText, (int) $noteN->id),
            'documents' => $claims($documentsText, (int) $noteN->id),
            'names'     => $rolledLine !== [] && str_contains($rolledLine[0], (string) $noteN->number_formatted)
                && str_contains($rolledLine[0], 'nothing was voided or issued'),
            'database'  => [
                $status((int) $noteN->id), $minor(CustomerCreditLedger::balance((int) $walletCustomer->id)), $noteEntries(),
                (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderN}")->loadResult(),
                $successorsOf((int) $noteN->id), $seriesNext($creditSeries),
            ],
        ],
        [
            'failed'    => true,
            'credit'    => ['staged'],
            'documents' => ['rolled_back'],
            'names'     => true,
            'database'  => [DocumentHelper::STATUS_ISSUED, $walletN, $entriesN, $activityN, 0, $creditNext],
        ]);

    // ── [R35] the same act, committed ──────────────────────────────────────
    $creditMark = $logSize($creditLog);
    $documentsMark = $logSize($documentsLog);
    $witnessMark = \count($GLOBALS['voidReplaceSuiteWitnessed']);
    [$replacementN, $errN] = $attempt(static fn () => VoidAndReplace::execute((int) $noteN->id, 'void replace suite: logged commit', $proposalN->fingerprint, $super));
    $commitWitnessed = $witnessedSince($witnessMark, (int) $noteN->id);
    $creditText = $logSince($creditLog, $creditMark);
    $documentsText = $logSince($documentsLog, $documentsMark);

    if ($replacementN) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $replacementN->id);
    }

    $committedLine = array_values(array_filter(explode("\n", $documentsText), static fn (string $l): bool => str_contains($l, 'committed') && str_contains($l, '#' . (int) $noteN->id)));

    $check('[R35] ★ committed, the same act writes the staged wallet line and THEN the committed one, and the documents log records the replacement as committed, naming both numbers and both ids — each committed line written only once a second connection already saw its row committed',
        [
            'made'      => $replacementN ? $status((int) $replacementN->id) : $errN,
            'credit'    => $claims($creditText, (int) $noteN->id),
            'documents' => $claims($documentsText, (int) $noteN->id),
            'names'     => $replacementN && $committedLine !== []
                && str_contains($committedLine[0], (string) $noteN->number_formatted)
                && str_contains($committedLine[0], (string) $replacementN->number_formatted)
                && str_contains($committedLine[0], '#' . (int) $replacementN->id),
            'witnessed' => $commitWitnessed,
        ],
        [
            'made'      => DocumentHelper::STATUS_ISSUED,
            'credit'    => ['staged', 'committed'],
            'documents' => ['committed'],
            'names'     => true,
            'witnessed' => [
                ['line' => 'documents', 'source' => (int) $noteN->id, 'saw' => [DocumentHelper::STATUS_ISSUED, (int) $noteN->id]],
                ['line' => 'credit', 'type' => 'debit', 'source' => (int) $noteN->id, 'saw' => ['credit', 'debit']],
            ],
        ]);

    // ── [R36] the envelope transaction lost mid-act ────────────────────────
    [$orderO, $lineO] = $makeOrder('o', 2);
    $sourceO = $issueWithBuyer($orderO, $lineO, 2, $salesAlias, $salesSeries, $invoiceBuyer);
    $fingerprintO = VoidAndReplace::propose((int) $sourceO->id, $super)->fingerprint;
    $countersO = [$seriesNext($salesSeries)];
    $documentsO = $documentsOf($orderO);

    // Ends the transaction behind the driver's back — what a server-side
    // deadlock does — then reopens one that still shows the source released,
    // so the only thing left to stop the act is noticing the envelope is gone.
    $losesEnvelope = static function () use ($db, $p, $sourceO): ?array {
        $draft = VoidAndReplace::buildDraft(DocumentHelper::getById((int) $sourceO->id));
        $db->setQuery('ROLLBACK')->execute();
        $db->setQuery('START TRANSACTION')->execute();
        $db->setQuery(
            "UPDATE `{$p}alfa_documents` SET status = " . DocumentHelper::STATUS_VOIDED . ' WHERE id = ' . (int) $sourceO->id
        )->execute();

        return $draft;
    };

    [$madeO, $lostEnvelope] = $attempt(static fn () => DocumentIssuer::replace(
        (int) $sourceO->id, 'void replace suite: envelope lost', $losesEnvelope, $fingerprintO, $superId,
    ));

    if ($madeO) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $madeO->id);
    }

    $check('[R36] ★ a builder that ends the envelope transaction is refused — replace() never continues without its transaction — and nothing is voided or issued',
        [
            'refused'    => str_contains($lostEnvelope, 'void and replace failed') && str_contains($lostEnvelope, 'transaction'),
            'source'     => $status((int) $sourceO->id),
            'successors' => $successorsOf((int) $sourceO->id),
            'documents'  => $documentsOf($orderO),
            'counters'   => [$seriesNext($salesSeries)],
        ],
        [
            'refused'    => true,
            'source'     => DocumentHelper::STATUS_ISSUED,
            'successors' => 0,
            'documents'  => $documentsO,
            'counters'   => $countersO,
        ]);

    // [CA-r1] (m) the same lost transaction, as staff read it.
    $writtenBeforeO = $writtenR1($orderO, (int) $sourceO->id);
    $lostO = $replaceRefusal(static fn () => DocumentIssuer::replace(
        (int) $sourceO->id, 'void replace suite: [CA-r1] (m)', $losesEnvelope, $fingerprintO, $superId,
    ));

    $check('[CA-r1] (m) ★ a replacement whose transaction ended while it was built is refused in the plain sentence naming the document, and nothing is written',
        ['refusal' => $lostO, 'written' => $writtenR1($orderO, (int) $sourceO->id)],
        ['refusal' => $plainR1('COM_ALFA_REPLACEMENT_REFUSED_TRANSACTION_LOST', (string) $sourceO->number_formatted), 'written' => $writtenBeforeO]);

    // ── [R37] an unwritable log after COMMIT ────────────────────────────────
    \Joomla\CMS\Log\Log::addLogger(
        ['logger' => 'callback', 'callback' => 'voidReplaceSuiteUnwritableLog'],
        \Joomla\CMS\Log\Log::ALL,
        ['com_alfa.documents'],
    );
    [$orderQ, $lineQ] = $makeOrder('q', 2);
    $sourceQ = $issueWithBuyer($orderQ, $lineQ, 2, $salesAlias, $salesSeries, $invoiceBuyer);
    $fingerprintQ = VoidAndReplace::propose((int) $sourceQ->id, $super)->fingerprint;
    $failingTail = static function (): void {
        throw new RuntimeException('void replace suite: a listener fails after commit');
    };
    $app->getDispatcher()->addListener('onDocumentIssued', $failingTail);
    $state['listeners'][] = ['onDocumentIssued', $failingTail];

    $GLOBALS['voidReplaceSuiteLogFails'] = true;
    [$replacementQ, $errQ] = $attempt(static fn () => VoidAndReplace::execute((int) $sourceQ->id, 'void replace suite: log unwritable', $fingerprintQ, $super));
    $GLOBALS['voidReplaceSuiteLogFails'] = false;
    $app->getDispatcher()->removeListener('onDocumentIssued', $failingTail);
    $landedQ = (int) $oracle->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_replaces = " . (int) $sourceQ->id)->loadResult();

    if ($landedQ > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $landedQ);
    }

    $check('[R37] an unwritable documents log and a failing listener after COMMIT never turn a committed Void & Replace into a reported failure: the act returns its replacement',
        [
            'returned'    => $errQ,
            'same'        => $replacementQ ? (int) $replacementQ->id === $landedQ : false,
            'source'      => $status((int) $sourceQ->id),
            'replacement' => $landedQ > 0 ? $status($landedQ) : 0,
        ],
        [
            'returned'    => '',
            'same'        => true,
            'source'      => DocumentHelper::STATUS_VOIDED,
            'replacement' => DocumentHelper::STATUS_ISSUED,
        ]);

    // ── [R39] a veto under an unwritable log is still reported as the veto ─
    // The catch path writes its rolled-back line after the rollback; a log that
    // cannot be written must drop that line, never throw in the veto's place.
    [$orderQ2, $lineQ2] = $makeOrder('q2', 2);
    $sourceQ2 = $issueWithBuyer($orderQ2, $lineQ2, 2, $salesAlias, $salesSeries, $fullBuyer);
    $fingerprintQ2 = VoidAndReplace::propose((int) $sourceQ2->id, $super)->fingerprint;
    $countersQ2 = [$seriesNext($salesSeries)];
    $documentsQ2 = $documentsOf($orderQ2);

    $app->getDispatcher()->addListener('onDocumentBeforeIssue', $veto);
    $GLOBALS['voidReplaceSuiteLogFails'] = true;
    [$madeQ2, $vetoedQ2] = $attempt(static fn () => VoidAndReplace::execute((int) $sourceQ2->id, 'void replace suite: vetoed, log unwritable', $fingerprintQ2, $super));
    $GLOBALS['voidReplaceSuiteLogFails'] = false;
    $app->getDispatcher()->removeListener('onDocumentBeforeIssue', $veto);

    if ($madeQ2) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $madeQ2->id);
    }

    $check('[R39] ★ a replacement vetoed while the documents log cannot be written fails with the VETO — the rolled-back line is dropped, never thrown in its place — and nothing is voided or issued',
        [
            'reported'   => [str_contains($vetoedQ2, 'vetoed'), str_contains($vetoedQ2, 'Cannot write to log file')],
            'source'     => $status((int) $sourceQ2->id),
            'successors' => $successorsOf((int) $sourceQ2->id),
            'documents'  => $documentsOf($orderQ2),
            'counters'   => [$seriesNext($salesSeries)],
        ],
        [
            'reported'   => [true, false],
            'source'     => DocumentHelper::STATUS_ISSUED,
            'successors' => 0,
            'documents'  => $documentsQ2,
            'counters'   => $countersQ2,
        ]);

    // ── [R40] a PLAIN void of a wallet-settled note logs its commit too ────
    [$orderN2, $lineN2] = $makeOrder('n2', 2, (int) $walletCustomer->id);
    PaymentLedger::create([
        'id_order' => $orderN2, 'payment_type' => PaymentLedger::TYPE_PAYMENT,
        'transaction_status' => PaymentLedger::STATUS_COMPLETED, 'amount' => 24.80,
        'id_payment_method' => 0, 'payment_method' => 'Void replace suite',
    ]);
    $invoiceN2 = $issueWithBuyer($orderN2, $lineN2, 2, $salesAlias, $salesSeries, $fullBuyer);
    $setQuantity($lineN2, 1);
    // Its corrected invoice's frozen buyer (owner ruling 3, re-authored 2026-09-24).
    $noteN2 = DocumentIssuer::issue([
        'doc_type' => $creditAlias, 'id_order' => $orderN2, 'id_series' => $creditSeries, 'id_corrects' => (int) $invoiceN2->id, 'language' => $language,
        'lines' => OrderItemLines::buildCreditLines(correctsId: (int) $invoiceN2->id,
            picks: [$lineN2 => ['selected' => 1, 'quantity' => 1]]),
    ] + DocumentIssuer::frozenBuyer($invoiceN2), true, false);
    $state['documents'][] = FixtureIds::id('alfa_documents', (int) $noteN2->id);
    CustomerCreditLedger::applyCreditNote(document: $noteN2, userId: (int) $walletCustomer->id);
    $netN2 = $minor(CustomerCreditLedger::creditNoteNet((int) $noteN2->id));

    $creditMark = $logSize($creditLog);
    $witnessMark = \count($GLOBALS['voidReplaceSuiteWitnessed']);
    [$voidedN2, $voidErrN2] = $attempt(static fn () => DocumentIssuer::void(documentId: (int) $noteN2->id, reason: 'void replace suite: plain void, wallet-settled'));
    $creditText = $logSince($creditLog, $creditMark);
    $voidWitnessed = $witnessedSince($witnessMark, (int) $noteN2->id);

    $check('[R40] ★ a PLAIN void of a wallet-settled credit note, outside Void & Replace, writes the staged wallet line inside its transaction and then the COMMITTED one after its own commit, naming the note — which a second connection already saw committed — and the wallet is given back',
        [
            'voided'    => $voidedN2 ? $status((int) $noteN2->id) : $voidErrN2,
            'credit'    => $claims($creditText, (int) $noteN2->id),
            'net'       => [$netN2, $minor(CustomerCreditLedger::creditNoteNet((int) $noteN2->id))],
            'witnessed' => $voidWitnessed,
        ],
        [
            'voided'    => DocumentHelper::STATUS_VOIDED,
            'credit'    => ['staged', 'committed'],
            'net'       => [1240, 0],
            'witnessed' => [['line' => 'credit', 'type' => 'debit', 'source' => (int) $noteN2->id, 'saw' => ['credit', 'debit']]],
        ]);

    // ── [R41] no arm drew a number from the real series ─────────────────────
    // A classification, not the series counter: other suites issue on the
    // real series concurrently, so their next_number is not this run's to
    // compare. A number is drawn only by a document that lands, so no document
    // of these orders on those series means no number taken from them.
    // Re-authored 2026-09-28 (HYGIENE): every order of the run, against every
    // series the shop had before it (the baseline arms drew from the shop's
    // invoice default before); the follow-up arms still land on their own.
    $followUpOrders = implode(',', array_map('intval', \array_slice($state['orders'], $followUpFrom)));
    $runOrders = implode(',', array_map('intval', $state['orders'])) ?: '0';

    $check('[R41] every arm issued and replaced on its OWN fixture series: not one of this run\'s documents drew a number from a series the shop had before the run',
        [
            'real_series'  => (int) $oracle->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order IN ({$runOrders}) AND id_series IN (" . (implode(',', $shopSeriesIds) ?: '0') . ')'
            )->loadResult(),
            'on_fixture'   => (int) $oracle->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order IN ({$followUpOrders}) AND id_series = {$salesSeries}"
            )->loadResult() > 0,
        ],
        ['real_series' => 0, 'on_fixture' => true]);

    // ═══════════════════════════════════════════════════════════════════════
    // SOURCE GUARDS
    // ═══════════════════════════════════════════════════════════════════════
    $issuerCode = \SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Document/DocumentIssuer.php');
    $serviceCode = \SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Document/VoidAndReplace.php');

    $check('[R17c/G] no replacement path sets id_corrects to the replaced document, and provenance is written only through id_replaces',
        [
            'service_no_corrects_source' => !preg_match('/id_corrects\'\]\s*=\s*\$source->id\b|id_corrects\'\s*=>\s*\(int\)\s*\$source->id\b/', $serviceCode),
            'issuer_sets_replaces'       => str_contains($issuerCode, "\$draft['id_replaces'] = \$sourceId;"),
        ],
        ['service_no_corrects_source' => true, 'issuer_sets_replaces' => true]);

    // ── [CA-r1] (o) the wallet spent between the preview and the Replace ───
    // 2026-09-26 (unit B5 fix pass, review RV-F5, reproduced by the review's
    // probe RV-2): a note that put 12,40 into its customer's wallet is
    // previewed for Replace while the credit is still there; the customer
    // then spends it, and the confirmed Replace is posted through the
    // controller. Voiding the note cannot take the credit back, so the act is
    // refused under the order lock before anything is voided, in the plain
    // sentence naming the note, never in the issuer's or the ledger's words.
    try {
        $customerO = (object) [
            'name' => 'Void Replace R1O ' . $run, 'username' => 'voidreplace.r1o.' . $run,
            'email' => 'voidreplace.r1o.' . $run . '@example.test', 'password' => '', 'block' => 0,
            'sendEmail' => 0, 'registerDate' => gmdate('Y-m-d H:i:s'), 'params' => '{}',
        ];
        $db->insertObject('#__users', $customerO, 'id');
        $state['users'][] = FixtureIds::id('users', (int) $customerO->id);
        [$orderO, $lineO] = $makeOrder('r1o', 4, (int) $customerO->id);
        PaymentLedger::create([
            'id_order' => $orderO, 'payment_type' => PaymentLedger::TYPE_PAYMENT,
            'transaction_status' => PaymentLedger::STATUS_COMPLETED, 'amount' => 49.60,
            'id_payment_method' => 0, 'payment_method' => 'Void replace suite [CA-r1] (o)',
        ]);
        $invoiceO = $invoice($orderO, $lineO, 4, $otherInvoiceSeries);
        $setQuantity($lineO, 3);
        $noteO = DocumentIssuer::issue([
            'doc_type' => $creditAlias, 'id_order' => $orderO, 'id_series' => $creditSeries, 'id_corrects' => (int) $invoiceO->id, 'language' => $language,
            'lines' => OrderItemLines::buildCreditLines(correctsId: (int) $invoiceO->id, picks: [$lineO => ['selected' => 1, 'quantity' => 1]]),
        ] + DocumentIssuer::frozenBuyer($invoiceO), true, false);
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $noteO->id);
        CustomerCreditLedger::applyCreditNote(document: $noteO, userId: (int) $customerO->id);
        $setQuantity($lineO, 2);
        $proposalO = VoidAndReplace::propose((int) $noteO->id, $super);
        $walletO = CustomerCreditLedger::balance((int) $customerO->id);
        CustomerCreditLedger::debit(userId: (int) $customerO->id, amount: $walletO, note: 'Void replace suite [CA-r1] (o): the customer spends the wallet');
        $creditNextO = $seriesNext($creditSeries);
        $documentsO = $documentsOf($orderO);
        $postedO = $post('replaceDocument', [
            'id_order'    => (string) $orderO,
            'id_source'   => (string) $noteO->id,
            'reason'      => 'void replace suite: [CA-r1] (o)',
            'fingerprint' => (string) $proposalO->fingerprint,
        ]);
        $app->setUserState('com_alfa.edit.order.replacement.' . (int) $noteO->id, null);
        // 2026-10-02 (unit WALLET-WORDS, W7: one term, "the customer's credit
        // account", in the sentences these flows show). A Replace opened after
        // the spend is refused in its modal: the reason, and under it the
        // detail VoidAndReplace::walletShortfall() writes, which said "left in
        // the wallet". Leg 'modal'.
        $proposalSpentO = VoidAndReplace::propose((int) $noteO->id, $super);
        // 2026-10-05 (unit SMALL-FIXES, item 2): the detail printed its figures
        // at a fixed two decimals with no currency ("12.40 credited, 0.00 left
        // ..."); it prints them as every other sentence does, in the order's
        // currency at its scale, so the leg reads the order's money.
        $moneyO = static fn (float $amount): string => Money::of($amount, OrderCurrency::of(orderId: $orderO))->format();

        $check('[CA-r1] (o) ★ a Replace confirmed after the customer spent the wallet credit its note gave is refused before anything is voided, in the plain sentence naming the note, escaped and alone, never the issuer\'s or the ledger\'s words; nothing is written and the wallet stays as the spend left it',
            [
                'non_vacuous' => [$proposalO->available, $proposalO->fingerprint !== '', $walletO, CustomerCreditLedger::balance((int) $customerO->id)],
                'banner'      => [$postedO['thrown'], $postedO['errors'], $postedO['success']],
                'technical'   => (bool) array_filter($postedO['errors'], static fn (string $m): bool => str_contains($m, 'DocumentIssuer') || str_contains($m, 'CustomerCreditLedger') || preg_match('/(?<!&)#\d/', $m) === 1),
                'modal'       => [
                    $proposalSpentO->available, $proposalSpentO->reason,
                    (string) $proposalSpentO->detail,
                    preg_match('/^12,40\D.* credited, 0,00\D.* left in the customer\'s credit account$/u', (string) $proposalSpentO->detail),
                    preg_match('/wallet|store[ -]credit/i', (string) $proposalSpentO->detail),
                ],
                'written'     => [
                    $status((int) $noteO->id), $successorsOf((int) $noteO->id), $documentsOf($orderO), $seriesNext($creditSeries),
                    (int) $oracle->setQuery(
                        "SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions` WHERE source_type = 'credit_note' AND source_id = " . (int) $noteO->id
                    )->loadResult(),
                    CustomerCreditLedger::balance((int) $customerO->id),
                ],
            ],
            [
                'non_vacuous' => [true, true, 12.4, 0.0],
                'banner'      => ['', [htmlspecialchars(Text::sprintf('COM_ALFA_REPLACEMENT_REFUSED_WALLET_SPENT', (string) $noteO->number_formatted), ENT_QUOTES, 'UTF-8')], []],
                'technical'   => false,
                'modal'       => [false, VoidAndReplace::REASON_WALLET_SPENT, $moneyO(12.4) . ' credited, ' . $moneyO(0.0) . " left in the customer's credit account", 1, 0],
                'written'     => [DocumentHelper::STATUS_ISSUED, 0, $documentsO, $creditNextO, 1, 0.0],
            ]);
    } catch (\Throwable $e) {
        $fail++;
        echo '  FAIL [CA-r1] (o) raised ', $e::class, ': ', $e->getMessage(), "\n";
    }

    // ── [CA-r1] (o3) the same detail in a currency of three decimals ────────
    // 2026-10-05 (unit SMALL-FIXES, item 2): the detail cut every figure to two
    // decimals, so a note of 12,400 in a three-decimal currency read "12.40
    // credited". The shop's currency is a currency of three decimals for this
    // leg only (in this process, restored after it), so the order, its note
    // and the customer's credit account are all in it; the note puts 12,400
    // into the account, the customer spends it, and the Replace modal is asked.
    $paramsO3 = ComponentHelper::getParams('com_alfa');
    $shopCurrencyO3 = $paramsO3->get('default_currency');

    try {
        $threeO3 = $oracle->setQuery(
            "SELECT id, `number` FROM `{$p}alfa_currencies` WHERE decimal_place = 3 AND state = 1 ORDER BY id",
            0,
            1,
        )->loadObject();

        if ($threeO3 === null) {
            throw new \RuntimeException('no published currency of three decimals on this site');
        }

        $paramsO3->set('default_currency', (int) $threeO3->number);
        $customerO3 = (object) [
            'name' => 'Void Replace R1O3 ' . $run, 'username' => 'voidreplace.r1o3.' . $run,
            'email' => 'voidreplace.r1o3.' . $run . '@example.test', 'password' => '', 'block' => 0,
            'sendEmail' => 0, 'registerDate' => gmdate('Y-m-d H:i:s'), 'params' => '{}',
        ];
        $db->insertObject('#__users', $customerO3, 'id');

        // A fixture that was not made stops the leg; only a positive id is recorded.
        if ((int) ($customerO3->id ?? 0) <= 0) {
            throw new \RuntimeException('the customer of (o3) was not created');
        }

        $state['users'][] = FixtureIds::id('users', (int) $customerO3->id);
        [$orderO3, $lineO3] = $makeOrder('r1o3', 4, (int) $customerO3->id);

        if ($orderO3 <= 0 || $lineO3 <= 0) {
            throw new \RuntimeException('the order of (o3) was not created');
        }

        PaymentLedger::create([
            'id_order' => $orderO3, 'payment_type' => PaymentLedger::TYPE_PAYMENT,
            'transaction_status' => PaymentLedger::STATUS_COMPLETED, 'amount' => 49.60,
            'id_payment_method' => 0, 'payment_method' => 'Void replace suite [CA-r1] (o3)',
        ]);
        $invoiceO3 = $invoice($orderO3, $lineO3, 4, $otherInvoiceSeries);
        $setQuantity($lineO3, 3);
        $noteO3 = DocumentIssuer::issue([
            'doc_type' => $creditAlias, 'id_order' => $orderO3, 'id_series' => $creditSeries, 'id_corrects' => (int) $invoiceO3->id, 'language' => $language,
            'lines' => OrderItemLines::buildCreditLines(correctsId: (int) $invoiceO3->id, picks: [$lineO3 => ['selected' => 1, 'quantity' => 1]]),
        ] + DocumentIssuer::frozenBuyer($invoiceO3), true, false);

        if ((int) ($noteO3->id ?? 0) <= 0) {
            throw new \RuntimeException('the credit note of (o3) was not issued');
        }

        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $noteO3->id);
        CustomerCreditLedger::applyCreditNote(document: $noteO3, userId: (int) $customerO3->id);
        $setQuantity($lineO3, 2);
        $walletO3 = CustomerCreditLedger::balance((int) $customerO3->id);
        CustomerCreditLedger::debit(userId: (int) $customerO3->id, amount: $walletO3, note: 'Void replace suite [CA-r1] (o3): the customer spends the credit');
        $proposalO3 = VoidAndReplace::propose((int) $noteO3->id, $super);
        $orderCurrencyO3 = OrderCurrency::of(orderId: $orderO3);
        $moneyO3 = static fn (float $amount): string => Money::of($amount, $orderCurrencyO3)->format();

        $check('[CA-r1] (o3) ★ in a currency of three decimals the Replace modal\'s detail prints what the note credited and what the account holds at the order\'s three decimals, with its currency: 12,400 and 0,000, never 12.40 and 0.00',
            [
                'non_vacuous' => [$orderCurrencyO3->getDecimalPlaces(), (int) $orderCurrencyO3->getId() === (int) $threeO3->id, $walletO3],
                'modal'       => [
                    $proposalO3->available, $proposalO3->reason, (string) $proposalO3->detail,
                    str_contains((string) $proposalO3->detail, '12,400'), str_contains((string) $proposalO3->detail, '0,000'),
                    str_contains((string) $proposalO3->detail, $orderCurrencyO3->getSymbol()),
                ],
            ],
            [
                'non_vacuous' => [3, true, 12.4],
                'modal'       => [
                    false, VoidAndReplace::REASON_WALLET_SPENT, $moneyO3(12.4) . ' credited, ' . $moneyO3(0.0) . " left in the customer's credit account",
                    true, true, true,
                ],
            ]);
    } catch (\Throwable $e) {
        $fail++;
        echo '  FAIL [CA-r1] (o3) raised ', $e::class, ': ', $e->getMessage(), "\n";
    } finally {
        $paramsO3->set('default_currency', $shopCurrencyO3);
    }

    // ── [CA-r1] (p) every sentence a refused Replace shows, word for word ──
    // 2026-09-26 (unit B5 fix pass, review F1): the legs above build their
    // expectation from the same key they read, so a lost language string or a
    // sentence that dropped a placeholder would read as its own expectation.
    // Here each sentence is asked of the language itself: translated, its
    // placeholders in place, "Nothing was voided or issued" where an act was
    // refused, no class name, no "#id", and never the order-level words.
    $sentenceR1 = static function (string $key): array {
        $text = Text::_($key);

        return [
            Text::_($key) !== $key,
            preg_match_all('/%(\d+\$)?s/', $text, $found) > 0 ? array_values(array_unique($found[0])) : [],
            stripos($text, 'nothing was voided or issued') !== false,
            preg_match('/DocumentIssuer|CustomerCreditLedger|#\d|No credit can be issued on this order/', $text),
        ];
    };
    $keysR1 = [
        'COM_ALFA_REPLACEMENT_REFUSED_PERMISSION'           => [true, [], true, 0],
        'COM_ALFA_REPLACEMENT_REFUSED_NESTED'               => [true, [], true, 0],
        'COM_ALFA_REPLACEMENT_REFUSED_NOT_ISSUED'           => [true, ['%s'], true, 0],
        'COM_ALFA_REPLACEMENT_REFUSED_CORRUPT_CHAIN'        => [true, ['%s'], true, 0],
        'COM_ALFA_REPLACEMENT_REFUSED_STOCK_MOVING'         => [true, ['%s'], true, 0],
        'COM_ALFA_REPLACEMENT_REFUSED_CORRECTIVES'          => [true, ['%1$s', '%2$s'], true, 0],
        'COM_ALFA_REPLACEMENT_REFUSED_REFUND_SETTLED'       => [true, ['%s'], true, 0],
        'COM_ALFA_REPLACEMENT_REFUSED_WALLET_SPENT'         => [true, ['%1$s'], true, 0],
        'COM_ALFA_REPLACEMENT_REFUSED_NOTHING_LEFT'         => [true, ['%s'], true, 0],
        'COM_ALFA_REPLACEMENT_REFUSED_PREVIEW'              => [true, ['%s'], true, 0],
        'COM_ALFA_REPLACEMENT_REFUSED_PREVIEW_CHANGED'      => [true, ['%s'], true, 0],
        'COM_ALFA_REPLACEMENT_REFUSED_NOT_AS_PREVIEWED'     => [true, ['%s'], true, 0],
        'COM_ALFA_REPLACEMENT_REFUSED_TRANSACTION_LOST'     => [true, ['%s'], true, 0],
        'COM_ALFA_CREDIT_UNAVAILABLE_STILL_ACCOUNTS'        => [true, ['%1$s', '%2$s'], true, 0],
        'COM_ALFA_CREDIT_UNAVAILABLE_REPLACEMENT'           => [true, ['%1$s', '%2$s'], true, 0],
        'COM_ALFA_CORRECTION_REASON_CREDIT_STILL_ACCOUNTS'  => [true, [], false, 0],
        'COM_ALFA_CORRECTION_REASON_REPLACEMENT_UNAVAILABLE' => [true, [], false, 0],
    ];
    $stillR1 = Text::sprintf('COM_ALFA_CREDIT_UNAVAILABLE_STILL_ACCOUNTS', 'CN-G', 'CN-R1, CN-R2');
    $replacementR1 = Text::sprintf('COM_ALFA_CREDIT_UNAVAILABLE_REPLACEMENT', 'CN-NY', 'CN-R1, CN-R2');

    $check('[CA-r1] (p) ★ every sentence a refused Replace can show is translated, carries its placeholders, says nothing was voided or issued where an act was refused, and names no class, no "#id" and never the order-level "No credit can be issued on this order"; the two Replace sentences name the note and every note concerned, and send staff to void those notes, the grant-note one only then promising what they credited back',
        [
            'sentences'   => array_map($sentenceR1, array_combine(array_keys($keysR1), array_keys($keysR1))),
            'still'       => [
                str_contains($stillR1, 'CN-G cannot be replaced'), str_contains($stillR1, 'CN-R1, CN-R2'),
                str_contains($stillR1, 'once CN-G is replaced'), str_contains($stillR1, 'can then be credited again'),
            ],
            'replacement' => [
                str_contains($replacementR1, 'CN-NY cannot be replaced'), str_contains($replacementR1, 'CN-R1, CN-R2'),
                str_contains($replacementR1, 'Voiding every note concerned'), str_contains($replacementR1, 'credits available again'),
            ],
            'rows'        => [
                str_contains(Text::_('COM_ALFA_CORRECTION_REASON_CREDIT_STILL_ACCOUNTS'), 'once this note is replaced'),
                str_contains(Text::_('COM_ALFA_CORRECTION_REASON_REPLACEMENT_UNAVAILABLE'), 'Voiding every note named below'),
            ],
        ],
        [
            'sentences'   => $keysR1,
            'still'       => [true, true, true, false],
            'replacement' => [true, true, true, false],
            'rows'        => [true, true],
        ]);

    // ── [W21] one term in the sentences these flows print ───────────────────
    // 2026-10-02 (unit WALLET-WORDS, W7: "In the sentences the two screens show
    // in these flows (the ledger's refusal reasons and the keys the pay-in, the
    // Issue and the Replace print), the operator reads 'customer credit' and
    // 'the customer's credit account', never 'wallet'."). The ledger's reasons
    // are pinned where they are thrown (checkout/payment-amount, 6c.15). Here
    // every key the three actions print about the account is asked of the
    // language itself. The Replace's refusal for credit the customer has spent
    // said "the customer's store credit": a third name for the same account.
    // The destination's label in the two modals ("Customer credit (wallet)")
    // is a label of the form, not a sentence an action prints, and is not in
    // this list.
    $termKeysW21 = [
        'COM_ALFA_CREDIT_ACCOUNT_CREDITED',
        'COM_ALFA_CREDIT_ACCOUNT_FAILED',
        'COM_ALFA_CREDIT_ACCOUNT_ALREADY_PAID_IN',
        'COM_ALFA_CREDIT_ACCOUNT_WRITE_FAILED',
        'COM_ALFA_CREDIT_ACCOUNT_CHECK_FAILED',
        'COM_ALFA_CREDIT_WALLET_REFUSED',
        'COM_ALFA_CREDIT_DESTINATION_NOT_KEPT',
        'COM_ALFA_DOCUMENTS_CREDIT_WAITING',
        'COM_ALFA_DOCUMENTS_ACTION_CREDIT_PAY_IN',
        'COM_ALFA_DOCUMENTS_CREDIT_PAY_IN_REPEATED',
        'COM_ALFA_DOCUMENTS_CREDIT_PAY_IN_NOT_WAITING',
        'COM_ALFA_REPLACEMENT_REFUSED_WALLET_SPENT',
        'COM_ALFA_CORRECTION_REASON_WALLET_CREDIT_SPENT',
    ];
    $spentW21 = Text::_('COM_ALFA_REPLACEMENT_REFUSED_WALLET_SPENT');

    $check('[W21] ★ every sentence the pay-in, the Issue and the Replace print about the customer\'s credit account is translated and names it in one term: none says "wallet" or "store credit", and the Replace\'s refusal for credit the customer has spent says "the customer\'s credit account"',
        [
            'non_vacuous'  => \count($termKeysW21),
            'untranslated' => array_values(array_filter($termKeysW21, static fn (string $key): bool => Text::_($key) === $key)),
            'other terms'  => array_values(array_filter($termKeysW21, static fn (string $key): bool => preg_match('/wallet|store[ -]credit/i', Text::_($key)) === 1)),
            'spent'        => [str_contains($spentW21, "put money into the customer's credit account"), str_contains($spentW21, 'Nothing was voided or issued.')],
        ],
        [
            'non_vacuous'  => 13,
            'untranslated' => [],
            'other terms'  => [],
            'spent'        => [true, true],
        ]);

    // ── [W21b] one term in every operator string about the customer's credit ─
    // 2026-10-05 (unit SMALL-FIXES, item 1; the WALLET-WORDS unit's open points
    // 6 and 7). [W21] asks the sentences of the pay-in, the Issue and the
    // Replace. Fifteen more operator strings named the account "wallet" or
    // "store credit": the destination staff pick in the Issue and Replace
    // modals, the refund of a payment taken from customer credit (its buttons,
    // dialog, refusals, outcome and the refund's reason), the reconciliation
    // card, the order's credit movements and the notice of a refund that came
    // back. Each says "customer credit" or "the customer's credit account" now.
    $termKeysW21b = [
        'COM_ALFA_DOCUMENTS_CREDIT_DEST_ACCOUNT',
        'COM_ALFA_CREDIT_REFUND',
        'COM_ALFA_CREDIT_REFUND_AMOUNT_MISSING',
        'COM_ALFA_CREDIT_REFUND_AMOUNT_NOT_POSITIVE',
        'COM_ALFA_CREDIT_REFUND_PARTIAL',
        'COM_ALFA_CREDIT_REFUND_PARTIAL_SUBMIT',
        'COM_ALFA_RECON_WALLET',
        'COM_ALFA_NOTIFY_REFUND_REVERSED_MSG',
        'COM_ALFA_CREDIT_REFUND_CONFIRM',
        'COM_ALFA_CREDIT_REFUND_DONE',
        'COM_ALFA_CREDIT_REFUND_FAILED',
        'COM_ALFA_CREDIT_REFUND_PARTIAL_INTRO',
        'COM_ALFA_CREDIT_REFUND_REASON',
        'COM_ALFA_CREDIT_REFUND_UNKNOWN_ACTION',
        'COM_ALFA_ORDER_CREDIT_MOVEMENTS_HINT',
    ];

    $check('[W21b] ★ every other operator string about the customer\'s credit is translated and names it in the one term: none says "wallet" or "store credit", each says "customer credit" or "the customer\'s credit account", and the destination staff pick reads "Customer credit"',
        [
            'non_vacuous'  => \count($termKeysW21b),
            'untranslated' => array_values(array_filter($termKeysW21b, static fn (string $key): bool => Text::_($key) === $key)),
            'other terms'  => array_values(array_filter($termKeysW21b, static fn (string $key): bool => preg_match('/wallet|store[ -]credit/i', Text::_($key)) === 1)),
            'one term'     => array_values(array_filter($termKeysW21b, static fn (string $key): bool => preg_match("/customer credit|customer's credit account/i", Text::_($key)) !== 1)),
            'destination'  => Text::_('COM_ALFA_DOCUMENTS_CREDIT_DEST_ACCOUNT'),
        ],
        [
            'non_vacuous'  => 15,
            'untranslated' => [],
            'other terms'  => [],
            'one term'     => [],
            'destination'  => 'Customer credit',
        ]);

    // ═══════════════════════════════════════════════════════════════════════
    // W — a credit note frozen for customer credit, replaced
    // ═══════════════════════════════════════════════════════════════════════
    // 2026-10-01 (returns item 7, unit O2W; unit P-W4 review R4, decided by
    // the main session). w20-wallet-pending-credit-ceiling A: "A numbered
    // wallet credit waiting for Retry reserves its amount until it lands or is
    // explicitly given up/voided/redirected. Freeze the selected destination
    // on the credit note; a later credit cannot consume that same refundable
    // ceiling." A replacement used to be numbered with no destination: it
    // held nothing and nobody paid it in, so a later credit to the customer's
    // account could be numbered on the same money. The rule: the replacement
    // carries its source's frozen destination (it restates the same credit),
    // and the order screen pays it in as Issue pays in, after the act's
    // COMMIT, with the same warning when the pay-in is refused or fails; the
    // note then waits and holds its amount. A source with no destination is
    // replaced as before.
    //
    // 2026-10-02 (unit O2W additions; the main session's decisions on that
    // unit's open points 1 and 2). The account is asked BEFORE the replacement
    // is numbered, as at Issue: inside the act, once the source is voided, so
    // a refusal undoes the whole act and only a pay-in that fails after the
    // COMMIT leaves a waiting replacement ([W3] re-authored, [W10]). And the
    // order screen offers, on the row of a note that waits, the pay-in it
    // made at Issue, to be asked again by hand ([W8] re-authored, [W11]-[W13]).
    //
    // THE FIXTURE. Only a credit with no item line is replaceable on a type
    // that restores stock ([R44]), so each order carries four units and a
    // parcel of 6,20, invoiced together; the parcel is then cut to 3,10 and the
    // 3,10 credited by a shipping-only note of this run's restoring credit
    // type. Each order has a customer of this run's own and is paid in full
    // (55,80), so the account's ceiling refuses nothing unless an arm makes it.
    // The destination is written here as the literal the column holds, and the
    // ledger's sentences are written out, never read back from the code under
    // test. Every note and replacement is numbered in this run's own series.
    $sectionWFrom = \count($state['orders']);
    $frozenForCredit = 'customer_credit';

    $fixtureW = static function (string $tag, ?string $destination) use (
        $db, $run, $makeOrder, $addParcel, $setShipping, $attempt, $invoiceAlias, $otherInvoiceSeries, $restoreCreditSeries, $language, $super, &$state,
    ): array {
        $customer = (object) [
            'name' => 'Void Replace ' . strtoupper($tag) . ' ' . $run, 'username' => 'voidreplace.' . $tag . '.' . $run,
            'email' => 'voidreplace.' . $tag . '.' . $run . '@example.test', 'password' => '', 'block' => 0,
            'sendEmail' => 0, 'registerDate' => gmdate('Y-m-d H:i:s'), 'activation' => '', 'params' => '{}',
        ];
        $db->insertObject('#__users', $customer, 'id');
        $state['users'][] = FixtureIds::id('users', (int) $customer->id);

        [$orderId, $lineId] = $makeOrder($tag, 4, (int) $customer->id);
        $parcel = $addParcel($orderId, 'Courier', 5.00, 6.20);
        PaymentLedger::create([
            'id_order' => $orderId, 'payment_type' => PaymentLedger::TYPE_PAYMENT,
            'transaction_status' => PaymentLedger::STATUS_COMPLETED, 'amount' => 55.80,
            'id_payment_method' => 0, 'payment_method' => 'Void replace suite section W',
        ]);
        $invoice = DocumentIssuer::issue([
            'doc_type' => $invoiceAlias, 'id_order' => $orderId, 'id_series' => $otherInvoiceSeries, 'language' => $language,
            'buyer_name' => 'Customer Credit Buyer ' . $run, 'buyer_vat_number' => 'EL123456789',
            'lines' => DocumentDraft::lines(
                orderId: $orderId, docType: $invoiceAlias, picks: [$lineId => ['selected' => 1, 'quantity' => 4]],
                chargePicks: ['shipping' => [$parcel], 'fees' => [], 'rules' => []], correctsId: 0, language: $language,
            ),
        ], true, false);
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $invoice->id);
        $setShipping($parcel, 2.50, 3.10);
        $cut = IncrementalCorrection::propose($orderId, (int) $invoice->id, $super);
        [$note, $error] = $cut->available
            ? $attempt(static fn () => DocumentIssuer::issue(
                ['id_series' => $restoreCreditSeries] + ($destination === null ? [] : ['credit_destination' => $destination]) + $cut->draft,
            ))
            : [null, 'no proposal: ' . $cut->reason];

        if ($note) {
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $note->id);
        }

        return [
            'user' => (int) $customer->id, 'order' => $orderId, 'parcel' => $parcel, 'invoice' => (int) $invoice->id,
            'note' => (int) ($note->id ?? 0), 'number' => (string) ($note->number_formatted ?? ''), 'error' => $error,
        ];
    };

    /** A document's frozen destination on the second connection: the stored value, 'none' for NULL, 'no document' for no row. */
    $destinationW = static function (int $documentId) use ($oracle, $p): string {
        $row = $documentId <= 0 ? null : $oracle->setQuery("SELECT credit_destination FROM `{$p}alfa_documents` WHERE id = {$documentId}")->loadAssoc();

        return $row === null ? 'no document' : ($row['credit_destination'] ?? 'none');
    };
    $numberW = static fn (int $documentId): string => $documentId <= 0 ? '' : (string) $oracle->setQuery(
        "SELECT number_formatted FROM `{$p}alfa_documents` WHERE id = {$documentId}"
    )->loadResult();
    $totalW = static fn (int $documentId): int => $documentId <= 0 ? -1 : $minor($oracle->setQuery(
        "SELECT total_tax_incl FROM `{$p}alfa_documents` WHERE id = {$documentId}"
    )->loadResult());
    /** What the customer's account holds for one note: its rows' amounts in minor units, in order. */
    $noteRowsW = static fn (int $documentId): array => $documentId <= 0 ? [] : array_map($minor, $oracle->setQuery(
        "SELECT amount FROM `{$p}alfa_customer_credit_transactions` WHERE source_type = 'credit_note' AND source_id = {$documentId} ORDER BY id"
    )->loadColumn() ?: []);
    $balanceW = static fn (int $userId): int => $minor(CustomerCreditLedger::balance($userId));
    /** What a note is still owed, as the ledger's one reader answers it. */
    $owedW = static fn (int $documentId): int => $documentId <= 0 ? -1 : $minor(CustomerCreditLedger::creditNoteOwed(documentId: $documentId)->getAmount());
    $replacementOfW = static fn (int $sourceId): int => $sourceId <= 0 ? 0 : (int) $oracle->setQuery(
        "SELECT id FROM `{$p}alfa_documents` WHERE id_replaces = {$sourceId}"
    )->loadResult();
    $moneyW = static fn (int $orderId, float $amount): string
        => \Alfa\Component\Alfa\Site\Service\Pricing\Money::of($amount, OrderItemLines::orderCurrency(orderId: $orderId))->format();
    /** The ceiling's sentence while the order keeps part of its money for notes that wait. */
    $heldW = static fn (int $orderId, float $wanted, float $left, float $held, string ...$numbers): string => sprintf(
        // Re-authored (copy-clean 2026-10-12, owner ruling): the ceiling sentence reads '...(%s); ...'.
        '%s exceeds what this order can still give back (%s); '
        . 'a further %s is held for credit notes issued to customer credit and not yet paid in (%s), '
        . 'and is freed only if such a note is voided. '
        . 'For goodwill unrelated to a refund, add manual credit from the customer profile.',
        $moneyW($orderId, $wanted),
        $moneyW($orderId, $left),
        $moneyW($orderId, $held),
        implode(', ', $numbers),
    );
    /** What the ledger's one contract answers for a NEW note of this amount, asked under the order lock. */
    $contractW = static function (array $fx, float $amount) use ($db, $p, $oracle): ?string {
        $order = $oracle->setQuery("SELECT id_user, id_currency FROM `{$p}alfa_orders` WHERE id = {$fx['order']}")->loadObject();
        $code = (string) $oracle->setQuery("SELECT currency_code FROM `{$p}alfa_documents` WHERE id = {$fx['invoice']}")->loadResult();
        $db->transactionStart();

        try {
            $db->setQuery("SELECT id FROM `{$p}alfa_orders` WHERE id = {$fx['order']} FOR UPDATE")->loadResult();

            return CustomerCreditLedger::creditNoteRefusal(
                userId:       (int) $order->id_user,
                orderId:      $fx['order'],
                currencyId:   (int) $order->id_currency,
                currencyCode: $code,
                amount:       $amount,
            );
        } finally {
            $db->transactionRollback();
        }
    };

    /**
     * POST one order.* task through the real controller, every queued message
     * kept under its own type.
     *
     * @return array{thrown: string, code: int, redirect: string, success: string[], warning: string[], error: string[], other: string[]}
     */
    $postTyped = static function (string $task, array $fields) use ($app, $input, $factory): array {
        $token = Session::getFormToken();
        $input->post->set($token, '1');

        foreach ($fields as $key => $value) {
            $input->set($key, $value);
            $input->post->set($key, $value);
        }

        $app->getMessageQueue(true);
        $thrown = '';
        $code = 0;
        $redirect = '';

        try {
            if (!Session::checkToken()) {
                throw new \RuntimeException('the form token was not accepted');
            }

            $controller = $factory->createController('Order', 'Administrator', [], $app, $input);
            $controller->{$task}();
            $redirect = (string) (new \ReflectionProperty($controller, 'redirect'))->getValue($controller);
        } catch (\Throwable $e) {
            $thrown = $e::class . ': ' . $e->getMessage();
            $code = (int) $e->getCode();
        } finally {
            $input->post->set($token, null);

            foreach (array_keys($fields) as $key) {
                $input->set($key, null);
                $input->post->set($key, null);
            }
        }

        $queued = ['thrown' => $thrown, 'code' => $code, 'redirect' => $redirect, 'success' => [], 'warning' => [], 'error' => [], 'other' => []];

        foreach ($app->getMessageQueue(true) as $message) {
            $type = (string) ($message['type'] ?? '');
            $queued[\in_array($type, ['success', 'warning', 'error'], true) ? $type : 'other'][] = (string) $message['message'];
        }

        return $queued;
    };
    /** A confirmed Replace of a credit note, posted as the modal posts it. */
    $replaceThroughScreen = static function (array $fx, string $fingerprint, string $why) use ($postTyped, $app): array {
        $posted = $postTyped('replaceDocument', [
            'id_order'    => (string) $fx['order'],
            'id_source'   => (string) $fx['note'],
            'reason'      => 'void replace suite: ' . $why,
            'fingerprint' => $fingerprint,
        ]);
        $app->setUserState('com_alfa.edit.order.replacement.' . $fx['note'], null);

        return $posted;
    };
    $returned = static fn (array $posted): bool => str_contains($posted['redirect'], 'layout=edit_document_return');
    /**
     * The order screen's warning for a credit that was not paid in while its note still waits.
     *
     * RE-AUTHORED 2026-10-02 (unit O2W fix pass; review O2W-R1): the sentence
     * goes on after the reason, so the frame ends the reason's sentence itself
     * and the reason is handed without its own full stop, as the screen hands
     * it. The key is still what is read.
     */
    $notPaidIn = static fn (string $reason): string => Text::sprintf('COM_ALFA_CREDIT_ACCOUNT_FAILED', htmlspecialchars(rtrim($reason, '.'), ENT_QUOTES, 'UTF-8'));
    /** How many failure lines the credit log took for one note since a mark. */
    $failedLinesW = static fn (int $mark, string $number): int => (int) preg_match_all(
        '/Credit note ' . preg_quote($number, '/') . ' \(order \d+\): wallet credit of \S+ FAILED/',
        $logSince($creditLog, $mark),
    );

    // ── [W1] the header carries the destination; the hold changes hands ─────
    // Through the service, which pays nothing in: the source waits (it was
    // never paid in), so the ledger sets its 3,10 aside; after the act it sets
    // the replacement's aside instead and names the replacement.
    $w1 = $fixtureW('w1', $frozenForCredit);
    $waitingW1 = [$destinationW($w1['note']), $totalW($w1['note']), $owedW($w1['note']), $noteRowsW($w1['note']), $contractW($w1, 52.71), $contractW($w1, 52.70)];
    $proposalW1 = $w1['note'] > 0 ? VoidAndReplace::propose($w1['note'], $super) : null;
    [$replacementW1, $errorW1] = $proposalW1 && $proposalW1->available
        ? $attempt(static fn () => VoidAndReplace::execute($w1['note'], 'void replace suite: a note frozen for customer credit', $proposalW1->fingerprint, $super))
        : [null, 'not offered: ' . ($proposalW1->reason ?? $w1['error'])];
    $r1 = (int) ($replacementW1->id ?? 0);

    if ($r1 > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $r1);
    }

    $check('[W1] ★ the replacement of a credit note frozen for customer credit carries that destination on its header; the source\'s hold ends with its void and the replacement\'s begins with its number: the ledger names the replacement, no longer the source, as the note that waits, for the same amount; the source keeps what it was frozen with, and the service itself pays nothing in',
        [
            'non_vacuous' => [$w1['error'], $proposalW1->available ?? null, $waitingW1],
            'replaced'    => [$errorW1, $status($w1['note']), $destinationW($w1['note']), (int) ($replacementW1->id_replaces ?? 0), $totalW($r1)],
            'header'      => $destinationW($r1),
            'owed'        => [$owedW($w1['note']), $owedW($r1)],
            'hold'        => [$contractW($w1, 52.71), $contractW($w1, 52.70)],
            'wallet'      => [$noteRowsW($w1['note']), $noteRowsW($r1), $balanceW($w1['user'])],
        ],
        [
            'non_vacuous' => ['', true, [$frozenForCredit, 310, 310, [], $heldW($w1['order'], 52.71, 52.70, 3.10, $w1['number']), null]],
            'replaced'    => ['', DocumentHelper::STATUS_VOIDED, $frozenForCredit, $w1['note'], 310],
            'header'      => $frozenForCredit,
            'owed'        => [0, 310],
            'hold'        => [$heldW($w1['order'], 52.71, 52.70, 3.10, $numberW($r1)), null],
            'wallet'      => [[], [], 0],
        ]);

    // ── [W2] through the order screen: the account ends with the replacement, once ─
    // The source's 3,10 is in the account. The parcel is cut again before the
    // Replace, so the replacement restates the credit at 3,72 and the account's
    // figures tell the two apart: the void takes the 3,10 back, the screen then
    // pays the 3,72 in. 3,72 once is the answer; 6,82 would be both, 3,10 the
    // source left in, 0,00 a replacement nobody paid in.
    $w2 = $fixtureW('w2', $frozenForCredit);
    [, $payErrorW2] = $attempt(static fn () => CustomerCreditLedger::applyCreditNote(document: DocumentHelper::getById($w2['note']), userId: $w2['user']));
    $beforeW2 = [$balanceW($w2['user']), $noteRowsW($w2['note']), $owedW($w2['note'])];
    $setShipping($w2['parcel'], 2.00, 2.48);
    $proposalW2 = VoidAndReplace::propose($w2['note'], $super);
    $postedW2 = $replaceThroughScreen($w2, (string) $proposalW2->fingerprint, 'a note paid into the customer\'s account');
    $r2 = $replacementOfW($w2['note']);

    if ($r2 > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $r2);
    }

    $check('[W2] ★ a Replace confirmed on the order screen pays the replacement in after the act is committed, as Issue pays a note in: the void takes back what the account held for the source, the replacement is paid in once, and the account ends with the replacement\'s amount alone; staff read the replacement\'s line and the same credited line Issue shows',
        [
            'non_vacuous' => [$w2['error'], $payErrorW2, $beforeW2, $proposalW2->available, $minor($proposalW2->preview->totals->incl ?? 0)],
            'posted'      => [$postedW2['thrown'], $postedW2['error'], $postedW2['warning'], $postedW2['other'], $returned($postedW2)],
            'documents'   => [$status($w2['note']), $destinationW($r2), $totalW($r2)],
            'account'     => [$noteRowsW($w2['note']), $noteRowsW($r2), $balanceW($w2['user']), $owedW($r2)],
            'told'        => $postedW2['success'],
        ],
        [
            'non_vacuous' => ['', '', [310, [310], 0], true, 372],
            'posted'      => ['', [], [], [], true],
            'documents'   => [DocumentHelper::STATUS_VOIDED, $frozenForCredit, 372],
            'account'     => [[310, -310], [372], 372, 0],
            'told'        => [
                Text::sprintf('COM_ALFA_REPLACEMENT_ISSUED_OK', $numberW($r2)),
                Text::sprintf('COM_ALFA_CREDIT_ACCOUNT_CREDITED', '3,72', '3,72'),
            ],
        ]);

    // ── [W3] the account is asked before the replacement is numbered ────────
    // RE-AUTHORED 2026-10-02 (unit O2W additions; the main session's decision
    // on the unit's open point 2, which amends its rule for a replacement).
    // This arm used to pin that the act asked nothing of the account: with the
    // customer's account blocked once the source was numbered, the replacement
    // was numbered, its pay-in was refused after the COMMIT and it waited. The
    // owner's rule is for every manual credit workflow
    // (w19-order-screen-wallet-prechecks A: "before a credit note receives a
    // number Alfa must re-read and validate every deterministic wallet
    // precondition that is knowable at that point ... refuse before document
    // issuance; use no document number; write no credit document; return the
    // authoritative reason"). So a replacement frozen for customer credit is
    // judged by the ledger's one contract inside the act, once its source is
    // voided and before it is numbered, and a refusal undoes the whole act:
    // the source stays issued, nothing is numbered, and staff read the refusal
    // framed as at Issue. Only a pay-in that fails AFTER the COMMIT leaves a
    // waiting replacement ([W4]). Unblocked, the same Replace goes through and
    // is paid in, so the refusal was the account's alone.
    $w3 = $fixtureW('w3', $frozenForCredit);
    $db->setQuery("UPDATE `{$p}users` SET block = 1 WHERE id = {$w3['user']}")->execute();
    $proposalW3 = VoidAndReplace::propose($w3['note'], $super);
    $defaultCreditSeriesW = (int) DocumentHelper::defaultSeriesId($restoreAlias);
    $untouchedW3 = static fn (): array => [
        $status($w3['note']), $destinationW($w3['note']), $owedW($w3['note']), $noteRowsW($w3['note']), $replacementOfW($w3['note']),
        $documentsOf($w3['order']), $seriesNext($defaultCreditSeriesW), $balanceW($w3['user']),
        (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$w3['order']}")->loadResult(),
    ];
    $beforeW3 = $untouchedW3();
    $postedW3 = $replaceThroughScreen($w3, (string) $proposalW3->fingerprint, 'the account blocked meanwhile');
    $afterW3 = $untouchedW3();
    $numberedW3 = $replacementOfW($w3['note']);

    if ($numberedW3 > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $numberedW3);
    }

    // Re-authored (copy-clean 2026-10-12, owner ruling): '...is blocked; return the money another way...'.
    $blockedSentence = 'the customer account is blocked; return the money another way, or unblock the account first.';
    /** A wallet refusal as the order screen frames it at Issue, escaped once; the frame is written out here. */
    $framedW = static fn (string $reason): string => htmlspecialchars('Customer credit cannot receive this note: ' . $reason, ENT_QUOTES, 'UTF-8');

    $db->setQuery("UPDATE `{$p}users` SET block = 0 WHERE id = {$w3['user']}")->execute();
    $proposalW3b = VoidAndReplace::propose($w3['note'], $super);
    $postedW3b = $replaceThroughScreen($w3, (string) $proposalW3b->fingerprint, 'the account unblocked');
    $r3 = $replacementOfW($w3['note']);

    if ($r3 > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $r3);
    }

    $check('[W3] ★ a Replace of a credit note frozen for customer credit asks the customer\'s account before the replacement is numbered, as Issue asks: with the account blocked by an administrator the whole act is refused in the ledger\'s plain sentence inside the frame Issue uses, escaped once, with no class name, and nothing changes: the source stays issued and still waits, no replacement, no number, no account row, no audit row, and the modal keeps what was typed; unblocked, the same Replace is numbered and paid in once',
        [
            'non_vacuous' => [$w3['error'], $proposalW3->available, $beforeW3[0], $beforeW3[1], $beforeW3[2]],
            'refused'     => [$postedW3['thrown'], $postedW3['error'], $postedW3['warning'], $postedW3['success'], $postedW3['other']],
            'kept'        => [str_contains($postedW3['redirect'], 'layout=edit_replacement'), str_contains($postedW3['redirect'], 'kept=1')],
            'prefix'      => (bool) array_filter($postedW3['error'], static fn (string $m): bool => str_contains($m, 'CustomerCreditLedger') || str_contains($m, 'DocumentIssuer')),
            'untouched'   => $afterW3 === $beforeW3,
            'unblocked'   => [
                $proposalW3b->available, $postedW3b['thrown'], $postedW3b['error'], $postedW3b['warning'], $returned($postedW3b),
                $status($w3['note']), $destinationW($r3), $noteRowsW($r3), $owedW($r3), $balanceW($w3['user']),
            ],
            'told'        => $postedW3b['success'],
        ],
        [
            'non_vacuous' => ['', true, DocumentHelper::STATUS_ISSUED, $frozenForCredit, 310],
            'refused'     => ['', [$framedW($blockedSentence)], [], [], []],
            'kept'        => [true, true],
            'prefix'      => false,
            'untouched'   => true,
            'unblocked'   => [true, '', [], [], true, DocumentHelper::STATUS_VOIDED, $frozenForCredit, [310], 0, 310],
            'told'        => [
                Text::sprintf('COM_ALFA_REPLACEMENT_ISSUED_OK', $numberW($r3)),
                Text::sprintf('COM_ALFA_CREDIT_ACCOUNT_CREDITED', '3,10', '3,10'),
            ],
        ]);

    // ── [W4] the pay-in's write fails after the COMMIT: the screen's own sentence ─
    // The account table refuses its first statement. The act never reads that
    // table for a source that was never paid in, so the first statement on it
    // is the pay-in's own write.
    $w4 = $fixtureW('w4', $frozenForCredit);
    $proposalW4 = VoidAndReplace::propose($w4['note'], $super);
    $failWriteW = new class ($p . 'alfa_customer_credit_accounts') implements \Joomla\Database\QueryMonitorInterface {
        public bool $sprung = false;

        public function __construct(private string $table)
        {
        }

        public function startQuery(string $sql, ?array $boundParams = null): void
        {
            if (!$this->sprung && str_contains($sql, $this->table)) {
                $this->sprung = true;

                throw new \RuntimeException('void replace suite: the account table refused the write');
            }
        }

        public function stopQuery(): void
        {
        }
    };
    $monitorBeforeW = $db->getMonitor();
    $db->setMonitor($failWriteW);

    try {
        $postedW4 = $replaceThroughScreen($w4, (string) $proposalW4->fingerprint, 'the account write fails');
    } finally {
        $db->setMonitor($monitorBeforeW);
    }

    $r4 = $replacementOfW($w4['note']);

    if ($r4 > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $r4);
    }

    $check('[W4] ★ a pay-in whose write fails after the act is committed leaves the replacement standing and warns with the screen\'s own plain sentence, neither the failure\'s technical words nor a class name; the replacement waits and holds its amount',
        [
            'non_vacuous' => [$w4['error'], $proposalW4->available, $failWriteW->sprung],
            'posted'      => [$postedW4['thrown'], $postedW4['error'], $postedW4['other'], $returned($postedW4)],
            'warning'     => $postedW4['warning'],
            'technical'   => (bool) array_filter($postedW4['warning'], static fn (string $m): bool => str_contains($m, 'refused the write') || str_contains($m, 'CustomerCreditLedger')),
            'told'        => $postedW4['success'],
            'waits'       => [$status($w4['note']), $destinationW($r4), $noteRowsW($r4), $owedW($r4), $balanceW($w4['user'])],
        ],
        [
            'non_vacuous' => ['', true, true],
            'posted'      => ['', [], [], true],
            'warning'     => [$notPaidIn(Text::_('COM_ALFA_CREDIT_ACCOUNT_WRITE_FAILED'))],
            'technical'   => false,
            'told'        => [Text::sprintf('COM_ALFA_REPLACEMENT_ISSUED_OK', $numberW($r4))],
            'waits'       => [DocumentHelper::STATUS_VOIDED, $frozenForCredit, [], 310, 0],
        ]);

    // ── [W5] a source with no destination: as before ────────────────────────
    // A note numbered with no destination and paid in by hand, as a note
    // issued before destinations were frozen is. Its void takes the credit
    // back; its replacement carries no destination, holds nothing and is not
    // paid in ([R16a]); the screen says nothing about customer credit.
    $w5 = $fixtureW('w5', null);
    [, $payErrorW5] = $attempt(static fn () => CustomerCreditLedger::applyCreditNote(document: DocumentHelper::getById($w5['note']), userId: $w5['user']));
    $beforeW5 = [$destinationW($w5['note']), $balanceW($w5['user'])];
    $proposalW5 = VoidAndReplace::propose($w5['note'], $super);
    $postedW5 = $replaceThroughScreen($w5, (string) $proposalW5->fingerprint, 'a note with no destination');
    $r5 = $replacementOfW($w5['note']);

    if ($r5 > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $r5);
    }

    $check('[W5] a Replace of a credit note that carries no destination is as before: the void takes back what the account held for it, the replacement carries no destination, holds nothing and is not paid in, and the screen says nothing about customer credit',
        [
            'non_vacuous' => [$w5['error'], $payErrorW5, $beforeW5, $proposalW5->available],
            'posted'      => [$postedW5['thrown'], $postedW5['error'], $postedW5['warning'], $postedW5['other'], $returned($postedW5)],
            'told'        => $postedW5['success'],
            'replacement' => [$status($w5['note']), $destinationW($r5), $totalW($r5), $noteRowsW($r5)],
            'account'     => [$noteRowsW($w5['note']), $balanceW($w5['user'])],
            'hold'        => $contractW($w5, 55.80),
        ],
        [
            'non_vacuous' => ['', '', ['none', 310], true],
            'posted'      => ['', [], [], [], true],
            'told'        => [Text::sprintf('COM_ALFA_REPLACEMENT_ISSUED_OK', $numberW($r5))],
            'replacement' => [DocumentHelper::STATUS_VOIDED, 'none', 310, []],
            'account'     => [[310, -310], 0],
            'hold'        => null,
        ]);

    // ── [W6] a subscriber that drops the destination DURING the act is refused ─
    // onDocumentBeforeIssue may amend a draft. A replacement that landed with
    // no destination would hold nothing and nobody would pay it in, so what
    // landed is compared with the source and the whole act is rolled back.
    $w6 = $fixtureW('w6', $frozenForCredit);
    $proposalW6 = VoidAndReplace::propose($w6['note'], $super);
    $restoreDefaultSeries = (int) DocumentHelper::defaultSeriesId($restoreAlias);
    $untouchedW6 = static fn (): array => [
        $status($w6['note']), $destinationW($w6['note']), $owedW($w6['note']), $successorsOf($w6['note']), $documentsOf($w6['order']),
        $seriesNext($restoreDefaultSeries),
        (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$w6['order']}")->loadResult(),
    ];
    $beforeW6 = $untouchedW6();
    $dropDestination = static function ($event): void {
        $draft = $event->getDraft();

        if ((int) ($draft['id_replaces'] ?? 0) > 0) {
            unset($draft['credit_destination']);
            $event->updateDraft($draft);
        }
    };
    $app->getDispatcher()->addListener('onDocumentBeforeIssue', $dropDestination);
    $state['listeners'][] = ['onDocumentBeforeIssue', $dropDestination];
    [$madeW6, $droppedW6] = $attempt(static fn () => VoidAndReplace::execute($w6['note'], 'void replace suite: destination dropped', $proposalW6->fingerprint, $super));
    $app->getDispatcher()->removeListener('onDocumentBeforeIssue', $dropDestination);

    if ($madeW6) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $madeW6->id);
    }

    $check('[W6] ★ an onDocumentBeforeIssue subscriber that drops the destination DURING the replacement is refused by the post-issue verification, and the whole act rolls back: the source still stands and still waits, nothing is numbered',
        [
            'non_vacuous' => [$w6['error'], $proposalW6->available, $beforeW6[0], $beforeW6[1], $beforeW6[2]],
            'refused'     => [$madeW6 === null, str_contains($droppedW6, 'did not land as previewed'), str_contains($droppedW6, 'sent where its source was sent')],
            'untouched'   => $untouchedW6() === $beforeW6,
        ],
        [
            'non_vacuous' => ['', true, DocumentHelper::STATUS_ISSUED, $frozenForCredit, 310],
            'refused'     => [true, true, true],
            'untouched'   => true,
        ]);

    // ── [W7] the modal says what happens to the customer credit ─────────────
    // The modal's closing note said that customer credit is not changed by
    // the act. For a source frozen for customer credit that is now untrue, so
    // the modal says what happens instead; for every other source the note is
    // the one it was. Two notes of their own, neither replaced: one frozen
    // for customer credit, one with no destination.
    $w7f = $fixtureW('w7f', $frozenForCredit);
    $w7 = $fixtureW('w7', null);
    $modalFrozen = $renderModal($w7f['order'], $w7f['note']);
    $modalPlain = $renderModal($w7['order'], $w7['note']);
    $noteForCredit = Text::_('COM_ALFA_REPLACEMENT_NOTE_CUSTOMER_CREDIT');
    $noteAsBefore = Text::_('COM_ALFA_REPLACEMENT_NOTE');

    $check('[W7] ★ the replacement modal of a credit note frozen for customer credit says that the replacement is paid into the customer\'s credit account and that what the voided note put there is taken back, and no longer that customer credit is not changed; for a source with no destination the note is the one it was',
        [
            'strings' => [
                $noteForCredit !== 'COM_ALFA_REPLACEMENT_NOTE_CUSTOMER_CREDIT', $noteAsBefore !== 'COM_ALFA_REPLACEMENT_NOTE',
                str_contains($noteForCredit, 'credit account'), str_contains($noteForCredit, 'taken back'), str_contains($noteForCredit, 'paid in'),
                str_contains($noteForCredit, 'customer credit are not changed'), preg_match('/CustomerCreditLedger|DocumentIssuer|#\d|<|>/', $noteForCredit),
            ],
            'frozen'  => [$w7f['error'], $modalFrozen['thrown'], substr_count($modalFrozen['html'], $noteForCredit), substr_count($modalFrozen['html'], $noteAsBefore)],
            'plain'   => [$w7['error'], $modalPlain['thrown'], substr_count($modalPlain['html'], $noteForCredit), substr_count($modalPlain['html'], $noteAsBefore)],
        ],
        [
            'strings' => [true, true, true, true, true, false, 0],
            'frozen'  => ['', '', 1, 0],
            'plain'   => ['', '', 0, 1],
        ]);

    // ── [W8] the Documents panel: a note that waits says so on its row, and offers its pay-in ─
    // A note whose credit was refused or failed after the COMMIT holds its
    // amount until it is paid in, voided, or settled by a refund recorded
    // against it. The panel says so on that note's row, with what is held,
    // beside the Void the row already offers; it says nothing on a voided
    // note, on a note that was paid in or on a note with no destination. The
    // panel is the production template, included with a stand-in view as
    // issue-permission suite renders it.
    //
    // RE-AUTHORED 2026-10-02 (unit O2W additions; the main session's decision
    // on the unit's open point 1). This arm used to pin that no row offered a
    // retry, and read its waiting row from [W3]'s replacement, which is no
    // longer numbered. The ruling speaks of a wallet credit "waiting for
    // Retry" and the return screen has that Retry, so the order screen offers
    // the same for its own notes: on the waiting row, beside the sentence, ONE
    // action, "Pay in the customer credit", to whoever may issue that credit,
    // while the note can still take it. The ledger pays a note in whole or not
    // at all, so a note a refund has paid back in part keeps its sentence and
    // is offered no credit it would be refused. The waiting row is now a note
    // of its own (w8), and the replacement of [W4], whose pay-in failed.
    //
    // RE-AUTHORED 2026-10-02 (unit O2W fix pass; review O2W-R2 and O2W-R7).
    // The 'string' leg used to pin that the row says the amount "is held on
    // this order". The figure is what the NOTE is still owed; the order can
    // hold less (a refund recorded on its payments that names no note), and
    // the row then named money the order no longer had. The row now says what
    // the figure is, "this note still waits for <amount>", and what ends the
    // wait; the 'words' leg pins the rendered sentence, written out. The
    // button stays the ledger's to refuse, as for a blocked account. And the
    // button is a submit of the page's credit form, whose amount field (the
    // Payments panel's) carries browser limits: the button carries
    // formnovalidate, read from the rendered button, so a value in that other
    // field cannot block the click.
    $panelView = new class ($app) {
        public $order;
        public $document;
        /** Column definitions for the panel's table, as the real view supplies. */
        public $documentListForm;
        /** The modals the panel draws for each document, which the real view declares for the panel to fill. */
        public array $documentModals = [];

        public function __construct(private $app)
        {
            $this->document = $app->getDocument();
        }

        public function escape($value): string
        {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        }

        public function getCurrentUser()
        {
            return $this->app->getIdentity();
        }

        public function getDocument()
        {
            return $this->document;
        }
    };
    $panelTemplate = JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/order/edit_documents.php';
    $modalOnce = new \ReflectionProperty(\Joomla\CMS\HTML\Helpers\Bootstrap::class, 'loaded');
    $renderPanel = static function (int $orderId) use ($factory, $panelView, $panelTemplate, $modalOnce): array {
        $panelModel = $factory->createModel('Order', 'Administrator', ['ignore_request' => true]);
        $panelView->order = $panelModel->getItem($orderId);
        $panelView->documentListForm = $panelModel->getDocumentListForm();
        $panelView->documentModals = [];

        // renderModal() renders a selector once per request.
        $loaded = (array) $modalOnce->getValue();
        unset($loaded[\Joomla\CMS\HTML\Helpers\Bootstrap::class . '::renderModal']);
        $modalOnce->setValue(null, $loaded);

        $raised = '';
        ob_start();

        try {
            (\Closure::bind(function () use ($panelTemplate): void {
                include $panelTemplate;
            }, $panelView, \get_class($panelView)))();
        } catch (\Throwable $e) {
            $raised = $e::class . ': ' . $e->getMessage();
        }

        $html = (string) ob_get_clean();

        if ($raised !== '') {
            echo "  DIAG the Documents panel raised: {$raised}\n";
        }

        return ['html' => $html, 'raised' => $raised];
    };
    /** The table row of one document: the row whose number cell carries its number. */
    $rowOfW = static function (string $html, string $number): string {
        foreach (\array_slice(explode('<tr', $html), 1) as $row) {
            if ($number !== '' && str_contains($row, '>' . htmlspecialchars($number, ENT_QUOTES, 'UTF-8') . '</strong>')) {
                return $row;
            }
        }

        return '';
    };
    $waitingLineOf = static fn (int $orderId, float $amount): string => Text::sprintf(
        'COM_ALFA_DOCUMENTS_CREDIT_WAITING',
        htmlspecialchars($moneyW($orderId, $amount), ENT_QUOTES, 'UTF-8'),
    );
    $waitingAny = static fn (string $html): int => substr_count($html, explode('%s', Text::_('COM_ALFA_DOCUMENTS_CREDIT_WAITING'))[0]);
    $payInLabel = 'Pay in the customer credit';
    /**
     * The pay-in action a piece of the panel offers: how many buttons, and what
     * a click on the first would post, read from its attributes as a browser
     * reads them.
     *
     * @return array{count: int, type: string, form: string, name: string, once: string, query: array<string, string>, labelled: int, novalidate: bool}
     */
    $payInOfW = static function (string $html) use ($payInLabel): array {
        preg_match_all('/<button\b[^>]*\bformaction="[^"]*task=order\.payInCreditNote[^"]*"[^>]*>/', $html, $buttons);
        $first = $buttons[0][0] ?? '';
        $attribute = static fn (string $name): string => preg_match('/\s' . $name . '="([^"]*)"/', $first, $m)
            ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8')
            : '';
        parse_str((string) parse_url($attribute('formaction'), PHP_URL_QUERY), $query);

        return [
            'count'    => \count($buttons[0]),
            'type'     => $attribute('type'),
            'form'     => $attribute('form'),
            'name'     => $attribute('name'),
            'once'     => $attribute('value'),
            'query'    => array_map('strval', $query),
            'labelled' => substr_count($html, '>' . $payInLabel . '</button>'),
            'novalidate' => (bool) preg_match('/\sformnovalidate(?=[\s>=])/', $first),
        ];
    };
    /** What a click on a row's action must post to pay that note in. */
    $clickOf = static fn (array $offer): array => [
        $offer['count'], $offer['type'], $offer['form'], $offer['name'], \strlen($offer['once']) >= 32,
        $offer['query']['task'] ?? '', (int) ($offer['query']['id_order'] ?? 0), (int) ($offer['query']['id_document'] ?? 0), $offer['labelled'],
        $offer['novalidate'],
    ];
    $clickWanted = static fn (int $orderId, int $documentId): array => [
        1, 'submit', 'order-credit-form', 'once', true, 'order.payInCreditNote', $orderId, $documentId, 1,
        true,
    ];

    $w8 = $fixtureW('w8', $frozenForCredit);
    $panelW8 = $renderPanel($w8['order']);
    $panelW4 = $renderPanel($w4['order']);
    $panelW2 = $renderPanel($w2['order']);
    $panelW5 = $renderPanel($w5['order']);
    $rowW8 = $rowOfW($panelW8['html'], $w8['number']);
    $rowR4 = $rowOfW($panelW4['html'], $numberW($r4));
    $rowVoided = $rowOfW($panelW4['html'], $w4['number']);
    $offerW8 = $payInOfW($rowW8);
    $offerR4 = $payInOfW($rowR4);
    $offerAgainW8 = $payInOfW($rowOfW($renderPanel($w8['order'])['html'], $w8['number']));
    /** The waiting row's sentence, written out. */
    $waitingWords = static fn (int $orderId, float $amount): string => 'Customer credit not paid in: this note still waits for '
        . htmlspecialchars($moneyW($orderId, $amount), ENT_QUOTES, 'UTF-8')
        . '. It waits until it is paid in, it is voided, or a refund is recorded against it.';

    // Whoever may not issue the credit reads the sentence and is offered
    // nothing: the replacer holds Void & Replace alone.
    $actAs($replacerActor);
    $panelAsReplacer = $renderPanel($w8['order']);
    Access::clearStatics();
    $app->loadIdentity($super);
    $rowAsReplacer = $rowOfW($panelAsReplacer['html'], $w8['number']);

    // What is held is what the note is still owed, not its total: a refund of
    // 1,00 recorded against the waiting note leaves 2,10 held, and the row
    // says 2,10; a note paid back in part can no longer take its credit, so it
    // is offered none. A refund of the rest settles the note, and the row then
    // says nothing, which is what its second sentence promises.
    $refundAgainst = static fn (float $amount): mixed => PaymentLedger::create([
        'id_order' => $w8['order'], 'payment_type' => PaymentLedger::TYPE_REFUND,
        'transaction_status' => PaymentLedger::STATUS_COMPLETED, 'amount' => $amount,
        'id_document' => $w8['note'], 'id_payment_method' => 0, 'payment_method' => 'Void replace suite section W refund',
    ]);
    [, $partRefundError] = $attempt(static fn () => $refundAgainst(1.00));
    $owedAfterPart = $owedW($w8['note']);
    $rowPart = $rowOfW($renderPanel($w8['order'])['html'], $w8['number']);
    [, $restRefundError] = $attempt(static fn () => $refundAgainst(2.10));
    $owedAfterRest = $owedW($w8['note']);
    $rowSettled = $rowOfW($renderPanel($w8['order'])['html'], $w8['number']);

    $check('[W8] ★ the order\'s Documents panel says, on the row of a credit note whose customer credit has not been paid in, that it has not and what the note still waits for, in plain words, and offers beside it ONE action, "Pay in the customer credit", to whoever may issue that credit: a submit button of the order\'s credit form that names the task, the order and the note, carries a one-time key of its own and does not ask the browser to validate that form\'s other field; the row still offers Void. What the row names is what the note is still owed, so a refund recorded against the note lowers it, and such a note is offered no credit it could not take; a refund of the rest ends both. A voided note, a note that was paid in and a note with no destination say nothing and offer nothing, and a viewer who may not issue reads the sentence and is offered nothing',
        [
            'string'  => [
                Text::_('COM_ALFA_DOCUMENTS_CREDIT_WAITING') !== 'COM_ALFA_DOCUMENTS_CREDIT_WAITING',
                stripos(Text::_('COM_ALFA_DOCUMENTS_CREDIT_WAITING'), 'not paid in') !== false, stripos(Text::_('COM_ALFA_DOCUMENTS_CREDIT_WAITING'), 'this note still waits for %s') !== false,
                stripos(Text::_('COM_ALFA_DOCUMENTS_CREDIT_WAITING'), 'held on this order') !== false,
                preg_match('/CustomerCreditLedger|DocumentIssuer|#\d|<|>/', Text::_('COM_ALFA_DOCUMENTS_CREDIT_WAITING')),
                Text::_('COM_ALFA_DOCUMENTS_ACTION_CREDIT_PAY_IN'),
            ],
            'rendered' => [$w8['error'], $panelW8['raised'], $panelW4['raised'], $panelW2['raised'], $panelW5['raised'], $panelAsReplacer['raised'], $rowW8 !== '', $rowR4 !== '', $rowVoided !== '', $rowAsReplacer !== ''],
            'waiting' => [substr_count($rowW8, $waitingLineOf($w8['order'], 3.10)), str_contains($rowW8, 'href="#voidDocumentModal-' . $w8['note'] . '"')],
            'words'   => [substr_count($rowW8, $waitingWords($w8['order'], 3.10)), substr_count($rowPart, $waitingWords($w8['order'], 2.10))],
            'action'  => $clickOf($offerW8),
            'failed pay-in' => [substr_count($rowR4, $waitingLineOf($w4['order'], 3.10)), $clickOf($offerR4)],
            'keys'    => [$offerW8['once'] !== $offerR4['once'], $offerW8['once'] !== $offerAgainW8['once'], ctype_xdigit($offerW8['once'])],
            'viewer'  => [$waitingAny($rowAsReplacer), $payInOfW($rowAsReplacer)['count'], $payInOfW($panelAsReplacer['html'])['labelled']],
            'part refunded' => [$partRefundError, $owedAfterPart, substr_count($rowPart, $waitingLineOf($w8['order'], 2.10)), substr_count($rowPart, $waitingLineOf($w8['order'], 3.10)), $payInOfW($rowPart)['count']],
            'settled' => [$restRefundError, $owedAfterRest, $waitingAny($rowSettled), $rowSettled !== '', $payInOfW($rowSettled)['count']],
            'voided'  => [$waitingAny($rowVoided), $payInOfW($rowVoided)['count']],
            'panels'  => [
                $waitingAny($panelW8['html']), $payInOfW($panelW8['html'])['count'],
                $waitingAny($panelW4['html']), $payInOfW($panelW4['html'])['count'],
                $waitingAny($panelW2['html']), $payInOfW($panelW2['html'])['count'],
                $waitingAny($panelW5['html']), $payInOfW($panelW5['html'])['count'],
            ],
        ],
        [
            'string'   => [true, true, true, false, 0, $payInLabel],
            'rendered' => ['', '', '', '', '', '', true, true, true, true],
            'waiting'  => [1, true],
            'words'    => [1, 1],
            'action'   => $clickWanted($w8['order'], $w8['note']),
            'failed pay-in' => [1, $clickWanted($w4['order'], $r4)],
            'keys'     => [true, true, true],
            'viewer'   => [1, 0, 0],
            'part refunded' => ['', 210, 1, 0, 0],
            'settled'  => ['', 0, 0, true, 0],
            'voided'   => [0, 0],
            'panels'   => [1, 1, 1, 1, 0, 0, 0, 0],
        ]);

    // ── [W10] the account is asked once the source is voided, and for the replacement's amount ─
    // 2026-10-02 (unit O2W additions; the main session's decision on the
    // unit's open point 2). The ledger's contract is asked inside the act
    // AFTER the source is voided, so the source's own hold does not count
    // against the replacement that restates it, and BEFORE the replacement is
    // numbered. Two orders, each with a note that waits (3,10 held) and a
    // refund recorded on the payments that names no note:
    //   (a) 52,70 refunded: the order can give back 3,10, all of it held by
    //       the source. Asked before the void the replacement would be
    //       refused, naming the source; asked after it, 3,10 fits, and the
    //       replacement is numbered and paid in;
    //   (b) 52,70 refunded too, and the parcel cut again, so the replacement
    //       restates the credit at 3,72: the order can give back 3,10, which
    //       the source's own amount would fit and the replacement's does not.
    //       Refused in the ledger's two-figure sentence, framed as at Issue,
    //       and the whole act is rolled back.
    $refundOnOrder = static fn (int $orderId, float $amount): mixed => PaymentLedger::create([
        'id_order' => $orderId, 'payment_type' => PaymentLedger::TYPE_REFUND,
        'transaction_status' => PaymentLedger::STATUS_COMPLETED, 'amount' => $amount,
        'id_payment_method' => 0, 'payment_method' => 'Void replace suite section W refund on the payments',
    ]);
    $refundableW = static fn (int $orderId): int => $minor(PaymentLedger::refundableNow(orderId: $orderId)->getAmount());

    $w10a = $fixtureW('w10a', $frozenForCredit);
    [, $refundErrorW10a] = $attempt(static fn () => $refundOnOrder($w10a['order'], 52.70));
    $roomW10a = [$refundableW($w10a['order']), $owedW($w10a['note']), $contractW($w10a, 3.10)];
    $proposalW10a = VoidAndReplace::propose($w10a['note'], $super);
    $postedW10a = $replaceThroughScreen($w10a, (string) $proposalW10a->fingerprint, 'exactly the room once the source is voided');
    $r10a = $replacementOfW($w10a['note']);

    if ($r10a > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $r10a);
    }

    $w10b = $fixtureW('w10b', $frozenForCredit);
    $setShipping($w10b['parcel'], 2.00, 2.48);
    [, $refundErrorW10b] = $attempt(static fn () => $refundOnOrder($w10b['order'], 52.70));
    $proposalW10b = VoidAndReplace::propose($w10b['note'], $super);
    $untouchedW10b = static fn (): array => [
        $status($w10b['note']), $destinationW($w10b['note']), $owedW($w10b['note']), $noteRowsW($w10b['note']), $replacementOfW($w10b['note']),
        $documentsOf($w10b['order']), $seriesNext($defaultCreditSeriesW), $balanceW($w10b['user']), $refundableW($w10b['order']),
        (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$w10b['order']}")->loadResult(),
    ];
    $beforeW10b = $untouchedW10b();
    $postedW10b = $replaceThroughScreen($w10b, (string) $proposalW10b->fingerprint, 'above what the order can still give back');
    $afterW10b = $untouchedW10b();
    $numberedW10b = $replacementOfW($w10b['note']);

    if ($numberedW10b > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $numberedW10b);
    }

    // Re-authored 2026-10-02 (unit WALLET-WORDS, W7): "customer credit", not
    // "wallet credit". The goodwill hint still ends it: the refusal is one
    // before the replacement is numbered.
    $ceilingW = static fn (int $orderId, float $wanted, float $left): string => sprintf(
        // Re-authored (copy-clean 2026-10-12, owner ruling): the ceiling sentence reads '...(%s); ...'.
        '%s exceeds what this order can still give back (%s); '
        . 'money already refunded via payments cannot also become customer credit. '
        . 'For goodwill unrelated to a refund, add manual credit from the customer profile.',
        $moneyW($orderId, $wanted),
        $moneyW($orderId, $left),
    );

    $check('[W10] ★ the account is asked for the replacement\'s amount once the source is voided inside the act and before the replacement is numbered: (a) with exactly the source\'s own amount left on the order, all of it held by the source, the replacement is numbered and paid in, because the source\'s hold no longer counts against it; (b) a replacement whose own amount, larger than its source\'s, is above what the order can still give back once the source is voided is refused in the ledger\'s sentence inside the frame Issue uses, and the whole act is rolled back: the source stays issued and still waits, nothing is numbered, no account row, no audit row',
        [
            'non_vacuous (a)' => [$w10a['error'], $refundErrorW10a, $roomW10a, $proposalW10a->available, $minor($proposalW10a->preview->totals->incl ?? 0)],
            '(a) posted'      => [$postedW10a['thrown'], $postedW10a['error'], $postedW10a['warning'], $postedW10a['other'], $returned($postedW10a)],
            '(a) replaced'    => [$status($w10a['note']), $destinationW($r10a), $noteRowsW($r10a), $owedW($r10a), $balanceW($w10a['user']), $refundableW($w10a['order'])],
            '(a) told'        => $postedW10a['success'],
            'non_vacuous (b)' => [$w10b['error'], $refundErrorW10b, $beforeW10b[0], $beforeW10b[2], $beforeW10b[8], $proposalW10b->available, $minor($proposalW10b->preview->totals->incl ?? 0)],
            '(b) refused'     => [$postedW10b['thrown'], $postedW10b['error'], $postedW10b['warning'], $postedW10b['success'], $postedW10b['other']],
            '(b) kept'        => [str_contains($postedW10b['redirect'], 'layout=edit_replacement'), str_contains($postedW10b['redirect'], 'kept=1')],
            '(b) untouched'   => $afterW10b === $beforeW10b,
        ],
        [
            'non_vacuous (a)' => ['', '', [310, 310, $heldW($w10a['order'], 3.10, 0.00, 3.10, $w10a['number'])], true, 310],
            '(a) posted'      => ['', [], [], [], true],
            '(a) replaced'    => [DocumentHelper::STATUS_VOIDED, $frozenForCredit, [310], 0, 310, 0],
            '(a) told'        => [
                Text::sprintf('COM_ALFA_REPLACEMENT_ISSUED_OK', $numberW($r10a)),
                Text::sprintf('COM_ALFA_CREDIT_ACCOUNT_CREDITED', '3,10', '3,10'),
            ],
            'non_vacuous (b)' => ['', '', DocumentHelper::STATUS_ISSUED, 310, 310, true, 372],
            '(b) refused'     => ['', [$framedW($ceilingW($w10b['order'], 3.72, 3.10))], [], [], []],
            '(b) kept'        => [true, true],
            '(b) untouched'   => true,
        ]);

    // ── [W11] the action pays a waiting note in, once ───────────────────────
    // 2026-10-02 (unit O2W additions; the main session's decision on the
    // unit's open point 1). r4 is the replacement whose pay-in failed at [W4].
    // A click on its row's action posts order.payInCreditNote with the row's
    // key: the note is paid in by the ONE pay-in the screen makes at Issue,
    // staff read the same line, and the row then says and offers nothing. The
    // same click again pays nothing: its key is spent. A click from a page
    // opened before the first one carries a key nobody spent, and the ledger
    // itself refuses the second credit.
    //
    // RE-AUTHORED 2026-10-02 (unit O2W fix pass; review O2W-R1 and the main
    // session's decision). The 'new key' leg used to pin that this second
    // click was shown as a failure: the ledger's "already been credited to a
    // wallet" inside the warning Issue shows ("Document issued, but the
    // customer credit was NOT applied ... note the amount"), with a failure
    // line in the credit log. Nothing was issued by that click, the credit IS
    // in the account, and nothing failed. A click on a note that is owed
    // nothing now answers, as information, that the note is already paid in
    // or refunded, and writes no failure line. The ledger still refuses under
    // its locks, so nothing is paid twice.
    $state['once'] ??= [];
    /** One click on a row's pay-in action, posted as its button posts it; the key is recorded for the teardown. */
    $payIn = static function (int $orderId, int $documentId, ?string $once) use ($postTyped, &$state): array {
        if ($once !== null) {
            // 2026-10-08 (TEST-CLEANUP): printed as it is recorded; its claim row is keyed by sha256 of it.
            $state['once'][] = FixtureIds::id('alfa_action_once', $once);
        }

        return $postTyped('payInCreditNote', ['id_order' => (string) $orderId, 'id_document' => (string) $documentId] + ($once === null ? [] : ['once' => $once]));
    };
    /** How many times a key was claimed, on the second connection. */
    $claimsOf = static fn (string $once): int => (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_action_once` WHERE key_hash = " . $oracle->quote(hash('sha256', $once))
    )->loadResult();
    $backToOrder = static fn (array $posted, int $orderId): bool => str_contains($posted['redirect'], 'view=order')
        && str_contains($posted['redirect'], 'layout=edit') && str_contains($posted['redirect'], 'id=' . $orderId)
        && !str_contains($posted['redirect'], 'tmpl=component');
    $outcomeOf = static fn (array $posted): array => [$posted['thrown'], $posted['error'], $posted['warning'], $posted['success'], $posted['other']];
    $repeatedSentence = 'This was not run again: it had already been submitted, or it was not started from its button. Nothing was paid in this time. The documents below show where each note stands.';
    $notWaitingSentence = 'Nothing was paid in: this is not a credit note of this order that was issued to customer credit. It may have changed after this page was opened. The documents below show where each note stands.';
    $creditedLine = static fn (string $amount, string $balance): string => Text::sprintf('COM_ALFA_CREDIT_ACCOUNT_CREDITED', $amount, $balance);

    $keyW11 = $offerR4['once'];
    $beforeW11 = [$noteRowsW($r4), $owedW($r4), $balanceW($w4['user'])];
    $clickW11 = $payIn($w4['order'], $r4, $keyW11);
    $afterW11 = [$noteRowsW($r4), $owedW($r4), $balanceW($w4['user'])];
    $rowAfterW11 = $rowOfW($renderPanel($w4['order'])['html'], $numberW($r4));
    $againW11 = $payIn($w4['order'], $r4, $keyW11);
    $staleKeyW11 = bin2hex(random_bytes(16));
    $logMarkW11 = $logSize($creditLog);
    $staleW11 = $payIn($w4['order'], $r4, $staleKeyW11);
    $failedAfterStaleW11 = $failedLinesW($logMarkW11, $numberW($r4));
    $alreadyPaidLine = Text::sprintf('COM_ALFA_CREDIT_ACCOUNT_ALREADY_PAID_IN', htmlspecialchars($numberW($r4), ENT_QUOTES, 'UTF-8'));

    $check('[W11] ★ a click on the waiting row\'s action pays the note in, by the pay-in the screen makes at Issue: staff read the credited line, the account holds the note\'s amount once, the task goes back to the order, and the row then says and offers nothing. A double click pays nothing twice: the same key is refused as already submitted, and a click that carries a key nobody spent pays nothing and is told, as information, that the note is already paid in or refunded: no warning, and no failure line in the credit log',
        [
            'non_vacuous' => [$r4 > 0, $beforeW11, \strlen($keyW11) >= 32],
            'paid in'     => [$outcomeOf($clickW11), $backToOrder($clickW11, $w4['order'])],
            'account'     => $afterW11,
            'row'         => [$rowAfterW11 !== '', $waitingAny($rowAfterW11), $payInOfW($rowAfterW11)['count']],
            'same key'    => $outcomeOf($againW11),
            'new key'     => $outcomeOf($staleW11),
            'log'         => $failedAfterStaleW11,
            'once'        => [$noteRowsW($r4), $owedW($r4), $balanceW($w4['user'])],
            'claims'      => [$claimsOf($keyW11), $claimsOf($staleKeyW11)],
            'strings'     => [Text::_('COM_ALFA_DOCUMENTS_CREDIT_PAY_IN_REPEATED'), preg_match('/CustomerCreditLedger|ActionRegistry|#\d|<|>/', Text::_('COM_ALFA_DOCUMENTS_CREDIT_PAY_IN_REPEATED'))],
        ],
        [
            'non_vacuous' => [true, [[], 310, 0], true],
            'paid in'     => [['', [], [], [$creditedLine('3,10', '3,10')], []], true],
            'account'     => [[310], 0, 310],
            'row'         => [true, 0, 0],
            'same key'    => ['', [], [$repeatedSentence], [], []],
            'new key'     => ['', [], [], [], [$alreadyPaidLine]],
            'log'         => 0,
            'once'        => [[310], 0, 310],
            'claims'      => [1, 1],
            'strings'     => [$repeatedSentence, 0],
        ]);

    // ── [W12] the action on a blocked account: the ledger's sentence, and the row keeps waiting ─
    // The panel does not know the account's state, so it offers the action;
    // the ledger refuses the credit in its plain sentence, staff read it in
    // the same warning as at Issue, nothing is written, and the row keeps its
    // sentence and its action. Unblocked, the next click pays the note in.
    $w12 = $fixtureW('w12', $frozenForCredit);
    $db->setQuery("UPDATE `{$p}users` SET block = 1 WHERE id = {$w12['user']}")->execute();
    $rowW12 = $rowOfW($renderPanel($w12['order'])['html'], $w12['number']);
    $logMarkW12 = $logSize($creditLog);
    $blockedW12 = $payIn($w12['order'], $w12['note'], $payInOfW($rowW12)['once']);
    // 2026-10-02 (unit O2W fix pass): a refusal that leaves the note waiting
    // is still a failure of the pay-in, and still takes its line in the
    // credit log; [W11] reads the same log for a click that is none.
    $failedLinesW12 = $failedLinesW($logMarkW12, $w12['number']);
    $waitsW12 = [$noteRowsW($w12['note']), $owedW($w12['note']), $balanceW($w12['user'])];
    $rowBlockedW12 = $rowOfW($renderPanel($w12['order'])['html'], $w12['number']);
    $db->setQuery("UPDATE `{$p}users` SET block = 0 WHERE id = {$w12['user']}")->execute();
    $unblockedW12 = $payIn($w12['order'], $w12['note'], $payInOfW($rowBlockedW12)['once']);

    $check('[W12] ★ the action on a note whose customer was blocked by an administrator is refused by the ledger: staff read its plain sentence in the same warning as at Issue, escaped once, with no class name; nothing is written, and the row keeps its sentence and its action; once the account is unblocked the next click pays the note in',
        [
            'non_vacuous' => [$w12['error'], $payInOfW($rowW12)['count']],
            'refused'     => $outcomeOf($blockedW12),
            'logged'      => $failedLinesW12,
            'prefix'      => (bool) array_filter($blockedW12['warning'], static fn (string $m): bool => str_contains($m, 'CustomerCreditLedger')),
            'waits'       => [$waitsW12, substr_count($rowBlockedW12, $waitingLineOf($w12['order'], 3.10)), $clickOf($payInOfW($rowBlockedW12))],
            'unblocked'   => [$outcomeOf($unblockedW12), $noteRowsW($w12['note']), $owedW($w12['note']), $balanceW($w12['user'])],
        ],
        [
            'non_vacuous' => ['', 1],
            'refused'     => ['', [], [$notPaidIn($blockedSentence)], [], []],
            'logged'      => 1,
            'prefix'      => false,
            'waits'       => [[[], 310, 0], 1, $clickWanted($w12['order'], $w12['note'])],
            'unblocked'   => [['', [], [], [$creditedLine('3,10', '3,10')], []], [310], 0, 310],
        ]);

    // ── [W13] what the task refuses, and in which order ─────────────────────
    // The task is gated as issuing the credit is: Orders: Edit together with
    // Sales Documents: Create, asked after the token and before anything is
    // read, as a 403. It pays in only a note of the posted order that was
    // issued to customer credit: any other note would have its money sent a
    // second way, so it is refused before the ledger is asked and before the
    // key is spent. A voided note is the ledger's to refuse. A request with no
    // key runs nothing. The fixture note is then paid in with the key the
    // refused requests did not spend.
    //
    // RE-AUTHORED 2026-10-02 (unit O2W fix pass; review O2W-R1). The 'voided'
    // leg used to read the ledger's sentence inside the warning of a note
    // that was not paid in. That warning now tells staff that the note waits
    // on its row and how to settle it, which is untrue of a voided note: it
    // waits for nothing. Its refusal is framed as a note customer credit
    // cannot receive, the frame Issue uses before numbering.
    $w13 = $fixtureW('w13', $frozenForCredit);
    $keyW13 = $payInOfW($rowOfW($renderPanel($w13['order'])['html'], $w13['number']))['once'];
    $actAs($replacerActor);
    $deniedW13 = $payIn($w13['order'], $w13['note'], $keyW13);
    Access::clearStatics();
    $app->loadIdentity($super);
    $plainKeyW13 = bin2hex(random_bytes(16));
    $plainW13 = $payIn($w7['order'], $w7['note'], $plainKeyW13);
    $elsewhereW13 = $payIn($w12['order'], $w13['note'], $keyW13);
    $missingW13 = $payIn($w13['order'], 0, $keyW13);
    $noKeyW13 = $payIn($w13['order'], $w13['note'], null);
    $voidedKeyW13 = bin2hex(random_bytes(16));
    $voidedW13 = $payIn($w4['order'], $w4['note'], $voidedKeyW13);
    $refusedStateW13 = [
        $noteRowsW($w13['note']), $owedW($w13['note']), $balanceW($w13['user']), $noteRowsW($w7['note']), $balanceW($w7['user']),
        $noteRowsW($w4['note']), $claimsOf($keyW13), $claimsOf($plainKeyW13),
    ];
    $paidW13 = $payIn($w13['order'], $w13['note'], $keyW13);
    $controllerCode = \SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Controller/OrderController.php');
    /** One method of the controller, comments stripped: from its name to the brace that closes it. */
    $methodOfW = static function (string $name) use ($controllerCode): string {
        $at = strpos($controllerCode, 'function ' . $name . '(');
        $end = $at === false ? false : strpos($controllerCode, "\n    }\n", $at);

        return $at === false || $end === false ? '' : substr($controllerCode, $at, $end - $at);
    };
    $payInTask = $methodOfW('payInCreditNote');
    $atW13 = static fn (string $needle): int => ($pos = strpos($payInTask, $needle)) === false ? -1 : $pos;
    // The task reads the note through the order screen's service, which
    // refuses a note that does not wait with a RefusedException, and pays it
    // in through that service's one pay-in, the one the REST API runs too.
    $issueServiceCode = \SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Document/OrderDocumentIssue.php');
    // Re-authored 2026-10-02 (unit WALLET-WORDS, W7): the account is named as every sentence staff read names it.
    // Re-authored (copy-clean 2026-10-12, owner ruling): '...has been voided; its money cannot be paid...'.
    $voidedSentence = sprintf('credit note %s has been voided; its money cannot be paid into the customer\'s credit account.', $w4['number']);

    $check('[W13] ★ order.payInCreditNote is refused with a 403 for whoever may not issue the credit, before anything is read and before its key is spent; a note with no destination, a note of another order and a document that does not exist are refused in the task\'s own plain sentence, before the ledger is asked and before the key is spent; a request with no key runs nothing; a voided note is refused by the ledger in its own sentence, framed as a note customer credit cannot receive. Nothing is written by any of them, and the note is then paid in with the key they left unspent. In the task the token is checked first, then the permission, both before any read and outside any try, and the pay-in is the screen\'s one pay-in, with no copy of its own',
        [
            'non_vacuous' => [$w13['error'], \strlen($keyW13) >= 32, $w7['error'], $status($w4['note'])],
            'denied'      => [$deniedW13['code'], str_contains($deniedW13['thrown'], Text::_('JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN')), $deniedW13['success'], $deniedW13['warning'], $deniedW13['error']],
            'no destination' => $outcomeOf($plainW13),
            'another order'  => $outcomeOf($elsewhereW13),
            'no document'    => $outcomeOf($missingW13),
            'no key'      => $outcomeOf($noKeyW13),
            'voided'      => $outcomeOf($voidedW13),
            'nothing'     => $refusedStateW13,
            'then paid'   => [$outcomeOf($paidW13), $noteRowsW($w13['note']), $owedW($w13['note']), $balanceW($w13['user']), $claimsOf($keyW13)],
            'strings'     => [Text::_('COM_ALFA_DOCUMENTS_CREDIT_PAY_IN_NOT_WAITING'), preg_match('/CustomerCreditLedger|ActionRegistry|#\d|<|>/', Text::_('COM_ALFA_DOCUMENTS_CREDIT_PAY_IN_NOT_WAITING'))],
            'task'        => [
                $payInTask !== '',
                $atW13('$this->checkToken();') >= 0 && $atW13('$this->checkToken();') < $atW13('$this->assertCanIssueDocument();'),
                $atW13('$this->assertCanIssueDocument();') >= 0 && $atW13('$this->assertCanIssueDocument();') < $atW13('OrderDocumentIssue::waitingCreditNote('),
                $atW13('OrderDocumentIssue::waitingCreditNote(') >= 0 && $atW13('OrderDocumentIssue::waitingCreditNote(') < $atW13('ActionRegistry::refuseUnsafeRequest('),
                $atW13('ActionRegistry::refuseUnsafeRequest(') >= 0 && $atW13('ActionRegistry::refuseUnsafeRequest(') < $atW13('$this->creditToAccount('),
                substr_count($payInTask, '$this->creditToAccount('), substr_count($payInTask, 'applyCreditNote('),
                // The task's one try opens after both gates and catches the service's refusal alone.
                [substr_count($payInTask, 'try {'), $atW13('try {') > $atW13('$this->assertCanIssueDocument();'), substr_count($payInTask, 'catch (RefusedException $e)')],
                [
                    substr_count($controllerCode, 'CustomerCreditLedger::applyCreditNote('),
                    substr_count($controllerCode, 'OrderDocumentIssue::payIn('),
                    substr_count($issueServiceCode, 'CustomerCreditLedger::applyCreditNote('),
                ],
            ],
        ],
        [
            'non_vacuous' => ['', true, '', DocumentHelper::STATUS_VOIDED],
            'denied'      => [403, true, [], [], []],
            'no destination' => ['', [], [$notWaitingSentence], [], []],
            'another order'  => ['', [], [$notWaitingSentence], [], []],
            'no document'    => ['', [], [$notWaitingSentence], [], []],
            'no key'      => ['', [], [$repeatedSentence], [], []],
            'voided'      => ['', [], [$framedW($voidedSentence)], [], []],
            'nothing'     => [[], 310, 0, [], 0, [], 0, 0],
            'then paid'   => [['', [], [], [$creditedLine('3,10', '3,10')], []], [310], 0, 310, 1],
            'strings'     => [$notWaitingSentence, 0],
            'task'        => [true, true, true, true, true, 1, 0, [1, true, 1], [0, 1, 1]],
        ]);

    // ── [W14] a source with no destination asks nothing of the account ──────
    // 2026-10-02 (unit O2W additions). The account is asked for a replacement
    // that is sent to it, and for no other: a credit note whose money went
    // another way is replaced as before, whatever the state of the customer's
    // account. Here the customer is blocked by an administrator: the Replace
    // goes through, and nothing reaches the account. A pin: it holds before
    // and after the check exists, and fails if the check is asked of every
    // credit note.
    $w14 = $fixtureW('w14', null);
    $db->setQuery("UPDATE `{$p}users` SET block = 1 WHERE id = {$w14['user']}")->execute();
    $proposalW14 = VoidAndReplace::propose($w14['note'], $super);
    $postedW14 = $replaceThroughScreen($w14, (string) $proposalW14->fingerprint, 'no destination, the account blocked');
    $r14 = $replacementOfW($w14['note']);

    if ($r14 > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $r14);
    }

    $check('[W14] a Replace of a credit note that carries no destination asks nothing of the customer\'s account: with the account blocked by an administrator it goes through as before, the replacement carries no destination, staff read one line, and nothing reaches the account',
        [
            'non_vacuous' => [$w14['error'], $proposalW14->available, $destinationW($w14['note'])],
            'posted'      => [$postedW14['thrown'], $postedW14['error'], $postedW14['warning'], $postedW14['other'], $returned($postedW14)],
            'replaced'    => [$status($w14['note']), $r14 > 0, $destinationW($r14), $noteRowsW($r14), $balanceW($w14['user'])],
            'told'        => $postedW14['success'],
        ],
        [
            'non_vacuous' => ['', true, 'none'],
            'posted'      => ['', [], [], [], true],
            'replaced'    => [DocumentHelper::STATUS_VOIDED, true, 'none', [], 0],
            'told'        => [Text::sprintf('COM_ALFA_REPLACEMENT_ISSUED_OK', $numberW($r14))],
        ]);

    // ── [W15] the warning of a replacement whose pay-in did not land: the four facts ─
    // 2026-10-02 (unit O2W fix pass; review O2W-R1 and the main session's
    // decision). The warning used to end "note the amount; the failure is
    // recorded in the com_alfa.credit log", which asks staff to settle the
    // credit by hand; the note then kept waiting with its pay-in, and one later
    // click paid the same credit again. One sentence now serves Issue, Replace
    // and the pay-in action, and says four things in plain words: the credit
    // was not paid in and why; the note waits on its row; the three ways out;
    // and that the amount must not also be credited by hand. Its head names no
    // document as issued, so it is true where nothing was issued by the click.
    // The other arms read the key; this one pins the words a Replace shows,
    // written out here. The reason is [W4]'s: the write failed.
    $fourFacts = static fn (string $escapedReason): string => 'The customer credit was NOT paid in: ' . $escapedReason
        . '. The credit note now waits in the order\'s documents: pay it in from its row once this is resolved, void it, or record a refund against it.'
        . ' Do not also credit the amount by hand.';
    $failedKeyText = Text::_('COM_ALFA_CREDIT_ACCOUNT_FAILED');

    $check('[W15] ★ the warning a Replace shows when the replacement\'s customer credit was not paid in says, in plain words, that it was not and why, that the credit note now waits on its row in the order\'s documents, the three ways out (pay it in from its row, void it, record a refund against it) and that the amount must not also be credited by hand; it names no log and no class, and no longer asks staff to note the amount',
        [
            'sentence' => $postedW4['warning'],
            'facts'    => [
                $failedKeyText !== 'COM_ALFA_CREDIT_ACCOUNT_FAILED',
                str_contains($failedKeyText, 'NOT paid in'), str_contains($failedKeyText, 'now waits in the order\'s documents'),
                str_contains($failedKeyText, 'pay it in from its row'), str_contains($failedKeyText, 'void it'), str_contains($failedKeyText, 'record a refund against it'),
                str_contains($failedKeyText, 'Do not also credit the amount by hand'),
            ],
            'gone'     => [
                stripos($failedKeyText, 'note the amount') !== false, stripos($failedKeyText, 'Document issued') !== false,
                preg_match('/com_alfa|\blog\b|CustomerCreditLedger|DocumentIssuer|#\d|<|>/i', $failedKeyText),
            ],
        ],
        [
            'sentence' => [$fourFacts('the customer&#039;s credit account could not be updated')],
            'facts'    => [true, true, true, true, true, true, true],
            'gone'     => [false, false, 0],
        ]);

    // ── [W16] what the pay-in action says: it waits, it is already paid in, it is voided ─
    // 2026-10-02 (unit O2W fix pass; review O2W-R1). The action issues nothing,
    // so none of its lines says a document was issued. A note that still waits
    // is told the four facts ([W12]'s blocked account). A click on a note that
    // is owed nothing (a second tab; a note paid in meanwhile) is not a
    // failure: staff read, as information, that the note is already paid in or
    // refunded ([W11]'s click with a key nobody spent). A note that no longer
    // stands waits for nothing, so its refusal is framed as a note customer
    // credit cannot receive, never as a note that waits ([W13]'s voided note).
    // The sentences are written out here.
    $alreadyPaidIn = static fn (string $number): string => 'Credit note ' . htmlspecialchars($number, ENT_QUOTES, 'UTF-8')
        . ' is already paid in or refunded. Nothing more was added to the customer\'s credit account.';
    $saidByTheAction = array_merge(
        $blockedW12['warning'], $blockedW12['success'], $blockedW12['other'],
        $staleW11['warning'], $staleW11['success'], $staleW11['other'],
        $voidedW13['warning'], $voidedW13['success'], $voidedW13['other'],
    );
    $alreadyKeyText = Text::_('COM_ALFA_CREDIT_ACCOUNT_ALREADY_PAID_IN');

    $check('[W16] ★ the pay-in action says what is true of the note it was asked for: a note that still waits is told the four facts (not paid in and why; it waits on its row; the three ways out; not by hand); a note that is owed nothing is told, as information, that it is already paid in or refunded and that nothing more was added; a voided note is told that customer credit cannot receive it, never that it waits. None of them says a document was issued',
        [
            'waits'   => $blockedW12['warning'],
            'settled' => [$staleW11['other'], $staleW11['warning'], $staleW11['error']],
            'voided'  => $voidedW13['warning'],
            'issued'  => (bool) array_filter($saidByTheAction, static fn (string $m): bool => stripos($m, 'issued') !== false),
            'string'  => [$alreadyKeyText !== 'COM_ALFA_CREDIT_ACCOUNT_ALREADY_PAID_IN', preg_match('/CustomerCreditLedger|ActionRegistry|wallet|#\d|<|>/', $alreadyKeyText)],
        ],
        [
            // Re-authored (copy-clean 2026-10-12, owner ruling): '...is blocked; return the money another way...'.
            'waits'   => [$fourFacts('the customer account is blocked; return the money another way, or unblock the account first')],
            'settled' => [[$alreadyPaidIn($numberW($r4))], [], []],
            'voided'  => [$framedW($voidedSentence)],
            'issued'  => false,
            'string'  => [true, 0],
        ]);

    // ── [W17] a refund is recorded only against a document that is issued ───
    // 2026-10-02 (unit O2W fix pass; review O2W-R6 and the main session's
    // decision; the guard is the payments ledger's own). A refund may name the
    // credit note it settles. The payments ledger asked that the named
    // document is of the order and within its own ceiling, not that it still
    // stands: after a Replace, a refund recorded against the VOIDED source (a
    // form opened before the Replace, a second operator) was accepted beside
    // the pay-in of the replacement, so the customer held the same credit
    // twice. A refund that names a document is refused unless that document
    // is issued, in plain words, before anything is written. A refund that
    // names an issued note is recorded as before, and so is one that names no
    // document. The sentence is written out here.
    /** One completed refund through the payments ledger, with what the ledger told staff. */
    $refundThrough = static function (int $orderId, float $amount, int $documentId) use ($app): array {
        $app->getMessageQueue(true);
        $thrown = '';
        $id = false;

        try {
            $id = PaymentLedger::create([
                'id_order' => $orderId, 'payment_type' => PaymentLedger::TYPE_REFUND,
                'transaction_status' => PaymentLedger::STATUS_COMPLETED, 'amount' => $amount,
                'id_payment_method' => 0, 'payment_method' => 'Void replace suite section W refund',
            ] + ($documentId > 0 ? ['id_document' => $documentId] : []));
        } catch (\Throwable $e) {
            $thrown = $e::class . ': ' . $e->getMessage();
        }

        $told = array_map(static fn (array $m): array => [(string) ($m['type'] ?? ''), (string) $m['message']], $app->getMessageQueue(true));

        return [
            'recorded' => \is_int($id) && $id > 0,
            'thrown'   => $thrown,
            'told'     => $told,
            'errors'   => array_values(array_filter($told, static fn (array $m): bool => $m[0] === 'error')),
        ];
    };
    $paymentRowsW = static fn (int $orderId): int => (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId}"
    )->loadResult();
    $settledAgainstW = static fn (int $documentId): int => $documentId <= 0 ? -1 : $minor(PaymentLedger::settledRefundForDocument($documentId));

    $w17 = $fixtureW('w17', $frozenForCredit);
    $proposalW17 = VoidAndReplace::propose($w17['note'], $super);
    $postedW17 = $replaceThroughScreen($w17, (string) $proposalW17->fingerprint, 'then a refund names the voided source');
    $r17 = $replacementOfW($w17['note']);

    if ($r17 > 0) {
        $state['documents'][] = FixtureIds::id('alfa_documents', $r17);
    }

    $stateW17 = static fn (): array => [
        $paymentRowsW($w17['order']), $settledAgainstW($w17['note']), $settledAgainstW($r17), $balanceW($w17['user']), $refundableW($w17['order']),
    ];
    $beforeW17 = $stateW17();
    $lateW17 = $refundThrough($w17['order'], 3.10, $w17['note']);
    $afterW17 = $stateW17();

    $w17b = $fixtureW('w17b', $frozenForCredit);
    $issuedW17 = $refundThrough($w17b['order'], 1.00, $w17b['note']);
    $plainW17 = $refundThrough($w17['order'], 1.00, 0);
    $voidedRefundSentence = sprintf(
        'This refund names document %s, which has been voided. A refund is recorded only against an issued document, so nothing was recorded.',
        $w17['number'],
    );

    $check('[W17] ★ a refund that names a document is recorded only while that document is issued: after a Replace, a refund recorded against the voided source is refused in one plain sentence, escaped, before anything is written (no payment row, nothing settled against the source or its replacement, the account and what the order can still give back unchanged); a refund that names an issued note is recorded as before and lowers what that note is owed; a refund that names no document is recorded as before',
        [
            'non_vacuous'   => [$w17['error'], $proposalW17->available, $postedW17['thrown'], $postedW17['error'], $postedW17['warning'], $status($w17['note']), $noteRowsW($r17), $beforeW17],
            'voided source' => [$lateW17['recorded'], $lateW17['thrown'], $lateW17['told']],
            'nothing'       => $afterW17 === $beforeW17,
            'technical'     => (bool) array_filter($lateW17['told'], static fn (array $m): bool => (bool) preg_match('/PaymentLedger|create\(\)|#\d/', $m[1])),
            'issued note'   => [$w17b['error'], $issuedW17['recorded'], $issuedW17['thrown'], $issuedW17['errors'], $owedW($w17b['note']), $settledAgainstW($w17b['note'])],
            'no document'   => [$plainW17['recorded'], $plainW17['thrown'], $plainW17['errors'], $paymentRowsW($w17['order']) - $beforeW17[0], $refundableW($w17['order'])],
        ],
        [
            'non_vacuous'   => ['', true, '', [], [], DocumentHelper::STATUS_VOIDED, [310], [1, 0, 0, 310, 5270]],
            'voided source' => [false, '', [['error', htmlspecialchars($voidedRefundSentence, ENT_QUOTES, 'UTF-8')]]],
            'nothing'       => true,
            'technical'     => false,
            'issued note'   => ['', true, '', [], 210, 100],
            'no document'   => [true, '', [], 1, 5170],
        ]);

    // ── [W18] the profile's manual credit and debit: what staff read when nothing was recorded ─
    // 2026-10-02 (unit WALLET-WORDS, W4; the O2W fix pass's open point 5). The
    // customer profile's Credit tab posts user.addCredit and user.deductCredit.
    // What was not recorded was queued as the exception's own message,
    // unescaped: a debit above the balance, an entry with no reason, an entry
    // of no amount and a write that failed all read "CustomerCreditLedger: ...".
    // Staff read plain words now, escaped once, with no class or log name: the
    // ledger's refusal in its plain reason; the screen's own sentence for a
    // missing reason and for no amount, asked before the ledger is; and its
    // own sentence for a write that failed, whose technical message goes to
    // the credit log. Nothing is written by any of them, and an entry that
    // can be recorded still is. The sentences are written out here.
    $app->loadIdentity($super);
    $customerW18 = (object) [
        'name' => 'Void Replace W18 ' . $run, 'username' => 'voidreplace.w18.' . $run,
        'email' => 'voidreplace.w18.' . $run . '@example.test', 'password' => '', 'block' => 0,
        'sendEmail' => 0, 'registerDate' => gmdate('Y-m-d H:i:s'), 'activation' => '', 'params' => '{}',
    ];
    $db->insertObject('#__users', $customerW18, 'id');
    $state['users'][] = FixtureIds::id('users', (int) $customerW18->id);
    $profileW18 = (object) ['id_user' => (int) $customerW18->id, 'note' => 'void replace suite [W18] ' . $run];
    $db->insertObject('#__alfa_users', $profileW18, 'id');
    $state['profiles'][] = FixtureIds::id('alfa_users', (int) $profileW18->id);
    CustomerCreditLedger::credit(userId: (int) $customerW18->id, amount: 3.10, note: 'void replace suite [W18] funding ' . $run);

    /**
     * POST one of the profile's two credit actions through the real controller.
     *
     * @return array{thrown: string, success: string[], error: string[], other: string[]}
     */
    $postProfile = static function (string $task, string $amount, string $reason) use ($app, $input, $factory, $profileW18): array {
        $fields = ['id' => (string) (int) $profileW18->id, 'credit_amount' => $amount, 'credit_reason' => $reason];
        $token = Session::getFormToken();
        $input->post->set($token, '1');

        foreach ($fields as $key => $value) {
            $input->set($key, $value);
            $input->post->set($key, $value);
        }

        $app->getMessageQueue(true);
        $thrown = '';

        try {
            if (!Session::checkToken()) {
                throw new \RuntimeException('the form token was not accepted');
            }

            $factory->createController('User', 'Administrator', [], $app, $input)->{$task}();
        } catch (\Throwable $e) {
            $thrown = $e::class . ': ' . $e->getMessage();
        } finally {
            $input->post->set($token, null);

            foreach (array_keys($fields) as $key) {
                $input->set($key, null);
                $input->post->set($key, null);
            }
        }

        $queued = ['thrown' => $thrown, 'success' => [], 'error' => [], 'other' => []];

        foreach ($app->getMessageQueue(true) as $message) {
            $type = (string) ($message['type'] ?? '');
            $queued[\in_array($type, ['success', 'error'], true) ? $type : 'other'][] = (string) $message['message'];
        }

        return $queued;
    };
    $writtenW18 = static fn (): array => [
        (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = " . (int) $customerW18->id)->loadResult(),
        $balanceW((int) $customerW18->id),
    ];
    $beforeW18 = $writtenW18();
    $aboveW18 = $postProfile('deductCredit', '10', 'a correction');
    $noReasonW18 = $postProfile('deductCredit', '1', '   ');
    $noAmountW18 = $postProfile('addCredit', '0', 'goodwill');

    // A write that fails: the account table refuses its first statement.
    $failWriteW18 = new class ($p . 'alfa_customer_credit_accounts') implements \Joomla\Database\QueryMonitorInterface {
        public bool $sprung = false;

        public function __construct(private string $table)
        {
        }

        public function startQuery(string $sql, ?array $boundParams = null): void
        {
            if (!$this->sprung && str_contains($sql, $this->table)) {
                $this->sprung = true;

                throw new \RuntimeException('void replace suite: the account table refused the <b>write</b>');
            }
        }

        public function stopQuery(): void
        {
        }
    };
    $monitorBeforeW18 = $db->getMonitor();
    $creditMarkW18 = $logSize($creditLog);
    $db->setMonitor($failWriteW18);

    try {
        $failedW18 = $postProfile('addCredit', '1', 'goodwill');
    } finally {
        $db->setMonitor($monitorBeforeW18);
    }

    $loggedW18 = $logSince($creditLog, $creditMarkW18);
    $afterW18 = $writtenW18();
    $shownW18 = implode('', array_merge(
        $aboveW18['error'], $aboveW18['other'], $noReasonW18['error'], $noReasonW18['other'],
        $noAmountW18['error'], $noAmountW18['other'], $failedW18['error'], $failedW18['other'],
    ));
    $plainW18 = static fn (string $sentence): array => ['', [], [htmlspecialchars($sentence, ENT_QUOTES, 'UTF-8')], []];
    $toldW18 = static fn (array $posted): array => [$posted['thrown'], $posted['success'], $posted['error'], $posted['other']];

    // The controls: an entry that can be recorded still is, each way.
    $creditedW18 = $postProfile('addCredit', '2', 'goodwill');
    $debitedW18 = $postProfile('deductCredit', '1', 'a correction');
    $controllerW18 = SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Controller/UserController.php');

    $check('[W18] ★ the profile\'s manual credit and debit tell staff in plain words, escaped once, with no class name, why nothing was recorded: a debit above the balance in the ledger\'s plain reason; no reason and no amount in the screen\'s own sentences; a write that failed in the screen\'s own sentence, with the technical message in the credit log and nowhere on the screen. None of them writes an entry, and a credit and a debit that can be recorded still are',
        [
            'non_vacuous'       => [(int) $profileW18->id > 0, $beforeW18, $failWriteW18->sprung],
            'above the balance' => $toldW18($aboveW18),
            'no reason'         => $toldW18($noReasonW18),
            'no amount'         => $toldW18($noAmountW18),
            'a failed write'    => $toldW18($failedW18),
            'class or log name' => preg_match('/CustomerCreditLedger|failed:|refused the|com_alfa|<b>/', $shownW18),
            'the log keeps it'  => substr_count($loggedW18, 'the account table refused the <b>write</b>'),
            'nothing written'   => $afterW18 === $beforeW18,
            'still recorded'    => [
                [$creditedW18['thrown'], \count($creditedW18['success']), $creditedW18['error']],
                [$debitedW18['thrown'], \count($debitedW18['success']), $debitedW18['error']],
                $writtenW18(),
            ],
            'one place queues'  => [substr_count($controllerW18, 'enqueueMessage($e->getMessage()'), substr_count($controllerW18, 'htmlspecialchars($refused, ENT_QUOTES, \'UTF-8\')')],
        ],
        [
            'non_vacuous'       => [true, [1, 310], true],
            'above the balance' => $plainW18('insufficient credit: balance 3,10, requested 10,00.'),
            // Re-authored (copy-clean 2026-10-12, owner ruling): '...for every credit entry; nothing was recorded.'.
            'no reason'         => $plainW18('A reason is mandatory for every credit entry; nothing was recorded.'),
            // Re-authored (copy-clean 2026-10-12, owner ruling): '...greater than zero; nothing was recorded.'.
            'no amount'         => $plainW18('Enter an amount greater than zero; nothing was recorded.'),
            // Re-authored (copy-clean 2026-10-12, owner ruling): '...could not be recorded just now; nothing was changed.'.
            'a failed write'    => $plainW18('The credit entry could not be recorded just now; nothing was changed.'),
            'class or log name' => 0,
            'the log keeps it'  => 1,
            'nothing written'   => true,
            'still recorded'    => [['', 1, []], ['', 1, []], [3, 410]],
            // The exception's message is queued nowhere; what was not recorded is escaped where it is queued.
            'one place queues'  => [0, 1],
        ]);

    // ── [W18b] an amount below the account's smallest unit ──────────────────
    // 2026-10-05 (unit SMALL-FIXES, item 6; the WALLET-WORDS unit's open point
    // 11). 0,004 passed the screen's own check; the ledger, which holds money at
    // its currency's scale, rounded it to no amount and refused it, and staff
    // read "could not be recorded just now". The screen asks the ledger's
    // question first and says why in plain words, naming the smallest amount
    // the account holds. Nothing is written either way; one minor unit is.
    // Re-authored 2026-10-08 (MONEY-INPUT; the owner's rule w25: a typed
    // amount finer than its currency is refused, never rounded): 0.004 has
    // more decimal places than the account's money holds and is refused as
    // that, naming the figure, the currency and its places. A figure no finer
    // than the money is at least one minor unit, so the sentence naming the
    // smallest amount is gone.
    $beforeW18b = $writtenW18();
    $belowCreditW18b = $postProfile('addCredit', '0.004', 'goodwill');
    $belowDebitW18b = $postProfile('deductCredit', '0.004', 'a correction');
    $afterW18b = $writtenW18();
    $oneUnitW18b = $postProfile('addCredit', '0.01', 'goodwill');
    $walletW18b = \Alfa\Component\Alfa\Site\Service\Pricing\Currency::getDefault();
    // Re-authored (copy-clean 2026-10-12, owner ruling): '...allows (N); nothing was recorded...'.
    $belowW18b = sprintf('Amount: "0.004" has more decimal places than %1$s allows (%2$d); nothing was recorded. An amount is never rounded: enter it to at most %2$d decimal places.', $walletW18b->getCode(), $walletW18b->getDecimalPlaces());

    $check('[W18b] ★ an amount finer than the customer\'s credit account\'s money, credited or deducted, is refused by the profile\'s own sentence naming the figure, the currency and its places, escaped once, and writes nothing; one minor unit is still recorded',
        [
            'non_vacuous'     => $beforeW18b,
            'credit'          => $toldW18($belowCreditW18b),
            'debit'           => $toldW18($belowDebitW18b),
            'nothing written' => $afterW18b === $beforeW18b,
            'one unit'        => [$oneUnitW18b['thrown'], \count($oneUnitW18b['success']), $oneUnitW18b['error'], $writtenW18()],
        ],
        [
            'non_vacuous'     => [3, 410],
            'credit'          => $plainW18($belowW18b),
            'debit'           => $plainW18($belowW18b),
            'nothing written' => true,
            'one unit'        => ['', 1, [], [4, 411]],
        ]);

    // ── [W9] no document of this section took a shop number ─────────────────
    $ordersW = array_map('intval', \array_slice($state['orders'], $sectionWFrom));

    $check('[W9] every document section W numbered, the notes and their replacements included, sits in a series this run made',
        [
            'orders'      => \count($ordersW),
            // Sixteen invoices, sixteen notes, and the replacements that landed
            // (2026-10-02, unit O2W fix pass: [W17]'s two orders).
            'numbered'    => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order IN (" . (implode(',', $ordersW) ?: '0') . ')')->loadResult() >= 32,
            'shop_series' => $shopSeriesIds === [] ? 0 : (int) $oracle->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order IN (" . (implode(',', $ordersW) ?: '0') . ') AND id_series IN (' . implode(',', $shopSeriesIds) . ')'
            )->loadResult(),
        ],
        ['orders' => 16, 'numbered' => true, 'shop_series' => 0]);

    // ═══════════════════════════════════════════════════════════════════════
    // RD — the document a refund names, judged on every write
    // ═══════════════════════════════════════════════════════════════════════
    // 2026-10-05 (unit REFUND-DOC-UPDATE; the O2W fix pass's open point 15.9
    // (2)). [W17] made create() refuse a refund that names a voided note. An
    // EDIT of a refund row read no document at all: it could put a voided
    // note, or another order's note, on an existing refund, raise a refund
    // above its note's own ceiling, or settle a pending refund whose note was
    // voided meanwhile. Each write of a refund row that names a document is
    // now judged as a new refund is, in the same words, under the same locks;
    // a settle asks only that the document still stands, and says how to go
    // on. A settle the provider confirms through the compare-and-set is money
    // that has already left: it is never refused; it is written as it is, a
    // CRITICAL line goes to the payments log and a notice to the bell.
    //
    // THE FIXTURES. Three orders of section W's shape, each with a note of
    // 3,10 that carries no destination, so the customer's account holds
    // nothing for them and every figure below is the payments ledger's own.
    // They come after [W9], which counts section W's orders; [RD7] asks the
    // same of these. A fixture that fails stops the run. The sentences are
    // written out here, never read back from the ledger.
    \Joomla\CMS\Log\Log::addLogger(
        ['logger' => 'callback', 'callback' => 'voidReplaceSuitePaymentsLine'],
        \Joomla\CMS\Log\Log::ALL,
        ['com_alfa.payments'],
    );
    $GLOBALS['voidReplaceSuitePaymentsLines'] = [];
    $sectionRDFrom = \count($state['orders']);
    $linesRD = static fn (): int => \count($GLOBALS['voidReplaceSuitePaymentsLines']);
    /** The CRITICAL lines of the payments log since a mark: [priority, message]. */
    $criticalSinceRD = static fn (int $mark): array => array_values(array_filter(
        \array_slice($GLOBALS['voidReplaceSuitePaymentsLines'], $mark),
        static fn (array $line): bool => $line[0] === \Joomla\CMS\Log\Log::CRITICAL,
    ));
    // The ledger tells staff a plain sentence for a refusal and writes its
    // detail, which names the caller, the document and the figures, to the
    // orders log. The arms read both.
    \Joomla\CMS\Log\Log::addLogger(
        ['logger' => 'callback', 'callback' => 'voidReplaceSuiteOrdersLine'],
        \Joomla\CMS\Log\Log::ALL,
        ['com_alfa.orders'],
    );
    $GLOBALS['voidReplaceSuiteOrdersLines'] = [];
    $ordersMarkRD = static fn (): int => \count($GLOBALS['voidReplaceSuiteOrdersLines']);
    /** How many times the orders log took one refusal's detail since a mark. */
    $loggedRD = static fn (int $mark, string $detail): int => \count(array_keys(
        \array_slice($GLOBALS['voidReplaceSuiteOrdersLines'], $mark),
        '[PaymentLedger] ' . $detail,
        true,
    ));

    $rdA = $fixtureW('rda', null);
    $rdB = $fixtureW('rdb', null);
    $rdC = $fixtureW('rdc', null);

    foreach (['rda' => $rdA, 'rdb' => $rdB, 'rdc' => $rdC] as $tagRD => $fxRD) {
        if ($fxRD['error'] !== '' || $fxRD['note'] <= 0) {
            throw new \RuntimeException("section RD: the note of fixture {$tagRD} was not issued: {$fxRD['error']}");
        }
    }

    /** A refund row the arms work on; one the ledger does not record stops the run. */
    $refundRD = static function (int $orderId, float $amount, string $transactionStatus, int $documentId) use (&$state): int {
        $id = PaymentLedger::create([
            'id_order' => $orderId, 'payment_type' => PaymentLedger::TYPE_REFUND,
            'transaction_status' => $transactionStatus, 'amount' => $amount,
            'id_payment_method' => 0, 'payment_method' => 'Void replace suite section RD refund',
        ] + ($documentId > 0 ? ['id_document' => $documentId] : []));

        if (!\is_int($id) || $id <= 0) {
            throw new \RuntimeException('section RD: a fixture refund was not recorded');
        }

        $state['refunds'][] = FixtureIds::id('alfa_order_payments', $id);

        return $id;
    };
    /** One write through the payments ledger: what it answered, what it threw, what it told staff. */
    $ledgerRD = static function (callable $write) use ($app): array {
        $app->getMessageQueue(true);
        $result = null;
        $thrown = '';

        try {
            $result = $write();
        } catch (\Throwable $e) {
            $thrown = $e::class . ': ' . $e->getMessage();
        }

        return [
            'result' => $result,
            'thrown' => $thrown,
            'told'   => array_map(static fn (array $m): array => [(string) ($m['type'] ?? ''), (string) $m['message']], $app->getMessageQueue(true)),
        ];
    };
    /** A payment row on the second connection: status, document, amount in minor units, order. */
    $rowRD = static function (int $id) use ($oracle, $p, $minor): array {
        $row = $oracle->setQuery(
            "SELECT transaction_status, COALESCE(id_document, 0) AS id_document, amount, id_order FROM `{$p}alfa_order_payments` WHERE id = {$id}"
        )->loadAssoc();

        return $row === null ? [] : [(string) $row['transaction_status'], (int) $row['id_document'], $minor($row['amount']), (int) $row['id_order']];
    };
    /**
     * The bell's notices keyed by one payment row, as the bell shows them to this run's reader, whose language the
     * sentences below are written in. A notice keeps its group as a language key and its title and message as keys
     * with their parameters, beside a copy in the shop's default administrator language, and the bell says them in
     * the reader's language (NotificationText).
     */
    $noticeRD = static fn (int $rowId): array => array_map(
        static fn (object $row): array => [
            'severity'     => (string) $row->severity,
            'notify_group' => NotificationText::group($row),
            'title'        => NotificationText::title($row),
            'message'      => NotificationText::message($row),
            'url'          => (string) $row->url,
        ],
        $oracle->setQuery(
            "SELECT severity, notify_group, title, title_key, message, message_key, text_domain, text_args, url FROM `{$p}alfa_notifications` WHERE dedup_key = "
            . $oracle->quote('payments.refund.unreconciled.' . $rowId)
        )->loadObjectList() ?: [],
    );
    $escRD = static fn (string $sentence): string => htmlspecialchars($sentence, ENT_QUOTES, 'UTF-8');
    $voidedOnCreateRD = static fn (string $number): string => sprintf(
        'This refund names document %s, which has been voided. A refund is recorded only against an issued document, so nothing was recorded.',
        $number,
    );
    $voidedOnSettleRD = static fn (string $number): string => sprintf(
        'This refund names document %s, which has been voided. Record it against the document that replaced it, or against no document.',
        $number,
    );
    $notOfOrderRD = static fn (int $documentId, int $orderId): string => sprintf(
        'update(): refund names document #%d, which is not a document of order #%d',
        $documentId,
        $orderId,
    );
    /** What staff read for a refusal whose reason is in the orders log: the general sentence, naming the order. */
    $notSavedRD = static fn (int $orderId): string => sprintf(
        'The payment record of order %d was not saved. The reason is in the orders log.',
        $orderId,
    );
    /** What staff read for a refund past its credit note: what the note has left, the note and the order. */
    $pastNoteRD = static fn (int $orderId, float $amount, string $number, float $left): string => sprintf(
        'The refund of %s was not recorded: on order %d, credit note %s has %s left to refund, '
        . 'counting what went back to the customer\'s credit account and through the gateway, refunds still pending included.',
        $moneyW($orderId, $amount),
        $orderId,
        $number,
        $moneyW($orderId, $left),
    );

    // ── [RD1] an edit cannot put a voided note on a refund row ──────────────
    // A Replace voids the first order's note and issues its replacement. A
    // refund recorded with no document is then edited to name the voided
    // source, through update() as the payment popup saves it, and through a
    // compare-and-set that settles nothing: both are refused in the create's
    // sentence and nothing is written. The same edit to the replacement is
    // recorded.
    $proposalRD1 = VoidAndReplace::propose($rdA['note'], $super);
    $postedRD1 = $replaceThroughScreen($rdA, (string) $proposalRD1->fingerprint, 'section RD: a refund is then edited onto the voided source');
    $replacementA = $replacementOfW($rdA['note']);

    if ($replacementA <= 0) {
        throw new \RuntimeException('section RD: the Replace of fixture rda issued no replacement: ' . $postedRD1['thrown'] . ' ' . implode(' ', $postedRD1['error']));
    }

    $state['documents'][] = FixtureIds::id('alfa_documents', $replacementA);
    $r1 = $refundRD($rdA['order'], 1.00, PaymentLedger::STATUS_COMPLETED, 0);
    $stateRD1 = static fn (): array => [$rowRD($r1), $paymentRowsW($rdA['order']), $settledAgainstW($rdA['note']), $settledAgainstW($replacementA)];
    $beforeRD1 = $stateRD1();
    $editRD1 = $ledgerRD(static fn () => PaymentLedger::update($r1, ['id_order' => $rdA['order'], 'id_document' => $rdA['note']]));
    $casRD1 = $ledgerRD(static fn () => PaymentLedger::updateIfStatus(
        $r1,
        ['id_order' => $rdA['order'], 'id_document' => $rdA['note']],
        PaymentLedger::STATUS_COMPLETED,
    ));
    $afterRD1 = $stateRD1();
    $toReplacementRD1 = $ledgerRD(static fn () => PaymentLedger::update($r1, ['id_order' => $rdA['order'], 'id_document' => $replacementA]));

    $check('[RD1] ★ an edit of a refund row cannot put a voided note on it: after a Replace, a refund edited to name the voided source is refused in the create\'s sentence, escaped, through update() and through a compare-and-set that settles nothing, and nothing is written; the same edit to the replacement is recorded',
        [
            'non_vacuous' => [$postedRD1['thrown'], $postedRD1['error'], $status($rdA['note']), $status($replacementA), $beforeRD1],
            'update'      => [$editRD1['result'], $editRD1['thrown'], $editRD1['told']],
            'cas'         => [$casRD1['result'], $casRD1['thrown'], $casRD1['told']],
            'nothing'     => $afterRD1 === $beforeRD1,
            'replacement' => [$toReplacementRD1['result'], $toReplacementRD1['thrown'], $toReplacementRD1['told'], $rowRD($r1), $settledAgainstW($replacementA)],
        ],
        [
            'non_vacuous' => ['', [], DocumentHelper::STATUS_VOIDED, DocumentHelper::STATUS_ISSUED, [[PaymentLedger::STATUS_COMPLETED, 0, 100, $rdA['order']], 2, 0, 0]],
            'update'      => [false, '', [['error', $escRD($voidedOnCreateRD($rdA['number']))]]],
            'cas'         => [PaymentLedger::WRITE_FAILED, '', [['error', $escRD($voidedOnCreateRD($rdA['number']))]]],
            'nothing'     => true,
            'replacement' => [true, '', [], [PaymentLedger::STATUS_COMPLETED, $replacementA, 100, $rdA['order']], 100],
        ]);

    // ── [RD2] an edit cannot put another order's note on a refund row ──────
    // The first order's refund edited to name the second order's note, and a
    // refund of the second order that names its own note moved to the first
    // order: each would leave a refund of one order naming another order's
    // note. Both are refused, and nothing is written. A caller's mistake,
    // staff read the general sentence naming the order; the orders log names
    // the document and the order.
    $r2 = $refundRD($rdB['order'], 0.50, PaymentLedger::STATUS_COMPLETED, $rdB['note']);
    $stateRD2 = static fn (): array => [
        $rowRD($r1), $rowRD($r2), $paymentRowsW($rdA['order']), $paymentRowsW($rdB['order']), $settledAgainstW($rdB['note']),
    ];
    $beforeRD2 = $stateRD2();
    $markEditRD2 = $ordersMarkRD();
    $editRD2 = $ledgerRD(static fn () => PaymentLedger::update($r1, ['id_order' => $rdA['order'], 'id_document' => $rdB['note']]));
    $loggedEditRD2 = $loggedRD($markEditRD2, $notOfOrderRD($rdB['note'], $rdA['order']));
    $markMoveRD2 = $ordersMarkRD();
    $moveRD2 = $ledgerRD(static fn () => PaymentLedger::update($r2, ['id_order' => $rdA['order']]));
    $loggedMoveRD2 = $loggedRD($markMoveRD2, $notOfOrderRD($rdB['note'], $rdA['order']));
    $afterRD2 = $stateRD2();

    $check('[RD2] ★ an edit of a refund row cannot leave it naming another order\'s note: a refund edited to name another order\'s note, and a refund moved to another order with its note, are refused, staff reading the sentence that names the order and the orders log naming the document and the order, and nothing is written',
        [
            'non_vacuous' => $beforeRD2,
            'other note'  => [$editRD2['result'], $editRD2['thrown'], $editRD2['told'], $loggedEditRD2],
            'moved'       => [$moveRD2['result'], $moveRD2['thrown'], $moveRD2['told'], $loggedMoveRD2],
            'nothing'     => $afterRD2 === $beforeRD2,
        ],
        [
            'non_vacuous' => [
                [PaymentLedger::STATUS_COMPLETED, $replacementA, 100, $rdA['order']], [PaymentLedger::STATUS_COMPLETED, $rdB['note'], 50, $rdB['order']], 2, 2, 50,
            ],
            'other note'  => [false, '', [['error', $escRD($notSavedRD($rdA['order']))]], 1],
            'moved'       => [false, '', [['error', $escRD($notSavedRD($rdA['order']))]], 1],
            'nothing'     => true,
        ]);

    // ── [RD3] an edit cannot raise a refund above its note's own ceiling ───
    // The first order's refund names the replacement (3,10) with 1,00. Raised
    // to 3,20 it would pay the note more than it is worth: refused, staff
    // reading the note's own sentence, whose figure left (3,10) leaves the row
    // itself out, and the orders log taking the create's detail, whose
    // "already returned" leaves it out too; nothing is written. Raised to
    // exactly 3,10 it is recorded: the row is never counted against itself.
    $stateRD3 = static fn (): array => [$rowRD($r1), $settledAgainstW($replacementA)];
    $beforeRD3 = $stateRD3();
    $markRD3 = $ordersMarkRD();
    $raiseRD3 = $ledgerRD(static fn () => PaymentLedger::update($r1, ['id_order' => $rdA['order'], 'amount' => 3.20]));
    $afterRD3 = $stateRD3();
    $ceilingRD3 = $ledgerRD(static fn () => PaymentLedger::update($r1, ['id_order' => $rdA['order'], 'amount' => 3.10]));
    // RE-AUTHORED 2026-10-05 (unit REFUND-DOC-UPDATE fix pass, F1): the
    // ceiling counts refunds still pending, and its sentence says so.
    $ceilingSentenceRD3 = sprintf(
        // Re-authored (copy-clean 2026-10-12, owner ruling): '...would pay credit note #N twice: X of Y already returned...'.
        'update(): refund of %.2f would pay credit note #%d twice: %s of %s already returned to the customer\'s credit account and through the gateway, refunds still pending included',
        3.20,
        $replacementA,
        $moneyW($rdA['order'], 0.00),
        $moneyW($rdA['order'], 3.10),
    );

    $check('[RD3] ★ an edit of a refund row cannot raise it above its note\'s own ceiling: raised past the note it is refused, staff reading the note\'s own sentence and the orders log the create\'s detail, each leaving the row itself out of what the note was already paid, and nothing is written; raised exactly to the ceiling it is recorded',
        [
            'non_vacuous'    => [$beforeRD3, $totalW($replacementA)],
            'raised'         => [$raiseRD3['result'], $raiseRD3['thrown'], $raiseRD3['told'], $loggedRD($markRD3, $ceilingSentenceRD3)],
            'nothing'        => $afterRD3 === $beforeRD3,
            'to the ceiling' => [$ceilingRD3['result'], $ceilingRD3['thrown'], $ceilingRD3['told'], $stateRD3()],
        ],
        [
            'non_vacuous'    => [[[PaymentLedger::STATUS_COMPLETED, $replacementA, 100, $rdA['order']], 100], 310],
            'raised'         => [false, '', [['error', $escRD($pastNoteRD($rdA['order'], 3.20, $numberW($replacementA), 3.10))]], 1],
            'nothing'        => true,
            'to the ceiling' => [true, '', [], [[PaymentLedger::STATUS_COMPLETED, $replacementA, 310, $rdA['order']], 310]],
        ]);

    // ── [RD4] a pending refund whose note was voided before it settles ─────
    // Three refunds of the third order wait, PENDING, against its note. The
    // note is then voided (a Replace is refused while refunds hold a note; a
    // plain void is not) and a note of the same 3,10 is issued in its place.
    // An operator's settle of a waiting refund is refused in the settle's own
    // sentence, which says how to go on, and nothing is written. Both ways on
    // are recorded: a refund re-stamped to the note issued in its place and
    // settled, and one re-stamped to no document and settled. The provider's
    // settle of the third, through the compare-and-set, is money that has
    // already left: it is written as it is, the books follow the provider, no
    // error is told, and one CRITICAL line goes to the payments log and one
    // notice to the bell, both naming the refund and the voided note.
    // Control: the provider's settle of a refund whose note stands logs and
    // marks nothing, and neither does one that lost its race.
    $p1 = $refundRD($rdC['order'], 1.00, PaymentLedger::STATUS_PENDING, $rdC['note']);
    $p2 = $refundRD($rdC['order'], 0.50, PaymentLedger::STATUS_PENDING, $rdC['note']);
    $p3 = $refundRD($rdC['order'], 0.25, PaymentLedger::STATUS_PENDING, $rdC['note']);
    $p5 = $refundRD($rdC['order'], 0.20, PaymentLedger::STATUS_PENDING, $rdC['note']);
    [, $voidErrorRD4] = $attempt(static fn () => DocumentIssuer::void($rdC['note'], 'void replace suite: section RD, the note is voided while refunds wait'));

    if ($voidErrorRD4 !== '') {
        throw new \RuntimeException('section RD: the note of fixture rdc was not voided: ' . $voidErrorRD4);
    }

    $cutRD4 = IncrementalCorrection::propose($rdC['order'], $rdC['invoice'], $super);
    [$inPlaceRD4, $inPlaceErrorRD4] = $cutRD4->available
        ? $attempt(static fn () => DocumentIssuer::issue(['id_series' => $restoreCreditSeries] + $cutRD4->draft))
        : [null, 'no proposal: ' . $cutRD4->reason];

    if (!\is_object($inPlaceRD4) || (int) $inPlaceRD4->id <= 0) {
        throw new \RuntimeException('section RD: no note was issued in place of the voided one: ' . $inPlaceErrorRD4);
    }

    $inPlaceC = (int) $inPlaceRD4->id;
    $state['documents'][] = FixtureIds::id('alfa_documents', $inPlaceC);
    $stateRD4 = static fn (): array => [$rowRD($p2), $settledAgainstW($rdC['note'])];
    $beforeRD4 = $stateRD4();
    $operatorRD4 = $ledgerRD(static fn () => PaymentLedger::update($p2, ['id_order' => $rdC['order'], 'transaction_status' => PaymentLedger::STATUS_REFUNDED]));
    $afterRD4 = $stateRD4();
    $inPlaceWayRD4 = $ledgerRD(static fn () => PaymentLedger::update(
        $p2,
        ['id_order' => $rdC['order'], 'id_document' => $inPlaceC, 'transaction_status' => PaymentLedger::STATUS_REFUNDED],
    ));
    $noDocumentWayRD4 = $ledgerRD(static fn () => PaymentLedger::update(
        $p3,
        ['id_order' => $rdC['order'], 'id_document' => '', 'transaction_status' => PaymentLedger::STATUS_REFUNDED],
    ));
    $waysOnRD4 = [
        $inPlaceWayRD4['result'], $inPlaceWayRD4['told'], $rowRD($p2),
        $noDocumentWayRD4['result'], $noDocumentWayRD4['told'], $rowRD($p3), $settledAgainstW($inPlaceC),
    ];
    $markRD4 = $linesRD();
    $providerRD4 = $ledgerRD(static fn () => PaymentLedger::updateIfStatus(
        $p1,
        ['id_order' => $rdC['order'], 'transaction_status' => PaymentLedger::STATUS_REFUNDED],
        PaymentLedger::STATUS_PENDING,
    ));
    $criticalRD4 = $criticalSinceRD($markRD4);
    // What the ledger tells on that settle is no error and no warning. The
    // notice is saved through the notifications model, whose save listeners
    // may speak for themselves (the demo's Demo Pack says it saw the save).
    $providerToldRD4 = array_values(array_filter($providerRD4['told'], static fn (array $m): bool => \in_array($m[0], ['error', 'warning'], true)));
    // A provider's settle that lost its race (the row is not in the status it
    // expected) wrote nothing, so nothing is logged or marked for it.
    $markRacedRD4 = $linesRD();
    $racedRD4 = $ledgerRD(static fn () => PaymentLedger::updateIfStatus(
        $p5,
        ['id_order' => $rdC['order'], 'transaction_status' => PaymentLedger::STATUS_REFUNDED],
        PaymentLedger::STATUS_AUTHORIZED,
    ));
    $racedLegRD4 = [$racedRD4['result'], $racedRD4['thrown'], $racedRD4['told'], $rowRD($p5), $criticalSinceRD($markRacedRD4), $noticeRD($p5)];
    $p4 = $refundRD($rdC['order'], 0.30, PaymentLedger::STATUS_PENDING, $inPlaceC);
    $markControlRD4 = $linesRD();
    $controlRD4 = $ledgerRD(static fn () => PaymentLedger::updateIfStatus(
        $p4,
        ['id_order' => $rdC['order'], 'transaction_status' => PaymentLedger::STATUS_REFUNDED],
        PaymentLedger::STATUS_PENDING,
    ));
    $criticalControlRD4 = $criticalSinceRD($markControlRD4);
    $settleSentenceRD4 = $voidedOnSettleRD($rdC['number']);

    $check('[RD4] ★ a pending refund whose note was voided before it settles: an operator\'s settle is refused in plain words that say how to go on, and nothing is written; re-stamped to the note issued in its place, or to no document, it is settled; the provider\'s settle is never refused: it is written as it is, with one CRITICAL line in the payments log and one notice for staff, both naming the refund and the voided note; a provider\'s settle against a standing note, or one that lost its race, logs and marks nothing',
        [
            'non_vacuous' => [$status($rdC['note']), $status($inPlaceC), $totalW($inPlaceC), $beforeRD4],
            'operator'    => [$operatorRD4['result'], $operatorRD4['thrown'], $operatorRD4['told']],
            'nothing'     => $afterRD4 === $beforeRD4,
            'ways on'     => $waysOnRD4,
            'provider'    => [$providerRD4['result'], $providerRD4['thrown'], $providerToldRD4, $rowRD($p1), $settledAgainstW($rdC['note'])],
            'critical'    => $criticalRD4,
            'notice'      => $noticeRD($p1),
            'control'     => [$controlRD4['result'], $controlRD4['told'], $rowRD($p4), $criticalControlRD4, $noticeRD($p4)],
            'raced'       => $racedLegRD4,
        ],
        [
            'non_vacuous' => [DocumentHelper::STATUS_VOIDED, DocumentHelper::STATUS_ISSUED, 310, [[PaymentLedger::STATUS_PENDING, $rdC['note'], 50, $rdC['order']], 0]],
            'operator'    => [false, '', [['error', $escRD($settleSentenceRD4)]]],
            'nothing'     => true,
            'ways on'     => [
                true, [], [PaymentLedger::STATUS_REFUNDED, $inPlaceC, 50, $rdC['order']],
                true, [], [PaymentLedger::STATUS_REFUNDED, 0, 25, $rdC['order']], 50,
            ],
            'provider'    => [PaymentLedger::WRITE_OK, '', [], [PaymentLedger::STATUS_REFUNDED, $rdC['note'], 100, $rdC['order']], 100],
            'critical'    => [[
                \Joomla\CMS\Log\Log::CRITICAL,
                sprintf(
                    // Re-authored (copy-clean 2026-10-12, owner ruling): '...: <reason>; reconcile manually.'.
                    'Refund #%d of order #%d was settled as the provider confirmed it, against the ledger\'s check: %s; reconcile manually.',
                    $p1,
                    $rdC['order'],
                    rtrim($settleSentenceRD4, '.'),
                ),
            ]],
            // RE-AUTHORED 2026-10-05 (unit REFUND-DOC-UPDATE fix pass, F5): the
            // notice is plain words from a language key, written out here.
            'notice'      => [[
                'severity'     => 'danger',
                'notify_group' => 'Payments',
                'title'        => 'Order #' . $rdC['order'] . ': a refund needs reconciling',
                'message'      => 'The provider confirmed refund #' . $p1 . ' of ' . $moneyW($rdC['order'], 1.00) . ', so it is recorded as settled, but it names credit note '
                    . $rdC['number'] . ', which has been voided. Record the refund against the document that replaced it, or against no document.',
                'url'          => 'index.php?option=com_alfa&task=order.edit&id=' . $rdC['order'],
            ]],
            'control'     => [PaymentLedger::WRITE_OK, [], [PaymentLedger::STATUS_REFUNDED, $inPlaceC, 30, $rdC['order']], [], []],
            'raced'       => [PaymentLedger::WRITE_RACED, '', [], [PaymentLedger::STATUS_PENDING, $rdC['note'], 20, $rdC['order']], [], []],
        ]);

    // ── [RD5] what the document does not answer for is as before ───────────
    // A refund that names no document: its amount edited and settled by an
    // operator, and another settled by the provider, all recorded with no
    // CRITICAL line and no notice. And the refund the provider settled
    // against the voided note in [RD4]: an edit of its note, and the popup
    // posting its own values back, are recorded: nothing the document answers
    // for moved.
    $q1 = $refundRD($rdC['order'], 2.00, PaymentLedger::STATUS_PENDING, 0);
    $q2 = $refundRD($rdC['order'], 0.40, PaymentLedger::STATUS_PENDING, 0);
    $markRD5 = $linesRD();
    $amountRD5 = $ledgerRD(static fn () => PaymentLedger::update($q1, ['id_order' => $rdC['order'], 'amount' => 2.50]));
    $settleRD5 = $ledgerRD(static fn () => PaymentLedger::update($q1, ['id_order' => $rdC['order'], 'transaction_status' => PaymentLedger::STATUS_REFUNDED]));
    $providerRD5 = $ledgerRD(static fn () => PaymentLedger::updateIfStatus(
        $q2,
        ['id_order' => $rdC['order'], 'transaction_status' => PaymentLedger::STATUS_REFUNDED],
        PaymentLedger::STATUS_PENDING,
    ));
    $noteRD5 = $ledgerRD(static fn () => PaymentLedger::update($p1, ['id_order' => $rdC['order'], 'note' => 'void replace suite: section RD, a note on a settled refund']));
    $postedBackRD5 = $ledgerRD(static fn () => PaymentLedger::update($p1, [
        'id_order' => $rdC['order'], 'payment_type' => PaymentLedger::TYPE_REFUND, 'transaction_status' => PaymentLedger::STATUS_REFUNDED,
        'amount' => 1.00, 'id_document' => (string) $rdC['note'], 'note' => 'void replace suite: section RD, its own values posted back',
    ]));
    $criticalRD5 = $criticalSinceRD($markRD5);

    $check('[RD5] a refund that names no document is as before (an amount edit, an operator\'s settle, a provider\'s settle), and an edit that moves nothing the document answers for is recorded on a refund whose note was voided since; none logs CRITICAL or leaves a notice',
        [
            'no document' => [
                $amountRD5['result'], $amountRD5['told'], $settleRD5['result'], $settleRD5['told'], $rowRD($q1),
                $providerRD5['result'], $providerRD5['told'], $rowRD($q2),
            ],
            'unchanged'   => [$noteRD5['result'], $noteRD5['told'], $postedBackRD5['result'], $postedBackRD5['told'], $rowRD($p1)],
            'quiet'       => [$criticalRD5, $noticeRD($q1), $noticeRD($q2)],
        ],
        [
            'no document' => [
                true, [], true, [], [PaymentLedger::STATUS_REFUNDED, 0, 250, $rdC['order']],
                PaymentLedger::WRITE_OK, [], [PaymentLedger::STATUS_REFUNDED, 0, 40, $rdC['order']],
            ],
            'unchanged'   => [true, [], true, [], [PaymentLedger::STATUS_REFUNDED, $rdC['note'], 100, $rdC['order']]],
            'quiet'       => [[], [], []],
        ]);

    // ── [RD6] the create path is as it was, gateway_moved included ─────────
    // A provider refund recorded through refundPayment() with gateway_moved
    // that names the first order's voided note: create() refuses the row in
    // its sentence, nothing is written, and refundPayment() answers
    // unreconciled with its own CRITICAL line, as before. It leaves no notice.
    // And create()'s two other refusals keep their words in the orders log,
    // staff reading the general sentence and the note's own: a refund of the
    // third order naming the second order's note, and one past the ceiling of
    // the note issued in [RD4] (0,80 of its 3,10 settled there).
    $stateCreateRD6 = static fn (): array => [$paymentRowsW($rdC['order']), $settledAgainstW($inPlaceC)];
    $beforeCreateRD6 = $stateCreateRD6();
    $markOtherNoteRD6 = $ordersMarkRD();
    $otherNoteRD6 = $ledgerRD(static fn () => PaymentLedger::create([
        'id_order' => $rdC['order'], 'payment_type' => PaymentLedger::TYPE_REFUND, 'transaction_status' => PaymentLedger::STATUS_COMPLETED,
        'amount' => 0.10, 'id_document' => $rdB['note'], 'id_payment_method' => 0, 'payment_method' => 'Void replace suite section RD refund',
    ]));
    $loggedOtherNoteRD6 = $loggedRD($markOtherNoteRD6, sprintf('create(): refund names document #%d, which is not a document of order #%d', $rdB['note'], $rdC['order']));
    $markPastCeilingRD6 = $ordersMarkRD();
    $pastCeilingRD6 = $ledgerRD(static fn () => PaymentLedger::create([
        'id_order' => $rdC['order'], 'payment_type' => PaymentLedger::TYPE_REFUND, 'transaction_status' => PaymentLedger::STATUS_COMPLETED,
        'amount' => 2.40, 'id_document' => $inPlaceC, 'id_payment_method' => 0, 'payment_method' => 'Void replace suite section RD refund',
    ]));
    // RE-AUTHORED 2026-10-05 (unit REFUND-DOC-UPDATE fix pass, F1): the
    // ceiling counts refunds still pending, and its sentence says so.
    $loggedPastCeilingRD6 = $loggedRD($markPastCeilingRD6, sprintf(
        // Re-authored (copy-clean 2026-10-12, owner ruling): '...would pay credit note #N twice: X of Y already returned...'.
        'create(): refund of %.2f would pay credit note #%d twice: %s of %s already returned to the customer\'s credit account and through the gateway, refunds still pending included',
        2.40,
        $inPlaceC,
        $moneyW($rdC['order'], 0.80),
        $moneyW($rdC['order'], 3.10),
    ));
    $afterCreateRD6 = $stateCreateRD6();
    $paymentA = (int) $oracle->setQuery(
        "SELECT id FROM `{$p}alfa_order_payments` WHERE id_order = {$rdA['order']} AND payment_type = 'payment' ORDER BY id LIMIT 1"
    )->loadResult();

    if ($paymentA <= 0) {
        throw new \RuntimeException('section RD: the payment of fixture rda was not found');
    }

    $state['refunds'][] = FixtureIds::id('alfa_order_payments', $paymentA);
    $stateRD6 = static fn (): array => [$rowRD($paymentA), $paymentRowsW($rdA['order']), $settledAgainstW($rdA['note'])];
    $beforeRD6 = $stateRD6();
    $markRD6 = $linesRD();
    $gatewayRD6 = $ledgerRD(static fn () => PaymentLedger::refundPayment(
        $paymentA,
        Money::of(1.00, OrderItemLines::orderCurrency(orderId: $rdA['order'])),
        ['gateway_moved' => true, 'document' => $rdA['note'], 'transaction_id' => 'void-replace-rd6-' . $run],
    ));
    $criticalRD6 = $criticalSinceRD($markRD6);

    $check('[RD6] the create path is unchanged: a provider refund recorded with gateway_moved against a voided note is refused by create() in its sentence, nothing is written, and refundPayment() answers unreconciled with its CRITICAL line; it leaves no notice; create()\'s refusals of another order\'s note and of a refund past the note\'s ceiling keep their words in the orders log, and staff read the general sentence and the note\'s own',
        [
            'other note'  => [$otherNoteRD6['result'], $otherNoteRD6['thrown'], $otherNoteRD6['told'], $loggedOtherNoteRD6],
            'ceiling'     => [$pastCeilingRD6['result'], $pastCeilingRD6['thrown'], $pastCeilingRD6['told'], $loggedPastCeilingRD6],
            'created'     => [$beforeCreateRD6, $afterCreateRD6 === $beforeCreateRD6],
            'non_vacuous' => [$status($rdA['note']), $rowRD($paymentA)],
            'answer'      => [
                $gatewayRD6['result']['outcome'] ?? null, (int) ($gatewayRD6['result']['refund_id'] ?? 0) > 0, str_contains((string) ($gatewayRD6['result']['reason'] ?? ''), 'keeps it'),
                // p262 r6b: the core's own sentences only (error and warning): the kept row's notice is saved through the
                // notifications model, whose save listeners may speak for themselves (as [RD4] says of its provider leg).
                $gatewayRD6['thrown'], array_values(array_filter($gatewayRD6['told'], static fn (array $m): bool => \in_array($m[0], ['error', 'warning'], true))),
            ],
            'critical'    => [\count($criticalRD6), $criticalRD6[0] ?? null],
            'nothing'     => $stateRD6() === $beforeRD6,
            'no notice'   => \count($noticeRD($paymentA)),
        ],
        [
            'other note'  => [false, '', [['error', $escRD($notSavedRD($rdC['order']))]], 1],
            'ceiling'     => [false, '', [['error', $escRD($pastNoteRD($rdC['order'], 2.40, $numberW($inPlaceC), 2.30))]], 1],
            'created'     => [[8, 80], true],
            'non_vacuous' => [DocumentHelper::STATUS_VOIDED, [PaymentLedger::STATUS_COMPLETED, 0, 5580, $rdA['order']]],
            'answer'      => [
                // Re-authored (copy-clean 2026-10-12, owner ruling): '...is not in the books; reconcile manually'.
                // p262 r6 (main): kept, not refused: a row of its own (its id), the create's sentence still told.
                PaymentLedger::OUTCOME_UNRECONCILED, true, true,
                '', [['error', $escRD($voidedOnCreateRD($rdA['number']))]],
            ],
            // p262 r6 (main): the CRITICAL line stays (first); the kept row adds its own CRITICAL line, a row (not
            // nothing) and the unreconciled notice.
            'critical'    => [2, [
                \Joomla\CMS\Log\Log::CRITICAL,
                sprintf('Payment #%d: gateway refund of %.2f succeeded but the ledger row was %s; reconcile manually.', $paymentA, 1.00, 'rejected'),
            ]],
            'nothing'     => false,
            'no notice'   => 1,
        ]);

    // ── [RD7] no document of section RD took a shop number ──────────────────
    $ordersRD = array_map('intval', \array_slice($state['orders'], $sectionRDFrom));

    $check('[RD7] every document section RD numbered (three invoices, three notes, the replacement and the note issued in place of a voided one) sits in a series this run made',
        [
            'orders'      => \count($ordersRD),
            'numbered'    => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order IN (" . (implode(',', $ordersRD) ?: '0') . ')')->loadResult(),
            'shop_series' => $shopSeriesIds === [] ? 0 : (int) $oracle->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order IN (" . (implode(',', $ordersRD) ?: '0') . ') AND id_series IN (' . implode(',', $shopSeriesIds) . ')'
            )->loadResult(),
        ],
        ['orders' => 3, 'numbered' => 8, 'shop_series' => 0]);

    // ═══════════════════════════════════════════════════════════════════════
    // RD, FIX PASS — the note's ceiling counts what is in flight; a settle
    // weighs it; staff and a payment plugin settle through different doors
    // ═══════════════════════════════════════════════════════════════════════
    // 2026-10-05 (unit REFUND-DOC-UPDATE fix pass; verification.md F1-F5 and
    // the main session's decisions). Fixtures of section W's shape, run-tagged;
    // a fixture that fails stops the run; every refund row is recorded for the
    // notices the sweep removes. The sentences are written out here.
    $sectionRDFixFrom = \count($state['orders']);
    $fixtureRD = static function (string $tag) use ($fixtureW): array {
        $fx = $fixtureW($tag, null);

        if ($fx['error'] !== '' || $fx['note'] <= 0) {
            throw new \RuntimeException("section RD: the note of fixture {$tag} was not issued: {$fx['error']}");
        }

        return $fx;
    };
    $ceilingSentenceRD = static fn (string $caller, float $amount, int $documentId, string $paid, string $total): string => sprintf(
        // Re-authored (copy-clean 2026-10-12, owner ruling): '...would pay credit note #N twice: X of Y already returned...'.
        '%s: refund of %.2f would pay credit note #%d twice: %s of %s already returned to the customer\'s credit account and through the gateway, refunds still pending included',
        $caller,
        $amount,
        $documentId,
        $paid,
        $total,
    );
    $activityRD = static fn (int $orderId): int => (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId}"
    )->loadResult();
    /** Only what was told as an error or a warning: a listener of a notice's save may speak for itself. */
    $errorsToldRD = static fn (array $told): array => array_values(array_filter($told, static fn (array $m): bool => \in_array($m[0], ['error', 'warning'], true)));

    // ── [RD8] a row turned into a refund while it names a voided note ───────
    // The verifier's [VF10]. A failed payment row of the third order that names
    // its voided note is edited into a pending refund: it is judged as a new
    // refund, refused in the create's voided sentence, and nothing is written.
    // The build already did this; the arm pins it (a mutant without the type
    // trigger survived every earlier arm).
    $g1 = PaymentLedger::create([
        'id_order' => $rdC['order'], 'payment_type' => PaymentLedger::TYPE_PAYMENT, 'transaction_status' => PaymentLedger::STATUS_FAILED,
        'amount' => 0.10, 'id_payment_method' => 0, 'payment_method' => 'Void replace suite section RD row', 'id_document' => $rdC['note'],
    ]);

    if (!\is_int($g1) || $g1 <= 0) {
        throw new \RuntimeException('section RD: the failed payment row naming the voided note was not recorded');
    }

    $state['refunds'][] = FixtureIds::id('alfa_order_payments', $g1);
    $turnedRD8 = $ledgerRD(static fn () => PaymentLedger::update(
        $g1,
        ['id_order' => $rdC['order'], 'payment_type' => PaymentLedger::TYPE_REFUND, 'transaction_status' => PaymentLedger::STATUS_PENDING],
    ));

    $check('[RD8] ★ a row turned into a refund while it names a voided note is judged as a new refund: refused in the create\'s voided sentence, and nothing is written',
        [$turnedRD8['result'], $turnedRD8['thrown'], $turnedRD8['told'], $rowRD($g1)],
        [false, '', [['error', $escRD($voidedOnCreateRD($rdC['number']))]], [PaymentLedger::STATUS_FAILED, $rdC['note'], 10, $rdC['order']]]);

    // ── [RD9] a compare-and-set on an already-settled refund is no confirmation ──
    // The verifier's [VF11]. completed -> refunded is settled to settled: no money
    // moves by this write, so the voided note it puts on the refund is judged as
    // an edit and refused (WRITE_FAILED), nothing is written, logged or marked.
    $h1 = $refundRD($rdC['order'], 0.20, PaymentLedger::STATUS_COMPLETED, 0);
    $markRD9 = $linesRD();
    $casRD9 = $ledgerRD(static fn () => PaymentLedger::updateIfStatus(
        $h1,
        ['id_order' => $rdC['order'], 'transaction_status' => PaymentLedger::STATUS_REFUNDED, 'id_document' => $rdC['note']],
        PaymentLedger::STATUS_COMPLETED,
    ));

    $check('[RD9] ★ a compare-and-set that moves a settled refund to another settled status and puts a voided note on it is refused as an edit (WRITE_FAILED, the create\'s voided sentence): nothing is written, logged CRITICAL or marked',
        [$casRD9['result'], $casRD9['thrown'], $casRD9['told'], $rowRD($h1), $criticalSinceRD($markRD9), $noticeRD($h1)],
        [PaymentLedger::WRITE_FAILED, '', [['error', $escRD($voidedOnCreateRD($rdC['number']))]], [PaymentLedger::STATUS_COMPLETED, 0, 20, $rdC['order']], [], []]);

    // ── [RD10] F1 (i): a refund in flight holds its note ────────────────────
    // A PENDING refund of the whole note used to reserve nothing: a second
    // refund, or a pay-in of the same note to the customer's credit account,
    // was accepted, and the note was paid twice once the first settled. The
    // note's ceiling now counts every refund of it that is neither failed nor
    // cancelled, on both rails, so the second refund and the pay-in are
    // refused before any money moves. What the note has been PAID (settled
    // refunds) keeps its meaning; a cancelled refund holds nothing.
    $rdD = $fixtureRD('rdd');
    $d1 = $refundRD($rdD['order'], 3.10, PaymentLedger::STATUS_PENDING, $rdD['note']);
    $stateRD10 = static fn (): array => [$paymentRowsW($rdD['order']), $noteRowsW($rdD['note']), $balanceW($rdD['user'])];
    $beforeRD10 = $stateRD10();
    $markRD10 = $ordersMarkRD();
    $secondRD10 = $ledgerRD(static fn () => PaymentLedger::create([
        'id_order' => $rdD['order'], 'payment_type' => PaymentLedger::TYPE_REFUND, 'transaction_status' => PaymentLedger::STATUS_PENDING,
        'amount' => 0.01, 'id_document' => $rdD['note'], 'id_payment_method' => 0, 'payment_method' => 'Void replace suite section RD refund',
    ]));
    $loggedRD10 = $loggedRD($markRD10, $ceilingSentenceRD('create()', 0.01, $rdD['note'], $moneyW($rdD['order'], 3.10), $moneyW($rdD['order'], 3.10)));

    if (\is_int($secondRD10['result']) && $secondRD10['result'] > 0) {
        $state['refunds'][] = FixtureIds::id('alfa_order_payments', $secondRD10['result']);
    }

    $payInRD10 = (static function () use ($rdD): string {
        try {
            CustomerCreditLedger::applyCreditNote(document: DocumentHelper::getById($rdD['note']), userId: $rdD['user']);

            return 'paid in';
        } catch (\Alfa\Component\Alfa\Administrator\Service\Credit\CreditNoteRefusedException $e) {
            return $e->reason();
        } catch (\Throwable $e) {
            return $e::class . ': ' . $e->getMessage();
        }
    })();
    $afterRD10 = $stateRD10();
    $heldRD10 = static function (int $documentId) use ($attempt, $minor): array {
        [$held, $error] = $attempt(static fn () => PaymentLedger::refundsHoldingDocument($documentId));

        return $error === '' ? [$minor($held), ''] : [null, $error];
    };
    $readersRD10 = [$heldRD10($rdD['note']), $settledAgainstW($rdD['note'])];
    $cancelRD10 = $ledgerRD(static fn () => PaymentLedger::update($d1, ['id_order' => $rdD['order'], 'transaction_status' => PaymentLedger::STATUS_CANCELLED]));

    $check('[RD10] ★ a refund still pending holds its note: a second refund of the note is refused at create, and a pay-in of the same note to the customer\'s credit account is refused, before any money moves, and nothing is written; what the note has been paid (its settled refunds) is still nothing; a cancelled refund holds nothing',
        [
            'second refund' => [
                $secondRD10['result'], $secondRD10['thrown'], $secondRD10['told'], $loggedRD10,
            ],
            'pay-in'        => $payInRD10,
            'nothing'       => [$beforeRD10, $afterRD10 === $beforeRD10],
            'readers'       => $readersRD10,
            'cancelled'     => [$cancelRD10['result'], $cancelRD10['told'], $heldRD10($rdD['note'])],
        ],
        [
            // Staff read the note's own sentence; the create's detail is in the orders log.
            'second refund' => [false, '', [['error', $escRD($pastNoteRD($rdD['order'], 0.01, $rdD['number'], 0.00))]], 1],
            'pay-in'        => sprintf(
                // Re-authored (copy-clean 2026-10-12, owner ruling): '...refunds recorded against it; paying in X more...'.
                'credit note %s has already been paid %s of %s through the customer\'s credit account and refunds recorded against it; paying in %s more would pay it twice.',
                $rdD['number'],
                $moneyW($rdD['order'], 3.10),
                $moneyW($rdD['order'], 3.10),
                $moneyW($rdD['order'], 3.10),
            ),
            'nothing'       => [[2, [], 0], true],
            'readers'       => [[310, ''], 0],
            'cancelled'     => [true, [], [0, '']],
        ]);

    // ── [RD11] F1 (ii) and F5: a settle weighs the note's ceiling ───────────
    // Two refunds of the whole note can still both wait: one born cancelled
    // holds nothing at create and is put back to pending, which is not judged
    // until it settles. Its operator's settle is weighed with its own amount,
    // the row left out: refused, nothing written. The provider's settle of it
    // is money that has already left: written as it is, one CRITICAL line in
    // the ledger's words, one notice in plain words from the language key.
    // And a provider's settle that stamps another order's note on a refund:
    // written, and its notice says so in plain words.
    $rdE = $fixtureRD('rde');
    $e1 = $refundRD($rdE['order'], 3.10, PaymentLedger::STATUS_PENDING, $rdE['note']);
    $e2 = $refundRD($rdE['order'], 3.10, PaymentLedger::STATUS_CANCELLED, $rdE['note']);
    $e3 = $refundRD($rdE['order'], 0.40, PaymentLedger::STATUS_PENDING, 0);
    $reviveRD11 = $ledgerRD(static fn () => PaymentLedger::update($e2, ['id_order' => $rdE['order'], 'transaction_status' => PaymentLedger::STATUS_PENDING]));
    $stateRD11 = static fn (): array => [$rowRD($e1), $rowRD($e2), $settledAgainstW($rdE['note'])];
    $beforeRD11 = $stateRD11();
    $markOperatorRD11 = $ordersMarkRD();
    $operatorRD11 = $ledgerRD(static fn () => PaymentLedger::update($e2, ['id_order' => $rdE['order'], 'transaction_status' => PaymentLedger::STATUS_REFUNDED]));
    $loggedOperatorRD11 = $loggedRD($markOperatorRD11, $ceilingSentenceRD('update()', 3.10, $rdE['note'], $moneyW($rdE['order'], 3.10), $moneyW($rdE['order'], 3.10)));
    $afterRD11 = $stateRD11();
    $markRD11 = $linesRD();
    $providerRD11 = $ledgerRD(static fn () => PaymentLedger::updateIfStatus(
        $e2,
        ['id_order' => $rdE['order'], 'transaction_status' => PaymentLedger::STATUS_REFUNDED],
        PaymentLedger::STATUS_PENDING,
    ));
    $criticalRD11 = $criticalSinceRD($markRD11);
    $markOtherRD11 = $linesRD();
    $otherRD11 = $ledgerRD(static fn () => PaymentLedger::updateIfStatus(
        $e3,
        ['id_order' => $rdE['order'], 'transaction_status' => PaymentLedger::STATUS_REFUNDED, 'id_document' => $rdB['note']],
        PaymentLedger::STATUS_PENDING,
    ));
    $criticalOtherRD11 = $criticalSinceRD($markOtherRD11);
    $ceilingE = $ceilingSentenceRD('update()', 3.10, $rdE['note'], $moneyW($rdE['order'], 3.10), $moneyW($rdE['order'], 3.10));
    $critical = static fn (int $refundId, int $orderId, string $reason): array => [
        \Joomla\CMS\Log\Log::CRITICAL,
        // Re-authored (copy-clean 2026-10-12, owner ruling): '...: <reason>; reconcile manually.'.
        sprintf('Refund #%d of order #%d was settled as the provider confirmed it, against the ledger\'s check: %s; reconcile manually.', $refundId, $orderId, rtrim($reason, '.')),
    ];
    $noticeOf = static fn (int $orderId, string $message): array => [[
        'severity'     => 'danger',
        'notify_group' => 'Payments',
        'title'        => 'Order #' . $orderId . ': a refund needs reconciling',
        'message'      => $message,
        'url'          => 'index.php?option=com_alfa&task=order.edit&id=' . $orderId,
    ]];

    $check('[RD11] ★ a settle weighs the note\'s own ceiling with the refund\'s own amount: an operator\'s settle that would pay the note past its total is refused, staff reading the note\'s own sentence and the orders log the ledger\'s detail, and writes nothing; the provider\'s settle of it is written as it is, with one CRITICAL line in the ledger\'s words and one notice in plain words; a provider\'s settle that stamps another order\'s note is written and its notice says so in plain words',
        [
            'non_vacuous' => [$reviveRD11['result'], $reviveRD11['told'], $beforeRD11],
            'operator'    => [$operatorRD11['result'], $operatorRD11['thrown'], $operatorRD11['told'], $loggedOperatorRD11],
            'nothing'     => $afterRD11 === $beforeRD11,
            'provider'    => [$providerRD11['result'], $providerRD11['thrown'], $errorsToldRD($providerRD11['told']), $rowRD($e2), $settledAgainstW($rdE['note'])],
            'critical'    => $criticalRD11,
            'notice'      => $noticeRD($e2),
            'other order' => [$otherRD11['result'], $errorsToldRD($otherRD11['told']), $rowRD($e3), $criticalOtherRD11, $noticeRD($e3)],
        ],
        [
            'non_vacuous' => [true, [], [
                [PaymentLedger::STATUS_PENDING, $rdE['note'], 310, $rdE['order']], [PaymentLedger::STATUS_PENDING, $rdE['note'], 310, $rdE['order']], 0,
            ]],
            'operator'    => [false, '', [['error', $escRD($pastNoteRD($rdE['order'], 3.10, $rdE['number'], 0.00))]], 1],
            'nothing'     => true,
            'provider'    => [PaymentLedger::WRITE_OK, '', [], [PaymentLedger::STATUS_REFUNDED, $rdE['note'], 310, $rdE['order']], 310],
            'critical'    => [$critical($e2, $rdE['order'], $ceilingE)],
            'notice'      => $noticeOf($rdE['order'], 'The provider confirmed refund #' . $e2 . ' of ' . $moneyW($rdE['order'], 3.10)
                . ', so it is recorded as settled, but credit note ' . $rdE['number'] . ' of ' . $moneyW($rdE['order'], 3.10) . ' had already given '
                . $moneyW($rdE['order'], 3.10) . ' to the customer\'s credit account and other refunds: it is now paid past its total. Reconcile this order by hand.'),
            'other order' => [
                PaymentLedger::WRITE_OK, [], [PaymentLedger::STATUS_REFUNDED, $rdB['note'], 40, $rdE['order']],
                [$critical($e3, $rdE['order'], $notOfOrderRD($rdB['note'], $rdE['order']))],
                $noticeOf($rdE['order'], 'The provider confirmed refund #' . $e3 . ' of ' . $moneyW($rdE['order'], 0.40) . ', so it is recorded as settled, but it names document #'
                    . $rdB['note'] . ', which belongs to another order. Record the refund against a credit note of this order, or against no document.'),
            ],
        ]);

    // ── [RD12] F2: a marked settle never fails for its log ──────────────────
    // A payments log that cannot be written threw out of updateIfStatus() after
    // its COMMIT: the provider's caller was told a committed settle failed, and
    // the write's own side effects and its notice were lost. Now the CRITICAL
    // line and the notice's failure line are never fatal: the settle answers
    // WRITE_OK, its activity line is written as with a writable log, and the
    // notice reaches the bell.
    $rdF = $fixtureRD('rdf');
    $f1 = $refundRD($rdF['order'], 0.50, PaymentLedger::STATUS_PENDING, $rdF['note']);
    $f2 = $refundRD($rdF['order'], 0.40, PaymentLedger::STATUS_PENDING, $rdF['note']);
    $f3 = $refundRD($rdF['order'], 0.30, PaymentLedger::STATUS_PENDING, $rdF['note']);
    [, $voidErrorRD12] = $attempt(static fn () => DocumentIssuer::void($rdF['note'], 'void replace suite: section RD fix pass, the note is voided while refunds wait'));

    if ($voidErrorRD12 !== '') {
        throw new \RuntimeException('section RD: the note of fixture rdf was not voided: ' . $voidErrorRD12);
    }

    \Joomla\CMS\Log\Log::addLogger(
        ['logger' => 'callback', 'callback' => 'voidReplaceSuitePaymentsLogFails'],
        \Joomla\CMS\Log\Log::ALL,
        ['com_alfa.payments'],
    );
    $activityF1 = $activityRD($rdF['order']);
    $GLOBALS['voidReplaceSuitePaymentsLogFails'] = true;

    try {
        $failingRD12 = $ledgerRD(static fn () => PaymentLedger::updateIfStatus(
            $f1,
            ['id_order' => $rdF['order'], 'transaction_status' => PaymentLedger::STATUS_REFUNDED],
            PaymentLedger::STATUS_PENDING,
        ));
    } finally {
        $GLOBALS['voidReplaceSuitePaymentsLogFails'] = false;
    }

    $failingAfterRD12 = [$rowRD($f1), $activityRD($rdF['order']) - $activityF1, \count($noticeRD($f1))];
    $activityF2 = $activityRD($rdF['order']);
    $markRD12 = $linesRD();
    $controlRD12 = $ledgerRD(static fn () => PaymentLedger::updateIfStatus(
        $f2,
        ['id_order' => $rdF['order'], 'transaction_status' => PaymentLedger::STATUS_REFUNDED],
        PaymentLedger::STATUS_PENDING,
    ));
    $controlAfterRD12 = [$rowRD($f2), $activityRD($rdF['order']) - $activityF2, \count($noticeRD($f2)), \count($criticalSinceRD($markRD12))];

    $check('[RD12] ★ a provider\'s settle the ledger marks is never reported as a failure when the payments log cannot be written: WRITE_OK, nothing thrown, the row settled, its activity line written as with a writable log, and its notice in the bell',
        [
            'answer'       => [$failingRD12['result'], $failingRD12['thrown']],
            'committed'    => $failingAfterRD12[0],
            'side effects' => [$failingAfterRD12[1], $controlAfterRD12[1]],
            'notice'       => $failingAfterRD12[2],
            'control'      => [$controlRD12['result'], $controlRD12['thrown'], $controlAfterRD12[2], $controlAfterRD12[3]],
        ],
        [
            'answer'       => [PaymentLedger::WRITE_OK, ''],
            'committed'    => [PaymentLedger::STATUS_REFUNDED, $rdF['note'], 50, $rdF['order']],
            'side effects' => [$controlAfterRD12[1], $controlAfterRD12[1]],
            'notice'       => 1,
            'control'      => [PaymentLedger::WRITE_OK, '', 1, 1],
        ]);
    $check('[RD12] non-vacuous: the settle with a writable log writes an activity line', $controlAfterRD12[1] > 0, true);

    // ── [RD13] F3: a REST settle of a refund is staff's act ─────────────────
    // POST /orders/:id/payments/:paymentId/settle wrote through the ledger's
    // compare-and-set, the door of a payment plugin's confirmation, so a
    // pending refund naming a voided note was written, logged CRITICAL and
    // marked "the provider confirmed it". The verb is staff's (or an
    // integration's): a refund is now judged as the order screen's settle is,
    // refused with the ledger's own sentence in plain text and the verb's 422,
    // nothing written, nothing logged CRITICAL, no notice. Control: a refund
    // whose note stands is settled through the verb. The real controller runs,
    // its answer pinned to nothing.
    /** The REST controller the route reaches; its name pinned so the model is the order's. */
    final class VoidReplaceSuiteOrderopsController extends \Alfa\Component\Alfa\Api\Controller\OrderopsController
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
    }

    $restRD = static function (int $orderId, int $paymentId, array $body) use ($app, $super): array {
        $input = new \Joomla\Input\Input([]);
        $input->post->set('id', $orderId);
        $input->post->set('paymentId', $paymentId);
        $input->set('data', $body);
        $app->loadIdentity($super);
        $app->getMessageQueue(true);

        try {
            (new \VoidReplaceSuiteOrderopsController([], $app->bootComponent('com_alfa')->getMVCFactory(), $app, $input))->execute('settlePayment');

            return [0, '', ''];
        } catch (\Throwable $e) {
            return [(int) $e->getCode(), $e::class, $e->getMessage()];
        } finally {
            $app->getMessageQueue(true);
        }
    };
    $restControl = $refundRD($rdC['order'], 0.10, PaymentLedger::STATUS_PENDING, $inPlaceC);
    $markRD13 = $linesRD();
    $restVoidedRD13 = $restRD($rdF['order'], $f3, ['to_status' => PaymentLedger::STATUS_COMPLETED]);
    $restVoidedAfter = [$rowRD($f3), $criticalSinceRD($markRD13), $noticeRD($f3)];
    $markControlRD13 = $linesRD();
    $restControlRD13 = $restRD($rdC['order'], $restControl, ['to_status' => PaymentLedger::STATUS_COMPLETED]);

    $check('[RD13] ★ a REST settle of a refund is staff\'s act: one that names a voided note answers 422 with the ledger\'s sentence in plain text, writes nothing, logs no CRITICAL line and leaves no notice; one whose note stands is settled',
        [
            'refused' => $restVoidedRD13,
            'nothing' => $restVoidedAfter,
            'control' => [$restControlRD13, $rowRD($restControl), $criticalSinceRD($markControlRD13), $noticeRD($restControl)],
        ],
        [
            'refused' => [422, \Joomla\CMS\MVC\Controller\Exception\Save::class, $voidedOnSettleRD($rdF['number'])],
            'nothing' => [[PaymentLedger::STATUS_PENDING, $rdF['note'], 30, $rdF['order']], [], []],
            'control' => [[0, '', ''], [PaymentLedger::STATUS_COMPLETED, $inPlaceC, 10, $rdC['order']], [], []],
        ]);

    // ── [RD14] F4: a settle racing a void of its note, on two connections ───
    // The document a refund names is read FOR UPDATE: a void committed after
    // the writer's transaction took its first snapshot is seen. Here a
    // caller's transaction reads the note (issued), a second process voids it
    // under the void's own lock order (ORDER, then DOCUMENT) and commits, and
    // the caller's transaction, still reading its snapshot, then settles a
    // pending refund of the note: the settle is refused as voided. A plain
    // read would have judged the snapshot and settled it.
    $rdG = $fixtureRD('rdg');
    $gPending = $refundRD($rdG['order'], 0.50, PaymentLedger::STATUS_PENDING, $rdG['note']);
    $voidCode = <<<'CHILD'
$in = json_decode(stream_get_contents(STDIN), true);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $m = new mysqli($in['host'], $in['user'], $in['password'], $in['db']);
    $m->set_charset('utf8mb4');
    $m->begin_transaction();
    $m->query('SELECT id FROM `' . $in['p'] . 'alfa_orders` WHERE id = ' . (int) $in['order'] . ' FOR UPDATE');
    $m->query('SELECT id FROM `' . $in['p'] . 'alfa_documents` WHERE id = ' . (int) $in['document'] . ' FOR UPDATE');
    $m->query('UPDATE `' . $in['p'] . 'alfa_documents` SET status = 2 WHERE id = ' . (int) $in['document'] . ' AND status = 1');
    $rows = $m->affected_rows;
    $m->commit();
    echo 'VOIDED ', $rows, "\n";
} catch (Throwable $e) {
    echo 'CHILD ERROR ', $e->getMessage(), "\n";
}
CHILD;
    $snapshotRD14 = static fn (): int => (int) $db->setQuery("SELECT status FROM `{$p}alfa_documents` WHERE id = {$rdG['note']}")->loadResult();
    $childLineRD14 = '';
    $db->transactionStart();

    try {
        $seenBeforeRD14 = $snapshotRD14();
        $child = proc_open([PHP_BINARY, '-r', $voidCode], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (\is_resource($child)) {
            fwrite($pipes[0], (string) json_encode([
                'host' => (string) $app->get('host'), 'user' => (string) $app->get('user'), 'password' => (string) $app->get('password'),
                'db' => (string) $app->get('db'), 'p' => $p, 'order' => $rdG['order'], 'document' => $rdG['note'],
            ]));
            fclose($pipes[0]);
            stream_set_timeout($pipes[1], 20);
            $childLineRD14 = trim((string) fgets($pipes[1]) . ' ' . (string) stream_get_contents($pipes[2]));
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($child);
        }

        $seenAfterRD14 = $snapshotRD14();
        $committedRD14 = (int) $oracle->setQuery("SELECT status FROM `{$p}alfa_documents` WHERE id = {$rdG['note']}")->loadResult();
        $settleRD14 = $ledgerRD(static fn () => PaymentLedger::update($gPending, ['id_order' => $rdG['order'], 'transaction_status' => PaymentLedger::STATUS_REFUNDED]));
    } finally {
        $db->transactionRollback();
    }

    $check('[RD14] ★ a settle in a transaction whose snapshot predates the void of its note, committed meanwhile by another connection, is refused as voided: the ledger reads the document past the snapshot; nothing is written',
        [
            'non_vacuous' => [$seenBeforeRD14, $childLineRD14, $seenAfterRD14, $committedRD14],
            'settle'      => [$settleRD14['result'], $settleRD14['thrown'], $settleRD14['told']],
            'nothing'     => $rowRD($gPending),
        ],
        [
            'non_vacuous' => [DocumentHelper::STATUS_ISSUED, 'VOIDED 1', DocumentHelper::STATUS_ISSUED, DocumentHelper::STATUS_VOIDED],
            'settle'      => [false, '', [['error', $escRD($voidedOnSettleRD($rdG['number']))]]],
            'nothing'     => [PaymentLedger::STATUS_PENDING, $rdG['note'], 50, $rdG['order']],
        ]);

    // ── [RD15] no document of the fix pass's fixtures took a shop number ────
    $ordersRDFix = array_map('intval', \array_slice($state['orders'], $sectionRDFixFrom));

    $check('[RD15] every document the fix pass\'s fixtures numbered (four invoices, four notes) sits in a series this run made',
        [
            'orders'      => \count($ordersRDFix),
            'numbered'    => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order IN (" . (implode(',', $ordersRDFix) ?: '0') . ')')->loadResult(),
            'shop_series' => $shopSeriesIds === [] ? 0 : (int) $oracle->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order IN (" . (implode(',', $ordersRDFix) ?: '0') . ') AND id_series IN (' . implode(',', $shopSeriesIds) . ')'
            )->loadResult(),
        ],
        ['orders' => 4, 'numbered' => 8, 'shop_series' => 0]);

    // ══ CENSUS ══════════════════════════════════════════════════════════════
    $orderIds = $state['orders'];
    // 2026-10-02 (HYGIENE-2 H9): every document of this run, captured or not,
    // read before the sweep removes them; [TS] below counts what they left.
    $documentIds = array_map('intval', $state['documents']);

    foreach ($orderIds as $orderId) {
        foreach ($oracle->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_order = " . (int) $orderId)->loadColumn() ?: [] as $documentId) {
            $documentIds[] = (int) $documentId;
        }
    }

    $sweep();
    Access::clearStatics();

    // The run's own product goes once its orders and documents are gone.
    $check('[T3] the run\'s own product is gone, and the inventory is exactly as found', [OwnProduct::cleanup($db), OwnProduct::asFound()], [[], []]);

    $check('[T1] every row this run wrote is gone and the com_alfa rules are back byte for byte',
        [
            'documents' => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order IN (" . implode(',', $orderIds) . ')')->loadResult(),
            'orders'    => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE id IN (" . implode(',', $orderIds) . ')')->loadResult(),
            'types'     => (int) $oracle->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_document_types` WHERE alias IN (" . $oracle->quote($creditAlias) . ', ' . $oracle->quote($taxAlias) . ', ' . $oracle->quote($salesAlias)
                . ', ' . $oracle->quote($invoiceAlias) . ', ' . $oracle->quote($restoreAlias) . ')'
            )->loadResult(),
            'series'    => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_document_series` WHERE title = " . $oracle->quote('void replace fixture ' . $run))->loadResult(),
            'users'     => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}users` WHERE email LIKE '%.{$run}@example.test'")->loadResult(),
            'groups'    => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}usergroups` WHERE title LIKE '%{$run}'")->loadResult(),
            // 2026-09-26 (unit B5 fix pass): every customer this run made,
            // [CA-r1] (o)'s included, not only the two named here.
            'accounts'  => (int) $oracle->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_customer_credit_accounts` WHERE id_user IN ("
                . implode(',', array_unique(array_merge([(int) $customer->id, (int) $walletCustomer->id], array_map('intval', $state['users'])))) . ')'
            )->loadResult(),
            'wallet'    => (int) $oracle->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions` WHERE id_user IN ("
                . implode(',', array_unique(array_merge([(int) $customer->id, (int) $walletCustomer->id], array_map('intval', $state['users'])))) . ')'
            )->loadResult(),
            'payments'  => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order IN (" . implode(',', $orderIds) . ')')->loadResult(),
            'userinfo'  => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_user_info` WHERE email LIKE '%.{$run}@example.test'")->loadResult(),
            'cart_rules' => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_cart_rule` WHERE id_order IN (" . implode(',', $orderIds) . ')')->loadResult(),
            'outbox'    => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id IN (" . implode(',', $orderIds) . ')')->loadResult(),
            'session'   => $state['session'] === '' ? -1 : (int) $oracle->setQuery(
                "SELECT COUNT(*) FROM `{$p}session` WHERE session_id = " . $oracle->quote($state['session'])
            )->loadResult(),
            'rules'     => (string) $oracle->setQuery("SELECT rules FROM `{$p}assets` WHERE id = " . (int) $state['asset'])->loadResult(),
            // 2026-10-02 (unit O2W additions): the one-time keys [W11]-[W13] spent.
            'once'      => $state['once'] === [] ? 0 : (int) $oracle->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_action_once` WHERE key_hash IN (" . implode(',', array_map(static fn ($once): string => $oracle->quote(hash('sha256', (string) $once)), array_unique($state['once']))) . ')'
            )->loadResult(),
            // 2026-10-05 (unit REFUND-DOC-UPDATE): the notices keyed by the
            // payment rows section RD recorded; -1 when it recorded none.
            'notices'   => $state['refunds'] === [] ? -1 : (int) $oracle->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key IN ("
                . implode(',', array_map(static fn ($id): string => $oracle->quote('payments.refund.unreconciled.' . (int) $id), array_unique($state['refunds']))) . ')'
            )->loadResult(),
        ],
        [
            'documents' => 0, 'orders' => 0, 'types' => 0, 'series' => 0, 'users' => 0, 'groups' => 0, 'accounts' => 0,
            'wallet'    => 0, 'payments' => 0, 'userinfo' => 0, 'cart_rules' => 0, 'outbox' => 0, 'session' => 0,
            'rules'     => (string) $state['rulesBefore'],
            'once'      => 0,
            'notices'   => 0,
        ]);

    // 2026-10-02 (HYGIENE-2 H9): EVERY TABLE THE SWEEP NAMES, KEYED AS THE SWEEP
    // KEYS IT. The arms above count what their own sections wrote; this one
    // follows the sweep statement by statement, so a table it names cannot go
    // uncounted. A list that holds nothing asks nothing: it never reads as 0.
    $unswept = [];

    foreach ([
        ['alfa_inventory_operations', "source_type = 'document' AND source_id", $documentIds],
        ['alfa_inventory_effect_outbox', "source_type = 'document' AND source_id", $documentIds],
        ['alfa_customer_credit_transactions', "source_type = 'credit_note' AND source_id", $documentIds],
        ['alfa_document_taxes', 'id_document', $documentIds],
        ['alfa_document_items', 'id_document', $documentIds],
        ['alfa_documents', 'id', $documentIds],
        ['alfa_order_activity_log', 'id_order', $orderIds],
        ['alfa_order_items', 'id_order', $orderIds],
        ['alfa_order_downloads', 'id_order', $orderIds],
        ['alfa_order_item_fields', 'id_order', $orderIds],
        ['alfa_order_payments', 'id_order', $orderIds],
        ['alfa_order_shipments', 'id_order', $orderIds],
        ['alfa_order_cart_rule', 'id_order', $orderIds],
        ['alfa_inventory_effect_outbox', 'order_id', $orderIds],
        ['alfa_orders', 'id', $orderIds],
        ['alfa_customer_credit_transactions', 'id_user', $state['users']],
        ['alfa_customer_credit_accounts', 'id_user', $state['users']],
        ['user_usergroup_map', 'user_id', $state['users']],
        ['users', 'id', $state['users']],
        ['alfa_users', 'id', $state['profiles']],
        ['alfa_user_info', 'id', $state['userinfo']],
        ['alfa_document_series', 'id', $state['series']],
        ['usergroups', 'id', $state['groups']],
    ] as [$table, $column, $ids]) {
        $ids = array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0);
        $rows = $ids === [] ? 0 : (int) $oracle->setQuery(
            "SELECT COUNT(*) FROM `{$p}{$table}` WHERE {$column} IN (" . implode(',', $ids) . ')'
        )->loadResult();

        if ($rows > 0) {
            $unswept["{$table} by {$column}"] = $rows;
        }
    }

    // 2026-10-05 (unit REFUND-DOC-UPDATE): the sweep removes a notice by the
    // key of a payment row section RD recorded.
    $noticeKeys = array_map(
        static fn (int $id): string => $oracle->quote('payments.refund.unreconciled.' . $id),
        array_filter(array_map('intval', $state['refunds']), static fn (int $id): bool => $id > 0),
    );
    $noticesLeft = $noticeKeys === [] ? 0 : (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key IN (" . implode(',', $noticeKeys) . ')'
    )->loadResult();

    if ($noticesLeft > 0) {
        $unswept['alfa_notifications by dedup_key'] = $noticesLeft;
    }

    $check('[TS] no table the sweep names holds a row keyed by an id this run recorded', [$unswept, $orderIds !== [] && $documentIds !== [] && $state['users'] !== [] && $state['profiles'] !== [] && $state['series'] !== [] && $state['groups'] !== []], [[], true]);
    $check('[TS] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $oracle, orderIds: $orderIds), []);
    $check('[TS] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
} catch (\Throwable $unexpected) {
    $fail++;
    echo '  FAIL the suite itself raised ', $unexpected::class, ': ', $unexpected->getMessage(),
        "\n       at ", $unexpected->getFile(), ':', $unexpected->getLine(), "\n";
} finally {
    $sweep();
}

$check('[SH2] no shop row was changed: what this run needed otherwise lived in this process only', ProcessSeam::untouched(), []);

echo "\nvoid replace: {$pass} passed, {$fail} failed", $skip > 0 ? ", {$skip} skipped" : '', "\n";

exit($fail === 0 ? 0 : 1);
