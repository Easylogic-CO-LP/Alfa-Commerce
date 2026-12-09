<?php

/**
 * ORDER HISTORY KEEPS ITS STOCK IDENTITY; CURRENT SELLABILITY AND HISTORICAL
 * FULFILMENT ARE SEPARATE.
 *
 * The proofs for order lines whose inventory identity changed, end to
 * end across the kernel, the order bridge, the stock-effect queue, the
 * Inventory audit page, the catalogue editors and the storefront:
 *
 *   H1  A line sold on the product itself before it had combinations is
 *       fulfilled, returned and cancelled against the product's own stock; the
 *       listing, card, product page, availability split, figures and the
 *       combination's stock are identical before and after every step, and the
 *       audit classifies the lines instead of reporting them.
 *   H2  That product's own stock is never reopened for sale: the bare product
 *       is not added, a stored line for it is out of stock, a reservation on it
 *       is refused, its ceiling is 0 although it holds 5, no combination is
 *       chosen for it and no stock moves to a combination; the card and the
 *       product page do not sell it, the in/out split counts it out and
 *       hide-out-of-stock does not list it.
 *   H3  A line sold as a combination that no longer exists: its fulfilment is
 *       refused whole, naming the line and the combination, and the order's
 *       other line does not move; a cancellation with nothing to bring back
 *       moves nothing; a cancellation that has to bring units back is refused.
 *   H4  An operator binds such a line to a combination of the same product on
 *       the Inventory audit page: one complete resolution record (order and
 *       line, original identity, action, chosen identity, reason, operator,
 *       time, operation), the order line unchanged; fulfilment, return and
 *       cancellation then act on the bound combination. A combination generated
 *       again with the same signature (a new row) is NOT used until bound.
 *   H5  Recorded as the product itself (historical parent identity), such a
 *       line moves only the product's own stock.
 *   H6  Its stock effect stays refused across retries (the queue keeps it
 *       refused and the drain does not take it) until the resolution is
 *       recorded; then it is queued again and applied.
 *   H7  Deleting a combination that order history names archives it: it is
 *       gone from the storefront listing, card, product page and cart, the
 *       public API, the admin grid and the Studio, while its order line is
 *       still returned and fulfilled against it; generating it again brings the
 *       same row back.
 *   H8  Stock comes first: a combination holding stock with order history is
 *       refused for its stock, not archived.
 *   H9  Deleting a product with order history archives it, and only once its
 *       stock is clear: while it holds stock, or its figures disagree with its
 *       stock records, the delete is refused and nothing is archived. Stock on
 *       a product itself is not written off while an open order line still has
 *       to deduct it, naming that line, and is once that order is completed.
 *   H10 An open order line still to deduct from a combination that holds no
 *       stock keeps it from being deleted or archived, naming the order and the
 *       line, although the line was never reserved; once that order is
 *       completed the combination is archived: the cart and the reservation
 *       refuse a new sale of it, and a line placed on it anyway finds no stock
 *       on it to be fulfilled from.
 *   H11 A shelf that cannot supply the smallest quantity the cart accepts (the
 *       minimum rounded up to the order step) is out of stock on the listing,
 *       the in/out filter, the counts, the card, its reload, the product page,
 *       the cart, the public API and the search ranking, and the line maximum
 *       is 0; under backorders the product stays sellable everywhere; an order
 *       step the shelf can supply is in stock, one it cannot is out.
 *   H12 A variant product opens on its configured default only while that can
 *       be bought; otherwise on the first combination that can, in the
 *       combinations' own order (ordering, then id), whatever order the
 *       combinations are read or passed in.
 *   H13 A return onto a unit whose figures claim stock it has no records for is
 *       recorded (the movement, a first record holding exactly the returned
 *       quantity, the claimed figure not adopted, the integrity notice) and the
 *       unit is held: out of stock on every storefront surface and refused by
 *       the kernel, until the audited repair on the Inventory audit page ends
 *       the hold; then it sells from its records.
 *   H14 Whether a sale deducts stock is fixed when it is placed: a sale of an
 *       untracked variant deducts nothing after the variant tracks stock, a
 *       sale of a tracked one still deducts after the variant stops tracking,
 *       and a line placed before that fact was recorded is judged by its own
 *       stock history. A variant stops tracking only while no open order's
 *       line placed as a stock claim still relies on it: under an open order
 *       the switch is refused, counting that line and its order, and writes,
 *       reserves and releases nothing; the line is then reserved and delivered
 *       from its reservation, and once it is delivered in full the switch goes
 *       through. The sale that still deducts after its variant stopped
 *       tracking belongs to an order that was not open at that moment, and
 *       holds no reservation; such an order is refused every status that holds
 *       reservations, and the way back from the trash into one, until the
 *       variant tracks stock again, and still deducts as it was placed when it
 *       is fulfilled.
 *   H15 Deleting a product with order history archives it: it leaves the
 *       listing, the product page, the public API, the order-line picker and
 *       every cart, nothing new is reserved or received on it, and its order
 *       lines are still returned and fulfilled against its stock.
 *   H16 Stock a return brings back onto an archived combination or an archived
 *       product is written off on the Inventory audit page, with the reason,
 *       the operator, the movement type and the time on record; while an open
 *       order line still relies on that stock the write-off is refused, naming
 *       the line.
 *   H17 A recorded resolution is corrected, before stock has moved for the line
 *       on it, by a new resolution that supersedes it and keeps it unchanged; a
 *       correction naming a resolution that is no longer the effective one is
 *       refused; once stock has moved for the line on the recorded identity,
 *       a correction is refused. The line always has exactly one effective
 *       resolution.
 *   H18 A line whose whole product no longer exists keeps every stock
 *       operation refused: its fulfilment is refused whole, naming the line,
 *       and the order's other line does not move; a line that was no stock
 *       claim is refused too, never settled without stock, while its twin on a
 *       product that still exists is fulfilled deducting nothing; a
 *       cancellation that has to bring a unit back is refused; on the Inventory
 *       audit page neither the product itself nor a combination of another
 *       product can be recorded for it; the audit keeps it unresolved with
 *       nothing to bind it to; the order's queued stock claim stays refused and
 *       nothing queues it again.
 *   H19 A line sold as a combination that no longer exists, whose stock already
 *       moved there, is bound neither to the same combination generated again
 *       nor to the product itself: its stock history stays on the identity it
 *       happened on and is copied nowhere, its return and its order's
 *       cancellation stay refused, and the audit keeps it unresolved; a line of
 *       the same order sold as the same combination, with nothing moved on it,
 *       is bound to the new row and fulfilled there.
 *   H20 A physical return settles the delivery it brought back. A sale shipped
 *       from a combination that is then archived, and returned onto it while
 *       its order is still open: no open line relies on the combination in the
 *       kernel, the shared open-line reader or the audit, and its stock is
 *       written off on the Inventory audit page while the order is open;
 *       sending the returned quantity out again by a delivery note is refused
 *       by the stock floor. On a product that stays current, returned stock the
 *       open order no longer claims goes like any other once the operator takes
 *       it off, while a replacement reserved for the line is a claim its
 *       combination carries: removing that combination is refused, and the
 *       refusal counts the reservation beside the stock; and its stock may not
 *       go below that reservation: a Studio figure below it is refused in the
 *       floor sentence, while a figure down to exactly the reserved quantity
 *       applies.
 *   H21 An archived product is frozen until it is restored to the active
 *       catalogue: no combination is generated for it, publishing,
 *       unpublishing and trashing it are refused, nothing is received on it,
 *       and the restore is refused while the product itself holds stock beside
 *       a current combination. Once that stock is written off on the Inventory
 *       audit page, the Items list's restore brings it back unpublished under
 *       one recorded operation, moving no stock and leaving its order lines,
 *       their movements, resolution and placement records byte for byte as
 *       they were; it is then an ordinary product that takes stock, publishes,
 *       is listed, is reserved by a new order and takes a new combination.
 *   H22 An order line keeps the stock tracking it was placed with for its whole
 *       life. Once its combination's tracking changes (untracked then and
 *       tracked now, or the reverse), the order-line editor refuses a larger
 *       quantity on it, naming the combination, and writes nothing; a lower
 *       quantity and removing the line are saved under the ordinary order
 *       rules. A line placed untracked reserves and deducts nothing and keeps
 *       its placement record; a line placed as a stock claim deducts nothing
 *       when lowered, keeps nothing reserved on a combination that no longer
 *       tracks stock and stays placed as a claim; removing either moves no
 *       stock, leaves nothing reserved for it and moves no other hold of the
 *       order. The extra quantity, saved as a new line, is placed under the
 *       current tracking: reserved on the combination that tracks stock now,
 *       reserving nothing on the one that no longer does; a larger quantity of
 *       either new line is saved: the refusal follows how a line was placed,
 *       not whether its combination's tracking ever changed. The refusal is a
 *       translated sentence naming the combination. No ordinary route leaves
 *       an order in a status that holds reservations with a line placed as a
 *       stock claim on a combination that no longer tracks stock: the
 *       catalogue refuses to switch a combination's tracking off while an
 *       open order's line placed as a stock claim still relies on it,
 *       reserved or not, and an order that was cancelled, completed or in the
 *       trash when the switch was made is refused every status that holds
 *       reservations, and the way back from the trash into one, until the
 *       combination tracks stock again. The arm therefore writes that switch
 *       on the combination's own row, and says so: what it pins for that line
 *       is what the order-line editor does on an order that stands in the
 *       state all the same.
 *
 * Every arm is red on the code before this change. H22's refusals are those
 * effect-refusal-suite.php proved red first; what H22 lets through pins the
 * other half of the same rule, and is red on an editor that refuses more than
 * that rule does or places a new line under anything but its combination's
 * current tracking. H14's last legs are red on a kernel that lets a variant
 * stop tracking under an open order's line: that line is then never reserved,
 * and deducts with no reservation. That the catalogue refuses the switch on the
 * product form, the API and the Studio as the kernel does, releasing and
 * reserving nothing, and lets it through once the order is completed or
 * cancelled or the line removed, is proven in item-stock-write-suite.php,
 * combination-stock-suite.php and kernel-authority-suite.php; that an order
 * which was not open at the switch is refused every status that holds
 * reservations, before the status is saved, and the way back from the trash,
 * is proven in effect-refusal-suite.php. H14 and H22 hold the state those
 * refusals prevent, each staged where no ordinary route reaches it: H14 on a
 * fixture order that stays in the trash, H22 by a switch written on the row.
 *
 * Fixtures: every catalogue, ledger and order row comes from the inventory
 * fixture harness (tests/harness/InventoryFixtures.php), stock through the
 * production kernel, and the identities the catalogue no longer creates (a line
 * sold on a product before it had combinations, a line on a vanished
 * combination, a product whose row was deleted outright, a line placed before
 * placement records existed, a unit whose records went missing) through the
 * harness's staging. Every arm but the
 * product deletes of H9 and H15 runs inside the harness transaction and rolls
 * back: the order statuses a fixture order points at, a published product and
 * category, the queued stock effects, the resolutions and the holds live only
 * there. A product delete (whose projection sync commits) runs on fixtures
 * committed for it: H9's product is unpublished, H15's is published and
 * restricted to the Super Users group, their orders stay in the trash, and
 * H15's cart is one of the suite's own carts, removed by id; the stock those
 * arms move after the delete moves inside the harness transaction again. H21's
 * catalogue tasks (the list's archive, publish and restore) commit nothing of
 * their own, so they run inside the harness transaction too. H22 places its
 * order through the order service, into a published status of the run's own that
 * holds a reservation, and edits and removes its lines through the order model,
 * all inside the harness transaction. That status lives in this process's copy of
 * the status tables only (harness ProcessSeam): no shop row is written, and the
 * closing census proves it. The
 * integrity notices a kernel command queues are forgotten after every arm, so
 * none is written for a fixture. The harness teardown, registered before the first
 * write, removes everything on every exit path; the closing census reads its
 * residue, and counts every table of the site on a second connection as it did
 * before the first fixture (BackgroundTables), after every transaction has
 * closed. The run acts as a Super User of its own (OwnShop), never as a person
 * of the shop.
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
define('JPATH_BASE', getcwd());
\defined('JDEBUG') or \define('JDEBUG', false);

$_SERVER['HTTP_HOST'] = 'alfa.demosites.gr';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CartInternals.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderHelper;
use Alfa\Component\Alfa\Administrator\Model\InventoryauditModel;
use Alfa\Component\Alfa\Administrator\Service\Cart\AddToCartCommand;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartQuantityPolicy;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CommitmentRequest;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryContext;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryEffectOutbox;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryIntegrityException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryIntegrityNotice;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryIntegrityReader;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryLineUnresolvedException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryTrackingException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryUnitException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\OpenLineClaims;
use Alfa\Component\Alfa\Administrator\Service\Order\InventoryBridge;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\StockPolicy;
use Alfa\Component\Alfa\Administrator\Service\Order\Transition;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Helper\VariantHelper;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Alfa\Component\Alfa\Site\Service\Variant\CombinationResolver;
use Alfa\Plugin\AlfaSearch\Enterprise\Ranking\StockSignal;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Input\Input;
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

$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->setSession(session: $container->get('session.cli'));
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadDocument();

\defined('JPATH_COMPONENT') or \define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') or \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') or \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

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
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION) . "\n";
}

/**
 * A precondition this install cannot meet, on the record with its reason.
 * Never a pass: it is counted and printed in the tally.
 */
function skip(string $reason): void
{
    global $skip;

    $skip++;
    echo "  SKIP {$reason}\n";
}

echo "Order history keeps its stock identity; current sellability and historical fulfilment are separate\n", str_repeat('=', 90), "\n";

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// ── the acting Super User: the run's own (OwnShop), made before the seam holds its copies ──
$superId = OwnShop::superUser($db, 'historical-identity');

// ── census: every table's row count before the first fixture, on the second connection, which never counts this
// process's copies or the rows of the run's own users (BackgroundTables) ──
$oracle       = BackgroundTables::second();
$census       = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$censusBefore = $census();

// ── run identity and the harness (its teardown is registered before any write) ──
$token = 'HI' . strtoupper(bin2hex(random_bytes(4)));
$fx    = new InventoryFixtures(db: $db, token: $token, superUserId: $superId);

// Carts are this suite's own rows: recorded the moment they exist, removed by id.
$ownCarts = [];
$ownDone  = false;

// It runs after the harness teardown, at the end of the run and at shutdown alike (the harness registers its teardown
// first), so the delayed runs are withdrawn last.
$ownCleanup = static function () use ($db, $p, &$ownCarts, &$ownDone): void {
    if ($ownDone) {
        return;
    }

    $ownDone = true;

    // No cart was made: no cart statement runs. An empty list never stands in as a 0.
    if ($ownCarts !== []) {
        $ids = implode(',', array_map('intval', array_keys($ownCarts)));

        foreach ([
            "DELETE FROM `{$p}alfa_cart_items` WHERE id_cart IN ({$ids})",
            "DELETE FROM `{$p}alfa_cart` WHERE id IN ({$ids})",
        ] as $sql) {
            try {
                $db->setQuery($sql)->execute();
            } catch (\Throwable $e) {
                echo '  cleanup: ' . $e->getMessage() . "\n";
            }
        }
    }

};

register_shutdown_function($ownCleanup);

// ── H22's order status: published, holding a reservation, a new order may be created into it ──
// A row of this process's copy of the status tables and their per-language names, numbered from the run's range and
// ordered after the shop's own, so a fixture that looks for the shop's first status of a kind still finds the shop's.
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
    'ordering' => (int) $db->setQuery("SELECT COALESCE(MAX(ordering), 0) FROM `{$p}alfa_orders_statuses`")->loadResult() + 1,
]);

foreach ($statusNameTables as $table) {
    ProcessSeam::link($table, ['id_orderstatus' => $ownReserving, 'name' => 'Reserved ' . $token, 'name_customer' => 'Reserved ' . $token]);
}

(new \ReflectionProperty(AlfaHelper::class, 'orderStatusesCache'))->setValue(null, null);
\Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper::clearCache();

// The Super Users group, the run's own Super User's (H15 restricts a product to it).
$superGroup = $fx->superUserGroupId();

$app->loadIdentity(identity: new User(identifier: $superId));
$app->input->cookie->def(name: 'recognize_key', value: bin2hex(random_bytes(32)));

$mvc             = $app->bootComponent(component: 'com_alfa')->getMVCFactory();
$kernel          = new InventoryService();
$defaultLocation = $kernel->defaultLocationId();
// The operator records resolutions under the run's correlation, so the operations
// the suite's own kernel commands write are this run's.
$operator        = new InventoryContext(userId: $superId, correlationId: $fx->context()->correlationId, note: $token);
$outOfStockText  = Text::_('COM_ALFA_CART_OUT_OF_STOCK');

// ── settings, pinned in memory per arm and put back after it ─────────────────
$params = ComponentHelper::getParams(option: 'com_alfa');
$pinned = [];

$pin = static function (array $values) use ($params, &$pinned): void {
    foreach ($values as $key => $value) {
        if (!\array_key_exists($key, $pinned)) {
            $pinned[$key] = $params->get(path: $key);
        }

        $params->set(path: $key, value: $value);
    }
};

$unpin = static function () use ($params, &$pinned): void {
    foreach ($pinned as $key => $value) {
        $params->set(path: $key, value: $value);
    }

    $pinned = [];
};

register_shutdown_function($unpin);

// The fixtures' categories are unpublished (the harness never leaves a published
// category on the shop), and every arm asks what a product's own identity shows: the
// shop shows a product by its own state, whatever its categories' states.
$shop = static fn (array $overrides): array => array_merge([
    'backorder'         => 'deny',
    'min_qty'           => 0,
    'negative_physical' => 0,
    'over_shipment'     => 'strict',
    'stock_action'      => 0,
    CatalogAccessPolicy::CATEGORY_RULE_OPTION => CatalogAccessPolicy::CATEGORY_RULE_SHOWN,
], $overrides);

// ── oracles: raw SQL on the suite's own connection ───────────────────────────
$num = static fn ($value): ?float => $value === null ? null : (abs(round((float) $value, 4)) < 0.00005 ? 0.0 : round((float) $value, 4));

/** What one identity's stock records hold, summed over locations; null when it has none. */
$held = static function (int $itemId, int $combinationId) use ($db, $p, $num): ?float {
    $row = $db->setQuery(
        "SELECT COUNT(*) AS n, COALESCE(SUM(quantity), 0) AS q FROM `{$p}alfa_inventory_stock` WHERE item_id = {$itemId} AND combination_id = {$combinationId}",
    )->loadObject();

    return (int) $row->n === 0 ? null : $num(value: $row->q);
};

/** The deductions and restores of one order line: [quantity, type, combination, source]. */
$lineMoves = static fn (int $lineId): array => array_map(
    static fn (object $row): array => [$num(value: $row->qty_change), (string) $row->movement_type, (int) $row->combination_id, (string) $row->source_type],
    $db->setQuery(
        "SELECT qty_change, movement_type, combination_id, source_type FROM `{$p}alfa_inventory_movements`"
        . " WHERE source_line_id = {$lineId} AND movement_type IN ('deduct', 'restore') ORDER BY id",
    )->loadObjectList() ?: [],
);

/** The movements of a product naming one combination (0 = the product itself). */
$movesOn = static fn (int $itemId, int $combinationId): array => array_map(
    static fn (object $row): array => [$num(value: $row->qty_change), (string) $row->movement_type],
    $db->setQuery(
        "SELECT qty_change, movement_type FROM `{$p}alfa_inventory_movements` WHERE item_id = {$itemId} AND combination_id = {$combinationId} ORDER BY id",
    )->loadObjectList() ?: [],
);

/** The whole ledger of a product, as one fingerprint. */
$ledger = static fn (int $itemId): string => md5((string) json_encode([
    $db->setQuery("SELECT * FROM `{$p}alfa_inventory_stock` WHERE item_id = {$itemId} ORDER BY id")->loadAssocList(),
    $db->setQuery("SELECT * FROM `{$p}alfa_inventory_movements` WHERE item_id = {$itemId} ORDER BY id")->loadAssocList(),
    $db->setQuery("SELECT * FROM `{$p}alfa_inventory_reservations` WHERE item_id = {$itemId} ORDER BY id")->loadAssocList(),
]));

$figures = static function (int $itemId, ?int $combinationId) use ($db, $p, $num): array {
    $row = $combinationId !== null && $combinationId > 0
        ? $db->setQuery("SELECT stock, available_quantity FROM `{$p}alfa_item_combinations` WHERE id = {$combinationId}")->loadObject()
        : $db->setQuery("SELECT stock, available_quantity FROM `{$p}alfa_items` WHERE id = {$itemId}")->loadObject();

    return $row === null ? ['gone'] : [$num(value: $row->stock), $num(value: $row->available_quantity)];
};

$stateOf = static fn (int $combinationId): ?int => ($state = $db->setQuery(
    "SELECT state FROM `{$p}alfa_item_combinations` WHERE id = {$combinationId}",
)->loadResult()) === null ? null : (int) $state;

$lineRowMd5 = static fn (int $lineId): string => md5((string) json_encode(
    $db->setQuery("SELECT * FROM `{$p}alfa_order_items` WHERE id = {$lineId}")->loadAssoc(),
));

$threw = static function (callable $call): ?\Throwable {
    try {
        $call();

        return null;
    } catch (\Throwable $e) {
        return $e;
    }
};
$short = static fn (?\Throwable $failure): string => $failure === null ? 'none' : (new \ReflectionClass($failure))->getShortName();

/** A refusal's lines as [line, item, combination, reason]. */
$refusedLines = static fn (?\Throwable $failure): ?array => $failure instanceof InventoryLineUnresolvedException
    ? array_map(
        static fn (array $line): array => [(int) $line['line_id'], (int) $line['item_id'], (int) $line['combination_id'], (string) ($line['reason'] ?? '')],
        $failure->lines,
    )
    : null;

// ── storefront readers ───────────────────────────────────────────────────────
$listed = static function (array $ids) use ($mvc): array {
    ItemFieldsHelper::clearCache();

    $model = $mvc->createModel(name: 'Items', prefix: 'Site', config: ['ignore_request' => true]);
    $model->setState(property: 'plugin.layouts', value: false);
    $model->setState(property: 'filter.id', value: $ids);
    $model->setState(property: 'list.limit', value: 0);
    $model->setState(property: 'list.start', value: 0);

    $out = [];

    foreach ($model->getItems() ?: [] as $row) {
        $out[(int) $row->id] = $row;
    }

    return $out;
};

