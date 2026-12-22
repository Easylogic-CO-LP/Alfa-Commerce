<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Order;

use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderTotalHelper;
use Alfa\Component\Alfa\Administrator\Helper\RoleRegistry;
use Alfa\Component\Alfa\Administrator\Service\Download\Entitlements;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\LineChoices;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrency;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderFacts;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderIdentity;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderLanguage;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStatusEmail;
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Summary\SummaryRow;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\ParameterType;

\defined('_JEXEC') or die;

/**
 * The order-completed page's order: the site read service and the one read-only value
 * it returns.
 *
 * WHO MAY SEE IT. access() answers for an order opened by its keyed address: the key is
 * compared with the order's own by hash_equals, and a wrong key, an order with no key, or
 * a missing order is refused. A guest order (no account, or an account that no longer
 * exists) needs the key alone; a customer account's order needs the key and that customer
 * logged in, as DownloadController judges a download. Asked with no key, it answers for a
 * customer's own order opened from their account: that customer logged in, by the order's
 * account alone, never an order in the trash. Never by e-mail or name.
 *
 * WHAT IT HOLDS. read() reads the order once, in a handful of batched reads, into the
 * value the template prints and nothing else: the number, the date, the status's name as
 * a customer reads it, the lines with their chosen options, the summary rows (OrderSummary::rows(), the
 * order's frozen money), the delivery and invoice addresses, the two method names the
 * order recorded, the payment state from the payments balance, the e-mail the
 * confirmation went to or is on its way to, whether the links of its downloads went or go
 * with it, the parcels the shop gave a tracking number and the sales documents the
 * customer reads (OrderDocuments). Never the phone, the notes, the IP address, a
 * transaction id or payment reference, a staff field or the key.
 *
 * It only reads. Nothing here writes, so a reload of the page repeats nothing. It logs
 * nothing either: the key never reaches a log.
 *
 * @since  2.2.0
 */
final class OrderConfirmation
{
    /** The visitor may see the order. @since 2.2.0 */
    public const GRANTED = 'granted';

    /** The order is a customer account's, and nobody is logged in. @since 2.2.0 */
    public const LOGIN = 'login';

    /** Not available to this visitor. @since 2.2.0 */
    public const REFUSED = 'refused';

    /** Payment state: the order is paid. @since 2.2.0 */
    public const PAID = 'paid';

    /** Payment state: part of what the order asks is held. @since 2.2.0 */
    public const PARTLY_PAID = 'partly_paid';

    /** Payment state: nothing has been taken yet. @since 2.2.0 */
    public const AWAITING_PAYMENT = 'awaiting_payment';

    /** Payment state: what was taken has been given back. @since 2.2.0 */
    public const REFUNDED = 'refunded';

    /**
     * @param int $id The order id.
     * @param string $number The number the customer knows the order by: its id (EmailService::orderNumber()).
     * @param string $created When the order was placed, UTC, as stored.
     * @param string $status The name a customer reads for the order's status, in the current language
     *                       (OrderStatusHelper::customerName()).
     * @param object[] $lines Each line: name, options (LineChoices::printed()), quantity, total (Money).
     * @param SummaryRow[] $summary The money summary rows.
     * @param object[] $delivery The delivery address: each field shown, label and value.
     * @param object[] $invoice The invoice address, read the same way.
     * @param string $shipment The shipping method's name as the order recorded it.
     * @param string $payment The payment method's name as the order recorded it.
     * @param string $paymentState One of the payment state constants; '' when the order asks for nothing.
     * @param string $email The address the confirmation went to, or is on its way to; '' when none was sent and none
     *                      is on its way (the status tells the customer nothing, mail is off, it was refused).
     * @param bool $emailSent Whether it went; false while it is on its way.
     * @param bool $downloads Whether the order carries downloads ready to serve whose links went to the customer, or go
     *                        with an e-mail on its way.
     * @param bool $downloadsSent Whether the links went; false while they are on their way.
     * @param string $gateway The gateway of record: the plugin element the order recorded; '' for none.
     * @param int $statusId The order's status.
     * @param int $accountId The customer account the order is of; 0 for a guest's order.
     * @param object[] $documents The sales documents the customer reads (OrderDocuments::of()): each id, type,
     *                            number, date, voided, url.
     * @param object[] $parcels The parcels the shop gave a tracking number, in the order they were added: each
     *                          carrier (the carrier's name, else the shipping method's) and tracking.
     * @param object $order The order row.
     * @param object $subject The order as the gateway's event hands it: the row with its lines and its totals.
     * @param object|null $method The payment method record, the gateway's event argument; null when it is gone.
     *
     * @since  2.2.0
     */
    private function __construct(
        public readonly int $id,
        public readonly string $number,
        public readonly string $created,
        public readonly string $status,
        public readonly array $lines,
        public readonly array $summary,
        public readonly array $delivery,
        public readonly array $invoice,
        public readonly string $shipment,
        public readonly string $payment,
        public readonly string $paymentState,
        public readonly string $email,
        public readonly bool $emailSent,
        public readonly bool $downloads,
        public readonly bool $downloadsSent,
        public readonly string $gateway,
        public readonly int $statusId,
        public readonly int $accountId,
        public readonly array $parcels,
        public readonly array $documents,
        private readonly object $order,
        private readonly object $subject,
        private readonly ?object $method,
    ) {
    }

