<?php

/**
 * A VARIANT'S EDIT WINDOW SAYS WHAT ITS CHOICES AND ITS EMPTY FIELDS FOLLOW.
 *
 * The window borrows the product form's fields, their choices and their helps. Three of its words were untrue there:
 * the stock action's choice "From configuration" (-1) read as the product's setting, yet a variant storing it skips its
 * product and follows the shop (VariantHelper::overlay() resolves it to the shop's action); the window's first choice,
 * the one that follows the product, read "inherit"; and the helps of the safety stock, the maximum quantity and the two
 * stock messages said an empty value takes the shop's setting, where on a variant it takes the product's first. The
 * window now names the -1 choice as the product form does, "Use Global (x)", through one function both use
 * (ItemFieldsAdminHelper::stockActionGlobalText()); its first choice reads "As the product"; and a field whose empty
 * value or choice means the product's setting on a variant carries its own help for the window (variant_description in
 * the item form), which the overridable fields and the window's text fields both read.
 *
 *   [W1] the overlay, the fact the words rest on: a variant storing -1 takes the shop's stock action over its product's;
 *        a variant storing none takes its product's.
 *   [W2] ★ the window's stock action choices: the first reads "As the product", the -1 choice names the shop's action as
 *        "Use Global (x)".
 *   [W3] ★ the product form names its -1 choice through the same function, with the same words.
 *   [W4] ★ the window's helps: the stock action, backorders, safety stock and maximum quantity carry the variant's own
 *        help; the two stock messages are drawn with theirs.
 *   [W5] the variant helps in words: each says the product's setting comes first, with no example, no long dash and no
 *        more than 40 words; the product form keeps its own helps.
 *   [W6] the product model's note no longer says a variant's -1 follows the product.
 *
 * ★ arms are red on the code before this change. Joomla's administrator application with the component's own forms and
 * English words, on a database of the run's own (tests/harness/IsolatedRun.php: SQLite in memory in this repository);
 * nothing is read from or written to a shop.
 *
 *   php tests/item/variant-window-words-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/variant-window-words-suite.php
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
$adminSrc = $installed ? $component . '/src' : $component . '/administrator/src';
$siteSrc = $installed ? $docroot . '/components/com_alfa/src' : $component . '/site/src';
$formsDir = $installed ? $component . '/forms' : $component . '/administrator/forms';
$layouts = $installed ? $component . '/layouts' : $component . '/administrator/layouts';
// Joomla installs the component's language in the administrator's language folder, not in the component's own.
$adminLanguage = $installed ? $docroot . '/administrator/language/en-GB/com_alfa.ini' : $component . '/administrator/languages/en-GB/com_alfa.ini';

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

if (!is_file($adminLanguage) || !is_file($formsDir . '/item.xml') || !is_file($layouts . '/combinations/detail.php')) {
    fwrite(STDERR, "The component's English words, its item form or the variant's window are not where this copy keeps them.\n");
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

echo "A variant's Edit window says what its choices and its empty fields follow\n" . str_repeat('=', 70) . "\n";

$settings = ['secret' => 'variant-window-words-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none',
    'lifetime' => 15, 'offset' => 'UTC', 'caching' => 0, 'cache_handler' => 'file', 'error_reporting' => 'default',
    'sitename' => 'Shop', 'access' => 1, 'session_metadata' => false];

$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa&view=item&layout=edit&id=1';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

define('_JEXEC', 1);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';

use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Model\ItemModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockVisibilityPolicy;
use Alfa\Component\Alfa\Site\Helper\VariantHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;

// The run's database and configuration, the run's values over the site's (IsolatedRun), with the one table the item
// form's language fields read: the shop's content languages, English alone.
$run = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zvwords', settings: $settings);
$run->db->setQuery('CREATE TABLE `#__languages` (`lang_id` INTEGER PRIMARY KEY, `asset_id` INTEGER, `lang_code` VARCHAR(7), `title` VARCHAR(50), `title_native` VARCHAR(50), `sef` VARCHAR(50), `image` VARCHAR(50), `description` VARCHAR(512), `metakey` TEXT, `metadesc` TEXT, `sitename` VARCHAR(1024), `published` INTEGER, `access` INTEGER, `ordering` INTEGER)' . $run->options)->execute();
$run->db->setQuery("INSERT INTO `#__languages` VALUES (1, 0, 'en-GB', 'English', 'English', 'en', 'en_gb', '', '', '', '', 1, 1, 1)")->execute();
$run->siteTables();
$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
(new ReflectionMethod(\Joomla\CMS\Application\CMSApplication::class, 'loadLibraryLanguage'))->invoke($app);
$language = $app->getLanguage();
$english = array_map(
    static fn (string $text): string => str_replace('\\"', '"', $text),
    parse_ini_file($adminLanguage, false, INI_SCANNER_RAW) ?: [],
);
$strings = new ReflectionProperty(Language::class, 'strings');
$strings->setValue($language, $english + $strings->getValue($language));

// The shop: out of stock products hidden, backorders denied; the product of the overlay asks for the notify button.
// Joomla's components, as a suite of a run sets them: the component's settings take the run's folders too.
IsolatedRun::components([
    'com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1,
        'params' => json_encode(['stock_action' => StockVisibilityPolicy::ACTION_HIDE_OUT_OF_STOCK, 'backorder' => 'deny', 'min_qty' => 0])]),
]);
$shopAction = StockVisibilityPolicy::ACTION_HIDE_OUT_OF_STOCK;
$productAction = StockVisibilityPolicy::ACTION_NOTIFY;
$read = static fn (string $file): string => (string) file_get_contents($file);
$shopActionWords = Text::_('COM_ALFA_FORM_LBL_ITEM_STOCK_ACTION_HIDE_OUT_OF_STOCK');
$useGlobal = Text::sprintf('JGLOBAL_USE_GLOBAL_VALUE', $shopActionWords);

// ── W1 ──────────────────────────────────────────────────────────────────────
echo "W1 the overlay\n";
// The variant's texts and gallery as the overlay would read them, none of its own: no database is asked.
$prime = static function (int $combinationId): void {
    $translations = new ReflectionProperty(VariantHelper::class, 'overlayTranslations');
    $translations->setValue(null, [MultilingualHelper::getCurrentLanguageTag() . '|' . $combinationId => []] + $translations->getValue());
    $media = new ReflectionProperty(VariantHelper::class, 'overlayMedia');
    $media->setValue(null, [$combinationId => []] + $media->getValue());
};
$overlaid = static function (?int $variantAction, int $combinationId) use ($prime, $productAction): int {
    $prime($combinationId);
    $product = (object) ['id' => 1, 'stock_action' => $productAction, 'name' => 'Product', 'medias' => []];
    VariantHelper::overlay(item: $product, active: (object) ['id' => $combinationId, 'stock_action' => $variantAction]);

    return (int) $product->stock_action;
};
$check('[W1] a variant storing -1 takes the shop\'s stock action, not its product\'s', $overlaid(StockVisibilityPolicy::ACTION_INHERIT, 901), $shopAction);
$check('[W1] a variant storing none takes its product\'s', $overlaid(null, 902), $productAction);

// ── W2 ──────────────────────────────────────────────────────────────────────
echo "W2 the window's stock action choices\n";
$descriptors = ItemFieldsAdminHelper::getCombinationOverrideDescriptors();
$choices = [];

foreach ($descriptors['stock_action']->options ?? [] as $option) {
    $choices[(string) $option->value] = (string) $option->text;
}

$check('[W2] ★ the first choice, the one that follows the product, reads "As the product"', [
    Text::_('COM_ALFA_COMBINATION_OVR_INHERIT'),
    str_contains($read($layouts . '/combinations/detail.php'), "Text::_('COM_ALFA_COMBINATION_OVR_INHERIT') . '</option>'"),
], [Text::_('COM_ALFA_COMBINATION_AS_PRODUCT'), true]);
$check('[W2] ★ the -1 choice names the shop\'s action as "Use Global (x)"', $choices[(string) StockVisibilityPolicy::ACTION_INHERIT] ?? null, $useGlobal);
$check('[W2] the other choices keep their own words', \array_slice($choices, 1, null, true), [
    (string) StockVisibilityPolicy::ACTION_NONE => Text::_('COM_ALFA_FORM_LBL_ITEM_STOCK_ACTION_NO_ACTION'),
    (string) StockVisibilityPolicy::ACTION_NOTIFY => Text::_('COM_ALFA_FORM_LBL_ITEM_STOCK_ACTION_NOTIFY'),
    (string) StockVisibilityPolicy::ACTION_HIDE_OUT_OF_STOCK => $shopActionWords,
]);

// ── W3 ──────────────────────────────────────────────────────────────────────
echo "W3 the product form\n";
$form = new Form('com_alfa.item.suite', ['control' => 'jform']);
$form->loadFile($formsDir . '/item.xml');
(new ReflectionMethod(ItemModel::class, 'applyStockActionGlobalLabel'))->invoke((new ReflectionClass(ItemModel::class))->newInstanceWithoutConstructor(), $form);
$productChoices = [];

foreach ($form->getField('stock_action')->options ?? [] as $option) {
    $productChoices[(string) $option->value] = (string) $option->text;
}

$model = $read($adminSrc . '/Model/ItemModel.php');
$check('[W3] ★ the product form names its -1 choice through the window\'s function, with the same words', [
    $productChoices[(string) StockVisibilityPolicy::ACTION_INHERIT] ?? null,
    str_contains($model, 'ItemFieldsAdminHelper::stockActionGlobalText('),
    substr_count($model, "'JGLOBAL_USE_GLOBAL_VALUE'"),
], [$useGlobal, true, 0]);

// ── W4 ──────────────────────────────────────────────────────────────────────
echo "W4 the window's helps\n";
$variantHelps = [
    'stock_action' => 'COM_ALFA_COMBINATION_DESC_STOCK_ACTION',
    'backorder' => 'COM_ALFA_COMBINATION_DESC_BACKORDER',
    'min_qty' => 'COM_ALFA_COMBINATION_DESC_MIN_QTY',
    'quantity_max' => 'COM_ALFA_COMBINATION_DESC_QUANTITY_MAX',
];
$check('[W4] ★ the stock action, backorders, safety stock and maximum quantity carry the variant\'s own help', array_map(
    static fn (string $name): string => (string) ($descriptors[$name]->description ?? ''),
    array_combine(array_keys($variantHelps), array_keys($variantHelps)),
), array_map(static fn (string $key): string => $english[$key] ?? '(no words)', $variantHelps));
$messages = ['stock_low_message' => 'COM_ALFA_COMBINATION_DESC_LOW_STOCK_MESSAGE', 'stock_zero_message' => 'COM_ALFA_COMBINATION_DESC_ZERO_STOCK_MESSAGE'];
$window = $read($layouts . '/combinations/detail.php');
$check('[W4] ★ the two stock messages are drawn with theirs: the item form gives them, the window\'s text fields take them', [
    array_map(static fn (string $name): string => (string) $form->getFieldAttribute($name, 'variant_description'), array_combine(array_keys($messages), array_keys($messages))),
    (bool) preg_match('~\$textForm->setFieldAttribute\(\$descriptor->name, \'description\', \(string\) \(\$textForm->getFieldAttribute\(\$descriptor->name, \'variant_description\'\) \?: \$textForm->getFieldAttribute\(\$descriptor->name, \'description\'\)\)\);~', $window),
], [$messages, true]);
$check('[W4] a field with no help of its own for the window keeps the product\'s', (string) ($descriptors['quantity_min']->description ?? ''), Text::_('COM_ALFA_FORM_DESC_ITEM_QUANTITY_MIN'));

// ── W5 ──────────────────────────────────────────────────────────────────────
echo "W5 the variant helps in words\n";
$words = array_map(static fn (string $key): string => $english[$key] ?? '', $variantHelps + $messages);
$check('[W5] each says the product\'s setting comes first', array_filter($words, static fn (string $text): bool => !preg_match('~As the product|the product\'s~', $text)), []);
$check('[W5] no example (no figure), no long dash, no double hyphen, no more than 40 words', array_filter(
    $words,
    static fn (string $text): bool => $text === '' || preg_match('~\d|\x{2014}|\x{2013}|--~u', $text) === 1 || str_word_count($text) > 40,
), []);
$check('[W5] the product form keeps its own helps', array_map(
    static fn (string $name): string => (string) $form->getFieldAttribute($name, 'description'),
    array_combine(array_keys($variantHelps + $messages), array_keys($variantHelps + $messages)),
), [
    'stock_action' => 'COM_ALFA_FORM_DESC_ITEM_STOCK_ACTION', 'backorder' => 'COM_ALFA_FORM_DESC_ITEM_BACKORDER',
    'min_qty' => 'COM_ALFA_FORM_DESC_ITEM_MIN_QTY', 'quantity_max' => 'COM_ALFA_FORM_DESC_ITEM_QUANTITY_MAX',
    'stock_low_message' => 'COM_ALFA_FORM_DESC_ITEM_LOW_STOCK_MESSAGE', 'stock_zero_message' => 'COM_ALFA_FORM_DESC_ITEM_ZERO_STOCK_MESSAGE',
]);

// ── W6 ──────────────────────────────────────────────────────────────────────
echo "W6 the product model's note\n";
$check('[W6] it no longer says a variant\'s -1 follows the product', str_contains($model, '"follow the ITEM"'), false);

echo str_repeat('=', 70) . "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
