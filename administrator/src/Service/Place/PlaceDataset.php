<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Place;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Closure;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Version;
use RuntimeException;
use Throwable;

/**
 * Alfa Commerce's countries and regions list: the part the package carries, and the files of it cdn.alfacommerce.gr
 * serves.
 *
 * THE PACKAGE PART (files/places): every country with its codes, its currency and its English name (places.json), and
 * the manifest that names every file of the list, here and on the CDN, with its size and SHA-256. The package carries
 * no region and no name in another language. A package file is read only when it is exactly what the manifest says.
 *
 * THE CDN FILES: the regions of every country, one file a country, every country alike, with their English names; and
 * the names of the countries and regions in each language Joomla offers, one file a language, named by its Joomla tag
 * (el-GR). One is downloaded only when it is needed (staff load a country's regions; a content language other than
 * English needs its names) and is taken only when it is exactly the file the manifest names, as it is served or once
 * decompressed. A download that fails, or brings anything else, changes nothing ({@see PlaceDataUnavailable}). Every
 * download, a click's or the background work's, goes through download() and is written in the background work's log.
 *
 * The CDN is never asked by a storefront request: the shop's places and their names live in its database.
 *
 * @since  3.0.0
 */
final class PlaceDataset
{
    /**
     * The shape of the files this code reads.
     *
     * @since  3.0.0
     */
    public const SCHEMA = 1;

    /**
     * The only address the CDN files are taken from.
     *
     * @since  3.0.0
     */
    public const CDN_HOST = 'https://cdn.alfacommerce.gr/';

    /**
     * Seconds a download may take.
     *
     * @since  3.0.0
     */
    public const TIMEOUT = 15;

    /**
     * The decoded files read in this process, by path.
     *
     * @var array<string, array>
     *
     * @since  3.0.0
     */
    private array $files = [];

    /**
     * The language files downloaded in this process, by their language: one download a language, however many
     * countries a request loads.
     *
     * @var array<string, array<string, string>>
     *
     * @since  3.0.0
     */
    private array $languages = [];

    /**
     * @param string|null $folder The package part's folder; the installed component's when absent.
     * @param Closure|null $fetch How a CDN file is fetched: fn (string $url): string, the body, throwing on any
     *                            failure (a PlaceDataUnavailable it throws keeps its kind, any other is a CDN that
     *                            could not be reached); an HTTPS GET when absent.
     *
     * @since  3.0.0
     */
    public function __construct(private readonly ?string $folder = null, private readonly ?Closure $fetch = null)
    {
    }

    /**
     * The version of the list.
     *
     * @since  3.0.0
     */
    public function version(): string
    {
        return (string) $this->manifest()['version'];
    }

    /**
     * The manifest.
     *
     * @return array<string, mixed>
     *
     * @throws PlaceDataUnavailable When it cannot be read.
     *
     * @since  3.0.0
     */
    public function manifest(): array
    {
        if (isset($this->files['manifest.json'])) {
            return $this->files['manifest.json'];
        }

        $bytes = @file_get_contents($this->folder() . '/manifest.json');
        $manifest = \is_string($bytes) ? json_decode($bytes, true) : null;

        if (!\is_array($manifest) || (int) ($manifest['schema'] ?? 0) !== self::SCHEMA || !\is_string($manifest['version'] ?? null)) {
            throw new PlaceDataUnavailable('The list of countries and regions of this installation cannot be read (files/places/manifest.json): install Alfa Commerce again.', PlaceDataUnavailable::PACKAGE);
        }

        return $this->files['manifest.json'] = $manifest;
    }

    /**
     * Every country of the list, by key: its codes, numeric code, currency, the version that first carried it and its
     * English name.
     *
     * @return array<string, array{key: string, code2: string, code3: string, numeric: string, currency: string, since: string, name: string}>
     *
     * @since  3.0.0
     */
    public function countries(): array
    {
        $countries = [];

        foreach ((array) ($this->packageFile('places.json')['countries'] ?? []) as $country) {
            $countries[(string) $country['key']] = $country;
        }

        return $countries;
    }

    /**
     * The keys the list no longer has, with the version that dropped each.
     *
     * @return array<string, string>
     *
     * @since  3.0.0
     */
    public function retired(): array
    {
        $retired = [];

        foreach ((array) ($this->packageFile('places.json')['retired'] ?? []) as $record) {
            $retired[(string) $record['key']] = (string) $record['retired'];
        }

        return $retired;
    }

    /**
     * How many places inside a country the list has; 0 for a country without regions.
     *
     * @param string $country The country's key.
     *
     * @since  3.0.0
     */
    public function regionCount(string $country): int
    {
        return (int) ($this->manifest()['regions'][$country]['places'] ?? 0);
    }

