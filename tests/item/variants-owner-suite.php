<?php

/**
 * THE VARIANTS, AS THE OWNER ASKED FOR THEM: A VARIANT'S SKU CHANGED FROM THE PRODUCTS LIST, EVERY WAY INTO THE PRODUCT
 * LANDING WHERE IT WAS ABOUT, AND A DELETE THAT SAYS AT ONCE WHY IT CANNOT BE DONE.
 *
 * A variant's SKU
 *   [VO1] one SKU box (layout combinations.sku) for the variants grid, the variant's Edit window and the products
 *         list's price and stock windows; the windows post it under jform[combination_sku_cells] with the SKU it drew.
 *   [VO2] ★ the stock window's Save writes a changed SKU into the variant and the SKU registry; a box posted back as
 *         drawn writes nothing, so a SKU changed elsewhere meanwhile stands.
 *   [VO3] ★ a SKU another product holds is refused with the registry's sentence, as the product form refuses it, and
 *         nothing of the save is kept; two variants given one SKU are refused the same way.
 *   [VO4] a SKU longer than the columns hold is refused before anything is written, naming the variant.
 *   [VO5] the price window's Save writes a changed SKU too; a post with more SKU boxes than its grid is refused.
 *   [VO6] ★ the list's SKU cell of a product with variants is an inline editor, a box per variant: its save writes the
 *         changed SKUs alone, refuses a SKU another product holds with the registry's sentence as text and writes
 *         nothing; a product with more variants than the editor shows is refused the editor.
 * Into the product, where the window was about
 *   [VO7] the windows' Open in the product: on the Prices & variants tab (combinations) for the price window and for
 *         the stock window of a product with variants, on the Stock tab (logistics) for one without; the toolbars and
 *         the windows' links use the one address.
 *   [VO8] the grid's locked cells open the variant's Edit window on their tab: stock kept at several locations on the
 *         Stock tab, each location's line of the stock card (G25) at that location's box (data-open-location,
 *         data-stock-location in the Edit window), one line per enabled location and nothing else of the card opening
 *         any other tab; several price rows on the Prices tab. The stock window draws none of it.
 * A delete that answers at once
 *   [VO9] ★ the delete check (item.combinationDeleteCheck) refuses a variant that still holds stock with the item
 *         save's own sentence, a button that opens its stock and what to do, and allows one at zero; the save keeps
 *         the same check as its last guard, word for word.
 *   [VO10] stock the product itself holds holds every variant back.
 *   [VO11] the endpoint asks the token and the right to edit products and writes nothing; the grid asks it from the
 *         delete and the bulk delete and shows the answer in the administrator's own popup (Alfa.alert), never a
 *         native confirm.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables).
 *
 * Fixtures: products, variants, a second enabled location of this run's own when the shop has one, their stock
 * received through the inventory kernel, all written inside the fixture transaction and rolled back.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/variants-owner-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Controller\ItemController;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Helper\ItemListCells;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PriceWindow;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SkuIndex;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockWindow;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryUnitException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\LocationPolicy;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Input\Input;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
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
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$app->loadDocument();

// The administrator's layouts render here as a page draws them, asking the application for its template; a suite runs
// from the site docroot, where the administrator's template is not among the installed templates, so an installed one
// is pinned, as the suites that already draw the administrator's layouts do.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($conf->get('dbtype'), [
    'host' => $conf->get('host'), 'user' => $conf->get('user'), 'password' => $conf->get('password'),
    'database' => $conf->get('db'), 'prefix' => $p,
]);

$pass = 0;
$fail = 0;
$skipped = 0;

function check(string $what, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n";
}

/** An arm this shop cannot run, said with its reason: never a pass. */
function skip(string $reason): void
{
    global $skipped;

    $skipped++;
    echo "  SKIP {$reason}\n";
}

/**
 * The item controller with the inline editor's JSON body handed in and its JSON answer captured, instead of read from
 * php://input and sent with the application closed. Everything between those two edges is the production controller.
 * A refusal (no token, no right) is captured the same way and stops the task: sent as production sends it, it would
 * close the application, and the suite would end there with exit 0 and the refusal as its last line.
 */
