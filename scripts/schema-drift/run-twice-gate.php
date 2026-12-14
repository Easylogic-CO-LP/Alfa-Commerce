<?php

/**
 * Run twice gate: this tree's newest update file may run again on a shop that has run it, and changes nothing there.
 *
 * Joomla runs an update file once per shop, by its name: a shop that ran it under an earlier name of the version runs
 * it again, and so does one whose record of the schema is lost. Each statement of the file is therefore written to do
 * nothing the second time: a table is made where it is not there, an added or a dropped column or key carries Joomla's
 * CAN FAIL marker, a MODIFY writes the definition the install SQL has, and a statement over rows takes only the rows
 * the first run left to it. This gate runs the file the way Joomla runs it, on the database server it is given, and
 * compares the shop before and after: the definition of every table (SHOW CREATE TABLE: its columns, their order and
 * comments, its keys) and the rows of every table (their number and CHECKSUM TABLE).
 *
 *   RT0  the judge itself: an unmarked ADD COLUMN, an UPDATE with no condition, an INSERT with no guard and a marked
 *        statement the database refuses for another reason than its column or key being there are each found
 *   RT1  a shop of each release an update may start from (UPDATE_FLOOR of script.php and later), with rows for every
 *        statement that reads rows: the file runs with no error and does what it says
 *   RT2  the same shop, the file again: no error, every table's definition and rows as they were
 *   RT3  a marked statement was refused, on either run, only because its column or key was there already, or already
 *        gone
 *   RT4  the shop works on (staff lower the amount of a dispute's record the update made, a plugin declares work of the
 *        name the core's old job had, a product is saved), then the file again: no error, nothing changed
 *   RT5  a shop installed new by this tree, working on in the same way, and the file run on it: no error, nothing
 *        changed, so each MODIFY writes the install SQL's definition, its comment among it
 *
 * Every shop is a database of its own (alfa_run_twice_<random>), made by this gate and dropped at its end, whatever
 * happens: no other database is read or written. The server is a disposable one (CI: a container of each database
 * Alfa supports); its user may make databases, which a site's own user may not. The releases are read from git, as
 * the schema drift gate reads them.
 *
 *   git fetch --no-tags --depth=1 origin $(php scripts/schema-drift/schema-drift-gate.php --commits)
 *   php scripts/schema-drift/run-twice-gate.php host=127.0.0.1 port=3306 [user=root]
 *
 * The password, when the user has one, is read from the environment: RUN_TWICE_DB_PASSWORD.
 *
 * Exit code 0 when every arm passes, 2 when the server or a release commit cannot be read.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

require_once __DIR__ . '/releases.php';

/** Joomla's SQL modes on a MySQL or MariaDB connection (MysqliDriver). */
const SQL_MODES = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

/** What a marked statement may be refused for: its column (1060) or key (1061) is there, or already gone (1091). */
const ALREADY = [1060, 1061, 1091];

/** The table prefix of the shops. */
const PREFIX = 'shop_';

$root = dirname(__DIR__, 2);
$options = [];

foreach (array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[$name] = $value;
}

if (($options['host'] ?? '') === '') {
    fwrite(STDERR, "Name the disposable database server: php scripts/schema-drift/run-twice-gate.php host=127.0.0.1 port=3306 [user=root]\n");
    exit(2);
}

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $options['host'], (int) ($options['port'] ?? 3306)),
        $options['user'] ?? 'root',
        (string) getenv('RUN_TWICE_DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
} catch (PDOException $e) {
    fwrite(STDERR, "The database server does not answer (error {$e->getCode()}).\n");
    exit(2);
}

/** The databases this run made, each dropped at its end. */
$made = new ArrayObject();
register_shutdown_function(static function () use ($pdo, $made): void {
    foreach ($made as $database) {
        $pdo->exec("DROP DATABASE IF EXISTS `{$database}`");
    }
});

/** A statement as the shop runs it: its table prefix in place. */
function prefixed(string $sql): string
{
    return str_replace('#__', PREFIX, $sql);
}

/**
 * An SQL file run on the shop as Joomla runs it: one statement after another, past a marked one the database refuses,
 * stopped at any other.
 *
 * @return array{error: string|null, refused: list<string>} The error it stopped at, and each marked statement refused
 *                                                          for another reason than ALREADY.
 */
