<?php

/**
 * A PRICE ROW'S PERIOD IS TYPED IN THE OPERATOR'S TIME ZONE AND STORED AS UTC, AND A FORM SAVED UNCHANGED MOVES NOTHING.
 *
 * The item screen's price rows carry two calendar fields, Active from and Active until, inside one posted field
 * (jform[prices]) that Joomla does not filter row by row. The dates arrive as typed, in the operator's time zone;
 * the controller turns them into the stored UTC values (PriceRowDates::stored()) before the model writes them, and
 * the editor shows a stored value back in the operator's zone. The defect this pins against: the typed local time
 * was stored as if it were UTC, so every save shifted a row's period by the zone's offset.
 *
 * The fields follow the operator's language: each language's DATE_FORMAT_CALENDAR_DATETIME decides the order the
 * date is shown and typed in, and DATE_FORMAT_FILTER_DATETIME how it is read back. Every arm runs twice, as an
 * operator in English (2026-12-01 10:00:00) and as one in Greek (01-12-2026 10:00:00), both in Europe/Athens.
 *
 *   [PD1] ★ PriceRowDates::stored(): a date typed by an operator in Europe/Athens, in the operator's language's
 *         order, is stored as the UTC moment; an empty date stays null.
 *   [PD2] ★ a NEW product saved through the real ItemModel after the item controller's own pre-save hook stores
 *         the UTC values of the two typed dates.
 *   [PD3] the editor shows the stored row's dates as they were typed, in the operator's zone and date order.
 *   [PD4] ★ the form posted again unchanged, with the values the editor showed, stores the identical UTC values.
 *   [PR1] ★ a price row whose period ends at or before its start is refused, named by its row (the one judgement
 *         the item save, the variant window and the REST API share); an open or ordered period is not.
 *   [PR2] ★ a discount whose period ends before it starts is refused by its table, with its own sentence.
 *   [PR3] ★ a tax whose period ends before it starts is refused by its table, with its own sentence.
 *   [PR4] ★ the item screen's save of such a row is refused with the sentence and writes no product.
 *   [SA1] ★ a custom discount on the price that is above the price is refused, named by its row; one equal to the
 *         price, a pinned final price and an adjust row are not.
 *   [SA2] the editor draws the sale on one line, the cycle button and the amount typed in, and shows the share the
 *         sale takes off the price as the figure after it; the percent input (shown while the percent is typed)
 *         holds the same share, its name and the figure's tip name that price, and the figure warns above half; the
 *         figures shown as text in the shop's number format (the default currency's separators), the input with a dot.
 *   [SA3] prices.js keeps that percent and the figure live from the row's own figures, and prices.css shows only the
 *         input typed in.
 *   [PF1] ★ a price comes down to zero, never below: a price or a sale below zero (a sale 150% off) is refused,
 *         named by its row; a price of 0 and a sale of 0 are not.
 *   [PF2] ★ a variant's price row that takes more than 100% off, more than the product's lowest price off, or writes
 *         its amount below zero is refused, named by its row; 100% off, the lowest price off and an increase are not;
 *         with no lowest price known no amount is judged.
 *   [PF3] ★ the product's lowest price is its own price rows' lowest, a row's sale where it has one, before tax and
 *         with the product's tax; none without rows.
 *   [PF4] ★ the variants grid's price cell is judged the same way, named by its variant; an option's price change too.
 *   [PF5] ★ a cart rule that takes more than 100% off, or a value below zero, is refused by its table; 100% and an
 *         amount are not.
 *   [PF6] the editor says under a sale more than 100% off that a sale can take the whole price, never more, and the
 *         percent input stops at 100; prices.js keeps the sentence live.
 *   [PF7] ★ a decrease on the final price is judged against the product's final price, with the tax it takes where its
 *         form shows its final price: an amount between the net and the final price is taken, one above the final
 *         refused naming it, in a variant's price row, the variants grid and an option.
 *   [PF8] ★ the variants grid is judged against the product's prices as the same save leaves them: the rows it writes
 *         (raised, lowered, one switched off), and the item save hands them over; an option's check reads the rows
 *         the save wrote before it.
 *   [API] ★ the item form loaded for the REST API keeps Joomla's Date parsing on its publish dates: an ISO UTC
 *         value with seconds, T and Z is stored unchanged, an offset is that moment, text without an offset is read
 *         in the API user's zone, as before; the item screen's own form keeps the operator's language order.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables); no row of the shop's changed, and
 *         the work reached no table this process holds no copy of (ProcessSeam::untouched()).
 *
 * Fixtures: one unpublished product of this run's own per language, in this process's own copies of every table its
 * save writes (harness ProcessSeam), in a published category of the run's own (harness OwnCatalogue). The PF arms price
 * by a tax of the run's own alone: the tax tables are copies too (harness HeldRules), with the price contexts and the
 * index the shop derives from them, and the shop's own taxes are switched off in the copy; no tax of the shop's is
 * written. The work is sealed: a statement that would write or lock a table of the shop's is refused before it runs, so
 * no shop table is written, not even for a moment. The Greek arms need Joomla's el-GR administrator language pack
 * installed, known by its metadata (the component's own Greek files alone are not the pack); on a site without it they
 * are skipped, with the reason.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/pricing/price-row-dates-suite.php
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

use Alfa\Component\Alfa\Administrator\Field\AlfapricesField;
use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Model\ItemModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemOptionService;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PriceRowDates;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceFloor;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldRules.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnCatalogue.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SiteTemplate.php';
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
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

// The editor is rendered the way the item screen renders it; a suite runs from the site docroot, so an installed
// template is pinned.
$app->loadDocument();
// The site's default template style, which the layouts draw with (harness SiteTemplate).
SiteTemplate::pin($app);

$app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;
$skipped = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got), "\n    want ", json_encode($want), "\n";
};

/** Arms this site cannot run, and why: what the site lacks, never a fault of the product. */
function skip(string $why): void
{
    global $skipped;

    $skipped++;
    echo "  SKIP {$why}\n";
}

