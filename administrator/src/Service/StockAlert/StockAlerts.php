<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\StockAlert;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\Task\StockAlertEmail;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\StockAlertsDailyJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\StockAlertsJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\MailHelper;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;
use Throwable;

/**
 * The shop's back-in-stock alerts (#__alfa_stock_alerts): a visitor's request to be told by e-mail when a product, or a
 * variant of it, can be bought again. The one place the table is read and written.
 *
 * A request is taken only for a unit the storefront offers it for (out of stock, its stock action Notify, a price
 * that applies to the visitor, the shop selling online: the item's cart state, showNotify), with the visitor's
 * consent and a well-formed address, within the limits that keep the form from being used to mail strangers: requests
 * from one network address in an hour, new requests for one e-mail address in an hour, and waiting requests one
 * address holds. One address waits once for a unit: asking again answers as the first time, so the answer never says
 * whether an address had asked, and the request keeps the newer asking ({@see self::askedAnew()}). No address is ever
 * written to a log, by this class or its callers: a request is named by its id.
 *
 * When a unit's available quantity rises, the stock's one writer owes its waiting requests their e-mail
 * ({@see self::owe()}); the job stock.alerts writes one e-mail a request once the unit can be bought
 * ({@see StockAlertsJob}, {@see BuyableUnit}). A request waits until its e-mail is written ({@see self::written()}),
 * and the e-mail marks it sent: from then on what becomes of the e-mail is its own task's and, when it does not go,
 * the staff's, and no later rise writes another for the request. A request whose e-mail was written and which is not
 * marked sent is one that did not go. A unit in stock that could not be bought at its rise (unpublished, no price) is
 * looked at again once a day ({@see StockAlertsDailyJob}), which owes it to the same job.
 *
 * @since  3.0.0
 */
final class StockAlerts
{
    /**
     * The table.
     *
     * @since  3.0.0
     */
    public const TABLE = '#__alfa_stock_alerts';

    /**
     * The requests one network address may make in an hour.
     *
     * @since  3.0.0
     */
    public const PER_ADDRESS_HOUR = 10;

    /**
     * The new requests one e-mail address may be given in an hour.
     *
     * @since  3.0.0
     */
    public const PER_EMAIL_HOUR = 5;

    /**
     * The waiting requests one e-mail address may hold.
     *
     * @since  3.0.0
     */
    public const WAITING_PER_EMAIL = 20;

    /**
     * How many days a sent request is kept when Options say nothing.
     *
     * @since  3.0.0
     */
    public const KEEP_DAYS = 30;

    /**
     * Taken: written, or the address already waits for the unit (the same answer).
     *
     * @since  3.0.0
     */
    public const ASKED = 'asked';

    /**
     * Refused: the unit offers no alert now (it can be bought, its stock action is not Notify, no price applies to the
     * visitor, or the shop shows its catalogue only).
     *
     * @since  3.0.0
     */
    public const NOT_OFFERED = 'not_offered';

    /**
     * Refused: the shop takes requests from signed-in customers only, and the visitor is not signed in.
     *
     * @since  3.0.0
     */
    public const SIGN_IN = 'sign_in';

    /**
     * Refused: the consent box was not ticked.
     *
     * @since  3.0.0
     */
    public const NO_CONSENT = 'no_consent';

    /**
     * Refused: the e-mail address is not one.
     *
     * @since  3.0.0
     */
    public const BAD_EMAIL = 'bad_email';

    /**
     * Refused: a limit was reached.
     *
     * @since  3.0.0
     */
    public const TOO_MANY = 'too_many';

    /**
     * Who may ask, Options (Stock): everyone.
     *
     * @since  3.0.0
     */
    public const WHO_EVERYONE = 'everyone';

    /**
     * Who may ask, Options (Stock): signed-in customers only.
     *
     * @since  3.0.0
     */
    public const WHO_MEMBERS = 'members';

