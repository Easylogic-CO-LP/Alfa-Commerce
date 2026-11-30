<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Search;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * The shop's own search: the storefront listing, the type-ahead and the search modules read the catalogue through it
 * whenever no installed engine is chosen and ready ({@see SearchProviderFactory}).
 *
 * It reads the shop's word index ({@see WordIndex}, {@see WordMatcher}): published products holding every word of the
 * search, by the beginning of their words, the best matches first. It covers what the database search always covered
 * (names as the storefront shows them in the language, codes of products and variants, variant names, values of
 * searchable fields, and brands, categories, descriptions and aliases as the search settings declare), and never scans
 * a text with a leading wildcard.
 *
 * WHILE THE INDEX IS NOT COMPLETE. The products the index does not represent in the search's language yet (its first
 * build running after the update, a product changed and owed its words, a language added) and those marked owed a
 * rebuild are read through the live tables ({@see CatalogJoinProvider}), at most {@see WordIndex::LIVE_ITEMS} of them,
 * and ranked by their names and codes with the index's own weights. When more unrepresented products are waiting than
 * that bound, the answer says it is partial ({@see SearchResult::$partial}) and the storefront tells the shopper so:
 * never silently wrong.
 *
 * Visibility stays the catalogue's: this answers candidate ids, which the listing's query filters by the visitor's
 * access, the publish window and the stock rule.
 *
 * @since  2.3.0
 */
final class WordIndexProvider implements SearchProviderInterface
{
    /**
     * @since  2.3.0
     */
    private readonly WordMatcher $matcher;

    /**
     * @since  2.3.0
     */
    private readonly CatalogJoinProvider $live;

    /**
     * @param DatabaseInterface|null $db Injected for testing; defaults to the container driver.
     * @param WordMatcher|null $matcher Injected for testing.
     * @param CatalogJoinProvider|null $live Injected for testing: what reads the products the index does not represent.
     *
     * @since  2.3.0
     */
    public function __construct(?DatabaseInterface $db = null, ?WordMatcher $matcher = null, ?CatalogJoinProvider $live = null)
    {
        $db ??= Factory::getContainer()->get('DatabaseDriver');
        $this->matcher = $matcher ?? new WordMatcher($db);
        $this->live = $live ?? new CatalogJoinProvider($db);
    }

    /**
     * Candidate item ids for a keyword, best first.
     *
     * @param SearchQuery $query The query.
     *
     * @since  2.3.0
     */
    public function search(SearchQuery $query): SearchResult
    {
        // Products only: any other entity is answered empty in its own domain, as the live tables answer it.
        if ($query->entity !== SearchEntity::ITEM) {
            return new SearchResult(entity: $query->entity);
        }

        try {
            $tag = LanguageTag::from($query->lang);
        } catch (InvalidArgumentException) {
            $tag = null;
        }

        $words = WordMatcher::queryWords(keyword: $query->keyword, language: $tag);

        if ($words === []) {
            return new SearchResult();
        }

        $language = LanguageTag::normalize($query->lang);

        try {
            $coverage = WordIndex::coverage(language: $language, published: true);
            $scores = [];
            $cut = false;

            if ($coverage['since'] !== null) {
                ['scores' => $scores, 'cut' => $cut] = $this->matcher->match(
                    words:     $words,
                    language:  $language,
                    since:     $coverage['since'],
                    published: true,
                    without:   $coverage['live'],
                );
            }

            if ($coverage['live'] !== []) {
                $found = $this->live->searchWithin(query: $query, itemIds: $coverage['live'])->ids();

                foreach ($this->matcher->liveScores(itemIds: $found, words: $words, language: $language) as $itemId => $score) {
                    $scores[$itemId] = $score;
                }
            }
        } catch (Throwable $e) {
            // The index and the tables it reads are made at installation: a failure here is a fault to fix, logged, and
            // the shopper is answered with no results rather than an error page.
            Log::add('[WordIndexProvider] The search failed for language ' . $language . ': ' . ErrorText::of($e), Log::ERROR, 'com_alfa.search');

            return new SearchResult();
        }

        // Best first; equal scores by id, so the same search always lists the same order.
        $ids = array_keys($scores);
        usort($ids, static fn (int $a, int $b): int => [$scores[$b], $a] <=> [$scores[$a], $b]);

        $limitApplied = $cut || \count($ids) > $query->limit;

        return new SearchResult(
            ids:          \array_slice($ids, 0, max(0, $query->limit)),
            limitApplied: $limitApplied,
            partial:      $coverage['partial'],
        );
    }
}
