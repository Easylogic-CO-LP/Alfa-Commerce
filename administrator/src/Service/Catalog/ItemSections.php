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
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * A product's own sections of its page (its Sections tab): rows of `#__alfa_item_sections` with their texts in the
 * language tables `#__alfa_item_sections_<lang>`, the way every translated record keeps its texts. A row that names a
 * page section (the Page sections screen, {@see PageSectionRecords}) by its id replaces it on the product's page, in its
 * place, with its own title and body where they are written and the page section's own where they are empty, or hides
 * it on that page when its switch says so ({@see self::HIDDEN}); a row that names none is a section of its own, shown
 * where its place on the page says ({@see self::PLACEMENT}): with the sections under the product by default, after the
 * page sections there, or at one of the places a page section can take, as a small block after the page sections
 * placed there. The rows keep the order of the tab, which the operator drags. The storefront reads them through
 * {@see \Alfa\Component\Alfa\Site\Helper\PageSections}.
 *
 * The save asks {@see self::ensureSchema()} before its transaction (the language tables are DDL, which commits
 * implicitly) and writes {@see self::replace()} inside it; a deleted product's rows go with it
 * ({@see self::deleteFor()}), and so do the rows that replace a deleted page section ({@see self::deleteReplacing()}).
 *
 * @since  2.3.0
 */
final class ItemSections
{
    /**
     * The table of a product's own sections.
     *
     * @since  2.3.0
     */
    public const TABLE = '#__alfa_item_sections';

    /**
     * The primary column of the language tables.
     *
     * @since  2.3.0
     */
    public const LANG_PK = 'id_item_section';

    /**
     * The translated columns, kept in the language tables.
     *
     * @var list<string>
     * @since  2.3.0
     */
    public const TEXTS = ['title', 'body'];

    /**
     * The row's field that names the page section it replaces.
     *
     * @since  2.3.0
     */
    public const REPLACES = 'page_section_id';

    /**
     * The row's switch that hides the page section it replaces on the product's page (1), whatever its texts say.
     *
     * @since  2.3.0
     */
    public const HIDDEN = 'hidden';

    /**
     * The row's place on the product page ({@see PageSectionPlacement}), for a section of its own: a row that replaces a
     * page section is shown in that section's place and keeps {@see PageSectionPlacement::Sections} here.
     *
     *   an own section Gift wrapping, placed Under the price  -> price: a small block under the price
     *   an own section with no place given                    -> sections: under the product, after the page sections
     *
     * @since  2.3.0
     */
    public const PLACEMENT = 'placement';

    /**
     * A product's own sections as its Sections tab holds them, in their order: id, the page section it replaces (0 for
     * none), whether it hides that section, its place on the page, and its title and body as {language: text} maps.
     *
     * @param DatabaseInterface $db The database.
     * @param int $itemId The product.
     *
     * @return list<array{id: int, page_section_id: int, hidden: int, placement: string, title: array<string, string>, body: array<string, string>}>
     *
     * @since  2.3.0
     */
    public static function rows(DatabaseInterface $db, int $itemId): array
    {
        if ($itemId <= 0) {
            return [];
        }

        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', self::REPLACES, self::HIDDEN, self::PLACEMENT]))
                ->from($db->quoteName(self::TABLE))
                ->where($db->quoteName('item_id') . ' = :item')
                ->order($db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' ASC')
                ->bind(':item', $itemId, ParameterType::INTEGER),
        )->loadAssocList() ?: [];

        if ($rows === []) {
            return [];
        }

        $texts = MultilingualHelper::getMultilingualDataForIds(
            ids:               array_map('intval', array_column($rows, 'id')),
            primaryColumnName: self::LANG_PK,
            tableName:         self::TABLE,
        );
        $out = [];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $entry = [
                'id' => $id,
                self::REPLACES => (int) $row[self::REPLACES],
                self::HIDDEN => (int) $row[self::HIDDEN],
                self::PLACEMENT => PageSectionPlacement::of((string) $row[self::PLACEMENT])->value,
                'title' => [],
                'body' => [],
            ];

