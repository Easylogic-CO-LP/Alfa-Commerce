<?php

/**
 * WHAT A CUSTOMER CHOSE ON A LINE OF THE ORDER: EACH FIELD KEEPS ITS OWN CHOICE AND ITS OWN PART OF THE PRICE.
 *
 *   [LC1] ★ two fields that both change the price of one line each keep their own parts, with their own sum, whatever
 *         the order the parts are charged in; a field that adds to the price with nothing typed in it keeps its part on
 *         a row of its own, which no page prints as a choice; an option from a list keeps its own amount beside them.
 *   [LC2] ★ the line opened again by staff reads the stored choices as they were made, the row of a field with nothing
 *         chosen left out; saved with its last choice taken off, it holds none.
 *
 *   [LC3] ★ a plugin says in words what was typed (PrepareForCartEvent::setWords()), one text or one a language: the
 *         cart keeps them with the line and prints them where the plugin draws nothing of its own, and "Custom" only
 *         for a field whose plugin says nothing; the order builder's list reads the same.
 *   [LC4] ★ the order freezes the words as they were said; the order's page, the staff's list and the customer's export
 *         read them in the language of the reader; a field with no words prints its name alone.
 *   [LC5] ★ hostile text typed by a customer is kept as typed and printed escaped everywhere.
 *   [LC6] ★ the order's e-mail prints them under the product's name, the name and the choices in the order's language
 *         whoever sends it: an option from a list, a typed text, a variant's values, except the ones the variant's name
 *         says already, which the order page leaves out too; a paid option of the same word stays.
 *   [LC7] ★ hostile text is escaped in the e-mail, and a brace a customer typed is never read as one of its {tokens}.
 *   [LC8] ★ the REST API answers the line's choices as data: field, value, words, what each added to the price, and
 *         whether the name says it.
 *   [LC9] ★ a document issued now prints them under the product's name in its own language: an option, a typed text, a
 *         hostile one, a long one at its words, one unbroken word over the lines, a text of pages cut; a credit note
 *         copies the invoice's lines as they are; a document issued before prints byte for byte as it did.
 *
 * The plugin of the two fields is the run's own. The run is on tables of its own (harness IsolatedRun): SQLite in
 * memory in the repository, the site's MySQL under a prefix of its own on an installed copy; the component's tables
 * from its install SQL, dropped at its end.
 *
 *   php tests/orders/line-choices-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/line-choices-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$admin = $installed ? $component : $component . '/administrator';
$site = $installed ? $docroot . '/components/com_alfa' : $component . '/site';
$api = $installed ? $docroot . '/api/components/com_alfa' : $component . '/api';

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "The choices of an order's line\n" . str_repeat('=', 70) . "\n";

$settings = ['secret' => 'line-choices-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none', 'lifetime' => 15,
    'offset' => 'UTC', 'caching' => 0, 'cache_handler' => 'file', 'error_reporting' => 'default', 'sitename' => 'Shop', 'access' => 1,
    'session_metadata' => false];

$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

define('_JEXEC', 1);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $admin . '/src');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $site . '/src');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Api', $api . '/src');
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';
require_once \dirname(__DIR__) . '/harness/SiteTemplate.php';

use Alfa\Component\Alfa\Administrator\Event\ItemFields\CalculateItemPriceEvent;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\PrepareForCartEvent;
use Alfa\Component\Alfa\Administrator\Helper\InstalledLanguage;
use Alfa\Component\Alfa\Administrator\Helper\ItemConfigurationHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderHelper;
use Alfa\Component\Alfa\Administrator\Plugin\ItemFieldsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartRepository;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentDraft;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\ItemFieldsSnapshot;
use Alfa\Component\Alfa\Administrator\Service\Order\LineChoices;
use Alfa\Component\Alfa\Api\Model\OrderModel as ApiOrderModel;
use Alfa\Component\Alfa\Site\Helper\VariantHelper;
use Alfa\Component\Alfa\Site\Service\Cart\CartLineConfiguration;
use Alfa\Component\Alfa\Site\Service\Order\OrderConfirmation;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceCalculator;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

$run = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zchoices', settings: $settings);
$db = $run->db;

if (!$db instanceof \Joomla\Database\DatabaseDriver) {
    fwrite(STDERR, "The run's database is not one of Joomla's drivers.\n");
    exit(2);
}

$container = Factory::getContainer();
$run->componentTables(installSql: $admin . '/sql/install.mysql.utf8.sql');
$own = $run->options;

foreach ([
    'CREATE TABLE `#__languages` (`lang_id` INTEGER PRIMARY KEY, `asset_id` INTEGER, `lang_code` VARCHAR(7), `title` VARCHAR(50), `title_native` VARCHAR(50), `sef` VARCHAR(50), `image` VARCHAR(50), `description` VARCHAR(512), `metakey` TEXT, `metadesc` TEXT, `sitename` VARCHAR(1024), `published` INTEGER, `access` INTEGER, `ordering` INTEGER)' . $own,
    'CREATE TABLE `#__extensions` (`extension_id` INTEGER PRIMARY KEY, `package_id` INTEGER, `name` VARCHAR(100), `type` VARCHAR(20), `element` VARCHAR(100), `changelogurl` TEXT, `folder` VARCHAR(100), `client_id` INTEGER, `enabled` INTEGER, `access` INTEGER, `protected` INTEGER, `locked` INTEGER, `manifest_cache` TEXT, `params` TEXT, `custom_data` TEXT, `checked_out` INTEGER, `checked_out_time` DATETIME, `ordering` INTEGER, `state` INTEGER, `note` VARCHAR(255))' . $own,
    'CREATE TABLE `#__usergroups` (`id` INTEGER PRIMARY KEY, `parent_id` INTEGER, `lft` INTEGER, `rgt` INTEGER, `title` VARCHAR(100))' . $own,
    'CREATE TABLE `#__viewlevels` (`id` INTEGER PRIMARY KEY, `title` VARCHAR(100), `ordering` INTEGER, `rules` VARCHAR(5120))' . $own,
    'CREATE TABLE `#__users` (`id` INTEGER PRIMARY KEY, `name` VARCHAR(400), `username` VARCHAR(150), `email` VARCHAR(100), `block` INTEGER, `params` TEXT)' . $own,
    'CREATE TABLE `#__user_usergroup_map` (`user_id` INTEGER, `group_id` INTEGER)' . $own,
    'CREATE TABLE `#__assets` (`id` INTEGER PRIMARY KEY, `parent_id` INTEGER, `lft` INTEGER, `rgt` INTEGER, `level` INTEGER, `name` VARCHAR(50), `title` VARCHAR(100), `rules` VARCHAR(5120))' . $own,
    'INSERT INTO `#__assets` VALUES (1, 0, 0, 3, 0, \'root.1\', \'Root Asset\', \'{"core.admin":{"8":1}}\'), (2, 1, 1, 2, 1, \'com_alfa\', \'com_alfa\', \'{}\')',
    "INSERT INTO `#__languages` VALUES (1, 0, 'en-GB', 'English', 'English', 'en', 'en_gb', '', '', '', '', 1, 1, 1), (2, 0, 'el-GR', 'Greek', 'Ελληνικά', 'el', 'el_gr', '', '', '', '', 1, 1, 2)",
    "INSERT INTO `#__usergroups` VALUES (1, 0, 1, 6, 'Public'), (9, 1, 2, 3, 'Guest'), (8, 1, 4, 5, 'Super Users')",
    "INSERT INTO `#__users` VALUES (42, 'Staff', 'staff', 'staff@shop.example', 0, '{}')",
    'INSERT INTO `#__user_usergroup_map` VALUES (42, 8)',
    "INSERT INTO `#__viewlevels` VALUES (1, 'Public', 0, '[1]')",
] as $statement) {
    $db->setQuery($statement)->execute();
}

$run->siteTables();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadIdentity(new User(42));
$app->loadLanguage();
// A docroot of Joomla's sources alone may hold no metadata of its language: English, as the run's one language is.
$metadata = new ReflectionProperty(\Joomla\Language\Language::class, 'metadata');

if ($metadata->getValue($app->getLanguage()) === null) {
    $metadata->setValue($app->getLanguage(), ['name' => 'English', 'nativeName' => 'English', 'tag' => 'en-GB', 'rtl' => 0, 'locale' => 'en_GB', 'firstDay' => 0, 'weekEnd' => '0,6']);
}

// The component's English words, the site's and the administrator's.
$words = [];

foreach ($installed ? [$docroot . '/language/en-GB', $docroot . '/administrator/language/en-GB'] : [$component . '/site/languages/en-GB', $component . '/administrator/languages/en-GB'] as $folder) {
    $words += array_map(static fn (string $text): string => str_replace('\\"', '"', $text), parse_ini_file($folder . '/com_alfa.ini', false, INI_SCANNER_RAW) ?: []);
}

$strings = new ReflectionProperty(Language::class, 'strings');
$strings->setValue($app->getLanguage(), $words + $strings->getValue($app->getLanguage()));
IsolatedRun::components([
    'com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}']),
    'com_languages' => new ComponentRecord(['id' => 3, 'option' => 'com_languages', 'enabled' => 1, 'params' => json_encode(['site' => 'en-GB', 'administrator' => 'en-GB'])]),
]);

/** The run's field plugin: the customer types a text, and each one adds its own amount to the price. */
final class LineChoicesText extends ItemFieldsPlugin
{
    public function onPrepareForCart(PrepareForCartEvent $event): void
    {
        $text = $event->getPayload();
        $event->setStoredPayload(['text' => $text]);

        match ($event->getConfig()->get('says', 'text')) {
            'text' => $event->setWords($text),
            'languages' => $event->setWords(['en-GB' => 'Letters: ' . $text, 'el_gr' => 'Γράμματα: ' . $text]),
            default => null,
        };
    }

