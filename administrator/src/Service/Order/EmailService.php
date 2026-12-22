<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\EmailLayouts;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\InstalledLanguage;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderTotalHelper;
use Alfa\Component\Alfa\Administrator\Helper\RoleRegistry;
use Alfa\Component\Alfa\Administrator\Helper\SiteAddress;
use Alfa\Component\Alfa\Administrator\Model\FormfieldsModel;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\AccountSearch;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentWords;
use Alfa\Component\Alfa\Administrator\Service\Document\PdfRenderer;
use Alfa\Component\Alfa\Administrator\Service\Download\Entitlements;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Site\Helper\PriceDisplay;
use Alfa\Component\Alfa\Site\Service\Order\Order;
use Alfa\Component\Alfa\Site\Service\Order\OrderConfirmation;
use Alfa\Component\Alfa\Site\Service\Order\PayAgain;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxBreakdown;
use Exception;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\Exception\MailDisabledException;
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Mail\MailHelper;
use Joomla\Database\ParameterType;
use PHPMailer\PHPMailer\Exception as MailerException;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * EmailService
 *
 * Sends status-change notification emails using the per-status,
 * per-language templates configured on `#__alfa_orders_statuses` +
 * `#__alfa_orders_statuses_<langtag>`.
 *
 * Public entry points:
 *
 *   EmailService::deliverForStatus(int $orderId, int $statusId, callable $attempt, callable $outcome): void
 *     one recipient at a time, each recipient's outcome reported as it comes (sent, failed before or at the
 *     server's answer, or unknown: handed over with no answer). The order's status e-mail and placement e-mail
 *     tasks send through it.
 *
 * A status change queues the order.status_email task, which sends
 * through deliverForStatus() once the change has committed; a mail failure is
 * recorded on that task and never touches the order.
 *
 * The order screen's Send payment link sends through sendPaymentLink(): the customer alone, the link to pay the order
 * again, its outcome answered at once.
 *
 * Token catalogue (see availableTokens() for the live list shown in the
 * admin picker):
 *
 *   Order   - {order_id}, {order_number}, {order_date}, {status},
 *             {status_customer}, {order_total} (scalar formatted total),
 *             {payment_method}, {shipment_method} (method-name snapshots).
 *   User    - {user_id}, {user_name}, {user_username}, {user_email},
 *             {user_registered}. Empty strings for guest orders.
 *   Fields  - dynamic {field_<machine_key>} for every active row in
 *             `#__alfa_form_fields`, rendered through FieldsHelper so
 *             each plugin's tmpl decides presentation.
 *   Site    - {site_name}, {site_url}.
 *
 * Tokens are SCALAR only. The items table and totals breakdown are
 * STRUCTURE: the layout renders them via $render('emails.partials.*')
 * with the data exposed in $displayData (items, totals); no
 * presentation layout id lives in this helper. Partials under
 * `layouts/emails/partials/` are overridable by templates.
 *
 * @since  1.0.0
 */
class EmailService
{
    /**
     * A recipient's outcome: the server accepted the message.
     *
     * @since  2.1.4
     */
    public const OUTCOME_SENT = 'sent';

    /**
     * A recipient's outcome: refused before the message was handed over (no mailer, the connection, the sender or
     * the recipient refused) or refused in the server's answer to it. Nothing was delivered; it may be sent again.
     *
     * @since  2.1.4
     */
    public const OUTCOME_FAILED = 'failed';

    /**
     * A recipient's outcome: handed over with no answer (a timeout, a lost connection). It may have been delivered,
     * so it is never sent again automatically.
     *
     * @since  2.1.4
     */
    public const OUTCOME_UNKNOWN = 'unknown';

    /**
     * A recipient's outcome: nothing was sent, because sending mail is switched off for the site (Joomla's Global
     * Configuration, Send Mail: No). A final failure, never retried by itself; staff resend once mail is on.
     *
     * @since  2.1.4
     */
    public const OUTCOME_MAIL_OFF = 'mail_off';

    /**
     * A recipient's outcome: not sent, by the shop's rule: an administrator recipient that can no longer log in to the
     * administrator is not sent the order's details ({@see AccountSearch::staffCondition()}). Reported once, before
     * anything is sent, with how the recipient is named as its error; settled, never attempted again.
     *
     * @since  3.0.0
     */
    public const OUTCOME_SKIPPED = 'skipped';

    /**
     * How the unit of a recipient not sent to begins, before its role and address (skipped:admin:...): never the unit
     * of one sent to.
     *
     * @since  3.0.0
     */
    public const UNIT_SKIPPED = 'skipped:';

    /**
     * How the customer's unit begins, before their address.
     *
     * @since  3.0.1
     */
    public const UNIT_CUSTOMER = 'customer:';

    /**
     * Default layout id for the order-email wrapper. Order-email layouts
     * live under layouts/emails/order/<name>.php (id emails.order.<name>);
     * 'default' is the shipped one. Override via
     *   administrator/templates/<the default administrator template>/html/layouts/com_alfa/emails/order/default.php
     * when a site needs custom branding: the one template every mail reads, whatever application sends it
     * ({@see EmailLayouts}).
     */
    private const LAYOUT_ID = 'emails.order.default';

    /**
     * Logical position included in the JSON value alongside the
     * layout-discovered body positions. `subject` lives in the same
     * payload but is read into `Mail::setSubject()` rather than being
     * substituted into the body. Kept out of discoverPositions() so
     * callers know to render it differently (single-line text input
     * vs. WYSIWYG editor).
     */
    public const SUBJECT_POSITION = 'subject';

    /**
     * The position the note to the customer of ONE send fills: what staff typed on the order for a status change or
     * for sending the status e-mail again. The layout renders it like any other position ($position('note'), after
     * the intro in the shipped layout); it is never authored on the status, so discovery leaves it out of the
     * composer and no default is seeded for it.
     *
     * @since  3.0.0
     */
    public const NOTE_POSITION = 'note';

    /**
     * Language-key prefix for a position's seedable default content.
     * The full key is PREFIX . strtoupper($position), e.g.
     * COM_ALFA_ORDEREMAIL_DEFAULT_INTRO. Resolved per content-language
     * (see defaultContent) with an untranslated-key guard so a raw
     * constant is never seeded.
     */
    private const DEFAULT_KEY_PREFIX = 'COM_ALFA_ORDEREMAIL_DEFAULT_';

    /**
     * Request-scoped cache of discoverSequence() per layout id.
     * Keyed by layout id (e.g. 'emails.order.default') ->
     * the ordered slots found in the rendered layout.
     *
     * @var array<string, list<array{type: string, name: string}>>
     */
    private static array $positionsCache = [];

    /**
     * Discover the body positions an email layout asks for.
     *
     * Renders the layout through EmailLayouts (so the administrator
     * template's overrides are picked up) with COLLECTOR closures in place of the real helper API:
     * every `$position($name)` / `$hasPosition($name)` call records the
     * name. `$hasPosition` returns true during discovery so positions
     * guarded by `if ($hasPosition(...))` are still reached; `$render` is
     * a no-op (we only want the position names, not partial output).
     *
     * The collected names, in first-call order, are the editors
     * EmailPositionsField renders. The logical `subject` position is NOT
     * among them; it's authored separately and never requested by a
     * layout.
     *
     * Memoised per request.
     *
     * @param string $layoutId Joomla layout id, e.g. 'emails.order.default'.
     *
     * @return string[] Ordered body position names.
     *
     * @since  1.0.0
     */
    public static function discoverPositions(string $layoutId): array
    {
        $names = [];

        foreach (self::discoverSequence(layoutId: $layoutId) as $entry) {
            if ($entry['type'] === 'position') {
                $names[] = $entry['name'];
            }
        }

        return $names;
    }

    /**
     * Discover the ORDERED sequence of slots an email layout asks for:
     * both admin-fillable positions and the layout-owned structural
     * blocks (items/totals via $render), so the composer can place each
     * editor and the items block exactly where the layout puts them.
     *
     * Renders the layout once with collector closures:
     *   - $position / $hasPosition -> records ['type'=>'position','name'=>x]
     *     (deduped; the logical `subject` is skipped, authored separately).
     *   - $render -> records ['type'=>'struct'] (consecutive renders collapse
     *     into one block, e.g. order_items + order_totals).
     *
     * Memoised per request.
     *
     * @param string $layoutId Joomla layout id (e.g. 'emails.order.default').
     *
     * @return list<array{type: string, name: string}> Ordered entries: a position's name, or a block's partial id.
     *
     * @since  1.0.0
     */
    public static function discoverSequence(string $layoutId): array
    {
        if (isset(self::$positionsCache[$layoutId])) {
            return self::$positionsCache[$layoutId];
        }

        $seq = [];
        $seen = [];

        $record = static function (string $type, string $name = '') use (&$seq, &$seen): void {
            if ($type === 'position') {
                if ($name === '' || $name === self::SUBJECT_POSITION || $name === self::NOTE_POSITION || isset($seen[$name])) {
                    return;
                }
                $seen[$name] = true;
                $seq[] = ['type' => 'position', 'name' => $name];

                return;
            }

            // struct: $name is the rendered partial's id (e.g.
            // 'emails.partials.order_items'). The composer derives the block's
            // label from the id itself (last segment, humanised): NO hardcoded
            // family list, so any partial a layout $renders shows a sensible
            // placeholder. Deduped per-id and consecutive-collapsed: the same
            // partial twice in a row is one block, distinct partials each their
            // own. (Consecutive items+totals stay separate blocks now; they're
            // different ids, which is fine and more accurate.)
            if ($name === '' || isset($seen['struct:' . $name])) {
                $last = end($seq);
                if ($last !== false && $last['type'] === 'struct' && ($last['name'] ?? '') === $name) {
                    return;
                }
            }
            $seen['struct:' . $name] = true;
            $seq[] = ['type' => 'struct', 'name' => $name];
        };

        try {
            EmailLayouts::render(
                $layoutId,
                array_merge(self::displayDataSkeleton(), [
                    // One stub row per list so the layout's `if (!empty(...))`
                    // branches (items/totals, payments, shipments) are walked
                    // during discovery. Never inspected: $render is a no-op
                    // collector here.
                    'items' => [(object) []],
                    'payments' => [(object) []],
                    'shipments' => [(object) []],
                    'downloads' => [(object) []],
                    'position' => static function (string $name) use ($record): string {
                        $record('position', $name);
                        return '';
                    },
                    'hasPosition' => static function (string $name) use ($record): bool {
                        $record('position', $name);
                        return true;
                    },
                    'render' => static function (string $id = '', ?array $data = null) use ($record): string {
                        $record('struct', $id);
                        return '';
                    },
                ]),
            );
        } catch (Throwable $e) {
            Log::add(
                entry:    'EmailService::discoverSequence failed for "' . $layoutId . '": ' . ErrorText::of($e),
                priority: Log::ERROR,
                category: 'com_alfa.orderemail',
            );

            return self::$positionsCache[$layoutId] = [];
        }

        return self::$positionsCache[$layoutId] = $seq;
    }

    /**
     * The number an order is known by to its customer: its id.
     *
     * The confirmation e-mail's {order_number}, the fallback subject of the status e-mails, the order-complete page and
     * the order picker of the test e-mail all show it.
     *
     * Two forms of the one argument. A plugin passes the Order reader it was handed (Order); that is the form of
     * the plugin-facing API, and a plugin never reaches for Order::row() to call this. Core's own code passes the order
     * row as it loaded it (a stdClass).
     *
     * @api READ ONLY: the number the customer knows the order by; a plugin passes the Order reader it is handed.
     *
     * @param Order|stdClass $order The Order reader (plugins), or the order row (core).
     *
     * @return string The order number.
     *
     * @since  2.1.1
     */
    public static function orderNumber(Order|stdClass $order): string
    {
        return (string) ($order instanceof Order ? $order->id() : (int) ($order->id ?? 0));
    }