    /**
     * Whether a visitor may see an order opened by its keyed address. An order in the trash is refused like an order
     * that is not there: staff have taken it off the shop.
     *
     * @param int $orderId The order id the address carries.
     * @param string $key The key the address carries; '' for a customer's own order opened from their account.
     * @param int $viewerId The logged-in user, 0 for a guest.
     *
     * @return string self::GRANTED, self::LOGIN or self::REFUSED.
     *
     * @since  2.2.0
     */
    public static function access(int $orderId, string $key, int $viewerId): string
    {
        if ($orderId <= 0) {
            return self::REFUSED;
        }

        $db = self::db();
        $row = $db->setQuery(
            $db->getQuery(true)
                ->select([$db->quoteName('o.secure_key'), $db->quoteName('o.state'), $db->quoteName('u.id', 'account')])
                ->from($db->quoteName('#__alfa_orders', 'o'))
                ->join('LEFT', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = ' . $db->quoteName('o.id_user'))
                ->where($db->quoteName('o.id') . ' = :id')
                ->where($db->quoteName('o.state') . ' != -2')
                ->bind(':id', $orderId, ParameterType::INTEGER),
        )->loadObject();

        // A customer's own order from their account: the order's account, logged in. No key, so nothing else opens it.
        if ($key === '') {
            $owner = (int) ($row->account ?? 0);

            return $owner > 0 && $viewerId === $owner && (int) ($row->state ?? 0) !== -2 ? self::GRANTED : self::REFUSED;
        }

        $stored = (string) ($row->secure_key ?? '');

        if ($stored === '' || !hash_equals($stored, $key)) {
            return self::REFUSED;
        }

        // An order whose account no longer exists is judged as a guest order: its key
        // alone, never a login nobody can complete.
        $owner = (int) ($row->account ?? 0);

        if ($owner === 0) {
            return self::GRANTED;
        }

        if ($viewerId === 0) {
            return self::LOGIN;
        }

        return $viewerId === $owner ? self::GRANTED : self::REFUSED;
    }

    /**
     * The address of an order's page for its customer, absolute, for the customer's e-mails: an account's order opens
     * its page in the account (the customer logs in; no key travels); a guest's order opens the keyed page, its id and
     * key, as the guest's download links carry the key. The order is the one page a guest reaches. The address names
     * the order's language, so the page is the one under that language's menu item wherever the e-mail is sent from:
     * built elsewhere, the router would take the menu item of one language under the prefix of another, which is no
     * page at all.
     *
     * @param object $order The order's row (id, id_user, secure_key, id_language).
     *
     * @return string '' for a guest's order that carries no key.
     *
     * @since  3.0.0
     */
    public static function pageUrl(object $order): string
    {
        $orderId = (int) ($order->id ?? 0);
        $key = (string) ($order->secure_key ?? '');

        if ($orderId <= 0) {
            return '';
        }

        if ((int) ($order->id_user ?? 0) > 0) {
            $url = 'index.php?option=com_alfa&view=order&id=' . $orderId;
        } elseif ($key !== '') {
            $url = 'index.php?option=com_alfa&view=cart&layout=default_order_completed&id=' . $orderId . '&key=' . rawurlencode($key);
        } else {
            return '';
        }

        return Route::link(client: 'site', url: $url . OrderLanguage::linkSuffix(order: $order), xhtml: false, absolute: true);
    }

    /**
     * The key of an order, for the arrival address's redirect to the keyed one.
     *
     * @param int $orderId The order the checkout just completed.
     *
     * @return string '' when the order is gone or carries no key.
     *
     * @since  2.2.0
     */
    public static function keyOf(int $orderId): string
    {
        if ($orderId <= 0) {
            return '';
        }

        $db = self::db();

        return (string) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('secure_key'))
                ->from($db->quoteName('#__alfa_orders'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $orderId, ParameterType::INTEGER),
        )->loadResult();
    }