    public function onCalculateItemPrice($event): void
    {
        if (!$event instanceof CalculateItemPriceEvent) {
            return;
        }

        foreach ((array) $event->getConfig()->get('parts', []) as [$label, $amount, $order]) {
            $event->contribution('text.' . $label)->label($label)->add($amount)->onNet()->sortOrder($order);
        }
    }
}

$insert = static function (string $table, array $row) use ($db): int {
    $object = (object) $row;
    $db->insertObject('#__' . $table, $object, 'id');

    return (int) ($object->id ?? 0);
};

$insert('extensions', ['extension_id' => 901, 'package_id' => 0, 'name' => 'Text', 'type' => 'plugin', 'element' => 'linetext', 'folder' => 'alfa-item-fields', 'client_id' => 0, 'enabled' => 1, 'access' => 1, 'params' => '{}', 'ordering' => 0, 'state' => 0]);
ExtensionHelper::$extensions[PluginInterface::class]['linetext:alfa-item-fields'] = new LineChoicesText(['name' => 'linetext', 'type' => 'alfa-item-fields', 'params' => '{}']);
(new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);

$insert('alfa_currencies', ['id' => 1, 'name' => 'Euro', 'code' => 'EUR', 'number' => 978, 'symbol' => 'EUR', 'decimal_place' => 2, 'decimal_separator' => ',', 'thousand_separator' => '.', 'format_pattern' => '{number} {symbol}', 'state' => 1]);
$insert('alfa_items_prices', ['id' => 1, 'value' => '10.00000000', 'item_id' => 7, 'state' => 1]);

