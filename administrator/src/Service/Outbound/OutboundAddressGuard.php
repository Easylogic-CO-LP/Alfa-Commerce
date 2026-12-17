<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Outbound;

\defined('_JEXEC') or die;

/**
 * The one check of an address the shop connects to on an outside party's word (an image's URL a REST API client
 * gives, a webhook's address staff enter): the host is resolved and every address it resolves to must be public and
 * routable, never loopback, private, link-local (a cloud's metadata address), unique-local, shared address space or
 * reserved. An IPv6 address that carries an IPv4 address is refused whatever it carries (IPv4-mapped, IPv4-compatible,
 * IPv4-translated, NAT64 64:ff9b::/96 and 64:ff9b:1::/48, 6to4 and Teredo): the IPv4 address it reaches is not judged
 * through it, so none of them leads inside. One is left out instead: the address a network with DNS64 adds to a name,
 * which is the name's own IPv4 address written as 64:ff9b::/96; that IPv4 address is judged, and is the one connected
 * to. The caller connects to the address vetted here and to no other (the connection is pinned to it), so a DNS answer
 * that changes between the check and the connection cannot point inside; its transport uses no proxy, whatever the
 * environment names, and follows no redirect by itself: a redirect's address, where the caller follows one at all, is
 * vetted here as a new one.
 *
 * @since  3.0.0
 */
final class OutboundAddressGuard
{
    /**
     * Whether every address a host resolves to is public (an address given as the host is judged as it is).
     *
     * @api READ ONLY: whether a host resolves, and only to public routable addresses.
     *
     * @param string $host The host.
     *
     * @since  3.0.0
     */
    public static function isPublicHost(string $host): bool
    {
        return self::publicAddresses(host: $host) !== [];
    }

    /**
     * The address to connect to for a URL: its scheme allowed, its host resolved and every address public.
     *
     * @api READ ONLY: vet an outside address before a connection; the answer names the one address to connect to.
     *
     * @param string $url The URL.
     * @param bool $httpsOnly Whether only https is taken; otherwise http and https.
     *
     * @return array{host: string, port: int, ip: string}
     *
     * @throws OutboundAddressRefused When the URL is refused, with the reason staff read.
     *
     * @since  3.0.0
     */
    public static function vet(string $url, bool $httpsOnly = true): array
    {
        $parts = parse_url(trim($url));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if ($parts === false || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new OutboundAddressRefused(reason: OutboundAddressRefused::NOT_URL);
        }

        if ($scheme !== 'https' && ($httpsOnly || $scheme !== 'http')) {
            throw new OutboundAddressRefused(reason: $httpsOnly ? OutboundAddressRefused::HTTPS_ONLY : OutboundAddressRefused::SCHEME);
        }

        $addresses = self::publicAddresses(host: $host);

        if ($addresses === []) {
            throw new OutboundAddressRefused(reason: OutboundAddressRefused::NOT_PUBLIC);
        }

        return ['host' => $host, 'port' => (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)), 'ip' => $addresses[0]];
    }

    /**
     * The addresses a host resolves to, when every one is public; none when it does not resolve or any is not.
     *
     * @param string $host The host, or an address.
     *
     * @return string[]
     *
     * @since  3.0.0
     */
    private static function publicAddresses(string $host): array
    {
        $host = trim($host, '[]');

        if ($host === '') {
            return [];
        }

        return self::judged(addresses: filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : self::resolved(name: $host));
    }

    /**
     * Every address a name resolves to, as DNS and the system's resolver give them.
     *
     * @param string $name The name.
     *
     * @return string[]
     *
     * @since  3.0.0
     */
    private static function resolved(string $name): array
    {
        $addresses = [];

        foreach (@dns_get_record($name, DNS_A | DNS_AAAA) ?: [] as $record) {
            $addresses[] = (string) ($record['ip'] ?? $record['ipv6'] ?? '');
        }

        // The system resolver as well, which reads the host's own table of names (localhost among them).
        foreach (@gethostbynamel($name) ?: [] as $address) {
            $addresses[] = (string) $address;
        }

        return array_values(array_unique(array_filter($addresses)));
    }

    /**
     * The addresses of one host that may be connected to: all of them when every one is public, none when any is not.
     * An address of 64:ff9b::/96 whose IPv4 address is in the list too is left out before they are judged, the
     * translation of that one, which is judged itself.
     *
     * @param string[] $addresses Every address the host has.
     *
     * @return string[]
     *
     * @since  3.0.0
     */
    public static function judged(array $addresses): array
    {
        $addresses = array_values(array_filter($addresses, static function (string $address) use ($addresses): bool {
            $translates = self::translatedIpv4(address: $address);

            return $translates === null || !\in_array($translates, $addresses, true);
        }));

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) === false
                || self::carriesIpv4(address: $address)) {
                return [];
            }
        }

        return $addresses;
    }

    /**
     * The IPv4 address an address of NAT64's well-known prefix (64:ff9b::/96) stands for; null for any other address.
     *
     * @param string $address A valid address.
     *
     * @since  3.0.0
     */
    private static function translatedIpv4(string $address): ?string
    {
        $bytes = (string) @inet_pton($address);

        if (\strlen($bytes) !== 16 || substr($bytes, 0, 12) !== "\x00\x64\xff\x9b" . str_repeat("\0", 8)) {
            return null;
        }

        return (string) inet_ntop(substr($bytes, 12));
    }

    /**
     * Whether an IPv6 address carries an IPv4 address by a mapping that reaches it: IPv4-mapped (::ffff:0:0/96),
     * IPv4-compatible (::/96), IPv4-translated (::ffff:0:0:0/96), NAT64 (64:ff9b::/96 and the local 64:ff9b:1::/48),
     * 6to4 (2002::/16) and Teredo (2001::/32). Read from the address's bytes, whatever PHP's own ranges hold.
     *
     * @param string $address A valid address.
     *
     * @since  3.0.0
     */
    private static function carriesIpv4(string $address): bool
    {
        $bytes = @inet_pton($address);

        if ($bytes === false || \strlen($bytes) !== 16) {
            return false;
        }

        $zeros = static fn (int $from, int $length): bool => substr($bytes, $from, $length) === str_repeat("\0", $length);

        return ($zeros(0, 10) && substr($bytes, 10, 2) === "\xff\xff")
            || $zeros(0, 12)
            || ($zeros(0, 8) && substr($bytes, 8, 2) === "\xff\xff" && $zeros(10, 2))
            || self::translatedIpv4(address: $address) !== null
            || substr($bytes, 0, 6) === "\x00\x64\xff\x9b\x00\x01"
            || substr($bytes, 0, 2) === "\x20\x02"
            || substr($bytes, 0, 4) === "\x20\x01\x00\x00";
    }
}