    /**
     * Read an order into the page's value. Access is the caller's to decide first.
     *
     * @param int $orderId The order.
     *
     * @return self|null Null when there is no such order.
     *
     * @since  2.2.0
     */
    public static function read(int $orderId): ?self
    {
        if ($orderId <= 0) {
            return null;
        }

        $db = self::db();
        $order = $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_orders'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $orderId, ParameterType::INTEGER),
        )->loadObject();

        if (!\is_object($order)) {
            return null;
        }

        $currency = OrderCurrency::ofRow(orderId: $orderId, currencyId: $order->id_currency ?? null, scale: $order->currency_scale ?? null);

        // The lines with their chosen options, names in the current language (two reads).
        $items = OrderHelper::getOrderItems($orderId, $currency);

        // The rows the order's totals are summed from, as OrderTotalHelper reads them:
        // the active shipments, the frozen rules in the order they were applied, the
        // frozen contributions in their sort order.
        $shipments = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['shipping_cost_tax_incl', 'shipping_cost_tax_excl', 'shipping_tax_rate', 'shipping_tax_parts']))
                ->from($db->quoteName('#__alfa_order_shipments'))
                ->where($db->quoteName('id_order') . ' = ' . $orderId)
                ->where(OrderTotalHelper::activeShipmentsWhere($db)),
        )->loadObjectList() ?: [];
        $rules = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['name', 'code', 'value_tax_excl', 'value_tax_incl', 'discount_class', 'free_shipping']))
                ->from($db->quoteName('#__alfa_order_cart_rule'))
                ->where($db->quoteName('id_order') . ' = ' . $orderId)
                ->where($db->quoteName('deleted') . ' = 0')
                ->order($db->quoteName('id_order_cart_rule') . ' ASC'),
        )->loadObjectList() ?: [];
        $contributions = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['name', 'amount_tax_incl', 'amount_tax_excl']))
                ->from($db->quoteName('#__alfa_order_contributions'))
                ->where($db->quoteName('id_order') . ' = ' . $orderId)
                ->order([$db->quoteName('sort_order') . ' ASC', $db->quoteName('id') . ' ASC']),
        )->loadObjectList() ?: [];

        $breakdown = OrderTotalHelper::exactFromArrays(items: $items, shipments: $shipments, discounts: $rules, contributions: $contributions);
        $addresses = self::addresses(order: $order);

        // What the customer was e-mailed: the pages never say that something was sent which was not.
        $mail = OrderStatusEmail::toCustomer(orderId: $orderId);
        $address = OrderIdentity::notificationEmail($order);
        $coming = $mail['coming'] && $address !== '';
        $granted = self::downloadsGranted(orderId: $orderId);
        $linksSent = $granted !== '' && $mail['at'] >= $granted;

        // The order the gateway is handed: its lines and its totals with it, as the payment page's order has them.
        $subject = clone $order;
        $subject->currency = $currency;
        $subject->items = $items;
        OrderTotalHelper::attach(order: $subject, totals: $breakdown, currency: $currency);

        return new self(
            id: $orderId,
            number: EmailService::orderNumber(order: $order),
            created: (string) ($order->created ?? ''),
            status: OrderStatusHelper::customerName(statusId: (int) ($order->id_order_status ?? 0)),
            lines: array_map(
                static fn (object $item): object => (object) [
                    'name' => (string) $item->name,
                    'options' => LineChoices::printed(line: $item),
                    'quantity' => (int) $item->quantity,
                    'total' => $item->total_price_tax_incl,
                ],
                $items,
            ),
            summary: OrderSummary::rows(
                breakdown: $breakdown,
                lines: $items,
                shipments: $shipments,
                rules: $rules,
                contributions: $contributions,
                currency: $currency,
            ),
            delivery: $addresses['delivery'],
            invoice: $addresses['invoice'],
            shipment: (string) ($order->shipment_method_name ?? ''),
            payment: (string) ($order->payment_method_name ?? ''),
            paymentState: self::paymentState(orderId: $orderId, total: Money::of($breakdown->grand_total_tax_incl, $currency)),
            email: $mail['address'] !== '' ? $mail['address'] : ($coming ? $address : ''),
            emailSent: $mail['address'] !== '',
            downloads: $linksSent || ($granted !== '' && $coming),
            downloadsSent: $linksSent,
            gateway: (string) ($order->payment_method_type ?? ''),
            statusId: (int) ($order->id_order_status ?? 0),
            accountId: (int) ($order->id_user ?? 0),
            parcels: self::parcels(orderId: $orderId),
            documents: OrderDocuments::of(order: $order),
            order: $order,
            subject: $subject,
            method: self::method(methodId: (int) ($order->id_payment_method ?? 0)),
        );
    }

    /**
     * The subject of the gateway's completion view: the order with its lines and its totals, which the gateways read
     * through the Order reader (getOrder()). A copy, so a handler cannot change what the page shows.
     *
     * @since  2.2.0
     */
    public function gatewaySubject(): object
    {
        return clone $this->subject;
    }

    /**
     * The address of the order's Pay now, while its buyer may pay it again (PayAgain): the order's payment step, never
     * a new order; '' while it may not.
     *
     * @since  3.0.0
     */
    public function payAgainUrl(): string
    {
        return PayAgain::verdictFor(order: $this->order) === PayAgain::OPEN ? PayAgain::link(order: $this->order) : '';
    }

    /**
     * The payment method record handed to the gateway's completion view (its settings
     * decoded), as the storefront hands it everywhere else; null when the method is gone.
     *
     * @since  2.2.0
     */
    public function gatewayMethod(): ?object
    {
        return $this->method === null ? null : clone $this->method;
    }

    /**
     * The order's delivery and invoice addresses as the page shows them: each field the
     * checkout section asks, with its label in the current language and its value, the
     * place fields by their place's name. Phone fields and the e-mail are not shown (the
     * confirmation line names the e-mail). An invoice that bills to the delivery record
     * reads that record.
     *
     * @param object $order The order row.
     *
     * @return array{delivery: object[], invoice: object[]}
     *
     * @since  2.2.0
     */
    private static function addresses(object $order): array
    {
        $deliveryId = (int) ($order->id_address_delivery ?? 0);
        $invoiceId = (int) ($order->id_address_invoice ?? 0);
        $invoiceId = $invoiceId > 0 ? $invoiceId : $deliveryId;
        $ids = array_values(array_unique(array_filter([$deliveryId, $invoiceId])));
        $records = [];

        if ($ids !== []) {
            $db = self::db();
            $records = $db->setQuery(
                $db->getQuery(true)
                    ->select('*')
                    ->from($db->quoteName('#__alfa_user_info'))
                    ->whereIn($db->quoteName('id'), $ids),
            )->loadObjectList('id') ?: [];
        }

        $customerId = (int) ($order->id_user ?? 0);
        $sections = [
            'delivery' => [$records[$deliveryId] ?? null, FieldsHelper::getFields('cart.shipping', null, $customerId)],
            'invoice' => [$records[$invoiceId] ?? null, FieldsHelper::getFields('cart.billing', null, $customerId)],
        ];

        // The places both addresses name, read once whatever their state: a place
        // unpublished since keeps its name on an order made with it.
        $placeIds = [];

        foreach ($sections as [$record, $fields]) {
            foreach ($fields as $field) {
                if ($record !== null && (string) ($field->type ?? '') === FieldsHelper::PLACE_FIELD_TYPE) {
                    $placeIds[] = (int) ($record->{$field->field_name} ?? 0);
                }
            }
        }

        $places = self::placeLabels(placeIds: $placeIds);
        $result = [];

        foreach ($sections as $name => [$record, $fields]) {
            $result[$name] = $record === null ? [] : self::addressFields(record: $record, fields: $fields, places: $places);
        }

        return $result;
    }

    /**
     * One address record's shown fields, in the checkout's order.
     *
     * @param object $record The #__alfa_user_info row.
     * @param object[] $fields The section's checkout fields.
     * @param array<int, string> $places Place id => its label.
     *
     * @return object[] Each: label, value.
     *
     * @since  2.2.0
     */
    private static function addressFields(object $record, array $fields, array $places): array
    {
        $shown = [];

        foreach ($fields as $field) {
            $role = (string) ($field->role ?? '');
            $type = (string) ($field->type ?? '');

            if ($type === 'tel' || $role === RoleRegistry::PHONE || $role === RoleRegistry::EMAIL) {
                continue;
            }

            $raw = trim((string) ($record->{$field->field_name} ?? ''));

            if ($raw === '' || $raw === '[]') {
                continue;
            }

            $value = match ($type) {
                FieldsHelper::PLACE_FIELD_TYPE => $places[(int) $raw] ?? '',
                'choice' => self::choiceText(field: $field, raw: $raw),
                default => $raw,
            };

            if ($value === '') {
                continue;
            }

            $label = trim((string) ($field->field_label ?? ''));

            $shown[] = (object) [
                'label' => $label !== '' || $role === '' ? $label : RoleRegistry::labelFallback($role),
                'value' => $value,
            ];
        }

        return $shown;
    }

    /**
     * A choice field's stored value as its options' labels in the current language, as
     * the field's own display layout words it.
     *
     * @param object $field The field row.
     * @param string $raw The stored value: one option value, or a JSON list of them.
     *
     * @since  2.2.0
     */
    private static function choiceText(object $field, string $raw): string
    {
        $params = MultilingualHelper::collapseToCurrent(json_decode((string) ($field->params ?? ''), true) ?: []);
        $labels = [];

        foreach ((array) ($params['options'] ?? []) as $option) {
            $option = (array) $option;
            $labels[(string) ($option['value'] ?? '')] = (string) ($option['text'] ?? '');
        }

        $values = json_decode($raw, true);
        $values = \is_array($values) ? $values : [$raw];

        return implode(', ', array_map(static fn ($value): string => $labels[(string) $value] ?? (string) $value, $values));
    }

    /**
     * Places by their label in the language of the page: the name, followed by its parents' up to the country
     * ("Larisa, Greece"), as the country field labels a place. One read per level ({@see PlaceTree::labels()}).
     *
     * @param int[] $placeIds The places wanted.
     *
     * @return array<int, string>
     *
     * @since  2.2.0
     */
    private static function placeLabels(array $placeIds): array
    {
        return PlaceTree::labels(placeIds: $placeIds);
    }

    /**
     * The order's recorded payment state, from the payments balance (OrderFacts): words
     * that never claim a payment the ledger does not hold. An authorisation not yet
     * captured is not a payment. An order that asks for nothing has no state to state.
     * "Partly paid" only while the shop still holds something of it: with nothing held
     * (a payment charged back in full, say) and a balance due, the order awaits payment.
     *
     * @param int $orderId The order.
     * @param Money $total What the order asks, the canonical total.
     *
     * @since  2.2.0
     */
    private static function paymentState(int $orderId, Money $total): string
    {
        $db = self::db();
        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'payment_type', 'transaction_status', 'amount', 'id_refunded_payment', 'id_reversed_payment']))
                ->from($db->quoteName('#__alfa_order_payments'))
                ->where($db->quoteName('id_order') . ' = ' . $orderId),
        )->loadObjectList() ?: [];

        $facts = OrderFacts::fromRows($total, $rows, $total->getCurrency());
        $partly = $facts->money->still_held->isPositive() ? self::PARTLY_PAID : self::AWAITING_PAYMENT;

        return match ((string) $facts->payment_status) {
            'paid' => self::PAID,
            'partial' => $partly,
            'refunded' => self::REFUNDED,
            'partially_refunded' => $facts->is_paid ? self::PAID : $partly,
            default => $facts->is_paid ? '' : self::AWAITING_PAYMENT,
        };
    }

    /**
     * The parcels the shop gave a tracking number: its carrier's name (the carrier the parcel went with, else the
     * shipping method's name) and the number, for each parcel that is not cancelled or returned, in the order they were
     * added.
     *
     * @param int $orderId The order.
     *
     * @return object[] Each: carrier, tracking.
     *
     * @since  3.0.0
     */
    private static function parcels(int $orderId): array
    {
        $db = self::db();
        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['carrier_name', 'shipment_method_name', 'tracking_number']))
                ->from($db->quoteName('#__alfa_order_shipments'))
                ->where($db->quoteName('id_order') . ' = ' . $orderId)
                ->where(OrderTotalHelper::activeShipmentsWhere($db))
                ->where($db->quoteName('tracking_number') . ' IS NOT NULL')
                ->where($db->quoteName('tracking_number') . ' != ' . $db->quote(''))
                ->order($db->quoteName('id') . ' ASC'),
        )->loadObjectList() ?: [];

        return array_map(
            static function (object $row): object {
                $carrier = trim((string) ($row->carrier_name ?? ''));

                return (object) [
                    'carrier' => $carrier !== '' ? $carrier : trim((string) ($row->shipment_method_name ?? '')),
                    'tracking' => trim((string) $row->tracking_number),
                ];
            },
            $rows,
        );
    }

    /**
     * When the newest of the order's downloads that are ready to serve was granted: an e-mail that went to the customer
     * since carries their links. Only the notice is shown here (composing the links would rotate their tokens).
     *
     * @param int $orderId The order.
     *
     * @return string UTC, as stored; '' when no download is ready to serve.
     *
     * @since  3.0.1
     */
    private static function downloadsGranted(int $orderId): string
    {
        $granted = '';

        foreach (Entitlements::getForOrder(orderId: $orderId) as $entitlement) {
            if (Entitlements::isServable(status: (int) $entitlement->status)) {
                $granted = max($granted, (string) $entitlement->granted_at);
            }
        }

        return $granted;
    }

    /**
     * The payment method record, its settings decoded and its name in the current
     * language, as the storefront reads a method (AlfaHelper::loadMethods()).
     *
     * @param int $methodId The order's payment method.
     *
     * @since  2.2.0
     */
    private static function method(int $methodId): ?object
    {
        if ($methodId <= 0) {
            return null;
        }

        $db = self::db();
        $query = $db->getQuery(true)
            ->select('m.*')
            ->from($db->quoteName('#__alfa_payments', 'm'))
            ->where($db->quoteName('m.id') . ' = ' . $methodId);

        MultilingualHelper::addMultilingualJoinToQuery(
            query: $query,
            mainAlias: 'm',
            mainPrimaryColumn: 'id',
            langTableBase: '#__alfa_payments',
            langPrimaryColumn: 'id_payment',
            fields: ['name', 'description'],
        );

        $method = $db->setQuery($query)->loadObject();

        if (!\is_object($method)) {
            return null;
        }

        $method->params = json_decode((string) ($method->params ?? ''), true) ?: [];

        return $method;
    }

    /**
     * The database.
     *
     * @since  2.2.0
     */
    private static function db(): DatabaseDriver
    {
        return Factory::getContainer()->get('DatabaseDriver');
    }
}
