<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The countries list the package ships (administrator/files/places): check it, and write its manifest.
 *
 *   php build/places/places.php --check [--cdn=<the CDN version folder's manifest.json>]
 *       change nothing; exit 1 when places.json or manifest.json is not as the shop reads it, or when manifest.json
 *       names other CDN files than the CDN manifest given
 *   php build/places/places.php --manifest[=<the CDN version folder's manifest.json>]
 *       write manifest.json: the size and SHA-256 of places.json, and the CDN files of this version, from the CDN
 *       manifest given, else the ones manifest.json names already
 *
 * places.json is Alfa Commerce's own list of countries, kept by hand: each country's key (its two letters), its
 * three-letter and numeric codes, its default currency, the version that first carried it and its English name, the
 * name a shop shows in every language until that language's names arrive. A country added or renamed is written here
 * in everyday English; a country added takes the next version as its since, and that version a CDN folder of its own.
 * Then --manifest, and --check.
 *
 * manifest.json is what the shop reads first: the list's version, the size and SHA-256 of places.json, and, for the
 * files of cdn.alfacommerce.gr (one per country with regions, one per language), the size and SHA-256 of each as served
 * and once decompressed, and the file a language without one of its own reads. Nothing else.
 */

declare(strict_types=1);

final class PlacesPackage
{
    /** The shape of the files the shop reads. */
    public const SCHEMA = 1;

    /** Where the CDN files are served, the version's folder appended. */
    public const CDN_BASE = 'https://cdn.alfacommerce.gr/com_alfa/places/';

    /** The members of a country, in their order. */
    public const COUNTRY = ['key', 'code2', 'code3', 'numeric', 'currency', 'since', 'name'];

    /** The longest name a language table's column holds. */
    public const NAME_MAX = 255;

    /** The characters the copy-clean gate keeps out of the texts the package ships (its R2 and R3 lists). */
    private const FORBIDDEN = [
        "\u{2014}", "\u{2013}", "\u{2192}", "\u{2190}", "\u{21D2}", "\u{21D0}", "\u{2194}", "\u{21C4}", "\u{21D4}", "\u{27F6}",
        "\u{27F5}", "\u{279C}", "\u{2794}", "\u{2026}", "\u{201C}", "\u{201D}", "\u{201E}", "\u{2018}", "\u{2019}", "\u{201A}",
        "\u{2032}", "\u{2033}", "\u{00D7}", "\u{2264}", "\u{2265}", "\u{2260}", "\u{00B1}", "\u{2022}", "\u{00B7}", "\u{00A7}",
        "\u{00A0}", "\u{2009}", "\u{202F}", "\u{2002}", "\u{2003}", "\u{2212}", "\u{00F7}", "\u{203A}", "\u{2039}", "\u{00AB}",
        "\u{00BB}", "\u{25BA}", "\u{25B6}", "\u{25C4}", "\u{25C0}", "\u{2248}",
    ];

    /** The files of the folder. */
    private const FILES = ['index.html', 'manifest.json', 'places.json'];

    public function __construct(private readonly string $folder)
    {
    }

    /**
     * What is wrong with places.json and manifest.json; nothing when both are as the shop reads them.
     *
     * @param array<string, mixed>|null $cdn The CDN manifest the package's must name, when given.
     *
     * @return string[]
     */
    public function problems(?array $cdn): array
    {
        $problems = [];
        [$list, $bytes] = $this->list($problems);

        if ($list === null) {
            return $problems;
        }

        $this->checkList(list: $list, problems: $problems);
        $raw = @file_get_contents($this->folder . '/manifest.json');
        $manifest = \is_string($raw) ? json_decode($raw, true) : null;

        if (!\is_array($manifest)) {
            return [...$problems, 'manifest.json is missing or not JSON'];
        }

        $wanted = ['schema', 'version', 'package', 'cdn', 'regions', 'names', 'bases'];

        if (array_keys($manifest) !== $wanted) {
            $problems[] = 'manifest.json holds ' . implode(', ', array_keys($manifest)) . ', where it holds ' . implode(', ', $wanted) . ' and nothing else';
        }

        if ((int) ($manifest['schema'] ?? 0) !== self::SCHEMA || ($manifest['version'] ?? null) !== $list['version']) {
            $problems[] = 'manifest.json is not schema ' . self::SCHEMA . ' of version ' . $list['version'];
        }

        if (($manifest['package'] ?? null) !== ['places.json' => ['bytes' => \strlen($bytes), 'sha256' => hash('sha256', $bytes)]]) {
            $problems[] = 'manifest.json does not name places.json as it is (run --manifest)';
        }

        if (($manifest['cdn'] ?? null) !== self::CDN_BASE . $list['version'] . '/') {
            $problems[] = 'manifest.json names another CDN folder than ' . self::CDN_BASE . $list['version'] . '/';
        }

        $countries = array_flip(array_map(static fn (array $country): string => (string) $country['key'], (array) $list['countries']));
        $this->checkFiles(part: 'regions', entries: $manifest['regions'] ?? null, count: 'places', valid: static fn (string $key): bool => isset($countries[$key]), problems: $problems);
        $this->checkFiles(part: 'names', entries: $manifest['names'] ?? null, count: 'names', valid: static fn (string $tag): bool => preg_match('/^[a-z]{2,3}-[A-Z]{2}$/', $tag) === 1 && !str_starts_with($tag, 'en-'), problems: $problems);

        foreach ((array) ($manifest['bases'] ?? []) as $base => $tag) {
            if (preg_match('/^[a-z]{2,3}$/', (string) $base) !== 1 || !isset($manifest['names'][$tag]) || !str_starts_with((string) $tag, $base . '-')) {
                $problems[] = 'manifest.json: the language ' . $base . ' reads ' . $tag . ', which is not one of its files';
            }
        }

        if ($cdn !== null) {
            foreach (['regions', 'names', 'bases'] as $part) {
                if (($manifest[$part] ?? null) !== ($cdn[$part] ?? null)) {
                    $problems[] = 'manifest.json names other ' . $part . ' than the CDN manifest';
                }
            }
        }

        if ($problems === [] && $raw !== self::render($manifest)) {
            $problems[] = 'manifest.json is not written as --manifest writes it';
        }

        $present = array_map('basename', glob($this->folder . '/*') ?: []);
        sort($present);

        if ($present !== self::FILES) {
            $problems[] = 'the folder holds ' . implode(', ', $present) . ', where it holds ' . implode(', ', self::FILES);
        }

        return $problems;
    }

    /**
     * Write manifest.json from places.json and the CDN files' entries.
     *
     * @param array<string, mixed>|null $cdn The CDN manifest; the entries manifest.json names already when null.
     *
     * @return string[] Why it was not written; nothing when it was.
     */
    public function writeManifest(?array $cdn): array
    {
        $problems = [];
        [$list, $bytes] = $this->list($problems);

        if ($list === null) {
            return $problems;
        }

        $this->checkList(list: $list, problems: $problems);

        if ($cdn === null) {
            $current = json_decode((string) @file_get_contents($this->folder . '/manifest.json'), true);
            $cdn = \is_array($current) ? $current : [];
        }

        if (($cdn['version'] ?? null) !== $list['version']) {
            $problems[] = 'the CDN files are of version ' . ($cdn['version'] ?? 'none') . ', places.json of ' . $list['version'] . ': run the pipeline for ' . $list['version'];
        }

        if ($problems !== []) {
            return $problems;
        }

        $manifest = [
            'schema' => self::SCHEMA,
            'version' => $list['version'],
            'package' => ['places.json' => ['bytes' => \strlen($bytes), 'sha256' => hash('sha256', $bytes)]],
            'cdn' => self::CDN_BASE . $list['version'] . '/',
            'regions' => (array) ($cdn['regions'] ?? []),
            'names' => (array) ($cdn['names'] ?? []),
            'bases' => (array) ($cdn['bases'] ?? []),
        ];

        if (file_put_contents($this->folder . '/manifest.json', self::render($manifest)) === false) {
            return ['manifest.json cannot be written'];
        }

        return $this->problems(cdn: null);
    }

    /**
     * places.json decoded, and its bytes.
     *
     * @param string[] $problems
     *
     * @return array{0: array<string, mixed>|null, 1: string}
     */
    private function list(array &$problems): array
    {
        $bytes = @file_get_contents($this->folder . '/places.json');
        $list = \is_string($bytes) ? json_decode($bytes, true) : null;

        if (!\is_array($list) || (int) ($list['schema'] ?? 0) !== self::SCHEMA || preg_match('/^\d{4}\.\d{1,2}\.\d+$/', (string) ($list['version'] ?? '')) !== 1) {
            $problems[] = 'places.json is missing, not JSON, or not schema ' . self::SCHEMA . ' with a version (2026.11.1)';

            return [null, ''];
        }

        return [$list, (string) $bytes];
    }

    /**
     * What is wrong with the countries of places.json.
     *
     * @param array<string, mixed> $list
     * @param string[] $problems
     */
    private function checkList(array $list, array &$problems): void
    {
        if (array_keys($list) !== ['schema', 'version', 'countries', 'retired']) {
            $problems[] = 'places.json holds ' . implode(', ', array_keys($list)) . ', where it holds schema, version, countries and retired';
        }

        $seen = ['key' => [], 'code3' => [], 'numeric' => []];
        $previous = '';

        foreach ((array) ($list['countries'] ?? []) as $i => $country) {
            $key = (string) ($country['key'] ?? '#' . $i);

            if (!\is_array($country) || array_keys($country) !== self::COUNTRY) {
                $problems[] = $key . ': a country holds ' . implode(', ', self::COUNTRY) . ' in that order';

                continue;
            }

            $name = (string) $country['name'];
            $checks = [
                'its key is its two capital letters' => preg_match('/^[A-Z]{2}$/', $key) === 1 && $country['code2'] === $key,
                'its code3 is three capital letters' => preg_match('/^[A-Z]{3}$/', (string) $country['code3']) === 1,
                'its numeric code is three digits' => preg_match('/^\d{3}$/', (string) $country['numeric']) === 1,
                'its currency is three capital letters, or empty' => preg_match('/^([A-Z]{3})?$/', (string) $country['currency']) === 1,
                'its since is a version no later than the list\'s' => preg_match('/^\d{4}\.\d{1,2}\.\d+$/', (string) $country['since']) === 1 && version_compare((string) $country['since'], (string) $list['version'], '<='),
                'its name is set, trimmed, at most 255 characters, without control characters' => $name !== '' && trim($name) === $name && mb_strlen($name) <= self::NAME_MAX && preg_match('/[\x00-\x1F\x7F]/u', $name) !== 1,
                'its name has none of the characters the copy-clean gate keeps out' => str_replace(self::FORBIDDEN, '', $name) === $name,
                'the countries are in the order of their keys' => strcmp($previous, $key) < 0,
            ];

            foreach ($checks as $rule => $ok) {
                if (!$ok) {
                    $problems[] = $key . ': ' . $rule;
                }
            }

            foreach (['key' => $key, 'code3' => (string) $country['code3'], 'numeric' => (string) $country['numeric']] as $member => $value) {
                if (isset($seen[$member][$value])) {
                    $problems[] = $key . ': its ' . $member . ' ' . $value . ' is also ' . $seen[$member][$value] . '\'s';
                }

                $seen[$member][$value] = $key;
            }

            $previous = $key;
        }

        if ($seen['key'] === []) {
            $problems[] = 'places.json has no country';
        }

        foreach ((array) ($list['retired'] ?? []) as $record) {
            if (!\is_array($record) || preg_match('/^[A-Z]{2}$/', (string) ($record['key'] ?? '')) !== 1 || isset($seen['key'][$record['key']])
                || preg_match('/^\d{4}\.\d{1,2}\.\d+$/', (string) ($record['retired'] ?? '')) !== 1) {
                $problems[] = 'retired: each holds the key of a country no longer in the list and the version that dropped it';
            }
        }
    }

    /**
     * What is wrong with the CDN files' entries of one part.
     *
     * @param mixed $entries
     * @param string[] $problems
     */
    private function checkFiles(string $part, mixed $entries, string $count, Closure $valid, array &$problems): void
    {
        if (!\is_array($entries) || $entries === []) {
            $problems[] = 'manifest.json names no ' . $part . ' files';

            return;
        }

        foreach ($entries as $id => $entry) {
            $ok = $valid((string) $id)
                && \is_array($entry)
                && array_keys($entry) === ['file', 'bytes', 'sha256', 'json', 'json_sha256', $count]
                && $entry['file'] === $part . '/' . $id . '.json.gz'
                && \is_int($entry['bytes']) && $entry['bytes'] > 0 && \is_int($entry['json']) && $entry['json'] > 0
                && preg_match('/^[0-9a-f]{64}$/', (string) $entry['sha256']) === 1 && preg_match('/^[0-9a-f]{64}$/', (string) $entry['json_sha256']) === 1
                && \is_int($entry[$count]) && $entry[$count] > 0;

            if (!$ok) {
                $problems[] = 'manifest.json: the ' . $part . ' entry ' . $id . ' is not file, bytes, sha256, json, json_sha256 and ' . $count;
            }
        }
    }

    /**
     * The manifest as written: one entry a line, so a change reads as a change of its lines.
     *
     * @param array<string, mixed> $manifest
     */
    private static function render(array $manifest): string
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
        $parts = [];

        foreach ($manifest as $name => $value) {
            if (!\in_array($name, ['regions', 'names', 'bases'], true)) {
                $parts[] = json_encode($name, $flags) . ': ' . json_encode($value, $flags);

                continue;
            }

            $rows = [];

            foreach ((array) $value as $key => $entry) {
                $rows[] = json_encode((string) $key, $flags) . ': ' . json_encode($entry, $flags);
            }

            $parts[] = json_encode($name, $flags) . ': ' . ($rows === [] ? '{}' : "{\n  " . implode(",\n  ", $rows) . "\n}");
        }

        return "{\n" . implode(",\n", $parts) . "\n}\n";
    }
}

$options = getopt('', ['check', 'manifest::', 'cdn:']);
$tool = new PlacesPackage(folder: dirname(__DIR__, 2) . '/administrator/files/places');
$cdnPath = isset($options['cdn']) ? (string) $options['cdn'] : (isset($options['manifest']) && \is_string($options['manifest']) ? $options['manifest'] : '');
$cdn = null;

if ($cdnPath !== '') {
    $cdn = json_decode((string) @file_get_contents($cdnPath), true);

    if (!\is_array($cdn)) {
        fwrite(STDERR, "No CDN manifest at {$cdnPath}\n");
        exit(2);
    }
}

if (isset($options['manifest'])) {
    $problems = $tool->writeManifest(cdn: $cdn);

    if ($problems !== []) {
        fwrite(STDERR, "manifest.json:\n  " . implode("\n  ", $problems) . "\n");
        exit(1);
    }

    echo "manifest.json written.\n";
    exit(0);
}

if (!isset($options['check'])) {
    fwrite(STDERR, "Usage: php build/places/places.php --check [--cdn=<manifest.json of the CDN version folder>] | --manifest[=<manifest.json of the CDN version folder>]\n");
    exit(2);
}

$problems = $tool->problems(cdn: $cdn);

if ($problems !== []) {
    fwrite(STDERR, "The places files are not as the shop reads them:\n  " . implode("\n  ", $problems) . "\n");
    exit(1);
}

echo "The places files are as the shop reads them.\n";
exit(0);
