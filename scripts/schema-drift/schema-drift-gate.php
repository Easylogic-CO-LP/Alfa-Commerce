<?php

/**
 * Schema drift gate: a shop installed from any release and updated to this tree has the tables a fresh install of this
 * tree makes.
 *
 * A column the install SQL changed without an update stayed as it was on every shop installed before: the variants'
 * weight, width, height and depth kept a default of 0 on shops installed before 2.0.0, where the install SQL says NULL
 * (inherit the product). This gate rebuilds, from git, the tables of a shop installed from each release and updated
 * release by release the way Joomla updates it, then compares them with the tables this tree's install SQL makes.
 *
 * The path of a shop installed from release R:
 *   - R's install SQL makes its tables; its schema version is the highest update file R's package holds;
 *   - each later release's package, in order, then this tree: Joomla runs the package's update files whose version is
 *     above the shop's schema version, in version order, and the schema version becomes the package's highest;
 *   - this tree's script.php then makes its schema steps: the tables of NEW_TABLES, the columns of NEW_COLUMNS, the
 *     keys of NEW_KEYS, the widths of WIDER_COLUMNS, the defaults of DEFAULTED_COLUMNS where a column holds none, the
 *     variants' sizes of VARIANT_SIZES where they hold a default of 0,
 *     the discount badge places of DISCOUNT_TAG_SLOTS, the columns of
 *     LEFTOVER_COLUMNS and LEFTOVER_STATUS_TEXT_COLUMNS dropped, all read from script.php as it is; and the steps of
 *     its own code, each named in scriptSteps() below: a step added to script.php is named there too, or the gate
 *     reports its tables as a drift.
 *   - the language sync of the update (languageSteps() below): every column of a language table that its base's forms
 *     do not translate dropped, and each other column of it given the definition the language tables are made with.
 *
 *   SD0  the judge itself: a column the install SQL adds and no update does, a default the install SQL changes, a key
 *        it drops, and a language column it writes otherwise than the language sync are each found, and a language
 *        column an earlier release made that no form translates is dropped; the tree as it is is not judged by them
 *   SD1  every table the install SQL makes is on the updated shop, and no other Alfa table
 *   SD2  every column has the install SQL's type, nullability, default, auto increment and on update
 *   SD3  every key has the install SQL's columns, order, uniqueness and prefix lengths
 *   SD4  a shop already at this tree's schema version, made by a build of it before this tree (FIRST_BUILD, and each
 *        build of SHOP_BUILDS a shop is known to be made from: its update file of that version as that build had it,
 *        which Joomla never runs again), from each release and from a shop made before 2.0.0, has the tables of a
 *        fresh install: what a version's update file changed after a build is made by script.php too. A shop made
 *        before 2.0.0 is 2.0.0's tables with the one difference of such shops that changes what a shop does, the
 *        variants' weight, width, height and depth at a default of 0 (the demo, 4 Dec): the 2.3.0 file alone gave them
 *        the install SQL's NULL, and a shop at 2.3.0 kept the 0. Its other differences (the demo, build 57: key names of
 *        before 2.0.0 over the same columns, a default of 0 on decimal columns every writer sets, the coupons tables of
 *        2024 that nothing reads) change nothing it does, and are cleaned on that shop by hand.
 *        A step script.php makes once, on the update from below a version (addAddressFields(), from below 2.3.0), is
 *        made on such a shop only by the build's own script.php, on its update from a release: this tree's runs it
 *        from the version the shop holds, which is not below. A shop made by a build before the step (FIRST_BUILD,
 *        the demo) lacks the address, city and postcode columns of the addresses, and SD4 names exactly them for it:
 *        they are added on that shop by hand, by AddressFieldsUpdate run there, as an update from below 2.3.0 does.
 *
 * Not compared: comments, character sets, collations and the order of the columns. A shop installed from a
 * development build before 2.0.0 is not a release and is not rebuilt here: tests/setup/schema-parity-suite.php
 * compares such a shop's own database with a fresh install, run on it.
 *
 * Reads files and git only: no Joomla, no database, no write. Needs the release commits (RELEASES); a shallow clone
 * fetches them first:
 *
 *   git fetch --no-tags --depth=1 origin $(php scripts/schema-drift/schema-drift-gate.php --commits)
 *   php scripts/schema-drift/schema-drift-gate.php
 *
 * Exit code 0 when every arm passes.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

/** The releases a shop may be installed from, each with the commit it was made from, oldest first. */
const RELEASES = [
    '2.0.0' => 'be2a7d76cb02ed175a8178ec5721521ff90d6660',
    '2.0.1' => '03f5c01fb868c07d63d544e5e3fc9ccdcfc793d2',
    '2.1.0' => '8e34b002b39cb8a2990608b272540343f226e580',
    '2.1.1' => '6ee3d24086c83056e19d9d7021e561578a64a662',
    '2.1.4' => '991e6941dc1782b5fc5ab17cab0973e7627c77f5',
    '2.2.0' => 'e2b67e343eb03f30f0ea3ba658f82f0ef28ad434',
    '2.2.1' => '5f03dca9b650b3fdbd7d67765c68fcdbe5e8bf83',
];

/**
 * The first build of the version this tree makes, by its schema version: the commit that made its update file. A shop
 * that installed a build of it holds that version in #__schemas, and Joomla runs only the update files above it, so
 * whatever the file gained after that build reaches such a shop only through script.php (SD4). A new version names its
 * first build here.
 */