echo "A price row's period is stored as UTC from the operator's time zone\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

/** The value attribute of the first rendered row's calendar input for a column. */
$shownDate = static function (string $html, string $column): ?string {
    $rowsHtml = (string) strstr($html, '<template data-price-template>', true);

    if (!preg_match('~<input[^>]*\sname="jform\[prices\]\[0\]\[' . $column . '\]"[^>]*>~', $rowsHtml, $tag)) {
        return null;
    }

    return preg_match('~\svalue="([^"]*)"~', $tag[0], $found) ? html_entity_decode($found[1], ENT_QUOTES, 'UTF-8') : null;
};

$before = $census();

// The run's own category, made in the copies below.
$category = 0;
$utcUp = '2026-12-01 08:00:00';
$utcDown = '2026-12-31 16:00:00';

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$model = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
$controller = $factory->createController('Item', 'Administrator', [], $app, $app->getInput());
$hook = new \ReflectionMethod($controller, 'preSaveHook');

/** The item screen's save: the posted data validated, passed through the controller's hook and saved. */
$saveAsTheScreenDoes = static function (array $data) use ($app, $model, $controller, $hook): int {
    $app->getInput()->post->set('jform', $data);
    $form = $model->getForm($data, false);
    $valid = $form ? $model->validate($form, $data) : false;

    if ($valid === false) {
        throw new \RuntimeException('validate refused: ' . implode(' ', array_map('strval', $model->getErrors())));
    }

    $valid = $hook->invoke($controller, $model, $valid);

    if (!$model->save($valid)) {
        throw new \RuntimeException('save refused: ' . $model->getError());
    }

    return (int) $model->getState('item.id');
};

/** The item screen's post for a new product with one price row. */
$postOf = static function (string $run, array $row) use (&$category): array {
    return [
        'id' => 0, 'state' => 0,
        'name_en_gb' => 'PD disposable ' . $run, 'name_el_gr' => 'PD disposable ' . $run,
        'alias_en_gb' => 'pd-disposable-' . strtolower($run), 'alias_el_gr' => 'pd-disposable-el-' . strtolower($run),
        'id_category_default' => $category, 'categories' => [$category],
        'prices' => [$row],
    ];
};
$rowOf = static fn (string $up, string $down): array => ['id' => 0, 'value' => '100.00000000', 'override_value' => '', 'override_type' => 'start',
    'price_status' => '1', 'country_id' => 0, 'usergroup_id' => 0, 'user_id' => 0, 'currency_id' => 0, 'quantity_start' => '', 'quantity_end' => '',
    'publish_up' => $up, 'publish_down' => $down];

// The same moments as each operator types them, in the order of the operator's language.
$languages = [
    'en-GB' => ['filter' => 'Y-m-d H:i:s', 'up' => '2026-12-01 10:00:00', 'down' => '2026-12-31 18:00:00'],
    'el-GR' => ['filter' => 'd-m-Y H:i:s', 'up' => '01-12-2026 10:00:00', 'down' => '31-12-2026 18:00:00'],
];

// Every table the products' saves write, this process's copies from here (HeldCatalogue), and the tax tables the PF
// arms write the run's tax in (HeldRules), all before the first save; the work is sealed until its end.
HeldCatalogue::engage($db);
HeldRules::engage($db, 'tax');
ProcessSeam::seal();

$runSuperUser = OwnShop::superUser($db, 'price-row-dates');
// The operator: a super user whose time zone is Europe/Athens (UTC+2 in December, no summer time).
$super = $runSuperUser;
$operator = new User($super);
$operator->setParam('timezone', 'Europe/Athens');
$app->loadIdentity($operator);
$category = OwnCatalogue::category($db, name: 'PD category ' . strtoupper(bin2hex(random_bytes(3))));

