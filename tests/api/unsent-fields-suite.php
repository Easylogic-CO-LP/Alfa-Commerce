<?php

/**
 * A SAVE THAT CHANGES ONE THING LEAVES EVERY FIELD NOBODY SENT AS THE RECORD HOLDS IT.
 *
 * A product's price changed in the Products list's window by a Manager took the video out of the product's own page
 * section, which a Super User had written: the save laid the stored section back and sent it through the form, and the
 * form's text filter judged it by the groups of the one who changed the price. A name holding "<" was cut there the
 * same way, whoever saved, and an empty text took its field's default. Joomla's text filters judge what a person sends,
 * in the fields that person sends; a value laid back from the record was judged when it was written.
 *
 *   [UF1] ★ over the REST API, each kind of record with its texts holding what a stricter filter takes out (an iframe,
 *         a "<"), its colours empty: a PATCH of one other field by a Manager and by an Administrator, on the text
 *         filters of a new Joomla site, is made and changes that field alone: every other column, text, list and row of
 *         the record is as it was.
 *   [UF2] ★ the Products list's price window and stock window, saved by the same two: the figure is saved and nothing
 *         else of the product changes. The price row's period, a winter and a summer moment, is posted as the window
 *         draws it for the person, in that person's time zone, and is stored as it was.
 *   [UF3] ★ a product changed by code (ItemWriteService::change()), and one copied over the REST API: every text as it
 *         was.
 *   [UF4] ★ no hole: a Manager who sends a text has it filtered by the Manager's own groups, beside fields laid back in
 *         the same save, over the REST API and by code; a Super User's is kept.
 *   [UF5] ★ what a plugin is asked to judge (the validate event) is what the save writes; a field the form drops
 *         (filter="unset") stays dropped when it is laid back.
 *   [UF6] ★ a customer's saved address, an order and its delivery details: a PATCH of one field keeps the others as
 *         they are.
 *   [UF7] the lists' quick edits, their Unpublish and their Batch write the cell they name and nothing else.
 *   [T1]  every table of the shop's holds exactly the rows it held, read on a second connection; no statement of the
 *         run named a table outside its prefix.
 *
 * The run works on tables of its own (harness IsolatedRun), dropped at its end: its accounts, its records, its text
 * filters and its permissions are rows of the run's. The two people's accounts carry a time zone of their own, other
 * than UTC, whatever the site's is. Every REST call is a whole request of Joomla's API in a process of its own (harness
 * ApiCall).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/api/unsent-fields-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or \define('_JEXEC', 1);
\defined('JPATH_BASE') or \define('JPATH_BASE', getcwd());
\defined('JDEBUG') or \define('JDEBUG', false);

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

$harness = JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/';
require_once $harness . 'IsolatedRun.php';
require_once $harness . 'BackgroundTables.php';
require_once $harness . 'ApiCall.php';
require_once $harness . 'MailOff.php';
require_once $harness . 'SiteTemplate.php';

use Alfa\Component\Alfa\Administrator\Controller\CategoryController;
use Alfa\Component\Alfa\Administrator\Controller\ItemController;
use Alfa\Component\Alfa\Administrator\Event\Admin\AdminValidateEvent;
use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemWriteService;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PriceRowDates;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Input\Input;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database (harness IsolatedRun): the component's tables and Joomla's configuration
// with the shop's rows, people's and orders' empty, then Joomla's other tables.
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zunsent', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();
$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();

// On the run: the text filters of a new Joomla site, and a Manager who may use the API and every screen of the
// component (an Administrator has a Manager's permissions).
$manager = 6;
$administrator = 7;
$list = static fn (string $type): array => ['filter_type' => $type, 'filter_tags' => '', 'filter_attributes' => ''];
$filters = [1 => $list('NH'), 9 => $list('NH'), 2 => $list('NH'), 6 => $list('BL'), 7 => $list('BL'), 3 => $list('BL'), 4 => $list('BL'), 5 => $list('BL'), 8 => $list('NONE')];
$params = static function (string $where, array $set) use ($db, $p): void {
    $stored = json_decode((string) $db->setQuery("SELECT params FROM `{$p}extensions` WHERE {$where}")->loadResult(), true);
    $db->setQuery("UPDATE `{$p}extensions` SET enabled = 1, params = " . $db->quote((string) json_encode($set + (\is_array($stored) ? $stored : []))) . " WHERE {$where}")->execute();
};
$params("element = 'com_config' AND type = 'component'", ['filters' => $filters]);
// One enabled stock location, the run's own: a plain stock figure stands for one location.
$db->setQuery("UPDATE `{$p}alfa_inventory_locations` SET state = 0, is_default = 0")->execute();
$location = (object) ['title' => 'UF location', 'location_type' => 'physical', 'capabilities' => 'storage,fulfillment', 'kind' => 'warehouse',
    'is_default' => 1, 'state' => 1, 'ordering' => 1, 'created' => gmdate('Y-m-d H:i:s')];
$db->insertObject('#__alfa_inventory_locations', $location, 'id');
$params("folder = 'user' AND element = 'token'", ['allowedUserGroups' => [$manager, $administrator, 8]]);
$db->setQuery("UPDATE `{$p}extensions` SET enabled = 1 WHERE (folder = 'api-authentication' AND element = 'token') OR (folder = 'webservices' AND element = 'alfa')")->execute();
$grant = static function (string $asset, array $actions) use ($db, $p, $manager): void {
    $rules = json_decode((string) $db->setQuery("SELECT rules FROM `{$p}assets` WHERE name = " . $db->quote($asset))->loadResult(), true);
    $rules = \is_array($rules) ? $rules : [];

    foreach ($actions as $action) {
        $rules[$action] = [$manager => 1] + (array) ($rules[$action] ?? []);
    }

    $db->setQuery("UPDATE `{$p}assets` SET rules = " . $db->quote((string) json_encode($rules)) . ' WHERE name = ' . $db->quote($asset))->execute();
};
$access = simplexml_load_file(JPATH_ADMINISTRATOR . '/components/com_alfa/access.xml');
$actions = array_map('strval', $access->xpath('//action/@name') ?: []);
$grant('root.1', ['core.login.api', 'core.login.admin']);
$grant('com_alfa', array_values(array_diff($actions, ['core.admin'])));

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('lib_joomla', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
MailOff::engage();
// The price window's calendar fields are drawn with the administrator's document and template.
$app->loadDocument();
SiteTemplate::pin($app);

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

// The census's own connection: the run's tables as committed; the shop's are counted on it by the shop's prefix.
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

echo "A save that changes one thing leaves every field nobody sent as it was\n", str_repeat('=', 70), "\n";

/**
 * A list controller with the quick edit's JSON body handed in and its answer kept, instead of read from php://input and
 * sent with the application closed. Everything between those two edges is the production controller.
 */
