<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Media;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundAddressGuard;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundAddressRefused;
use Closure;
use finfo;
use Joomla\CMS\Factory;

/**
 * An image fetched from the address a REST API client gives (a media row {"type": "image", "url": "https://..."}),
 * into a file of this server's temporary folder, for the media upload path to store as it stores an upload. A link the
 * shop only shows from its address (a media row of type url) is asked for its status by the same requests, and nothing
 * of it is kept.
 *
 * The guards, each before a byte is kept: http and https only; the host resolved and every address it resolves to
 * public, the connection made to the address vetted and no other, through no proxy whatever the environment names, so
 * a DNS answer that changes in between cannot point inside (OutboundAddressGuard); a redirect followed only to an
 * address vetted the same way, at most MAX_REDIRECTS of them; the body cut off past Joomla's Media limit
 * (MediaLimits::fetch()), and the whole fetch past its seconds (DEFAULT_SECONDS); the file then judged by its content,
 * never by its name or the type the server states: an image of a type the shop takes, or nothing.
 *
 * @api READ ONLY: fetch an image from an outside address with the guards above; the answer is a temporary file the
 *      caller stores and removes. Or ask the status an outside address answers with, under the same guards.
 *
 * @since  3.0.0
 */
final class MediaFetch
{
    /**
     * The redirects followed, each to a vetted address.
     *
     * @since  3.0.0
     */
    public const MAX_REDIRECTS = 3;

    /**
     * The seconds a fetch may take, its redirects included.
     *
     * @since  3.0.0
     */
    public const DEFAULT_SECONDS = 15;

    /**
     * How an address is vetted: OutboundAddressGuard::vet() for http and https unless another check is given.
     *
     * @since  3.0.0
     */
    private readonly Closure $vet;

    /**
     * @param Closure|null $vet How an address is vetted, fn (string $url): array{host: string, port: int, ip: string},
     *                          throwing OutboundAddressRefused; null for OutboundAddressGuard::vet() with http allowed.
     * @param int|null $maxBytes The largest body taken; null for Joomla's Media limit ({@see MediaLimits::fetch()}).
     * @param int|null $seconds The seconds a fetch may take, redirects included; null for {@see self::DEFAULT_SECONDS}.
     *
     * @since  3.0.0
     */
    public function __construct(?Closure $vet = null, private ?int $maxBytes = null, private ?int $seconds = null)
    {
        $this->vet = $vet ?? static fn (string $url): array => OutboundAddressGuard::vet(url: $url, httpsOnly: false);
        $this->maxBytes ??= MediaLimits::fetch();
        $this->seconds ??= self::DEFAULT_SECONDS;
    }

    /**
     * The sha256 of an address, as a media row keeps it beside the address (source_url_hash): the same address is not
     * fetched twice for one record.
     *
     * @param string $url The address.
     *
     * @since  3.0.0
     */
    public static function urlHash(string $url): string
    {
        return hash('sha256', trim($url));
    }

    /**
     * Fetch the image at an address.
     *
     * @param string $url The address.
     * @param string[] $allowedMimes The image types the shop takes (Options, Images, Allowed Image Types).
     *
     * @return array{file: string, name: string, mime: string} The temporary file (the caller removes it), the name the
     *                                                         address gives the image, its type read from its content.
     *
     * @throws MediaFetchRefused When the address, a redirect, the answer or the file is refused.
     *
     * @since  3.0.0
     */
    public function fetch(string $url, array $allowedMimes): array
    {
        $file = (string) tempnam((string) Factory::getApplication()->get('tmp_path', sys_get_temp_dir()), 'fetch-');

        try {
            ['status' => $status, 'address' => $address, 'redirects' => $redirects] = $this->follow(url: $url, file: $file);

            if ($redirects) {
                throw new MediaFetchRefused(MediaFetchRefused::REDIRECTS, self::MAX_REDIRECTS);
            }

            if ($status < 200 || $status >= 300) {
                throw new MediaFetchRefused(MediaFetchRefused::STATUS, $status);
            }

            $mime = strtolower((string) (new finfo(FILEINFO_MIME_TYPE))->file($file));

            if (!\in_array($mime, array_map('strtolower', $allowedMimes), true)) {
                throw new MediaFetchRefused(MediaFetchRefused::TYPE, $mime);
            }

            return ['file' => $file, 'name' => self::nameOf(url: $address), 'mime' => $mime];
        } catch (MediaFetchRefused $refused) {
            @unlink($file);

            throw $refused;
        }
    }