// The install SQL's own document types, where the run made the tables without their rows.
if ((int) $db->setQuery('SELECT COUNT(*) FROM `#__alfa_document_types`')->loadResult() === 0) {
    $insert('alfa_document_types', ['id' => 1, 'alias' => 'core.invoice', 'family' => 'sales', 'quantity_pool' => 'sales', 'shows_prices' => 1, 'movement_mode' => 'optional', 'stock_effect' => 'none', 'is_core' => 1]);
    $insert('alfa_document_types', ['id' => 3, 'alias' => 'core.credit_invoice', 'family' => 'credit', 'quantity_pool' => 'credit', 'shows_prices' => 1, 'corrects' => 'core.invoice', 'stock_effect' => 'none', 'is_core' => 1]);
}

foreach (['core.invoice' => 'INV', 'core.credit_invoice' => 'CRE'] as $type => $code) {
    $insert('alfa_document_series', ['doc_type' => $type, 'code' => $code, 'prefix' => $code, 'seller_name' => 'Shop', 'seller_vat_number' => '1', 'is_default' => 1, 'state' => 1]);
}

// The fields of the product and their values, by name in both languages.
$names = [
    'alfa_item_fields' => ['id_item_field', [1 => ['Engraving', 'Χάραξη'], 2 => ['Card', 'Κάρτα'], 3 => ['Box', 'Κουτί'], 4 => ['Packing', 'Συσκευασία']]],
    'alfa_item_field_values' => ['id_item_field_value', [31 => ['Wooden', 'Ξύλινο']]],
];

foreach ($names as $table => [$key, $texts]) {
    foreach (['en_gb', 'el_gr'] as $at => $tag) {
        $db->setQuery("DROP TABLE IF EXISTS `#__{$table}_{$tag}`")->execute();
        $db->setQuery("CREATE TABLE `#__{$table}_{$tag}` (`{$key}` INTEGER PRIMARY KEY, `name` VARCHAR(255))" . $own)->execute();

        foreach ($texts as $id => $text) {
            $db->setQuery("INSERT INTO `#__{$table}_{$tag}` VALUES ({$id}, " . $db->quote($text[$at]) . ')')->execute();
        }
    }
}

$field = static fn (int $id, string $type, string $name, array $parts = [], array $values = [], string $says = 'text'): object => (object) [
    'id' => $id, 'type' => $type, 'display_name' => $name, 'values' => $values, 'params_decoded' => [], 'params' => '{}',
    'config' => new Registry(['parts' => $parts, 'says' => $says]),
];
$product = static fn (array $fields): object => (object) ['id' => 7, 'name' => 'Ring', 'combinations' => [], 'fields' => $fields];
$insert('alfa_items', ['id' => 7, 'id_category_default' => 0, 'state' => 1, 'manage_stock' => 0, 'modified' => '2026-12-14 10:00:00', 'created' => '2026-12-14 10:00:00']);

$context = PriceContext::forIndex(currencyId: 1, placeId: 0, usergroupId: 1);
$currency = Currency::loadById(1);
// One line of an order, from the product's form to the stored rows, as a sale and as staff's line save write them.
$freeze = static function (int $lineId, object $item, array $typed, array $options = []) use ($context, $currency): array {
    $request = ItemConfigurationHelper::preparePayloads(item: $item, request: ['selection' => [], 'optionValueIds' => $options, 'payloads' => $typed], fullPayloads: [], files: []);
    $variant = VariantHelper::resolve(item: $item, selection: [], optionValueIds: array_values($options), payloads: $request['payloads'], context: $context);
    $breakdown = $variant === null ? null : (new PriceCalculator())->breakdownVariant(7, 1, $variant, $context);
    ItemFieldsSnapshot::freezeSelection(orderItemId: $lineId, orderId: 900, rows: ItemConfigurationHelper::buildRows(item: $item, request: $request), item: $item, breakdown: $breakdown, currency: $currency, replace: true);

    return $request;
};
$stored = static fn (int $lineId): array => array_map(static fn (array $row): array => [
    (int) $row['id_item_field'],
    array_map(static fn (array $part): array => [$part['label'], (float) $part['price_impact_tax_excl']], (array) json_decode((string) $row['breakdown'], true)),
    (float) $row['price_impact_tax_excl'],
], $db->setQuery('SELECT * FROM `#__alfa_order_item_fields` WHERE `id_order_item` = ' . $lineId . ' ORDER BY `id`')->loadAssocList() ?: []);
$stopped = static function (string $arm, Throwable $e) use (&$fail): void {
    $fail++;
    echo "  FAIL  [{$arm}] stopped: " . $e::class . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
};

