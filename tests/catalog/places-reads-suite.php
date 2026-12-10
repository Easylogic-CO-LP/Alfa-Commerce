<?php

/**
 * THE PLACES ARE READ BOUNDED AND NAMED IN THE READER'S LANGUAGE.
 *
 * A shop holds every country and may hold the regions of many, so the checkout, the labels and the pickers read only
 * what they show: the published places from the published countries down, one read per level on the parent and state
 * key; a place's chain one read per level by its id; names from the places' language tables in the language of the
 * page, else the shop's default language.
 *
 *   [PR1] ★ the checkout's country field offers the published places in tree order, a region under its country, each
 *         named in the language of the page; a region that is not published is not offered.
 *   [PR2] ★ a place's label follows the language of the page ("Area A, Qx Land", «Περιοχή Α, Χώρα Qx»); a stored
 *         address keeps the label of a place that is not published.
 *   [PR3] ★ every statement the country field, the labels, the place pickers and the price index's chains send to the
 *         places table narrows by a key it can use (EXPLAIN): none reads the whole table.
 *   [PR4] ★ 2,000 published regions are offered with one read per level and their names in pieces, in tree order by
 *         name, in under a second.
 *   [PR5] the place picker offers the published places and a held place that is not, named with its state; the parent
 *         picker offers every country and never the place itself or a place inside it.
 *   [PR6] ★ the count a country row shows: every place inside the country at every level, published or not, one read
 *         per level on the parent key (it is among PR3's statements).
 *   [PR7] ★ the list of places: a country's filter shows the places inside it, at every level (read as PR6 reads, among
 *         PR3's statements); a search by the beginning of a region's code (its country's two letters and the hyphen)
 *         finds its regions, a whole code finds its place, and two letters alone find the country, not its regions.
 *   [PR8] ★ the list opens in the tree order: inside a country, each place followed by the places inside it, at every
 *         depth, the places of one parent by their ordering, then their name, each with its depth for the indent and,
 *         under a filter, the trail of the places above it (its country first).
 *   [PR9] ★ a page of the tree order among 2,000 places of one country reads a page's worth of rows, not the country.
 *   [PR10] ★ the parent picker offers the countries and the parent a place has, and finds a place of any depth by a
 *         name or the beginning of a code, labelled with the places above it, never the place itself or one inside
 *         it.
 *   [PR11] ★ a place's default currency is its own, else the nearest place above it that has one, at any depth; the
 *         list shows a place without its own with the one it takes, marked so.
 *   [T1]  every table holds exactly the rows it held, read on a second connection, but those the shop writes on its
 *         own meanwhile (harness BackgroundTables); no row of the shop's changed (ProcessSeam::untouched()).
 *
 * Fixtures: places of this run's own with the codes ISO keeps for users (QX, QY), named in every content language,
 * written in this process's copies of the places (harness HeldPlaces), with the fixtures' own copies (harness
 * InventoryFixtures), the work sealed (ProcessSeam::seal()): a statement that would reach a table no copy holds is
 * refused and named. No place of the shop is changed and nothing is rolled back. [PR11]'s two currencies are the
 * run's own, in this process's copy of the currencies (harness OwnCurrencies), made before the seal.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/places-reads-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceOrder;
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use Alfa\Plugin\AlfaFormFields\Country\Extension\Country;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\QueryMonitorInterface;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldPlaces.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnCurrencies.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
};

/** Every statement a block of code sends, as the server receives it, with the values bound to it. */
final class PlacesReadStatements implements QueryMonitorInterface
{
    /** @var list<array{sql: string, bound: array<string, object>}> */
    public array $sent = [];

    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        // The values are copied: a bound value is held by reference and may change after the statement ran.
        $bound = [];

        foreach ($boundParams ?? [] as $name => $parameter) {
            $bound[(string) $name] = (object) ['value' => $parameter->value ?? null, 'dataType' => $parameter->dataType ?? null];
        }

