<?php

/**
 * A CLEAN INSTALL AND AN UPDATE OF ALFA COMMERCE END IN THE SAME STATE.
 *
 * Two sites of the same Joomla on one server, one installed clean and one updated from an earlier release, are each
 * read in a process of their own through their own configuration.php ({@see self::snapshot()}), and the two readings
 * are judged side by side ({@see self::judge()}):
 *
 *   files       the files the package lays (the component's folders, its media, the modules, plugins and libraries
 *               its manifest bundles, read as the integrity check reads them, PackageHelper::hashShippedFiles(), with
 *               every other file in those folders), each by its content hash: the same set and content is ok; a file
 *               the installer lists as obsolete (script.php OBSOLETE_FILES) left as a copy a release installed is a
 *               failure; one whose content the site changed is kept by design and named; any other file in an app
 *               folder is the site's own, named and kept. A listed folder left empty and a removed plugin's folder are
 *               failures.
 *   extensions  each extension of the package: its #__extensions row (type, element, folder, client, protected,
 *               locked; enabled and access are the site's switches, named when they differ) and its manifest_cache
 *               version, and com_alfa's #__schemas version.
 *   database    every table the package installs, normalised for the prefix and without AUTO_INCREMENT counters:
 *               engine, collation, columns (type, nullability, default, extra, character set, collation), keys and
 *               foreign keys. A table the release drops (REMOVED_TABLES) still there is a failure.
 *   settings    the parameters of the component, its plugins and modules (the key sets must match; a value that
 *               differs is the site's own, named without its value), the rows the installer seeds (a seeded row
 *               missing is a failure, a value the shop changed is its own) and the guided tours by their uid.
 *   behaviour   a named set of suites that need nothing of the shop's records and make their own, run on both sites:
 *               their results must match. A suite that runs only on a site the relay laid fresh for the run
 *               (DisposableSite) refuses on a site that is not, before it does anything; where it refused for that
 *               site's own reason, it is not compared, by design, and named under that heading with the reason.
 *               A result that differs on any other ground is a failure.
 *
 * What is never compared, by design, is listed in {@see self::NOT_COMPARED} and printed with every run. A snapshot
 * holds hashes, names and structure, never a value of a setting or a row, and nothing of the configuration: the
 * suites' lines are cleaned of the database's name, user, password and host, and of the site's root, before they
 * leave the site's process.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\PackageHelper;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\DatabaseInterface;

require_once __DIR__ . '/SuiteRun.php';
require_once __DIR__ . '/DisposableSite.php';

/**
 * The snapshot of one site and the judgement of two.
 *
 * @since 2.3.0
 */
final class InstallCompare
{
    /**
     * What is not compared, by design, with the reason: printed with every run.
     *
     * @var string[]
     */
    public const NOT_COMPARED = [
        'ids: extension, module, menu and row ids, and every AUTO_INCREMENT counter',
        'dates and authors: created, modified and checked out, and who wrote a row',
        'the shop\'s records: products, categories, manufacturers, fields, prices, discounts, taxes, payment and shipping methods, pages and sections, orders, carts, customers, users, documents, stock, logs, journals, tasks, notifications, and the search and price indexes built from them',
        'the site\'s menu items, module instances and template',
        'the values of the settings: of the Options, of the plugins and of the seeded rows the shop edited, and a plugin\'s switch and access (an update keeps the ones a site gave it); each is named as the site\'s own, never as a failure, and no value is printed',
        'the settings a module\'s or a plugin\'s row holds: Joomla writes them at the first install only, so each site holds those of the release it was first installed from; named as notes. A setting a module or a plugin does not hold behaves as its default, which scripts/settings-defaults/settings-defaults-gate.php proves',
        'the language tables of a language one site has and the other has not (named _xx_xx after it) and the steps of the guided tours, which follow the site\'s languages; a language table both sites have is compared as every other table',
        'the columns of the customers\' details (#__alfa_user_info) beside id and id_user: one for each checkout field of the shop',
        'tables no part of the package installs (another extension\'s, such as an Alfa plugin outside the package or its payment or shipment log table): named, not compared',
        'the previous price index (#__alfa_items_price_index_prev), kept on an updated site until its rebuild switches',
        'the values the installer\'s own rows take while the shop runs (#__alfa_meta, #__alfa_maintenance, #__alfa_task_slots): their keys are compared',
        'the order of a table\'s columns and their comments: named as notes, not counted',
        'the test tree (administrator/components/com_alfa/tests), laid on both sites by hand',
        'template overrides and the files a site put in the app\'s folders: named; with before=<snapshot taken before the update>, each must be as it was, or it is a failure',
        'a suite that runs only on a site the relay laid fresh for the run, on a site that is not: it refuses there before it does anything, and is named below with the reason',
    ];

    /**
     * The tables the installer's own code seeds, beside the INSERTs of the install SQL (PlaceImport::applyPackage()).
     *
     * @var string[]
     */
    public const SEEDED_ELSEWHERE = ['#__alfa_places'];

    /**
     * Seeded tables whose rows are the installer's working state: a missing key is a failure, the values are not
     * compared (they change while the shop runs).
     *
     * @var string[]
     */
    public const APP_ROWS = ['#__alfa_meta', '#__alfa_maintenance', '#__alfa_task_slots'];

    /**
     * Seeded tables whose rows the shop may delete as part of its work (a checkout field, a location): a missing
     * seeded row there is the site's own, named.
     *
     * @var string[]
     */
    public const SHOP_DELETES = ['#__alfa_form_fields', '#__alfa_form_fields_en_gb', '#__alfa_inventory_locations'];

    /**
     * The key a seeded table's rows are matched by when its ids are not the same on every site, and the columns left
     * out of its comparison (ids that point at such rows, a record kept in the site's languages).
     *
     * @var array<string, array{key: string[], skip: string[]}>
     */
    public const SEEDED_MATCH = [
        '#__alfa_places' => ['key' => ['source_key'], 'skip' => ['id', 'parent_id', 'source_record']],
    ];

    /**
     * The columns of a seeded row that are the site's own: dates and the users who wrote it.
     *
     * @var string[]
     */
    public const SITE_COLUMNS = ['created', 'created_by', 'modified', 'modified_by', 'checked_out', 'checked_out_time'];

    /**
     * The suites run on both sites, relative to administrator/components/com_alfa/tests: each needs nothing of the
     * shop's records and makes what it uses, so an empty shop and a used one give the same result. One that runs only
     * on a site the relay laid fresh for the run refuses on any other, by its own check, and is compared only where
     * both sites are such sites (judgeBehaviour()).
     *
     * @var string[]
     */
    public const SUITES = [
        // The installed tables against the install SQL's, made under a scratch prefix and removed.
        'setup/schema-parity-suite.php',
        // The package's own extensions and namespaces, from its manifest and the extension rows.
        'setup/package-own-extensions-suite.php',
        // The Place column of a product's own section, made by the install SQL and by the update; its writes in SQLite.
        'item/own-section-place-suite.php',
        // Places of the run's own (ISO's user codes) and a list of its own, all in a transaction rolled back.
        'catalog/places-import-suite.php',
        // Records of the run's own in a transaction rolled back.
        'admin/plugin-type-save-suite.php',
        // Checkout fields of the run's own and a stand-in for the customers' details; only on a site laid fresh for the run.
        'checkout/checkout-field-save-suite.php',
        'checkout/checkout-field-delete-suite.php',
        // The background registry, only read; the counts are the suite's own.
        'background/pending-run-suite.php',
    ];

    // One site

    /**
     * Read one site: its package, its installer's lists, its files and, through its configuration.php, its database,
     * then run the suites. Joomla's libraries of this site must be loaded and the component's namespace registered.
     *
     * @param string $root The site's root, no trailing slash.
     * @param string[] $suites The suites to run, relative to the tests folder.
     * @param string $php The PHP binary that runs a suite.
     * @param string $configClass The class the site's configuration.php declares.
     *
     * @return array<string, mixed> The snapshot; 'error' says what could not be read, with no message of the database.
     */
    public static function snapshot(string $root, array $suites, string $php, string $configClass = 'JConfig'): array
    {
        if (!class_exists($configClass, false)) {
            require_once $root . '/configuration.php';
        }

        // The site's own configuration, read as its values.
        $config = array_map(static fn ($value): string => \is_scalar($value) ? (string) $value : '', get_object_vars(new $configClass()));
        $prefix = $config['dbprefix'] ?? '';
        $host = $config['host'] ?? '';
        $scrub = self::scrubber(
            secrets: [$config['password'] ?? '', $config['user'] ?? '', $config['db'] ?? '', $host, explode(':', $host)[0]],
            prefix:  $prefix,
            root:    $root,
        );
        $package = self::package(root: $root);
        $lists = self::installerLists(root: $root);
        $install = self::installSql(root: $root, package: $package);
        $out = [
            'package' => $package,
            'lists' => $lists,
            'installTables' => $install['tables'],
            'seededTables' => $install['seeded'],
            'installSeeds' => $install['seeds'],
            'files' => self::files(root: $root, package: $package, lists: $lists),
        ];

        try {
            $db = self::connect(config: $config);
        } catch (\Throwable $e) {
            return $out + [
                'error' => 'the database could not be reached (' . self::errorName(e: $e) . ')',
                'suites' => array_fill_keys($suites, ['state' => 'not run (no database)']),
            ];
        }

        try {
            $out['schema'] = self::tables(db: $db, prefix: $prefix, named: $install['tables']);
            $out['extensions'] = self::extensions(db: $db, package: $package, removedPlugins: $lists['removedPlugins']);
            $out['schemaVersion'] = self::schemaVersion(db: $db);
            $out['seeded'] = self::seededRows(db: $db, schema: $out['schema'], seeded: $install['seeded']);
            $out['tours'] = self::tours(db: $db);
            $out['languages'] = self::languageSuffixes(db: $db);
        } catch (\Throwable $e) {
            $out['error'] = 'a read of the database failed (' . self::errorName(e: $e) . ')';
        }

        // Why this site is not one the relay laid fresh for the run, or null: a suite that runs only on such a site
        // refuses here with these words.
        $notFresh = DisposableSite::refusal(root: $root, database: $config['db'] ?? '', prefix: $prefix);
        $out['suites'] = [];

        foreach ($suites as $suite) {
            $out['suites'][$suite] = self::runSuite(root: $root, suite: $suite, php: $php, scrub: $scrub, notFresh: $notFresh);
        }

        return $out;
    }

