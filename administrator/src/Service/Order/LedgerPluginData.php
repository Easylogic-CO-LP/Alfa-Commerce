<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Site\Service\Data\PluginPayload;
use Alfa\Component\Alfa\Site\Service\Data\ValueException;
use Closure;
use JsonException;
use Throwable;

/**
 * The plugin payload a payment or shipment row carries (plugin_data), staged on a ledger's builder and merged into the
 * row when it is saved.
 *
 * Used by the ledgers whose rows carry one, PaymentLedger and ShipmentLedger, beside LedgerSupport: their builders
 * keep the row's columns in $this->data, and the merge reads and writes the row through LedgerSupport's db() and the
 * class's TABLE and PK. A dispute row carries no plugin payload, so DisputeLedger uses LedgerSupport alone.
 *
 * @since  2.3.0
 */
trait LedgerPluginData
{
    //  THE PLUGIN PAYLOAD: the opaque JSON column every payment and shipment row carries
    //
    //  `plugin_data` is whatever the carrier or gateway needs to remember about
    //  this row: a locker id, an instalment term, a label URL, the last event a
    //  webhook reported. The core never looks inside it. A named column per
    //  plugin concept would be a core schema that changes every time somebody
    //  writes a plugin, and would leave every OTHER plugin carrying dead
    //  columns.
    //
    //  THREE OPERATIONS, AND THE THIRD IS NOT THE SECOND:
    //
    //      ->pluginData(['parcel_id' => $id, 'status' => 'booked'])  write keys
    //      ->pluginData(['last_error' => null])                      write null
    //      ->removePluginData(['label_url'])                         drop keys
    //
    //  Storing null says "asked, and there is no answer". Removing says "this
    //  fact no longer exists". A reader can tell them apart: has() is true for
    //  the first and false for the second, so they must be different calls
    //  here too; a single method that treated null as an erase would collapse
    //  them and there would be no way back.
    //
    //  PLUGINS PASS ARRAYS, NEVER JSON. Encoding is this layer's business, and
    //  it happens once, here, at save time. A plugin that json_encode()s its own
    //  payload double-encodes it the moment somebody merges into it.

    /**
     * Keys staged for writing, in the order they were staged.
     *
     *
     * @since  2.0.0
     */
    protected array $pluginDataSet = [];

    /**
     * Keys staged for removal.
     *
     * @var string[]
     *
     * @since  2.0.0
     */
    protected array $pluginDataRemove = [];

    /**
     * Merge keys into this row's plugin payload.
     *
     *     $this->shipmentUpdate($id)
     *         ->pluginData(['parcel_id' => $parcelId, 'status' => 'booked'])
     *         ->save();
     *
     * STAGES; save() PERSISTS. Nothing is read or written until save(), and
     * that is what makes the merge safe: the payload already in the row is read
     * at the moment of writing, with the row held, not when the builder was
     * created. A booking that takes three seconds on the carrier's API cannot
     * overwrite a webhook that landed during those three seconds: the
     * webhook's keys are still there when the merge runs, and only the keys
     * named here change.
     *
     * MERGE DEPTH: ONE LEVEL, and that is deliberate and unchanged. The merge is
     * array_merge() over the top-level keys, so:
     *
     *   - a key named here REPLACES what was stored under it, wholesale. Writing
     *     ['tracking' => ['state' => 'in_transit']] over
     *     ['tracking' => ['state' => 'booked', 'at' => '...']] leaves the 'at'
     *     behind: read, change and write the whole sub-array instead.
     *   - a key NOT named here is left exactly as it was.
     *   - INTEGER-LIKE KEYS ARE APPENDED, NOT OVERWRITTEN: array_merge()
     *     renumbers them. Use string keys; '0' and '1' do not mean what they
     *     look like they mean.
     *
     * Values must survive a round trip through JSON: strings, numbers, booleans,
     * null, and arrays of those. Objects, resources, NAN and INF are refused
     * here rather than written as something else.
     *
     * @param array $data Keys to merge in.
     *
     *
     * @throws ValueException When a value cannot be stored.
     *
     * @since  2.0.0
     */
    public function pluginData(array $data): static
    {
        self::assertStorable($data);

        // Later calls win over earlier ones, the same way the final merge will
        // treat them against the stored row.
        $this->pluginDataSet = array_merge($this->pluginDataSet, $data);

        // Setting a key that was staged for removal cancels the removal: the
        // last thing the caller said about that key is what it meant.
        $this->pluginDataRemove = array_values(
            array_diff($this->pluginDataRemove, array_keys($data)),
        );

        return $this;
    }

