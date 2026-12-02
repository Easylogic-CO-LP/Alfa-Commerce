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
 * The labels the product ticks are rows of `#__alfa_item_labels`: a row per label (#__alfa_labels), with a corner of
 * the image, a place on the card and a place on the product page of its own when they were chosen (NULL = the label's
 * own). The product's
 * own labels and the New label's corner on it are the product's `label_settings` column, JSON: {"new": {"corner": ""},
 * "own": [{name by language, bg, color, class, list_slot, item_slot ('' = not shown there), corner, publish_up,
 * publish_down}, ...]}; NULL = no own label and the New label in its own corner. Whether the product counts as new, and
 * so shows the automatic New label, is a column of its own, `new_label`: NULL as the shop, {@see self::NEW_ALWAYS} or
 * {@see self::NEW_NEVER}.
 *
 * The save asks {@see self::refusals()} before its transaction and writes the rows with {@see self::replace()} inside
 * it; the settings travel with the row as a column. The item delete removes a deleted product's rows with its other
 * pivots; the label delete removes a deleted label's rows. The storefront reads a page's products' rows in one query
 * ({@see self::forItems()}) and decides what each shows in {@see \Alfa\Component\Alfa\Site\Service\Catalog\Labels}.
 *
 * @since  2.3.0
 */
final class ItemLabels
{
    /**
     * The pivot of the labels a product ticks.
     *
     * @since  2.3.0
     */
    public const TABLE = '#__alfa_item_labels';

    /**
     * The product's column of its own labels and the New label's corner on it.
     *
     * @since  2.3.0
     */
    public const SETTINGS_COLUMN = 'label_settings';

    /**
     * The product's column of its choice for the automatic New label: NULL as the shop (while the product is new by the
     * shop's days and start, Options), {@see self::NEW_ALWAYS} or {@see self::NEW_NEVER}. The choice is whether the
     * product counts as new everywhere the shop asks (NewProducts): the label, the New arrivals filter and the discount
     * rules that leave new products out.
     *
     * @since  2.3.0
     */
    public const NEW_COLUMN = 'new_label';

    /**
     * The product always counts as new and shows the New label, whatever its age and the shop's days.
     *
     * @since  2.3.0
     */
    public const NEW_ALWAYS = 1;

    /**
     * The product never counts as new and never shows the New label.
     *
     * @since  2.3.0
     */
    public const NEW_NEVER = 0;

    /**
     * A product's choice for the New label as stored: {@see self::NEW_ALWAYS}, {@see self::NEW_NEVER}, or NULL as the
     * shop for an empty value and anything else.
     *
     * @param mixed $value The choice, as posted or stored.
     *
     * @since  2.3.0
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
     * The choices a set of products made for their ticked labels, read in one query, by product id then by label id:
     * the corner and the places of the card and of the product page (NULL = the label's own).
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $itemIds The products.
     *
     * @return array<int, array<int, array{corner: string|null, list_slot: string|null, item_slot: string|null}>>
     *
     * @since  2.3.0
     */
    public static function forItems(DatabaseInterface $db, array $itemIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['item_id', 'label_id', 'corner', 'list_slot', 'item_slot']))
                ->from($db->quoteName(self::TABLE))
                ->whereIn($db->quoteName('item_id'), $ids),
        )->loadObjectList() ?: [];

        $byItem = [];

        foreach ($rows as $row) {
            $byItem[(int) $row->item_id][(int) $row->label_id] = self::choice(corner: $row->corner, listSlot: $row->list_slot, itemSlot: $row->item_slot);
        }

        return $byItem;
    }

    /**
     * The labels a page of products carries, for the Products list: by product id, the shop's labels it ticks in the
     * order of the Labels screen, then its own labels in its order, each with its name in the request's language, its
     * colours and whether the storefront shows it now (a shop label published and within its dates, an own label within
     * its dates). One query for the page's ticks; the own labels come from the settings the list's rows carry.
     *
     * @param DatabaseInterface $db The database.
     * @param array<int, string|null> $settings The page's products' settings column, by product id.
     * @param string $now The moment (UTC).
     *
     * @return array<int, list<array{name: string, bg: string, color: string, now: bool}>>
     *
     * @since  2.3.0
     */
    public static function chips(DatabaseInterface $db, array $settings, string $now): array
    {
        $ids = array_values(array_filter(array_map('intval', array_keys($settings)), static fn (int $id): bool => $id > 0));

        if ($ids === []) {
            return [];
        }

        $query = $db->getQuery(true)
            ->select($db->quoteName(['il.item_id', 'l.bg', 'l.color', 'l.state', 'l.publish_up', 'l.publish_down']))
            ->from($db->quoteName(self::TABLE, 'il'))
            ->join('INNER', $db->quoteName('#__alfa_labels', 'l'), $db->quoteName('l.id') . ' = ' . $db->quoteName('il.label_id'))
            ->whereIn($db->quoteName('il.item_id'), $ids)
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

        $within = static fn (mixed $from, mixed $to): bool => (trim((string) $from) === '' || (string) $from <= $now)
            && (trim((string) $to) === '' || (string) $to >= $now);
        $chips = [];

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $chips[(int) $row->item_id][] = [
                'name' => (string) ($row->name ?? ''),
                'bg' => (string) $row->bg,
                'color' => (string) $row->color,
                'now' => (int) $row->state === 1 && $within($row->publish_up, $row->publish_down),
            ];
        }

        foreach ($ids as $id) {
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
     * A product's choice for one label as stored: a corner that names one of the four, a place the card has for a
     * label and a place the product page has for one, each else NULL, the label's own.
     *
     * @param mixed $corner The corner, as posted or stored.
     * @param mixed $listSlot The card's place, as posted or stored.
     * @param mixed $itemSlot The product page's place, as posted or stored.
     *
     * @return array{corner: string|null, list_slot: string|null, item_slot: string|null}
     *
     * @since  2.3.0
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
     * The product form's value of its labels field from the product's rows: by label id, ticked (on), the corner and
     * the places of the card and of the product page chosen for it ('' = the label's own). The field adds the shop's
     * other labels unticked.
     *
     * @param array<int, array{corner: string|null, list_slot: string|null, item_slot: string|null}> $rows The product's rows, by label id.
     *
     * @return array<int, array{on: int, corner: string, list_slot: string, item_slot: string}>
     *
     * @since  2.3.0
     */
    public static function formValue(array $rows): array
    {
        $value = [];

        foreach ($rows as $labelId => $choice) {
            $value[(int) $labelId] = [
                'on' => 1,
                'corner' => (string) ($choice['corner'] ?? ''),
                'list_slot' => (string) ($choice['list_slot'] ?? ''),
                'item_slot' => (string) ($choice['item_slot'] ?? ''),
            ];
        }

        return $value;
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
     * @since  2.3.0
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
     * places of the card and of the product page chosen for some, by label id) are folded into the Labels tab's map, the
     * only shape its form keeps. A null the write sends for the New label's choice, the date it stays new until, its
     * corner or the own labels reads as their empty value (as the shop, by the days, as the label, none): the form
     * keeps an empty value and drops a null, which would keep the stored one.
     *
     * @param array<string, mixed> $data The write's data, as the API reads it.
     * @param array<string, mixed> $body The request body, as sent.
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    public static function fromWire(array $data, array $body): array
    {
        if (\array_key_exists('labels', $data)) {
            $data['labels'] = self::formValue(rows: self::posted(
                labels: $data['labels'],
                corners: $data['label_corners'] ?? [],
                listSlots: $data['label_list_slots'] ?? [],
                itemSlots: $data['label_item_slots'] ?? [],
            ));
        }

        unset($data['label_corners'], $data['label_list_slots'], $data['label_item_slots']);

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
     * @since  2.3.0
     */
    public static function settingsOf(mixed $stored): array
    {
        $decoded = \is_string($stored) && $stored !== '' ? json_decode($stored, true) : null;
        $decoded = \is_array($decoded) ? $decoded : [];
        $new = \is_array($decoded['new'] ?? null) ? $decoded['new'] : [];
        $own = \is_array($decoded['own'] ?? null) && array_is_list($decoded['own']) ? $decoded['own'] : [];

        return [
            'new' => ['corner' => LabelCorner::tryFrom((string) ($new['corner'] ?? ''))?->value ?? ''],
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
     * @since  2.3.0
     */
    public static function settingsPosted(mixed $newCorner, mixed $own): ?string
    {
        $settings = [];
        $corner = \is_scalar($newCorner) ? (LabelCorner::tryFrom(trim((string) $newCorner))?->value ?? '') : '';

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
     * @since  2.3.0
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
     * Replace a product's rows with the posted ones, inside the save's transaction.
     *
     * @param DatabaseInterface $db The database.
     * @param int $itemId The product.
     * @param array<int, array{corner: string|null, list_slot: string|null, item_slot: string|null}> $rows By label id: the product's choice.
     *
     * @since  2.3.0
     */
    public static function replace(DatabaseInterface $db, int $itemId, array $rows): void
    {
        if ($itemId <= 0) {
            return;
        }

        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName(self::TABLE))
                ->where($db->quoteName('item_id') . ' = ' . $itemId),
        )->execute();

        self::add(db: $db, itemIds: [$itemId], rows: $rows);
    }

    /**
     * Give these products these labels, keeping the choice a product already made for one of them: the Products list's
     * batch, and the second half of {@see self::replace()}.
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $itemIds The products.
     * @param array<int, array{corner: string|null, list_slot: string|null, item_slot: string|null}> $rows By label id: the choice a new row
     *                                                                             takes.
     *
     * @since  2.3.0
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
     * @since  2.3.0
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
            ->whereIn($db->quoteName('label_id'), $labelIds);

        foreach ($choice as $column => $value) {
            $query->set($db->quoteName($column) . ' = ' . $db->quote($value));
        }

        $db->setQuery($query)->execute();
    }

    /**
     * Take these labels off these products: the Products list's batch.
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $itemIds The products.
     * @param int[] $labelIds The labels.
     *
     * @since  2.3.0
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
                ->whereIn($db->quoteName('label_id'), $labelIds),
        )->execute();
    }
}
