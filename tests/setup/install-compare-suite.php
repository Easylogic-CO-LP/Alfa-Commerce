<?php

/**
 * THE CLEAN INSTALL AGAINST UPDATE COMPARISON FINDS EVERY KIND OF DIFFERENCE, NAMES THE SITE'S OWN AND LEAKS NOTHING.
 * tests/setup/install-compare.php reads two sites, each in a process of its own through its configuration.php, and
 * judges them side by side (tests/harness/InstallCompare.php). Its judgement is proved here on sites laid by this
 * suite and on snapshots made by hand, so a difference it should name is never passed over:
 *   [IC1] ★ two sites laid from this package (each file a link to the package's own, at the path Joomla installs it):
 *         every app file is read, by content, the same on both, and no file finding fails.
 *   [IC2] ★ on the updated site: a changed app file and a missing one fail; a copy a release installed of a listed
 *         obsolete file fails, the same path with the site's content is its own, kept; any other file in an app
 *         folder is the site's own; a listed folder left empty and a removed plugin's folder fail. With the snapshot
 *         taken before the update, a template override and a file of the site's own that are as they were pass, and
 *         one the update changed fails.
 *   [IC3] ★ on snapshots made by hand: an extension's version, row or schema version that differs fails, a switch
 *         the site set is its own; a column's type or default, a key, an engine, a table the release drops fail; the
 *         order of the columns and a comment are notes; a language table both sites have is compared as any
 *         other, but for a column only the updated site has that holds the shop's values, which the update keeps and
 *         is the site's own (an empty one fails), a language's table on one site is a note, another extension's table the site's own, the customers'
 *         detail columns are not compared; an Option the update lacks or one the release no longer has fails, a
 *         changed value is the site's own and never printed, a module's or a plugin's row from its first install is a
 *         note; a seeded row missing fails, one the shop may delete is its own; against the site before the update, a
 *         seeded row it held then fails, one it lacked then that the release it held then seeded is its own, one this
 *         release seeds new fails; the keys of the rows an install SQL seeds are read in each of its forms; a guided
 *         tour missing fails; a suite whose result differs fails, one that fails alike is a note, one not on a site is
 *         a note of the environment; one that refused on a site for that site's own reason of DisposableSite is not
 *         compared, by design, named under that heading with what it said, and one that ended skipped on other
 *         grounds is a different result, a failure.
 *   [IC4] ★ a suite of the run's own that prints the database's name, user and host, the site's root and a prefixed
 *         table: the result kept carries none of them, its exit code and its count line, and the labels of its
 *         failures whole, a star and Greek letters too. A suite that ends skipped naming the site's own reason of
 *         DisposableSite refused for it, kept with its line; skipped on a site laid fresh, or with other words, it ran.
 *   [IC5] ★ the command, end to end, on two laid sites whose database cannot be reached: it reads the files, names
 *         the database's error by its class and code only, prints none of the configuration's words and fails.
 * Needs Joomla's classes (the installer's parent class, the database factory): no database. The laid sites are in
 * the system temp folder, made of links, and removed.
 *   php tests/setup/install-compare-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/install-compare-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
// The repository's root, or the installed component's administrator folder, which holds the tests.
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $installed ? $component . '/src' : $component . '/administrator/src');

require_once __DIR__ . '/../harness/InstallCompare.php';

use Alfa\Component\Alfa\Administrator\Helper\PackageHelper;

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

// The package as Joomla lays it: each path a site holds => the file it is.
$map = [];
$entries = $installed
    ? PackageHelper::enumerateShippedFiles(installRoot: $docroot) + PackageHelper::enumerateLibraryFiles(root: $docroot, fromPackage: false)
    : PackageHelper::enumerateFromPackage(packageRoot: $component) + PackageHelper::enumerateLibraryFiles(root: $component, fromPackage: true);

foreach ($entries as $rel => $entry) {
    $map[(string) $rel] = $entry['abs'];
}

// What a laid site's configuration says: a database nothing listens on, and words the output must never show.
$secrets = ['user' => 'ic-user-7Q2', 'password' => 'ic-pass-9Z4', 'db' => 'ic-schema-5K8'];
$laid = [];

/** Remove what the suite laid; a link is removed, never followed. */
$clear = static function (string $root): void {
    if (is_link($root)) {
        unlink($root);

        return;
    }

    if (!is_dir($root)) {
        return;
    }

    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

    foreach ($items as $item) {
        $path = $item->getPathname();
        is_dir($path) && !is_link($path) ? rmdir($path) : unlink($path);
    }

    rmdir($root);
};

// The administrator's classes are one link to the package's folder: Joomla's autoloader loads no class whose real
// path is outside the folder its namespace names.
$classes = $installed ? $docroot . '/administrator/components/com_alfa/src' : $component . '/administrator/src';

