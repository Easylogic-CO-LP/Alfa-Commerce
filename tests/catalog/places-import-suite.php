<?php

/**
 * THE COUNTRIES AND REGIONS LIST IS APPLIED KEEPING EVERY ID AND EVERYTHING THE SHOP WROTE.
 *
 * PlaceImport applies a release of the list (PlaceDataset) to the shop's places: it links a row by its codes, never by
 * its name, gives it the list's names where they are still the list's, adds the countries the shop lacks unpublished
 * and no region, marks what the list dropped as retired, and never deletes, moves, publishes or hides a place or
 * touches one the shop made. Load regions brings a country's regions, every country alike, downloaded once, taking
 * only the exact file the manifest names; a new version of the list brings a loaded country only what it added.
 *
 *   [PI0] the package's own list reads: its version, 250 countries with their English names, no region and no other
 *         language; its manifest names the CDN files only by size and SHA-256, one per country with regions and one
 *         per Joomla language, English excepted; a language reads its tag's file, else its language's, else English;
 *         a package file changed after the build is refused.
 *   [PI1] ★ a country still named as the list names it keeps its id and its state and gets the list's key and its
 *         English name in every content language.
 *   [PI2] ★ a country the shop renamed is linked by its code and keeps the shop's name in every language; what the list
 *         gave it is recorded.
 *   [PI3] ★ a country the shop lacks is added unpublished, with the list's codes and English name; one the list
 *         carried before the version the shop applied is not added again (a place staff deleted stays deleted).
 *   [PI4] ★ a code two countries of the shop hold links neither and adds no third; the import names them.
 *   [PI5] ★ a place the shop made (no code of the list) is not touched.
 *   [PI6] ★ an update adds no region: a region of the shop stays as it is until its country is loaded; a region an
 *         earlier installation wrote, still exactly so, takes its code as its key with no file, keeping its names,
 *         state and parent, never the shop's own; one the shop renamed stays the shop's own.
 *   [PI7] ★ a later release: a name the list changed follows the list where the shop never changed it, and stays where
 *         the shop did; a code the list changed follows the list.
 *   [PI8] ★ a place the list no longer has is marked retired, kept with its names, state and parent; the release that
 *         has it again clears the mark.
 *   [PI9] ★ a row an earlier installation wrote for a place that is no country of the list, still exactly as written
 *         (its id, two letters and name), is a place the list dropped: its two letters become its key, it is marked
 *         retired and named so, its names, state and parent kept, never the shop's own; one the shop renamed stays the
 *         shop's own; a code of the list is never taken; later releases keep it retired.
 *   [PL1] ★ loading a country's regions downloads its file once, links the shop's own region by its code (keeping its
 *         name), adds the others unpublished under their parents, named in English in every content language, notes
 *         the country as loaded and owes every other content language its names, one job a language whose scope is
 *         its table suffix in lower case; loading again adds nothing.
 *   [PL2] ★ a download that fails, that brings another file or that finds no file on the CDN (404) changes nothing and
 *         says which: no answer or a 5xx is a CDN that could not be reached, a 4xx a file not on it.
 *   [PL3] a region is not a country to load.
 *   [PL4] ★ a new version of the list owes a loaded country its regions, one job a country whose scope is the key in
 *         lower case (a job's scope takes no capital), its payload the key; loading them as a renewal adds what the
 *         version brought, unpublished, never a region staff deleted since, and keeps the shop's own names; it never
 *         touches a place of the shop's own: one holding the code of a place the version brings stays alone, and a
 *         place the shop made inside a region of the list stays as it was.
 *   [PL5] ★ every sentence Load regions says when a country's regions did not come says that nothing changed and names
 *         the other way: New on this list, with the country as the Parent Place (English, and Greek where installed).
 *   [PN1] ★ a content language's names: written where the list's text is still there, never over the shop's; a
 *         language that reads English gets the English name.
 *   [PN2] ★ a content language is named by its title, never by its tag, and the Background screen says which language
 *         a names job is about and which country a regions job is about.
 *   [PS1] ★ no file of the installed extension names the source of the list or its licence, nor a locale code of it.
 *   [T1]  every table holds exactly the rows it held, read on a second connection, but those the shop writes on its
 *         own meanwhile (harness BackgroundTables); no row of the shop's changed (ProcessSeam::untouched()).
 *
 * Fixtures: places of this run's own with the codes ISO keeps for users (QS to QZ), a list of the suite's own written
 * the way the package and the CDN files are written, in a folder of the system's temporary directory removed at the
 * end, its downloads answered by the suite. The places, their name tables and their tree, with the place scopes of
 * the rules and the methods (harness HeldPlaces), and the runner's tables are this process's own copies (harness
 * ProcessSeam) from before the fixtures: the run's places are made there, and the list's meta rows, the background
 * jobs it asks for and every place of the shop's the suite's list does not name (marked retired) are written there
 * alone. Everything else is written in this process's copies of the orders, the catalogue and the rules (harness
 * InventoryFixtures), the work sealed (ProcessSeam::seal()): a statement that would reach a table no copy holds is
 * refused and named. Nothing is rolled back.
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
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceOrder;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\PlaceNamesJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\PlaceRegionsJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldPlaces.php';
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
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
};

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

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$run = bin2hex(random_bytes(3));
$tmp = rtrim(sys_get_temp_dir(), '/') . '/alfa-places-suite-' . $run;

/**
 * A list of the suite's own, written as the package and the CDN files are: its folder, and its CDN files by address.
 *
 * @param array<string, list<array>> $regions By country: its places, each with its English name.
 * @param array<string, array<string, string>> $languages By Joomla tag: the names in that language.
 *
 * @return array{0: string, 1: array<string, string>}
 */