final class VariantsOwnerProbe extends ItemController
{
    protected $option = 'com_alfa';
    protected $context = 'item';
    protected $view_item = 'item';

    /** @var array The JSON body the inline endpoints read. */
    public array $body = [];

    /** @var array|null The envelope the inline endpoints answered with. */
    public ?array $response = null;

    protected function readInlineJsonBody(): array
    {
        return $this->body;
    }

    protected function sendInlineJson(bool $success, string $message, ?array $data = null): void
    {
        $this->response = ['success' => $success, 'message' => $message, 'data' => $data];
    }

    protected function refuseInJson(string $sentence, int $status = 403): void
    {
        $this->response = ['success' => false, 'message' => $sentence, 'data' => null];

        throw new \RuntimeException('refused with ' . $status . ': ' . $sentence, $status);
    }
}

echo "The variants as the owner asked for them: SKU from the list, the right tab, a delete that answers at once\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection. */
$census = static function () use ($oracle, $p): array {
    $out = [];

    foreach ($oracle->setQuery("SHOW TABLES LIKE '" . str_replace('_', '\\_', $p) . "%'")->loadColumn() as $table) {
        if (str_contains($table, 'session')) {
            continue;
        }

        $out[$table] = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$table}`")->loadResult();
    }

    return $out;
};

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'VO' . $run);
$fx->begin();

$layouts = JPATH_ADMINISTRATOR . '/components/com_alfa/layouts';
$skuOf = static fn (int $combination): string => (string) $db->setQuery(
    "SELECT sku FROM `{$p}alfa_item_combinations` WHERE id = {$combination}",
)->loadResult();
$registered = static fn (string $sku): ?array => ($row = $db->setQuery(
    "SELECT item_id, combination_id FROM `{$p}alfa_skus` WHERE sku = " . $db->quote($sku),
)->loadAssoc()) ? array_map('intval', $row) : null;
// A variant as the refusals name it: its label, else its id.
$labelOf = static function (int $item, int $combination): string {
    $label = (string) (ItemFieldsAdminHelper::getCombination(itemId: $item, combinationId: $combination)->label ?? '');

    return $label !== '' ? $label : '#' . $combination;
};
$lastMove = static fn (int $item): int => (int) $db->setQuery(
    "SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_inventory_movements` WHERE item_id = {$item}",
)->loadResult();

