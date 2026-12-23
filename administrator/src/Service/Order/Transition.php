<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Background\BackgroundWork;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MysqlError;
use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Service\Document\AutoIssuePolicy;
use Alfa\Component\Alfa\Administrator\Service\Download\Entitlements;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryEffectOutbox;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryWords;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderDocuments;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderEntitlements;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStatusEmail;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStatusEvent;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStock;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundFeed;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundTopics;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFiguresStore;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\ParameterType;
use Throwable;
use WeakReference;

/**
 * Transition
 *
 * THE single way an order changes status: the fluent sibling of the
 * PaymentLedger builder (payment = `paymentUpdate($id)->completed()
 * ->save()`, order = `Transition::for($id)->to($statusId)
 * ->save()`). Every caller (admin order edit, the payment-method
 * automation map, gateway plugins, the future subscriptions plugin) goes
 * through here, so the side effects can never diverge between paths.
 *
 * save() runs, in order, inside one window under the order row's lock:
 *   1. guards        - unknown order / same status = no-op; leaving the
 *                      is_cancelled family requires force() (a conscious
 *                      admin act, never automation)
 *   2. target        - must exist and be published; validated here because
 *                      every caller funnels through this method
 *   3. fact gates    - a status may declare requires_paid, answered by the
 *                      live balance; allow_unpaid_exception surfaces the
 *                      exception instead of blocking
 *   4. row update    - id_order_status is written BEFORE any side effect:
 *                      each one reads the order back and would otherwise
 *                      reconcile against the status being left
 *   5. what it owes  - the stock obligation, the timeline records
 *                      ('order.status_changed', and 'order.unpaid_exception'
 *                      when one was allowed), and the singles of the change
 *                      (Tasks): the stock drain, the download entitlements,
 *                      the documents, the status e-mail unless silent(), and
 *                      onOrderStatusChange. All of it commits with the status
 *                      or rolls back with it. Each single only when
 *                      its handler can have work.
 *
 * The singles run once the outermost transaction has committed and Alfa's
 * named locks are released, in that order, each recorded as it ends: at once
 * when save() opened the transaction (before it returns, so the stock getters
 * answer), after the caller's commit when nested (the getters answer null
 * until then; with no stock single they answer "nothing to apply" at once),
 * never after a rollback. A request that dies leaves them to
 * recovery. An e-mail whose outcome is unknown, and onOrderStatusChange, are
 * never run twice automatically: staff decide (Background).
 *
 * @since  2.0.0
 */
class Transition
{
    /**
     * What a save() came to (outcome()): the order moved.
     *
     * @since  2.2.0
     */
    public const OUTCOME_MOVED = 'moved';

    /**
     * What a save() came to: not moved, and asking again would not move it (a refusal that stands, or nothing to move).
     *
     * @since  2.2.0
     */
    public const OUTCOME_UNMOVED = 'unmoved';

    /**
     * What a save() came to: refused because the order row was busy; asking again may move it.
     *
     * @since  2.2.0
     */
    public const OUTCOME_BUSY = 'busy';

    /**
     * What a save() came to: refused because the order was no longer in the status expectStatus() named.
     *
     * @since  2.2.0
     */
    public const OUTCOME_SUPERSEDED = 'superseded';

    /**
     * Order PK.
     */
    protected int $orderId = 0;

    /**
     * Target status id (0 = not set -> save() refuses).
     */
    protected int $toStatusId = 0;

    /**
     * Explicit previous status id, for callers whose order row was already
     * saved with the new status (OrderModel::save()). Null = read from DB.
     */
    protected ?int $fromStatusId = null;

    /**
     * Attribution: acting user id (defaults to the current identity).
     */
    protected ?int $userId = null;

    /**
     * Attribution: acting plugin element (e.g. 'vivawallet'), for automated
     * transitions where "who" is a system, not a person.
     */
    protected string $pluginName = '';

    /**
     * Skip the customer/admin status email.
     */
    protected bool $silent = false;

    /**
     * Skip the customer's status e-mail only; the staff the status tells are still sent theirs.
     *
     * @since  2.2.1
     */
    private bool $silentCustomer = false;

    /**
     * Allow leaving the is_cancelled family (conscious admin act only).
     */
    protected bool $force = false;

    /**
     * Extra human note for the activity log entry.
     */
    protected string $note = '';

    /**
     * The note to the customer: typed by staff for this one change, printed in the status e-mail's note position and
     * kept on the order's history. '' for none. Never the status's own text.
     *
     * @since  3.0.0
     */
    private string $customerNote = '';

    /**
     * Whether staff asked that the customer be e-mailed about this change, whatever the status says. The e-mail is
     * then sent even for a status that does not tell the customer by itself.
     *
     * @since  3.0.0
     */
    private bool $tellCustomer = false;

    /**
     * The status the order must still be in for the move to be made, checked under the order row lock; null for none.
     *
     * @since  2.2.0
     */
    private ?int $expectedStatusId = null;

    /**
     * Whether the last save() was refused because the order was no longer in the expected status.
     *
     * @since  2.2.0
     */
    private bool $refusedSuperseded = false;

    /**
     * Stock adjustment result of the last save() (['action' => ..., 'count'
     * => ...] or null): for callers that surface it to the admin UI.
     */
    protected ?array $stockResult = null;

    /**
     * Why the inventory service refused the last save()'s stock effect, as the
     * operator reads it; null when it was not refused.
     *
     * @since  2.0.0
     */
    private ?string $stockRefusal = null;

    /**
     * Why the last save()'s stock effect waits although no order line needs
     * resolving: the stock it needs is reserved for other claims. The text as the
     * operator reads it; null when the effect does not wait for that.
     *
     * @since  2.0.0
     */
    private ?string $stockReservedFloor = null;

    /**
     * What the last save()'s stock effect failed with when the movement stays
     * owed and a later attempt can apply it; null when it did not fail so.
     *
     * @since  2.0.0
     */
    private ?string $stockFailure = null;

    /**
     * TRUE while save() runs its window a second time after a deadlock.
     *
     * @since  2.0.0
     */
    private bool $retried = false;

    /**
     * Whether the last save() was refused because the database was busy.
     *
     * @since  2.2.0
     */
    private bool $refusedBusy = false;

    /**
     * Why the last save() was refused, for staff ({@see self::refusal()}).
     *
     * @since  3.0.0
     */
    private ?NotificationText $refusal = null;

    /**
     * Whether the last save()'s stock effect was refused by a stock plugin ({@see self::stockRefusedByPlugin()}).
     *
     * @since  3.0.0
     */
    private bool $stockRefusedByPlugin = false;

    /**
     * The shipments the last save() left open when it moved the order into the cancelled family, as staff read it
     * ({@see self::shipmentsLeftOpen()}); null for none.
     *
     * @since  3.0.1
     */
    private ?NotificationText $shipmentsLeftOpen = null;

    /**
     * The transitions waiting for their stock drain's outcome, by the drain's task id: the drain runs as the first
     * single of the change's batch and hands its outcome to the transition that wrote it, when that one still exists.
     *
     * @var array<int, WeakReference<self>>
     *
     * @since  2.1.4
     */
    private static array $awaiting = [];

    /**
     * Builders are created through for().
     */
    private function __construct(int $orderId)
    {
        $this->orderId = $orderId;
    }

    /**
     * Start a transition for an order.
     *
     * @param int $orderId Order PK.
     *
     * @since  2.0.0
     */
    public static function for(int $orderId): self
    {
        return new self($orderId);
    }

