<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Place;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Collator;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Throwable;

defined('_JEXEC') or die;

/**
 * The place hierarchy, read for the places a request asks about and kept for the process (one request on the web).
 *
 * A DESTINATION IS A LINEAGE, NOT AN ID. A cost zone named for a country has
 * to match an order going to a city inside it, and a tax rule written for a
 * region has to match its towns, so every question about "where is this
 * going" is answered with the place AND its ancestors, nearest first.
 *
 * BOUNDED READS. A shop holds every country and may hold the regions of many, so nothing here reads the whole table.
 * A place's chain is read one level at a time, each read by the primary key and only for the places not known yet
 * (prime()), so a question costs at most one read per level and the next question about the same places none. The
 * places the storefront offers are read from the published countries down, one read per level on the parent and
 * state key (offered()).
 *
 * ELIGIBLE FOR PRICING. The same read carries each place's state, so
 * eligible() answers whether a place may price a visitor: it and every place
 * above it published. PriceContext asks it where a buyer's place enters the
 * goods' pricing, and ShippingTaxResolver for a shipment's destination; an
 * unpublished country, or a town inside one, prices as an unknown place, while
 * its price rows, discounts and taxes stay as they are.
 *
 * DISCOUNTS AND TAXES FOLLOW THE CHAIN. A discount or a tax scoped to
 * a place reaches every place inside it: the goods' rules (PriceDataLoader) and
 * the shipping taxes (ShippingTaxResolver) match the buyer's chain, and one
 * order decides which of them applies first (RulePrecedence). A product's price
 * rows stay exact to their place.
 *
 * THE COUNTRY OF A PLACE. A place below a country carries no country
 * codes of its own (code2 and code3 belong to a country; a region may carry
 * its ISO 3166-2 code instead), so the country of any place is the place at
 * the top of its chain, and countryOf() is the one way to read it with its
 * ISO 3166-1 codes.
 *
 * NAMES are per language, in the places' language tables (#__alfa_places_<language>): name(), names() and labels()
 * answer in the language of the request, else the shop's default language, as every translated name of the shop.
 *
 * HOW LONG IT LIVES. What was read is kept for the PHP process: on the web that is one request, so a publish, an
 * unpublish or a new parent is seen by the next request. A process that prices in a loop (the price index writer,
 * run by the command-line task runner for up to 25 seconds) forgets it before each chunk it prices (forget()), so it
 * prices with the tree as the database holds it then.
 *
 * @since  2.0.0
 */
final class PlaceTree
{
    /**
     * The deepest chain read: a country and at most seven levels inside it. A deeper or cyclic chain ends there.
     *
     * @since  3.0.0
     */
    public const DEPTH = 8;

    /**
     * The most ids one read names: the reads of a long list of places go in pieces of this size.
     *
     * @since  3.0.0
     */
    private const IDS_PER_READ = 500;

    /**
     * The places read: id => [parent, state, code2, code3, ordering, currency], false for an id that does not exist.
     *
     * @var array<int, array{0: int, 1: int, 2: string, 3: string, 4: int, 5: int}|false>
     *
     * @since  3.0.0
     */
    private static array $rows = [];

    /**
     * The names read, by language: language => id => name.
     *
     * @var array<string, array<int, string>>
     *
     * @since  3.0.0
     */
    private static array $names = [];

    /**
     * The places offered, by language: language => the list offered() answers.
     *
     * @var array<string, list<object>>
     *
     * @since  3.0.0
     */
    private static array $offered = [];

    /**
     * A place and the places it belongs to, nearest first.
     *
     * @param int $placeId The `#__alfa_places` id.
     *
     * @return int[] The place and its parents; empty for a zero or unknown id.
     *
     * @since  2.0.0
     */
    public static function placesFor(int $placeId): array
    {
        if ($placeId <= 0) {
            return [];
        }

        self::prime(placeIds: [$placeId]);
        $places = [];
        $current = $placeId;

        // GUARDED AGAINST A CYCLE, not because the schema permits one but
        // because a corrupted parent_id would otherwise hang the request
        // rather than mis-price it, and a hang is the worse failure.
        while ($current > 0 && (self::$rows[$current] ?? false) !== false && !\in_array($current, $places, true) && \count($places) < self::DEPTH) {
            $places[] = $current;
            $current = self::$rows[$current][0];
        }

        return $places;
    }