const FIRST_BUILD = [
    '2.3.0' => '6ac595f518b24ed3a20ddd93b2a0c89a9541de3a',
];

/**
 * Later builds of the version this tree makes that a shop is known to be made from, by its schema version: commit =>
 * which. Such a shop holds the update file as that build had it: a table that build's file made and a later one gave
 * a column (the product's own sections' placement, after build 56) reaches it only through script.php's NEW_COLUMNS,
 * which the first build's shop cannot show, as script.php makes that table whole there. A build installed on a shop
 * is named here.
 */
const SHOP_BUILDS = [
    '2.3.0' => [
        // After the address step: a shop this build made has the address columns. The demo is not such a shop (FIRST_BUILD).
        'b1e539482785f74e22f8b49a4896fd6937efa83d' => 'build 56 (4 Dec)',
    ],
];

/**
 * The commit that brought script.php's address step (addAddressFields(), run once on the update from below 2.3.0). A
 * shop made by a build before it lacks the address, city and postcode columns until they are added there by hand; the
 * demo is such a shop. A build after it makes them, so an arm of such a build never names the demo (SD4).
 */
const ADDRESS_STEP = '870f70d1aa4ba16d39dbee7ed6b2952bee6f3d7c';

const INSTALL_SQL = 'administrator/sql/install.mysql.utf8.sql';
const UPDATES = 'administrator/sql/updates/mysql';

if (in_array('--commits', $argv, true)) {
    echo implode(' ', [...array_values(RELEASES), ...array_values(FIRST_BUILD), ...array_merge([], ...array_map('array_keys', array_values(SHOP_BUILDS))), ADDRESS_STEP]), "\n";
    exit(0);
}

$root = dirname(__DIR__, 2);

/** A file of a commit, or of this tree when $commit is null; null when it is not there. */
function readAt(string $root, ?string $commit, string $path): ?string
{
    if ($commit === null) {
        return is_file($root . '/' . $path) ? (string) file_get_contents($root . '/' . $path) : null;
    }

    exec('git -C ' . escapeshellarg($root) . ' show ' . escapeshellarg($commit . ':' . $path) . ' 2>/dev/null', $lines, $code);

    return $code === 0 ? implode("\n", $lines) . "\n" : null;
}

/** The update files of a commit, or of this tree: version => SQL, in version order. */
function updatesAt(string $root, ?string $commit): array
{
    $names = [];

    if ($commit === null) {
        $names = array_map('basename', glob($root . '/' . UPDATES . '/*.sql') ?: []);
    } else {
        exec('git -C ' . escapeshellarg($root) . ' ls-tree --name-only ' . escapeshellarg($commit) . ' ' . escapeshellarg(UPDATES . '/') . ' 2>/dev/null', $lines);
        $names = array_map('basename', array_filter($lines, static fn (string $line): bool => str_ends_with($line, '.sql')));
    }

    $files = [];

    foreach ($names as $name) {
        $files[basename($name, '.sql')] = (string) readAt($root, $commit, UPDATES . '/' . $name);
    }

    uksort($files, 'version_compare');

    return $files;
}

/** The statements of an SQL file, its comments left out (a CAN FAIL marker is a comment). */
function statements(string $sql): array
{
    $out = [];
    $current = '';
    $quote = null;
    $length = strlen($sql);

    for ($i = 0; $i < $length; $i++) {
        $char = $sql[$i];

        if ($quote !== null) {
            $current .= $char;

            if ($char === '\\' && $quote !== '`') {
                $current .= $sql[++$i] ?? '';
            } elseif ($char === $quote) {
                if (($sql[$i + 1] ?? '') === $quote) {
                    $current .= $sql[++$i];
                } else {
                    $quote = null;
                }
            }

            continue;
        }

        if ($char === '-' && preg_match('/\G--(\s|$)/', $sql, $m, 0, $i) === 1 || $char === '#') {
            $end = strpos($sql, "\n", $i);
            $i = $end === false ? $length : $end;
            $current .= "\n";
        } elseif ($char === '/' && ($sql[$i + 1] ?? '') === '*') {
            $end = strpos($sql, '*/', $i + 2);
            $i = $end === false ? $length : $end + 1;
            $current .= ' ';
        } elseif ($char === "'" || $char === '"' || $char === '`') {
            $quote = $char;
            $current .= $char;
        } elseif ($char === ';') {
            trim($current) === '' || $out[] = trim($current);
            $current = '';
        } else {
            $current .= $char;
        }
    }

    trim($current) === '' || $out[] = trim($current);

    return $out;
}

/** The parts of a list split at its commas outside brackets and quotes. */
function splitTop(string $text): array
{
    $parts = [];
    $depth = 0;
    $quote = null;
    $current = '';

    for ($i = 0, $length = strlen($text); $i < $length; $i++) {
        $char = $text[$i];

        if ($quote !== null) {
            $current .= $char;

            if ($char === '\\' && $quote !== '`') {
                $current .= $text[++$i] ?? '';
            } elseif ($char === $quote) {
                if (($text[$i + 1] ?? '') === $quote) {
                    $current .= $text[++$i];
                } else {
                    $quote = null;
                }
            }

            continue;
        }

        if ($char === "'" || $char === '"' || $char === '`') {
            $quote = $char;
        } elseif ($char === '(') {
            $depth++;
        } elseif ($char === ')') {
            $depth--;
        } elseif ($char === ',' && $depth === 0) {
            $parts[] = trim($current);
            $current = '';

            continue;
        }

        $current .= $char;
    }

    trim($current) === '' || $parts[] = trim($current);

    return $parts;
}

