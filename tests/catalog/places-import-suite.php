<?php

/**
 * THE COUNTRIES AND REGIONS LIST IS APPLIED KEEPING EVERY ID AND EVERYTHING THE SHOP WROTE.
 *
 * PlaceImport applies a release of the list (PlaceDataset) to the shop's places: it links a row by its codes, never by
 * its name, gives it the list's names where they are still the list's, adds what the shop lacks unpublished, marks
 * what the list dropped as retired, and never deletes, moves, publishes or hides a place or touches one the shop made.
 * Load regions brings a country's regions, from the package for a country it carries whole and downloaded once for
 * another, taking only the exact file the manifest names.
 *
 *   [PI0] the package's own list reads: its version, 250 countries, Greece and Cyprus carried whole, every file what
 *         the manifest says; a package file changed after the build is refused.
 *   [PI1] ★ a country still named as the list names it keeps its id and its state and gets the list's key and its
 *         names in every content language.
 *   [PI2] ★ a country the shop renamed is linked by its code and keeps the shop's name in every language; what the list
 *         gave it is recorded.
 *   [PI3] ★ a country the shop lacks is added unpublished, with the list's codes and names; one the list carried before
 *         the version the shop applied is not added again (a place staff deleted stays deleted).
 *   [PI4] ★ a code two countries of the shop hold links neither and adds no third; the import names them.
 *   [PI5] ★ a place the shop made (no code of the list) is not touched.
 *   [PI6] ★ a region the package carries is linked by its code inside its country, its state and parent kept; one the
 *         shop lacks is added unpublished under it.
 *   [PI7] ★ a later release: a name the list changed follows the list where the shop never changed it, and stays where
 *         the shop did; a code the list changed follows the list.
 *   [PI8] ★ a place the list no longer has is marked retired, kept with its names, state and parent; the release that
 *         has it again clears the mark.
 *   [PI9] ★ a row an earlier installation wrote for a place that is no country of the list, still exactly as written
 *         (its id, two letters and name), is a place the list dropped: its two letters become its key, it is marked
 *         retired and named so, its names, state and parent kept, never the shop's own; one the shop renamed stays the
 *         shop's own; a code of the list is never taken; later releases keep it retired.
 *   [PL1] ★ loading a country's regions downloads its file once, links the shop's own region by its code (keeping its
 *         name), adds the others unpublished under their parents; loading again adds nothing.
 *   [PL2] ★ a download that fails, that brings another file or that finds no file on the CDN (404) changes nothing and
 *         says which: no answer or a 5xx is a CDN that could not be reached, a 4xx a file not on it.
 *   [PL3] a country the package carries whole loads without a download; a region is not a country to load.
 *   [PN1] ★ a content language's names: written where the list's text is still there, never over the shop's.
 *   [T1]  every table holds exactly the rows it held, read on a second connection, but those the shop writes on its
 *         own meanwhile (harness BackgroundTables).
 *
 * Fixtures: places of this run's own with the codes ISO keeps for users (QU to QZ), a list of the suite's own written
 * the way the build writes the package part, in a folder of the system's temporary directory removed at the end, its
 * downloads answered by the suite. Everything is written inside the fixture transaction and rolled back; the list's
 * meta rows and every real place the suite's list does not name (marked retired inside the transaction) roll back
 * with it.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/places-import-suite.php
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

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceDataset;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceDataUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceImport;
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($conf->get('dbtype'), [
    'host' => $conf->get('host'), 'user' => $conf->get('user'), 'password' => $conf->get('password'),
    'database' => $conf->get('db'), 'prefix' => $p,
]);

$pass = 0;
$fail = 0;

function check(string $what, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
}

/** Where a failure came from: its file and line, and the first frame of its trace outside libraries/vendor. */
function failureAt(\Throwable $e): string
{
    $at = $e->getFile() . ':' . $e->getLine();

    foreach ($e->getTrace() as $frame) {
        $file = (string) ($frame['file'] ?? '');

        if ($file !== '' && !str_contains($file, '/libraries/vendor/')) {
            return $at . ' (from ' . $file . ':' . (int) ($frame['line'] ?? 0) . ')';
        }
    }

    return $at;
}

