<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Place;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\PlaceOrderJob;
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use Collator;
use Joomla\Database\DatabaseDriver;
use Throwable;

/**
 * The tree order of the places in each content language, kept so the Countries/Regions list pages through thousands
 * of places in that order with one ordered read of an index, never the whole table.
 *
 * WHAT IS KEPT. One row a place and content language (#__alfa_places_tree): its depth and its path, a sort key that
 * orders every country by its name in that language, each followed by the places inside it, at every depth, the places
 * of one parent by their ordering, then their name. A path is the path of the place's parent, a zero byte, then the
 * place's own part: its ordering (eight digits; none for a country), its name's sort key in that language (its first
 * KEY_BYTES bytes, from intl's collator at primary strength, else the name in lower case), the byte 1, and its id (ten
 * digits). No part is the start of another, so the places inside a place sort right after it and before its next
 * sibling, and the places inside a place are the paths between its path and a zero byte and its path and the byte 1.
 *
 * WHEN IT CHANGES. A place's path follows its chain's orderings and names: refresh() recomputes the places a save, a
 * new ordering or the countries and regions list changed, and moves every place below one whose path changed with it
 * (one update of an index range). A content language whose rows were never made (a new shop, an update that brings
 * this table, a content language added) is made by the background job of that language ({@see PlaceOrderJob}),
 * which then marks it built; until then the list shows the places in the order of their ids.
 *
 * @since  2.3.0
 */
final class PlaceOrder
{
    /**
     * The table of the paths.
     *
     * @since  2.3.0
     */
    public const TABLE = '#__alfa_places_tree';

    /**
     * The #__alfa_meta row of the content languages whose paths are built: {"<suffix>": "<UTC>"}.
     *
     * @since  2.3.0
     */
    public const META_BUILT = 'places.tree';

    /**
     * The bytes of a name's sort key a path keeps: enough to order any two names that differ in their first words.
     *
     * @since  2.3.0
     */
    public const KEY_BYTES = 64;

    /**
     * Rows one statement reads or writes.
     *
     * @since  2.3.0
     */
    private const ROWS_PER_STATEMENT = 500;

    /**
     * The collators of this process, by language suffix; false where intl has none.
     *
     * @var array<string, Collator|false>
     *
     * @since  2.3.0
     */
    private static array $collators = [];

    /**
     * @param DatabaseDriver $db The shop's connection.
     *
     * @since  2.3.0
     */
    public function __construct(private readonly DatabaseDriver $db)
    {
    }

    /**
     * Whether a content language's paths are built: every place has its row in it.
     *
     * @param string $suffix The language's table suffix (el_gr).
     *
     * @since  2.3.0
     */
    public function built(string $suffix): bool
    {
        return isset($this->readBuilt()[MultilingualHelper::normaliseTag(tag: $suffix)]);
    }

    /**
     * Note a content language's paths as built, or not.
     *
     * @param string $suffix The language's table suffix.
     * @param bool $built Built, or to be built again.
     *
     * @since  2.3.0
     */
    public function markBuilt(string $suffix, bool $built = true): void
    {
        $value = $this->readBuilt();
        $suffix = MultilingualHelper::normaliseTag(tag: $suffix);

        if ($built) {
            $value[$suffix] = gmdate('Y-m-d H:i:s');
        } else {
            unset($value[$suffix]);
        }

        ksort($value);
        $this->db->setQuery(
            'INSERT INTO ' . $this->db->quoteName('#__alfa_meta') . ' (' . $this->db->quoteName('name') . ', ' . $this->db->quoteName('value') . ')'
            . ' VALUES (' . $this->db->quote(self::META_BUILT) . ', ' . $this->db->quote(json_encode((object) $value, JSON_UNESCAPED_SLASHES)) . ')'
            . ' ON DUPLICATE KEY UPDATE ' . $this->db->quoteName('value') . ' = VALUES(' . $this->db->quoteName('value') . ')',
        )->execute();
    }

    /**
     * Ask the background job of every content language whose paths are not built ({@see PlaceOrderJob}).
     *
     * @return string[] The languages' suffixes asked for.
     *
     * @since  2.3.0
     */
    public function oweUnbuilt(): array
    {
        $asked = [];

        foreach (MultilingualHelper::publishedLanguages() as $suffix) {
            if (!$this->built(suffix: $suffix)) {
                PlaceOrderJob::enqueueFor(suffix: $suffix);
                $asked[] = $suffix;
            }
        }

        return $asked;
    }

