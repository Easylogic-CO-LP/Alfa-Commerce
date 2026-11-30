<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * The customer accounts a price row's User picker offers: never every account of the site, which grows with the shop's
 * customers, but the account a row holds, named, and the accounts a search finds, a page at a time
 * (ItemController::priceUsers(), Joomla's fancy select with remote search).
 *
 * @since  2.3.0
 */
final class PriceRowUsers
{
    /**
     * Page size: the most accounts one search answers, the REST lists' page size. A search that finds more is narrowed by
     * typing more of the name.
     *
     * @since  2.3.0
     */
    public const PAGE = 100;

    /**
     * The shortest term searched.
     *
     * @since  2.3.0
     */
    public const MIN_TERM = 2;

    /**
     * The name each account is shown by in a price row: its name, then its username. An account that no longer exists
     * is not answered.
     *
     * @param int[] $userIds The accounts.
     *
     * @return array<int, string> By account id.
     *
     * @since  2.3.0
     */
    public static function labels(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn (int $id): bool => $id > 0)));

        if ($userIds === []) {
            return [];
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $labels = [];

        foreach ($db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'name', 'username']))
                ->from($db->quoteName('#__users'))
                ->whereIn($db->quoteName('id'), $userIds),
        )->loadObjectList() ?: [] as $user) {
            $labels[(int) $user->id] = self::label(name: (string) $user->name, username: (string) $user->username);
        }

        return $labels;
    }

    /**
     * The accounts whose name, username or e-mail holds the term, by name, at most a page of them; none for a term
     * shorter than MIN_TERM.
     *
     * @param string $term What was typed.
     *
     * @return list<array{value: string, text: string}> As Joomla's fancy select takes its remote choices.
     *
     * @since  2.3.0
     */
    public static function search(string $term): array
    {
        $term = trim($term);

        if (mb_strlen($term) < self::MIN_TERM) {
            return [];
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $like = '%' . $db->escape($term, true) . '%';
        $found = [];

        foreach ($db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'name', 'username']))
                ->from($db->quoteName('#__users'))
                ->where('(' . $db->quoteName('name') . ' LIKE :name OR ' . $db->quoteName('username') . ' LIKE :username OR '
                    . $db->quoteName('email') . ' LIKE :email)')
                ->bind(':name', $like)
                ->bind(':username', $like)
                ->bind(':email', $like)
                ->order($db->quoteName('name') . ' ASC, ' . $db->quoteName('id') . ' ASC'),
            0,
            self::PAGE,
        )->loadObjectList() ?: [] as $user) {
            $found[] = ['value' => (string) (int) $user->id, 'text' => self::label(name: (string) $user->name, username: (string) $user->username)];
        }

        return $found;
    }

    /**
     * An account as a row names it.
     *
     * @param string $name Its name.
     * @param string $username Its username.
     *
     * @since  2.3.0
     */
    private static function label(string $name, string $username): string
    {
        return $username === '' || $username === $name ? $name : $name . ' (' . $username . ')';
    }
}