/** A column's definition, what the gate compares of it: type, NULL, default, auto increment, on update. */
function column(string $definition): string
{
    $definition = (string) preg_replace("/\\s+COMMENT\\s+'(?:[^'\\\\]|\\\\.|'')*'/is", '', $definition);
    preg_match('/^\s*([a-z]+)\s*(\([^)]*\))?\s*(unsigned)?/i', $definition, $m);
    $base = strtolower($m[1] ?? '?');
    $arguments = str_replace([' ', '"'], ['', "'"], $m[2] ?? '');

    // An integer's display width is not kept by MySQL 8, but tinyint(1), which reads as a switch.
    if (in_array($base, ['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint'], true) && !($base === 'tinyint' && $arguments === '(1)')) {
        $arguments = '';
    }

    $base = $base === 'integer' ? 'int' : $base;
    $rest = (string) preg_replace('/CHARACTER\s+SET\s+\w+|COLLATE\s+\w+/i', '', $definition);
    $bare = (string) preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'/s", "''", $rest);
    $auto = preg_match('/\bAUTO_INCREMENT\b/i', $bare) === 1;
    $nullable = preg_match('/\bNOT\s+NULL\b/i', $bare) !== 1 && !$auto;
    $default = $nullable ? 'NULL' : '(none)';

    if (preg_match("/\\bDEFAULT\\s+('(?:[^'\\\\]|\\\\.|'')*'|[A-Za-z_0-9.+-]+(?:\\(\\))?)/i", $rest, $d) === 1) {
        $value = $d[1];

        if ($value[0] === "'") {
            $value = str_replace("''", "'", substr($value, 1, -1));
        }

        if (strtoupper($value) === 'NULL') {
            $default = 'NULL';
        } else {
            if (preg_match('/^current_timestamp(\(\))?$/i', $value) === 1) {
                $value = 'CURRENT_TIMESTAMP';
            } elseif (is_numeric($value) && preg_match('/^(decimal|float|double|tinyint|smallint|mediumint|int|bigint)/', $base) === 1) {
                $value = rtrim(rtrim(number_format((float) $value, 8, '.', ''), '0'), '.');
            }

            $default = "'" . $value . "'";
        }
    }

    return $base . $arguments . (empty($m[3]) ? '' : ' unsigned') . ($nullable ? ' NULL' : ' NOT NULL') . ' DEFAULT ' . $default
        . ($auto ? ' AUTO_INCREMENT' : '') . (preg_match('/ON\s+UPDATE\s+current_timestamp/i', $bare) === 1 ? ' ON UPDATE' : '');
}

/** A key's columns as compared: lower case, no quotes or spaces, prefix lengths kept. */
function keyColumns(string $list): string
{
    return strtolower((string) preg_replace('/[`\s]/', '', (string) preg_replace('/^\(|\)$/', '', trim($list))));
}

/** A table's name without its quotes, lower case. */
function tableName(string $name): string
{
    return strtolower(trim($name, "` \n"));
}

/** A key added to a table model: false when the table has one of that name already (an update that runs again). */
function addKey(array &$table, string $definition): bool
{
    if (preg_match('/^PRIMARY\s+KEY\s*(?:USING\s+\w+\s*)?(\(.*\))/is', $definition, $m) === 1) {
        $table['keys']['PRIMARY'] = 'UNIQUE (' . keyColumns($m[1]) . ')';

        foreach (explode(',', keyColumns($m[1])) as $name) {
            $name = (string) preg_replace('/\(\d+\)$/', '', $name);

            if (isset($table['cols'][$name])) {
                // A key's column is NOT NULL, whatever its definition said.
                $table['cols'][$name] = (string) preg_replace(['/(?<!NOT) NULL DEFAULT NULL/', '/(?<!NOT) NULL DEFAULT/'], [' NOT NULL DEFAULT (none)', ' NOT NULL DEFAULT'], $table['cols'][$name], 1);
            }
        }

        return true;
    }

    if (preg_match('/FOREIGN\s+KEY/i', $definition) === 1 || preg_match('/^(?:CONSTRAINT\s+`?\w*`?\s+)?(UNIQUE|FULLTEXT|SPATIAL)?\s*(?:KEY|INDEX)?\s*`?(\w+)?`?\s*(?:USING\s+\w+\s*)?(\(.*\))/is', $definition, $m) !== 1) {
        return false;
    }

    $name = strtolower($m[2] !== '' ? $m[2] : explode(',', keyColumns($m[3]))[0]);

    if (isset($table['keys'][$name])) {
        return false;
    }

    $table['keys'][$name] = ($m[1] !== '' ? strtoupper($m[1]) . ' ' : '') . '(' . keyColumns($m[3]) . ')';

    return true;
}

