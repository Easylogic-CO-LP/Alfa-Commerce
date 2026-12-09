<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Closure;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * The one rule of the administrator's record pickers: which records a picker lists, which it offers as a new choice, and
 * the words it puts after a record that is not plainly published. Every picker of a record that has a state calls it:
 * the categories (the main one included), the manufacturers, the shipping methods, the labels, the page section a
 * product's section replaces and the products a product links to, on the product form and wherever else they are
 * picked.
 *
 * A record is published, or marked with its reason ({@see self::stateReason()}):
 *
 *   - published and within its publishing dates: listed plainly;
 *   - unpublished, or outside its publishing dates (not begun, or ended): always listed and offered, marked, so a product
 *     is prepared before the record is shown in the shop;
 *   - archived or in the trash: listed only while the record being edited holds it, marked, so a save keeps it and the
 *     operator may take it off; never offered as a new choice ({@see self::offered()}, {@see self::refusedNew()});
 *   - a page section that does not apply to the product's categories: listed, marked, and not offered as a new choice;
 *     a product that holds it keeps it.
 *
 * The same words everywhere ({@see self::words()}), after the record's name: "Shoes (Archived)".
 *
 * CATEGORIES weigh their parents too ({@see self::categoryReason()}): a category inside an archived or trashed category
 * is not offered either, and says so. The pickers list the available categories and the held ones; every save refuses a
 * NEW assignment of a category that is not available, and never drops or refuses one the record already holds.
 *
 * The storefront has its own narrowing (published records the visitor may see) and does not use this.
 *
 * PLACES follow the market rule: a place is offered only when it and every parent place are published; a place
 * a record already holds is kept, shown and marked, its words saying the state it or a parent is in ("Greece
 * (unpublished)"). The place pickers of the administrator (PlacesField: payment and shipping methods, carrier zones,
 * the country field's settings, the discount and tax forms; the prices editor) read it through placeReason() and
 * placeLabel(), over the chains PlaceTree reads for the places they hold.
 *
 * @since  2.3.0
 */
final class RecordPickerPolicy
{
    /**
     * The own states a new choice may take; the parent categories decide too (categoryReason()).
     *
     * @var int[]
     *
     * @since  2.3.0
     */
    public const OFFERED_STATES = [1, 0];

    /**
     * Why a record is marked: its own state, its publishing dates, the state of one of its parent categories, or, for
     * a page section, the product's categories.
     *
     * @since  2.3.0
     */
    public const UNPUBLISHED = 'unpublished';

    /** @since  2.3.0 */
    public const ARCHIVED = 'archived';

    /** @since  2.3.0 */
    public const TRASHED = 'trashed';

    /** @since  2.3.0 */
    public const NOT_STARTED = 'not_started';

    /** @since  2.3.0 */
    public const ENDED = 'ended';

    /** @since  2.3.0 */
    public const NOT_APPLYING = 'not_applying';

    /** @since  2.3.0 */
    public const PARENT_ARCHIVED = 'parent_archived';

    /** @since  2.3.0 */
    public const PARENT_TRASHED = 'parent_trashed';

    /** @since  2.3.0 */
    public const MISSING = 'missing';

    /**
     * The language key of the words put after a marked record, by reason.
     *
     * @var array<string, string>
     *
     * @since  2.3.0
     */
    private const MARKS = [
        self::UNPUBLISHED => 'COM_ALFA_PICKER_MARK_UNPUBLISHED',
        self::ARCHIVED => 'COM_ALFA_PICKER_MARK_ARCHIVED',
        self::TRASHED => 'COM_ALFA_PICKER_MARK_TRASHED',
        self::NOT_STARTED => 'COM_ALFA_PICKER_MARK_NOT_STARTED',
        self::ENDED => 'COM_ALFA_PICKER_MARK_ENDED',
        self::NOT_APPLYING => 'COM_ALFA_PICKER_MARK_NOT_APPLYING',
        self::PARENT_ARCHIVED => 'COM_ALFA_CATEGORY_MARK_PARENT_ARCHIVED',
        self::PARENT_TRASHED => 'COM_ALFA_CATEGORY_MARK_PARENT_TRASHED',
        self::MISSING => 'COM_ALFA_PICKER_MARK_MISSING',
    ];

    /**
     * The reasons a picker lists and offers as a new choice.
     *
     * @var list<string|null>
     *
     * @since  2.3.0
     */
    private const OFFERED = [null, self::UNPUBLISHED, self::NOT_STARTED, self::ENDED];

    /**
     * The language key of the words put after a marked place, by reason.
     *
     * @var array<string, string>
     *
     * @since  2.3.0
     */
    private const PLACE_MARKS = [
        self::UNPUBLISHED => 'COM_ALFA_PLACE_MARK_UNPUBLISHED',
        self::TRASHED => 'COM_ALFA_PLACE_MARK_TRASHED',
        // A place deleted while a record (a price row) still names it.
        self::MISSING => 'COM_ALFA_PLACE_MARK_DELETED',
    ];

    /**
     * Why a record is marked from its own state and publishing dates, or null when it is published within them: in the
     * trash, archived, unpublished (any other state), then not begun (a start after the moment) or ended (an end before
     * it). A date left empty, or the zero date of a row written by hand, bounds nothing.
     *
     * @param int $state The record's state: 1 published, 0 unpublished, 2 archived, -2 trashed.
     * @param mixed $publishUp Its start (UTC `Y-m-d H:i:s`), or null for a record without dates.
     * @param mixed $publishDown Its end (UTC), or null.
     * @param string|null $now The moment (UTC); the catalogue's clock when omitted.
     *
     * @return string|null One of the reason constants, or null.
     *
     * @since  2.3.0
     */
    public static function stateReason(int $state, mixed $publishUp = null, mixed $publishDown = null, ?string $now = null): ?string
    {
        if ($state !== 1) {
            return match ($state) {
                -2 => self::TRASHED,
                2 => self::ARCHIVED,
                default => self::UNPUBLISHED,
            };
        }

        $up = self::moment($publishUp);
        $down = self::moment($publishDown);

        if ($up === null && $down === null) {
            return null;
        }

        $now ??= ActiveDateCondition::now();

        if ($up !== null && $up > $now) {
            return self::NOT_STARTED;
        }

        return $down !== null && $down < $now ? self::ENDED : null;
    }

    /**
     * Whether a new choice may take a record with this reason: published, unpublished, or outside its dates.
     *
     * @param string|null $reason The record's reason.
     *
     * @return bool True when it is available.
     *
     * @since  2.3.0
     */
    public static function offered(?string $reason): bool
    {
        return \in_array($reason, self::OFFERED, true);
    }

    /**
     * Whether a picker lists a record: offered, held by the record being edited, or a page section that does not apply
     * to the product's categories, listed so the operator sees why it cannot be chosen.
     *
     * @param string|null $reason The record's reason.
     * @param bool $held Whether the record being edited already holds it.
     *
     * @return bool True when it is listed.
     *
     * @since  2.3.0
     */
    public static function lists(?string $reason, bool $held): bool
    {
        return $held || self::offered($reason) || $reason === self::NOT_APPLYING;
    }

    /**
     * Whether a picker lets the operator choose a record it lists: one it offers, or one the record being edited holds,
     * which a save keeps. A listed record that may not be chosen is drawn disabled.
     *
     * @param string|null $reason The record's reason.
     * @param bool $held Whether the record being edited already holds it.
     *
     * @return bool True when it may be chosen.
     *
     * @since  2.3.0
     */
    public static function choosable(?string $reason, bool $held): bool
    {
        return $held || self::offered($reason);
    }

    /**
     * The words of a reason, in the administrator's language; '' for a record that is not marked.
     *
     * @param string|null $reason The record's reason.
     *
     * @return string The words.
     *
     * @since  2.3.0
     */
    public static function words(?string $reason): string
    {
        if ($reason === null || !isset(self::MARKS[$reason])) {
            return '';
        }

        // A picker is also drawn on other components' screens (a module's or a plugin's settings).
        Factory::getApplication()->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);

        return Text::_(self::MARKS[$reason]);
    }

    /**
     * The text a picker shows for a record: its text, then its reason in words when it has one.
     *
     * @param string $text The record's name, path or indented name.
     * @param string|null $reason The record's reason.
     *
     * @return string The text to show.
     *
     * @since  2.3.0
     */
    public static function label(string $text, ?string $reason): string
    {
        $words = self::words($reason);

        return $words === '' ? $text : $text . ' (' . $words . ')';
    }

    /**
     * The records a save would newly choose that are not available: the posted ones the record does not hold yet, each
     * with its reason when that reason is not offered.
     *
     * @param array $posted The ids the save asks for.
     * @param array $stored The ids the record holds now (none for a new record).
     * @param Closure(int): ?string $reasonOf The reason of a record by its id.
     *
     * @return array<int, string> Id => reason, in the posted order; empty when the save may go on.
     *
     * @since  2.3.0
     */
    public static function refusedNew(array $posted, array $stored, Closure $reasonOf): array
    {
        $held = array_fill_keys(array_map('intval', $stored), true);
        $refused = [];

        foreach (array_unique(array_map('intval', $posted)) as $id) {
            if ($id <= 0 || isset($held[$id])) {
                continue;
            }

            $reason = $reasonOf($id);

            if (!self::offered($reason)) {
                $refused[$id] = (string) $reason;
            }
        }

        return $refused;
    }

    /**
     * The reasons of the records of a table by their own state (and their publishing dates where the table has them):
     * by id, the ones that exist; null for one published within its dates.
     *
     * @param DatabaseInterface $db The database.
     * @param string $table The records' table (#__alfa_labels, ...).
     * @param array $ids The records.
     * @param bool $dated Whether the table has publish_up and publish_down.
     *
     * @return array<int, string|null>
     *
     * @since  2.3.0
     */
    public static function reasonsOf(DatabaseInterface $db, string $table, array $ids, bool $dated = false): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName($dated ? ['id', 'state', 'publish_up', 'publish_down'] : ['id', 'state']))
                ->from($db->quoteName($table))
                ->whereIn($db->quoteName('id'), $ids),
        )->loadObjectList() ?: [];
        $now = ActiveDateCondition::now();
        $reasons = [];

        foreach ($rows as $row) {
            $reasons[(int) $row->id] = self::stateReason(
                state: (int) $row->state,
                publishUp: $row->publish_up ?? null,
                publishDown: $row->publish_down ?? null,
                now: $now,
            );
        }

        return $reasons;
    }

    /**
     * The sentence refusing a save that would newly choose records the picker does not offer, naming each with its
     * reason.
     *
     * @param string $field The field's label, in words.
     * @param array<int, string> $refused Id => reason (refusedNew()).
     * @param array<int, string> $names Id => name; a record without one is named by its number.
     *
     * @return string The message.
     *
     * @since  2.3.0
     */
    public static function refusalOf(string $field, array $refused, array $names): string
    {
        $listed = [];

        foreach ($refused as $id => $reason) {
            $listed[] = self::label(text: $names[$id] ?? '#' . $id, reason: $reason);
        }

        return Text::sprintf('COM_ALFA_PICKER_NEW_REFUSED', $field, implode(', ', $listed));
    }

    /**
     * Every category's parent and state, the tree the categories' rule reads.
     *
     * @param DatabaseInterface|null $db The database; the application's when absent.
     *
     * @return array<int, array{parent: int, state: int}>
     *
     * @since  2.3.0
     */
    public static function categoryTree(?DatabaseInterface $db = null): array
    {
        $db ??= Factory::getContainer()->get('DatabaseDriver');
        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'parent_id', 'state']))
                ->from($db->quoteName('#__alfa_categories')),
        )->loadAssocList() ?: [];

        return self::categoryTreeOf(rows: $rows);
    }

    /**
     * The tree of category rows a caller already holds (id, parent_id, state, as arrays or objects).
     *
     * @param iterable $rows The category rows.
     *
     * @return array<int, array{parent: int, state: int}>
     *
     * @since  2.3.0
     */
    public static function categoryTreeOf(iterable $rows): array
    {
        $tree = [];

        foreach ($rows as $row) {
            $row = (array) $row;
            $tree[(int) $row['id']] = ['parent' => (int) ($row['parent_id'] ?? 0), 'state' => (int) ($row['state'] ?? 1)];
        }

        return $tree;
    }

    /**
     * Why a category is marked, or null when it is published and none of its parent categories is archived or
     * trashed. Its own archived or trashed state comes first; then a trashed parent at any level, then an archived
     * one; then its own unpublished state.
     *
     * @param int $id The category.
     * @param array<int, array{parent: int, state: int}> $tree The tree (categoryTree()).
     *
     * @return string|null One of the reason constants, or null.
     *
     * @since  2.3.0
     */
    public static function categoryReason(int $id, array $tree): ?string
    {
        if (!isset($tree[$id])) {
            return self::MISSING;
        }

        $state = $tree[$id]['state'];

        if ($state === -2 || $state === 2) {
            return self::stateReason(state: $state);
        }

        $archivedAbove = false;
        $seen = [$id => true];
        $node = $tree[$id]['parent'];

        while ($node > 0 && isset($tree[$node]) && !isset($seen[$node])) {
            $seen[$node] = true;

            if ($tree[$node]['state'] === -2) {
                return self::PARENT_TRASHED;
            }

            $archivedAbove = $archivedAbove || $tree[$node]['state'] === 2;
            $node = $tree[$node]['parent'];
        }

        if ($archivedAbove) {
            return self::PARENT_ARCHIVED;
        }

        return $state === 0 ? self::UNPUBLISHED : null;
    }

    /**
     * Why a place is marked, or null when it and every parent place are published: trashed when it or a parent place
     * is in the trash, else unpublished when it or a parent place is not published.
     *
     * @param int $id The place.
     * @param array<int, array{parent: int, state: int}> $tree The tree (PlaceTree::tree() or categoryTreeOf()).
     *
     * @return string|null self::TRASHED, self::UNPUBLISHED, self::MISSING, or null.
     *
     * @since  2.3.0
     */
    public static function placeReason(int $id, array $tree): ?string
    {
        if (!isset($tree[$id])) {
            return self::MISSING;
        }

        $unpublished = false;
        $seen = [];
        $node = $id;

        while ($node > 0 && isset($tree[$node]) && !isset($seen[$node])) {
            $seen[$node] = true;

            if ($tree[$node]['state'] === -2) {
                return self::TRASHED;
            }

            $unpublished = $unpublished || $tree[$node]['state'] !== 1;
            $node = $tree[$node]['parent'];
        }

        return $unpublished ? self::UNPUBLISHED : null;
    }

    /**
     * The text a picker shows for a place: its text, then its state in words when it is not offered.
     *
     * @param string $text The place's name or indented name.
     * @param string|null $reason The place's reason (placeReason()).
     *
     * @return string The text to show.
     *
     * @since  2.3.0
     */
    public static function placeLabel(string $text, ?string $reason): string
    {
        if ($reason === null || !isset(self::PLACE_MARKS[$reason])) {
            return $text;
        }

        // A picker is also drawn on other extensions' screens (a plugin's settings).
        Factory::getApplication()->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);

        return $text . ' (' . Text::_(self::PLACE_MARKS[$reason]) . ')';
    }

    /**
     * The options a picker offers for a new choice of category: each candidate that is available (offered()), its text
     * followed by its reason in words (label()), in the candidates' order. Without candidates, every category whose own
     * state may be offered is read, named in the active language: the list of the Items list's batch dialog.
     *
     * @param array<int, array{value: string, text: string}>|null $candidates The categories, as value (id) and text.
     * @param DatabaseInterface|null $db The database; the application's when absent.
     *
     * @return array<int, array{value: string, text: string}> The options.
     *
     * @since  2.3.0
     */
    public static function offeredCategories(?array $candidates = null, ?DatabaseInterface $db = null): array
    {
        $db ??= Factory::getContainer()->get('DatabaseDriver');

        if ($candidates === null) {
            $query = $db->getQuery(true)
                ->select($db->quoteName(['a.id', 'a.state']))
                ->from($db->quoteName('#__alfa_categories', 'a'))
                ->whereIn($db->quoteName('a.state'), self::OFFERED_STATES);

            // The name in the active language; translatable columns live in the per-language tables.
            MultilingualHelper::addMultilingualJoinToQuery(
                query:             $query,
                mainAlias:         'a',
                mainPrimaryColumn: 'id',
                langTableBase:     '#__alfa_categories',
                langPrimaryColumn: 'id_category',
                fields:            ['name'],
            );

            $candidates = array_map(
                static fn (array $category): array => ['value' => (string) $category['id'], 'text' => (string) $category['name']],
                $db->setQuery($query)->loadAssocList() ?: [],
            );
        }

        $tree = self::categoryTree(db: $db);
        $options = [];

        foreach ($candidates as $candidate) {
            $reason = self::categoryReason(id: (int) $candidate['value'], tree: $tree);

            // A category inside an archived or trashed category is not available either.
            if (self::offered($reason)) {
                $options[] = ['value' => $candidate['value'], 'text' => self::label(text: $candidate['text'], reason: $reason)];
            }
        }

        return $options;
    }

    /**
     * The categories a save would newly assign that are not available: the posted ones the record does not hold yet.
     *
     * @param array $posted The category ids the save asks for.
     * @param array $stored The category ids the record holds now (none for a new record).
     * @param array<int, array{parent: int, state: int}>|null $tree The tree; read when absent.
     *
     * @return array<int, string> Category id => reason, in the posted order; empty when the save may go on.
     *
     * @since  2.3.0
     */
    public static function refusedNewCategories(array $posted, array $stored, ?array $tree = null): array
    {
        return self::refusedNew(
            posted: $posted,
            stored: $stored,
            reasonOf: static function (int $id) use (&$tree): ?string {
                $tree ??= self::categoryTree();

                return self::categoryReason(id: $id, tree: $tree);
            },
        );
    }

    /**
     * The refusal of a save that would newly give a record an unavailable category, or null when it may go on. The
     * record's held categories are read from its junction table.
     *
     * @param int $recordId The record (0 for a new one).
     * @param array $posted The category ids the save asks for.
     * @param string $table The junction table (#__alfa_payment_categories, ...).
     * @param string $recordColumn The junction table's record column (payment_id, ...).
     * @param array $alsoHeld Further category ids the record holds elsewhere (a product's default category).
     *
     * @return string|null The message, or null.
     *
     * @since  2.3.0
     */
    public static function categoryRefusalForSave(int $recordId, array $posted, string $table, string $recordColumn, array $alsoHeld = []): ?string
    {
        $stored = $recordId > 0 ? (array) AlfaHelper::getAssocsFromDb($recordId, $table, $recordColumn, 'category_id') : [];
        $refused = self::refusedNewCategories(posted: $posted, stored: array_merge($stored, $alsoHeld));

        return $refused === [] ? null : self::categoryRefusal(refused: $refused);
    }

    /**
     * The sentence refusing a save, naming every refused category with its reason.
     *
     * @param array<int, string> $refused Category id => reason (refusedNewCategories()).
     *
     * @return string The message.
     *
     * @since  2.3.0
     */
    public static function categoryRefusal(array $refused): string
    {
        $names = self::categoryNames(ids: array_keys($refused));
        $listed = [];

        foreach ($refused as $id => $reason) {
            $listed[] = self::label(text: $names[$id] ?? '#' . $id, reason: $reason);
        }

        return Text::sprintf('COM_ALFA_CATEGORY_ASSIGN_REFUSED', implode(', ', $listed));
    }

    /**
     * The categories' names in the default content language.
     *
     * @param int[] $ids The categories.
     *
     * @return array<int, string> Category id => name; a category without a name is left out.
     *
     * @since  2.3.0
     */
    public static function categoryNames(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));

        if ($ids === []) {
            return [];
        }

        try {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $rows = KeyedColumn::read(
                db: $db,
                query: $db->getQuery(true)
                    ->select($db->quoteName(['id_category', 'name']))
                    ->from($db->quoteName('#__alfa_categories_' . MultilingualHelper::getDefaultLanguageTag()))
                    ->whereIn($db->quoteName('id_category'), $ids),
                key: 'id_category',
                column: 'name',
            );
        } catch (Throwable) {
            return [];
        }

        return array_map('strval', $rows);
    }

    /**
     * A stored publishing date as the rule compares it, UTC `Y-m-d H:i:s`; null for no bound (empty, NULL, or the zero
     * date of a row written by hand).
     *
     * @param mixed $value The stored value.
     *
     * @since  2.3.0
     */
    private static function moment(mixed $value): ?string
    {
        $value = \is_scalar($value) ? trim((string) $value) : '';

        return $value === '' || (int) $value <= 0 ? null : substr($value, 0, 19);
    }
}
