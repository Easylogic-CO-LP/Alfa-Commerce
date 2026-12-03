<?php

/**
 * Over REST a document type shows which sales types it corrects, and no request changes it.
 *
 * WHAT THIS PINS. A credit type states the sales types it corrects (its pairing),
 * and the merchant sets it on the type's form. The JSON API rendered every
 * other attribute of a document type but not that one, so a client could not
 * read what a credit note of the type would correct. The item representation
 * now carries `corrects`, a list of sales type aliases (empty for a type that
 * corrects none), as the type's own row states it.
 *
 * READ ONLY, IN THE API'S OWN STYLE. Like the derived figures the items endpoint
 * refuses to take, the pairing is never written through the API: the
 * controller drops `corrects` from every save, whether the client sent it or
 * core's PATCH filled it in from the stored row. That second route mattered on
 * its own: core backfills every column a PATCH omits, so the stored comma set
 * reached the save as one string and a PATCH that only renamed a credit type
 * paired with two sales types was refused.
 *
 *   [DTC1a] ★ GET: a credit type of the merchant's own paired with two sales
 *           types shows both, in its stored order; a sales type shows none; a
 *           shop credit type shows what its row states.
 *   [DTC1b] ★ PATCH: renaming that credit type is saved and keeps its pairing;
 *           a PATCH that carries another pairing is saved and changes nothing
 *           of it; the representation still shows both.
 *
 * HOW. The real Joomla API application is built as api/includes/app.php builds
 * it. GET is the type's JsonApiView fed by the API model, as the controller
 * feeds it; PATCH is the real DocumenttypesController's edit task, driven as
 * the route reaches it (a subclass only skips rendering the answer). Nothing
 * travels over HTTP.
 *
 * FIXTURES. Two sales types and one credit type of the merchant's own (no
 * provider), with aliases of this run, sorted after every shop type and
 * inserted before anything reads the registry. A fixture that is not created
 * stops the run; only positive ids are recorded; the teardown removes the
 * types and the name rows a save wrote, by those ids only, and a statement
 * whose id list is empty is not run. After it the row counts of every table it
 * names are compared on a second connection.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/api/documenttype-corrects-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 * @since      1.14.0
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);

// Docroot from __DIR__ (tests/README.md, rule 1). The base is the API
// application's own, as api/index.php sets it.
define('JPATH_BASE', \dirname(__DIR__, 5) . '/api');

$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['REQUEST_URI']    = '/api/index.php/v1/alfa/documenttypes';
$_SERVER['SCRIPT_NAME']    = '/api/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR']    = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Api\Controller\DocumenttypesController;
use Joomla\CMS\Application\ApiApplication;
use Joomla\CMS\Document\JsonapiDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\MVC\Factory\ApiMVCFactory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseFactory;
use Joomla\Event\DispatcherInterface;
use Joomla\Session\SessionInterface;

// The session this run starts leaves a row in the session table; it is
// removed when the run ends.
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(\Joomla\Session\Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// A save fires the content events: no message leaves this process.
MailOff::engage();

$app = $container->get(ApiApplication::class);
Factory::$application = $app;

// What execute() runs before it routes: the extension namespace map, then the
// application's own initialisation (its language and the guest identity).
$app->createExtensionNamespaceMap();
(function (): void {
    $this->initialiseApp();
})->call($app);
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);

// What the component dispatcher defines on a real request.
define('JPATH_COMPONENT', JPATH_BASE . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$input = $app->getInput();
$input->set('option', 'com_alfa');
$input->set('format', 'json');

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// A SECOND CONNECTION: what another request can see is what is COMMITTED.
$oracle = (new DatabaseFactory())->getDriver((string) $app->get('dbtype'), [
    'host'     => (string) $app->get('host'),
    'user'     => (string) $app->get('user'),
    'password' => (string) $app->get('password'),
    'database' => (string) $app->get('db'),
    'prefix'   => (string) $app->get('dbprefix'),
]);

$pass = 0;
$fail = 0;

/**
 * One assertion, reported with both sides when it disagrees.
 *
 * @param   string  $what  What is being asserted.
 * @param   mixed   $got   What happened.
 * @param   mixed   $want  What had to happen.
 */
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n";
    echo '       got:  ', var_export($got, true), "\n";
    echo '       want: ', var_export($want, true), "\n";
};