/** One statement applied to the tables: what it changes of their shape; rows and other statements change nothing. */
function apply(array &$tables, string $statement): void
{
    // The definitions end at the bracket before the table's options, whose comment may hold brackets of its own.
    if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(`?[#\w]+`?)\s*\((.*)\)\s*(?:ENGINE\b.*)?$/is', $statement, $m) === 1) {
        $name = tableName($m[1]);

        if (!str_starts_with($name, '#__alfa_') || isset($tables[$name])) {
            return;
        }

        $table = ['cols' => [], 'keys' => []];

        foreach (splitTop($m[2]) as $definition) {
            if (preg_match('/^`([^`]+)`\s+(.*)$/s', $definition, $c) === 1) {
                $table['cols'][strtolower($c[1])] = column($c[2]);

                if (preg_match('/\bPRIMARY\s+KEY\b/i', (string) preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'/s", "''", $c[2])) === 1) {
                    addKey($table, 'PRIMARY KEY (`' . $c[1] . '`)');
                }
            } else {
                addKey($table, $definition);
            }
        }

        $tables[$name] = $table;

        return;
    }

    if (preg_match('/^DROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?(.*)$/is', $statement, $m) === 1) {
        foreach (explode(',', $m[1]) as $name) {
            unset($tables[tableName($name)]);
        }

        return;
    }

    if (preg_match('/^ALTER\s+(?:IGNORE\s+)?TABLE\s+(`?[#\w]+`?)\s+(.*)$/is', $statement, $m) !== 1 || !isset($tables[tableName($m[1])])) {
        return;
    }

    $table = &$tables[tableName($m[1])];
    $position = '(\s+(?:FIRST|AFTER\s+`?\w+`?))?$';

    foreach (splitTop($m[2]) as $spec) {
        if (preg_match('/^ADD\s+(?:COLUMN\s+)?`([^`]+)`\s+(.*?)' . $position . '/is', $spec, $c) === 1) {
            $table['cols'][strtolower($c[1])] ??= column($c[2]);
        } elseif (preg_match('/^ADD\s+(.*)$/is', $spec, $c) === 1) {
            addKey($table, $c[1]);
        } elseif (preg_match('/^MODIFY\s+(?:COLUMN\s+)?`([^`]+)`\s+(.*?)' . $position . '/is', $spec, $c) === 1 && isset($table['cols'][strtolower($c[1])])) {
            $table['cols'][strtolower($c[1])] = column($c[2]);
        } elseif (preg_match('/^CHANGE\s+(?:COLUMN\s+)?`([^`]+)`\s+`([^`]+)`\s+(.*?)' . $position . '/is', $spec, $c) === 1 && isset($table['cols'][strtolower($c[1])])) {
            unset($table['cols'][strtolower($c[1])]);
            $table['cols'][strtolower($c[2])] = column($c[3]);
        } elseif (preg_match('/^DROP\s+(?:KEY|INDEX)\s+`?(\w+)`?$/is', $spec, $c) === 1) {
            unset($table['keys'][strtolower($c[1])]);
        } elseif (preg_match('/^DROP\s+PRIMARY\s+KEY$/is', $spec) === 1) {
            unset($table['keys']['PRIMARY']);
        } elseif (preg_match('/^DROP\s+(?:COLUMN\s+)?`?(\w+)`?$/is', $spec, $c) === 1) {
            // A column dropped leaves every key it was in, and a key of that column alone goes with it.
            $name = strtolower($c[1]);
            unset($table['cols'][$name]);

            foreach ($table['keys'] as $key => $definition) {
                preg_match('/^(\w+ )?\((.*)\)$/', $definition, $k);
                $left = array_values(array_filter(explode(',', $k[2] ?? ''), static fn (string $part): bool => preg_replace('/\(\d+\)$/', '', $part) !== $name));

                if ($left === []) {
                    unset($table['keys'][$key]);
                } else {
                    $table['keys'][$key] = ($k[1] ?? '') . '(' . implode(',', $left) . ')';
                }
            }
        }
    }
}

/** The tables an SQL text makes and changes, from a start. */
function run(array $tables, string $sql): array
{
    foreach (statements($sql) as $statement) {
        apply($tables, $statement);
    }

    return $tables;
}

/**
 * Whether a script.php makes addAddressFields() (AddressFieldsUpdate) on an update from $before: read from the
 * condition script.php puts on it (once, on the update from below a version), on every update when it has none, never
 * when it has no such step.
 */
function addressStepRuns(string $script, string $before): bool
{
    if (!str_contains($script, '$this->addAddressFields();')) {
        return false;
    }

    if (preg_match('/version_compare\(\$this->versionBefore, \'([0-9.]+)\', \'<\'\)\)\s*\{\s*\$this->addAddressFields\(\);/', $script, $m) !== 1) {
        return true;
    }

    return version_compare($before, $m[1], '<');
}

/** addAddressFields() (AddressFieldsUpdate): the address, city and postcode columns of the addresses, as installed. */
function addressStep(array $tables, array $fresh): array
{
    foreach (['address', 'city', 'postcode'] as $column) {
        if (isset($tables['#__alfa_user_info'], $fresh['#__alfa_user_info']['cols'][$column])) {
            $tables['#__alfa_user_info']['cols'][$column] ??= $fresh['#__alfa_user_info']['cols'][$column];
        }
    }

    return $tables;
}

/**
 * The schema steps of script.php on an update to this tree from $before (the version the shop holds), in the order
 * postflight makes them: those it reads from its constants, as script.php has them now, and those of its own code, each
 * named here with the method that makes it.
 */