    /**
     * The status an address answers with, its headers alone asked for: where a redirect leads when it redirects, and
     * the redirect's own status when it still redirects after MAX_REDIRECTS of them. For a link the shop shows from
     * its address and never fetches, so neither the size nor the type of what is there is judged.
     *
     * @param string $url The address.
     *
     * @throws MediaFetchRefused When the address or a redirect is refused, or nothing answers.
     *
     * @since  3.0.0
     */
    public function status(string $url): int
    {
        return $this->follow(url: $url)['status'];
    }

    /**
     * Ask an address and follow its redirects, each vetted as a new address, at most MAX_REDIRECTS of them and within
     * the seconds allowed.
     *
     * @param string $url The address.
     * @param string|null $file The temporary file the body is written to; null for the headers alone.
     *
     * @return array{status: int, address: string, redirects: bool} The last answer's status, the address that gave it,
     *                                                              and whether it redirects still.
     *
     * @throws MediaFetchRefused When an address is refused, a transfer fails or takes too long, or a body is too large.
     *
     * @since  3.0.0
     */
    private function follow(string $url, ?string $file = null): array
    {
        if (!\function_exists('curl_init')) {
            throw new MediaFetchRefused(MediaFetchRefused::UNAVAILABLE);
        }

        $deadline = microtime(true) + (int) $this->seconds;
        $current = $url;
        $method = $file === null ? 'HEAD' : 'GET';
        $hop = 0;

        while (true) {
            $left = $deadline - microtime(true);

            if ($left <= 0) {
                throw new MediaFetchRefused(MediaFetchRefused::TIMEOUT, (int) $this->seconds);
            }

            [$status, $location] = $this->request(url: $current, method: $method, seconds: $left, file: $file);

            // A server that does not answer HEAD (405, 501) is asked as a fetch asks, and what follows with it.
            if ($method === 'HEAD' && \in_array($status, [405, 501], true)) {
                $method = 'GET';

                continue;
            }

            $redirects = $status >= 300 && $status < 400 && $location !== '';

            if (!$redirects || $hop >= self::MAX_REDIRECTS) {
                return ['status' => $status, 'address' => $current, 'redirects' => $redirects];
            }

            $current = self::resolved(base: $current, location: $location);
            $hop++;
        }
    }

