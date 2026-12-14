<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Site\Service\Catalog\LabelCorner;
use Alfa\Component\Alfa\Site\Service\Catalog\LabelSlots;
use Alfa\Component\Alfa\Site\Service\Catalog\NewProducts;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

/**
 * What a product's Labels tab chose, in two homes.
 *
 * The labels the product is given one by one are rows of `#__alfa_item_labels`: a row per label (#__alfa_labels), with
 * a corner of the image, a place on the card and a place on the product page of its own when they were chosen (NULL =
 * the label's own). A label with categories shows by itself on the products of those categories
 * ({@see CategoryScope::labels()}); a product turns such a label off for itself alone with a row of its own marked
 * hidden ({@see self::HIDDEN}), as it hides a page section. A label given one by one always shows: its row is never
 * hidden. The product's own labels and the New label's corner on it are the product's `label_settings` column, JSON:
 * {"new": {"corner": ""}, "own": [{name by language, bg, color, class, list_slot, item_slot ('' = not shown there),
 * corner, publish_up, publish_down}, ...]}; NULL = no own label and the New label in its own corner. Whether the
 * product counts as new, and so shows the automatic New label, is a column of its own, `new_label`: NULL as the shop,
 * {@see self::NEW_ALWAYS} or {@see self::NEW_NEVER}.
 *
 * The save asks {@see self::refusals()} before its transaction and writes the rows with {@see self::replace()} inside
 * it; the settings travel with the row as a column. The item delete removes a deleted product's rows with its other
 * pivots; the label delete removes a deleted label's rows. The storefront reads a page's products' rows in one query
 * ({@see self::rowsOf()}) and decides what each shows in {@see \Alfa\Component\Alfa\Site\Service\Catalog\Labels}; a
 * list that filters by labels, a label's Reach and the filters' counts ask {@see self::carriesSql()} and
 * {@see self::pairsSql()}, the same rule as a condition.
 *
 * @since  3.0.0
 */
final class ItemLabels
{
    /**
     * The pivot of the labels a product ticks.
     *
     * @since  3.0.0
     */
    public const TABLE = '#__alfa_item_labels';

    /**
     * The column of a product's row that turns off, for that product alone, a label it gets from the label's
     * categories: 1 = hidden, 0 = the label is given to the product one by one.
     *
     * @since  3.0.0
     */
    public const HIDDEN = 'hidden';

    /**
     * The REST API's field of the labels a product turns off where their categories would show them: their ids.
     *
     * @since  3.0.0
     */
    public const HIDDEN_FIELD = 'hidden_labels';

    /**
     * The product's column of its own labels and the New label's corner on it.
     *
     * @since  3.0.0
     */
    public const SETTINGS_COLUMN = 'label_settings';

    /**
     * The product's column of its choice for the automatic New label: NULL as the shop (while the product is new by the
     * shop's days and start, Options), {@see self::NEW_ALWAYS} or {@see self::NEW_NEVER}. The choice is whether the
     * product counts as new everywhere the shop asks (NewProducts): the label, the New arrivals filter and the discount
     * rules that leave new products out.
     *
     * @since  3.0.0
     */
    public const NEW_COLUMN = 'new_label';

    /**
     * The product always counts as new and shows the New label, whatever its age and the shop's days.
     *
     * @since  3.0.0
     */
    public const NEW_ALWAYS = 1;

    /**
     * The product never counts as new and never shows the New label.
     *
     * @since  3.0.0
     */
    public const NEW_NEVER = 0;

    /**
     * A product's choice for the New label as stored: {@see self::NEW_ALWAYS}, {@see self::NEW_NEVER}, or NULL as the
     * shop for an empty value and anything else.
     *
     * @param mixed $value The choice, as posted or stored.
     *
     * @since  3.0.0
     */
    public static function newChoice(mixed $value): ?int
    {
        $value = \is_scalar($value) ? trim((string) $value) : '';

        return match ($value) {
            (string) self::NEW_ALWAYS => self::NEW_ALWAYS,
            (string) self::NEW_NEVER => self::NEW_NEVER,
            default => null,
        };
    }