function scriptSteps(array $tables, array $fresh, string $script, string $before): array
{
    $constant = static function (string $name) use ($script): array {
        if (preg_match('/private const ' . $name . ' = (\[[^\n]*\]);/', $script, $m) !== 1 && preg_match('/private const ' . $name . ' = (\[.*?\n    \]);/s', $script, $m) !== 1) {
            return [];
        }

        return eval('return ' . $m[1] . ';');
    };
    $asInstalled = static function (string $name) use (&$tables, $fresh): void {
        if (isset($fresh[$name])) {
            $tables[$name] = $fresh[$name];
        }
    };

    // discountTagPlaces(), dropLeftoverColumns().
    foreach ($constant('DISCOUNT_TAG_SLOTS') as $column => $definition) {
        apply($tables, "ALTER TABLE `#__alfa_discounts` MODIFY `{$column}` {$definition}");
    }

    foreach ($constant('LEFTOVER_COLUMNS') as $name => $columns) {
        foreach ($columns as $column) {
            apply($tables, "ALTER TABLE `{$name}` DROP COLUMN `{$column}`");
        }
    }

    foreach (array_keys($tables) as $name) {
        if (preg_match('/^#__alfa_orders_statuses_[a-z]{2,3}_[a-z]{2,4}$/', $name) === 1) {
            foreach ($constant('LEFTOVER_STATUS_TEXT_COLUMNS') as $column) {
                unset($tables[$name]['cols'][$column]);
            }
        }
    }

    // recreateItemLabels(): the product labels' table of a build before the labels became records (it has label_key)
    // is dropped, and createMissingTables() makes each table of NEW_TABLES a shop lacks, from the install SQL.
    if (isset($tables['#__alfa_item_labels']['cols']['label_key'])) {
        unset($tables['#__alfa_item_labels']);
    }

    foreach ($constant('NEW_TABLES') as $name) {
        isset($tables[$name]) || $asInstalled($name);
    }

    // addMissingColumns(), widenColumns(), keyDiscountUnits(), addMissingKeys().
    foreach ($constant('NEW_COLUMNS') as $name => $columns) {
        foreach ($columns as $column => $definition) {
            apply($tables, "ALTER TABLE `{$name}` ADD COLUMN `{$column}` {$definition[0]}");
        }
    }

    foreach ($constant('WIDER_COLUMNS') as $name => $columns) {
        foreach ($columns as $column => $definition) {
            apply($tables, "ALTER TABLE `{$name}` MODIFY `{$column}` {$definition}");
        }
    }

    // giveColumnDefaults(): a column of DEFAULTED_COLUMNS a shop holds NOT NULL with no default takes the install SQL's.
    foreach ($constant('DEFAULTED_COLUMNS') as $name => $columns) {
        foreach ($columns as $column => $definition) {
            if (str_ends_with($tables[$name]['cols'][$column] ?? '', ' NOT NULL DEFAULT (none)')) {
                apply($tables, "ALTER TABLE `{$name}` MODIFY `{$column}` {$definition}");
            }
        }
    }

    // inheritVariantSizes(): the variants' weight and sizes that hold a default of 0 take the install SQL's definition.
    foreach ($constant('VARIANT_SIZES') as $column => $definition) {
        if (preg_match("/ DEFAULT '0'$/", $tables['#__alfa_item_combinations']['cols'][$column] ?? '') === 1) {
            apply($tables, "ALTER TABLE `#__alfa_item_combinations` MODIFY `{$column}` {$definition}");
        }
    }

    foreach (['#__alfa_discount_items', '#__alfa_discount_excluded_items'] as $name) {
        if (isset($tables[$name]) && !isset($tables[$name]['cols']['id'])) {
            apply($tables, "ALTER TABLE `{$name}` DROP PRIMARY KEY, ADD COLUMN `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT FIRST, ADD PRIMARY KEY (`id`)");
        }
    }

    foreach ($constant('NEW_KEYS') as $name => $keys) {
        foreach ($keys as $definition) {
            apply($tables, "ALTER TABLE `{$name}` ADD {$definition}");
        }
    }

    // keyPlaceColumns() (AddressPlaces::ensureKeys()): a key of each place column of the addresses.
    foreach ($fresh['#__alfa_user_info']['keys'] ?? [] as $key => $definition) {
        if (isset($tables['#__alfa_user_info']) && str_starts_with($key, 'idx_')) {
            $tables['#__alfa_user_info']['keys'][$key] ??= $definition;
        }
    }

    // exactPriceValues(), wideMetaValues().
    if (!str_starts_with($tables['#__alfa_items_prices']['cols']['value'] ?? 'decimal', 'decimal')) {
        apply($tables, 'ALTER TABLE `#__alfa_items_prices` MODIFY `value` decimal(24,8) DEFAULT 0.00000000, MODIFY `override_value` decimal(24,8) DEFAULT NULL');
    }

    apply($tables, 'ALTER TABLE `#__alfa_meta` MODIFY `value` mediumtext NOT NULL');

    // migratePriceIndex(): the price contexts and the price index made again from the install SQL, and the sets of
    // pricing groups without prepared_at.
    foreach (['#__alfa_price_contexts', '#__alfa_items_price_index', '#__alfa_items_price_index_discounts'] as $name) {
        $asInstalled($name);
    }

    unset($tables['#__alfa_price_group_sets']['cols']['prepared_at']);

    // addAddressFields() (AddressFieldsUpdate), only where script.php makes it: once, on the update from below 2.3.0.
    if (addressStepRuns($script, $before)) {
        $tables = addressStep($tables, $fresh);
    }

    // importPlaces() (PlaceImport): the places' parent key goes where the parent and state key is there, a place's name
    // moves to the language tables, and the column goes.
    if (isset($tables['#__alfa_places']['keys']['idx_parent_id'], $tables['#__alfa_places']['keys']['idx_parent_state'])) {
        unset($tables['#__alfa_places']['keys']['idx_parent_id']);
    }

    unset($tables['#__alfa_places']['cols']['name']);

    return $tables;
}