    /**
     * Return the full catalogue of tokens admins can drop into an email
     * subject / body, grouped for the token picker UI.
     *
     * Static categories (Order, Customer, Site) are hardcoded. The
     * "Customer details" category is built from the active rows in
     * `#__alfa_form_fields`, same source loadFormFieldNames() uses,
     * but enriched with the field's translated label so the picker
     * shows "Company name" next to `{field_company}` instead of a
     * bare machine key.
     *
     * @return array<string, array<string, string>> Map of group key
     *                                              (`order`, `user`, `fields`, `site`) -> token -> label.
     *
     * @since  1.0.0
     */
    public static function availableTokens(): array
    {
        return [
            'order' => [
                '{order_id}' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_ORDER_ID'),
                '{order_number}' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_ORDER_NUMBER'),
                '{order_date}' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_ORDER_DATE'),
                '{status}' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_STATUS'),
                '{status_customer}' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_STATUS_CUSTOMER'),
                '{order_total}' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_ORDER_TOTAL'),
                '{payment_method}' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_PAYMENT_METHOD'),
                '{shipment_method}' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_SHIPMENT_METHOD'),
            ],
            'user' => [
                '{user_id}' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_USER_ID'),
                '{user_name}' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_USER_NAME'),
                '{user_username}' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_USER_USERNAME'),
                '{user_email}' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_USER_EMAIL'),
                '{user_registered}' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_USER_REGISTERED'),
            ],
            'fields' => self::loadFormFieldTokenCatalogue(),
            'site' => [
                '{site_name}' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_SITE_NAME'),
                '{site_url}' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_SITE_URL'),
            ],
        ];
    }

    /**
     * Seedable default content for ONE position in ONE content language.
     *
     * Resolves COM_ALFA_ORDEREMAIL_DEFAULT_<POSITION> through a language
     * fallback chain: the requested language -> en-GB -> the first installed
     * content language -> ''. Each candidate is run through the
     * untranslated-key guard (a Language that returns the key unchanged has
     * no translation), so a raw COM_ALFA_... constant is never seeded or shown.
     *
     * Defaults are plain HTML carrying tokens (e.g. {order_number},
     * {status_customer}); the tokens resolve at send/preview time.
     *
     * @param string $position Position name (incl. SUBJECT_POSITION).
     * @param string $langTag Requested content language (e.g. 'el-GR').
     *
     * @return string Default HTML, or '' when no language in the chain
     *                translates the key.
     *
     * @since  1.0.0
     */
    public static function defaultContent(string $position, string $langTag): string
    {
        return MultilingualHelper::firstTranslated(
            key:     self::DEFAULT_KEY_PREFIX . strtoupper($position),
            langTag: $langTag,
        );
    }

    /**
     * Every seedable default for a language: the subject plus each position
     * the layout declares (preheader included, since the layout requests it
     * via $position()). Keyed by position name; empty defaults are omitted so
     * a virgin-seed only writes meaningful slots.
     *
     * @param string $layoutId Layout whose positions to seed.
     * @param string $langTag Content language to resolve defaults in.
     *
     * @return array<string, string> position => default HTML.
     *
     * @since  1.0.0
     */
    public static function defaultsForLanguage(string $layoutId, string $langTag): array
    {
        $defaults = [];

        $subject = self::defaultContent(position: self::SUBJECT_POSITION, langTag: $langTag);

        if ($subject !== '') {
            $defaults[self::SUBJECT_POSITION] = $subject;
        }

        foreach (self::discoverSequence(layoutId: $layoutId) as $entry) {
            if (($entry['type'] ?? '') !== 'position') {
                continue;
            }

            $position = (string) ($entry['name'] ?? '');
            $value = self::defaultContent(position: $position, langTag: $langTag);

            if ($value !== '') {
                $defaults[$position] = $value;
            }
        }

        return $defaults;
    }

    /**
     * Enumerate every published form field as a token-label pair,
     * keyed by token string.
     *
     * Token format: `{field_<machine_key>}`. Label resolution falls
     * back through field_label -> name -> machine key so the picker is
     * always readable even when admin hasn't filled translations.
     *
     * Memoised per request like loadFormFieldNames().
     *
     * @return array<string, string> Map of token -> human label.
     *
     * @since  1.0.0
     */
    private static function loadFormFieldTokenCatalogue(): array
    {
        static $cache = null;

        if ($cache !== null) {
            return $cache;
        }

        try {
            $model = Models::create(FormfieldsModel::class);

            // Force populateState() first (see loadFormFieldRows notes).
            $model->getState('list.ordering');

            // Clear any inherited admin user-state filters so we get
            // the FULL set of published fields, not whatever subset the
            // admin last narrowed the Form Fields list to.
            $model->setState('filter.state', 1);
            $model->setState('filter.group_id', '');
            $model->setState('filter.search', '');
            $model->setState('filter.context', '');
            $model->setState('list.limit', 0);
            $model->setState('list.start', 0);

            $items = $model->getItems() ?: [];
        } catch (Throwable $e) {
            return $cache = [];
        }

        $catalogue = [];

        foreach ($items as $item) {
            $machineKey = (string) ($item->field_name ?? '');

            // Reject only what would corrupt {token} substitution:
            // empty, whitespace, or curly braces in the key. Hyphens,
            // dots, digits-at-start are all fine: strtr() matches the
            // literal string and PHP property access via {$var} handles
            // any non-empty key.
            if ($machineKey === '' || !preg_match('/^[^\s{}]+$/', $machineKey)) {
                continue;
            }

            $label = (string) ($item->field_label ?? '');

            if ($label === '') {
                $label = (string) ($item->name ?? '');
            }
            if ($label === '') {
                $label = $machineKey;
            }

            $catalogue['{field_' . $machineKey . '}'] = $label;
        }

        return $cache = $catalogue;
    }

    /**
     * Build the rendered email HTML for a single status + language +
     * recipient, used by the admin preview modal.
     *
     * Resolves a sample order to use for token substitution: the
     * most recent row in `#__alfa_orders` when one exists, falling
     * back to a synthetic stub so the preview is still meaningful on
     * a fresh install. Returns the same HTML payload the live
     * dispatch path would build.
     *
     * @param int $statusId Orderstatus PK.
     * @param string $langTag Language to render in (e.g. 'en-GB').
     * @param string $recipient 'customer' or 'admin'.
     *
     * @return string Final email HTML.
     *
     * @since  1.0.0
     */
    public static function previewForStatus(int $statusId, string $langTag, string $recipient): string
    {
        $recipient = $recipient === 'admin' ? 'admin' : 'customer';

        $status = self::loadStatusForLanguage(statusId: $statusId, langTag: $langTag);

        if ($status === null) {
            return '';
        }

        $positions = self::decodePositions(
            json: $recipient === 'customer'
                ? (string) ($status->email_positions_customer ?? '')
                : (string) ($status->email_positions_admin ?? ''),
        );

        $mostRecent = self::loadMostRecentOrder();
        $order = null;

        if ($mostRecent !== null) {
            try {
                $order = self::loadOrder(orderId: (int) $mostRecent->id);
            } catch (OrderCurrencyException $e) {
                // The newest order names no currency: the preview is drawn
                // from the stand-in, never from that order's amounts.
                $order = null;
            } catch (Throwable $e) {
                // An order that cannot be read: the preview is of the status's
                // texts, so the stand-in serves it too.
                Log::add(
                    entry:    'E-mail preview: order #' . (int) $mostRecent->id . ' could not be read: ' . ErrorText::of($e),
                    priority: Log::WARNING,
                    category: 'com_alfa.orderemail',
                );
                $order = null;
            }
        }

        if ($order === null) {
            $order = self::buildSyntheticOrder();
        }

        $tokens = self::buildTokens(order: $order, status: $status, langTag: $langTag);

        $layoutId = $recipient === 'customer'
            ? (string) ($status->email_layout_customer ?? self::LAYOUT_ID)
            : (string) ($status->email_layout_admin ?? self::LAYOUT_ID);

        return self::renderEmailHtml(
            positions: $positions,
            tokens:    $tokens,
            layoutId:  $layoutId,
            context:   self::buildLayoutContext(order: $order, status: $status, recipient: $recipient, langTag: $langTag),
        );
    }

    /**
     * Send a real test email for the picked combination.
     *
     * Used by the admin "Send test" button on the orderstatus edit
     * screen. Unlike the live dispatch (deliverForStatus()) this:
     *   - Takes the destination address directly (not derived from
     *     `notify_customer` / `admin_recipient_ids`).
     *   - Builds tokens against the specific order admin picked (not
     *     the most-recent fallback).
     *   - Ignores the notify gates: admin asked to send, we send.
     *
     * The position content (subject + body) still comes from whichever
     * recipient variant admin chose; the body is rendered through the
     * same layout pipeline the live dispatch uses, so what arrives in
     * the inbox matches what the live email would.
     *
     * @param int $orderId Order to resolve tokens against.
     * @param int $statusId Status whose positions to use.
     * @param string $langTag Language to render in (e.g. 'en-GB').
     * @param string $recipient 'customer' or 'admin' - picks which
     *                          positions JSON to read.
     * @param string $destinationEmail Single recipient address.
     *
     *
     * @throws RefusedException When the destination is not an address, the order or the status cannot be read, or
     *                          the recipient's e-mail has no parts: the screen shows its sentence, the REST API its
     *                          status at its pointer.
     * @throws \Joomla\CMS\Mail\Exception\MailDisabledException When the site's mail is off: the message was
     *                                                          composed and the mailer refused it.
     *
     * @since  1.0.0
     */
    public static function sendTestForStatus(
        int $orderId,
        int $statusId,
        string $langTag,
        string $recipient,
        string $destinationEmail,
    ): void {
        $recipient = $recipient === 'admin' ? 'admin' : 'customer';

        if ($destinationEmail === '' || !filter_var($destinationEmail, FILTER_VALIDATE_EMAIL)) {
            throw RefusedException::invalid(code: 'invalid_email', sentence: Text::_('COM_ALFA_ORDEREMAIL_TEST_INVALID_EMAIL'), pointer: '/destination');
        }

        $order = self::loadOrder(orderId: $orderId);

        if ($order === null) {
            throw RefusedException::invalid(code: 'order_not_found', sentence: Text::sprintf('COM_ALFA_ORDEREMAIL_TEST_ORDER_NOT_FOUND', $orderId), pointer: '/order_id');
        }

        $status = self::loadStatusForLanguage(statusId: $statusId, langTag: $langTag);

        if ($status === null) {
            throw new RefusedException(new Refusal(code: 'status_not_found', sentence: Text::sprintf('COM_ALFA_ORDEREMAIL_TEST_STATUS_NOT_FOUND', $statusId), status: Refusal::NOT_FOUND));
        }

        $positions = self::decodePositions(
            json: $recipient === 'customer'
                ? (string) ($status->email_positions_customer ?? '')
                : (string) ($status->email_positions_admin ?? ''),
        );

        if (empty($positions)) {
            throw RefusedException::invalid(code: 'invalid', sentence: Text::_('COM_ALFA_ORDEREMAIL_TEST_NO_CONTENT'), pointer: '/recipient');
        }

        $tokens = self::buildTokens(order: $order, status: $status, langTag: $langTag);

        $subjectTpl = (string) ($positions[self::SUBJECT_POSITION] ?? '');
        $subject = self::applyTokens(template: $subjectTpl, tokens: self::subjectTokens($tokens));

        if ($subject === '') {
            $subject = Text::sprintf(
                'COM_ALFA_ORDEREMAIL_SUBJECT_FALLBACK',
                self::orderNumber(order: $order),
                (string) ($tokens['{status_customer}'] ?? ''),
            );
        }

        // Append a [TEST] tag so admins recognise it in their inbox.
        $subject = '[TEST] ' . $subject;

        $layoutId = $recipient === 'customer'
            ? (string) ($status->email_layout_customer ?? self::LAYOUT_ID)
            : (string) ($status->email_layout_admin ?? self::LAYOUT_ID);

        $html = self::renderEmailHtml(
            positions: $positions,
            tokens:    $tokens,
            layoutId:  $layoutId,
            context:   self::buildLayoutContext(order: $order, status: $status, recipient: $recipient, langTag: $langTag),
        );

        $mailer = self::mailer();

        $mailer->isHtml(true);
        $mailer->addRecipient($destinationEmail);
        $mailer->setSubject($subject);
        $mailer->setBody($html);
        $mailer->Send();
    }