    /**
     * Whether a place may price a visitor: it exists, and it and every place
     * above it are published. A town inside an unpublished country is not,
     * and neither is a place that no longer exists.
     *
     * @param int $placeId The `#__alfa_places` id.
     *
     * @return bool True when the place and its parents are published.
     *
     * @since  2.2.0
     */
    public static function eligible(int $placeId): bool
    {
        $places = self::placesFor(placeId: $placeId);

        if ($places === []) {
            return false;
        }

        foreach ($places as $place) {
            if (self::$rows[$place][1] !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * The country a place belongs to: the place at the top of its chain, with its ISO 3166-1 codes.
     *
     * A country answers itself; a region or a town answers the country above it, whose codes are the ones a phone
     * number, a gateway or a document needs. A place cut from its country (a parent that no longer exists) answers the
     * highest place left in its chain, which carries no codes.
     *
     * @api READ ONLY: the country a place belongs to, the place at the top of its chain, with its ISO 3166-1 codes in
     *      capitals, published or not; null for 0 or an id that does not exist. code2 and code3 are empty when the top
     *      place carries none (a chain cut from its country by a parent that no longer exists, or a top place stored
     *      without codes), and a caller then has no country. What is read is kept for the PHP process (one request on
     *      the web): a place changed later in the same process may not be seen. A failed read throws the database's
     *      exception; null only ever means no such place.
     *
     * @param int $placeId The `#__alfa_places` id.
     *
     * @return array{id: int, code2: string, code3: string}|null The country; null for a zero or unknown id.
     *
     * @since  2.2.1
     */
    public static function countryOf(int $placeId): ?array
    {
        $places = self::placesFor(placeId: $placeId);

        if ($places === []) {
            return null;
        }

        $country = $places[array_key_last($places)];

        return ['id' => $country, 'code2' => self::$rows[$country][2], 'code3' => self::$rows[$country][3]];
    }

    /**
     * Forget everything read: the next question reads the places again.
     *
     * For a process that prices in a loop, before each round: a place published,
     * unpublished or moved under another parent meanwhile is then seen.
     *
     * @since  2.2.1
     */
    public static function forget(): void
    {
        self::$rows = [];
        self::$names = [];
        self::$offered = [];
    }

    /**
     * A place's name in the language of the request, or null for a zero or unknown id (the cart page names the place
     * it prices at).
     *
     * @api READ ONLY: a place's name in the language of the request, else the shop's default language; null for 0 or an id
     *      that does not exist.
     *
     * @param int $placeId The `#__alfa_places` id.
     *
     * @since  2.2.1
     */
    public static function name(int $placeId): ?string
    {
        if ($placeId <= 0) {
            return null;
        }

        return self::names(placeIds: [$placeId])[$placeId] ?? null;
    }

    /**
     * The names of places in the language of the request, else the shop's default language: id => name, for the ids
     * that exist.
     *
     * @api READ ONLY: several places' names, read together.
     *
     * @param int[] $placeIds The places.
     *
     * @return array<int, string>
     *
     * @since  3.0.0
     */
    public static function names(array $placeIds): array
    {
        $language = MultilingualHelper::getCurrentLanguageTag();
        $known = &self::$names[$language];
        $known ??= [];
        $wanted = array_values(array_filter(
            array_unique(array_map('intval', $placeIds)),
            static fn (int $id): bool => $id > 0 && !\array_key_exists($id, $known),
        ));

        foreach (array_chunk($wanted, self::IDS_PER_READ) as $chunk) {
            $records = MultilingualHelper::getRecordsByIds(
                db:                self::db(),
                ids:               $chunk,
                table:             '#__alfa_places',
                langTableBase:     '#__alfa_places',
                langPrimaryColumn: 'id_place',
                langFields:        ['name'],
            );

            foreach ($chunk as $id) {
                $known[$id] = isset($records[$id]) ? (string) ($records[$id]['name'] ?? '') : null;
            }
        }

        $out = [];

        foreach ($placeIds as $id) {
            $id = (int) $id;

            if (($known[$id] ?? null) !== null) {
                $out[$id] = $known[$id];
            }
        }

        return $out;
    }

    /**
     * A place's label: its name followed by the names of the places above it, up to five ("Larisa, Thessaly,
     * Greece"), in the language of the request. A place of any state is labelled, so a stored address keeps its label.
     *
     * @api READ ONLY: a place's name followed by the names of the places above it; '' for a place that does not exist.
     *
     * @param int $placeId The `#__alfa_places` id.
     *
     * @return string The label, '' for a place that does not exist.
     *
     * @since  3.0.0
     */
    public static function label(int $placeId): string
    {
        return self::labels(placeIds: [$placeId])[$placeId] ?? '';
    }

    /**
     * The labels of places ({@see self::label()}), read together: one read per level for the chains and one for the
     * names.
     *
     * @param int[] $placeIds The places.
     *
     * @return array<int, string> id => label, '' for a place that does not exist.
     *
     * @since  3.0.0
     */
    public static function labels(array $placeIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $placeIds), static fn (int $id): bool => $id > 0)));
        self::prime(placeIds: $ids);
        $chains = [];
        $named = [];

