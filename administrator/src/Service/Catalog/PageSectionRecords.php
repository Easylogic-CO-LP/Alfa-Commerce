<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\FreeName;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * The page sections of the shop (the Page sections screen): rows of `#__alfa_page_sections`, each with a key (a label
 * for the screen), its placement on the product page ({@see PageSectionPlacement}), its publishing dates, its viewing
 * access level, its title and body per language in the language tables `#__alfa_page_sections_<lang>`, the categories
 * it applies to in `#__alfa_page_section_categories` (none = every product), whether those reach the categories below
 * them (with_subcategories), and the categories it is not shown in, with those below them, in
 * `#__alfa_page_section_excluded_categories`. The body is a text with variables ({afield 3}, {aproduct weight},
 * {ashipping}) each product fills with its own. The order of the rows is the order the product page shows them in at
 * each place: under the product after the description and the specifications, or at the place a placement names. A
 * product's own section replaces one of them by its id (ItemSections).
 *
 * The storefront reads the published ones once per request and language ({@see self::published()}), whatever their
 * dates and access level, so the read is the same for every visitor and every moment of the request; it picks those a
 * product's categories admit, the visitor's access levels include and whose dates hold the moment when it asks
 * ({@see self::forItem()}), and the next moment one of them begins or ends ({@see self::nextChange()}), which the
 * product page's caching follows. The form counts the published products a section reaches before it is saved
 * ({@see self::reachCount()}), and its Reach and the products list list them ({@see self::reachSql()}), by the same
 * rule: its categories admit the product, and the product does not hide it on its Sections tab (a row of
 * ItemSections that replaces it with Hide this section on this product), as its page does not show it then. A row that
 * replaces it with a text of its own keeps the product: the section's place shows that text.
 *
 * A section's categories, for example Clothes, with the subcategories: a jumper in Clothes > Knitwear shows it. Without
 * them: only the products of Clothes itself. Except Gift cards: a product of Gift cards, or of Gift cards > Digital,
 * does not show it, whatever its other categories.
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
     * The categories a section is not shown in, with those below them, by id.
     *
     * @since  2.3.0
     */
    public const EXCLUDED = '#__alfa_page_section_excluded_categories';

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
     * What a key of digits alone takes before it, so it never reads as a section's number ({@see self::key()}).
     *
     * @since  2.3.0
     */
    public const NUMBER_KEY_PREFIX = 'section-';

    /**
     * The label of the work a committed write of the sections leaves: the pages Joomla's page cache stored, dropped.
     *
     * @since  2.3.0
     */
    public const STORED_PAGES_DROPPED = 'the stored pages dropped after a change of the sections';

    /**
     * The published sections read in this request, by language.
     *
     * @var array<string, list<array<string, mixed>>>
     * @since  2.3.0
     */
    private static array $published = [];

    /**
     * The categories' parents read in this request (id => parent id), read once when a section needs them.
     *
     * @var array<int, int>|null
     * @since  2.3.0
     */
    private static ?array $parents = null;

    /**
     * A key as the page uses it: lower-case letters, digits and hyphens, at most 64 characters, never digits alone;
     * '' when nothing of it is left. Digits alone name a section by its number in a text's code ({asection 164}), so
     * such a key takes section- before it: 2026 is kept as section-2026, Delivery 2026 as delivery-2026.
     *
     * @param string $key The key as typed or stored.
     *
     * @since  2.3.0
     */
    public static function key(string $key): string
    {
        $key = self::readsAsNumber($key) ? self::NUMBER_KEY_PREFIX . self::slug($key) : self::slug($key);

        return rtrim(substr($key, 0, self::KEY_LENGTH), '-');
    }

    /**
     * Whether a key as typed is digits alone once written as the page writes keys, so a text's code would read it as a
     * section's number: 2026 and " 2026 " do, Delivery 2026 does not. {@see self::key()} gives such a key section-.
     *
     * @param string $key The key as typed or stored.
     *
     * @since  2.3.0
     */
    public static function readsAsNumber(string $key): bool
    {
        return preg_match('/^\d+$/', self::slug($key)) === 1;
    }

    /**
     * A key in lower-case letters, digits and hyphens, nothing else, before its length and its digits are weighed.
     *
     * @param string $key The key as typed or stored.
     *
     * @since  2.3.0
     */
    private static function slug(string $key): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(trim($key))), '-');
    }

    /**
     * How a section is printed by its own number, whatever its placement: its code for a product's text and the call
     * for a template override; a product's own section by own-<id>. A section not saved yet has no number: id 0, code
     * and call '', and the screen says they come with the save.
     *
     *   section 164      -> code {asection 164}, call PageSections::one($this->item, 164)
     *   own section 5    -> code {asection own-5}, call PageSections::one($this->item, 'own-5')
     *
     * @param int $id The section's number, 0 for one not saved yet.
     * @param bool $own Whether it is a product's own section, named own-<id>.
     *
     * @return array{id: int, code: string, call: string}
     *
     * @since  2.3.0
     */
    public static function printedBy(int $id, bool $own = false): array
    {
        $id = max(0, $id);

        return [
            'id' => $id,
            'code' => $id > 0 ? TextTokens::sectionCode(section: $own ? 'own-' . $id : $id) : '',
            'call' => $id > 0 ? 'PageSections::one($this->item, ' . ($own ? "'own-" . $id . "'" : $id) . ')' : '',
        ];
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
     * first of it with -2, -3 ... after it that is free. Never another section's key. The counter always goes after the
     * key: a number the key ends in (a year, a code: offers-2026) is the key's own and is never counted on.
     *
     * @param DatabaseInterface $db The database.
     * @param string $key The key asked, normalised ({@see self::key()}), not empty.
     * @param int $id The section that takes it (0 for a new one).
     *
     * @since  2.3.0
     */
    public static function freeKey(DatabaseInterface $db, string $key, int $id): string
    {
        return FreeName::after(
            name: $key,
            taken: static fn (string $candidate): bool => self::reserved($candidate) || self::heldByAnother(db: $db, key: $candidate, id: $id),
            limit: self::KEY_LENGTH,
        );
    }

    /**
     * The published page sections, in their order, each with its placement, its publishing dates, its access level,
     * the categories it applies to, whether they reach their subcategories, the categories it is not shown in, and its
     * title and body in the request's language (title, body) and in the shop's default language (default_title,
     * default_body) apart, '' where a language has none: which of them a page shows is the page's to weigh with a
     * product's own section ({@see SectionTexts}). Read once per request and language, whatever their dates and access
     * level.
     *
     * @param DatabaseInterface $db The database.
     *
     * @return list<array{id: int, key: string, placement: string, access: int, publish_up: string|null, publish_down: string|null, with_subcategories: bool, categories: list<int>, excluded: list<int>, title: string, body: string, default_title: string, default_body: string}>
     *
     * @since  2.3.0
     */
    public static function published(DatabaseInterface $db): array
    {
        $language = MultilingualHelper::getCurrentLanguageTag();

        if (isset(self::$published[$language])) {
            return self::$published[$language];
        }

        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['a.id', 'a.section_key', 'a.placement', 'a.access', 'a.publish_up', 'a.publish_down', 'a.with_subcategories']))
                ->from($db->quoteName(self::TABLE, 'a'))
                ->where($db->quoteName('a.state') . ' = 1')
                ->order($db->quoteName('a.ordering') . ' ASC, ' . $db->quoteName('a.id') . ' ASC'),
        )->loadObjectList() ?: [];

        $ids = array_map(static fn (object $row): int => (int) $row->id, $rows);
        $categories = self::links(db: $db, table: self::CATEGORIES, ids: $ids);
        $excluded = self::links(db: $db, table: self::EXCLUDED, ids: $ids);
        $texts = SectionTexts::of(db: $db, table: self::TABLE, langPk: self::LANG_PK, ids: $ids);
        $out = [];

        foreach ($rows as $row) {
            $id = (int) $row->id;
            $out[] = [
                'id' => $id,
                'key' => (string) $row->section_key,
                'placement' => PageSectionPlacement::of((string) $row->placement)->value,
                'access' => (int) $row->access,
                'publish_up' => self::moment($row->publish_up),
                'publish_down' => self::moment($row->publish_down),
                'with_subcategories' => (int) $row->with_subcategories === 1,
                'categories' => $categories[$id] ?? [],
                'excluded' => $excluded[$id] ?? [],
            ] + ($texts[$id] ?? ['title' => '', 'body' => '', 'default_title' => '', 'default_body' => '']);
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
     * @return list<array<string, mixed>> As {@see self::published()} reads them.
     *
     * @since  2.3.0
     */
    public static function forItem(DatabaseInterface $db, array $categoryIds, array $levels, ?string $now = null): array
    {
        return self::shownOf(sections: self::published(db: $db), categoryIds: $categoryIds, levels: $levels, now: $now ?? ActiveDateCondition::now());
    }

    /**
     * Of these sections, in their order, those a product of these categories shows to a visitor with these access
     * levels at this moment: a section its categories reach ({@see self::reaches()}), whose access level is one of the
     * visitor's, and whose publishing dates hold the moment (begun: no start, or a start at or before it; not ended:
     * no end, or an end at or after it).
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
        self::$parents = null;
    }

    /**
     * Whether a section's categories reach a product of these categories: a section that names none, or one of the
     * product's, or with the subcategories one above one of the product's; and none of the categories it is not shown
     * in is one of the product's or above one of them ({@see self::refusalOf()}).
     *
     * @param array $section The section (categories, with_subcategories, excluded).
     * @param list<int> $categoryIds The product's categories.
     * @param array<int, int>|null $parents The categories' parents (id => parent id); read when a section needs them
     *                                      and none are given.
     *
     * @since  2.3.0
     */
    public static function reaches(array $section, array $categoryIds, ?array $parents = null): bool
    {
        return self::refusalOf(section: $section, categoryIds: $categoryIds, parents: $parents) === null;
    }

    /**
     * Why a section's categories do not reach a product of these categories, the one judge of {@see self::reaches()}:
     * the categories it is not shown in that hold the product (one of its categories, or one above them), which win
     * whatever it names; else, when it names categories and the product is in none of them (with the subcategories:
     * in none of them nor below one), the categories it names. Null when the section reaches the product. A section's
     * Try on a product names them.
     *
     * @param array $section The section (categories, with_subcategories, excluded).
     * @param list<int> $categoryIds The product's categories.
     * @param array<int, int>|null $parents The categories' parents (id => parent id); read when a section needs them
     *                                      and none are given.
     *
     * @return array{excluded: list<int>, named: list<int>}|null
     *
     * @since  2.3.0
     */
    public static function refusalOf(array $section, array $categoryIds, ?array $parents = null): ?array
    {
        $categoryIds = array_values(array_unique(array_map('intval', $categoryIds)));
        $named = array_values(array_map('intval', (array) ($section['categories'] ?? [])));
        $excluded = array_values(array_map('intval', (array) ($section['excluded'] ?? [])));
        $withSubcategories = !empty($section['with_subcategories']);
        $lineage = [];

        if ($excluded !== [] || ($named !== [] && $withSubcategories)) {
            $lineage = self::withAncestors(categoryIds: $categoryIds, parents: $parents ?? self::parents());
        }

        $holding = array_values(array_intersect($excluded, $lineage));

        if ($holding !== []) {
            return ['excluded' => $holding, 'named' => []];
        }

        if ($named === [] || array_intersect($named, $withSubcategories ? $lineage : $categoryIds) !== []) {
            return null;
        }

        return ['excluded' => [], 'named' => $named];
    }

    /**
     * These categories with every category above them and, with the subcategories, every category below them: the
     * categories whose products, or whose fields, a section of these categories may meet.
     *
     * @param list<int> $categoryIds The categories.
     * @param bool $withSubcategories Whether the categories below them count.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    public static function lineage(array $categoryIds, bool $withSubcategories): array
    {
        $categoryIds = array_values(array_unique(array_filter(array_map('intval', $categoryIds), static fn (int $id): bool => $id > 0)));
        $out = self::withAncestors(categoryIds: $categoryIds, parents: self::parents());

        if ($withSubcategories) {
            $out = array_values(array_unique(array_merge($out, self::withDescendants(categoryIds: $categoryIds, children: self::children()))));
        }

        return $out;
    }

    /**
     * How many published products a section of these categories reaches ({@see self::reaches()}) and shows on, whatever
     * its dates and access level: what the form says before it is saved, Shown on 128 products.
     *
     * @param DatabaseInterface $db The database.
     * @param int $sectionId The section, 0 while it is new: the products that hide it are left out.
     * @param list<int> $categories The categories it applies to (none = every product).
     * @param bool $withSubcategories Whether they reach the categories below them.
     * @param list<int> $excluded The categories it is not shown in.
     *
     * @since  2.3.0
     */
    public static function reachCount(DatabaseInterface $db, int $sectionId, array $categories, bool $withSubcategories, array $excluded): int
    {
        return (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__alfa_items', 'a'))
                ->where($db->quoteName('a.state') . ' = 1')
                ->where(self::reachSql(db: $db, sectionId: $sectionId, categories: $categories, withSubcategories: $withSubcategories, excluded: $excluded, itemId: $db->quoteName('a.id'))),
        )->loadResult();
    }

    /**
     * The condition a product meets when a section of these categories reaches it ({@see self::reaches()}) and its page
     * shows it, over the product's id: the products list's filter by a section, the section's Reach and the form's
     * count. A product whose own row hides the section ({@see ItemSections::HIDDEN}) does not meet it, as its page
     * leaves the section out; one whose row replaces it with its own text does.
     *
     * @param DatabaseInterface $db The database.
     * @param int $sectionId The section, 0 while it is new (no product can hide it yet).
     * @param list<int> $categories The categories it applies to (none = every product).
     * @param bool $withSubcategories Whether they reach the categories below them.
     * @param list<int> $excluded The categories it is not shown in.
     * @param string $itemId The product's id, quoted (a.id).
     *
     * @since  2.3.0
     */
    public static function reachSql(DatabaseInterface $db, int $sectionId, array $categories, bool $withSubcategories, array $excluded, string $itemId): string
    {
        $categories = array_values(array_unique(array_filter(array_map('intval', $categories), static fn (int $id): bool => $id > 0)));
        $excluded = array_values(array_unique(array_filter(array_map('intval', $excluded), static fn (int $id): bool => $id > 0)));
        $children = ($excluded !== [] || ($categories !== [] && $withSubcategories)) ? self::children() : [];
        $in = static fn (array $ids): string => 'SELECT ' . $db->quoteName('ic.item_id') . ' FROM ' . $db->quoteName('#__alfa_items_categories', 'ic')
            . ' WHERE ' . $db->quoteName('ic.category_id') . ' IN (' . implode(',', $ids) . ')';
        $where = [];

        if ($categories !== []) {
            $where[] = $itemId . ' IN (' . $in($withSubcategories ? self::withDescendants(categoryIds: $categories, children: $children) : $categories) . ')';
        }

        if ($excluded !== []) {
            $where[] = $itemId . ' NOT IN (' . $in(self::withDescendants(categoryIds: $excluded, children: $children)) . ')';
        }

        // The products that hide it on their Sections tab: their page leaves it out.
        if ($sectionId > 0) {
            $where[] = 'NOT EXISTS (SELECT 1 FROM ' . $db->quoteName(ItemSections::TABLE, 'hs')
                . ' WHERE ' . $db->quoteName('hs.item_id') . ' = ' . $itemId
                . ' AND ' . $db->quoteName('hs.' . ItemSections::REPLACES) . ' = ' . $sectionId
                . ' AND ' . $db->quoteName('hs.' . ItemSections::HIDDEN) . ' = 1)';
        }

        return $where === [] ? '1 = 1' : '(' . implode(' AND ', $where) . ')';
    }

    /**
     * The categories a section is stored with: those it applies to and those it is not shown in, and whether the first
     * reach their subcategories. A section that does not exist has none and reaches them.
     *
     * @param DatabaseInterface $db The database.
     * @param int $id The section.
     *
     * @return array{categories: list<int>, with_subcategories: bool, excluded: list<int>}
     *
     * @since  2.3.0
     */
    public static function storedReach(DatabaseInterface $db, int $id): array
    {
        return self::storedReaches(db: $db, ids: [$id])[$id] ?? ['categories' => [], 'with_subcategories' => true, 'excluded' => []];
    }

    /**
     * Every page section, whatever its state, in the order of the list: id, key, state, publishing dates, placement,
     * and the categories it is stored with ({@see self::storedReaches()}). What the administrator's pickers of a page
     * section weigh ({@see self::pickerReason()}). Three statements.
     *
     * @param DatabaseInterface $db The database.
     *
     * @return list<array{id: int, key: string, state: int, placement: string, publish_up: string|null, publish_down: string|null, categories: list<int>, with_subcategories: bool, excluded: list<int>}>
     *
     * @since  2.3.0
     */
    public static function every(DatabaseInterface $db): array
    {
        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'section_key', 'state', 'placement', 'publish_up', 'publish_down']))
                ->from($db->quoteName(self::TABLE))
                ->order($db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' ASC'),
        )->loadObjectList() ?: [];
        $reaches = self::storedReaches(db: $db, ids: array_map(static fn (object $row): int => (int) $row->id, $rows));
        $out = [];

        foreach ($rows as $row) {
            $id = (int) $row->id;
            $out[] = [
                'id' => $id,
                'key' => (string) $row->section_key,
                'state' => (int) $row->state,
                'placement' => (string) $row->placement,
                'publish_up' => self::moment($row->publish_up),
                'publish_down' => self::moment($row->publish_down),
            ] + $reaches[$id];
        }

        return $out;
    }

    /**
     * The names the administrator's pickers give the page sections, by id: the title in the administrator's language
     * and the key, "Delivery (delivery)". A section without a title is named by its one variable (Shipping methods for
     * {ashipping}), else by its key. Of the sections asked, or of every one.
     *
     * @param DatabaseInterface $db The database.
     * @param list<int>|null $ids The sections; null for every one.
     *
     * @return array<int, string>
     *
     * @since  2.3.0
     */
    public static function pickerNames(DatabaseInterface $db, ?array $ids = null): array
    {
        $query = $db->getQuery(true)
            ->select($db->quoteName(['a.id', 'a.section_key']))
            ->from($db->quoteName(self::TABLE, 'a'))
            ->order($db->quoteName('a.ordering') . ' ASC, ' . $db->quoteName('a.id') . ' ASC');

        if ($ids !== null) {
            $ids = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));

            if ($ids === []) {
                return [];
            }

            $query->whereIn($db->quoteName('a.id'), $ids);
        }

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     self::TABLE,
            langPrimaryColumn: self::LANG_PK,
            fields:            ['title'],
        );

        $rows = $db->setQuery($query)->loadObjectList() ?: [];
        $untitled = array_map(
            static fn (object $row): int => (int) $row->id,
            array_filter($rows, static fn (object $row): bool => trim((string) ($row->title ?? '')) === ''),
        );
        $texts = SectionTexts::of(db: $db, table: self::TABLE, langPk: self::LANG_PK, ids: $untitled);
        $names = [];

        foreach ($rows as $row) {
            $title = trim((string) ($row->title ?? ''));
            $body = (string) ($texts[(int) $row->id]['default_body'] ?? '');
            $title = $title !== '' ? $title : ($body !== '' ? SectionVariables::untitled(db: $db, body: $body) : '');
            $names[(int) $row->id] = ($title !== '' ? $title : (string) $row->section_key) . ' (' . $row->section_key . ')';
        }

        return $names;
    }

    /**
     * Why a picker of the page section a product's row replaces marks a section, by the one rule of the record pickers
     * ({@see RecordPickerPolicy}): archived or in the trash first; then, when the product's categories are known, a
     * section whose categories do not reach them ({@see self::reaches()}), which a product's row cannot turn on and
     * whose place it takes only once they do; then unpublished, then outside its dates. Null for a section the product
     * shows by its categories, published within its dates.
     *
     * @param array $section The section, as {@see self::every()} reads one.
     * @param list<int>|null $categoryIds The product's categories; null when they are not known.
     * @param string|null $now The moment (UTC); the catalogue's clock when omitted.
     *
     * @return string|null One of RecordPickerPolicy's reasons, or null.
     *
     * @since  2.3.0
     */
    public static function pickerReason(array $section, ?array $categoryIds, ?string $now = null): ?string
    {
        $own = RecordPickerPolicy::stateReason(
            state: (int) ($section['state'] ?? 1),
            publishUp: $section['publish_up'] ?? null,
            publishDown: $section['publish_down'] ?? null,
            now: $now,
        );

        if ($own === RecordPickerPolicy::TRASHED || $own === RecordPickerPolicy::ARCHIVED) {
            return $own;
        }

        if ($categoryIds !== null && !self::reaches(section: $section, categoryIds: $categoryIds)) {
            return RecordPickerPolicy::NOT_APPLYING;
        }

        return $own;
    }

    /**
     * The categories these sections are stored with, by id: those each applies to and those it is not shown in, and
     * whether the first reach their subcategories. A section that does not exist is left out. Three statements.
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $ids The sections.
     *
     * @return array<int, array{categories: list<int>, with_subcategories: bool, excluded: list<int>}>
     *
     * @since  2.3.0
     */
    public static function storedReaches(DatabaseInterface $db, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $with = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'with_subcategories']))
                ->from($db->quoteName(self::TABLE))
                ->whereIn($db->quoteName('id'), $ids),
        )->loadObjectList() ?: [];
        $categories = self::links(db: $db, table: self::CATEGORIES, ids: $ids);
        $excluded = self::links(db: $db, table: self::EXCLUDED, ids: $ids);
        $out = [];

        foreach ($with as $row) {
            $id = (int) $row->id;
            $out[$id] = [
                'categories' => $categories[$id] ?? [],
                'with_subcategories' => (int) $row->with_subcategories === 1,
                'excluded' => $excluded[$id] ?? [],
            ];
        }

        return $out;
    }

    /**
     * Of these sections, those a product of these categories shows to a visitor with these access levels, whatever
     * their dates: a section its categories reach ({@see self::reaches()}), whose access level is one of the
     * visitor's.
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
        $levels = array_map('intval', $levels);

        return array_values(array_filter(
            $sections,
            static fn (array $section): bool => \in_array((int) $section['access'], $levels, true)
                && self::reaches(section: $section, categoryIds: $categoryIds),
        ));
    }

    /**
     * The rows of a table of the sections' categories, by section.
     *
     * @param DatabaseInterface $db The database.
     * @param string $table {@see self::CATEGORIES} or {@see self::EXCLUDED}.
     * @param list<int> $ids The sections.
     *
     * @return array<int, list<int>>
     *
     * @since  2.3.0
     */
    private static function links(DatabaseInterface $db, string $table, array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));
        $out = [];

        if ($ids === []) {
            return $out;
        }

        foreach ($db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['page_section_id', 'category_id']))
                ->from($db->quoteName($table))
                ->whereIn($db->quoteName('page_section_id'), $ids),
        )->loadObjectList() ?: [] as $link) {
            $out[(int) $link->page_section_id][] = (int) $link->category_id;
        }

        return $out;
    }

    /**
     * Every category's parent, read once per request ({@see RecordPickerPolicy::categoryTree()}).
     *
     * @return array<int, int>
     *
     * @since  2.3.0
     */
    private static function parents(): array
    {
        return self::$parents ??= array_map(static fn (array $node): int => $node['parent'], RecordPickerPolicy::categoryTree());
    }

    /**
     * Every category's children, from the parents.
     *
     * @return array<int, list<int>>
     *
     * @since  2.3.0
     */
    private static function children(): array
    {
        $children = [];

        foreach (self::parents() as $id => $parent) {
            $children[$parent][] = $id;
        }

        return $children;
    }

    /**
     * These categories and every category above them, each once, a chain that loops ending where it loops.
     *
     * @param list<int> $categoryIds The categories.
     * @param array<int, int> $parents The categories' parents.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    private static function withAncestors(array $categoryIds, array $parents): array
    {
        $seen = [];

        foreach ($categoryIds as $id) {
            while ($id > 0 && !isset($seen[$id])) {
                $seen[$id] = true;
                $id = (int) ($parents[$id] ?? 0);
            }
        }

        return array_keys($seen);
    }

    /**
     * These categories and every category below them, each once.
     *
     * @param list<int> $categoryIds The categories.
     * @param array<int, list<int>> $children The categories' children.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    private static function withDescendants(array $categoryIds, array $children): array
    {
        $seen = array_fill_keys($categoryIds, true);
        $queue = $categoryIds;

        while ($queue !== []) {
            foreach ($children[array_shift($queue)] ?? [] as $child) {
                if (!isset($seen[$child])) {
                    $seen[$child] = true;
                    $queue[] = $child;
                }
            }
        }

        return array_keys($seen);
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
