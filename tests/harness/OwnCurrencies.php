<?php

/**
 * A run's currencies are its own, in its own process.
 *
 * WHY THIS EXISTS. A record that places an order in another currency, or formats an amount at a scale of its choosing,
 * depended on the currencies the merchant keeps: one he unpublishes, or whose decimals or format he changes, moves the
 * record although nothing in the code changed. A suite that wrote a currency of its own to the shop's table offered it
 * to every visitor while it ran, and left it behind when it stopped before its teardown.
 *
 * WHAT IT DOES. It holds the currency table in this process's own copy (tests/harness/ProcessSeam.php) and writes a
 * currency of the run's own there: its name, its decimals, its separators, its format pattern, its symbol, published or
 * not, and a code the shop does not use, from the codes no country holds (QM to QZ, then any letter), so no gateway,
 * rate or lookup of a real currency can name it. It has no ISO number, so no lookup by number finds it. The product's
 * own queries read the copy; every other process reads the real table, which is never written. The copy goes when the
 * connection closes. On a run of its own tables (harness IsolatedRun) the currency table is already the process's own:
 * nothing is held there, and the currency is written in the run's table (harness OwnRows, the one rule of the kits).
 *
 * WHO CALLS IT. A suite, once its container exists and before its first fixture, outside a transaction:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnCurrencies.php';
 *   $foreign = OwnCurrencies::make($db, name: 'order-currency foreign');
 *   $hidden = OwnCurrencies::make($db, name: 'order-currency hidden', published: false);
 *   $fine = OwnCurrencies::make($db, name: 'order-currency three', decimals: 3, decimalSeparator: ',', thousandSeparator: '.',
 *       formatPattern: '{symbol} {number}');
 *   $code = Currency::loadById($foreign)->getCode();
 *   ...
 *   ProcessSeam::untouched();   // [] when no shop row was changed
 *
 * A process the suite starts sees the currencies only if it adopts the seam (ProcessSeam::adopt()); a REST request does.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/ProcessSeam.php';
require_once __DIR__ . '/OwnRows.php';

use Joomla\Database\DatabaseInterface;

final class OwnCurrencies
{
    /** The currency table, without the prefix. */
    private const TABLE = 'alfa_currencies';

    /**
     * A currency of the run's own, in this process's copy.
     *
     * @param DatabaseInterface $db                The process's driver.
     * @param string            $name              Its name, the run's tag in it.
     * @param int               $decimals          Its scale: every amount in it is rounded, stored and shown at it.
     * @param string            $decimalSeparator  What separates the decimals.
     * @param string            $thousandSeparator What groups the thousands.
     * @param string            $formatPattern     How an amount is shown: {number} and {symbol}.
     * @param bool              $published         Whether the shop trades in it; an unpublished one is still read by
     *                                             its id, as an order placed in it reads it.
     * @param string|null       $symbol            Its symbol; its code when null.
     *
     * @return int Its id, of this run's range.
     *
     * @throws \InvalidArgumentException When the name is empty.
     * @throws \RuntimeException         When no code is left that the shop does not use.
     */
    public static function make(
        DatabaseInterface $db,
        string $name,
        int $decimals = 2,
        string $decimalSeparator = '.',
        string $thousandSeparator = ',',
        string $formatPattern = '{number} {symbol}',
        bool $published = true,
        ?string $symbol = null,
    ): int {
        if (trim($name) === '') {
            throw new \InvalidArgumentException('a currency of the run\'s own needs a name');
        }

        if (!ProcessSeam::holds(self::TABLE)) {
            OwnRows::hold($db, self::TABLE);
        }

        // The codes the copy holds: the shop's, and the run's made before this one.
        $used = array_flip(array_map('strtoupper', $db->setQuery('SELECT ' . $db->quoteName('code') . ' FROM ' . $db->quoteName('#__' . self::TABLE))->loadColumn() ?: []));
        $code = null;

        foreach (range('M', 'Z') as $second) {
            foreach (range('A', 'Z') as $third) {
                if (!isset($used['Q' . $second . $third])) {
                    $code = 'Q' . $second . $third;

                    break 2;
                }
            }
        }

        if ($code === null) {
            throw new \RuntimeException('every code from QMA to QZZ is in use: no currency of the run\'s own can be made');
        }

        return OwnRows::insert($db, self::TABLE, [
            'name' => $name, 'code' => $code, 'number' => null, 'symbol' => $symbol ?? $code, 'decimal_place' => $decimals,
            'decimal_separator' => $decimalSeparator, 'thousand_separator' => $thousandSeparator, 'format_pattern' => $formatPattern,
            'ordering' => 0, 'state' => $published ? 1 : 0, 'created_by' => 0, 'modified_by' => 0,
        ]);
    }
}
