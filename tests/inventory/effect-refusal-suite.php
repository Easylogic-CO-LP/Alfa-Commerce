<?php

/**
 * A STOCK EFFECT THE INVENTORY SERVICE REFUSES IS SAID TO BE REFUSED, AND ONLY
 * THAT ONE.
 *
 * When an order line's stock identity is gone (its combination was retired and
 * deleted) and no resolution is recorded, the inventory service refuses the
 * whole fulfilment or reversal, and a retry meets the same refusal. An identity
 * kept only for order history (the product itself once it has combinations) is
 * fulfilled, cancelled and restored, never reserved; a recorded resolution
 * queues the refused effects again. Whether a line is a stock claim at all is
 * decided by how it was placed, recorded with the line at placement, never by
 * its identity's tracking today. Proves, on disposable fixtures only:
 *
 *   E1  the outbox classifies such a failure as terminal ('refused') and every
 *       other failure, a unit whose tracking changed under lock, a unit
 *       awaiting the audited repair (held or not), a refusal whose lines
 *       are all no longer current units and a fulfilment refused for stock
 *       other claims reserve included, as retryable ('failed'); the
 *       operator reads the refusal as one translated sentence per line;
 *   E2  a refused obligation is never claimed by a drain, and re-stating it
 *       re-opens it;
 *   E3  a restoring document (a credit note) over such a line is refused in the
 *       pre-issue dry run, before a document number could be consumed;
 *   E4  the order's failed-stock notice (with the operator's reason, linking to
 *       the Inventory audit page for Super Users) and activity record say that
 *       a retry cannot apply a refused effect, the transition takes that branch
 *       and keeps the refusal for its caller, and the admin status change says
 *       so instead of promising an automatic retry;
 *   E5  refusedCount() counts refused obligations, and the Tools action
 *       reports them separately and runs on past a chunk it refused (the
 *       action itself is never run: it would drain real obligations);
 *   E6  end to end: cancelling an order whose line names a deleted combination
 *       settles its obligation 'refused', raises the order's refused notice,
 *       moves nothing, is not claimed again, and is re-opened when the order's
 *       claim is re-stated;
 *   E6b a refused document effect raises the document's refused notice;
 *   E6c issuing a document whose own drain refused its effect, or met stock
 *       other claims reserve, keeps the notice that drain raised: the
 *       retry-worded deferral, which would replace either, is raised only for
 *       another retryable failure or an unreachable outbox;
 *   E7  a line sold on the product itself before it had combinations, a stock
 *       claim when it was placed: moving its order to a deducting status
 *       deducts on the product's own records, applied, not refused, and no
 *       figure moves;
 *   E7b the same shape whose line has no placement record and no stock history
 *       of its own was no stock claim: its fulfilment is applied and deducts
 *       nothing;
 *   E8  the same shape moved to a reserving status: nothing is reserved on the
 *       product itself, nothing is refused, and the order's line on a current
 *       combination is reserved;
 *   E9  cancelling such an order brings its deduction back onto the product's
 *       own records;
 *   E10 a refused effect of a line whose combination is gone is queued again
 *       by recording a resolution that binds the line to another combination,
 *       and the next drain applies it there and retires the order's notice;
 *   E11 re-saving the order of that bound line moves nothing (its stock on the
 *       bound combination is its own, not stale);
 *   E12 the operator reads a gone combination, a gone product and an identity
 *       that can no longer be sold each in its own sentence, while the
 *       obligation keeps the service's own message as its last error;
 *   E13 the service's own refusal of a reserve on an archived combination
 *       (not_current) is retryable, and refused once a line whose combination
 *       is gone is in the same command; an order's stock claim that met it
 *       settles 'failed', and the next drain applies it with nothing held on
 *       the archived combination;
 *   E14 placing an order records, for every line and whatever the landing
 *       status claims, whether its stock identity tracked stock (1 and 0),
 *       before anything is reserved: the tracked line is reserved at placement;
 *   E15 in a reserving status, a line placed when its unit tracked nothing is
 *       not reserved after the unit starts tracking stock (no reservation, no
 *       reserve operation), while a line placed tracked is;
 *   E16 an order line's placement record goes with the line, removed by the
 *       database whoever deletes it: deleting an order line removes its record,
 *       deleting an order removes the records of all its lines, other lines and
 *       orders keep theirs, a record for a line that does not exist is refused,
 *       and neither the order model nor the order bridge removes one itself;
 *   E17 the order-line editor judges a new stock claim after the line's own
 *       checks and before anything is written, judges it again as the last
 *       statement before its commit (there on the identity as last committed,
 *       under shared locks), and records the placement of a new or
 *       moved line before the order's stock claims are reconciled: a new line on
 *       a tracked combination is placed tracked and held, a raised one keeps its
 *       record, a line moved to another current combination is placed there and
 *       its hold moves with it, and a new line whose combination is removed inside
 *       the save's own transaction is refused and the whole save rolls back;
 *   E18 a new line, a larger quantity or a line moved onto another identity is
 *       refused and writes nothing when that identity is kept only for order
 *       history (the product itself beside a current combination, an archived
 *       product, a combination of one), naming it, or no longer exists; a line
 *       an operator resolution binds elsewhere is named by the identity it acts
 *       on; a lower quantity and a price change at the same quantity are saved;
 *       the line's own checks (quantity format, a combination the editor does
 *       not offer, a choice left out) come first; the REST caller reads the
 *       refusal raw and the admin queue carries it escaped once; a larger
 *       quantity of a line whose combination no longer tracks stock the way the
 *       line was placed (untracked then, tracked now, or the reverse) is refused
 *       naming it and writes nothing, while the extra quantity saved as a new
 *       line is placed under the current tracking and held;
 *   E19 a fulfilment never takes stock another order's reservation holds, and
 *       every path that reaches one says so in the operator's words:
 *       (a) a status change into a deducting status is saved, its stock effect
 *       stays owed ('failed', claimable again) with the service's text as its
 *       last error, the transition keeps the refusal for its caller, and the
 *       order's notice carries it and links to the Background screen; a later drain announces
 *       it again; (b) once the other order lets go, the next drain applies the
 *       movement and retires the notice; (c) the admin status change shows the
 *       refusal once, escaped once; (d) a document that deducts is refused in
 *       the pre-issue dry run with the service's own typed refusal and writes
 *       nothing, any other problem keeps the dry run's own error, the refusal
 *       beside another problem is one clause of the list, and an issued
 *       document whose effect meets the refusal stays owed with the document's
 *       notice; (e) in a deducting status the order-line editor refuses a
 *       larger quantity and a new line, and writes nothing; removing a line
 *       reconciles the lines that stay, so on an order that still owes a line
 *       needing reserved stock the removal of another line is refused the same
 *       way and writes nothing; (f) an order whose lines are all reserved is
 *       fulfilled as before; (g) the code of each path, the document issuer's
 *       deferral included, handles the refusal as stated, proved against one
 *       alteration each;
 *   E20 a status commit deducts the order's own share of each line and no more:
 *       what another source (a delivery note) already has out for the line is
 *       not taken again, whichever of the two moved first, so a line's net
 *       deduction never exceeds its ordered quantity: (a) a cancelled order
 *       with a delivery note for its whole line, forced into a deducting
 *       status; (b) the same from a status that holds reservations, and with a
 *       note for part of the line; (c) a status commit refused for stock other
 *       claims reserve, a delivery note for the line that is free meanwhile,
 *       and the owed claim applied once that stock is free; (d) the status
 *       first and the note after it; (e) a credit note that put a unit back
 *       never raises the order's share above its line; (f) measured: a note
 *       whose stock effect has not run yet when the status commits;
 *   E21 an order line placed as a stock claim never waits for its stock without
 *       a reservation: an order with such a line on a unit that does not track
 *       stock now is refused every status that holds reservations, before the
 *       status is saved (status unchanged, nothing queued, nothing reserved,
 *       one timeline entry), in a sentence that names the line, its unit and
 *       the quantity a reservation would cover, which the screen's check before
 *       the save returns as well; a status that deducts stays allowed and
 *       deducts the line as it was placed; the shipped order is refused the way
 *       back; once stock tracking is switched back on the move is accepted and
 *       the line is reserved; a line a delivery note shipped in full is not
 *       counted and one shipped in part counts for the rest; an order whose
 *       status reached such a status some other way has its stock claim judged
 *       again where the hold is taken, and stays owed with that sentence;
 *   E22 restoring an order from the trash is no status change, so an order
 *       trashed in a status that holds reservations is asked the same before
 *       it comes back: refused, it stays in the trash and is named in a
 *       warning carrying the sentence escaped once, while an order trashed in
 *       a deducting status is restored;
 *   E23 source: the status commit reads what other sources have out, and what
 *       the order itself has out per unit of a line they have something out on,
 *       under the order's row lock as the latest committed state, counts as no
 *       longer out only what the order put back of their stock on a unit other
 *       than the one the line sells now, and clamps it; the status change
 *       asks the order bridge before the status is saved, under the
 *       stock-record locks only where the move changes the claim into one
 *       that holds a reservation (a line's quantity to cover counts what the
 *       order put back of other sources' stock on its unit again); the stock
 *       claim is judged again in one
 *       transaction with the reconciliation; the orders model asks before it
 *       restores; and every caller's own rollback goes through a guard that
 *       never replaces the failure and ends the transaction when its savepoint
 *       is gone; each statement fails on an altered copy of the code;
 *   E24 among the outstanding obligations a drain takes those never tried
 *       first, and among the failed ones the least recently tried first, so
 *       one that keeps failing cannot starve the others;
 *   E25 once the drain has applied a delivery note's stock effect, the order's
 *       own deduction on the lines the note names gives back what the note now
 *       covers, so a line whose variant changed while the effect was owed is
 *       out once, under the note, on the variant it froze: (a) whichever of
 *       the two came first, and from a cancelled order given a deducting
 *       status; (b) the note's own rows and its variant's shelf are what they
 *       were; (c) a second drain, the order's status commit, the order editor
 *       and the convergence itself move nothing more; (d) only the line the
 *       note names, and nothing for an order whose status holds no stock or a
 *       reservation (its hold on the variant the line sells stays while that
 *       status holds it; E27 releases it at the move into a deducting status);
 *       (e) a void takes no deduction back, so the line keeps its
 *       quantity out after it, and a note voided while its effect is owed
 *       moves nothing; (f) a note for part of the line leaves the rest with
 *       the order on the line's variant; a line that stays on its variant ends
 *       as before; the order's claim refused for reserved stock stays owed and
 *       is applied in its own turn;
 *   E26 source: the drain converges the order's claim right after a document's
 *       effect, whenever the obligation names an order, whatever the effect did
 *       this time (a document voided before a retry still converges); the
 *       convergence locks the order's row first, reads what every source has
 *       out as the latest committed state, takes the status commit's share,
 *       what the order put back counted once, acts only on the named
 *       lines in a deducting status, only gives back, in one restore, and rolls
 *       back whole through its guard; each statement fails on an altered copy
 *       of the code;
 *   E27 once an order's stock claim has applied in a deducting status, no line
 *       of it keeps a reservation beyond what it still owes: (a) a line a
 *       delivery note shipped in a reserving status and then moved to another
 *       variant holds that variant reserved, and the move into a deducting
 *       status releases it, so a later order ships that variant's stock; (b)
 *       the same after E25d's path; (c) a deducting order holding stock its
 *       line has already out lets go of it at the order editor's save and at
 *       its status commit; (d) a status commit refused by the order of claims
 *       keeps its reservations as the claim it still owes;
 *   E28 source: the status commit releases what a line holds beyond its share
 *       only after the commit applied, and the order editor, which converges
 *       every line on the status commit's share and sizes a reservation by what
 *       other sources still have out on the line's variant, only in a deducting
 *       status after every line converged; the release reads what
 *       the line has out and holds as the latest committed state, measures
 *       what the line still owes on the variant it sells now, keeps no more
 *       of it than the line holds there, lets every hold on another variant
 *       go whole first and a line that keeps nothing go whole; each statement
 *       fails on an altered copy of the code;
 *   E29 units an order put back are not out any more: a line a delivery note
 *       shipped on A in a reserving status, whose order's cancellation gave the
 *       note's units back under the order, reinstated and moved to C by the
 *       order editor, owes its whole quantity again on C, so the move into a
 *       deducting status (a) deducts a line of 2 on C, 2 of 2 out, and (b) a
 *       line of 4, 4 of 4 out, each from its hold there, a later order then
 *       ships what C has left, and the audit lists neither line as short of its
 *       deduction or as holding beyond what it owes; (c) when C holds 1 for the
 *       line of 2, the status commit is refused for C's physical stock with
 *       the stock refusal: nothing moves, the line keeps its 2 reserved as the
 *       claim it still owes, and its stock movement stays owed, as every
 *       refused stock movement of a status change does; (d) the same line left
 *       holding on C in a deducting status is listed by the audit as short of
 *       its deduction, not as holding beyond what it owes, and the order
 *       editor's save deducts it on C from its hold;
 *   E30 only what the order itself put back stops counting as out, and only
 *       once: (a) a reinstated line of 4 left on A is deducted 4 on A, not 6
 *       (the order's own net there, which the status commit measures, already
 *       counts what it put back); (b) a physical return is no give-back: a line
 *       a note shipped on A, 1 of it returned, moved to C, is deducted the 1 it
 *       still owes there; (c) the order's own deduction on another variant is no
 *       give-back: the order editor moving a deducting line with a note's 2 and
 *       its order's 2 out on A to C brings the order's 2 back from A and deducts
 *       them on C; (d) a second note frozen on A landing after the order
 *       deducted the reinstated line in full on C makes the convergence give the
 *       order's 2 on C back; (e) the order editor lowering that line converges
 *       on the same share; the reservation counts what the order put back too:
 *       (a)'s line holds its 4 on A in the reserving status, (f) a reinstated
 *       line of 2 left on A whose note shipped all of it holds its 2 there again,
 *       (h) that line's move into a deducting status deducts its 2 on A, out
 *       once (2026-10-08, the kernel's zero target), and (g) such a line on a
 *       variant switched to untracked keeps its order
 *       out of a status that holds reservations, naming the 2 to cover.
 *   E31 (2026-10-08) a credit note's stock effect brings its units back once: the
 *       drain applies it, the order's convergence after it fails once and the
 *       obligation stays owed; the next drain applies the same effect again and
 *       brings nothing more back (one restore of 1 under the note), and settles.
 *
 * Isolation: arms that need no committed state run inside the fixture helper's
 * transaction (the inventory service nests in it as savepoints) and roll back.
 * E14, E17, E18 and E19 place orders through the order service, E17, E18 and
 * E19 save their lines through the order model, E16 and E19 delete through it,
 * all inside that transaction, so none of it survives the arm. E19 also moves
 * fixture orders into a status that requires no payment, grants no download
 * and issues no document: through the order's own transition, made silent, and
 * through the admin status change, there into a status that also notifies
 * nobody. It stages one issued document row for a fixture order. These roll
 * back with the arm too; the staged document row is also recorded by id and
 * removed with its line before the teardown, and again at shutdown, should it
 * ever outlive its arm.
 * E20 states a document's stock effect to the inventory service the way the
 * document bridge states it, under a document id no row carries: no document is
 * issued. E21 takes fixture orders out of the trash and moves them through the
 * order's own transition, made silent, between statuses that require no payment,
 * grant no download and issue no document; E22 restores fixture orders from the
 * trash through the order model. A fixture order leaves the trash only while the
 * arm's transaction is open, and returns to it with the rollback. E25 stages
 * issued delivery-note rows for fixture orders, drains their stock effects
 * through the outbox and voids two of them through the document issuer, all
 * inside the arm's transaction; the staged rows are recorded by id and removed
 * before the teardown should they outlive it, as E19's are. E27, E29 and E30
 * stage and drain delivery-note rows the same way, without a void; E29 and E30
 * take their fixture orders out of the trash while the arm's transaction is
 * open, and E30 states a return to the inventory service under a source id no
 * row carries. E31 stages one issued credit-note row and drains it twice the
 * same way, the first drain's convergence failed by a query monitor.
 * E4 and E5 commit a trashed fixture order (and E5 a never-claimable refused
 * obligation); the helper's teardown removes them with their activity records
 * and notices, and the closing residue check reads what is left after every
 * transaction closed.
 *
 * Run from the site root as the site user.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'alfa.demosites.gr';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer;
use Alfa\Component\Alfa\Administrator\Service\Document\StockBridge;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CommitmentRequest;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryEffectOutbox;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryIntegrityException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryIntegrityReader;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryLineUnresolvedException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryReservedFloorException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryUnitException;
use Alfa\Component\Alfa\Administrator\Service\Order\InventoryBridge;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\StockPolicy;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStock;
use Alfa\Component\Alfa\Administrator\Service\Order\Transition;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\CustomPriceCommand;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseDriver;
use Joomla\Session\SessionInterface;

// A suite that places an order or changes its status makes the product hand a
// message to the site's mailer. Mail is off for this process.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
MailOff::engage();

// The session this run starts leaves a row in the session table, which no
// census counts. It is removed when the run ends.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
CliSessionRow::watch();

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

\defined('JPATH_COMPONENT') or \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') or \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') or \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();

$pass = 0;
$fail = 0;
$skip = 0;

/**
 * @param string $label What is asserted.
 * @param mixed  $got   What happened.
 * @param mixed  $want  What had to happen.
 */
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION) . "\n";
};

/**
 * A precondition this database cannot meet, counted and printed; never a pass.
 *
 * @param string $reason Why.
 */
$skipped = static function (string $reason) use (&$skip): void {
    $skip++;
    echo "  SKIP {$reason}\n";
};

echo "A stock effect the inventory service refuses is said to be refused\n", str_repeat('=', 74), "\n";

// ── actor ────────────────────────────────────────────────────────────────────
// An unblocked Super User, recorded as the operator of the kernel commands the
// fixtures need; the system (0) when the site has none.
$superGroups = array_values(array_filter(
    array_map('intval', $db->setQuery("SELECT id FROM `{$p}usergroups`")->loadColumn() ?: []),
    static fn (int $groupId): bool => (bool) Access::checkGroup($groupId, 'core.admin'),
));
$superId = $superGroups === [] ? 0 : (int) $db->setQuery(
    "SELECT m.user_id FROM `{$p}user_usergroup_map` m JOIN `{$p}users` u ON u.id = m.user_id"
    . ' WHERE u.block = 0 AND m.group_id IN (' . implode(',', $superGroups) . ') ORDER BY m.user_id',
    0,
    1,
)->loadResult();
$app->loadIdentity(new User($superId));

// ── fixtures, teardown registered by the helper before any write ────────────
// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);
$token = bin2hex(random_bytes(4));
$fx = new InventoryFixtures(db: $db, token: $token);

// The arms that need a published status that holds reservations take one of the run's own: it asks no payment, grants
// no download, issues nothing, notifies nobody and comes first in the statuses' order, so no arm depends on the shop's
// statuses. It is written in this process's own copies of the status tables (tests/harness/ProcessSeam.php), which the
// server drops with the connection; the shop's tables are never written, and [T-shop] proves it.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
$statusNameTables = [];

foreach ($db->setQuery('SHOW TABLES LIKE ' . $db->quote(str_replace('_', '\\_', $p . 'alfa_orders_statuses_') . '%'))->loadColumn() ?: [] as $table) {
    $name = substr((string) $table, \strlen($p));

    if (preg_match('/^alfa_orders_statuses_[a-z]{2,3}_[a-z]{2,3}$/', $name)) {
        $statusNameTables[] = $name;
    }
}

ProcessSeam::engage($db, 'alfa_orders_statuses', ...$statusNameTables);
$ownReserving = ProcessSeam::insert('alfa_orders_statuses', [
    'color' => '#000', 'bg_color' => '#eee', 'stock_operation' => 1, 'is_initial' => 0, 'is_cancelled' => 0,
    'is_completed' => 0, 'is_customer_cancel' => 0, 'customer_can_cancel' => 0, 'notify_customer' => 0,
    'email_layout_customer' => '', 'email_layout_admin' => '', 'issues_doc_rules' => null, 'issues_delivery_note' => 0,
    'attach_document_pdf' => 0, 'requires_paid' => 0, 'allow_unpaid_exception' => 0, 'grants_downloads' => 0,
    'documents_require_paid' => 0, 'state' => 1, 'created_by' => 0, 'modified' => gmdate('Y-m-d H:i:s'), 'modified_by' => 0,
    'ordering' => (int) $db->setQuery("SELECT COALESCE(MIN(ordering), 0) FROM `{$p}alfa_orders_statuses`")->loadResult() - 1,
]);

foreach ($statusNameTables as $table) {
    ProcessSeam::link($table, ['id_orderstatus' => $ownReserving, 'name' => 'Reserved ' . $token, 'name_customer' => 'Reserved ' . $token]);
}

(new \ReflectionProperty(AlfaHelper::class, 'orderStatusesCache'))->setValue(null, null);
\Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper::clearCache();

// Where a reservation lands is asserted below: the arms run on the shipped default
// allocation, whatever allocation providers the shop has enabled.
$withheldProviders = InventoryFixtures::allocationProviders(active: false);
echo '  NOTE allocation providers taken out of this process: ', $withheldProviders === [] ? 'none enabled' : implode(', ', $withheldProviders), "\n";

// The run's context: its operation rows carry the run's correlation, so the
// helper's teardown owns them; a Super User as the operator when the site has
// one (a line resolution requires it).
$ctx = $superId > 0 ? $fx->operatorContext() : $fx->context();

/** @var string[] Notification keys this run raised on purpose; hard-cleared in [T]. */
$raisedKeys = [];

/** @var array<int, int> Document rows this run staged raw and has not removed yet (document id => the fixture order it names). */
$stagedDocuments = [];

/**
 * Remove the document rows this run staged raw, with their lines, by id. Each
 * is written inside its arm's transaction and goes with it, so a row is found
 * here only when that transaction was ended underneath; the helper's teardown
 * leaves an order in place while a document names it. A row is this run's
 * while it names the order it was staged for and carries the run's marker in
 * its note.
 *
 * @return int How many document rows were removed.
 */
$dropStagedDocuments = static function () use (&$stagedDocuments, $db, $p, $token): int {
    $removed = 0;

    foreach ($stagedDocuments as $documentId => $orderId) {
        $own = "id = {$documentId} AND id_order = {$orderId} AND note LIKE "
            . $db->quote(text: InventoryFixtures::MARKER . ' ' . $token . ' %');

        $db->setQuery(
            query: "DELETE FROM `{$p}alfa_document_items` WHERE id_document IN (SELECT id FROM `{$p}alfa_documents` WHERE {$own})",
        )->execute();
        $db->setQuery(query: "DELETE FROM `{$p}alfa_documents` WHERE {$own}")->execute();
        $removed += (int) $db->getAffectedRows();

        unset($stagedDocuments[$documentId]);
    }

    return $removed;
};

// A run that ends before [T] removes them at shutdown, after the helper's own
// teardown, which is then repeated for the order a document row held back.
// Last, it withdraws the delayed runs the run's committed writes owed.
register_shutdown_function(static function () use ($dropStagedDocuments, $fx, $db, $since): void {
    try {
        if ($dropStagedDocuments() > 0) {
            $fx->teardown();
        }
    } catch (\Throwable $e) {
        fwrite(stream: \STDERR, data: 'effect refusal: a staged document row could not be removed at shutdown: ' . $e->getMessage() . "\n");
    }

    // After every write of the teardown: the delayed runs of the shop's checks that the run's committed writes owed
    // and that have not started.
    DelayedRuns::withdraw(db: $db, since: $since);
});

// ── what the outbox and the kernel logged, read back from their category ────
$logged = [];
Log::addLogger(
    [
        'logger' => 'callback',
        'callback' => static function ($entry) use (&$logged): void {
            $logged[] = ['priority' => (int) $entry->priority, 'message' => (string) $entry->message];
        },
    ],
    Log::ALL,
    ['com_alfa.inventory'],
);

// ── small readers (the suite's connection sees its own open transaction) ─────
$k = static fn (): InventoryService => new InventoryService();

$threw = static function (callable $call): ?\Throwable {
    try {
        $call();

        return null;
    } catch (\Throwable $e) {
        return $e;
    }
};
$short = static fn (?\Throwable $e): string => $e === null ? 'none' : (new \ReflectionClass($e))->getShortName();

$scalar = static function (string $sql) use ($db): mixed {
    return $db->setQuery($sql)->loadResult();
};
$obligation = static function (string $sourceType, int $sourceId) use ($db, $p): ?array {
    $row = $db->setQuery(
        "SELECT status, claim_token, attempts, last_error FROM `{$p}alfa_inventory_effect_outbox`"
        . ' WHERE source_type = ' . $db->quote($sourceType) . ' AND source_id = ' . $sourceId,
    )->loadObject();

    return $row === null ? null : [
        'status' => (string) $row->status,
        'claim_token' => $row->claim_token === null ? null : (string) $row->claim_token,
        'attempts' => (int) $row->attempts,
        'last_error' => (string) $row->last_error,
    ];
};
/**
 * A failed obligation of this run is claimed again only once the wait of its step of the task engine's
 * ladder has passed since its last try (Tasks::BACKOFF_SECONDS, by its tries so far): its last try is
 * moved back by that wait, as if the wait had passed.
 *
 * @param int $rowId The outbox row, one of this run's own.
 */
$waitPassed = static function (int $rowId) use ($db, $p): void {
    $tries = (int) $db->setQuery("SELECT attempts FROM `{$p}alfa_inventory_effect_outbox` WHERE id = {$rowId}")->loadResult();
    $wait = $tries <= 0 ? 0 : (int) (Tasks::BACKOFF_SECONDS[$tries - 1] ?? Tasks::BACKOFF_SECONDS[\count(Tasks::BACKOFF_SECONDS) - 1]);

    $db->setQuery(
        "UPDATE `{$p}alfa_inventory_effect_outbox` SET modified = DATE_SUB(modified, INTERVAL " . ($wait + 1) . ' SECOND)'
        . " WHERE id = {$rowId} AND status = " . $db->quote(InventoryEffectOutbox::STATUS_FAILED),
    )->execute();
};

/** As $waitPassed, for the stock claim obligation of one of this run's orders. */
$claimWaitPassed = static function (int $orderId) use ($scalar, $p, $waitPassed): void {
    $waitPassed((int) $scalar("SELECT id FROM `{$p}alfa_inventory_effect_outbox` WHERE source_type = 'order_claim' AND source_id = {$orderId}"));
};
$ledgerChecksum = static function (int $itemId) use ($db, $p): array {
    $row = $db->setQuery(
        "SELECT COUNT(*) AS n, COALESCE(SUM(qty_change), 0) AS s FROM `{$p}alfa_inventory_movements` WHERE item_id = {$itemId}",
    )->loadObject();

    return [(int) $row->n, round((float) $row->s, 4)];
};
$lineMoves = static function (int $lineId) use ($db, $p): array {
    return array_map(
        static fn (object $row): array => [round((float) $row->qty_change, 4), (string) $row->movement_type, (int) $row->combination_id],
        $db->setQuery(
            "SELECT qty_change, movement_type, combination_id FROM `{$p}alfa_inventory_movements`"
            . " WHERE source_line_id = {$lineId} AND movement_type IN ('deduct', 'restore') ORDER BY id",
        )->loadObjectList() ?: [],
    );
};

/**
 * The code of one method of a source file, comments stripped, or null when the
 * method is not declared.
 *
 * @param string $path   Absolute path of the file.
 * @param string $method The method name.
 */
$methodCode = static function (string $path, string $method): ?string {
    $tokens = token_get_all(SourceFile::code($path));
    $count = \count($tokens);
    // Re-authored 2026-10-09 (final gate, Lane DEMO): formatting pass 2026-10-09. The fixer's
    // global_namespace_import writes PHP's own classes unqualified under a file-level `use X;`. Such a
    // name reads back as the \X it names, so the pins below keep their spelling of global classes.
    preg_match_all('/^use\s+([A-Za-z_][A-Za-z0-9_]*)\s*;/m', SourceFile::read($path), $globalImports);
    $globalNames = array_flip($globalImports[1]);

    for ($i = 0; $i < $count; $i++) {
        if (!\is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
            continue;
        }

        for ($j = $i + 1; $j < $count && \is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE; $j++);

        if (!\is_array($tokens[$j] ?? null) || $tokens[$j][0] !== T_STRING || $tokens[$j][1] !== $method) {
            continue;
        }

        $depth = 0;
        $opened = false;
        $body = '';

        for ($t = $i; $t < $count; $t++) {
            $text = \is_array($tokens[$t]) ? $tokens[$t][1] : $tokens[$t];
            $body .= \is_array($tokens[$t]) && $tokens[$t][0] === T_STRING && isset($globalNames[$text]) ? '\\' . $text : $text;

            if ($text === '{' || (\is_array($tokens[$t]) && \in_array($tokens[$t][0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
                $opened = true;
            } elseif ($text === '}') {
                $depth--;

                if ($opened && $depth === 0) {
                    return $body;
                }
            }
        }

        return null;
    }

    return null;
};
$squash = static fn (?string $code): string => preg_replace('/\s+/', '', (string) $code);

// ── arm envelope ─────────────────────────────────────────────────────────────
$armFailed = static function (string $arm, \Throwable $e) use (&$fail): void {
    $fail++;
    echo "  FAIL [{$arm}] threw " . \get_class($e) . ': ' . $e->getMessage() . "\n";
};
$armClose = static function () use ($fx): void {
    if ($fx->inTransaction()) {
        try {
            $fx->rollback();
        } catch (\Throwable $e) {
            echo "  NOTE the arm's fixture transaction could not be rolled back: {$e->getMessage()}\n";
        }
    }
};

/**
 * Inside the fixture transaction: a tracked combination (with a tracked
 * sibling, so the product stays combination-bearing) receives 5, and a
 * one-line order on it has 2 deducted through the kernel with source 'order'.
 *
 * @return array{item: int, combination: int, order: int, line: int}
 */
$stageSoldLine = static function () use ($fx, $k, $ctx): array {
    $item = $fx->item(columns: []);
    $combination = $fx->combination(itemId: $item, columns: ['manage_stock' => 1]);
    $fx->combination(itemId: $item, columns: ['manage_stock' => 1]);
    $fx->receive(itemId: $item, combinationId: $combination, quantity: 5.0);

    $order = $fx->order(lines: [['item_id' => $item, 'combination_id' => $combination, 'quantity' => 2]]);
    $lineId = $order['line_ids'][0];

    $k()->commitReservation(
        request: new CommitmentRequest(sourceType: 'order', sourceId: $order['order_id'], lines: [[
            'item_id' => $item,
            'combination_id' => $combination,
            'quantity' => 2.0,
            'ordered' => 2.0,
            'line_id' => $lineId,
            'mode' => 'target',
        ]]),
        context: $ctx,
    );

    return ['item' => $item, 'combination' => $combination, 'order' => $order['order_id'], 'line' => $lineId];
};

/**
 * Inside the fixture transaction: the sold combination is brought to zero
 * explicitly, its records are retired and its row is deleted, so the order line
 * names a unit that no longer exists while 2 units are still out on it.
 *
 * @param array{item: int, combination: int} $sold What $stageSoldLine returned.
 */
$retireSoldUnit = static function (array $sold) use ($fx, $k, $ctx): void {
    $fx->adjust(itemId: $sold['item'], combinationId: $sold['combination'], quantityDelta: -3.0);
    $k()->retireUnits(
        itemId: $sold['item'],
        combinationIds: [$sold['combination']],
        sourceType: 'catalog_edit',
        sourceId: $sold['item'],
        context: $ctx,
    );
    $fx->dropCombinationRow(combinationId: $sold['combination']);
};

/** The staged unit really is gone, with 2 still out on the line. */
$assertGone = static function (string $arm, array $sold) use ($check, $scalar, $p, $lineMoves): void {
    $check("[{$arm}] precondition: the line has 2 deducted; the combination's records are retired and its row is deleted", [
        $lineMoves($sold['line']),
        (int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_inventory_stock` WHERE item_id = {$sold['item']} AND combination_id = {$sold['combination']}"),
        (int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_item_combinations` WHERE id = {$sold['combination']}"),
    ], [[[-2.0, 'deduct', $sold['combination']]], 0, 0]);
};

/**
 * The first published order status whose stock claim is the one asked for,
 * as the claim authority itself answers; 0 when the site has none.
 *
 * @param string $claim One of StockPolicy::CLAIM_*.
 */
$statusFor = static function (string $claim): int {
    foreach (AlfaHelper::getOrderStatuses() as $statusId => $status) {
        if ((int) $status->state === 1 && StockPolicy::claimFor((int) $statusId) === $claim) {
            return (int) $statusId;
        }
    }

    return 0;
};

/**
 * Inside the fixture transaction: point a fixture order at a status, re-state
 * its stock claim the way a transition does, and drain that obligation.
 *
 * @param int $orderId  A fixture order.
 * @param int $statusId The status it moves to.
 *
 * @return array The drain summary.
 */
$moveOrder = static function (int $orderId, int $statusId) use ($db, $p, $fx): array {
    $db->setQuery(
        "UPDATE `{$p}alfa_orders` SET id_order_status = {$statusId}"
        . " WHERE id = {$orderId} AND customer_email = " . $db->quote($fx->customerEmail()),
    )->execute();
    InventoryEffectOutbox::enqueue(
        sourceType: 'order_claim',
        sourceId: $orderId,
        orderId: $orderId,
        payload: (string) $statusId,
        restate: true,
    );

    return InventoryEffectOutbox::drain(limit: 1, onlySourceId: $orderId, onlySourceType: 'order_claim');
};

/**
 * Inside the fixture transaction: run the stock single that the latest status change of one of this run's orders
 * wrote, as the change's batch runs it once the outermost transaction commits (OrderStock). A change saved inside
 * the arm's transaction leaves its singles waiting for that commit, which never comes because the arm rolls back,
 * so the arm runs the single's work itself: the order's drain (Transition::drainFor()), its outcome handed to the
 * transition that wrote the single (Transition::deliverStockOutcome()), whose stock getters answer from then on.
 * The single's row stays pending and leaves with the rollback. The single's last step, owing the shop's stock drain
 * job when the movement stays owed, is left out: that job is shared with the shop, and no arm reads it.
 *
 * @param int $orderId One of this run's orders.
 *
 * @return bool Whether the change wrote a stock single.
 */
$runStockSingle = static function (int $orderId) use ($db, $p): bool {
    $single = $db->setQuery(
        "SELECT id, payload FROM `{$p}alfa_tasks` WHERE type = " . $db->quote(Tasks::TYPE_SINGLE)
        . ' AND handler = ' . $db->quote(OrderStock::NAME)
        . " AND subject_type = 'order' AND subject_id = {$orderId}"
        . ' AND state = ' . $db->quote(Tasks::STATE_PENDING)
        . ' ORDER BY id DESC',
        0,
        1,
    )->loadObject();

    if ($single === null) {
        return false;
    }

    $payload = (array) json_decode(json: (string) $single->payload, associative: true);

    Transition::deliverStockOutcome(
        taskId: (int) $single->id,
        outcome: Transition::drainFor(
            orderId: $orderId,
            oldStatusId: (int) ($payload['from'] ?? 0),
            toStatusId: (int) ($payload['to'] ?? 0),
        ),
    );

    return true;
};

/**
 * Inside the fixture transaction: the order screen's status change of one of this run's orders after it saved the
 * order, made by the order model's own OrderModel::applyStatusChange(), with no note and no e-mail choice, as the
 * screen's save calls it when none came with the save. What the operator is shown is read from the application's
 * message queue, where the model put it.
 *
 * In a request the transition's save() opens the transaction, and its commit runs the change's stock single before
 * save() returns, so the model reports an outcome that is known. Inside the arm's transaction that commit only releases
 * a savepoint, and the single would wait for a commit that never comes. So the model is the order model with one step
 * put where that commit is: its report first runs the change's stock single ($runStockSingle), then reports as the
 * order model does. Nothing else of the model is replaced.
 *
 * @param int $orderId One of this run's orders.
 * @param int $target  The status it moves to.
 *
 * @return array{reports: list<bool>, warnings: list<string>, errors: list<string>, others: list<string>} For each
 *         report the model made, whether a stock single of the change ran before it; then what the model queued for
 *         the operator, by type, any type other than a warning or an error as "type: text".
 */
$adminStatusChange = static function (int $orderId, int $target) use ($app, $db, $runStockSingle): array {
    $reports = [];
    $model = new class ($app->bootComponent(component: 'com_alfa')->getMVCFactory(), static function () use ($runStockSingle, $orderId, &$reports): void {
        $reports[] = $runStockSingle(orderId: $orderId);
    }) extends OrderModel {
        /**
         * @param MVCFactoryInterface $factory  The component's MVC factory, which the order model is made with.
         * @param \Closure            $atCommit What the change's commit runs in a request before the model reports.
         */
        public function __construct(MVCFactoryInterface $factory, private readonly \Closure $atCommit)
        {
            parent::__construct(config: ['ignore_request' => true, 'name' => 'order'], factory: $factory);
        }

        /**
         * The change's stock single first, where the change's commit runs it in a request, then the order model's own
         * report.
         */
        protected function reportStockOutcome(Transition $transition): void
        {
            ($this->atCommit)();
            parent::reportStockOutcome(transition: $transition);
        }
    };
    // The database and the dispatcher, as the MVC factory sets them on a model it makes.
    $model->setDatabase($db);
    $model->setDispatcher($app->getDispatcher());

    $app->getMessageQueue(clear: true);
    (new \ReflectionMethod($model, 'applyStatusChange'))->invoke($model, $orderId, OrderModel::persistedStatus(orderId: $orderId), $target);

    $queued = ['reports' => $reports, 'warnings' => [], 'errors' => [], 'others' => []];

    foreach ($app->getMessageQueue(clear: true) as $message) {
        $type = (string) ($message['type'] ?? '');

        if ($type === 'warning') {
            $queued['warnings'][] = (string) $message['message'];
        } elseif ($type === 'error') {
            $queued['errors'][] = (string) $message['message'];
        } else {
            $queued['others'][] = $type . ': ' . (string) $message['message'];
        }
    }

    return $queued;
};

/** What the stock records of one identity hold, summed over locations. */
$unitHeld = static function (int $itemId, int $combinationId) use ($scalar, $p): float {
    return round((float) $scalar(
        "SELECT COALESCE(SUM(quantity), 0) FROM `{$p}alfa_inventory_stock`"
        . " WHERE item_id = {$itemId} AND combination_id = {$combinationId}",
    ), 4);
};

/** A product's two stock figures, as the storefront reads them. */
$figures = static function (int $itemId) use ($db, $p): array {
    $row = $db->setQuery("SELECT stock, available_quantity FROM `{$p}alfa_items` WHERE id = {$itemId}")->loadObject();

    return $row === null ? [] : [
        $row->stock === null ? null : round((float) $row->stock, 4),
        $row->available_quantity === null ? null : round((float) $row->available_quantity, 4),
    ];
};

/** What an order line still holds reserved on one identity. */
$lineHold = static function (int $lineId, int $itemId, int $combinationId) use ($scalar, $p, $db): float {
    return round((float) $scalar(
        "SELECT COALESCE(SUM(quantity - fulfilled_quantity - released_quantity), 0) FROM `{$p}alfa_inventory_reservations`"
        . " WHERE source_line_id = {$lineId} AND item_id = {$itemId} AND combination_id = {$combinationId}"
        . ' AND state = ' . $db->quote(InventoryService::STATE_ACTIVE),
    ), 4);
};

/**
 * An order line's placement record as [order, item, combination, tracked], or
 * null when the line has none.
 */
$placement = static function (int $lineId) use ($db, $p): ?array {
    $row = $db->setQuery(
        "SELECT order_id, item_id, combination_id, tracked FROM `{$p}alfa_inventory_line_provenance` WHERE order_item_id = {$lineId}",
    )->loadObject();

    return $row === null ? null : [(int) $row->order_id, (int) $row->item_id, (int) $row->combination_id, (int) $row->tracked];
};

/** How many placement records the given order lines have. */
$placementCount = static function (array $lineIds) use ($scalar, $p): int {
    return $lineIds === [] ? 0 : (int) $scalar(
        "SELECT COUNT(*) FROM `{$p}alfa_inventory_line_provenance` WHERE order_item_id IN ("
        . implode(',', array_map('intval', $lineIds)) . ')',
    );
};

/** How many operations of one command an order's stock claim wrote. */
$orderOperations = static function (int $orderId, string $command) use ($scalar, $p, $db): int {
    return (int) $scalar(
        "SELECT COUNT(*) FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id = {$orderId}"
        . ' AND command = ' . $db->quote($command),
    );
};

/**
 * The first published order status whose stock claim is the one asked for and
 * into which a new order may be created, as the order service answers; 0 when
 * the site has none.
 *
 * @param string $claim One of StockPolicy::CLAIM_*.
 */
$creatableFor = static function (string $claim): int {
    foreach (AlfaHelper::getOrderStatuses() as $statusId => $status) {
        if ((int) $status->state === 1 && StockPolicy::claimFor((int) $statusId) === $claim
            && Transition::isValidTarget((int) $statusId) && OrderCreator::mayCreateInto((int) $statusId)) {
            return (int) $statusId;
        }
    }

    return 0;
};

// ── the shop's stock policy, pinned in memory for an arm and restored after it ─
$params = ComponentHelper::getParams('com_alfa');
$policyOpening = [];

foreach (['backorder', 'negative_physical', 'min_qty', 'over_shipment'] as $name) {
    $policyOpening[$name] = $params->get($name);
}

/**
 * Pin the stock policy an arm's figures assume, whatever the shop is configured
 * with: backorders denied, no negative physical stock, no safety stock, and an
 * ask beyond the ordered quantity refused.
 */
$pinPolicy = static function () use ($params): void {
    foreach (['backorder' => 'deny', 'negative_physical' => 0, 'min_qty' => 0.0, 'over_shipment' => 'strict'] as $name => $value) {
        $params->set($name, $value);
    }
};
$unpinPolicy = static function () use ($params, $policyOpening): void {
    foreach ($policyOpening as $name => $value) {
        $params->set($name, $value);
    }
};

/** Where stock received with no location named is kept: the only location these fixtures stock. */
$defaultLocation = (new InventoryService())->defaultLocationId();

/** One stock record as [on hand, reserved], or null when the identity has none at that location. */
$record = static function (int $itemId, int $combinationId, int $locationId) use ($db, $p): ?array {
    $row = $db->setQuery(
        "SELECT quantity, reserved_quantity FROM `{$p}alfa_inventory_stock`"
        . " WHERE item_id = {$itemId} AND combination_id = {$combinationId} AND location_id = {$locationId}",
    )->loadObject();

    return $row === null ? null : [round((float) $row->quantity, 4), round((float) $row->reserved_quantity, 4)];
};

/** The figures of a refusal for stock other claims reserve; null for anything else. */
$floorOf = static fn (?\Throwable $e): ?array => $e instanceof InventoryReservedFloorException ? [
    'item'        => $e->itemId,
    'combination' => $e->combinationId,
    'location'    => $e->locationId,
    'on_hand'     => round($e->onHand, 4),
    'reserved'    => round($e->reserved, 4),
    'requested'   => round($e->requested, 4),
    'minimum'     => round($e->minimum, 4),
    'command'     => $e->command,
] : null;

/**
 * The refusal a fulfilment meets on one stock record that keeps stock back for
 * the reservations standing on it: the service's log text is its message, and
 * the sentence the operator reads is its operatorMessage().
 *
 * @param int   $itemId        The product of the record.
 * @param int   $combinationId Its combination, 0 for the product itself.
 * @param int   $locationId    The record's location.
 * @param float $onHand        What the record holds.
 * @param float $reserved      What reservations hold on it.
 * @param float $wanted        What the line still needed from it.
 */
$floorRefusal = static fn (int $itemId, int $combinationId, int $locationId, float $onHand, float $reserved, float $wanted): InventoryReservedFloorException
    => new InventoryReservedFloorException(
        itemId: $itemId,
        combinationId: $combinationId,
        locationId: $locationId,
        onHand: $onHand,
        reserved: $reserved,
        requested: $onHand - $wanted,
        minimum: InventoryReservedFloorException::minimumFor(onHand: $onHand, reserved: $reserved),
        command: 'commit',
    );

/**
 * The first published deducting order status an order can be moved into with
 * nothing else happening: it is neither a completion nor a cancellation,
 * requires no payment, grants no download and issues no document; 0 when the
 * site has none. A move that cannot be made silent asks for a status that also
 * notifies neither the customer nor an administrator; a silent move sends no
 * mail whatever the status says, so it takes any such status.
 *
 * @param bool $sendsNoMail Whether the status must also send no mail on entry.
 */
$plainDeducting = static function (bool $sendsNoMail) use ($db, $p): int {
    $statusId = (int) $db->setQuery(
        "SELECT s.id FROM `{$p}alfa_orders_statuses` s"
        . ' WHERE s.state = 1 AND s.stock_operation = 0 AND s.is_cancelled = 0 AND s.is_completed = 0'
        . ' AND s.requires_paid = 0 AND s.grants_downloads = 0 AND s.issues_delivery_note = 0'
        . " AND (s.issues_doc_rules IS NULL OR s.issues_doc_rules IN ('', '[]', '{}'))"
        . ($sendsNoMail
            ? ' AND s.notify_customer = 0'
                . " AND NOT EXISTS (SELECT 1 FROM `{$p}alfa_orderstatus_recipients` r WHERE r.id_orderstatus = s.id)"
            : '')
        . ' ORDER BY s.ordering, s.id',
        0,
        1,
    )->loadResult();

    return $statusId > 0 && StockPolicy::claimFor($statusId) === StockPolicy::CLAIM_PHYSICAL ? $statusId : 0;
};

/** Point a fixture order at a status, raw: no transition runs and nothing is queued. */
$setStatus = static function (int $orderId, int $statusId) use ($db, $p, $fx): void {
    $db->setQuery(
        "UPDATE `{$p}alfa_orders` SET id_order_status = {$statusId}"
        . " WHERE id = {$orderId} AND customer_email = " . $db->quote($fx->customerEmail()),
    )->execute();
};

/**
 * Give a fixture order that names no currency the shop's own, with the scale a
 * placed order freezes: an order's status is changed only when it names one.
 */
$stateCurrency = static function (int $orderId) use ($db, $p, $fx): void {
    $currency = Currency::getDefault();

    $db->setQuery(
        "UPDATE `{$p}alfa_orders` SET id_currency = " . (int) $currency->getId()
        . ', currency_scale = ' . (int) $currency->getDecimalPlaces()
        . " WHERE id = {$orderId} AND COALESCE(id_currency, 0) = 0 AND customer_email = " . $db->quote($fx->customerEmail()),
    )->execute();
};

/**
 * Whether the suite's connection still holds its transaction: a raw row that
 * must never outlive its arm is written only while it does.
 */
$driverDepth = $db instanceof DatabaseDriver
    ? \Closure::bind(function (): int {
        return (int) $this->transactionDepth;
    }, $db, DatabaseDriver::class)
    : null;
$transactionOpen = static fn (): bool => $driverDepth !== null && $driverDepth() > 0;

/**
 * A notice as it stands: its title, text, link and whether it is still open; null when none carries the key.
 *
 * Inside a transaction a notice's writes wait in the notice journal and reach the table at the outermost commit, so
 * what stands is the row with the writes this connection journaled for the key laid over it in order, as the commit
 * writes them: a push states the notice (open when it is new or re-alerts), a soft clear closes it and a hard clear
 * removes it. Title and text are read as the table keeps them, in the shop's default administrator language.
 */
$noticeOf = static function (string $key) use ($db, $p): ?array {
    $row = $db->setQuery(
        "SELECT title, message, url, url_access, dismissed FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote($key),
    )->loadObject();

    $notice = $row === null ? null : [
        'title'   => (string) $row->title,
        'message' => (string) $row->message,
        'url'     => (string) $row->url,
        'access'  => (string) ($row->url_access ?? ''),
        'open'    => $row->dismissed === null,
    ];

    foreach (PostCommit::journaled(db: $db) as $entry) {
        $op = (array) ($entry['op'] ?? []);

        if ((string) ($op['key'] ?? '') !== $key) {
            continue;
        }

        if (($op['op'] ?? '') === 'clear') {
            $notice = !empty($op['hard']) || $notice === null ? null : ['open' => false] + $notice;
        } elseif (($op['op'] ?? '') === 'push') {
            $options = (array) ($op['options'] ?? []);
            $title = NotificationText::unpack(packed: $op['title'] ?? '');
            $message = NotificationText::unpack(packed: $options['message'] ?? '');
            $notice = [
                'title'   => $title instanceof NotificationText ? NotificationText::snapshot(text: $title) : $title,
                'message' => $message instanceof NotificationText ? NotificationText::snapshot(text: $message) : $message,
                'url'     => NotificationHelper::safeUrl(url: (string) ($options['url'] ?? '')),
                'access'  => (string) ($options['link']['action'] ?? ''),
                'open'    => $notice === null || !empty($options['constant']) || $notice['open'],
            ];
        }
    }

    return $notice;
};

/**
 * A notice's words as the table keeps them: a key and its parameters said in the shop's default administrator
 * language, as core writes every notice (each reader then reads it in his own language). Parameters that are keys are
 * said in that language too; literal text is kept as written.
 */
$keptText = static fn (string $key, mixed ...$args): string => NotificationText::snapshot(text: NotificationText::of($key, ...$args));

// =============================================================================
// [E1] Classification of a failed effect
// =============================================================================
echo "\n[E1] a failure a retry cannot change is refused; every other failure stays retryable\n";

try {
    $classify = new \ReflectionMethod(InventoryEffectOutbox::class, 'classify');

    // A held unit is retryable too: the audited repair ends the hold, and the
    // next drain then applies the effect.
    $check('[E1] line unresolved and unit gone -> refused; tracking changed under lock, integrity defect (held or not), runtime error and type error -> failed', [
        $classify->invoke(null, new InventoryLineUnresolvedException(command: 'restore', lines: [
            ['line_id' => 7, 'item_id' => 3, 'combination_id' => 11, 'quantity' => 2.0],
        ])),
        $classify->invoke(null, new InventoryUnitException(itemId: 3, combinationId: 11, reason: InventoryUnitException::COMBINATION_GONE)),
        $classify->invoke(null, new InventoryUnitException(itemId: 3, combinationId: 11, reason: InventoryUnitException::NOT_TRACKED)),
        $classify->invoke(null, new InventoryIntegrityException(itemId: 3, combinationId: 0, stock: 6.0, available: 6.0, held: false)),
        $classify->invoke(null, new InventoryIntegrityException(itemId: 3, combinationId: 0, stock: 6.0, available: 6.0, held: true)),
        $classify->invoke(null, new \RuntimeException('lock wait timeout')),
        $classify->invoke(null, new \TypeError('plugin type error')),
    ], [
        InventoryEffectOutbox::STATUS_REFUSED,
        InventoryEffectOutbox::STATUS_REFUSED,
        InventoryEffectOutbox::STATUS_FAILED,
        InventoryEffectOutbox::STATUS_FAILED,
        InventoryEffectOutbox::STATUS_FAILED,
        InventoryEffectOutbox::STATUS_FAILED,
        InventoryEffectOutbox::STATUS_FAILED,
    ]);

    // Lines whose identity only stopped being a current unit are read as order
    // history by the retry; one gone identity among them keeps the refusal terminal.
    $check('[E1] every line not_current -> failed (retryable); one identity_gone line among them -> refused', [
        $classify->invoke(null, new InventoryLineUnresolvedException(command: 'reserve', lines: [
            ['line_id' => 9, 'item_id' => 5, 'combination_id' => 12, 'quantity' => 1.0, 'reason' => InventoryLineUnresolvedException::REASON_NOT_CURRENT],
            ['line_id' => 10, 'item_id' => 6, 'combination_id' => 0, 'quantity' => 1.0, 'reason' => InventoryLineUnresolvedException::REASON_NOT_CURRENT],
        ])),
        $classify->invoke(null, new InventoryLineUnresolvedException(command: 'reserve', lines: [
            ['line_id' => 9, 'item_id' => 5, 'combination_id' => 12, 'quantity' => 1.0, 'reason' => InventoryLineUnresolvedException::REASON_NOT_CURRENT],
            ['line_id' => 7, 'item_id' => 3, 'combination_id' => 11, 'quantity' => 2.0, 'reason' => InventoryLineUnresolvedException::REASON_IDENTITY_GONE],
        ])),
    ], [
        InventoryEffectOutbox::STATUS_FAILED,
        InventoryEffectOutbox::STATUS_REFUSED,
    ]);
    $check('[E1] the refused status is the literal the outbox column stores', InventoryEffectOutbox::STATUS_REFUSED, 'refused');

    // Stock other claims reserve is freed by lowering or cancelling those
    // claims, or made up by a receipt: a later attempt applies the movement.
    $check('[E1] a fulfilment refused for stock other claims reserve -> failed (retryable)', $classify->invoke(null, new InventoryReservedFloorException(
        itemId: 3,
        combinationId: 11,
        locationId: 1,
        onHand: 5.0,
        reserved: 3.0,
        requested: 2.0,
        minimum: 3.0,
        command: 'commit',
    )), InventoryEffectOutbox::STATUS_FAILED);

    // The refusal as the operator reads it: one translated sentence per line.
    $refusalReason = new \ReflectionMethod(InventoryEffectOutbox::class, 'refusalReason');
    $unitGone = new InventoryUnitException(itemId: 3, combinationId: 11, reason: InventoryUnitException::COMBINATION_GONE);

    $check('[E1] the operator reads one translated sentence per unresolved line; a refusal naming no line keeps its message', [
        $refusalReason->invoke(null, new InventoryLineUnresolvedException(command: 'restore', lines: [
            ['line_id' => 7, 'item_id' => 3, 'combination_id' => 11, 'quantity' => 2.0],
            ['line_id' => 8, 'item_id' => 3, 'combination_id' => 0, 'quantity' => 1.0],
        ])),
        $refusalReason->invoke(null, $unitGone),
        Text::_('COM_ALFA_INVENTORY_LINE_UNRESOLVED') !== 'COM_ALFA_INVENTORY_LINE_UNRESOLVED'
            && Text::_('COM_ALFA_INVENTORY_LINE_UNRESOLVED_PARENT') !== 'COM_ALFA_INVENTORY_LINE_UNRESOLVED_PARENT',
    ], [
        Text::sprintf('COM_ALFA_INVENTORY_LINE_UNRESOLVED', 7, 11) . ' ' . Text::sprintf('COM_ALFA_INVENTORY_LINE_UNRESOLVED_PARENT', 8, 3),
        $unitGone->getMessage(),
        true,
    ]);
} catch (\Throwable $e) {
    $armFailed('E1', $e);
}

// =============================================================================
// [E2] A refused obligation is not claimed; re-stating it re-opens it
// =============================================================================
echo "\n[E2] a refused obligation is never claimed by a drain and is re-opened when re-stated\n";

try {
    $fx->begin();

    $item = $fx->item(columns: []);
    $order = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1]]);
    $orderId = $order['order_id'];
    $fx->effectObligation(orderId: $orderId, status: 'refused');

    $drained = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $orderId, onlySourceType: InventoryFixtures::SOURCE_TYPE);
    $check('[E2] drain of the refused obligation claims nothing and leaves it refused', [
        $drained['claimed'],
        $obligation(InventoryFixtures::SOURCE_TYPE, $orderId)['status'] ?? null,
    ], [0, 'refused']);

    InventoryEffectOutbox::enqueue(
        sourceType: InventoryFixtures::SOURCE_TYPE,
        sourceId: $orderId,
        orderId: $orderId,
        restate: true,
    );
    $restated = $obligation(InventoryFixtures::SOURCE_TYPE, $orderId);
    $check('[E2] enqueue(restate: true) re-opens it: pending, unclaimed, attempts reset', [
        $restated['status'] ?? null,
        $restated === null ? 'missing' : $restated['claim_token'],
        $restated['attempts'] ?? null,
    ], ['pending', null, 0]);
} catch (\Throwable $e) {
    $armFailed('E2', $e);
} finally {
    $armClose();
}

// =============================================================================
// [E3] A restoring document over a line whose unit is gone is refused before issue
// =============================================================================
echo "\n[E3] a credit document over a line whose combination is gone is refused before its number burns\n";

try {
    $restoreType = null;

    foreach (array_keys(DocumentHelper::typeRows()) as $alias) {
        if (DocumentHelper::stockEffectForDocument(docType: (string) $alias, isCombined: false) === DocumentHelper::STOCK_EFFECT_RESTORE) {
            $restoreType = (string) $alias;

            break;
        }
    }

    if ($restoreType === null) {
        $skipped('[E3] no document type restores stock on this site');
    } else {
        $fx->begin();

        $sold = $stageSoldLine();
        $draft = [[
            'id_order_item' => $sold['line'],
            'id_item' => $sold['item'],
            'id_combination' => $sold['combination'],
            'quantity' => 2,
            'movement_bound' => 2,
        ]];
        $validate = static fn () => StockBridge::validateForIssue(
            docType: $restoreType,
            orderId: $sold['order'],
            lines: $draft,
            isCombined: false,
        );

        $check('[E3] control: while the combination is a stock unit the ' . $restoreType . ' dry run passes', $short($threw($validate)), 'none');

        $retireSoldUnit($sold);
        $assertGone('E3', $sold);

        $refusal = $threw($validate);
        $named = 'line #' . $sold['line'] . ' refers to combination #' . $sold['combination'] . ' of item #' . $sold['item'];

        $check('[E3] the ' . $restoreType . ' dry run throws a RuntimeException naming the line and the combination', [
            $refusal === null ? 'none' : \get_class($refusal),
            $refusal !== null && str_contains($refusal->getMessage(), $named),
        ], [\RuntimeException::class, true]);
        $check('[E3] no document exists for the order',
            (int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = {$sold['order']}"), 0);
    }
} catch (\Throwable $e) {
    $armFailed('E3', $e);
} finally {
    $armClose();
}

// =============================================================================
// [E4] The order's notice and activity record for a refused effect (committed order)
// =============================================================================
echo "\n[E4] the failed-stock notice of a refused order effect says a retry cannot apply it\n";

try {
    $item = $fx->item(columns: []);
    $order = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1]]);
    $orderId = $order['order_id'];
    $key = InventoryEffectOutbox::orderNoticeKey(orderId: $orderId);
    $raisedKeys[] = $key;

    $reason = (new InventoryLineUnresolvedException(command: 'restore', lines: [[
        'line_id' => $order['line_ids'][0],
        'item_id' => $item,
        'combination_id' => 0,
        'quantity' => 1.0,
    ]]))->getMessage();
    $operatorReason = Text::sprintf('COM_ALFA_INVENTORY_LINE_UNRESOLVED_PARENT', $order['line_ids'][0], $item);

    // A static method of the transition: the order's stock single reports through it.
    (new \ReflectionMethod(Transition::class, 'reportStockDeferred'))->invokeArgs(
        null,
        [
            'orderId'     => $orderId,
            'oldStatusId' => 1,
            'toStatusId'  => 0,
            'reason'      => $reason,
            'refused'     => true,
            'notice'      => $operatorReason,
            'noticeKey'   => 'COM_ALFA_NOTIFY_STOCK_ORDER_REFUSED_MSG',
        ],
    );

    $notice = $db->setQuery(
        "SELECT message FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote($key),
    )->loadResult();
    $refusedText = $keptText('COM_ALFA_NOTIFY_STOCK_ORDER_REFUSED_MSG', $operatorReason);

    $check('[E4] the notice "' . $key . '" carries the refused text with the operator\'s reason, not the retry text or the service\'s message', [
        $notice,
        $refusedText !== $keptText('COM_ALFA_NOTIFY_STOCK_ORDER_MSG', $operatorReason),
        $refusedText !== $keptText('COM_ALFA_NOTIFY_STOCK_ORDER_REFUSED_MSG', $reason),
        str_starts_with($refusedText, 'COM_ALFA_'),
    ], [$refusedText, true, true, false]);

    // The refused notice sends the operator where the line is resolved, and its
    // link is offered only to the users that page admits; who sees it is unchanged.
    $link = $db->setQuery(
        "SELECT url, url_access, view_access FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote($key),
    )->loadObject();

    $check('[E4] the refused notice links to the Inventory audit page for Super Users, seen by Tools users as before', [
        $link !== null && str_contains((string) $link->url, 'view=inventoryaudit'),
        (string) ($link->url_access ?? ''),
        (string) ($link->view_access ?? ''),
        InventoryEffectOutbox::noticeOptions(message: 'm')['url'],
    ], [true, 'core.admin', 'alfa.tools', 'index.php?option=com_alfa&view=tasks']);

    $activity = $db->setQuery(
        "SELECT summary, context FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId}"
        . " AND event = 'order.stock_failed' ORDER BY id DESC",
        0,
        1,
    )->loadObject();
    $context = $activity === null ? [] : (array) json_decode((string) $activity->context, true);

    $check('[E4] the activity record says a retry cannot apply it and flags the refusal', [
        $activity !== null && str_contains((string) $activity->summary, 'a retry cannot apply it'),
        $context['refused'] ?? null,
    ], [true, true]);

    // The transition's own drain takes the refused branch when the summary names the order. It runs in
    // the order's stock single (Transition::drainFor()), which hands its outcome to the transition that
    // wrote the single (deliverStockOutcome()); a stock plugin's own refusal takes its own notice text.
    $save = $squash($methodCode(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Order/Transition.php', 'save'));
    $drainFor = $squash($methodCode(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Order/Transition.php', 'drainFor'));
    $deliver = $squash($methodCode(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Order/Transition.php', 'deliverStockOutcome'));

    $check('[E4] the transition\'s drain reports a refusal named for its order with refused: true, the operator\'s reason and the refused notice text, and the transition keeps it', [
        str_contains($drainFor, "isset(\$drained['refusals'][\$orderId])"),
        str_contains($drainFor, "\$outcome['refusal']=(string)\$drained['refusalReasons'][\$orderId];"),
        str_contains($drainFor, "reason:(string)\$drained['refusals'][\$orderId],refused:true,notice:\$drained['refusalNotices'][\$orderId]??\$outcome['refusal'],noticeKey:\$byListener?'COM_ALFA_NOTIFY_STOCK_ORDER_LISTENER_REFUSED_MSG':'COM_ALFA_NOTIFY_STOCK_ORDER_REFUSED_MSG',"),
        str_contains($deliver, "\$transition->stockRefusal=\$outcome['refusal'];"),
    ], [true, true, true, true]);

    // The admin status change reads it, so it can say the effect was refused rather
    // than promise that it will be applied.
    $getter = new \ReflectionMethod(Transition::class, 'getStockRefusal');
    $getterCode = $squash($methodCode(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Order/Transition.php', 'getStockRefusal'));

    $check('[E4] getStockRefusal() is public, returns the recorded refusal (none before a save), and save() resets it', [
        $getter->isPublic(),
        $getter->invoke(Transition::for(orderId: $orderId)),
        str_contains($getterCode, 'return$this->stockRefusal;'),
        str_contains($save, '$this->stockRefusal=null;'),
    ], [true, null, true, true]);

    // The admin status change tells a refusal apart from a deferred movement, in the report it
    // gives once the transition ran (OrderModel::reportStockOutcome()).
    $statusChange = $squash($methodCode(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Model/OrderModel.php', 'applyStatusChange'));
    $stockOutcome = $squash($methodCode(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Model/OrderModel.php', 'reportStockOutcome'));

    $check('[E4] OrderModel::applyStatusChange reports a refused effect with COM_ALFA_ORDER_STOCK_REFUSED (a resolved string), a deferred one as before', [
        str_contains($statusChange, 'if($moved){$this->reportStockOutcome(transition:$transition);'),
        str_contains($stockOutcome, '$refusal=$transition->getStockRefusal();'),
        // Re-authored 2026-10-09 (FROZEN-STACK fix pass, review F6): the refusal is escaped once, as its
        // two siblings are.
        str_contains($stockOutcome, "\$refusal!==null=>Text::sprintf('COM_ALFA_ORDER_STOCK_REFUSED',htmlspecialchars(string:\$refusal,flags:ENT_QUOTES,encoding:'UTF-8'),),"),
        str_contains($stockOutcome, "default=>Text::_('COM_ALFA_ORDER_STOCK_DEFERRED'),"),
        Text::_('COM_ALFA_ORDER_STOCK_REFUSED') !== 'COM_ALFA_ORDER_STOCK_REFUSED',
    ], [true, true, true, true, true]);
} catch (\Throwable $e) {
    $armFailed('E4', $e);
}

// =============================================================================
// [E5] refusedCount and the Tools message (committed never-claimable obligation)
// =============================================================================
echo "\n[E5] refused obligations are counted and reported by the Tools action\n";

try {
    $before = InventoryEffectOutbox::refusedCount();

    $item = $fx->item(columns: []);
    $order = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1]]);
    $outboxId = $fx->effectObligation(orderId: $order['order_id'], status: 'refused');

    $check('[E5] refusedCount() rises by exactly one', InventoryEffectOutbox::refusedCount() - $before, 1);

    $claimable = (string) (new \ReflectionMethod(InventoryEffectOutbox::class, 'claimableWhere'))->invoke(null, $db, 0);
    $check('[E5] the refused obligation is not claimable, so the Tools totals never include it',
        (int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_inventory_effect_outbox` WHERE id = {$outboxId} AND {$claimable}"), 0);

    $tool = $methodCode(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Tools/CoreToolProvider.php', 'applyStockEffects');

    $check('[E5] applyStockEffects reads refusedCount() and reports COM_ALFA_TOOLS_STOCK_EFFECTS_REFUSED, a resolved string', [
        str_contains((string) $tool, 'InventoryEffectOutbox::refusedCount()'),
        str_contains((string) $tool, "'COM_ALFA_TOOLS_STOCK_EFFECTS_REFUSED'"),
        Text::_('COM_ALFA_TOOLS_STOCK_EFFECTS_REFUSED') !== 'COM_ALFA_TOOLS_STOCK_EFFECTS_REFUSED',
    ], [true, true, true]);

    // A chunk whose rows were all refused settled them for good, so the run goes on
    // to the rows no chunk has tried yet instead of reporting them as failed. The action
    // steps the stock drain job, whose chunk decides when the run ends.
    $drainChunk = $squash($methodCode(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Task/Job/StockEffectsDrainJob.php', 'chunk'));
    $check('[E5] applyStockEffects continues after a chunk that applied or refused anything', [
        str_contains($squash($tool), '$this->stepJob(event:$event,scope:StockEffectsDrainJob::NAME,'),
        str_contains($drainChunk, "\$finished=(\$stats['applied']+\$stats['refused'])===0||InventoryEffectOutbox::outstandingCount()===0;"),
    ], [true, true]);
} catch (\Throwable $e) {
    $armFailed('E5', $e);
}

// =============================================================================
// [E6] End to end: a cancelled order whose line names a deleted combination
// =============================================================================
echo "\n[E6] cancelling an order whose line names a deleted combination settles its effect as refused\n";

try {
    $cancelled = (int) $scalar(
        "SELECT id FROM `{$p}alfa_orders_statuses` WHERE is_cancelled = 1 AND state = 1 ORDER BY ordering, id",
    );

    if ($cancelled <= 0) {
        $skipped('[E6] no published cancellation status on this site');
    } else {
        $fx->begin();

        $sold = $stageSoldLine();
        $retireSoldUnit($sold);
        $assertGone('E6', $sold);

        // The fixture order moves to the cancellation status, and its claim is owed.
        $db->setQuery(
            "UPDATE `{$p}alfa_orders` SET id_order_status = {$cancelled}"
            . " WHERE id = {$sold['order']} AND customer_email = " . $db->quote($fx->customerEmail()),
        )->execute();
        InventoryEffectOutbox::enqueue(
            sourceType: 'order_claim',
            sourceId: $sold['order'],
            orderId: $sold['order'],
            payload: (string) $cancelled,
            restate: true,
        );

        $ledger = $ledgerChecksum($sold['item']);
        $mark = \count($logged);
        $first = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $sold['order'], onlySourceType: 'order_claim');
        $named = 'Order line #' . $sold['line'] . ' refers to combination #' . $sold['combination'];
        $settled = $obligation('order_claim', $sold['order']);

        $check('[E6] the drain claims it once and reports it failed and refused, with the refusal named for the order', [
            $first['claimed'],
            $first['applied'],
            $first['failed'],
            $first['refused'] ?? null,
            str_contains((string) ($first['refusals'][$sold['order']] ?? ''), $named),
        ], [1, 0, 1, 1, true]);
        $check('[E6] the obligation is settled refused with the refusal as its last error; nothing moved', [
            $settled['status'] ?? null,
            str_contains((string) ($settled['last_error'] ?? ''), $named),
            $ledgerChecksum($sold['item']),
        ], ['refused', true, $ledger]);

        // The drain announces the refusal itself: the order's notice stands with the
        // translated line sentence, whichever request's drain met it.
        $operatorReason = Text::sprintf('COM_ALFA_INVENTORY_LINE_UNRESOLVED', $sold['line'], $sold['combination']);
        $orderKey = InventoryEffectOutbox::orderNoticeKey(orderId: $sold['order']);
        $raisedKeys[] = $orderKey;
        // Raised inside the arm's transaction, the notice is read with the writes it journaled.
        $orderNotice = $noticeOf(key: $orderKey);

        $check('[E6] the summary gives the refusal as the operator reads it, and the order\'s notice stands with it', [
            $first['refusalReasons'][$sold['order']] ?? null,
            $orderNotice['open'] ?? false,
            (string) ($orderNotice['title'] ?? ''),
            (string) ($orderNotice['message'] ?? ''),
        ], [
            $operatorReason,
            true,
            $keptText('COM_ALFA_NOTIFY_STOCK_ORDER_TITLE', $sold['order']),
            // The drain gives the notice the line's sentence as its key and values.
            $keptText('COM_ALFA_NOTIFY_STOCK_ORDER_REFUSED_MSG', NotificationText::join(
                items: [NotificationText::key('COM_ALFA_INVENTORY_LINE_UNRESOLVED', $sold['line'], $sold['combination'])],
                separator: ' ',
            )),
        ]);

        $said = array_values(array_filter(
            \array_slice($logged, $mark),
            static fn (array $entry): bool => $entry['priority'] === Log::ERROR
                && str_starts_with($entry['message'], 'Inventory effect for order_claim #' . $sold['order'] . ' '),
        ));
        $check('[E6] the log says operator resolution is required, not that it remains retryable', [
            \count($said),
            isset($said[0]) && str_contains($said[0]['message'], 'refused: operator resolution required'),
        ], [1, true]);

        $second = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $sold['order'], onlySourceType: 'order_claim');
        $check('[E6] a second drain claims nothing', [$second['claimed'], $ledgerChecksum($sold['item'])], [0, $ledger]);

        InventoryEffectOutbox::enqueue(
            sourceType: 'order_claim',
            sourceId: $sold['order'],
            orderId: $sold['order'],
            payload: (string) $cancelled,
            restate: true,
        );
        $check('[E6] re-stating the order\'s claim re-opens the refused obligation',
            $obligation('order_claim', $sold['order'])['status'] ?? null, 'pending');
    }
} catch (\Throwable $e) {
    $armFailed('E6', $e);
} finally {
    $armClose();
}

// =============================================================================
// [E6b] A refused document effect raises the document's notice
// =============================================================================
echo "\n[E6b] a refused document effect raises the document's notice with the refused text\n";

try {
    $fx->begin();

    // A document id no document holds, so the notice belongs to this run alone.
    $ghost = 900000 + (int) $scalar("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_documents`");
    $documentKey = InventoryEffectOutbox::documentNoticeKey(documentId: $ghost);

    if ((int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote($documentKey)) > 0) {
        $skipped('[E6b] a notice for document #' . $ghost . ' already exists');
    } else {
        $raisedKeys[] = $documentKey;
        $operatorReason = Text::sprintf('COM_ALFA_INVENTORY_LINE_UNRESOLVED', 7, 11);

        (new \ReflectionMethod(InventoryEffectOutbox::class, 'announceRefusal'))->invokeArgs(
            null,
            [
                'row'             => (object) ['source_type' => 'document', 'source_id' => $ghost, 'order_id' => 0],
                'reason'          => $operatorReason,
                'orderMessage'    => 'COM_ALFA_NOTIFY_STOCK_ORDER_REFUSED_MSG',
                'documentMessage' => 'COM_ALFA_NOTIFY_STOCK_DOCUMENT_REFUSED_MSG',
                'terminal'        => true,
            ],
        );

        // Raised inside the arm's transaction, the notice is read with the writes it journaled.
        $documentNotice = $noticeOf(key: $documentKey);

        $check('[E6b] the document\'s notice stands with the refused text, a resolved string', [
            $documentNotice['open'] ?? false,
            (string) ($documentNotice['title'] ?? ''),
            (string) ($documentNotice['message'] ?? ''),
            Text::_('COM_ALFA_NOTIFY_STOCK_DOCUMENT_REFUSED_MSG') !== 'COM_ALFA_NOTIFY_STOCK_DOCUMENT_REFUSED_MSG',
        ], [
            true,
            $keptText('COM_ALFA_NOTIFY_STOCK_DOCUMENT_TITLE', '#' . $ghost),
            $keptText('COM_ALFA_NOTIFY_STOCK_DOCUMENT_REFUSED_MSG', $operatorReason),
            true,
        ]);
    }
} catch (\Throwable $e) {
    $armFailed('E6b', $e);
} finally {
    $armClose();
}

// =============================================================================
// [E6c] Issuing keeps the notice its own drain raised
// =============================================================================
echo "\n[E6c] a document whose own drain refused its effect, or met stock other claims reserve, keeps the notice that drain raised; only another retryable failure is sent to the Background screen\n";

try {
    $fx->begin();

    // Every notice of a document shares the document's key, so a deferral
    // raised after the drain's own notice replaces its text with the retry text.
    $ghost = 900001 + (int) $scalar("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_documents`");
    $documentKey = InventoryEffectOutbox::documentNoticeKey(documentId: $ghost);

    if ((int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote($documentKey)) > 0) {
        $skipped('[E6c] a notice for document #' . $ghost . ' already exists');
    } else {
        $raisedKeys[] = $documentKey;
        $operatorReason = Text::sprintf('COM_ALFA_INVENTORY_LINE_UNRESOLVED', 7, 11);
        $serviceMessage = 'Order line #7 refers to combination #11, which no longer exists.';
        // Raised inside the arm's transaction, the notice is read with the writes it journaled.
        $noticeText = static fn (): string => (string) ($noticeOf(key: $documentKey)['message'] ?? '');

        (new \ReflectionMethod(InventoryEffectOutbox::class, 'announceRefusal'))->invokeArgs(
            null,
            [
                'row'             => (object) ['source_type' => 'document', 'source_id' => $ghost, 'order_id' => 0],
                'reason'          => $operatorReason,
                'orderMessage'    => 'COM_ALFA_NOTIFY_STOCK_ORDER_REFUSED_MSG',
                'documentMessage' => 'COM_ALFA_NOTIFY_STOCK_DOCUMENT_REFUSED_MSG',
                'terminal'        => true,
            ],
        );
        $refusedText = $noticeText();

        (new \ReflectionMethod(DocumentIssuer::class, 'reportStockDeferred'))->invokeArgs(
            null,
            ['documentId' => $ghost, 'number' => '', 'reason' => $serviceMessage],
        );

        $check('[E6c] precondition: a deferral raised after the refusal replaces the refused notice\'s text', [
            $refusedText,
            $noticeText(),
        ], [
            $keptText('COM_ALFA_NOTIFY_STOCK_DOCUMENT_REFUSED_MSG', $operatorReason),
            $keptText('COM_ALFA_NOTIFY_STOCK_DOCUMENT_MSG', $serviceMessage),
        ]);

        // The notice a drain raises for stock other claims reserve stands under
        // the same key: a deferral raised after it replaces the sentence that
        // names the reserved stock with the retry text around the service's own.
        // The reason stands for the sentence the drain passes.
        $reservedReason = Text::sprintf('COM_ALFA_INVENTORY_RESERVED_FLOOR_REFUSED', 'unit', 'location', '3', '3', '5', '2');
        $floorMessage = (new InventoryReservedFloorException(
            itemId: 3,
            combinationId: 11,
            locationId: 1,
            onHand: 5.0,
            reserved: 3.0,
            requested: 2.0,
            minimum: 3.0,
            command: 'commit',
        ))->getMessage();

        (new \ReflectionMethod(InventoryEffectOutbox::class, 'announceRefusal'))->invokeArgs(
            null,
            [
                'row'             => (object) ['source_type' => 'document', 'source_id' => $ghost, 'order_id' => 0],
                'reason'          => $reservedReason,
                'orderMessage'    => 'COM_ALFA_NOTIFY_STOCK_ORDER_RESERVED_MSG',
                'documentMessage' => 'COM_ALFA_NOTIFY_STOCK_DOCUMENT_RESERVED_MSG',
                'terminal'        => false,
            ],
        );
        $reservedText = $noticeText();

        (new \ReflectionMethod(DocumentIssuer::class, 'reportStockDeferred'))->invokeArgs(
            null,
            ['documentId' => $ghost, 'number' => '', 'reason' => $floorMessage],
        );

        $check('[E6c] precondition: a deferral raised after the notice for stock other claims reserve replaces that notice\'s text too', [
            $reservedText,
            $noticeText(),
            str_contains($reservedReason, 'COM_ALFA_'),
        ], [
            $keptText('COM_ALFA_NOTIFY_STOCK_DOCUMENT_RESERVED_MSG', $reservedReason),
            $keptText('COM_ALFA_NOTIFY_STOCK_DOCUMENT_MSG', $floorMessage),
            false,
        ]);
    }

    // So issuing raises its deferral only when its own drain raised no notice
    // for the document: neither a refusal nor stock other claims reserve. Any
    // other retryable failure and an unreachable outbox still report. issue()
    // checks who issues and hands the draft to issueDraft(), which does the work.
    $issue = $squash($methodCode(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Document/DocumentIssuer.php', 'issueDraft'));

    $check('[E6c] DocumentIssuer::issueDraft skips its deferral when its drain refused the document or met stock other claims reserve, and keeps it for another failure and an unreachable outbox', [
        str_contains($issue, "if((\$drained['failed']??0)>0&&!isset(\$drained['refusals'][\$documentId])&&!isset(\$drained['reservedFloor'][\$documentId])){self::reportStockDeferred(documentId:\$documentId,"),
        str_contains($issue, "reason:(string)(\$drained['errors'][\$documentId]??'unknown'),"),
        str_contains($issue, "catch(\\Throwable\$e){self::reportStockDeferred(documentId:\$documentId,"),
        substr_count($issue, 'self::reportStockDeferred('),
    ], [true, true, true, 2]);
} catch (\Throwable $e) {
    $armFailed('E6c', $e);
} finally {
    $armClose();
}

// =============================================================================
// [E7] A line sold on the product itself is fulfilled there after the product
//      gained combinations
// =============================================================================
echo "\n[E7] a line sold on the product itself before it had combinations is deducted there, not refused\n";

try {
    $deducting = $statusFor(StockPolicy::CLAIM_PHYSICAL);

    if ($deducting <= 0) {
        $skipped('[E7] no published deducting order status on this site');
    } else {
        $fx->begin();

        $legacy = $fx->legacyParentShape(receive: 5.0, lines: [2], deducted: [0.0], placedTracked: true);
        $lineId = $legacy['line_ids'][0];
        $before = $figures($legacy['item_id']);

        $check('[E7] precondition: the product holds 5 on its own records, bears a combination holding nothing, and the line is sold on the product itself, placed while it tracked stock', [
            $unitHeld($legacy['item_id'], 0),
            $unitHeld($legacy['item_id'], $legacy['combination_id']),
            (int) $scalar("SELECT COALESCE(id_combination, 0) FROM `{$p}alfa_order_items` WHERE id = {$lineId}"),
            $lineMoves($lineId),
            $placement($lineId),
        ], [5.0, 0.0, 0, [], [$legacy['order_id'], $legacy['item_id'], 0, 1]]);

        $drained = $moveOrder($legacy['order_id'], $deducting);

        $check('[E7] the order\'s stock claim is applied, not refused, and reports a deduction', [
            $drained['claimed'],
            $drained['applied'],
            $drained['refused'],
            (string) ($drained['results'][$legacy['order_id']]['action'] ?? ''),
            $obligation('order_claim', $legacy['order_id'])['status'] ?? null,
        ], [1, 1, 0, 'deducted', 'applied']);

        $check('[E7] the line is deducted on the product\'s own records; its combination and the product\'s figures do not move', [
            $lineMoves($lineId),
            $unitHeld($legacy['item_id'], 0),
            $unitHeld($legacy['item_id'], $legacy['combination_id']),
            $figures($legacy['item_id']),
        ], [[[-2.0, 'deduct', 0]], 3.0, 0.0, $before]);
    }
} catch (\Throwable $e) {
    $armFailed('E7', $e);
} finally {
    $armClose();
}

// =============================================================================
// [E7b] The same shape, but the line was no stock claim when it was placed
// =============================================================================
echo "\n[E7b] a line with no placement record and no stock history of its own is fulfilled with no deduction\n";

try {
    $deducting = $statusFor(StockPolicy::CLAIM_PHYSICAL);

    if ($deducting <= 0) {
        $skipped('[E7b] no published deducting order status on this site');
    } else {
        $fx->begin();

        // The line exists as a line placed before placements were recorded:
        // no record, no reservation and no deduction of its own.
        $legacy = $fx->legacyParentShape(receive: 5.0, lines: [2], deducted: [0.0], placedTracked: false);
        $lineId = $legacy['line_ids'][0];
        $before = $figures($legacy['item_id']);
        $identity = $k()->lineIdentities(lines: [[
            'line_id' => $lineId,
            'item_id' => $legacy['item_id'],
            'combination_id' => null,
        ]], current: false)[$lineId] ?? [];

        $check('[E7b] precondition: the product holds 5 on its own records; the line has no placement record and no movement, so the service reads it as no stock claim', [
            $unitHeld($legacy['item_id'], 0),
            $placement($lineId),
            $lineMoves($lineId),
            isset($identity['placed_tracked']) ? (bool) $identity['placed_tracked'] : null,
            isset($identity['reservable']) ? (bool) $identity['reservable'] : null,
        ], [5.0, null, [], false, false]);

        $drained = $moveOrder($legacy['order_id'], $deducting);

        $check('[E7b] the order\'s stock claim is applied, not refused', [
            $drained['claimed'],
            $drained['applied'],
            $drained['refused'],
            $drained['errors'],
            $obligation('order_claim', $legacy['order_id'])['status'] ?? null,
        ], [1, 1, 0, [], 'applied']);

        $check('[E7b] nothing is deducted: no movement on the line, the product\'s own records keep 5, and no figure moves', [
            $lineMoves($lineId),
            $unitHeld($legacy['item_id'], 0),
            $unitHeld($legacy['item_id'], $legacy['combination_id']),
            $figures($legacy['item_id']),
        ], [[], 5.0, 0.0, $before]);
    }
} catch (\Throwable $e) {
    $armFailed('E7b', $e);
} finally {
    $armClose();
}

// =============================================================================
// [E8] The same shape in a reserving status
// =============================================================================
echo "\n[E8] in a reserving status nothing is reserved on the product itself, nothing is refused, and its current line is reserved\n";

try {
    $reserving = $statusFor(StockPolicy::CLAIM_RESERVATION);

    if ($reserving <= 0) {
        $skipped('[E8] no published reserving order status on this site');
    } else {
        $fx->begin();

        // The legacy shape with a second line on the product's current
        // combination: the product's own records received 5 before it had
        // combinations, the combination receives 3 after.
        $item = $fx->item(columns: []);
        $fx->receive(itemId: $item, combinationId: null, quantity: 5.0);
        $unit = $fx->combination(itemId: $item, columns: []);
        $fx->reconcile(itemId: $item);
        $fx->receive(itemId: $item, combinationId: $unit, quantity: 3.0);
        $order = $fx->order(lines: [
            ['item_id' => $item, 'combination_id' => null, 'quantity' => 2],
            ['item_id' => $item, 'combination_id' => $unit, 'quantity' => 1],
        ]);
        [$legacyLine, $currentLine] = $order['line_ids'];

        $drained = $moveOrder($order['order_id'], $reserving);

        $check('[E8] the order\'s stock claim is applied with no refusal and no error', [
            $drained['claimed'],
            $drained['applied'],
            $drained['refused'],
            $drained['errors'],
            $obligation('order_claim', $order['order_id'])['status'] ?? null,
        ], [1, 1, 0, [], 'applied']);

        $check('[E8] nothing is held on the product itself; the current line holds 1 on its combination; no stock moved', [
            $lineHold($legacyLine, $item, 0),
            $lineHold($currentLine, $item, $unit),
            $lineMoves($legacyLine),
            $lineMoves($currentLine),
            $unitHeld($item, 0),
            $unitHeld($item, $unit),
        ], [0.0, 1.0, [], [], 5.0, 3.0]);
    }
} catch (\Throwable $e) {
    $armFailed('E8', $e);
} finally {
    $armClose();
}

// =============================================================================
// [E9] Cancelling a legacy order
// =============================================================================
echo "\n[E9] cancelling an order whose line was deducted on the product itself brings the units back there\n";

try {
    $cancelling = $statusFor(StockPolicy::CLAIM_NONE);

    if ($cancelling <= 0) {
        $skipped('[E9] no published cancellation status on this site');
    } else {
        $fx->begin();

        $legacy = $fx->legacyParentShape(receive: 5.0, lines: [2], deducted: [2.0], placedTracked: true);
        $lineId = $legacy['line_ids'][0];
        $before = $figures($legacy['item_id']);

        $check('[E9] precondition: 2 were deducted on the product itself before it had combinations, the line placed while it tracked stock', [
            $lineMoves($lineId),
            $unitHeld($legacy['item_id'], 0),
            $placement($lineId),
        ], [[[-2.0, 'deduct', 0]], 3.0, [$legacy['order_id'], $legacy['item_id'], 0, 1]]);

        $drained = $moveOrder($legacy['order_id'], $cancelling);

        $check('[E9] the order\'s stock claim is applied, not refused, and reports 2 restored', [
            $drained['claimed'],
            $drained['applied'],
            $drained['refused'],
            (string) ($drained['results'][$legacy['order_id']]['action'] ?? ''),
            (int) ($drained['results'][$legacy['order_id']]['count'] ?? -1),
        ], [1, 1, 0, 'restored', 2]);

        $check('[E9] +2 comes back onto the product\'s own records; nothing was held; the combination and the figures do not move', [
            $lineMoves($lineId),
            $unitHeld($legacy['item_id'], 0),
            $lineHold($lineId, $legacy['item_id'], 0),
            $unitHeld($legacy['item_id'], $legacy['combination_id']),
            $figures($legacy['item_id']),
        ], [[[-2.0, 'deduct', 0], [2.0, 'restore', 0]], 5.0, 0.0, 0.0, $before]);
    }
} catch (\Throwable $e) {
    $armFailed('E9', $e);
} finally {
    $armClose();
}

// =============================================================================
// [E10] A resolution queues a refused effect again; [E11] the bound line is
//       not healed as stale
// =============================================================================
echo "\n[E10] resolving a refused line queues its effect again, and the next drain applies it on the bound combination\n";

try {
    $deducting = $statusFor(StockPolicy::CLAIM_PHYSICAL);

    if ($deducting <= 0) {
        $skipped('[E10] no published deducting order status on this site');
        $skipped('[E11] no published deducting order status on this site');
    } elseif ($ctx->userId <= 0) {
        $skipped('[E10] the site has no unblocked Super User to record a resolution');
        $skipped('[E11] the site has no unblocked Super User to record a resolution');
    } else {
        $fx->begin();

        $item = $fx->item(columns: []);
        $gone = $fx->combination(itemId: $item, columns: []);
        $bound = $fx->combination(itemId: $item, columns: []);
        $fx->receive(itemId: $item, combinationId: $bound, quantity: 5.0);
        // Placed while the combination tracked stock: a stock claim, so once it
        // is bound its fulfilment deducts on the bound combination.
        $vanished = $fx->vanishedCombinationLine(itemId: $item, combinationId: $gone, quantity: 2, deducted: 0.0, placedTracked: true);
        $orderId = $vanished['order_id'];
        $lineId = $vanished['line_id'];
        $orderKey = InventoryEffectOutbox::orderNoticeKey(orderId: $orderId);
        $raisedKeys[] = $orderKey;

        $first = $moveOrder($orderId, $deducting);

        $check('[E10] precondition: the line sold as the gone combination is refused, nothing moved, the order\'s notice stands', [
            $first['refused'],
            $obligation('order_claim', $orderId)['status'] ?? null,
            $lineMoves($lineId),
            NotificationHelper::isOpen(dedupKey: $orderKey),
        ], [1, 'refused', [], true]);

        $resolution = $k()->resolveLine(
            orderItemId: $lineId,
            action: InventoryService::RESOLVE_BIND_UNIT,
            resolvedCombinationId: $bound,
            reason: InventoryFixtures::MARKER . ' ' . $token . ' E10 bind',
            supersedes: null,
            context: $ctx,
        );
        $rearmed = $obligation('order_claim', $orderId);

        $check('[E10] recording the resolution queues the order\'s refused claim again: pending, unclaimed, no error; nothing moved yet', [
            $resolution['rearmed'] ?? null,
            $rearmed['status'] ?? null,
            $rearmed === null ? 'missing' : $rearmed['claim_token'],
            $rearmed['last_error'] ?? null,
            $lineMoves($lineId),
        ], [[['source_type' => 'order_claim', 'source_id' => $orderId]], 'pending', null, '', []]);

        $second = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $orderId, onlySourceType: 'order_claim');

        $check('[E10] the next drain applies it on the bound combination and retires the order\'s notice', [
            $second['claimed'],
            $second['applied'],
            $second['refused'],
            $obligation('order_claim', $orderId)['status'] ?? null,
            $lineMoves($lineId),
            $unitHeld($item, $bound),
            NotificationHelper::isOpen(dedupKey: $orderKey),
        ], [1, 1, 0, 'applied', [[-2.0, 'deduct', $bound]], 3.0, false]);

        echo "\n[E11] re-saving the order of the bound line moves nothing\n";

        // Before, the line's deduction on the bound combination was read as a
        // stale claim (the line names the gone one): given back, then deducted
        // again on every save.
        $movesBefore = $lineMoves($lineId);
        $ledgerBefore = $ledgerChecksum($item);

        InventoryBridge::syncOrderLines(orderId: $orderId, context: $ctx);

        $check('[E11] syncOrderLines writes no movement; the deduction stays on the bound combination', [
            $lineMoves($lineId),
            $ledgerChecksum($item),
            $unitHeld($item, $bound),
        ], [$movesBefore, $ledgerBefore, 3.0]);
    }
} catch (\Throwable $e) {
    $armFailed('E10/E11', $e);
} finally {
    $armClose();
}

// =============================================================================
// [E12] What the operator reads for each kind of refused line
// =============================================================================
echo "\n[E12] each kind of refused line reads as its own sentence; the obligation keeps the service's message\n";

try {
    $refusalReason = new \ReflectionMethod(InventoryEffectOutbox::class, 'refusalReason');
    $refusal = new InventoryLineUnresolvedException(command: 'reserve', lines: [
        ['line_id' => 7, 'item_id' => 3, 'combination_id' => 11, 'quantity' => 2.0, 'reason' => InventoryLineUnresolvedException::REASON_IDENTITY_GONE],
        ['line_id' => 8, 'item_id' => 4, 'combination_id' => 0, 'quantity' => 1.0, 'reason' => InventoryLineUnresolvedException::REASON_IDENTITY_GONE],
        ['line_id' => 9, 'item_id' => 5, 'combination_id' => 12, 'quantity' => 1.0, 'reason' => InventoryLineUnresolvedException::REASON_NOT_CURRENT],
        ['line_id' => 10, 'item_id' => 6, 'combination_id' => 0, 'quantity' => 1.0, 'reason' => InventoryLineUnresolvedException::REASON_NOT_CURRENT],
    ]);
    $sentences = [
        Text::sprintf('COM_ALFA_INVENTORY_LINE_UNRESOLVED', 7, 11),
        Text::sprintf('COM_ALFA_INVENTORY_LINE_UNRESOLVED_PARENT', 8, 4),
        Text::sprintf('COM_ALFA_INVENTORY_LINE_NOT_SELLABLE', 9, Text::sprintf('COM_ALFA_INVENTORY_LINE_UNIT_COMBINATION', 12, 5)),
        Text::sprintf('COM_ALFA_INVENTORY_LINE_NOT_SELLABLE', 10, Text::sprintf('COM_ALFA_INVENTORY_LINE_UNIT_ITEM', 6)),
    ];

    $check('[E12] a gone combination, a gone product and a combination or product that can no longer be sold: one sentence each, in line order',
        $refusalReason->invoke(null, $refusal), implode(' ', $sentences));
    $check('[E12] the four sentences are distinct resolved strings, none of them the service\'s English', [
        \count(array_unique($sentences)),
        array_values(array_filter($sentences, static fn (string $sentence): bool => str_contains($sentence, 'COM_ALFA_'))),
        str_contains($refusal->getMessage(), $sentences[0]),
    ], [4, [], false]);

    $deducting = $statusFor(StockPolicy::CLAIM_PHYSICAL);

    if ($deducting <= 0) {
        $skipped('[E12] no published deducting order status on this site');
    } else {
        $fx->begin();

        $item = $fx->item(columns: []);
        $gone = $fx->combination(itemId: $item, columns: []);
        $vanished = $fx->vanishedCombinationLine(itemId: $item, combinationId: $gone, quantity: 1, deducted: 0.0, placedTracked: true);
        $raisedKeys[] = InventoryEffectOutbox::orderNoticeKey(orderId: $vanished['order_id']);

        $drained = $moveOrder($vanished['order_id'], $deducting);
        $settled = $obligation('order_claim', $vanished['order_id']);
        $serviceText = (string) ($drained['refusals'][$vanished['order_id']] ?? '');

        $check('[E12] the refused obligation keeps the service\'s English as its last error; the operator reads the sentence', [
            $drained['refused'],
            str_starts_with($serviceText, 'Inventory: '),
            $settled['last_error'] ?? null,
            $drained['refusalReasons'][$vanished['order_id']] ?? null,
        ], [
            1,
            true,
            mb_substr($serviceText, 0, 500),
            Text::sprintf('COM_ALFA_INVENTORY_LINE_UNRESOLVED', $vanished['line_id'], $gone),
        ]);
    }
} catch (\Throwable $e) {
    $armFailed('E12', $e);
} finally {
    $armClose();
}

// =============================================================================
// [E13] A line whose identity stopped being current is retried, not refused
// =============================================================================
echo "\n[E13] the service's not_current refusal stays retryable and the next drain applies it; with a gone line it is refused\n";

try {
    $fx->begin();

    // A product with a current combination holding 3, an archived combination
    // kept for order history, and a line sold as a combination whose row is gone.
    $item = $fx->item(columns: []);
    $current = $fx->combination(itemId: $item, columns: ['manage_stock' => 1]);
    $archived = $fx->combination(itemId: $item, columns: ['manage_stock' => 1, 'state' => 2]);
    $gone = $fx->combination(itemId: $item, columns: ['manage_stock' => 1]);
    $fx->receive(itemId: $item, combinationId: $current, quantity: 3.0);
    $staged = $fx->vanishedCombinationLine(itemId: $item, combinationId: $gone, quantity: 1, deducted: 0.0, otherLines: [
        ['item_id' => $item, 'combination_id' => $archived, 'quantity' => 1],
    ], placedTracked: true);
    $goneLine = ['item_id' => $item, 'combination_id' => $gone, 'quantity' => 1.0, 'line_id' => $staged['line_id']];
    $archivedLine = ['item_id' => $item, 'combination_id' => $archived, 'quantity' => 1.0, 'line_id' => $staged['other_line_ids'][0]];

    // The service's own refusals of a reserve, as a drain meets them.
    $reserveLines = static fn (array $lines): ?\Throwable => $threw(static fn () => $k()->reserve(
        lines: $lines,
        sourceType: 'order',
        sourceId: $staged['order_id'],
        context: $ctx,
    ));
    $reasons = static fn (?\Throwable $e): array => $e instanceof InventoryLineUnresolvedException
        ? array_map(static fn (array $line): string => InventoryLineUnresolvedException::lineReason(line: $line), $e->lines)
        : [];
    $classify = new \ReflectionMethod(InventoryEffectOutbox::class, 'classify');
    $notCurrent = $reserveLines([$archivedLine]);
    $mixed = $reserveLines([$goneLine, $archivedLine]);

    $check('[E13] a reserve on the archived combination is refused as not_current, and that refusal is retryable', [
        $short($notCurrent),
        $reasons($notCurrent),
        $notCurrent === null ? null : $classify->invoke(null, $notCurrent),
    ], ['InventoryLineUnresolvedException', ['not_current'], InventoryEffectOutbox::STATUS_FAILED]);
    $check('[E13] with a line whose combination is gone in the same command, the refusal is refused', [
        $short($mixed),
        $reasons($mixed),
        $mixed === null ? null : $classify->invoke(null, $mixed),
    ], ['InventoryLineUnresolvedException', ['identity_gone', 'not_current'], InventoryEffectOutbox::STATUS_REFUSED]);

    $reserving = $statusFor(StockPolicy::CLAIM_RESERVATION);

    if ($reserving <= 0) {
        $skipped('[E13] no published reserving order status on this site');
    } else {
        if (!$notCurrent instanceof \Throwable) {
            throw new \RuntimeException('the not_current refusal was not raised, so its retry cannot be staged');
        }

        // An order of the archived and the current combination in a reserving
        // status, whose stock claim met that refusal on its first attempt: the
        // outbox's own claim and settle record the classification's verdict.
        $order = $fx->order(lines: [
            ['item_id' => $item, 'combination_id' => $archived, 'quantity' => 1],
            ['item_id' => $item, 'combination_id' => $current, 'quantity' => 1],
        ]);
        $orderId = $order['order_id'];
        [$historyLine, $currentLine] = $order['line_ids'];
        $db->setQuery(
            "UPDATE `{$p}alfa_orders` SET id_order_status = {$reserving}"
            . " WHERE id = {$orderId} AND customer_email = " . $db->quote($fx->customerEmail()),
        )->execute();
        InventoryEffectOutbox::enqueue(
            sourceType: 'order_claim',
            sourceId: $orderId,
            orderId: $orderId,
            payload: (string) $reserving,
            restate: true,
        );
        $rowId = (int) $scalar("SELECT id FROM `{$p}alfa_inventory_effect_outbox` WHERE source_type = 'order_claim' AND source_id = {$orderId}");
        $attempt = bin2hex(random_bytes(16));
        $claimed = (new \ReflectionMethod(InventoryEffectOutbox::class, 'claim'))
            ->invoke(null, $db, $rowId, $attempt, InventoryEffectOutbox::STALE_CLAIM_SECONDS);
        (new \ReflectionMethod(InventoryEffectOutbox::class, 'settle'))
            ->invoke(null, $db, $rowId, $attempt, $classify->invoke(null, $notCurrent), $notCurrent->getMessage(), (string) $reserving);
        $first = $obligation('order_claim', $orderId);

        $check('[E13] the first attempt settles failed, claimable again, keeping the service\'s message', [
            $claimed,
            $first['status'] ?? null,
            $first['attempts'] ?? null,
            $first['last_error'] ?? null,
        ], [true, InventoryEffectOutbox::STATUS_FAILED, 1, mb_substr($notCurrent->getMessage(), 0, 500)]);

        // A failed movement is claimable again once the first wait of the task engine's
        // ladder has passed since its last try: that try is moved back by the wait.
        $waitPassed($rowId);
        $drained = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $orderId, onlySourceType: 'order_claim');

        $check('[E13] the next drain claims it again and applies it, with no refusal and no error', [
            $drained['claimed'],
            $drained['applied'],
            $drained['refused'],
            $drained['errors'],
            $obligation('order_claim', $orderId)['status'] ?? null,
        ], [1, 1, 0, [], InventoryEffectOutbox::STATUS_APPLIED]);

        $check('[E13] nothing is held on the archived combination; the current line holds 1; no stock moved', [
            $lineHold($historyLine, $item, $archived),
            $lineHold($currentLine, $item, $current),
            $lineMoves($historyLine),
            $lineMoves($currentLine),
            $unitHeld($item, $current),
        ], [0.0, 1.0, [], [], 3.0]);
    }
} catch (\Throwable $e) {
    $armFailed('E13', $e);
} finally {
    $armClose();
}

/**
 * Whether every needle occurs in the code, each after the one before it.
 *
 * @param string   $code    Squashed code.
 * @param string[] $needles Squashed fragments, in the order they must occur.
 */
$inOrder = static function (string $code, array $needles): bool {
    $from = 0;

    foreach ($needles as $needle) {
        $at = strpos($code, $needle, $from);

        if ($at === false) {
            return false;
        }

        $from = $at + \strlen($needle);
    }

    return true;
};

// =============================================================================
// [E14] Placement records how each line was placed, before anything is claimed
// =============================================================================
echo "\n[E14] placing an order records, per line, whether its stock identity tracked stock, before anything is reserved\n";

try {
    $create = $squash($methodCode(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Order/OrderCreator.php', 'create'));

    $check('[E14] OrderCreator::create records the placement after inserting the lines and before the stock claim, outside its condition', $inOrder($create, [
        'self::insertLine(',
        'InventoryBridge::recordPlacement(orderId:$orderId,lineIds:$lineIds);',
        "if(\$draft['deduct_stock']??true){",
        'InventoryBridge::reserveOrder(',
    ]), true);

    $reserving = $creatableFor(StockPolicy::CLAIM_RESERVATION);
    $cancelling = $creatableFor(StockPolicy::CLAIM_NONE);

    if ($reserving <= 0) {
        $skipped('[E14] no published reserving order status a new order may be created into on this site');
    } else {
        $fx->begin();

        // One product that tracks stock and holds 5, one that tracks nothing.
        $tracked = $fx->item(columns: []);
        $untracked = $fx->item(columns: ['manage_stock' => 0]);
        $fx->receive(itemId: $tracked, combinationId: null, quantity: 5.0);

        $draft = static fn (int $statusId): array => [
            'source'          => 'admin',
            'id_order_status' => $statusId,
            'customer_name'   => InventoryFixtures::MARKER . ' ' . $token,
            'customer_email'  => $fx->customerEmail(),
            'lines'           => [
                [
                    'id_item'             => $tracked,
                    'id_combination'      => null,
                    'quantity'            => 2,
                    'name'                => json_encode(['en-GB' => InventoryFixtures::MARKER . ' ' . $token . ' E14 tracked']),
                    'total_price_tax_excl' => 0.0,
                    'total_price_tax_incl' => 0.0,
                ],
                [
                    'id_item'             => $untracked,
                    'id_combination'      => null,
                    'quantity'            => 1,
                    'name'                => json_encode(['en-GB' => InventoryFixtures::MARKER . ' ' . $token . ' E14 untracked']),
                    'total_price_tax_excl' => 0.0,
                    'total_price_tax_incl' => 0.0,
                ],
            ],
        ];

        // Placed through the order service, nested in the fixture transaction.
        $placed = OrderCreator::create(draft: $draft($reserving));
        [$trackedLine, $untrackedLine] = $placed->lineIds;

        $check('[E14] placed into a reserving status: one record per line under its order, tracked 1 and untracked 0', [
            (int) $placed->statusId,
            $placement($trackedLine),
            $placement($untrackedLine),
        ], [
            $reserving,
            [(int) $placed->orderId, $tracked, 0, 1],
            [(int) $placed->orderId, $untracked, 0, 0],
        ]);

        // The service reserves only a line that was a stock claim when placed,
        // so the tracked line's hold shows its record was written first.
        $check('[E14] the tracked line is reserved at placement, which needs its record to exist already; the untracked line holds nothing', [
            $lineHold($trackedLine, $tracked, 0),
            $lineHold($untrackedLine, $untracked, 0),
            $orderOperations((int) $placed->orderId, 'reserve'),
        ], [2.0, 0.0, 1]);

        if ($cancelling <= 0) {
            $skipped('[E14] no published cancellation status a new order may be created into on this site');
        } else {
            $landed = OrderCreator::create(draft: $draft($cancelling));
            [$trackedNone, $untrackedNone] = $landed->lineIds;

            $check('[E14] placed into a status that claims nothing: both lines are recorded all the same, and nothing is reserved', [
                (int) $landed->statusId,
                $placement($trackedNone),
                $placement($untrackedNone),
                $lineHold($trackedNone, $tracked, 0),
                $orderOperations((int) $landed->orderId, 'reserve'),
            ], [
                $cancelling,
                [(int) $landed->orderId, $tracked, 0, 1],
                [(int) $landed->orderId, $untracked, 0, 0],
                0.0,
                0,
            ]);
        }
    }
} catch (\Throwable $e) {
    $armFailed('E14', $e);
} finally {
    $armClose();
}

// =============================================================================
// [E15] A line placed while its unit tracked nothing is not reserved later
// =============================================================================
echo "\n[E15] in a reserving status, a line placed while its unit tracked nothing is not reserved once the unit tracks stock\n";

try {
    $reserving = $statusFor(StockPolicy::CLAIM_RESERVATION);

    if ($reserving <= 0) {
        $skipped('[E15] no published reserving order status on this site');
    } else {
        $fx->begin();

        // Sold while the product tracked nothing; by the time its order moves
        // to a reserving status the product tracks stock and holds 5.
        $item = $fx->item(columns: ['manage_stock' => 0]);
        $order = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 2]]);
        $lineId = $order['line_ids'][0];
        $fx->setManageStock(itemId: $item, combinationId: null, value: 1);
        $fx->receive(itemId: $item, combinationId: null, quantity: 5.0);
        $identity = $k()->lineIdentities(lines: [[
            'line_id' => $lineId,
            'item_id' => $item,
            'combination_id' => null,
        ]], current: false)[$lineId] ?? [];

        $check('[E15] precondition: the line was placed untracked; its product is a current unit that tracks stock and holds 5; the service reads the line as not reservable', [
            $placement($lineId),
            $identity['role'] ?? null,
            isset($identity['placed_tracked']) ? (bool) $identity['placed_tracked'] : null,
            isset($identity['reservable']) ? (bool) $identity['reservable'] : null,
            $unitHeld($item, 0),
        ], [[$order['order_id'], $item, 0, 0], InventoryService::ROLE_CURRENT, false, false, 5.0]);

        $drained = $moveOrder($order['order_id'], $reserving);

        $check('[E15] the order\'s stock claim is applied with no refusal and no error', [
            $drained['claimed'],
            $drained['applied'],
            $drained['refused'],
            $drained['errors'],
            $obligation('order_claim', $order['order_id'])['status'] ?? null,
        ], [1, 1, 0, [], 'applied']);

        $check('[E15] nothing is reserved for the line and the order wrote no reserve operation; no stock moved', [
            $lineHold($lineId, $item, 0),
            $orderOperations($order['order_id'], 'reserve'),
            $lineMoves($lineId),
            $unitHeld($item, 0),
        ], [0.0, 0, [], 5.0]);

        // Control: a line placed while its product tracked stock is reserved by
        // the same move.
        $control = $fx->item(columns: []);
        $fx->receive(itemId: $control, combinationId: null, quantity: 3.0);
        $controlOrder = $fx->order(lines: [['item_id' => $control, 'combination_id' => null, 'quantity' => 1]]);
        $controlLine = $controlOrder['line_ids'][0];
        $controlDrained = $moveOrder($controlOrder['order_id'], $reserving);

        $check('[E15] control: a line placed tracked holds 1 after the same move, through one reserve operation', [
            $placement($controlLine),
            $controlDrained['applied'],
            $lineHold($controlLine, $control, 0),
            $orderOperations($controlOrder['order_id'], 'reserve'),
        ], [[$controlOrder['order_id'], $control, 0, 1], 1, 1.0, 1]);
    }
} catch (\Throwable $e) {
    $armFailed('E15', $e);
} finally {
    $armClose();
}

// =============================================================================
// [E16] An order line's placement record goes with the line, by the database
// =============================================================================
echo "\n[E16] deleting an order line or an order removes the placement records with the lines; the database refuses a record for a line that does not exist\n";

try {
    $orderModelFile = JPATH_ADMINISTRATOR . '/components/com_alfa/src/Model/OrderModel.php';
    $bridgeFile = JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Order/InventoryBridge.php';

    // No code removes a record: the foreign key on its order line does, so a
    // line deleted by any path takes its record with it.
    $check(label: '[E16] neither the order model nor the order bridge names a placement removal (comments stripped)', got: [
        str_contains(haystack: $squash(code: SourceFile::code(path: $orderModelFile)), needle: 'forgetPlacement'),
        str_contains(haystack: $squash(code: SourceFile::code(path: $bridgeFile)), needle: 'forgetPlacement'),
        $methodCode(path: $bridgeFile, method: 'forgetPlacement'),
    ], want: [false, false, null]);

    $cancelling = $statusFor(StockPolicy::CLAIM_NONE);

    if ($cancelling <= 0) {
        $skipped('[E16] no published cancellation status on this site');
    } elseif ($superId <= 0) {
        $skipped('[E16] the site has no unblocked Super User to delete an order');
    } else {
        $fx->begin();

        // A product that tracks nothing, and orders in a cancellation status:
        // the models' own reconciliation of what remains has nothing to move.
        // Each order names the shop's currency, as a placed order does: the
        // order model edits no order that names none.
        $item = $fx->item(columns: ['manage_stock' => 0]);
        $edited = $fx->order(lines: [
            ['item_id' => $item, 'combination_id' => null, 'quantity' => 1],
            ['item_id' => $item, 'combination_id' => null, 'quantity' => 1],
        ]);
        $removed = $fx->order(lines: [
            ['item_id' => $item, 'combination_id' => null, 'quantity' => 1],
            ['item_id' => $item, 'combination_id' => null, 'quantity' => 2],
        ]);
        $bystander = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1]]);

        foreach ([$edited['order_id'], $removed['order_id'], $bystander['order_id']] as $orderId) {
            $db->setQuery(
                "UPDATE `{$p}alfa_orders` SET id_order_status = {$cancelling}"
                . " WHERE id = {$orderId} AND customer_email = " . $db->quote($fx->customerEmail()),
            )->execute();
            $stateCurrency(orderId: $orderId);
        }

        [$goneLine, $keptLine] = $edited['line_ids'];
        $bystanderLine = $bystander['line_ids'][0];

        $check('[E16] precondition: every line of the three orders has its placement record',
            $placementCount([...$edited['line_ids'], ...$removed['line_ids'], $bystanderLine]), 5);

        $orderModel = static fn () => $app->bootComponent('com_alfa')->getMVCFactory()
            ->createModel('Order', 'Administrator', ['ignore_request' => true]);

        $app->getMessageQueue(true);
        $lineDeleted = (bool) $orderModel()->deleteOrderItem(id: $goneLine, orderId: $edited['order_id']);
        $app->getMessageQueue(true);

        $check('[E16] deleteOrderItem removes the line and its placement record; the order\'s other line and the other orders keep theirs', [
            $lineDeleted,
            (int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id = {$goneLine}"),
            $placement($goneLine),
            $placement($keptLine),
            $placementCount([...$removed['line_ids'], $bystanderLine]),
        ], [true, 0, null, [$edited['order_id'], $item, 0, 0], 3]);

        // A record naming the line just deleted: the database refuses it, and the
        // failed statement leaves the arm's transaction usable.
        $orphanRow = (object) [
            'order_item_id'  => $goneLine,
            'order_id'       => $edited['order_id'],
            'item_id'        => $item,
            'combination_id' => 0,
            'tracked'        => 0,
            'created'        => Factory::getDate(time: 'now', tzOffset: 'UTC')->toSql(),
            'created_by'     => 0,
        ];
        $orphanRefusal = null;

        try {
            $db->insertObject(table: '#__alfa_inventory_line_provenance', object: $orphanRow, key: 'id');
        } catch (\Throwable $orphanError) {
            $orphanRefusal = $orphanError;
        }

        $check(label: '[E16] a placement record for an order line that no longer exists is refused by the database\'s foreign key, and none is written', got: [
            $orphanRefusal !== null
                && ((int) $orphanRefusal->getCode() === 1452 || stripos(haystack: $orphanRefusal->getMessage(), needle: 'foreign key') !== false),
            $placement(lineId: $goneLine),
        ], want: [true, null]);

        $pks = [$removed['order_id']];
        $orderDeleted = (bool) $orderModel()->delete($pks);
        $app->getMessageQueue(true);

        $check('[E16] OrderModel::delete removes the order and the placement records of all its lines; the other orders keep theirs', [
            $orderDeleted,
            (int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE id = {$removed['order_id']}"),
            (int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_inventory_line_provenance` WHERE order_id = {$removed['order_id']}"),
            $placementCount($removed['line_ids']),
            $placement($keptLine),
            $placement($bystanderLine),
        ], [true, 0, 0, 0, [$edited['order_id'], $item, 0, 0], [$bystander['order_id'], $item, 0, 0]]);
    }
} catch (\Throwable $e) {
    $armFailed('E16', $e);
} finally {
    $armClose();
}

// ── the order-line editor, driven as the popup and the REST line verbs drive it ─

/**
 * Inside the fixture transaction: an order of this run placed through the order
 * service into the given status, with one line of a product that tracks
 * nothing, so the order-line editor has an order to add lines to and the
 * order's stock reconciliation has nothing of that line to move.
 *
 * @param int $statusId A status a new order may be created into.
 *
 * @return int The order id.
 */
$editableOrder = static function (int $statusId) use ($fx, $token): int {
    $filler = $fx->item(columns: ['manage_stock' => 0]);
    $placed = OrderCreator::create(draft: [
        'source'          => 'admin',
        'id_order_status' => $statusId,
        'customer_name'   => InventoryFixtures::MARKER . ' ' . $token,
        'customer_email'  => $fx->customerEmail(),
        'lines'           => [[
            'id_item'             => $filler,
            'id_combination'      => null,
            'quantity'            => 1,
            'name'                => json_encode(value: ['en-GB' => InventoryFixtures::MARKER . ' ' . $token . ' editor order']),
            'total_price_tax_excl' => 0.0,
            'total_price_tax_incl' => 0.0,
        ]],
    ]);

    return (int) $placed->orderId;
};

/**
 * Inside the fixture transaction: a priced product in a category of its own
 * whose variant dimension is a choice field, with one combination per label
 * linked to its value, so the order-line editor resolves and prices each
 * combination, from a posted selection or named alone.
 *
 * @param string[] $labels  One value label per combination, in order.
 * @param array[]  $columns Column overrides per combination, in the same order.
 *
 * @return array{item: int, field: int, combinations: int[], values: int[]}
 */
$variantProduct = static function (array $labels, array $columns) use ($fx): array {
    $category = $fx->category(state: 0);
    $dimension = $fx->choiceField(values: $labels, categoryId: $category);
    $item = $fx->item(columns: ['id_category_default' => $category]);
    $combinations = [];
    $values = [];

    foreach (array_values(array: $labels) as $index => $label) {
        $combination = $fx->combination(itemId: $item, columns: $columns[$index] ?? []);
        $fx->linkValues(combinationId: $combination, valueIds: [$dimension['values'][$label]]);
        $combinations[] = $combination;
        $values[] = (int) $dimension['values'][$label];
    }

    $fx->price(itemId: $item, combinationId: null, value: 10.0);

    return ['item' => $item, 'field' => (int) $dimension['field_id'], 'combinations' => $combinations, 'values' => $values];
};

/**
 * Save one order line through the order model, as the popup and the REST line
 * verbs do, from a fresh model and fresh catalogue reads, and read back what
 * each caller is told: the model's own error (what a REST line verb returns) and
 * the errors queued for the admin page.
 *
 * @param array                   $data          id (0 = new), id_order, id_item, quantity; id_combination for a new line.
 * @param CustomPriceCommand|null $price         Leave (null), Set or Clear.
 * @param array|null              $configuration A posted selection, or null for none.
 *
 * @return array{saved: bool, line: int, error: string, queue: string[]}
 */
$saveLine = static function (array $data, ?CustomPriceCommand $price = null, ?array $configuration = null) use ($app): array {
    ItemFieldsHelper::clearCache();
    $app->getMessageQueue(clear: true);

    $model = $app->bootComponent(component: 'com_alfa')->getMVCFactory()
        ->createModel(name: 'Order', prefix: 'Administrator', config: ['ignore_request' => true]);
    $saved = (bool) $model->saveOrderItem(data: $data, price: $price, configuration: $configuration);
    $queued = [];

    foreach ($app->getMessageQueue(clear: true) as $message) {
        if (($message['type'] ?? '') === 'error') {
            $queued[] = (string) $message['message'];
        }
    }

    return [
        'saved' => $saved,
        'line'  => (int) ($data['id'] ?? 0),
        'error' => (string) ($model->getError() ?: ''),
        'queue' => $queued,
    ];
};

/**
 * What an order of this run carries: its lines, their placement records, and
 * the reservations (with what they still hold), operations and movements its
 * stock claims wrote.
 *
 * @param int $orderId The order.
 *
 * @return array<string, int|float>
 */
$orderFootprint = static function (int $orderId) use ($scalar, $p, $db): array {
    $claims = "source_type = 'order' AND source_id = {$orderId}";

    return [
        'lines'        => (int) $scalar(sql: "SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}"),
        'placements'   => (int) $scalar(sql: "SELECT COUNT(*) FROM `{$p}alfa_inventory_line_provenance` WHERE order_id = {$orderId}"),
        'reservations' => (int) $scalar(sql: "SELECT COUNT(*) FROM `{$p}alfa_inventory_reservations` WHERE {$claims}"),
        'held'         => round(num: (float) $scalar(
            sql: "SELECT COALESCE(SUM(quantity - fulfilled_quantity - released_quantity), 0) FROM `{$p}alfa_inventory_reservations`"
                . " WHERE {$claims} AND state = " . $db->quote(text: InventoryService::STATE_ACTIVE),
        ), precision: 4),
        'operations'   => (int) $scalar(sql: "SELECT COUNT(*) FROM `{$p}alfa_inventory_operations` WHERE {$claims}"),
        'movements'    => (int) $scalar(sql: "SELECT COUNT(*) FROM `{$p}alfa_inventory_movements` WHERE {$claims}"),
    ];
};

// =============================================================================
// [E17] The order-line editor judges a claim first and places what it writes
// =============================================================================
echo "\n[E17] the order-line editor judges a new stock claim before anything is written, and places a new or moved line before the order's stock claims are reconciled\n";

try {
    $saveOrderItemCode = $squash(code: $methodCode(
        path: JPATH_ADMINISTRATOR . '/components/com_alfa/src/Model/OrderModel.php',
        method: 'saveOrderItem',
    ));

    // A line with no placement record and no stock history of its own is read
    // as no stock claim: without the record, a line added to an order (a manual
    // order gets every line this way) or moved to another identity would never
    // be reserved or deducted. The claim is judged once the line's own checks
    // have passed, before a payload file is materialised or a row is written.
    // That first judgement takes no lock on the identity: the stock commands
    // of the save that follows lock the same rows exclusively.
    $check(label: '[E17] saveOrderItem judges the claim (a new, moved or raised line, a raised one against the tracking it was placed with) after the line\'s plan and its nothing-changed return, before any payload is materialised or its transaction opens, with no lock on the identity', got: $inOrder(code: $saveOrderItemCode, needles: [
        '$plan=$this->planOrderItemLine(',
        "if(\$plan['columns']===[]){",
        "\$claims=\$isNew||\$plan['combinationChanged']||\$plan['quantity']>(int)\$plan['oldRow']->quantity;",
        "\$keepsPlacement=!\$isNew&&!\$plan['combinationChanged'];",
        'InventoryBridge::claimRefusal(',
        'keepsPlacement:$keepsPlacement,beforeCommit:false,);',
        'ItemConfigurationHelper::preparePayloads(',
        '$db->transactionStart(true);',
    ]), want: true);

    // The first judgement reads the identity before the transaction opens; a
    // change the save's own transaction makes to it (a listener acting on a
    // stock event), or one another transaction committed meanwhile, is caught
    // by the second, the transaction's last statement, which reads the
    // identity as last committed under shared locks; the whole save rolls back.
    $check(label: '[E17] saveOrderItem judges the same claim again as the last statement before its commit, on the identity as last committed, and a refusal there rolls the whole save back', got: $inOrder(code: $saveOrderItemCode, needles: [
        'InventoryBridge::syncOrderLines(',
        '$this->logOrderItemWrite(',
        "\$refusal=\$claims?InventoryBridge::claimRefusal(lineId:\$lineId,itemId:\$plan['itemId'],combinationId:\$claimedCombinationId,keepsPlacement:\$keepsPlacement,beforeCommit:true,):null;",
        // Re-authored 2026-10-08 (release unit ATOMICITY): the refusal and the commit close the level through TransactionState.
        'if($refusal!==null){TransactionState::rollBackLevel($db);$this->refuseOrderItem(message:$refusal);returnfalse;}TransactionState::commitLevel($db);',
    ]), want: true);
    $check(label: '[E17] saveOrderItem records the placement of a new or moved line after writing it, before freezing its configuration and reconciling the order\'s stock claims', got: $inOrder(code: $saveOrderItemCode, needles: [
        "\$db->insertObject('#__alfa_order_items',",
        "\$db->updateObject('#__alfa_order_items',",
        "if(\$isNew||\$plan['combinationChanged']){InventoryBridge::recordPlacement(orderId:\$orderId,lineIds:[\$lineId]);}",
        'ItemFieldsSnapshot::freezeSelection(',
        'InventoryBridge::syncOrderLines(',
    ]), want: true);

    $reserving = $creatableFor(claim: StockPolicy::CLAIM_RESERVATION);

    if ($reserving <= 0) {
        $skipped(reason: '[E17] no published reserving order status a new order may be created into on this site');
    } else {
        $fx->begin();

        // A tracked product with two current combinations holding 5 each, and an
        // order of this run in a reserving status.
        $product = $variantProduct(labels: ['E17 first', 'E17 other'], columns: [['manage_stock' => 1], ['manage_stock' => 1]]);
        [$first, $other] = $product['combinations'];
        $fx->receive(itemId: $product['item'], combinationId: $first, quantity: 5.0);
        $fx->receive(itemId: $product['item'], combinationId: $other, quantity: 5.0);
        $orderId = $editableOrder(statusId: $reserving);

        // Added as a REST line verb adds it: the combination named alone.
        $added = $saveLine(data: ['id' => 0, 'id_order' => $orderId, 'id_item' => $product['item'], 'id_combination' => $first, 'quantity' => 2]);
        $lineId = $added['line'];

        $check(label: '[E17] a new line on a tracked current combination is saved with its placement record (tracked) and holds its quantity there, which only that record makes it eligible for', got: [
            $added['saved'],
            $added['error'],
            $placement(lineId: $lineId),
            $lineHold(lineId: $lineId, itemId: $product['item'], combinationId: $first),
        ], want: [true, '', [$orderId, $product['item'], $first, 1], 2.0]);

        $raised = $saveLine(data: ['id' => $lineId, 'id_order' => $orderId, 'id_item' => $product['item'], 'quantity' => 3]);

        $check(label: '[E17] raising it on its current combination is saved, keeps its placement record and holds the new quantity', got: [
            $raised['saved'],
            $raised['error'],
            $placement(lineId: $lineId),
            $lineHold(lineId: $lineId, itemId: $product['item'], combinationId: $first),
        ], want: [true, '', [$orderId, $product['item'], $first, 1], 3.0]);

        // Moved as the popup moves it: another selection, repriced from the catalogue.
        $moved = $saveLine(
            data: ['id' => $lineId, 'id_order' => $orderId, 'id_item' => $product['item'], 'quantity' => 3],
            price: CustomPriceCommand::clear(),
            configuration: ['selection' => [$product['field'] => $product['values'][1]], 'optionValueIds' => [], 'payloads' => []],
        );

        $check(label: '[E17] moving it onto the other current combination is saved, places it there and moves its hold with it', got: [
            $moved['saved'],
            $moved['error'],
            (int) $scalar(sql: "SELECT COALESCE(id_combination, 0) FROM `{$p}alfa_order_items` WHERE id = {$lineId}"),
            $placement(lineId: $lineId),
            $lineHold(lineId: $lineId, itemId: $product['item'], combinationId: $first),
            $lineHold(lineId: $lineId, itemId: $product['item'], combinationId: $other),
        ], want: [true, '', $other, [$orderId, $product['item'], $other, 1], 0.0, 3.0]);

        // Re-staged 2026-10-08 (the kernel's after-commit envelope). A listener of the
        // reservation is told only once the outermost transaction commits, never
        // inside the save's own: here that is the arm's fixture transaction, which is
        // never committed, so the listener is not run and the save stands.
        $heardInside = false;
        $hearOnReserve = static function () use (&$heardInside): void {
            $heardInside = true;
        };
        $app->getDispatcher()->addListener(eventName: 'onInventoryReserved', callback: $hearOnReserve);

        try {
            $quiet = $saveLine(data: ['id' => 0, 'id_order' => $orderId, 'id_item' => $product['item'], 'id_combination' => $first, 'quantity' => 1]);
        } finally {
            $app->getDispatcher()->removeListener(eventName: 'onInventoryReserved', listener: $hearOnReserve);
        }

        $check(label: '[E17] a listener of the reservation is not run inside the save\'s own transaction: the new line is saved and nothing acts on it before the outermost commit', got: [
            $heardInside,
            $quiet['saved'],
            $quiet['error'],
        ], want: [false, true, '']);

        // A new line on the first combination, which is removed inside the save's own
        // transaction after the first judgement passed: by a listener of the
        // reservation's BEFORE event, which still runs inside it.
        $removed = false;
        $removeBeforeReserve = static function () use (&$removed, $fx, $first): void {
            if (!$removed) {
                $removed = true;
                $fx->dropCombinationRow(combinationId: $first);
            }
        };
        $before = $orderFootprint(orderId: $orderId);
        $app->getDispatcher()->addListener(eventName: 'onInventoryBeforeReserve', callback: $removeBeforeReserve);

        try {
            $late = $saveLine(data: ['id' => 0, 'id_order' => $orderId, 'id_item' => $product['item'], 'id_combination' => $first, 'quantity' => 1]);
        } finally {
            $app->getDispatcher()->removeListener(eventName: 'onInventoryBeforeReserve', listener: $removeBeforeReserve);
        }

        $check(label: '[E17] a new line whose combination is removed inside the save\'s own transaction is refused, and the whole save rolls back, the removal with it', got: [
            $removed,
            $late['saved'],
            str_starts_with($late['error'], Text::sprintf('COM_ALFA_ORDER_ITEM_INSERT_ERROR', 'Inventory: reserve refused and nothing was moved.')),
            $orderFootprint(orderId: $orderId),
            (int) $scalar(sql: "SELECT COUNT(*) FROM `{$p}alfa_item_combinations` WHERE id = {$first}"),
        ], want: [true, false, true, $before, 1]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E17', e: $e);
} finally {
    $armClose();
}

// =============================================================================
// [E18] The order-line editor takes a new stock claim only on a current unit
// =============================================================================
echo "\n[E18] a new line, a larger quantity or a moved line is refused on an identity kept only for order history or gone, and writes nothing; the line's own checks come first; a larger quantity keeps the stock tracking the line was placed with\n";

try {
    $reserving = $creatableFor(claim: StockPolicy::CLAIM_RESERVATION);

    if ($reserving <= 0) {
        $skipped(reason: '[E18] no published reserving order status a new order may be created into on this site');
    } else {
        $fx->begin();

        // The editor's refusal of a claim on an identity kept only for order
        // history, naming it, and of one on an identity that no longer exists.
        $notCurrent = static fn (int $itemId, int $combinationId): string => Text::sprintf(
            'COM_ALFA_ORDER_ITEM_REFUSED_NOT_CURRENT',
            InventoryUnitException::labelFor(itemId: $itemId, combinationId: $combinationId),
        );
        $gone = Text::_('COM_ALFA_ORDER_ITEM_REFUSED_IDENTITY_GONE');
        $lineQuantity = static fn (int $lineId): int => (int) $scalar(sql: "SELECT quantity FROM `{$p}alfa_order_items` WHERE id = {$lineId}");
        $lineCombination = static fn (int $lineId): int => (int) $scalar(
            sql: "SELECT COALESCE(id_combination, 0) FROM `{$p}alfa_order_items` WHERE id = {$lineId}",
        );

        $orderId = $editableOrder(statusId: $reserving);

        // The product itself, beside a current combination that is unpublished,
        // so the editor offers no combination and plans the line on the product.
        $parent = $fx->item(columns: []);
        $fx->combination(itemId: $parent, columns: ['state' => 0, 'manage_stock' => 1]);
        $fx->price(itemId: $parent, combinationId: null, value: 10.0);
        $before = $orderFootprint(orderId: $orderId);
        $onParent = $saveLine(data: ['id' => 0, 'id_order' => $orderId, 'id_item' => $parent, 'quantity' => 1]);

        $check(label: '[E18] a new line on the product itself, which has a current combination, is refused naming it, and writes nothing', got: [
            $onParent['saved'],
            $onParent['error'],
            $orderFootprint(orderId: $orderId),
        ], want: [false, $notCurrent(itemId: $parent, combinationId: 0), $before]);

        // A plain product, archived.
        $archived = $fx->item(columns: []);
        $fx->price(itemId: $archived, combinationId: null, value: 10.0);
        $fx->archiveItem(itemId: $archived);
        $before = $orderFootprint(orderId: $orderId);
        $onArchived = $saveLine(data: ['id' => 0, 'id_order' => $orderId, 'id_item' => $archived, 'quantity' => 1]);

        $check(label: '[E18] a new line on an archived product is refused naming it, and writes nothing', got: [
            $onArchived['saved'],
            $onArchived['error'],
            $orderFootprint(orderId: $orderId),
        ], want: [false, $notCurrent(itemId: $archived, combinationId: 0), $before]);

        // A product with a current combination holding 3 and an archived one.
        $variants = $variantProduct(
            labels: ['E18 current', 'E18 archived'],
            columns: [['manage_stock' => 1], ['manage_stock' => 1, 'state' => 2]],
        );
        [$current, $archivedCombination] = $variants['combinations'];
        $fx->receive(itemId: $variants['item'], combinationId: $current, quantity: 3.0);
        $before = $orderFootprint(orderId: $orderId);
        $onArchivedCombination = $saveLine(data: [
            'id' => 0, 'id_order' => $orderId, 'id_item' => $variants['item'], 'id_combination' => $archivedCombination, 'quantity' => 1,
        ]);

        $check(label: '[E18] a new line on an archived combination meets the line\'s own check first (the editor does not offer it) and writes nothing; the claim itself is refused naming it', got: [
            $onArchivedCombination['saved'],
            $onArchivedCombination['error'],
            $orderFootprint(orderId: $orderId),
            InventoryBridge::claimRefusal(lineId: 0, itemId: $variants['item'], combinationId: $archivedCombination, keepsPlacement: false, beforeCommit: false),
        ], want: [
            false,
            Text::sprintf('COM_ALFA_ORDER_ITEM_ERROR_COMBINATION_NOT_OF_ITEM', $archivedCombination),
            $before,
            $notCurrent(itemId: $variants['item'], combinationId: $archivedCombination),
        ]);

        // A combination of the same product whose row was deleted.
        $vanished = $fx->combination(itemId: $variants['item'], columns: ['manage_stock' => 1]);
        $fx->dropCombinationRow(combinationId: $vanished);
        $before = $orderFootprint(orderId: $orderId);
        $onVanished = $saveLine(data: [
            'id' => 0, 'id_order' => $orderId, 'id_item' => $variants['item'], 'id_combination' => $vanished, 'quantity' => 1,
        ]);

        $check(label: '[E18] a new line on a deleted combination meets the line\'s own check first and writes nothing; the claim itself is refused as gone', got: [
            $onVanished['saved'],
            $onVanished['error'],
            $orderFootprint(orderId: $orderId),
            InventoryBridge::claimRefusal(lineId: 0, itemId: $variants['item'], combinationId: $vanished, keepsPlacement: false, beforeCommit: false),
        ], want: [false, Text::sprintf('COM_ALFA_ORDER_ITEM_ERROR_COMBINATION_NOT_OF_ITEM', $vanished), $before, $gone]);

        // A line on the current combination, then a posted selection of the
        // archived one's value.
        $onCurrent = $saveLine(data: [
            'id' => 0, 'id_order' => $orderId, 'id_item' => $variants['item'], 'id_combination' => $current, 'quantity' => 1,
        ]);
        $before = $orderFootprint(orderId: $orderId);
        $toArchived = $saveLine(
            data: ['id' => $onCurrent['line'], 'id_order' => $orderId, 'id_item' => $variants['item'], 'quantity' => 1],
            price: CustomPriceCommand::clear(),
            configuration: ['selection' => [$variants['field'] => $variants['values'][1]], 'optionValueIds' => [], 'payloads' => []],
        );

        $check(label: '[E18] moving a line onto an archived combination meets the line\'s own check first (a choice left out) and writes nothing', got: [
            $onCurrent['saved'],
            $toArchived['saved'],
            $toArchived['error'],
            $lineCombination(lineId: $onCurrent['line']),
            $placement(lineId: $onCurrent['line']),
            $orderFootprint(orderId: $orderId),
        ], want: [true, false, Text::_('COM_ALFA_ORDER_ITEM_ERROR_CHOOSE_OPTIONS'), $current, [$orderId, $variants['item'], $current, 1], $before]);

        // A line sold on a plain product holding 5, which then gains a current
        // combination: the line's identity is kept only for order history.
        $legacy = $fx->item(columns: []);
        $fx->price(itemId: $legacy, combinationId: null, value: 10.0);
        $fx->receive(itemId: $legacy, combinationId: null, quantity: 5.0);
        $sold = $saveLine(data: ['id' => 0, 'id_order' => $orderId, 'id_item' => $legacy, 'quantity' => 2]);
        $fx->combination(itemId: $legacy, columns: ['state' => 0, 'manage_stock' => 1]);
        $before = $orderFootprint(orderId: $orderId);
        $raisedLegacy = $saveLine(data: ['id' => $sold['line'], 'id_order' => $orderId, 'id_item' => $legacy, 'quantity' => 3]);

        $check(label: '[E18] raising a line sold on the product before it had combinations is refused naming the product, and writes nothing', got: [
            $sold['saved'],
            $raisedLegacy['saved'],
            $raisedLegacy['error'],
            $lineQuantity(lineId: $sold['line']),
            $orderFootprint(orderId: $orderId),
        ], want: [true, false, $notCurrent(itemId: $legacy, combinationId: 0), 2, $before]);

        $unreadable = $saveLine(data: ['id' => $sold['line'], 'id_order' => $orderId, 'id_item' => $legacy, 'quantity' => 'abc']);

        $check(label: '[E18] an unreadable quantity on that line meets the line\'s own check, not the claim\'s', got: [
            $unreadable['saved'],
            $unreadable['error'],
        ], want: [false, Text::_('COM_ALFA_ORDER_ITEM_ERROR_QUANTITY_INVALID')]);

        $lowered = $saveLine(data: ['id' => $sold['line'], 'id_order' => $orderId, 'id_item' => $legacy, 'quantity' => 1]);
        $repriced = $saveLine(
            data: ['id' => $sold['line'], 'id_order' => $orderId, 'id_item' => $legacy, 'quantity' => 1],
            price: CustomPriceCommand::set(amount: '12.00'),
        );

        $check(label: '[E18] lowering that line, then setting its price at the same quantity, are both saved', got: [
            $lowered['saved'],
            $lowered['error'],
            $repriced['saved'],
            $repriced['error'],
            $lineQuantity(lineId: $sold['line']),
        ], want: [true, '', true, '', 1]);

        // A line sold as a combination that tracks nothing, whose row was then
        // deleted; on an order of its own, whose reconciliation it would refuse.
        $goneOrder = $editableOrder(statusId: $reserving);
        $goneProduct = $variantProduct(
            labels: ['E18 sold', 'E18 kept', 'E18 bound'],
            columns: [['manage_stock' => 0], ['manage_stock' => 0], ['manage_stock' => 0, 'state' => 2]],
        );
        [$soldCombination, , $boundCombination] = $goneProduct['combinations'];
        $goneLine = $saveLine(data: [
            'id' => 0, 'id_order' => $goneOrder, 'id_item' => $goneProduct['item'], 'id_combination' => $soldCombination, 'quantity' => 2,
        ]);
        $fx->dropCombinationRow(combinationId: $soldCombination);
        $before = $orderFootprint(orderId: $goneOrder);
        $raisedGone = $saveLine(data: ['id' => $goneLine['line'], 'id_order' => $goneOrder, 'id_item' => $goneProduct['item'], 'quantity' => 3]);

        $check(label: '[E18] raising a line whose combination was deleted is refused as gone, and writes nothing', got: [
            $goneLine['saved'],
            $raisedGone['saved'],
            $raisedGone['error'],
            $lineQuantity(lineId: $goneLine['line']),
            $orderFootprint(orderId: $goneOrder),
        ], want: [true, false, $gone, 2, $before]);

        // The same line bound by an operator resolution to the product's archived
        // combination: it acts there, so a larger quantity is refused naming
        // that combination, not the deleted one the line names.
        if ($ctx->userId <= 0) {
            $skipped(reason: '[E18] the site has no unblocked Super User to record a resolution');
        } else {
            $k()->resolveLine(
                orderItemId: $goneLine['line'],
                action: InventoryService::RESOLVE_BIND_UNIT,
                resolvedCombinationId: $boundCombination,
                reason: InventoryFixtures::MARKER . ' ' . $token . ' E18 bind',
                supersedes: null,
                context: $ctx,
            );
            $boundRefusal = $notCurrent(itemId: $goneProduct['item'], combinationId: $boundCombination);
            $before = $orderFootprint(orderId: $goneOrder);
            $raisedBound = $saveLine(data: ['id' => $goneLine['line'], 'id_order' => $goneOrder, 'id_item' => $goneProduct['item'], 'quantity' => 3]);

            $check(label: '[E18] raising a line bound by a resolution to an archived combination is refused naming the combination it acts on, and writes nothing', got: [
                InventoryBridge::claimRefusal(
                    lineId: $goneLine['line'],
                    itemId: $goneProduct['item'],
                    combinationId: $soldCombination,
                    keepsPlacement: true,
                    beforeCommit: false,
                ),
                $raisedBound['saved'],
                $raisedBound['error'],
                $lineQuantity(lineId: $goneLine['line']),
                $orderFootprint(orderId: $goneOrder),
            ], want: [$boundRefusal, false, $boundRefusal, 2, $before]);
        }

        // A line on a combination that tracks nothing, of a product then
        // archived, on an order of its own; the other combination's value is
        // named with markup, so the escaping is visible.
        $retiredOrder = $editableOrder(statusId: $reserving);
        $retired = $variantProduct(
            labels: ['E18 first', 'E18 <i>second</i> & co'],
            columns: [['manage_stock' => 0], ['manage_stock' => 0]],
        );
        [$retiredFirst, $retiredSecond] = $retired['combinations'];
        $retiredLine = $saveLine(data: [
            'id' => 0, 'id_order' => $retiredOrder, 'id_item' => $retired['item'], 'id_combination' => $retiredFirst, 'quantity' => 1,
        ]);
        $fx->archiveItem(itemId: $retired['item']);
        $before = $orderFootprint(orderId: $retiredOrder);
        $movedRetired = $saveLine(
            data: ['id' => $retiredLine['line'], 'id_order' => $retiredOrder, 'id_item' => $retired['item'], 'quantity' => 1],
            price: CustomPriceCommand::clear(),
            configuration: ['selection' => [$retired['field'] => $retired['values'][1]], 'optionValueIds' => [], 'payloads' => []],
        );
        $retiredRefusal = $notCurrent(itemId: $retired['item'], combinationId: $retiredSecond);

        $check(label: '[E18] moving a line of an archived product onto its other combination is refused naming it, and writes nothing', got: [
            $retiredLine['saved'],
            $movedRetired['saved'],
            $movedRetired['error'],
            $lineCombination(lineId: $retiredLine['line']),
            $placement(lineId: $retiredLine['line']),
            $orderFootprint(orderId: $retiredOrder),
        ], want: [true, false, $retiredRefusal, $retiredFirst, [$retiredOrder, $retired['item'], $retiredFirst, 0], $before]);

        $check(label: '[E18] a REST line verb reads that refusal raw, and the admin queue carries it escaped once', got: [
            str_contains(haystack: $movedRetired['error'], needle: '<i>second</i> & co'),
            $movedRetired['queue'],
        ], want: [true, [htmlspecialchars(string: $retiredRefusal, flags: ENT_QUOTES, encoding: 'UTF-8')]]);

        // A product with a combination that tracks nothing and a tracked one
        // holding 4, one line sold on each. A line keeps the stock tracking it
        // was placed with, and so would more of it: once the first combination
        // tracks stock (flipped on the row as the harness models a switch, then
        // given 4), a larger quantity of its line would take that stock with no
        // reservation or deduction.
        $placedOrder = $editableOrder(statusId: $reserving);
        $switched = $variantProduct(
            labels: ['E18 untracked then', 'E18 tracked then'],
            columns: [['manage_stock' => 0], ['manage_stock' => 1]],
        );
        [$untrackedThen, $trackedThen] = $switched['combinations'];
        $fx->receive(itemId: $switched['item'], combinationId: $trackedThen, quantity: 4.0);
        $untrackedLine = $saveLine(data: [
            'id' => 0, 'id_order' => $placedOrder, 'id_item' => $switched['item'], 'id_combination' => $untrackedThen, 'quantity' => 1,
        ]);
        $trackedLine = $saveLine(data: [
            'id' => 0, 'id_order' => $placedOrder, 'id_item' => $switched['item'], 'id_combination' => $trackedThen, 'quantity' => 1,
        ]);
        $fx->setManageStock(itemId: $switched['item'], combinationId: $untrackedThen, value: 1);
        $fx->receive(itemId: $switched['item'], combinationId: $untrackedThen, quantity: 4.0);
        $placedTracking = static fn (int $combinationId): string => Text::sprintf(
            'COM_ALFA_ORDER_ITEM_REFUSED_PLACED_TRACKING',
            InventoryUnitException::labelFor(itemId: $switched['item'], combinationId: $combinationId),
        );
        $before = $orderFootprint(orderId: $placedOrder);
        $raisedUntracked = $saveLine(data: [
            'id' => $untrackedLine['line'], 'id_order' => $placedOrder, 'id_item' => $switched['item'], 'quantity' => 3,
        ]);

        $check(label: '[E18] raising a line placed while its combination tracked nothing, which now tracks stock, is refused naming it, and writes nothing', got: [
            $untrackedLine['saved'],
            $trackedLine['saved'],
            $raisedUntracked['saved'],
            $raisedUntracked['error'],
            $lineQuantity(lineId: $untrackedLine['line']),
            $placement(lineId: $untrackedLine['line']),
            $orderFootprint(orderId: $placedOrder),
        ], want: [
            true,
            true,
            false,
            $placedTracking(combinationId: $untrackedThen),
            1,
            [$placedOrder, $switched['item'], $untrackedThen, 0],
            $before,
        ]);

        $extra = $saveLine(data: [
            'id' => 0, 'id_order' => $placedOrder, 'id_item' => $switched['item'], 'id_combination' => $untrackedThen, 'quantity' => 2,
        ]);

        $check(label: '[E18] the extra quantity saved as a new line on that combination is placed tracked and held there; the first line still holds nothing', got: [
            $extra['saved'],
            $extra['error'],
            $placement(lineId: $extra['line']),
            $lineHold(lineId: $extra['line'], itemId: $switched['item'], combinationId: $untrackedThen),
            $lineHold(lineId: $untrackedLine['line'], itemId: $switched['item'], combinationId: $untrackedThen),
        ], want: [true, '', [$placedOrder, $switched['item'], $untrackedThen, 1], 2.0, 0.0]);

        // The reverse: the tracked combination stops tracking stock (flipped on
        // the row, its line's hold left as it was); more of that line would be
        // reserved and deducted on a unit that no longer tracks stock. The
        // product itself refuses this switch while the line's reservation
        // stands, and while an open order line placed as a stock claim still
        // has quantity to deliver, so the leg stages the state with the
        // harness's raw flag flip.
        $fx->setManageStock(itemId: $switched['item'], combinationId: $trackedThen, value: 0);
        $before = $orderFootprint(orderId: $placedOrder);
        $raisedTracked = $saveLine(data: [
            'id' => $trackedLine['line'], 'id_order' => $placedOrder, 'id_item' => $switched['item'], 'quantity' => 2,
        ]);

        $check(label: '[E18] raising a line placed as a stock claim, whose combination no longer tracks stock, is refused naming it, and writes nothing', got: [
            $raisedTracked['saved'],
            $raisedTracked['error'],
            $lineQuantity(lineId: $trackedLine['line']),
            $placement(lineId: $trackedLine['line']),
            $orderFootprint(orderId: $placedOrder),
        ], want: [false, $placedTracking(combinationId: $trackedThen), 1, [$placedOrder, $switched['item'], $trackedThen, 1], $before]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E18', e: $e);
} finally {
    $armClose();
}

// ── a fulfilment that would take stock another order reserves ───────────────

/**
 * Inside the fixture transaction: a tracked combination whose label carries
 * markup holds $onHand at the default location, and another order of this run
 * reserves $held of it through the inventory service.
 *
 * @param float $onHand What the combination receives.
 * @param int   $held   How much of it the other order reserves.
 *
 * @return array{item: int, combination: int, holder: int, holder_line: int}
 */
$stageHeldStock = static function (float $onHand, int $held) use ($fx, $k, $ctx, $variantProduct): array {
    $product = $variantProduct(labels: ['E19 <i>held</i> & co'], columns: [['manage_stock' => 1]]);
    $combination = $product['combinations'][0];
    $fx->receive(itemId: $product['item'], combinationId: $combination, quantity: $onHand);

    $holder = $fx->order(lines: [['item_id' => $product['item'], 'combination_id' => $combination, 'quantity' => $held]]);
    $k()->reserve(
        lines: [[
            'item_id'        => $product['item'],
            'combination_id' => $combination,
            'quantity'       => (float) $held,
            'line_id'        => $holder['line_ids'][0],
        ]],
        sourceType: 'order',
        sourceId: $holder['order_id'],
        context: $ctx,
    );

    return [
        'item'        => $product['item'],
        'combination' => $combination,
        'holder'      => $holder['order_id'],
        'holder_line' => $holder['line_ids'][0],
    ];
};

// =============================================================================
// [E19a] A status change into a deducting status; [E19b] the same order once
//        the stock is free
// =============================================================================
echo "\n[E19a] a status change into a deducting status takes no stock another order reserves: the movement stays owed and the operator reads why\n";

try {
    // The move below is made silent, so the status may be one that sends mail.
    $deducting = $plainDeducting(sendsNoMail: false);
    $cancelling = $statusFor(claim: StockPolicy::CLAIM_NONE);

    if ($deducting <= 0 || $cancelling <= 0) {
        $missing = $deducting <= 0
            ? 'no published deducting order status on this site that requires no payment, grants no download and issues nothing'
            : 'no published cancellation status on this site';
        $skipped(reason: '[E19a] ' . $missing);
        $skipped(reason: '[E19b] ' . $missing);
    } else {
        $fx->begin();
        $pinPolicy();

        // 5 on hand, 3 of them reserved by another order. This order's line was
        // placed as a stock claim, holds no reservation and needs 3. The order
        // is staged cancelled and then moved with force, as an administrator
        // moves a cancelled order.
        $held = $stageHeldStock(onHand: 5.0, held: 3);
        $order = $fx->order(lines: [['item_id' => $held['item'], 'combination_id' => $held['combination'], 'quantity' => 3]]);
        $orderId = $order['order_id'];
        $lineId = $order['line_ids'][0];
        $setStatus(orderId: $orderId, statusId: $cancelling);
        $stateCurrency(orderId: $orderId);
        $orderKey = InventoryEffectOutbox::orderNoticeKey(orderId: $orderId);
        $raisedKeys[] = $orderKey;

        // What the service refuses with: the record holds 5 with 3 reserved, the
        // line wanted 3 of it, so 2 would be left where 3 must stay.
        $refusal = $floorRefusal(
            itemId: $held['item'],
            combinationId: $held['combination'],
            locationId: $defaultLocation,
            onHand: 5.0,
            reserved: 3.0,
            wanted: 3.0,
        );
        $sentence = $refusal->operatorMessage();
        // The notice is given the sentence as its keys and values, and keeps it in the shop's default
        // administrator language.
        $keptSentence = $keptText(NotificationText::SENTENCES, $refusal->noticeText());
        $noticeText = $keptText('COM_ALFA_NOTIFY_STOCK_ORDER_RESERVED_MSG', $refusal->noticeText());
        $ledger = $ledgerChecksum(itemId: $held['item']);

        $check(label: '[E19a] precondition: the line was placed as a stock claim and holds nothing; the record holds 5 with the other order\'s 3 reserved; the refusal\'s sentence names the unit as it is, markup included', got: [
            $placement(lineId: $lineId),
            $lineHold(lineId: $lineId, itemId: $held['item'], combinationId: $held['combination']),
            $lineHold(lineId: $held['holder_line'], itemId: $held['item'], combinationId: $held['combination']),
            $record(itemId: $held['item'], combinationId: $held['combination'], locationId: $defaultLocation),
            str_contains(haystack: $sentence, needle: 'E19 <i>held</i> & co'),
            str_contains(haystack: $sentence, needle: 'COM_ALFA_'),
        ], want: [[$orderId, $held['item'], $held['combination'], 1], 0.0, 3.0, [5.0, 3.0], true, false]);

        $transition = Transition::for(orderId: $orderId)
            ->to(statusId: $deducting)
            ->force()
            ->silent()
            ->note(note: InventoryFixtures::MARKER . ' ' . $token . ' E19a');
        $moved = $transition->save();
        // The change's stock single, run as the change's commit runs it.
        $ranSingle = $runStockSingle(orderId: $orderId);

        $check(label: '[E19a] the status change is saved and owes its stock single; its stock effect is neither applied nor refused for good, and the transition keeps the refusal for its caller as the operator reads it', got: [
            $moved,
            $ranSingle,
            (int) $scalar(sql: "SELECT id_order_status FROM `{$p}alfa_orders` WHERE id = {$orderId}"),
            $transition->getStockResult(),
            $transition->getStockRefusal(),
            $transition->getStockReservedFloor(),
        ], want: [true, true, $deducting, null, null, $sentence]);

        $settled = $obligation(sourceType: 'order_claim', sourceId: $orderId);

        $check(label: '[E19a] the order\'s stock effect stays owed: failed after one attempt, with the service\'s own text as its last error', got: [
            $settled['status'] ?? null,
            $settled['attempts'] ?? null,
            $settled['last_error'] ?? null,
        ], want: [InventoryEffectOutbox::STATUS_FAILED, 1, mb_substr(string: $refusal->getMessage(), start: 0, length: 500)]);

        $check(label: '[E19a] nothing moved: the record keeps 5 with 3 reserved, the line has no movement, the order wrote no commit operation and the other order still holds its 3', got: [
            $record(itemId: $held['item'], combinationId: $held['combination'], locationId: $defaultLocation),
            $lineMoves(lineId: $lineId),
            $ledgerChecksum(itemId: $held['item']),
            $orderOperations(orderId: $orderId, command: 'commit'),
            $lineHold(lineId: $held['holder_line'], itemId: $held['item'], combinationId: $held['combination']),
        ], want: [[5.0, 3.0], [], $ledger, 0, 3.0]);

        $notice = $noticeOf(key: $orderKey);

        $check(label: '[E19a] the order\'s notice stands with that sentence, as it is, inside the text that says the stock is reserved (a resolved string), and sends the operator to the Background screen', got: [
            $notice['open'] ?? null,
            $notice['title'] ?? null,
            $notice['message'] ?? null,
            str_contains(haystack: $noticeText, needle: $keptSentence),
            str_contains(haystack: (string) ($notice['url'] ?? ''), needle: 'view=tasks'),
            $notice['access'] ?? null,
        ], want: [true, $keptText('COM_ALFA_NOTIFY_STOCK_ORDER_TITLE', $orderId), $noticeText, true, true, 'alfa.tools']);

        $activity = $db->setQuery(
            "SELECT summary, context FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId}"
            . " AND event = 'order.stock_failed' ORDER BY id DESC",
            0,
            1,
        )->loadObject();
        $context = $activity === null ? [] : (array) json_decode(json: (string) $activity->context, associative: true);

        $check(label: '[E19a] the activity record keeps the service\'s text, says the order still owes the movement and does not call it refused for good', got: [
            $context['error'] ?? null,
            $context['refused'] ?? null,
            $activity !== null && str_contains(haystack: (string) $activity->summary, needle: 'the order still owes it'),
        ], want: [$refusal->getMessage(), false, true]);

        // The same refusal met by a drain alone, as the stock drain job meets it once
        // the wait of the obligation's first failed try has passed. The notice is
        // removed first, so what stands afterwards is the drain's own.
        NotificationHelper::clear(dedupKey: $orderKey, hard: true);
        $claimWaitPassed($orderId);
        $again = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $orderId, onlySourceType: 'order_claim');
        $renotice = $noticeOf(key: $orderKey);

        $check(label: '[E19a] the obligation is claimable again: a later drain claims it, meets the same refusal, reports it under reservedFloor and not as a refusal for good, and raises the order\'s notice itself', got: [
            $again['claimed'],
            $again['applied'],
            $again['failed'],
            $again['refused'],
            $again['refusals'],
            $again['refusalReasons'],
            $again['reservedFloor'] ?? null,
            $again['errors'],
            $obligation(sourceType: 'order_claim', sourceId: $orderId)['attempts'] ?? null,
            $renotice['open'] ?? null,
            $renotice['message'] ?? null,
        ], want: [1, 0, 1, 0, [], [], [$orderId => $sentence], [$orderId => $refusal->getMessage()], 2, true, $noticeText]);

        echo "\n[E19b] once the other order lets go of that stock, the next drain applies the movement and retires the notice\n";

        $released = $moveOrder(orderId: $held['holder'], statusId: $cancelling);

        $check(label: '[E19b] precondition: the other order is cancelled and its reservation released; the record holds 5 with nothing reserved', got: [
            $released['applied'],
            $lineHold(lineId: $held['holder_line'], itemId: $held['item'], combinationId: $held['combination']),
            $record(itemId: $held['item'], combinationId: $held['combination'], locationId: $defaultLocation),
        ], want: [1, 0.0, [5.0, 0.0]]);

        // The next drain comes once the wait of the obligation's second failed try has passed.
        $claimWaitPassed($orderId);
        $applied = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $orderId, onlySourceType: 'order_claim');

        $check(label: '[E19b] the order\'s movement is applied: 3 deducted on its line, 2 left on the record, the obligation settled and the notice retired', got: [
            $applied['claimed'],
            $applied['applied'],
            $applied['failed'],
            $applied['reservedFloor'] ?? null,
            (string) ($applied['results'][$orderId]['action'] ?? ''),
            $obligation(sourceType: 'order_claim', sourceId: $orderId)['status'] ?? null,
            $lineMoves(lineId: $lineId),
            $record(itemId: $held['item'], combinationId: $held['combination'], locationId: $defaultLocation),
            NotificationHelper::isOpen(dedupKey: $orderKey),
        ], want: [1, 1, 0, [], 'deducted', InventoryEffectOutbox::STATUS_APPLIED, [[-3.0, 'deduct', $held['combination']]], [2.0, 0.0], false]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E19a/E19b', e: $e);
} finally {
    $unpinPolicy();
    $armClose();
}

// =============================================================================
// [E19c] The admin status change shows the refusal once, escaped once
// =============================================================================
echo "\n[E19c] the admin status change shows that refusal to the operator once, escaped once\n";

try {
    // The admin status change cannot be made silent, so the status sends no mail.
    $quiet = $plainDeducting(sendsNoMail: true);
    $cancelling = $statusFor(claim: StockPolicy::CLAIM_NONE);

    if ($quiet <= 0) {
        $skipped(reason: '[E19c] no published deducting order status on this site that requires no payment, notifies nobody, grants no download and issues nothing');
    } elseif ($cancelling <= 0) {
        $skipped(reason: '[E19c] no published cancellation status on this site');
    } else {
        $fx->begin();
        $pinPolicy();

        // The same shape: 5 on hand, 3 reserved by another order, and a cancelled
        // order of this run whose unreserved line needs 3.
        $held = $stageHeldStock(onHand: 5.0, held: 3);
        $order = $fx->order(lines: [['item_id' => $held['item'], 'combination_id' => $held['combination'], 'quantity' => 3]]);
        $orderId = $order['order_id'];
        $setStatus(orderId: $orderId, statusId: $cancelling);
        $stateCurrency(orderId: $orderId);
        $raisedKeys[] = InventoryEffectOutbox::orderNoticeKey(orderId: $orderId);
        $sentence = $floorRefusal(
            itemId: $held['item'],
            combinationId: $held['combination'],
            locationId: $defaultLocation,
            onHand: 5.0,
            reserved: 3.0,
            wanted: 3.0,
        )->operatorMessage();
        $escapedSentence = htmlspecialchars(string: $sentence, flags: ENT_QUOTES, encoding: 'UTF-8');
        $shown = Text::sprintf('COM_ALFA_ORDER_STOCK_RESERVED_ELSEWHERE', $escapedSentence);

        // The order model's own step after it saved the order: it moves the order, the change's stock single runs
        // where the change's commit runs it, and the model says what is true afterwards.
        ['reports' => $reports, 'warnings' => $warnings, 'errors' => $errors, 'others' => $others] = $adminStatusChange(orderId: $orderId, target: $quiet);

        $check(label: '[E19c] the order model moves the order and reports once, after the change\'s stock single ran; the application\'s message queue then holds one warning, the refusal inside COM_ALFA_ORDER_STOCK_RESERVED_ELSEWHERE (a resolved string), and nothing else; nothing moved', got: [
            (int) $scalar(sql: "SELECT id_order_status FROM `{$p}alfa_orders` WHERE id = {$orderId}"),
            $reports,
            $warnings,
            $errors,
            $others,
            $record(itemId: $held['item'], combinationId: $held['combination'], locationId: $defaultLocation),
            Text::_('COM_ALFA_ORDER_STOCK_RESERVED_ELSEWHERE') !== 'COM_ALFA_ORDER_STOCK_RESERVED_ELSEWHERE',
        ], want: [$quiet, [true], [$shown], [], [], [5.0, 3.0], true]);
        $check(label: '[E19c] the operator reads the refusal\'s sentence once in the whole queue, and the unit\'s name, which carries markup, is in it escaped exactly once: no raw tag and no second escape', got: [
            substr_count(haystack: implode("\n", [...$warnings, ...$errors, ...$others]), needle: $escapedSentence),
            substr_count(haystack: $warnings[0] ?? '', needle: 'E19 &lt;i&gt;held&lt;/i&gt; &amp; co'),
            str_contains(haystack: $warnings[0] ?? '', needle: '<i>held</i>'),
            str_contains(haystack: $warnings[0] ?? '', needle: '&amp;lt;'),
            str_contains(haystack: $warnings[0] ?? '', needle: '&amp;amp;'),
        ], want: [1, 1, false, false, false]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E19c', e: $e);
} finally {
    $unpinPolicy();
    $armClose();
}

// =============================================================================
// [E19d] A document that deducts
// =============================================================================
echo "\n[E19d] a document that deducts is refused before issue when it would take reserved stock; an issued one whose effect meets the refusal stays owed\n";

try {
    $deductType = null;

    foreach (array_keys(DocumentHelper::typeRows()) as $alias) {
        if (DocumentHelper::stockEffectForDocument(docType: (string) $alias, isCombined: false) === DocumentHelper::STOCK_EFFECT_DEDUCT) {
            $deductType = (string) $alias;

            break;
        }
    }

    if ($deductType === null) {
        $skipped(reason: '[E19d] no document type deducts stock on this site');
    } else {
        $fx->begin();
        $pinPolicy();

        // 5 on hand with 3 reserved by another order, and a product nothing
        // reserves. An order of this run sells 3 of the first and 1 of the second.
        $held = $stageHeldStock(onHand: 5.0, held: 3);
        $free = $fx->item(columns: []);
        $fx->receive(itemId: $free, combinationId: null, quantity: 5.0);
        $order = $fx->order(lines: [
            ['item_id' => $held['item'], 'combination_id' => $held['combination'], 'quantity' => 3],
            ['item_id' => $free, 'combination_id' => null, 'quantity' => 1],
        ]);
        $orderId = $order['order_id'];
        [$heldLine, $freeLine] = $order['line_ids'];
        $refusal = $floorRefusal(
            itemId: $held['item'],
            combinationId: $held['combination'],
            locationId: $defaultLocation,
            onHand: 5.0,
            reserved: 3.0,
            wanted: 3.0,
        );
        $sentence = $refusal->operatorMessage();
        $ledger = $ledgerChecksum(itemId: $held['item']);

        /** One draft line, carrying what the issue would freeze. */
        $draftLine = static fn (int $lineId, int $itemId, ?int $combinationId, int $quantity, int $bound): array => [
            'id_order_item'  => $lineId,
            'id_item'        => $itemId,
            'id_combination' => $combinationId,
            'quantity'       => $quantity,
            'movement_bound' => $bound,
        ];
        $dryRun = static fn (array $draft): ?\Throwable => $threw(call: static fn () => StockBridge::validateForIssue(
            docType: $deductType,
            orderId: $orderId,
            lines: $draft,
            isCombined: false,
        ));
        $heldDraft = $draftLine(lineId: $heldLine, itemId: $held['item'], combinationId: $held['combination'], quantity: 3, bound: 3);
        $overDraft = $draftLine(lineId: $freeLine, itemId: $free, combinationId: null, quantity: 2, bound: 1);
        $overText = 'line #' . $freeLine . ' asks 1.00 beyond the ordered quantity (over-shipment policy: reject)';

        $check(label: '[E19d] control: a ' . $deductType . ' draft for the 2 no reservation holds, and one for the product nothing reserves, pass the dry run', got: [
            $short(e: $dryRun(draft: [$draftLine(lineId: $heldLine, itemId: $held['item'], combinationId: $held['combination'], quantity: 2, bound: 3)])),
            $short(e: $dryRun(draft: [$draftLine(lineId: $freeLine, itemId: $free, combinationId: null, quantity: 1, bound: 1)])),
        ], want: ['none', 'none']);

        $refused = $dryRun(draft: [$heldDraft]);

        $check(label: '[E19d] a draft for all 3 would take 1 of the reserved stock: the dry run throws the service\'s own refusal, with its figures and its sentence for the operator', got: [
            $refused === null ? 'none' : \get_class($refused),
            $floorOf(e: $refused),
            $refused instanceof InventoryReservedFloorException ? $refused->operatorMessage() : null,
        ], want: [InventoryReservedFloorException::class, $floorOf(e: $refusal), $sentence]);
        $check(label: '[E19d] and nothing is written: no document for the order, no movement, the record and the other order\'s hold as they were', got: [
            (int) $scalar(sql: "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = {$orderId}"),
            $ledgerChecksum(itemId: $held['item']),
            $record(itemId: $held['item'], combinationId: $held['combination'], locationId: $defaultLocation),
            $lineHold(lineId: $held['holder_line'], itemId: $held['item'], combinationId: $held['combination']),
        ], want: [0, $ledger, [5.0, 3.0], 3.0]);

        $other = $dryRun(draft: [$overDraft]);
        $mixed = $dryRun(draft: [$heldDraft, $overDraft]);

        // Beside another problem the refusal is one clause of the list: the
        // service's log sentence without its prefix, which the list says once,
        // and without its closing sentence.
        $floorClause = 'combination #' . $held['combination'] . ' of item #' . $held['item'] . ' at location #' . $defaultLocation
            . ' holds 5 on hand with 3 reserved by active reservations; commit would leave 2, below the 3 those reservations need';

        $check(label: '[E19d] a draft wrong in another way keeps the dry run\'s own error and words; one wrong in both ways lists both as clauses of one refusal, the service\'s prefix said once and no sentence closed inside the list', got: [
            $other === null ? 'none' : \get_class($other),
            $other?->getMessage(),
            $mixed === null ? 'none' : \get_class($mixed),
            $mixed?->getMessage(),
            $refusal->getMessage(),
        ], want: [
            \RuntimeException::class,
            'Inventory: ' . $overText,
            \RuntimeException::class,
            'Inventory: ' . $floorClause . '; ' . $overText,
            'Inventory: ' . $floorClause . '. Nothing was changed.',
        ]);

        // After issue: the document exists and its stock effect is owed. Staged as
        // an issued document row of this run's order with one line, written only
        // while the arm's transaction is open, and drained as the issuing request,
        // or the Tools action, drains it. The row is recorded by id as soon as it
        // exists: [T] removes it, with its line, should it outlive this arm.
        if (!$transactionOpen()) {
            throw new \LogicException('the arm\'s transaction is no longer open, so no document row is staged');
        }

        $document = (object) [
            'doc_type'    => $deductType,
            'status'      => DocumentHelper::STATUS_ISSUED,
            'id_order'    => $orderId,
            'id_currency' => (int) Currency::getDefault()->getId(),
            'note'        => InventoryFixtures::MARKER . ' ' . $token . ' E19d',
            'created'     => Factory::getDate(time: 'now', tzOffset: 'UTC')->toSql(),
        ];
        $db->insertObject(table: '#__alfa_documents', object: $document, key: 'id');
        $documentId = (int) $document->id;
        $stagedDocuments[$documentId] = $orderId;
        $documentLine = (object) [
            'id_document'    => $documentId,
            'line_type'      => DocumentHelper::LINE_ITEM,
            'id_order_item'  => $heldLine,
            'id_item'        => $held['item'],
            'id_combination' => $held['combination'],
            'movement_bound' => 3,
            'name'           => InventoryFixtures::MARKER . ' ' . $token . ' E19d line',
            'quantity'       => 3,
        ];
        $db->insertObject(table: '#__alfa_document_items', object: $documentLine, key: 'id');
        InventoryEffectOutbox::enqueue(sourceType: 'document', sourceId: $documentId, orderId: $orderId, payload: $deductType);
        $documentKey = InventoryEffectOutbox::documentNoticeKey(documentId: $documentId);
        $raisedKeys[] = $documentKey;

        $drained = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $documentId, onlySourceType: 'document');
        $owed = $obligation(sourceType: 'document', sourceId: $documentId);
        $notice = $noticeOf(key: $documentKey);
        // The notice is given the sentence as its keys and values, and keeps it in the shop's default
        // administrator language.
        $keptSentence = $keptText(NotificationText::SENTENCES, $refusal->noticeText());
        $noticeText = $keptText('COM_ALFA_NOTIFY_STOCK_DOCUMENT_RESERVED_MSG', $refusal->noticeText());

        $check(label: '[E19d] the issued document\'s effect meets the same refusal: it stays owed (failed, the service\'s text as its last error), is reported under reservedFloor and not as a refusal for good, and nothing moves', got: [
            $drained['claimed'],
            $drained['applied'],
            $drained['failed'],
            $drained['refused'],
            $drained['refusals'],
            $drained['reservedFloor'] ?? null,
            $owed['status'] ?? null,
            $owed['last_error'] ?? null,
            $lineMoves(lineId: $heldLine),
            $record(itemId: $held['item'], combinationId: $held['combination'], locationId: $defaultLocation),
        ], want: [
            1,
            0,
            1,
            0,
            [],
            [$documentId => $sentence],
            InventoryEffectOutbox::STATUS_FAILED,
            mb_substr(string: $refusal->getMessage(), start: 0, length: 500),
            [],
            [5.0, 3.0],
        ]);
        $check(label: '[E19d] the document\'s notice stands with that sentence inside the text that says the stock is reserved (a resolved string), and sends the operator to the Background screen', got: [
            $notice['open'] ?? null,
            $notice['title'] ?? null,
            $notice['message'] ?? null,
            str_contains(haystack: $noticeText, needle: $keptSentence),
            str_contains(haystack: (string) ($notice['url'] ?? ''), needle: 'view=tasks'),
        ], want: [true, $keptText('COM_ALFA_NOTIFY_STOCK_DOCUMENT_TITLE', '#' . $documentId), $noticeText, true, true]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E19d', e: $e);
} finally {
    $unpinPolicy();
    $armClose();
}

// =============================================================================
// [E19e] The order-line editor in a deducting status
// =============================================================================
echo "\n[E19e] in a deducting status the order-line editor refuses a larger quantity and a new line that would take reserved stock, and the removal of a line while the order still owes one that would, and writes nothing\n";

try {
    $deducting = $creatableFor(claim: StockPolicy::CLAIM_PHYSICAL);

    if ($deducting <= 0) {
        $skipped(reason: '[E19e] no published deducting order status a new order may be created into on this site');
    } else {
        $fx->begin();
        $pinPolicy();

        // An order of this run in a deducting status sells 1 of a plain product
        // holding 5, deducted as the line is saved (4 left). Another order then
        // reserves 3 of the 4, so 1 is free.
        $orderId = $editableOrder(statusId: $deducting);
        $product = $fx->item(columns: []);
        $fx->price(itemId: $product, combinationId: null, value: 10.0);
        $fx->receive(itemId: $product, combinationId: null, quantity: 5.0);
        $sold = $saveLine(data: ['id' => 0, 'id_order' => $orderId, 'id_item' => $product, 'quantity' => 1]);
        $holder = $fx->order(lines: [['item_id' => $product, 'combination_id' => null, 'quantity' => 3]]);
        $k()->reserve(
            lines: [['item_id' => $product, 'combination_id' => null, 'quantity' => 3.0, 'line_id' => $holder['line_ids'][0]]],
            sourceType: 'order',
            sourceId: $holder['order_id'],
            context: $ctx,
        );

        $check(label: '[E19e] precondition: the line of 1 is saved and deducted; the record holds 4 with the other order\'s 3 reserved', got: [
            $sold['saved'],
            $sold['error'],
            $lineMoves(lineId: $sold['line']),
            $record(itemId: $product, combinationId: 0, locationId: $defaultLocation),
            $lineHold(lineId: $holder['line_ids'][0], itemId: $product, combinationId: 0),
        ], want: [true, '', [[-1.0, 'deduct', 0]], [4.0, 3.0], 3.0]);

        // Either save still needs 2 from a record that holds 4 with 3 reserved.
        // The caller reads the refusal with its four figures: in the editor's
        // own error around the service's text, or as the operator's sentence.
        // The editor's own error must carry the service's words: were its
        // wrapper missing from the loaded strings, the error and the expected
        // text would both be the bare key, with no figure shown.
        $refusal = $floorRefusal(itemId: $product, combinationId: 0, locationId: $defaultLocation, onHand: 4.0, reserved: 3.0, wanted: 2.0);
        $carriesFigures = static fn (string $error, string $wrapper): string => (
            ($error === Text::sprintf($wrapper, $refusal->getMessage()) && str_contains(haystack: $error, needle: $refusal->getMessage()))
            || $error === $refusal->operatorMessage()
        ) ? 'the refusal with its four figures' : $error;
        $lineQuantityOf = static fn (int $lineId): int => (int) $scalar(sql: "SELECT quantity FROM `{$p}alfa_order_items` WHERE id = {$lineId}");
        $before = $orderFootprint(orderId: $orderId);
        $ledger = $ledgerChecksum(itemId: $product);

        $raised = $saveLine(data: ['id' => $sold['line'], 'id_order' => $orderId, 'id_item' => $product, 'quantity' => 3]);

        $check(label: '[E19e] raising the line from 1 to 3 would take 1 of the reserved stock: refused, and nothing is written (the line keeps 1, no movement, the record as it was)', got: [
            $raised['saved'],
            $carriesFigures(error: $raised['error'], wrapper: 'COM_ALFA_ORDER_ITEM_UPDATE_ERROR'),
            $lineQuantityOf(lineId: $sold['line']),
            $orderFootprint(orderId: $orderId),
            $ledgerChecksum(itemId: $product),
            $record(itemId: $product, combinationId: 0, locationId: $defaultLocation),
        ], want: [false, 'the refusal with its four figures', 1, $before, $ledger, [4.0, 3.0]]);

        $added = $saveLine(data: ['id' => 0, 'id_order' => $orderId, 'id_item' => $product, 'quantity' => 2]);

        $check(label: '[E19e] adding a line of 2 is refused the same way: no line, no placement record, no movement, the record as it was', got: [
            $added['saved'],
            $carriesFigures(error: $added['error'], wrapper: 'COM_ALFA_ORDER_ITEM_INSERT_ERROR'),
            $orderFootprint(orderId: $orderId),
            $ledgerChecksum(itemId: $product),
            $record(itemId: $product, combinationId: 0, locationId: $defaultLocation),
        ], want: [false, 'the refusal with its four figures', $before, $ledger, [4.0, 3.0]]);

        // The order bridge alone, on an order of this run pointed at the same
        // status: its unreserved line needs 3 where 1 is free.
        $bare = $fx->order(lines: [['item_id' => $product, 'combination_id' => null, 'quantity' => 3]]);
        $setStatus(orderId: $bare['order_id'], statusId: $deducting);
        $alone = $threw(call: static fn () => InventoryBridge::syncOrderLines(orderId: $bare['order_id'], context: $ctx));

        $check(label: '[E19e] the order bridge itself throws the service\'s refusal with its figures, and leaves nothing behind', got: [
            $floorOf(e: $alone),
            $lineMoves(lineId: $bare['line_ids'][0]),
            $ledgerChecksum(itemId: $product),
            $record(itemId: $product, combinationId: 0, locationId: $defaultLocation),
        ], want: [
            $floorOf(e: $floorRefusal(itemId: $product, combinationId: 0, locationId: $defaultLocation, onHand: 4.0, reserved: 3.0, wanted: 3.0)),
            [],
            $ledger,
            [4.0, 3.0],
        ]);

        // Removing a line reconciles the lines that stay. This order of the run
        // sits in the same status and still owes its line of 3, which needs
        // stock the other order reserves: removing its second line would fulfil
        // the owed one, so the removal is refused whole. The caller reads the
        // refusal with its four figures: the service's text in the queue, or
        // the operator's sentence on the model and in the queue.
        $spare = $fx->item(columns: ['manage_stock' => 0]);
        $owing = $fx->order(lines: [
            ['item_id' => $product, 'combination_id' => null, 'quantity' => 3],
            ['item_id' => $spare, 'combination_id' => null, 'quantity' => 1],
        ]);
        [$owedLine, $spareLine] = $owing['line_ids'];
        $setStatus(orderId: $owing['order_id'], statusId: $deducting);
        $stateCurrency(orderId: $owing['order_id']);
        $owedRefusal = $floorRefusal(itemId: $product, combinationId: 0, locationId: $defaultLocation, onHand: 4.0, reserved: 3.0, wanted: 3.0);
        $escaped = static fn (string $text): string => htmlspecialchars(string: $text, flags: ENT_QUOTES, encoding: 'UTF-8');
        $owingBefore = $orderFootprint(orderId: $owing['order_id']);

        $app->getMessageQueue(clear: true);
        $remover = $app->bootComponent(component: 'com_alfa')->getMVCFactory()
            ->createModel(name: 'Order', prefix: 'Administrator', config: ['ignore_request' => true]);
        $lineRemoved = (bool) $remover->deleteOrderItem(id: $spareLine, orderId: $owing['order_id']);
        $told = [(string) ($remover->getError() ?: ''), []];

        foreach ($app->getMessageQueue(clear: true) as $message) {
            if (($message['type'] ?? '') === 'error') {
                $told[1][] = (string) $message['message'];
            }
        }

        $check(label: '[E19e] removing the other line of an order that still owes a line needing reserved stock would fulfil that line: refused, and nothing is written (both lines stay with their placement records, no movement, the record as it was)', got: [
            $lineRemoved,
            \in_array(needle: $told, haystack: [
                ['', [$escaped(text: $owedRefusal->getMessage())]],
                [$owedRefusal->operatorMessage(), [$escaped(text: $owedRefusal->operatorMessage())]],
            ], strict: true) ? 'the refusal with its four figures' : $told,
            $placement(lineId: $owedLine),
            $placement(lineId: $spareLine),
            $orderFootprint(orderId: $owing['order_id']),
            $lineMoves(lineId: $owedLine),
            $ledgerChecksum(itemId: $product),
            $record(itemId: $product, combinationId: 0, locationId: $defaultLocation),
        ], want: [
            false,
            'the refusal with its four figures',
            [$owing['order_id'], $product, 0, 1],
            [$owing['order_id'], $spare, 0, 0],
            $owingBefore,
            [],
            $ledger,
            [4.0, 3.0],
        ]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E19e', e: $e);
} finally {
    $unpinPolicy();
    $armClose();
}

// =============================================================================
// [E19f] Control: an order whose lines are all reserved
// =============================================================================
echo "\n[E19f] control: an order whose lines are all reserved is fulfilled as before\n";

try {
    $deducting = $statusFor(claim: StockPolicy::CLAIM_PHYSICAL);

    if ($deducting <= 0) {
        $skipped(reason: '[E19f] no published deducting order status on this site');
    } else {
        $fx->begin();
        $pinPolicy();

        // 5 on hand, all of them reserved: 3 by this order's own line, 2 by
        // another order's.
        $product = $fx->item(columns: []);
        $fx->receive(itemId: $product, combinationId: null, quantity: 5.0);
        $order = $fx->order(lines: [['item_id' => $product, 'combination_id' => null, 'quantity' => 3]]);
        $other = $fx->order(lines: [['item_id' => $product, 'combination_id' => null, 'quantity' => 2]]);

        foreach ([[$order, 3.0], [$other, 2.0]] as [$holding, $quantity]) {
            $k()->reserve(
                lines: [['item_id' => $product, 'combination_id' => null, 'quantity' => $quantity, 'line_id' => $holding['line_ids'][0]]],
                sourceType: 'order',
                sourceId: $holding['order_id'],
                context: $ctx,
            );
        }

        $check(label: '[E19f] precondition: all 5 on hand are reserved, 3 of them by the order\'s own line', got: [
            $record(itemId: $product, combinationId: 0, locationId: $defaultLocation),
            $lineHold(lineId: $order['line_ids'][0], itemId: $product, combinationId: 0),
            $lineHold(lineId: $other['line_ids'][0], itemId: $product, combinationId: 0),
        ], want: [[5.0, 5.0], 3.0, 2.0]);

        $drained = $moveOrder(orderId: $order['order_id'], statusId: $deducting);

        $check(label: '[E19f] its move to a deducting status is applied: the line\'s own reservation becomes its deduction, and the other order keeps its hold', got: [
            $drained['claimed'],
            $drained['applied'],
            $drained['failed'],
            $drained['errors'],
            $drained['reservedFloor'] ?? null,
            (string) ($drained['results'][$order['order_id']]['action'] ?? ''),
            $obligation(sourceType: 'order_claim', sourceId: $order['order_id'])['status'] ?? null,
            $lineMoves(lineId: $order['line_ids'][0]),
            $record(itemId: $product, combinationId: 0, locationId: $defaultLocation),
            $lineHold(lineId: $other['line_ids'][0], itemId: $product, combinationId: 0),
        ], want: [1, 1, 0, [], [], 'deducted', InventoryEffectOutbox::STATUS_APPLIED, [[-3.0, 'deduct', 0]], [2.0, 2.0], 2.0]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E19f', e: $e);
} finally {
    $unpinPolicy();
    $armClose();
}

// =============================================================================
// [E19g] Source: each path handles the refusal as stated
// =============================================================================
echo "\n[E19g] source: the outbox, the transition, the document issuer, the document bridge and the order-line editor handle the refusal as stated, and each statement fails on an altered copy of the code\n";

try {
    $sources = JPATH_ADMINISTRATOR . '/components/com_alfa/src/';
    $code = [
        'classify'         => $squash(code: $methodCode(path: $sources . 'Service/Inventory/InventoryEffectOutbox.php', method: 'classify')),
        'drain'            => $squash(code: $methodCode(path: $sources . 'Service/Inventory/InventoryEffectOutbox.php', method: 'drain')),
        'announceRefusal'  => $squash(code: $methodCode(path: $sources . 'Service/Inventory/InventoryEffectOutbox.php', method: 'announceRefusal')),
        'save'             => $squash(code: $methodCode(path: $sources . 'Service/Order/Transition.php', method: 'save')),
        // A status change's stock drain is its stock single's work, handed back to the transition that wrote it.
        'drainFor'         => $squash(code: $methodCode(path: $sources . 'Service/Order/Transition.php', method: 'drainFor')),
        'deliverStockOutcome' => $squash(code: $methodCode(path: $sources . 'Service/Order/Transition.php', method: 'deliverStockOutcome')),
        // The issuer's own work, after its permission check.
        'issueDraft'       => $squash(code: $methodCode(path: $sources . 'Service/Document/DocumentIssuer.php', method: 'issueDraft')),
        'validateForIssue' => $squash(code: $methodCode(path: $sources . 'Service/Document/StockBridge.php', method: 'validateForIssue')),
        'claimRefusal'     => $squash(code: $methodCode(path: $sources . 'Service/Order/InventoryBridge.php', method: 'claimRefusal')),
        'saveOrderItem'    => $squash(code: $methodCode(path: $sources . 'Model/OrderModel.php', method: 'saveOrderItem')),
    ];

    /** What the code of each path must say, judged on the given method bodies. */
    $stated = static fn (array $code): array => [
        // Three refusals for good: a stock plugin's own refusal, a line whose stock identity is not resolved, and a
        // unit whose identity is gone. Stock other claims reserve is none of them.
        'outbox, status' => !str_contains(haystack: $code['classify'], needle: 'InventoryReservedFloorException')
            && substr_count(haystack: $code['classify'], needle: 'self::STATUS_REFUSED') === 3,
        // The notices take the same refusal as language keys and their values, so each reader reads it in one language.
        'outbox, drain' => $inOrder(code: $code['drain'], needles: [
            "'reservedFloor'=>[],",
            '}elseif($einstanceofInventoryReservedFloorException){',
            '$sentence=$e->operatorMessage();',
            '$notice=$e->noticeText();',
            "\$summary['reservedFloor'][(int)\$row->source_id]=\$sentence;",
            "\$summary['reservedFloorNotices'][(int)\$row->source_id]=\$notice;",
            "self::announceRefusal(row:\$row,reason:\$notice,orderMessage:'COM_ALFA_NOTIFY_STOCK_ORDER_RESERVED_MSG',documentMessage:'COM_ALFA_NOTIFY_STOCK_DOCUMENT_RESERVED_MSG',terminal:false,);",
        ]) && $inOrder(code: $code['announceRefusal'], needles: [
            'message:NotificationText::of($documentMessage,$reason),refused:$terminal,',
            'message:NotificationText::of($orderMessage,$reason),refused:$terminal,',
        ]),
        // save() clears what an earlier save read; the change's stock single drains and reads the outcome, and hands
        // it to the transition, whose getter answers with it.
        'transition' => str_contains(haystack: $code['save'], needle: '$this->stockReservedFloor=null;')
            && $inOrder(code: $code['drainFor'], needles: [
                "if(isset(\$drained['refusals'][\$orderId])){",
                "}elseif(isset(\$drained['reservedFloor'][\$orderId])){",
                "\$outcome['reservedFloor']=(string)\$drained['reservedFloor'][\$orderId];",
                "reason:(string)(\$drained['errors'][\$orderId]??'unknown'),refused:false,notice:\$drained['reservedFloorNotices'][\$orderId]??\$outcome['reservedFloor'],",
                "noticeKey:isset(\$drained['exhausted'][\$orderId])?'COM_ALFA_NOTIFY_STOCK_ORDER_EXHAUSTED_MSG':'COM_ALFA_NOTIFY_STOCK_ORDER_RESERVED_MSG',",
                "}elseif((\$drained['failed']??0)>0){",
            ])
            && str_contains(haystack: $code['deliverStockOutcome'], needle: "\$transition->stockReservedFloor=\$outcome['reservedFloor'];"),
        'issuer' => str_contains(
            haystack: $code['issueDraft'],
            needle: "if((\$drained['failed']??0)>0&&!isset(\$drained['refusals'][\$documentId])&&!isset(\$drained['reservedFloor'][\$documentId])){self::reportStockDeferred(documentId:\$documentId,",
        ),
        'document bridge' => !str_contains(haystack: $code['validateForIssue'], needle: '->validateCommitment(')
            && $inOrder(code: $code['validateForIssue'], needles: [
                "\$judged=\$service->commitmentProblems(request:newCommitmentRequest(sourceType:'document',sourceId:0,lines:\$requestLines),);",
                "(\$problem['code']??'')==='reserved_floor'&&(\$problem['refusal']??null)instanceofInventoryReservedFloorException,",
                "if(\$reserved!==[]&&\\count(\$reserved)===\\count(\$judged)){throw\$reserved[0]['refusal'];}",
                "\$problems=array_map(callback:staticfn(array\$problem):string=>self::clause(text:(string)(\$problem['text']??'')),array:\$judged,);",
                // Re-authored 2026-10-09 (final gate, Lane DEMO): the reader spells an imported global class
                // \RuntimeException (see $methodCode), so the bridge's imported RuntimeException reads qualified.
                "thrownew\\RuntimeException(self::SERVICE_PREFIX.implode(';',\$problems));",
            ]),
        'order bridge' => $inOrder(code: $code['claimRefusal'], needles: [
            'functionclaimRefusal(int$lineId,int$itemId,?int$combinationId,bool$keepsPlacement,bool$beforeCommit):?string{',
            '$service->lineRole(lineId:$lineId,itemId:$itemId,combinationId:$combinationId,current:true,lockIdentity:$beforeCommit,);',
        ]) && substr_count(haystack: $code['claimRefusal'], needle: 'lockIdentity:') === 1,
        'line editor' => $inOrder(code: $code['saveOrderItem'], needles: [
            "InventoryBridge::claimRefusal(lineId:\$isNew?0:\$lineId,itemId:\$plan['itemId'],combinationId:\$claimedCombinationId,keepsPlacement:\$keepsPlacement,beforeCommit:false,);",
            '$db->transactionStart(true);',
            "InventoryBridge::claimRefusal(lineId:\$lineId,itemId:\$plan['itemId'],combinationId:\$claimedCombinationId,keepsPlacement:\$keepsPlacement,beforeCommit:true,):null;",
            'TransactionState::commitLevel($db);',
        ]) && substr_count(haystack: $code['saveOrderItem'], needle: 'InventoryBridge::claimRefusal(') === 2,
    ];

    $check(label: '[E19g] the outbox keeps the refusal claimable; its drain reports the operator\'s sentence under reservedFloor and raises the notices that say the stock is reserved; the transition reads it after a refusal for good and before any other failure, for its caller and its notice; the document issuer raises no deferral over the notice its drain raised for reserved stock; the document bridge asks the typed dry run, throws the service\'s own refusal when that is all that stands in the way and lists it as a clause beside any other problem; the order bridge locks the identity only where the editor says its save is about to commit, which the editor says in its last statement before commit and nowhere else', got: $stated(code: $code), want: [
        'outbox, status'  => true,
        'outbox, drain'   => true,
        'transition'      => true,
        'issuer'          => true,
        'document bridge' => true,
        'order bridge'    => true,
        'line editor'     => true,
    ]);

    // One alteration per statement, in memory: the refusal settled as refused
    // for good; the service's log text in place of the operator's sentence;
    // reservedFloor read only after the generic failure; the issuer's deferral
    // raised over the drain's notice for reserved stock; the typed refusal not
    // thrown; the identity never locked; the editor's two judgements swapped.
    $altered = [
        'outbox, status' => ['classify' => str_replace(
            search: 'return$failureinstanceofInventoryUnitException',
            replace: 'if($failureinstanceofInventoryReservedFloorException){returnself::STATUS_REFUSED;}return$failureinstanceofInventoryUnitException',
            subject: $code['classify'],
        )],
        'outbox, drain' => ['drain' => str_replace(
            search: '$sentence=$e->operatorMessage();',
            replace: '$sentence=$e->getMessage();',
            subject: $code['drain'],
        )],
        'transition' => ['drainFor' => strtr($code['drainFor'], [
            "}elseif(isset(\$drained['reservedFloor'][\$orderId])){" => "}elseif((\$drained['failed']??0)>0){",
            "}elseif((\$drained['failed']??0)>0){" => "}elseif(isset(\$drained['reservedFloor'][\$orderId])){",
        ])],
        'issuer' => ['issueDraft' => str_replace(
            search: "&&!isset(\$drained['reservedFloor'][\$documentId])",
            replace: '',
            subject: $code['issueDraft'],
        )],
        'document bridge' => ['validateForIssue' => str_replace(
            search: "throw\$reserved[0]['refusal'];",
            replace: '',
            subject: $code['validateForIssue'],
        )],
        'order bridge' => ['claimRefusal' => str_replace(
            search: 'lockIdentity:$beforeCommit,',
            replace: 'lockIdentity:false,',
            subject: $code['claimRefusal'],
        )],
        'line editor' => ['saveOrderItem' => strtr($code['saveOrderItem'], [
            'beforeCommit:false,' => 'beforeCommit:true,',
            'beforeCommit:true,'  => 'beforeCommit:false,',
        ])],
    ];
    $caught = [];

    foreach ($altered as $statement => $change) {
        $caught[$statement] = $change === array_intersect_key($code, $change)
            ? 'not altered'
            : $stated(code: $change + $code)[$statement];
    }

    $check(label: '[E19g] each of those statements fails on its altered copy of the code', got: $caught, want: array_fill_keys(keys: array_keys($altered), value: false));
} catch (\Throwable $e) {
    $armFailed(arm: 'E19g', e: $e);
}

// ── a status commit beside a document's stock movement ──────────────────────

/** The first source id this run gives a document's stock effect; no document row carries one of them. */
$documentBase = 1900000000 + random_int(min: 1, max: 90000) * 1000;
$documentSeq = 0;

/**
 * Inside the fixture transaction: a delivery note's stock effect on one order
 * line, stated to the inventory service as the document bridge states it: the
 * note's own quantity as an increment, bounded by what the note froze, anchored
 * on the order line, under the source 'document'.
 *
 * @param int      $lineId        The order line.
 * @param int      $itemId        The product the note froze.
 * @param int|null $combinationId The combination it froze, or null for the product itself.
 * @param float    $quantity      The note's own quantity.
 * @param float    $bound         The ordered quantity the note froze as its bound.
 *
 * @return float What the effect deducted.
 */
$noteEffect = static function (int $lineId, int $itemId, ?int $combinationId, float $quantity, float $bound) use ($k, $ctx, $documentBase, &$documentSeq): float {
    $documentSeq++;

    return round(num: (float) $k()->commitReservation(
        request: new CommitmentRequest(sourceType: 'document', sourceId: $documentBase + $documentSeq, lines: [[
            'item_id'        => $itemId,
            'combination_id' => $combinationId,
            'quantity'       => $quantity,
            'ordered'        => $bound,
            'line_id'        => $lineId,
            'mode'           => 'increment',
        ]]),
        context: $ctx,
    )['deducted_quantity'], precision: 4);
};

/**
 * Inside the fixture transaction: a credit note's stock effect on one order
 * line, a restore under the source 'document'.
 *
 * @param int      $lineId        The order line.
 * @param int      $itemId        The product the note froze.
 * @param int|null $combinationId The combination it froze, or null for the product itself.
 * @param float    $quantity      The quantity the note puts back.
 *
 * @return float What the effect restored.
 */
$creditEffect = static function (int $lineId, int $itemId, ?int $combinationId, float $quantity) use ($k, $ctx, $documentBase, &$documentSeq): float {
    $documentSeq++;

    return round(num: (float) $k()->restore(
        sourceType: 'document',
        sourceId: $documentBase + $documentSeq,
        lines: [['item_id' => $itemId, 'combination_id' => $combinationId, 'quantity' => $quantity, 'line_id' => $lineId]],
        context: $ctx,
    )['restored_quantity'], precision: 4);
};

/** What is out for an order line per source domain: its deductions less its restores. */
$lineOut = static function (int $lineId) use ($db, $p): array {
    $out = [];

    foreach ($db->setQuery(
        query: "SELECT source_type, -SUM(qty_change) AS net FROM `{$p}alfa_inventory_movements`"
            . " WHERE source_line_id = {$lineId} AND movement_type IN ('deduct', 'restore') GROUP BY source_type ORDER BY source_type",
    )->loadObjectList() ?: [] as $row) {
        $out[(string) $row->source_type] = round(num: (float) $row->net, precision: 4);
    }

    return $out;
};

/** Take a fixture order out of the trash: a live order, inside the arm's transaction only. */
$liveOrder = static function (int $orderId) use ($db, $p, $fx, $transactionOpen): void {
    if (!$transactionOpen()) {
        throw new \LogicException(message: 'the arm\'s transaction is no longer open, so no fixture order leaves the trash');
    }

    $db->setQuery(
        query: "UPDATE `{$p}alfa_orders` SET state = 1 WHERE id = {$orderId} AND customer_email = " . $db->quote(text: $fx->customerEmail()),
    )->execute();
};

// =============================================================================
// [E19h] A status change whose stock movement failed and stays owed names the failure
// =============================================================================
// Added 2026-10-08 (FROZEN-STACK, after-kernel LIST B8): neither refused for good
// nor waiting for reserved stock, a movement that failed is owed and retried; the
// admin status change says so in the failure's own words, escaped once.
echo "\n[E19h] the admin status change names a stock movement that failed and stays owed, its words escaped once\n";

try {
    $quiet = $plainDeducting(sendsNoMail: true);
    $cancelling = $statusFor(claim: StockPolicy::CLAIM_NONE);

    if ($quiet <= 0) {
        $skipped(reason: '[E19h] no published deducting order status on this site that requires no payment, notifies nobody, grants no download and issues nothing');
    } elseif ($cancelling <= 0) {
        $skipped(reason: '[E19h] no published cancellation status on this site');
    } else {
        $fx->begin();
        $pinPolicy();

        // A tracked combination holding 5, and a cancelled order of this run for 2 of it.
        $product = $variantProduct(labels: ['E19h plain'], columns: [['manage_stock' => 1]]);
        $combination = $product['combinations'][0];
        $fx->receive(itemId: $product['item'], combinationId: $combination, quantity: 5.0);
        $order = $fx->order(lines: [['item_id' => $product['item'], 'combination_id' => $combination, 'quantity' => 2]]);
        $orderId = $order['order_id'];
        $lineId = $order['line_ids'][0];
        $setStatus(orderId: $orderId, statusId: $cancelling);
        $stateCurrency(orderId: $orderId);
        $raisedKeys[] = InventoryEffectOutbox::orderNoticeKey(orderId: $orderId);

        // A package vetoes the commit of this order's stock, in words that carry markup.
        $vetoWords = 'E19h <b>vetoed</b> & held';
        $veto = static function (\Alfa\Component\Alfa\Administrator\Event\Inventory\InventoryBeforeCommitEvent $event) use ($orderId, $vetoWords): void {
            $request = $event->getRequest();

            if ($request->sourceType === 'order' && $request->sourceId === $orderId) {
                throw new \RuntimeException(message: $vetoWords);
            }
        };
        $dispatcher = $app->getDispatcher();
        $dispatcher->addListener('onInventoryBeforeCommit', $veto);

        // The order model's own step after it saved the order: it moves the order, the change's stock single runs
        // where the change's commit runs it, and the model says what is true afterwards.
        try {
            ['reports' => $reports, 'warnings' => $warnings, 'errors' => $errors, 'others' => $others] = $adminStatusChange(orderId: $orderId, target: $quiet);
        } finally {
            $dispatcher->removeListener('onInventoryBeforeCommit', $veto);
        }

        $owed = $obligation(sourceType: 'order_claim', sourceId: $orderId);
        $shown = Text::sprintf(
            'COM_ALFA_ORDER_STOCK_NOT_MOVED',
            htmlspecialchars(string: $vetoWords, flags: ENT_QUOTES, encoding: 'UTF-8'),
        );

        $check(label: '[E19h] the order model moves the order and reports once, after the change\'s stock single ran; the application\'s message queue then holds one warning, the failure inside COM_ALFA_ORDER_STOCK_NOT_MOVED (a resolved string), and nothing else; nothing moved; the stock claim stays owed, failed and claimable again, with the failure', got: [
            (int) $scalar(sql: "SELECT id_order_status FROM `{$p}alfa_orders` WHERE id = {$orderId}"),
            $reports,
            $warnings,
            $errors,
            $others,
            $lineMoves(lineId: $lineId),
            $record(itemId: $product['item'], combinationId: $combination, locationId: $defaultLocation),
            $owed['status'] ?? null,
            $owed['last_error'] ?? null,
            Text::_('COM_ALFA_ORDER_STOCK_NOT_MOVED') !== 'COM_ALFA_ORDER_STOCK_NOT_MOVED',
        ], want: [$quiet, [true], [$shown], [], [], [], [5.0, 0.0], InventoryEffectOutbox::STATUS_FAILED, $vetoWords, true]);
        $check(label: '[E19h] the failure\'s markup is in that warning escaped exactly once: no raw tag and no second escape', got: [
            substr_count(haystack: $warnings[0] ?? '', needle: 'E19h &lt;b&gt;vetoed&lt;/b&gt; &amp; held'),
            str_contains(haystack: $warnings[0] ?? '', needle: '<b>vetoed</b>'),
            str_contains(haystack: $warnings[0] ?? '', needle: '&amp;lt;'),
            str_contains(haystack: $warnings[0] ?? '', needle: '&amp;amp;'),
        ], want: [1, false, false, false]);
        // Added 2026-10-09 (FROZEN-STACK fix pass, review F1): the sentence keeps what the deferral said before
        // B8: the movement is still owed, Apply outstanding stock movements applies it, and stock is not adjusted by hand.
        $check(label: '[E19h] that warning says the movement stays owed, names Apply outstanding stock movements in Background, and says not to adjust the stock by hand', got: [
            str_contains(haystack: $warnings[0] ?? '', needle: 'The movement stays owed'),
            // The warning names the action and the Background screen it runs on.
            str_contains(haystack: $warnings[0] ?? '', needle: 'Apply outstanding stock movements in Background'),
            str_contains(haystack: $warnings[0] ?? '', needle: 'do not adjust the stock by hand'),
        ], want: [true, true, true]);

        // Control: with the veto gone, the next attempt applies the owed movement. It comes
        // once the wait of the failed try has passed.
        $claimWaitPassed($orderId);
        $retried = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $orderId, onlySourceType: 'order_claim');

        $check(label: '[E19h] control: once nothing vetoes it, the next drain applies the owed movement and the line is deducted', got: [
            $retried['applied'],
            $obligation(sourceType: 'order_claim', sourceId: $orderId)['status'] ?? null,
            $lineMoves(lineId: $lineId),
            $record(itemId: $product['item'], combinationId: $combination, locationId: $defaultLocation),
        ], want: [1, InventoryEffectOutbox::STATUS_APPLIED, [[-2.0, 'deduct', $combination]], [3.0, 0.0]]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E19h', e: $e);
} finally {
    $unpinPolicy();
    $armClose();
}

// =============================================================================
// [E19i] A status change whose stock movement is refused for good names the refusal, escaped once
// =============================================================================
// Added 2026-10-09 (FROZEN-STACK fix pass, review F6): a refusal is the inventory
// service's own text; the admin status change queues it inside
// COM_ALFA_ORDER_STOCK_REFUSED escaped once, as it does the other two reasons.
echo "\n[E19i] the admin status change names a stock movement refused for good, its words escaped once\n";

try {
    $quiet = $plainDeducting(sendsNoMail: true);
    $cancelling = $statusFor(claim: StockPolicy::CLAIM_NONE);

    if ($quiet <= 0) {
        $skipped(reason: '[E19i] no published deducting order status on this site that requires no payment, notifies nobody, grants no download and issues nothing');
    } elseif ($cancelling <= 0) {
        $skipped(reason: '[E19i] no published cancellation status on this site');
    } else {
        $fx->begin();
        $pinPolicy();

        // A tracked combination holding 5, and a cancelled order of this run for 2 of it.
        $product = $variantProduct(labels: ['E19i plain'], columns: [['manage_stock' => 1]]);
        $combination = $product['combinations'][0];
        $fx->receive(itemId: $product['item'], combinationId: $combination, quantity: 5.0);
        $order = $fx->order(lines: [['item_id' => $product['item'], 'combination_id' => $combination, 'quantity' => 2]]);
        $orderId = $order['order_id'];
        $lineId = $order['line_ids'][0];
        $setStatus(orderId: $orderId, statusId: $cancelling);
        $stateCurrency(orderId: $orderId);
        $raisedKeys[] = InventoryEffectOutbox::orderNoticeKey(orderId: $orderId);

        // The inventory service refuses this order's stock for good (its unit is
        // gone), in words that carry markup: a refusal that names no order line
        // reaches the operator in the service's own words.
        $refusedWords = 'E19i <b>refused</b> & gone';
        $refusal = new InventoryUnitException(itemId: $product['item'], combinationId: $combination, reason: InventoryUnitException::COMBINATION_GONE);
        (new \ReflectionProperty(\Exception::class, 'message'))->setValue($refusal, $refusedWords);
        $veto = static function (\Alfa\Component\Alfa\Administrator\Event\Inventory\InventoryBeforeCommitEvent $event) use ($orderId, $refusal): void {
            $request = $event->getRequest();

            if ($request->sourceType === 'order' && $request->sourceId === $orderId) {
                throw $refusal;
            }
        };
        $dispatcher = $app->getDispatcher();
        $dispatcher->addListener('onInventoryBeforeCommit', $veto);

        // The order model's own step after it saved the order: it moves the order, the change's stock single runs
        // where the change's commit runs it, and the model says what is true afterwards.
        try {
            ['reports' => $reports, 'warnings' => $warnings, 'errors' => $errors, 'others' => $others] = $adminStatusChange(orderId: $orderId, target: $quiet);
        } finally {
            $dispatcher->removeListener('onInventoryBeforeCommit', $veto);
        }

        $settled = $obligation(sourceType: 'order_claim', sourceId: $orderId);
        $shown = Text::sprintf(
            'COM_ALFA_ORDER_STOCK_REFUSED',
            htmlspecialchars(string: $refusedWords, flags: ENT_QUOTES, encoding: 'UTF-8'),
        );

        $check(label: '[E19i] the order model moves the order and reports once, after the change\'s stock single ran; the application\'s message queue then holds one warning, the refusal inside COM_ALFA_ORDER_STOCK_REFUSED (a resolved string), and nothing else; nothing moved; the stock claim is refused for good, with the refusal', got: [
            (int) $scalar(sql: "SELECT id_order_status FROM `{$p}alfa_orders` WHERE id = {$orderId}"),
            $reports,
            $warnings,
            $errors,
            $others,
            $lineMoves(lineId: $lineId),
            $record(itemId: $product['item'], combinationId: $combination, locationId: $defaultLocation),
            $settled['status'] ?? null,
            $settled['last_error'] ?? null,
            Text::_('COM_ALFA_ORDER_STOCK_REFUSED') !== 'COM_ALFA_ORDER_STOCK_REFUSED',
        ], want: [$quiet, [true], [$shown], [], [], [], [5.0, 0.0], InventoryEffectOutbox::STATUS_REFUSED, $refusedWords, true]);
        $check(label: '[E19i] the refusal\'s markup is in that warning escaped exactly once: no raw tag and no second escape', got: [
            substr_count(haystack: $warnings[0] ?? '', needle: 'E19i &lt;b&gt;refused&lt;/b&gt; &amp; gone'),
            str_contains(haystack: $warnings[0] ?? '', needle: '<b>refused</b>'),
            str_contains(haystack: $warnings[0] ?? '', needle: '&amp;lt;'),
            str_contains(haystack: $warnings[0] ?? '', needle: '&amp;amp;'),
        ], want: [1, false, false, false]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E19i', e: $e);
} finally {
    $unpinPolicy();
    $armClose();
}

// =============================================================================
// [E19j] A status change whose drain itself fails names the failure, escaped once
// =============================================================================
// Added 2026-10-09 (FROZEN-STACK close-out, review MR3): B8's other path. Not one
// movement failing (that is [E19h]) but the drain itself throwing after the status
// committed: its claim of the obligation fails. The status change keeps the
// failure's words and the operator reads them inside COM_ALFA_ORDER_STOCK_NOT_MOVED,
// escaped once; the movement stays owed.
echo "\n[E19j] the admin status change names a drain that failed after the status committed, its words escaped once\n";

try {
    $quiet = $plainDeducting(sendsNoMail: true);
    $cancelling = $statusFor(claim: StockPolicy::CLAIM_NONE);

    if ($quiet <= 0) {
        $skipped(reason: '[E19j] no published deducting order status on this site that requires no payment, notifies nobody, grants no download and issues nothing');
    } elseif ($cancelling <= 0) {
        $skipped(reason: '[E19j] no published cancellation status on this site');
    } else {
        $fx->begin();
        $pinPolicy();

        // A tracked combination holding 5, and a cancelled order of this run for 2 of it.
        $product = $variantProduct(labels: ['E19j plain'], columns: [['manage_stock' => 1]]);
        $combination = $product['combinations'][0];
        $fx->receive(itemId: $product['item'], combinationId: $combination, quantity: 5.0);
        $order = $fx->order(lines: [['item_id' => $product['item'], 'combination_id' => $combination, 'quantity' => 2]]);
        $orderId = $order['order_id'];
        $lineId = $order['line_ids'][0];
        $setStatus(orderId: $orderId, statusId: $cancelling);
        $stateCurrency(orderId: $orderId);
        $raisedKeys[] = InventoryEffectOutbox::orderNoticeKey(orderId: $orderId);

        // The drain's claim of an obligation (its UPDATE that stamps a claim token)
        // fails once, in words that carry markup and a quote.
        $drainWords = "E19j <i>claim</i> failed & 'q'";
        $injector = new class ($p, $drainWords) implements \Joomla\Database\QueryMonitorInterface {
            public int $thrown = 0;

            public function __construct(private string $prefix, private string $words)
            {
            }

            public function startQuery(string $sql, ?array $boundParams = null): void
            {
                if ($this->thrown > 0
                    || !preg_match('/^\s*UPDATE\s+`?' . preg_quote($this->prefix, '/') . 'alfa_inventory_effect_outbox`?\s.*`?claim_token`?\s*=\s*\'[0-9a-f]{32}\'/is', $sql)
                ) {
                    return;
                }

                $this->thrown++;

                throw new \RuntimeException($this->words);
            }

            public function stopQuery(): void
            {
            }
        };

        // The order model's own step after it saved the order: it moves the order, the change's stock single runs
        // where the change's commit runs it, and the model says what is true afterwards.
        $db->setMonitor($injector);

        try {
            ['reports' => $reports, 'warnings' => $warnings, 'errors' => $errors, 'others' => $others] = $adminStatusChange(orderId: $orderId, target: $quiet);
        } finally {
            $db->setMonitor(null);
        }

        $shown = Text::sprintf(
            'COM_ALFA_ORDER_STOCK_NOT_MOVED',
            htmlspecialchars(string: $drainWords, flags: ENT_QUOTES, encoding: 'UTF-8'),
        );

        $check(label: '[E19j] the drain\'s claim fails once after the status committed: the order model moves the order and reports once, after the change\'s stock single ran; the application\'s message queue then holds one warning, the failure inside COM_ALFA_ORDER_STOCK_NOT_MOVED, and nothing else; nothing moved', got: [
            $injector->thrown,
            (int) $scalar(sql: "SELECT id_order_status FROM `{$p}alfa_orders` WHERE id = {$orderId}"),
            $reports,
            $warnings,
            $errors,
            $others,
            $lineMoves(lineId: $lineId),
            $record(itemId: $product['item'], combinationId: $combination, locationId: $defaultLocation),
        ], want: [1, $quiet, [true], [$shown], [], [], [], [5.0, 0.0]]);
        $check(label: '[E19j] the failure\'s markup and quote are in that warning escaped exactly once: no raw tag and no second escape', got: [
            substr_count(haystack: $warnings[0] ?? '', needle: 'E19j &lt;i&gt;claim&lt;/i&gt; failed &amp; &#039;q&#039;'),
            str_contains(haystack: $warnings[0] ?? '', needle: '<i>claim</i>'),
            str_contains(haystack: $warnings[0] ?? '', needle: '&amp;lt;'),
            str_contains(haystack: $warnings[0] ?? '', needle: '&amp;amp;'),
        ], want: [1, false, false, false]);

        // Control: the movement stayed owed, and the next drain applies it.
        $retried = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $orderId, onlySourceType: 'order_claim');

        $check(label: '[E19j] control: the movement stayed owed; the next drain applies it and the line is deducted', got: [
            $retried['applied'],
            $obligation(sourceType: 'order_claim', sourceId: $orderId)['status'] ?? null,
            $lineMoves(lineId: $lineId),
            $record(itemId: $product['item'], combinationId: $combination, locationId: $defaultLocation),
        ], want: [1, InventoryEffectOutbox::STATUS_APPLIED, [[-2.0, 'deduct', $combination]], [3.0, 0.0]]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E19j', e: $e);
} finally {
    $db->setMonitor(null);
    $unpinPolicy();
    $armClose();
}

// =============================================================================
// [E20] A status commit deducts the order's own share of each line
// =============================================================================
echo "\n[E20] a status commit deducts the order's own share of each line: what a delivery note already has out is not taken again, whichever of the two moved first\n";

try {
    $deducting = $statusFor(claim: StockPolicy::CLAIM_PHYSICAL);
    $cancelling = $statusFor(claim: StockPolicy::CLAIM_NONE);
    $holding = $statusFor(claim: StockPolicy::CLAIM_RESERVATION);

    if ($deducting <= 0 || $cancelling <= 0) {
        $skipped(reason: '[E20] ' . ($deducting <= 0 ? 'no published deducting order status on this site' : 'no published cancellation status on this site'));
    } else {
        $fx->begin();
        $pinPolicy();

        /** A plain tracked product holding 10 and a one-line order of this run for $quantity of it. */
        $stageLine = static function (int $quantity) use ($fx): array {
            $item = $fx->item(columns: []);
            $fx->receive(itemId: $item, combinationId: null, quantity: 10.0);
            $order = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => $quantity]]);

            return ['item' => $item, 'order' => $order['order_id'], 'line' => $order['line_ids'][0]];
        };
        $claimStatus = static fn (int $orderId): ?string => $obligation(sourceType: 'order_claim', sourceId: $orderId)['status'] ?? null;

        // (a) A cancelled order whose whole line a delivery note shipped is
        // forced into a deducting status.
        $a = $stageLine(quantity: 2);
        $setStatus(orderId: $a['order'], statusId: $cancelling);
        $noted = $noteEffect(lineId: $a['line'], itemId: $a['item'], combinationId: null, quantity: 2.0, bound: 2.0);
        $forced = $moveOrder(orderId: $a['order'], statusId: $deducting);

        $check(label: '[E20a] a cancelled order, a delivery note for its whole line, then a deducting status: the claim is applied and deducts nothing more, the line\'s 2 are out once', got: [
            $noted,
            $forced['applied'],
            $forced['failed'],
            $claimStatus(orderId: $a['order']),
            $lineOut(lineId: $a['line']),
            $record(itemId: $a['item'], combinationId: 0, locationId: $defaultLocation),
        ], want: [2.0, 1, 0, InventoryEffectOutbox::STATUS_APPLIED, ['document' => 2.0], [8.0, 0.0]]);

        // (b) The same from a status that holds reservations: the note ships
        // the reserved units, and the order then owes nothing; with a note for
        // part of the line the order deducts the rest from its own reservation.
        if ($holding <= 0) {
            $skipped(reason: '[E20b] no published reserving order status on this site');
        } else {
            $b = $stageLine(quantity: 2);
            $moveOrder(orderId: $b['order'], statusId: $holding);
            $heldBefore = $lineHold(lineId: $b['line'], itemId: $b['item'], combinationId: 0);
            $noteEffect(lineId: $b['line'], itemId: $b['item'], combinationId: null, quantity: 2.0, bound: 2.0);
            $moved = $moveOrder(orderId: $b['order'], statusId: $deducting);

            $check(label: '[E20b] an order holding its reservation, a delivery note for its whole line, then a deducting status: the note shipped the reserved units and the order deducts nothing more', got: [
                $heldBefore,
                $moved['applied'],
                $lineOut(lineId: $b['line']),
                $lineHold(lineId: $b['line'], itemId: $b['item'], combinationId: 0),
                $record(itemId: $b['item'], combinationId: 0, locationId: $defaultLocation),
            ], want: [2.0, 1, ['document' => 2.0], 0.0, [8.0, 0.0]]);

            $part = $stageLine(quantity: 3);
            $moveOrder(orderId: $part['order'], statusId: $holding);
            $noteEffect(lineId: $part['line'], itemId: $part['item'], combinationId: null, quantity: 2.0, bound: 3.0);
            $moved = $moveOrder(orderId: $part['order'], statusId: $deducting);

            $check(label: '[E20b] a delivery note for 2 of a line of 3: the order deducts the 1 the note left, from its own reservation, and holds nothing after', got: [
                $moved['applied'],
                $lineOut(lineId: $part['line']),
                $lineHold(lineId: $part['line'], itemId: $part['item'], combinationId: 0),
                $record(itemId: $part['item'], combinationId: 0, locationId: $defaultLocation),
            ], want: [1, ['document' => 2.0, 'order' => 1.0], 0.0, [7.0, 0.0]]);
        }

        // (c) The status commit is refused whole for stock another order
        // reserves and stays owed; a delivery note ships the line that is free;
        // the other order lets go and the owed claim is applied.
        $blocked = $fx->item(columns: []);
        $free = $fx->item(columns: []);
        $fx->receive(itemId: $blocked, combinationId: null, quantity: 5.0);
        $fx->receive(itemId: $free, combinationId: null, quantity: 5.0);
        $holder = $fx->order(lines: [['item_id' => $blocked, 'combination_id' => null, 'quantity' => 3]]);
        $k()->reserve(
            lines: [['item_id' => $blocked, 'combination_id' => null, 'quantity' => 3.0, 'line_id' => $holder['line_ids'][0]]],
            sourceType: 'order',
            sourceId: $holder['order_id'],
            context: $ctx,
        );
        $owing = $fx->order(lines: [
            ['item_id' => $blocked, 'combination_id' => null, 'quantity' => 3],
            ['item_id' => $free, 'combination_id' => null, 'quantity' => 1],
        ]);
        [$blockedLine, $freeLine] = $owing['line_ids'];
        $raisedKeys[] = InventoryEffectOutbox::orderNoticeKey(orderId: $owing['order_id']);
        $refusedCommit = $moveOrder(orderId: $owing['order_id'], statusId: $deducting);

        $check(label: '[E20c] precondition: the status commit is refused whole for the reserved stock and stays owed; neither line moved', got: [
            $refusedCommit['applied'],
            $refusedCommit['failed'],
            isset($refusedCommit['reservedFloor'][$owing['order_id']]),
            $claimStatus(orderId: $owing['order_id']),
            $lineOut(lineId: $blockedLine),
            $lineOut(lineId: $freeLine),
        ], want: [0, 1, true, InventoryEffectOutbox::STATUS_FAILED, [], []]);

        $noted = $noteEffect(lineId: $freeLine, itemId: $free, combinationId: null, quantity: 1.0, bound: 1.0);
        $k()->release(sourceType: 'order', sourceId: $holder['order_id'], context: $ctx);
        // The next drain comes once the wait of the failed try has passed.
        $claimWaitPassed($owing['order_id']);
        $owedApplied = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $owing['order_id'], onlySourceType: 'order_claim');

        $check(label: '[E20c] the delivery note ships the free line; once the other order lets go, the owed claim is applied: the noted line stays at its 1, the blocked line is deducted', got: [
            $noted,
            $owedApplied['applied'],
            $claimStatus(orderId: $owing['order_id']),
            $lineOut(lineId: $freeLine),
            $record(itemId: $free, combinationId: 0, locationId: $defaultLocation),
            $lineOut(lineId: $blockedLine),
            $record(itemId: $blocked, combinationId: 0, locationId: $defaultLocation),
        ], want: [1.0, 1, InventoryEffectOutbox::STATUS_APPLIED, ['document' => 1.0], [4.0, 0.0], ['order' => 3.0], [2.0, 0.0]]);

        // (d) The reverse order: the status first, then the note.
        $d = $stageLine(quantity: 2);
        $moved = $moveOrder(orderId: $d['order'], statusId: $deducting);
        $noted = $noteEffect(lineId: $d['line'], itemId: $d['item'], combinationId: null, quantity: 2.0, bound: 2.0);

        $check(label: '[E20d] the status first, then the delivery note: the order deducted the line and the note deducts nothing', got: [
            $moved['applied'],
            $noted,
            $lineOut(lineId: $d['line']),
            $record(itemId: $d['item'], combinationId: 0, locationId: $defaultLocation),
        ], want: [1, 0.0, ['order' => 2.0], [8.0, 0.0]]);

        // (e) A credit note counts as a negative figure among what other
        // sources have out. The order deducted its line and a credit note put
        // one unit back: applying the claim again takes nothing more.
        $credited = $creditEffect(lineId: $d['line'], itemId: $d['item'], combinationId: null, quantity: 1.0);
        $again = $moveOrder(orderId: $d['order'], statusId: $deducting);

        $check(label: '[E20e] the order deducted its line and a credit note put 1 back: the claim applied again deducts nothing, and the returned unit stays on the shelf', got: [
            $credited,
            $again['applied'],
            $lineOut(lineId: $d['line']),
            $record(itemId: $d['item'], combinationId: 0, locationId: $defaultLocation),
        ], want: [1.0, 1, ['document' => -1.0, 'order' => 2.0], [9.0, 0.0]]);

        // A delivery note, then a credit note for one unit, then the status:
        // the documents have 1 out, so the order's share is the other 1.
        $e = $stageLine(quantity: 2);
        $setStatus(orderId: $e['order'], statusId: $cancelling);
        $noteEffect(lineId: $e['line'], itemId: $e['item'], combinationId: null, quantity: 2.0, bound: 2.0);
        $creditEffect(lineId: $e['line'], itemId: $e['item'], combinationId: null, quantity: 1.0);
        $moved = $moveOrder(orderId: $e['order'], statusId: $deducting);

        $check(label: '[E20e] a delivery note for 2, a credit note for 1, then a deducting status: the line\'s net deduction is its ordered 2, never more', got: [
            $moved['applied'],
            array_sum(array: $lineOut(lineId: $e['line'])),
            $lineOut(lineId: $e['line']),
            $record(itemId: $e['item'], combinationId: 0, locationId: $defaultLocation),
        ], want: [1, 2.0, ['document' => 1.0, 'order' => 1.0], [8.0, 0.0]]);

        // (f) Measured, not a rule of its own: a delivery note is issued but its
        // stock effect has not run when the status commits. No movement of the
        // note exists yet, so the order deducts the whole line; the note's
        // effect, applied afterwards, is capped by the line's net of every
        // source and deducts nothing.
        $f = $stageLine(quantity: 2);
        $moved = $moveOrder(orderId: $f['order'], statusId: $deducting);
        $afterCommit = [$lineOut(lineId: $f['line']), $record(itemId: $f['item'], combinationId: 0, locationId: $defaultLocation)];
        $late = $noteEffect(lineId: $f['line'], itemId: $f['item'], combinationId: null, quantity: 2.0, bound: 2.0);

        $check(label: '[E20f] measured: with the note\'s effect still to run, the status commit deducts the whole line; the note\'s effect then deducts nothing, and the line\'s 2 are out once, under the order', got: [
            $moved['applied'],
            $afterCommit,
            $late,
            $lineOut(lineId: $f['line']),
            $record(itemId: $f['item'], combinationId: 0, locationId: $defaultLocation),
        ], want: [1, [['order' => 2.0], [8.0, 0.0]], 0.0, ['order' => 2.0], [8.0, 0.0]]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E20', e: $e);
} finally {
    $unpinPolicy();
    $armClose();
}

// ── an order line that would wait for stock without a reservation ───────────

/**
 * The first published order status that holds reservations and that an order
 * can be moved into with nothing else happening: it is neither a completion nor
 * a cancellation, requires no payment, grants no download and issues no
 * document; 0 when the site has none. A move that cannot be made silent asks for
 * a status that also notifies neither the customer nor an administrator.
 *
 * @param bool $sendsNoMail Whether the status must also send no mail on entry.
 */
$plainHolding = static function (bool $sendsNoMail) use ($db, $p): int {
    $statusId = (int) $db->setQuery(
        query: "SELECT s.id FROM `{$p}alfa_orders_statuses` s"
        . ' WHERE s.state = 1 AND s.stock_operation = 1 AND s.is_cancelled = 0 AND s.is_completed = 0'
        . ' AND s.requires_paid = 0 AND s.grants_downloads = 0 AND s.issues_delivery_note = 0'
        . " AND (s.issues_doc_rules IS NULL OR s.issues_doc_rules IN ('', '[]', '{}'))"
        . ($sendsNoMail
            ? ' AND s.notify_customer = 0'
                . " AND NOT EXISTS (SELECT 1 FROM `{$p}alfa_orderstatus_recipients` r WHERE r.id_orderstatus = s.id)"
            : '')
        . ' ORDER BY s.ordering, s.id',
        offset: 0,
        limit: 1,
    )->loadResult();

    return $statusId > 0 && StockPolicy::claimFor(statusId: $statusId) === StockPolicy::CLAIM_RESERVATION ? $statusId : 0;
};

/** The sentence the operator reads for one line that would wait for stock without a reservation. */
$unheldSentence = static fn (int $lineId, int $itemId, int $combinationId, string $quantity): string => Text::sprintf(
    'COM_ALFA_ORDER_CLAIM_UNHELD',
    $lineId,
    InventoryUnitException::labelFor(itemId: $itemId, combinationId: $combinationId),
    $quantity,
);

/** The refusals an order's timeline carries, oldest first, as [summary, reason]. */
$refusedMoves = static function (int $orderId) use ($db, $p): array {
    return array_map(
        callback: static fn (object $row): array => [
            (string) $row->summary,
            (string) (((array) json_decode(json: (string) $row->context, associative: true))['reason'] ?? ''),
        ],
        array: $db->setQuery(
            query: "SELECT summary, context FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId}"
                . " AND event = 'order.transition_refused' ORDER BY id",
        )->loadObjectList() ?: [],
    );
};

// =============================================================================
// [E21] An order line placed as a stock claim never waits without a reservation
// =============================================================================
echo "\n[E21] an order line placed as a stock claim never waits for its stock without a reservation: a status that holds reservations refuses the order before it is saved\n";

try {
    $holding = $plainHolding(sendsNoMail: false);
    $deducting = $plainDeducting(sendsNoMail: false);
    $cancelling = $statusFor(claim: StockPolicy::CLAIM_NONE);

    if ($holding <= 0 || $deducting <= 0 || $cancelling <= 0) {
        $skipped(reason: '[E21] ' . match (true) {
            $holding <= 0    => 'no published reserving order status on this site that requires no payment, grants no download and issues nothing',
            $deducting <= 0  => 'no published deducting order status on this site that requires no payment, grants no download and issues nothing',
            default          => 'no published cancellation status on this site',
        });
    } else {
        $fx->begin();
        $pinPolicy();

        /**
         * A product whose combination tracks stock and holds 5, and a live
         * one-line order of this run for $quantity of it, placed as a stock claim.
         */
        $stageClaim = static function (int $quantity) use ($fx, $liveOrder, $stateCurrency, &$raisedKeys): array {
            $item = $fx->item(columns: []);
            $variant = $fx->combination(itemId: $item, columns: ['manage_stock' => 1]);
            $fx->combination(itemId: $item, columns: ['manage_stock' => 1]);
            $fx->receive(itemId: $item, combinationId: $variant, quantity: 5.0);
            $order = $fx->order(lines: [['item_id' => $item, 'combination_id' => $variant, 'quantity' => $quantity]]);
            $liveOrder(orderId: $order['order_id']);
            $stateCurrency(orderId: $order['order_id']);
            $raisedKeys[] = InventoryEffectOutbox::orderNoticeKey(orderId: $order['order_id']);

            return ['item' => $item, 'variant' => $variant, 'order' => $order['order_id'], 'line' => $order['line_ids'][0]];
        };
        $statusOf = static fn (int $orderId): int => (int) $scalar(sql: "SELECT id_order_status FROM `{$p}alfa_orders` WHERE id = {$orderId}");
        $transition = static fn (int $orderId, int $statusId): Transition => Transition::for(orderId: $orderId)
            ->to(statusId: $statusId)
            ->force()
            ->silent()
            ->note(note: InventoryFixtures::MARKER . ' ' . $token . ' E21');

        // The order holds its reservation, is cancelled (the reservation is
        // released), and the variant then stops tracking stock: the inventory
        // service allows the switch, since a cancelled order is not open.
        $s = $stageClaim(quantity: 2);
        $reserved = $moveOrder(orderId: $s['order'], statusId: $holding);
        $heldThen = [$lineHold(lineId: $s['line'], itemId: $s['item'], combinationId: $s['variant']), $record(itemId: $s['item'], combinationId: $s['variant'], locationId: $defaultLocation)];
        $cancelled = $moveOrder(orderId: $s['order'], statusId: $cancelling);
        $switched = $k()->changeTracking(itemId: $s['item'], combinationId: $s['variant'], value: 0, openingTargets: null, context: $ctx);

        $check(label: '[E21] precondition: the line was placed as a stock claim and held its 2; cancelled, it holds nothing; the variant is then switched to untracked through the inventory service, which allows it', got: [
            $placement(lineId: $s['line']),
            $reserved['applied'],
            $heldThen,
            $cancelled['applied'],
            $lineHold(lineId: $s['line'], itemId: $s['item'], combinationId: $s['variant']),
            $record(itemId: $s['item'], combinationId: $s['variant'], locationId: $defaultLocation),
            $switched['operation_id'] !== null,
        ], want: [[$s['order'], $s['item'], $s['variant'], 1], 1, [2.0, [5.0, 2.0]], 1, 0.0, [5.0, 0.0], true]);

        $sentence = $unheldSentence(lineId: $s['line'], itemId: $s['item'], combinationId: $s['variant'], quantity: '2');
        $reason = rtrim(string: $sentence, characters: '.');

        $check(label: '[E21] the check a screen makes before it saves names the line, its unit and the 2 a reservation would cover, in a resolved string, and gives up the sentence\'s full stop', got: [
            Transition::refusalReason(orderId: $s['order'], toStatusId: $holding),
            str_contains(haystack: $sentence, needle: '#' . $s['line'] . ' '),
            str_contains(haystack: $sentence, needle: 'COM_ALFA_'),
            str_ends_with(haystack: $sentence, needle: '.'),
        ], want: [$reason, true, false, true]);

        $before = [$obligation(sourceType: 'order_claim', sourceId: $s['order']), $orderFootprint(orderId: $s['order'])];
        $refusedBefore = \count(value: $refusedMoves(orderId: $s['order']));
        $back = $transition(orderId: $s['order'], statusId: $holding);
        $moved = $back->save();
        $told = $refusedMoves(orderId: $s['order']);

        $check(label: '[E21] bringing the order back into the status that holds reservations is refused before the status is saved: the status is unchanged, its stock claim is not queued again, nothing is reserved or moved, and one timeline entry carries the reason', got: [
            $moved,
            $statusOf(orderId: $s['order']),
            [$obligation(sourceType: 'order_claim', sourceId: $s['order']), $orderFootprint(orderId: $s['order'])],
            $record(itemId: $s['item'], combinationId: $s['variant'], locationId: $defaultLocation),
            \count(value: $told) - $refusedBefore,
            $told === [] ? null : end(array: $told),
        ], want: [false, $cancelling, $before, [5.0, 0.0], 1, [
            // Re-authored (copy-clean 2026-10-12, owner ruling): the timeline refusal reads 'Refused A -> B: ...'.
            mb_substr(string: 'Refused ' . $cancelling . ' -> ' . $holding . ': ' . $reason, start: 0, length: 500),
            $reason,
        ]]);

        // A status that deducts is still allowed: the line deducts as it was placed.
        $ship = $transition(orderId: $s['order'], statusId: $deducting);
        $shipped = $ship->save();
        // The change's stock single, run as the change's commit runs it.
        $runStockSingle(orderId: $s['order']);

        $check(label: '[E21] a deducting status is still allowed, and the line deducts as it was placed', got: [
            Transition::refusalReason(orderId: $s['order'], toStatusId: $deducting),
            $shipped,
            $statusOf(orderId: $s['order']),
            $ship->getStockResult(),
            $lineMoves(lineId: $s['line']),
            $record(itemId: $s['item'], combinationId: $s['variant'], locationId: $defaultLocation),
        ], want: [null, true, $deducting, ['action' => 'deducted', 'count' => 1], [[-2.0, 'deduct', $s['variant']]], [3.0, 0.0]]);

        // The shipped order is refused the way back as well.
        $return = $transition(orderId: $s['order'], statusId: $holding);
        $returned = $return->save();

        $check(label: '[E21] the shipped order moved back to the status that holds reservations is refused too: its units stay out and nothing is reserved', got: [
            Transition::refusalReason(orderId: $s['order'], toStatusId: $holding),
            $returned,
            $statusOf(orderId: $s['order']),
            $lineMoves(lineId: $s['line']),
            $lineHold(lineId: $s['line'], itemId: $s['item'], combinationId: $s['variant']),
            $record(itemId: $s['item'], combinationId: $s['variant'], locationId: $defaultLocation),
        ], want: [$reason, false, $deducting, [[-2.0, 'deduct', $s['variant']]], 0.0, [3.0, 0.0]]);

        // Stock tracking is switched back on with the quantity on hand: the
        // move is accepted, the order's units come back and the line is reserved.
        $k()->changeTracking(itemId: $s['item'], combinationId: $s['variant'], value: 1, openingTargets: [$defaultLocation => 3.0], context: $ctx);
        $accept = $transition(orderId: $s['order'], statusId: $holding);
        $accepted = $accept->save();
        $runStockSingle(orderId: $s['order']);

        $check(label: '[E21] once the variant tracks stock again the same move is accepted: the status is saved, the order\'s 2 come back and the line holds them reserved', got: [
            $accepted,
            $statusOf(orderId: $s['order']),
            $accept->getStockResult(),
            $lineMoves(lineId: $s['line']),
            $lineHold(lineId: $s['line'], itemId: $s['item'], combinationId: $s['variant']),
            $record(itemId: $s['item'], combinationId: $s['variant'], locationId: $defaultLocation),
            Transition::refusalReason(orderId: $s['order'], toStatusId: $holding),
        ], want: [true, $holding, ['action' => 'reserved', 'count' => 0], [[-2.0, 'deduct', $s['variant']], [2.0, 'restore', $s['variant']]], 2.0, [5.0, 2.0], null]);

        // What is counted: a line a delivery note shipped in full needs no
        // reservation; one shipped in part counts for the rest.
        $full = $stageClaim(quantity: 2);
        $setStatus(orderId: $full['order'], statusId: $cancelling);
        $noteEffect(lineId: $full['line'], itemId: $full['item'], combinationId: $full['variant'], quantity: 2.0, bound: 2.0);
        $fx->setManageStock(itemId: $full['item'], combinationId: $full['variant'], value: 0);
        $partly = $stageClaim(quantity: 3);
        $setStatus(orderId: $partly['order'], statusId: $cancelling);
        $noteEffect(lineId: $partly['line'], itemId: $partly['item'], combinationId: $partly['variant'], quantity: 1.0, bound: 3.0);
        $fx->setManageStock(itemId: $partly['item'], combinationId: $partly['variant'], value: 0);

        $check(label: '[E21] a line a delivery note shipped in full is not counted; one shipped for 1 of its 3 is refused for the other 2; neither is refused a deducting status or a cancellation', got: [
            Transition::refusalReason(orderId: $full['order'], toStatusId: $holding),
            Transition::refusalReason(orderId: $partly['order'], toStatusId: $holding),
            Transition::refusalReason(orderId: $partly['order'], toStatusId: $deducting),
            InventoryBridge::unheldClaimRefusal(orderId: $partly['order'], claim: StockPolicy::CLAIM_NONE, lock: false),
            InventoryBridge::unheldClaimRefusal(orderId: $partly['order'], claim: StockPolicy::CLAIM_RESERVATION, lock: true),
        ], want: [
            null,
            rtrim(string: $unheldSentence(lineId: $partly['line'], itemId: $partly['item'], combinationId: $partly['variant'], quantity: '2'), characters: '.'),
            null,
            null,
            $unheldSentence(lineId: $partly['line'], itemId: $partly['item'], combinationId: $partly['variant'], quantity: '2'),
        ]);

        // The hold is judged again where it is taken. An order of this run is
        // pointed at the status raw, with its variant untracked, the state a
        // tracking switch saved between the gate and the hold would leave: its
        // stock claim stays owed with the sentence, and nothing is reserved.
        $raced = $stageClaim(quantity: 2);
        $setStatus(orderId: $raced['order'], statusId: $cancelling);
        $fx->setManageStock(itemId: $raced['item'], combinationId: $raced['variant'], value: 0);
        $owed = $moveOrder(orderId: $raced['order'], statusId: $holding);
        $racedSentence = $unheldSentence(lineId: $raced['line'], itemId: $raced['item'], combinationId: $raced['variant'], quantity: '2');
        $owedRow = $obligation(sourceType: 'order_claim', sourceId: $raced['order']);

        $check(label: '[E21] an order that reached the status without the gate has its stock claim judged again where the hold is taken: it stays owed (failed, claimable again) with the sentence, and nothing is reserved', got: [
            $owed['applied'],
            $owed['failed'],
            $owed['refused'],
            $owed['errors'],
            $owedRow['status'] ?? null,
            $owedRow['last_error'] ?? null,
            $lineHold(lineId: $raced['line'], itemId: $raced['item'], combinationId: $raced['variant']),
            $record(itemId: $raced['item'], combinationId: $raced['variant'], locationId: $defaultLocation),
        ], want: [
            0,
            1,
            0,
            [$raced['order'] => $racedSentence],
            InventoryEffectOutbox::STATUS_FAILED,
            mb_substr(string: $racedSentence, start: 0, length: 500),
            0.0,
            [5.0, 0.0],
        ]);

        $fx->setManageStock(itemId: $raced['item'], combinationId: $raced['variant'], value: 1);
        // The next drain comes once the wait of the failed try has passed.
        $claimWaitPassed($raced['order']);
        $retried = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $raced['order'], onlySourceType: 'order_claim');

        $check(label: '[E21] once the variant tracks stock again, the next drain applies that claim and the line is reserved', got: [
            $retried['applied'],
            $obligation(sourceType: 'order_claim', sourceId: $raced['order'])['status'] ?? null,
            $lineHold(lineId: $raced['line'], itemId: $raced['item'], combinationId: $raced['variant']),
            $record(itemId: $raced['item'], combinationId: $raced['variant'], locationId: $defaultLocation),
        ], want: [1, InventoryEffectOutbox::STATUS_APPLIED, 2.0, [5.0, 2.0]]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E21', e: $e);
} finally {
    $unpinPolicy();
    $armClose();
}

// =============================================================================
// [E21b] The admin save asked for that status says why, escaped once
// =============================================================================
// Added 2026-10-08 (FROZEN-STACK, after-kernel LIST B6): the order screen's save
// checks the status before it writes the order, and its refusal names the unit,
// whose label can carry markup, in a queue the page renders as HTML.
echo "\n[E21b] the admin save asked for a status that holds reservations, which the order cannot enter, says why with the unit's label escaped once\n";

/** Forget the statuses read so far: the arm's own status row exists only inside its transaction. */
$forgetStatuses = static function (): void {
    (new \ReflectionProperty(AlfaHelper::class, 'orderStatusesCache'))->setValue(null, null);
    \Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper::clearCache();
};

try {
    $cancelling = $statusFor(claim: StockPolicy::CLAIM_NONE);

    if ($superId <= 0) {
        $skipped(reason: '[E21b] no unblocked Super User on this site to change an order\'s status');
    } elseif ($cancelling <= 0) {
        $skipped(reason: '[E21b] no published cancellation status on this site');
    } else {
        $fx->begin();
        $pinPolicy();

        // A published status that holds reservations, notifies nobody, issues
        // nothing and asks no payment: a row of this arm's transaction, gone with
        // its rollback (the shop may publish none).
        $holdingRow = (object) [
            'color' => '#000', 'bg_color' => '#eee', 'stock_operation' => 1, 'is_initial' => 0, 'is_cancelled' => 0,
            'is_completed' => 0, 'notify_customer' => 0, 'issues_doc_rules' => '', 'issues_delivery_note' => 0,
            'attach_document_pdf' => 0, 'requires_paid' => 0, 'allow_unpaid_exception' => 0, 'grants_downloads' => 0,
            'documents_require_paid' => 0, 'state' => 1, 'modified' => gmdate('Y-m-d H:i:s'), 'ordering' => 9999,
        ];
        $db->insertObject('#__alfa_orders_statuses', $holdingRow, 'id');
        $holding = (int) ($holdingRow->id ?? 0);

        if ($holding <= 0) {
            throw new \RuntimeException('the arm\'s reserving status has no id: the arm stops');
        }

        $forgetStatuses();

        // A tracked combination whose label carries markup holds 5; a live order of
        // this run for 2 of it, placed as a stock claim, holds its reservation, is
        // cancelled, and the combination then stops tracking stock.
        $product = $variantProduct(labels: ['E21b <i>untracked</i> & co'], columns: [['manage_stock' => 1]]);
        $variant = $product['combinations'][0];
        $fx->receive(itemId: $product['item'], combinationId: $variant, quantity: 5.0);
        $order = $fx->order(lines: [['item_id' => $product['item'], 'combination_id' => $variant, 'quantity' => 2]]);
        $orderId = $order['order_id'];
        $lineId = $order['line_ids'][0];
        $liveOrder(orderId: $orderId);
        $stateCurrency(orderId: $orderId);
        $raisedKeys[] = InventoryEffectOutbox::orderNoticeKey(orderId: $orderId);
        $reserved = $moveOrder(orderId: $orderId, statusId: $holding);
        $heldThen = $lineHold(lineId: $lineId, itemId: $product['item'], combinationId: $variant);
        $cancelled = $moveOrder(orderId: $orderId, statusId: $cancelling);
        $switched = $k()->changeTracking(itemId: $product['item'], combinationId: $variant, value: 0, openingTargets: null, context: $ctx);
        $reason = rtrim(string: $unheldSentence(lineId: $lineId, itemId: $product['item'], combinationId: $variant, quantity: '2'), characters: '.');

        $check(label: '[E21b] precondition: the line held its 2 and was released by the cancellation; the combination stopped tracking stock; the status check names the unit, with its markup', got: [
            $reserved['applied'],
            $heldThen,
            $cancelled['applied'],
            $switched['operation_id'] !== null,
            Transition::refusalReason(orderId: $orderId, toStatusId: $holding),
            str_contains(haystack: $reason, needle: 'E21b <i>untracked</i> & co'),
        ], want: [1, 2.0, 1, true, $reason, true]);

        // The order screen's save, asked for that status.
        $model = $app->bootComponent(component: 'com_alfa')->getMVCFactory()
            ->createModel(name: 'Order', prefix: 'Administrator', config: ['ignore_request' => true]);
        $app->getMessageQueue(clear: true);
        $saved = (bool) $model->save($model->prefillData($orderId, ['id_order_status' => $holding]));
        $errors = [];

        foreach ($app->getMessageQueue(clear: true) as $message) {
            if (($message['type'] ?? '') === 'error') {
                $errors[] = (string) $message['message'];
            }
        }

        $check(label: '[E21b] the save is refused before it writes: the order keeps its status, and exactly one error is queued, COM_ALFA_ERROR_ORDER_STATUS_REFUSED around the reason', got: [
            $saved,
            (int) $scalar(sql: "SELECT id_order_status FROM `{$p}alfa_orders` WHERE id = {$orderId}"),
            $errors,
        ], want: [false, $cancelling, [Text::sprintf('COM_ALFA_ERROR_ORDER_STATUS_REFUSED', htmlspecialchars(string: $reason, flags: ENT_QUOTES, encoding: 'UTF-8'))]]);
        $check(label: '[E21b] the unit\'s label, which carries markup, is in that error escaped exactly once: no raw tag and no second escape', got: [
            substr_count(haystack: $errors[0] ?? '', needle: 'E21b &lt;i&gt;untracked&lt;/i&gt; &amp; co'),
            str_contains(haystack: $errors[0] ?? '', needle: '<i>untracked</i>'),
            str_contains(haystack: $errors[0] ?? '', needle: '&amp;lt;'),
            str_contains(haystack: $errors[0] ?? '', needle: '&amp;amp;'),
        ], want: [1, false, false, false]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E21b', e: $e);
} finally {
    $unpinPolicy();
    $armClose();
    $forgetStatuses();
}

// =============================================================================
// [E22] Restoring an order from the trash
// =============================================================================
echo "\n[E22] an order trashed in a status that holds reservations is asked the same before it comes back from the trash\n";

try {
    $holding = $statusFor(claim: StockPolicy::CLAIM_RESERVATION);
    $deducting = $statusFor(claim: StockPolicy::CLAIM_PHYSICAL);

    if ($holding <= 0 || $deducting <= 0) {
        $skipped(reason: '[E22] ' . ($holding <= 0 ? 'no published reserving order status on this site' : 'no published deducting order status on this site'));
    } elseif ($superId <= 0) {
        $skipped(reason: '[E22] no unblocked Super User on this site to restore an order as');
    } else {
        $fx->begin();

        // Two orders of this run, in the trash as every fixture order is made:
        // one in a status that holds reservations, one in a deducting status,
        // each selling 2 of a variant whose label carries markup. Nothing is
        // reserved for either, and a trashed order is not open, so the
        // inventory service lets the variant stop tracking stock.
        $product = $variantProduct(labels: ['E22 <i>kept</i> & co'], columns: [['manage_stock' => 1]]);
        $variant = $product['combinations'][0];
        $fx->receive(itemId: $product['item'], combinationId: $variant, quantity: 5.0);
        $waiting = $fx->order(lines: [['item_id' => $product['item'], 'combination_id' => $variant, 'quantity' => 2]]);
        $shipping = $fx->order(lines: [['item_id' => $product['item'], 'combination_id' => $variant, 'quantity' => 2]]);
        $setStatus(orderId: $waiting['order_id'], statusId: $holding);
        $setStatus(orderId: $shipping['order_id'], statusId: $deducting);
        $switched = $k()->changeTracking(itemId: $product['item'], combinationId: $variant, value: 0, openingTargets: null, context: $ctx);
        $stateOf = static fn (int $orderId): int => (int) $scalar(sql: "SELECT state FROM `{$p}alfa_orders` WHERE id = {$orderId}");
        $sentence = $unheldSentence(lineId: $waiting['line_ids'][0], itemId: $product['item'], combinationId: $variant, quantity: '2');

        $check(label: '[E22] precondition: both orders are in the trash; the variant is switched to untracked through the inventory service; the order bridge refuses the one whose status holds reservations, naming its line and the unit as it is, markup included', got: [
            [$stateOf(orderId: $waiting['order_id']), $stateOf(orderId: $shipping['order_id'])],
            $switched['operation_id'] !== null,
            InventoryBridge::untrashRefusal(orderId: $waiting['order_id']),
            InventoryBridge::untrashRefusal(orderId: $shipping['order_id']),
            str_contains(haystack: $sentence, needle: 'E22 <i>kept</i> & co'),
        ], want: [[-2, -2], true, $sentence, null, true]);

        // The orders list's own step: the list controller hands the selected
        // ids to the order model's publish.
        $model = $app->bootComponent(component: 'com_alfa')->getMVCFactory()
            ->createModel(name: 'Order', prefix: 'Administrator', config: ['ignore_request' => true]);
        $app->getMessageQueue(clear: true);
        $selected = [$waiting['order_id'], $shipping['order_id']];
        $restored = $model->publish(pks: $selected, value: 1);
        $warnings = [];

        foreach ($app->getMessageQueue(clear: true) as $message) {
            if (($message['type'] ?? '') === 'warning') {
                $warnings[] = (string) $message['message'];
            }
        }

        $check(label: '[E22] restoring both: the order whose status holds reservations stays in the trash and is taken off the selection; the order in a deducting status is restored', got: [
            $restored,
            array_values(array: $selected),
            $stateOf(orderId: $waiting['order_id']),
            $stateOf(orderId: $shipping['order_id']),
        ], want: [true, [$shipping['order_id']], -2, 1]);
        $check(label: '[E22] one warning names the order left in the trash and carries the sentence, the unit\'s name escaped exactly once', got: [
            $warnings,
            substr_count(haystack: $warnings[0] ?? '', needle: 'E22 &lt;i&gt;kept&lt;/i&gt; &amp; co'),
            str_contains(haystack: $warnings[0] ?? '', needle: '<i>kept</i>'),
            str_contains(haystack: $warnings[0] ?? '', needle: '&amp;lt;'),
        ], want: [
            [Text::sprintf('COM_ALFA_ORDERS_UNTRASH_REFUSED', $waiting['order_id'], htmlspecialchars(string: $sentence, flags: ENT_QUOTES, encoding: 'UTF-8'))],
            1,
            false,
            false,
        ]);

        // Once the variant tracks stock again the same order comes back.
        $fx->setManageStock(itemId: $product['item'], combinationId: $variant, value: 1);
        $app->getMessageQueue(clear: true);
        $selected = [$waiting['order_id']];
        $restored = $model->publish(pks: $selected, value: 1);

        $check(label: '[E22] once the variant tracks stock again the same order is restored, with no warning', got: [
            $restored,
            array_values(array: $selected),
            $stateOf(orderId: $waiting['order_id']),
            \count(value: array_filter(array: $app->getMessageQueue(clear: true), callback: static fn (array $message): bool => ($message['type'] ?? '') === 'warning')),
        ], want: [true, [$waiting['order_id']], 1, 0]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E22', e: $e);
} finally {
    $armClose();
}

// =============================================================================
// [E23] Source: the status commit, the gate, the hold and the rollbacks
// =============================================================================
echo "\n[E23] source: the status commit reads under the order's lock and clamps; the status change asks before it saves; the hold is judged again in one transaction; the orders model asks before it restores; every close of these levels goes through the one helper (TransactionState, 2026-10-08), the status change's window too\n";

try {
    $sources = JPATH_ADMINISTRATOR . '/components/com_alfa/src/';
    // 2026-10-08: the order bridge, the document bridge, the order creator and the outbox
    // close their levels through TransactionState (commitLevel(), rollBackLevel()); their
    // private guards are gone. Re-authored 2026-10-08 (FROZEN-STACK, the PDO-driver part):
    // the status change has no guard of its own either; both catches of its locked window
    // close through TransactionState::rollBackLevel() and its commit follows the try.
    // Re-authored 2026-10-08 (release unit ATOMICITY): its refusals and its commit close
    // through TransactionState too, and a busy database in its window is answered by
    // busy() once the level is closed; it calls the driver for no close at all.
    $guarded = [];
    $helped = [
        'order bridge'    => 'Service/Order/InventoryBridge.php',
        'status change'   => 'Service/Order/Transition.php',
        'document bridge' => 'Service/Document/StockBridge.php',
        'order creator'   => 'Service/Order/OrderCreator.php',
        'outbox'          => 'Service/Inventory/InventoryEffectOutbox.php',
    ];
    $code = [
        'commitOrder'        => $squash(code: $methodCode(path: $sources . 'Service/Order/InventoryBridge.php', method: 'commitOrder')),
        'syncOrderLines'     => $squash(code: $methodCode(path: $sources . 'Service/Order/InventoryBridge.php', method: 'syncOrderLines')),
        'unheldClaimRefusal' => $squash(code: $methodCode(path: $sources . 'Service/Order/InventoryBridge.php', method: 'unheldClaimRefusal')),
        'untrashRefusal'     => $squash(code: $methodCode(path: $sources . 'Service/Order/InventoryBridge.php', method: 'untrashRefusal')),
        'ownShare'           => $squash(code: $methodCode(path: $sources . 'Service/Order/InventoryBridge.php', method: 'ownShare')),
        'givenBack'          => $squash(code: $methodCode(path: $sources . 'Service/Order/InventoryBridge.php', method: 'givenBack')),
        'stillOutOn'         => $squash(code: $methodCode(path: $sources . 'Service/Order/InventoryBridge.php', method: 'stillOutOn')),
        'refusalReason'      => $squash(code: $methodCode(path: $sources . 'Service/Order/Transition.php', method: 'refusalReason')),
        'inspectTarget'      => $squash(code: $methodCode(path: $sources . 'Service/Order/Transition.php', method: 'inspectTarget')),
        'save'               => $squash(code: $methodCode(path: $sources . 'Service/Order/Transition.php', method: 'save')),
        'apply'              => $squash(code: $methodCode(path: $sources . 'Service/Inventory/InventoryEffectOutbox.php', method: 'apply')),
        'applyOrderClaim'    => $squash(code: $methodCode(path: $sources . 'Service/Inventory/InventoryEffectOutbox.php', method: 'applyOrderClaim')),
        'candidates'         => $squash(code: $methodCode(path: $sources . 'Service/Inventory/InventoryEffectOutbox.php', method: 'candidates')),
        'applyForDocument'   => $squash(code: $methodCode(path: $sources . 'Service/Document/StockBridge.php', method: 'applyForDocument')),
        'create'             => $squash(code: $methodCode(path: $sources . 'Service/Order/OrderCreator.php', method: 'create')),
        'publish'            => $squash(code: $methodCode(path: $sources . 'Model/OrderModel.php', method: 'publish')),
        'genericPublish'     => $squash(code: $methodCode(path: $sources . 'Model/AlfaAdminModel.php', method: 'publish')),
    ];

    foreach ($guarded as $name => $file) {
        $code['guard: ' . $name] = $squash(code: $methodCode(path: $sources . $file, method: 'rollbackQuietly'));
    }

    $rethrow = '}catch(\Throwable$e){self::rollbackQuietly(db:$db);throw$e;}';
    $closed = '}catch(\Throwable$e){TransactionState::rollBackLevel(db:$db,failure:$e);throw$e;}';
    // The status change's window: each catch closes the level, then busy() answers a
    // busy database (a deadlock when save() opened the transaction runs the window once
    // more; a lock wait is refused) and anything else is rethrown.
    $windowClosed = '}catch(\Throwable$e){TransactionState::rollBackLevel(db:$db,failure:$e);$answer=$this->busy(';

    foreach ($helped as $name => $file) {
        $code['no guard: ' . $name] = (string) SourceFile::code(path: $sources . $file);
    }

    /** Whether a guard rolls back to the savepoint first and in full only when that was refused, answers which, and throws nothing. */
    $guardShape = static function (string $guard): bool {
        $savepoint = strpos(haystack: $guard, needle: '$db->transactionRollback(toSavepoint:true);returnfalse;}catch(\Throwable$savepointGone){');
        $full = strpos(haystack: $guard, needle: '$db->transactionRollback(toSavepoint:false);');

        return $savepoint !== false && $full !== false && $savepoint < $full
            && substr_count(haystack: $guard, needle: 'transactionRollback(') === 2
            && substr_count(haystack: $guard, needle: 'catch(\Throwable') === 3
            && !str_contains(haystack: $guard, needle: 'throw')
            && str_ends_with(haystack: $guard, needle: 'returntrue;}}')
            && str_starts_with(haystack: $guard, needle: 'functionrollbackQuietly(object$db):bool{try{');
    };

    /** What the code must say, judged on the given method bodies. */
    $stated = static fn (array $code): array => [
        'status commit' => $inOrder(code: $code['commitOrder'], needles: [
            '$db->transactionStart(asSavepoint:true);',
            "'='.\$orderId.'FORUPDATE',)->loadResult();",
            '$orderLines=self::orderLines(orderId:$orderId);',
            "\$foreign=\$service->foreignUnitNets(sourceType:'order',sourceId:\$orderId,lineIds:array_column(array:\$orderLines,column_key:'line_id'),current:true,);",
            "\$own=\$foreign===[]?[]:\$service->lineUnitNets(sourceType:'order',sourceId:\$orderId,lineIds:array_keys(array:\$foreign),current:true);",
            "callback:staticfn(array\$line):bool=>self::givenBack(othersOn:\$foreign[\$line['line_id']]??[],ownUnits:\$own[\$line['line_id']]??[],sells:null,)<-InventoryAvailabilityService::QUANTITY_TOLERANCE,",
            '$identities=$givingBack===[]?[]:$service->lineIdentities(lines:$givingBack,current:true);',
            "\$ownTarget=self::ownShare(quantity:\$line['quantity'],othersOn:\$foreign[\$line['line_id']]??[],givenBack:self::givenBack(othersOn:\$foreign[\$line['line_id']]??[],ownUnits:\$own[\$line['line_id']]??[],sells:\$acting===null?null:\$acting['item_id'].':'.\$acting['combination_id'],),);",
            "\$line['quantity']=\$ownTarget;\$line['ordered']=\$ownTarget;\$line['mode']='target';",
            '$result=$service->commitReservation(',
            'TransactionState::commitLevel(db:$db);',
            $closed,
        ]) && str_contains(haystack: $code['ownShare'], needle: 'returnmax(0.0,$quantity-max(0.0,array_sum(array:$othersOn)+$givenBack));')
            && str_contains(
                haystack: $code['givenBack'],
                needle: "foreach(array_keys(array:\$othersOn)as\$unit){if((string)\$unit!==\$sells){\$givenBack+=min(0.0,(float)(\$ownUnits[\$unit]['deducted_net']??0.0));}}return\$givenBack;",
            ),
        'gate' => $inOrder(code: $code['inspectTarget'], needles: [
            'functioninspectTarget(int$orderId,int$toStatusId,?int$lockedFromStatusId):array{',
            'OrderCurrency::of(orderId:$orderId);',
            'if(StockPolicy::claimFor(statusId:$toStatusId)===StockPolicy::CLAIM_RESERVATION){',
            '$unheld=InventoryBridge::unheldClaimRefusal(orderId:$orderId,claim:StockPolicy::CLAIM_RESERVATION,lock:$lockedFromStatusId!==null&&StockPolicy::claimFor(statusId:$lockedFromStatusId)!==StockPolicy::CLAIM_RESERVATION,);',
            "if(\$unheld!==null){return\$refuse(why:rtrim(string:\$unheld,characters:'.'));}",
            "if((int)(\$target->requires_paid??0)!==1){",
        ]) && substr_count(haystack: $code['inspectTarget'], needle: 'unheldClaimRefusal(') === 1,
        'gate, the screen\'s check' => str_contains(
            haystack: $code['refusalReason'],
            needle: "returnself::inspectTarget(orderId:\$orderId,toStatusId:\$toStatusId,lockedFromStatusId:null)['reason'];",
        ),
        'gate, the locked window' => $inOrder(code: $code['save'], needles: [
            '$db->transactionStart(true);',
            'FORUPDATE',
            '$inspection=self::inspectTarget(orderId:$this->orderId,toStatusId:$this->toStatusId,lockedFromStatusId:$oldStatusId,);',
            "\$db->updateObject('#__alfa_orders',\$update,'id');",
            "InventoryEffectOutbox::enqueue(sourceType:'order_claim',",
            $windowClosed,
            'TransactionState::commitLevel($db);',
        ]) && substr_count(haystack: $code['save'], needle: 'self::inspectTarget(') === 1,
        'reader' => $inOrder(code: $code['unheldClaimRefusal'], needles: [
            'functionunheldClaimRefusal(int$orderId,string$claim,bool$lock):?string{if($claim!==StockPolicy::CLAIM_RESERVATION){returnnull;}',
            '$identities=$service->lineIdentities(lines:$lines,current:$lock);',
            "(\$identities[\$line['line_id']]['placed_tracked']??false)&&(\$identities[\$line['line_id']]['role']??'')===InventoryService::ROLE_CURRENT,",
            '$tracking=$lock?$service->lockedUnitTracking(units:',
            "?(\$tracking[\$identity['item_id'].':'.\$identity['combination_id']]??null)===false:!\$identity['reservable'];",
            "\$foreign=\$service->foreignUnitNets(sourceType:'order',sourceId:\$orderId,lineIds:array_column(array:\$unheld,column_key:'line_id'),current:\$lock,);",
            "\$own=\$foreign===[]?[]:\$service->lineUnitNets(sourceType:'order',sourceId:\$orderId,lineIds:array_keys(array:\$foreign),current:\$lock);",
            "\$toCover=\$line['quantity']-self::stillOutOn(othersOn:\$foreign[\$line['line_id']]??[],ownUnits:\$own[\$line['line_id']]??[],unit:\$unitKey);",
            'if($toCover<=InventoryAvailabilityService::QUANTITY_TOLERANCE){continue;}',
            "Text::sprintf('COM_ALFA_ORDER_CLAIM_UNHELD',",
        ]) && str_contains(
            haystack: $code['stillOutOn'],
            needle: "returnmax(0.0,(float)(\$othersOn[\$unit]??0.0)+self::givenBack(othersOn:array_intersect_key(\$othersOn,[\$unit=>true]),ownUnits:\$ownUnits,sells:null,));",
        ),
        'hold' => str_contains(haystack: $code['apply'], needle: "case'order_claim':returnself::applyOrderClaim(orderId:(int)\$row->source_id);")
            && !str_contains(haystack: $code['apply'], needle: 'reconcileOrderClaim(')
            && $inOrder(code: $code['applyOrderClaim'], needles: [
                '$db->transactionStart(asSavepoint:true);',
                "'='.\$orderId.'FORUPDATE',)->loadResult();",
                '$unheld=InventoryBridge::unheldClaimRefusal(orderId:$orderId,claim:StockPolicy::claimFor(statusId:$statusId),lock:true,);',
                'if($unheld!==null){thrownew\RuntimeException(message:$unheld);}',
                '$applied=StockPolicy::reconcileOrderClaim(orderId:$orderId);',
                'TransactionState::commitLevel(db:$db);',
                $closed,
            ]),
        'restore from trash' => $inOrder(code: $code['publish'], needles: [
            'functionpublish(&$pks,$value=1){$pks=(array)$pks;if((int)$value!==-2){',
            'if(!$table->load(keys:(int)$pk)||!$this->canEditState(record:$table)){continue;}',
            '$refusal=InventoryBridge::untrashRefusal(orderId:(int)$pk);if($refusal===null){continue;}unset($pks[$index]);',
            "Text::sprintf('COM_ALFA_ORDERS_UNTRASH_REFUSED',(int)\$pk,htmlspecialchars(string:\$refusal,flags:ENT_QUOTES,encoding:'UTF-8'),),",
            'returnparent::publish(pks:$pks,value:$value);',
        ]) && !str_contains(haystack: $code['genericPublish'], needle: 'InventoryBridge')
            && $inOrder(code: $code['untrashRefusal'], needles: [
                'if($order===null||(int)($order->state??1)!==-2){returnnull;}',
                'returnself::unheldClaimRefusal(orderId:$orderId,claim:StockPolicy::claimFor(statusId:(int)$order->id_order_status),lock:false,);',
            ]),
        'rollbacks' => array_filter(array: [
            'the order bridge\'s reconciliation'  => str_contains(haystack: $code['syncOrderLines'], needle: 'TransactionState::commitLevel(db:$db);' . $closed),
            'the order bridge\'s status commit'   => str_contains(haystack: $code['commitOrder'], needle: $closed),
            'the status change\'s locked window'  => substr_count(haystack: $code['save'], needle: $windowClosed) === 3
                && !str_contains(haystack: $code['save'], needle: 'rollbackQuietly('),
            'the document bridge'                 => str_contains(haystack: $code['applyForDocument'], needle: 'TransactionState::commitLevel(db:$db);return$result;' . $closed),
            // Re-authored 2026-10-09 (final gate, Lane DEMO): the reader now spells an imported global class
            // \RuntimeException (see $methodCode), so the creator's imported RuntimeException reads qualified.
            'the order creator'                   => str_contains(haystack: $code['create'], needle: 'if($manageTransaction){TransactionState::rollBackLevel(db:$db,failure:$e);}thrownew\RuntimeException('),
            'the outbox'                          => str_contains(haystack: $code['applyOrderClaim'], needle: $closed),
        ]) + array_filter(array: array_map(
            callback: static fn (string $name): bool => $guardShape(guard: $code['guard: ' . $name]),
            array: array_combine(keys: array_keys(array: $guarded), values: array_keys(array: $guarded)),
        )) + array_filter(array: array_map(
            callback: static fn (string $name): bool => !str_contains(haystack: $code['no guard: ' . $name], needle: 'rollbackQuietly')
                && !str_contains(haystack: $code['no guard: ' . $name], needle: 'transactionCommit(')
                && !str_contains(haystack: $code['no guard: ' . $name], needle: 'transactionRollback('),
            array: array_combine(keys: array_map(static fn (string $name): string => 'only the helper: ' . $name, array_keys(array: $helped)), values: array_keys(array: $helped)),
        )),
        'outbox order' => str_contains(
            haystack: $code['candidates'],
            needle: "'ORDERBY('.\$db->quoteName('status').'='.\$db->quote(self::STATUS_FAILED).')ASC,'.\$db->quoteName(name:'modified').'ASC,'.\$db->quoteName('id').'ASCLIMIT'.max(1,\$limit)",
        ),
    ];

    $everyRollback = [
        'the order bridge\'s reconciliation' => true,
        'the order bridge\'s status commit'  => true,
        'the status change\'s locked window' => true,
        'the document bridge'                => true,
        'the order creator'                  => true,
        'the outbox'                         => true,
    ] + array_fill_keys(keys: array_keys(array: $guarded), value: true)
      + array_fill_keys(keys: array_map(static fn (string $name): string => 'only the helper: ' . $name, array_keys(array: $helped)), value: true);

    $check(label: '[E23] the status commit locks the order\'s row, reads what other sources have out, and what the order itself has out per unit of the lines they have something out on, as the latest committed state, counts as no longer out only what the order put back of their stock on a unit other than the one the line sells now, clamps it and sends the rest as its target; the status change asks the order bridge before the payment gate\'s early return and before the status is written, under the stock-record locks only for a move that changes the claim into one that holds a reservation, and never from the screen\'s check; the reader answers only for a claim that holds a reservation, judges lines placed as stock claims on a current unit, and counts what a reservation would have to cover (what other sources still have out on that unit, what the order put back there not counted); the order\'s stock claim is judged again under locks in one transaction with its reconciliation; the orders model asks before it restores and the generic model does not; every rollback of these callers goes through a guard that rolls back to the savepoint first and in full only when that was refused; the outbox takes the least recently tried failed obligation first', got: $stated(code: $code), want: [
        'status commit'             => true,
        'gate'                      => true,
        'gate, the screen\'s check' => true,
        'gate, the locked window'   => true,
        'reader'                    => true,
        'hold'                      => true,
        'restore from trash'        => true,
        'rollbacks'                 => $everyRollback,
        'outbox order'              => true,
    ]);

    // One alteration per statement, in memory: what other sources have out read
    // from the snapshot; the clamp dropped; what the order has out read from the
    // snapshot; the unit the line sells now counted as given back; what the order
    // has out on another unit counted as given back; the gate after the payment gate's
    // early return; the gate never under the locks; the screen's check under
    // them; the reader counting nothing out, or counting what the order put back
    // as out; the hold taken before it is judged; a restore that asks nothing; a
    // rollback issued on the driver itself; a guard without its full rollback;
    // the failed obligations taken by id.
    $altered = [
        'status commit' => [
            ['commitOrder' => str_replace(search: 'current:true,', replace: 'current:false,', subject: $code['commitOrder'])],
            ['ownShare' => str_replace(
                search: 'max(0.0,array_sum(array:$othersOn)+$givenBack)',
                replace: '(array_sum(array:$othersOn)+$givenBack)',
                subject: $code['ownShare'],
            )],
            ['commitOrder' => str_replace(search: "'FORUPDATE',", replace: "'',", subject: $code['commitOrder'])],
            ['commitOrder' => str_replace(search: 'lineIds:array_keys(array:$foreign),current:true);', replace: 'lineIds:array_keys(array:$foreign),current:false);', subject: $code['commitOrder'])],
            ['givenBack' => str_replace(search: 'if((string)$unit!==$sells){', replace: 'if(true){', subject: $code['givenBack'])],
            ['givenBack' => str_replace(search: "min(0.0,(float)(\$ownUnits[\$unit]['deducted_net']??0.0))", replace: "(float)(\$ownUnits[\$unit]['deducted_net']??0.0)", subject: $code['givenBack'])],
        ],
        'gate' => [
            ['inspectTarget' => (static function (string $body): string {
                $from = strpos(haystack: $body, needle: 'if(StockPolicy::claimFor(statusId:$toStatusId)===StockPolicy::CLAIM_RESERVATION){');
                $to = strpos(haystack: $body, needle: 'if((int)($target->requires_paid??0)!==1){');
                $end = $to === false ? false : strpos(haystack: $body, needle: '}', offset: $to);

                if ($from === false || $to === false || $end === false || $from > $to) {
                    return $body;
                }

                // The gate moved behind the payment gate's early return.
                return substr(string: $body, offset: 0, length: $from) . substr(string: $body, offset: $to, length: $end + 1 - $to)
                    . substr(string: $body, offset: $from, length: $to - $from) . substr(string: $body, offset: $end + 1);
            })(body: $code['inspectTarget'])],
            ['inspectTarget' => str_replace(
                search: 'lock:$lockedFromStatusId!==null&&StockPolicy::claimFor(statusId:$lockedFromStatusId)!==StockPolicy::CLAIM_RESERVATION,',
                replace: 'lock:false,',
                subject: $code['inspectTarget'],
            )],
        ],
        'gate, the screen\'s check' => [
            ['refusalReason' => str_replace(search: 'lockedFromStatusId:null', replace: 'lockedFromStatusId:0', subject: $code['refusalReason'])],
        ],
        'gate, the locked window' => [
            ['save' => str_replace(search: 'lockedFromStatusId:$oldStatusId,', replace: 'lockedFromStatusId:null,', subject: $code['save'])],
        ],
        'reader' => [
            ['unheldClaimRefusal' => str_replace(search: 'current:$lock,);', replace: 'current:false,);', subject: $code['unheldClaimRefusal'])],
            ['unheldClaimRefusal' => str_replace(
                search: "self::stillOutOn(othersOn:\$foreign[\$line['line_id']]??[],ownUnits:\$own[\$line['line_id']]??[],unit:\$unitKey)",
                replace: '0.0',
                subject: $code['unheldClaimRefusal'],
            )],
            ['unheldClaimRefusal' => str_replace(
                search: "self::stillOutOn(othersOn:\$foreign[\$line['line_id']]??[],ownUnits:\$own[\$line['line_id']]??[],unit:\$unitKey)",
                replace: "max(0.0,(float)(\$foreign[\$line['line_id']][\$unitKey]??0.0))",
                subject: $code['unheldClaimRefusal'],
            )],
            ['stillOutOn' => str_replace(search: '+self::givenBack(', replace: '+0*self::givenBack(', subject: $code['stillOutOn'])],
        ],
        'hold' => [
            ['applyOrderClaim' => str_replace(search: 'lock:true,', replace: 'lock:false,', subject: $code['applyOrderClaim'])],
            ['applyOrderClaim' => str_replace(
                search: 'if($unheld!==null){thrownew\RuntimeException(message:$unheld);}',
                replace: '',
                subject: $code['applyOrderClaim'],
            )],
            ['apply' => str_replace(
                search: 'returnself::applyOrderClaim(orderId:(int)$row->source_id);',
                replace: 'returnStockPolicy::reconcileOrderClaim((int)$row->source_id);',
                subject: $code['apply'],
            )],
            ['applyOrderClaim' => str_replace(search: 'TransactionState::commitLevel(db:$db);', replace: '$db->transactionCommit(true);', subject: $code['applyOrderClaim'])],
        ],
        'restore from trash' => [
            ['publish' => str_replace(search: 'unset($pks[$index]);', replace: '', subject: $code['publish'])],
            ['publish' => str_replace(search: 'if((int)$value!==-2){', replace: 'if(false){', subject: $code['publish'])],
        ],
        'rollbacks' => [
            ['save' => str_replace(search: $windowClosed, replace: '}catch(\Throwable$e){$db->transactionRollback(true);$answer=$this->busy(', subject: $code['save'])],
            ['create' => str_replace(search: 'TransactionState::rollBackLevel(db:$db,failure:$e);', replace: '$db->transactionRollback(true);', subject: $code['create'])],
            ['no guard: outbox' => $code['no guard: outbox'] . 'privatestaticfunctionrollbackQuietly(object$db):bool{returntrue;}'],
        ],
        'outbox order' => [
            ['candidates' => str_replace(search: "\$db->quoteName(name:'modified').'ASC,'.", replace: '', subject: $code['candidates'])],
        ],
    ];
    $caught = [];

    foreach ($altered as $statement => $changes) {
        foreach ($changes as $index => $change) {
            $verdict = $change === array_intersect_key($code, $change)
                ? 'not altered'
                : $stated(code: $change + $code)[$statement];
            $caught[$statement . ' #' . ($index + 1)] = \is_array(value: $verdict) ? $verdict === $everyRollback : $verdict;
        }
    }

    $check(label: '[E23] each of those statements fails on every altered copy of its code', got: $caught, want: array_fill_keys(keys: array_keys(array: $caught), value: false));
} catch (\Throwable $e) {
    $armFailed(arm: 'E23', e: $e);
}

// =============================================================================
// [E24] A drain takes the least recently tried failed obligation first
// =============================================================================
echo "\n[E24] among the outstanding obligations a drain takes those never tried first, and among the failed ones the least recently tried first\n";

try {
    $fx->begin();

    // Three failed obligations of this run and one not tried yet. The failed
    // ones were last tried in the reverse of their ids: the highest id longest
    // ago. No effect exists for their source, so every attempt fails again and
    // moves the row's time of last attempt to now.
    $item = $fx->item(columns: []);
    $rows = [];

    foreach (['first' => 'failed', 'second' => 'failed', 'third' => 'failed', 'fresh' => 'pending'] as $name => $status) {
        $order = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1]]);
        $rows[$name] = ['order' => $order['order_id'], 'row' => $fx->effectObligation(orderId: $order['order_id'], status: $status)];
    }

    foreach (['first' => '2001-01-01 00:00:03', 'second' => '2001-01-01 00:00:02', 'third' => '2001-01-01 00:00:01', 'fresh' => '2001-01-01 00:00:04'] as $name => $triedAt) {
        $db->setQuery(
            query: "UPDATE `{$p}alfa_inventory_effect_outbox` SET modified = " . $db->quote(text: $triedAt)
                . ' WHERE id = ' . $rows[$name]['row'] . ' AND source_type = ' . $db->quote(text: InventoryFixtures::SOURCE_TYPE),
        )->execute();
    }

    $attempts = static fn (): array => array_map(
        callback: static fn (array $row): int => (int) ($obligation(sourceType: InventoryFixtures::SOURCE_TYPE, sourceId: $row['order'])['attempts'] ?? -1),
        array: $rows,
    );
    $taken = [];

    for ($turn = 0; $turn < 4; $turn++) {
        $before = $attempts();
        InventoryEffectOutbox::drain(limit: 1, onlySourceType: InventoryFixtures::SOURCE_TYPE);
        $taken[] = implode(separator: ',', array: array_keys(array: array_filter(
            array: $attempts(),
            callback: static fn (int $count, string $name): bool => $count === $before[$name] + 1,
            mode: ARRAY_FILTER_USE_BOTH,
        )));
    }

    $check(label: '[E24] precondition: the ids rise in the order the obligations were staged', got: [
        $rows['first']['row'] < $rows['second']['row'],
        $rows['second']['row'] < $rows['third']['row'],
        $rows['third']['row'] < $rows['fresh']['row'],
    ], want: [true, true, true]);
    $check(label: '[E24] four drains of one obligation each take the one never tried, then the failed ones from the least recently tried on, whatever their ids', got: $taken, want: ['fresh', 'third', 'second', 'first']);
} catch (\Throwable $e) {
    $armFailed(arm: 'E24', e: $e);
} finally {
    $armClose();
}

// ── a document's stock effect and the order's own claim on the same line ──────

/** The first document type whose stock effect deducts, as the registry answers; null when the site has none. */
$deductingType = static function (): ?string {
    foreach (array_keys(array: DocumentHelper::typeRows()) as $alias) {
        if (DocumentHelper::stockEffectForDocument(docType: (string) $alias, isCombined: false) === DocumentHelper::STOCK_EFFECT_DEDUCT) {
            return (string) $alias;
        }
    }

    return null;
};

/**
 * Inside the fixture transaction: a product with two tracked variants holding 10
 * each, and a one-line order of this run on the first, in the given status, with
 * nothing out.
 *
 * @param int $quantity The line's quantity.
 * @param int $statusId The order's status.
 *
 * @return array{item: int, a: int, c: int, order: int, line: int}
 */
$twoVariantLine = static function (int $quantity, int $statusId) use ($fx, $setStatus): array {
    $item = $fx->item(columns: []);
    $a = $fx->combination(itemId: $item, columns: ['manage_stock' => 1]);
    $c = $fx->combination(itemId: $item, columns: ['manage_stock' => 1]);
    $fx->receive(itemId: $item, combinationId: $a, quantity: 10.0);
    $fx->receive(itemId: $item, combinationId: $c, quantity: 10.0);
    $order = $fx->order(lines: [['item_id' => $item, 'combination_id' => $a, 'quantity' => $quantity]]);
    $setStatus(orderId: $order['order_id'], statusId: $statusId);

    return ['item' => $item, 'a' => $a, 'c' => $c, 'order' => $order['order_id'], 'line' => $order['line_ids'][0]];
};

/**
 * Inside the fixture transaction: point an order line at another variant as the
 * order editor does, the row and its placement there, without reconciling.
 *
 * @param int $orderId       A fixture order.
 * @param int $lineId        Its line.
 * @param int $combinationId The variant the line sells from now on.
 */
$repointLine = static function (int $orderId, int $lineId, int $combinationId) use ($db, $p, $ctx): void {
    $db->setQuery(query: "UPDATE `{$p}alfa_order_items` SET id_combination = {$combinationId} WHERE id = {$lineId} AND id_order = {$orderId}")->execute();
    InventoryBridge::recordPlacement(orderId: $orderId, lineIds: [$lineId], context: $ctx);
};

/**
 * Inside the fixture transaction: an issued delivery note of a fixture order with
 * one line, frozen on the given identity, and its stock effect owed: staged as
 * rows, recorded by id for [T], and enqueued as the issuer enqueues it.
 *
 * @param string   $docType       A document type whose stock effect deducts.
 * @param int      $orderId       A fixture order.
 * @param int      $lineId        The order line the note names.
 * @param int      $itemId        The product it froze.
 * @param int|null $combinationId The variant it froze, or null for the product itself.
 * @param int      $quantity      What the note ships.
 * @param int      $bound         The ordered quantity it froze as its bound.
 * @param string   $arm           The arm, for the row's marker.
 *
 * @return int The document id.
 */
$owedNote = static function (string $docType, int $orderId, int $lineId, int $itemId, ?int $combinationId, int $quantity, int $bound, string $arm) use ($db, $token, $transactionOpen, &$stagedDocuments): int {
    if (!$transactionOpen()) {
        throw new \LogicException(message: 'the arm\'s transaction is no longer open, so no document row is staged');
    }

    $document = (object) [
        'doc_type'    => $docType,
        'status'      => DocumentHelper::STATUS_ISSUED,
        'id_order'    => $orderId,
        'id_currency' => (int) Currency::getDefault()->getId(),
        'note'        => InventoryFixtures::MARKER . ' ' . $token . ' ' . $arm,
        'created'     => Factory::getDate(time: 'now', tzOffset: 'UTC')->toSql(),
    ];
    $db->insertObject(table: '#__alfa_documents', object: $document, key: 'id');
    $documentId = (int) $document->id;
    $stagedDocuments[$documentId] = $orderId;
    $documentLine = (object) [
        'id_document'    => $documentId,
        'line_type'      => DocumentHelper::LINE_ITEM,
        'id_order_item'  => $lineId,
        'id_item'        => $itemId,
        'id_combination' => $combinationId,
        'movement_bound' => $bound,
        'name'           => InventoryFixtures::MARKER . ' ' . $token . ' ' . $arm . ' line',
        'quantity'       => $quantity,
    ];
    $db->insertObject(table: '#__alfa_document_items', object: $documentLine, key: 'id');
    InventoryEffectOutbox::enqueue(sourceType: 'document', sourceId: $documentId, orderId: $orderId, payload: $docType);

    return $documentId;
};

/** Drain one document's obligation, as the issuing request or Apply outstanding stock movements in Background does; [claimed, applied, failed]. */
$drainNote = static function (int $documentId): array {
    $drained = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $documentId, onlySourceType: 'document');

    return [$drained['claimed'], $drained['applied'], $drained['failed'], (string) ($drained['errors'][$documentId] ?? '')];
};

/** An order line's ledger rows, in the order written: [source, movement, quantity, item, variant]. */
$lineRows = static function (int $lineId) use ($db, $p): array {
    return array_map(
        callback: static fn (object $row): array => [(string) $row->source_type, (string) $row->movement_type, round(num: (float) $row->qty_change, precision: 4), (int) $row->item_id, (int) $row->combination_id],
        array: $db->setQuery(
            query: "SELECT source_type, movement_type, qty_change, item_id, combination_id FROM `{$p}alfa_inventory_movements`"
                . " WHERE source_line_id = {$lineId} AND movement_type IN ('deduct', 'restore') ORDER BY id",
        )->loadObjectList() ?: [],
    );
};

/** The highest movement id now: what an arm measures from. */
$movementMark = static fn (): int => (int) $db->setQuery(query: "SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_inventory_movements`")->loadResult();

/** Every movement of one product after a mark: [source, movement, quantity, variant]. */
$movedSince = static function (int $mark, int $itemId) use ($db, $p): array {
    return array_map(
        callback: static fn (object $row): array => [(string) $row->source_type, (string) $row->movement_type, round(num: (float) $row->qty_change, precision: 4), (int) $row->combination_id],
        array: $db->setQuery(
            query: "SELECT source_type, movement_type, qty_change, combination_id FROM `{$p}alfa_inventory_movements`"
                . " WHERE id > {$mark} AND item_id = {$itemId} ORDER BY id",
        )->loadObjectList() ?: [],
    );
};

// =============================================================================
// [E25] Once a delivery note's stock effect is applied, the order's own claim converges
// =============================================================================
echo "\n[E25] once the drain has applied a delivery note's stock effect, the order's own deduction on the lines the note names gives back what the note now covers: the line is out once, under the note, on the variant the note froze\n";

try {
    $noteType = $deductingType();
    $deducting = $statusFor(claim: StockPolicy::CLAIM_PHYSICAL);
    $cancelling = $statusFor(claim: StockPolicy::CLAIM_NONE);
    $holding = $statusFor(claim: StockPolicy::CLAIM_RESERVATION);

    if ($noteType === null || $deducting <= 0 || $cancelling <= 0) {
        $skipped(reason: '[E25] ' . match (true) {
            $noteType === null => 'no document type deducts stock on this site',
            $deducting <= 0    => 'no published deducting order status on this site',
            default            => 'no published cancellation status on this site',
        });
    } else {
        $fx->begin();
        $pinPolicy();

        /** On hand of one variant at the default location, where these fixtures stock. */
        $onHand = static fn (int $itemId, int $combinationId): float => (float) ($record(itemId: $itemId, combinationId: $combinationId, locationId: $defaultLocation)[0] ?? 0.0);

        // (a) The note's effect first, then the order editor moves the line to
        // another variant: the order owes nothing on the new one.
        $first = $twoVariantLine(quantity: 2, statusId: $deducting);
        $firstNote = $owedNote(docType: $noteType, orderId: $first['order'], lineId: $first['line'], itemId: $first['item'], combinationId: $first['a'], quantity: 2, bound: 2, arm: 'E25');
        $firstDrain = $drainNote(documentId: $firstNote);
        $repointLine(orderId: $first['order'], lineId: $first['line'], combinationId: $first['c']);
        InventoryBridge::syncOrderLines(orderId: $first['order'], context: $ctx);

        $check(label: '[E25a] the note\'s effect first, then the line moved from A to C: A 8, C 10, the line\'s 2 out once, under the note', got: [
            $firstDrain,
            $onHand(itemId: $first['item'], combinationId: $first['a']),
            $onHand(itemId: $first['item'], combinationId: $first['c']),
            $lineRows(lineId: $first['line']),
        ], want: [[1, 1, 0, ''], 8.0, 10.0, [['document', 'deduct', -2.0, $first['item'], $first['a']]]]);

        // The line moved first, with the note's effect owed: the order deducts the
        // line on C, the drain applies the note on A, and the order gives its 2 on
        // C back in the same drain.
        $moved = $twoVariantLine(quantity: 2, statusId: $deducting);
        $movedNote = $owedNote(docType: $noteType, orderId: $moved['order'], lineId: $moved['line'], itemId: $moved['item'], combinationId: $moved['a'], quantity: 2, bound: 2, arm: 'E25');
        $repointLine(orderId: $moved['order'], lineId: $moved['line'], combinationId: $moved['c']);
        InventoryBridge::syncOrderLines(orderId: $moved['order'], context: $ctx);
        $beforeDrain = [$onHand(itemId: $moved['item'], combinationId: $moved['a']), $onHand(itemId: $moved['item'], combinationId: $moved['c'])];
        $movedDrain = $drainNote(documentId: $movedNote);

        $check(label: '[E25a] the line moved from A to C while the note\'s effect was owed (the order deducted C), then the drain: A 8, C 10, the line\'s 2 out once, under the note on A', got: [
            $beforeDrain,
            $movedDrain,
            $onHand(itemId: $moved['item'], combinationId: $moved['a']),
            $onHand(itemId: $moved['item'], combinationId: $moved['c']),
            $lineRows(lineId: $moved['line']),
        ], want: [[10.0, 8.0], [1, 1, 0, ''], 8.0, 10.0, [
            ['order', 'deduct', -2.0, $moved['item'], $moved['c']],
            ['document', 'deduct', -2.0, $moved['item'], $moved['a']],
            ['order', 'restore', 2.0, $moved['item'], $moved['c']],
        ]]);

        // The same from a cancelled order whose line was moved and which was then
        // given a deducting status: its claim deducted C before the drain.
        $late = $twoVariantLine(quantity: 2, statusId: $cancelling);
        $lateNote = $owedNote(docType: $noteType, orderId: $late['order'], lineId: $late['line'], itemId: $late['item'], combinationId: $late['a'], quantity: 2, bound: 2, arm: 'E25');
        $repointLine(orderId: $late['order'], lineId: $late['line'], combinationId: $late['c']);
        $lateClaim = $moveOrder(orderId: $late['order'], statusId: $deducting);
        $lateDrain = $drainNote(documentId: $lateNote);

        $check(label: '[E25a] a cancelled order, the note owed, the line moved to C, a deducting status, then the drain: A 8, C 10, the line\'s 2 out once, under the note on A', got: [
            $lateClaim['applied'],
            $lateDrain,
            $onHand(itemId: $late['item'], combinationId: $late['a']),
            $onHand(itemId: $late['item'], combinationId: $late['c']),
            $lineOut(lineId: $late['line']),
        ], want: [1, [1, 1, 0, ''], 8.0, 10.0, ['document' => 2.0, 'order' => 0.0]]);

        // (b) The figures edit-intent [G-frozen] reads, on the moved line above:
        // the document's own rows and how far A moved in the drain.
        $check(label: '[E25b] the note\'s movement still lands where it was frozen: its own rows are one deduction of 2 on A, and A moved by 2 in the drain', got: [
            array_values(array: array_filter(array: $lineRows(lineId: $moved['line']), callback: static fn (array $row): bool => $row[0] === 'document')),
            round(num: $beforeDrain[0] - $onHand(itemId: $moved['item'], combinationId: $moved['a']), precision: 4),
        ], want: [[['document', 'deduct', -2.0, $moved['item'], $moved['a']]], 2.0]);

        // (c) Draining again, the order's own status commit and the order editor
        // move nothing more (the convergence asked again directly: at the end).
        $mark = $movementMark();
        $again = $drainNote(documentId: $movedNote);
        $claimAgain = $moveOrder(orderId: $moved['order'], statusId: $deducting);
        InventoryBridge::syncOrderLines(orderId: $moved['order'], context: $ctx);

        $check(label: '[E25c] a second drain claims nothing, the status commit applies and moves nothing, the order editor moves nothing; the note\'s obligation stays applied', got: [
            $again,
            $claimAgain['applied'],
            $movedSince(mark: $mark, itemId: $moved['item']),
            $obligation(sourceType: 'document', sourceId: $movedNote)['status'] ?? null,
        ], want: [[0, 0, 0, ''], 1, [], InventoryEffectOutbox::STATUS_APPLIED]);

        // (d) Only the line the note names, and only while the order's status
        // deducts its stock.
        $pairItem = $fx->item(columns: []);
        $pairA = $fx->combination(itemId: $pairItem, columns: ['manage_stock' => 1]);
        $pairC = $fx->combination(itemId: $pairItem, columns: ['manage_stock' => 1]);
        $fx->receive(itemId: $pairItem, combinationId: $pairA, quantity: 10.0);
        $fx->receive(itemId: $pairItem, combinationId: $pairC, quantity: 10.0);
        $pairOrder = $fx->order(lines: [
            ['item_id' => $pairItem, 'combination_id' => $pairA, 'quantity' => 2],
            ['item_id' => $pairItem, 'combination_id' => $pairA, 'quantity' => 2],
        ]);
        $setStatus(orderId: $pairOrder['order_id'], statusId: $deducting);
        $pair = ['item' => $pairItem, 'a' => $pairA, 'c' => $pairC, 'order' => $pairOrder['order_id'], 'line' => $pairOrder['line_ids'][0]];
        $otherLine = $pairOrder['line_ids'][1];
        $namedNote = $owedNote(docType: $noteType, orderId: $pair['order'], lineId: $pair['line'], itemId: $pair['item'], combinationId: $pair['a'], quantity: 2, bound: 2, arm: 'E25');
        $repointLine(orderId: $pair['order'], lineId: $pair['line'], combinationId: $pair['c']);
        $repointLine(orderId: $pair['order'], lineId: $otherLine, combinationId: $pair['c']);
        InventoryBridge::syncOrderLines(orderId: $pair['order'], context: $ctx);
        // The other line's own note, stated to the inventory service directly: a
        // line in the state the drain used to leave, which the drain of the named
        // note must not touch.
        $noteEffect(lineId: $otherLine, itemId: $pair['item'], combinationId: $pair['a'], quantity: 2.0, bound: 2.0);
        $otherBefore = $lineRows(lineId: $otherLine);
        $pairDrain = $drainNote(documentId: $namedNote);

        $check(label: '[E25d] two lines moved from A to C while their notes were owed: draining one note converges its own line only, and the other line keeps what it had', got: [
            $pairDrain,
            $lineOut(lineId: $pair['line']),
            $lineRows(lineId: $otherLine) === $otherBefore,
            $lineOut(lineId: $otherLine),
        ], want: [[1, 1, 0, ''], ['document' => 2.0, 'order' => 0.0], true, ['document' => 2.0, 'order' => 2.0]]);

        $idle = $twoVariantLine(quantity: 2, statusId: $deducting);
        $idleNote = $owedNote(docType: $noteType, orderId: $idle['order'], lineId: $idle['line'], itemId: $idle['item'], combinationId: $idle['a'], quantity: 2, bound: 2, arm: 'E25');
        $repointLine(orderId: $idle['order'], lineId: $idle['line'], combinationId: $idle['c']);
        InventoryBridge::syncOrderLines(orderId: $idle['order'], context: $ctx);
        $setStatus(orderId: $idle['order'], statusId: $cancelling);
        $mark = $movementMark();
        $idleDrain = $drainNote(documentId: $idleNote);

        $check(label: '[E25d] an order whose status holds no stock gets nothing written by the drain: only the note\'s own deduction', got: [
            $idleDrain,
            $movedSince(mark: $mark, itemId: $idle['item']),
        ], want: [[1, 1, 0, ''], [['document', 'deduct', -2.0, $idle['a']]]]);

        if ($holding <= 0) {
            $skipped(reason: '[E25d] no published reserving order status on this site');
        } else {
            $held = $twoVariantLine(quantity: 2, statusId: $deducting);
            $moveOrder(orderId: $held['order'], statusId: $holding);
            $heldNote = $owedNote(docType: $noteType, orderId: $held['order'], lineId: $held['line'], itemId: $held['item'], combinationId: $held['a'], quantity: 2, bound: 2, arm: 'E25');
            $repointLine(orderId: $held['order'], lineId: $held['line'], combinationId: $held['c']);
            InventoryBridge::syncOrderLines(orderId: $held['order'], context: $ctx);
            $mark = $movementMark();
            $heldDrain = $drainNote(documentId: $heldNote);

            $check(label: '[E25d] an order whose status holds a reservation gets nothing written by the drain either: only the note\'s own deduction; its hold on C stays while that status holds it, as the order\'s reconciliation sizes it on the variant the line sells, and goes when the order moves into a deducting status ([E27])', got: [
                $heldDrain,
                $movedSince(mark: $mark, itemId: $held['item']),
                $lineHold(lineId: $held['line'], itemId: $held['item'], combinationId: $held['c']),
            ], want: [[1, 1, 0, ''], [['document', 'deduct', -2.0, $held['a']]], 2.0]);
        }

        // (e) The note voided after the convergence: a void takes no deduction
        // back, so nothing converges the other way and the line keeps its 2 out.
        $voidedLine = $twoVariantLine(quantity: 2, statusId: $deducting);
        $voidedNote = $owedNote(docType: $noteType, orderId: $voidedLine['order'], lineId: $voidedLine['line'], itemId: $voidedLine['item'], combinationId: $voidedLine['a'], quantity: 2, bound: 2, arm: 'E25');
        $repointLine(orderId: $voidedLine['order'], lineId: $voidedLine['line'], combinationId: $voidedLine['c']);
        InventoryBridge::syncOrderLines(orderId: $voidedLine['order'], context: $ctx);
        $drainNote(documentId: $voidedNote);
        $mark = $movementMark();
        $voided = DocumentIssuer::void(documentId: $voidedNote, reason: InventoryFixtures::MARKER . ' ' . $token . ' E25', actorId: $ctx->userId);
        $drainAfterVoid = $drainNote(documentId: $voidedNote);
        $claimAfterVoid = $moveOrder(orderId: $voidedLine['order'], statusId: $deducting);
        InventoryBridge::syncOrderLines(orderId: $voidedLine['order'], context: $ctx);

        $check(label: '[E25e] the note voided after the convergence: the void and everything after it (a drain, the status commit, the order editor) move nothing, and the line keeps its 2 out under the voided note on A, never 0', got: [
            (int) $voided->status,
            $drainAfterVoid,
            $claimAfterVoid['applied'],
            $movedSince(mark: $mark, itemId: $voidedLine['item']),
            $lineOut(lineId: $voidedLine['line']),
            [$onHand(itemId: $voidedLine['item'], combinationId: $voidedLine['a']), $onHand(itemId: $voidedLine['item'], combinationId: $voidedLine['c'])],
        ], want: [DocumentHelper::STATUS_VOIDED, [0, 0, 0, ''], 1, [], ['document' => 2.0, 'order' => 0.0], [8.0, 10.0]]);

        $standing = $twoVariantLine(quantity: 2, statusId: $deducting);
        $standingNote = $owedNote(docType: $noteType, orderId: $standing['order'], lineId: $standing['line'], itemId: $standing['item'], combinationId: $standing['a'], quantity: 2, bound: 2, arm: 'E25');
        $repointLine(orderId: $standing['order'], lineId: $standing['line'], combinationId: $standing['c']);
        InventoryBridge::syncOrderLines(orderId: $standing['order'], context: $ctx);
        DocumentIssuer::void(documentId: $standingNote, reason: InventoryFixtures::MARKER . ' ' . $token . ' E25', actorId: $ctx->userId);
        $mark = $movementMark();
        $standingDrain = $drainNote(documentId: $standingNote);

        $check(label: '[E25e] the note voided while its effect was owed: the drain stands the effect down and nothing converges; the line keeps its 2 out under the order on C', got: [
            $standingDrain,
            $movedSince(mark: $mark, itemId: $standing['item']),
            $lineOut(lineId: $standing['line']),
        ], want: [[1, 1, 0, ''], [], ['order' => 2.0]]);

        // (f) A note for part of the line: the order keeps the rest on C.
        $part = $twoVariantLine(quantity: 2, statusId: $deducting);
        $partNote = $owedNote(docType: $noteType, orderId: $part['order'], lineId: $part['line'], itemId: $part['item'], combinationId: $part['a'], quantity: 1, bound: 2, arm: 'E25');
        $repointLine(orderId: $part['order'], lineId: $part['line'], combinationId: $part['c']);
        InventoryBridge::syncOrderLines(orderId: $part['order'], context: $ctx);
        $partDrain = $drainNote(documentId: $partNote);

        $check(label: '[E25f] a note for 1 of the line\'s 2, the line moved to C first: A 9, C 9, the note has 1 out on A and the order the other 1 on C', got: [
            $partDrain,
            $onHand(itemId: $part['item'], combinationId: $part['a']),
            $onHand(itemId: $part['item'], combinationId: $part['c']),
            $lineRows(lineId: $part['line']),
        ], want: [[1, 1, 0, ''], 9.0, 9.0, [
            ['order', 'deduct', -2.0, $part['item'], $part['c']],
            ['document', 'deduct', -1.0, $part['item'], $part['a']],
            ['order', 'restore', 1.0, $part['item'], $part['c']],
        ]]);

        // Control: a line that stays on its variant, a whole note and a part note,
        // drained before and after the order's own deduction.
        $control = [];

        foreach (['whole, note first' => [2, true], 'whole, order first' => [2, false], 'part, note first' => [1, true], 'part, order first' => [1, false]] as $case => [$quantity, $noteFirst]) {
            $stay = $twoVariantLine(quantity: 2, statusId: $cancelling);
            $stayNote = $owedNote(docType: $noteType, orderId: $stay['order'], lineId: $stay['line'], itemId: $stay['item'], combinationId: $stay['a'], quantity: $quantity, bound: 2, arm: 'E25');

            if ($noteFirst) {
                $drainNote(documentId: $stayNote);
                $moveOrder(orderId: $stay['order'], statusId: $deducting);
            } else {
                $moveOrder(orderId: $stay['order'], statusId: $deducting);
                $drainNote(documentId: $stayNote);
            }

            $control[$case] = [$onHand(itemId: $stay['item'], combinationId: $stay['a']), $onHand(itemId: $stay['item'], combinationId: $stay['c']), $lineOut(lineId: $stay['line'])];
        }

        $check(label: '[E25k] control: a line that stays on its variant ends with its 2 out on A whichever moved first, whole note or part, as before', got: $control, want: [
            'whole, note first'  => [8.0, 10.0, ['document' => 2.0]],
            'whole, order first' => [8.0, 10.0, ['order' => 2.0]],
            'part, note first'   => [8.0, 10.0, ['document' => 1.0, 'order' => 1.0]],
            'part, order first'  => [8.0, 10.0, ['order' => 2.0]],
        ]);

        // The reservation floor: the convergence never deducts. An order claim
        // refused for stock another order reserves stays owed while a note for
        // part of its line is applied, and is applied in its own turn.
        $floored = $fx->item(columns: []);
        $fx->receive(itemId: $floored, combinationId: null, quantity: 5.0);
        $keeper = $fx->order(lines: [['item_id' => $floored, 'combination_id' => null, 'quantity' => 3]]);
        $k()->reserve(
            lines: [['item_id' => $floored, 'combination_id' => null, 'quantity' => 3.0, 'line_id' => $keeper['line_ids'][0]]],
            sourceType: 'order',
            sourceId: $keeper['order_id'],
            context: $ctx,
        );
        $owing = $fx->order(lines: [['item_id' => $floored, 'combination_id' => null, 'quantity' => 3]]);
        $owingLine = $owing['line_ids'][0];
        $raisedKeys[] = InventoryEffectOutbox::orderNoticeKey(orderId: $owing['order_id']);
        $refusedClaim = $moveOrder(orderId: $owing['order_id'], statusId: $deducting);
        $flooredNote = $owedNote(docType: $noteType, orderId: $owing['order_id'], lineId: $owingLine, itemId: $floored, combinationId: null, quantity: 2, bound: 3, arm: 'E25');
        $mark = $movementMark();
        $flooredDrain = $drainNote(documentId: $flooredNote);

        $check(label: '[E25r] the reservation floor: the order\'s claim refused for reserved stock stays owed; the note for 2 of its 3 is applied and the drain writes nothing else', got: [
            $refusedClaim['applied'],
            isset($refusedClaim['reservedFloor'][$owing['order_id']]),
            $flooredDrain,
            $movedSince(mark: $mark, itemId: $floored),
            $obligation(sourceType: 'order_claim', sourceId: $owing['order_id'])['status'] ?? null,
        ], want: [0, true, [1, 1, 0, ''], [['document', 'deduct', -2.0, 0]], InventoryEffectOutbox::STATUS_FAILED]);

        $k()->release(sourceType: 'order', sourceId: $keeper['order_id'], context: $ctx);
        // The next drain comes once the wait of the failed try has passed.
        $claimWaitPassed($owing['order_id']);
        $owedClaim = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $owing['order_id'], onlySourceType: 'order_claim');

        $check(label: '[E25r] once the other order lets go, the owed claim deducts the 1 the note left: 3 out for 3', got: [
            $owedClaim['applied'],
            $lineOut(lineId: $owingLine),
        ], want: [1, ['document' => 2.0, 'order' => 1.0]]);

        // (c) The convergence asked again, directly, for the line converged above.
        $mark = $movementMark();
        $direct = InventoryBridge::convergeDocumentLines(orderId: $moved['order'], lineIds: [$moved['line']], context: $ctx);

        $check(label: '[E25c] asked again directly, the convergence gives nothing back on a line it already converged', got: [
            $direct,
            $movedSince(mark: $mark, itemId: $moved['item']),
        ], want: [['restored_quantity' => 0.0, 'lines' => 0], []]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E25', e: $e);
} finally {
    $unpinPolicy();
    $armClose();
}

// =============================================================================
// [E26] Source: the drain converges the order's claim after a document's effect
// =============================================================================
echo "\n[E26] source: the drain converges the order's own claim right after a document's effect, whenever the obligation names an order, whatever the effect did this time; the convergence locks the order's row first, reads every source as the latest committed state, clamps, acts only on the named lines in a deducting status, only gives back, in one restore, and rolls back whole through its guard\n";

try {
    $sources = JPATH_ADMINISTRATOR . '/components/com_alfa/src/';
    $code = [
        'apply'                 => $squash(code: $methodCode(path: $sources . 'Service/Inventory/InventoryEffectOutbox.php', method: 'apply')),
        'documentOrderLines'    => $squash(code: $methodCode(path: $sources . 'Service/Inventory/InventoryEffectOutbox.php', method: 'documentOrderLines')),
        'convergeDocumentLines' => $squash(code: $methodCode(path: $sources . 'Service/Order/InventoryBridge.php', method: 'convergeDocumentLines')),
    ];

    /** What the code must say, judged on the given method bodies. */
    $converges = static fn (array $code): array => [
        'after the effect' => $inOrder(code: $code['apply'], needles: [
            "case'document':",
            '$applied=StockBridge::applyForDocument(',
            'if((int)$row->order_id>0){InventoryBridge::convergeDocumentLines(orderId:(int)$row->order_id,lineIds:self::documentOrderLines(documentId:(int)$row->source_id),);}',
            'return$applied;',
            "case'order_claim':",
        ]) && substr_count(haystack: $code['apply'], needle: 'convergeDocumentLines(') === 1,
        'the named lines' => $inOrder(code: $code['documentOrderLines'], needles: [
            "quoteName(name:'id_document').'='.\$documentId",
            "quoteName(name:'line_type').'='.\$db->quote(text:DocumentHelper::LINE_ITEM)",
            "quoteName(name:'id_order_item').'ISNOTNULL'",
            "quoteName(name:'id_item').'ISNOTNULL'",
        ]),
        'the convergence' => $inOrder(code: $code['convergeDocumentLines'], needles: [
            '$db->transactionStart(asSavepoint:true);',
            "'='.\$orderId.'FORUPDATE',)->loadResult();",
            '$lines=$statusId>0&&StockPolicy::claimFor(statusId:$statusId)===StockPolicy::CLAIM_PHYSICAL',
            "\\in_array(needle:\$line['line_id'],haystack:\$named,strict:true)",
            "\$foreign=\$service->foreignUnitNets(sourceType:'order',sourceId:\$orderId,lineIds:\$lineIds,current:true);",
            "\$own=\$service->lineUnitNets(sourceType:'order',sourceId:\$orderId,lineIds:\$lineIds,current:true);",
            '$identities=$service->lineIdentities(lines:$lines,current:true);',
            "\$sells=\$identities[\$line['line_id']]['item_id'].':'.\$identities[\$line['line_id']]['combination_id'];",
            "\$givenBack=self::givenBack(othersOn:\$foreign[\$line['line_id']]??[],ownUnits:\$units,sells:\$sells);",
            "\$share=self::ownShare(quantity:\$line['quantity'],othersOn:\$foreign[\$line['line_id']]??[],givenBack:\$givenBack);",
            "\$excess=array_sum(array:array_column(array:\$units,column_key:'deducted_net'))-\$givenBack-\$share;",
            '$restoreLines[]=[',
            'if($restoreLines!==[]){$restored=$service->restore(',
            'TransactionState::commitLevel(db:$db);',
            '}catch(\Throwable$e){TransactionState::rollBackLevel(db:$db,failure:$e);throw$e;}',
        ]) && substr_count(haystack: $code['convergeDocumentLines'], needle: '$service->restore(') === 1
            && !str_contains(haystack: $code['convergeDocumentLines'], needle: 'commitReservation(')
            && !str_contains(haystack: $code['convergeDocumentLines'], needle: '->reserve(')
            && !str_contains(haystack: $code['convergeDocumentLines'], needle: 'releaseLine('),
    ];

    $check(label: '[E26] the drain converges the order\'s claim right after a document\'s effect, whenever the obligation names an order, whatever the effect did this time; the convergence takes the order\'s row first, reads what every source has out as the latest committed state, takes the status commit\'s share (what the order put back of other sources\' stock counted once, on the units the line no longer sells), acts only on the lines the document names and only in a deducting status, only gives back, in one restore after it has walked every line, and rolls back whole through its guard', got: $converges(code: $code), want: [
        'after the effect' => true,
        'the named lines'  => true,
        'the convergence'  => true,
    ]);

    // One alteration per statement, in memory: the convergence only when the
    // effect moved something this time, or before the effect; every line of the
    // order; a snapshot read; a share of its own instead of the status commit's;
    // what the order put back counted again against what it has out; the claim
    // never asked; a deduction added; one restore per line; a rollback on the
    // driver itself.
    $converged = 'if((int)$row->order_id>0){InventoryBridge::convergeDocumentLines(orderId:(int)$row->order_id,lineIds:self::documentOrderLines(documentId:(int)$row->source_id),);}';
    $altered = [
        'after the effect' => [
            ['apply' => str_replace(search: $converged, replace: 'if($applied!==null){InventoryBridge::convergeDocumentLines(orderId:(int)$row->order_id,lineIds:self::documentOrderLines(documentId:(int)$row->source_id),);}', subject: $code['apply'])],
            ['apply' => str_replace(search: '$applied=StockBridge::applyForDocument(', replace: $converged . '$applied=StockBridge::applyForDocument(', subject: str_replace(search: $converged, replace: '', subject: $code['apply']))],
        ],
        'the named lines' => [
            ['documentOrderLines' => str_replace(search: ".'AND'.\$db->quoteName(name:'id_item').'ISNOTNULL'", replace: '', subject: $code['documentOrderLines'])],
        ],
        'the convergence' => [
            ['convergeDocumentLines' => str_replace(search: "\\in_array(needle:\$line['line_id'],haystack:\$named,strict:true)", replace: 'true', subject: $code['convergeDocumentLines'])],
            ['convergeDocumentLines' => str_replace(search: 'current:true);', replace: 'current:false);', subject: $code['convergeDocumentLines'])],
            ['convergeDocumentLines' => str_replace(
                search: "\$share=self::ownShare(quantity:\$line['quantity'],othersOn:\$foreign[\$line['line_id']]??[],givenBack:\$givenBack);",
                replace: "\$share=max(0.0,\$line['quantity']-max(0.0,array_sum(array:\$foreign[\$line['line_id']]??[])));",
                subject: $code['convergeDocumentLines'],
            )],
            ['convergeDocumentLines' => str_replace(search: "'deducted_net'))-\$givenBack-\$share;", replace: "'deducted_net'))-\$share;", subject: $code['convergeDocumentLines'])],
            ['convergeDocumentLines' => str_replace(search: '$statusId>0&&StockPolicy::claimFor(statusId:$statusId)===StockPolicy::CLAIM_PHYSICAL', replace: '$statusId>0', subject: $code['convergeDocumentLines'])],
            ['convergeDocumentLines' => str_replace(search: '$restoreLines[]=[', replace: '$service->commitReservation(request:newCommitmentRequest(sourceType:\'order\',sourceId:$orderId,lines:[]));$restoreLines[]=[', subject: $code['convergeDocumentLines'])],
            ['convergeDocumentLines' => str_replace(search: "'FORUPDATE',", replace: "'',", subject: $code['convergeDocumentLines'])],
            ['convergeDocumentLines' => str_replace(search: '}catch(\Throwable$e){TransactionState::rollBackLevel(db:$db,failure:$e);throw$e;}', replace: '}catch(\Throwable$e){$db->transactionRollback(true);throw$e;}', subject: $code['convergeDocumentLines'])],
            ['convergeDocumentLines' => str_replace(search: '$excess-=$give;', replace: '$excess-=$give;$service->restore(sourceType:\'order\',sourceId:$orderId,lines:[],);', subject: $code['convergeDocumentLines'])],
        ],
    ];
    $caught = [];

    foreach ($altered as $statement => $changes) {
        foreach ($changes as $index => $change) {
            $caught[$statement . ' #' . ($index + 1)] = $change === array_intersect_key($code, $change)
                ? 'not altered'
                : $converges(code: $change + $code)[$statement];
        }
    }

    $check(label: '[E26] each of those statements fails on every altered copy of its code', got: $caught, want: array_fill_keys(keys: array_keys(array: $caught), value: false));
} catch (\Throwable $e) {
    $armFailed(arm: 'E26', e: $e);
}

// =============================================================================
// [E27] Once an order's claim has applied, no line keeps a reservation beyond what it owes
// =============================================================================
echo "\n[E27] once an order's stock claim has applied in a deducting status, no line of it keeps a reservation beyond what it still owes the order, on whatever variant it stands; a refused claim keeps its reservations\n";

try {
    $noteType = $deductingType();
    $deducting = $statusFor(claim: StockPolicy::CLAIM_PHYSICAL);
    $holding = $statusFor(claim: StockPolicy::CLAIM_RESERVATION);

    if ($deducting <= 0) {
        $skipped(reason: '[E27] no published deducting order status on this site');
    } else {
        $fx->begin();
        $pinPolicy();

        if ($noteType === null || $holding <= 0) {
            $skipped(reason: '[E27a] [E27b] ' . ($noteType === null ? 'no document type deducts stock on this site' : 'no published reserving order status on this site'));
        } else {
            // (a) An order holding its line's 2 on A; a delivery note for the line is
            // drained (it takes the 2 the order held on A), then the order editor moves
            // the line to C, where the order now holds 2.
            $shipped = $twoVariantLine(quantity: 2, statusId: $deducting);
            $moveOrder(orderId: $shipped['order'], statusId: $holding);
            $shippedNote = $owedNote(docType: $noteType, orderId: $shipped['order'], lineId: $shipped['line'], itemId: $shipped['item'], combinationId: $shipped['a'], quantity: 2, bound: 2, arm: 'E27');
            $shippedDrain = $drainNote(documentId: $shippedNote);
            $repointLine(orderId: $shipped['order'], lineId: $shipped['line'], combinationId: $shipped['c']);
            InventoryBridge::syncOrderLines(orderId: $shipped['order'], context: $ctx);

            $check(label: '[E27a] precondition: a reserving order\'s line of 2, shipped by a delivery note on A and then moved to C, holds 2 on C; C has 10 on hand, 2 of them reserved', got: [
                $shippedDrain,
                $lineOut(lineId: $shipped['line']),
                $lineHold(lineId: $shipped['line'], itemId: $shipped['item'], combinationId: $shipped['a']),
                $lineHold(lineId: $shipped['line'], itemId: $shipped['item'], combinationId: $shipped['c']),
                $record(itemId: $shipped['item'], combinationId: $shipped['c'], locationId: $defaultLocation),
            ], want: [[1, 1, 0, ''], ['document' => 2.0], 0.0, 2.0, [10.0, 2.0]]);

            $shippedClaim = $moveOrder(orderId: $shipped['order'], statusId: $deducting);

            $check(label: '[E27a] the move into a deducting status applies, deducts nothing more and releases the 2 held on C: the line is out once, under the note, and holds nothing; C has 10 on hand, none reserved', got: [
                $shippedClaim['applied'],
                $lineOut(lineId: $shipped['line']),
                $lineHold(lineId: $shipped['line'], itemId: $shipped['item'], combinationId: $shipped['c']),
                $record(itemId: $shipped['item'], combinationId: $shipped['c'], locationId: $defaultLocation),
            ], want: [1, ['document' => 2.0], 0.0, [10.0, 0.0]]);

            // A later order for all of C's stock ships it: nothing is held for the
            // shipped order any more.
            $later = $fx->order(lines: [['item_id' => $shipped['item'], 'combination_id' => $shipped['c'], 'quantity' => 10]]);
            $raisedKeys[] = InventoryEffectOutbox::orderNoticeKey(orderId: $later['order_id']);
            $laterClaim = $moveOrder(orderId: $later['order_id'], statusId: $deducting);

            $check(label: '[E27a] a later order for all 10 of C then ships them', got: [
                $laterClaim['applied'],
                $lineOut(lineId: $later['line_ids'][0]),
                $record(itemId: $shipped['item'], combinationId: $shipped['c'], locationId: $defaultLocation),
            ], want: [1, ['order' => 10.0], [0.0, 0.0]]);

            // (b) E25d's path: the line moved to C while the note's effect was owed,
            // the note drained while the order holds reservations (its hold on C
            // stands), then the move into a deducting status.
            $held = $twoVariantLine(quantity: 2, statusId: $deducting);
            $moveOrder(orderId: $held['order'], statusId: $holding);
            $heldNote = $owedNote(docType: $noteType, orderId: $held['order'], lineId: $held['line'], itemId: $held['item'], combinationId: $held['a'], quantity: 2, bound: 2, arm: 'E27');
            $repointLine(orderId: $held['order'], lineId: $held['line'], combinationId: $held['c']);
            InventoryBridge::syncOrderLines(orderId: $held['order'], context: $ctx);
            $heldDrain = $drainNote(documentId: $heldNote);
            $heldBefore = $lineHold(lineId: $held['line'], itemId: $held['item'], combinationId: $held['c']);
            $heldClaim = $moveOrder(orderId: $held['order'], statusId: $deducting);

            $check(label: '[E27b] the line moved to C while its note was owed and the note drained in the reserving status (2 held on C), then the move into a deducting status: applied, the hold on C released, the line out once under the note on A, C 10 on hand with none reserved', got: [
                $heldDrain,
                $heldBefore,
                $heldClaim['applied'],
                $lineHold(lineId: $held['line'], itemId: $held['item'], combinationId: $held['c']),
                $lineOut(lineId: $held['line']),
                $record(itemId: $held['item'], combinationId: $held['c'], locationId: $defaultLocation),
            ], want: [[1, 1, 0, ''], 2.0, 1, 0.0, ['document' => 2.0], [10.0, 0.0]]);

        }

        // (c) An order in a deducting status whose line is out in full and still
        // holds 2 (staged through the inventory service): the order editor's save,
        // and for a second such order its status commit, let go of the 2.
        $doubled = $fx->item(columns: []);
        $fx->receive(itemId: $doubled, combinationId: null, quantity: 10.0);
        $doubledLines = [];

        foreach (['saved', 'committed'] as $name) {
            $order = $fx->order(lines: [['item_id' => $doubled, 'combination_id' => null, 'quantity' => 2]]);
            $moveOrder(orderId: $order['order_id'], statusId: $deducting);
            $k()->reserve(
                lines: [['item_id' => $doubled, 'combination_id' => null, 'quantity' => 2.0, 'line_id' => $order['line_ids'][0]]],
                sourceType: 'order',
                sourceId: $order['order_id'],
                context: $ctx,
                additive: true,
            );
            $doubledLines[$name] = ['order' => $order['order_id'], 'line' => $order['line_ids'][0]];
        }

        $doubledHolds = static function () use ($lineHold, $doubled, &$doubledLines): array {
            return array_map(
                callback: static fn (array $staged): float => $lineHold(lineId: $staged['line'], itemId: $doubled, combinationId: 0),
                array: $doubledLines,
            );
        };

        $check(label: '[E27c] precondition: two orders in a deducting status, each with its line of 2 out under the order and 2 more held; the record holds 6, 4 of them reserved', got: [
            $doubledHolds(),
            $record(itemId: $doubled, combinationId: 0, locationId: $defaultLocation),
        ], want: [['saved' => 2.0, 'committed' => 2.0], [6.0, 4.0]]);

        $mark = $movementMark();
        InventoryBridge::syncOrderLines(orderId: $doubledLines['saved']['order'], context: $ctx);
        $doubledClaim = $moveOrder(orderId: $doubledLines['committed']['order'], statusId: $deducting);

        $check(label: '[E27c] the order editor\'s save and the status commit each release the 2 their line holds beyond what it owes; nothing moves, each line keeps its 2 out', got: [
            $doubledHolds(),
            $doubledClaim['applied'],
            $movedSince(mark: $mark, itemId: $doubled),
            [$lineOut(lineId: $doubledLines['saved']['line']), $lineOut(lineId: $doubledLines['committed']['line'])],
            $record(itemId: $doubled, combinationId: 0, locationId: $defaultLocation),
        ], want: [['saved' => 0.0, 'committed' => 0.0], 1, [], [['order' => 2.0], ['order' => 2.0]], [6.0, 0.0]]);

        // (d) Backorders allowed: a first order holds 3 of 3 on hand, a second 2
        // more; the second's status commit would take stock backing the first's
        // reservation and is refused whole: it keeps its 2 as the claim it owes.
        if ($holding <= 0) {
            $skipped(reason: '[E27d] no published reserving order status on this site');
        } else {
            $params->set(path: 'backorder', value: 'allow');
            $scarce = $fx->item(columns: []);
            $fx->receive(itemId: $scarce, combinationId: null, quantity: 3.0);
            $ahead = $fx->order(lines: [['item_id' => $scarce, 'combination_id' => null, 'quantity' => 3]]);
            $moveOrder(orderId: $ahead['order_id'], statusId: $holding);
            $behind = $fx->order(lines: [['item_id' => $scarce, 'combination_id' => null, 'quantity' => 2]]);
            $moveOrder(orderId: $behind['order_id'], statusId: $holding);
            $raisedKeys[] = InventoryEffectOutbox::orderNoticeKey(orderId: $behind['order_id']);
            $refusedClaim = $moveOrder(orderId: $behind['order_id'], statusId: $deducting);

            $check(label: '[E27d] a status commit refused by the order of claims applies nothing and keeps its 2 reserved as the claim it still owes; its obligation stays owed', got: [
                $refusedClaim['applied'],
                isset($refusedClaim['reservedFloor'][$behind['order_id']]),
                $lineHold(lineId: $behind['line_ids'][0], itemId: $scarce, combinationId: 0),
                $lineOut(lineId: $behind['line_ids'][0]),
                $record(itemId: $scarce, combinationId: 0, locationId: $defaultLocation),
                $obligation(sourceType: 'order_claim', sourceId: $behind['order_id'])['status'] ?? null,
            ], want: [0, true, 2.0, [], [3.0, 5.0], InventoryEffectOutbox::STATUS_FAILED]);
        }
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E27', e: $e);
} finally {
    $unpinPolicy();
    $armClose();
}

// =============================================================================
// [E28] Source: what a line holds beyond what it owes goes once the claim applied
// =============================================================================
echo "\n[E28] source: the status commit releases what each line holds beyond its share only after the commit applied, and the order editor only in a deducting status after every line converged on the status commit's share; the release reads the latest committed state, measures what a line still owes on the variant it sells now, keeps no more than it holds there, lets every hold on another variant go whole first and a line that keeps nothing go whole\n";

try {
    $bridgeFile = JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Order/InventoryBridge.php';
    $code = [
        'commitOrder'         => $squash(code: $methodCode(path: $bridgeFile, method: 'commitOrder')),
        'syncOrderLines'      => $squash(code: $methodCode(path: $bridgeFile, method: 'syncOrderLines')),
        'releaseBeyondShares' => $squash(code: $methodCode(path: $bridgeFile, method: 'releaseBeyondShares')),
    ];
    $afterCommit = 'self::releaseBeyondShares(service:$service,orderId:$orderId,lines:$orderLines,shares:$shares,context:$context??self::context());';
    $afterLines = 'if($deductMode){self::releaseBeyondShares(service:$service,orderId:$orderId,lines:$lines,shares:$shares,context:$context,identities:$identities);}';
    $owesOnUnit = "\$owes=max(0.0,\$shares[\$lineId]-\$onUnit['deducted_net']);";
    $keepsHeld = "\$keep=min(\$owes,\$onUnit['reserved_remainder']);";
    $wholeLine = "if(\$keep<=InventoryAvailabilityService::QUANTITY_TOLERANCE){\$released+=(float)\$service->releaseLine(sourceType:'order',sourceId:\$orderId,lineId:\$lineId,context:\$context,)['released_quantity'];continue;}";
    $otherUnits = "if(\$key===\$sells||\$unit['reserved_remainder']<=InventoryAvailabilityService::QUANTITY_TOLERANCE){continue;}";
    $otherWhole = "lineId:\$lineId,context:\$context,onlyItemId:\$unit['item_id'],onlyCombinationId:\$unit['combination_id'],)";
    $unitCapped = "quantity:\$beyond,context:\$context,onlyItemId:\$acting['item_id'],onlyCombinationId:\$acting['combination_id'],)";

    /** What the code must say, judged on the given method bodies. */
    $releases = static fn (array $code): array => [
        'the status commit' => $inOrder(code: $code['commitOrder'], needles: [
            "\$shares[\$line['line_id']]=\$ownTarget;",
            '$result=$service->commitReservation(',
            $afterCommit,
            'TransactionState::commitLevel(db:$db);',
        ]) && substr_count(haystack: $code['commitOrder'], needle: 'releaseBeyondShares(') === 1,
        'the order editor' => $inOrder(code: $code['syncOrderLines'], needles: [
            '$identities=$service->lineIdentities(lines:$lines,current:true);',
            "\$givenBack=self::givenBack(othersOn:\$foreignUnits[\$line['line_id']]??[],ownUnits:\$unitNets[\$line['line_id']]??[],sells:\$sellsKey);",
            "\$ownTarget=self::ownShare(quantity:\$line['quantity'],othersOn:\$foreignUnits[\$line['line_id']]??[],givenBack:\$givenBack);",
            "\$ownOut=\$lineState['deducted_net']-\$givenBack;",
            "if(\$deductMode){if(\$ownOut>\$ownTarget){",
            "'quantity'=>\$ownOut-\$ownTarget,",
            "\$shares[\$line['line_id']]=\$ownTarget;continue;}",
            "\$foreignOnUnit=self::stillOutOn(othersOn:\$foreignUnits[\$line['line_id']]??[],ownUnits:\$unitNets[\$line['line_id']]??[],unit:\$sellsKey);",
            '$service->reserve(',
            $afterLines,
            'foreach($stateas$lineId=>$lineState){',
        ]) && substr_count(haystack: $code['syncOrderLines'], needle: 'releaseBeyondShares(') === 1,
        'the release' => $inOrder(code: $code['releaseBeyondShares'], needles: [
            "\$held=\$service->lineUnitNets(sourceType:'order',sourceId:\$orderId,lineIds:array_keys(array:\$shares),current:true);",
            '$identities??=$service->lineIdentities(lines:$holding,current:true);',
            "\$sells=\$acting['item_id'].':'.\$acting['combination_id'];",
            "\$onUnit=\$units[\$sells]??['deducted_net'=>0.0,'reserved_remainder'=>0.0];",
            $owesOnUnit,
            $keepsHeld,
            $wholeLine,
            $otherUnits,
            $otherWhole,
            "\$beyond=\$onUnit['reserved_remainder']-\$keep;",
            $unitCapped,
        ]) && substr_count(haystack: $code['releaseBeyondShares'], needle: '->releaseLine(') === 3
            && !str_contains(haystack: $code['releaseBeyondShares'], needle: 'commitReservation(')
            && !str_contains(haystack: $code['releaseBeyondShares'], needle: '->restore('),
    ];

    $check(label: '[E28] the status commit releases after its commit and before it commits its transaction; the order editor converges every line on the status commit\'s share, what the order put back of other sources\' stock measured out of what it has out, sizes a reservation by what other sources still have out on the variant the line sells (what the order put back there counted again), and releases once every line converged, only in a deducting status, on the variants it read under the order lock; the release reads the latest committed state, measures what the line still owes on the variant it sells now (its share less what the order has out there), keeps no more of it than the line holds there, lets every hold on another variant go whole first, lets a line that keeps nothing go whole, and only releases', got: $releases(code: $code), want: [
        'the status commit' => true,
        'the order editor'  => true,
        'the release'       => true,
    ]);

    // One alteration per statement, in memory: the release before the commit, or
    // dropped; the editor releasing in every status; the editor's own share
    // instead of the status commit's; the editor measuring what the order has
    // out with what it put back counted again; a reservation sized as though
    // what the order put back were still out; a snapshot read; what the
    // line still owes measured over every variant, or what it has out ignored;
    // more kept than the line holds on its variant; a hold on another variant
    // kept; a capped release for a line that keeps nothing; the capped release
    // not held to the variant the line sells.
    $altered = [
        'the status commit' => [
            ['commitOrder' => str_replace(
                search: '$result=$service->commitReservation(',
                replace: $afterCommit . '$result=$service->commitReservation(',
                subject: str_replace(search: $afterCommit, replace: '', subject: $code['commitOrder']),
            )],
            ['commitOrder' => str_replace(search: $afterCommit, replace: '', subject: $code['commitOrder'])],
        ],
        'the order editor' => [
            ['syncOrderLines' => str_replace(search: $afterLines, replace: str_replace(search: 'if($deductMode)', replace: 'if(true)', subject: $afterLines), subject: $code['syncOrderLines'])],
            ['syncOrderLines' => str_replace(
                search: "\$ownTarget=self::ownShare(quantity:\$line['quantity'],othersOn:\$foreignUnits[\$line['line_id']]??[],givenBack:\$givenBack);",
                replace: "\$ownTarget=max(0.0,\$line['quantity']-max(0.0,(float)(\$lineState['foreign_deducted_net']??0.0)));",
                subject: $code['syncOrderLines'],
            )],
            ['syncOrderLines' => str_replace(search: 'if($deductMode){if($ownOut>$ownTarget){', replace: "if(\$deductMode){if(\$lineState['deducted_net']>\$ownTarget){", subject: $code['syncOrderLines'])],
            ['syncOrderLines' => str_replace(
                search: "\$foreignOnUnit=self::stillOutOn(othersOn:\$foreignUnits[\$line['line_id']]??[],ownUnits:\$unitNets[\$line['line_id']]??[],unit:\$sellsKey);",
                replace: "\$foreignOnUnit=max(0.0,(float)(\$foreignUnits[\$line['line_id']][\$sellsKey]??0.0));",
                subject: $code['syncOrderLines'],
            )],
        ],
        'the release' => [
            ['releaseBeyondShares' => str_replace(search: 'current:true);', replace: 'current:false);', subject: $code['releaseBeyondShares'])],
            ['releaseBeyondShares' => str_replace(
                search: $owesOnUnit,
                replace: "\$owes=max(0.0,\$shares[\$lineId]-array_sum(array:array_column(array:\$units,column_key:'deducted_net')));",
                subject: $code['releaseBeyondShares'],
            )],
            ['releaseBeyondShares' => str_replace(search: $owesOnUnit, replace: '$owes=$shares[$lineId];', subject: $code['releaseBeyondShares'])],
            ['releaseBeyondShares' => str_replace(search: $keepsHeld, replace: '$keep=$owes;', subject: $code['releaseBeyondShares'])],
            ['releaseBeyondShares' => str_replace(search: $otherUnits, replace: 'if(true){continue;}', subject: $code['releaseBeyondShares'])],
            ['releaseBeyondShares' => str_replace(search: $wholeLine, replace: str_replace(search: 'lineId:$lineId,context:', replace: 'lineId:$lineId,quantity:$keep,context:', subject: $wholeLine), subject: $code['releaseBeyondShares'])],
            ['releaseBeyondShares' => str_replace(search: $unitCapped, replace: 'quantity:$beyond,context:$context,)', subject: $code['releaseBeyondShares'])],
        ],
    ];
    $caught = [];

    foreach ($altered as $statement => $changes) {
        foreach ($changes as $index => $change) {
            $caught[$statement . ' #' . ($index + 1)] = $change === array_intersect_key($code, $change)
                ? 'not altered'
                : $releases(code: $change + $code)[$statement];
        }
    }

    $check(label: '[E28] each of those statements fails on every altered copy of its code', got: $caught, want: array_fill_keys(keys: array_keys(array: $caught), value: false));
} catch (\Throwable $e) {
    $armFailed(arm: 'E28', e: $e);
}

// =============================================================================
// [E29] A reinstated order deducts its whole line on the variant it sells now
// =============================================================================
echo "\n[E29] a line a delivery note shipped on A, given back under its order by a cancellation, reinstated and moved to C owes its whole quantity again on C: the move into a deducting status deducts it there in full, or is refused for C's stock; the audit lists nothing for a line deducted in full\n";

/**
 * Inside the arm's transaction: a product with variants A (10 on hand) and C (as many as
 * given), and a live order (out of the trash, so the audit judges its line) with a line of
 * the given quantity on A, held in a reserving status; a delivery note
 * ships 2 of it on A; the order is cancelled, which gives the note's 2 back under the order;
 * it is reinstated in the reserving status and, unless told otherwise, the order editor moves
 * the line to C, where the order now holds it. With what each step applied, what is out for
 * the line per source, and what it holds on A and on C.
 *
 * @param int    $quantity The line's quantity.
 * @param array  $statuses The statuses it moves through: deducting, holding, cancelling.
 * @param string $noteType A document type whose stock effect deducts.
 * @param float  $onC      What C has on hand.
 * @param bool   $move     Whether the order editor moves the line to C.
 *
 * @return array{item: int, a: int, c: int, order: int, line: int, steps: array, out: array, held: array}
 */
$reinstated = static function (int $quantity, array $statuses, string $noteType, float $onC = 10.0, bool $move = true) use (
    $fx, $liveOrder, $setStatus, $moveOrder, $owedNote, $drainNote, $repointLine, $lineOut, $lineHold, $ctx
): array {
    $item = $fx->item(columns: []);
    $a = $fx->combination(itemId: $item, columns: ['manage_stock' => 1]);
    $c = $fx->combination(itemId: $item, columns: ['manage_stock' => 1]);
    $fx->receive(itemId: $item, combinationId: $a, quantity: 10.0);
    $fx->receive(itemId: $item, combinationId: $c, quantity: $onC);
    $order = $fx->order(lines: [['item_id' => $item, 'combination_id' => $a, 'quantity' => $quantity]]);
    $line = ['item' => $item, 'a' => $a, 'c' => $c, 'order' => $order['order_id'], 'line' => $order['line_ids'][0]];
    $liveOrder(orderId: $line['order']);
    $setStatus(orderId: $line['order'], statusId: $statuses['deducting']);
    $moveOrder(orderId: $line['order'], statusId: $statuses['holding']);
    $note = $owedNote(docType: $noteType, orderId: $line['order'], lineId: $line['line'], itemId: $item, combinationId: $a, quantity: 2, bound: $quantity, arm: 'E29');
    $line['steps'] = [
        $drainNote(documentId: $note),
        $moveOrder(orderId: $line['order'], statusId: $statuses['cancelling'])['applied'],
        $moveOrder(orderId: $line['order'], statusId: $statuses['holding'])['applied'],
    ];

    if ($move) {
        $repointLine(orderId: $line['order'], lineId: $line['line'], combinationId: $c);
        InventoryBridge::syncOrderLines(orderId: $line['order'], context: $ctx);
    }

    $line['out'] = $lineOut(lineId: $line['line']);
    $line['held'] = [
        $lineHold(lineId: $line['line'], itemId: $item, combinationId: $a),
        $lineHold(lineId: $line['line'], itemId: $item, combinationId: $c),
    ];

    return $line;
};

/** What one line holds now, on A and on C. */
$heldOn = static fn (array $line): array => [
    $lineHold(lineId: $line['line'], itemId: $line['item'], combinationId: $line['a']),
    $lineHold(lineId: $line['line'], itemId: $line['item'], combinationId: $line['c']),
];

/**
 * The audit's excess_reservation and short_deduction findings for one product, each as
 * [line, projection, canonical, drift].
 */
$auditOf = static function (int $itemId): array {
    $findings = (new InventoryIntegrityReader())->audit(itemIds: [$itemId])['findings'];
    $facts = static fn (array $finding): array => [
        (int) $finding['detail']['line_id'],
        round(num: (float) $finding['projection'], precision: 4),
        round(num: (float) $finding['canonical'], precision: 4),
        round(num: (float) $finding['drift'], precision: 4),
    ];

    return [
        array_map(callback: $facts, array: $findings[InventoryIntegrityReader::CATEGORY_EXCESS_RESERVATION]),
        array_map(callback: $facts, array: $findings[InventoryIntegrityReader::CATEGORY_SHORT_DEDUCTION]),
    ];
};

/** The statuses a reinstated order moves through, and a deducting document type; a reason when the site lacks one. */
$reinstatement = static function () use ($deductingType, $statusFor): array {
    $statuses = [
        'deducting'  => $statusFor(claim: StockPolicy::CLAIM_PHYSICAL),
        'holding'    => $statusFor(claim: StockPolicy::CLAIM_RESERVATION),
        'cancelling' => $statusFor(claim: StockPolicy::CLAIM_NONE),
    ];
    $noteType = $deductingType();

    return [$statuses, $noteType, match (true) {
        $noteType === null              => 'no document type deducts stock on this site',
        $statuses['deducting'] <= 0     => 'no published deducting order status on this site',
        $statuses['holding'] <= 0       => 'no published reserving order status on this site',
        $statuses['cancelling'] <= 0    => 'no published cancellation status on this site',
        default                         => null,
    }];
};

try {
    [$statuses, $noteType, $lacking] = $reinstatement();

    if ($lacking !== null) {
        $skipped(reason: '[E29] ' . $lacking);
    } else {
        $fx->begin();
        $pinPolicy();

        // (a) A line of 2: the order put the note's 2 back on A, so they are not out any
        // more and the line owes its 2 on C, where the order holds them.
        $two = $reinstated(quantity: 2, statuses: $statuses, noteType: $noteType);

        $check(label: '[E29a] precondition: a line of 2 shipped by a delivery note on A, its order cancelled and reinstated, the line moved to C: the note has 2 out and the order -2, both on A; the line holds nothing on A and 2 on C', got: [
            $two['steps'],
            $two['out'],
            $two['held'],
        ], want: [[[1, 1, 0, ''], 1, 1], ['document' => 2.0, 'order' => -2.0], [0.0, 2.0]]);

        $twoClaim = $moveOrder(orderId: $two['order'], statusId: $statuses['deducting']);

        $check(label: '[E29a] the move into a deducting status deducts the line\'s 2 on C from its hold there, so 2 of 2 are out in all and nothing is held; C has 8 on hand, none reserved; the audit lists the line neither as short of its deduction nor as holding beyond what it owes', got: [
            $twoClaim['applied'],
            $lineOut(lineId: $two['line']),
            $heldOn(line: $two),
            $record(itemId: $two['item'], combinationId: $two['c'], locationId: $defaultLocation),
            $auditOf(itemId: $two['item']),
        ], want: [1, ['document' => 2.0, 'order' => 0.0], [0.0, 0.0], [8.0, 0.0], [[], []]]);

        $twoLater = $fx->order(lines: [['item_id' => $two['item'], 'combination_id' => $two['c'], 'quantity' => 8]]);
        $raisedKeys[] = InventoryEffectOutbox::orderNoticeKey(orderId: $twoLater['order_id']);
        $twoLaterClaim = $moveOrder(orderId: $twoLater['order_id'], statusId: $statuses['deducting']);

        $check(label: '[E29a] a later order for the 8 C has left then ships them: nothing is held for the reinstated order', got: [
            $twoLaterClaim['applied'],
            $lineOut(lineId: $twoLater['line_ids'][0]),
            $record(itemId: $two['item'], combinationId: $two['c'], locationId: $defaultLocation),
        ], want: [1, ['order' => 8.0], [0.0, 0.0]]);

        // (b) A line of 4: the order holds its 4 on C, and the status commit deducts all
        // 4 there.
        $four = $reinstated(quantity: 4, statuses: $statuses, noteType: $noteType);

        $check(label: '[E29b] precondition: a line of 4, the same route: the note has 2 out and the order -2, both on A; the line holds nothing on A and 4 on C', got: [
            $four['steps'],
            $four['out'],
            $four['held'],
        ], want: [[[1, 1, 0, ''], 1, 1], ['document' => 2.0, 'order' => -2.0], [0.0, 4.0]]);

        $fourClaim = $moveOrder(orderId: $four['order'], statusId: $statuses['deducting']);

        $check(label: '[E29b] the move into a deducting status deducts the line\'s 4 on C from its hold there, so 4 of 4 are out in all and nothing is held; C has 6 on hand, none reserved; the audit lists nothing for the line', got: [
            $fourClaim['applied'],
            $lineOut(lineId: $four['line']),
            $heldOn(line: $four),
            $record(itemId: $four['item'], combinationId: $four['c'], locationId: $defaultLocation),
            $auditOf(itemId: $four['item']),
        ], want: [1, ['document' => 2.0, 'order' => 2.0], [0.0, 0.0], [6.0, 0.0], [[], []]]);

        $fourLater = $fx->order(lines: [['item_id' => $four['item'], 'combination_id' => $four['c'], 'quantity' => 6]]);
        $raisedKeys[] = InventoryEffectOutbox::orderNoticeKey(orderId: $fourLater['order_id']);
        $fourLaterClaim = $moveOrder(orderId: $fourLater['order_id'], statusId: $statuses['deducting']);

        $check(label: '[E29b] a later order for the 6 C has left then ships them', got: [
            $fourLaterClaim['applied'],
            $lineOut(lineId: $fourLater['line_ids'][0]),
            $record(itemId: $four['item'], combinationId: $four['c'], locationId: $defaultLocation),
        ], want: [1, ['order' => 6.0], [0.0, 0.0]]);

        // (c) C holds 1 for the line of 2 (backorders allowed, so the order editor could
        // hold the 2 there): the status commit needs 2 on C and is refused whole for C's
        // stock, as every stock movement short of physical stock is.
        $params->set(path: 'backorder', value: 'allow');
        $short = $reinstated(quantity: 2, statuses: $statuses, noteType: $noteType, onC: 1.0);
        $raisedKeys[] = InventoryEffectOutbox::orderNoticeKey(orderId: $short['order']);
        $shortMark = $movementMark();
        $shortClaim = $moveOrder(orderId: $short['order'], statusId: $statuses['deducting']);

        $check(label: '[E29c] C holds 1 for the line of 2: the move into a deducting status is refused for C\'s physical stock with the stock refusal, and its stock movement stays owed; nothing moves, the line keeps its 2 reserved on C as the claim it still owes, and the audit lists the line under neither category while the movement is owed', got: [
            $short['steps'],
            $short['held'],
            $shortClaim['applied'],
            $shortClaim['failed'],
            isset($shortClaim['reservedFloor'][$short['order']]),
            str_contains(haystack: (string) ($shortClaim['errors'][$short['order']] ?? ''), needle: '1.00 physical at location #' . $defaultLocation . ', 2.00 asked'),
            $obligation(sourceType: 'order_claim', sourceId: $short['order'])['status'] ?? null,
            $movedSince(mark: $shortMark, itemId: $short['item']),
            $lineOut(lineId: $short['line']),
            $heldOn(line: $short),
            $record(itemId: $short['item'], combinationId: $short['c'], locationId: $defaultLocation),
            $auditOf(itemId: $short['item']),
        ], want: [[[1, 1, 0, ''], 1, 1], [0.0, 2.0], 0, 1, false, true, InventoryEffectOutbox::STATUS_FAILED, [], ['document' => 2.0, 'order' => -2.0], [0.0, 2.0], [1.0, 2.0], [[], []]]);
        $params->set(path: 'backorder', value: 'deny');

        // (d) The line of (a) left holding its 2 on C in a deducting status, no claim
        // applied since: it owes its 2 on C, so the audit lists it as short of its
        // deduction, not as holding beyond what it owes, and the order editor's save
        // deducts the 2 on C from its hold.
        $left = $reinstated(quantity: 2, statuses: $statuses, noteType: $noteType);
        $setStatus(orderId: $left['order'], statusId: $statuses['deducting']);
        $listed = $auditOf(itemId: $left['item']);
        InventoryBridge::syncOrderLines(orderId: $left['order'], context: $ctx);

        $check(label: '[E29d] the line holding its 2 on C in a deducting status is listed by the audit as short of its deduction (2 ordered, none delivered, 2 missing) and not as holding beyond what it owes; the order editor\'s save deducts the 2 on C from its hold, and the audit then lists nothing', got: [
            $left['held'],
            $listed,
            $heldOn(line: $left),
            $lineOut(lineId: $left['line']),
            $record(itemId: $left['item'], combinationId: $left['c'], locationId: $defaultLocation),
            $auditOf(itemId: $left['item']),
        ], want: [[0.0, 2.0], [[], [[$left['line'], 2.0, 0.0, 2.0]]], [0.0, 0.0], ['document' => 2.0, 'order' => 0.0], [8.0, 0.0], [[], []]]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E29', e: $e);
} finally {
    $unpinPolicy();
    $armClose();
}

// =============================================================================
// [E30] Only what the order put back stops counting as out, and only once
// =============================================================================
echo "\n[E30] only the order's own give-back stops counting as out, and only once: on the variant the line still sells it is counted where the order's own deduction is measured; a physical return and the order's own deduction on another variant are no give-back; a later delivery note and the order editor converge on the same share, and a reinstated line's reservation covers what its order put back\n";

try {
    [$statuses, $noteType, $lacking] = $reinstatement();

    if ($lacking !== null) {
        $skipped(reason: '[E30] ' . $lacking);
    } else {
        $fx->begin();
        $pinPolicy();

        // (a) The route of E29 for a line of 4 left on A: the 2 the order put back on A
        // are on the shelf again, so the reinstated line holds its 4 there; the order's
        // own net on A, which the status commit measures, already counts the 2 it put
        // back, so it is not counted again in the share.
        $stays = $reinstated(quantity: 4, statuses: $statuses, noteType: $noteType, move: false);
        $staysClaim = $moveOrder(orderId: $stays['order'], statusId: $statuses['deducting']);

        $check(label: '[E30a] a reinstated line of 4 left on A, a note\'s 2 out there and given back by its order, holds its 4 on A again: the move into a deducting status deducts 4 on A from that hold, so 4 of 4 are out in all, not 6; A has 6 on hand, nothing held; the audit lists nothing for the line', got: [
            $stays['steps'],
            $stays['out'],
            $stays['held'],
            $staysClaim['applied'],
            $lineOut(lineId: $stays['line']),
            $heldOn(line: $stays),
            $record(itemId: $stays['item'], combinationId: $stays['a'], locationId: $defaultLocation),
            $auditOf(itemId: $stays['item']),
        ], want: [[[1, 1, 0, ''], 1, 1], ['document' => 2.0, 'order' => -2.0], [4.0, 0.0], 1, ['document' => 2.0, 'order' => 2.0], [0.0, 0.0], [6.0, 0.0], [[], []]]);

        // (b) A physical return is no give-back by the order: a line of 2 shipped by a
        // delivery note on A, 1 of it returned to A by a return, then moved to C.
        $returned = $twoVariantLine(quantity: 2, statusId: $statuses['deducting']);
        $moveOrder(orderId: $returned['order'], statusId: $statuses['holding']);
        $returnedNote = $owedNote(docType: $noteType, orderId: $returned['order'], lineId: $returned['line'], itemId: $returned['item'], combinationId: $returned['a'], quantity: 2, bound: 2, arm: 'E30');
        $returnedDrain = $drainNote(documentId: $returnedNote);
        $k()->restore(
            sourceType: InventoryService::SOURCE_RETURN,
            sourceId:   1900000000 + random_int(min: 1, max: 90000),
            lines:      [['item_id' => $returned['item'], 'combination_id' => $returned['a'], 'line_id' => $returned['line'], 'quantity' => 1.0]],
            context:    $ctx,
        );
        $repointLine(orderId: $returned['order'], lineId: $returned['line'], combinationId: $returned['c']);
        InventoryBridge::syncOrderLines(orderId: $returned['order'], context: $ctx);
        $returnedHeld = $heldOn(line: $returned);
        $returnedClaim = $moveOrder(orderId: $returned['order'], statusId: $statuses['deducting']);

        $check(label: '[E30b] a line of 2 shipped by a delivery note on A, 1 of it returned to A by a return, moved to C and held there: the move into a deducting status deducts the 1 the line still owes on C and releases the other, so its net out is its 2 (the note\'s 2, the return\'s 1 back, the order\'s 1); C has 9 on hand, none reserved', got: [
            $returnedDrain,
            $returnedHeld,
            $returnedClaim['applied'],
            $lineOut(lineId: $returned['line']),
            $heldOn(line: $returned),
            $record(itemId: $returned['item'], combinationId: $returned['c'], locationId: $defaultLocation),
        ], want: [[1, 1, 0, ''], [0.0, 2.0], 1, ['document' => 2.0, 'order' => 1.0, 'return' => -1.0], [0.0, 0.0], [9.0, 0.0]]);

        // (c) The order's own deduction on another variant is no give-back: a deducting
        // line of 4 with a note's 2 and its order's own 2 out on A, moved to C by the
        // order editor.
        $shipped = $twoVariantLine(quantity: 4, statusId: $statuses['deducting']);
        $moveOrder(orderId: $shipped['order'], statusId: $statuses['holding']);
        $shippedNote = $owedNote(docType: $noteType, orderId: $shipped['order'], lineId: $shipped['line'], itemId: $shipped['item'], combinationId: $shipped['a'], quantity: 2, bound: 4, arm: 'E30');
        $shippedSteps = [
            $drainNote(documentId: $shippedNote),
            $moveOrder(orderId: $shipped['order'], statusId: $statuses['deducting'])['applied'],
        ];
        $shippedBefore = [
            $lineOut(lineId: $shipped['line']),
            $record(itemId: $shipped['item'], combinationId: $shipped['a'], locationId: $defaultLocation),
        ];
        $repointLine(orderId: $shipped['order'], lineId: $shipped['line'], combinationId: $shipped['c']);
        InventoryBridge::syncOrderLines(orderId: $shipped['order'], context: $ctx);

        $check(label: '[E30c] a deducting line of 4 with a delivery note\'s 2 and its order\'s own 2 out on A, moved to C by the order editor: the order\'s 2 on A are its own deduction, not a give-back, so they come back from A and are deducted on C, and the line is out in full once; A and C have 8 on hand each, nothing held', got: [
            $shippedSteps,
            $shippedBefore,
            $lineOut(lineId: $shipped['line']),
            $record(itemId: $shipped['item'], combinationId: $shipped['a'], locationId: $defaultLocation),
            $record(itemId: $shipped['item'], combinationId: $shipped['c'], locationId: $defaultLocation),
            $heldOn(line: $shipped),
        ], want: [[[1, 1, 0, ''], 1], [['document' => 2.0, 'order' => 2.0], [6.0, 0.0]], ['document' => 2.0, 'order' => 2.0], [8.0, 0.0], [8.0, 0.0], [0.0, 0.0]]);

        // (d) A second delivery note frozen on A, its effect owed, lands after the order
        // deducted the reinstated line in full on C: the convergence after its effect
        // takes the status commit's share, so the order's 2 on C come back.
        $later = $reinstated(quantity: 2, statuses: $statuses, noteType: $noteType);
        $laterNote = $owedNote(docType: $noteType, orderId: $later['order'], lineId: $later['line'], itemId: $later['item'], combinationId: $later['a'], quantity: 2, bound: 2, arm: 'E30');
        $laterClaim = $moveOrder(orderId: $later['order'], statusId: $statuses['deducting']);
        $laterBefore = [
            $lineOut(lineId: $later['line']),
            $record(itemId: $later['item'], combinationId: $later['c'], locationId: $defaultLocation),
        ];
        $laterDrain = $drainNote(documentId: $laterNote);

        $check(label: '[E30d] a second delivery note frozen on A lands after the order deducted the reinstated line\'s 2 on C: the convergence after its effect gives back the order\'s 2 on C, so the line is out once, under the notes; A has 8 on hand, C 10', got: [
            $laterClaim['applied'],
            $laterBefore,
            $laterDrain,
            $lineOut(lineId: $later['line']),
            $record(itemId: $later['item'], combinationId: $later['a'], locationId: $defaultLocation),
            $record(itemId: $later['item'], combinationId: $later['c'], locationId: $defaultLocation),
        ], want: [1, [['document' => 2.0, 'order' => 0.0], [8.0, 0.0]], [1, 1, 0, ''], ['document' => 4.0, 'order' => -2.0], [8.0, 0.0], [10.0, 0.0]]);

        // (e) The order editor lowering the reinstated line to 1 after its order deducted
        // it in full on C converges on the same share: 1 comes back on C.
        $lowered = $reinstated(quantity: 2, statuses: $statuses, noteType: $noteType);
        $loweredClaim = $moveOrder(orderId: $lowered['order'], statusId: $statuses['deducting']);
        $db->setQuery(query: "UPDATE `{$p}alfa_order_items` SET quantity = 1 WHERE id = {$lowered['line']} AND id_order = {$lowered['order']}")->execute();
        InventoryBridge::syncOrderLines(orderId: $lowered['order'], context: $ctx);

        $check(label: '[E30e] the order editor lowering the reinstated line from 2 to 1 after its order deducted it in full on C gives back 1 on C, so the line\'s 1 is out once; C has 9 on hand; the audit lists nothing for the line', got: [
            $loweredClaim['applied'],
            $lineOut(lineId: $lowered['line']),
            $record(itemId: $lowered['item'], combinationId: $lowered['c'], locationId: $defaultLocation),
            $auditOf(itemId: $lowered['item']),
        ], want: [1, ['document' => 2.0, 'order' => -1.0], [9.0, 0.0], [[], []]]);

        // (f) The route of E29 for a line of 2 a delivery note shipped in full, left on A:
        // the order put the note's 2 back on A, so in the reserving status the reinstated
        // line waits with its whole claim again, its 2 held on A.
        $whole = $reinstated(quantity: 2, statuses: $statuses, noteType: $noteType, move: false);

        $check(label: '[E30f] a reinstated line of 2 left on A whose delivery note shipped all of it, given back by its order\'s cancellation: in the reserving status it holds its 2 on A again; A has 10 on hand, 2 of them reserved', got: [
            $whole['steps'],
            $whole['out'],
            $whole['held'],
            $record(itemId: $whole['item'], combinationId: $whole['a'], locationId: $defaultLocation),
        ], want: [[[1, 1, 0, ''], 1, 1], ['document' => 2.0, 'order' => -2.0], [2.0, 0.0], [10.0, 2.0]]);


        // (h) That line's move into a deducting status: the order's own net on A is -2
        // (it put the note's 2 back there), so the status commit deducts the 2 again, from
        // the line's hold, and the line is out once.
        $wholeClaim = $moveOrder(orderId: $whole['order'], statusId: $statuses['deducting']);

        $check(label: '[E30h] the reinstated line of 2 left on A whose note shipped all of it: the move into a deducting status deducts its 2 on A from its hold, so 2 of 2 are out in all and nothing is held; A has 8 on hand, none reserved; the audit lists nothing for the line', got: [
            $wholeClaim['applied'],
            $lineOut(lineId: $whole['line']),
            $heldOn(line: $whole),
            $record(itemId: $whole['item'], combinationId: $whole['a'], locationId: $defaultLocation),
            $auditOf(itemId: $whole['item']),
        ], want: [1, ['document' => 2.0, 'order' => 0.0], [0.0, 0.0], [8.0, 0.0], [[], []]]);

        // (g) The same line on its cancelled order, its variant then switched to untracked:
        // the 2 the order put back are to be covered again, so the order may not come
        // back into a status that holds reservations, which could hold none of them.
        $untracked = $twoVariantLine(quantity: 2, statusId: $statuses['deducting']);
        $liveOrder(orderId: $untracked['order']);
        $stateCurrency(orderId: $untracked['order']);
        $moveOrder(orderId: $untracked['order'], statusId: $statuses['holding']);
        $untrackedNote = $owedNote(docType: $noteType, orderId: $untracked['order'], lineId: $untracked['line'], itemId: $untracked['item'], combinationId: $untracked['a'], quantity: 2, bound: 2, arm: 'E30');
        $untrackedSteps = [
            $drainNote(documentId: $untrackedNote),
            $moveOrder(orderId: $untracked['order'], statusId: $statuses['cancelling'])['applied'],
        ];
        $untrackedSwitch = $k()->changeTracking(itemId: $untracked['item'], combinationId: $untracked['a'], value: 0, openingTargets: null, context: $ctx);
        $untrackedSentence = $unheldSentence(lineId: $untracked['line'], itemId: $untracked['item'], combinationId: $untracked['a'], quantity: '2');

        $check(label: '[E30g] a cancelled order whose line of 2 a delivery note shipped in full on A and the cancellation gave back, A then switched to untracked: the check a screen makes and the judgement under the stock-record locks both name the line with the 2 a reservation would cover, so the order may not come back into a status that holds reservations', got: [
            $untrackedSteps,
            $lineOut(lineId: $untracked['line']),
            $untrackedSwitch['operation_id'] !== null,
            Transition::refusalReason(orderId: $untracked['order'], toStatusId: $statuses['holding']),
            InventoryBridge::unheldClaimRefusal(orderId: $untracked['order'], claim: StockPolicy::CLAIM_RESERVATION, lock: true),
        ], want: [[[1, 1, 0, ''], 1], ['document' => 2.0, 'order' => -2.0], true, rtrim(string: $untrackedSentence, characters: '.'), $untrackedSentence]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E30', e: $e);
} finally {
    $unpinPolicy();
    $armClose();
}

// =============================================================================
// [E31] (2026-10-08, FIX11 B-4) A credit note's stock effect, delivered again
// after the convergence that follows it failed, brings nothing more back
// =============================================================================
echo "\n[E31] a credit note's stock effect is applied by the drain, the order's convergence after it fails once, so the obligation stays owed; the next drain applies the same effect again and brings nothing more back\n";

try {
    $creditType = null;

    foreach (array_keys(array: DocumentHelper::typeRows()) as $alias) {
        if (DocumentHelper::stockEffectForDocument(docType: (string) $alias, isCombined: false) === DocumentHelper::STOCK_EFFECT_RESTORE) {
            $creditType = (string) $alias;

            break;
        }
    }

    if ($creditType === null) {
        $skipped(reason: '[E31] no document type restores stock on this site');
    } else {
        $fx->begin();
        $pinPolicy();

        // 5 received, an order line of 3 shipped: 2 on hand, 3 out.
        $item = $fx->item(columns: []);
        $fx->receive(itemId: $item, combinationId: null, quantity: 5.0);
        $order = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 3]]);
        $line = $order['line_ids'][0];
        $k()->commitReservation(request: new CommitmentRequest(sourceType: 'order', sourceId: $order['order_id'], lines: [[
            'item_id' => $item, 'combination_id' => null, 'quantity' => 3.0, 'ordered' => 3.0, 'line_id' => $line, 'mode' => 'target',
        ]]), context: $ctx);

        // An issued credit note for 1 of the 3, its stock effect owed.
        $credit = $owedNote(docType: $creditType, orderId: $order['order_id'], lineId: $line, itemId: $item, combinationId: null, quantity: 1, bound: 3, arm: 'E31');

        // The order's convergence after the effect fails once: its read of the order's
        // status under the row lock is refused, as a lock wait or a deadlock would end it.
        $injector = new class ($order['order_id']) implements \Joomla\Database\QueryMonitorInterface {
            public bool $thrown = false;

            public function __construct(private int $orderId)
            {
            }

            public function startQuery(string $sql, ?array $boundParams = null): void
            {
                if ($this->thrown
                    || !preg_match('/SELECT\s+`?id_order_status`?\s+FROM\s+\S*alfa_orders`?\s.*FOR\s+UPDATE/is', $sql)
                    || !preg_match('/(?<![0-9])' . $this->orderId . '(?![0-9])/', $sql)
                ) {
                    return;
                }

                $this->thrown = true;

                throw new \RuntimeException('E31 injected: the order\'s convergence failed once');
            }

            public function stopQuery(): void
            {
            }
        };
        $db->setMonitor($injector);

        try {
            $firstDrain = $drainNote(documentId: $credit);
        } finally {
            $db->setMonitor(null);
        }

        $afterFirst = [$record(itemId: $item, combinationId: 0, locationId: $defaultLocation), $lineOut(lineId: $line), $obligation(sourceType: 'document', sourceId: $credit)['status'] ?? null];
        // The next drain comes once the wait of the failed try has passed.
        $waitPassed((int) $scalar("SELECT id FROM `{$p}alfa_inventory_effect_outbox` WHERE source_type = 'document' AND source_id = {$credit}"));
        $secondDrain = $drainNote(documentId: $credit);
        $afterSecond = [$record(itemId: $item, combinationId: 0, locationId: $defaultLocation), $lineOut(lineId: $line), $obligation(sourceType: 'document', sourceId: $credit)['status'] ?? null];

        $check(label: '[E31] the first drain applies the credit note (3 on hand, 2 out, 1 back under the note) and, its convergence failing, leaves it owed (failed)', got: [
            $injector->thrown,
            [$firstDrain[0], $firstDrain[1], $firstDrain[2]],
            $afterFirst,
        ], want: [true, [1, 0, 1], [[3.0, 0.0], ['document' => -1.0, 'order' => 3.0], 'failed']]);
        $check(label: '[E31] the next drain applies the same effect again and brings nothing more back: 3 on hand, 2 out, the note\'s one restore of 1; the obligation settles applied', got: [
            [$secondDrain[0], $secondDrain[1], $secondDrain[2]],
            $afterSecond,
            $lineRows(lineId: $line),
        ], want: [[1, 1, 0], [[3.0, 0.0], ['document' => -1.0, 'order' => 3.0], 'applied'], [
            ['order', 'deduct', -3.0, $item, 0],
            ['document', 'restore', 1.0, $item, 0],
        ]]);
    }
} catch (\Throwable $e) {
    $armFailed(arm: 'E31', e: $e);
} finally {
    $db->setMonitor(null);
    $unpinPolicy();
    $armClose();
}

// =============================================================================
// [T] This run's fixtures are gone
// =============================================================================
echo "\n[T] teardown\n";

try {
    // A document row staged raw goes first, by id: the helper's teardown leaves
    // an order in place while a document names it. Nothing is found here once
    // the staging arm rolled back.
    $dropStagedDocuments();
    $fx->teardown();

    foreach ($raisedKeys as $key) {
        NotificationHelper::clear(dedupKey: $key, hard: true);
    }

    // Last, after every write of the teardown and outside any transaction: the delayed runs of the shop's checks that
    // the run's committed writes owed and that have not started.
    DelayedRuns::withdraw(db: $db, since: $since);

    $check('[T-residue] nothing of this run is left (read after every transaction closed)', $fx->residue(), []);

    $runMarker = $db->quote(text: InventoryFixtures::MARKER . ' ' . $token . ' %');
    $check(label: '[T-documents] no document row or document line carrying this run\'s marker is left', got: [
        (int) $scalar(sql: "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE note LIKE {$runMarker}"),
        (int) $scalar(sql: "SELECT COUNT(*) FROM `{$p}alfa_document_items` WHERE name LIKE {$runMarker}"),
    ], want: [0, 0]);
    $check('[T-notices] the notices this run raised are gone',
        $raisedKeys === [] ? 0 : (int) $scalar(
            "SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key IN ("
            . implode(',', array_map([$db, 'quote'], $raisedKeys)) . ')',
        ), 0);
    $check('[T-delayed] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
    $check('[T-shop] no shop row was changed: the run\'s reserving status lived in this process only', ProcessSeam::untouched(), []);
} catch (\Throwable $e) {
    $armFailed('T-residue', $e);
}

echo "\neffect refusal: {$pass} passed, {$fail} failed", $skip > 0 ? ", {$skip} skipped" : '', "\n";

exit($fail === 0 ? 0 : 1);