trait UnsentFieldsProbe
{
    /** @var array<string, mixed> The JSON body the quick edit reads. */
    public array $body = [];

    /** @var array<string, mixed>|null What it answered. */
    public ?array $response = null;

    protected function readInlineJsonBody(): array
    {
        return $this->body;
    }

    protected function sendInlineJson(bool $success, string $message, ?array $data = null): void
    {
        $this->response = ['success' => $success, 'message' => $message, 'data' => $data];
    }
}

final class UnsentFieldsItemProbe extends ItemController
{
    use UnsentFieldsProbe;

    protected $option = 'com_alfa';
    protected $context = 'item';
    protected $view_item = 'item';
}

final class UnsentFieldsCategoryProbe extends CategoryController
{
    use UnsentFieldsProbe;

    protected $option = 'com_alfa';
    protected $context = 'category';
    protected $view_item = 'category';
}

$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$before = $census();
$run = 'UF' . strtoupper(bin2hex(random_bytes(3)));
$secret = (string) $app->get('secret');
$super = ApiCall::open($isolated->db, $secret);
$people = ['a Manager' => OwnShop::account($db, 'unsent-manager', [$manager]), 'an Administrator' => OwnShop::account($db, 'unsent-admin', [$administrator])];
// Their time zone, in their own accounts: UTC-5 in winter and UTC-4 in summer.
$timeZone = 'America/New_York';
$db->setQuery("UPDATE `{$p}users` SET params = " . $db->quote((string) json_encode(['timezone' => $timeZone])) . ' WHERE id IN (' . implode(',', $people) . ')')->execute();
$calls = array_map(static fn (int $id): ApiCall => ApiCall::signedIn($db, $secret, $id), $people);
$languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());
/** A person at the screens, as Joomla's text filters read one: the application's and the session's. */
$signIn = static function (int $userId) use ($app): void {
    $user = new User($userId);
    $app->loadIdentity($user);
    $app->getSession()->set('user', $user);
};

// What a stricter filter takes out: a video, and a "<" that is no tag.
$video = '<p>Watch</p><iframe src="https://www.youtube.com/embed/x" width="560" height="315"></iframe>';
$less = '5 < 6 ' . $run;

/** The run's columns by table, without the prefix. */
$columns = [];

foreach ($oracle->setQuery('SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE ' . $db->quote(str_replace('_', '\\_', $p) . 'alfa\\_%') . ' ORDER BY ORDINAL_POSITION')->loadObjectList() as $one) {
    $columns[substr((string) $one->t, \strlen($p))][] = (string) $one->c;
}

// Housekeeping a save writes by its nature: who and when, the lock, the marks of the catalogue's rebuild.
$kept = ['modified', 'modified_by', 'checked_out', 'checked_out_time', 'projection_dirty_at', 'commerce_changed_at', 'version'];

/**
 * Everything the run's tables hold of a record: its row, its texts per language and every row that names it, each line
 * a table and its values. Rows a save deletes and writes again are compared without their own ids.
 */
$facts = static function (string $table, int $id, array $keys) use ($oracle, $columns, $kept, $p): array {
    $lines = [];

    foreach ($columns as $name => $has) {
        // What is rebuilt from the catalogue, and a product's sections, read by their own service.
        if ($name !== $table && preg_match('/^alfa_(search_|price_|items_price_index|places_tree|projection|outbound|work_|task|meta|item_sections)/', $name) === 1) {
            continue;
        }

        $wheres = $name === $table ? ['id'] : array_values(array_intersect($has, $keys));

        foreach ($wheres as $where) {
            foreach ($oracle->setQuery('SELECT * FROM ' . $oracle->quoteName($p . $name) . ' WHERE ' . $oracle->quoteName($where) . ' = ' . $id)->loadAssocList() ?: [] as $index => $row) {
                $row = array_diff_key($row, array_flip($name === $table ? $kept : [...$kept, 'id']));

                foreach ($row as $column => $value) {
                    $lines[$name . '[' . $index . '].' . $column] = $value;
                }
            }
        }
    }

    return $lines;
};