    /**
     * A country's places, downloaded, by key, parents first: each one's key, its parent's key, its level, its ISO 3166-2
     * code, the version that first carried it and its English name.
     *
     * @param string $country The country's key.
     *
     * @return array<string, array{key: string, parent: string, level: int, code: string, since: string, name: string}>
     *
     * @throws PlaceDataUnavailable When the country has no regions in the list, or the download failed.
     *
     * @since  3.0.0
     */
    public function regions(string $country): array
    {
        $entry = $this->manifest()['regions'][$country] ?? null;

        if (!\is_array($entry)) {
            throw new PlaceDataUnavailable(\sprintf('The list has no regions for %s.', $country), PlaceDataUnavailable::NOT_LISTED);
        }

        $data = $this->download(entry: $entry);

        if ((string) ($data['country'] ?? '') !== $country) {
            throw new PlaceDataUnavailable(\sprintf('The file of the regions of %s holds another country: nothing was changed.', $country), PlaceDataUnavailable::WRONG_FILE);
        }

        $places = [];

        foreach ((array) ($data['places'] ?? []) as $place) {
            if (\is_array($place) && isset($place['key'], $place['parent'], $place['code'], $place['name'])) {
                $places[(string) $place['key']] = [
                    'key' => (string) $place['key'],
                    'parent' => (string) $place['parent'],
                    'level' => (int) ($place['level'] ?? 1),
                    'code' => (string) $place['code'],
                    'since' => (string) ($place['since'] ?? $this->version()),
                    'name' => (string) $place['name'],
                ];
            }
        }

        return $places;
    }

    /**
     * Where a content language's names come from: its file on the CDN (the file of its Joomla tag, else the file of its
     * language alone: de-BE reads de-DE), or English, the package's, for English and for a language the list has no
     * file for.
     *
     * @param string $tag A language tag or table suffix: el-GR, de_de.
     *
     * @return array{kind: string, id: string} kind 'cdn' with the file's tag, or 'english' with ''.
     *
     * @since  3.0.0
     */
    public function languageSource(string $tag): array
    {
        $wanted = strtolower(str_replace('_', '-', trim($tag)));
        $files = [];

        foreach (array_keys((array) ($this->manifest()['names'] ?? [])) as $file) {
            $files[strtolower((string) $file)] = (string) $file;
        }

        $base = explode('-', $wanted)[0];
        $file = $files[$wanted] ?? (string) ($this->manifest()['bases'][$base] ?? '');

        if ($base === 'en' || $file === '' || !isset($this->manifest()['names'][$file])) {
            return ['kind' => 'english', 'id' => ''];
        }

        return ['kind' => 'cdn', 'id' => $file];
    }

    /**
     * The names of a language file of the CDN, downloaded: key => name.
     *
     * @param string $id The file's Joomla tag ({@see self::languageSource()}).
     *
     * @return array<string, string>
     *
     * @throws PlaceDataUnavailable When the download failed or brought another file.
     *
     * @since  3.0.0
     */
    public function languageNames(string $id): array
    {
        if (isset($this->languages[$id])) {
            return $this->languages[$id];
        }

        $entry = $this->manifest()['names'][$id] ?? null;

        if (!\is_array($entry)) {
            throw new PlaceDataUnavailable(\sprintf('The list has no names in the language %s.', $id), PlaceDataUnavailable::NOT_LISTED);
        }

        $data = $this->download(entry: $entry);

        if ((string) ($data['language'] ?? '') !== $id) {
            throw new PlaceDataUnavailable(\sprintf('The file of the names in %s holds another language: nothing was changed.', $id), PlaceDataUnavailable::WRONG_FILE);
        }

        return $this->languages[$id] = array_map('strval', (array) ($data['names'] ?? []));
    }

    /**
     * A file of the package, decoded, when its size and SHA-256 are the manifest's.
     *
     * @param string $path Its path in the package part.
     *
     * @return array<string, mixed>
     *
     * @throws PlaceDataUnavailable When it is missing or not the manifest's.
     *
     * @since  3.0.0
     */
    private function packageFile(string $path): array
    {
        if (isset($this->files[$path])) {
            return $this->files[$path];
        }

        $entry = $this->manifest()['package'][$path] ?? null;
        $bytes = @file_get_contents($this->folder() . '/' . $path);

        if (!\is_array($entry) || !\is_string($bytes) || \strlen($bytes) !== (int) $entry['bytes'] || !hash_equals((string) $entry['sha256'], hash('sha256', $bytes))) {
            throw new PlaceDataUnavailable(\sprintf('The file files/places/%s of this installation is not the one its list names: install Alfa Commerce again.', $path), PlaceDataUnavailable::PACKAGE);
        }

        $data = json_decode($bytes, true);

        if (!\is_array($data) || (int) ($data['schema'] ?? 0) !== self::SCHEMA || (string) ($data['version'] ?? '') !== $this->version()) {
            throw new PlaceDataUnavailable(\sprintf('The file files/places/%s of this installation cannot be read: install Alfa Commerce again.', $path), PlaceDataUnavailable::PACKAGE);
        }

        return $this->files[$path] = $data;
    }

