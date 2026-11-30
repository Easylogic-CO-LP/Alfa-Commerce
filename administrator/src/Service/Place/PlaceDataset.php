<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Place;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Closure;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Version;
use Throwable;

/**
 * The countries and regions list this package carries, and the files of it that cdn.alfacommerce.gr serves.
 *
 * THE PACKAGE PART (files/places, built from Unicode CLDR by build/places/build.php): every country with its codes and
 * currency, the regions of the countries it carries whole (Greece, Cyprus) and Spain's places outside the EU VAT area,
 * their English and Greek names, and the manifest that names every file, here and on the CDN, with its size and
 * SHA-256. A package file is read only when it is exactly what the manifest says.
 *
 * THE CDN FILES: the regions of every other country, one file a country, and the names in every other language, one
 * file a language. One is downloaded only when it is needed (staff load a country's regions; the shop has a content
 * language the package carries no names for) and is taken only when it is exactly the file the manifest names, as it
 * is served or once decompressed. A download that fails, or brings anything else, changes nothing
 * ({@see PlaceDataUnavailable}).
 *
 * The CDN is never asked by a storefront request: the shop's places and their names live in its database.
 *
 * @since  2.3.0
 */
final class PlaceDataset
{
    /**
     * The shape of the files this code reads.
     *
     * @since  2.3.0
     */
    public const SCHEMA = 1;

    /**
     * The only address the CDN files are taken from.
     *
     * @since  2.3.0
     */
    public const CDN_HOST = 'https://cdn.alfacommerce.gr/';

    /**
     * Seconds a download may take.
     *
     * @since  2.3.0
     */
    public const TIMEOUT = 15;

    /**
     * The decoded files read in this process, by path.
     *
     * @var array<string, array>
     *
     * @since  2.3.0
     */
    private array $files = [];

    /**
     * @param string|null $folder The package part's folder; the installed component's when absent.
     * @param Closure|null $fetch How a CDN file is fetched: fn (string $url): string, the body, throwing on any
     *                            failure (a PlaceDataUnavailable it throws keeps its kind, any other is a CDN that
     *                            could not be reached); an HTTPS GET when absent.
     *
     * @since  2.3.0
     */
    public function __construct(private readonly ?string $folder = null, private readonly ?Closure $fetch = null)
    {
    }

    /**
     * The version of the list.
     *
     * @since  2.3.0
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
     * @since  2.3.0
     */
    public function manifest(): array
    {
        if (isset($this->files['manifest.json'])) {
            return $this->files['manifest.json'];
        }

        $bytes = @file_get_contents($this->folder() . '/manifest.json');
        $manifest = \is_string($bytes) ? json_decode($bytes, true) : null;

        if (!\is_array($manifest) || (int) ($manifest['schema'] ?? 0) !== self::SCHEMA || !\is_string($manifest['version'] ?? null)) {
            throw new PlaceDataUnavailable('The list of countries and regions of this installation cannot be read (files/places/manifest.json): install the package again.', PlaceDataUnavailable::PACKAGE);
        }

        return $this->files['manifest.json'] = $manifest;
    }

    /**
     * Every country of the list, by key: its codes, numeric code, currency and the version that first carried it.
     *
     * @return array<string, array{key: string, code2: string, code3: string, numeric: string, currency: string, since: string}>
     *
     * @since  2.3.0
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
     * The places below a country the package carries, by key, parents first.
     *
     * @return array<string, array{key: string, parent: string, level: int, code: string, since: string}>
     *
     * @since  2.3.0
     */
    public function places(): array
    {
        $places = [];

        foreach ((array) ($this->packageFile('places.json')['places'] ?? []) as $place) {
            $places[(string) $place['key']] = $place;
        }

        return $places;
    }

    /**
     * The keys the list no longer has, with the version that dropped each.
     *
     * @return array<string, string>
     *
     * @since  2.3.0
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
     * The countries whose regions the package carries whole: loading them needs no download.
     *
     * @return string[]
     *
     * @since  2.3.0
     */
    public function whole(): array
    {
        return array_map(static fn (array $entry): string => (string) $entry['country'], (array) ($this->manifest()['whole'] ?? []));
    }

    /**
     * The names the package carries in one of its languages (en, el), by key.
     *
     * @param string $language The list's language: en or el.
     *
     * @return array<string, string>
     *
     * @since  2.3.0
     */
    public function packageNames(string $language): array
    {
        return array_map('strval', (array) ($this->packageFile('names/' . $language . '.json')['names'] ?? []));
    }

    /**
     * How many places inside a country the list has; 0 for a country without regions.
     *
     * @param string $country The country's key.
     *
     * @since  2.3.0
     */
    public function regionCount(string $country): int
    {
        if (\in_array($country, $this->whole(), true)) {
            foreach ((array) ($this->manifest()['whole'] ?? []) as $entry) {
                if ((string) $entry['country'] === $country) {
                    return (int) $entry['places'];
                }
            }
        }

        return (int) ($this->manifest()['regions'][$country]['places'] ?? 0);
    }

    /**
     * Whether loading a country's regions needs a download.
     *
     * @param string $country The country's key.
     *
     * @since  2.3.0
     */
    public function regionsNeedDownload(string $country): bool
    {
        return !\in_array($country, $this->whole(), true) && isset($this->manifest()['regions'][$country]);
    }

