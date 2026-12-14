<?php

/**
 * THE ITEMS LIST'S STOCK WINDOW CHANGES A PRODUCT'S VARIANTS' STOCK THROUGH THE STOCK LEDGER.
 *
 * A product with variants shows its Stock in the items list as the total of its variants', with how many variants hold
 * it, as a link that opens its stock window (StockWindow, view item, layout stock) in the shared action frame. The
 * window draws the product's own stock in the product form's stock field and, below it, each variant's stock cell as
 * the product form's variants grid draws it (layouts/combinations/quickstock.php). Its Save (item.applyStock) and its
 * Save & Close (item.saveStock) write through the item save, each changed figure converged to through the stock ledger
 * as the grid's save converges it.
 *
 *   [SW1] the list: a product with variants draws its Stock cell (inventory.stock) as a link into its stock window,
 *         with the total and how many variants hold it; without the right to change the product, text. A product
 *         without variants keeps the list's inline stock editor.
 *   [SW2] the window's cells are drawn by the grid's layout: the window's box posting under
 *         jform[combination_stock_cells] with the figure it drew as its baseline, where the product form's grid shows
 *         the variant's stock card opening its stock; a variant that does not track stock and one held at another
 *         location are drawn as the grid draws them, opening nothing, the window's heading saying where stock held at
 *         several locations is changed.
 *   [SW3] ★ Save converges a changed figure through the stock ledger: one adjustment of the difference, by the item
 *         save (catalog_edit); a figure posted back as drawn moves nothing; nothing else of the variants changes.
 *   [SW4] ★ the stock state guard: a save made on stock that moved since the window read it is refused whole.
 *   [SW5] ★ another user holding the product: the window is read only and its save is refused, nothing written.
 *   [SW6] the grid's checks: a figure that is not a number is refused, one for a variant held at several locations is
 *         refused, one for a variant that does not track stock is not applied and said.
 *   [SW7] past its bound the window lists the variants with their stock, read only, 100 at most, and says how many
 *         more.
 *   [SW8] after a Save the window carries the list's Stock and Available cells as the list draws them, and the one
 *         window script puts them in place of the list's, from the frame it opened only.
 *   [SW9] a shop with several enabled locations: each variant is edited at each location, the locations the window's
 *         columns, each figure posted under jform[combination_location_stock] with the figure it drew.
 *   [SW10] ★ one location of one variant changed: one adjustment there alone, by the writer the variant's Edit window
 *         uses; the figures posted back as drawn move nothing, the reserved quantities and the variants stay as they
 *         were. A product without variants is changed at each location in the same window, by the product form's
 *         writer, and the list opens its window in place of the inline editor.
 *   [SW11] ★ the stock state guard covers every location: a save made after the stock moved at any of them is refused.
 *   [SW12] ★ another user holding the product: read only, its save refused, nothing written.
 *   [SW13] ★ the bound is the cells, variants times locations (StockWindow::CELLS): one variant past it and the window
 *         lists them; a save posting more figures than the bound is refused before anything.
 *   [SW14] ★ the window's buttons do what they say: Save (Joomla's Apply) comes back to the window open, Save & Close
 *         asks it to close, in that order; a refused Save & Close, and one whose save says what it left undone, come
 *         back open, and a window shown read only has neither. What closes it: admin/list-windows-suite.php.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables); the sealed work ended clean: no row of the shop's
 *         changed and nothing was written outside this process's copies (InventoryFixtures::end()).
 *
 * SW2 to SW6 need exactly one enabled stock location (only then does the grid edit a variant's stock as one figure),
 * SW9 to SW13 two. The run sets both up in this process's copy of the locations table (harness ProcessSeam): for SW2
 * to SW6 every enabled location of the shop but one (its default when that is enabled) is disabled there, or one of
 * the run's own is made on a shop with none; for SW9 to SW13 the shop's are enabled there again, or a second of the
 * run's own is. A disabled location of the run's own holds a variant's second stock row for SW6. No shop row is
 * written, and [T1] proves it.
 *
 * Fixtures: products and variants (InventoryFixtures), their stock received through the inventory kernel, all written
 * in this process's copies, the work sealed (InventoryFixtures, ProcessSeam::seal()): a statement that would reach a
 * table no copy holds is refused and named; the locations above.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/inventory/stock-window-suite.php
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
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\ItemListCells;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockWindow;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\LocationPolicy;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SiteTemplate.php';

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

// The site's default template style, which the layouts draw with (harness SiteTemplate).
SiteTemplate::pin($app);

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
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n";
};

echo "The products list's stock window changes the variants' stock through the stock ledger\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection (BackgroundTables). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$before = $census();
$run = bin2hex(random_bytes(3));

// The locations, in this process's copy of the table: exactly one enabled for SW2 to SW6, the shop's default when it
// is enabled; the shop's other enabled ones disabled there until SW9, or, on a shop with only one, a second of the
// run's own kept disabled until then; a disabled one of the run's own for SW6.
ProcessSeam::engage($db, 'alfa_inventory_locations');
$location = static fn (string $title, int $state): int => ProcessSeam::insert('alfa_inventory_locations', [
    'title' => $title . ' ' . $run, 'location_type' => 'physical', 'capabilities' => 'storage,fulfillment', 'kind' => '',
    'is_default' => 0, 'state' => $state, 'ordering' => 0, 'created' => gmdate('Y-m-d H:i:s'),
]);
$shopEnabled = array_map('intval', LocationPolicy::enabledIds(db: $db));
$shopDefault = (int) $db->setQuery("SELECT id FROM `{$p}alfa_inventory_locations` WHERE is_default = 1 ORDER BY id", 0, 1)->loadResult();
$single = \in_array($shopDefault, $shopEnabled, true) ? $shopDefault : ($shopEnabled[0] ?? $location('SW one', 1));
$othersEnabled = array_values(array_diff($shopEnabled, [$single]));

if ($othersEnabled !== []) {
    ProcessSeam::update('alfa_inventory_locations', ['state' => 0], ['id' => $othersEnabled]);
}

$second = $othersEnabled === [] ? [$location('SW second', 0)] : $othersEnabled;
$off = $location('SW off', 0);
echo '  note enabled stock locations of the shop: ' . \count($shopEnabled) . '; SW2 to SW6 run on #' . $single . ' alone, SW9 to SW13 on it and #' . implode(', #', $second) . "\n";

$fx = new InventoryFixtures(db: $db, token: 'SW' . $run);
// What the sealed work's end finds outside this process's copies (InventoryFixtures::end()), said by [T1].
$endRefused = '';
$fx->begin();
// The run's own Super User, made by begin() in this process's copies now that the work is sealed.
$runSuperUser = $fx->operator();

$layouts = JPATH_ADMINISTRATOR . '/components/com_alfa/layouts';
$num = static fn ($value): float => round((float) $value, 4);
$physical = static fn (int $item, int $combination): float => $num($db->setQuery(
    "SELECT COALESCE(SUM(quantity), 0) FROM `{$p}alfa_inventory_stock` WHERE item_id = {$item} AND combination_id = {$combination}",
)->loadResult());
$lastMove = static fn (int $item): int => (int) $db->setQuery(
    "SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_inventory_movements` WHERE item_id = {$item}",
)->loadResult();
$movesAfter = static fn (int $item, int $after): array => array_map(
    static fn (object $m): array => [(int) $m->combination_id, $num($m->qty_change), (string) $m->movement_type, (string) $m->source_type],
    $db->setQuery(
        "SELECT combination_id, qty_change, movement_type, source_type FROM `{$p}alfa_inventory_movements`"
        . " WHERE item_id = {$item} AND id > {$after} ORDER BY id",
    )->loadObjectList() ?: [],
);
$movesAt = static fn (int $item, int $after): array => array_map(
    static fn (object $m): array => [(int) $m->combination_id, (int) $m->location_id, $num($m->qty_change), (string) $m->movement_type, (string) $m->source_type],
    $db->setQuery(
        "SELECT combination_id, location_id, qty_change, movement_type, source_type FROM `{$p}alfa_inventory_movements`"
        . " WHERE item_id = {$item} AND id > {$after} ORDER BY id",
    )->loadObjectList() ?: [],
);
$atLocation = static fn (int $item, int $combination, int $location): float => $num($db->setQuery(
    "SELECT COALESCE(SUM(quantity), 0) FROM `{$p}alfa_inventory_stock` WHERE item_id = {$item} AND combination_id = {$combination} AND location_id = {$location}",
)->loadResult());
$reservedOf = static fn (int $item): array => array_map($num, $db->setQuery(
    "SELECT reserved_quantity FROM `{$p}alfa_inventory_stock` WHERE item_id = {$item} ORDER BY id",
)->loadColumn() ?: []);
$variantRows = static fn (int $item): array => $db->setQuery(
    "SELECT id, sku, state, default_on, ordering, manage_stock FROM `{$p}alfa_item_combinations` WHERE item_id = {$item} ORDER BY id",
)->loadAssocList() ?: [];

try {
    $super = $runSuperUser;
    $check('fixture: a Super User acts', $super > 0, true);
    $app->loadIdentity(new User($super));

    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $check('fixture: exactly one enabled stock location for SW2 to SW6', LocationPolicy::enabledIds(db: $db), [$single]);

    /**
     * The window's Save & Close, or its Save (applyStock), as its toolbar posts it: the task of the real controller,
     * with the form's token.
     */
    $saveStock = static function (int $itemId, array $jform, string $state, string $task = 'saveStock') use ($app, $factory): array {
        $input = $app->getInput();
        $input->post->set('jform', $jform);
        $input->post->set('stock_state', $state);
        $input->post->set(Session::getFormToken(), '1');
        $input->set('id', $itemId);
        $input->set('stock_state', $state);
        $app->getMessageQueue(true);

        $controller = $factory->createController('Item', 'Administrator', [], $app, $input);
        $controller->{$task}();
        $read = static fn (string $name) => (new \ReflectionProperty($controller, $name))->getValue($controller);

        return [
            'saved' => str_contains((string) $read('redirect'), 'saved=1'),
            'closes' => str_contains((string) $read('redirect'), 'close=1'),
            'message' => (string) $read('message'),
            'queue' => array_map(static fn (array $m): string => (string) $m['message'], $app->getMessageQueue(true)),
        ];
    };

    /** The toolbar of the window as its view draws it: each Save's task and its word, in their order, none when read only. */
    $saveButtons = static function (object $window, string $property, string $method) use ($app, $factory): array {
        $document = new HtmlDocument();
        $view = $factory->createView('Item', 'Administrator', 'Html');
        $view->setDocument($document);
        $view->setCurrentUser($app->getIdentity());
        $view->{$property} = $window;
        (new \ReflectionMethod($view, $method))->invoke($view);
        $buttons = [];

        foreach ($document->getToolbar()->getItems() as $button) {
            $task = (string) $button->getTask();

            if ($task !== '') {
                $buttons[] = [$task, (string) $button->getText()];
            }
        }

        return $buttons;
    };

    /** A variant's cell as the window draws it, or as the product form's grid draws it. */
    $cell = static function (StockWindow $window, object $combination, bool $grid) use ($layouts): string {
        return (new FileLayout('combinations.quickstock', $layouts))->render([
            'combination'        => $combination,
            'itemTracking'       => $window->tracking,
            'unitStock'          => $window->stockByCombination[(int) $combination->id] ?? [],
            'enabledLocationIds' => $window->enabledLocationIds,
            'locationTitles'     => $window->locationTitles,
            'base'               => ($grid ? 'jform[combinations][' : 'jform[combination_stock_cells][') . (int) $combination->id . ']',
            'openEdit'           => $grid,
        ]);
    };
    $byId = static fn (StockWindow $window): array => array_column(array_map(static fn (object $c): array => [(int) $c->id, $c], $window->combinations), 1, 0);
    $inputValue = static fn (string $html, string $name): ?string => preg_match('~name="' . preg_quote(htmlspecialchars($name, ENT_QUOTES, 'UTF-8'), '~') . '"\s+value="([^"]*)"~', $html, $found) ? $found[1] : null;

    // A product with three variants: two tracked (10 and 4 on hand at the one location), one not tracked.
    $item = $fx->item(columns: []);
    $vA = $fx->combination(itemId: $item, columns: ['default_on' => 1]);
    $vB = $fx->combination(itemId: $item, columns: []);
    $vU = $fx->combination(itemId: $item, columns: ['manage_stock' => 0]);

    // A product whose variant is held at the enabled location and at a disabled one.
    $locked = $fx->item(columns: []);
    $vL = $fx->combination(itemId: $locked, columns: ['default_on' => 1]);

    $fx->receive(itemId: $item, combinationId: $vA, quantity: 10.0, locationId: $single);
    $fx->receive(itemId: $item, combinationId: $vB, quantity: 4.0, locationId: $single);
    $fx->receive(itemId: $locked, combinationId: $vL, quantity: 5.0, locationId: $single);
    $fx->rawStockRow(itemId: $locked, combinationId: $vL, locationId: $off, quantity: 2.0);

    // [SW2] the cells.
    $window = StockWindow::open(itemId: $item, userId: $super);
    $variants = $byId($window);
    $windowA = $cell($window, $variants[$vA], false);
    $gridA = $cell($window, $variants[$vA], true);
    $windowU = $cell($window, $variants[$vU], false);
    $lockedWindow = StockWindow::open(itemId: $locked, userId: $super);
    $windowL = $cell($lockedWindow, $byId($lockedWindow)[$vL], false);

    $check('[SW2] the window of three variants draws the grid\'s cells, editable, with the stock read in its state',
        [$window->variants, $window->variantCount, $window->editable(), preg_match('/^[0-9a-f]{32}$/', $window->stockState) === 1],
        [StockWindow::VARIANTS_GRID, 3, true, true]);
    $check('[SW2] ★ a variant\'s cell posts its figure under jform[combination_stock_cells], with the figure it drew as its baseline',
        [$inputValue($windowA, "jform[combination_stock_cells][{$vA}][stock]"), (bool) preg_match('~type="hidden" name="jform\[combination_stock_cells\]\[' . $vA . '\]\[stock_baseline\]"\s+value="10"~', $windowA)],
        ['10', true]);
    $check('[SW2] ★ the product form\'s grid draws the same variant as its stock card, opening its stock at the one location',
        [str_contains($gridA, 'class="stock-card is-single"'), str_contains($gridA, '<input'), str_contains($gridA, 'data-open-location="' . $single . '"')],
        [true, false, true]);
    $check('[SW2] a variant that does not track stock, and one held at another location, are drawn as in the grid and open nothing',
        [
            str_contains($windowU, Text::_('COM_ALFA_COMBI_STOCK_NOT_TRACKED')), str_contains($windowU, 'data-open-edit'),
            str_contains($windowL, 'class="stock-card is-single"'), str_contains($windowL, 'data-open-edit'), str_contains($windowL, '<input'),
            str_contains((string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/item/stock_variants.php'), "Text::_('COM_ALFA_STOCK_WINDOW_CELL_LOCKED_DESC')"),
        ],
        [true, false, true, false, false, true]);

    // [SW3] Save: A from 10 to 12, B posted back as drawn.
    $rowsBefore = $variantRows($item);
    $mark = $lastMove($item);
    $saved = $saveStock($item, ['combination_stock_cells' => [
        $vA => ['stock' => '12', 'stock_baseline' => '10'],
        $vB => ['stock' => '4', 'stock_baseline' => '4'],
    ]], $window->stockState);
    $check('[SW3] the save is done', [$saved['saved'], $saved['message']], [true, Text::_('COM_ALFA_STOCK_WINDOW_SAVED')]);
    $check('[SW3] ★ one adjustment of +2 on A, by the item save; B, posted back as drawn, moves nothing',
        $movesAfter($item, $mark), [[$vA, 2.0, 'adjust', 'catalog_edit']]);
    $check('[SW3] ★ the stock records hold the figures: A 12, B 4', [$physical($item, $vA), $physical($item, $vB)], [12.0, 4.0]);
    $check('[SW3] nothing else of the variants changes (SKU, status, default, order, tracking)', $variantRows($item), $rowsBefore);

    // [SW4] the guard: three units sell while the window is open.
    $window = StockWindow::open(itemId: $item, userId: $super);
    $fx->adjust(itemId: $item, combinationId: $vA, quantityDelta: -3.0, locationId: $single);
    $mark = $lastMove($item);
    $stale = $saveStock($item, ['combination_stock_cells' => [$vA => ['stock' => '20', 'stock_baseline' => '12']]], $window->stockState);
    $check('[SW4] ★ a save made on stock that moved since the window read it is refused whole, with the window\'s sentence',
        [$stale['saved'], $stale['message']], [false, Text::_('COM_ALFA_STOCK_WINDOW_CHANGED')]);
    $check('[SW4] ★ nothing moved: the sale stands, A holds 9', [$movesAfter($item, $mark), $physical($item, $vA)], [[], 9.0]);

    // [SW6] the grid's checks.
    $window = StockWindow::open(itemId: $item, userId: $super);
    $mark = $lastMove($item);
    $notNumber = $saveStock($item, ['combination_stock_cells' => [$vB => ['stock' => 'abc', 'stock_baseline' => '4']]], $window->stockState);
    $check('[SW6] a figure that is not a number is refused, nothing moved',
        [$notNumber['saved'], \in_array(Text::_('COM_ALFA_INLINE_STOCK_INVALID'), $notNumber['queue'], true), $movesAfter($item, $mark)],
        [false, true, []]);
    $lockedWindow = StockWindow::open(itemId: $locked, userId: $super);
    $lockedMark = $lastMove($locked);
    $ambiguous = $saveStock($locked, ['combination_stock_cells' => [$vL => ['stock' => '9', 'stock_baseline' => '5']]], $lockedWindow->stockState);
    $check('[SW6] a figure for a variant held at several locations is refused, nothing moved',
        [$ambiguous['saved'], \in_array(Text::sprintf('COM_ALFA_ITEM_STOCK_PLAIN_AMBIGUOUS', 2), $ambiguous['queue'], true), $movesAfter($locked, $lockedMark)],
        [false, true, []]);
    $untracked = $saveStock($item, ['combination_stock_cells' => [$vU => ['stock' => '3', 'stock_baseline' => '0']]], $window->stockState);
    $check('[SW6] a figure for a variant that does not track stock is not applied, and the save says so naming it',
        [$untracked['saved'], $movesAfter($item, $mark), \count(array_filter($untracked['queue'], static fn (string $m): bool => str_contains($m, '#' . $vU))) > 0],
        [true, [], true]);

    // [SW5] another user holds the product.
    $other = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}users`")->loadResult();
    $db->setQuery("UPDATE `{$p}alfa_items` SET checked_out = {$other}, checked_out_time = UTC_TIMESTAMP() WHERE id = {$item}")->execute();
    $held = StockWindow::open(itemId: $item, userId: $super);
    $mark = $lastMove($item);
    $refused = $saveStock($item, ['combination_stock_cells' => [$vA => ['stock' => '1', 'stock_baseline' => '9']]], $held->stockState);
    $check('[SW5] ★ the window says who holds the product and is read only', [$held->heldBy, $held->editable()], [$other, false]);
    $check('[SW5] ★ its save is refused with the list\'s locked sentence, nothing moved',
        [$refused['saved'], $refused['message'], $movesAfter($item, $mark), $physical($item, $vA)],
        [false, Text::_('COM_ALFA_INLINE_LOCKED'), [], 9.0]);

    // [SW14] the buttons: the window as another user's hold leaves it, then free again; a Save of A's figure as it
    // stands.
    $heldButtons = $saveButtons($held, 'stockWindow', 'addStockWindowToolbar');
    $db->setQuery("UPDATE `{$p}alfa_items` SET checked_out = NULL, checked_out_time = NULL WHERE id = {$item}")->execute();
    $free = StockWindow::open(itemId: $item, userId: $super);
    $applied = $saveStock($item, ['combination_stock_cells' => [$vA => ['stock' => '9', 'stock_baseline' => '9']]], $free->stockState, 'applyStock');
    $db->setQuery("UPDATE `{$p}alfa_items` SET checked_out = {$other}, checked_out_time = UTC_TIMESTAMP() WHERE id = {$item}")->execute();
    $check('[SW14] ★ the buttons: Save, then Save & Close; a window shown read only has neither',
        [$saveButtons($free, 'stockWindow', 'addStockWindowToolbar'), $heldButtons],
        [[['item.applyStock', 'JTOOLBAR_APPLY'], ['item.saveStock', 'JTOOLBAR_SAVE']], []]);
    $check('[SW14] ★ Save comes back to the window open, Save & Close asks it to close',
        [[$applied['saved'], $applied['closes']], [$saved['saved'], $saved['closes']]], [[true, false], [true, true]]);
    $check('[SW14] ★ a refused Save & Close comes back open, and so does one whose save says what it left undone',
        [[$stale['saved'], $stale['closes']], [$refused['saved'], $refused['closes']], [$untracked['saved'], $untracked['closes']]],
        [[false, false], [false, false], [true, false]]);

    // [SW1] the list's Stock cell of the product with variants, from its row as stored now.
    $listed = ItemListCells::stock(itemId: $item, canEdit: true);
    $plain = ItemListCells::stock(itemId: $item, canEdit: false);
    $total = InventoryAvailabilityService::formatQuantity(value: (float) $db->setQuery("SELECT stock FROM `{$p}alfa_items` WHERE id = {$item}")->loadResult());
    $check('[SW1] ★ the Stock cell of a product with variants is the list\'s refreshed cell, a link into its stock window in the frame',
        [
            str_contains($listed, 'data-inline-cell="stock" data-id="' . $item . '"'),
            str_contains($listed, 'layout=stock&amp;id=' . $item . '"') && str_contains($listed, 'data-action-frame-link'),
            str_contains($listed, 'data-frame-title="' . htmlspecialchars(Text::sprintf('COM_ALFA_STOCK_WINDOW_TITLE', \Alfa\Component\Alfa\Administrator\Model\ItemModel::nameForStaff(itemId: $item)), ENT_QUOTES, 'UTF-8') . '"'),
        ],
        [true, true, true]);
    $check('[SW1] it shows the total of the variants\' stock and how many variants hold it',
        [str_contains($listed, '>' . htmlspecialchars($total, ENT_QUOTES, 'UTF-8') . '</a>'), str_contains($listed, htmlspecialchars(Text::plural('COM_ALFA_ITEMS_STOCK_IN_VARIANTS', 3), ENT_QUOTES, 'UTF-8'))],
        [true, true]);
    $check('[SW1] without the right to change the product: text, no link', [str_contains($plain, '<a '), str_contains($plain, 'data-inline-cell="stock"')], [false, true]);

    // [SW7] past the grid's bound: 101 variants, the first one tracked with 3 on hand.
    $many = $fx->item(columns: []);
    $first = 0;

    for ($n = 1; $n <= StockWindow::LISTED_VARIANTS + 1; $n++) {
        $id = $fx->combination(itemId: $many, columns: ['default_on' => $n === 1 ? 1 : 0, 'manage_stock' => $n === 1 ? null : 0, 'ordering' => $n]);
        $first = $first ?: $id;
    }

    $fx->receive(itemId: $many, combinationId: $first, quantity: 3.0, locationId: $single);

    $listWindow = StockWindow::open(itemId: $many, userId: $super);
    $check('[SW7] the bounds: 100 cells edited (variants times locations), 100 variants listed past them', [StockWindow::CELLS, StockWindow::LISTED_VARIANTS], [100, 100]);
    $check('[SW7] ★ 101 variants: listed, the first 100, how many there are',
        [$listWindow->variants, \count($listWindow->combinations), $listWindow->variantCount],
        [StockWindow::VARIANTS_LIST, StockWindow::LISTED_VARIANTS, StockWindow::LISTED_VARIANTS + 1]);
    $check('[SW7] each listed with its stock on hand, or as not tracking it',
        [$listWindow->onHand($byId($listWindow)[$first]), $listWindow->onHand($listWindow->combinations[\count($listWindow->combinations) - 1])],
        ['3', '']);

    // [SW9] to [SW13] a shop with several enabled locations: the shop's own enabled again in the copy, or a second of
    // this run's beside its one.
    ProcessSeam::update('alfa_inventory_locations', ['state' => 1], ['id' => $second]);
    $locationsNow = array_map('intval', LocationPolicy::enabledIds(db: $db));
    $check('fixture: SW9 to SW13 have two enabled stock locations or more', [\count($locationsNow) >= 2, \in_array($single, $locationsNow, true)], [true, true]);

    [$locA, $locB] = [(int) $locationsNow[0], (int) $locationsNow[1]];
    $multi = $fx->item(columns: []);
    $mA = $fx->combination(itemId: $multi, columns: ['default_on' => 1]);
    $mB = $fx->combination(itemId: $multi, columns: []);
    $fx->receive(itemId: $multi, combinationId: $mA, quantity: 5.0, locationId: $locA);
    $fx->receive(itemId: $multi, combinationId: $mA, quantity: 3.0, locationId: $locB);
    $fx->receive(itemId: $multi, combinationId: $mB, quantity: 2.0, locationId: $locA);

    // [SW9] the window and a cell.
    $multiWindow = StockWindow::open(itemId: $multi, userId: $super);
    $columns = array_column($multiWindow->locations, 'id');
    $cellA = (new FileLayout('combinations.locationstock', $layouts))->render([
        'locationId' => $locA,
        'enabled'    => true,
        'figures'    => $multiWindow->stockByCombination[$mA][$locA] ?? null,
        'base'       => 'jform[combination_location_stock][' . $mA . ']',
        'label'      => 'A',
    ]);
    $check('[SW9] ★ each variant is edited at each location: the enabled locations are the window\'s columns, its cells bounded over them',
        [$multiWindow->perLocation, \in_array($locA, $columns, true) && \in_array($locB, $columns, true), $multiWindow->variants, $multiWindow->editableVariants],
        [true, true, StockWindow::VARIANTS_GRID, intdiv(StockWindow::CELLS, \count($multiWindow->locations))]);
    $check('[SW9] a variant\'s figure at a location posts under jform[combination_location_stock] with the figure it drew',
        [$inputValue($cellA, "jform[combination_location_stock][{$mA}][stock][{$locA}]"), (bool) preg_match('~type="hidden" name="jform\[combination_location_stock\]\[' . $mA . '\]\[stock_baseline\]\[' . $locA . '\]" value="5"~', $cellA)],
        ['5', true]);

    // [SW10] A at the first location from 5 to 8; every other figure posted back as drawn.
    $rowsBefore = $variantRows($multi);
    $reservedBefore = $reservedOf($multi);
    $mark = $lastMove($multi);
    $done = $saveStock($multi, ['combination_location_stock' => [
        $mA => ['stock' => [$locA => '8', $locB => '3'], 'stock_baseline' => [$locA => '5', $locB => '3']],
        $mB => ['stock' => [$locA => '2', $locB => '0'], 'stock_baseline' => [$locA => '2', $locB => '0']],
    ]], $multiWindow->stockState);
    $check('[SW10] the save is done', [$done['saved'], $done['message']], [true, Text::_('COM_ALFA_STOCK_WINDOW_SAVED')]);
    $check('[SW10] ★ one adjustment of +3 for A at that location alone (catalog_edit); the figures posted back as drawn move nothing',
        $movesAt($multi, $mark), [[$mA, $locA, 3.0, 'adjust', 'catalog_edit']]);
    $check('[SW10] ★ the records hold the figures; the reserved quantities and the variants are as they were',
        [$atLocation($multi, $mA, $locA), $atLocation($multi, $mA, $locB), $atLocation($multi, $mB, $locA), $reservedOf($multi), $variantRows($multi)],
        [8.0, 3.0, 2.0, $reservedBefore, $rowsBefore]);

    // A product without variants, 4 and 1 at the two locations: its stock at each, in the same window.
    $simple = $fx->item(columns: []);
    $fx->receive(itemId: $simple, combinationId: null, quantity: 4.0, locationId: $locA);
    $fx->receive(itemId: $simple, combinationId: null, quantity: 1.0, locationId: $locB);
    $simpleWindow = StockWindow::open(itemId: $simple, userId: $super);
    $mark = $lastMove($simple);
    $simpleSaved = $saveStock($simple, [
        'inventory_stock' => [$locA => '7', $locB => '1'],
        'inventory_stock_baseline' => [$locA => '4', $locB => '1'],
    ], $simpleWindow->stockState);
    $simpleCell = ItemListCells::stock(itemId: $simple, canEdit: true);
    $check('[SW10] ★ a product without variants is changed at each location in the same window, by the product form\'s writer',
        [$simpleWindow->variants, $simpleWindow->perLocation, $simpleSaved['saved'], $movesAt($simple, $mark), $atLocation($simple, 0, $locA)],
        [StockWindow::VARIANTS_NONE, true, true, [[0, $locA, 3.0, 'adjust', 'catalog_edit']], 7.0]);
    $check('[SW10] the list\'s cell of such a product opens its window, with no count of variants',
        [str_contains($simpleCell, 'layout=stock&amp;id=' . $simple . '"'), str_contains($simpleCell, htmlspecialchars(Text::_('COM_ALFA_ITEMS_STOCK_PER_LOCATION_HINT'), ENT_QUOTES, 'UTF-8')), str_contains($simpleCell, '<small')],
        [true, true, false]);

    // [SW11] the guard: B sells one at the first location while the window is open; the save changes A at the second.
    $multiWindow = StockWindow::open(itemId: $multi, userId: $super);
    $fx->adjust(itemId: $multi, combinationId: $mB, quantityDelta: -1.0, locationId: $locA);
    $mark = $lastMove($multi);
    $stale = $saveStock($multi, ['combination_location_stock' => [
        $mA => ['stock' => [$locB => '9'], 'stock_baseline' => [$locB => '3']],
    ]], $multiWindow->stockState);
    $check('[SW11] ★ a save made after the stock moved at another location is refused whole, nothing moved',
        [$stale['saved'], $stale['message'], $movesAt($multi, $mark), $atLocation($multi, $mA, $locB)],
        [false, Text::_('COM_ALFA_STOCK_WINDOW_CHANGED'), [], 3.0]);

    // [SW13] the bound: as many variants as the cells allow over these locations are edited; one more are listed.
    $cap = intdiv(StockWindow::CELLS, \count($multiWindow->locations));
    $atBound = $fx->item(columns: []);
    $pastBound = $fx->item(columns: []);

    for ($n = 1; $n <= $cap + 1; $n++) {
        if ($n <= $cap) {
            $fx->combination(itemId: $atBound, columns: ['default_on' => $n === 1 ? 1 : 0, 'ordering' => $n]);
        }

        $fx->combination(itemId: $pastBound, columns: ['default_on' => $n === 1 ? 1 : 0, 'ordering' => $n]);
    }

    $tooMany = [];

    for ($n = 1; $n <= StockWindow::CELLS + 1; $n++) {
        $tooMany[$mA + $n] = ['stock' => [$locA => '1'], 'stock_baseline' => [$locA => '0']];
    }

    $mark = $lastMove($multi);
    $overflow = $saveStock($multi, ['combination_location_stock' => $tooMany], StockWindow::open(itemId: $multi, userId: $super)->stockState);
    $check('[SW13] ★ the cells over the locations bound the variants edited: at the bound edited, one past it listed',
        [StockWindow::open(itemId: $atBound, userId: $super)->variants, StockWindow::open(itemId: $pastBound, userId: $super)->variants],
        [StockWindow::VARIANTS_GRID, StockWindow::VARIANTS_LIST]);
    $check('[SW13] ★ a save posting more figures than the bound is refused before anything',
        [$overflow['saved'], $overflow['message'], $movesAt($multi, $mark)],
        [false, Text::sprintf('COM_ALFA_STOCK_WINDOW_TOO_MANY', StockWindow::CELLS), []]);

    // [SW12] another user holds the product.
    $other = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}users`")->loadResult();
    $db->setQuery("UPDATE `{$p}alfa_items` SET checked_out = {$other}, checked_out_time = UTC_TIMESTAMP() WHERE id = {$multi}")->execute();
    $heldWindow = StockWindow::open(itemId: $multi, userId: $super);
    $mark = $lastMove($multi);
    $heldSave = $saveStock($multi, ['combination_location_stock' => [
        $mA => ['stock' => [$locA => '1'], 'stock_baseline' => [$locA => '8']],
    ]], $heldWindow->stockState);
    $check('[SW12] ★ held by another user: the window is read only and its save is refused, nothing moved',
        [$heldWindow->heldBy, $heldWindow->editable(), $heldSave['saved'], $heldSave['message'], $movesAt($multi, $mark), $atLocation($multi, $mA, $locA)],
        [$other, false, false, Text::_('COM_ALFA_INLINE_LOCKED'), [], 8.0]);
} catch (\Throwable $e) {
    $check('the fixtures and the readings', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(), 'readings');
} finally {
    $app->getMessageQueue(true);
    $app->loadIdentity(new User(0));

    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $endRefused = $e->getMessage();
    }
}

