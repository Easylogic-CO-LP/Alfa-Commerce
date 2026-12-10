<?php

/**
 * THE SHOP'S OWN SEARCH INDEX: A SEARCH READS THE PRODUCTS' WORDS BY THEIR BEGINNING, NEVER THE PRODUCT TEXTS, AND IS RIGHT
 * WHILE THE INDEX IS BEING BUILT WITHIN A NAMED BOUND, SAYING SO PAST IT.
 *
 *   WI1  ★ the build: products never written are written by the index's job (WordIndexJob, step by step), in every
 *        content language, stamped with the build; the pass that finds nothing more owed ends and records the index as
 *        built; what the item save runs after its commit (ProjectionManager::syncItem()) writes a product's words too;
 *   WI2  ★ the beginning of a word: a product found by the beginning of a word of its name, by the whole word, by two
 *        words from two of its parts (its name and a searchable field's value), never by the middle of a word, never by
 *        the value of a field that is not searchable;
 *   WI3  ★ codes: a product found by its whole SKU, by its beginning as typed with its signs, by its parts, by the
 *        beginning of its GTIN; a variant's SKU finds its product; the stock movements' read of product codes
 *        (WordIndex::codeWordsSql()) finds it;
 *   WI4  ★ Greek: "Καφές Ελληνικός" found by καφες, ΚΑΦΕΣ, καφέσ and "ελληνικος καφ" (accents, capitals, the final sigma),
 *        and through its alias by the Latin kafes;
 *   WI5  ★ the language fallback: a product with no name in a second content language is found in that language by the
 *        default language's name (skipped on a shop with one content language);
 *   WI6  ★ owed and marked: a product whose name changed and whose words are owed (WordIndex::owe()) is read live, found
 *        by the new name and not by the old one, and the same once its words are written; a product marked owed a
 *        rebuild of its projections is read live too; a change through a link owes the words only when it reaches them
 *        (ProjectionManager::reachBefore(), words);
 *   WI7  ★ the storefront finds published products only, the admin's list every state;
 *   WI8  ★ the bound: more products not written than one search reads live (WordIndex::LIVE_ITEMS) make the answer
 *        partial, and the storefront listing's model says so (the shop's own search chosen in the request's Options,
 *        whatever engine the shop has); within the bound it is not partial;
 *   WI9    relevance: a whole code first, then the name's first word whole, a later word of the name whole, a word the
 *          name's first word only begins;
 *   WI10   a product no longer in the shop loses its words; one unpublished keeps them;
 *   WI11   every table holds exactly the rows it held, read on a second connection, but those the shop writes on
 *          its own meanwhile (harness BackgroundTables), and no table of the run is left; and no row of the shop's
 *          changed and nothing was written outside this process's copies (ProcessSeam::untouched()).
 * The catalogue is this process's own copies (harness HeldCatalogue): the products with their names, the item fields
 * and their values, the search words, the price tables the item save's projections write beside them, and the runner's
 * own rows, where the index keeps its state. There the shop's products are set written and unmarked, so the run's own
 * products are the ones the job walks and the live read takes, and the run's products, names, field values and words
 * are made. The work is sealed (ProcessSeam::seal()): a statement that would reach a table no copy holds is refused and
 * named. The shop's tables are never written, not for a moment, and nothing is rolled back.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/search/word-index-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionManager;
use Alfa\Component\Alfa\Administrator\Service\Search\LanguageTag;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchIntent;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchEngineRegistry;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchQuery;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndexProjection;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndexProvider;
use Alfa\Component\Alfa\Administrator\Service\Search\WordMatcher;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\WordIndexJob;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Site\Model\ItemsModel;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n";
};

echo "The shop's own search index\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();

$languages = WordIndex::languages();
$default = LanguageTag::normalize(MultilingualHelper::getDefaultLanguageTag());
$second = array_values(array_diff($languages, [$default]))[0] ?? null;
$run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
$token = 'zq' . $run;

/**
 * A product of this run, written straight to its tables: its names by language (none for a language left out), its
 * alias the name's Latin letters and digits unless one is given.
 */
