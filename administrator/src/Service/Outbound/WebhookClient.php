<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Outbound;

\defined('_JEXEC') or die;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * The POST of a webhook's request to the address the guard vetted, and to no other: the connection is pinned to the
 * vetted address (the host name still sent, so TLS checks the receiver's certificate against it), no proxy is used
 * whatever the environment names (http_proxy, HTTPS_PROXY, ALL_PROXY and the others curl would read), redirects are
 * not followed (the Location a redirect names is read and returned, for staff), the connection is given 5 seconds and
 * the whole request 15. A Retry-After the answer carries is read in seconds or as an HTTP date.
 *
 * @since  3.0.0
 */
final class WebhookClient
{
    /**
     * Seconds to connect.
     *
     * @since  3.0.0
     */
    public const CONNECT_SECONDS = 5;

    /**
     * Seconds for the whole request.
     *
     * @since  3.0.0
     */
    public const TOTAL_SECONDS = 15;

    /**
     * POST a body.
     *
     * @param string $url The address.
     * @param array{host: string, port: int, ip: string} $vetted The address the guard vetted for it.
     * @param string $body The body.
     * @param array<string, string> $headers The headers by name.
     *
     * @return array{status: int, body: string, error: string, retryAfter: int|null, location: string} status 0 when no
     *                                                                                                 answer came; location, what a redirect names (its first 2048 bytes), '' when none.
     *
     * @throws RuntimeException When PHP has no curl.
     *
     * @since  3.0.0
     */
    public function post(string $url, array $vetted, string $body, array $headers): array
    {
        if (!\function_exists('curl_init')) {
            throw new RuntimeException('Webhooks need PHP\'s curl extension.');
        }

        $lines = [];

        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        $retryAfter = null;
        $location = '';
        $handle = curl_init($url);
        $https = str_starts_with(strtolower($url), 'https:');

        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            // An empty proxy is curl's word for none: a proxy named in the environment would carry the request past
            // the pinned address.
            CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_SECONDS,
            CURLOPT_TIMEOUT => self::TOTAL_SECONDS,
            CURLOPT_PROTOCOLS => $https ? CURLPROTO_HTTPS : CURLPROTO_HTTP,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$retryAfter, &$location): int {
                if (preg_match('/^Retry-After:(.*)$/is', rtrim($line, "\r\n"), $match) === 1) {
                    $retryAfter = self::retryAfter(value: $match[1], now: time());
                } elseif (preg_match('/^Location:(.*)$/is', rtrim($line, "\r\n"), $match) === 1) {
                    $location = substr(trim($match[1]), 0, 2048);
                }

                return \strlen($line);
            },
        ]);

        // A host name is pinned to the address vetted for it; an address given as the host needs no name resolved.
        if (filter_var($vetted['host'], FILTER_VALIDATE_IP) === false) {
            curl_setopt($handle, CURLOPT_RESOLVE, [$vetted['host'] . ':' . $vetted['port'] . ':' . (str_contains($vetted['ip'], ':') ? '[' . $vetted['ip'] . ']' : $vetted['ip'])]);
        }

        $answer = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = $answer === false ? curl_error($handle) : '';

        return [
            'status' => $answer === false ? 0 : $status,
            'body' => \is_string($answer) ? substr($answer, 0, 255) : '',
            'error' => $error,
            'retryAfter' => $retryAfter,
            'location' => $location,
        ];
    }

    /**
     * The seconds a Retry-After asks to wait: a number of seconds, or an HTTP date (the IMF fixed date, the RFC 850
     * date or the asctime date, in GMT) less the moment it is read, a date passed asking for none. The day's name the
     * date leads with is not read: the day, month and year say the date. An RFC 850 year of two digits is the latest
     * year ending in them that is not more than 50 years ahead. Null for a value that is neither.
     *
     * @param string $value The header's value.
     * @param int $now The moment it is read, Unix seconds.
     *
     * @since  3.0.0
     */
    public static function retryAfter(string $value, int $now): ?int
    {
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');

        if (preg_match('/^\d{1,10}$/D', $value) === 1) {
            return (int) $value;
        }

        if (preg_match('/^[A-Za-z]{3}, (\d{2}) ([A-Za-z]{3}) (\d{4}) (\d{2}:\d{2}:\d{2}) GMT$/D', $value, $m) === 1) {
            [$day, $month, $year, $time] = [$m[1], $m[2], (int) $m[3], $m[4]];
        } elseif (preg_match('/^[A-Za-z]+, (\d{2})-([A-Za-z]{3})-(\d{2}) (\d{2}:\d{2}:\d{2}) GMT$/D', $value, $m) === 1) {
            $year = 2000 + (int) $m[3];
            $year -= $year > (int) gmdate('Y', $now) + 50 ? 100 : 0;
            [$day, $month, $time] = [$m[1], $m[2], $m[4]];
        } elseif (preg_match('/^[A-Za-z]{3} ([A-Za-z]{3}) (\d{1,2}) (\d{2}:\d{2}:\d{2}) (\d{4})$/D', $value, $m) === 1) {
            [$month, $day, $time, $year] = [$m[1], $m[2], $m[3], (int) $m[4]];
        } else {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!j M Y H:i:s', (int) $day . ' ' . $month . ' ' . $year . ' ' . $time, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();

        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }

        return max(0, $date->getTimestamp() - $now);
    }
}
