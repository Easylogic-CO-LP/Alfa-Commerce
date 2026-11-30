<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Search;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * Reads the shop's word index ({@see WordIndex}): which products hold every word of a search, and how well.
 *
 * A WORD OF A SEARCH matches a product when one of the product's words begins with it (a word of one character: when
 * the product has that word itself), in any of the forms the word may take: as typed, and as the content language's
 * transliteration writes it (the rule {@see QueryExpander} keeps for every mode), both folded by {@see WordFolding}.
 * A typed word with signs inside it ("ab-12", "t-shirt") also matches a product that holds each of its parts. A product
 * matches the search when it matches every word of it; words are never required in one part of the product: a word of
 * the name and a word of a field value make a match together, as in every search mode.
 *
 * HOW WELL. Each word of the search counts the weight of the best part it is found in ({@see WordIndex::WEIGHTS}),
 * twice when the product holds the word whole rather than a longer word it begins; a product's score is the sum over the
 * words of the search, and products are listed by score, then by id.
 *
 * WHAT IT READS. One indexed range of the index for each form of each word, by language and word: never a scan of the
 * product texts. The first word read in full narrows the others to the products it found; a word whose range holds more
 * than {@see WordIndex::WORD_ROWS} rows is read to that bound, in word order, and the answer then says more products may
 * match than it read.
 *
 * @since  2.3.0
 */
final class WordMatcher
{
    /**
     * Product ids one narrowed read names.
     *
     * @since  2.3.0
     */
    private const NARROW_IDS = 1000;

    /**
     * The most index rows counted to order the words of a search: past it a word is as common as any.
     *
     * @since  2.3.0
     */
    private const PROBE_ROWS = 1000;

    /**
     * @since  2.3.0
     */
    private readonly DatabaseInterface $db;

    /**
     * @param DatabaseInterface|null $db Injected for testing; defaults to the container driver.
     *
     * @since  2.3.0
     */
    public function __construct(?DatabaseInterface $db = null)
    {
        $this->db = $db ?? Factory::getContainer()->get('DatabaseDriver');
    }

    /**
     * The words of a typed search: for each word, the forms it may take (as typed and as transliterated, folded), and
     * its parts when it has signs inside it. A word met twice counts once.
     *
     * @param string $keyword The search as typed.
     * @param LanguageTag|null $language The content language of the search; null reads the words as typed only.
     *
     * @return list<array{forms: string[], parts: list<string[]>}>
     *
     * @since  2.3.0
     */
    public static function queryWords(string $keyword, ?LanguageTag $language): array
    {
        $expander = new QueryExpander();
        $words = [];

        foreach ((new QueryNormalizer())->tokens($keyword) as $token) {
            $pieces = WordFolding::pieces(WordFolding::fold($token));

            if ($pieces === []) {
                continue;
            }

            $piece = WordFolding::cut(word: $pieces[0]);
            $forms = [$piece];

            foreach ($language === null ? [] : \array_slice($expander->expand($token, $language), 1) as $variant) {
                foreach (WordFolding::pieces(WordFolding::fold($variant)) as $variantPiece) {
                    $forms[] = WordFolding::cut(word: $variantPiece);
                }
            }

            $parts = WordFolding::parts(piece: $piece);
            $word = [
                'forms' => array_values(array_unique($forms)),
                'parts' => \count($parts) > 1 || ($parts[0] ?? $piece) !== $piece ? array_map(static fn (string $part): array => [WordFolding::cut(word: $part)], $parts) : [],
            ];
            $words[implode("\n", $word['forms'])] = $word;
        }

        return array_values($words);
    }