/**
 * The columns the language sync makes for each base the forms translate (SyncHelper::getMultilingualSchema()): its
 * language tables' key and every field of a form of the tree that names the base in multilingual_table. Read from the
 * forms as they are; a base translated outside any form is not named.
 *
 * @return array<string, list<string>> Base table => its language tables' columns, the key first.
 */
function languageColumns(string $root): array
{
    $columns = [];

    foreach ([...(glob($root . '/administrator/forms/*.xml') ?: []), ...(glob($root . '/site/forms/*.xml') ?: [])] as $file) {
        $xml = @simplexml_load_file($file);

        foreach ($xml === false ? [] : ($xml->xpath('//field[@multilingual_table]') ?: []) as $field) {
            $base = (string) $field['multilingual_table'];
            $key = (string) $field['multilingual_pk'];
            $name = (string) $field['name'];

            if ($base !== '' && $key !== '' && $name !== '') {
                $columns[$base] ??= [$key];
                \in_array($name, $columns[$base], true) || $columns[$base][] = $name;
            }
        }
    }

    return $columns;
}

/**
 * The language sync on an update (SyncHelper::syncLanguageSchema(), MultilingualHelper::alignLangSchema()): a language
 * table of a base the forms translate loses every column they do not make (a shop replayed from SQL holds no value in
 * one, so the sync drops each), and every other column but its key takes the definition
 * MultilingualHelper::columnTypeForField() gives it (LONGTEXT NULL for a name holding one of LONGTEXT_HINTS, else
 * VARCHAR(VARCHAR_LENGTH) NOT NULL DEFAULT ''). Each read from the tree as it is. The fresh install is compared as its
 * install SQL makes it, so a language column the install SQL writes otherwise than the sync, or one no form translates,
 * is a drift.
 *
 * @param array<string, list<string>> $made The columns the sync makes per base ({@see languageColumns()}).
 */
function languageSteps(array $tables, array $made, string $helper): array
{
    preg_match('/const LONGTEXT_HINTS = \[(.*?)\];/s', $helper, $h);
    preg_match_all("/'([^']+)'/", $h[1] ?? '', $hints);
    $length = preg_match('/const VARCHAR_LENGTH = (\d+);/', $helper, $v) === 1 ? $v[1] : '?';

    foreach (array_keys($tables) as $name) {
        if (preg_match('/^(#__alfa_\w+)_[a-z]{2,3}_[a-z]{2,4}$/', $name, $base) !== 1 || !isset($tables[$base[1]])) {
            continue;
        }

        foreach (isset($made[$base[1]]) ? array_diff(array_keys($tables[$name]['cols']), $made[$base[1]]) : [] as $column) {
            apply($tables, "ALTER TABLE `{$name}` DROP COLUMN `{$column}`");
        }

        $key = trim(explode(',', trim(substr($tables[$name]['keys']['PRIMARY'] ?? 'UNIQUE ()', 7), '()'))[0]);

        foreach (array_keys($tables[$name]['cols']) as $column) {
            if ($column === $key) {
                continue;
            }

            $long = array_filter($hints[1], static fn (string $hint): bool => str_contains(strtolower($column), $hint)) !== [];
            apply($tables, "ALTER TABLE `{$name}` MODIFY `{$column}` " . ($long ? 'LONGTEXT NULL' : "VARCHAR({$length}) NOT NULL DEFAULT ''"));
        }
    }

    return $tables;
}

/** What differs between the tables a fresh install makes and an updated shop's, each a line. */
function drift(array $fresh, array $shop): array
{
    $lines = [];

    foreach (array_diff(array_keys($fresh), array_keys($shop)) as $name) {
        $lines[] = "{$name}: missing on the updated shop";
    }

    foreach (array_diff(array_keys($shop), array_keys($fresh)) as $name) {
        $lines[] = "{$name}: on the updated shop only";
    }

    foreach (array_intersect(array_keys($fresh), array_keys($shop)) as $name) {
        foreach (['cols' => '', 'keys' => ' key'] as $part => $word) {
            foreach (array_unique(array_merge(array_keys($fresh[$name][$part]), array_keys($shop[$name][$part]))) as $what) {
                $want = $fresh[$name][$part][$what] ?? '(none)';
                $got = $shop[$name][$part][$what] ?? '(none)';

                if ($want !== $got) {
                    $lines[] = "{$name}{$word} {$what}: fresh {$want}, updated {$got}";
                }
            }
        }
    }

    return $lines;
}

/**
 * A shop installed from a release and updated release by release to this tree, as tables. $tree stands for this tree's
 * update files, $from for the release's install SQL (a shop made before it). $built is the commit of the build of this
 * tree's version the shop was updated to from its last release (SD4): its script.php made its steps then, those of
 * them that run once from below a version among them, and this tree's script.php updates it from that version.
 */