/** A site laid from the package, its files links to the package's own, with Joomla's libraries beside it. */
$lay = static function (string $name) use ($map, $docroot, $secrets, $classes, $clear, &$laid): string {
    $root = sys_get_temp_dir() . '/alfa-ic-' . $name . '-' . bin2hex(random_bytes(4));
    $laid[] = $root;

    foreach ($map as $rel => $abs) {
        @mkdir(\dirname($root . '/' . $rel), 0777, true);
        symlink($abs, $root . '/' . $rel);
    }

    $clear($root . '/administrator/components/com_alfa/src');
    symlink($classes, $root . '/administrator/components/com_alfa/src');
    @mkdir($root . '/administrator/includes', 0777, true);
    @mkdir($root . '/administrator/cache', 0777, true);
    symlink($docroot . '/administrator/includes/defines.php', $root . '/administrator/includes/defines.php');

    foreach (array_diff((array) scandir($docroot . '/libraries'), ['.', '..']) as $entry) {
        if (!file_exists($root . '/libraries/' . $entry)) {
            symlink($docroot . '/libraries/' . $entry, $root . '/libraries/' . $entry);
        }
    }

    file_put_contents($root . '/configuration.php', "<?php\nclass JConfig\n{\n    public \$dbtype = 'mysqli';\n    public \$host = '127.0.0.1:1';\n"
        . "    public \$user = '{$secrets['user']}';\n    public \$password = '{$secrets['password']}';\n    public \$db = '{$secrets['db']}';\n    public \$dbprefix = 'icx_';\n}\n");

    return $root;
};

register_shutdown_function(static function () use (&$laid, $clear): void {
    foreach ($laid as $root) {
        $clear($root);
    }
});

/** Replace a laid file (a link) by a file of its own with this content, so the package is never written. */
$write = static function (string $root, string $rel, string $content): void {
    @mkdir(\dirname($root . '/' . $rel), 0777, true);
    is_link($root . '/' . $rel) && unlink($root . '/' . $rel);
    file_put_contents($root . '/' . $rel, $content);
};

/** The findings of an area as "kind label" lines; with $items, each finding's items after its line. */
$lines = static function (array $findings, string $area, bool $items = false): array {
    $out = [];

    foreach ($findings as $finding) {
        if ($finding['area'] === $area) {
            $out[] = $finding['kind'] . ' ' . $finding['label'];

            if ($items) {
                foreach ($finding['items'] as $item) {
                    $out[] = '    ' . $item;
                }
            }
        }
    }

    return $out;
};
$failures = static fn (array $findings): array => array_values(array_map(
    static fn (array $finding): string => $finding['area'] . ': ' . $finding['label'],
    array_filter($findings, static fn (array $finding): bool => $finding['kind'] === 'fail'),
));
$package = ['version' => '2.3.0', 'plugins' => [], 'modules' => [], 'libraries' => []];
$noLists = ['obsoleteFiles' => [], 'obsoleteFolders' => [], 'removedTables' => [], 'removedPlugins' => []];

// IC1
echo "IC1 two sites laid from the package hold the same app files\n";

$cleanRoot = $lay('clean');
$updatedRoot = $lay('updated');
$sitePackage = InstallCompare::package(root: $cleanRoot);
$lists = InstallCompare::installerLists(root: $cleanRoot);
$cleanFiles = InstallCompare::files(root: $cleanRoot, package: $sitePackage, lists: $lists);
$updatedFiles = InstallCompare::files(root: $updatedRoot, package: $sitePackage, lists: $lists);
$files = InstallCompare::judge(
    clean: ['package' => $sitePackage, 'lists' => $lists, 'files' => $cleanFiles],
    updated: ['package' => $sitePackage, 'lists' => $lists, 'files' => $updatedFiles],
);
$check('[IC1] ★ every file the package lays is read on a laid site, by content (the integrity check\'s files and the bundled libraries\' alike), and the package and its lists are read from the site', [
    \count($cleanFiles['app']) === \count($map),
    array_diff_key($map, $cleanFiles['app']),
    $sitePackage['version'] !== '' && \count($sitePackage['plugins']) > 5 && \count($sitePackage['modules']) > 3 && \count($sitePackage['libraries']) > 3,
    \count($lists['obsoleteFiles']) > 10 && \count($lists['removedTables']) > 0 && $lists['removedPlugins'] !== [],
], [true, [], true, true]);
$check('[IC1] ★ two laid sites: no file finding fails, and the files line counts them all', [
    array_values(array_filter($lines($files, 'files'), static fn (string $line): bool => str_starts_with($line, 'fail'))),
    $lines($files, 'files')[0] ?? '',
], [[], 'ok ' . \count($map) . ' app files the same on both sites, by content']);

// IC2
echo "IC2 what the update left or changed, and what is the site's own\n";