// ── LC1 ─────────────────────────────────────────────────────────────────────
echo "LC1 each field its own part of the price\n";

try {
    $engraving = $field(1, 'linetext', 'Engraving', [['3 letters', 3.0, 1], ['Gold letters', 7.0, 4]]);
    $card = $field(2, 'linetext', 'Card', [['Card', 2.0, 2]]);
    $freeze(501, $product([$engraving, $card]), [1 => 'Ada', 2 => 'With love']);
    $check('[LC1] ★ two fields that change the price: each its own parts and its own sum', $stored(501), [
        [1, [['3 letters', 3.0], ['Gold letters', 7.0]], 10.0], [2, [['Card', 2.0]], 2.0],
    ]);
    $freeze(502, $product([$card, $engraving]), [2 => 'With love', 1 => 'Ada']);
    $check('[LC1] ★ the same with the fields the other way round', $stored(502), [
        [2, [['Card', 2.0]], 2.0], [1, [['3 letters', 3.0], ['Gold letters', 7.0]], 10.0],
    ]);

    $insert('alfa_item_option_values', ['id' => 1, 'item_id' => 7, 'value_id' => 31, 'operation' => '+', 'amount' => '4.00000000', 'apply_on' => 'start']);
    $box = $field(3, 'choice', 'Box', [], [(object) ['id' => 31, 'display_name' => 'Wooden']]);
    $packing = $field(4, 'linetext', 'Packing', [['Packing', 1.5, 3]]);
    $product1 = $product([$box, $engraving, $packing, $card]);
    $freeze(503, $product1, [1 => 'Ada', 2 => 'With love'], [3 => 31]);
    $check('[LC1] ★ beside an option from a list, which keeps its own amount, and a field that adds to the price with nothing typed in it, on a row of its own', $stored(503), [
        [3, [], 4.0], [1, [['3 letters', 3.0], ['Gold letters', 7.0]], 10.0], [2, [['Card', 2.0]], 2.0], [4, [['Packing', 1.5]], 1.5],
    ]);

    $bought = [(object) ['id' => 503, 'name' => 'Ring', 'currency' => $currency]];
    OrderHelper::attachOrderItemFields($bought);
    $check('[LC1] ★ the field with nothing typed in it is no choice of the customer\'s: no page, e-mail or document prints its bare name, and the staff\'s line keeps its part of the price', [
        LineChoices::sentence(line: $bought[0]), array_column(LineChoices::of(line: $bought[0]), 'id_item_field'), array_column($bought[0]->fields, 'impact', 'label')['Packing'] ?? null,
    ], ['Box: Wooden, Engraving: Ada, Card: With love', [3, 1, 2], '+' . $currency->formatStored(value: '1.5')]);

    $seed = ItemFieldsSnapshot::lineSelection(orderItemId: 503, item: $product1);
    $check('[LC2] ★ opened again by staff: the option and the two texts, and nothing for the field with nothing typed in it', $seed, [
        'selection' => [], 'optionValueIds' => [3 => 31], 'payloads' => [1 => '{"text":"Ada"}', 2 => '{"text":"With love"}'],
    ]);

    $freeze(504, $product1, [], [3 => 31]);
    $one = $stored(504);
    $freeze(504, $product1, []);
    $bare = [(object) ['id' => 504, 'name' => 'Ring']];
    OrderHelper::attachOrderItemFields($bare);
    $check('[LC2] ★ saved again with its only option taken off: the line holds no choice, and the order\'s page, e-mail and document say none', [$one, $stored(504), LineChoices::printed(line: $bare[0]), LineChoices::sentence(line: $bare[0])], [[[3, [], 4.0]], [], [], null]);
} catch (Throwable $e) {
    $stopped('LC1', $e);
}

// ── LC3 ─────────────────────────────────────────────────────────────────────
echo "LC3 the words in the cart\n";
$hostile = '<script>alert("1")</script> <b>\'&amp;\' Ada</b>';
$said = [
    $field(1, 'linetext', 'Engraving', [['3 letters', 3.0, 1]], says: 'languages'),
    $field(2, 'linetext', 'Card'),
    $field(4, 'linetext', 'Packing', says: 'nothing'),
    $field(3, 'choice', 'Box', [], [(object) ['id' => 31, 'display_name' => 'Wooden']]),
];
$ring = $product($said);
$typed = [1 => 'Ada', 2 => $hostile, 4 => 'ribbon'];
// The text of a drawn layout, its tags read out and its spaces one.
$textOf = static fn (string $html): string => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('</li>', ' / ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')), ' /');
$inLanguage = static function (string $tag, callable $read): mixed {
    MultilingualHelper::setContentLanguage($tag);

    try {
        return $read();
    } finally {
        MultilingualHelper::setContentLanguage(null);
    }
};

