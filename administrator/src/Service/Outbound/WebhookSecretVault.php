<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Outbound;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * A webhook's signing secret as it is kept: sealed with a key drawn from the site's own secret (the secret of the
 * Global Configuration, in configuration.php), so a copy of the database alone holds no secret a receiver trusts.
 * Sealed with libsodium's secretbox (XSalsa20 and Poly1305), a random nonce each time; the key is HKDF-SHA256 of the
 * site's secret for this one use. Opened only to sign a request: never shown, logged or returned.
 *
 * A kept secret is {@see self::PREFIX}, then the nonce and the sealed bytes in base64. A site whose own secret changed
 * (a copy moved under another configuration) cannot open the secrets it kept: staff make a new secret for each webhook
 * and give it to the receiver.
 *
 * @since  2.3.0
 */
final class WebhookSecretVault
{
    /**
     * What every sealed secret begins with.
     *
     * @since  2.3.0
     */
    public const PREFIX = 'v1:';

    /**
     * What the key is drawn for, so the key is of no other use of the site's secret.
     *
     * @since  2.3.0
     */
    private const INFO = 'Alfa Commerce webhook signing secret';

    /**
     * Seal a secret for keeping.
     *
     * @param string $secret The secret as made.
     *
     * @throws WebhookSecretUnavailable When PHP has no sodium or the site has no secret of its own.
     *
     * @since  2.3.0
     */
    public static function seal(string $secret): string
    {
        $key = self::key();
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $sealed = self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($secret, $nonce, $key));
        sodium_memzero($key);

        return $sealed;
    }

    /**
     * Open a kept secret to sign a request.
     *
     * @param string $kept The secret as kept.
     *
     * @throws WebhookSecretUnavailable When it is not sealed, or the site's secret does not open it.
     *
     * @since  2.3.0
     */
    public static function open(string $kept): string
    {
        if (!self::isSealed(kept: $kept)) {
            throw new WebhookSecretUnavailable(WebhookSecretUnavailable::NOT_SEALED);
        }

        $raw = base64_decode(substr($kept, \strlen(self::PREFIX)), true);

        if ($raw === false || \strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new WebhookSecretUnavailable(WebhookSecretUnavailable::NOT_OPENED);
        }

        $key = self::key();
        $secret = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
        sodium_memzero($key);

        if ($secret === false) {
            throw new WebhookSecretUnavailable(WebhookSecretUnavailable::NOT_OPENED);
        }

        return $secret;
    }

    /**
     * Whether a kept secret is sealed.
     *
     * @param string $kept The secret as kept.
     *
     * @since  2.3.0
     */
    public static function isSealed(string $kept): bool
    {
        return str_starts_with($kept, self::PREFIX);
    }

    /**
     * Seal every webhook secret still kept as it was made: what the installation does. A statement a webhook, each
     * written only while the row still holds the value read, so a secret made meanwhile is never overwritten. Bounded
     * by the webhooks there are, which staff add one by one.
     *
     * @param DatabaseDriver $db The connection.
     *
     * @return int The secrets sealed.
     *
     * @throws WebhookSecretUnavailable When PHP has no sodium or the site has no secret of its own: nothing is written.
     *
     * @since  2.3.0
     */
    public static function sealKept(DatabaseDriver $db): int
    {
        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'secret']))
                ->from($db->quoteName(OutboundFeed::CONSUMERS))
                ->where($db->quoteName('kind') . ' = ' . $db->quote(OutboundConsumers::KIND_WEBHOOK))
                ->where($db->quoteName('secret') . ' <> ' . $db->quote(''))
                ->where($db->quoteName('secret') . ' NOT LIKE ' . $db->quote(self::PREFIX . '%')),
        )->loadObjectList() ?: [];

        $sealed = 0;

        foreach ($rows as $row) {
            $plain = (string) $row->secret;
            $kept = self::seal(secret: $plain);
            $id = (int) $row->id;
            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->quoteName(OutboundFeed::CONSUMERS))
                    ->set($db->quoteName('secret') . ' = :kept')
                    ->where($db->quoteName('id') . ' = :id')
                    ->where($db->quoteName('secret') . ' = :plain')
                    ->bind(':kept', $kept)
                    ->bind(':id', $id, ParameterType::INTEGER)
                    ->bind(':plain', $plain),
            )->execute();
            $sealed += (int) $db->getAffectedRows();
        }

        return $sealed;
    }

    /**
     * The key: HKDF-SHA256 of the site's own secret, for this one use.
     *
     * @throws WebhookSecretUnavailable When PHP has no sodium or the site has no secret of its own.
     *
     * @since  2.3.0
     */
    private static function key(): string
    {
        if (!\function_exists('sodium_crypto_secretbox')) {
            throw new WebhookSecretUnavailable(WebhookSecretUnavailable::NO_SODIUM);
        }

        try {
            $siteSecret = (string) Factory::getApplication()->get('secret', '');
        } catch (Throwable) {
            $siteSecret = '';
        }

        if ($siteSecret === '') {
            throw new WebhookSecretUnavailable(WebhookSecretUnavailable::NO_SITE_SECRET);
        }

        return hash_hkdf('sha256', $siteSecret, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, self::INFO);
    }
}