$someFile = 'components/com_alfa/src/Helper/' . basename((string) (glob($cleanRoot . '/components/com_alfa/src/Helper/*.php') ?: [''])[0]);
$goneFile = 'media/com_alfa/css/site/tokens.css';
$obsolete = 'components/com_alfa/layouts/item/ic_obsolete.php';
$changedObsolete = 'components/com_alfa/layouts/item/ic_obsolete_changed.php';
$write($updatedRoot, $someFile, "<?php\n// changed by the update\n");
unlink($updatedRoot . '/' . $goneFile);
$write($updatedRoot, $obsolete, "<?php\n// a release's copy\n");
$write($updatedRoot, $changedObsolete, "<?php\n// the site's own words\n");
$write($updatedRoot, 'components/com_alfa/src/Mine.php', "<?php\n// the site's own file\n");
$releaseCopy = (string) PackageHelper::contentHash(path: $updatedRoot . '/' . $obsolete);
@mkdir($updatedRoot . '/components/com_alfa/layouts/ic_empty', 0777, true);
@mkdir($updatedRoot . '/plugins/content/ic_removed', 0777, true);
$icLists = [
    'obsoleteFiles' => [$obsolete => [$releaseCopy], $changedObsolete => [$releaseCopy]],
    'obsoleteFolders' => ['components/com_alfa/layouts/ic_empty'],
    'removedTables' => [],
    'removedPlugins' => ['content' => ['ic_removed']],
];
$write($updatedRoot, 'templates/cassiopeia/html/com_alfa/item/default.php', "<?php\n// the site's override\n");
$before = ['files' => InstallCompare::files(root: $updatedRoot, package: $sitePackage, lists: $icLists)];
$judged = InstallCompare::judge(
    clean: ['package' => $sitePackage, 'lists' => $icLists, 'files' => $cleanFiles],
    updated: ['package' => $sitePackage, 'lists' => $icLists, 'files' => InstallCompare::files(root: $updatedRoot, package: $sitePackage, lists: $icLists)],
    before: $before,
);
$check('[IC2] ★ each file left or changed is named in its kind', $lines($judged, 'files', true), [
    'ok ' . (\count($map) - 2) . ' app files the same on both sites, by content',
    'fail app files whose content differs on the updated site',
    '    ' . $someFile,
    'fail app files the clean install lays and the updated site lacks',
    '    ' . $goneFile,
    'fail obsolete files left as a copy a release installed: the update should have removed them',
    '    ' . $obsolete,
    'user obsolete files whose content the site changed: kept by design',
    '    ' . $changedObsolete,
    'user files in the app\'s folders that no release installs: the site\'s own, kept',
    '    components/com_alfa/src/Mine.php',
    'fail obsolete folders left empty on the updated site',
    '    components/com_alfa/layouts/ic_empty',
    'fail folders of plugins the release uninstalls, on the updated site',
    '    plugins/content/ic_removed',
    'note 1 template override files of the app\'s parts on the updated site, 0 on the clean one',
    'ok 3 files of the site\'s own (overrides and files in the app\'s folders) as they were before the update',
]);

$write($updatedRoot, 'templates/cassiopeia/html/com_alfa/item/default.php', "<?php\n// the override, changed by the update\n");
unlink($updatedRoot . '/components/com_alfa/src/Mine.php');
$judged = InstallCompare::judge(
    clean: ['package' => $sitePackage, 'lists' => $icLists, 'files' => $cleanFiles],
    updated: ['package' => $sitePackage, 'lists' => $icLists, 'files' => InstallCompare::files(root: $updatedRoot, package: $sitePackage, lists: $icLists)],
    before: $before,
);
$check('[IC2] ★ with the snapshot before the update: an override the update changed and a file of the site\'s own it removed fail, by their paths', \array_slice($lines($judged, 'files', true), -3), [
    'fail files of the site\'s own the update changed or removed',
    '    components/com_alfa/src/Mine.php',
    '    templates/cassiopeia/html/com_alfa/item/default.php',
]);

// IC3
echo "IC3 the extensions, the tables, the settings and the behaviour on snapshots made by hand\n";

