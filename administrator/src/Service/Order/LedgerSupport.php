<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * Ledger Support: shared plumbing for the order ledgers
 *
 * The payment and shipment ledgers (PaymentLedger, ShipmentLedger) are two
 * independent CRUD + fluent-builder engines over different tables, but they
 * lean on the same low-level services: the database driver, the currency and
 * user of an order, method-name snapshotting, and warning logs. Those helpers
 * were byte-identical in both classes; this trait is their single home. The
 * plugin payload a payment or shipment row carries is LedgerPluginData's.
 *
 * All methods are private static: the trait contributes them to each using
 * class exactly as if they were declared there (late static binding keeps
 * {@see self::warn()} labelled with the concrete class).
 *
 * CONTRACT: the record-persistence helpers (getRaw/saveToTable/deleteFromTable)
 * read the using class's own schema constants, which every using class must
 * define: TABLE, PK, NULLABLE_INT_COLUMNS, NULLABLE_DATE_COLUMNS and
 * NULLABLE_ENUM_COLUMNS (the last may be an empty array).
 *
 * @since  1.0.0
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\MysqlError;
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactAmount;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\StoredDecimal;
use Exception;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use RuntimeException;
use Throwable;

trait LedgerSupport
{
    /**
     * The bound on the wait for an order's lock inside {@see PaymentLedger::withLockWait()}, in seconds; null outside
     * it, where the lock waits the server's own limit. Each class using the trait holds its own.
     *
     * @since  3.0.0
     */
    private static ?int $lockWait = null;

    /**
     * Lock one or more order rows FOR UPDATE, in a canonical order.
     *
     * Ascending by id, de-duplicated: when a write touches two orders, two
     * concurrent writes touching the same pair must take them in the same
     * sequence or they deadlock on each other instead of queueing.
     *
     * A missing row is refused rather than skipped: FOR UPDATE on an absent
     * id takes a GAP lock, and two writers aiming at the same absent id
     * deadlock rather than order.
     *
     * @param object $db Database driver (already inside a transaction)
     * @param int ...$orderIds Order PKs; zero and duplicates are ignored
     *
     * @return bool False if any named order does not exist, or if the row
     *              cannot be locked (another writer holds it)
     *
     * One lock, one implementation, for every ledger that writes an order's money: the payments ledger and the
     * disputes ledger take their orders through it, in the same order.
     *
     * @since  2.0.0
     */
    private static function lockOrders(object $db, int ...$orderIds): bool
    {
        $ids = array_values(array_unique(array_filter($orderIds, static fn (int $id): bool => $id > 0)));
        sort($ids);

        // Inside withLockWait() the lock waits the caller's bound, set on the session for these statements alone.
        $serverWait = null;

        if (self::$lockWait !== null && $ids !== []) {
            $serverWait = (int) $db->setQuery('SELECT @@SESSION.innodb_lock_wait_timeout')->loadResult();
            $db->setQuery('SET SESSION innodb_lock_wait_timeout = ' . self::$lockWait)->execute();
        }

        try {
            return self::lockOrderRows($db, $ids);
        } finally {
            if ($serverWait !== null) {
                try {
                    $db->setQuery('SET SESSION innodb_lock_wait_timeout = ' . $serverWait)->execute();
                } catch (Throwable $e) {
                    // The lock's own answer stands; the session keeps the shorter wait until it ends.
                    Log::add('[PaymentLedger] lockOrders(): the session\'s lock wait could not be set back to ' . $serverWait . ' seconds: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.orders');
                }
            }
        }
    }

