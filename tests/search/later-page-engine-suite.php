<?php

/**
 * A PAGE OF A PRODUCT SEARCH ASKS AN ATTRIBUTING ENGINE ONCE.
 *
 * A later page of the listing counts its result set first, to clamp its start to the last page (pagination's own start),
 * then reads its cards. With an installed engine whose answer depends on the rendered result set (it may mint a handle
 * for a query that carries a ResultSetContext), the count carries the cards' context at the start asked for, so on a
 * page of the result the two reads are one query (the request's memo serves the cards), and a start past the last page
 * is asked a second time for the cards, with the last page's offset, whose handle alone is rendered. The re-reads of the
 * same search that follow without a context (the facets, a panel's counts) are served the rendered answer's products
 * without its handle; one that comes first asks the engine itself. With no field value selected the listing reads no
 * facet before its own search.
 *
 *   [LE1] ★ the first page: one query, the search intent, the context at 0, its handle on the result set, which counts
 *         every product answered; no facet read before it.
 *   [LE2] ★ a later page on the result: one query, the continuation intent, the context at the page's start; its handle
 *         on the result set, its cards the page's own.
 *   [LE3] ★ a start past the last page: two queries, the count at the start asked for, then the cards at the last
 *         page's offset; the result set carries the second answer's handle, and its cards are the last page's.
 *   [LE4] ★ a facet re-read after the listing's read asks the engine nothing: it is served the listing's products, without
 *         the handle, which stays the listing's.
 *   [LE5] a facet re-read before the listing's read asks the engine itself, with no context, and gets no handle; the
 *         listing's own read then asks with its context and keeps the handle it is given.
 *
 * The page size is the smallest one a visitor may ask for (the shop's page sizes, else the stock ones), and the starts
 * are on its pages, as pagination writes them. The products are the run's own (harness OwnProduct), two pages and one
 * more, made in this process's copies of the catalogue (harness HeldCatalogue), the work sealed: every arm runs on a
 * shop that holds no product, and the shop's own products are in no answer.
 *
 * The engine is a probe registered for this run (an alfa-search plugin as installed engines are, made in this process
 * and selected in the Options for this process alone): it answers the run's products for any keyword, and a handle
 * named after the number of queries it has answered for any query that carries a context.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/search/later-page-engine-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\define('_JEXEC', 1);
\define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

\defined('JDEBUG') or \define('JDEBUG', false);

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';

use Alfa\Component\Alfa\Administrator\Event\Search\CollectSearchEnginesEvent;
use Alfa\Component\Alfa\Administrator\Field\ListLimitboxField;
use Alfa\Component\Alfa\Administrator\Service\Search\MemoizedSearchProvider;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchEngineInterface;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchIndexerInterface;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchProviderInterface;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchQuery;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchResult;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
$app->loadDocument();
$app->loadIdentity(new User(0));

\define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
\define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n";
    echo '       got:  ', json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    echo '       want: ', json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
};

/** A section that stops is one failure; the next section still runs. */
$stopped = static function (string $name, \Throwable $e) use (&$fail): void {
    $fail++;
    echo "  FAIL [{$name}] stopped: ", \get_class($e), ': ', $e->getMessage(), ' (', basename($e->getFile()), ':', $e->getLine(), ")\n";
};

echo "A page of a product search asks an attributing engine once\n", str_repeat('=', 70), "\n";

/** The probe engine: the run's products for any keyword, a handle per query that carries a context. */
final class LaterPageProbeProvider implements SearchProviderInterface
{
    /** @var list<int> The run's products, which it answers. */
    public static array $ids = [];

    /** @var list<array{intent: string, context: ?string}> */
    public static array $queries = [];

    public function search(SearchQuery $query): SearchResult
    {
        self::$queries[] = ['intent' => $query->intent->value, 'context' => $query->context?->key()];

        return new SearchResult(ids: self::$ids, eventId: $query->context !== null ? 'h-' . \count(self::$queries) : null);
    }
}

final class LaterPageProbeEngine implements SearchEngineInterface
{
    public function key(): string
    {
        return 'laterpageprobe';
    }

    public function label(): string
    {
        return 'Later page probe';
    }

    public function provider(): SearchProviderInterface
    {
        return new LaterPageProbeProvider();
    }

    public function indexer(): SearchIndexerInterface
    {
        throw new \RuntimeException('The probe engine has no index.');
    }

    public function isReady(): bool
    {
        return true;
    }
}

final class LaterPageProbePlugin extends CMSPlugin
{
    public function onCollectSearchEngines(CollectSearchEnginesEvent $event): void
    {
        $event->addEngine('alfa-search.laterpageprobe', new LaterPageProbeEngine(), '1.0.0');
    }
}

// The catalogue, this process's copies from here, the work sealed. First: the copies give the process its extensions
// and the component its settings anew (ProcessSeam), so the probe is registered and selected after them.
HeldCatalogue::engage($db);
ProcessSeam::seal();

$probe = new LaterPageProbePlugin(['name' => 'laterpageprobe', 'type' => 'alfa-search', 'params' => '{}']);
$probe->setApplication($app);
ExtensionHelper::$extensions[PluginInterface::class]['laterpageprobe:alfa-search'] = $probe;
PluginHelper::getPlugin('alfa-search');
$plugins = new \ReflectionProperty(PluginHelper::class, 'plugins');
$plugins->setValue(null, array_merge((array) $plugins->getValue(), [(object) ['type' => 'alfa-search', 'name' => 'laterpageprobe', 'params' => '{}', 'id' => 0]]));
$params = ComponentHelper::getParams('com_alfa');
$engineBefore = $params->get('search_engine');
$params->set('search_engine', 'laterpageprobe');