    /**
     * Target status.
     *
     * @param int $statusId `#__alfa_orders_statuses` PK.
     *
     * @since  2.0.0
     */
    public function to(int $statusId): self
    {
        $this->toStatusId = $statusId;

        return $this;
    }

    /**
     * Explicit previous status: for callers that already persisted the new
     * one (the admin OrderModel) or that know better than the DB row.
     *
     * @param int $statusId Previous status id.
     *
     * @since  2.0.0
     */
    public function from(int $statusId): self
    {
        $this->fromStatusId = $statusId;

        return $this;
    }

    /**
     * Move only while the order is still in this status: asked under the order row lock, where no other writer can
     * change the answer before the move. An order found in another status is not moved (refusedSuperseded()); for an
     * automation owed by an earlier write, so a late run never moves an order another writer moved meanwhile.
     *
     * @param int $statusId The status the order had when the move was owed.
     *
     * @since  2.2.0
     */
    public function expectStatus(int $statusId): self
    {
        $this->expectedStatusId = $statusId;

        return $this;
    }

    /**
     * Attribute the transition to a user (defaults to the current identity).
     *
     * @param int $userId Joomla user id.
     *
     * @since  2.0.0
     */
    public function byUser(int $userId): self
    {
        $this->userId = $userId;

        return $this;
    }

    /**
     * Attribute the transition to a plugin/automation.
     *
     * @param string $pluginName Plugin element, e.g. 'vivawallet'.
     *
     * @since  2.0.0
     */
    public function byPlugin(string $pluginName): self
    {
        $this->pluginName = $pluginName;

        return $this;
    }

    /**
     * Skip the status email (both customer and admin recipients).
     *
     * @since  2.0.0
     */
    public function silent(): self
    {
        $this->silent = true;

        return $this;
    }

    /**
     * Skip the customer's status e-mail only: the staff recipients of the status are still sent theirs (the REST
     * status change's silent). silent() still skips both.
     *
     * @since  2.2.1
     */
    public function silentCustomer(): self
    {
        $this->silentCustomer = true;

        return $this;
    }

    /**
     * Whether a move from one status to another leaves the is_cancelled family: the move that save() refuses unless
     * force() was asked (the one rule; the REST status verb and an extension ask it before they move an order,
     * so they can say why a move is refused).
     *
     * @api READ ONLY: whether moving an order from $fromStatusId to $toStatusId reinstates a cancelled order, a move the
     *      status change refuses unless it is asked for on purpose.
     *
     * @param int $fromStatusId The status the order is in.
     * @param int $toStatusId The status it would enter.
     *
     * @since  3.0.0
     */
    public static function leavesCancelledFamily(int $fromStatusId, int $toStatusId): bool
    {
        return OrderStatusHelper::isCancelled($fromStatusId) && !OrderStatusHelper::isCancelled($toStatusId);
    }