try {
    $super = (int) $db->setQuery(
        "SELECT m.user_id FROM `{$p}user_usergroup_map` m INNER JOIN `{$p}users` u ON u.id = m.user_id AND u.block = 0 WHERE m.group_id = 8 ORDER BY m.user_id LIMIT 1",
    )->loadResult();
    check('fixture: a Super User acts', $super > 0, true);
    $app->loadIdentity(new User($super));

    $factory = $app->bootComponent('com_alfa')->getMVCFactory();

    /** A window's Save, as its toolbar posts it: the real controller task, with the form's token. */
    $saveWindow = static function (string $task, string $stateKey, int $itemId, array $jform, string $state) use ($app, $factory): array {
        $input = $app->getInput();
        $input->post->set('jform', $jform);
        $input->post->set($stateKey, $state);
        $input->post->set(Session::getFormToken(), '1');
        $input->set('id', $itemId);
        $input->set($stateKey, $state);
        $app->getMessageQueue(true);

        $controller = $factory->createController('Item', 'Administrator', [], $app, $input);
        $controller->{$task}();
        $read = static fn (string $name) => (new \ReflectionProperty($controller, $name))->getValue($controller);
        $input->post->set('jform', []);

        return [
            'saved' => str_contains((string) $read('redirect'), 'saved=1'),
            'message' => (string) $read('message'),
            'queue' => array_map(static fn (array $m): string => (string) $m['message'], $app->getMessageQueue(true)),
        ];
    };

    /** The list's inline editor, as inline-edit.js calls it: the request's token in its header. */
    $inline = static function (string $task, array $query, array $body = []) use ($app, $factory): array {
        $app->getMessageQueue(true);
        // The request the controller reads: the query, and the header inline-edit.js sends the token in.
        $request = new Input($query);
        $request->server->set('HTTP_X_CSRF_TOKEN', Session::getFormToken());

        $probe = new VariantsOwnerProbe(['name' => 'Item', 'base_path' => JPATH_ADMINISTRATOR . '/components/com_alfa'], $factory, $app, $request);
        $probe->body = $body;
        $thrown = '';

        try {
            $probe->{$task}();
        } catch (\Throwable $e) {
            $thrown = $e::class . ': ' . $e->getMessage();
        }

        $app->getMessageQueue(true);

        return ['response' => $probe->response, 'thrown' => $thrown];
    };

    // A product with two variants, and another product holding a SKU of its own.
    $item = $fx->item(columns: []);
    $vA = $fx->combination(itemId: $item, columns: ['default_on' => 1, 'sku' => "VO-{$run}-A", 'ordering' => 1]);
    $vB = $fx->combination(itemId: $item, columns: ['sku' => "VO-{$run}-B", 'ordering' => 2]);
    $holder = $fx->item(columns: ['sku' => "VO-{$run}-HELD"]);

    // [VO1] the one SKU box.
    $window = StockWindow::open(itemId: $item, userId: $super);
    $byId = array_column(array_map(static fn (object $c): array => [(int) $c->id, $c], $window->combinations), 1, 0);
    $skuBox = static fn (object $combination, string $base, bool $baseline): string => (new FileLayout('combinations.sku', $layouts))->render([
        'combination' => $combination,
        'base'        => $base,
        'placeholder' => '',
        'baseline'    => $baseline,
    ]);
    $windowBox = $skuBox($byId[$vA], "jform[combination_sku_cells][{$vA}]", true);
    $gridBox = $skuBox($byId[$vA], "jform[combinations][{$vA}]", false);
    check('[VO1] ★ the window\'s SKU box posts under jform[combination_sku_cells] with the SKU it drew as its baseline',
        [
            (bool) preg_match('~name="jform\[combination_sku_cells\]\[' . $vA . '\]\[sku\]"\s+value="VO-' . $run . '-A"~', $windowBox),
            (bool) preg_match('~type="hidden" name="jform\[combination_sku_cells\]\[' . $vA . '\]\[sku_baseline\]" value="VO-' . $run . '-A"~', $windowBox),
            str_contains($windowBox, 'maxlength="' . SkuIndex::MAX_LENGTH . '"'),
        ],
        [true, true, true]);
    check('[VO1] ★ the same box the product form\'s grid draws: one layout, only the name and the baseline differ',
        trim(str_replace("jform[combinations][{$vA}]", "jform[combination_sku_cells][{$vA}]", $gridBox)),
        trim((string) preg_replace('~\s*<input type="hidden" name="jform\[combination_sku_cells\]\[' . $vA . '\]\[sku_baseline\]"[^>]*>~', '', $windowBox)));

    // [VO2] the stock window writes a changed SKU; B posted back as drawn.
    $mark = $lastMove($item);
    $saved = $saveWindow('saveStock', 'stock_state', $item, ['combination_sku_cells' => [
        $vA => ['sku' => " VO-{$run}-A2 ", 'sku_baseline' => "VO-{$run}-A"],
        $vB => ['sku' => "VO-{$run}-B", 'sku_baseline' => "VO-{$run}-B"],
    ]], $window->stockState);
    check('[VO2] the save is done', [$saved['saved'], $saved['message']], [true, Text::_('COM_ALFA_STOCK_WINDOW_SAVED')]);
    check('[VO2] ★ A takes the SKU typed, trimmed, and the registry names A for it; B is as it was; no stock moved',
        [$skuOf($vA), $registered("VO-{$run}-A2"), $skuOf($vB), $lastMove($item) === $mark],
        ["VO-{$run}-A2", ['item_id' => $item, 'combination_id' => $vA], "VO-{$run}-B", true]);

    // A SKU changed elsewhere while the window was open: the box posted back as drawn leaves it.
    $db->setQuery("UPDATE `{$p}alfa_item_combinations` SET sku = " . $db->quote("VO-{$run}-ELSE") . " WHERE id = {$vB}")->execute();
    $stale = $saveWindow('saveStock', 'stock_state', $item, ['combination_sku_cells' => [
        $vB => ['sku' => "VO-{$run}-B", 'sku_baseline' => "VO-{$run}-B"],
    ]], StockWindow::open(itemId: $item, userId: $super)->stockState);
    check('[VO2] ★ a box posted back as drawn writes nothing: the SKU changed elsewhere meanwhile stands',
        [$stale['saved'], $skuOf($vB)], [true, "VO-{$run}-ELSE"]);

    // [VO3] a SKU another product holds, and one SKU for both variants.
    $held = $saveWindow('saveStock', 'stock_state', $item, ['combination_sku_cells' => [
        $vB => ['sku' => "VO-{$run}-HELD", 'sku_baseline' => "VO-{$run}-ELSE"],
    ]], StockWindow::open(itemId: $item, userId: $super)->stockState);
    $inUse = ErrorText::of(Text::sprintf('COM_ALFA_SKU_IN_USE', SkuIndex::shown(sku: "VO-{$run}-HELD"), InventoryUnitException::labelFor(itemId: $holder, combinationId: 0)));
    check('[VO3] ★ a SKU another product holds is refused with the registry\'s sentence, as the product form refuses it',
        [$held['saved'], \in_array($inUse, $held['queue'], true)], [false, true]);
    check('[VO3] ★ nothing of the save is kept: B keeps its SKU', $skuOf($vB), "VO-{$run}-ELSE");
    $same = $saveWindow('saveStock', 'stock_state', $item, ['combination_sku_cells' => [
        $vA => ['sku' => "VO-{$run}-SAME", 'sku_baseline' => "VO-{$run}-A2"],
        $vB => ['sku' => "VO-{$run}-SAME", 'sku_baseline' => "VO-{$run}-ELSE"],
    ]], StockWindow::open(itemId: $item, userId: $super)->stockState);
    check('[VO3] ★ two variants given one SKU: refused, both keep theirs',
        [$same['saved'], $skuOf($vA), $skuOf($vB), $registered("VO-{$run}-SAME")],
        [false, "VO-{$run}-A2", "VO-{$run}-ELSE", null]);

    // [VO4] a SKU longer than the columns hold.
    $long = str_repeat('L', SkuIndex::MAX_LENGTH + 1);
    $tooLong = $saveWindow('saveStock', 'stock_state', $item, ['combination_sku_cells' => [
        $vA => ['sku' => $long, 'sku_baseline' => "VO-{$run}-A2"],
    ]], StockWindow::open(itemId: $item, userId: $super)->stockState);
    $longText = Text::sprintf('COM_ALFA_STOCK_WINDOW_VARIANT_REFUSED', htmlspecialchars($labelOf($item, $vA), ENT_QUOTES, 'UTF-8'), Text::sprintf('COM_ALFA_INLINE_SKU_TOO_LONG', SkuIndex::MAX_LENGTH));
    check('[VO4] a SKU longer than the columns hold is refused before anything is written, naming the variant',
        [$tooLong['saved'], \in_array($longText, $tooLong['queue'], true), $skuOf($vA)], [false, true, "VO-{$run}-A2"]);

    // [VO5] the price window.
    $priceWindow = PriceWindow::open(itemId: $item, userId: $super);
    $priced = $saveWindow('savePrices', 'prices_state', $item, ['combination_sku_cells' => [
        $vA => ['sku' => "VO-{$run}-P", 'sku_baseline' => "VO-{$run}-A2"],
    ]], $priceWindow->pricesState);
    check('[VO5] ★ the price window\'s Save writes a changed SKU, its grid drawing the box',
        [$priced['saved'], $skuOf($vA), $priceWindow->variants, $priceWindow->sku],
        [true, "VO-{$run}-P", PriceWindow::VARIANTS_GRID, trim((string) $db->setQuery("SELECT sku FROM `{$p}alfa_items` WHERE id = {$item}")->loadResult())]);
    $boxes = [];

    for ($n = 1; $n <= PriceWindow::GRID_VARIANTS + 1; $n++) {
        $boxes[$vA + $n * 100000] = ['sku' => 'x' . $n, 'sku_baseline' => ''];
    }

    $overflow = $saveWindow('savePrices', 'prices_state', $item, ['combination_sku_cells' => $boxes], PriceWindow::open(itemId: $item, userId: $super)->pricesState);
    check('[VO5] a post with more SKU boxes than the price window\'s grid is refused before anything',
        [$overflow['saved'], $overflow['message']], [false, Text::sprintf('COM_ALFA_PRICE_WINDOW_TOO_MANY', PriceWindow::GRID_VARIANTS)]);

    // [VO6] the list's inline editor of the variants' SKUs.
    $load = $inline('inlineLoad', ['id' => $item, 'element' => 'sku']);
    $html = (string) ($load['response']['data']['html'] ?? '');
    check('[VO6] ★ the list\'s SKU editor of a product with variants draws a box per variant, each with its SKU as its baseline',
        [
            $load['response']['success'] ?? null,
            (bool) preg_match('~data-name="' . $vA . '"\s+data-baseline="VO-' . $run . '-P"~', $html),
            (bool) preg_match('~data-name="' . $vB . '"\s+data-baseline="VO-' . $run . '-ELSE"~', $html),
            substr_count($html, 'class="form-control form-control-sm inline-input"'),
        ],
        [true, true, true, 2]);
    $edit = $inline('inlineSave', [], ['id' => $item, 'field' => 'sku', 'values' => [$vA => "VO-{$run}-I", $vB => "VO-{$run}-ELSE"], 'baselines' => [$vA => "VO-{$run}-P", $vB => "VO-{$run}-ELSE"]]);
    check('[VO6] ★ its save writes the changed SKU alone, into the registry too, and the cell keeps its count',
        [$edit['response']['success'] ?? null, $skuOf($vA), $skuOf($vB), $registered("VO-{$run}-I"), $edit['response']['data']['display'] ?? null],
        [true, "VO-{$run}-I", "VO-{$run}-ELSE", ['item_id' => $item, 'combination_id' => $vA], Text::plural('COM_ALFA_ITEMS_SKU_VARIANT_COUNT', 2)]);
    $refused = $inline('inlineSave', [], ['id' => $item, 'field' => 'sku', 'values' => [$vB => "VO-{$run}-HELD"], 'baselines' => [$vB => "VO-{$run}-ELSE"]]);
    check('[VO6] ★ a SKU another product holds is refused with the registry\'s sentence as text, nothing written',
        [$refused['response']['success'] ?? null, $refused['response']['message'] ?? null, $skuOf($vB)],
        [false, html_entity_decode($inUse, ENT_QUOTES | ENT_HTML5, 'UTF-8'), "VO-{$run}-ELSE"]);
    $foreign = $inline('inlineSave', [], ['id' => $item, 'field' => 'sku', 'values' => [$vA + 999999 => 'X'], 'baselines' => []]);
    check('[VO6] a box for a variant the editor did not offer is refused by the editor, not by the token check', [$foreign['response']['success'] ?? null, $foreign['thrown'], $skuOf($vA)], [false, '', "VO-{$run}-I"]);
    $many = $fx->item(columns: []);

    for ($n = 1; $n <= ItemListCells::SKU_VARIANTS + 1; $n++) {
        $fx->combination(itemId: $many, columns: ['default_on' => $n === 1 ? 1 : 0, 'ordering' => $n]);
    }

    $manyLoad = $inline('inlineLoad', ['id' => $many, 'element' => 'sku']);
    check('[VO6] a product with more variants than the editor shows is refused the editor, saying where they are changed',
        [$manyLoad['response']['success'] ?? null, $manyLoad['response']['message'] ?? null],
        [false, Text::sprintf('COM_ALFA_INLINE_SKU_VARIANTS_TOO_MANY', ItemListCells::SKU_VARIANTS)]);

    // [VO7] into the product, on the window's tab.
    $plain = $fx->item(columns: []);
    check('[VO7] ★ Open in the product lands on the tab the window was about',
        [
            str_ends_with(PriceWindow::open(itemId: $item, userId: $super)->productLink(), '#combinations'),
            str_ends_with(StockWindow::open(itemId: $item, userId: $super)->productLink(), '#combinations'),
            str_ends_with(StockWindow::open(itemId: $plain, userId: $super)->productLink(), '#logistics'),
            str_contains(StockWindow::open(itemId: $plain, userId: $super)->productLink(), 'task=item.edit&id=' . $plain . '&return='),
        ],
        [true, true, true, true]);

    // [VO8] the grid's locked cells, on a shop with two enabled locations at least.
    $enabled = LocationPolicy::enabledIds(db: $db);

    if (\count($enabled) === 1) {
        $fx->location(title: 'VO second', state: 1);
        $enabled = LocationPolicy::enabledIds(db: $db);
    }

    if (\count($enabled) < 2) {
        skip('VO8: this shop has no enabled stock location');
    } else {
        [$locA, $locB] = [(int) $enabled[0], (int) $enabled[1]];
        $split = $fx->item(columns: []);
        $sV = $fx->combination(itemId: $split, columns: ['default_on' => 1]);
        $fx->receive(itemId: $split, combinationId: $sV, quantity: 5.0, locationId: $locA);
        $fx->receive(itemId: $split, combinationId: $sV, quantity: 3.0, locationId: $locB);
        $splitCombination = ItemFieldsAdminHelper::getCombination(itemId: $split, combinationId: $sV);
        $cell = static fn (bool $openEdit): string => (new FileLayout('combinations.quickstock', $layouts))->render([
            'combination'        => $splitCombination,
            'itemTracking'       => 1,
            'unitStock'          => ItemFieldsAdminHelper::combinationStockByLocation(itemId: $split)[$sV] ?? [],
            'enabledLocationIds' => LocationPolicy::enabledIds(db: $db),
            'locationTitles'     => [],
            'base'               => 'jform[combinations][' . $sV . ']',
            'openEdit'           => $openEdit,
        ]);
        $gridCell = $cell(true);
        $windowCell = $cell(false);
        // The stock card (G25): each location's line is the link, on the Stock tab at that location; the head and the
        // total line open nothing.
        preg_match_all('~data-open-tab="([^"]*)"~', $gridCell, $openedTabs);
        check('[VO8] ★ stock kept at two locations: each line of the grid\'s stock card opens the Edit window on its Stock tab, at that line\'s location',
            [
                $openedTabs[1] === array_fill(0, \count(LocationPolicy::enabledIds(db: $db)), 'combo-logistics'),
                (bool) preg_match('~data-open-tab="combo-logistics"\s+data-open-location="' . $locA . '"~', $gridCell),
                (bool) preg_match('~data-open-tab="combo-logistics"\s+data-open-location="' . $locB . '"~', $gridCell),
            ],
            [true, true, true]);
        check('[VO8] the stock window draws the same summary opening nothing', [str_contains($windowCell, 'data-open-edit'), str_contains($windowCell, 'data-open-location')], [false, false]);
        $studioBox = (new FileLayout('combinations.locationstock', $layouts))->render([
            'locationId'   => $locB,
            'enabled'      => true,
            'figures'      => ['physical' => 3.0, 'reserved' => 0.0],
            'name'         => 'jform[combination_inventory_stock]',
            'baselineName' => 'jform[combination_inventory_stock_baseline]',
            'reserved'     => false,
            'label'        => 'B',
        ]);
        check('[VO8] ★ the Edit window\'s box at a location is the stock window\'s box under the window\'s own keys, carrying its location',
            [
                (bool) preg_match('~name="jform\[combination_inventory_stock\]\[' . $locB . '\]"\s+value="3"~', $studioBox),
                str_contains($studioBox, 'data-stock-location="' . $locB . '"'),
                str_contains($studioBox, 'name="jform[combination_inventory_stock_baseline][' . $locB . ']" value="3"'),
            ],
            [true, true, true]);
    }

    // [VO9] the delete check: one variant holding stock, one at zero.
    $location = (int) ($enabled[0] ?? 0);
    $del = $fx->item(columns: []);
    $dHeld = $fx->combination(itemId: $del, columns: ['default_on' => 1, 'ordering' => 1]);
    $dZero = $fx->combination(itemId: $del, columns: ['ordering' => 2]);

    if ($location <= 0) {
        skip('VO9: this shop has no enabled stock location to hold stock at');
    } else {
        $fx->receive(itemId: $del, combinationId: $dHeld, quantity: 2.0, locationId: $location);
        $answer = ItemFieldsAdminHelper::combinationDeleteAnswer(itemId: $del, combinationIds: [$dHeld, $dZero]);
        $saveRefusals = ItemFieldsAdminHelper::combinationSaveRefusals(itemId: $del, payload: [], deletedCombinationIds: (string) $dHeld);
        $sentence = ItemFieldsAdminHelper::combinationDeleteRefusals(itemId: $del, combinationIds: [$dHeld])['variants'][$dHeld] ?? '';
        check('[VO9] ★ the variant at zero may go; the one holding stock is held back',
            [$answer['allowed'], $answer['refused']], [[$dZero], true]);
        check('[VO9] ★ the reason is the item save\'s sentence: one stock record not at zero, nothing reserved',
            $sentence,
            Text::sprintf('COM_ALFA_COMBI_DELETE_STOCK_HELD', htmlspecialchars($labelOf($del, $dHeld), ENT_QUOTES, 'UTF-8'), 1, InventoryAvailabilityService::formatQuantity(value: 0.0), 0, 0));
        check('[VO9] ★ the dialog says why in those words, offers the variant\'s stock and says what to do',
            [
                str_contains($answer['html'], $sentence),
                str_contains($answer['html'], 'data-delete-open-stock="' . $dHeld . '"'),
                str_contains($answer['html'], 'data-delete-open-stock="' . $dZero . '"'),
                str_contains($answer['html'], Text::_('COM_ALFA_COMBI_DELETE_REFUSED_WHAT')),
            ],
            [true, true, false, true]);
        check('[VO9] ★ the save keeps the same check as its last guard, word for word', \in_array($sentence, $saveRefusals, true), true);
        check('[VO9] a check of the variant at zero alone refuses nothing',
            ItemFieldsAdminHelper::combinationDeleteAnswer(itemId: $del, combinationIds: [$dZero]), ['allowed' => [$dZero], 'refused' => false, 'html' => '']);

        // [VO10] stock the product itself holds.
        $own = $fx->item(columns: []);
        $oV = $fx->combination(itemId: $own, columns: ['default_on' => 1]);
        $fx->rawStockRow(itemId: $own, combinationId: null, locationId: $location, quantity: 4.0);
        $ownAnswer = ItemFieldsAdminHelper::combinationDeleteAnswer(itemId: $own, combinationIds: [$oV]);
        check('[VO10] ★ stock the product itself holds holds every variant back, and the dialog says so',
            [$ownAnswer['allowed'], $ownAnswer['refused'], ItemFieldsAdminHelper::combinationDeleteRefusals(itemId: $own, combinationIds: [$oV])['product'] !== []],
            [[], true, true]);
    }
} catch (\Throwable $e) {
    check('the fixtures and the readings', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(), 'readings');
} finally {
    $app->getMessageQueue(true);
    $app->loadIdentity(new User(0));
    $fx->rollback();
}