$mvc = $app->bootComponent('com_alfa')->getMVCFactory();
$input = $app->getInput();

/** A request-driven listing model of a new request: the memo of provider answers is per request. */
$listing = static function (array $request) use ($mvc, $input): object {
    (new \ReflectionProperty(MemoizedSearchProvider::class, 'cache'))->setValue(null, []);

    foreach (['filter', 'list', 'limitstart', 'layout', 'id', 'position', 'tmpl'] as $key) {
        $input->set($key, $request[$key] ?? null);
    }

    $app = Factory::getApplication();

    foreach (['com_alfa.items.list', 'com_alfa.items.filter', 'com_alfa.items.list.fullordering'] as $key) {
        $app->setUserState($key, null);
    }

    LaterPageProbeProvider::$queries = [];

    return $mvc->createModel('Items', 'Site');
};
$keyword = 'later' . bin2hex(random_bytes(3));

try {
    // The smallest page size a visitor may ask for: a size the listing does not offer is not taken from the request.
    $sizes = array_values(array_filter($listing([])->getListLimits() ?: ListLimitboxField::stockLimits(), static fn (int $size): bool => $size > 0));
    sort($sizes);
    $size = (int) ($sizes[0] ?? 25);
    $ids = static fn (array $items): array => array_map(static fn (object $item): int => (int) $item->id, $items);
    $page = static fn (int $start): object => $listing(['filter' => ['search' => $keyword], 'list' => ['limit' => $size], 'limitstart' => $start ?: null]);

    // Two pages and one more: a page on the result that is not its last, and a last page of its own.
    for ($made = 0; $made < 2 * $size + 1; $made++) {
        LaterPageProbeProvider::$ids[] = OwnProduct::make(db: $db, tag: $keyword);
    }

    $total = \count(LaterPageProbeProvider::$ids);
    echo "  page size {$size}, {$total} products of the run's own\n";

    // [LE1] The first page.
    echo "\n[LE1] the first page\n";
    $first = $page(0);
    $firstIds = $ids($first->getItems() ?: []);
    $check('[LE1] ★ the first page asks once, as the search, at 0, with no facet read before it, carries that handle, and counts every product answered', [
        LaterPageProbeProvider::$queries, $first->getResultAttribution()?->handle, \count($firstIds), (int) $first->getTotal(),
    ], [[['intent' => 'search', 'context' => 'relevance@0']], 'h-1', $size, $total]);

    // [LE2] A later page on the result.
    echo "\n[LE2] a later page on the result\n";
    $later = $page($size);
    $laterIds = $ids($later->getItems() ?: []);
    $check('[LE2] ★ page 2 asks once, as the search continued: its count and its cards share the answer at the page\'s start, whose handle the result set carries', [
        LaterPageProbeProvider::$queries, $later->getResultAttribution()?->handle, \count($laterIds), array_intersect($laterIds, $firstIds),
    ], [[['intent' => 'continuation', 'context' => 'relevance@' . $size]], 'h-1', $size, []]);

    // [LE3] A start past the last page.
    echo "\n[LE3] a start past the last page\n";
    $asked = (intdiv($total, $size) + 2) * $size;
    $lastStart = intdiv($total - 1, $size) * $size;
    $lastIds = $ids($page($lastStart)->getItems() ?: []);
    $past = $page($asked);
    $pastIds = $ids($past->getItems() ?: []);
    $check('[LE3] ★ a start past the last page asks twice: the count at the start asked for, then the cards at the last page\'s offset; the result set carries the second handle, and the cards are the last page\'s', [
        LaterPageProbeProvider::$queries, $past->getResultAttribution()?->handle, $pastIds === $lastIds, \count($pastIds),
    ], [[['intent' => 'continuation', 'context' => 'relevance@' . $asked], ['intent' => 'continuation', 'context' => 'relevance@' . $lastStart]], 'h-2', true, $total - $lastStart]);

    // [LE4] A facet re-read after the listing's read.
    echo "\n[LE4] a facet re-read after the listing\n";
    $listed = $page($size);
    $listed->getItems();
    $after = $listed->createFilterSubModel(['filter.manufacturer']);
    $after->getItems();
    $check('[LE4] ★ a facet re-read after the listing asks the engine nothing: it reads the listing\'s products (the whole result) and no handle, and the listing keeps its own', [
        LaterPageProbeProvider::$queries, $after->getResultAttribution(), (int) $after->getTotal(), $listed->getResultAttribution()?->handle,
    ], [[['intent' => 'continuation', 'context' => 'relevance@' . $size]], null, $total, 'h-1']);

    // [LE5] A facet re-read before the listing's read.
    echo "\n[LE5] a facet re-read before the listing\n";
    $unread = $page($size);
    $before = $unread->createFilterSubModel(['filter.manufacturer']);
    $before->getItems();
    $unread->getItems();
    $check('[LE5] a facet re-read before the listing asks the engine itself, with no context, and gets no handle; the listing then asks with its own context and keeps the handle it is given', [
        LaterPageProbeProvider::$queries, $before->getResultAttribution(), $unread->getResultAttribution()?->handle,
    ], [[['intent' => 'continuation', 'context' => null], ['intent' => 'continuation', 'context' => 'relevance@' . $size]], null, 'h-2']);
} catch (\Throwable $e) {
    $stopped('LE', $e);
} finally {
    $params->set('search_engine', $engineBefore);
    (new \ReflectionProperty(MemoizedSearchProvider::class, 'cache'))->setValue(null, []);
    ProcessSeam::unseal();
}

$check('[LE] no row of the shop\'s changed and nothing was written outside this process\'s copies', ProcessSeam::untouched(), []);

echo "\nlater page engine: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