$column = static fn (int $position, string $type, string $nullable = 'NO', ?string $default = null, string $extra = ''): array => [
    'position' => $position, 'type' => $type, 'nullable' => $nullable, 'default' => $default, 'extra' => $extra,
    'charset' => str_starts_with($type, 'varchar') ? 'utf8mb4' : null, 'collation' => str_starts_with($type, 'varchar') ? 'utf8mb4_unicode_ci' : null, 'comment' => '',
];
$table = static fn (array $columns, array $keys = []): array => [
    'engine' => 'InnoDB', 'collation' => 'utf8mb4_unicode_ci', 'columns' => $columns,
    'keys' => ['PRIMARY' => ['unique' => true, 'type' => 'BTREE', 'columns' => ['id']]] + $keys, 'foreign' => [],
];
$base = [
    'package' => $package,
    'lists' => ['removedTables' => ['#__alfa_gone']] + $noLists,
    'installTables' => ['#__alfa_a', '#__alfa_names', '#__alfa_names_en_gb', '#__alfa_user_info', '#__alfa_meta', '#__alfa_currencies', '#__alfa_form_fields'],
    'seededTables' => ['#__alfa_meta', '#__alfa_currencies', '#__alfa_form_fields'],
    'files' => ['app' => ['components/com_alfa/a.php' => 'h'], 'overrides' => [], 'obsoleteFolders' => [], 'removedPluginFolders' => []],
    'schema' => [
        '#__alfa_a' => $table(['id' => $column(1, 'int(11) unsigned', 'NO', null, 'auto_increment'), 'name' => $column(2, 'varchar(10)', 'YES', 'NULL'), 'state' => $column(3, 'tinyint(1)', 'NO', '1')], ['idx_name' => ['unique' => false, 'type' => 'BTREE', 'columns' => ['name']]]),
        '#__alfa_names' => $table(['id' => $column(1, 'int(11)')]),
        '#__alfa_names_en_gb' => $table(['id' => $column(1, 'int(11)')]),
        // A language table the language tables' mechanism makes, of a content language both sites have.
        '#__alfa_names_de_de' => $table(['id' => $column(1, 'int(11)'), 'name' => $column(2, 'varchar(255)', 'NO', "''")]),
        '#__alfa_user_info' => $table(['id' => $column(1, 'int(11)'), 'id_user' => $column(2, 'int(11)'), 'phone' => $column(3, 'varchar(20)', 'YES', 'NULL')]),
        '#__alfa_meta' => $table(['id' => $column(1, 'int(11)')]),
        '#__alfa_currencies' => $table(['id' => $column(1, 'int(11)')]),
        '#__alfa_form_fields' => $table(['id' => $column(1, 'int(11)')]),
    ],
    'extensions' => ['rows' => [
        'component|com_alfa||0' => ['type' => 'component', 'element' => 'com_alfa', 'folder' => '', 'client_id' => 1, 'protected' => 0, 'locked' => 0, 'enabled' => 1, 'access' => 0, 'version' => '2.3.0',
            'params' => ['list_limit' => md5('"20"'), 'shop_name' => md5('"Shop"')]],
        'plugin|standard|alfa-payments|0' => ['type' => 'plugin', 'element' => 'standard', 'folder' => 'alfa-payments', 'client_id' => 0, 'protected' => 0, 'locked' => 0, 'enabled' => 1, 'access' => 1, 'version' => '2.3.0', 'params' => []],
        'module|mod_alfa_cart||0' => ['type' => 'module', 'element' => 'mod_alfa_cart', 'folder' => '', 'client_id' => 0, 'protected' => 0, 'locked' => 0, 'enabled' => 1, 'access' => 1, 'version' => '2.3.0',
            'params' => ['animation' => md5('"zoomIn"'), 'togglerColor' => md5('""')]],
        'plugin|alfasync|system|0' => ['type' => 'plugin', 'element' => 'alfasync', 'folder' => 'system', 'client_id' => 0, 'protected' => 0, 'locked' => 0, 'enabled' => 1, 'access' => 1, 'version' => '2.3.0',
            'params' => ['debug_log' => md5('"0"')]],
    ], 'removed' => []],
    'schemaVersion' => '2.3.0',
    'seeded' => [
        '#__alfa_meta' => ['schema_version' => ['value' => md5('2.3.0')], 'prices.windows_announced_until' => ['value' => md5('2026-12-09 10:00:00')]],
        '#__alfa_currencies' => ['2' => ['code' => md5('AED'), 'name' => md5('dirham')], '4' => ['code' => md5('ALL'), 'name' => md5('lek')]],
        '#__alfa_form_fields' => ['1' => ['field_name' => md5('name')], '3' => ['field_name' => md5('phone')]],
    ],
    'tours' => ['com_alfa.orders', 'com_alfa.products'],
    'languages' => ['de_de', 'el_gr', 'en_gb'],
    'suites' => ['setup/a-suite.php' => ['state' => 'run', 'code' => 0, 'last' => 'a: 3 passed, 0 failed', 'fails' => []]],
];
$check('[IC3] two snapshots alike: nothing fails, nothing is named as the site\'s own', [
    $failures(InstallCompare::judge(clean: $base, updated: $base)),
    \in_array('user', array_column(InstallCompare::judge(clean: $base, updated: $base), 'kind'), true),
], [[], false]);

$u = $base;
$u['extensions']['rows']['component|com_alfa||0']['version'] = '2.2.2';
$u['extensions']['rows']['plugin|standard|alfa-payments|0']['enabled'] = 0;
$u['extensions']['rows']['plugin|standard|alfa-payments|0']['protected'] = 1;
unset($u['extensions']['rows']['plugin|standard|alfa-payments|0']['params']);
$u['extensions']['rows']['plugin|standard|alfa-payments|0']['params'] = [];
$u['extensions']['removed'] = ['plugin|alfaold|content|0'];
$u['schemaVersion'] = '2.2.2';
$check('[IC3] ★ the extensions: a version, a row and the schema version that differ fail, a plugin the release uninstalls still registered fails, a switch the site set is its own', $lines(InstallCompare::judge(clean: $base, updated: $u), 'extensions', true), [
    'fail extension rows that differ',
    '    component|com_alfa||0: version "2.3.0" clean, "2.2.2" updated',
    '    plugin|standard|alfa-payments|0: protected 0 clean, 1 updated',
    'user switches the site set (an update keeps a plugin\'s switch and access)',
    '    plugin|standard|alfa-payments|0: enabled 1 clean, 0 updated',
    'fail com_alfa\'s schema version differs',
    '    clean 2.3.0',
    '    updated 2.2.2',
    'fail plugins the release uninstalls, still registered on the updated site',
    '    plugin|alfaold|content|0',
]);