// The sources.
$read = static fn (string $path): string => SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/' . $path);
$grid = $read('tmpl/item/edit_combinations.php');
$studio = $read('layouts/combinations/detail.php');
$stockVariants = $read('tmpl/item/stock_variants.php');
$priceVariants = $read('tmpl/item/prices_variants.php');
$itemsList = $read('tmpl/items/default.php');
$editForm = $read('tmpl/item/edit.php');
$view = $read('src/View/Item/HtmlView.php');
$controller = $read('src/Controller/ItemController.php');
$model = $read('src/Model/ItemModel.php');
$script = SourceFile::read(JPATH_ROOT . '/media/com_alfa/js/admin/combinations.js');

check('[VO1] the grid, the Edit window and both windows draw a variant\'s SKU with the one layout; the windows name their variants with the grid\'s',
    [
        str_contains($grid, "'combinations.sku'"), str_contains($studio, "'combinations.sku'"),
        str_contains($stockVariants, "'combinations.sku'"), str_contains($priceVariants, "'combinations.sku'"),
        str_contains($stockVariants, "'jform[combination_sku_cells][' . (int) \$combination->id . ']'"),
        str_contains($priceVariants, "'jform[combination_sku_cells][' . \$combinationId . ']'"),
        str_contains($grid, "'combinations.variant'"), str_contains($stockVariants, "'combinations.variant'"), str_contains($priceVariants, "'combinations.variant'"),
    ],
    array_fill(0, 9, true));
