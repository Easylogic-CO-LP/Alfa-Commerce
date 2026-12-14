<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundFeed;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFiguresStore;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundTopics;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use DomainException;
use InvalidArgumentException;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * OrderCreator
 *
 * Session-free order writing: creates an order + its lines from EXPLICIT
 * data: no cart, no HTTP input, no live catalog pricing. This is the
 * canonical writer for every non-checkout order source:
 *
 *   - subscription renewals   - lines charged from the subscription's frozen
 *                               snapshot (a renewal must NEVER re-price
 *                               through the catalog)
 *   - admin manual orders     - the order row only: their lines are added
 *                               through the order model's line writer
 *   - checkout                - OrderPlacement builds the draft from the
 *                               cart's PriceResults and delegates here
 *
 * EVERY LINE'S MONEY IS AN OrderLineMoney, the one place an order line's
 * money is computed: the checkout hands the one it read off the engine, and
 * a line its writer states is read by OrderLineMoney::ofStatedLine(). So a
 * line written here carries the whole-line authority a later quantity edit
 * is computed from, as a line the order screen writes does.
 *
 * Scope is deliberately narrow: order row, order_items rows, optional stock
 * deduction, the order-created activity entry. NO emails, NO plugin events,
 * NO payment/shipment records: callers drive those explicitly afterwards
 * (Transition, payment plugins' onOrderAfterPlace, ...), because
 * each source wants different behaviour there.
 *
 * Transactions: by default create() runs inside its own transaction.
 * Callers that already hold one (checkout) pass manageTransaction: false.
 *
 * @since  2.0.0
 */
final class OrderCreator
{
    /**
     * ISO-4217 numeric fallback when the component has no default currency
     * configured (matches OrderPlacement::DEFAULT_CURRENCY_NUMBER).
     */
    private const DEFAULT_CURRENCY_NUMBER = 978;

    /**
     * The width clampTaxName() fits a name to: a catalogue tax name's own width (the per-language name column is
     * VARCHAR(255)). For a plugin's column of that width; core's order line keeps the name whole.
     *
     * @since  2.0.0
     */
    public const TAX_NAME_MAX = 255;

    /**
     * Create an order with its lines from a plain-data draft.
     *
     * Draft keys (all optional unless noted):
     *   id_user               int    Customer user id; 0 = guest.
     *   id_currency           int    Currency PK; 0/absent = component default.
     *   conversion_rate       float  Default 1.0.
     *   id_payment_method     int    0 = none.
     *   id_shipment_method    int    0 = none (virtual orders).
     *   payment_method_name   string Frozen label ('' = none).
     *   shipment_method_name  string Frozen label ('' = none).
     *   id_address_delivery   int    Existing #__alfa_user_info id: required when
     *                                the draft names a shipping method (refused
     *                                otherwise); 0 = none for an order with
     *                                no shipping method (a virtual order).
     *   id_address_invoice    int    Existing #__alfa_user_info id (0 = none).
     *   id_order_status       int    0/absent = the is_initial status.
     *   nothing_due           bool   Default false. The caller's statement that
     *                                the order's total is zero, from the total
     *                                it computed (lines, carriage, fees and
     *                                rules): nothing is due, so the order is
     *                                paid and a status that requires payment
     *                                takes it.
     *   id_language           int    Default 1.
     *   customer_note, note   string
     *   ip_address            string The customer's network address, where the
     *                                customer placed the order; default none,
     *                                as the request of a job, of staff or of
     *                                a client is not the customer's.
     *   created_by            int    Default: current identity.
     *   source                string REQUIRED. Order origin, first-class on
     *                                the row AND the activity log: 'storefront',
     *                                'admin', 'renewal', 'api'. Presence is
     *                                enforced; the value is not validated.
     *   external_source       string The other system's name, with
     *   external_reference    string its id of the order: both or neither,
     *                                checked by OrderExternalReference; the
     *                                pair is unique in the database.
     *   deduct_stock          bool   Default true; still gated by the status'
     *                                stock_operation (StockPolicy).
     *   allow_empty           bool   Default false. Explicitly permits a
     *                                metadata-only order with NO lines (admin
     *                                manual orders grow lines in the editor).
     *   lines                 array  REQUIRED non-empty unless allow_empty.
     *                                Each line:
     *     id_item (required), id_combination (null ok), quantity (required),
     *     name (frozen {lang:text} JSON string; absent = auto-frozen from the
     *     catalog via ItemFieldsSnapshot::freezeItemName),
     *     sku/gtin/mpn, weight, tax_rate, tax_name, id_shipment_method,
     *     and its money, one of:
     *       money   OrderLineMoney: the money computed for it (the checkout's,
     *               from the engine's PriceResult); every money column is
     *               written from it alone;
     *       the money its writer states, read by
     *               OrderLineMoney::ofStatedLine(): total_price_tax_excl /
     *               _incl (required: the line's whole amounts as charged; a
     *               line is never priced as its unit times its quantity), and
     *               optionally base_total_tax_* or discount_amount_tax_*,
     *               reference_total_tax_*, custom_unit_price_tax_incl and
     *               payable_unit. Units, the original price and the discount
     *               percentage are derived from the whole line.
     *
     * @param array $draft The order draft (see above).
     * @param bool $manageTransaction Wrap in a DB transaction (default true);
     *                                pass false when the caller already holds one.
     *
     * @return object {orderId: int, lineIds: int[], statusId: int} - lineIds in
     *                                                              draft order; statusId is the status the order LANDED in,
     *                                                              which is not always the one requested.
     *
     * @throws RuntimeException On invalid drafts or write failures (after
     *                          rollback when this call owns the transaction).
     *
     * @since  2.0.0
     */
    public static function create(array $draft, bool $manageTransaction = true): object
    {
        // WHO PLACED THIS ORDER IS NOT A DEFAULT. The column documents exactly
        // four origins (storefront | admin | renewal | api) and every real
        // caller passes one; a default would write an undocumented fifth word
        // for any caller that forgot, indistinguishable afterwards from real
        // sales.
        // PRESENCE only, never a vocabulary check: validating the value here
        // would fatal a live checkout the first time a plugin supplies a word
        // this list has not heard of.
        if (!isset($draft['source']) || trim((string) $draft['source']) === '') {
            throw new RuntimeException('OrderCreator: a draft must name its source (storefront | admin | renewal | api).');
        }

        $lines = $draft['lines'] ?? [];

        if (!\is_array($lines)) {
            throw new RuntimeException('OrderCreator: lines must be an array.');
        }

        // An EMPTY order is a deliberate act (admin manual orders start as a
        // metadata-only shell and grow lines in the editor); the caller must
        // say so explicitly; every other source keeps the guard.
        if ($lines === [] && empty($draft['allow_empty'])) {
            throw new RuntimeException('OrderCreator: a draft needs at least one line (or an explicit allow_empty).');
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $currencyId = (int) ($draft['id_currency'] ?? 0);
        // The lines' money is the order's, at the scale the order freezes from this currency.
        $currency = Currency::loadById($currencyId > 0 ? $currencyId : self::defaultCurrencyId(db: $db));
        $columns = [];

        // Each line's money columns, before anything is written: a line whose money is not stated whole, or whose
        // quantity its payable unit does not charge, is refused here, in the sentence that says why.
        foreach ($lines as $i => $line) {
            if ((int) ($line['id_item'] ?? 0) <= 0 || (int) ($line['quantity'] ?? 0) <= 0) {
                throw new RuntimeException("OrderCreator: line {$i} needs id_item and a positive quantity.");
            }

            $columns[$i] = self::lineMoney(index: $i, line: $line, currency: $currency)->toColumns();
        }

        // An order that is shipped is shipped somewhere: a draft that names a shipping method names an existing
        // delivery record, or it is refused before anything is written; a virtual order (no shipping method) needs
        // none.
        if ((int) ($draft['id_shipment_method'] ?? 0) > 0) {
            $deliveryId = (int) ($draft['id_address_delivery'] ?? 0);
            $delivery = $deliveryId > 0 ? (int) $db->setQuery(
                $db->getQuery(true)
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__alfa_user_info'))
                    ->where($db->quoteName('id') . ' = ' . $deliveryId),
            )->loadResult() : 0;

            if ($delivery === 0) {
                throw new RuntimeException('OrderCreator: id_address_delivery must name an existing delivery record (#__alfa_user_info) when the draft names a shipping method.');
            }
        }

        $statusId = (int) ($draft['id_order_status'] ?? 0);

        // A caller-supplied status is not trusted: a deleted or unpublished id
        // would be written verbatim, and every later status lookup reads that
        // as "no status". Placement must not fail over a misconfigured
        // automation map either, so land the order in the initial status and
        // tell the operator rather than losing it.
        if ($statusId > 0 && !Transition::isValidTarget($statusId)) {
            Log::add(
                'OrderCreator: status ' . $statusId . ' does not exist or is not published; '
                . 'the order lands in the initial status instead.',
                Log::WARNING,
                'com_alfa.orders',
            );

            NotificationHelper::push(
                'orders.creator.badstatus.' . $statusId,
                NotificationText::of('COM_ALFA_NOTIFY_BAD_STATUS_TITLE', $statusId),
                [
                    'severity' => 'warning',
                    'group' => NotificationHelper::GROUP_ORDERS,
                    'message' => NotificationText::of('COM_ALFA_NOTIFY_BAD_STATUS_MSG'),
                    'url' => 'index.php?option=com_alfa&view=orderstatuses',
                    // The fix is in the status configuration; the link opens its list.
                    'view' => ['action' => 'alfa.orderstatuses.view', 'asset' => 'com_alfa'],
                    'link' => ['action' => 'alfa.orderstatuses.view', 'asset' => 'com_alfa'],
                ],
            );

            $statusId = 0;
        } elseif ($statusId > 0) {
            // The status is valid, so any standing "missing or unpublished"
            // warning for it is answered: it was republished, or recreated.
            // Nothing else can retract it: the alert names a status id, and a
            // status that is back is exactly the id being validated here.
            // exists() first, so the healthy path costs one indexed read.
            try {
                $badStatusKey = 'orders.creator.badstatus.' . $statusId;

                if (NotificationHelper::exists(dedupKey: $badStatusKey)) {
                    NotificationHelper::clear(dedupKey: $badStatusKey);
                }
            } catch (Throwable $clearError) {
                // advisory only: placement never fails over a notification, unless it ended the placement's
                // transaction
                if (TransactionState::endedBy(db: $db, failure: $clearError)) {
                    throw $clearError;
                }
            }
        }

        if ($statusId <= 0) {
            $statusId = (int) OrderStatusHelper::getInitialId();
        }

        if ($statusId <= 0) {
            throw new RuntimeException('OrderCreator: no target status and no is_initial status exists.');
        }

        // A status that requires payment is satisfied at creation only by an
        // order with nothing due: its total is zero, so it is paid, as the gate
        // of a transition reads it (the total less what the ledger holds).
        // Any other new order has money due and nothing paid yet. Entering such
        // a status by CREATING into it would be a way around the gate that
        // refuses the same status on a transition, so it obeys the same rule:
        // allowed only where the status permits the unpaid exception, and then
        // recorded as one.
        $unpaidExceptionAtCreation = false;

        if (empty($draft['nothing_due']) && self::statusRequiresPayment($statusId)) {
            if (!self::mayCreateInto($statusId)) {
                throw new RuntimeException(
                    'OrderCreator: status ' . $statusId . ' requires payment, which a new order cannot have.',
                );
            }

            $unpaidExceptionAtCreation = true;
        }

        if ($manageTransaction) {
            $db->transactionStart(true);
        }

        try {
            $orderId = self::insertOrder(db: $db, draft: $draft, statusId: $statusId, currency: $currency);
            // The consumers of new orders are owed this one, written with it; they read it whole when it is sent.
            // The status the order opened in travels with the row: the consumer is told it, not the status of the moment it is sent.
            OutboundFeed::record(db: TransactionState::driver($db), topic: OutboundTopics::ORDER_CREATED, subjectId: $orderId, payload: (string) $statusId);
            // The Dashboard's figures count the shop's orders: out of date once this order commits.
            DashboardFiguresStore::markStaleAfterCommit(db: TransactionState::driver($db));
            $lineIds = [];

            foreach ($lines as $i => $line) {
                $lineIds[] = self::insertLine(db: $db, orderId: $orderId, draft: $draft, line: $line, columns: $columns[$i]);
            }

            // Whether each line's stock identity tracks stock now is recorded
            // with the line, before any claim and whatever the landing status
            // claims: it decides later whether the line's fulfilment deducts
            // stock. A failure fails the placement.
            InventoryBridge::recordPlacement(orderId: $orderId, lineIds: $lineIds);

            // Stock: placement claims salable quantity (reservations,
            // policy-gated); the landing status' stock_operation decides
            // whether fulfilment converts them to physical deductions right
            // away. Non-fatal by contract.
            if ($draft['deduct_stock'] ?? true) {
                // A CLAIM THAT FAILS FAILS THE PLACEMENT.
                //
                // This step used to be wrapped in a catch-all that logged a
                // WARNING and carried on, under a comment calling it
                // "non-fatal by contract". The consequence is not non-fatal:
                // the landing status is one that claims stock, so every reader
                // afterwards (the catalogue ceiling, the reconciliation, the
                // fulfilment screens) believes this order holds units it
                // never took. That is an oversell created at the moment of
                // sale, and it is invisible until someone else's order cannot
                // be filled.
                //
                // The swallow was also load-bearing in a worse way. A deadlock
                // here does not throw an ordinary error: InnoDB rolls back the
                // WHOLE transaction, which is the order row and its lines. The
                // catch hid that, and the code then wrote the creation audit
                // and called commit() for a transaction that no longer
                // existed, leaving checkout to take payment, send email and
                // clear the cart for an order id that had ceased to exist.
                //
                // Letting it propagate reaches the outer catch, which rolls
                // back and throws, and the caller reports a failed placement
                // instead of a phantom order.
                //
                // What the landing status lets this order claim: the same
                // authority the status transition and the line sync use.
                // Reserving unconditionally put a hold on orders placed
                // straight into a cancelled status, and nothing ever took
                // it off again because no transition follows a placement.
                $claim = StockPolicy::claimFor($statusId);

                if ($claim !== StockPolicy::CLAIM_NONE) {
                    InventoryBridge::reserveOrder($orderId);

                    if ($claim === StockPolicy::CLAIM_PHYSICAL) {
                        InventoryBridge::commitOrder($orderId);
                    }
                }
            }

            $draft['__unpaid_exception'] = $unpaidExceptionAtCreation;
            self::logCreation(db: $db, orderId: $orderId, statusId: $statusId, draft: $draft);

            if ($manageTransaction) {
                TransactionState::commitLevel(db: $db);
            }
        } catch (Throwable $e) {
            // \Throwable, not Exception: a PHP \Error must roll back too, or
            // the connection is left inside a dangling transaction.
            if ($manageTransaction) {
                // A deadlock has ALREADY rolled this transaction back, and
                // asking again is an error in its own right. The original
                // failure is the one the caller needs; losing it to the
                // cleanup would replace a diagnosable message with a
                // confusing one. The close also ends what the driver still
                // counts as open, so the request's next transaction is real.
                TransactionState::rollBackLevel(db: $db, failure: $e);
            }

            throw new RuntimeException('OrderCreator: order creation failed: ' . $e->getMessage(), 0, $e);
        }

        // statusId is part of the contract: a caller whose requested status was
        // discarded must be able to see where the order actually landed rather
        // than assume it is already in the status it asked for.
        return (object) [
            'orderId' => $orderId,
            'lineIds' => $lineIds,
            'statusId' => $statusId,
        ];
    }

    /**
     * May a NEW order be created directly into this status?
     *
     * The rule, asked once and answered here: a status that requires payment
     * cannot be satisfied by an order that does not exist yet, so creating into
     * it is refused, unless the status itself permits the unpaid exception, in
     * which case it is allowed and recorded as one.
     *
     * PUBLIC BECAUSE THE OPERATOR IS OFFERED A CHOICE. The builder lists the
     * statuses an order may land in, and it must list exactly the ones this
     * class would accept, asking the same question rather than restating the
     * rule, so a screen can never offer a status that creation then refuses.
     *
     * @param int $statusId Status PK.
     *
     *
     * @since  2.0.0
     */
    public static function mayCreateInto(int $statusId): bool
    {
        if (!self::statusRequiresPayment($statusId)) {
            return true;
        }

        return self::statusAllowsUnpaidException($statusId);
    }

    /**
     * Whether entering this status requires the order to be paid.
     *
     * @param int $statusId Status PK.
     *
     *
     * @since  2.0.0
     */
    private static function statusRequiresPayment(int $statusId): bool
    {
        return self::statusFlag($statusId, 'requires_paid');
    }

    /**
     * Whether this status lets an unpaid order in as a recorded exception.
     *
     * @param int $statusId Status PK.
     *
     *
     * @since  2.0.0
     */
    private static function statusAllowsUnpaidException(int $statusId): bool
    {
        return self::statusFlag($statusId, 'allow_unpaid_exception');
    }

    /**
     * Read one gate flag off a status.
     *
     * @param int $statusId Status PK.
     * @param string $column Flag column.
     *
     *
     * @since  2.0.0
     */
    private static function statusFlag(int $statusId, string $column): bool
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName($column))
                ->from($db->quoteName('#__alfa_orders_statuses'))
                ->where($db->quoteName('id') . ' = ' . $statusId),
        );

        return (int) $db->loadResult() === 1;
    }

    /**
     * Insert the `#__alfa_orders` row from the draft.
     *
     * @param object $db Database driver.
     * @param array $draft The order draft.
     * @param int $statusId Resolved landing status.
     * @param Currency $currency The order's currency: the draft's, else the component's default.
     *
     * @return int New order PK.
     *
     * @since  2.0.0
     */
    private static function insertOrder(object $db, array $draft, int $statusId, Currency $currency): int
    {
        $now = Factory::getDate('now', 'UTC')->toSql();
        $userId = (int) ($draft['id_user'] ?? 0);
        $createdBy = (int) ($draft['created_by'] ?? self::currentUserId());
        $currencyId = $currency->getId();

        $order = new stdClass();
        $order->id_user = $userId;

        // CUSTOMER SNAPSHOT: who placed the order, written once, here. The
        // draft may carry it (the checkout knows what the guest typed);
        // otherwise a member is read from the account and a guest from the
        // delivery record the draft points at.
        $snapshot = self::customerSnapshot(db: $db, draft: $draft, userId: $userId);
        $order->customer_name = mb_substr($snapshot['customer_name'], 0, 400);
        $order->customer_email = mb_substr($snapshot['customer_email'], 0, 254);
        $order->customer_is_guest = (int) $snapshot['customer_is_guest'];

        if (!empty($snapshot['account_missing'])) {
            $order->id_user = null;
        }

        $order->id_currency = $currencyId;

        // THE SCALE THIS ORDER'S MONEY MEANS, FROZEN HERE AND NEVER AGAIN.
        //
        // The currency TABLE is configuration for NEW monetary facts; it is not
        // authority over facts already made. Without this column, editing a
        // currency from two decimal places to none turned an order owed 10.40
        // with 10.36 collected from `partial` into `paid` (measured) with no
        // order row touched and no writer run. That drove status transitions
        // and document auto-issue, so a display preference was a fiscal event.
        //
        // Write-once: nothing may change it afterwards, and there is no runtime
        // fallback to the live row for a record that lacks it.
        $order->currency_scale = $currency->getDecimalPlaces();
        $order->conversion_rate = (float) ($draft['conversion_rate'] ?? 1.0);
        $order->id_address_delivery = (int) ($draft['id_address_delivery'] ?? 0) ?: null;
        $order->id_address_invoice = (int) ($draft['id_address_invoice'] ?? 0) ?: null;
        $order->id_payment_method = (int) ($draft['id_payment_method'] ?? 0);
        $order->id_shipment_method = (int) ($draft['id_shipment_method'] ?? 0);
        $order->id_order_status = $statusId;
        $order->payment_method_name = (string) ($draft['payment_method_name'] ?? '');
        $order->shipment_method_name = (string) ($draft['shipment_method_name'] ?? '');
        $order->payment_method_type = (string) ($draft['payment_method_type'] ?? '');
        $order->shipment_method_type = (string) ($draft['shipment_method_type'] ?? '');
        $order->id_payment_currency = $currencyId;
        $order->id_language = (int) ($draft['id_language'] ?? 1);

        // Guest order-tracking key: same contract as checkout placement.
        $order->secure_key = bin2hex(random_bytes(16));

        $order->ip_address = isset($draft['ip_address']) ? (string) $draft['ip_address'] : null;
        $order->customer_note = (string) ($draft['customer_note'] ?? '');
        $order->note = (string) ($draft['note'] ?? '');
        $order->source = (string) $draft['source'];
        // The other system's id of the order, both or neither (OrderExternalReference); unique in the database.
        $order->external_source = isset($draft['external_source']) ? (string) $draft['external_source'] : null;
        $order->external_reference = isset($draft['external_reference']) ? (string) $draft['external_reference'] : null;
        $order->state = 1;
        $order->checked_out = 0;
        $order->checked_out_time = $db->getNullDate();
        $order->created = $now;
        $order->modified = $now;
        $order->created_by = $createdBy;
        $order->modified_by = $createdBy;

        $db->insertObject('#__alfa_orders', $order, 'id');

        return (int) $order->id;
    }

    /**
     * The money of one draft line: the OrderLineMoney it carries, or the one its stated money is read as.
     *
     * @param int|string $index The line's key in the draft, for the refusal.
     * @param array $line One draft line.
     * @param Currency $currency The order's currency, at the scale it freezes.
     *
     * @throws RuntimeException When the line's money is not an OrderLineMoney or not stated whole.
     *
     * @since  3.0.0
     */
    private static function lineMoney(int|string $index, array $line, Currency $currency): OrderLineMoney
    {
        if (\array_key_exists('money', $line)) {
            if (!$line['money'] instanceof OrderLineMoney) {
                throw new RuntimeException("OrderCreator: line {$index} carries money that is not an OrderLineMoney.");
            }

            return $line['money'];
        }

        try {
            return OrderLineMoney::ofStatedLine(line: $line, currency: $currency);
        } catch (DomainException|InvalidArgumentException $e) {
            throw new RuntimeException("OrderCreator: line {$index}: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Insert one `#__alfa_order_items` line from explicit draft data.
     *
     * The line's money columns are its OrderLineMoney's ({@see OrderLineMoney::toColumns()}), as every writer of an
     * order line takes them: each figure the exact decimal text of its column, the whole-line authority beside the
     * final amounts. Nothing here prices or reads a money key of the draft.
     *
     * @param object $db Database driver.
     * @param int $orderId Parent order PK.
     * @param array $draft The order draft (for line-level defaults).
     * @param array $line One draft line.
     * @param array<string, float|string|null> $columns The line's money columns.
     *
     * @return int New order-item PK.
     *
     * @since  2.0.0
     */
    private static function insertLine(object $db, int $orderId, array $draft, array $line, array $columns): int
    {
        $combinationId = (int) ($line['id_combination'] ?? 0) ?: null;

        $name = (string) ($line['name'] ?? '');

        if ($name === '') {
            $name = json_encode(
                ItemFieldsSnapshot::freezeItemName((int) $line['id_item'], $combinationId),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            );
        }

        $row = new stdClass();
        $row->id_item = (int) $line['id_item'];
        $row->id_order = $orderId;
        $row->id_combination = $combinationId;
        $row->id_shipment_method = (int) ($line['id_shipment_method'] ?? ($draft['id_shipment_method'] ?? 0));
        $row->name = $name;
        $row->sku = $line['sku'] ?? null;
        $row->gtin = $line['gtin'] ?? null;
        $row->mpn = $line['mpn'] ?? null;
        $row->weight = (float) ($line['weight'] ?? 0);
        $row->quantity = (int) $line['quantity'];

        foreach ($columns as $column => $value) {
            $row->{$column} = $value;
        }

        $row->tax_rate = (float) ($line['tax_rate'] ?? 0);
        // The applied tax's name, whole (the column is text): a combined rules' name joined with ' + ' can
        // pass 255 characters, and a name on a fiscal document is never shortened.
        $row->tax_name = (string) ($line['tax_name'] ?? '');

        $db->insertObject('#__alfa_order_items', $row, 'id');

        return (int) $row->id;
    }

    /**
     * Fit an applied-tax name to a column of TAX_NAME_MAX characters, and say so when it did not fit: a helper for a
     * plugin that keeps a copy of the name in a column of its own of that width (the Subscriptions plugin does).
     *
     * Core no longer calls it: the order line's tax name is text and every core writer stores the name whole,
     * because a combined rules' name joined with ' + ' (PriceComputationEngine::processTaxes()) can pass 255
     * characters and a name on a fiscal document is never shortened. The name is cut only when it cannot fit, and the
     * cut is logged with enough of the original to identify the rule that produced it; log only, never
     * enqueueMessage().
     *
     * @param string $name The applied tax name as the pricing layer produced it.
     * @param string $context Where the line is being written, for the log.
     *
     * @return string The name as it will be stored.
     *
     * @since  2.0.0
     */
    public static function clampTaxName(string $name, string $context): string
    {
        $length = mb_strlen($name);

        if ($length <= self::TAX_NAME_MAX) {
            return $name;
        }

        Log::add(
            entry:    'Tax name was ' . $length . ' characters, longer than order_items.tax_name holds ('
                      . self::TAX_NAME_MAX . '), stored clamped so the sale survives (' . $context
                      . '). Starts with: ' . mb_substr($name, 0, 60) . '...',
            priority: Log::WARNING,
            category: 'com_alfa.orders',
        );

        return mb_substr($name, 0, self::TAX_NAME_MAX);
    }

    /**
     * The customer snapshot for a new order.
     *
     * @param object $db Database driver.
     * @param array $draft The order draft (may carry customer_name / customer_email).
     * @param int $userId The order's account id (0 = guest).
     *
     * @return array{customer_name: string, customer_email: string, customer_is_guest: int}
     *
     * @since  2.0.0
     */
    private static function customerSnapshot(object $db, array $draft, int $userId): array
    {
        if (isset($draft['customer_name']) || isset($draft['customer_email'])) {
            return [
                'customer_name' => trim((string) ($draft['customer_name'] ?? '')),
                'customer_email' => trim((string) ($draft['customer_email'] ?? '')),
                'customer_is_guest' => $userId > 0 ? 0 : 1,
            ];
        }

        if ($userId > 0) {
            $snapshot = OrderIdentity::snapshotFromUser($userId);

            if ($snapshot['customer_name'] !== '' || $snapshot['customer_email'] !== '') {
                return $snapshot;
            }

            // The account is gone (a renewal after the customer deleted it):
            // the delivery record is what is left of the identity, and the
            // order must not point at an id a future account could inherit.
            Log::add('Order draft for user #' . $userId . ' whose account no longer exists; identity taken from the delivery record.', Log::WARNING, 'com_alfa.orders');
        }

        $deliveryId = (int) ($draft['id_address_delivery'] ?? 0);
        $record = null;

        if ($deliveryId > 0) {
            $record = $db->setQuery(
                $db->getQuery(true)
                    ->select('*')
                    ->from($db->quoteName('#__alfa_user_info'))
                    ->where($db->quoteName('id') . ' = ' . $deliveryId),
            )->loadObject() ?: null;
        }

        $snapshot = OrderIdentity::snapshotFromDetails($record);

        if ($userId > 0) {
            $snapshot['customer_is_guest'] = 0;
            $snapshot['account_missing'] = true;
        }

        return $snapshot;
    }

    /**
     * Write the order-created activity entry (same shape as checkout's).
     *
     * @param object $db Database driver (unused; the shared writer owns
     *                   its own connection).
     * @param int $orderId New order PK.
     * @param int $statusId Landing status.
     * @param array $draft The order draft (source tag, actor).
     *
     * @since  2.0.0
     */
    private static function logCreation(object $db, int $orderId, int $statusId, array $draft): void
    {
        // Through the shared writer: bounded fields, one severity policy and
        // one place that knows what a lost audit record means. Strict, because
        // creation is still inside its transaction and can roll back whole.
        if (!empty($draft['__unpaid_exception'])) {
            OrderModel::logOrderActivityStrict(
                $orderId,
                'order.unpaid_exception',
                'Created directly in a status that requires payment',
                ['status' => $statusId],
            );
        }

        OrderModel::logOrderActivityStrict(
            $orderId,
            'order.created',
            'Order created',
            [
                'source' => (string) $draft['source'],
                'initial_status' => $statusId,
                'actor_name' => (string) ($draft['actor_name'] ?? 'System'),
                // A shopper's cart staff took over and placed: the takeover writes its own entry in the action log.
                'taken_over' => !empty($draft['taken_over']),
            ],
        );
    }

    /**
     * Component default currency id (ISO number param -> currency PK).
     *
     * @param object $db Database driver.
     *
     * @throws RuntimeException When the configured currency does not exist.
     *
     * @since  2.0.0
     */
    private static function defaultCurrencyId(object $db): int
    {
        $number = (int) ComponentHelper::getParams('com_alfa')
            ->get('default_currency', self::DEFAULT_CURRENCY_NUMBER);

        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__alfa_currencies'))
            ->where($db->quoteName('number') . ' = :number')
            ->bind(':number', $number);

        $db->setQuery(query: $query);
        $currencyId = (int) $db->loadResult();

        if ($currencyId <= 0) {
            throw new RuntimeException('OrderCreator: default currency (' . $number . ') not found.');
        }

        return $currencyId;
    }

    /**
     * Current identity id, tolerant of console contexts.
     *
     * @since  2.0.0
     */
    private static function currentUserId(): int
    {
        try {
            return (int) (Factory::getApplication()->getIdentity()->id ?? 0);
        } catch (Throwable) {
            return 0;
        }
    }
}
