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
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\String\StringHelper;

/**
 * The page sections of the shop (the Page sections screen): rows of `#__alfa_page_sections`, each with a key, a type
 * ({@see PageSectionType}), the informational field a field section shows, its placement on the product page
 * ({@see PageSectionPlacement}), its publishing dates, its viewing access level, its title and body per language in the
 * language tables `#__alfa_page_sections_<lang>`, and the categories it applies to in `#__alfa_page_section_categories`
 * (none = every product). The order of the rows is the order the product page shows them in at each place: under the
 * product after the description and the specifications, or at the place a placement names. A product's own section
 * replaces one of them by its id (ItemSections).
 *
 * The storefront reads the published ones once per request and language ({@see self::published()}), whatever their
 * dates and access level, so the read is the same for every visitor and every moment of the request; it picks those a
 * product's categories admit, the visitor's access levels include and whose dates hold the moment when it asks
 * ({@see self::forItem()}), and the next moment one of them begins or ends ({@see self::nextChange()}), which the
 * product page's caching follows.
 *
 * @since  2.3.0
 */
final class PageSectionRecords
{
    /**
     * The table of the page sections.
     *
     * @since  2.3.0
     */
    public const TABLE = '#__alfa_page_sections';

    /**
     * The primary column of the language tables.
     *
     * @since  2.3.0
     */
    public const LANG_PK = 'id_page_section';

    /**
     * The translated columns, kept in the language tables.
     *
     * @var list<string>
     * @since  2.3.0
     */
    public const TEXTS = ['title', 'body'];

    /**
     * The categories a section applies to, by id.
     *
     * @since  2.3.0
     */
    public const CATEGORIES = '#__alfa_page_section_categories';

    /**
     * The keys the product page gives its own sections: no page section takes one of them.
     *
     * @var list<string>
     * @since  2.3.0
     */
    public const RESERVED = ['description', 'specifications'];

    /**
     * The longest key.
     *
     * @since  2.3.0
     */
    public const KEY_LENGTH = 64;

    /**
     * The label of the work a committed write of the sections leaves: the pages Joomla's page cache stored, dropped.
     *
     * @since  2.3.0
     */
    public const STORED_PAGES_DROPPED = 'the stored pages dropped after a change of the sections';

    /**
     * The published sections read in this request, by language.
     *
     * @var array<string, list<array{id: int, key: string, type: string, field_id: int, placement: string, access: int, publish_up: string|null, publish_down: string|null, title: string, body: string, categories: list<int>}>>
     * @since  2.3.0
     */
    private static array $published = [];