    /**
     * The log category of the requests and their e-mails, the stock's (com_alfa_inventory.php): lines name a request by
     * its id, a product by its id.
     *
     * @since  3.0.0
     */
    public const LOG = 'com_alfa.inventory';

    /**
     * @param DatabaseInterface $db The shop's connection.
     *
     * @since  3.0.0
     */
    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * An e-mail address as it is kept and compared: trimmed, in lower case.
     *
     * @param string $email The address as typed.
     *
     * @since  3.0.0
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
     * @since  3.0.0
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
     * @since  3.0.0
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
     * @param int $placeId The place the product page was priced for, 0 when none was known.
     * @param string $language The language the request is made in (el-GR).
     * @param string $addressHash The network address's keyed hash ({@see self::addressHash()}).
     * @param string $now The moment, UTC (Y-m-d H:i:s).
     *
     * @return string self::ASKED, or the refusal: NOT_OFFERED, SIGN_IN, NO_CONSENT, BAD_EMAIL or TOO_MANY.
     *
     * @since  3.0.0
     */
    public function ask(int $itemId, int $combinationId, string $email, bool $consent, bool $offered, bool $membersOnly, int $userId, int $placeId, string $language, string $addressHash, string $now): string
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

        // Asked again: the same answer, nothing counted; the request that waits keeps the newer asking.
        if ($this->waits(itemId: $itemId, combinationId: $combinationId, email: $email)) {
            $this->askedAnew(itemId: $itemId, combinationId: $combinationId, email: $email, userId: max(0, $userId), placeId: max(0, $placeId), language: substr($language, 0, 20));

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
            'id_place' => max(0, $placeId),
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
                $this->askedAnew(itemId: $itemId, combinationId: $combinationId, email: $email, userId: $row->id_user, placeId: $row->id_place, language: $row->language);

                return self::ASKED;
            }