$release = static function (string $version, array $countries, array $regions = [], array $languages = [], array $retired = []) use ($tmp): array {
    $folder = $tmp . '/' . $version;
    @mkdir($folder, 0775, true);
    $json = static fn (array $data): string => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $places = $json(['schema' => 1, 'version' => $version, 'countries' => $countries, 'retired' => $retired]);
    file_put_contents($folder . '/places.json', $places);
    $base = PlaceDataset::CDN_HOST . 'com_alfa/places/' . $version . '/';
    $cdn = [];
    $entries = ['regions' => [], 'names' => [], 'bases' => []];
    $add = static function (string $file, string $body) use (&$cdn, $base): array {
        $gz = gzencode($body, 9);
        $cdn[$base . $file] = $gz;

        return ['file' => $file, 'bytes' => \strlen($gz), 'sha256' => hash('sha256', $gz), 'json' => \strlen($body), 'json_sha256' => hash('sha256', $body)];
    };

    foreach ($regions as $country => $records) {
        $entries['regions'][$country] = $add('regions/' . $country . '.json.gz', $json(['schema' => 1, 'version' => $version, 'country' => $country, 'places' => $records])) + ['places' => \count($records)];
    }

    foreach ($languages as $tag => $names) {
        $entries['names'][$tag] = $add('names/' . $tag . '.json.gz', $json(['schema' => 1, 'version' => $version, 'language' => $tag, 'names' => $names])) + ['names' => \count($names)];
        $entries['bases'][strtolower(explode('-', $tag)[0])] ??= $tag;
    }

    file_put_contents($folder . '/manifest.json', $json([
        'schema' => 1, 'version' => $version, 'package' => ['places.json' => ['bytes' => \strlen($places), 'sha256' => hash('sha256', $places)]],
        'cdn' => $base, 'regions' => $entries['regions'], 'names' => $entries['names'], 'bases' => $entries['bases'],
    ]));

    return [$folder, $cdn];
};

$country = static fn (string $key, string $since, string $name, string $code3 = ''): array => ['key' => $key, 'code2' => $key, 'code3' => $code3 !== '' ? $code3 : $key . 'A', 'numeric' => '999', 'currency' => '', 'since' => $since, 'name' => $name];
$region = static fn (string $key, string $parent, int $level, string $code, string $since, string $name): array => ['key' => $key, 'parent' => $parent, 'level' => $level, 'code' => $code, 'since' => $since, 'name' => $name];

// The seam's copies first (ProcessSeam), the queue empty: the run's users are made in them, never in the
// shop's tables (OwnShop), and the fixture's begin() adds the orders' copies and seals.
ProcessSeam::engage($db);

// The run's own Super User (OwnShop), made before the first count: the fixtures act as it, never as a person of the shop.
$runSuperUser = OwnShop::superUser($db, 'places-import');
$before = $census();
$fx = new InventoryFixtures(db: $db, token: 'PI' . $run, superUserId: $runSuperUser);
// The places, their name tables and their tree, this process's copies (HeldPlaces), with the runner's tables (its own
// rows, where the list's release is kept, and its queue): the import retires every place of the shop's its list does
// not name, and it does so there alone. Then the fixtures' copies and the seal.
HeldPlaces::engage($db);
// What the sealed work's end finds outside this process's copies (InventoryFixtures::end()), said by [T1].
$endRefused = '';
$fx->begin();

