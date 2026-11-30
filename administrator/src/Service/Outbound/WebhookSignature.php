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
 * The signature of a webhook's request: HMAC-SHA256, keyed with the webhook's secret, over the moment the request was
 * signed (Unix seconds), a full stop and the body exactly as sent, in the header X-Alfa-Signature as
 * `t=<seconds>,v1=<64 hex digits>`. While a secret is replaced, the previous one keeps signing alongside the new one
 * for {@see self::OVERLAP_HOURS} hours, and the header carries a v1 for each, the new one first:
 * `t=<seconds>,v1=<new>,v1=<previous>`, so a receiver that still holds the previous secret, or already the new one,
 * takes every request while it switches. The receiver computes the same over the body as received, accepts the request
 * when any v1 equals it (a constant-time comparison each), and refuses a moment older than
 * {@see self::TOLERANCE_SECONDS}, so a request captured on the way cannot be sent again later.
 *
 * @since  2.3.0
 */
final class WebhookSignature
{
    /**
     * The header that carries the signature.
     *
     * @since  2.3.0
     */
    public const HEADER = 'X-Alfa-Signature';

    /**
     * How old a signed moment a receiver takes, in seconds.
     *
     * @since  2.3.0
     */
    public const TOLERANCE_SECONDS = 300;

    /**
     * How long a replaced secret keeps signing alongside the new one, in hours: the rotation's overlap, which the
     * webhook screen's words name as well.
     *
     * @since  2.3.0
     */
    public const OVERLAP_HOURS = 24;

    /**
     * The header's value for a body signed at a moment: a v1 with the secret, and a second with the previous secret
     * while the rotation's overlap lasts.
     *
     * @param string $secret The webhook's secret.
     * @param int $timestamp The moment, Unix seconds.
     * @param string $body The body as sent.
     * @param string|null $previous The secret it replaced, while it still signs; null otherwise.
     *
     * @since  2.3.0
     */
    public static function header(string $secret, int $timestamp, string $body, ?string $previous = null): string
    {
        $signed = $timestamp . '.' . $body;

        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $signed, $secret)
            . ($previous === null ? '' : ',v1=' . hash_hmac('sha256', $signed, $previous));
    }

    /**
     * Whether a request's signature is the shop's: what a receiver checks, written here once as the reference the
     * Manual gives. The header carries one v1 or, during a rotation's overlap, more: any one equal to the receiver's own
     * computation is enough.
     *
     * @param string $secret The secret the receiver holds.
     * @param string $header The X-Alfa-Signature header as received.
     * @param string $body The body as received.
     * @param int $now The receiver's clock, Unix seconds.
     *
     * @since  2.3.0
     */
    public static function verify(string $secret, string $header, string $body, int $now): bool
    {
        if (preg_match('/^t=(\d{1,12})((?:,v1=[0-9a-f]{64}){1,4})$/D', trim($header), $match) !== 1) {
            return false;
        }

        $timestamp = (int) $match[1];

        if (abs($now - $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        $valid = false;

        // Every v1 is compared, so the time taken does not say which one matched.
        foreach (explode(',v1=', substr($match[2], 4)) as $signature) {
            $valid = hash_equals($expected, $signature) || $valid;
        }

        return $valid;
    }

    /**
     * A new secret: 32 random bytes as 64 hex digits.
     *
     * @since  2.3.0
     */
    public static function newSecret(): string
    {
        return bin2hex(random_bytes(32));
    }
}