function updatedShop(string $root, string $release, ?string $install = null, ?array $tree = null, ?string $from = null, ?string $built = null): ?array
{
    $sql = $from ?? readAt($root, RELEASES[$release], INSTALL_SQL);

    if ($sql === null) {
        return null;
    }

    $tables = run([], $sql);
    $files = updatesAt($root, RELEASES[$release]);
    $schema = $files === [] ? '0' : (string) array_key_last($files);
    $later = array_slice(array_keys(RELEASES), array_search($release, array_keys(RELEASES), true) + 1);

    foreach ([...array_map(static fn (string $next): string => RELEASES[$next], $later), null] as $commit) {
        $package = $commit === null ? ($tree ?? updatesAt($root, null)) : updatesAt($root, $commit);

        foreach ($package as $version => $update) {
            if (version_compare((string) $version, $schema, '>')) {
                $tables = run($tables, $update);
            }
        }

        if ($package !== [] && version_compare((string) array_key_last($package), $schema, '>')) {
            $schema = (string) array_key_last($package);
        }
    }

    $fresh = run([], $install ?? (string) readAt($root, null, INSTALL_SQL));
    $lastRelease = (string) array_key_last(RELEASES);

    if ($built !== null && addressStepRuns((string) readAt($root, $built, 'script.php'), $lastRelease)) {
        $tables = addressStep($tables, $fresh);
    }

    return languageSteps(
        scriptSteps($tables, $fresh, (string) readAt($root, null, 'script.php'), $built === null ? $lastRelease : $schema),
        languageColumns($root),
        (string) readAt($root, null, 'administrator/src/Helper/MultilingualHelper.php'),
    );
}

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

echo "Schema drift: a shop installed from any release and updated has the tables of a fresh install\n" . str_repeat('=', 70) . "\n";

$install = readAt($root, null, INSTALL_SQL);

if ($install === null || readAt($root, RELEASES['2.2.1'], INSTALL_SQL) === null) {
    fwrite(STDERR, "The install SQL or a release commit is not readable: run from a checkout with the release commits (--commits).\n");
    exit(2);
}

$fresh = run([], $install);
$last = array_key_last(RELEASES);

echo "SD0 the judge\n";
$planted = (string) preg_replace('/(CREATE TABLE IF NOT EXISTS `#__alfa_item_combinations` \()/', "$1\n  `planted_column` int(11) NOT NULL DEFAULT 0,", $install, 1);
$check('[SD0] a column the install SQL adds and no update does is found', drift(run([], $planted), updatedShop($root, $last, $planted) ?? []), ['#__alfa_item_combinations planted_column: fresh int NOT NULL DEFAULT \'0\', updated (none)']);
$planted = (string) preg_replace('/(`#__alfa_item_combinations` \(.*?`depth` decimal\(24,8\)) DEFAULT NULL/s', '$1 DEFAULT 0.00000000', $install, 1);
$check('[SD0] a default the install SQL changes and no update does is found', drift(run([], $planted), updatedShop($root, $last, $planted) ?? []), ['#__alfa_item_combinations depth: fresh decimal(24,8) NULL DEFAULT \'0\', updated decimal(24,8) NULL DEFAULT NULL']);
$tree = updatesAt($root, null);
$tree[(string) array_key_last($tree)] .= "\nALTER TABLE `#__alfa_item_combinations` MODIFY `quantity_step` decimal(24,8) DEFAULT 1;\n";
$check('[SD0] an update that leaves a default other than the install SQL\'s is found', drift($fresh, updatedShop($root, '2.2.1', null, $tree) ?? []), ['#__alfa_item_combinations quantity_step: fresh decimal(24,8) NULL DEFAULT NULL, updated decimal(24,8) NULL DEFAULT \'1\'']);
$planted = (string) preg_replace('/(`#__alfa_orders_statuses_en_gb` \(.*?`name_customer` varchar\(255\)) NOT NULL DEFAULT \'\'/s', '$1 DEFAULT NULL', $install, 1);
$check('[SD0] a language column the install SQL writes otherwise than the language sync is found', drift(run([], $planted), updatedShop($root, $last, $planted) ?? []), ['#__alfa_orders_statuses_en_gb name_customer: fresh varchar(255) NULL DEFAULT NULL, updated varchar(255) NOT NULL DEFAULT \'\'']);
$left = (string) preg_replace('/(`#__alfa_orders_statuses_en_gb` \(\s*`id_orderstatus` int\(11\) UNSIGNED NOT NULL,)/s', "$1\n  `left_text` varchar(255) NOT NULL DEFAULT '',", (string) readAt($root, RELEASES[$last], INSTALL_SQL), 1, $planted);
$check('[SD0] a language column an earlier release made and no form translates is dropped by the sync on the updated shop', [$planted, drift($fresh, updatedShop($root, $last, from: $left) ?? [])], [1, []]);
$script = (string) readAt($root, null, 'script.php');
$check('[SD0] the address step runs on an update from a release, not on one from this tree\'s version', [addressStepRuns($script, $last), addressStepRuns($script, (string) array_key_last(updatesAt($root, null)))], [true, false]);

// SD4: what a shop made by a build lacks when that build's script.php had no address step (added there by hand).
$byHand = static function (string $commit) use ($root, $fresh, $last): array {
    if (addressStepRuns((string) readAt($root, $commit, 'script.php'), $last)) {
        return [];
    }

    return array_map(
        static fn (string $column): string => "#__alfa_user_info {$column}: fresh {$fresh['#__alfa_user_info']['cols'][$column]}, updated (none)",
        array_values(array_filter(['address', 'city', 'postcode'], static fn (string $column): bool => isset($fresh['#__alfa_user_info']['cols'][$column]))),
    );
};