    /**
     * Load the most recently created order from `#__alfa_orders`.
     *
     * Used by the preview path so tokens resolve against real data
     * whenever possible. Returns null when the table is empty.
     *
     *
     * @since  1.0.0
     */
    private static function loadMostRecentOrder(): ?object
    {
        try {
            $db = Factory::getContainer()->get('DatabaseDriver');

            // First try: most recent order that actually has line items.
            // The preview is meaningless against a draft / empty order, so
            // skip those when richer data exists.
            $query = $db->getQuery(true)
                ->select('o.*')
                ->from($db->quoteName('#__alfa_orders', 'o'))
                ->join(
                    'INNER',
                    $db->quoteName('#__alfa_order_items', 'oi')
                        . ' ON ' . $db->quoteName('oi.id_order') . ' = ' . $db->quoteName('o.id'),
                )
                ->group($db->quoteName('o.id'))
                ->order($db->quoteName('o.created') . ' DESC')
                ->setLimit(1);

            $db->setQuery(query: $query);
            $row = $db->loadObject();

            if ($row) {
                return $row;
            }

            // Fallback: any most-recent row (lets the partials show the
            // "no items" placeholder instead of the synthetic stub).
            $query = $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_orders'))
                ->order($db->quoteName('created') . ' DESC')
                ->setLimit(1);

            $db->setQuery(query: $query);

            return $db->loadObject() ?: null;
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Build a synthetic order object for preview when no real orders
     * exist yet.
     *
     * Matches the column shape EmailService reads, minimum
     * viable: id, created, id_user, id_address_delivery,
     * id_language. Token values resolve to placeholder strings. It names no
     * order, so it carries the currency a new order would take.
     *
     *
     * @since  1.0.0
     */
    private static function buildSyntheticOrder(): object
    {
        return (object) [
            'id' => 999,
            'currency' => OrderCurrency::forNewOrder(),
            'created' => Factory::getDate()->toSql(),
            'id_user' => 0,
            'id_address_delivery' => 0,
            'id_language' => 0,
            'payment_method_name' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_PAYMENT_METHOD'),
            'shipment_method_name' => Text::_('COM_ALFA_ORDEREMAIL_TOKEN_SHIPMENT_METHOD'),
        ];
    }

    /**
     * Reset the position discovery cache.
     *
     * Useful when a template override is dropped in mid-request (rare;
     * mainly for tests) or after a layout file is rewritten in the
     * same PHP process.
     *
     *
     * @since  1.0.0
     */
    public static function clearPositionsCache(): void
    {
        self::$positionsCache = [];
    }

    /**
     * Whether entering a status sends anything: the status tells the customer, or has an administrator recipient who
     * may receive mail (not blocked, an address set, able to log in to the administrator). The two facts
     * {@see self::deliverForStatus()} returns on at once
     * when both are missing, read in one statement: what a status change reads to decide whether its e-mail single has
     * work.
     *
     * @param int $statusId The status entered.
     * @param bool $customer Whether the customer may be told; false for a change made silent for the customer,
     *                       when only the administrator recipients count.
     *
     * @since  2.2.0
     */
    public static function notifiesForStatus(int $statusId, bool $customer = true): bool
    {
        if ($statusId <= 0) {
            return false;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select($db->quoteName('s.notify_customer'))
            ->select(self::staffRecipientsSql(statusColumn: 's.id') . ' AS ' . $db->quoteName('admins'))
            ->from($db->quoteName('#__alfa_orders_statuses', 's'))
            ->where($db->quoteName('s.id') . ' = :statusId')
            ->bind(':statusId', $statusId, ParameterType::INTEGER);
        $row = $db->setQuery($query)->loadObject();

        return $row !== null && (($customer && (int) ($row->notify_customer ?? 0) === 1) || (int) ($row->admins ?? 0) === 1);
    }

    /**
     * Whether a status has an administrator recipient who may receive mail (not blocked, an address set, able to log in
     * to the administrator: {@see AccountSearch::staffCondition()}), as an SQL condition on the status column a query
     * names: the one definition of "the status tells staff", read by {@see self::notifiesForStatus()} and by the order
     * statuses list, which publishes it as notifies_staff. The status e-mail sends to those recipients alone
     * ({@see self::adminRecipients()}).
     *
     * @param string $statusColumn The status id column of the query it goes into, e.g. 's.id' or 'a.id'.
     *
     * @return string An EXISTS (...) condition.
     *
     * @since  3.0.0
     */
    public static function staffRecipientsSql(string $statusColumn): string
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $recipients = $db->getQuery(true)
            ->select('1')
            ->from($db->quoteName('#__alfa_orderstatus_recipients', 'r'))
            ->join('INNER', $db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('r.id_user'))
            ->where($db->quoteName('r.id_orderstatus') . ' = ' . $db->quoteName($statusColumn))
            ->where($db->quoteName('u.block') . ' = 0')
            ->where($db->quoteName('u.email') . " <> ''")
            ->where(AccountSearch::staffCondition(db: $db, accountColumn: 'u.id'));

        return 'EXISTS (' . $recipients . ')';
    }

    /**
     * The status e-mail of an order, one recipient at a time, each recipient's outcome reported as it comes.
     *
     * The recipients are the status's: the customer when `notify_customer` is set, and the users in
     * `admin_recipient_ids` who may receive mail ({@see self::adminRecipients()}). Each is a unit named by role and
     * address (customer:..., admin:...). An administrator recipient that can no longer log in to the administrator is
     * not sent the order's details: its unit (skipped:admin:...) is reported self::OUTCOME_SKIPPED, with how the
     * recipient is named, before anything is sent. A recipient the caller declines (one recorded sent before) is left
     * out; every other one is sent to and its outcome reported: self::OUTCOME_SENT, OUTCOME_FAILED (nothing was
     * delivered) or OUTCOME_UNKNOWN (handed over with no answer).
     * With sending mail switched off for the site nothing is sent: each recipient is OUTCOME_MAIL_OFF.
     * A send never throws: an exception from here was raised before any recipient was sent to, so nothing was
     * delivered. A status that no longer exists owes nothing; the order is its task's to check (OrderTaskHandler::run()),
     * so one deleted since is a failure to read it, and the task's next run ends by that rule.
     *
     * @param int $orderId The order.
     * @param int $statusId The status the e-mail is about.
     * @param callable(string): bool $attempt Whether to send to a recipient, by unit.
     * @param callable(string, string, string): void $outcome A recipient's unit, outcome and error.
     * @param bool $customer Whether the customer is told when the status says so; false for a change made silent for the
     *                       customer, whose e-mail goes to the administrator recipients alone.
     * @param bool $customerAsked Whether staff asked for the customer's e-mail: the customer is then told even when the
     *                            status does not tell the customer by itself. A status without customer texts then
     *                            reports the customer's unit failed, with the reason, rather than sending nothing in
     *                            silence.
     * @param string $note The note to the customer of this send, printed in the layout's note position; '' for none.
     *
     * @throws Throwable When the order or its data cannot be read (nothing was sent).
     *
     * @since  2.1.4
     */
    public static function deliverForStatus(int $orderId, int $statusId, callable $attempt, callable $outcome, bool $customer = true, bool $customerAsked = false, string $note = ''): void
    {
        if ($orderId <= 0 || $statusId <= 0) {
            return;
        }

        $order = self::loadOrder(orderId: $orderId);

        if ($order === null) {
            throw new RuntimeException('Order #' . $orderId . ' could not be read for its status e-mail.');
        }

        $langTag = OrderLanguage::tagOf((int) ($order->id_language ?? 0));
        $status = self::loadStatusForLanguage(statusId: $statusId, langTag: $langTag);

        if ($status === null) {
            return;
        }

        $notifyCustomer = $customer && ($customerAsked || (int) ($status->notify_customer ?? 0) === 1);
        $recipients = self::adminRecipients(statusId: $statusId);
        $adminRecipients = $recipients['send'];

        // A recipient that can no longer log in to the administrator is not sent the order's details: reported once,
        // before anything is sent, so the order's history names it.
        foreach ($recipients['skip'] as $address => $name) {
            $unit = self::UNIT_SKIPPED . 'admin:' . $address;

            if ($attempt($unit)) {
                $outcome($unit, self::OUTCOME_SKIPPED, $name);
            }
        }

        if (!$notifyCustomer && $adminRecipients === []) {
            return;
        }

        $tokens = self::buildTokens(order: $order, status: $status, langTag: $langTag);

        // Mail switched off for the site: nothing is sent, and no download link is minted for the customer. Each
        // recipient is logged as a failed send.
        $mailOff = !Factory::getApplication()->get('mailonline', 1);
        $offError = 'Sending mail is switched off for the site (Global Configuration, Send Mail: No).';
        $notSent = static function (string $unit) use ($outcome, $offError, $orderId, $statusId): void {
            Log::add(
                entry:    self::notSentLine(orderId: $orderId, statusId: $statusId, reason: $offError),
                priority: Log::ERROR,
                category: 'com_alfa.orderemail',
            );
            $outcome($unit, self::OUTCOME_MAIL_OFF, $offError);
        };

        if ($notifyCustomer) {
            $address = self::resolveCustomerEmail(order: $order);
            $unit = self::UNIT_CUSTOMER . $address;
            $customerPositions = self::decodePositions(json: $status->email_positions_customer ?? '');

            if ($address === '') {
                // A notification with nowhere to go is a fact worth a trace: an order whose customer has no email
                // is a capture defect, not noise.
                Log::add(
                    'Order #' . $orderId . ': no recipient address for the status #' . $statusId . ' notification; nothing sent.',
                    Log::WARNING,
                    'com_alfa.orders',
                );
            } elseif ($mailOff && $attempt($unit)) {
                $notSent($unit);
            } elseif ($customerPositions === [] && $attempt($unit)) {
                // A status with no customer texts has no e-mail to send: said as the unit's failure, so the history
                // and Background name it, instead of a send that quietly composed nothing.
                $outcome($unit, self::OUTCOME_FAILED, 'The status #' . $statusId . ' has no customer e-mail texts (Order statuses, the Customer tab), so nothing was composed for the customer.');
            } elseif ($attempt($unit)) {
                // Sales-document PDFs (attach_document_pdf status flag): customer email only; the legal copy goes to
                // the buyer. The download links are composed here, for the send that carries them.
                $result = self::dispatch(
                    recipient:   $address,
                    positions:   self::withNote(positions: $customerPositions, note: $note, langTag: $langTag),
                    tokens:      $tokens,
                    orderId:     $orderId,
                    orderNumber: self::orderNumber(order: $order),
                    statusId:    $statusId,
                    layoutId:    (string) ($status->email_layout_customer ?? self::LAYOUT_ID),
                    context:     self::buildLayoutContext(order: $order, status: $status, recipient: 'customer', langTag: $langTag, withDownloadLinks: true),
                    attachments: (int) ($status->attach_document_pdf ?? 0) === 1 ? self::collectDocumentAttachments(orderId: $orderId) : [],
                );

                if ($result !== null) {
                    $outcome($unit, $result[0], $result[1]);
                }
            }
        }

        if (!empty($adminRecipients)) {
            // Staff read the note too: their copy shows what the customer was told.
            $adminPositions = self::withNote(positions: self::decodePositions(json: $status->email_positions_admin ?? ''), note: $note, langTag: $langTag);
            $adminLayout = (string) ($status->email_layout_admin ?? self::LAYOUT_ID);
            $adminContext = self::buildLayoutContext(order: $order, status: $status, recipient: 'admin', langTag: $langTag);

            foreach ($adminRecipients as $adminEmail) {
                $unit = 'admin:' . $adminEmail;

                if (!$attempt($unit)) {
                    continue;
                }

                if ($mailOff) {
                    $notSent($unit);

                    continue;
                }

                $result = self::dispatch(
                    recipient:   $adminEmail,
                    positions:   $adminPositions,
                    tokens:      $tokens,
                    orderId:     $orderId,
                    orderNumber: self::orderNumber(order: $order),
                    statusId:    $statusId,
                    layoutId:    $adminLayout,
                    context:     $adminContext,
                );

                if ($result !== null) {
                    $outcome($unit, $result[0], $result[1]);
                }
            }
        }
    }

    /**
     * The order's payment link, e-mailed to its customer: what the order screen's Send payment link sends.
     *
     * The message is the order e-mail's layout (emails.order.default, or the administrator template's override of it)
     * with its Pay now block, the order's lines, totals and payments. Its subject and opening are this message's own
     * (COM_ALFA_ORDEREMAIL_PAYLINK_SUBJECT and COM_ALFA_ORDEREMAIL_PAYLINK_INTRO), since a status's texts speak of the
     * status; the layout's other positions keep their default texts. Everything is in the order's language. Download
     * links are never composed here: composing one rotates its token and would end the link the customer already holds.
     *
     * Sent only while the order may be paid again (PayAgain::verdict() answers open); the link is checked again on
     * every use. One recipient, the customer; the shop gets no copy.
     *
     * @param int $orderId The order.
     *
     * @return array{outcome: string, recipient: string, error: string, in_shop: bool} The outcome: self::OUTCOME_SENT,
     *                                                                                 OUTCOME_FAILED (an empty
     *                                                                                 recipient when the order names no
     *                                                                                 address), OUTCOME_UNKNOWN or
     *                                                                                 OUTCOME_MAIL_OFF; the address;
     *                                                                                 the error when it was not sent,
     *                                                                                 and whether the shop's own work
     *                                                                                 stopped it, not the mailer
     *                                                                                 (self::stoppedInTheShop()).
     *
     * @throws RuntimeException When the order may not be paid again, or it or its status cannot be read (nothing sent).
     *
     * @since  3.0.0
     */
    public static function sendPaymentLink(int $orderId): array
    {
        $order = self::loadOrder(orderId: $orderId);

        if ($order === null) {
            throw new RuntimeException('Order #' . $orderId . ' could not be read for its payment link.');
        }

        $verdict = PayAgain::verdict(orderId: $orderId);

        if ($verdict !== PayAgain::OPEN) {
            throw new RuntimeException('Order #' . $orderId . ' may not be paid again (' . $verdict . '): no payment link is sent.');
        }

        $langTag = OrderLanguage::tagOf((int) ($order->id_language ?? 0));
        $statusId = (int) ($order->id_order_status ?? 0);
        $status = self::loadStatusForLanguage(statusId: $statusId, langTag: $langTag);
        $payUrl = PayAgain::link(order: $order);

        if ($status === null || $payUrl === '') {
            throw new RuntimeException('Order #' . $orderId . ' has no readable status or no payment key: no payment link is sent.');
        }

        $recipient = self::resolveCustomerEmail(order: $order);

        if ($recipient === '') {
            return ['outcome' => self::OUTCOME_FAILED, 'recipient' => '', 'error' => 'The order names no customer e-mail address.', 'in_shop' => false];
        }

        if (!Factory::getApplication()->get('mailonline', 1)) {
            return ['outcome' => self::OUTCOME_MAIL_OFF, 'recipient' => $recipient, 'error' => 'Sending mail is switched off for the site (Global Configuration, Send Mail: No).', 'in_shop' => false];
        }

        $positions = array_replace(self::defaultsForLanguage(layoutId: self::LAYOUT_ID, langTag: $langTag), [
            self::SUBJECT_POSITION => MultilingualHelper::firstTranslated(key: 'COM_ALFA_ORDEREMAIL_PAYLINK_SUBJECT', langTag: $langTag),
            'intro' => MultilingualHelper::firstTranslated(key: 'COM_ALFA_ORDEREMAIL_PAYLINK_INTRO', langTag: $langTag),
        ]);
        $context = array_replace(
            self::buildLayoutContext(order: $order, status: $status, recipient: 'customer', langTag: $langTag),
            ['payUrl' => $payUrl],
        );

        $result = self::dispatch(
            recipient:   $recipient,
            positions:   $positions,
            tokens:      self::buildTokens(order: $order, status: $status, langTag: $langTag),
            orderId:     $orderId,
            orderNumber: self::orderNumber(order: $order),
            statusId:    $statusId,
            layoutId:    self::LAYOUT_ID,
            context:     $context,
        );

        return [
            'outcome' => $result[0] ?? self::OUTCOME_FAILED,
            'recipient' => $recipient,
            'error' => $result[1] ?? 'Nothing was composed to send.',
            'in_shop' => $result[2] ?? false,
        ];
    }

    /**
     * The mailer every e-mail of the shop is made with: Joomla's, so it is sent from Joomla's own sender (Global
     * Configuration, Server, Mail) and the site's mail authentication (SPF, DKIM) holds; with the store e-mail
     * (Options, Store contact email) as its Reply-To when one is set, so a reply reaches the shop.
     *
     * @throws RuntimeException When the site's mailer is not Joomla's: the shop's e-mails need its HTML and
     *                          attachments.
     *
     * @since  3.0.0
     */
    public static function mailer(): Mail
    {
        $mailer = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();

        if (!$mailer instanceof Mail) {
            throw new RuntimeException('The site\'s mailer is not Joomla\'s.');
        }

        $params = ComponentHelper::getParams('com_alfa');
        $replyTo = trim((string) $params->get('store_email', ''));

        if ($replyTo !== '' && MailHelper::isEmailAddress($replyTo)) {
            $mailer->addReplyTo($replyTo, trim((string) $params->get('store_name', '')));
        }

        return $mailer;
    }

    /**
     * Send one staff message about an order: a subject and a plain text, written in the shop's administrator language
     * by its caller, with the link to the order on the administrator. The one way core sends staff a message that is not
     * a status e-mail (a card dispute's e-mail).
     *
     * @param string $recipient The address.
     * @param string $subject The subject, plain text.
     * @param string $text The message, plain text.
     * @param int $orderId The order it is about.
     * @param string $language The language the text is written in, a tag (el-GR): the message's lang
     *                         (NotificationText::snapshotWithLanguage() says it for a notice's text).
     *
     * @return array{0: string, 1: string} The outcome (self::OUTCOME_*) and its error.
     *
     * @since  3.0.0
     */
    public static function sendStaffMessage(string $recipient, string $subject, string $text, int $orderId, string $language): array
    {
        $watch = null;
        $sent = false;

        try {
            $link = SiteAddress::root() . 'administrator/index.php?option=com_alfa&task=order.edit&id=' . $orderId;
            $html = self::staffMessageHtml(subject: $subject, text: $text, link: $link, language: $language);
            $mailer = self::mailer();
            $mailer->isHtml(true);
            $mailer->addRecipient($recipient);
            $mailer->setSubject($subject);
            $mailer->setBody($html);
            $watch = MailHandover::watch(mailer: $mailer);
            $sent = $mailer->Send() !== false;

            if (!$sent) {
                throw new RuntimeException('The mailer did not send the message.');
            }

            return [self::OUTCOME_SENT, ''];
        } catch (Throwable $e) {
            Log::add('Staff message about order #' . $orderId . ' not sent: ' . ErrorText::of($e), Log::ERROR, 'com_alfa.orderemail');

            return [$watch?->outcome(sent: $sent) ?? self::OUTCOME_FAILED, ErrorText::of($e)];
        }
    }

    /**
     * A staff message as the e-mail's HTML: a whole document whose lang is the language its text is written in, so mail
     * programs and screen readers read it in that language; the application's when the tag names no installed
     * administrator language ({@see InstalledLanguage::tag()}).
     *
     * @param string $subject The subject, plain text: the document's title.
     * @param string $text The message, plain text.
     * @param string $link The order's address on the administrator.
     * @param string $language The text's language, a tag.
     *
     * @since  3.0.0
     */
    private static function staffMessageHtml(string $subject, string $text, string $link, string $language): string
    {
        $esc = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $tag = InstalledLanguage::tag(tag: $language) ?? Factory::getApplication()->getLanguage()->getTag();

        return '<!DOCTYPE html><html lang="' . $esc($tag) . '"><head><meta charset="UTF-8"><title>' . $esc($subject) . '</title></head><body>'
            . '<p>' . nl2br($esc($text)) . '</p>'
            . '<p><a href="' . $esc($link) . '">' . $esc($link) . '</a></p>'
            . '</body></html>';
    }

    /**
     * PDFs of every ISSUED document of the order, rendered in memory on
     * demand (voided docs are excluded; a cancelled legal document is
     * not re-sent). A per-document failure is logged and skipped so one
     * broken PDF never suppresses the email itself.
     *
     * @param int $orderId The order id.
     *
     * @return array<int, array{name: string, bytes: string}> Attachments.
     *
     * @since  2.0.0
     */
    private static function collectDocumentAttachments(int $orderId): array
    {
        $attachments = [];

        foreach (DocumentHelper::getForOrder($orderId) as $document) {
            if ((int) $document->status !== DocumentHelper::STATUS_ISSUED) {
                continue;
            }

            try {
                $attachments[] = [
                    'name' => PdfRenderer::filename($document),
                    'bytes' => PdfRenderer::pdfBytes(documentId: (int) $document->id),
                ];
            } catch (Throwable $e) {
                Log::add(
                    entry:    "Document PDF attachment failed for order {$orderId}, document {$document->id}: " . ErrorText::of($e),
                    priority: Log::WARNING,
                    category: 'com_alfa.orderemail',
                );
            }
        }

        return $attachments;
    }

    /**
     * Build a single email and send it via Joomla's MailerFactory.
     *
     * `$positions` is the decoded per-language JSON for one recipient
     * (customer or admin), keyed by position name. self::SUBJECT_POSITION
     * provides the mail subject (with token substitution); every other
     * position's value is emitted by the layout via `$position($name)`
     * and resolved in renderEmailHtml's central variable pass.
     *
     * Empty recipient OR an empty positions array short-circuits so
     * admins who configured only one channel don't get noise about the
     * other.
     *
     * @param string $recipient Destination email address.
     * @param array<string, string> $positions Decoded positions for this
     *                                         recipient (subject + body).
     * @param array<string, string> $tokens Map of {token} -> value.
     * @param int $orderId Used for log context.
     * @param string $orderNumber The order's number ({@see self::orderNumber()}), for the fallback subject.
     * @param int $statusId Used for log context.
     * @param string $layoutId Wrapper layout id for this
     *                         recipient's email.
     * @param array<string, mixed> $context Display data forwarded to
     *                                      the layout (order, items,
     *                                      status, recipient, langTag).
     * @param array<int, array{name: string, bytes: string}> $attachments In-memory attachments.
     *
     * @return array{0: string, 1: string, 2: bool}|null The outcome (self::OUTCOME_*), its error and whether the shop's
     *                                                   own work stopped it ({@see self::stoppedInTheShop()}); null
     *                                                   when nothing was to be sent (no address, no positions).
     *
     * @since  1.0.0
     */
    private static function dispatch(
        string $recipient,
        array $positions,
        array $tokens,
        int $orderId,
        string $orderNumber,
        int $statusId,
        string $layoutId = self::LAYOUT_ID,
        array $context = [],
        array $attachments = [],
    ): ?array {
        if ($recipient === '') {
            // A notification with nowhere to go is a fact worth a trace: an
            // order whose customer has no email is a capture defect, not noise.
            Log::add(
                'Order #' . $orderId . ': no recipient address for the status #' . $statusId . ' notification; nothing sent.',
                Log::WARNING,
                'com_alfa.orders',
            );

            return null;
        }

        if (empty($positions)) {
            return null;
        }

        $watch = null;
        $sent = false;

        try {
            $subjectTpl = (string) ($positions[self::SUBJECT_POSITION] ?? '');
            $subject = self::applyTokens(template: $subjectTpl, tokens: self::subjectTokens($tokens));

            if ($subject === '') {
                // Headerless emails are a deliverability red flag: fall back
                // to a generic subject when admin filled in body positions
                // but left subject blank.
                $subject = Text::sprintf(
                    'COM_ALFA_ORDEREMAIL_SUBJECT_FALLBACK',
                    $orderNumber,
                    $tokens['{status_customer}'] ?? '',
                );
            }

            $html = self::renderEmailHtml(positions: $positions, tokens: $tokens, layoutId: $layoutId, context: $context);

            $mailer = self::mailer();

            $mailer->isHtml(true);
            $mailer->addRecipient($recipient);
            $mailer->setSubject($subject);
            $mailer->setBody($html);

            // In-memory attachments: PDFs are rendered on demand, never
            // stored on disk (the document entity is the only truth).
            foreach ($attachments as $attachment) {
                $mailer->addStringAttachment($attachment['bytes'], $attachment['name']);
            }

            // What the server was handed and answered decides a failure's kind.
            $watch = MailHandover::watch(mailer: $mailer);
            $sent = $mailer->Send() !== false;

            if (!$sent) {
                throw new RuntimeException('The mailer did not send the message.');
            }

            return [self::OUTCOME_SENT, '', false];
        } catch (Throwable $e) {
            Log::add(
                entry:    self::notSentLine(orderId: $orderId, statusId: $statusId, reason: ErrorText::of($e)),
                priority: Log::ERROR,
                category: 'com_alfa.orderemail',
            );

            // Anything before the send (rendering, the mailer) handed nothing over.
            return [$watch?->outcome(sent: $sent) ?? self::OUTCOME_FAILED, ErrorText::of($e), self::stoppedInTheShop(failure: $e)];
        }
    }

    /**
     * Whether the shop's own work stopped an e-mail (the database, the composing), rather than the mailer or the mail
     * server: those say in their own words what staff can put right (an address refused, no connection), and the REST
     * API answers them. The shop's own are in the order e-mail log.
     *
     * @param Throwable $failure What stopped it.
     *
     * @since  3.0.0
     */
    public static function stoppedInTheShop(Throwable $failure): bool
    {
        return !$failure instanceof MailerException && !$failure instanceof MailDisabledException && DocumentWords::refused($failure) === '';
    }

    /**
     * The log's line of a status e-mail that was not sent: English in every process, one that loaded no language too.
     *
     * @param int $orderId The order.
     * @param int $statusId The status whose e-mail it was.
     * @param string $reason Why, cleaned ({@see ErrorText::of()}).
     *
     * @since  3.0.0
     */
    private static function notSentLine(int $orderId, int $statusId, string $reason): string
    {
        return \sprintf('Order #%d: the e-mail of status #%d was not sent: %s', $orderId, $statusId, $reason);
    }

    /**
     * Empty-but-well-formed $displayData skeleton.
     *
     * Guarantees every key a layout might read/call exists (null / empty /
     * no-op closure), so a layout never warns when rendered with partial
     * context. renderEmailHtml + discoverPositions override the closures
     * with their real / collector implementations.
     *
     * @return array<string, mixed>
     *
     * @since  1.0.0
     */
    private static function displayDataSkeleton(): array
    {
        return [
            'order' => null,
            // One stub row each so a layout's `if(!empty($payments|$shipments))`
            // branch is walked during discovery. Never inspected (struct render
            // is a no-op collector during discoverSequence).
            'items' => [(object) []],
            'totals' => [],
            'payments' => [(object) []],
            'shipments' => [(object) []],
            'downloads' => [(object) []],
            'status' => null,
            'tokens' => [],
            'positions' => [],
            'recipient' => '',
            'langTag' => '',
            'position' => static fn (string $name = ''): string => '',
            'hasPosition' => static fn (string $name = ''): bool => false,
            'render' => static fn (string $layoutId = '', ?array $data = null): string => '',
        ];
    }

    /**
     * Build the per-recipient display-data context handed to the wrapper
     * layout (merged with tokens + positions inside renderEmailHtml).
     *
     * Items come straight off the hydrated order (OrderModel::getItem
     * attaches ->items on every render path; the synthetic preview stub
     * simply has none).
     *
     * @param object $order Resolved order row.
     * @param object $status Status row (+ per-language fields).
     * @param string $recipient 'customer' or 'admin'.
     * @param string $langTag Active language tag.
     *
     * @return array<string, mixed>
     *
     * @since  1.0.0
     */
    private static function buildLayoutContext(
        object $order,
        object $status,
        string $recipient,
        string $langTag,
        bool $withDownloadLinks = false,
    ): array {
        // The order was read in the language of whoever sends (a member of the staff, the background work): its lines
        // are said in the e-mail's, as the order froze them.
        $items = OrderHelper::linesIn(items: is_array($order->items ?? null) ? $order->items : [], language: $langTag);
        $orderId = (int) ($order->id ?? 0);
        $currency = self::resolveCurrency(order: $order);

        // Payments/shipments come from the SAME canonical load the admin
        // order details uses ($order->payments / $order->shipments, hydrated
        // by OrderModel::getItem; every email path loads through it). The
        // mappers below only translate that shape into the customer-facing
        // contract the partials render ({method, status, amount/tracking});
        // the method name is each row's frozen snapshot, written at payment
        // creation and shown identically in the admin list.
        $payments = self::emailPaymentRows(order: $order, currency: $currency);
        $shipments = self::emailShipmentRows(order: $order);

        // Download links ONLY for the genuine customer send: composing a URL
        // for an entitlement whose raw token left the request cache ROTATES
        // the token (Entitlements contract), so preview/test/admin renders
        // must never trigger it: they'd silently kill the customer's link.
        $downloads = [];

        if ($withDownloadLinks && $orderId > 0) {
            $downloads = Entitlements::getLinksForOrder(
                orderId:   $orderId,
                // GUEST ORDERS ONLY. The key is not just a download credential:
                // PaymentToken derives its HMAC from it, so mailing it with a
                // member's links would put a forgeable secret in every inbox the
                // mail passes through. A member signs in for their downloads.
                secureKey: (int) ($order->id_user ?? 0) > 0 ? null : (string) ($order->secure_key ?? ''),
            );
        }

        // PAY NOW, on the genuine customer send only and while the order may be paid again (PayAgain): the address of
        // its payment step, in the order's language. It carries the order's payment token, never its key.
        $payUrl = '';

        if ($withDownloadLinks && $orderId > 0 && PayAgain::verdict(orderId: $orderId) === PayAgain::OPEN) {
            $payUrl = PayAgain::link(order: $order);
        }

        // THE ORDER'S PAGE, on the genuine customer send only: an account's order in the account, a guest's order on the
        // keyed page, the one page a guest reaches (OrderConfirmation::pageUrl()).
        $orderUrl = $withDownloadLinks && $orderId > 0 ? OrderConfirmation::pageUrl(order: $order) : '';

        return [
            'order' => $order,
            'items' => $items,
            'totals' => self::buildTotals(orderId: $orderId, items: $items, currency: $currency),
            'payments' => $payments,
            'shipments' => $shipments,
            'downloads' => $downloads,
            'payUrl' => $payUrl,
            'orderUrl' => $orderUrl,
            'status' => $status,
            'recipient' => $recipient,
            'langTag' => $langTag,
        ];
    }

    /**
     * Render the complete email HTML for a recipient.
     *
     * The wrapper layout is rendered as a plain Joomla layout (template
     * overrides picked up automatically) with a helper API extracted at
     * the top; the layout author composes the email in PHP:
     *
     *   $position($name)            - the admin's content for a slot (raw)
     *   $hasPosition($name)         - does that slot have content (for
     *                                 conditional wrappers, like countModules)
     *   $render($layoutId, $data?)  - render any sub-layout (e.g.
     *                                 emails.partials.order_items) with the
     *                                 com_alfa/client=1 context pre-wired;
     *                                 pass $data to override what it receives
     *
     * Plus the raw data: $order, $items, $totals, $status, $tokens,
     * $positions, $recipient, $langTag.
     *
     * Variable replacement happens ONCE, centrally: after the layout
     * composes the email, this method runs a single pass over the whole
     * output replacing every scalar `{token}` (incl. {order_total},
     * {field_*}) and the site-level `{{SITE_NAME}}` / `{{SITE_URL}}`. So
     * the layout/positions emit raw text with variables in it, and the
     * helper resolves them everywhere in one place.
     *
     * @param array<string, string> $positions Decoded positions.
     * @param array<string, string> $tokens Map of {token} -> value.
     * @param string $layoutId Wrapper layout id to render
     *                         (e.g. 'emails.order.default').
     *                         Empty falls back to LAYOUT_ID.
     * @param array<string, mixed> $context Extra display data (order,
     *                                      items, status, recipient,
     *                                      langTag) for the layout.
     *
     * @return string Final HTML payload for Mail::setBody().
     *
     * @since  1.0.0
     */
    private static function renderEmailHtml(
        array $positions,
        array $tokens,
        string $layoutId = self::LAYOUT_ID,
        array $context = [],
    ): string {
        // The layout + partials translate via Text::_() (COM_ALFA_ORDEREMAIL_*
        // column headers etc.), whose strings ship in the ADMIN language file.
        // Emails also dispatch from SITE requests (checkout placeOrder), where
        // only the site .ini is loaded; load the admin file into the app
        // language explicitly, and the order's language on top when it
        // differs, so rendered emails never leak raw keys.
        $language = Factory::getApplication()->getLanguage();
        $language->load(extension: 'com_alfa', basePath: JPATH_ADMINISTRATOR);

        // The language the e-mail is said in: the render's own (the order's on a send, the one Preview email or Send
        // test asked for), its words loaded below; the application's when it names none or names no language. The
        // layout writes it as the e-mail's lang, so the words and the lang never come from two places.
        $emailLangTag = InstalledLanguage::tag(tag: (string) ($context['langTag'] ?? '')) ?? $language->getTag();

        if ($emailLangTag !== $language->getTag()) {
            $language->load(extension: 'com_alfa', basePath: JPATH_ADMINISTRATOR, lang: $emailLangTag);
        }

        // The layout (and any template override of it) is an HTML consumer,
        // so it gets the escaped map; the raw one never reaches a body.
        $tokens = self::htmlTokens($tokens);

        $dataContext = array_merge(self::displayDataSkeleton(), $context, [
            'langTag' => $emailLangTag,
            'tokens' => $tokens,
            'positions' => $positions,
        ]);

        // Real helper API overrides the skeleton's no-op closures.
        $displayData = array_merge(
            $dataContext,
            self::layoutHelperApi(positions: $positions, dataContext: $dataContext),
        );

        $rendered = EmailLayouts::render($layoutId !== '' ? $layoutId : self::LAYOUT_ID, $displayData);

        // Single, central variable pass over the WHOLE composed email:
        // covers admin content, rendered partials, and the layout's own
        // text alike. Site markers first, then every {token}.
        $rendered = str_replace(
            ['{{SITE_NAME}}', '{{SITE_URL}}'],
            [(string) ($tokens['{site_name}'] ?? ''), (string) ($tokens['{site_url}'] ?? '')],
            $rendered,
        );

        return self::applyTokens(template: $rendered, tokens: $tokens);
    }

    /**
     * The token map as an HTML consumer must see it.
     *
     * THE BODY IS HTML, THE SUBJECT IS NOT. The customer's own name and
     * address are typed by whoever placed the order (a guest included), so
     * they are escaped for every HTML pass, while the subject header keeps the
     * raw map. The `{field_*}` tokens are NOT escaped: each one is already
     * rendered by its plugin's layout, which owns its markup.
     *
     * @param array<string, string> $tokens The raw map.
     *
     * @return array<string, string>
     *
     * @since  2.0.0
     */
    private static function htmlTokens(array $tokens): array
    {
        foreach (['{user_name}', '{user_email}', '{user_username}'] as $key) {
            if (isset($tokens[$key])) {
                $tokens[$key] = htmlspecialchars((string) $tokens[$key], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }
        }

        return $tokens;
    }

    /**
     * The token map as the plain-text SUBJECT must see it.
     *
     * The mirror of htmlTokens(): a `{field_*}` value is markup produced by a
     * field plugin's layout (a tel link, an escaped name), and a mail header
     * shows it literally, so those tokens are flattened back to text.
     *
     * @param array<string, string> $tokens The raw map.
     *
     * @return array<string, string>
     *
     * @since  2.0.0
     */
    private static function subjectTokens(array $tokens): array
    {
        foreach ($tokens as $key => $value) {
            if (str_starts_with($key, '{field_')) {
                $tokens[$key] = trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES, 'UTF-8'));
            }
        }

        return $tokens;
    }

    /**
     * Build the helper API (closures) exposed to an email layout.
     *
     * Returned under the keys `position`, `hasPosition`, `render`: the
     * layout extracts $displayData and calls them directly. They return
     * RAW output (no token substitution): renderEmailHtml does the single
     * variable pass afterward, so a partial that emits `{order_total}`
     * resolves just like admin content does.
     *
     * @param array<string, string> $positions Decoded position content.
     * @param array<string, mixed> $dataContext Default data handed to
     *                                          sub-layouts via $render.
     *
     * @return array<string, callable>
     *
     * @since  1.0.0
     */
    private static function layoutHelperApi(array $positions, array $dataContext): array
    {
        return [
            'position' => static fn (string $name): string => (string) ($positions[$name] ?? ''),

            'hasPosition' => static fn (string $name): bool
                => trim(strip_tags((string) ($positions[$name] ?? ''), '<img><a>')) !== ''
                    || (bool) preg_match('/<(img|iframe|video|source|audio|embed)\b/i', (string) ($positions[$name] ?? '')),

            // Honours the per-recipient "Sections" toggle: a struct block
            // whose flag is '_show_<slug>' = '0' renders nothing, no matter
            // the layout. Default ON (absent flag -> shown). Slug transform
            // mirrors EmailPositionsField::structSlug so flags round-trip.
            'render' => static function (string $layoutId, ?array $data = null) use ($positions, $dataContext): string {
                $slug = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $layoutId), '_'));

                if (($positions['_show_' . $slug] ?? '1') === '0') {
                    return '';
                }

                return EmailLayouts::render($layoutId, $data ?? $dataContext);
            },
        ];
    }

    /**
     * The positions of one send with its note to the customer in the note position: the label in the order's
     * language, then the note's lines as paragraphs, every character escaped (the note is typed as plain text). Empty
     * positions stay empty (there is no e-mail to put the note in), and no note leaves them as they are.
     *
     * @param array<string, string> $positions The status's decoded positions for the recipient.
     * @param string $note The note, plain text; '' for none.
     * @param string $langTag The order's language, for the label.
     *
     * @return array<string, string>
     *
     * @since  3.0.0
     */
    private static function withNote(array $positions, string $note, string $langTag): array
    {
        $note = trim($note);

        if ($note === '' || $positions === []) {
            return $positions;
        }

        $paragraphs = array_map(
            static fn (string $line): string => '<p>' . nl2br(htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>',
            preg_split('/\R{2,}/u', $note) ?: [$note],
        );
        $label = MultilingualHelper::firstTranslated(key: 'COM_ALFA_ORDEREMAIL_NOTE_LABEL', langTag: $langTag);

        $positions[self::NOTE_POSITION] = ($label !== '' ? '<h3>' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</h3>' : '') . implode('', $paragraphs);

        return $positions;
    }

    /**
     * Decode a per-language positions JSON string into an associative
     * array of position -> content.
     *
     * Returns `[]` for empty input / invalid JSON so callers can use
     * `empty()` as the "no content for this language" check.
     *
     * @param string $json Raw JSON read from the per-language column.
     *
     * @return array<string, string>
     *
     * @since  1.0.0
     */
    private static function decodePositions(string $json): array
    {
        if ($json === '') {
            return [];
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Replace every `{token}` key in $template with its value.
     *
     * Plain str_replace over the map: no recursion, no escaping (admin
     * is authoring the body in a WYSIWYG so HTML is already trusted).
     *
     * @param string $template Subject or body template.
     * @param array<string, string> $tokens Map of token -> replacement.
     *
     * @return string Token-substituted output.
     *
     * @since  1.0.0
     */
    private static function applyTokens(string $template, array $tokens): string
    {
        if ($template === '' || empty($tokens)) {
            return $template;
        }

        return str_replace(array_keys($tokens), array_values($tokens), $template);
    }

    /**
     * Build the token replacement map for an order + status pair.
     *
     * Tokens are keyed with curly braces so substitution runs in a
     * single str_replace pass. Three categories live in the map:
     *
     *   - Order: {order_id}, {order_number}, {order_date},
     *     {status}, {status_customer}, {order_total} (scalar formatted
     *     total), {payment_method}, {shipment_method}. {status} is the
     *     internal name, {status_customer} the name a customer reads (the
     *     customer-facing name, else the internal one). The
     *     items table + totals breakdown are NOT tokens; they're
     *     structure rendered by the layout (see buildLayoutContext).
     *
     *   - Customer (Joomla user): {user_id}, {user_name},
     *     {user_username}, {user_email}, {user_registered}. Resolve
     *     to '' for guest orders so admin templates can include them
     *     unconditionally without producing literal placeholder noise.
     *
     *   - Customer details (FieldsHelper): one token per active
     *     `#__alfa_form_fields` row: {field_<field_name>}. Values pulled
     *     from `#__alfa_user_info` via the order's id_address_delivery.
     *
     *   - Site: {site_name}, {site_url}.
     *
     * @param object $order `#__alfa_orders` row.
     * @param object $status Status row joined to its per-language fields.
     * @param string $langTag Resolved language tag (e.g. 'en-GB').
     *
     * @return array<string, string>
     *
     * @since  1.0.0
     */
    private static function buildTokens(object $order, object $status, string $langTag): array
    {
        $orderId = (int) ($order->id ?? 0);
        $orderNumber = self::orderNumber(order: $order);
        $config = Factory::getApplication()->getConfig();

        // Prefer the items already attached by OrderModel::getItem (the
        // canonical loader the admin view uses). Falls back to a fresh
        // OrderHelper::getOrderItems() call when $order came from a
        // raw query that didn't hydrate the relation.
        $items = is_array($order->items ?? null) && !empty($order->items)
            ? $order->items
            : self::safeLoadItems(orderId: $orderId);

        // Scalar tokens only. The items table + totals breakdown are
        // STRUCTURE, not tokens: the layout renders them via
        // $render('emails.partials.order_items'|'order_totals', ...), so no
        // presentation layout id is named here. See buildLayoutContext().
        // Status names: internal (admin) vs customer-facing. The customer-facing
        // name is optional; the status row carries the name a customer reads
        // (OrderStatusHelper::customerName(), set by loadStatusForLanguage()).
        $tokens = [
            // Order
            '{order_id}' => (string) $orderId,
            '{order_number}' => $orderNumber,
            '{order_date}' => self::formatDate(sqlDate: $order->created ?? null),
            '{status}' => (string) ($status->name ?? ''),
            '{status_customer}' => (string) ($status->name_customer ?? ''),
            '{order_total}' => self::formatOrderGrandTotal(orderId: $orderId, items: $items),
            // Method-name snapshots frozen on the order row at creation.
            '{payment_method}' => (string) ($order->payment_method_name ?? ''),
            '{shipment_method}' => (string) ($order->shipment_method_name ?? ''),

            // Site
            '{site_name}' => (string) $config->get('sitename', ''),
            '{site_url}' => SiteAddress::root(),
        ];

        // Customer (Joomla user): always-present empty-string fallbacks
        // for guest orders, so admin templates can reference these
        // tokens unconditionally without leaking literal placeholders.
        $tokens += self::resolveJoomlaUserTokens(idUser: (int) ($order->id_user ?? 0), order: $order);

        // Customer details (FieldsHelper). One {field_<name>} token per
        // active row in `#__alfa_form_fields`. Values keyed by
        // id_address_delivery (the address the customer filled out for
        // this order).
        $tokens += self::resolveFormFieldTokens(
            addressId: (int) ($order->id_address_delivery ?? 0),
            langTag:   $langTag,
            order:     $order,
        );

        return $tokens;
    }

    /**
     * Build the five-token map for the Joomla user row backing an order.
     *
     * Always returns the same five keys so admin templates can use them
     * unconditionally; guest orders (id_user = 0) get empty strings.
     *
     * @param int $idUser Joomla user id from the order.
     *
     * @return array<string, string>
     *
     * @since  1.0.0
     */
    private static function resolveJoomlaUserTokens(int $idUser, ?object $order = null): array
    {
        // {user_name} / {user_email} are the CUSTOMER's (the order snapshot),
        // so a guest's confirmation never opens with "Hi ,"; the account-only
        // tokens stay empty for guests.
        $customer = $order !== null ? OrderIdentity::forOrder($order) : ['name' => '', 'email' => ''];

        // RAW here on purpose: the same map builds the plain-text SUBJECT.
        // The HTML body escapes these keys in renderEmailHtml(); escaping at
        // the token layer would put entities in every subject line.
        $empty = [
            '{user_id}' => '',
            '{user_name}' => $customer['name'],
            '{user_username}' => '',
            '{user_email}' => $customer['email'],
            '{user_registered}' => '',
        ];

        if ($idUser <= 0) {
            return $empty;
        }

        try {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->getQuery(true)
                ->select([
                    $db->quoteName('id'),
                    $db->quoteName('name'),
                    $db->quoteName('username'),
                    $db->quoteName('email'),
                    $db->quoteName('registerDate'),
                ])
                ->from($db->quoteName('#__users'))
                ->where($db->quoteName('id') . ' = ' . (int) $idUser);

            $db->setQuery(query: $query);
            $row = $db->loadObject();
        } catch (Exception $e) {
            return $empty;
        }

        if ($row === null) {
            return $empty;
        }

        return [
            '{user_id}' => (string) ($row->id ?? ''),
            '{user_name}' => $customer['name'] !== '' ? $customer['name'] : (string) ($row->name ?? ''),
            '{user_username}' => (string) ($row->username ?? ''),
            '{user_email}' => $customer['email'] !== '' ? $customer['email'] : (string) ($row->email ?? ''),
            '{user_registered}' => self::formatDate(sqlDate: $row->registerDate ?? null),
        ];
    }

    /**
     * Build the dynamic `{field_<name>}` token map for the order's
     * delivery-address row.
     *
     * Enumerates every published `#__alfa_form_fields` row via the
     * admin Formfields ListModel, the canonical source of "what
     * fields does this shop have?". For each field, looks up the value
     * on the order's `#__alfa_user_info` row (delivery address) and
     * exposes it as `{field_<field_name>}`.
     *
     * Returned tokens are ALL declared even when the address row
     * doesn't have a column for them (legacy fields, sparse data):
     * value is '' in that case. Keeps admin templates safe against
     * "did this field exist when I wrote my body?" branching.
     *
     * @param int $addressId The order's `id_address_delivery`.
     * @param string $langTag Active language tag (reserved for
     *                        future per-language enum value
     *                        resolution; unused right now).
     *
     * @return array<string, string>
     *
     * @since  1.0.0
     */
    private static function resolveFormFieldTokens(int $addressId, string $langTag, ?object $order = null): array
    {
        $fields = self::loadFormFieldRows();

        if (empty($fields)) {
            return [];
        }

        $userInfo = $addressId > 0 ? self::loadUserInfoRow(addressId: $addressId) : null;
        $tokens = [];

        // A member's email is never written to a record (the account owns it):
        // {field_email} answers from the order's customer instead, so one
        // template reads the same for members and guests. For an ACCOUNT-owned
        // role the identity does not merely fill a blank; it OVERRIDES, so a
        // copy left on a record by an older store cannot show an address the
        // customer has since changed in their profile.
        $customer = $order !== null ? OrderIdentity::forOrder($order) : ['name' => '', 'email' => ''];
        $customerId = (int) ($order->id_user ?? 0);
        $identityFallback = [];
        $identityOverride = [];

        foreach ([RoleRegistry::NAME => 'name', RoleRegistry::EMAIL => 'email'] as $role => $key) {
            $column = RoleRegistry::column($role);

            if ($column === null) {
                continue;
            }

            $identityFallback[$column] = $customer[$key];

            if (RoleRegistry::accountOwned($role, $customerId)) {
                $identityOverride[$column] = $customer[$key];
            }
        }

        foreach ($fields as $machineKey => $field) {
            $raw = $userInfo !== null && isset($userInfo->{$machineKey})
                ? $userInfo->{$machineKey}
                : '';

            if (($identityOverride[$machineKey] ?? '') !== '') {
                $raw = $identityOverride[$machineKey];
            } elseif (trim((string) $raw) === '' && ($identityFallback[$machineKey] ?? '') !== '') {
                $raw = $identityFallback[$machineKey];
            }

            // Plugin tmpls (plg_alfa-form-fields/<type>/tmpl/default.php) read
            // the value off `$field->value`; that's the cart/JForm
            // contract. We hold a cached row from FormfieldsModel that
            // has no `value` populated, so clone it and set the value
            // on the clone before handing it to render. Mutating the
            // cached object would poison the next iteration.
            $fieldForRender = clone $field;
            $fieldForRender->value = $raw;

            $rendered = FieldsHelper::render(
                'com_alfa.orderemail',
                $fieldForRender,
                [
                    'value' => $raw,
                    'item' => $userInfo,
                    'raw' => $raw,
                ],
            );

            $tokens['{field_' . $machineKey . '}'] = trim((string) $rendered);
        }

        return $tokens;
    }

    /**
     * Enumerate every published form field as full row objects, keyed
     * by machine_key.
     *
     * Returns the COMPLETE row (id, type, layout, params, field_name,
     * etc.): needed by FieldsHelper::render to dispatch the field to
     * its plugin tmpl. Bootstraps the admin Formfields ListModel via
     * the MVC factory, same path com_alfa uses elsewhere.
     *
     * Memoised per request.
     *
     * @return array<string, object> Map of machine_key -> field row.
     *
     * @since  1.0.0
     */
    private static function loadFormFieldRows(): array
    {
        static $cache = null;

        if ($cache !== null) {
            return $cache;
        }

        try {
            $model = Models::create(FormfieldsModel::class);

            // Force populateState() to run NOW so our subsequent
            // setState() calls aren't trampled when getItems() lazily
            // invokes populateState later. Same pattern as
            // OrderHelper::bootItemsModel().
            $model->getState('list.ordering');

            // populateState pulls filter.group_id / filter.search /
            // filter.context from user-state. If the admin previously
            // filtered the Form Fields list (e.g. Group = Billing) that
            // value would silently scope our token catalogue. Clear
            // everything but the published filter.
            $model->setState('filter.state', 1);
            $model->setState('filter.group_id', '');
            $model->setState('filter.search', '');
            $model->setState('filter.context', '');
            $model->setState('list.limit', 0);
            $model->setState('list.start', 0);

            $items = $model->getItems() ?: [];
        } catch (Throwable $e) {
            Log::add(
                entry:    'EmailService::loadFormFieldRows failed: ' . ErrorText::of($e),
                priority: Log::WARNING,
                category: 'com_alfa.orderemail',
            );

            return $cache = [];
        }

        $rows = [];

        foreach ($items as $item) {
            $name = (string) ($item->field_name ?? '');

            // Match loadFormFieldTokenCatalogue: accept any non-empty
            // key that has no whitespace or curly braces (which would
            // corrupt {token} substitution).
            if ($name !== '' && preg_match('/^[^\s{}]+$/', $name)) {
                $rows[$name] = $item;
            }
        }

        return $cache = $rows;
    }

    /**
     * Load a single `#__alfa_user_info` row by id.
     *
     * Returns the row as a generic object so dynamic column access
     * (`$row->{$fieldName}`) works for any FieldsHelper-managed column,
     * known or unknown at compile time.
     *
     * @param int $addressId Row PK.
     *
     *
     * @since  1.0.0
     */
    private static function loadUserInfoRow(int $addressId): ?object
    {
        try {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_user_info'))
                ->where($db->quoteName('id') . ' = ' . (int) $addressId);

            $db->setQuery(query: $query);

            return $db->loadObject() ?: null;
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Load an order through OrderModel::getItem, the canonical admin
     * loading path. Returns the full hydrated object with
     * `$order->items` (Money objects), `$order->payments`,
     * `$order->shipments`, `$order->user_info` and `$order->currency`
     * already attached. Same data the admin order view sees.
     *
     * Returns null when there is no such order; callers fall back to
     * whatever is appropriate (preview stand-in, throw, etc.). An order
     * that could not be read is a failure, thrown as it is: the caller
     * never calls it a missing one. No raw-SQL backup path: if
     * OrderModel can't surface it, we don't surface it.
     *
     * @param int $orderId Order PK.
     *
     * @return object|null The loaded order; null when there is no such order.
     *
     * @throws OrderCurrencyException When the order names no currency: it is
     *                                not a missing order, and no email is
     *                                composed from it.
     * @throws Throwable When the order could not be read.
     *
     * @since  1.0.0
     */
    private static function loadOrder(int $orderId): ?object
    {
        if ($orderId <= 0) {
            return null;
        }

        return Models::create(OrderModel::class)->getItem($orderId) ?: null;
    }

    /**
     * Load the status row for $statusId joined to its per-language
     * subject / body / name in $langTag.
     *
     * Each of the internal name and the e-mail texts falls back on its own to
     * the site's default language ({@see MultilingualHelper::getDefaultLanguageCode()})
     * while $langTag has none, whether its row is missing or only that text is
     * empty: keeps the email from going out with blank subject and body when
     * admin only filled in one language. The name a customer reads is
     * {@see OrderStatusHelper::customerName()}'s.
     *
     * @param int $statusId Status PK.
     * @param string $langTag Language code (e.g. 'en-GB').
     *
     * @return object|null Combined row or null when status doesn't exist.
     *
     * @throws Throwable When the status could not be read: never called a missing one, which an e-mail would pass over.
     *
     * @since  1.0.0
     */
    private static function loadStatusForLanguage(int $statusId, string $langTag): ?object
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select([
                's.id',
                's.notify_customer',
                's.email_layout_customer',
                's.email_layout_admin',
                's.attach_document_pdf',
            ])
            ->from($db->quoteName('#__alfa_orders_statuses', 's'))
            ->where($db->quoteName('s.id') . ' = ' . (int) $statusId);

        $db->setQuery(query: $query);
        $status = $db->loadObject();

        if ($status === null) {
            return null;
        }

        // Default empty/missing layout selections to the canonical layout
        // so callers never have to branch on a blank id.
        $status->email_layout_customer = ((string) ($status->email_layout_customer ?? '')) ?: self::LAYOUT_ID;
        $status->email_layout_admin = ((string) ($status->email_layout_admin ?? '')) ?: self::LAYOUT_ID;

        $langRow = self::loadLangRow(statusId: $statusId, langTag: $langTag);
        $defaultTag = MultilingualHelper::getDefaultLanguageCode();
        $defaultRow = null;

        foreach (['name', 'email_positions_customer', 'email_positions_admin'] as $column) {
            $value = (string) ($langRow->{$column} ?? '');

            if ($value === '' && $defaultTag !== $langTag) {
                $defaultRow ??= self::loadLangRow(statusId: $statusId, langTag: $defaultTag) ?? false;
                $value = $defaultRow !== false ? (string) ($defaultRow->{$column} ?? '') : '';
            }

            $status->{$column} = $value;
        }

        // The name the customer reads, by the rule every customer surface reads it with: the customer-facing
        // name in this language, else the internal one in this language, then the default language the same way.
        $status->name_customer = OrderStatusHelper::customerName(statusId: $statusId, langTag: $langTag);

        return $status;
    }

    /**
     * Load the per-language status row from `#__alfa_orders_statuses_<tag>`.
     *
     * The table name is built by snake-casing the language tag
     * ('en-GB' -> 'en_gb'), matching MultilingualHelper::normaliseTag()
     * and SyncHelper's table-creation convention.
     *
     * @param int $statusId Status PK.
     * @param string $langTag Language code (e.g. 'en-GB').
     *
     * @return object|null Per-language row or null when missing.
     *
     * @since  1.0.0
     */
    private static function loadLangRow(int $statusId, string $langTag): ?object
    {
        $suffix = strtolower(str_replace('-', '_', $langTag));

        if ($suffix === '') {
            return null;
        }

        try {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $table = '#__alfa_orders_statuses_' . $suffix;
            $query = $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName($table))
                ->where($db->quoteName('id_orderstatus') . ' = ' . (int) $statusId);

            $db->setQuery(query: $query);

            return $db->loadObject() ?: null;
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Resolve a customer's name + notification email for an order.
     *
     * The name is the order's customer snapshot (guests included); the
     * address is where notifications go: a member's live account address
     * while the account exists, else the snapshot (OrderIdentity).
     *
     * @param object $order `#__alfa_orders` row.
     *
     * @return array{0:string,1:string} [name, email]
     *
     * @since  1.0.0
     */
    private static function resolveCustomer(object $order): array
    {
        try {
            return [
                OrderIdentity::forOrder($order)['name'],
                OrderIdentity::notificationEmail($order),
            ];
        } catch (Throwable $e) {
            return ['', ''];
        }
    }

    /**
     * Resolve the customer's email: wrapper around resolveCustomer().
     *
     * Kept separate so dispatch() reads cleanly. Returns '' when no address
     * is known, which short-circuits the dispatch (logged there).
     *
     * @param object $order `#__alfa_orders` row.
     *
     * @return string Customer email or '' when unknown.
     *
     * @since  1.0.0
     */
    private static function resolveCustomerEmail(object $order): string
    {
        [, $email] = self::resolveCustomer(order: $order);

        return $email;
    }

    /**
     * An order status's administrator recipients, as its e-mail reads them: the addresses it is sent to (not blocked,
     * an address set, able to log in to the administrator) and the ones it is not sent to because they can no longer
     * log in to the administrator, each with how it is named. A blocked or deleted recipient is neither: nothing is
     * sent to it, as its picker says. The staff test is {@see AccountSearch::staffCondition()}, read on the status's
     * recipients alone. An address reached through two accounts is sent to once, when one of them may receive it.
     *
     * @param int $statusId The status.
     *
     * @return array{send: list<string>, skip: array<string, string>} The addresses sent to; the addresses not sent to,
     *                                                                each with its recipient's name.
     *
     * @since  3.0.0
     */
    public static function adminRecipients(int $statusId): array
    {
        $none = ['send' => [], 'skip' => []];

        if ($statusId <= 0) {
            return $none;
        }

        try {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $rows = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['u.name', 'u.username', 'u.email']))
                    ->select(AccountSearch::staffCondition(db: $db, accountColumn: 'u.id') . ' AS ' . $db->quoteName('staff'))
                    ->from($db->quoteName('#__alfa_orderstatus_recipients', 'r'))
                    ->join('INNER', $db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('r.id_user'))
                    ->where($db->quoteName('r.id_orderstatus') . ' = :statusId')
                    ->where($db->quoteName('u.block') . ' = 0')
                    ->bind(':statusId', $statusId, ParameterType::INTEGER),
            )->loadObjectList() ?: [];
        } catch (Throwable) {
            return $none;
        }

        $send = [];
        $skip = [];

        foreach ($rows as $row) {
            $address = trim((string) $row->email);

            if ($address === '') {
                continue;
            }

            if ((int) $row->staff === 1) {
                $send[$address] = $address;
            } else {
                $skip[$address] = AccountSearch::label(user: $row, audience: AccountSearch::STAFF);
            }
        }

        return ['send' => array_values($send), 'skip' => array_diff_key($skip, $send)];
    }

    /**
     * Format a SQL datetime for inclusion in an email, IN THE SHOP'S TIMEZONE.
     *
     * Datetimes are stored in UTC, and Factory::getDate() with no zone builds a
     * UTC Date, so formatting it "locally" printed UTC back. A customer reading
     * "your order was placed at 21:04" for a 00:04 order is simply told the wrong
     * time, and unlike every admin surface there is nobody whose personal
     * timezone could be meant: an email has one correct clock, the shop's.
     *
     * @param string|null $sqlDate Datetime from the orders row, as stored (UTC).
     *
     * @return string Formatted date, or '' when input was null/empty.
     *
     * @since  1.0.0
     */
    private static function formatDate(?string $sqlDate): string
    {
        if ($sqlDate === null || $sqlDate === '' || $sqlDate === '0000-00-00 00:00:00') {
            return '';
        }

        try {
            return Factory::getDate($sqlDate)
                ->setTimezone(AlfaHelper::shopTimezone())
                ->format(Text::_('DATE_FORMAT_LC2'), true);
        } catch (Exception $e) {
            return $sqlDate;
        }
    }

    /**
     * Format the {order_total} token: the amount the customer is charged.
     *
     * Items + shipping + fees - discounts via OrderTotalHelper, the same
     * formula as the totals table rendered below it, so the token agrees with
     * that table on an order carrying shipping, a fee or a cart rule (a sum of
     * the items alone would not). Falls back to the items sum when the
     * breakdown or a currency is unavailable. A total of zero prints as the
     * Options print a price of zero (PriceDisplay).
     *
     * @param int $orderId Order PK.
     * @param object[] $items Hydrated line items (carry ->currency).
     *
     * @return string Formatted total (e.g. '€42.50') or ''.
     *
     * @since  2.0.0
     */
    private static function formatOrderGrandTotal(int $orderId, array $items): string
    {
        $breakdown = self::orderBreakdown($orderId);

        if ($breakdown === null) {
            return self::formatOrderTotalFromItems(items: $items);
        }

        foreach ($items as $item) {
            if (isset($item->currency) && is_object($item->currency)) {
                try {
                    return PriceDisplay::price(price: \Alfa\Component\Alfa\Site\Service\Pricing\Money::of(
                        (float) $breakdown->grand_total_tax_incl,
                        $item->currency,
                    ));
                } catch (Throwable $e) {
                    break;
                }
            }
        }

        return self::formatOrderTotalFromItems(items: $items);
    }

    /**
     * Sum of item line totals only: the {order_total} fallback when no
     * breakdown is computable.
     *
     * @param object[] $items Hydrated line items.
     *
     * @return string Formatted total or ''.
     *
     * @since  1.0.0
     */
    private static function formatOrderTotalFromItems(array $items): string
    {
        if (empty($items)) {
            return '';
        }

        $total = null;

        foreach ($items as $item) {
            if (!isset($item->total_price_tax_incl) || !is_object($item->total_price_tax_incl)) {
                continue;
            }

            $total = $total === null
                ? $item->total_price_tax_incl
                : $total->add($item->total_price_tax_incl);
        }

        return $total === null ? '' : PriceDisplay::price(price: $total);
    }

    /**
     * Defensive wrapper around OrderHelper::getOrderItems: returns []
     * on any error so the layouts always get an array even when the
     * loader throws on partially-saved test orders.
     *
     * @param int $orderId Order PK.
     *
     * @return object[]
     *
     * @since  1.0.0
     */
    private static function safeLoadItems(int $orderId): array
    {
        try {
            return OrderHelper::getOrderItems($orderId);
        } catch (Throwable $e) {
            Log::add(
                entry:    'EmailService::safeLoadItems fell back for #' . $orderId . ': ' . ErrorText::of($e),
                priority: Log::WARNING,
                category: 'com_alfa.orderemail',
            );

            return [];
        }
    }

    /**
     * Memoized OrderTotalHelper::getBreakdown: one set of queries per order
     * per request, however many consumers ask ({order_total} token, totals
     * block, customer AND admin variants of the same send).
     *
     * @param int $orderId Order PK.
     *
     * @return object|null Null when the breakdown cannot be computed.
     *
     * @since  2.0.0
     */
    private static function orderBreakdown(int $orderId): ?object
    {
        static $cache = [];

        if (!array_key_exists($orderId, $cache)) {
            try {
                $cache[$orderId] = OrderTotalHelper::getBreakdown($orderId);
            } catch (Throwable $e) {
                $cache[$orderId] = null;
            }
        }

        return $cache[$orderId];
    }

    /**
     * Compute the totals breakdown as DATA (not HTML).
     *
     * Returns the exact argument array `emails.partials.order_totals`
     * expects: `items` + Money objects for subtotal / shipping /
     * discount / tax / total (null when not computable, so the partial
     * decides how to show a missing line). The layout renders it with
     * `$render('emails.partials.order_totals', $totals)`; this helper
     * never names a presentation layout.
     *
     * Numbers come from OrderTotalHelper::getBreakdown (the canonical
     * formula the admin order view + invoices use).
     *
     * @param int $orderId Order PK.
     *
     * @return array<string, mixed> Keys: items, subtotal, shipping,
     *                              shipping_gross, shipping_free, shipping_tax_parts,
     *                              contributions, cart_rules, discount, tax, total.
     *
     * @since  1.0.0
     */
    private static function buildTotals(int $orderId, array $items, ?object $currency): array
    {
        $breakdown = self::orderBreakdown($orderId);

        $money = static function ($value) use ($currency) {
            if ($currency === null || $value === null) {
                return null;
            }
            try {
                return \Alfa\Component\Alfa\Site\Service\Pricing\Money::of((float) $value, $currency);
            } catch (Throwable $e) {
                return null;
            }
        };

        // One display row per non-shipping rule: labelled with the coupon
        // CODE the customer typed, or the frozen (customer-facing) name for
        // automatic rules. Shipping-class rules are not rows; they are the
        // shipping benefit, rendered on the Shipping line like the cart does.
        $cartRules = [];
        $shippingFree = false;

        foreach ($breakdown->cart_rules ?? [] as $row) {
            if ((string) ($row->discount_class ?? 'order') === 'shipping') {
                $shippingFree = $shippingFree || (int) ($row->free_shipping ?? 0) === 1;
                continue;
            }

            $incl = (float) ($row->value_tax_incl ?? 0);

            // A row frozen without an inclusive figure takes the excl one.
            if ($incl <= 0.0) {
                $incl = (float) ($row->value_tax_excl ?? 0);
            }

            $amount = $money($incl);

            if ($amount === null) {
                continue;
            }

            $cartRules[] = (object) [
                'label' => (string) (($row->code ?? '') !== '' && $row->code !== null ? $row->code : ($row->name ?? '')),
                'amount' => $amount,
            ];
        }

        // The frozen flag says the rule wiped shipping AT PLACEMENT. If the
        // shipment was later edited or replaced (cancel-and-replace keeps its
        // cost), net shipping is real money inside the Total; saying "Free"
        // then contradicts the sum, so the claim requires a zero net too.
        $shippingFree = $shippingFree
            && $breakdown !== null
            && (float) $breakdown->shipping_tax_incl <= 0.000001;

        // The Total subtracts the 6dp aggregate rounded ONCE; each row above
        // rounded ITS OWN cents. Sub-cent rules (any percent rule on an odd
        // base) can leave the rows one cent off the Total: absorb the drift
        // into the last row so the customer's arithmetic always closes.
        if ($cartRules !== [] && $breakdown !== null) {
            $aggregate = $money($breakdown->discount_tax_incl);

            if ($aggregate !== null) {
                $rowsMinor = 0;

                foreach ($cartRules as $ruleRow) {
                    $rowsMinor += $ruleRow->amount->getMinorUnits();
                }

                $drift = $aggregate->getMinorUnits() - $rowsMinor;

                if ($drift !== 0) {
                    $last = $cartRules[count($cartRules) - 1];
                    $last->amount = \Alfa\Component\Alfa\Site\Service\Pricing\Money::ofMinor(
                        $last->amount->getMinorUnits() + $drift,
                        $currency,
                    );
                }
            }
        }

        // Gross carrier charge, passed only when a shipping benefit reduced
        // it; the partial then renders "was -> now / Free".
        $shippingGross = null;

        if ($breakdown !== null) {
            $gross = (float) ($breakdown->shipping_gross_tax_incl ?? 0);

            if ($gross > 0 && ($shippingFree || $gross - $breakdown->shipping_tax_incl > 0.000001)) {
                $shippingGross = $money($gross);
            }
        }

        // SINGLE TAX BASIS: every money row is tax-INCLUSIVE, what the
        // customer actually pays, matching the storefront cart. The rows then
        // sum to Total by construction (Total IS incl items + shipping + fees
        // - discounts); 'tax' is informational ("Includes VAT"), not an addend.
        return [
            'items' => $items,
            'subtotal' => $breakdown !== null ? $money($breakdown->items_tax_incl) : null,
            'shipping' => $breakdown !== null ? $money($breakdown->shipping_tax_incl) : null,
            'shipping_gross' => $shippingGross,
            'shipping_free' => $shippingFree,
            'shipping_tax_parts' => $breakdown !== null ? self::shippingTaxParts(orderId: $orderId, charged: $money($breakdown->shipping_tax_incl)) : [],
            'contributions' => $breakdown !== null ? $money($breakdown->contributions_tax_incl ?? 0) : null,
            'cart_rules' => $cartRules,
            'discount' => $breakdown !== null ? $money($breakdown->discount_tax_incl) : null,
            'tax' => $breakdown !== null
                ? $money($breakdown->grand_total_tax_incl - $breakdown->grand_total_tax_excl)
                : null,
            'total' => $breakdown !== null ? $money($breakdown->grand_total_tax_incl) : null,
        ];
    }

    /**
     * The shipping's tax at each rate, for the rows under the shipping row: when the
     * order's shipping is charged at several tax rates (a charge split by the goods'
     * rates, or parcels at different rates), one row a rate, its label naming the rate
     * and the net charged there and its amount the tax (ShippingTaxBreakdown, from what
     * the parcels froze). None at one rate. A row the parcels cannot state is left out
     * and logged: the e-mail is sent without it.
     *
     * @param int $orderId The order.
     * @param mixed $charged The shipping the order charges after its rules, tax included, as Money; null for none.
     *
     * @return array<int, object{label: string, amount: \Alfa\Component\Alfa\Site\Service\Pricing\Money}>
     *
     * @since  3.0.0
     */
    private static function shippingTaxParts(int $orderId, mixed $charged): array
    {
        if (!$charged instanceof \Alfa\Component\Alfa\Site\Service\Pricing\Money || $orderId <= 0) {
            return [];
        }

        try {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $parcels = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['shipping_cost_tax_incl', 'shipping_cost_tax_excl', 'shipping_tax_rate', 'shipping_tax_parts']))
                    ->from($db->quoteName('#__alfa_order_shipments'))
                    ->where($db->quoteName('id_order') . ' = :orderId')
                    ->where(OrderTotalHelper::activeShipmentsWhere($db))
                    ->bind(':orderId', $orderId, ParameterType::INTEGER),
            )->loadObjectList() ?: [];
            $byRate = ShippingTaxBreakdown::charged(parcels: $parcels, charged: $charged);
        } catch (Throwable $e) {
            Log::add(
                entry:    'EmailService: the shipping tax per rate of order #' . $orderId . ' was left out: ' . ErrorText::of($e),
                priority: Log::WARNING,
                category: 'com_alfa.orderemail',
            );

            return [];
        }

        if (\count($byRate) < 2) {
            return [];
        }

        return array_map(
            static fn (array $part): object => (object) [
                'label' => Text::sprintf('COM_ALFA_ORDEREMAIL_TOTALS_SHIPPING_TAX_PART', AlfaHelper::percentDisplay(value: $part['rate']), $part['net']->format()),
                'amount' => $part['tax'],
            ],
            $byRate,
        );
    }

    /**
     * The currency an email's money is formatted with: the order's own.
     *
     * Every order an email is built from is loaded through OrderModel::getItem(),
     * which attaches it, lines or no lines; the preview's stand-in carries
     * the currency a new order takes. Never another currency in its place.
     *
     * @param object $order The loaded order, or the preview's stand-in.
     *
     * @return object|null The Currency, or null when the object carries none
     *                     (the amounts then render as missing).
     *
     * @since  1.0.0
     */
    private static function resolveCurrency(object $order)
    {
        $currency = $order->currency ?? null;

        return $currency instanceof \Alfa\Component\Alfa\Site\Service\Pricing\Currency ? $currency : null;
    }

    /**
     * Format a numeric value as a money string in the given currency,
     * '' when not formattable. Used by the payments/shipments partials.
     *
     * @param mixed $value Numeric amount (or null).
     * @param object|null $currency Currency object from resolveCurrency.
     *
     *
     * @since  1.0.0
     */
    private static function formatMoney($value, $currency): string
    {
        if ($currency === null || $value === null) {
            return '';
        }

        try {
            return (string) \Alfa\Component\Alfa\Site\Service\Pricing\Money::of((float) $value, $currency)->format();
        } catch (Throwable $e) {
            return '';
        }
    }

    /**
     * Human label for a payment/shipment status: translate
     * COM_ALFA_STATUS_<UPPER> when present, else title-case the raw value.
     *
     * @param string $status Raw status string.
     *
     *
     * @since  1.0.0
     */
    private static function statusLabel(string $status): string
    {
        if ($status === '') {
            return '';
        }

        $key = 'COM_ALFA_STATUS_' . strtoupper($status);
        $val = Text::_($key);

        return $val === $key ? ucfirst($status) : $val;
    }

    /**
     * Map the order's hydrated payment rows (OrderModel::getItem shape:
     * Money amounts, raw columns) into the customer-facing contract the
     * email partial renders: method (frozen snapshot), formatted amount
     * (refunds prefixed with a minus), translated status.
     *
     * Reversal and chargeback rows are the ledger's own records of provider
     * facts and are not listed. A refund is shown at what still stands, net
     * of its reversals, and a refund reversed in full is not listed.
     *
     * @param object $order The canonically loaded order.
     * @param object|null $currency
     *
     * @return object[] Each: {method, amount, status}.
     *
     * @since  1.0.0
     */
    private static function emailPaymentRows(object $order, $currency): array
    {
        $out = [];
        $rows = (array) ($order->payments ?? []);

        // Hydration wraps amounts in Money; raw floats only appear on
        // synthetic/preview orders.
        $valueOf = static fn (object $row): float => \is_object($row->amount ?? null) && method_exists($row->amount, 'getAmount')
            ? (float) $row->amount->getAmount()
            : (float) ($row->amount ?? 0);

        // What each refund has had reversed, found among the same rows.
        $reversedBy = [];

        foreach ($rows as $row) {
            if (($row->payment_type ?? '') === PaymentLedger::TYPE_REVERSAL
                && ($row->transaction_status ?? '') === PaymentLedger::STATUS_COMPLETED) {
                $target = (int) ($row->id_reversed_payment ?? 0);
                $reversedBy[$target] = ($reversedBy[$target] ?? 0.0) + abs($valueOf($row));
            }
        }

        foreach ($rows as $row) {
            if (\in_array((string) ($row->payment_type ?? ''), PaymentLedger::FACT_TYPES, true)) {
                continue;
            }

            $isRefund = ($row->payment_type ?? '') === PaymentLedger::TYPE_REFUND;
            $value = abs($valueOf($row));

            if ($isRefund) {
                $value = round($value - ($reversedBy[(int) ($row->id ?? 0)] ?? 0.0), 8);

                if ($value <= 0.0) {
                    continue;
                }
            }

            $amount = self::formatMoney(value: $value, currency: $currency);

            $out[] = (object) [
                'method' => (string) ($row->payment_method ?? ''),
                'amount' => ($isRefund && $amount !== '' ? "\u{2212}" : '') . $amount,
                'status' => self::statusLabel(status: (string) ($row->transaction_status ?? '')),
            ];
        }

        return $out;
    }

    /**
     * Map the order's hydrated shipment rows into the customer-facing
     * contract the email partial renders: method (frozen snapshot),
     * tracking number, translated status.
     *
     * @param object $order The canonically loaded order.
     *
     * @return object[] Each: {method, tracking, status}.
     *
     * @since  1.0.0
     */
    private static function emailShipmentRows(object $order): array
    {
        $out = [];

        foreach ((array) ($order->shipments ?? []) as $row) {
            $out[] = (object) [
                'method' => (string) ($row->shipment_method_name ?? ''),
                'tracking' => (string) ($row->tracking_number ?? ''),
                'status' => self::statusLabel(status: (string) ($row->status ?? '')),
            ];
        }

        return $out;
    }
}