function runFile(PDO $pdo, string $sql): array
{
    $refused = [];

    foreach (markedStatements($sql) as $statement) {
        try {
            $pdo->exec(prefixed($statement['sql']));
        } catch (PDOException $e) {
            $code = (int) ($e->errorInfo[1] ?? 0);
            $said = $code . ': ' . mb_substr((string) preg_replace('/\s+/', ' ', $statement['sql']), 0, 110);

            if (!$statement['canFail']) {
                return ['error' => $said, 'refused' => $refused];
            }

            if (!in_array($code, ALREADY, true)) {
                $refused[] = $said;
            }
        }
    }

    return ['error' => null, 'refused' => $refused];
}

/**
 * The shop as it is: each table's definition, and the number and the checksum of its rows.
 *
 * @return array<string, array{definition: string, rows: string}>
 */
function shop(PDO $pdo): array
{
    $tables = [];

    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $definition = (string) $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1];
        $tables[(string) $table] = [
            'definition' => (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', $definition),
            'rows' => $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn() . ' rows, checksum '
                . $pdo->query("CHECKSUM TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1],
        ];
    }

    ksort($tables);

    return $tables;
}

/** What differs between two states of a shop, each a line: a table made or gone, a line of a definition, the rows. */
function changes(array $before, array $after): array
{
    $lines = [];

    foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $table) {
        if (!isset($before[$table], $after[$table])) {
            $lines[] = $table . (isset($after[$table]) ? ': made' : ': gone');

            continue;
        }

        $was = explode("\n", $before[$table]['definition']);
        $is = explode("\n", $after[$table]['definition']);

        foreach (array_diff($is, $was) as $line) {
            $lines[] = $table . ' is now ' . mb_substr(trim($line), 0, 160);
        }

        if ($was !== $is && array_diff($is, $was) === []) {
            $lines[] = $table . ': a column or key is gone or moved';
        }

        if ($before[$table]['rows'] !== $after[$table]['rows']) {
            $lines[] = "{$table}: {$before[$table]['rows']}, then {$after[$table]['rows']}";
        }
    }

    return $lines;
}

/** A shop of its own, with the rows its install SQL writes. */
$install = static function (string $sql) use ($pdo, $made): void {
    $database = 'alfa_run_twice_' . bin2hex(random_bytes(6));
    $made->append($database);
    $pdo->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$database}`");
    $pdo->exec("SET SESSION sql_mode = '" . SQL_MODES . "'");
    $ran = runFile($pdo, $sql);

    if ($ran['error'] !== null) {
        throw new RuntimeException('an install SQL stopped at ' . $ran['error']);
    }
};

/** Rows written as a test writes them: the columns a statement does not name take their type's empty value. */
$write = static function (string ...$statements) use ($pdo): void {
    $pdo->exec("SET SESSION sql_mode = ''");

    foreach ($statements as $statement) {
        $pdo->exec(prefixed($statement));
    }

    $pdo->exec("SET SESSION sql_mode = '" . SQL_MODES . "'");
};

/** A shop's rows before the update: what each statement of the file that reads rows is for. */
$worked = static function () use ($write, $pdo): void {
    $currency = (int) $pdo->query(prefixed('SELECT MIN(`id`) FROM `#__alfa_currencies`'))->fetchColumn();
    $payment = static fn (int $id, string $type, string $amount, string $links, ?string $reference): string => "INSERT INTO `#__alfa_order_payments`"
        . ' (`id`, `id_order`, `id_currency`, `payment_type`, `transaction_status`, `amount`, `payment_method_type`, `transaction_id`, `added`, `processed_at`'
        . ($links === '' ? '' : ', `' . explode('=', $links)[0] . '`') . ") VALUES ({$id}, 901, {$currency}, '{$type}', 'completed', {$amount}, 'standard', "
        . ($reference === null ? 'NULL' : "'{$reference}'") . ", '2026-03-01 10:00:00', '2026-03-02 10:00:00'" . ($links === '' ? '' : ', ' . explode('=', $links)[1]) . ')';

    $write(
        "INSERT INTO `#__alfa_orders` (`id`, `id_currency`, `currency_scale`, `customer_name`, `created`, `modified`) VALUES (901, {$currency}, 2, 'Anna Maria Buyer', '2026-03-01 10:00:00', '2026-03-01 10:00:00')",
        "INSERT INTO `#__alfa_order_items` (`id`, `id_order`, `id_item`, `name`) VALUES (901, 901, 901, 'A product')",
        // A chargeback partly reversed, one reversed in full, one that stands, and a row written past the ledger, which
        // refuses a chargeback with no reference in every release.
        $payment(901, 'payment', '100', '', 'PAID-1'),
        $payment(902, 'chargeback', '100', 'id_refunded_payment=901', 'BACK-1'),
        $payment(903, 'reversal', '40', 'id_reversed_payment=902', 'UNDO-1'),
        $payment(904, 'payment', '50', '', 'PAID-2'),
        $payment(905, 'chargeback', '50', 'id_refunded_payment=904', 'BACK-2'),
        $payment(906, 'reversal', '50', 'id_reversed_payment=905', 'UNDO-2'),
        $payment(907, 'payment', '30', '', 'PAID-3'),
        $payment(908, 'chargeback', '30', 'id_refunded_payment=907', 'BACK-3'),
        $payment(909, 'payment', '20', '', 'PAID-4'),
        $payment(910, 'chargeback', '20', 'id_refunded_payment=909', null),
        "INSERT INTO `#__alfa_items` (`id`, `id_category_default`, `modified`) VALUES (901, 1, '2026-03-01 10:00:00'), (902, 1, '2026-03-01 10:00:00')",
        "INSERT INTO `#__alfa_tasks` (`type`, `handler`, `payload`, `run_after`, `created_at`, `updated_at`) VALUES ('single', 'order.mail', '{}', NOW(), NOW(), NOW()), ('job', 'extension.job', '{}', NOW(), NOW(), NOW())",
    );
};