foreach ($languages as $tag => $typed) {
    // A language the site has not installed: Joomla falls back to English, so its arms would read English's formats.
    // Installed is Joomla's language pack, known by its metadata: the component's own files of a language make its
    // folder (LanguageHelper::exists() reads only the folder), not the pack (build 86, the clean site).
    if (!isset(LanguageHelper::getKnownLanguages(JPATH_ADMINISTRATOR)[$tag])) {
        echo "\nas an operator in {$tag}\n";
        skip("[{$tag}] the administrator language {$tag} is not installed on this site: its arms are not run");

        continue;
    }

    $language = Language::getInstance($tag);
    Factory::$language = $language;
    $app->loadLanguage($language);
    $language->load('com_alfa', JPATH_ADMINISTRATOR);
    $typedUp = $typed['up'];
    $typedDown = $typed['down'];

    echo "\nas an operator in {$tag}\n";
    $check("[{$tag}] the language's date filter format is the one the arms type in", Text::_('DATE_FORMAT_FILTER_DATETIME'), $typed['filter']);

    // [PD1] the conversion on its own: a refusal of the typed value is the arm's failure, with its words.
    $converted = static function (string $up, string $down): array {
        try {
            $stored = PriceRowDates::stored(row: ['value' => '100', 'publish_up' => $up, 'publish_down' => $down]);

            return [$stored['publish_up'], $stored['publish_down']];
        } catch (\Throwable $e) {
            return [\get_class($e) . ': ' . $e->getMessage()];
        }
    };
    $check("[PD1 {$tag}] ★ a period typed in Europe/Athens is stored as its UTC moments", $converted($typedUp, $typedDown), [$utcUp, $utcDown]);
    $check("[PD1 {$tag}] an empty date stays null", $converted('', ''), [null, null]);

    // [PD2] to [PD4] through the real model and the item controller's pre-save hook, as the item screen's save runs them.
    $run = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    $result = ['error' => 'not run'];

    try {
        $row = $rowOf($typedUp, $typedDown);
        $data = $postOf($run, $row);
        $itemId = $saveAsTheScreenDoes($data);

        if ($itemId <= 0) {
            throw new \RuntimeException('the new product has no id');
        }

        echo 'fixture ids: alfa_items=' . $itemId . " (in this process's copies)\n";

        $storedRows = $db->setQuery("SELECT * FROM `{$p}alfa_items_prices` WHERE item_id = {$itemId} AND combination_id IS NULL ORDER BY id")->loadAssocList();
        $first = [$storedRows[0]['publish_up'] ?? null, $storedRows[0]['publish_down'] ?? null];

        // The editor, rendered for the stored rows as the item screen renders it.
        $html = AlfapricesField::renderPrices(controlBase: 'jform[prices]', rows: $storedRows, showModify: false, itemId: $itemId);
        $shown = [$shownDate($html, 'publish_up'), $shownDate($html, 'publish_down')];

        // The form saved again as shown, nothing changed.
        $again = $row;
        $again['id'] = (int) $storedRows[0]['id'];
        $again['publish_up'] = (string) $shown[0];
        $again['publish_down'] = (string) $shown[1];
        $data['id'] = $itemId;
        $data['prices'] = [$again];
        $saveAsTheScreenDoes($data);

        $second = $db->setQuery("SELECT publish_up, publish_down FROM `{$p}alfa_items_prices` WHERE item_id = {$itemId} AND combination_id IS NULL ORDER BY id")->loadAssoc();
        $result = ['first' => $first, 'shown' => $shown, 'second' => [$second['publish_up'] ?? null, $second['publish_down'] ?? null]];
    } catch (\Throwable $e) {
        $result = ['error' => \get_class($e) . ': ' . $e->getMessage()];
    }

    $check("[PD2 {$tag}] ★ a NEW product saved as the item screen saves it stores the UTC values of the typed period", $result['first'] ?? $result, [$utcUp, $utcDown]);
    $check("[PD3 {$tag}] the editor shows the stored period as it was typed, in the operator's zone and date order", $result['shown'] ?? $result, [$typedUp, $typedDown]);
    $check("[PD4 {$tag}] ★ the form saved again unchanged stores the identical UTC values", $result['second'] ?? $result, $result['first'] ?? [$utcUp, $utcDown]);
}

// Refusals, as an operator in English (the sentences compared are the loaded language's).
$english = Language::getInstance('en-GB');
Factory::$language = $english;
$app->loadLanguage($english);
$english->load('com_alfa', JPATH_ADMINISTRATOR);

echo "\nrefusals\n";

$refused = ItemModel::priceRefusals(rows: [
    ['value' => '100', 'publish_up' => '2026-12-31 16:00:00', 'publish_down' => '2026-12-01 08:00:00'],
    ['value' => '100', 'publish_up' => '2026-12-01 08:00:00', 'publish_down' => '2026-12-01 08:00:00'],
    ['value' => '100', 'publish_up' => '2026-12-01 08:00:00', 'publish_down' => '2026-12-31 16:00:00'],
    ['value' => '100', 'publish_up' => '', 'publish_down' => '2026-12-31 16:00:00'],
    ['value' => '100', 'publish_up' => '2026-12-01 08:00:00', 'publish_down' => null],
]);
$check('[PR1] ★ a price row whose period ends at or before its start is refused, named by its row; an open or ordered period is not',
    $refused,
    [Text::sprintf('COM_ALFA_PRICES_PERIOD_END_BEFORE_START', 1), Text::sprintf('COM_ALFA_PRICES_PERIOD_END_BEFORE_START', 2)]);