    /**
     * A key as the page uses it: lower-case letters, digits and hyphens, at most 64 characters; '' when nothing of it
     * is left.
     *
     * @param string $key The key as typed or stored.
     *
     * @since  2.3.0
     */
    public static function key(string $key): string
    {
        $key = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(trim($key))), '-');

        return rtrim(substr($key, 0, self::KEY_LENGTH), '-');
    }

    /**
     * Whether the product page gives a key to a section of its own: the description, the specifications, and own-<id>
     * for a product's section of its own.
     *
     * @param string $key The key.
     *
     * @since  2.3.0
     */
    public static function reserved(string $key): bool
    {
        return \in_array($key, self::RESERVED, true) || preg_match('/^own-\d+$/', $key) === 1;
    }

    /**
     * The key a section may take: the one asked when no other section holds it and the page does not give it, else the
     * first of it with -2, -3 ... after it that is free. Never another section's key.
     *
     * @param DatabaseInterface $db The database.
     * @param string $key The key asked, normalised ({@see self::key()}), not empty.
     * @param int $id The section that takes it (0 for a new one).
     *
     * @since  2.3.0
     */
    public static function freeKey(DatabaseInterface $db, string $key, int $id): string
    {
        // The counter is put after the key; own-<id> would only count on, so it gets a word of its own first.
        $candidate = preg_match('/^own-\d+$/', $key) === 1 ? $key . '-section' : $key;

        while (self::reserved($candidate) || self::heldByAnother(db: $db, key: $candidate, id: $id)) {
            $next = StringHelper::increment($candidate, 'dash');

            // A key at its full length makes room for its counter.
            if (\strlen($next) > self::KEY_LENGTH) {
                $base = rtrim(substr($candidate, 0, self::KEY_LENGTH - 4), '-');
                $next = StringHelper::increment($base, 'dash');
            }

            $candidate = $next;
        }

        return $candidate;
    }

    /**
     * The published page sections, in their order, each with its placement, its publishing dates, its access level, its
     * title and body in the request's language (the default language where it has none) and the categories it applies
     * to: read once per request and language, whatever their dates and access level.
     *
     * @param DatabaseInterface $db The database.
     *
     * @return list<array{id: int, key: string, type: string, field_id: int, placement: string, access: int, publish_up: string|null, publish_down: string|null, title: string, body: string, categories: list<int>}>
     *
     * @since  2.3.0
     */
    public static function published(DatabaseInterface $db): array
    {
        $language = MultilingualHelper::getCurrentLanguageTag();

        if (isset(self::$published[$language])) {
            return self::$published[$language];
        }

        $query = $db->getQuery(true)
            ->select($db->quoteName(['a.id', 'a.section_key', 'a.type', 'a.field_id', 'a.placement', 'a.access', 'a.publish_up', 'a.publish_down']))
            ->from($db->quoteName(self::TABLE, 'a'))
            ->where($db->quoteName('a.state') . ' = 1')
            ->order($db->quoteName('a.ordering') . ' ASC, ' . $db->quoteName('a.id') . ' ASC');

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     self::TABLE,
            langPrimaryColumn: self::LANG_PK,
            fields:            self::TEXTS,
        );

        $rows = $db->setQuery($query)->loadObjectList() ?: [];
        $categories = [];

        if ($rows !== []) {
            foreach ($db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['page_section_id', 'category_id']))
                    ->from($db->quoteName(self::CATEGORIES))
                    ->whereIn($db->quoteName('page_section_id'), array_map(static fn (object $row): int => (int) $row->id, $rows)),
            )->loadObjectList() ?: [] as $link) {
                $categories[(int) $link->page_section_id][] = (int) $link->category_id;
            }
        }

        $out = [];

        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row->id,
                'key' => (string) $row->section_key,
                'type' => (string) $row->type,
                'field_id' => (int) $row->field_id,
                'placement' => PageSectionPlacement::of((string) $row->placement)->value,
                'access' => (int) $row->access,
                'publish_up' => self::moment($row->publish_up),
                'publish_down' => self::moment($row->publish_down),
                'title' => (string) ($row->title ?? ''),
                'body' => (string) ($row->body ?? ''),
                'categories' => $categories[(int) $row->id] ?? [],
            ];
        }

        return self::$published[$language] = $out;
    }

    /**
     * The published page sections a product shows to a visitor now, in their order ({@see self::shownOf()}).
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $categoryIds The product's categories.
     * @param list<int> $levels The visitor's viewing access levels (User::getAuthorisedViewLevels()).
     * @param string|null $now The moment, UTC `Y-m-d H:i:s`; the catalogue's clock when omitted.
     *
     * @return list<array{id: int, key: string, type: string, field_id: int, placement: string, access: int, publish_up: string|null, publish_down: string|null, title: string, body: string, categories: list<int>}>
     *
     * @since  2.3.0
     */
    public static function forItem(DatabaseInterface $db, array $categoryIds, array $levels, ?string $now = null): array
    {
        return self::shownOf(sections: self::published(db: $db), categoryIds: $categoryIds, levels: $levels, now: $now ?? ActiveDateCondition::now());
    }

    /**
     * Of these sections, in their order, those a product of these categories shows to a visitor with these access
     * levels at this moment: a section that names none of the categories or one of the product's, whose access level
     * is one of the visitor's, and whose publishing dates hold the moment (begun: no start, or a start at or before
     * it; not ended: no end, or an end at or after it).
     *
     * @param list<array> $sections Sections as {@see self::published()} reads them.
     * @param list<int> $categoryIds The product's categories.
     * @param list<int> $levels The visitor's viewing access levels.
     * @param string $now The moment, UTC `Y-m-d H:i:s`.
     *
     * @return list<array>
     *
     * @since  2.3.0
     */
    public static function shownOf(array $sections, array $categoryIds, array $levels, string $now): array
    {
        return array_values(array_filter(
            self::reaching(sections: $sections, categoryIds: $categoryIds, levels: $levels),
            static fn (array $section): bool => ($section['publish_up'] === null || $section['publish_up'] <= $now)
                && ($section['publish_down'] === null || $section['publish_down'] >= $now),
        ));
    }

    /**
     * The next moment after now one of the published sections a product shows to a visitor begins or ends
     * ({@see self::nextChangeOf()}); null when none does.
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $categoryIds The product's categories.
     * @param list<int> $levels The visitor's viewing access levels.
     * @param string|null $now The moment, UTC `Y-m-d H:i:s`; the catalogue's clock when omitted.
     *
     * @return string|null UTC `Y-m-d H:i:s`.
     *
     * @since  2.3.0
     */
    public static function nextChange(DatabaseInterface $db, array $categoryIds, array $levels, ?string $now = null): ?string
    {
        return self::nextChangeOf(sections: self::published(db: $db), categoryIds: $categoryIds, levels: $levels, now: $now ?? ActiveDateCondition::now());
    }

    /**
     * Of these sections, those a product of these categories shows to a visitor with these access levels whatever the
     * moment: the next moment at which one of them begins or ends, a start after this moment or an end at or after it
     * (a section is shown at its end and not after). Null when none begins or ends after it.
     *
     * @param list<array> $sections Sections as {@see self::published()} reads them.
     * @param list<int> $categoryIds The product's categories.
     * @param list<int> $levels The visitor's viewing access levels.
     * @param string $now The moment, UTC `Y-m-d H:i:s`.
     *
     * @return string|null UTC `Y-m-d H:i:s`.
     *
     * @since  2.3.0
     */
    public static function nextChangeOf(array $sections, array $categoryIds, array $levels, string $now): ?string
    {
        $next = null;

        foreach (self::reaching(sections: $sections, categoryIds: $categoryIds, levels: $levels) as $section) {
            $start = $section['publish_up'];
            $end = $section['publish_down'];

            foreach ([$start !== null && $start > $now ? $start : null, $end !== null && $end >= $now ? $end : null] as $moment) {
                if ($moment !== null && ($next === null || $moment < $next)) {
                    $next = $moment;
                }
            }
        }

        return $next;
    }

    /**
     * Forget what was read, for a process that changes the sections and reads them again.
     *
     * @since  2.3.0
     */
    public static function forget(): void
    {
        self::$published = [];
    }

    /**
     * Of these sections, those a product of these categories shows to a visitor with these access levels, whatever
     * their dates: a section that names none of the categories or one of the product's, whose access level is one of
     * the visitor's.
     *
     * @param list<array> $sections The sections.
     * @param list<int> $categoryIds The product's categories.
     * @param list<int> $levels The visitor's viewing access levels.
     *
     * @return list<array>
     *
     * @since  2.3.0
     */
    private static function reaching(array $sections, array $categoryIds, array $levels): array
    {
        $categoryIds = array_map('intval', $categoryIds);
        $levels = array_map('intval', $levels);

        return array_values(array_filter(
            $sections,
            static fn (array $section): bool => ($section['categories'] === [] || array_intersect($section['categories'], $categoryIds) !== [])
                && \in_array((int) $section['access'], $levels, true),
        ));
    }

    /**
     * A stored publishing date as the sections compare it, UTC `Y-m-d H:i:s`; null for no bound (NULL, or the zero
     * date of a row written by hand).
     *
     * @param mixed $value The stored value.
     *
     * @since  2.3.0
     */
    private static function moment(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' || (int) $value <= 0 ? null : substr($value, 0, 19);
    }

    /**
     * Whether another section than this one holds the key.
     *
     * @param DatabaseInterface $db The database.
     * @param string $key The key.
     * @param int $id The section asking (0 for a new one).
     *
     * @since  2.3.0
     */
    private static function heldByAnother(DatabaseInterface $db, string $key, int $id): bool
    {
        $holder = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName(self::TABLE))
                ->where($db->quoteName('section_key') . ' = :key')
                ->where($db->quoteName('id') . ' <> :id')
                ->bind(':key', $key)
                ->bind(':id', $id, ParameterType::INTEGER),
            0,
            1,
        )->loadResult();

        return $holder !== null;
    }
}
