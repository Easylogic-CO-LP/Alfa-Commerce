<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\Mysql\MysqlDriver;

\defined('_JEXEC') or die;

/**
 * A schema change (CREATE, ALTER or DROP) run on a database connection of its own, so that it can be made part of a
 * change of rows that is undone when it fails.
 *
 * MySQL commits the open transaction before it runs a schema change, on the same connection. Rows written in a
 * transaction and a column removed after them can therefore not be undone together on one connection: the column's
 * ALTER commits the rows first, and when it then fails, the rows stay written. Run on a connection of its own, the
 * ALTER leaves the caller's transaction open: the caller commits when it succeeds and rolls back when it fails.
 *
 * The change waits for the tables it changes at most LOCK_WAIT seconds. A schema change waits for every query and
 * transaction still reading the table, and every later query of that table waits behind it: a change that waited as
 * long as the server allows (a year, by default) would hold the shop's checkout up all that time. After LOCK_WAIT it
 * fails with the server's lock wait error, and nothing of it is made.
 *
 * The caller's own transaction must not have read the table that is changed: the change would wait for that
 * transaction, which waits for the change, until LOCK_WAIT ends it.
 *
 * @since  2.3.0
 */
final class SchemaChange
{
    /**
     * How long a schema change waits for the tables it changes, in seconds.
     *
     * @since  2.3.0
     */
    public const LOCK_WAIT = 10;

    /**
     * Run one schema statement on a connection of its own, made for it and closed after it.
     *
     * @api DURABLE: the statement is made, and stays made whatever the caller's transaction does after; throws the
     *      database's failure, and nothing of the statement is made, when the server refuses it or it waits longer than
     *      $lockWait seconds for its tables.
     *
     * @param string $statement The statement, its table names with the #__ prefix.
     * @param int $lockWait The longest wait for the tables, in seconds (at least 1).
     *
     * @return void
     *
     * @throws \RuntimeException The database's failure.
     *
     * @since  2.3.0
     */
    public static function apart(string $statement, int $lockWait = self::LOCK_WAIT): void
    {
        $db = self::connection(lockWait: $lockWait);

        try {
            $db->setQuery($statement)->execute();
        } finally {
            $db->disconnect();
        }
    }

    /**
     * A new connection to the site's database, made with the options Joomla makes its own with (its database service
     * provider): the same driver, server, account, prefix, encryption and character set. A schema change it runs waits
     * for its tables at most $lockWait seconds. The caller disconnects it when done.
     *
     * @param int $lockWait The longest wait for a table, in seconds (at least 1).
     *
     * @return DatabaseDriver The connection, not shared with anything else.
     *
     * @throws \RuntimeException When the connection cannot be made.
     *
     * @since  2.3.0
     */
    public static function connection(int $lockWait = self::LOCK_WAIT): DatabaseDriver
    {
        $config = Factory::getContainer()->get('config');
        $type = strtolower((string) $config->get('dbtype', 'mysqli'));

        if ($type === 'pdomysql') {
            $type = 'mysql';
        }

        if ($type === 'mysql' && !MysqlDriver::isSupported()) {
            $type = 'mysqli';
        }

        $options = [
            'host' => $config->get('host'),
            'user' => $config->get('user'),
            'password' => $config->get('password'),
            'database' => $config->get('db'),
            'prefix' => $config->get('dbprefix'),
        ];

        if ((int) $config->get('dbencryption') !== 0) {
            $options['ssl'] = ['enable' => true, 'verify_server_cert' => (bool) $config->get('dbsslverifyservercert')];

            foreach (['cipher', 'ca', 'key', 'cert'] as $name) {
                $value = trim((string) $config->get('dbssl' . $name, ''));

                if ($value !== '') {
                    $options['ssl'][$name] = $value;
                }
            }
        }

        if ($type === 'mysqli') {
            $options['utf8mb4'] = true;
        }

        if ($type === 'mysql') {
            $options['charset'] = 'utf8mb4';
        }

        $db = (new DatabaseFactory())->getDriver($type, $options);

        if (!$db instanceof DatabaseDriver) {
            throw new \RuntimeException('The database connection for a schema change could not be made.');
        }

        $db->connect();
        $db->setQuery('SET SESSION lock_wait_timeout = ' . max(1, $lockWait))->execute();

        return $db;
    }
}