        foreach ($ids as $id) {
            $chains[$id] = \array_slice(self::placesFor(placeId: $id), 0, 5);
            $named = [...$named, ...$chains[$id]];
        }

        $names = self::names(placeIds: $named);
        $labels = [];

        foreach ($ids as $id) {
            $labels[$id] = implode(', ', array_map(static fn (int $place): string => $names[$place] ?? '', $chains[$id]));
        }

        return $labels;
    }

    /**
     * Read the chains of these places, one read per level for those not read yet; a later question about any place of
     * them, or above them, reads nothing.
     *
     * @param int[] $placeIds The places.
     *
     * @since  3.0.0
     */
    public static function prime(array $placeIds): void
    {
        $wanted = array_values(array_unique(array_filter(
            array_map('intval', $placeIds),
            static fn (int $id): bool => $id > 0 && !\array_key_exists($id, self::$rows),
        )));

        for ($level = 0; $wanted !== [] && $level < self::DEPTH; $level++) {
            $parents = [];

            foreach (array_chunk($wanted, self::IDS_PER_READ) as $chunk) {
                foreach (self::read(where: 'id', ids: $chunk) as $id => $row) {
                    if ($row[0] > 0 && !\array_key_exists($row[0], self::$rows)) {
                        $parents[$row[0]] = $row[0];
                    }
                }

                foreach ($chunk as $id) {
                    self::$rows[$id] ??= false;
                }
            }

            $wanted = array_values($parents);
        }
    }

    /**
     * The parent and state of these places and of every place above them, the tree RecordPickerPolicy::placeReason()
     * reads: one read per level for the places not read yet.
     *
     * @param int[] $placeIds The places.
     *
     * @return array<int, array{parent: int, state: int}> By id, for the places that exist.
     *
     * @since  3.0.0
     */
    public static function tree(array $placeIds): array
    {
        self::prime(placeIds: $placeIds);
        $tree = [];

        foreach ($placeIds as $id) {
            foreach (self::placesFor(placeId: (int) $id) as $place) {
                $tree[$place] = ['parent' => self::$rows[$place][0], 'state' => self::$rows[$place][1]];
            }
        }

        return $tree;
    }

    /**
     * Every country of the shop, whatever its state, by name in the language of the request: the places a place may
     * sit directly inside, read on the parent and state key.
     *
     * @return list<object> Each with id, parent_id (0), depth (0), state and name.
     *
     * @since  3.0.0
     */
    public static function countries(): array
    {
        $rows = self::read(where: 'parent', ids: [0]);
        $names = self::names(placeIds: array_keys($rows));
        $collator = self::collator();
        $ids = array_keys($rows);
        usort($ids, static fn (int $a, int $b): int => ($collator?->compare($names[$a] ?? '', $names[$b] ?? '') ?: strcmp($names[$a] ?? '', $names[$b] ?? '')) ?: $a <=> $b);

        return array_map(static fn (int $id): object => (object) ['id' => $id, 'parent_id' => 0, 'depth' => 0, 'state' => $rows[$id][1], 'name' => $names[$id] ?? ''], $ids);
    }

    /**
     * The places the storefront offers, in tree order: each published country by its name in the language of the
     * request, followed by the published places inside it, at every depth, the places of one parent by their ordering,
     * then their name (the order of the Countries/Regions list, {@see \Alfa\Component\Alfa\Administrator\Service\Place\PlaceOrder}).
     * A place under a place that is not published is not reached (the market rule of RecordPickerPolicy). Read from
     * the countries down, one read per level on the parent and state key, and kept for the request.
     *
     * @return list<object> Each with id, parent_id, depth (0 for a country) and name.
     *
     * @since  3.0.0
     */
    public static function offered(): array
    {
        $language = MultilingualHelper::getCurrentLanguageTag();

        if (isset(self::$offered[$language])) {
            return self::$offered[$language];
        }

        $children = [];
        $orderings = [];
        $level = [0];

        for ($depth = 0; $level !== [] && $depth < self::DEPTH; $depth++) {
            $next = [];

            foreach (array_chunk($level, self::IDS_PER_READ) as $chunk) {
                foreach (self::read(where: 'parent', ids: $chunk, published: true) as $id => $row) {
                    $children[$row[0]][] = $id;
                    $orderings[$id] = $depth === 0 ? 0 : $row[4];
                    $next[] = $id;
                }
            }

            $level = $next;
        }

        $all = $children === [] ? [] : array_merge(...array_values($children));
        $names = self::names(placeIds: $all);
        $collator = self::collator();
        $list = [];
        $walk = static function (int $parent, int $depth, array $seen) use (&$walk, &$list, $children, $orderings, $names, $collator): void {
            $ids = $children[$parent] ?? [];
            usort($ids, static fn (int $a, int $b): int => ($orderings[$a] <=> $orderings[$b])
                ?: ($collator?->compare($names[$a] ?? '', $names[$b] ?? '') ?: strcmp($names[$a] ?? '', $names[$b] ?? '')) ?: $a <=> $b);

            foreach ($ids as $id) {
                if (isset($seen[$id])) {
                    continue;
                }

                $list[] = (object) ['id' => $id, 'parent_id' => $parent, 'depth' => $depth, 'name' => $names[$id] ?? ''];
                $walk($id, $depth + 1, $seen + [$id => true]);
            }
        };
        $walk(0, 0, []);

        return self::$offered[$language] = $list;
    }

    /**
     * The default currency of a place: its own, else the nearest place above it that has one (a region without one
     * takes its country's); 0 when none of its chain has one. It is what the place shows, in the list and on its form;
     * it prices nothing, as a visitor is priced in the currency chosen, else the shop's default.
     *
     * @param int $placeId The `#__alfa_places` id.
     *
     * @return int The `#__alfa_currencies` id, or 0.
     *
     * @since  3.0.0
     */
    public static function currencyOf(int $placeId): int
    {
        foreach (self::placesFor(placeId: $placeId) as $id) {
            $row = self::$rows[$id] ?? false;
            $currency = \is_array($row) ? (int) ($row[5] ?? 0) : 0;

            if ($currency > 0) {
                return $currency;
            }
        }

        return 0;
    }

    /**
     * The places whose name in the language of the request holds a text, or whose code is it or begins with it, at
     * every depth and in every state, labelled with the places above them ("Region, Country"): what the parent picker
     * of a place offers as staff type. A place and the places inside it are never offered as its own parent. At most
     * $limit places, the codes' first.
     *
     * @param string $term What staff typed: two characters at least.
     * @param int $exclude The place whose parent is picked (0 for a new one).
     * @param int $limit The most places answered.
     *
     * @return array<int, string> id => label.
     *
     * @since  3.0.0
     */
    public static function search(string $term, int $exclude = 0, int $limit = 50): array
    {
        $term = trim($term);

        if (mb_strlen($term) < 2) {
            return [];
        }

        $db = self::db();
        $code = strtoupper($term);
        $ids = array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__alfa_places'))
                ->where('(' . $db->quoteName('code2') . ' = ' . $db->quote($code) . ' OR ' . $db->quoteName('code3') . ' = ' . $db->quote($code)
                    . ' OR ' . $db->quoteName('subdivision_code') . ' LIKE ' . $db->quote($db->escape($code, true) . '%') . ')'),
            0,
            $limit * 2,
        )->loadColumn() ?: []);
        $suffix = MultilingualHelper::getCurrentLanguageTag();
        $tables = array_values(array_unique([$suffix, MultilingualHelper::getDefaultLanguageTag()]));

        foreach ($tables as $table) {
            if (\count($ids) >= $limit * 2 || !MultilingualHelper::hasLanguageTable('#__alfa_places', $table)) {
                continue;
            }

            $ids = [...$ids, ...array_map('intval', $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('id_place'))
                    ->from($db->quoteName('#__alfa_places_' . $table))
                    ->where($db->quoteName('name') . ' LIKE ' . $db->quote('%' . $db->escape($term, true) . '%')),
                0,
                $limit * 2,
            )->loadColumn() ?: [])];
        }

        $ids = \array_slice(array_values(array_unique($ids)), 0, $limit * 2);
        self::prime(placeIds: $ids);

        if ($exclude > 0) {
            $ids = array_values(array_filter($ids, static fn (int $id): bool => !\in_array($exclude, self::placesFor(placeId: $id), true)));
        }

        $ids = \array_slice($ids, 0, $limit);

        return array_filter(self::labels(placeIds: $ids), static fn (string $label): bool => $label !== '');
    }

    /**
     * The places inside a place, at every level, by id: the list a filter on that place shows. One read per level, on
     * the parent key, in pieces; a level deeper than DEPTH is not read.
     *
     * @param int $placeId The place (a country of the list's page).
     *
     * @return int[]
     *
     * @since  3.0.0
     */
    public static function inside(int $placeId): array
    {
        $inside = [];
        $parents = $placeId > 0 ? [$placeId] : [];
        $db = self::db();

        for ($level = 0; $parents !== [] && $level < self::DEPTH; $level++) {
            $next = [];

            foreach (array_chunk($parents, self::IDS_PER_READ) as $chunk) {
                $children = array_map('intval', $db->setQuery(
                    $db->getQuery(true)
                        ->select($db->quoteName('id'))
                        ->from($db->quoteName('#__alfa_places'))
                        ->whereIn($db->quoteName('parent_id'), $chunk),
                )->loadColumn() ?: []);
                $next = [...$next, ...$children];
            }

            $inside = [...$inside, ...$next];
            $parents = $next;
        }

        return $inside;
    }

    /**
     * How many places sit inside each given place, at every level: id => count, 0 for none. One read per level, on the
     * parent key, in pieces; a level deeper than DEPTH is not counted.
     *
     * @param int[] $placeIds The places (the countries of a page of the list).
     *
     * @return array<int, int>
     *
     * @since  3.0.0
     */
    public static function countInside(array $placeIds): array
    {
        $counts = array_fill_keys(array_values(array_unique(array_filter(array_map('intval', $placeIds)))), 0);
        $topOf = array_combine(array_keys($counts), array_keys($counts));
        $db = self::db();

        for ($level = 0; $topOf !== [] && $level < self::DEPTH; $level++) {
            $next = [];

            foreach (array_chunk(array_keys($topOf), self::IDS_PER_READ) as $parents) {
                $children = $db->setQuery(
                    $db->getQuery(true)
                        ->select($db->quoteName(['id', 'parent_id']))
                        ->from($db->quoteName('#__alfa_places'))
                        ->whereIn($db->quoteName('parent_id'), $parents),
                )->loadAssocList() ?: [];

                foreach ($children as $child) {
                    $top = $topOf[(int) $child['parent_id']];
                    $counts[$top]++;
                    $next[(int) $child['id']] = $top;
                }
            }

            $topOf = $next;
        }

        return $counts;
    }

    /**
     * Read places by id, or the places inside these parents, and keep them.
     *
     * @param string $where 'id' or 'parent'.
     * @param int[] $ids The ids, or the parents (0 for the countries).
     * @param bool $published Only the published ones.
     *
     * @return array<int, array{0: int, 1: int, 2: string, 3: string, 4: int, 5: int}> id => [parent, state, code2, code3, ordering, currency].
     *
     * @since  3.0.0
     */
    private static function read(string $where, array $ids, bool $published = false): array
    {
        if ($ids === []) {
            return [];
        }

        $db = self::db();
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'parent_id', 'state', 'code2', 'code3', 'ordering', 'currency_id']))
            ->from($db->quoteName('#__alfa_places'));

        if ($where === 'id') {
            $query->whereIn($db->quoteName('id'), $ids);
        } else {
            // A place with no parent stores 0 or NULL; both are a country.
            $roots = \in_array(0, $ids, true);
            $inside = array_values(array_filter($ids, static fn (int $id): bool => $id > 0));
            $conditions = $inside === [] ? [] : [$db->quoteName('parent_id') . ' IN (' . implode(',', $inside) . ')'];

            if ($roots) {
                $conditions[] = $db->quoteName('parent_id') . ' = 0';
                $conditions[] = $db->quoteName('parent_id') . ' IS NULL';
            }

            $query->where('(' . implode(' OR ', $conditions) . ')');
        }

        if ($published) {
            $query->where($db->quoteName('state') . ' = 1');
        }

        $rows = [];

        foreach ($db->setQuery($query)->loadAssocList() ?: [] as $row) {
            $id = (int) $row['id'];
            $rows[$id] = self::$rows[$id] = [
                (int) ($row['parent_id'] ?? 0),
                (int) $row['state'],
                strtoupper(trim((string) $row['code2'])),
                strtoupper(trim((string) $row['code3'])),
                (int) ($row['ordering'] ?? 0),
                (int) ($row['currency_id'] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * The collator of the request's language, for the order of names; null when intl has none for it.
     *
     * @since  3.0.0
     */
    private static function collator(): ?Collator
    {
        try {
            $collator = new Collator(str_replace('-', '_', Factory::getApplication()->getLanguage()->getTag()));
        } catch (Throwable) {
            return null;
        }

        return intl_is_failure($collator->getErrorCode()) ? null : $collator;
    }

    /**
     * The connection.
     *
     * @since  3.0.0
     */
    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}
