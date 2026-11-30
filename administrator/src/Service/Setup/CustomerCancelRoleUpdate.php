<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Setup;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use RuntimeException;

/**
 * The status a customer's cancel moves an order to, carried by an update from the Options to the order status.
 *
 * The status is a role of the order status (is_customer_cancel: Order statuses, a cancellation status, Roles). A site
 * whose Options still name it (customer_cancel_status) has the role set on that status, when the status is in the
 * cancelled family and no status holds the role yet, and the Options value removed, so a later run finds nothing to do.
 * A status that holds the role already keeps it. A value naming a status that is gone or outside the cancelled family
 * sets no role: the cancel stays off, as it was with that value, until staff give the role to a cancellation status.
 *
 * The role is written before the value is removed: a failure between the two leaves the value for the next run, which
 * then finds the role held and removes the value.
 *
 * The installer asks it on an update (script.php postflight).
 *
 * @since  2.3.0
 */
final class CustomerCancelRoleUpdate
{
    /**
     * The Options key that named the status.
     *
     * @since  2.3.0
     */
    private const OPTION = 'customer_cancel_status';

    /**
     * Carry the status the Options name to the role, then remove the value from the Options.
     *
     * @param DatabaseInterface|null $db The connection; the container's by default.
     *
     * @return array{named: int, holder: int}|null Null when the Options hold no such value; else the status the value
     *                                             named (0 for none) and the status that holds the role after the
     *                                             step (0 for none).
     *
     * @throws RuntimeException When the role or the Options cannot be written.
     *
     * @since  2.3.0
     */
    public static function fromOptions(?DatabaseInterface $db = null): ?array
    {
        $db ??= Factory::getContainer()->get(DatabaseInterface::class);
        $stored = ComponentOptions::stored(db: $db);

        if (!\array_key_exists(self::OPTION, $stored)) {
            return null;
        }

        $named = is_numeric($stored[self::OPTION]) ? max(0, (int) $stored[self::OPTION]) : 0;
        $holder = self::holder(db: $db);

        if ($holder === 0 && $named > 0) {
            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__alfa_orders_statuses'))
                    ->set($db->quoteName('is_customer_cancel') . ' = 1')
                    ->where($db->quoteName('id') . ' = ' . $named)
                    ->where($db->quoteName('is_cancelled') . ' = 1'),
            )->execute();
            OrderStatusHelper::clearCache();
            $holder = self::holder(db: $db);
        }

        unset($stored[self::OPTION]);
        ComponentOptions::write(params: $stored, db: $db);

        return ['named' => $named, 'holder' => $holder];
    }

    /**
     * The status that holds the role, read from the table.
     *
     * @param DatabaseInterface $db The connection.
     *
     * @return int 0 when none holds it.
     *
     * @since  2.3.0
     */
    private static function holder(DatabaseInterface $db): int
    {
        return (int) $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__alfa_orders_statuses'))
                ->where($db->quoteName('is_customer_cancel') . ' = 1')
                ->order($db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' ASC'),
            0,
            1,
        )->loadResult();
    }
}
