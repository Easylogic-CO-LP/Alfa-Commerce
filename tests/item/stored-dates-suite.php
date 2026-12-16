<?php

/**
 * A PRODUCT WRITTEN BY CODE IS SAVED IN EVERY LANGUAGE, AND ITS STORED DATES COME OUT AS THEY WENT IN.
 *
 * Build 102, the administrator in Greek: the Products list's price window answered error 500, "Invalid field: Modified
 * Date", and saved nothing. The window saves through ItemWriteService, which lays the stored product back and sends it
 * through the item form; the form's calendars read the date order of the operator's language (d-m-Y in Greek), and
 * Joomla's field throws on the stored 2026-12-14 10:00:00. In English the two orders are the same, so no suite saw it.
 *
 *   [SD1] ★ a price, a stock figure and a publishing date written by code, as the price and the stock windows and an
 *         importer write them, under a language whose calendars are d-m-Y and under en-GB, the user's time zone not UTC:
 *         each is saved. A date the code gives with no offset is the user's time, one with Z is that moment.
 *   [SD2] ★ every stored date the write does not name is as it was: the publishing dates, New until, the own labels'
 *         periods and the price rows' periods.
 *   [SD3] ★ after it, in the same request, the edit screen's form still reads what the operator types in their own
 *         order, in the form and in the own labels' rows, as the time of their zone.
 *   [SD4] ★ the REST API's writes read every calendar of a form so, not the publishing dates alone: each kind of record
 *         whose form has calendars takes its stored dates back under a d-m-Y language, and what the form's rules refuse
 *         is named and not a date's order.
 *   [SD6] ★ a list's date filter, whose calendars no form filters: a day picked under a d-m-Y language is the list's bound
 *         (the Sales documents list read none), and a preset (Today) posted back with its two calendars stays the preset.
 *   [SD5] ★ one way: no other code turns a calendar's order, and every calendar of a form that no screen posts is read
 *         through it.
 *   [T1]  every table holds exactly the rows it held, read on a second connection; no row of the shop's changed.
 *
 * Fixtures: one product per language of the run's own, and one stock location, the only one enabled, written in this
 * process's copies of the catalogue and the inventory (harness HeldCatalogue), the work sealed: the shop's own stock
 * locations, one or several, decide nothing. The d-m-Y language is the process's own English with Greek's two date
 * formats, so the suite needs no second language installed.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/stored-dates-suite.php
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
use Alfa\Component\Alfa\Administrator\Helper\StoredValues;
use Alfa\Component\Alfa\Administrator\Model\AlfaAdminModel;
use Alfa\Component\Alfa\Administrator\Model\Traits\HasDateRangeFilterTrait;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemLabels;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemWriteService;
use Alfa\Component\Alfa\Administrator\Service\FormRefusals;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\SubformField;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;

$harness = JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/';
require_once $harness . 'BackgroundTables.php';
require_once $harness . 'MailOff.php';
require_once $harness . 'HeldCatalogue.php';
require_once $harness . 'OwnCatalogue.php';
require_once $harness . 'OwnShop.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$english = Language::getInstance('en-GB');
Factory::$language = $english;
$app->loadLanguage($english);
$english->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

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

echo "A product written by code is saved in every language, its stored dates as they were\n", str_repeat('=', 70), "\n";

$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();
$run = strtoupper(bin2hex(random_bytes(3)));
$tags = $db->setQuery("SELECT lang_code FROM `{$p}languages` WHERE published = 1")->loadColumn() ?: [MultilingualHelper::getDefaultLanguageTag()];
$defaultKey = MultilingualHelper::normaliseTag(tag: MultilingualHelper::getDefaultLanguageTag());
$factory = $app->bootComponent('com_alfa')->getMVCFactory();

// The date orders: English as Joomla ships it, and Greek's two formats on the same language.
$strings = new ReflectionProperty(Language::class, 'strings');
$shipped = $strings->getValue($english);
$orders = [
    'en-GB' => ['DATE_FORMAT_FILTER_DATETIME' => 'Y-m-d H:i:s', 'DATE_FORMAT_FILTER_DATE' => 'Y-m-d'],
    'd-m-Y' => ['DATE_FORMAT_FILTER_DATETIME' => 'd-m-Y H:i:s', 'DATE_FORMAT_FILTER_DATE' => 'd-m-Y'],
];
$speak = static function (string $order) use ($strings, $english, $orders): void {
    $strings->setValue($english, $orders[$order] + $strings->getValue($english));
};

// Every kind of record whose edit form has calendars, with a stored date for each of them.
$kinds = ['Cartrule', 'Category', 'Currency', 'Discount', 'Formfield', 'Label', 'Manufacturer', 'Orderstatus', 'Pagesection', 'Payment', 'Shipment', 'Tax'];
$api = [];
$lists = [];
$offset = $app->get('offset');
$dates = static fn (): array => [
    'publish_up' => '2026-12-01 10:00:00', 'publish_down' => '2027-01-31 22:00:00', 'new_until' => '2026-12-28 21:30:00',
    'label' => ['2026-12-02 09:00:00', '2026-12-24 18:00:00'], 'price' => ['2026-11-30 08:00:00', '2027-02-01 06:00:00'],
];
$result = [];

HeldCatalogue::engage($db);
// One enabled stock location, the run's own, in this process's copy: the plain stock figure written below stands for
// one location, and is refused on a product of a shop that keeps stock at several.
$db->setQuery("UPDATE `{$p}alfa_inventory_locations` SET state = 0, is_default = 0")->execute();
$location = ProcessSeam::insert('alfa_inventory_locations', [
    'title' => 'SD location ' . $run, 'location_type' => 'physical', 'capabilities' => 'storage,fulfillment', 'kind' => 'warehouse',
    'is_default' => 1, 'state' => 1, 'ordering' => 1, 'created' => gmdate('Y-m-d H:i:s'),
]);
ProcessSeam::seal();

try {
    $app->loadIdentity(new User(OwnShop::superUser($db, 'stored-dates')));
    // The user's and the site's time zone, two hours from UTC in December.
    $app->set('offset', 'Europe/Athens');
    $category = OwnCatalogue::category($db, name: 'SD category ' . $run);
    $model = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);

    /** What the database holds of a product's dates, in the shape of $dates(). */
    $held = static function (int $id) use ($db, $p): array {
        $row = $db->setQuery("SELECT publish_up, publish_down, new_until, label_settings FROM `{$p}alfa_items` WHERE id = {$id}")->loadAssoc();
        $own = ItemLabels::settingsOf($row['label_settings'] ?? null)['own'][0] ?? [];
        $price = $db->setQuery("SELECT publish_up, publish_down FROM `{$p}alfa_items_prices` WHERE item_id = {$id} ORDER BY id", 0, 1)->loadRow() ?: [];

        return ['publish_up' => $row['publish_up'], 'publish_down' => $row['publish_down'], 'new_until' => $row['new_until'],
            'label' => [$own['publish_up'] ?? null, $own['publish_down'] ?? null], 'price' => $price];
    };

    foreach (array_keys($orders) as $order) {
        // Made in English, its dates then written as a shop holds them.
        $speak('en-GB');
        $names = [];

        foreach ($tags as $tag) {
            $key = MultilingualHelper::normaliseTag(tag: (string) $tag);
            $names += ['name_' . $key => 'SD ' . $order . ' ' . $run, 'alias_' . $key => 'sd-' . strtolower($order . '-' . $run) . '-' . $key];
        }

        $made = ItemWriteService::create()->with($names + ['state' => 1, 'sku' => 'SD-' . $run . '-' . $order, 'categories' => [$category], 'id_category_default' => $category,
            'manage_stock' => 1, 'prices' => [['value' => '10.00', 'price_status' => '1', 'override_type' => 'start']]])->save();

        if (!$made->saved) {
            throw new RuntimeException('the product was not made: ' . implode(' ', $made->refusals));
        }

        $id = $made->id;
        $stored = $dates();
        ProcessSeam::update('alfa_items', ['publish_up' => $stored['publish_up'], 'publish_down' => $stored['publish_down'], 'new_until' => $stored['new_until'],
            'label_settings' => ItemLabels::settingsPosted(newCorner: '', own: [['name' => [$defaultKey => 'Dated'], 'publish_up' => $stored['label'][0], 'publish_down' => $stored['label'][1]]])], ['id' => $id]);
        ProcessSeam::update('alfa_items_prices', ['publish_up' => $stored['price'][0], 'publish_down' => $stored['price'][1]], ['item_id' => $id]);
        $speak($order);
        $priceRow = (array) $db->setQuery("SELECT * FROM `{$p}alfa_items_prices` WHERE item_id = {$id}")->loadAssoc();
        $answers = [];

        // The price window's write, the stock window's, and an importer's dates.
        foreach ([
            'price' => ['prices' => [['value' => '26.50', 'price_status' => '1'] + $priceRow]],
            'stock' => ['stock' => '7'],
            'date' => ['publish_down' => '2027-02-10 12:00:00'],
            'moment' => ['publish_down' => '2027-02-11T12:00:00Z'],
        ] as $what => $data) {
            try {
                $write = ItemWriteService::change($id)->with($data)->save();
                $answers[$what] = $write->saved ? 'saved' : implode(' ', $write->refusals);
            } catch (Throwable $e) {
                $answers[$what] = $e::class . ': ' . $e->getMessage();
            }

            $answers[$what . ' dates'] = $held($id);
        }

        $answers['figures'] = [
            (float) $db->setQuery("SELECT value FROM `{$p}alfa_items_prices` WHERE item_id = {$id}")->loadResult(),
            (float) $db->setQuery("SELECT stock FROM `{$p}alfa_items` WHERE id = {$id}")->loadResult(),
            array_map('floatval', $db->setQuery("SELECT location_id, quantity FROM `{$p}alfa_inventory_stock` WHERE item_id = {$id}")->loadAssocList('location_id', 'quantity') ?: []),
        ];

        // The edit screen's form after it: a moment typed in the operator's order, in the form and in a subform's row.
        $typed = static fn (string $day): string => $order === 'd-m-Y' ? implode('-', array_reverse(explode('-', $day))) . ' 15:00:00' : $day . ' 15:00:00';
        $form = $model->getForm(data: ['id' => $id], loadData: false);
        $rows = $form instanceof Form ? $form->getField('own_labels') : false;
        $answers['screen'] = [
            $form instanceof Form ? ($form->filter(['publish_up' => $typed('2026-12-20')])['publish_up'] ?? null) : 'no form',
            $rows instanceof SubformField ? ($rows->loadSubForm()->filter(['publish_up' => $typed('2026-12-21')])['publish_up'] ?? null) : 'no rows',
        ];
        $result[$order] = $answers;
    }

    // The other kinds, as the REST API validates them: their calendars given the stored text.
    $speak('d-m-Y');

    foreach ($kinds as $kind) {
        $kindModel = $factory->createModel($kind, 'Administrator', ['ignore_request' => true]);
        $form = $kindModel instanceof AlfaAdminModel ? $kindModel->getForm([], false) : null;

        if (!$form instanceof Form) {
            $api[$kind] = 'no form';

            continue;
        }

        $calendars = array_map(static fn (SimpleXMLElement $field): string => (string) $field['name'], array_values(array_filter(
            $form->getXml()->xpath('//field[@type="calendar"][not(ancestor::field)]') ?: [],
            static fn (SimpleXMLElement $field): bool => strtolower((string) $field['filter']) !== 'unset',
        )));

        try {
            // A write by code, laying the record's dates back: the form's other rules may refuse it, never a date. Then
            // the form as the REST API loads it, its refusals named. Nothing is saved.
            $data = array_fill_keys($calendars, '2026-12-14 10:00:00');
            $kindModel->takesStoredValues(laidBack: $calendars);
            $kindModel->validate($form, $data);
            StoredValues::always(form: $form);
            $refusals = FormRefusals::of(form: $form, data: $data);
            $api[$kind] = [$calendars !== [], array_values(array_filter($refusals, static fn ($refusal): bool => \in_array(ltrim($refusal->pointer, '/'), $calendars, true)))];
        } catch (Throwable $e) {
            $api[$kind] = $e::class . ': ' . $e->getMessage();
        }
    }
    // A list's window, as the lists resolve it, over two requests of one session.
    $session = $app->getSession();
    $session->set('registry', new Registry());

    foreach ([false, true] as $dateOnly) {
        $list = new class () {
            use HasDateRangeFilterTrait;

            public string $context = 'com_alfa.storeddates';

            /** @var array<string, string> */
            public array $state = [];

            public function setState(string $name, string $value): void
            {
                $this->state[str_replace('filter.date_', '', $name)] = $value;
            }

            /** @param array<string, string> $filter What the list's form posts. */
            public function asked(array $filter, bool $dateOnly): array
            {
                Factory::getApplication()->getInput()->set('filter', $filter);
                $this->resolveDateRangeFilter(dateOnly: $dateOnly);

                return $this->state;
            }
        };
        $list->context .= $dateOnly ? '.day' : '.time';
        $time = $dateOnly ? '' : ' 00:00:00';
        $picked = $list->asked(['date_range' => '', 'date_start' => '14-12-2026' . $time, 'date_end' => ''], $dateOnly);
        $preset = $list->asked(['date_range' => 'today', 'date_start' => '14-12-2026' . $time, 'date_end' => ''], $dateOnly);
        // The calendars as the list's form draws them again, posted with the next page.
        $drawn = static fn (string $bound): string => (new DateTimeImmutable($bound))->format($dateOnly ? 'd-m-Y' : 'd-m-Y H:i:s');
        $again = $list->asked(['date_range' => 'today', 'date_start' => $drawn($preset['start']), 'date_end' => $drawn($preset['end'])], $dateOnly);
        $lists[$dateOnly ? 'days' : 'times'] = [$picked['start'], $preset['range'], $again === $preset];
    }
} catch (Throwable $e) {
    $check('the run went through', $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
} finally {
    $strings->setValue($english, $shipped);
    $app->set('offset', $offset);
    ProcessSeam::unseal();
}

foreach ($result as $order => $answers) {
    echo "\n{$order}\n";
    $check("[SD1] ★ {$order}: the price, the stock figure and the publishing date are saved", [$answers['price'], $answers['stock'], $answers['date'], $answers['moment'], $answers['figures']], ['saved', 'saved', 'saved', 'saved', [26.5, 7.0, [$location => 7.0]]]);
    $check("[SD1] ★ {$order}: a date given with no offset is the user's time, one with Z that moment", [$answers['date dates']['publish_down'], $answers['moment dates']['publish_down']], ['2027-02-10 10:00:00', '2027-02-11 12:00:00']);
    $check("[SD2] ★ {$order}: after the price and after the stock every stored date is as it was", [$answers['price dates'], $answers['stock dates']], [$dates(), $dates()]);
    $check("[SD2] ★ {$order}: after a write of one date the others are as they were", array_diff_key($answers['moment dates'], ['publish_down' => 0]), array_diff_key($dates(), ['publish_down' => 0]));
    $check("[SD3] ★ {$order}: the edit screen still reads the operator's order and time zone, in the form and in the own labels' rows", $answers['screen'], ['2026-12-20 13:00:00', '2026-12-21 13:00:00']);
}

echo "\nthe other records\n";
$check('[SD4] ★ each form with calendars takes its stored dates under a d-m-Y language', $api, array_fill_keys($kinds, [true, []]));

echo "\nthe lists' date filters\n";
$check('[SD6] ★ a day picked is the bound in every language\'s order; Today posted back with its calendars stays Today', $lists, [
    'times' => ['2026-12-14 00:00:00', 'today', true], 'days' => ['2026-12-14', 'today', true],
]);

// [SD5] One way, read in the code.
$root = JPATH_ADMINISTRATOR . '/components/com_alfa/src';
$turns = [];
$refusing = [];

foreach ([$root, JPATH_ROOT . '/api/components/com_alfa/src', JPATH_ROOT . '/components/com_alfa/src'] as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        $code = $file->getExtension() === 'php' ? (string) file_get_contents($file->getPathname()) : '';

        if (preg_match("/setFieldAttribute\\([^)]*'translateformat'|\\['translateformat'\\]\\s*=[^=]/", $code) === 1) {
            $turns[] = $file->getBasename();
        }
    }
}

