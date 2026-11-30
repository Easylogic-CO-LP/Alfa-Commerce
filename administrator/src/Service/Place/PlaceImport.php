<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Place;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Background\BackgroundWork;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\PlaceNamesJob;
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\ParameterType;
use RuntimeException;
use Throwable;

/**
 * The countries and regions list applied to the shop's places ({@see PlaceDataset}).
 *
 * WHAT IS KEPT. A place keeps its id: every address, order, price row and rule that names it keeps naming it. An
 * import never deletes a place, never moves one under another parent, never publishes or unpublishes one. A place the
 * list does not have (one staff made) is never read by an import. A name or a code the shop changed is never
 * overwritten.
 *
 * HOW A PLACE IS KNOWN. A place of the list carries its key (source_key: GR, GR-I), which never changes. A row without
 * a key is linked once, by its codes and never by its name: a country by its two letters when no other country of the
 * shop has them (or, for a row an earlier installation wrote with codes since changed, by that exact row,
 * {@see EarlierSeed}); a region by its ISO 3166-2 code inside its country.
 *
 * WHAT THE SHOP CHANGED. Each place keeps what the list last gave it (source_record, JSON): the list's English and
 * Greek names, its codes, and the name written in each content language. A name or a code still equal to what the list
 * gave is the list's, and follows the list; any other is the shop's and stays. When a row is first linked, its name is
 * the list's when it is one of the list's names (English or Greek) or one an earlier installation wrote; any other text
 * is the shop's.
 *
 * WHAT IS ADDED. A country, or a region the package carries, that the shop does not have is added unpublished: on a new
 * shop, on the first import of a shop, and later only when the list's version brings it (since), so a place staff
 * deleted is not brought back. Another country's regions are added when staff load them (loadRegions()). A new shop
 * starts with Greece published, as its installation always did.
 *
 * WHAT IS RETIRED. A place the list no longer has keeps its row, its names and its state, and is marked with the day
 * the shop learned it (source_retired); one the list has again is no longer marked. A row an earlier installation wrote
 * for a place that is no country of the list (EarlierSeed::DROPPED), still exactly as it was written, is such a place:
 * it takes its own two letters as its key and is marked retired, never counted as the shop's own.
 *
 * NAMES ARE PER LANGUAGE, in the places' language tables. The package carries English and Greek; another content
 * language's names arrive from the CDN in the background ({@see PlaceNamesJob}), and until they do its places carry
 * the English name.
 *
 * @since  2.3.0
 */
final class PlaceImport
{
    /**
     * The places table.
     *
     * @since  2.3.0
     */
    public const TABLE = '#__alfa_places';

    /**
     * The key column of the places' language tables.
     *
     * @since  2.3.0
     */
    public const LANG_PK = 'id_place';

    /**
     * The #__alfa_meta row of the list's version the shop applied: {"version": ..., "applied": UTC}.
     *
     * @since  2.3.0
     */
    public const META_RELEASE = 'places.release';

    /**
     * The #__alfa_meta row of the names per content language: {"<suffix>": {"version", "source", "at"} or with
     * "failed" and its reason when the last download did not bring them}.
     *
     * @since  2.3.0
     */
    public const META_NAMES = 'places.names';

    /**
     * The country a new shop starts with published, as its installation always did.
     *
     * @since  2.3.0
     */
    public const NEW_SHOP_PUBLISHED = 'GR';

    /**
     * Rows one statement writes.
     *
     * @since  2.3.0
     */
    private const ROWS_PER_WRITE = 200;

    /**
     * The shop's currencies, by code: code => id.
     *
     * @var array<string, int>|null
     *
     * @since  2.3.0
     */
    private ?array $currencies = null;

    /**
     * @param DatabaseDriver $db The shop's connection.
     * @param PlaceDataset $dataset The list.
     * @param array<int, array{0: string, 1: string, 2: string}> $earlierDropped The rows an earlier installation wrote
     *                                                                           that the list dropped, by id
     *                                                                           ({@see EarlierSeed::DROPPED}).
     *
     * @since  2.3.0
     */
    public function __construct(
        private readonly DatabaseDriver $db,
        private readonly PlaceDataset $dataset = new PlaceDataset(),
        private readonly array $earlierDropped = EarlierSeed::DROPPED,
    ) {
    }