try {
    $app->loadDocument();
    SiteTemplate::pin($app);
    $assets = $app->getDocument()->getWebAssetManager();
    $assets->getRegistry()->add('style', new \Joomla\CMS\WebAsset\WebAssetItem('com_alfa.cart-field', ''));
    $repository = new CartRepository($db);
    $configuration = new CartLineConfiguration($repository);
    $request = $configuration->prepare($ring, ['selection' => [], 'optionValueIds' => [3 => 31], 'payloads' => $typed], [], []);
    $lineId = $repository->insertLine(1, 7, null, 1, ItemConfigurationHelper::buildRows(item: $ring, request: $request));
    $summary = static fn (): array => array_map(static fn (object $choice): array => [$choice->field, $choice->value, $choice->has_payload], $configuration->of($ring, $lineId)[3]);
    $check('[LC3] ★ the cart keeps the words with the line and reads them in the reader\'s language; a field whose plugin says nothing has none', [$inLanguage('en-GB', $summary), $inLanguage('el-GR', $summary)], [
        [['Box', 'Wooden', false], ['Engraving', 'Letters: Ada', true], ['Card', $hostile, true], ['Packing', '', true]],
        [['Box', 'Wooden', false], ['Engraving', 'Γράμματα: Ada', true], ['Card', $hostile, true], ['Packing', '', true]],
    ]);

    $drawn = array_map(static fn (array $choice): string => (new FileLayout('cart.field', $site . '/layouts'))->render(['label' => $choice[0], 'value' => $choice[1], 'has_payload' => $choice[2]]), $inLanguage('en-GB', $summary));
    $custom = Text::_('COM_ALFA_CART_FIELD_CUSTOM');
    $check('[LC3] ★ the cart prints them, and Custom only where nothing was said', array_map($textOf, $drawn), ['Box: Wooden', 'Engraving: Letters: Ada', 'Card: ' . $hostile, 'Packing: ' . $custom]);

    $selections = array_map(static fn (object $row): object => (object) ['field_label' => 'F' . $row->id_item_field, 'value_name' => MultilingualHelper::resolveLangMap($row->value_text)], $repository->loadSelectionRows($lineId));
    $listed = (new FileLayout('cart.line_selection', $admin . '/layouts'))->render(['selections' => $selections]);
} catch (Throwable $e) {
    $stopped('LC3', $e);
}

try {
    if (!class_exists('com_alfaInstallerScript', false)) {
        require_once $installed ? $admin . '/script.php' : $component . '/script.php';
    }

    [$definition, $after] = (new ReflectionClassConstant('com_alfaInstallerScript', 'NEW_COLUMNS'))->getValue()['#__alfa_cart_item_fields']['value_text'];
    preg_match('/CREATE TABLE IF NOT EXISTS `#__alfa_cart_item_fields` \((.*?)\n\) ENGINE/s', (string) file_get_contents($admin . '/sql/install.mysql.utf8.sql'), $create);
    $updates = implode("\n", array_map(static fn (string $file): string => (string) file_get_contents($file), glob($admin . '/sql/updates/mysql/*.sql') ?: []));
    $check('[LC3] ★ a new shop, an updated one and one already on this release get the same column', [
        $after, str_contains($create[1] ?? '', '  `value_text` ' . $definition . ','),
        str_contains($updates, 'ALTER TABLE `#__alfa_cart_item_fields` ADD COLUMN `value_text` ' . $definition . ' AFTER `payload` /** CAN FAIL **/;'),
    ], ['payload', true, true]);
} catch (Throwable $e) {
    $stopped('LC3', $e);
}

// ── LC4 ─────────────────────────────────────────────────────────────────────
echo "LC4 the words on the order\n";

try {
    $freeze(504, $ring, $typed, [3 => 31]);
    $kept = $db->setQuery('SELECT `id_item_field`, `value_text` FROM `#__alfa_order_item_fields` WHERE `id_order_item` = 504 ORDER BY `id_item_field`')->loadObjectList('id_item_field');
    $check('[LC4] ★ frozen as they were said, by language; the value\'s name for a choice from a list, nothing for a field with no words', array_map(static fn (object $row): mixed => json_decode((string) $row->value_text, true), $kept), [
        1 => ['en_gb' => 'Letters: Ada', 'el_gr' => 'Γράμματα: Ada'], 2 => ['en_gb' => $hostile], 3 => ['en_gb' => 'Wooden', 'el_gr' => 'Ξύλινο'], 4 => null,
    ]);
    $read = static function (): array {
        $line = (object) ['id' => 504];
        OrderHelper::attachOrderItemFields([$line]);

        return array_map(static fn (object $choice): array => [$choice->label, $choice->value], $line->fields);
    };
    $insert('alfa_orders', ['id' => 900, 'id_currency' => 1, 'currency_scale' => 2, 'id_order_status' => 1, 'created' => '2026-12-14 10:00:00', 'modified' => '2026-12-14 10:00:00']);
    $insert('alfa_order_items', ['id' => 504, 'id_item' => 7, 'id_order' => 900, 'id_shipment_method' => 0, 'name' => '{"en_gb":"Ring","el_gr":"Δαχτυλίδι"}', 'quantity' => 1, 'total_price_tax_incl' => '20.00000000', 'total_price_tax_excl' => '20.00000000', 'unit_price_tax_incl' => '20.00000000', 'unit_price_tax_excl' => '20.00000000', 'base_total_tax_excl' => '20.00000000', 'base_total_tax_incl' => '20.00000000', 'added' => '2026-12-14 10:00:00']);
    $page = static fn (): string => (new FileLayout('order.detail', $site . '/layouts'))->render(['order' => OrderConfirmation::read(900)]);
    $listOf = static function (string $html, string $from, string $to) use ($textOf): string {
        $start = strpos($html, $from);

        return $start === false ? 'not drawn' : $textOf(substr($html, $start, (int) strpos($html, $to, $start) - $start));
    };
    $check('[LC4] ★ the customer\'s order page prints them under the product\'s name, and a field with no words by its name alone', [
        $inLanguage('en-GB', static fn (): string => $listOf($page(), '<ul class="order-item-options">', '</ul>')), $inLanguage('el-GR', static fn (): string => $listOf($page(), '<ul class="order-item-options">', '</ul>')),
    ], ['Box: Wooden / Engraving: Letters: Ada / Card: ' . $hostile . ' / Packing', 'Κουτί: Ξύλινο / Χάραξη: Γράμματα: Ada / Κάρτα: ' . $hostile . ' / Συσκευασία']);
    $check('[LC4] ★ read in the language of the reader', [$inLanguage('en-GB', $read), $inLanguage('el-GR', $read)], [
        [['Box', 'Wooden'], ['Engraving', 'Letters: Ada'], ['Card', $hostile], ['Packing', '']],
        [['Κουτί', 'Ξύλινο'], ['Χάραξη', 'Γράμματα: Ada'], ['Κάρτα', $hostile], ['Συσκευασία', '']],
    ]);
} catch (Throwable $e) {
    $stopped('LC4', $e);
}