    /**
     * The rows of a set of products, read in one query: the labels each is given one by one, by product id then by
     * label id, each with the corner and the places of the card and of the product page chosen (NULL = the label's
     * own); and the labels each turns off where its categories would show them, by product id.
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $itemIds The products.
     *
     * @return array{ticks: array<int, array<int, array{corner: string|null, list_slot: string|null, item_slot: string|null}>>, hidden: array<int, list<int>>}
     *
     * @since  3.0.0
     */
    public static function rowsOf(DatabaseInterface $db, array $itemIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));
        $out = ['ticks' => [], 'hidden' => []];

        if ($ids === []) {
            return $out;
        }

        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['item_id', 'label_id', 'corner', 'list_slot', 'item_slot', self::HIDDEN]))
                ->from($db->quoteName(self::TABLE))
                ->whereIn($db->quoteName('item_id'), $ids),
        )->loadObjectList() ?: [];

        foreach ($rows as $row) {
            if ((int) $row->{self::HIDDEN} === 1) {
                $out['hidden'][(int) $row->item_id][] = (int) $row->label_id;
            } else {
                $out['ticks'][(int) $row->item_id][(int) $row->label_id] = self::choice(corner: $row->corner, listSlot: $row->list_slot, itemSlot: $row->item_slot);
            }
        }

        return $out;
    }

    /**
     * The labels a set of products is given one by one ({@see self::rowsOf()}), by product id then by label id.
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $itemIds The products.
     *
     * @return array<int, array<int, array{corner: string|null, list_slot: string|null, item_slot: string|null}>>
     *
     * @since  3.0.0
     */
    public static function forItems(DatabaseInterface $db, array $itemIds): array
    {
        return self::rowsOf(db: $db, itemIds: $itemIds)['ticks'];
    }

    /**
     * The labels a page of products carries, for the Products list: by product id, the shop's labels it shows in the
     * order of the Labels screen (those it is given one by one, and those whose categories reach it that it does not
     * turn off), then its own labels in its order, each with its name in the request's language, its colours and
     * whether the storefront shows it now (a shop label published and within its dates, an own label within its
     * dates). One query for the page's rows, one for the shop's labels and two for their categories, whatever the
     * number of products; the own labels come from the settings the list's rows carry.
     *
     * @param DatabaseInterface $db The database.
     * @param array<int, string|null> $settings The page's products' settings column, by product id.
     * @param string $now The moment (UTC).
     * @param array<int, list<int>>|null $categories The page's products' categories, by product id; read for the page,
     *                                               in one query, when a label has categories and none are given.
     *
     * @return array<int, list<array{name: string, bg: string, color: string, now: bool}>>
     *
     * @since  3.0.0
     */
    public static function chips(DatabaseInterface $db, array $settings, string $now, ?array $categories = null): array
    {
        $ids = array_values(array_filter(array_map('intval', array_keys($settings)), static fn (int $id): bool => $id > 0));

        if ($ids === []) {
            return [];
        }

        $rows = self::rowsOf(db: $db, itemIds: $ids);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['l.id', 'l.bg', 'l.color', 'l.state', 'l.publish_up', 'l.publish_down', 'l.' . CategoryScope::SUBCATEGORIES]))
            ->from($db->quoteName(CategoryScope::labels()->table, 'l'))
            ->where($db->quoteName('l.state') . ' IN (0, 1)')
            ->order($db->quoteName('l.ordering') . ' ASC')
            ->order($db->quoteName('l.id') . ' ASC');

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'l',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_labels',
            langPrimaryColumn: 'id_label',
            fields:            ['name'],
        );

        $labels = $db->setQuery($query)->loadObjectList() ?: [];
        $scopes = self::scopesOf(db: $db, labels: $labels);

        if ($categories === null && $scopes !== []) {
            $categories = self::categoriesOf(db: $db, itemIds: $ids);
        }

        $within = static fn (mixed $from, mixed $to): bool => (trim((string) $from) === '' || (string) $from <= $now)
            && (trim((string) $to) === '' || (string) $to >= $now);
        $chips = [];

        foreach ($ids as $id) {
            foreach ($labels as $label) {
                if (!self::shows(labelId: (int) $label->id, ticks: $rows['ticks'][$id] ?? [], hidden: $rows['hidden'][$id] ?? [], scope: $scopes[(int) $label->id] ?? null, categoryIds: $categories[$id] ?? [])) {
                    continue;
                }

                $chips[$id][] = [
                    'name' => (string) ($label->name ?? ''),
                    'bg' => (string) $label->bg,
                    'color' => (string) $label->color,
                    'now' => (int) $label->state === 1 && $within($label->publish_up, $label->publish_down),
                ];
            }

            foreach (self::settingsOf($settings[$id] ?? null)['own'] as $own) {
                $chips[$id][] = [
                    'name' => MultilingualHelper::resolveLangMap((array) ($own['name'] ?? [])),
                    'bg' => (string) ($own['bg'] ?? ''),
                    'color' => (string) ($own['color'] ?? ''),
                    'now' => $within($own['publish_up'] ?? '', $own['publish_down'] ?? ''),
                ];
            }
        }

        return array_map(static fn (array $list): array => array_values(array_filter($list, static fn (array $chip): bool => trim($chip['name']) !== '')), $chips);
    }

    /**
     * Whether a product shows one of the shop's labels: given one by one, or reached by the label's categories and not
     * turned off by the product. The one rule of the storefront and of the Products list's chips.
     *
     * @param int $labelId The label.
     * @param array<int, mixed> $ticks The labels the product is given one by one, by label id.
     * @param list<int> $hidden The labels the product turns off.
     * @param array{categories: list<int>, with_subcategories: bool, excluded: list<int>}|null $scope The label's
     *                                                                                                categories; null for a label that names none.
     * @param list<int> $categoryIds The product's categories.
     *
     * @since  3.0.0
     */
    public static function shows(int $labelId, array $ticks, array $hidden, ?array $scope, array $categoryIds): bool
    {
        if (\array_key_exists($labelId, $ticks)) {
            return true;
        }

        return $scope !== null
            && !\in_array($labelId, $hidden, true)
            && CategoryScope::labels()->reaches(record: $scope, categoryIds: $categoryIds);
    }

    /**
     * The categories of the labels that name some, by label id, from the labels' rows (id, with_subcategories) in two
     * statements; a label that names no category is left out.
     *
     * @param DatabaseInterface $db The database.
     * @param iterable<object> $labels The labels' rows.
     *
     * @return array<int, array{categories: list<int>, with_subcategories: bool, excluded: list<int>}>
     *
     * @since  3.0.0
     */
    public static function scopesOf(DatabaseInterface $db, iterable $labels): array
    {
        $with = [];

        foreach ($labels as $label) {
            $with[(int) $label->id] = (int) ($label->{CategoryScope::SUBCATEGORIES} ?? 1) === 1;
        }

        $links = CategoryScope::labels()->links(db: $db, ids: array_keys($with));
        $scopes = [];

        foreach ($with as $id => $withSubcategories) {
            if (($links['categories'][$id] ?? []) !== []) {
                $scopes[$id] = [
                    'categories' => $links['categories'][$id],
                    CategoryScope::SUBCATEGORIES => $withSubcategories,
                    'excluded' => $links['excluded'][$id] ?? [],
                ];
            }
        }

        return $scopes;
    }

    /**
     * The categories of a set of products, by product id, in one query: every category each is in.
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $itemIds The products.
     *
     * @return array<int, list<int>>
     *
     * @since  3.0.0
     */
    public static function categoriesOf(DatabaseInterface $db, array $itemIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));
        $out = [];

        if ($ids === []) {
            return $out;
        }

        foreach ($db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['item_id', 'category_id']))
                ->from($db->quoteName('#__alfa_items_categories'))
                ->whereIn($db->quoteName('item_id'), $ids),
        )->loadObjectList() ?: [] as $row) {
            $out[(int) $row->item_id][] = (int) $row->category_id;
        }

        return $out;
    }

    /**
     * The condition a product meets when it shows any of these labels, over the product's id: given one of them one
     * by one, or reached by the categories of one that it does not turn off ({@see self::shows()}). The products list's
     * filter by labels, a label's Reach, and the storefront's labels filter.
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $labelIds The labels.
     * @param array<int, array{categories: list<int>, with_subcategories: bool, excluded: list<int>}> $scopes The
     *                                                                                                        categories of those of them that name some, by label id.
     * @param string $itemId The product's id, quoted (a.id).
     * @param string|null $within A statement that selects the category ids a product's categories are counted among
     *                            (the storefront's: those the visitor sees), or null for every category.
     *
     * @since  3.0.0
     */
    public static function carriesSql(DatabaseInterface $db, array $labelIds, array $scopes, string $itemId, ?string $within = null): string
    {
        $labelIds = array_values(array_unique(array_filter(array_map('intval', $labelIds), static fn (int $id): bool => $id > 0)));

        if ($labelIds === []) {
            return '1 = 0';
        }

        $or = ['EXISTS (SELECT 1 FROM ' . $db->quoteName(self::TABLE, 'given')
            . ' WHERE ' . $db->quoteName('given.item_id') . ' = ' . $itemId
            . ' AND ' . $db->quoteName('given.label_id') . ' IN (' . implode(',', $labelIds) . ')'
            . ' AND ' . $db->quoteName('given.' . self::HIDDEN) . ' = 0)'];

        foreach ($labelIds as $labelId) {
            if (isset($scopes[$labelId])) {
                $or[] = CategoryScope::labels()->reachSql(
                    db:                $db,
                    id:                $labelId,
                    categories:        $scopes[$labelId]['categories'],
                    withSubcategories: $scopes[$labelId][CategoryScope::SUBCATEGORIES],
                    excluded:          $scopes[$labelId]['excluded'],
                    itemId:            $itemId,
                    within:            $within,
                );
            }
        }

        return '(' . implode(' OR ', $or) . ')';
    }

    /**
     * The statement that selects every pair of a product and one of these labels it shows (item_id, label_id), each
     * once: the labels' counts of the storefront's filters join it.
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $labelIds The labels.
     * @param array<int, array{categories: list<int>, with_subcategories: bool, excluded: list<int>}> $scopes The
     *                                                                                                        categories of those of them that name some, by label id.
     * @param string|null $within A statement that selects the category ids a product's categories are counted among,
     *                            or null for every category.
     *
     * @since  3.0.0
     */
    public static function pairsSql(DatabaseInterface $db, array $labelIds, array $scopes, ?string $within = null): string
    {
        $labelIds = array_values(array_unique(array_filter(array_map('intval', $labelIds), static fn (int $id): bool => $id > 0)));
        $parts = ['SELECT ' . $db->quoteName('given.item_id') . ', ' . $db->quoteName('given.label_id')
            . ' FROM ' . $db->quoteName(self::TABLE, 'given')
            . ' WHERE ' . $db->quoteName('given.label_id') . ' IN (' . implode(',', $labelIds ?: [0]) . ')'
            . ' AND ' . $db->quoteName('given.' . self::HIDDEN) . ' = 0'];

        foreach ($labelIds as $labelId) {
            if (isset($scopes[$labelId])) {
                $parts[] = CategoryScope::labels()->productsSql(
                    db:                $db,
                    id:                $labelId,
                    categories:        $scopes[$labelId]['categories'],
                    withSubcategories: $scopes[$labelId][CategoryScope::SUBCATEGORIES],
                    excluded:          $scopes[$labelId]['excluded'],
                    within:            $within,
                    tag:               $labelId,
                );
            }
        }

        // UNION: a product given a label one by one and reached by its categories too is one pair.
        return implode(' UNION ', $parts);
    }

    /**
     * A product's choice for one label as stored: a corner that names one of the four, a place the card has for a
     * label and a place the product page has for one, each else NULL, the label's own.
     *
     * @param mixed $corner The corner, as posted or stored.
     * @param mixed $listSlot The card's place, as posted or stored.
     * @param mixed $itemSlot The product page's place, as posted or stored.
     *
     * @return array{corner: string|null, list_slot: string|null, item_slot: string|null}
     *
     * @since  3.0.0
     */
    public static function choice(mixed $corner, mixed $listSlot, mixed $itemSlot): array
    {
        return [
            'corner' => \is_scalar($corner) ? LabelCorner::tryFrom(trim((string) $corner))?->value : null,
            'list_slot' => LabelSlots::kept(slot: $listSlot, isListing: true) ?: null,
            'item_slot' => LabelSlots::kept(slot: $itemSlot, isListing: false) ?: null,
        ];
    }

    /**
     * The product form's value of its labels field from the product's rows: by label id, given one by one (on), turned
     * off where its categories would show it (hidden), the corner and the places of the card and of the product page
     * chosen for it ('' = the label's own). The field adds the shop's other labels, neither.
     *
     * @param array<int, array{corner: string|null, list_slot: string|null, item_slot: string|null}> $rows The labels given one by one, by label id.
     * @param list<int> $hidden The labels the product turns off.
     *
     * @return array<int, array{on: int, hidden: int, corner: string, list_slot: string, item_slot: string}>
     *
     * @since  3.0.0
     */
    public static function formValue(array $rows, array $hidden = []): array
    {
        $value = [];

        foreach ($rows as $labelId => $choice) {
            $value[(int) $labelId] = [
                'on' => 1,
                'hidden' => 0,
                'corner' => (string) ($choice['corner'] ?? ''),
                'list_slot' => (string) ($choice['list_slot'] ?? ''),
                'item_slot' => (string) ($choice['item_slot'] ?? ''),
            ];
        }

        foreach ($hidden as $labelId) {
            $value[(int) $labelId] ??= ['on' => 0, 'hidden' => 1, 'corner' => '', 'list_slot' => '', 'item_slot' => ''];
        }

        return $value;
    }

    /**
     * The labels a save turns off on the product, from what was posted as `labels`: in the form's map, each label whose
     * row says hidden and is not given one by one (a label given one by one always shows). A list of ids, the shape a
     * REST write and a change built in code send, says nothing of them: null, the stored ones are kept.
     *
     * @param mixed $labels The labels: the form's map, or a list of ids.
     *
     * @return list<int>|null
     *
     * @since  3.0.0
     */
    public static function hiddenPosted(mixed $labels): ?array
    {
        $labels = \is_array($labels) || \is_object($labels) ? (array) $labels : [];

        if ($labels !== [] && array_is_list($labels)) {
            return null;
        }

        $hidden = [];

        foreach ($labels as $labelId => $choice) {
            $choice = \is_array($choice) || \is_object($choice) ? (array) $choice : [];

            if (is_numeric($labelId) && (int) $labelId > 0 && !empty($choice['hidden']) && empty($choice['on'])) {
                $hidden[] = (int) $labelId;
            }
        }

        return $hidden;
    }

    /**
     * The rows a save writes, from what was posted as `labels`: the form's map (label id => {on, corner, list_slot,
     * item_slot}), a REST list of ids, or a map of label id => corner; with a list of ids, the corners and the places
     * come apart, by label id (the REST API's label_corners, label_list_slots and label_item_slots). A label unticked
     * has no row; a corner that names none of the four, or a place the card or the page has not for a label, is the
     * label's own.
     *
     * @param mixed $labels The labels: a list of ids, or a map by id.
     * @param mixed $corners The corners by label id, when sent apart from the labels.
     * @param mixed $listSlots The card's places by label id, when sent apart from the labels.
     * @param mixed $itemSlots The product page's places by label id, when sent apart from the labels.
     *
     * @return array<int, array{corner: string|null, list_slot: string|null, item_slot: string|null}> By label id; NULL for the label's own.
     *
     * @since  3.0.0
     */
    public static function posted(mixed $labels, mixed $corners = [], mixed $listSlots = [], mixed $itemSlots = []): array
    {
        $labels = \is_array($labels) || \is_object($labels) ? (array) $labels : [];
        $corners = \is_array($corners) || \is_object($corners) ? (array) $corners : [];
        $listSlots = \is_array($listSlots) || \is_object($listSlots) ? (array) $listSlots : [];
        $itemSlots = \is_array($itemSlots) || \is_object($itemSlots) ? (array) $itemSlots : [];
        $rows = [];

        if (array_is_list($labels)) {
            // A list of ids: each label as the label sits, or as label_corners, label_list_slots and label_item_slots
            // name it.
            foreach ($labels as $labelId) {
                if (is_numeric($labelId) && (int) $labelId > 0) {
                    $rows[(int) $labelId] = self::choice(
                        corner: $corners[(int) $labelId] ?? null,
                        listSlot: $listSlots[(int) $labelId] ?? null,
                        itemSlot: $itemSlots[(int) $labelId] ?? null,
                    );
                }
            }

            return $rows;
        }

        foreach ($labels as $labelId => $choice) {
            if (!is_numeric($labelId) || (int) $labelId <= 0) {
                continue;
            }

            if (\is_array($choice) || \is_object($choice)) {
                // The form's map: the label is ticked only while its row says so.
                $choice = (array) $choice;

                if (empty($choice['on'])) {
                    continue;
                }

                $rows[(int) $labelId] = self::choice(corner: $choice['corner'] ?? null, listSlot: $choice['list_slot'] ?? null, itemSlot: $choice['item_slot'] ?? null);
            } else {
                // A map of label id => corner ('' = the label's own).
                $rows[(int) $labelId] = self::choice(corner: $choice, listSlot: null, itemSlot: null);
            }
        }

        return $rows;
    }

    /**
     * A REST write's labels in the item form's shape. The labels as a read states them (ids, with the corners and the
     * places of the card and of the product page chosen for some, by label id, and the ids of those it turns off where
     * their categories would show them, hidden_labels) are folded into the Labels tab's map, the only shape its form
     * keeps; a label sent in both is given one by one. A null the write sends for the New label's choice, the date it
     * stays new until, its corner or the own labels reads as their empty value (as the shop, by the days, as the label,
     * none): the form keeps an empty value and drops a null, which would keep the stored one.
     *
     * @param array<string, mixed> $data The write's data, as the API reads it.
     * @param array<string, mixed> $body The request body, as sent.
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    public static function fromWire(array $data, array $body): array
    {
        if (\array_key_exists('labels', $data) || \array_key_exists(self::HIDDEN_FIELD, $data)) {
            // The labels it turns off: as the write sends them, else as the labels the read stated, which a PATCH
            // lays back with the labels it leaves out.
            $hidden = \array_key_exists(self::HIDDEN_FIELD, $data)
                ? array_values(array_filter(array_map('intval', (array) $data[self::HIDDEN_FIELD]), static fn (int $id): bool => $id > 0))
                : (self::hiddenPosted(labels: $data['labels']) ?? []);
            $data['labels'] = self::formValue(rows: self::posted(
                labels: $data['labels'] ?? [],
                corners: $data['label_corners'] ?? [],
                listSlots: $data['label_list_slots'] ?? [],
                itemSlots: $data['label_item_slots'] ?? [],
            ), hidden: $hidden);
        }

        unset($data['label_corners'], $data['label_list_slots'], $data['label_item_slots'], $data[self::HIDDEN_FIELD]);

        foreach ([self::NEW_COLUMN => '', NewProducts::UNTIL_COLUMN => '', 'new_label_corner' => '', 'own_labels' => []] as $key => $empty) {
            if (\array_key_exists($key, $body) && $body[$key] === null) {
                $data[$key] = $empty;
            }
        }

        return $data;
    }

    /**
     * The product's settings column decoded: the New label's corner on it ('' = the label's own) and its own labels, in
     * their order.
     *
     * @param mixed $stored The column's value (JSON), or null.
     *
     * @return array{new: array{corner: string}, own: list<array<string, mixed>>}
     *
     * @since  3.0.0
     */
    public static function settingsOf(mixed $stored): array
    {
        $decoded = \is_string($stored) && $stored !== '' ? json_decode($stored, true) : null;
        $decoded = \is_array($decoded) ? $decoded : [];
        $new = \is_array($decoded['new'] ?? null) ? $decoded['new'] : [];
        $own = \is_array($decoded['own'] ?? null) && array_is_list($decoded['own']) ? $decoded['own'] : [];

        return [
            'new' => ['corner' => LabelCorner::tryFrom((string) ($new['corner'] ?? ''))->value ?? ''],
            'own' => array_values(array_filter($own, static fn (mixed $row): bool => \is_array($row))),
        ];
    }

    /**
     * The settings column a save writes from what the product form posted: the New label's corner and the product's
     * own labels, each with its period; NULL when both are as the shop has them (the New label in its own corner, no
     * own label). An own label without a name in any language is none.
     *
     * @param mixed $newCorner The New label's corner on this product; '' = the label's own.
     * @param mixed $own The product's own labels, a list or the subform's map of rows: name (by language), bg, color,
     *                   class, list_slot, item_slot ('' = not shown there), corner, publish_up and publish_down (UTC,
     *                   '' = no limit).
     *
     * @return string|null The JSON, or NULL for nothing of the product's own.
     *
     * @since  3.0.0
     */
    public static function settingsPosted(mixed $newCorner, mixed $own): ?string
    {
        $settings = [];
        $corner = \is_scalar($newCorner) ? (LabelCorner::tryFrom(trim((string) $newCorner))->value ?? '') : '';

        if ($corner !== '') {
            $settings['new'] = ['corner' => $corner];
        }

        $rows = [];

        foreach (\is_array($own) || \is_object($own) ? (array) $own : [] as $row) {
            $row = \is_array($row) || \is_object($row) ? (array) $row : [];
            $name = [];

            foreach ((array) ($row['name'] ?? []) as $language => $text) {
                if (\is_scalar($text) && trim((string) $text) !== '') {
                    $name[(string) $language] = trim((string) $text);
                }
            }

            if ($name === []) {
                continue;
            }

            $rows[] = [
                'name' => $name,
                'bg' => trim((string) ($row['bg'] ?? '')),
                'color' => trim((string) ($row['color'] ?? '')),
                'class' => trim((string) ($row['class'] ?? '')),
                'list_slot' => LabelSlots::kept(slot: $row['list_slot'] ?? '', isListing: true),
                'item_slot' => LabelSlots::kept(slot: $row['item_slot'] ?? '', isListing: false),
                'corner' => LabelCorner::of((string) ($row['corner'] ?? ''))->value,
                'publish_up' => trim((string) ($row['publish_up'] ?? '')),
                'publish_down' => trim((string) ($row['publish_down'] ?? '')),
            ];
        }

        if ($rows !== []) {
            $settings['own'] = $rows;
        }

        return $settings === [] ? null : json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * What refuses the settings a save writes, each a sentence: each of the product's own labels with a period that
     * ends before it starts, by its name.
     *
     * @param string|null $settings The settings column as {@see self::settingsPosted()} made it.
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    public static function refusals(?string $settings): array
    {
        $refusals = [];

        foreach (self::settingsOf($settings)['own'] as $own) {
            if (!PublishPeriod::endsAfterStart(start: $own['publish_up'] ?? null, end: $own['publish_down'] ?? null)) {
                $refusals[] = Text::sprintf('COM_ALFA_ITEM_LABEL_PERIOD_END_BEFORE_START', MultilingualHelper::resolveLangMap((array) ($own['name'] ?? [])));
            }
        }

        return $refusals;
    }

    /**
     * Replace a product's rows with the posted ones, inside the save's transaction: the labels given one by one, and,
     * when the save says, the labels it turns off; a label given one by one is never turned off.
     *
     * @param DatabaseInterface $db The database.
     * @param int $itemId The product.
     * @param array<int, array{corner: string|null, list_slot: string|null, item_slot: string|null}> $rows By label id: the product's choice.
     * @param list<int>|null $hidden The labels it turns off; null keeps the stored ones.
     *
     * @since  3.0.0
     */
    public static function replace(DatabaseInterface $db, int $itemId, array $rows, ?array $hidden = null): void
    {
        if ($itemId <= 0) {
            return;
        }

        $given = array_values(array_filter(array_map('intval', array_keys($rows)), static fn (int $id): bool => $id > 0));
        $query = $db->getQuery(true)
            ->delete($db->quoteName(self::TABLE))
            ->where($db->quoteName('item_id') . ' = ' . $itemId);

        if ($hidden === null) {
            // The stored labels it turns off stay, but those it is given now.
            $query->where('(' . $db->quoteName(self::HIDDEN) . ' = 0' . ($given === [] ? '' : ' OR ' . $db->quoteName('label_id') . ' IN (' . implode(',', $given) . ')') . ')');
        }

        $db->setQuery($query)->execute();
        self::add(db: $db, itemIds: [$itemId], rows: $rows);

        $off = array_values(array_diff(array_unique(array_filter(array_map('intval', $hidden ?? []), static fn (int $id): bool => $id > 0)), $given));

        if ($off !== []) {
            $db->setQuery(
                'INSERT INTO ' . $db->quoteName(self::TABLE) . ' (' . implode(', ', $db->quoteName(['item_id', 'label_id', self::HIDDEN])) . ') VALUES ('
                . implode('), (', array_map(static fn (int $labelId): string => $itemId . ', ' . $labelId . ', 1', $off)) . ')',
            )->execute();
        }
    }

    /**
     * Give these products these labels one by one, keeping the choice a product already made for one of them: the
     * Products list's batch, and the second half of {@see self::replace()}. A product that turned one of them off
     * is given it: a label given one by one always shows.
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $itemIds The products.
     * @param array<int, array{corner: string|null, list_slot: string|null, item_slot: string|null}> $rows By label id: the choice a new row
     *                                                                                                     takes.
     *
     * @since  3.0.0
     */
    public static function add(DatabaseInterface $db, array $itemIds, array $rows): void
    {
        $itemIds = array_values(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0));

        if ($itemIds === [] || $rows === []) {
            return;
        }

        $tuples = [];

        foreach ($itemIds as $itemId) {
            foreach ($rows as $labelId => $choice) {
                if ((int) $labelId > 0) {
                    $choice = self::choice(corner: $choice['corner'] ?? null, listSlot: $choice['list_slot'] ?? null, itemSlot: $choice['item_slot'] ?? null);
                    $tuples[] = $itemId . ', ' . (int) $labelId
                        . ', ' . ($choice['corner'] === null ? 'NULL' : $db->quote($choice['corner']))
                        . ', ' . ($choice['list_slot'] === null ? 'NULL' : $db->quote($choice['list_slot']))
                        . ', ' . ($choice['item_slot'] === null ? 'NULL' : $db->quote($choice['item_slot']));
                }
            }
        }

        if ($tuples === []) {
            return;
        }

        $labelIds = array_values(array_filter(array_map('intval', array_keys($rows)), static fn (int $id): bool => $id > 0));
        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName(self::TABLE))
                ->whereIn($db->quoteName('item_id'), $itemIds)
                ->whereIn($db->quoteName('label_id'), $labelIds)
                ->where($db->quoteName(self::HIDDEN) . ' = 1'),
        )->execute();

        // A product that already ticks the label keeps its row and its choice.
        $db->setQuery(
            'INSERT IGNORE INTO ' . $db->quoteName(self::TABLE)
            . ' (' . implode(', ', $db->quoteName(['item_id', 'label_id', 'corner', 'list_slot', 'item_slot'])) . ') VALUES (' . implode('), (', $tuples) . ')',
        )->execute();
    }

    /**
     * Put these labels of these products in a corner and at places of the card and of the product page: the Products
     * list's batch, for a product that already ticked one of them too. A choice left NULL keeps what each product has;
     * with none there is nothing to write.
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $itemIds The products.
     * @param int[] $labelIds The labels.
     * @param string|null $corner The corner, or NULL to keep each product's.
     * @param string|null $listSlot The card's place, or NULL to keep each product's.
     * @param string|null $itemSlot The product page's place, or NULL to keep each product's.
     *
     * @since  3.0.0
     */
    public static function place(DatabaseInterface $db, array $itemIds, array $labelIds, ?string $corner, ?string $listSlot, ?string $itemSlot): void
    {
        $itemIds = array_values(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0));
        $labelIds = array_values(array_filter(array_map('intval', $labelIds), static fn (int $id): bool => $id > 0));
        $choice = array_filter(self::choice(corner: $corner, listSlot: $listSlot, itemSlot: $itemSlot), static fn (?string $value): bool => $value !== null);

        if ($itemIds === [] || $labelIds === [] || $choice === []) {
            return;
        }

        $query = $db->getQuery(true)
            ->update($db->quoteName(self::TABLE))
            ->whereIn($db->quoteName('item_id'), $itemIds)
            ->whereIn($db->quoteName('label_id'), $labelIds)
            ->where($db->quoteName(self::HIDDEN) . ' = 0');

        foreach ($choice as $column => $value) {
            $query->set($db->quoteName($column) . ' = ' . $db->quote($value));
        }

        $db->setQuery($query)->execute();
    }

    /**
     * Take these labels off these products, where they are given one by one: the Products list's batch. A label the
     * product shows by its categories stays; the product turns it off on its Labels tab.
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $itemIds The products.
     * @param int[] $labelIds The labels.
     *
     * @since  3.0.0
     */
    public static function remove(DatabaseInterface $db, array $itemIds, array $labelIds): void
    {
        $itemIds = array_values(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0));
        $labelIds = array_values(array_filter(array_map('intval', $labelIds), static fn (int $id): bool => $id > 0));

        if ($itemIds === [] || $labelIds === []) {
            return;
        }

        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName(self::TABLE))
                ->whereIn($db->quoteName('item_id'), $itemIds)
                ->whereIn($db->quoteName('label_id'), $labelIds)
                ->where($db->quoteName(self::HIDDEN) . ' = 0'),
        )->execute();
    }
}