        $this->sent[] = ['sql' => $sql, 'bound' => $bound];
    }

    public function stopQuery(): void
    {
    }

    /**
     * A statement as it ran, its bound values written in: the text EXPLAIN reads. A value of whereIn() and every
     * other bind() is a parameter (:preparedArray1), which the statement's text alone does not carry.
     *
     * @param array{sql: string, bound: array<string, object>} $entry A statement of sent.
     */
    public static function withValues(array $entry, \Joomla\Database\DatabaseInterface $db): string
    {
        return (string) preg_replace_callback('/:[A-Za-z_][A-Za-z0-9_]*/', static function (array $match) use ($entry, $db): string {
            $parameter = $entry['bound'][$match[0]] ?? null;

            if ($parameter === null) {
                return $match[0];
            }

            if ($parameter->value === null) {
                return 'NULL';
            }

            return \in_array($parameter->dataType, ['i', \Joomla\Database\ParameterType::INTEGER], true)
                ? (string) (int) $parameter->value
                : $db->quote((string) $parameter->value);
        }, $entry['sql']);
    }
}

/** Where a failure came from: its file and line, and the first frame of its trace outside libraries/vendor. */
function failureAt(\Throwable $e): string
{
    $at = $e->getFile() . ':' . $e->getLine();

    foreach ($e->getTrace() as $frame) {
        $file = (string) ($frame['file'] ?? '');

        if ($file !== '' && !str_contains($file, '/libraries/vendor/')) {
            return $at . ' (from ' . $file . ':' . (int) ($frame['line'] ?? 0) . ')';
        }
    }

    return $at;
}

echo "The places are read bounded and named in the reader's language\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$before = $census();
$run = bin2hex(random_bytes(3));
// [PR11]'s currencies, the run's own in this process's copy: made before the seal.
$currencies = [OwnCurrencies::make($db, name: 'places-reads first ' . $run), OwnCurrencies::make($db, name: 'places-reads second ' . $run)];
$fx = new InventoryFixtures(db: $db, token: 'PR' . $run);
// The places in this process's copies, then the fixtures' copies and the seal.
HeldPlaces::engage($db);
// What the sealed work's end finds outside this process's copies (InventoryFixtures::end()), said by [T1].
$endRefused = '';
$fx->begin();
// The run's own Super User, made by begin() in this process's copies now that the work is sealed.
$runSuperUser = $fx->operator();

/** A field of a form the arm loaded, or a red arm when the form has no such field. */
$fieldOf = static function (Form $form, string $name): FormField {
    $field = $form->getField($name);

    if (!$field instanceof FormField) {
        throw new \RuntimeException('the form has no field ' . $name);
    }

    return $field;
};