            throw $e;
        }

        return self::ASKED;
    }

    /**
     * An address that waits for a unit asks for it again: its request takes the account, the place and the language of
     * the newer asking, as a customer who asked as a guest and now signs in may be one the product is sold to only so.
     * A request an account made is never taken by a guest or by another account, who may have typed its address.
     *
     * @param int $itemId The product.
     * @param int $combinationId The variant, 0 for none.
     * @param string $email The address, normal ({@see self::normalEmail()}).
     * @param int $userId The visitor's account, 0 for a guest.
     * @param int $placeId The place the product page was priced for, 0 when none was known.
     * @param string $language The language the request is made in.
     *
     * @since  2.3.0
     */
    private function askedAnew(int $itemId, int $combinationId, string $email, int $userId, int $placeId, string $language): void
    {
        $query = $this->db->getQuery(true)
            ->update($this->db->quoteName(self::TABLE))
            ->set($this->db->quoteName('id_user') . ' = :asks')
            ->set($this->db->quoteName('id_place') . ' = :place')
            ->set($this->db->quoteName('language') . ' = :language')
            ->where($this->db->quoteName('id_item') . ' = :item')
            ->where($this->db->quoteName('id_combination') . ' = :combination')
            ->where($this->db->quoteName('email') . ' = :email')
            ->where($this->db->quoteName('waiting') . ' = 1')
            ->whereIn($this->db->quoteName('id_user'), [0, $userId])
            ->bind(':asks', $userId, ParameterType::INTEGER)
            ->bind(':place', $placeId, ParameterType::INTEGER)
            ->bind(':language', $language)
            ->bind(':item', $itemId, ParameterType::INTEGER)
            ->bind(':combination', $combinationId, ParameterType::INTEGER)
            ->bind(':email', $email);

        $this->db->setQuery($query)->execute();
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
     * @since  3.0.0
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
     * @since  3.0.0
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
     * @since  3.0.0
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

    /**
     * Owe a unit's waiting requests their e-mail, in the stock change's own transaction: called by the stock's one
     * writer when the unit's available quantity rose. A unit nobody waits for costs one read of the table's key and
     * writes nothing; otherwise the job stock.alerts of the unit is asked for (one waiting or running job a unit,
     * {@see StockAlertsJob::owe()}), which checks that the unit can be bought when it runs.
     *
     * A request that cannot be read or the job that cannot be written never refuses the stock change: a failure that
     * ended the change's transaction (a deadlock) is rethrown, as any write of the change would be; any other is
     * logged, naming the product, and the change commits; the requests wait for the unit's next rise.
     *
     * @param DatabaseDriver $db The shop's connection, in the stock change's transaction.
     * @param int $itemId The product.
     * @param int $combinationId The variant, 0 for a product without variants.
     *
     * @since  3.0.0
     */
    public static function owe(DatabaseDriver $db, int $itemId, int $combinationId): void
    {
        try {
            if ((new self($db))->waitingFor(itemId: $itemId, combinationId: $combinationId) > 0) {
                StockAlertsJob::owe(itemId: $itemId, combinationId: $combinationId);
            }
        } catch (Throwable $e) {
            if (TransactionState::endedBy(db: $db, failure: $e)) {
                throw $e;
            }

            Log::add(
                'Back-in-stock requests of product #' . $itemId . ($combinationId > 0 ? ' (combination ' . $combinationId . ')' : '')
                . ' were not queued; they wait for the next rise of its stock: ' . $e::class . ': ' . ErrorText::of($e),
                Log::ERROR,
                self::LOG,
            );
        }
    }

    /**
     * How many requests wait for a unit.
     *
     * @param int $itemId The product.
     * @param int $combinationId The variant, 0 for none.
     *
     * @since  3.0.0
     */
    public function waitingFor(int $itemId, int $combinationId): int
    {
        $query = $this->db->getQuery(true)
            ->select('COUNT(*)')
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('id_item') . ' = :item')
            ->where($this->db->quoteName('id_combination') . ' = :combination')
            ->where($this->db->quoteName('waiting') . ' = 1')
            ->bind(':item', $itemId, ParameterType::INTEGER)
            ->bind(':combination', $combinationId, ParameterType::INTEGER);

        return (int) $this->db->setQuery($query)->loadResult();
    }

    /**
     * The waiting requests of a unit after an id, oldest first, with the account each was made with (0 for a guest) and
     * the place it was priced for (0 for none): a bite of the job's walk.
     *
     * @param int $itemId The product.
     * @param int $combinationId The variant, 0 for none.
     * @param int $afterId The last id of the bite before, 0 at the start.
     * @param int $limit How many.
     *
     * @return array<int, array{user: int, place: int}> By the request's id.
     *
     * @since  3.0.0
     */
    public function waitingAfter(int $itemId, int $combinationId, int $afterId, int $limit): array
    {
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName(['id', 'id_user', 'id_place']))
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('id_item') . ' = :item')
            ->where($this->db->quoteName('id_combination') . ' = :combination')
            ->where($this->db->quoteName('waiting') . ' = 1')
            ->where($this->db->quoteName('id') . ' > :after')
            ->order($this->db->quoteName('id'))
            ->bind(':item', $itemId, ParameterType::INTEGER)
            ->bind(':combination', $combinationId, ParameterType::INTEGER)
            ->bind(':after', $afterId, ParameterType::INTEGER);

        $waiting = [];

        foreach ($this->db->setQuery($query, 0, max(1, $limit))->loadObjectList() ?: [] as $row) {
            $waiting[(int) $row->id] = ['user' => (int) $row->id_user, 'place' => (int) $row->id_place];
        }

        return $waiting;
    }

    /**
     * The units somebody waits for, after a unit, by product and variant: a bite of the daily walk.
     *
     * @param array{item: int, combination: int} $after The last unit of the bite before, zeros at the start.
     * @param int $limit How many.
     *
     * @return list<array{item: int, combination: int}>
     *
     * @since  3.0.0
     */
    public function waitingUnits(array $after, int $limit): array
    {
        $query = $this->unitsAfter(after: $after)
            ->order($this->db->quoteName('id_item') . ' ASC, ' . $this->db->quoteName('id_combination') . ' ASC');

        return array_map(
            static fn (object $row): array => ['item' => (int) $row->id_item, 'combination' => (int) $row->id_combination],
            $this->db->setQuery($query, 0, max(1, $limit))->loadObjectList() ?: [],
        );
    }

    /**
     * How many units somebody waits for after a unit: what the daily walk has left.
     *
     * @param array{item: int, combination: int} $after The last unit looked at, zeros at the start.
     *
     * @since  3.0.0
     */
    public function countWaitingUnits(array $after): int
    {
        return \count($this->db->setQuery($this->unitsAfter(after: $after))->loadObjectList() ?: []);
    }

    /**
     * The units somebody waits for after a unit, each once, unordered.
     *
     * @param array{item: int, combination: int} $after The unit.
     *
     * @since  3.0.0
     */
    private function unitsAfter(array $after): QueryInterface
    {
        $item = $this->db->quoteName('id_item');
        $combination = $this->db->quoteName('id_combination');

        return $this->db->getQuery(true)
            ->select('DISTINCT ' . $item . ', ' . $combination)
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('waiting') . ' = 1')
            ->where('(' . $item . ' > ' . $after['item'] . ' OR (' . $item . ' = ' . $after['item'] . ' AND ' . $combination . ' > ' . $after['combination'] . '))');
    }

    /**
     * One request.
     *
     * @param int $id The request.
     *
     * @return object|null Its row; null when there is none (unsubscribed, or deleted).
     *
     * @since  3.0.0
     */
    public function find(int $id): ?object
    {
        $query = $this->db->getQuery(true)
            ->select('*')
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        $row = $this->db->setQuery($query)->loadObject();

        return \is_object($row) ? $row : null;
    }

    /**
     * The secret of a request's unsubscribe link: the request's id keyed with the site's secret, the same each time it
     * is made, so an e-mail sent again carries the same link. Only its hash is kept ({@see self::tokenOf()}).
     *
     * @param int $id The request.
     * @param string $secret The site's secret (Global Configuration).
     *
     * @return string 64 hexadecimal characters.
     *
     * @since  3.0.0
     */
    public static function unsubscribeSecret(int $id, string $secret): string
    {
        return hash_hmac('sha256', 'com_alfa.stock_alert:' . $id, $secret);
    }

    /**
     * What the table keeps of an unsubscribe secret: its SHA-256.
     *
     * @param string $secret The link's secret.
     *
     * @return string 64 hexadecimal characters.
     *
     * @since  3.0.0
     */
    public static function tokenOf(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /**
     * Keep the hash of a request's unsubscribe secret, before its e-mail is sent: the link works as soon as it arrives.
     *
     * @param int $id The request.
     * @param string $secret The link's secret ({@see self::unsubscribeSecret()}).
     *
     * @since  3.0.0
     */
    public function keepToken(int $id, string $secret): void
    {
        $token = self::tokenOf($secret);
        $query = $this->db->getQuery(true)
            ->update($this->db->quoteName(self::TABLE))
            ->set($this->db->quoteName('token') . ' = :token')
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':token', $token)
            ->bind(':id', $id, ParameterType::INTEGER);

        $this->db->setQuery($query)->execute();
    }

    /**
     * The e-mails of these requests are written: they wait no longer, so each gets one e-mail whatever becomes of it,
     * also once its task is gone, and the address may ask for the unit anew. Called in the transaction that writes the
     * e-mails' tasks.
     *
     * @param list<int> $ids The requests.
     *
     * @since  2.3.0
     */
    public function written(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $query = $this->db->getQuery(true)
            ->update($this->db->quoteName(self::TABLE))
            ->set($this->db->quoteName('waiting') . ' = NULL')
            ->whereIn($this->db->quoteName('id'), $ids);

        $this->db->setQuery($query)->execute();
    }

    /**
     * A request whose e-mail was written and not sent, as its customer could not buy the unit when it ran, waits for
     * the unit again. Where the address has asked for the unit anew meanwhile, that newer request is the one that waits
     * and this one goes.
     *
     * @param object $alert The request ({@see self::find()}).
     *
     * @since  2.3.0
     */
    public function waitAgain(object $alert): void
    {
        if ($alert->waiting !== null || $alert->notified !== null) {
            return;
        }

        $id = (int) $alert->id;
        $anew = fn (): bool => $this->waits(itemId: (int) $alert->id_item, combinationId: (int) $alert->id_combination, email: (string) $alert->email);

        if ($anew()) {
            $this->delete(ids: [$id]);

            return;
        }

        $query = $this->db->getQuery(true)
            ->update($this->db->quoteName(self::TABLE))
            ->set($this->db->quoteName('waiting') . ' = 1')
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        try {
            $this->db->setQuery($query)->execute();
        } catch (ExecutionFailureException $e) {
            // Asked anew at the same moment: the unique key kept the newer one.
            if (!$anew()) {
                throw $e;
            }

            $this->delete(ids: [$id]);
        }
    }

    /**
     * Mark a request sent: notified at the moment, no longer waiting, so no later rise of the unit's stock sends it
     * again, and the address may ask for the unit anew.
     *
     * @param int $id The request.
     * @param string $now The moment, UTC (Y-m-d H:i:s).
     *
     * @since  3.0.0
     */
    public function markSent(int $id, string $now): void
    {
        $query = $this->db->getQuery(true)
            ->update($this->db->quoteName(self::TABLE))
            ->set($this->db->quoteName('notified') . ' = :now')
            ->set($this->db->quoteName('waiting') . ' = NULL')
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':now', $now)
            ->bind(':id', $id, ParameterType::INTEGER);

        $this->db->setQuery($query)->execute();
    }

    /**
     * The requests waiting for a product, for any of its variants: the count its Stock tab shows.
     *
     * @param int $itemId The product.
     *
     * @since  3.0.0
     */
    public function waitingForProduct(int $itemId): int
    {
        $query = $this->db->getQuery(true)
            ->select('COUNT(*)')
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('id_item') . ' = :item')
            ->where($this->db->quoteName('waiting') . ' = 1')
            ->bind(':item', $itemId, ParameterType::INTEGER);

        return (int) $this->db->setQuery($query)->loadResult();
    }

    /**
     * Delete requests, waiting or sent: the address and everything kept with it go.
     *
     * @param list<int> $ids The requests.
     *
     * @return int How many were deleted.
     *
     * @since  3.0.0
     */
    public function delete(array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return 0;
        }

        $query = $this->db->getQuery(true)
            ->delete($this->db->quoteName(self::TABLE))
            ->whereIn($this->db->quoteName('id'), $ids);

        $this->db->setQuery($query)->execute();

        return $this->db->getAffectedRows();
    }

    /**
     * Delete the request an e-mail's unsubscribe link names: the address and everything kept with it go.
     *
     * @param string $secret The link's secret ({@see self::unsubscribeSecret()}).
     *
     * @return bool True when there was one; false when the link names none (deleted already, or never made).
     *
     * @since  3.0.0
     */
    public function forget(string $secret): bool
    {
        if ($secret === '') {
            return false;
        }

        $token = self::tokenOf($secret);
        $query = $this->db->getQuery(true)
            ->delete($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('token') . ' = :token')
            ->bind(':token', $token);

        $this->db->setQuery($query)->execute();

        return $this->db->getAffectedRows() > 0;
    }

    /**
     * Delete a customer's requests, waiting or sent: those made signed in to the account, and those made with the
     * customer's address.
     *
     * @param int $userId The Joomla account, 0 for none (0 is also what a guest's request holds: it names nobody).
     * @param string $email The customer's e-mail address; '' for none.
     *
     * @return int How many were deleted.
     *
     * @since  3.0.0
     */
    public function forgetCustomer(int $userId, string $email): int
    {
        $email = self::normalEmail($email);
        $query = $this->db->getQuery(true)->delete($this->db->quoteName(self::TABLE));
        $whose = [];

        if ($userId > 0) {
            $whose[] = $this->db->quoteName('id_user') . ' = :user';
            $query->bind(':user', $userId, ParameterType::INTEGER);
        }

        if ($email !== '') {
            $whose[] = $this->db->quoteName('email') . ' = :email';
            $query->bind(':email', $email);
        }

        if ($whose === []) {
            return 0;
        }

        $this->db->setQuery($query->where('(' . implode(' OR ', $whose) . ')'))->execute();

        return $this->db->getAffectedRows();
    }

    /**
     * Delete the requests of a product's variants that are no more, waiting or sent.
     *
     * @param int $itemId The product.
     * @param list<int> $combinationIds The variants.
     *
     * @since  3.0.0
     */
    public function forgetCombinations(int $itemId, array $combinationIds): void
    {
        // 0 is no variant: it is what a product without variants keeps in the column.
        $combinationIds = array_values(array_filter(array_map('intval', $combinationIds), static fn (int $id): bool => $id > 0));

        if ($combinationIds === []) {
            return;
        }

        $query = $this->db->getQuery(true)
            ->delete($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('id_item') . ' = :item')
            ->whereIn($this->db->quoteName('id_combination'), $combinationIds)
            ->bind(':item', $itemId, ParameterType::INTEGER);

        $this->db->setQuery($query)->execute();
    }

    /**
     * How many days a sent request is kept (Options, Stock: Keep sent requests for).
     *
     * @since  3.0.0
     */
    public static function keepDays(): int
    {
        return max(1, (int) ComponentHelper::getParams('com_alfa')->get('stock_alert_keep_days', self::KEEP_DAYS));
    }

    /**
     * The requests that ended: what the daily cleanup has to delete ({@see self::ended()}).
     *
     * @param string $before The moment, UTC (Y-m-d H:i:s).
     *
     * @since  3.0.0
     */
    public function countEnded(string $before): int
    {
        $query = $this->db->getQuery(true)
            ->select('COUNT(*)')
            ->from($this->db->quoteName(self::TABLE, 'a'))
            ->where($this->ended())
            ->bind(':before', $before);

        return (int) $this->db->setQuery($query)->loadResult();
    }

    /**
     * Delete the requests that ended, the oldest first, at most a bite of them. One that waits is never among them.
     *
     * @param string $before The moment, UTC (Y-m-d H:i:s).
     * @param int $limit The bite.
     *
     * @return int How many were deleted.
     *
     * @since  3.0.0
     */
    public function deleteEnded(string $before, int $limit): int
    {
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('a.id'))
            ->from($this->db->quoteName(self::TABLE, 'a'))
            ->where($this->ended())
            ->order($this->db->quoteName('a.id') . ' ASC')
            ->bind(':before', $before);

        return $this->delete(ids: array_map('intval', $this->db->setQuery($query, 0, max(1, $limit))->loadColumn() ?: []));
    }

    /**
     * What ended is: a request sent before :before, or one whose e-mail did not go and has no task left that could
     * send it, settled by staff and past the Background screen's days: nothing uses its address any more.
     *
     * @since  2.3.0
     */
    private function ended(): string
    {
        $name = $this->db->quoteName(...);

        return '(' . $name('a.notified') . ' < :before OR (' . $name('a.waiting') . ' IS NULL AND ' . $name('a.notified') . ' IS NULL AND NOT EXISTS ('
            . 'SELECT 1 FROM ' . $name(Tasks::TABLE, 't') . ' WHERE ' . $name('t.subject_type') . ' = ' . $this->db->quote('item')
            . ' AND ' . $name('t.subject_id') . ' = ' . $name('a.id_item') . ' AND ' . $name('t.handler') . ' = ' . $this->db->quote(StockAlertEmail::NAME)
            . ' AND JSON_EXTRACT(' . $name('t.payload') . ", '$.alert') = " . $name('a.id') . ')))';
    }
}