$discount = $factory->createTable('Discount', 'Administrator');
$discount->bind(['name' => 'PD disposable', 'value' => '10', 'is_amount' => 0, 'publish_up' => '2026-12-31 16:00:00', 'publish_down' => '2026-12-01 08:00:00']);
$check('[PR2] ★ a discount whose period ends before it starts is refused by its table', [$discount->check(), $discount->getError()], [false, Text::_('COM_ALFA_DISCOUNT_PERIOD_END_BEFORE_START')]);

$discountInOrder = $factory->createTable('Discount', 'Administrator');
$discountInOrder->bind(['name' => 'PD disposable', 'value' => '10', 'is_amount' => 0, 'publish_up' => '2026-12-01 08:00:00', 'publish_down' => '2026-12-31 16:00:00']);
$check('[PR2] a discount whose period is in order passes its table', $discountInOrder->check(), true);

$tax = $factory->createTable('Tax', 'Administrator');
$tax->bind(['name' => 'PD disposable', 'rate' => '24', 'publish_up' => '2026-12-31 16:00:00', 'publish_down' => '2026-12-31 16:00:00']);
$check('[PR3] ★ a tax whose period ends when it starts is refused by its table', [$tax->check(), $tax->getError()], [false, Text::_('COM_ALFA_TAX_PERIOD_END_BEFORE_START')]);

$taxOpen = $factory->createTable('Tax', 'Administrator');
$taxOpen->bind(['name' => 'PD disposable', 'rate' => '24', 'publish_up' => '2026-12-01 08:00:00', 'publish_down' => null]);
$check('[PR3] a tax with no end passes its table', $taxOpen->check(), true);

// [PR4] the item screen's save of a row whose period is reversed: refused before anything is written.
$outcome = ['error' => 'not run'];

try {
    $itemsBefore = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items`")->loadResult();
    $message = '';

    try {
        $saveAsTheScreenDoes($postOf(strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)), $rowOf('2026-12-31 18:00:00', '2026-12-01 10:00:00')));
    } catch (\RuntimeException $e) {
        $message = $e->getMessage();
    }

    $outcome = ['message' => $message, 'items_added' => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items`")->loadResult() - $itemsBefore];
} catch (\Throwable $e) {
    $outcome = ['error' => \get_class($e) . ': ' . $e->getMessage()];
}

$check('[PR4] ★ the item screen\'s save of a reversed period is refused with the sentence and writes no product',
    $outcome,
    ['message' => 'save refused: ' . Text::sprintf('COM_ALFA_PRICES_PERIOD_END_BEFORE_START', 1), 'items_added' => 0]);

// A sale on the price.
echo "\nsale on the price\n";

$saleRefused = ItemModel::priceRefusals(rows: [
    ['value' => '65', 'override_value' => '70', 'override_type' => 'start'],
    ['value' => '65', 'override_value' => '65', 'override_type' => 'start'],
    ['value' => '65', 'override_value' => '70', 'override_type' => 'final'],
    ['_mode' => 'adjust', 'operation' => '+', 'value' => '5', 'override_value' => '70', 'adjust_target' => 'start'],
    ['value' => '65', 'override_value' => '26.975'],
]);
$check('[SA1] ★ a sale above the price is refused for a custom discount on the price; equal to it, a final price and an adjust are not',
    $saleRefused,
    [Text::sprintf('COM_ALFA_PRICES_SALE_ABOVE_BASE', 1, '70', '65')]);

/** The rendered sale of the first row: the order of its line (the cycle button, the amount, the percent input, the
 *  figure), the percent input's value and name, the figure's text and tip and whether it warns, and whether the
 *  sale's block is hidden. */
$saleShare = static function (array $row): array {
    $html = AlfapricesField::renderPrices(controlBase: 'jform[prices]', rows: [$row], showModify: false, itemId: 0);
    $rowsHtml = (string) strstr($html, '<template data-price-template>', true);

    if (
        !preg_match('~<div class="sale-line">(.*?)<output([^>]*)\sdata-price-sale-figure>([^<]*)</output>~s', $rowsHtml, $line)
        || !preg_match('~<input([^>]*)\sdata-price-sale-percent\s([^>]*)>~', $line[1], $input)
        || !preg_match('~<div class="sale-by" data-price-sale(\s+hidden)?>~', $rowsHtml, $block)
    ) {
        return ['line' => null, 'percent' => null, 'named' => null, 'figure' => null, 'tip' => null, 'warns' => null, 'hidden' => null];
    }

    preg_match_all('~data-price-(sale-by-cycle|override|sale-percent)[\s>]~', $line[1], $order);
    preg_match('~\svalue="([^"]*)"~', $input[1] . ' ' . $input[2], $value);
    preg_match('~\saria-label="([^"]*)"~', $input[1] . ' ' . $input[2], $named);
    preg_match('~\stitle="([^"]*)"~', $line[2], $tip);

    return [
        'line' => $order[1],
        'percent' => $value[1] ?? null,
        'named' => html_entity_decode($named[1] ?? '', ENT_QUOTES, 'UTF-8'),
        'figure' => html_entity_decode($line[3], ENT_QUOTES, 'UTF-8'),
        'tip' => html_entity_decode($tip[1] ?? '', ENT_QUOTES, 'UTF-8'),
        'warns' => (bool) preg_match('~\sdata-warns(\s|$)~', $line[2]),
        'hidden' => isset($block[1]),
    ];
};