// The shape of a shop made before 2.0.0: 2.0.0's tables, the variants' sizes at a default of 0.
$before200 = static function () use ($root): ?string {
    $sql = readAt($root, RELEASES['2.0.0'], INSTALL_SQL);

    return $sql === null ? null : (string) preg_replace_callback(
        '/(CREATE TABLE IF NOT EXISTS `#__alfa_item_combinations` \(.*?\n\) )/s',
        static fn (array $m): string => (string) preg_replace('/(`(?:weight|width|height|depth)` decimal\(24,8\)) DEFAULT NULL/', '$1 DEFAULT 0.00000000', $m[1]),
        $sql,
        1,
    );
};
$version = (string) array_key_last(updatesAt($root, null));
$firstBuild = isset(FIRST_BUILD[$version]) ? readAt($root, FIRST_BUILD[$version], UPDATES . '/' . $version . '.sql') : null;
$atFirstBuild = $firstBuild === null ? null : array_replace(updatesAt($root, null), [$version => $firstBuild]);
$check('[SD0] a shop made before 2.0.0 holds the variants\' sizes at a default of 0, its other tables as 2.0.0', drift(run([], (string) readAt($root, RELEASES['2.0.0'], INSTALL_SQL)), run([], (string) $before200())), [
    '#__alfa_item_combinations weight: fresh decimal(24,8) NULL DEFAULT NULL, updated decimal(24,8) NULL DEFAULT \'0\'',
    '#__alfa_item_combinations width: fresh decimal(24,8) NULL DEFAULT NULL, updated decimal(24,8) NULL DEFAULT \'0\'',
    '#__alfa_item_combinations height: fresh decimal(24,8) NULL DEFAULT NULL, updated decimal(24,8) NULL DEFAULT \'0\'',
    '#__alfa_item_combinations depth: fresh decimal(24,8) NULL DEFAULT NULL, updated decimal(24,8) NULL DEFAULT \'0\'',
]);

foreach (array_keys(RELEASES) as $release) {
    $shop = updatedShop($root, $release);

    if ($shop === null) {
        $check("[SD1] {$release}: its commit is readable", false, true);

        continue;
    }

    $lines = drift($fresh, $shop);
    echo "\nInstalled from {$release}, updated to this tree\n";
    $check("[SD1] {$release}: every table of a fresh install, no other", array_values(array_filter($lines, static fn (string $line): bool => str_ends_with($line, 'updated shop') || str_ends_with($line, 'shop only'))), []);
    $check("[SD2] {$release}: every column as a fresh install makes it", array_values(array_filter($lines, static fn (string $line): bool => preg_match('/^\S+ (?!key )\S+: fresh/', $line) === 1)), []);
    $check("[SD3] {$release}: every key as a fresh install makes it", array_values(array_filter($lines, static fn (string $line): bool => preg_match('/^\S+ key /', $line) === 1)), []);
}

// The arms' names say what their shops hold: the demo, a shop made before the address step, is named only on an arm of a
// build before it, never on one whose script.php made the address columns.
$step = substr(ADDRESS_STEP, 0, 9);
$check("[SD0] the address step came with {$step}: its script.php has it, the first build's has not", [
    addressStepRuns((string) readAt($root, ADDRESS_STEP, 'script.php'), $last),
    isset(FIRST_BUILD[$version]) && $byHand(FIRST_BUILD[$version]) !== [],
], [true, true]);
$firstName = "its first build, a build before {$step} (the address step), as the demo";
$arms = (isset(FIRST_BUILD[$version]) ? [FIRST_BUILD[$version] => $firstName] : []) + (SHOP_BUILDS[$version] ?? []);
$check("[SD4] the demo is named only on an arm of a build before the address step ({$step}): it lacks the address columns until they are added there by hand", array_values(array_filter(
    $arms,
    static fn (string $name, string $commit): bool => str_contains($name, 'the demo') && $byHand($commit) === [],
    ARRAY_FILTER_USE_BOTH,
)), []);

echo "\nA shop already at {$version}, made by {$firstName}\n";

if ($atFirstBuild === null) {
    $check("[SD4] the first build of {$version} is named (FIRST_BUILD) and its commit is readable", false, true);
} else {
    foreach ([...array_keys(RELEASES), 'before 2.0.0'] as $start) {
        $shop = $start === 'before 2.0.0'
            ? updatedShop($root, '2.0.0', null, $atFirstBuild, $before200(), FIRST_BUILD[$version])
            : updatedShop($root, $start, null, $atFirstBuild, null, FIRST_BUILD[$version]);
        $lacks = $byHand(FIRST_BUILD[$version]);
        $check("[SD4] from {$start}: every table, column and key as a fresh install makes it" . ($lacks === [] ? '' : ', but the address columns added there by hand'), $shop === null ? ['its commit is not readable'] : drift($fresh, $shop), $lacks);
    }
}

foreach (SHOP_BUILDS[$version] ?? [] as $commit => $which) {
    echo "\nA shop already at {$version}, made by {$which}\n";
    $built = readAt($root, $commit, UPDATES . '/' . $version . '.sql');

    if ($built === null) {
        $check("[SD4] {$which}: its commit is readable", false, true);

        continue;
    }

    $atBuild = array_replace(updatesAt($root, null), [$version => $built]);

    foreach ([...array_keys(RELEASES), 'before 2.0.0'] as $start) {
        $shop = $start === 'before 2.0.0'
            ? updatedShop($root, '2.0.0', null, $atBuild, $before200(), $commit)
            : updatedShop($root, $start, null, $atBuild, null, $commit);
        $lacks = $byHand($commit);
        $check("[SD4] {$which}, from {$start}: every table, column and key as a fresh install makes it" . ($lacks === [] ? '' : ', but the address columns added there by hand'), $shop === null ? ['its commit is not readable'] : drift($fresh, $shop), $lacks);
    }
}

echo "\nschema drift: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
