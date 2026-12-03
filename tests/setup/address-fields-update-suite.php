<?php

/**
 * THE ADDRESS FIELDS AN UPDATE ADDS ARE THE ONES A NEW SHOP HAS.
 *
 * The update from a version below 2.3.0 gives a shop with no Address, City or Postcode of its own the fields a new shop
 * has (Service\Setup\AddressFieldsUpdate). Its rows, names and columns are written in PHP, the new shop's in the install
 * SQL: this suite holds the two together, so the one cannot change without the other.
 *
 *   [A1] each field's row is the install SQL's seed row of its role, column by column but the id.
 *   [A2] each field's en-GB name is the install SQL's en-GB name of that row.
 *   [A3] each field's #__alfa_user_info column is the CREATE's definition of it, and the columns a new column goes
 *        after are the CREATE's columns in the CREATE's order.
 *
 * Reads files only: nothing is written.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/address-fields-update-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Service\Setup\AddressFieldsUpdate;

// The component's classes are found through Joomla's map of extension namespaces, which an application makes when it
// starts; this suite starts none, so it makes the map as the application would (createExtensionNamespaceMap()).
\JLoader::register('JNamespacePsr4Map', JPATH_LIBRARIES . '/namespacemap.php');
(new \JNamespacePsr4Map())->load();

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "The address fields an update adds are the ones a new shop has\n" . str_repeat('=', 70) . "\n";

$install = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/sql/install.mysql.utf8.sql');

/**
 * The values of one seed row of the install SQL: quoted texts as written, numbers as integers, NULL as null.
 *
 * @return list<int|string|null>
 */
$values = static function (string $line): array {
    $line = preg_replace('/\s+AS\s+`[a-z_]+`/', '', (string) preg_replace('/^\s*(?:UNION ALL\s+)?SELECT\s+/', '', $line));
    preg_match_all("/'((?:[^']|'')*)'|(-?\\d+)|(NULL)/", (string) $line, $tokens, PREG_SET_ORDER);

    return array_map(
        static fn (array $token): int|string|null => ($token[3] ?? '') === 'NULL' ? null : (($token[2] ?? '') !== '' ? (int) $token[2] : str_replace("''", "'", $token[1])),
        $tokens,
    );
};

/**
 * The seed rows of one INSERT of the install SQL, by their first value (the id).
 *
 * @return array{columns: list<string>, rows: array<int, list<int|string|null>>}
 */
$seed = static function (string $table) use ($install, $values): array {
    $start = strpos($install, 'INSERT INTO `' . $table . '` (');

    if ($start === false) {
        return ['columns' => [], 'rows' => []];
    }

    $head = substr($install, $start, (int) strpos($install, "\n", $start) - $start);
    preg_match_all('/`([a-z_]+)`/', substr($head, (int) strpos($head, '(')), $names);
    $end = (int) strpos($install, ') AS `seed`', $start);
    $rows = [];

    foreach (explode("\n", substr($install, $start, $end - $start)) as $line) {
        if (preg_match('/^\s*(?:UNION ALL\s+)?SELECT\s+\d/', $line) === 1) {
            $row = $values($line);
            $rows[(int) $row[0]] = $row;
        }
    }

    return ['columns' => $names[1], 'rows' => $rows];
};

$fields = $seed('#__alfa_form_fields');
$names = $seed('#__alfa_form_fields_en_gb');
$roleColumn = array_search('role', $fields['columns'], true);
$byRole = [];

foreach ($fields['rows'] as $id => $row) {
    $byRole[(string) $row[$roleColumn]] = $id;
}

foreach (AddressFieldsUpdate::FIELDS as $role => $field) {
    $id = $byRole[$role] ?? null;
    $installed = $id === null ? null : array_combine($fields['columns'], $fields['rows'][$id]);
    unset($installed['id']);
    $check("[A1] {$role}: its row is the install SQL's seed row of the role", $field['row'], $installed);
    $check("[A2] {$role}: its en-GB name is the install SQL's", [$field['name'], $field['name']], $id === null ? null : [$names['rows'][$id][1] ?? null, $names['rows'][$id][2] ?? null]);
}

$create = '';

if (preg_match('/CREATE TABLE IF NOT EXISTS `#__alfa_user_info` \((.*?)\n\) ENGINE/s', $install, $match) === 1) {
    $create = $match[1];
}

preg_match_all('/^  `([a-z_]+)` ([^\n]*?),?$/m', $create, $columns, PREG_SET_ORDER);
$definitions = [];

foreach ($columns as $column) {
    $definitions[$column[1]] = $column[2];
}

foreach (AddressFieldsUpdate::FIELDS as $role => $field) {
    $check("[A3] {$role}: its column is the CREATE's", $field['column'], $definitions[$role] ?? null);
}

$order = (new ReflectionClassConstant(AddressFieldsUpdate::class, 'COLUMN_ORDER'))->getValue();
$check('[A3] the columns a new column goes after are the CREATE\'s, in its order', $order, array_keys($definitions));

echo "\naddress fields update: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