$saleLine = ['sale-by-cycle', 'override', 'sale-percent'];
// The figures the row shows as text are written as the shop writes the row currency's amounts (a product not saved yet:
// the shop's default currency's separators, AlfapricesField::figureFormat()); the percent input keeps the dot it posts.
['decimalSeparator' => $decimalMark, 'thousandSeparator' => $thousandsMark] = AlfapricesField::figureFormat(currency: null);
$named = Text::sprintf('COM_ALFA_PRICES_SALE_PERCENT_OF', number_format(65, 2, $decimalMark, $thousandsMark));
$check('[SA2] the editor shows the share a sale takes off the price after the amount, names that price, and warns above half',
    $saleShare(['id' => 0, 'value' => '65.00000000', 'override_value' => '26.97500000', 'override_type' => 'start', 'state' => 1]),
    ['line' => $saleLine, 'percent' => '58.5', 'named' => $named, 'figure' => '= 58' . $decimalMark . '5%', 'tip' => $named, 'warns' => true, 'hidden' => false]);
$named = Text::sprintf('COM_ALFA_PRICES_SALE_PERCENT_OF', number_format(100, 2, $decimalMark, $thousandsMark));
$check('[SA2] a share under half is shown without the warning',
    $saleShare(['id' => 0, 'value' => '100.00000000', 'override_value' => '80.00000000', 'override_type' => 'start', 'state' => 1]),
    ['line' => $saleLine, 'percent' => '20', 'named' => $named, 'figure' => '= 20%', 'tip' => $named, 'warns' => false, 'hidden' => false]);
$named = Text::_('COM_ALFA_PRICES_SALE_BY_PERCENT');
$check('[SA2] a pinned final price of a product whose tax is not known yet shows no share, and a plain name',
    $saleShare(['id' => 0, 'value' => '100.00000000', 'override_value' => '80.00000000', 'override_type' => 'final', 'state' => 1]),
    ['line' => $saleLine, 'percent' => '', 'named' => $named, 'figure' => '', 'tip' => $named, 'warns' => false, 'hidden' => false]);
$check('[SA2] a row without a sale shows none of it',
    $saleShare(['id' => 0, 'value' => '100.00000000', 'override_value' => '', 'override_type' => '', 'state' => 1]),
    ['line' => $saleLine, 'percent' => '', 'named' => $named, 'figure' => '', 'tip' => $named, 'warns' => false, 'hidden' => true]);

$pricesJs = SourceFile::read(JPATH_ROOT . '/media/com_alfa/js/admin/prices.js');
$pricesCss = SourceFile::read(JPATH_ROOT . '/media/com_alfa/css/admin/prices.css');
$check('[SA3] prices.js keeps the sale percent and the figure live from the row\'s own figures, and the amount from a typed percent; prices.css shows only the input typed in',
    [
        str_contains($pricesJs, "row.querySelector('[data-price-sale-percent]')"),
        str_contains($pricesJs, "row.querySelector('[data-price-sale-figure]')"),
        str_contains($pricesJs, "Joomla.Text._('COM_ALFA_PRICES_SALE_PERCENT_OF')"),
        str_contains($pricesJs, "field.matches('[data-price-sale-percent]')"),
        str_contains($pricesCss, '.price-row[data-sale-by="amount"] .sale-percent'),
        str_contains($pricesCss, '.price-row[data-sale-by="percent"] .sale-amount'),
    ],
    [true, true, true, true, true, true]);

// A price comes down to zero, never below: read in English.
echo "\nthe price floor\n";
$english = Language::getInstance('en-GB');
Factory::$language = $english;
$app->loadLanguage($english);
$english->load('com_alfa', JPATH_ADMINISTRATOR);

