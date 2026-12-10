<?php

/**
 * A run places its orders in order statuses of its own, in its own process.
 *
 * WHY THIS EXISTS. A record placed its orders in "the shop's first published status that mails nobody and issues
 * nothing": it depended on how the merchant set up his statuses (a commercial setting), a shop without such a status
 * could not run it, and a merchant's edit of that status (a mail switched on, a document rule) moved the record or sent
 * his customers' mail about the run's orders. Writing the shop's status rows to suit the run would change every order
 * screen while it runs.
 *
 * WHAT IT DOES. Off a run it holds the status table, its per-language name tables and the administrator recipients a
 * status's save rewrites (alfa_orderstatus_recipients) in this process's own copies (tests/harness/ProcessSeam.php):
 * every table the status's model writes (HELD, read against the model's code by tests/setup/own-statuses-suite.php).
 * On a run of its own tables (harness IsolatedRun) those tables are already the process's own and nothing is held:
 * the rows are written in the run's tables (harness OwnRows, the one rule of the kits). It writes a status of the
 * run's own there, named in every language table. By default
 * the status is quiet: published, neither the initial status nor one of the cancelled or completed families, no
 * customer cancel, no mail to anybody, no document, no delivery note, no download, no payment asked before it, stock
 * as the shop's seeded working statuses leave it (QUIET). A suite asks for the roles and gates an arm needs on top of
 * it. The product's own queries read the copies, or the run's tables, and the statuses it read before are forgotten;
 * off a run every other process reads the real tables, which are never written. The copies go when the connection
 * closes, a run's tables with the run.
 *
 * Where the code under test picks a status by itself (the first published status of a stock claim, the initial
 * status, the status a customer's cancel moves an order to), alone() leaves the run's statuses the only ones it can
 * find: every status of the shop unpublished and holding neither singleton role, in the same copies or run.
 *
 * WHO CALLS IT. A suite, once its container exists and before its first fixture, outside a transaction; one that
 * writes statuses through the status's model, and makes none here, holds them with hold():
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
 *   OwnStatuses::hold($db);     // the statuses held, none made
 *   $quiet = OwnStatuses::make($db, 'refund-block');
 *   $refunded = OwnStatuses::make($db, 'refund-block refunded', ['is_cancelled' => 1]);
 *   ...
 *   OwnStatuses::alone($db);    // first, when the code under test chooses a status itself
 *   ProcessSeam::untouched();   // [] when no shop row was changed
 *
 * Off a run, a process the suite starts sees the statuses only if it adopts the seam (ProcessSeam::adopt()); on a run
 * it adopts the run. ours() says whether a status is one this process made.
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

final class OwnStatuses
{
    /** The status table, without the prefix. */
    private const TABLE = 'alfa_orders_statuses';

    /**
     * The tables held beside the status's name tables, without the prefix: the statuses, and the administrator
     * recipients a status's save rewrites.
     *
     * @var list<string>
     */
    public const HELD = [self::TABLE, 'alfa_orderstatus_recipients'];

    /**
     * A quiet status: what make() writes unless a column is asked otherwise.
     *
     * @var array<string, int|string|null>
     */
    public const QUIET = [
        'color' => '#ffffff', 'bg_color' => '#6c757d', 'stock_operation' => 0, 'is_initial' => 0, 'is_cancelled' => 0,
        'is_completed' => 0, 'is_customer_cancel' => 0, 'customer_can_cancel' => 0, 'notify_customer' => 0,
        'email_layout_customer' => 'emails.order.default', 'email_layout_admin' => 'emails.order.default',
        'issues_doc_rules' => null, 'issues_delivery_note' => 0, 'attach_document_pdf' => 0, 'requires_paid' => 0, 'allow_unpaid_exception' => 0,
        'grants_downloads' => 0, 'documents_require_paid' => 0, 'state' => 1, 'created_by' => 0, 'modified_by' => 0,
        'ordering' => 0,
    ];

    /** The texts a status keeps per language beside its names: its e-mails' parts, as their JSON. */
    public const TEXTS = ['email_positions_customer', 'email_positions_admin'];

    /** @var array<string, string[]>|null The per-language name tables, with their columns, once engaged. */
    private static ?array $names = null;

    /** @var array<int, true> The statuses make() wrote in this process, by id. */
    private static array $made = [];

    /**
     * An order status of the run's own, in this process's copies or the run's tables (OwnRows).
     *
     * @param DatabaseInterface        $db   The process's driver.
     * @param string                   $name Its name in every language, the run's tag in it.
     * @param array<string, int|string|null> $set Columns of QUIET asked otherwise (a role, a gate, a mail, document
     *                                             rules as their JSON).
     * @param array<string, string>          $texts Texts of TEXTS, the same in every language table that has the column
     *                                              (none by default: the status's e-mails have no parts).
     *
     * @return int Its id, of this run's range.
     *
     * @throws \InvalidArgumentException When a column asked is not one of QUIET, a text not one of TEXTS, or the name
     *                                   is empty.
     */
    public static function make(DatabaseInterface $db, string $name, array $set = [], array $texts = []): int
    {
        if (trim($name) === '') {
            throw new \InvalidArgumentException('a status of the run\'s own needs a name');
        }

        $unknown = array_diff(array_keys($set), array_keys(self::QUIET));

        if ($unknown !== []) {
            throw new \InvalidArgumentException('not a column of a status: ' . implode(', ', $unknown));
        }

        $unknownTexts = array_diff(array_keys($texts), self::TEXTS);

        if ($unknownTexts !== []) {
            throw new \InvalidArgumentException('not a text of a status: ' . implode(', ', $unknownTexts));
        }

        self::engage($db);
        $id = OwnRows::insert($db, self::TABLE, ['modified' => gmdate('Y-m-d H:i:s')] + $set + self::QUIET);
        self::$made[$id] = true;

        foreach (self::$names as $table => $columns) {
            $row = ['id_orderstatus' => $id, 'name' => $name];

            if (\in_array('name_customer', $columns, true)) {
                $row['name_customer'] = $name;
            }

            $row += array_intersect_key($texts, array_flip($columns));

            OwnRows::link($db, $table, $row);
        }

        self::forget();

        return $id;
    }

    /**
     * Whether a status is one make() wrote in this process: a status of the run's own, never one of the shop's.
     *
     * @param int $id The status's id.
     *
     * @return bool
     */
    public static function ours(int $id): bool
    {
        return isset(self::$made[$id]);
    }

    /**
     * The run's statuses alone: every status of the shop unpublished, and holding neither singleton role (the initial
     * status, the customer cancel status), in this process's copies or the run's tables. The shop's rows are never
     * written.
     *
     * @param DatabaseInterface $db The process's driver.
     *
     * @return void
     *
     * @throws \LogicException When a status of the run's own was made before: it would be unpublished with the shop's.
     */
    public static function alone(DatabaseInterface $db): void
    {
        if (self::$names !== null) {
            throw new \LogicException('OwnStatuses::alone() comes before the run\'s first status');
        }

        self::engage($db);
        OwnRows::update($db, self::TABLE, ['state' => 0, 'is_initial' => 0, 'is_customer_cancel' => 0], []);
        self::forget();
    }

    /**
     * Hold the statuses, their names and their recipients in this process's copies (on a run, nothing: OwnRows), and
     * make none: for a suite that writes statuses through the status's own model. The statuses the product read before
     * are forgotten.
     *
     * @param DatabaseInterface $db The process's driver, outside a transaction.
     *
     * @return void
     */
    public static function hold(DatabaseInterface $db): void
    {
        self::engage($db);
        self::forget();
    }

    /**
     * Forget the statuses the product read so far in this process, so its next read sees the copies as they now stand.
     *
     * @return void
     */
    private static function forget(): void
    {
        (new \ReflectionProperty(\Alfa\Component\Alfa\Administrator\Helper\AlfaHelper::class, 'orderStatusesCache'))->setValue(null, null);
        \Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper::clearCache();
    }

    /**
     * Hold the status table, its name tables and its recipients in this process's copies, once.
     *
     * @param DatabaseInterface $db The process's driver.
     *
     * @return void
     */
    private static function engage(DatabaseInterface $db): void
    {
        if (self::$names !== null) {
            return;
        }

        // The name tables are listed before any copy exists: a listing never shows a copy.
        $names = ProcessSeam::languageTables($db, self::TABLE);
        OwnRows::hold($db, ...self::HELD, ...array_keys($names));
        self::$names = $names;
    }
}
