<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 *
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Search;

defined('_JEXEC') or die;

/**
 * Request-scoped memo in front of another provider.
 *
 * Rendering one catalog page executes retrieval once for the listing and once
 * more per filterable field, because the facet builder clones the model and
 * rebuilds the same query. Every one of those calls carries the SAME keyword and
 * language, so without a memo a seven-facet catalog pays eight identical
 * full-document scans per request: the dominant cost of the search path.
 *
 * The cache is static (one PHP request = one process) and keyed on the WHOLE query,
 * principals included. Retrieval is read-only, so serving a repeat call from memory
 * is indistinguishable from re-running it, but only while the key is complete.
 *
 * THE PRINCIPALS ARE PART OF THE KEY, and that is a correctness requirement rather
 * than a precaution. {@see SearchQuery} carries who is asking precisely so an engine
 * that can filter natively resolves visibility itself instead of returning candidates
 * for the catalogue to discard. The moment such an engine is installed, two visitors
 * with different usergroups issuing the same keyword in the same request (a shopper
 * and an administrator previewing, a guest and a logged-in customer under a shared
 * cache warm-up) legitimately get DIFFERENT result sets, and a key that omits them
 * hands the first visitor's set to the second. The Indexed SQL engine ignores the
 * principals, so this costs nothing today; it exists so that installing an engine
 * cannot introduce a leak in a class the engine author never sees.
 *
 * @since  2.0.0
 */
final class MemoizedSearchProvider implements SearchProviderInterface
{
    /**
     * @var array<string, SearchResult>
     *
     * @since  2.0.0
     */
    private static array $cache = [];

    /**
     * @param SearchProviderInterface $inner The provider whose results are memoised.
     * @param string $scope Distinguishes provider compositions sharing the cache.
     *
     * @since  2.0.0
     */
    public function __construct(
        private readonly SearchProviderInterface $inner,
        private readonly string $scope = 'catalog',
    ) {
    }

    /**
     * Return the memoised result, executing the inner provider only on a miss.
     *
     * A RE-READ OF A RENDERED SEARCH IS THAT SEARCH'S ANSWER. A read without a context (a facet, a count of the panel)
     * of a search this request has already answered for a rendered result set is served that answer's ids, without
     * its handle: the provider is asked once for the page, and the handle stays the rendered read's own. A re-read that
     * comes before any rendered read of its search asks the provider itself, with no context, as before.
     *
     * @param SearchQuery $query The normalised search request.
     *
     *
     * @since  2.0.0
     */
    public function search(SearchQuery $query): SearchResult
    {
        $key = $this->keyFor($query);

        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        // Kept beside the answers, with the context '*', which no query's context spells (none, '-', or a context's
        // key), so whatever empties the memo empties it too.
        $rendered = $this->keyWith(query: $query, context: '*', intent: self::retrievalOf($query->intent));

        if ($query->context === null && isset(self::$cache[$rendered])) {
            $answer = self::$cache[$rendered];

            return self::$cache[$key] = new SearchResult(entity: $answer->entity, ids: $answer->ids, limitApplied: $answer->limitApplied, partial: $answer->partial);
        }

        $result = $this->inner->search($query);

        if ($query->context !== null && !isset(self::$cache[$rendered])) {
            self::$cache[$rendered] = $result;
        }

        return self::$cache[$key] = $result;
    }

    /**
     * The cache key: every input that can change the result, and nothing else.
     *
     * Groups are SORTED before they are folded in, so the same visitor keyed twice
     * within a request cannot miss their own entry because the policy happened to
     * return their usergroups in another order.
     *
     * The keyword goes LAST and the parts are joined with a separator that cannot
     * occur in the fixed-width fields before it, so no combination of inputs can
     * spell another combination's key.
     *
     * @param SearchQuery $query The request being keyed.
     *
     *
     * @since  2.0.0
     */
    private function keyFor(SearchQuery $query): string
    {
        // THE RENDERED READ NEVER SHARES AN ENTRY WITH A RE-READ: a facet sub-model's read carries no context and the
        // listing's does, so the handle-bearing answer stays the listing's own (a re-read after it is served its ids
        // alone, search()). Only for a provider that can attribute: core's own providers (the word index's and the live
        // tables') never mint a handle, so their answer is the same with a context or without, and the two reads share
        // one entry (no query more). The count a later page of the listing makes before its cards carries the cards'
        // context at the start asked for, so on a page of the result the two share one entry (one call).
        return $this->keyWith(
            query: $query,
            context: $this->inner instanceof WordIndexProvider || $this->inner instanceof CatalogJoinProvider ? '-' : ($query->context?->key() ?? '-'),
            intent: $query->intent->value,
        );
    }

    /**
     * What a search retrieves by, of its intent: an expressed search and its continuation (a later page, a facet's
     * re-read) read the same candidates and differ only in what is recorded; a type-ahead or a system read keeps its own.
     *
     * @param SearchIntent $intent The query's intent.
     *
     * @since  2.3.0
     */
    private static function retrievalOf(SearchIntent $intent): string
    {
        return $intent === SearchIntent::CONTINUATION ? SearchIntent::SEARCH->value : $intent->value;
    }

    /**
     * A key of the memo: every input of the query that can change the result, with the context and the intent given.
     *
     * @param SearchQuery $query The request being keyed.
     * @param string $context The context part: a context's key, '-' for none, '*' for any.
     * @param string $intent The intent part.
     *
     * @since  2.3.0
     */
    private function keyWith(SearchQuery $query, string $context, string $intent): string
    {
        $groups = array_map('intval', $query->groups);
        sort($groups, SORT_NUMERIC);

        // The entity and the intent sit BEFORE the keyword, like every other
        // fixed-vocabulary part, so the documented invariant above (keyword last,
        // nothing can spell another combination's key) keeps holding by construction
        // rather than by accident. THE INTENT IS PART OF THE KEY for the same reason
        // the principals are: the moment an engine widens TYPEAHEAD retrieval (a
        // prefix group of an installed engine), the same keyword under two intents legitimately
        // returns DIFFERENT result sets, and a key that omits it hands a keystroke's
        // widened answer to the expressed search that follows it in the same request.
        return implode('|', [
            $this->scope,
            $query->lang,
            $query->limit,
            $query->userId,
            implode(',', $groups),
            $query->entity->value,
            $intent,
            $context,
            $query->keyword,
        ]);
    }
}