$adjust = static fn (string $operation, string $value, string $target = 'start'): array => ['_mode' => 'adjust', 'operation' => $operation, 'value' => $value, 'adjust_target' => $target];
$beforeTax = static fn (string $amount): string => Text::sprintf('COM_ALFA_PRICE_FLOOR_BEFORE_TAX', $amount);
$withTax = static fn (string $amount): string => Text::sprintf('COM_ALFA_PRICE_FLOOR_WITH_TAX', $amount);
$check('[PF1] ★ a sale below zero (150% off) and a price below zero are refused, named by their rows; a sale of 0 and a price of 0 are not',
    ItemModel::priceRefusals(rows: [
        ['value' => '100', 'override_value' => '-50', 'override_type' => 'start'],
        ['value' => '-1'],
        ['value' => '100', 'override_value' => '0', 'override_type' => 'start'],
        ['value' => '0'],
    ]),
    [Text::sprintf('COM_ALFA_PRICES_SALE_BELOW_ZERO', 1, '-50'), Text::sprintf('COM_ALFA_PRICES_VALUE_BELOW_ZERO', 2, '-1')]);
$check('[PF2] ★ a variant\'s row taking more than 100% off, more than the lowest price off, or written below zero is refused; 100% off, the lowest price off and an increase are not',
    ItemModel::priceRefusals(rows: [$adjust('-%', '150'), $adjust('-%', '100'), $adjust('-', '120'), $adjust('-', '100'), $adjust('+', '-5'), $adjust('+', '500'), $adjust('%', '150')], lowest: ['net' => '100.00000000', 'final' => '124.00000000']),
    [Text::sprintf('COM_ALFA_PRICES_ADJUST_PERCENT_RANGE', 1, '150'), Text::sprintf('COM_ALFA_PRICES_ADJUST_BELOW_ZERO', 3, '120', $beforeTax('100.00')), Text::sprintf('COM_ALFA_PRICES_ADJUST_SIGNED', 5, '-5')]);
$check('[PF2] with no lowest price known, no amount is judged', ItemModel::priceRefusals(rows: [$adjust('-', '120')]), []);

$floor = ['error' => 'not run'];
// The product's tax, known: the shop's own taxes switched off in this process's copies, and the run's 24% naming the
// product saved in them.
HeldRules::quiet('tax');

try {
    $run = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    $row = $rowOf('', '');
    $row['override_value'] = '80';
    $itemId = $saveAsTheScreenDoes($postOf($run, $row));

    if ($itemId <= 0) {
        throw new \RuntimeException('the new product has no id');
    }

    $combinationId = ProcessSeam::insert('alfa_item_combinations', ['item_id' => $itemId, 'signature' => 'pf-' . $run, 'sku' => 'PF-' . $run, 'state' => 1]);

    $names = [];

    foreach ($db->setQuery("SELECT lang_code FROM `{$p}languages` WHERE published = 1")->loadColumn() ?: ['en-GB'] as $tag) {
        $names['name_' . MultilingualHelper::normaliseTag(tag: (string) $tag)] = 'PF disposable tax ' . $run;
    }

    $taxData = ['id' => 0, 'state' => 1, 'behavior' => 0, 'value' => '24', 'categories' => [$category], 'items' => [$itemId], 'manufacturers' => [0], 'places' => [0], 'usergroups' => [0], 'users' => [0]] + $names;
    $app->getInput()->post->set('jform', $taxData);
    $taxModel = $factory->createModel('Tax', 'Administrator', ['ignore_request' => true]);

    if (!$taxModel->save($taxData)) {
        throw new \RuntimeException('tax save refused: ' . $taxModel->getError());
    }

    PriceDataLoader::forgetLoaded();
    echo 'fixture ids: alfa_items=' . $itemId . ' alfa_item_combinations=' . $combinationId . ' alfa_taxes=' . (int) $taxModel->getState('tax.id') . " (in this process's copies)\n";

    $label = (string) ((new \ReflectionMethod(ItemFieldsAdminHelper::class, 'combinationLabels'))->invoke(null, $itemId)[$combinationId] ?? ('#' . $combinationId));
    $cell = static fn (string $mode, string $operation, string $value, string $target = 'start', ?array $productRows = null): array => ItemFieldsAdminHelper::combinationSaveRefusals(
        itemId: $itemId,
        payload: [$combinationId => ['quick' => ['mode' => $mode, 'operation' => $operation, 'value' => $value, 'target' => $target]]],
        deletedCombinationIds: '',
        productRows: $productRows,
    );
    $lowest = PriceFloor::lowestOf(itemId: $itemId);
    $option = static fn (string $operation, string $amount, string $applyOn = 'start'): array => array_map(
        static fn (object $refusal): string => (string) $refusal->sentence,
        (new \ReflectionMethod(ItemOptionService::class, 'deltaRefusals'))->invoke(null, ['operation' => $operation, 'amount' => $amount, 'apply_on' => $applyOn], '/options/0', 0, $lowest),
    );
    $active = static fn (string $value, string $status = '1'): array => ['id' => 0, 'value' => $value, 'override_value' => '', 'override_type' => 'start', 'price_status' => $status];
    $floor = [
        'lowest' => [$lowest, PriceFloor::lowestOf(itemId: 0)],
        'label' => htmlspecialchars($label, ENT_QUOTES, 'UTF-8'),
        'grid' => [$cell('adjust', '-%', '150'), $cell('adjust', '-', '90'), $cell('adjust', '+', '-5'), $cell('price', '+', '-3'), $cell('adjust', '-', '80'), $cell('adjust', '-%', '100')],
        'options' => [$option('-%', '150'), $option('-', '90'), $option('-', '-5'), $option('-', '80'), $option('%', '150')],
        'final' => [
            'rows' => ItemModel::priceRefusals(rows: [$adjust('-', '90', 'final'), $adjust('-', '99.2', 'final'), $adjust('-', '100', 'final'), $adjust('-', '90', 'start')], lowest: $lowest),
            'grid' => [$cell('adjust', '-', '90', 'final'), $cell('adjust', '-', '100', 'final')],
            'options' => [$option('-', '90', 'final'), $option('-', '100', 'final')],
        ],
        'saved' => [
            'raised' => $cell('adjust', '-', '90', 'start', [$active('150')]),
            'lowered' => $cell('adjust', '-', '60', 'start', [$active('50')]),
            'off' => $cell('adjust', '-', '90', 'start', [$active('150'), $active('10', '0')]),
            'none' => $cell('adjust', '-', '500', 'start', []),
        ],
    ];
} catch (\Throwable $e) {
    $floor = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()];
} finally {
    PriceDataLoader::forgetLoaded();
}

