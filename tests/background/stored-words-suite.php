<?php

/**
 * A STORED RESULT KEEPS NO WORDS OF THE LANGUAGE ITS JOB RAN IN: IT KEEPS LANGUAGE KEYS AND THEIR PARAMETERS, AND EVERY
 * PAGE, CARD, REPORT AND NOTICE SAYS THEM IN ITS READER'S LANGUAGE.
 *
 * The jobs run under whatever ticks the runner, a storefront page in a visitor's language among them. Here a job's words
 * are made under a bare English application language (no component file loaded, as a storefront tick in English has),
 * then read as English and, where the shop has the Greek pack, as Greek: the reader's words, never the job's.
 *
 *   SW1  ★ a job's report sentence is kept as keys and parameters; the Background report says it in its reader's
 *        language (each count and each name in that language's own words); a sentence kept as words before is printed
 *        as it was;
 *   SW2  ★ a notice keeps the counts and a failure as keys: the bell says them in its reader's language; a failure of
 *        the work's own is its key, any other its short line as stored;
 *   SW3  ★ the setup checklist keeps core's values as parameters (a field's details, our own menu as a choice) and the
 *        card says them in its reader's language;
 *   SW4  ★ the price check keeps rule ids, never names: the page names a rule finding's rule and the rules a finding
 *        lists in its reader's language, in their place among the details;
 *   SW5  ★ the Dashboard's best seller running low is kept named in every content language, read in the reader's: a
 *        product of the run's own, sold today and running low, in this process's copies;
 *   SW6  only the setup checklist's job loads the component's administrator language when it runs: its plugins' steps
 *        write their values then; no other stored job writes a word.
 *
 * Read only, but for one notice journaled inside a transaction that is rolled back (a notice raised inside one is
 * journaled, which SW2 reads) and SW4's and SW5's rows of the run's own there. The runner's tables, the discounts, the
 * catalogue and the orders are this process's own copies (harness ProcessSeam, HeldRules, HeldCatalogue), the process
 * sealed around the work: the facts told before are forgotten and the notice is journaled there alone, and a statement
 * that would write a table not held is refused and named. A census is taken before and after on
 * a second connection: every table's row count, but those the shop writes on its own meanwhile (harness
 * BackgroundTables): no table holds a row more or less, and no table of the run is left. The queue, the bells and the
 * facts are among those: no row of the run's is in them, each told from the shop's by what names it (harness
 * RunnerRows). And no row of the shop's changed, nor was anything written outside this process's copies
 * (ProcessSeam::untouched()).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/background/stored-words-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/Languages.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/RunnerRows.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldRules.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';

use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Helper\SetupHelper;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryIntegrityReader;
use Alfa\Component\Alfa\Administrator\Service\Inventory\StockAuditNotice;
use Alfa\Component\Alfa\Administrator\Service\Inventory\StockAuditStore;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceAudit;
use Alfa\Component\Alfa\Administrator\Service\Pricing\RuleReach;
use Alfa\Component\Alfa\Administrator\Service\Setup\ConditionNotice;
use Alfa\Component\Alfa\Administrator\Service\Setup\CoreSetupProvider;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardPeriod;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardStatsService;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\StockAuditJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Alfa\Component\Alfa\Administrator\Setup\MenuProvisioningService;
use Alfa\Component\Alfa\Administrator\Setup\SetupCheck;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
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

\define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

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
    echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n";
};

$config = $app->getConfig();
$oracle = BackgroundTables::second();
// Every table's row count but those the shop writes on its own meanwhile (BackgroundTables), before the first write.
$shopCensus = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$shopBefore = $shopCensus();

// The application language a piece of work runs under, put back after: Text and the reader read it.
$under = static function (Language $language, callable $work) use ($app): mixed {
    $was = $app->getLanguage();
    $app->loadLanguage($language);
    Factory::$language = $language;

    try {
        return $work();
    } finally {
        $app->loadLanguage($was);
        Factory::$language = $was;
    }
};

// A reader of a language with the component's texts, as an administrator page has it.
$readerOf = static function (string $tag): Language {
    $language = new Language($tag, false);
    $language->load('com_alfa', JPATH_ADMINISTRATOR);

    return $language;
};

// A storefront tick in English: the application's language with no component file loaded.
$englishVisit = new Language('en-GB', false);
$english = $readerOf('en-GB');
// Joomla's Greek pack (its metadata, not its folder: harness Languages) and the component's words in it.
$greek = Languages::packInstalled('el-GR') && is_file(JPATH_ADMINISTRATOR . '/language/el-GR/com_alfa.ini') ? $readerOf('el-GR') : null;
$readers = array_filter(['en-GB' => $english, 'el-GR' => $greek]);

if ($greek === null) {
    echo "  skip  the Greek reader: the shop has no Greek pack of the component; everything is read as English only\n";
}

// The stock sentence as a language says it: "category: count", its thousands grouped as that language does, joined by
// ", ".
$stockWords = static fn (Language $language, array $counts): string => implode(', ', array_map(
    static fn (string $category, int $count): string => vsprintf($language->_('COM_ALFA_STOCK_AUDIT_COUNT'), [$language->_('COM_ALFA_INVENTORY_AUDIT_CATEGORY_' . strtoupper($category)), number_format($count, 0, '', $language->hasKey('THOUSANDS_SEPARATOR') ? $language->_('THOUSANDS_SEPARATOR') : ',')]),
    array_keys($counts),
    array_values($counts),
));

// The runner's tables, this process's copies: the queue and the bells empty, its slots and kept rows whole; beside them
// the discounts SW4 names a rule of, and the catalogue and the orders SW5 sells its product in. Sealed: a statement
// that would write a table not held is refused and named. The transaction is the one SW2's notice is raised in.
HeldRules::engage($db, 'discount');
HeldCatalogue::engage($db);
ProcessSeam::engage($db, 'alfa_orders', 'alfa_order_items');
ProcessSeam::seal();
// The queue, the bells and the facts, which the shop writes too: the run's rows told from the shop's (RunnerRows).
$runner = RunnerRows::open(shop: $oracle, copies: $db);
// One figure is a number of the run's range, so the notice that says it names the run.
$counts = [InventoryIntegrityReader::CATEGORY_LEDGER_MISSING => ProcessSeam::base() + 1, InventoryIntegrityReader::CATEGORY_PHYSICAL_MISMATCH => 1];
$summary = ['sections' => array_map(static fn (int $count): array => ['count' => $count], $counts)];
$db->transactionStart();

try {
    // ── SW1 ───────────────────────────────────────────────────────────────────
    echo "SW1 a job's report sentence\n";
    // Made under the English visitor's bare language, packed as StoredResultJob packs it.
    $sentence = $under($englishVisit, static fn () => (new \ReflectionMethod(StockAuditJob::class, 'sentence'))->invoke(new StockAuditJob(), $summary));
    $result = json_encode(['counts' => $counts, 'sentence' => NotificationText::pack($sentence ?? '')], JSON_UNESCAPED_UNICODE);
    $base = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Service/Stored/StoredResultJob.php');
    $check('SW1 ★ the job keeps its sentence as keys and parameters, packed as a text', [$sentence instanceof NotificationText, str_contains($base, "'sentence' => NotificationText::pack(\$this->sentence(summary: \$summary) ?? '')"), str_contains((string) $result, 'COM_ALFA_STOCK_AUDIT_COUNT')], [true, true, true]);

    $reportOf = static function (string $stored): array {
        $row = ['owner' => 'com_alfa', 'handler' => StockAuditJob::NAME, 'state' => Tasks::STATE_DONE, 'result' => $stored];
        $row['report'] = (new \ReflectionMethod(TaskStaff::class, 'report'))->invoke(null, $row);

        return (new \ReflectionMethod(TaskStaff::class, 'reportLines'))->invoke(null, $row);
    };

    foreach ($readers as $tag => $reader) {
        $check('SW1 ★ the Background report says it in its reader\'s language (' . $tag . ')', $under($reader, static fn (): array => $reportOf((string) $result)), [$stockWords($reader, $counts)]);
    }

    $check('SW1 a sentence kept as words before is printed as it was', $reportOf((string) json_encode(['counts' => $counts, 'sentence' => 'kept words'])), ['kept words']);

    // ── SW2 ───────────────────────────────────────────────────────────────────
    echo "SW2 the notice\n";
    // Raised once more: the facts told before are forgotten in the copy of the runner's rows, so the push is journaled.
    $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name = " . $db->quote(ConditionNotice::META_PREFIX . StockAuditNotice::KEY))->execute();
    $status = ['state' => StoredResult::STATE_FAILED, 'summary' => $summary + ['finished_at' => gmdate('Y-m-d H:i:s')], 'failure' => 'x', 'error' => Tasks::errorKey('COM_ALFA_TASKS_ERROR_DATABASE')];
    $under($englishVisit, static fn () => StockAuditNotice::follow(status: $status));
    $runner->note();
    $pushed = null;

    foreach (PostCommit::journaled($db) as $entry) {
        if (($entry['op']['op'] ?? '') === 'push' && ($entry['op']['key'] ?? '') === StockAuditNotice::KEY) {
            $pushed = $entry['op'];
        }
    }

    $message = NotificationText::unpack($pushed['options']['message'] ?? '');
    $check('SW2 ★ the notice was raised and keeps its message as keys', [$pushed !== null, $message instanceof NotificationText, str_contains((string) json_encode($pushed['options']['message'] ?? null), 'COM_ALFA_INVENTORY_AUDIT_CATEGORY_')], [true, true, true]);

    foreach ($readers as $tag => $reader) {
        $said = $under($reader, static fn (): string => $message instanceof NotificationText ? NotificationText::read(text: $message) : '');
        $want = vsprintf($reader->_('COM_ALFA_NOTIFY_STOCK_AUDIT_MSG'), [$stockWords($reader, $counts)]) . ' ' . vsprintf($reader->_('COM_ALFA_NOTIFY_STOCK_AUDIT_FAILED_MSG'), [$reader->_('COM_ALFA_TASKS_ERROR_DATABASE')]);
        $check('SW2 ★ the bell says the counts and the failure in its reader\'s language (' . $tag . ')', $said, $want);
    }

    $own = StoredResult::failureWords(status: $status);
    $other = StoredResult::failureWords(status: ['error' => "The suite's line\nand more"] + $status);
    $check('SW2 ★ a failure of the work\'s own is kept as its key, any other as its short line', [$own instanceof NotificationText ? $own->key : null, $other], ['COM_ALFA_TASKS_ERROR_DATABASE', "The suite's line"]);
    $check('SW2 no failure words for a run that did not fail', StoredResult::failureWords(status: ['state' => StoredResult::STATE_COMPLETE] + $status), '');

    // ── SW3 ───────────────────────────────────────────────────────────────────
    echo "SW3 the setup checklist's values\n";
    $field = (object) ['field_name' => 'suite_phone', 'billing' => FieldsHelper::LEVEL_REQUIRED, 'shipping' => FieldsHelper::LEVEL_REQUIRED, 'registration' => 0];
    $named = (new \ReflectionMethod(CoreSetupProvider::class, 'namedFields'))->invoke(null, [$field]);
    $step = (new SetupCheck('suite.words', 'COM_ALFA_SETUP_CHECK_FORM_FIELD_PLUGINS_LABEL'))
        ->tier(SetupCheck::TIER_RECOMMENDED)
        ->reason('COM_ALFA_SETUP_CHECK_FORM_FIELD_PLUGINS_REASON')
        ->probe(static fn (): bool => false)
        ->reasonArguments(arguments: static fn (): array => [$named], unnamed: 'COM_ALFA_SETUP_CHECK_FORM_FIELD_PLUGINS_REASON_UNNAMED')
        ->choice('menutype', 'COM_ALFA_SETUP_MENU_TARGET_LABEL', static fn (): array => MenuProvisioningService::menuOptions())
        ->provision(static fn (array $answers = []): array => []);
    $row = $under($englishVisit, static fn (): array => SetupHelper::checkRow(check: $step));
    $own = $row['choices'][0]['options'][''] ?? null;
    $check('SW3 ★ the row keeps the field\'s details and our own menu as parameters, not words', [\is_array($row['reason_args'][0] ?? null), \is_array($own), str_contains((string) json_encode($row), 'COM_ALFA_SETUP_FORM_SECTION_BILLING')], [true, true, true]);

    foreach ($readers as $tag => $reader) {
        $check(
            'SW3 ★ the card says them in its reader\'s language (' . $tag . ')',
            $under($reader, static fn (): array => [NotificationText::readParameter($row['reason_args'][0]), NotificationText::readParameter($own)]),
            ['suite_phone (' . $reader->_('COM_ALFA_SETUP_FORM_SECTION_BILLING') . ', ' . $reader->_('COM_ALFA_SETUP_FORM_SECTION_SHIPPING') . ')', $reader->_('COM_ALFA_SETUP_MENU_TARGET_OWN')],
        );
    }

    // ── SW4 ───────────────────────────────────────────────────────────────────
    echo "SW4 the price check's rule names\n";
    $audit = PriceAudit::begin(db: $db);
    $ruleRow = (new \ReflectionMethod($audit, 'findings'))->invoke($audit, PriceAudit::SECTION_RULES_PERIOD, [(object) ['kind' => RuleReach::DISCOUNT, 'id' => 1, 'publish_up' => null, 'publish_down' => '2020-01-01 00:00:00']])[0] ?? [];
    $stackedRow = (new \ReflectionMethod($audit, 'stackedRows'))->invoke($audit, [(object) ['item_id' => 1, 'rule_ids' => '1,2', 'discount_percent' => '60.00']])[0] ?? [];
    $check('SW4 ★ the job keeps a rule finding\'s rule and a stacked finding\'s rules by id, no name', [\array_key_exists('name', (array) ($ruleRow['rule'] ?? [])), array_keys((array) ($stackedRow['detail'] ?? []))], [false, ['rule_ids', 'rule_count', 'discount_percent']]);

    // A discount of the run's own, unpublished and named in the current language, in the copies.
    $suffix = strtolower(str_replace('-', '_', MultilingualHelper::getCurrentLanguageTag()));
    $discount = (object) ['value' => 10, 'is_amount' => 0, 'behavior' => 0, 'apply_before_tax' => 1, 'state' => 0, 'created_by' => 0, 'modified' => gmdate('Y-m-d H:i:s'), 'modified_by' => 0];
    $db->insertObject('#__alfa_discounts', $discount, 'id');
    $discount->name = 'Stored words discount ' . bin2hex(random_bytes(4));
    $discountName = (object) ['id_discount' => (int) $discount->id, 'name' => $discount->name];
    $db->insertObject('#__alfa_discounts_' . $suffix, $discountName);
    $rows = PriceAudit::named(db: $db, rows: [
        ['item' => null, 'rule' => ['kind' => RuleReach::DISCOUNT, 'id' => (int) $discount->id], 'row_id' => null, 'detail' => []],
        ['item' => null, 'rule' => null, 'row_id' => null, 'detail' => ['rule_ids' => [(int) $discount->id, 999999999], 'rule_count' => 2, 'discount_percent' => '60.00']],
    ]);
    $check(
        'SW4 ★ the page names the rule, and the listed rules in their place, in its reader\'s language',
        [$rows[0]['rule']['name'] ?? null, array_keys($rows[1]['detail']), $rows[1]['detail']['rules'] ?? null],
        [$discount->name, ['rules', 'rule_count', 'discount_percent'], $discount->name . ', #999999999'],
    );

    // ── SW5 ───────────────────────────────────────────────────────────────────
    echo "SW5 the Dashboard's best seller\n";
    // A product of the run's own, in the copies: published, tracking stock, 2 left under a mark of 5, named in
    // every content language, and one line of an order of today in the shop's currency that earned more than any
    // product of the shop did.
    $now = gmdate('Y-m-d H:i:s');
    $tag = 'SW5' . bin2hex(random_bytes(4));
    $product = (object) [
        'sku' => $tag, 'state' => 1, 'manage_stock' => 1, 'stock_low' => 5, 'available_quantity' => 2, 'id_category_default' => 0,
        'meta_data' => '{}', 'layouts' => '{}', 'modified' => $now,
    ];
    $db->insertObject('#__alfa_items', $product, 'id');
    $names = [];

    foreach ($db->setQuery('SHOW TABLES LIKE ' . $db->quote(str_replace('_', '\\_', $p . 'alfa_items_') . '%'))->loadColumn() ?: [] as $table) {
        if (preg_match('/^alfa_items_([a-z]{2,3}_[a-z]{2,3})$/', substr((string) $table, \strlen($p)), $parts) === 1) {
            // Keyed as a kept name keys its languages (MultilingualHelper::normaliseTag()).
            $names[$parts[1]] = $name = 'Stored words ' . $tag . ' ' . $parts[1];
            $productName = (object) ['id_item' => (int) $product->id, 'name' => $name, 'alias' => strtolower($tag . '-' . str_replace('_', '-', $parts[1]))];
            $db->insertObject('#__' . substr((string) $table, \strlen($p)), $productName);
        }
    }

    $currency = Currency::getDefault();
    $order = (object) [
        'reference' => $tag, 'customer_name' => 'Stored words ' . $tag, 'customer_email' => 'test@easylogic.gr', 'customer_is_guest' => 1,
        'source' => 'admin', 'state' => 1, 'id_order_status' => (int) OrderStatusHelper::getInitialId(), 'id_currency' => (int) $currency->getId(),
        'currency_scale' => $currency->getDecimalPlaces(), 'id_payment_currency' => (int) $currency->getId(), 'created' => $now, 'created_by' => 0, 'modified' => $now,
    ];
    $db->insertObject('#__alfa_orders', $order, 'id');
    $line = (object) [
        'id_item' => (int) $product->id, 'id_order' => (int) $order->id, 'id_shipment_method' => 0, 'name' => json_encode($names), 'sku' => $tag,
        'quantity' => 1, 'total_price_tax_incl' => '99999999.99', 'total_price_tax_excl' => '99999999.99',
    ];
    $db->insertObject('#__alfa_order_items', $line, 'id');

    $bestseller = (new DashboardStatsService(DashboardPeriod::DEFAULT_DAYS))->signal(key: 'bestseller');
    $byLanguage = (array) ($bestseller['extra']['name']['ml'] ?? []);
    $check('SW5 the run\'s product is the best seller running low, 2 left', [(int) ($bestseller['extra']['id'] ?? 0), (int) ($bestseller['count'] ?? -1)], [(int) $product->id, 2]);
    $check('SW5 ★ kept named in every content language', [\is_array($bestseller['extra']['name'] ?? null), $byLanguage !== [] && array_diff_assoc($byLanguage, $names) === []], [true, true]);
    $check('SW5 ★ read in the reader\'s content language', NotificationText::readParameter($bestseller['extra']['name'] ?? ''), (string) ($byLanguage[MultilingualHelper::normaliseTag(tag: $app->getLanguage()->getTag())] ?? $byLanguage[MultilingualHelper::getDefaultLanguageTag()] ?? reset($byLanguage)));

    // ── SW6 ───────────────────────────────────────────────────────────────────
    echo "SW6 where a job loads the administrator language\n";
    $loads = [];

    foreach (['Stored/StoredResultJob.php', 'Task/Job/PriceAuditJob.php', 'Task/Job/StockAuditJob.php', 'Task/Job/ReconciliationJob.php', 'Task/Job/DashboardFiguresJob.php', 'Task/Job/SetupChecklistJob.php'] as $file) {
        $loads[$file] = substr_count((string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Service/' . $file), "->load('com_alfa', JPATH_ADMINISTRATOR)");
    }

    $check('SW6 only the setup checklist\'s job loads it, for its plugins\' steps', $loads, ['Stored/StoredResultJob.php' => 0, 'Task/Job/PriceAuditJob.php' => 0, 'Task/Job/StockAuditJob.php' => 0, 'Task/Job/ReconciliationJob.php' => 0, 'Task/Job/DashboardFiguresJob.php' => 0, 'Task/Job/SetupChecklistJob.php' => 1]);
} finally {
    $db->transactionRollback();
    ProcessSeam::unseal();
}

echo "census\n";
$counted = BackgroundTables::judge(before: $shopBefore, after: $shopCensus(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'census');
$check('every table holds exactly the rows it held (' . \count($shopBefore) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('the run\'s rows are found where they are, in its copies of these tables, by the read of the shop\'s below', $runner->found(), ['alfa_meta', 'alfa_tasks']);
$check('★ no row of the run\'s is in the shop\'s queue, its bells or its facts, which the shop writes too', $runner->left(arm: 'census'), []);
$check('★ no shop row was changed, and nothing written outside this process\'s copies', ProcessSeam::untouched(), []);

echo "\nstored words: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