// ── LC5 ─────────────────────────────────────────────────────────────────────
echo "LC5 hostile text\n";
$raw = static fn (string $html): bool => str_contains($html, '<script') || str_contains($html, '<b>');
$ordered = isset($page) ? $page() : '<script';
$check('[LC5] ★ the cart, the order builder and the customer\'s order page print it escaped', [
    $raw(implode('', $drawn ?? ['<script'])), $raw($listed ?? '<script'), str_contains($listed ?? '', '&lt;script&gt;'), $raw($ordered), str_contains($ordered, '&lt;script&gt;'),
], [false, false, true, false, true]);
$list = (string) file_get_contents($admin . '/tmpl/order/edit_order_items.php');
$popup = (string) file_get_contents($admin . '/tmpl/order/edit_order_item.php');
$check('[LC5] ★ the staff\'s list and the line\'s window escape every name and word they print', [
    preg_match_all('/echo\s+(?!" |\$this->escape)[^;]*\$configField->(?:label|value)/', $list), str_contains($list, '$this->escape($configField->value)'),
    preg_match_all('/echo\s+(?!\$this->escape|\$soldField->value !== \'\')[^;]*\$soldField/', $popup), str_contains($popup, "\$soldField->value !== '' ? ': ' . \$this->escape(\$soldField->value)"),
], [0, true, 0, true]);

// ── LC6 ─────────────────────────────────────────────────────────────────────
echo "LC6 the order's e-mail\n";
$prepared = new ReflectionMethod(EmailService::class, 'buildLayoutContext');
$mail = static function (string $language) use ($prepared, $admin): string {
    $order = (object) ['id' => 900, 'id_currency' => 1, 'items' => OrderHelper::getOrderItems(900)];
    $items = $prepared->invoke(null, $order, (object) ['id' => 1], 'customer', $language)['items'];

    return (new FileLayout('emails.partials.order_items', $admin . '/layouts'))->render(['items' => $items]);
};
$cells = static function (string $html) use ($textOf): array {
    preg_match_all('~<tr>\s*<td[^>]*>(.*?)</td>~s', $html, $rows);

    return array_map(static fn (string $cell): string => $textOf(str_replace('</div>', ' / ', $cell)), $rows[1]);
};