/**
 * The API documenttypes controller as the route reaches it; the answer body is
 * not rendered here.
 */
final class DocumenttypeCorrectsSuiteController extends DocumenttypesController
{
    /**
     * @var string
     */
    protected $option = 'com_alfa';

    /**
     * @var string
     */
    protected $name = 'documenttypes';

    /**
     * @param   integer|null  $id  The record the task finished on.
     *
     * @return  static
     */
    public function displayItem($id = null)
    {
        return $this;
    }
}

echo "Document types over REST: the pairing is shown, and only shown\n", str_repeat('=', 74), "\n\n";

$run = substr(bin2hex(random_bytes(4)), 0, 8);
$typeIds = [];
$torn = false;

// The registry's name tables, one per content language, discovered: a save
// writes a name row for a fixture type in each.
$nameTables = array_map('strval', $oracle->setQuery(
    'SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
    . ' AND TABLE_NAME LIKE ' . $oracle->quote($p . 'alfa_document_types%')
    . ' AND COLUMN_NAME = ' . $oracle->quote('id_document_type'),
)->loadColumn() ?: []);
$censusTables = array_merge([$p . 'alfa_document_types'], $nameTables);

/** Row counts of every table the teardown names, on the second connection. */
$census = static function () use ($oracle, $censusTables): array {
    $counts = [];

    foreach ($censusTables as $table) {
        $counts[$table] = (int) $oracle->setQuery('SELECT COUNT(*) FROM ' . $oracle->quoteName($table))->loadResult();
    }

    return $counts;
};
$censusBefore = $census();
// When the run began: a committed write can owe one of the shop's checks a delayed run that no id of the run names, and
// the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

