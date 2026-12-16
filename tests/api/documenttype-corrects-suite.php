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
 * stops the run.
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun),
 * started before anything reads the database: every table an order reaches
 * under the run's prefix, the configuration with the shop's rows (the document
 * types among them, so a shop credit type is there to read), the rest empty;
 * Joomla's other tables empty. The run's drop takes the types, the name rows
 * a save wrote and whatever the saves owed, the one end there is. [DTC0]
 * counts every table of the shop's and its media files by the shop's prefix,
 * on a second connection, and finds no statement of the run refused.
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';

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
use Joomla\Event\DispatcherInterface;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(\Joomla\Session\Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database (harness IsolatedRun): every table an order reaches under a prefix of its
// own, the configuration with the shop's rows, the rest empty; Joomla's other tables empty. The session's row, if any,
// is the run's own, dropped with its tables. The run turns mail off in every process of its own.
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zdtcorrects', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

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

// A SECOND CONNECTION: what another request can see is what is COMMITTED, in the run's tables (its prefix the run's);
// the shop's tables are counted on it by the shop's prefix.
$oracle = BackgroundTables::second();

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

// The registry's name tables, one per content language, discovered: a save
// writes a name row for a fixture type in each.
$nameTables = array_map('strval', $oracle->setQuery(
    'SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
    . ' AND TABLE_NAME LIKE ' . $oracle->quote($p . 'alfa_document_types%')
    . ' AND COLUMN_NAME = ' . $oracle->quote('id_document_type'),
)->loadColumn() ?: []);

/** Every table of the shop's and its media files, on the census's own connection under the shop's prefix. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$censusBefore = $census();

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

        // A fixture that was not created stops the run.
        if ($id <= 0) {
            throw new \RuntimeException("fixture type {$alias} was not created: the run stops here.");
        }

        $ids[$alias] = $id;
    }

    $superId = OwnShop::superUser($db, 'documenttype-corrects');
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
}

$counted = BackgroundTables::judge(before: $censusBefore, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'DTC0');
$check('[DTC0] every table of the shop\'s holds exactly the rows it held (' . \count($censusBefore) . ' read on a connection of the census\'s own, by the shop\'s prefix), no table was made there, and the media folders hold the files they held' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[DTC0] no statement of the run named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);

echo "\ndocumenttype corrects: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