try {
    // A shirt in two colours and two sizes, its red L named by the shop; and a box the customer pays for, red too.
    foreach ($names as $table => [$key]) {
        foreach (['en_gb', 'el_gr'] as $at => $tag) {
            foreach ($table === 'alfa_item_fields' ? [5 => ['Colour', 'Χρώμα'], 6 => ['Size', 'Μέγεθος']] : [51 => ['Red', 'Κόκκινο'], 61 => ['L', 'L'], 32 => ['Red', 'Κόκκινο']] as $id => $text) {
                $db->setQuery("INSERT INTO `#__{$table}_{$tag}` VALUES ({$id}, " . $db->quote($text[$at]) . ')')->execute();
            }
        }
    }

    foreach ([51, 61] as $value) {
        $db->setQuery("INSERT INTO `#__alfa_item_combination_values` (`combination_id`, `value_id`) VALUES (71, {$value})")->execute();
    }

    $line = static fn (int $id, string $name, ?int $combination): int => $insert('alfa_order_items', ['id' => $id, 'id_item' => 7, 'id_order' => 900, 'id_combination' => $combination, 'id_shipment_method' => 0, 'name' => $name, 'quantity' => 1, 'total_price_tax_incl' => '30.00000000', 'total_price_tax_excl' => '30.00000000', 'unit_price_tax_incl' => '30.00000000', 'unit_price_tax_excl' => '30.00000000', 'base_total_tax_excl' => '30.00000000', 'base_total_tax_incl' => '30.00000000', 'added' => '2026-12-14 10:00:0' . ($id - 504)]);
    $line(505, '{"en_gb":"Shirt, red, L","el_gr":"Μπλούζα Large"}', 71);
    $line(506, '{"en_gb":"Shirt"}', 71);
    $of = static fn (int $value): array => ['value_id' => $value, 'payload' => null, 'words' => null];
    $paidRed = ['tax_factor' => 1.0, 'lines' => [['kind' => 'option', 'value_id' => 32, 'operation' => '+', 'amount' => 2.0, 'apply_on' => 'start', 'impact_net' => 2.0]]];

    foreach ([505, 506] as $id) {
        ItemFieldsSnapshot::freezeSelection(orderItemId: $id, orderId: 900, rows: [5 => $of(51), 6 => $of(61), 3 => $of(32)], item: $ring, breakdown: $paidRed, currency: $currency);
    }

    $check('[LC6] ★ an e-mail in Greek sent by staff reading English, and one in English: the name and the choices in the e-mail\'s language; the colour and size its name says are left out, the paid box of the same word and the ones the name does not say are there', [$cells($mail('el-GR')), $cells($mail('en-GB'))], [
        ['Δαχτυλίδι Κουτί: Ξύλινο / Χάραξη: Γράμματα: Ada / Κάρτα: ' . $hostile . ' / Συσκευασία', 'Μπλούζα Large Χρώμα: Κόκκινο / Μέγεθος: L / Κουτί: Κόκκινο', 'Shirt Χρώμα: Κόκκινο / Μέγεθος: L / Κουτί: Κόκκινο'],
        ['Ring Box: Wooden / Engraving: Letters: Ada / Card: ' . $hostile . ' / Packing', 'Shirt, red, L Box: Red', 'Shirt Colour: Red / Size: L / Box: Red'],
    ]);
    $shown = $inLanguage('en-GB', static fn (): array => array_column(OrderConfirmation::read(900)->lines, 'options'));
    $check('[LC6] ★ the customer\'s order page prints the same choices', $shown, [['Box: Wooden', 'Engraving: Letters: Ada', 'Card: ' . $hostile, 'Packing'], ['Box: Red'], ['Colour: Red', 'Size: L', 'Box: Red']]);
} catch (Throwable $e) {
    $stopped('LC6', $e);
}

// ── LC7 ─────────────────────────────────────────────────────────────────────
echo "LC7 hostile text in the e-mail\n";

try {
    $freeze(504, $ring, [1 => 'Ada', 2 => '{order_number} {{SITE_NAME}} <img src=x onerror=alert(1)>', 4 => 'x'], [3 => 31]);
    $partial = $mail('en-GB');
    $replaced = str_replace(['{order_number}', '{{SITE_NAME}}'], 'SECRET-900', $partial);
    $check('[LC7] ★ printed escaped, its braces no token: what the customer typed is what the reader sees', [
        str_contains($partial, '<img'), str_contains($partial, '{'), str_contains($replaced, 'SECRET-900'), str_contains($cells($partial)[0] ?? '', 'Card: {order_number} {{SITE_NAME}} <img src=x onerror=alert(1)>'),
    ], [false, false, false, true]);
} catch (Throwable $e) {
    $stopped('LC7', $e);
}

// ── LC8 ─────────────────────────────────────────────────────────────────────
echo "LC8 the REST API\n";

try {
    $orders = (new ReflectionClass(ApiOrderModel::class))->newInstanceWithoutConstructor();
    $orders->setDatabase($db);
    $record = (object) ['id' => 900, 'items' => $inLanguage('en-GB', static fn (): array => OrderHelper::getOrderItems(900))];
    (new ReflectionMethod(ApiOrderModel::class, 'projectOrderDetail'))->invoke($orders, $record, static fn ($value) => null, $currency);
    $check('[LC8] ★ every choice of each line, as data', [$record->lines[1]['choices'], array_column($record->lines[0]['choices'], 'value', 'label')], [
        [
            ['id_item_field' => 5, 'id_item_field_value' => 51, 'label' => 'Colour', 'value' => 'Red', 'price_impact_tax_incl' => '0', 'in_name' => true],
            ['id_item_field' => 6, 'id_item_field_value' => 61, 'label' => 'Size', 'value' => 'L', 'price_impact_tax_incl' => '0', 'in_name' => true],
            ['id_item_field' => 3, 'id_item_field_value' => 32, 'label' => 'Box', 'value' => 'Red', 'price_impact_tax_incl' => '2', 'in_name' => false],
        ],
        ['Box' => 'Wooden', 'Engraving' => 'Letters: Ada', 'Card' => '{order_number} {{SITE_NAME}} <img src=x onerror=alert(1)>', 'Packing' => ''],
    ]);
} catch (Throwable $e) {
    $stopped('LC8', $e);
}

// ── LC9 ─────────────────────────────────────────────────────────────────────
echo "LC9 the documents\n";