    /**
     * The package's version and the extensions its manifest bundles, read from the site's installed manifest.
     *
     * @param string $root The site's root.
     *
     * @return array{version: string, plugins: list<array{string, string}>, modules: list<array{string, int}>, libraries: list<array{string, string}>}
     */
    public static function package(string $root): array
    {
        return self::bundled(manifest: self::componentManifest(root: $root, repository: false));
    }

    /**
     * The component's manifest: the repository's alfa.xml at its root, or the one Joomla installed on a site.
     *
     * @param string $root The repository's root, or the site's root.
     * @param bool $repository Whether $root is the repository.
     *
     * @return \SimpleXMLElement The manifest.
     */
    public static function componentManifest(string $root, bool $repository): \SimpleXMLElement
    {
        $file = $repository ? 'alfa.xml' : 'administrator/components/com_alfa/alfa.xml';
        $xml = @simplexml_load_file($root . '/' . $file);

        if ($xml === false) {
            throw new \RuntimeException('The component\'s manifest is not where this copy keeps it (' . $file . ').');
        }

        return $xml;
    }

    /**
     * The package's own modules and plugins, as the component's manifest lists them ({@see self::package()} on a
     * site), each with the folder this copy holds it in: in the repository where the repository keeps it, on a site
     * where Joomla installs it. A suite that judges the package's files walks these folders, never every module or
     * plugin folder, so another extension the site holds is not judged as the package's.
     *
     * @param string $root The repository's root, or the site's root.
     * @param bool $repository Whether $root is the repository.
     *
     * @return list<array{name: string, element: string, folder: string, administrator: bool}> name: modules/<element>
     *         or plugins/<group>/<element>, the same on both; folder: where it is; administrator: whether its language
     *         files install on the administrator's side.
     */
    public static function ownExtensions(string $root, bool $repository): array
    {
        $package = self::bundled(manifest: self::componentManifest(root: $root, repository: $repository));
        $own = [];

        foreach ($package['modules'] as [$element, $client]) {
            $own[] = ['name' => 'modules/' . $element, 'element' => $element, 'folder' => $root . ($client === 1 && !$repository ? '/administrator' : '') . '/modules/' . $element, 'administrator' => $client === 1];
        }

        foreach ($package['plugins'] as [$group, $element]) {
            $own[] = ['name' => 'plugins/' . $group . '/' . $element, 'element' => $element, 'folder' => $root . '/plugins/' . $group . '/' . $element, 'administrator' => true];
        }

        return $own;
    }

    /**
     * The language files of one language the package's manifests list, the component's and each of its own
     * extensions' ({@see self::ownExtensions()}), where this copy holds them: in the repository beside each manifest,
     * in its languages folder; on a site where Joomla installs them, the language folder of the side they belong to.
     * A file a manifest lists is named even when it is missing, so a suite can say so.
     *
     * @param string $root The repository's root, or the site's root.
     * @param bool $repository Whether $root is the repository.
     * @param string $tag The language, en-GB by default.
     *
     * @return list<string> The files.
     */
    public static function ownLanguageFiles(string $root, bool $repository, string $tag = 'en-GB'): array
    {
        $component = self::componentManifest(root: $root, repository: $repository);
        $lists = [[$component->languages, $root, $root], [$component->administration->languages, $root, $root . '/administrator']];

        foreach (self::ownExtensions(root: $root, repository: $repository) as $extension) {
            $manifest = is_file($extension['folder'] . '/' . $extension['element'] . '.xml') ? @simplexml_load_file($extension['folder'] . '/' . $extension['element'] . '.xml') : false;

            if ($manifest !== false) {
                $lists[] = [$manifest->languages, $extension['folder'], $root . ($extension['administrator'] ? '/administrator' : '')];
            }
        }

        $files = [];

        foreach ($lists as [$languages, $source, $side]) {
            foreach ($languages?->language ?? [] as $language) {
                if ((string) $language['tag'] === $tag) {
                    $file = trim((string) $language);
                    $files[] = $repository ? $source . '/' . trim((string) $languages['folder']) . '/' . $file : $side . '/language/' . $tag . '/' . basename($file);
                }
            }
        }

        return array_values(array_unique($files));
    }

    /**
     * The package's version and the extensions a manifest of the component bundles: the installed one
     * ({@see self::package()}) or the repository's own (alfa.xml at its root).
     *
     * @param \SimpleXMLElement $manifest The component's manifest.
     *
     * @return array{version: string, plugins: list<array{string, string}>, modules: list<array{string, int}>, libraries: list<array{string, string}>}
     */
    public static function bundled(\SimpleXMLElement $manifest): array
    {
        $package = ['version' => trim((string) $manifest->version), 'plugins' => [], 'modules' => [], 'libraries' => []];

        foreach ($manifest->plugins->plugin ?? [] as $plugin) {
            $package['plugins'][] = [(string) $plugin['group'], (string) $plugin['plugin']];
        }

        foreach ($manifest->modules->module ?? [] as $module) {
            $package['modules'][] = [(string) $module['module'], (string) $module['client'] === 'administrator' ? 1 : 0];
        }

        foreach ($manifest->libraries->library ?? [] as $library) {
            $package['libraries'][] = [(string) $library['folder'], (string) $library['libraryname']];
        }

        return $package;
    }

    /**
     * The installer's lists of what a release removes, read from the site's own installer script: the obsolete files
     * of every release (path => the hashes of the copies releases installed), the obsolete folders, the dropped
     * tables and the uninstalled plugins (group => elements).
     *
     * @param string $root The site's root.
     *
     * @return array{obsoleteFiles: array<string, string[]>, obsoleteFolders: string[], removedTables: string[], removedPlugins: array<string, string[]>}
     */
    public static function installerLists(string $root): array
    {
        $class = 'com_alfaInstallerScript';

        if (!class_exists($class, false)) {
            require_once $root . '/administrator/components/com_alfa/script.php';
        }

        if (!class_exists($class, false)) {
            throw new \RuntimeException('The installer script (administrator/components/com_alfa/script.php) does not declare ' . $class . '.');
        }

        $constants = (new \ReflectionClass($class))->getConstants();
        $files = [];
        $folders = [];

        foreach ((array) ($constants['OBSOLETE_FILES'] ?? []) as $release) {
            foreach ((array) $release as $path => $hashes) {
                $files[(string) $path] = array_values(array_unique(array_merge($files[(string) $path] ?? [], array_map('strval', (array) $hashes))));
            }
        }

        foreach ((array) ($constants['OBSOLETE_FOLDERS'] ?? []) as $release) {
            foreach ((array) $release as $path) {
                $folders[] = (string) $path;
            }
        }

        ksort($files);

        return [
            'obsoleteFiles' => $files,
            'obsoleteFolders' => array_values(array_unique($folders)),
            'removedTables' => array_values(array_map('strval', (array) ($constants['REMOVED_TABLES'] ?? []))),
            'removedPlugins' => array_map(static fn ($elements): array => array_values(array_map('strval', (array) $elements)), (array) ($constants['REMOVED_PLUGINS'] ?? [])),
        ];
    }

    /**
     * The tables the package's install SQL files make, the tables they and the installer seed, and the keys of the
     * rows they seed ({@see self::seedKeys()}).
     *
     * @param string $root The site's root.
     * @param array{plugins: list<array{string, string}>, modules: list<array{string, int}>} $package The package.
     *
     * @return array{tables: string[], seeded: string[], seeds: array<string, list<string>>}
     */
    public static function installSql(string $root, array $package): array
    {
        $files = [$root . '/administrator/components/com_alfa/sql/install.mysql.utf8.sql'];
        $owners = [];

        foreach ($package['plugins'] as [$group, $element]) {
            $owners[] = $root . '/plugins/' . $group . '/' . $element . '/' . $element . '.xml';
        }

        foreach ($package['modules'] as [$element, $client]) {
            $owners[] = $root . ($client === 1 ? '/administrator' : '') . '/modules/' . $element . '/' . $element . '.xml';
        }

        foreach ($owners as $manifest) {
            $xml = is_file($manifest) ? @simplexml_load_file($manifest) : false;

            foreach ($xml !== false ? ($xml->install->sql->file ?? []) : [] as $file) {
                $files[] = \dirname($manifest) . '/' . trim((string) $file);
            }
        }

        $tables = [];
        $seeded = self::SEEDED_ELSEWHERE;

        foreach ($files as $file) {
            $sql = is_file($file) ? (string) file_get_contents($file) : '';
            preg_match_all('~CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(#__\w+)`?~i', $sql, $made);
            preg_match_all('~INSERT\s+(?:IGNORE\s+)?INTO\s+`?(#__\w+)`?~i', $sql, $filled);
            $tables = array_merge($tables, $made[1]);
            $seeded = array_merge($seeded, $filled[1]);
        }

        $tables = array_values(array_unique($tables));
        $seeded = array_values(array_unique($seeded));
        sort($tables);
        sort($seeded);

        return ['tables' => $tables, 'seeded' => $seeded, 'seeds' => self::seedKeys(sql: implode(";\n", array_map(static fn (string $file): string => is_file($file) ? (string) file_get_contents($file) : '', $files)))];
    }