    /**
     * The products the index holds every word of a search for, with their scores.
     *
     * @param list<array{forms: string[], parts: list<string[]>}> $words The search's words ({@see self::queryWords()}).
     * @param string $language The index's language, storage form.
     * @param int $since The build a product must be written in to be read through the index in this language.
     * @param bool $published Only published products (the storefront); else every product (the admin's list).
     * @param int $fields Only words from these parts (FIELD_ bits); 0 for every part.
     * @param int[] $without Products not to answer from the index (they are read live).
     *
     * @return array{scores: array<int, int>, cut: bool} Product id => score; cut when a word's range held more rows
     *                                                   than one search reads.
     *
     * @since  2.3.0
     */
    public function match(array $words, string $language, int $since, bool $published, int $fields = 0, array $without = []): array
    {
        if ($words === []) {
            return ['scores' => [], 'cut' => false];
        }

        $context = ['language' => $language, 'since' => $since, 'published' => $published, 'fields' => $fields];

        // The rarest word first, so it narrows the others soonest: each word's range counted to a small bound (an
        // index-only count of at most PROBE_ROWS entries), the longer word first among equal counts.
        $order = array_keys($words);
        $rows = [];

        if (\count($words) > 1) {
            foreach ($order as $index) {
                $rows[$index] = $this->probe(forms: $words[$index]['forms'], context: $context);
            }
        }

        usort($order, static function (int $a, int $b) use ($words, $rows): int {
            $length = static fn (array $word): int => min(array_map([WordFolding::class, 'length'], $word['forms']));

            return [$rows[$a] ?? 0, $length($words[$b]), $a] <=> [$rows[$b] ?? 0, $length($words[$a]), $b];
        });

        $read = [];
        $narrow = null;

        foreach ($order as $index) {
            $read[$index] = $this->word(word: $words[$index], context: $context, narrow: $narrow);

            if ($narrow === null && !$read[$index]['cut']) {
                $narrow = array_keys($read[$index]['best']);

                // The words read to their bound before, read again over what this one found, in full.
                foreach ($read as $earlier => $answer) {
                    if ($answer['cut']) {
                        $read[$earlier] = $this->word(word: $words[$earlier], context: $context, narrow: $narrow);
                    }
                }
            }

            if ($narrow === []) {
                return ['scores' => [], 'cut' => false];
            }
        }

        $scores = null;
        $cut = false;

        foreach ($read as $answer) {
            $cut = $cut || $answer['cut'];

            if ($scores === null) {
                $scores = $answer['best'];

                continue;
            }

            $kept = [];

            foreach ($scores as $itemId => $score) {
                if (isset($answer['best'][$itemId])) {
                    $kept[$itemId] = $score + $answer['best'][$itemId];
                }
            }

            $scores = $kept;
        }

        foreach ($without as $itemId) {
            unset($scores[(int) $itemId]);
        }

        return ['scores' => $scores ?? [], 'cut' => $cut];
    }

    /**
     * The products the admin's product list finds for a search: every product, whatever its state, holding each word of
     * the search in its name, alias or codes (its own or a variant's), read through the shop's word index in the list's
     * language. The products the index does not represent yet, or that are marked owed a rebuild, at most
     * {@see WordIndex::LIVE_ITEMS} of them, are read by their names and codes as stored instead, a word anywhere in them.
     *
     * @param string $keyword The search as typed.
     * @param string $tag The list's language, any form.
     *
     * @return array{ids: int[], cut: bool, partial: bool} The products; cut when a word's range held more rows than one
     *                                                     search reads; partial when more products wait for their words
     *                                                     than one search reads directly.
     *
     * @since  2.3.0
     */
    public function adminIds(string $keyword, string $tag): array
    {
        $language = WordIndex::languageFor(tag: $tag);

        try {
            $words = self::queryWords(keyword: $keyword, language: LanguageTag::from($language));
        } catch (InvalidArgumentException) {
            $words = self::queryWords(keyword: $keyword, language: null);
        }

        if ($words === []) {
            return ['ids' => [], 'cut' => false, 'partial' => false];
        }

        $coverage = WordIndex::coverage(language: $language, published: false);
        $found = ['scores' => [], 'cut' => false];

        if ($coverage['since'] !== null) {
            $found = $this->match(
                words:     $words,
                language:  $language,
                since:     $coverage['since'],
                published: false,
                fields:    WordIndex::ADMIN_FIELDS,
                without:   $coverage['live'],
            );
        }

        $ids = array_merge(array_keys($found['scores']), $this->liveAdmin(itemIds: $coverage['live'], keyword: $keyword, language: $language));
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return ['ids' => $ids, 'cut' => $found['cut'], 'partial' => $coverage['partial']];
    }