$u = $base;
$u['schema']['#__alfa_a']['columns']['name']['type'] = 'varchar(20)';
$u['schema']['#__alfa_a']['columns']['state']['default'] = '0';
$u['schema']['#__alfa_a']['keys']['idx_name']['columns'] = ['name', 'state'];
$u['schema']['#__alfa_a']['engine'] = 'MyISAM';
$u['schema']['#__alfa_a']['columns'] = ['id' => $u['schema']['#__alfa_a']['columns']['id'], 'state' => $u['schema']['#__alfa_a']['columns']['state'], 'name' => $u['schema']['#__alfa_a']['columns']['name']];
$u['schema']['#__alfa_currencies']['columns']['id']['comment'] = 'the id';
$u['schema']['#__alfa_gone'] = $table(['id' => $column(1, 'int(11)')]);
$u['schema']['#__alfa_items_price_index_prev'] = $table(['id' => $column(1, 'int(11)')]);
$u['schema']['#__alfa_names_el_gr'] = $table(['id' => $column(1, 'int(11)')]);
$u['schema']['#__alfa_names_de_de']['columns']['name'] = $column(2, 'varchar(255)', 'YES', 'NULL');
// Two columns the release no longer makes, left by an earlier one: the update kept the one holding the shop's values.
$u['schema']['#__alfa_names_de_de']['columns']['alias'] = $column(3, 'varchar(255)', 'NO', "''");
$u['schema']['#__alfa_names_de_de']['columns']['meta_title'] = $column(4, 'varchar(255)', 'NO', "''");
$u['schema']['#__alfa_names_de_de']['filled'] = ['id', 'name', 'alias'];
$u['schema']['#__alfa_payments_other_logs'] = $table(['id' => $column(1, 'int(11)')]);
$u['schema']['#__alfa_names_ab_logs'] = $table(['id' => $column(1, 'int(11)')]);
$u['schema']['#__alfa_user_info']['columns']['surname'] = $column(4, 'varchar(40)', 'YES', 'NULL');
unset($u['schema']['#__alfa_user_info']['columns']['phone']);
$check('[IC3] ★ the tables: a type, a default, a key and an engine that differ and a table the release drops fail, in a language table both sites have too, where a column only the updated site has is the site\'s own when it holds values, the update having kept it, and fails when empty; the column order and a comment are notes; a language\'s table on one site and the previous price index are notes, another extension\'s table (one named as a language\'s that is none) the site\'s own; the customers\' detail columns are left alone', $lines(InstallCompare::judge(clean: $base, updated: $u), 'database', true), [
    'ok 6 tables of the package with the same structure on both sites',
    'fail structure that differs (clean, then updated)',
    '    #__alfa_a: engine InnoDB, MyISAM',
    '    #__alfa_a.name: type "varchar(10)", "varchar(20)"',
    '    #__alfa_a.state: default "1", "0"',
    '    #__alfa_a key idx_name: {"unique":false,"type":"BTREE","columns":["name"]}, {"unique":false,"type":"BTREE","columns":["name","state"]}',
    '    #__alfa_names_de_de.name: nullable "NO", "YES"',
    '    #__alfa_names_de_de.name: default "\'\'", "NULL"',
    '    #__alfa_names_de_de.meta_title: only on the updated site, holding no value',
    'user language columns the release no longer makes, kept by the update because they hold the shop\'s values (named in its maintenance log)',
    '    #__alfa_names_de_de.alias',
    'fail tables the release drops, still there',
    '    #__alfa_gone (updated site)',
    'note tables of a language one site has and the other has not',
    '    #__alfa_names_el_gr (only on the updated site)',
    'user Alfa tables no part of the package installs: another extension\'s, not compared',
    '    #__alfa_names_ab_logs (only on the updated site)',
    '    #__alfa_payments_other_logs (only on the updated site)',
    'note column order and comments, and transitional tables (not counted)',
    '    #__alfa_a: its columns stand in another order',
    '    #__alfa_currencies.id: its comment differs',
    '    #__alfa_items_price_index_prev: the previous price index, kept on the updated site until its rebuild switches',
]);

