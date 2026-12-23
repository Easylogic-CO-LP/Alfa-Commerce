<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Service\ShowOn\SubmitAuthority;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * Helper for #__alfa_user_info operations.
 *
 * Shared by OrderPlacement (cart checkout) and PlgSystemAlfasync
 * (registration) so that field normalization and persistence logic
 * live in one place.
 *
 * @since  1.0.1
 */
class UserInfoHelper
{
    /**
     * The checkout-field form backing ONE saved-info row in the backend.
     *
     * Built here rather than inline at each call site so the screen that RENDERS
     * the row and the controller that SAVES it are guaranteed to agree on the
     * field set: a validator working from a different form than the one shown is
     * how required/ShowOn rules silently stop matching.
     *
     * @param array|null $data Data to seed the injected fields with.
     *
     * @return Form The form, control name `uinfo`, fields under FIELDS_KEY.
     *
     * @since  2.0.0
     */
    public static function adminForm(?array $data = null, int $userId = 0): Form
    {
        $form = new Form('com_alfa.admin_userinfo', ['control' => 'uinfo']);

        // A saved row is role-neutral: it can serve as a delivery OR an invoice
        // address, so the backend edits it against every cart field, not one
        // role's subset. Built for the row's OWNER, not the administrator: the
        // identity rules (a member's email is the account's) and the per-user
        // field visibility are the customer's.
        FieldsHelper::prepareForm('cart.form', $form, $data, 'userinfo', userId: $userId);

        return $form;
    }

    /**
     * Normalizes field values for storage in #__alfa_user_info.
     *
     * Arrays and objects are JSON-encoded; scalar values pass through. A value
     * the ACCOUNT owns for a member (the email: RoleRegistry::accountOwned)
     * is never written to a record: it would be a copy that goes stale and is
     * read as truth.
     *
     * @param array $data Raw field values keyed by field_name.
     * @param int $userId The record's owner (0 = guest, everything is stored).
     *
     * @return array Normalized field values.
     *
     * @since   1.0.1
     */
    public static function normalizeFieldValues(array $data, int $userId = 0): array
    {
        // Whitelist: only real #__alfa_user_info columns may be written
        // (never id / id_user, and never an arbitrary posted key); the
        // rows are populated from user input, so mass-assignment is closed
        // here at the single write funnel.
        $columns = self::writableColumns();

        foreach ($data as $key => $value) {
            if (!isset($columns[$key])) {
                unset($data[$key]);
                continue;
            }

            if (is_array($value) || is_object($value)) {
                $data[$key] = json_encode($value);
            }
        }

        if ($userId > 0) {
            foreach (RoleRegistry::roles() as $role) {
                $column = RoleRegistry::column($role);

                if ($column !== null && RoleRegistry::accountOwned($role, $userId)) {
                    unset($data[$column]);
                }
            }
        }

        return $data;
    }

