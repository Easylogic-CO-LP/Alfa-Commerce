<?php

/**
 * TEST ONLY: a connection of PHP's own to MySQL, watched by the default seal (tests/harness/DefaultSeal.php): every
 * statement it runs, however it is sent, takes the seal's step first, as a Joomla driver's does through its watch
 * (DefaultSealWatch). Made by DefaultSeal::mysqli() alone, the one way in for such a connection.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

final class DefaultSealMysqli extends \mysqli
{
    /**
     * @throws \RuntimeException When the default seal refuses the statement: it does not run.
     */
    public function query(string $query, int $result_mode = MYSQLI_STORE_RESULT): \mysqli_result|bool
    {
        DefaultSeal::statement(connection: $this, sql: $query);

        return parent::query($query, $result_mode);
    }

    /**
     * @throws \RuntimeException When the default seal refuses the statement: it does not run.
     */
    public function real_query(string $query): bool
    {
        DefaultSeal::statement(connection: $this, sql: $query);

        return parent::real_query($query);
    }

    /**
     * Several statements in one: each is judged before any runs.
     *
     * @throws \RuntimeException When the default seal refuses one of them: none runs.
     */
    public function multi_query(string $query): bool
    {
        foreach (preg_split('/;\s*(?=\S)/', $query) ?: [$query] as $statement) {
            DefaultSeal::statement(connection: $this, sql: $statement);
        }

        return parent::multi_query($query);
    }

    /**
     * @throws \RuntimeException When the default seal refuses the statement: it is not prepared.
     */
    public function prepare(string $query): \mysqli_stmt|false
    {
        DefaultSeal::statement(connection: $this, sql: $query);

        return parent::prepare($query);
    }

    /**
     * @param array<int, mixed>|null $params Its bound values.
     *
     * @throws \RuntimeException When the default seal refuses the statement: it does not run.
     */
    public function execute_query(string $query, ?array $params = null): \mysqli_result|bool
    {
        DefaultSeal::statement(connection: $this, sql: $query);

        return parent::execute_query($query, $params);
    }
}
