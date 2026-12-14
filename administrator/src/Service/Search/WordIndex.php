<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Search;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Background\BackgroundWork;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemIdRanges;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\WordIndexJob;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * The shop's own search index: the words of every product, per content language, kept in the database by the shop
 * itself, so a search reads an index by the beginning of a word and never scans the product texts.
 *
 * WHAT IS STORED. One row per word of a product in a language (#__alfa_search_words): the word as
 * {@see WordFolding} folds it, which parts of the product it comes from (the FIELD_ bits) and the weight of the best of
 * them. The words are those of the product's search document ({@see SearchDocumentBuilder}, the one definition of what
 * a search may know of a product): its name as the storefront shows it (this language's, else the default language's),
 * its alias, its codes and its variants' names and codes, the values of its searchable fields, and its brand, its
 * categories and its descriptions as the shop's search settings declare ({@see SearchScope}). Every product is stored,
 * whatever its state: the storefront reads only the published ones, the admin's product list reads them all.
 *
 * HOW CURRENT IT IS. Each product carries the build its words were written in (#__alfa_items.search_build). The build
 * is the index's own counter, kept with the settings it was built for in #__alfa_meta (search.words): a change of the
 * search settings, the content languages, the default language or of how words are folded makes the next run of the
 * index's job a new build, and the job writes every product again (WordIndexJob). A product whose texts change is set
 * back to 0 by the change (owe(), oweWhere()) and written again by the save that changed it, or by the background job
 * that took the save's rebuild over. A language the index did not cover holds no word of a product written before it
 * came: the build it came with is kept per language ("since"), and a product written in an earlier build is not
 * represented in that language.
 *
 * WHAT A SEARCH READS. The words of the products represented in its language, by the beginning of a word (or the whole
 * word, for a word of one character); the products that are not represented, or are marked owed a rebuild, are read
 * through the live tables instead, at most {@see self::LIVE_ITEMS} of them, so a search is right meanwhile within that
 * bound and says so when more of them are waiting ({@see WordMatcher}).
 *
 * @since  3.0.0
 */
final class WordIndex
{
    /**
     * The index's table.
     *
     * @since  3.0.0
     */
    public const TABLE = '#__alfa_search_words';

    /**
     * The #__alfa_meta row of the index's state.
     *
     * @since  3.0.0
     */
    public const META = 'search.words';

    /**
     * The version of how words are made (the folding table, the pieces, the weights): part of the settings a build is
     * for, so a change of it writes every product again.
     *
     * @since  3.0.0
     */
    public const VERSION = 1;

    /**
     * A work bound of one search: the most products it reads through the live tables because the index does not
     * represent them yet (a first build in progress, a product changed and owed its words, a new content language).
     * More than these are waiting: the search answers for these and says it is incomplete.
     *
     * @since  3.0.0
     */
    public const LIVE_ITEMS = 500;

    /**
     * A work bound of one search: the most index rows one word of it reads when nothing narrows it yet. The rows come
     * in word order, so the whole word comes before the longer words it begins; past the bound the search says more
     * products may match than it read.
     *
     * @since  3.0.0
     */
    public const WORD_ROWS = 20000;

    /** The product's name. @since 3.0.0 */
    public const FIELD_NAME = 1;

    /** The product's alias. @since 3.0.0 */
    public const FIELD_ALIAS = 2;

    /** The product's SKU, GTIN or MPN. @since 3.0.0 */
    public const FIELD_CODE = 4;

    /** A variant's SKU, GTIN or MPN. @since 3.0.0 */
    public const FIELD_VARIANT_CODE = 8;

    /** A variant's name. @since 3.0.0 */
    public const FIELD_VARIANT_NAME = 16;

    /** A value of a searchable field, its name or its alias. @since 3.0.0 */
    public const FIELD_VALUE = 32;

    /** The brand's name or alias. @since 3.0.0 */
    public const FIELD_BRAND = 64;

    /** A category's name or alias. @since 3.0.0 */
    public const FIELD_CATEGORY = 128;

    /** The short description. @since 3.0.0 */
    public const FIELD_SHORT_DESC = 256;

    /** The full description. @since 3.0.0 */
    public const FIELD_FULL_DESC = 512;

    /** The meta title and meta description. @since 3.0.0 */
    public const FIELD_META = 1024;

    /**
     * The parts the admin's product list searches: the name, the alias and the codes of the product and its variants.
     *
     * @since  3.0.0
     */
    public const ADMIN_FIELDS = self::FIELD_NAME | self::FIELD_ALIAS | self::FIELD_CODE | self::FIELD_VARIANT_CODE;

    /**
     * The weight of a word by the part it comes from: a search lists first the products whose best parts hold its
     * words, a word typed whole counting twice a word it only begins.
     *
     * @var array<int, int>
     *
     * @since  3.0.0
     */
    private const WEIGHTS = [
        self::FIELD_CODE => 10,
        self::FIELD_NAME => 8,
        self::FIELD_VARIANT_CODE => 7,
        self::FIELD_ALIAS => 6,
        self::FIELD_VARIANT_NAME => 5,
        self::FIELD_VALUE => 5,
        self::FIELD_BRAND => 5,
        self::FIELD_CATEGORY => 4,
        self::FIELD_SHORT_DESC => 2,
        self::FIELD_META => 2,
        self::FIELD_FULL_DESC => 1,
    ];

    /**
     * The weight of the words of the name's first piece: a product named by the word comes before one that names it
     * further on.
     *
     * @since  3.0.0
     */
    private const NAME_START_WEIGHT = 9;

    /**
     * Rows one statement writes or removes.
     *
     * @since  3.0.0
     */
    private const STATEMENT_ROWS = 500;

    /**
     * Item ids one owing statement covers.
     *
     * @since  3.0.0
     */
    private const OWE_RANGE = 1000;

    /**
     * The state as read in this request, or null before the first read.
     *
     * @var array{build: int, signature: string, since: array<string, int>, built_at: ?string, passed_at: ?string}|null
     *
     * @since  3.0.0
     */
    private static ?array $state = null;

    /**
     * What the products of a language need from the live tables, by language and audience, read once a request.
     *
     * @var array<string, array{since: ?int, live: int[], partial: bool}>
     *
     * @since  3.0.0
     */
    private static array $coverage = [];

    /**
     * The index's state: the build being written (0 before the first), the settings it is for, the build each
     * language came with, when a first pass over every product ended and when the last one did.
     *
     * @return array{build: int, signature: string, since: array<string, int>, built_at: ?string, passed_at: ?string}
     *
     * @since  3.0.0
     */
    public static function state(): array
    {
        if (self::$state !== null) {
            return self::$state;
        }

        $empty = ['build' => 0, 'signature' => '', 'since' => [], 'built_at' => null, 'passed_at' => null];

        try {
            $db = self::db();
            $value = $db->setQuery(
                'SELECT ' . $db->quoteName('value') . ' FROM ' . $db->quoteName('#__alfa_meta')
                . ' WHERE ' . $db->quoteName('name') . ' = ' . $db->quote(self::META),
            )->loadResult();
            $read = \is_string($value) ? json_decode($value, true) : null;
        } catch (Throwable $e) {
            Log::add('[WordIndex] The search index state could not be read: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.search');

            return $empty;
        }

        if (!\is_array($read)) {
            return self::$state = $empty;
        }

        $since = [];

        foreach ((array) ($read['since'] ?? []) as $language => $build) {
            $since[(string) $language] = max(1, (int) $build);
        }

        return self::$state = [
            'build' => max(0, (int) ($read['build'] ?? 0)),
            'signature' => (string) ($read['signature'] ?? ''),
            'since' => $since,
            'built_at' => isset($read['built_at']) ? (string) $read['built_at'] : null,
            'passed_at' => isset($read['passed_at']) ? (string) $read['passed_at'] : null,
        ];
    }

    /**
     * Forget what this request read of the index (its state and coverage): a writer that changed them reads them
     * again.
     *
     * @since  3.0.0
     */
    public static function forget(): void
    {
        self::$state = null;
        self::$coverage = [];
    }

    /**
     * Write the state.
     *
     * @param array{build: int, signature: string, since: array<string, int>, built_at: ?string, passed_at: ?string} $state The state.
     *
     * @since  3.0.0
     */
    private static function saveState(array $state): void
    {
        $db = self::db();
        $value = (string) json_encode($state, JSON_UNESCAPED_SLASHES);

        $db->setQuery(
            'INSERT INTO ' . $db->quoteName('#__alfa_meta') . ' (' . $db->quoteName('name') . ', ' . $db->quoteName('value') . ')'
            . ' VALUES (' . $db->quote(self::META) . ', ' . $db->quote($value) . ')'
            . ' ON DUPLICATE KEY UPDATE ' . $db->quoteName('value') . ' = VALUES(' . $db->quoteName('value') . ')',
        )->execute();

        self::forget();
    }

    /**
     * The content languages the index is written in, storage form.
     *
     * @return string[]
     *
     * @since  3.0.0
     */
    public static function languages(): array
    {
        return array_values(array_unique(array_map(static fn (LanguageTag $tag): string => $tag->storageKey(), LanguageTag::allContent())));
    }

    /**
     * The settings a build is for, as one fingerprint: how words are made, what the shop's search covers, the content
     * languages and the default language (whose names stand in for a language that has none).
     *
     * @since  3.0.0
     */
    public static function signature(): string
    {
        $languages = self::languages();
        sort($languages);

        return hash('sha256', implode('|', [
            'words:' . self::VERSION,
            'scope:' . SearchScope::fromConfig()->signature(),
            'languages:' . implode(',', $languages),
            'default:' . MultilingualHelper::getDefaultLanguageTag(),
        ]));
    }

    /**
     * Begin the index's pass: the state made when there is none (the first build, every content language with it),
     * and a new build when the settings it is for are no longer the shop's: the languages new to it come with the new
     * build, the ones no longer published leave it. The job's start, and the installation's.
     *
     * @return array{build: int, signature: string, since: array<string, int>, built_at: ?string, passed_at: ?string}
     *
     * @since  3.0.0
     */
    public static function advance(): array
    {
        self::forget();
        $state = self::state();
        $signature = self::signature();

        if ($state['build'] > 0 && hash_equals($state['signature'], $signature)) {
            return $state;
        }

        $build = $state['build'] + 1;
        $since = [];

        foreach (self::languages() as $language) {
            $since[$language] = $state['build'] > 0 && isset($state['since'][$language]) ? $state['since'][$language] : $build;
        }

        self::saveState([
            'build' => $build,
            'signature' => $signature,
            'since' => $since,
            'built_at' => $state['built_at'],
            'passed_at' => $state['passed_at'],
        ]);

        return self::state();
    }

    /**
     * Record a pass of the index's job that ended: when the first one ended (the index is built), and the last. A
     * product whose words failed stays owed and is read directly by a search meanwhile.
     *
     * @since  3.0.0
     */
    public static function passed(): void
    {
        self::forget();
        $state = self::state();

        if ($state['build'] < 1) {
            return;
        }

        $now = Factory::getDate()->toSql();
        $state['built_at'] ??= $now;
        $state['passed_at'] = $now;
        self::saveState($state);
    }

    /**
     * Whether the settings the index was built for are no longer the shop's: its job writes every product again at its
     * next run.
     *
     * @since  3.0.0
     */
    public static function settingsChanged(): bool
    {
        $state = self::state();

        return $state['build'] < 1 || !hash_equals($state['signature'], self::signature());
    }

    /**
     * Ask for a new build whatever the settings: the operator's rebuild (Tools), after a bulk import, a database
     * restore or a change made outside the shop. The settings it is for are forgotten, so the job's next pass begins a
     * new build and writes every product again; meanwhile every product is found by the words it has.
     *
     * @since  3.0.0
     */
    public static function rebuild(): void
    {
        self::forget();
        $state = self::state();

        if ($state['build'] < 1) {
            return;
        }

        $state['signature'] = '';
        self::saveState($state);
    }

    /**
     * Ask the index's job: the one waiting or running takes it. Never throws: a request that cannot queue it is logged,
     * and the job's own hourly span runs it anyway.
     *
     * @return int|null The job, or null when it could not be queued.
     *
     * @since  3.0.0
     */
    public static function requestBuild(): ?int
    {
        try {
            return BackgroundWork::core()->job(WordIndexJob::NAME)->enqueue()->id;
        } catch (Throwable $e) {
            Log::add('[WordIndex] The search index job could not be queued: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.search');

            return null;
        }
    }

    /**
     * The words of a product's document in its language, each with the parts it comes from and the weight of the best
     * of them, by what the shop's search covers.
     *
     * @param SearchDocument $document The product's document in one language.
     * @param SearchScope $scope What the shop's search covers.
     *
     * @return array<string, array{0: int, 1: int}> Word => [parts, weight].
     *
     * @since  3.0.0
     */
    public static function wordsOf(SearchDocument $document, SearchScope $scope): array
    {
        $words = self::wordsOfNameAndCodes(name: $document->title, codes: [$document->sku, $document->gtin, $document->mpn]);
        $add = static function (string $text, int $field) use (&$words): void {
            self::add(words: $words, text: $text, field: $field);
        };
        // An alias is the name's words joined by hyphens: its words are read apart.
        $aliases = static fn (string $alias): string => str_replace('-', ' ', $alias);

        if ($scope->aliases) {
            $add($aliases($document->alias), self::FIELD_ALIAS);
        }

        foreach ($document->combinations as $combination) {
            $add($combination->label, self::FIELD_VARIANT_NAME);

            foreach ([$combination->sku, $combination->gtin, $combination->mpn] as $code) {
                $add($code, self::FIELD_VARIANT_CODE);
            }
        }

        foreach ($document->itemFields as $value) {
            $add($value->valueName, self::FIELD_VALUE);

            if ($scope->aliases) {
                $add($aliases($value->valueAlias), self::FIELD_VALUE);
            }
        }

        $facets = [];

        if ($scope->manufacturers) {
            $facets[self::FIELD_BRAND] = $document->manufacturers;
        }

        if ($scope->categories) {
            $facets[self::FIELD_CATEGORY] = $document->categories;
        }

        foreach ($facets as $field => $references) {
            foreach ($references as $reference) {
                $add($reference->name, $field);

                if ($scope->aliases) {
                    $add($aliases($reference->alias), $field);
                }
            }
        }

        if ($scope->shortDesc) {
            $add($document->descriptions->short, self::FIELD_SHORT_DESC);
        }

        if ($scope->fullDesc) {
            $add($document->descriptions->full, self::FIELD_FULL_DESC);
        }

        if ($scope->metaText) {
            $add($document->descriptions->meta, self::FIELD_META);
        }

        return $words;
    }

    /**
     * The words of a name and codes, weighed as a document's: what the live tables' answer is ranked by.
     *
     * @param string $name The name as the storefront shows it.
     * @param string[] $codes The product's codes.
     *
     * @return array<string, array{0: int, 1: int}> Word => [parts, weight].
     *
     * @since  3.0.0
     */
    public static function wordsOfNameAndCodes(string $name, array $codes): array
    {
        $words = [];

        // The words of the name's first piece weigh more, as they name what the product is.
        foreach (WordFolding::pieces(WordFolding::fold($name)) as $index => $piece) {
            self::add(words: $words, text: $piece, field: self::FIELD_NAME, weight: $index === 0 ? self::NAME_START_WEIGHT : null);
        }

        foreach ($codes as $code) {
            self::add(words: $words, text: (string) $code, field: self::FIELD_CODE);
        }

        return $words;
    }

    /**
     * Add the words of a text from one part: the part's bit joins each word's parts, and a word keeps the best weight
     * it is given.
     *
     * @param array<string, array{0: int, 1: int}> $words Word => [parts, weight], completed in place.
     * @param string $text The text.
     * @param int $field The part it comes from (a FIELD_ bit).
     * @param int|null $weight Its weight when not the part's own.
     *
     * @since  3.0.0
     */
    private static function add(array &$words, string $text, int $field, ?int $weight = null): void
    {
        foreach (WordFolding::terms($text) as $term) {
            $words[$term] = [($words[$term][0] ?? 0) | $field, max($words[$term][1] ?? 0, $weight ?? self::WEIGHTS[$field])];
        }
    }

    /**
     * The weight of a part.
     *
     * @param int $field A FIELD_ bit.
     *
     * @since  3.0.0
     */
    public static function weightOf(int $field): int
    {
        return self::WEIGHTS[$field] ?? 1;
    }

    /**
     * Write a product's words, in every language given, as one change: the rows it no longer has removed, the new ones
     * added, the changed ones rewritten, and the product stamped with the build. Rows of a language not given (one no
     * longer a content language) are removed.
     *
     * @param int $itemId The product.
     * @param array<string, array<string, array{0: int, 1: int}>> $byLanguage Language => word => [parts, weight].
     * @param int $build The build the words are written in.
     *
     * @throws Throwable What the database met; the change is rolled back whole.
     *
     * @since  3.0.0
     */
    public static function write(int $itemId, array $byLanguage, int $build): void
    {
        if ($itemId <= 0) {
            return;
        }

        $db = self::db();
        $table = $db->quoteName(self::TABLE);
        $stored = [];

        foreach ($db->setQuery(
            'SELECT ' . $db->quoteName('lang') . ', ' . $db->quoteName('word') . ', ' . $db->quoteName('fields') . ', ' . $db->quoteName('weight')
            . ' FROM ' . $table . ' WHERE ' . $db->quoteName('item_id') . ' = ' . $itemId,
        )->loadRowList() ?: [] as [$language, $word, $fields, $weight]) {
            $stored[(string) $language][(string) $word] = [(int) $fields, (int) $weight];
        }

        $removed = [];
        $written = [];

        foreach ($stored as $language => $words) {
            foreach ($words as $word => $row) {
                if (!isset($byLanguage[$language][$word])) {
                    $removed[$language][] = (string) $word;
                }
            }
        }

        foreach ($byLanguage as $language => $words) {
            foreach ($words as $word => $row) {
                if (($stored[$language][$word] ?? null) !== $row) {
                    $written[] = '(' . $db->quote((string) $language) . ', ' . $db->quote((string) $word) . ', ' . $itemId . ', ' . (int) $row[0] . ', ' . (int) $row[1] . ')';
                }
            }
        }

        $db->transactionStart(true);

        try {
            foreach ($removed as $language => $words) {
                foreach (array_chunk($words, self::STATEMENT_ROWS) as $chunk) {
                    $db->setQuery(
                        'DELETE FROM ' . $table . ' WHERE ' . $db->quoteName('item_id') . ' = ' . $itemId
                        . ' AND ' . $db->quoteName('lang') . ' = ' . $db->quote((string) $language)
                        . ' AND ' . $db->quoteName('word') . ' IN (' . implode(', ', array_map([$db, 'quote'], $chunk)) . ')',
                    )->execute();
                }
            }

            foreach (array_chunk($written, self::STATEMENT_ROWS) as $chunk) {
                $db->setQuery(
                    'INSERT INTO ' . $table . ' (' . implode(', ', $db->quoteName(['lang', 'word', 'item_id', 'fields', 'weight'])) . ')'
                    . ' VALUES ' . implode(', ', $chunk)
                    . ' ON DUPLICATE KEY UPDATE ' . $db->quoteName('fields') . ' = VALUES(' . $db->quoteName('fields') . '), '
                    . $db->quoteName('weight') . ' = VALUES(' . $db->quoteName('weight') . ')',
                )->execute();
            }

            $db->setQuery(
                'UPDATE ' . $db->quoteName('#__alfa_items') . ' SET ' . $db->quoteName('search_build') . ' = ' . max(0, $build)
                . ' WHERE ' . $db->quoteName('id') . ' = ' . $itemId,
            )->execute();

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }
    }

    /**
     * Remove every word of products: products no longer in the shop.
     *
     * @param int[] $itemIds The products.
     *
     * @since  3.0.0
     */
    public static function remove(array $itemIds): void
    {
        $itemIds = self::ids(itemIds: $itemIds);
        $db = self::db();

        foreach (array_chunk($itemIds, self::STATEMENT_ROWS) as $chunk) {
            $db->setQuery(
                'DELETE FROM ' . $db->quoteName(self::TABLE) . ' WHERE ' . $db->quoteName('item_id') . ' IN (' . implode(',', $chunk) . ')',
            )->execute();
        }
    }

    /**
     * Products whose texts change, owed their words: set back to build 0, so a search reads them through the live
     * tables until they are written again. Called with the change, before its rows are written, as a rebuild's mark is.
     *
     * @param int[] $itemIds The products.
     *
     * @since  3.0.0
     */
    public static function owe(array $itemIds): void
    {
        $itemIds = self::ids(itemIds: $itemIds);
        $db = self::db();

        foreach (array_chunk($itemIds, self::OWE_RANGE) as $range) {
            $db->setQuery(
                'UPDATE ' . $db->quoteName('#__alfa_items') . ' SET ' . $db->quoteName('search_build') . ' = 0'
                . ' WHERE ' . $db->quoteName('id') . ' IN (' . implode(',', $range) . ') AND ' . $db->quoteName('search_build') . ' <> 0',
            )->execute();
        }

        self::$coverage = [];
    }

    /**
     * The products a condition names, owed their words (a change of a category, a brand or a field that reaches them),
     * in ranges of 1,000 ids: one statement per range, never one per product, and only for ranges that hold products
     * (ItemIdRanges), so ids far apart cost nothing for the span between them.
     *
     * @param string $condition An SQL condition on #__alfa_items (its column names bare), from core's own code only.
     *
     * @since  3.0.0
     */
    public static function oweWhere(string $condition): void
    {
        $db = self::db();
        $items = $db->quoteName('#__alfa_items');

        foreach (ItemIdRanges::starts(db: $db, size: self::OWE_RANGE) as $from) {
            $db->setQuery(
                'UPDATE ' . $items . ' SET ' . $db->quoteName('search_build') . ' = 0 WHERE ' . $db->quoteName('id')
                . ' BETWEEN ' . $from . ' AND ' . ($from + self::OWE_RANGE - 1) . ' AND ' . $db->quoteName('search_build') . ' <> 0'
                . ($condition === '' ? '' : ' AND (' . $condition . ')'),
            )->execute();
        }

        self::$coverage = [];
    }

    /**
     * The products whose own SKU, GTIN or MPN begins with a typed code, as a subquery of their ids (item_id): the
     * index's code words, read by their beginning on the primary key in the default language (a product's codes are
     * the same in every language). Null when the text holds no word. Every product, whatever its state.
     *
     * @param DatabaseInterface $db The connection.
     * @param string $search The code as typed.
     *
     * @since  3.0.0
     */
    public static function codeWordsSql(DatabaseInterface $db, string $search): ?string
    {
        $pieces = WordFolding::pieces(WordFolding::fold($search));

        if ($pieces === []) {
            return null;
        }

        $word = WordFolding::cut(word: $pieces[0]);

        return 'SELECT DISTINCT ' . $db->quoteName('w.item_id') . ' FROM ' . $db->quoteName(self::TABLE, 'w')
            . ' WHERE ' . $db->quoteName('w.lang') . ' = ' . $db->quote(LanguageTag::normalize(MultilingualHelper::getDefaultLanguageTag()))
            . ' AND ' . (WordFolding::length($word) > 1
                ? $db->quoteName('w.word') . ' LIKE ' . $db->quote($db->escape($word, true) . '%')
                : $db->quoteName('w.word') . ' = ' . $db->quote($word))
            . ' AND (' . $db->quoteName('w.fields') . ' & ' . self::FIELD_CODE . ') <> 0';
    }

    /**
     * The language of the index a search in a language reads: that language when the index covers it, else the
     * default language, whose words a language without its own stands in for.
     *
     * @param string $tag A language tag in any form.
     *
     * @since  3.0.0
     */
    public static function languageFor(string $tag): string
    {
        $language = LanguageTag::normalize($tag);

        return isset(self::state()['since'][$language]) ? $language : LanguageTag::normalize(MultilingualHelper::getDefaultLanguageTag());
    }

    /**
     * What a search in a language reads through the live tables: the products the index does not represent in that
     * language (not written yet, written before the language came, or owed their words after a change) and those
     * marked owed a rebuild of their projections, at most {@see self::LIVE_ITEMS} of them, the unrepresented first.
     * Partial when more unrepresented products are waiting than the bound: those are not searched at all. Products
     * marked owed past the bound are read through their stored words.
     *
     * @param string $language Storage form.
     * @param bool $published Only published products (the storefront); else every product (the admin's list).
     *
     * @return array{since: ?int, live: int[], partial: bool} The build a product must be written in to be read through
     *                                                        the index (null when the index has none in the language),
     *                                                        the products read live, and whether more are waiting.
     *
     * @since  3.0.0
     */
    public static function coverage(string $language, bool $published): array
    {
        $key = $language . '|' . ($published ? 1 : 0);

        if (isset(self::$coverage[$key])) {
            return self::$coverage[$key];
        }

        $db = self::db();
        $items = $db->quoteName('#__alfa_items');
        $state = $db->quoteName('state') . ' = 1';
        $since = self::state()['since'][$language] ?? null;

        $unrepresented = array_map('intval', $db->setQuery(
            $since === null
                ? 'SELECT ' . $db->quoteName('id') . ' FROM ' . $items . ($published ? ' WHERE ' . $state : '') . ' ORDER BY ' . $db->quoteName('id')
                : 'SELECT ' . $db->quoteName('id') . ' FROM ' . $items . ' WHERE ' . $db->quoteName('search_build') . ' < ' . $since
                    . ($published ? ' AND ' . $state : '') . ' ORDER BY ' . $db->quoteName('search_build') . ', ' . $db->quoteName('id'),
            0,
            self::LIVE_ITEMS + 1,
        )->loadColumn() ?: []);
        $partial = \count($unrepresented) > self::LIVE_ITEMS;
        $live = \array_slice($unrepresented, 0, self::LIVE_ITEMS);
        $room = self::LIVE_ITEMS - \count($live);

        if ($since !== null && $room > 0) {
            $marked = $db->setQuery(
                'SELECT ' . $db->quoteName('id') . ' FROM ' . $items . ' WHERE ' . $db->quoteName('projection_dirty_at') . ' IS NOT NULL'
                . ' AND ' . $db->quoteName('search_build') . ' >= ' . $since . ($published ? ' AND ' . $state : '')
                . ' ORDER BY ' . $db->quoteName('projection_dirty_at') . ', ' . $db->quoteName('id'),
                0,
                $room,
            )->loadColumn() ?: [];
            $live = array_merge($live, array_map('intval', $marked));
        }

        return self::$coverage[$key] = ['since' => $since, 'live' => $live, 'partial' => $partial];
    }

    /**
     * Where the index stands, for the operator: the products in the shop, those written in the current build, those
     * the current build still owes, and the state.
     *
     * @return array{items: int, current: int, owed: int, state: array{build: int, signature: string, since: array<string, int>, built_at: ?string, passed_at: ?string}}
     *
     * @since  3.0.0
     */
    public static function progress(): array
    {
        $state = self::state();
        $db = self::db();
        $items = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_items'))->loadResult();
        $owed = $state['build'] < 1 ? $items : (int) $db->setQuery(
            'SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_items') . ' WHERE ' . $db->quoteName('search_build') . ' < ' . $state['build'],
        )->loadResult();

        return ['items' => $items, 'current' => max(0, $items - $owed), 'owed' => $owed, 'state' => $state];
    }

    /**
     * Unique positive ids, ascending.
     *
     * @param array<int|string> $itemIds Raw ids.
     *
     * @return int[]
     *
     * @since  3.0.0
     */
    private static function ids(array $itemIds): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));
        sort($itemIds);

        return $itemIds;
    }

    /**
     * The site's connection.
     *
     * @since  3.0.0
     */
    private static function db(): DatabaseDriver
    {
        return TransactionState::driver(Factory::getContainer()->get('DatabaseDriver'));
    }
}