    /**
     * The writable columns of #__alfa_user_info (everything except the
     * identity columns), memoised for the request.
     *
     * @return array<string, string> Column name => its type, as the database names it.
     *
     * @since  2.0.0
     */
    private static function writableColumns(): array
    {
        static $columns = null;

        if ($columns !== null) {
            return $columns;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $columns = [];

        foreach ($db->getTableColumns('#__alfa_user_info') as $name => $type) {
            if ($name !== 'id' && $name !== 'id_user') {
                $columns[$name] = (string) $type;
            }
        }

        return $columns;
    }

    /**
     * Whether a stored value and a submitted one are the same value of their column.
     *
     * Both are read as texts with their edges trimmed, and no value is the empty text. In a number column two numbers
     * are compared as numbers, because the database hands a decimal back in its own form (12.5 as 12.50000). In every
     * other column the two texts must be the same letter for letter: a postcode 01234 is not 1234, and a phone
     * +302101234567 is not 302101234567.
     *
     * @param string $column The column of #__alfa_user_info.
     * @param mixed $stored The value the row holds.
     * @param mixed $submitted The value sent.
     *
     * @return bool True when the row already says the value sent.
     *
     * @since  3.0.1
     */
    private static function sameValue(string $column, mixed $stored, mixed $submitted): bool
    {
        $stored = trim((string) ($stored ?? ''));
        $submitted = trim((string) ($submitted ?? ''));

        if ($stored === $submitted) {
            return true;
        }

        // Two numbers of a number column: PHP compares two numeric texts as numbers (whole ones exactly).
        return is_numeric($stored)
            && is_numeric($submitted)
            && preg_match('/^(tinyint|smallint|mediumint|int|bigint|decimal|numeric|float|double)/i', self::writableColumns()[$column] ?? '') === 1
            && $stored == $submitted;
    }

    /**
     * Whether a stored row says exactly the values given: every column of the row but its identity, and every value
     * given ({@see sameValue()}). A column the values leave out counts as no value.
     *
     * @param object $row A row of #__alfa_user_info.
     * @param array $data The values, as normalizeFieldValues() leaves them.
     *
     * @return bool True when writing the values would change nothing of the row.
     *
     * @since  3.0.1
     */
    private static function says(object $row, array $data): bool
    {
        $columns = array_diff(array_keys(get_object_vars($row)), ['id', 'id_user']);

        foreach (array_unique(array_merge($columns, array_keys($data))) as $key) {
            if (!self::sameValue(column: (string) $key, stored: $row->$key ?? null, submitted: $data[$key] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Checkout write path: reuse, complete, or insert; never edit.
     *
     * Dedup first (identical row -> reuse). Then COMPLETION: when the data
     * agrees with every non-empty column of exactly one saved row and only
     * fills columns that were empty, that row is completed in place: a
     * field may enter the form later (shown conditionally, added by the
     * merchant) without forking the customer's identity. Any conflict with
     * a stored value, or an ambiguous match, means different details: a
     * NEW row. Content-driven on purpose: no posted ids are trusted.
     *
     * @param int $userId The owning user id (guests always insert).
     * @param array $data Submitted field values.
     *
     * @return int The reused, completed or created row id.
     *
     * @since  2.0.0
     */
    public static function insertOrComplete(int $userId, array $data): int
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $data = self::normalizeFieldValues($data, $userId);

        if ($userId <= 0) {
            $row = (object) $data;
            $row->id_user = 0;
            $db->insertObject('#__alfa_user_info', $row, 'id');

            return (int) $row->id;
        }

        $candidate = null;
        $candidateFills = [];

        foreach (self::getRowsByUser(userId: $userId) as $row) {
            $conflict = false;
            $fills = [];

            foreach ($data as $key => $value) {
                $stored = isset($row->$key) ? trim((string) $row->$key) : '';

                if (self::sameValue(column: (string) $key, stored: $stored, submitted: $value)) {
                    continue;
                }

                if ($stored !== '') { // changed or cleared a recorded value
                    $conflict = true;
                    break;
                }

                $fills[$key] = $value;
            }

            if ($conflict) {
                continue;
            }

            if (empty($fills)) {
                return (int) $row->id; // identical -> reuse
            }

            // A row an order already points at is history: completing its
            // blanks would rewrite what that order's documents show (a phone
            // never given for it). Identical -> reuse still applies; a
            // completion lands on a NEW row instead.
            if (self::isUsedInOrders(id: (int) $row->id)) {
                continue;
            }

            if ($candidate !== null) {
                $candidate = null; // ambiguous -> different details, new row
                break;
            }

            $candidate = $row;
            $candidateFills = $fills;
        }

        if ($candidate !== null) {
            $update = (object) $candidateFills; // only the filled blanks
            $update->id = (int) $candidate->id;
            $db->updateObject('#__alfa_user_info', $update, 'id');

            return (int) $candidate->id;
        }

        $row = (object) $data;
        $row->id_user = $userId;
        $db->insertObject('#__alfa_user_info', $row, 'id');

        return (int) $row->id;
    }

    /**
     * A saved-info row as staff send it, validated against the same form the customer screen's User Info tab renders:
     * the tab's save and the REST API's addresses run it.
     *
     * The form is built for the row's OWNER (the identity rules and per-user visibility are the customer's, not the
     * admin's), and runs the identical authority as the storefront: fields a rule hides are pruned (so a hidden field
     * cannot be demanded, nor smuggled in), and what remains is the FILTERED result.
     *
     * @param int $userId The owner's Joomla user id.
     * @param array $posted The row as the tab posts it (uinfo): its fields under FieldsHelper::FIELDS_KEY.
     * @param array $errors Filled with the validation messages, if any.
     * @param string[] $laidBack The fields nobody sent, taken from the stored address: they stay as it holds them, the
     *                           others are filtered ({@see StoredValues}).
     *
     * @return array The filtered field values; empty when validation failed.
     *
     * @since  3.0.0
     */
    public static function adminValues(int $userId, array $posted, array &$errors, array $laidBack = []): array
    {
        $form = self::adminForm(userId: $userId);
        $posted[FieldsHelper::FIELDS_KEY] = SubmitAuthority::prune(
            form: $form,
            fields: FieldsHelper::getFields('cart.form', null, $userId),
            values: (array) ($posted[FieldsHelper::FIELDS_KEY] ?? []),
            group: FieldsHelper::FIELDS_KEY,
        );

        if (!$form->validate($posted)) {
            foreach ($form->getErrors() as $error) {
                $errors[] = $error instanceof Throwable ? ErrorText::of($error) : (string) $error;
            }

            return [];
        }

        $filtered = StoredValues::putBack(
            form:     $form,
            valid:    (array) $form->filter($posted),
            stored:   $posted,
            laidBack: array_map(static fn (string $name): string => FieldsHelper::FIELDS_KEY . '.' . $name, $laidBack),
        );

        return (array) ($filtered[FieldsHelper::FIELDS_KEY] ?? []);
    }

    /**
     * Returns the #__alfa_user_info.id to reference for the given field values.
     *
     * Decision order (logged-in users):
     *   1. An identical row already exists -> reuse it (no write).
     *   2. The caller EXPLICITLY named an owned row ($existingId, the
     *      User Info edit screen) and it is not frozen by an order ->
     *      UPDATE it (partial/merge: absent columns are preserved).
     *      Nothing is ever updated implicitly.
     *   3. Otherwise -> INSERT a new row: anything different from the saved
     *      rows is NEW info (registration created the first row; every new
     *      combination at checkout becomes another one). Rows referenced by
     *      orders are never touched; history stays exact.
     *
     * A guest's details (id_user = 0) belong to no account, so only the caller can say which row they are. The row
     * it names ($existingId, a guest's own) is the answer when it says exactly these values already, and nothing is
     * written: an order saved with its details untouched keeps its record. Anything else is a NEW row; a guest's row is
     * never written over.
     *
     * @param int $userId Owner id (0 for guests).
     * @param array $data Raw field values keyed by field_name.
     * @param int|null $existingId The row the values were entered for: an account's own row to edit, or the guest's
     *                             row an order holds.
     *
     * @return int The id to reference (e.g. as id_address_delivery).
     *
     * @since   1.0.1
     */
    public static function insertData(int $userId, array $data, ?int $existingId = null): int
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $data = self::normalizeFieldValues($data, $userId);

        // A guest's details: the named row when it says exactly this, else a fresh row.
        if ($userId <= 0) {
            $named = self::getRowById(id: (int) $existingId);

            if ($named !== null && (int) $named->id_user === 0 && self::says(row: $named, data: $data)) {
                return (int) $named->id;
            }

            $row = (object) $data;
            $row->id_user = 0;
            $db->insertObject('#__alfa_user_info', $row, 'id');

            return (int) $row->id;
        }

        // 1) Content dedup: identical row already saved -> reuse it.
        foreach (self::getRowsByUser(userId: $userId) as $row) {
            if (self::says(row: $row, data: $data)) {
                return (int) $row->id;
            }
        }

        // 2) Explicit edit intent only: the caller picked a row (saved-info
        //    dropdown) and it is not frozen by an order -> merge into it.
        //    No implicit free-row updates; unpicked different data is NEW.
        $target = $existingId;

        if (
            $target
            && self::getRow(userId: $userId, id: (int) $target) !== null
            && !self::isUsedInOrders(id: (int) $target)
        ) {
            $row = (object) $data; // partial -> only submitted columns are touched
            $row->id = (int) $target;
            $db->updateObject('#__alfa_user_info', $row, 'id');

            return (int) $target;
        }

        // 3) Anything different becomes a NEW row; history stays exact.
        $row = (object) $data;
        $row->id_user = $userId;
        $db->insertObject('#__alfa_user_info', $row, 'id');

        return (int) $row->id;
    }

    /**
     * All saved rows for a user (the "my info" list), newest first.
     * Guest rows (id_user = 0) are excluded.
     *
     * @param int $userId Joomla user id.
     *
     * @return object[]
     *
     * @since 1.0.1
     */
    public static function getRowsByUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__alfa_user_info'))
            ->where($db->quoteName('id_user') . ' = :userId')
            ->bind(':userId', $userId, ParameterType::INTEGER)
            ->order($db->quoteName('id') . ' DESC');

        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * One address row by id alone, whoever it belongs to.
     *
     * The cart points at its addresses by id, and a guest's cart points at
     * rows no user owns; the pointer is the authority, not the account.
     *
     * @param int $id The row.
     *
     * @since  2.0.0
     */
    public static function getRowById(int $id): ?object
    {
        if ($id <= 0) {
            return null;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__alfa_user_info'))
            ->where($db->quoteName('id') . ' = :id')
            ->order($db->quoteName('id') . ' DESC')
            ->bind(':id', $id, ParameterType::INTEGER)
            ->setLimit(1);

        return $db->setQuery($query)->loadObject() ?: null;
    }

    /**
     * Loads a single row, scoped to its owner (null when not found / not owned).
     *
     * @param int $id Row id.
     *
     *
     * @since   1.0.1
     */
    public static function getRow(int $userId, int $id): ?object
    {
        if ($userId <= 0 || $id <= 0) {
            return null;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__alfa_user_info'))
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('id_user') . ' = :uid')
            ->bind(':id', $id, ParameterType::INTEGER)
            ->bind(':uid', $userId, ParameterType::INTEGER);

        $db->setQuery($query);

        return $db->loadObject() ?: null;
    }

    /**
     * True when a row is referenced by any order (delivery or invoice address):
     * such a row must never be edited in place or deleted, to protect history.
     *
     * @param int $id Row id.
     *
     *
     * @since   1.0.1
     */
    public static function isUsedInOrders(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__alfa_orders'))
            ->where('(' . $db->quoteName('id_address_delivery') . ' = :a OR ' . $db->quoteName('id_address_invoice') . ' = :b)')
            ->bind(':a', $id, ParameterType::INTEGER)
            ->bind(':b', $id, ParameterType::INTEGER);
        $db->setQuery($query);

        return (int) $db->loadResult() > 0;
    }

    /**
     * Deletes a user's row, but only when it is owned by them and not referenced
     * by any order.
     *
     * @param int $userId Owner id.
     * @param int $id Row id.
     *
     * @return bool True when a row was deleted.
     *
     * @since   1.0.1
     */
    public static function deleteRow(int $userId, int $id): bool
    {
        if (self::getRow($userId, $id) === null || self::isUsedInOrders($id)) {
            return false;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->delete($db->quoteName('#__alfa_user_info'))
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('id_user') . ' = :uid')
            ->bind(':id', $id, ParameterType::INTEGER)
            ->bind(':uid', $userId, ParameterType::INTEGER);

        $db->setQuery($query);
        $db->execute();

        return true;
    }

    /**
     * Builds a short human-readable label for a user info row using the
     * currently active cart fields. Only fields that are published and
     * visible to the current user are considered; removed or hidden fields
     * are ignored even if the row still has that column.
     *
     * The recipient's name comes first when the row has one, then the first
     * non-empty address values, 3 parts in all ("Maria P., Ermou 5, Athens").
     * Falls back to "#id" if no active fields have a value in the row.
     *
     * @param object $row A row from #__alfa_user_info.
     *
     *
     * @since   1.0.1
     */
    public static function label(object $row): string
    {
        $fields = FieldsHelper::getFields('cart.form');
        $nameColumn = RoleRegistry::column(RoleRegistry::NAME);

        $parts = [];

        if ($nameColumn !== null && trim((string) ($row->$nameColumn ?? '')) !== '') {
            $parts[] = trim((string) $row->$nameColumn);
        }

        foreach ($fields as $field) {
            $key = $field->field_name;
            if ($key === $nameColumn || !isset($row->$key) || trim((string) $row->$key) === '') {
                continue;
            }
            $parts[] = trim((string) $row->$key);
            if (count($parts) >= 3) {
                break;
            }
        }

        return $parts ? implode(', ', $parts) : '#' . $row->id;
    }
}
