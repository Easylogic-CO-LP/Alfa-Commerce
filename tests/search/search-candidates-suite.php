<?php

/**
 * A SEARCH THAT MATCHES MORE PRODUCTS THAN IT READS SAYS SO: THE CANDIDATE CAP IS A NAMED WORK BOUND OF ONE REQUEST,
 * NEVER A SILENT TOTAL.
 *
 *   SN1  ★ the listing's cap (1000) and the suggestions' cap (200) are named bounds;
 *   SN2  ★ the shop's own search (WordIndexProvider, the provider the listing reads through unless an installed engine
 *        is ready) says when it cut its candidates: asked for one product of a word several products carry, it answers
 *        one and says more matched; asked for all of them, it says nothing was cut;
 *   SN3  ★ the listing's model carries that to its reader: the cap it reports is the one it read with, set by the answer
 *        of the provider it reads through, asked as the listing asks (the same words, language, intent and cap), so
 *        the two compare like with like; none when that answer found every match;
 *   SN4  ★ the listing says it where the results are (inside the region a filter swaps), and its region's name says it;
 *   SN5  ★ the REST catalogue says it in meta.warnings (code search_limit, the cap in its detail), after the answer's
 *        other warnings, and adds none when the search found every match;
 *   SN6  ★ the REST catalogue list is a listing, never a type-ahead: its pages declare the search expressed, then
 *        continued, as the storefront's listing declares them, and its search asks the listing's 1000 candidates on its
 *        first page and on a later one (read from the request's memo of searches, whatever the shop's products match).
 *
 * Read only: the shop's own products are searched, nothing is written.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/search/search-candidates-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', \dirname(__DIR__, 5));

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Search\MemoizedSearchProvider;
use Alfa\Component\Alfa\Administrator\Service\Search\QueryNormalizer;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchIntent;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchProviderFactory;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchQuery;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndexProvider;
use Alfa\Component\Alfa\Api\Controller\CatalogitemsController;
use Alfa\Component\Alfa\Api\Model\CatalogitemsModel;
use Alfa\Component\Alfa\Api\View\Catalogitems\JsonapiView as CatalogApiView;
use Alfa\Component\Alfa\Site\Model\ItemsModel;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\JsonapiDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadIdentity(new User(0));

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();

$pass = 0;
$fail = 0;
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got) . "\n        want " . json_encode($want) . "\n";
};

// ── SN1 ──────────────────────────────────────────────────────────────────────
echo "SN1 the named bounds\n";
$model = new \ReflectionClass(ItemsModel::class);
$check('SN1 ★ the listing reads at most 1000 candidates, a named bound', ItemsModel::SEARCH_CANDIDATE_LIMIT, 1000);
$check('SN1 ★ the suggestions read at most 200', $model->getConstant('TYPEAHEAD_CANDIDATE_LIMIT'), 200);

// ── SN2 ──────────────────────────────────────────────────────────────────────
echo "SN2 the provider says when it cut\n";
// A word several published products carry in their name, in the site's default language.
$lang = MultilingualHelper::getDefaultLanguageTag();
$suffix = strtolower(str_replace('-', '_', $lang));
$names = $db->setQuery(
    "SELECT n.name FROM `{$p}alfa_items_{$suffix}` n JOIN `{$p}alfa_items` a ON a.id = n.id_item WHERE a.state = 1",
    0,
    2000,
)->loadColumn() ?: [];
$words = [];

foreach ($names as $name) {
    foreach (array_unique((new QueryNormalizer())->tokens((string) $name)) as $token) {
        if (mb_strlen($token) >= 4) {
            $words[$token] = ($words[$token] ?? 0) + 1;
        }
    }
}

arsort($words);
$word = (string) array_key_first(array_filter($words, static fn (int $count): bool => $count >= 2));

if ($word === '') {
    echo "  skip  SN2 SN3: no word of four letters is carried by two published products\n";
} else {
    // The index's state as it stands now, not as an earlier read of this process kept it.
    WordIndex::forget();
    $provider = new WordIndexProvider($db);
    $cut = $provider->search(SearchQuery::forCurrentVisitor(keyword: $word, lang: $lang, limit: 1, intent: SearchIntent::SEARCH));
    $whole = $provider->search(SearchQuery::forCurrentVisitor(keyword: $word, lang: $lang, limit: 100000, intent: SearchIntent::SEARCH));
    $check('SN2 ★ asked for one, it answers one and says more matched', [\count($cut->ids()), $cut->limitApplied], [1, true]);
    $check('SN2 ★ asked for all, nothing was cut', [\count($whole->ids()) >= 2, $whole->limitApplied], [true, false]);

    // ── SN3 ──────────────────────────────────────────────────────────────────
    echo "SN3 the listing's model\n";
    $items = new ItemsModel(['ignore_request' => true]);
    $items->setState('filter.search', $word);
    $items->setState('search.intent', SearchIntent::SEARCH->value);
    $items->setState('list.limit', 20);
    $items->setState('list.start', 0);
    $items->getItems();
    // The provider the listing reads through, asked as the listing asks: what it answers is what the listing reports.
    $asListed = (new SearchProviderFactory())->getCatalogProvider()->search(
        SearchQuery::forCurrentVisitor(keyword: (new QueryNormalizer())->normalize($word), lang: MultilingualHelper::getCurrentLanguageTag(), limit: ItemsModel::SEARCH_CANDIDATE_LIMIT, intent: SearchIntent::SEARCH),
    );
    $limited = $asListed->limitApplied;
    $check('SN3 ★ the cap the listing reports is the answer of the provider it reads through: ' . ($limited ? 'more than 1000 matched' : 'every match read'), $items->getSearchLimit(), $limited ? ItemsModel::SEARCH_CANDIDATE_LIMIT : null);
}

$source = (string) file_get_contents(JPATH_ROOT . '/components/com_alfa/src/Model/ItemsModel.php');
$check('SN3 ★ the model sets the cap from the provider\'s answer and clears it for every build', [str_contains($source, "if (\$result->limitApplied) {\n                        \$this->searchLimitReached = \$candidateLimit;"), str_contains($source, '$this->searchLimitReached = null;')], [true, true]);

// ── SN4 ──────────────────────────────────────────────────────────────────────
echo "SN4 the listing says it\n";
$template = (string) file_get_contents(JPATH_ROOT . '/components/com_alfa/tmpl/items/default.php');
$view = (string) file_get_contents(JPATH_ROOT . '/components/com_alfa/src/View/Items/HtmlView.php');
$region = substr($template, (int) strpos($template, '<section data-results'), (int) strpos($template, '</section>') - (int) strpos($template, '<section data-results'));
$check('SN4 ★ the note is inside the results region a filter swaps', str_contains($region, 'data-search-limited'), true);
$check('SN4 ★ the region\'s name says it too', str_contains($view, "Text::sprintf('COM_ALFA_ITEMS_SEARCH_LIMITED', \$this->searchLimit)"), true);

// ── SN5 ──────────────────────────────────────────────────────────────────────
echo "SN5 the REST catalogue says it\n";
// The REST view over a stand-in of its model that reports a cap (or none), with the page bound's warning already
// given: the meta the view leaves. No rows are asked, only the meta.
$restMeta = static function (?int $cap): array {
    $model = new class (['ignore_request' => true]) extends CatalogitemsModel {
        public ?int $cap = null;

        public function getSearchLimit(): ?int
        {
            return $this->cap;
        }

        public function pricesPending(): bool
        {
            return false;
        }

        public function getPagination()
        {
            return new Pagination(0, 0, 20);
        }
    };
    $model->cap = $cap;
    $view = new CatalogApiView(['contentType' => 'catalogitems', 'base_path' => JPATH_API . '/components/com_alfa']);
    $view->setModel($model, true);
    $document = new JsonapiDocument();
    $document->addMeta('warnings', [['code' => 'page_limit', 'detail' => 'the page bound', 'parameter' => 'page[limit]']]);
    $view->setDocument($document);
    $view->displayList([]);

    return (array) ($document->toArray()['meta'] ?? []);
};
$capped = (array) ($restMeta(ItemsModel::SEARCH_CANDIDATE_LIMIT)['warnings'] ?? []);
$check('SN5 ★ a search past the cap: the page bound\'s warning, then search_limit on filter[search]', [array_column($capped, 'code'), $capped[1]['parameter'] ?? null], [['page_limit', 'search_limit'], 'filter[search]']);
$check('SN5 ★ its detail names the cap', (string) ($capped[1]['detail'] ?? ''), Text::sprintf('COM_ALFA_API_SEARCH_LIMIT', ItemsModel::SEARCH_CANDIDATE_LIMIT));
$check('SN5 ★ the detail is the shop\'s words, the cap in them', str_contains((string) ($capped[1]['detail'] ?? ''), (string) ItemsModel::SEARCH_CANDIDATE_LIMIT), true);
$check('SN5 ★ a search that found every match adds no warning', array_column((array) ($restMeta(null)['warnings'] ?? []), 'code'), ['page_limit']);

// ── SN6 ──────────────────────────────────────────────────────────────────────
echo "SN6 the REST catalogue list is a listing\n";
$check('SN6 ★ a listing page declares the search expressed first, continued after, never a type-ahead', [SearchIntent::ofListingPage(0), SearchIntent::ofListingPage(CatalogitemsController::LIST_PAGE_MOST)], [SearchIntent::SEARCH, SearchIntent::CONTINUATION]);
$controller = (string) file_get_contents(JPATH_API . '/components/com_alfa/src/Controller/CatalogitemsController.php');
$check('SN6 ★ the REST catalogue declares it for its search, as the storefront listing does', [str_contains($controller, "\$this->modelState->set('search.intent', SearchIntent::ofListingPage("), str_contains($source, "\$this->setState('search.intent', SearchIntent::ofListingPage(")], [true, true]);

// The search a page of the REST catalogue asks, as its controller leaves the model's state: the limit and the intent
// in the key the request's memo of searches keeps it under (scope, language, limit, user, groups, entity, intent,
// context, keyword).
$memo = new \ReflectionProperty(MemoizedSearchProvider::class, 'cache');
$probe = 'sncapprobe' . random_int(1000, 9999);
$askedBy = static function (int $offset) use ($memo, $probe): array {
    $model = new CatalogitemsModel(['ignore_request' => true]);
    $model->setState('filter.search', $probe);
    $model->setState('search.intent', SearchIntent::ofListingPage(offset: $offset)->value);
    $model->setState('filter.state', '1');
    $model->setState('list.limit', CatalogitemsController::LIST_PAGE_MOST);
    $model->setState('list.start', $offset);
    $model->getItems();
    $asked = [];

    foreach (array_keys((array) $memo->getValue()) as $key) {
        $parts = explode('|', (string) $key);

        if (end($parts) === $probe) {
            $asked[] = [(int) ($parts[2] ?? 0), (string) ($parts[6] ?? '')];
        }
    }

    return $asked;
};
$first = $askedBy(0);
$later = $askedBy(CatalogitemsController::LIST_PAGE_MOST);
$check('SN6 ★ the first page asks the listing\'s candidates as the search expressed', \in_array([ItemsModel::SEARCH_CANDIDATE_LIMIT, SearchIntent::SEARCH->value], $first, true), true);
$check('SN6 ★ a later page asks them as that search continued', \in_array([ItemsModel::SEARCH_CANDIDATE_LIMIT, SearchIntent::CONTINUATION->value], $later, true), true);
$check('SN6 ★ no page of the list asks a type-ahead\'s few', array_values(array_filter([...$first, ...$later], static fn (array $one): bool => $one[1] === SearchIntent::TYPEAHEAD->value)), []);

echo "\nsearch candidates: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