try {
    // [PI0] the package's own list.
    $own = new PlaceDataset();
    $countriesOfPackage = $own->countries();
    $manifest = $own->manifest();
    $named = array_filter($countriesOfPackage, static fn (array $record): bool => trim((string) ($record['name'] ?? '')) !== '');
    $check('[PI0] the package\'s list reads: its version, 250 countries, each with its English name',
        [$own->version() !== '', \count($countriesOfPackage), \count($named)],
        [true, 250, 250]);

    $tags = array_keys((array) $manifest['names']);
    $regionCountries = array_keys((array) $manifest['regions']);
    $check('[PI0] the package carries no region and no other language: its manifest names places.json and, by size and SHA-256 only, the CDN files',
        [array_keys($manifest), array_keys((array) $manifest['package']), array_diff($regionCountries, array_keys($countriesOfPackage)), \count($tags) > 50, array_values(array_filter($tags, static fn (string $tag): bool => preg_match('/^[a-z]{2,3}-[A-Z]{2}$/', $tag) !== 1 || str_starts_with($tag, 'en-')))],
        [['schema', 'version', 'package', 'cdn', 'regions', 'names', 'bases'], ['places.json'], [], true, []]);

    $first = (string) ($tags[0] ?? '');
    $base = strtolower(explode('-', $first)[0]);
    $check('[PI0] a language reads its tag\'s file, written either way, else its language\'s file, else English',
        [$own->languageSource($first), $own->languageSource(strtolower(str_replace('-', '_', $first))), $own->languageSource($base . '-ZZ')['id'], $own->languageSource('en-GB'), $own->languageSource('zz-ZZ')],
        [['kind' => 'cdn', 'id' => $first], ['kind' => 'cdn', 'id' => $first], (string) $manifest['bases'][$base], ['kind' => 'english', 'id' => ''], ['kind' => 'english', 'id' => '']]);

    $tampered = $tmp . '/tampered';
    @mkdir($tampered, 0775, true);

    foreach (['manifest.json', 'places.json'] as $file) {
        copy(JPATH_ADMINISTRATOR . '/components/com_alfa/files/places/' . $file, $tampered . '/' . $file);
    }

    $firstName = (string) reset($named)['name'];
    file_put_contents($tampered . '/places.json', str_replace('"' . $firstName . '"', '"' . $firstName . ' x"', (string) file_get_contents($tampered . '/places.json')));
    $refused = '';

    try {
        (new PlaceDataset(folder: $tampered))->countries();
    } catch (PlaceDataUnavailable $e) {
        $refused = $e->kind . ': ' . $e->getMessage();
    }

    $check('[PI0] a package file changed after the build is refused, and says to install Alfa Commerce again', [str_starts_with($refused, PlaceDataUnavailable::PACKAGE), str_contains($refused, 'install Alfa Commerce again')], [true, true]);

    $languages = MultilingualHelper::publishedLanguages();
    $suffixes = array_values($languages);
    $missing = array_values(array_filter($suffixes, static fn (string $suffix): bool => !MultilingualHelper::hasLanguageTable('#__alfa_places', $suffix)));
    $check('fixture: every content language has its places table (made by the installation; none is made by the run)', $missing, []);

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

    /** The scope keys of a handler's jobs that wait or run, read in this process's copy of the queue. */
    $scopes = static fn (string $handler): array => array_map('strval', $db->setQuery(
        'SELECT scope_key FROM ' . $db->quoteName(Tasks::TABLE) . ' WHERE handler = ' . $db->quote($handler)
        . ' AND state IN (' . $db->quote(Tasks::STATE_PENDING) . ', ' . $db->quote(Tasks::STATE_RUNNING) . ')',
    )->loadColumn() ?: []);

    /** What the list writes in each language until that language's names job ends: its English. */
    $english = static fn (string $en): array => array_fill_keys($suffixes, $en);

    // The version the shop applied before the suite's list, in the copy of the runner's rows: so the "since" rule is read
    // against a known version.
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

    // Regions an earlier installation wrote: one still exactly so, one the shop renamed.
    $seeded = $place(['parent_id' => $a, 'subdivision_code' => 'QX-S', 'state' => 1], 'Seeded S');
    $seededRenamed = $place(['parent_id' => $a, 'subdivision_code' => 'QX-R'], 'Our R');
    $earlierPlaces = [$seeded => ['Seeded S', 'QX-S', $a], $seededRenamed => ['Seeded R', 'QX-R', $a]];

    // Rows an earlier installation wrote that are no country of the list: one still exactly so, one the shop renamed;
    // and an entry naming a code of the list, which is never taken.
    $dropped = $place(['code2' => 'QT', 'code3' => 'QTA'], 'Old Qt');
    $renamed = $place(['code2' => 'QS', 'code3' => 'QSA'], 'Our Qs');
    $earlier = [$dropped => ['Old Qt', 'QT', 'QTA'], $renamed => ['Old Qs', 'QS', 'QSA'], $v1 => ['Qv one', 'QV', 'QVA']];

    $qzRegions = [$region('QZ-1', 'QZ', 1, 'QZ-1', '2099.1.1', 'Qz One'), $region('QZ-12', 'QZ-1', 2, 'QZ-12', '2099.1.1', 'Qz Twelve')];
    $qxRegions = [$region('QX-A', 'QX', 1, 'QX-A', '2099.1.1', 'Area A'), $region('QX-B', 'QX', 1, 'QX-B', '2099.1.1', 'Area B'), $region('QX-S', 'QX', 1, 'QX-S', '2099.1.1', 'Area S')];
    [$folder1] = $release(
        version: '2099.1.1',
        countries: [$country('QV', '2099.1.1', 'Qv Land'), $country('QW', '2000.1.1', 'Qw Land'), $country('QX', '2099.1.1', 'Qx Land'), $country('QY', '2099.1.1', 'Qy Land'), $country('QZ', '2099.1.1', 'Qz Land')],
        regions: ['QX' => $qxRegions, 'QZ' => $qzRegions],
    );

    PlaceTree::forget();
    $report = (new PlaceImport(db: $db, dataset: new PlaceDataset(folder: $folder1), earlierDropped: $earlier, earlierPlaces: $earlierPlaces))->applyPackage();
    PlaceTree::forget();

    $rowDropped = $rowOf($dropped);
    $check('[PI9] ★ an earlier installation\'s row the list dropped, still exactly as written: its two letters as its key, marked retired and named so, its names and state kept, never the shop\'s own',
        [$rowDropped['source_key'] ?? null, $rowDropped['source_retired'] ?? null, (int) ($rowDropped['state'] ?? -1), (int) ($rowDropped['parent_id'] ?? -1), $namesOf($dropped), $report['retired'][$dropped] ?? null],
        ['QT', gmdate('Y-m-d'), 0, 0, array_fill_keys($suffixes, 'Old Qt'), 'Old Qt']);
    $check('[PI9] ★ one the shop renamed stays the shop\'s own; a code of the list is never taken by such a row',
        [$rowOf($renamed)['source_key'], $rowOf($renamed)['source_retired'], $namesOf($renamed), $rowOf($v1)['source_key']],
        [null, null, array_fill_keys($suffixes, 'Our Qs'), null]);

    $rowA = $rowOf($a);
    $check('[PI1] ★ a country named as the list names it keeps its id and its state, and gets the list\'s key and English name in every language',
        [$rowA['source_key'] ?? null, (int) ($rowA['state'] ?? -1), (int) ($rowA['parent_id'] ?? -1), $namesOf($a)],
        ['QX', 1, 0, $english('Qx Land')]);

    $rowB = $rowOf($b);
    $recordB = json_decode((string) ($rowB['source_record'] ?? ''), true) ?: [];
    $check('[PI2] ★ a country the shop renamed is linked by its code and keeps the shop\'s name in every language; the list\'s name is recorded',
        [$rowB['source_key'] ?? null, $namesOf($b), $recordB['list'] ?? null, \count(array_filter($report['kept'], static fn ($name, $id): bool => (int) $id === $b, ARRAY_FILTER_USE_BOTH))],
        ['QY', array_fill_keys($suffixes, 'Our Qy'), ['en' => 'Qy Land'], 1]);

    $qz = $byKey('QZ');
    $check('[PI3] ★ a country the shop lacks is added unpublished, with the list\'s codes and English name; one the list carried before the shop\'s version is not added',
        [$qz !== null, (int) ($qz['state'] ?? -1), $qz['code2'] ?? null, $qz['code3'] ?? null, $qz === null ? [] : $namesOf((int) $qz['id']), $byKey('QW')],
        [true, 0, 'QZ', 'QZA', $english('Qz Land'), null]);

    $qvRows = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_places') . " WHERE code2 = 'QV'")->loadResult();
    $check('[PI4] ★ a code two countries of the shop hold links neither, adds no third, and the import names both',
        [$rowOf($v1)['source_key'], $rowOf($v2)['source_key'], $qvRows, $report['ambiguous']['QV'] ?? null],
        [null, null, 2, [$v1, $v2]]);

    $check('[PI5] ★ a place the shop made is not touched', [$rowOf($d)['source_key'], (int) $rowOf($d)['state'], $namesOf($d)], [null, 1, array_fill_keys($suffixes, 'My own place ' . $run)]);

    $rowE = $rowOf($e);
    $rowSeeded = $rowOf($seeded);
    $recordSeeded = json_decode((string) ($rowSeeded['source_record'] ?? ''), true) ?: [];
    $check('[PI6] ★ an update adds no region, and a region of the shop stays as it is until its country is loaded',
        [$byKey('QX-B'), $byKey('QZ-1'), $rowE['source_key'], (int) $rowE['parent_id'], array_values(array_filter(array_keys($report['added']), static fn (string $key): bool => str_contains($key, '-')))],
        [null, null, null, $a, []]);
    $check('[PI6] ★ a region an earlier installation wrote, still exactly so, takes its code as its key with no file, its names, state and parent kept; one the shop renamed stays the shop\'s own',
        [$rowSeeded['source_key'], $rowSeeded['source_retired'], (int) $rowSeeded['state'], (int) $rowSeeded['parent_id'], $namesOf($seeded), $recordSeeded['list'] ?? null, $rowOf($seededRenamed)['source_key'], $namesOf($seededRenamed)],
        ['QX-S', null, 1, $a, array_fill_keys($suffixes, 'Seeded S'), ['en' => 'Seeded S'], null, array_fill_keys($suffixes, 'Our R')]);

    // The shop changes a name of QX in its last content language: the next release keeps it there.
    $editedSuffix = end($suffixes);
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_places_' . $editedSuffix) . ' SET name = ' . $db->quote('Our own Qx') . ' WHERE id_place = ' . $a)->execute();
    MultilingualHelper::forget('#__alfa_places', $a);

    $countries2 = [$country('QU', '2099.1.2', 'Qu Land'), $country('QV', '2099.1.1', 'Qv Land'), $country('QX', '2099.1.1', 'Qx Republic', 'QXB'), $country('QZ', '2099.1.1', 'Qz Land')];
    [$folder2] = $release(version: '2099.1.2', countries: $countries2, regions: ['QX' => $qxRegions, 'QZ' => $qzRegions]);
    (new PlaceImport(db: $db, dataset: new PlaceDataset(folder: $folder2)))->applyPackage();
    PlaceTree::forget();

    $followed = $english('Qx Republic');
    $followed[$editedSuffix] = 'Our own Qx';
    $check('[PI7] ★ a later release: a name the list changed follows it where the shop never changed it and stays where the shop did; a code the list changed follows it',
        [$namesOf($a), $rowOf($a)['code3'], $byKey('QU') !== null],
        [$followed, 'QXB', true]);

    $rowB = $rowOf($b);
    $check('[PI8] ★ a place the list no longer has is marked retired today and kept with its names, state and parent',
        [$rowB !== null, $rowB['source_retired'] ?? null, (int) ($rowB['state'] ?? -1), (int) ($rowB['parent_id'] ?? -1), $namesOf($b)],
        [true, gmdate('Y-m-d'), 0, 0, array_fill_keys($suffixes, 'Our Qy')]);

    $countries3 = [...$countries2, $country('QY', '2099.1.1', 'Qy Land')];
    [$folder3] = $release(version: '2099.1.3', countries: $countries3, regions: ['QX' => $qxRegions, 'QZ' => $qzRegions]);
    (new PlaceImport(db: $db, dataset: new PlaceDataset(folder: $folder3)))->applyPackage();
    $check('[PI8] the release that has it again clears the mark', $rowOf($b)['source_retired'], null);
    $check('[PI9] later releases keep the earlier row retired, with its key', [$rowOf($dropped)['source_key'], $rowOf($dropped)['source_retired']], ['QT', gmdate('Y-m-d')]);

    // [PL1] Load regions: the shop's own region of QZ, then the download.
    $qzId = (int) $byKey('QZ')['id'];
    $shopRegion = $place(['parent_id' => $qzId, 'subdivision_code' => 'QZ-1'], 'Shop Qz one');
    $otherTags = array_values(array_filter(array_keys($languages), static fn (string $tag): bool => !str_starts_with($tag, 'en-')));
    [$folder4, $cdn4] = $release(version: '2099.1.4', countries: $countries3, regions: ['QX' => $qxRegions, 'QZ' => $qzRegions], languages: array_fill_keys($otherTags, ['QZ' => 'Qz in its language']));
    $calls = 0;
    $served = static function (string $url) use (&$cdn4, &$calls): string {
        $calls++;

        return $cdn4[$url] ?? throw new RuntimeException('HTTP 404');
    };
    $loading = new PlaceImport(db: $db, dataset: new PlaceDataset(folder: $folder4, fetch: $served));
    (new PlaceImport(db: $db, dataset: new PlaceDataset(folder: $folder4, fetch: $served)))->applyPackage();
    $calls = 0;
    $loaded = $loading->loadRegions(countryId: $qzId);
    PlaceTree::forget();
    $twelve = $byKey('QZ-12');
    $check('[PL1] ★ loading a country\'s regions downloads its file once, links the shop\'s own region by its code keeping its name, adds the other unpublished under its parent, named in English in every language',
        [$calls, $loaded['added'], $loaded['linked'], $rowOf($shopRegion)['source_key'], $namesOf($shopRegion), $twelve === null ? null : [(int) $twelve['parent_id'], (int) $twelve['state']], $twelve === null ? [] : $namesOf((int) $twelve['id'])],
        [1, 1, 1, 'QZ-1', array_fill_keys($suffixes, 'Shop Qz one'), [$shopRegion, 0], $english('Qz Twelve')]);
    // The shop's own loaded countries are owed against the suite's list, a later version than theirs: only QZ is read.
    $check('[PL1] ★ the country is noted as loaded from this version, and every content language other than English is owed its names',
        [\in_array('QZ', $loading->regionsOwed(), true), $loaded['languages']],
        [false, $otherTags]);
    $check('[PL1] ★ the names jobs are one a language, their scope its table suffix in lower case',
        [PlaceNamesJob::scopeFor('QQ-QQ'), array_values(array_diff(array_map(static fn (string $tag): string => PlaceNamesJob::scopeFor($tag), $otherTags), $scopes(PlaceNamesJob::NAME)))],
        ['places.names:qq_qq', []]);

    $qzPlaces = static fn (): int => (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_places') . " WHERE source_key LIKE 'QZ-%' OR id = " . $shopRegion)->loadResult();
    $again = $loading->loadRegions(countryId: $qzId);
    $check('[PL1] loading again adds nothing and keeps every id', [$again['added'], $qzPlaces(), (int) $byKey('QZ-12')['id']], [0, 2, (int) $twelve['id']]);
    $treeRows = $db->setQuery(
        'SELECT language, depth FROM ' . $db->quoteName(PlaceOrder::TABLE) . ' WHERE id_place = ' . (int) $twelve['id'],
    )->loadAssocList('language', 'depth') ?: [];
    ksort($treeRows);
    $wantedRows = array_fill_keys($suffixes, '2');
    ksort($wantedRows);
    $check('[PL1] ★ a region loaded takes its place in the order of every content language, at its depth',
        array_map('strval', $treeRows),
        $wantedRows);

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
    $check('[PL2] ★ a download that fails, brings another file or finds no file changes nothing and says which in plain words',
        [$downKind, str_contains($down, 'cdn.alfacommerce.gr could not be reached'), $otherKind, str_contains($other, 'sent another file'), $missingKind, str_contains($missing, 'is not on cdn.alfacommerce.gr (HTTP 404)'), $qzPlaces()],
        [PlaceDataUnavailable::UNREACHABLE, true, PlaceDataUnavailable::WRONG_FILE, true, PlaceDataUnavailable::MISSING, true, 2]);

    $answer = static function (int $status): string {
        try {
            return 'file:' . PlaceDataset::answerOf(status: $status, body: 'bytes', file: 'regions/QZ.json.gz');
        } catch (PlaceDataUnavailable $e) {
            return $e->kind;
        }
    };
    $check('[PL2] ★ an answer of the CDN: 200 is the file, 404 and any 4xx a file not on the CDN, a 5xx a CDN that could not be reached',
        [$answer(200), $answer(404), $answer(403), $answer(500), $answer(503), PlaceDataUnavailable::textKey(PlaceDataUnavailable::MISSING), PlaceDataUnavailable::regionsTextKey(PlaceDataUnavailable::MISSING)],
        ['file:bytes', PlaceDataUnavailable::MISSING, PlaceDataUnavailable::MISSING, PlaceDataUnavailable::UNREACHABLE, PlaceDataUnavailable::UNREACHABLE, 'COM_ALFA_PLACES_DATA_MISSING', 'COM_ALFA_PLACES_REGIONS_FAILED_MISSING']);

    // [PL3] a region.
    $notCountry = '';

    try {
        $loading->loadRegions(countryId: $e);
    } catch (RuntimeException $refusal) {
        $notCountry = $refusal->getMessage();
    }

    $check('[PL3] a region is not a country to load', str_contains($notCountry, 'not a country of the list'), true);

    // [PL4] a new version: QZ-2 and QZ-3 added by it, QZ-12 deleted by staff since the load, QZ-3 a code the shop gave a
    // place of its own meanwhile, and a place the shop made inside QZ-1.
    $twelveId = (int) $byKey('QZ-12')['id'];
    $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_places') . ' WHERE id = ' . $twelveId)->execute();
    $ownThree = $place(['parent_id' => $qzId, 'subdivision_code' => 'QZ-3'], 'Our three');
    $village = $place(['parent_id' => $shopRegion], 'Our village');
    $qzRegions5 = [...$qzRegions, $region('QZ-2', 'QZ', 1, 'QZ-2', '2099.1.5', 'Qz Two'), $region('QZ-3', 'QZ', 1, 'QZ-3', '2099.1.5', 'Qz Three')];
    [$folder5, $cdn5] = $release(version: '2099.1.5', countries: $countries3, regions: ['QX' => $qxRegions, 'QZ' => $qzRegions5]);
    $cdn4 = $cdn5;
    $renewing = new PlaceImport(db: $db, dataset: new PlaceDataset(folder: $folder5, fetch: $served));
    $applied5 = $renewing->applyPackage();
    $owedBefore = $renewing->regionsOwed();
    $renewed = $renewing->loadRegions(countryId: $qzId, renewal: true);
    PlaceTree::forget();
    $two = $byKey('QZ-2');
    $check('[PL4] ★ a new version owes the loaded country its regions, named in the update\'s report',
        [\in_array('QZ', $owedBefore, true), \in_array('Qz Land', $applied5['regions'], true)],
        [true, true]);
    $regionJob = (string) $db->setQuery(
        'SELECT payload FROM ' . $db->quoteName(Tasks::TABLE) . ' WHERE scope_key = ' . $db->quote(PlaceRegionsJob::scopeFor('QZ'))
        . ' AND state IN (' . $db->quote(Tasks::STATE_PENDING) . ', ' . $db->quote(Tasks::STATE_RUNNING) . ')',
    )->loadResult();
    $check('[PL4] ★ the renewal is one job a country, its scope the key in lower case, its payload the key as the list writes it',
        [PlaceRegionsJob::scopeFor('QZ'), \in_array('places.regions:qz', $scopes(PlaceRegionsJob::NAME), true), json_decode($regionJob, true)['country'] ?? null],
        ['places.regions:qz', true, 'QZ']);
    $check('[PL4] ★ the renewal adds what the version brought, unpublished, never a region staff deleted since, and keeps the shop\'s own names; the country is no longer owed',
        [$renewed['added'], $two === null ? null : [(int) $two['parent_id'], (int) $two['state']], $byKey('QZ-12'), $namesOf($shopRegion), \in_array('QZ', $renewing->regionsOwed(), true)],
        [1, [$qzId, 0], null, array_fill_keys($suffixes, 'Shop Qz one'), false]);
    $check('[PL4] ★ the renewal never touches a place of the shop\'s own: one holding a code the version brings stays alone, one inside a region of the list stays as it was',
        [$byKey('QZ-3'), $rowOf($ownThree)['source_key'], $namesOf($ownThree), $renewed['skipped'] >= 1, $rowOf($village)['source_key'], (int) $rowOf($village)['parent_id'], $namesOf($village)],
        [null, null, array_fill_keys($suffixes, 'Our three'), true, null, $shopRegion, array_fill_keys($suffixes, 'Our village')]);

    // [PL5] the sentences of a country whose regions did not come.
    $kinds = [PlaceDataUnavailable::UNREACHABLE, PlaceDataUnavailable::MISSING, PlaceDataUnavailable::WRONG_FILE, PlaceDataUnavailable::PACKAGE];
    $sentence = static fn (Language $language, string $key): string => sprintf($language->_($key), 'Qz Land', 'Qz Land');
    $lacking = static function (Language $language, array $words) use ($kinds, $sentence): array {
        $out = [];

        foreach ([...array_map(static fn (string $kind): string => PlaceDataUnavailable::regionsTextKey($kind), $kinds), 'COM_ALFA_PLACES_REGIONS_NONE'] as $key) {
            $text = $sentence($language, $key);

            foreach ($words as $word) {
                if (!str_contains($text, $word)) {
                    $out[] = $key . ' lacks ' . $word;
                }
            }
        }

        return $out;
    };
    $englishLanguage = Language::getInstance('en-GB');
    $englishLanguage->load('com_alfa', JPATH_ADMINISTRATOR);
    $check('[PL5] ★ every sentence of regions that did not come says that nothing changed, or nothing was added, and names New and the Parent Place, with the country',
        $lacking($englishLanguage, ['nothing', 'New', 'Parent Place', 'Qz Land']),
        []);

    $greekLanguage = Language::getInstance('el-GR');
    $greekLanguage->load('com_alfa', JPATH_ADMINISTRATOR, 'el-GR', false, false);

    if ($greekLanguage->hasKey('COM_ALFA_PLACES_REGIONS_FAILED_MISSING')) {
        $check('[PL5] ★ the same in Greek: «Νέο» and «Γονική περιοχή», with the country', $lacking($greekLanguage, ['τίποτα', '«Νέο»', '«Γονική περιοχή»', 'Qz Land']), []);
    } else {
        echo "  note [PL5] the Greek sentences are not installed on this site: the Greek readings are not taken\n";
    }

    // [PN2] languages by their titles, jobs by what they are about.
    $tagged = [];

    foreach (array_keys($languages) as $tag) {
        $title = MultilingualHelper::languageTitle(langCode: $tag);
        $covers = PlaceNamesJob::covers(scopeKey: PlaceNamesJob::scopeFor($tag));

        if ($title === '' || str_contains($title, $tag) || !str_contains($covers, $title) || str_contains($covers, $tag) || str_contains($covers, (string) $languages[$tag])) {
            $tagged[$tag] = [$title, $covers];
        }
    }

    $check('[PN2] ★ a content language is named by its title, never by its tag, and its names job says which language it is about', $tagged, []);
    $check('[PN2] ★ a regions job says which country it is about, by its name', str_contains(PlaceRegionsJob::covers(scopeKey: PlaceRegionsJob::scopeFor('QZ')), 'Qz Land'), true);

    // [PN1] a content language's names, from a file, in the language where the shop changed QX's name: written where
    // the list's text is still there (QU, a place of the list no one renamed), never over the shop's (QX there, QY, the
    // region QZ-1). The suite's own places make both conditions in that one language, so the arm means the same on a
    // site of one content language or of several.
    $import = new PlaceImport(db: $db, dataset: new PlaceDataset(folder: $folder5));
    $quId = (int) ($byKey('QU')['id'] ?? 0);
    $shopText = $namesOf($b)[$editedSuffix];
    $done = 0;
    $apply = static function (array $source, array $names) use ($import, $editedSuffix, &$done): void {
        for ($after = 0, $guard = 0; $guard < 100; $guard++) {
            $step = $import->applyLanguage(suffix: $editedSuffix, source: $source, names: $names, after: $after, limit: 500);
            $done += $step['written'];
            $after = $step['last'];

            if (!$step['more']) {
                break;
            }
        }
    };
    $apply(['kind' => 'cdn', 'id' => 'qq-QQ'], ['QU' => 'Qu in qq', 'QX' => 'Qx in qq', 'QY' => 'Qy in qq', 'QZ-1' => 'Qz one in qq']);
    $check('[PN1] ★ a language\'s names are written where the list\'s text is still there and never over the shop\'s',
        [$quId > 0, $namesOf($quId)[$editedSuffix], $namesOf($a)[$editedSuffix], $namesOf($b)[$editedSuffix], $namesOf($shopRegion)[$editedSuffix], $done >= 1],
        [true, 'Qu in qq', 'Our own Qx', $shopText, 'Shop Qz one', true]);

    $apply(['kind' => 'english', 'id' => ''], []);
    $check('[PN1] a language that reads English gets the English name where the list\'s text is still there, and keeps the shop\'s',
        [$namesOf($quId)[$editedSuffix], $namesOf($a)[$editedSuffix]],
        ['Qu Land', 'Our own Qx']);

    // [PS1] the installed extension names no source of the list, no licence of it and no locale code of it. The words
    // are encoded, so this file names them neither.
    $words = array_map('base64_decode', [
        'Lyg/PCFbQS1aYS16MC05K1wvXSljbGRyKD8hW0EtWmEtejAtOStcL10pL2k=',
        'L3VuaWNvZGUsPyBpbmNcYi9p',
        'L3VuaWNvZGUgbGljZW5bc2NdZS9p',
        'L3VuaWNvZGUtM1wuMC9p',
        'L3VuaWNvZGVcLm9yZy9p',
        'L2NvbW1vbiBsb2NhbGUgZGF0YS9p',
        'L3VuaWNvZGUgY29uc29ydGl1bS9p',
    ]);
    $locales = ['/\b[a-z]{2,3}_(?:Latn|Cyrl|Hant|Hans|Arab)\b/', '/\b[a-z]{2}_(?:419|001|150)\b/'];
    $roots = [
        JPATH_ADMINISTRATOR . '/components/com_alfa',
        JPATH_SITE . '/components/com_alfa',
        JPATH_API . '/components/com_alfa',
        JPATH_ROOT . '/media/com_alfa',
        ...(glob(JPATH_SITE . '/modules/mod_alfa*', GLOB_ONLYDIR) ?: []),
        ...(glob(JPATH_ADMINISTRATOR . '/modules/mod_alfa*', GLOB_ONLYDIR) ?: []),
        ...array_values(array_filter(glob(JPATH_PLUGINS . '/*/*', GLOB_ONLYDIR) ?: [], static fn (string $dir): bool => str_starts_with(basename(\dirname($dir)), 'alfa') || str_starts_with(basename($dir), 'alfa'))),
    ];
    $files = [
        ...(glob(JPATH_ADMINISTRATOR . '/language/*/*alfa*.ini') ?: []),
        ...(glob(JPATH_SITE . '/language/*/*alfa*.ini') ?: []),
    ];

    foreach ($roots as $root) {
        if (!is_dir($root)) {
            continue;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = $file->getPathname();

            if (!str_contains($path, '/vendor/') && !str_contains($path, '/node_modules/') && preg_match('/\.(php|ini|xml|json|js|mjs|css|txt|md|html|sql)$/i', $path) === 1 && $file->getSize() < 8_000_000) {
                $files[] = $path;
            }
        }
    }

    $mentions = [];

    foreach ($files as $path) {
        $text = (string) file_get_contents($path);
        $ours = preg_match('/\.(php|ini|xml|json)$/i', $path) === 1;

        foreach ([...$words, ...($ours ? $locales : [])] as $pattern) {
            if (preg_match($pattern, $text, $match) === 1) {
                $mentions[] = substr($path, \strlen(JPATH_ROOT) + 1) . ': ' . $match[0];
            }
        }
    }

    $check('[PS1] ★ no file of the installed extension names the source of the list, its licence or a locale code of it (' . \count($files) . ' files read)', [\count($files) > 100, $mentions], [true, []]);
} catch (\Throwable $e) {
    $check('the fixtures and the readings', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . failureAt($e), 'readings');
} finally {
    $app->getMessageQueue(true);
    $app->loadIdentity(new User(0));

    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $endRefused = $e->getMessage();
    }

    PlaceTree::forget();

    // The suite's lists, removed from the temporary directory.
    $files = is_dir($tmp) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) : [];

    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }

    is_dir($tmp) && rmdir($tmp);
}

$check('[T1] the sealed work ended clean: no row of the shop\'s changed and nothing was written outside this process\'s copies', $endRefused, '');

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] the suite\'s lists left the temporary directory', is_dir($tmp), false);
$check('[T1] no shop row was changed: the places and the runner\'s tables were this process\'s copies alone', ProcessSeam::untouched(), []);

echo "\nplaces import: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