$reload = static function (int $itemId) use ($mvc): ?object {
    ItemFieldsHelper::clearCache();

    $model = $mvc->createModel(name: 'Items', prefix: 'Site', config: ['ignore_request' => true]);
    $model->setState(property: 'plugin.layouts', value: false);
    $item = $model->getItem(id: $itemId);

    return \is_object($item) ? $item : null;
};

/**
 * Null for the storefront's "not shown" answer (code 404, which the product page and the public API both
 * give a product they do not offer); any other failure of the reading is thrown on, naming the reading,
 * so it fails its arm instead of reading as "not shown".
 */
$notShown = static function (\Throwable $e, string $reading): null {
    if ((int) $e->getCode() === 404) {
        return null;
    }

    throw new \RuntimeException(
        $reading . ' failed: ' . $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(),
        0,
        $e,
    );
};

/** The product page's product, or null when the storefront does not show it (it answers 404). */
$page = static function (int $itemId) use ($mvc, $notShown): ?object {
    ItemFieldsHelper::clearCache();

    try {
        $model = $mvc->createModel(name: 'Item', prefix: 'Site', config: ['ignore_request' => true]);
        $model->setState(property: 'plugin.layouts', value: false);
        $item = $model->getItem(pk: $itemId);
    } catch (\Throwable $e) {
        return $notShown(e: $e, reading: "The product page of product {$itemId}");
    }

    return \is_object($item) ? $item : null;
};

/**
 * The availability split over the given products. The model keeps the two counts for the
 * rest of the process, by the statement and the values bound to it (the filter module asks
 * for them more than once on one page), and an arm reads them again after the stock moved:
 * each reading also names an id no product has (a negative one, of its own), so its
 * statement is its own and the counts are read from the records.
 */
$countsRead = 0;
$counts = static function (array $ids) use ($mvc, &$countsRead): array {
    ItemFieldsHelper::clearCache();

    $model = $mvc->createModel(name: 'Items', prefix: 'Site', config: ['ignore_request' => true]);
    $model->setState(property: 'plugin.layouts', value: false);
    $model->setState(property: 'filter.id', value: [...$ids, -(++$countsRead)]);

    return $model->getAvailableStockCounts();
};

/** The public API's product, or null when the API does not show it (it answers 404). */
$apiItem = static function (int $itemId) use ($mvc, $notShown): ?object {
    ItemFieldsHelper::clearCache();

    try {
        $item = $mvc->createModel(name: 'Catalogitem', prefix: 'Api', config: ['ignore_request' => true])->getItem(pk: $itemId);
    } catch (\Throwable $e) {
        return $notShown(e: $e, reading: "The public API's product {$itemId}");
    }

    return \is_object($item) ? $item : null;
};

/** The ids the visitor's in / out of stock filter lists among $ids, ascending. */
$filtered = static function (array $ids, string $choice) use ($mvc): array {
    ItemFieldsHelper::clearCache();

    $model = $mvc->createModel(name: 'Items', prefix: 'Site', config: ['ignore_request' => true]);
    $model->setState(property: 'plugin.layouts', value: false);
    $model->setState(property: 'filter.id', value: $ids);
    $model->setState(property: 'filter.stock', value: $choice);
    $model->setState(property: 'list.limit', value: 0);
    $model->setState(property: 'list.start', value: 0);

    $found = array_map(static fn (object $row): int => (int) $row->id, $model->getItems() ?: []);
    sort($found);

    return $found;
};

$salable       = static fn (?object $card): ?bool => $card === null ? null : (bool) ($card->cartState->salable ?? false);
$kernelCeiling = static fn (int $itemId, ?int $combinationId): ?float => (new InventoryService())->purchasableCeiling(itemId: $itemId, combinationId: $combinationId);

/** What a storefront reading says about buying: its stock status and whether the cart takes it; null when absent. */
$verdict = static fn (?object $item): ?array => $item === null ? null : [$item->stockStatus ?? null, (bool) ($item->cartState->salable ?? false)];

/** The largest quantity one cart line of a listed product may hold: the cart's one maximum, over its stock ceiling. */
$lineMaximum = static fn (object $card): ?int => (new CartQuantityPolicy())->lineMaximum(
    item: $card,
    combinationId: null,
    purchasableCeiling: VariantHelper::ceilingFor(item: $card),
    pooledDraw: 0.0,
);

/** The search ranking's stock scores of the products, or null when the enterprise search is not installed. */
$searchScores = static function (array $itemIds) use ($db): ?array {
    if (!class_exists(StockSignal::class)) {
        return null;
    }

    $scores = (new StockSignal(db: $db))->scores(itemIds: $itemIds, lang: 'en_gb');
    $out    = [];

    foreach ($itemIds as $itemId) {
        $out[$itemId] = isset($scores[$itemId]) ? round((float) $scores[$itemId], 4) : null;
    }

    return $out;
};

/** The products the order-line picker offers for a search term, by id; the failure's text when it fails. */
$picked = static function (string $term): array|string {
    try {
        return array_map(
            static fn (object $row): int => (int) $row->id,
            OrderHelper::searchProducts(searchTerm: $term, context: PriceContext::fromSession(), limit: 20),
        );
    } catch (\Throwable $e) {
        return 'error: ' . $e::class . ': ' . $e->getMessage();
    }
};

$newCart = static function () use ($db, &$ownCarts): int {
    $row = (object) [
        'id_payment' => 0, 'id_shipment' => 0, 'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0,
        'id_currency' => (int) Currency::getDefault()->getId(), 'id_customer' => 0, 'added' => '2020-01-01 00:00:00', 'updated' => '2020-01-01 00:00:00',
        'recognize_key' => bin2hex(random_bytes(32)),
    ];
    $db->insertObject('#__alfa_cart', $row, 'id');
    $ownCarts[(int) $row->id] = true;

    return (int) $row->id;
};

$storedLine = static function (int $cartId, int $itemId, ?int $combinationId, int $quantity) use ($db): int {
    $row = (object) ['id_cart' => $cartId, 'id_item' => $itemId, 'id_combination' => $combinationId, 'quantity' => $quantity];
    $db->insertObject('#__alfa_cart_items', $row, 'id');

    return (int) $row->id;
};