$u = $base;
unset($u['extensions']['rows']['component|com_alfa||0']['params']['list_limit']);
$u['extensions']['rows']['component|com_alfa||0']['params']['old_setting'] = md5('"1"');
$u['extensions']['rows']['component|com_alfa||0']['params']['shop_name'] = md5('"My shop"');
// A module's row and a plugin's from the release the site was first installed from: a setting it never had, one the
// release no longer has, a default of then; a plugin's value the site set.
unset($u['extensions']['rows']['module|mod_alfa_cart||0']['params']['animation']);
$u['extensions']['rows']['module|mod_alfa_cart||0']['params']['cache'] = md5('"1"');
$u['extensions']['rows']['module|mod_alfa_cart||0']['params']['togglerColor'] = md5('"#ffffff"');
$u['extensions']['rows']['plugin|alfasync|system|0']['params']['debug_log'] = md5('"1"');
$u['extensions']['rows']['plugin|alfasync|system|0']['params']['old_key'] = md5('"1"');
unset($u['seeded']['#__alfa_currencies']['4'], $u['seeded']['#__alfa_form_fields']['3']);
$u['seeded']['#__alfa_currencies']['2']['name'] = md5('my dirham');
$u['seeded']['#__alfa_currencies']['99'] = ['code' => md5('XXX'), 'name' => md5('mine')];
$u['seeded']['#__alfa_meta']['prices.windows_announced_until']['value'] = md5('2026-12-10 08:00:00');
$u['tours'] = ['com_alfa.orders'];
$settings = InstallCompare::judge(clean: $base, updated: $u);
$check('[IC3] ★ the settings: an Option the update lacks and one the release no longer has fail, a changed value is the site\'s own; a module\'s or a plugin\'s row from its first install is named, a plugin\'s value the site set is its own; a seeded row missing fails, a checkout field the shop deleted, an edited row and rows the shop added are its own, the installer\'s own rows change freely; a guided tour missing fails', $lines($settings, 'settings', true), [
    'ok 0 settings of the package\'s extensions with the same value on both sites',
    'fail default Options the updated site lacks',
    '    component|com_alfa||0: list_limit',
    'fail Options the release no longer has, still stored on the updated site',
    '    component|com_alfa||0: old_setting',
    'user settings whose value the site changed (values not shown)',
    '    component|com_alfa||0: shop_name',
    '    plugin|alfasync|system|0: debug_log',
    'note settings of a module\'s or a plugin\'s row from the release each site was first installed from (Joomla writes them at the first install only; one a site does not hold behaves as its default, as the settings defaults gate proves)',
    '    module|mod_alfa_cart||0: animation (only on the clean site)',
    '    module|mod_alfa_cart||0: cache (only on the updated site)',
    '    module|mod_alfa_cart||0: togglerColor (another value)',
    '    plugin|alfasync|system|0: old_key (only on the updated site)',
    'ok 3 seeded rows the same on both sites',
    'fail rows the installer seeds that the updated site lacks: the update did not add them, or the shop deleted them',
    '    #__alfa_currencies 4',
    'user seeded rows the shop deleted (its checkout fields, its locations)',
    '    #__alfa_form_fields 3',
    'user seeded rows the shop edited, by their columns (values not shown)',
    '    #__alfa_currencies 2: name',
    'user rows the shop added to seeded tables',
    '    #__alfa_currencies: 1 rows',
    'fail guided tours that differ',
    '    com_alfa.products: only on the clean site',
]);
// The site before the update: currency 4 and 5 were missing there too, 4 seeded by the release it held then, 5 new in
// this one; currency 6 it held then.
$c = $base;
$c['seeded']['#__alfa_currencies']['5'] = ['code' => md5('AMD'), 'name' => md5('dram')];
$c['seeded']['#__alfa_currencies']['6'] = ['code' => md5('ANG'), 'name' => md5('guilder')];
$u = $base;
unset($u['seeded']['#__alfa_currencies']['4']);
$before = $base;
unset($before['seeded']['#__alfa_currencies']['4']);
$before['seeded']['#__alfa_currencies']['6'] = $c['seeded']['#__alfa_currencies']['6'];
$before['installSeeds'] = ['#__alfa_currencies' => ['2', '4', '6']];
$seededLines = static fn (array $found): array => array_values(array_filter($lines($found, 'settings', true), static fn (string $line): bool => !str_contains($line, 'settings of the package') && !str_contains($line, 'guided tours')));
$check('[IC3] ★ against the site before the update: a seeded row it held then fails as removed, one it lacked then that the release it held then seeded is its own, one this release seeds new fails as not added; without the snapshot before, each fails as missing', [
    $seededLines(InstallCompare::judge(clean: $c, updated: $u, before: $before)),
    $seededLines(InstallCompare::judge(clean: $c, updated: $u)),
], [[
    'ok 5 seeded rows the same on both sites',
    'fail seeded rows the site held before the update and lacks after it: the update removed them',
    '    #__alfa_currencies 6',
    'fail rows this release seeds new that the updated site lacks: the update did not add them',
    '    #__alfa_currencies 5',
    'user seeded rows the site lacked before the update too, which the release it held then already seeded: the shop deleted them or the site was made without them, and an update neither removes nor recreates them',
    '    #__alfa_currencies 4',
], [
    'ok 5 seeded rows the same on both sites',
    'fail rows the installer seeds that the updated site lacks: the update did not add them, or the shop deleted them',
    '    #__alfa_currencies 4',
    '    #__alfa_currencies 5',
    '    #__alfa_currencies 6',
]]);
$check('[IC3] ★ the keys of the rows an install SQL seeds: a list of SELECTs under one, the outer one naming the columns or not, a SELECT FROM DUAL and VALUES; a quote, a comma, a semicolon and a comment\'s apostrophe kept apart; a composite key; a table whose INSERT gives no key, or a row whose key is no literal, left out', InstallCompare::seedKeys(sql: <<<'SQL'
-- The shop's own: a comment's apostrophe; and another's.
CREATE TABLE IF NOT EXISTS `#__alfa_a` (`id` int(11) NOT NULL AUTO_INCREMENT, `name` varchar(20) NOT NULL DEFAULT ';', PRIMARY KEY (`id`)) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS `#__alfa_b` (`lang` char(5) NOT NULL, `name` varchar(191) NOT NULL, PRIMARY KEY (`lang`, `name`(100))) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS `#__alfa_c` (`id` int(11) NOT NULL AUTO_INCREMENT, `title` varchar(20), PRIMARY KEY (`id`));
CREATE TABLE IF NOT EXISTS `#__alfa_d` (`name` varchar(20) NOT NULL, `value` text, PRIMARY KEY (`name`));
INSERT INTO `#__alfa_a` (`id`, `name`)
SELECT * FROM (
    SELECT 2 AS `id`, 'It''s, a; name' AS `name`
    UNION ALL SELECT 4, 'Four (4)'
    /* a block comment's apostrophe */
    UNION ALL SELECT 7, 'Seven'
) AS `seed`
WHERE NOT EXISTS (SELECT 1 FROM `#__alfa_a`);
INSERT INTO `#__alfa_a` (`id`, `name`)
SELECT `seed`.`id`, `seed`.`name` FROM (SELECT 9 AS `id`, 'Nine' AS `name` UNION ALL SELECT 10, 'Ten') AS `seed`;
INSERT INTO `#__alfa_b` (`lang`, `name`) VALUES ('en-GB', 'a, b'), ('el-GR', 'c');
INSERT INTO `#__alfa_c` (`title`) SELECT * FROM (SELECT 'one' AS `title`) AS `seed`;
INSERT INTO `#__alfa_d` (`name`, `value`) SELECT 'stamp', DATE_FORMAT(UTC_TIMESTAMP(), '%Y') FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `#__alfa_d` WHERE `name` = 'stamp');
INSERT INTO `#__alfa_d` (`name`, `value`) SELECT UPPER('x'), 'y' FROM DUAL;
SQL), [
    '#__alfa_a' => ['2', '4', '7', '9', '10'],
    '#__alfa_b' => ['en-GB|a, b', 'el-GR|c'],
    '#__alfa_d' => ['stamp'],
]);