/** What differs between two readings: the place, what it held and what it holds. */
$changes = static function (array $was, array $is): array {
    $out = [];

    foreach (array_keys($was + $is) as $place) {
        if (($was[$place] ?? null) !== ($is[$place] ?? null) || \array_key_exists($place, $was) !== \array_key_exists($place, $is)) {
            $out[$place] = [$was[$place] ?? '(none)', $is[$place] ?? '(gone)'];
        }
    }

    ksort($out);

    return $out;
};

/** Write texts straight to a record, as it holds them: its row's columns, and its language tables'. */
$hold = static function (string $table, int $id, array $row, array $texts, string $key) use ($db, $languages, $columns): void {
    if ($row !== []) {
        $object = (object) (['id' => $id] + $row);
        $db->updateObject('#__' . $table, $object, 'id');
    }

    foreach ($texts === [] ? [] : $languages as $language) {
        $name = $table . '_' . $language;

        if (!isset($columns[$name])) {
            throw new RuntimeException("no table {$name}");
        }

        $object = (object) ([$key => $id] + $texts);
        $db->updateObject('#__' . $name, $object, $key);
    }
};

$named = static fn (string $name, array $more = []): array => ['translations' => array_fill_keys($languages, ['name' => $name] + $more)];
$made = static function (array $answer, string $what): int {
    $id = (int) ($answer['json']['data']['id'] ?? 0);

    if ($answer['status'] !== 201 || $id <= 0) {
        throw new RuntimeException("{$what} was not made: " . $answer['status'] . ' ' . ApiCall::errorTitle($answer) . ' ' . json_encode($answer['json']['errors'][0]['source'] ?? ''));
    }

    return $id;
};
$post = static fn (string $route, array $body): int => $made($super->request('POST', 'v1/alfa/' . $route, $body), $route);

/**
 * The records: by the API's name, the body that makes one, its table, its key in its language tables and in the tables
 * that name it, what it then holds in its row and in its texts, and the one field a PATCH changes.
 */
$code = static fn (): string => 'Q' . chr(random_int(65, 90)) . chr(random_int(65, 90));
// Two letters no country of the run has.
$codes = array_map('strval', $db->setQuery("SELECT code2 FROM `{$p}alfa_places`")->loadColumn() ?: []);
$two = (string) (array_values(array_diff(array_map(static fn (string $letter): string => 'Q' . $letter, range('A', 'Z')), $codes))[0] ?? 'QZ');
$records = [
    'categories' => [$named('C') + ['parent_id' => 0, 'state' => 1], 'alfa_categories', 'id_category', ['category_id'],
        [], ['name' => $less, 'desc' => $video . $less, 'meta_title' => $less, 'meta_desc' => $less], ['ordering' => 41]],
    'manufacturers' => [$named('M') + ['state' => 1], 'alfa_manufacturers', 'id_manufacturer', ['manufacturer_id'],
        ['website' => 'example.com/a b'], ['name' => $less, 'desc' => $video, 'meta_title' => $less], ['ordering' => 41]],
    'labels' => [$named('L') + ['state' => 1], 'alfa_labels', 'id_label', ['label_id'],
        ['bg' => '', 'color' => '', 'class' => 'a<b'], ['name' => $less], ['ordering' => 41]],
    'pagesections' => [['translations' => array_fill_keys($languages, ['title' => 'S', 'body' => '<p>s</p>'])] + ['state' => 1], 'alfa_page_sections', 'id_page_section', ['page_section_id', 'section_id'],
        [], ['title' => $less, 'body' => $video . $less], ['ordering' => 41]],
    'itemfields' => [$named('F') + ['type' => 'choice', 'state' => 1], 'alfa_item_fields', 'id_item_field', ['item_field_id'],
        [], ['name' => $less, 'description' => $video], ['ordering' => 41]],
    'currencies' => [['name' => 'Q', 'code' => $code(), 'number' => 989, 'symbol' => 'Q', 'state' => 0], 'alfa_currencies', '', ['currency_id'],
        ['name' => $less, 'symbol' => '<', 'decimal_separator' => ',', 'thousand_separator' => ''], [], ['ordering' => 41]],
    'taxes' => [$named('T') + ['value' => 5, 'state' => 0], 'alfa_taxes', 'id_tax', ['tax_id'],
        [], ['name' => $less, 'desc' => $video], ['value' => 6]],
    'discounts' => [$named('D') + ['value' => 5, 'state' => 0], 'alfa_discounts', 'id_discount', ['discount_id'],
        ['desc' => $video, 'tag_bg' => '', 'tag_color' => '', 'tag_class' => 'a<b'], ['name' => $less, 'name_customer' => $less], ['value' => 6]],
    'cartrules' => [$named('R') + ['value' => 5, 'state' => 0], 'alfa_cart_rules', 'id_cart_rule', ['cart_rule_id', 'rule_id'],
        ['description' => $less], ['name' => $less, 'name_customer' => $less], ['priority' => 41]],
    'places' => [$named('P') + ['parent_id' => 0, 'state' => 0, 'code2' => $two, 'code3' => $two . 'Q'], 'alfa_places', 'id_place', ['place_id'],
        ['source_record' => $less], ['name' => $less], ['ordering' => 41]],
    'shipmentmethods' => [$named('H') + ['state' => 0, 'type' => 'standard'], 'alfa_shipments', 'id_shipment', ['shipment_id'],
        ['color' => '', 'bg_color' => ''], ['name' => $less, 'description' => $video], ['ordering' => 41]],
    'paymentmethods' => [$named('Y') + ['state' => 0, 'type' => 'standard'], 'alfa_payments', 'id_payment', ['payment_id'],
        ['color' => '', 'bg_color' => ''], ['name' => $less, 'description' => $video], ['ordering' => 41]],
    'formfieldgroups' => [['translations' => array_fill_keys($languages, ['title' => 'G'])] + ['state' => 1], 'alfa_form_field_groups', 'id_form_field_group', [],
        [], ['title' => $less, 'description' => $video . $less], ['ordering' => 41]],
    'formfields' => [['translations' => array_fill_keys($languages, ['name' => 'N', 'field_label' => 'N'])] + ['type' => 'text', 'field_name' => strtolower($run) . '_f', 'state' => 1, 'registration' => 0, 'billing' => 0, 'shipping' => 0],
        'alfa_form_fields', 'id_formfield', ['field_id'], [], ['name' => $less, 'field_label' => $video, 'field_description' => $video], ['ordering' => 41]],
    'orderstatuses' => [$named('O') + ['state' => 0], 'alfa_orders_statuses', 'id_orderstatus', ['orderstatus_id', 'status_id'],
        ['color' => '', 'bg_color' => ''], ['name' => $less, 'name_customer' => $less, 'email_positions_customer' => json_encode(['body' => $video . $less])], ['ordering' => 41]],
    'locations' => [['title' => 'W ' . $run, 'state' => 0, 'capabilities' => ['storage'], 'kind' => 'warehouse'], 'alfa_inventory_locations', 'id_inventory_location', ['location_id'],
        ['title' => $less], ['name' => $less], ['ordering' => 41]],
    'documentseries' => [['doc_type' => 'core.retail_receipt', 'code' => $run, 'title' => 'S', 'prefix' => $run . '-', 'padding' => 4, 'next_number' => 1, 'year_scoped' => 0, 'is_default' => 0, 'state' => 1, 'seller_name' => 'S'],
        'alfa_document_series', '', ['series_id'], ['title' => $less, 'seller_name' => $less, 'seller_address' => $less, 'seller_extra' => $video, 'positions' => json_encode(['en_gb' => ['header' => $video . $less]])], [], ['padding' => 5]],
    'webhooks' => [['name' => 'K', 'url' => 'https://example.com/alfa-suite-' . strtolower($run), 'topics' => ['stock'], 'state' => 0], 'alfa_outbound_consumers', '', [],
        ['name' => $less], [], ['batch_size' => 7]],
];

