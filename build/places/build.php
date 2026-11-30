<?php

/**
 * Countries and regions: the data the package carries and the files cdn.alfacommerce.gr serves, built from Unicode CLDR.
 *
 * Run at development time, never in a shop. The input is the archive Unicode publishes for a CLDR release
 * (cldr-common-<release>.zip), checked against its SHA-512 before anything is read from it. Nothing is downloaded
 * here: fetch the archive first.
 *
 *   curl -O https://unicode.org/Public/cldr/49/cldr-common-49.zip
 *   php build/places/build.php --cldr=cldr-common-49.zip --cdn=<folder>   make the package part and the CDN files
 *   php build/places/build.php --cldr=cldr-common-49.zip --check          change nothing; exit 1 when the package part
 *                                                                          is not what the archive makes
 *
 * WHAT IT MAKES.
 *
 *   administrator/files/places/ (the package part, installed with the component):
 *     places.json      every country of ISO 3166-1 and Kosovo: its key, its two- and three-letter codes, its numeric
 *                      code and its currency; and the places the package carries below a country: the regions of
 *                      Greece and Cyprus, and the Canary Islands, Ceuta and Melilla inside Spain (outside the EU VAT
 *                      area, kept for a new shop as before). Each place: its key, its parent's key, its level, its
 *                      ISO 3166-2 code;
 *     names/en.json, names/el.json   the English and Greek names of everything places.json holds;
 *     manifest.json    the version, the source and its licence, every file with its size and SHA-256, and the files
 *                      of the CDN below with the size and SHA-256 of the file as served and of its JSON once
 *                      decompressed, so a shop takes only the exact file this package names;
 *     NOTICE.txt       the source, what was changed, where the credit appears, and the licence notice as published.
 *
 *   <--cdn>/<version>/ (for cdn.alfacommerce.gr, published by hand, never by this script):
 *     regions/<country>.json.gz   one file per country with ISO 3166-2 places: their keys, parents, levels, codes and
 *                                 their English and Greek names; a shop downloads one when staff load that country's
 *                                 regions;
 *     names/<locale>.json.gz      one file per language: the names of every country and every region in it; a shop
 *                                 downloads one when it has that content language.
 *
 * THE KEY OF A PLACE never changes once published: a shop finds its own row by it. A country's key is its ISO 3166-1
 * code (GR); a region's is its CLDR subdivision id written as an ISO 3166-2 code (gri: GR-I). CLDR never gives an id
 * to a second place, so a code ISO reuses for another place gets another key.
 *
 * NAMES. A country's name in each language is CLDR's own (the default form, never a short or variant one), the
 * everyday name: South Korea, Russia, Vietnam. A region's is CLDR's subdivision name. Names CLDR marks unconfirmed are
 * left out, so that language shows the English name there. A language with no file of its own (a region variant whose
 * names are its parent's) reads its parent's file, through the manifest's locales. One correction is made on top
 * (REVIEWED): ten of Greece's regions are named in Greek in one style, the region's own name, as CLDR already names
 * Thessaly, Attica and Central Macedonia.
 *
 * The characters the copy-clean rules keep out of the texts a package ships (typographic quotes and dashes, the
 * non-breaking space) are written as JSON escapes; a name decodes to CLDR's text exactly.
 *
 * The same archive gives the same bytes: the order is fixed and the gzip header carries no time.
 *
 * Exit codes: 0 done; 1 refused or a check failed; 2 wrong usage.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

if (PHP_SAPI !== 'cli') {
    exit(2);
}

final class PlacesBuild
{
    /** The version of the data: raised on purpose whenever what it makes changes; the CDN folder is named after it. */
    public const VERSION = '2026.11.1';

    /** The shape of the files, read by the shop's importer before anything else. */
    public const SCHEMA = 1;

    /** The CLDR release read, and the archive Unicode publishes for it with its SHA-512 (hashes/SHASUM512.txt). */
    public const CLDR = [
        'release' => '49',
        'released' => '2026-10-21',
        'archive' => 'cldr-common-49.zip',
        'url' => 'https://unicode.org/Public/cldr/49/cldr-common-49.zip',
        'sha512' => 'c704a2baf9ce4e28f40e242f8b2fbd0123579bb2c56daaaf8a92d72abd02485a1f60095c3cc4fe89eaf2d5c9f5fd07954c2eaee88839f97e18b1ff37cd62e2d8',
    ];

    /** Where the CDN files are served, the version's folder appended. */
    public const CDN_BASE = 'https://cdn.alfacommerce.gr/com_alfa/places/';

    /** The countries whose regions the package carries whole: a Greek or Cypriot shop needs no download. */
    public const PACKAGE_COUNTRIES = ['CY', 'GR'];

    /** Places of other countries the package carries: Spain's places outside the EU VAT area. */
    public const PACKAGE_PLACES = ['ES-CE', 'ES-CN', 'ES-ML'];

    /** The languages whose names the package carries. */
    public const PACKAGE_LANGUAGES = ['el', 'en'];

    /**
     * Names corrected on top of CLDR's, by language and key: the Greek names of ten of Greece's regions, written as
     * the region's own name (Ήπειρος) where CLDR writes the region's office (Περιφέρεια Ηπείρου), the form CLDR itself
     * uses for Thessaly, Attica and Central Macedonia.
     */
    public const REVIEWED = [
        'el' => [
            'GR-A' => 'Ανατολική Μακεδονία και Θράκη',
            'GR-C' => 'Δυτική Μακεδονία',
            'GR-D' => 'Ήπειρος',
            'GR-F' => 'Ιόνια Νησιά',
            'GR-G' => 'Δυτική Ελλάδα',
            'GR-H' => 'Στερεά Ελλάδα',
            'GR-J' => 'Πελοπόννησος',
            'GR-K' => 'Βόρειο Αιγαίο',
            'GR-L' => 'Νότιο Αιγαίο',
            'GR-M' => 'Κρήτη',
        ],
    ];

    /** Joomla's language tags that are no CLDR locale, read as the locale named: Serbian in Latin, Arabic, Esperanto. */
    public const JOOMLA_TAGS = ['ar_aa' => 'ar', 'eo_xx' => 'eo', 'sr_yu' => 'sr_Latn'];

    /** The CLDR draft level whose names are left out. */
    public const SKIPPED_DRAFT = 'unconfirmed';

    /** The longest name a language table's column holds. */
    public const NAME_MAX = 255;

    /** CLDR's mark for a value inherited from the parent locale. */
    private const INHERIT = "\u{2191}\u{2191}\u{2191}";

    /** The characters written as JSON escapes (the copy-clean gate's R2 and R3 list). */
    private const ESCAPED = [
        "\u{2014}", "\u{2013}", "\u{2192}", "\u{2190}", "\u{21D2}", "\u{21D0}", "\u{2194}", "\u{21C4}", "\u{21D4}", "\u{27F6}",
        "\u{27F5}", "\u{279C}", "\u{2794}", "\u{2026}", "\u{201C}", "\u{201D}", "\u{201E}", "\u{2018}", "\u{2019}", "\u{201A}",
        "\u{2032}", "\u{2033}", "\u{00D7}", "\u{2264}", "\u{2265}", "\u{2260}", "\u{00B1}", "\u{2022}", "\u{00B7}", "\u{00A7}",
        "\u{00A0}", "\u{2009}", "\u{202F}", "\u{2002}", "\u{2003}", "\u{2212}", "\u{00F7}", "\u{203A}", "\u{2039}", "\u{00AB}",
        "\u{00BB}", "\u{25BA}", "\u{25B6}", "\u{25C4}", "\u{25C0}", "\u{2248}",
    ];

    private ZipArchive $zip;

    /** @var array<string, array{code2: string, code3: string, numeric: string, currency: string}> By key. */
    private array $countries = [];

    /** @var array<string, array{key: string, parent: string, level: int, code: string, country: string, id: string}> By key. */
    private array $places = [];

    /** @var array<string, string> CLDR subdivision id => key. */
    private array $keyOfId = [];

    /** @var array<string, string> Locale => its parent locale. */
    private array $parentLocales = [];

    /** @var array<string, array<string, array<string, string>>> 'territories'|'subdivisions' => locale => CLDR id => name. */
    private array $own = ['territories' => [], 'subdivisions' => []];

    /** @var array<string, array<string, string>> Locale => key => name, resolved through the parents. */
    private array $resolved = [];

    /** @var array<string, int> Locale => names left out as unconfirmed. */
    private array $unconfirmed = [];

    /** @var string[] */
    private array $problems = [];

    /** @var array<string, string> Key => the version that first carried it, read from the package part being replaced. */
    private array $since = [];

    /** @var array<string, array{key: string, retired: string, replaced_by: list<string>}> The keys a version dropped, carried on. */
    private array $retired = [];

    public function __construct(private readonly string $archive, private readonly string $repo)
    {
    }

    /**
     * Read the archive and make every file in memory: path => bytes, the package part under 'package/', the CDN
     * files under 'cdn/'.
     *
     * @return array<string, string>
     */
    public function make(): array
    {
        $this->open();
        $this->readCountries();
        $this->readSubdivisions();
        $this->readNames();
        $this->readPrevious();

        if ($this->problems !== []) {
            throw new RuntimeException("The archive does not give a whole dataset:\n  " . implode("\n  ", $this->problems));
        }

        $files = [];
        $manifest = ['regions' => [], 'names' => []];

        // The CDN files: one per country with regions, one per language.
        foreach ($this->regionsByCountry() as $country => $places) {
            $names = [];

            foreach (self::PACKAGE_LANGUAGES as $language) {
                $names[$language] = $this->namesOf(locale: $language, keys: array_keys($places));
            }

            $json = self::json([
                'schema' => self::SCHEMA,
                'version' => self::VERSION,
                'country' => $country,
                'places' => array_values(array_map(self::placeRecord(...), $places)),
                'names' => $names,
            ]);
            $gz = self::gzip($json);
            $path = 'regions/' . $country . '.json.gz';
            $files['cdn/' . $path] = $gz;
            $manifest['regions'][$country] = ['file' => $path, 'bytes' => \strlen($gz), 'sha256' => hash('sha256', $gz), 'json' => \strlen($json), 'json_sha256' => hash('sha256', $json), 'places' => \count($places)];
        }

        [$languageFiles, $locales] = $this->languageFiles();

        foreach ($languageFiles as $locale => $names) {
            $json = self::json(['schema' => self::SCHEMA, 'version' => self::VERSION, 'language' => $locale, 'names' => $names]);
            $gz = self::gzip($json);
            $path = 'names/' . $locale . '.json.gz';
            $files['cdn/' . $path] = $gz;
            $manifest['names'][$locale] = ['file' => $path, 'bytes' => \strlen($gz), 'sha256' => hash('sha256', $gz), 'json' => \strlen($json), 'json_sha256' => hash('sha256', $json), 'names' => \count($names)];
        }

        // The package part.
        $packaged = $this->packagedPlaces();
        $places = self::lines(
            head: ['schema' => self::SCHEMA, 'version' => self::VERSION],
            lists: [
                'countries' => array_map(
                    fn (string $key, array $country): array => ['key' => $key] + $country + ['since' => $this->since[$key] ?? self::VERSION],
                    array_keys($this->countries),
                    $this->countries,
                ),
                'places' => array_values(array_map(fn (array $place): array => self::placeRecord($place) + ['since' => $this->since[$place['key']] ?? self::VERSION], $packaged)),
                'retired' => array_values($this->retired),
            ],
        );
        $files['package/places.json'] = $places;
        $packageFiles = ['places.json' => ['bytes' => \strlen($places), 'sha256' => hash('sha256', $places), 'countries' => \count($this->countries), 'places' => \count($packaged)]];
        $keys = [...array_keys($this->countries), ...array_keys($packaged)];

        foreach (self::PACKAGE_LANGUAGES as $language) {
            $names = $this->namesOf(locale: $language, keys: $keys);
            $json = self::lines(head: ['schema' => self::SCHEMA, 'version' => self::VERSION, 'language' => $language], map: ['names' => $names]);
            $files['package/names/' . $language . '.json'] = $json;
            $packageFiles['names/' . $language . '.json'] = ['bytes' => \strlen($json), 'sha256' => hash('sha256', $json), 'names' => \count($names)];
        }

        $notice = $this->notice();
        $files['package/NOTICE.txt'] = $notice;
        $packageFiles['NOTICE.txt'] = ['bytes' => \strlen($notice), 'sha256' => hash('sha256', $notice)];
        ksort($packageFiles);
        ksort($manifest['regions']);
        ksort($manifest['names']);
        ksort($locales);

        $files['package/manifest.json'] = self::lines(
            head: [
                'schema' => self::SCHEMA,
                'version' => self::VERSION,
                'sources' => [
                    [
                        'name' => 'Unicode CLDR',
                        'release' => self::CLDR['release'],
                        'released' => self::CLDR['released'],
                        'archive' => self::CLDR['url'],
                        'sha512' => self::CLDR['sha512'],
                        'licence' => 'Unicode License V3',
                        'spdx' => 'Unicode-3.0',
                        'attribution' => 'Unicode Common Locale Data Repository (CLDR), Copyright Unicode, Inc.',
                        'notice' => 'NOTICE.txt',
                        'taken' => 'country names (common/main), the countries\' alpha-3, numeric and currency codes (common/supplemental/supplementalData.xml), the regions\' ISO 3166-2 codes (common/validity/subdivision.xml), how they sit inside one another (common/supplemental/subdivisions.xml) and their names (common/subdivisions); names CLDR marks unconfirmed left out',
                    ],
                    [
                        'name' => 'Alfa Commerce review',
                        'taken' => 'the Greek names of ' . implode(', ', array_keys(self::REVIEWED['el'])) . ' written as the region\'s own name, as CLDR writes GR-B, GR-E and GR-I',
                    ],
                ],
                'counts' => [
                    'countries' => \count($this->countries),
                    'regions' => \count($this->places),
                    'countries_with_regions' => \count($manifest['regions']) + \count(self::PACKAGE_COUNTRIES),
                    'languages' => \count($manifest['names']) + \count(self::PACKAGE_LANGUAGES),
                ],
                'package' => $packageFiles,
                'languages' => self::PACKAGE_LANGUAGES,
                'whole' => array_map(fn (string $country): array => ['country' => $country, 'places' => \count(array_filter($packaged, static fn (array $place): bool => $place['country'] === $country))], self::PACKAGE_COUNTRIES),
                'cdn' => self::CDN_BASE . self::VERSION . '/',
            ],
            map: ['regions' => $manifest['regions'], 'names' => $manifest['names'], 'locales' => $locales],
        );

        return $files;
    }

    /**
     * The problems the last make() found that do not stop it: names left out.
     *
     * @return array<string, int>
     */
    public function unconfirmed(): array
    {
        return $this->unconfirmed;
    }

    /** Open the archive, refusing one that is not the release named. */
    private function open(): void
    {
        $sha = hash_file('sha512', $this->archive);

        if ($sha !== self::CLDR['sha512']) {
            throw new RuntimeException('The archive is not ' . self::CLDR['archive'] . ' as Unicode publishes it: its SHA-512 is ' . $sha);
        }

        $this->zip = new ZipArchive();

        if ($this->zip->open($this->archive, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The archive cannot be opened.');
        }
    }

    /** One XML file of the archive. */
    private function xml(string $path): SimpleXMLElement
    {
        $bytes = $this->zip->getFromName($path);

        if ($bytes === false) {
            throw new RuntimeException('The archive holds no ' . $path);
        }

        $xml = simplexml_load_string($bytes, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);

        if ($xml === false) {
            throw new RuntimeException($path . ' is not well-formed XML.');
        }

        return $xml;
    }

    /** The countries: the regular regions of CLDR that carry an alpha-3 and a numeric code (ISO 3166-1, and Kosovo). */
    private function readCountries(): void
    {
        $regular = [];

        foreach ($this->xml('common/validity/region.xml')->idValidity->id as $id) {
            if ((string) $id['type'] === 'region' && (string) $id['idStatus'] === 'regular') {
                $regular = self::expand((string) $id);
            }
        }

        $data = $this->xml('common/supplemental/supplementalData.xml');
        $codes = [];

        foreach ($data->codeMappings->territoryCodes as $mapping) {
            $codes[(string) $mapping['type']] = [(string) ($mapping['alpha3'] ?? ''), (string) ($mapping['numeric'] ?? '')];
        }

        $currencies = [];

        foreach ($data->currencyData->region as $region) {
            foreach ($region->currency as $currency) {
                if (!isset($currency['to']) && (string) ($currency['tender'] ?? '') !== 'false') {
                    $currencies[(string) $region['iso3166']] = (string) $currency['iso4217'];

                    break;
                }
            }
        }

        foreach ($data->parentLocales as $block) {
            if (isset($block['component'])) {
                continue;
            }

            foreach ($block->parentLocale as $parent) {
                foreach (preg_split('/\s+/', trim((string) $parent['locales'])) ?: [] as $locale) {
                    $this->parentLocales[$locale] = (string) $parent['parent'];
                }
            }
        }

        sort($regular);

        foreach ($regular as $code) {
            [$alpha3, $numeric] = $codes[$code] ?? ['', ''];

            if (preg_match('/^[A-Z]{2}$/', $code) !== 1 || preg_match('/^[A-Z]{3}$/', $alpha3) !== 1 || preg_match('/^\d{3}$/', $numeric) !== 1) {
                continue;
            }

            $this->countries[$code] = ['code2' => $code, 'code3' => $alpha3, 'numeric' => $numeric, 'currency' => $currencies[$code] ?? ''];
        }

        if (!isset($this->countries['XK'], $this->countries['GR']) || \count($this->countries) !== 250) {
            $this->problems[] = 'expected the 249 countries of ISO 3166-1 and Kosovo, found ' . \count($this->countries);
        }
    }

    /** The regions: CLDR's current subdivision ids, placed by its containment. */
    private function readSubdivisions(): void
    {
        $current = [];

        foreach ($this->xml('common/validity/subdivision.xml')->idValidity->id as $id) {
            if ((string) $id['type'] === 'subdivision' && (string) $id['idStatus'] === 'regular') {
                $current = array_flip(self::expand((string) $id));
            }
        }

        $parentOf = [];

        foreach ($this->xml('common/supplemental/subdivisions.xml')->subdivisionContainment->subgroup as $group) {
            $parent = (string) $group['type'];

            foreach (preg_split('/\s+/', trim((string) $group['contains'])) ?: [] as $child) {
                $parentOf[$child] = $parent;
            }
        }

        $ids = array_keys($current);
        sort($ids);

        foreach ($ids as $id) {
            $this->keyOfId[$id] = self::keyOf($id);
        }

        foreach ($ids as $id) {
            $chain = [];
            $step = $id;

            while (isset($parentOf[$step]) && \count($chain) < 8) {
                $step = $parentOf[$step];
                $chain[] = $step;
            }

            $country = (string) end($chain);
            $parent = (string) ($chain[0] ?? '');

            if (!isset($this->countries[$country])) {
                $this->problems[] = $id . ' sits in no country of the dataset (' . ($country === '' ? 'none' : $country) . ')';

                continue;
            }

            if ($parent !== $country && !isset($current[$parent])) {
                $this->problems[] = $id . ' sits inside ' . $parent . ', which is not current';

                continue;
            }

            $key = $this->keyOfId[$id];

            if (!str_starts_with($key, $country . '-') || preg_match('/^[A-Z]{2}-[A-Z0-9]{1,3}$/', $key) !== 1) {
                $this->problems[] = $id . ' gives the key ' . $key . ', not an ISO 3166-2 code of ' . $country;

                continue;
            }

            $this->places[$key] = [
                'key' => $key,
                'parent' => $parent === $country ? $country : $this->keyOfId[$parent],
                'level' => \count($chain),
                'code' => $key,
                'country' => $country,
                'id' => $id,
            ];
        }

        // Parents first: by country, then level, then key.
        uasort($this->places, static fn (array $a, array $b): int => [$a['country'], $a['level'], $a['key']] <=> [$b['country'], $b['level'], $b['key']]);

        foreach (array_merge(self::PACKAGE_PLACES, ...array_map(fn (string $country): array => [$country], self::PACKAGE_COUNTRIES)) as $wanted) {
            if (!isset($this->places[$wanted]) && !isset($this->countries[$wanted])) {
                $this->problems[] = 'the package wants ' . $wanted . ', which CLDR does not have';
            }
        }
    }

    /** Every locale's own country and region names. */
    private function readNames(): void
    {
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $name = (string) $this->zip->getNameIndex($i);

            if (preg_match('~^common/(main|subdivisions)/([A-Za-z0-9_]+)\.xml$~', $name, $m) !== 1) {
                continue;
            }

            $kind = $m[1] === 'main' ? 'territories' : 'subdivisions';
            $locale = $m[2];
            $xml = $this->xml($name);
            $list = $kind === 'territories'
                ? ($xml->localeDisplayNames->territories->territory ?? [])
                : ($xml->localeDisplayNames->subdivisions->subdivision ?? []);
            $own = [];

            foreach ($list as $entry) {
                $type = (string) $entry['type'];
                $text = trim((string) $entry);

                if (isset($entry['alt']) || $text === '' || $text === self::INHERIT) {
                    continue;
                }

                if ((string) ($entry['draft'] ?? '') === self::SKIPPED_DRAFT) {
                    $this->unconfirmed[$locale] = ($this->unconfirmed[$locale] ?? 0) + 1;

                    continue;
                }

                $own[$type] = $text;
            }

            $this->own[$kind][$locale] = $own;
        }

        foreach ($this->places as $key => $place) {
            if (($this->own['subdivisions']['en'][$place['id']] ?? '') === '') {
                $this->problems[] = $key . ' has no English name';
            }
        }

        foreach (array_keys($this->countries) as $code) {
            if (($this->own['territories']['en'][$code] ?? '') === '') {
                $this->problems[] = $code . ' has no English name';
            }
        }
    }

    /**
     * What the package part being replaced held: the version each key first came with is kept, and a key it held
     * that this archive no longer gives is listed as retired, with the keys CLDR names as its replacement. Retired
     * keys already listed stay listed. A first build finds nothing.
     */
    private function readPrevious(): void
    {
        $path = $this->repo . '/administrator/files/places/places.json';
        $previous = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (!\is_array($previous)) {
            return;
        }

        $current = $this->countries + $this->packagedPlaces();
        $gone = [];

        foreach ([...(array) ($previous['countries'] ?? []), ...(array) ($previous['places'] ?? [])] as $record) {
            $key = (string) ($record['key'] ?? '');

            if ($key === '') {
                continue;
            }

            $this->since[$key] = (string) ($record['since'] ?? self::VERSION);

            if (!isset($current[$key])) {
                $gone[] = $key;
            }
        }

        foreach ((array) ($previous['retired'] ?? []) as $record) {
            $this->retired[(string) $record['key']] = [
                'key' => (string) $record['key'],
                'retired' => (string) $record['retired'],
                'replaced_by' => array_values(array_map('strval', (array) ($record['replaced_by'] ?? []))),
            ];
        }

        if ($gone === []) {
            return;
        }

        $aliases = [];

        foreach ($this->xml('common/supplemental/supplementalMetadata.xml')->metadata->alias->children() as $alias) {
            if (\in_array($alias->getName(), ['territoryAlias', 'subdivisionAlias'], true)) {
                $aliases[(string) $alias['type']] = preg_split('/\s+/', trim((string) $alias['replacement'])) ?: [];
            }
        }

        foreach ($gone as $key) {
            $id = str_contains($key, '-') ? strtolower(str_replace('-', '', $key)) : $key;
            $replacements = array_values(array_filter(array_map(
                fn (string $code): string => preg_match('/^[A-Z]{2}$/', $code) === 1 ? $code : ($this->keyOfId[$code] ?? ''),
                $aliases[$id] ?? [],
            ), fn (string $code): bool => isset($this->countries[$code]) || isset($this->places[$code])));
            $this->retired[$key] = ['key' => $key, 'retired' => self::VERSION, 'replaced_by' => $replacements];
        }

        ksort($this->retired, SORT_STRING);
    }

    /**
     * A locale's names of the dataset's places, resolved through its parents: key => name.
     *
     * @return array<string, string>
     */
    private function resolved(string $locale): array
    {
        if (isset($this->resolved[$locale])) {
            return $this->resolved[$locale];
        }

        $names = [];

        foreach ($this->own['territories'][$locale] ?? [] as $code => $name) {
            if (isset($this->countries[$code])) {
                $names[$code] = $name;
            }
        }

        foreach ($this->own['subdivisions'][$locale] ?? [] as $id => $name) {
            $key = $this->keyOfId[$id] ?? null;

            if ($key !== null && isset($this->places[$key])) {
                $names[$key] = $name;
            }
        }

        foreach (self::REVIEWED[$locale] ?? [] as $key => $name) {
            $names[$key] = $name;
        }

        foreach ($names as $key => $name) {
            $clean = self::clean($name);

            if ($clean === null) {
                unset($names[$key]);
            } else {
                $names[$key] = $clean;
            }
        }

        $parent = $this->parentOf($locale);

        if ($parent !== null) {
            $names += $this->resolved($parent);
        }

        ksort($names, SORT_STRING);

        return $this->resolved[$locale] = $names;
    }

    /** A locale's parent: CLDR's parentLocales, else the locale without its last part, else root; null for root. */
    private function parentOf(string $locale): ?string
    {
        if ($locale === 'root') {
            return null;
        }

        if (isset($this->parentLocales[$locale])) {
            return $this->parentLocales[$locale];
        }

        $cut = strrpos($locale, '_');

        return $cut === false ? 'root' : substr($locale, 0, $cut);
    }

    /**
     * The names of the given keys in a locale, English where the locale has none.
     *
     * @param string[] $keys
     *
     * @return array<string, string>
     */
    private function namesOf(string $locale, array $keys): array
    {
        $names = $this->resolved($locale);
        $english = $this->resolved('en');
        $out = [];

        foreach ($keys as $key) {
            $out[$key] = $names[$key] ?? $english[$key];
        }

        ksort($out, SORT_STRING);

        return $out;
    }

    /**
     * The language files of the CDN and the locales map: a file for each locale whose names differ from its parent's
     * (the package's languages and theirs excepted), and for every locale and Joomla tag, the file it reads where that
     * is not the file of its language alone.
     *
     * @return array{0: array<string, array<string, string>>, 1: array<string, string>}
     */
    private function languageFiles(): array
    {
        $locales = array_unique([...array_keys($this->own['territories']), ...array_keys($this->own['subdivisions'])]);
        sort($locales);
        $files = [];
        $fileOf = [];

        foreach ($locales as $locale) {
            if ($locale === 'root') {
                continue;
            }

            $language = strtolower(explode('_', $locale)[0]);

            if (\in_array($language, self::PACKAGE_LANGUAGES, true)) {
                $fileOf[$locale] = $language;

                continue;
            }

            $names = $this->resolved($locale);
            $parent = $this->parentOf($locale);
            $inherited = $parent === null || $parent === 'root' ? [] : $this->resolved($parent);

            if ($names !== [] && $names !== $inherited) {
                $files[$locale] = $names;
            }
        }

        foreach ($locales as $locale) {
            if ($locale === 'root' || isset($fileOf[$locale])) {
                continue;
            }

            for ($step = $locale; $step !== null && $step !== 'root'; $step = $this->parentOf($step)) {
                if (isset($files[$step])) {
                    $fileOf[$locale] = $step;

                    break;
                }
            }
        }

        // Region tags whose likely script is not the language's own (zh_TW is Traditional Chinese, sr_ME Latin).
        foreach ($this->xml('common/supplemental/likelySubtags.xml')->likelySubtags->likelySubtag as $likely) {
            $from = (string) $likely['from'];
            $to = (string) $likely['to'];

            if (preg_match('/^([a-z]{2,3})_([A-Z]{2})$/', $from, $m) !== 1 || isset($fileOf[$from])) {
                continue;
            }

            for ($step = $to; $step !== null && $step !== 'root'; $step = $this->parentOf($step)) {
                if (isset($fileOf[$step])) {
                    $fileOf[$from] = $fileOf[$step];

                    break;
                }
            }
        }

        foreach (self::JOOMLA_TAGS as $tag => $locale) {
            if (isset($fileOf[$locale])) {
                $fileOf[$tag] = $fileOf[$locale];
            }
        }

        // The shop reads its tag, then its language: only what the language alone would not give is kept.
        $map = [];

        foreach ($fileOf as $locale => $file) {
            $language = strtolower(explode('_', $locale)[0]);

            if (strtolower($locale) === $language || ($fileOf[$language] ?? null) !== $file) {
                $map[strtolower($locale)] = $file;
            }
        }

        ksort($files, SORT_STRING);

        return [$files, $map];
    }

    /**
     * The places the package carries below a country, by key.
     *
     * @return array<string, array{key: string, parent: string, level: int, code: string, country: string, id: string}>
     */
    private function packagedPlaces(): array
    {
        return array_filter(
            $this->places,
            static fn (array $place): bool => \in_array($place['country'], self::PACKAGE_COUNTRIES, true) || \in_array($place['key'], self::PACKAGE_PLACES, true),
        );
    }

    /**
     * The regions of every country that has any, by country and key, the countries the package carries whole left out.
     *
     * @return array<string, array<string, array{key: string, parent: string, level: int, code: string, country: string, id: string}>>
     */
    private function regionsByCountry(): array
    {
        $byCountry = [];

        foreach ($this->places as $key => $place) {
            if (!\in_array($place['country'], self::PACKAGE_COUNTRIES, true)) {
                $byCountry[$place['country']][$key] = $place;
            }
        }

        ksort($byCountry, SORT_STRING);

        return $byCountry;
    }

    /** NOTICE.txt: the source, what was changed, where the credit appears, then the licence notice as published. */
    private function notice(): string
    {
        $licence = $this->zip->getFromName('LICENSE');

        if ($licence === false || !str_contains($licence, 'UNICODE LICENSE V3')) {
            throw new RuntimeException('The archive holds no Unicode License V3 notice.');
        }

        $lines = [
            'Countries and regions in Alfa Commerce',
            '',
            'The names of the countries and of their regions, the ISO 3166-2 codes of the regions, how the regions sit',
            'inside one another and the countries\' codes and currencies come from the Unicode Common Locale Data',
            'Repository (CLDR), release ' . self::CLDR['release'] . ' of ' . self::CLDR['released'] . ', as Unicode, Inc. publishes it at',
            self::CLDR['url'] . ' (https://cldr.unicode.org).',
            'They are used under the Unicode License V3, whose notice follows as it is published with the data.',
            '',
            'What was changed: the data was converted into the files of this folder and the files cdn.alfacommerce.gr',
            'serves for this version (' . self::VERSION . '); names CLDR marks unconfirmed were left out; the Greek names of ten of',
            'Greece\'s regions (' . implode(', ', array_keys(self::REVIEWED['el'])) . ') were written as the region\'s own name, as',
            'CLDR writes Thessaly, Attica and Central Macedonia.',
            '',
            'Where the credit appears: this file, in every Alfa Commerce package beside the data; one line on the',
            'Countries/Regions screen of the administrator; the Manual page on countries and regions.',
            '',
            'The licence notice, as published with the data (LICENSE in ' . self::CLDR['archive'] . '):',
            '',
        ];

        return implode("\n", $lines) . "\n" . rtrim(str_replace("\r\n", "\n", $licence)) . "\n";
    }

    /**
     * One place as the files write it.
     *
     * @param array{key: string, parent: string, level: int, code: string, country: string, id: string} $place
     *
     * @return array{key: string, parent: string, level: int, code: string}
     */
    private static function placeRecord(array $place): array
    {
        return ['key' => $place['key'], 'parent' => $place['parent'], 'level' => $place['level'], 'code' => $place['code']];
    }

    /** A CLDR subdivision id written as an ISO 3166-2 code: gri as GR-I, cy01 as CY-01. */
    private static function keyOf(string $id): string
    {
        return strtoupper(substr($id, 0, 2)) . '-' . strtoupper(substr($id, 2));
    }

    /**
     * The ids of a validity list: "ad02~8" is ad02 to ad08 (the last character runs).
     *
     * @return string[]
     */
    private static function expand(string $text): array
    {
        $ids = [];

        foreach (preg_split('/\s+/', trim($text)) ?: [] as $token) {
            if ($token === '') {
                continue;
            }

            if (!str_contains($token, '~')) {
                $ids[] = $token;

                continue;
            }

            [$start, $end] = explode('~', $token, 2);

            if (\strlen($end) !== 1 || \strlen($start) < 2) {
                throw new RuntimeException('A range the build does not read: ' . $token);
            }

            $prefix = substr($start, 0, -1);

            for ($c = \ord(substr($start, -1)); $c <= \ord($end); $c++) {
                $ids[] = $prefix . \chr($c);
            }
        }

        return $ids;
    }

    /** A name as the shop stores it, NFC and trimmed; null for one it cannot keep (control characters, too long). */
    private static function clean(string $name): ?string
    {
        $name = trim((string) Normalizer::normalize($name, Normalizer::FORM_C));

        if ($name === '' || preg_match('/[\x00-\x1F\x7F]/u', $name) === 1 || mb_strlen($name) > self::NAME_MAX) {
            return null;
        }

        return $name;
    }

    /** JSON with the escaped characters written as escapes. */
    private static function json(array $data, bool $pretty = false): string
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | ($pretty ? JSON_PRETTY_PRINT : 0);

        return self::escape(json_encode($data, $flags)) . ($pretty ? "\n" : '');
    }

    /**
     * JSON with one record a line, so a change of the data reads as a change of its lines.
     *
     * @param array<string, mixed> $head The scalar members first.
     * @param array<string, list<array>> $lists Members that are lists of records.
     * @param array<string, array<string, mixed>> $map Members that are maps, one entry a line.
     */
    private static function lines(array $head, array $lists = [], array $map = []): string
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
        $parts = [];

        foreach ($head as $name => $value) {
            $parts[] = json_encode($name, $flags) . ': ' . json_encode($value, $flags);
        }

        foreach ($lists as $name => $records) {
            $parts[] = json_encode($name, $flags) . ': ' . ($records === []
                ? '[]'
                : "[\n  " . implode(",\n  ", array_map(static fn (array $record): string => json_encode($record, $flags), $records)) . "\n]");
        }

        foreach ($map as $name => $entries) {
            $rows = [];

            foreach ($entries as $key => $value) {
                $rows[] = json_encode((string) $key, $flags) . ': ' . json_encode($value, $flags);
            }

            $parts[] = json_encode($name, $flags) . ": {\n  " . implode(",\n  ", $rows) . "\n}";
        }

        return self::escape("{\n" . implode(",\n", $parts) . "\n}\n");
    }

    /** The escaped characters of a JSON text written as \u escapes. */
    private static function escape(string $json): string
    {
        $map = [];

        foreach (self::ESCAPED as $char) {
            $map[$char] = sprintf('\\u%04x', mb_ord($char, 'UTF-8'));
        }

        return strtr($json, $map);
    }

    /** gzip of the bytes, level 9, the header with no time and the Unix system byte. */
    private static function gzip(string $bytes): string
    {
        return "\x1f\x8b\x08\x00\x00\x00\x00\x00\x02\x03" . gzdeflate($bytes, 9) . pack('V', crc32($bytes)) . pack('V', \strlen($bytes) & 0xFFFFFFFF);
    }
}