    /**
     * Bring places to their paths in every content language (or the ones given): each one's row from its chain as it
     * is now, and where a place's path changed, every place below it moved with it. The places a save, a new ordering
     * or the list changed; the work is theirs and their subtrees', never the table's. A language whose paths are not
     * built yet gets these rows now, and the rest from its background job.
     *
     * @param int[] $placeIds The places.
     * @param string[]|null $suffixes The languages' table suffixes; every content language when null.
     *
     * @since  2.3.0
     */
    public function refresh(array $placeIds, ?array $suffixes = null): void
    {
        $placeIds = array_values(array_unique(array_filter(array_map('intval', $placeIds), static fn (int $id): bool => $id > 0)));

        if ($placeIds === []) {
            return;
        }

        $suffixes ??= array_values(MultilingualHelper::publishedLanguages());

        foreach ($suffixes as $suffix) {
            $suffix = MultilingualHelper::normaliseTag(tag: $suffix);
            $paths = $this->compute(placeIds: $placeIds, suffix: $suffix);

            if ($paths === []) {
                continue;
            }

            $old = $this->stored(placeIds: array_keys($paths), suffix: $suffix);

            // Parents first: a place's subtree moves with it before a place inside it takes its own new path.
            uasort($paths, static fn (array $a, array $b): int => $a['depth'] <=> $b['depth']);

            foreach ($paths as $id => $path) {
                $before = $old[$id] ?? null;

                if ($before !== null && $before['path'] !== $path['path']) {
                    $this->moveBelow(suffix: $suffix, from: $before['path'], to: $path['path'], depthDelta: $path['depth'] - $before['depth']);
                }
            }

            $this->write(suffix: $suffix, paths: $paths);
        }
    }