$check('[T1] the sealed work ended clean: no row of the shop\'s changed and nothing was written outside this process\'s copies', $endRefused, '');

// [SW1] [SW2] [SW8] the sources.
$listTemplate = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/items/default.php');
$gridTemplate = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/item/edit_combinations.php');
$windowVariants = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/item/stock_variants.php');
$windowPage = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/item/stock.php');
$view = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/View/Item/HtmlView.php');
$controller = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Controller/ItemController.php');
$script = SourceFile::read(JPATH_ROOT . '/media/com_alfa/js/admin/item-window.js');
$check('[SW1] the list draws a product with variants by the Stock cell layout and the window\'s address, and keeps the inline stock editor for one without',
    [
        str_contains($listTemplate, "LayoutHelper::render('inventory.stock'"),
        str_contains($listTemplate, 'view=item&layout=stock&id='),
        (bool) preg_match("~'element'\s*=>\s*'stock'~", $listTemplate),
        str_contains($listTemplate, "->useScript('com_alfa.admin.item-window')"),
    ],
    [true, true, true, true]);
$check('[SW9] the window draws a variant\'s figure at each location by its layout, posting under jform[combination_location_stock]; the list opens the window for a product without variants on such a shop',
    [
        str_contains($windowVariants, "'combinations.locationstock'"),
        str_contains($windowVariants, "'jform[combination_location_stock][' . \$combinationId . ']'"),
        str_contains($listTemplate, '$this->stockPerLocation && !empty($item->stock_inline_editable)'),
        str_contains($controller, 'ItemFieldsAdminHelper::locationStockFigures(cells: $data[\'combination_location_stock\']) > StockWindow::CELLS'),
    ],
    [true, true, true, true]);