    /**
     * Drop keys from this row's plugin payload.
     *
     *     $this->shipmentUpdate($id)->removePluginData(['label_url'])->save();
     *
     * NOT THE SAME AS WRITING NULL. This leaves no trace of the key at all, so
     * a reader's has() answers false and a typed accessor falls back to its
     * default. Write null instead when the fact still applies and its value is
     * simply unknown.
     *
     * Removing a key that was never there is not an error: the outcome asked
     * for is the outcome already in place.
     *
     * @param string[] $keys Keys to drop.
     *
     *
     * @since  2.0.0
     */
    public function removePluginData(array $keys): static
    {
        foreach ($keys as $key) {
            if (!\is_string($key) || $key === '') {
                throw new ValueException(
                    static::class . '::removePluginData(): keys must be non-empty strings.',
                );
            }

            // A key removed after being staged for writing is removed: again,
            // the last instruction wins.
            unset($this->pluginDataSet[$key]);

            if (!\in_array($key, $this->pluginDataRemove, true)) {
                $this->pluginDataRemove[] = $key;
            }
        }

        return $this;
    }

    /**
     * Whether this builder has payload changes waiting to be written.
     *
     * The builders' "nothing changed, do not write" short-circuit reads this:
     * a save whose ONLY change is a payload key is still a save.
     *
     *
     * @since  2.0.0
     */
    protected function hasStagedPluginData(): bool
    {
        return $this->pluginDataSet !== [] || $this->pluginDataRemove !== [];
    }

    /**
     * Resolve the staged changes against a row that is not there yet.
     *
     * Nothing to merge with and nothing to remove from, so the staged keys ARE
     * the payload.
     *
     *
     * @since  2.0.0
     */
    protected function stagePluginDataForCreate(): void
    {
        if (!$this->hasStagedPluginData()) {
            return;
        }

        $this->data['plugin_data'] = self::encodePayload($this->pluginDataSet);
    }

    /**
     * Write a row, merging any staged payload into it under the row's own lock.
     *
     * WHY A TRANSACTION FOR AN OPAQUE COLUMN. Two writers reach one row by
     * design: a webhook reporting what the carrier did, and an operator doing
     * something in the admin. Both merge, so both must read-modify-write, and
     * two unsynchronised read-modify-writes lose whichever finished first.
     * Holding the row from the read until the write commits is what makes
     * "unrelated keys are preserved" true rather than usually true.
     *
     * The lock is taken ONLY when there is a payload to merge; an ordinary
     * status change pays nothing for this.
     *
     * transactionStart(true) degrades to a SAVEPOINT when something has already
     * opened a transaction, so this composes inside placement.
     *
     * @param int $id The row being written.
     * @param Closure $write fn(): int|false - performs the actual row write.
     *
     * @return int|false Whatever the write returned.
     *
     * @since  2.0.0
     */
    protected function writeWithPluginData(int $id, Closure $write): int|false
    {
        if (!$this->hasStagedPluginData()) {
            return $write();
        }

        $db = self::db();
        $db->transactionStart(true);

        try {
            $this->mergeStagedPluginData($id);

            $result = $write();

            if ($result === false) {
                TransactionState::rollBackLevel($db);

                return false;
            }

            TransactionState::commitLevel($db);

            return $result;
        } catch (Throwable $e) {
            TransactionState::rollBackLevel($db, $e);

            throw $e;
        }
    }

    /**
     * The staged payload's merge, for a write that holds its row itself.
     *
     * A compare-and-set takes its own lock and reads the status before it
     * writes, so it cannot be wrapped in {@see self::writeWithPluginData()}.
     * It runs this instead, with the row held and the write about to go out:
     * the stored payload is read then, the staged changes are applied, and the
     * column's new text goes out in the same UPDATE as the rest of the row. A
     * write that does not go out (a lost race, a refusal) stores none of it.
     *
     * @param int $id The row.
     *
     * @return Closure|null fn(): string, the column's new text; null when
     *                      nothing is staged.
     *
     * @since  2.3.0
     */
    protected function payloadMergeFor(int $id): ?Closure
    {
        if (!$this->hasStagedPluginData()) {
            return null;
        }

        return function () use ($id): string {
            $this->mergeStagedPluginData($id);

            return (string) $this->data['plugin_data'];
        };
    }