    /**
     * Make one content language's rows for up to $limit places after $after, in the order of their ids: the background
     * job's step. Each path is computed from the place's chain, so a row made before is made again as it is now.
     *
     * @param string $suffix The language's table suffix.
     * @param int $after The last place done.
     * @param int $limit The most places of this step.
     *
     * @return array{last: int, more: bool}
     *
     * @since  2.3.0
     */
    public function rebuild(string $suffix, int $after, int $limit): array
    {
        $db = $this->db;
        $ids = array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName(PlaceImport::TABLE))
                ->where($db->quoteName('id') . ' > ' . $after)
                ->order($db->quoteName('id') . ' ASC'),
            0,
            max(1, $limit),
        )->loadColumn() ?: []);

        if ($ids === []) {
            return ['last' => $after, 'more' => false];
        }

        $this->write(suffix: MultilingualHelper::normaliseTag(tag: $suffix), paths: $this->compute(placeIds: $ids, suffix: MultilingualHelper::normaliseTag(tag: $suffix)));

        return ['last' => (int) end($ids), 'more' => \count($ids) >= $limit];
    }

    /**
     * Forget places that are deleted, in every language.
     *
     * @param int[] $placeIds The places.
     *
     * @since  2.3.0
     */
    public function forget(array $placeIds): void
    {
        $placeIds = array_values(array_filter(array_map('intval', $placeIds), static fn (int $id): bool => $id > 0));

        foreach (array_chunk($placeIds, self::ROWS_PER_STATEMENT) as $chunk) {
            $this->db->setQuery(
                $this->db->getQuery(true)
                    ->delete($this->db->quoteName(self::TABLE))
                    ->whereIn($this->db->quoteName('id_place'), $chunk),
            )->execute();
        }
    }

    /**
     * The path of one place in one language, as stored; null when it has none.
     *
     * @param int $placeId The place.
     * @param string $suffix The language's table suffix.
     *
     * @since  2.3.0
     */
    public function pathOf(int $placeId, string $suffix): ?string
    {
        return $this->stored(placeIds: [$placeId], suffix: MultilingualHelper::normaliseTag(tag: $suffix))[$placeId]['path'] ?? null;
    }

    /**
     * The paths and depths of places in one language, computed from their chains: the places and every place above
     * them read by id, one read per level, their names from the language's table (the default language's where it
     * has none, as the list shows them).
     *
     * @param int[] $placeIds The places.
     * @param string $suffix The language's table suffix.
     *
     * @return array<int, array{path: string, depth: int}>
     *
     * @since  2.3.0
     */
    private function compute(array $placeIds, string $suffix): array
    {
        $db = $this->db;
        $rows = [];
        $wanted = $placeIds;

        for ($level = 0; $wanted !== [] && $level <= PlaceTree::DEPTH; $level++) {
            $next = [];

            foreach (array_chunk($wanted, self::ROWS_PER_STATEMENT) as $chunk) {
                foreach ($db->setQuery(
                    $db->getQuery(true)
                        ->select($db->quoteName(['id', 'parent_id', 'ordering']))
                        ->from($db->quoteName(PlaceImport::TABLE))
                        ->whereIn($db->quoteName('id'), $chunk),
                )->loadAssocList() ?: [] as $row) {
                    $id = (int) $row['id'];
                    $parent = (int) ($row['parent_id'] ?? 0);
                    $rows[$id] = [$parent, (int) ($row['ordering'] ?? 0)];

                    if ($parent > 0 && !isset($rows[$parent])) {
                        $next[$parent] = $parent;
                    }
                }
            }

            $wanted = array_values(array_diff($next, array_keys($rows)));
        }

        $names = $this->names(placeIds: array_keys($rows), suffix: $suffix);
        $paths = [];
        $pathOf = function (int $id, array $seen) use (&$pathOf, &$paths, $rows, $names, $suffix): ?array {
            if (isset($paths[$id])) {
                return $paths[$id];
            }

            if (!isset($rows[$id]) || isset($seen[$id]) || \count($seen) > PlaceTree::DEPTH) {
                return null;
            }

            [$parent, $ordering] = $rows[$id];
            $above = $parent > 0 ? $pathOf($parent, $seen + [$id => true]) : null;
            $depth = $above === null ? 0 : $above['depth'] + 1;
            $part = ($depth === 0 ? '' : \sprintf('%08d', max(0, min(99999999, $ordering))))
                . self::key(name: $names[$id] ?? '', suffix: $suffix) . "\x01" . \sprintf('%010d', $id);

            return $paths[$id] = ['path' => $above === null ? $part : $above['path'] . "\x00" . $part, 'depth' => $depth];
        };

        $out = [];

        foreach ($placeIds as $id) {
            $path = $pathOf($id, []);

            if ($path !== null) {
                $out[$id] = $path;
            }
        }

        return $out;
    }

    /**
     * Names of places in one language, the default language's where it has none: id => name.
     *
     * @param int[] $placeIds The places.
     * @param string $suffix The language's table suffix.
     *
     * @return array<int, string>
     *
     * @since  2.3.0
     */
    private function names(array $placeIds, string $suffix): array
    {
        $db = $this->db;
        $tables = array_values(array_unique([$suffix, MultilingualHelper::getDefaultLanguageTag()]));
        $names = [];

        foreach ($tables as $table) {
            if (!MultilingualHelper::hasLanguageTable(PlaceImport::TABLE, $table)) {
                continue;
            }

            foreach (array_chunk($placeIds, self::ROWS_PER_STATEMENT) as $chunk) {
                foreach ($db->setQuery(
                    $db->getQuery(true)
                        ->select($db->quoteName([PlaceImport::LANG_PK, 'name']))
                        ->from($db->quoteName(PlaceImport::TABLE . '_' . $table))
                        ->whereIn($db->quoteName(PlaceImport::LANG_PK), $chunk),
                )->loadAssocList() ?: [] as $row) {
                    $id = (int) $row[PlaceImport::LANG_PK];
                    $name = trim((string) ($row['name'] ?? ''));

                    if ($name !== '' && !isset($names[$id])) {
                        $names[$id] = $name;
                    }
                }
            }
        }

        return $names;
    }

    /**
     * The stored paths and depths of places in one language.
     *
     * @param int[] $placeIds The places.
     * @param string $suffix The language's table suffix.
     *
     * @return array<int, array{path: string, depth: int}>
     *
     * @since  2.3.0
     */
    private function stored(array $placeIds, string $suffix): array
    {
        $db = $this->db;
        $out = [];

        foreach (array_chunk($placeIds, self::ROWS_PER_STATEMENT) as $chunk) {
            foreach ($db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['id_place', 'path', 'depth']))
                    ->from($db->quoteName(self::TABLE))
                    ->where($db->quoteName('language') . ' = ' . $db->quote($suffix))
                    ->whereIn($db->quoteName('id_place'), $chunk),
            )->loadAssocList() ?: [] as $row) {
                $out[(int) $row['id_place']] = ['path' => (string) $row['path'], 'depth' => (int) $row['depth']];
            }
        }

        return $out;
    }

    /**
     * Move every place below a place whose path changed: its path's beginning becomes the new one, its depth follows.
     * The places below are the paths between the old path and a zero byte and the old path and the byte 1: one range
     * of the index on language and path.
     *
     * @param string $suffix The language's table suffix.
     * @param string $from The place's old path.
     * @param string $to Its new path.
     * @param int $depthDelta How many levels the place moved down (up when negative).
     *
     * @since  2.3.0
     */
    private function moveBelow(string $suffix, string $from, string $to, int $depthDelta): void
    {
        $db = $this->db;
        $db->setQuery(
            'UPDATE ' . $db->quoteName(self::TABLE)
            . ' SET ' . $db->quoteName('path') . ' = CONCAT(0x' . bin2hex($to) . ', SUBSTRING(' . $db->quoteName('path') . ', ' . (\strlen($from) + 1) . '))'
            . ', ' . $db->quoteName('depth') . ' = ' . $db->quoteName('depth') . ' + (' . $depthDelta . ')'
            . ' WHERE ' . $db->quoteName('language') . ' = ' . $db->quote($suffix)
            . ' AND ' . $db->quoteName('path') . ' >= 0x' . bin2hex($from . "\x00")
            . ' AND ' . $db->quoteName('path') . ' < 0x' . bin2hex($from . "\x01"),
        )->execute();
    }

    /**
     * Write the rows of places in one language.
     *
     * @param string $suffix The language's table suffix.
     * @param array<int, array{path: string, depth: int}> $paths By place.
     *
     * @since  2.3.0
     */
    private function write(string $suffix, array $paths): void
    {
        $db = $this->db;

        foreach (array_chunk($paths, self::ROWS_PER_STATEMENT, true) as $chunk) {
            $values = [];

            foreach ($chunk as $id => $path) {
                $values[] = '(' . $db->quote($suffix) . ', ' . (int) $id . ', 0x' . bin2hex($path['path']) . ', ' . (int) $path['depth'] . ')';
            }

            $db->setQuery(
                'INSERT INTO ' . $db->quoteName(self::TABLE) . ' (' . implode(', ', $db->quoteName(['language', 'id_place', 'path', 'depth'])) . ')'
                . ' VALUES ' . implode(', ', $values)
                . ' ON DUPLICATE KEY UPDATE ' . $db->quoteName('path') . ' = VALUES(' . $db->quoteName('path') . '), '
                . $db->quoteName('depth') . ' = VALUES(' . $db->quoteName('depth') . ')',
            )->execute();
        }
    }

    /**
     * A name's sort key in a language, the bytes a path keeps of it: intl's at primary strength (case and accents
     * aside), else the name in lower case; never the bytes 0 and 1, the path's own marks.
     *
     * @param string $name The name.
     * @param string $suffix The language's table suffix.
     *
     * @since  2.3.0
     */
    private static function key(string $name, string $suffix): string
    {
        $collator = self::$collators[$suffix] ??= self::collator(suffix: $suffix);
        $key = $collator instanceof Collator ? (string) $collator->getSortKey($name) : mb_strtolower($name, 'UTF-8');
        $key = rtrim($key, "\x00");

        return strtr(substr($key, 0, self::KEY_BYTES), ["\x00" => "\x02", "\x01" => "\x02"]);
    }

    /**
     * The collator of a language at primary strength; false where intl has none.
     *
     * @param string $suffix The language's table suffix (el_gr).
     *
     * @since  2.3.0
     */
    private static function collator(string $suffix): Collator|false
    {
        if (!class_exists(Collator::class)) {
            return false;
        }

        try {
            $parts = explode('_', $suffix);
            $collator = new Collator($parts[0] . (isset($parts[1]) ? '_' . strtoupper($parts[1]) : ''));
            $collator->setStrength(Collator::PRIMARY);
        } catch (Throwable) {
            return false;
        }

        return intl_is_failure($collator->getErrorCode()) ? false : $collator;
    }

    /**
     * The languages whose paths are built.
     *
     * @return array<string, string>
     *
     * @since  2.3.0
     */
    private function readBuilt(): array
    {
        $value = $this->db->setQuery(
            $this->db->getQuery(true)
                ->select($this->db->quoteName('value'))
                ->from($this->db->quoteName('#__alfa_meta'))
                ->where($this->db->quoteName('name') . ' = ' . $this->db->quote(self::META_BUILT)),
        )->loadResult();
        $decoded = json_decode((string) $value, true);

        return \is_array($decoded) ? $decoded : [];
    }
}