            foreach ($texts[$id] ?? [] as $lang => $columns) {
                $entry['title'][$lang] = (string) ($columns['title'] ?? '');
                $entry['body'][$lang] = (string) ($columns['body'] ?? '');
            }

            $out[] = $entry;
        }

        return $out;
    }

    /**
     * The rows a save carries, as the Sections tab posts them (a subform's rows, each with id, page_section_id, hidden,
     * placement and the {language: text} maps title and body), in the order posted, which is the order of the rows on
     * the tab. A row of its own with no text in any language is no section and is left out, and hides nothing; a row
     * that replaces a page section is kept with no text, which shows that section's own title and body, or hides it
     * with its switch. A row of its own keeps its place on the page (none given: with the sections under the product);
     * a row that replaces a page section is shown in that section's place, so its own is the default.
     *
     * @param mixed $posted The save's `sections` value.
     *
     * @return list<array{id: int, page_section_id: int, hidden: int, placement: string, ordering: int, title: array<string, string>, body: array<string, string>}>
     *
     * @since  2.3.0
     */
    public static function posted(mixed $posted): array
    {
        $out = [];

        foreach (self::list($posted) as $row) {
            $replaces = max(0, (int) ($row[self::REPLACES] ?? 0));
            $title = self::texts($row['title'] ?? []);
            $body = self::texts($row['body'] ?? []);

            if ($replaces === 0 && trim(implode('', $title)) === '' && !self::hasContent($body)) {
                continue;
            }

            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                self::REPLACES => $replaces,
                self::HIDDEN => $replaces > 0 && !empty($row[self::HIDDEN]) ? 1 : 0,
                self::PLACEMENT => $replaces > 0 || !\is_scalar($row[self::PLACEMENT] ?? '')
                    ? PageSectionPlacement::Sections->value
                    : PageSectionPlacement::of((string) ($row[self::PLACEMENT] ?? ''))->value,
                'ordering' => \count($out),
                'title' => $title,
                'body' => $body,
            ];
        }

        return $out;
    }

    /**
     * The rows of a posted list that the product page would never show for want of a title: a row of its own with a
     * body in some language and no title in the shop's default language, the one every other language falls back to.
     * A row that replaces a page section keeps that section's title and needs none of its own.
     *
     * The storefront leaves a section without a title out (PageSections), so the form refuses such a row at the save
     * and names it by its place in the list (1 for the first).
     *
     * @param mixed $posted The rows as the form posts them (a product's `sections`).
     *
     * @return list<int> The places of the rows.
     *
     * @since  2.3.0
     */
    public static function untitledRows(mixed $posted): array
    {
        $default = MultilingualHelper::getDefaultLanguageTag();
        $untitled = [];
        $place = 0;

        foreach (self::list($posted) as $row) {
            $place++;

            if ((int) ($row[self::REPLACES] ?? 0) > 0) {
                continue;
            }

            if (trim(self::texts($row['title'] ?? [])[$default] ?? '') !== '') {
                continue;
            }

            if (self::hasContent(self::texts($row['body'] ?? []))) {
                $untitled[] = $place;
            }
        }

        return $untitled;
    }

    /**
     * The rows of its own of a posted list whose place on the page is none the product page has (the places of
     * {@see PageSectionPlacement}; none given is with the sections under the product). Named by their place in the
     * list (1 for the first). A row that replaces a page section is shown in that section's place: its own is not read.
     *
     *   a row of its own placed price                 -> kept
     *   a row of its own placed beside-the-gallery    -> refused: no such place
     *
     * @param mixed $posted The rows as the form posts them.
     *
     * @return list<int> The places of the rows.
     *
     * @since  2.3.0
     */
    public static function refusedPlacements(mixed $posted): array
    {
        $refused = [];
        $place = 0;

        foreach (self::list($posted) as $row) {
            $place++;

            $placement = $row[self::PLACEMENT] ?? '';

            if ((int) ($row[self::REPLACES] ?? 0) <= 0 && (!\is_scalar($placement) || PageSectionPlacement::tryOf((string) $placement) === null)) {
                $refused[] = $place;
            }
        }

        return $refused;
    }

    /**
     * The rows of a posted list that replace no section the product page has: a page section that does not exist, or
     * one an earlier row of the list replaces already (the page shows one section in its place). Named by their place
     * in the list (1 for the first).
     *
     * @param mixed $posted The rows as the form posts them.
     *
     * @return list<int> The places of the rows.
     *
     * @since  2.3.0
     */
    public static function refusedReplacements(mixed $posted): array
    {
        $rows = self::list($posted);
        $named = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row[self::REPLACES] ?? 0),
            $rows,
        ), static fn (int $id): bool => $id > 0)));

        if ($named === []) {
            return [];
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $existing = array_flip(array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName(PageSectionRecords::TABLE))
                ->whereIn($db->quoteName('id'), $named),
        )->loadColumn() ?: []));
        $refused = [];
        $seen = [];
        $place = 0;

        foreach ($rows as $row) {
            $place++;
            $id = (int) ($row[self::REPLACES] ?? 0);

            if ($id <= 0) {
                continue;
            }

            if (!isset($existing[$id]) || isset($seen[$id])) {
                $refused[] = $place;
            }

            $seen[$id] = true;
        }

        return $refused;
    }

    /**
     * The page sections a save would newly have a row replace that the Replaces picker does not offer
     * ({@see PageSectionRecords::pickerReason()}, {@see RecordPickerPolicy}): one archived or in the trash, or one whose
     * categories do not reach the categories the product has after the save, since the row would not show. A section
     * a stored row replaces already is kept, whatever its state and the product's categories: it applies again by
     * itself once they reach it. A section that does not exist is left to {@see self::refusedReplacements()}.
     *
     * @param DatabaseInterface $db The database.
     * @param mixed $posted The rows the save carries.
     * @param array $stored The product's rows now ({@see self::rows()}).
     * @param list<int> $categoryIds The categories the product has after the save.
     *
     * @return array<int, string> Section id => reason, in the posted order; empty when the save may go on.
     *
     * @since  2.3.0
     */
    public static function refusedNewReplacing(DatabaseInterface $db, mixed $posted, array $stored, array $categoryIds): array
    {
        $named = array_map(static fn (array $row): int => (int) ($row[self::REPLACES] ?? 0), self::list($posted));
        $held = array_map(static fn (array $row): int => (int) ($row[self::REPLACES] ?? 0), $stored);

        if (array_diff(array_filter($named), $held) === []) {
            return [];
        }

        $sections = array_column(PageSectionRecords::every(db: $db), null, 'id');
        $now = ActiveDateCondition::now();

        return RecordPickerPolicy::refusedNew(
            posted: $named,
            stored: $held,
            reasonOf: static fn (int $id): ?string => isset($sections[$id])
                ? PageSectionRecords::pickerReason(section: $sections[$id], categoryIds: $categoryIds, now: $now)
                : null,
        );
    }

    /**
     * Whether one of these bodies has something to show: text, or an element that shows without text (a picture, a
     * video, an embedded frame). What an editor leaves in an emptied box (empty paragraphs, line breaks, non-breaking
     * spaces) is nothing.
     *
     * @param array<string> $body The bodies: per language, or in the order the product page weighs them.
     *
     * @since  2.3.0
     */
    public static function hasContent(array $body): bool
    {
        foreach ($body as $html) {
            if (preg_match('/<(img|picture|video|audio|iframe|object|embed|svg)\b/i', $html) === 1) {
                return true;
            }

            if (trim(str_replace("\u{00A0}", ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * The language tables and columns of the product sections, made before a save's transaction opens: DDL commits
     * implicitly, so nothing of it may run inside one.
     *
     * @since  2.3.0
     */
    public static function ensureSchema(): void
    {
        MultilingualHelper::ensureLangSchema(tableName: self::TABLE, primaryColumnName: self::LANG_PK, fields: self::TEXTS);
    }

    /**
     * A product's own sections become the rows given: a row with the id of one of the product's sections changes it,
     * any other row is a new section, and a section no row names is removed with its texts. Inside the save's
     * transaction, after {@see self::ensureSchema()}.
     *
     * @param DatabaseInterface $db The database.
     * @param int $itemId The product.
     * @param list<array{id: int, page_section_id: int, hidden: int, placement: string, ordering: int, title: array<string, string>, body: array<string, string>}> $rows The sections, as {@see self::posted()} gives them.
     *
     * @since  2.3.0
     */
    public static function replace(DatabaseInterface $db, int $itemId, array $rows): void
    {
        if ($itemId <= 0) {
            return;
        }

        $existing = array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName(self::TABLE))
                ->where($db->quoteName('item_id') . ' = :item')
                ->bind(':item', $itemId, ParameterType::INTEGER),
        )->loadColumn() ?: []);
        $kept = [];

        foreach ($rows as $row) {
            $id = \in_array((int) $row['id'], $existing, true) ? (int) $row['id'] : 0;
            $replaces = (int) $row[self::REPLACES];
            $hidden = $replaces > 0 ? (int) ($row[self::HIDDEN] ?? 0) : 0;
            $placement = $replaces > 0 ? PageSectionPlacement::Sections->value : PageSectionPlacement::of((string) ($row[self::PLACEMENT] ?? ''))->value;
            $ordering = (int) $row['ordering'];

            if ($id > 0) {
                $db->setQuery(
                    $db->getQuery(true)
                        ->update($db->quoteName(self::TABLE))
                        ->set($db->quoteName(self::REPLACES) . ' = :replaces')
                        ->set($db->quoteName(self::HIDDEN) . ' = :hidden')
                        ->set($db->quoteName(self::PLACEMENT) . ' = :placement')
                        ->set($db->quoteName('ordering') . ' = :ordering')
                        ->where($db->quoteName('id') . ' = :id')
                        ->bind(':replaces', $replaces, ParameterType::INTEGER)
                        ->bind(':hidden', $hidden, ParameterType::INTEGER)
                        ->bind(':placement', $placement)
                        ->bind(':ordering', $ordering, ParameterType::INTEGER)
                        ->bind(':id', $id, ParameterType::INTEGER),
                )->execute();
            } else {
                $db->setQuery(
                    $db->getQuery(true)
                        ->insert($db->quoteName(self::TABLE))
                        ->columns($db->quoteName(['item_id', self::REPLACES, self::HIDDEN, self::PLACEMENT, 'ordering']))
                        ->values(':item, :replaces, :hidden, :placement, :ordering')
                        ->bind(':item', $itemId, ParameterType::INTEGER)
                        ->bind(':replaces', $replaces, ParameterType::INTEGER)
                        ->bind(':hidden', $hidden, ParameterType::INTEGER)
                        ->bind(':placement', $placement)
                        ->bind(':ordering', $ordering, ParameterType::INTEGER),
                )->execute();
                $id = (int) $db->insertid();
            }

            $kept[] = $id;
            $texts = [];

            foreach (self::TEXTS as $column) {
                foreach ((array) $row[$column] as $lang => $text) {
                    $texts[MultilingualHelper::buildLangFieldKey($column, (string) $lang)] = (string) $text;
                }
            }

            if ($texts !== []) {
                MultilingualHelper::saveMultilingualData(
                    currentId:         $id,
                    primaryColumnName: self::LANG_PK,
                    tableName:         self::TABLE,
                    data:              $texts,
                    aliasFields:       [],
                );
            }
        }

        self::remove(db: $db, ids: array_values(array_diff($existing, $kept)));
    }

    /**
     * Remove every section of these products, with their texts: the product delete's own statement.
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $itemIds The deleted products.
     *
     * @since  2.3.0
     */
    public static function deleteFor(DatabaseInterface $db, array $itemIds): void
    {
        self::remove(db: $db, ids: self::idsWhere(db: $db, column: 'item_id', values: $itemIds));
    }

    /**
     * Remove the products' sections that replace these page sections, with their texts: the page section delete's own
     * statement. A section a product wrote in the place of one that is gone has no place left on its page.
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $pageSectionIds The deleted page sections.
     *
     * @since  2.3.0
     */
    public static function deleteReplacing(DatabaseInterface $db, array $pageSectionIds): void
    {
        self::remove(db: $db, ids: self::idsWhere(db: $db, column: self::REPLACES, values: $pageSectionIds));
    }

    /**
     * A product's own sections for its page, in their order: id, the page section it replaces (0 for none), whether it
     * hides that section, its place on the page (placement), and its title and body in the request's language (title, body) and in the shop's default
     * language (default_title, default_body) apart, '' where a language has none: the page weighs them with the page
     * section a row replaces ({@see SectionTexts}).
     *
     * @param DatabaseInterface $db The database.
     * @param int $itemId The product.
     *
     * @return list<object>
     *
     * @since  2.3.0
     */
    public static function forDisplay(DatabaseInterface $db, int $itemId): array
    {
        if ($itemId <= 0) {
            return [];
        }

        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['s.id', 's.' . self::REPLACES, 's.' . self::HIDDEN, 's.' . self::PLACEMENT, 's.ordering']))
                ->from($db->quoteName(self::TABLE, 's'))
                ->where($db->quoteName('s.item_id') . ' = :item')
                ->order($db->quoteName('s.ordering') . ' ASC, ' . $db->quoteName('s.id') . ' ASC')
                ->bind(':item', $itemId, ParameterType::INTEGER),
        )->loadObjectList() ?: [];

        $texts = SectionTexts::of(db: $db, table: self::TABLE, langPk: self::LANG_PK, ids: array_map(static fn (object $row): int => (int) $row->id, $rows));

        foreach ($rows as $row) {
            foreach ($texts[(int) $row->id] ?? [] as $column => $text) {
                $row->{$column} = $text;
            }
        }

        return $rows;
    }

    /**
     * The ids of the rows whose column holds one of the values.
     *
     * @param DatabaseInterface $db The database.
     * @param string $column item_id or page_section_id.
     * @param list<int> $values The values.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    private static function idsWhere(DatabaseInterface $db, string $column, array $values): array
    {
        $values = array_values(array_filter(array_map('intval', $values), static fn (int $id): bool => $id > 0));

        if ($values === []) {
            return [];
        }

        return array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName(self::TABLE))
                ->whereIn($db->quoteName($column), $values),
        )->loadColumn() ?: []);
    }

    /**
     * Remove these rows with their texts.
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $ids The rows.
     *
     * @since  2.3.0
     */
    private static function remove(DatabaseInterface $db, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName(self::TABLE))
                ->whereIn($db->quoteName('id'), $ids),
        )->execute();
        MultilingualHelper::deleteMultilingualData(ids: $ids, primaryColumnName: self::LANG_PK, tableName: self::TABLE);
    }

    /**
     * The posted rows as a list of arrays: a subform's rows, or their JSON.
     *
     * @param mixed $posted The posted value.
     *
     * @return list<array<string, mixed>>
     *
     * @since  2.3.0
     */
    private static function list(mixed $posted): array
    {
        if (\is_string($posted)) {
            $posted = json_decode($posted, true);
        }

        return array_values(array_map(static fn (mixed $row): array => (array) $row, array_filter((array) $posted, static fn (mixed $row): bool => \is_array($row) || \is_object($row))));
    }

    /**
     * A {language: text} map as posted or stored (an array, an object, a JSON string, or a bare string for the
     * default language), as [tag => text] with normalised tags.
     *
     * @param mixed $map The map.
     *
     * @return array<string, string>
     *
     * @since  2.3.0
     */
    private static function texts(mixed $map): array
    {
        if (\is_string($map)) {
            $decoded = json_decode($map, true);
            $map = \is_array($decoded) ? $decoded : ($map !== '' ? [MultilingualHelper::getDefaultLanguageTag() => $map] : []);
        }

        $out = [];

        foreach ((array) $map as $lang => $text) {
            $tag = MultilingualHelper::normaliseTag((string) $lang);

            if ($tag !== '' && \is_scalar($text)) {
                $out[$tag] = (string) $text;
            }
        }

        return $out;
    }
}
