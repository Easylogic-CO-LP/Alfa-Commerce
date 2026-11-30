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
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\String\StringHelper;

/**
 * The page sections of the shop (the Page sections screen): rows of `#__alfa_page_sections`, each with a key, a type
 * ({@see PageSectionType}), the informational field a field section shows, its title and body per language in the
 * language tables `#__alfa_page_sections_<lang>`, and the categories it applies to in `#__alfa_page_section_categories`
 * (none = every product). The order of the rows is the order the product page shows them in, after the description
 * and the specifications. A product's own section replaces one of them by its id (ItemSections).
 *
 * The storefront reads the published ones once per request and language ({@see self::published()}), and picks those
 * a product's categories admit ({@see self::forItem()}).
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
     * The published sections read in this request, by language.
     *
     * @var array<string, list<array{id: int, key: string, type: string, field_id: int, title: string, body: string, categories: list<int>}>>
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
     * The published page sections, in their order, each with its title and body in the request's language (the
     * default language where it has none) and the categories it applies to: read once per request and language.
     *
     * @param DatabaseInterface $db The database.
     *
     * @return list<array{id: int, key: string, type: string, field_id: int, title: string, body: string, categories: list<int>}>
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
            ->select($db->quoteName(['a.id', 'a.section_key', 'a.type', 'a.field_id']))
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
                'title' => (string) ($row->title ?? ''),
                'body' => (string) ($row->body ?? ''),
                'categories' => $categories[(int) $row->id] ?? [],
            ];
        }

        return self::$published[$language] = $out;
    }

    /**
     * The published page sections a product shows, in their order: those that name none of the categories, and those
     * that name one of the product's.
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $categoryIds The product's categories.
     *
     * @return list<array{id: int, key: string, type: string, field_id: int, title: string, body: string, categories: list<int>}>
     *
     * @since  2.3.0
     */
    public static function forItem(DatabaseInterface $db, array $categoryIds): array
    {
        $categoryIds = array_map('intval', $categoryIds);

        return array_values(array_filter(
            self::published(db: $db),
            static fn (array $section): bool => $section['categories'] === [] || array_intersect($section['categories'], $categoryIds) !== [],
        ));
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
