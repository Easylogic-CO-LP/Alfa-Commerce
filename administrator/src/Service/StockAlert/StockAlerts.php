<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\StockAlert;

\defined('_JEXEC') or die;

use Joomla\CMS\Mail\MailHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\ParameterType;

/**
 * The shop's back-in-stock alerts (#__alfa_stock_alerts): a visitor's request to be told by e-mail when a product, or a
 * variant of it, can be bought again. The one place the table is read and written.
 *
 * A request is taken only for a unit the storefront offers it for (out of stock, its stock action Notify, a price that
 * applies to the visitor, the shop selling online: the item's cart state, showNotify), with the visitor's consent and a
 * well-formed address, within the limits that keep the form from being used to mail strangers: requests from one
 * network address in an hour, new requests for one e-mail address in an hour, and waiting requests one address holds.
 * One address waits once for a unit: asking again answers as the first time and writes nothing, so the answer never
 * says whether an address had asked. No address is ever written to a log, by this class or its callers: a request is
 * named by its id.
 *
 * @since  2.3.0
 */
final class StockAlerts
{
    /**
     * The table.
     *
     * @since  2.3.0
     */
    public const TABLE = '#__alfa_stock_alerts';

    /**
     * The requests one network address may make in an hour.
     *
     * @since  2.3.0
     */
    public const PER_ADDRESS_HOUR = 10;

    /**
     * The new requests one e-mail address may be given in an hour.
     *
     * @since  2.3.0
     */
    public const PER_EMAIL_HOUR = 5;

    /**
     * The waiting requests one e-mail address may hold.
     *
     * @since  2.3.0
     */
    public const WAITING_PER_EMAIL = 20;

    /**
     * Taken: written, or the address already waits for the unit (the same answer).
     *
     * @since  2.3.0
     */
    public const ASKED = 'asked';

    /**
     * Refused: the unit offers no alert now (it can be bought, its stock action is not Notify, no price applies to the
     * visitor, or the shop shows its catalogue only).
     *
     * @since  2.3.0
     */
    public const NOT_OFFERED = 'not_offered';

    /**
     * Refused: the shop takes requests from signed-in customers only, and the visitor is not signed in.
     *
     * @since  2.3.0
     */
    public const SIGN_IN = 'sign_in';

    /**
     * Refused: the consent box was not ticked.
     *
     * @since  2.3.0
     */
    public const NO_CONSENT = 'no_consent';

    /**
     * Refused: the e-mail address is not one.
     *
     * @since  2.3.0
     */
    public const BAD_EMAIL = 'bad_email';

    /**
     * Refused: a limit was reached.
     *
     * @since  2.3.0
     */
    public const TOO_MANY = 'too_many';

    /**
     * Who may ask, Options (Stock): everyone.
     *
     * @since  2.3.0
     */
    public const WHO_EVERYONE = 'everyone';

    /**
     * Who may ask, Options (Stock): signed-in customers only.
     *
     * @since  2.3.0
     */
    public const WHO_MEMBERS = 'members';

    /**
     * @param DatabaseInterface $db The shop's connection.
     *
     * @since  2.3.0
     */
    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * An e-mail address as it is kept and compared: trimmed, in lower case.
     *
     * @param string $email The address as typed.
     *
     * @since  2.3.0
     */
    public static function normalEmail(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }

    /**
     * A network address as it is kept for the limit: its keyed hash, never the address.
     *
     * @param string $address The address the request came from.
     * @param string $secret The site's secret (Global Configuration).
     *
     * @return string 64 hexadecimal characters.
     *
     * @since  2.3.0
     */
    public static function addressHash(string $address, string $secret): string
    {
        return hash_hmac('sha256', $address, $secret);
    }

    /**
     * Whether the storefront offers the request for a unit now: the product as the visitor sees it shows the notify
     * button (its cart state's showNotify: out of stock, stock action Notify, a price that applies, the shop selling
     * online), for the variant asked for.
     *
     * @param object|null $cartState The product's cart state, as the item model resolved it for the visitor; null when
     *                               the product could not be read.
     * @param int $combinationId The variant asked for, 0 for none.
     *
     * @since  2.3.0
     */
    public static function offeredBy(?object $cartState, int $combinationId): bool
    {
        return $cartState !== null && !empty($cartState->showNotify) && (int) ($cartState->notifyCombination ?? 0) === $combinationId;
    }