    /**
     * A country's places with their English and Greek names: from the package for a country it carries whole, else
     * downloaded.
     *
     * @param string $country The country's key.
     *
     * @return array{places: array<string, array{key: string, parent: string, level: int, code: string}>, names: array{en: array<string, string>, el: array<string, string>}}
     *
     * @throws PlaceDataUnavailable When the country has no regions in the list, or the download failed.
     *
     * @since  2.3.0
     */
    public function regions(string $country): array
    {
        if (\in_array($country, $this->whole(), true)) {
            $places = array_filter($this->places(), static fn (array $place): bool => str_starts_with((string) $place['key'], $country . '-'));

            return ['places' => $places, 'names' => ['en' => $this->packageNames('en'), 'el' => $this->packageNames('el')]];
        }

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
            $places[(string) $place['key']] = $place;
        }

        return [
            'places' => $places,
            'names' => [
                'en' => array_map('strval', (array) ($data['names']['en'] ?? [])),
                'el' => array_map('strval', (array) ($data['names']['el'] ?? [])),
            ],
        ];
    }

    /**
     * Where a content language's names come from: the package (its English or Greek), a file of the CDN, or nowhere
     * (the list has no names in that language, and English stays).
     *
     * @param string $tag A language tag or table suffix: el-GR, de_de.
     *
     * @return array{kind: string, id: string} kind 'package' (id en or el), 'cdn' (id the file's language) or 'none'.
     *
     * @since  2.3.0
     */
    public function languageSource(string $tag): array
    {
        $suffix = MultilingualHelper::normaliseTag(tag: $tag);
        $locales = (array) ($this->manifest()['locales'] ?? []);
        $id = $locales[$suffix] ?? $locales[explode('_', $suffix)[0]] ?? null;
        $packaged = array_map('strval', (array) ($this->manifest()['languages'] ?? []));

        if (\is_string($id) && \in_array($id, $packaged, true)) {
            return ['kind' => 'package', 'id' => $id];
        }

        if (\is_string($id) && isset($this->manifest()['names'][$id])) {
            return ['kind' => 'cdn', 'id' => $id];
        }

        return ['kind' => 'none', 'id' => ''];
    }

    /**
     * The names of a language file of the CDN, downloaded: key => name.
     *
     * @param string $id The file's language ({@see self::languageSource()}).
     *
     * @return array<string, string>
     *
     * @throws PlaceDataUnavailable When the download failed or brought another file.
     *
     * @since  2.3.0
     */
    public function languageNames(string $id): array
    {
        $entry = $this->manifest()['names'][$id] ?? null;

        if (!\is_array($entry)) {
            throw new PlaceDataUnavailable(\sprintf('The list has no names in the language %s.', $id), PlaceDataUnavailable::NOT_LISTED);
        }

        $data = $this->download(entry: $entry);

        if ((string) ($data['language'] ?? '') !== $id) {
            throw new PlaceDataUnavailable(\sprintf('The file of the names in %s holds another language: nothing was changed.', $id), PlaceDataUnavailable::WRONG_FILE);
        }

        return array_map('strval', (array) ($data['names'] ?? []));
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
     * @since  2.3.0
     */
    private function packageFile(string $path): array
    {
        if (isset($this->files[$path])) {
            return $this->files[$path];
        }

        $entry = $this->manifest()['package'][$path] ?? null;
        $bytes = @file_get_contents($this->folder() . '/' . $path);

        if (!\is_array($entry) || !\is_string($bytes) || \strlen($bytes) !== (int) $entry['bytes'] || !hash_equals((string) $entry['sha256'], hash('sha256', $bytes))) {
            throw new PlaceDataUnavailable(\sprintf('The file files/places/%s of this installation is not the one its list names: install the package again.', $path), PlaceDataUnavailable::PACKAGE);
        }

        $data = json_decode($bytes, true);

        if (!\is_array($data) || (int) ($data['schema'] ?? 0) !== self::SCHEMA || (string) ($data['version'] ?? '') !== $this->version()) {
            throw new PlaceDataUnavailable(\sprintf('The file files/places/%s of this installation cannot be read: install the package again.', $path), PlaceDataUnavailable::PACKAGE);
        }

        return $this->files[$path] = $data;
    }

    /**
     * Download a file of the CDN and decode it, when it is exactly the file the manifest names: as served (gzip) or
     * decompressed by the transport.
     *
     * @param array{file: string, bytes: int, sha256: string, json: int, json_sha256: string} $entry Its manifest entry.
     *
     * @return array<string, mixed>
     *
     * @throws PlaceDataUnavailable When the download failed or brought another file.
     *
     * @since  2.3.0
     */
    private function download(array $entry): array
    {
        $base = (string) ($this->manifest()['cdn'] ?? '');
        $file = (string) ($entry['file'] ?? '');

        if (!str_starts_with($base, self::CDN_HOST) || preg_match('~^[a-z]+/[A-Za-z0-9_]+\.json\.gz$~', $file) !== 1) {
            throw new PlaceDataUnavailable('The list of this installation names no file of cdn.alfacommerce.gr: install the package again.', PlaceDataUnavailable::PACKAGE);
        }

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
     * @throws \RuntimeException When no answer came.
     *
     * @since  2.3.0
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
     * @since  2.3.0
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
     * @since  2.3.0
     */
    private function folder(): string
    {
        return $this->folder ?? JPATH_ADMINISTRATOR . '/components/com_alfa/files/places';
    }
}