try {
    $languages = MultilingualHelper::publishedLanguages();
    $suffixes = array_values($languages);
    $greek = array_search('el_gr', $languages, true);

    /** A place of this run's own, by SQL, named in every content language: Greek in Greek, English in the others. */
    $place = static function (array $columns, string $en, string $el) use ($db, $suffixes): int {
        $row = (object) ($columns + ['code2' => '', 'code3' => '', 'subdivision_code' => null, 'currency_id' => 0, 'parent_id' => 0, 'state' => 1, 'ordering' => 0]);
        $db->insertObject('#__alfa_places', $row, 'id');

        foreach ($suffixes as $suffix) {
            $named = (object) ['id_place' => (int) $row->id, 'name' => str_starts_with($suffix, 'el_') ? $el : $en];
            $db->insertObject('#__alfa_places_' . $suffix, $named);
        }

        return (int) $row->id;
    };

    $qx = $place(['code2' => 'QX', 'code3' => 'QXA'], 'Qx Land ' . $run, 'Χώρα Qx ' . $run);
    $qxa = $place(['parent_id' => $qx, 'subdivision_code' => 'QX-A'], 'Area A', 'Περιοχή Α');
    $qxb = $place(['parent_id' => $qx, 'subdivision_code' => 'QX-B', 'state' => 0], 'Area B', 'Περιοχή Β');
    $town = $place(['parent_id' => $qxa], 'Town A1', 'Πόλη Α1');

    // Their order in every content language, as a save gives it (the places are written by SQL here).
    $order = new PlaceOrder(db: $db);
    $order->refresh(placeIds: [$qx, $qxa, $qxb, $town]);

    /** The offered places in the language given, as [id => [depth, name]]. */
    $offeredIn = static function (string $tag): array {
        MultilingualHelper::setContentLanguage($tag);
        PlaceTree::forget();
        $out = [];

        foreach (Country::publishedPlaces() as $row) {
            $out[(int) $row->id] = [(int) $row->depth, (string) $row->name];
        }

        return $out;
    };

    $english = array_search('en_gb', $languages, true) ?: array_key_first($languages);
    $offered = $offeredIn((string) $english);
    $ids = array_keys($offered);
    $at = array_search($qx, $ids, true);
    $check('[PR1] ★ the country field offers the published places in tree order, a region under its country, in the language of the page; an unpublished region is not offered',
        [$offered[$qx] ?? null, $offered[$qxa] ?? null, $at !== false && ($ids[$at + 1] ?? null) === $qxa, isset($offered[$qxb])],
        [[0, str_starts_with((string) $languages[$english], 'el_') ? 'Χώρα Qx ' . $run : 'Qx Land ' . $run], [1, str_starts_with((string) $languages[$english], 'el_') ? 'Περιοχή Α' : 'Area A'], true, false]);

    if ($greek !== false) {
        $offered = $offeredIn((string) $greek);
        $check('[PR1] ★ the same places in Greek', [$offered[$qx][1] ?? null, $offered[$qxa][1] ?? null], ['Χώρα Qx ' . $run, 'Περιοχή Α']);
        MultilingualHelper::setContentLanguage((string) $greek);
        PlaceTree::forget();
        $check('[PR2] ★ a place\'s label follows the language of the page, in Greek', Country::placeLabel($qxa), 'Περιοχή Α, Χώρα Qx ' . $run);
    } else {
        echo "  note el-GR is not a content language of this site: the Greek readings are not taken\n";
    }

    MultilingualHelper::setContentLanguage((string) $english);
    PlaceTree::forget();
    $englishName = str_starts_with((string) $languages[$english], 'el_');
    $check('[PR2] ★ a place\'s label in the language of the page; a place not published keeps its label',
        [Country::placeLabel($qxa), Country::placeLabel($qxb), Country::placeLabel(0)],
        [$englishName ? 'Περιοχή Α, Χώρα Qx ' . $run : 'Area A, Qx Land ' . $run, $englishName ? 'Περιοχή Β, Χώρα Qx ' . $run : 'Area B, Qx Land ' . $run, '']);

    // [PR3] every statement on the places table narrows by a key it can use.
    $monitor = new PlacesReadStatements();
    [$counted, $insideQx, $picked, $parents] = ProcessSeam::monitored($db, $monitor, static function () use ($qx, $qxa, $qxb, $run, $fieldOf): array {
        PlaceTree::forget();
        Country::publishedPlaces();
        Country::placeLabel($qxb);
        PlaceTree::eligible($qxa);
        PlaceTree::countryOf($qxb);
        PlaceTree::prime([$qx, $qxa, $qxb]);
        $counted = PlaceTree::countInside([$qx]);
        $insideQx = PlaceTree::inside($qx);
        $form = new Form('places-reads-' . $run);
        $form->load('<form><field name="places" type="places" addfieldprefix="Alfa\\Component\\Alfa\\Administrator\\Field" multiple="true"/><field name="parent_id" type="places" allStates="true" addfieldprefix="Alfa\\Component\\Alfa\\Administrator\\Field"/><field name="id" type="hidden"/></form>');
        $form->bind(['id' => $qx, 'places' => [$qxb], 'parent_id' => 0]);
        $options = static fn (string $name): array => (fn (): array => $this->getOptions())->call($fieldOf($form, $name));

        return [$counted, $insideQx, $options('places'), $options('parent_id')];
    });

    $placesTable = $p . 'alfa_places';
    $unkeyed = [];
    $explained = 0;

    foreach ($monitor->sent as $entry) {
        $sql = PlacesReadStatements::withValues(entry: $entry, db: $db);

        if (!preg_match('/`' . preg_quote($placesTable, '/') . '`/', $sql) || !preg_match('/^\s*SELECT/i', $sql)) {
            continue;
        }

        if (!preg_match('/\bWHERE\b/i', $sql)) {
            $unkeyed[] = 'no WHERE: ' . substr(trim($sql), 0, 160);

            continue;
        }

        foreach ($db->setQuery('EXPLAIN ' . $sql)->loadAssocList() ?: [] as $plan) {
            if ((string) ($plan['table'] ?? '') === $placesTable || (string) ($plan['table'] ?? '') === 'r' || (string) ($plan['table'] ?? '') === 'a') {
                $explained++;

                if (trim((string) ($plan['possible_keys'] ?? '')) === '') {
                    $unkeyed[] = substr(trim($sql), 0, 160);
                }
            }
        }
    }

    $check('[PR3] ★ every statement on the places table narrows by a key it can use (' . $explained . ' explained)', [$explained > 0, $unkeyed], [true, []]);
    $check('[PR6] ★ the count a country row shows: the three places inside it, at every depth, the unpublished one too', $counted, [$qx => 3]);

    // [PR7] the list of places: a country's filter, and a search by a code's beginning.
    $listed = static function (array $filters) use ($app): array {
        $model = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Places', 'Administrator', ['ignore_request' => true]);

        foreach ($filters as $name => $value) {
            $model->setState('filter.' . $name, $value);
        }

        $ids = array_map(static fn (object $item): int => (int) $item->id, $model->getItems() ?: []);
        sort($ids);

        return $ids;
    };
    $both = [$qxa, $qxb];
    sort($both);
    $three = [$qxa, $qxb, $town];
    sort($three);
    sort($insideQx);
    $check('[PR7] ★ a country\'s filter shows the places inside it, at every depth, published or not',
        [$insideQx, $listed(['country' => $qx])],
        [$three, $three]);
    $check('[PR7] ★ the beginning of a region\'s code finds its regions, a whole code its place, two letters alone the country and not its regions',
        [$listed(['search' => 'qx-']), $listed(['search' => 'QX-A']), \in_array($qx, $listed(['search' => 'QX']), true), array_intersect($both, $listed(['search' => 'QX']))],
        [$both, [$qxa], true, []]);

    // [PR8] the tree order, in the language of the page.
    $suffix = MultilingualHelper::getCurrentLanguageTag();
    $order->markBuilt(suffix: $suffix);
    $inTree = static function (array $filters, int $limit = 0, int $start = 0) use ($app): array {
        $model = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Places', 'Administrator', ['ignore_request' => true]);
        $model->setState('list.ordering', 'tree');
        $model->setState('list.direction', 'ASC');
        $model->setState('list.limit', $limit);
        $model->setState('list.start', $start);

        foreach ($filters as $name => $value) {
            $model->setState('filter.' . $name, $value);
        }

        return array_map(static fn (object $item): array => [(int) $item->id, (int) $item->depth, (string) ($item->trail ?? '')], $model->getItems() ?: []);
    };
    $qxName = PlaceTree::name(placeId: $qx);
    $qxaName = PlaceTree::name(placeId: $qxa);
    $check('[PR8] ★ inside a country each place is followed by the places inside it, a parent\'s places by their name, each with its depth and its trail',
        $inTree(['country' => $qx]),
        [[$qxa, 1, (string) $qxName], [$town, 2, $qxName . ', ' . $qxaName], [$qxb, 1, (string) $qxName]]);
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_places') . ' SET ordering = 5 WHERE id = ' . $qxa)->execute();
    $order->refresh(placeIds: [$qxa]);
    $check('[PR8] ★ a parent\'s places come by their ordering before their name, and the places inside one move with it',
        array_column($inTree(['country' => $qx]), 0),
        [$qxb, $qxa, $town]);
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_places') . ' SET ordering = 0 WHERE id = ' . $qxa)->execute();
    $order->refresh(placeIds: [$qxa]);

    // [PR10] the parent picker.
    $found = static fn (string $term, int $exclude): array => array_keys(PlaceTree::search(term: $term, exclude: $exclude));
    $townLabel = PlaceTree::search(term: 'Town A1', exclude: 0)[$town] ?? '';
    $check('[PR10] ★ the parent picker finds a place of any depth by its name, labelled with the places above it',
        [$townLabel !== '' && str_contains($townLabel, (string) $qxaName) && str_contains($townLabel, (string) $qxName)],
        [true]);
    $check('[PR10] ★ it finds the regions by the beginning of a code, and never the place whose parent is picked or one inside it',
        [array_values(array_intersect($both, $found('qx-', 0))), \in_array($qxa, $found('qx-', $qxa), true), array_values(array_intersect([$qxa, $qxb, $town], $found('Area', $qx)))],
        [$both, false, []]);
    $townForm = new Form('places-reads-town-' . $run);
    $townForm->load('<form><field name="parent_id" type="places" allStates="true" addfieldprefix="Alfa\\Component\\Alfa\\Administrator\\Field"/><field name="id" type="hidden"/></form>');
    $townForm->bind(['id' => $town, 'parent_id' => $qxa]);
    $townParents = [];

    foreach ((fn (): array => $this->getOptions())->call($fieldOf($townForm, 'parent_id')) as $option) {
        $townParents[(int) (\is_object($option) ? $option->value : $option['value'])] = (string) (\is_object($option) ? $option->text : $option['text']);
    }

    $check('[PR10] ★ the parent picker offers the countries and the parent the place has, labelled with the places above it',
        [isset($townParents[(int) $qx]), str_contains($townParents[(int) $qxa] ?? '', (string) $qxName), isset($townParents[(int) $town])],
        [true, true, false]);

    // [PR11] the default currency down the chain, over the run's two currencies.
    [$first, $second] = $currencies;
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_places') . ' SET currency_id = ' . $first . ' WHERE id = ' . $qx)->execute();
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_places') . ' SET currency_id = ' . $second . ' WHERE id = ' . $qxb)->execute();
    PlaceTree::forget();
    $check('[PR11] ★ a place without a currency of its own takes the nearest place above it that has one, at any depth; one of its own keeps it',
        [PlaceTree::currencyOf(placeId: $qx), PlaceTree::currencyOf(placeId: $qxa), PlaceTree::currencyOf(placeId: $town), PlaceTree::currencyOf(placeId: $qxb)],
        [$first, $first, $first, $second]);
    $currencyModel = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Places', 'Administrator', ['ignore_request' => true]);
    $currencyModel->setState('filter.country', $qx);
    $currencyModel->setState('list.limit', 0);
    $shown = [];

    foreach ($currencyModel->getItems() ?: [] as $item) {
        $shown[(int) $item->id] = [(string) ($item->currency_name ?? ''), (string) ($item->currency_inherited ?? '')];
    }

    $firstName = (string) $db->setQuery('SELECT name FROM ' . $db->quoteName('#__alfa_currencies') . ' WHERE id = ' . $first)->loadResult();
    $check('[PR11] ★ the list shows a place without its own currency with the one it takes, and one of its own with its own alone',
        [$shown[$qxa] ?? null, $shown[$town] ?? null, ($shown[$qxb][1] ?? 'x') === ''],
        [['', $firstName], ['', $firstName], true]);
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_places') . ' SET currency_id = 0 WHERE id IN (' . $qx . ', ' . $qxb . ')')->execute();
    PlaceTree::forget();

    $values = array_map(static fn ($option): string => (string) (\is_object($option) ? $option->value : $option['value']), $picked);
    $texts = [];

    foreach ($picked as $option) {
        $texts[(int) (\is_object($option) ? $option->value : $option['value'])] = (string) (\is_object($option) ? $option->text : $option['text']);
    }

    $check('[PR5] the place picker offers the published places and the held one that is not, named with its state',
        [\in_array((string) $qx, $values, true), \in_array((string) $qxa, $values, true), \in_array((string) $qxb, $values, true), str_contains($texts[(int) $qxb] ?? '', '(')],
        [true, true, true, true]);

    $parentValues = array_map(static fn ($option): string => (string) (\is_object($option) ? $option->value : $option['value']), $parents);
    $otherCountry = (int) $db->setQuery('SELECT id FROM ' . $db->quoteName('#__alfa_places') . ' WHERE (parent_id = 0 OR parent_id IS NULL) AND state = 0 AND id <> ' . $qx . ' ORDER BY id LIMIT 1')->loadResult();
    $check('[PR5] the parent picker offers every country, unpublished too, and never the place itself or a place inside it',
        [$otherCountry === 0 || \in_array((string) $otherCountry, $parentValues, true), \in_array((string) $qx, $parentValues, true), \in_array((string) $qxa, $parentValues, true)],
        [true, false, false]);

    // [PR4] 2,000 published regions inside a published country.
    $qy = $place(['code2' => 'QY', 'code3' => 'QYA'], 'Qy Land ' . $run, 'Χώρα Qy ' . $run);
    $rows = [];

    for ($i = 1; $i <= 2000; $i++) {
        $rows[] = '(' . $qy . ", '', '', 1)";
    }

    foreach (array_chunk($rows, 500) as $chunk) {
        $db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_places') . ' (parent_id, code2, code3, state) VALUES ' . implode(', ', $chunk))->execute();
    }

    $regionIds = array_map('intval', $db->setQuery('SELECT id FROM ' . $db->quoteName('#__alfa_places') . ' WHERE parent_id = ' . $qy . ' ORDER BY id')->loadColumn());

    foreach ($suffixes as $suffix) {
        foreach (array_chunk($regionIds, 500) as $chunk) {
            $values = array_map(static fn (int $id): string => '(' . $id . ", 'Region " . sprintf('%04d', 2001 - ($id - $chunk[0]) % 2000) . ' ' . $id . "')", $chunk);
            $db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_places_' . $suffix) . ' (id_place, name) VALUES ' . implode(', ', $values))->execute();
        }
    }

    MultilingualHelper::setContentLanguage((string) $english);
    PlaceTree::forget();
    $monitor = new PlacesReadStatements();
    [$offered, $milliseconds] = ProcessSeam::monitored($db, $monitor, static function (): array {
        $started = hrtime(true);
        $offered = Country::publishedPlaces();

        return [$offered, (hrtime(true) - $started) / 1e6];
    });

    $inside = array_values(array_filter($offered, static fn (object $row): bool => (int) $row->parent_id === $qy));
    $names = array_map(static fn (object $row): string => (string) $row->name, $inside);
    $sorted = $names;
    $collator = new Collator(str_replace('-', '_', $app->getLanguage()->getTag()));
    usort($sorted, static fn (string $a, string $b): int => $collator->compare($a, $b) ?: strcmp($a, $b));
    $placeReads = \count(array_filter($monitor->sent, static fn (array $entry): bool => (bool) preg_match('/`' . preg_quote($placesTable, '/') . '`/', $entry['sql'])));
    echo '  note [PR4] ' . \count($offered) . ' places offered in ' . round($milliseconds, 1) . ' ms, ' . \count($monitor->sent) . ' statements (' . $placeReads . " on the places tables)\n";
    $check('[PR4] ★ 2,000 published regions are offered, in tree order by name, with a bounded number of reads, in under a second',
        [\count($inside), $names === $sorted, $placeReads <= PlaceTree::DEPTH + 2 * (int) ceil(\count($offered) / 500) + 2, $milliseconds < 1000],
        [2000, true, true, true]);

    // [PR9] a page of the tree order among those 2,000 places.
    $order->refresh(placeIds: [$qy, ...$regionIds], suffixes: [$suffix]);
    $reads = static fn (): int => (int) array_sum(array_map('intval', $db->setQuery("SHOW SESSION STATUS LIKE 'Handler_read%'")->loadColumn(1) ?: []));
    $readsBefore = $reads();
    $page = $inTree(['country' => $qy], 25);
    $used = $reads() - $readsBefore;
    $first = array_slice($sorted, 0, 25);
    echo '  note [PR9] the first page of 25 of 2,000 places read ' . $used . " rows\n";
    $check('[PR9] ★ a page of the tree order among 2,000 places of one country is its first 25 by name, read without reading the country',
        [\count($page), array_map(static fn (array $row): string => (string) PlaceTree::name(placeId: $row[0]), $page) === $first, $used < 1000],
        [25, true, true]);
} catch (\Throwable $e) {
    $check('the fixtures and the readings', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . failureAt($e), 'readings');
} finally {
    MultilingualHelper::setContentLanguage(null);
    $app->getMessageQueue(true);
    $app->loadIdentity(new User(0));

    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $endRefused = $e->getMessage();
    }

    PlaceTree::forget();
}

$check('[T1] the sealed work ended clean: no row of the shop\'s changed and nothing was written outside this process\'s copies', $endRefused, '');

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no shop row was changed: the run\'s currencies were this process\'s copy alone', ProcessSeam::untouched(), []);

echo "\nplaces reads: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