    /**
     * The keys of the rows an install SQL seeds, by table: each row's primary key values joined by "|", as the seeded
     * rows are keyed ({@see self::seededRows()}). A table whose INSERT does not give its whole primary key (an auto
     * increment id) is left out: its rows cannot be told by their key.
     *
     * @param string $sql The install SQL.
     *
     * @return array<string, list<string>>
     */
    public static function seedKeys(string $sql): array
    {
        $statements = self::statements(sql: $sql);
        $primary = [];

        foreach ($statements as $statement) {
            if (preg_match('~^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(#__\w+)`?~i', $statement, $made) === 1
                && preg_match('~PRIMARY\s+KEY\s*\(((?:[^()]|\(\d+\))*)\)~i', $statement, $key) === 1) {
                $primary[$made[1]] = array_map(static fn (string $column): string => trim((string) preg_replace('~\(\d+\)$~', '', trim($column, " `\t\n")), '` '), explode(',', $key[1]));
            }
        }

        $out = [];

        foreach ($statements as $statement) {
            if (preg_match('~^INSERT\s+(?:IGNORE\s+)?INTO\s+`?(#__\w+)`?\s*\(([^)]*)\)\s*(.*)$~is', $statement, $insert) !== 1 || !isset($primary[$insert[1]])) {
                continue;
            }

            $table = $insert[1];
            $columns = array_map(static fn (string $column): string => trim($column, " `\t\r\n"), explode(',', $insert[2]));
            $rest = trim($insert[3]);
            $rows = [];

            if (preg_match('~^VALUES\s*(.*)$~is', $rest, $values) === 1) {
                foreach (self::split(sql: $values[1], at: ',') as $tuple) {
                    $rows[] = ['names' => $columns, 'values' => self::split(sql: substr(trim($tuple), 1, -1), at: ',')];
                }
            } else {
                $select = self::split(sql: $rest, at: 'FROM');
                $from = trim(substr($rest, \strlen($select[0]) + 4));

                if (str_starts_with($from, '(')) {
                    // SELECT ... FROM ( SELECT 1 AS `id`, ... UNION ALL SELECT 2, ... ) AS seed: the first SELECT names
                    // the columns.
                    $names = null;

                    foreach (self::split(sql: substr($from, 1, self::closing(sql: $from) - 1), at: 'UNION ALL') as $part) {
                        $expressions = self::split(sql: (string) preg_replace('~^\s*SELECT\s+~i', '', $part), at: ',');
                        $names ??= array_map(static fn (string $expression): string => preg_match('~\sAS\s+`?(\w+)`?\s*$~i', $expression, $alias) === 1 ? $alias[1] : '', $expressions);
                        $rows[] = ['names' => \in_array('', $names, true) ? $columns : $names, 'values' => array_map(static fn (string $expression): string => (string) preg_replace('~\sAS\s+`?\w+`?\s*$~i', '', $expression), $expressions)];
                    }
                } else {
                    $rows[] = ['names' => $columns, 'values' => self::split(sql: (string) preg_replace('~^\s*SELECT\s+~i', '', $select[0]), at: ',')];
                }
            }

            $keys = [];

            foreach ($rows as $row) {
                $values = [];

                foreach ($primary[$table] as $column) {
                    $at = array_search($column, $row['names'], true);
                    $value = $at === false ? null : self::sqlLiteral(sql: (string) ($row['values'][$at] ?? ''));

                    if ($value === null) {
                        continue 3;
                    }

                    $values[] = $value;
                }

                $keys[] = implode('|', $values);
            }

            $out[$table] = array_values(array_unique([...($out[$table] ?? []), ...$keys]));
        }

        ksort($out);

        return $out;
    }

    /**
     * The statements of an SQL file, its comments left out: split at each semicolon outside a quote.
     *
     * @param string $sql The SQL.
     *
     * @return list<string>
     */
    private static function statements(string $sql): array
    {
        $out = [];
        $current = '';
        $quote = '';
        $length = \strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];

            if ($quote !== '') {
                $current .= $char;

                if ($char === '\\' && $quote !== '`') {
                    $current .= $sql[++$i] ?? '';
                } elseif ($char === $quote) {
                    $quote = '';
                }

                continue;
            }

            if ($char === '-' && ($sql[$i + 1] ?? '') === '-' || $char === '#') {
                $i = ($end = strpos($sql, "\n", $i)) === false ? $length : $end;
                $current .= "\n";

                continue;
            }

            if ($char === '/' && ($sql[$i + 1] ?? '') === '*') {
                $i = ($end = strpos($sql, '*/', $i + 2)) === false ? $length : $end + 1;

                continue;
            }

            if ($char === ';') {
                trim($current) === '' || $out[] = trim($current);
                $current = '';

                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
            }