echo "The countries and regions list keeps every id and everything the shop wrote\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection. */
$census = static function () use ($oracle, $p): array {
    $out = [];

    foreach ($oracle->setQuery("SHOW TABLES LIKE '" . str_replace('_', '\\_', $p) . "%'")->loadColumn() as $table) {
        if (str_contains($table, 'session')) {
            continue;
        }

        $out[$table] = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$table}`")->loadResult();
    }

    return $out;
};

$run = bin2hex(random_bytes(3));
$tmp = rtrim(sys_get_temp_dir(), '/') . '/alfa-places-suite-' . $run;

/**
 * A list of the suite's own, written as the build writes the package part: its folder, and its CDN files by address.
 *
 * @return array{0: string, 1: array<string, string>}
 */
$release = static function (string $version, array $countries, array $places, array $en, array $el, array $regions = [], array $whole = [], array $retired = []) use ($tmp): array {
    $folder = $tmp . '/' . $version;
    @mkdir($folder . '/names', 0775, true);
    $json = static fn (array $data): string => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $files = [
        'places.json' => $json(['schema' => 1, 'version' => $version, 'countries' => $countries, 'places' => $places, 'retired' => $retired]),
        'names/en.json' => $json(['schema' => 1, 'version' => $version, 'language' => 'en', 'names' => $en]),
        'names/el.json' => $json(['schema' => 1, 'version' => $version, 'language' => 'el', 'names' => $el]),
    ];
    $package = [];

    foreach ($files as $path => $bytes) {
        file_put_contents($folder . '/' . $path, $bytes);
        $package[$path] = ['bytes' => \strlen($bytes), 'sha256' => hash('sha256', $bytes)];
    }

    $base = PlaceDataset::CDN_HOST . 'com_alfa/places/' . $version . '/';
    $cdn = [];
    $entries = [];

    foreach ($regions as $country => [$regionPlaces, $regionEn, $regionEl]) {
        $body = $json(['schema' => 1, 'version' => $version, 'country' => $country, 'places' => $regionPlaces, 'names' => ['en' => $regionEn, 'el' => $regionEl]]);
        $gz = gzencode($body, 9);
        $file = 'regions/' . $country . '.json.gz';
        $cdn[$base . $file] = $gz;
        $entries[$country] = ['file' => $file, 'bytes' => \strlen($gz), 'sha256' => hash('sha256', $gz), 'json' => \strlen($body), 'json_sha256' => hash('sha256', $body), 'places' => \count($regionPlaces)];
    }

    file_put_contents($folder . '/manifest.json', $json([
        'schema' => 1, 'version' => $version, 'sources' => [], 'counts' => [], 'package' => $package, 'languages' => ['el', 'en'],
        'whole' => $whole, 'cdn' => $base, 'regions' => $entries, 'names' => [], 'locales' => ['el' => 'el', 'en' => 'en'],
    ]));

    return [$folder, $cdn];
};

$country = static fn (string $key, string $since): array => ['key' => $key, 'code2' => $key, 'code3' => $key . 'A', 'numeric' => '999', 'currency' => '', 'since' => $since];
$region = static fn (string $key, string $parent, int $level, string $code, string $since): array => ['key' => $key, 'parent' => $parent, 'level' => $level, 'code' => $code, 'since' => $since];

$before = $census();
$fx = new InventoryFixtures(db: $db, token: 'PI' . $run);
$fx->begin();

try {
    // [PI0] the package's own list.
    $own = new PlaceDataset();
    $countriesOfPackage = $own->countries();
    check('[PI0] the package\'s list reads: its version, 250 countries (ISO 3166-1 and Kosovo), Greece and Cyprus carried whole',
        [$own->version() !== '', \count($countriesOfPackage), isset($countriesOfPackage['GR'], $countriesOfPackage['XK']), $own->whole(), $own->regionCount('GR'), $own->regionCount('ES') > 3],
        [true, 250, true, ['CY', 'GR'], 14, true]);

    $tampered = $tmp . '/tampered';
    @mkdir($tampered . '/names', 0775, true);

    foreach (['manifest.json', 'places.json', 'names/en.json', 'names/el.json'] as $file) {
        copy(JPATH_ADMINISTRATOR . '/components/com_alfa/files/places/' . $file, $tampered . '/' . $file);
    }

    file_put_contents($tampered . '/names/en.json', str_replace('"Greece"', '"Grease"', (string) file_get_contents($tampered . '/names/en.json')));
    $refused = '';

    try {
        (new PlaceDataset(folder: $tampered))->packageNames('en');
    } catch (PlaceDataUnavailable $e) {
        $refused = $e->getMessage();
    }

    check('[PI0] a package file changed after the build is refused, and says to install the package again', [$refused !== '', str_contains($refused, 'install the package again')], [true, true]);

    $languages = MultilingualHelper::publishedLanguages();
    $suffixes = array_values($languages);
    $missing = array_values(array_filter($suffixes, static fn (string $suffix): bool => !MultilingualHelper::hasLanguageTable('#__alfa_places', $suffix)));
    check('fixture: every content language has its places table (made by the installation; none is made inside the fixture transaction)', $missing, []);

    $tables = array_map(static fn (string $suffix): string => '#__alfa_places_' . $suffix, $suffixes);

    /** A place of this run's own, by SQL, named in every content language. */
    $place = static function (array $columns, string $name) use ($db, $tables): int {
        $row = (object) ($columns + ['code2' => '', 'code3' => '', 'subdivision_code' => null, 'currency_id' => 0, 'parent_id' => 0, 'state' => 0, 'ordering' => 0]);
        $db->insertObject('#__alfa_places', $row, 'id');

        foreach ($tables as $table) {
            $named = (object) ['id_place' => (int) $row->id, 'name' => $name];
            $db->insertObject($table, $named);
        }

        return (int) $row->id;
    };

    /** A place's names, by language. */
    $namesOf = static function (int $id) use ($db, $suffixes): array {
        $out = [];

        foreach ($suffixes as $suffix) {
            $out[$suffix] = (string) $db->setQuery('SELECT name FROM ' . $db->quoteName('#__alfa_places_' . $suffix) . ' WHERE id_place = ' . $id)->loadResult();
        }

        return $out;
    };

    /** A place's row as stored. */
    $rowOf = static fn (int $id): ?array => $db->setQuery(
        'SELECT id, code2, code3, subdivision_code, COALESCE(parent_id, 0) AS parent_id, state, source_key, source_retired, source_record FROM '
        . $db->quoteName('#__alfa_places') . ' WHERE id = ' . $id,
    )->loadAssoc() ?: null;

    $byKey = static fn (string $key): ?array => $db->setQuery(
        'SELECT id, COALESCE(parent_id, 0) AS parent_id, state, code2, code3, subdivision_code FROM ' . $db->quoteName('#__alfa_places') . ' WHERE source_key = ' . $db->quote($key),
    )->loadAssoc() ?: null;

    /** What the list writes in each language: its Greek where the language's names are the Greek, else its English. */
    $listed = static function (string $en, string $el) use ($languages): array {
        $out = [];

        foreach ($languages as $tag => $suffix) {
            $out[$suffix] = str_starts_with($suffix, 'el_') ? $el : $en;
        }

        return $out;
    };

    // The version the shop applied before the suite's list: so the "since" rule is read against a known version.
    $db->setQuery(
        'INSERT INTO ' . $db->quoteName('#__alfa_meta') . " (name, value) VALUES ('places.release', " . $db->quote('{"version":"2026.11.1","applied":"2026-11-30 00:00:00"}') . ')'
        . ' ON DUPLICATE KEY UPDATE value = VALUES(value)',
    )->execute();

    // The shop's rows before the list.
    $a = $place(['code2' => 'QX', 'code3' => 'QXA', 'state' => 1], 'Qx Land');
    $b = $place(['code2' => 'QY', 'code3' => 'QYA'], 'Our Qy');
    $v1 = $place(['code2' => 'QV', 'code3' => 'QVA'], 'Qv one');
    $v2 = $place(['code2' => 'QV', 'code3' => 'QVA'], 'Qv two');
    $d = $place(['code2' => 'QD', 'code3' => 'QDA', 'state' => 1], 'My own place ' . $run);
    $e = $place(['parent_id' => $a, 'subdivision_code' => 'QX-A'], 'Area A');

    // Rows an earlier installation wrote that are no country of the list: one still exactly so, one the shop renamed;
    // and an entry naming a code of the list, which is never taken.
    $dropped = $place(['code2' => 'QT', 'code3' => 'QTA'], 'Old Qt');
    $renamed = $place(['code2' => 'QS', 'code3' => 'QSA'], 'Our Qs');
    $earlier = [$dropped => ['Old Qt', 'QT', 'QTA'], $renamed => ['Old Qs', 'QS', 'QSA'], $v1 => ['Qv one', 'QV', 'QVA']];

    $en = ['QX' => 'Qx Land', 'QY' => 'Qy Land', 'QZ' => 'Qz Land', 'QV' => 'Qv Land', 'QW' => 'Qw Land', 'QX-A' => 'Area A', 'QX-B' => 'Area B'];
    $el = ['QX' => 'Χώρα Qx', 'QY' => 'Χώρα Qy', 'QZ' => 'Χώρα Qz', 'QV' => 'Χώρα Qv', 'QW' => 'Χώρα Qw', 'QX-A' => 'Περιοχή Α', 'QX-B' => 'Περιοχή Β'];
    $qzRegions = [
        [$region('QZ-1', 'QZ', 1, 'QZ-1', '2099.1.1'), $region('QZ-12', 'QZ-1', 2, 'QZ-12', '2099.1.1')],
        ['QZ-1' => 'Qz One', 'QZ-12' => 'Qz Twelve'],
        ['QZ-1' => 'Qz Ένα', 'QZ-12' => 'Qz Δώδεκα'],
    ];
    [$folder1, $cdn1] = $release(
        version: '2099.1.1',
        countries: [$country('QV', '2099.1.1'), $country('QW', '2000.1.1'), $country('QX', '2099.1.1'), $country('QY', '2099.1.1'), $country('QZ', '2099.1.1')],
        places: [$region('QX-A', 'QX', 1, 'QX-A', '2099.1.1'), $region('QX-B', 'QX', 1, 'QX-B', '2099.1.1')],
        en: $en,
        el: $el,
        regions: ['QZ' => $qzRegions],
        whole: [['country' => 'QX', 'places' => 2]],
    );

    PlaceTree::forget();
    $report = (new PlaceImport(db: $db, dataset: new PlaceDataset(folder: $folder1), earlierDropped: $earlier))->applyPackage();
    PlaceTree::forget();

    $rowDropped = $rowOf($dropped);
    check('[PI9] ★ an earlier installation\'s row the list dropped, still exactly as written: its two letters as its key, marked retired and named so, its names and state kept, never the shop\'s own',
        [$rowDropped['source_key'] ?? null, $rowDropped['source_retired'] ?? null, (int) ($rowDropped['state'] ?? -1), (int) ($rowDropped['parent_id'] ?? -1), $namesOf($dropped), $report['retired'][$dropped] ?? null],
        ['QT', gmdate('Y-m-d'), 0, 0, array_fill_keys($suffixes, 'Old Qt'), 'Old Qt']);
    check('[PI9] ★ one the shop renamed stays the shop\'s own; a code of the list is never taken by such a row',
        [$rowOf($renamed)['source_key'], $rowOf($renamed)['source_retired'], $namesOf($renamed), $rowOf($v1)['source_key']],
        [null, null, array_fill_keys($suffixes, 'Our Qs'), null]);

    $rowA = $rowOf($a);
    check('[PI1] ★ a country named as the list names it keeps its id and its state, and gets the list\'s key and names in every language',
        [$rowA['source_key'] ?? null, (int) ($rowA['state'] ?? -1), (int) ($rowA['parent_id'] ?? -1), $namesOf($a)],
        ['QX', 1, 0, $listed('Qx Land', 'Χώρα Qx')]);

    $rowB = $rowOf($b);
    $recordB = json_decode((string) ($rowB['source_record'] ?? ''), true) ?: [];
    check('[PI2] ★ a country the shop renamed is linked by its code and keeps the shop\'s name in every language; the list\'s names are recorded',
        [$rowB['source_key'] ?? null, $namesOf($b), $recordB['list'] ?? null, \count(array_filter($report['kept'], static fn ($name, $id): bool => (int) $id === $b, ARRAY_FILTER_USE_BOTH))],
        ['QY', array_fill_keys($suffixes, 'Our Qy'), ['en' => 'Qy Land', 'el' => 'Χώρα Qy'], 1]);

    $qz = $byKey('QZ');
    check('[PI3] ★ a country the shop lacks is added unpublished, with the list\'s codes and names; one the list carried before the shop\'s version is not added',
        [$qz !== null, (int) ($qz['state'] ?? -1), $qz['code2'] ?? null, $qz['code3'] ?? null, $qz === null ? [] : $namesOf((int) $qz['id']), $byKey('QW')],
        [true, 0, 'QZ', 'QZA', $listed('Qz Land', 'Χώρα Qz'), null]);

    $qvRows = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_places') . " WHERE code2 = 'QV'")->loadResult();
    check('[PI4] ★ a code two countries of the shop hold links neither, adds no third, and the import names both',
        [$rowOf($v1)['source_key'], $rowOf($v2)['source_key'], $qvRows, $report['ambiguous']['QV'] ?? null],
        [null, null, 2, [$v1, $v2]]);

    check('[PI5] ★ a place the shop made is not touched', [$rowOf($d)['source_key'], (int) $rowOf($d)['state'], $namesOf($d)], [null, 1, array_fill_keys($suffixes, 'My own place ' . $run)]);

    $rowE = $rowOf($e);
    $qxb = $byKey('QX-B');
    check('[PI6] ★ a region the package carries is linked by its code inside its country, state and parent kept; one the shop lacks is added unpublished under it',
        [$rowE['source_key'], (int) $rowE['state'], (int) $rowE['parent_id'], $qxb === null ? null : [(int) $qxb['parent_id'], (int) $qxb['state'], $qxb['subdivision_code']]],
        ['QX-A', 0, $a, [$a, 0, 'QX-B']]);

    // The shop changes a name of QX in its last content language: the next release keeps it there.
    $editedSuffix = end($suffixes);
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_places_' . $editedSuffix) . ' SET name = ' . $db->quote('Η δική μας Qx') . ' WHERE id_place = ' . $a)->execute();
    MultilingualHelper::forget('#__alfa_places', $a);

    $en2 = ['QX' => 'Qx Republic', 'QZ' => 'Qz Land', 'QV' => 'Qv Land', 'QU' => 'Qu Land', 'QX-A' => 'Area A', 'QX-B' => 'Area B'];
    $el2 = ['QX' => 'Δημοκρατία Qx', 'QZ' => 'Χώρα Qz', 'QV' => 'Χώρα Qv', 'QU' => 'Χώρα Qu', 'QX-A' => 'Περιοχή Α', 'QX-B' => 'Περιοχή Β'];
    [$folder2] = $release(
        version: '2099.1.2',
        countries: [$country('QU', '2099.1.2'), $country('QV', '2099.1.1'), $country('QX', '2099.1.1'), $country('QZ', '2099.1.1')],
        places: [$region('QX-A', 'QX', 1, 'QX-AA', '2099.1.1'), $region('QX-B', 'QX', 1, 'QX-B', '2099.1.1')],
        en: $en2,
        el: $el2,
        whole: [['country' => 'QX', 'places' => 2]],
    );
    (new PlaceImport(db: $db, dataset: new PlaceDataset(folder: $folder2)))->applyPackage();
    PlaceTree::forget();

    $followed = $listed('Qx Republic', 'Δημοκρατία Qx');
    $followed[$editedSuffix] = 'Η δική μας Qx';
    check('[PI7] ★ a later release: a name the list changed follows it where the shop never changed it and stays where the shop did; a code the list changed follows it',
        [$namesOf($a), $rowOf($e)['subdivision_code'], $byKey('QU') !== null],
        [$followed, 'QX-AA', true]);

    $rowB = $rowOf($b);
    check('[PI8] ★ a place the list no longer has is marked retired today and kept with its names, state and parent',
        [$rowB !== null, $rowB['source_retired'] ?? null, (int) ($rowB['state'] ?? -1), (int) ($rowB['parent_id'] ?? -1), $namesOf($b)],
        [true, gmdate('Y-m-d'), 0, 0, array_fill_keys($suffixes, 'Our Qy')]);

    [$folder3] = $release(
        version: '2099.1.3',
        countries: [$country('QU', '2099.1.2'), $country('QV', '2099.1.1'), $country('QX', '2099.1.1'), $country('QY', '2099.1.1'), $country('QZ', '2099.1.1')],
        places: [$region('QX-A', 'QX', 1, 'QX-AA', '2099.1.1'), $region('QX-B', 'QX', 1, 'QX-B', '2099.1.1')],
        en: $en2 + ['QY' => 'Qy Land'],
        el: $el2 + ['QY' => 'Χώρα Qy'],
        regions: ['QZ' => $qzRegions],
        whole: [['country' => 'QX', 'places' => 2]],
    );
    (new PlaceImport(db: $db, dataset: new PlaceDataset(folder: $folder3)))->applyPackage();
    check('[PI8] the release that has it again clears the mark', $rowOf($b)['source_retired'], null);
    check('[PI9] later releases keep the earlier row retired, with its key', [$rowOf($dropped)['source_key'], $rowOf($dropped)['source_retired']], ['QT', gmdate('Y-m-d')]);

    // [PL1] Load regions: the shop's own region of QZ, then the download.
    $qzId = (int) $byKey('QZ')['id'];
    $shopRegion = $place(['parent_id' => $qzId, 'subdivision_code' => 'QZ-1'], 'Shop Qz one');
    [$folder4, $cdn4] = $release(
        version: '2099.1.4',
        countries: [$country('QU', '2099.1.2'), $country('QV', '2099.1.1'), $country('QX', '2099.1.1'), $country('QY', '2099.1.1'), $country('QZ', '2099.1.1')],
        places: [$region('QX-A', 'QX', 1, 'QX-AA', '2099.1.1'), $region('QX-B', 'QX', 1, 'QX-B', '2099.1.1')],
        en: $en2 + ['QY' => 'Qy Land'],
        el: $el2 + ['QY' => 'Χώρα Qy'],
        regions: ['QZ' => $qzRegions],
        whole: [['country' => 'QX', 'places' => 2]],
    );
    $calls = 0;
    $served = static function (string $url) use ($cdn4, &$calls): string {
        $calls++;

        return $cdn4[$url] ?? throw new RuntimeException('HTTP 404');
    };
    $loading = new PlaceImport(db: $db, dataset: new PlaceDataset(folder: $folder4, fetch: $served));
    $first = $loading->loadRegions(countryId: $qzId);
    PlaceTree::forget();
    $twelve = $byKey('QZ-12');
    check('[PL1] ★ loading a country\'s regions downloads its file once, links the shop\'s own region by its code keeping its name, adds the other unpublished under its parent',
        [$calls, $first['added'], $first['linked'], $rowOf($shopRegion)['source_key'], $namesOf($shopRegion), $twelve === null ? null : [(int) $twelve['parent_id'], (int) $twelve['state']], $twelve === null ? [] : $namesOf((int) $twelve['id'])],
        [1, 1, 1, 'QZ-1', array_fill_keys($suffixes, 'Shop Qz one'), [$shopRegion, 0], $listed('Qz Twelve', 'Qz Δώδεκα')]);

    $qzPlaces = static fn (): int => (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_places') . " WHERE source_key LIKE 'QZ-%' OR id = " . $shopRegion)->loadResult();
    $again = $loading->loadRegions(countryId: $qzId);
    check('[PL1] loading again adds nothing and keeps every id', [$again['added'], $qzPlaces(), (int) $byKey('QZ-12')['id']], [0, 2, (int) $twelve['id']]);

    // [PL2] a download that fails, and one that brings another file.
    $failed = static function (PlaceDataset $dataset) use ($db, $qzId): array {
        try {
            (new PlaceImport(db: $db, dataset: $dataset))->loadRegions(countryId: $qzId);
        } catch (PlaceDataUnavailable $e) {
            return [$e->kind, $e->getMessage()];
        }

        return ['', ''];
    };
    [$downKind, $down] = $failed(new PlaceDataset(folder: $folder4, fetch: static fn (string $url): string => throw new RuntimeException('Connection timed out')));
    [$otherKind, $other] = $failed(new PlaceDataset(folder: $folder4, fetch: static fn (string $url): string => '{"schema":1}'));
    [$missingKind, $missing] = $failed(new PlaceDataset(folder: $folder4, fetch: static fn (string $url): string => PlaceDataset::answerOf(status: 404, body: 'Not Found', file: 'regions/QZ.json.gz')));
    check('[PL2] ★ a download that fails, brings another file or finds no file changes nothing and says which in plain words',
        [$downKind, str_contains($down, 'cdn.alfacommerce.gr could not be reached'), $otherKind, str_contains($other, 'sent another file'), $missingKind, str_contains($missing, 'is not on cdn.alfacommerce.gr (HTTP 404)'), $qzPlaces()],
        [PlaceDataUnavailable::UNREACHABLE, true, PlaceDataUnavailable::WRONG_FILE, true, PlaceDataUnavailable::MISSING, true, 2]);

    $answer = static function (int $status): string {
        try {
            return 'file:' . PlaceDataset::answerOf(status: $status, body: 'bytes', file: 'regions/QZ.json.gz');
        } catch (PlaceDataUnavailable $e) {
            return $e->kind;
        }
    };
    check('[PL2] ★ an answer of the CDN: 200 is the file, 404 and any 4xx a file not on the CDN, a 5xx a CDN that could not be reached',
        [$answer(200), $answer(404), $answer(403), $answer(500), $answer(503), PlaceDataUnavailable::textKey(PlaceDataUnavailable::MISSING)],
        ['file:bytes', PlaceDataUnavailable::MISSING, PlaceDataUnavailable::MISSING, PlaceDataUnavailable::UNREACHABLE, PlaceDataUnavailable::UNREACHABLE, 'COM_ALFA_PLACES_DATA_MISSING']);

    // [PL3] the package's own country, and a region.
    $calls = 0;
    $whole = $loading->loadRegions(countryId: $a);
    $notCountry = '';

    try {
        $loading->loadRegions(countryId: $e);
    } catch (RuntimeException $refusal) {
        $notCountry = $refusal->getMessage();
    }

    check('[PL3] a country the package carries whole loads without a download; a region is not a country to load',
        [$calls, $whole['downloaded'], $whole['added'], str_contains($notCountry, 'not a country of the list')],
        [0, false, 0, true]);

    // [PN1] a content language's names, from a file: written where the list's text is still there, never over the shop's.
    $firstSuffix = $suffixes[0];
    $import = new PlaceImport(db: $db, dataset: new PlaceDataset(folder: $folder4));
    $shopText = $namesOf($b)[$firstSuffix];
    $listText = $namesOf($a)[$firstSuffix];
    $done = 0;

    for ($after = 0, $guard = 0; $guard < 100; $guard++) {
        $step = $import->applyLanguage(suffix: $firstSuffix, source: ['kind' => 'cdn', 'id' => 'qq'], names: ['QX' => 'Qx in qq', 'QY' => 'Qy in qq'], after: $after, limit: 500);
        $done += $step['written'];
        $after = $step['last'];

        if (!$step['more']) {
            break;
        }
    }

    check('[PN1] ★ a language\'s names are written where the list\'s text is still there and never over the shop\'s',
        [$listText === ($firstSuffix === $editedSuffix ? 'Η δική μας Qx' : $listed('Qx Republic', 'Δημοκρατία Qx')[$firstSuffix]), $namesOf($a)[$firstSuffix], $namesOf($b)[$firstSuffix], $done >= 1],
        [true, $firstSuffix === $editedSuffix ? 'Η δική μας Qx' : 'Qx in qq', $shopText, true]);
} catch (\Throwable $e) {
    check('the fixtures and the readings', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . failureAt($e), 'readings');
} finally {
    $app->getMessageQueue(true);
    $app->loadIdentity(new User(0));
    $fx->rollback();
    PlaceTree::forget();

    // The suite's lists, removed from the temporary directory.
    $files = is_dir($tmp) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) : [];

    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }

    is_dir($tmp) && rmdir($tmp);
}

$after = $census();
$moved = [];

foreach ($before as $key => $count) {
    if (($after[$key] ?? null) !== $count && !BackgroundTables::owns(table: $key, prefix: $p)) {
        $moved[$key] = [$count, $after[$key] ?? null];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [T1] {$busy}\n";
}

check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);
check('[T1] the suite\'s lists left the temporary directory', is_dir($tmp), false);

echo "\nplaces import: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