if (isset($floor['error'])) {
    $check('[PF3] the fixtures and the readings', $floor, 'readings');
} else {
    $v = $floor['label'];
    $check('[PF3] ★ the product\'s lowest price is its rows\' lowest, a row\'s sale where it has one (a price of 100, a sale of 80), before tax and with its 24% tax; none without rows',
        $floor['lowest'], [['net' => '80.00000000', 'final' => '99.20000000'], null]);
    $check('[PF4] ★ the variants grid\'s price cell taking more than 100% off, more than the lowest price off, written below zero, or a price below zero is refused, named by its variant; the lowest price off and 100% off are not',
        $floor['grid'],
        [
            [Text::sprintf('COM_ALFA_COMBI_ADJUST_PERCENT_RANGE', $v, '150')],
            [Text::sprintf('COM_ALFA_COMBI_ADJUST_BELOW_ZERO', $v, '90', $beforeTax('80.00'))],
            [Text::sprintf('COM_ALFA_COMBI_ADJUST_SIGNED', $v, '-5')],
            [Text::sprintf('COM_ALFA_COMBI_PRICE_BELOW_ZERO', $v, '-3')],
            [],
            [],
        ]);
    $check('[PF4] ★ an option\'s price change taking more than 100% off, more than the lowest price off, or written below zero is refused; the lowest price off and an increase are not',
        $floor['options'],
        [
            [Text::sprintf('COM_ALFA_OPTION_PERCENT_RANGE', '', '150')],
            [Text::sprintf('COM_ALFA_OPTION_BELOW_ZERO', '', '90', $beforeTax('80.00'))],
            [Text::sprintf('COM_ALFA_OPTION_AMOUNT_SIGNED', '', '-5')],
            [],
            [],
        ]);
    $check('[PF7] ★ a decrease on the final price is judged against the final price with the product\'s tax (99.20): 90 and 99.20 off are taken, 100 off is refused naming it; 90 off the net price (80) is refused',
        $floor['final']['rows'],
        [Text::sprintf('COM_ALFA_PRICES_ADJUST_BELOW_ZERO', 3, '100', $withTax('99.20')), Text::sprintf('COM_ALFA_PRICES_ADJUST_BELOW_ZERO', 4, '90', $beforeTax('80.00'))]);
    $check('[PF7] ★ the variants grid and an option on the final price take 90 off and refuse 100 off, naming the final price with tax',
        [$floor['final']['grid'], $floor['final']['options']],
        [
            [[], [Text::sprintf('COM_ALFA_COMBI_ADJUST_BELOW_ZERO', $v, '100', $withTax('99.20'))]],
            [[], [Text::sprintf('COM_ALFA_OPTION_BELOW_ZERO', '', '100', $withTax('99.20'))]],
        ]);
    $check('[PF8] ★ the variants grid is judged against the prices the same save writes: 90 off is taken when the save raises the price to 150, 60 off refused when it lowers it to 50 (the stored 80 would say the reverse), a row the save switches off is not counted, and a save that leaves no price row judges no amount',
        $floor['saved'],
        ['raised' => [], 'lowered' => [Text::sprintf('COM_ALFA_COMBI_ADJUST_BELOW_ZERO', $v, '60', $beforeTax('50.00'))], 'off' => [], 'none' => []]);
}

$itemModelSource = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Model/ItemModel.php');
$check('[PF8] the item save hands the grid\'s two checks the product\'s rows it writes, and writes the product\'s rows before its options, whose check reads them',
    [
        substr_count($itemModelSource, "productRows: \\is_array(\$data['prices'] ?? null) ? \$data['prices'] : null") + substr_count($itemModelSource, "productRows:           \\is_array(\$data['prices'] ?? null) ? \$data['prices'] : null"),
        strpos($itemModelSource, '$this->setPrices($currentId') !== false && strpos($itemModelSource, '$this->setPrices($currentId') < (int) strpos($itemModelSource, '$this->saveOptionLists(itemId:'),
    ],
    [2, true]);

