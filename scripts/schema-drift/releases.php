<?php

/**
 * The releases a shop may be installed from, and the SQL files of a release or of this tree, read from git: what the
 * two gates of this folder share (schema-drift-gate.php, which compares the tables an update makes with a new
 * installation's, and run-twice-gate.php, which runs the update file twice on a database).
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
    '3.0.0' => 'bdd1b4553e39652d863bd160b1f07c5bee14759b',
];

const INSTALL_SQL = 'administrator/sql/install.mysql.utf8.sql';
const UPDATES = 'administrator/sql/updates/mysql';

/** Joomla's mark of an update statement the database may refuse (Installer::CAN_FAIL_MARKER). */
const CAN_FAIL = '/** CAN FAIL **/';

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
    return array_column(markedStatements($sql), 'sql');
}

/**
 * The statements of an SQL file, its comments left out, each with whether it carries Joomla's CAN FAIL marker: right
 * before its semicolon, as Joomla reads it (Installer::splitSql(), parseSchemaUpdates()). Joomla goes on past a marked
 * statement the database refuses, and stops the update at any other.
 *
 * @return list<array{sql: string, canFail: bool}>
 */
function markedStatements(string $sql): array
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
            trim($current) === '' || $out[] = ['sql' => trim($current), 'canFail' => strtoupper(substr($sql, max(0, $i - \strlen(CAN_FAIL)), \strlen(CAN_FAIL))) === CAN_FAIL];
            $current = '';
        } else {
            $current .= $char;
        }
    }

    trim($current) === '' || $out[] = ['sql' => trim($current), 'canFail' => false];

    return $out;
}