try {
    foreach ($records as $resource => [$body, $table, $languageKey, $keys, $row, $texts, $patch]) {
        echo "\n{$resource}\n";

        try {
            $id = $post($resource, $body);
            $keys[] = $languageKey;

            foreach ($calls as $who => $call) {
                $hold($table, $id, $row, $texts, $languageKey);
                $was = $facts($table, $id, $keys);
                $answer = $call->request('PATCH', 'v1/alfa/' . $resource . '/' . $id, $patch, raw: true);
                $field = (string) array_key_first($patch);
                $place = $table . '[0].' . $field;
                $now = $changes($was, $facts($table, $id, $keys));
                $check("[UF1] ★ {$resource}: {$who} changes {$field} alone", [$answer['status'], ApiCall::errorTitle($answer), (float) ($now[$place][1] ?? 0), array_diff_key($now, [$place => 1]), $answer['log']], [200, '', (float) $patch[$field], [], []]);
                $patch[$field]++;
            }
        } catch (Throwable $e) {
            $check("[UF1] {$resource}: reached its arms", $e::class . ': ' . $e->getMessage(), 'no Throwable');
        }
    }

    // A customer group, which Joomla makes and the component keeps a row of.
    echo "\nusergroups\n";
    $groupRow = (int) $db->setQuery("SELECT id FROM `{$p}alfa_usergroups` WHERE usergroup_id = {$manager}")->loadResult();
    $enabled = 1;

    foreach ($calls as $who => $call) {
        $was = $facts('alfa_usergroups', $groupRow, []);
        $answer = $call->request('PATCH', 'v1/alfa/usergroups/' . $groupRow, ['prices_enable' => $enabled], raw: true);
        $now = $changes($was, $facts('alfa_usergroups', $groupRow, []));
        $check("[UF1] ★ usergroups: {$who} changes prices_enable alone", [$answer['status'], ApiCall::errorTitle($answer), array_keys($now), $answer['log']], [200, '', ['alfa_usergroups[0].prices_enable'], []]);
        $enabled = 0;
    }

    // A product with every list and text of its own, made by the Super User.
    echo "\nproducts\n";
    $category = $post('categories', $named('UF category') + ['parent_id' => 0, 'state' => 1]);
    $manufacturer = $post('manufacturers', $named('UF manufacturer') + ['state' => 1]);
    $label = $post('labels', $named('UF label') + ['state' => 1]);
    $other = $post('items', $named('UF other') + ['sku' => $run . '-O', 'id_category_default' => $category, 'categories' => [$category], 'state' => 1]);
    $product = $post('items', $named('UF product') + [
        'sku' => $run, 'state' => 1, 'manage_stock' => 1, 'id_category_default' => $category, 'categories' => [$category], 'manufacturers' => [$manufacturer],
        'allowedUserGroups' => [$manager], 'related' => [['item_id' => $other]], 'labels' => [$label],
        'own_labels' => [['name' => array_fill_keys($languages, 'Own'), 'publish_up' => '2026-01-05 10:00:00', 'publish_down' => '2031-01-05 10:00:00']],
        'prices' => [['value' => '10.00', 'override_type' => 'start', 'state' => 1, 'publish_up' => '2026-01-05 10:00:00']],
        'sections' => [['title' => array_fill_keys($languages, 'Video'), 'body' => array_fill_keys($languages, '<p>v</p>')]],
        'layouts' => ['images_grid_columns' => '3'], 'meta_data' => ['robots' => 'noindex, follow'],
    ]);
    $productTexts = ['name' => $less, 'short_desc' => $video, 'full_desc' => $video . $less, 'stock_low_message' => $video, 'stock_zero_message' => $video, 'meta_title' => $less, 'meta_desc' => $less];
    // The price row's period: a moment of the winter and one of the summer, in UTC, as the table holds them.
    $period = ['publish_up' => '2026-01-05 10:00:00', 'publish_down' => '2031-07-05 10:00:00'];
    $holdProduct = static function (int $id) use ($db, $p, $hold, $productTexts, $video, $less, $run, $languages, $period): void {
        $hold('alfa_items', $id, ['sku' => $run . '<1', 'gtin' => '1<2', 'mpn' => '<', 'publish_up' => '2026-01-05 10:00:00'], $productTexts, 'id_item');
        $section = (int) $db->setQuery("SELECT id FROM `{$p}alfa_item_sections` WHERE item_id = {$id}")->loadResult();

        $db->setQuery("UPDATE `{$p}alfa_skus` SET sku = " . $db->quote($run . '<1') . " WHERE item_id = {$id}")->execute();
        $price = (object) (['item_id' => $id, 'value' => '10.00'] + $period);
        $db->updateObject('#__alfa_items_prices', $price, 'item_id');

        foreach ($languages as $language) {
            $db->setQuery("UPDATE `{$p}alfa_item_sections_{$language}` SET title = " . $db->quote($less) . ', body = ' . $db->quote($video . $less) . " WHERE id_item_section = {$section}")->execute();
        }
    };
    /** A product as the tables hold it, its own sections read by their service, without their ids. */
    $productFacts = static function (int $id) use ($facts, $oracle): array {
        $lines = $facts('alfa_items', $id, ['item_id', 'id_item']);

        foreach (ItemSections::rows(db: $oracle, itemId: $id) as $index => $row) {
            unset($row['id']);
            $lines['sections[' . $index . ']'] = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return $lines;
    };
    $holdProduct($product);
    $whole = $productFacts($product);
    $check('the product holds what the arms read: its section with the video, its label, its own label, its related product, its price, its allowed group', [
        str_contains((string) ($whole['sections[0]'] ?? ''), '<iframe'), (int) ($whole['alfa_item_labels[0].label_id'] ?? 0), str_contains((string) ($whole['alfa_items[0].label_settings'] ?? ''), 'Own'),
        (float) ($whole['alfa_items_prices[0].value'] ?? 0), (int) ($whole['alfa_items_usergroups[0].usergroup_id'] ?? 0), (int) ($whole['alfa_items_manufacturers[0].manufacturer_id'] ?? 0),
    ], [true, $label, true, 10.0, $manager, $manufacturer]);
    $weight = 3;

    foreach ($calls as $who => $call) {
        $holdProduct($product);
        $was = $productFacts($product);
        $answer = $call->request('PATCH', 'v1/alfa/items/' . $product, ['weight' => ++$weight], raw: true);
        $now = $changes($was, $productFacts($product));
        $check("[UF1] ★ items: {$who} changes weight alone", [$answer['status'], ApiCall::errorTitle($answer), (float) ($now['alfa_items[0].weight'][1] ?? 0), array_diff_key($now, ['alfa_items[0].weight' => 1]), $answer['log']], [200, '', (float) $weight, [], []]);
    }

    // The screens, in this process: each person at the controller the windows post to.
    $input = $app->getInput();
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    /** A window's Save, as its toolbar posts it: where it went back to and what it said. */
    $window = static function (string $task, int $itemId, array $jform) use ($app, $factory, $input): array {
        $input->post->set('jform', $jform);
        $input->post->set(Session::getFormToken(), '1');
        $input->set('id', $itemId);
        $app->getMessageQueue(true);
        $controller = $factory->createController('Item', 'Administrator', [], $app, $input);

        if (!$controller instanceof ItemController) {
            throw new RuntimeException('no item controller');
        }

        $controller->{$task}();
        $input->post->set('jform', []);

        return [str_contains((string) (new ReflectionProperty($controller, 'redirect'))->getValue($controller), 'saved=1'), array_column($app->getMessageQueue(true), 'message')];
    };
    // The same two moments in the people's time zone, in the date order of the language the suite runs in.
    $shown = array_map(static fn (string $moment): string => (new DateTimeImmutable($moment))->format(Text::_('DATE_FORMAT_FILTER_DATETIME')), ['publish_up' => '2026-01-05 05:00:00', 'publish_down' => '2031-07-05 06:00:00']);
    /** A stored price row's period as the window draws it for the person signed in: the value of each calendar field. */
    $drawnPeriod = static function (int $rowId) use ($oracle, $p): array {
        $row = (array) $oracle->setQuery("SELECT * FROM `{$p}alfa_items_prices` WHERE id = {$rowId}")->loadAssoc();
        $form = PriceRowDates::form(control: 'jform[prices][0]', row: $row);
        $drawn = [];

        foreach (['publish_up', 'publish_down'] as $column) {
            $html = (string) $form->getInput($column);

            if (preg_match('~<input[^>]*\sname="jform\[prices\]\[0\]\[' . $column . '\]"[^>]*>~', $html, $tag) !== 1 || preg_match('~\svalue="([^"]*)"~', $tag[0], $value) !== 1) {
                throw new RuntimeException("the price window draws no {$column}");
            }

            $drawn[$column] = html_entity_decode($value[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $drawn;
    };
    /** What a stock figure moves by its nature: the product's figures and the stock ledger's rows. */
    $stockOnly = static fn (string $place): bool => preg_match('/^alfa_(inventory_|items\[0\]\.(stock|available_quantity)$)/', $place) === 1;
    $figure = 10;
    $priceRow = (int) $db->setQuery("SELECT id FROM `{$p}alfa_items_prices` WHERE item_id = {$product}")->loadResult();

    echo "\nthe Products list's windows, code and a copy\n";

    foreach ($people as $who => $userId) {
        $signIn($userId);
        $check("the text filters in force are {$who}'s own, a video taken out", ComponentHelper::filterText($video), '<p>Watch</p>');

        // [UF2]
        $holdProduct($product);
        $was = $productFacts($product);
        $figure++;
        $drawn = $drawnPeriod($priceRow);
        $check("[UF2] the price window draws {$who} the row's period in that person's time zone", $drawn, $shown);
        $saved = $window('applyPrices', $product, ['prices' => [['id' => $priceRow, 'value' => $figure . '.00', 'override_value' => '', 'override_type' => 'start', 'price_status' => '1',
            ...$drawn, 'quantity_start' => '', 'quantity_end' => '', 'currency_id' => '0', 'usergroup_id' => '0', 'user_id' => '0', 'country_id' => '0']]]);
        $now = $changes($was, $productFacts($product));
        $check("[UF2] ★ the price window, saved by {$who}: the price and nothing else", [$saved, (float) ($now['alfa_items_prices[0].value'][1] ?? 0), array_diff_key($now, ['alfa_items_prices[0].value' => 1])], [[true, []], (float) $figure, []]);
        $holdProduct($product);
        $was = $productFacts($product);
        $saved = $window('applyStock', $product, ['stock' => (string) $figure]);
        $now = $changes($was, $productFacts($product));
        $check("[UF2] ★ the stock window, saved by {$who}: the stock and nothing else", [$saved, (float) ($now['alfa_items[0].stock'][1] ?? 0), array_filter($now, static fn (string $place): bool => !$stockOnly($place), ARRAY_FILTER_USE_KEY)], [[true, []], (float) $figure, []]);

        // [UF3]
        $holdProduct($product);
        $was = $productFacts($product);
        $write = ItemWriteService::change($product)->with(['weight' => ++$weight])->save();
        $now = $changes($was, $productFacts($product));
        $check("[UF3] ★ a product changed by code for {$who}: the weight and nothing else", [$write->saved, (float) ($now['alfa_items[0].weight'][1] ?? 0), array_diff_key($now, ['alfa_items[0].weight' => 1])], [true, (float) $weight, []]);
        $copy = $calls[$who]->request('POST', 'v1/alfa/items/' . $product . '/copy');
        $copyId = (int) ($copy['json']['data']['id'] ?? 0);
        $texts = static function (int $id) use ($productFacts): array {
            return array_filter(
                $productFacts($id),
                static fn (string $place): bool => preg_match('/^sections|^alfa_items\[0\]\.(gtin|mpn|label_settings|layouts|meta_data)$|^alfa_items_[a-z]{2}_[a-z]{2}\[0\]\.(?!alias|id_item)/', $place) === 1,
                ARRAY_FILTER_USE_KEY,
            );
        };
        $check("[UF3] ★ the product copied over the REST API by {$who}: every text of the product's own", [$copy['status'], ApiCall::errorTitle($copy), $copyId > 0 ? $changes($texts($product), $texts($copyId)) : 'no copy'], [201, '', []]);
    }

    // [UF4] What a person sends, and what that person's groups leave of it.
    echo "\nwhat a person sends\n";
    $manage = $calls['a Manager'];
    $sections = [['title' => array_fill_keys($languages, 'Sent'), 'body' => array_fill_keys($languages, $video)]];
    $first = $languages[0];
    /** The product's section, its description and its name, in the first language. */
    $reads = static function () use ($oracle, $p, $product, $first): array {
        $text = $oracle->setQuery("SELECT name, full_desc FROM `{$p}alfa_items_{$first}` WHERE id_item = {$product}")->loadAssoc();

        return [ItemSections::rows(db: $oracle, itemId: $product)[0]['body'][$first] ?? null, $text['full_desc'], $text['name']];
    };
    $cut = '<p>Watch</p>';
    $holdProduct($product);
    $sent = $manage->request('PATCH', 'v1/alfa/items/' . $product, ['sections' => $sections], raw: true);
    $check('[UF4] ★ a Manager sends a section with a video over the REST API: the video is taken out, the description and the name nobody sent stay', [$sent['status'], $reads()], [200, [$cut, $video . $less, $less]]);
    $holdProduct($product);
    $sent = $manage->request('PATCH', 'v1/alfa/items/' . $product, ['translations' => [$first => ['full_desc' => $video]]], raw: true);
    $check('[UF4] ★ a Manager sends a description with a video: the video is taken out, the section and the name nobody sent stay', [$sent['status'], $reads()], [200, [$video . $less, $cut, $less]]);
    $holdProduct($product);
    $signIn($people['a Manager']);
    $write = ItemWriteService::change($product)->with(['sections' => $sections])->save();
    $check('[UF4] ★ the same section given by code for a Manager: the video is taken out, the rest stays', [$write->saved, $reads()], [true, [$cut, $video . $less, $less]]);
    $holdProduct($product);
    $sent = $super->request('PATCH', 'v1/alfa/items/' . $product, ['sections' => $sections], raw: true);
    $check('[UF4] a Super User sends it: the video stays, as a new site\'s filters let it', [$sent['status'], $reads()], [200, [$video, $video . $less, $less]]);

    // [UF6]
    echo "\na customer's address, and an order's details\n";
    $customer = OwnShop::customer($db, 'unsent-customer');
    $profile = (int) $db->setQuery("SELECT id FROM `{$p}alfa_users` WHERE id_user = {$customer}")->loadResult();
    $address = (object) ['id_user' => $customer, 'name' => $less, 'email' => 'uf@example.com', 'phone' => '+306912345678',
        'country' => (int) $db->setQuery("SELECT id FROM `{$p}alfa_places` WHERE code2 = 'GR'")->loadResult(), 'address' => '5 < 6 Street', 'city' => 'A', 'postcode' => '41221'];
    $db->insertObject('#__alfa_user_info', $address, 'id');
    $was = $facts('alfa_user_info', (int) $address->id, []);
    $sent = $manage->request('PATCH', 'v1/alfa/users/' . $profile . '/addresses/' . $address->id, ['fields' => ['city' => 'Larisa']], raw: true);
    $now = $changes($was, $facts('alfa_user_info', (int) $address->id, []));
    $check('[UF6] ★ a PATCH of an address\'s city: the city and nothing else', [$sent['status'], ApiCall::errorTitle($sent), $now], [200, '', ['alfa_user_info[0].city' => ['A', 'Larisa']]]);
    // The order's delivery details, a record of its own.
    unset($address->id);
    $db->insertObject('#__alfa_user_info', $address, 'id');
    $db->setQuery("UPDATE `{$p}alfa_user_info` SET city = 'A', name = " . $db->quote($less) . ", address = '5 < 6 Street', id_user = 0 WHERE id = " . (int) $address->id)->execute();
    $currency = Currency::getDefault();
    $order = (object) [
        'reference' => substr($run, 0, 12), 'id_user' => 0, 'customer_name' => $less, 'customer_email' => 'uf@example.com', 'customer_is_guest' => 1, 'source' => 'admin', 'state' => 1,
        'id_currency' => (int) $currency->getId(), 'currency_scale' => $currency->getDecimalPlaces(), 'id_payment_currency' => (int) $currency->getId(), 'id_address_delivery' => (int) $address->id,
        'id_address_invoice' => (int) $address->id, 'id_order_status' => (int) $db->setQuery("SELECT id FROM `{$p}alfa_orders_statuses` WHERE is_initial = 1")->loadResult(),
        'customer_note' => $less, 'note' => $less, 'created' => gmdate('Y-m-d H:i:s'), 'modified' => gmdate('Y-m-d H:i:s'),
    ];
    $db->insertObject('#__alfa_orders', $order, 'id');
    $orderFacts = static function () use ($oracle, $p, $order, $kept): array {
        $row = (array) $oracle->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = {$order->id}")->loadAssoc();
        $details = (array) $oracle->setQuery("SELECT * FROM `{$p}alfa_user_info` WHERE id = " . (int) $row['id_address_delivery'])->loadAssoc();

        return array_diff_key($row, array_flip([...$kept, 'id_address_delivery', 'id_address_invoice'])) + array_combine(
            array_map(static fn (string $column): string => 'delivery.' . $column, array_keys($details)),
            $details,
        );
    };

    foreach (['note' => [['note' => 'called'], 'note', 'called'], 'city' => [[FieldsHelper::FIELDS_KEY => ['city' => 'Volos']], 'delivery.city', 'Volos']] as $what => [$body, $place, $value]) {
        $was = $orderFacts();
        $sent = $manage->request('PATCH', 'v1/alfa/orders/' . $order->id, $body, raw: true);
        $now = $changes($was, $orderFacts());
        // Changed delivery details are a record of their own, so its id and its owner may move.
        $check("[UF6] ★ a PATCH of an order's {$what}: it and nothing else", [$sent['status'], ApiCall::errorTitle($sent), $now[$place][1] ?? null, array_diff_key($now, [$place => 1, 'delivery.id' => 1, 'delivery.id_user' => 1])], [200, '', $value, []]);
    }

    // [UF7] The lists' quick edits and bulk actions, which write the cell they name.
    echo "\nthe lists\n";
    $request = static function (string $class, string $name, array $query, array $body) use ($app, $factory): ?array {
        $asked = new Input($query);
        $asked->server->set('HTTP_X_CSRF_TOKEN', Session::getFormToken());
        $probe = new $class(['name' => $name, 'base_path' => JPATH_ADMINISTRATOR . '/components/com_alfa'], $factory, $app, $asked);
        $probe->body = $body;
        $probe->inlineSave();
        $app->getMessageQueue(true);

        return $probe->response;
    };
    $categoryFacts = static fn (): array => $facts('alfa_categories', $category, ['id_category']);

    foreach ($people as $who => $userId) {
        $signIn($userId);
        $holdProduct($product);
        $was = $productFacts($product);
        $typed = 'Typed ' . $userId;
        $saved = $request(UnsentFieldsItemProbe::class, 'Item', [], ['id' => $product, 'field' => 'name', 'values' => [$first => $typed]]);
        $place = 'alfa_items_' . $first . '[0].name';
        $check("[UF7] the list's name edit by {$who}: the name and nothing else", [$saved['success'] ?? null, $changes($was, $productFacts($product))], [true, [$place => [$less, $typed]]]);
        $hold('alfa_categories', $category, [], ['name' => $less, 'desc' => $video . $less, 'meta_title' => $less], 'id_category');
        $was = $categoryFacts();
        $saved = $request(UnsentFieldsCategoryProbe::class, 'Category', [], ['id' => $category, 'field' => 'name', 'values' => [$first => $typed]]);
        $check("[UF7] the same in the Categories list by {$who}", [$saved['success'] ?? null, $changes($was, $categoryFacts())], [true, ['alfa_categories_' . $first . '[0].name' => [$less, $typed]]]);
        $holdProduct($product);
        $was = $productFacts($product);
        $state = $calls[$who]->request('POST', 'v1/alfa/items/state', ['cid' => [$product], 'state' => 0], raw: true);
        $off = $changes($was, $productFacts($product));
        $calls[$who]->request('POST', 'v1/alfa/items/state', ['cid' => [$product], 'state' => 1], raw: true);
        $batch = $calls[$who]->request('POST', 'v1/alfa/items/batch', ['cid' => [$product], 'batch' => ['usergroup_id' => [$administrator]]], raw: true);
        $now = $changes($was, $productFacts($product));
        $check("[UF7] the list's Unpublish and its Batch by {$who}: the status, then the groups, and nothing else", [
            $state['status'], array_keys($off), $batch['status'], array_values(array_filter(array_keys($now), static fn (string $one): bool => !str_starts_with($one, 'alfa_items_usergroups['))),
        ], [200, ['alfa_items[0].state'], 200, []]);
        $db->setQuery("DELETE FROM `{$p}alfa_items_usergroups` WHERE item_id = {$product}")->execute();
        $db->setQuery("INSERT INTO `{$p}alfa_items_usergroups` (item_id, usergroup_id) VALUES ({$product}, {$manager})")->execute();
    }

    // [UF5]
    echo "\nthe plugins' question, and a field the form drops\n";
    $asked = [];
    $listener = static function (AdminValidateEvent $event) use (&$asked): void {
        $asked = $event->getAdminContext()->data;
    };
    $app->getDispatcher()->addListener(AdminValidateEvent::NAME, $listener);
    $holdProduct($product);
    $write = ItemWriteService::change($product)->with(['weight' => ++$weight])->save();
    $app->getDispatcher()->removeListener(AdminValidateEvent::NAME, $listener);
    $check('[UF5] ★ the validate event carries the values the save writes: the section and the name as stored, the weight as sent', [
        $write->saved, ((array) ($asked['sections'] ?? []))[0]['body'][$first] ?? null, $asked['name_' . $first] ?? null, (float) ($asked['weight'] ?? 0),
    ], [true, $video . $less, $less, (float) $weight]);
    $model = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $form = $model->getForm(data: ['id' => $product], loadData: false);
    $model->takesStoredValues(laidBack: ['modified_by', 'sku']);
    $valid = $model->validate($form, ['id' => $product, 'modified_by' => 42, 'sku' => 'a<b', 'mpn' => 'a<b', 'state' => 1] + array_fill_keys(array_map(static fn (string $one): string => 'name_' . $one, $languages), 'N')
        + ['id_category_default' => $category]);
    $check('[UF5] ★ of a field the form drops, one laid back and one sent: dropped, whole, filtered', \is_array($valid) ? [$valid['modified_by'] ?? null, $valid['sku'] ?? null, $valid['mpn'] ?? null] : $model->getErrors(), [null, 'a<b', 'a']);
} catch (Throwable $e) {
    $check('the run went through', $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
}

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table of the shop\'s holds exactly the rows it held (' . \count($before) . ' read on a connection of the census\'s own, by the shop\'s prefix)' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no statement of the run, in any of its processes, named a table outside its prefix', IsolatedRun::refused(), []);

echo "\nunsent fields: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