    /**
     * The products of a bounded set holding every word of a search somewhere in their names (as the list shows them:
     * this language's, else the default language's) or codes, as stored: the admin's product list's own reading, for the
     * products its index does not represent yet.
     *
     * @param int[] $itemIds The products, a bounded set.
     * @param string $keyword The search as typed.
     * @param string $language The list's language, storage form.
     *
     * @return int[]
     *
     * @since  2.3.0
     */
    private function liveAdmin(array $itemIds, string $keyword, string $language): array
    {
        $tokens = (new QueryNormalizer())->tokens($keyword);

        if ($itemIds === [] || $tokens === []) {
            return [];
        }

        $db = $this->db;
        $default = LanguageTag::normalize(MultilingualHelper::getDefaultLanguageTag());
        $own = MultilingualHelper::hasLanguageTable(tableName: '#__alfa_items', langTag: $language);
        $fallback = $default !== $language && MultilingualHelper::hasLanguageTable(tableName: '#__alfa_items', langTag: $default);
        $name = match (true) {
            $own && $fallback => "COALESCE(NULLIF(" . $db->quoteName('l.name') . ", ''), " . $db->quoteName('d.name') . ", '')",
            $own => "COALESCE(" . $db->quoteName('l.name') . ", '')",
            $fallback => "COALESCE(" . $db->quoteName('d.name') . ", '')",
            default => "''",
        };
        $each = [];

        foreach ($tokens as $token) {
            $like = $db->quote('%' . $db->escape($token, true) . '%');
            $each[] = '(' . $name . ' LIKE ' . $like
                . ' OR ' . $db->quoteName('i.sku') . ' LIKE ' . $like
                . ' OR ' . $db->quoteName('i.gtin') . ' LIKE ' . $like
                . ' OR ' . $db->quoteName('i.mpn') . ' LIKE ' . $like . ')';
        }

        return array_map('intval', $db->setQuery(
            'SELECT ' . $db->quoteName('i.id') . ' FROM ' . $db->quoteName('#__alfa_items', 'i')
            . ($own ? ' LEFT JOIN ' . $db->quoteName('#__alfa_items_' . $language, 'l') . ' ON ' . $db->quoteName('l.id_item') . ' = ' . $db->quoteName('i.id') : '')
            . ($fallback ? ' LEFT JOIN ' . $db->quoteName('#__alfa_items_' . $default, 'd') . ' ON ' . $db->quoteName('d.id_item') . ' = ' . $db->quoteName('i.id') : '')
            . ' WHERE ' . $db->quoteName('i.id') . ' IN (' . implode(',', array_map('intval', $itemIds)) . ')'
            . ' AND ' . implode(' AND ', $each),
        )->loadColumn() ?: []);
    }

