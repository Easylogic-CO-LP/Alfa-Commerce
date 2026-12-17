<?php

/**
 * WHAT EVERY COLUMN THAT NAMES AN ACCOUNT OR A USER GROUP DOES WHEN JOOMLA DELETES IT.
 *
 * The one statement of it, column by column, for the install SQL's tables: the account deletion suite and the user
 * group deletion suite read the SQL against it, and plant a row for every column to see the deletion do what is
 * stated. A column whose name says it may hold one (WORDS) and that is stated nowhere fails both suites, so a table
 * added to the schema cannot leave the question open; a column stated and no longer in the SQL fails them too.
 *
 * AN ANSWER. Each column is stated under what happens to it, with why:
 *
 *   GOES     its row is deleted with the account or the group;
 *   CLEARED  its row stays and the column names nobody any more;
 *   STAYS    its row keeps the number: what the shop's books, its stock journal or a rule staff set are, with how the
 *            place that shows it says a name that is gone;
 *   REFUSED  the group is not deleted while a row names it (an account's delete cannot be refused: Joomla reads no
 *            answer to it).
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

final class AccountColumns
{
    public const GOES = 'goes';
    public const CLEARED = 'cleared';
    public const STAYS = 'stays';
    public const REFUSED = 'refused';

    /** The words of a column's name, between its underscores, that say it may name an account or a group. */
    public const WORDS = [
        'account', 'actor', 'author', 'by', 'customer', 'customers', 'employee', 'group', 'groups', 'holder', 'member', 'operator', 'owner',
        'staff', 'user', 'usergroup', 'usergroups', 'users',
    ];

    /** @var array<string, array<string, list<string>>> A deleted account: the answer => why => the columns. */
    public const ACCOUNT = [
        self::GOES => [
            'the customer\'s own data: the profile, the carts, the back-in-stock requests, the one-time keys' => [
                'alfa_users.id_user', 'alfa_cart.id_customer', 'alfa_stock_alerts.id_user', 'alfa_action_once.id_user',
            ],
            'a saved address; one an order names stays as that order\'s record, its id_user 0 (AD3)' => ['alfa_user_info.id_user'],
            'a stored payment credential, so nothing can charge it; the vault writes the customer in both columns' => [
                'alfa_payment_references.id_user', 'alfa_payment_references.created_by',
            ],
            'what the account held as staff: the status e-mails sent to it and the keys of its REST API writes' => [
                'alfa_orderstatus_recipients.id_user', 'alfa_api_keys.created_by',
            ],
            'a price context of a customer rules or prices name, dropped when the price index follows the accounts' => ['alfa_price_contexts.user_id'],
        ],
        self::CLEARED => [
            'an order keeps its customer as it recorded them; the cleared link says the account was deleted' => ['alfa_orders.id_user'],
            'a record the account had open for editing is released, as a check-in does' => [
                'alfa_cart_rules.checked_out', 'alfa_categories.checked_out', 'alfa_currencies.checked_out', 'alfa_discounts.checked_out',
                'alfa_document_series.checked_out', 'alfa_form_field_groups.checked_out', 'alfa_form_fields.checked_out',
                'alfa_item_fields.checked_out', 'alfa_items.checked_out', 'alfa_labels.checked_out', 'alfa_manufacturers.checked_out',
                'alfa_orders.checked_out', 'alfa_orders_statuses.checked_out', 'alfa_page_sections.checked_out', 'alfa_payments.checked_out',
                'alfa_places.checked_out', 'alfa_shipments.checked_out', 'alfa_taxes.checked_out',
            ],
        ],
        self::STAYS => [
            'the books: the credit account keeps its holder\'s name and address beside the number, and its entries stay' => [
                'alfa_customer_credit_accounts.id_user', 'alfa_customer_credit_transactions.id_user', 'alfa_customer_credit_transactions.created_by',
            ],
            'the books: who placed, took, sent, issued, voided or settled it; the order\'s history keeps the name beside the number, the order'
            . ' screen shows a payment\'s as a number, a dispute\'s as deleted' => [
                'alfa_orders.created_by', 'alfa_orders.modified_by', 'alfa_order_activity_log.id_employee', 'alfa_order_payments.id_employee',
                'alfa_order_shipments.id_employee', 'alfa_order_disputes.created_by', 'alfa_order_disputes.modified_by',
                'alfa_refund_report_outcomes.id_user', 'alfa_documents.created_by', 'alfa_documents.modified_by', 'alfa_documents.voided_by',
                'alfa_payments_standard_logs.created_by',
            ],
            'the stock journal: who moved, reserved, resolved or released it; Tools shows the number' => [
                'alfa_inventory_movements.created_by', 'alfa_inventory_reservations.created_by', 'alfa_inventory_operations.created_by',
                'alfa_inventory_line_resolutions.created_by', 'alfa_inventory_line_provenance.created_by', 'alfa_inventory_integrity_holds.created_by',
                'alfa_inventory_integrity_holds.released_by',
            ],
            'who a discount, a tax, a method or a price is for, as staff set it: without the account it reaches nobody; its form shows the number as'
            . ' deleted and keeps it, and a notification tells staff (AD11)' => [
                'alfa_discount_users.user_id', 'alfa_tax_users.user_id', 'alfa_payment_users.user_id', 'alfa_shipment_users.user_id',
                'alfa_items_prices.user_id',
            ],
            'who a product, a category, a cart rule or a checkout field is for, as staff set it: without the account it reaches nobody; its form shows'
            . ' the number as deleted and keeps it' => [
                'alfa_items_users.user_id', 'alfa_categories_users.user_id', 'alfa_cart_rules_users.user_id', 'alfa_form_fields_users.user_id',
            ],
            'who made or last changed a record of the shop\'s: its form shows the number, and it is saved as before (AD14)' => [
                'alfa_cart_rules.created_by', 'alfa_cart_rules.modified_by', 'alfa_categories.created_by', 'alfa_categories.modified_by',
                'alfa_currencies.created_by', 'alfa_currencies.modified_by', 'alfa_discounts.created_by', 'alfa_discounts.modified_by',
                'alfa_document_series.created_by', 'alfa_document_series.modified_by', 'alfa_document_types.created_by', 'alfa_document_types.modified_by',
                'alfa_form_field_groups.created_by', 'alfa_form_field_groups.modified_by', 'alfa_form_fields.created_by', 'alfa_form_fields.modified_by',
                'alfa_inventory_locations.created_by', 'alfa_inventory_locations.modified_by', 'alfa_item_combinations.created_by',
                'alfa_item_combinations.modified_by', 'alfa_item_downloads.created_by', 'alfa_item_downloads.modified_by',
                'alfa_item_field_values.created_by', 'alfa_item_field_values.modified_by', 'alfa_item_fields.created_by', 'alfa_item_fields.modified_by',
                'alfa_items.created_by', 'alfa_items.modified_by', 'alfa_items_prices.created_by', 'alfa_items_prices.modified_by',
                'alfa_labels.created_by', 'alfa_labels.modified_by', 'alfa_manufacturers.created_by', 'alfa_manufacturers.modified_by',
                'alfa_orders_statuses.created_by', 'alfa_orders_statuses.modified_by', 'alfa_outbound_consumers.created_by',
                'alfa_outbound_consumers.modified_by', 'alfa_page_sections.created_by', 'alfa_page_sections.modified_by', 'alfa_payments.created_by',
                'alfa_payments.modified_by', 'alfa_places.created_by', 'alfa_places.modified_by', 'alfa_shipments.created_by', 'alfa_shipments.modified_by',
                'alfa_taxes.created_by', 'alfa_taxes.modified_by',
            ],
            'who asked for background work or closed a notice: it goes with its row, which the shop\'s own cleaning deletes' => [
                'alfa_tasks.created_by', 'alfa_notifications.readed_by',
            ],
        ],
    ];

    /** @var array<string, array<string, list<string>>> A deleted group: the answer => why => the columns. */
    public const GROUP = [
        self::GOES => [
            'the group\'s price display' => ['alfa_usergroups.usergroup_id'],
            'a set of groups nobody holds any more, with its contexts, dropped when the price index follows the groups' => ['alfa_price_group_sets.group_list'],
        ],
        self::REFUSED => [
            'a price row without its group would be a price for every group' => ['alfa_items_prices.usergroup_id'],
        ],
        self::STAYS => [
            'who a rule or a method is for, as staff set it: the delete of the last one is refused; beside another it stays, reaches nobody and its'
            . ' form shows the number as deleted' => [
                'alfa_discount_usergroups.usergroup_id', 'alfa_payment_usergroups.usergroup_id', 'alfa_shipment_usergroups.usergroup_id',
                'alfa_tax_usergroups.usergroup_id',
            ],
            'who a product, a category, a cart rule or a checkout field is for, as staff set it: without the group it reaches nobody; its form shows'
            . ' the number as deleted and keeps it, so a save never turns it into every group' => [
                'alfa_cart_rules_usergroups.usergroup_id', 'alfa_categories_usergroups.usergroup_id', 'alfa_form_fields_usergroups.usergroup_id',
                'alfa_items_usergroups.usergroup_id',
            ],
            'the groups of an order status\'s document rules, as staff set them: kept on their rule, marked, so it never becomes every customer\'s' => [
                'alfa_orders_statuses.issues_doc_rules',
            ],
        ],
    ];

    /** @var array<string, list<string>> Columns a word of WORDS names that hold neither, by why. */
    public const NEITHER = [
        'a record of the customers\' details' => ['alfa_cart.id_user_info_delivery', 'alfa_cart.id_user_info_invoice'],
        'a group of checkout fields, of a cart rule\'s conditions, of notices; a set of pricing groups by its own number' => [
            'alfa_form_fields.group_id', 'alfa_cart_rule_conditions.id_group', 'alfa_notifications.notify_group', 'alfa_price_contexts.group_set_id',
        ],
        'the owner of a location or of background work, which is never an account' => [
            'alfa_inventory_locations.owner_type', 'alfa_inventory_locations.owner_id', 'alfa_tasks.lease_owner', 'alfa_tasks.owner',
            'alfa_task_slots.owner', 'alfa_work_declarations.owner',
        ],
        'what the books recorded of a customer in words, which they keep' => [
            'alfa_orders.customer_name', 'alfa_orders.customer_name_rest', 'alfa_orders.customer_email', 'alfa_orders.customer_is_guest',
            'alfa_orders.customer_note', 'alfa_customer_credit_accounts.customer_name', 'alfa_customer_credit_accounts.customer_email',
            'alfa_customer_credit_accounts.holder_deleted', 'alfa_order_activity_log.employee_name', 'alfa_order_downloads.last_user_agent',
        ],
        'a setting or a moment' => [
            'alfa_orders_statuses.is_customer_cancel', 'alfa_orders_statuses.customer_can_cancel', 'alfa_orders_statuses.notify_customer',
            'alfa_orders_statuses.email_layout_customer', 'alfa_orders_statuses_en_gb.email_positions_customer',
            'alfa_orders_statuses_en_gb.name_customer', 'alfa_cart_rules.usage_limit_per_user', 'alfa_order_disputes.evidence_due_by',
        ],
    ];

    /**
     * The answer of each column, by column: table.column => [answer, why].
     *
     * @param array<string, array<string, list<string>>> $stated ACCOUNT or GROUP.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function answers(array $stated): array
    {
        $answers = [];

        foreach ($stated as $answer => $reasons) {
            foreach ($reasons as $why => $columns) {
                foreach ($columns as $column) {
                    $answers[$column] = [$answer, $why];
                }
            }
        }

        return $answers;
    }

    /**
     * What the install SQL and the statement do not agree on: the columns whose name says they may name an account or a
     * group and that are stated nowhere, and the stated ones the SQL does not have.
     *
     * @param string $installSql The component's install.mysql.utf8.sql.
     *
     * @return array{columns: int, unstated: list<string>, gone: list<string>}
     */
    public static function judge(string $installSql): array
    {
        $all = [];
        $named = [];
        preg_match_all('/CREATE TABLE IF NOT EXISTS `#__([a-z0-9_]+)` \((.*?)\n\)[^;]*;/s', (string) file_get_contents($installSql), $tables, PREG_SET_ORDER);

        foreach ($tables as [, $table, $body]) {
            preg_match_all('/^\s*`([a-z0-9_]+)`\s/m', $body, $columns);

            foreach ($columns[1] as $column) {
                $all[] = $table . '.' . $column;

                if ($column === 'checked_out' || array_intersect(explode('_', $column), self::WORDS) !== []) {
                    $named[] = $table . '.' . $column;
                }
            }
        }

        $stated = [...array_keys(self::answers(self::ACCOUNT)), ...array_keys(self::answers(self::GROUP)), ...array_merge(...array_values(self::NEITHER))];

        return [
            'columns' => \count($named),
            'unstated' => array_values(array_diff($named, $stated)),
            'gone' => array_values(array_diff($stated, $all)),
        ];
    }

    /**
     * Plant one row in a table, its named columns as given and every other one the table requires filled by its type.
     *
     * @param DatabaseInterface $db The run's connection.
     * @param string $table The table, without the prefix.
     * @param array<string, int|string> $named What the row holds in the columns the caller sets.
     *
     * @return string The condition that finds the row again, by its own key.
     */
    public static function plant(DatabaseInterface $db, string $table, array $named): string
    {
        static $number = 0;

        $name = $db->quoteName('#__' . $table);
        $row = [];
        $key = [];
        $own = null;

        foreach ($db->setQuery('SHOW COLUMNS FROM ' . $name)->loadAssocList() as $column) {
            $field = (string) $column['Field'];
            $type = strtolower((string) $column['Type']);
            $extra = strtolower((string) $column['Extra']);

            if (str_contains($extra, 'auto_increment')) {
                $own = $field;

                continue;
            }

            if (\array_key_exists($field, $named)) {
                $row[$field] = $named[$field];
            } elseif (str_contains($extra, 'generated') || ((string) $column['Key'] !== 'PRI' && ((string) $column['Null'] === 'YES' || $column['Default'] !== null))) {
                continue;
            } else {
                $number++;
                $size = preg_match('/\((\d+)\)/', $type, $sized) === 1 ? (int) $sized[1] : 255;
                $row[$field] = match (true) {
                    preg_match("/^enum\\('([^']*)'/", $type, $first) === 1 => $first[1],
                    preg_match('/^(tinyint|smallint|mediumint|decimal|float|double)/', $type) === 1 => 1,
                    preg_match('/^(int|bigint)/', $type) === 1 => 1900000000 + $number,
                    preg_match('/^(date|timestamp)/', $type) === 1 => gmdate('Y-m-d H:i:s'),
                    preg_match('/^(var)?(char|binary)/', $type) === 1 => substr(hash('sha256', 'planted ' . $number), 0, min($size, 40)),
                    default => '{}',
                };
            }

            if ((string) $column['Key'] === 'PRI' && !\array_key_exists($field, $named)) {
                $key[$field] = $row[$field];
            }
        }

        $db->setQuery('INSERT INTO ' . $name . ' (' . implode(', ', $db->quoteName(array_keys($row))) . ') VALUES ('
            . implode(', ', array_map(static fn (int|string $value): string => \is_int($value) ? (string) $value : $db->quote($value), $row)) . ')')->execute();

        if ($own !== null) {
            return $db->quoteName($own) . ' = ' . (int) $db->insertid();
        }

        if ($key === []) {
            throw new \RuntimeException('A row of ' . $table . ' has no key but the columns that name the account: it could not be found again.');
        }

        return implode(' AND ', array_map(static fn (string $field, int|string $value): string => $db->quoteName($field) . ' = ' . $db->quote((string) $value), array_keys($key), $key));
    }

    /**
     * Plant a row for every stated column, each table's columns on one row, before the deletion.
     *
     * @param DatabaseInterface $db The run's connection.
     * @param array<string, array{0: string, 1: string}> $answers The columns (answers()).
     * @param callable $named What a column holds: (table, column) => its value.
     * @param array<string, array<string, int|string>> $beside What a table's row must have beside them, by table.
     *
     * @return array<string, string> The condition of each table's row.
     */
    public static function plantAll(DatabaseInterface $db, array $answers, callable $named, array $beside = []): array
    {
        $tables = [];

        foreach (array_keys($answers) as $column) {
            [$table, $field] = explode('.', $column);
            $tables[$table][$field] = $named($table, $field);
        }

        $planted = [];
        // The rows name products, orders and rules that are nowhere; only the account or the group is judged.
        $db->setQuery('SET FOREIGN_KEY_CHECKS = 0')->execute();

        try {
            foreach ($tables as $table => $fields) {
                $planted[$table] = self::plant(db: $db, table: $table, named: $fields + ($beside[$table] ?? []));
            }
        } finally {
            $db->setQuery('SET FOREIGN_KEY_CHECKS = 1')->execute();
        }

        return $planted;
    }

    /**
     * What happened to each planted column: goes, cleared, stays, or the value it has now when it is another.
     *
     * @param DatabaseInterface $db The run's connection.
     * @param array<string, array{0: string, 1: string}> $answers The columns (answers()).
     * @param array<string, string> $planted The rows (plantAll()).
     * @param callable $named What each column held: (table, column) => its value.
     *
     * @return array<string, string>
     */
    public static function found(DatabaseInterface $db, array $answers, array $planted, callable $named): array
    {
        $found = [];

        foreach (array_keys($answers) as $column) {
            [$table, $field] = explode('.', $column);
            $row = $db->setQuery('SELECT ' . $db->quoteName($field) . ' FROM ' . $db->quoteName('#__' . $table) . ' WHERE ' . $planted[$table])->loadAssoc();
            $found[$column] = match (true) {
                $row === null => self::GOES,
                (string) $row[$field] === (string) $named($table, $field) => self::STAYS,
                (int) $row[$field] === 0 => self::CLEARED,
                default => 'now ' . $row[$field],
            };
        }

        return $found;
    }
}