$add = static fn (int $cartId, AddToCartCommand $command): int|false => CartInternals::open(cartId: $cartId)->lines->add(command: $command);
$cartLineCount = static fn (int $cartId): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_cart_items` WHERE id_cart = {$cartId}")->loadResult();
$cartLineQuantity = static fn (int $lineId): ?int => ($quantity = $db->setQuery(
    "SELECT quantity FROM `{$p}alfa_cart_items` WHERE id = {$lineId}",
)->loadResult()) === null ? null : (int) $quantity;

$hydrated = static function (int $cartId): array {
    ItemFieldsHelper::clearCache();
    $out = [];

    foreach ((array) CartInternals::open(cartId: $cartId)->hydrator->current()->lines() as $cartLine) {
        $out[(int) $cartLine->id] = $cartLine;
    }

    return $out;
};

/** A selection posting one value of one field. */
$selection = static fn (int $fieldId, int $valueId): array => ['selection' => [$fieldId => $valueId], 'optionValueIds' => [], 'payloads' => []];

// ── kernel and bridge shortcuts ──────────────────────────────────────────────
$fulfil = static fn (int $orderId): array => InventoryBridge::commitOrder(orderId: $orderId, context: $fx->context());
$cancel = static fn (int $orderId): array => InventoryBridge::restoreOrder(orderId: $orderId, context: $fx->context());

/** A return of one line's units: the kernel's restore under the return source. */
$returnLine = static function (int $itemId, ?int $combinationId, int $lineId, float $quantity) use ($kernel, $fx): array {
    return $kernel->restore(
        sourceType: InventoryService::SOURCE_RETURN,
        sourceId: 2000000000 + random_int(0, 99999) * 10 + 9,
        lines: [['item_id' => $itemId, 'combination_id' => $combinationId, 'quantity' => $quantity, 'line_id' => $lineId]],
        context: $fx->context(),
    );
};

$reasonFor = static fn (string $arm): string => $arm . ' ' . InventoryFixtures::MARKER . ' ' . $token;

// ── catalogue editors ────────────────────────────────────────────────────────
$generate = static fn (int $itemId, int $fieldId, array $valueIds): int => ItemFieldsAdminHelper::generateCombinations(
    itemId: $itemId,
    valuesByField: [$fieldId => $valueIds],
);

$saveGrid = static function (int $itemId, array $posted, int $default, array $deleted) use ($db, $p): void {
    $payload = [];

    foreach ($posted as $combinationId) {
        $payload[$combinationId] = [
            'sku'   => (string) $db->setQuery("SELECT sku FROM `{$p}alfa_item_combinations` WHERE id = {$combinationId}")->loadResult(),
            'state' => '1',
        ];
    }

    ItemFieldsAdminHelper::saveCombinations(
        itemId: $itemId,
        payload: $payload,
        defaultId: (string) $default,
        deletedCombinationIds: implode(',', $deleted),
    );
};

$labelOf = static function (int $itemId, int $combinationId): string {
    foreach (ItemFieldsAdminHelper::getCombinations(itemId: $itemId) as $row) {
        if ((int) $row->id === $combinationId) {
            return (string) $row->label !== '' ? (string) $row->label : '#' . $combinationId;
        }
    }

    return '#' . $combinationId;
};

$combinationIdsOf = static fn (int $itemId): array => array_map('intval', $db->setQuery(
    "SELECT id FROM `{$p}alfa_item_combinations` WHERE item_id = {$itemId} ORDER BY id",
)->loadColumn() ?: []);

/** The combination of a product linked to one field value, or 0. */
$combinationOfValue = static fn (int $itemId, int $valueId): int => (int) $db->setQuery(
    "SELECT c.id FROM `{$p}alfa_item_combinations` c JOIN `{$p}alfa_item_combination_values` v ON v.combination_id = c.id"
    . " WHERE c.item_id = {$itemId} AND v.value_id = {$valueId} ORDER BY c.id",
    0,
    1,
)->loadResult();

/** A product delete through the item model: whether it succeeded, its error, and the products it reports deleted. */
$deleteItem = static function (int $itemId) use ($mvc): array {
    $model = $mvc->createModel(name: 'Item', prefix: 'Administrator', config: ['ignore_request' => true]);
    $pks = [$itemId];
    $ok = (bool) $model->delete(pks: $pks);

    return ['ok' => $ok, 'error' => (string) $model->getError(), 'pks' => array_values(array_map('intval', (array) $pks))];
};

/** A refused delete as [whether it succeeded, its error]. */
$refusedDelete = static fn (array $result): array => [$result['ok'], $result['error']];

/** A product's catalogue state, or null once its row is gone. */
$itemState = static fn (int $itemId): ?int => ($state = $db->setQuery(
    "SELECT state FROM `{$p}alfa_items` WHERE id = {$itemId}",
)->loadResult()) === null ? null : (int) $state;

/** The archive and un-archive operations recorded for a product, in order. */
$archiveCommands = static fn (int $itemId): array => array_map('strval', $db->setQuery(
    "SELECT command FROM `{$p}alfa_inventory_operations` WHERE source_type = 'catalog_edit' AND source_id = {$itemId}"
    . " AND command IN ('archive', 'unarchive') ORDER BY id",
)->loadColumn() ?: []);

$warnings = static fn (): array => array_values(array_map(
    static fn (array $message): string => (string) $message['message'],
    array_filter($app->getMessageQueue(clear: true), static fn (array $message): bool => ($message['type'] ?? '') === 'warning'),
));

// ── the audit and its page ───────────────────────────────────────────────────
$audit = static fn (array $itemIds): array => (new InventoryIntegrityReader(db: $db))->audit(itemIds: $itemIds);

/** The keys of one category (a finding or a classification) naming one product, sorted. */
$keysOf = static function (array $report, string $category, int $itemId): array {
    $keys = [];

    foreach (array_merge($report['findings'][$category] ?? [], $report['classifications'][$category] ?? []) as $finding) {
        if ((int) $finding['item_id'] === $itemId) {
            $keys[] = (string) $finding['key'];
        }
    }

    sort($keys);

    return $keys;
};

/**
 * Run one Inventory audit page task as the Super User and report what it decided.
 *
 * @param string $task writeOff | resolveLine | reconcile.
 * @param array  $body The posted fields.
 *
 * @return array{outcome: string, message: string, type: string}
 */
$runTask = static function (string $task, array $body) use ($app, $mvc, $superId): array {
    Access::clearStatics();
    $app->loadIdentity(identity: new User(identifier: $superId));
    $app->getMessageQueue(clear: true);
    $app->getSession()->set(name: 'session.counter', value: 2);

    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = $body;
    $formToken = Session::getFormToken();
    $_POST[$formToken] = 1;
    $app->getInput()->post->set(name: $formToken, value: 1);

    $controller = $mvc->createController(name: 'Inventoryaudit', prefix: 'Administrator', config: [], app: $app, input: new Input(source: $_POST));
    $outcome = 'allowed';

    try {
        if (!$controller instanceof BaseController) {
            throw new \RuntimeException('no Inventoryaudit controller');
        }

        $controller->execute(task: $task);
    } catch (NotAllowed $e) {
        $outcome = 'refused ' . $e->getCode();
    } catch (\Throwable $e) {
        $outcome = 'error: ' . $e::class . ': ' . $e->getMessage();
    } finally {
        $app->getInput()->post->set(name: $formToken, value: null);
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
    }

    $read = static fn (string $name): string => $controller instanceof BaseController
        ? (string) (new \ReflectionProperty(BaseController::class, $name))->getValue($controller)
        : '';

    return ['outcome' => $outcome, 'message' => $read(name: 'message'), 'type' => $read(name: 'messageType')];
};

/**
 * The sentence naming the open order lines that still rely on one stock identity, as the
 * variant grid's refusal shows it, built from the language strings: the identity's label,
 * how many lines, and each order, line and quantity still to deduct. The grid shows it as
 * markup, so the label and each line are escaped and every line is a link to its order,
 * opened in a new tab.
 *
 * @param int   $itemId        The product.
 * @param int   $combinationId The combination, 0 for the product itself.
 * @param array $lines         [order id, line id, quantity still to deduct as shown] per line.
 *
 * @return string
 */
$openLinesSentence = static fn (int $itemId, int $combinationId, array $lines): string => Text::sprintf(
    'COM_ALFA_INVENTORY_UNIT_OPEN_LINES',
    htmlspecialchars(InventoryUnitException::labelFor(itemId: $itemId, combinationId: $combinationId), ENT_QUOTES, 'UTF-8'),
    \count($lines),
    implode(', ', array_map(
        static fn (array $line): string => '<a href="index.php?option=com_alfa&amp;task=order.edit&amp;id=' . (int) $line[0] . '" target="_blank" rel="noopener">'
            . htmlspecialchars(Text::sprintf('COM_ALFA_INVENTORY_AUDIT_OPEN_LINE_ITEM', $line[0], $line[1], $line[2]), ENT_QUOTES, 'UTF-8')
            . '</a>',
        $lines,
    )),
);

/**
 * A stock identity's label as the Inventory audit page's messages carry it: the names
 * in it are text administrators typed, and a message is shown as HTML, so it is escaped.
 *
 * @param int $itemId        The product.
 * @param int $combinationId The combination, 0 for the product itself.
 *
 * @return string
 */
$pageLabel = static fn (int $itemId, int $combinationId): string => htmlspecialchars(
    string: InventoryUnitException::labelFor(itemId: $itemId, combinationId: $combinationId),
    flags: ENT_QUOTES,
    encoding: 'UTF-8',
);

// ── placement records, holds, resolutions, write-offs and notices ────────────

/** An order line's placement record as [item, combination, tracked]; null when it has none. */
$placement = static function (int $lineId) use ($db, $p): ?array {
    $row = $db->setQuery(
        "SELECT item_id, combination_id, tracked FROM `{$p}alfa_inventory_line_provenance` WHERE order_item_id = {$lineId}",
    )->loadObject();

    return $row === null ? null : [(int) $row->item_id, (int) $row->combination_id, (int) $row->tracked];
};

/** The integrity holds of a product: [combination, stock figure, available figure, operation, line, released by operation, released by user]. */
$holdsOf = static fn (int $itemId): array => array_map(
    static fn (object $row): array => [
        (int) $row->combination_id,
        $num(value: $row->stock_figure),
        $num(value: $row->available_figure),
        (string) $row->operation_id,
        $row->source_line_id === null ? null : (int) $row->source_line_id,
        $row->released_operation_id === null ? null : (string) $row->released_operation_id,
        $row->released_by === null ? null : (int) $row->released_by,
    ],
    $db->setQuery("SELECT * FROM `{$p}alfa_inventory_integrity_holds` WHERE item_id = {$itemId} ORDER BY id")->loadObjectList() ?: [],
);

/** The recorded resolutions of an order line, oldest first: [id, revision, the one it corrects, the combination it binds]. */
$resolutionsOf = static fn (int $lineId): array => array_map(
    static fn (object $row): array => [
        (int) $row->id,
        (int) $row->revision,
        $row->supersedes_id === null ? null : (int) $row->supersedes_id,
        (int) $row->resolved_combination_id,
    ],
    $db->setQuery(
        "SELECT id, revision, supersedes_id, resolved_combination_id FROM `{$p}alfa_inventory_line_resolutions` WHERE order_item_id = {$lineId} ORDER BY id",
    )->loadObjectList() ?: [],
);

/** The ids of an order line's resolutions that no other one corrects: its effective resolution. */
$effectiveOf = static fn (int $lineId): array => array_map('intval', $db->setQuery(
    "SELECT r.id FROM `{$p}alfa_inventory_line_resolutions` r WHERE r.order_item_id = {$lineId}"
    . " AND NOT EXISTS (SELECT 1 FROM `{$p}alfa_inventory_line_resolutions` s WHERE s.supersedes_id = r.id) ORDER BY r.id",
)->loadColumn() ?: []);

$resolutionRowMd5 = static fn (int $resolutionId): string => md5((string) json_encode(
    $db->setQuery("SELECT * FROM `{$p}alfa_inventory_line_resolutions` WHERE id = {$resolutionId}")->loadAssoc(),
));

/**
 * The write-off movements of one stock identity, with the operation that wrote each:
 * [quantity, movement type, source type, source row, note, actor, time recorded, operation command,
 * operation actor, operation id].
 */
$writeOffs = static fn (int $itemId, int $combinationId): array => array_map(
    static fn (object $row): array => [
        $num(value: $row->qty_change),
        (string) $row->movement_type,
        (string) $row->source_type,
        (int) $row->source_id,
        (string) $row->note,
        (int) $row->created_by,
        (bool) preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $row->created) && !str_starts_with((string) $row->created, '0000'),
        (string) $row->command,
        (int) $row->operation_by,
        (string) $row->operation_id,
    ],
    $db->setQuery(
        "SELECT m.qty_change, m.movement_type, m.source_type, m.source_id, m.note, m.created_by, m.created, m.operation_id,"
        . " o.command, o.created_by AS operation_by FROM `{$p}alfa_inventory_movements` m"
        . " LEFT JOIN `{$p}alfa_inventory_operations` o ON o.operation_id = m.operation_id"
        . " WHERE m.item_id = {$itemId} AND m.combination_id = {$combinationId} AND m.source_type = 'stock_writeoff' ORDER BY m.id",
    )->loadObjectList() ?: [],
);

/** The integrity notices kernel commands queued in this process: item => kinds. */
$pendingNotices = static fn (): array => (array) (new \ReflectionProperty(InventoryIntegrityNotice::class, 'pending'))->getValue();

/** Forget the queued integrity notices, so none is ever written for a fixture. */
$forgetNotices = static function (): void {
    (new \ReflectionProperty(InventoryIntegrityNotice::class, 'pending'))->setValue(null, []);
};

register_shutdown_function($forgetNotices);

// ── open-line claims, the catalogue lifecycle and order-line history ─────────

/**
 * The open order lines relying on each identity of a product, as the shared open-line
 * reader states them.
 *
 * @param int $itemId The product.
 *
 * @return array<int, list<array{0: int, 1: int, 2: float}>> Combination (0 for the product itself) =>
 *         [order, line, quantity still to deliver] per relying line.
 */
$openLinesOf = static function (int $itemId) use ($db): array {
    $out = [];

    foreach ((new OpenLineClaims(db: $db))->forItems(itemIds: [$itemId])[$itemId] ?? [] as $combinationId => $lines) {
        $out[(int) $combinationId] = array_map(
            static fn (array $line): array => [(int) $line['order_id'], (int) $line['line_id'], round((float) $line['outstanding'], 4)],
            $lines,
        );
    }

    return $out;
};

/**
 * The kernel's retirement blockers of units of a product: what keeps each from being
 * removed, archived or written off.
 *
 * @param int   $itemId         The product.
 * @param int[] $combinationIds The units (0 for the product itself).
 *
 * @return list<array> [unit, records not at zero, on hand, reserved, open reservations, pending stock effects,
 *         [order, line, quantity still to deliver] per relying open line] per blocked unit.
 */
$blockersOf = static fn (int $itemId, array $combinationIds): array => array_map(
    static fn (array $blocker): array => [
        (int) $blocker['combination_id'],
        (int) $blocker['rows_not_zero'],
        $num(value: $blocker['on_hand']),
        $num(value: $blocker['reserved']),
        (int) $blocker['active_reservations'],
        (int) $blocker['pending_effects'],
        array_map(
            static fn (array $line): array => [(int) $line['order_id'], (int) $line['line_id'], round((float) $line['outstanding'], 4)],
            $blocker['open_lines'],
        ),
    ],
    $kernel->retirementBlockers(itemId: $itemId, combinationIds: $combinationIds),
);

/**
 * The Items list's state task through the item model: publish, unpublish, archive or trash.
 *
 * @param int[] $ids   The selected products.
 * @param int   $value The state asked for.
 *
 * @return array{ok: bool, error: string, pks: int[]} Whether it succeeded, its error and the products it reports changed.
 */
$publishItems = static function (array $ids, int $value) use ($mvc): array {
    $model = $mvc->createModel(name: 'Item', prefix: 'Administrator', config: ['ignore_request' => true]);
    $pks = $ids;
    $ok = (bool) $model->publish(pks: $pks, value: $value);

    return ['ok' => $ok, 'error' => (string) $model->getError(), 'pks' => array_values(array_map('intval', (array) $pks))];
};

/**
 * Run the Items list's Restore to active catalogue task as one user, as its toolbar button
 * posts it (the selection and the form token), and report what it decided and queued.
 *
 * @param int[] $ids    The selected products.
 * @param int   $userId The acting user.
 *
 * @return array{outcome: string, messages: list<array{0: string, 1: string}>} The messages as [type, text].
 */
$restoreTask = static function (array $ids, int $userId) use ($app, $mvc, $superId): array {
    Access::clearStatics();
    $app->loadIdentity(identity: new User(identifier: $userId));
    $app->getMessageQueue(clear: true);
    $app->getSession()->set(name: 'session.counter', value: 2);

    // The token belongs to the acting user, so it is read after the identity switch.
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $formToken = Session::getFormToken();
    $app->getInput()->post->set(name: $formToken, value: 1);

    $controller = $mvc->createController(
        name: 'Items',
        prefix: 'Administrator',
        config: [],
        app: $app,
        input: new Input(source: ['cid' => $ids, $formToken => 1]),
    );
    $outcome = 'done';

    try {
        if (!$controller instanceof BaseController) {
            throw new \RuntimeException('no Items controller');
        }

        $controller->execute(task: 'restoreArchived');
    } catch (NotAllowed $e) {
        $outcome = 'refused ' . $e->getCode();
    } catch (\Throwable $e) {
        $outcome = 'error: ' . $e::class . ': ' . $e->getMessage();
    } finally {
        $app->getInput()->post->set(name: $formToken, value: null);
        $_SERVER['REQUEST_METHOD'] = 'GET';
    }

    $messages = array_map(
        static fn (array $message): array => [(string) ($message['type'] ?? ''), (string) ($message['message'] ?? '')],
        $app->getMessageQueue(clear: true),
    );

    Access::clearStatics();
    $app->loadIdentity(identity: new User(identifier: $superId));

    return ['outcome' => $outcome, 'messages' => $messages];
};

/**
 * Order lines' history, read whole: the lines themselves, their stock movements, their
 * recorded resolutions and their placement records, each as one fingerprint, with the
 * number of rows each holds.
 *
 * @param int[] $lineIds The order lines.
 *
 * @return array{counts: int[], lines: string, movements: string, resolutions: string, placements: string}
 */
$historyOf = static function (array $lineIds) use ($db, $p): array {
    if ($lineIds === []) {
        throw new \LogicException('historyOf: no order line was given; an empty list never stands in as a 0.');
    }

    $in   = implode(',', array_map('intval', $lineIds));
    $read = [
        'lines'       => $db->setQuery("SELECT * FROM `{$p}alfa_order_items` WHERE id IN ({$in}) ORDER BY id")->loadAssocList() ?: [],
        'movements'   => $db->setQuery("SELECT * FROM `{$p}alfa_inventory_movements` WHERE source_line_id IN ({$in}) ORDER BY id")->loadAssocList() ?: [],
        'resolutions' => $db->setQuery("SELECT * FROM `{$p}alfa_inventory_line_resolutions` WHERE order_item_id IN ({$in}) ORDER BY id")->loadAssocList() ?: [],
        'placements'  => $db->setQuery("SELECT * FROM `{$p}alfa_inventory_line_provenance` WHERE order_item_id IN ({$in}) ORDER BY id")->loadAssocList() ?: [],
    ];

    return ['counts' => array_map('count', array_values($read))]
        + array_map(static fn (array $rows): string => md5((string) json_encode($rows)), $read);
};

// ── fixture shapes ───────────────────────────────────────────────────────────

/** Columns of a published product inside the harness transaction, following the shop's stock action. */
$published = static fn (int $category): array => ['state' => 1, 'stock_action' => -1, 'min_qty' => 0, 'backorder' => 'deny', 'id_category_default' => $category];

// ── arm runner ───────────────────────────────────────────────────────────────
$arm = static function (string $id, string $title, callable $body) use ($fx, $app, $superId, $unpin, $forgetNotices): void {
    global $fail;

    echo "\n[{$id}] {$title}\n";

    try {
        $body();
    } catch (\Throwable $e) {
        $fail++;
        echo "  FAIL [{$id}] threw " . \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    } finally {
        if ($fx->inTransaction()) {
            try {
                $fx->rollback();
            } catch (\Throwable $e) {
                echo "  NOTE [{$id}] the fixture transaction could not be rolled back: {$e->getMessage()}\n";
            }
        }

        $unpin();
        $forgetNotices();
        ItemFieldsHelper::clearCache();
        $app->loadIdentity(identity: new User(identifier: $superId));
        $app->getMessageQueue(clear: true);
    }
};

$defaultEnabled = (int) $db->setQuery(
    "SELECT COUNT(*) FROM `{$p}alfa_inventory_locations` WHERE id = {$defaultLocation} AND state = 1",
)->loadResult() === 1;

if (!$defaultEnabled) {
    skip('the default stock location is disabled on this install; no arm can receive stock there, so none is run');
}

// ═════════════════════════════════════════════════════════════════════════════
$arm('H1', 'a line sold on the product itself before it had combinations is fulfilled, returned and cancelled there, and nothing current moves', static function () use (
    $fx, $pin, $shop, $published, $listed, $reload, $page, $counts, $salable, $figures, $held, $movesOn, $kernelCeiling,
    $fulfil, $cancel, $returnLine, $audit, $keysOf, $newCart, $add, $defaultEnabled, $db, $p,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    $category = $fx->category(state: 0);
    $field    = $fx->choiceField(values: ['H1 variant'], categoryId: $category);

    // Sold on the product itself: a line still to fulfil (2), one fulfilled (2) and one fulfilled (1).
    $shape = $fx->legacyParentShape(receive: 5.0, lines: [2, 2, 1], deducted: [0.0, 2.0, 1.0], itemColumns: $published(category: $category));
    ['item_id' => $item, 'combination_id' => $variant, 'order_id' => $orderId] = $shape;
    // A price row for every shopper: a product with no price cannot be sold.
    $fx->price(itemId: $item, combinationId: null, value: 10.0);
    [$open, , $returned] = $shape['line_ids'];
    $fx->linkValues(combinationId: $variant, valueIds: [(int) $field['values']['H1 variant']]);
    $fx->receive(itemId: $item, combinationId: $variant, quantity: 3.0);

    // What the storefront and the figures say about the product, and what its combination holds.
    $current = static function () use ($item, $variant, $listed, $reload, $page, $counts, $salable, $figures, $held, $movesOn, $kernelCeiling): array {
        $card = $listed(ids: [$item])[$item] ?? null;

        return [
            'card'        => [$salable(card: $card), $card->stockStatus ?? null],
            'reload'      => $salable(card: $reload(itemId: $item)),
            'page'        => $salable(card: $page(itemId: $item)),
            'split'       => $counts(ids: [$item]),
            'figures'     => [$figures(itemId: $item, combinationId: null), $figures(itemId: $item, combinationId: $variant)],
            'combination' => [$held(itemId: $item, combinationId: $variant), $movesOn(itemId: $item, combinationId: $variant)],
            'ceilings'    => [$kernelCeiling(itemId: $item, combinationId: $variant), $kernelCeiling(itemId: $item, combinationId: null)],
        ];
    };

    $before = $current();
    check('H1 staged: sellable through its combination (3 on it), the product itself holding 2 no figure counts', [
        $before['card'], $before['figures'], $before['ceilings'], $held(itemId: $item, combinationId: 0),
    ], [[true, InventoryAvailabilityService::STATUS_IN_STOCK], [[3.0, 3.0], [3.0, 3.0]], [3.0, 0.0], 2.0]);

    $report   = $audit(itemIds: [$item]);
    $expected = array_map(static fn (int $line): string => "historical_parent_line|{$item}|0|L{$line}|line", $shape['line_ids']);
    sort($expected);
    check('H1 the audit classifies the three lines and reports none of them as unresolved', [
        $keysOf(report: $report, category: InventoryIntegrityReader::CLASSIFICATION_HISTORICAL_PARENT_LINE, itemId: $item),
        $keysOf(report: $report, category: InventoryIntegrityReader::CATEGORY_UNRESOLVED_LINE, itemId: $item),
    ], [$expected, []]);

    $fulfilled = $fulfil(orderId: $orderId);
    $ownMoves = $movesOn(itemId: $item, combinationId: 0);
    check('H1 fulfilment deducts the open line\'s 2 from the product\'s own stock; nothing current changed', [
        (float) ($fulfilled['deducted_quantity'] ?? -1), end($ownMoves), $held(itemId: $item, combinationId: 0), $current() === $before,
    ], [2.0, [-2.0, 'deduct'], 0.0, true]);

    $back = $returnLine(itemId: $item, combinationId: null, lineId: $returned, quantity: 1.0);
    check('H1 a return of the last line brings 1 back to the product\'s own stock; nothing current changed', [
        (float) ($back['restored_quantity'] ?? -1), $held(itemId: $item, combinationId: 0), $current() === $before,
    ], [1.0, 1.0, true]);

    $cancelled = $cancel(orderId: $orderId);
    check('H1 the cancellation brings back everything still out (2 + 2) to the product\'s own stock; nothing current changed', [
        (float) ($cancelled['restored_quantity'] ?? -1), $held(itemId: $item, combinationId: 0), $current() === $before,
    ], [4.0, 5.0, true]);

    $cart  = $newCart();
    $added = $add(cartId: $cart, command: new AddToCartCommand(itemId: $item, quantity: 1, selection: CartInternals::defaultConfiguration(itemId: $item)));
    check('H1 the product still sells through its combination only', [
        \is_int($added) && $added > 0,
        \is_int($added) ? (int) $db->setQuery("SELECT id_combination FROM `{$p}alfa_cart_items` WHERE id = {$added}")->loadResult() : 0,
    ], [true, $variant]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H2', 'the product\'s own stock is never reopened for sale', static function () use (
    $fx, $pin, $shop, $published, $listed, $page, $counts, $salable, $newCart, $add, $storedLine, $cartLineCount, $hydrated, $outOfStockText,
    $kernel, $kernelCeiling, $threw, $short, $refusedLines, $held, $ledger, $defaultEnabled,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    $category = $fx->category(state: 0);
    $field    = $fx->choiceField(values: ['H2 variant'], categoryId: $category);
    $shape    = $fx->legacyParentShape(receive: 5.0, lines: [1], deducted: [0.0], itemColumns: $published(category: $category));
    ['item_id' => $item, 'combination_id' => $variant] = $shape;
    // A price row for every shopper: a product with no price cannot be sold.
    $fx->price(itemId: $item, combinationId: null, value: 10.0);
    $fx->linkValues(combinationId: $variant, valueIds: [(int) $field['values']['H2 variant']]);
    $before = $ledger(itemId: $item);

    $cart = $newCart();
    check('H2 the bare product is not added although 5 sit on its own records', [
        $add(cartId: $cart, command: AddToCartCommand::of(itemId: $item, quantity: 1)), $cartLineCount(cartId: $cart),
    ], [false, 0]);

    $line = $storedLine(cartId: $cart, itemId: $item, combinationId: null, quantity: 1);
    $cartLine = $hydrated(cartId: $cart)[$line] ?? null;
    check('H2 a stored line for it is out of stock', [(bool) ($cartLine->unavailable ?? false), $cartLine->unavailable_reason ?? null], [true, $outOfStockText]);

    $order   = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1]]);
    $refusal = $threw(call: fn () => $kernel->reserve(
        lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1, 'line_id' => $order['line_ids'][0]]],
        sourceType: 'order',
        sourceId: $order['order_id'],
        context: $fx->context(),
    ));
    check('H2 a reservation on it is refused as not sellable', [$short(failure: $refusal), $refusedLines(failure: $refusal)],
        ['InventoryLineUnresolvedException', [[$order['line_ids'][0], $item, 0, InventoryLineUnresolvedException::REASON_NOT_CURRENT]]]);
    check('H2 its ceiling is 0 although it holds 5', [$kernelCeiling(itemId: $item, combinationId: null), $held(itemId: $item, combinationId: 0)], [0.0, 5.0]);
    check('H2 no combination was chosen for it and no stock moved to one', [$held(itemId: $item, combinationId: $variant), $ledger(itemId: $item) === $before], [null, true]);
    check('H2 the card sells nothing: its only combination holds nothing and the product itself is no unit',
        $salable(card: $listed(ids: [$item])[$item] ?? null), false);
    check('H2 …nor the product page, and the availability split counts it out', [
        $salable(card: $page(itemId: $item)), $counts(ids: [$item]),
    ], [false, ['in' => 0, 'out' => 1]]);

    $pin(values: ['stock_action' => 2]);
    check('H2 hide-out-of-stock neither lists nor counts it', [array_keys($listed(ids: [$item])), $counts(ids: [$item])], [[], ['in' => 0, 'out' => 0]]);
    $pin(values: ['stock_action' => 0]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H3', 'a line on a combination that no longer exists refuses fulfilment whole; a cancellation with nothing to bring back moves nothing', static function () use (
    $fx, $pin, $shop, $fulfil, $cancel, $threw, $short, $refusedLines, $ledger, $held, $defaultEnabled,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    $item = $fx->item(columns: []);
    $gone = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $kept = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $fx->receive(itemId: $item, combinationId: $kept, quantity: 5.0);

    $vanished = $fx->vanishedCombinationLine(
        itemId: $item,
        combinationId: $gone,
        quantity: 2,
        deducted: 0.0,
        otherLines: [['item_id' => $item, 'combination_id' => $kept, 'quantity' => 1]],
    );
    $before = $ledger(itemId: $item);

    $refusal = $threw(call: fn () => $fulfil(orderId: $vanished['order_id']));
    check('H3 fulfilment is refused whole, naming the line and the combination it was sold as', [
        $short(failure: $refusal),
        $refusedLines(failure: $refusal),
        $refusal !== null && str_contains($refusal->getMessage(), 'Order line #' . $vanished['line_id'] . ' refers to combination #' . $gone),
    ], ['InventoryLineUnresolvedException', [[$vanished['line_id'], $item, $gone, InventoryLineUnresolvedException::REASON_IDENTITY_GONE]], true]);
    check('H3 …and the order\'s other line did not move', [$ledger(itemId: $item) === $before, $held(itemId: $item, combinationId: $kept)], [true, 5.0]);

    $cancelled = $cancel(orderId: $vanished['order_id']);
    check('H3 a cancellation with nothing out moves nothing and refuses nothing', [
        (float) ($cancelled['restored_quantity'] ?? -1), (float) ($cancelled['released_quantity'] ?? -1), $ledger(itemId: $item) === $before,
    ], [0.0, 0.0, true]);

    // A line that did ship 1 before its combination went.
    $shipped = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $out     = $fx->vanishedCombinationLine(itemId: $item, combinationId: $shipped, quantity: 1, deducted: 1.0);
    $before  = $ledger(itemId: $item);

    $refusal = $threw(call: fn () => $cancel(orderId: $out['order_id']));
    check('H3 a cancellation that has to bring its unit back is refused, naming the line; nothing moved', [
        $short(failure: $refusal), $refusedLines(failure: $refusal), $ledger(itemId: $item) === $before,
    ], ['InventoryLineUnresolvedException', [[$out['line_id'], $item, $shipped, InventoryLineUnresolvedException::REASON_IDENTITY_GONE]], true]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H4', 'an operator binds the line on the audit page: one complete record; the line then moves on the bound combination only', static function () use (
    $fx, $pin, $shop, $generate, $combinationIdsOf, $fulfil, $cancel, $returnLine, $runTask, $threw, $short, $ledger, $held,
    $lineMoves, $lineRowMd5, $reasonFor, $superId, $db, $p, $defaultEnabled,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    $category = $fx->category(state: 0);
    $field    = $fx->choiceField(values: ['H4 a'], categoryId: $category);
    $value    = (int) $field['values']['H4 a'];
    $item     = $fx->item(columns: ['id_category_default' => $category]);

    $generate(itemId: $item, fieldId: (int) $field['field_id'], valueIds: [$value]);
    [$original] = $combinationIdsOf(itemId: $item);
    $vanished = $fx->vanishedCombinationLine(itemId: $item, combinationId: $original, quantity: 2, deducted: 0.0);
    [$orderId, $lineId] = [$vanished['order_id'], $vanished['line_id']];

    // The same signature generated again: a new row, which nothing maps the line to.
    check('H4 generating the same combination again creates a new row', $generate(itemId: $item, fieldId: (int) $field['field_id'], valueIds: [$value]), 1);
    [$regenerated] = $combinationIdsOf(itemId: $item);
    $fx->receive(itemId: $item, combinationId: $regenerated, quantity: 5.0);
    $before = $ledger(itemId: $item);

    check('H4 the new row is another identity, and the line is still refused on it', [
        $regenerated !== $original, $short(failure: $threw(call: fn () => $fulfil(orderId: $orderId))), $ledger(itemId: $item) === $before,
    ], [true, 'InventoryLineUnresolvedException', true]);

    $fingerprint = $lineRowMd5(lineId: $lineId);
    $reason      = $reasonFor(arm: 'H4 sold as the variant generated again');
    $done        = $runTask(task: 'resolveLine', body: ['line_id' => $lineId, 'action' => InventoryService::RESOLVE_BIND_UNIT, 'combination_id' => $regenerated, 'reason' => $reason]);
    $record      = $db->setQuery("SELECT * FROM `{$p}alfa_inventory_line_resolutions` WHERE order_item_id = {$lineId}")->loadObject();

    check('H4 the audit page records the resolution', [$done['outcome'], $done['type']], ['allowed', 'message']);
    check('H4 one complete record: order and line, original identity, action, chosen identity, reason, operator, time, operation', $record === null ? null : [
        (int) $record->order_id,
        (int) $record->original_item_id,
        (int) $record->original_combination_id,
        (string) $record->action,
        (int) $record->resolved_item_id,
        (int) $record->resolved_combination_id,
        (string) $record->reason,
        (int) $record->created_by,
        \strlen((string) $record->created) === 19,
        (string) $db->setQuery("SELECT command FROM `{$p}alfa_inventory_operations` WHERE operation_id = " . $db->quote((string) $record->operation_id))->loadResult(),
    ], [$orderId, $item, $original, InventoryService::RESOLVE_BIND_UNIT, $item, $regenerated, $reason, $superId, true, 'resolve_line']);
    check('H4 the order line itself is not rewritten and no stock moved', [$lineRowMd5(lineId: $lineId) === $fingerprint, $ledger(itemId: $item) === $before], [true, true]);

    $fulfil(orderId: $orderId);
    $returnLine(itemId: $item, combinationId: $original, lineId: $lineId, quantity: 1.0);
    $cancel(orderId: $orderId);

    check('H4 fulfilment, a return and the cancellation all act on the bound combination', [
        $lineMoves(lineId: $lineId),
        $held(itemId: $item, combinationId: $regenerated),
        $held(itemId: $item, combinationId: $original),
    ], [[[-2.0, 'deduct', $regenerated, 'order'], [1.0, 'restore', $regenerated, 'return'], [1.0, 'restore', $regenerated, 'order']], 5.0, null]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H5', 'a vanished-combination line recorded as the product itself moves only the product\'s own stock', static function () use (
    $fx, $pin, $shop, $kernel, $operator, $fulfil, $cancel, $lineMoves, $held, $figures, $reasonFor, $defaultEnabled,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    // The product held 5 of its own before it had combinations.
    $item = $fx->item(columns: []);
    $fx->receive(itemId: $item, combinationId: null, quantity: 5.0);
    $gone = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $kept = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $fx->reconcile(itemId: $item);
    $fx->receive(itemId: $item, combinationId: $kept, quantity: 3.0);

    $vanished = $fx->vanishedCombinationLine(itemId: $item, combinationId: $gone, quantity: 2, deducted: 0.0);
    $kernel->resolveLine(
        orderItemId: $vanished['line_id'],
        action: InventoryService::RESOLVE_HISTORICAL_PARENT,
        resolvedCombinationId: 0,
        reason: $reasonFor(arm: 'H5 it was the product\'s own stock'),
        supersedes: null,
        context: $operator,
    );
    $figuresBefore = [$figures(itemId: $item, combinationId: null), $figures(itemId: $item, combinationId: $kept)];

    $fulfil(orderId: $vanished['order_id']);
    check('H5 fulfilment deducts from the product\'s own stock only', [
        $lineMoves(lineId: $vanished['line_id']), $held(itemId: $item, combinationId: 0), $held(itemId: $item, combinationId: $kept),
    ], [[[-2.0, 'deduct', 0, 'order']], 3.0, 3.0]);

    $cancel(orderId: $vanished['order_id']);
    check('H5 the cancellation brings it back there; no combination and no figure moved', [
        $lineMoves(lineId: $vanished['line_id']), $held(itemId: $item, combinationId: 0), $held(itemId: $item, combinationId: $kept),
        [$figures(itemId: $item, combinationId: null), $figures(itemId: $item, combinationId: $kept)],
    ], [[[-2.0, 'deduct', 0, 'order'], [2.0, 'restore', 0, 'order']], 5.0, 3.0, $figuresBefore]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H6', 'the unresolved line\'s stock effect stays refused across retries until the resolution is recorded, then applies', static function () use (
    $fx, $pin, $shop, $kernel, $operator, $lineMoves, $held, $reasonFor, $db, $p, $defaultEnabled,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    $item  = $fx->item(columns: []);
    $gone  = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $bound = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $fx->receive(itemId: $item, combinationId: $bound, quantity: 5.0);
    $vanished = $fx->vanishedCombinationLine(itemId: $item, combinationId: $gone, quantity: 2, deducted: 0.0);
    [$orderId, $lineId] = [$vanished['order_id'], $vanished['line_id']];

    try {
        $status = $fx->orderStatusKind(orderId: $orderId, kind: 'completed');
    } catch (\RuntimeException $e) {
        skip('H6: ' . $e->getMessage());

        return;
    }

    if (StockPolicy::claimFor(statusId: $status) !== StockPolicy::CLAIM_PHYSICAL) {
        skip('H6: the first completed order status of this shop does not deduct stock');

        return;
    }

    $obligation = static fn () => $db->setQuery(
        "SELECT status, attempts FROM `{$p}alfa_inventory_effect_outbox` WHERE source_type = 'order_claim' AND source_id = {$orderId}",
    )->loadRow();

    InventoryEffectOutbox::enqueue(sourceType: 'order_claim', sourceId: $orderId, orderId: $orderId, payload: (string) $status, restate: true);
    $first = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $orderId, onlySourceType: 'order_claim');
    $settled = $obligation();

    check('H6 the order\'s stock claim is refused, not applied, and nothing moved', [
        (int) $first['refused'], (int) $first['applied'], (string) ($settled[0] ?? ''), $lineMoves(lineId: $lineId),
    ], [1, 0, 'refused', []]);

    $retry = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $orderId, onlySourceType: 'order_claim');
    check('H6 a retry does not take it: still refused, the same attempts, nothing moved', [
        (int) $retry['claimed'], $obligation(), $lineMoves(lineId: $lineId),
    ], [0, $settled, []]);

    $resolution = $kernel->resolveLine(
        orderItemId: $lineId,
        action: InventoryService::RESOLVE_BIND_UNIT,
        resolvedCombinationId: $bound,
        reason: $reasonFor(arm: 'H6 bound to the combination that replaced it'),
        supersedes: null,
        context: $operator,
    );
    check('H6 the resolution queues the refused claim again', [$resolution['rearmed'] ?? null, (string) ($obligation()[0] ?? '')], [
        [['source_type' => 'order_claim', 'source_id' => $orderId]], 'pending',
    ]);

    $applied = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $orderId, onlySourceType: 'order_claim');
    check('H6 the next drain applies it on the bound combination', [
        (int) $applied['applied'], (string) ($obligation()[0] ?? ''), $lineMoves(lineId: $lineId), $held(itemId: $item, combinationId: $bound),
    ], [1, 'applied', [[-2.0, 'deduct', $bound, 'order']], 3.0]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H7', 'deleting a combination that order history names archives it: gone from every current surface, still the line\'s identity', static function () use (
    $fx, $pin, $shop, $published, $generate, $combinationIdsOf, $combinationOfValue, $saveGrid, $labelOf, $warnings, $stateOf,
    $listed, $page, $apiItem, $newCart, $add, $cartLineCount, $selection, $fulfil, $returnLine, $held, $lineMoves, $defaultEnabled,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    $category = $fx->category(state: 0);
    $field    = $fx->choiceField(values: ['H7 sold', 'H7 kept'], categoryId: $category);
    $fieldId  = (int) $field['field_id'];
    [$soldValue, $keptValue] = [(int) $field['values']['H7 sold'], (int) $field['values']['H7 kept']];
    $item     = $fx->item(columns: $published(category: $category));
    // A price row for every shopper: a product with no price cannot be sold.
    $fx->price(itemId: $item, combinationId: null, value: 10.0);

    $generate(itemId: $item, fieldId: $fieldId, valueIds: [$soldValue, $keptValue]);
    [$sold, $kept] = [$combinationOfValue(itemId: $item, valueId: $soldValue), $combinationOfValue(itemId: $item, valueId: $keptValue)];
    $fx->receive(itemId: $item, combinationId: $kept, quantity: 5.0);
    $fx->receive(itemId: $item, combinationId: $sold, quantity: 1.0);

    // Two lines were sold as it: the first shipped its one unit, the second is still to ship.
    // The combination is clear (nothing on hand, nothing reserved), with order history.
    $shipped = $fx->order(lines: [['item_id' => $item, 'combination_id' => $sold, 'quantity' => 1]]);
    $fulfil(orderId: $shipped['order_id']);
    $later = $fx->order(lines: [['item_id' => $item, 'combination_id' => $sold, 'quantity' => 1]]);
    [$shippedLine, $laterLine] = [$shipped['line_ids'][0], $later['line_ids'][0]];

    $label = $labelOf(itemId: $item, combinationId: $sold);
    $warnings();
    $saveGrid(itemId: $item, posted: [$sold, $kept], default: $kept, deleted: [$sold]);

    check('H7 the grid delete archives it (the row stays) and says why, naming its two order lines', [$stateOf(combinationId: $sold), $warnings()], [
        2, [Text::sprintf('COM_ALFA_COMBI_ARCHIVED_ORDER_HISTORY', $label, 2)],
    ]);

    ItemFieldsHelper::clearCache();
    $card    = $listed(ids: [$item])[$item] ?? null;
    $product = $page(itemId: $item);
    $api     = $apiItem(itemId: $item);
    $apiIds  = array_map(static fn ($combination): int => (int) ((array) $combination)['id'], array_values((array) ($api->combinations ?? [])));
    $cart    = $newCart();

    check('H7 gone from the storefront: the seed, the card and the product page offer only the kept combination', [
        array_map(static fn ($combination): int => (int) $combination->id, array_values(ItemFieldsHelper::getDataForItem(itemId: $item)->combinations)),
        (int) ($card->variant->activeCombination->id ?? 0),
        array_map('intval', array_keys((array) ($card->variant->availableValueIds[$fieldId] ?? []))),
        array_map('intval', array_keys((array) ($product->variant->availableValueIds[$fieldId] ?? []))),
    ], [[$kept], $kept, [$keptValue], [$keptValue]]);
    check('H7 gone from the cart: its selection adds nothing', [
        $add(cartId: $cart, command: new AddToCartCommand(itemId: $item, quantity: 1, selection: $selection(fieldId: $fieldId, valueId: $soldValue))),
        $cartLineCount(cartId: $cart),
    ], [false, 0]);
    check('H7 gone from the public API, the admin grid and the Studio', [
        $apiIds,
        array_map(static fn (object $row): int => (int) $row->id, array_values(ItemFieldsAdminHelper::getCombinations(itemId: $item))),
        ItemFieldsAdminHelper::getCombination(itemId: $item, combinationId: $sold),
    ], [[$kept], [$kept], null]);

    // Its order lines are still returned and fulfilled against it.
    $returnLine(itemId: $item, combinationId: $sold, lineId: $shippedLine, quantity: 1.0);
    $fulfil(orderId: $later['order_id']);
    check('H7 the shipped line is returned and the later line fulfilled, both against the archived combination', [
        $lineMoves(lineId: $shippedLine), $lineMoves(lineId: $laterLine), $held(itemId: $item, combinationId: $sold),
    ], [[[-1.0, 'deduct', $sold, 'order'], [1.0, 'restore', $sold, 'return']], [[-1.0, 'deduct', $sold, 'order']], 0.0]);

    $both = [$sold, $kept];
    sort($both);
    check('H7 generating it again brings the same row back', [
        $generate(itemId: $item, fieldId: $fieldId, valueIds: [$soldValue]), $combinationIdsOf(itemId: $item), $stateOf(combinationId: $sold),
    ], [1, $both, 1]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H8', 'stock comes first: a combination holding stock with order history is refused, not archived', static function () use (
    $fx, $pin, $shop, $saveGrid, $labelOf, $threw, $stateOf, $ledger, $defaultEnabled,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    $item    = $fx->item(columns: []);
    $stocked = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $kept    = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $fx->receive(itemId: $item, combinationId: $stocked, quantity: 3.0);
    $fx->order(lines: [['item_id' => $item, 'combination_id' => $stocked, 'quantity' => 1]]);
    $before = $ledger(itemId: $item);

    $refusal = $threw(call: fn () => $saveGrid(itemId: $item, posted: [$stocked, $kept], default: $kept, deleted: [$stocked]));
    check('H8 the delete is refused for the stock it holds; the combination is neither archived nor deleted; nothing moved', [
        $refusal?->getMessage(), $stateOf(combinationId: $stocked), $ledger(itemId: $item) === $before,
    ], [Text::sprintf('COM_ALFA_COMBI_DELETE_STOCK_HELD', $labelOf(itemId: $item, combinationId: $stocked), 1, '0', 0, 0), 1, true]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H9', 'a product with order history is archived, not deleted, once its stock is clear; stock on it is not written off while an open line still needs it', static function () use (
    $fx, $pin, $shop, $deleteItem, $refusedDelete, $itemState, $archiveCommands, $warnings, $ledger, $runTask, $held, $writeOffs,
    $pageLabel, $reasonFor, $superId, $defaultEnabled,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $pin(values: $shop(overrides: []));

    // Committed (the item model's delete commits): an unpublished product holding 2,
    // with one line in a trashed order.
    $item = $fx->item(columns: []);
    $fx->receive(itemId: $item, combinationId: null, quantity: 2.0);
    $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1]]);
    $before = $ledger(itemId: $item);

    check('H9 while it holds 2, deleting it is refused for its stock; it is neither archived nor deleted and nothing moved', [
        $refusedDelete(result: $deleteItem(itemId: $item)), $itemState(itemId: $item), $archiveCommands(itemId: $item), $ledger(itemId: $item) === $before,
    ], [
        [false, Text::sprintf('COM_ALFA_ITEM_DELETE_STOCK_HELD', $item, 1, InventoryAvailabilityService::formatQuantity(value: 0.0), 0, 0)],
        0,
        [],
        true,
    ]);

    // Its stock brought to zero, its figures then disagreeing with its records.
    $fx->adjust(itemId: $item, combinationId: null, quantityDelta: -2.0);
    $fx->corruptProjection(itemId: $item, combinationId: null, stock: 9.0, available: 9.0);
    $before = $ledger(itemId: $item);

    // The model's error is the refusal's sentence as the back office prints it, escaped for HTML.
    check('H9 with its stock at zero but figures that disagree, it is refused for the figures; nothing changed', [
        $refusedDelete(result: $deleteItem(itemId: $item)), $itemState(itemId: $item), $archiveCommands(itemId: $item), $ledger(itemId: $item) === $before,
    ], [[false, htmlspecialchars(Text::_('COM_ALFA_INVENTORY_FIGURES_DISAGREE'), ENT_QUOTES, 'UTF-8')], 0, [], true]);

    // The audited repair; then nothing holds it any more.
    $fx->reconcile(itemId: $item);
    $before = $ledger(itemId: $item);
    $warnings();
    $archived = $deleteItem(itemId: $item);

    check('H9 once clear, the delete archives it: the row stays archived, one archive operation, nothing reported deleted, named once as a warning', [
        $archived, $itemState(itemId: $item), $archiveCommands(itemId: $item), $warnings(), $ledger(itemId: $item) === $before,
    ], [
        ['ok' => true, 'error' => '', 'pks' => []],
        CombinationState::ARCHIVED,
        ['archive'],
        [Text::sprintf('COM_ALFA_ITEM_ARCHIVED_ORDER_HISTORY', $item, 1)],
        true,
    ]);

    $fx->begin();

    // Stock stranded on a product whose open order line, sold on the product itself, still has 2 to deduct.
    $shape = $fx->legacyParentShape(receive: 5.0, lines: [2], deducted: [0.0]);
    ['item_id' => $product, 'order_id' => $orderId] = $shape;
    $lineId = $shape['line_ids'][0];
    $label  = $pageLabel(itemId: $product, combinationId: 0);

    try {
        $fx->orderStatusKind(orderId: $orderId, kind: 'open');
    } catch (\RuntimeException $e) {
        skip('H9: ' . $e->getMessage());

        return;
    }

    $reason  = $reasonFor(arm: 'H9 counted and found missing');
    $refused = $runTask(task: 'writeOff', body: ['id' => $product, 'combination_id' => 0, 'reason' => $reason]);
    check('H9 the write-off is refused naming the open line, and nothing is written', [
        $refused['outcome'], $refused['type'], $refused['message'], $held(itemId: $product, combinationId: 0), $writeOffs(itemId: $product, combinationId: 0),
    ], [
        'allowed',
        'error',
        Text::sprintf(
            'COM_ALFA_INVENTORY_AUDIT_WRITEOFF_REFUSED_OPEN_LINES',
            $label,
            1,
            InventoryauditModel::openLinesText(lines: [['order_id' => $orderId, 'line_id' => $lineId, 'ordered' => 2.0, 'outstanding' => 2.0]]),
        ),
        5.0,
        [],
    ]);

    try {
        $fx->orderStatusKind(orderId: $orderId, kind: 'completed');
    } catch (\RuntimeException $e) {
        skip('H9: ' . $e->getMessage());

        return;
    }

    $done  = $runTask(task: 'writeOff', body: ['id' => $product, 'combination_id' => 0, 'reason' => $reason]);
    $moves = $writeOffs(itemId: $product, combinationId: 0);
    check('H9 once that order is completed the write-off goes through: one adjustment of -5 under the reason and the operator', [
        $done['outcome'], $done['type'], $done['message'], $held(itemId: $product, combinationId: 0),
        array_map(static fn (array $move): array => \array_slice($move, 0, 9), $moves),
    ], [
        'allowed',
        'message',
        Text::sprintf('COM_ALFA_INVENTORY_AUDIT_WRITEOFF_DONE', $label, (string) ($moves[0][9] ?? ''), 1),
        0.0,
        [[-5.0, 'adjust', 'stock_writeoff', $product, $reason, $superId, true, 'write_off', $superId]],
    ]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H10', 'an open line still to deduct from a combination keeps it from being deleted or archived; once its order is completed it is archived, the cart and the reservation refuse a new sale, and a line placed on it anyway finds no stock to fulfil from', static function () use (
    $fx, $pin, $shop, $published, $generate, $combinationOfValue, $saveGrid, $labelOf, $warnings, $stateOf, $threw, $short, $refusedLines,
    $ledger, $held, $placement, $openLinesSentence, $kernel, $fulfil, $newCart, $add, $cartLineCount, $selection, $defaultEnabled, $db, $p,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    $category = $fx->category(state: 0);
    $field    = $fx->choiceField(values: ['H10 sold', 'H10 kept'], categoryId: $category);
    $fieldId  = (int) $field['field_id'];
    [$soldValue, $keptValue] = [(int) $field['values']['H10 sold'], (int) $field['values']['H10 kept']];
    $item     = $fx->item(columns: $published(category: $category));
    // A price row for every shopper: a product with no price cannot be sold.
    $fx->price(itemId: $item, combinationId: null, value: 10.0);

    $generate(itemId: $item, fieldId: $fieldId, valueIds: [$soldValue, $keptValue]);
    [$sold, $kept] = [$combinationOfValue(itemId: $item, valueId: $soldValue), $combinationOfValue(itemId: $item, valueId: $keptValue)];
    $fx->receive(itemId: $item, combinationId: $kept, quantity: 5.0);

    // One unit sold as the combination on an order that is open: never reserved, nothing deducted yet.
    $open   = $fx->order(lines: [['item_id' => $item, 'combination_id' => $sold, 'quantity' => 1]]);
    $lineId = $open['line_ids'][0];

    try {
        $fx->orderStatusKind(orderId: $open['order_id'], kind: 'open');
    } catch (\RuntimeException $e) {
        skip('H10: ' . $e->getMessage());

        return;
    }

    $reservations = static fn (): int => (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_inventory_reservations` WHERE source_line_id = {$lineId}",
    )->loadResult();

    /** The kernel's retirement blockers of the combination: [unit, [order, line, still to deduct] per relying line]. */
    $relying = static fn (): array => array_map(
        static fn (array $blocker): array => [
            (int) $blocker['combination_id'],
            array_map(
                static fn (array $line): array => [(int) $line['order_id'], (int) $line['line_id'], round((float) $line['outstanding'], 4)],
                $blocker['open_lines'],
            ),
        ],
        $kernel->retirementBlockers(itemId: $item, combinationIds: [$sold]),
    );

    check('H10 staged: the combination holds nothing; the line was placed as a stock claim, was never reserved and still has its unit to deduct', [
        $held(itemId: $item, combinationId: $sold), $placement(lineId: $lineId), $reservations(), $relying(),
    ], [null, [$item, $sold, 1], 0, [[$sold, [[$open['order_id'], $lineId, 1.0]]]]]);

    $label  = $labelOf(itemId: $item, combinationId: $sold);
    $before = $ledger(itemId: $item);

    check('H10 deleting it is refused naming the order and the line; it is neither archived nor deleted and nothing moved', [
        $threw(call: fn () => $saveGrid(itemId: $item, posted: [$sold, $kept], default: $kept, deleted: [$sold]))?->getMessage(),
        $stateOf(combinationId: $sold),
        $ledger(itemId: $item) === $before,
    ], [$openLinesSentence(itemId: $item, combinationId: $sold, lines: [[$open['order_id'], $lineId, '1']]), 1, true]);

    // The order completed: the line relies on the combination no more, and its order history keeps it archived.
    try {
        $fx->orderStatusKind(orderId: $open['order_id'], kind: 'completed');
    } catch (\RuntimeException $e) {
        skip('H10: ' . $e->getMessage());

        return;
    }

    $warnings();
    $saveGrid(itemId: $item, posted: [$sold, $kept], default: $kept, deleted: [$sold]);

    check('H10 once that order is completed the delete archives it and says why', [$relying(), $stateOf(combinationId: $sold), $warnings()], [
        [], CombinationState::ARCHIVED, [Text::sprintf('COM_ALFA_COMBI_ARCHIVED_ORDER_HISTORY', $label, 1)],
    ]);

    // A new sale of it.
    $cart = $newCart();
    check('H10 the cart does not add it', [
        $add(cartId: $cart, command: new AddToCartCommand(itemId: $item, quantity: 1, selection: $selection(fieldId: $fieldId, valueId: $soldValue))),
        $cartLineCount(cartId: $cart),
    ], [false, 0]);

    $later     = $fx->order(lines: [['item_id' => $item, 'combination_id' => $sold, 'quantity' => 1]]);
    $laterLine = $later['line_ids'][0];
    $before    = $ledger(itemId: $item);
    $refusal   = $threw(call: fn () => $kernel->reserve(
        lines: [['item_id' => $item, 'combination_id' => $sold, 'quantity' => 1, 'line_id' => $laterLine]],
        sourceType: 'order',
        sourceId: $later['order_id'],
        context: $fx->context(),
    ));

    check('H10 a reservation for a new line on it is refused as not sellable', [
        $short(failure: $refusal), $refusedLines(failure: $refusal), $ledger(itemId: $item) === $before,
    ], ['InventoryLineUnresolvedException', [[$laterLine, $item, $sold, InventoryLineUnresolvedException::REASON_NOT_CURRENT]], true]);

    $refusal = $threw(call: fn () => $fulfil(orderId: $later['order_id']));
    check('H10 …and a line placed on it anyway is not fulfilled: the archived combination holds no stock for it; nothing moved', [
        $refusal !== null && str_contains($refusal->getMessage(), 'holds for order history'), $ledger(itemId: $item) === $before,
    ], [true, true]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H11', 'a shelf that cannot supply the smallest sale is out of stock everywhere; under backorders it sells; the order step counts too', static function () use (
    $fx, $pin, $shop, $published, $listed, $reload, $page, $filtered, $counts, $apiItem, $verdict, $lineMaximum, $searchScores,
    $newCart, $add, $cartLineQuantity, $cartLineCount, $defaultEnabled,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    $category = $fx->category(state: 0);

    /** A published product with quantity rules and stock on the shelf. */
    $product = static function (array $rules, float $onShelf) use ($fx, $published, $category): int {
        $itemId = $fx->item(columns: array_merge($published(category: $category), $rules));
        // A price row for every shopper: a product with no price cannot be sold.
        $fx->price(itemId: $itemId, combinationId: null, value: 10.0);
        $fx->receive(itemId: $itemId, combinationId: null, quantity: $onShelf);

        return $itemId;
    };

    // Three on the shelf and sold from 5, backorders denied and allowed; seven and four
    // on the shelf, sold in steps of 5 (so from 5).
    $short   = $product(rules: ['quantity_min' => 5, 'quantity_step' => 1], onShelf: 3.0);
    $allowed = $product(rules: ['quantity_min' => 5, 'quantity_step' => 1, 'backorder' => 'allow'], onShelf: 3.0);
    $steps   = $product(rules: ['quantity_min' => 1, 'quantity_step' => 5], onShelf: 7.0);
    $between = $product(rules: ['quantity_min' => 1, 'quantity_step' => 5], onShelf: 4.0);
    $ids     = [$short, $allowed, $steps, $between];

    $in   = InventoryAvailabilityService::STATUS_IN_STOCK;
    $out  = InventoryAvailabilityService::STATUS_OUT_OF_STOCK;
    $back = InventoryAvailabilityService::STATUS_BACKORDER;

    /** Every storefront reading of one product. */
    $surfaces = static fn (int $itemId): array => [
        'card'   => $verdict(item: $listed(ids: [$itemId])[$itemId] ?? null),
        'reload' => $verdict(item: $reload(itemId: $itemId)),
        'page'   => $verdict(item: $page(itemId: $itemId)),
        'in'     => $filtered(ids: [$itemId], choice: 'in'),
        'out'    => $filtered(ids: [$itemId], choice: 'out'),
        'counts' => $counts(ids: [$itemId]),
        'api'    => $verdict(item: $apiItem(itemId: $itemId)),
    ];

    /** What those readings say of a product with one verdict. */
    $agreeing = static fn (int $itemId, array $verdict, bool $sellable): array => [
        'card'   => $verdict,
        'reload' => $verdict,
        'page'   => $verdict,
        'in'     => $sellable ? [$itemId] : [],
        'out'    => $sellable ? [] : [$itemId],
        'counts' => $sellable ? ['in' => 1, 'out' => 0] : ['in' => 0, 'out' => 1],
        'api'    => $verdict,
    ];

    check('H11 sold from 5 with 3 on the shelf, backorders denied: out of stock on the card, its reload, the product page, the filter, the counts and the API',
        $surfaces(itemId: $short), $agreeing(itemId: $short, verdict: [$out, false], sellable: false));
    check('H11 …with backorders allowed: on backorder and sellable on every one of them',
        $surfaces(itemId: $allowed), $agreeing(itemId: $allowed, verdict: [$back, true], sellable: true));
    check('H11 sold in steps of 5 with 7 on the shelf: in stock on every one of them',
        $surfaces(itemId: $steps), $agreeing(itemId: $steps, verdict: [$in, true], sellable: true));
    check('H11 sold in steps of 5 with 4 on the shelf: out of stock on every one of them',
        $surfaces(itemId: $between), $agreeing(itemId: $between, verdict: [$out, false], sellable: false));

    $pin(values: ['stock_action' => 2]);
    $shown = array_keys($listed(ids: $ids));
    $pin(values: ['stock_action' => 0]);
    sort($shown);

    check('H11 hide-out-of-stock lists only the two it can sell', $shown, [$allowed, $steps]);

    // The cart asked for the smallest sale of each, 5.
    $cart  = $newCart();
    $added = [];

    foreach ($ids as $itemId) {
        $cartLine       = $add(cartId: $cart, command: AddToCartCommand::of(itemId: $itemId, quantity: 5));
        $added[$itemId] = \is_int($cartLine) && $cartLine > 0 ? $cartLineQuantity(lineId: $cartLine) : false;
    }

    check('H11 the cart, asked for 5 of each, adds exactly the two it can sell', [$added, $cartLineCount(cartId: $cart)], [
        [$short => false, $allowed => 5, $steps => 5, $between => false],
        2,
    ]);

    $cards = $listed(ids: $ids);
    $maxOf = static fn (int $itemId): int|string|null => isset($cards[$itemId]) ? $lineMaximum(card: $cards[$itemId]) : 'missing';

    check('H11 the cart\'s line maximum is 0 where the smallest sale cannot be supplied, unlimited on backorder, 5 in steps of 5 from 7', [
        $maxOf(itemId: $short), $maxOf(itemId: $allowed), $maxOf(itemId: $steps), $maxOf(itemId: $between),
    ], [0, null, 5, 0]);

    $scores = $searchScores(itemIds: $ids);

    if ($scores === null) {
        skip('H11: the enterprise search is not installed, so its stock ranking is not read');

        return;
    }

    check('H11 the search ranking scores the two it cannot sell 0 and ranks the two it can', [
        $scores[$short], $scores[$allowed] > 0.0, $scores[$steps] > 0.0, $scores[$between],
    ], [0.0, true, true, 0.0]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H12', 'a variant product opens on its configured default only while that can be bought, else on the first buyable combination in its own order', static function () use (
    $fx, $pin, $shop, $published, $listed, $reload, $page, $defaultEnabled,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    $category = $fx->category(state: 0);
    $field    = $fx->choiceField(values: ['H12 a', 'H12 b', 'H12 c'], categoryId: $category);
    $fieldId  = (int) $field['field_id'];
    $item     = $fx->item(columns: $published(category: $category));
    // A price row for every shopper: a product with no price cannot be sold.
    $fx->price(itemId: $item, combinationId: null, value: 10.0);

    $make = static function (string $label, array $columns) use ($fx, $item, $field): int {
        $combinationId = $fx->combination(itemId: $item, columns: array_merge(['state' => 1], $columns));
        $fx->linkValues(combinationId: $combinationId, valueIds: [(int) $field['values'][$label]]);

        return $combinationId;
    };

    // Created (so numbered) A, B, C; their own order is A, C, B. A is the configured
    // default and holds nothing; B and C hold 2 each.
    $a = $make(label: 'H12 a', columns: ['default_on' => 1, 'ordering' => 0]);
    $b = $make(label: 'H12 b', columns: ['ordering' => 2]);
    $c = $make(label: 'H12 c', columns: ['ordering' => 1]);
    $fx->receive(itemId: $item, combinationId: $b, quantity: 2.0);
    $fx->receive(itemId: $item, combinationId: $c, quantity: 2.0);

    /** The combination the card, its reload and the product page open on. */
    $opens = static fn (): array => [
        (int) (($listed(ids: [$item])[$item] ?? null)->variant->activeCombination->id ?? 0),
        (int) ($reload(itemId: $item)->variant->activeCombination->id ?? 0),
        (int) ($page(itemId: $item)->variant->activeCombination->id ?? 0),
    ];

    check('H12 the default holds nothing: the card, its reload and the product page open on C, first in the combinations\' own order though B is older',
        $opens(), [$c, $c, $c]);

    $card   = $listed(ids: [$item])[$item] ?? null;
    $fields = (array) ($card->fields ?? []);
    $combos = (array) ($card->combinations ?? []);
    $onC    = [$fieldId => (int) $field['values']['H12 c']];

    check('H12 …whatever order the combinations are passed in', [
        CombinationResolver::defaultSelection(fields: $fields, combinations: $combos),
        CombinationResolver::defaultSelection(fields: $fields, combinations: array_reverse($combos)),
    ], [$onC, $onC]);

    $fx->receive(itemId: $item, combinationId: $a, quantity: 1.0);
    check('H12 with the default buyable again, everything opens on A', $opens(), [$a, $a, $a]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H13', 'a return onto a unit whose records went missing is recorded and holds the unit off sale until the audited repair', static function () use (
    $fx, $pin, $shop, $published, $fulfil, $returnLine, $lineMoves, $held, $figures, $holdsOf, $pendingNotices, $listed, $reload, $page,
    $filtered, $counts, $apiItem, $verdict, $kernelCeiling, $searchScores, $newCart, $add, $cartLineCount, $threw, $short, $ledger,
    $kernel, $runTask, $superId, $defaultEnabled, $db, $p,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    // Three received and one sold and fulfilled; then the unit's record goes (its
    // movements stay) while its figures claim 5: its stock records are missing.
    $category = $fx->category(state: 0);
    $item     = $fx->item(columns: $published(category: $category));
    // A price row for every shopper: a product with no price cannot be sold.
    $fx->price(itemId: $item, combinationId: null, value: 10.0);
    $fx->receive(itemId: $item, combinationId: null, quantity: 3.0);
    $sale   = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1]]);
    $lineId = $sale['line_ids'][0];
    $fulfil(orderId: $sale['order_id']);

    foreach ($fx->stockRowIds(itemId: $item, combinationId: null) as $stockRowId) {
        $fx->dropStockRow(stockRowId: $stockRowId);
    }

    $fx->corruptProjection(itemId: $item, combinationId: null, stock: 5.0, available: 5.0);
    check('H13 staged: no stock record, figures claiming 5', [$held(itemId: $item, combinationId: 0), $figures(itemId: $item, combinationId: null)], [null, [5.0, 5.0]]);

    $returned = $returnLine(itemId: $item, combinationId: null, lineId: $lineId, quantity: 1.0);

    check('H13 the return is recorded: +1 on a first record holding exactly 1 (the claimed 5 is not adopted), the figures keep their disagreement, the notice is raised', [
        $lineMoves(lineId: $lineId),
        $held(itemId: $item, combinationId: 0),
        $figures(itemId: $item, combinationId: null),
        isset($pendingNotices()[$item][InventoryIntegrityNotice::KIND_RESTORED_ON_DEFECT]),
    ], [[[-1.0, 'deduct', 0, 'order'], [1.0, 'restore', 0, 'return']], 1.0, [6.0, 6.0], true]);
    check('H13 …and the unit is held: one open hold with the figures it showed, the return\'s operation and line; the return names the unit held', [
        $holdsOf(itemId: $item), $returned['held_units'] ?? null,
    ], [
        [[0, 5.0, 5.0, (string) ($returned['operation_id'] ?? ''), $lineId, null, null]],
        [['item_id' => $item, 'combination_id' => 0]],
    ]);

    $in  = InventoryAvailabilityService::STATUS_IN_STOCK;
    $out = InventoryAvailabilityService::STATUS_OUT_OF_STOCK;

    /** Every storefront reading of the unit, and the kernel's ceiling. */
    $surfaces = static function () use ($item, $listed, $reload, $page, $filtered, $counts, $apiItem, $verdict, $kernelCeiling, $pin): array {
        $pin(values: ['stock_action' => 2]);
        $hidden = array_keys($listed(ids: [$item]));
        $pin(values: ['stock_action' => 0]);

        return [
            'card'    => $verdict(item: $listed(ids: [$item])[$item] ?? null),
            'reload'  => $verdict(item: $reload(itemId: $item)),
            'page'    => $verdict(item: $page(itemId: $item)),
            'in'      => $filtered(ids: [$item], choice: 'in'),
            'out'     => $filtered(ids: [$item], choice: 'out'),
            'counts'  => $counts(ids: [$item]),
            'hide'    => $hidden,
            'api'     => $verdict(item: $apiItem(itemId: $item)),
            'ceiling' => $kernelCeiling(itemId: $item, combinationId: null),
        ];
    };

    check('H13 held although its record holds 1: out of stock on the card, its reload, the product page, the filter, the counts, hide-out-of-stock and the API; the kernel sells nothing', $surfaces(), [
        'card'    => [$out, false],
        'reload'  => [$out, false],
        'page'    => [$out, false],
        'in'      => [],
        'out'     => [$item],
        'counts'  => ['in' => 0, 'out' => 1],
        'hide'    => [],
        'api'     => [$out, false],
        'ceiling' => 0.0,
    ]);

    $cart = $newCart();
    check('H13 …the cart does not add it', [
        $add(cartId: $cart, command: AddToCartCommand::of(itemId: $item, quantity: 1)), $cartLineCount(cartId: $cart),
    ], [false, 0]);

    $next   = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1]]);
    $before = $ledger(itemId: $item);
    $asHeld = static fn (?\Throwable $failure): array => [
        $short(failure: $failure),
        $failure instanceof InventoryIntegrityException ? $failure->held : null,
    ];

    // The receipt goes to the kernel's adjust() itself, the one way to add stock, so its
    // refusal is the kernel's own exception (the fixtures' receive() reports a refusal as text).
    check('H13 …and the kernel refuses to take stock in on it or to claim it, as held; nothing is written', [
        $asHeld(failure: $threw(call: fn () => $fx->adjust(itemId: $item, combinationId: null, quantityDelta: 1.0))),
        $asHeld(failure: $threw(call: fn () => $kernel->reserve(
            lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1, 'line_id' => $next['line_ids'][0]]],
            sourceType: 'order',
            sourceId: $next['order_id'],
            context: $fx->context(),
        ))),
        $ledger(itemId: $item) === $before,
    ], [['InventoryIntegrityException', true], ['InventoryIntegrityException', true], true]);

    $scores = $searchScores(itemIds: [$item]);

    if ($scores === null) {
        skip('H13: the enterprise search is not installed, so its stock ranking is not read');
    } else {
        check('H13 …the search ranking scores it 0', $scores[$item], 0.0);
    }

    // The audited repair, on the Inventory audit page.
    $repaired = $runTask(task: 'reconcile', body: ['id' => $item]);
    $holds    = $holdsOf(itemId: $item);
    $release  = (string) ($holds[0][5] ?? '');

    check('H13 the audited repair on the Inventory audit page ends the hold under its own operation and operator and brings the figures to the record', [
        $repaired['outcome'],
        $repaired['type'],
        $repaired['message'],
        \count($holds),
        (string) $db->setQuery("SELECT command FROM `{$p}alfa_inventory_operations` WHERE operation_id = " . $db->quote($release))->loadResult(),
        $holds[0][6] ?? null,
        $figures(itemId: $item, combinationId: null),
    ], [
        'allowed',
        'message',
        Text::sprintf('COM_ALFA_INVENTORY_AUDIT_REPAIR_DONE', $item, $release, 1) . ' ' . Text::sprintf('COM_ALFA_INVENTORY_AUDIT_RECONCILE_HOLDS_RELEASED', 1),
        1,
        'reconcile',
        $superId,
        [1.0, 1.0],
    ]);

    check('H13 afterwards it sells from its record: in stock on every reading, the kernel sells its 1', $surfaces(), [
        'card'    => [$in, true],
        'reload'  => [$in, true],
        'page'    => [$in, true],
        'in'      => [$item],
        'out'     => [],
        'counts'  => ['in' => 1, 'out' => 0],
        'hide'    => [$item],
        'api'     => [$in, true],
        'ceiling' => 1.0,
    ]);

    $added = $add(cartId: $cart, command: AddToCartCommand::of(itemId: $item, quantity: 1));
    check('H13 …the cart adds it', [\is_int($added) && $added > 0, $cartLineCount(cartId: $cart)], [true, 1]);

    if ($scores !== null) {
        check('H13 …and the search ranking ranks it again', ($searchScores(itemIds: [$item])[$item] ?? 0.0) > 0.0, true);
    }
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H14', 'whether a sale deducts stock is fixed when it is placed, whatever the variant tracks later; under an open order the variant cannot stop tracking', static function () use (
    $fx, $pin, $shop, $kernel, $operator, $fulfil, $placement, $lineMoves, $held, $ledger, $threw, $short, $defaultLocation, $defaultEnabled, $db, $p,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    // A tracked product with one variant that does not track stock and one that
    // does (it inherits), holding 3.
    $item         = $fx->item(columns: []);
    $wasUntracked = $fx->combination(itemId: $item, columns: ['state' => 1, 'manage_stock' => 0]);
    $wasTracked   = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $fx->receive(itemId: $item, combinationId: $wasTracked, quantity: 3.0);

    $sale = $fx->order(lines: [
        ['item_id' => $item, 'combination_id' => $wasUntracked, 'quantity' => 1],
        ['item_id' => $item, 'combination_id' => $wasTracked, 'quantity' => 2],
    ]);
    [$untrackedSale, $trackedSale] = $sale['line_ids'];
    $records = [$placement(lineId: $untrackedSale), $placement(lineId: $trackedSale)];

    check('H14 placed: the sale of the untracked variant is recorded as no stock claim, the sale of the tracked one as a claim', $records, [
        [$item, $wasUntracked, 0],
        [$item, $wasTracked, 1],
    ]);

    // Each variant switched the other way through the kernel's tracking transition:
    // the first opens with 5, the second stops tracking and keeps its 3. The sale's
    // order is not open (a fixture order stays in the trash), so no open line relies
    // on the second variant; under an open order that switch is refused, as the end
    // of this arm shows.
    $kernel->changeTracking(itemId: $item, combinationId: $wasUntracked, value: 1, openingTargets: [$defaultLocation => 5.0], context: $operator);
    $kernel->changeTracking(itemId: $item, combinationId: $wasTracked, value: 0, openingTargets: null, context: $operator);

    $flags = static fn (): array => array_map('intval', $db->setQuery(
        "SELECT COALESCE(manage_stock, -1) FROM `{$p}alfa_item_combinations` WHERE id IN ({$wasUntracked}, {$wasTracked}) ORDER BY id",
    )->loadColumn() ?: []);

    check('H14 switched: the first variant tracks stock holding 5, the second no longer does and keeps its 3; the placement records are unchanged', [
        $flags(), $held(itemId: $item, combinationId: $wasUntracked), $held(itemId: $item, combinationId: $wasTracked),
        [$placement(lineId: $untrackedSale), $placement(lineId: $trackedSale)],
    ], [[1, 0], 5.0, 3.0, $records]);

    $reserved = $kernel->reserve(
        lines: [
            ['item_id' => $item, 'combination_id' => $wasUntracked, 'quantity' => 1, 'line_id' => $untrackedSale],
            ['item_id' => $item, 'combination_id' => $wasTracked, 'quantity' => 2, 'line_id' => $trackedSale],
        ],
        sourceType: 'order',
        sourceId: $sale['order_id'],
        context: $fx->context(),
    );

    check('H14 neither line is reserved: one was placed as no stock claim, the other\'s variant holds no reservation now', [
        (int) $reserved['reserved'],
        (int) $reserved['skipped'],
        (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_inventory_reservations` WHERE source_line_id IN ({$untrackedSale}, {$trackedSale})",
        )->loadResult(),
    ], [0, 2, 0]);

    $done = $fulfil(orderId: $sale['order_id']);
    check('H14 fulfilment deducts nothing for the sale made while its variant did not track stock, and still deducts the sale made while the other did', [
        (float) ($done['deducted_quantity'] ?? -1),
        $lineMoves(lineId: $untrackedSale),
        $lineMoves(lineId: $trackedSale),
        $held(itemId: $item, combinationId: $wasUntracked),
        $held(itemId: $item, combinationId: $wasTracked),
    ], [2.0, [], [[-2.0, 'deduct', $wasTracked, 'order']], 5.0, 1.0]);

    // Two lines placed before placement records existed, on the variant that tracks
    // stock now: one with no stock history of its own, one an order reservation was
    // once made for (since released).
    $legacy = $fx->order(lines: [
        ['item_id' => $item, 'combination_id' => $wasUntracked, 'quantity' => 2, 'provenance' => false],
        ['item_id' => $item, 'combination_id' => $wasUntracked, 'quantity' => 1, 'provenance' => false],
    ]);
    [$noHistory, $reservedOnce] = $legacy['line_ids'];
    $fx->rawReservation(
        itemId: $item,
        combinationId: $wasUntracked,
        locationId: $defaultLocation,
        quantity: 1.0,
        sourceType: 'order',
        sourceId: $legacy['order_id'],
        lineId: $reservedOnce,
        state: 'released',
    );

    $legacyDone = $fulfil(orderId: $legacy['order_id']);
    check('H14 lines without a placement record are judged by their own history: the one never reserved or deducted deducts nothing, the one once reserved deducts its unit', [
        [$placement(lineId: $noHistory), $placement(lineId: $reservedOnce)],
        (float) ($legacyDone['deducted_quantity'] ?? -1),
        $lineMoves(lineId: $noHistory),
        $lineMoves(lineId: $reservedOnce),
        $held(itemId: $item, combinationId: $wasUntracked),
    ], [[null, null], 1.0, [], [[-1.0, 'deduct', $wasUntracked, 'order']], 4.0]);

    // The same switch under an OPEN order. Another product's variant tracks stock (it inherits)
    // and holds 4; an open order sells 2 of it on a line placed as a stock claim, with nothing
    // reserved for it yet. The line still relies on the variant, so the variant cannot stop
    // tracking stock under it: the line is then reserved like any claim and delivered from its
    // reservation, one policy from placement to delivery. The sale above shows what that switch
    // leaves behind when the order is not open at that moment: a line that holds no reservation
    // and deducts when it is fulfilled, on an order that is refused every status that holds
    // reservations until the variant tracks stock again.
    $kept     = $fx->item(columns: []);
    $relied   = $fx->combination(itemId: $kept, columns: ['state' => 1]);
    $fx->receive(itemId: $kept, combinationId: $relied, quantity: 4.0);
    $openSale = $fx->order(lines: [['item_id' => $kept, 'combination_id' => $relied, 'quantity' => 2]]);
    $openLine = $openSale['line_ids'][0];

    try {
        $fx->orderStatusKind(orderId: $openSale['order_id'], kind: 'open');
    } catch (\RuntimeException $e) {
        skip(reason: 'H14: ' . $e->getMessage());

        return;
    }

    /** The variant's own tracking setting; -1 while it inherits the product's. */
    $setting = static fn (): int => (int) $db->setQuery(
        query: "SELECT COALESCE(manage_stock, -1) FROM `{$p}alfa_item_combinations` WHERE id = {$relied}",
    )->loadResult();

    /** The reservations ever made for the open order's line: [state, quantity, fulfilled]. */
    $claims = static fn (): array => array_map(
        static fn (object $row): array => [(string) $row->state, round((float) $row->quantity, 4), round((float) $row->fulfilled_quantity, 4)],
        $db->setQuery(
            query: "SELECT state, quantity, fulfilled_quantity FROM `{$p}alfa_inventory_reservations` WHERE source_line_id = {$openLine} ORDER BY id",
        )->loadObjectList() ?: [],
    );

    $before  = $ledger(itemId: $kept);
    $refused = $threw(call: fn () => $kernel->changeTracking(
        itemId: $kept,
        combinationId: $relied,
        value: 0,
        openingTargets: null,
        context: $operator,
    ));

    check(label: 'H14 under an open order the same switch is refused, counting the one line of one order that still relies on the variant; its setting, its stock and the line\'s placement record are unchanged and nothing was reserved or released', got: [
        $refused instanceof InventoryTrackingException
            ? [$refused->reason === InventoryTrackingException::OPEN_LINES, $refused->count, $refused->orders]
            : $short(failure: $refused),
        $setting(),
        $ledger(itemId: $kept) === $before,
        $placement(lineId: $openLine),
        $claims(),
    ], want: [[true, 1, 1], -1, true, [$kept, $relied, 1], []]);

    $reservedOpen = $kernel->reserve(
        lines: [['item_id' => $kept, 'combination_id' => $relied, 'quantity' => 2, 'line_id' => $openLine]],
        sourceType: 'order',
        sourceId: $openSale['order_id'],
        context: $fx->context(),
    );
    $delivered = $fulfil(orderId: $openSale['order_id']);

    check(label: 'H14 that line follows one policy to its delivery: its 2 are reserved on the variant, and its fulfilment turns that reservation into its deduction', got: [
        (int) $reservedOpen['reserved'],
        (int) $reservedOpen['skipped'],
        (float) ($delivered['deducted_quantity'] ?? -1),
        $lineMoves(lineId: $openLine),
        $claims(),
        $held(itemId: $kept, combinationId: $relied),
    ], want: [1, 0, 2.0, [[-2.0, 'deduct', $relied, 'order']], [[InventoryService::STATE_FULFILLED, 2.0, 2.0]], 2.0]);

    $switched = $threw(call: fn () => $kernel->changeTracking(
        itemId: $kept,
        combinationId: $relied,
        value: 0,
        openingTargets: null,
        context: $operator,
    ));

    check(label: 'H14 once the line is delivered in full nothing relies on the variant, and the same switch goes through, keeping its 2 on hand', got: [
        $short(failure: $switched), $setting(), $held(itemId: $kept, combinationId: $relied),
    ], want: ['none', 0, 2.0]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H15', 'deleting a product with order history archives it: it leaves every storefront surface, the order-line picker and the carts, takes nothing new, and its lines still move its stock', static function () use (
    $fx, $pin, $shop, $superGroup, $fulfil, $returnLine, $deleteItem, $itemState, $archiveCommands, $warnings, $listed, $page, $apiItem, $verdict,
    $picked, $newCart, $storedLine, $add, $cartLineCount, $kernel, $threw, $short, $refusedLines, $lineMoves, $held, $ledger, $defaultEnabled,
    $db, $p,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $pin(values: $shop(overrides: []));

    // Committed (the item model's delete commits): a published product taking
    // backorders, visible to the Super Users group only, which received 1 and shipped
    // it on one order, while a second order still has 1 to ship. Both orders are in
    // the trash, so no open line keeps the product from leaving.
    $item = $fx->item(columns: ['state' => 1, 'stock_action' => -1, 'min_qty' => 0, 'backorder' => 'allow']);
    $fx->restrictToGroup(itemId: $item, groupId: $superGroup);
    // A price row for every shopper: a product with no price cannot be sold.
    $fx->price(itemId: $item, combinationId: null, value: 10.0);
    $fx->receive(itemId: $item, combinationId: null, quantity: 1.0);
    $shipped = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1]]);
    $fulfil(orderId: $shipped['order_id']);
    $pending = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1]]);
    [$shippedLine, $pendingLine] = [$shipped['line_ids'][0], $pending['line_ids'][0]];
    $sku = (string) $db->setQuery("SELECT sku FROM `{$p}alfa_items` WHERE id = {$item}")->loadResult();

    $cart = $newCart();
    $storedLine(cartId: $cart, itemId: $item, combinationId: null, quantity: 1);

    /** Where the product is offered: the listing, the product page, the public API and the order-line picker. */
    $offered = static function () use ($item, $sku, $listed, $page, $apiItem, $verdict, $picked): array {
        $found = $picked(term: $sku);

        return [
            'listing' => array_keys($listed(ids: [$item])),
            'page'    => $verdict(item: $page(itemId: $item)),
            'api'     => $verdict(item: $apiItem(itemId: $item)),
            'picker'  => \is_array($found) ? \in_array($item, $found, true) : $found,
        ];
    };

    $backorder = InventoryAvailabilityService::STATUS_BACKORDER;
    check('H15 staged: offered everywhere (on backorder, its shipped unit left its record at zero) and in a cart', [
        $offered(), $cartLineCount(cartId: $cart), $held(itemId: $item, combinationId: 0),
    ], [
        ['listing' => [$item], 'page' => [$backorder, true], 'api' => [$backorder, true], 'picker' => true],
        1,
        0.0,
    ]);

    $warnings();
    $archived = $deleteItem(itemId: $item);

    check('H15 the delete archives it: nothing reported deleted, one archive operation, named once as a warning with its two lines', [
        $archived, $itemState(itemId: $item), $archiveCommands(itemId: $item), $warnings(),
    ], [
        ['ok' => true, 'error' => '', 'pks' => []],
        CombinationState::ARCHIVED,
        ['archive'],
        [Text::sprintf('COM_ALFA_ITEM_ARCHIVED_ORDER_HISTORY', $item, 2)],
    ]);
    check('H15 it has left the listing, the product page, the public API and the order-line picker', $offered(), [
        'listing' => [], 'page' => null, 'api' => null, 'picker' => false,
    ]);
    check('H15 …and every cart: its cart line went with it, and it is not added again', [
        $cartLineCount(cartId: $cart), $add(cartId: $cart, command: AddToCartCommand::of(itemId: $item, quantity: 1)), $cartLineCount(cartId: $cart),
    ], [0, false, 0]);

    $before  = $ledger(itemId: $item);
    $refusal = $threw(call: fn () => $kernel->reserve(
        lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1, 'line_id' => $pendingLine]],
        sourceType: 'order',
        sourceId: $pending['order_id'],
        context: $fx->context(),
    ));
    // The receipt goes to the kernel's adjust() itself, the one way to add stock, so its
    // refusal is the kernel's own exception (the fixtures' receive() reports a refusal as text).
    $receipt = $threw(call: fn () => $fx->adjust(itemId: $item, combinationId: null, quantityDelta: 1.0));

    check('H15 nothing new is reserved or received on it: the reservation is refused as not sellable, the receipt as archived; nothing is written', [
        $short(failure: $refusal),
        $refusedLines(failure: $refusal),
        $short(failure: $receipt),
        $receipt instanceof InventoryUnitException ? $receipt->reason : null,
        $ledger(itemId: $item) === $before,
    ], [
        'InventoryLineUnresolvedException',
        [[$pendingLine, $item, 0, InventoryLineUnresolvedException::REASON_NOT_CURRENT]],
        'InventoryUnitException',
        InventoryUnitException::ITEM_ARCHIVED,
        true,
    ]);

    // Its order lines still move its stock (inside the fixture transaction, rolled back).
    $fx->begin();
    $returnLine(itemId: $item, combinationId: null, lineId: $shippedLine, quantity: 1.0);
    $fulfil(orderId: $pending['order_id']);

    check('H15 the shipped line is returned and the pending one fulfilled, both against its own stock', [
        $lineMoves(lineId: $shippedLine), $lineMoves(lineId: $pendingLine), $held(itemId: $item, combinationId: 0),
    ], [[[-1.0, 'deduct', 0, 'order'], [1.0, 'restore', 0, 'return']], [[-1.0, 'deduct', 0, 'order']], 0.0]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H16', 'stock a return brings back onto an archived combination or product is written off with its reason, operator, movement type and time; not while an open line relies on it', static function () use (
    $fx, $pin, $shop, $fulfil, $returnLine, $saveGrid, $stateOf, $itemState, $held, $figures, $writeOffs, $runTask, $reasonFor, $superId,
    $pageLabel, $defaultEnabled,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    /** A write-off as the page reports it and as the ledger holds it, less the operation id. */
    $recorded = static fn (array $moves): array => array_map(static fn (array $move): array => \array_slice($move, 0, 9), $moves);

    // (a) A combination sold once and archived by a delete while a second line, in a
    // trashed order, still has its unit to ship; then the sold unit comes back.
    $item     = $fx->item(columns: []);
    $archived = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $kept     = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $fx->receive(itemId: $item, combinationId: $archived, quantity: 1.0);
    $sale = $fx->order(lines: [['item_id' => $item, 'combination_id' => $archived, 'quantity' => 1]]);
    $fulfil(orderId: $sale['order_id']);
    $later = $fx->order(lines: [['item_id' => $item, 'combination_id' => $archived, 'quantity' => 1]]);
    $saveGrid(itemId: $item, posted: [$archived, $kept], default: $kept, deleted: [$archived]);
    $returnLine(itemId: $item, combinationId: $archived, lineId: $sale['line_ids'][0], quantity: 1.0);

    $label  = $pageLabel(itemId: $item, combinationId: $archived);
    $parent = $figures(itemId: $item, combinationId: null);

    check('H16 staged: the combination is archived and holds the returned unit, in its own stock figure too', [
        $stateOf(combinationId: $archived), $held(itemId: $item, combinationId: $archived), $figures(itemId: $item, combinationId: $archived)[0],
    ], [CombinationState::ARCHIVED, 1.0, 1.0]);

    // The second line's order taken out of the trash again: that line relies on the unit.
    try {
        $fx->orderStatusKind(orderId: $later['order_id'], kind: 'open');
    } catch (\RuntimeException $e) {
        skip('H16: ' . $e->getMessage());

        return;
    }

    $reason  = $reasonFor(arm: 'H16 came back damaged');
    $post    = ['id' => $item, 'combination_id' => $archived, 'reason' => $reason];
    $refused = $runTask(task: 'writeOff', body: $post);

    check('H16 while that line still relies on it, the write-off is refused naming the line; nothing is written', [
        $refused['outcome'], $refused['type'], $refused['message'], $held(itemId: $item, combinationId: $archived),
        $writeOffs(itemId: $item, combinationId: $archived),
    ], [
        'allowed',
        'error',
        Text::sprintf('COM_ALFA_INVENTORY_AUDIT_WRITEOFF_REFUSED_OPEN_LINES', $label, 1, InventoryauditModel::openLinesText(lines: [
            ['order_id' => $later['order_id'], 'line_id' => $later['line_ids'][0], 'ordered' => 1.0, 'outstanding' => 1.0],
        ])),
        1.0,
        [],
    ]);

    try {
        $fx->orderStatusKind(orderId: $later['order_id'], kind: 'completed');
    } catch (\RuntimeException $e) {
        skip('H16: ' . $e->getMessage());

        return;
    }

    $done  = $runTask(task: 'writeOff', body: $post);
    $moves = $writeOffs(itemId: $item, combinationId: $archived);

    check('H16 once that order is completed it is written off: one adjustment of -1 with the reason, the operator and the time, under one write_off operation', [
        $done['outcome'], $done['type'], $done['message'], $recorded(moves: $moves),
    ], [
        'allowed',
        'message',
        Text::sprintf('COM_ALFA_INVENTORY_AUDIT_WRITEOFF_DONE', $label, (string) ($moves[0][9] ?? ''), 1),
        [[-1.0, 'adjust', 'stock_writeoff', $item, $reason, $superId, true, 'write_off', $superId]],
    ]);
    check('H16 …its record stays, at zero, and its own stock figure follows; the product\'s figures do not move', [
        $held(itemId: $item, combinationId: $archived), $figures(itemId: $item, combinationId: $archived)[0], $figures(itemId: $item, combinationId: null),
    ], [0.0, 0.0, $parent]);

    // (b) A plain product sold once and archived; then the sold unit comes back.
    $product = $fx->item(columns: []);
    $fx->receive(itemId: $product, combinationId: null, quantity: 1.0);
    $bought = $fx->order(lines: [['item_id' => $product, 'combination_id' => null, 'quantity' => 1]]);
    $fulfil(orderId: $bought['order_id']);
    $fx->archiveItem(itemId: $product);
    $returnLine(itemId: $product, combinationId: null, lineId: $bought['line_ids'][0], quantity: 1.0);

    check('H16 staged: the product is archived and holds the returned unit on its own record', [
        $itemState(itemId: $product), $held(itemId: $product, combinationId: 0), $figures(itemId: $product, combinationId: null),
    ], [CombinationState::ARCHIVED, 1.0, [1.0, 1.0]]);

    $done  = $runTask(task: 'writeOff', body: ['id' => $product, 'combination_id' => 0, 'reason' => $reason]);
    $moves = $writeOffs(itemId: $product, combinationId: 0);

    check('H16 the archived product\'s stock is written off the same way; its record stays at zero and its figures follow', [
        $done['outcome'], $done['type'], $done['message'], $recorded(moves: $moves), $held(itemId: $product, combinationId: 0),
        $figures(itemId: $product, combinationId: null),
    ], [
        'allowed',
        'message',
        Text::sprintf('COM_ALFA_INVENTORY_AUDIT_WRITEOFF_DONE', $pageLabel(itemId: $product, combinationId: 0), (string) ($moves[0][9] ?? ''), 1),
        [[-1.0, 'adjust', 'stock_writeoff', $product, $reason, $superId, true, 'write_off', $superId]],
        0.0,
        [0.0, 0.0],
    ]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H17', 'a recorded resolution is corrected, before stock has moved on it, by a new one that keeps it; afterwards it cannot be', static function () use (
    $fx, $pin, $shop, $fulfil, $runTask, $resolutionsOf, $effectiveOf, $resolutionRowMd5, $lineRowMd5, $lineMoves, $held, $reasonFor,
    $defaultEnabled,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    $item   = $fx->item(columns: []);
    $gone   = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $first  = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $second = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $fx->receive(itemId: $item, combinationId: $first, quantity: 5.0);
    $fx->receive(itemId: $item, combinationId: $second, quantity: 5.0);

    $vanished = $fx->vanishedCombinationLine(itemId: $item, combinationId: $gone, quantity: 2, deducted: 0.0);
    [$orderId, $lineId] = [$vanished['order_id'], $vanished['line_id']];
    $fingerprint = $lineRowMd5(lineId: $lineId);

    /** Bind the line to a combination on the audit page, naming the resolution it corrects (none for the first). */
    $bind = static fn (int $combinationId, ?int $supersedes, string $why): array => $runTask(task: 'resolveLine', body: [
        'line_id'        => $lineId,
        'action'         => InventoryService::RESOLVE_BIND_UNIT,
        'combination_id' => $combinationId,
        'supersedes'     => $supersedes ?? 0,
        'reason'         => $reasonFor(arm: $why),
    ]);

    $bound    = $bind(combinationId: $first, supersedes: null, why: 'H17 sold as the first');
    $original = (int) ($resolutionsOf(lineId: $lineId)[0][0] ?? 0);

    check('H17 the first resolution binds the line to the first combination: revision 1, correcting nothing, the effective one', [
        $bound['outcome'], $bound['type'], $resolutionsOf(lineId: $lineId), $effectiveOf(lineId: $lineId),
    ], ['allowed', 'message', [[$original, 1, null, $first]], [$original]]);

    $kept       = $resolutionRowMd5(resolutionId: $original);
    $corrected  = $bind(combinationId: $second, supersedes: $original, why: 'H17 it was the second after all');
    $rows       = $resolutionsOf(lineId: $lineId);
    $correction = (int) ($rows[1][0] ?? 0);

    check('H17 a correction before any stock moved records a second resolution that supersedes the first and is the effective one', [
        $corrected['outcome'], $corrected['type'], $corrected['message'], $rows, $effectiveOf(lineId: $lineId),
    ], [
        'allowed',
        'message',
        Text::sprintf('COM_ALFA_INVENTORY_LINE_RESOLVE_CORRECTED', $lineId, Text::sprintf('COM_ALFA_INVENTORY_LINE_UNIT_COMBINATION', $second, $item)),
        [[$original, 1, null, $first], [$correction, 2, $original, $second]],
        [$correction],
    ]);
    check('H17 …the first resolution is kept byte for byte, and the order line is not rewritten', [
        $resolutionRowMd5(resolutionId: $original) === $kept, $lineRowMd5(lineId: $lineId) === $fingerprint,
    ], [true, true]);

    $stale = $bind(combinationId: $first, supersedes: $original, why: 'H17 back to the first');
    check('H17 a correction naming a resolution that is no longer the effective one is refused; nothing is written', [
        $stale['type'], $stale['message'], $resolutionsOf(lineId: $lineId), $effectiveOf(lineId: $lineId),
    ], [
        'error',
        Text::sprintf('COM_ALFA_INVENTORY_LINE_RESOLVE_REFUSED', $lineId, Text::_('COM_ALFA_INVENTORY_LINE_RESOLVE_REFUSED_RESOLUTION_CHANGED')),
        $rows,
        [$correction],
    ]);

    $fulfil(orderId: $orderId);
    check('H17 fulfilment deducts the line on the effective resolution\'s combination', [
        $lineMoves(lineId: $lineId), $held(itemId: $item, combinationId: $second), $held(itemId: $item, combinationId: $first),
    ], [[[-2.0, 'deduct', $second, 'order']], 3.0, 5.0]);

    $late = $bind(combinationId: $first, supersedes: $correction, why: 'H17 after it shipped');
    check('H17 once stock has moved for the line on it, a correction is refused; the line keeps exactly one effective resolution', [
        $late['type'], $late['message'], $resolutionsOf(lineId: $lineId), $effectiveOf(lineId: $lineId),
    ], [
        'error',
        Text::sprintf('COM_ALFA_INVENTORY_LINE_RESOLVE_REFUSED', $lineId, Text::_('COM_ALFA_INVENTORY_LINE_RESOLVE_REFUSED_RESOLUTION_CONSUMED')),
        $rows,
        [$correction],
    ]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H18', 'a line whose whole product no longer exists stays refused: never settled without stock, never recorded against another product', static function () use (
    $fx, $pin, $shop, $fulfil, $cancel, $runTask, $threw, $short, $refusedLines, $ledger, $held, $lineMoves, $placement, $figures,
    $audit, $reasonFor, $defaultEnabled, $db, $p,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    // Products that still exist: one holding 5 of its own, one whose combination holds 5.
    $kept = $fx->item(columns: []);
    $fx->receive(itemId: $kept, combinationId: null, quantity: 5.0);
    $other            = $fx->item(columns: []);
    $otherCombination = $fx->combination(itemId: $other, columns: ['state' => 1]);
    $fx->receive(itemId: $other, combinationId: $otherCombination, quantity: 5.0);

    // The product that goes, holding 3: one order still to ship 2 of it next to a unit of
    // the kept product, and one order that shipped 1 of it.
    $destroyed = $fx->item(columns: []);
    $fx->receive(itemId: $destroyed, combinationId: null, quantity: 3.0);
    $sale = $fx->order(lines: [
        ['item_id' => $destroyed, 'combination_id' => null, 'quantity' => 2],
        ['item_id' => $kept, 'combination_id' => null, 'quantity' => 1],
    ]);
    $saleLine = $sale['line_ids'][0];
    $shipped  = $fx->order(lines: [['item_id' => $destroyed, 'combination_id' => null, 'quantity' => 1]]);
    $fulfil(orderId: $shipped['order_id']);

    // A product that tracks no stock, sold once (so no stock claim), and its twin, which stays.
    $untracked = $fx->item(columns: ['manage_stock' => 0]);
    $twin      = $fx->item(columns: ['manage_stock' => 0]);
    $noClaim   = $fx->order(lines: [['item_id' => $untracked, 'combination_id' => null, 'quantity' => 1]]);
    $twinSale  = $fx->order(lines: [['item_id' => $twin, 'combination_id' => null, 'quantity' => 1]]);
    [$noClaimLine, $twinLine] = [$noClaim['line_ids'][0], $twinSale['line_ids'][0]];

    $fx->dropItemRow(itemId: $destroyed);
    $fx->dropItemRow(itemId: $untracked);

    check('H18 staged: both product rows are gone while their order lines and stock history stay; the sale was placed as a stock claim, the untracked sales as none', [
        $figures(itemId: $destroyed, combinationId: null),
        $figures(itemId: $untracked, combinationId: null),
        $held(itemId: $destroyed, combinationId: 0),
        [$placement(lineId: $saleLine), $placement(lineId: $noClaimLine), $placement(lineId: $twinLine)],
    ], [['gone'], ['gone'], 2.0, [[$destroyed, 0, 1], [$untracked, 0, 0], [$twin, 0, 0]]]);

    $gone   = static fn (int $lineId, int $itemId): array => [[$lineId, $itemId, 0, InventoryLineUnresolvedException::REASON_IDENTITY_GONE]];
    $before = [$ledger(itemId: $destroyed), $ledger(itemId: $kept)];

    $refusal = $threw(call: fn () => $fulfil(orderId: $sale['order_id']));
    check('H18 its fulfilment is refused whole, naming the line and the product it was sold as; the other product\'s line does not move', [
        $short(failure: $refusal), $refusedLines(failure: $refusal), [$ledger(itemId: $destroyed), $ledger(itemId: $kept)] === $before, $held(itemId: $kept, combinationId: 0),
    ], ['InventoryLineUnresolvedException', $gone(lineId: $saleLine, itemId: $destroyed), true, 5.0]);

    $refusal = $threw(call: fn () => $fulfil(orderId: $noClaim['order_id']));
    $settled = $fulfil(orderId: $twinSale['order_id']);
    check('H18 a line that was no stock claim is not settled without stock either: refused the same way, while its twin on a product that still exists is fulfilled deducting nothing', [
        $short(failure: $refusal), $refusedLines(failure: $refusal), $lineMoves(lineId: $noClaimLine),
        (float) ($settled['deducted_quantity'] ?? -1), $lineMoves(lineId: $twinLine),
    ], ['InventoryLineUnresolvedException', $gone(lineId: $noClaimLine, itemId: $untracked), [], 0.0, []]);

    $before  = $ledger(itemId: $destroyed);
    $refusal = $threw(call: fn () => $cancel(orderId: $shipped['order_id']));
    check('H18 the cancellation that has to bring the shipped unit back is refused, naming the line; nothing moved', [
        $short(failure: $refusal), $refusedLines(failure: $refusal), $ledger(itemId: $destroyed) === $before,
    ], ['InventoryLineUnresolvedException', $gone(lineId: $shipped['line_ids'][0], itemId: $destroyed), true]);

    // The Inventory audit page: neither the product itself nor another product's combination.
    $recorded = static fn (): array => [
        (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_inventory_line_resolutions` WHERE order_item_id = {$saleLine}")->loadResult(),
        (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_inventory_operations` WHERE command = 'resolve_line' AND source_type = 'order_item' AND source_id = {$saleLine}",
        )->loadResult(),
    ];
    $reason      = $reasonFor(arm: 'H18 the product was deleted');
    $refusedText = Text::sprintf('COM_ALFA_INVENTORY_LINE_RESOLVE_REFUSED', $saleLine, Text::_('COM_ALFA_INVENTORY_LINE_RESOLVE_REFUSED_ITEM_GONE'));
    $others      = [$ledger(itemId: $other), $ledger(itemId: $kept)];
    $asParent    = $runTask(task: 'resolveLine', body: ['line_id' => $saleLine, 'action' => InventoryService::RESOLVE_HISTORICAL_PARENT, 'reason' => $reason]);
    $asOther     = $runTask(task: 'resolveLine', body: [
        'line_id'        => $saleLine,
        'action'         => InventoryService::RESOLVE_BIND_UNIT,
        'combination_id' => $otherCombination,
        'reason'         => $reason,
    ]);

    check('H18 on the audit page neither the product itself nor another product\'s combination holding stock can be recorded for it: both refused, nothing written', [
        [$asParent['outcome'], $asParent['type'], $asParent['message']],
        [$asOther['outcome'], $asOther['type'], $asOther['message']],
        $recorded(),
        [$ledger(itemId: $other), $ledger(itemId: $kept)] === $others,
    ], [['allowed', 'error', $refusedText], ['allowed', 'error', $refusedText], [0, 0], true]);

    $finding = null;

    foreach ($audit(itemIds: [$destroyed])['findings'][InventoryIntegrityReader::CATEGORY_UNRESOLVED_LINE] ?? [] as $candidate) {
        if ((string) $candidate['key'] === "unresolved_line|{$destroyed}|0|L{$saleLine}|line") {
            $finding = $candidate;
        }
    }

    check('H18 the audit keeps reporting the line as unresolved: its product no longer exists, and nothing is offered to record it against', $finding === null ? null : [
        (string) $finding['detail']['reason'], $finding['detail']['candidates'], (bool) $finding['detail']['parent'],
    ], ['item_gone', [], false]);

    // The order's stock claim, as a completed status queues it.
    try {
        $status = $fx->orderStatusKind(orderId: $sale['order_id'], kind: 'completed');
    } catch (\RuntimeException $e) {
        skip('H18: ' . $e->getMessage());

        return;
    }

    if (StockPolicy::claimFor(statusId: $status) !== StockPolicy::CLAIM_PHYSICAL) {
        skip('H18: the first completed order status of this shop does not deduct stock');

        return;
    }

    $obligation = static fn () => $db->setQuery(
        "SELECT status, attempts FROM `{$p}alfa_inventory_effect_outbox` WHERE source_type = 'order_claim' AND source_id = {$sale['order_id']}",
    )->loadRow();
    $before = [$ledger(itemId: $destroyed), $ledger(itemId: $kept)];

    InventoryEffectOutbox::enqueue(sourceType: 'order_claim', sourceId: $sale['order_id'], orderId: $sale['order_id'], payload: (string) $status, restate: true);
    $first   = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $sale['order_id'], onlySourceType: 'order_claim');
    $settled = $obligation();

    check('H18 the order\'s queued stock claim is refused, not applied, and nothing moved', [
        (int) $first['refused'], (int) $first['applied'], (string) ($settled[0] ?? ''), [$ledger(itemId: $destroyed), $ledger(itemId: $kept)] === $before,
    ], [1, 0, 'refused', true]);

    $again = $runTask(task: 'resolveLine', body: ['line_id' => $saleLine, 'action' => InventoryService::RESOLVE_HISTORICAL_PARENT, 'reason' => $reason]);
    $retry = InventoryEffectOutbox::drain(limit: 1, onlySourceId: $sale['order_id'], onlySourceType: 'order_claim');

    check('H18 nothing queues it again: the page refuses once more, and a retry does not take it; nothing moved', [
        $again['message'], $recorded(), (int) $retry['claimed'], $obligation(), [$ledger(itemId: $destroyed), $ledger(itemId: $kept)] === $before,
    ], [$refusedText, [0, 0], 0, $settled, true]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H19', 'a line on a vanished combination whose stock already moved there is never bound elsewhere: its history stays where it happened and its stock operations stay refused', static function () use (
    $fx, $pin, $shop, $generate, $combinationIdsOf, $fulfil, $cancel, $returnLine, $runTask, $threw, $short, $refusedLines, $ledger, $held,
    $lineMoves, $movesOn, $resolutionsOf, $audit, $keysOf, $reasonFor, $defaultEnabled,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    $category = $fx->category(state: 0);
    $field    = $fx->choiceField(values: ['H19 a'], categoryId: $category);
    $fieldId  = (int) $field['field_id'];
    $value    = (int) $field['values']['H19 a'];
    $item     = $fx->item(columns: ['id_category_default' => $category]);

    $generate(itemId: $item, fieldId: $fieldId, valueIds: [$value]);
    [$original] = $combinationIdsOf(itemId: $item);

    // One order, two lines sold as that combination: the first shipped its 2 before the
    // combination's row went, the second (1) has moved nothing.
    $vanished = $fx->vanishedCombinationLine(
        itemId: $item,
        combinationId: $original,
        quantity: 2,
        deducted: 2.0,
        otherLines: [['item_id' => $item, 'combination_id' => $original, 'quantity' => 1]],
    );
    [$orderId, $shippedLine, $pendingLine] = [$vanished['order_id'], $vanished['line_id'], $vanished['other_line_ids'][0]];

    // The same combination generated again: a new row, which holds 5.
    check('H19 generating the same combination again creates a new row', $generate(itemId: $item, fieldId: $fieldId, valueIds: [$value]), 1);
    [$regenerated] = $combinationIdsOf(itemId: $item);
    $fx->receive(itemId: $item, combinationId: $regenerated, quantity: 5.0);

    check('H19 staged: the new row is another identity; the shipped line\'s 2 left the vanished combination, whose record is at zero; the other line moved nothing', [
        $regenerated !== $original, $lineMoves(lineId: $shippedLine), $lineMoves(lineId: $pendingLine), $held(itemId: $item, combinationId: $original),
    ], [true, [[-2.0, 'deduct', $original, 'order']], [], 0.0]);

    $history = $movesOn(itemId: $item, combinationId: $original);
    $before  = $ledger(itemId: $item);
    $reason  = $reasonFor(arm: 'H19 the new row is the same variant');

    /** Record a resolution of one line on the audit page. */
    $resolve = static fn (int $lineId, string $action): array => $runTask(task: 'resolveLine', body: [
        'line_id'        => $lineId,
        'action'         => $action,
        'combination_id' => $regenerated,
        'reason'         => $reason,
    ]);

    $asNewRow    = $resolve(lineId: $shippedLine, action: InventoryService::RESOLVE_BIND_UNIT);
    $asParent    = $resolve(lineId: $shippedLine, action: InventoryService::RESOLVE_HISTORICAL_PARENT);
    $refusedText = Text::sprintf('COM_ALFA_INVENTORY_LINE_RESOLVE_REFUSED', $shippedLine, Text::_('COM_ALFA_INVENTORY_LINE_RESOLVE_REFUSED_HISTORY_ON_ORIGINAL'));

    check('H19 the line that shipped from the vanished combination is recorded neither against the same combination generated again nor against the product itself: both refused, nothing written', [
        [$asNewRow['outcome'], $asNewRow['type'], $asNewRow['message']],
        [$asParent['outcome'], $asParent['type'], $asParent['message']],
        $resolutionsOf(lineId: $shippedLine),
        $ledger(itemId: $item) === $before,
    ], [['allowed', 'error', $refusedText], ['allowed', 'error', $refusedText], [], true]);

    $bound = $resolve(lineId: $pendingLine, action: InventoryService::RESOLVE_BIND_UNIT);
    check('H19 …while the order\'s other line, sold as the same combination with nothing moved on it, is bound to the new row', [
        $bound['outcome'],
        $bound['type'],
        $bound['message'],
        array_map(static fn (array $row): array => \array_slice($row, 1), $resolutionsOf(lineId: $pendingLine)),
        $ledger(itemId: $item) === $before,
    ], [
        'allowed',
        'message',
        Text::sprintf('COM_ALFA_INVENTORY_LINE_RESOLVE_DONE', $pendingLine, Text::sprintf('COM_ALFA_INVENTORY_LINE_UNIT_COMBINATION', $regenerated, $item)),
        [[1, null, $regenerated]],
        true,
    ]);

    $fulfil(orderId: $orderId);
    check('H19 fulfilment deducts the bound line on the new row; the shipped line\'s history stays on the combination it happened on and is copied nowhere', [
        $lineMoves(lineId: $pendingLine), $lineMoves(lineId: $shippedLine), $movesOn(itemId: $item, combinationId: $original) === $history,
        $held(itemId: $item, combinationId: $regenerated),
    ], [[[-1.0, 'deduct', $regenerated, 'order']], [[-2.0, 'deduct', $original, 'order']], true, 4.0]);

    $before    = $ledger(itemId: $item);
    $returned  = $threw(call: fn () => $returnLine(itemId: $item, combinationId: $original, lineId: $shippedLine, quantity: 1.0));
    $cancelled = $threw(call: fn () => $cancel(orderId: $orderId));
    $unbound   = [[$shippedLine, $item, $original, InventoryLineUnresolvedException::REASON_IDENTITY_GONE]];

    check('H19 its stock operations stay refused: a return of the shipped line and the order\'s cancellation are refused naming it; nothing moved, not even the bound line\'s unit', [
        [$short(failure: $returned), $refusedLines(failure: $returned)],
        [$short(failure: $cancelled), $refusedLines(failure: $cancelled)],
        $ledger(itemId: $item) === $before,
        $held(itemId: $item, combinationId: $regenerated),
    ], [['InventoryLineUnresolvedException', $unbound], ['InventoryLineUnresolvedException', $unbound], true, 4.0]);

    $report = $audit(itemIds: [$item]);
    check('H19 the audit keeps reporting the shipped line as unresolved, and the other as resolved', [
        $keysOf(report: $report, category: InventoryIntegrityReader::CATEGORY_UNRESOLVED_LINE, itemId: $item),
        $keysOf(report: $report, category: InventoryIntegrityReader::CLASSIFICATION_RESOLVED_LINE, itemId: $item),
    ], [["unresolved_line|{$item}|{$original}|L{$shippedLine}|line"], ["resolved_line|{$item}|{$original}|L{$pendingLine}|line"]]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm(id: 'H20', title: 'a return settles the delivery it brought back: an open order never keeps returned stock, and a re-shipment is a new claim that answers to the stock floor, is counted against removing its combination and is a floor under its stock', body: static function () use (
    $fx, $pin, $shop, $kernel, $fulfil, $returnLine, $saveGrid, $labelOf, $warnings, $stateOf, $held, $ledger, $lineMoves, $movesOn, $threw, $short,
    $openLinesOf, $blockersOf, $audit, $runTask, $writeOffs, $pageLabel, $reasonFor, $superId, $defaultLocation, $defaultEnabled, $db, $p,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    // (a) Two units sold as a combination on an order that stays open and shipped; the
    // combination then deleted, which archives it for its order history; both units
    // returned onto it.
    $item = $fx->item(columns: []);
    $sold = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $kept = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $fx->receive(itemId: $item, combinationId: $sold, quantity: 2.0);
    $fx->receive(itemId: $item, combinationId: $kept, quantity: 5.0);
    $sale   = $fx->order(lines: [['item_id' => $item, 'combination_id' => $sold, 'quantity' => 2]]);
    $lineId = $sale['line_ids'][0];

    try {
        $open = $fx->orderStatusKind(orderId: $sale['order_id'], kind: 'open');
    } catch (\RuntimeException $e) {
        skip('H20: ' . $e->getMessage());

        return;
    }

    $fulfil(orderId: $sale['order_id']);
    $saveGrid(itemId: $item, posted: [$sold, $kept], default: $kept, deleted: [$sold]);
    $returnLine(itemId: $item, combinationId: $sold, lineId: $lineId, quantity: 2.0);

    /** The order as its row stands: [state, status]. */
    $orderState = static fn (int $orderId): array => array_map('intval', (array) $db->setQuery(
        "SELECT state, id_order_status FROM `{$p}alfa_orders` WHERE id = {$orderId}",
    )->loadRow());

    check('H20 staged: the order is open; its line shipped both units from the combination, which was then archived and took both back', [
        $orderState(orderId: $sale['order_id']), $stateOf(combinationId: $sold), $lineMoves(lineId: $lineId), $held(itemId: $item, combinationId: $sold),
    ], [[1, $open], CombinationState::ARCHIVED, [[-2.0, 'deduct', $sold, 'order'], [2.0, 'restore', $sold, 'return']], 2.0]);

    $finding = null;

    foreach ($audit(itemIds: [$item])['findings'][InventoryIntegrityReader::CATEGORY_ARCHIVED_STOCK] ?? [] as $candidate) {
        if ((string) $candidate['key'] === "archived_stock|{$item}|{$sold}|{$defaultLocation}|combination") {
            $finding = $candidate;
        }
    }

    check('H20 the open order keeps none of it: no line relies on the combination in the shared open-line reader, the kernel or the audit; only its 2 on hand hold it', [
        $openLinesOf(itemId: $item),
        $blockersOf(itemId: $item, combinationIds: [$sold]),
        $finding === null ? 'no archived stock finding' : $finding['detail']['open_lines'],
    ], [[], [[$sold, 1, 2.0, 0.0, 0, 0, []]], []]);

    $reason = $reasonFor(arm: 'H20 came back while its order was open');
    $done   = $runTask(task: 'writeOff', body: ['id' => $item, 'combination_id' => $sold, 'reason' => $reason]);
    $moves  = $writeOffs(itemId: $item, combinationId: $sold);

    check('H20 while the order is still open the write-off on the Inventory audit page goes through: one adjustment of -2 under the reason and the operator; the record stays, at zero', [
        $done['outcome'],
        $done['type'],
        $done['message'],
        array_map(static fn (array $move): array => \array_slice($move, 0, 9), $moves),
        $held(itemId: $item, combinationId: $sold),
        $orderState(orderId: $sale['order_id']),
    ], [
        'allowed',
        'message',
        Text::sprintf('COM_ALFA_INVENTORY_AUDIT_WRITEOFF_DONE', $pageLabel(itemId: $item, combinationId: $sold), (string) ($moves[0][9] ?? ''), 1),
        [[-2.0, 'adjust', 'stock_writeoff', $item, $reason, $superId, true, 'write_off', $superId]],
        0.0,
        [1, $open],
    ]);

    // Shipping the returned quantity again: a delivery note's stock effect on the line.
    $before = $ledger(itemId: $item);
    $reship = $threw(call: fn () => $kernel->commitReservation(
        request: new CommitmentRequest(
            sourceType: InventoryService::SOURCE_DOCUMENT,
            sourceId: 2000000000 + random_int(0, 99999) * 10 + 7,
            lines: [[
                'item_id'        => $item,
                'combination_id' => $sold,
                'quantity'       => 2.0,
                'ordered'        => 2.0,
                'line_id'        => $lineId,
                'mode'           => 'increment',
            ]],
        ),
        context: $fx->context(),
    ));

    check('H20 sending the returned quantity out again by a delivery note is refused by the stock floor, which the archived combination no longer meets; nothing moved', [
        $short(failure: $reship), $reship !== null && str_contains($reship->getMessage(), 'holds for order history'), $ledger(itemId: $item) === $before,
    ], ['RuntimeException', true, true]);

    // (b) A product that stays current: two combinations each sold 2 on one open order,
    // shipped and returned; a third keeps the product's combinations.
    $product = $fx->item(columns: []);
    $free    = $fx->combination(itemId: $product, columns: ['state' => 1]);
    $claimed = $fx->combination(itemId: $product, columns: ['state' => 1]);
    $spare   = $fx->combination(itemId: $product, columns: ['state' => 1]);
    $fx->receive(itemId: $product, combinationId: $free, quantity: 2.0);
    $fx->receive(itemId: $product, combinationId: $claimed, quantity: 2.0);
    $order = $fx->order(lines: [
        ['item_id' => $product, 'combination_id' => $free, 'quantity' => 2],
        ['item_id' => $product, 'combination_id' => $claimed, 'quantity' => 2],
    ]);
    [$freeLine, $claimedLine] = $order['line_ids'];
    $fx->orderStatusKind(orderId: $order['order_id'], kind: 'open');
    $fulfil(orderId: $order['order_id']);
    $returnLine(itemId: $product, combinationId: $free, lineId: $freeLine, quantity: 2.0);
    $returnLine(itemId: $product, combinationId: $claimed, lineId: $claimedLine, quantity: 2.0);

    check('H20 staged: both returned units are back on each combination and no open line relies on either; only their stock holds them', [
        $held(itemId: $product, combinationId: $free),
        $held(itemId: $product, combinationId: $claimed),
        $openLinesOf(itemId: $product),
        $blockersOf(itemId: $product, combinationIds: [$free, $claimed]),
    ], [2.0, 2.0, [], [[$free, 1, 2.0, 0.0, 0, 0, []], [$claimed, 1, 2.0, 0.0, 0, 0, []]]]);

    // The second line's customer is sent a replacement: an explicit claim, reserved for the line.
    $reserved = $kernel->reserve(
        lines: [['item_id' => $product, 'combination_id' => $claimed, 'quantity' => 2, 'line_id' => $claimedLine]],
        sourceType: 'order',
        sourceId: $order['order_id'],
        context: $fx->context(),
        additive: true,
    );

    check('H20 the replacement is reserved for the line: a claim the combination carries, while the open order still infers none', [
        (int) $reserved['reserved'], $openLinesOf(itemId: $product), $blockersOf(itemId: $product, combinationIds: [$claimed]),
    ], [1, [], [[$claimed, 1, 2.0, 2.0, 1, 0, []]]]);

    // The first combination's returned units are ordinary stock: the operator takes them off.
    $fx->adjust(itemId: $product, combinationId: $free, quantityDelta: -2.0);
    $freeLabel = $labelOf(itemId: $product, combinationId: $free);
    $warnings();
    $freeRemoval = $threw(call: fn () => $saveGrid(itemId: $product, posted: [$free, $claimed, $spare], default: $spare, deleted: [$free]));

    check('H20 returned stock the open order no longer claims goes like any other: once taken off, its combination is deleted, archived for its order history although that order is open', [
        $freeRemoval?->getMessage(), $stateOf(combinationId: $free), $warnings(),
    ], [null, CombinationState::ARCHIVED, [Text::sprintf('COM_ALFA_COMBI_ARCHIVED_ORDER_HISTORY', $freeLabel, 1)]]);

    $claimedLabel = $labelOf(itemId: $product, combinationId: $claimed);
    $before       = $ledger(itemId: $product);

    // Its 2 on hand refuse the removal on their own; what this shows is that the replacement's
    // reservation is counted in the refusal beside them.
    check('H20 removing the combination that carries the replacement is refused, and the refusal counts the replacement\'s claim (2 reserved, 1 open reservation) beside its stock record; it stays and nothing moved', [
        $threw(call: fn () => $saveGrid(itemId: $product, posted: [$claimed, $spare], default: $spare, deleted: [$claimed]))?->getMessage(),
        $stateOf(combinationId: $claimed),
        $ledger(itemId: $product) === $before,
    ], [
        Text::sprintf('COM_ALFA_COMBI_DELETE_STOCK_HELD', $claimedLabel, 1, InventoryAvailabilityService::formatQuantity(value: 2.0), 1, 0),
        1,
        true,
    ]);

    // The replacement's reservation is a floor under the combination's stock like any other: once
    // 3 more are booked onto it (5 on hand, 2 reserved), a Studio figure of 1 is refused in the
    // floor sentence, by the save's plan before anything is written and by the stock breakdown
    // itself, while a figure of exactly 2 applies.
    $fx->receive(itemId: $product, combinationId: $claimed, quantity: 3.0);
    // The location is named by its title as stored, or by its id when the title is blank.
    $locationTitle = (string) $db->setQuery(query: "SELECT title FROM `{$p}alfa_inventory_locations` WHERE id = {$defaultLocation}")->loadResult();
    $floor         = htmlspecialchars(
        string: Text::sprintf(
            'COM_ALFA_INVENTORY_RESERVED_FLOOR_REFUSED',
            InventoryUnitException::labelFor(itemId: $product, combinationId: $claimed),
            trim($locationTitle) !== '' ? $locationTitle : '#' . $defaultLocation,
            InventoryAvailabilityService::formatQuantity(value: 2.0),
            InventoryAvailabilityService::formatQuantity(value: 2.0),
            InventoryAvailabilityService::formatQuantity(value: 5.0),
            InventoryAvailabilityService::formatQuantity(value: 1.0),
        ),
        flags: ENT_QUOTES,
        encoding: 'UTF-8',
    );
    $before  = $ledger(itemId: $product);
    $plan    = ItemFieldsAdminHelper::studioStockPlan(
        itemId: $product,
        combinationId: $claimed,
        row: [],
        postedStock: [$defaultLocation => '1'],
        postedBaseline: [$defaultLocation => '5'],
        postedOpening: [],
    );
    $applied = $threw(call: fn () => ItemFieldsAdminHelper::applyCombinationLocationStock(
        itemId: $product,
        combinationId: $claimed,
        posted: [$defaultLocation => '1'],
        baseline: [$defaultLocation => '5'],
    ));

    check(label: 'H20 a Studio figure of 1 on the combination holding 5, with the replacement\'s 2 reserved there, is refused in the translated floor sentence (2 reserved, at least 2, 5 now, 1 asked), before the save and when applied; nothing moved', got: [
        $plan['refusals'],
        $applied?->getMessage(),
        $ledger(itemId: $product) === $before,
        $held(itemId: $product, combinationId: $claimed),
        str_contains(haystack: $floor, needle: 'COM_ALFA_'),
    ], want: [[$floor], $floor, true, 5.0, false]);

    $moves = \count($movesOn(itemId: $product, combinationId: $claimed));
    $down  = ItemFieldsAdminHelper::applyCombinationLocationStock(
        itemId: $product,
        combinationId: $claimed,
        posted: [$defaultLocation => '2'],
        baseline: [$defaultLocation => '5'],
    );

    check(label: 'H20 a Studio figure of exactly 2 applies by one adjustment of -3, and the replacement\'s claim stands on the 2 left', got: [
        $down,
        $held(itemId: $product, combinationId: $claimed),
        \array_slice($movesOn(itemId: $product, combinationId: $claimed), $moves),
        $blockersOf(itemId: $product, combinationIds: [$claimed]),
    ], want: [[], 2.0, [[-3.0, 'adjust']], [[$claimed, 1, 2.0, 2.0, 1, 0, []]]]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm('H21', 'an archived product is frozen until it is restored to the active catalogue; the restore runs the inventory checks, rewrites no history, and leaves an ordinary product', static function () use (
    $fx, $pin, $shop, $published, $kernel, $operator, $generate, $combinationIdsOf, $publishItems, $restoreTask, $runTask, $itemState, $archiveCommands,
    $stateOf, $held, $ledger, $returnLine, $fulfil, $reasonFor, $historyOf, $pageLabel, $writeOffs, $listed, $salable, $threw, $short, $warnings,
    $superId, $defaultEnabled, $db, $p,
): void {
    if (!$defaultEnabled) {
        return;
    }

    $fx->begin();
    $pin(values: $shop(overrides: []));

    $category = $fx->category(state: 0);
    $field    = $fx->choiceField(values: ['H21 sold', 'H21 new'], categoryId: $category);
    $fieldId  = (int) $field['field_id'];
    [$soldValue, $newValue] = [(int) $field['values']['H21 sold'], (int) $field['values']['H21 new']];

    // Order history: 2 sold on the product itself before it had its combination (shipped),
    // 1 sold as that combination (shipped), and 1 sold as a combination whose row is gone,
    // recorded as bound to the combination.
    $shape = $fx->legacyParentShape(receive: 2.0, lines: [2], deducted: [2.0], itemColumns: $published(category: $category));
    ['item_id' => $item, 'combination_id' => $variant] = $shape;
    // A price row for every shopper: a product with no price cannot be sold.
    $fx->price(itemId: $item, combinationId: null, value: 10.0);
    $parentLine = $shape['line_ids'][0];
    $fx->linkValues(combinationId: $variant, valueIds: [$soldValue]);

    $fx->receive(itemId: $item, combinationId: $variant, quantity: 1.0);
    $sale = $fx->order(lines: [['item_id' => $item, 'combination_id' => $variant, 'quantity' => 1]]);
    $fulfil(orderId: $sale['order_id']);
    $variantLine = $sale['line_ids'][0];

    $gone     = $fx->combination(itemId: $item, columns: ['state' => 1]);
    $vanished = $fx->vanishedCombinationLine(itemId: $item, combinationId: $gone, quantity: 1, deducted: 0.0);
    $kernel->resolveLine(
        orderItemId: $vanished['line_id'],
        action: InventoryService::RESOLVE_BIND_UNIT,
        resolvedCombinationId: $variant,
        reason: $reasonFor(arm: 'H21 sold as the combination that replaced it'),
        supersedes: null,
        context: $operator,
    );

    // Archived through the Items list, then 1 of the first sale returned onto the product itself.
    $archived = $publishItems(ids: [$item], value: CombinationState::ARCHIVED);
    $returnLine(itemId: $item, combinationId: null, lineId: $parentLine, quantity: 1.0);
    $warnings();

    $lines   = [$parentLine, $variantLine, $vanished['line_id']];
    $history = $historyOf(lineIds: $lines);

    check('H21 staged: archived through the list under one archive operation, its combination still a current row; a return put 1 back on the product itself; its history is three lines, three movements, one resolution and three placement records', [
        $archived['ok'], $archived['error'], $itemState(itemId: $item), $archiveCommands(itemId: $item), $stateOf(combinationId: $variant),
        $held(itemId: $item, combinationId: 0), $held(itemId: $item, combinationId: $variant), $history['counts'],
    ], [true, '', CombinationState::ARCHIVED, ['archive'], 1, 1.0, 0.0, [3, 3, 1, 3]]);

    // ── frozen while archived ──
    $combinations = $combinationIdsOf(itemId: $item);
    $before       = $ledger(itemId: $item);

    check('H21 no combination is generated for it; nothing is written', [
        $threw(call: fn () => $generate(itemId: $item, fieldId: $fieldId, valueIds: [$newValue]))?->getMessage(),
        $combinationIdsOf(itemId: $item) === $combinations,
        $ledger(itemId: $item) === $before,
    ], [Text::_('COM_ALFA_COMBI_GENERATE_ITEM_ARCHIVED'), true, true]);

    $states = [];

    foreach (['publish' => CombinationState::PUBLISHED, 'unpublish' => CombinationState::UNPUBLISHED, 'trash' => -2] as $task => $value) {
        $result = $publishItems(ids: [$item], value: $value);
        $states[$task] = [$result['ok'], $result['error']];
    }

    $warnings();
    $restoreFirst = [false, Text::sprintf('COM_ALFA_ITEM_ARCHIVED_RESTORE_FIRST', (string) $item)];

    check('H21 publishing, unpublishing and trashing it are each refused, naming it; it stays archived and no operation is recorded', [
        $states, $itemState(itemId: $item), $archiveCommands(itemId: $item),
    ], [['publish' => $restoreFirst, 'unpublish' => $restoreFirst, 'trash' => $restoreFirst], CombinationState::ARCHIVED, ['archive']]);

    // The receipt goes to the kernel's adjust() itself, the one way to add stock, so its
    // refusal is the kernel's own exception (the fixtures' receive() reports a refusal as text).
    $receipt = $threw(call: fn () => $fx->adjust(itemId: $item, combinationId: $variant, quantityDelta: 1.0));

    check('H21 nothing is received on it, not even on its current combination: refused as archived; nothing is written', [
        $short(failure: $receipt), $receipt instanceof InventoryUnitException ? $receipt->reason : null, $ledger(itemId: $item) === $before,
    ], ['InventoryUnitException', InventoryUnitException::ITEM_ARCHIVED, true]);

    $refused = $restoreTask(ids: [$item], userId: $superId);

    check('H21 the restore is refused while the product itself holds stock beside its current combination, naming that stock; it stays archived and nothing is written', [
        $refused['outcome'], $refused['messages'], $itemState(itemId: $item), $archiveCommands(itemId: $item), $ledger(itemId: $item) === $before,
    ], [
        'done',
        [['error', Text::sprintf('COM_ALFA_ITEM_RESTORE_STOCK_HELD', $item, 1, InventoryAvailabilityService::formatQuantity(value: 0.0), 0, 0)]],
        CombinationState::ARCHIVED,
        ['archive'],
        true,
    ]);

    // ── the audited write-off, then the restore ──
    $reason = $reasonFor(arm: 'H21 came back after the product was retired');
    $done   = $runTask(task: 'writeOff', body: ['id' => $item, 'combination_id' => 0, 'reason' => $reason]);
    $moves  = $writeOffs(itemId: $item, combinationId: 0);

    check('H21 the product\'s own stock is written off on the Inventory audit page: one adjustment of -1 under the reason and the operator', [
        $done['outcome'], $done['type'], $done['message'], array_map(static fn (array $move): array => \array_slice($move, 0, 9), $moves),
        $held(itemId: $item, combinationId: 0),
    ], [
        'allowed',
        'message',
        Text::sprintf('COM_ALFA_INVENTORY_AUDIT_WRITEOFF_DONE', $pageLabel(itemId: $item, combinationId: 0), (string) ($moves[0][9] ?? ''), 1),
        [[-1.0, 'adjust', 'stock_writeoff', $item, $reason, $superId, true, 'write_off', $superId]],
        0.0,
    ]);

    $cleared  = $ledger(itemId: $item);
    $restored = $restoreTask(ids: [$item], userId: $superId);

    check('H21 then the restore brings it back to the active catalogue, unpublished, under one unarchive operation; no stock moved', [
        $restored['outcome'], $restored['messages'], $itemState(itemId: $item), $archiveCommands(itemId: $item), $ledger(itemId: $item) === $cleared,
    ], [
        'done',
        [['message', Text::sprintf('COM_ALFA_ITEM_RESTORED_TO_CATALOGUE', $item)]],
        CombinationState::UNPUBLISHED,
        ['archive', 'unarchive'],
        true,
    ]);
    check('H21 …and every historical line keeps its identity, movements, resolution and placement record byte for byte', $historyOf(lineIds: $lines), $history);

    // ── an ordinary current product again ──
    $fx->receive(itemId: $item, combinationId: $variant, quantity: 3.0);
    $publishedAgain = $publishItems(ids: [$item], value: CombinationState::PUBLISHED);
    $card           = $listed(ids: [$item])[$item] ?? null;

    check('H21 an ordinary product again: its combination takes stock, it publishes, and it is listed in stock on that combination', [
        $publishedAgain['ok'], $publishedAgain['error'], $itemState(itemId: $item), $salable(card: $card), (int) ($card->variant->activeCombination->id ?? 0),
    ], [true, '', CombinationState::PUBLISHED, true, $variant]);

    $next     = $fx->order(lines: [['item_id' => $item, 'combination_id' => $variant, 'quantity' => 1]]);
    $nextLine = $next['line_ids'][0];
    $reserved = $kernel->reserve(
        lines: [['item_id' => $item, 'combination_id' => $variant, 'quantity' => 1, 'line_id' => $nextLine]],
        sourceType: 'order',
        sourceId: $next['order_id'],
        context: $fx->context(),
    );

    check('H21 …a new order reserves on it, and it takes a new combination; its order history is still unchanged', [
        (int) $reserved['reserved'],
        array_map(
            static fn (object $row): array => [(string) $row->state, (int) $row->combination_id, round((float) $row->quantity, 4)],
            $db->setQuery("SELECT state, combination_id, quantity FROM `{$p}alfa_inventory_reservations` WHERE source_line_id = {$nextLine} ORDER BY id")->loadObjectList() ?: [],
        ),
        $generate(itemId: $item, fieldId: $fieldId, valueIds: [$newValue]),
        $historyOf(lineIds: $lines),
    ], [1, [[InventoryService::STATE_ACTIVE, $variant, 1.0]], 1, $history]);
});

// ═════════════════════════════════════════════════════════════════════════════
$arm(id: 'H22', title: 'a line keeps the stock tracking it was placed with: once that tracking changes a larger quantity is refused, a lower quantity and removal are saved, and the extra quantity is a new line', body: static function () use (
    $fx, $pin, $shop, $app, $placement, $lineMoves, $token, $defaultEnabled, $db, $p, $ownReserving,
): void {
    if (!$defaultEnabled) {
        return;
    }

    // The run's own status, as the order service answers it: published, its stock claim a reservation, a new order
    // may be created into it.
    $reserving = $ownReserving;
    check(label: 'H22 fixture: the run\'s status is published, holds a reservation and takes a new order', got: [
        (int) (AlfaHelper::getOrderStatuses()[$reserving]->state ?? 0),
        StockPolicy::claimFor(statusId: $reserving),
        Transition::isValidTarget(statusId: $reserving),
        OrderCreator::mayCreateInto(statusId: $reserving),
    ], want: [1, StockPolicy::CLAIM_RESERVATION, true, true]);

    $fx->begin();
    $pin(values: $shop(overrides: []));

    // An order placed through the order service in that status, with one line of a product that
    // tracks nothing, so the order-line editor has an order to add lines to.
    $filler  = $fx->item(columns: ['manage_stock' => 0]);
    $orderId = (int) OrderCreator::create(draft: [
        'source'          => 'admin',
        'id_order_status' => $reserving,
        'customer_name'   => InventoryFixtures::MARKER . ' ' . $token,
        'customer_email'  => $fx->customerEmail(),
        'lines'           => [[
            'id_item'             => $filler,
            'id_combination'      => null,
            'quantity'            => 1,
            'name'                => json_encode(value: ['en-GB' => InventoryFixtures::MARKER . ' ' . $token . ' H22 order']),
            'total_price_tax_excl' => 0.0,
            'total_price_tax_incl' => 0.0,
        ]],
    ])->orderId;

    // A priced product whose two combinations the editor resolves from their values: the first
    // tracks nothing, the second tracks stock and holds 4.
    $category  = $fx->category(state: 0);
    $dimension = $fx->choiceField(values: ['H22 untracked then', 'H22 tracked then'], categoryId: $category);
    $item      = $fx->item(columns: ['id_category_default' => $category]);
    $untracked = $fx->combination(itemId: $item, columns: ['manage_stock' => 0]);
    $tracked   = $fx->combination(itemId: $item, columns: ['manage_stock' => 1]);
    $fx->linkValues(combinationId: $untracked, valueIds: [(int) $dimension['values']['H22 untracked then']]);
    $fx->linkValues(combinationId: $tracked, valueIds: [(int) $dimension['values']['H22 tracked then']]);
    $fx->price(itemId: $item, combinationId: null, value: 10.0);
    $fx->receive(itemId: $item, combinationId: $tracked, quantity: 4.0);

    /**
     * Save one order line through the order model, as the order's line popup and the REST line
     * verbs do, from a fresh model, and read back what the caller is told.
     *
     * @param array $data id (0 = new), id_order, id_item, quantity; id_combination for a new line.
     *
     * @return array{saved: bool, line: int, error: string}
     */
    $saveLine = static function (array $data) use ($app): array {
        ItemFieldsHelper::clearCache();
        $app->getMessageQueue(clear: true);

        $model = $app->bootComponent(component: 'com_alfa')->getMVCFactory()
            ->createModel(name: 'Order', prefix: 'Administrator', config: ['ignore_request' => true]);
        $saved = (bool) $model->saveOrderItem(data: $data);
        $app->getMessageQueue(clear: true);

        return ['saved' => $saved, 'line' => (int) ($data['id'] ?? 0), 'error' => (string) ($model->getError() ?: '')];
    };

    /** Remove one line of the order through the order model; whether it was removed. */
    $removeLine = static function (int $lineId) use ($app, $orderId): bool {
        $app->getMessageQueue(clear: true);

        $model   = $app->bootComponent(component: 'com_alfa')->getMVCFactory()
            ->createModel(name: 'Order', prefix: 'Administrator', config: ['ignore_request' => true]);
        $removed = (bool) $model->deleteOrderItem(id: $lineId, orderId: $orderId);
        $app->getMessageQueue(clear: true);

        return $removed;
    };

    /** An order line's quantity; null once the line is gone. */
    $lineQuantity = static fn (int $lineId): ?int => ($quantity = $db->setQuery(
        query: "SELECT quantity FROM `{$p}alfa_order_items` WHERE id = {$lineId}",
    )->loadResult()) === null ? null : (int) $quantity;

    /** What an order line still holds reserved, over its active reservations. */
    $lineHold = static fn (int $lineId): float => round((float) $db->setQuery(
        query: "SELECT COALESCE(SUM(quantity - fulfilled_quantity - released_quantity), 0) FROM `{$p}alfa_inventory_reservations`"
        . " WHERE source_line_id = {$lineId} AND state = " . $db->quote(text: InventoryService::STATE_ACTIVE),
    )->loadResult(), 4);

    /** How many reservations were ever taken for an order line, active or not. */
    $lineReservations = static fn (int $lineId): int => (int) $db->setQuery(
        query: "SELECT COUNT(*) FROM `{$p}alfa_inventory_reservations` WHERE source_line_id = {$lineId}",
    )->loadResult();

    /** What the order carries: its lines, their placement records, and what its stock claims hold and moved. */
    $footprint = static function () use ($db, $p, $orderId): array {
        $claims = "source_type = 'order' AND source_id = {$orderId}";

        return [
            'lines'        => (int) $db->setQuery(query: "SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadResult(),
            'placements'   => (int) $db->setQuery(query: "SELECT COUNT(*) FROM `{$p}alfa_inventory_line_provenance` WHERE order_id = {$orderId}")->loadResult(),
            'reservations' => (int) $db->setQuery(query: "SELECT COUNT(*) FROM `{$p}alfa_inventory_reservations` WHERE {$claims}")->loadResult(),
            'held'         => round((float) $db->setQuery(
                query: "SELECT COALESCE(SUM(quantity - fulfilled_quantity - released_quantity), 0) FROM `{$p}alfa_inventory_reservations`"
                . " WHERE {$claims} AND state = " . $db->quote(text: InventoryService::STATE_ACTIVE),
            )->loadResult(), 4),
            'operations'   => (int) $db->setQuery(query: "SELECT COUNT(*) FROM `{$p}alfa_inventory_operations` WHERE {$claims}")->loadResult(),
            'movements'    => (int) $db->setQuery(query: "SELECT COUNT(*) FROM `{$p}alfa_inventory_movements` WHERE {$claims}")->loadResult(),
        ];
    };

    /** The editor's refusal of a larger quantity on a line whose combination no longer tracks stock as it was placed. */
    $placedTracking = static fn (int $combinationId): string => Text::sprintf(
        'COM_ALFA_ORDER_ITEM_REFUSED_PLACED_TRACKING',
        InventoryUnitException::labelFor(itemId: $item, combinationId: $combinationId),
    );

    // A missing string would leave its raw key on both sides of the comparisons below.
    check(label: 'H22 the refusal of a larger quantity is a translated sentence naming the combination', got: [
        str_contains(haystack: $placedTracking(combinationId: $untracked), needle: 'COM_ALFA_'),
        str_contains(
            haystack: $placedTracking(combinationId: $untracked),
            needle: InventoryUnitException::labelFor(itemId: $item, combinationId: $untracked),
        ),
    ], want: [false, true]);

    $first  = $saveLine(data: ['id' => 0, 'id_order' => $orderId, 'id_item' => $item, 'id_combination' => $untracked, 'quantity' => 3]);
    $second = $saveLine(data: ['id' => 0, 'id_order' => $orderId, 'id_item' => $item, 'id_combination' => $tracked, 'quantity' => 2]);
    [$untrackedLine, $trackedLine] = [$first['line'], $second['line']];

    check(label: 'H22 staged: a line of 3 placed while its combination tracked nothing holds nothing; a line of 2 placed as a stock claim holds 2 reserved', got: [
        [$first['saved'], $first['error'], $placement(lineId: $untrackedLine), $lineHold(lineId: $untrackedLine)],
        [$second['saved'], $second['error'], $placement(lineId: $trackedLine), $lineHold(lineId: $trackedLine)],
    ], want: [
        [true, '', [$item, $untracked, 0], 0.0],
        [true, '', [$item, $tracked, 1], 2.0],
    ]);

    // (a) The first combination starts tracking stock (flipped on its row, as the harness models a
    // switch) and is given 4.
    $fx->setManageStock(itemId: $item, combinationId: $untracked, value: 1);
    $fx->receive(itemId: $item, combinationId: $untracked, quantity: 4.0);

    $before = $footprint();
    $raised = $saveLine(data: ['id' => $untrackedLine, 'id_order' => $orderId, 'id_item' => $item, 'quantity' => 4]);

    check(label: 'H22 (a) raising the line placed untracked, now that its combination tracks stock, is refused naming it, and writes nothing', got: [
        $raised['saved'], $raised['error'], $lineQuantity(lineId: $untrackedLine), $placement(lineId: $untrackedLine), $footprint(),
    ], want: [false, $placedTracking(combinationId: $untracked), 3, [$item, $untracked, 0], $before]);

    $extra = $saveLine(data: ['id' => 0, 'id_order' => $orderId, 'id_item' => $item, 'id_combination' => $untracked, 'quantity' => 2]);

    check(label: 'H22 (c) the extra quantity saved as a new line on that combination is placed tracked, with its own reservation of 2; the first line still holds nothing', got: [
        $extra['saved'], $extra['error'], $placement(lineId: $extra['line']), $lineHold(lineId: $extra['line']), $lineHold(lineId: $untrackedLine),
    ], want: [true, '', [$item, $untracked, 1], 2.0, 0.0]);

    $lowered = $saveLine(data: ['id' => $untrackedLine, 'id_order' => $orderId, 'id_item' => $item, 'quantity' => 2]);

    check(label: 'H22 (a) lowering the line placed untracked from 3 to 2 is saved: nothing is reserved or deducted for it, and it stays placed untracked', got: [
        $lowered['saved'],
        $lowered['error'],
        $lineQuantity(lineId: $untrackedLine),
        $lineReservations(lineId: $untrackedLine),
        $lineMoves(lineId: $untrackedLine),
        $placement(lineId: $untrackedLine),
    ], want: [true, '', 2, 0, [], [$item, $untracked, 0]]);

    $moved   = $footprint()['movements'];
    $removed = $removeLine(lineId: $untrackedLine);

    check(label: 'H22 (a) removing it is saved: the line and its placement record are gone, and no stock moved', got: [
        $removed, $lineQuantity(lineId: $untrackedLine), $placement(lineId: $untrackedLine), $lineMoves(lineId: $untrackedLine), $footprint()['movements'],
    ], want: [true, null, null, [], $moved]);

    // (b) The second combination stops tracking stock, flipped on its row with the line's
    // reservation left as it was: a state staged raw, which no ordinary route reaches. The
    // catalogue itself refuses that switch while this open order's line relies on the
    // combination, with or without its reservation, and an order that was cancelled, completed or
    // in the trash when the switch was made is refused the way back into a status that holds
    // reservations while the combination does not track stock. What follows pins what the
    // order-line editor does on an order that stands in the state all the same.
    $fx->setManageStock(itemId: $item, combinationId: $tracked, value: 0);

    $before      = $footprint();
    $raisedClaim = $saveLine(data: ['id' => $trackedLine, 'id_order' => $orderId, 'id_item' => $item, 'quantity' => 3]);

    check(label: 'H22 (b) raising the line placed as a stock claim, now that its combination no longer tracks stock, is refused naming it, and writes nothing', got: [
        $raisedClaim['saved'], $raisedClaim['error'], $lineQuantity(lineId: $trackedLine), $placement(lineId: $trackedLine), $footprint(),
    ], want: [false, $placedTracking(combinationId: $tracked), 2, [$item, $tracked, 1], $before]);

    $loweredClaim = $saveLine(data: ['id' => $trackedLine, 'id_order' => $orderId, 'id_item' => $item, 'quantity' => 1]);

    // Nothing is reserved on a combination that does not track stock: the save reconciles the
    // order's holds, and the reservation the line still carried lets go. The line stays placed
    // as a stock claim.
    check(label: 'H22 (b) lowering it from 2 to 1 is saved and deducts nothing; nothing stays reserved for it on the combination that no longer tracks stock, and it stays placed as a stock claim', got: [
        $loweredClaim['saved'],
        $loweredClaim['error'],
        $lineQuantity(lineId: $trackedLine),
        $lineMoves(lineId: $trackedLine),
        $lineHold(lineId: $trackedLine),
        $placement(lineId: $trackedLine),
    ], want: [true, '', 1, [], 0.0, [$item, $tracked, 1]]);

    $moved        = $footprint()['movements'];
    $orderHeld    = $footprint()['held'];
    $lineHeld     = $lineHold(lineId: $trackedLine);
    $removedClaim = $removeLine(lineId: $trackedLine);

    check(label: 'H22 (b) removing it is saved: the line and its placement record are gone, nothing stays reserved for it, the order\'s held total drops by exactly what the line held so no other hold moves, and no stock moved; the extra line keeps its 2', got: [
        $removedClaim,
        $lineQuantity(lineId: $trackedLine),
        $placement(lineId: $trackedLine),
        $lineHold(lineId: $trackedLine),
        $footprint()['held'],
        $footprint()['movements'],
        $lineHold(lineId: $extra['line']),
    ], want: [true, null, null, 0.0, round($orderHeld - $lineHeld, 4), $moved, 2.0]);

    // The refusal follows the line's own placement, not the combination's history: the extra line
    // was placed as a stock claim on the combination whose tracking changed, and it still tracks
    // stock, so a larger quantity of that line is saved and reserved like any other.
    $moved       = $footprint()['movements'];
    $raisedExtra = $saveLine(data: ['id' => $extra['line'], 'id_order' => $orderId, 'id_item' => $item, 'quantity' => 3]);

    check(label: 'H22 (c) raising the extra line from 2 to 3, placed as a stock claim on the combination that now tracks stock, is saved and reserves 3; it stays placed tracked and no stock moved', got: [
        $raisedExtra['saved'],
        $raisedExtra['error'],
        $lineQuantity(lineId: $extra['line']),
        $lineHold(lineId: $extra['line']),
        $placement(lineId: $extra['line']),
        $footprint()['movements'],
    ], want: [true, '', 3, 3.0, [$item, $untracked, 1], $moved]);

    // The other direction: the second combination no longer tracks stock, so extra quantity saved
    // as a new line on it is placed untracked and reserves nothing, and a larger quantity of that
    // line keeps the tracking it was placed with and is saved like any other.
    $moved          = $footprint()['movements'];
    $extraUntracked = $saveLine(data: ['id' => 0, 'id_order' => $orderId, 'id_item' => $item, 'id_combination' => $tracked, 'quantity' => 1]);

    check(label: 'H22 (c) the extra quantity saved as a new line on the combination that no longer tracks stock is placed untracked: nothing is reserved for it, no stock moved, and the other extra line keeps its 3', got: [
        $extraUntracked['saved'],
        $extraUntracked['error'],
        $placement(lineId: $extraUntracked['line']),
        $lineReservations(lineId: $extraUntracked['line']),
        $footprint()['movements'],
        $lineHold(lineId: $extra['line']),
    ], want: [true, '', [$item, $tracked, 0], 0, $moved, 3.0]);

    $raisedExtraUntracked = $saveLine(data: ['id' => $extraUntracked['line'], 'id_order' => $orderId, 'id_item' => $item, 'quantity' => 2]);

    check(label: 'H22 (c) raising that new line from 1 to 2 is saved: it stays placed untracked, nothing is reserved for it and no stock moved', got: [
        $raisedExtraUntracked['saved'],
        $raisedExtraUntracked['error'],
        $lineQuantity(lineId: $extraUntracked['line']),
        $placement(lineId: $extraUntracked['line']),
        $lineReservations(lineId: $extraUntracked['line']),
        $footprint()['movements'],
    ], want: [true, '', 2, [$item, $tracked, 0], 0, $moved]);
});

// ============================================================================
// Teardown and census, read after every transaction closed
// ============================================================================
echo "\n[census] teardown and residue\n";

$fx->teardown();
$ownCleanup();

check('census. the harness left nothing behind', $fx->residue(), []);
check('census. no cart of this run remains', $ownCarts === [] ? 0 : (int) $db->setQuery(
    "SELECT COUNT(*) FROM `{$p}alfa_cart` WHERE id IN (" . implode(',', array_map('intval', array_keys($ownCarts))) . ')',
)->loadResult(), 0);
check('census. no shop row changed: H22\'s status lived in this process only', ProcessSeam::untouched(), []);
$counted = BackgroundTables::judge(before: $censusBefore, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'census');
check('census. every table holds exactly the rows it held (' . \count($censusBefore) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\n{$pass} passed, {$fail} failed" . ($skip > 0 ? ", {$skip} skipped" : '') . "\n";

exit($fail > 0 ? 1 : 0);