$report = InstallCompare::report(findings: $settings);
$check('[IC3] ★ the report prints no value of a setting or a row, only their names, then what is not compared and the count line', [
    str_contains($report, md5('"My shop"')) || str_contains($report, md5('my dirham')) || str_contains($report, 'My shop'),
    str_contains($report, "NOT COMPARED, BY DESIGN\n  - ids:"),
    (string) preg_replace('~^.*\n(clean against update: [^\n]+)\n$~s', '$1', $report),
], [false, true, 'clean against update: 9 passed, 4 failed; 4 the site\'s own (named, kept); 2 notes']);

$u = $base;
$c = $base;
$c['suites']['setup/b-suite.php'] = ['state' => 'run', 'code' => 1, 'last' => 'b: 2 passed, 1 failed', 'fails' => ['[B1] the same red']];
$u['suites']['setup/b-suite.php'] = $c['suites']['setup/b-suite.php'];
$u['suites']['setup/a-suite.php'] = ['state' => 'run', 'code' => 1, 'last' => 'a: 2 passed, 1 failed', 'fails' => ['[A2] a red only after the update'], 'why' => [['got  [false]', 'want [true]']]];
$c['suites']['setup/c-suite.php'] = ['state' => 'run', 'code' => 0, 'last' => 'c: 1 passed, 0 failed', 'fails' => []];
$u['suites']['setup/c-suite.php'] = ['state' => 'absent'];
$check('[IC3] ★ the behaviour: a result that differs fails with both results, each failure with what it got and wanted, one that fails alike is a note, one not on a site is a note of the environment', $lines(InstallCompare::judge(clean: $c, updated: $u), 'behaviour', true), [
    'fail setup/a-suite.php: a different result',
    '    clean:   exit 0, a: 3 passed, 0 failed',
    '    updated: exit 1, a: 2 passed, 1 failed',
    '    updated: FAIL [A2] a red only after the update',
    '    updated:   got  [false]',
    '    updated:   want [true]',
    'note setup/b-suite.php: fails alike on both sites, a failure of the code and not of the install or the update',
    '    exit 1, b: 2 passed, 1 failed',
    '    FAIL [B1] the same red',
    'note setup/c-suite.php: not compared (environment): run on the clean site, absent on the updated site',
]);

$notFresh = 'this site was not laid fresh for the run: the relay marks such a site with ' . DisposableSite::MARKER . ', and this site has no such file';
$u = $base;
$c = $base;
$c['suites']['setup/d-suite.php'] = ['state' => 'run', 'code' => 0, 'last' => 'd: 4 passed, 0 failed', 'fails' => []];
$u['suites']['setup/d-suite.php'] = ['state' => 'not laid fresh', 'said' => 'skipped: the run\'s rows would show to every visitor; ' . $notFresh];
$c['suites']['setup/e-suite.php'] = ['state' => 'not laid fresh', 'said' => 'skipped: e; ' . $notFresh];
$u['suites']['setup/e-suite.php'] = $c['suites']['setup/e-suite.php'];
$c['suites']['setup/f-suite.php'] = ['state' => 'run', 'code' => 0, 'last' => 'f: 2 passed, 0 failed', 'fails' => []];
$u['suites']['setup/f-suite.php'] = ['state' => 'run', 'code' => 2, 'last' => 'skipped: no network', 'fails' => []];
$judged = InstallCompare::judge(clean: $c, updated: $u);
$report = InstallCompare::report(findings: $judged);
$check('[IC3] ★ a suite that refused on one site, or on both, for that site\'s own reason of DisposableSite is not compared, by design, named under that heading with what it said; one skipped on other grounds is a different result, a failure', [
    $lines($judged, 'behaviour', true),
    (string) preg_replace('~^.*\nNOT COMPARED, BY DESIGN\n(?:  - (?!setup/)[^\n]*\n)*(.*)\n\nclean against update: \d+ passed, (\d+) failed;.*$~s', "\$1\nfailed: \$2", $report),
], [[
    'ok setup/a-suite.php: the same result, a: 3 passed, 0 failed',
    'design setup/d-suite.php: it runs only on a site the relay laid fresh for the run, and the updated site is not',
    '    updated: skipped: the run\'s rows would show to every visitor; ' . $notFresh,
    'design setup/e-suite.php: it runs only on a site the relay laid fresh for the run, and the clean and the updated site are not',
    '    clean: skipped: e; ' . $notFresh,
    '    updated: skipped: e; ' . $notFresh,
    'fail setup/f-suite.php: a different result',
    '    clean:   exit 0, f: 2 passed, 0 failed',
    '    updated: exit 2, skipped: no network',
], "  - setup/d-suite.php: it runs only on a site the relay laid fresh for the run, and the updated site is not\n"
    . "          updated: skipped: the run's rows would show to every visitor; {$notFresh}\n"
    . "  - setup/e-suite.php: it runs only on a site the relay laid fresh for the run, and the clean and the updated site are not\n"
    . "          clean: skipped: e; {$notFresh}\n"
    . "          updated: skipped: e; {$notFresh}\n"
    . 'failed: 1']);

// IC4
echo "IC4 a suite's lines leave the site cleaned of its secrets\n";