    /**
     * Lock the order rows, in the order given ({@see self::lockOrders()}).
     *
     * @param object $db Database driver (already inside a transaction)
     * @param int[] $ids Order PKs, ascending, above zero, each once
     *
     * @return bool False if any named order does not exist, or if the row cannot be locked (another writer holds it)
     *
     * @since  3.0.0
     */
    private static function lockOrderRows(object $db, array $ids): bool
    {
        foreach ($ids as $id) {
            $db->setQuery(
                'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__alfa_orders')
                . ' WHERE ' . $db->quoteName('id') . ' = ' . $id . ' FOR UPDATE',
            );

            try {
                $locked = (int) $db->loadResult();
            } catch (Throwable $e) {
                // ONLY a lock-wait timeout (1205) is an ordinary refusal: it
                // rolls back the statement, leaving the caller's transaction
                // intact to be refused cleanly. A deadlock (1213) rolls back
                // the whole transaction server-side, so reporting it as "busy"
                // would let the caller commit a transaction the server has
                // already discarded, and every other error is a real fault.
                // Both must keep throwing.
                if (MysqlError::number($e) !== 1205) {
                    throw $e;
                }

                self::warnFailure(message: "lockOrders(): order #{$id} is held by another writer", failure: $e, shown: StaffWords::of('COM_ALFA_REFUSE_ORDER_BUSY', $id));
                self::noteVerdict(kind: PaymentLedger::VERDICT_LOCK_NOT_TAKEN, code: '', orderId: $id);

                return false;
            }

            if ($locked !== $id) {
                self::warn(message: "lockOrders(): order #{$id} does not exist", shown: StaffWords::of('COM_ALFA_REFUSE_ORDER_GONE', $id));
                self::noteVerdict(kind: PaymentLedger::VERDICT_REFUSED, code: 'order_missing', orderId: $id);

                return false;
            }
        }