    /**
     * One request: the address vetted, the connection pinned to the vetted address, no redirect followed by the
     * transport. The body is written to the file and cut off past the size allowed; with no file, the request ends
     * with the headers.
     *
     * @param string $url The address.
     * @param string $method GET, or HEAD when no body is wanted.
     * @param float $seconds The seconds left.
     * @param string|null $file The temporary file, emptied first; null for the headers alone.
     *
     * @return array{0: int, 1: string} The status and, for a redirect, its Location.
     *
     * @throws MediaFetchRefused When the address is refused, the transfer fails, or the body is too large.
     *
     * @since  3.0.0
     */
    private function request(string $url, string $method, float $seconds, ?string $file): array
    {
        try {
            $vetted = ($this->vet)($url);
        } catch (OutboundAddressRefused $e) {
            throw new MediaFetchRefused(match ($e->reason) {
                OutboundAddressRefused::SCHEME => MediaFetchRefused::SCHEME,
                OutboundAddressRefused::NOT_URL => MediaFetchRefused::NOT_URL,
                default => MediaFetchRefused::NOT_PUBLIC,
            });
        }

        $out = $file === null ? null : fopen($file, 'wb');

        if ($out === false) {
            throw new MediaFetchRefused(MediaFetchRefused::UNAVAILABLE);
        }

        $location = '';
        $limit = (int) $this->maxBytes;
        $tooLarge = false;
        $answered = false;
        $https = str_starts_with(strtolower($url), 'https:');
        $handle = curl_init($url);

        curl_setopt_array($handle, [
            CURLOPT_NOBODY => $method === 'HEAD',
            CURLOPT_FOLLOWLOCATION => false,
            // An empty proxy is curl's word for none: a proxy named in the environment would carry the request past
            // the pinned address.
            CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT_MS => (int) max(1, min($seconds, 10) * 1000),
            CURLOPT_TIMEOUT_MS => (int) max(1, $seconds * 1000),
            CURLOPT_PROTOCOLS => $https ? CURLPROTO_HTTPS : CURLPROTO_HTTP,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'Alfa Commerce image fetch',
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$location): int {
                if (preg_match('/^Location:\s*(\S+)\s*$/i', $line, $match) === 1) {
                    $location = $match[1];
                }

                return \strlen($line);
            },
        ] + ($out === null ? [
            // The headers are all that is asked for: a body is stopped at its first bytes.
            CURLOPT_WRITEFUNCTION => static function () use (&$answered): int {
                $answered = true;

                return 0;
            },
        ] : [
            CURLOPT_FILE => $out,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => static function ($curl, $expected, $received) use ($limit, &$tooLarge): int {
                // A body larger than allowed is cut off as it arrives, whatever size the server announced.
                if ($expected > $limit || $received > $limit) {
                    $tooLarge = true;

                    return 1;
                }

                return 0;
            },
        ]));

        // A host name is pinned to the address vetted for it; an address given as the host needs no name resolved.
        if (filter_var($vetted['host'], FILTER_VALIDATE_IP) === false) {
            curl_setopt($handle, CURLOPT_RESOLVE, [$vetted['host'] . ':' . $vetted['port'] . ':' . (str_contains($vetted['ip'], ':') ? '[' . $vetted['ip'] . ']' : $vetted['ip'])]);
        }

        $done = curl_exec($handle);
        $errno = curl_errno($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        if ($out !== null) {
            fclose($out);
        }

        if ($tooLarge) {
            throw new MediaFetchRefused(MediaFetchRefused::TOO_LARGE, (int) round($limit / 1048576));
        }

        if ($done === false && !$answered) {
            throw $errno === CURLE_OPERATION_TIMEDOUT
                ? new MediaFetchRefused(MediaFetchRefused::TIMEOUT, (int) $this->seconds)
                : new MediaFetchRefused(MediaFetchRefused::TRANSFER, (string) curl_strerror($errno));
        }

        return [$status, $location];
    }

    /**
     * A redirect's Location as an absolute address: an absolute one as it is, a path or a query against the address
     * that answered.
     *
     * @param string $base The address that answered.
     * @param string $location Its Location.
     *
     * @since  3.0.0
     */
    private static function resolved(string $base, string $location): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location) === 1) {
            return $location;
        }

        $parts = parse_url($base);
        $origin = ($parts['scheme'] ?? 'http') . '://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');

        if (str_starts_with($location, '//')) {
            return ($parts['scheme'] ?? 'http') . ':' . $location;
        }

        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }

        $path = (string) ($parts['path'] ?? '/');

        if (str_starts_with($location, '?')) {
            return $origin . $path . $location;
        }

        return $origin . substr($path, 0, (int) strrpos($path, '/') + 1) . $location;
    }

    /**
     * The name an address gives its image: the last segment of its path, or "image" when it has none.
     *
     * @param string $url The address.
     *
     * @since  3.0.0
     */
    private static function nameOf(string $url): string
    {
        $name = rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)));

        return trim($name) !== '' ? $name : 'image';
    }
}