$suiteRoot = $laid[0];
$write($suiteRoot, 'administrator/components/com_alfa/tests/ic/leak-suite.php', "<?php\n"
    . "echo \"  ok    [L1] one\\n\";\n"
    . "echo \"  FAIL  [L2] the schema {$secrets['db']} of {$secrets['user']} with {$secrets['password']} at 127.0.0.1 holds icx_alfa_items under \" . getcwd() . \"/images\\n\";\n"
    . "echo \"    got  [false, \\\"in {$secrets['db']}\\\"]\\n    want [true, \\\"\\\"]\\n\";\n"
    . "echo \"  FAIL  [L3] \u{2605} a label with a star and Greek, υπάρχει\\n\";\n"
    . "echo \"leak: 1 passed, 2 failed\\n\";\necho \"fixture ids: 7\\n\";\nexit(1);\n");
$scrub = InstallCompare::scrubber(secrets: [$secrets['password'], $secrets['user'], $secrets['db'], '127.0.0.1:1', '127.0.0.1'], prefix: 'icx_', root: (string) realpath($suiteRoot));
$check('[IC4] ★ the run keeps the exit code, the count line and the failures\' labels whole (a star and Greek letters too), with no secret, no root and #__ for the prefix; a suite the site lacks is absent', [
    InstallCompare::runSuite(root: (string) realpath($suiteRoot), suite: 'ic/leak-suite.php', php: PHP_BINARY, scrub: $scrub),
    InstallCompare::runSuite(root: (string) realpath($suiteRoot), suite: 'ic/none-suite.php', php: PHP_BINARY, scrub: $scrub),
], [
    ['state' => 'run', 'code' => 1, 'last' => 'leak: 1 passed, 2 failed', 'fails' => ['[L2] the schema [hidden] of [hidden] with [hidden] at [hidden] holds #__alfa_items under <site>/images', "[L3] \u{2605} a label with a star and Greek, υπάρχει"], 'why' => [['got  [false, "in [hidden]"]', 'want [true, ""]'], []]],
    ['state' => 'absent'],
]);

// The site's own reason, as DisposableSite gives it for the laid site, which the relay never marked.
$siteReason = (string) DisposableSite::refusal(root: (string) realpath($suiteRoot), database: $secrets['db'], prefix: 'icx_');
$write($suiteRoot, 'administrator/components/com_alfa/tests/ic/fresh-suite.php', "<?php\n"
    . "echo \"fixture ids: 3\\n\";\necho \"skipped: the run's rows under \" . getcwd() . \" would show; \" . " . var_export($siteReason, true) . " . \"\\n\";\nexit(2);\n");
$write($suiteRoot, 'administrator/components/com_alfa/tests/ic/other-skip-suite.php', "<?php\necho \"skipped: no network\\n\";\nexit(2);\n");
$check('[IC4] ★ a suite that ends skipped naming the site\'s own reason refused for it, kept with its line cleaned; on a site laid fresh it ran, skipped; skipped with other words it ran', [
    InstallCompare::runSuite(root: (string) realpath($suiteRoot), suite: 'ic/fresh-suite.php', php: PHP_BINARY, scrub: $scrub, notFresh: $siteReason),
    InstallCompare::runSuite(root: (string) realpath($suiteRoot), suite: 'ic/fresh-suite.php', php: PHP_BINARY, scrub: $scrub, notFresh: null)['state'] ?? null,
    InstallCompare::runSuite(root: (string) realpath($suiteRoot), suite: 'ic/other-skip-suite.php', php: PHP_BINARY, scrub: $scrub, notFresh: $siteReason),
], [
    ['state' => 'not laid fresh', 'said' => 'skipped: the run\'s rows under <site> would show; this site was not laid fresh for the run: the relay marks such a site with tmp/alfa-disposable-site, and this site has no such file'],
    'run',
    ['state' => 'run', 'code' => 2, 'last' => 'skipped: no network', 'fails' => [], 'why' => []],
]);

// IC5
echo "IC5 the command on two laid sites whose database cannot be reached\n";

$fresh = $lay('fresh');
$said = (string) tempnam(sys_get_temp_dir(), 'alfa-ic-said-');
$process = proc_open(
    [PHP_BINARY, __DIR__ . '/install-compare.php', 'clean=' . $fresh, 'updated=' . $updatedRoot, 'suites=none'],
    [0 => ['file', '/dev/null', 'r'], 1 => ['file', $said, 'a'], 2 => ['file', $said, 'a']],
    $pipes,
);
$code = \is_resource($process) ? proc_close($process) : -1;
$output = (string) file_get_contents($said);
unlink($said);
$check('[IC5] ★ the files are read and judged, the database\'s error is named by its class and code only, no word of the configuration is printed, and the run fails', [
    $code,
    preg_match('~FAIL  the clean site could not be read in full: the database could not be reached \([A-Za-z_\\\\]+ -?\d+\)~', $output),
    str_contains($output, '  FAIL  app files whose content differs on the updated site'),
    array_values(array_filter($secrets, static fn (string $word): bool => str_contains($output, $word))),
    str_contains($output, '127.0.0.1'),
    preg_match('~\nclean against update: \d+ passed, \d+ failed; \d+ the site\'s own \(named, kept\); \d+ notes\n$~', $output),
], [1, 1, true, [], false, 1]);

if ($fail > 0) {
    echo "\nthe command's output:\n" . $output;
}

echo "\ninstall compare: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