$product = static function (array $names, string $sku = '', string $gtin = '', int $state = 1, string $alias = '') use ($db, $p): int {
    $db->setQuery(
        "INSERT INTO `{$p}alfa_items` (id_category_default, sku, gtin, mpn, state, modified, search_build) VALUES (0, "
        . $db->quote($sku) . ', ' . $db->quote($gtin) . ", '', " . $state . ', UTC_TIMESTAMP(), 0)',
    )->execute();
    $id = (int) $db->insertid();

    foreach ($names as $language => $name) {
        $db->setQuery(
            "INSERT INTO `{$p}alfa_items_{$language}` (id_item, name, alias) VALUES (" . $id . ', ' . $db->quote($name) . ', '
            . $db->quote($alias !== '' ? $alias : trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-')) . ')',
        )->execute();
    }

    return $id;
};

/** What the storefront's search answers, best first. */
$storefront = static function (string $keyword, string $language, int $limit = 50): array {
    WordIndex::forget();
    $result = (new WordIndexProvider())->search(new SearchQuery(keyword: $keyword, lang: $language, limit: $limit, intent: SearchIntent::SEARCH));

    return ['ids' => $result->ids(), 'partial' => $result->partial];
};

// The catalogue, this process's copies, with the price tables the item save's projections write beside them (the
// index's rows name a product): the shop's products are set written and unmarked there alone, and the run's are made
// there. Then the seal.
HeldCatalogue::engage($db);
ProcessSeam::seal();