    /**
     * Whether plugins alone put the order in the cancelled family it stands in. Read from the order's timeline, newest
     * status change first, through the changes made since the order last entered the family: true when there is at
     * least one and each was a plugin's (a payment's or a shipment's status map, a gateway's own move). False when a
     * person made one of them (staff, through the order screen or REST, or the customer from their account), and
     * false when the timeline holds none, as for an order created in a cancelled status.
     *
     * The storefront's payment page asks it: an order a failed payment cancelled is tried again there, one a person
     * cancelled is not.
     *
     * @param int $orderId The order, in a status of the cancelled family.
     *
     * @since  3.0.1
     */
    public static function cancelledByPluginsAlone(int $orderId): bool
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $contexts = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('context'))
                ->from($db->quoteName('#__alfa_order_activity_log'))
                ->where($db->quoteName('id_order') . ' = ' . $orderId)
                ->where($db->quoteName('event') . ' = ' . $db->quote('order.status_changed'))
                ->order($db->quoteName('id') . ' DESC'),
        )->loadColumn();

        $changes = 0;

        foreach ($contexts as $context) {
            $change = \is_string($context) ? json_decode($context, true) : null;

            if (!\is_array($change) || !OrderStatusHelper::isCancelled((int) ($change['new_status'] ?? 0))) {
                break;
            }

            if (!str_starts_with((string) ($change['actor'] ?? ''), 'plugin:')) {
                return false;
            }

            $changes++;

            // The change that entered the family: what came before it is another matter.
            if (!OrderStatusHelper::isCancelled((int) ($change['old_status'] ?? 0))) {
                break;
            }
        }

        return $changes > 0;
    }

    /**
     * Permit leaving the is_cancelled family. Automation must never pass
     * this: reinstating a cancelled order is an admin decision.
     *
     * @since  2.0.0
     */
    public function force(): self
    {
        $this->force = true;

        return $this;
    }

    /**
     * Extra context line for the activity log.
     *
     * @param string $note Human-readable note.
     *
     * @since  2.0.0
     */
    public function note(string $note): self
    {
        $this->note = $note;

        return $this;
    }

    /**
     * A note to the customer for this change: it goes into the status e-mail (its note position, after the opening
     * text by default) and onto the order's history. Plain text; '' for none.
     *
     * @param string $note What the customer is told.
     *
     * @since  3.0.0
     */
    public function customerNote(string $note): self
    {
        $this->customerNote = trim($note);

        return $this;
    }

    /**
     * E-mail the customer about this change even when the status entered does not tell the customer by itself: the
     * operator's tick on the order screen. silent() and silentCustomer() still win.
     *
     * @since  3.0.0
     */
    public function tellCustomer(): self
    {
        $this->tellCustomer = true;

        return $this;
    }

    /**
     * Stock adjustment performed by the last save(), for UI messages.
     *
     * Answered once the change's stock single ran: before save() returns when
     * save() opened the transaction; after the caller's commit when nested
     * (null until then).
     *
     * @return array|null ['action' => string, 'count' => int], or null when the
     *                    stock effect was not applied: still owed and retried,
     *                    or refused ({@see self::getStockRefusal()} tells which;
     *                    {@see self::getStockReservedFloor()} says when an owed
     *                    effect waits for stock other claims reserve, and
     *                    {@see self::getStockFailure()} what any other owed
     *                    effect failed with).
     *
     * @since  2.0.0
     */
    public function getStockResult(): ?array
    {
        return $this->stockResult;
    }

    /**
     * Why the inventory service refused the last save()'s stock effect.
     *
     * A refused effect is not retried: an order line has no stock identity to
     * move against, and the line must be resolved on the Inventory audit page
     * first, or a stock plugin refused it ({@see self::stockRefusedByPlugin()}).
     * A caller that reports a null stock result tells the operator this
     * instead of promising that the movement will be applied automatically.
     *
     * The text is raw: a caller that renders it as HTML escapes it.
     *
     * @return string|null The refusal as the operator reads it (one sentence per
     *                     unresolved order line, or the plugin's words), or null when it was not refused.
     *
     * @since  2.0.0
     */
    public function getStockRefusal(): ?string
    {
        return $this->stockRefusal;
    }

    /**
     * Whether a stock plugin refused the last save()'s stock effect: staff decide on the order, and no order line is
     * resolved for it.
     *
     * @since  3.0.0
     */
    public function stockRefusedByPlugin(): bool
    {
        return $this->stockRefusedByPlugin;
    }

    /**
     * Why the last save()'s stock effect waits for stock.
     *
     * The inventory service refused the movement because the stock it needs is
     * reserved for other claims: a fulfilment never takes what another order's
     * reservation holds. The movement stays owed and is applied by a later
     * attempt once those claims are lowered or cancelled, or stock is received.
     * A caller that reports a null stock result shows this to the operator, so
     * the stock in the way is named.
     *
     * The text is raw: a caller that renders it as HTML escapes it.
     *
     * @return string|null The refusal as the operator reads it (the unit, its
     *                     location, the reserved quantity, the smallest quantity
     *                     the location may keep, the quantity on hand and what the
     *                     movement would leave), or null when the effect does not
     *                     wait for reserved stock.
     *
     * @since  2.0.0
     */
    public function getStockReservedFloor(): ?string
    {
        return $this->stockReservedFloor;
    }

    /**
     * What the last save()'s stock effect failed with, when the movement stays
     * owed and a later attempt can apply it.
     *
     * Neither refused for good nor waiting for reserved stock: the attempt
     * failed, and the order still owes the movement, which a later attempt
     * applies (Apply outstanding stock movements, on the Background screen). A
     * caller that reports a null stock result shows this to the operator, so
     * the failure is named rather than passed over.
     *
     * The text is raw: a caller that renders it as HTML escapes it.
     *
     * @return string|null What the movement failed with, or null when the effect
     *                     did not fail in a way a later attempt can mend.
     *
     * @since  2.0.0
     */
    public function getStockFailure(): ?string
    {
        return $this->stockFailure;
    }

    /**
     * The shipments of the order a carrier may still hold after the last save() moved it into the cancelled family, as
     * one sentence for staff; null when the order was not moved into that family, or has no such shipment.
     *
     * Moving an order to a cancelled status cancels none of its shipments and asks no carrier: a shipment that left
     * the shop, or one booked with a tracking number, stays as it is ({@see ShipmentLedger::openWithCarrier()}). The
     * caller that has someone to tell says it: the order screen and the REST API as a warning of the save, the
     * customer's own cancel in its notice to staff.
     *
     * @return NotificationText|null The sentence, naming the order and each shipment with its status and tracking number.
     *
     * @since  3.0.1
     */
    public function shipmentsLeftOpen(): ?NotificationText
    {
        return $this->shipmentsLeftOpen;
    }

    /**
     * Whether the last save() was refused because the database was busy: the order row held by another writer past
     * the lock wait, or a second deadlock. Such a move may succeed when asked again; any other refusal stands.
     *
     * @since  2.2.0
     */
    public function refusedBusy(): bool
    {
        return $this->refusedBusy;
    }

    /**
     * Why the last save() did not move the order, as staff read it: the status it may not enter, the order busy or
     * gone. Null when it moved, and when there is no refusal to tell: the order was in the status already, or in
     * another than the one the caller named, or left the cancelled family without force().
     *
     * Read in words with {@see StaffWords::read()}; a reason that follows another sentence, as its language key.
     *
     * @since  3.0.0
     */
    public function refusal(): ?NotificationText
    {
        return $this->refusal;
    }

    /**
     * Whether the last save() was refused because the order, read under its row lock, was no longer in the status
     * expectStatus() named: another writer moved it, and nothing was moved.
     *
     * @since  2.2.0
     */
    public function refusedSuperseded(): bool
    {
        return $this->refusedSuperseded;
    }

    /**
     * What the last save() came to, given its answer: one of the OUTCOME_ constants.
     *
     * @param bool $moved What save() answered.
     *
     * @since  2.2.0
     */
    public function outcome(bool $moved): string
    {
        return match (true) {
            $moved => self::OUTCOME_MOVED,
            $this->refusedBusy => self::OUTCOME_BUSY,
            $this->refusedSuperseded => self::OUTCOME_SUPERSEDED,
            default => self::OUTCOME_UNMOVED,
        };
    }

    /**
     * Whether a status can be landed in at all: it exists and is published.
     *
     * The structural half of the question. Order CREATION asks only this:
     * there is no order yet to weigh a payment gate against. An existing
     * order asks {@see refusalReason}, which adds what the status requires.
     *
     * @param int $statusId Candidate `#__alfa_orders_statuses` PK.
     *
     *
     * @since  2.0.0
     */
    public static function isValidTarget(int $statusId): bool
    {
        return self::unusable(statusId: $statusId, target: self::loadTarget($statusId)) === null;
    }

    /**
     * Why a status can hold no order at all, or null when it can: none was named, it is gone, or it is not published.
     *
     * @param int $statusId Status PK.
     * @param object|null $target Its row ({@see self::loadTarget()}).
     *
     * @since  3.0.0
     */
    private static function unusable(int $statusId, ?object $target): ?NotificationText
    {
        return match (true) {
            $statusId <= 0 => NotificationText::of('COM_ALFA_REFUSE_STATUS_NONE'),
            $target === null => NotificationText::of('COM_ALFA_REFUSE_STATUS_GONE', $statusId),
            (int) $target->state !== 1 => NotificationText::of('COM_ALFA_REFUSE_STATUS_UNPUBLISHED', OrderStatusHelper::nameText($statusId)),
            default => null,
        };
    }

    /**
     * The target status row, or null when it does not exist.
     *
     * @param int $statusId Status PK.
     *
     *
     * @since  2.0.0
     */
    private static function loadTarget(int $statusId): ?object
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['state', 'requires_paid', 'allow_unpaid_exception']))
                ->from($db->quoteName('#__alfa_orders_statuses'))
                ->where($db->quoteName('id') . ' = ' . $statusId),
        );

        return $db->loadObject();
    }

    /**
     * Say that the stock effect has not happened YET, and that it will.
     *
     * The order and the shelf disagree from this moment, which is not a log
     * line's worth of news: it is the same shape the money paths treat as
     * CRITICAL. What has changed since that escalation was written is the
     * ending: the effect is no longer lost, it is outstanding, and the
     * operator is told to wait rather than to reconcile by hand. The alert is
     * retracted by whichever worker finally applies it, so a problem that
     * fixes itself stops shouting.
     *
     * A REFUSED effect is different: the inventory service refused it because
     * an order line has no stock identity to move against, and a retry meets
     * the same refusal. The notice and the activity log then say so and ask
     * for the order line to be resolved on the Inventory audit page, which
     * queues the effect again, instead of pointing at the retry.
     *
     * An effect that waits for stock other claims reserve is owed like any other
     * outstanding one; its notice names that stock in the operator's words.
     *
     * @param int $orderId The order.
     * @param int $oldStatusId Where the order came from.
     * @param int $toStatusId Where it went.
     * @param string $reason What the attempt failed with, as the service
     *                       reported it (log and activity record).
     * @param bool $refused Whether the effect was refused in a way a retry
     *                      cannot change.
     * @param array|string $notice The same reason as the notification and the
     *                             activity record keep it for staff ({@see InventoryWords::failure()}):
     *                             language keys and their values, so every reader
     *                             and the snapshot say it in one language.
     * @param string $noticeKey Language key of the notification's text; it takes
     *                          one value, the notice.
     * @param bool $byListener Whether the refusal is a stock plugin's own
     *                         (InventoryRefusedException): staff decide, by
     *                         changing the order's status again once the
     *                         plugin allows the movement.
     *
     *
     * @since  2.0.0
     */
    private static function reportStockDeferred(int $orderId, int $oldStatusId, int $toStatusId, string $reason, bool $refused, array|string $notice, string $noticeKey, bool $byListener = false): void
    {
        $resolve = $byListener
            ? 'a stock plugin refused it: staff decide, and a new status of the order once the plugin allows the movement queues it again.'
            : 'resolve the order line on the Inventory audit page, and the movement is queued again.';

        Log::add(
            entry:    'CRITICAL: order ' . $orderId . ' transitioned ' . $oldStatusId . ' -> '
                      . $toStatusId
                      . ($refused
                          ? ' but its stock effect was refused: ' . $reason
                            . '. A retry cannot apply it; ' . $resolve
                          : ' but its stock effect failed: ' . $reason
                            . '. The order and the shelf disagree until the obligation is applied.'),
            priority: Log::CRITICAL,
            category: 'com_alfa.orders',
        );

        try {
            NotificationHelper::push(
                dedupKey: InventoryEffectOutbox::orderNoticeKey(orderId: $orderId),
                title:    NotificationText::of('COM_ALFA_NOTIFY_STOCK_ORDER_TITLE', $orderId),
                options:  InventoryEffectOutbox::noticeOptions(
                    message:       NotificationText::of($noticeKey, $notice),
                    refused:       $refused,
                    decideOnOrder: $byListener ? $orderId : 0,
                ),
            );
        } catch (Throwable $notifyError) {
            // Advisory only: a failed notification must never be the reason a
            // transition reports failure, unless it ended a caller's transaction.
            if (TransactionState::endedBy(db: Factory::getContainer()->get('DatabaseDriver'), failure: $notifyError)) {
                throw $notifyError;
            }
        }

        OrderModel::logOrderActivity(
            orderId: $orderId,
            event:   'order.stock_failed',
            summary: $refused
                ? 'Stock was not moved for ' . $oldStatusId . ' -> ' . $toStatusId
                  . ' (' . $reason . '); a retry cannot apply it: ' . $resolve
                : 'Stock was not adjusted for ' . $oldStatusId . ' -> ' . $toStatusId
                  . ' (' . $reason . '); the order still owes it: Apply outstanding stock movements (Background) applies it.',
            context: [
                'from' => $oldStatusId,
                'to' => $toStatusId,
                'error' => NotificationText::pack(NotificationText::sentences($notice)),
                'refused' => $refused,
                'staff_decides' => $byListener,
            ],
        );
    }

    /**
     * Why an order may not enter a status, or null when it may.
     *
     * Callers that persist the order row themselves (the admin save writes
     * `id_order_status` through parent::save() before handing over) must ask
     * this BEFORE writing. Refusing only inside save() leaves the row holding
     * a status whose side effects never ran.
     *
     * @param int $orderId Order PK; 0 for an order that is being created: whether it may start in the status.
     * @param int $toStatusId Candidate `#__alfa_orders_statuses` PK.
     *
     * @return string|null The reason in the request's language, to follow another sentence
     *                     ({@see StaffWords::carry()}), or null when admissible.
     *
     * @since  2.0.0
     */
    public static function refusalReason(int $orderId, int $toStatusId): ?string
    {
        $why = self::inspectTarget(orderId: $orderId, toStatusId: $toStatusId, lockedFromStatusId: null)['reason'];

        return $why === null ? null : StaffWords::reason(StaffWords::read($why));
    }

    /**
     * Resolve a target: may the order enter it, and does that need an
     * unpaid exception?
     *
     * A status that holds a reservation takes no order with a line that would
     * wait for its stock without one: a line placed as a stock claim whose unit
     * does not track stock now ({@see InventoryBridge::unheldClaimRefusal()}).
     * Asked by save() under the order's row lock for a move that changes the
     * order's claim into one that holds a reservation, the answer is judged under
     * the stock-record locks of the order's units and holds until that
     * transaction ends; every other caller reads plainly.
     *
     * @param int $orderId Order PK; 0 for an order that is being created: whether it may start in the status.
     * @param int $toStatusId Candidate status PK.
     * @param int|null $lockedFromStatusId The status the order is leaving, when the caller
     *                                     holds the order's row lock inside a transaction;
     *                                     null for a check that locks nothing.
     *
     * @return array{reason: NotificationText|null, unpaid_exception: bool, facts: object|null}
     *
     * @since  2.0.0
     */
    private static function inspectTarget(int $orderId, int $toStatusId, ?int $lockedFromStatusId): array
    {
        $answer = static fn (?NotificationText $why): array => ['reason' => $why, 'unpaid_exception' => false, 'facts' => null];
        $target = self::loadTarget($toStatusId);
        $unusable = self::unusable(statusId: $toStatusId, target: $target);

        if ($unusable !== null) {
            return $answer($unusable);
        }

        // An order that is being created has no currency, no line and no payment yet: what is left to ask is whether an
        // order may start in the status.
        if ($orderId <= 0) {
            return $answer(OrderCreator::mayCreateInto($toStatusId) ? null : NotificationText::of('COM_ALFA_REFUSE_STATUS_UNPAID_NEW', OrderStatusHelper::nameText($toStatusId)));
        }

        // An order that names no currency is not moved. Entering a status can
        // issue a document, settle the paid gate and tell the customer what
        // the order is worth, and none of it can be said without the order's
        // own currency. Decided here, before the row is written.
        try {
            $currency = OrderCurrency::of(orderId: $orderId);
        } catch (OrderCurrencyException $e) {
            return $answer($e->why());
        }

        // A status that holds a reservation takes no order with a line that
        // would wait for its stock without one. The stock-record locks are taken
        // only where the move changes the order's claim into that one; a move
        // between two such statuses, and a check made outside the locked window,
        // read plainly.
        if (StockPolicy::claimFor(statusId: $toStatusId) === StockPolicy::CLAIM_RESERVATION) {
            $unheld = InventoryBridge::unheldClaimRefusal(
                orderId: $orderId,
                claim:   StockPolicy::CLAIM_RESERVATION,
                lock:    $lockedFromStatusId !== null
                    && StockPolicy::claimFor(statusId: $lockedFromStatusId) !== StockPolicy::CLAIM_RESERVATION,
            );

            if ($unheld !== null) {
                return $answer($unheld);
            }
        }

        if ((int) ($target->requires_paid ?? 0) !== 1) {
            return $answer(null);
        }

        $facts = OrderFacts::forOrder($orderId);

        // The order's own payment fact, not a second opinion about it:
        // OrderFacts settles the balance at the order currency's scale, so a
        // status that requires payment is admitted exactly when nothing
        // on-scale is owed.
        if ($facts->is_paid) {
            return ['reason' => null, 'unpaid_exception' => false, 'facts' => $facts];
        }

        if ((int) ($target->allow_unpaid_exception ?? 0) !== 1) {
            return $answer(NotificationText::of(
                'COM_ALFA_REFUSE_STATUS_UNPAID',
                OrderStatusHelper::nameText($toStatusId),
                Money::of($facts->balance, $currency)->format(),
            ));
        }

        return ['reason' => null, 'unpaid_exception' => true, 'facts' => $facts];
    }

    /**
     * Execute the transition.
     *
     * @return bool True when the transition ran; false on any refused guard
     *              (unknown order, no target, same status, cancelled-family
     *              exit without force()); {@see self::refusal()} then says why
     *              to staff.
     *
     * @since  2.0.0
     */
    public function save(): bool
    {
        $this->refusal = null;
        $this->refusedBusy = false;
        $this->refusedSuperseded = false;
        $this->stockResult = null;
        $this->stockRefusal = null;
        $this->stockRefusedByPlugin = false;
        $this->stockReservedFloor = null;
        $this->stockFailure = null;
        $this->shipmentsLeftOpen = null;

        if ($this->orderId <= 0 || $this->toStatusId <= 0) {
            return false;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        // Existence, and the status as it reads here, kept only to name it when
        // the lock itself cannot be had. WHAT THE STATUS IS, for every decision,
        // gets read under the lock below, never here: this read and the
        // decision that follows it used to be two separate moments, and a
        // duplicate callback arriving in between saw the status as it had been
        // rather than as the first callback had just left it.
        //
        // bind() takes its value by reference, and the PDO driver converts a
        // value bound as a string in place: the typed property would end up a
        // string. A local copy is bound, as an integer.
        $orderId = $this->orderId;
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'id_order_status']))
            ->from($db->quoteName('#__alfa_orders'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $orderId, ParameterType::INTEGER);
        $db->setQuery(query: $query);
        $existing = $db->loadObject();

        if ((int) ($existing->id ?? 0) !== $this->orderId) {
            $this->refusal = NotificationText::of('COM_ALFA_REFUSE_ORDER_GONE', $this->orderId);

            return false;
        }

        $readStatusId = (int) $existing->id_order_status;

        // Admissibility and the row write happen under the order-row lock, in
        // one transaction. The gate reads money (the current total and the
        // ledger), so deciding outside the lock is a check-then-act: a refund
        // landing in between would leave the row written into a status the
        // gate had just approved and would now refuse, with none of the side
        // effects run. Locking is what makes the decision and the write the
        // same event.
        //
        // A busy database inside the window is answered by busy(): whether
        // this call opened the transaction decides what a deadlock means.
        $outermost = !TransactionState::isOpen($db);
        $db->transactionStart(true);

        try {
            $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['id', 'id_order_status']))
                    ->from($db->quoteName('#__alfa_orders'))
                    ->where($db->quoteName('id') . ' = ' . $this->orderId)
                    . ' FOR UPDATE',
            );

            // A lock-wait timeout here is an ordinary outcome, refused cleanly
            // by the catch below (busy()).
            $lockedRow = $db->loadObject();
            $lockedId = (int) ($lockedRow->id ?? 0);

            if ($lockedId !== $this->orderId) {
                TransactionState::rollBackLevel($db);
                $this->refusal = NotificationText::of('COM_ALFA_REFUSE_ORDER_GONE', $this->orderId);

                return false;
            }

            $lockedStatusId = (int) $lockedRow->id_order_status;

            // The status the move was owed in, asked where no other writer can change the answer.
            if ($this->expectedStatusId !== null && $lockedStatusId !== $this->expectedStatusId) {
                TransactionState::rollBackLevel($db);
                $this->refusedSuperseded = true;

                return false;
            }

            // WHERE THE ORDER IS, AS OF NOW. Everything below decides on this
            // value, taken while holding the row, so two callers cannot both
            // read the same "before" and both act on it.
            //
            // from() is the one case where the row has ALREADY been written by
            // the caller: the admin order save writes the status itself and
            // then asks for the consequences. There the row must actually be
            // at the target: if someone else has moved it since, the
            // transition the caller is describing did not survive, and running
            // its side effects would apply them to a status the order is no
            // longer in.
            if ($this->fromStatusId !== null) {
                if ($lockedStatusId !== $this->toStatusId) {
                    TransactionState::rollBackLevel($db);

                    return false;
                }

                $oldStatusId = $this->fromStatusId;
            } else {
                $oldStatusId = $lockedStatusId;

                // Same status = no-op. This is the duplicate-callback case,
                // and it is the whole point of reading under the lock: the
                // second of two identical concurrent callbacks now sees the
                // first one's write and stops here, instead of falling through
                // to re-run stock movements, a fiscal document that consumes a
                // GAPLESS number, and the customer's status email.
                if ($oldStatusId === $this->toStatusId) {
                    TransactionState::rollBackLevel($db);

                    return false;
                }
            }

            // Every caller funnels through here, so admissibility is checked once:
            // the target must exist, be published, and satisfy whatever the status
            // requires. An unknown status would write a dangling id_order_status
            // that later lookups read as "no status".
            $inspection = self::inspectTarget(
                orderId:            $this->orderId,
                toStatusId:         $this->toStatusId,
                lockedFromStatusId: $oldStatusId,
            );
            $unpaidException = $inspection['unpaid_exception'];
            $facts = $inspection['facts'];
            $said = '';

            if ($inspection['reason'] !== null) {
                // Logged before the level is rolled back: a log write that
                // throws still finds the level open, and the catch closes it
                // once.
                $said = StaffWords::reason(NotificationText::english($inspection['reason']));
                Log::add(
                    entry:    'Transition refused for order ' . $this->orderId . ': ' . $said . '.',
                    priority: Log::WARNING,
                    category: 'com_alfa.orders',
                );
                TransactionState::rollBackLevel($db);
            }
        } catch (Throwable $e) {
            // Nothing inside the locked window may leave the order row held
            // and the transaction depth out of step with the server: every
            // later write in this request would then commit into nothing.
            TransactionState::rollBackLevel(db: $db, failure: $e);

            $answer = $this->busy(failure: $e, outermost: $outermost, fromStatusId: $lockedStatusId ?? $readStatusId);

            if ($answer === null) {
                throw $e;
            }

            return $answer;
        }

        if ($inspection['reason'] !== null) {
            // A refusal is not a no-op: automation may have captured money on
            // the strength of a transition that never happened. It goes on the
            // timeline, where an operator sees it without reading a log file.
            // Written once the window is rolled back, which would take it too.
            $this->refuse(fromStatusId: $oldStatusId, why: $inspection['reason'], said: $said);

            return false;
        }

        // Whether the change wrote its stock single; without one there is nothing to apply.
        $stockOwed = false;
        // The shipments a move into the cancelled family leaves with their carriers.
        $leftOpen = [];

        try {
            // Leaving the cancelled family only happens on a conscious admin act.
            if (!$this->force && self::leavesCancelledFamily(fromStatusId: $oldStatusId, toStatusId: $this->toStatusId)) {
                Log::add(
                    entry:    'Transition refused for order ' . $this->orderId . ': leaving the cancelled family ('
                              . $oldStatusId . ' -> ' . $this->toStatusId . ') requires force().',
                    priority: Log::WARNING,
                    category: 'com_alfa.orders',
                );
                TransactionState::rollBackLevel($db);

                return false;
            }

            // State first, consequences second. Every side effect below reads
            // the order back: StockPolicy resolves the claim through
            // InventoryBridge from id_order_status, as do the entitlement,
            // document and event paths. Writing the row afterwards made each of
            // them reconcile against the status being left, so a reservation
            // status kept its physical deduction.
            // Skipped when the caller already saved the row (explicit from()).
            $wrote = false;

            if ($lockedStatusId !== $this->toStatusId) {
                $update = (object) [
                    'id' => $this->orderId,
                    'id_order_status' => $this->toStatusId,
                    'modified' => Factory::getDate('now', 'UTC')->toSql(),
                    'modified_by' => $this->resolveUserId(),
                ];
                $db->updateObject('#__alfa_orders', $update, 'id');
                $wrote = true;
            }

            // WHO OWNS THE CONSEQUENCES. Exactly one caller may run them: the one
            // that moved the row, or the from() caller that moved it itself and is
            // asking for them explicitly. Everything after the commit (stock
            // movements, fiscal-document auto-issue, the status email) is
            // irreversible or externally visible, and the chain used to run
            // unconditionally, including on the path where the write was skipped
            // because the row was already at the target.
            $ownsSideEffects = $wrote || $this->fromStatusId !== null;

            // What this transition owes the shelf, committed with it
            //
            // The status commits here and its stock effect runs after the
            // lock is released, so everything in between used to be a loss
            // window, and the loss was permanent: the effect was never
            // retried, and handleStatusTransition() short-circuits on
            // `$oldClaim === $newClaim`, which on the shipped status set is
            // almost every transition (1-4 all claim physical, 5-6 none). One
            // miss and no later transition ever repaired it.
            //
            // Recording the obligation inside this transaction ends both: it
            // rolls back with a refused transition, and it survives a process
            // that dies before the effect runs.
            //
            // Only a CLAIM-CHANGING transition owes anything, so the existing
            // fast path is untouched: a claim-equal move enqueues nothing and
            // costs nothing. It does not need to: a miss stays outstanding on
            // the order's own obligation until it is answered.
            $claimChanged = $ownsSideEffects && StockPolicy::claimFor($oldStatusId) !== StockPolicy::claimFor($this->toStatusId);

            if ($claimChanged) {
                InventoryEffectOutbox::enqueue(
                    sourceType: 'order_claim',
                    sourceId:   $this->orderId,
                    orderId:    $this->orderId,
                    payload:    (string) $this->toStatusId,
                    restate:    true,
                );
            }

            // Everything else the change owes, written with it: its timeline records and its singles commit
            // with the status or roll back with it. Exactly one caller owns them (above).
            if ($ownsSideEffects) {
                $stockOwed = $this->writeConsequences(oldStatusId: $oldStatusId, unpaidException: $unpaidException, facts: $facts, claimChanged: $claimChanged);
            }

            // The move into the cancelled family cancels no shipment and asks no carrier. The shipments a carrier may
            // still hold are read here, under the order's lock, for the caller to tell staff.
            if ($ownsSideEffects && !OrderStatusHelper::isCancelled($oldStatusId) && OrderStatusHelper::isCancelled($this->toStatusId)) {
                $leftOpen = ShipmentLedger::openWithCarrier(orderId: $this->orderId);
            }
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            $answer = $this->busy(failure: $e, outermost: $outermost, fromStatusId: $oldStatusId);

            if ($answer === null) {
                throw $e;
            }

            return $answer;
        }

        // The decision and the write are done; release the lock before the
        // side effects, which are long-running (stock, documents, email) and
        // must not hold the order row for their duration. Committed in its own
        // try: a COMMIT that fails is closed by rollBackLevel() and answered
        // like any failure in the window.
        try {
            TransactionState::commitLevel($db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            $answer = $this->busy(failure: $e, outermost: $outermost, fromStatusId: $oldStatusId);

            if ($answer === null) {
                throw $e;
            }

            return $answer;
        }

        // The singles of the change ran in commitLevel() when save() opened the transaction (the stock drain first,
        // its outcome handed to this object); nested, they wait for the caller's commit and lock release. A change
        // that owes the shelf nothing answers so at once.
        if ($ownsSideEffects && !$stockOwed) {
            $this->stockResult = ['action' => 'none', 'count' => 0];
        }

        $this->shipmentsLeftOpen = self::leftOpenText(orderId: $this->orderId, shipments: $leftOpen);

        return true;
    }

    /**
     * The sentence of {@see self::shipmentsLeftOpen()}: the order, and each shipment with its status and, when it has
     * one, its tracking number.
     *
     * @param int $orderId The order.
     * @param list<object> $shipments The shipments left open, as ShipmentLedger::openWithCarrier() reads them.
     *
     * @return NotificationText|null Null for none.
     *
     * @since  3.0.1
     */
    private static function leftOpenText(int $orderId, array $shipments): ?NotificationText
    {
        if ($shipments === []) {
            return null;
        }

        $named = array_map(static function (object $shipment): array {
            $status = OrderEvidence::statusText(status: (string) ($shipment->status ?? ''))->parameter();
            $tracking = trim((string) ($shipment->tracking_number ?? ''));

            return $tracking !== ''
                ? NotificationText::key('COM_ALFA_ORDER_SHIPMENT_TRACKED', (int) $shipment->id, $status, $tracking)
                : NotificationText::key('COM_ALFA_ORDER_KEPT_SHIPMENT', (int) $shipment->id, $status);
        }, $shipments);

        return NotificationText::of(
            \count($named) === 1 ? 'COM_ALFA_ORDER_CANCELLED_SHIPMENTS_OPEN_1' : 'COM_ALFA_ORDER_CANCELLED_SHIPMENTS_OPEN_MORE',
            $orderId,
            NotificationText::items(items: $named),
            \count($named),
        );
    }

    /**
     * The answer to a busy database in the window, once its level is closed.
     *
     * A deadlock ends the whole transaction. When save() opened it, nothing of
     * a caller's was lost, and the window runs once more; a second deadlock is
     * refused. Inside a caller's transaction the caller's work is gone with it,
     * and the caller must hear the deadlock itself. A lock wait that timed out
     * is refused. A refusal is never silent: it is logged and written to the
     * order's timeline, where an operator sees that the move was not made.
     *
     * @param Throwable $failure What failed in the window.
     * @param bool $outermost Whether save() opened the transaction.
     * @param int|null $fromStatusId The status the order was read in, when it was read.
     *
     * @return bool|null What save() answers; null when the failure is rethrown.
     *
     * @since  2.0.0
     */
    private function busy(Throwable $failure, bool $outermost, ?int $fromStatusId): ?bool
    {
        $number = MysqlError::number($failure);

        if ($number !== 1213 && $number !== 1205) {
            return null;
        }

        if ($number === 1213 && !$outermost) {
            return null;
        }

        if ($number === 1213 && !$this->retried) {
            $this->retried = true;

            try {
                return $this->save();
            } finally {
                $this->retried = false;
            }
        }

        $this->refusedBusy = true;
        $reason = $number === 1205
            ? 'the order row is held by another writer'
            : 'the database ended the change twice to resolve a deadlock';

        Log::add(
            entry:    'Transition refused for order ' . $this->orderId . ': ' . $reason . ' - ' . ErrorText::of($failure),
            priority: Log::WARNING,
            category: 'com_alfa.orders',
        );

        $this->refuse(fromStatusId: $fromStatusId, why: NotificationText::of('COM_ALFA_REFUSE_ORDER_BUSY', $this->orderId), said: $reason);

        return false;
    }

    /**
     * Keep why the order was not moved, for the caller ({@see self::refusal()}) and on the order's timeline, where each
     * reader reads it in their own language.
     *
     * @param int|null $fromStatusId The status the order was read in, when it was read.
     * @param NotificationText $why The reason, for staff.
     * @param string $said The reason in the record's English.
     *
     * @since  3.0.0
     */
    private function refuse(?int $fromStatusId, NotificationText $why, string $said): void
    {
        $this->refusal = $why;

        OrderModel::logOrderActivity(
            $this->orderId,
            'order.transition_refused',
            'Refused ' . ($fromStatusId ?? '?') . ' -> ' . $this->toStatusId . ': ' . $said,
            [
                'from' => $fromStatusId,
                'to' => $this->toStatusId,
                'reason' => NotificationText::pack($why),
                'actor' => $this->pluginName !== '' ? "plugin:{$this->pluginName}" : 'user:' . $this->resolveUserId(),
            ],
        );
    }

    /**
     * Write what the change owes, inside its window: the stock drain's single first (the batch runs it before the
     * rest), the timeline records, then the singles of the change in the order they run.
     *
     * A single is written only when its handler can have work, decided from what this transaction reads: a
     * status setting, recipient or plugin changed between the commit and a later run is read as it was here. A guard
     * that cannot be read owes its single ({@see self::owes()}).
     *
     * @param int $oldStatusId The status the order left.
     * @param bool $unpaidException Whether a status requiring payment was entered with money due.
     * @param object|null $facts The order's payment facts, when the gate read them.
     * @param bool $claimChanged Whether the change moved the order's stock claim (its obligation enqueued above).
     *
     * @return bool Whether the stock single was written.
     *
     * @since  2.1.4
     */
    private function writeConsequences(int $oldStatusId, bool $unpaidException, ?object $facts, bool $claimChanged): bool
    {
        $orderId = $this->orderId;
        $toStatusId = $this->toStatusId;
        $actor = $this->pluginName !== '' ? "plugin:{$this->pluginName}" : 'user:' . $this->resolveUserId();

        // The stock drain (the obligation above, and one an earlier change left owed): first in the batch, its
        // outcome handed back to this object for the stock getters. Only when there is one to drain.
        $stockOwed = $claimChanged || $this->owes(handler: OrderStock::NAME, guard: static fn (): bool => InventoryEffectOutbox::owesOrderClaim(orderId: $orderId));

        if ($stockOwed) {
            $stockTask = BackgroundWork::core()->task(OrderStock::NAME)->about('order', $orderId)->with(['from' => $oldStatusId, 'to' => $toStatusId])->enqueue()->id;
            self::$awaiting[$stockTask] = WeakReference::create($this);
        }

        // The timeline, atomic with the status: a request that dies after the commit cannot lose it. A record that
        // cannot be written raises the critical staff notice and its log line (logOrderActivity()); the e-mail single
        // below still commits with the change, so the e-mail is sent.
        // The customer is left out of a change made silent for the customer alone; its single then has work only when
        // the status tells staff. The operator's tick tells the customer whatever the status says.
        $toCustomer = !$this->silent && !$this->silentCustomer;
        $customerAsked = $toCustomer && $this->tellCustomer;

        // The record says what the customer was told: the note, and whether an e-mail was asked for the customer (by
        // the operator, or by the status when nobody chose) or declined; the e-mail's own record follows with the
        // recipients it reached.
        $record = [
            'old_status' => $oldStatusId,
            'new_status' => $toStatusId,
            'actor' => $actor,
            'note' => $this->note,
        ];

        if ($this->customerNote !== '') {
            $record['note_to_customer'] = $this->customerNote;
        }

        if ($this->silent || $this->silentCustomer || $this->tellCustomer) {
            $record['customer_emailed'] = $customerAsked;
        }

        OrderModel::logOrderActivity(
            $orderId,
            'order.status_changed',
            "Status {$oldStatusId} -> {$toStatusId} ({$actor})" . ($this->note !== '' ? ': ' . $this->note : '')
            . ($this->customerNote !== '' ? ' | Note to the customer: ' . $this->customerNote : ''),
            $record,
        );

        // The consumers of status changes are owed this move, written with it: every move is told, in order.
        OutboundFeed::record(
            db: TransactionState::driver(Factory::getContainer()->get('DatabaseDriver')),
            topic: OutboundTopics::ORDER_STATUS,
            subjectId: $orderId,
            payload: $oldStatusId . ':' . $toStatusId,
        );
        // The Dashboard's figures read the orders' statuses: out of date once this move commits.
        DashboardFiguresStore::markStaleAfterCommit(db: TransactionState::driver(Factory::getContainer()->get('DatabaseDriver')));

        // An allowed unpaid completion is an exception, not a silent pass:
        // it belongs on the timeline, showing money was owed at the time.
        if ($unpaidException && $facts !== null) {
            $due = number_format($facts->balance, (int) $facts->currency_scale);

            OrderModel::logOrderActivity(
                $orderId,
                'order.unpaid_exception',
                'Entered a status requiring payment with ' . $due . ' still due',
                [
                    'status' => $toStatusId,
                    'balance' => $facts->balance,
                    'actor' => $actor,
                ],
            );

            // A log line that claims what happened is written once it committed.
            PostCommit::defer(
                db:    Factory::getContainer()->get('DatabaseDriver'),
                label: 'the unpaid exception log line of order #' . $orderId,
                work:  static function () use ($orderId, $toStatusId, $due): void {
                    Log::add(
                        entry:    'Unpaid exception on order ' . $orderId . ': entered status ' . $toStatusId . ' with ' . $due . ' due.',
                        priority: Log::WARNING,
                        category: 'com_alfa.orders',
                    );
                },
            );
        }

        // Download access: a cancelled status revokes it, a status that grants downloads grants it, any other leaves it.
        if ($this->owes(handler: OrderEntitlements::NAME, guard: static fn (): bool => OrderStatusHelper::isCancelled($toStatusId) || Entitlements::grantsDownloads($toStatusId))) {
            BackgroundWork::core()->task(OrderEntitlements::NAME)->about('order', $orderId)->with(['status' => $toStatusId])->enqueue();
        }

        if ($this->owes(handler: OrderDocuments::NAME, guard: static fn (): bool => AutoIssuePolicy::issuesForStatus(statusId: $toStatusId))) {
            BackgroundWork::core()->task(OrderDocuments::NAME)->about('order', $orderId)->with(['status' => $toStatusId])->enqueue();
        }

        // The e-mail single: owed when the status tells someone it may tell, or when the operator asked for the
        // customer's. It carries the note to the customer and the operator's ask, so the e-mail says the note and
        // reaches the customer even on a status that does not tell the customer by itself.
        if (!$this->silent && ($customerAsked || $this->owes(handler: OrderStatusEmail::NAME, guard: static fn (): bool => EmailService::notifiesForStatus(statusId: $toStatusId, customer: $toCustomer)))) {
            BackgroundWork::core()->task(OrderStatusEmail::NAME)->about('order', $orderId)->with([
                'status' => $toStatusId,
                'customer' => $toCustomer,
                'customer_asked' => $customerAsked,
                'note' => $this->customerNote,
            ])->enqueue();
        }

        if ($this->owes(handler: OrderStatusEvent::NAME, guard: static fn (): bool => OrderStatusEvent::hasListeners())) {
            BackgroundWork::core()->task(OrderStatusEvent::NAME)->about('order', $orderId)->with([
                'from' => $oldStatusId,
                'to' => $toStatusId,
                'actor' => $actor,
                'note' => $this->note,
                'at' => Factory::getDate('now', 'UTC')->toSql(),
            ])->enqueue();
        }

        return $stockOwed;
    }

    /**
     * Whether a single of the change has work, by its guard. A guard only spares a row; its handler decides
     * again when it runs. So a guard that cannot be read writes the single, with a WARNING line naming the
     * handler and the order, and never refuses the change. A failure that ended the transaction (a deadlock) is
     * rethrown: the change then fails as any of its writes would.
     *
     * @param string $handler The single's handler.
     * @param callable $guard fn(): bool, the guard.
     *
     * @since  2.2.0
     */
    private function owes(string $handler, callable $guard): bool
    {
        try {
            return $guard();
        } catch (Throwable $e) {
            if (TransactionState::endedBy(db: Factory::getContainer()->get('DatabaseDriver'), failure: $e)) {
                throw $e;
            }

            Log::add(
                entry:    'Transition for order ' . $this->orderId . ': the ' . $handler . ' guard could not be read; the single is written and its handler decides when it runs: '
                          . $e::class . ': ' . ErrorText::of($e),
                priority: Log::WARNING,
                category: 'com_alfa.orders',
            );

            return true;
        }
    }

    /**
     * Drain an order's stock obligation after a status change, and say so when it stays owed or was refused: what
     * the order's stock single runs ({@see OrderStock}).
     *
     * Applied by draining the obligation the change committed rather than by calling the reconciler directly: if
     * this fails (or the process never gets here), the obligation is still recorded and outstanding, and Apply
     * outstanding stock movements (Background) finishes it. The drain also picks up an obligation an earlier change
     * left owed, which is why a claim-equal move heals an order the short-circuit would once have skipped for ever: a
     * failed one is opened again first, so the new status tries it at once and its save says what happened.
     *
     * @param int $orderId The order.
     * @param int $oldStatusId The status it left.
     * @param int $toStatusId The status it entered.
     *
     * @return array{result: array{action: string, count: int}|null, refusal: string|null, refusedByPlugin: bool,
     *               reservedFloor: string|null, failure: string|null}
     *
     * @since  2.1.4
     */
    public static function drainFor(int $orderId, int $oldStatusId, int $toStatusId): array
    {
        $outcome = ['result' => ['action' => 'none', 'count' => 0], 'refusal' => null, 'refusedByPlugin' => false, 'reservedFloor' => null, 'failure' => null];

        try {
            InventoryEffectOutbox::reopenFailedOrderClaim(orderId: $orderId);

            $drained = InventoryEffectOutbox::drain(
                limit:          1,
                onlySourceId:   $orderId,
                onlySourceType: 'order_claim',
            );

            if (isset($drained['results'][$orderId])) {
                $applied = $drained['results'][$orderId];
                $outcome['result'] = [
                    'action' => (string) ($applied['action'] ?? 'none'),
                    'count' => (int) ($applied['count'] ?? 0),
                ];
            }

            if (isset($drained['refusals'][$orderId])) {
                // Refused, not failed: a retry meets the same refusal, so the
                // notice asks for the order line to be resolved instead, and
                // the caller can say so rather than promise a retry.
                $outcome['result'] = null;
                $outcome['refusal'] = (string) $drained['refusalReasons'][$orderId];

                // A stock plugin's own refusal is staff's to decide; a line with no stock identity is resolved on the
                // Inventory audit page.
                $byListener = isset($drained['refusedByListener'][$orderId]);
                $outcome['refusedByPlugin'] = $byListener;

                self::reportStockDeferred(
                    orderId:     $orderId,
                    oldStatusId: $oldStatusId,
                    toStatusId:  $toStatusId,
                    reason:      (string) $drained['refusals'][$orderId],
                    refused:     true,
                    notice:      $drained['refusalNotices'][$orderId] ?? $outcome['refusal'],
                    noticeKey:   $byListener ? 'COM_ALFA_NOTIFY_STOCK_ORDER_LISTENER_REFUSED_MSG' : 'COM_ALFA_NOTIFY_STOCK_ORDER_REFUSED_MSG',
                    byListener:  $byListener,
                );
            } elseif (isset($drained['reservedFloor'][$orderId])) {
                // Owed, not refused for good: other claims reserve the stock the
                // movement needs. The caller and the notice read which stock, in
                // the operator's words; the log and the activity record keep the
                // service's own text.
                $outcome['result'] = null;
                $outcome['reservedFloor'] = (string) $drained['reservedFloor'][$orderId];

                self::reportStockDeferred(
                    orderId:     $orderId,
                    oldStatusId: $oldStatusId,
                    toStatusId:  $toStatusId,
                    reason:      (string) ($drained['errors'][$orderId] ?? 'unknown'),
                    refused:     false,
                    notice:      $drained['reservedFloorNotices'][$orderId] ?? $outcome['reservedFloor'],
                    // Its last automatic try: from now on it waits for staff.
                    noticeKey:   isset($drained['exhausted'][$orderId]) ? 'COM_ALFA_NOTIFY_STOCK_ORDER_EXHAUSTED_MSG' : 'COM_ALFA_NOTIFY_STOCK_ORDER_RESERVED_MSG',
                );
            } elseif (($drained['failed'] ?? 0) > 0) {
                $notice = $drained['failureNotices'][$orderId] ?? '';
                $outcome['result'] = null;
                $outcome['failure'] = InventoryWords::said($notice);

                self::reportStockDeferred(
                    orderId:     $orderId,
                    oldStatusId: $oldStatusId,
                    toStatusId:  $toStatusId,
                    reason:      (string) ($drained['errors'][$orderId] ?? 'unknown'),
                    refused:     false,
                    notice:      $notice,
                    noticeKey:   isset($drained['exhausted'][$orderId]) ? 'COM_ALFA_NOTIFY_STOCK_ORDER_EXHAUSTED_MSG' : 'COM_ALFA_NOTIFY_STOCK_ORDER_MSG',
                );
            }
        } catch (Throwable $e) {
            // \Throwable, not Exception. The order row is COMMITTED by the
            // time this runs, so an Error raised anywhere in the stock chain,
            // a plugin's type error, a missing class, must not escape: the
            // obligation stays owed and is reported.
            $notice = InventoryWords::failure($e);
            $outcome['result'] = null;
            $outcome['failure'] = InventoryWords::said($notice);

            self::reportStockDeferred(
                orderId:     $orderId,
                oldStatusId: $oldStatusId,
                toStatusId:  $toStatusId,
                reason:      ErrorText::of($e),
                refused:     false,
                notice:      $notice,
                noticeKey:   'COM_ALFA_NOTIFY_STOCK_ORDER_MSG',
            );
        }

        return $outcome;
    }

    /**
     * Hand a stock drain's outcome to the transition that wrote its single, when that one still exists in this
     * request: what its stock getters answer from then on.
     *
     * @param int $taskId The drain's task.
     * @param array{result: array{action: string, count: int}|null, refusal: string|null, refusedByPlugin: bool,
     *              reservedFloor: string|null, failure: string|null} $outcome What {@see self::drainFor()} answered.
     *
     * @since  2.1.4
     */
    public static function deliverStockOutcome(int $taskId, array $outcome): void
    {
        $transition = (self::$awaiting[$taskId] ?? null)?->get();
        unset(self::$awaiting[$taskId]);

        if ($transition === null) {
            return;
        }

        $transition->stockResult = $outcome['result'];
        $transition->stockRefusal = $outcome['refusal'];
        $transition->stockRefusedByPlugin = $outcome['refusedByPlugin'];
        $transition->stockReservedFloor = $outcome['reservedFloor'];
        $transition->stockFailure = $outcome['failure'];
    }

    /**
     * Acting user id: explicit byUser() or the current identity.
     *
     * @since  2.0.0
     */
    protected function resolveUserId(): int
    {
        if ($this->userId !== null) {
            return $this->userId;
        }

        try {
            return (int) (Factory::getApplication()->getIdentity()->id ?? 0);
        } catch (Throwable $e) {
            // A helper with a sane default may not be the thing that fails a
            // transition: no application, no identity, an Error out of either
            // - the answer is still "nobody".
            return 0;
        }
    }
}