    /**
     * Apply the package's list: the installation, every update and Clear everything run it. The countries and the
     * places the package carries below a country are linked, named, added and retired as the class description says,
     * in one transaction; a failure leaves every place as it was. A shop whose names are still in the places table
     * (an update from a version before the list) has them moved into the language tables first, in the same
     * transaction, and the column dropped after it. The content languages whose names come from the CDN are owed
     * their background job.
     *
     * @return array{version: string, converted: bool, linked: int, named: int, added: array<string, string>, kept: array<int, string>, retired: array<int, string>, own: int, ambiguous: array<string, int[]>, languages: string[]}
     *
     * @throws Throwable What ended the transaction; nothing was changed.
     *
     * @since  2.3.0
     */
    public function applyPackage(): array
    {
        $db = $this->db;
        $version = $this->dataset->version();
        $countries = $this->dataset->countries();
        $places = $this->dataset->places();
        $retiredKeys = $this->dataset->retired();
        $whole = $this->dataset->whole();
        $list = ['en' => $this->dataset->packageNames('en'), 'el' => $this->dataset->packageNames('el')];
        $languages = $this->languages();

        // DDL before the transaction: MySQL would commit it.
        MultilingualHelper::ensureLangSchema(tableName: self::TABLE, primaryColumnName: self::LANG_PK, fields: ['name']);
        $columns = array_map('strval', array_keys($db->getTableColumns(self::TABLE)));

        if (!\in_array('source_key', $columns, true) || !\in_array('source_record', $columns, true) || !\in_array('source_retired', $columns, true)) {
            throw new RuntimeException('The places table lacks the columns of the countries and regions list: install the package again.');
        }

        $hasName = \in_array('name', $columns, true);
        $previous = $this->appliedVersion();
        $report = ['version' => $version, 'converted' => $hasName, 'linked' => 0, 'named' => 0, 'added' => [], 'kept' => [], 'retired' => [], 'own' => 0, 'ambiguous' => [], 'languages' => []];

        $db->transactionStart(true);

        try {
            if ($hasName) {
                $this->copyNamesIntoLanguages(languages: $languages);
            }

            $newShop = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName(self::TABLE))->loadResult() === 0;
            $add = static fn (string $since): bool => $newShop || $previous === null || version_compare($since, $previous, '>');

            // The countries.
            $tops = $this->rows(where: '(' . $db->quoteName('parent_id') . ' = 0 OR ' . $db->quoteName('parent_id') . ' IS NULL)', withName: $hasName);
            $linkedCountries = $this->linkCountries(rows: $tops, countries: $countries, report: $report);
            $byKey = [];

            foreach ($tops as $row) {
                if ($row->source_key !== null) {
                    $byKey[$row->source_key] = $row;
                }
            }

            $current = $this->currentNames(ids: array_keys($tops), languages: $languages);

            // The rows an earlier installation wrote that are no country of the list: dropped by it, retired below.
            $this->linkDropped(rows: $tops, current: $current, countries: $countries, version: $version);

            foreach ($countries as $key => $country) {
                $row = $byKey[$key] ?? null;
                $names = ['en' => $list['en'][$key] ?? $key, 'el' => $list['el'][$key] ?? ($list['en'][$key] ?? $key)];

                if ($row === null) {
                    // A code more than one country of the shop holds is left to staff, never added a third time.
                    if (!isset($report['ambiguous'][$key]) && $add((string) ($country['since'] ?? $version))) {
                        $id = $this->addPlace(key: $key, data: $country, parentId: 0, names: $names, languages: $languages, state: $newShop && $key === self::NEW_SHOP_PUBLISHED ? 1 : 0, hasName: $hasName);
                        $byKey[$key] = (object) ['id' => $id, 'source_key' => $key];
                        $report['added'][$key] = $names['en'];
                    }

                    continue;
                }

                $this->settle(row: $row, key: $key, data: $country, names: $names, languages: $languages, current: $current, firstLink: isset($linkedCountries[$row->id]), report: $report);
            }

            // The places the package carries below a country, inside the countries of the shop that are the list's.
            $parents = array_values(array_unique(array_map(static fn (array $place): string => (string) $place['parent'], $places)));
            $parentIds = array_values(array_filter(array_map(static fn (string $key): int => (int) ($byKey[$key]->id ?? 0), $parents)));
            $inside = $parentIds === [] ? [] : $this->rows(
                where: '(' . $db->quoteName('parent_id') . ' IN (' . implode(',', $parentIds) . ') OR ' . $db->quoteName('source_key') . ' IN (' . implode(',', array_map([$db, 'quote'], array_keys($places))) . '))',
                withName: $hasName,
            );
            $current = $this->currentNames(ids: array_keys($inside), languages: $languages);

            foreach ($places as $key => $place) {
                $parent = $byKey[(string) $place['parent']] ?? null;
                $names = ['en' => $list['en'][$key] ?? $key, 'el' => $list['el'][$key] ?? ($list['en'][$key] ?? $key)];
                $row = $this->linkPlace(rows: $inside, key: $key, code: (string) $place['code'], parentId: (int) ($parent->id ?? 0), report: $report);

                if ($row !== null) {
                    $this->settle(row: $row, key: $key, data: $place, names: $names, languages: $languages, current: $current, firstLink: !empty($row->linkedNow), report: $report);

                    continue;
                }

                if ($parent !== null && !isset($report['ambiguous'][$key]) && $add((string) ($place['since'] ?? $version))) {
                    $id = $this->addPlace(key: $key, data: $place, parentId: (int) $parent->id, names: $names, languages: $languages, state: 0, hasName: $hasName);
                    $inside[$id] = (object) ['id' => $id, 'source_key' => $key, 'parent_id' => (int) $parent->id];
                    $report['added'][$key] = $names['en'];
                }
            }

            // Retired: a country the list no longer has, a place of a country the package carries whole that it no
            // longer has, and every key the list names retired; marked again when it comes back.
            $keep = $countries + $places;
            $retire = [];
            $back = [];

            foreach ([...$tops, ...$inside] as $row) {
                $key = $row->source_key ?? null;

                if ($key === null) {
                    continue;
                }

                $wholeCountryPlace = str_contains($key, '-') && \in_array(substr($key, 0, 2), $whole, true);
                $gone = isset($retiredKeys[$key]) || (!isset($keep[$key]) && (!str_contains($key, '-') || $wholeCountryPlace));

                if ($gone && ($row->source_retired ?? null) === null) {
                    $retire[] = (int) $row->id;
                } elseif (isset($keep[$key]) && ($row->source_retired ?? null) !== null) {
                    $back[] = (int) $row->id;
                }
            }

            $this->markRetired(retire: $retire, back: $back);

            if ($retire !== []) {
                $report['retired'] = PlaceTree::names(placeIds: $retire) + array_fill_keys($retire, '');
            }

            $report['own'] = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName(self::TABLE) . ' WHERE ' . $db->quoteName('source_key') . ' IS NULL')->loadResult();