$cartRule = static function (string $action, string $value) use ($factory): array {
    $table = $factory->createTable('Cartrule', 'Administrator');
    $table->bind(['name' => 'PF disposable', 'action' => $action, 'action_value' => $value]);

    return [$table->check(), (string) $table->getError()];
};
$check('[PF5] ★ a cart rule taking more than 100% off, or a value below zero, is refused by its table; 100% and an amount above 100 are not',
    [$cartRule('percent', '150'), $cartRule('percent', '-5'), $cartRule('percent', '100')[0], $cartRule('amount', '150')[0]],
    [[false, Text::_('COM_ALFA_ERROR_DISCOUNT_PERCENT_RANGE')], [false, Text::_('COM_ALFA_ERROR_DISCOUNT_VALUE_NEGATIVE')], true, true]);

$limitShown = static function (array $row): ?bool {
    $html = (string) strstr(AlfapricesField::renderPrices(controlBase: 'jform[prices]', rows: [$row], showModify: false, itemId: 0), '<template data-price-template>', true);

    return preg_match('~data-price-sale-limit\s*(hidden)?\s*>~', $html, $m) === 1 ? !isset($m[1]) : null;
};
$percentInput = (string) strstr(AlfapricesField::renderPrices(controlBase: 'jform[prices]', rows: [['id' => 0, 'value' => '100.00000000', 'override_value' => '80.00000000', 'override_type' => 'start', 'state' => 1]], showModify: false, itemId: 0), '<template data-price-template>', true);
$check('[PF6] the editor says under a sale more than 100% off that a sale can take the whole price, never more, and not under one of 20% off; the percent input stops at 100',
    [
        $limitShown(['id' => 0, 'value' => '100.00000000', 'override_value' => '-50.00000000', 'override_type' => 'start', 'state' => 1]),
        $limitShown(['id' => 0, 'value' => '100.00000000', 'override_value' => '80.00000000', 'override_type' => 'start', 'state' => 1]),
        preg_match('~<input[^>]*\smax="100"[^>]*data-price-sale-percent~', $percentInput) === 1 || preg_match('~<input[^>]*data-price-sale-percent[^>]*\smax="100"~', $percentInput) === 1,
        str_contains($pricesJs, "row.querySelector('[data-price-sale-limit]')"),
    ],
    [true, false, true, true]);

// The REST API's form: no screen, so its publish dates keep Joomla's Date parsing, as the api pages state them.
echo "\nthe item form loaded for the REST API\n";
$apiOutcome = ['error' => 'not run'];
$apiApp = $container->get(\Joomla\CMS\Application\ApiApplication::class);

try {
    Factory::$application = $apiApp;
    $apiApp->loadLanguage($english);
    $apiApp->loadIdentity($operator);
    $apiModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $apiForm = $apiModel->getForm([], false);
    $apiOutcome = [
        'client' => $apiApp->isClient('api'),
        'translateformat' => [$apiForm->getFieldAttribute('publish_up', 'translateformat'), $apiForm->getFieldAttribute('publish_down', 'translateformat')],
        'iso_z' => [$apiForm->getField('publish_up')->filter('2026-12-01T08:00:00Z'), $apiForm->getField('publish_down')->filter('2026-12-31T16:00:00Z')],
        'offset' => $apiForm->getField('publish_up')->filter('2026-12-01T10:00:00+02:00'),
        'no_offset' => $apiForm->getField('publish_up')->filter('2026-12-01 08:00:00'),
    ];
} catch (\Throwable $e) {
    $apiOutcome = ['error' => \get_class($e) . ': ' . $e->getMessage()];
} finally {
    Factory::$application = $app;
}

$check('[API] ★ the item form loaded for the REST API reads an ISO UTC value with seconds, T and Z unchanged, an offset as that moment, and text without an offset in the API user\'s zone',
    $apiOutcome,
    ['client' => true, 'translateformat' => ['false', 'false'], 'iso_z' => ['2026-12-01 08:00:00', '2026-12-31 16:00:00'], 'offset' => '2026-12-01 08:00:00', 'no_offset' => '2026-12-01 06:00:00']);
$check('[API] the item screen\'s own form keeps the operator\'s language order on its publish dates',
    [$model->getForm([], false)->getFieldAttribute('publish_up', 'translateformat'), $model->getForm([], false)->getFieldAttribute('publish_down', 'translateformat')],
    ['true', 'true']);

// The work is done: the seal ends before the teardown and the removal of the run's own Super User.
ProcessSeam::unseal();

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no shop row was changed: the taxes, the price contexts and the index were this process\'s copies alone', ProcessSeam::untouched(), []);

echo "\nprice row dates: {$pass} passed, {$fail} failed, {$skipped} skipped\n";

exit($fail === 0 ? 0 : 1);