/** What a shop writes after the update, over what the file wrote. */
$worksOn = static function () use ($write): void {
    $write(
        "UPDATE `#__alfa_order_disputes` SET `amount` = 10, `stated_amount` = 10, `modified` = '2026-12-01 10:00:00', `modified_by` = 42 WHERE `id_payment` = 907",
        "INSERT INTO `#__alfa_tasks` (`owner`, `type`, `handler`, `payload`, `run_after`, `created_at`, `updated_at`) VALUES ('alfa-sync.example', 'job', 'extension.job', '{}', NOW(), NOW(), NOW())",
        "INSERT INTO `#__alfa_items` (`id`, `id_category_default`, `modified`, `commerce_changed_at`, `featured`) VALUES (903, 1, '2026-12-01 10:00:00', '2026-12-01 10:00:00.000001', 1)",
    );
};

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n";

    foreach ((array) $got as $line) {
        echo '       ' . (is_string($line) ? $line : json_encode($line)) . "\n";
    }
};

$updates = updatesAt($root, null);
$version = (string) array_key_last($updates);
$file = (string) end($updates);
$new = (string) readAt($root, null, INSTALL_SQL);
$floor = preg_match("/public const UPDATE_FLOOR = '([0-9.]+)';/", (string) readAt($root, null, 'script.php'), $m) === 1 ? $m[1] : '';
$releases = array_filter(RELEASES, static fn (string $release): bool => $floor !== '' && version_compare($release, $floor, '>='), ARRAY_FILTER_USE_KEY);

foreach ($releases as $release => $commit) {
    if (readAt($root, $commit, INSTALL_SQL) === null) {
        fwrite(STDERR, "The commit of {$release} is not readable: fetch the release commits first (schema-drift-gate.php --commits).\n");
        exit(2);
    }
}

echo "Run twice: {$version}.sql on a shop that has run it, on " . $pdo->query('SELECT VERSION()')->fetchColumn() . "\n" . str_repeat('=', 70) . "\n";

// RT0: each kind of statement that is not safe to run again, planted after the file and run twice.
$planted = [
    'an unmarked ADD COLUMN stops the second run' => [
        'ALTER TABLE `#__alfa_meta` ADD COLUMN `planted` int(11) DEFAULT NULL;',
        ['1060: ALTER TABLE `#__alfa_meta` ADD COLUMN `planted` int(11) DEFAULT NULL'],
    ],
    'an UPDATE with no condition changes rows again' => ["UPDATE `#__alfa_meta` SET `value` = CONCAT(`value`, '+');", ['shop_alfa_meta']],
    'an INSERT with no guard writes a row again' => ["INSERT INTO `#__alfa_items_links` (`item_id`, `linked_item_id`) SELECT 1, COUNT(*) + 1 FROM `#__alfa_items_links`;", ['shop_alfa_items_links']],
    'a marked statement refused for another reason is named' => [
        'ALTER TABLE `#__alfa_meta` ADD KEY `idx_planted` (`no_such_column`) /** CAN FAIL **/;',
        ['1072: ALTER TABLE `#__alfa_meta` ADD KEY `idx_planted` (`no_such_column`)'],
    ],
];
echo "RT0 the judge\n";