$teardown = static function () use ($db, $p, $since, &$typeIds, &$torn, $nameTables): void {
    if ($torn) {
        return;
    }

    // 2026-10-08 (TEST-CLEANUP): EVERY STATEMENT IS GUARDED. A statement that throws (a lost connection, a
    // lock wait, a driver error) is noted and the sweep goes on with the next one; the sweep is final
    // only after a pass in which every statement ran, so a shutdown pass retries what failed. Every
    // statement is keyed by recorded ids, so a second pass removes nothing the first one did not.
    $sweepFailed = false;
    $guarded = static function (callable $statement) use (&$sweepFailed): void {
        try {
            $statement();
        } catch (\Throwable $e) {
            $sweepFailed = true;
            echo '  note a teardown statement failed: ', $e->getMessage(), "\n";
        }
    };
    // Only the positive ids this run recorded; an empty list runs no statement.
    $list = implode(',', array_unique(array_filter(array_map('intval', $typeIds), static fn (int $id): bool => $id > 0)));

    if ($list !== '') {
        foreach ($nameTables as $table) {
            $guarded(static fn () => $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_document_type IN ({$list})")->execute());
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_document_types` WHERE id IN ({$list})")->execute());
    }

    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started: last, after
    // every write above, and also when no type was made.
    $guarded(static fn () => DelayedRuns::withdraw(db: $db, since: $since));

    // Only a pass in which every statement ran is final: a failed one is retried by the next pass.
    $torn = !$sweepFailed;
};

register_shutdown_function($teardown);

try {
    // ══ FIXTURE TYPES FIRST: DocumentHelper caches the registry on first read ══
    $after = 1 + (int) $oracle->setQuery("SELECT MAX(ordering) FROM `{$p}alfa_document_types`")->loadResult();
    $ns = 'dtcorr' . $run;
    $salesA = $ns . '.sales_a';
    $salesB = $ns . '.sales_b';
    $credit = $ns . '.credit_c';
    $ids = [];

    foreach ([
        $salesA => [DocumentHelper::FAMILY_SALES, ''],
        $salesB => [DocumentHelper::FAMILY_SALES, ''],
        $credit => [DocumentHelper::FAMILY_CREDIT, $salesA . ',' . $salesB],
    ] as $alias => [$family, $corrects]) {
        $row = (object) [
            'alias' => $alias, 'family' => $family, 'quantity_pool' => $family, 'shows_prices' => 1,
            'movement_mode' => 'none',
            'corrects' => $corrects, 'requires_buyer_tax_id' => 0, 'stock_effect' => DocumentHelper::STOCK_EFFECT_NONE,
            'default_layout' => '', 'icon' => '', 'color' => '', 'ordering' => $after, 'state' => 1, 'is_core' => 0,
            'provider' => '', 'provider_version' => '', 'created' => gmdate('Y-m-d H:i:s'),
        ];
        $db->insertObject('#__alfa_document_types', $row, 'id');
        $id = (int) ($row->id ?? 0);

        // A fixture that was not created stops the run, and its id is never recorded.
        if ($id <= 0) {
            throw new \RuntimeException("fixture type {$alias} was not created: the run stops here.");
        }

        $typeIds[] = $id;
        $ids[$alias] = $id;
    }

    $superId = (int) $oracle->setQuery(
        "SELECT u.id FROM `{$p}users` u JOIN `{$p}user_usergroup_map` m ON m.user_id = u.id WHERE m.group_id = 8 AND u.block = 0 ORDER BY u.id ASC",
        0,
        1,
    )->loadResult();
    $super = $container->get(UserFactoryInterface::class)->loadUserById($superId);

    $apiFactory = new ApiMVCFactory('Alfa\\Component\\Alfa');
    $apiFactory->setFormFactory($container->get(FormFactoryInterface::class));
    $apiFactory->setDispatcher($container->get(DispatcherInterface::class));
    $apiFactory->setDatabase($db);

    /** GET v1/alfa/documenttypes/:id as its controller drives it: the attributes of the JSON:API body. */
    $represent = static function (int $id) use ($apiFactory): array {
        try {
            $model = $apiFactory->createModel(name: 'Documenttype', prefix: 'Api', config: ['ignore_request' => true]);
            $model->setState('documenttype.id', $id);
            $view = $apiFactory->createView(name: 'Documenttypes', prefix: 'Api', type: 'jsonapi', config: ['contentType' => 'documenttypes']);
            $view->setModel($model, true);
            $view->document = new JsonapiDocument();

            return (array) (json_decode((string) $view->displayItem(), true)['data']['attributes'] ?? ['no attributes']);
        } catch (\Throwable $e) {
            return ['raised' => \get_class($e) . ': ' . $e->getMessage()];
        }
    };

    /** PATCH v1/alfa/documenttypes/:id with a JSON body, through the real edit task. */
    $patch = static function (int $id, array $body) use ($app, $apiFactory, $input, $super): string {
        $input->set('id', $id);
        $input->set('data', $body);
        $input->server->set('REQUEST_METHOD', 'PATCH');
        $app->loadIdentity($super);

        try {
            (new DocumenttypeCorrectsSuiteController([], $apiFactory, $app, $input))->execute('edit');

            return 'saved';
        } catch (\Throwable $e) {
            return \get_class($e) . ': ' . $e->getMessage();
        } finally {
            foreach (['id', 'data', 'jform', 'model'] as $key) {
                $input->set($key, null);
            }

            $input->post->set('jform', null);
            $input->server->set('REQUEST_METHOD', 'GET');
            $app->loadIdentity(new User(0));
        }
    };

    $stored = static fn (int $id): string => (string) $oracle->setQuery(
        "SELECT corrects FROM `{$p}alfa_document_types` WHERE id = " . $id
    )->loadResult();
    $defaultTag = MultilingualHelper::getDefaultLanguageTag();
    $nameRow = static fn (int $id): ?string => ($value = $oracle->setQuery(
        'SELECT name FROM ' . $oracle->quoteName($p . 'alfa_document_types_' . $defaultTag) . ' WHERE id_document_type = ' . $id
    )->loadResult()) === null ? null : (string) $value;
    /** A body naming the type in every content language, as a client sends back what it read. */
    $named = static function (string $name): array {
        $translations = [];

        foreach (MultilingualHelper::getLanguageTags() as $tag) {
            $translations[$tag] = ['name' => $name];
        }

        return ['translations' => $translations];
    };

    // ══ [DTC1a] GET shows the pairing ══════════════════════════════════════
    $shopCredit = (string) $oracle->setQuery(
        "SELECT alias FROM `{$p}alfa_document_types` WHERE family = 'credit' AND is_core = 1 ORDER BY ordering ASC, id ASC",
        0,
        1,
    )->loadResult();
    $shopCreditId = (int) $oracle->setQuery(
        "SELECT id FROM `{$p}alfa_document_types` WHERE alias = " . $oracle->quote($shopCredit)
    )->loadResult();
    $shopPairing = $stored($shopCreditId);
    $creditShown = $represent($ids[$credit]);
    $salesShown = $represent($ids[$salesA]);
    $shopShown = $represent($shopCreditId);

    $check('[DTC1a] ★ GET of a document type shows which sales types it corrects, as a list: the merchant\'s credit type both of its sales types in the stored order, a sales type none, and a shop credit type what its row states',
        [
            // A representation that raised names what it raised in place of the alias.
            'non_vacuous' => [$shopCreditId > 0, $creditShown['alias'] ?? $creditShown, $salesShown['alias'] ?? $salesShown],
            'credit'      => $creditShown['corrects'] ?? 'absent',
            'sales'       => $salesShown['corrects'] ?? 'absent',
            'shop'        => $shopShown['corrects'] ?? 'absent',
        ],
        [
            'non_vacuous' => [true, $credit, $salesA],
            'credit'      => [$salesA, $salesB],
            'sales'       => [],
            'shop'        => $shopPairing === '' ? [] : explode(',', $shopPairing),
        ]);

    // ══ [DTC1b] PATCH never writes it ══════════════════════════════════════
    $renamed = $patch($ids[$credit], $named('Corrects probe ' . $run));
    $afterRename = [$stored($ids[$credit]), $nameRow($ids[$credit])];
    $carried = $patch($ids[$credit], $named('Corrects probe again ' . $run) + ['corrects' => [$salesA]]);
    $afterCarried = [$stored($ids[$credit]), $nameRow($ids[$credit])];
    $shownAfter = $represent($ids[$credit]);

    $check('[DTC1b] ★ PATCH: renaming a credit type paired with two sales types is saved and keeps both; a PATCH that carries another pairing is saved and changes nothing of it; the type still shows both',
        [
            'renamed' => [$renamed, $afterRename],
            'carried' => [$carried, $afterCarried],
            'shown'   => $shownAfter['corrects'] ?? 'absent',
        ],
        [
            'renamed' => ['saved', [$salesA . ',' . $salesB, 'Corrects probe ' . $run]],
            'carried' => ['saved', [$salesA . ',' . $salesB, 'Corrects probe again ' . $run]],
            'shown'   => [$salesA, $salesB],
        ]);
} catch (\Throwable $e) {
    $fail++;
    echo '  FAIL raised ', \get_class($e), ': ', $e->getMessage(), "\n";
} finally {
    $teardown();
    $censusAfter = $census();

    $check('[DTC0] nothing of this run is left: every table the teardown names counts as before it, on a second connection, and no type of this run remains',
        [
            $censusAfter === $censusBefore ? 'same' : $censusAfter,
            (int) $oracle->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_document_types` WHERE alias LIKE " . $oracle->quote('dtcorr' . $run . '.%')
            )->loadResult(),
        ],
        ['same', 0]);
    $check('[DTC0] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
}

echo "\ndocumenttype corrects: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