check('[VO2] the item save reads the SKU boxes, refuses a malformed one first and writes the changed ones before the registry judges them',
    [
        str_contains($model, "ItemFieldsAdminHelper::skuRefusals(itemId: \$pk, skus: \$skuCells, markup: true)"),
        str_contains($model, 'ItemFieldsAdminHelper::writeSkus(itemId: $currentId, skus: $skuCells);'),
        strpos($model, 'ItemFieldsAdminHelper::writeSkus(') < strpos($model, 'SkuIndex::keep(itemId: $currentId, before: $skusBefore);'),
        substr_count($controller, "'combination_sku_cells' => ItemFieldsAdminHelper::skuCells("),
    ],
    [true, true, true, 2]);
check('[VO6] the list draws the SKU cell of a product with variants as the inline editor while the editor shows them all',
    [
        str_contains($itemsList, '$skusInline = $canEdit && $variantCount <= ItemListCells::SKU_VARIANTS;'),
        (bool) preg_match("~'element'\s*=>\s*'sku',\s*'id'\s*=>\s*\(int\) \\\$item->id,\s*'type'\s*=>\s*'skus'~", $itemsList),
    ],
    [true, true]);
check('[VO7] the windows\' toolbars and links open the product by the windows\' own address; the product form has the two tabs',
    [
        substr_count($view, '->url($window->productLink())'),
        str_contains($stockVariants, '$window->productLink()'), str_contains($priceVariants, '$window->productLink()'),
        str_contains($editForm, "'myTab', 'combinations'"), str_contains($editForm, "'myTab', 'logistics'"),
    ],
    [2, true, true, true, true]);