$check('[SD5] ★ one class turns a calendar\'s order', $turns, ['StoredValues.php']);
$writer = (string) file_get_contents($root . '/Service/Catalog/ItemWriteService.php');
$apiRoot = JPATH_ROOT . '/api/components/com_alfa/src/Controller/';
$check('[SD5] the REST API\'s writes, its copy of a product and the lists it lays back say so too', [
    preg_match("/isClient\\('api'\\)\\) \\{\\s*StoredValues::always\\(form: \\\$form\\);/", (string) file_get_contents($root . '/Model/AlfaAdminModel.php')),
    preg_match('/takesStoredValues\(laidBack: array_keys\(\$data\)\);\s*\$valid = \$writer->validate\(/', (string) file_get_contents($apiRoot . 'ItemsController.php')),
    preg_match('/\$model->takesStoredValues\(laidBack: \$fields\);/', (string) file_get_contents($apiRoot . 'HasApiGuards.php')),
], [1, 1, 1]);
$check('[SD5] the product\'s write by code says its dates are stored ones before it validates', preg_match('/takesStoredValues\(laidBack: \$laidBack\);\s*\$valid = \$model->validate\(/', $writer), 1);

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no row of the shop\'s changed', ProcessSeam::untouched(), []);

echo "\nstored dates: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