$options = getopt('', ['cldr:', 'cdn:', 'check']);
$archive = (string) ($options['cldr'] ?? '');
$cdn = isset($options['cdn']) ? rtrim((string) $options['cdn'], '/') : '';
$check = isset($options['check']);

if ($archive === '' || !is_file($archive) || (!$check && $cdn === '')) {
    fwrite(STDERR, "Usage: php build/places/build.php --cldr=<cldr-common-" . PlacesBuild::CLDR['release'] . ".zip> (--cdn=<folder> | --check)\n");
    exit(2);
}

$repo = dirname(__DIR__, 2);
$package = $repo . '/administrator/files/places';

try {
    $build = new PlacesBuild(archive: $archive, repo: $repo);
    $files = $build->make();
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

$index = "<!DOCTYPE html><title></title>";
$files['package/index.html'] = $index;
$files['package/names/index.html'] = $index;

if ($check) {
    $differ = [];

    foreach ($files as $path => $bytes) {
        if (str_starts_with($path, 'package/') && @file_get_contents($package . '/' . substr($path, 8)) !== $bytes) {
            $differ[] = substr($path, 8);
        }
    }

    foreach (glob($package . '/{,names/}*', GLOB_BRACE) ?: [] as $present) {
        $relative = substr($present, \strlen($package) + 1);

        if (is_file($present) && !isset($files['package/' . $relative])) {
            $differ[] = $relative . ' (not made by the build)';
        }
    }

    if ($differ !== []) {
        fwrite(STDERR, "The package part is not what the archive makes: " . implode(', ', $differ) . "\n");
        exit(1);
    }

    echo "The package part is what the archive makes.\n";
    exit(0);
}

$written = ['package' => 0, 'cdn' => 0];
$sizes = ['package' => 0, 'package_gz' => 0, 'cdn' => 0, 'regions' => [], 'names' => []];

foreach ($files as $path => $bytes) {
    if (str_starts_with($path, 'package/')) {
        $target = $package . '/' . substr($path, 8);
        $sizes['package'] += \strlen($bytes);
        $sizes['package_gz'] += \strlen(gzdeflate($bytes, 9));
        $written['package']++;
    } else {
        $target = $cdn . '/' . PlacesBuild::VERSION . '/' . substr($path, 4);
        $sizes['cdn'] += \strlen($bytes);
        $sizes[str_starts_with($path, 'cdn/regions/') ? 'regions' : 'names'][basename($path, '.json.gz')] = \strlen($bytes);
        $written['cdn']++;
    }

    if (!is_dir(\dirname($target)) && !mkdir(\dirname($target), 0755, true) && !is_dir(\dirname($target))) {
        fwrite(STDERR, "Cannot make the folder of {$target}\n");
        exit(1);
    }

    if (@file_get_contents($target) !== $bytes && file_put_contents($target, $bytes) === false) {
        fwrite(STDERR, "Cannot write {$target}\n");
        exit(1);
    }
}

$kib = static fn (int $bytes): string => number_format($bytes / 1024, 1) . ' KiB';
$extremes = static function (array $list) use ($kib): string {
    arsort($list);
    $largest = array_key_first($list);
    $smallest = array_key_last($list);

    return sprintf('%d files, %s in all; largest %s %s, smallest %s %s', \count($list), $kib(array_sum($list)), $largest, $kib($list[$largest]), $smallest, $kib($list[$smallest]));
};

echo 'Package part: ' . $written['package'] . ' files, ' . $kib($sizes['package']) . ' (' . $kib($sizes['package_gz']) . " deflated) in {$package}\n";
echo 'CDN files: ' . $written['cdn'] . ' files, ' . $kib($sizes['cdn']) . " in {$cdn}/" . PlacesBuild::VERSION . "\n";
echo '  regions: ' . $extremes($sizes['regions']) . "\n";
echo '  names:   ' . $extremes($sizes['names']) . "\n";

foreach ($build->unconfirmed() as $locale => $count) {
    $skipped[] = $locale . ' ' . $count;
}

echo 'Names left out as unconfirmed: ' . (isset($skipped) ? implode(', ', $skipped) : 'none') . "\n";
exit(0);