check('[VO8] the Edit window draws its stock boxes by the stock window\'s layout and has the tabs the grid opens; the script opens them',
    [
        str_contains($studio, "'combinations.locationstock'"),
        str_contains($studio, "'name'         => 'jform[combination_inventory_stock]'"),
        str_contains($studio, "'combinationStudioTabs', 'combo-logistics'"), str_contains($studio, "'combinationStudioTabs', 'combo-pricing'"),
        str_contains($script, 'cell.dataset.openTab'), str_contains($script, 'cell.dataset.openLocation'),
        str_contains($script, "'[data-stock-location=\"'"),
    ],
    array_fill(0, 7, true));
$checkSource = (string) strstr((string) strstr($controller, 'public function combinationDeleteCheck(): void'), '    /**', true);
check('[VO11] ★ the delete check asks the token and the right to edit products, answers by the helper and writes nothing',
    [
        str_contains($checkSource, '$this->requireToken();'),
        str_contains($checkSource, "AlfaHelper::can(section: 'items', action: 'edit'"),
        str_contains($checkSource, 'ItemFieldsAdminHelper::combinationDeleteAnswer('),
        (bool) preg_match('/->execute\(|insertObject|updateObject|transactionStart/', $checkSource),
    ],
    [true, true, true, false]);
check('[VO11] ★ the grid asks it from the delete and the bulk delete and answers in the administrator\'s own popup, never a native confirm',
    [
        str_contains($script, "task=item.combinationDeleteCheck"),
        str_contains($script, 'deleteRows([row], remove)'), str_contains($script, 'deleteRows(rows, null)'),
        str_contains($script, "Alfa.alert(String(json.data.html || ''), { title: Joomla.Text._('COM_ALFA_COMBI_DELETE_REFUSED_TITLE'), html: true })"),
        str_contains($grid, "->useScript('com_alfa.dialogs')"),
        (bool) preg_match('/(?<![.\w])(confirm|alert|prompt)\(/', $script),
    ],
    [true, true, true, true, true, false]);

$after = $census();
$moved = [];

foreach ($before as $key => $count) {
    if (($after[$key] ?? null) !== $count && !BackgroundTables::owns(table: $key, prefix: $p)) {
        $moved[$key] = [$count, $after[$key] ?? null];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [T1] {$busy}\n";
}

check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);

echo "\nvariants owner: {$pass} passed, {$fail} failed, {$skipped} skipped\n";

exit($fail === 0 ? 0 : 1);