            $current .= $char;
        }

        trim($current) === '' || $out[] = trim($current);

        return $out;
    }

    /**
     * An SQL text split at each occurrence of a word or a comma outside a quote and outside parentheses, each part as
     * written (so the first part's length places the word).
     *
     * @param string $sql The SQL.
     * @param string $at A comma, or a word (matched whole, in any case).
     *
     * @return list<string>
     */
    private static function split(string $sql, string $at): array
    {
        $out = [];
        $start = 0;
        $depth = 0;
        $quote = '';
        $length = \strlen($sql);
        $word = $at !== ',';

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];

            if ($quote !== '') {
                if ($char === '\\' && $quote !== '`') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = '';
                }

                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
            } elseif ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
            } elseif ($depth === 0 && ($word
                ? preg_match('~\G(?<![\w`])' . str_replace(' ', '\s+', preg_quote($at, '~')) . '(?![\w`])~i', $sql, $match, 0, $i) === 1
                : $char === ',')) {
                $out[] = substr($sql, $start, $i - $start);
                $i += $word ? \strlen($match[0]) - 1 : 0;
                $start = $i + 1;
            }
        }

        $out[] = substr($sql, $start);

        return $out;
    }

    /**
     * Where the parenthesis that opens an SQL text closes, outside a quote.
     *
     * @param string $sql The SQL, opening with a parenthesis.
     */
    private static function closing(string $sql): int
    {
        $depth = 0;
        $quote = '';

        for ($i = 0, $length = \strlen($sql); $i < $length; $i++) {
            $char = $sql[$i];

            if ($quote !== '') {
                if ($char === '\\' && $quote !== '`') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = '';
                }
            } elseif ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
            } elseif ($char === '(') {
                $depth++;
            } elseif ($char === ')' && --$depth === 0) {
                return $i;
            }
        }

        return \strlen($sql);
    }

    /**
     * The value of an SQL literal, a quoted string or a number; null for anything else (NULL, a function).
     *
     * @param string $sql The literal.
     */
    private static function sqlLiteral(string $sql): ?string
    {
        $sql = trim($sql);

        if (preg_match('~^-?\d+(?:\.\d+)?$~', $sql) === 1) {
            return $sql;
        }

        if (\strlen($sql) >= 2 && $sql[0] === "'" && str_ends_with($sql, "'")) {
            return strtr(substr($sql, 1, -1), ["''" => "'", "\\'" => "'", '\\\\' => '\\']);
        }

        return null;
    }

    /**
     * The files of the app on a site, the template overrides of its parts, and what is left of what a release removes.
     *
     * @param string $root The site's root.
     * @param array{plugins: list<array{string, string}>, modules: list<array{string, int}>, libraries: list<array{string, string}>} $package The package.
     * @param array{obsoleteFolders: string[], removedPlugins: array<string, string[]>} $lists The installer's lists.
     *
     * @return array{app: array<string, string>, overrides: array<string, string>, obsoleteFolders: array<string, bool>, removedPluginFolders: string[]}
     */
    public static function files(string $root, array $package, array $lists): array
    {
        $app = [];

        foreach (PackageHelper::hashShippedFiles(installRoot: $root) as $rel => $entry) {
            $app[(string) $rel] = $entry['h'];
        }

        $roots = ['components/com_alfa', 'administrator/components/com_alfa', 'api/components/com_alfa', 'media/com_alfa'];
        $overrideFolders = ['com_alfa', 'layouts/com_alfa'];

        foreach ($package['modules'] as [$element, $client]) {
            $roots[] = ($client === 1 ? 'administrator/' : '') . 'modules/' . $element;
            $roots[] = 'media/' . $element;
            $overrideFolders[] = $element;
        }

        foreach ($package['plugins'] as [$group, $element]) {
            $roots[] = 'plugins/' . $group . '/' . $element;
            $roots[] = 'media/plg_' . $group . '_' . $element;
            $overrideFolders[] = 'plg_' . $group . '_' . $element;
        }

        foreach ($package['libraries'] as [, $name]) {
            $roots[] = 'libraries/' . $name;
        }

        foreach ($roots as $folder) {
            foreach (self::walk(root: $root, folder: $folder) as $rel) {
                if (!isset($app[$rel]) && !str_starts_with($rel, 'administrator/components/com_alfa/tests/')) {
                    $app[$rel] = (string) PackageHelper::contentHash(path: $root . '/' . $rel);
                }
            }
        }

        ksort($app);
        $overrides = [];

        foreach (['templates', 'administrator/templates'] as $templates) {
            foreach (glob($root . '/' . $templates . '/*/html', GLOB_ONLYDIR) ?: [] as $html) {
                foreach ($overrideFolders as $folder) {
                    $base = substr($html, \strlen($root) + 1) . '/' . $folder;

                    foreach (self::walk(root: $root, folder: $base) as $rel) {
                        $overrides[$rel] = (string) PackageHelper::contentHash(path: $root . '/' . $rel);
                    }
                }
            }
        }

        ksort($overrides);
        $folders = [];

        foreach ($lists['obsoleteFolders'] as $folder) {
            if (is_dir($root . '/' . $folder) && !is_link($root . '/' . $folder)) {
                $folders[$folder] = array_diff((array) scandir($root . '/' . $folder), ['.', '..']) === [];
            }
        }

        $removed = [];

        foreach ($lists['removedPlugins'] as $group => $elements) {
            foreach ($elements as $element) {
                if (is_dir($root . '/plugins/' . $group . '/' . $element)) {
                    $removed[] = 'plugins/' . $group . '/' . $element;
                }
            }
        }

        return ['app' => $app, 'overrides' => $overrides, 'obsoleteFolders' => $folders, 'removedPluginFolders' => $removed];
    }

    /**
     * Every file under a folder of a site, as paths relative to the site's root; a linked folder is not entered.
     *
     * @param string $root The site's root.
     * @param string $folder The folder, relative to the root.
     *
     * @return string[]
     */
    private static function walk(string $root, string $folder): array
    {
        $files = [];

        if (!is_dir($root . '/' . $folder)) {
            return $files;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root . '/' . $folder, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile()) {
                $files[] = substr($file->getPathname(), \strlen($root) + 1);
            }
        }

        sort($files);

        return $files;
    }

    /**
     * A connection to the site's database, made as Joomla makes it from the configuration.
     *
     * @param array<string, string> $config The site's configuration values.
     */
    private static function connect(array $config): DatabaseInterface
    {
        $type = strtolower($config['dbtype'] ?? 'mysqli');
        $type = $type === 'pdomysql' ? 'mysql' : $type;
        $options = [
            'host' => $config['host'] ?? '',
            'user' => $config['user'] ?? '',
            'password' => $config['password'] ?? '',
            'database' => $config['db'] ?? '',
            'prefix' => $config['dbprefix'] ?? '',
        ];

        if ((int) ($config['dbencryption'] ?? 0) !== 0) {
            $options['ssl'] = ['enable' => true, 'verify_server_cert' => (bool) ($config['dbsslverifyservercert'] ?? false)];

            foreach (['cipher', 'ca', 'key', 'cert'] as $name) {
                $value = trim($config['dbssl' . $name] ?? '');

                if ($value !== '') {
                    $options['ssl'][$name] = $value;
                }
            }
        }

        if ($type === 'mysqli') {
            $options['utf8mb4'] = true;
        } elseif ($type === 'mysql') {
            $options['charset'] = 'utf8mb4';
        }

        $db = (new DatabaseFactory())->getDriver($type, $options);
        $db->connect();

        return $db;
    }

    /**
     * An error by its class and code alone: a database's message can name the schema, the user or the host.
     *
     * @param \Throwable $e The error.
     */
    private static function errorName(\Throwable $e): string
    {
        return (new \ReflectionClass($e))->getShortName() . ' ' . $e->getCode();
    }

    /**
     * A table name with the site's prefix as #__.
     *
     * @param string $name The table's name in the database.
     * @param string $prefix The site's table prefix.
     */
    private static function unprefixed(string $name, string $prefix): string
    {
        return $prefix !== '' && str_starts_with($name, $prefix) ? '#__' . substr($name, \strlen($prefix)) : $name;
    }

    /**
     * The structure of the site's Alfa tables (every table named <prefix>alfa_, and every table the package's install
     * SQL names), keyed by name with #__ for the prefix. No AUTO_INCREMENT counter is read. Of a table named as a
     * language table (_xx_xx) it also keeps the columns that hold a value: the language sync keeps a column the release
     * no longer makes only when dropping it would lose a value of the shop's, and drops it otherwise. No value is kept.
     *
     * @param DatabaseInterface $db The site's database.
     * @param string $prefix The site's table prefix.
     * @param string[] $named The tables the install SQL makes, with #__.
     *
     * @return array<string, array{engine: string, collation: string, columns: array<string, array<string, mixed>>, keys: array<string, array<string, mixed>>, foreign: array<string, string>, filled?: list<string>}>
     */
    public static function tables(DatabaseInterface $db, string $prefix, array $named): array
    {
        $like = str_replace(['\\', '_', '%'], ['\\\\', '\\_', '\\%'], $prefix . 'alfa_') . '%';
        $names = array_map(static fn (string $table): string => $db->quote($prefix . substr($table, 3)), $named);
        $where = 'TABLE_SCHEMA = DATABASE() AND (TABLE_NAME LIKE ' . $db->quote($like) . ($names !== [] ? ' OR TABLE_NAME IN (' . implode(', ', $names) . ')' : '') . ')';
        $tables = [];

        $rows = $db->setQuery('SELECT TABLE_NAME AS t_name, ENGINE AS t_engine, TABLE_COLLATION AS t_collation FROM information_schema.TABLES WHERE TABLE_TYPE = ' . $db->quote('BASE TABLE') . ' AND ' . $where)->loadAssocList();

        foreach ($rows as $row) {
            $tables[self::unprefixed((string) $row['t_name'], $prefix)] = ['engine' => (string) $row['t_engine'], 'collation' => (string) $row['t_collation'], 'columns' => [], 'keys' => [], 'foreign' => []];
        }

        $rows = $db->setQuery(
            'SELECT TABLE_NAME AS t_name, COLUMN_NAME AS c_name, ORDINAL_POSITION AS c_position, COLUMN_TYPE AS c_type, IS_NULLABLE AS c_null, COLUMN_DEFAULT AS c_default,'
            . ' EXTRA AS c_extra, CHARACTER_SET_NAME AS c_charset, COLLATION_NAME AS c_collation, COLUMN_COMMENT AS c_comment FROM information_schema.COLUMNS WHERE ' . $where
            . ' ORDER BY TABLE_NAME, ORDINAL_POSITION',
        )->loadAssocList();

        foreach ($rows as $row) {
            $table = self::unprefixed((string) $row['t_name'], $prefix);

            if (isset($tables[$table])) {
                $tables[$table]['columns'][(string) $row['c_name']] = [
                    'position' => (int) $row['c_position'],
                    'type' => (string) $row['c_type'],
                    'nullable' => (string) $row['c_null'],
                    'default' => $row['c_default'] === null ? null : (string) $row['c_default'],
                    'extra' => (string) $row['c_extra'],
                    'charset' => $row['c_charset'] === null ? null : (string) $row['c_charset'],
                    'collation' => $row['c_collation'] === null ? null : (string) $row['c_collation'],
                    'comment' => (string) $row['c_comment'],
                ];
            }
        }

        foreach ($tables as $table => $structure) {
            if ($structure['columns'] === [] || preg_match('~_[a-z]{2,3}_[a-z]{2,4}$~', $table) !== 1) {
                continue;
            }

            $longest = $db->setQuery('SELECT ' . implode(', ', array_map(
                static fn (string $column): string => 'COALESCE(MAX(CHAR_LENGTH(' . $db->quoteName($column) . ')), 0) AS ' . $db->quoteName($column),
                array_keys($structure['columns']),
            )) . ' FROM ' . $db->quoteName($table))->loadAssoc() ?: [];
            $tables[$table]['filled'] = array_keys(array_filter($longest, static fn ($length): bool => (int) $length > 0));
        }

        $rows = $db->setQuery(
            'SELECT TABLE_NAME AS t_name, INDEX_NAME AS k_name, NON_UNIQUE AS k_non_unique, COLUMN_NAME AS k_column, SUB_PART AS k_part, INDEX_TYPE AS k_type'
            . ' FROM information_schema.STATISTICS WHERE ' . $where . ' ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX',
        )->loadAssocList();

        foreach ($rows as $row) {
            $table = self::unprefixed((string) $row['t_name'], $prefix);

            if (!isset($tables[$table])) {
                continue;
            }

            $key = (string) $row['k_name'];
            $tables[$table]['keys'][$key] ??= ['unique' => (int) $row['k_non_unique'] === 0, 'type' => (string) $row['k_type'], 'columns' => []];
            $tables[$table]['keys'][$key]['columns'][] = (string) $row['k_column'] . ($row['k_part'] === null ? '' : '(' . (int) $row['k_part'] . ')');
        }

        $rows = $db->setQuery(
            'SELECT TABLE_NAME AS t_name, CONSTRAINT_NAME AS f_name, COLUMN_NAME AS f_column, REFERENCED_TABLE_NAME AS f_table, REFERENCED_COLUMN_NAME AS f_target'
            . ' FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_NAME IS NOT NULL AND ' . $where . ' ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION',
        )->loadAssocList();

        foreach ($rows as $row) {
            $table = self::unprefixed((string) $row['t_name'], $prefix);

            if (isset($tables[$table])) {
                $name = self::unprefixed((string) $row['f_name'], $prefix);
                $tables[$table]['foreign'][$name] = trim(($tables[$table]['foreign'][$name] ?? '') . ' ' . $row['f_column'] . ' > ' . self::unprefixed((string) $row['f_table'], $prefix) . '.' . $row['f_target']);
            }
        }

        ksort($tables);

        return $tables;
    }

    /**
     * The package's extension rows, keyed type|element|folder|client, and the rows of the plugins the release removes.
     *
     * @param DatabaseInterface $db The site's database.
     * @param array{plugins: list<array{string, string}>, modules: list<array{string, int}>, libraries: list<array{string, string}>} $package The package.
     * @param array<string, string[]> $removedPlugins The plugins the release uninstalls, group => elements.
     *
     * @return array{rows: array<string, array<string, mixed>>, removed: string[]}
     */
    public static function extensions(DatabaseInterface $db, array $package, array $removedPlugins): array
    {
        $wanted = ['component|com_alfa||0' => true];

        foreach ($package['plugins'] as [$group, $element]) {
            $wanted['plugin|' . $element . '|' . $group . '|0'] = true;
        }

        foreach ($package['modules'] as [$element, $client]) {
            $wanted['module|' . $element . '||' . $client] = true;
        }

        foreach ($package['libraries'] as [, $name]) {
            $wanted['library|' . $name . '||0'] = true;
        }

        $removed = [];

        foreach ($removedPlugins as $group => $elements) {
            foreach ($elements as $element) {
                $removed['plugin|' . $element . '|' . $group . '|0'] = true;
            }
        }

        $rows = $db->setQuery(
            'SELECT ' . implode(', ', $db->quoteName(['type', 'element', 'folder', 'client_id', 'enabled', 'protected', 'locked', 'access', 'manifest_cache', 'params']))
            . ' FROM ' . $db->quoteName('#__extensions') . ' WHERE ' . $db->quoteName('type') . ' IN (' . implode(', ', array_map([$db, 'quote'], ['component', 'plugin', 'module', 'library'])) . ')',
        )->loadAssocList();
        $out = ['rows' => [], 'removed' => []];

        foreach ($rows as $row) {
            $key = $row['type'] . '|' . $row['element'] . '|' . ($row['type'] === 'plugin' ? $row['folder'] : '') . '|' . (int) $row['client_id'];

            if (isset($removed[$key])) {
                $out['removed'][] = $key;
            }

            if (!isset($wanted[$key])) {
                continue;
            }

            $manifest = json_decode((string) $row['manifest_cache'], true);
            $out['rows'][$key] = [
                'type' => (string) $row['type'],
                'element' => (string) $row['element'],
                'folder' => (string) $row['folder'],
                'client_id' => (int) $row['client_id'],
                'protected' => (int) $row['protected'],
                'locked' => (int) $row['locked'],
                'enabled' => (int) $row['enabled'],
                'access' => (int) $row['access'],
                'version' => \is_array($manifest) ? (string) ($manifest['version'] ?? '') : '',
                'params' => self::hashedKeys(json: (string) $row['params']),
            ];
        }

        ksort($out['rows']);
        sort($out['removed']);

        return $out;
    }

    /**
     * The top-level keys of a stored JSON object, each with the hash of its value, so values are compared and never
     * kept.
     *
     * @param string $json The stored parameters.
     *
     * @return array<string, string>
     */
    public static function hashedKeys(string $json): array
    {
        $values = json_decode($json === '' ? '{}' : $json, true);
        $out = [];

        foreach (\is_array($values) ? $values : [] as $key => $value) {
            $out[(string) $key] = md5((string) json_encode($value));
        }

        ksort($out);

        return $out;
    }

    /**
     * Com_alfa's schema version as Joomla records it.
     *
     * @param DatabaseInterface $db The site's database.
     */
    private static function schemaVersion(DatabaseInterface $db): string
    {
        return (string) $db->setQuery(
            'SELECT s.version_id FROM #__schemas AS s INNER JOIN #__extensions AS e ON e.extension_id = s.extension_id'
            . ' WHERE e.type = ' . $db->quote('component') . ' AND e.element = ' . $db->quote('com_alfa'),
        )->loadResult();
    }

    /**
     * The rows of the seeded tables: each by its key, its columns but the key, the site's own columns and the ones
     * left out of the table's comparison, each as the hash of its value.
     *
     * @param DatabaseInterface $db The site's database.
     * @param array<string, array{columns: array<string, mixed>, keys: array<string, array<string, mixed>>}> $schema The site's tables.
     * @param string[] $seeded The seeded tables, with #__.
     *
     * @return array<string, array<string, array<string, string>>>
     */
    private static function seededRows(DatabaseInterface $db, array $schema, array $seeded): array
    {
        $out = [];

        foreach ($seeded as $table) {
            if (!isset($schema[$table])) {
                continue;
            }

            $key = self::SEEDED_MATCH[$table]['key'] ?? array_map(static fn (string $column): string => preg_replace('~\(\d+\)$~', '', $column) ?? $column, $schema[$table]['keys']['PRIMARY']['columns'] ?? []);

            if ($key === []) {
                continue;
            }

            $skip = array_merge($key, self::SITE_COLUMNS, self::SEEDED_MATCH[$table]['skip'] ?? []);
            $rows = [];

            foreach ($db->setQuery('SELECT * FROM ' . $db->quoteName($table))->loadAssocList() as $row) {
                $values = array_map(static fn (string $column): string => (string) ($row[$column] ?? ''), $key);

                if (\in_array('', $values, true)) {
                    continue;
                }

                $hashed = [];

                foreach ($row as $column => $value) {
                    if (!\in_array((string) $column, $skip, true)) {
                        $hashed[(string) $column] = $value === null ? 'NULL' : md5((string) $value);
                    }
                }

                ksort($hashed);
                $rows[implode('|', $values)] = $hashed;
            }

            ksort($rows);
            $out[$table] = $rows;
        }

        return $out;
    }

    /**
     * The table suffix of every content language of the site, published or not, and of en-GB, whose language tables
     * the install SQL makes: a table named after a base table of the package and one of them is that base's language
     * table, the language tables' own mechanism makes it, and it is the package's.
     *
     * @param DatabaseInterface $db The site's database.
     *
     * @return string[]
     */
    private static function languageSuffixes(DatabaseInterface $db): array
    {
        $suffixes = ['en_gb'];

        foreach ($db->setQuery('SELECT lang_code FROM #__languages')->loadColumn() ?: [] as $tag) {
            $suffixes[] = strtolower(str_replace('-', '_', (string) $tag));
        }

        $suffixes = array_values(array_unique($suffixes));
        sort($suffixes);

        return $suffixes;
    }

    /**
     * The uids of the component's guided tours.
     *
     * @param DatabaseInterface $db The site's database.
     *
     * @return string[]
     */
    private static function tours(DatabaseInterface $db): array
    {
        $uids = array_map('strval', $db->setQuery(
            'SELECT uid FROM #__guidedtours WHERE uid LIKE ' . $db->quote('com\_alfa.%'),
        )->loadColumn() ?: []);
        sort($uids);

        return $uids;
    }

    /**
     * Run one suite from the site's root and keep what decides it: its exit code, its last line and the labels of its
     * failures, and beside each failure what it got and wanted (the got and want lines the suite printed under it, so a
     * report says why without another run), cleaned of the site's secrets. It runs and is read as every suite run is
     * ({@see SuiteRun}).
     *
     * @param string $root The site's root.
     * @param string $suite The suite, relative to the tests folder.
     * @param string $php The PHP binary.
     * @param \Closure $scrub The site's cleaner ({@see self::scrubber()}).
     * @param ?string $notFresh Why the site is not one the relay laid fresh for the run (DisposableSite::refusal()), or
     *                          null when it is: a suite that ends skipped with these words refused for that reason
     *                          ('not laid fresh', with its line).
     *
     * @return array{state: string, code?: int, last?: string, fails?: string[], said?: string}
     */
    public static function runSuite(string $root, string $suite, string $php, \Closure $scrub, ?string $notFresh = null): array
    {
        $file = $root . '/administrator/components/com_alfa/tests/' . $suite;

        if (!is_file($file)) {
            return ['state' => 'absent'];
        }

        $run = SuiteRun::run(command: [$php, $file], cwd: $root);

        if (!$run['started']) {
            return ['state' => 'not started'];
        }

        $verdict = SuiteRun::verdict(code: $run['code'], output: $run['output'], timedOut: $run['timedOut']);

        if ($notFresh !== null && !$run['timedOut'] && $run['code'] === 2) {
            foreach (preg_split('~\r\n|\r|\n~', $run['output']) ?: [] as $line) {
                if (str_contains($line, $notFresh)) {
                    return ['state' => 'not laid fresh', 'said' => mb_substr($scrub(trim($line)), 0, 400)];
                }
            }
        }

        $lines = preg_split('~\r\n|\r|\n~', $run['output']) ?: [];
        $why = [];

        foreach ($lines as $at => $line) {
            if (preg_match('~^\s*FAIL\s+~', $line) !== 1) {
                continue;
            }

            $said = [];

            for ($next = $at + 1; isset($lines[$next]) && \count($said) < 2 && preg_match('~^\s*(got|want)\s~', $lines[$next]) === 1; $next++) {
                $said[] = mb_substr($scrub(trim($lines[$next])), 0, 600);
            }

            $why[] = $said;
        }

        return [
            'state' => $run['timedOut'] ? 'timed out' : 'run',
            'code' => $run['code'],
            'last' => mb_substr($scrub($verdict['last']), 0, 200),
            'fails' => array_map(static fn (string $label): string => mb_substr($scrub($label), 0, 200), $verdict['fails']),
            'why' => $why,
        ];
    }

    /**
     * A cleaner of a site's text: its database's secrets and name become [hidden], its root <site> and its table
     * prefix before a table's name #__.
     *
     * @param string[] $secrets The words never to print.
     * @param string $prefix The table prefix.
     * @param string $root The site's root.
     */
    public static function scrubber(array $secrets, string $prefix, string $root): \Closure
    {
        $pairs = [];

        foreach ($secrets as $secret) {
            if (\strlen($secret) >= 3) {
                $pairs[$secret] = '[hidden]';
            }
        }

        $pairs[$root] = '<site>';

        return static function (string $text) use ($pairs, $prefix): string {
            $text = strtr($text, $pairs);

            return $prefix === '' ? $text : (preg_replace('~(?<![A-Za-z0-9_])' . preg_quote($prefix, '~') . '(?=[a-z])~', '#__', $text) ?? $text);
        };
    }

    // Two sites

    /**
     * Judge the updated site against the clean one.
     *
     * @param array<string, mixed> $clean The clean site's snapshot.
     * @param array<string, mixed> $updated The updated site's snapshot.
     * @param array<string, mixed>|null $before The updated site's snapshot taken before the update, if any.
     *
     * @return list<array{area: string, kind: string, label: string, items: string[]}> Each finding: ok, fail, user (the
     *         site's own, named and kept), note, or design (a suite not compared by design, named with the reason
     *         under that heading).
     */
    public static function judge(array $clean, array $updated, ?array $before = null): array
    {
        $found = [];
        $add = static function (string $area, string $kind, string $label, array $items = []) use (&$found): void {
            $found[] = ['area' => $area, 'kind' => $kind, 'label' => $label, 'items' => array_values(array_map('strval', $items))];
        };

        foreach (['clean' => $clean, 'updated' => $updated] as $site => $snapshot) {
            if (isset($snapshot['error'])) {
                $add('site', 'fail', 'the ' . $site . ' site could not be read in full: ' . $snapshot['error']);
            }
        }

        if (($clean['package']['version'] ?? '') !== ($updated['package']['version'] ?? '')) {
            $add('site', 'fail', 'the two sites hold different releases', ['clean ' . ($clean['package']['version'] ?? '?'), 'updated ' . ($updated['package']['version'] ?? '?')]);
        }

        self::judgeFiles(clean: $clean, updated: $updated, before: $before, add: $add);

        if (isset($clean['schema'], $updated['schema'])) {
            self::judgeExtensions(clean: $clean, updated: $updated, add: $add);
            self::judgeTables(clean: $clean, updated: $updated, add: $add);
            self::judgeSettings(clean: $clean, updated: $updated, before: $before, add: $add);
        } else {
            foreach (['extensions', 'database', 'settings'] as $area) {
                $add($area, 'fail', 'not compared: the database of ' . (isset($clean['schema']) ? 'the updated site' : (isset($updated['schema']) ? 'the clean site' : 'both sites')) . ' was not read');
            }
        }

        self::judgeBehaviour(clean: $clean, updated: $updated, add: $add);

        return $found;
    }

    /**
     * The files: the same set and content, what a release removes gone, the site's own named and kept.
     *
     * @param array<string, mixed> $clean The clean site's snapshot.
     * @param array<string, mixed> $updated The updated site's snapshot.
     * @param array<string, mixed>|null $before The updated site's snapshot before the update.
     * @param \Closure $add The finding's writer.
     */
    private static function judgeFiles(array $clean, array $updated, ?array $before, \Closure $add): void
    {
        $c = (array) ($clean['files']['app'] ?? []);
        $u = (array) ($updated['files']['app'] ?? []);
        $obsolete = (array) ($updated['lists']['obsoleteFiles'] ?? []);
        $same = array_intersect_assoc($c, $u);
        $changed = array_keys(array_diff_assoc(array_intersect_key($u, $c), $c));
        $missing = array_keys(array_diff_key($c, $u));
        $leftover = [];
        $keptChanged = [];
        $own = [];

        foreach (array_diff_key($u, $c) as $path => $hash) {
            if (isset($obsolete[$path])) {
                if (\in_array($hash, (array) $obsolete[$path], true)) {
                    $leftover[] = $path;
                } else {
                    $keptChanged[] = $path;
                }
            } else {
                $own[] = $path;
            }
        }

        $add('files', $c === [] ? 'fail' : 'ok', \count($same) . ' app files the same on both sites, by content', []);
        $changed === [] || $add('files', 'fail', 'app files whose content differs on the updated site', $changed);
        $missing === [] || $add('files', 'fail', 'app files the clean install lays and the updated site lacks', $missing);
        $leftover === [] ? $add('files', 'ok', 'no obsolete file is left as a copy a release installed (' . \count($obsolete) . ' listed)')
            : $add('files', 'fail', 'obsolete files left as a copy a release installed: the update should have removed them', $leftover);
        $onClean = array_keys(array_intersect_key($c, $obsolete));
        $onClean === [] || $add('files', 'fail', 'obsolete files on the clean site: a clean install lays a file the installer lists as obsolete', $onClean);
        $keptChanged === [] || $add('files', 'user', 'obsolete files whose content the site changed: kept by design', $keptChanged);
        $own === [] || $add('files', 'user', 'files in the app\'s folders that no release installs: the site\'s own, kept', $own);

        $onClean = array_keys((array) ($clean['files']['obsoleteFolders'] ?? []));
        $onClean === [] || $add('files', 'fail', 'obsolete folders on the clean site: a clean install lays a folder the installer lists as obsolete', $onClean);
        $empty = array_keys(array_filter((array) ($updated['files']['obsoleteFolders'] ?? [])));
        $held = array_keys(array_diff_key((array) ($updated['files']['obsoleteFolders'] ?? []), array_flip($empty)));
        $empty === [] || $add('files', 'fail', 'obsolete folders left empty on the updated site', $empty);
        $held === [] || $add('files', 'user', 'obsolete folders on the updated site that still hold files of the site\'s own', $held);

        foreach (['clean' => $clean, 'updated' => $updated] as $site => $snapshot) {
            $plugins = (array) ($snapshot['files']['removedPluginFolders'] ?? []);
            $plugins === [] || $add('files', 'fail', 'folders of plugins the release uninstalls, on the ' . $site . ' site', $plugins);
        }

        $overrides = \count((array) ($updated['files']['overrides'] ?? []));
        $add('files', 'note', $overrides . ' template override files of the app\'s parts on the updated site, ' . \count((array) ($clean['files']['overrides'] ?? [])) . ' on the clean one');

        if ($before === null) {
            return;
        }

        // The site's own before the update: its overrides, and every file of the app's folders that this release does
        // not lay and the installer does not remove (a copy a release installed of a listed file).
        $kept = (array) ($before['files']['overrides'] ?? []);

        foreach (array_diff_key((array) ($before['files']['app'] ?? []), $c) as $path => $hash) {
            if (!isset($obsolete[$path]) || !\in_array($hash, (array) $obsolete[$path], true)) {
                $kept[$path] = $hash;
            }
        }

        $now = (array) ($updated['files']['overrides'] ?? []) + $u;
        $touched = array_keys(array_diff_assoc($kept, array_intersect_key($now, $kept)) + array_diff_key($kept, $now));
        sort($touched);
        $touched === [] ? $add('files', 'ok', \count($kept) . ' files of the site\'s own (overrides and files in the app\'s folders) as they were before the update')
            : $add('files', 'fail', 'files of the site\'s own the update changed or removed', $touched);
    }

    /**
     * The extensions: each row and version, com_alfa's schema, no removed plugin left.
     *
     * @param array<string, mixed> $clean The clean site's snapshot.
     * @param array<string, mixed> $updated The updated site's snapshot.
     * @param \Closure $add The finding's writer.
     */
    private static function judgeExtensions(array $clean, array $updated, \Closure $add): void
    {
        $c = (array) ($clean['extensions']['rows'] ?? []);
        $u = (array) ($updated['extensions']['rows'] ?? []);
        $differ = [];
        $switches = [];

        foreach (array_keys($c + $u) as $key) {
            if (!isset($c[$key], $u[$key])) {
                $differ[] = $key . ': only on the ' . (isset($c[$key]) ? 'clean' : 'updated') . ' site';

                continue;
            }

            foreach (['type', 'element', 'folder', 'client_id', 'protected', 'locked', 'version'] as $field) {
                if ($c[$key][$field] !== $u[$key][$field]) {
                    $differ[] = $key . ': ' . $field . ' ' . json_encode($c[$key][$field]) . ' clean, ' . json_encode($u[$key][$field]) . ' updated';
                }
            }

            foreach (['enabled', 'access'] as $field) {
                if ($c[$key][$field] !== $u[$key][$field]) {
                    $switches[] = $key . ': ' . $field . ' ' . $c[$key][$field] . ' clean, ' . $u[$key][$field] . ' updated';
                }
            }
        }

        $differ === [] ? $add('extensions', $c === [] ? 'fail' : 'ok', \count($c) . ' extensions of the package with the same row and version')
            : $add('extensions', 'fail', 'extension rows that differ', $differ);
        $switches === [] || $add('extensions', 'user', 'switches the site set (an update keeps a plugin\'s switch and access)', $switches);
        $schema = [(string) ($clean['schemaVersion'] ?? ''), (string) ($updated['schemaVersion'] ?? '')];
        $schema[0] !== '' && $schema[0] === $schema[1] ? $add('extensions', 'ok', 'com_alfa\'s schema version is ' . $schema[0] . ' on both sites')
            : $add('extensions', 'fail', 'com_alfa\'s schema version differs', ['clean ' . $schema[0], 'updated ' . $schema[1]]);

        foreach (['clean' => $clean, 'updated' => $updated] as $site => $snapshot) {
            $removed = (array) ($snapshot['extensions']['removed'] ?? []);
            $removed === [] || $add('extensions', 'fail', 'plugins the release uninstalls, still registered on the ' . $site . ' site', $removed);
        }
    }

    /**
     * The tables: every table the package installs with the same structure, none the release drops left.
     *
     * @param array<string, mixed> $clean The clean site's snapshot.
     * @param array<string, mixed> $updated The updated site's snapshot.
     * @param \Closure $add The finding's writer.
     */
    private static function judgeTables(array $clean, array $updated, \Closure $add): void
    {
        $c = (array) ($clean['schema'] ?? []);
        $u = (array) ($updated['schema'] ?? []);
        $installs = array_flip((array) ($updated['installTables'] ?? []));
        $suffixes = array_flip(['en_gb', ...(array) ($clean['languages'] ?? []), ...(array) ($updated['languages'] ?? [])]);
        $removed = array_flip((array) ($updated['lists']['removedTables'] ?? []));
        $same = 0;
        $differ = [];
        $notes = [];
        $languages = [];
        $foreign = [];
        $left = [];
        $missing = [];
        $kept = [];

        foreach (array_keys($c + $u) as $table) {
            if (isset($removed[$table])) {
                $left[] = $table . (isset($u[$table]) ? ' (updated site)' : '') . (isset($c[$table]) ? ' (clean site)' : '');

                continue;
            }

            if ($table === '#__alfa_items_price_index_prev' && !isset($c[$table])) {
                $notes[] = $table . ': the previous price index, kept on the updated site until its rebuild switches';

                continue;
            }

            // A language table of a base table the package installs, the install SQL's en-GB ones aside: the language
            // tables' own mechanism makes it, on both sites alike.
            $language = !isset($installs[$table]) && preg_match('~^(.+)_([a-z]{2,3}_[a-z]{2,4})$~', $table, $match) === 1
                && isset($installs[$match[1]], $suffixes[$match[2]]);

            if (!isset($installs[$table]) && !$language) {
                $foreign[] = $table . (isset($c[$table], $u[$table]) ? '' : ' (only on the ' . (isset($c[$table]) ? 'clean' : 'updated') . ' site)');

                continue;
            }

            if (!isset($c[$table], $u[$table])) {
                if ($language) {
                    $languages[] = $table . ' (only on the ' . (isset($c[$table]) ? 'clean' : 'updated') . ' site)';
                } else {
                    $missing[] = $table . ' (only on the ' . (isset($c[$table]) ? 'clean' : 'updated') . ' site)';
                }

                continue;
            }

            [$errors, $remarks, $held] = self::tableDifferences(table: $table, clean: $c[$table], updated: $u[$table], language: $language);

            if ($errors === []) {
                $same++;
            }

            $differ = array_merge($differ, $errors);
            $notes = array_merge($notes, $remarks);
            $kept = array_merge($kept, $held);
        }

        foreach (array_keys($installs) as $table) {
            if (!isset($c[$table]) && !isset($u[$table])) {
                $missing[] = $table . ' (on neither site)';
            }
        }

        sort($languages);
        sort($foreign);
        $add('database', $same === 0 ? 'fail' : 'ok', $same . ' tables of the package with the same structure on both sites');
        $missing === [] || $add('database', 'fail', 'tables the package installs that a site lacks', $missing);
        $differ === [] || $add('database', 'fail', 'structure that differs (clean, then updated)', $differ);
        $kept === [] || $add('database', 'user', 'language columns the release no longer makes, kept by the update because they hold the shop\'s values (named in its maintenance log)', $kept);
        $left === [] ? $add('database', 'ok', 'no table the release drops is left (' . \count($removed) . ' listed)')
            : $add('database', 'fail', 'tables the release drops, still there', $left);
        $languages === [] || $add('database', 'note', 'tables of a language one site has and the other has not', $languages);
        $foreign === [] || $add('database', 'user', 'Alfa tables no part of the package installs: another extension\'s, not compared', $foreign);
        $notes === [] || $add('database', 'note', 'column order and comments, and transitional tables (not counted)', $notes);
    }

    /**
     * How one table differs: the failures (engine, collation, columns, keys, foreign keys), the notes (the order of the
     * columns, their comments) and, of a language table, the columns only the updated site has that hold a value: the
     * language sync keeps such a column rather than lose the shop's values, and drops an empty one, so an empty one
     * fails. The customers' details compare only id and id_user.
     *
     * @param string $table The table, with #__.
     * @param array<string, mixed> $clean The clean site's table.
     * @param array<string, mixed> $updated The updated site's table.
     * @param bool $language Whether it is a language table of a base the package installs.
     *
     * @return array{string[], string[], string[]}
     */
    private static function tableDifferences(string $table, array $clean, array $updated, bool $language = false): array
    {
        $errors = [];
        $notes = [];
        $kept = [];

        foreach (['engine', 'collation'] as $field) {
            if ($clean[$field] !== $updated[$field]) {
                $errors[] = $table . ': ' . $field . ' ' . $clean[$field] . ', ' . $updated[$field];
            }
        }

        $cColumns = (array) $clean['columns'];
        $uColumns = (array) $updated['columns'];

        if ($table === '#__alfa_user_info') {
            $cColumns = array_intersect_key($cColumns, ['id' => 1, 'id_user' => 1]);
            $uColumns = array_intersect_key($uColumns, ['id' => 1, 'id_user' => 1]);
        }

        foreach (array_keys($cColumns + $uColumns) as $column) {
            if ($language && !isset($cColumns[$column]) && \in_array($column, (array) ($updated['filled'] ?? []), true)) {
                $kept[] = $table . '.' . $column;

                continue;
            }

            if (!isset($cColumns[$column], $uColumns[$column])) {
                $errors[] = $table . '.' . $column . ': only on the ' . (isset($cColumns[$column]) ? 'clean' : 'updated') . ' site' . ($language && !isset($cColumns[$column]) ? ', holding no value' : '');

                continue;
            }

            foreach (['type', 'nullable', 'default', 'extra', 'charset', 'collation'] as $field) {
                if ($cColumns[$column][$field] !== $uColumns[$column][$field]) {
                    $errors[] = $table . '.' . $column . ': ' . $field . ' ' . json_encode($cColumns[$column][$field]) . ', ' . json_encode($uColumns[$column][$field]);
                }
            }

            if ($cColumns[$column]['comment'] !== $uColumns[$column]['comment']) {
                $notes[] = $table . '.' . $column . ': its comment differs';
            }
        }

        $order = static fn (array $columns, array $common): array => array_values(array_filter(array_keys($columns), static fn ($name): bool => isset($common[$name])));
        $common = array_intersect_key($cColumns, $uColumns);

        if ($order($cColumns, $common) !== $order($uColumns, $common)) {
            $notes[] = $table . ': its columns stand in another order';
        }

        if ($table !== '#__alfa_user_info') {
            foreach (['keys' => 'key', 'foreign' => 'foreign key'] as $part => $word) {
                foreach (array_keys((array) $clean[$part] + (array) $updated[$part]) as $name) {
                    $a = $clean[$part][$name] ?? null;
                    $b = $updated[$part][$name] ?? null;

                    if ($a !== $b) {
                        $errors[] = $table . ' ' . $word . ' ' . $name . ': ' . json_encode($a) . ', ' . json_encode($b);
                    }
                }
            }
        }

        return [$errors, $notes, $kept];
    }

    /**
     * The settings: the parameters' keys, the seeded rows, the tours.
     *
     * The Options of the component are the update's to complete: it adds every default the shop's Options lack, so a
     * default the updated site lacks, or a setting the release no longer has, fails. A module's or a plugin's row is
     * not: Joomla writes its settings at its first install only and an update adds none, so the two sites hold the
     * settings of the release each was first installed from. Joomla never reads a module's row (each copy of the module
     * holds its own settings), and a setting a module or a plugin does not hold behaves as its default, which
     * scripts/settings-defaults/settings-defaults-gate.php proves for every setting of the package; those differences
     * are named, not failed. A plugin's value the site changed is the site's own.
     *
     * A seeded row the updated site lacks is judged against the site before the update, where its snapshot is given:
     * a row it held then, the update removed (a failure); a row it lacked then too, that the release it held then
     * already seeded at install, is the site's own (the shop deleted it, or the site was made without it: an update
     * neither removes nor recreates it); a row this release seeds new, the update did not add (a failure). Without the
     * snapshot before, or for a table whose rows the install SQL does not give by their key, a missing row fails.
     *
     * @param array<string, mixed> $clean The clean site's snapshot.
     * @param array<string, mixed> $updated The updated site's snapshot.
     * @param array<string, mixed>|null $before The updated site's snapshot before the update.
     * @param \Closure $add The finding's writer.
     */
    private static function judgeSettings(array $clean, array $updated, ?array $before, \Closure $add): void
    {
        $c = (array) ($clean['extensions']['rows'] ?? []);
        $u = (array) ($updated['extensions']['rows'] ?? []);
        $lacking = [];
        $extra = [];
        $own = [];
        $kept = [];
        $same = 0;

        foreach (array_keys(array_intersect_key($c, $u)) as $key) {
            $cp = (array) $c[$key]['params'];
            $up = (array) $u[$key]['params'];
            $component = $c[$key]['type'] === 'component';
            $same += \count(array_intersect_assoc($cp, $up));

            foreach (array_keys(array_diff_key($cp, $up)) as $name) {
                $component ? $lacking[] = $key . ': ' . $name : $kept[] = $key . ': ' . $name . ' (only on the clean site)';
            }

            foreach (array_keys(array_diff_key($up, $cp)) as $name) {
                $component ? $extra[] = $key . ': ' . $name : $kept[] = $key . ': ' . $name . ' (only on the updated site)';
            }

            foreach (array_keys(array_diff_assoc(array_intersect_key($up, $cp), $cp)) as $name) {
                $c[$key]['type'] === 'module' ? $kept[] = $key . ': ' . $name . ' (another value)' : $own[] = $key . ': ' . $name;
            }
        }

        $add('settings', 'ok', $same . ' settings of the package\'s extensions with the same value on both sites');
        $lacking === [] || $add('settings', 'fail', 'default Options the updated site lacks', $lacking);
        $extra === [] || $add('settings', 'fail', 'Options the release no longer has, still stored on the updated site', $extra);
        $own === [] || $add('settings', 'user', 'settings whose value the site changed (values not shown)', $own);
        $kept === [] || $add('settings', 'note', 'settings of a module\'s or a plugin\'s row from the release each site was first installed from (Joomla writes them at the first install only; one a site does not hold behaves as its default, as the settings defaults gate proves)', $kept);

        $cRows = (array) ($clean['seeded'] ?? []);
        $uRows = (array) ($updated['seeded'] ?? []);
        $missing = [];
        $removed = [];
        $notAdded = [];
        $lackedBefore = [];
        $removedByShop = [];
        $edited = [];
        $added = [];
        $same = 0;

        foreach ((array) ($updated['seededTables'] ?? []) as $table) {
            if (!isset($cRows[$table], $uRows[$table])) {
                continue;
            }

            foreach ($cRows[$table] as $key => $columns) {
                if (!isset($uRows[$table][$key])) {
                    $earlier = isset($before['seeded'][$table]) && !isset(self::SEEDED_MATCH[$table]) ? ($before['installSeeds'][$table] ?? null) : null;

                    if (\in_array($table, self::SHOP_DELETES, true)) {
                        $removedByShop[] = $table . ' ' . $key;
                    } elseif (isset($before['seeded'][$table][$key])) {
                        $removed[] = $table . ' ' . $key;
                    } elseif ($earlier === null) {
                        $missing[] = $table . ' ' . $key;
                    } elseif (\in_array((string) $key, $earlier, true)) {
                        $lackedBefore[] = $table . ' ' . $key;
                    } else {
                        $notAdded[] = $table . ' ' . $key;
                    }

                    continue;
                }

                if (\in_array($table, self::APP_ROWS, true)) {
                    $same++;

                    continue;
                }

                $changed = array_keys(array_diff_assoc((array) $columns, (array) $uRows[$table][$key]) + array_diff_key((array) $uRows[$table][$key], (array) $columns));
                if ($changed === []) {
                    $same++;
                } else {
                    $edited[] = $table . ' ' . $key . ': ' . implode(', ', $changed);
                }
            }

            $more = \count(array_diff_key($uRows[$table], $cRows[$table]));

            if ($more > 0) {
                $added[] = $table . ': ' . $more . ' rows';
            }
        }

        $add('settings', 'ok', $same . ' seeded rows the same on both sites');
        $missing === [] || $add('settings', 'fail', 'rows the installer seeds that the updated site lacks: the update did not add them, or the shop deleted them', $missing);
        $removed === [] || $add('settings', 'fail', 'seeded rows the site held before the update and lacks after it: the update removed them', $removed);
        $notAdded === [] || $add('settings', 'fail', 'rows this release seeds new that the updated site lacks: the update did not add them', $notAdded);
        $lackedBefore === [] || $add('settings', 'user', 'seeded rows the site lacked before the update too, which the release it held then already seeded: the shop deleted them or the site was made without them, and an update neither removes nor recreates them', $lackedBefore);
        $removedByShop === [] || $add('settings', 'user', 'seeded rows the shop deleted (its checkout fields, its locations)', $removedByShop);
        $edited === [] || $add('settings', 'user', 'seeded rows the shop edited, by their columns (values not shown)', $edited);
        $added === [] || $add('settings', 'user', 'rows the shop added to seeded tables', $added);

        $cTours = (array) ($clean['tours'] ?? []);
        $uTours = (array) ($updated['tours'] ?? []);
        $tours = array_merge(
            array_map(static fn (string $uid): string => $uid . ': only on the clean site', array_diff($cTours, $uTours)),
            array_map(static fn (string $uid): string => $uid . ': only on the updated site', array_diff($uTours, $cTours)),
        );
        $tours === [] ? $add('settings', $cTours === [] ? 'fail' : 'ok', \count($cTours) . ' guided tours, the same on both sites')
            : $add('settings', 'fail', 'guided tours that differ', $tours);
    }

    /**
     * The behaviour: each suite's result the same on both sites.
     *
     * @param array<string, mixed> $clean The clean site's snapshot.
     * @param array<string, mixed> $updated The updated site's snapshot.
     * @param \Closure $add The finding's writer.
     */
    private static function judgeBehaviour(array $clean, array $updated, \Closure $add): void
    {
        $c = (array) ($clean['suites'] ?? []);
        $u = (array) ($updated['suites'] ?? []);

        foreach (array_keys($c + $u) as $suite) {
            $a = (array) ($c[$suite] ?? ['state' => 'absent']);
            $b = (array) ($u[$suite] ?? ['state' => 'absent']);
            $refused = array_filter(['clean' => $a, 'updated' => $b], static fn (array $result): bool => $result['state'] === 'not laid fresh');

            if ($refused !== []) {
                $add('behaviour', 'design', $suite . ': it runs only on a site the relay laid fresh for the run, and the ' . implode(' and the ', array_keys($refused)) . ' site ' . (\count($refused) === 1 ? 'is' : 'are') . ' not', array_map(
                    static fn (string $site, array $result): string => $site . ': ' . $result['said'],
                    array_keys($refused),
                    $refused,
                ));

                continue;
            }

            if ($a['state'] !== 'run' || $b['state'] !== 'run') {
                $add('behaviour', 'note', $suite . ': not compared (environment): ' . $a['state'] . ' on the clean site, ' . $b['state'] . ' on the updated site');

                continue;
            }

            // Each failure with what it got and wanted, when the suite said it.
            $describe = static fn (array $result): array => array_merge(['exit ' . $result['code'] . ', ' . $result['last']], ...array_map(
                static fn (string $label, int $at): array => ['FAIL ' . $label, ...array_map(static fn (string $line): string => '  ' . $line, (array) ($result['why'][$at] ?? []))],
                array_values((array) $result['fails']),
                array_keys(array_values((array) $result['fails'])),
            ));

            if ([$a['code'], $a['last'], $a['fails']] !== [$b['code'], $b['last'], $b['fails']]) {
                $add('behaviour', 'fail', $suite . ': a different result', array_merge(
                    array_map(static fn (string $line): string => 'clean:   ' . $line, $describe($a)),
                    array_map(static fn (string $line): string => 'updated: ' . $line, $describe($b)),
                ));
            } elseif ($a['code'] === 0 && $a['fails'] === []) {
                $add('behaviour', 'ok', $suite . ': the same result, ' . $a['last']);
            } else {
                $add('behaviour', 'note', $suite . ': fails alike on both sites, a failure of the code and not of the install or the update', $describe($a));
            }
        }
    }

    /**
     * The report of a judgement, by area, then what is not compared (the suites not compared by design after it), then
     * the count line.
     *
     * @param list<array{area: string, kind: string, label: string, items: string[]}> $findings The judgement.
     * @param int $shown The most items printed under one finding.
     */
    public static function report(array $findings, int $shown = 60): string
    {
        $marks = ['ok' => 'ok   ', 'fail' => 'FAIL ', 'user' => 'OWN  ', 'note' => 'NOTE '];
        $out = '';
        $area = '';
        $count = ['ok' => 0, 'fail' => 0, 'user' => 0, 'note' => 0];

        $byDesign = array_filter($findings, static fn (array $finding): bool => $finding['kind'] === 'design');

        foreach (array_diff_key($findings, $byDesign) as $finding) {
            if ($finding['area'] !== $area) {
                $area = $finding['area'];
                $out .= strtoupper($area) . "\n";
            }

            $count[$finding['kind']]++;
            $out .= '  ' . $marks[$finding['kind']] . ' ' . $finding['label'] . "\n";

            foreach (\array_slice($finding['items'], 0, $shown) as $item) {
                $out .= '          ' . $item . "\n";
            }

            if (\count($finding['items']) > $shown) {
                $out .= '          and ' . (\count($finding['items']) - $shown) . " more\n";
            }
        }

        $out .= "NOT COMPARED, BY DESIGN\n";

        foreach (self::NOT_COMPARED as $line) {
            $out .= '  - ' . $line . "\n";
        }

        foreach ($byDesign as $finding) {
            $out .= '  - ' . $finding['label'] . "\n";

            foreach ($finding['items'] as $item) {
                $out .= '          ' . $item . "\n";
            }
        }

        return $out . "\nclean against update: {$count['ok']} passed, {$count['fail']} failed; {$count['user']} the site's own (named, kept); {$count['note']} notes\n";
    }
}