    /**
     * Read the stored payload with the row held, apply the staged changes, and
     * put the result where the row write will pick it up.
     *
     * @param int $id The row.
     *
     *
     * @throws ValueException When what is stored cannot be read.
     *
     * @since  2.0.0
     */
    private function mergeStagedPluginData(int $id): void
    {
        $db = self::db();

        $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('plugin_data'))
                ->from($db->quoteName(self::TABLE))
                ->where($db->quoteName(self::PK) . ' = ' . $id)
            . ' FOR UPDATE',
        );

        $current = PluginPayload::of(
            $db->loadResult(),
            self::TABLE . ' #' . $id . '.plugin_data',
        )->toArray();

        // array_merge, not '+' and not a recursive merge: documented on
        // pluginData() and relied on by callers that replace a sub-array whole.
        $merged = array_merge($current, $this->pluginDataSet);

        foreach ($this->pluginDataRemove as $key) {
            unset($merged[$key]);
        }

        $this->data['plugin_data'] = self::encodePayload($merged);
    }

    /**
     * Refuse anything that cannot come back out of the column as it went in.
     *
     * Checked when it is STAGED, not when it is written, so the refusal names
     * the call that made the mistake instead of surfacing three lines later
     * inside save() with no clue which key was at fault.
     *
     * @param array $data The keys being staged.
     *
     *
     * @throws ValueException When a key or value cannot be stored.
     *
     * @since  2.0.0
     */
    private static function assertStorable(array $data): void
    {
        foreach ($data as $key => $value) {
            if (!\is_string($key) || $key === '') {
                throw new ValueException(sprintf(
                    '%s::pluginData(): keys must be non-empty strings, %s given.',
                    static::class,
                    \is_int($key) ? 'the integer ' . $key : \gettype($key),
                ));
            }

            self::assertStorableValue($key, $value);
        }
    }

    /**
     * One value, checked to the bottom of whatever it nests.
     *
     * @param string $key The key being written, for the message.
     * @param mixed $value The value.
     * @param int $depth How deep we already are.
     *
     *
     * @throws ValueException When the value cannot be stored.
     *
     * @since  2.0.0
     */
    private static function assertStorableValue(string $key, mixed $value, int $depth = 0): void
    {
        if ($depth > 32) {
            throw new ValueException(sprintf(
                '%s::pluginData(): "%s" nests too deeply to store.',
                static::class,
                $key,
            ));
        }

        if ($value === null || \is_bool($value) || \is_int($value) || \is_string($value)) {
            return;
        }

        if (\is_float($value)) {
            if (is_nan($value) || is_infinite($value)) {
                throw new ValueException(sprintf(
                    '%s::pluginData(): "%s" is %s, which JSON cannot express.',
                    static::class,
                    $key,
                    is_nan($value) ? 'NAN' : 'INF',
                ));
            }

            return;
        }

        if (\is_array($value)) {
            foreach ($value as $nested) {
                self::assertStorableValue($key, $nested, $depth + 1);
            }

            return;
        }

        // Objects included, deliberately. A payload is a record, not a live
        // graph: an object that round-trips to an associative array is not the
        // same thing coming back, and one that does not round-trip at all is a
        // silent data loss. Callers convert to arrays themselves, so the shape
        // they get back is the shape they chose.
        throw new ValueException(sprintf(
            '%s::pluginData(): "%s" is %s, which cannot be stored: pass scalars, null or arrays.',
            static::class,
            $key,
            \is_object($value) ? 'an instance of ' . $value::class : \gettype($value),
        ));
    }

    /**
     * The payload, as the column stores it.
     *
     * @param array $payload The merged payload.
     *
     *
     * @throws ValueException When encoding fails after all.
     *
     * @since  2.0.0
     */
    private static function encodePayload(array $payload): string
    {
        try {
            return json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            );
        } catch (JsonException $e) {
            // In practice a string that is not valid UTF-8: a name that came
            // in through an import in the wrong encoding. Refusing beats
            // writing the empty string, which would erase the whole payload.
            throw new ValueException(sprintf(
                '%s: the payload could not be encoded (%s).',
                static::class,
                ErrorText::of($e),
            ), 0, $e);
        }
    }
}