try {
    // Issuing writes a notice in the administrator's language: Joomla's sources alone, with no language, cannot.
    if (InstalledLanguage::tag(tag: 'en-GB') === null) {
        throw new DomainException('this docroot holds no English of Joomla: run it on one that does');
    }

    $picks = array_fill_keys([504, 505, 506], ['selected' => 1, 'quantity' => 1]);
    $issue = static fn (string $type, array $picks, int $corrects = 0): object => DocumentIssuer::issue(draft: [
        'id_order' => 900, 'doc_type' => $type, 'language' => 'el-GR', 'id_corrects' => $corrects ?: null,
        'lines' => DocumentDraft::lines(orderId: 900, docType: $type, picks: $picks, chargePicks: [], correctsId: $corrects, language: 'el-GR'),
    ]);
    $rowsOf = static fn (int $documentId): array => $db->setQuery('SELECT * FROM `#__alfa_document_items` WHERE `id_document` = ' . $documentId . ' ORDER BY `sort_order`, `id`')->loadObjectList() ?: [];
    $printed = static fn (int $documentId): string => (new FileLayout('documents.partials.lines', $admin . '/layouts'))->render([
        'document' => $db->setQuery('SELECT * FROM `#__alfa_documents` WHERE `id` = ' . $documentId)->loadObject(), 'lines' => $rowsOf($documentId), 'showPrices' => true,
    ]);
    $texts = static fn (int $documentId): array => array_map(static fn (object $row): array => [$row->name, $row->description], $rowsOf($documentId));
    $freeze(504, $ring, [1 => 'Ada', 2 => $hostile . "\nand\tmore", 4 => 'x'], [3 => 31]);
    $invoice = (int) $issue('core.invoice', $picks)->id;
    $want = [
        ['Δαχτυλίδι', 'Κουτί: Ξύλινο, Χάραξη: Γράμματα: Ada, Κάρτα: ' . $hostile . ' and more, Συσκευασία'],
        ['Μπλούζα Large', 'Χρώμα: Κόκκινο, Μέγεθος: L, Κουτί: Κόκκινο'],
        ['Shirt', 'Χρώμα: Κόκκινο, Μέγεθος: L, Κουτί: Κόκκινο'],
    ];
    $check('[LC9] ★ an invoice in Greek issued by staff reading English: under each name what the customer chose, in the document\'s language', $texts($invoice), $want);
    $html = $printed($invoice);
    $check('[LC9] ★ printed under the name, hostile text escaped', [$raw($html), str_contains($html, htmlspecialchars($hostile, ENT_COMPAT, 'UTF-8')), substr_count($html, '<div class="line-desc">')], [false, true, 3]);

    // The order line is written again after the invoice: the credit note gives back what the invoice says.
    $freeze(504, $ring, [1 => 'Eve', 2 => 'Other', 4 => 'x'], []);
    $credit = (int) $issue('core.credit_invoice', $picks, $invoice)->id;
    $check('[LC9] ★ a credit note copies the invoice\'s lines as they are, whatever the order line says since', $texts($credit), $want);
    $check('[LC9] ★ and the invoice prints as it was issued', $printed($invoice) === $html, true);

    // A document from before the choices were printed: its lines say nothing, an extension's own text stays its own.
    $db->setQuery('UPDATE `#__alfa_document_items` SET `description` = NULL WHERE `id_document` = ' . $invoice)->execute();
    $db->setQuery("UPDATE `#__alfa_document_items` SET `description` = 'Two years'' warranty' WHERE `id_document` = {$invoice} AND `id_order_item` = 506")->execute();
    $old = $printed($invoice);
    $freeze(504, $ring, [1 => 'Zoe', 2 => 'Again', 4 => 'x'], [3 => 31]);
    preg_match_all('~<div class="line-desc"[^>]*>.*?</div>~', $printed($invoice), $descriptions);
    $check('[LC9] ★ a document issued before prints byte for byte as it did: no choice added, its own text as it was', [$printed($invoice) === $old, $descriptions[0]], [true, ['<div class="line-desc">Two years\' warranty</div>']]);

    // A long text wraps at its words; one without a space is broken, so that the amounts stay on the page.
    $alone = $product([$said[1]]);
    $sentence = static function (string $typedText) use ($freeze, $alone): ?string {
        $freeze(504, $alone, [2 => $typedText]);
        $read = (object) ['id' => 504, 'name' => 'Ring'];
        OrderHelper::attachOrderItemFields([$read]);

        return LineChoices::sentence(line: $read);
    };
    $style = static fn (string $description): string => preg_match('~<div class="line-desc"([^>]*)>~', (new FileLayout('documents.partials.lines', $admin . '/layouts'))->render([
        'document' => (object) ['language' => 'en-GB', 'currency_scale' => 2, 'id_currency' => 1], 'showPrices' => false,
        'lines' => [(object) ['name' => 'Ring', 'sku' => '', 'description' => $description, 'quantity' => 1, 'unit' => '']],
    ]), $found) === 1 ? $found[1] : 'not printed';
    $words = $sentence(str_repeat('with all my love ', 30));
    $one = $sentence(str_repeat('A', 300));
    $huge = $sentence(str_repeat('with all my love ', 400));
    $check('[LC9] ★ a long text whole, at its words; one word of 300 letters whole and broken over the lines; a text of pages cut with three dots', [
        $words === 'Card: ' . trim(str_repeat('with all my love ', 30)), $style((string) $words), $one === 'Card: ' . str_repeat('A', 300), $style((string) $one), mb_strlen((string) $huge) <= 1000, str_ends_with((string) $huge, '...'),
    ], [true, '', true, ' style="overflow-wrap: anywhere;"', true, true]);
    $check('[LC9] a line with no choice has no text under its name', LineChoices::sentence(line: (object) ['name' => 'Ring', 'fields' => []]), null);
} catch (DomainException $e) {
    echo "  skip  [LC9] {$e->getMessage()}\n";
} catch (Throwable $e) {
    $stopped('LC9', $e);
}

echo str_repeat('-', 70) . "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