    /**
     * Download a file of the CDN and decode it, when it is exactly the file the manifest names: as served (gzip) or
     * decompressed by the transport. Every download, whoever asked for it, is written in the background work's log,
     * the ones that failed with the reason.
     *
     * @param array{file: string, bytes: int, sha256: string, json: int, json_sha256: string} $entry Its manifest entry.
     *
     * @return array<string, mixed>
     *
     * @throws PlaceDataUnavailable When the download failed or brought another file.
     *
     * @since  3.0.0
     */
    private function download(array $entry): array
    {
        $base = (string) ($this->manifest()['cdn'] ?? '');
        $file = (string) ($entry['file'] ?? '');

        if (!str_starts_with($base, self::CDN_HOST) || preg_match('~^[a-z]+/[A-Za-z0-9-]+\.json\.gz$~', $file) !== 1) {
            throw new PlaceDataUnavailable('The list of this installation names no file of cdn.alfacommerce.gr: install Alfa Commerce again.', PlaceDataUnavailable::PACKAGE);
        }

        try {
            $data = $this->fetched(base: $base, file: $file, entry: $entry);
        } catch (PlaceDataUnavailable $e) {
            Tasks::log(entry: \sprintf('Countries and regions: %s%s was not downloaded: %s', $base, $file, $e->getMessage()), priority: Log::WARNING);

            throw $e;
        }

        Tasks::log(entry: \sprintf('Countries and regions: %s%s downloaded (%d bytes).', $base, $file, (int) $entry['bytes']), priority: Log::INFO);

        return $data;
    }

    /**
     * A file of the CDN fetched and decoded, when it is exactly the file the manifest names.
     *
     * @param string $base The CDN folder of the list's version.
     * @param string $file The file's path in it.
     * @param array{file: string, bytes: int, sha256: string, json: int, json_sha256: string} $entry Its manifest entry.
     *
     * @return array<string, mixed>
     *
     * @throws PlaceDataUnavailable When the fetch failed or brought another file.
     *
     * @since  3.0.0
     */
    private function fetched(string $base, string $file, array $entry): array
    {
        try {
            $body = $this->fetch !== null ? (string) ($this->fetch)($base . $file) : $this->get(url: $base . $file, file: $file);
        } catch (PlaceDataUnavailable $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new PlaceDataUnavailable(\sprintf('cdn.alfacommerce.gr could not be reached (%s).', $e->getMessage()), PlaceDataUnavailable::UNREACHABLE, $e);
        }

        $json = null;

        if (\strlen($body) === (int) $entry['bytes'] && hash_equals((string) $entry['sha256'], hash('sha256', $body))) {
            $json = @gzdecode($body, (int) $entry['json'] + 1);
        } elseif (\strlen($body) === (int) $entry['json']) {
            $json = $body;
        }

        if (!\is_string($json) || \strlen($json) !== (int) $entry['json'] || !hash_equals((string) $entry['json_sha256'], hash('sha256', $json))) {
            throw new PlaceDataUnavailable(\sprintf('cdn.alfacommerce.gr sent another file than %s of this list: nothing was changed.', $file), PlaceDataUnavailable::WRONG_FILE);
        }

        $data = json_decode($json, true);

        if (!\is_array($data) || (int) ($data['schema'] ?? 0) !== self::SCHEMA || (string) ($data['version'] ?? '') !== $this->version()) {
            throw new PlaceDataUnavailable(\sprintf('The file %s of cdn.alfacommerce.gr cannot be read: nothing was changed.', $file), PlaceDataUnavailable::WRONG_FILE);
        }

        return $data;
    }

    /**
     * An HTTPS GET of the file as it is stored: no compression is asked, so the body is the file's own bytes.
     *
     * @param string $url The file's address.
     * @param string $file Its path in the list, for the message.
     *
     * @throws PlaceDataUnavailable When the answer is not the file ({@see self::answerOf()}).
     * @throws RuntimeException When no answer came.
     *
     * @since  3.0.0
     */
    private function get(string $url, string $file): string
    {
        $http = (new HttpFactory())->getHttp(['userAgent' => (new Version())->getUserAgent('Joomla', true, false)]);
        $response = $http->get($url, [], self::TIMEOUT);

        return self::answerOf(status: $response->getStatusCode(), body: (string) $response->getBody(), file: $file);
    }

    /**
     * The file a CDN answer brings, or why it brings none: a 4xx says the file is not on cdn.alfacommerce.gr (404 for
     * a file not uploaded), any other answer but 200 that the CDN could not be reached as it should.
     *
     * @param int $status The answer's HTTP status.
     * @param string $body The answer's body.
     * @param string $file The file's path in the list, for the message.
     *
     * @throws PlaceDataUnavailable When the answer is not a 200.
     *
     * @since  3.0.0
     */
    public static function answerOf(int $status, string $body, string $file): string
    {
        if ($status === 200) {
            return $body;
        }

        if ($status >= 400 && $status < 500) {
            throw new PlaceDataUnavailable(\sprintf('The file %s of this list is not on cdn.alfacommerce.gr (HTTP %d).', $file, $status), PlaceDataUnavailable::MISSING);
        }

        throw new PlaceDataUnavailable(\sprintf('cdn.alfacommerce.gr could not be reached (HTTP %d).', $status), PlaceDataUnavailable::UNREACHABLE);
    }

    /**
     * The package part's folder.
     *
     * @since  3.0.0
     */
    private function folder(): string
    {
        return $this->folder ?? JPATH_ADMINISTRATOR . '/components/com_alfa/files/places';
    }
}
