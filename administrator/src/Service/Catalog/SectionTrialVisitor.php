<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/**
 * The visitor a page section's Try on a product opens the product's page for: a visitor who is not logged in, or a
 * customer of one user group. Not an account: its number is 0, so a method or a product that names its customers one
 * by one admits it as it admits a guest.
 *
 * A group's member holds the group and every group above it ({@see PriceContext::groupLineage()}, as Joomla authorises
 * an account placed in that group alone), and the viewing access levels whose rules hold one of them, Public among
 * them, as Joomla gives an account's levels ({@see \Joomla\CMS\Access\Access::getAuthorisedViewLevels()}). A visitor who
 * is not logged in is Joomla's guest, new User(): the guest group of the Users options and its levels.
 *
 * @since  2.3.0
 */
final class SectionTrialVisitor extends User
{
    /**
     * The visitor of a user group, or the visitor who is not logged in for 0; null for a group that does not exist.
     *
     * @param DatabaseInterface $db The database.
     * @param int $groupId The user group, 0 for a visitor who is not logged in.
     *
     * @since  2.3.0
     */
    public static function of(DatabaseInterface $db, int $groupId): ?User
    {
        if ($groupId <= 0) {
            return new User();
        }

        $groups = PriceContext::groupLineage(groupId: $groupId);

        if ($groups === []) {
            return null;
        }

        $visitor = new self();
        $visitor->guest = 0;
        $visitor->_authGroups = $groups;
        $visitor->_authLevels = self::levels(db: $db, groups: $groups);

        return $visitor;
    }

    /**
     * The viewing access levels of a member of these groups: Public, and each level whose rules hold one of them.
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $groups The groups, each with those above it.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    private static function levels(DatabaseInterface $db, array $groups): array
    {
        $levels = [1];

        foreach ($db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'rules']))
                ->from($db->quoteName('#__viewlevels')),
        )->loadObjectList() ?: [] as $level) {
            $rules = json_decode((string) $level->rules, true);

            if (\is_array($rules) && array_intersect(array_map('intval', $rules), $groups) !== []) {
                $levels[] = (int) $level->id;
            }
        }

        return array_values(array_unique($levels));
    }
}