foreach ($planted as $label => [$statement, $want]) {
    $install($new);
    runFile($pdo, $statement);
    $before = shop($pdo);
    $ran = runFile($pdo, $statement);
    $found = array_map(static fn (string $line): string => explode(':', $line, 2)[0], changes($before, shop($pdo)));
    $check("[RT0] {$label}", [...array_filter([$ran['error']]), ...$ran['refused'], ...$found], $want);
}

foreach ($releases as $release => $commit) {
    echo "\nA shop of {$release}\n";
    $install((string) readAt($root, $commit, INSTALL_SQL));
    $worked();
    $schema = (string) array_key_last(updatesAt($root, $commit));

    // Joomla runs every update file above the shop's schema version; the newest is the one that runs twice.
    foreach (array_slice($updates, 0, -1, true) as $between => $sql) {
        version_compare((string) $between, $schema, '>') && runFile($pdo, $sql);
    }

    $first = runFile($pdo, $file);
    $check("[RT1] {$release}: {$version}.sql runs with no error", $first['error'], null);
    $check("[RT1] {$release}: a record for each chargeback with a reference, the partly reversed one at what stands and said once on the order, the rows naming their records, the core's tasks owned, its old job gone, the products marked changed", [
        $pdo->query(prefixed('SELECT CONCAT_WS(\' \', `id_payment`, `outcome`, ROUND(`amount`, 2), `bookings`) FROM `#__alfa_order_disputes` ORDER BY `id_payment`'))->fetchAll(PDO::FETCH_COLUMN),
        $pdo->query(prefixed('SELECT GROUP_CONCAT(p.`id` ORDER BY p.`id`) FROM `#__alfa_order_payments` p JOIN `#__alfa_order_disputes` d ON d.`id` = p.`id_dispute`'))->fetchColumn(),
        (int) $pdo->query(prefixed("SELECT COUNT(*) FROM `#__alfa_order_activity_log` WHERE `event` = 'dispute.migrated'"))->fetchColumn(),
        $pdo->query(prefixed('SELECT CONCAT_WS(\' \', `owner`, `handler`) FROM `#__alfa_tasks`'))->fetchAll(PDO::FETCH_COLUMN),
        (int) $pdo->query(prefixed('SELECT COUNT(*) FROM `#__alfa_items` WHERE `commerce_changed_at` IS NULL'))->fetchColumn(),
    ], [['901 lost 60.00 2', '904 won 50.00 2', '907 lost 30.00 1'], '902,903,905,906,908', 1, ['com_alfa order.mail'], 0]);

    $before = shop($pdo);
    $second = runFile($pdo, $file);
    $check("[RT2] {$release}: the file again: no error", $second['error'], null);
    $check("[RT2] {$release}: the file again: every table's columns, keys and rows as they were (" . count($before) . ' tables)', changes($before, shop($pdo)), []);
    $check("[RT3] {$release}: a marked statement was refused only for a column or a key there already, or already gone", [...$first['refused'], ...$second['refused']], []);

    $worksOn();
    $before = shop($pdo);
    $check("[RT4] {$release}: the shop works on, and the file again: no error", runFile($pdo, $file)['error'], null);
    $check("[RT4] {$release}: the shop works on, and the file again: nothing changed", changes($before, shop($pdo)), []);
}

echo "\nA shop installed new by this tree\n";
$install($new);
$worksOn();
$before = shop($pdo);
$ran = runFile($pdo, $file);
$check('[RT5] the file runs with no error', $ran['error'], null);
$check('[RT5] a marked statement was refused only for a column or a key there already, or already gone', $ran['refused'], []);
$check("[RT5] nothing changed: each definition the file writes is the install SQL's", changes($before, shop($pdo)), []);

echo "\nrun twice: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