            // The names of the content languages the package names in full: written above.
            foreach ($languages as $suffix => $source) {
                if ($source['kind'] !== 'cdn') {
                    $this->recordLanguage(suffix: $suffix, entry: ['version' => $version, 'source' => $source['kind'] === 'package' ? $source['id'] : 'en']);
                }
            }

            $this->writeMeta(name: self::META_RELEASE, value: ['version' => $version, 'applied' => gmdate('Y-m-d H:i:s')]);
            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        PlaceTree::forget();

        // The names are in the language tables now; the column goes after the commit (DDL).
        if ($hasName) {
            $db->setQuery('ALTER TABLE ' . $db->quoteName(self::TABLE) . ' DROP COLUMN ' . $db->quoteName('name'))->execute();
        }

        $report['languages'] = $this->oweNames(onlyOwed: true);

        return $report;
    }

    /**
     * Load a country's regions: every place of the list inside it that the shop lacks is added, unpublished, under its
     * parent; the ones it has are linked, named and retired as the class description says. Nothing is published:
     * staff publish the regions they sell to. A country the package carries whole (Greece, Cyprus) needs no download;
     * another's file is downloaded first, outside the transaction, and a download that fails changes nothing. The
     * content languages whose names come from the CDN are owed their background job, for the new places.
     *
     * @param int $countryId The country (a place with no parent, of the list).
     *
     * @return array{country: string, total: int, added: int, linked: int, named: int, kept: int, retired: int, skipped: int, downloaded: bool, languages: string[]}
     *
     * @throws PlaceDataUnavailable When the regions could not be downloaded or are not the list's file.
     * @throws RuntimeException When the place is not a country of the list.
     * @throws Throwable What ended the transaction; nothing was changed.
     *
     * @since  2.3.0
     */
    public function loadRegions(int $countryId): array
    {
        $db = $this->db;
        $rows = $this->rows(where: $db->quoteName('id') . ' = ' . $countryId, withName: false);
        $country = $rows[$countryId] ?? null;
        $label = PlaceTree::name(placeId: $countryId) ?? ('#' . $countryId);

        if ($country === null || (int) $country->parent_id !== 0 || $country->source_key === null) {
            throw new RuntimeException(\sprintf('%s is not a country of the list: only a country of the list loads its regions.', $label));
        }

        $key = (string) $country->source_key;
        $downloaded = $this->dataset->regionsNeedDownload(country: $key);
        $data = $this->dataset->regions(country: $key);
        $languages = $this->languages();
        $report = ['country' => $label, 'total' => \count($data['places']), 'added' => 0, 'linked' => 0, 'named' => 0, 'kept' => [], 'retired' => [], 'ambiguous' => [], 'skipped' => 0, 'downloaded' => $downloaded, 'languages' => []];

        // DDL before the transaction: MySQL would commit it.
        MultilingualHelper::ensureLangSchema(tableName: self::TABLE, primaryColumnName: self::LANG_PK, fields: ['name']);
        $db->transactionStart(true);

        try {
            $inside = $this->descendants(countryId: $countryId);
            $current = $this->currentNames(ids: array_keys($inside), languages: $languages);
            $ids = [$key => $countryId];

            foreach ($inside as $row) {
                if ($row->source_key !== null) {
                    $ids[$row->source_key] = (int) $row->id;
                }
            }

            foreach ($data['places'] as $placeKey => $place) {
                $names = ['en' => $data['names']['en'][$placeKey] ?? $placeKey, 'el' => $data['names']['el'][$placeKey] ?? ($data['names']['en'][$placeKey] ?? $placeKey)];
                $row = $this->linkPlace(rows: $inside, key: $placeKey, code: (string) $place['code'], parentId: null, report: $report);

                if ($row !== null) {
                    $ids[$placeKey] = (int) $row->id;
                    $this->settle(row: $row, key: $placeKey, data: $place, names: $names, languages: $languages, current: $current, firstLink: !empty($row->linkedNow), report: $report);

                    continue;
                }

                $parentId = $ids[(string) $place['parent']] ?? 0;

                // No parent in the shop, or a code more than one of its places holds: left to staff.
                if ($parentId <= 0 || isset($report['ambiguous'][$placeKey])) {
                    $report['skipped']++;

                    continue;
                }

                $ids[$placeKey] = $this->addPlace(key: $placeKey, data: $place, parentId: $parentId, names: $names, languages: $languages, state: 0, hasName: false);
                $report['added']++;
            }

            $retire = [];
            $back = [];

            foreach ($inside as $row) {
                if ($row->source_key === null) {
                    continue;
                }

                if (!isset($data['places'][$row->source_key]) && $row->source_retired === null) {
                    $retire[] = (int) $row->id;
                } elseif (isset($data['places'][$row->source_key]) && $row->source_retired !== null) {
                    $back[] = (int) $row->id;
                }
            }

            $this->markRetired(retire: $retire, back: $back);
            $report['retired'] = \count($retire);
            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        PlaceTree::forget();
        $report['kept'] = \count($report['kept']);
        $report['languages'] = $this->oweNames(onlyOwed: false);

        return $report;
    }

    /**
     * Write one content language's names into up to $limit places of the list after $after, in the order of their
     * ids: the background job's step ({@see PlaceNamesJob}). A name the shop changed stays.
     *
     * @param string $suffix The language's table suffix (el_gr).
     * @param array{kind: string, id: string} $source Where its names come from ({@see PlaceDataset::languageSource()}).
     * @param array<string, string> $names The downloaded names, by key, for a source of the CDN; empty otherwise.
     * @param int $after The last place done.
     * @param int $limit The most places of this step.
     *
     * @return array{last: int, written: int, more: bool}
     *
     * @throws Throwable What ended the step's transaction; the step's places are as they were.
     *
     * @since  2.3.0
     */
    public function applyLanguage(string $suffix, array $source, array $names, int $after, int $limit): array
    {
        $db = $this->db;
        $languages = [$suffix => $source];
        $rows = $this->rows(
            where: $db->quoteName('source_key') . ' IS NOT NULL AND ' . $db->quoteName('id') . ' > ' . $after,
            withName: false,
            limit: max(1, $limit),
        );

        if ($rows === []) {
            return ['last' => $after, 'written' => 0, 'more' => false];
        }

        $current = $this->currentNames(ids: array_keys($rows), languages: $languages);
        $written = 0;
        $db->transactionStart(true);

        try {
            $writes = [];

            foreach ($rows as $id => $row) {
                $record = self::record(row: $row);
                $list = (array) ($record['list'] ?? []);
                $target = match ($source['kind']) {
                    'package' => (string) ($list[$source['id']] ?? $list['en'] ?? ''),
                    'cdn' => (string) ($names[$row->source_key] ?? $list['en'] ?? ''),
                    default => (string) ($list['en'] ?? ''),
                };

                if ($target === '') {
                    continue;
                }

                $now = $current[$suffix][$id] ?? '';

                if (self::unedited(current: $now, sent: $record['names'][$suffix] ?? null, list: $list) && $now !== $target) {
                    $writes[$id] = $target;
                }

                if (($record['names'][$suffix] ?? null) !== $target) {
                    $record['names'][$suffix] = $target;
                    $this->writeRecord(id: $id, record: $record);
                }
            }

            $this->writeNames(suffix: $suffix, names: $writes);
            $written = \count($writes);
            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        return ['last' => (int) array_key_last($rows), 'written' => $written, 'more' => \count($rows) >= $limit];
    }

    /**
     * Ask the background job of the names for the content languages that need them: every language whose names come
     * from the CDN, or only those not yet given this version's names (or whose last download failed).
     *
     * @param bool $onlyOwed Only the languages not yet given this version's names.
     *
     * @return string[] The language tags asked for.
     *
     * @since  2.3.0
     */
    public function oweNames(bool $onlyOwed): array
    {
        $applied = $this->readMeta(name: self::META_NAMES);
        $version = $this->dataset->version();
        $asked = [];

        foreach (MultilingualHelper::publishedLanguages() as $tag => $suffix) {
            if ($this->dataset->languageSource(tag: $tag)['kind'] !== 'cdn') {
                continue;
            }

            $entry = (array) ($applied[$suffix] ?? []);

            if ($onlyOwed && ($entry['version'] ?? null) === $version && !isset($entry['failed'])) {
                continue;
            }

            PlaceNamesJob::enqueueFor(suffix: $suffix);
            $asked[] = $tag;
        }

        return $asked;
    }

    /**
     * Ask the background job of the names for content languages the shop just added: their places get their names in
     * them (from the package, from the CDN, or English where the list has none).
     *
     * @param string[] $suffixes The languages' table suffixes.
     *
     * @since  2.3.0
     */
    public static function oweNamesFor(array $suffixes): void
    {
        foreach (array_unique(array_filter(array_map('strval', $suffixes))) as $suffix) {
            PlaceNamesJob::enqueueFor(suffix: MultilingualHelper::normaliseTag(tag: $suffix));
        }
    }

    /**
     * Note what the names of one content language came to: the version and its source, or why its download failed.
     *
     * @param string $suffix The language's table suffix.
     * @param array<string, string> $entry version and source, or failed and at.
     *
     * @since  2.3.0
     */
    public function recordLanguage(string $suffix, array $entry): void
    {
        $applied = $this->readMeta(name: self::META_NAMES);
        $applied[$suffix] = $entry + ['at' => gmdate('Y-m-d H:i:s')];
        ksort($applied);
        $this->writeMeta(name: self::META_NAMES, value: $applied);
    }

    /**
     * What the names of each content language came to, by table suffix.
     *
     * @return array<string, array<string, string>>
     *
     * @since  2.3.0
     */
    public function languagesApplied(): array
    {
        return $this->readMeta(name: self::META_NAMES);
    }

    /**
     * The version of the list the shop applied, or null when it applied none.
     *
     * @since  2.3.0
     */
    public function appliedVersion(): ?string
    {
        $release = $this->readMeta(name: self::META_RELEASE);

        return \is_string($release['version'] ?? null) ? $release['version'] : null;
    }

    /**
     * Whether a name in one language is still the list's: empty, what the list last wrote there, or (in a language the
     * list never wrote) one of its names.
     *
     * @param string $current The name stored now.
     * @param string|null $sent What the list last wrote in that language; null when it never did.
     * @param array<string, string> $list The list's English and Greek names.
     *
     * @since  2.3.0
     */
    public static function unedited(string $current, ?string $sent, array $list): bool
    {
        if ($current === '') {
            return true;
        }

        return $sent !== null ? $current === $sent : \in_array($current, array_values(array_filter($list, 'is_string')), true);
    }

    /**
     * The content languages, by table suffix, with where each one's names come from.
     *
     * @return array<string, array{kind: string, id: string}>
     *
     * @since  2.3.0
     */
    private function languages(): array
    {
        $languages = [];

        foreach (MultilingualHelper::publishedLanguages() as $tag => $suffix) {
            $languages[$suffix] = $this->dataset->languageSource(tag: $tag);
        }

        return $languages;
    }

    /**
     * Move the names still in the places table into every content language's table, where that language has no
     * name for the place yet: one statement a language. Run again, it writes nothing.
     *
     * @param array<string, array{kind: string, id: string}> $languages The content languages.
     *
     * @since  2.3.0
     */
    private function copyNamesIntoLanguages(array $languages): void
    {
        $db = $this->db;

        foreach (array_keys($languages) as $suffix) {
            $table = $db->quoteName(self::TABLE . '_' . $suffix);
            $db->setQuery(
                'INSERT INTO ' . $table . ' (' . $db->quoteName(self::LANG_PK) . ', ' . $db->quoteName('name') . ')'
                . ' SELECT p.' . $db->quoteName('id') . ', p.' . $db->quoteName('name') . ' FROM ' . $db->quoteName(self::TABLE) . ' AS p'
                . ' LEFT JOIN ' . $table . ' AS l ON l.' . $db->quoteName(self::LANG_PK) . ' = p.' . $db->quoteName('id')
                . ' WHERE l.' . $db->quoteName(self::LANG_PK) . ' IS NULL',
            )->execute();
        }
    }

    /**
     * Link the countries of the shop without a key: by their two letters when exactly one country of the shop has
     * them and no country is linked to that key, else by the exact row an earlier installation wrote.
     *
     * @param array<int, object> $rows The shop's countries, by id; the ones linked get their key.
     * @param array<string, array> $countries The list's countries, by key.
     * @param array $report The import's report.
     *
     * @return array<int, true> The ids linked now.
     *
     * @since  2.3.0
     */
    private function linkCountries(array &$rows, array $countries, array &$report): array
    {
        $taken = [];
        $byCode = [];

        foreach ($rows as $row) {
            if ($row->source_key !== null) {
                $taken[$row->source_key] = true;
            } else {
                $byCode[strtoupper(trim((string) $row->code2))][] = (int) $row->id;
            }
        }

        $linked = [];

        foreach ($countries as $key => $country) {
            if (isset($taken[$key])) {
                continue;
            }

            $candidates = $byCode[$key] ?? [];

            if (\count($candidates) > 1) {
                $report['ambiguous'][$key] = $candidates;

                continue;
            }

            if ($candidates === []) {
                // A row an earlier installation wrote with codes since changed: that exact row only.
                foreach (EarlierSeed::COUNTRIES[$key] ?? [] as [$name, $code2, $code3]) {
                    if ($code2 === $key) {
                        continue;
                    }

                    $exact = array_filter(
                        $byCode[$code2] ?? [],
                        static fn (int $id): bool => (string) ($rows[$id]->name ?? '') === $name && (string) $rows[$id]->code3 === $code3,
                    );

                    if (\count($exact) === 1 && !isset($countries[$code2])) {
                        $candidates = array_values($exact);

                        break;
                    }
                }
            }

            if (\count($candidates) !== 1) {
                continue;
            }

            $id = $candidates[0];
            $this->db->setQuery(
                $this->db->getQuery(true)
                    ->update($this->db->quoteName(self::TABLE))
                    ->set($this->db->quoteName('source_key') . ' = :key')
                    ->where($this->db->quoteName('id') . ' = ' . $id)
                    ->bind(':key', $key),
            )->execute();
            $rows[$id]->source_key = $key;
            $rows[$id]->linkedNow = true;
            $taken[$key] = true;
            $linked[$id] = true;
            $report['linked']++;
        }

        return $linked;
    }

    /**
     * Give the rows an earlier installation wrote that are no country of the list ({@see EarlierSeed::DROPPED}) their
     * two letters as their key, with what that installation gave them, when a row is still exactly so: the same id,
     * two letters and name (in the places table while that column is there, else in every content language that names
     * it), its key taken by no other row and by no country of the list. The import then marks it retired, as a place
     * the list dropped; its names, state and parent stay. A row the shop renamed stays the shop's own.
     *
     * @param array<int, object> $rows The shop's countries, by id; the ones linked get their key.
     * @param array<string, array<int, string>> $current The names stored now, by language and id.
     * @param array<string, array> $countries The list's countries, by key.
     * @param string $version The list's version.
     *
     * @since  2.3.0
     */
    private function linkDropped(array &$rows, array $current, array $countries, string $version): void
    {
        $taken = [];

        foreach ($rows as $row) {
            if ($row->source_key !== null) {
                $taken[$row->source_key] = true;
            }
        }

        foreach ($this->earlierDropped as $id => [$name, $code2, $code3]) {
            $row = $rows[$id] ?? null;

            if ($row === null || $row->source_key !== null || isset($taken[$code2]) || isset($countries[$code2])
                || strtoupper(trim((string) $row->code2)) !== $code2) {
                continue;
            }

            $named = array_filter(array_map(static fn (array $byId): string => $byId[$id] ?? '', $current), static fn (string $text): bool => $text !== '');
            $held = isset($row->name) ? [(string) $row->name] : array_values($named);

            if ($held === [] || array_filter($held, static fn (string $text): bool => $text !== $name) !== []) {
                continue;
            }

            $record = [
                'v' => $version,
                'list' => ['en' => $name, 'el' => $name],
                'codes' => ['code2' => $code2, 'code3' => $code3],
                'names' => array_map(static fn (): string => $name, $named),
            ];
            $this->update(id: (int) $id, set: ['source_key' => $code2, 'source_record' => json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            $row->source_key = $code2;
            $taken[$code2] = true;
        }
    }

    /**
     * The row of a place of the list: the one with its key, else the one row without a key that has its code (inside
     * the parent given, or anywhere among the rows), which is linked now.
     *
     * @param array<int, object> $rows The rows to look in, by id; the one linked gets its key.
     * @param string $key The place's key.
     * @param string $code Its ISO 3166-2 code.
     * @param int|null $parentId The parent its row must sit in; null for any row given.
     * @param array $report The import's report.
     *
     * @since  2.3.0
     */
    private function linkPlace(array &$rows, string $key, string $code, ?int $parentId, array &$report): ?object
    {
        foreach ($rows as $row) {
            if ($row->source_key === $key) {
                return $row;
            }
        }

        if ($parentId === 0) {
            return null;
        }

        $candidates = array_values(array_filter(
            $rows,
            static fn (object $row): bool => $row->source_key === null
                && strtoupper(trim((string) ($row->subdivision_code ?? ''))) === $code
                && ($parentId === null || (int) $row->parent_id === $parentId),
        ));

        if (\count($candidates) !== 1) {
            if (\count($candidates) > 1) {
                $report['ambiguous'][$key] = array_map(static fn (object $row): int => (int) $row->id, $candidates);
            }

            return null;
        }

        $row = $candidates[0];
        $this->db->setQuery(
            $this->db->getQuery(true)
                ->update($this->db->quoteName(self::TABLE))
                ->set($this->db->quoteName('source_key') . ' = :key')
                ->where($this->db->quoteName('id') . ' = ' . (int) $row->id)
                ->bind(':key', $key),
        )->execute();
        $row->source_key = $key;
        $row->linkedNow = true;
        $rows[(int) $row->id] = $row;
        $report['linked']++;

        return $row;
    }

    /**
     * Bring one place of the list to the list: its codes and its name in each content language where they are still
     * the list's, then what the list gave it, recorded.
     *
     * @param object $row The row.
     * @param string $key Its key.
     * @param array $data The list's record of it: code2 and code3 for a country, code for a place below one.
     * @param array{en: string, el: string} $names The list's English and Greek names.
     * @param array<string, array{kind: string, id: string}> $languages The content languages.
     * @param array<string, array<int, string>> $current The names stored now, by language and id.
     * @param bool $firstLink Whether the row was linked by this run.
     * @param array $report The import's report.
     *
     * @since  2.3.0
     */
    private function settle(object $row, string $key, array $data, array $names, array $languages, array $current, bool $firstLink, array &$report): void
    {
        $id = (int) $row->id;
        $record = self::record(row: $row);
        $country = !str_contains($key, '-');
        $set = [];

        // The codes.
        if ($country) {
            $now = [strtoupper(trim((string) $row->code2)), strtoupper(trim((string) $row->code3))];
            $want = [(string) $data['code2'], (string) $data['code3']];
            $listed = $firstLink
                ? ($now === $want || \in_array($now, array_map(static fn (array $seed): array => [$seed[1], $seed[2]], EarlierSeed::COUNTRIES[$key] ?? []), true))
                : $now === [(string) ($record['codes']['code2'] ?? ''), (string) ($record['codes']['code3'] ?? '')];

            if ($listed && $now !== $want) {
                $set['code2'] = $want[0];
                $set['code3'] = $want[1];
            }

            $record['codes'] = ['code2' => $want[0], 'code3' => $want[1]];
        } else {
            $now = strtoupper(trim((string) ($row->subdivision_code ?? '')));
            $want = (string) $data['code'];
            $listed = $firstLink || $now === (string) ($record['codes']['code'] ?? '');

            if ($listed && $now !== $want) {
                $set['subdivision_code'] = $want;
            }

            $record['codes'] = ['code' => $want];
        }

        // The names: on the first link, the text the row held is the list's when it is one of the list's names or one
        // an earlier installation wrote; after it, each language by what the list last wrote there.
        $held = $firstLink ? self::heldText(row: $row, current: $current) : null;
        $listText = $held === null || \in_array($held, [$names['en'], $names['el'], ...EarlierSeed::names($key)], true);
        $kept = false;

        foreach ($languages as $suffix => $source) {
            $target = $source['kind'] === 'package' ? $names[$source['id']] : $names['en'];
            $now = $current[$suffix][$id] ?? '';
            $sent = $record['names'][$suffix] ?? null;

            // A language the CDN names is its download's ({@see PlaceNamesJob}): here it is only given English while
            // the place has no name in it.
            if ($source['kind'] === 'cdn' && $now !== '' && !($firstLink && $listText)) {
                continue;
            }

            $unedited = $firstLink ? $listText || $now === '' : self::unedited(current: $now, sent: $sent, list: $record['list'] ?? []);

            if ($unedited && $now !== $target) {
                $this->writeNames(suffix: $suffix, names: [$id => $target]);
                $report['named']++;
            } elseif (!$unedited) {
                $kept = true;
            }

            $record['names'][$suffix] = $target;
        }

        if ($kept) {
            $report['kept'][$id] = $current[array_key_first($languages) ?? ''][$id] ?? (string) ($row->name ?? '');
        }

        $record['list'] = $names;
        $record['v'] = $this->dataset->version();
        $set['source_record'] = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->update(id: $id, set: $set);
    }

    /**
     * The text a row held before it was linked: its name in the places table while that column is there, else its
     * name in the first content language.
     *
     * @param object $row The row.
     * @param array<string, array<int, string>> $current The names stored now, by language and id.
     *
     * @since  2.3.0
     */
    private static function heldText(object $row, array $current): string
    {
        if (isset($row->name)) {
            return (string) $row->name;
        }

        foreach ($current as $names) {
            if (($names[(int) $row->id] ?? '') !== '') {
                return $names[(int) $row->id];
            }
        }

        return '';
    }

    /**
     * Add a place of the list, with its names in every content language and what the list gave it.
     *
     * @param string $key Its key.
     * @param array $data The list's record of it.
     * @param int $parentId Its parent; 0 for a country.
     * @param array{en: string, el: string} $names The list's English and Greek names.
     * @param array<string, array{kind: string, id: string}> $languages The content languages.
     * @param int $state 0, or 1 for the country a new shop starts with published.
     * @param bool $hasName Whether the places table still holds a name column.
     *
     * @return int The new place's id.
     *
     * @since  2.3.0
     */
    private function addPlace(string $key, array $data, int $parentId, array $names, array $languages, int $state, bool $hasName): int
    {
        $country = $parentId === 0;
        $record = ['v' => $this->dataset->version(), 'list' => $names, 'codes' => $country ? ['code2' => (string) $data['code2'], 'code3' => (string) $data['code3']] : ['code' => (string) $data['code']], 'names' => []];
        $written = [];

        foreach ($languages as $suffix => $source) {
            $written[$suffix] = $source['kind'] === 'package' ? $names[$source['id']] : $names['en'];
            $record['names'][$suffix] = $written[$suffix];
        }

        $row = (object) [
            'code2' => $country ? (string) $data['code2'] : '',
            'code3' => $country ? (string) $data['code3'] : '',
            'subdivision_code' => $country ? null : (string) $data['code'],
            'currency_id' => $country ? $this->currencyId(code: (string) ($data['currency'] ?? '')) : 0,
            'parent_id' => $parentId,
            'state' => $state,
            'ordering' => 0,
            'created_by' => 0,
            'modified_by' => 0,
            'source_key' => $key,
            'source_record' => json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];

        if ($hasName) {
            $row->name = $names['en'];
        }

        $this->db->insertObject(self::TABLE, $row, 'id');
        $id = (int) $row->id;

        foreach ($written as $suffix => $text) {
            $this->writeNames(suffix: $suffix, names: [$id => $text]);
        }

        return $id;
    }

    /**
     * Mark places retired today, and no longer retired.
     *
     * @param int[] $retire The places the list no longer has.
     * @param int[] $back The places it has again.
     *
     * @since  2.3.0
     */
    private function markRetired(array $retire, array $back): void
    {
        $db = $this->db;

        if ($retire !== []) {
            $db->setQuery(
                'UPDATE ' . $db->quoteName(self::TABLE) . ' SET ' . $db->quoteName('source_retired') . ' = UTC_DATE()'
                . ' WHERE ' . $db->quoteName('id') . ' IN (' . implode(',', array_map('intval', $retire)) . ') AND ' . $db->quoteName('source_retired') . ' IS NULL',
            )->execute();
        }

        if ($back !== []) {
            $db->setQuery(
                'UPDATE ' . $db->quoteName(self::TABLE) . ' SET ' . $db->quoteName('source_retired') . ' = NULL'
                . ' WHERE ' . $db->quoteName('id') . ' IN (' . implode(',', array_map('intval', $back)) . ')',
            )->execute();
        }
    }

    /**
     * Rows of the places table, by id: id, parent, state, codes, key, retired and record (and the name while that
     * column is there).
     *
     * @param string $where The condition, quoted.
     * @param bool $withName Read the name column too.
     * @param int $limit The most rows, in the order of their ids; 0 for every one.
     *
     * @return array<int, object>
     *
     * @since  2.3.0
     */
    private function rows(string $where, bool $withName, int $limit = 0): array
    {
        $db = $this->db;
        $columns = ['id', 'state', 'code2', 'code3', 'subdivision_code', 'source_key', 'source_retired', 'source_record'];

        if ($withName) {
            $columns[] = 'name';
        }

        $query = $db->getQuery(true)
            ->select($db->quoteName($columns))
            ->select('COALESCE(' . $db->quoteName('parent_id') . ', 0) AS ' . $db->quoteName('parent_id'))
            ->from($db->quoteName(self::TABLE))
            ->where($where)
            ->order($db->quoteName('id'));
        $rows = [];

        foreach ($db->setQuery($query, 0, $limit)->loadObjectList() ?: [] as $row) {
            $row->id = (int) $row->id;
            $row->parent_id = (int) $row->parent_id;
            $row->source_key = $row->source_key === null || $row->source_key === '' ? null : (string) $row->source_key;
            $rows[$row->id] = $row;
        }

        return $rows;
    }

    /**
     * Every place inside a country, at any depth, by id: one read per level on the parent key.
     *
     * @param int $countryId The country.
     *
     * @return array<int, object>
     *
     * @since  2.3.0
     */
    private function descendants(int $countryId): array
    {
        $found = [];
        $level = [$countryId];

        for ($depth = 0; $level !== [] && $depth < PlaceTree::DEPTH; $depth++) {
            $rows = $this->rows(where: $this->db->quoteName('parent_id') . ' IN (' . implode(',', $level) . ')', withName: false);
            $level = array_values(array_diff(array_keys($rows), array_keys($found)));
            $found += $rows;
        }

        return $found;
    }

    /**
     * The names stored now of these places, by language suffix and id.
     *
     * @param int[] $ids The places.
     * @param array<string, mixed> $languages The content languages, by suffix.
     *
     * @return array<string, array<int, string>>
     *
     * @since  2.3.0
     */
    private function currentNames(array $ids, array $languages): array
    {
        $db = $this->db;
        $names = [];

        foreach (array_keys($languages) as $suffix) {
            $names[$suffix] = [];

            foreach (array_chunk(array_map('intval', $ids), self::ROWS_PER_WRITE * 5) as $chunk) {
                $rows = $db->setQuery(
                    $db->getQuery(true)
                        ->select($db->quoteName([self::LANG_PK, 'name']))
                        ->from($db->quoteName(self::TABLE . '_' . $suffix))
                        ->whereIn($db->quoteName(self::LANG_PK), $chunk),
                )->loadAssocList(self::LANG_PK, 'name') ?: [];

                foreach ($rows as $id => $name) {
                    $names[$suffix][(int) $id] = (string) $name;
                }
            }
        }

        return $names;
    }

    /**
     * Write names into one language's table, the rows made where missing.
     *
     * @param string $suffix The language's table suffix.
     * @param array<int, string> $names Place id => name.
     *
     * @since  2.3.0
     */
    private function writeNames(string $suffix, array $names): void
    {
        $db = $this->db;

        foreach (array_chunk($names, self::ROWS_PER_WRITE, true) as $chunk) {
            $values = [];

            foreach ($chunk as $id => $name) {
                $values[] = '(' . (int) $id . ', ' . $db->quote(mb_substr((string) $name, 0, 255)) . ')';
            }

            $db->setQuery(
                'INSERT INTO ' . $db->quoteName(self::TABLE . '_' . $suffix) . ' (' . $db->quoteName(self::LANG_PK) . ', ' . $db->quoteName('name') . ')'
                . ' VALUES ' . implode(', ', $values)
                . ' ON DUPLICATE KEY UPDATE ' . $db->quoteName('name') . ' = VALUES(' . $db->quoteName('name') . ')',
            )->execute();

            foreach (array_keys($chunk) as $id) {
                MultilingualHelper::forget(tableName: self::TABLE, id: (int) $id);
            }
        }
    }

    /**
     * Update columns of one place.
     *
     * @param int $id The place.
     * @param array<string, string|null> $set Column => value.
     *
     * @since  2.3.0
     */
    private function update(int $id, array $set): void
    {
        if ($set === []) {
            return;
        }

        $db = $this->db;
        $query = $db->getQuery(true)->update($db->quoteName(self::TABLE))->where($db->quoteName('id') . ' = ' . $id);
        $n = 0;

        foreach ($set as $column => $value) {
            $query->set($db->quoteName($column) . ' = :v' . $n);
            $query->bind(':v' . $n, $set[$column], $value === null ? ParameterType::NULL : ParameterType::STRING);
            $n++;
        }

        $db->setQuery($query)->execute();
    }

    /**
     * Write what the list gave a place.
     *
     * @param int $id The place.
     * @param array $record The record.
     *
     * @since  2.3.0
     */
    private function writeRecord(int $id, array $record): void
    {
        $this->update(id: $id, set: ['source_record' => json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }

    /**
     * What the list gave a row, decoded; empty for a row it gave nothing.
     *
     * @param object $row The row.
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    private static function record(object $row): array
    {
        $record = json_decode((string) ($row->source_record ?? ''), true);

        return \is_array($record) ? $record : [];
    }

    /**
     * The shop's currency of an ISO 4217 code, or 0 when it has none.
     *
     * @param string $code The code.
     *
     * @since  2.3.0
     */
    private function currencyId(string $code): int
    {
        if ($this->currencies === null) {
            $db = $this->db;
            $this->currencies = array_map('intval', $db->setQuery(
                'SELECT ' . $db->quoteName('code') . ', MIN(' . $db->quoteName('id') . ') AS ' . $db->quoteName('id')
                . ' FROM ' . $db->quoteName('#__alfa_currencies') . ' GROUP BY ' . $db->quoteName('code'),
            )->loadAssocList('code', 'id') ?: []);
        }

        return $this->currencies[$code] ?? 0;
    }

    /**
     * One #__alfa_meta row, decoded; empty when there is none.
     *
     * @param string $name The fact.
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    private function readMeta(string $name): array
    {
        $db = $this->db;
        $value = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('value'))
                ->from($db->quoteName('#__alfa_meta'))
                ->where($db->quoteName('name') . ' = :name')
                ->bind(':name', $name),
        )->loadResult();
        $decoded = json_decode((string) $value, true);

        return \is_array($decoded) ? $decoded : [];
    }

    /**
     * Write one #__alfa_meta row.
     *
     * @param string $name The fact.
     * @param array $value Its value, written as JSON.
     *
     * @since  2.3.0
     */
    private function writeMeta(string $name, array $value): void
    {
        $db = $this->db;
        $db->setQuery(
            'INSERT INTO ' . $db->quoteName('#__alfa_meta') . ' (' . $db->quoteName('name') . ', ' . $db->quoteName('value') . ')'
            . ' VALUES (' . $db->quote($name) . ', ' . $db->quote(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . ')'
            . ' ON DUPLICATE KEY UPDATE ' . $db->quoteName('value') . ' = VALUES(' . $db->quoteName('value') . ')',
        )->execute();
    }
}