    /**
     * The scores of products the live tables found, by their names and codes: a word of the search counts as it would
     * through the index when the name or a code holds it, and as the lightest part when the product holds it elsewhere
     * (a field value, a description), which the live tables found it by.
     *
     * @param int[] $itemIds The products.
     * @param list<array{forms: string[], parts: list<string[]>}> $words The search's words.
     * @param string $language The search's language, storage form.
     *
     * @return array<int, int> Product id => score.
     *
     * @since  2.3.0
     */
    public function liveScores(array $itemIds, array $words, string $language): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));

        if ($itemIds === []) {
            return [];
        }

        $db = $this->db;
        $default = LanguageTag::normalize(MultilingualHelper::getDefaultLanguageTag());
        $own = MultilingualHelper::hasLanguageTable(tableName: '#__alfa_items', langTag: $language);
        $fallback = $default !== $language && MultilingualHelper::hasLanguageTable(tableName: '#__alfa_items', langTag: $default);
        $query = 'SELECT ' . $db->quoteName('i.id') . ', ' . $db->quoteName('i.sku') . ', ' . $db->quoteName('i.gtin') . ', ' . $db->quoteName('i.mpn')
            . ', ' . ($own ? $db->quoteName('l.name') : "''") . ' AS ' . $db->quoteName('name')
            . ', ' . ($fallback ? $db->quoteName('d.name') : "''") . ' AS ' . $db->quoteName('fallback')
            . ' FROM ' . $db->quoteName('#__alfa_items', 'i')
            . ($own ? ' LEFT JOIN ' . $db->quoteName('#__alfa_items_' . $language, 'l') . ' ON ' . $db->quoteName('l.id_item') . ' = ' . $db->quoteName('i.id') : '')
            . ($fallback ? ' LEFT JOIN ' . $db->quoteName('#__alfa_items_' . $default, 'd') . ' ON ' . $db->quoteName('d.id_item') . ' = ' . $db->quoteName('i.id') : '')
            . ' WHERE ' . $db->quoteName('i.id') . ' IN (' . implode(',', $itemIds) . ')';
        $scores = [];

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $name = trim((string) ($row->name ?? '')) !== '' ? (string) $row->name : (string) ($row->fallback ?? '');
            $stored = WordIndex::wordsOfNameAndCodes(name: $name, codes: [(string) $row->sku, (string) $row->gtin, (string) $row->mpn]);
            $score = 0;

            foreach ($words as $word) {
                $score += max(WordIndex::weightOf(WordIndex::FIELD_FULL_DESC), self::bestIn(word: $word, stored: $stored));
            }

            $scores[(int) $row->id] = $score;
        }

        return $scores;
    }

    /**
     * The best a word of a search scores among a product's words: what the index's read gives it, worked out in PHP.
     *
     * @param array{forms: string[], parts: list<string[]>} $word The word.
     * @param array<string, array{0: int, 1: int}> $stored The product's words: word => [parts, weight].
     *
     * @return int 0 when the product does not hold it.
     *
     * @since  2.3.0
     */
    public static function bestIn(array $word, array $stored): int
    {
        $best = self::bestOfForms(forms: $word['forms'], stored: $stored);

        if ($word['parts'] !== []) {
            $parts = null;

            foreach ($word['parts'] as $forms) {
                $part = self::bestOfForms(forms: $forms, stored: $stored);
                $parts = $parts === null ? $part : min($parts, $part);
            }

            $best = max($best, (int) $parts);
        }

        return $best;
    }

    /**
     * The best of a word's forms among a product's words.
     *
     * @param string[] $forms The forms.
     * @param array<string, array{0: int, 1: int}> $stored The product's words.
     *
     * @since  2.3.0
     */
    private static function bestOfForms(array $forms, array $stored): int
    {
        $best = 0;

        foreach ($stored as $term => [, $weight]) {
            $term = (string) $term;

            foreach ($forms as $form) {
                if ($term === $form) {
                    $best = max($best, 2 * $weight);
                } elseif (WordFolding::length($form) > 1 && str_starts_with($term, $form)) {
                    $best = max($best, $weight);
                }
            }
        }

        return $best;
    }

    /**
     * One word of a search read: its forms, and its parts when it has any.
     *
     * @param array{forms: string[], parts: list<string[]>} $word The word.
     * @param array{language: string, since: int, published: bool, fields: int} $context What the read is for.
     * @param int[]|null $narrow Only these products; null for every product.
     *
     * @return array{best: array<int, int>, cut: bool}
     *
     * @since  2.3.0
     */
    private function word(array $word, array $context, ?array $narrow): array
    {
        $answer = $this->forms(forms: $word['forms'], context: $context, narrow: $narrow);

        if ($word['parts'] === []) {
            return $answer;
        }

        $parts = null;
        $cut = false;

        foreach ($word['parts'] as $forms) {
            $part = $this->forms(forms: $forms, context: $context, narrow: $narrow);
            $cut = $cut || $part['cut'];

            if ($parts === null) {
                $parts = $part['best'];

                continue;
            }

            $kept = [];

            foreach ($parts as $itemId => $score) {
                if (isset($part['best'][$itemId])) {
                    $kept[$itemId] = min($score, $part['best'][$itemId]);
                }
            }

            $parts = $kept;
        }

        foreach ($parts ?? [] as $itemId => $score) {
            $answer['best'][$itemId] = max($answer['best'][$itemId] ?? 0, $score);
        }

        return ['best' => $answer['best'], 'cut' => $answer['cut'] || $cut];
    }

    /**
     * How many index rows a word's forms begin, counted to {@see self::PROBE_ROWS} at most: an index-only read of the
     * range, which only orders the words of a search.
     *
     * @param string[] $forms The forms.
     * @param array{language: string, since: int, published: bool, fields: int} $context What the read is for.
     *
     * @since  2.3.0
     */
    private function probe(array $forms, array $context): int
    {
        $db = $this->db;

        return (int) $db->setQuery(
            'SELECT COUNT(*) FROM (SELECT 1 FROM ' . $db->quoteName(WordIndex::TABLE, 'w') . $this->where(forms: $forms, context: $context)
            . ' LIMIT ' . self::PROBE_ROWS . ') AS ' . $db->quoteName('probe'),
        )->loadResult();
    }

    /**
     * The condition of a read of the index: the language, a word one of the forms begins (a form of one character: the
     * word itself), and the parts asked for.
     *
     * @param string[] $forms The forms.
     * @param array{language: string, since: int, published: bool, fields: int} $context What the read is for.
     *
     * @since  2.3.0
     */
    private function where(array $forms, array $context): string
    {
        $db = $this->db;
        $word = $db->quoteName('w.word');
        $matches = [];

        foreach ($forms as $form) {
            $matches[] = WordFolding::length($form) > 1
                ? $word . ' LIKE ' . $db->quote($db->escape($form, true) . '%')
                : $word . ' = ' . $db->quote($form);
        }

        return ' WHERE ' . $db->quoteName('w.lang') . ' = ' . $db->quote($context['language'])
            . ' AND (' . implode(' OR ', $matches) . ')'
            . ($context['fields'] > 0 ? ' AND (' . $db->quoteName('w.fields') . ' & ' . (int) $context['fields'] . ') <> 0' : '');
    }

    /**
     * The products of a list the index may answer for: written in the build the language needs, and published when the
     * read is the storefront's. Read on the primary key, a bounded list at a time.
     *
     * @param int[] $itemIds The products.
     * @param int $since The build a product must be written in.
     * @param bool $published Only published products.
     *
     * @return int[]
     *
     * @since  2.3.0
     */
    private function answerable(array $itemIds, int $since, bool $published): array
    {
        $db = $this->db;
        $answerable = [];

        foreach (array_chunk($itemIds, self::NARROW_IDS) as $chunk) {
            foreach ($db->setQuery(
                'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__alfa_items')
                . ' WHERE ' . $db->quoteName('id') . ' IN (' . implode(',', array_map('intval', $chunk)) . ')'
                . ' AND ' . $db->quoteName('search_build') . ' >= ' . $since
                . ($published ? ' AND ' . $db->quoteName('state') . ' = 1' : ''),
            )->loadColumn() ?: [] as $itemId) {
                $answerable[] = (int) $itemId;
            }
        }

        return $answerable;
    }

    /**
     * The products holding a word that one of the forms begins (a form of one character: the word itself), each with
     * its best weight, twice for a word held whole.
     *
     * @param string[] $forms The forms.
     * @param array{language: string, since: int, published: bool, fields: int} $context What the read is for.
     * @param int[]|null $narrow Only these products; null for every product, read to the bound.
     *
     * @return array{best: array<int, int>, cut: bool}
     *
     * @since  2.3.0
     */
    private function forms(array $forms, array $context, ?array $narrow): array
    {
        $db = $this->db;
        $word = $db->quoteName('w.word');
        $where = $this->where(forms: $forms, context: $context);
        $columns = $db->quoteName('w.item_id') . ', ' . $db->quoteName('w.word') . ', ' . $db->quoteName('w.weight');
        $rows = [];
        $cut = false;

        if ($narrow === null) {
            // The index alone, its range in word order on the primary key, so the bound keeps the rows nearest the typed
            // word (the whole word before the longer words it begins) and the read stops there. Which of the products
            // read may be answered is asked next, by their keys: a join here could make the database read and sort the
            // whole range first.
            $rows = $db->setQuery(
                'SELECT ' . $columns . ' FROM ' . $db->quoteName(WordIndex::TABLE, 'w') . $where
                . ' ORDER BY ' . $word . ', ' . $db->quoteName('w.item_id'),
                0,
                WordIndex::WORD_ROWS + 1,
            )->loadRowList() ?: [];

            if (\count($rows) > WordIndex::WORD_ROWS) {
                $cut = true;
                array_pop($rows);
            }

            $answerable = array_flip($this->answerable(
                itemIds:   array_values(array_unique(array_map(static fn (array $row): int => (int) $row[0], $rows))),
                since:     (int) $context['since'],
                published: (bool) $context['published'],
            ));
            $rows = array_values(array_filter($rows, static fn (array $row): bool => isset($answerable[(int) $row[0]])));
        } else {
            // Only the products another word of the search found, each read on its own key (idx_item).
            foreach (array_chunk($narrow, self::NARROW_IDS) as $chunk) {
                foreach ($db->setQuery(
                    'SELECT ' . $columns . ' FROM ' . $db->quoteName(WordIndex::TABLE, 'w')
                    . $where . ' AND ' . $db->quoteName('w.item_id') . ' IN (' . implode(',', array_map('intval', $chunk)) . ')',
                )->loadRowList() ?: [] as $row) {
                    $rows[] = $row;
                }
            }
        }

        $best = [];

        foreach ($rows as [$itemId, $stored, $weight]) {
            $score = (int) $weight * (\in_array((string) $stored, $forms, true) ? 2 : 1);
            $best[(int) $itemId] = max($best[(int) $itemId] ?? 0, $score);
        }

        return ['best' => $best, 'cut' => $cut];
    }
}