$check('[SW2] the product form\'s grid and the window draw the stock cell with the one layout; the window posts under jform[combination_stock_cells]',
    [
        str_contains($gridTemplate, "'combinations.quickstock'"),
        str_contains($windowVariants, "'combinations.quickstock'"),
        str_contains($windowVariants, "'jform[combination_stock_cells][' . \$combinationId . ']'"),
        str_contains($windowPage, '<input type="hidden" name="stock_state"'),
    ],
    [true, true, true, true]);
$saveStockSource = (string) strstr((string) strstr($controller, 'private function persistStock(bool $close): void'), '    /**', true);
$check('[SW5] the save asks the form\'s token, the right to change the product and that no other user holds it, then writes through the item save with the state read',
    [
        str_contains($saveStockSource, '$this->checkToken();'),
        str_contains($saveStockSource, "AlfaHelper::can(section: 'items', action: 'edit'"),
        str_contains($saveStockSource, '$this->assertRecordUnlocked(id: $itemId, table: self::INLINE_TABLE);'),
        str_contains($saveStockSource, 'ItemWriteService::change(id: $itemId)'),
        str_contains($saveStockSource, '$write->expectStockState(state: $state);'),
    ],
    [true, true, true, true, true]);
$check('[SW8] back from a save the window carries the list\'s Stock and Available cells, drawn by the list\'s own helper; the inline stock edit refreshes by the same',
    [
        str_contains($view, 'ItemListCells::stock('), str_contains($view, 'ItemListCells::availability('),
        str_contains($windowPage, '<template data-item-window-cell="'),
        str_contains($controller, "\$refresh = ['availability' => ItemListCells::availability(itemId: \$id)];"),
    ],
    [true, true, true, true]);
$check('[SW8] the one window script sends the cells, and the list takes them only from the frame it opened',
    [
        str_contains($script, "'template[data-item-window-cell]'"),
        str_contains($script, "'alfa:item-cells'"),
        str_contains($script, 'event.source !== frame.contentWindow'),
    ],
    [true, true, true]);

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no shop row changed: the locations the arms needed lived in this process only', ProcessSeam::untouched(), []);

echo "\nstock window: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