try {
    // The rest of the shop as written and unmarked, in the copy, so the run's own products are the ones the job walks
    // and the live read takes.
    $state = WordIndex::advance();
    $build = $state['build'];
    $db->setQuery("UPDATE `{$p}alfa_items` SET search_build = {$build} WHERE search_build < {$build}")->execute();
    $db->setQuery("UPDATE `{$p}alfa_items` SET projection_dirty_at = NULL WHERE projection_dirty_at IS NOT NULL")->execute();

    $allNames = static fn (string $name): array => array_fill_keys($languages, $name);
    $greek = $product($allNames('Καφές Ελληνικός ' . $token), alias: 'kafes-ellinikos-' . $token);
    $alpha = $product($allNames('Qa' . $run . ' Bravo'));
    $coded = $product($allNames('Coded ' . $token), sku: 'ZQ' . strtoupper($run) . '-AB/12', gtin: '52' . hexdec(substr($run, 0, 6)));
    $hidden = $product($allNames('Hidden ' . $token), state: 0);
    $gone = $product($allNames('Gone ' . $token));
    $fallback = $product([$default => 'Qf' . $run . ' Default']);
    $codeFirst = $product($allNames('Other'), sku: 'qr' . $run);
    $nameFirst = $product($allNames('Qr' . $run . ' Lampshade'));
    $nameLater = $product($allNames('Lamp Qr' . $run));
    $namePrefix = $product($allNames('Qr' . $run . 'x Lamp'));
    $renamed = $product($allNames('Lamp Qo' . $run));
    $marked = $product($allNames('Lamp Qt' . $run));
    $runIds = [$greek, $alpha, $coded, $hidden, $gone, $fallback, $codeFirst, $nameFirst, $nameLater, $namePrefix, $renamed, $marked];

    // A searchable field's value on $alpha, and a field's value that is not searchable on $greek.
    $field = static function (int $searchable, string $value) use ($db, $p, $run, $languages): array {
        $db->setQuery("INSERT INTO `{$p}alfa_item_fields` (type, searchable, state) VALUES ('choice', " . $searchable . ', 1)')->execute();
        $fieldId = (int) $db->insertid();
        $db->setQuery("INSERT INTO `{$p}alfa_item_field_values` (item_field_id, state) VALUES (" . $fieldId . ', 1)')->execute();
        $valueId = (int) $db->insertid();

        foreach ($languages as $language) {
            $db->setQuery("INSERT INTO `{$p}alfa_item_field_values_{$language}` (id_item_field_value, name, alias) VALUES (" . $valueId . ', ' . $db->quote($value) . ', ' . $db->quote(strtolower($value)) . ')')->execute();
        }

        return [$fieldId, $valueId];
    };
    [$searchableField, $searchableValue] = $field(1, 'Qb' . $run);
    [$plainField, $plainValue] = $field(0, 'Qp' . $run);
    // The values as the product carries them (its informational values), and as the field value index holds them.
    $db->setQuery("INSERT INTO `{$p}alfa_item_info_values` (item_id, value_id) VALUES ({$alpha}, {$searchableValue}), ({$greek}, {$plainValue})")->execute();
    $db->setQuery("INSERT INTO `{$p}alfa_item_field_value_index` (item_id, field_id, value_id) VALUES ({$alpha}, {$searchableField}, {$searchableValue}), ({$greek}, {$plainField}, {$plainValue})")->execute();

    // A variant of $coded with a SKU of its own.
    $db->setQuery("INSERT INTO `{$p}alfa_item_combinations` (item_id, signature, sku, state) VALUES ({$coded}, " . $db->quote('zq' . $run) . ', ' . $db->quote('ZQ' . strtoupper($run) . '-RED') . ', 1)')->execute();

    // WI1
    echo "WI1 the build\n";
    $job = new WordIndexJob();
    $owed = $job->total(new JobRun(id: 0, handler: WordIndexJob::NAME, scopeKey: WordIndexJob::NAME, payload: [], checkpoint: null, doneUnits: 0, totalUnits: 0, trigger: 'suite'));
    $check('WI1 the pass owes the run\'s products and nothing else', $owed, \count($runIds));
    $checkpoint = null;
    $done = 0;
    $steps = 0;

    do {
        $chunk = $job->chunk(new JobRun(id: 0, handler: WordIndexJob::NAME, scopeKey: WordIndexJob::NAME, payload: [], checkpoint: $checkpoint, doneUnits: $done, totalUnits: $owed, trigger: 'suite', until: microtime(true) + 20), 3);
        $checkpoint = $chunk->checkpoint;
        $done += $chunk->units;
        $steps++;
    } while (!$chunk->finished && $steps < 20);

    $check('WI1 ★ the job walks them in steps and ends', [$chunk->finished, $done, $steps > 2], [true, \count($runIds), true]);
    $stamped = array_map('intval', $db->setQuery("SELECT search_build FROM `{$p}alfa_items` WHERE id IN (" . implode(',', $runIds) . ')')->loadColumn());
    $check('WI1 ★ every product of the run is stamped with the build', array_values(array_unique($stamped)), [$build]);
    $byLanguage = $db->setQuery("SELECT lang, COUNT(*) FROM `{$p}alfa_search_words` WHERE item_id = {$greek} GROUP BY lang ORDER BY lang")->loadAssocList('lang', 'COUNT(*)');
    $want = $languages;
    sort($want);
    $check('WI1 ★ its words are written in every content language', array_keys($byLanguage), $want);
    WordIndex::forget();
    $check('WI1 ★ the pass that ended records the index as built', WordIndex::state()['built_at'] !== null, true);
    $db->setQuery("DELETE FROM `{$p}alfa_search_words` WHERE item_id = {$alpha}")->execute();
    $db->setQuery("UPDATE `{$p}alfa_items` SET projection_dirty_at = NULL WHERE id = {$alpha}")->execute();
    (new ProjectionManager())->syncItem($alpha);
    $check('WI1 ★ what the item save runs after its commit writes the product\'s words', (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_search_words` WHERE item_id = {$alpha}")->loadResult() > 0, true);
    $db->setQuery("UPDATE `{$p}alfa_items` SET projection_dirty_at = NULL WHERE id IN (" . implode(',', $runIds) . ')')->execute();

    // WI2
    echo "WI2 the beginning of a word\n";
    $wordA = 'qa' . $run;
    $wordB = 'qb' . $run;
    $check('WI2 ★ the whole word of the name', $storefront($wordA, $default)['ids'], [$alpha]);
    $check('WI2 ★ the beginning of the word', \in_array($alpha, $storefront(substr($wordA, 0, 6), $default)['ids'], true), true);
    $check('WI2 ★ a word of the name and a word of a searchable field\'s value together', $storefront($wordA . ' ' . $wordB, $default)['ids'], [$alpha]);
    $check('WI2 ★ never the middle of a word', \in_array($alpha, $storefront(substr($wordA, 2), $default)['ids'], true), false);
    $check('WI2 ★ never the value of a field that is not searchable', $storefront('qp' . $run, $default)['ids'], []);

    // WI3
    echo "WI3 codes\n";
    $sku = 'zq' . $run . '-ab/12';
    $check('WI3 ★ the whole SKU, signs and all', $storefront($sku, $default)['ids'], [$coded]);
    $check('WI3 ★ its beginning as typed', $storefront('ZQ' . strtoupper($run) . '-A', $default)['ids'], [$coded]);
    $check('WI3 ★ its parts', $storefront('12 zq' . $run, $default)['ids'], [$coded]);
    $check('WI3 ★ the beginning of its GTIN', \in_array($coded, $storefront(substr('52' . hexdec(substr($run, 0, 6)), 0, 7), $default)['ids'], true), true);
    $check('WI3 ★ a variant\'s SKU finds its product', $storefront('zq' . $run . '-red', $default)['ids'], [$coded]);
    $movements = array_map('intval', $db->setQuery((string) WordIndex::codeWordsSql(db: $db, search: 'ZQ' . strtoupper($run) . '-AB'))->loadColumn());
    $check('WI3 ★ the stock movements\' read of product codes finds it', $movements, [$coded]);

    // WI4
    echo "WI4 Greek\n";
    $greekLanguage = \in_array('el_gr', $languages, true) ? 'el_gr' : $default;

    foreach (['καφες', 'ΚΑΦΕΣ', 'καφέσ', 'ελληνικος καφ', 'Καφές'] as $typed) {
        $check('WI4 ★ "' . $typed . '" finds "Καφές Ελληνικός"', $storefront($typed . ' ' . $token, $greekLanguage)['ids'], [$greek]);
    }

    $check('WI4 ★ the alias, in Latin letters', $storefront('kafes ' . $token, $greekLanguage)['ids'], [$greek]);
    $stored = $db->setQuery("SELECT word FROM `{$p}alfa_search_words` WHERE item_id = {$greek} AND lang = " . $db->quote($greekLanguage) . " AND word LIKE 'καφ%'")->loadColumn();
    $check('WI4 the word is stored folded: no accent, the final sigma a sigma', $stored, ['καφεσ']);

    // WI5
    echo "WI5 the language fallback\n";

    if ($second === null) {
        echo "  skip  WI5: the shop has one content language\n";
    } else {
        $check('WI5 ★ found in ' . $second . ' by the default language\'s name', $storefront('qf' . $run, $second)['ids'], [$fallback]);
    }

    // WI6
    echo "WI6 owed and marked\n";
    // Each product is renamed with its alias, as when the alias is made again from the new name: an alias kept as it was
    // still holds the old name's words, and the alias is searched (WI4), so the old name would rightly still find it.
    $db->setQuery("UPDATE `{$p}alfa_items_{$default}` SET name = " . $db->quote('Qn' . $run . ' Renamed') . ', alias = ' . $db->quote('qn' . $run . '-renamed') . " WHERE id_item = {$renamed}")->execute();
    WordIndex::owe(itemIds: [$renamed]);
    $check('WI6 ★ owed: read live, found by the new name', $storefront('qn' . $run, $default)['ids'], [$renamed]);
    $check('WI6 ★ owed: not by the old name', $storefront('qo' . $run, $default)['ids'], []);
    (new WordIndexProjection())->syncItems([$renamed]);
    $check('WI6 ★ written again: found by the new name', $storefront('qn' . $run, $default)['ids'], [$renamed]);
    $check('WI6 ★ written again: not by the old name', $storefront('qo' . $run, $default)['ids'], []);
    $db->setQuery("UPDATE `{$p}alfa_items_{$default}` SET name = " . $db->quote('Qm' . $run . ' Marked') . ', alias = ' . $db->quote('qm' . $run . '-marked') . " WHERE id_item = {$marked}")->execute();
    $db->setQuery("UPDATE `{$p}alfa_items` SET projection_dirty_at = UTC_TIMESTAMP(6) WHERE id = {$marked}")->execute();
    $check('WI6 ★ marked owed a rebuild: read live, found by its new name', $storefront('qm' . $run, $default)['ids'], [$marked]);
    $check('WI6 ★ marked owed a rebuild: its old words are not read', $storefront('qt' . $run, $default)['ids'], []);
    $db->setQuery("UPDATE `{$p}alfa_items` SET projection_dirty_at = NULL WHERE id = {$marked}")->execute();
    (new WordIndexProjection())->syncItems([$marked]);
    $projections = new ProjectionManager();
    $projections->reachBefore(condition: 'id = ' . $nameFirst, words: false);
    $check('WI6 a change through a link that reaches no word owes none', (int) $db->setQuery("SELECT search_build FROM `{$p}alfa_items` WHERE id = {$nameFirst}")->loadResult(), $build);
    $projections->reachBefore(condition: 'id = ' . $nameFirst, words: true);
    $check('WI6 ★ one that reaches the words owes them', (int) $db->setQuery("SELECT search_build FROM `{$p}alfa_items` WHERE id = {$nameFirst}")->loadResult(), 0);
    $db->setQuery("UPDATE `{$p}alfa_items` SET projection_dirty_at = NULL WHERE id = {$nameFirst}")->execute();
    (new WordIndexProjection())->syncItems([$nameFirst]);

    // WI7
    echo "WI7 published and every state\n";
    $check('WI7 ★ the storefront does not find an unpublished product', \in_array($hidden, $storefront('hidden ' . $token, $default)['ids'], true), false);
    WordIndex::forget();
    $check('WI7 ★ the admin\'s list does', (new WordMatcher())->adminIds(keyword: 'hidden ' . $token, tag: $default)['ids'], [$hidden]);

    // WI9
    echo "WI9 relevance\n";
    $check('WI9 a code, the name\'s first word whole, a later word whole, a word only begun', $storefront('qr' . $run, $default)['ids'], [$codeFirst, $nameFirst, $nameLater, $namePrefix]);

    // WI10
    echo "WI10 removed and unpublished\n";
    $db->setQuery("DELETE FROM `{$p}alfa_items` WHERE id = {$gone}")->execute();
    (new WordIndexProjection())->deleteForItems([$gone, $hidden]);
    $check('WI10 a product no longer in the shop loses its words', (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_search_words` WHERE item_id = {$gone}")->loadResult(), 0);
    $check('WI10 an unpublished one keeps them', (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_search_words` WHERE item_id = {$hidden}")->loadResult() > 0, true);

    // WI8
    echo "WI8 the bound\n";
    $check('WI8 ★ every product written: the answer is whole', $storefront($token, $default)['partial'], false);
    $bulk = [];

    for ($n = 0; $n <= WordIndex::LIVE_ITEMS; $n++) {
        $bulk[] = '(0, ' . $db->quote('ZQB' . $n) . ", '', '', 1, UTC_TIMESTAMP(), 0)";
    }

    $db->setQuery("INSERT INTO `{$p}alfa_items` (id_category_default, sku, gtin, mpn, state, modified, search_build) VALUES " . implode(', ', $bulk))->execute();
    $partial = $storefront($token, $default);
    $check('WI8 ★ more products not written than one search reads live: the answer is partial', $partial['partial'], true);
    $check('WI8 ★ the products written are still found', \in_array($greek, $partial['ids'], true), true);
    WordIndex::forget();

    // The storefront listing answers from the shop's own search, chosen in the request's Options only: an installed
    // engine answers from an index of its own.
    $options = ComponentHelper::getParams('com_alfa');
    $engineKept = $options->get('search_engine');
    $options->set('search_engine', '');

    try {
        $check('WI8 the listing answers from the shop\'s own search', SearchEngineRegistry::shared()->active(), null);
        $listing = new ItemsModel(['ignore_request' => true]);
        $listing->setState('filter.search', $token);
        $listing->setState('search.intent', SearchIntent::SEARCH->value);
        $listing->setState('list.limit', 20);
        $listing->setState('list.start', 0);
        $listing->getItems();
        $check('WI8 ★ the storefront listing\'s model says so', $listing->searchPartial(), true);
    } finally {
        $engineKept === null ? $options->remove('search_engine') : $options->set('search_engine', $engineKept);
    }
    $db->setQuery("UPDATE `{$p}alfa_items` SET search_build = {$build} WHERE sku LIKE 'ZQB%' AND search_build = 0")->execute();
    $check('WI8 ★ within the bound again: whole', $storefront($token, $default)['partial'], false);
} catch (\Throwable $e) {
    $fail++;
    echo '  FAIL  the run stopped: ' . $e::class . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() . "\n";
} finally {
    ProcessSeam::unseal();
    WordIndex::forget();
}

echo "WI11 the tables\n";
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'WI11');
$check('WI11 every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('WI11 no shop row was changed and nothing was written outside this process\'s copies: the catalogue, the price tables and the index\'s state', ProcessSeam::untouched(), []);

echo "\nword index: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
