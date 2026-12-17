<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Setup;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Joomla\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * The address fields of the checkout a new shop has, given to a shop that began before they were seeded.
 *
 * Since 2.2.1 a new shop's checkout asks for the delivery address: the install SQL seeds the form fields Address, City
 * and Postcode (#__alfa_form_fields, with their roles and their en-GB names) and their #__alfa_user_info columns. A
 * shop that began on 2.2.0 has none of them, and no update added them. The update from 2.2.1 or earlier adds each
 * one such a shop lacks, exactly as a new shop has it: its row (type, settings, where it shows and where it is
 * required, its place in the form, its role), published, its en-GB name, and its column, after the columns a new shop
 * has before it. The names in the other content languages are the language sync's, as for every seeded field
 * ({@see SeededNames}), which the installation runs after this step.
 *
 * ONLY WHAT IS MISSING. A field is added only while the shop has no field of its name, no field holding its role and
 * no #__alfa_user_info column of its name: a shop's own field or column of that name stays as it is, and nothing is
 * added beside it.
 *
 * ONCE. The installer asks it on the update from 2.2.1 or earlier only, so a field that staff unpublish or delete
 * afterwards never comes back with a later installation or update. A shop that began on 2.2.1 or later has the fields
 * from its own installation, and nothing is added to it.
 *
 * One field at a time: its column is made first, then its row and its name in one transaction. A row that cannot be
 * written takes its new column away again (the column is empty, made a moment before), so a field is either whole or
 * not there; the fields before it stay added.
 *
 * @since  3.0.0
 */
final class AddressFieldsUpdate
{
    /**
     * The fields, by role, in the form's order: the row as the install SQL seeds it, the en-GB name it seeds, and the
     * #__alfa_user_info column of the table's CREATE. tests/setup/address-fields-update-suite.php holds them to the
     * install SQL.
     *
     * @var array<string, array{row: array<string, int|string>, name: string, column: string}>
     *
     * @since  3.0.0
     */
    public const FIELDS = [
        'address' => [
            'row' => [
                'group_id' => 0, 'type' => 'text',
                'params' => '{"filter":"string","maxlength":"255","validation":"","sql_type":"varchar(255)"}',
                'field_name' => 'address', 'role' => 'address', 'is_system' => 0, 'registration' => 1, 'billing' => 1,
                'shipping' => 2, 'unique' => 0, 'ordering' => 5, 'created_by' => 0, 'state' => 1,
            ],
            'name' => 'Address',
            'column' => 'varchar(255) DEFAULT NULL',
        ],
        'city' => [
            'row' => [
                'group_id' => 0, 'type' => 'text',
                'params' => '{"filter":"string","maxlength":"100","validation":"","sql_type":"varchar(100)"}',
                'field_name' => 'city', 'role' => 'city', 'is_system' => 0, 'registration' => 1, 'billing' => 1,
                'shipping' => 2, 'unique' => 0, 'ordering' => 6, 'created_by' => 0, 'state' => 1,
            ],
            'name' => 'City',
            'column' => 'varchar(100) DEFAULT NULL',
        ],
        'postcode' => [
            'row' => [
                'group_id' => 0, 'type' => 'text',
                'params' => '{"filter":"string","maxlength":"20","validation":"","sql_type":"varchar(20)"}',
                'field_name' => 'postcode', 'role' => 'postcode', 'is_system' => 0, 'registration' => 1, 'billing' => 1,
                'shipping' => 2, 'unique' => 0, 'ordering' => 7, 'created_by' => 0, 'state' => 1,
            ],
            'name' => 'Postcode',
            'column' => 'varchar(20) DEFAULT NULL',
        ],
    ];

    /**
     * The #__alfa_user_info columns of a new shop, in the table's order: a column added goes after the last of those
     * before it that the table has.
     *
     * @since  3.0.0
     */
    private const COLUMN_ORDER = ['id', 'id_user', 'name', 'email', 'phone', 'country', 'address', 'city', 'postcode'];

    /**
     * Add each field of {@see self::FIELDS} the shop lacks.
     *
     * @param DatabaseInterface $db The connection.
     *
     * @return array{added: list<string>, failed: array<string, string>} The roles added, in the form's order; per role
     *                                                                   that could not be added, why.
     *
     * @throws RuntimeException When the fields or the columns the shop has cannot be read: nothing is added then.
     *
     * @since  3.0.0
     */
    public static function addMissing(DatabaseInterface $db): array
    {
        $taken = [];

        foreach ($db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['field_name', 'role']))
                ->from($db->quoteName('#__alfa_form_fields')),
        )->loadObjectList() ?: [] as $field) {
            $taken[strtolower((string) $field->field_name)] = true;

            if ((string) ($field->role ?? '') !== '') {
                $taken[strtolower((string) $field->role)] = true;
            }
        }

        $columns = array_change_key_case($db->getTableColumns('#__alfa_user_info', true));
        $named = \in_array($db->replacePrefix('#__alfa_form_fields_en_gb'), $db->getTableList(), true);
        $result = ['added' => [], 'failed' => []];

        foreach (self::FIELDS as $role => $field) {
            if (isset($taken[$role]) || isset($columns[$role])) {
                continue;
            }

            try {
                self::add(db: $db, role: $role, field: $field, after: self::after(role: $role, columns: $columns), named: $named);
                $columns[$role] = $field['column'];
                $result['added'][] = $role;
            } catch (Throwable $e) {
                $result['failed'][$role] = ErrorText::of($e);
            }
        }

        return $result;
    }

    /**
     * The column a new column goes after: the last column of a new shop's table before it that the table has.
     *
     * @param string $role The field's role, its column's name.
     * @param array<string, mixed> $columns The table's columns, by lowercase name.
     *
     * @since  3.0.0
     */
    private static function after(string $role, array $columns): ?string
    {
        $before = \array_slice(self::COLUMN_ORDER, 0, (int) array_search($role, self::COLUMN_ORDER, true));

        foreach (array_reverse($before) as $column) {
            if (isset($columns[$column])) {
                return $column;
            }
        }

        return null;
    }

    /**
     * Add one field: its column, then its row and its en-GB name in one transaction; a row that cannot be written takes
     * the new column away again.
     *
     * @param DatabaseInterface $db The connection.
     * @param string $role The field's role.
     * @param array{row: array<string, int|string>, name: string, column: string} $field Its entry in {@see self::FIELDS}.
     * @param string|null $after The column it goes after; null for the end of the table.
     * @param bool $named Whether the shop has the en-GB language table of the fields.
     *
     * @throws Throwable What stopped it; the shop is then as it was for this field.
     *
     * @since  3.0.0
     */
    private static function add(DatabaseInterface $db, string $role, array $field, ?string $after, bool $named): void
    {
        $db->setQuery(
            'ALTER TABLE ' . $db->quoteName('#__alfa_user_info') . ' ADD COLUMN ' . $db->quoteName($role) . ' ' . $field['column']
            . ($after === null ? '' : ' AFTER ' . $db->quoteName($after)),
        )->execute();

        $driver = TransactionState::driver(db: $db);
        $driver->transactionStart(true);

        try {
            $row = (object) $field['row'];
            $db->insertObject('#__alfa_form_fields', $row, 'id');

            if ($named) {
                $name = (object) ['id_formfield' => (int) $row->id, 'name' => $field['name'], 'field_label' => $field['name'], 'field_description' => null];
                $db->insertObject('#__alfa_form_fields_en_gb', $name);
            }

            TransactionState::commitLevel(db: $driver);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $driver, failure: $e);

            try {
                $db->setQuery('ALTER TABLE ' . $db->quoteName('#__alfa_user_info') . ' DROP COLUMN ' . $db->quoteName($role))->execute();
            } catch (Throwable $drop) {
                throw new RuntimeException(ErrorText::of($e) . ' The empty column ' . $role . ' it was given stays: ' . ErrorText::of($drop), 0, $e);
            }

            throw $e;
        }
    }
}
