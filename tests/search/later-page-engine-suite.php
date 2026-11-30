<?php

/**
 * A LATER PAGE OF A PRODUCT SEARCH ASKS AN ATTRIBUTING ENGINE ONCE.
 *
 * A later page of the listing counts its result set first, to clamp its start to the last page (pagination's own start),
 * then reads its cards. With an installed engine whose answer depends on the rendered result set (it may mint a handle
 * for a query that carries a ResultSetContext), the count now carries the cards' context at the start asked for, so on
 * a page of the result the two reads are one query (the request's memo serves the cards), and a start past the last
 * page is asked a second time for the cards, with the last page's offset, whose handle alone is rendered.
 *
 *   [LE1] ★ the first page: one query, the search intent, the context at 0, its handle on the result set.
 *   [LE2] ★ a later page on the result: one query, the continuation intent, the context at the page's start; its handle
 *         on the result set.
 *   [LE3] ★ a start past the last page: two queries, the count at the start asked for, then the cards at the last
 *         page's offset; the result set carries the second answer's handle, and its cards are the last page's.
 *   [LE4] a facet re-read of a later page still reaches the engine without a context and gets no handle: its own
 *         query, never the listing's answer.
 *
 * The engine is a probe registered for this run (an alfa-search plugin as installed engines are, made in this process
 * and selected in the Options for this process alone): it answers every published product for any keyword, and a handle
 * named after the number of queries it has answered for any query that carries a context. Nothing is written.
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';

use Alfa\Component\Alfa\Administrator\Event\Search\CollectSearchEnginesEvent;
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

CliSessionRow::watch();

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
$p = $db->getPrefix();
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

echo "A later page of a product search asks an attributing engine once\n", str_repeat('=', 70), "\n";

/** The probe engine: the shop's published products for any keyword, a handle per query that carries a context. */
final class LaterPageProbeProvider implements SearchProviderInterface
{
    /** @var list<array{intent: string, context: ?string}> */
    public static array $queries = [];

    public function search(SearchQuery $query): SearchResult
    {
        self::$queries[] = ['intent' => $query->intent->value, 'context' => $query->context?->key()];
        $db = Factory::getContainer()->get('DatabaseDriver');
        $ids = array_map('intval', $db->setQuery('SELECT id FROM ' . $db->quoteName('#__alfa_items') . ' WHERE state = 1 ORDER BY id')->loadColumn() ?: []);

        return new SearchResult(ids: $ids, eventId: $query->context !== null ? 'h-' . \count(self::$queries) : null);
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
$keyword = (string) $db->setQuery('SELECT name FROM ' . $db->quoteName($p . 'alfa_items_' . str_replace('-', '_', strtolower($app->getLanguage()->getTag()))) . ' WHERE name != \'\' ORDER BY id_item', 0, 1)->loadResult();
$keyword = $keyword !== '' ? mb_substr($keyword, 0, 4) : 'item';

try {
    // [LE1] The first page.
    echo "\n[LE1] the first page\n";
    $first = $listing(['filter' => ['search' => $keyword], 'list' => ['limit' => 1]]);
    $firstIds = array_map(static fn (object $item): int => (int) $item->id, $first->getItems() ?: []);
    $total = (int) $first->getTotal();
    $check('[LE1] ★ the first page asks once, as the search, at 0, and carries that handle', [
        LaterPageProbeProvider::$queries, $first->getResultAttribution()?->handle, \count($firstIds),
    ], [[['intent' => 'search', 'context' => 'relevance@0']], 'h-1', 1]);

    if ($total < 2) {
        echo "  skip [LE2] [LE3] [LE4] a later page needs two products the guest is shown; this site shows {$total}\n";
    } else {
        // [LE2] A later page on the result.
        echo "\n[LE2] a later page on the result\n";
        $later = $listing(['filter' => ['search' => $keyword], 'list' => ['limit' => 1], 'limitstart' => 1]);
        $laterIds = array_map(static fn (object $item): int => (int) $item->id, $later->getItems() ?: []);
        $check('[LE2] ★ page 2 asks once, as the search continued: its count and its cards share the answer at the page\'s start, whose handle the result set carries', [
            LaterPageProbeProvider::$queries, $later->getResultAttribution()?->handle, \count($laterIds), $laterIds === $firstIds,
        ], [[['intent' => 'continuation', 'context' => 'relevance@1']], 'h-1', 1, false]);

        // [LE3] A start past the last page.
        echo "\n[LE3] a start past the last page\n";
        $asked = $total + 5;
        $last = $listing(['filter' => ['search' => $keyword], 'list' => ['limit' => 1], 'limitstart' => $total - 1]);
        $lastIds = array_map(static fn (object $item): int => (int) $item->id, $last->getItems() ?: []);
        $past = $listing(['filter' => ['search' => $keyword], 'list' => ['limit' => 1], 'limitstart' => $asked]);
        $pastIds = array_map(static fn (object $item): int => (int) $item->id, $past->getItems() ?: []);
        $check('[LE3] ★ a start past the last page asks twice: the count at the start asked for, then the cards at the last page\'s offset; the result set carries the second handle, and the cards are the last page\'s', [
            LaterPageProbeProvider::$queries, $past->getResultAttribution()?->handle, $pastIds === $lastIds && \count($pastIds) === 1,
        ], [[['intent' => 'continuation', 'context' => 'relevance@' . $asked], ['intent' => 'continuation', 'context' => 'relevance@' . ($total - 1)]], 'h-2', true]);

        // [LE4] A facet re-read of a later page.
        echo "\n[LE4] a facet re-read\n";
        $page = $listing(['filter' => ['search' => $keyword], 'list' => ['limit' => 1], 'limitstart' => 1]);
        $page->getItems();
        $sub = $page->createFilterSubModel(['filter.manufacturer']);
        $sub->getItems();
        $check('[LE4] a facet re-read reaches the engine with no context and gets no handle; the listing keeps the one it read', [
            array_column(LaterPageProbeProvider::$queries, 'context'), $sub->getResultAttribution(), $page->getResultAttribution()?->handle,
        ], [['relevance@1', null], null, 'h-1']);
    }
} catch (\Throwable $e) {
    $stopped('LE', $e);
} finally {
    $params->set('search_engine', $engineBefore);
    (new \ReflectionProperty(MemoizedSearchProvider::class, 'cache'))->setValue(null, []);
}

echo "\nlater page engine: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