        return true;
    }

    /**
     * The Joomla database driver.
     *
     *
     * @since  1.0.0
     */
    private static function db(): \Joomla\Database\DatabaseDriver
    {
        return Factory::getContainer()->get('DatabaseDriver');
    }

    /**
     * Load one ledger row by primary key.
     *
     * @param int $id Row PK.
     *
     * @return object|null The row, or null when absent.
     *
     * @since  1.0.0
     */
    private static function getRaw(int $id): ?object
    {
        $db = self::db();
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName(self::TABLE))
            ->where($db->quoteName(self::PK) . ' = ' . (int) $id);

        $db->setQuery($query);

        return $db->loadObject() ?: null;
    }

    /**
     * Insert or update a ledger row, keyed by the primary key present in
     * $data, and tell of a failure through warn() ({@see self::writeRow()}).
     *
     * @param array $data Row data (by reference; PK back-filled on insert).
     *
     * @return bool True on success, false on failure (logged via warn()).
     *
     * @since  1.0.0
     */
    private static function saveToTable(array &$data): bool
    {
        $failure = self::writeRow($data);

        if ($failure !== null) {
            LedgerFailures::note();
            self::warn(message: $failure, shown: StaffWords::of('COM_ALFA_REFUSE_NOT_SAVED'));

            return false;
        }

        return true;
    }

    /**
     * Insert or update a ledger row, keyed by the primary key present in
     * $data. Unknown keys are stripped to real table columns, and the three
     * nullable-column sets are sanitised ('' -> null) so MySQL strict mode
     * accepts them. On insert, the new PK is written back into $data.
     *
     * The failure is answered, not told: the caller logs it, and decides who
     * reads it (saveToTable() through warn(); the payments ledger's create()
     * and update() through their refusal, which queues no database text).
     *
     * @param array $data Row data (by reference; PK back-filled on insert).
     *
     * @return string|null Null when the row is written; otherwise the failure's detail, for the log alone (a driver's
     *                     message included).
     *
     * @since  2.2.1
     */
    private static function writeRow(array &$data): ?string
    {
        $db = self::db();

        // Filter to real DB columns: unknown keys safely stripped
        $tableColumns = $db->getTableColumns(self::TABLE);
        $filtered = array_intersect_key($data, $tableColumns);

        if (empty($filtered)) {
            return 'saveToTable(): no valid columns after filtering';
        }

        // Sanitize nullable columns: forms send '' which MySQL strict rejects
        foreach ([...self::NULLABLE_INT_COLUMNS, ...self::NULLABLE_ENUM_COLUMNS] as $col) {
            if (array_key_exists($col, $filtered) && $filtered[$col] === '') {
                $filtered[$col] = null;
            }
        }
        foreach (self::NULLABLE_DATE_COLUMNS as $col) {
            if (array_key_exists($col, $filtered) && empty($filtered[$col])) {
                $filtered[$col] = null;
            }
        }

        // A gateway reference that overflows its column must never cost us the
        // row: the charge already happened at the gateway, and a ledger without
        // it is a money hole. Clamp to what the column holds and say so loudly;
        // the full value stays in the gateway's own logs.
        self::clampGatewayReference($filtered);

        $isNew = empty($filtered[self::PK]) || (int) $filtered[self::PK] === 0;

        try {
            if ($isNew) {
                unset($filtered[self::PK]);
                $obj = (object) $filtered;
                $db->insertObject(self::TABLE, $obj, self::PK);
                $data[self::PK] = $obj->{self::PK} ?? $db->insertid();
            } else {
                $obj = (object) $filtered;
                // $nulls = TRUE. updateObject() defaults to false, which
                // SKIPS every null column, so a field the caller
                // deliberately CLEARED is silently left at its old value.
                // The nullable-column sanitising above exists precisely to
                // turn a form's '' into null, and without this that work was
                // thrown away on every update: clearing a refund's credit-note
                // attribution, its refund link or its processed_at read as
                // saved and changed nothing.
                $db->updateObject(self::TABLE, $obj, self::PK, true);
                $data[self::PK] = $filtered[self::PK];
            }
        } catch (Exception $e) {
            if (TransactionState::endedBy($db, $e)) {
                throw $e;
            }

            return 'saveToTable() failed: ' . ErrorText::of($e);
        }

        // A payment or a shipment row can change the order's reconciliation facts: the kept check is out of date once
        // this commits.
        ReconciliationStore::changed(db: $db);

        return null;
    }

    /**
     * Trim over-long gateway references to their column width.
     *
     * `transaction_id` is the one column a third party fills with a value we do
     * not control, and MySQL in strict mode rejects the whole INSERT when it
     * overflows, which would lose the payment attempt entirely. Truncating a
     * reference degrades
     * lookup; dropping the row loses the money trail, so we truncate and warn.
     *
     * @param array $filtered Row about to be written (by reference).
     *
     *
     * @since  1.0.0
     */
    private static function clampGatewayReference(array &$filtered): void
    {
        $column = 'transaction_id';

        if (!isset($filtered[$column]) || !\is_string($filtered[$column])) {
            return;
        }

        $limit = self::textColumnLimit($column);
        $value = $filtered[$column];

        if ($limit <= 0 || mb_strlen($value) <= $limit) {
            return;
        }

        $filtered[$column] = mb_substr($value, 0, $limit);

        // The prefix is what identifies the producer next time: a reference this
        // long is usually a payload or an error text a gateway put in the id
        // field, and without a sample the log cannot say whose it was.
        self::warn(
            message: \sprintf(
                'gateway reference was %d characters, longer than %s holds (%d), stored truncated so the payment row survives. Starts with: %s...',
                mb_strlen($value),
                $column,
                $limit,
                ErrorText::of(mb_substr($value, 0, 32)),
            ),
            shown: StaffWords::of('COM_ALFA_REFERENCE_CUT', mb_strlen($value), $limit),
        );
    }

    /**
     * How many characters a text column of this table holds.
     *
     * `getTableColumns()` in its default shape answers 'varchar' with no width,
     * so the declared length has to come from the full column definition, read
     * once per request and remembered.
     *
     * @param string $column Column name.
     *
     * @return int Declared length, or 0 when the column is not a sized text column.
     *
     * @since  1.0.0
     */
    private static function textColumnLimit(string $column): int
    {
        static $limits = null;

        if ($limits === null) {
            $limits = [];

            try {
                foreach (self::db()->getTableColumns(self::TABLE, false) as $name => $definition) {
                    if (preg_match('/^(?:var)?char\((\d+)\)/i', (string) ($definition->Type ?? ''), $m)) {
                        $limits[$name] = (int) $m[1];
                    }
                }
            } catch (Throwable $e) {
                // A driver that cannot describe the table simply gets no clamp.
                $limits = [];
            }
        }

        return $limits[$column] ?? 0;
    }

    /**
     * Delete one ledger row by primary key.
     *
     * @param int $id Row PK.
     *
     * @return bool True on success, false on failure (logged via warn()).
     *
     * @since  1.0.0
     */
    private static function deleteFromTable(int $id): bool
    {
        $db = self::db();
        $query = $db->getQuery(true)
            ->delete($db->quoteName(self::TABLE))
            ->where($db->quoteName(self::PK) . ' = ' . (int) $id);

        try {
            $db->setQuery($query);
            $db->execute();
        } catch (Exception $e) {
            // A failure that ended the transaction the delete runs in reaches the caller (delete() has one).
            if (TransactionState::endedBy($db, $e)) {
                throw $e;
            }

            LedgerFailures::note();
            self::warnFailure(message: 'deleteFromTable() failed', failure: $e, shown: StaffWords::of('COM_ALFA_REFUSE_NOT_DELETED'));
            return false;
        }

        ReconciliationStore::changed(db: $db);

        return true;
    }

    /**
     * Resolve a payment/shipment method name for the snapshot columns.
     *
     * Snapshot at save time: survives method deletion. Method names are
     * multilingual (per-language aux tables); the base row carries none, so
     * a plain getItem() snapshots ''; resolve via the language tables
     * (current tag -> site default), like checkout.
     *
     * A name that cannot be read is an error, not an empty name: the row keeps what is written here for good.
     *
     * @param string $modelName 'Payment' or 'Shipment'
     * @param int $methodId Method row PK
     *
     * @return string Method name, or empty string if not found
     *
     * @throws RuntimeException When the name cannot be read ({@see MultilingualHelper::getTranslatedValue()}).
     *
     * @since  1.0.0
     */
    private static function resolveMethodName(string $modelName, int $methodId): string
    {
        if ($methodId <= 0) {
            return '';
        }

        $map = [
            'Payment' => ['#__alfa_payments', 'id_payment'],
            'Shipment' => ['#__alfa_shipments', 'id_shipment'],
        ];

        if (!isset($map[$modelName])) {
            return '';
        }

        return MultilingualHelper::getTranslatedValue(
            id:                $methodId,
            tableName:         $map[$modelName][0],
            primaryColumnName: $map[$modelName][1],
            field:             'name',
        );
    }

    /**
     * Resolve a payment/shipment method's PLUGIN ELEMENT for the snapshot.
     *
     * The sibling of resolveMethodName(), and the more important of the two: a
     * name is a label, this is identity. It is what boots the plugin that can
     * refund the card, and once the method row is deleted there is nowhere
     * else to learn it: the name cannot be reverse-engineered into an
     * element, and on this codebase it is not even unique (the credit ledger
     * writes 'Customer credit' onto rows whose method is the order's real one).
     *
     * Unlike the name this lives on the BASE row, not the per-language aux
     * tables, so it is a plain single-column read.
     *
     * @param string $modelName 'Payment' or 'Shipment'
     * @param int $methodId Method row PK
     *
     * @return string Plugin element, or '' if the method is gone
     *
     * @since  2.0.0
     */
    private static function resolveMethodType(string $modelName, int $methodId): string
    {
        if ($methodId <= 0) {
            return '';
        }

        $table = ['Payment' => '#__alfa_payments', 'Shipment' => '#__alfa_shipments'][$modelName] ?? '';

        if ($table === '') {
            return '';
        }

        try {
            $db = self::db();

            // #__alfa_shipments.type is `text` where the payments one is
            // varchar(50); the column it feeds is varchar(50) on both sides.
            return substr((string) $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('type'))
                    ->from($db->quoteName($table))
                    ->where($db->quoteName('id') . ' = ' . $methodId),
            )->loadResult(), 0, 50);
        } catch (Exception $e) {
            return '';
        }
    }

    /**
     * The write boundary of a ledger row's money: the caller's figure as the
     * text its decimal column is handed.
     *
     * A ledger row's money is money in its ORDER'S currency, at the order's
     * frozen scale: a payment, a refund and a shipping cost alike (create()
     * stamps id_currency from OrderCurrency::idOf()). A Money in another
     * currency is refused here, the last point where both the Money and the
     * order are in hand: €20 booked against a £-denominated order as a bare
     * "20.00" reconciles to nothing and is invisible afterwards. A Money of
     * that currency is read again at the order's frozen scale
     * ({@see self::frozenScaleMoney()}); one finer than that scale is refused by
     * name and never stored finer.
     *
     * Any other figure (a typed text, an integer, a float) carries no currency
     * to disagree with and is read once as the order's money
     * ({@see Money::of()}): a text exactly, a float at the digits Money reads
     * it at. The column is handed the exact decimal text of that Money, never
     * a float, which a database driver prints with fourteen significant digits.
     *
     * @param mixed $value Money, a numeric text, or a number; null and '' are nothing.
     * @param int $orderId Order whose currency the figure must be in.
     * @param string $field Column name, for the refusal message.
     *
     * @return string|false The column's text; false = refused, nothing may be written.
     *
     * @throws OrderCurrencyException When the order names no currency.
     *
     * @since  2.0.0
     */
    private static function moneyForStorage(mixed $value, int $orderId, string $field): string|false
    {
        $currency = OrderCurrency::of(orderId: $orderId);

        if ($value instanceof Money) {
            if (!$value->getCurrency()->equals($currency)) {
                self::warn(
                    message: sprintf(
                        '%s is in %s but order #%d is in %s; refusing the write rather than storing a bare number',
                        $field,
                        $value->getCurrency()->getCode(),
                        $orderId,
                        $currency->getCode(),
                    ),
                    shown: StaffWords::of('COM_ALFA_REFUSE_AMOUNT_CURRENCY', $value->getCurrency()->getCode(), $orderId, $currency->getCode()),
                );
                // The verdict's code: PaymentLedger::REFUSAL_AMOUNT_CURRENCY, written as its value because this trait
                // serves the shipments ledger too.
                self::noteVerdict(kind: 'refused', code: 'amount_currency', orderId: $orderId);

                return false;
            }

            $atScale = self::frozenScaleMoney(value: $value, currency: $currency);

            if ($atScale === null) {
                self::warn(
                    message: sprintf(
                        '%s %s is finer than order #%d\'s money, which is kept at %d decimal places; nothing was written',
                        $field,
                        ExactAmount::ofMoney($value)->text(),
                        $orderId,
                        $currency->getDecimalPlaces(),
                    ),
                    shown: StaffWords::of('COM_ALFA_CREDIT_REFUND_AMOUNT_SCALE', ExactAmount::ofMoney($value)->text(), $currency->getCode(), $currency->getDecimalPlaces()),
                );
                self::noteVerdict(kind: 'refused', code: 'amount_scale', orderId: $orderId);

                return false;
            }

            return StoredDecimal::of($atScale);
        }

        if ($value !== null && !\is_string($value) && !\is_int($value) && !\is_float($value)) {
            self::warn(sprintf('%s of order #%d is not an amount of its money (%s given); nothing was written', $field, $orderId, get_debug_type($value)));
            self::noteVerdict(kind: 'refused', code: 'amount_invalid', orderId: $orderId);

            return false;
        }

        try {
            return StoredDecimal::of(Money::of($value === null || $value === '' ? 0 : $value, $currency));
        } catch (InvalidArgumentException $e) {
            self::warn(
                message: sprintf('%s of order #%d is not an amount of its money (%s); nothing was written', $field, $orderId, ErrorText::of($e)),
                shown: StaffWords::of('COM_ALFA_CREDIT_REFUND_AMOUNT_INVALID', (string) $value),
            );
            self::noteVerdict(kind: 'refused', code: 'amount_invalid', orderId: $orderId);

            return false;
        }
    }

    /**
     * A Money of the order's currency, read again at the order's frozen scale.
     *
     * Currency::equals() compares the currency's number only, so a Money made
     * from the currency's row after its scale changed passes as the order's
     * money while its minor units are of another scale. Its exact digits are
     * read at the order's scale; a figure finer than that scale is not money
     * of the order and is answered as null, never rounded.
     *
     * @param Money $value A Money of the order's currency number.
     * @param Currency $currency The order's currency at its frozen scale.
     *
     * @return Money|null The same figure at the order's scale; null when finer.
     *
     * @since 2.0.0
     */
    private static function frozenScaleMoney(Money $value, Currency $currency): ?Money
    {
        $text = ExactAmount::ofMoney($value)->text();
        $point = strpos($text, '.');

        if ($point !== false && \strlen($text) - $point - 1 > $currency->getDecimalPlaces()) {
            return null;
        }

        return Money::of($text, $currency);
    }

    /**
     * Get the current authenticated user's ID.
     *
     * Returns 0 for guests and CLI contexts.
     *
     *
     * @since  1.0.0
     */
    private static function getCurrentUserId(): int
    {
        try {
            return Factory::getApplication()->getIdentity()->id ?? 0;
        } catch (Exception $e) {
            return 0;
        }
    }

    /**
     * Why a write names, in a column that holds one word of a fixed list, something that is none of its words; null
     * when each such column it names holds one of its own.
     *
     * A ledger compares these words exactly, and the database does not: it takes a word in another letter case or
     * with spaces after it as the word itself, for a list it keeps itself also the word's number in the list, and in a
     * text column any text at all. A write that named one was so stored as a cancelled payment, a refund, a provider's
     * fact or a cancelled parcel that no rule of the ledger had judged as one, and no plugin had been asked about. A
     * column left out names nothing, and neither does the empty choice of a column that may hold no word
     * (NULLABLE_ENUM_COLUMNS).
     *
     * @param array $data The write.
     * @param array<string, list<string>> $words The words of each such column of the ledger's table.
     *
     * @return string|null The refusal, in plain English for the orders log.
     *
     * @since  3.0.1
     */
    private static function wordRefusal(array $data, array $words): ?string
    {
        foreach ($words as $column => $own) {
            $value = $data[$column] ?? null;

            if ($value === null || ($value === '' && \in_array($column, self::NULLABLE_ENUM_COLUMNS, true))) {
                continue;
            }

            if (!\is_string($value) || !\in_array($value, $own, true)) {
                // Of a text, its first characters: a request can send any length.
                $given = \is_string($value) ? mb_substr($value, 0, 32) : $value;

                return sprintf(
                    '%s %s is none of: %s',
                    $column,
                    \is_scalar($given) ? json_encode($given, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) : get_debug_type($given),
                    implode(', ', $own),
                );
            }
        }

        return null;
    }

    /**
     * Log a warning to the Joomla log and the admin message area.
     *
     * The log tag is the concrete ledger class (via late static binding), so
     * PaymentLedger and ShipmentLedger stay distinguishable in the log. The
     * message is plain text: the log takes it as is, the message area escaped.
     * A sentence written for the operator names its call in the log only.
     *
     * Queued for staff and API clients only, never on a storefront request:
     * a shopper is told by the plugin, in its own words. What
     * is queued may be other words than what is logged ($shown), made a
     * sentence of its own where they are a reason: a database driver's text
     * and a call's name stay in the log.
     *
     * @param string $message Warning text (plain text, never markup)
     * @param string $context The call it concerns, for the log only ('create()'); empty when the message names it.
     * @param string|null $shown What staff read, when it differs from the log line.
     *
     *
     * @since  1.0.0
     */
    private static function warn(string $message, string $context = '', ?string $shown = null): void
    {
        $label = substr((string) strrchr(static::class, '\\'), 1);

        Log::add('[' . $label . '] ' . ($context !== '' ? $context . ': ' : '') . $message, Log::WARNING, 'com_alfa.orders');

        try {
            $app = Factory::getApplication();

            if (!$app->isClient('administrator') && !$app->isClient('api')) {
                return;
            }

            // Plain text, and the queue renders HTML: a message can quote a
            // typed Transaction ID or a driver error that echoes a value.
            $app->enqueueMessage(htmlspecialchars($shown !== null ? StaffWords::alone($shown) : $message, ENT_QUOTES, 'UTF-8'), 'error');
        } catch (Exception $e) {
            // Silently ignore: CLI or early boot context
        }
    }

    /**
     * Warn of a failure whose own text (a database driver's message, which can
     * name a table) is for the log only: the log line is the message
     * and the failure's text, staff and API clients read $shown alone.
     * The one place a ledger's failure warning keeps its text out of the queue.
     *
     * @param string $message What failed, for the log.
     * @param Throwable $failure The failure; its text goes to the log only.
     * @param string $shown What staff read, from the language file ({@see StaffWords::of()}).
     * @param string $context The call it concerns, for the log only; empty when the message names it.
     *
     * @since  3.0.0
     */
    private static function warnFailure(string $message, Throwable $failure, string $shown, string $context = ''): void
    {
        self::warn(message: $message . ': ' . ErrorText::of($failure), context: $context, shown: $shown);
    }

    /**
     * Note what a write did not do, for a verdict: the payments ledger keeps it
     * ({@see PaymentLedger::noteVerdict()}, which replaces this one there); the shipments ledger answers
     * no verdict, so the note goes nowhere.
     *
     * @param string $kind The verdict kind's value.
     * @param string $code The refusal code's value, '' for another kind.
     * @param int $orderId The order, 0 when none is known.
     * @param mixed $plain Unused here.
     * @param array $figures Unused here.
     * @param int $rowId Unused here.
     * @param bool $existing Unused here.
     *
     * @since  3.0.0
     */
    private static function noteVerdict(
        string $kind,
        string $code,
        int $orderId = 0,
        mixed $plain = null,
        array $figures = [],
        int $rowId = 0,
        bool $existing = false,
    ): void {
    }
}