    /**
     * Take a request.
     *
     * @param int $itemId The product.
     * @param int $combinationId The variant, 0 for a product without variants.
     * @param string $email The address as typed.
     * @param bool $consent Whether the consent box was ticked.
     * @param bool $offered Whether the storefront offers the alert for the unit now, for this visitor
     *                      ({@see self::offeredBy()}).
     * @param bool $membersOnly Whether the shop takes requests from signed-in customers only.
     * @param int $userId The visitor's account, 0 for a guest.
     * @param string $language The language the request is made in (el-GR).
     * @param string $addressHash The network address's keyed hash ({@see self::addressHash()}).
     * @param string $now The moment, UTC (Y-m-d H:i:s).
     *
     * @return string self::ASKED, or the refusal: NOT_OFFERED, SIGN_IN, NO_CONSENT, BAD_EMAIL or TOO_MANY.
     *
     * @since  2.3.0
     */
    public function ask(int $itemId, int $combinationId, string $email, bool $consent, bool $offered, bool $membersOnly, int $userId, string $language, string $addressHash, string $now): string
    {
        if (!$offered || $itemId <= 0 || $combinationId < 0) {
            return self::NOT_OFFERED;
        }

        if ($membersOnly && $userId <= 0) {
            return self::SIGN_IN;
        }

        if (!$consent) {
            return self::NO_CONSENT;
        }

        $email = self::normalEmail($email);

        if ($email === '' || \strlen($email) > 254 || !MailHelper::isEmailAddress($email)) {
            return self::BAD_EMAIL;
        }

        // Asked again: the same answer, nothing written, nothing counted.
        if ($this->waits(itemId: $itemId, combinationId: $combinationId, email: $email)) {
            return self::ASKED;
        }

        $hourAgo = gmdate('Y-m-d H:i:s', strtotime($now . ' UTC') - 3600);

        if ($this->countSince(column: 'ip_hash', value: $addressHash, since: $hourAgo) >= self::PER_ADDRESS_HOUR
            || $this->countSince(column: 'email', value: $email, since: $hourAgo) >= self::PER_EMAIL_HOUR
            || $this->waitingOf(email: $email) >= self::WAITING_PER_EMAIL) {
            return self::TOO_MANY;
        }

        $row = (object) [
            'id_item' => $itemId,
            'id_combination' => $combinationId,
            'email' => $email,
            'id_user' => max(0, $userId),
            'language' => substr($language, 0, 20),
            'ip_hash' => $addressHash,
            'created' => $now,
            'waiting' => 1,
        ];

        try {
            $this->db->insertObject(self::TABLE, $row, 'id');
        } catch (ExecutionFailureException $e) {
            // The same request made at the same moment: the unique key kept one, and it waits.
            if ($this->waits(itemId: $itemId, combinationId: $combinationId, email: $email)) {
                return self::ASKED;
            }

            throw $e;
        }

        return self::ASKED;
    }

    /**
     * Whether the address waits for the unit: read from the table each time, as another request may have written it.
     *
     * @param int $itemId The product.
     * @param int $combinationId The variant, 0 for none.
     * @param string $email The address, normal ({@see self::normalEmail()}).
     *
     * @phpstan-impure
     *
     * @since  2.3.0
     */
    private function waits(int $itemId, int $combinationId, string $email): bool
    {
        $query = $this->db->getQuery(true)
            ->select('1')
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('id_item') . ' = :item')
            ->where($this->db->quoteName('id_combination') . ' = :combination')
            ->where($this->db->quoteName('email') . ' = :email')
            ->where($this->db->quoteName('waiting') . ' = 1')
            ->bind(':item', $itemId, ParameterType::INTEGER)
            ->bind(':combination', $combinationId, ParameterType::INTEGER)
            ->bind(':email', $email);

        return (bool) $this->db->setQuery($query, 0, 1)->loadResult();
    }

    /**
     * The requests made since a moment by one network address or for one e-mail address.
     *
     * @param string $column ip_hash or email.
     * @param string $value Its value.
     * @param string $since The moment, UTC.
     *
     * @since  2.3.0
     */
    private function countSince(string $column, string $value, string $since): int
    {
        $query = $this->db->getQuery(true)
            ->select('COUNT(*)')
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName($column) . ' = :value')
            ->where($this->db->quoteName('created') . ' >= :since')
            ->bind(':value', $value)
            ->bind(':since', $since);

        return (int) $this->db->setQuery($query)->loadResult();
    }

    /**
     * The waiting requests of one e-mail address.
     *
     * @param string $email The address, normal.
     *
     * @since  2.3.0
     */
    private function waitingOf(string $email): int
    {
        $query = $this->db->getQuery(true)
            ->select('COUNT(*)')
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('email') . ' = :email')
            ->where($this->db->quoteName('waiting') . ' = 1')
            ->bind(':email', $email);

        return (int) $this->db->setQuery($query)->loadResult();
    }
}
